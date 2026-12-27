<?php
/*********
	Descrição: configurações gerais para o funcionamento do gestor.
**********/

// ===== Definições de variáveis gerais do gestor.

$_GESTOR										=	Array();

$_GESTOR['versao']						        = 	'3.3.0'; // Versão do gestor como um todo.
$_GESTOR['id']									=	'conn2flow-'; // Identificador básico do gestor

// ===== Definição dos marcadores de abertura e fechamento de varíaveis globais.

$_GESTOR['variavel-global']						=	Array(
	'open' => '@[[', // Abertura de uma variável na execução da mesma
	'close' => ']]@', // Fechamento de uma variável na execução da mesma
	'openText' => '[[', // Abertura de uma variável na definição da mesma
	'closeText' => ']]', // Fechamento de uma variável na definição da mesma
);

if(isset($_CRON)){
	// Ambiente de execução via CRON.
	// req-032: este ramo precisa vir ANTES do teste de CLI. O cron.php também roda sob o SAPI
	// cli, então na ordem anterior o ramo genérico vencia e SERVER_NAME era fixado em
	// 'localhost' — o host resolvido pelo cron era descartado e o .env carregado vinha da
	// primeira pasta de autenticacoes/, não da do domínio agendado.
	$_SERVER['SERVER_NAME'] = $_CRON['SERVER_NAME'];
	$_GESTOR['ROOT_PATH'] = $_CRON['ROOT_PATH'];
} else if (php_sapi_name() === 'cli') {
	// Ambiente de linha de comando (usado por Phinx, scripts, etc.)
	// Define o ROOT_PATH de forma absoluta e confiável a partir da localização deste arquivo.
	$_GESTOR['ROOT_PATH'] = __DIR__ . '/';
	// req-034: 'localhost' é PADRÃO, não imposição. A atribuição incondicional descartava o
	// host que o chamador já havia declarado, e o efeito não era só o `.env`: o sufixo de
	// cookie/sessão nasce de basename($domainBase), então uma sessão gerada por CLI para
	// `conn2flow.local` saía nomeada `_C2FCID_421AA90E` (md5 de 'localhost') enquanto o site
	// lia `_C2FCID_05B11065` — o cookie chegava e era ignorado, com redirecionamento para
	// /signin e nenhum erro em lugar nenhum. Mesma família do que o req-032 corrigiu no cron.
	if (!isset($_SERVER['SERVER_NAME']) || trim((string)$_SERVER['SERVER_NAME']) === '') {
		$_SERVER['SERVER_NAME'] = 'localhost';
	}
} else {
	// Ambiente de execução via Web (Apache, etc.)
	$_GESTOR['ROOT_PATH'] = $_INDEX['sistemas-dir'];
}

// ===== Definição dos caminhos de autenticação.

$_GESTOR['AUTH_PATH']							=	$_GESTOR['ROOT_PATH'] . 'autenticacoes/';
$_GESTOR['AUTH_PATH_SERVER']					=	$_GESTOR['AUTH_PATH'] . $_SERVER['SERVER_NAME'] . '/';

// ===== Carregar dependências do Composer e o arquivo .env correto para o ambiente =====

require_once $_GESTOR['ROOT_PATH'] . 'vendor/autoload.php';

$demoWasm = defined('C2F_DEMO_WASM') && C2F_DEMO_WASM === true;
if ($demoWasm) {
    $domainBase = $_GESTOR['AUTH_PATH_SERVER'];
} elseif (class_exists(Dotenv\Dotenv::class)) {
    $loaded = false;

    // candidato principal: pasta do domínio atual
    $domainBase = $_GESTOR['AUTH_PATH_SERVER'];

    if (is_dir($domainBase) && file_exists($domainBase . '.env')) {
        try {
            $dotenv = Dotenv\Dotenv::createImmutable($domainBase);
            $dotenv->load();

            $loaded = true;
        } catch (\Dotenv\Exception\InvalidPathException $e) {
            // tentar próximo candidato
        }
    }

    if (!$loaded) {
        $candidates = [];
        $tried  = [];

        // Paths relativos para autenticações
        $authBase   = $_GESTOR['AUTH_PATH'];
        $serverName = $_SERVER['SERVER_NAME'] ?? 'localhost';

        // Fallback para as demais pastas de autenticacoes/. BL-063 (REQ-344): pastas `*.invalid`
        // de testes ficam de fora e as que têm `DB_DATABASE` no `.env` vêm primeiro; antes, a
        // primeira em ordem alfabética vencia e o CLI por SSH subia com `$_BANCO` vazio.
        require_once __DIR__ . '/bibliotecas/config-env.php';
        $dirs = glob($authBase . '*', GLOB_ONLYDIR);
        if ($dirs) {
            $candidates = gestor_config_env_candidatos($dirs);
        }

        // tentar carregar o .env de cada pasta candidata até encontrar um válido para o domínio atual
        if(!empty($candidates))
        foreach ($candidates as $path) {
            $tried[] = $path;
            if (is_dir($path) && file_exists($path . '.env')) {
                try {
                    $dotenv = Dotenv\Dotenv::createImmutable($path);
                    $dotenv->load();

                    // atualizar para o path efetivamente usado
                    $_GESTOR['AUTH_PATH_SERVER'] = $path;

                    $loaded = true;
                    break;
                } catch (\Dotenv\Exception\InvalidPathException $e) {
                    // tentar próximo candidato
                }
            }
        }
    }

    if (!$loaded) {
        http_response_code(503);
        // NÃO expor caminhos locais em detalhes — mostrar apenas domínios/basename
        $attempted = array_map(function($p){ return basename(rtrim($p, '\\/')); }, $tried);
        echo json_encode([
            'error' => '503',
            'info' => 'Configuration file (.env) not found for domain: ' . $serverName,
            'details' => 'Tried auth directories for domains: ' . implode(', ', array_filter($attempted))
        ]);
        exit;
    }
} else {
    // Se a classe Dotenv não existe, é porque as dependências do Composer não foram instaladas.
    http_response_code(500);
    echo "Erro Crítico: A classe Dotenv não foi encontrada. Execute 'composer install' na pasta 'gestor'.\n";
    exit(1); // Sai com um código de erro para scripts de linha de comando.
}

