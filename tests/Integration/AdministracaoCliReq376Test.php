<?php
declare(strict_types=1);

use Conn2Flow\Cli\Console\Application;
use Conn2Flow\Cli\Console\Input;
use Conn2Flow\Cli\Console\Output;
use Phinx\Config\Config;
use Phinx\Migration\Manager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;

require_once dirname(__DIR__) . '/Fixtures/AutoridadeBancoIsolado.php';
require_once CONN2FLOW_GESTOR_ROOT . '/vendor/autoload.php';

/** REQ-376 / BATCH-386: executável da administração numa instalação descartável, com `config.php`, banco e `.env` reais. */
final class AdministracaoCliReq376Test extends TestCase
{
    use AutoridadeBancoIsolado {
        montar as private montarBase;
        tearDown as private limparBase;
    }

    private const MIGRATION = '20261223210000_create_usuarios_administracao_table.php';
    private const DOMINIO = 'admin-cli.invalid';
    private const MOTIVO = '--motivo=motivo de teste';

    private static string $raiz = '';

    public static function setUpBeforeClass(): void
    {
        self::$raiz = str_replace('\\', '/', (string)realpath(sys_get_temp_dir())) . '/c2f_onda5_f_' . bin2hex(random_bytes(6));
        foreach (['bibliotecas/PHPMailer/src', 'controladores/administracao', 'vendor', 'logs', 'migrations', 'modulos/modulo-do-projeto', 'modulos/usuarios'] as $pasta) mkdir(self::$raiz . '/' . $pasta, 0700, true);
        foreach (['config.php', 'controladores/administracao/administracao-vinculos.php'] as $arquivo) copy(CONN2FLOW_GESTOR_ROOT . '/' . $arquivo, self::$raiz . '/' . $arquivo);
        foreach (['/bibliotecas/', '/bibliotecas/PHPMailer/src/'] as $pasta) {
            foreach (glob(CONN2FLOW_GESTOR_ROOT . $pasta . '*.php') as $arquivo) copy($arquivo, self::$raiz . $pasta . basename($arquivo));
        }
        // Outro teste do mesmo processo pode já ter carregado a classe da migration.
        file_put_contents(self::$raiz . '/migrations/' . self::MIGRATION, "<?php if (!class_exists('CreateUsuariosAdministracaoTable', false)) require_once "
            . var_export(CONN2FLOW_GESTOR_ROOT . '/db/migrations/' . self::MIGRATION, true) . ';');
        file_put_contents(self::$raiz . '/vendor/autoload.php', '<?php return require ' . var_export(CONN2FLOW_GESTOR_ROOT . '/vendor/autoload.php', true) . ';');
        foreach (['modulo-do-projeto', 'usuarios'] as $modulo) file_put_contents(self::$raiz . "/modulos/$modulo/$modulo.json", '{}');
    }

    public static function tearDownAfterClass(): void
    {
        self::apagar(self::$raiz);
    }

    protected function tearDown(): void
    {
        self::apagar(self::$raiz . '/autenticacoes');
        $this->limparBase();
    }

