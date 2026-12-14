<?php
/**
 * Controlador HTTP do servidor MCP remoto (`/_api/mcp/`) — REQ-356 / BATCH-366 / BL-073.
 *
 * Camada de transporte (Streamable HTTP, sem estado): Origin, método, tamanho do corpo, autenticação por
 * `Authorization: Bearer <PAT>` com escopo `mcp:read`, e escrita da resposta. O protocolo JSON-RPC e as
 * ferramentas moram em `gestor/bibliotecas/mcp.php`.
 *
 * Ordem das checagens: Origin (403) → método (405) → Content-Length (413) → Bearer (401 com
 * `WWW-Authenticate`) → escopo `mcp:read` por `api_exigir_escopo` (403 JSON-RPC com
 * `error="insufficient_scope"`) → só PAT (403) → Accept (406) → corpo real (413) → JSON-RPC.
 *
 * O roteador (`api_route_request` → `api_rota_cobrar_escopo`) já roda as três primeiras etapas e a
 * cobrança do escopo antes de chamar `api_mcp_handle()`, que as repete (segunda linha). Token na query
 * string é recusado (400) pelo roteador antes de tudo.
 */

require_once __DIR__ . '/../../bibliotecas/mcp.php';

/** Corpo máximo aceito (B3): uma mensagem JSON-RPC de ferramenta não chega perto disso. */
const API_MCP_CORPO_MAXIMO = 1048576;

/** Cabeçalhos da requisição com nomes em minúsculas. */
function api_mcp_cabecalhos(): array {
    $cabecalhos = [];
    foreach ($_SERVER as $chave => $valor) {
        if (strpos($chave, 'HTTP_') === 0) $cabecalhos[strtolower(str_replace('_', '-', substr($chave, 5)))] = (string)$valor;
    }
    if (isset($_SERVER['CONTENT_TYPE'])) $cabecalhos['content-type'] = (string)$_SERVER['CONTENT_TYPE'];
    if (isset($_SERVER['CONTENT_LENGTH'])) $cabecalhos['content-length'] = (string)$_SERVER['CONTENT_LENGTH'];
    return $cabecalhos;
}

/** Escreve a resposta e encerra. `$corpo` null = sem corpo (202/405). */
function api_mcp_responder(int $status, ?array $corpo, array $cabecalhos = []): void {
    // O status vem DEPOIS dos cabeçalhos: o PHP troca o código por 401 ao receber `WWW-Authenticate`,
    // o que transformaria a recusa de escopo (403) em falta de credencial.
    foreach ($cabecalhos as $cabecalho) header($cabecalho);
    http_response_code($status);
    if ($corpo === null) {
        header_remove('Content-Type');
    } else {
        header('Content-Type: application/json; charset=UTF-8');
        echo mcp_json($corpo);
    }
    exit;
}

/** O cliente aceita JSON? (A especificação manda o cliente listar application/json e text/event-stream.) */
function api_mcp_aceita_json(?string $accept): bool {
    if ($accept === null || trim($accept) === '') return true;
    return (bool)preg_match('#(^|[\s,])(application/json|application/\*|\*/\*)\s*(;|,|$)#i', $accept);
}

/** 413 com corpo JSON-RPC sem id. */
function api_mcp_recusar_tamanho(): void {
    api_mcp_responder(413, mcp_jsonrpc_erro(null, MCP_ERRO_REQUISICAO, mcp_msg('api-mcp-corpo-grande', ['maximo' => API_MCP_CORPO_MAXIMO])));
}

/**
 * Etapas que não dependem de credencial: Origin (DNS rebinding), método e tamanho declarado do corpo.
 * Encerra a requisição quando alguma falha.
 */
function api_mcp_preliminares(): void {
    $cabecalhos = api_mcp_cabecalhos();

    // DNS rebinding: Origin presente e fora da lista → 403 (corpo JSON-RPC sem id).
    if (!mcp_origem_permitida($cabecalhos['origin'] ?? null, mcp_origens_permitidas())) {
        api_mcp_responder(403, mcp_jsonrpc_erro(null, MCP_ERRO_REQUISICAO, mcp_msg('api-mcp-origem-invalida')));
    }

    // Só POST: sem fluxo SSE por GET nem sessão para encerrar por DELETE.
    if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
        api_mcp_responder(405, null, ['Allow: POST']);
    }

    if ((int)($cabecalhos['content-length'] ?? 0) > API_MCP_CORPO_MAXIMO) api_mcp_recusar_tamanho();
}

