<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * REQ-413 / BATCH-423: instalador completo (arquivos, migração, sincronizador) em MariaDB, pela linha de comando e pela web.
 *
 * Exige `C2F_TEST_MARIADB` = `host;usuario;senha;banco` de um banco DESCARTÁVEL `c2f_onda<n>_...`: as tabelas são apagadas.
 * O Gestor é uma cópia de `bibliotecas` e `controladores` numa pasta temporária; nada do repositório é escrito.
 */
final class PluginInstaladorReq413IntegracaoTest extends TestCase
{
    private const PORTA = 8740;
    private const LIMITADO = 20;
    private const SENSIVEL = ['id' => 'gerenciar-publicacao-api', 'modulo_id' => 'admin-environment', 'operacao' => 'gerenciar-publicacao-api', 'language' => 'pt-br', 'status' => 'A', 'versao' => 1];

    private string $raiz = '';
    private array $banco = [];
    private ?PDO $pdo = null;
    /** @var resource|null */
    private $servidor = null;

    protected function setUp(): void
    {
        $partes = explode(';', (string)getenv('C2F_TEST_MARIADB'));
        if (count($partes) !== 4) self::markTestSkipped('MariaDB descartável não informado (C2F_TEST_MARIADB)');
        if (!preg_match('/^c2f_onda\d+_/', $partes[3])) self::fail('Banco sem nome descartável');
        if (!class_exists(ZipArchive::class)) self::markTestSkipped('ext-zip necessária');
        $this->banco = ['tipo' => 'mysqli'] + array_combine(['host', 'usuario', 'senha', 'nome'], $partes);
        $this->raiz = str_replace('\\', '/', (string)realpath(sys_get_temp_dir())) . '/c2f-req413-' . bin2hex(random_bytes(6));
        foreach (['vendor', 'modulos/admin-plugins', 'pacote', 'logs', 'plugins', 'db/migrations'] as $pasta) mkdir("$this->raiz/$pasta", 0700, true);
        foreach (['bibliotecas', 'controladores/plugins', 'controladores/atualizacoes/lang'] as $pasta) self::copiar(CONN2FLOW_GESTOR_ROOT . "/$pasta", "$this->raiz/$pasta");
        copy(CONN2FLOW_GESTOR_ROOT . '/controladores/atualizacoes/atualizacoes-sementes-administracao.php', "$this->raiz/controladores/atualizacoes/atualizacoes-sementes-administracao.php");
        file_put_contents("$this->raiz/vendor/autoload.php", '<?php return require ' . var_export(CONN2FLOW_GESTOR_ROOT . '/vendor/autoload.php', true) . ';');
        file_put_contents("$this->raiz/modulos/admin-plugins/admin-plugins.php", '<?php'); // A biblioteca carrega o módulo; a tela real está em CatalogoAutoridadeReq413IntegracaoTest.
        file_put_contents("$this->raiz/.env", "AUTH_API_ALLOWED_PROFILES=\"1\"\n");
        file_put_contents("$this->raiz/phinx.php", '<?php return ' . var_export(['paths' => ['migrations' => "$this->raiz/db/migrations"], 'environments' => ['default_migration_table' => 'phinxlog', 'default_environment' => 'gestor',
            'gestor' => ['adapter' => 'mysql', 'host' => $this->banco['host'], 'name' => $this->banco['nome'], 'user' => $this->banco['usuario'], 'pass' => $this->banco['senha'], 'port' => 3306, 'charset' => 'utf8mb4']]], true) . ';');
        $this->tabelas();
    }

    protected function tearDown(): void
    {
        if ($this->servidor !== null) {
            proc_terminate($this->servidor);
            proc_close($this->servidor);
            $this->servidor = null;
        }
        if ($this->raiz === '' || !preg_match('~/c2f-req413-[0-9a-f]{12}$~', $this->raiz)) return;
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->raiz, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($this->raiz);
    }

