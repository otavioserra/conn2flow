<?php
/**
 * REQ-404: autoridade administrativa da instalação.
 *
 * Reúne as decisões que não cabem na permissão de módulo: quem pode conceder ou retirar a publicação pela API, quais
 * módulos e operações não se delegam, e quem são hoje os administradores e publicadores efetivos.
 *
 * - Não há tabela nem lista própria: tudo sai de contas, perfis, permissões e `AUTH_API_ALLOWED_PROFILES`.
 * - Leitura que falha é recusa. As consultas usam `banco_query()` para distinguir erro de resultado vazio.
 * - Extensão pelos filtros `publicacao.decidir`, `itens-sensiveis` e `mudanca.decidir` (namespace `autoridade-administrativa`).
 * - Toda mudança que possa tirar o último administrador ou publicador passa por `autoridade_executar()`.
 * - Contas e perfis mudam por `autoridade_conta_mudar()` e `autoridade_perfil_mudar()` (REQ-405).
 * - Módulos, operações e os textos deles mudam por `autoridade_catalogo_mudar()`; pacote de plugin instalado pela web
 *   passa por `autoridade_pacote_conferir()` (REQ-413).
 * - O vínculo administrativo por pessoa e o modo de autorização mudam por `autoridade_vinculo_*()` e
 *   `autoridade_modo_gravar()` (REQ-376). Em bloqueio, conta sem vínculo não conta como administradora nem publicadora.
 */

require_once __DIR__ . '/ambiente-env.php';
require_once __DIR__ . '/usuario.php';
require_once __DIR__ . '/administracao-vinculo.php';

const AUTORIDADE_MODULO_AMBIENTE = 'admin-environment';
const AUTORIDADE_OPERACAO_PUBLICACAO = 'gerenciar-publicacao-api';

/** Só lê. É sensível, porque ninguém o concede sem ter, mas não pesa na comparação entre administradores (REQ-444). */
const AUTORIDADE_MODULO_AUDITORIA = 'admin-auditoria';

/** Módulo que o operador precisa ter, no momento da gravação, para mudar cada tipo de registro. */
const AUTORIDADE_MODULOS_MUDANCA = ['conta' => 'usuarios', 'perfil' => 'usuarios-perfis'];

/** Lista de perfis que publicam e limite dos PATs anteriores a cada concessão. */
const AUTORIDADE_ENV_LISTA = 'AUTH_API_ALLOWED_PROFILES';
const AUTORIDADE_ENV_CORTES = 'AUTH_API_PROFILES_PAT_CUTOFF';

/** Segundos de espera pela trava da instalação. */
const AUTORIDADE_TRAVA_ESPERA = 10;

// ===== Leitura

/** @return array<int,array<string,mixed>> Linhas da consulta. Erro de leitura lança exceção. */
function autoridade_linhas(string $sql): array
{
    global $_BANCO;

    // A autoridade é a desta instalação: nunca pelo canal distribuído.
    if (!empty($_BANCO['distribuido'])) throw new AutoridadeIndisponivelException('contexto distribuído');
    $res = banco_query($sql);
    if ($res === false) throw new AutoridadeIndisponivelException('leitura falhou');
    $linhas = [];
    while (is_array($linha = banco_fetch_assoc($res))) $linhas[] = $linha;

    return $linhas;
}

/** Trecho `IN (...)` com os valores escapados; lista vazia nunca casa. */
function autoridade_sql_in(array $valores): string
{
    if (!$valores) return 'IN (NULL)';

    return "IN ('" . implode("','", array_map(static fn($valor) => banco_escape_field((string)$valor), $valores)) . "')";
}

/** Valores do `.env` em disco. `$_ENV` é do início da requisição e pode já estar velho. */
function autoridade_env(): array
{
    global $_GESTOR;

    $arquivo = (string)($_GESTOR['AUTH_PATH_SERVER'] ?? '') . '.env';
    if ($arquivo === '.env' || !file_exists($arquivo)) return $_ENV;
    $conteudo = @file_get_contents($arquivo);
    if ($conteudo === false) throw new AutoridadeIndisponivelException('.env ilegível');
    try {
        return ambiente_env_valores($conteudo);
    } catch (\Dotenv\Exception\InvalidFileException $e) {
        throw new AutoridadeIndisponivelException('.env inválido');
    }
}

/** @return string[] Ids de perfis da lista de publicação. */
function autoridade_lista_publicacao(?array $env = null): array
{
    return usuario_api_perfis_privilegiados(($env ?? autoridade_env())[AUTORIDADE_ENV_LISTA] ?? '1');
}

/** @return string[] Só os ids que podem existir em `usuarios_perfis`. */
function autoridade_ids_validos(array $ids): array
{
    return array_values(array_unique(array_filter(array_map('strval', $ids), static fn($id) => preg_match('/^[1-9][0-9]{0,9}$/D', $id) === 1)));
}

/** Conta ativa com perfil ativo, ou `null`. */
function autoridade_conta(int $idUsuario): ?array
{
    if ($idUsuario <= 0) return null;

    return autoridade_linhas("SELECT u.id_usuarios AS id_usuarios, u.id_usuarios_pai AS id_usuarios_pai, p.id_usuarios_perfis AS id_usuarios_perfis,"
        . " p.id AS perfil, p.id_usuarios_dono AS id_usuarios_dono FROM usuarios u JOIN usuarios_perfis p ON p.id_usuarios_perfis=u.id_usuarios_perfis"
        . " WHERE u.id_usuarios='" . $idUsuario . "' AND u.status='A' AND p.status='A'")[0] ?? null;
}

// ===== Itens sensíveis

/**
 * Módulos e operações que governam a instalação: não se delegam à equipe nem se concedem acima da autoridade atual.
 *
 * A lista é por nome, sem o prefixo `admin-`: planos de hospedagem entregam telas `admin-*` a clientes.
 *
 * @return array{modulos:string[],operacoes:string[]}
 */
function autoridade_itens_sensiveis(bool $soCore = false): array
{
    $core = [
        'modulos' => [
            'usuarios', 'usuarios-perfis', 'usuarios-planos', 'usuarios-hospedeiro-perfis-admin',
            'modulos', 'modulos-grupos', 'modulos-operacoes', 'variables',
            'admin-environment', 'admin-atualizacoes', 'admin-plugins', 'admin-hosts', 'admin-cron', 'admin-comunicacao', 'admin-ia',
            'admin-auditoria',
        ],
        'operacoes' => [
            'acesso-administrador-a-api', 'gerenciar-convites-cadastro', 'gerenciar-segredos-ambiente', AUTORIDADE_OPERACAO_PUBLICACAO,
        ], // Mudou aqui, muda também em `ADMIN_OPERACOES_S` e `ADMIN_CLASSES`.
    ];
    if ($soCore || !function_exists('hook_apply_filters')) return $core;

    $filtrada = hook_apply_filters('autoridade-administrativa', 'itens-sensiveis', $core);
    foreach (['modulos', 'operacoes'] as $tipo) {
        if (!is_array($filtrada) || !is_array($filtrada[$tipo] ?? null) || array_filter($filtrada[$tipo], static fn($id) => !is_string($id) || $id === '')) return $core;
    }

    return ['modulos' => array_values(array_unique($filtrada['modulos'])), 'operacoes' => array_values(array_unique($filtrada['operacoes']))];
}

function autoridade_modulo_sensivel(string $modulo): bool
{
    return in_array($modulo, autoridade_itens_sensiveis()['modulos'], true);
}

/** Toda operação de um módulo sensível também é sensível. */
function autoridade_operacao_sensivel(string $operacao, string $modulo = ''): bool
{
    return in_array($operacao, autoridade_itens_sensiveis()['operacoes'], true) || ($modulo !== '' && autoridade_modulo_sensivel($modulo));
}

/**
 * Itens sensíveis que a conta tem hoje. Conta ou perfil inativo e membro de equipe não têm nenhum; em bloqueio, conta sem
 * vínculo também não.
 *
 * É a autoridade para comparar, não o acesso: inclui o módulo de auditoria para quem tem o resto do perfil nativo. Conceder esse
 * módulo exige mais: ver `autoridade_auditoria_concede()`.
 *
 * @return array{modulos:string[],operacoes:string[]}
 */
function autoridade_sensiveis_do_usuario(int $idUsuario): array
{
    $conta = autoridade_conta($idUsuario);
    if ($conta === null || !empty($conta['id_usuarios_pai']) || !autoridade_com_vinculo([$idUsuario])) return ['modulos' => [], 'operacoes' => []];

    $tem = autoridade_sensiveis_do_perfil((string)$conta['perfil']);
    if (autoridade_auditoria_implicita($tem)) $tem['modulos'][] = AUTORIDADE_MODULO_AUDITORIA;

    return $tem;
}

/**
 * REQ-444: o módulo de auditoria chega por atualização só ao perfil `administradores`. O perfil administrativo criado na instalação,
 * que tinha tudo o que aquele tinha, continua com a mesma autoridade sobre contas e perfis. Quem não tinha tudo segue sem ela. A
 * entrada no módulo continua a depender da permissão gravada.
 */
function autoridade_auditoria_implicita(array $tem): bool
{
    if (!$tem['modulos'] || in_array(AUTORIDADE_MODULO_AUDITORIA, $tem['modulos'], true)) return false;
    $nativo = autoridade_sensiveis_do_perfil(ADMIN_PERFIL);

    return in_array(AUTORIDADE_MODULO_AUDITORIA, $nativo['modulos'], true) && count($nativo['modulos']) > 1
        && !array_diff(autoridade_itens_fora($nativo, $tem), [AUTORIDADE_OPERACAO_PUBLICACAO, AUTORIDADE_MODULO_AUDITORIA]);
}

/**
 * O operador pode dar o módulo de auditoria? Quem o tem gravado, pode. Quem só o tem na comparação precisa também de todos os itens
 * sensíveis em uso: com o perfil nativo reduzido, cobri-lo não faz de ninguém administrador. A operação de publicação não pesa.
 *
 * @param bool $soCore Contam só os itens do Core. É a regra de pôr uma conta num perfil que já tem o módulo: quem não tem um item do
 *                     projeto que está noutro perfil já podia fazer isso antes de o módulo existir.
 */
function autoridade_auditoria_concede(int $operador, bool $soCore = false): bool
{
    $conta = autoridade_conta($operador);
    if ($conta === null) return false;
    if (in_array(AUTORIDADE_MODULO_AUDITORIA, autoridade_sensiveis_do_perfil((string)$conta['perfil'])['modulos'], true)) return true;
    if (!$soCore) return autoridade_cobre_em_uso($operador);
    $tem = autoridade_sensiveis_do_usuario($operador);
    $tem['operacoes'][] = AUTORIDADE_OPERACAO_PUBLICACAO;

    return autoridade_cobre_core($tem);
}

/** A escrita deu o módulo de auditoria a quem não o alcançava? @return string[] O módulo, quando o operador não o concede. */
function autoridade_auditoria_dada(array $antes, array $depois, bool $concede): array
{
    return !$concede && in_array(AUTORIDADE_MODULO_AUDITORIA, $depois['modulos'], true) && !in_array(AUTORIDADE_MODULO_AUDITORIA, $antes['modulos'], true)
        ? [AUTORIDADE_MODULO_AUDITORIA] : [];
}

/**
 * Itens sensíveis gravados para um perfil, mesmo inativo: reativá-lo devolve todos.
 *
 * @param string $perfil Identificador textual, o mesmo em todos os idiomas.
 * @return array{modulos:string[],operacoes:string[]}
 */
function autoridade_sensiveis_do_perfil(string $perfil): array
{
    if ($perfil === '') return ['modulos' => [], 'operacoes' => []];

    return autoridade_sensiveis_concedidos("='" . banco_escape_field($perfil) . "'");
}

/**
 * Itens sensíveis concedidos aos perfis da condição SQL. Só conta o módulo que existe na instalação, cadastrado ou com
 * código: a semente cita módulos que o Core não distribui, e comparar por eles separaria perfis iguais. O cadastro
 * sozinho não basta, porque quem tem a tela de módulos pode renomear um e fazê-lo sumir da comparação. O que o projeto
 * acrescentou pelo filtro conta sempre.
 *
 * @return array{modulos:string[],operacoes:string[]}
 */
function autoridade_sensiveis_concedidos(string $condicao): array
{
    $porPerfil = autoridade_sensiveis_por_perfil($condicao);

    return [
        'modulos' => array_values(array_unique(array_merge([], ...array_column($porPerfil, 'modulos')))),
        'operacoes' => array_values(array_unique(array_merge([], ...array_column($porPerfil, 'operacoes')))),
    ];
}

/** A mesma leitura, separada por perfil: duas consultas, quantos perfis forem. @return array<string,array{modulos:string[],operacoes:string[]}> */
function autoridade_sensiveis_por_perfil(string $condicao): array
{
    $sensiveis = autoridade_itens_sensiveis();
    $core = autoridade_itens_sensiveis(true)['modulos'];
    $porPerfil = [];
    foreach (autoridade_linhas('SELECT DISTINCT p.perfil AS perfil, p.modulo AS modulo, m.id AS cadastrado FROM usuarios_perfis_modulos p LEFT JOIN modulos m ON m.id=p.modulo'
        . ' WHERE p.perfil ' . $condicao . ' AND p.modulo ' . autoridade_sql_in($sensiveis['modulos'])) as $linha) {
        if ($linha['cadastrado'] === null && in_array($linha['modulo'], $core, true) && !is_dir(__DIR__ . '/../modulos/' . basename($linha['modulo']))) continue;
        $porPerfil[(string)$linha['perfil']]['modulos'][] = $linha['modulo'];
    }
    foreach (autoridade_linhas('SELECT DISTINCT perfil, operacao FROM usuarios_perfis_modulos_operacoes WHERE perfil ' . $condicao
        . ' AND (operacao ' . autoridade_sql_in($sensiveis['operacoes'])
        . ' OR operacao IN (SELECT id FROM modulos_operacoes WHERE modulo_id ' . autoridade_sql_in($sensiveis['modulos']) . '))') as $linha) {
        $porPerfil[(string)$linha['perfil']]['operacoes'][] = $linha['operacao'];
    }

    return array_map(static fn(array $itens) => $itens + ['modulos' => [], 'operacoes' => []], $porPerfil);
}

/** Itens sensíveis que algum perfil ativo com conta própria ativa tem hoje. Membro de equipe não alcança nenhum. */
function autoridade_sensiveis_em_uso(): array
{
    return autoridade_sensiveis_concedidos(autoridade_perfis_em_uso_sql());
}

/** Condição SQL dos perfis ativos com conta própria ativa. */
function autoridade_perfis_em_uso_sql(): string
{
    return "IN (SELECT p.id FROM usuarios_perfis p JOIN usuarios u ON u.id_usuarios_perfis=p.id_usuarios_perfis"
        . " WHERE p.status='A' AND u.status='A' AND (u.id_usuarios_pai IS NULL OR u.id_usuarios_pai=0))";
}