if (!$demoWasm && PHP_SAPI !== 'cli' && ($_ENV['DEMO_MODE'] ?? '') === 'wasm') {
    require_once __DIR__ . '/bibliotecas/demo.php';
    require_once __DIR__ . '/demo-wasm/host.php';
    demo_wasm_host($_ENV['DEMO_WASM_PATH'] ?? __DIR__ . '/temp/demo-wasm');
}

// ===== Popular as configurações globais a partir do .env =====

global $_BANCO, $_CONFIG;

// Configurações do Banco
$_BANCO = [
    'tipo'    => $_ENV['DB_CONNECTION'] ?? 'mysqli',
    'host'    => $_ENV['DB_HOST'] ?? 'localhost',
    'nome'    => $_ENV['DB_DATABASE'] ?? '',
    'usuario' => $_ENV['DB_USERNAME'] ?? '',
    'senha'   => $_ENV['DB_PASSWORD'] ?? '',
];
if ($_BANCO['tipo'] === 'sqlite') {
    $_BANCO['arquivo'] = $_BANCO['nome'];
}

// Linguagem padrão do gestor e listagem de códigos de linguagens.
require_once __DIR__ . '/bibliotecas/idiomas.php';
$_GESTOR['linguagem-padrao']			=	idiomas_codigo_normalizar($_ENV['LANGUAGE_DEFAULT'] ?? '') ?? 'pt-br';
$_GESTOR['linguagem-codigo']			=	$_GESTOR['linguagem-padrao'];
$_GESTOR['languages']		        	=	idiomas_ativos_normalizar($_ENV['LANGUAGES'] ?? '', $_GESTOR['linguagem-padrao']);

// UID suffix para cookies e sessões, para evitar conflitos entre projetos no mesmo domínio.
$cookieHostSuffix = '';
if (isset($domainBase) && $domainBase !== '') {
    $cookieHostSuffix = '_' . substr(strtoupper(md5(basename(rtrim($domainBase, '/')))), 0, 8);
}

