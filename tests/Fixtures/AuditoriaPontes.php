<?php
declare(strict_types=1);

/**
 * REQ-444: executa uma ponte da auditoria numa cópia de `gestor/`, em processo próprio.
 *
 * Uso: php AuditoriaPontes.php <gestor copiado> <ponte>. Saída: JSON com o retorno da ação e tudo o que ela imprimiu ou avisou.
 */
[, $raiz, $ponte] = $argv;
error_reporting(E_ALL);
define('CONN2FLOW_DISABLE_MODULE_START', true);
$avisos = [];
set_error_handler(static function (int $n, string $texto) use (&$avisos): bool { $avisos[] = $texto; return true; });
$_SERVER += ['SERVER_NAME' => 'teste.invalid'];
$_ENV['INSTALACAO_ID'] = str_repeat('a4', 16);
$_BANCO = ['tipo' => 'sqlite', 'nome' => "$raiz/banco.sqlite", 'usuario' => '', 'senha' => '', 'host' => ''];
$_CONFIG = ['usuario-hash-password' => 'somente-teste'];
$dados = ['banco', 'gestor', 'usuario', 'log', 'ip', 'seguranca', 'modelo', 'interface', 'formato'];
$_GESTOR = ['ROOT_PATH' => "$raiz/", 'AUTH_PATH_SERVER' => "$raiz/", 'bibliotecas-path' => "$raiz/bibliotecas/", 'logs-path' => "$raiz/", 'linguagem-codigo' => 'pt-br', 'languages' => ['pt-br'], 'url-raiz' => '/',
    'bibliotecas-dados' => array_combine($dados, array_map(static fn($b) => ["$b.php"], $dados))];
require_once "$raiz/bibliotecas/banco.php";
require_once "$raiz/bibliotecas/gestor.php";
if (str_starts_with($ponte, 'ambiente-')) require_once "$raiz/modulos/admin-environment/admin-environment.php";
if ($ponte === 'sessoes') require_once "$raiz/modulos/perfil-usuario/perfil-usuario.php";
if (in_array($ponte, ['autoridade', 'segredos', 'chave-criada', 'chave-revogada'], true)) require_once "$raiz/bibliotecas/" . (['autoridade' => 'autoridade-administrativa', 'segredos' => 'ambiente-segredos'][$ponte] ?? 'usuario') . '.php';
banco_conectar();
ob_start();
$retorno = match ($ponte) {
    'autoridade' => autoridade_auditar('conta-alterada', ['operador' => 5, 'alvo' => 12]),
    'segredos' => ambiente_segredos_auditar(['trocou' => ['EMAIL_PASS']], 5),
    'convite' => cadastro_convite_auditar('gerado', ['operador' => 5, 'geracao' => 1]),
    'chave-criada' => is_array(usuario_api_token_gerar(12, 'Chave', ['read'], 30)),
    'chave-revogada' => usuario_api_token_revogar(57, 12),
    'sessoes' => perfil_usuario_sessoes_registrar('sessao-encerrada', 5, 1),
    'ambiente-alterado' => admin_environment_alteracao_registrar(['SITE_NAME' => 'b'], ['SITE_NAME' => 'a'], [], ''),
    'ambiente-cadastro' => admin_environment_cadastro_publico_auditar_alteracao(['SIGNUP_PUBLIC_ENABLED' => 'true'], true, null, 5),
};
$impresso = (string)ob_get_clean();
echo "\n", json_encode([$retorno, $impresso, $avisos, error_get_last()], JSON_THROW_ON_ERROR);
