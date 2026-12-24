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
        'login' => ['AUTH_METHOD_PASSWORD_ACTIVE' => 'true', 'AUTH_METHOD_EMAIL_ACTIVE' => 'false', 'AUTH_METHOD_GOOGLE_ACTIVE' => 'false', 'AUTH_METHOD_META_ACTIVE' => 'false',
            'AUTH_METHOD_PASSKEY_ACTIVE' => 'false'],
        'social' => ['OAUTH_GOOGLE_CLIENT_ID' => '', 'OAUTH_META_APP_ID' => ''],
        'second-factor' => ['AUTH_2FA_REQUIRED' => 'false', 'AUTH_2FA_METHOD_APP' => 'true', 'AUTH_2FA_METHOD_EMAIL' => 'true', ADMIN_ENV_2FA => 'false'],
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
    if ($chave === ADMIN_ENV_2FA) return two_factor_politica_admin($env);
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
 * REQ-377: com a política de administradores, toda entrada pede também a senha da conta e o aplicativo; quem ainda não o tem faz a
 * matrícula na hora, e quem usa e-mail prova antes o fator atual. Vale para as contas alcançadas, as únicas avaliadas aqui.
 *
 * @param string $fator Segundo fator já ativo na conta: `app`, `email` ou vazio.
 * @param bool $senha A conta tem senha local.
 */
function admin_environment_entrada_possivel(array $env, string $fator, bool $senha = true): bool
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
    if (two_factor_politica_admin($env)) return ($codigo || $outros) && $senha && ($fator !== 'email' || $envio);
    if ($fator === 'app') return $codigo || $outros;
    if ($fator === 'email') return $codigo || ($outros && $envio);

    // Sem fator na conta, a exigência manda configurar um dos métodos oferecidos.
    return ($codigo || $outros) && (!$ligado('AUTH_2FA_REQUIRED') || $ligado('AUTH_2FA_METHOD_APP') || ($envio && $ligado('AUTH_2FA_METHOD_EMAIL')));
}

/**
 * REQ-412: a mudança tira a última entrada? Função PURA. Só recusa o que piora: quem já está sem saída pode consertar por partes.
 *
 * @param array<int,array{perfil:string,fator:string,senha?:bool,codigos?:int}> $administradores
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

/** Contas da lista que conseguem entrar com esta configuração. Mantém as chaves. Função PURA. @return array<int,array{perfil:string,fator:string,senha?:bool,codigos?:int}> */
function admin_environment_entrada_quem(array $administradores, array $env): array
{
    return array_filter(admin_environment_entrada_sem_restricao($administradores, $env),
        static fn($conta) => admin_environment_entrada_possivel($env, $conta['fator'], $conta['senha'] ?? true));
}

/**
 * REQ-377: a mudança da política de administradores pode trancar alguém? Função PURA. Só recusa o que piora.
 *
 * @param array<int,array{perfil:string,fator:string,senha?:bool,codigos?:int}> $vinculados Administradores com vínculo.
 * @param bool $operadorProvado Quem salva entrou com senha e aplicativo nesta sessão.
 * @return string `OK`, `POLITICA_SEM_APLICATIVO`, `POLITICA_SEM_TOTP` ou `POLITICA_OPERADOR`.
 */
function admin_environment_politica_decidir(array $vinculados, array $antes, array $depois, bool $operadorProvado): string
{
    if (!two_factor_politica_admin($depois)) return 'OK';
    $contradiz = static fn(array $env) => two_factor_politica_admin($env) && !admin_environment_ligado($env, 'AUTH_2FA_METHOD_APP');
    if ($contradiz($depois) && !$contradiz($antes)) return 'POLITICA_SEM_APLICATIVO';
    if (two_factor_politica_admin($antes)) return 'OK';
    // Ao ligar, alguém com vínculo já precisa ter tudo: aplicativo, código para o caso de perder o aparelho, e como entrar.
    if (!array_filter(admin_environment_entrada_quem($vinculados, $depois), static fn($conta) => $conta['fator'] === 'app' && ($conta['codigos'] ?? 0) > 0)) return 'POLITICA_SEM_TOTP';

    return $operadorProvado ? 'OK' : 'POLITICA_OPERADOR';
}

/**
 * Perfil, segundo fator ativo, senha local e códigos de recuperação restantes de cada administrador, para as decisões acima.
 * `null` quando um deles não pôde ser lido.
 *
 * @param int[] $ids
 * @return array<int,array{perfil:string,fator:string,senha:bool,codigos:int}>|null
 */