// Configurações Gerais
require_once __DIR__ . '/bibliotecas/ip.php';
$_CONFIG = [
    'session-authname'                  => ($_ENV['SESSION_AUTHNAME'] ?? '_C2FSID') . $cookieHostSuffix,
    'session-lifetime'                  => (int)($_ENV['SESSION_LIFETIME'] ?? 10800),
    'session-garbagetime'               => (int)($_ENV['SESSION_GARBAGETIME'] ?? 86400),
    'session-garbage-colector-time'     => (int)($_ENV['SESSION_GARBAGE_COLECTOR_TIME'] ?? 3600),
    'cookie-authname'                   => ($_ENV['COOKIE_AUTHNAME'] ?? '_C2FCID') . $cookieHostSuffix,
    'cookie-authprofile'                => ($_ENV['COOKIE_AUTHPROFILE'] ?? '_C2FCP') . $cookieHostSuffix,
    'cookie-verify'                     => ($_ENV['COOKIE_VERIFY'] ?? '_C2FCVID') . $cookieHostSuffix,
    'cookie-language'                   => ($_ENV['LANGUAGE_COOKIE'] ?? '_C2FCL') . $cookieHostSuffix,
    // REQ-428: aparência escolhida pelo visitante no acesso público (original|light|dark). Não identifica ninguém.
    'cookie-access-appearance'          => '_C2FCAP' . $cookieHostSuffix,
    'cookie-restricted-bypass'          => ($_ENV['COOKIE_RESTRICTED_BYPASS'] ?? '_C2F_RESTRICTED_BYPASS') . $cookieHostSuffix,
    'cookie-lifetime'                   => (int)($_ENV['COOKIE_LIFETIME'] ?? 1296000),
    'cookie-renewtime'                  => (int)($_ENV['COOKIE_RENEWTIME'] ?? 86400),
    'cookie-secure'                     => filter_var($_ENV['COOKIE_SECURE'] ?? false, FILTER_VALIDATE_BOOLEAN),
    'openssl-password'                  => $_ENV['OPENSSL_PASSWORD'] ?? '',
    'usuario-hash-password'             => $_ENV['USUARIO_HASH_PASSWORD'] ?? '',
    'usuario-hash-algo'                 => $_ENV['USUARIO_HASH_ALGO'] ?? 'sha512',
    'usuario-recaptcha-active'          => filter_var($_ENV['USUARIO_RECAPTCHA_ACTIVE'] ?? false, FILTER_VALIDATE_BOOLEAN),
    'captcha-provider'                   => !empty($_ENV['CAPTCHA_PROVIDER']) ? $_ENV['CAPTCHA_PROVIDER'] : (filter_var($_ENV['USUARIO_RECAPTCHA_ACTIVE'] ?? false, FILTER_VALIDATE_BOOLEAN) ? 'google-recaptcha' : 'none'),
    'turnstile-site-key'                 => $_ENV['TURNSTILE_SITE_KEY'] ?? '',
    'turnstile-secret-key'               => $_ENV['TURNSTILE_SECRET_KEY'] ?? '',
    'turnstile-mode'                     => $_ENV['TURNSTILE_MODE'] ?? 'managed',
    'usuario-recaptcha-site'            => $_ENV['USUARIO_RECAPTCHA_SITE'] ?? '',
    'usuario-recaptcha-server'          => $_ENV['USUARIO_RECAPTCHA_SERVER'] ?? '',
    'usuario-recaptcha-v2-active'       => filter_var($_ENV['USUARIO_RECAPTCHA_V2_ACTIVE'] ?? false, FILTER_VALIDATE_BOOLEAN),
    'usuario-recaptcha-v2-site'         => $_ENV['USUARIO_RECAPTCHA_V2_SITE'] ?? '',
    'usuario-recaptcha-v2-server'       => $_ENV['USUARIO_RECAPTCHA_V2_SERVER'] ?? '',
    'usuario-maximo-senhas-invalidas'   => (int)($_ENV['USUARIO_MAXIMO_SENHAS_INVALIDAS'] ?? 3),
    // REQ-384: chaves de acesso (passkeys). Só `true` liga; desligada, nada aparece e nenhuma chave é apagada.
    'usuario-passkeys-ativo'            => (($_ENV['AUTH_METHOD_PASSKEY_ACTIVE'] ?? 'false') === 'true'),
    'usuario-autorizacao-lifetime'      => (int)($_ENV['USUARIO_AUTORIZACAO_LIFETIME'] ?? 300),
    'token-lifetime'                    => (int)($_ENV['TOKEN_LIFETIME'] ?? 3600),
    'plano-teste-id-usuario-perfil'     => $_ENV['PLANO_TESTE_ID_USUARIO_PERFIL'] ?? '2',
    'autenticacao-token-lifetime'       => (int)($_ENV['AUTENTICACAO_TOKEN_LIFETIME'] ?? 15552000),

    // Configurações do Site
    'site-name'                         => $_ENV['SITE_NAME'] ?? 'Conn2Flow',

    // Fallback de compartilhamento social (req-109). Usados pelas metatags OpenGraph quando a
    // página não define metadados próprios. `SITE_OG_IMAGE` aceita URL absoluta ou caminho
    // relativo à raiz pública (ex.: `contents/imagens/banner-compartilhamento.jpg`).
    'site-description'                  => $_ENV['SITE_DESCRIPTION'] ?? '',
    // req-112: fallback global de `<meta name="keywords">`.
    'site-keywords'                     => $_ENV['SITE_KEYWORDS'] ?? '',
    'site-og-image'                     => $_ENV['SITE_OG_IMAGE'] ?? '',

    // Tokens ADICIONAIS de User-Agent tratados como robô (req-111). A lista embutida em
    // `gestor_crawler_tokens_padrao()` está sempre ativa; esta complementa, para sites com fluxo
    // alto de robôs específicos, e é editável em Ambiente → Configurações do Site.
    'crawler-tokens-extra-ativo'        => filter_var($_ENV['CRAWLER_TOKENS_EXTRA_ATIVO'] ?? false, FILTER_VALIDATE_BOOLEAN),
    'crawler-tokens-extra'              => $_ENV['CRAWLER_TOKENS_EXTRA'] ?? '',

    // req-163: Acesso Restrito ao Site (desenvolvimento, homologação, ambientes privados). Quando
    // ativo, toda página exige login e o site sai do índice dos buscadores. `SITE_RESTRICTED_PROFILES`
    // é a lista de `id_usuarios_perfis` autorizados; vazia, qualquer usuário logado entra.
    'site-restricted-access'            => filter_var($_ENV['SITE_RESTRICTED_ACCESS'] ?? false, FILTER_VALIDATE_BOOLEAN),
    'site-restricted-profiles'          => $_ENV['SITE_RESTRICTED_PROFILES'] ?? '',
    // req-274: passe de navegador confiável (acesso anônimo com o site restrito). Trocar o salt revoga
    // todos os passes; a validade é em dias.
    'site-restricted-bypass-salt'       => $_ENV['SITE_RESTRICTED_BYPASS_SALT'] ?? '',
    'site-restricted-bypass-days'       => (int)($_ENV['SITE_RESTRICTED_BYPASS_DAYS'] ?? 30),

    // Configurações OAuth 2.0
    'oauth-trusted-proxy-ips' => array_values(array_filter(
        array_map('trim', explode(',', $_ENV['OAUTH_TRUSTED_PROXY_IPS'] ?? '')),
        static fn ($ip) => filter_var($ip, FILTER_VALIDATE_IP) !== false
    )),
    // Proxies reversos cujo X-Forwarded-For / CF-Connecting-IP vale como IP do cliente (REQ-326).
    // Aceita IP ou faixa CIDR; loopback já é confiável sem configuração.
    'trusted-proxy-ips' => array_values(array_filter(
        array_map('trim', explode(',', $_ENV['TRUSTED_PROXY_IPS'] ?? '')),
        'ip_regra_valida'
    )),
    'oauth2'  => [
        'token-expiration'            => (int)($_ENV['OAUTH2_TOKEN_EXPIRATION'] ?? 3600),
        'refresh-token-expiration'    => (int)($_ENV['OAUTH2_REFRESH_TOKEN_EXPIRATION'] ?? 2592000),
        'maximo-tokens-usuario'       => (int)($_ENV['OAUTH2_MAXIMO_TOKENS_USUARIO'] ?? 5),
    ],

    // Hardening HTTP/API (req-107). Listas são separadas por vírgula no .env.
    'security' => [
        'csp'                 => trim((string)($_ENV['SECURITY_CSP'] ?? '')),
        'csp-report-only'     => filter_var($_ENV['SECURITY_CSP_REPORT_ONLY'] ?? false, FILTER_VALIDATE_BOOLEAN),
        'x-frame-options'     => trim((string)($_ENV['SECURITY_X_FRAME_OPTIONS'] ?? 'SAMEORIGIN')),
    ],
    'api' => [
        'cors-origins'        => array_values(array_filter(array_map('trim', explode(',', (string)($_ENV['API_CORS_ORIGINS'] ?? ''))))),
        'rate-limit-max'      => max(1, (int)($_ENV['API_RATE_LIMIT_MAX'] ?? 100)),
        'rate-limit-window'   => max(60, (int)($_ENV['API_RATE_LIMIT_WINDOW'] ?? 3600)),
        // REQ-356 / BL-073: o servidor MCP (/_api/mcp/) tem janela própria, mais folgada (um assistente
        // de IA faz dezenas de chamadas por conversa): 600 requisições a cada 600 s por usuário.
        'mcp-rate-limit-max'    => max(1, (int)($_ENV['API_MCP_RATE_LIMIT_MAX'] ?? 600)),
        'mcp-rate-limit-window' => max(60, (int)($_ENV['API_MCP_RATE_LIMIT_WINDOW'] ?? 600)),
    ],

    // Arquitetura de Módulos Distribuídos (req-005)
    // secret      : segredo HMAC compartilhado entre central e distribuído (igual nos dois).
    // central-url : URL base do central (usada pelo distribuído p/ o Iframe e o middleware).
    // endpoint    : endpoint da API do distribuído (usado pelo central p/ o canal de banco).
    'modulo-distribuido' => [
        'rate-limit-max' => max(1, (int)($_ENV['MODULO_DISTRIBUIDO_RATE_LIMIT_MAX'] ?? 1000)),
        'rate-limit-window' => max(60, (int)($_ENV['MODULO_DISTRIBUIDO_RATE_LIMIT_WINDOW'] ?? 60)),
        'app-id'      => $_ENV['MODULO_DISTRIBUIDO_APP_ID'] ?? '',
        'role'        => $_ENV['MODULO_DISTRIBUIDO_ROLE'] ?? '',
        'central_direct_modules' => json_decode($_ENV['MODULO_DISTRIBUIDO_MODULOS_CENTRAL_DIRETO'] ?? 'null', true),
        'central_direct_profiles' => json_decode($_ENV['MODULO_DISTRIBUIDO_PERFIS_CENTRAL_DIRETO'] ?? '["administradores"]', true),
        'url'         => $_ENV['MODULO_DISTRIBUIDO_URL'] ?? '',
        'modules'     => json_decode($_ENV['MODULO_DISTRIBUIDO_MODULES'] ?? '[]', true) ?: [],
        'tables'      => json_decode($_ENV['MODULO_DISTRIBUIDO_TABLES'] ?? '[]', true) ?: [],
        'installations' => json_decode($_ENV['MODULO_DISTRIBUIDO_INSTALLATIONS'] ?? '{}', true) ?: [],
        'secret'      => $_ENV['MODULO_DISTRIBUIDO_SECRET'] ?? '',
        'central-url' => $_ENV['MODULO_DISTRIBUIDO_CENTRAL_URL'] ?? '',
        'endpoint'    => $_ENV['MODULO_DISTRIBUIDO_ENDPOINT'] ?? '',
        // req-217: confirmação de origem (o outro lado liga de volta para o endereço cadastrado) e chave
        // de sessão. `false` só durante uma publicação em que um dos lados ainda tem o core antigo.
        'confirmacao-origem' => filter_var($_ENV['MODULO_DISTRIBUIDO_ORIGIN_CHECK'] ?? 'true', FILTER_VALIDATE_BOOLEAN),
    ],

    // Controle de Acessos
    'acessos-maximo-falhas-logins'      => (int)($_ENV['ACESSOS_MAXIMO_FALHAS_LOGINS'] ?? 10),
    'acessos-maximo-logins-simples'     => (int)($_ENV['ACESSOS_MAXIMO_LOGINS_SIMPLES'] ?? 3),
    'acessos-tempo-bloqueio-ip'         => (int)($_ENV['ACESSOS_TEMPO_BLOQUEIO_IP'] ?? 86400),
    'acessos-tempo-desbloqueio-ip'      => (int)($_ENV['ACESSOS_TEMPO_DESBLOQUEIO_IP'] ?? 2592000),
    'acessos-maximo-cadastros'          => [
        'signup' => (int)($_ENV['ACESSOS_MAXIMO_CADASTROS_SIGNUP'] ?? 1),
        // REQ-385: o grupo convidado costuma sair pelo mesmo IP. Trocas = só links recusados.
        'signup-convite' => (int)($_ENV['ACESSOS_MAXIMO_CADASTROS_SIGNUP_CONVITE'] ?? 50),
        'signup-convite-troca' => (int)($_ENV['ACESSOS_MAXIMO_CADASTROS_SIGNUP_CONVITE_TROCA'] ?? 30),
        'formulario-contato' => (int)($_ENV['ACESSOS_MAXIMO_CADASTROS_FORMULARIO_CONTATO'] ?? 10),
    ],
    'acessos-maximo-cadastros-simples'  => [
        'signup' => (int)($_ENV['ACESSOS_MAXIMO_CADASTROS_SIMPLES_SIGNUP'] ?? 1),
        // REQ-385: a partir daqui o CAPTCHA configurado passa a ser exigido.
        'signup-convite' => (int)($_ENV['ACESSOS_MAXIMO_CADASTROS_SIMPLES_SIGNUP_CONVITE'] ?? 3),
        'signup-convite-troca' => (int)($_ENV['ACESSOS_MAXIMO_CADASTROS_SIGNUP_CONVITE_TROCA'] ?? 30),
        'formulario-contato' => (int)($_ENV['ACESSOS_MAXIMO_CADASTROS_SIMPLES_FORMULARIO_CONTATO'] ?? 3),
    ],
    // Controle de Formulários
    'formularios-tempo-limpeza'             => (int)($_ENV['FORMULARIOS_TEMPO_LIMPEZA'] ?? 2592000),
    'formularios-tempo-bloqueio-ip'         => (int)($_ENV['FORMULARIOS_TEMPO_BLOQUEIO_IP'] ?? 86400),
    'formularios-maximo-cadastros'          => (int)($_ENV['FORMULARIOS_MAXIMO_CADASTROS'] ?? 10),
    'formularios-maximo-cadastros-simples'  => (int)($_ENV['FORMULARIOS_MAXIMO_CADASTROS_SIMPLES'] ?? 3),
    // req-169: erro de digitacao nao pode consumir a mesma cota de um envio valido. As falhas de
    // VALIDACAO contam contra este teto folgado; abuso (reCAPTCHA reprovado) segue no teto acima.
    'formularios-maximo-validacoes'         => (int)($_ENV['FORMULARIOS_MAXIMO_VALIDACOES'] ?? 40),
    'email' => [
        'ativo' => filter_var($_ENV['EMAIL_ACTIVE'] ?? false, FILTER_VALIDATE_BOOLEAN),
        'server' => [
            'host' => $_ENV['EMAIL_HOST'] ?? '',
            'user' => $_ENV['EMAIL_USER'] ?? '',
            'pass' => $_ENV['EMAIL_PASS'] ?? '',
            // BL-020: valor bruto ('ssl', 'tls', 'none', 'true', 'false'); ausente = null (comportamento anterior).
            // comunicacao_email_seguranca_resolver() traduz em SMTPS/STARTTLS/sem criptografia e porta padrão.
            'secure' => (isset($_ENV['EMAIL_SECURE']) && trim((string)$_ENV['EMAIL_SECURE']) !== '') ? trim((string)$_ENV['EMAIL_SECURE']) : null,
            'port' => (isset($_ENV['EMAIL_PORT']) && trim((string)$_ENV['EMAIL_PORT']) !== '') ? (int)$_ENV['EMAIL_PORT'] : null,
        ],
        'sender' => [
            'from' => $_ENV['EMAIL_FROM'] ?? '',
            'fromName' => $_ENV['EMAIL_FROM_NAME'] ?? '',
            'replyTo' => $_ENV['EMAIL_REPLY_TO'] ?? '',
            'replyToName' => $_ENV['EMAIL_REPLY_TO_NAME'] ?? '',
        ],
        // req-304: ambiente (trava do redirecionamento de teste), caixa de teste, timeout SMTP e fila.
        // Sem APP_ENV, só DEVELOPMENT_ENV=true tira a instalação de produção.
        'ambiente' => strtolower(trim((string)($_ENV['APP_ENV'] ?? ''))) !== ''
            ? strtolower(trim((string)$_ENV['APP_ENV']))
            : (filter_var($_ENV['DEVELOPMENT_ENV'] ?? false, FILTER_VALIDATE_BOOLEAN) ? 'development' : 'production'),
        'redirect_to' => trim((string)($_ENV['MAIL_REDIRECT_TO'] ?? '')),
        'redirect_permitir_producao' => filter_var($_ENV['MAIL_REDIRECT_ALLOW_PRODUCTION'] ?? false, FILTER_VALIDATE_BOOLEAN),
        'timeout' => (int)($_ENV['EMAIL_TIMEOUT'] ?? 15),
        'fila' => [
            'modo' => $_ENV['COMUNICACAO_MODO'] ?? 'hibrido',
            'rate_limit' => (int)($_ENV['COMUNICACAO_RATE_LIMIT'] ?? 30),
            'max_tentativas' => (int)($_ENV['COMUNICACAO_MAX_TENTATIVAS'] ?? 4),
            'retencao_dias' => (int)($_ENV['COMUNICACAO_RETENCAO_DIAS'] ?? 90),
        ],
    ],
    // REQ-444: prazo informado de guarda da auditoria. Só conta eventos na tela; nada é apagado. Inválido vale 0 (sem prazo).
    'auditoria' => [
        'retencao-dias' => filter_var($_ENV['AUDITORIA_RETENCAO_DIAS'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['default' => 0, 'min_range' => 0, 'max_range' => 36500]]),
    ],
    'language' => [
        'widget-active' => filter_var($_ENV['LANGUAGE_WIDGET_ACTIVE'] ?? false, FILTER_VALIDATE_BOOLEAN),
        'auto-detect' => filter_var($_ENV['LANGUAGE_AUTO_DETECT'] ?? false, FILTER_VALIDATE_BOOLEAN),
    ],
];