/** A conta tem todos os itens sensíveis em uso? A operação de publicação e o módulo de auditoria não pesam. */
function autoridade_cobre_em_uso(int $idUsuario): bool
{
    return !array_diff(autoridade_itens_fora(autoridade_sensiveis_em_uso(), autoridade_sensiveis_do_usuario($idUsuario)), [AUTORIDADE_OPERACAO_PUBLICACAO, AUTORIDADE_MODULO_AUDITORIA]);
}

/** `$tem` inclui todos os itens da lista do Core que estão em uso? Os do projeto, as operações acrescentadas e o módulo de auditoria não pesam. */
function autoridade_cobre_core(array $tem): bool
{
    $core = autoridade_itens_sensiveis(true);
    $emUso = autoridade_sensiveis_em_uso();

    return !array_diff(autoridade_itens_fora(['modulos' => array_intersect($emUso['modulos'], $core['modulos']), 'operacoes' => array_intersect($emUso['operacoes'], $core['operacoes'])], $tem),
        [AUTORIDADE_MODULO_AUDITORIA]);
}

/**
 * Itens sensíveis cadastrados que ninguém tem e que o operador pode devolver a um perfil: sem isto, desmarcar e remarcar
 * não funcionaria. Só para quem já tem todos os que estão em uso; ter as telas de contas e perfis não basta. A operação de
 * publicação não entra: quando ninguém a tem, só o servidor devolve.
 */
function autoridade_sensiveis_sem_dono(int $operador): array
{
    if (!autoridade_cobre_em_uso($operador)) return ['modulos' => [], 'operacoes' => []];
    $emUso = autoridade_sensiveis_em_uso();

    $sensiveis = autoridade_itens_sensiveis();
    $modulos = array_column(autoridade_linhas('SELECT DISTINCT id FROM modulos WHERE id ' . autoridade_sql_in($sensiveis['modulos'])), 'id');
    $operacoes = array_column(autoridade_linhas('SELECT DISTINCT id FROM modulos_operacoes WHERE id ' . autoridade_sql_in($sensiveis['operacoes'])
        . ' OR modulo_id ' . autoridade_sql_in($sensiveis['modulos'])), 'id');

    return ['modulos' => array_values(array_diff($modulos, $emUso['modulos'])),
        'operacoes' => array_values(array_diff($operacoes, $emUso['operacoes'], [AUTORIDADE_OPERACAO_PUBLICACAO]))];
}

/**
 * Itens sensíveis do pedido que o usuário não tem e por isso não pode conceder. Vazio = pode.
 *
 * @return string[]
 */
function autoridade_concessao_acima(int $idUsuario, array $modulos, array $operacoes = []): array
{
    $modulos = array_map('strval', $modulos);
    $operacoes = array_map('strval', $operacoes);
    if ($modulos === [] && $operacoes === []) return [];

    $sensiveis = autoridade_itens_sensiveis();
    $deModulo = array_column(autoridade_linhas('SELECT DISTINCT id FROM modulos_operacoes WHERE modulo_id ' . autoridade_sql_in($sensiveis['modulos'])
        . ' AND id ' . autoridade_sql_in($operacoes)), 'id');
    $tem = autoridade_sensiveis_do_usuario($idUsuario);
    if (in_array(AUTORIDADE_MODULO_AUDITORIA, $modulos, true) && !autoridade_auditoria_concede($idUsuario)) $tem['modulos'] = array_diff($tem['modulos'], [AUTORIDADE_MODULO_AUDITORIA]);

    return array_values(array_unique(array_merge(
        array_diff(array_intersect($modulos, $sensiveis['modulos']), $tem['modulos']),
        array_diff(array_intersect($operacoes, array_merge($sensiveis['operacoes'], $deModulo)), $tem['operacoes'])
    )));
}

// ===== Administradores e publicadores efetivos

/**
 * Perfis do sistema, ativos, que hoje administram contas, permissões e ambiente em algum idioma da instalação.
 *
 * @param bool $continuidade Bastam contas e permissões, mesmo com os módulos pausados. É só o primeiro filtro da continuidade: ver `autoridade_administradores()`.
 * @return string[] Ids numéricos.
 */
function autoridade_perfis_administrativos(bool $continuidade = false): array
{
    global $_GESTOR;

    $exigidos = array_merge(['usuarios', 'usuarios-perfis'], $continuidade ? [] : [AUTORIDADE_MODULO_AMBIENTE]);
    $ativos = [];
    foreach (autoridade_linhas("SELECT DISTINCT id, language FROM modulos WHERE status='A' AND id " . autoridade_sql_in($exigidos)) as $linha) {
        $ativos[(string)$linha['language']][] = $linha['id'];
    }
    $comOperacao = array_column(autoridade_linhas("SELECT DISTINCT language FROM modulos_operacoes WHERE status='A' AND modulo_id='" . AUTORIDADE_MODULO_AMBIENTE
        . "' AND id='" . AUTORIDADE_OPERACAO_PUBLICACAO . "'"), 'language');

    // Idioma em que a operação ainda não foi semeada: vale só a permissão dos módulos.
    $idiomas = (array)($_GESTOR['languages'] ?? []) ?: array_keys($ativos);
    $possivel = $semOperacao = $continuidade;
    foreach ($idiomas as $idioma) {
        if (count($ativos[(string)$idioma] ?? []) !== count($exigidos)) continue;
        $possivel = true;
        $semOperacao = $semOperacao || !in_array($idioma, $comOperacao, true);
    }
    if (!$possivel) return [];

    $sql = "SELECT p.id_usuarios_perfis AS id_usuarios_perfis FROM usuarios_perfis p WHERE p.status='A' AND p.id_usuarios_dono IS NULL";
    foreach ($exigidos as $modulo) $sql .= " AND p.id IN (SELECT perfil FROM usuarios_perfis_modulos WHERE modulo='" . $modulo . "')";
    if (!$semOperacao) $sql .= " AND p.id IN (SELECT perfil FROM usuarios_perfis_modulos_operacoes WHERE operacao='" . AUTORIDADE_OPERACAO_PUBLICACAO . "')";

    return array_map('strval', array_column(autoridade_linhas($sql), 'id_usuarios_perfis'));
}

/**
 * Contas que hoje alcançam algum item sensível ou podem publicar. Mesma regra de `autoridade_sensiveis_do_usuario()`:
 * conta ou perfil inativo e membro de equipe não têm itens.
 *
 * @return int[]
 */
function autoridade_contas_privilegiadas(): array
{
    $perfis = array_map('strval', array_keys(autoridade_sensiveis_por_perfil(autoridade_perfis_em_uso_sql())));
    $contas = array_column(autoridade_linhas("SELECT u.id_usuarios AS id_usuarios FROM usuarios u JOIN usuarios_perfis p ON p.id_usuarios_perfis=u.id_usuarios_perfis"
        . " WHERE u.status='A' AND p.status='A' AND (u.id_usuarios_pai IS NULL OR u.id_usuarios_pai=0) AND p.id " . autoridade_sql_in($perfis)), 'id_usuarios');

    return array_values(array_unique(array_map('intval', array_merge($contas, autoridade_publicadores()))));
}

/**
 * Retira as contas que o bloqueio deixa sem poder: as que estão sujeitas a ele e não têm vínculo válido. Em observação
 * devolve a mesma lista, sem ler o banco. O modo é o do disco; vínculo ilegível lança exceção.
 *
 * @param int[] $contas
 * @return int[]
 */
function autoridade_com_vinculo(array $contas): array
{
    $env = $contas ? autoridade_env() : [];
    if (admin_modo($env) !== 'bloqueio') return $contas;

    return array_values(array_filter($contas, static function (int $id) use ($env): bool {
        if (!admin_bloqueia($id, $env)) return true;
        $situacao = admin_vinculo_ler($id, $env);
        if ($situacao === 'ilegivel') throw new AutoridadeIndisponivelException('vínculo ilegível');

        return $situacao === 'ativo';
    }));
}

/**
 * Contas próprias e ativas com perfil administrativo. Membro de equipe não conta; em bloqueio, quem não tem vínculo também não.
 *
 * @return array<int,string> Conta => perfil.
 */
function autoridade_contas_administrativas(bool $continuidade): array
{
    $perfis = autoridade_perfis_administrativos($continuidade);
    if (!$perfis) return [];

    $contas = array_column(autoridade_linhas("SELECT u.id_usuarios AS id_usuarios, p.id AS perfil FROM usuarios u JOIN usuarios_perfis p ON p.id_usuarios_perfis=u.id_usuarios_perfis"
        . " WHERE u.status='A' AND (u.id_usuarios_pai IS NULL OR u.id_usuarios_pai=0) AND u.id_usuarios_perfis " . autoridade_sql_in($perfis)), 'perfil', 'id_usuarios');

    return array_intersect_key($contas, array_flip(autoridade_com_vinculo(array_keys($contas))));
}

/**
 * Administradores efetivos.
 *
 * Quando ninguém atende à definição completa (perfil renomeado antes de receber a operação nova, módulo Ambiente
 * desativado), vale a continuidade: entre quem administra contas e permissões, só as contas cujos itens sensíveis não
 * estão contidos nos de outra. Assim um operador comum não passa por administrador. A operação de publicação e o módulo de
 * auditoria não pesam.
 *
 * @param bool|null $continuidade Regra a usar; `null` escolhe.
 * @return int[]
 */
function autoridade_administradores(?bool $continuidade = null): array
{
    if ($continuidade === null) return autoridade_administradores(false) ?: autoridade_administradores(true);
    $contas = autoridade_contas_administrativas($continuidade);
    if (!$continuidade) return array_keys($contas);

    $itens = [];
    foreach (array_unique($contas) as $perfil) {
        $itens[$perfil] = autoridade_sensiveis_do_perfil($perfil);
        $itens[$perfil]['operacoes'] = array_diff($itens[$perfil]['operacoes'], [AUTORIDADE_OPERACAO_PUBLICACAO]);
        $itens[$perfil]['modulos'] = array_diff($itens[$perfil]['modulos'], [AUTORIDADE_MODULO_AUDITORIA]);
    }
    $contido = static fn(array $a, array $b) => !autoridade_itens_fora($a, $b) && autoridade_itens_fora($b, $a);
    $maximos = array_filter($itens, static fn(array $meus) => !array_filter($itens, static fn(array $outros) => $contido($meus, $outros)));

    return array_keys(array_filter($contas, static fn(string $perfil) => isset($maximos[$perfil])));
}

/**
 * Contas que podem publicar pela API agora: conta e perfil ativos, perfil na lista e equipe não bloqueada. Em bloqueio, só com vínculo.
 *
 * @param string[]|null $lista Ids de perfis; `null` lê a lista em vigor.
 * @return int[]
 */
function autoridade_publicadores(?array $lista = null): array
{
    $perfis = autoridade_ids_validos($lista ?? autoridade_lista_publicacao());
    if (!$perfis) return [];

    $contas = [];
    foreach (autoridade_linhas("SELECT u.id_usuarios AS id_usuarios, u.id_usuarios_pai AS id_usuarios_pai FROM usuarios u JOIN usuarios_perfis p"
        . " ON p.id_usuarios_perfis=u.id_usuarios_perfis WHERE u.status='A' AND p.status='A' AND p.id_usuarios_perfis " . autoridade_sql_in($perfis)) as $linha) {
        $id = (int)$linha['id_usuarios'];
        if (empty($linha['id_usuarios_pai']) || !usuario_hierarquia_bloqueado($id)) $contas[] = $id;
    }

    return autoridade_com_vinculo($contas);
}

/** O operador publica hoje? Só quem publica dá, retira ou assume a publicação de outra conta. `OK` ou o código da recusa. */
function autoridade_publica(int $idUsuario): string
{
    $publicadores = autoridade_publicadores();
    if (!$publicadores) return 'SEM_PUBLICADOR';

    return in_array($idUsuario, $publicadores, true) ? 'OK' : 'NAO_PUBLICADOR';
}

/** O perfil está na lista de publicação? Mover uma conta para ele é conceder publicação. */
function autoridade_perfil_publica(int $idPerfil): bool
{
    return $idPerfil > 0 && in_array((string)$idPerfil, autoridade_lista_publicacao(), true);
}

// ===== Decisão de publicação

/**
 * O usuário tem a operação? Exige conta própria ativa, perfil, módulo e operação ativos no idioma do painel e as duas
 * concessões. `gestor_acesso()` não serve: para ele, operação não cadastrada vale o acesso ao módulo.
 */
function autoridade_operacao_concedida(int $idUsuario, string $operacao, string $modulo): bool
{
    global $_GESTOR;

    if (!empty($_GESTOR['distributed-context'])) return false;
    $conta = autoridade_conta($idUsuario);
    if ($conta === null || !empty($conta['id_usuarios_pai'])) return false;

    $idioma = banco_escape_field((string)($_GESTOR['linguagem-codigo'] ?? ''));
    $perfil = banco_escape_field((string)$conta['perfil']);
    $modulo = banco_escape_field($modulo);
    $operacao = banco_escape_field($operacao);
    $existe = static fn(string $sql) => autoridade_linhas($sql . ' LIMIT 1') !== [];

    return $existe("SELECT id FROM modulos WHERE id='" . $modulo . "' AND language='" . $idioma . "' AND status='A'")
        && $existe("SELECT id FROM modulos_operacoes WHERE id='" . $operacao . "' AND modulo_id='" . $modulo . "' AND language='" . $idioma . "' AND status='A'")
        && $existe("SELECT modulo FROM usuarios_perfis_modulos WHERE perfil='" . $perfil . "' AND modulo='" . $modulo . "'")
        && $existe("SELECT operacao FROM usuarios_perfis_modulos_operacoes WHERE perfil='" . $perfil . "' AND operacao='" . $operacao . "'");
}

/**
 * Decisão única: este usuário pode conceder ou retirar a publicação pela API?
 *
 * Só quem publica concede ou retira; ninguém acrescenta o próprio perfil. A segunda regra vale mesmo com o filtro.
 *
 * @param string[] $incluir Perfis que a mudança acrescenta à lista (a diferença real, não o que o formulário diz).
 * @param string[] $retirar Perfis que a mudança retira.
 * @param string[]|null $lista Lista em vigor; `null` lê do `.env`.
 * @return array{ok:bool,code:string}
 */
