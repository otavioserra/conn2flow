<?php
declare(strict_types=1);

/**
 * REQ-439: a tela de variáveis de um módulo, montada pela função real com os componentes reais, num processo próprio.
 *
 * Entrada (JSON no stdin): `raiz` (pasta `gestor`), `sufixo` ('' ou '-tailwind') e `variaveis` (linhas da tabela). Saída: o HTML.
 */
if (PHP_SAPI !== 'cli') exit(1);
$pedido = json_decode((string)stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
$raiz = rtrim(str_replace('\\', '/', $pedido['raiz']), '/') . '/';
$recursos = dirname(__DIR__, 2) . '/gestor/resources/pt-br/components/';
$_GESTOR = ['pagina' => '<form><!-- marcador --></form>', 'javascript' => [], 'bibliotecas-path' => ''];

function gestor_asset_version($n, $v) { return $v; }
function gestor_incluir_biblioteca() {}
function gestor_variaveis($p) { return $p['id']; }
function gestor_componente($p) { return file_get_contents($GLOBALS['recursos'] . $p['id'] . '/' . $p['id'] . '.html'); }
function interface_componente_variante($id) { return $id . $GLOBALS['pedido']['sufixo']; }
function interface_formulario_campos() {}
function interface_componentes_incluir() {}
function assets_externos_incluir() {}
function recursos_url($c) { return $c; }
function recursos_tag_js($c) { return $c; }
function banco_escape_field($v) { return addslashes((string)$v); }
function banco_select() { return $GLOBALS['pedido']['variaveis']; }

$fonte = str_replace("\r\n", "\n", (string)file_get_contents(dirname(__DIR__, 2) . '/gestor/bibliotecas/gestor.php'));
foreach (['gestor_texto_sem_marcador', 'gestor_texto_html'] as $funcao) {
    if (preg_match('/^function ' . $funcao . '\(.*?(?:^\}|\}$)/ms', $fonte, $m) !== 1) throw new RuntimeException("{$funcao} ausente");
    eval($m[0]);
}
require_once dirname(__DIR__, 2) . '/gestor/bibliotecas/modelo.php';
require_once dirname(__DIR__, 2) . '/gestor/bibliotecas/html.php';
require_once $raiz . 'bibliotecas/configuracao.php';

configuracao_administracao(['modulo' => 'piloto', 'linguagemCodigo' => 'pt-br', 'marcador' => '<!-- marcador -->']);
echo $_GESTOR['pagina'];