// O caminho das chaves agora também vem do .env, mas a pasta base é a do ambiente.
$_GESTOR['openssl-path'] = $_GESTOR['AUTH_PATH_SERVER'] . ($_ENV['OPENSSL_KEYS_SUBDIR'] ?? 'chaves/gestor/');
if ($demoWasm) $_GESTOR['openssl-path'] = '/demo/keys/';

// ===== Definição do caminho em disco dos plugins.

$_GESTOR['plugins-path']						=	$_GESTOR['ROOT_PATH'].'plugins/';

// ===== Definição dos caminhos em disco padrões.

$_GESTOR['bibliotecas-path']					=	$_GESTOR['ROOT_PATH'].'bibliotecas/';
$_GESTOR['modulos-path']						=	$_GESTOR['ROOT_PATH'].'modulos/';
$_GESTOR['controladores-path']					=	$_GESTOR['ROOT_PATH'].'controladores/';
$_GESTOR['assets-path']							=	$_GESTOR['ROOT_PATH'].'assets/';
$_GESTOR['contents-path']						=	$_GESTOR['ROOT_PATH'].'contents/';
$_GESTOR['logs-path']							=	$_GESTOR['ROOT_PATH'].'logs/';

// ===== Carrega as configurações de ambiente do .env =====

$_GESTOR['url-raiz'] = $_ENV['URL_RAIZ'] ?? '/';
$_GESTOR['url-raiz-sem-lang'] = $_GESTOR['url-raiz'];
$_GESTOR['development-env'] = filter_var($_ENV['DEVELOPMENT_ENV'] ?? false, FILTER_VALIDATE_BOOLEAN);