    public function testInstalacaoOficialPelaLinhaDeComandoRepete(): void
    {
        $this->pacote(['Modulos' => [$this->modulo()], 'ModulosOperacoes' => [['nome' => 'Publicar pela API'] + self::SENSIVEL]], true);
        self::assertSame(0, $this->cli()['codigo'], $this->registro());
        self::assertSame('Publicar pela API', $this->valor("SELECT nome FROM modulos_operacoes WHERE id='gerenciar-publicacao-api'"));
        self::assertSame('1', $this->valor("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='req413_extra'"));
        self::assertSame('ok', $this->valor("SELECT status_execucao FROM plugins WHERE id='req413-loja'"));
        $antes = $this->estado();
        self::assertSame(0, $this->cli(['reprocessar' => 1])['codigo'], $this->registro());
        self::assertSame($antes, $this->estado());
    }

    public function testWebSeparaOperadorLimitadoDoAutorizado(): void
    {
        $this->subir();
        $comum = ['Modulos' => [$this->modulo(), ['language' => 'en'] + $this->modulo()],
            'ModulosOperacoes' => [['id' => 'loja-pagina', 'modulo_id' => 'req413-loja', 'operacao' => 'permissao-pagina', 'nome' => 'Página', 'language' => 'pt-br', 'status' => 'A', 'versao' => 1]]];
        $this->pacote($comum);
        // Homônima da operação de outro módulo: identidades separadas, permissões intactas.
        $concessoes = $this->concessoes();
        self::assertSame(0, $this->web(self::LIMITADO)['codigo'], $this->registro());
        $antes = $this->estado();
        self::assertSame(0, $this->web(self::LIMITADO, ['reprocessar' => 1])['codigo'], $this->registro());
        self::assertSame($antes, $this->estado());
        self::assertSame(['2', $concessoes], [$this->valor("SELECT COUNT(*) FROM modulos_operacoes WHERE operacao='permissao-pagina'"), $this->concessoes()]);

        $this->pacote(['ModulosOperacoes' => [['nome' => 'Inofensiva'] + self::SENSIVEL]] + $comum);
        $arquivos = $this->arquivos();
        $resposta = $this->web(self::LIMITADO, ['reprocessar' => 1, 'cli' => 1, 'contexto' => 'cli', 'confiavel' => 1, 'no_migrations' => 1]);
        self::assertSame([23, 'PACOTE_PROTEGIDO', ['modulos_operacoes: gerenciar-publicacao-api']], [$resposta['codigo'], $resposta['recusa']['code'] ?? '', $resposta['recusa']['itens'] ?? []]);
        self::assertSame([$antes, $arquivos], [$this->estado(), $this->arquivos()]);
        self::assertSame('ok', $this->valor("SELECT status_execucao FROM plugins WHERE id='req413-loja'"));

        self::assertSame(0, $this->web(10, ['reprocessar' => 1])['codigo'], $this->registro());
        self::assertSame('Inofensiva', $this->valor("SELECT nome FROM modulos_operacoes WHERE id='gerenciar-publicacao-api'"));
        self::assertSame($concessoes, $this->concessoes());
        // A atualização seguinte, igual, volta a servir para o limitado.
        self::assertSame(0, $this->web(self::LIMITADO, ['reprocessar' => 1])['codigo'], $this->registro());
    }

    public function testFalhaNoMeioDesfazOsDadosEPermiteRepetir(): void
    {
        $operacao = ['id' => 'loja-pagina', 'modulo_id' => 'req413-loja', 'operacao' => 'x', 'nome' => 'Página', 'language' => 'pt-br', 'status' => 'A', 'versao' => 1];
        $this->pacote(['Modulos' => [$this->modulo()], 'ModulosOperacoes' => [$operacao, ['id' => 'loja-longa', 'language' => str_repeat('x', 40)] + $operacao]]);
        $antes = $this->estado();
        self::assertSame(24, $this->cli()['codigo'], $this->registro());
        self::assertSame($antes, $this->estado());
        self::assertSame(['erro', ''], [$this->valor("SELECT status_execucao FROM plugins WHERE id='req413-loja'"), $this->valor("SELECT COALESCE(checksum_pacote,'') FROM plugins WHERE id='req413-loja'")]);
        $this->pacote(['Modulos' => [$this->modulo()], 'ModulosOperacoes' => [$operacao]]);
        self::assertSame(0, $this->cli()['codigo'], $this->registro());
        self::assertSame('1', $this->valor("SELECT COUNT(*) FROM modulos WHERE id='req413-loja'"));
    }

