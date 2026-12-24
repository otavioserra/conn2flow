<?php
/**
 * =====================================================================
 * CONN2FLOW - PLATAFORMA DE GATEWAYS DE PAGAMENTO
 * =====================================================================
 * 
 * Controlador responsável por receber webhooks, notificações e retornos
 * de gateways de pagamento externos (PayPal, Stripe, PagBank, etc).
 * 
 * Endpoints disponíveis:
 * - /_gateways/paypal/webhook     - Webhooks do PayPal
 * - /_gateways/paypal/return      - Retorno de pagamento aprovado
 * - /_gateways/paypal/cancel      - Retorno de pagamento cancelado
 * - /_gateways/stripe/webhook     - Webhooks do Stripe
 * - /_gateways/{driver}/{webhook|return|cancel} - Qualquer driver de pagamentos-gateways
 *   (ex.: mercadopago), também no modo modular /_gateways/{modulo}/{driver}/...
 * - /_gateways/{modulo}/endpoint  - Ponte para módulos privados
 *
 * REQ-301: todo hook de webhook recebe `$params['data']['canonical']` — o Envelope Canônico de
 * `pagamentos_gateway_validar_e_normalizar_webhook()` —, ao lado dos campos legados intactos.
 *
 * @package     Conn2Flow
 * @subpackage  Controladores
 * @version     2.1.0
 * @author      Conn2Flow
 * @since       2025
 * 
 * =====================================================================
 */

global $_GESTOR;
global $_CONFIG;

$_GESTOR['modulo-id'] = 'plataforma-gateways';
$_GESTOR['modulo#'.$_GESTOR['modulo-id']] = Array(
    'versao' => '2.1.0',
);

// =========================== CONFIGURAÇÕES DE SEGURANÇA ===========================

/**
 * Lista de IPs autorizados para webhooks do PayPal
 * @see https://developer.paypal.com/api/rest/requests/#link-ipaddresses
 */
define('PAYPAL_WEBHOOK_IPS', Array(
    // PayPal Production IPs
    '64.4.240.0/21',
    '64.4.248.0/22',
    '66.211.168.0/22',
    '91.243.72.0/22',
    '173.0.80.0/20',
    '173.0.82.0/23',
    '173.0.84.0/22',
    '198.54.216.0/21',
    // PayPal Sandbox IPs (para desenvolvimento)
    '173.0.81.0/24',
    '173.0.81.33',
    '173.0.81.1',
));

/**
 * Rate limiting - máximo de requisições por minuto por IP
 */
define('GATEWAYS_RATE_LIMIT', 60);

/**
 * Tempo máximo de processamento (segundos)
 */
define('GATEWAYS_MAX_EXECUTION_TIME', 30);

// =========================== FUNÇÕES DE SEGURANÇA ===========================

/**
 * Verifica se o IP está dentro de um range CIDR
 * 
 * @param string $ip IP a verificar
 * @param string $cidr Range CIDR (ex: 192.168.1.0/24)
 * @return bool
 */
function plataforma_gateways_ip_in_cidr($ip, $cidr) {
    if (strpos($cidr, '/') === false) {
        return $ip === $cidr;
    }
    
    list($subnet, $mask) = explode('/', $cidr);
    $subnet_long = ip2long($subnet);
    $ip_long = ip2long($ip);
    $mask_long = -1 << (32 - $mask);
    $subnet_long &= $mask_long;
    
    return ($ip_long & $mask_long) === $subnet_long;
}

/**
 * Verifica se o IP do cliente é de uma fonte confiável
 * 
 * @param string $gateway Identificador do gateway (paypal, stripe, etc)
 * @return bool
 */