// ===== Definições dos caminhos relativos.

$_GESTOR['modulos-bibliotecas']					=	'bibliotecas/'; // Caminho relativo a raiz dos módulos bibliotecas do gestor
$_GESTOR['pagina#contato-url']					=	'contato/'; // Página de contatos relativo a raiz do sistema.

// ===== Definição e inclusão de todas as bibliotecas necessárias para o funcionamento do gestor

$_GESTOR['bibliotecas-dados'] = Array(
	'admin-topbar' => Array('admin-topbar.php'),
	'banco' => Array('banco.php'),
	'gestor' => Array('gestor.php'),
	'modelo' => Array('modelo.php'),
	'hooks' => Array('hooks.php'),
	'interface' => Array('interface.php'),
	// req-219: controles do painel sem framework (select, chave, abas, diálogos, avisos, ponte Fomantic).
	'controles' => Array('controles.php'),
	'html' => Array('html.php'),
	'usuario' => Array('usuario.php'),
	'usuario-exclusao' => Array('usuario-exclusao.php'), // REQ-323: exclusão de dados (LGPD/Meta)
	'passkeys' => Array('passkeys.php'), // REQ-384: chaves de acesso (WebAuthn)
	'comunicacao' => Array('comunicacao.php'),
	'arquivo' => Array('arquivo.php'),
	'ftp' => Array('ftp.php'),
	'pagina' => Array('pagina.php'),
	'paginas-layouts-perfis' => Array('paginas-layouts-perfis.php'),
	'paginas-visibilidade' => Array('paginas-visibilidade.php'), // req-275
	'formato' => Array('formato.php'),
	'configuracao' => Array('configuracao.php'),
	'host' => Array('host.php'),
	'paypal' => Array('paypal.php'),
	'stripe' => Array('stripe.php'),
	// req-301: Mercado Pago e contrato universal plug-and-play de gateways.
	'mercadopago' => Array('mercadopago.php'),
	'pagamentos-gateways' => Array('pagamentos-gateways.php'),
	'variaveis' => Array('variaveis.php'),
	'log' => Array('log.php'),
	'auditoria' => Array('auditoria.php'), // REQ-444: registro consolidado das ações administrativas
	'autenticacao' => Array('autenticacao.php'),
	'pdf' => Array('pdf.php'),
	'ip' => Array('ip.php'),
	'widgets' => Array('widgets.php'),
	'formulario' => Array('formulario.php'),
	'geral' => Array('geral.php'),
	'plugins-consts' => Array('plugins-consts.php'),
	'plugins-installer' => Array('plugins-installer.php'),
	'ia' => Array('ia.php'),
	'ia-provedores' => Array('ia-provedores.php'),
    'html-editor' => Array('html-editor.php'),
    'editor-texto' => Array('editor-texto.php'),
    'assets-externos' => Array('assets-externos.php'),
    'sitemap' => Array('sitemap.php'),
    'oauth2' => Array('oauth2.php'),
    '2fa' => Array('2fa.php'),
    'jwt' => Array('jwt.php'),
    'oauth' => Array('oauth.php'),
    'seguranca' => Array('seguranca.php'),
    'modulo-distribuido' => Array('modulo-distribuido.php'),
    'demo-sqlite' => Array('demo-sqlite.php'),
    'demo' => Array('demo.php'),
    'cookie-consent' => Array('cookie-consent.php'),
    // req-032: executor e vocabulário das rotinas automáticas, compartilhados entre a engine
    // gestor/cron.php e o módulo administrativo admin-cron.
    'cron' => Array('cron.php'),
    // req-283: motor canônico de CRUD da API para os módulos com api.crud no manifesto.
    'api-crud' => Array('api-crud.php'),
);

