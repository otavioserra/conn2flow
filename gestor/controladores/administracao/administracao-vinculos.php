<?php
/**
 * REQ-376: inventário, concessão, revogação e modo da autorização administrativa, no servidor da instalação.
 *
 * É o que os comandos `c2f admin:*` executam, aqui ou por SSH. As regras são de `autoridade-administrativa.php`; este arquivo só
 * lê os argumentos, confere a instalação e mostra o resultado.
 *
 * Uso: php controladores/administracao/administracao-vinculos.php --dominio=HOST --acao=ACAO [opções] [--json]
 *   inventario  [--dias=7] [--com-nomes]
 *   conceder    --usuario=N --motivo=TEXTO --confirmar
 *   revogar     --usuario=N --motivo=TEXTO --confirmar [--ultimo]
 *   modo        [--modo=observacao|bloqueio] [--motivo=TEXTO] [--somente=N,N] [--confirmar]
 *   relacrar    --confirmar (segredo anterior na entrada padrão)
 *   recuperar-2fa --usuario=N --motivo=TEXTO --confirmar [--revogar-pats]
 *
 * `--motivo-b64` é o motivo em base64, para atravessar shell e SSH sem perda.
 *
 * Saída: 0 feito, 1 recusado por regra, 2 uso errado, 3 indisponível.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

ini_set('display_errors', 'stderr');

const ADMIN_CLI_OPCOES = [
    'inventario' => ['dias', 'com-nomes'],
    'conceder' => ['usuario', 'motivo', 'motivo-b64', 'confirmar'],
    'revogar' => ['usuario', 'motivo', 'motivo-b64', 'confirmar', 'ultimo'],
    'modo' => ['modo', 'motivo', 'motivo-b64', 'somente', 'confirmar'],
    'relacrar' => ['confirmar'],
    'recuperar-2fa' => ['usuario', 'motivo', 'motivo-b64', 'confirmar', 'revogar-pats'],
];
const ADMIN_CLI_CHAVES = ['confirmar', 'ultimo', 'com-nomes', 'json', 'revogar-pats'];

const ADMIN_CLI_USO_ERRADO = ['USO', 'DOMINIO_INVALIDO', 'CONFIRMACAO_NECESSARIA', 'MOTIVO_OBRIGATORIO', 'MODO_INVALIDO'];
const ADMIN_CLI_INDISPONIVEL = ['AUTORIDADE_OCUPADA', 'AUTORIDADE_INDISPONIVEL', 'ENV_WRITE_FAILED', 'SEGREDO_AUSENTE', 'SO_SERVIDOR'];

const ADMIN_CLI_MENSAGENS = [
    'OK' => 'Feito.',
    'CONFIRMACAO_NECESSARIA' => 'Nada foi gravado. Confira os dados e repita com --confirmar.',
    'DOMINIO_INVALIDO' => 'Não há configuração (.env) deste domínio nesta instalação.',
    'MOTIVO_OBRIGATORIO' => 'Informe --motivo com 10 a 255 caracteres, em uma linha.',
    'MODO_INVALIDO' => 'Use observacao ou bloqueio. --somente só vale com bloqueio.',
    'REGISTRO_INEXISTENTE' => 'Esta conta não existe.',
    'CONTA_INEXISTENTE' => 'O escopo tem de listar ao menos uma conta, e todas precisam existir.',
    'CONTA_INELEGIVEL' => 'A conta precisa ser própria, ativa e ter perfil administrativo. O vínculo não muda o perfil.',
    'CONTA_SEM_ADMINISTRACAO' => 'A conta não administra esta instalação. A recuperação é só para administradores.',
    'SEM_FATOR' => 'A conta não tem segundo fator ativo. Nada a recuperar. Com --revogar-pats, as chaves de API ativas ainda podem ser revogadas.',
    'VINCULO_EXISTENTE' => 'A conta já tem vínculo válido.',
    'VINCULO_INEXISTENTE' => 'A conta não tem vínculo em vigor.',
    'ULTIMO_ADMINISTRADOR' => 'É o último administrador com vínculo. Conceda a outra conta antes.',
    'ULTIMO_PUBLICADOR' => 'É a última conta que publica pela API.',
    'SEM_ADMINISTRADOR_UTILIZAVEL' => 'Nenhum administrador com vínculo consegue entrar hoje. O modo não mudou.',
    'AUTOACAO' => 'Ninguém concede nem revoga o próprio vínculo.',
    'AUTORIDADE_OCUPADA' => 'Outra mudança administrativa está em curso. Tente de novo.',
    'AUTORIDADE_INDISPONIVEL' => 'Não foi possível conferir contas e vínculos. Nada mudou.',
    'ENV_WRITE_FAILED' => 'O .env não pôde ser gravado. Rode como o dono do arquivo.',
    'SEGREDO_AUSENTE' => 'Falta o segredo do servidor (USUARIO_HASH_PASSWORD) ou o segredo anterior.',
];

const ADMIN_CLI_AVISO_AMBIENTE = 'Variável com o mesmo nome definida no ambiente do servidor web prevalece sobre o .env, e daqui ela não é vista.';

/** Uma resposta por execução. `$linhas` é a versão para leitura; com `--json` sai só o JSON, em uma linha. */
function admin_cli_responder(array $dados, array $linhas = []): never
{
    global $adminCli;

    $code = (string)$dados['code'];
    $dados = ['ok' => $code === 'OK', 'code' => $code, 'acao' => $adminCli['acao'] ?? '', 'dominio' => $adminCli['dominio'] ?? ''] + $dados;
    $mensagem = $dados['mensagem'] ?? ADMIN_CLI_MENSAGENS[$code] ?? 'Recusado.';
    if (!empty($adminCli['json'])) {
        echo json_encode(['mensagem' => $mensagem] + $dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), PHP_EOL;
    } else {
        foreach ($linhas as $linha) echo $linha, PHP_EOL;
        foreach ($dados['avisos'] ?? [] as $aviso) echo 'AVISO: ', $aviso, PHP_EOL;
        echo $code === 'OK' ? $mensagem : $code . ': ' . $mensagem, PHP_EOL;
    }
    exit($code === 'OK' ? 0 : (in_array($code, ADMIN_CLI_USO_ERRADO, true) ? 2 : (in_array($code, ADMIN_CLI_INDISPONIVEL, true) ? 3 : 1)));
}

