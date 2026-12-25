<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * REQ-439: o marcador lê texto de apresentação, conforme a origem da variável.
 *
 * SQLite sempre. MariaDB quando `C2F_TEST_MARIADB` traz `host;usuario;senha;banco` de um banco DESCARTÁVEL `c2f_onda<n>_…`
 * (as tabelas `variaveis`, `widgets` e `paginas` são recriadas). `C2F_REQ439_DADOS` acrescenta ao inventário as pastas `db/data` de
 * projetos, separadas por `;`.
 */
final class VariaveisOrigemReq439IntegracaoTest extends TestCase
{
    private const VALOR = 'conteudo-interno-0123456789';

    private string $arquivo = '';
    private array $banco = [];

    protected function tearDown(): void
    {
        foreach (['', '-wal', '-shm'] as $fim) if ($this->arquivo !== '' && is_file($this->arquivo . $fim)) unlink($this->arquivo . $fim);
    }

    public static function motores(): array
    {
        return ['sqlite' => ['sqlite'], 'mariadb' => ['mariadb']];
    }

    /** Quem monta a página: visitante numa página sem módulo, e conta comum em duas telas do painel. */
    public static function contextos(): array
    {
        return ['visitante' => [], 'conta comum no perfil' => ['modulo' => 'perfil-usuario'], 'conta comum no painel' => ['modulo' => 'dashboard', 'declarados' => ['menus']]];
    }

    /** Todo marcador distribuído resolve ao mesmo valor da regra anterior: global, módulo atual, demais. */
    #[DataProvider('motores')]
    public function testTodoUsoDistribuidoResolveAoMesmoValor(string $motor): void
    {
        $this->montar($motor);
        $pastas = [CONN2FLOW_GESTOR_ROOT . '/db/data' => false] + array_fill_keys(array_filter(explode(';', (string)getenv('C2F_REQ439_DADOS'))), true);
        $dados = [];
        foreach ($pastas as $pasta => $projeto) {
            foreach (['Variaveis', 'Widgets', 'Paginas', 'Layouts', 'Componentes', 'Templates'] as $nome) {
                foreach ([...glob("{$pasta}/{$nome}Data.json"), ...glob("{$pasta}/{$nome}Data.part-*.json")] as $arquivo) {
                    foreach (json_decode((string)file_get_contents($arquivo), true, 512, JSON_THROW_ON_ERROR) as $linha) $dados[$nome][] = $linha + ['project' => $projeto ? 'projeto' : null];
                }
            }
        }
        $this->inserir('variaveis', $dados['Variaveis']);
        $this->inserir('widgets', $dados['Widgets']);
        $this->inserir('paginas', $dados['Paginas']);

        // No MariaDB o id não diferencia maiúsculas.
        $chave = static fn($id) => $motor === 'mariadb' ? mb_strtolower((string)$id) : (string)$id;
        $porId = [];
        foreach ($dados['Variaveis'] as $v) $porId[$v['language']][$chave($v['id'])][] = [(string)($v['modulo'] ?? ''), $v['valor'] ?? null];
        $anterior = static function (string $idioma, string $id, string $modulo) use ($porId, $chave): ?string {
            $linhas = $porId[$idioma][$chave($id)] ?? [];
            foreach (['', $modulo] as $procurado) foreach ($linhas as [$dono, $valor]) if ($dono === $procurado) return (string)$valor;
            return isset($linhas[0]) ? (string)$linhas[0][1] : null;
        };

        $usos = [];
        $usar = static function (array $recurso, array $contexto) use (&$usos): void {
            preg_match_all('/@\[\[(.+?)\]\]@/i', ($recurso['html'] ?? '') . "\n" . ($recurso['css'] ?? '') . "\n" . ($recurso['html_extra_head'] ?? ''), $m);
            foreach ($m[1] as $id) $usos[json_encode([$recurso['language'], $contexto])][$id] = true;
        };
        $layouts = [];
        foreach ($dados['Paginas'] as $p) {
            $contexto = ['modulo' => $p['modulo'] ?? '', 'declarados' => [$p['modulo'] ?? '']];
            $usar($p, $contexto);
            $layouts[$p['language'] . '|' . ($p['layout_id'] ?? '')][json_encode($contexto)] = $contexto;
        }
        foreach ($dados['Layouts'] as $l) foreach ($layouts[$l['language'] . '|' . $l['id']] ?? [[]] as $contexto) {
            $contexto['declarados'] = [...($contexto['declarados'] ?? []), $l['modulo'] ?? ''];
            $usar($l, $contexto);
        }
        foreach ($dados['Componentes'] as $c) foreach (['', $c['modulo'] ?? 'dashboard'] as $modulo) {
            // As telas que usam os componentes de configuração pedem os textos desse módulo.
            $usar($c, ['modulo' => $modulo, 'declarados' => [$c['modulo'] ?? ''], 'paginas' => str_starts_with((string)$c['id'], 'configuracao-') ? ['configuracao'] : []]);
        }
        foreach ($dados['Templates'] as $t) foreach (['', 'admin-paginas'] as $modulo) $usar($t, ['modulo' => $modulo]);

        $total = 0;
        $ruins = [];
        foreach ($usos as $contexto => $ids) {
            [$idioma, $c] = json_decode($contexto, true);
            if (($c['modulo'] ?? '') === '') unset($c['modulo']);
            $ids = array_map('strval', array_keys($ids));
            $saida = $this->rodar([['idioma', $idioma], ['contexto', $c], ...array_map(static fn($id) => ['globais', $id], $ids)]);
            foreach ($ids as $i => $id) {
                $total++;
                $esperado = $anterior($idioma, $id, $c['modulo'] ?? '');
                // banco_select_name() tira as barras do que lê.
                if ($saida['r'][$i + 2] !== null || $esperado !== null) if ((string)$saida['r'][$i + 2] !== stripslashes((string)$esperado) || $saida['r'][$i + 2] === null) $ruins[] = "{$contexto} {$id}";
            }
            self::assertSame('', $saida['log'], $contexto);
        }
        self::assertSame([], $ruins);
        self::assertGreaterThan(4000, $total);
        fwrite(STDERR, getenv('C2F_REQ439_DADOS') ? "\n{$motor}: {$total} usos distintos conferidos\n" : '');
    }

