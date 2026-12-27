<?php
/**
 * REQ-376: vínculo administrativo por pessoa (Modelo B).
 *
 * O perfil continua dizendo o que cada um pode; o vínculo de `usuarios_administracao`, lacrado com o segredo do servidor,
 * diz quem administra de fato. Um perfil trocado no banco ou por uma falha de tela deixa de bastar.
 *
 * - `admin_autorizar()` só roda depois do "sim" das regras de hoje. Em `observacao`, o modo inicial, devolve sempre `true` e
 *   conta o que seria recusado; em `bloqueio`, recusa.
 * - `admin_menu_sql()` esconde das listagens o que o bloqueio recusa; `admin_perfil_slug()` e `admin_publicar()` cobrem as decisões que
 *   não passam por módulo.
 * - Conceder, revogar e mudar o modo é com `autoridade-administrativa.php`, dona da trava, da transação e do último
 *   administrador. Aqui não há escrita além da contagem.
 * - As funções marcadas como PURAS não usam banco, `$_GESTOR` nem outra biblioteca: o instalador e a Demo as chamam sozinhas.
 */

/** Modo em vigor, contas do escopo de prova e identificador desta instalação. Só a CLI e o instalador gravam estas chaves. */
const ADMIN_ENV_MODO = 'ADMIN_AUTORIZACAO_MODO';
const ADMIN_ENV_CONTAS = 'ADMIN_AUTORIZACAO_CONTAS';
const ADMIN_ENV_INSTALACAO = 'INSTALACAO_ID';

/** REQ-377: política do segundo fator de quem administra. O instalador e a tela Ambiente a ligam; atualização, nunca. */
const ADMIN_ENV_2FA = 'AUTH_2FA_ADMIN_REQUIRED';

const ADMIN_PERFIL = 'administradores';
const ADMIN_TABELA = 'usuarios_administracao';
const ADMIN_LACRE_VERSAO = 1;
const ADMIN_ORIGENS = ['instalador', 'cli', 'painel', 'demo'];

/** Campos do lacre, nesta ordem. Mudar a lista exige nova `ADMIN_LACRE_VERSAO`. */
const ADMIN_LACRE_CAMPOS = ['versao', 'uid', 'instalacao_id', 'id_usuarios', 'estado', 'vigente', 'origem', 'id_usuarios_autor', 'motivo',
    'criado_em', 'encerrado_em', 'id_usuarios_encerrou', 'motivo_encerramento'];
const ADMIN_LACRE_INTEIROS = ['versao', 'id_usuarios', 'vigente', 'id_usuarios_autor', 'criado_em', 'encerrado_em', 'id_usuarios_encerrou'];

/** A Demo não tem segredo a proteger: estes valores são públicos e não valem fora dela. */
const ADMIN_DEMO_SEGREDO = 'demo-conn2flow-segredo-publico';
const ADMIN_DEMO_INSTALACAO = 'de300000000000000000000000000000';

/**
 * Classe de cada módulo do Core: `S` governa a instalação e exige vínculo; `C` é operação comum, que um plano pode entregar a
 * um cliente; `P` é pessoal, sempre aberta. Os três últimos `S` são de semente antiga, sem código no Core.
 */
const ADMIN_CLASSES = [
    'usuarios' => 'S', 'usuarios-perfis' => 'S', 'modulos' => 'S', 'modulos-grupos' => 'S', 'modulos-operacoes' => 'S', 'variables' => 'S',
    'admin-environment' => 'S', 'admin-atualizacoes' => 'S', 'admin-plugins' => 'S', 'admin-cron' => 'S', 'admin-comunicacao' => 'S',
    'admin-ia' => 'S', 'admin-modos-ia' => 'S', 'admin-auditoria' => 'S', 'ftp' => 'S',
    'usuarios-planos' => 'S', 'usuarios-hospedeiro-perfis-admin' => 'S', 'admin-hosts' => 'S',
    'admin-arquivos' => 'C', 'admin-categorias' => 'C', 'admin-componentes' => 'C', 'admin-layouts' => 'C', 'admin-paginas' => 'C',
    'admin-prompts-ia' => 'C', 'admin-templates' => 'C', 'contatos' => 'C', 'cookie-consent' => 'C', 'dashboard-pages' => 'C', 'equipe' => 'C',
    'forms' => 'C', 'forms-search' => 'C', 'forms-submissions' => 'C', 'galleries' => 'C', 'interface' => 'C', 'menus' => 'C',
    'pages-index' => 'C', 'publisher' => 'C', 'publisher-highlights' => 'C', 'publisher-index' => 'C', 'publisher-pages' => 'C',
    'dashboard' => 'P', 'perfil-usuario' => 'P',
];

/** Operações do Core que governam a instalação: as mesmas de `autoridade_itens_sensiveis(true)`. */
const ADMIN_OPERACOES_S = ['acesso-administrador-a-api', 'gerenciar-convites-cadastro', 'gerenciar-segredos-ambiente', 'gerenciar-publicacao-api'];

/** A autoridade não pôde ser conferida. Quem recebe esta exceção recusa a ação. */
final class AutoridadeIndisponivelException extends RuntimeException
{
}