function admin_cli_uso(string $mensagem): never
{
    admin_cli_responder(['code' => 'USO', 'mensagem' => $mensagem]);
}

/** @return array<string,string|true> Opções conferidas contra as que a ação aceita. */
function admin_cli_argumentos(array $argv): array
{
    global $adminCli;

    $opcoes = [];
    foreach (array_slice($argv, 1) as $argumento) {
        if (!preg_match('/^--([a-z0-9-]+)(?:=(.*))?$/sD', $argumento, $partes)) admin_cli_uso('Argumento desconhecido. Use --opcao=valor.');
        if (isset($opcoes[$partes[1]])) admin_cli_uso('Opção repetida: --' . $partes[1]);
        $opcoes[$partes[1]] = $partes[2] ?? true;
    }
    $adminCli['json'] = isset($opcoes['json']);
    $acao = $opcoes['acao'] ?? '';
    if (!is_string($acao) || !isset(ADMIN_CLI_OPCOES[$acao])) admin_cli_uso('Informe --acao=' . implode('|', array_keys(ADMIN_CLI_OPCOES)));
    $adminCli['acao'] = $acao;
    foreach ($opcoes as $nome => $valor) {
        if (!in_array($nome, [...ADMIN_CLI_OPCOES[$acao], 'acao', 'dominio', 'json'], true)) admin_cli_uso("A opção --$nome não vale para esta ação.");
        if (in_array($nome, ADMIN_CLI_CHAVES, true) !== ($valor === true) && $nome !== 'somente') {
            admin_cli_uso($valor === true ? "A opção --$nome precisa de valor." : "A opção --$nome não recebe valor.");
        }
    }
    if (isset($opcoes['motivo'], $opcoes['motivo-b64'])) admin_cli_uso('Use só uma forma do motivo.');
    if (isset($opcoes['motivo-b64'])) {
        $motivo = base64_decode((string)$opcoes['motivo-b64'], true);
        if ($motivo === false) admin_cli_uso('Motivo em base64 inválido.');
        $opcoes['motivo'] = $motivo;
    }

    return $opcoes;
}

/** Só devolve se a configuração carregada for a do domínio pedido: o `config.php` cai em outra pasta quando não acha a dele. */
function admin_cli_dominio(array $opcoes, string $raiz): string
{
    global $adminCli;

    $dominio = $opcoes['dominio'] ?? '';
    if (!is_string($dominio) || $dominio === '') admin_cli_uso('Informe --dominio com o domínio da instalação.');
    if (!preg_match('/^[a-z0-9](?:[a-z0-9.-]{0,251}[a-z0-9])?$/iD', $dominio) || str_contains($dominio, '..')) admin_cli_responder(['code' => 'DOMINIO_INVALIDO']);
    $adminCli['dominio'] = $dominio;
    if (!is_file($raiz . 'autenticacoes/' . $dominio . '/.env')) admin_cli_responder(['code' => 'DOMINIO_INVALIDO']);

    return $dominio;
}

/** Contas => nome, para `--com-nomes`. Há quem use o e-mail como nome: esse não sai. */
function admin_cli_nomes(array $contas): array
{
    $nomes = [];
    foreach (autoridade_linhas('SELECT id_usuarios, nome FROM usuarios WHERE id_usuarios ' . autoridade_sql_in($contas)) as $linha) {
        $nomes[(int)$linha['id_usuarios']] = str_contains((string)$linha['nome'], '@') ? '(oculto)' : (string)$linha['nome'];
    }

    return $nomes;
}