    /** @return array<string, array{0: array, 1: bool}> linha e se o marcador a lê fora do módulo dela */
    private static function linhas(): array
    {
        return [
            'configuração do sistema' => [['modulo' => '_sistema'], false], 'configuração de serviço' => [['modulo' => 'google-recaptcha'], false],
            'configuração escrita no painel' => [['modulo' => 'comunicacao-configuracoes', 'user_modified' => 1], false],
            'texto de tela administrativa' => [['modulo' => 'admin-interno'], false], 'tipo que não é texto' => [['modulo' => 'vitrine', 'tipo' => 'bool'], false],
            'credencial global' => [['modulo' => null, 'id' => 'servico-secret'], false], 'credencial do cliente' => [['modulo' => 'vitrine', 'id' => 'gateway_password', 'user_modified' => 1], false],
            'credencial em JSON' => [['modulo' => 'loja', 'id' => 'x-token-data', 'valor' => '{"a":"0123456789"}', 'project' => 'site'], false],
            'global' => [['modulo' => null], true], 'interface' => [['modulo' => 'interface'], true],
            'módulo com página aberta' => [['modulo' => 'vitrine'], true], 'módulo com widget' => [['modulo' => 'carrossel'], true],
            'texto escrito no painel' => [['modulo' => 'admin-interno', 'user_modified' => 1], true], 'texto do projeto' => [['modulo' => 'loja', 'project' => 'site'], true],
            'texto do plugin' => [['modulo' => 'agenda', 'plugin' => 'agenda'], true], 'rótulo de senha' => [['modulo' => 'vitrine', 'id' => 'form-password-label', 'valor' => 'Senha'], true],
        ];
    }