function autoridade_publicacao_decidir(int $idUsuario, array $incluir = [], array $retirar = [], ?array $lista = null): array
{
    $resposta = static fn(string $code) => ['ok' => $code === 'OK', 'code' => $code];
    try {
        $lista = array_map('strval', $lista ?? autoridade_lista_publicacao());
        $novos = array_diff(array_map('strval', $incluir), $lista);
        $conta = autoridade_conta($idUsuario);

        if ($conta === null || !autoridade_operacao_concedida($idUsuario, AUTORIDADE_OPERACAO_PUBLICACAO, AUTORIDADE_MODULO_AMBIENTE)) $code = 'FORBIDDEN';
        elseif (!($publicadores = autoridade_publicadores($lista))) $code = 'SEM_PUBLICADOR';
        elseif (!in_array($idUsuario, $publicadores, true)) $code = 'NAO_PUBLICADOR';
        else $code = 'OK';

        // O mesmo perfil em outro idioma é o mesmo acesso.
        $proprio = $conta === null ? [] : array_map('strval', array_column(autoridade_linhas("SELECT id_usuarios_perfis FROM usuarios_perfis WHERE id='"
            . banco_escape_field((string)$conta['perfil']) . "' AND id_usuarios_dono IS NULL"), 'id_usuarios_perfis'));
        $propria = $conta !== null && !in_array((string)$conta['id_usuarios_perfis'], $lista, true)
            && array_intersect($novos, array_merge($proprio, [(string)$conta['id_usuarios_perfis']])) !== [];
    } catch (AutoridadeIndisponivelException $e) {
        return $resposta('AUTORIDADE_INDISPONIVEL');
    }

    $decisao = $resposta($code);
    if (function_exists('hook_apply_filters')) {
        $decisao = hook_apply_filters('autoridade-administrativa', 'publicacao.decidir', $decisao,
            ['usuario' => $idUsuario, 'incluir' => array_values($novos), 'retirar' => array_values($retirar), 'lista' => $lista]);
        if (!is_array($decisao) || !is_bool($decisao['ok'] ?? null) || !is_string($decisao['code'] ?? null)) $decisao = $resposta('FORBIDDEN');
    }
    // Sem a operação própria, a recusa é essa; o motivo não muda para quem nem poderia decidir.
    if ($propria && $decisao['code'] !== 'FORBIDDEN') return $resposta('AUTOCONCESSAO');

    return ['ok' => $decisao['ok'], 'code' => $decisao['ok'] ? 'OK' : ($decisao['code'] !== 'OK' ? $decisao['code'] : 'FORBIDDEN')];
}

// ===== Execução sob trava

/** Nome da trava desta instalação no servidor de banco (até 64 caracteres). */
function autoridade_trava_nome(): string
{
    global $_BANCO;

    return 'c2f-autoridade-' . substr(hash('sha256', (string)($_BANCO['nome'] ?? '')), 0, 32);
}

/**
 * Segura a trava da instalação sem abrir transação, para trabalho longo ou com outra conexão. `autoridade_executar()` funciona
 * por dentro. No SQLite não há trava separada da transação: não segura nada.
 *
 * @return bool `false` se outra mudança não terminou a tempo.
 */
function autoridade_trava_segurar(bool $soltar = false): bool
{
    static $nome = '';

    if ($soltar) {
        if ($nome !== '') banco_query("SELECT RELEASE_LOCK('" . $nome . "')");
        $nome = '';
        return true;
    }
    if ($nome !== '' || ($GLOBALS['_BANCO']['tipo'] ?? '') === 'sqlite') return true;
    // A trava cai com a conexão, e o MariaDB de produção derruba em 10 s a que fica parada (req-279).
    banco_query('SET SESSION wait_timeout = GREATEST(@@SESSION.wait_timeout, 28800)');
    $obtida = autoridade_linhas("SELECT GET_LOCK('" . autoridade_trava_nome() . "'," . AUTORIDADE_TRAVA_ESPERA . ') AS adquirida');
    if ((string)($obtida[0]['adquirida'] ?? '') !== '1') return false;
    $nome = autoridade_trava_nome();

    return true;
}

function autoridade_trava_soltar(): void
{
    autoridade_trava_segurar(true);
}

/**
 * Contagens usadas na reconferência.
 *
 * @param int[]|null $vigentes Na primeira contagem, `null`: recebe os administradores pela continuidade, ou vazio se vale a
 *                             definição completa. Na segunda, um deles precisa continuar administrando: quem não estava
 *                             entre eles não substitui o último.
 * @return array<string,int>
 */
function autoridade_contar(array $preservar, ?array &$vigentes): array
{
    $total = [];
    if (in_array('administrador', $preservar, true)) {
        $completa = autoridade_administradores(false);
        $vigentes ??= $completa ? [] : autoridade_administradores(true);
        $administram = $vigentes ? array_intersect($vigentes, array_keys(autoridade_contas_administrativas(true))) : $completa;
        $total['administrador'] = count($administram);
        // REQ-376: em bloqueio, sobrar um administrador que não consegue entrar é o mesmo que não sobrar nenhum.
        if (admin_modo(autoridade_env()) === 'bloqueio') $total['administrador-que-entra'] = count(autoridade_contas_que_entram($administram));
    }
    if (in_array('publicador', $preservar, true)) $total['publicador'] = count(autoridade_publicadores());

    return $total;
}

/**
 * Executa `$corpo` sob a trava da instalação e em transação, e desfaz tudo se a mudança deixar a instalação sem
 * administrador ou sem publicador. Quem já estava em zero não é bloqueado.
 *
 * O corpo decide a autoridade do operador, escreve e devolve `ok`. Não pode redirecionar, encerrar o PHP nem usar
 * a rede. Chamada aninhada participa da mesma trava e transação.
 *
 * @param callable $corpo `fn(): array{ok:bool,code?:string}`
 * @param string[] $preservar `administrador`, `publicador`.
 * @param bool $simular Faz tudo, inclusive a reconferência final, e desfaz: serve à prévia. Só vale na chamada externa.
 * @return array O retorno do corpo, ou `ok=false` com o código da recusa. Se o que falhou foi o `COMMIT`, traz também `confirmacao`:
 *               `recusada` (o banco respondeu e nada ficou) ou `incerta` (a conexão caiu, e ninguém sabe se o banco confirmou).
 */
function autoridade_executar(callable $corpo, array $preservar = ['administrador', 'publicador'], bool $simular = false): array
{
    global $_BANCO, $_GESTOR;
    static $aberta = false;
    static $exigidos = [];

    $recusa = static fn(string $code) => ['ok' => false, 'code' => $code];
    if ($aberta) {
        // A contagem inicial é da chamada externa: o que ela não contou não pode ser preservado aqui dentro. A transação também é dela.
        if ($simular || array_diff($preservar, $exigidos)) return $recusa('AUTORIDADE_INDISPONIVEL');
        $retorno = $corpo();
        return is_array($retorno) && isset($retorno['ok']) ? $retorno : $recusa('AUTORIDADE_INDISPONIVEL');
    }
    if (!empty($_BANCO['distribuido'])) return $recusa('AUTORIDADE_INDISPONIVEL');

    $sqlite = ($_BANCO['tipo'] ?? '') === 'sqlite';
    $trava = '';
    $transacao = false;
    try {
        if ($sqlite) {
            // `BEGIN IMMEDIATE` já é a trava de escrita do banco inteiro; espera pelo `busy_timeout`.
            if (banco_query('BEGIN IMMEDIATE') === false) return $recusa('AUTORIDADE_OCUPADA');
        } else {
            // `START TRANSACTION` confirmaria em silêncio uma transação alheia. O MySQL não tem esta variável e devolve vazio.
            $emCurso = autoridade_linhas("SHOW VARIABLES LIKE 'in_transaction'");
            if (in_array(strtoupper((string)($emCurso[0]['Value'] ?? '')), ['1', 'ON'], true)) return $recusa('AUTORIDADE_INDISPONIVEL');
            $nome = autoridade_trava_nome();
            $obtida = autoridade_linhas("SELECT GET_LOCK('" . $nome . "'," . AUTORIDADE_TRAVA_ESPERA . ') AS adquirida');
            if ((string)($obtida[0]['adquirida'] ?? '') !== '1') return $recusa('AUTORIDADE_OCUPADA');
            $trava = $nome;
            // Depois da trava: o instantâneo da transação já enxerga o que o processo anterior confirmou.
            if (banco_query('START TRANSACTION') === false) return $recusa('AUTORIDADE_INDISPONIVEL');
        }
        $transacao = $aberta = true;
        $exigidos = $preservar;
        // Daqui até soltar a trava, vínculo e conta são lidos sempre do banco, e não há escrita de medição.
        $_GESTOR['autoridade-em-curso'] = true;

        $vigentes = null;
        $antes = autoridade_contar($preservar, $vigentes);
        $retorno = $corpo();
        if (!is_array($retorno) || ($retorno['ok'] ?? null) !== true) {
            return is_array($retorno) && isset($retorno['code']) ? ['ok' => false] + $retorno : $recusa('AUTORIDADE_INDISPONIVEL');
        }
        foreach (autoridade_contar($preservar, $vigentes) as $tipo => $depois) {
            if (($antes[$tipo] ?? 0) > 0 && $depois === 0) return $recusa($tipo === 'publicador' ? 'ULTIMO_PUBLICADOR' : 'ULTIMO_ADMINISTRADOR');
        }
        if ($simular) return $retorno;
        $transacao = false;
        if (banco_query('COMMIT') === false) {
            // Quem responde ao ROLLBACK recebeu e recusou o COMMIT: nada ficou. No SQLite não há conexão que caia no meio.
            $recusada = banco_query('ROLLBACK') !== false || $sqlite;
            error_log('AUTORIDADE-ADMINISTRATIVA: o banco não confirmou a mudança (' . ($recusada ? 'recusada' : 'resultado incerto') . ')');
            return $recusa('AUTORIDADE_INDISPONIVEL') + ['confirmacao' => $recusada ? 'recusada' : 'incerta'];
        }

        return $retorno;
    } catch (Throwable $erro) {
        error_log('AUTORIDADE-ADMINISTRATIVA: ação desfeita (' . get_class($erro) . ')');
        return $recusa('AUTORIDADE_INDISPONIVEL');
    } finally {
        if ($transacao) banco_query('ROLLBACK');
        if ($trava !== '') banco_query("SELECT RELEASE_LOCK('" . $trava . "')");
        $aberta = false;
        $exigidos = [];
        unset($_GESTOR['autoridade-em-curso']);
        admin_esquecer();
    }
}

// ===== Mudança de contas e perfis

/** Itens sensíveis de `$itens` que não estão em `$tem`. @return string[] */
function autoridade_itens_fora(array $itens, array $tem): array
{
    return array_values(array_merge(array_diff($itens['modulos'], $tem['modulos']), array_diff($itens['operacoes'], $tem['operacoes'])));
}

/** Conta não excluída, em qualquer situação, com o identificador do perfil. */
function autoridade_conta_alvo(int $idUsuario): ?array
{
    if ($idUsuario <= 0) return null;

    return autoridade_linhas('SELECT u.id_usuarios AS id_usuarios, u.id AS id, u.id_usuarios_pai AS id_usuarios_pai, u.id_usuarios_perfis AS id_usuarios_perfis,'
        . ' u.status AS status, u.usuario AS usuario, u.email AS email, p.id AS perfil FROM usuarios u'
        . " LEFT JOIN usuarios_perfis p ON p.id_usuarios_perfis=u.id_usuarios_perfis WHERE u.id_usuarios='" . $idUsuario . "' AND u.status!='D'")[0] ?? null;
}

/** O que a conta alcança pelo perfil gravado, mesmo inativa. Membro de equipe não alcança item sensível. */
function autoridade_alcance_da_conta(array $conta): array
{
    return autoridade_sensiveis_do_perfil(empty($conta['id_usuarios_pai']) ? (string)($conta['perfil'] ?? '') : '');
}

/** Trocar senha, login ou e-mail de quem publica equivale a receber a publicação. Devolve `OK` ou o código da recusa. */
function autoridade_credencial_conferir(int $operador, int $idPerfil): string
{
    return autoridade_perfil_publica($idPerfil) ? autoridade_publica($operador) : 'OK';
}

/**
 * Passa a decisão do Core pelo filtro `mudanca.decidir`. O projeto pode endurecer qualquer mudança, e só pode liberar
 * a que atinge terceiros: elevação própria não é liberável.
 *
 * @param array $contexto `tipo`, `usuario`, `alvo`, `campos`, `itens` (os que excedem o operador) e `propria`.
 */
function autoridade_mudanca_filtrar(string $code, array $contexto): string
{
    if (!function_exists('hook_apply_filters')) return $code;
    $decisao = hook_apply_filters('autoridade-administrativa', 'mudanca.decidir', ['ok' => $code === 'OK', 'code' => $code], $contexto);
    if (!is_array($decisao) || !is_bool($decisao['ok'] ?? null) || !is_string($decisao['code'] ?? null)) return 'FORBIDDEN';
    if (!$decisao['ok']) return $decisao['code'] !== 'OK' ? $decisao['code'] : 'FORBIDDEN';

    return $contexto['propria'] ? $code : 'OK';
}

/**
 * Compara quem publicava antes da escrita com quem publica depois. Dar ou retirar a publicação de outra conta exige
 * publicar; desistir da própria é livre.
 *
 * @param int[] $antes
 * @param string $podePublicar Código de `autoridade_publica()` lido antes da escrita.
 * @param array $contexto Contexto do filtro `mudanca.decidir`.
 */
function autoridade_publicacao_conferir(int $operador, array $antes, string $podePublicar, array $contexto, bool $retirarLivre = false): string
{
    $depois = autoridade_publicadores();
    $ganhou = array_diff($depois, $antes);
    $perdeu = $retirarLivre ? [] : array_diff($antes, $depois, [$operador]);

    if ((!$ganhou && !$perdeu) || $podePublicar === 'OK') return 'OK';

    return autoridade_mudanca_filtrar($podePublicar, ['itens' => ['publicacao'], 'propria' => in_array($operador, $ganhou, true)] + $contexto);
}

/**
 * Cria ou altera uma conta com a autoridade do operador, ou não altera nada.
 *
 * Ter o módulo permite administrar contas comuns. Para mudar credencial, situação ou perfil de outra conta, o operador
 * precisa ter tudo o que ela alcança; e nenhuma conta, nem a própria, passa a alcançar o que ele não tem.
 *
 * @param int $operador Conta de quem pede.
 * @param int $alvo Conta alterada; 0 cria.
 * @param string[] $campos O que muda de fato: `credencial`, `perfil`, `situacao`. Vazio para nome e demais cadastros.
 * @param callable $escrever `fn(?array $contaAtual): array{ok:bool,code?:string,id_usuarios?:int}`; na criação devolve o id.
 * @return array Retorno de `$escrever`, ou `ok=false` com `code`.
 */
