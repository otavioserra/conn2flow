<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/Fixtures/CadastroHttpIsolado.php';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/administracao-vinculo.php';

/**
 * REQ-376 / BATCH-386: vínculo administrativo em Usuários › Editar, pela tela real.
 *
 * `operador` (perfil 1) e `p3` administram, `p4` é consumidor, `p5` é da equipe de `p1`. Quem tem vínculo é dito em cada teste.
 */
final class UsuariosVinculoReq376IntegracaoTest extends TestCase
{
    private const SENHA = 'OperadorReq376!';
    private const MOTIVO = 'Administra a loja <b>nova</b>';
    private const INSTALACAO = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    private ?CadastroHttpIsolado $app = null;
    private CadastroHttpVisitante $operador;
    private string $csrf = '';
    private int $eu = 0;

    protected function setUp(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) self::markTestSkipped('pdo_sqlite necessário');
    }

    protected function tearDown(): void
    {
        $this->app?->encerrar();
        $this->app = null;
    }

    public function testBlocoEAcaoSoParaOperadorVinculadoSobreOutraConta(): void
    {
        $this->iniciar([]);
        self::assertStringNotContainsString('data-admin-vinculo', $this->tela('p3'));
        $this->recusado('FORBIDDEN', 403, 'p3', 'conceder');

        $this->vincular($this->eu);
        self::assertStringNotContainsString('admin-vinculo', $this->tela('operador'));
        self::assertStringNotContainsString('admin-vinculo', $this->tela('p5'));
        foreach (['conceder', 'revogar'] as $acao) $this->recusado('AUTOACAO', 403, 'operador', $acao);
        $this->recusado('CONTA_INELEGIVEL', 422, 'p5', 'conceder');
        $this->recusado('CONTA_INELEGIVEL', 422, 'p4', 'conceder');
        $this->recusado('VINCULO_INEXISTENTE', 422, 'p3', 'revogar');

        $consumidor = $this->tela('p4');
        self::assertStringContainsString('Só uma conta ativa com perfil administrativo', $consumidor);
        self::assertStringNotContainsString('data-admin-vinculo-acao', $consumidor);
        self::assertStringNotContainsString('data-admin-vinculo-dialogo', $consumidor);
        self::assertStringContainsString('data-admin-vinculo-acao="administracao-conceder"', $this->tela('p3'));

        // Vínculo copiado de outra conta não vale para o operador.
        $this->escrita("UPDATE usuarios_administracao SET motivo='trocado no banco'");
        $this->recusado('FORBIDDEN', 403, 'p3', 'conceder');
    }

    public function testPedidoSemCsrfMotivoOuSenhaNaoMudaNada(): void
    {
        $this->iniciar(['operador']);
        $this->recusado('CSRF', 403, 'p3', 'conceder', csrf: '');
        $this->recusado('METODO_INVALIDO', 405, 'p3', 'conceder', metodo: 'GET');
        $this->recusado('MOTIVO_OBRIGATORIO', 422, 'p3', 'conceder', ['motivo' => 'curto']);
        $this->recusado('REGISTRO_INEXISTENTE', 422, 'p3', 'conceder', ['alvo' => '103 OR 1=1']);
        $this->recusado('FORMULARIO_OBSOLETO', 422, 'p3', 'conceder', ['ajaxRegistroId' => 'p4']);
        $this->recusado('REAUTH_REQUIRED', 403, 'p3', 'conceder', ['reautenticacao_senha' => '']);
        $this->recusado('REAUTH_INVALID', 403, 'p3', 'conceder', ['reautenticacao_senha' => 'errada']);

        // A confirmação recente de outra ação não dispensa a senha desta.
        self::assertSame('success', $this->pedir('p3', 'conceder')->json()['status']);
        $this->recusado('REAUTH_INVALID', 403, 'p3', 'revogar', ['reautenticacao_senha' => 'errada']);
        self::assertStringNotContainsString('@', $this->app->log('autoridade-administrativa'));
    }

    public function testConcedeRevogaEDesfazTudoSeFalhar(): void
    {
        $this->iniciar(['operador']);
        self::assertSame('success', $this->pedir('p3', 'conceder')->json()['status']);
        $linha = $this->vinculo(103);
        self::assertSame(['ativo', 'painel', (string)$this->eu, self::MOTIVO], [$linha['estado'], $linha['origem'], (string)$linha['id_usuarios_autor'], $linha['motivo']]);
        self::assertTrue(admin_lacre_confere($linha, 'somente-teste'));

        $tela = $this->tela('p3');
        foreach (['Vínculo administrativo concedido.', 'Vínculo ativo', 'Concedido no painel', 'Administra a loja &lt;b&gt;nova&lt;/b&gt;', date('d/m/Y'), 'data-admin-vinculo-acao="administracao-revogar"'] as $trecho) {
            self::assertTrue(str_contains($tela, $trecho) || str_contains($tela, trim((string)json_encode($trecho), '"')), $trecho);
        }
        self::assertStringNotContainsString('administracao-conceder', $tela);
        self::assertDoesNotMatchRegularExpression('/#admin-vinculo-[a-z]+#|@\[\[admin-link/', $tela);
        $this->recusado('VINCULO_EXISTENTE', 422, 'p3', 'conceder');

        $this->acessos(103);
        $this->escrita("CREATE TRIGGER falha BEFORE DELETE ON oauth2_tokens BEGIN SELECT RAISE(ABORT, 'falha'); END");
        $this->recusado('AUTORIDADE_INDISPONIVEL', 503, 'p3', 'revogar');
        $this->escrita('DROP TRIGGER falha');

        self::assertSame('success', $this->pedir('p3', 'revogar')->json()['status']);
        self::assertNull($this->vinculo(103));
        self::assertSame([0, 0, ['conteudo' => 'A', 'legado' => 'R', 'publica' => 'R']], $this->situacaoAcessos(103));
        // O perfil não muda, e a sessão do operador continua.
        self::assertSame(3, (int)$this->conta('p3')['id_usuarios_perfis']);
        self::assertStringContainsString('Sem vínculo', $this->tela('p3'));
    }

    /** O selo verde é só de quem administra de fato: registro adulterado ou conta que não administra mostram o porquê. */
    public function testTelaNaoMostraComoAtivoOVinculoQueNaoVale(): void
    {
        $this->iniciar(['operador', 'p3']);
        $conferir = function (string $selo, string $situacao, string $nota): void {
            $tela = $this->tela('p3');
            self::assertMatchesRegularExpression('~<span class="c2fc-selo c2fc-selo-' . $selo . '">' . $situacao . '</span>~', $tela);
            self::assertStringContainsString($nota, $tela);
            self::assertStringNotContainsString('Vínculo ativo', $tela);
            self::assertStringContainsString('data-admin-vinculo-acao="administracao-revogar"', $tela);
        };
        self::assertStringContainsString('<span class="c2fc-selo c2fc-selo-ativo">Vínculo ativo</span>', $this->tela('p3'));
        self::assertMatchesRegularExpression('~<dd class="text-slate-800">' . preg_quote(date('d/m/Y H', (int)$this->vinculo(103)['criado_em']), '~') . 'h\d{2}</dd>~', $this->tela('p3'));

        foreach (["status='I'" => "status='A'", 'id_usuarios_perfis=4' => 'id_usuarios_perfis=3'] as $muda => $volta) {
            $this->escrita("UPDATE usuarios SET $muda WHERE id='p3'");
            $conferir('inativo', 'Vínculo sem efeito', 'Este vínculo não vale agora: a conta está suspensa ou não tem perfil administrativo.');
            self::assertStringNotContainsString('administracao-conceder', $this->tela('p3'));
            $this->escrita("UPDATE usuarios SET $volta WHERE id='p3'");
        }

        $this->escrita("UPDATE usuarios_administracao SET motivo='trocado no banco' WHERE id_usuarios=103");
        $conferir('recusado', 'Vínculo inválido', 'não confere com a assinatura do servidor');
        self::assertStringNotContainsString('trocado no banco', $this->tela('p3'));
        self::assertStringContainsString('data-admin-vinculo-acao="administracao-conceder"', $this->tela('p3'));
    }

    /** Cada mudança que tira a conta da administração encerra o vínculo na mesma transação; nenhuma o devolve. */
    public function testMudancaDaContaEncerraENuncaDevolveOVinculo(): void
    {
        $this->iniciar(['operador', 'p3']);
        // Editar nome ou trocar entre perfis administrativos mantém.
        $this->editar('p3', ['nome_conta' => 'Conta Três']);
        $this->editar('p3', ['usuario-perfil' => '1']);
        $this->editar('p3', ['usuario-perfil' => '3']);
        self::assertNotNull($this->vinculo(103));

        // O encerramento falha: a conta também não muda.
        $this->escrita("CREATE TRIGGER falha BEFORE UPDATE ON usuarios_administracao BEGIN SELECT RAISE(ABORT, 'falha'); END");
        $this->acao('status', 'p3', 'I');
        $this->editar('p3', ['usuario-perfil' => '4']);
        self::assertSame(['A', 3], [$this->conta('p3')['status'], (int)$this->conta('p3')['id_usuarios_perfis']]);
        $this->escrita('DROP TRIGGER falha');

        $this->acao('status', 'p3', 'I');
        self::assertSame('I', $this->conta('p3')['status']);
        self::assertNull($this->vinculo(103));
        // Suspensão feita direto no banco deixou o vínculo: reativar pela tela o encerra.
        $this->vincular(103);
        $this->acao('status', 'p3', 'A');
        self::assertSame('A', $this->conta('p3')['status']);
        self::assertNull($this->vinculo(103));

        $this->vincular(103);
        $this->acessos(103);
        $this->editar('p3', ['usuario-perfil' => '4']);
        self::assertNull($this->vinculo(103));
        self::assertSame([0, 0, 'R'], [...array_slice($this->situacaoAcessos(103), 0, 2), $this->situacaoAcessos(103)[2]['publica']]);
        // Promover de novo não concede.
        $this->editar('p3', ['usuario-perfil' => '3']);
        self::assertSame(3, (int)$this->conta('p3')['id_usuarios_perfis']);
        self::assertNull($this->vinculo(103));

        $this->vincular(103);
        $this->acao('excluir', 'p3');
        self::assertNull($this->vinculo(103));
        self::assertSame(['conta excluída no painel', (string)$this->eu], array_map('strval', array_values($this->app->consultar(
            'SELECT motivo_encerramento, id_usuarios_encerrou FROM usuarios_administracao WHERE id_usuarios=103 ORDER BY id_usuarios_administracao DESC LIMIT 1')[0])));
    }

    /** Em bloqueio só conta quem tem vínculo: `p3` administra pelo perfil, mas não sustenta a instalação. */
    public function testUltimoAdministradorVinculadoFica(): void
    {
        $this->iniciar(['operador']);
        $this->app->env(['ADMIN_AUTORIZACAO_MODO' => 'bloqueio']);
        $this->acao('status', 'operador', 'I');
        $this->editar('operador', ['usuario-perfil' => '4']);
        self::assertSame(['A', 1], [$this->conta('operador')['status'], (int)$this->conta('operador')['id_usuarios_perfis']]);
        self::assertNotNull($this->vinculo($this->eu));
        self::assertStringContainsString('ultimo_administrador', $this->app->log('autoridade-administrativa'));
    }

    // ===== Apoio

    /** @param string[] $vinculados */
    private function iniciar(array $vinculados): void
    {
        $this->app = CadastroHttpIsolado::iniciar(['APP_ENV' => 'development', 'AUTH_API_ALLOWED_PROFILES' => '1', 'INSTALACAO_ID' => self::INSTALACAO], static function (PDO $banco): void {
            foreach (['usuarios', 'interface'] as $modulo) CadastroHttpIsolado::recursosPendentes($banco, $modulo);
            $banco->prepare("UPDATE usuarios SET senha = ?, id_usuarios_perfis = 1, id = 'operador' WHERE usuario = 'admin'")->execute([password_hash(self::SENHA, PASSWORD_DEFAULT)]);
            $usuario = $banco->query("SELECT * FROM usuarios WHERE usuario = 'admin'")->fetch(PDO::FETCH_ASSOC);
            foreach ([1 => [], 3 => [], 4 => [], 5 => ['id_usuarios_perfis' => 4, 'id_usuarios_pai' => 101]] as $n => $dados) {
                $pessoa = $dados + ['id_usuarios' => 100 + $n, 'id_usuarios_perfis' => $n, 'id' => 'p' . $n, 'nome' => 'Pessoa ' . $n, 'usuario' => 'pessoa' . $n, 'email' => "p$n@example.invalid"] + $usuario;
                $banco->prepare('INSERT INTO usuarios (' . implode(',', array_keys($pessoa)) . ') VALUES (' . rtrim(str_repeat('?,', count($pessoa)), ',') . ')')->execute(array_values($pessoa));
            }
        });
        $this->eu = (int)$this->conta('operador')['id_usuarios'];
        foreach ($vinculados as $id) $this->vincular((int)$this->conta($id)['id_usuarios']);
        $this->operador = $this->app->visitante('203.0.113.9');
        $this->operador->post('signin/', ['usuario' => 'admin', 'senha' => self::SENHA] + $this->operador->get('signin/')->campos('_gestor-form-logar'));
        $this->csrf = $this->operador->get('usuarios/')->csrf();
        self::assertNotSame('', $this->csrf, $this->app->log('servidor'));
    }

    /** O que a linha de comando gravaria. */
    private function vincular(int $id): void
    {
        $linha = admin_vinculo_linha(['id_usuarios' => $id, 'instalacao_id' => self::INSTALACAO, 'origem' => 'cli', 'motivo' => 'concedido para o teste'], 'somente-teste');
        $this->pdo()->prepare('INSERT INTO usuarios_administracao (' . implode(',', array_keys($linha)) . ') VALUES (' . rtrim(str_repeat('?,', count($linha)), ',') . ')')->execute(array_values($linha));
    }

    private function vinculo(int $id): ?array
    {
        return $this->app->consultar('SELECT * FROM usuarios_administracao WHERE id_usuarios = ? AND vigente = 1', [$id])[0] ?? null;
    }

    private function pedir(string $id, string $acao, array $campos = [], ?string $csrf = null, string $metodo = 'POST'): CadastroHttpResposta
    {
        return $this->operador->ajax('usuarios/editar/', 'administracao-' . $acao, $campos + ['ajaxRegistroId' => $id, 'alvo' => (string)$this->conta($id)['id_usuarios'],
            'motivo' => self::MOTIVO, 'reautenticacao_senha' => self::SENHA], $csrf ?? $this->csrf, $metodo);
    }

    private function recusado(string $code, int $http, string $id, string $acao, array $campos = [], ?string $csrf = null, string $metodo = 'POST'): void
    {
        $antes = $this->estado();
        $resposta = $this->pedir($id, $acao, $campos, $csrf, $metodo);
        self::assertSame($antes, $this->estado(), $code);
        self::assertSame($http, $resposta->status, $code . ' ' . $resposta->html);
        $json = $resposta->json();
        self::assertSame('error', $json['status']);
        self::assertStringContainsStringIgnoringCase($code, (string)$json['code']);
        // Texto próprio em português, sem código nem marcador.
        self::assertMatchesRegularExpression('/^\p{Lu}[^_@#]{15,}\.$/u', $json['message'], $code);
    }

    private function estado(): array
    {
        return array_map(fn($tabela) => $this->app->consultar("SELECT * FROM $tabela"), ['usuarios', 'usuarios_administracao', 'usuarios_api_tokens', 'oauth2_tokens'])
            + [9 => $this->app->consultar('SELECT id_usuarios, pubID FROM usuarios_tokens')];
    }

    private function acessos(int $id): void
    {
        $this->pdo()->exec("INSERT INTO usuarios_tokens (id_usuarios, pubID, expiration) VALUES ($id, 'sessao', " . (time() + 9000) . ')');
        $this->pdo()->exec("INSERT INTO oauth2_tokens (id_usuarios) VALUES ($id)");
        foreach (['publica' => ['["deploy"]', 2], 'conteudo' => ['["read","write"]', 2], 'legado' => ['[]', 0]] as $nome => [$escopos, $versao]) {
            $this->pdo()->prepare("INSERT INTO usuarios_api_tokens (id_usuarios, nome, token_prefix, token_hash, escopos, escopos_versao, status, data_criacao) VALUES (?, ?, ?, ?, ?, ?, 'A', '2026-12-01 00:00:00')")
                ->execute([$id, $nome, 'teste', hash('sha256', $nome . $id . random_int(0, PHP_INT_MAX)), $escopos, $versao]);
        }
    }

    /** @return array{0:int,1:int,2:array<string,string>} Sessões, OAuth e situação de cada PAT. */
    private function situacaoAcessos(int $id): array
    {
        return [count($this->app->consultar('SELECT 1 FROM usuarios_tokens WHERE id_usuarios = ?', [$id])), count($this->app->consultar('SELECT 1 FROM oauth2_tokens WHERE id_usuarios = ?', [$id])),
            array_column($this->app->consultar('SELECT nome, status FROM usuarios_api_tokens WHERE id_usuarios = ? ORDER BY nome', [$id]), 'status', 'nome')];
    }

    private function tela(string $id): string
    {
        $resposta = $this->operador->get('usuarios/editar/?id=' . $id);
        self::assertSame(200, $resposta->status, $id . ' ' . $resposta->local);

        return $resposta->html;
    }

    private function editar(string $id, array $campos): void
    {
        $dom = new DOMDocument();
        $html = $this->tela($id);
        @$dom->loadHTML('<?xml encoding="UTF-8">' . $html);
        $xpath = new DOMXPath($dom);
        $formulario = [];
        foreach ($xpath->query('//form[.//input[@name="_gestor-atualizar"]]//*[self::input or self::select][@name]') as $campo) {
            $formulario[$campo->getAttribute('name')] = $campo->nodeName === 'select' ? (string)$xpath->evaluate('string(.//option[@selected]/@value)', $campo) : $campo->getAttribute('value');
        }
        self::assertArrayNotHasKey('motivo', $formulario);
        $this->operador->post('usuarios/editar/', $campos + $formulario + ['_csrf_token' => $this->csrf]);
    }

    private function acao(string $acao, string $id, string $status = ''): void
    {
        $this->operador->get('usuarios/?' . http_build_query(['opcao' => $acao, 'id' => $id, 'status' => $status, '_csrf_token' => $this->csrf, 'redirect' => 'usuarios/']));
    }

    private function conta(string $id): array
    {
        return $this->app->consultar('SELECT * FROM usuarios WHERE id = ?', [$id])[0];
    }

    private function escrita(string $sql): void
    {
        $this->pdo()->exec($sql);
    }

    private function pdo(): PDO
    {
        $pdo = new PDO('sqlite:' . $this->app->banco(), null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('PRAGMA busy_timeout = 5000');

        return $pdo;
    }
}