    /** A falha da v2 deixa os arquivos novos no lugar: a v1 não pode responder "inalterado". */
    public function testVoltarAVersaoAnteriorDepoisDeFalhaRefazArquivosEDados(): void
    {
        $versao = function (int $n): void {
            $modulo = ['nome' => "Loja $n"] + $this->modulo();
            $this->pacote(['Modulos' => $n === 1 ? [$modulo] : [$modulo, ['id' => 'x', 'language' => str_repeat('x', 40)] + $modulo]]);
            if (!is_dir("$this->raiz/pacote/modulos")) mkdir("$this->raiz/pacote/modulos");
            file_put_contents("$this->raiz/pacote/modulos/versao.txt", "v$n");
            // O mesmo pacote gera o mesmo zip.
            file_put_contents("$this->raiz/pacote/manifest.json", json_encode(['id' => 'req413-loja', 'name' => 'Loja', 'version' => "$n.0.0", 'preenchimento' => str_repeat("$n", 256)]));
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$this->raiz/pacote", FilesystemIterator::SKIP_DOTS)) as $arquivo) touch($arquivo->getPathname(), 1700000000);
        };
        $agora = fn() => [file_get_contents("$this->raiz/plugins/req413-loja/modulos/versao.txt"), $this->valor("SELECT nome FROM modulos WHERE id='req413-loja'"), $this->valor("SELECT status_execucao FROM plugins WHERE id='req413-loja'")];
        $versao(1);
        self::assertSame(0, $this->cli()['codigo'], $this->registro());
        $checksum = $this->valor('SELECT checksum_pacote FROM plugins');
        $versao(2);
        self::assertSame(24, $this->cli()['codigo'], $this->registro());
        self::assertSame(['v2', 'Loja 1', 'erro'], $agora());
        $versao(1);
        self::assertSame(0, $this->cli()['codigo'], $this->registro());
        self::assertSame(['v1', 'Loja 1', 'ok'], $agora());
        self::assertSame($checksum, $this->valor('SELECT checksum_pacote FROM plugins'), 'o pacote da v1 é o mesmo');
        // Terminada bem, a repetição volta a ser "inalterado".
        file_put_contents("$this->raiz/plugins/req413-loja/modulos/versao.txt", 'intacto');
        self::assertSame([0, 'intacto'], [$this->cli()['codigo'], $agora()[0]]);
    }

    public function testPacoteNaoTiraOPerfilPadraoDoCadastro(): void
    {
        $this->subir();
        $this->pdo->exec("INSERT INTO usuarios_perfis (id_usuarios_perfis, id, nome, language, status, padrao) VALUES (4,'consumidores','Consumidores','pt-br','A',1)");
        $this->pacote(['UsuariosPerfisModulosOperacoes' => [['perfil' => 'consumidores', 'operacao' => 'loja-pagina']]]);
        $antes = $this->estado();
        foreach ([self::LIMITADO, 10] as $operador) {
            $resposta = $this->web($operador);
            self::assertSame([23, 'PACOTE_PADRAO', ['usuarios_perfis_modulos_operacoes: consumidores/loja-pagina']], [$resposta['codigo'], $resposta['recusa']['code'] ?? '', $resposta['recusa']['itens'] ?? []], $this->registro());
            self::assertSame($antes, $this->estado());
        }
        $this->pacote(['UsuariosPerfisModulos' => [['perfil' => 'consumidores', 'modulo' => 'req413-loja']]]);
        self::assertSame(0, $this->web(self::LIMITADO)['codigo'], $this->registro());
    }

    /** Mudança de contas, perfis ou catálogo em curso: o pacote espera por ela e desiste sem mudar nada. */
    public function testPacoteEsperaATravaDaAutoridade(): void
    {
        $this->subir();
        $this->pacote(['Modulos' => [$this->modulo()]]);
        $nome = 'c2f-autoridade-' . substr(hash('sha256', $this->banco['nome']), 0, 32);
        self::assertSame('1', $this->valor("SELECT GET_LOCK('$nome', 5)"));
        $antes = $this->estado();
        $resposta = $this->web(10);
        self::assertSame([23, 'AUTORIDADE_OCUPADA', $antes], [$resposta['codigo'], $resposta['recusa']['code'] ?? '', $this->estado()]);
        $this->valor("SELECT RELEASE_LOCK('$nome')");
        self::assertSame(0, $this->web(10)['codigo'], $this->registro());
        self::assertSame('1', $this->valor("SELECT IS_FREE_LOCK('$nome')"), 'a trava é solta no fim');
    }

