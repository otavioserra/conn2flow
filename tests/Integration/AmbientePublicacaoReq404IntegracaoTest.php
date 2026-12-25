<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/Fixtures/CadastroHttpIsolado.php';
require_once dirname(__DIR__) . '/Fixtures/AmbienteFormulario.php';
require_once CONN2FLOW_GESTOR_ROOT . '/vendor/autoload.php';

/**
 * REQ-404 / BATCH-414: quem concede e retira a publicação pela API, por HTTP no roteador real, e o efeito nos PATs.
 *
 * Semente do Core: #1 e #2 em inglês, #3 e #4 em PT-BR (administradores e consumidores). Instalação descartável.
 */
final class AmbientePublicacaoReq404IntegracaoTest extends TestCase
{
    private const SENHA = 'OperadorReq404!';
    private const ROTA = 'admin-environment/';
    /** O limite de requisições da API usa `ON DUPLICATE KEY`, que o SQLite não tem: só essa instrução é traduzida. */
    private const PRELUDIO = <<<'PHP'
<?php
banco_conectar();
$_BANCO['conexao'] = new class($_BANCO['conexao']) {
    public function __construct(private PDO $pdo) {}
    public function __call($nome, $args) { return $this->pdo->$nome(...$args); }
    public function query($sql) {
        // Com a marca `sem-commit`, o banco recusa a confirmação e outro processo muda o `.env` na mesma hora: não há como saber o que ficou.
        if ($sql === 'COMMIT' && is_file($GLOBALS['workspace'] . '/sem-commit') && unlink($GLOBALS['workspace'] . '/sem-commit')) {
            file_put_contents($GLOBALS['_GESTOR']['AUTH_PATH_SERVER'] . '.env', "OUTRO_PROCESSO=1\n", FILE_APPEND);
            throw new PDOException('COMMIT recusado pelo teste');
        }
        if (str_starts_with($sql, 'INSERT INTO api_rate_limits')) $sql = str_replace('ON DUPLICATE KEY UPDATE', 'ON CONFLICT DO UPDATE SET', $sql);
        return $this->pdo->query($sql);
    }
};
PHP;
    private ?CadastroHttpIsolado $app = null;
    private CadastroHttpVisitante $admin;
    private string $csrf = '';