function admin_environment_entrada_contas(array $ids): ?array
{
    require_once __DIR__ . '/2fa.php';
    require_once __DIR__ . '/usuario-exclusao.php';
    $contas = [];
    foreach ($ids as $id) {
        $exigencia = two_factor_exigencia($id);
        if ($exigencia['modo'] === 'indisponivel') return null;
        // `SELECT *`: a coluna dos códigos pode faltar enquanto a migração não roda.
        $linha = autoridade_linhas("SELECT * FROM usuarios WHERE id_usuarios='" . (int)$id . "'")[0] ?? [];
        $codigos = json_decode((string)($linha['two_factor_recovery_codes'] ?? ''), true);
        $contas[$id] = ['perfil' => (string)(autoridade_conta((int)$id)['id_usuarios_perfis'] ?? ''), 'fator' => $exigencia['fator_atual'],
            'senha' => usuario_exclusao_tem_senha($linha), 'codigos' => is_array($codigos) ? count($codigos) : 0];
    }

    return $contas;
}

/**
 * REQ-377: quantos administradores ainda terão de configurar o aplicativo se a política for ligada, e quantos não têm senha local,
 * sem a qual não entram nem configuram o aplicativo. Conta quem administra, com ou sem vínculo, não a equipe nem os consumidores.
 *
 * @return array{aplicativo:int,senha:int}
 * @throws AutoridadeIndisponivelException
 */
function admin_environment_politica_pendentes(): array
{
    require_once __DIR__ . '/2fa.php';
    $ids = array_filter(array_unique(array_merge(array_keys(autoridade_vinculos_situacao()), autoridade_administradores_vinculados())),
        static fn(int $id) => two_factor_admin_alvo($id) !== false);
    $contas = admin_environment_entrada_contas($ids);
    if ($contas === null) throw new AutoridadeIndisponivelException('segundo fator ilegível');

    return ['aplicativo' => count(array_filter($contas, static fn(array $conta) => $conta['fator'] !== 'app')),
        'senha' => count(array_filter($contas, static fn(array $conta) => !$conta['senha']))];
}

/**
 * REQ-412: ponto único da proteção contra ficar sem entrada. O projeto pode trocar a decisão pelo filtro `entrada.decidir`
 * (namespace `admin-environment`), por exemplo se tiver login próprio; resposta fora do formato recusa.
 *
 * @param array $gravar Chaves que o salvamento muda. @param array $antes Configuração em vigor.
 * REQ-377: as recusas `POLITICA_*` vêm antes do filtro e não passam por ele.
 *
 * @return string `OK` ou o código da recusa. Administradores ilegíveis: `AUTORIDADE_INDISPONIVEL`.
 */
function admin_environment_entrada_avaliar(array $gravar, array $antes): string
{
    $depois = admin_environment_oauth_teste_reset($gravar, $antes) + $antes;
    $mudou = static fn($chave) => (string)($antes[$chave] ?? '') !== (string)($depois[$chave] ?? '');
    if (!array_filter(['SITE_RESTRICTED_ACCESS', 'SITE_RESTRICTED_PROFILES', 'AUTH_METHOD_PASSWORD_ACTIVE', 'AUTH_METHOD_EMAIL_ACTIVE', 'AUTH_METHOD_GOOGLE_ACTIVE',
        'AUTH_METHOD_GOOGLE_TESTED', 'AUTH_METHOD_META_ACTIVE', 'AUTH_METHOD_META_TESTED', 'AUTH_2FA_REQUIRED', 'AUTH_2FA_METHOD_APP', 'AUTH_2FA_METHOD_EMAIL',
        ADMIN_ENV_2FA, 'EMAIL_ACTIVE', 'EMAIL_HOST', 'MAIL_REDIRECT_TO', 'APP_ENV', 'CAPTCHA_PROVIDER', 'USUARIO_RECAPTCHA_ACTIVE', 'TURNSTILE_SITE_KEY', 'TURNSTILE_SECRET_KEY'],
        $mudou)) return 'OK';

    gestor_incluir_biblioteca(['oauth', '2fa', 'comunicacao']);
    try {
        $administradores = admin_environment_entrada_contas(autoridade_administradores());
        $liga = two_factor_politica_admin($depois) && !two_factor_politica_admin($antes);
        $vinculados = $liga ? array_intersect_key($administradores ?? [], array_flip(autoridade_administradores_vinculados())) : [];
        $provado = $liga && admin_sessao_provada((int)($GLOBALS['_GESTOR']['usuario-id'] ?? 0));
    } catch (AutoridadeIndisponivelException $e) {
        $administradores = null;
    }
    if ($administradores === null) return 'AUTORIDADE_INDISPONIVEL';
    $politica = admin_environment_politica_decidir($vinculados, $antes, $depois, $provado);
    if ($politica !== 'OK') return $politica;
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
        'POLITICA_SEM_APLICATIVO' => [409, 'admin-2fa-refused-method'],
        'POLITICA_SEM_TOTP' => [409, 'admin-2fa-refused-nobody'],
        'POLITICA_OPERADOR' => [409, 'admin-2fa-refused-operator'],
    ][$code] ?? [409, 'entry-refused'];
}