// Bibliotecas principais do sistema

$_GESTOR['bibliotecas']							=	Array('banco','gestor','modelo','hooks');

if(isset($_GESTOR['bibliotecas']))
foreach($_GESTOR['bibliotecas'] as $_biblioteca){
    if(isset($_GESTOR['bibliotecas-dados']) && isset($_GESTOR['bibliotecas-dados'][$_biblioteca])){
        $_caminhos = $_GESTOR['bibliotecas-dados'][$_biblioteca];

        if($_caminhos)
        foreach($_caminhos as $_caminho){
            // req-032: preferir o caminho ABSOLUTO. O relativo ('bibliotecas/...') só resolve
            // quando o CWD é a pasta do gestor — não é o caso do agendador do HestiaCP, que
            // invoca `/usr/bin/php /home/<user>/web/<dominio>/conn2flow-gestor/cron.php` a
            // partir do home do usuário. O fallback relativo permanece para instalações que
            // carreguem o config sem ROOT_PATH resolvido.
            if(isset($_GESTOR['bibliotecas-path']) && file_exists($_GESTOR['bibliotecas-path'].$_caminho)){
                require_once($_GESTOR['bibliotecas-path'].$_caminho);
            } else {
                require_once($_GESTOR['modulos-bibliotecas'].$_caminho);
            }
        }
    }
}

