<?php
/**
 * Biblioteca de Autenticação de Dois Fatores (2FA)
 *
 * Implementa TOTP (RFC 6238 / RFC 4226) compatível com aplicativos autenticadores
 * (Google Authenticator, Authy, etc.) e o fluxo alternativo de código por e-mail.
 *
 * @package Conn2Flow
 * @subpackage Bibliotecas
 * @version 1.1.0
 */

require_once __DIR__ . '/administracao-vinculo.php';

global $_GESTOR;

$_GESTOR['biblioteca-2fa'] = Array(
    'versao' => '1.1.0',
);

// ===== Constantes internas

if(!defined('TWO_FACTOR_BASE32_ALPHABET')){
    define('TWO_FACTOR_BASE32_ALPHABET', 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567');
}

// ===== Helpers Base32 (sem dependência de extensões externas)

/**
 * Codifica uma string binária em Base32 (RFC 4648, sem padding).
 *
 * @param string $data Dados binários.
 * @return string Texto Base32.
 */
function two_factor_base32_encode($data){
    if($data === '' || $data === null) return '';

    $binary = '';
    $tamanho = strlen($data);
    for($i = 0; $i < $tamanho; $i++){
        $binary .= str_pad(decbin(ord($data[$i])), 8, '0', STR_PAD_LEFT);
    }

    $saida = '';
    foreach(str_split($binary, 5) as $bloco){
        $bloco = str_pad($bloco, 5, '0', STR_PAD_RIGHT);
        $saida .= TWO_FACTOR_BASE32_ALPHABET[bindec($bloco)];
    }

    return $saida;
}

/**
 * Decodifica uma string Base32 (RFC 4648) para binário.
 *
 * @param string $b32 Texto Base32.
 * @return string Dados binários.
 */
function two_factor_base32_decode($b32){
    $b32 = strtoupper((string)$b32);
    $b32 = preg_replace('/[^A-Z2-7]/', '', $b32);
    if($b32 === '') return '';

    $binary = '';
    $tamanho = strlen($b32);
    for($i = 0; $i < $tamanho; $i++){
        $pos = strpos(TWO_FACTOR_BASE32_ALPHABET, $b32[$i]);
        if($pos === false) continue;
        $binary .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
    }

    $saida = '';
    foreach(str_split($binary, 8) as $byte){
        if(strlen($byte) < 8) break; // descarta bits remanescentes incompletos
        $saida .= chr(bindec($byte));
    }

    return $saida;
}

// ===== Funções principais

/**
 * Gera um segredo TOTP aleatório em Base32.
 *
 * @param int $length Quantidade de caracteres Base32 (padrão 16 = 80 bits).
 * @return string Segredo Base32.
 */
function two_factor_generate_secret($length = 16){
    $length = (int)$length;
    if($length < 16) $length = 16;

    $secret = '';
    $max = strlen(TWO_FACTOR_BASE32_ALPHABET) - 1;
    for($i = 0; $i < $length; $i++){
        $secret .= TWO_FACTOR_BASE32_ALPHABET[random_int(0, $max)];
    }

    return $secret;
}

/**
 * Monta a URI otpauth:// para renderização em QR Code.
 *
 * Formato: otpauth://totp/Conn2Flow:[email]?secret=[secret]&issuer=Conn2Flow
 *
 * @param string $email E-mail / conta do usuário (rótulo da conta).
 * @param string $secret Segredo Base32.
 * @return string URI otpauth.
 */
function two_factor_get_qr_code($email, $secret){
    $issuer = 'Conn2Flow';
    $label = rawurlencode($issuer) . ':' . rawurlencode($email);

    return 'otpauth://totp/' . $label
        . '?secret=' . rawurlencode($secret)
        . '&issuer=' . rawurlencode($issuer)
        . '&algorithm=SHA1&digits=6&period=30';
}

/**
 * Calcula um código HOTP (RFC 4226) para um contador específico.
 *
 * @param string $secret Segredo Base32.
 * @param int $counter Contador (no TOTP é floor(time()/30)).
 * @return string Código de 6 dígitos.
 */
function two_factor_hotp($secret, $counter){
    $key = two_factor_base32_decode($secret);
    if($key === '') return '';

    // Contador de 8 bytes big-endian (32 bits altos zerados, 32 baixos = counter).
    $binCounter = pack('N*', 0, (int)$counter);

    $hash = hash_hmac('sha1', $binCounter, $key, true);
    $offset = ord($hash[strlen($hash) - 1]) & 0x0F;

    $truncated = (
        ((ord($hash[$offset]) & 0x7F) << 24) |
        ((ord($hash[$offset + 1]) & 0xFF) << 16) |
        ((ord($hash[$offset + 2]) & 0xFF) << 8) |
        (ord($hash[$offset + 3]) & 0xFF)
    );

    $code = $truncated % 1000000;

    return str_pad((string)$code, 6, '0', STR_PAD_LEFT);
}

/**
 * Valida um código TOTP informado pelo usuário, com tolerância de ±1 ciclo de 30s.
 *
 * Só confere o cálculo: o mesmo código passa de novo na janela dele. Para autorizar qualquer coisa numa conta com
 * aplicativo ativo, use `two_factor_totp_aceitar()`; para ligar um aplicativo novo, `two_factor_app_ligar()`.
 *
 * @param string $secret Segredo Base32 do usuário.
 * @param string $code Código de 6 dígitos informado.
 * @return bool true se o código for válido na janela de tempo.
 */
function two_factor_validate_code($secret, $code){
    return two_factor_totp_passo($secret, $code) !== null;
}

/**
 * Passo de 30 segundos a que o código TOTP pertence, com a tolerância de ±1 passo.
 *
 * @return int|null `null` quando o código não vale agora.
 */
function two_factor_totp_passo($secret, $code): ?int {
    $code = preg_replace('/\D/', '', (string)$code);
    if(strlen($code) !== 6) return null;
    if($secret === '' || $secret === null) return null;

    $timeSlice = (int) floor(time() / 30);

    for($offset = -1; $offset <= 1; $offset++){
        $calculado = two_factor_hotp($secret, $timeSlice + $offset);
        if($calculado !== '' && hash_equals($calculado, $code)) return $timeSlice + $offset;
    }

    return null;
}

/**
 * REQ-377: confere e gasta o código do aplicativo da conta. O passo usado, e os anteriores a ele, não valem de novo.
 *
 * A escrita é condicional: dois pedidos simultâneos com o mesmo código não passam os dois. A segunda ação em 30 segundos
 * precisa do código seguinte, e quem mostra o erro deve dizer isso.
 */
function two_factor_totp_aceitar($id_usuarios, $codigo): bool {
    $onde = "WHERE id_usuarios='" . (int)$id_usuarios . "'";
    $conta = banco_select(Array('unico' => true, 'tabela' => 'usuarios', 'campos' => Array('two_factor_secret'), 'extra' => $onde));
    $segredo = (string)($conta['two_factor_secret'] ?? '');
    $passo = two_factor_totp_passo($segredo, $codigo);
    if($passo === null) return false;

    // Só a lista de colunas lida, e sem esta, prova que a migração está pendente: aí vale a conferência de antes.
    $colunas = array_column(banco_campos_nomes('usuarios'), 'Field');
    if($colunas && !in_array('two_factor_ultimo_passo', $colunas, true)) return true;

    return banco_query("UPDATE usuarios SET two_factor_ultimo_passo=" . $passo . " " . $onde . " AND two_factor_secret='" . banco_escape_field($segredo) . "'"
        . " AND (two_factor_ultimo_passo IS NULL OR two_factor_ultimo_passo<" . $passo . ")") !== false && banco_linhas_afetadas() === 1;
}

/**
 * REQ-377: liga o aplicativo na conta, em matrícula ou troca: fator, segredo, códigos de recuperação e passo usado, de uma vez.
 *
 * Quem chama já conferiu a senha e, na troca, o fator anterior. A gravação só acontece se a conta ainda estiver como
 * `$anterior` diz: duas matrículas ou trocas simultâneas não se sobrepõem.
 *
 * @param string $segredo Segredo novo, em Base32.
 * @param string $codigo Código gerado com o segredo novo.
 * @param array $hashes Hashes dos códigos de recuperação novos; substituem os antigos.
 * @param array|null $anterior `null` exige conta sem fator; senão `['tipo' => two_factor_type, 'segredo' => two_factor_secret]` lidos da conta.
 */
function two_factor_app_ligar($id_usuarios, $segredo, $codigo, array $hashes, ?array $anterior = null): bool {
    $passo = two_factor_totp_passo($segredo, $codigo);
    if($passo === null || (int)$id_usuarios <= 0) return false;

    $colunas = array_column(banco_campos_nomes('usuarios'), 'Field');
    if(!in_array('two_factor_secret', $colunas, true)) return false;
    $campos = "two_factor_enabled=1, two_factor_type='app', two_factor_secret='" . banco_escape_field((string)$segredo) . "', two_factor_email_code=''";
    if(in_array('two_factor_recovery_codes', $colunas, true)) $campos .= ", two_factor_recovery_codes='" . banco_escape_field(json_encode(array_values($hashes))) . "'";
    if(in_array('two_factor_ultimo_passo', $colunas, true)) $campos .= ', two_factor_ultimo_passo=' . $passo;

    $condicao = $anterior === null ? '(two_factor_enabled IS NULL OR two_factor_enabled=0)'
        : "two_factor_enabled=1 AND COALESCE(two_factor_type,'')='" . banco_escape_field((string)($anterior['tipo'] ?? '')) . "'"
            . " AND COALESCE(two_factor_secret,'')='" . banco_escape_field((string)($anterior['segredo'] ?? '')) . "'";
    $ligou = banco_query('UPDATE usuarios SET ' . $campos . " WHERE id_usuarios='" . (int)$id_usuarios . "' AND " . $condicao) !== false && banco_linhas_afetadas() === 1;
    if($ligou) admin_esquecer();

    return $ligou;
}

/**
 * Gera um código numérico de 6 dígitos, grava-o no usuário com validade de 5
 * minutos e o envia por e-mail HTML.
 *
 * @param int $usuario_id ID do usuário (coluna id_usuarios).
 * @param string $email E-mail de destino.
 * @return bool true se o e-mail foi enviado.
 */
function two_factor_email_send_code($usuario_id, $email){
    global $_GESTOR;

    $usuario_id = (int)$usuario_id;
    $codigo = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $expira = date('Y-m-d H:i:s', time() + 300); // 5 minutos

    // ===== Persistir código e expiração no usuário

    banco_update_campo('two_factor_email_code', $codigo);
    banco_update_campo('two_factor_email_expire', $expira);
    banco_update_executar('usuarios', "WHERE id_usuarios='" . $usuario_id . "'");

    // ===== Montar e enviar o e-mail

    gestor_incluir_biblioteca('comunicacao');

    $assunto = 'Conn2Flow - Código de verificação (2FA)';
    $html = ''
        . '<h2>Código de verificação</h2>'
        . '<p>Use o código abaixo para concluir o seu login. Ele expira em 5 minutos.</p>'
        . '<p style="font-size:28px;font-weight:bold;letter-spacing:6px;">' . $codigo . '</p>'
        . '<p>Se você não tentou acessar a sua conta, ignore este e-mail.</p>';

    $enviado = comunicacao_email(Array(
        'destinatarios' => Array(
            Array('email' => $email),
        ),
        'mensagem' => Array(
            'assunto' => $assunto,
            'html' => $html,
        ),
    ));

    return $enviado ? true : false;
}

/**
 * Valida o código 2FA enviado por e-mail, conferindo valor e prazo de validade.
 * Em caso de sucesso, limpa o código para impedir reutilização.
 *
 * @param int $usuario_id ID do usuário (coluna id_usuarios).
 * @param string $code Código de 6 dígitos informado.
 * @return bool true se o código for válido e estiver dentro do prazo.
 */
function two_factor_email_validate($usuario_id, $code){
    $usuario_id = (int)$usuario_id;
    $code = preg_replace('/\D/', '', (string)$code);
    if(strlen($code) !== 6) return false;

    $usuario = banco_select(Array(
        'unico' => true,
        'tabela' => 'usuarios',
        'campos' => Array(
            'two_factor_email_code',
            'two_factor_email_expire',
        ),
        'extra' => "WHERE id_usuarios='" . $usuario_id . "'",
    ));

    if(!$usuario) return false;

    $armazenado = isset($usuario['two_factor_email_code']) ? (string)$usuario['two_factor_email_code'] : '';
    $expira = isset($usuario['two_factor_email_expire']) ? $usuario['two_factor_email_expire'] : null;

    if($armazenado === '' || empty($expira)) return false;
    if(strtotime($expira) < time()) return false;
    if(!hash_equals($armazenado, $code)) return false;

    // ===== Consumir o código (evita reuso)

    banco_update_campo('two_factor_email_code', '');
    banco_update_executar('usuarios', "WHERE id_usuarios='" . $usuario_id . "'");

    return true;
}

// ===== Segundo fator no login do app (REQ-406 / BATCH-416)
//
// A API não tem sessão: o desafio pendente fica em `oauth2_tokens`, com `tipo` próprio. Nenhum validador de token
// o aceita (eles exigem `access` ou `refresh`), ele não conta no limite de sessões e a limpeza de expirados já o
// recolhe. O `tipo` guarda as tentativas que restam, então gastar uma tentativa é uma troca atômica de valor.

if(!defined('TWO_FACTOR_DESAFIO_TIPO')){
    define('TWO_FACTOR_DESAFIO_TIPO', 'desafio-2fa:');
    define('TWO_FACTOR_DESAFIO_VALIDADE', 300);
}

/**
 * REQ-377: a política de administradores alcança esta conta? Não olha se a política está ligada.
 *
 * Alcança a conta própria e ativa com perfil administrativo, mesmo sem vínculo, ou com vínculo em vigor. Membro de equipe,
 * conta de host e consumidor ficam de fora.
 *
 * @return bool|null `null` quando não deu para ler: trate como alcançada.
 */
function two_factor_admin_alvo($id_usuarios): ?bool {
    try {
        $conta = admin_conta((int)$id_usuarios);
        // Vínculo ilegível em perfil comum não dá poder sobre a instalação, então não tranca a conta.
        return admin_conta_propria($conta) && (admin_conta_administrativa($conta) || admin_vinculo_ler((int)$id_usuarios) === 'ativo');
    } catch(Throwable $e){
        return null;
    }
}

/**
 * Diz se a conta precisa do segundo fator para entrar. Mesmo critério do login web
 * (`perfil_usuario_2fa_interceptar()`): ativado na conta ou `AUTH_2FA_REQUIRED=true` na instalação.
 *
 * REQ-377: administrador alcançado pela política só passa com aplicativo. Sem fator, ou com fator por e-mail, o modo é `setup`.
 *
 * @param int $id_usuarios Conta.
 * @return array{exigido:bool,modo:string,tipo:string,admin:bool,fator_atual:string} `modo`: `verify`, `setup` (exigido e
 *               ainda não configurado), `indisponivel` (não deu para ler a conta: trate como exigido) ou vazio. `tipo`: fator
 *               a conferir em `verify`. `admin`: a política de administradores alcança a conta. `fator_atual`: `app`, `email`
 *               ou vazio, o que está ativo na conta, mesmo quando não basta.
 */
function two_factor_exigencia($id_usuarios){
    $dados = banco_select(Array(
        'unico' => true,
        'tabela' => 'usuarios',
        'campos' => Array('two_factor_enabled', 'two_factor_type'),
        'extra' => "WHERE id_usuarios='" . (int)$id_usuarios . "'",
    ));

    // Só a lista de colunas lida, e sem esta, prova que a migração está pendente e ninguém tem segundo fator. Qualquer
    // outra falha, inclusive a da própria lista, não libera.
    $colunas = $dados ? Array() : array_column(banco_campos_nomes('usuarios'), 'Field');
    if(!$dados && (!$colunas || in_array('two_factor_enabled', $colunas, true))){
        return Array('exigido' => true, 'modo' => 'indisponivel', 'tipo' => '', 'admin' => false, 'fator_atual' => '');
    }

    $fator = $dados && !empty($dados['two_factor_enabled']) ? (($dados['two_factor_type'] ?? '') === 'email' ? 'email' : 'app') : '';
    $admin = two_factor_politica_admin() ? two_factor_admin_alvo($id_usuarios) : false;
    if($admin === null) return Array('exigido' => true, 'modo' => 'indisponivel', 'tipo' => '', 'admin' => true, 'fator_atual' => $fator);

    $comum = Array('admin' => $admin, 'fator_atual' => $fator);
    if($fator !== '' && (!$admin || $fator === 'app')) return Array('exigido' => true, 'modo' => 'verify', 'tipo' => $fator) + $comum;

    $exigido = $admin || (($_ENV['AUTH_2FA_REQUIRED'] ?? 'false') === 'true');

    return Array('exigido' => $exigido, 'modo' => $exigido ? 'setup' : '', 'tipo' => '') + $comum;
}

/**
 * Tentativas de um desafio do app: `AUTH_2FA_MAX_ATTEMPTS`, padrão 5. Aqui o `0`, que na web desliga o limite,
 * também vale 5: sem sessão de navegador, um desafio sem limite seria adivinhável.
 */
function two_factor_desafio_tentativas(){
    $valor = $_ENV['AUTH_2FA_MAX_ATTEMPTS'] ?? '5';
    $valor = is_numeric($valor) ? (int)$valor : 5;

    return $valor > 0 ? min($valor, 100) : 5;
}

/**
 * Assinatura que prende o desafio à conta e ao estado dela: trocar a senha ou o segundo fator o invalida.
 *
 * @return string Vazio quando a conta não pode ser lida, não está ativa ou não tem segundo fator configurado.
 */
function two_factor_desafio_assinatura($pubID, $id_usuarios){
    global $_CONFIG;

    $conta = banco_select(Array(
        'unico' => true,
        'tabela' => 'usuarios',
        'campos' => Array('senha', 'status', 'two_factor_enabled', 'two_factor_type', 'two_factor_secret'),
        'extra' => "WHERE id_usuarios='" . (int)$id_usuarios . "'",
    ));

    if(!$conta || $conta['status'] !== 'A' || empty($conta['two_factor_enabled'])) return '';

    return hash_hmac($_CONFIG['usuario-hash-algo'], json_encode(Array(
        TWO_FACTOR_DESAFIO_TIPO, (string)$pubID, (int)$id_usuarios, (string)$conta['senha'],
        (string)$conta['two_factor_type'], (string)$conta['two_factor_secret'],
    )), $_CONFIG['usuario-hash-password']);
}

/**
 * Abre o desafio depois do primeiro fator conferido. O desafio anterior da conta deixa de valer: é apagado aqui e,
 * se dois logins simultâneos gravarem duas linhas, `two_factor_desafio_ler()` só aceita a mais nova.
 *
 * @param int $id_usuarios Conta com o segundo fator configurado.
 * @return string|false Código do desafio, que não serve como token, ou false.
 */
function two_factor_desafio_abrir($id_usuarios){
    gestor_incluir_biblioteca(Array('seguranca', 'ip'));

    $id_usuarios = (int)$id_usuarios;
    $desafio = seguranca_token_aleatorio(32);
    $assinatura = two_factor_desafio_assinatura($desafio, $id_usuarios);
    if($id_usuarios <= 0 || $assinatura === '') return false;

    banco_delete('oauth2_tokens', "WHERE (id_usuarios='" . $id_usuarios . "' OR expiration < " . time() . ")"
        . " AND tipo LIKE '" . TWO_FACTOR_DESAFIO_TIPO . "%'");

    banco_insert_name_campo('id_usuarios', $id_usuarios);
    // Só o hash fica no banco: quem ler a tabela não consegue responder ao desafio.
    banco_insert_name_campo('pubID', hash('sha256', $desafio));
    banco_insert_name_campo('pubIDValidation', $assinatura);
    banco_insert_name_campo('expiration', time() + TWO_FACTOR_DESAFIO_VALIDADE);
    banco_insert_name_campo('ip', (string)ip_get());
    banco_insert_name_campo('user_agent', $_SERVER['HTTP_USER_AGENT'] ?? '');
    banco_insert_name_campo('tipo', TWO_FACTOR_DESAFIO_TIPO . two_factor_desafio_tentativas());

    return banco_insert_name(banco_insert_name_campos(), 'oauth2_tokens') === false ? false : $desafio;
}

/**
 * Lê um desafio aberto. Desconhecido, vencido, usado, esgotado ou de conta alterada: null, sem distinguir.
 *
 * @return array|null `id_oauth2_tokens`, `id_usuarios`, `restantes`.
 */
function two_factor_desafio_ler($desafio){
    if(!is_string($desafio) || !preg_match('/^[A-Za-z0-9_-]{20,100}$/D', $desafio)) return null;

    $linha = banco_select(Array(
        'unico' => true,
        'tabela' => 'oauth2_tokens',
        'campos' => Array('id_oauth2_tokens', 'id_usuarios', 'pubIDValidation', 'expiration', 'tipo'),
        'extra' => "WHERE pubID='" . hash('sha256', $desafio) . "' AND tipo LIKE '" . TWO_FACTOR_DESAFIO_TIPO . "%'",
    ));
    if(!$linha || (int)$linha['expiration'] <= time()) return null;

    $ultimo = banco_select(Array(
        'unico' => true,
        'tabela' => 'oauth2_tokens',
        'campos' => Array('id_oauth2_tokens'),
        'extra' => "WHERE id_usuarios='" . (int)$linha['id_usuarios'] . "' AND tipo LIKE '" . TWO_FACTOR_DESAFIO_TIPO . "%' ORDER BY id_oauth2_tokens DESC LIMIT 1",
    ));
    if(!$ultimo || (int)$ultimo['id_oauth2_tokens'] !== (int)$linha['id_oauth2_tokens']) return null;

    $restantes = (int)substr((string)$linha['tipo'], strlen(TWO_FACTOR_DESAFIO_TIPO));
    $assinatura = two_factor_desafio_assinatura($desafio, $linha['id_usuarios']);
    if($restantes < 1 || $assinatura === '' || !hash_equals($assinatura, (string)$linha['pubIDValidation'])) return null;

    return Array('id_oauth2_tokens' => (int)$linha['id_oauth2_tokens'], 'id_usuarios' => (int)$linha['id_usuarios'], 'restantes' => $restantes);
}

/**
 * Confere o código de um desafio. A tentativa é gasta antes da conferência e o acerto apaga o desafio, as duas
 * coisas por escrita condicional: pedidos simultâneos não ganham tentativas nem usam o mesmo desafio duas vezes.
 *
 * @param array  $aberto Retorno de `two_factor_desafio_ler()`.
 * @param string $codigo Código do aplicativo, do e-mail ou de recuperação.
 * @return array{ok:bool,restantes:int}
 */
function two_factor_desafio_responder($aberto, $codigo){
    $id = (int)$aberto['id_oauth2_tokens'];
    $id_usuarios = (int)$aberto['id_usuarios'];
    $restantes = (int)$aberto['restantes'] - 1;
    $recusa = Array('ok' => false, 'restantes' => $restantes);

    banco_update("tipo='" . TWO_FACTOR_DESAFIO_TIPO . $restantes . "'", 'oauth2_tokens',
        "WHERE id_oauth2_tokens='" . $id . "' AND tipo='" . TWO_FACTOR_DESAFIO_TIPO . ($restantes + 1) . "'");
    if(banco_linhas_afetadas() !== 1) return $recusa; // Outro pedido gastou esta tentativa.

    if(!two_factor_conferir_codigo($id_usuarios, $codigo)){
        // Esgotou: o código por e-mail ainda válido também é descartado, como no login web.
        if($restantes < 1){
            banco_update("two_factor_email_code=''", 'usuarios', "WHERE id_usuarios='" . $id_usuarios . "'");
        }
        return $recusa;
    }

    // Os mais antigos saem antes: sem o mais novo, um deles voltaria a valer.
    if(banco_delete('oauth2_tokens', "WHERE id_usuarios='" . $id_usuarios . "' AND id_oauth2_tokens<'" . $id . "' AND tipo LIKE '" . TWO_FACTOR_DESAFIO_TIPO . "%'") === false) return $recusa;
    banco_delete('oauth2_tokens', "WHERE id_oauth2_tokens='" . $id . "' AND tipo LIKE '" . TWO_FACTOR_DESAFIO_TIPO . "%'");

    return Array('ok' => banco_linhas_afetadas() === 1, 'restantes' => $restantes);
}

/** Confere o código do método da conta e, se falhar, tenta o código de recuperação de uso único. */
function two_factor_conferir_codigo($id_usuarios, $codigo){
    if(!is_string($codigo) || trim($codigo) === '' || strlen($codigo) > 64) return false;

    $id_usuarios = (int)$id_usuarios;
    $conta = banco_select(Array(
        'unico' => true,
        'tabela' => 'usuarios',
        'campos' => Array('two_factor_type'),
        'extra' => "WHERE id_usuarios='" . $id_usuarios . "'",
    ));
    if(!$conta) return false;

    $valido = $conta['two_factor_type'] === 'email'
        ? two_factor_email_validate($id_usuarios, $codigo)
        : two_factor_totp_aceitar($id_usuarios, $codigo);

    return $valido || two_factor_recuperacao_consumir($id_usuarios, $codigo);
}

/** O código recusado é do aplicativo da conta e ainda está na janela dele? Então já foi usado: basta esperar o próximo. */
function two_factor_codigo_repetido($id_usuarios, $codigo): bool {
    if(!is_string($codigo) || strlen($codigo) > 64) return false;
    $conta = banco_select(Array('unico' => true, 'tabela' => 'usuarios', 'campos' => Array('two_factor_type', 'two_factor_secret'), 'extra' => "WHERE id_usuarios='" . (int)$id_usuarios . "'"));

    return $conta && $conta['two_factor_type'] !== 'email' && two_factor_validate_code($conta['two_factor_secret'], $codigo);
}

/** Gasta um código de recuperação; a escrita condicional impede o mesmo código em dois pedidos simultâneos. */
function two_factor_recuperacao_consumir($id_usuarios, $codigo){
    gestor_incluir_biblioteca('usuario');
    if(!usuario_recovery_codes_disponivel()) return false;

    $onde = "WHERE id_usuarios='" . (int)$id_usuarios . "'";
    $conta = banco_select(Array('unico' => true, 'tabela' => 'usuarios', 'campos' => Array('two_factor_recovery_codes'), 'extra' => $onde));
    $gravado = (string)($conta['two_factor_recovery_codes'] ?? '');
    $hashes = json_decode($gravado, true);
    if(!is_array($hashes)) return false;

    $resultado = usuario_recovery_code_consumir($codigo, $hashes);
    if(!$resultado['valido']) return false;

    banco_update("two_factor_recovery_codes='" . banco_escape_field(json_encode(array_values($resultado['restantes']))) . "'",
        'usuarios', $onde . " AND two_factor_recovery_codes='" . banco_escape_field($gravado) . "'");

    return banco_linhas_afetadas() === 1;
}

// ===== Limite, acessos e aviso ao titular (REQ-377 / BATCH-387)

/**
 * Limite de códigos errados da conta: 10 em 15 minutos, de qualquer IP, somando navegador, app e linha de comando.
 *
 * Só consulta ou registra. Para conferir um código, use `two_factor_limite_reservar()`, que não deixa pedidos simultâneos passarem
 * juntos. Vale depois do primeiro fator, para ninguém trancar a conta alheia.
 *
 * @return bool|null `true` dentro do limite, `false` no limite, `null` quando não deu para contar: recuse.
 */
function two_factor_limite($id_usuarios, bool $registrar_falha = false): ?bool {
    require_once __DIR__ . '/autenticacao.php';

    return autenticacao_limite_tentativas('2fa:' . (int)$id_usuarios, $registrar_falha, false);
}

/**
 * Reserva uma tentativa no limite da conta antes de conferir o código. O erro não precisa ser registrado; no acerto, chame
 * `two_factor_limite_devolver()`.
 *
 * @return bool|null `true` pode conferir, `false` no limite, `null` quando não deu para contar: recuse.
 */
function two_factor_limite_reservar($id_usuarios): ?bool {
    require_once __DIR__ . '/autenticacao.php';

    return autenticacao_limite_reservar('2fa:' . (int)$id_usuarios, false);
}

/** O código estava certo: a tentativa reservada deixa de contar. */
function two_factor_limite_devolver($id_usuarios): void {
    require_once __DIR__ . '/autenticacao.php';
    autenticacao_limite_devolver('2fa:' . (int)$id_usuarios, false);
}

/** Zera o limite da conta, na recuperação pelo servidor. */
function two_factor_limite_limpar($id_usuarios): bool {
    require_once __DIR__ . '/autenticacao.php';
    $arquivo = autenticacao_limite_arquivo('2fa:' . (int)$id_usuarios, false);

    return !file_exists($arquivo) || @unlink($arquivo);
}

/**
 * Encerra os acessos abertos da conta: sessões do navegador, app e canal distribuído. As chaves de API ficam.
 *
 * Chame na mesma transação da mudança do fator e desfaça tudo se devolver `false`.
 *
 * @param string|null $manter_pubID Sessão do navegador que continua: a de quem fez a mudança. Vazio encerra todas.
 */
function two_factor_encerrar_acessos($id_usuarios, ?string $manter_pubID = null): bool {
    $onde = " WHERE id_usuarios='" . (int)$id_usuarios . "'";
    $menos = (string)$manter_pubID === '' ? '' : " AND pubID<>'" . banco_escape_field((string)$manter_pubID) . "'";

    return banco_query('DELETE FROM usuarios_tokens' . $onde . $menos) !== false && banco_query('DELETE FROM oauth2_tokens' . $onde) !== false;
}

/**
 * Avisa o titular de uma mudança no segundo fator e a registra no histórico da conta e na auditoria.
 *
 * Chame depois de confirmada a mudança, fora da transação: aviso que não sai nunca a desfaz. O texto vem das variáveis
 * `two-factor-mail-subject` e `two-factor-mail-<evento>` do módulo `perfil-usuario`; o corpo, do componente
 * `layout-email-segundo-fator`. Nada aqui leva código, segredo, IP ou link.
 *
 * @param string $evento `ativado`, `trocado`, `desativado`, `codigo-usado`, `codigos-refeitos` ou `recuperado`.
 * @return bool O e-mail foi aceito para envio. Em `false`, quem chama diz na tela que o aviso não saiu.
 */
function two_factor_notificar($id_usuarios, string $evento, string $motivo = ''): bool {
    $id_usuarios = (int)$id_usuarios;
    $enviado = false;

    try {
        gestor_incluir_biblioteca(Array('modelo', 'comunicacao', 'interface'));
        $conta = banco_select(Array('unico' => true, 'tabela' => 'usuarios', 'campos' => Array('nome', 'email'), 'extra' => "WHERE id_usuarios='" . $id_usuarios . "'"));
        $texto = static fn($id) => trim((string)gestor_variaveis(Array('modulo' => 'perfil-usuario', 'id' => 'two-factor-mail-' . $id)));
        $mudanca = $texto($evento);

        // Sem os textos (recursos ainda não sincronizados), um e-mail vazio só confundiria.
        if($conta && $mudanca !== '' && $texto('subject') !== '' && existe($conta['email']) && existe(gestor_componente(Array('id' => 'layout-email-segundo-fator')))){
            $enviado = (bool)comunicacao_email(Array(
                'destinatarios' => Array(Array('email' => $conta['email'], 'nome' => $conta['nome'])),
                'mensagem' => Array(
                    'assunto' => $texto('subject'),
                    'htmlLayoutID' => 'layout-email-segundo-fator',
                    'htmlVariaveis' => Array(
                        Array('variavel' => '#nome#', 'valor' => str_replace('[', '&#91;', htmlspecialchars((string)$conta['nome'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'))),
                        Array('variavel' => '#mudanca#', 'valor' => $mudanca),
                        Array('variavel' => '#data#', 'valor' => date('Y-m-d H:i T')),
                        Array('variavel' => '#assinatura#', 'valor' => gestor_componente(Array('id' => 'layout-emails-assinatura'))),
                    ),
                ),
            ));
        }
        if($conta && $mudanca !== '') two_factor_historico($id_usuarios, $mudanca, $motivo);
    } catch(Throwable $e){
        error_log('2FA: aviso ao titular falhou (' . get_class($e) . ')');
    }

    require_once __DIR__ . '/autoridade-administrativa.php';
    autoridade_auditar('segundo-fator', Array('evento' => $evento, 'conta' => $id_usuarios, 'aviso' => $enviado ? 'enviado' : 'nao-enviado'));

    return $enviado;
}

/** Registra no histórico da conta uma mudança de segurança, com o motivo dado na linha de comando. */
function two_factor_historico($id_usuarios, string $mudanca, string $motivo = ''): void {
    gestor_incluir_biblioteca('interface');
    interface_historico_incluir(Array(
        'id_numerico_manual' => (int)$id_usuarios,
        'id_usuarios_manual' => (int)$id_usuarios,
        'modulo_id' => 'perfil-usuario',
        'tabela' => Array('nome' => 'usuarios', 'versao' => 'versao', 'id_numerico' => 'id_usuarios'),
        'alteracoes' => Array(Array('alteracao' => 'two-factor', 'alteracao_txt' => trim($mudanca . ' ' . htmlspecialchars($motivo, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')))),
    ));
}

?>