/** Módulos e operações `S` de cada perfil, como estão gravados. @return array<string,array{modulos:string[],operacoes:string[]}> */
function admin_cli_perfis_s(): array
{
    $perfis = [];
    foreach (autoridade_linhas('SELECT DISTINCT perfil, modulo FROM usuarios_perfis_modulos WHERE modulo ' . admin_modulos_s_sql() . ' ORDER BY perfil, modulo') as $linha) {
        $perfis[(string)$linha['perfil']]['modulos'][] = (string)$linha['modulo'];
    }
    $operacoes = array_values(array_unique(array_merge(ADMIN_OPERACOES_S, autoridade_itens_sensiveis()['operacoes'])));
    foreach (autoridade_linhas('SELECT DISTINCT perfil, operacao FROM usuarios_perfis_modulos_operacoes WHERE operacao ' . autoridade_sql_in($operacoes)
        . ' OR operacao IN (SELECT id FROM modulos_operacoes WHERE modulo_id ' . admin_modulos_s_sql() . ') ORDER BY perfil, operacao') as $linha) {
        $perfis[(string)$linha['perfil']]['operacoes'][] = (string)$linha['operacao'];
    }

    return array_map(static fn(array $itens) => $itens + ['modulos' => [], 'operacoes' => []], $perfis);
}

/**
 * Módulos cadastrados ou com código sem classe: fora do mapa do Core, fora da lista `S` em vigor e sem `C` declarado. Valem como `C`.
 *
 * O projeto declara `"classe_administrativa": "C"` no manifesto do módulo. `S` declarado não basta: só conta se o filtro
 * `itens-sensiveis` o entregar, porque é ele que protege. Qualquer outro valor também não conta.
 *
 * `S` declarado e sem efeito aparece mesmo que o Core já tenha classe para o módulo: o projeto acha que ele está protegido.
 *
 * @return string[]
 */
function admin_cli_sem_classe(string $raiz): array
{
    $ids = array_column(autoridade_linhas("SELECT DISTINCT id FROM modulos WHERE status!='D'"), 'id');
    $declarados = $pedemS = [];
    foreach (glob($raiz . 'modulos/*/*.json') ?: [] as $manifesto) {
        $id = basename($manifesto, '.json');
        if ($id !== basename(dirname($manifesto))) continue;
        $ids[] = $id;
        $dados = json_decode((string)file_get_contents($manifesto), true);
        $classe = is_array($dados) ? $dados['classe_administrativa'] ?? null : null;
        if ($classe === 'C') $declarados[] = $id;
        if ($classe === 'S') $pedemS[] = $id;
    }
    $ids = array_diff(array_map('strval', $ids), array_keys(ADMIN_CLASSES), admin_modulos_s(), $declarados);
    $ids = array_unique(array_merge($ids, array_diff($pedemS, admin_modulos_s())));
    sort($ids);

    return $ids;
}

/** PATs ativos com escopo de publicação, inclusive os antigos, sem versão de escopo. `publica` é o que vale hoje para o perfil. */
function admin_cli_pats(array $env): array
{
    if (!usuario_api_tokens_disponivel()) return [];
    $perfis = usuario_api_perfis_privilegiados($env[AUTORIDADE_ENV_LISTA] ?? '1');
    $pats = [];
    foreach (autoridade_linhas("SELECT t.*, u.id_usuarios_perfis AS id_usuarios_perfis, u.status AS conta_status FROM usuarios_api_tokens t LEFT JOIN usuarios u"
        . " ON u.id_usuarios=t.id_usuarios WHERE t.status='A' ORDER BY t.id_usuarios_api_tokens") as $pat) {
        if (!empty($pat['expiracao']) && strtotime((string)$pat['expiracao']) < time()) continue;
        $escopos = json_decode((string)($pat['escopos'] ?? '[]'), true);
        $auth = ['id_usuarios' => (int)$pat['id_usuarios'], 'id_usuarios_perfis' => (string)$pat['id_usuarios_perfis'], 'api_token' => true,
            'api_token_id' => (int)$pat['id_usuarios_api_tokens'], 'escopos_versao' => (int)($pat['escopos_versao'] ?? 0),
            'scope' => is_array($escopos) ? implode(' ', array_filter($escopos, 'is_string')) : ''];
        if (!in_array('deploy', usuario_api_escopos_efetivos($auth), true)) continue;
        $pats[] = ['pat' => $auth['api_token_id'], 'conta' => $auth['id_usuarios'], 'legado' => $auth['escopos_versao'] < USUARIO_API_ESCOPOS_VERSAO,
            'publica' => $pat['conta_status'] === 'A' && usuario_api_rota_privilegiada_autorizada($auth, $perfis, $env[AUTORIDADE_ENV_CORTES] ?? ''),
            'vinculo' => admin_vinculo_ler($auth['id_usuarios'], $env)];
    }

    return $pats;
}