    #[DataProvider('motores')]
    public function testOrigemDecideOQueOMarcadorLe(string $motor): void
    {
        $this->montar($motor);
        $this->inserir('widgets', [['id' => 'carrossel', 'status' => 'A'], ['id' => 'menus', 'status' => 'A']]);
        $this->inserir('paginas', [['id' => 'vitrine', 'modulo' => 'vitrine', 'status' => 'A', 'sem_permissao' => 1], ['id' => 'interno', 'modulo' => 'admin-interno', 'status' => 'A', 'sem_permissao' => null]]);
        $linhas = [];
        foreach (array_values(self::linhas()) as $i => [$linha]) $linhas[] = $linha + ['id' => "texto-{$i}", 'valor' => self::VALOR, 'tipo' => 'string', 'language' => 'pt-br'];
        $this->inserir('variaveis', $linhas);

        foreach (self::contextos() as $quem => $contexto) {
            $saida = $this->rodar([['contexto', $contexto], ...array_map(static fn($l) => ['globais', $l['id']], $linhas)]);
            foreach (array_keys(self::linhas()) as $i => $caso) self::assertSame(self::linhas()[$caso][1] ? $linhas[$i]['valor'] : null, $saida['r'][$i + 1], "{$quem}: {$caso}");
            // A recusa é registrada com módulo e id, sem o valor.
            self::assertSame(count(array_filter(self::linhas(), static fn($l) => !$l[1])), substr_count($saida['log'], 'marcador de variável recusado'), $quem);
            self::assertStringContainsString('modulo=_sistema id=texto-0', $saida['log']);
            self::assertStringNotContainsString('0123456789', $saida['log']);
        }

        // Nem na tela do próprio módulo a configuração e a credencial saem por marcador; o texto dele, sim.
        foreach ([['_sistema', 'texto-0', false], ['google-recaptcha', 'texto-1', false], ['vitrine', 'gateway_password', false], ['admin-interno', 'texto-3', true]] as [$modulo, $id, $le]) {
            $saida = $this->rodar([['contexto', ['modulo' => $modulo]], ['globais', $id], ['do-modulo', [$modulo, $id]], ['variaveis', ['modulo' => $modulo, 'id' => $id]]]);
            self::assertSame([$le ? self::VALOR : null, $le ? self::VALOR : '', self::VALOR], array_slice($saida['r'], 1), "{$modulo}: marcador, marcador do módulo e leitura do servidor");
        }
        // Página que declara o módulo lê os textos dele.
        self::assertSame(self::VALOR, $this->rodar([['contexto', ['declarados' => ['admin-interno']]], ['globais', 'texto-3']])['r'][1]);
        // O editor mostra também o texto de tela administrativa, e segue recusando o resto.
        $editor = $this->rodar(array_map(static fn($l) => ['editor-id', $l['id']], $linhas));
        foreach (array_keys(self::linhas()) as $i => $caso) self::assertSame(self::linhas()[$caso][1] || $caso === 'texto de tela administrativa' ? $linhas[$i]['valor'] : null, $editor['r'][$i], "editor: {$caso}");
    }

    /** A recusada não esconde a variável permitida de mesmo id, e a ordem de preferência continua. */
    #[DataProvider('motores')]
    public function testOrdemDePreferencia(string $motor): void
    {
        $this->montar($motor);
        $this->inserir('variaveis', array_map(static fn($v) => array_combine(['language', 'modulo', 'id', 'valor', 'tipo', 'project'], ['pt-br', ...$v]), [
            ['_sistema', 'a', self::VALOR, 'string', null], ['loja', 'a', 'da loja', 'string', 'site'], ['agenda', 'a', 'da agenda', 'string', 'site'],
            ['loja', 'b', 'da loja', 'string', 'site'], [null, 'b', 'global', 'string', null],
        ]));
        $saida = $this->rodar([['globais', 'a'], ['globais', 'b'], ['contexto', ['modulo' => 'agenda']], ['globais', 'a'], ['globais', 'b'], ['contexto', []], ['globais', 'a']]);
        self::assertSame(['da loja', 'global', null, 'da agenda', 'global', null, 'da loja'], $saida['r'], 'o cache não mistura páginas');
        self::assertSame('', $saida['log'], 'com valor permitido não há recusa');
    }

    /** Data exibida sai no relógio do banco, com o PHP em outro fuso; o instante gravado não muda. */
    #[DataProvider('motores')]
    public function testDataExibidaSegueORelogioDoBanco(string $motor): void
    {
        $this->montar($motor);
        $instante = 1766664000; // 2025-12-25 12:00:00 UTC
        // No SQLite o relógio do banco é o do PHP; no MariaDB a sessão fica em -03:00.
        $saida = $this->rodar([['fuso', 'Asia/Tokyo'], ['data', [$instante]], ['data', [$instante, 'd/m/Y H:i']], ['data', [0]], ['data', [false]], ['data', [null]], ['data', [4102444799]]], $motor === 'mariadb' ? ["SET time_zone='-03:00'"] : []);
        // MariaDB sem instante depois de 2038 devolve NULL, e vale o relógio do PHP.
        $depois = in_array($saida['r'][6], ['2099-12-31 20:59:59', '2100-01-01 08:59:59'], true) ? $saida['r'][6] : 'data errada';
        self::assertSame($motor === 'mariadb' ? ['2025-12-25 09:00:00', '25/12/2025 09:00', '', '', '', $depois] : ['2025-12-25 21:00:00', '25/12/2025 21:00', '', '', '', '2100-01-01 08:59:59'], array_slice($saida['r'], 1));
    }

