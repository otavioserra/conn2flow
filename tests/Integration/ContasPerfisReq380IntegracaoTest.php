<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/Fixtures/CadastroHttpIsolado.php';

/**
 * REQ-380 / BATCH-390: filtros de contas, fim das sessões e tokens e prévia das permissões, pelas telas reais.
 *
 * Contas: `operador`, `p1` e `p3` administram; `p4` confirmou o e-mail; `p5` é da equipe de `p1`; `p6` está suspensa e tem
 * `-` no usuário; `p7` tem a sessão aberta no próprio cadastro.
 */
final class ContasPerfisReq380IntegracaoTest extends TestCase
{
    private const SENHA = 'OperadorReq380!';

    private ?CadastroHttpIsolado $app = null;
    private CadastroHttpVisitante $operador;
    private string $csrf = '';

    protected function setUp(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) self::markTestSkipped('pdo_sqlite necessário');
        $this->app = CadastroHttpIsolado::iniciar(['APP_ENV' => 'development', 'AUTH_API_ALLOWED_PROFILES' => '1'], static function (PDO $banco): void {
            foreach (['usuarios', 'usuarios-perfis', 'interface'] as $modulo) CadastroHttpIsolado::recursosPendentes($banco, $modulo);
            foreach (['usuarios', 'usuarios-editar'] as $pagina) {
                foreach (['pt-br', 'en'] as $idioma) {
                    $banco->prepare('UPDATE paginas SET html = ? WHERE id = ? AND language = ?')
                        ->execute([file_get_contents(CONN2FLOW_GESTOR_ROOT . "/modulos/usuarios/resources/$idioma/pages/$pagina/$pagina.html"), $pagina, $idioma]);
                }
            }
            $banco->prepare("UPDATE usuarios SET senha = ?, id_usuarios_perfis = 1, id = 'operador', email_confirmado = 0 WHERE usuario = 'admin'")->execute([password_hash(self::SENHA, PASSWORD_DEFAULT)]);
            $usuario = $banco->query("SELECT * FROM usuarios WHERE usuario = 'admin'")->fetch(PDO::FETCH_ASSOC);
            foreach ([1 => [], 3 => [], 4 => ['email_confirmado' => 1], 5 => ['id_usuarios_perfis' => 4, 'id_usuarios_pai' => 101, 'nome' => '<b>Cinco</b>'],
                6 => ['id_usuarios_perfis' => 4, 'status' => 'I', 'usuario' => 'joao-silva'], 7 => ['id_usuarios_perfis' => 4]] as $n => $dados) {
                $pessoa = $dados + ['id_usuarios' => 100 + $n, 'id_usuarios_perfis' => $n, 'id' => 'p' . $n, 'nome' => 'Pessoa ' . $n, 'usuario' => 'pessoa' . $n, 'email' => "p$n@example.invalid"] + $usuario;
                $banco->prepare('INSERT INTO usuarios (' . implode(',', array_keys($pessoa)) . ') VALUES (' . rtrim(str_repeat('?,', count($pessoa)), ',') . ')')->execute(array_values($pessoa));
            }
            $banco->exec('INSERT INTO usuarios_tokens (id_usuarios, pubID, expiration, metodo_login) VALUES (107, \'s7\', ' . (time() + 9000) . ", 'signup')");
        });
        $this->operador = $this->app->visitante('203.0.113.8');
        $this->operador->post('signin/', ['usuario' => 'admin', 'senha' => self::SENHA] + $this->operador->get('signin/')->campos('_gestor-form-logar'));
        $this->csrf = $this->operador->get('usuarios/')->csrf();
    }

    protected function tearDown(): void
    {
        $this->app?->encerrar();
        $this->app = null;
    }

    public function testFiltrosPaginamEContamNoServidor(): void
    {
        $this->operador->post('usuarios/adicionar/', ['nome' => 'nova', 'usuario' => 'nova', 'usuario-perfil' => '4', 'email' => 'nova@example.invalid',
            'email-2' => 'nova@example.invalid', 'senha' => self::SENHA, 'senha-2' => self::SENHA] + $this->formulario('usuarios/adicionar/'));

        $esperado = [
            'origin=panel' => ['nova'], 'origin=signup' => ['p4', 'p7'], 'origin=team' => ['p5'], 'origin=unknown' => ['operador', 'p1', 'p3', 'p6'],
            'profile=administradores' => ['operador', 'p1', 'p3'], 'profile=consumidores' => ['nova', 'p4', 'p5', 'p6', 'p7'],
            'confirmation=yes' => ['p4'], 'confirmation=no' => ['nova', 'operador', 'p1', 'p3', 'p5', 'p6', 'p7'],
            'state=active' => ['nova', 'operador', 'p1', 'p3', 'p4', 'p5', 'p7'], 'state=suspended' => ['p6'], 'state=online' => ['operador', 'p7'], 'state=offline' => ['nova', 'p1', 'p3', 'p4', 'p5'],
            'access=administrator' => ['operador', 'p1', 'p3'], 'access=privileged' => ['operador', 'p1', 'p3'], 'access=common' => ['nova', 'p4', 'p5', 'p6', 'p7'],
            'origin=unknown&filter_state=active&filter_access=common' => [],
            // Valor fora da lista não filtra nem chega ao SQL.
            "origin=x' OR 1=1 -- " => ['nova', 'operador', 'p1', 'p3', 'p4', 'p5', 'p6', 'p7'],
        ];
        foreach ($esperado as $filtro => $ids) {
            $lista = $this->listar($filtro);
            self::assertSame($ids, $this->ids($lista), $filtro);
            self::assertSame([8, count($ids)], [$lista['recordsTotal'], $lista['recordsFiltered']], $filtro);
        }

        // O acesso é o efetivo: sem o perfil de administrador ativo, ninguém daquele perfil administra.
        $this->escrita("UPDATE usuarios_perfis SET status='I' WHERE id_usuarios_perfis=3");
        self::assertSame(['operador', 'p1'], $this->ids($this->listar('access=privileged')));

        // Páginas do conjunto filtrado, sem repetir nem pular.
        $paginas = [];
        foreach ([0, 2, 4] as $inicio) $paginas = array_merge($paginas, array_column($this->listar('profile=consumidores', ['start' => $inicio, 'length' => 2])['data'], 'id'));
        sort($paginas);
        self::assertSame(['nova', 'p4', 'p5', 'p6', 'p7'], $paginas);

        $linha = $this->listar('origin=team')['data'][0];
        self::assertSame('Consumidores', $linha['id_usuarios_perfis']);
        self::assertSame([], $this->app->consultar("SELECT variavel FROM sessoes_variaveis WHERE variavel LIKE 'usuarios-listar-%-interface-%' AND variavel NOT LIKE 'usuarios-listar-interface-%'"));

        $tela = $this->operador->get('usuarios/?filter_profile=consumidores&filter_state=nada')->html;
        self::assertStringContainsString('<option value="consumidores" selected>Consumidores</option>', $tela);
        self::assertStringContainsString('"displayStart":0', $tela);
        self::assertMatchesRegularExpression('~"url":"[^"]*usuarios\\\\?/\?filter_profile=consumidores"~', $tela);
        self::assertStringContainsString('Origem desconhecida', $this->operador->get('usuarios/editar/?id=p3')->html);
        self::assertStringNotContainsString('Fatal', $this->app->log('servidor'));
    }

    public function testSuspenderEncerraTokensEReativarNaoOsDevolve(): void
    {
        $abertos = fn(int $conta) => [
            count($this->app->consultar("SELECT 1 FROM usuarios_tokens WHERE id_usuarios=$conta")),
            count($this->app->consultar("SELECT 1 FROM oauth2_tokens WHERE id_usuarios=$conta")),
            count($this->app->consultar("SELECT 1 FROM usuarios_api_tokens WHERE id_usuarios=$conta AND status='A'")),
        ];
        foreach ([103, 104, 106] as $conta) {
            $this->escrita("INSERT INTO oauth2_tokens (id_usuarios, pubID, tipo) VALUES ($conta, 'o$conta', 'access'), ($conta, 'r$conta', 'refresh')");
            $this->escrita("INSERT INTO usuarios_api_tokens (id_usuarios, nome, token_prefix, token_hash, status) VALUES ($conta, 'chave', 'x', 'h$conta', 'A')");
        }
        $this->escrita("INSERT INTO usuarios_tokens (id_usuarios, pubID, expiration) VALUES (104, 's4', " . (time() + 9000) . ')');
        self::assertSame([1, 2, 1], $abertos(104));

        $html = $this->operador->get('usuarios/editar/?id=p4')->html;
        self::assertStringContainsString('não entra até ser reativada e nada dela é excluído', $html);
        self::assertStringContainsString('encerrados na hora e não voltam', $html);
        $volta = $this->acao('p4', 'I', 'filter_profile=consumidores&');
        self::assertStringEndsWith('usuarios/?filter_profile=consumidores', $volta->local);
        self::assertSame([0, 0, 0], $abertos(104));
        self::assertStringContainsString('não são restaurados', $this->operador->get('usuarios/editar/?id=p4')->html);
        $this->acao('p4', 'A');
        self::assertSame(['A', [0, 0, 0]], [$this->conta('p4')['status'], $abertos(104)]);

        // Suspensa antes desta regra: o que ficou gravado também não volta.
        $this->acao('p6', 'A');
        self::assertSame(['A', [0, 0, 0]], [$this->conta('p6')['status'], $abertos(106)]);
        // Terceiros ficam como estavam, e "ativar" quem já está ativo não derruba ninguém.
        $this->acao('p3', 'A');
        self::assertSame([0, 2, 1], $abertos(103));
    }

    public function testContaExistenteComHifenSalvaESoEla(): void
    {
        $aceita = function (string $rota, string $valor): bool {
            self::assertSame(1, preg_match('~regExp\[(\\\\/\^[^"]*?\$\\\\/gi)\]~', $this->operador->get($rota)->html, $m), $rota);
            $regex = json_decode('"' . $m[1] . '"');

            return preg_match(substr($regex, 0, -2) . 'i', $valor) === 1;
        };
        foreach (['joao-silva' => true, 'joaosilva' => true, 'joao-silva2' => false, 'outra-conta' => false] as $valor => $ok) self::assertSame($ok, $aceita('usuarios/editar/?id=p6', $valor), $valor);
        self::assertFalse($aceita('usuarios/editar/?id=p4', 'pessoa-4'));
        self::assertFalse($aceita('usuarios/adicionar/', 'joao-silva'));

        $this->operador->post('usuarios/editar/', ['nome_conta' => 'Conta do João'] + $this->formulario('usuarios/editar/?id=p6'));
        self::assertSame(['Conta do João', 'joao-silva'], [$this->conta('p6')['nome_conta'], $this->conta('p6')['usuario']]);
    }

    public function testPreviaUsaOCaminhoDoSalvamentoENaoGrava(): void
    {
        $this->escrita("DELETE FROM usuarios_perfis_modulos WHERE perfil='administradores' AND modulo='admin-paginas'");
        $envio = $this->permissoes('administradores', ['admin-paginas'], ['admin-cron']);
        $antes = $this->estado();
        $previa = $this->previa('editar', $envio);
        self::assertSame($antes, $this->estado());
        self::assertSame(['admin-paginas'], $previa['diferencas']['modulo']['incluir']);
        self::assertSame(['admin-cron'], $previa['diferencas']['modulo']['retirar']);
        self::assertSame(['ativas' => 4, 'suspensas' => 0, 'equipe' => 1], $previa['contas']);
        self::assertStringContainsString('<b>Módulos que entram:</b>', $previa['mensagem']);
        self::assertStringContainsString('Contas atingidas: 4 (ativas: 4, suspensas: 0).', $previa['mensagem']);

        // Recusas do salvamento aparecem na prévia, e ela continua sem gravar.
        self::assertStringContainsString('ficaria sem administrador', $this->previa('editar', $this->permissoes('administradores', [], ['usuarios']))['recusa']);
        self::assertStringContainsString('administrativas', $this->previa('editar', $this->permissoes('consumidores', ['admin-environment'], []))['recusa']);
        self::assertArrayHasKey('recusa', $this->previa('editar', ['nome' => 'x'] + $envio));
        self::assertArrayHasKey('recusa', $this->previa('editar', ['_gestor-registro-id' => 'nenhum'] + $envio));
        self::assertFalse($this->previa('editar', $this->permissoes('consumidores', [], []))['mudou']);
        $novo = $this->previa('adicionar', ['nome' => 'Rascunho'] + $this->formulario('usuarios-perfis/adicionar/'));
        self::assertSame([0, 0], [$novo['contas']['ativas'], $novo['contas']['suspensas']]);
        self::assertSame($antes, $this->estado());

        // O salvamento grava exatamente o que a prévia mostrou.
        $modulos = fn() => array_column($this->app->consultar("SELECT modulo FROM usuarios_perfis_modulos WHERE perfil='administradores'"), 'modulo');
        $tinha = $modulos();
        $this->operador->post('usuarios-perfis/editar/', $envio);
        self::assertEqualsCanonicalizing(array_merge(array_diff($tinha, ['admin-cron']), ['admin-paginas']), $modulos());

        // A mesma página enviada de novo, uma aba antiga e um envio sem a versão são recusados, na prévia e no salvamento.
        $aba = $this->permissoes('consumidores', ['admin-paginas'], []);
        $this->operador->post('usuarios-perfis/editar/', ['max_sub_users' => '3'] + $this->formulario('usuarios-perfis/editar/?id=consumidores'));
        $antes = $this->estado();
        foreach ([$envio, $aba, array_diff_key($this->permissoes('consumidores', [], []), ['perfil_versao' => 1])] as $velho) {
            $this->operador->post('usuarios-perfis/editar/', $velho);
            self::assertStringContainsString('mudou', $this->previa('editar', $velho)['recusa']);
        }
        self::assertSame($antes, $this->estado());
        self::assertStringNotContainsString('Fatal', $this->app->log('servidor'));
    }

    /** Outro operador salva enquanto a página é montada: ela não pode sair com os dados antigos e a versão nova. */
    public function testMudancaDuranteAMontagemEnvelheceAPagina(): void
    {
        file_put_contents($this->app->workspace . '/preludio.php', '<?php function req380_hook($linhas) { if (is_file(__DIR__ . "/mudar")) { unlink(__DIR__ . "/mudar");'
            . ' banco_query("UPDATE usuarios_perfis SET nome=\'Outro nome\' WHERE id=\'consumidores\'"); } return $linhas; }');
        $this->escrita("INSERT INTO hooks (namespace, evento, callback, tipo, prioridade, modulo, status) VALUES ('usuarios-perfis', 'grupos.listar', 'req380_hook', 'filter', 10, '', 'A')");
        touch($this->app->workspace . '/mudar');
        $aberta = $this->formulario('usuarios-perfis/editar/?id=consumidores');
        self::assertFileDoesNotExist($this->app->workspace . '/mudar');
        self::assertNotSame('Outro nome', $aberta['nome']);
        $antes = $this->estado();
        $this->operador->post('usuarios-perfis/editar/', $aberta);
        self::assertSame($antes, $this->estado());
    }

    // ===== Apoio

    private function listar(string $filtro, array $pedido = []): array
    {
        $rota = 'usuarios/?filter_' . str_replace([' ', "'"], ['%20', '%27'], $filtro);
        $resposta = $this->operador->ajax($rota, 'listar', $pedido + ['opcao' => 'listar', 'draw' => 1, 'start' => 0, 'length' => 50], $this->csrf);
        self::assertSame(200, $resposta->status, $filtro . $resposta->html);

        return $resposta->json();
    }

    private function ids(array $lista): array
    {
        $ids = array_column($lista['data'], 'id');
        sort($ids);

        return $ids;
    }

    private function acao(string $id, string $status, string $extra = ''): CadastroHttpResposta
    {
        return $this->operador->get('usuarios/?' . $extra . http_build_query(['opcao' => 'status', 'id' => $id, 'status' => $status, '_csrf_token' => $this->csrf]));
    }

    private function previa(string $opcao, array $campos): array
    {
        $resposta = $this->operador->ajax('usuarios-perfis/', 'previa', ['opcao' => $opcao] + $campos, $this->csrf);
        self::assertSame(200, $resposta->status, $resposta->html);

        return $resposta->json();
    }

    private function permissoes(string $perfil, array $marcar, array $desmarcar): array
    {
        $campos = $this->formulario('usuarios-perfis/editar/?id=' . $perfil, $todas);
        foreach ($marcar as $item) $campos[$todas[$item]] = $item;
        foreach ($desmarcar as $item) unset($campos[$todas[$item]]);

        return $campos;
    }

    /** Campos do formulário como o navegador os enviaria. `$todas` recebe valor => nome de cada permissão. */
    private function formulario(string $rota, ?array &$todas = null): array
    {
        $resposta = $this->operador->get($rota);
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">' . $resposta->html);
        $xpath = new DOMXPath($dom);
        $campos = $todas = [];
        foreach ($xpath->query('//form[.//input[@name="_gestor-atualizar" or @name="_gestor-adicionar"]]//*[self::input or self::select][@name]') as $campo) {
            $nome = $campo->getAttribute('name');
            if ($campo->nodeName === 'select') {
                $campos[$nome] = (string)$xpath->evaluate('string(.//option[@selected]/@value)', $campo);
            } elseif ($campo->getAttribute('type') === 'checkbox') {
                $todas[$campo->getAttribute('value')] = $nome;
                if ($campo->getAttribute('data-checked') === 'checked' || $campo->hasAttribute('checked')) $campos[$nome] = $campo->getAttribute('value') ?: 'on';
            } else {
                $campos[$nome] = $campo->getAttribute('value');
            }
        }
        self::assertNotSame([], $campos, $rota . ' ' . $resposta->status . ' ' . $resposta->local);

        return $campos + ['_csrf_token' => $resposta->csrf()];
    }

    private function conta(string $id): array
    {
        return $this->app->consultar('SELECT * FROM usuarios WHERE id = ?', [$id])[0];
    }

    private function estado(): array
    {
        $tudo = [];
        foreach (['usuarios', 'usuarios_perfis', 'usuarios_perfis_modulos', 'usuarios_perfis_modulos_operacoes', 'historico'] as $tabela) $tudo[$tabela] = $this->app->consultar("SELECT * FROM $tabela");

        return $tudo;
    }

    private function escrita(string $sql): void
    {
        $pdo = new PDO('sqlite:' . $this->app->banco(), null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('PRAGMA busy_timeout = 5000');
        $pdo->exec($sql);
    }
}