function autoridade_conta_mudar(int $operador, int $alvo, array $campos, callable $escrever): array
{
    return autoridade_executar(static function () use ($operador, $alvo, $campos, $escrever): array {
        $recusa = static fn(string $code) => ['ok' => false, 'code' => $code];
        $tem = autoridade_sensiveis_do_usuario($operador);
        if (!in_array(AUTORIDADE_MODULOS_MUDANCA['conta'], $tem['modulos'], true)) return $recusa('FORBIDDEN');

        $conta = $alvo > 0 ? autoridade_conta_alvo($alvo) : null;
        if ($alvo > 0 && $conta === null) return $recusa('REGISTRO_INEXISTENTE');
        $contexto = ['tipo' => 'conta', 'usuario' => $operador, 'alvo' => $alvo, 'campos' => $campos, 'itens' => [], 'propria' => $alvo === $operador];
        if ($campos && $conta !== null && $alvo !== $operador) {
            $contexto['itens'] = autoridade_itens_fora(autoridade_alcance_da_conta($conta), $tem);
        }
        $code = $contexto['itens'] ? 'TERCEIRO_PRIVILEGIADO' : 'OK';
        if ($code === 'OK' && $conta !== null && $alvo !== $operador && in_array('credencial', $campos, true)) {
            $code = autoridade_credencial_conferir($operador, (int)$conta['id_usuarios_perfis']);
        }
        $code = autoridade_mudanca_filtrar($code, $contexto);
        if ($code !== 'OK') return $recusa($code);

        $publicadores = autoridade_publicadores();
        $podePublicar = autoridade_publica($operador);
        $concedeAuditoria = autoridade_auditoria_concede($operador, true);
        $alcanceAntes = $conta === null ? ['modulos' => [], 'operacoes' => []] : autoridade_alcance_da_conta($conta);
        $retorno = $escrever($conta);
        if (($retorno['ok'] ?? null) !== true) return $retorno;

        if ($campos || $alvo <= 0) {
            $depois = autoridade_conta_alvo($alvo > 0 ? $alvo : (int)($retorno['id_usuarios'] ?? 0));
            if ($depois === null && $alvo <= 0) return $recusa('AUTORIDADE_INDISPONIVEL');
            $alcance = $depois === null ? ['modulos' => [], 'operacoes' => []] : autoridade_alcance_da_conta($depois);
            // O que já excedia antes foi decidido acima; aqui só conta o que a escrita acrescentou.
            $contexto['itens'] = array_values(array_unique(array_merge(array_diff(autoridade_itens_fora($alcance, $tem), $contexto['itens']),
                autoridade_auditoria_dada($alcanceAntes, $alcance, $concedeAuditoria))));
            if ($contexto['itens']) $code = autoridade_mudanca_filtrar('CONCESSAO_ACIMA', $contexto);
            if ($code !== 'OK') return $recusa($code);
        }
        $code = autoridade_publicacao_conferir($operador, $publicadores, $podePublicar, $contexto);
        if ($code === 'OK' && $conta !== null && in_array('perfil', $campos, true)) {
            $code = autoridade_pat_limitar_conta($alvo, (int)$conta['id_usuarios_perfis'], (int)($depois['id_usuarios_perfis'] ?? 0));
        }

        return $code === 'OK' ? $retorno : $recusa($code);
    });
}

/**
 * Cria ou altera um perfil e as permissões dele com a autoridade do operador, ou não altera nada.
 *
 * Exceção: quem tem o conjunto do Core pode retirar de um perfil que não o tem os itens sensíveis que lhe faltam. Sem isto,
 * uma instalação antiga ou um plugin deixaria um perfil comum fora do alcance do administrador.
 *
 * As permissões são do identificador textual, comum a todos os idiomas. Por isso o resultado é relido depois da
 * escrita: criar ou renomear para um identificador que já tem permissões também é concessão.
 *
 * @param string $perfil Identificador atual; vazio cria.
 * @param callable $escrever `fn(int[] $ids): array{ok:bool,code?:string,perfil?:string}`; recebe as linhas do perfil em
 *                           todos os idiomas, que são as que pode gravar, e devolve o identificador final.
 * @param int $linha Linha que a tela abriu. Se ela já não tem esse identificador, o formulário está velho. 0 não confere.
 * @return array Retorno de `$escrever`, ou `ok=false` com `code`.
 */
function autoridade_perfil_mudar(int $operador, string $perfil, callable $escrever, int $linha = 0): array
{
    return autoridade_executar(static function () use ($operador, $perfil, $escrever, $linha): array {
        $recusa = static fn(string $code) => ['ok' => false, 'code' => $code];
        $tem = autoridade_sensiveis_do_usuario($operador);
        if (!in_array(AUTORIDADE_MODULOS_MUDANCA['perfil'], $tem['modulos'], true)) return $recusa('FORBIDDEN');
        $ids = $perfil === '' ? [] : array_map('intval', array_column(autoridade_linhas("SELECT id_usuarios_perfis FROM usuarios_perfis WHERE id='"
            . banco_escape_field($perfil) . "' AND status!='D'"), 'id_usuarios_perfis'));
        if ($perfil !== '' && !$ids) return $recusa('REGISTRO_INEXISTENTE');
        if ($linha > 0 && !in_array($linha, $ids, true)) return $recusa('FORMULARIO_OBSOLETO');
        $alcance = autoridade_sensiveis_do_perfil($perfil);
        $podeRetirar = autoridade_cobre_core($tem) && !autoridade_cobre_core($alcance);
        // O que ninguém tem o administrador pode devolver; a leitura é de antes da escrita.
        $tem = array_merge_recursive($tem, autoridade_sensiveis_sem_dono($operador));
        $publicacaoTemDono = in_array(AUTORIDADE_OPERACAO_PUBLICACAO, autoridade_sensiveis_em_uso()['operacoes'], true);

        $proprio = (string)(autoridade_conta($operador)['perfil'] ?? '');
        $contexto = ['tipo' => 'perfil', 'usuario' => $operador, 'alvo' => $perfil, 'campos' => [], 'propria' => $perfil === $proprio,
            'itens' => autoridade_itens_fora($alcance, $tem)];
        $soRetirar = $contexto['itens'] && $podeRetirar;
        $code = autoridade_mudanca_filtrar($contexto['itens'] && !$soRetirar ? 'TERCEIRO_PRIVILEGIADO' : 'OK', $contexto);
        if ($code !== 'OK') return $recusa($code);

        $publicadores = autoridade_publicadores();
        $podePublicar = autoridade_publica($operador);
        $concedeAuditoria = autoridade_auditoria_concede($operador);
        $retorno = $escrever($ids);
        if (($retorno['ok'] ?? null) !== true) return $retorno;

        $final = (string)($retorno['perfil'] ?? $perfil);
        if ($soRetirar && autoridade_itens_fora(autoridade_sensiveis_do_perfil($final), $tem)) return $recusa('TERCEIRO_PRIVILEGIADO');
        $alcanceFinal = autoridade_sensiveis_do_perfil($final);
        $contexto['itens'] = array_values(array_unique(array_merge(array_diff(autoridade_itens_fora($alcanceFinal, $tem), $contexto['itens']),
            autoridade_auditoria_dada($alcance, $alcanceFinal, $concedeAuditoria))));
        $contexto['alvo'] = $final;
        $contexto['propria'] = $contexto['propria'] || $final === $proprio;
        $soServidor = !$publicacaoTemDono && in_array(AUTORIDADE_OPERACAO_PUBLICACAO, $contexto['itens'], true);
        if ($contexto['itens']) $code = autoridade_mudanca_filtrar($soServidor ? 'OPERACAO_SO_SERVIDOR' : 'CONCESSAO_ACIMA', $contexto);
        if ($code === 'OK') $code = autoridade_publicacao_conferir($operador, $publicadores, $podePublicar, $contexto);

        return $code === 'OK' ? $retorno : $recusa($code);
    });
}

/**
 * Muda no catálogo o que define uma permissão: identificador, módulo ou situação de uma operação, ou identificador de um
 * módulo sensível. Sem isto, bastaria renomear o item para ele sumir da comparação com quem o tem.
 *
 * Exige ter o item. O item sensível que ninguém tem segue `autoridade_sensiveis_sem_dono()`; os demais, livres.
 *
 * Fazer surgir um item sensível, por criação, mudança ou reativação, exige ter todos os que estão em uso: quem criasse e
 * concedesse a si um item que o administrador não tem ficaria fora do alcance dele. O conjunto é relido depois da escrita.
 *
 * @param string $tipo `modulos` ou `operacoes`.
 * @param string $id Identificador atual, já escapado, como a escrita o usa.
 * @param callable $escrever `fn(): bool`.
 * @param bool $define A escrita muda o que define uma permissão existente. `false` na criação, na reativação e nos demais campos.
 * @param bool $rotulo A escrita muda o nome exibido: no módulo, também o título, que o menu mostra antes do nome. Só importa sem `$define`: o nome de item sensível exige ter o item, em qualquer idioma.
 * @return array `ok` ou `ok=false` com `code`.
 */
function autoridade_catalogo_mudar(int $operador, string $tipo, string $id, callable $escrever, bool $define = true, bool $rotulo = false): array
{
    return autoridade_executar(static function () use ($operador, $tipo, $id, $escrever, $define, $rotulo): array {
        if ($define || $rotulo) {
            $code = autoridade_catalogo_decidir($operador, $tipo, $id, $define);
            if ($code !== 'OK') return ['ok' => false, 'code' => $code];
        }

        $antes = autoridade_catalogo_sensivel();
        $cobre = autoridade_cobre_em_uso($operador);
        if (!$escrever()) return ['ok' => false, 'code' => 'AUTORIDADE_INDISPONIVEL'];
        $novos = array_values(array_diff(autoridade_catalogo_sensivel(), $antes));
        if (!$novos) return ['ok' => true];
        $code = autoridade_mudanca_filtrar($cobre ? 'OK' : 'CATALOGO_SENSIVEL', ['tipo' => 'catalogo', 'usuario' => $operador, 'alvo' => $id, 'campos' => [$tipo], 'itens' => $novos, 'propria' => true]);

        return $code === 'OK' ? ['ok' => true] : ['ok' => false, 'code' => $code];
    });
}

/** Tabela do catálogo e coluna da concessão. @return array{0:string,1:string} */
function autoridade_catalogo_tabela(string $tipo): array
{
    return $tipo === 'modulos' ? ['modulos', 'modulo'] : ['modulos_operacoes', 'operacao'];
}

/**
 * Itens de um tipo que o operador tem, que estão em uso e que ninguém tem e ele pode devolver.
 *
 * @return array{tem:string[],uso:string[],livres:string[]}
 */
function autoridade_catalogo_alcance(int $operador, string $tipo): array
{
    [$tabela, $coluna] = autoridade_catalogo_tabela($tipo);
    $concedidos = static fn(string $condicao) => array_column(autoridade_linhas("SELECT DISTINCT $coluna AS item FROM usuarios_perfis_$tabela WHERE perfil " . $condicao), 'item');
    $conta = autoridade_conta($operador);

    return [
        'tem' => $conta === null || !empty($conta['id_usuarios_pai']) ? [] : $concedidos("='" . banco_escape_field((string)$conta['perfil']) . "'"),
        'uso' => $concedidos(autoridade_perfis_em_uso_sql()),
        'livres' => autoridade_sensiveis_sem_dono($operador)[$tipo],
    ];
}

/**
 * O alcance permite mudar este item? Com `$define`, protege o sensível e a operação em uso; sem, só o sensível.
 *
 * @param array $alcance Retorno de `autoridade_catalogo_alcance()`.
 */
function autoridade_catalogo_item(array $alcance, string $tipo, string $item, string $modulo, bool $define): bool
{
    $sensivel = $tipo === 'modulos' ? autoridade_modulo_sensivel($item) : autoridade_operacao_sensivel($item, $modulo);
    if (in_array($item, $alcance['tem'], true) || (!$sensivel && !$define)) return true;
    $usado = in_array($item, $alcance['uso'], true) && ($sensivel || $tipo === 'operacoes');

    return !$usado && (!$sensivel || in_array($item, $alcance['livres'], true));
}

/**
 * Decide a mudança de um item existente, em todos os idiomas dele. Só lê: a tela a usa para explicar antes de gravar.
 *
 * @param string $id Identificador já escapado.
 * @return string `OK` ou o código da recusa.
 */
function autoridade_catalogo_decidir(int $operador, string $tipo, string $id, bool $define): string
{
    $alcance = autoridade_catalogo_alcance($operador, $tipo);
    // Os identificadores como estão no banco: a comparação do MariaDB ignora maiúsculas, e a do PHP não.
    foreach (autoridade_linhas('SELECT DISTINCT id' . ($tipo === 'modulos' ? '' : ', modulo_id') . ' FROM ' . autoridade_catalogo_tabela($tipo)[0] . " WHERE id='$id' AND status!='D'") as $linha) {
        $item = (string)$linha['id'];
        $code = autoridade_catalogo_item($alcance, $tipo, $item, (string)($linha['modulo_id'] ?? ''), $define) ? 'OK' : 'CATALOGO_PROTEGIDO';
        $code = autoridade_mudanca_filtrar($code, ['tipo' => 'catalogo', 'usuario' => $operador, 'alvo' => $item, 'campos' => [$tipo], 'itens' => $code === 'OK' ? [] : [$item], 'propria' => true]);
        if ($code !== 'OK') return $code;
    }

    return 'OK';
}

/**
 * Itens sensíveis do catálogo, por idioma e em qualquer situação, como `tipo|id|idioma`; os que estão valendo aparecem também com `|A`,
 * para que restaurar e reativar contem como item novo. Módulo pausado continua valendo.
 *
 * @return string[]
 */
function autoridade_catalogo_sensivel(): array
{
    $sensiveis = autoridade_itens_sensiveis();
    $consultas = [
        'modulos' => "SELECT DISTINCT id, language, CASE WHEN status='D' THEN 'D' ELSE 'A' END AS situacao FROM modulos WHERE id " . autoridade_sql_in($sensiveis['modulos']),
        'operacoes' => 'SELECT DISTINCT id, language, status AS situacao FROM modulos_operacoes WHERE id ' . autoridade_sql_in($sensiveis['operacoes']) . ' OR modulo_id ' . autoridade_sql_in($sensiveis['modulos']),
    ];
    $itens = [];
    foreach ($consultas as $tipo => $sql) foreach (autoridade_linhas($sql) as $linha) {
        $item = $tipo . '|' . $linha['id'] . '|' . $linha['language'];
        $itens[] = $item;
        if ($linha['situacao'] === 'A') $itens[] = $item . '|A';
    }

    return array_values(array_unique($itens));
}

/** `autoridade_catalogo_mudar()` para as telas de módulos e operações: audita e deixa o aviso da recusa. */
function autoridade_catalogo_tela(string $tipo, string $id, callable $escrever, bool $define = true, bool $rotulo = false): bool
{
    $operador = (int)(gestor_usuario()['id_usuarios'] ?? 0);
    $resultado = autoridade_catalogo_mudar($operador, $tipo, $id, $escrever, $define, $rotulo);
    $campos = ['operador' => $operador, 'alvo' => $id, 'tipo' => $tipo];
    autoridade_auditar($resultado['ok'] ? 'catalogo-alterado' : 'catalogo-recusado', $resultado['ok'] ? $campos : $campos + ['motivo' => strtolower($resultado['code'])]);
    if (!$resultado['ok']) interface_alerta(['redirect' => true, 'msg' => autoridade_mensagem($resultado['code'])]);

    return $resultado['ok'];
}

/**
 * Aviso da tela de edição: por que o item é protegido e quem depende dele. Vazio quando não há o que dizer.
 *
 * @param string $id Identificador já escapado.
 * @param string $livre Variável do módulo `interface` com o que continua livre nesta tela.
 * @return array{html:string,rotulo:bool} `rotulo` diz se o operador pode mudar o nome exibido.
 */