    /** O MariaDB de produção derruba em 10 s a conexão parada, e com ela a trava. */
    public function testGravacaoDemoradaNaoPerdeATrava(): void
    {
        $this->subir();
        $nome = 'c2f-autoridade-' . substr(hash('sha256', $this->banco['nome']), 0, 32);
        $this->pdo->exec('CREATE TABLE trava_vista (dona BIGINT NULL)');
        $this->pdo->exec("CREATE TRIGGER lenta BEFORE INSERT ON modulos FOR EACH ROW BEGIN DO SLEEP(IF(NEW.id='req413-loja',13,0)); INSERT INTO trava_vista VALUES (IS_USED_LOCK('$nome')); END");
        $this->pacote(['Modulos' => [$this->modulo()]]);
        self::assertSame(0, $this->web(10)['codigo'], $this->registro());
        self::assertSame('1', $this->valor('SELECT COUNT(dona) FROM trava_vista'), 'a trava segue com quem grava');
        self::assertSame('ok', $this->valor("SELECT status_execucao FROM plugins WHERE id='req413-loja'"), $this->registro());
    }

    public function testInstalacaoSimultaneaEAcessoDiretoSaoRecusados(): void
    {
        $this->subir();
        $this->pacote(['Modulos' => [$this->modulo()]]);
        mkdir("$this->raiz/temp/plugins", 0700, true);
        $trava = fopen("$this->raiz/temp/plugins/req413-loja.lock", 'c');
        flock($trava, LOCK_EX);
        $antes = $this->estado();
        self::assertSame(25, $this->web(10)['codigo']);
        flock($trava, LOCK_UN);
        fclose($trava);
        foreach (['atualizacao-plugin-banco-de-dados.php?--plugin=req413-loja' => 403, 'atualizacao-plugin.php?--id=req413-loja' => 200] as $rota => $status) {
            [$corpo, $codigo] = $this->pedir("/controladores/plugins/$rota");
            self::assertSame([$status, ''], [$codigo, trim($corpo)], $rota);
        }
        self::assertSame($antes, $this->estado());
    }

    /** REQ-410: o padrão de cada idioma é escolha da instalação; o plugin só o define onde ainda não há perfil. */
    public function testPluginNaoCriaNemTomaOPerfilPadrao(): void
    {
        $this->pdo->exec("INSERT INTO usuarios_perfis (id_usuarios_perfis, id, nome, language, status, padrao) VALUES (4,'consumidores','Consumidores','pt-br','A',1)");
        $perfil = static fn(string $id, string $idioma, ?int $padrao = 1) => ['id' => $id, 'nome' => $id, 'language' => $idioma, 'status' => 'A', 'padrao' => $padrao];
        $padroes = fn() => $this->pdo->query('SELECT language, id FROM usuarios_perfis WHERE padrao IS NOT NULL ORDER BY language, id_usuarios_perfis')->fetchAll(PDO::FETCH_NUM);
        // Padrão próprio em idioma que já tem perfil, a linha do padrão atual sem a marca, e dois padrões num idioma novo.
        $this->pacote(['UsuariosPerfis' => [$perfil('loja-cliente', 'pt-br'), $perfil('loja-caixa', 'PT-BR'), $perfil('consumidores', 'pt-br', null), $perfil('loja-nenhum', 'en', 0), $perfil('loja-cliente', 'en'), $perfil('loja-caixa', 'en')]]);
        self::assertSame(0, $this->cli()['codigo'], $this->registro());
        self::assertSame([['en', 'loja-cliente'], ['pt-br', 'consumidores']], $padroes());
        self::assertSame('7', $this->valor("SELECT COUNT(*) FROM usuarios_perfis WHERE id LIKE 'loja-%' OR id IN ('consumidores','administradores')"));

        // A escolha da instalação, inclusive por um perfil do plugin, sobrevive à atualização repetida.
        $this->pdo->exec("UPDATE usuarios_perfis SET padrao=IF(id='loja-cliente',1,NULL) WHERE language='pt-br'");
        self::assertSame(0, $this->cli(['reprocessar' => 1])['codigo'], $this->registro());
        self::assertSame([['en', 'loja-cliente'], ['pt-br', 'loja-cliente']], $padroes());

        // Linha com chave numérica, que grava sobre o registro dela.
        $this->pacote(['UsuariosPerfis' => [['id_usuarios_perfis' => 4] + $perfil('consumidores', 'pt-br')]]);
        self::assertSame(0, $this->cli(['reprocessar' => 1])['codigo'], $this->registro());
        self::assertSame([['en', 'loja-cliente'], ['pt-br', 'loja-cliente']], $padroes());

        // Perfil excluído com a marca antiga: a atualização o devolve sem ela.
        $this->pdo->exec("INSERT INTO usuarios_perfis (id, nome, language, status, padrao, plugin) VALUES ('loja-velho','Velho','pt-br','D',1,'req413-loja')");
        $this->pacote(['UsuariosPerfis' => [$perfil('loja-velho', 'pt-br')]]);
        self::assertSame(0, $this->cli(['reprocessar' => 1])['codigo'], $this->registro());
        self::assertSame([['en', 'loja-cliente'], ['pt-br', 'loja-cliente']], $padroes());
        self::assertSame('A', $this->valor("SELECT status FROM usuarios_perfis WHERE id='loja-velho'"));
    }

