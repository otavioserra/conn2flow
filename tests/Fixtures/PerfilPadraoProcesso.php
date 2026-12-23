<?php
declare(strict_types=1);

/**
 * Processo auxiliar da REQ-410: uma troca do perfil padrão numa conexão própria, com a autoridade e a trava reais.
 *
 * Uso: php PerfilPadraoProcesso.php '<json>' com `banco` (`$_BANCO`), `pasta` (do `.env`), `inicio` (epoch em que todos
 * começam), `perfil` (identificador e linha), `idioma`, `versao`, `pausa` (µs dentro da trava), `falha` (escrita que quebra) e `sozinha`
 * (só a troca, sem trava nem transação por fora).
 * Saída: o código do resultado.
 */
$pedido = json_decode($argv[1], true, 512, JSON_THROW_ON_ERROR);

require dirname(__DIR__) . '/bootstrap.php';
require_once CONN2FLOW_GESTOR_ROOT . '/vendor/autoload.php';
$_BANCO = $pedido['banco'] + ['usuario' => '', 'senha' => '', 'host' => ''];
$_GESTOR['AUTH_PATH_SERVER'] = $pedido['pasta'] . '/';
$_GESTOR['linguagem-codigo'] = 'pt-br';
$_GESTOR['languages'] = ['pt-br', 'en'];
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/banco.php';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/gestor.php';
function hook_apply_filters(string $ns, string $evento, mixed $valor, mixed ...$args): mixed
{
    return $valor;
}
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/autoridade-administrativa.php';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/cadastro-publico.php';

banco_conectar();
usleep((int)max(0, (($pedido['inicio'] ?? 0) - microtime(true)) * 1e6));

[$perfil, $linha] = $pedido['perfil'];
if (!empty($pedido['sozinha'])) {
    echo "\n", cadastro_publico_perfil_padrao_trocar($linha, $pedido['idioma'], $pedido['versao'])['code'];
    exit;
}
echo "\n", autoridade_perfil_mudar(10, $perfil, static function () use ($pedido, $linha): array {
    banco_query("UPDATE usuarios_perfis SET nome='Gravado' WHERE id_usuarios_perfis=" . (int)$linha);
    usleep((int)($pedido['pausa'] ?? 0));
    $troca = cadastro_publico_perfil_padrao_trocar($linha, $pedido['idioma'], $pedido['versao']);
    if ($troca['ok'] && !empty($pedido['falha'])) throw new RuntimeException('falha depois da troca');

    return $troca;
}, (int)$linha)['code'];