    protected function setUp(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) self::markTestSkipped('pdo_sqlite necessário');
    }

    protected function tearDown(): void
    {
        $this->app?->encerrar();
        $this->app = null;
    }

    public function testTerOModuloNaoAutorizaNemAoProprioPerfilNemAOutro(): void
    {
        // Editor: tem o módulo Ambiente, não tem a operação. É o caso P1 do BATCH-401.
        $this->iniciar('1', 5);
        $this->recusado('FORBIDDEN', 403, ['auth_api_profiles_add' => '5']);
        $this->recusado('FORBIDDEN', 403, ['auth_api_profiles_add' => '4']);
        $this->recusado('FORBIDDEN', 403, ['auth_api_profiles_remove' => '1', 'auth_api_profiles_add' => '4']);
        // O restante da tela continua salvando para ele.
        self::assertSame('success', $this->salvar(['site_name' => 'Outro'])->json()['status']);
        $html = $this->admin->get(self::ROTA)->html;
        self::assertStringContainsString('Você não tem permissão para autorizar ou retirar perfis', $html);
        self::assertSame(0, preg_match('/class="auth-api-profile"(?![^>]*disabled)[^>]*>/', $html), 'chaves só mostram a situação');
        self::assertStringContainsString('motivo=forbidden', $this->app->log('autoridade-administrativa'));
    }

    public function testOperacaoNaoCadastradaOuInativaRecusa(): void
    {
        $this->iniciar('1', 1);
        // Com a operação em uso, o texto de quem não a tem é o geral; retirada de todos, a tela diz que só o servidor devolve.
        $soServidor = 'Nenhum perfil em uso tem a permissão de gerenciar a publicação pela API. Ela só pode ser devolvida no servidor.';
        self::assertStringNotContainsString($soServidor, $this->admin->get(self::ROTA)->html);
        $this->escrita()->exec("UPDATE usuarios_perfis_modulos_operacoes SET operacao='x-fora' WHERE operacao='gerenciar-publicacao-api'");
        $this->recusado('FORBIDDEN', 403, ['auth_api_profiles_add' => '4'], null, $soServidor);
        self::assertStringContainsString($soServidor, $this->admin->get(self::ROTA)->html);
        $this->escrita()->exec("UPDATE usuarios_perfis_modulos_operacoes SET operacao='gerenciar-publicacao-api' WHERE operacao='x-fora'");
        foreach (["UPDATE modulos_operacoes SET status='I' WHERE id='gerenciar-publicacao-api'", "DELETE FROM modulos_operacoes WHERE id='gerenciar-publicacao-api'"] as $sql) {
            $this->escrita()->exec($sql);
            $this->recusado('FORBIDDEN', 403, ['auth_api_profiles_add' => '4']);
        }
        $this->escrita()->exec('ALTER TABLE modulos_operacoes RENAME TO modulos_operacoes_fora');
        $this->recusado('AUTORIDADE_INDISPONIVEL', 503, ['auth_api_profiles_add' => '4']);
    }

    /** V10: na semente em PT-BR o administrador é o #3 e a lista padrão traz o #1. A tela mostra e não corrige. */
    public function testAdministradorForaDaListaNaoSeAutorizaEATelaMostraARevisao(): void
    {
        $this->iniciar('1', 3);
        $this->recusado('AUTOCONCESSAO', 403, ['auth_api_profiles_add' => '3']);
        $this->recusado('AUTOCONCESSAO', 403, ['auth_api_profiles_add' => '1']);
        $this->recusado('NAO_PUBLICADOR', 403, ['auth_api_profiles_add' => '4']);
        $html = $this->admin->get(self::ROTA)->html;
        self::assertStringContainsString('Só quem já pode publicar pela API', $html);
        self::assertStringContainsString('Administradores #3 pt-br: administra a instalação, mas não pode publicar', $html);
        self::assertStringContainsString('Só quem já pode publicar', $html);
        self::assertStringContainsString('manages the installation, but cannot publish', $this->admin->get('en/' . self::ROTA)->html);

        // Sem publicador nenhum: a tela explica o caminho pelo servidor e não abre nada.
        $this->app->env(['AUTH_API_ALLOWED_PROFILES' => '77']);
        $this->recusado('SEM_PUBLICADOR', 403, ['auth_api_profiles_add' => '4']);
        self::assertStringContainsString('esta tela não abre esse acesso', $this->admin->get(self::ROTA)->html);
        self::assertStringContainsString('#77', $this->admin->get(self::ROTA)->html);

        // O ajuste no servidor basta.
        $this->app->env(['AUTH_API_ALLOWED_PROFILES' => '3']);
        self::assertSame('success', $this->salvar(['auth_api_profiles_add' => '4'], true)->json()['status']);
    }

    public function testConcessaoLegitimaPedeSenhaEDeixaRastroSemSegredo(): void
    {
        $this->iniciar('1', 1);
        $versao = $this->versao();
        $this->recusado('REAUTH_REQUIRED', 403, ['auth_api_profiles_add' => '4'], '');
        $this->recusado('REAUTH_INVALID', 403, ['auth_api_profiles_add' => '4'], 'errada');
        $antigo = $this->emitir(4, 'antigo');
        $resposta = $this->salvar(['site_name' => 'Depois', 'auth_api_profiles_add' => '4'], true)->json();
        self::assertSame('success', $resposta['status']);
        self::assertSame(['1,2,4', 'Depois'], [$this->env()['AUTH_API_ALLOWED_PROFILES'], $this->env()['SITE_NAME']]);
        // A resposta traz a versão nova, senão o próximo Salvar da mesma tela seria recusado.
        self::assertStringContainsString('data-api-profiles-version="' . $this->versao() . '"', $resposta['apiProfiles']);
        self::assertNotSame($versao, $this->versao());
        self::assertStringContainsString('pode publicar, mas não é um perfil de administrador', $resposta['apiProfiles']);

        $log = $this->app->log('autoridade-administrativa');
        self::assertMatchesRegularExpression('/publicacao-alterada operador=\d+ incluir=2,4 retirar=-/', $log);
        foreach ([self::SENHA, 'errada', 'c2f_pat_', '@', 'Antes'] as $proibido) self::assertStringNotContainsString($proibido, $log);

        // PAT anterior não ganha a publicação; o emitido depois, sim. Leitura comum não muda.
        self::assertSame(403, $this->publicar($antigo));
        self::assertSame(200, $this->publicar($this->emitir(4, 'novo')));
        self::assertSame(200, $this->publicar($this->emitir(1, 'admin')));
    }

    public function testPerfilPadraoDoCadastroNaoEntraNaLista(): void
    {
        $this->iniciar('1', 1, true);
        $this->recusado('PADRAO_PUBLICA', 409, ['auth_api_profiles_add' => '4'], null, 'perfil padrão do cadastro');
    }

    /** REQ-430: o tema padrão é gravado no banco dentro da transação da publicação. Recusada depois disso, ele volta junto. */
    public function testTemaPadraoNoMesmoPedidoSegueODestinoDaPublicacao(): void
    {
        $tema = fn() => $this->escrita()->query("SELECT valor FROM variaveis WHERE modulo = '_sistema' AND grupo = 'aparencias' AND id = 'configuracao'")->fetchColumn();
        $this->iniciar('1', 1, true);
        $this->recusado('PADRAO_PUBLICA', 409, ['auth_api_profiles_add' => '4', 'theme_admin_default' => 'dark']);
        self::assertFalse($tema());

        $this->escrita()->exec('UPDATE usuarios_perfis SET padrao = NULL');
        self::assertSame('success', $this->salvar(['auth_api_profiles_add' => '4', 'theme_admin_default' => 'dark'], true)->json()['status']);
        self::assertSame('{"padrao":"dark"}', $tema());
        self::assertSame('1,2,4', $this->env()['AUTH_API_ALLOWED_PROFILES']);
    }

    /** BL-172: sem saber o que o banco guardou, a tela não diz "salvo" nem o erro comum; pede para recarregar e conferir. */
    public function testResultadoIncertoPedeParaConferir(): void
    {
        $this->iniciar('1', 1);
        $marca = dirname($this->app->banco()) . '/sem-commit';
        foreach (['' => ['auth_api_profiles_add', '4', 'O banco de dados não confirmou a gravação, e parte das configurações pode ter sido salva. Recarregue a página, confira os valores e salve de novo se precisar.'],
            'en/' => ['auth_api_profiles_remove', '4', 'The database did not confirm the save, and part of the settings may have been stored. Reload the page, check the values and save again if needed.']] as $idioma => [$campo, $perfil, $texto]) {
            touch($marca);
            $resposta = $this->salvar([$campo => $perfil, 'email_pass' => 'senha-de-teste'], true, $idioma);
            self::assertFileDoesNotExist($marca, 'o COMMIT não foi alcançado: ' . $resposta->html);
            self::assertSame(['error', $texto, 'ENV_WRITE_FAILED'], [$resposta->json()['status'], $resposta->json()['message'], $resposta->json()['code']]);
        }
        // A auditoria também não afirma que falhou: o `.env` ficou com a mudança.
        $log = $this->app->log('autoridade-administrativa') . $this->app->log('ambiente-segredos');
        self::assertMatchesRegularExpression('/publicacao-incerta operador=\d+ incluir=2,4 retirar=-/', $log);
        self::assertMatchesRegularExpression('/publicacao-incerta operador=\d+ incluir=- retirar=2,4/', $log);
        self::assertStringContainsString('resultado-incerto:trocou EMAIL_PASS', $log);
        self::assertStringNotContainsString('falhou-ao-gravar', $log);
        self::assertStringNotContainsString('publicacao-alterada', $log);
    }

    public function testFormularioObsoletoNaoGravaNada(): void
    {
        $this->iniciar('1', 1);
        $versao = $this->versao();
        self::assertSame('success', $this->salvar(['auth_api_profiles_add' => '4'], true)->json()['status']);
        // Segunda aba, aberta antes: não desfaz nem repete.
        foreach ([$versao, '', 'x', ['a']] as $velha) {
            $this->recusado('FORMULARIO_OBSOLETO', 409, ['auth_api_profiles_remove' => '4', 'auth_api_profiles_version' => $velha]);
        }
        // Outra seção da mesma aba velha segue salvando e não toca a lista.
        self::assertSame('success', $this->salvar(['site_name' => 'Aba dois'])->json()['status']);
        self::assertSame(['1,2,4', 'Aba dois'], [$this->env()['AUTH_API_ALLOWED_PROFILES'], $this->env()['SITE_NAME']]);
    }

    /** P2 do BATCH-401: sobrava um perfil sem ninguém e a API ficava fechada para todos. */
    public function testRetirarOUltimoPublicadorEfetivoERecusado(): void
    {
        $this->iniciar('1,2,4', 1);
        $this->escrita()->exec("UPDATE usuarios SET status='I' WHERE id_usuarios IN (102, 104)");
        $this->recusado('ULTIMO_PUBLICADOR', 409, ['auth_api_profiles_remove' => '1']);
        $this->escrita()->exec("UPDATE usuarios SET status='A' WHERE id_usuarios = 104");
        $this->escrita()->exec('UPDATE usuarios_perfis SET status=\'I\' WHERE id_usuarios_perfis = 4');
        $this->recusado('ULTIMO_PUBLICADOR', 409, ['auth_api_profiles_remove' => '1']);
        $this->escrita()->exec('UPDATE usuarios_perfis SET status=\'A\' WHERE id_usuarios_perfis = 4');
        self::assertSame('success', $this->salvar(['auth_api_profiles_remove' => '1'], true)->json()['status']);
        self::assertSame('2,4', $this->env()['AUTH_API_ALLOWED_PROFILES']);
    }

    public function testPatReavaliaContaPerfilListaEscopoERevogacaoACadaUso(): void
    {
        $this->iniciar('1,4', 1);
        $pat = $this->emitir(4, 'uso');
        self::assertSame(200, $this->publicar($pat));
        foreach ([
            ["UPDATE usuarios SET status='I' WHERE id_usuarios=104", "UPDATE usuarios SET status='A' WHERE id_usuarios=104", 401],
            ["UPDATE usuarios_perfis SET status='I' WHERE id_usuarios_perfis=4", "UPDATE usuarios_perfis SET status='A' WHERE id_usuarios_perfis=4", 401],
            ["UPDATE usuarios SET id_usuarios_perfis=2 WHERE id_usuarios=104", "UPDATE usuarios SET id_usuarios_perfis=4 WHERE id_usuarios=104", 403],
            ["UPDATE usuarios_api_tokens SET escopos='[\"read\"]' WHERE id_usuarios=104", "UPDATE usuarios_api_tokens SET escopos='[\"deploy\"]' WHERE id_usuarios=104", 403],
            ["UPDATE usuarios_api_tokens SET status='R' WHERE id_usuarios=104", "UPDATE usuarios_api_tokens SET status='A' WHERE id_usuarios=104", 401],
        ] as [$tira, $devolve, $status]) {
            $this->escrita()->exec($tira);
            self::assertSame($status, $this->publicar($pat), $tira);
            $this->escrita()->exec($devolve);
            self::assertSame(200, $this->publicar($pat), $devolve);
        }
        // Limite ilegível no `.env` fecha a publicação.
        $this->app->env(['AUTH_API_PROFILES_PAT_CUTOFF' => 'lixo']);
        self::assertSame(403, $this->publicar($pat));
        $this->app->env(['AUTH_API_PROFILES_PAT_CUTOFF' => null, 'AUTH_API_ALLOWED_PROFILES' => '1']);
        self::assertSame(403, $this->publicar($pat));
    }

    public function testPerfilDesativadoNaoEmiteChave(): void
    {
        $this->iniciar('1', 1);
        $total = fn() => (int)$this->app->consultar('SELECT COUNT(*) AS n FROM usuarios_api_tokens')[0]['n'];
        $gerar = fn() => $this->admin->ajax('perfil-usuario/', 'api-token-gerar', ['nome' => 'cli', 'escopos' => ['deploy'], 'reautenticacao_senha' => self::SENHA], $this->csrf);
        $antes = $total();
        self::assertSame(200, $gerar()->status);
        self::assertSame($antes + 1, $total(), 'com o perfil ativo a emissão continua');
        $this->escrita()->exec("UPDATE usuarios_perfis SET status='I' WHERE id_usuarios_perfis=1");
        $gerar();
        self::assertSame($antes + 1, $total());
    }

    // ===== Apoio

    /** @param bool $padrao Mantém o padrão do cadastro da semente (consumidores), que não pode publicar (REQ-413). */
    private function iniciar(string $lista, int $perfilDoOperador, bool $padrao = false): void
    {
        $this->app = CadastroHttpIsolado::iniciar(['APP_ENV' => 'development', 'SITE_NAME' => 'Antes', 'AUTH_API_ALLOWED_PROFILES' => $lista],
            static function (PDO $banco, string $workspace) use ($perfilDoOperador, $padrao): void {
                file_put_contents($workspace . '/preludio.php', self::PRELUDIO);
                CadastroHttpIsolado::recursosPendentes($banco, 'admin-environment');
                CadastroHttpIsolado::recursosPendentes($banco, 'interface');
                if (!$padrao) $banco->exec('UPDATE usuarios_perfis SET padrao = NULL');
                $banco->exec("INSERT INTO usuarios_perfis (id_usuarios_perfis, nome, id, language, status) VALUES (5, 'Editores', 'editores', 'pt-br', 'A')");
                $banco->exec("INSERT INTO usuarios_perfis_modulos (perfil, modulo) VALUES ('editores', 'admin-environment'), ('editores', 'dashboard')");
                $banco->prepare("UPDATE usuarios SET senha = ?, id_usuarios_perfis = ? WHERE usuario = 'admin'")->execute([password_hash(self::SENHA, PASSWORD_DEFAULT), $perfilDoOperador]);
                $usuario = $banco->query("SELECT * FROM usuarios WHERE usuario = 'admin'")->fetch(PDO::FETCH_ASSOC);
                foreach ([1, 2, 4] as $perfil) {
                    $pessoa = ['id_usuarios' => 100 + $perfil, 'id_usuarios_perfis' => $perfil, 'id' => 'p' . $perfil, 'usuario' => 'p' . $perfil, 'email' => "p$perfil@example.invalid"] + $usuario;
                    $banco->prepare('INSERT INTO usuarios (' . implode(',', array_keys($pessoa)) . ') VALUES (' . rtrim(str_repeat('?,', count($pessoa)), ',') . ')')->execute(array_values($pessoa));
                }
            });
        $this->admin = $this->app->visitante('203.0.113.1');
        $formulario = $this->admin->get('signin/')->campos('_gestor-form-logar');
        $this->admin->post('signin/', ['usuario' => 'admin', 'senha' => self::SENHA] + $formulario);
        $painel = $this->admin->get(self::ROTA);
        self::assertSame(200, $painel->status, $painel->local . $this->app->log('servidor'));
        $this->csrf = $painel->csrf();
        // O login recente já autoriza; a prova da senha precisa partir sem essa autorização.
        $this->escrita()->exec("DELETE FROM sessoes_variaveis WHERE variavel LIKE '%autorizacao-provisoria%'");
    }

    /** Recusa com o código e o status esperados, `.env` byte a byte igual e a parte comum também não gravada. */
    private function recusado(string $code, int $status, array $campos, ?string $senha = null, string $texto = ''): void
    {
        $antes = $this->bytes();
        $campos += ['site_name' => 'Não pode', 'auth_api_profiles_version' => $this->versao(), 'reautenticacao_senha' => $senha ?? self::SENHA];
        $resposta = $this->salvar($campos);
        self::assertSame([$status, 'error', $code], [$resposta->status, $resposta->json()['status'], $resposta->json()['code'] ?? ''], $resposta->html . json_encode($campos));
        self::assertNotSame('', $resposta->json()['message']);
        self::assertStringContainsString($texto, $resposta->json()['message']);
        self::assertSame($antes, $this->bytes());
    }

    private function salvar(array $campos, bool $completo = false, string $idioma = ''): CadastroHttpResposta
    {
        if ($completo) $campos += ['auth_api_profiles_version' => $this->versao(), 'reautenticacao_senha' => self::SENHA];

        return $this->admin->ajax($idioma . self::ROTA, 'salvar', AmbienteFormulario::salvar($campos, AmbienteFormulario::versoes($this->admin->get(self::ROTA)->html)), $this->csrf);
    }

    private function versao(): string
    {
        return preg_match('/data-api-profiles-version="([0-9a-f]{64})"/', $this->admin->get(self::ROTA)->html, $m) ? $m[1] : '';
    }

    private function emitir(int $perfil, string $serie): string
    {
        $pat = 'c2f_pat_sintetico' . $serie . $perfil . str_repeat('0', 30);
        $this->escrita()->prepare("INSERT INTO usuarios_api_tokens (id_usuarios, nome, token_prefix, token_hash, escopos, escopos_versao, status, data_criacao)
            VALUES (?, 'teste', 'c2f_pat_', ?, '[\"deploy\"]', 2, 'A', datetime('now'))")->execute([100 + $perfil, hash('sha256', $pat)]);

        return $pat;
    }

    /** Status de uma rota de projeto que só lê. */
    private function publicar(string $pat): int
    {
        $porta = (new ReflectionProperty(CadastroHttpIsolado::class, 'porta'))->getValue($this->app);
        file_get_contents('http://127.0.0.1:' . $porta . '/_api/project/conflicts', false, stream_context_create(['http' => ['ignore_errors' => true, 'timeout' => 60,
            'header' => ['Host: ' . $this->app->host, 'Authorization: Bearer ' . $pat, 'Connection: close']]]));

        return (int)substr(http_get_last_response_headers()[0], 9, 3);
    }

    private function bytes(): string
    {
        return (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/autenticacoes/' . $this->app->host . '/.env');
    }

    private function env(): array
    {
        return Dotenv\Dotenv::parse($this->bytes());
    }

    private function escrita(): PDO
    {
        $pdo = new PDO('sqlite:' . $this->app->banco(), null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('PRAGMA busy_timeout = 5000');

        return $pdo;
    }
}