/** Recusas contadas por `admin_recusa_contar()`: as que haveria em bloqueio e as que houve. */
function admin_cli_recusas(int $dias): array
{
    if (!gestor_schema_tabela_existe('api_rate_limits')) return [];
    $recusas = [];
    foreach (autoridade_linhas("SELECT route, subject, SUM(request_count) AS total FROM api_rate_limits WHERE (route LIKE 'OBS:%' OR route LIKE 'REC:%') AND window_start>="
        . ((intdiv(time(), 86400) - $dias + 1) * 86400) . ' GROUP BY route, subject ORDER BY route, subject') as $linha) {
        $partes = explode(':', (string)$linha['route']);
        if (count($partes) !== 4) continue;
        $recusas[$linha['route']] ??= ['tipo' => $partes[0] === 'REC' ? 'recusada' : 'observada', 'canal' => $partes[1], 'modulo' => $partes[2],
            'motivo' => $partes[3], 'total' => 0, 'contas' => []];
        $recusas[$linha['route']]['total'] += (int)$linha['total'];
        $recusas[$linha['route']]['contas'][] = (int)substr((string)$linha['subject'], strlen('conta:'));
    }

    return array_values($recusas);
}

/**
 * Vínculos em vigor que pedem revisão. Restaurar o banco devolve a numeração das contas mas não apaga a tabela de vínculos: um
 * vínculo mais antigo que a conta pode ter sido de outra pessoa.
 */
function admin_cli_vinculos_a_rever(array $env): array
{
    global $_BANCO;

    $criada = ($_BANCO['tipo'] ?? '') === 'sqlite' ? 'u.data_criacao' : 'UNIX_TIMESTAMP(u.data_criacao)';
    $rever = [];
    foreach (autoridade_linhas("SELECT v.*, u.id_usuarios AS conta, u.status AS conta_status, $criada AS conta_criada FROM " . ADMIN_TABELA
        . ' v LEFT JOIN usuarios u ON u.id_usuarios=v.id_usuarios WHERE v.vigente=1 ORDER BY v.id_usuarios_administracao') as $linha) {
        $criadaEm = is_numeric($linha['conta_criada']) ? (int)$linha['conta_criada'] : (int)strtotime((string)$linha['conta_criada']);
        $problemas = array_keys(array_filter([
            'conta-inexistente' => $linha['conta'] === null || $linha['conta_status'] === 'D',
            'conta-inativa' => $linha['conta_status'] === 'I',
            'outra-instalacao' => $linha['instalacao_id'] !== admin_instalacao_id($env),
            'lacre-invalido' => !admin_lacre_confere($linha, admin_segredo()),
            'anterior-a-conta' => $criadaEm > (int)$linha['criado_em'] + 60,
        ]));
        if ($problemas) $rever[] = ['conta' => (int)$linha['id_usuarios'], 'uid' => (string)$linha['uid'], 'problemas' => $problemas];
    }

    return $rever;
}

/** Administradores com vínculo que conseguem entrar hoje: sem nenhum, o bloqueio não liga. `null` quando não dá para saber. */
function admin_cli_utilizaveis(array $env): ?array
{
    foreach (['oauth', '2fa', 'comunicacao', 'ambiente-entrada'] as $biblioteca) require_once dirname(__DIR__, 2) . '/bibliotecas/' . $biblioteca . '.php';
    $contas = admin_environment_entrada_contas(autoridade_administradores_vinculados());

    return $contas === null ? null : array_map('intval', array_keys(admin_environment_entrada_quem($contas, $env)));
}

/** Política do segundo fator para administradores, em disco (REQ-377). */
function admin_cli_politica(array $env): array
{
    $ligada = two_factor_politica_admin($env);

    return ['ligada' => $ligada, 'descricao' => ADMIN_ENV_2FA . ($ligada ? ' ligada' : ' desligada')];
}

/** Modo em disco, com o texto que nunca deixa um bloqueio parcial passar por proteção. */
function admin_cli_modo(array $env): array
{
    $modo = admin_modo($env);
    $contas = $modo === 'bloqueio' ? admin_modo_contas($env) : null;
    $valor = strtolower(trim((string)($env[ADMIN_ENV_MODO] ?? '')));

    return ['modo' => $modo, 'parcial' => $contas !== null, 'contas' => $contas ?? [], 'valor_desconhecido' => !in_array($valor, ['', 'observacao', 'bloqueio'], true),
        'descricao' => $contas === null ? $modo : 'bloqueio parcial, só nas contas ' . implode(', ', $contas)];
}

