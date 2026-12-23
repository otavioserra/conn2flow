<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class UsuariosPerfisHooksReq316Test extends TestCase
{
    public function testTheAddFlowPersistsVirtualPermissionsOnlyWhenTheHooksAuthorizeThem(): void
    {
        $script = tempnam(sys_get_temp_dir(), 'c2f-perfis-');
        $programa = <<<'PHP'
<?php
$gestor = $argv[1];
require $gestor . '/bibliotecas/hooks.php';
$db = new PDO('sqlite::memory:');
$db->exec('CREATE TABLE usuarios_perfis_modulos (perfil TEXT, modulo TEXT)');
$db->exec('CREATE TABLE usuarios_perfis_modulos_operacoes (perfil TEXT, operacao TEXT)');
$_GESTOR = ['linguagem-codigo' => 'pt-br', 'modulo' => 'usuarios-perfis', 'opcao' => 'adicionar', 'adicionar-banco' => true];
$edicao = ($argv[3] ?? '') === 'editar';
if ($edicao) {
    $_GESTOR['opcao'] = 'editar';
    $_GESTOR['atualizar-banco'] = true;
    $_GESTOR['modulo-registro-id'] = 'operadores';
    $db->exec("INSERT INTO usuarios_perfis_modulos VALUES ('operadores', 'fisico'), ('operadores', 'virtual')");
    $db->exec("INSERT INTO usuarios_perfis_modulos_operacoes VALUES ('operadores', 'virtual:editar')");
}
$_REQUEST = ['nome' => 'operadores', 'padrao' => '', 'modulo-1' => 'virtual', 'modulo-2' => 'fisico', 'modulo-3' => 'forjado',
    'operacao-1' => 'virtual:editar', 'operacao-2' => 'forjada'];
$_POST = $_REQUEST + ['opcoes_extras' => ['virtual' => 'central', 'forjado' => 'central']];
$eventosExtras = [];
function gestor_incluir_biblioteca($id) {}
function gestor_usuario() { return []; }
function autoridade_linhas($sql) { return []; }
function gestor_variaveis($opcoes) { return ''; }
function interface_validacao_campos_obrigatorios($opcoes) {}
function banco_escape_field($valor) { return $valor; }
// REQ-348: sem record_lang o idioma do registro é o do painel e a URL não muda.
function gestor_idioma_registro() { return $GLOBALS['_GESTOR']['linguagem-codigo'] ?? 'pt-br'; }
function gestor_idioma_registro_url($url) { return $url; }
function banco_identificador($opcoes) { return $opcoes['id']; }
// REQ-410: a conferência do perfil padrão lê o banco; aqui nenhum perfil é padrão.
function banco_query($sql) { return []; }
function banco_fetch_assoc($res) { return null; }
function banco_update_campo(...$args) {}
function banco_update_executar(...$args) {}
function banco_campos_virgulas($campos) { return implode(',', $campos); }
function banco_select($opcoes) { return []; }
function banco_select_name($campos, $tabela, $filtro) {
    global $db;
    return match ($tabela) {
        'modulos' => [['id' => 'fisico']],
        'usuarios_perfis_modulos', 'usuarios_perfis_modulos_operacoes' => $db->query("SELECT * FROM $tabela")->fetchAll(PDO::FETCH_ASSOC),
        default => [],
    };
}
function banco_select_campos_antes_iniciar(...$args) { return true; }
function banco_select_campos_antes($campo) { return $campo === 'nome' ? 'operadores' : null; }
function banco_select_editar(...$args) { return []; }
function gestor_sessao_variavel($chave) { return 4; }
function banco_insert_name_campo($chave, $valor) { $GLOBALS['campos'][] = [$chave, $valor]; }
function banco_insert_name_campos() { $campos = $GLOBALS['campos']; $GLOBALS['campos'] = []; return $campos; }
function banco_insert_name($dados, $tabela) {
    if (!in_array($tabela, ['usuarios_perfis_modulos', 'usuarios_perfis_modulos_operacoes'], true)) return;
    $GLOBALS['db']->prepare("INSERT INTO $tabela VALUES (?, ?)")->execute(array_column($dados, 1));
}
function gestor_redirecionar($url) {
    global $db, $eventosExtras;
    echo json_encode([$db->query('SELECT * FROM usuarios_perfis_modulos ORDER BY modulo')->fetchAll(PDO::FETCH_NUM),
        $db->query('SELECT * FROM usuarios_perfis_modulos_operacoes')->fetchAll(PDO::FETCH_NUM), $eventosExtras]);
    exit;
}
if ($argv[2] === 'hooks') {
    $manager = HookManager::getInstance();
    $loaded = $filters = [];
    foreach (['grupos.listar' => ['id' => 'externos', 'nome' => 'Externos'],
        'modulos.listar' => ['id' => 'virtual', 'modulo_grupo_id' => 'externos', 'nome' => 'Virtual'],
        'modulos.validar-gravacao' => ['id' => 'virtual'],
        'operacoes.listar' => ['id' => 'virtual:editar', 'modulo_id' => 'virtual', 'nome' => 'Editar'],
        'operacoes.validar-gravacao' => ['id' => 'virtual:editar', 'modulo_id' => 'virtual']] as $evento => $linha) {
        $loaded['usuarios-perfis'][$evento] = true;
        $loaded['*'][$evento] = true;
        $filters['usuarios-perfis'][$evento][] = ['callback' => static function ($linhas, $contexto) use ($linha) {
            if ($contexto['linguagem'] !== 'pt-br') return $linhas;
            return [...$linhas, $linha];
        }, 'prioridade' => 10];
    }
    (new ReflectionProperty(HookManager::class, 'loaded'))->setValue($manager, $loaded);
    $filters['usuarios-perfis']['modulo.opcoes-extra.render'][] = [
        'callback' => static fn ($html, $perfil, $modulo, $acao) => $modulo === 'virtual'
            ? $html . '<input name="opcoes_extras[virtual]" value="' . ($perfil ?? $acao) . '">'
            : $html,
        'prioridade' => 10,
    ];
    (new ReflectionProperty(HookManager::class, 'filters'))->setValue($manager, $filters);
    (new ReflectionProperty(HookManager::class, 'actions'))->setValue($manager, [
        'usuarios-perfis' => ['modulo.opcoes-extra.salvar' => [[
            'callback' => static function ($perfil, $modulo, $post) use (&$eventosExtras, $db) {
                $eventosExtras[] = [$perfil, $modulo, $post['opcoes_extras'][$modulo] ?? null,
                    (int)$db->query('SELECT COUNT(*) FROM usuarios_perfis_modulos')->fetchColumn()];
            },
            'prioridade' => 10,
        ]]],
    ]);
}
// The regular controller dispatch ends in a redirect. Call its add handler with the test session.
$arquivo = file_get_contents($gestor . '/modulos/usuarios-perfis/usuarios-perfis.php');
// REQ-405: aqui só interessam os hooks. A autoridade tem testes próprios com banco real (ContasPerfisReq405).
$arquivo = str_replace("require_once __DIR__.'/../../bibliotecas/autoridade-administrativa.php';", '', $arquivo, $trocas);
if ($trocas < 1) exit(7);
function autoridade_executar($corpo) { return $corpo(); }
function autoridade_perfil_mudar($operador, $perfil, $escrever) { return $escrever([1]); }
function autoridade_auditar(...$args) {}
function interface_modulo_variavel_valor($opcoes) { return 1; }
function banco_delete($tabela, $extra) { return $GLOBALS['db']->exec("DELETE FROM $tabela $extra") !== false; }
$arquivo = str_replace('__DIR__', var_export($gestor . '/modulos/usuarios-perfis', true), $arquivo);
eval('?>' . str_replace('usuarios_perfis_start();', '', $arquivo));
if ($argv[2] === 'hooks') {
    foreach (['grupos.listar' => 'externos', 'modulos.listar' => 'virtual', 'operacoes.listar' => 'virtual:editar'] as $evento => $id) {
        if (array_column(usuarios_perfis_filtrar_catalogo($evento, [], 'adicionar'), 'id') !== [$id]) exit(2);
    }
    if (usuarios_perfis_opcoes_extra_render(null, 'virtual', 'adicionar') !== '<input name="opcoes_extras[virtual]" value="adicionar">') exit(3);
    if (usuarios_perfis_opcoes_extra_render('operadores', 'virtual', 'editar') !== '<input name="opcoes_extras[virtual]" value="operadores">') exit(4);
    if (usuarios_perfis_opcoes_extra_render('operadores', 'fisico', 'editar') !== '') exit(5);
} elseif (usuarios_perfis_opcoes_extra_render(null, 'virtual', 'adicionar') !== '') {
    exit(6);
}
// REQ-380: a edição traz a versão que a tela mostrou.
$_REQUEST['perfil_versao'] = usuarios_perfis_versao('operadores');
if ($edicao) usuarios_perfis_editar();
else usuarios_perfis_adicionar();
PHP;
        try {
            file_put_contents($script, $programa);
            $comando = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' ' . escapeshellarg(CONN2FLOW_GESTOR_ROOT);
            $semHooks = shell_exec($comando . ' sem-hooks 2>&1');
            $comHooks = shell_exec($comando . ' hooks 2>&1');
            $edicao = shell_exec($comando . ' hooks editar 2>&1');
            self::assertSame([[['operadores', 'fisico']], [], []], json_decode((string)$semHooks, true), (string)$semHooks);
            self::assertSame([[['operadores', 'fisico'], ['operadores', 'virtual']], [['operadores', 'virtual:editar']],
                [['operadores', 'fisico', null, 2], ['operadores', 'virtual', 'central', 2]]],
                json_decode((string)$comHooks, true), (string)$comHooks);
            self::assertSame(json_decode((string)$comHooks, true), json_decode((string)$edicao, true), (string)$edicao);
        } finally {
            unlink($script);
        }
    }
}
