<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/Fixtures/CadastroHttpIsolado.php';

/**
 * REQ-410 / BATCH-420: o perfil padrão de cada idioma só muda por troca explícita, pela tela real e por HTTP.
 *
 * Semente do Core: #2 `consumidores` (en) e #4 `consumidores` (pt-br) são os padrões. O teste acrescenta o #5
 * `basico` (pt-br), o #6 `basic` (en) e o #7 `parado` (pt-br, inativo). O operador é o administrador (#3).
 */
final class PerfilPadraoReq410IntegracaoTest extends TestCase
{
    private const SENHA = 'OperadorReq410!';
    private const INICIAL = ['en' => [2], 'pt-br' => [4]];

    private ?CadastroHttpIsolado $app = null;
    private CadastroHttpVisitante $operador;
    private string $csrf = '';

    protected function setUp(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) self::markTestSkipped('pdo_sqlite necessário');
        $this->app = CadastroHttpIsolado::iniciar(['APP_ENV' => 'development', 'AUTH_API_ALLOWED_PROFILES' => '1,3', 'SIGNUP_PUBLIC_ENABLED' => 'true'],
            static function (PDO $banco): void {
                foreach (['usuarios-perfis', 'interface'] as $modulo) CadastroHttpIsolado::recursosPendentes($banco, $modulo);
                $pasta = CONN2FLOW_GESTOR_ROOT . '/modulos/usuarios-perfis/resources/';
                foreach (['pt-br', 'en'] as $idioma) {
                    foreach (['adicionar', 'editar'] as $tela) {
                        $id = "usuarios-perfis-$tela";
                        $banco->prepare('UPDATE paginas SET html=? WHERE id=? AND language=?')->execute([file_get_contents("$pasta$idioma/pages/$id/$id.html"), $id, $idioma]);
                    }
                }
                $banco->exec("INSERT INTO usuarios_perfis (id_usuarios_perfis, nome, id, language, status) VALUES (5, 'Básico', 'basico', 'pt-br', 'A'),
                    (6, 'Basic', 'basic', 'en', 'A'), (7, 'Parado', 'parado', 'pt-br', 'I')");
                $banco->prepare("UPDATE usuarios SET senha=?, id_usuarios_perfis=3 WHERE usuario='admin'")->execute([password_hash(self::SENHA, PASSWORD_DEFAULT)]);
            });
        self::assertSame(self::INICIAL, $this->padroes());
        $this->operador = $this->app->visitante('203.0.113.7');
        $this->operador->post('signin/', ['usuario' => 'admin', 'senha' => self::SENHA] + $this->operador->get('signin/')->campos('_gestor-form-logar'));
        $this->csrf = $this->operador->get('usuarios-perfis/')->csrf();
    }

    protected function tearDown(): void
    {
        $this->app?->encerrar();
        $this->app = null;
    }

    /** O achado urgente do BATCH-412. A leitura é a do resolvedor real, a mesma da conversão do Site 277. */
    public function testCriarOuEditarPerfilComumNaoMudaOPadrao(): void
    {
        $antes = [$this->resolver('pt-br'), $this->resolver('en')];
        self::assertSame([[true, 4], [true, 2]], $antes);

        $this->salvar('adicionar/', ['nome' => 'Vendedores']);
        self::assertCount(1, $this->app->consultar("SELECT id FROM usuarios_perfis WHERE id='vendedores'"));
        self::assertSame([self::INICIAL, $antes], [$this->padroes(), [$this->resolver('pt-br'), $this->resolver('en')]]);

        $this->salvar('editar/?id=vendedores', ['nome' => 'Vendas']);
        $this->salvar('editar/?id=consumidores', ['max_sub_users' => '3']);
        self::assertSame([self::INICIAL, $antes], [$this->padroes(), [$this->resolver('pt-br'), $this->resolver('en')]]);

        // Quem se cadastra depois disso continua entrando com o perfil padrão.
        $this->app->visitante('198.51.100.9')->cadastrar(['nome' => 'Ana', 'email' => 'ana@example.invalid', 'senha' => 'SenhaDaAna410!']);
        self::assertSame(4, (int)$this->app->consultar("SELECT id_usuarios_perfis FROM usuarios WHERE email='ana@example.invalid'")[0]['id_usuarios_perfis']);
    }