    // ===== Apoio

    private function modulo(): array
    {
        return ['id' => 'req413-loja', 'modulo_grupo_id' => 'conteudos', 'nome' => 'Loja', 'titulo' => 'Loja', 'icone' => 'leaf', 'language' => 'pt-br', 'status' => 'A', 'versao' => 1, 'plugin' => 'req413-loja'];
    }

    private function pacote(array $tabelas, bool $migracao = false): void
    {
        $pasta = "$this->raiz/pacote";
        foreach (glob("$pasta/db/*/*") ?: [] as $arquivo) unlink($arquivo);
        foreach (['db/data', 'db/migrations'] as $sub) if (!is_dir("$pasta/$sub")) mkdir("$pasta/$sub", 0700, true);
        file_put_contents("$pasta/manifest.json", json_encode(['id' => 'req413-loja', 'name' => 'Loja', 'version' => '1.0.0', 'preenchimento' => bin2hex(random_bytes(128))]));
        foreach ($tabelas as $nome => $linhas) file_put_contents("$pasta/db/data/{$nome}Data.json", json_encode($linhas));
        if ($migracao) file_put_contents("$pasta/db/migrations/20260101000000_req413_extra.php",
            '<?php final class Req413Extra extends Phinx\Migration\AbstractMigration { public function change(): void { $this->table("req413_extra")->addColumn("x", "integer")->create(); } }');
    }

    private function configurar(int $operador): array
    {
        file_put_contents("$this->raiz/teste.json", json_encode(['raiz' => $this->raiz, 'banco' => $this->banco, 'operador' => $operador, 'plugin' => 'req413-loja', 'pacote' => "$this->raiz/pacote"]));

        return ['C2F_REQ413' => "$this->raiz/teste.json"] + getenv();
    }

