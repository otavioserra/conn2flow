<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/Fixtures/CadastroHttpIsolado.php';

/**
 * REQ-413 / BATCH-423: módulos, operações, textos e pacotes pelas telas reais, por HTTP, em instalação descartável.
 *
 * O operador é a conta inicial: no perfil #1 (administrador) ou no #5 (`catalogo`: módulos, operações, variáveis e plugins,
 * sem os demais itens administrativos). O pacote sintético vem de uma pasta local.
 */
final class CatalogoAutoridadeReq413IntegracaoTest extends TestCase
{
    private const SENHA = 'OperadorReq413!';
    private const PROTEGIDO = 'define permissões que você não tem';

    private ?CadastroHttpIsolado $app = null;
    private CadastroHttpVisitante $operador;
    private string $csrf = '';
    private string $plugin = '';

    protected function setUp(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) self::markTestSkipped('pdo_sqlite necessário');
        $this->plugin = 'req413-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        $this->app?->encerrar();
        $this->app = null;
        foreach (['plugins', 'temp/plugins', 'db/data/plugins'] as $pasta) self::apagar(CONN2FLOW_GESTOR_ROOT . "/$pasta/" . $this->plugin);
        foreach (["temp/plugins/{$this->plugin}.lock", "logs/atualizacoes/atualizacoes-plugin-bd-{$this->plugin}-*.log"] as $padrao) foreach (glob(CONN2FLOW_GESTOR_ROOT . "/$padrao") ?: [] as $arquivo) unlink($arquivo);
    }

    public function testRotuloSensivelNaoMudaEmNenhumIdioma(): void
    {
        $this->iniciar(5);
        $texto = 'Zerar contadores';
        foreach (['', '&record_lang=en'] as $idioma) {
            $this->recusado(fn() => $this->editar('modulos-operacoes', 'gerenciar-publicacao-api', ['nome' => $texto], $idioma));
            $this->recusado(fn() => $this->editar('modulos', 'admin-environment', ['nome' => $texto], $idioma));
            // O menu mostra o título antes do nome.
            $this->recusado(fn() => $this->editar('modulos', 'admin-environment', ['titulo' => $texto], $idioma));
        }
        // Plugin e host dizem de onde o módulo vem; não são organização do menu.
        $this->recusado(fn() => $this->editar('modulos', 'admin-environment', ['host' => 'on']));

        // Operação homônima (`permissao-pagina` existe em três módulos): a comum muda, sem levar as outras.
        $this->editar('modulos-operacoes', 'modificar-permissao-da-pagina', ['nome' => 'Mudar quem vê a página']);
        $nomes = array_column($this->app->consultar("SELECT id, nome FROM modulos_operacoes WHERE operacao='permissao-pagina' AND language='pt-br'"), 'nome', 'id');
        self::assertSame('Mudar quem vê a página', $nomes['modificar-permissao-da-pagina']);
        self::assertCount(count($nomes) - 1, array_filter($nomes, static fn($nome) => $nome !== 'Mudar quem vê a página'));

        // Organizar o menu continua livre, também no módulo sensível.
        $this->editar('modulos', 'admin-environment', ['grupo' => 'conteudos', 'icone' => 'leaf', 'menu' => 'nao']);
        self::assertSame(['modulo_grupo_id' => 'conteudos', 'icone' => 'leaf', 'nao_menu_principal' => 1],
            $this->app->consultar("SELECT modulo_grupo_id, icone, nao_menu_principal FROM modulos WHERE id='admin-environment' AND language='pt-br'")[0]);
    }

    public function testGestorAutorizadoMudaORotuloEPreservaAsPermissoes(): void
    {
        $this->iniciar(1);
        $concessoes = $this->concessoes();
        $this->editar('modulos-operacoes', 'gerenciar-publicacao-api', ['nome' => 'Liberar publicação']);
        self::assertSame('Liberar publicação', $this->app->consultar("SELECT nome FROM modulos_operacoes WHERE id='gerenciar-publicacao-api' AND language='pt-br'")[0]['nome']);
        self::assertSame($concessoes, $this->concessoes());
    }

    public function testOperacaoHomonimaDeOutroIdiomaNaoNasceComRotuloAlheio(): void
    {
        $this->iniciar(5);
        $this->escrita()->exec("DELETE FROM modulos_operacoes WHERE id='gerenciar-segredos-ambiente' AND language='pt-br'");
        $this->recusado(fn() => $this->operador->post('modulos-operacoes/adicionar/', ['nome' => 'Gerenciar segredos ambiente', 'modulo' => 'forms'] + $this->formulario('modulos-operacoes/adicionar/')),
            'todas as permissões administrativas em uso');
    }

    public function testTextosDeModuloSensivel(): void
    {
        $this->iniciar(5);
        foreach (['modulos/variaveis/', 'variables/'] as $rota) $this->recusado(fn() => $this->texto($rota, 'admin-environment', 'Texto trocado'));
        $this->texto('modulos/variaveis/', 'forms', 'Texto trocado');
        self::assertNotSame([], $this->app->consultar("SELECT 1 FROM variaveis WHERE modulo='forms' AND valor='Texto trocado'"));
    }

    /** Uma escrita que falha no meio desfaz as anteriores e a tela avisa. */
    public function testTextosGravamTudoOuNada(): void
    {
        $this->iniciar(5);
        $this->escrita()->exec("CREATE TRIGGER falha BEFORE UPDATE ON variaveis WHEN NEW.valor='FALHA' BEGIN SELECT RAISE(ABORT, 'falha'); END");
        foreach (['modulos/variaveis/', 'variables/'] as $rota) {
            $campos = $this->formulario("$rota?id=forms");
            [$primeiro, $segundo] = array_values(preg_grep('/^valor-\d+$/', array_keys($campos)));
            $this->recusado(fn() => $this->operador->post($rota, [$primeiro => 'Gravado antes', $segundo => 'FALHA'] + $campos), 'Não foi possível conferir');
        }
    }

    public function testTelaExplicaAProtecaoEAsReferenciasAntesDeGravar(): void
    {
        $this->iniciar(5);
        $html = $this->operador->get('modulos-operacoes/editar/?id=gerenciar-publicacao-api')->html;
        self::assertStringContainsString('o seu perfil não tem', $html);
        self::assertStringContainsString('Perfis que usam este item: Administradores', $html);
        self::assertMatchesRegularExpression('/<input[^>]*name="nome"[^>]*readonly/', $html);
        $html = $this->operador->get('modulos/editar/?id=admin-environment')->html;
        self::assertStringContainsString('ícones e presença no menu continuam livres', $html);
        self::assertMatchesRegularExpression('/<input[^>]*name="titulo"[^>]*readonly/', $html);
        self::assertStringNotContainsString('id="autoridade-catalogo-aviso"', $this->operador->get('modulos-operacoes/editar/?id=livre')->html);
        self::assertStringContainsString('id="autoridade-pacote-aviso"', $this->operador->get('admin-plugins/executar/?id=' . $this->plugin)->html);
    }

    public function testPacoteRecusadoPelaWebNaoMudaNada(): void
    {
        $this->iniciar(5);
        $casos = [
            'rótulo' => [['ModulosOperacoes' => [['id' => 'gerenciar-publicacao-api', 'modulo_id' => 'admin-environment', 'nome' => 'Inofensiva', 'language' => 'pt-br']]]],
            'concessão' => [['UsuariosPerfisModulos' => [['perfil' => 'catalogo', 'modulo' => 'usuarios']]]],
            'conta' => [['Usuarios' => [['id' => 'nova', 'nome' => 'Nova', 'usuario' => 'nova', 'id_usuarios_perfis' => 1]]]],
            'migração' => [[], ['20260101000000_nada.php' => '<?php']],
        ];
        $this->escrita()->exec("UPDATE plugins SET status_execucao='ok'");
        $antes = $this->estado();
        foreach ($casos as $nome => $caso) {
            $this->pacote(...$caso);
            // A requisição não consegue se declarar confiável.
            $resposta = $this->instalar(['contexto' => 'cli', 'confiavel' => '1', 'cli' => '1', 'params[confiavel]' => '1', 'params[sapi]' => 'cli']);
            self::assertStringContainsString('Nada foi instalado', $resposta['erro'] ?? json_encode($resposta), $nome);
            self::assertSame('erro', $resposta['status'], $nome);
            self::assertDirectoryDoesNotExist(CONN2FLOW_GESTOR_ROOT . '/plugins/' . $this->plugin, $nome);
            self::assertSame($antes, $this->estado(), $nome);
            self::assertNull($this->app->consultar('SELECT checksum_pacote FROM plugins WHERE id=?', [$this->plugin])[0]['checksum_pacote'], $nome);
            self::assertSame('ok', $this->situacao(), $nome);
        }
        $this->pacote([]);
        file_put_contents($this->app->workspace . '/pacote/db/data/ModulosData.json', '[{"id":');
        self::assertStringContainsString('não é JSON válido', $this->instalar([])['erro']);

        // Outra instalação em andamento: quem a faz grava a situação final.
        $this->pacote([]);
        $trava = fopen(CONN2FLOW_GESTOR_ROOT . "/temp/plugins/{$this->plugin}.lock", 'c');
        flock($trava, LOCK_EX);
        self::assertSame('erro', $this->instalar([])['status']);
        flock($trava, LOCK_UN);
        fclose($trava);
        self::assertSame(['ok', $antes], [$this->situacao(), $this->estado()]);
    }

    /** Aqui o banco é SQLite e o sincronizador só fala MySQL: serve de falha no meio, depois da autorização. */
    public function testFalhaParcialNaoPassaPorInstalado(): void
    {
        $this->iniciar(1);
        $this->pacote(['Modulos' => [['id' => $this->plugin, 'nome' => 'Sintético', 'language' => 'pt-br', 'status' => 'A']]]);
        $antes = $this->estado();
        $resposta = $this->instalar([]);
        self::assertSame('erro', $resposta['status'], json_encode($resposta));
        self::assertStringNotContainsString('Nada foi instalado', $resposta['erro']);
        self::assertSame($antes, $this->estado());
        self::assertNull($this->app->consultar('SELECT checksum_pacote FROM plugins WHERE id=?', [$this->plugin])[0]['checksum_pacote']);
    }

    // ===== Apoio

    private function situacao(): string
    {
        return (string)$this->app->consultar('SELECT status_execucao FROM plugins WHERE id=?', [$this->plugin])[0]['status_execucao'];
    }

    private function iniciar(int $perfil): void
    {
        $plugin = $this->plugin;
        $this->app = CadastroHttpIsolado::iniciar(['APP_ENV' => 'development', 'AUTH_API_ALLOWED_PROFILES' => '1'],
            static function (PDO $banco, string $pasta) use ($perfil, $plugin): void {
                foreach (['admin-environment', 'interface', 'admin-plugins', 'modulos', 'modulos-operacoes'] as $modulo) CadastroHttpIsolado::recursosPendentes($banco, $modulo);
                $banco->exec("INSERT INTO usuarios_perfis (id_usuarios_perfis, nome, id, language, status) VALUES (5, 'Catálogo', 'catalogo', 'pt-br', 'A')");
                foreach (['modulos', 'modulos-operacoes', 'modulos-grupos', 'variables', 'admin-plugins', 'dashboard', 'forms'] as $modulo) $banco->exec("INSERT INTO usuarios_perfis_modulos (perfil, modulo) VALUES ('catalogo', '$modulo')");
                $banco->exec("INSERT INTO modulos_operacoes (modulo_id, nome, id, operacao, status, language, versao) VALUES ('forms', 'Livre', 'livre', 'livre', 'A', 'pt-br', 1)");
                $banco->prepare("UPDATE usuarios SET senha = ?, id_usuarios_perfis = ? WHERE usuario = 'admin'")->execute([password_hash(self::SENHA, PASSWORD_DEFAULT), $perfil]);
                // Quem mantém os itens em uso quando o operador é o limitado.
                $dono = ['id_usuarios' => 101, 'id_usuarios_perfis' => 1, 'id' => 'dono', 'usuario' => 'dono', 'email' => 'dono@example.invalid'] + $banco->query("SELECT * FROM usuarios WHERE usuario = 'admin'")->fetch(PDO::FETCH_ASSOC);
                $banco->prepare('INSERT INTO usuarios (' . implode(',', array_keys($dono)) . ') VALUES (' . rtrim(str_repeat('?,', count($dono)), ',') . ')')->execute(array_values($dono));
                $banco->prepare("INSERT INTO plugins (id, nome, origem_tipo, origem_referencia, status, versao) VALUES (?, 'Sintético', 'local_path', ?, 'A', 1)")->execute([$plugin, $pasta . '/pacote']);
            });
        $this->operador = $this->app->visitante('203.0.113.7');
        $this->operador->post('signin/', ['usuario' => 'admin', 'senha' => self::SENHA] + $this->operador->get('signin/')->campos('_gestor-form-logar'));
        $painel = $this->operador->get('modulos/');
        self::assertSame(200, $painel->status, $painel->local . $this->app->log('servidor'));
        $this->csrf = $painel->csrf();
    }

    private function pacote(array $tabelas, array $migracoes = []): void
    {
        $raiz = $this->app->workspace . '/pacote';
        self::apagar($raiz);
        foreach (['db/data', 'db/migrations', 'modulos'] as $pasta) mkdir("$raiz/$pasta", 0700, true);
        file_put_contents("$raiz/manifest.json", json_encode(['id' => $this->plugin, 'name' => 'Sintético', 'version' => '1.0.0', 'preenchimento' => bin2hex(random_bytes(128))]));
        foreach ($tabelas as $nome => $linhas) file_put_contents("$raiz/db/data/{$nome}Data.json", json_encode($linhas));
        foreach ($migracoes as $nome => $codigo) file_put_contents("$raiz/db/migrations/$nome", $codigo);
    }

    private function instalar(array $extras): array
    {
        $resposta = $this->operador->ajax('admin-plugins/executar/?id=' . $this->plugin, 'update', ['params[acao]' => 'instalar', 'params[id]' => $this->plugin] + $extras, $this->csrf);
        $json = json_decode($resposta->html, true);
        self::assertIsArray($json, $resposta->status . ' ' . $resposta->html . $this->app->log('servidor'));

        return $json;
    }

    private function editar(string $rota, string $id, array $campos, string $idioma = ''): CadastroHttpResposta
    {
        $destino = "$rota/editar/" . ($idioma === '' ? '' : '?' . ltrim($idioma, '&'));
        $envio = $campos + $this->formulario("$rota/editar/?id=$id$idioma");
        $resposta = $this->operador->post($destino, $envio);
        // REQ-381: mover ou renomear com vínculos devolve a prévia; confirmar é reenviar com o token.
        if (preg_match('/name="confirmacao_impacto" value="([0-9a-f]+)"/', $resposta->html, $m)) $resposta = $this->operador->post($destino, ['confirmacao_impacto' => $m[1]] + $envio);

        return $resposta;
    }

    private function texto(string $rota, string $modulo, string $valor): CadastroHttpResposta
    {
        $campos = $this->formulario("$rota?id=$modulo");
        $nomes = preg_grep('/^valor-\d+$/', array_keys($campos));
        self::assertNotSame([], $nomes, $rota);

        return $this->operador->post($rota, [reset($nomes) => $valor] + $campos);
    }

    private function recusado(callable $acao, string $trecho = self::PROTEGIDO): void
    {
        $antes = $this->estado();
        $resposta = $acao();
        self::assertSame($antes, $this->estado());
        self::assertContains($resposta->status, [301, 302, 303], $resposta->html);
        $html = $this->operador->get($resposta->local)->html;
        $alerta = preg_match('/"alert":(\{.*?\})/', $html, $m) ? (json_decode($m[1], true)['msg'] ?? $m[1]) : 'sem alerta em ' . $resposta->local;
        self::assertStringContainsString($trecho, $alerta);
    }

    private function estado(): array
    {
        $tudo = [];
        foreach (['modulos', 'modulos_operacoes', 'modulos_grupos', 'variaveis', 'usuarios_perfis', 'usuarios_perfis_modulos', 'usuarios_perfis_modulos_operacoes'] as $tabela) $tudo[$tabela] = md5(json_encode($this->app->consultar("SELECT * FROM $tabela")));
        $tudo['usuarios'] = $this->app->consultar('SELECT id_usuarios, id, id_usuarios_perfis, status FROM usuarios');

        return $tudo;
    }

    private function concessoes(): array
    {
        return [$this->app->consultar('SELECT * FROM usuarios_perfis_modulos'), $this->app->consultar('SELECT * FROM usuarios_perfis_modulos_operacoes')];
    }

    private function formulario(string $rota): array
    {
        $resposta = $this->operador->get($rota);
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">' . $resposta->html);
        $xpath = new DOMXPath($dom);
        $campos = [];
        foreach ($xpath->query('//form[.//input[@name="_gestor-atualizar" or @name="_gestor-adicionar"]]//*[self::input or self::select or self::textarea][@name]') as $campo) {
            $nome = $campo->getAttribute('name');
            if ($campo->nodeName === 'select') $campos[$nome] = (string)$xpath->evaluate('string(.//option[@selected]/@value)', $campo);
            elseif ($campo->nodeName === 'textarea') $campos[$nome] = $campo->textContent;
            elseif ($campo->getAttribute('type') !== 'checkbox') $campos[$nome] = $campo->getAttribute('value');
            elseif ($campo->getAttribute('data-checked') === 'checked' || $campo->hasAttribute('checked')) $campos[$nome] = $campo->getAttribute('value') ?: 'on';
        }
        self::assertNotSame([], $campos, $rota . ' ' . $resposta->status . ' ' . $resposta->local);

        return $campos + ['_csrf_token' => $resposta->csrf()];
    }

    private function escrita(): PDO
    {
        $pdo = new PDO('sqlite:' . $this->app->banco(), null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('PRAGMA busy_timeout = 5000');

        return $pdo;
    }

    /** Só pastas deste teste: o pacote no diretório temporário e o plugin de nome aleatório. */
    private static function apagar(string $pasta): void
    {
        if (!is_dir($pasta) || !preg_match('~/(pacote|req413-[0-9a-f]{8})$~', str_replace('\\', '/', $pasta))) return;
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($pasta, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($pasta);
    }
}