// O filtro consulta os hooks da instalação. A CLI também carrega o config antes
// de o banco estar disponível, por exemplo durante instalação e migrações.
$_CONFIG['demo'] = [
    'mode' => $_ENV['DEMO_MODE'] ?? '',
    'seed' => $_ENV['DEMO_SEED_PATH'] ?? ($_GESTOR['ROOT_PATH'].'temp/demo/seed.sqlite'),
    'storage' => $_ENV['DEMO_STORAGE_PATH'] ?? '',
    'ttl' => max(1, (int)($_ENV['DEMO_TTL_SECONDS'] ?? 3600)),
    'action-url' => $_ENV['DEMO_ACTION_URL'] ?? '',
];
$dominioPrimario = gestor_dominio_primario(!in_array($_CONFIG['demo']['mode'], ['ephemeral', 'wasm'], true)
    && (PHP_SAPI !== 'cli' || isset($_BANCO['conexao'])));
$origem = $demoWasm ? $_SERVER['C2F_DEMO_ORIGIN'] : 'https://' . $dominioPrimario;
$_GESTOR['url-full'] = substr($origem, strpos($origem, ':') + 1) . $_GESTOR['url-raiz'];
$_GESTOR['url-full-http'] = $origem . $_GESTOR['url-raiz'];
// O roteador acrescenta o idioma à base acima. O sitemap escolhe o idioma de cada página.
$_GESTOR['url-full-http-sem-lang'] = $origem . $_GESTOR['url-raiz-sem-lang'];

