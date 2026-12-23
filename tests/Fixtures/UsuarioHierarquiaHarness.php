<?php
/**
 * REQ-297 — funções reais de hierarquia de usuarios sobre um SQLite em memória.
 *
 * Só a E/S do banco é simulada; banco_select, banco_update, banco_insert_name e banco_identificador
 * vêm do banco.php e as funções de hierarquia vêm do usuario.php, pelo nome. Assim o arquivo inteiro
 * da biblioteca não é carregado, e o teste roda sem chaves, sessão ou config.
 */

namespace {

$raiz = dirname(__DIR__, 2) . '/gestor/';

$_GESTOR = [];
$GLOBALS['sqls'] = [];

$GLOBALS['pdo'] = new PDO('sqlite::memory:');
$GLOBALS['pdo']->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$GLOBALS['pdo']->exec("CREATE TABLE usuarios_perfis (id_usuarios_perfis INTEGER PRIMARY KEY AUTOINCREMENT, id TEXT, nome TEXT, language TEXT, status TEXT, versao INTEGER DEFAULT 1, data_criacao TEXT, data_modificacao TEXT, max_sub_users INTEGER NOT NULL DEFAULT 0, sub_users_active INTEGER NOT NULL DEFAULT 0, id_usuarios_dono INTEGER);
CREATE TABLE modulos (id_modulos INTEGER PRIMARY KEY AUTOINCREMENT, id TEXT, nome TEXT, modulo_grupo_id TEXT, language TEXT, status TEXT);
CREATE TABLE modulos_operacoes (id TEXT, nome TEXT, modulo_id TEXT, language TEXT, status TEXT);
CREATE TABLE usuarios_perfis_modulos (id_usuarios_perfis_modulos INTEGER PRIMARY KEY AUTOINCREMENT, perfil TEXT, modulo TEXT);
CREATE TABLE usuarios_perfis_modulos_operacoes (id_usuarios_perfis_modulos_operacoes INTEGER PRIMARY KEY AUTOINCREMENT, perfil TEXT, operacao TEXT);
CREATE TABLE usuarios (id_usuarios INTEGER PRIMARY KEY AUTOINCREMENT, id_usuarios_pai INTEGER, id_usuarios_perfis INTEGER, id_hosts INTEGER, nome_conta TEXT, nome TEXT, id TEXT, usuario TEXT, senha TEXT, email TEXT, primeiro_nome TEXT, nome_do_meio TEXT, ultimo_nome TEXT, status TEXT, versao INTEGER, data_criacao TEXT, data_modificacao TEXT);");
$GLOBALS['pdo']->exec("CREATE TABLE usuarios_tokens (id_usuarios INTEGER, pubID TEXT); CREATE TABLE oauth2_tokens (id_usuarios INTEGER)");

// Trava de conexão: o cenário decide se a próxima tentativa consegue.
$GLOBALS['pdo']->sqliteCreateFunction('GET_LOCK', function ($nome, $espera) {
    $GLOBALS['travas'][] = $nome;
    return empty($GLOBALS['trava_ocupada']) ? 1 : 0;
});
$GLOBALS['pdo']->sqliteCreateFunction('RELEASE_LOCK', function ($nome) {
    $GLOBALS['liberadas'][] = $nome;
    return 1;
});

final class HierarquiaResultado {
    public array $linhas;
    public array $colunas = [];
    public int $pos = 0;
    public function __construct(array $linhas) { $this->linhas = $linhas; }
}

function banco_escape_field($v) { return str_replace("'", "''", (string)$v); }
function banco_query($sql) {
    $GLOBALS['sqls'][] = $sql;
    if ($sql === 'START TRANSACTION') $sql = 'BEGIN TRANSACTION';
    if (!empty($GLOBALS['falhar_sql']) && str_contains($sql, $GLOBALS['falhar_sql'])) return false;
    $sql = str_replace('NOW()', "datetime('now')", $sql);
    try {
        $stmt = $GLOBALS['pdo']->query($sql);
    } catch (PDOException $e) {
        $GLOBALS['erros_sql'][] = $e->getMessage();
        return false;
    }
    if ($stmt->columnCount() === 0) return true;
    $colunas = [];
    for ($i = 0; $i < $stmt->columnCount(); $i++) $colunas[] = $stmt->getColumnMeta($i)['name'];
    $r = new HierarquiaResultado($stmt->fetchAll(PDO::FETCH_NUM));
    $r->colunas = $colunas;
    return $r;
}
function banco_fetch_assoc($r) { $l = banco_row_array($r); return $l === null ? null : array_combine($r->colunas, $l); }
function banco_num_rows($r) { return $r instanceof HierarquiaResultado ? count($r->linhas) : 0; }
function banco_num_fields($r) { return count($r->colunas); }
function banco_field_name($r, $i) { return $r->colunas[$i]; }
function banco_row_array($r) { return $r->linhas[$r->pos++] ?? null; }
function banco_last_id() { return $GLOBALS['pdo']->lastInsertId(); }
function banco_tabelas_lista() { return $GLOBALS['pdo']->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(PDO::FETCH_COLUMN); }
function banco_query_destino($sql) { return 'local'; }
function gestor_incluir_biblioteca($nome) {}

function extrair_funcoes(string $arquivo, array $nomes): void {
    $fonte = str_replace("\r\n", "\n", (string)file_get_contents($arquivo));
    foreach ($nomes as $nome) {
        $inicio = strpos($fonte, "\nfunction {$nome}(");
        $fim = strpos($fonte, "\n}\n", (int)$inicio);
        if ($inicio === false || $fim === false) throw new RuntimeException('Função não encontrada em ' . basename($arquivo) . ': ' . $nome);
        eval(substr($fonte, $inicio, $fim - $inicio + 2));
    }
}

extrair_funcoes($raiz . 'bibliotecas/banco.php', ['banco_select', 'banco_sql', 'banco_campos_virgulas', 'banco_update', 'banco_insert_name', 'banco_delete', 'banco_retirar_acentos', 'banco_identificador_unico', 'banco_identificador']);
// REQ-406/V9: a lista de itens que não se delegam é a real.
const AUTORIDADE_OPERACAO_PUBLICACAO = 'gerenciar-publicacao-api';
const AUTORIDADE_MODULO_AMBIENTE = 'admin-environment';
const AUTORIDADE_ENV_LISTA = 'AUTH_API_ALLOWED_PROFILES';
$_BANCO = ['tipo' => 'sqlite'];
require_once $raiz . 'bibliotecas/administracao-vinculo.php';
function hook_apply_filters($ns, $evento, $valor, ...$args) { return isset($GLOBALS['filtros'][$evento]) ? $GLOBALS['filtros'][$evento]($valor, ...$args) : $valor; }
extrair_funcoes($raiz . 'bibliotecas/autoridade-administrativa.php', ['autoridade_itens_sensiveis', 'autoridade_linhas', 'autoridade_sql_in', 'autoridade_env', 'autoridade_lista_publicacao', 'autoridade_ids_validos', 'autoridade_conta', 'autoridade_publicadores', 'autoridade_perfil_publica', 'autoridade_operacao_concedida', 'autoridade_publicacao_decidir', 'autoridade_publica', 'autoridade_mudanca_filtrar', 'autoridade_perfis_administrativos', 'autoridade_administradores', 'autoridade_contas_administrativas', 'autoridade_com_vinculo', 'autoridade_pat_limitar_conta', 'autoridade_credencial_conferir', 'autoridade_publicacao_conferir', 'autoridade_equipe_mudar', 'autoridade_contar', 'autoridade_executar', 'autoridade_vinculo_encerrar_da_conta']);
extrair_funcoes($raiz . 'bibliotecas/usuario.php', ['usuario_api_perfis_privilegiados', 'usuario_organizacao_id', 'usuario_hierarquia_bloqueado', 'usuario_equipe_assinatura_bloqueada', 'usuario_equipe_titular', 'usuario_equipe_perfil_da_conta', 'usuario_equipe_membros', 'usuario_equipe_cota', 'usuario_equipe_habilitada', 'usuario_equipe_delegavel_sql', 'usuario_equipe_permissao_sql', 'usuario_equipe_permissoes_disponiveis', 'usuario_equipe_perfis', 'usuario_equipe_perfil', 'usuario_equipe_sob_autoridade', 'usuario_equipe_perfil_salvar', 'usuario_equipe_perfil_excluir', 'usuario_equipe_travar', 'usuario_equipe_destravar', 'usuario_equipe_membro_criar', 'usuario_equipe_membro_perfil', 'usuario_equipe_membro_status', 'usuario_acessos_encerrar', 'usuario_equipe_membro_alterar']);
extrair_funcoes($raiz . 'bibliotecas/gestor.php', ['gestor_schema_tabela_existe']);
extrair_funcoes($raiz . 'gestor.php', ['gestor_perfil_registro', 'gestor_perfil_vigente', 'gestor_acesso']);

}
