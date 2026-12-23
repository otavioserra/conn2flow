<?php
declare(strict_types=1);

/**
 * Processo auxiliar da REQ-385: executa UMA operação do convite numa conexão própria, para provar concorrência.
 *
 * Uso: php CadastroConviteProcesso.php '<json>'
 *   banco: configuração de `$_BANCO`; inicio: epoch com fração em que todos começam;
 *   op: `gerar` | `revogar` | `concluir`; geracao; contexto; pausa: microssegundos dentro da trava; email.
 * Saída: JSON com o resultado da biblioteca (sem o token).
 */
$pedido = json_decode($argv[1], true, 512, JSON_THROW_ON_ERROR);

require dirname(__DIR__) . '/bootstrap.php';
$_BANCO = $pedido['banco'] + ['usuario' => '', 'senha' => '', 'host' => ''];
$_CONFIG['usuario-hash-password'] = 'somente-teste';
$_GESTOR['url-full-http-sem-lang'] = 'https://convite.invalid/';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/banco.php';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/cadastro-convite.php';

banco_conectar();
usleep((int)max(0, ($pedido['inicio'] - microtime(true)) * 1e6));

$resultado = match ($pedido['op']) {
    'gerar' => cadastro_convite_gerar('24h', $pedido['geracao'], 1),
    'revogar' => cadastro_convite_revogar($pedido['geracao'], 1),
    'concluir' => cadastro_convite_concluir($pedido['contexto'], static function () use ($pedido) {
        $email = banco_escape_field($pedido['email']);
        if (banco_select_name('id_usuarios', 'usuarios', "WHERE email='" . $email . "'")) return 'email-repetido';
        usleep((int)($pedido['pausa'] ?? 0));
        return banco_insert_name([['nome', 'Teste'], ['email', $email], ['status', 'A']], 'usuarios') === false ? 0 : (int)banco_last_id();
    }),
};
unset($resultado['token']);
echo json_encode($resultado, JSON_THROW_ON_ERROR);