// ===== Modo

/**
 * Modo em vigor. Ausente ou vazio é `observacao`; valor desconhecido é `bloqueio`, para um erro de digitação não abrir a
 * instalação, e fica no log do servidor.
 *
 * @param array|null $env Valores do `.env`; `null` usa os desta requisição.
 * @return string `observacao` ou `bloqueio`.
 */
function admin_modo(?array $env = null): string
{
    static $avisou = false;

    $valor = strtolower(trim((string)(($env ?? $_ENV)[ADMIN_ENV_MODO] ?? '')));
    if ($valor === '' || $valor === 'observacao') return 'observacao';
    if ($valor !== 'bloqueio' && !$avisou) {
        $avisou = true;
        error_log('ADMINISTRACAO: ' . ADMIN_ENV_MODO . ' tem valor desconhecido e está valendo como bloqueio. Corrija com: c2f admin:mode observacao|bloqueio');
    }

    return 'bloqueio';
}

/**
 * Escopo de prova: as únicas contas que sofrem o bloqueio. É um bloqueio parcial, não uma proteção.
 *
 * @return int[]|null `null` quando o bloqueio vale para todos, inclusive se a lista estiver ilegível.
 */
function admin_modo_contas(?array $env = null): ?array
{
    static $avisou = false;

    $valor = trim((string)(($env ?? $_ENV)[ADMIN_ENV_CONTAS] ?? ''));
    if ($valor === '') return null;
    if (!preg_match('/^[1-9][0-9]{0,9}(\s*,\s*[1-9][0-9]{0,9})*$/D', $valor)) {
        if (!$avisou && admin_modo($env) === 'bloqueio') error_log('ADMINISTRACAO: ' . ADMIN_ENV_CONTAS . ' ilegível; o bloqueio vale para todas as contas.');
        $avisou = true;
        return null;
    }

    return array_values(array_unique(array_map('intval', explode(',', $valor))));
}

/** Esta conta está sujeita ao bloqueio agora? */
function admin_bloqueia(int $idUsuario, ?array $env = null): bool
{
    if (admin_modo($env) !== 'bloqueio') return false;
    $contas = admin_modo_contas($env);

    return $contas === null || in_array($idUsuario, $contas, true);
}

// ===== Classe

/**
 * Classe do módulo: `S`, `C` ou `P`. Sem classe declarada vale `C`. O projeto acrescenta `S` pelo filtro `itens-sensiveis`, nunca tira.
 * A chave `classe_administrativa` do manifesto não muda nada aqui: só tira o módulo `C` da lista "sem classe" de `admin:inventory`.
 */
function admin_modulo_classe(string $modulo): string
{
    $classe = ADMIN_CLASSES[$modulo] ?? 'C';

    return $classe === 'C' && in_array($modulo, admin_modulos_s(), true) ? 'S' : $classe;
}

/** @return string[] Módulos `S` do Core e os que o projeto acrescentou. */
function admin_modulos_s(): array
{
    $core = array_keys(ADMIN_CLASSES, 'S', true);
    if (!function_exists('hook_apply_filters')) return $core;
    if (!function_exists('autoridade_itens_sensiveis')) require_once __DIR__ . '/autoridade-administrativa.php';

    return admin_lembrar('modulos-s', static fn() => array_values(array_unique(array_merge($core,
        array_diff(autoridade_itens_sensiveis()['modulos'], array_keys(ADMIN_CLASSES, 'P', true))))));
}

// ===== Lacre

/** Segredo do servidor, ou vazio quando não foi configurado. */
function admin_segredo(): string
{
    global $_CONFIG;

    if (function_exists('demo_ativo') && demo_ativo()) return ADMIN_DEMO_SEGREDO;
    $segredo = (string)($_CONFIG['usuario-hash-password'] ?? $_ENV['USUARIO_HASH_PASSWORD'] ?? '');

    return in_array($segredo, ['SECRET', ADMIN_DEMO_SEGREDO], true) ? '' : $segredo;
}

/** Identificador desta instalação, ou vazio quando falta ou está fora do formato. */
function admin_instalacao_id(?array $env = null): string
{
    if (function_exists('demo_ativo') && demo_ativo()) return ADMIN_DEMO_INSTALACAO;
    $id = (string)(($env ?? $_ENV)[ADMIN_ENV_INSTALACAO] ?? '');

    return preg_match('/^[0-9a-f]{32}$/D', $id) && $id !== ADMIN_DEMO_INSTALACAO ? $id : '';
}