/**
 * Bearer em cabeçalho (nunca na URL). Ausente ou inválido → 401 JSON-RPC com `WWW-Authenticate`.
 *
 * @return array Identidade autenticada.
 */
function api_mcp_autenticar(): array {
    $token = api_bearer_token();
    $auth = $token !== null ? api_token_validar_memoizado($token) : false;
    if (!is_array($auth)) {
        $desafio = 'WWW-Authenticate: Bearer realm="conn2flow-mcp"' . ($token !== null ? ', error="invalid_token"' : '');
        api_mcp_responder(401, mcp_jsonrpc_erro(null, MCP_ERRO_AUTENTICACAO, mcp_msg('api-mcp-token-ausente')), [$desafio]);
    }
    return $auth;
}

/**
 * Recusa de escopo no formato do protocolo (B4): 403, corpo JSON-RPC sem id com `error.data.necessario`
 * e, para quem lê o envelope da API, `details.necessario`; cabeçalho `WWW-Authenticate` com
 * `error="insufficient_scope"` (RFC 6750). Usada como `$recusar` de `api_exigir_escopo()`.
 *
 * @param string $escopo   Escopo que faltou.
 * @param string $mensagem Id da variável da mensagem.
 */
function api_mcp_recusar_escopo(string $escopo, string $mensagem = 'api-crud-escopo-insuficiente'): void {
    $corpo = mcp_jsonrpc_erro(null, MCP_ERRO_AUTENTICACAO, mcp_msg($mensagem), ['necessario' => $escopo]);
    $corpo['details'] = ['necessario' => $escopo];
    $escopo_cabecalho = preg_replace('/[^a-z:]/', '', $escopo);
    api_mcp_responder(403, $corpo, ['WWW-Authenticate: Bearer realm="conn2flow-mcp", error="insufficient_scope", scope="' . $escopo_cabecalho . '"']);
}

/**
 * Ponto de entrada da rota `mcp`.
 *
 * @param string|null $corpo  Corpo bruto; null lê `php://input` (no máximo 1 MB).
 * @param string|null $escopo Escopo de entrada declarado pelo roteador (`usuario_api_rota_escopo_exigido('mcp')`);
 *                            null nunca libera: cai em `mcp:read` (negação por padrão).
 */
function api_mcp_handle(?string $corpo = null, ?string $escopo = 'mcp:read'): void {
    gestor_incluir_biblioteca('usuario');

    api_mcp_preliminares();
    $auth = api_mcp_autenticar();

    // Escopo de entrada pelo guarda central da API. PAT legado e tokens OAuth (inclusive `mobile`)
    // não têm `mcp:*` (`usuario_api_escopos_efetivos()`).
    api_exigir_escopo($auth, $escopo ?? 'mcp:read', 'api_mcp_recusar_escopo');

    // Só Personal Access Token: nenhuma outra credencial entra, mesmo que um dia o mapeamento de
    // escopos do OAuth passe a conceder `mcp:*`.
    if (empty($auth['api_token'])) api_mcp_recusar_escopo('mcp:read', 'api-mcp-apenas-pat');

    if (!api_mcp_aceita_json(api_mcp_cabecalhos()['accept'] ?? null)) {
        api_mcp_responder(406, mcp_jsonrpc_erro(null, MCP_ERRO_REQUISICAO, mcp_msg('api-mcp-nao-aceitavel')));
    }

    // O Content-Length pode faltar (chunked) ou mentir: o corpo é lido com teto e medido.
    if ($corpo === null) $corpo = (string)file_get_contents('php://input', false, null, 0, API_MCP_CORPO_MAXIMO + 1);
    if (strlen($corpo) > API_MCP_CORPO_MAXIMO) api_mcp_recusar_tamanho();

    $resposta = mcp_processar($corpo, api_mcp_cabecalhos(), $auth);
    api_mcp_responder($resposta['status'], $resposta['corpo']);
}
