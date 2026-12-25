<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/Fixtures/CadastroHttpIsolado.php';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/2fa.php';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/usuario.php';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/api-crud.php';

/**
 * REQ-379 / BATCH-389 — ações sensíveis do titular exigem senha confirmada há pouco, no servidor, e a conta não perde o
 * último meio de entrada.
 *
 * Por HTTP no roteador real. A disputa entre duas remoções usa processos próprios, em SQLite e, com `C2F_TEST_MARIADB`
 * (`host;usuario;senha;banco` descartável), em MariaDB.
 */
final class CentralSegurancaPerfilReq379IntegracaoTest extends TestCase
{
    private const SENHA = "Operador'Req379!";
    private const ROTA = 'perfil-usuario/';
    private const SOCIAIS = ['AUTH_METHOD_GOOGLE_ACTIVE' => 'true', 'AUTH_METHOD_GOOGLE_TESTED' => 'true', 'AUTH_METHOD_META_ACTIVE' => 'true', 'AUTH_METHOD_META_TESTED' => 'true'];

    private ?CadastroHttpIsolado $app = null;
    private string $csrf = '';
    private string $arquivo = '';

    protected function tearDown(): void
    {
        $this->app?->encerrar();
        $this->app = null;
        if ($this->arquivo !== '') foreach (['', '-wal', '-shm'] as $sufixo) @unlink($this->arquivo . $sufixo);
    }

    public function testEmitirChaveExigeSenhaRecenteEMostraOSegredoUmaVez(): void
    {
        $admin = $this->entrar('admin');
        $pedido = ['nome' => 'cli', 'escopos' => ['read'], 'expiracao' => '30'];
        $this->recusado($admin, 'api-token-gerar', $pedido, 'REAUTH_REQUIRED');
        $this->recusado($admin, 'api-token-gerar', $pedido + ['reautenticacao_senha' => 'errada'], 'REAUTH_INVALID');
        self::assertSame(0, $this->total('usuarios_api_tokens'));

        $criada = $admin->ajax(self::ROTA, 'api-token-gerar', $pedido + ['reautenticacao_senha' => self::SENHA], $this->csrf);
        $json = $criada->json();
        self::assertSame('success', $json['status'], $criada->html);
        self::assertStringContainsString('no-store', $criada->cabecalho('Cache-Control'));
        self::assertMatchesRegularExpression('~^Válida até \d{2}/\d{2}/\d{4}~u', $json['validade']);
        $tela = $admin->get(self::ROTA)->html;
        self::assertStringNotContainsString($json['token'], $tela);
        self::assertStringNotContainsString('#api-tokens', $tela);

        // Dentro do prazo não pede de novo; vencida, pede.
        self::assertSame('success', $admin->ajax(self::ROTA, 'api-token-gerar', $pedido, $this->csrf)->json()['status']);
        $this->sql("UPDATE sessoes_variaveis SET valor=json_set(valor, '$.em', 1) WHERE variavel='usuario-autorizacao-provisoria'");
        $this->recusado($admin, 'api-token-gerar', $pedido, 'REAUTH_REQUIRED');
        self::assertSame(2, $this->total('usuarios_api_tokens'));
    }

    public function testSenhaErradaRepetidaEncerraASessao(): void
    {
        $admin = $this->entrar('admin');
        $errada = ['nome' => 'cli', 'escopos' => ['read'], 'reautenticacao_senha' => 'errada'];
        $this->recusado($admin, 'api-token-gerar', $errada, 'REAUTH_INVALID');
        $this->recusado($admin, 'seguranca-social-desvincular', ['provider' => 'google', 'reautenticacao_senha' => 'errada'], 'REAUTH_INVALID');
        $this->recusado($admin, 'seguranca-2fa-desativar', ['senha' => 'errada', 'codigo' => '000000'], 'REAUTH_BLOCKED');
        self::assertSame(0, $this->total('usuarios_tokens'), 'o contador é um só para todas as ações');
    }