    public function testTrocaExplicitaValeSoNoIdiomaDoRegistro(): void
    {
        $this->salvar('editar/?id=basico', $this->marcar());
        self::assertSame(['en' => [2], 'pt-br' => [5]], $this->padroes());
        self::assertSame([[true, 5], [true, 2]], [$this->resolver('pt-br'), $this->resolver('en')]);
        self::assertStringContainsString('padrao-alterado', $this->app->log('autoridade-administrativa'));

        // Registro em inglês aberto com o painel em português.
        $this->salvar('editar/?id=basic&record_lang=en', $this->marcar());
        self::assertSame(['en' => [6], 'pt-br' => [5]], $this->padroes());

        // O mesmo identificador existe nos dois idiomas: só a linha do idioma aberto volta a ser padrão.
        $this->salvar('editar/?id=consumidores', $this->marcar());
        self::assertSame(['en' => [6], 'pt-br' => [4]], $this->padroes());

        // Criar já como padrão.
        $this->salvar('adicionar/', ['nome' => 'Clientes'] + $this->marcar());
        $novo = (int)$this->app->consultar("SELECT id_usuarios_perfis FROM usuarios_perfis WHERE id='clientes'")[0]['id_usuarios_perfis'];
        self::assertSame(['en' => [6], 'pt-br' => [$novo]], $this->padroes());
    }

    public function testTrocaObsoletaOuSemConfirmacaoNaoGrava(): void
    {
        $aberta = $this->formulario('editar/?id=basico');
        $aba = $this->formulario('editar/?id=consumidores');
        self::assertSame(['on', ''], [$aba['padrao'] ?? null, $aba['padrao_confirmado'] ?? null]);
        $this->recusado('confirme a troca', 'editar/', ['nome' => 'Outro nome', 'padrao' => 'on'] + $aberta);
        $this->recusado('padrão mudou', 'editar/', ['nome' => 'Outro nome', 'padrao' => 'on', 'padrao_versao' => null, 'padrao_confirmado' => '1'] + $aberta);

        // Página personalizada sem os campos novos: salvar o perfil padrão continua funcionando e não mexe nele.
        $antiga = array_diff_key($aba, ['padrao_versao' => 1, 'padrao_confirmado' => 1]);
        $this->operador->post('usuarios-perfis/editar/', ['max_sub_users' => '5'] + $antiga);
        self::assertSame(5, (int)$this->app->consultar('SELECT max_sub_users FROM usuarios_perfis WHERE id_usuarios_perfis=4')[0]['max_sub_users']);
        self::assertSame(self::INICIAL, $this->padroes());
        // REQ-380: o salvamento acima envelheceu a aba; a troca do padrão, abaixo, não envelhece.
        $aba = $this->formulario('editar/?id=consumidores');

        $this->sql("INSERT INTO usuarios_perfis (id_usuarios_perfis, nome, id, language, status, padrao) VALUES (8, 'Terceiro', 'terceiro', 'pt-br', 'A', 1)");
        $this->sql('UPDATE usuarios_perfis SET padrao=NULL WHERE id_usuarios_perfis=4');
        $this->recusado('padrão mudou', 'editar/', ['nome' => 'Outro nome'] + $this->marcar() + $aberta);
        self::assertSame(['en' => [2], 'pt-br' => [8]], $this->padroes());

        // A outra aba mostrava `consumidores` como padrão. Salvar outra coisa nela não é pedido de troca.
        $this->operador->post('usuarios-perfis/editar/', ['max_sub_users' => '2'] + $aba);
        self::assertSame(2, (int)$this->app->consultar('SELECT max_sub_users FROM usuarios_perfis WHERE id_usuarios_perfis=4')[0]['max_sub_users']);
        self::assertSame(['en' => [2], 'pt-br' => [8]], $this->padroes());
    }

