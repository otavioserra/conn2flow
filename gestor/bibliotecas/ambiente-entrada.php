<?php

/**
 * REQ-412: configurações críticas do `.env` e proteção contra ficar sem entrada no painel.
 *
 * Toda tela que grava estas chaves chama `admin_environment_entrada_avaliar()` antes de perguntar qualquer coisa e outra
 * vez com o `.env` travado (`$sobTrava` de `ambiente_env_gravar()`). Saiu do módulo `admin-environment`, que dá o nome às
 * funções, às variáveis e ao filtro, porque a tela de Comunicação grava a mesma `MAIL_REDIRECT_TO`.
 */

require_once __DIR__ . '/autoridade-administrativa.php';

/**
 * REQ-407 e REQ-412: configurações críticas, por assunto, com o valor que a tela mostra quando a chave falta.
 *
 * Pedem a mesma autorização dos segredos (operação `gerenciar-segredos-ambiente` e senha recente): com elas se toma a
 * conta de outra pessoa (destino e remetente dos e-mails, domínio dos links, aplicativo que atesta a identidade) ou se
 * tranca ou se abre o site. O assunto dá nome à variável `critical-effect-*` do resumo.
 *
 * @return array<string,array<string,string>> Assunto => chave => padrão.
 */
function admin_environment_criticas(): array
{
    return [
        'redirect' => ['MAIL_REDIRECT_TO' => '', 'MAIL_REDIRECT_TO_PAUSED' => '', 'APP_ENV' => ''],
        'smtp' => ['EMAIL_HOST' => '', 'EMAIL_PORT' => '587', 'EMAIL_USER' => '', 'EMAIL_SECURE' => ''],
        'email-active' => ['EMAIL_ACTIVE' => 'false'],
        'sender' => ['EMAIL_FROM' => '', 'EMAIL_REPLY_TO' => ''],
        'domains' => ['SITE_PRIMARY_DOMAIN' => '', 'SITE_PARKED_DOMAINS' => ''],
        'restricted' => ['SITE_RESTRICTED_ACCESS' => 'false', 'SITE_RESTRICTED_PROFILES' => ''],
        'signup' => ['SIGNUP_PUBLIC_ENABLED' => 'false'],
        'login' => ['AUTH_METHOD_PASSWORD_ACTIVE' => 'true', 'AUTH_METHOD_EMAIL_ACTIVE' => 'false', 'AUTH_METHOD_GOOGLE_ACTIVE' => 'false', 'AUTH_METHOD_META_ACTIVE' => 'false'],
        'social' => ['OAUTH_GOOGLE_CLIENT_ID' => '', 'OAUTH_META_APP_ID' => ''],
        'second-factor' => ['AUTH_2FA_REQUIRED' => 'false', 'AUTH_2FA_METHOD_APP' => 'true', 'AUTH_2FA_METHOD_EMAIL' => 'true'],
        'captcha' => ['CAPTCHA_PROVIDER' => 'none', 'TURNSTILE_SITE_KEY' => '', 'USUARIO_RECAPTCHA_ACTIVE' => 'false', 'USUARIO_RECAPTCHA_SITE' => '',
            'USUARIO_RECAPTCHA_V2_ACTIVE' => 'false', 'USUARIO_RECAPTCHA_V2_SITE' => ''],
        'sanitize' => ['HTML_SANITIZE' => 'auto', 'HTML_SANITIZE_JS' => 'auto'],
    ];
}

/** @return array<string,string> Chave crítica => valor que a tela mostra quando ela falta. */
function admin_environment_controle_chaves(): array
{
    return array_merge(...array_values(admin_environment_criticas()));
}

/**
 * REQ-412: chave de liga/desliga lida como o runtime a lê, na tela, no resumo e na proteção de entrada. Função PURA.
 *
 * `config.php` aceita `1`, `on`, `yes` e `TRUE`; login, segundo fator e cadastro público só aceitam `true`.
 */
function admin_environment_ligado(array $env, string $chave): bool
{
    $valor = $env[$chave] ?? admin_environment_controle_chaves()[$chave] ?? 'false';
    if (str_starts_with($chave, 'AUTH_')) return $valor === 'true';
    if ($chave === 'SIGNUP_PUBLIC_ENABLED') return trim((string)$valor) === 'true';

    return filter_var($valor, FILTER_VALIDATE_BOOLEAN);
}

/** REQ-412: provedor de CAPTCHA em vigor, como em `config.php`: sem `CAPTCHA_PROVIDER`, vale o reCAPTCHA antigo. Função PURA. */
function admin_environment_captcha_efetivo(array $env): string
{
    if (!empty($env['CAPTCHA_PROVIDER'])) return (string)$env['CAPTCHA_PROVIDER'];

    return admin_environment_ligado($env, 'USUARIO_RECAPTCHA_ACTIVE') ? 'google-recaptcha' : 'none';
}