/** @return string[] Avisos comuns de quem lê ou muda o modo. */
function admin_cli_avisos(array $modo): array
{
    $avisos = [ADMIN_CLI_AVISO_AMBIENTE];
    if ($modo['parcial']) $avisos[] = 'Bloqueio parcial é recurso de prova: as demais contas seguem como em observacao. A instalação não está protegida.';
    if ($modo['valor_desconhecido']) $avisos[] = ADMIN_ENV_MODO . ' tem valor desconhecido no .env e vale como bloqueio.';

    return $avisos;
}

function admin_cli_inventario(array $opcoes, string $raiz): never
{
    $dias = (string)($opcoes['dias'] ?? '7');
    if (!preg_match('/^[1-9][0-9]{0,2}$/D', $dias)) admin_cli_uso('Use --dias de 1 a 999.');

    $env = autoridade_env();
    $modo = admin_cli_modo($env);
    $temTabela = gestor_schema_tabela_existe(ADMIN_TABELA);
    $contas = [];
    require_once $raiz . 'bibliotecas/ambiente-entrada.php';
    $situacoes = autoridade_vinculos_situacao();
    // `null` em tudo quando uma conta não pôde ser lida: o inventário não inventa a situação das outras.
    $fatores = admin_environment_entrada_contas(array_keys($situacoes));
    foreach ($situacoes as $id => $conta) {
        $ativo = $conta['vinculo'] === 'ativo';
        $contas[] = ['conta' => $id, 'perfil' => $conta['perfil'], 'vinculo' => $conta['vinculo'], 'em_bloqueio' => $ativo ? 'mantem' : 'perde',
            'agora' => !admin_bloqueia($id, $env) ? 'como-hoje' : ($ativo ? 'acessa' : 'bloqueada'),
            'fator' => $fatores === null ? null : ($fatores[$id]['fator'] ?: 'nenhum'), 'codigos' => $fatores[$id]['codigos'] ?? null,
            'senha_local' => $fatores[$id]['senha'] ?? null];
    }

    $perfisS = admin_cli_perfis_s();
    $total = array_column(autoridade_linhas("SELECT p.id AS perfil, COUNT(*) AS total FROM usuarios u JOIN usuarios_perfis p ON p.id_usuarios_perfis=u.id_usuarios_perfis"
        . " WHERE u.status='A' GROUP BY p.id"), 'total', 'perfil');
    $perfis = [];
    foreach ($perfisS as $perfil => $itens) $perfis[] = ['perfil' => (string)$perfil, 'contas' => (int)($total[$perfil] ?? 0)] + $itens;

    $membros = [];
    foreach (autoridade_linhas("SELECT u.id_usuarios AS id_usuarios, u.id_usuarios_pai AS id_usuarios_pai, p.id AS perfil FROM usuarios u JOIN usuarios_perfis p"
        . " ON p.id_usuarios_perfis=u.id_usuarios_perfis WHERE u.status='A' AND p.status='A' AND (u.id_usuarios_pai>0 OR u.id_hosts>0) ORDER BY u.id_usuarios") as $linha) {
        if (isset($perfisS[(string)$linha['perfil']])) $membros[] = ['conta' => (int)$linha['id_usuarios'], 'titular' => (int)$linha['id_usuarios_pai']] + $perfisS[(string)$linha['perfil']];
    }

    $politica = admin_cli_politica($env);
    $dados = ['code' => 'OK', 'modo' => $modo, 'segundo_fator' => $politica, 'instalacao_id' => admin_instalacao_id($env), 'tabela' => $temTabela,
        'contas' => $contas, 'utilizaveis' => $temTabela ? admin_cli_utilizaveis($env) : null, 'perfis' => $perfis, 'membros' => $membros, 'pats' => admin_cli_pats($env),
        'modulos_sem_classe' => admin_cli_sem_classe($raiz), 'dias' => (int)$dias, 'recusas' => admin_cli_recusas((int)$dias),
        'vinculos_a_rever' => $temTabela ? admin_cli_vinculos_a_rever($env) : [], 'avisos' => admin_cli_avisos($modo)];
    if (!$temTabela) $dados['avisos'][] = 'A tabela de vínculos ainda não existe: atualize o banco antes de conceder.';
    if ($dados['instalacao_id'] === '') $dados['avisos'][] = ADMIN_ENV_INSTALACAO . ' ausente ou inválido no .env: a primeira concessão o cria.';
    $semApp = $fatores === null ? [] : array_keys(array_filter($fatores, static fn($f) => $f['fator'] !== 'app'));
    $semSenha = $fatores === null ? [] : array_keys(array_filter($fatores, static fn($f) => !$f['senha']));
    if ($fatores === null) $dados['avisos'][] = 'O segundo fator das contas não pôde ser lido.';
    if ($semApp) $dados['avisos'][] = 'Sem aplicativo de autenticação: contas ' . implode(', ', $semApp) . '. Com a política ligada, só configuram o aplicativo ao entrar.';
    if ($semSenha) $dados['avisos'][] = 'Sem senha local: contas ' . implode(', ', $semSenha) . '. Com a política ligada, precisam criar a senha pela recuperação de acesso.';
    if (admin_segredo() === '') $dados['avisos'][] = 'Falta o segredo do servidor (USUARIO_HASH_PASSWORD): nenhum vínculo vale.';
    if (isset($opcoes['com-nomes'])) $dados['nomes'] = admin_cli_nomes(array_merge(array_column($contas, 'conta'), array_column($membros, 'conta')));

    $nome = static fn(int $id) => 'conta ' . $id . (isset($dados['nomes'][$id]) ? ' (' . $dados['nomes'][$id] . ')' : '');
    $itens = static fn(array $s) => implode(', ', array_merge($s['modulos'], $s['operacoes']));
    $linhas = ['Modo: ' . $modo['descricao'], 'Segundo fator dos administradores: ' . $politica['descricao'], 'Instalação: ' . ($dados['instalacao_id'] ?: 'sem identificador'), ''];
    $secao = static function (string $titulo, array $registros, callable $formato) use (&$linhas): void {
        $linhas[] = $titulo . ': ' . count($registros);
        foreach ($registros as $registro) $linhas[] = '  ' . $formato($registro);
    };
    $secao('Contas com perfil administrativo', $contas, static fn($c) => $nome($c['conta']) . ' | ' . $c['perfil'] . ' | vínculo ' . $c['vinculo'] . ' | agora: ' . $c['agora']
        . ' | em bloqueio total: ' . ($c['em_bloqueio'] === 'mantem' ? 'mantém' : 'perde') . ' | segundo fator: '
        . ($c['fator'] === null ? 'não conferido' : $c['fator'] . ', ' . $c['codigos'] . ' código(s)' . ($c['senha_local'] ? '' : ', sem senha local')));
    $linhas[] = 'Administradores vinculados que conseguem entrar: ' . ($dados['utilizaveis'] === null ? 'não conferido' : (implode(', ', $dados['utilizaveis']) ?: 'nenhum; o bloqueio não liga'));
    $secao('Perfis com itens de sistema', $perfis, static fn($p) => $p['perfil'] . ' | contas ativas ' . $p['contas'] . ' | ' . $itens($p));
    $secao('Membros de equipe com itens de sistema', $membros, static fn($m) => $nome($m['conta']) . ' | titular ' . $m['titular'] . ' | ' . $itens($m));
    $secao('PATs com escopo de publicação', $dados['pats'], static fn($p) => 'PAT ' . $p['pat'] . ' | conta ' . $p['conta'] . ($p['legado'] ? ' | legado' : '')
        . ' | ' . ($p['publica'] ? 'publica' : 'não publica') . ' | vínculo ' . $p['vinculo']);
    $secao('Módulos sem classe (valem como conteúdo)', $dados['modulos_sem_classe'], static fn($m) => $m);
    $secao('Recusas em ' . $dias . ' dia(s)', $dados['recusas'], static fn($r) => $r['tipo'] . ' | ' . $r['canal'] . ' | ' . $r['modulo'] . ' | ' . $r['motivo'] . ' | ' . $r['total']
        . ' vez(es) | contas ' . implode(', ', $r['contas']));
    $secao('Vínculos a rever', $dados['vinculos_a_rever'], static fn($v) => 'conta ' . $v['conta'] . ' | ' . implode(', ', $v['problemas']));
    $linhas[] = '';
    admin_cli_responder(['mensagem' => 'Inventário concluído; nada foi gravado.'] + $dados, $linhas);
}