    public function testUnicoPadraoNaoSaiSemSubstituto(): void
    {
        $unico = 'ficaria sem perfil padrão';
        $this->recusado($unico, 'editar/', ['nome' => 'Rebatizado', 'padrao' => null] + $this->formulario('editar/?id=consumidores'));
        $this->recusadoGet($unico, 'status', 'I');
        $this->recusadoGet($unico, 'excluir');

        // Trocado só em português, o mesmo perfil ainda é o único em inglês.
        $this->salvar('editar/?id=basico', $this->marcar());
        $this->recusadoGet('Inglês', 'status', 'I');
        $this->salvar('editar/?id=basic&record_lang=en', $this->marcar());
        $this->operador->get($this->acao('status', 'I'));
        self::assertSame([['status' => 'I'], ['status' => 'I']], $this->app->consultar("SELECT status FROM usuarios_perfis WHERE id='consumidores'"));
        $this->operador->get($this->acao('excluir'));
        self::assertSame([['status' => 'D'], ['status' => 'D']], $this->app->consultar("SELECT status FROM usuarios_perfis WHERE id='consumidores'"));
        self::assertSame(['en' => [6], 'pt-br' => [5]], $this->padroes());
    }

    /** Sobra resolvida por exclusão: a marca sai junto, para a atualização que devolve o perfil não a trazer de volta. */
    public function testExclusaoLimpaAMarcaDePadrao(): void
    {
        $this->salvar('editar/?id=basic&record_lang=en', $this->marcar());
        $this->sql('UPDATE usuarios_perfis SET padrao=1 WHERE id_usuarios_perfis IN (4, 5)');
        $this->operador->get($this->acao('excluir'));
        self::assertSame([['status' => 'D', 'padrao' => null], ['status' => 'D', 'padrao' => null]], $this->app->consultar("SELECT status, padrao FROM usuarios_perfis WHERE id='consumidores'"));
        self::assertSame(['en' => [6], 'pt-br' => [5]], $this->padroes());
    }

    public function testPerfilNaoBasicoNaoViraPadraoENadaFicaPelaMetade(): void
    {
        foreach (['administradores', 'parado'] as $id) {
            $this->recusado('perfil básico', 'editar/', ['nome' => 'Rebatizado'] + $this->marcar() + $this->formulario('editar/?id=' . $id));
        }
        // A permissão entra no mesmo envio: vale o perfil como ficaria.
        $campos = $this->formulario('editar/?id=basico', $todas);
        $this->recusado('perfil básico', 'editar/', ['nome' => 'Rebatizado', $todas['admin-cron'] => 'admin-cron'] + $this->marcar() + $campos);
        $campos = $this->formulario('adicionar/', $todas);
        $this->recusado('perfil básico', 'adicionar/', ['nome' => 'Novo', $todas['admin-cron'] => 'admin-cron'] + $this->marcar() + $campos);
    }

    /** Permissão administrativa no padrão em uso equivale a perdê-lo. */
    public function testPadraoEmUsoNaoRecebePermissaoAdministrativa(): void
    {
        $campos = $this->formulario('editar/?id=consumidores', $todas);
        foreach ([['admin-cron'], ['gerenciar-publicacao-api']] as [$item]) {
            $this->recusado('deixaria de valer', 'editar/', ['nome' => 'Rebatizado', $todas[$item] => $item] + $campos);
        }
        // Módulo comum entra.
        $this->operador->post('usuarios-perfis/editar/', [$todas['forms'] => 'forms'] + $campos);
        self::assertCount(1, $this->app->consultar("SELECT * FROM usuarios_perfis_modulos WHERE perfil='consumidores' AND modulo='forms'"));

        // O que já não era aceito continua editável, inclusive para receber outra permissão ou voltar a ser básico.
        $this->sql("INSERT INTO usuarios_perfis_modulos (perfil, modulo) VALUES ('consumidores', 'admin-cron')");
        self::assertFalse($this->resolver('pt-br')[0]);
        $this->salvar('editar/?id=consumidores', [$todas['admin-paginas'] => 'admin-paginas', 'max_sub_users' => '7']);
        self::assertCount(2, $this->app->consultar("SELECT * FROM usuarios_perfis_modulos WHERE perfil='consumidores' AND modulo IN ('admin-cron','admin-paginas')"));
        $this->salvar('editar/?id=consumidores', [$todas['admin-paginas'] => '', $todas['admin-cron'] => '']);
        self::assertSame([[true, 4], [true, 2]], [$this->resolver('pt-br'), $this->resolver('en')]);

        // Com outro padrão no lugar, nos dois idiomas, a permissão entra.
        $this->salvar('editar/?id=basico', $this->marcar());
        $this->salvar('editar/?id=basic&record_lang=en', $this->marcar());
        $this->salvar('editar/?id=consumidores', [$todas['admin-cron'] => 'admin-cron']);
        self::assertCount(1, $this->app->consultar("SELECT * FROM usuarios_perfis_modulos WHERE perfil='consumidores' AND modulo='admin-cron'"));
    }