    public function testSegundoFatorExigeSenhaParaLigarEDesligar(): void
    {
        $admin = $this->entrar('admin');
        self::assertSame(1, preg_match('/secret=([A-Z2-7]{16,})/', $admin->get(self::ROTA . '?configurar-seguranca=sim')->html, $m));
        $ligar = ['metodo' => 'app', 'codigo' => self::totp($m[1])];
        $this->recusado($admin, 'seguranca-2fa-ativar', $ligar, 'REAUTH_REQUIRED');
        self::assertSame(0, (int)$this->conta('admin')['two_factor_enabled']);
        self::assertSame('success', $admin->ajax(self::ROTA, 'seguranca-2fa-ativar', ['reautenticacao_senha' => self::SENHA] + $ligar, $this->csrf)->json()['status']);

        // Desligar pede a senha sempre, mesmo com a confirmação de agora há pouco; e o código continua obrigatório.
        $desligar = ['codigo' => self::totp($m[1], 1)]; // REQ-377: o da ativação já foi usado.
        $this->recusado($admin, 'seguranca-2fa-desativar', $desligar, 'REAUTH_REQUIRED');
        $this->recusado($admin, 'seguranca-2fa-desativar', $desligar + ['senha' => 'errada'], 'REAUTH_INVALID');
        self::assertSame('error', $admin->ajax(self::ROTA, 'seguranca-2fa-desativar', ['senha' => self::SENHA, 'codigo' => 'xxxxxx'], $this->csrf)->json()['status']);
        self::assertSame(1, (int)$this->conta('admin')['two_factor_enabled']);
        self::assertSame('success', $admin->ajax(self::ROTA, 'seguranca-2fa-desativar', $desligar + ['senha' => self::SENHA], $this->csrf)->json()['status']);
        self::assertSame(0, (int)$this->conta('admin')['two_factor_enabled']);
    }

    public function testDesvincularExigeSenhaESoAtingeAPropriaConta(): void
    {
        $admin = $this->entrar('admin', self::SOCIAIS);
        $this->vincular(1, 'google');
        $this->vincular(102, 'google');
        $this->recusado($admin, 'seguranca-social-desvincular', ['provider' => 'google'], 'REAUTH_REQUIRED');
        self::assertSame(2, $this->total('usuarios_provedores'));
        $ok = $admin->ajax(self::ROTA, 'seguranca-social-desvincular', ['provider' => 'google', 'usuario_id' => 102, 'reautenticacao_senha' => self::SENHA], $this->csrf);
        self::assertSame('success', $ok->json()['status'], $ok->html);
        self::assertSame([['usuario_id' => 102]], $this->app->consultar('SELECT usuario_id FROM usuarios_provedores'));
    }

    /** O meio precisa existir na conta E estar aceito na instalação: senha com o login por senha desligado não conta. */
    public function testUltimoMeioValidoNaoSaiDaConta(): void
    {
        $admin = $this->entrar('admin', self::SOCIAIS);
        $this->vincular(1, 'google', 'g-1');
        $this->vincular(1, 'google', 'g-2');
        $this->vincular(1, 'meta');
        $remover = fn(string $provider) => $admin->ajax(self::ROTA, 'seguranca-social-desvincular', ['provider' => $provider, 'reautenticacao_senha' => self::SENHA], $this->csrf);

        // Meta cadastrada, mas sem teste válido na instalação. Dois Google contam como um meio: saem juntos.
        $this->app->env(['AUTH_METHOD_PASSWORD_ACTIVE' => 'false', 'AUTH_METHOD_META_TESTED' => 'false']);
        $recusa = $remover('google');
        self::assertSame([409, 'ULTIMO_MEIO'], [$recusa->status, $recusa->json()['code'] ?? 'sem código']);
        self::assertStringContainsString('único meio', $recusa->json()['message']);
        self::assertSame(3, $this->total('usuarios_provedores'));

        $this->app->env(['AUTH_METHOD_META_TESTED' => 'true']);
        self::assertSame('success', $remover('google')->json()['status']);
        self::assertSame('ULTIMO_MEIO', $remover('meta')->json()['code']);
        self::assertSame(1, $this->total('usuarios_provedores'));

        // Sem conseguir ler os vínculos, nada sai.
        $this->sql('ALTER TABLE usuarios_provedores RENAME COLUMN provider_name TO fora');
        self::assertSame(503, $remover('meta')->status);
        self::assertSame(1, $this->total('usuarios_provedores'));
        $this->sql('ALTER TABLE usuarios_provedores RENAME COLUMN fora TO provider_name');
        $this->app->env(['AUTH_METHOD_PASSWORD_ACTIVE' => 'true']);
        self::assertSame('success', $remover('meta')->json()['status'], 'a senha voltou a valer');
    }

