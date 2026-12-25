<?php
declare(strict_types=1);

/**
 * REQ-439: página, listagem clássica e campos de seleção reais, num processo próprio sobre SQLite em memória.
 *
 * Entrada (JSON no stdin): `raiz` (pasta `gestor`), `variaveis` [[modulo, id, valor, tipo, extras]], `tabelas` {nome: [linhas]},
 * `gestor` (chaves de $_GESTOR), `usuario` e `passos` [[operação, argumento]].
 * Saída (JSON): `r` com o retorno de cada passo e `log` com tudo o que o PHP registrou, avisos incluídos.
 */
if (PHP_SAPI !== 'cli') exit(1);
$pedido = json_decode((string)stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
error_reporting(E_ALL);
$log = (string)tempnam(sys_get_temp_dir(), 'c2f439');
ini_set('log_errors', '1');
ini_set('display_errors', '0');
ini_set('error_log', $log);

$raiz = rtrim(str_replace('\\', '/', $pedido['raiz']), '/') . '/';
$biblioteca = $raiz . 'bibliotecas/';
$_BANCO = ['tipo' => 'sqlite', 'nome' => ':memory:', 'host' => '', 'usuario' => '', 'senha' => ''];
$_CONFIG = ['cookie-authname' => 'c2f439', 'cookie-language' => 'idioma', 'token-lifetime' => 7200];
$_SERVER['SERVER_NAME'] = 'exemplo.test';
$_GESTOR = $pedido['gestor'] + ['bibliotecas-path' => $biblioteca, 'modulos-path' => $raiz . 'modulos/', 'assets-path' => $raiz . 'assets/', 'ROOT_PATH' => $raiz,
    'linguagem-codigo' => 'pt-br', 'linguagem-padrao' => 'pt-br', 'languages' => ['pt-br'], 'page-languages' => ['pt-br'], 'url-raiz' => '/', 'url-raiz-sem-lang' => '/',
    'url-full-http' => 'https://exemplo.test/', 'versao' => '0', 'paginaIframe' => true, 'pagina#titulo' => 'Página', 'pagina#contato-url' => '/', 'caminho-total' => 'pagina/',
    'recursos-incluidos-hashes' => [], 'html-extra-head' => [], 'css' => [], 'css-precompiled' => [], 'css-compiled' => [],
    'variavel-global' => ['open' => '@[[', 'close' => ']]@', 'openText' => '[[', 'closeText' => ']]']];

/** Carrega um arquivo real trocando o nome das funções que o cenário simula. */
$carregar = static function (string $arquivo, array $simuladas) use ($biblioteca): void {
    $codigo = str_replace('__DIR__', var_export(rtrim(dirname($arquivo), '/'), true), (string)file_get_contents($arquivo));
    foreach ($simuladas as $funcao) $codigo = str_replace("function {$funcao}(", "function {$funcao}_real(", $codigo);
    eval('?>' . $codigo);
};
/** Uma função só, de um arquivo que não pode ser carregado inteiro. */
$extrair = static function (string $arquivo, string $funcao): void {
    if (preg_match('/^function ' . $funcao . '\(.*?^\}/ms', str_replace("\r\n", "\n", (string)file_get_contents($arquivo)), $m) !== 1) throw new RuntimeException("{$funcao} ausente");
    eval($m[0]);
};

function gestor_sessao_variavel($k, $v = null) { static $s = []; if (func_num_args() > 1) $s[$k] = $v; return $s[$k] ?? null; }
function gestor_usuario() { return $GLOBALS['pedido']['usuario'] ?? ['nome' => null, 'id' => null, 'perfil_nome' => null, 'perfil_slug' => null, 'id_usuarios' => null]; }
function gestor_componente($p) { return $p['id']; }
function gestor_pagina_menu() { return ''; }
// As telas de confirmação de senha: sessão válida e destino anotado no lugar do cabeçalho.
final class DestinoReq439 extends Exception {}
function gestor_redirecionar($local = false, $queryString = '', $externo = false) { throw new DestinoReq439(json_encode([$local, $queryString], JSON_THROW_ON_ERROR)); }
function gestor_permissao_token() { return true; }
function gestor_incluir_biblioteca() {}
function gestor_pagina_javascript_incluir() {}
function interface_assets_incluir() {}
function interface_componentes_incluir() {}
function interface_formulario_validacao() {}
function interface_alerta($p) { $GLOBALS['alerta'] = $p['msg']; }
function usuario_autorizacao_provisoria() {}
function usuario_reautenticar() { return ['ok' => true, 'code' => 'OK']; }

require_once $biblioteca . 'banco.php';
$carregar($biblioteca . 'gestor.php', ['gestor_sessao_variavel', 'gestor_usuario', 'gestor_componente', 'gestor_redirecionar', 'gestor_permissao_token', 'gestor_incluir_biblioteca', 'gestor_pagina_javascript_incluir']);
require_once $biblioteca . 'modelo.php';
$carregar($biblioteca . 'interface.php', ['interface_assets_incluir', 'interface_componentes_incluir', 'interface_formulario_validacao', 'interface_alerta']);
foreach (['gestor_pagina_variaveis', 'gestor_pagina_extra_head_e_javascript'] as $funcao) $extrair($raiz . 'gestor.php', $funcao);
foreach (['perfil_usuario_html', 'perfil_usuario_area_restrita', 'perfil_usuario_validar_usuario'] as $funcao) $extrair($raiz . 'modulos/perfil-usuario/perfil-usuario.php', $funcao);

banco_conectar();
$pdo = $_BANCO['conexao'];
$pdo->exec('CREATE TABLE variaveis (id_variaveis INTEGER PRIMARY KEY, language TEXT, modulo TEXT, id TEXT, valor TEXT, tipo TEXT, plugin TEXT, project TEXT, user_modified INT)');
$pdo->exec('CREATE TABLE usuarios_tokens (id_usuarios_tokens INT, pubID TEXT)');
$pdo->exec("INSERT INTO usuarios_tokens VALUES (1, 'token')");
$pdo->exec('CREATE TABLE widgets (id TEXT, status TEXT)');
$pdo->exec('CREATE TABLE paginas (id TEXT, modulo TEXT, status TEXT, sem_permissao INT)');
foreach ($pedido['variaveis'] ?? [] as $v) {
    $pdo->prepare("INSERT INTO variaveis (language, modulo, id, valor, tipo, user_modified) VALUES ('pt-br', ?, ?, ?, ?, ?)")->execute([$v[0], $v[1], $v[2], $v[3] ?? 'string', $v[4] ?? 0]);
}
foreach ($pedido['tabelas'] ?? [] as $nome => $linhas) {
    if (!in_array($nome, ['widgets', 'paginas'], true)) $pdo->exec("CREATE TABLE {$nome} (" . implode(', ', array_keys($linhas[0])) . ')');
    foreach ($linhas as $linha) $pdo->prepare("INSERT INTO {$nome} (" . implode(', ', array_keys($linha)) . ') VALUES (' . implode(', ', array_fill(0, count($linha), '?')) . ')')->execute(array_values($linha));
}

$saida = ['r' => []];
foreach ($pedido['passos'] as [$operacao, $argumento]) {
    $saida['r'][] = match ($operacao) {
        // Página pronta: o JavaScript entra antes da troca de marcadores, como no gestor.
        'pagina' => (static function (array $a): string {
            global $_GESTOR;
            $_GESTOR['pagina'] = $a['html'];
            $_GESTOR['javascript-vars'] = $a['js'] ?? [];
            gestor_pagina_extra_head_e_javascript();
            gestor_pagina_variaveis();
            return $_GESTOR['pagina'];
        })($argumento),
        'campos' => (static function (array $campos): string {
            global $_GESTOR;
            $_GESTOR['pagina'] = implode('', array_map(static fn($c) => '<span>#select-' . $c['id'] . '#</span>', $campos));
            interface_formulario_campos(['campos' => $campos]);
            return $_GESTOR['pagina'];
        })($argumento),
        // [função da tela, HTML, query string do pedido, campos enviados]: a página, ou o destino do redirecionamento.
        'tela' => (static function (string $funcao, string $html, string $query, array $campos): string {
            global $_GESTOR;
            $_GESTOR['pagina'] = $html;
            $_GESTOR['javascript-vars'] = [];
            $_SERVER['QUERY_STRING'] = $query;
            $_REQUEST = $campos;
            gestor_sessao_variavel('redirecionar-local', 'destino/');
            try {
                $funcao();
            } catch (DestinoReq439 $destino) {
                return $destino->getMessage();
            }
            gestor_pagina_variaveis();
            return $_GESTOR['pagina'];
        })(...$argumento),
        'lista' => interface_listar_tabela($argumento),
        'lista-ajax' => (static function (array $request): array {
            $_REQUEST = $request;
            return interface_listar_ajax();
        })($argumento),
    };
}
$saida['log'] = (string)file_get_contents($log);
unlink($log);
echo json_encode($saida, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