    public function testTelaMostraOPadraoDeCadaIdiomaEOrientaQuandoFaltaOuSobra(): void
    {
        $html = $this->operador->get('usuarios-perfis/editar/?id=basico')->html;
        self::assertStringContainsString('Padrão atual em Português (Brasil): Consumidores', $html);
        self::assertStringContainsString('Padrão atual em Inglês: Consumers', $html);
        self::assertMatchesRegularExpression('/data-confirmar="[^"]*sai Consumidores[^"]*Contas que já existem/', $html);
        self::assertStringNotContainsString('@[[default-profile', $html);

        // O formulário de um registro de outro idioma volta para o mesmo idioma, com a versão dele.
        $html = $this->operador->get('usuarios-perfis/editar/?id=basic&record_lang=en')->html;
        self::assertMatchesRegularExpression('/<form[^>]*action="[^"]*record_lang=en/', $html);
        self::assertStringContainsString('name="padrao_versao" value="en:2"', $html);

        // Painel em inglês.
        $html = $this->operador->get('en/usuarios-perfis/editar/?id=basic')->html;
        self::assertStringContainsString('Current default in English: Consumers', $html);
        self::assertStringContainsString('replaces Consumers. New sign-ups', $html);
        $this->operador->get('pt-br/usuarios-perfis/');

        // Sem reparo automático: abrir e salvar não escolhe por ninguém.
        $this->sql('UPDATE usuarios_perfis SET padrao=NULL WHERE id_usuarios_perfis=2');
        $this->sql("UPDATE usuarios_perfis SET padrao=1, nome='<b>Básico</b>' WHERE id_usuarios_perfis=5");
        $html = $this->operador->get('usuarios-perfis/adicionar/')->html;
        self::assertStringContainsString('Nenhum perfil padrão em Inglês', $html);
        self::assertStringContainsString('Mais de um perfil padrão em Português (Brasil): Consumidores, &lt;b&gt;Básico&lt;/b&gt;', $html);
        $this->salvar('adicionar/', ['nome' => 'Comum']);
        $this->salvar('editar/?id=consumidores', ['max_sub_users' => '1']);
        self::assertSame(['pt-br' => [4, 5]], $this->padroes());

        // Escolha explícita resolve, inclusive num perfil que já estava marcado.
        $this->salvar('editar/?id=consumidores', $this->marcar());
        $this->salvar('editar/?id=basic&record_lang=en', $this->marcar());
        self::assertSame(['en' => [6], 'pt-br' => [4]], $this->padroes());
    }

    private function marcar(): array
    {
        return ['padrao' => 'on', 'padrao_confirmado' => '1'];
    }

    /** Abre a tela e envia o formulário dela com as mudanças. */
    private function salvar(string $rota, array $mudar): void
    {
        $resposta = $this->operador->post('usuarios-perfis/' . strtok($rota, '?') . (str_contains($rota, 'record_lang') ? '?record_lang=en' : ''), $mudar + $this->formulario($rota));
        self::assertStringContainsString('editar/?id=', $resposta->local, $resposta->html . $this->app->log('servidor'));
        self::assertStringNotContainsString('Fatal', $this->app->log('servidor'));
    }

    private function recusado(string $trecho, string $rota, array $campos): void
    {
        $this->semMudar($trecho, fn() => $this->operador->post('usuarios-perfis/' . $rota, array_filter($campos, static fn($valor) => $valor !== null)));
    }