    public function testContaSemSenhaRecebeOCaminhoParaCriarUma(): void
    {
        $admin = $this->entrar('admin', self::SOCIAIS);
        $this->vincular(1, 'google');
        $this->sql("UPDATE usuarios SET senha='' WHERE id_usuarios=1");
        foreach (['api-token-gerar' => ['nome' => 'x', 'escopos' => ['read']], 'seguranca-social-desvincular' => ['provider' => 'google'], 'seguranca-2fa-ativar' => ['codigo' => '1']] as $opcao => $campos) {
            $json = $this->recusado($admin, $opcao, $campos, 'REAUTH_UNAVAILABLE');
            self::assertStringContainsString('href="/forgot-password/"', $json['message']);
        }
        self::assertSame(200, $admin->get('forgot-password/')->status, 'o caminho abre com a sessão atual');
        self::assertSame(1, $this->total('usuarios_provedores'));
    }

    public function testChaveDeOutroTitularNaoERevogadaEAPropriaCaiNaHora(): void
    {
        $admin = $this->entrar('admin');
        $minha = $this->chave(1, '["read"]', 2);
        $alheia = $this->chave(102, '["read"]', 2);
        $revogar = fn(int $id) => $admin->ajax(self::ROTA, 'api-token-revogar', ['id' => $id, 'id_usuarios' => 102], $this->csrf)->json()['status'];
        self::assertSame('error', $revogar($alheia));
        self::assertSame('success', $revogar($minha));
        self::assertSame('success', $revogar($minha), 'repetir não é erro');
        self::assertSame([$minha => 'R', $alheia => 'A'], array_column($this->app->consultar('SELECT id_usuarios_api_tokens AS id, status FROM usuarios_api_tokens'), 'status', 'id'));
    }

    public function testListaMostraValidadeEscopoEfetivoEAviso(): void
    {
        $admin = $this->entrar('admin');
        $legado = $this->chave(1, '["read"]', null);
        $publica = $this->chave(1, '["deploy"]', 2, '2099-12-31 10:00:00');
        $leitura = $this->chave(1, '["read"]', 2, null, '#id# <b>');
        $this->chave(102, '["read"]', 2, null, 'da-bia');

        $this->sql("INSERT INTO usuarios_tokens (id_usuarios, pubID, pubIDValidation, expiration, ip, user_agent, data_criacao) VALUES (1, 'outra', 'x', 4000000000, '203.0.113.9', 'x', '" . date('Y-m-d H:i:s') . "')");

        $html = $admin->get(self::ROTA)->html;
        self::assertStringNotContainsString('da-bia', $html);
        $linha = static function (int $id) use (&$html): string {
            self::assertSame(1, preg_match('~<tr data-token-id="' . $id . '">.*?</tr>~s', $html, $m));
            return $m[0];
        };
        // A chave antiga mostra o que foi gravado, que é o que o motor dos módulos padrão aplica; o resto vai no aviso.
        self::assertSame(['read'], self::escopos($linha($legado)));
        self::assertStringContainsString('ela ainda pode usar: Leitura, Escrita, Publicação.', $linha($legado));
        $antiga = ['id_usuarios' => 1, 'api_token' => true, 'escopos_versao' => null, 'scope' => 'read'];
        self::assertSame([true, false, true], [api_crud_escopo_permite($antiga, false), api_crud_escopo_permite($antiga, true), usuario_api_escopo_permite($antiga, 'write')]);
        self::assertStringContainsString('Sem expiração', $linha($legado));
        self::assertStringContainsString('Acesso amplo', $linha($publica));
        self::assertStringContainsString('31/12/2099', $linha($publica));
        self::assertStringNotContainsString('data-token-aviso', $linha($leitura));
        self::assertStringContainsString('Revogar: #id# &lt;b&gt;"', $linha($leitura));
        self::assertStringContainsString('Este dispositivo continua conectado', $html);

        // O perfil deixou de publicar: a chave continua gravada com o escopo, mas já não o usa.
        $this->app->env(['AUTH_API_PROFILES_PAT_CUTOFF' => 'u1:' . $publica]);
        $html = $admin->get(self::ROTA)->html;
        self::assertStringNotContainsString('title="deploy"', $linha($publica) . $linha($legado));
        self::assertStringContainsString('Nenhum: o seu perfil', $linha($publica));
        self::assertStringContainsString('ela ainda pode usar: Leitura, Escrita.', $linha($legado));

        $ingles = $admin->get('en/' . self::ROTA)->html;
        foreach (['Expires at', 'Never expires', 'it can still use: Read, Write.', 'This device stays connected', 'Confirm your password'] as $texto) self::assertStringContainsString($texto, $ingles);
    }