function plataforma_gateways_verificar_ip($gateway) {
    $client_ip = $_SERVER['REMOTE_ADDR'];
    
    // Verificar header X-Forwarded-For se estiver atrás de proxy
    if (isset($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $forwarded_ips = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
        $client_ip = trim($forwarded_ips[0]);
    }
    
    switch ($gateway) {
        case 'paypal':
            foreach (PAYPAL_WEBHOOK_IPS as $allowed_ip) {
                if (plataforma_gateways_ip_in_cidr($client_ip, $allowed_ip)) {
                    return true;
                }
            }
            break;
            
        case 'stripe':
            // Stripe usa validação por assinatura, não por IP
            return true;
            
        case 'pagbank':
            // PagBank/PagSeguro IPs
            $pagbank_ips = Array(
                '186.234.48.0/20',
                '186.234.32.0/19',
            );
            foreach ($pagbank_ips as $allowed_ip) {
                if (plataforma_gateways_ip_in_cidr($client_ip, $allowed_ip)) {
                    return true;
                }
            }
            break;
    }
    
    return false;
}

/**
 * Rate limiting simples baseado em arquivo
 * 
 * @param string $identifier Identificador único (IP ou token)
 * @return bool True se permitido, false se bloqueado
 */
function plataforma_gateways_rate_limit($identifier) {
    global $_GESTOR;
    
    $rate_file = $_GESTOR['logs-path'] . 'rate_limits/' . md5($identifier) . '.json';
    $rate_dir = dirname($rate_file);
    
    if (!is_dir($rate_dir)) {
        mkdir($rate_dir, 0755, true);
    }
    
    $now = time();
    $window = 60; // 1 minuto
    $limit = GATEWAYS_RATE_LIMIT;
    
    $data = Array('requests' => Array());
    
    if (file_exists($rate_file)) {
        $content = file_get_contents($rate_file);
        $data = json_decode($content, true) ?: Array('requests' => Array());
    }
    
    // Remover requisições antigas
    $data['requests'] = array_filter($data['requests'], function($timestamp) use ($now, $window) {
        return ($now - $timestamp) < $window;
    });
    
    // Verificar limite
    if (count($data['requests']) >= $limit) {
        return false;
    }
    
    // Adicionar nova requisição
    $data['requests'][] = $now;
    file_put_contents($rate_file, json_encode($data));
    
    return true;
}

/**
 * Valida Content-Type da requisição
 * 
 * @param array $allowed_types Tipos permitidos
 * @return bool
 */
function plataforma_gateways_validar_content_type($allowed_types = Array('application/json')) {
    $content_type = isset($_SERVER['CONTENT_TYPE']) ? $_SERVER['CONTENT_TYPE'] : '';
    
    foreach ($allowed_types as $type) {
        if (stripos($content_type, $type) !== false) {
            return true;
        }
    }
    
    return false;
}

// =========================== FUNÇÕES DE LOG ===========================

/**
 * Registra log de webhook/notificação
 * 
 * @param array $params Parâmetros do log
 *   - gateway: string - Identificador do gateway
 *   - endpoint: string - Endpoint acessado
 *   - status: string - Status (success, error, warning)
 *   - message: string - Mensagem de log
 *   - data: array - Dados adicionais
 */
function plataforma_gateways_log($params = Array()) {
    global $_GESTOR;
    
    $gateway = isset($params['gateway']) ? $params['gateway'] : 'unknown';
    $endpoint = isset($params['endpoint']) ? $params['endpoint'] : '';
    $status = isset($params['status']) ? $params['status'] : 'info';
    $message = isset($params['message']) ? $params['message'] : '';
    $data = isset($params['data']) ? $params['data'] : Array();
    
    $log_dir = $_GESTOR['logs-path'] . 'gateways/' . $gateway . '/';
    
    if (!is_dir($log_dir)) {
        mkdir($log_dir, 0755, true);
    }
    
    $log_file = $log_dir . date('Y-m-d') . '.log';
    
    $log_entry = Array(
        'timestamp' => date('Y-m-d H:i:s'),
        'ip' => $_SERVER['REMOTE_ADDR'],
        'endpoint' => $endpoint,
        'status' => $status,
        'message' => $message,
        'data' => $data,
    );
    
    // Preparar linha de log (JSON)
    $log_line = json_encode($log_entry, JSON_UNESCAPED_UNICODE);

    // Usar biblioteca de logs do sistema para gravar a linha
    gestor_incluir_biblioteca('log');

    // Garantir diretório (já criado acima, mas reafirmar)
    if (!is_dir($log_dir)) {
        mkdir($log_dir, 0755, true);
    }

    // Escrever usando log_disco — mantém histórico centralizado em `logs-path`
    // Arquivo resultante: {logs-path}/gateways/{gateway}/{gateway}-YYYY-MM-DD.log
    log_disco($log_line, 'gateways/' . $gateway . '/' . $gateway);
}

// =========================== FUNÇÕES DE RESPOSTA ===========================

/**
 * Retorna resposta JSON com status 200
 * 
 * @param array $data Dados a retornar
 */
function plataforma_gateways_resposta_sucesso($data = Array()) {
    http_response_code(200);
    header("Content-Type: application/json; charset=UTF-8");
    
    $response = array_merge(Array(
        'status' => 'OK',
        'statusCode' => 200,
    ), $data);
    
    echo json_encode($response, JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Retorna resposta JSON com erro
 * 
 * @param int $code Código HTTP
 * @param string $message Mensagem de erro
 * @param array $extra Dados extras
 */
function plataforma_gateways_resposta_erro($code, $message, $extra = Array()) {
    http_response_code($code);
    header("Content-Type: application/json; charset=UTF-8");
    
    $response = array_merge(Array(
        'status' => 'ERROR',
        'statusCode' => $code,
        'message' => $message,
    ), $extra);
    
    echo json_encode($response, JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Retorna erro 400 Bad Request
 */
function plataforma_gateways_400($message = 'Bad Request') {
    plataforma_gateways_resposta_erro(400, $message);
}

/**
 * Retorna erro 401 Unauthorized
 */
function plataforma_gateways_401($message = 'Unauthorized') {
    plataforma_gateways_resposta_erro(401, $message);
}

/**
 * Retorna erro 403 Forbidden
 */
function plataforma_gateways_403($message = 'Forbidden') {
    plataforma_gateways_resposta_erro(403, $message);
}

/**
 * Retorna erro 404 Not Found
 */
function plataforma_gateways_404($message = 'Not Found') {
    plataforma_gateways_resposta_erro(404, $message);
}

/**
 * Retorna erro 429 Too Many Requests
 */
function plataforma_gateways_429() {
    plataforma_gateways_resposta_erro(429, 'Too Many Requests', Array(
        'retry_after' => 60,
    ));
}

/**
 * Retorna erro 500 Internal Server Error
 */
function plataforma_gateways_500($message = 'Internal Server Error') {
    plataforma_gateways_resposta_erro(500, $message);
}

// =========================== PONTE CANÔNICA (REQ-301) ===========================

/**
 * Gateways reconhecidos no primeiro segmento da rota: drivers registrados em
 * pagamentos-gateways.php (stripe, mercadopago, paypal e extensões) + legados sem driver.
 *
 * @return string[]
 */
function plataforma_gateways_conhecidos() {
    $conhecidos = Array('paypal', 'stripe', 'pagbank', 'pagseguro');
    try {
        gestor_incluir_biblioteca('pagamentos-gateways');
        if (function_exists('pagamentos_gateways_drivers')) {
            $conhecidos = array_merge($conhecidos, array_keys(pagamentos_gateways_drivers()));
        }
    } catch (Throwable $e) {
        plataforma_gateways_log(Array('gateway' => 'system', 'endpoint' => 'drivers', 'status' => 'error', 'message' => 'Falha ao carregar drivers de pagamento', 'data' => Array('error' => $e->getMessage())));
    }
    return array_values(array_unique($conhecidos));
}

/**
 * Decompõe o caminho em módulo, gateway e endpoint.
 *
 * Legacy:  /_gateways/{gateway}/{endpoint}
 * Modular: /_gateways/{module_id}/{gateway}/{endpoint}
 * Direto:  /_gateways/{module_id}/{endpoint} (gateway = endpoint do módulo)
 *
 * @param array $caminho Segmentos de `$_GESTOR['caminho']`.
 * @param string[] $conhecidos
 * @return array ['modulo' => ?string, 'gateway' => ?string, 'endpoint' => ?string]
 */
function plataforma_gateways_resolver_rota($caminho, $conhecidos) {
    $gateway = isset($caminho[1]) ? strtolower((string)$caminho[1]) : null;
    $endpoint = isset($caminho[2]) ? strtolower((string)$caminho[2]) : null;
    $modulo = null;

    if (!empty($gateway) && !in_array($gateway, $conhecidos, true)) {
        $modulo = $gateway;
        $gateway = isset($caminho[2]) ? strtolower((string)$caminho[2]) : null;
        $endpoint = isset($caminho[3]) ? strtolower((string)$caminho[3]) : null;
    }

    return Array('modulo' => $modulo, 'gateway' => $gateway, 'endpoint' => $endpoint);
}

/**
 * Monta o Envelope Canônico de um webhook sem nunca derrubar o fluxo legado.
 *
 * - Com `$eventoValidado` (o handler já conferiu a assinatura): só normaliza, `valid = true`.
 * - Driver com validação local (Stripe, Mercado Pago): valida e normaliza no Core.
 * - Driver com validação remota (PayPal): normaliza sem validar (`valid = false`); o módulo
 *   continua validando com `needs_validation`.
 *
 * @return array|null Envelope ou null quando a biblioteca não está disponível.
 */
function plataforma_gateways_envelope_canonico($gateway, $payload, $headers, $query, $eventoValidado = null, $gatewayId = null) {
    try {
        gestor_incluir_biblioteca('pagamentos-gateways');
        if (!function_exists('pagamentos_gateway_normalizar_evento')) return null;

        if (is_array($eventoValidado)) {
            return pagamentos_gateway_normalizar_evento($gateway, $eventoValidado, $query, true, $gatewayId);
        }

        $drivers = pagamentos_gateways_drivers();
        if (!empty($drivers[$gateway]['validacao_local'])) {
            return pagamentos_gateway_validar_e_normalizar_webhook($gateway, $payload, $headers, $query, $query['gateway_id'] ?? null);
        }

        $evento = json_decode((string)$payload, true);
        return pagamentos_gateway_normalizar_evento($gateway, is_array($evento) ? $evento : Array(), $query, false, null);
    } catch (Throwable $e) {
        plataforma_gateways_log(Array('gateway' => $gateway, 'endpoint' => 'canonical', 'status' => 'error', 'message' => 'Falha ao montar envelope canônico', 'data' => Array('error' => $e->getMessage())));
        return null;
    }
}

/** Confirmação de recebimento comum aos webhooks que exigem `processed` (ver Stripe). */
function plataforma_gateways_confirmar_recebimento($resultado) {
    plataforma_gateways_stripe_confirmar_recebimento($resultado);
}

/**
 * Webhook de qualquer driver de pagamentos-gateways sem handler dedicado (ex.: Mercado Pago).
 *
 * O Mercado Pago pode notificar com corpo JSON ou só com a query string (`?data.id=&type=`).
 * Modo modular: entrega ao módulo com `needs_validation` e o envelope (já validado pelo Core
 * quando o driver valida localmente). Modo legacy: exige envelope válido e faz broadcast.
 */
function plataforma_gateways_webhook_universal($gateway) {
    global $_GESTOR;

    $modulo_id = $_GESTOR['plataforma-gateways-modulo'] ?? null;

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        plataforma_gateways_log(Array('gateway' => $gateway, 'endpoint' => 'webhook', 'status' => 'error', 'message' => 'Método não permitido: ' . $_SERVER['REQUEST_METHOD']));
        plataforma_gateways_resposta_erro(405, 'Method Not Allowed');
    }

    $payload = (string)file_get_contents('php://input');
    $query = is_array($_GET) ? $_GET : Array();
    $data = Array();

    if ($payload !== '') {
        $data = json_decode($payload, true);
        if (!is_array($data)) {
            plataforma_gateways_log(Array('gateway' => $gateway, 'endpoint' => 'webhook', 'status' => 'error', 'message' => 'JSON inválido: ' . json_last_error_msg()));
            plataforma_gateways_400('Invalid JSON');
        }
    } elseif (empty($query)) {
        plataforma_gateways_log(Array('gateway' => $gateway, 'endpoint' => 'webhook', 'status' => 'error', 'message' => 'Payload vazio'));
        plataforma_gateways_400('Empty payload');
    }

    $headers = function_exists('getallheaders') ? (getallheaders() ?: Array()) : Array();
    $canonical = plataforma_gateways_envelope_canonico($gateway, $payload, $headers, $query);

    if (($canonical['error'] ?? null) === 'order-unavailable') {
        plataforma_gateways_resposta_erro(503, 'Order temporarily unavailable');
    }
    if (($canonical['error'] ?? null) === 'invalid-resource-id') {
        plataforma_gateways_400('Invalid Order ID');
    }

    $assinatura = '';
    foreach ($headers as $hName => $hValue) {
        if (in_array(strtolower($hName), Array('x-signature', 'stripe-signature'), true)) { $assinatura = $hValue; break; }
    }

    $dados = Array(
        'event_type'       => $canonical['event_type'] ?? ($data['type'] ?? ($data['event_type'] ?? 'unknown')),
        'resource'         => $canonical['resource'] ?? null,
        'event_data'       => $data,
        'needs_validation' => empty($canonical['valid']),
        'signature_header' => $assinatura,
        'raw_body'         => $payload,
        'raw_headers'      => $headers,
        'query_string'     => $query,
        'canonical'        => $canonical,
    );

    // A validação de Mercado Pago é responsabilidade do Core também nas rotas modulares.
    if (empty($canonical['valid']) && ($gateway === 'mercadopago' || empty($modulo_id))) {
        plataforma_gateways_log(Array(
            'gateway' => $gateway, 'endpoint' => 'webhook', 'status' => 'error',
            'message' => 'Assinatura do webhook inválida ou gateway não configurado',
            'data' => Array('event_type' => $dados['event_type'], 'error' => $canonical['error'] ?? null),
        ));
        plataforma_gateways_401('Invalid webhook signature');
    }

    if (!empty($modulo_id)) {
        plataforma_gateways_log(Array(
            'gateway' => $gateway, 'endpoint' => 'webhook', 'status' => 'info',
            'message' => 'Webhook modular recebido — módulo: ' . $modulo_id,
            'data' => Array('event_type' => $dados['event_type'], 'canonical_event' => $canonical['canonical_event'] ?? null, 'valid' => !empty($canonical['valid']), 'module' => $modulo_id),
        ));

        $resultado = plataforma_gateways_disparar_hook($gateway, 'webhook', $dados, $modulo_id);
        plataforma_gateways_confirmar_recebimento($resultado);
        plataforma_gateways_resposta_sucesso(Array('event_id' => $canonical['event_id'] ?? null, 'processed' => true, 'module' => $modulo_id));
    }

    plataforma_gateways_log(Array(
        'gateway' => $gateway, 'endpoint' => 'webhook', 'status' => 'success',
        'message' => 'Webhook validado', 'data' => Array('event_type' => $dados['event_type'], 'canonical_event' => $canonical['canonical_event'] ?? null, 'gateway_id' => $canonical['gateway_id'] ?? null),
    ));

    $resultado = plataforma_gateways_disparar_hook($gateway, 'webhook', $dados);
    plataforma_gateways_confirmar_recebimento($resultado);
    plataforma_gateways_resposta_sucesso(Array('event_id' => $canonical['event_id'] ?? null, 'processed' => true));
}

/**
 * Retorno do navegador (return/cancel/pending) de qualquer driver sem handler dedicado.
 * Checkout Pro do Mercado Pago: `?payment_id=&status=&external_reference=&collection_id=`.
 * O retorno nunca confirma pagamento: o módulo sincroniza pela API (pagamentos_gateway_sincronizar).
 */
function plataforma_gateways_retorno_universal($gateway, $action) {
    global $_GESTOR;

    $modulo_id = $_GESTOR['plataforma-gateways-modulo'] ?? null;
    $query = is_array($_GET) ? $_GET : Array();
    $paymentId = $query['payment_id'] ?? ($query['collection_id'] ?? null);

    plataforma_gateways_log(Array(
        'gateway' => $gateway, 'endpoint' => $action, 'status' => 'info',
        'message' => 'Retorno de pagamento recebido' . ($modulo_id ? ' (módulo: ' . $modulo_id . ')' : ''),
        'data' => Array('payment_id' => $paymentId, 'status' => $query['status'] ?? null, 'module' => $modulo_id),
    ));

    $resultado = plataforma_gateways_disparar_hook($gateway, $action, Array(
        'payment_id'         => $paymentId,
        'status'             => $query['status'] ?? ($query['collection_status'] ?? null),
        'external_reference' => $query['external_reference'] ?? null,
        'query_string'       => $query,
    ), $modulo_id);

    if (isset($resultado['redirect_url'])) {
        header('Location: ' . $resultado['redirect_url']);
        exit;
    }

    $destino = $_GESTOR['url-raiz'] . ($action === 'cancel' ? 'checkout/cancelado/' : 'checkout/sucesso/');
    if ($paymentId) $destino .= '?payment_id=' . urlencode((string)$paymentId);

    header('Location: ' . $destino);
    exit;
}

// =========================== PAYPAL - HANDLERS ===========================

/**
 * Processa webhook do Stripe.
 *
 * Modos de operação (espelho do PayPal):
 * - Modular (URL: /_gateways/{module_id}/stripe/webhook): delega validação e processamento
 *   ao hook do módulo, que configura o gateway correto (webhook_secret) antes de validar.
 * - Legacy (URL: /_gateways/stripe/webhook): valida com o gateway padrão tipo stripe e
 *   dispara os hooks de todos os módulos.
 *
 * O Stripe assina com HMAC no header `Stripe-Signature` — não há validação por IP.
 */
function plataforma_gateways_stripe_webhook() {
    global $_GESTOR;

    $modulo_id = $_GESTOR['plataforma-gateways-modulo'] ?? null;

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        plataforma_gateways_log(Array('gateway' => 'stripe', 'endpoint' => 'webhook', 'status' => 'error', 'message' => 'Método não permitido: ' . $_SERVER['REQUEST_METHOD']));
        plataforma_gateways_resposta_erro(405, 'Method Not Allowed');
    }

    if (!plataforma_gateways_validar_content_type(Array('application/json'))) {
        plataforma_gateways_log(Array('gateway' => 'stripe', 'endpoint' => 'webhook', 'status' => 'error', 'message' => 'Content-Type inválido'));
        plataforma_gateways_400('Invalid Content-Type');
    }

    $payload = file_get_contents('php://input');
    if (empty($payload)) {
        plataforma_gateways_log(Array('gateway' => 'stripe', 'endpoint' => 'webhook', 'status' => 'error', 'message' => 'Payload vazio'));
        plataforma_gateways_400('Empty payload');
    }

    $data = json_decode($payload, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        plataforma_gateways_log(Array('gateway' => 'stripe', 'endpoint' => 'webhook', 'status' => 'error', 'message' => 'JSON inválido: ' . json_last_error_msg()));
        plataforma_gateways_400('Invalid JSON');
    }

    $headers = getallheaders();
    $signature = '';
    foreach ($headers as $hName => $hValue) {
        if (strtolower($hName) === 'stripe-signature') { $signature = $hValue; break; }
    }

    // ===== MODO MODULAR: o módulo valida com o webhook_secret do gateway dele.
    if (!empty($modulo_id)) {
        plataforma_gateways_log(Array(
            'gateway' => 'stripe', 'endpoint' => 'webhook', 'status' => 'info',
            'message' => 'Webhook modular recebido — módulo: ' . $modulo_id,
            'data' => Array('event_type' => $data['type'] ?? 'unknown', 'module' => $modulo_id),
        ));

        $resultadoWebhook = plataforma_gateways_disparar_hook('stripe', 'webhook', Array(
            'event_type'       => $data['type'] ?? 'unknown',
            'resource'         => $data['data']['object'] ?? null,
            'event_data'       => $data,
            'needs_validation' => true,
            'signature_header' => $signature,
            'raw_body'         => $payload,
            'canonical'        => plataforma_gateways_envelope_canonico('stripe', $payload, $headers, $_GET),
        ), $modulo_id);

        plataforma_gateways_stripe_confirmar_recebimento($resultadoWebhook);

        plataforma_gateways_resposta_sucesso(Array(
            'event_id' => $data['id'] ?? null,
            'processed' => true,
            'module' => $modulo_id,
        ));
    }

    // ===== MODO LEGACY: valida com o gateway padrão tipo stripe.
    gestor_incluir_biblioteca('stripe');
    gestor_incluir_biblioteca('banco');

    $configOk = stripe_gateways_pagamentos_configurar();
    $evento = $configOk ? stripe_validar_webhook(Array('payload' => $payload, 'signature_header' => $signature)) : false;

    if (!$evento) {
        plataforma_gateways_log(Array(
            'gateway' => 'stripe', 'endpoint' => 'webhook', 'status' => 'error',
            'message' => 'Assinatura do webhook inválida ou gateway não configurado',
            'data' => Array('event_type' => $data['type'] ?? 'unknown'),
        ));
        plataforma_gateways_401('Invalid webhook signature');
    }

    plataforma_gateways_log(Array(
        'gateway' => 'stripe', 'endpoint' => 'webhook', 'status' => 'success',
        'message' => 'Webhook validado', 'data' => Array('event_type' => $evento['type'] ?? 'unknown'),
    ));

    $resultadoWebhook = plataforma_gateways_disparar_hook('stripe', 'webhook', Array(
        'event_type' => $evento['type'] ?? 'unknown',
        'resource'   => $evento['data']['object'] ?? null,
        'event_data' => $evento,
        'canonical'  => plataforma_gateways_envelope_canonico('stripe', $payload, $headers, $_GET, $evento, stripe_obter_gateway_id()),
    ));

    plataforma_gateways_stripe_confirmar_recebimento($resultadoWebhook);

    plataforma_gateways_resposta_sucesso(Array(
        'event_id' => $evento['id'] ?? null,
        'processed' => true,
    ));
}

/**
 * Rota sem módulo: procura no cadastro a conta PayPal cuja assinatura confere e a deixa configurada.
 * As ativas vêm primeiro; conta inativa com credencial ainda reconhece avisos de contratos existentes.
 *
 * @return string|false `padrao` (a conta padrão ou, sem ela, a primeira ativa), `outra`, ou false quando nenhuma confirma.
 */
function plataforma_gateways_paypal_validar_cadastro($headers, $payload) {
    gestor_incluir_biblioteca('banco');
    $contas = banco_select(Array(
        'tabela' => 'gateways_pagamentos',
        'campos' => Array('id', 'status', 'padrao'),
        'extra' => "WHERE tipo = 'paypal' AND status != 'D' ORDER BY id ASC",
    ));
    if (!$contas) paypal_consulta_falhou('gateways_pagamentos', "WHERE tipo = 'paypal' AND status != 'D'");
    $contas = is_array($contas) ? $contas : Array();
    $ordem = static fn($c) => ($c['status'] === 'A' ? 0 : 2) + (($c['padrao'] ?? '') === 'S' ? 0 : 1);
    usort($contas, static fn($a, $b) => $ordem($a) <=> $ordem($b));

    foreach ($contas as $i => $conta) {
        if (paypal_gateways_pagamentos_configurar(Array('id' => $conta['id'], 'inativo' => true))
            && paypal_validar_webhook(Array('headers' => $headers, 'body' => $payload))) return $i === 0 && $conta['status'] === 'A' ? 'padrao' : 'outra';
    }

    return false;
}

/**
 * Responde 503 quando o aviso precisa voltar: exceção no módulo, falha que ele sinalizou como transitória
 * (`transient`), consulta ao banco que falhou ou assinatura que o PayPal não pôde verificar agora. Fora isso, quem
 * chamou segue.
 *
 * @param array|null $resultado Resultado do hook.
 */
function plataforma_gateways_paypal_confirmar_recebimento($resultado) {
    global $_GESTOR;

    if (!empty($resultado['processed'])) return;
    $biblioteca = $_GESTOR['biblioteca-paypal'] ?? Array();
    if (!empty($biblioteca['webhook-indisponivel']) || !empty($biblioteca['cadastro-indisponivel']) || !empty($resultado['transient']) || ($resultado['reason'] ?? '') === 'receiver-error') {
        plataforma_gateways_resposta_erro(503, 'Webhook processing incomplete');
    }
}

/**
 * Processa webhook do PayPal
 *
 * Modos de operação:
 * - Modular (URL: /_gateways/{module_id}/paypal/webhook):
 *   Delega validação e processamento ao hook do módulo, que configura
 *   o gateway correto antes de validar a assinatura do webhook.
 *   
 * - Legacy (URL: /_gateways/paypal/webhook):
 *   Valida com a conta do cadastro que assinou o aviso e dispara hooks de todos os módulos. Se ela não for a padrão,
 *   só recebe o módulo que declara `hooks.plataforma_gateways_confere_conta` no JSON.
 *
 * O PayPal reenvia o que não recebe 2xx. Só pede reenvio (503) o que pode dar certo depois: falha do módulo ou
 * indisponibilidade que ele sinalizou.
 */
function plataforma_gateways_paypal_webhook() {
    global $_GESTOR;
    
    $modulo_id = $_GESTOR['plataforma-gateways-modulo'] ?? null;
    
    // Verificar método
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        plataforma_gateways_log(Array(
            'gateway' => 'paypal',
            'endpoint' => 'webhook',
            'status' => 'error',
            'message' => 'Método não permitido: ' . $_SERVER['REQUEST_METHOD'],
        ));
        plataforma_gateways_resposta_erro(405, 'Method Not Allowed');
    }
    
    // Verificar Content-Type
    if (!plataforma_gateways_validar_content_type(Array('application/json'))) {
        plataforma_gateways_log(Array(
            'gateway' => 'paypal',
            'endpoint' => 'webhook',
            'status' => 'error',
            'message' => 'Content-Type inválido',
        ));
        plataforma_gateways_400('Invalid Content-Type');
    }
    
    // Obter payload
    $payload = file_get_contents('php://input');
    
    if (empty($payload)) {
        plataforma_gateways_log(Array(
            'gateway' => 'paypal',
            'endpoint' => 'webhook',
            'status' => 'error',
            'message' => 'Payload vazio',
        ));
        plataforma_gateways_400('Empty payload');
    }
    
    $data = json_decode($payload, true);
    
    if (json_last_error() !== JSON_ERROR_NONE) {
        plataforma_gateways_log(Array(
            'gateway' => 'paypal',
            'endpoint' => 'webhook',
            'status' => 'error',
            'message' => 'JSON inválido: ' . json_last_error_msg(),
        ));
        plataforma_gateways_400('Invalid JSON');
    }
    
    $headers = getallheaders();
    gestor_incluir_biblioteca('paypal');
    
    // ========================================================
    // MODO MODULAR: /_gateways/{module_id}/paypal/webhook
    // Delega validação ao hook do módulo — o hook configura
    // o gateway correto (por idioma/gateway_id) e valida.
    // ========================================================
    if (!empty($modulo_id)) {
        plataforma_gateways_log(Array(
            'gateway' => 'paypal',
            'endpoint' => 'webhook',
            'status' => 'info',
            'message' => 'Webhook modular recebido — módulo: ' . $modulo_id,
            'data' => Array(
                'event_type' => $data['event_type'] ?? 'unknown',
                'module' => $modulo_id,
            ),
        ));
        
        // Despachar para o módulo específico com dados brutos para validação
        $resultado_hook = plataforma_gateways_disparar_hook('paypal', 'webhook', Array(
            'event_type'       => $data['event_type'] ?? 'unknown',
            'resource_type'    => $data['resource_type'] ?? null,
            'resource'         => $data['resource'] ?? null,
            'event_data'       => $data,
            'needs_validation' => true,
            'raw_headers'      => $headers,
            'raw_body'         => $payload,
            'canonical'        => plataforma_gateways_envelope_canonico('paypal', $payload, $headers, $_GET),
        ), $modulo_id);
        
        plataforma_gateways_paypal_confirmar_recebimento($resultado_hook);

        // Retornar sucesso para o PayPal
        plataforma_gateways_resposta_sucesso(Array(
            'event_id' => $data['id'] ?? null,
            'processed' => true,
            'module' => $modulo_id,
        ));
    }
    
    // ========================================================
    // MODO LEGACY: /_gateways/paypal/webhook
    // Valida com a conta que assinou e dispara para todos.
    // ========================================================
    
    $valido = plataforma_gateways_paypal_validar_cadastro($headers, $payload);
    
    if (!$valido) {
        plataforma_gateways_log(Array(
            'gateway' => 'paypal',
            'endpoint' => 'webhook',
            'status' => 'error',
            'message' => 'Assinatura do webhook inválida',
            'data' => Array(
                'event_type' => isset($data['event_type']) ? $data['event_type'] : 'unknown',
            ),
        ));
        plataforma_gateways_paypal_confirmar_recebimento(null);
        plataforma_gateways_401('Invalid webhook signature');
    }
    
    // Processar evento via biblioteca PayPal (não-fatal)
    $evento = paypal_processar_webhook(Array(
        'body' => $payload,
    ));
    
    if (!$evento) {
        plataforma_gateways_log(Array(
            'gateway' => 'paypal',
            'endpoint' => 'webhook',
            'status' => 'warning',
            'message' => 'Biblioteca PayPal não processou o evento — usando dados brutos para hooks',
            'data' => $data,
        ));
        
        $evento = Array(
            'event_type' => isset($data['event_type']) ? $data['event_type'] : 'unknown',
            'resource_type' => isset($data['resource_type']) ? $data['resource_type'] : null,
            'resource' => isset($data['resource']) ? $data['resource'] : null,
            'event_data' => $data,
        );
    }
    
    // Log de sucesso
    plataforma_gateways_log(Array(
        'gateway' => 'paypal',
        'endpoint' => 'webhook',
        'status' => 'success',
        'message' => 'Webhook processado: ' . $evento['event_type'],
        'data' => Array(
            'event_id' => isset($data['id']) ? $data['id'] : null,
            'event_type' => $evento['event_type'],
            'resource_id' => isset($evento['resource']['id']) ? $evento['resource']['id'] : null,
        ),
    ));
    
    // REQ-301: envelope canônico ao lado dos campos legados (assinatura já validada acima).
    $evento['canonical'] = plataforma_gateways_envelope_canonico('paypal', $payload, $headers, $_GET, $data, paypal_obter_gateway_id());

    // Dispara hook para módulos processarem o evento (broadcast para todos)
    $resultado_hook = plataforma_gateways_disparar_hook('paypal', 'webhook', $evento, null, $valido !== 'padrao');

    plataforma_gateways_paypal_confirmar_recebimento($resultado_hook);

    // Nenhum módulo confere a conta: a assinatura só vale pela conta padrão, como antes da busca no cadastro.
    if (($resultado_hook['reason'] ?? '') === 'account-not-checked') plataforma_gateways_401('Invalid webhook signature');
    
    // Retornar sucesso para o PayPal
    plataforma_gateways_resposta_sucesso(Array(
        'event_id' => isset($data['id']) ? $data['id'] : null,
        'processed' => true,
    ));
}

/**
 * Processa retorno de pagamento aprovado do PayPal
 */
function plataforma_gateways_paypal_return() {
    global $_GESTOR;
    
    $modulo_id = $_GESTOR['plataforma-gateways-modulo'] ?? null;
    
    // Obter parâmetros de retorno
    $token = isset($_GET['token']) ? $_GET['token'] : null;
    $payer_id = isset($_GET['PayerID']) ? $_GET['PayerID'] : null;
    $ba_token = isset($_GET['ba_token']) ? $_GET['ba_token'] : null; // Para assinaturas
    $subscription_id = isset($_GET['subscription_id']) ? $_GET['subscription_id'] : null;
    
    // Log do retorno
    plataforma_gateways_log(Array(
        'gateway' => 'paypal',
        'endpoint' => 'return',
        'status' => 'info',
        'message' => 'Retorno de pagamento recebido' . ($modulo_id ? ' (módulo: ' . $modulo_id . ')' : ''),
        'data' => Array(
            'token' => $token,
            'payer_id' => $payer_id,
            'ba_token' => $ba_token,
            'subscription_id' => $subscription_id,
            'module' => $modulo_id,
        ),
    ));
    
    // Dispara hook para módulos processarem o retorno
    $resultado = plataforma_gateways_disparar_hook('paypal', 'return', Array(
        'token' => $token,
        'payer_id' => $payer_id,
        'ba_token' => $ba_token,
        'subscription_id' => $subscription_id,
        'query_string' => $_GET,
    ), $modulo_id);
    
    // Se o hook retornou uma URL de redirecionamento, usar ela
    if (isset($resultado['redirect_url'])) {
        header('Location: ' . $resultado['redirect_url']);
        exit;
    }
    
    // Redirecionar para página padrão de sucesso
    $success_url = $_GESTOR['url-raiz'] . 'checkout/sucesso/';
    if ($token) {
        $success_url .= '?token=' . urlencode($token);
    }
    
    header('Location: ' . $success_url);
    exit;
}

/**
 * Processa cancelamento de pagamento do PayPal
 */
function plataforma_gateways_paypal_cancel() {
    global $_GESTOR;
    
    $modulo_id = $_GESTOR['plataforma-gateways-modulo'] ?? null;
    
    // Obter parâmetros de cancelamento
    $token = isset($_GET['token']) ? $_GET['token'] : null;
    
    // Log do cancelamento
    plataforma_gateways_log(Array(
        'gateway' => 'paypal',
        'endpoint' => 'cancel',
        'status' => 'info',
        'message' => 'Pagamento cancelado pelo usuário' . ($modulo_id ? ' (módulo: ' . $modulo_id . ')' : ''),
        'data' => Array(
            'token' => $token,
            'module' => $modulo_id,
        ),
    ));
    
    // Dispara hook para módulos processarem o cancelamento
    $resultado = plataforma_gateways_disparar_hook('paypal', 'cancel', Array(
        'token' => $token,
        'query_string' => $_GET,
    ), $modulo_id);
    
    // Se o hook retornou uma URL de redirecionamento, usar ela
    if (isset($resultado['redirect_url'])) {
        header('Location: ' . $resultado['redirect_url']);
        exit;
    }
    
    // Redirecionar para página padrão de cancelamento
    $cancel_url = $_GESTOR['url-raiz'] . 'checkout/cancelado/';
    if ($token) {
        $cancel_url .= '?token=' . urlencode($token);
    }
    
    header('Location: ' . $cancel_url);
    exit;
}

// =========================== PONTE PARA MÓDULOS ===========================

/**
 * Resolve o diretório base de um módulo (padrão ou plugin).
 *
 * Para plugins o slug do plugin corresponde ao nome da pasta do plugin,
 * portanto NÃO é necessária uma consulta ao banco para resolver o caminho.
 *
 * @param string $modulo_id ID do módulo
 * @param string|null $plugin_id ID de plugin (slug = nome da pasta do plugin)
 * @return string|null Caminho do diretório do módulo ou null
 */
function plataforma_gateways_resolver_modulo_dir($modulo_id, $plugin_id = null) {
    global $_GESTOR;

    if (!empty($plugin_id)) {
        // Usar o slug do plugin diretamente como nome da pasta
        return rtrim($_GESTOR['plugins-path'], '/') . '/' . $plugin_id . '/modulos/' . $modulo_id . '/';
    }

    return $_GESTOR['modulos-path'] . $modulo_id . '/';
}

/**
 * Carrega o arquivo de hook de um módulo a partir do seu JSON de configuração.
 * 
 * Lê o arquivo {modulo_id}.json, procura a chave hooks.{hook_name} que indica
 * o nome do arquivo PHP a ser incluído. Inclui o arquivo e retorna o nome
 * da função esperada.
 * 
 * @param string $modulo_id ID do módulo
 * @param string $plugin_id ID do plugin (ou null para módulo padrão)
 * @param string $hook_name Nome do hook (ex: 'plataforma_gateways')
 * @param bool $confere_conta Exige que o JSON declare `hooks.{hook_name}_confere_conta: true`
 * @return string|false|null Nome da função do hook, null se o módulo não o tem, false se o tem e não pôde ser carregado
 */
function plataforma_gateways_carregar_hook($modulo_id, $plugin_id, $hook_name, $confere_conta = false) {
    $modulo_dir = plataforma_gateways_resolver_modulo_dir($modulo_id, $plugin_id);
    
    if (!$modulo_dir) {
        return null;
    }
    
    // Ler JSON de configuração do módulo
    $json_path = $modulo_dir . $modulo_id . '.json';
    
    if (!file_exists($json_path)) {
        plataforma_gateways_log(Array(
            'gateway' => 'system',
            'endpoint' => 'hook-loader',
            'status' => 'warning',
            'message' => 'Arquivo JSON do módulo não encontrado: ' . $modulo_id,
            'data' => Array('path' => $json_path),
        ));
        return null;
    }
    
    $json_content = file_get_contents($json_path);
    $modulo_config = json_decode($json_content, true);
    
    if (!$modulo_config || json_last_error() !== JSON_ERROR_NONE) {
        plataforma_gateways_log(Array(
            'gateway' => 'system',
            'endpoint' => 'hook-loader',
            'status' => 'error',
            'message' => 'JSON inválido no módulo: ' . $modulo_id,
            'data' => Array('json_error' => json_last_error_msg()),
        ));
        return false;
    }
    
    // Buscar configuração do hook
    $hook_file = isset($modulo_config['hooks'][$hook_name]) ? $modulo_config['hooks'][$hook_name] : null;
    
    if (empty($hook_file)) {
        return null;
    }

    if ($confere_conta && ($modulo_config['hooks'][$hook_name . '_confere_conta'] ?? null) !== true) {
        plataforma_gateways_log(Array(
            'gateway' => 'system',
            'endpoint' => 'hook-loader',
            'status' => 'warning',
            'message' => 'Aviso de conta que não é a padrão não entregue: o módulo ' . $modulo_id . ' não declara hooks.' . $hook_name . '_confere_conta',
        ));
        return null;
    }
    
    // Incluir o arquivo de hook
    $hook_path = $modulo_dir . $hook_file;
    
    if (!file_exists($hook_path)) {
        plataforma_gateways_log(Array(
            'gateway' => 'system',
            'endpoint' => 'hook-loader',
            'status' => 'error',
            'message' => 'Arquivo de hook não encontrado: ' . $hook_file,
            'data' => Array('module' => $modulo_id, 'path' => $hook_path),
        ));
        return false;
    }
    
    include_once($hook_path);
    
    // Nome da função esperada: {modulo_id_com_underscores}_plataforma_gateways
    $funcao_id = str_replace('-', '_', $modulo_id);
    $funcao = $funcao_id . '_plataforma_gateways';
    
    if (function_exists($funcao)) {
        return $funcao;
    }
    
    plataforma_gateways_log(Array(
        'gateway' => 'system',
        'endpoint' => 'hook-loader',
        'status' => 'warning',
        'message' => 'Função de hook não encontrada após include: ' . $funcao,
        'data' => Array('module' => $modulo_id, 'file' => $hook_file),
    ));
    
    return false;
}

/**
 * Dispara hook para módulos que possuem hooks configurados no JSON.
 * 
 * Busca módulos com coluna hooks IS NOT NULL, lê o JSON de cada módulo
 * para encontrar o arquivo de hook configurado em hooks.plataforma_gateways,
 * inclui o arquivo e executa a função {modulo_id}_plataforma_gateways().
 * 
 * Quando $modulo_id_alvo é especificado, despacha APENAS para esse módulo.
 * Caso contrário, dispara para TODOS os módulos com hooks (broadcast).
 * 
 * @param string $gateway Identificador do gateway
 * @param string $action Ação (webhook, return, cancel, etc)
 * @param array $data Dados do evento
 * @param string|null $modulo_id_alvo ID do módulo específico (null = broadcast)
 * @return array|null Resultado do processamento ou null
 */
function plataforma_gateways_stripe_confirmar_recebimento($resultado){
    if (!empty($resultado['processed'])) return;
    $motivo = $resultado['reason'] ?? 'receiver-unavailable';
    if (in_array($motivo, ['invalid-signature', 'missing-webhook-secret'], true)) plataforma_gateways_401('Invalid webhook signature');
    // Evento sem assinatura local ainda precisa de reentrega para aplicar o estado.
    plataforma_gateways_resposta_erro(503, 'Webhook processing incomplete');
}

function plataforma_gateways_disparar_hook($gateway, $action, $data = Array(), $modulo_id_alvo = null, $so_confere_conta = false) {
    global $_GESTOR;
    
    // Com $so_confere_conta, só recebe o módulo que declara conferir de que conta é o aviso.
    $resultado = $so_confere_conta ? Array('processed' => false, 'reason' => 'account-not-checked') : null;
    $paypalWebhook = $gateway === 'paypal' && $action === 'webhook';
    $reenviar = null;
    
    // Módulo específico ou, no broadcast, todos os módulos com hooks
    $filtro = 'WHERE ' . (!empty($modulo_id_alvo) ? "id = '" . banco_escape_field($modulo_id_alvo) . "' AND " : '') . "hooks IS NOT NULL AND status != 'D'";
    $modulos = banco_select(Array(
        'tabela' => 'modulos',
        'campos' => ['id', 'plugin'],
        'extra' => $filtro,
    ));
    if (!$modulos && $paypalWebhook) paypal_consulta_falhou('modulos', $filtro);
    
    // `modulos` tem uma linha por idioma, então o mesmo módulo aparece repetido e o hook rodaria
    // uma vez por idioma cadastrado (visível no log do webhook: cada evento registrado em
    // duplicata). O `break` do `processed` mascarava isso apenas quando o evento era tratado.
    if ($modulos) {
        $modulosUnicos = Array();
        foreach ($modulos as $m) {
            if (isset($modulosUnicos[$m['id']])) continue;
            $modulosUnicos[$m['id']] = $m;
        }
        $modulos = array_values($modulosUnicos);
    }

    if ($modulos) {
        foreach ($modulos as $modulo) {
            $modulo_id = $modulo['id'];

            // req-215: cópia de execução de módulo que esta instalação não contratou não recebe o evento.
            if (function_exists('modulo_distribuido_execucao_ativa') && !modulo_distribuido_execucao_ativa($modulo_id, $modulo['plugin'] ?? null)) {
                continue;
            }
            
            // Carregar hook a partir do JSON do módulo
            $funcao = plataforma_gateways_carregar_hook($modulo_id, $modulo['plugin'] ?? null, 'plataforma_gateways', $so_confere_conta);
            
            if (!$funcao) {
                // O módulo da rota existe e não pôde receber o aviso (arquivo ausente ou inválido): vale reenviar.
                if ($funcao === false && $paypalWebhook && !empty($modulo_id_alvo)) $reenviar = Array('processed' => false, 'reason' => 'receiver-error');
                continue;
            }

            if ($so_confere_conta && ($resultado['reason'] ?? '') === 'account-not-checked') $resultado = null;
            
            try {
                $resultado_modulo = $funcao(Array(
                    'gateway' => $gateway,
                    'action' => $action,
                    'data' => $data,
                ));

                // Webhooks confirmados por `processed` (Stripe e drivers universais) precisam do resultado.
                if ($action === 'webhook' && is_array($resultado_modulo)) $resultado = $resultado_modulo;
                if ($paypalWebhook && !empty($resultado_modulo['transient'])) $reenviar = $resultado_modulo;
                
                // Se o módulo retornou um resultado com redirect_url, usar ele
                if (isset($resultado_modulo['redirect_url'])) {
                    $resultado = $resultado_modulo;
                }
                
                // Se o módulo marcou como processado, sair do loop
                if (isset($resultado_modulo['processed']) && $resultado_modulo['processed']) {
                    break;
                }
            } catch (Throwable $e) {
                if (!$e instanceof Exception && !$paypalWebhook) throw $e;
                if ($action === 'webhook') $resultado = Array('processed' => false, 'reason' => 'receiver-error');
                if ($paypalWebhook) $reenviar = $resultado;
                plataforma_gateways_log(Array(
                    'gateway' => $gateway,
                    'endpoint' => 'hook',
                    'status' => 'error',
                    'message' => 'Erro ao executar hook do módulo: ' . $modulo_id,
                    'data' => Array(
                        'error' => $e->getMessage(),
                    ),
                ));
            }
        }
    }
    
    // PayPal: a resposta de um módulo não encobre a falha de outro, nem quando processou o aviso. O dono pode ser o que
    // falhou, e o reenvio não repete efeito em quem deduplica o evento.
    return $reenviar ?? $resultado;
}

/**
 * Processa requisição direta para módulo específico
 * Rota: /_gateways/{modulo_id}/{endpoint}
 * 
 * @param string $modulo_id ID do módulo
 * @param string $endpoint Endpoint específico
 */
function plataforma_gateways_modulo_direto($modulo_id, $endpoint) {
    global $_GESTOR;
    
    // Sanitizar modulo_id
    $modulo_id = preg_replace('/[^a-z0-9\-_]/', '', strtolower($modulo_id));
    
    if (empty($modulo_id)) {
        plataforma_gateways_404('Module not found');
    }
    
    // Verificar se o módulo existe, está ativo e possui hooks configurados
    $modulo = banco_select(Array(
        'tabela' => 'modulos',
        'campos' => ['id', 'plugin'],
        'extra' => "WHERE id = '" . banco_escape_field($modulo_id) . "' AND hooks IS NOT NULL AND status != 'D'",
    ));
    
    if (!$modulo) {
        plataforma_gateways_log(Array(
            'gateway' => 'module',
            'endpoint' => $modulo_id . '/' . $endpoint,
            'status' => 'error',
            'message' => 'Módulo não encontrado, inativo ou sem hooks configurados',
        ));
        plataforma_gateways_404('Module not found');
    }
    
    // Carregar hook a partir do JSON do módulo
    $funcao = plataforma_gateways_carregar_hook($modulo_id, $modulo[0]['plugin'] ?? null, 'plataforma_gateways');
    
    if (!$funcao) {
        plataforma_gateways_log(Array(
            'gateway' => 'module',
            'endpoint' => $modulo_id . '/' . $endpoint,
            'status' => 'error',
            'message' => 'Hook plataforma_gateways não configurado no JSON do módulo',
        ));
        plataforma_gateways_404('Gateway hook not configured in module');
    }
    
    // Log da requisição
    plataforma_gateways_log(Array(
        'gateway' => 'module',
        'endpoint' => $modulo_id . '/' . $endpoint,
        'status' => 'info',
        'message' => 'Requisição direcionada para módulo',
    ));
    
    // Executar função do módulo
    try {
        $resultado = $funcao(Array(
            'gateway' => 'direct',
            'action' => $endpoint,
            'data' => Array(
                'method' => $_SERVER['REQUEST_METHOD'],
                'query_string' => $_GET,
                'payload' => file_get_contents('php://input'),
                'headers' => getallheaders(),
            ),
        ));
        
        // Se o módulo retornou dados, enviar como resposta
        if ($resultado) {
            if (isset($resultado['redirect_url'])) {
                header('Location: ' . $resultado['redirect_url']);
                exit;
            }
            
            plataforma_gateways_resposta_sucesso($resultado);
        }
    } catch (Exception $e) {
        plataforma_gateways_log(Array(
            'gateway' => 'module',
            'endpoint' => $modulo_id . '/' . $endpoint,
            'status' => 'error',
            'message' => 'Erro ao executar função do módulo',
            'data' => Array('error' => $e->getMessage()),
        ));
        plataforma_gateways_500('Module execution error');
    }
    
    // Se chegou aqui sem resultado, retornar sucesso genérico
    plataforma_gateways_resposta_sucesso();
}

// =========================== ROUTER PRINCIPAL ===========================

/**
 * Inicializa a plataforma de gateways
 */
function plataforma_gateways_start() {
    global $_GESTOR;
    
    // Definir tempo máximo de execução
    set_time_limit(GATEWAYS_MAX_EXECUTION_TIME);
    
    // Verificar rate limiting
    $client_ip = $_SERVER['REMOTE_ADDR'];
    if (!plataforma_gateways_rate_limit($client_ip)) {
        plataforma_gateways_log(Array(
            'gateway' => 'system',
            'endpoint' => 'rate_limit',
            'status' => 'warning',
            'message' => 'Rate limit excedido',
            'data' => Array('ip' => $client_ip),
        ));
        plataforma_gateways_429();
    }
    
    // Obter segmentos do caminho
    // Formato legacy:  /_gateways/{gateway}/{endpoint}          — ex: /_gateways/paypal/webhook
    // Formato modular: /_gateways/{module_id}/{gateway}/{endpoint} — ex: /_gateways/pro-manager/paypal/webhook
    
    // Gateways conhecidos: drivers de pagamentos-gateways.php (REQ-301) + legados sem driver.
    // Se o primeiro segmento NÃO é um gateway conhecido, é um module_id:
    // /_gateways/{module_id}/{gateway}/{endpoint}
    $known_gateways = plataforma_gateways_conhecidos();
    $rota = plataforma_gateways_resolver_rota($_GESTOR['caminho'] ?? Array(), $known_gateways);
    $gateway = $rota['gateway'];
    $endpoint = $rota['endpoint'];
    $modulo_id = $rota['modulo'];
    
    // Armazenar contexto de módulo para uso pelas funções handlers
    $_GESTOR['plataforma-gateways-modulo'] = $modulo_id;
    
    // Verificar se há gateway/módulo especificado
    if (empty($gateway)) {
        plataforma_gateways_resposta_sucesso(Array(
            'service' => 'Conn2Flow Payment Gateways Platform',
            'version' => '2.1.0',
            'endpoints' => Array(
                'paypal_legacy' => '/_gateways/paypal/{webhook|return|cancel}',
                'paypal_module' => '/_gateways/{module_id}/paypal/{webhook|return|cancel}',
                'gateway_legacy' => '/_gateways/{gateway}/{webhook|return|cancel}',
                'gateway_module' => '/_gateways/{module_id}/{gateway}/{webhook|return|cancel}',
                'modules' => '/_gateways/{module_id}/{endpoint}',
            ),
        ));
    }
    
    // Se módulo foi identificado e o segmento seguinte NÃO é um gateway conhecido,
    // trata como endpoint direto do módulo: /_gateways/{module_id}/{endpoint}[/{sub}]
    if (!empty($modulo_id) && !in_array($gateway, $known_gateways)) {
        plataforma_gateways_modulo_direto($modulo_id, $gateway);
    }
    
    // Roteamento por gateway
    switch ($gateway) {
        case 'paypal':
            switch ($endpoint) {
                case 'webhook':
                    plataforma_gateways_paypal_webhook();
                    break;
                    
                case 'return':
                    plataforma_gateways_paypal_return();
                    break;
                    
                case 'cancel':
                    plataforma_gateways_paypal_cancel();
                    break;
                    
                default:
                    // Endpoint desconhecido do PayPal
                    plataforma_gateways_log(Array(
                        'gateway' => 'paypal',
                        'endpoint' => $endpoint,
                        'status' => 'error',
                        'message' => 'Endpoint não encontrado',
                    ));
                    plataforma_gateways_404('PayPal endpoint not found');
            }
            break;
            
        case 'stripe':
            switch ($endpoint) {
                case 'webhook':
                    plataforma_gateways_stripe_webhook();
                    break;

                default:
                    plataforma_gateways_log(Array(
                        'gateway' => 'stripe',
                        'endpoint' => $endpoint,
                        'status' => 'error',
                        'message' => 'Endpoint não encontrado',
                    ));
                    plataforma_gateways_404('Stripe endpoint not found');
            }
            break;
            
        case 'pagbank':
        case 'pagseguro':
            // TODO: Implementar handlers do PagBank/PagSeguro
            plataforma_gateways_404('PagBank gateway not implemented yet');
            break;
            
        default:
            // REQ-301: driver registrado sem handler dedicado (ex.: mercadopago).
            if (in_array($gateway, $known_gateways, true)) {
                switch ($endpoint) {
                    case 'webhook':
                        plataforma_gateways_webhook_universal($gateway);
                        break;
                    case 'return':
                    case 'cancel':
                    case 'pending':
                        plataforma_gateways_retorno_universal($gateway, $endpoint);
                        break;
                    default:
                        plataforma_gateways_log(Array(
                            'gateway' => $gateway,
                            'endpoint' => $endpoint,
                            'status' => 'error',
                            'message' => 'Endpoint não encontrado',
                        ));
                        plataforma_gateways_404('Gateway endpoint not found');
                }
                break;
            }

            // Tentar como módulo direto
            plataforma_gateways_modulo_direto($gateway, $endpoint);
    }
}

// =========================== INICIAR PLATAFORMA ===========================

// Testes unitários incluem o controlador só para exercitar as funções puras.
if (!defined('PLATAFORMA_GATEWAYS_SEM_INICIAR')) {
    plataforma_gateways_start();
}

?>
