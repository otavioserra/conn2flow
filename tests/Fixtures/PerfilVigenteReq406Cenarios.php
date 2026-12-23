<?php
/**
 * REQ-406 — `gestor_permissao_modulo()`, `gestor_acesso()`, `gestor_usuario()` e o canal distribuído, REAIS, sobre
 * SQLite em memória. Só a E/S do banco é simulada. Imprime `caso => resultado` em JSON.
 *
 * Cobre o que o HTTP não alcança: host legado (as tabelas não têm migração no Core), equipe, operador delegado,
 * conta sem perfil e filtros do projeto.
 */
$raiz = dirname(__DIR__, 2) . '/gestor/';
$_GESTOR = ['linguagem-codigo' => 'pt-br'];
$_BANCO = ['tipo' => 'sqlite'];
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$consultas = [];

final class Req406Resultado { public int $pos = 0; public function __construct(public array $linhas, public array $colunas) {} }
function banco_escape_field($v) { return str_replace("'", "''", (string)$v); }
function banco_query($sql) {
    $GLOBALS['consultas'][] = $sql;
    $stmt = $GLOBALS['pdo']->query($sql);
    $colunas = [];
    for ($i = 0; $i < $stmt->columnCount(); $i++) $colunas[] = $stmt->getColumnMeta($i)['name'];
    return new Req406Resultado($stmt->fetchAll(PDO::FETCH_NUM), $colunas);
}
function banco_query_destino($sql) { return 'local'; }
function banco_fetch_assoc($r) { $l = banco_row_array($r); return $l === null ? null : array_combine($r->colunas, $l); }
function banco_num_rows($r) { return count($r->linhas); }
function banco_num_fields($r) { return count($r->colunas); }
function banco_field_name($r, $i) { return $r->colunas[$i]; }
function banco_row_array($r) { return $r->linhas[$r->pos++] ?? null; }
function gestor_incluir_biblioteca($nome) {}
function gestor_schema_tabela_existe($tabela) { return $tabela !== 'subscriptions'; }
function gestor_usuario_avatar_atualizar($v) {}
function modulo_distribuido_contexto_ativo($m) { return false; }
function modulo_distribuido_permitido_acesso_direto_central($m, $perfil) { return true; }
function modulo_distribuido_acesso_delegado($m, $op = false) { return $m === 'pedidos' && ($op === false || $op === 'editar'); }
function hook_apply_filters($ns, $evento, $valor, ...$args) { return isset($GLOBALS['filtros'][$evento]) ? $GLOBALS['filtros'][$evento]($valor, ...$args) : $valor; }
function extrair(string $arquivo, array $nomes): void {
    $fonte = str_replace("\r\n", "\n", (string)file_get_contents($GLOBALS['raiz'] . $arquivo));
    foreach ($nomes as $nome) {
        $inicio = strpos($fonte, "\nfunction {$nome}(");
        if ($inicio === false) continue; // Na versão anterior as funções do REQ-406 não existem.
        eval(substr($fonte, $inicio, strpos($fonte, "\n}\n", $inicio) - $inicio + 2));
    }
}
extrair('bibliotecas/banco.php', ['banco_select', 'banco_select_name', 'banco_campos_virgulas']);
extrair('bibliotecas/gestor.php', ['existe', 'gestor_perfil_permissao_sql']);
// REQ-406/V9: a lista de itens que não se delegam é a real.
const AUTORIDADE_OPERACAO_PUBLICACAO = 'gerenciar-publicacao-api';
extrair('bibliotecas/autoridade-administrativa.php', ['autoridade_itens_sensiveis']);
extrair('bibliotecas/usuario.php', ['usuario_equipe_delegavel_sql', 'usuario_organizacao_id', 'usuario_hierarquia_bloqueado', 'usuario_equipe_assinatura_bloqueada', 'usuario_equipe_perfil_da_conta',
    'usuario_equipe_membros', 'usuario_equipe_cota', 'usuario_equipe_permissao_sql']);
require_once $raiz . 'bibliotecas/administracao-vinculo.php';
extrair('gestor.php', ['gestor_conta_ativa', 'gestor_perfil_registro', 'gestor_perfil_vigente', 'gestor_permissao_modulo', 'gestor_usuario', 'gestor_acesso']);
extrair('bibliotecas/autenticacao.php', ['autenticacao_distribuido_verificar_permissao_modulo']);