    private function montar(string $motor): void
    {
        if ($motor === 'mariadb') {
            $partes = explode(';', (string)getenv('C2F_TEST_MARIADB'));
            if (count($partes) !== 4) self::markTestSkipped('MariaDB descartável não informado (C2F_TEST_MARIADB)');
            if (!preg_match('/^c2f_onda\d+_/', $partes[3])) self::fail('Banco sem nome descartável');
            $this->banco = ['tipo' => 'mysqli'] + array_combine(['host', 'usuario', 'senha', 'nome'], $partes);
        } else {
            $this->arquivo = str_replace('\\', '/', (string)tempnam(sys_get_temp_dir(), 'c2f439'));
            $this->banco = ['tipo' => 'sqlite', 'nome' => $this->arquivo];
        }
        $pdo = $this->pdo();
        $texto = $motor === 'mariadb' ? 'MEDIUMTEXT' : 'TEXT';
        $fim = $motor === 'mariadb' ? ') DEFAULT CHARSET=utf8mb4' : ')';
        foreach ([
            'variaveis' => 'id_variaveis INTEGER PRIMARY KEY' . ($motor === 'mariadb' ? ' AUTO_INCREMENT' : '') . ", language VARCHAR(10), modulo VARCHAR(100), id VARCHAR(255), valor {$texto}, tipo VARCHAR(255), plugin VARCHAR(255), project VARCHAR(255), user_modified INT",
            'widgets' => 'id VARCHAR(255), status CHAR(1)', 'paginas' => 'id VARCHAR(255), modulo VARCHAR(100), status CHAR(1), sem_permissao INT',
        ] as $tabela => $colunas) {
            $pdo->exec("DROP TABLE IF EXISTS {$tabela}");
            $pdo->exec("CREATE TABLE {$tabela} ({$colunas}{$fim}");
        }
        $pdo->exec('CREATE INDEX variaveis_id ON variaveis (id)');
        $pdo->exec('CREATE INDEX paginas_modulo ON paginas (modulo)');
    }

    private function inserir(string $tabela, array $linhas): void
    {
        $colunas = ['variaveis' => ['language', 'modulo', 'id', 'valor', 'tipo', 'plugin', 'project', 'user_modified'], 'widgets' => ['id', 'status'], 'paginas' => ['id', 'modulo', 'status', 'sem_permissao']][$tabela];
        $pdo = $this->pdo();
        $pdo->beginTransaction();
        $inserir = $pdo->prepare("INSERT INTO {$tabela} (" . implode(', ', $colunas) . ') VALUES (' . implode(', ', array_fill(0, count($colunas), '?')) . ')');
        foreach ($linhas as $linha) $inserir->execute(array_map(static function ($c) use ($linha) {
            $valor = $linha[$c] ?? null;
            return is_bool($valor) ? (int)$valor : ($c === 'modulo' && $valor === '' ? null : $valor);
        }, $colunas));
        $pdo->commit();
    }

    private function pdo(): PDO
    {
        [$dsn, $usuario, $senha] = $this->arquivo !== '' ? ['sqlite:' . $this->arquivo, null, null]
            : ['mysql:host=' . str_replace(':', ';port=', $this->banco['host']) . ";dbname={$this->banco['nome']};charset=utf8mb4", $this->banco['usuario'], $this->banco['senha']];

        return new PDO($dsn, $usuario, $senha, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    }

    /** @return array{r: array, consultas: int[], log: string} */
    private function rodar(array $passos, array $sql = []): array
    {
        $processo = proc_open([PHP_BINARY, '-d', 'display_errors=stderr', dirname(__DIR__) . '/Fixtures/VariaveisReq438Processo.php'], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, CONN2FLOW_ROOT);
        fwrite($pipes[0], json_encode(['banco' => $this->banco, 'passos' => $passos, 'sql' => $sql], JSON_THROW_ON_ERROR));
        fclose($pipes[0]);
        $saida = (string)stream_get_contents($pipes[1]);
        $erros = (string)stream_get_contents($pipes[2]);
        self::assertSame([0, ''], [proc_close($processo), $erros], $saida);

        return json_decode($saida, true, 512, JSON_THROW_ON_ERROR);
    }
}