    private function recusadoGet(string $trecho, string $acao, string $status = ''): void
    {
        $this->semMudar($trecho, fn() => $this->operador->get($this->acao($acao, $status)));
    }

    private function acao(string $acao, string $status = ''): string
    {
        return 'usuarios-perfis/?' . http_build_query(['opcao' => $acao, 'id' => 'consumidores', 'status' => $status, '_csrf_token' => $this->csrf, 'redirect' => 'usuarios-perfis/']);
    }

    private function semMudar(string $trecho, callable $acao): void
    {
        $estado = fn() => array_map(fn($tabela) => $this->app->consultar("SELECT * FROM $tabela"), ['usuarios_perfis', 'usuarios_perfis_modulos', 'usuarios_perfis_modulos_operacoes', 'historico']);
        $antes = $estado();
        $resposta = $acao();
        self::assertSame($antes, $estado(), $trecho);
        $html = $this->operador->get($resposta->local)->html;
        $alerta = preg_match('/"alert":(\{.*?\})/', $html, $m) ? (string)(json_decode($m[1], true)['msg'] ?? '') : 'sem alerta em ' . $resposta->local;
        self::assertStringContainsString($trecho, $alerta);
    }

    /** Campos do formulário como o navegador os enviaria. `$todas` recebe valor => nome de cada permissão. */
    private function formulario(string $rota, ?array &$todas = null): array
    {
        $resposta = $this->operador->get('usuarios-perfis/' . $rota);
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">' . $resposta->html);
        $campos = $todas = [];
        foreach ((new DOMXPath($dom))->query('//form[.//input[@name="_gestor-atualizar" or @name="_gestor-adicionar"]]//input[@name]') as $campo) {
            $nome = $campo->getAttribute('name');
            if ($campo->getAttribute('type') !== 'checkbox') {
                $campos[$nome] = $campo->getAttribute('value');
                continue;
            }
            $todas[$campo->getAttribute('value')] = $nome;
            if ($campo->getAttribute('data-checked') === 'checked') $campos[$nome] = $campo->getAttribute('value') ?: 'on';
        }
        self::assertNotSame([], $campos, $rota . ' ' . $resposta->status . ' ' . $resposta->local);
        unset($campos['_gestor-nao-alterar-id']);

        return $campos + ['_csrf_token' => $resposta->csrf()];
    }

    /** @return array<string,int[]> Perfis marcados, por idioma. */
    private function padroes(): array
    {
        $padroes = [];
        foreach ($this->app->consultar("SELECT id_usuarios_perfis, language FROM usuarios_perfis WHERE padrao IS NOT NULL AND status!='D' ORDER BY language, id_usuarios_perfis") as $linha) {
            $padroes[$linha['language']][] = (int)$linha['id_usuarios_perfis'];
        }

        return $padroes;
    }

    /** @return array{0:bool,1:int} O resolvedor real lendo o banco desta instalação. */
    private function resolver(string $idioma): array
    {
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/cadastro-publico.php';
        $r = cadastro_publico_perfil_resolver($idioma, 0, null, ['1', '3'], [
            'padroes' => fn($lingua) => $this->app->consultar("SELECT id_usuarios_perfis, id, nome, status, language FROM usuarios_perfis WHERE padrao IS NOT NULL AND language=? AND status!='D'", [$lingua]),
            'permissoes' => fn($perfil) => ['ok' => true,
                'modulos' => array_column($this->app->consultar('SELECT modulo FROM usuarios_perfis_modulos WHERE perfil=?', [$perfil]), 'modulo'),
                'operacoes' => array_column($this->app->consultar('SELECT operacao FROM usuarios_perfis_modulos_operacoes WHERE perfil=?', [$perfil]), 'operacao')],
        ]);

        return [$r['valido'], (int)($r['perfil']['id_usuarios_perfis'] ?? 0)];
    }

    private function sql(string $sql): void
    {
        $pdo = new PDO('sqlite:' . $this->app->banco(), null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('PRAGMA busy_timeout = 5000');
        $pdo->exec($sql);
    }
}