/**
 * REQ-322: zera o teste do provedor quando ele é desligado ou quando as credenciais salvas mudam.
 *
 * @param array $data Variáveis que o salvamento vai gravar.
 * @param array $atual Valores vigentes no .env.
 */
function admin_environment_oauth_teste_reset(array $data, array $atual): array
{
    $credenciais = [
        'GOOGLE' => ['OAUTH_GOOGLE_CLIENT_ID', 'OAUTH_GOOGLE_CLIENT_SECRET'],
        'META' => ['OAUTH_META_APP_ID', 'OAUTH_META_APP_SECRET'],
    ];
    foreach ($credenciais as $provider => $campos) {
        $chaveAtivo = 'AUTH_METHOD_' . $provider . '_ACTIVE';
        // Salvamento que não toca o provedor (ex.: só idiomas) ou teste que já não vale: nada a gravar.
        $tocado = array_key_exists($chaveAtivo, $data) || array_intersect_key(array_flip($campos), $data);
        if (!$tocado || ($atual['AUTH_METHOD_' . $provider . '_TESTED'] ?? 'false') !== 'true') {
            continue;
        }
        $ativo = (string)($data[$chaveAtivo] ?? ($atual[$chaveAtivo] ?? 'false'));
        $mudou = false;
        foreach ($campos as $campo) {
            if (array_key_exists($campo, $data) && trim((string)$data[$campo]) !== trim((string)($atual[$campo] ?? ''))) {
                $mudou = true;
            }
        }
        if ($ativo !== 'true' || $mudou) {
            $data['AUTH_METHOD_' . $provider . '_TESTED'] = 'false';
        }
    }
    return $data;
}

/**
 * REQ-412: com esta configuração, dá para entrar? Função PURA, com os mesmos critérios das telas de login.
 *
 * O código de e-mail prova a caixa e, para quem usa o e-mail como segundo fator, conclui a entrada sozinho (REQ-411).
 *
 * @param string $fator Segundo fator já ativo na conta: `app`, `email` ou vazio.
 */
function admin_environment_entrada_possivel(array $env, string $fator): bool
{
    $ligado = static fn($chave) => admin_environment_ligado($env, $chave);
    // O Turnstile vale para todo login por senha ou código; sem as duas chaves, recusa sempre. O reCAPTCHA só aparece depois de falhas.
    $captcha = admin_environment_captcha_efetivo($env) !== 'cloudflare-turnstile'
        || (trim((string)($env['TURNSTILE_SITE_KEY'] ?? '')) !== '' && trim((string)($env['TURNSTILE_SECRET_KEY'] ?? '')) !== '');
    // Redirecionado, o código vai para a caixa de teste, não para quem quer entrar.
    $envio = $ligado('EMAIL_ACTIVE') && trim((string)($env['EMAIL_HOST'] ?? '')) !== ''
        && !comunicacao_redirecionamento_protege(comunicacao_redirecionamento_do_env($env));
    $codigo = $captcha && $envio && $ligado('AUTH_METHOD_EMAIL_ACTIVE');
    $outros = ($captcha && $ligado('AUTH_METHOD_PASSWORD_ACTIVE')) || oauth_provedor_disponivel('google', $env) || oauth_provedor_disponivel('meta', $env);
    if ($fator === 'app') return $codigo || $outros;
    if ($fator === 'email') return $codigo || ($outros && $envio);

    // Sem fator na conta, a exigência manda configurar um dos métodos oferecidos.
    return ($codigo || $outros) && (!$ligado('AUTH_2FA_REQUIRED') || $ligado('AUTH_2FA_METHOD_APP') || ($envio && $ligado('AUTH_2FA_METHOD_EMAIL')));
}

/**
 * REQ-412: a mudança tira a última entrada? Função PURA. Só recusa o que piora: quem já está sem saída pode consertar por partes.
 *
 * @param array<int,array{perfil:string,fator:string}> $administradores
 * @return string `OK`, `ENTRADA_SEM_METODO` ou `ENTRADA_RESTRITA`.
 */
function admin_environment_entrada_decidir(array $administradores, array $antes, array $depois): string
{
    // Primeiro fator, para qualquer conta.
    if (admin_environment_entrada_possivel($antes, 'app') && !admin_environment_entrada_possivel($depois, 'app')) return 'ENTRADA_SEM_METODO';

    if (admin_environment_entrada_quem($administradores, $depois) || !admin_environment_entrada_quem($administradores, $antes)) return 'OK';

    return admin_environment_entrada_sem_restricao($administradores, $depois) ? 'ENTRADA_SEM_METODO' : 'ENTRADA_RESTRITA';
}

/** Contas da lista que o acesso restrito ao site deixa passar. Função PURA. */
function admin_environment_entrada_sem_restricao(array $administradores, array $env): array
{
    if (!admin_environment_ligado($env, 'SITE_RESTRICTED_ACCESS')) return $administradores;
    $perfis = gestor_site_acesso_restrito_perfis((string)($env['SITE_RESTRICTED_PROFILES'] ?? ''));

    return array_filter($administradores, static fn($conta) => gestor_site_acesso_restrito_perfil_autorizado($conta['perfil'], $perfis));
}

