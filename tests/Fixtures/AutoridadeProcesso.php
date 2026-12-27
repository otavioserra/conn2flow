<?php
declare(strict_types=1);

/**
 * Processo auxiliar das REQ-404 e REQ-405: executa passos da autoridade administrativa numa conexão própria.
 *
 * Uso: php AutoridadeProcesso.php '<json>'
 *   fuso e fuso_banco, opcionais: o fuso do PHP e o da sessão do banco.
 *   porta, opcional: a do intermediário de `AutoridadeCommitFalho.php`.
 *   banco: `$_BANCO`; pasta: onde está o `.env`; inicio: epoch com fração em que todos começam; passos: [[op, ...args], ...].
 * Saída: JSON com o resultado de cada passo.
 */
$pedido = json_decode($argv[1], true, 512, JSON_THROW_ON_ERROR);

require dirname(__DIR__) . '/bootstrap.php';
require_once CONN2FLOW_GESTOR_ROOT . '/vendor/autoload.php';
$_BANCO = $pedido['banco'] + ['usuario' => '', 'senha' => '', 'host' => ''];
$_CONFIG['usuario-hash-password'] = 'somente-teste';
$_GESTOR['AUTH_PATH_SERVER'] = $pedido['pasta'] . '/';
$_GESTOR['linguagem-codigo'] = $pedido['idioma'] ?? 'pt-br';
$_GESTOR['languages'] = ['pt-br', 'en'];
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/banco.php';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/gestor.php';
if (!function_exists('hook_apply_filters')) {
    /** Só o contrato do filtro; o HookManager real tem os próprios testes. */
    function hook_apply_filters(string $ns, string $evento, mixed $valor, mixed ...$args): mixed
    {
        return array_key_exists($evento, $GLOBALS['pedido']['filtros'] ?? []) ? $GLOBALS['pedido']['filtros'][$evento] : $valor;
    }
}
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/autoridade-administrativa.php';

// REQ-376: o que o `config.php` faria com as chaves da administração.
foreach (AMBIENTE_ENV_RESERVADAS as $chave) if (isset(($valores ??= autoridade_env())[$chave])) $_ENV[$chave] = $valores[$chave];

require_once __DIR__ . '/AutoridadeCommitFalho.php';
if (isset($pedido['porta'])) {
    ini_set('mysqli.default_port', (string)$pedido['porta']);
    $_BANCO['host'] = '127.0.0.1';
}
banco_conectar();
if (isset($pedido['fuso'])) date_default_timezone_set($pedido['fuso']);
if (isset($pedido['fuso_banco'])) banco_query("SET time_zone='" . $pedido['fuso_banco'] . "'");
usleep((int)max(0, (($pedido['inicio'] ?? 0) - microtime(true)) * 1e6));