$pdo->exec("CREATE TABLE modulos (id_modulos INTEGER PRIMARY KEY, id TEXT, status TEXT, language TEXT);
CREATE TABLE modulos_operacoes (id TEXT, operacao TEXT, modulo_id TEXT, language TEXT, status TEXT);
CREATE TABLE api_rate_limits (route TEXT, subject TEXT, window_start INTEGER, request_count INTEGER, updated_at TEXT, UNIQUE (route, subject, window_start));
CREATE TABLE hosts (id_hosts INTEGER, id_usuarios INTEGER);
CREATE TABLE usuarios (id_usuarios INTEGER, id_usuarios_pai INTEGER, id_usuarios_perfis INTEGER, id_hosts INTEGER, id TEXT, usuario TEXT, nome TEXT, email TEXT, gestor TEXT, gestor_perfil TEXT, status TEXT, data_criacao TEXT);
CREATE TABLE usuarios_perfis (id_usuarios_perfis INTEGER, id TEXT, nome TEXT, language TEXT, status TEXT, max_sub_users INTEGER DEFAULT -1, sub_users_active INTEGER DEFAULT 1);
CREATE TABLE usuarios_perfis_modulos (id_usuarios_perfis_modulos INTEGER PRIMARY KEY, perfil TEXT, modulo TEXT);
CREATE TABLE usuarios_perfis_modulos_operacoes (id_usuarios_perfis_modulos_operacoes INTEGER PRIMARY KEY, perfil TEXT, operacao TEXT);
CREATE TABLE usuarios_gestores_perfis_modulos (id_usuarios_gestores_perfis_modulos INTEGER PRIMARY KEY, perfil TEXT, modulo TEXT, id_hosts INTEGER);
INSERT INTO modulos VALUES (1,'pedidos','A','pt-br'),(2,'usuarios','A','pt-br');
INSERT INTO modulos_operacoes VALUES ('pedidos-editar','editar','pedidos','pt-br','A');
INSERT INTO usuarios_perfis (id_usuarios_perfis,id,nome,language,status) VALUES (1,'gerente','Manager','en','I'),(2,'gerente','Gerente','pt-br','A'),(3,'inativo','Inativo','pt-br','I'),
 (4,'excluido','Excluído','pt-br','D'),(5,'equipe-9','Equipe','pt-br','A');
INSERT INTO usuarios_perfis_modulos (perfil,modulo) VALUES ('gerente','pedidos'),('inativo','pedidos'),('excluido','pedidos'),('equipe-9','pedidos'),('equipe-9','usuarios'),('','pedidos');
INSERT INTO usuarios_perfis_modulos_operacoes (perfil,operacao) VALUES ('gerente','pedidos-editar'),('inativo','pedidos-editar'),('excluido','pedidos-editar'),('','pedidos-editar');
INSERT INTO hosts VALUES (7,10),(8,11);
INSERT INTO usuarios_gestores_perfis_modulos (perfil,modulo,id_hosts) VALUES ('gestor-host','pedidos',7);
INSERT INTO usuarios (id_usuarios,id_usuarios_pai,id_usuarios_perfis,id_hosts,gestor_perfil,status) VALUES
 (10,NULL,2,NULL,NULL,'A'),(11,NULL,3,NULL,NULL,'A'),(12,NULL,4,NULL,NULL,'A'),(13,NULL,1,NULL,NULL,'A'),(14,NULL,0,NULL,NULL,'A'),(15,NULL,NULL,NULL,NULL,'A'),(16,NULL,99,NULL,NULL,'A'),
 (20,NULL,3,7,NULL,'A'),(21,NULL,2,8,NULL,'A'),(22,NULL,NULL,7,'gestor-host','A'),
 (30,10,5,NULL,NULL,'A'),(40,NULL,2,NULL,NULL,'I'),(41,NULL,2,NULL,NULL,'D');");

/** Uma requisição nova: a memória não passa de uma para a outra. */
function requisicao(int $id): void {
    foreach (array_keys($GLOBALS['_GESTOR']) as $chave) if ($chave !== 'linguagem-codigo') unset($GLOBALS['_GESTOR'][$chave]);
    $GLOBALS['_GESTOR']['usuario-id'] = $id;
    $GLOBALS['filtros'] = [];
}
/** [módulo, operação, distribuído] */
function decisao(string $modulo = 'pedidos'): array {
    return [gestor_permissao_modulo(false, $modulo), gestor_acesso('editar', $modulo), autenticacao_distribuido_verificar_permissao_modulo($GLOBALS['_GESTOR']['usuario-id'], $modulo)];
}

$saida = [];
set_error_handler(static function ($n, $m) use (&$saida) { $saida['avisos'][] = $m; return true; });
foreach (['ativo' => 10, 'inativo' => 11, 'excluido' => 12, 'homonimo-inativo-de-outro-idioma' => 13, 'perfil-zero' => 14, 'perfil-vazio' => 15, 'sem-registro' => 16] as $caso => $id) {
    requisicao($id);
    $saida[$caso] = decisao();
}
foreach (['host-herda-ativo' => 20, 'host-herda-inativo' => 21, 'host-perfil-proprio' => 22] as $caso => $id) {
    requisicao($id);
    $saida[$caso] = [gestor_permissao_modulo(false, 'pedidos'), autenticacao_distribuido_verificar_permissao_modulo($id, 'pedidos')];
}
requisicao(30);
$saida['equipe-no-que-o-titular-tem'] = [gestor_permissao_modulo(false, 'pedidos'), autenticacao_distribuido_verificar_permissao_modulo(30, 'pedidos')];
$saida['equipe-alem-do-titular'] = [gestor_permissao_modulo(false, 'usuarios'), autenticacao_distribuido_verificar_permissao_modulo(30, 'usuarios')];

requisicao(11);
$usuario = gestor_usuario();
$saida['usuario-com-perfil-inativo'] = [$usuario['perfil_nome'], $usuario['perfil_slug']];

requisicao(0);
$_GESTOR['distributed-context'] = ['delegado' => true, 'operador_local' => ['email' => 'operador@example.invalid']];
$saida['delegado'] = [gestor_permissao_modulo(false, 'pedidos'), gestor_acesso('editar', 'pedidos'), gestor_acesso('excluir', 'pedidos'), gestor_permissao_modulo(false, 'usuarios'), gestor_usuario()['id_usuarios_perfis']];

// Uma leitura do perfil por requisição, e nada guardado para a seguinte.
requisicao(10);
$consultas = [];
decisao(); decisao();
$saida['leituras-do-perfil'] = count(array_filter($consultas, static fn($sql) => str_contains($sql, 'FROM usuarios_perfis ')));
$pdo->exec("UPDATE usuarios_perfis SET status='I' WHERE id_usuarios_perfis=2");
requisicao(10);
$saida['inativado-entre-requisicoes'] = decisao();
$pdo->exec("UPDATE usuarios_perfis SET status='A' WHERE id_usuarios_perfis=2");

// O banco muda de instalação no meio da requisição (módulo distribuído): os números iguais são outras contas.
requisicao(10);
$central = $pdo;
$saida['central-antes-do-site'] = decisao();
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach ($central->query("SELECT name, sql FROM sqlite_master WHERE type='table'")->fetchAll(PDO::FETCH_ASSOC) as $t) $pdo->exec($t['sql']);
$pdo->exec("INSERT INTO usuarios_perfis (id_usuarios_perfis,id,nome,language,status) VALUES (2,'gerente','Gerente','pt-br','I'),(3,'inativo','Outro','pt-br','A');
INSERT INTO usuarios (id_usuarios,id_usuarios_perfis,status) VALUES (10,2,'I'),(11,3,'A');");
if (function_exists('gestor_perfil_vigente')) {
    $_BANCO['distribuido'] = ['slug' => 'site'];
    $ler = static fn() => [gestor_conta_ativa(10), gestor_perfil_vigente(2), gestor_perfil_vigente(3)];
    $saida['no-site'] = $ler();
    unset($_BANCO['distribuido']);
    $pdo = $central;
    $saida['de-volta-ao-central'] = $ler();
}
$pdo = $central;

if (function_exists('gestor_perfil_vigente')) {
    $com = static function (int $id, array $filtros, callable $ler) { requisicao($id); $GLOBALS['filtros'] = $filtros; return $ler(); };
    $saida['filtros'] = [
        'projeto-recusa' => $com(10, ['perfil.vigente' => static fn($v, $p) => $p['id'] === 'gerente' ? false : $v], 'decisao'),
        'projeto-libera-situacao-propria' => $com(11, ['perfil.vigente' => static fn($v, $p) => $p['status'] === 'I'], 'decisao'),
        'resposta-que-nao-e-true' => $com(10, ['perfil.vigente' => static fn() => 1], 'decisao'),
        'excluido-nunca-volta' => $com(12, ['perfil.vigente' => static fn() => true], 'decisao'),
    ];
    $contas = static fn() => array_map('gestor_conta_ativa', [10, 40, 41, 999, 0]);
    $saida['contas'] = $com(0, [], $contas);
    $saida['contas-com-filtro'] = $com(0, ['conta.ativa' => static fn() => true], $contas);
}
echo json_encode($saida, JSON_UNESCAPED_UNICODE);