/** Contas da lista que conseguem entrar com esta configuração. Mantém as chaves. Função PURA. @return array<int,array{perfil:string,fator:string}> */
function admin_environment_entrada_quem(array $administradores, array $env): array
{
    return array_filter(admin_environment_entrada_sem_restricao($administradores, $env),
        static fn($conta) => admin_environment_entrada_possivel($env, $conta['fator']));
}

/**
 * Perfil e segundo fator de cada administrador, para as decisões acima. `null` quando um deles não pôde ser lido.
 *
 * @param int[] $ids
 * @return array<int,array{perfil:string,fator:string}>|null
 */
function admin_environment_entrada_contas(array $ids): ?array
{
    $contas = [];
    foreach ($ids as $id) {
        $exigencia = two_factor_exigencia($id);
        if ($exigencia['modo'] === 'indisponivel') return null;
        $contas[$id] = ['perfil' => (string)(autoridade_conta((int)$id)['id_usuarios_perfis'] ?? ''), 'fator' => $exigencia['modo'] === 'verify' ? $exigencia['tipo'] : ''];
    }

    return $contas;
}

/**
 * REQ-412: ponto único da proteção contra ficar sem entrada. O projeto pode trocar a decisão pelo filtro `entrada.decidir`
 * (namespace `admin-environment`), por exemplo se tiver login próprio; resposta fora do formato recusa.
 *
 * @param array $gravar Chaves que o salvamento muda. @param array $antes Configuração em vigor.
 * @return string `OK` ou o código da recusa. Administradores ilegíveis: `AUTORIDADE_INDISPONIVEL`.
 */
function admin_environment_entrada_avaliar(array $gravar, array $antes): string
{
    $depois = admin_environment_oauth_teste_reset($gravar, $antes) + $antes;
    $mudou = static fn($chave) => (string)($antes[$chave] ?? '') !== (string)($depois[$chave] ?? '');
    if (!array_filter(['SITE_RESTRICTED_ACCESS', 'SITE_RESTRICTED_PROFILES', 'AUTH_METHOD_PASSWORD_ACTIVE', 'AUTH_METHOD_EMAIL_ACTIVE', 'AUTH_METHOD_GOOGLE_ACTIVE',
        'AUTH_METHOD_GOOGLE_TESTED', 'AUTH_METHOD_META_ACTIVE', 'AUTH_METHOD_META_TESTED', 'AUTH_2FA_REQUIRED', 'AUTH_2FA_METHOD_APP', 'AUTH_2FA_METHOD_EMAIL',
        'EMAIL_ACTIVE', 'EMAIL_HOST', 'MAIL_REDIRECT_TO', 'APP_ENV', 'CAPTCHA_PROVIDER', 'USUARIO_RECAPTCHA_ACTIVE', 'TURNSTILE_SITE_KEY', 'TURNSTILE_SECRET_KEY'],
        $mudou)) return 'OK';

    gestor_incluir_biblioteca(['oauth', '2fa', 'comunicacao']);
    try {
        $administradores = admin_environment_entrada_contas(autoridade_administradores());
    } catch (AutoridadeIndisponivelException $e) {
        $administradores = null;
    }
    if ($administradores === null) return 'AUTORIDADE_INDISPONIVEL';
    $code = admin_environment_entrada_decidir($administradores, $antes, $depois);
    if (!function_exists('hook_apply_filters')) return $code;
    // Só as chaves que mudam: o `.env` inteiro levaria segredos ao filtro.
    $decisao = hook_apply_filters('admin-environment', 'entrada.decidir', ['ok' => $code === 'OK', 'code' => $code],
        ['administradores' => $administradores, 'mudam' => array_keys($gravar)]);
    if (!is_array($decisao) || !is_bool($decisao['ok'] ?? null)) return 'ENTRADA_RECUSADA';
    if ($decisao['ok']) return 'OK';

    return in_array($decisao['code'] ?? null, ['ENTRADA_SEM_METODO', 'ENTRADA_RESTRITA'], true) ? $decisao['code'] : 'ENTRADA_RECUSADA';
}

/** REQ-412: status HTTP e variável (módulo `admin-environment`) de cada recusa de `admin_environment_entrada_avaliar()`. Função PURA. */
function admin_environment_entrada_erro(string $code): array
{
    return [
        'ENTRADA_RESTRITA' => [409, 'entry-lockout-restricted'],
        'ENTRADA_SEM_METODO' => [409, 'entry-lockout-methods'],
        'AUTORIDADE_INDISPONIVEL' => [503, 'secrets-error-unavailable'],
    ][$code] ?? [409, 'entry-refused'];
}