$versao = static fn() => autoridade_formulario_versao([AUTORIDADE_ENV_LISTA]);
$mudar = static fn(string $sql, int $pausa = 0) => autoridade_executar(static function () use ($sql, $pausa): array {
    if (banco_query($sql) === false) return ['ok' => false, 'code' => 'ESCRITA'];
    usleep($pausa);
    return ['ok' => true, 'code' => 'OK'];
});
// Escrita das telas, com pausa dentro da trava para o outro processo chegar.
$escrever = static fn(string $sql, array $retorno = [], int $pausa = 0) => static function () use ($sql, $retorno, $pausa): array {
    if ($sql !== '' && banco_query($sql) === false) return ['ok' => false, 'code' => 'ESCRITA'];
    usleep($pausa);
    return ['ok' => true, 'code' => 'OK'] + $retorno;
};
// Tela real (usuarios ou usuarios-perfis), sem o roteador: a rota vai em `$pedido` e o teste confere o banco. O redirecionamento
// encerra o processo, então este passo é o último.
$tela = static function (string $modulo, string $opcao, int $operador, string $id, array $campos): never {
    global $_GESTOR;
    $GLOBALS['operador'] = $operador;
    register_shutdown_function(static function (): void {
        while (ob_get_level()) ob_end_clean();
        echo "\n", json_encode(['FIM']);
    });
    ob_start();
    // As telas leem o registro, consultam o operador e só então pedem a trava: aqui o outro processo sabe que ela foi lida.
    eval('function gestor_usuario() { touch($GLOBALS["pedido"]["pasta"] . "/tela-leu"); return ["id_usuarios" => $GLOBALS["operador"]]; }'
        . 'function gestor_acesso(...$a) { return true; }'
        . 'if (!function_exists("hook_do_action")) { function hook_do_action(...$a) {} }');
    require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/interface.php';
    $pasta = CONN2FLOW_GESTOR_ROOT . "/modulos/$modulo";
    $funcao = str_replace('-', '_', $modulo);
    $_SERVER += ['REQUEST_METHOD' => 'POST', 'SERVER_NAME' => 'teste.invalid'];
    $_GESTOR = ['modulo-id' => $modulo, 'opcao' => $opcao, 'ajax' => false, 'url-raiz' => '/', 'modulo-registro-id' => $id,
        'modulo-registro-status' => $campos['status'] ?? ''] + $_GESTOR;
    $_REQUEST = $_POST = $campos;
    $codigo = str_replace(['__DIR__', "\n{$funcao}_start();"], [var_export($pasta, true), ''], str_replace("\r", '', (string)file_get_contents("$pasta/$modulo.php")));
    eval('?>' . $codigo);
    if ($opcao === 'editar') {
        $_GESTOR['atualizar-banco'] = true;
        "{$funcao}_editar"();
    } else {
        $modulo === 'usuarios' ? "usuarios_$opcao"() : usuarios_perfis_acao($opcao === 'status' ? 'situacao' : 'excluir');
        "interface_{$opcao}_finalizar"($_GESTOR['interface'][$opcao]['finalizar']);
    }
    exit;
};
$esperar = static function (string $sinal): bool {
    for ($i = 0; $i < 3000; $i++) {
        clearstatcache();
        if (is_file($GLOBALS['pedido']['pasta'] . '/' . $sinal)) return true;
        usleep(10000);
    }
    throw new RuntimeException('sinal não chegou: ' . $sinal);
};
$saida = [];
foreach ($pedido['passos'] as $passo) {
    [$op, $a, $b, $c] = $passo + [1 => null, 2 => null, 3 => null];
    try {
        $saida[] = match ($op) {
            'versao' => $versao(),
            'vinculo-data' => autoridade_vinculo_data($a),
            'decidir' => autoridade_publicacao_decidir($a, $b ?? [], $c ?? [])['code'],
            // [operador, incluir, retirar, versão ou null para a atual, pausa dentro da trava]
            'gravar' => autoridade_publicacao_gravar($a, static function (array $lista) use ($b, $c, $passo): array {
                usleep((int)($passo[5] ?? 0));
                return array_values(array_unique(array_merge(array_diff($lista, $c), $b)));
            }, $passo[4] ?? $versao(), ['SITE_NAME' => 'Mudou'])['code'],
            // BL-172. [operador, incluir, sql no banco, falha do COMMIT, quem mexe no `.env` depois]: a publicação leva uma escrita no banco.
            'gravar-sem-commit' => (static function () use ($a, $b, $c, $passo, $versao): array {
                // No MariaDB quem falha é o intermediário, que está na porta do pedido.
                if ($GLOBALS['_BANCO']['tipo'] === 'sqlite') $GLOBALS['_BANCO']['conexao'] = AutoridadeCommitFalho::em($GLOBALS['_BANCO']['conexao'], $passo[4] ?? '', $GLOBALS['pedido']['pasta'] . '/.env', $passo[5] ?? '');
                $r = autoridade_publicacao_gravar($a, static function (array $lista) use ($b, $c): ?array {
                    return banco_query($c) === false ? null : array_values(array_unique(array_merge($lista, $b)));
                }, $versao(), ['SITE_NAME' => 'Mudou']);
                return [$r['ok'], $r['code'], $r['incerta'] ?? false];
            })(),
            'mudar' => $mudar($a, (int)$b)['code'],
            // REQ-430. [configuração, conclui]: grava o tema na transação; `conclui` falso é a publicação que falha depois.
            'tema' => (static function () use ($a, $b): string {
                require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/aparencias.php';
                return autoridade_executar(static function () use ($a, $b): array {
                    $r = aparencia_config_salvar($a);
                    return ['ok' => $r['ok'] && $b, 'code' => $r['ok'] ? 'GRAVOU' : 'erro:' . $r['erro']];
                })['code'];
            })(),
            // [sql]: segura a trava até a tela do outro processo ler o registro e parar nela.
            'mudar-durante' => autoridade_executar(static function () use ($a, $esperar): array {
                if (banco_query($a) === false) return ['ok' => false, 'code' => 'ESCRITA'];
                touch($GLOBALS['pedido']['pasta'] . '/trava-tomada');
                $esperar('tela-leu');
                usleep(300000); // Da leitura do operador ao pedido da trava não há o que sinalizar.
                return ['ok' => true, 'code' => 'OK'];
            })['code'],
            'esperar' => $esperar($a),
            'aninhar' => autoridade_executar(static function () use ($mudar, $a, $b): array {
                $mudar($a);
                return $mudar($b);
            })['code'],
            'explodir' => autoridade_executar(static function () use ($a): array {
                banco_query($a);
                throw new RuntimeException('falha no meio');
            })['code'],
            'transacao-alheia' => (static function () use ($mudar, $a, $b) {
                banco_query($GLOBALS['_BANCO']['tipo'] === 'sqlite' ? 'BEGIN' : 'START TRANSACTION');
                banco_query($a);
                $code = $mudar($b)['code'];
                banco_query('ROLLBACK');
                return $code;
            })(),
            // [operador, alvo, campos, sql, id criado, pausa]
            'conta' => autoridade_conta_mudar($a, $b, $c, $escrever($passo[4], isset($passo[5]) ? ['id_usuarios' => $passo[5]] : [], (int)($passo[6] ?? 0)))['code'],
            // [operador, perfil, sql, perfil final, pausa]
            'perfil' => autoridade_perfil_mudar($a, $b, $escrever($c, isset($passo[4]) ? ['perfil' => $passo[4]] : [], (int)($passo[5] ?? 0)))['code'],
            // [operador, tipo, id, sql, muda o que define a permissão, muda o nome exibido]
            'catalogo' => autoridade_catalogo_mudar($a, $b, $c, static fn(): bool => banco_query($passo[4]) !== false, $passo[5] ?? true, $passo[6] ?? false)['code'] ?? 'OK',
            // [operador, plugin, tabelas, traz migrações]
            'pacote' => (static fn(array $r) => $r['ok'] ? 'OK' : [$r['code'], ...$r['itens']])(autoridade_pacote_conferir($a, $b, $c, $passo[4] ?? false)),
            'equipe' => autoridade_equipe_mudar($a, $escrever($b, [], (int)$c))['code'],
            'tela' => $tela(...array_slice($passo, 1)),
            // [titular, membro, perfil da equipe]
            'equipe-perfil' => usuario_equipe_membro_perfil($a, $b, $c)['ok'],
            // REQ-434. [titular, membro, situação]. O SQLite não tem a trava de conexão da equipe; a da instalação é a real.
            'equipe-situacao' => (static function () use ($a, $b, $c) {
                if ($GLOBALS['_BANCO']['tipo'] === 'sqlite') foreach (['GET_LOCK' => 2, 'RELEASE_LOCK' => 1] as $funcao => $n) @$GLOBALS['_BANCO']['conexao']->sqliteCreateFunction($funcao, static fn() => 1, $n);
                $retorno = usuario_equipe_membro_status($a, $b, $c);
                return $retorno['erro'] ?? ($retorno['ok'] ? 'OK' : 'sem erro');
            })(),
            // REQ-376. [alvo, operador, motivo]
            'conceder' => autoridade_vinculo_conceder($a, $c ?? 'motivo de teste', (int)$b)['code'],
            // [alvo, operador, último, pausa dentro da trava]
            'revogar' => autoridade_executar(static function () use ($a, $b, $c, $passo): array {
                usleep((int)($passo[4] ?? 0));
                return autoridade_vinculo_revogar($a, 'motivo de teste', (int)$b, (bool)$c);
            })['code'],
            // [alvo, sql da mudança]
            'encerrar-da-conta' => autoridade_executar(static function () use ($a, $b): array {
                banco_query($b);
                return ['ok' => true, 'code' => 'OK', 'n' => autoridade_vinculo_encerrar_da_conta($a, 'conta mudou')];
            }),
            // [modo, escopo, simular]
            'modo' => array_diff_key(autoridade_modo_gravar($a, 'motivo de teste', $b, (bool)$c), ['ok' => 1]),
            'relacrar' => array_diff_key(autoridade_vinculo_relacrar($a), ['ok' => 1]),
            // [conta ou identidade, módulo, operação, canal]
            // A página aberta é a do próprio módulo.
            'autorizar' => (static function () use ($a, $b, $c, $passo): bool {
                $usuario = is_array($a) ? $a : ['id_usuarios' => $a];
                $GLOBALS['_GESTOR'] = ['usuario-id' => $usuario['id_usuarios'], 'modulo' => $b] + $GLOBALS['_GESTOR'];
                return admin_autorizar($usuario, $b, $c ?? false, $passo[4] ?? '');
            })(),
            // REQ-377. [função, argumentos, `$_GESTOR` da requisição, `$_ENV`]: cada chamada é uma requisição nova.
            'chamar' => (static function () use ($a, $b, $c, $passo) {
                autoridade_entrada_bibliotecas();
                foreach (['oauth2', 'autenticacao'] as $biblioteca) require_once CONN2FLOW_GESTOR_ROOT . "/bibliotecas/$biblioteca.php";
                $dados = ['banco', 'gestor', 'comunicacao', 'interface', 'usuario', 'formato', 'log', 'ip', 'seguranca', 'html', 'modelo', 'formulario', '2fa', 'oauth2'];
                unset($GLOBALS['_GESTOR']['distributed-context'], $GLOBALS['_GESTOR']['distributed-frame']);
                $GLOBALS['_GESTOR'] = ($c ?? []) + $GLOBALS['_GESTOR'] + ['bibliotecas-path' => CONN2FLOW_GESTOR_ROOT . '/bibliotecas/', 'development-env' => false, 'url-raiz' => '/', 'url-full-http' => 'https://teste.invalid/',
                    'variavel-global' => ['open' => '@[[', 'close' => ']]@', 'openText' => '[[', 'closeText' => ']]'],
                    'bibliotecas-dados' => array_combine($dados, array_map(static fn($b) => ["$b.php"], $dados)), 'logs-path' => $GLOBALS['pedido']['pasta'] . '/'];
                $_ENV = ($passo[4] ?? []) + $_ENV;
                admin_esquecer();
                return $a(...($b ?? []));
            })(),
            // [falha no envio]: SMTP simulado; cada mensagem vira uma linha de `correio.log`.
            'smtp' => (static function () use ($a): bool {
                require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/comunicacao.php';
                $GLOBALS['_CONFIG']['email'] = ['ativo' => true, 'server' => ['host' => 'smtp.invalid', 'user' => 'x', 'pass' => 'x', 'port' => 465, 'secure' => true], 'sender' => ['from' => 'de@example.invalid']];
                $GLOBALS['_GESTOR']['comunicacao-mailer-factory'] = static fn() => new class((bool)$a, $GLOBALS['pedido']['pasta']) extends PHPMailer\PHPMailer\PHPMailer {
                    public function __construct(private bool $falha, private string $pasta) { parent::__construct(true); }
                    public function send()
                    {
                        if ($this->falha) throw new PHPMailer\PHPMailer\Exception('recusado');
                        return file_put_contents($this->pasta . '/correio.log', json_encode([array_column($this->getToAddresses(), 0), $this->Subject, $this->Body]) . "\n", FILE_APPEND) > 0;
                    }
                };
                return true;
            })(),
            'trava-nome' => autoridade_trava_nome(),
            'canal' => (static function () use ($a, $b): string {
                $GLOBALS['_GESTOR'] = ($b ?? []) + $GLOBALS['_GESTOR'];
                return admin_canal($a);
            })(),
            'vinculo' => [admin_vinculo_ler($a), admin_vinculo_ativo($a)],
            'situacao' => array_map(static fn($conta) => $conta['vinculo'], autoridade_vinculos_situacao()),
            'segredo' => (static fn() => $GLOBALS['_CONFIG']['usuario-hash-password'] = $a)(),
            'sql' => banco_query($a) !== false,
            // REQ-444. [grupo, valores]: o que o `config.php` leria do `.env`.
            'config' => (static fn() => $GLOBALS['_CONFIG'][$a] = $b)(),
            'administradores' => autoridade_administradores(),
            'publicadores' => autoridade_publicadores(),
            'inventario' => array_column(array_map(static fn($p) => [$p['id'], implode(',', $p['avisos'])], autoridade_inventario()), 1, 0),
            'sensiveis' => autoridade_sensiveis_do_usuario($a),
            'acima' => autoridade_concessao_acima($a, $b, $c ?? []),
            'sensivel' => [autoridade_modulo_sensivel($a), autoridade_operacao_sensivel($b, $c ?? '')],
        };
    } catch (AutoridadeIndisponivelException $e) {
        $saida[] = 'EXCECAO';
    }
}
echo json_encode($saida, JSON_THROW_ON_ERROR);