function autoridade_catalogo_aviso(string $tipo, string $id, string $livre = ''): array
{
    $texto = static fn(string $id) => (string)gestor_variaveis(['modulo' => 'interface', 'id' => 'authority-aviso-' . $id]);
    $operador = (int)(gestor_usuario()['id_usuarios'] ?? 0);
    try {
        $code = autoridade_catalogo_decidir($operador, $tipo, $id, true);
        $rotulo = $code === 'OK' || autoridade_catalogo_decidir($operador, $tipo, $id, false) === 'OK';
        $perfis = autoridade_catalogo_referencias($tipo, $id);
    } catch (AutoridadeIndisponivelException $e) {
        [$code, $rotulo, $perfis] = ['AUTORIDADE_INDISPONIVEL', false, []];
    }

    $linhas = [];
    if ($code !== 'OK') $linhas[] = $code === 'CATALOGO_PROTEGIDO' ? $texto($rotulo ? 'operacao-em-uso' : 'protegido') : autoridade_mensagem($code);
    if ($code !== 'OK' && $livre !== '') $linhas[] = $texto($livre);
    if ($perfis) {
        $nomes = implode(', ', array_slice($perfis, 0, 10)) . (count($perfis) > 10 ? ' (+' . (count($perfis) - 10) . ')' : '');
        $linhas[] = str_replace('#perfis#', $nomes, $texto('referencias'));
    }

    return ['html' => autoridade_aviso_html('autoridade-catalogo-aviso', $linhas), 'rotulo' => $rotulo];
}

/** Põe o aviso no início da página e deixa o nome e o título só para leitura quando o operador não pode mudá-lo. A recusa é a da gravação. */
function autoridade_catalogo_pagina(string $pagina, array $aviso): string
{
    if (!$aviso['rotulo']) $pagina = preg_replace('/name="(nome|titulo)"/', '$0 readonly aria-describedby="autoridade-catalogo-aviso"', $pagina);

    return $aviso['html'] === '' ? $pagina : '<div class="space-y-6">' . $aviso['html'] . $pagina . '</div>';
}

/** Aviso das telas de textos quando o operador não tem o módulo sensível. */
function autoridade_textos_aviso(string $modulo): string
{
    try {
        $code = autoridade_catalogo_decidir((int)(gestor_usuario()['id_usuarios'] ?? 0), 'modulos', $modulo, false);
    } catch (AutoridadeIndisponivelException $e) {
        $code = 'AUTORIDADE_INDISPONIVEL';
    }
    $texto = $code === 'CATALOGO_PROTEGIDO' ? (string)gestor_variaveis(['modulo' => 'interface', 'id' => 'authority-aviso-textos']) : autoridade_mensagem($code);

    return $code === 'OK' ? '' : autoridade_aviso_html('autoridade-catalogo-aviso', [$texto]);
}

/** Aviso da tela de instalação para quem não tem todos os itens sensíveis em uso. */
function autoridade_pacote_aviso(): string
{
    $operador = (int)(gestor_usuario()['id_usuarios'] ?? 0);
    try {
        if (autoridade_conta($operador) !== null && autoridade_cobre_em_uso($operador)) return '';
    } catch (AutoridadeIndisponivelException $e) {
        // Sem conferir, o aviso vale.
    }

    return autoridade_aviso_html('autoridade-pacote-aviso', [(string)gestor_variaveis(['modulo' => 'interface', 'id' => 'authority-aviso-pacote'])]);
}