    #[DataProvider('motores')]
    public function testInventarioMostraSemGravar(string $motor): void
    {
        $this->montar($motor);
        self::assertSame(0, $this->cli('conceder', '--usuario=10', self::MOTIVO, '--confirmar')[0]);
        $this->sql("INSERT INTO usuarios_api_tokens (id_usuarios_api_tokens, id_usuarios, status, token_hash, escopos, escopos_versao) VALUES
            (60,10,'A','hash-secreto','[]',NULL), (61,11,'A','hash-secreto','[\"deploy\"]',2), (62,11,'A','hash-secreto','[\"read\"]',2), (63,11,'R','hash-secreto','[\"deploy\"]',2)");
        $dia = intdiv(time(), 86400) * 86400;
        $this->sql("INSERT INTO api_rate_limits (route, subject, window_start, request_count) VALUES ('OBS:web:usuarios:sem-vinculo','conta:11',$dia,3),
            ('OBS:web:usuarios:sem-vinculo','conta:13'," . ($dia - 86400) . ",2), ('OBS:web:usuarios:sem-vinculo','conta:12'," . ($dia - 864000) . ",9), ('USO:GET:x','conta:11',$dia,5)");
        // Conta criada depois do vínculo (numeração reaproveitada) e vínculo de conta que não existe mais.
        $this->sql("UPDATE usuarios SET data_criacao='" . date('Y-m-d H:i:s', time() + 7200) . "', nome='pessoa@example.invalid' WHERE id_usuarios=10");
        $this->sql("INSERT INTO usuarios_administracao (uid, id_usuarios, instalacao_id, estado, vigente, origem, motivo, criado_em, versao, lacre) VALUES ('orfao',99,'x','ativo',1,'cli','x',1,1,'x')");

        $antes = $this->retrato();
        [$codigo, $dados, $bruto] = $this->cli('inventario', '--com-nomes');
        self::assertSame(0, $codigo, $bruto);
        self::assertSame(1, substr_count($bruto, "\n"));
        [$codigo, , $texto] = $this->executar(['--dominio=' . self::DOMINIO, '--acao=inventario']);
        self::assertSame(0, $codigo);
        self::assertSame($antes, $this->retrato());

        self::assertSame([[10, 'ativo', 'mantem', 'como-hoje'], [11, 'ausente', 'perde', 'como-hoje']],
            array_map(static fn($c) => [$c['conta'], $c['vinculo'], $c['em_bloqueio'], $c['agora']], $dados['contas']));
        self::assertSame([10], $dados['utilizaveis']);
        self::assertSame([[15, 10, ['admin-environment'], ['gerenciar-publicacao-api']]], array_map('array_values', $dados['membros']));
        self::assertSame([[60, 10, true, true, 'ativo'], [61, 11, false, false, 'ausente']], array_map('array_values', $dados['pats']));
        self::assertSame(['modulo-do-projeto'], $dados['modulos_sem_classe']);
        self::assertSame([['observada', 'web', 'usuarios', 'sem-vinculo', 5, [11, 13]]], array_map('array_values', $dados['recusas']));
        self::assertSame([[10, ['anterior-a-conta']], [99, ['conta-inexistente', 'outra-instalacao', 'lacre-invalido']]],
            array_map(static fn($v) => [$v['conta'], $v['problemas']], $dados['vinculos_a_rever']));
        foreach (['@', 'hash-secreto', 'segredo-do-servidor'] as $proibido) self::assertStringNotContainsString($proibido, $bruto . $texto);
        self::assertStringContainsString('conta 11 | administradores | vínculo ausente', $texto);
        self::assertStringContainsString('ambiente do servidor web', $texto);
    }

    /**
     * REQ-434: o projeto declara `C` no manifesto; `S` declarado só conta quando o filtro em vigor o entrega. Só `C` exato vale,
     * e módulo cadastrado sem manifesto continua na lista. O filtro passa pela tabela `hooks`, como numa instalação.
     */
    #[DataProvider('motores')]
    public function testClasseDeclaradaNoManifestoSaiDaListaSemClasse(string $motor): void
    {
        $this->montar($motor);
        $this->sql('DROP TABLE IF EXISTS hooks');
        $this->sql('CREATE TABLE hooks (id_hooks INTEGER, modulo VARCHAR(80), plugin VARCHAR(80), namespace VARCHAR(80), evento VARCHAR(80), callback VARCHAR(80), tipo VARCHAR(10), prioridade INTEGER, projeto INTEGER, status CHAR(1), habilitado INTEGER)');
        $this->sql("INSERT INTO hooks VALUES (1,NULL,NULL,'autoridade-administrativa','itens-sensiveis','itens_sensiveis_de_teste','filter',10,1,'A',1)");
        $this->sql("INSERT INTO modulos (id, language, status) VALUES ('so-no-banco','pt-br','A'), ('com-c','pt-br','A')");
        $classes = ['com-c' => '"C"', 'com-s-no-filtro' => '"S"', 'com-s-sem-filtro' => '"S"', 'com-p' => '"P"', 'minuscula' => '"c"', 'lista' => '["C"]', 'quebrado' => '"C",,',
            'menus' => '"S"', 'dashboard' => '"S"', 'ftp' => '"S"', 'forms' => '"C"']; // no mapa do Core: C, P, S e C
        mkdir(self::$raiz . '/project/hooks/controllers', 0700, true);
        file_put_contents(self::$raiz . '/project/hooks/hooks.json', '{"controllers":{"autoridade-administrativa":"teste.php"}}');
        file_put_contents(self::$raiz . '/project/hooks/controllers/teste.php', "<?php function itens_sensiveis_de_teste(\$itens) { \$itens['modulos'][] = 'com-s-no-filtro'; return \$itens; }");
        try {
            foreach ($classes as $id => $classe) {
                mkdir(self::$raiz . '/modulos/' . $id);
                file_put_contents(self::$raiz . "/modulos/$id/$id.json", '{"versao":"1.0.0","classe_administrativa":' . $classe . '}');
            }
            [$codigo, $dados, $bruto] = $this->cli('inventario');
        } finally {
            foreach (array_keys($classes) as $id) self::apagar(self::$raiz . '/modulos/' . $id);
            self::apagar(self::$raiz . '/project');
            $this->sql('DROP TABLE hooks');
        }
        self::assertSame(0, $codigo, $bruto);
        self::assertSame(['com-p', 'com-s-sem-filtro', 'dashboard', 'lista', 'menus', 'minuscula', 'modulo-do-projeto', 'quebrado', 'so-no-banco'], $dados['modulos_sem_classe']);
    }

    public function testDominioErradoNaoCaiEmOutraPasta(): void
    {
        $this->montar('sqlite');
        $antes = $this->retrato();
        foreach (['outro.invalid', '../' . self::DOMINIO, ''] as $dominio) {
            [$codigo, $dados] = $this->executar(['--dominio=' . $dominio, '--acao=conceder', '--usuario=10', self::MOTIVO, '--confirmar', '--json']);
            self::assertSame([2, false], [$codigo, $dados['ok']], $dominio);
        }
        self::assertSame($antes, $this->retrato());
    }

    #[DataProvider('motores')]
    public function testCodigosDeSaida(string $motor): void
    {
        $this->montar($motor);
        $antes = $this->retrato(false);
        foreach ([
            [2, 'USO', ['conceder', '--usuario=dez', self::MOTIVO]],
            [2, 'USO', ['conceder', '--usuario=10', self::MOTIVO, '--confirmar=nao']],
            [2, 'USO', ['conceder', '--usuario=10', self::MOTIVO, '--ultimo']],
            [2, 'USO', ['inexistente']],
            [2, 'MOTIVO_OBRIGATORIO', ['conceder', '--usuario=10', '--confirmar']],
            [2, 'CONFIRMACAO_NECESSARIA', ['conceder', '--usuario=10', self::MOTIVO]],
            [2, 'MODO_INVALIDO', ['modo', '--modo=desligado']],
            [2, 'USO', ['relacrar', '--confirmar']],
            [1, 'CONTA_INELEGIVEL', ['conceder', '--usuario=13', self::MOTIVO, '--confirmar']],
            [1, 'VINCULO_INEXISTENTE', ['revogar', '--usuario=10', self::MOTIVO, '--confirmar']],
        ] as [$codigo, $code, $argumentos]) {
            [$obtido, $dados, $bruto] = $this->cli(...$argumentos);
            self::assertSame([$codigo, $code], [$obtido, $dados['code'] ?? $bruto], implode(' ', $argumentos));
        }
        self::assertSame($antes, $this->retrato(false));

        [$codigo, $dados] = $this->cli('conceder', '--usuario=10', '--motivo-b64=' . base64_encode('ação de "teste" 100%'), '--confirmar');
        self::assertSame([0, true], [$codigo, $dados['instalacao_criada']]);
        self::assertSame('ação de "teste" 100%', $this->linhas('SELECT motivo FROM usuarios_administracao')[0]['motivo']);
        self::assertSame([1, 'VINCULO_EXISTENTE'], [($r = $this->cli('conceder', '--usuario=10', self::MOTIVO, '--confirmar'))[0], $r[1]['code']]);
        self::assertSame([1, 'ULTIMO_ADMINISTRADOR'], [($r = $this->cli('revogar', '--usuario=10', self::MOTIVO, '--confirmar'))[0], $r[1]['code']]);
        self::assertSame(0, $this->cli('revogar', '--usuario=10', self::MOTIVO, '--confirmar', '--ultimo')[0]);
        $this->sql('DROP TABLE usuarios_perfis');
        self::assertSame([3, 'AUTORIDADE_INDISPONIVEL'], [($r = $this->cli('inventario'))[0], $r[1]['code']]);
    }

    #[DataProvider('motores')]
    public function testModoRecusadoNaoTocaOEnvEVoltaSemBanco(string $motor): void
    {
        $this->montar($motor);
        $env = $this->lerEnv();
        [$codigo, $dados] = $this->cli('modo', '--modo=bloqueio', self::MOTIVO, '--confirmar');
        self::assertSame([1, 'SEM_ADMINISTRADOR_UTILIZAVEL', $env], [$codigo, $dados['code'], $this->lerEnv()]);

        $this->cli('conceder', '--usuario=10', self::MOTIVO, '--confirmar');
        $env = $this->lerEnv();
        foreach (['--somente=', '--somente', '--somente=11,99'] as $lista) {
            [$codigo, $dados] = $this->cli('modo', '--modo=bloqueio', self::MOTIVO, $lista, '--confirmar');
            self::assertSame([1, 'CONTA_INEXISTENTE'], [$codigo, $dados['code']], $lista);
        }
        [$codigo, $dados] = $this->cli('modo', '--modo=bloqueio', self::MOTIVO);
        self::assertSame([2, 'CONFIRMACAO_NECESSARIA', [11], [10]], [$codigo, $dados['code'], $dados['perdem'], $dados['utilizaveis']]);
        self::assertSame($env, $this->lerEnv());

        [$codigo, , $texto] = $this->executar(['--dominio=' . self::DOMINIO, '--acao=modo', '--modo=bloqueio', self::MOTIVO, '--somente=11,13', '--confirmar']);
        self::assertSame(0, $codigo);
        self::assertStringContainsString('bloqueio parcial, só nas contas 11, 13', $texto);
        self::assertStringContainsString('não está protegida', $texto);
        [, $dados] = $this->cli('modo');
        self::assertSame(['bloqueio', true, [11, 13]], [$dados['modo']['modo'], $dados['modo']['parcial'], $dados['modo']['contas']]);
        self::assertSame(['como-hoje', 'bloqueada'], array_column($this->cli('inventario')[1]['contas'], 'agora'));

        // Emergência: banco fora do ar.
        file_put_contents($this->arquivoEnv(), preg_replace('/^DB_(DATABASE|HOST)=.*$/m', 'DB_$1=/nao/existe', $this->lerEnv()));
        self::assertSame(0, $this->cli('modo', '--modo=observacao')[0]);
        self::assertStringContainsString('ADMIN_AUTORIZACAO_MODO=observacao', $this->lerEnv());
    }

    /** REQ-377: recuperar o segundo fator só pelo servidor, com simulação, sem mexer em senha, perfil, vínculo nem política. */
    #[DataProvider('motores')]
    public function testRecuperaOSegundoFatorDeQuemAdministra(string $motor): void
    {
        $this->montar($motor);
        foreach (['usuarios ADD two_factor_recovery_codes TEXT', 'usuarios ADD two_factor_email_code VARCHAR(80)', 'usuarios ADD two_factor_ultimo_passo BIGINT', 'historico ADD alteracao_txt TEXT'] as $coluna) $this->sql("ALTER TABLE $coluna");
        $this->sql('DROP TABLE IF EXISTS variaveis');
        $this->sql('CREATE TABLE variaveis (id VARCHAR(80), language VARCHAR(10), modulo VARCHAR(80), valor TEXT)');
        $this->sql("INSERT INTO variaveis VALUES ('two-factor-mail-recuperado','pt-br','perfil-usuario','Segundo fator retirado.')");
        $this->cli('conceder', '--usuario=10', self::MOTIVO, '--confirmar');
        $this->sql("UPDATE usuarios SET two_factor_enabled=1, two_factor_type='app', two_factor_secret='SEGREDOTOTP', two_factor_recovery_codes='[\"hash-a\",\"hash-b\"]', two_factor_ultimo_passo=5 WHERE id_usuarios IN (10,12)");
        $this->sql("UPDATE usuarios SET senha='" . password_hash('Teste377!', PASSWORD_BCRYPT, ['cost' => 4]) . "' WHERE id_usuarios=10");
        $this->sql('DELETE FROM usuarios_tokens');
        foreach (['usuarios_tokens', 'oauth2_tokens'] as $tabela) $this->sql("INSERT INTO $tabela (id_usuarios) VALUES (10), (12)");
        $this->sql("INSERT INTO usuarios_api_tokens (id_usuarios_api_tokens, id_usuarios, status, escopos, escopos_versao) VALUES (60,10,'A','[\"read\"]',2), (61,10,'R','[\"read\"]',2), (62,12,'A','[\"read\"]',2)");

        [, $dados, $bruto] = $this->cli('inventario');
        self::assertSame([['app', 2, true], ['nenhum', 0, false]], array_map(static fn($c) => [$c['fator'], $c['codigos'], $c['senha_local']], $dados['contas']));
        self::assertFalse($dados['segundo_fator']['ligada']);
        self::assertStringContainsString('segundo fator: app, 2 código(s)', $this->executar(['--dominio=' . self::DOMINIO, '--acao=inventario'])[2]);
        foreach (['SEGREDOTOTP', 'hash-a'] as $proibido) self::assertStringNotContainsString($proibido, $bruto);

        $antes = $this->retrato(false);
        foreach ([
            [2, 'CONFIRMACAO_NECESSARIA', ['--usuario=10', self::MOTIVO]],
            [2, 'MOTIVO_OBRIGATORIO', ['--usuario=10', '--confirmar']],
            [2, 'USO', ['--usuario=10', self::MOTIVO, '--confirmar', '--ultimo']],
            [1, 'SEM_FATOR', ['--usuario=11', self::MOTIVO, '--confirmar']],
            [1, 'CONTA_SEM_ADMINISTRACAO', ['--usuario=12', self::MOTIVO, '--confirmar']],
            [1, 'REGISTRO_INEXISTENTE', ['--usuario=99', self::MOTIVO, '--confirmar']],
        ] as [$codigo, $code, $argumentos]) {
            [$obtido, $dados, $bruto] = $this->cli('recuperar-2fa', ...$argumentos);
            self::assertSame([$codigo, $code], [$obtido, $dados['code'] ?? $bruto], implode(' ', $argumentos));
        }
        self::assertSame($antes, $this->retrato(false));

        $conta = fn() => $this->linhas('SELECT * FROM usuarios WHERE id_usuarios=10')[0];
        $era = $conta();
        [$codigo, $dados, $bruto] = $this->cli('recuperar-2fa', '--usuario=10', '--motivo=perdeu o <celular>', '--confirmar');
        self::assertSame([0, 1, 0, false], [$codigo, $dados['pats'], $dados['pats_revogados'], $dados['aviso_enviado']], $bruto);
        self::assertStringContainsString('está desligada', implode(' ', $dados['avisos']));
        $ficou = $conta();
        self::assertSame([0, null, null, null, null], [(int)$ficou['two_factor_enabled'], $ficou['two_factor_secret'], $ficou['two_factor_type'], $ficou['two_factor_recovery_codes'], $ficou['two_factor_ultimo_passo']]);
        foreach (['senha', 'id_usuarios_perfis', 'status', 'email'] as $campo) self::assertSame($era[$campo], $ficou[$campo]);
        foreach (['usuarios_tokens', 'oauth2_tokens'] as $tabela) self::assertSame([12], array_map('intval', array_column($this->linhas("SELECT id_usuarios FROM $tabela"), 'id_usuarios')), $tabela);
        self::assertSame(['A', 'R', 'A'], array_column($this->linhas('SELECT status FROM usuarios_api_tokens WHERE id_usuarios_api_tokens>59 ORDER BY id_usuarios_api_tokens'), 'status'));
        self::assertSame('ativo', $this->cli('inventario')[1]['contas'][0]['vinculo']);
        self::assertStringEndsWith('perdeu o &lt;celular&gt;', $this->linhas("SELECT alteracao_txt FROM historico WHERE alteracao='two-factor'")[0]['alteracao_txt']);

        // Suspeita de invasão: as chaves de API caem junto, só as desta conta. Com a política ligada, o aviso muda.
        $this->sql("UPDATE usuarios SET two_factor_enabled=1, two_factor_type='app' WHERE id_usuarios=10");
        file_put_contents($this->arquivoEnv(), $this->lerEnv() . "AUTH_2FA_ADMIN_REQUIRED=true\n");
        [$codigo, $dados] = $this->cli('recuperar-2fa', '--usuario=10', self::MOTIVO, '--confirmar', '--revogar-pats');
        self::assertSame([0, 0, 1, true], [$codigo, $dados['pats'], $dados['pats_revogados'], $dados['segundo_fator']['ligada']]);
        self::assertStringContainsString('terá de configurar o aplicativo', implode(' ', $dados['avisos']));
        self::assertSame(['R', 'R', 'A'], array_column($this->linhas('SELECT status FROM usuarios_api_tokens WHERE id_usuarios_api_tokens>59 ORDER BY id_usuarios_api_tokens'), 'status'));

        // Conta já sem fator: as chaves ativas ainda caem, sem mexer nas sessões nem mandar e-mail. Sem chave ativa, nada a fazer (abaixo).
        $this->sql("UPDATE usuarios_api_tokens SET status='A' WHERE id_usuarios=10");
        $this->sql("INSERT INTO usuarios_tokens (id_usuarios) VALUES (10)");
        $chaves = count($this->linhas("SELECT * FROM usuarios_api_tokens WHERE id_usuarios=10"));
        self::assertSame([1, 'SEM_FATOR'], [($r = $this->cli('recuperar-2fa', '--usuario=10', self::MOTIVO, '--confirmar'))[0], $r[1]['code']]);
        [$codigo, $dados, $bruto] = $this->cli('recuperar-2fa', '--usuario=10', self::MOTIVO, '--confirmar', '--revogar-pats');
        self::assertSame([0, 0, $chaves, false], [$codigo, $dados['pats'], $dados['pats_revogados'], $dados['aviso_enviado']], $bruto);
        self::assertStringContainsString('Só as chaves de API', $dados['mensagem']);
        self::assertSame([0, 1, 1], [count($this->linhas("SELECT * FROM usuarios_api_tokens WHERE id_usuarios=10 AND status='A'")), count($this->linhas('SELECT * FROM usuarios_tokens WHERE id_usuarios=10')),
            count($this->linhas("SELECT * FROM usuarios_api_tokens WHERE id_usuarios=12 AND status='A'"))]);

        // Pelo c2f, a opção atravessa e a conta segue sem fator.
        self::assertSame([1, 'SEM_FATOR'], [($r = $this->rodarProcesso([PHP_BINARY, CONN2FLOW_ROOT . '/cli/c2f.php', 'admin:2fa-recover', '--usuario=10', self::MOTIVO, '--confirmar', '--revogar-pats',
            '--gestor=' . self::$raiz, '--dominio=' . self::DOMINIO, '--json']))[0], $r[1]['code']]);
    }

    public function testRelacraComOSegredoAnteriorPelaEntradaPadrao(): void
    {
        $this->montar('sqlite');
        $this->cli('conceder', '--usuario=10', self::MOTIVO, '--confirmar');
        file_put_contents($this->arquivoEnv(), str_replace('segredo-do-servidor', 'segredo-novo', $this->lerEnv()));
        $situacao = fn() => $this->cli('inventario')[1]['contas'][0]['vinculo'];
        self::assertSame('lacre-invalido', $situacao());
        self::assertSame([0, 0, 1], [($r = $this->executar($a = ['--dominio=' . self::DOMINIO, '--acao=relacrar', '--confirmar', '--json'], "palpite\n"))[0], $r[1]['relacrados'], $r[1]['recusados']]);
        [$codigo, $dados, $bruto] = $this->executar($a, "segredo-do-servidor\r\n");
        self::assertSame([0, 1, 'ativo'], [$codigo, $dados['relacrados'], $situacao()]);
        self::assertStringNotContainsString('segredo-do-servidor', $bruto);
    }

    public function testC2fNestaMaquinaDevolveSoOJson(): void
    {
        $this->montar('sqlite');
        $base = ['--gestor=' . self::$raiz, '--dominio=' . self::DOMINIO, '--json'];
        [$codigo, $dados, $bruto] = $this->rodarProcesso([PHP_BINARY, CONN2FLOW_ROOT . '/cli/c2f.php', 'admin:mode', ...$base]);
        self::assertSame([0, 'observacao', 1], [$codigo, $dados['modo']['modo'], substr_count($bruto, "\n")], $bruto);
        // O código da regra atravessa o c2f, e o segredo chega ao executável.
        self::assertSame(1, $this->rodarProcesso([PHP_BINARY, CONN2FLOW_ROOT . '/cli/c2f.php', 'admin:revoke', '--usuario=10', self::MOTIVO, '--confirmar', ...$base])[0]);
        [$codigo, $dados] = $this->rodarProcesso([PHP_BINARY, CONN2FLOW_ROOT . '/cli/c2f.php', 'admin:reseal', '--confirmar', ...$base], "anterior\n");
        self::assertSame([0, 0], [$codigo, $dados['relacrados']]);
        [$codigo, $dados] = $this->rodarProcesso([PHP_BINARY, CONN2FLOW_ROOT . '/cli/c2f.php', 'admin:grant', '--usuari=10', ...$base]);
        self::assertSame([2, 'USO'], [$codigo, $dados['code']]);
    }

    public function testC2fPorSshEscapaTudoETraduzFalha(): void
    {
        $projeto = ['path' => self::$raiz, 'url' => 'https://' . self::DOMINIO . '/', 'deploy_mode' => 'ssh', 'ssh_user' => 'lab', 'ssh_host' => 'lab.invalid', 'ssh_target_path' => "/srv/ge'stor"];
        mkdir(self::$raiz . '/dev-environment/data', 0700, true);
        file_put_contents(self::$raiz . '/dev-environment/data/environment.json', json_encode(['devProjects' => ['lab' => $projeto + ['local' => true], 'producao' => $projeto + ['local' => false], 'texto' => $projeto + ['local' => 'true']]]));
        spl_autoload_register(static function (string $classe): void {
            $arquivo = CONN2FLOW_ROOT . '/cli/src/' . str_replace('\\', '/', substr($classe, strlen('Conn2Flow\\Cli\\'))) . '.php';
            if (str_starts_with($classe, 'Conn2Flow\\Cli\\') && is_file($arquivo)) require_once $arquivo;
        });
        $app = new Application(self::$raiz);
        $chamadas = [];
        $rodar = static function (int $codigo, string ...$argumentos) use ($app, &$chamadas): int {
            $classe = get_class($app->findCommand($argumentos[0]));
            $comando = new $classe(self::$raiz, static function ($comando) use (&$chamadas, $codigo): int {
                $chamadas[] = $comando;
                return $codigo;
            });
            return $comando->execute(new Input(['c2f', ...$argumentos, '--json']), new Output());
        };
        $motivo = "x'; touch /tmp/invadido; \$(id) `id` \"%PATH%\"";
        self::assertSame(0, $rodar(0, 'admin:grant', '--project=lab', '--usuario=10', '--motivo=' . $motivo, '--confirmar'));
        self::assertIsString($chamadas[0]);
        self::assertStringNotContainsString('touch', $chamadas[0]);
        self::assertStringContainsString(base64_encode($motivo), $chamadas[0]);
        self::assertStringContainsString(self::DOMINIO, $chamadas[0]);

        // Valores fora do formato e produção sem autorização nem chegam ao SSH.
        foreach ([['admin:grant', '--project=lab', '--usuario=1;id', self::MOTIVO], ['admin:mode', 'bloqueio;id', '--project=lab'], ['admin:mode', 'bloqueio', '--project=lab', '--somente=1$(id)'],
            ['admin:inventory', '--project=lab', '--dominio=a;id'], ['admin:inventory', '--project=producao'], ['admin:inventory', '--project=texto']] as $argumentos) self::assertSame(2, $rodar(0, ...$argumentos));
        self::assertCount(1, $chamadas);
        // 255 é o SSH que não conectou: não pode parecer recusa por regra.
        self::assertSame([3, 1], [$rodar(255, 'admin:inventory', '--project=producao', '--confirmar-remoto'), $rodar(1, 'admin:inventory', '--project=lab')]);
    }

    // ===== Instalação descartável

    private function montar(string $motor): void
    {
        $this->montarBase($motor, '1');
        foreach (['usuarios_administracao', 'api_rate_limits', 'phinxlog'] as $tabela) $this->sql("DROP TABLE IF EXISTS $tabela");
        $this->sql('CREATE TABLE api_rate_limits (route VARCHAR(190), subject VARCHAR(190), window_start BIGINT, request_count INTEGER, updated_at DATETIME, UNIQUE (route, subject, window_start))');
        foreach (['escopos VARCHAR(200)', 'escopos_versao INTEGER', 'expiracao DATETIME', 'token_hash VARCHAR(64)'] as $coluna) $this->sql("ALTER TABLE usuarios_api_tokens ADD $coluna");
        foreach (['two_factor_enabled INTEGER', 'two_factor_secret VARCHAR(80)', 'two_factor_type VARCHAR(20)'] as $coluna) $this->sql("ALTER TABLE usuarios ADD $coluna");

        $banco = $motor === 'sqlite' ? ['adapter' => 'sqlite', 'name' => $this->banco['nome'], 'suffix' => '']
            : ['adapter' => 'mysql', 'host' => $this->banco['host'], 'user' => $this->banco['usuario'], 'pass' => $this->banco['senha'], 'name' => $this->banco['nome'], 'charset' => 'utf8mb4'];
        $manager = new Manager(new Config(['paths' => ['migrations' => self::$raiz . '/migrations'], 'environments' => ['default_migration_table' => 'phinxlog', 'teste' => $banco]]), new ArrayInput([]), new NullOutput());
        $manager->migrate('teste');
        $manager->getEnvironment('teste')->getAdapter()->disconnect();

        mkdir(dirname($this->arquivoEnv()), 0700, true);
        file_put_contents($this->arquivoEnv(), "# comentário\nSITE_NAME='Antes # e \$x'\nLANGUAGES=pt-br,en\nUSUARIO_HASH_PASSWORD=segredo-do-servidor\nAUTH_API_ALLOWED_PROFILES=1\n"
            . 'DB_CONNECTION=' . $this->banco['tipo'] . "\nDB_DATABASE=\"" . $this->banco['nome'] . "\"\nDB_HOST=" . ($this->banco['host'] ?? '') . "\nDB_USERNAME=" . ($this->banco['usuario'] ?? '')
            . "\nDB_PASSWORD=" . ($this->banco['senha'] ?? '') . "\n");
    }

    private function arquivoEnv(): string
    {
        return self::$raiz . '/autenticacoes/' . self::DOMINIO . '/.env';
    }

    private function lerEnv(): string
    {
        return (string)file_get_contents($this->arquivoEnv());
    }

    /** @return array{0:int,1:?array,2:string} Código, JSON e saída bruta. */
    private function cli(string $acao, string ...$argumentos): array
    {
        return $this->executar(['--dominio=' . self::DOMINIO, '--acao=' . $acao, ...$argumentos, '--json']);
    }

    private function executar(array $argumentos, string $entrada = ''): array
    {
        return $this->rodarProcesso([PHP_BINARY, self::$raiz . '/controladores/administracao/administracao-vinculos.php', ...$argumentos], $entrada);
    }

    private function rodarProcesso(array $comando, string $entrada = ''): array
    {
        $processo = proc_open($comando, [['pipe', 'r'], ['pipe', 'w'], ['file', $this->pasta . '/erros.log', 'a']], $pipes);
        fwrite($pipes[0], $entrada);
        fclose($pipes[0]);
        $saida = (string)stream_get_contents($pipes[1]);

        return [proc_close($processo), json_decode($saida, true), $saida];
    }

    /** Conteúdo do banco e de cada arquivo da instalação. Recusa é registrada em log; nesse caso ele fica de fora. */
    private function retrato(bool $comLog = true): array
    {
        $retrato = [];
        foreach ([...array_keys(self::ESQUEMA), 'usuarios_administracao', 'api_rate_limits', 'phinxlog'] as $tabela) $retrato[$tabela] = $this->linhas("SELECT * FROM $tabela");
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::$raiz, FilesystemIterator::SKIP_DOTS)) as $arquivo) {
            if ($comLog || $arquivo->getExtension() !== 'log') $retrato[(string)$arquivo] = sha1_file((string)$arquivo);
        }
        ksort($retrato);

        return $retrato;
    }

    private function linhas(string $sql): array
    {
        $r = $this->conexao()->query($sql);

        return $r instanceof PDOStatement ? $r->fetchAll(PDO::FETCH_ASSOC) : $r->fetch_all(MYSQLI_ASSOC);
    }

    private static function apagar(string $pasta): void
    {
        if (!str_contains($pasta, '/c2f_onda5_f_') || !is_dir($pasta)) return;
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($pasta, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $item) {
            $item->isDir() ? rmdir((string)$item) : unlink((string)$item);
        }
        rmdir($pasta);
    }
}