function admin_cli_vinculo(string $acao, array $opcoes): never
{
    $usuario = (string)($opcoes['usuario'] ?? '');
    if (!preg_match('/^[1-9][0-9]{0,9}$/D', $usuario)) admin_cli_uso('Informe --usuario com o número da conta.');
    $id = (int)$usuario;
    $motivo = (string)($opcoes['motivo'] ?? '');
    if (!admin_motivo_valido($motivo)) admin_cli_responder(['code' => 'MOTIVO_OBRIGATORIO', 'conta' => $id]);

    $conta = autoridade_conta_alvo($id);
    $atual = ['conta' => $id, 'perfil' => $conta['perfil'] ?? null, 'situacao' => $conta['status'] ?? 'inexistente', 'vinculo' => admin_vinculo_ler($id, autoridade_env())];
    $linhas = ['Conta ' . $id . ' | perfil ' . ($atual['perfil'] ?? '-') . ' | situação ' . $atual['situacao'] . ' | vínculo ' . $atual['vinculo']];
    if (!isset($opcoes['confirmar'])) admin_cli_responder(['code' => 'CONFIRMACAO_NECESSARIA'] + $atual, $linhas);

    $retorno = $acao === 'conceder' ? autoridade_vinculo_conceder($id, $motivo) : autoridade_vinculo_revogar($id, $motivo, 0, isset($opcoes['ultimo']));
    $dados = ['code' => $retorno['code'], 'conta' => $id, 'uid' => $retorno['uid'] ?? null];
    if ($acao === 'conceder') {
        $dados['instalacao_criada'] = !empty($retorno['instalacao_criada']);
        if ($dados['instalacao_criada']) {
            $dados['avisos'] = [ADMIN_ENV_INSTALACAO . ' foi criado no .env. Faça backup dele e, em um clone desta instalação, troque o valor.', ADMIN_CLI_AVISO_AMBIENTE];
        }
    }
    if ($retorno['ok']) $dados['mensagem'] = $acao === 'conceder' ? 'Vínculo concedido.' : 'Vínculo revogado; sessões e chaves de publicação da conta encerradas.';
    admin_cli_responder($dados, $linhas);
}