    public function testConfirmacaoDuplicadaNaSessaoNaoDispensaASenha(): void
    {
        $admin = $this->entrar('admin');
        $admin->ajax(self::ROTA, 'api-token-gerar', ['nome' => 'x', 'escopos' => ['read'], 'reautenticacao_senha' => self::SENHA], $this->csrf);
        $this->sql("INSERT INTO sessoes_variaveis (id_sessoes, variavel, valor) SELECT id_sessoes, variavel, valor FROM sessoes_variaveis WHERE variavel='usuario-autorizacao-provisoria'");
        $this->recusado($admin, 'seguranca-2fa-desativar', ['codigo' => '000000'], 'REAUTH_REQUIRED');
        self::assertSame(0, $this->confirmacoes());
    }

    public function testPerfilSemEmissaoAindaVeERevogaAChaveAtiva(): void
    {
        $admin = $this->entrar('admin');
        $id = $this->chave(1, '["read"]', 2);
        $this->app->env(['AUTH_API_ALLOWED_PROFILES' => '99']);
        $html = $admin->get(self::ROTA)->html;
        foreach (['data-token-id="' . $id . '"', 'id="perfil-aba-api-tokens"', '?aba=api-tokens', 'não está autorizado a emitir'] as $texto) self::assertStringContainsString($texto, $html);
        foreach (['btn-api-token-novo', 'api-token-form', 'emissao'] as $texto) self::assertStringNotContainsString($texto, $html);

        $gerar = $admin->ajax(self::ROTA, 'api-token-gerar', ['nome' => 'x', 'escopos' => ['read'], 'reautenticacao_senha' => self::SENHA], $this->csrf)->json();
        self::assertSame(['error', false, 1], [$gerar['status'], isset($gerar['token']), $this->total('usuarios_api_tokens')]);
        self::assertSame('success', $admin->ajax(self::ROTA, 'api-token-revogar', ['id' => $id], $this->csrf)->json()['status']);
        self::assertStringNotContainsString('id="perfil-aba-api-tokens"', $admin->get(self::ROTA)->html, 'sem chave ativa, a aba some');
    }

    public function testChaveNaoGravadaNaoEMostrada(): void
    {
        $admin = $this->entrar('admin');
        $this->sql("CREATE TRIGGER recusa BEFORE INSERT ON usuarios_api_tokens BEGIN SELECT RAISE(ABORT, 'teste'); END");
        $json = $admin->ajax(self::ROTA, 'api-token-gerar', ['nome' => 'x', 'escopos' => ['read'], 'reautenticacao_senha' => self::SENHA], $this->csrf)->json();
        self::assertSame(['error', false], [$json['status'], isset($json['token'])]);
    }

    public function testAreaRestritaContaATentativaAntesDeConferirASenha(): void
    {
        $admin = $this->entrar('admin');
        $consulta = 'redirect=' . urlencode(self::ROTA) . '&mudar-nome=sim';
        $enviar = fn(string $senha) => $admin->post('restrict-area/', ['senha' => $senha, '_gestor-restrict-area-atualizar' => '1',
            '_gestor-restrict-area-querystring' => $consulta, '_csrf_token' => $this->csrf])->local;
        $contador = fn() => $this->app->consultar('SELECT senha_incorreta_tentativas AS n FROM usuarios_tokens')[0]['n'] ?? null;

        self::assertStringEndsWith('/restrict-area/?' . $consulta, $enviar('errada'));
        self::assertSame([1, 0], [(int)$contador(), $this->confirmacoes()]);
        self::assertStringContainsString('\u003Cb\u003E2\u003C\/b\u003E tentativas', $admin->get('restrict-area/?' . $consulta)->html, 'o aviso vai no JSON da página');
        self::assertStringEndsWith('/' . self::ROTA . '?mudar-nome=sim', $enviar(self::SENHA));
        self::assertSame([null, 1], [$contador(), $this->confirmacoes()]);

        // Como ficam os pedidos simultâneos: os outros já gastaram o limite, então nem a senha certa passa.
        $this->sql('UPDATE usuarios_tokens SET senha_incorreta_tentativas=3');
        self::assertStringEndsWith('/signin/', $enviar(self::SENHA));
        self::assertSame([0, 0], [$this->total('usuarios_tokens'), $this->confirmacoes()]);
    }

