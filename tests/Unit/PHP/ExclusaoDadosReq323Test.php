<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * REQ-323: exclusão de dados do usuário (autoatendimento, callback da Meta, recibo sem PII e hooks).
 * Roda em processo separado: os dublês de hook não podem colidir com o `hooks.php` real.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ExclusaoDadosReq323Test extends TestCase
{
    private PDO $pdo;

    private static function registrarHooksNoGerenciador(): void
    {
        $validar = 'usuario.excluir-dados.validar';
        $executar = 'usuario.excluir-dados';
        $manager = HookManager::getInstance();
        $carregado = [$validar => true, $executar => true];
        (new ReflectionProperty(HookManager::class, 'loaded'))->setValue($manager, ['perfil-usuario' => $carregado, '*' => $carregado]);
        (new ReflectionProperty(HookManager::class, 'filters'))->setValue($manager, ['perfil-usuario' => [$validar => [[
            'callback' => static function ($valor, $contexto = null) use ($validar) {
                $GLOBALS['req323_hooks']['filtro'] = ['perfil-usuario', $validar, $contexto];
                return $GLOBALS['req323_hooks']['recusar'] ? ['permitido' => false, 'motivo' => 'assinatura-ativa'] : $valor;
            },
            'prioridade' => 10,
        ]]]]);
        (new ReflectionProperty(HookManager::class, 'actions'))->setValue($manager, ['perfil-usuario' => [$executar => [[
            'callback' => static function ($contexto = null) use ($executar) {
                $GLOBALS['req323_hooks']['acoes'][] = ['perfil-usuario', $executar, $contexto];
            },
            'prioridade' => 10,
        ]]]]);
    }

    protected function setUp(): void
    {
        global $_GESTOR;
        $GLOBALS['req323_hooks'] = ['filtro' => null, 'acoes' => [], 'recusar' => false];
        if (class_exists('HookManager', false)) {
            // Com a config completa (CI) o `config.php` já carregou o `hooks.php` real: os callbacks
            // do teste entram no HookManager, sem consultar a tabela `hooks`.
            self::registrarHooksNoGerenciador();
        } elseif (!function_exists('hook_apply_filters')) {
            eval('function hook_apply_filters(string $ns, string $ev, $valor, ...$args) {
                $GLOBALS["req323_hooks"]["filtro"] = [$ns, $ev, $args[0] ?? null];
                return $GLOBALS["req323_hooks"]["recusar"] ? ["permitido" => false, "motivo" => "assinatura-ativa"] : $valor;
            }
            function hook_do_action(string $ns, string $ev, ...$args) { $GLOBALS["req323_hooks"]["acoes"][] = [$ns, $ev, $args[0] ?? null]; }');
        }
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/usuario-exclusao.php';

        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec("CREATE TABLE usuarios_perfis (id_usuarios_perfis INTEGER PRIMARY KEY, id TEXT)");
        $this->pdo->exec("CREATE TABLE usuarios (id_usuarios INTEGER PRIMARY KEY, id_usuarios_perfis INTEGER, id TEXT, nome TEXT, nome_conta TEXT,
            primeiro_nome TEXT, nome_do_meio TEXT, ultimo_nome TEXT, usuario TEXT, email TEXT, senha TEXT, two_factor_secret TEXT,
            two_factor_enabled INTEGER, two_factor_type TEXT, two_factor_email_code TEXT, two_factor_email_expire TEXT,
            two_factor_recovery_codes TEXT, status TEXT, data_modificacao TEXT)");
        $this->pdo->exec("CREATE TABLE usuarios_provedores (usuario_id INTEGER, provider_name TEXT, provider_uid TEXT)");
        $this->pdo->exec("CREATE TABLE usuarios_tokens (id_usuarios INTEGER, pubID TEXT)");
        $this->pdo->exec("CREATE TABLE usuarios_api_tokens (id_usuarios INTEGER, status TEXT, data_modificacao TEXT)");
        $this->pdo->exec("CREATE TABLE usuarios_exclusoes (id_usuarios_exclusoes INTEGER PRIMARY KEY AUTOINCREMENT, confirmation_code TEXT UNIQUE,
            id_usuarios INTEGER, origem TEXT, status TEXT, referencia_hash TEXT, data_criacao TEXT, data_modificacao TEXT)");
        $this->pdo->exec("INSERT INTO usuarios_perfis VALUES (1, 'administradores'), (2, 'cloud-pro')");
        $hash = password_hash('segredo-forte', PASSWORD_DEFAULT);
        $insert = $this->pdo->prepare("INSERT INTO usuarios (id_usuarios, id_usuarios_perfis, id, nome, nome_conta, primeiro_nome, ultimo_nome, usuario, email, senha,
            two_factor_secret, two_factor_enabled, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'A')");
        $insert->execute([1, 1, 'admin', 'Admin', 'Admin', 'Ad', 'Min', 'admin', 'admin@site.test', $hash, 'S3', 1]);
        $insert->execute([7, 2, 'maria-souza', 'Maria Souza', 'Maria', 'Maria', 'Souza', 'maria', 'maria@exemplo.test', $hash, 'TOTP', 1]);
        $insert->execute([8, 2, 'joao', 'João', 'João', 'João', '', 'joao', 'joao@exemplo.test', '', null, 0]);
        $this->pdo->exec("INSERT INTO usuarios_provedores VALUES (7, 'meta', '1234567890'), (7, 'google', 'g-1')");
        $this->pdo->exec("INSERT INTO usuarios_tokens VALUES (7, 'sessao-a'), (7, 'sessao-b'), (1, 'sessao-admin')");
        $this->pdo->exec("INSERT INTO usuarios_api_tokens VALUES (7, 'A', NULL)");

        $pdo = $this->pdo;
        $admins = "SELECT id_usuarios FROM usuarios WHERE id_usuarios_perfis=1 AND status='A'";
        $_GESTOR['usuario-exclusao-db'] = [
            'consultar' => static fn(string $sql): array => $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC),
            'executar' => static fn(string $sql): int => (int)$pdo->exec($sql),
            'inserir' => static function (string $sql) use ($pdo) { $pdo->exec($sql); return (int)$pdo->lastInsertId(); },
            'escapar' => static fn(string $v): string => str_replace("'", "''", $v),
            // Dublê do contrato da trava (a real é provada em ContasPerfisReq405IntegracaoTest).
            'unico' => static fn(int $id): string => $pdo->query($admins)->fetchAll(PDO::FETCH_COLUMN) === [$id] ? 'last-admin' : '',
            'sob_trava' => static function (callable $corpo) use ($pdo, $admins): array {
                $pdo->beginTransaction();
                $r = $corpo();
                if ($r['ok'] && !$pdo->query($admins)->fetchAll()) $r = ['ok' => false, 'code' => 'ULTIMO_ADMINISTRADOR'];
                $r['ok'] ? $pdo->commit() : $pdo->rollBack();
                return $r;
            },
        ];
        $_GESTOR['usuario-exclusao-relogio'] = static fn(): int => strtotime('2026-12-02 12:00:00');
    }

    private function linha(string $sql): array|false
    {
        return $this->pdo->query($sql)->fetch(PDO::FETCH_ASSOC);
    }

    private static function assinar(array $dados, string $segredo, ?string $outroSegredo = null): string
    {
        $b64 = static fn(string $v): string => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
        $payload = $b64(json_encode($dados));
        return $b64(hash_hmac('sha256', $payload, $outroSegredo ?? $segredo, true)) . '.' . $payload;
    }

    public function testSignedRequestDaMetaValidaAssinaturaComHashEquals(): void
    {
        $dados = ['algorithm' => 'HMAC-SHA256', 'user_id' => '1234567890', 'issued_at' => 1767000000];
        $ok = usuario_exclusao_signed_request(self::assinar($dados, 'app-secret'), 'app-secret');
        self::assertTrue($ok['ok']);
        self::assertSame('1234567890', $ok['dados']['user_id']);

        $errado = usuario_exclusao_signed_request(self::assinar($dados, 'app-secret', 'outro'), 'app-secret');
        self::assertSame([false, 403, 'signature'], [$errado['ok'], $errado['http'], $errado['erro']]);
        self::assertSame(400, usuario_exclusao_signed_request('sem-ponto', 'app-secret')['http']);
        self::assertSame(400, usuario_exclusao_signed_request('a.b.c', 'app-secret')['http']);
        self::assertSame(400, usuario_exclusao_signed_request(self::assinar(['algorithm' => 'HMAC-SHA1', 'user_id' => '1'], 'app-secret'), 'app-secret')['http']);
        self::assertSame(400, usuario_exclusao_signed_request(self::assinar(['algorithm' => 'HMAC-SHA256'], 'app-secret'), 'app-secret')['http']);
        self::assertSame(403, usuario_exclusao_signed_request(self::assinar($dados, 'app-secret'), '')['http'], 'sem App Secret configurado');

        $fonte = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/bibliotecas/usuario-exclusao.php');
        self::assertStringContainsString('hash_equals($esperada, $assinaturaBin)', $fonte);
    }

    public function testAutoatendimentoAnonimizaLimpaVinculosEGravaReciboSemPii(): void
    {
        $r = usuario_exclusao_executar(7, 'self_service');
        self::assertTrue($r['ok']);
        self::assertTrue(usuario_exclusao_codigo_valido($r['code']));

        $u = $this->linha("SELECT * FROM usuarios WHERE id_usuarios=7");
        self::assertSame('D', $u['status']);
        self::assertSame('Usuário Excluído', $u['nome']);
        self::assertMatchesRegularExpression('/\Adeleted_7_[a-f0-9]{12}@anonymized\.invalid\z/', $u['email']);
        self::assertMatchesRegularExpression('/\Adeleted_7_[a-f0-9]{12}\z/', $u['usuario']);
        self::assertSame($u['usuario'], $u['id']);
        self::assertSame('', $u['senha']);
        self::assertNull($u['two_factor_secret']);
        self::assertSame(0, (int)$u['two_factor_enabled']);
        self::assertStringNotContainsString('Souza', json_encode($u));
        self::assertSame(0, (int)$this->linha("SELECT COUNT(*) n FROM usuarios_provedores WHERE usuario_id=7")['n']);
        self::assertSame(0, (int)$this->linha("SELECT COUNT(*) n FROM usuarios_tokens WHERE id_usuarios=7")['n']);
        self::assertSame(1, (int)$this->linha("SELECT COUNT(*) n FROM usuarios_tokens WHERE id_usuarios=1")['n'], 'sessões de outros ficam');
        self::assertSame('R', $this->linha("SELECT status FROM usuarios_api_tokens WHERE id_usuarios=7")['status']);

        $recibo = usuario_exclusao_recibo($r['code']);
        self::assertSame(['confirmation_code', 'status', 'data_criacao', 'data_modificacao'], array_keys($recibo));
        self::assertSame('concluida', $recibo['status']);
        self::assertSame('self_service', $this->linha("SELECT origem FROM usuarios_exclusoes")['origem']);
        self::assertNull(usuario_exclusao_recibo('nao-e-codigo'));
        self::assertNull(usuario_exclusao_recibo(str_repeat('a', 32)));
    }

    public function testHooksDeProjetoValidamEExecutam(): void
    {
        $r = usuario_exclusao_executar(7, 'self_service');
        $h = $GLOBALS['req323_hooks'];
        self::assertSame(['perfil-usuario', 'usuario.excluir-dados.validar'], array_slice($h['filtro'], 0, 2));
        self::assertSame(7, $h['filtro'][2]['id_usuarios']);
        self::assertCount(1, $h['acoes']);
        self::assertSame(['perfil-usuario', 'usuario.excluir-dados'], array_slice($h['acoes'][0], 0, 2));
        self::assertSame($r['code'], $h['acoes'][0][2]['confirmation_code']);
        self::assertSame('self_service', $h['acoes'][0][2]['origem']);

        // Projeto recusa: nada muda e não há recibo.
        $GLOBALS['req323_hooks'] = ['filtro' => null, 'acoes' => [], 'recusar' => true];
        $recusa = usuario_exclusao_executar(8, 'self_service');
        self::assertSame([false, 'assinatura-ativa'], [$recusa['ok'], $recusa['motivo']]);
        self::assertSame('A', $this->linha("SELECT status FROM usuarios WHERE id_usuarios=8")['status']);
        self::assertSame([], $GLOBALS['req323_hooks']['acoes']);
        self::assertSame(1, (int)$this->linha("SELECT COUNT(*) n FROM usuarios_exclusoes")['n']);
    }

    public function testUltimoAdministradorNaoSeExclui(): void
    {
        self::assertTrue(usuario_exclusao_ultimo_admin(1));
        self::assertFalse(usuario_exclusao_ultimo_admin(7));
        $r = usuario_exclusao_executar(1, 'self_service');
        self::assertSame([false, 'last-admin'], [$r['ok'], $r['motivo']]);
        self::assertSame('A', $this->linha("SELECT status FROM usuarios WHERE id_usuarios=1")['status']);

        // Com outro administrador ativo, a trava sai.
        $this->pdo->exec("UPDATE usuarios SET id_usuarios_perfis=1 WHERE id_usuarios=8");
        self::assertFalse(usuario_exclusao_ultimo_admin(1));
    }

    /** Sem anonimizar, nada é apagado e o retorno não é sucesso; a mesma referência retoma o recibo aberto. */
    public function testAnonimizacaoQueFalhaDevolveAContaEPodeSerRepetida(): void
    {
        $vinculos = fn() => $this->linha('SELECT COUNT(*) AS n FROM usuarios_provedores WHERE usuario_id=7')['n'];
        $antes = $vinculos();
        $executar = $GLOBALS['_GESTOR']['usuario-exclusao-db']['executar'];
        $GLOBALS['_GESTOR']['usuario-exclusao-db']['executar'] = static fn(string $sql) => str_contains($sql, "status='D'") ? false : $executar($sql);
        $referencia = ['referencia' => usuario_exclusao_referencia('meta', 'falha')];
        $falhou = usuario_exclusao_executar(7, 'meta_callback', $referencia);
        self::assertSame([false, 'receipt'], [$falhou['ok'], $falhou['motivo']]);
        self::assertSame(['A', $antes, 'em_andamento'], [$this->linha('SELECT status FROM usuarios WHERE id_usuarios=7')['status'], $vinculos(), $this->linha('SELECT status FROM usuarios_exclusoes')['status']]);

        $GLOBALS['_GESTOR']['usuario-exclusao-db']['executar'] = $executar;
        $ok = usuario_exclusao_executar(7, 'meta_callback', $referencia);
        self::assertSame([true, $falhou['code'], 'concluida', 1], [$ok['ok'], $ok['code'], $ok['status'], (int)$this->linha('SELECT COUNT(*) AS n FROM usuarios_exclusoes')['n']]);
        self::assertSame('D', $this->linha('SELECT status FROM usuarios WHERE id_usuarios=7')['status']);
    }

    public function testCallbackDaMetaEIdempotenteEFuncionaSemUsuario(): void
    {
        $ref = usuario_exclusao_referencia('meta', '1234567890');
        self::assertSame(7, usuario_exclusao_usuario_por_provedor('meta', '1234567890'));
        $a = usuario_exclusao_executar(7, 'meta_callback', ['referencia' => $ref, 'provedor' => 'meta']);
        self::assertTrue($a['ok']);
        // O vínculo foi apagado: a segunda chamada não acha o usuário, mas a referência devolve o mesmo recibo.
        self::assertSame(0, usuario_exclusao_usuario_por_provedor('meta', '1234567890'));
        $b = usuario_exclusao_executar(0, 'meta_callback', ['referencia' => $ref, 'provedor' => 'meta']);
        self::assertSame($a['code'], $b['code']);
        self::assertTrue($b['reaproveitado']);

        $desconhecido = usuario_exclusao_executar(0, 'meta_callback', ['referencia' => usuario_exclusao_referencia('meta', '999'), 'provedor' => 'meta']);
        self::assertTrue($desconhecido['ok']);
        self::assertSame('concluida', usuario_exclusao_recibo($desconhecido['code'])['status']);
        self::assertNull($this->linha("SELECT id_usuarios FROM usuarios_exclusoes WHERE confirmation_code='" . $desconhecido['code'] . "'")['id_usuarios']);
        self::assertStringNotContainsString('1234567890', json_encode($this->pdo->query('SELECT * FROM usuarios_exclusoes')->fetchAll()));
    }

    public function testContaSemSenhaLocalUsaFrase(): void
    {
        self::assertTrue(usuario_exclusao_tem_senha(usuario_exclusao_usuario(7)));
        self::assertFalse(usuario_exclusao_tem_senha(usuario_exclusao_usuario(8)));
        self::assertFalse(usuario_exclusao_tem_senha(['senha' => 'texto-puro']));
    }

    public function testRotasPaginasVariaveisEAdminEnvironment(): void
    {
        $ler = static fn(string $c): string => str_replace("\r\n", "\n", (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/' . $c));
        $api = $ler('controladores/api/api-auth.php');
        self::assertStringContainsString("case 'meta-data-deletion':", $api);
        self::assertStringContainsString("'confirmation_code' => \$resultado['code']", $api);
        self::assertStringContainsString("'url' => api_auth_meta_url_recibo(", $api);

        $perfil = $ler('modulos/perfil-usuario/perfil-usuario.php');
        self::assertStringContainsString("case 'excluir-conta': perfil_usuario_ajax_excluir_conta(); break;", $perfil);
        self::assertStringContainsString("case 'exclusao-de-dados': perfil_usuario_exclusao_de_dados(); break;", $perfil);
        self::assertStringContainsString('password_verify($senha', $perfil);

        $manifesto = json_decode($ler('modulos/perfil-usuario/perfil-usuario.json'), true);
        $caminhos = [];
        foreach (['pt-br', 'en'] as $lang) {
            $pagina = array_values(array_filter($manifesto['resources'][$lang]['pages'], static fn($p) => $p['id'] === 'exclusao-de-dados'))[0];
            self::assertTrue($pagina['without_permission']);
            $caminhos[$lang] = $pagina['path'];
            $html = $ler("modulos/perfil-usuario/resources/$lang/pages/exclusao-de-dados/exclusao-de-dados.html");
            foreach (['recibo', 'recibo-invalido'] as $bloco) self::assertStringContainsString("<!-- $bloco < -->", $html);
            $perfilHtml = $ler("modulos/perfil-usuario/resources/$lang/pages/perfil-usuario/perfil-usuario.html");
            foreach (['excluir-acao', 'excluir-bloqueado'] as $bloco) self::assertStringContainsString("<!-- $bloco < -->", $perfilHtml);
            $ids = array_column($manifesto['resources'][$lang]['variables'], 'id');
            preg_match_all('/@\[\[((?:privacy|data-deletion)-[a-z0-9_-]+)\]\]@/', $perfilHtml, $usadas);
            foreach ($usadas[1] as $id) self::assertContains($id, $ids, "$lang: $id");

            $env = $ler("modulos/admin-environment/resources/$lang/pages/admin-environment/admin-environment.html");
            $meta = substr($env, strpos($env, '<div id="auth-meta-section"'));
            self::assertStringContainsString('value="#oauth-meta-deletion-url#"', $meta);
            self::assertStringContainsString('value="#oauth-meta-deletion-callback#"', $meta);
            self::assertStringContainsString('data-oauth-copy="oauth-meta-deletion-callback"', $meta);
        }
        self::assertSame(['pt-br' => 'exclusao-de-dados/', 'en' => 'data-deletion/'], $caminhos);
        self::assertFileExists(CONN2FLOW_GESTOR_ROOT . '/db/migrations/20261202183000_create_usuarios_exclusoes_table.php');
    }
}