/** REQ-377: retira o segundo fator de quem perdeu o aplicativo e os códigos. Sem `--confirmar`, só mostra a conta. */
function admin_cli_recuperar_2fa(array $opcoes): never
{
    $usuario = (string)($opcoes['usuario'] ?? '');
    if (!preg_match('/^[1-9][0-9]{0,9}$/D', $usuario)) admin_cli_uso('Informe --usuario com o número da conta.');
    $id = (int)$usuario;
    $motivo = (string)($opcoes['motivo'] ?? '');
    if (!admin_motivo_valido($motivo)) admin_cli_responder(['code' => 'MOTIVO_OBRIGATORIO', 'conta' => $id]);

    $env = autoridade_env();
    $politica = admin_cli_politica($env);
    $conta = autoridade_conta_alvo($id);
    $antes = autoridade_segundo_fator_ler($id);
    $atual = ['conta' => $id, 'perfil' => $conta['perfil'] ?? null, 'situacao' => $conta['status'] ?? 'inexistente', 'vinculo' => admin_vinculo_ler($id, $env),
        'fator' => $antes['fator'], 'codigos' => $antes['codigos'], 'pats' => $antes['pats'], 'segundo_fator' => $politica];
    $linhas = ['Conta ' . $id . ' | perfil ' . ($atual['perfil'] ?? '-') . ' | situação ' . $atual['situacao'] . ' | vínculo ' . $atual['vinculo']
        . ' | segundo fator: ' . $atual['fator'] . ', ' . $atual['codigos'] . ' código(s) | chaves de API ativas: ' . $atual['pats']];
    if (!isset($opcoes['confirmar'])) admin_cli_responder(['code' => 'CONFIRMACAO_NECESSARIA'] + $atual, $linhas);

    $retorno = autoridade_segundo_fator_recuperar($id, $motivo, isset($opcoes['revogar-pats']));
    if (!$retorno['ok']) admin_cli_responder(['code' => $retorno['code'], 'conta' => $id], $linhas);
    if (!empty($retorno['so_pats'])) {
        admin_cli_responder(['code' => 'OK', 'conta' => $id, 'pats' => 0, 'pats_revogados' => $retorno['pats_revogados'], 'aviso_enviado' => false, 'segundo_fator' => $politica,
            'mensagem' => 'A conta já estava sem segundo fator. Só as chaves de API foram revogadas; as sessões não mudaram.',
            'avisos' => ['Nenhum e-mail foi enviado. Avise a pessoa por outro meio.']], $linhas);
    }
    $avisos = [$politica['ligada'] ? 'Na próxima entrada a conta terá de configurar o aplicativo de novo, com a senha dela.'
        : ADMIN_ENV_2FA . ' está desligada: a conta fica só com a senha até configurar o aplicativo.'];
    if ($retorno['pats']) $avisos[] = $retorno['pats'] . ' chave(s) de API da conta continuam valendo. Se houver suspeita de invasão, revogue-as no perfil ou rode este comando de novo com --revogar-pats.';
    if (!$retorno['aviso']) $avisos[] = 'O e-mail de aviso não foi enviado. Avise a pessoa por outro meio.';
    admin_cli_responder(['code' => 'OK', 'conta' => $id, 'pats' => $retorno['pats'], 'pats_revogados' => $retorno['pats_revogados'], 'aviso_enviado' => $retorno['aviso'],
        'segundo_fator' => $politica, 'mensagem' => 'Segundo fator retirado; sessões e acessos do app da conta encerrados. Senha, perfil e vínculo não mudaram.', 'avisos' => $avisos], $linhas);
}