// REQ-342: o projeto pode complementar a configuração do overlay distribuído.
if(isset($_GESTOR['ROOT_PATH'])){
	$configDistribuido = $_GESTOR['ROOT_PATH'].'config-project-distributed.php';
	$configProjeto = $_GESTOR['ROOT_PATH'].'config-project.php';
	$temConfigDistribuido = is_file($configDistribuido);
	if($temConfigDistribuido) require_once($configDistribuido);
	// Instalações antigas conservam o arquivo gerado, por política de preservação.
	if(is_file($configProjeto) && (!$temConfigDistribuido || !str_contains(
		(string)file_get_contents($configProjeto, false, null, 0, 1024),
		'ARQUIVO GERADO por `devops/distributed/build.py` a partir de `devops/distributed/config-project.base.php`'
	))){
		require_once($configProjeto);
	}
	unset($configDistribuido, $configProjeto, $temConfigDistribuido);
}

// req-113: tokens de cache derivados do conteúdo. Ausência/JSON inválido mantém
// compatibilidade com as versões semânticas antigas.
$_GESTOR['asset-versions'] = [];
$assetVersionsPath = isset($_GESTOR['assets-path']) ? ($_GESTOR['assets-path'] . 'asset-versions.json') : '';
if(!empty($assetVersionsPath) && is_file($assetVersionsPath)){
	$assetVersions = json_decode((string)file_get_contents($assetVersionsPath), true);
	if(is_array($assetVersions)) $_GESTOR['asset-versions'] = $assetVersions;
}
$_GESTOR['asset-version'] = $_GESTOR['asset-versions']['system'] ?? $_GESTOR['versao'] ?? '1.0.0';
$projectAssetVersionPath = isset($_GESTOR['contents-path']) ? ($_GESTOR['contents-path'] . 'asset-version.json') : '';
if(!empty($projectAssetVersionPath) && is_file($projectAssetVersionPath)){
	$projectAssetVersion = json_decode((string)file_get_contents($projectAssetVersionPath), true);
	if(is_array($projectAssetVersion) && !empty($projectAssetVersion['project'])){
		$_GESTOR['project-asset-version'] = $projectAssetVersion['project'];
	}
}
if(!isset($_GESTOR['project-asset-version'])){
	$_GESTOR['project-asset-version'] = $_GESTOR['project-version'] ?? $_GESTOR['asset-version'];
}

// ===== req-028: assets estáticos publicados em `public_html/dist/`.
//
// O gestor mora fora da pasta pública, então o `dist/` é a única porta por onde o servidor web
// entrega um asset sem acionar o PHP-FPM. `PUBLIC_PATH` existe para o modo CLI e para instalações
// cujo DocumentRoot não é descoberto pelo `$_SERVER`; no fluxo web o DocumentRoot já basta.
$_GESTOR['public-path'] = '';
$publicPathDeclarado = trim((string)($_ENV['PUBLIC_PATH'] ?? ''));
if($publicPathDeclarado === '') $publicPathDeclarado = (string)($_SERVER['DOCUMENT_ROOT'] ?? '');
if($publicPathDeclarado !== ''){
	$publicPathDeclarado = rtrim(str_replace('\\', '/', $publicPathDeclarado), '/');
	if(is_dir($publicPathDeclarado)) $_GESTOR['public-path'] = $publicPathDeclarado.'/';
}

$_GESTOR['dist-path'] = ($_GESTOR['public-path'] === '') ? '' : ($_GESTOR['public-path'].'dist/');
// O roteador acrescenta o prefixo de idioma a `url-raiz`; o `dist/` é único por instalação, senão
// o mesmo arquivo físico existiria em uma URL por idioma e o cache do navegador se multiplicaria.
$_GESTOR['dist-url'] = ($_GESTOR['url-raiz-sem-lang'] ?? '/').'dist/';

$_GESTOR['dist-manifest'] = [];
// O manifesto e oculto (`.manifest.json`): ele inventaria o build e nao deve ser legivel pela web.
$distManifestPath = ($_GESTOR['dist-path'] === '') ? '' : ($_GESTOR['dist-path'].'.manifest.json');
if($distManifestPath !== '' && is_file($distManifestPath)){
	$distManifest = json_decode((string)file_get_contents($distManifestPath), true);
	if(is_array($distManifest) && isset($distManifest['arquivos']) && is_array($distManifest['arquivos'])){
		$_GESTOR['dist-manifest'] = $distManifest['arquivos'];
	}
}

// Em desenvolvimento o fonte tem precedência: editar um asset não pode exigir republicação para
// aparecer na tela. `ASSETS_DIST` permite forçar qualquer um dos dois lados.
$_GESTOR['dist-ativo'] = !empty($_GESTOR['dist-manifest'])
	&& filter_var($_ENV['ASSETS_DIST'] ?? !$_GESTOR['development-env'], FILTER_VALIDATE_BOOLEAN);

require_once($_GESTOR['bibliotecas-path'].'recursos.php');

?>