    private function cli(array $extras = []): array
    {
        $processo = proc_open([PHP_BINARY, dirname(__DIR__) . '/Fixtures/PluginInstaladorReq413.php', json_encode((object)$extras)],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', "$this->raiz/logs/erros.log", 'a']], $pipes, $this->raiz, $this->configurar(0));
        $saida = (string)stream_get_contents($pipes[1]);
        proc_close($processo);

        return $this->ler($saida);
    }

    private function web(int $operador, array $extras = []): array
    {
        $this->configurar($operador);

        return $this->ler($this->pedir('/?' . http_build_query($extras))[0]);
    }

    private function ler(string $saida): array
    {
        $linhas = explode("\n", trim($saida));
        $json = json_decode(end($linhas), true);
        self::assertIsArray($json, substr($saida, -1500) . $this->registro());

        return $json;
    }

    private function pedir(string $rota): array
    {
        $corpo = (string)@file_get_contents('http://127.0.0.1:' . self::PORTA . $rota, false, stream_context_create(['http' => ['ignore_errors' => true, 'timeout' => 60]]));
        $cabecalhos = http_get_last_response_headers() ?? [];

        return [$corpo, (int)(explode(' ', $cabecalhos[0] ?? ' 0')[1])];
    }

    private function subir(): void
    {
        $this->servidor = proc_open([PHP_BINARY, '-d', 'opcache.enable=0', '-S', '127.0.0.1:' . self::PORTA, '-t', $this->raiz, dirname(__DIR__) . '/Fixtures/PluginInstaladorReq413.php'],
            [0 => ['pipe', 'r'], 1 => ['file', "$this->raiz/logs/servidor.log", 'a'], 2 => ['file', "$this->raiz/logs/servidor.log", 'a']], $pipes, $this->raiz, $this->configurar(10));
        for ($i = 0; $i < 50; $i++) {
            $soquete = @fsockopen('127.0.0.1', self::PORTA, $e, $m, 0.2);
            if ($soquete) { fclose($soquete); return; }
            usleep(100000);
        }
        self::fail('servidor não subiu ' . $this->registro());
    }

    private function registro(): string
    {
        $texto = '';
        foreach (glob("$this->raiz/logs/{*.log,plugins/*.log}", GLOB_BRACE) ?: [] as $arquivo) $texto .= "\n== " . basename($arquivo) . "\n" . substr((string)file_get_contents($arquivo), -3000);

        return $texto;
    }

    private function arquivos(): array
    {
        $lista = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$this->raiz/plugins", FilesystemIterator::SKIP_DOTS)) as $arquivo) $lista[$arquivo->getPathname()] = md5_file($arquivo->getPathname());
        ksort($lista);

        return $lista;
    }

    private function valor(string $sql): string
    {
        return (string)$this->pdo->query($sql)->fetchColumn();
    }

    private function concessoes(): array
    {
        return [$this->pdo->query('SELECT perfil, modulo FROM usuarios_perfis_modulos ORDER BY 1, 2')->fetchAll(PDO::FETCH_NUM), $this->pdo->query('SELECT perfil, operacao FROM usuarios_perfis_modulos_operacoes ORDER BY 1, 2')->fetchAll(PDO::FETCH_NUM)];
    }

    /** Catálogo sem as datas e a versão, que o sincronizador pode renovar. */
    private function estado(): array
    {
        return [$this->pdo->query('SELECT id, language, nome, status, plugin FROM modulos ORDER BY id, language')->fetchAll(PDO::FETCH_NUM),
            $this->pdo->query('SELECT id, language, modulo_id, operacao, nome, status FROM modulos_operacoes ORDER BY id, language')->fetchAll(PDO::FETCH_NUM), $this->concessoes()];
    }

    private function tabelas(): void
    {
        $this->pdo = new PDO("mysql:host={$this->banco['host']};dbname={$this->banco['nome']};charset=utf8mb4", $this->banco['usuario'], $this->banco['senha'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->pdo->exec('SET SESSION wait_timeout = 600');
        foreach ($this->pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $tabela) $this->pdo->exec("DROP TABLE `$tabela`");
        $datas = 'data_criacao DATETIME NULL, data_modificacao DATETIME NULL';
        foreach ([
            'usuarios' => 'id_usuarios INT AUTO_INCREMENT PRIMARY KEY, id_usuarios_perfis INT, id_usuarios_pai INT NULL, id VARCHAR(80), nome VARCHAR(80), usuario VARCHAR(80), status CHAR(1)',
            'usuarios_perfis' => 'id_usuarios_perfis INT AUTO_INCREMENT PRIMARY KEY, id VARCHAR(80), nome VARCHAR(80), language VARCHAR(10), status CHAR(1), id_usuarios_dono INT NULL, padrao TINYINT NULL, plugin VARCHAR(80) NULL',
            'usuarios_perfis_modulos' => 'id_usuarios_perfis_modulos INT AUTO_INCREMENT PRIMARY KEY, perfil VARCHAR(80), modulo VARCHAR(80), plugin VARCHAR(80) NULL',
            'usuarios_perfis_modulos_operacoes' => 'id_usuarios_perfis_modulos_operacoes INT AUTO_INCREMENT PRIMARY KEY, perfil VARCHAR(80), operacao VARCHAR(80), plugin VARCHAR(80) NULL',
            'modulos' => "id_modulos INT AUTO_INCREMENT PRIMARY KEY, modulo_grupo_id VARCHAR(80), nome VARCHAR(80), titulo VARCHAR(80), id VARCHAR(80), icone VARCHAR(80), icone2 VARCHAR(80), nao_menu_principal INT NULL, plugin VARCHAR(80) NULL, host INT NULL, hooks TEXT NULL, language VARCHAR(10), status CHAR(1), versao INT, $datas",
            'modulos_operacoes' => "id_modulos_operacoes INT AUTO_INCREMENT PRIMARY KEY, modulo_id VARCHAR(80), nome VARCHAR(80), id VARCHAR(80), operacao VARCHAR(80), plugin VARCHAR(80) NULL, language VARCHAR(10), status CHAR(1), versao INT, $datas",
            'variaveis' => 'id_variaveis INT AUTO_INCREMENT PRIMARY KEY, modulo VARCHAR(80), id VARCHAR(80), language VARCHAR(10), valor TEXT, tipo VARCHAR(20), grupo VARCHAR(80) NULL',
            'plugins' => "id_plugins INT AUTO_INCREMENT PRIMARY KEY, id VARCHAR(80), nome VARCHAR(80), status CHAR(1), versao INT, status_execucao VARCHAR(20), data_ultima_atualizacao DATETIME NULL, data_instalacao DATETIME NULL, checksum_pacote VARCHAR(80) NULL, manifest_json TEXT NULL, versao_instalada VARCHAR(40) NULL, origem_tipo VARCHAR(40), origem_referencia VARCHAR(255) NULL, origem_branch_tag VARCHAR(80) NULL, origem_credencial_ref VARCHAR(80) NULL, $datas",
            'sessoes' => 'id_sessoes INT', 'sessoes_variaveis' => 'id_sessoes INT',
            'manager_updates' => 'id_manager_updates INT AUTO_INCREMENT PRIMARY KEY, db_checksum TEXT, backup_path VARCHAR(255) NULL, version VARCHAR(40) NULL, date DATETIME',
        ] as $tabela => $colunas) $this->pdo->exec("CREATE TABLE $tabela ($colunas) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $this->pdo->exec("INSERT INTO usuarios_perfis (id_usuarios_perfis, id, nome, language, status) VALUES (1,'administradores','Administradores','pt-br','A'), (5,'catalogo','Catálogo','pt-br','A')");
        $this->pdo->exec("INSERT INTO usuarios (id_usuarios, id_usuarios_perfis, id, nome, status) VALUES (10,1,'dono','Dono','A'), (" . self::LIMITADO . ",5,'limitado','Limitado','A')");
        foreach (['usuarios', 'usuarios-perfis', 'admin-environment'] as $modulo) {
            $this->pdo->exec("INSERT INTO modulos (id, nome, language, status) VALUES ('$modulo','$modulo','pt-br','A')");
            $this->pdo->exec("INSERT INTO usuarios_perfis_modulos (perfil, modulo) VALUES ('administradores','$modulo')");
        }
        $this->pdo->exec("INSERT INTO usuarios_perfis_modulos (perfil, modulo) VALUES ('catalogo','admin-plugins')");
        $this->pdo->exec("INSERT INTO modulos_operacoes (id, modulo_id, operacao, nome, language, status) VALUES ('gerenciar-publicacao-api','admin-environment','gerenciar-publicacao-api','Gerenciar','pt-br','A'), ('permissao-pagina','admin-paginas','permissao-pagina','Permissão','pt-br','A')");
        $this->pdo->exec("INSERT INTO usuarios_perfis_modulos_operacoes (perfil, operacao) VALUES ('administradores','gerenciar-publicacao-api'), ('administradores','permissao-pagina')");
        $this->pdo->exec("INSERT INTO plugins (id, nome, status, versao, origem_tipo) VALUES ('req413-loja','Loja','A',1,'local_path')");
    }

    private static function copiar(string $de, string $para): void
    {
        mkdir($para, 0700, true);
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($de, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST) as $item) {
            $destino = $para . '/' . str_replace('\\', '/', substr($item->getPathname(), strlen($de) + 1));
            $item->isDir() ? mkdir($destino, 0700) : copy($item->getPathname(), $destino);
        }
    }
}