/** Lacre de uma linha de `usuarios_administracao`. Função PURA. @return string Vazio sem segredo ou com texto fora de UTF-8: nunca confere. */
function admin_lacre_calcular(array $linha, string $segredo): string
{
    if ($segredo === '' || $segredo === 'SECRET') return '';
    $valores = [];
    foreach (ADMIN_LACRE_CAMPOS as $campo) {
        $valor = $linha[$campo] ?? null;
        $valores[] = $valor === null ? null : (in_array($campo, ADMIN_LACRE_INTEIROS, true) ? (int)$valor : (string)$valor);
    }
    $texto = json_encode($valores, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    return $texto === false ? '' : hash_hmac('sha256', $texto, hash_hmac('sha256', 'c2f-administracao-v1', $segredo, true));
}

/** O lacre gravado confere? Função PURA. */
function admin_lacre_confere(array $linha, string $segredo): bool
{
    $esperado = admin_lacre_calcular($linha, $segredo);

    return $esperado !== '' && hash_equals($esperado, (string)($linha['lacre'] ?? ''));
}

/**
 * Linha completa e lacrada de um vínculo novo, para gravar. Função PURA, salvo o sorteio de `uid` e o relógio quando omitidos.
 *
 * @param array $dados `id_usuarios`, `instalacao_id`, `origem` e `motivo`; opcionais `id_usuarios_autor`, `uid` e `criado_em`.
 * @return array<string,int|string|null> Coluna => valor, com `lacre`.
 * @throws InvalidArgumentException Dado fora do formato ou segredo ausente.
 */
function admin_vinculo_linha(array $dados, string $segredo): array
{
    $motivo = trim((string)($dados['motivo'] ?? ''));
    if ((int)($dados['id_usuarios'] ?? 0) <= 0 || !preg_match('/^[0-9a-f]{32}$/D', (string)($dados['instalacao_id'] ?? ''))
        || !in_array($dados['origem'] ?? '', ADMIN_ORIGENS, true) || !admin_motivo_valido($motivo)) {
        throw new InvalidArgumentException('vínculo administrativo inválido');
    }
    $linha = [
        'uid' => (string)($dados['uid'] ?? bin2hex(random_bytes(16))),
        'id_usuarios' => (int)$dados['id_usuarios'],
        'instalacao_id' => (string)$dados['instalacao_id'],
        'estado' => 'ativo',
        'vigente' => 1,
        'origem' => (string)$dados['origem'],
        'id_usuarios_autor' => (int)($dados['id_usuarios_autor'] ?? 0) ?: null,
        'motivo' => $motivo,
        'criado_em' => (int)($dados['criado_em'] ?? time()),
        'encerrado_em' => null,
        'id_usuarios_encerrou' => null,
        'motivo_encerramento' => null,
        'versao' => ADMIN_LACRE_VERSAO,
    ];
    $linha['lacre'] = admin_lacre_calcular($linha, $segredo);
    if ($linha['lacre'] === '') throw new InvalidArgumentException('segredo do servidor ausente');

    return $linha;
}

/** Motivo de concessão ou revogação: 10 a 255 caracteres, uma linha. Função PURA. */
function admin_motivo_valido(string $motivo): bool
{
    return preg_match('/^[^\x00-\x1F\x7F]{10,255}$/uD', trim($motivo)) === 1;
}

// ===== Leitura

/** @return array<int,array<string,mixed>> Linhas do banco DESTA instalação. Destino remoto ou erro de leitura lança exceção. */
function admin_linhas(string $sql): array
{
    if (banco_query_destino($sql) !== 'local') throw new AutoridadeIndisponivelException('contexto distribuído');
    $res = banco_query($sql);
    if ($res === false) throw new AutoridadeIndisponivelException('leitura falhou');
    $linhas = [];
    while (is_array($linha = banco_fetch_assoc($res))) $linhas[] = $linha;

    return $linhas;
}

/** Lê uma vez por requisição. Sob a trava da autoridade ou com banco remoto ligado, sempre de novo. Falha não fica guardada. */
function admin_lembrar(string $chave, callable $ler): mixed
{
    global $_GESTOR, $_BANCO;

    if (!empty($_GESTOR['autoridade-em-curso']) || !empty($_BANCO['distribuido'])) return $ler();
    if (!array_key_exists($chave, $_GESTOR['administracao'] ?? [])) $_GESTOR['administracao'][$chave] = $ler();

    return $_GESTOR['administracao'][$chave];
}

/** Esquece o que foi lido nesta requisição. Quem muda conta, perfil ou vínculo chama. */
function admin_esquecer(): void
{
    unset($GLOBALS['_GESTOR']['administracao']);
}

/**
 * Conta com o identificador do perfil (`null` se não vigora) e `governa`: o perfil tem algum módulo `S`?
 *
 * No painel e na API, a situação da conta e do perfil é a de `gestor_conta_ativa()` e `gestor_perfil_vigente()`, que o projeto pode mudar
 * por filtro. Fora deles (instalador, linha de comando), a gravada no banco.
 */
function admin_conta(int $idUsuario): ?array
{
    if ($idUsuario <= 0) return null;

    return admin_lembrar('conta-' . $idUsuario, static function () use ($idUsuario): ?array {
        global $_GESTOR;

        $conta = admin_linhas('SELECT u.id_usuarios AS id_usuarios, u.id_usuarios_pai AS id_usuarios_pai, u.id_usuarios_perfis AS id_usuarios_perfis,'
            . ' u.id_hosts AS id_hosts, u.status AS status, p.id AS perfil, p.status AS perfil_status, EXISTS (SELECT 1 FROM usuarios_perfis_modulos m'
            . ' WHERE m.perfil=p.id AND m.modulo ' . admin_modulos_s_sql() . ') AS governa FROM usuarios u'
            . " LEFT JOIN usuarios_perfis p ON p.id_usuarios_perfis=u.id_usuarios_perfis WHERE u.id_usuarios='" . $idUsuario . "'")[0] ?? null;
        if ($conta === null) return null;
        $idPerfil = (int)$conta['id_usuarios_perfis'];
        // Sob a trava a conta pode ter acabado de mudar: a memória dessas funções não vale.
        if (!empty($_GESTOR['autoridade-em-curso'])) {
            unset($_GESTOR['conta-ativa'][$idUsuario], $_GESTOR['perfil-registro'][$idPerfil], $_GESTOR['perfil-vigente'][$idPerfil]);
        }
        if (function_exists('gestor_perfil_vigente')) {
            if ($conta['perfil'] !== null && gestor_perfil_registro($idPerfil) === null) throw new AutoridadeIndisponivelException('perfil ilegível');
            $conta['perfil'] = gestor_perfil_vigente($idPerfil);
        } elseif ($conta['perfil_status'] !== 'A') {
            $conta['perfil'] = null;
        }
        if (function_exists('gestor_conta_ativa')) {
            $ativa = gestor_conta_ativa($idUsuario);
            if (!empty($_GESTOR['conta-ilegivel'][$idUsuario])) throw new AutoridadeIndisponivelException('conta ilegível');
            $conta['status'] = $ativa ? 'A' : ($conta['status'] === 'A' ? 'I' : $conta['status']);
        }
        unset($conta['perfil_status'], $conta['id_usuarios_perfis']);

        return $conta;
    });
}

/** Conta própria e ativa: não é membro de equipe nem conta filha de host antigo. */
function admin_conta_propria(?array $conta): bool
{
    return $conta !== null && $conta['status'] === 'A' && $conta['perfil'] !== null && empty($conta['id_usuarios_pai']) && empty($conta['id_hosts']);
}

/** O perfil da conta administra a instalação: `administradores` ou qualquer um com módulo `S` gravado. Função PURA. */
function admin_conta_administrativa(array $conta): bool
{
    return $conta['perfil'] !== null && ($conta['perfil'] === ADMIN_PERFIL || !empty($conta['governa']));
}

/** Trecho `IN (...)` dos módulos `S`. */
function admin_modulos_s_sql(): string
{
    return "IN ('" . implode("','", array_map(static fn($id) => banco_escape_field((string)$id), admin_modulos_s())) . "')";
}

/**
 * Situação do vínculo em vigor da conta. Nunca lança.
 *
 * @return string `ativo`, `ausente`, `lacre-invalido` ou `ilegivel`.
 */
function admin_vinculo_ler(int $idUsuario, ?array $env = null): string
{
    $instalacao = admin_instalacao_id($env);
    if ($idUsuario <= 0 || $instalacao === '') return 'ausente';
    try {
        return admin_lembrar('vinculo-' . $idUsuario . '-' . $instalacao, static function () use ($idUsuario, $instalacao): string {
            $linha = admin_linhas('SELECT * FROM ' . ADMIN_TABELA . " WHERE id_usuarios='" . $idUsuario . "' AND instalacao_id='" . $instalacao . "' AND vigente=1")[0] ?? null;
            if ($linha === null) return 'ausente';

            return $linha['estado'] === 'ativo' && admin_lacre_confere($linha, admin_segredo()) ? 'ativo' : 'lacre-invalido';
        });
    } catch (Throwable $e) {
        return 'ilegivel';
    }
}

/** A conta administra esta instalação? Conta própria e ativa, com vínculo válido. Não depende do modo; na dúvida, não. */
function admin_vinculo_ativo(int $idUsuario, ?array $env = null): bool
{
    try {
        return admin_conta_propria(admin_conta($idUsuario)) && admin_vinculo_ler($idUsuario, $env) === 'ativo';
    } catch (Throwable $e) {
        return false;
    }
}

// ===== Decisão

/**
 * De onde vem o pedido. O painel aberto no iframe do módulo distribuído cria uma sessão web comum no Central: quem a
 * distingue é o método de login gravado nela. Sessão antiga, sem método, é web; sessão que não está no banco lança exceção.
 *
 * @param array $usuario Retorno de `gestor_usuario()` ou identidade da API.
 * @return string `web`, `app`, `distribuido` ou `pat`.
 */
function admin_canal(array $usuario): string
{
    global $_GESTOR;

    if (!empty($usuario['api_token'])) return 'pat';
    if (isset($usuario['oauth_canal'])) return $usuario['oauth_canal'] === 'mobile' ? 'app' : 'distribuido';
    if (!empty($_GESTOR['distributed-context'])) return 'distribuido';
    // Conta lida do banco numa requisição da API não traz as marcas do token: vale a identidade que a API validou.
    if (isset($_GESTOR['api-identidade'])) return admin_canal(array_intersect_key($_GESTOR['api-identidade'], ['api_token' => 1]) + ['oauth_canal' => $_GESTOR['api-identidade']['oauth_canal'] ?? '']);

    return preg_replace('/\+2fa$/D', '', admin_sessao_metodo()) === 'distributed' ? 'distribuido' : 'web';
}

/** Método de login gravado na sessão desta requisição. Vazio sem sessão ou em sessão antiga; sessão que não está no banco lança exceção. */
function admin_sessao_metodo(): string
{
    $sessao = (string)($GLOBALS['_GESTOR']['usuario-token-id'] ?? '');
    if ($sessao === '') return '';

    return admin_lembrar('sessao-' . $sessao, static function () use ($sessao): string {
        $linha = admin_linhas("SELECT metodo_login FROM usuarios_tokens WHERE pubID='" . banco_escape_field($sessao) . "'")[0] ?? null;
        if ($linha === null) throw new AutoridadeIndisponivelException('sessão ausente');

        return (string)($linha['metodo_login'] ?? '');
    });
}

// ===== Segundo fator de quem administra (REQ-377)

/**
 * A política `AUTH_2FA_ADMIN_REQUIRED` está ligada? Ausente, vazia ou `false` é desligada; valor desconhecido é ligada, para um
 * erro de digitação não a desligar, e fica no log do servidor.
 *
 * @param array|null $env Valores do `.env`; `null` usa os desta requisição.
 */
function two_factor_politica_admin(?array $env = null): bool
{
    static $avisou = false;

    $valor = strtolower(trim((string)(($env ?? $_ENV)[ADMIN_ENV_2FA] ?? '')));
    if ($valor === '' || $valor === 'false') return false;
    if ($valor !== 'true' && !$avisou) {
        $avisou = true;
        error_log('ADMINISTRACAO: ' . ADMIN_ENV_2FA . ' tem valor desconhecido e está valendo como true.');
    }

    return true;
}

/**
 * A sessão do navegador desta requisição é desta pessoa, foi aberta com senha e aplicativo, e a conta ainda usa o aplicativo? Não
 * depende da política.
 *
 * Só `password+2fa` serve: login social, código por e-mail, sessão sem método e a do canal distribuído não provam a senha aqui.
 *
 * @throws AutoridadeIndisponivelException A sessão não pôde ser lida.
 */
function admin_sessao_provada(int $idUsuario): bool
{
    require_once __DIR__ . '/2fa.php';

    return $idUsuario > 0 && $idUsuario === (int)($GLOBALS['_GESTOR']['usuario-id'] ?? 0) && admin_sessao_metodo() === 'password+2fa'
        && two_factor_exigencia($idUsuario)['fator_atual'] === 'app';
}

/**
 * Esta requisição pode criar para a conta uma credencial que vale fora da sessão (chave de API, par do canal distribuído)? Com a política
 * ligada, a de quem ela alcança só nasce em sessão provada. Desligada, não lê o banco; sem conseguir ler, com ela ligada, não pode.
 */
function admin_credencial_permitida(int $idUsuario): bool
{
    if (!two_factor_politica_admin()) return true;
    require_once __DIR__ . '/2fa.php';
    try {
        return two_factor_admin_alvo($idUsuario) === false || admin_sessao_provada($idUsuario);
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * A sessão é de administrador alcançado pela política e ainda não foi provada? Ela só chega à matrícula do segundo fator, à área
 * pessoal e à saída.
 *
 * É calculada a cada requisição, não gravada: alcança também a sessão antiga, a conta promovida depois e a política ligada com
 * gente dentro. Vale só para o navegador e para a própria pessoa da sessão; chave de API, app e operador delegado de outra instalação
 * têm regra própria em quem autoriza. Com a política desligada não lê o banco. Sem conseguir ler, com ela ligada, é limitada.
 *
 * A sessão do painel distribuído só é plena se o par de tokens dela nasceu de senha e aplicativo (`distributed+2fa`) e dentro do iframe:
 * o mesmo cookie reenviado fora dele não vale.
 *
 * @param array $usuario Retorno de `gestor_usuario()` ou identidade da API.
 */
function admin_sessao_limitada(array $usuario): bool
{
    if (!two_factor_politica_admin()) return false;
    $id = (int)($usuario['id_usuarios'] ?? 0);
    $gestor = $GLOBALS['_GESTOR'];
    if ($id <= 0 || $id !== (int)($gestor['usuario-id'] ?? 0)) return false;
    if (!empty($usuario['api_token']) || isset($usuario['oauth_canal']) || isset($gestor['api-identidade']) || !empty($gestor['distributed-context']['delegado'])) return false;
    require_once __DIR__ . '/2fa.php';
    $iframe = !empty($gestor['distributed-context']) || ($gestor['distributed-frame']['tipo'] ?? '') === 'portal';
    try {
        return admin_lembrar('limitada-' . $id . '-' . ($gestor['usuario-token-id'] ?? '') . ($iframe ? '-iframe' : ''), static function () use ($id, $iframe): bool {
            $plena = in_array(admin_sessao_metodo(), $iframe ? ['password+2fa', 'distributed+2fa'] : ['password+2fa'], true);
            $exigencia = two_factor_exigencia($id);
            if ($exigencia['modo'] === 'indisponivel') throw new AutoridadeIndisponivelException('segundo fator ilegível');

            return $exigencia['admin'] && !($exigencia['fator_atual'] === 'app' && $plena);
        });
    } catch (Throwable $e) {
        return true;
    }
}

/**
 * O canal desta requisição não prova senha e aplicativo e, com a política ligada, não alcança a classe `S`? Só o navegador prova, e a
 * chave de API vale como credencial de integração. Canal ilegível conta como sem prova.
 *
 * @param string $canal Vazio deduz por `admin_canal()`; volta preenchido.
 */
function admin_canal_sem_prova(array $usuario, string &$canal = ''): bool
{
    if (!two_factor_politica_admin()) return false;
    try {
        if ($canal === '') $canal = admin_canal($usuario);
    } catch (Throwable $e) {
        return true;
    }

    return !in_array($canal, ['web', 'pat'], true);
}

/**
 * Recusa do segundo fator, que vale também em `observacao` (REQ-377). Vazio = permite; política desligada responde sem ler nada.
 *
 * @return array{0:string,1:string} Motivo e canal.
 */
function admin_segundo_fator_recusa(array $usuario, string $modulo, bool $comOperacao, string $canal = ''): array
{
    if (!two_factor_politica_admin()) return ['', $canal];
    // A sessão sem prova só chega à área pessoal, sem as operações dela.
    if (in_array($canal, ['', 'web'], true) && ($modulo !== 'perfil-usuario' || $comOperacao) && admin_sessao_limitada($usuario)) {
        try {
            return ['segundo-fator', $canal ?: admin_canal($usuario)];
        } catch (Throwable $e) {
            return ['segundo-fator', 'web'];
        }
    }

    return admin_modulo_classe($modulo) === 'S' && admin_canal_sem_prova($usuario, $canal) ? ['canal', $canal] : ['', $canal];
}

/**
 * Por que a regra nova recusaria este acesso. Vazio = permite. Não olha o modo.
 *
 * @return array{0:string,1:string} Motivo e canal (vazio quando não foi preciso saber).
 */
function admin_motivo_recusa(array $usuario, string $modulo, bool $comOperacao, string $canal = ''): array
{
    $classe = admin_modulo_classe($modulo);
    // A área pessoal fica sempre ao alcance, com as operações dela.
    if ($classe === 'P' && (!$comOperacao || $modulo === 'perfil-usuario')) return ['', $canal];

    $id = (int)($usuario['id_usuarios'] ?? 0);
    $conta = admin_conta($id);
    $vinculo = static fn(int $dono) => match ($situacao = admin_vinculo_ler($dono)) {
        'ativo' => '', 'ausente' => 'sem-vinculo', 'ilegivel' => throw new AutoridadeIndisponivelException('vínculo ilegível'), default => $situacao,
    };

    if ($classe === 'S') {
        if ($canal === '') $canal = admin_canal($usuario);
        if (!in_array($canal, ['web', 'pat'], true)) return ['canal', $canal];
        if (!admin_conta_propria($conta)) return ['conta-dependente', $canal];

        return [$vinculo($id), $canal];
    }

    // Operador sem conta local (canal distribuído) e conta filha de host antigo seguem como hoje fora de `S`.
    if ($conta === null || !empty($conta['id_hosts'])) return ['', $canal];
    // Membro de equipe vale pela conta titular.
    $dono = empty($conta['id_usuarios_pai']) ? $id : (int)$conta['id_usuarios_pai'];
    if ($dono !== $id) $conta = admin_conta($dono);
    if ($conta === null || !admin_conta_administrativa($conta)) return ['', $canal];

    return [$vinculo($dono), $canal];
}

/**
 * Última palavra sobre um acesso que as regras de hoje já permitiram. Só transforma "sim" em "não": pelo vínculo, só em `bloqueio`;
 * pelo segundo fator, sempre que a política estiver ligada.
 *
 * Chamar apenas depois do "sim": aqui não se confere perfil, módulo nem operação. Pergunta que só monta tela não é contada, e em
 * `observacao` nem lê o banco (`admin_uso()`).
 *
 * @param array $usuario Retorno de `gestor_usuario()` ou identidade da API.
 * @param string $modulo Módulo pedido; vazio (página sem módulo) permite.
 * @param string|false $operacao Operação pedida, se houver.
 * @param string $canal `web`, `app`, `distribuido` ou `pat`; vazio deduz por `admin_canal()`.
 */
function admin_autorizar(array $usuario, string $modulo, $operacao = false, string $canal = ''): bool
{
    if ($modulo === '') return true;
    $id = (int)($usuario['id_usuarios'] ?? 0);
    $uso = admin_uso($usuario, $modulo, $canal);
    $comOperacao = $operacao !== false && (string)$operacao !== '';
    [$motivo, $canalUsado] = admin_segundo_fator_recusa($usuario, $modulo, $comOperacao, $canal);
    if ($motivo !== '') {
        if ($uso) admin_recusa_contar(true, $canalUsado, $modulo, $motivo, $id);

        return false;
    }
    if (!$uso && admin_modo() === 'observacao') return true;
    try {
        [$motivo, $canalUsado] = admin_motivo_recusa($usuario, $modulo, $comOperacao, $canal);
    } catch (Throwable $e) {
        [$motivo, $canalUsado] = ['ilegivel', $canal];
    }
    if ($motivo === '') return true;
    $bloqueia = admin_bloqueia_pessoa($id);
    if ($uso) admin_recusa_contar($bloqueia, $canalUsado, $modulo, $motivo, $id);

    return !$bloqueia;
}

/**
 * O pedido usa o módulo ou só pergunta por ele para montar menu, atalho ou botão? Uso é a página do próprio módulo, uma ação (AJAX ou
 * envio de formulário) e qualquer pedido da API ou do canal distribuído.
 */
function admin_uso(array $usuario, string $modulo, string $canal = ''): bool
{
    global $_GESTOR;

    if (!empty($_GESTOR['administracao-consulta'])) return false;
    if ($canal !== '' || !empty($usuario['api_token']) || isset($usuario['oauth_canal']) || isset($_GESTOR['api-identidade'])) return true;
    // Permissões de outra pessoa são sempre consulta.
    if ((int)($usuario['id_usuarios'] ?? 0) !== (int)($_GESTOR['usuario-id'] ?? 0)) return false;

    return $modulo === (string)($_GESTOR['modulo'] ?? '') || !empty($_GESTOR['ajax']) || ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/** Executa `$montar` como consulta: as permissões perguntadas dentro dela servem para mostrar uma lista e não são contadas. */
function admin_consultar(callable $montar): mixed
{
    global $_GESTOR;

    $antes = $_GESTOR['administracao-consulta'] ?? false;
    $_GESTOR['administracao-consulta'] = true;
    try {
        return $montar();
    } finally {
        $_GESTOR['administracao-consulta'] = $antes;
    }
}

/** `admin_bloqueia()` com a equipe: no escopo de prova, o membro também é alcançado quando o titular está na lista. */
function admin_bloqueia_pessoa(int $idUsuario): bool
{
    if (admin_modo() !== 'bloqueio') return false;
    if (admin_bloqueia($idUsuario)) return true;
    try {
        return admin_bloqueia((int)(admin_conta($idUsuario)['id_usuarios_pai'] ?? 0));
    } catch (Throwable $e) {
        return false;
    }
}

/** Motivo da recusa em um módulo da classe `S` ou `C`, para as decisões que não têm módulo. Leitura que falha é recusa. */
function admin_motivo_da_classe(array $usuario, string $classe): string
{
    try {
        return admin_motivo_recusa($usuario, $classe === 'S' ? 'usuarios' : '-', false)[0];
    } catch (Throwable $e) {
        return 'ilegivel';
    }
}

/**
 * Condição SQL que tira das listagens de permissão o que o bloqueio e o segundo fator recusam. Vazia em `observacao` com a política do
 * segundo fator desligada, sem ler o banco.
 *
 * É só para menus e listas. A consulta que decide um acesso usa `admin_autorizar()`: por aqui a recusa não seria contada.
 *
 * @param string $coluna `modulo` ou `operacao`.
 */
function admin_menu_sql(array $usuario, string $coluna = 'modulo'): string
{
    if (admin_sessao_limitada($usuario)) return $coluna === 'operacao' ? ' AND 1=0' : " AND modulo='perfil-usuario'";
    $semS = $coluna === 'operacao' ? ' AND operacao NOT IN (SELECT id FROM modulos_operacoes WHERE id IS NOT NULL AND modulo_id ' . admin_modulos_s_sql() . ')'
        : ' AND modulo NOT ' . admin_modulos_s_sql();
    $cortaS = admin_canal_sem_prova($usuario);
    if (!admin_bloqueia_pessoa((int)($usuario['id_usuarios'] ?? 0))) return $cortaS ? $semS : '';
    $em = static fn(array $modulos) => "IN ('" . implode("','", $modulos) . "')";
    if (admin_motivo_da_classe($usuario, 'C') !== '') {
        return $coluna === 'operacao' ? " AND operacao IN (SELECT id FROM modulos_operacoes WHERE modulo_id='perfil-usuario')"
            : ' AND modulo ' . $em(array_keys(ADMIN_CLASSES, 'P', true));
    }

    return $cortaS || admin_motivo_da_classe($usuario, 'S') !== '' ? $semS : '';
}

/**
 * Identificador do perfil para quem compara com `administradores` em vez de pedir um módulo. Em bloqueio, perfil administrativo sem
 * vínculo fica vazio, como um perfil inativo. `administradores` vale por governar a instalação: fica vazio também onde `S` é recusado
 * (sessão do canal distribuído, membro de equipe e conta de host). Com a política do segundo fator ligada, some também na sessão
 * limitada e, para `administradores`, nos canais que não provam senha e aplicativo.
 */
function admin_perfil_slug(int $idUsuario, string $perfil): string
{
    $conta = ['id_usuarios' => $idUsuario];
    if ($perfil === '' || admin_sessao_limitada($conta) || ($perfil === ADMIN_PERFIL && admin_canal_sem_prova($conta))) return '';
    if (!admin_bloqueia_pessoa($idUsuario)) return $perfil;

    return admin_motivo_da_classe($conta, 'C') !== '' || ($perfil === ADMIN_PERFIL && admin_motivo_da_classe($conta, 'S') !== '') ? '' : $perfil;
}

/**
 * A conta pode publicar pela API? Em bloqueio, só com vínculo. Chamar depois do "sim" de hoje.
 *
 * @param bool $contar Soma a recusa, real ou potencial. Sem isto, `observacao` não lê o banco.
 */
function admin_publicar(int $idUsuario, bool $contar = false): bool
{
    $bloqueia = admin_bloqueia_pessoa($idUsuario);
    if ((!$bloqueia && !$contar) || admin_vinculo_ativo($idUsuario)) return true;
    if ($contar) admin_recusa_contar($bloqueia, 'pat', 'publicacao', 'sem-vinculo', $idUsuario);

    return !$bloqueia;
}

/**
 * Soma a recusa na contagem diária de `api_rate_limits`, como a medição da API: `OBS:` a que haveria em `bloqueio`, `REC:` a que
 * houve. Guarda canal, módulo, motivo e número da conta. Cada combinação conta uma vez por requisição.
 *
 * Só anota; a escrita é uma, no fim da requisição. Assim ela não entra na transação de quem pediu a decisão, não prende linha nem
 * muda o último id ou as linhas afetadas que o código em volta vai ler.
 */
function admin_recusa_contar(bool $recusou, string $canal, string $modulo, string $motivo, int $idUsuario): void
{
    static $contadas = [];

    if (function_exists('demo_ativo') && demo_ativo()) return;
    if (!$contadas) {
        register_shutdown_function(static function () use (&$contadas): void {
            // Em ordem: duas requisições juntas pegam as linhas na mesma sequência e não se travam.
            ksort($contadas);
            admin_recusa_gravar(array_values($contadas));
        });
    }
    $rota = ($recusou ? 'REC:' : 'OBS:') . ($canal ?: '-') . ':' . substr((string)preg_replace('/[^a-z0-9_-]/', '', strtolower($modulo)), 0, 100) . ':' . $motivo;
    $contadas[$rota . ' ' . $idUsuario] = [$rota, $idUsuario];
}

/** Escrita da contagem. Falhar não muda nada para quem fez a requisição. @param array<int,array{0:string,1:int}> $contadas */
function admin_recusa_gravar(array $contadas): void
{
    global $_BANCO;

    if (!$contadas || !empty($_BANCO['distribuido'])) return;
    try {
        $dia = intdiv(time(), 86400) * 86400;
        $linhas = array_map(static fn(array $c) => "('" . banco_escape_field($c[0]) . "', 'conta:" . $c[1] . "', " . $dia . ', 1, CURRENT_TIMESTAMP)', $contadas);
        $soma = ($_BANCO['tipo'] ?? '') === 'sqlite' ? 'ON CONFLICT(route, subject, window_start) DO UPDATE SET' : 'ON DUPLICATE KEY UPDATE';
        banco_query('INSERT INTO api_rate_limits (route, subject, window_start, request_count, updated_at) VALUES ' . implode(', ', $linhas) . ' ' . $soma
            . ' request_count=request_count+1, updated_at=CURRENT_TIMESTAMP');
    } catch (Throwable $e) {
        error_log('ADMINISTRACAO: contagem de recusa falhou (' . get_class($e) . ')');
    }
}

// ===== Sementes

/**
 * Linhas de semente que dariam poder sobre a instalação a um perfil que não o tem. Função PURA.
 *
 * O atualizador chama antes de inserir, só com as linhas NOVAS, e deixa de fora as devolvidas. `administradores` e perfil que
 * já tem módulo `S` não são afetados.
 *
 * @param string $tabela `usuarios_perfis_modulos` ou `usuarios_perfis_modulos_operacoes`; outra não recusa nada.
 * @param array<int|string,array> $linhas Linhas da semente.
 * @param string[] $perfisComS Perfis que hoje têm algum módulo `S` no banco.
 * @param array<string,string> $operacoesModulo Operação => módulo, do catálogo; reconhece operação de módulo `S` fora de `ADMIN_OPERACOES_S`.
 * @return array<int|string,array> As recusadas, com as chaves originais.
 */
function admin_semente_recusadas(string $tabela, array $linhas, array $perfisComS, array $operacoesModulo = []): array
{
    if (!in_array($tabela, ['usuarios_perfis_modulos', 'usuarios_perfis_modulos_operacoes'], true)) return [];
    $livres = array_merge([ADMIN_PERFIL], array_map('strval', $perfisComS));

    return array_filter($linhas, static function (array $linha) use ($tabela, $livres, $operacoesModulo): bool {
        if (in_array((string)($linha['perfil'] ?? ''), $livres, true)) return false;
        if ($tabela === 'usuarios_perfis_modulos') return (ADMIN_CLASSES[(string)($linha['modulo'] ?? '')] ?? '') === 'S';
        $operacao = (string)($linha['operacao'] ?? '');

        return in_array($operacao, ADMIN_OPERACOES_S, true) || (ADMIN_CLASSES[(string)($operacoesModulo[$operacao] ?? '')] ?? '') === 'S';
    });
}