    public static function motores(): array
    {
        return ['sqlite' => ['sqlite'], 'mariadb' => ['mariadb']];
    }

    /** Google e Meta são os únicos meios. Duas remoções ao mesmo tempo: só uma passa. */
    #[DataProvider('motores')]
    public function testDuasRemocoesSimultaneasNaoDeixamAContaSemEntrada(string $motor): void
    {
        if ($motor === 'mariadb') {
            $partes = explode(';', (string)getenv('C2F_TEST_MARIADB'));
            if (count($partes) !== 4) self::markTestSkipped('MariaDB descartável não informado (C2F_TEST_MARIADB)');
            if (!preg_match('/^c2f_onda\d+_/', $partes[3])) self::fail('Banco sem nome descartável');
            $banco = ['tipo' => 'mysqli'] + array_combine(['host', 'usuario', 'senha', 'nome'], $partes);
            $conexao = new mysqli(...$partes);
        } else {
            $this->arquivo = str_replace('\\', '/', (string)realpath(sys_get_temp_dir())) . '/c2f_onda4_b_' . bin2hex(random_bytes(6)) . '.sqlite';
            $banco = ['tipo' => 'sqlite', 'nome' => $this->arquivo];
            $conexao = new PDO('sqlite:' . $this->arquivo, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $conexao->query('PRAGMA journal_mode=WAL');
        }
        foreach (['DROP TABLE IF EXISTS usuarios', 'DROP TABLE IF EXISTS usuarios_provedores',
            'CREATE TABLE usuarios (id_usuarios INTEGER PRIMARY KEY, senha VARCHAR(255), email VARCHAR(80), status CHAR(1))',
            'CREATE TABLE usuarios_provedores (usuario_id INTEGER, provider_name VARCHAR(20), provider_uid VARCHAR(40))',
            "INSERT INTO usuarios VALUES (1, '', 'a@example.invalid', 'A')",
            "INSERT INTO usuarios_provedores VALUES (1, 'google', 'g'), (1, 'meta', 'm')"] as $sql) $conexao->query($sql);

        $inicio = microtime(true) + 1.0;
        $codigos = $processos = [];
        foreach (['google' => [0, 800000], 'meta' => [0.3, 0]] as $provider => [$atraso, $pausa]) {
            $pedido = json_encode(['banco' => $banco, 'inicio' => $inicio + $atraso, 'provider' => $provider, 'pausa' => $pausa]);
            $processos[$provider] = [proc_open([PHP_BINARY, dirname(__DIR__) . '/Fixtures/MeioEntradaReq379Processo.php', $pedido], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes), $pipes];
        }
        foreach ($processos as $provider => [$processo, $pipes]) {
            $linhas = explode("\n", trim((string)stream_get_contents($pipes[1])));
            $codigos[$provider] = end($linhas) . stream_get_contents($pipes[2]);
            proc_close($processo);
        }
        self::assertSame(['google' => '"OK"', 'meta' => '"ULTIMO_MEIO"'], $codigos);
        $resta = $conexao->query('SELECT provider_name FROM usuarios_provedores');
        self::assertSame([['meta']], $resta instanceof PDOStatement ? $resta->fetchAll(PDO::FETCH_NUM) : $resta->fetch_all());
    }

    // ===== Apoio

    private function entrar(string $usuario, array $env = []): CadastroHttpVisitante
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) self::markTestSkipped('pdo_sqlite necessário');
        $this->app = CadastroHttpIsolado::iniciar($env, static function (PDO $banco): void {
            CadastroHttpIsolado::recursosPendentes($banco, 'perfil-usuario');
            foreach (['pt-br', 'en'] as $idioma) {
                $base = CONN2FLOW_GESTOR_ROOT . "/modulos/perfil-usuario/resources/$idioma/";
                foreach (['seguranca', 'sessoes', 'api-tokens'] as $id) {
                    $banco->prepare('UPDATE componentes SET html=? WHERE id=? AND language=?')
                        ->execute([file_get_contents($base . "components/perfil-usuario-$id/perfil-usuario-$id.html"), "perfil-usuario-$id", $idioma]);
                }
                $banco->prepare("UPDATE paginas SET html=? WHERE id='perfil-usuario' AND language=?")->execute([file_get_contents($base . 'pages/perfil-usuario/perfil-usuario.html'), $idioma]);
            }
            // O Core grava e confere a senha escapada; o apóstrofo prova que as duas pontas concordam.
            $banco->prepare("UPDATE usuarios SET senha=?, id_usuarios_perfis=1 WHERE usuario='admin'")->execute([password_hash(str_replace("'", "''", self::SENHA), PASSWORD_BCRYPT, ['cost' => 4])]);
        });
        $visitante = $this->app->visitante('203.0.113.7');
        $visitante->post('signin/', ['usuario' => $usuario, 'senha' => self::SENHA] + $visitante->get('signin/')->campos('_gestor-form-logar'));
        $tela = $visitante->get(self::ROTA);
        self::assertSame(200, $tela->status, $this->app->log('servidor'));
        $this->csrf = $tela->csrf();