/** Bloco de aviso com a classe da biblioteca de controles. Escapa os textos. */
function autoridade_aviso_html(string $id, array $linhas): string
{
    $linhas = array_filter($linhas, static fn($linha) => trim($linha) !== '');
    if (!$linhas) return '';

    return '<div id="' . $id . '" class="c2fc-alerta c2fc-alerta-info" role="note"><div>'
        . implode('', array_map(static fn($linha) => '<p>' . htmlspecialchars($linha, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p>', $linhas)) . '</div></div>';
}

/**
 * Nomes dos perfis que têm o item, no idioma do painel quando existe. Perfil de equipe aparece só pelo identificador.
 *
 * @return string[]
 */
function autoridade_catalogo_referencias(string $tipo, string $id): array
{
    global $_GESTOR;

    [$tabela, $coluna] = autoridade_catalogo_tabela($tipo);
    $nomes = [];
    foreach (autoridade_linhas("SELECT id, nome, language, id_usuarios_dono FROM usuarios_perfis WHERE status!='D' AND id IN (SELECT perfil FROM usuarios_perfis_$tabela WHERE $coluna='$id') ORDER BY nome") as $perfil) {
        $nome = empty($perfil['id_usuarios_dono']) ? (string)$perfil['nome'] : (string)$perfil['id'];
        if (!isset($nomes[$perfil['id']]) || $perfil['language'] === ($_GESTOR['linguagem-codigo'] ?? '')) $nomes[$perfil['id']] = $nome;
    }

    return array_values($nomes);
}

// ===== Pacote de plugin

/** Colunas do catálogo que definem o item. Nome e título são tratados à parte; grupo, ícones e ordem são organização. */
const AUTORIDADE_PACOTE_DEFINE = [
    'modulos' => ['id', 'status', 'plugin', 'host', 'hooks'],
    'modulos_operacoes' => ['id', 'modulo_id', 'operacao', 'status', 'plugin'],
];

/**
 * Um pacote pode gravar isto em nome do operador? Só lê, e decide antes de qualquer arquivo ou linha mudar.
 *
 * Vale para a instalação pedida pela web. Linha igual à que já está gravada não conta, para que repetir a atualização
 * não exija mais do que a primeira. Regras:
 * - item do catálogo: as mesmas de `autoridade_catalogo_mudar()`, inclusive para o item sensível novo;
 * - texto de módulo sensível: exige ter o módulo;
 * - concessão a perfil: o operador só passa adiante o item sensível que tem;
 * - conta, perfil existente, sessão, token, plugin e migração, que alcançam qualquer tabela: só quem tem todos os itens
 *   sensíveis em uso. Vale também para linha que aponta a chave numérica de outro registro;
 * - perfil padrão que o cadastro aceita: ninguém o torna inelegível por pacote (`PACOTE_PADRAO`).
 *
 * @param array<string,array<int,array>> $tabelas Linhas do pacote por tabela, como o sincronizador as lê.
 * @param bool $migracoes O pacote traz migrações.
 * @return array{ok:bool,code:string,itens:string[]} `itens` traz `tabela: identificador`.
 */
function autoridade_pacote_conferir(int $operador, string $plugin, array $tabelas, bool $migracoes = false): array
{
    try {
        if (autoridade_conta($operador) === null) return ['ok' => false, 'code' => 'FORBIDDEN', 'itens' => []];
        $total = autoridade_cobre_em_uso($operador);
        $itens = $total ? autoridade_pacote_itens($operador, $plugin, $tabelas, true) : array_merge(
            $migracoes ? ['db/migrations'] : [], autoridade_pacote_itens($operador, $plugin, $tabelas, false));
        $code = $itens ? 'PACOTE_PROTEGIDO' : (($itens = autoridade_pacote_padroes($tabelas)) ? 'PACOTE_PADRAO' : 'OK');
    } catch (AutoridadeIndisponivelException $e) {
        return ['ok' => false, 'code' => 'AUTORIDADE_INDISPONIVEL', 'itens' => []];
    }
    $code = autoridade_mudanca_filtrar($code, ['tipo' => 'pacote', 'usuario' => $operador, 'alvo' => $plugin,
        'campos' => array_keys($tabelas), 'itens' => $itens, 'propria' => true]);

    return ['ok' => $code === 'OK', 'code' => $code, 'itens' => $itens];
}

/**
 * Linhas do pacote que tirariam do cadastro um perfil padrão hoje aceito (REQ-410): concessão que ele não pode ter, ou o próprio
 * perfil inativado ou trocado. O padrão que já não era aceito não impede nada.
 *
 * @return string[]
 */
function autoridade_pacote_padroes(array $tabelas): array
{
    require_once __DIR__ . '/cadastro-publico.php';
    $tabelas = array_change_key_case($tabelas);
    $concessoes = ['usuarios_perfis_modulos' => 'modulo', 'usuarios_perfis_modulos_operacoes' => 'operacao'];
    if (!array_intersect_key($tabelas, $concessoes + ['usuarios_perfis' => ''])) return [];
    $lista = autoridade_lista_publicacao();
    $aceitos = cadastro_publico_perfis_padrao_aceitos($lista);
    if ($aceitos === false) throw new AutoridadeIndisponivelException('perfil padrão ilegível');

    $texto = static fn($valor) => is_scalar($valor) ? trim((string)$valor) : '';
    $fora = [];
    foreach ($aceitos as $idioma => $idPerfil) {
        $perfil = autoridade_linhas('SELECT id_usuarios_perfis, id, status, language FROM usuarios_perfis WHERE id_usuarios_perfis=' . (int)$idPerfil)[0];
        // Quem compara é o banco, com a colação dele.
        $mesmo = static fn(string $id) => $id === (string)$perfil['id'] || autoridade_linhas("SELECT id FROM usuarios_perfis WHERE id='" . banco_escape_field($id) . "' AND id_usuarios_perfis=" . (int)$idPerfil) !== [];
        foreach ($concessoes as $tabela => $coluna) foreach ($tabelas[$tabela] ?? [] as $linha) {
            if (!is_array($linha)) continue;
            $item = $texto($linha[$coluna] ?? '');
            if (cadastro_publico_perfil_elegivel($perfil, $idioma, false, $coluna === 'modulo' ? [$item] : [], $coluna === 'operacao' ? [$item] : [], $lista)) continue;
            if ($mesmo($texto($linha['perfil'] ?? ''))) $fora[] = $tabela . ': ' . $texto($linha['perfil'] ?? '') . '/' . $item;
        }
        foreach ($tabelas['usuarios_perfis'] ?? [] as $linha) {
            if (!is_array($linha)) continue;
            $novo = ['id' => $texto($linha['id'] ?? $perfil['id']), 'language' => $texto($linha['language'] ?? $linha['linguagem_codigo'] ?? $perfil['language'])];
            $igual = $mesmo($novo['id']) && strcasecmp($novo['language'], (string)$idioma) === 0;
            $porChave = $texto($linha['id_usuarios_perfis'] ?? '') === (string)$idPerfil;
            if (($igual || $porChave) && (!$igual || $texto($linha['status'] ?? 'A') !== 'A')) $fora[] = 'usuarios_perfis: ' . $novo['id'];
        }
    }

    return array_values(array_unique($fora));
}

/**
 * Itens do pacote que excedem o operador, como `tabela: identificador`.
 *
 * @param bool $total O operador tem todos os itens sensíveis em uso.
 * @return string[]
 */
function autoridade_pacote_itens(int $operador, string $plugin, array $tabelas, bool $total): array
{
    $alcance = ['modulos' => autoridade_catalogo_alcance($operador, 'modulos'), 'operacoes' => autoridade_catalogo_alcance($operador, 'operacoes')];
    $texto = static fn($valor) => is_scalar($valor) ? trim((string)$valor) : '';
    // Fora deste formato, o banco pode considerar iguais identificadores que o PHP vê como diferentes.
    $simples = static fn(string $id) => preg_match('/^[A-Za-z0-9_.-]+$/D', $id) === 1;
    $fora = [];
    $conceder = $criados = ['modulos' => [], 'operacoes' => []];

    foreach ($tabelas as $tabela => $linhas) {
        $tabela = strtolower((string)$tabela);
        $chave = 'id_' . $tabela;
        foreach ($linhas as $linha) {
            if (!is_array($linha)) continue;
            $id = $texto($linha['id'] ?? '');
            $idioma = $texto($linha['language'] ?? $linha['linguagem_codigo'] ?? '');
            $excede = static function (string $quem) use (&$fora, $tabela): void {
                $fora[] = $tabela . ': ' . ($quem !== '' ? $quem : '?');
            };
            // A linha com chave numérica grava sobre o registro dessa chave, seja qual for o identificador.
            $alvo = !isset($linha[$chave]) || !in_array($tabela, ['modulos', 'modulos_operacoes', 'variaveis', 'usuarios_perfis', 'usuarios_perfis_modulos', 'usuarios_perfis_modulos_operacoes'], true) ? null
                : (autoridade_linhas("SELECT * FROM $tabela WHERE $chave='" . banco_escape_field($texto($linha[$chave])) . "'")[0] ?? null);

            if (isset(AUTORIDADE_PACOTE_DEFINE[$tabela])) {
                $tipo = $tabela === 'modulos' ? 'modulos' : 'operacoes';
                $linha['plugin'] = $plugin;
                $atuais = array_merge($alvo ? [$alvo] : [], $id === '' ? [] : autoridade_linhas("SELECT * FROM $tabela WHERE id='" . banco_escape_field($id) . "' AND language='" . banco_escape_field($idioma) . "'"));
                $difere = static fn(array $atual, array $colunas) => array_filter($colunas, static fn($coluna) => array_key_exists($coluna, $linha) && $texto($linha[$coluna]) !== $texto($atual[$coluna] ?? '')) !== [];
                if ($atuais && !array_filter($atuais, static fn($atual) => $difere($atual, [...AUTORIDADE_PACOTE_DEFINE[$tabela], 'nome', 'titulo']))) continue;

                $novo = strtolower($id);
                $modulo = strtolower($texto($linha['modulo_id'] ?? ''));
                $sensivel = static fn(string $item, string $do) => $tipo === 'modulos' ? autoridade_modulo_sensivel($item) : autoridade_operacao_sensivel($item, $do);
                $excluido = $texto($linha['status'] ?? '') === 'A' && array_filter($atuais, static fn($atual) => $tipo === 'modulos' ? $atual['status'] === 'D' : $atual['status'] !== 'A') !== [];
                $eraSensivel = array_filter($atuais, static fn($atual) => $sensivel((string)$atual['id'], (string)($atual['modulo_id'] ?? ''))) !== [];
                $pode = $total || ($simples($id . $modulo) && (!$sensivel($novo, $modulo) || ($eraSensivel && !$excluido)));
                foreach ($atuais as $atual) {
                    // Quem tem todos os sensíveis em uso pode conceder a si a operação comum; exigir isso antes só atrasaria a atualização.
                    $pode = $pode && autoridade_catalogo_item($alcance[$tipo], $tipo, (string)$atual['id'], (string)($atual['modulo_id'] ?? ''), !$total && $difere($atual, AUTORIDADE_PACOTE_DEFINE[$tabela]));
                }
                if (!$pode) $excede($id);
                elseif ($total && !in_array($novo, $alcance[$tipo]['uso'], true) && $novo !== AUTORIDADE_OPERACAO_PUBLICACAO) $criados[$tipo][] = $novo;
            } elseif ($tabela === 'variaveis') {
                $modulo = $texto($linha['modulo'] ?? '');
                $valor = is_scalar($linha['valor'] ?? null) ? (string)$linha['valor'] : '';
                $igual = !$alvo && in_array($valor, array_column(autoridade_linhas("SELECT valor FROM variaveis WHERE id='" . banco_escape_field($id) . "' AND modulo='" . banco_escape_field($modulo)
                    . "' AND language='" . banco_escape_field($idioma) . "'"), 'valor'), true);
                $donos = array_filter([strtolower($modulo), strtolower((string)($alvo['modulo'] ?? ''))]);
                if ($igual || !array_filter($donos, static fn($dono) => !autoridade_catalogo_item($alcance['modulos'], 'modulos', $dono, '', false))) {
                    if ($igual || $total || $modulo === '' || $simples($modulo)) continue;
                }
                $excede($modulo . '/' . $id);
            } elseif ($tabela === 'usuarios_perfis_modulos' || $tabela === 'usuarios_perfis_modulos_operacoes') {
                [$tipo, $coluna] = $tabela === 'usuarios_perfis_modulos' ? ['modulos', 'modulo'] : ['operacoes', 'operacao'];
                [$perfil, $item] = [$texto($linha['perfil'] ?? ''), $texto($linha[$coluna] ?? '')];
                if (autoridade_linhas("SELECT perfil FROM $tabela WHERE perfil='" . banco_escape_field($perfil) . "' AND $coluna='" . banco_escape_field($item) . "'") && !$alvo) continue;
                if (!$total && ($alvo || !$simples($perfil . $item))) $excede($perfil . '/' . $item);
                else $conceder[$tipo][] = strtolower($item);
            } elseif ($tabela === 'usuarios_perfis') {
                $atuais = autoridade_linhas("SELECT * FROM usuarios_perfis WHERE id='" . banco_escape_field($id) . "' AND language='" . banco_escape_field($idioma) . "'");
                $linha['plugin'] = $plugin;
                unset($linha['padrao']); // REQ-410: não vale sobre idioma que já tem perfil.
                $igual = $atuais && !array_filter($linha, static fn($valor, $coluna) => array_key_exists($coluna, $atuais[0]) && $texto($valor) !== $texto($atuais[0][$coluna]), ARRAY_FILTER_USE_BOTH);
                // Perfil novo não tem permissão; com chave numérica ou identificador que já as tenha, teria.
                $novo = !$atuais && !isset($linha[$chave]) && $simples($id) && array_filter(autoridade_sensiveis_do_perfil($id)) === [];
                if (!$total && !$igual && !$novo) $excede($id);
            } elseif (!$total && (str_starts_with($tabela, 'usuarios') || in_array($tabela, ['tokens', 'oauth2_tokens', 'sessoes', 'sessoes_variaveis', 'plugins'], true))) {
                $excede($id);
            }
        }
    }

    foreach (array_diff(autoridade_concessao_acima($operador, $conceder['modulos'], $conceder['operacoes']),
        $alcance['modulos']['livres'], $alcance['operacoes']['livres'], $criados['modulos'], $criados['operacoes']) as $item) {
        $fora[] = 'usuarios_perfis_modulos: ' . $item;
    }

    return array_values(array_unique($fora));
}

/**
 * Mudança do titular na própria equipe. A equipe não alcança itens sensíveis; aqui se protegem a publicação e o último
 * publicador. Retirar a publicação de um membro é livre, porque é desligar alguém da própria equipe.
 *
 * @param callable $escrever `fn(): array{ok:bool,...}`; usa `autoridade_credencial_conferir()` antes de trocar credencial.
 */
function autoridade_equipe_mudar(int $titular, callable $escrever): array
{
    return autoridade_executar(static function () use ($titular, $escrever): array {
        $publicadores = autoridade_publicadores();
        $podePublicar = autoridade_publica($titular);
        $retorno = $escrever();
        if (($retorno['ok'] ?? null) !== true) return $retorno + ['code' => 'RECUSADO'];
        $code = autoridade_publicacao_conferir($titular, $publicadores, $podePublicar,
            ['tipo' => 'equipe', 'usuario' => $titular, 'alvo' => 0, 'campos' => []], true);

        return $code === 'OK' ? $retorno : ['ok' => false, 'code' => $code];
    }, ['publicador']);
}

/**
 * Texto da recusa, no idioma do painel (módulo `interface`). Código desconhecido, inclusive de filtro, usa o texto geral.
 */
function autoridade_mensagem(string $code): string
{
    $id = 'authority-' . strtolower(str_replace('_', '-', $code));
    $texto = (string)gestor_variaveis(['modulo' => 'interface', 'id' => $id]);

    return $texto !== '' ? $texto : (string)gestor_variaveis(['modulo' => 'interface', 'id' => 'authority-forbidden']);
}

// ===== Vínculo administrativo e modo (REQ-376)

/**
 * O operador pode dar ou retirar o vínculo desta conta? `0` é o servidor, só pela linha de comando: é o único jeito da primeira
 * concessão. Pelo painel, o operador já tem vínculo, tem a tela de usuários e alcança tudo o que a conta alcança.
 *
 * @return string `OK` ou o código da recusa.
 */
function autoridade_vinculo_operador(int $operador, array $conta): string
{
    if ($operador <= 0) return $operador === 0 && PHP_SAPI === 'cli' ? 'OK' : 'FORBIDDEN';
    if ($operador === (int)$conta['id_usuarios']) return 'AUTOACAO';
    $tem = autoridade_sensiveis_do_usuario($operador);
    if (!admin_vinculo_ativo($operador, autoridade_env()) || !in_array(AUTORIDADE_MODULOS_MUDANCA['conta'], $tem['modulos'], true)) return 'FORBIDDEN';

    return autoridade_itens_fora(autoridade_alcance_da_conta($conta), $tem) ? 'TERCEIRO_PRIVILEGIADO' : 'OK';
}

/** Vínculos em vigor de uma conta, sem conferir o lacre. `$instalacao` vazio traz os de qualquer instalação. */
function autoridade_vinculo_vigentes(int $idUsuario, string $instalacao = ''): array
{
    return autoridade_linhas('SELECT * FROM ' . ADMIN_TABELA . " WHERE id_usuarios='" . $idUsuario . "' AND vigente=1"
        . ($instalacao !== '' ? " AND instalacao_id='" . banco_escape_field($instalacao) . "'" : ''));
}

/**
 * Instante do vínculo em texto, no relógio do `NOW()` do banco, como as outras datas da conta; o fuso do PHP pode ser outro.
 * Fica fora da linha do vínculo, que é regravada e lacrada inteira.
 */
function autoridade_vinculo_data(int $epoch): string
{
    return (string)(autoridade_linhas('SELECT FROM_UNIXTIME(' . $epoch . ') AS texto')[0]['texto'] ?? '');
}

/** Escreve colunas de uma linha de vínculo e confere se o banco devolve o mesmo conteúdo e o mesmo lacre. */
function autoridade_vinculo_escrever(array $linha, bool $nova): void
{
    $sql = [];
    foreach ($linha as $coluna => $valor) {
        if ($coluna === 'id_usuarios_administracao') continue;
        $sql[$coluna] = $valor === null ? 'NULL' : "'" . banco_escape_field((string)$valor) . "'";
    }
    $uid = "uid='" . banco_escape_field((string)$linha['uid']) . "'";
    $feito = banco_query($nova ? 'INSERT INTO ' . ADMIN_TABELA . ' (' . implode(', ', array_keys($sql)) . ') VALUES (' . implode(', ', $sql) . ')'
        : 'UPDATE ' . ADMIN_TABELA . ' SET ' . implode(', ', array_map(static fn($coluna, $valor) => $coluna . '=' . $valor, array_keys($sql), $sql)) . ' WHERE ' . $uid);
    $lida = $feito === false ? null : autoridade_linhas('SELECT * FROM ' . ADMIN_TABELA . ' WHERE ' . $uid)[0] ?? null;
    if ($lida === null || admin_lacre_calcular($lida, admin_segredo()) !== admin_lacre_calcular($linha, admin_segredo()) || (string)$lida['lacre'] !== $linha['lacre']) {
        throw new AutoridadeIndisponivelException('vínculo não gravado');
    }
}

/**
 * Encerra uma linha. Só ganha lacre novo a que conferia: a forjada ou adulterada fica sem lacre, para o histórico não a mostrar como
 * autêntica nem ela voltar a valer se alguém desfizer o encerramento no banco.
 */
function autoridade_vinculo_encerrar(array $linha, int $autor, string $motivo): void
{
    $conferia = admin_lacre_confere($linha, admin_segredo());
    $linha = ['estado' => 'revogado', 'vigente' => null, 'encerrado_em' => time(), 'id_usuarios_encerrou' => $autor ?: null,
        'motivo_encerramento' => trim($motivo), 'versao' => ADMIN_LACRE_VERSAO] + $linha;
    $linha['lacre'] = $conferia ? admin_lacre_calcular($linha, admin_segredo()) : '';
    autoridade_vinculo_escrever($linha, false);
}

/**
 * Concede o vínculo administrativo a uma conta que já tem perfil administrativo. Não muda perfil nem permissão.
 *
 * Na primeira concessão de uma instalação antiga, pela linha de comando, cria `INSTALACAO_ID` no `.env`.
 *
 * @param int $operador Conta de quem concede pelo painel; `0` é o servidor. Senha e CSRF são de quem chama.
 * @return array{ok:bool,code:string,uid?:string,instalacao_criada?:bool} Recusas: `CONTA_INELEGIVEL`, `VINCULO_EXISTENTE`,
 *         `MOTIVO_OBRIGATORIO`, `AUTOACAO`, `FORBIDDEN`, `TERCEIRO_PRIVILEGIADO`, `SEGREDO_AUSENTE`, `ENV_WRITE_FAILED`, `REGISTRO_INEXISTENTE`.
 */
function autoridade_vinculo_conceder(int $alvo, string $motivo, int $operador = 0): array
{
    $criar = '';
    $retorno = autoridade_executar(static function () use ($alvo, $motivo, $operador, &$criar): array {
        $recusa = static fn(string $code) => ['ok' => false, 'code' => $code];
        $conta = autoridade_conta_alvo($alvo);
        if ($conta === null) return $recusa('REGISTRO_INEXISTENTE');
        $code = autoridade_vinculo_operador($operador, $conta);
        if ($code !== 'OK') return $recusa($code);
        if (!admin_motivo_valido($motivo)) return $recusa('MOTIVO_OBRIGATORIO');
        if (admin_segredo() === '') return $recusa('SEGREDO_AUSENTE');
        $atual = admin_conta($alvo);
        if (!admin_conta_propria($atual) || !admin_conta_administrativa($atual)) return $recusa('CONTA_INELEGIVEL');

        $instalacao = admin_instalacao_id(autoridade_env());
        if ($instalacao === '') $instalacao = $criar = bin2hex(random_bytes(16));
        foreach (autoridade_vinculo_vigentes($alvo, $instalacao) as $linha) {
            if ($linha['estado'] === 'ativo' && admin_lacre_confere($linha, admin_segredo())) return $recusa('VINCULO_EXISTENTE');
            autoridade_vinculo_encerrar($linha, $operador, 'lacre inválido; substituído por nova concessão');
        }
        $nova = admin_vinculo_linha(['id_usuarios' => $alvo, 'instalacao_id' => $instalacao, 'origem' => $operador > 0 ? 'painel' : 'cli',
            'id_usuarios_autor' => $operador, 'motivo' => $motivo], admin_segredo());
        autoridade_vinculo_escrever($nova, true);

        // Por último: o `.env` não volta atrás. Se a confirmação do banco falhar, o identificador que sobra não dá acesso a ninguém.
        if ($criar !== '' && !ambiente_env_gravar([ADMIN_ENV_INSTALACAO => $criar], null, true)) return $recusa('ENV_WRITE_FAILED');

        return ['ok' => true, 'code' => 'OK', 'uid' => $nova['uid'], 'instalacao_criada' => $criar !== ''];
    });
    if ($retorno['ok'] && $criar !== '') $_ENV[ADMIN_ENV_INSTALACAO] = $criar;
    autoridade_auditar($retorno['ok'] ? 'vinculo-concedido' : 'vinculo-nao-concedido', ['operador' => $operador, 'alvo' => $alvo, 'uid' => $retorno['uid'] ?? '', 'code' => $retorno['code']]);

    return $retorno;
}

/**
 * Revoga o vínculo e, na mesma transação, as sessões da conta e os PATs que publicam. Nunca deixa a instalação sem administrador
 * vinculado, nos dois modos.
 *
 * @param bool $ultimo Aceita retirar o último, só pelo servidor e em observação: desfaz uma prova.
 * @return array{ok:bool,code:string,uid?:string} Recusas: `VINCULO_INEXISTENTE`, `ULTIMO_ADMINISTRADOR`, `ULTIMO_PUBLICADOR` e as da concessão.
 */
function autoridade_vinculo_revogar(int $alvo, string $motivo, int $operador = 0, bool $ultimo = false): array
{
    $retorno = autoridade_executar(static function () use ($alvo, $motivo, $operador, $ultimo): array {
        $recusa = static fn(string $code) => ['ok' => false, 'code' => $code];
        $vigentes = $alvo > 0 ? autoridade_vinculo_vigentes($alvo) : [];
        // Vínculo órfão, de conta que não existe mais, só o servidor encerra.
        $conta = autoridade_conta_alvo($alvo) ?? ($operador === 0 && $vigentes ? ['id_usuarios' => $alvo] : null);
        if ($conta === null) return $recusa('REGISTRO_INEXISTENTE');
        $code = autoridade_vinculo_operador($operador, $conta);
        if ($code !== 'OK') return $recusa($code);
        if (!admin_motivo_valido($motivo)) return $recusa('MOTIVO_OBRIGATORIO');
        if (!$vigentes) return $recusa('VINCULO_INEXISTENTE');

        $bloqueio = admin_modo(autoridade_env()) === 'bloqueio';
        // Com vínculo e, em bloqueio, também os que conseguem entrar. Conferidos à parte: o que já estava em zero não impede.
        $restam = static fn() => [$vinculados = autoridade_administradores_vinculados(), $bloqueio ? autoridade_contas_que_entram($vinculados) : []];
        $antes = $ultimo && $operador === 0 && !$bloqueio ? [[], []] : $restam();
        foreach ($vigentes as $linha) autoridade_vinculo_encerrar($linha, $operador, $motivo);
        if (array_filter($antes)) {
            $depois = $restam();
            foreach ($antes as $i => $contas) if ($contas && !$depois[$i]) return $recusa('ULTIMO_ADMINISTRADOR');
        }
        autoridade_vinculo_acessos_encerrar($alvo);

        return ['ok' => true, 'code' => 'OK', 'uid' => (string)$vigentes[0]['uid']];
    });
    autoridade_auditar($retorno['ok'] ? 'vinculo-revogado' : 'vinculo-nao-revogado', ['operador' => $operador, 'alvo' => $alvo, 'uid' => $retorno['uid'] ?? '', 'code' => $retorno['code']]);

    return $retorno;
}

/**
 * Encerra o vínculo porque a conta mudou: inativada, excluída, reativada ou fora de perfil administrativo. Chamar dentro da escrita
 * de `autoridade_conta_mudar()` ou `autoridade_executar()`, que confere o último administrador; sessões e tokens são de quem chama.
 * Antes da migration, não há o que encerrar.
 *
 * @return int Vínculos encerrados. Falha lança `AutoridadeIndisponivelException`, e a transação desfaz tudo.
 */
function autoridade_vinculo_encerrar_da_conta(int $alvo, string $motivo, int $autor = 0): int
{
    global $_GESTOR;

    if (empty($_GESTOR['autoridade-em-curso'])) throw new AutoridadeIndisponivelException('fora da transação');
    if (!gestor_schema_tabela_existe(ADMIN_TABELA)) {
        // Lista de tabelas vazia é leitura que falhou.
        if (empty($_GESTOR['schema-tabelas'])) throw new AutoridadeIndisponivelException('tabelas ilegíveis');
        return 0;
    }
    $vigentes = autoridade_vinculo_vigentes($alvo);
    foreach ($vigentes as $linha) autoridade_vinculo_encerrar($linha, $autor, $motivo);

    return count($vigentes);
}

/** Sessões do painel, do app e do canal distribuído, e os PATs que publicam. Falha lança exceção. */
function autoridade_vinculo_acessos_encerrar(int $idUsuario): void
{
    global $_GESTOR;

    $feito = static function (string $sql): void {
        if (banco_query($sql) === false) throw new AutoridadeIndisponivelException('acesso não encerrado');
    };
    $feito("DELETE FROM usuarios_tokens WHERE id_usuarios='" . $idUsuario . "'");
    $feito("DELETE FROM oauth2_tokens WHERE id_usuarios='" . $idUsuario . "'");
    if (!usuario_api_tokens_disponivel()) {
        if (empty($_GESTOR['schema-tabelas'])) throw new AutoridadeIndisponivelException('tabelas ilegíveis');
        return;
    }
    // `SELECT *`: sem a coluna `escopos_versao` (migração antiga pendente) todo PAT é legado, e o legado publica.
    foreach (autoridade_linhas("SELECT * FROM usuarios_api_tokens WHERE id_usuarios='" . $idUsuario . "' AND status<>'R'") as $pat) {
        $escopos = json_decode((string)($pat['escopos'] ?? '[]'), true);
        $efetivos = usuario_api_escopos_efetivos(['id_usuarios' => $idUsuario, 'api_token' => true, 'escopos_versao' => (int)($pat['escopos_versao'] ?? 0),
            'scope' => is_array($escopos) ? implode(' ', array_filter($escopos, 'is_string')) : '']);
        if (in_array('deploy', $efetivos, true)) {
            $feito("UPDATE usuarios_api_tokens SET status='R', data_modificacao=NOW() WHERE id_usuarios_api_tokens='" . (int)$pat['id_usuarios_api_tokens'] . "'");
        }
    }
}

/** Situação do segundo fator de uma conta, sem segredo: tipo, códigos restantes e chaves de API ativas. Leitura que falha lança exceção. */
function autoridade_segundo_fator_ler(int $idUsuario): array
{
    global $_GESTOR;

    // `SELECT *`: colunas de migração pendente podem faltar.
    $linha = autoridade_linhas("SELECT * FROM usuarios WHERE id_usuarios='" . $idUsuario . "'")[0] ?? [];
    $codigos = json_decode((string)($linha['two_factor_recovery_codes'] ?? ''), true);
    if ($temPats = usuario_api_tokens_disponivel()) {
        $pats = (int)(autoridade_linhas("SELECT COUNT(*) AS total FROM usuarios_api_tokens WHERE id_usuarios='" . $idUsuario . "' AND status='A'")[0]['total'] ?? 0);
    } elseif (empty($_GESTOR['schema-tabelas'])) {
        throw new AutoridadeIndisponivelException('tabelas ilegíveis');
    }

    return ['fator' => empty($linha['two_factor_enabled']) ? 'nenhum' : (($linha['two_factor_type'] ?? '') === 'email' ? 'email' : 'app'),
        'codigos' => is_array($codigos) ? count($codigos) : 0, 'pats' => $temPats ? $pats : 0, 'colunas' => array_keys($linha)];
}

/**
 * REQ-377: retira o segundo fator de um administrador que perdeu o aplicativo e os códigos, e encerra as sessões e os pares do app.
 *
 * Só no servidor da instalação: nenhuma tela nem API chama. Senha, perfil, vínculo e política ficam como estão; com a política ligada,
 * a próxima entrada obriga a configurar o aplicativo de novo. As chaves de API são credencial de integração e só caem a pedido.
 *
 * Conta já sem fator: com `$revogarPats` ainda revoga as chaves de API ativas, sem mexer nas sessões (`so_pats`); sem chave a revogar, ou
 * sem pedir isso, é `SEM_FATOR`.
 *
 * @return array{ok:bool,code:string,pats?:int,pats_revogados?:int,so_pats?:bool,aviso?:bool} `aviso`: o e-mail à pessoa saiu.
 */
function autoridade_segundo_fator_recuperar(int $alvo, string $motivo, bool $revogarPats = false): array
{
    require_once __DIR__ . '/2fa.php';
    require_once __DIR__ . '/usuario.php';

    $retorno = autoridade_executar(static function () use ($alvo, $motivo, $revogarPats): array {
        $recusa = static fn(string $code) => ['ok' => false, 'code' => $code];
        if (autoridade_conta_alvo($alvo) === null) return $recusa('REGISTRO_INEXISTENTE');
        if (!admin_motivo_valido($motivo)) return $recusa('MOTIVO_OBRIGATORIO');
        $administra = two_factor_admin_alvo($alvo);
        if ($administra === null) return $recusa('AUTORIDADE_INDISPONIVEL');
        if (!$administra) return $recusa('CONTA_SEM_ADMINISTRACAO');
        $antes = autoridade_segundo_fator_ler($alvo);
        $onde = " WHERE id_usuarios='" . $alvo . "'";
        $revogar = static fn(): bool => !$revogarPats || !$antes['pats'] || banco_query("UPDATE usuarios_api_tokens SET status='R', data_modificacao=NOW()" . $onde . " AND status='A'") !== false;
        $feito = ['ok' => true, 'code' => 'OK', 'pats' => $revogarPats ? 0 : $antes['pats'], 'pats_revogados' => $revogarPats ? $antes['pats'] : 0];
        if ($antes['fator'] === 'nenhum') {
            if (!$revogarPats || !$antes['pats']) return $recusa('SEM_FATOR');

            return $revogar() ? $feito + ['so_pats' => true] : $recusa('AUTORIDADE_INDISPONIVEL');
        }

        $zerar = ['two_factor_enabled' => '0', 'two_factor_secret' => 'NULL', 'two_factor_type' => 'NULL', 'two_factor_recovery_codes' => 'NULL',
            'two_factor_email_code' => 'NULL', 'two_factor_ultimo_passo' => 'NULL'];
        $campos = [];
        foreach (array_intersect_key($zerar, array_flip($antes['colunas'])) as $campo => $valor) $campos[] = $campo . '=' . $valor;
        $gravou = banco_query('UPDATE usuarios SET ' . implode(', ', $campos) . $onde) !== false && two_factor_encerrar_acessos($alvo) && $revogar();

        return $gravou ? $feito : $recusa('AUTORIDADE_INDISPONIVEL');
    }, []);
    $soPats = !empty($retorno['so_pats']);
    autoridade_auditar($soPats ? 'chaves-revogadas' : ($retorno['ok'] ? 'segundo-fator-recuperado' : 'segundo-fator-nao-recuperado'), ['operador' => 0, 'alvo' => $alvo,
        'pats' => $retorno['pats_revogados'] ?? 0, 'code' => $retorno['code']]);
    if (!$retorno['ok']) return $retorno;
    if ($soPats) {
        try {
            two_factor_historico($alvo, (string)gestor_variaveis(['modulo' => 'perfil-usuario', 'id' => 'api-tokens-revoked-ok']), $motivo);
        } catch (Throwable $e) {
            error_log('ADMINISTRACAO: o motivo da revogação das chaves não foi para o histórico (' . get_class($e) . ')');
        }

        return $retorno + ['aviso' => false];
    }

    // Depois de confirmado: o aviso sai pela rede e o limite é um arquivo.
    two_factor_limite_limpar($alvo);

    return $retorno + ['aviso' => two_factor_notificar($alvo, 'recuperado', $motivo)];
}

/**
 * Contas da lista que conseguem entrar com a configuração em vigor, pela régua de `autoridade_modo_gravar()`. Leitura que falha lança exceção.
 *
 * @param int[] $contas
 * @return int[]
 */
function autoridade_contas_que_entram(array $contas): array
{
    if (!$contas) return [];
    autoridade_entrada_bibliotecas();
    $lidas = admin_environment_entrada_contas($contas);
    if ($lidas === null) throw new AutoridadeIndisponivelException('segundo fator ilegível');

    return array_keys(admin_environment_entrada_quem($lidas, autoridade_env()));
}

/** O que as funções de `ambiente-entrada.php` usam. */
function autoridade_entrada_bibliotecas(): void
{
    foreach (['oauth', '2fa', 'comunicacao', 'ambiente-entrada'] as $biblioteca) require_once __DIR__ . '/' . $biblioteca . '.php';
}

/** Administradores efetivos com vínculo válido, em qualquer modo. @return int[] */
function autoridade_administradores_vinculados(): array
{
    $env = autoridade_env();

    return array_values(array_filter(autoridade_administradores(false), static function (int $id) use ($env): bool {
        $situacao = admin_vinculo_ler($id, $env);
        if ($situacao === 'ilegivel') throw new AutoridadeIndisponivelException('vínculo ilegível');

        return $situacao === 'ativo' && admin_conta_propria(admin_conta($id));
    }));
}

/**
 * Contas próprias e ativas com perfil administrativo e a situação do vínculo de cada uma, em qualquer modo. As que não estão
 * `ativo` são as que perdem acesso em bloqueio total.
 *
 * @return array<int,array{perfil:string,vinculo:string}>
 */
function autoridade_vinculos_situacao(): array
{
    $env = autoridade_env();
    $contas = [];
    foreach (autoridade_linhas("SELECT u.id_usuarios AS id_usuarios, p.id AS perfil FROM usuarios u JOIN usuarios_perfis p ON p.id_usuarios_perfis=u.id_usuarios_perfis"
        . " WHERE u.status='A' AND p.status='A' AND (u.id_usuarios_pai IS NULL OR u.id_usuarios_pai=0) AND (u.id_hosts IS NULL OR u.id_hosts=0) AND (p.id='" . ADMIN_PERFIL
        . "' OR p.id IN (SELECT perfil FROM usuarios_perfis_modulos WHERE modulo " . admin_modulos_s_sql() . ')) ORDER BY u.id_usuarios') as $linha) {
        $contas[(int)$linha['id_usuarios']] = ['perfil' => (string)$linha['perfil'], 'vinculo' => admin_vinculo_ler((int)$linha['id_usuarios'], $env)];
    }

    return $contas;
}

/**
 * Muda o modo de autorização no `.env`. Só pela linha de comando.
 *
 * Voltar para `observacao` nunca é recusado por regra nem depende do banco, e limpa o escopo de prova. Ligar `bloqueio` exige, sob a
 * trava, um administrador vinculado que consiga entrar com a configuração em vigor.
 *
 * @param int[]|null $somente Escopo de prova: só estas contas sofrem o bloqueio, que passa a ser parcial. `null` vale para todas.
 * @param bool $simular Confere tudo e não grava.
 * @return array{ok:bool,code:string,modo?:string,parcial?:bool,contas?:int[],perdem?:int[],utilizaveis?:int[]} `perdem` são as contas de perfil
 *         administrativo que ficam sem acesso. Recusas: `SO_SERVIDOR`, `MODO_INVALIDO`, `MOTIVO_OBRIGATORIO`, `CONTA_INEXISTENTE`,
 *         `SEM_ADMINISTRADOR_UTILIZAVEL`, `ENV_WRITE_FAILED`, `AUTORIDADE_OCUPADA`, `AUTORIDADE_INDISPONIVEL`.
 */
function autoridade_modo_gravar(string $modo, string $motivo = '', ?array $somente = null, bool $simular = false): array
{
    $recusa = static fn(string $code) => ['ok' => false, 'code' => $code];
    if (PHP_SAPI !== 'cli') return $recusa('SO_SERVIDOR');
    if (!in_array($modo, ['observacao', 'bloqueio'], true) || ($modo === 'observacao' && $somente !== null)) return $recusa('MODO_INVALIDO');

    // Chave ausente continua ausente: escopo vazio não precisa ser escrito.
    $chaves = static fn(array $env, string $contas) => [ADMIN_ENV_MODO => $modo] + ($contas !== '' || isset($env[ADMIN_ENV_CONTAS]) ? [ADMIN_ENV_CONTAS => $contas] : []);
    if ($modo === 'observacao') {
        $gravou = $simular || ambiente_env_gravar([], static fn(array $env) => $chaves($env, ''), true);
        $retorno = $gravou ? ['ok' => true, 'code' => 'OK', 'modo' => $modo, 'parcial' => false, 'contas' => [], 'perdem' => []] : $recusa('ENV_WRITE_FAILED');
    } elseif (!admin_motivo_valido($motivo)) {
        return $recusa('MOTIVO_OBRIGATORIO');
    } else {
        $feito = null;
        $retorno = autoridade_executar(static function () use ($modo, $somente, $simular, $chaves, $recusa, &$feito): array {
            $contas = [];
            foreach ($somente ?? [] as $id) {
                $id = is_int($id) || (is_string($id) && ctype_digit($id)) ? (int)$id : 0;
                if (autoridade_conta_alvo($id) === null) return $recusa('CONTA_INEXISTENTE');
                $contas[$id] = $id;
            }
            // Lista vazia não é "todas": quem pediu escopo não pode ligar o bloqueio total por engano.
            if ($somente !== null && !$contas) return $recusa('CONTA_INEXISTENTE');
            $contas = array_values($contas);

            autoridade_entrada_bibliotecas();
            $vinculados = admin_environment_entrada_contas(autoridade_administradores_vinculados());
            if ($vinculados === null) return $recusa('AUTORIDADE_INDISPONIVEL');
            $semVinculo = array_keys(array_filter(autoridade_vinculos_situacao(), static fn(array $conta) => $conta['vinculo'] !== 'ativo'));

            $retorno = $recusa('ENV_WRITE_FAILED');
            $gravou = ambiente_env_gravar([], static function (array $env) use ($modo, $contas, $vinculados, $semVinculo, $simular, $chaves, $recusa, &$retorno): ?array {
                $entram = array_keys(admin_environment_entrada_quem($vinculados, $env));
                if (!$entram) {
                    $retorno = $recusa('SEM_ADMINISTRADOR_UTILIZAVEL');
                    return null;
                }
                $retorno = ['ok' => true, 'code' => 'OK', 'modo' => $modo, 'parcial' => $contas !== [], 'contas' => $contas,
                    'perdem' => $contas ? array_values(array_intersect($semVinculo, $contas)) : $semVinculo, 'utilizaveis' => $entram];

                return $simular ? null : $chaves($env, implode(',', $contas));
            }, true);
            if (!$gravou && $retorno['ok'] && !$simular) return $recusa('ENV_WRITE_FAILED');
            if ($retorno['ok']) $feito = $retorno;

            return $retorno;
        }, []);
        // Arquivo trocado é mudança feita, mesmo que a conexão com o banco caia ao soltar a trava.
        $retorno = $feito ?? $retorno;
    }
    if ($simular) return $retorno;
    if ($retorno['ok']) {
        $_ENV[ADMIN_ENV_MODO] = $modo;
        $_ENV[ADMIN_ENV_CONTAS] = implode(',', $retorno['contas']);
    }
    autoridade_auditar($retorno['ok'] ? 'modo-alterado' : 'modo-nao-alterado', ['modo' => $modo, 'contas' => $retorno['contas'] ?? [], 'code' => $retorno['code']]);

    return $retorno;
}

/**
 * Refaz os lacres depois da troca de `USUARIO_HASH_PASSWORD`. Só pela linha de comando, e só relacra a linha que conferia com o
 * segredo anterior: a que já não valia continua sem valer.
 *
 * @return array{ok:bool,code:string,relacrados?:int,recusados?:int}
 */
function autoridade_vinculo_relacrar(string $segredoAnterior): array
{
    if (PHP_SAPI !== 'cli') return ['ok' => false, 'code' => 'SO_SERVIDOR'];
    $retorno = autoridade_executar(static function () use ($segredoAnterior): array {
        if (admin_segredo() === '' || $segredoAnterior === '') return ['ok' => false, 'code' => 'SEGREDO_AUSENTE'];
        $feitos = $recusados = 0;
        foreach (autoridade_linhas('SELECT * FROM ' . ADMIN_TABELA) as $linha) {
            if (admin_lacre_confere($linha, admin_segredo())) continue;
            if (!admin_lacre_confere($linha, $segredoAnterior)) {
                $recusados++;
                continue;
            }
            $linha['lacre'] = admin_lacre_calcular($linha, admin_segredo());
            autoridade_vinculo_escrever($linha, false);
            $feitos++;
        }

        return ['ok' => true, 'code' => 'OK', 'relacrados' => $feitos, 'recusados' => $recusados];
    }, []);
    autoridade_auditar('vinculo-relacrado', ['total' => $retorno['relacrados'] ?? 0, 'code' => $retorno['code']]);

    return $retorno;
}

// ===== Gravação da lista

/**
 * Versão opaca de um grupo de chaves do `.env`, para recusar formulário aberto antes de outra gravação. É um HMAC: não
 * permite conferir palpites de um valor secreto.
 *
 * @param string[] $chaves
 * @param array|null $env Valores já lidos sob a trava; `null` lê o arquivo.
 */
function autoridade_formulario_versao(array $chaves, ?array $env = null): string
{
    global $_CONFIG;

    $segredo = (string)($_CONFIG['usuario-hash-password'] ?? '');
    if ($segredo === '') throw new AutoridadeIndisponivelException('segredo do servidor ausente');
    $env ??= autoridade_env();
    sort($chaves);
    $valores = [];
    foreach ($chaves as $chave) $valores[$chave] = isset($env[$chave]) ? base64_encode((string)$env[$chave]) : null;

    return hash_hmac('sha256', 'formulario-ambiente|' . json_encode($valores), $segredo);
}

/**
 * Limite dos PATs já emitidos para os perfis que passam a publicar. Quem já tinha limite fica com o maior.
 *
 * @param string[] $incluidos
 */
function autoridade_cortes_novos(string $atual, array $incluidos): string
{
    $cortes = usuario_api_perfis_cortes($atual);
    if ($cortes === null) throw new AutoridadeIndisponivelException('limite de PAT ilegível');
    if (!usuario_api_tokens_disponivel()) return $atual;
    $ultimo = (int)(autoridade_linhas('SELECT MAX(id_usuarios_api_tokens) AS ultimo FROM usuarios_api_tokens')[0]['ultimo'] ?? 0);
    if ($ultimo > 0) foreach ($incluidos as $perfil) $cortes[$perfil] = max($cortes[$perfil] ?? 0, $ultimo);

    return implode(',', array_map(static fn($perfil, $id) => $perfil . ':' . $id, array_keys($cortes), $cortes));
}

/**
 * Conta que passa a um perfil que publica não leva a publicação para os PATs que já tinha: grava o limite dela
 * (`u<conta>:<último PAT>`) na mesma chave. Entre perfis que publicam, acompanha o limite do perfil anterior.
 *
 * Chamar sob a trava, por último: o `.env` não volta atrás. Um limite que sobre só restringe.
 *
 * @return string `OK` ou o código da recusa.
 */
function autoridade_pat_limitar_conta(int $idUsuario, int $perfilAntes, int $perfilDepois): string
{
    if ($perfilAntes === $perfilDepois || !autoridade_perfil_publica($perfilDepois) || !usuario_api_tokens_disponivel()) return 'OK';
    $ultimo = (int)(autoridade_linhas("SELECT MAX(id_usuarios_api_tokens) AS ultimo FROM usuarios_api_tokens WHERE id_usuarios='" . $idUsuario . "'")[0]['ultimo'] ?? 0);
    if ($ultimo === 0) return 'OK';

    $publicava = autoridade_perfil_publica($perfilAntes);
    $gravou = ambiente_env_gravar([], static function (array $env) use ($idUsuario, $perfilAntes, $publicava, $ultimo): ?array {
        $cortes = usuario_api_perfis_cortes((string)($env[AUTORIDADE_ENV_CORTES] ?? ''));
        if ($cortes === null) return null;
        $limite = $publicava ? ($cortes[$perfilAntes] ?? 0) : $ultimo;
        if ($limite === 0) return [];
        $cortes['u' . $idUsuario] = max($cortes['u' . $idUsuario] ?? 0, $limite);

        return [AUTORIDADE_ENV_CORTES => implode(',', array_map(static fn($chave, $id) => $chave . ':' . $id, array_keys($cortes), $cortes))];
    });

    return $gravou ? 'OK' : 'AUTORIDADE_INDISPONIVEL';
}

/**
 * Grava a nova lista junto com o restante do formulário, ou nada.
 *
 * Decisão, versão e último publicador são conferidos com a trava da instalação e a do `.env` em mãos, sobre os valores
 * em disco. Reautenticação e CSRF são de quem chama.
 *
 * O arquivo é trocado antes do `COMMIT`, e `$calcular` pode ter escrito no banco. Se o banco recusa a confirmação, o `.env`
 * anterior volta e o código é `AUTORIDADE_INDISPONIVEL`: nada foi salvo. Se a conexão cai nessa hora, ou o arquivo já mudou de
 * novo e não pode voltar, o retorno é `ENV_WRITE_FAILED` com `incerta`: o `.env` fica como está e uma pessoa precisa conferir.
 *
 * @param callable $calcular `fn(string[] $listaEmDisco): string[]|null` devolve a lista nova; `null` recusa.
 * @param string $versao Versão recebida do formulário.
 * @param array $data Demais chaves do mesmo salvamento.
 * @return array{ok:bool,code:string,data?:array,incluidos?:string[],retirados?:string[],incerta?:bool}
 */
function autoridade_publicacao_gravar(int $operador, callable $calcular, string $versao, array $data = []): array
{
    global $_GESTOR;

    $arquivo = $_GESTOR['AUTH_PATH_SERVER'] . '.env';
    $trocado = false;
    $anterior = false;
    $resultado = autoridade_executar(static function () use ($operador, $calcular, $versao, $data, $arquivo, &$trocado, &$anterior): array {
        $retorno = ['ok' => false, 'code' => 'ENV_WRITE_FAILED'];
        $gravou = ambiente_env_gravar($data, static function (array $env) use ($operador, $calcular, $versao, $data, $arquivo, &$retorno, &$anterior): ?array {
            $recusar = static function (string $code) use (&$retorno) {
                $retorno = ['ok' => false, 'code' => $code];
                return null;
            };
            if (!hash_equals(autoridade_formulario_versao([AUTORIDADE_ENV_LISTA], $env), $versao)) return $recusar('FORMULARIO_OBSOLETO');

            $lista = autoridade_lista_publicacao($env);
            $nova = $calcular($lista);
            if ($nova === null) return $recusar('FORMULARIO_OBSOLETO');
            $incluidos = array_values(array_diff($nova, $lista));
            $retirados = array_values(array_diff($lista, $nova));
            $decisao = autoridade_publicacao_decidir($operador, $incluidos, $retirados, $lista);
            if (!$decisao['ok']) return $recusar($decisao['code']);
            if (!autoridade_publicadores($nova)) return $recusar('ULTIMO_PUBLICADOR');

            if ($incluidos) {
                // REQ-410: perfil que publica não serve ao cadastro. O padrão que já não era aceito não impede nada.
                require_once __DIR__ . '/cadastro-publico.php';
                [$antes, $depois] = [cadastro_publico_perfis_padrao_aceitos($lista), cadastro_publico_perfis_padrao_aceitos($nova)];
                if ($antes === false || $depois === false) return $recusar('AUTORIDADE_INDISPONIVEL');
                if (array_diff_key($antes, $depois)) return $recusar('PADRAO_PUBLICA');
            }

            $final = [AUTORIDADE_ENV_LISTA => implode(',', $nova)] + $data;
            if ($incluidos) {
                $cortes = autoridade_cortes_novos((string)($env[AUTORIDADE_ENV_CORTES] ?? ''), $incluidos);
                if ($cortes !== '') $final[AUTORIDADE_ENV_CORTES] = $cortes;
            }
            // Com o arquivo travado, estes são os bytes que a troca vai substituir. Sem eles não haveria como desfazer.
            $anterior = @file_get_contents($arquivo);
            if ($anterior === false) return $recusar('ENV_WRITE_FAILED');
            $retorno = ['ok' => true, 'code' => 'OK', 'data' => $final, 'incluidos' => $incluidos, 'retirados' => $retirados];

            return $final;
        });
        // Autorizado, mas o arquivo não foi trocado.
        if (!$gravou && $retorno['ok']) return ['ok' => false, 'code' => 'ENV_WRITE_FAILED'];
        $trocado = $retorno['ok'] ? $retorno['data'] : false;

        return $retorno;
        // A preservação do publicador é conferida acima, antes de gravar.
    }, []);
    if ($resultado['ok'] || $trocado === false) return $resultado;

    // O arquivo foi trocado e o banco não confirmou. Só volta se ninguém o mudou depois: a trava da instalação já foi solta.
    if (($resultado['confirmacao'] ?? '') === 'recusada') {
        $gravado = ambiente_env_mesclar($anterior, $trocado);
        if (ambiente_env_transformar($arquivo, static fn(string $atual): ?string => $atual === $gravado ? $anterior : null)) return $resultado;
    }
    error_log('AUTORIDADE-ADMINISTRATIVA: o .env foi trocado e o banco não confirmou; confira a configuração salva.');

    return ['ok' => false, 'code' => 'ENV_WRITE_FAILED', 'incerta' => true];
}

// ===== Inventário e auditoria

/**
 * Situação dos perfis que publicam ou administram, para revisão humana. Não corrige nada.
 *
 * Avisos: `inexistente`, `inativo`, `sem-conta`, `nao-administrativo` (publica sem administrar) e
 * `administrativo-fora` (administra, tem conta ativa e não publica).
 *
 * @return array<int,array{id:string,nome:string,language:string,publica:bool,administrativo:bool,contas:int,avisos:string[]}>
 */
function autoridade_inventario(): array
{
    $lista = autoridade_ids_validos(autoridade_lista_publicacao());
    $administrativos = autoridade_perfis_administrativos();
    if (!autoridade_administradores(false)) {
        $administrativos = array_map('strval', array_column(autoridade_linhas('SELECT DISTINCT id_usuarios_perfis FROM usuarios WHERE id_usuarios '
            . autoridade_sql_in(array_map('strval', autoridade_administradores(true)))), 'id_usuarios_perfis'));
    }
    $ids = array_values(array_unique(array_merge($lista, $administrativos)));
    $perfis = array_column(autoridade_linhas('SELECT id_usuarios_perfis, id, nome, language, status FROM usuarios_perfis WHERE id_usuarios_perfis '
        . autoridade_sql_in($ids)), null, 'id_usuarios_perfis');
    $contas = array_column(autoridade_linhas("SELECT id_usuarios_perfis, COUNT(*) AS total FROM usuarios WHERE status='A' AND id_usuarios_perfis "
        . autoridade_sql_in($ids) . ' GROUP BY id_usuarios_perfis'), 'total', 'id_usuarios_perfis');

    $saida = [];
    foreach ($ids as $id) {
        $perfil = $perfis[$id] ?? null;
        $publica = in_array($id, $lista, true);
        $administrativo = in_array($id, $administrativos, true);
        $total = (int)($contas[$id] ?? 0);
        $avisos = [];
        if ($perfil === null || $perfil['status'] === 'D') $avisos[] = 'inexistente';
        elseif ($perfil['status'] !== 'A') $avisos[] = 'inativo';
        elseif ($publica) {
            if (!$administrativo) $avisos[] = 'nao-administrativo';
            if ($total === 0) $avisos[] = 'sem-conta';
        } elseif ($total > 0) $avisos[] = 'administrativo-fora';
        $saida[] = [
            'id' => (string)$id, 'nome' => (string)(($perfil['nome'] ?? '') ?: ($perfil['id'] ?? '')), 'language' => (string)($perfil['language'] ?? ''),
            'publica' => $publica, 'administrativo' => $administrativo, 'contas' => $total, 'avisos' => $avisos,
        ];
    }

    return $saida;
}

/** Registra ação, operador e ids. Nunca nome, e-mail, valor do `.env` ou token. */
function autoridade_auditar(string $acao, array $campos): void
{
    // REQ-444: antes do log, que pode não estar disponível. Sem a biblioteca, só não grava.
    if (!function_exists('auditoria_registrar') && is_file(__DIR__ . '/auditoria.php')) require_once __DIR__ . '/auditoria.php';
    if (function_exists('auditoria_registrar')) auditoria_registrar($acao, $campos);

    if (!function_exists('log_disco') && function_exists('gestor_incluir_biblioteca')) gestor_incluir_biblioteca('log');
    if (!function_exists('log_disco')) return;

    $linha = 'autoridade-administrativa ' . preg_replace('/[^a-z-]/', '', $acao);
    foreach ($campos as $nome => $valor) {
        $valor = is_array($valor) ? implode(',', $valor) : (string)$valor;
        $linha .= ' ' . preg_replace('/[^a-z-]/', '', (string)$nome) . '=' . (preg_replace('/[^A-Za-z0-9_,-]/', '', $valor) ?: '-');
    }
    log_disco($linha, 'autoridade-administrativa');
}