function admin_cli_modo_acao(array $opcoes): never
{
    if (!isset($opcoes['modo'])) {
        if (isset($opcoes['somente']) || isset($opcoes['motivo'])) admin_cli_uso('Informe o modo: observacao ou bloqueio.');
        $modo = admin_cli_modo(autoridade_env());
        admin_cli_responder(['code' => 'OK', 'modo' => $modo, 'mensagem' => 'Modo em vigor: ' . $modo['descricao'] . '.', 'avisos' => admin_cli_avisos($modo)]);
    }
    $somente = null;
    if (isset($opcoes['somente'])) {
        $lista = $opcoes['somente'] === true ? '' : (string)$opcoes['somente'];
        if ($lista !== '' && !preg_match('/^[1-9][0-9]{0,9}(,[1-9][0-9]{0,9})*$/D', $lista)) admin_cli_uso('Use --somente=NUMERO,NUMERO.');
        // Vazia segue vazia: a biblioteca recusa, em vez de valer para todos.
        $somente = $lista === '' ? [] : array_map('intval', explode(',', $lista));
    }
    $pedido = (string)$opcoes['modo'];
    // Voltar nunca espera confirmação.
    $simular = $pedido === 'bloqueio' && !isset($opcoes['confirmar']);
    $retorno = autoridade_modo_gravar($pedido, (string)($opcoes['motivo'] ?? ''), $somente, $simular);
    if (!$retorno['ok']) admin_cli_responder(['code' => $retorno['code']]);

    $contas = $retorno['contas'];
    $descricao = $contas ? 'bloqueio parcial, só nas contas ' . implode(', ', $contas) : $pedido;
    $modo = ['modo' => $pedido, 'parcial' => $contas !== [], 'contas' => $contas, 'valor_desconhecido' => false, 'descricao' => $descricao];
    $linhas = [];
    if ($pedido === 'bloqueio') {
        $linhas = ['Pedido: ' . $descricao, 'Administradores que conseguem entrar: ' . implode(', ', $retorno['utilizaveis']),
            'Contas de perfil administrativo que perdem o acesso: ' . (implode(', ', $retorno['perdem']) ?: 'nenhuma')];
    }
    $dados = ['modo' => $modo, 'perdem' => $retorno['perdem'], 'utilizaveis' => $retorno['utilizaveis'] ?? null, 'avisos' => admin_cli_avisos($modo)];
    if ($simular) admin_cli_responder(['code' => 'CONFIRMACAO_NECESSARIA'] + $dados, $linhas);
    admin_cli_responder(['code' => 'OK', 'mensagem' => 'Modo gravado: ' . $descricao . '. Vale já na próxima requisição.'] + $dados, $linhas);
}

function admin_cli_relacrar(array $opcoes): never
{
    if (!isset($opcoes['confirmar'])) admin_cli_responder(['code' => 'CONFIRMACAO_NECESSARIA']);
    $segredo = rtrim((string)fgets(STDIN), "\r\n");
    if ($segredo === '') admin_cli_uso('Envie o segredo anterior pela entrada padrão, em uma linha.');
    $retorno = autoridade_vinculo_relacrar($segredo);
    $dados = ['code' => $retorno['code'], 'relacrados' => $retorno['relacrados'] ?? 0, 'recusados' => $retorno['recusados'] ?? 0];
    if ($retorno['ok']) {
        $dados['mensagem'] = $dados['relacrados'] . ' vínculo(s) relacrado(s).';
        if ($dados['recusados']) $dados['avisos'] = [$dados['recusados'] . ' vínculo(s) não conferiam com o segredo anterior e continuam sem valer. Conceda de novo, se for o caso.'];
    }
    admin_cli_responder($dados);
}

global $_GESTOR, $_CONFIG, $_BANCO, $_INDEX;
$adminCli = [];
$adminCliOpcoes = admin_cli_argumentos($argv);
$adminCliRaiz = str_replace('\\', '/', dirname(__DIR__, 2)) . '/';
$_SERVER['SERVER_NAME'] = admin_cli_dominio($adminCliOpcoes, $adminCliRaiz);

try {
    require_once $adminCliRaiz . 'config.php';
    if (realpath((string)$_GESTOR['AUTH_PATH_SERVER']) !== realpath($adminCliRaiz . 'autenticacoes/' . $adminCli['dominio'])) admin_cli_responder(['code' => 'DOMINIO_INVALIDO']);
    require_once $adminCliRaiz . 'bibliotecas/autoridade-administrativa.php';
    match ($adminCli['acao']) {
        'inventario' => admin_cli_inventario($adminCliOpcoes, $adminCliRaiz),
        'conceder', 'revogar' => admin_cli_vinculo($adminCli['acao'], $adminCliOpcoes),
        'modo' => admin_cli_modo_acao($adminCliOpcoes),
        'relacrar' => admin_cli_relacrar($adminCliOpcoes),
        'recuperar-2fa' => admin_cli_recuperar_2fa($adminCliOpcoes),
    };
} catch (Throwable $erro) {
    // Só a classe: a mensagem de um erro de banco ou de `.env` pode trazer dado da instalação.
    error_log('ADMINISTRACAO: linha de comando interrompida (' . get_class($erro) . ')');
    admin_cli_responder(['code' => 'AUTORIDADE_INDISPONIVEL']);
}
