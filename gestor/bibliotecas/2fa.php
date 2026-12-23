<?php
/**
 * Biblioteca de Autenticação de Dois Fatores (2FA)
 *
 * Implementa TOTP (RFC 6238 / RFC 4226) compatível com aplicativos autenticadores
 * (Google Authenticator, Authy, etc.) e o fluxo alternativo de código por e-mail.
 *
 * @package Conn2Flow
 * @subpackage Bibliotecas
 * @version 1.0.0
 */

global $_GESTOR;

$_GESTOR['biblioteca-2fa'] = Array(
    'versao' => '1.0.0',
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
 * @param string $secret Segredo Base32 do usuário.
 * @param string $code Código de 6 dígitos informado.
 * @return bool true se o código for válido na janela de tempo.
 */
function two_factor_validate_code($secret, $code){
    $code = preg_replace('/\D/', '', (string)$code);
    if(strlen($code) !== 6) return false;
    if($secret === '' || $secret === null) return false;

    $timeSlice = (int) floor(time() / 30);

    for($offset = -1; $offset <= 1; $offset++){
        $calculado = two_factor_hotp($secret, $timeSlice + $offset);
        if($calculado !== '' && hash_equals($calculado, $code)) return true;
    }

    return false;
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
 * Diz se a conta precisa do segundo fator para entrar. Mesmo critério do login web
 * (`perfil_usuario_2fa_interceptar()`): ativado na conta ou `AUTH_2FA_REQUIRED=true` na instalação.
 *
 * @param int $id_usuarios Conta.
 * @return array{exigido:bool,modo:string,tipo:string} `modo`: `verify`, `setup` (exigido e ainda não configurado),
 *               `indisponivel` (não deu para ler a conta: trate como exigido) ou vazio.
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
        return Array('exigido' => true, 'modo' => 'indisponivel', 'tipo' => '');
    }

    if($dados && !empty($dados['two_factor_enabled'])){
        return Array('exigido' => true, 'modo' => 'verify', 'tipo' => ($dados['two_factor_type'] ?? '') === 'email' ? 'email' : 'app');
    }

    $global = (($_ENV['AUTH_2FA_REQUIRED'] ?? 'false') === 'true');

    return Array('exigido' => $global, 'modo' => $global ? 'setup' : '', 'tipo' => '');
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
        'campos' => Array('two_factor_type', 'two_factor_secret'),
        'extra' => "WHERE id_usuarios='" . $id_usuarios . "'",
    ));
    if(!$conta) return false;

    $valido = $conta['two_factor_type'] === 'email'
        ? two_factor_email_validate($id_usuarios, $codigo)
        : two_factor_validate_code((string)($conta['two_factor_secret'] ?? ''), $codigo);

    return $valido || two_factor_recuperacao_consumir($id_usuarios, $codigo);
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

?>