        return $visitante;
    }

    private function recusado(CadastroHttpVisitante $visitante, string $opcao, array $campos, string $codigo): array
    {
        $resposta = $visitante->ajax(self::ROTA, $opcao, $campos, $this->csrf);
        $json = $resposta->json();
        self::assertSame([403, 'error', $codigo], [$resposta->status, $json['status'], $json['code'] ?? 'sem código'], $opcao);
        self::assertNotSame('', $json['message']);
        self::assertArrayNotHasKey('token', $json);

        return $json;
    }

    private function vincular(int $usuario, string $provider, string $uid = ''): void
    {
        $this->sql("INSERT INTO usuarios_provedores (usuario_id, provider_name, provider_uid) VALUES ($usuario, '$provider', '" . ($uid ?: "uid-$usuario") . "')");
    }

    private function chave(int $usuario, string $escopos, ?int $versao, ?string $expiracao = null, string $nome = 'chave'): int
    {
        $hash = bin2hex(random_bytes(32));
        $this->sql("INSERT INTO usuarios_api_tokens (id_usuarios, nome, token_hash, token_prefix, escopos, escopos_versao, status, expiracao, data_criacao)
            VALUES ($usuario, '$nome', '$hash', 'c2f_pat_x', '$escopos', " . ($versao ?? 'NULL') . ", 'A', " . ($expiracao ? "'$expiracao'" : 'NULL') . ", '2026-01-01 00:00:00')");

        return (int)$this->app->consultar('SELECT id_usuarios_api_tokens AS id FROM usuarios_api_tokens WHERE token_hash=?', [$hash])[0]['id'];
    }

    private static function escopos(string $linha): array
    {
        preg_match_all('/title="([a-z:]+)"/', $linha, $m);

        return $m[1];
    }

    private function confirmacoes(): int
    {
        return (int)$this->app->consultar("SELECT COUNT(*) AS n FROM sessoes_variaveis WHERE variavel='usuario-autorizacao-provisoria'")[0]['n'];
    }

    private function total(string $tabela): int
    {
        return (int)$this->app->consultar("SELECT COUNT(*) AS total FROM $tabela")[0]['total'];
    }

    private function conta(string $usuario): array
    {
        return $this->app->consultar('SELECT * FROM usuarios WHERE usuario=?', [$usuario])[0];
    }

    private function sql(string $sql): void
    {
        $pdo = new PDO('sqlite:' . $this->app->banco(), null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('PRAGMA busy_timeout = 5000');
        $pdo->exec($sql);
    }

    private static function totp(string $segredo, int $mais = 0): string
    {
        return two_factor_hotp($segredo, (int)floor(time() / 30) + $mais);
    }
}
