<?php
declare(strict_types=1);

/**
 * REQ-438: roda as funções de variáveis reais num processo próprio, sobre SQLite ou MariaDB descartável.
 *
 * Entrada (JSON no stdin): `banco`, `passos` [[operação, ...argumentos]], `sql` executado antes dos passos e `so_escape`, que
 * tira a recusa pela forma do id para medir o escape sozinho.
 * Saída (JSON): `r` com o retorno de cada passo, `consultas` com os SELECT de cada passo e `log` com os erros de banco.
 */
if (PHP_SAPI !== 'cli') exit(1);
$pedido = json_decode((string)stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
error_reporting(E_ALL);
$log = (string)tempnam(sys_get_temp_dir(), 'c2f438');
ini_set('log_errors', '1');
ini_set('error_log', $log);

$_BANCO = $pedido['banco'] + ['usuario' => '', 'senha' => '', 'host' => ''];
// Sem o bootstrap da suíte: ele já carrega a gestor.php, e aqui pode entrar a cópia sem a recusa.
$biblioteca = str_replace('\\', '/', dirname(__DIR__, 2)) . '/gestor/bibliotecas/';
$_GESTOR = ['bibliotecas-path' => $biblioteca, 'linguagem-codigo' => 'pt-br', 'url-raiz' => '/'];
$_GESTOR['variavel-global'] = ['open' => '@[[', 'close' => ']]@', 'openText' => '[[', 'closeText' => ']]'];
require_once $biblioteca . 'banco.php';
if ($pedido['so_escape'] ?? false) {
    $codigo = str_replace('__DIR__', var_export(rtrim($biblioteca, '/'), true), (string)file_get_contents($biblioteca . 'gestor.php'));
    $codigo = str_replace('if(!gestor_variavel_id_valido($id ?? null)) return NULL;', '', $codigo, $trocas);
    if ($trocas > 1) throw new RuntimeException('Mais de uma recusa pela forma');
    eval('?>' . $codigo);
} else {
    require_once $biblioteca . 'gestor.php';
}
require_once $biblioteca . 'html-editor.php';

final class ConsultaReq438 extends PDOStatement
{
    public static int $total = 0;

    protected function __construct()
    {
        self::$total++;
    }
}

banco_conectar();
$sqlite = $_BANCO['tipo'] === 'sqlite';
if ($sqlite) $_BANCO['conexao']->setAttribute(PDO::ATTR_STATEMENT_CLASS, [ConsultaReq438::class]);
$consultas = static fn(): int => $sqlite ? ConsultaReq438::$total : (int)mysqli_fetch_row(mysqli_query($_BANCO['conexao'], "SHOW SESSION STATUS LIKE 'Com_select'"))[1];
foreach ($pedido['sql'] ?? [] as $sql) if (banco_query($sql) === false) throw new RuntimeException('SQL de preparo falhou');

$saida = ['r' => [], 'consultas' => []];
foreach ($pedido['passos'] as [$operacao, $argumento]) {
    $antes = $consultas();
    $saida['r'][] = match ($operacao) {
        'globais' => gestor_variaveis_globais(['id' => $argumento]),
        'variaveis' => gestor_variaveis($argumento),
        'alterar' => gestor_variaveis_alterar($argumento),
        'editor' => html_editor_resolver_variaveis($argumento),
        'editor-id' => gestor_variaveis_globais(['id' => $argumento, 'editor' => true]),
        // REQ-439: módulo da página, módulos declarados por ela e módulos pedidos em `paginas-variaveis`.
        'contexto' => (static function (array $c): void {
            global $_GESTOR;
            unset($_GESTOR['modulo-id'], $_GESTOR['variaveis-modulos-declarados'], $_GESTOR['paginas-variaveis']);
            if (isset($c['modulo'])) $_GESTOR['modulo-id'] = $c['modulo'];
            foreach ($c['declarados'] ?? [] as $modulo) gestor_variaveis_modulo_declarar($modulo);
            foreach ($c['paginas'] ?? [] as $modulo) $_GESTOR['paginas-variaveis'][$modulo] = true;
        })($argumento),
        'do-modulo' => gestor_variaveis_marcador_modulo(...$argumento),
        'fuso' => date_default_timezone_set($argumento),
        'data' => gestor_data_hora_banco(...$argumento),
        'idioma' => $_GESTOR['linguagem-codigo'] = $argumento,
        'esquecer' => $_GESTOR['variaveis'] = null,
    };
    $saida['consultas'][] = $consultas() - $antes;
}
$saida['log'] = (string)file_get_contents($log);
unlink($log);
echo json_encode($saida, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
