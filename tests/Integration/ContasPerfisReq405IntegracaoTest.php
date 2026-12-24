<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/Fixtures/CadastroHttpIsolado.php';

/**
 * REQ-405 / BATCH-415: contas e perfis pelas telas reais, por HTTP, em instalação descartável.
 *
 * Semente do Core: #1 e #2 em inglês, #3 e #4 em PT-BR (administradores e consumidores). O teste acrescenta o #5
 * (atendimento: administra contas e perfis, sem Ambiente) e as contas 101 (#1), 103 (#3) e 104 (#4).
 */
final class ContasPerfisReq405IntegracaoTest extends TestCase
{
    private const SENHA = 'OperadorReq405!';
    private const NOVA = 'OutraSenhaReq405!';
    private const ACIMA = 'permissões administrativas que você não tem';
    private const CONCEDER = 'só pode conceder permissões administrativas que o seu perfil já tem';
    private const PUBLICA = 'só quem publica pode fazer isso';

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

    // ===== Operador que tem os módulos, mas não é administrador da instalação

    public function testModuloUsuariosNaoDaAutoridadeSobreContaPrivilegiada(): void
    {
        $this->iniciar(5);
        foreach ([['senha' => self::NOVA], ['email' => 'tomada@example.invalid'], ['usuario' => 'tomado'], ['usuario-perfil' => '4']] as $campos) {
            $this->recusado(self::ACIMA, fn() => $this->editarConta('p3', $campos));
        }
        foreach (['status', 'excluir'] as $acao) $this->recusado(self::ACIMA, fn() => $this->acao('usuarios/', $acao, 'p3', 'I'));
        // Conta privilegiada já inativa: reativar devolveria o acesso.
        $this->escrita()->exec("UPDATE usuarios SET status='I' WHERE id='p3'");
        $this->recusado(self::ACIMA, fn() => $this->acao('usuarios/', 'status', 'p3', 'A'));
        self::assertStringContainsString('conta-recusada operador=' . $this->eu . ' alvo=103 campos=situacao motivo=terceiro_privilegiado', $this->app->log('autoridade-administrativa'));
        self::assertStringNotContainsString('@', $this->app->log('autoridade-administrativa'));
    }

    public function testNinguemRecebePerfilAcimaDoOperador(): void
    {
        $this->iniciar(5);
        foreach (['1', '3'] as $perfil) {
            $this->recusado(self::CONCEDER, fn() => $this->editarConta('p4', ['usuario-perfil' => $perfil]));
            $this->recusado(self::CONCEDER, fn() => $this->editarConta('operador', ['usuario-perfil' => $perfil]));
            $this->recusado(self::CONCEDER, fn() => $this->criarConta('nova', $perfil));
        }
        // Perfil de equipe, inexistente, inativo ou adulterado não é atribuível.
        $this->escrita()->exec("INSERT INTO usuarios_perfis (id_usuarios_perfis, nome, id, language, status, id_usuarios_dono) VALUES (6, 'Equipe', 'equipe-x', 'pt-br', 'A', 104), (7, 'Parado', 'parado', 'pt-br', 'I', NULL)");
        foreach (['6', '7', '99', '4 OR 1=1'] as $perfil) {
            $this->recusado('escolha um perfil ativo', fn() => $this->editarConta('p4', ['usuario-perfil' => $perfil]));
            $this->recusado('escolha um perfil ativo', fn() => $this->criarConta('nova', $perfil));
        }
    }

    public function testAdministracaoComumEEdicaoPessoalContinuam(): void
    {
        $this->iniciar(5);
        $antes = $this->conta('p4');
        self::assertStringContainsString('editar/', $this->editarConta('p4', ['email' => 'novo4@example.invalid', 'senha' => self::NOVA])->local);
        $depois = $this->conta('p4');
        self::assertSame('novo4@example.invalid', $depois['email']);
        self::assertTrue(password_verify(self::NOVA, $depois['senha']));
        self::assertSame($antes['id_usuarios_perfis'], $depois['id_usuarios_perfis']);

        $this->criarConta('comum', '4');
        self::assertSame(['4', 'A'], [(string)$this->conta('comum')['id_usuarios_perfis'], $this->conta('comum')['status']]);
        $this->acao('usuarios/', 'status', 'p4', 'I');
        self::assertSame('I', $this->conta('p4')['status']);
        $this->acao('usuarios/', 'excluir', 'p4');
        self::assertSame('D', $this->conta('p4')['status']);

        // Só o nome de um privilegiado: não mexe em acesso.
        $this->editarConta('p3', ['nome_conta' => 'Conta Três']);
        self::assertSame('Conta Três', $this->conta('p3')['nome_conta']);
        // A própria conta: e-mail e senha.
        $this->editarConta('operador', ['email' => 'eu@example.invalid', 'senha' => self::NOVA]);
        self::assertSame('eu@example.invalid', $this->conta('operador')['email']);
    }

    public function testPerfilNaoPassaDaAutoridadeDoOperador(): void
    {
        $this->iniciar(5);
        $marcar = ['modulos' => ['admin-environment']];
        $this->recusado(self::CONCEDER, fn() => $this->editarPerfil('atendimento', $marcar));
        $this->recusado(self::CONCEDER, fn() => $this->editarPerfil('consumidores', $marcar));
        $this->recusado(self::CONCEDER, fn() => $this->editarPerfil('consumidores', ['operacoes' => ['gerenciar-publicacao-api']]));
        $this->recusado(self::CONCEDER, fn() => $this->criarPerfil('Intermediário', ['modulos' => ['admin-environment']]));
        $this->recusado(self::ACIMA, fn() => $this->editarPerfil('administradores', ['desmarcar' => ['admin-environment']]));
        $this->recusado(self::ACIMA, fn() => $this->editarPerfil('administradores', ['nome' => 'Rebatizado']));
        foreach (['status', 'excluir'] as $acao) $this->recusado(self::ACIMA, fn() => $this->acao('usuarios-perfis/', $acao, 'administradores', 'I'));

        // Item comum continua livre, e o nome também.
        // Num perfil que não é o padrão: no padrão em uso, módulo `admin-*` é recusado (REQ-410).
        $this->criarPerfil('Redatores', ['modulos' => ['admin-paginas']]);
        self::assertContains('admin-paginas', $this->modulos('redatores'));
        $this->editarPerfil('atendimento', ['nome' => 'Suporte']);
        self::assertContains('usuarios', $this->modulos('suporte'));
        self::assertSame([], $this->modulos('atendimento'));
    }

    /** As permissões são do identificador: criar ou renomear para um que já as tem também é concessão. */
    public function testIdentificadorAlheioNaoTransfereAcesso(): void
    {
        $this->iniciar(5);
        $this->escrita()->exec("INSERT INTO usuarios_perfis (id_usuarios_perfis, nome, id, language, status) VALUES (8, 'Direcao', 'direcao', 'en', 'A'), (9, 'Antiga', 'antiga', 'pt-br', 'D')");
        $this->escrita()->exec("INSERT INTO usuarios_perfis_modulos (perfil, modulo) VALUES ('direcao', 'admin-environment'), ('antiga', 'admin-environment')");
        $this->recusado(self::CONCEDER, fn() => $this->criarPerfil('Direcao', ['modulos' => ['admin-paginas']]));

        // Renomear procura um identificador livre em todos os idiomas.
        $this->editarPerfil('consumidores', ['nome' => 'Direcao']);
        self::assertSame(['admin-environment'], $this->modulos('direcao'));
        self::assertSame(['direcao-1'], array_column($this->app->consultar('SELECT id FROM usuarios_perfis WHERE id_usuarios_perfis=4'), 'id'));
        self::assertNotContains('admin-environment', $this->modulos('direcao-1'));
        // Sobras de um perfil excluído não voltam com o nome.
        $this->criarPerfil('Antiga', ['modulos' => ['admin-paginas']]);
        self::assertSame(['admin-paginas'], $this->modulos('antiga'));
    }

    // ===== Administrador

    public function testPublicacaoSoMudaPorQuemPublica(): void
    {
        // #3 administra tudo, mas a lista só traz o #1.
        $this->iniciar(3);
        $this->recusado(self::PUBLICA, fn() => $this->editarConta('p4', ['usuario-perfil' => '1']));
        $this->recusado(self::PUBLICA, fn() => $this->editarConta('operador', ['usuario-perfil' => '1']));
        $this->recusado(self::PUBLICA, fn() => $this->criarConta('nova', '1'));
        $this->recusado(self::PUBLICA, fn() => $this->editarConta('p1', ['senha' => self::NOVA]));
        $this->recusado(self::PUBLICA, fn() => $this->acao('usuarios/', 'status', 'p1', 'I'));
        // Promover a administrador que não publica é permitido a quem administra.
        $this->editarConta('p4', ['usuario-perfil' => '3']);
        self::assertSame(3, (int)$this->conta('p4')['id_usuarios_perfis']);

        // Instalação sem publicador: a administração comum segue.
        $this->escrita()->exec("UPDATE usuarios SET status='I' WHERE id='p1'");
        $this->acao('usuarios/', 'status', 'p4', 'I');
        self::assertSame('I', $this->conta('p4')['status']);
        $this->recusado('nenhuma conta publica', fn() => $this->acao('usuarios/', 'status', 'p1', 'A'));
    }

    public function testQuemPublicaPromoveEOPerfilDeOutroIdiomaFica(): void
    {
        $this->iniciar(1);
        $this->editarConta('p4', ['usuario-perfil' => '3']);
        self::assertSame(3, (int)$this->conta('p4')['id_usuarios_perfis']);

        // Painel em PT-BR, conta no perfil inglês: a opção aparece marcada e salvar o e-mail não a troca.
        $html = $this->operador->get('usuarios/editar/?id=p1')->html;
        self::assertMatchesRegularExpression('/<option value="1" selected>Administrators \(en\)<\/option>/', $html);
        $this->editarConta('p1', ['email' => 'p1b@example.invalid']);
        self::assertSame([1, 'p1b@example.invalid'], [(int)$this->conta('p1')['id_usuarios_perfis'], $this->conta('p1')['email']]);
        // Mover para outro perfil que publica.
        $this->editarConta('p4', ['usuario-perfil' => '1']);
        self::assertSame(1, (int)$this->conta('p4')['id_usuarios_perfis']);
    }

    public function testUltimoAdministradorEUltimoPublicadorFicam(): void
    {
        $this->iniciar(1);
        $this->escrita()->exec("UPDATE usuarios SET status='I' WHERE id IN ('p1', 'p3')");
        $ultimo = 'ficaria sem administrador';
        $this->recusado($ultimo, fn() => $this->acao('usuarios/', 'status', 'operador', 'I'));
        $this->recusado($ultimo, fn() => $this->acao('usuarios/', 'excluir', 'operador'));
        $this->recusado($ultimo, fn() => $this->editarConta('operador', ['usuario-perfil' => '4']));
        $this->recusado($ultimo, fn() => $this->acao('usuarios-perfis/', 'status', 'administradores', 'I'));
        $this->recusado($ultimo, fn() => $this->acao('usuarios-perfis/', 'excluir', 'administradores'));
        $this->recusado($ultimo, fn() => $this->editarPerfil('administradores', ['desmarcar' => ['usuarios']]));
        self::assertSame('last-admin', $this->excluirPropria()['code']);

        // Outro administrador que não publica: agora falta publicador.
        $this->escrita()->exec("UPDATE usuarios SET status='A' WHERE id='p3'");
        $this->recusado('ninguém que publique pela API', fn() => $this->acao('usuarios/', 'status', 'operador', 'I'));
        self::assertSame('last-publisher', $this->excluirPropria()['code']);
        self::assertStringContainsString('única conta que pode publicar pela API', $this->operador->get('perfil-usuario/')->html);
        self::assertSame('A', $this->conta('operador')['status']);
        self::assertSame([], $this->app->consultar('SELECT * FROM usuarios_exclusoes'));

        // Com outro publicador, a exclusão legítima segue até o fim.
        $this->escrita()->exec("UPDATE usuarios SET status='A' WHERE id='p1'");
        self::assertSame('success', $this->excluirPropria()['status']);
        self::assertSame('D', $this->app->consultar('SELECT status FROM usuarios WHERE id_usuarios=' . $this->eu)[0]['status']);
        self::assertSame('concluida', $this->app->consultar('SELECT status FROM usuarios_exclusoes')[0]['status']);
    }

    /** O perfil renomeado leva as permissões nas linhas de todos os idiomas, e ninguém perde o acesso. */
    public function testRenomearOPerfilAdministradorPreservaOsDoisIdiomas(): void
    {
        $this->iniciar(1);
        // Inclui os módulos que a semente cita e o Core não distribui: a tela não os mostra, então não os retira.
        $antes = $this->modulos('administradores');
        $this->editarPerfil('administradores', ['nome' => 'Diretoria']);
        self::assertSame($antes, $this->modulos('diretoria'));
        self::assertSame(['diretoria', 'diretoria'], array_column($this->app->consultar('SELECT id FROM usuarios_perfis WHERE id_usuarios_perfis IN (1, 3)'), 'id'));
        self::assertSame(200, $this->operador->get('usuarios/')->status);
    }

    public function testDesmarcarRemarcarEModuloPausado(): void
    {
        $this->iniciar(1);
        $tem = fn(string $modulo, string $perfil = 'administradores') => in_array($modulo, $this->modulos($perfil), true);
        $this->editarPerfil('administradores', ['desmarcar' => ['admin-cron']]);
        self::assertFalse($tem('admin-cron'));
        $this->editarPerfil('administradores', ['modulos' => ['admin-cron']]);
        self::assertTrue($tem('admin-cron'));

        // Pausado, o módulo some da tela; salvar o perfil não pode retirá-lo.
        $this->escrita()->exec("UPDATE modulos SET status='I' WHERE id='admin-plugins'");
        $this->editarPerfil('administradores', ['desmarcar' => ['admin-cron']]);
        self::assertSame([true, false], [$tem('admin-plugins'), $tem('admin-cron')]);
        // O mesmo com a operação de um módulo pausado; e a da tela sai quando é desmarcada.
        $operacao = fn() => count($this->app->consultar("SELECT operacao FROM usuarios_perfis_modulos_operacoes WHERE perfil='consumidores' AND operacao='gerenciar-publicacao-api'"));
        $this->escrita()->exec("INSERT INTO usuarios_perfis_modulos_operacoes (perfil, operacao) VALUES ('consumidores', 'gerenciar-publicacao-api')");
        $this->escrita()->exec("UPDATE modulos SET status='I' WHERE id='admin-environment'");
        $this->editarPerfil('consumidores', ['modulos' => ['admin-paginas']]);
        self::assertSame([true, 1], [$tem('admin-paginas', 'consumidores'), $operacao()]);
        $this->escrita()->exec("UPDATE modulos SET status='A' WHERE id='admin-environment'");
        $this->editarPerfil('consumidores', ['desmarcar' => ['gerenciar-publicacao-api']]);
        self::assertSame(0, $operacao());
    }

    /** O perfil foi renomeado antes da atualização que trouxe a operação de publicação: a semente não o alcança. */
    public function testPerfilRenomeadoAntesDaAtualizacaoContinuaAdministrando(): void
    {
        $this->iniciar(1);
        $this->editarPerfil('administradores', ['nome' => 'Diretoria']);
        $this->escrita()->exec("UPDATE usuarios_perfis_modulos_operacoes SET perfil='administradores' WHERE operacao='gerenciar-publicacao-api'");
        $this->editarConta('p1', ['senha' => self::NOVA]);
        self::assertTrue(password_verify(self::NOVA, $this->conta('p1')['senha']));
        foreach (['1', '3'] as $perfil) {
            $this->criarConta('nova' . $perfil, $perfil);
            self::assertSame($perfil, (string)$this->conta('nova' . $perfil)['id_usuarios_perfis']);
        }
        $this->recusado('só pode ser devolvida no servidor', fn() => $this->editarPerfil('diretoria', ['operacoes' => ['gerenciar-publicacao-api']]));
        $this->recusado('ficaria sem administrador', fn() => $this->editarPerfil('diretoria', ['desmarcar' => ['usuarios', 'usuarios-perfis']]));
        $this->escrita()->exec("UPDATE usuarios SET status='I' WHERE id!='operador'");
        self::assertSame('last-admin', $this->excluirPropria()['code']);
    }

    /** O processo morre no hook do projeto: a conta volta, e a segunda tentativa conclui o mesmo recibo. */
    public function testAutoexclusaoInterrompidaPodeSerRepetida(): void
    {
        $this->iniciar(5);
        $this->escrita()->exec("INSERT INTO hooks (namespace, evento, callback, tipo, prioridade, modulo, status) VALUES ('perfil-usuario', 'usuario.excluir-dados', 'req405_hook', 'action', 10, '', 'A')");
        file_put_contents($this->app->workspace . '/preludio.php', '<?php function req405_hook(...$a) { exit("interrompido"); }');
        $this->operador->ajax('perfil-usuario/', 'excluir-conta', ['senha' => self::SENHA], $this->csrf);
        $recibos = fn() => $this->app->consultar('SELECT confirmation_code, status FROM usuarios_exclusoes');
        $aberto = $recibos();
        self::assertSame(['A', ['em_andamento']], [$this->conta('operador')['status'], array_column($aberto, 'status')]);

        file_put_contents($this->app->workspace . '/preludio.php', '<?php function req405_hook(...$a) {}');
        self::assertSame($aberto[0]['confirmation_code'], $this->excluirPropria()['code']);
        self::assertSame([['status' => 'concluida'] + $aberto[0]], array_map(static fn($r) => ['status' => $r['status']] + $r, $recibos()));
        self::assertSame('D', $this->app->consultar('SELECT status FROM usuarios WHERE id_usuarios=' . $this->eu)[0]['status']);
    }

    /** Mexer no catálogo não pode tirar da comparação o que o operador não tem. */
    public function testCatalogoSensivelSoMudaPorQuemTemOItem(): void
    {
        $this->iniciar(5);
        $banco = $this->escrita();
        $banco->exec("INSERT INTO modulos_operacoes (modulo_id, nome, id, operacao, status, language, versao) VALUES ('admin-cron', 'Rodar', 'rodar', 'rodar', 'A', 'pt-br', 1),
            ('admin-paginas', 'Aprovar', 'aprovar', 'aprovar', 'A', 'pt-br', 1), ('admin-paginas', 'Livre', 'livre', 'livre', 'A', 'pt-br', 1)");
        $banco->exec("INSERT INTO usuarios_perfis_modulos_operacoes (perfil, operacao) VALUES ('administradores', 'rodar'), ('administradores', 'aprovar')");
        // O operador tem tudo do administrador, menos um módulo e quatro operações.
        $banco->exec("INSERT INTO usuarios_perfis_modulos (perfil, modulo) SELECT 'atendimento', modulo FROM usuarios_perfis_modulos WHERE perfil='administradores'
            AND modulo NOT IN ('admin-plugins', 'usuarios', 'usuarios-perfis', 'dashboard', 'perfil-usuario')");
        $banco = null;
        $this->entrar('admin', self::SENHA);
        $catalogo = fn() => [$this->app->consultar('SELECT * FROM modulos ORDER BY id_modulos'), $this->app->consultar('SELECT * FROM modulos_operacoes ORDER BY id_modulos_operacoes')];
        $antes = $catalogo();
        $texto = 'permissões que você não tem';
        foreach (['rodar', 'aprovar', 'gerenciar-segredos-ambiente'] as $operacao) {
            foreach ([['nome' => 'Rebatizada'], ['modulo' => 'forms'], ['operacao' => 'outra']] as $campos) $this->recusado($texto, fn() => $this->editarCatalogo('modulos-operacoes', $operacao, $campos));
            foreach (['status', 'excluir'] as $acao) $this->recusado($texto, fn() => $this->acao('modulos-operacoes/', $acao, $operacao, 'I'));
        }
        foreach (['nome', 'titulo'] as $campo) $this->recusado($texto, fn() => $this->editarCatalogo('modulos', 'admin-plugins', [$campo => 'Rebatizado']));
        $this->recusado($texto, fn() => $this->acao('modulos/', 'excluir', 'admin-plugins'));
        $this->recusado($texto, fn() => $this->acao('modulos/', 'status', 'admin-plugins', 'D'));
        self::assertSame($antes, $catalogo());

        // O que ninguém em uso tem, o que é do operador e os demais dados continuam livres.
        $this->editarCatalogo('modulos-operacoes', 'livre', ['nome' => 'Solta']);
        $this->editarCatalogo('modulos', 'admin-plugins', ['icone' => 'leaf']);
        $this->editarCatalogo('modulos', 'admin-cron', ['nome' => 'Relógio']);
        $ids = array_merge(...array_map(static fn($t) => array_column($t, 'id'), $catalogo()));
        self::assertSame([true, true, false], [in_array('solta', $ids, true), in_array('relogio', $ids, true), in_array('rebatizado', $ids, true)]);
        self::assertSame(['leaf'], array_values(array_unique(array_column($this->app->consultar("SELECT icone FROM modulos WHERE id='admin-plugins' AND language='pt-br'"), 'icone'))));
    }

    public function testAdministradorContinuaMudandoOCatalogo(): void
    {
        $this->iniciar(1);
        $this->escrita()->exec("INSERT INTO modulos_operacoes (modulo_id, nome, id, operacao, status, language, versao) VALUES ('admin-cron', 'Rodar', 'rodar', 'rodar', 'A', 'pt-br', 1)");
        $linha = fn() => $this->app->consultar("SELECT id, modulo_id, status FROM modulos_operacoes WHERE id IN ('rodar', 'girar')");
        $this->editarCatalogo('modulos-operacoes', 'rodar', ['nome' => 'Girar']); // sensível que ninguém tem
        self::assertSame([['id' => 'girar', 'modulo_id' => 'admin-cron', 'status' => 'A']], $linha());
        $this->editarCatalogo('modulos-operacoes', 'girar', ['modulo' => 'forms']);
        $this->acao('modulos-operacoes/', 'status', 'girar', 'I');
        self::assertSame([['id' => 'girar', 'modulo_id' => 'forms', 'status' => 'I']], $linha());
        $this->acao('modulos-operacoes/', 'excluir', 'girar');
        self::assertSame('D', $linha()[0]['status']);
        foreach (['I', 'A'] as $situacao) {
            $this->acao('modulos/', 'status', 'admin-environment', $situacao);
            self::assertSame([$situacao], array_values(array_unique(array_column($this->app->consultar("SELECT status FROM modulos WHERE id='admin-environment'"), 'status'))));
        }
        $this->acao('modulos/', 'excluir', 'admin-plugins');
        self::assertSame(['D'], array_values(array_unique(array_column($this->app->consultar("SELECT status FROM modulos WHERE id='admin-plugins' AND language='pt-br'"), 'status'))));
    }

    /** Criar, conceder a si e só então tornar sensível deixaria a conta intocável para o administrador. */
    public function testOperadorComumNaoCriaItemSensivel(): void
    {
        $this->iniciar(5);
        $this->escrita()->exec("INSERT INTO usuarios_perfis_modulos (perfil, modulo) VALUES ('atendimento', 'modulos'), ('atendimento', 'modulos-operacoes'), ('atendimento', 'forms')");
        $this->escrita()->exec("INSERT INTO modulos_operacoes (modulo_id, nome, id, operacao, status, language, versao) VALUES ('admin-cron', 'Parada', 'parada', 'parada', 'I', 'pt-br', 1)");
        $this->entrar('admin', self::SENHA);
        $this->criarCatalogo('modulos-operacoes', ['nome' => 'Minha chave', 'modulo' => 'forms']);
        $this->editarPerfil('atendimento', ['operacoes' => ['minha-chave']]);
        self::assertCount(1, $this->app->consultar("SELECT * FROM usuarios_perfis_modulos_operacoes WHERE perfil='atendimento' AND operacao='minha-chave'"));

        $catalogo = fn() => [$this->app->consultar('SELECT * FROM modulos ORDER BY id_modulos'), $this->app->consultar('SELECT * FROM modulos_operacoes ORDER BY id_modulos_operacoes')];
        $antes = $catalogo();
        foreach ([
            fn() => $this->editarCatalogo('modulos-operacoes', 'minha-chave', ['modulo' => 'admin-cron']),
            fn() => $this->criarCatalogo('modulos-operacoes', ['nome' => 'Outra chave', 'modulo' => 'admin-cron']),
            fn() => $this->acao('modulos-operacoes/', 'status', 'parada', 'A'),
            fn() => $this->criarCatalogo('modulos', ['nome' => 'Admin hosts']),
            fn() => $this->editarCatalogo('modulos', 'forms', ['nome' => 'Admin hosts']),
        ] as $n => $tentar) {
            $this->recusado('todas as permissões administrativas em uso', $tentar);
            self::assertSame($antes, $catalogo(), "caso $n");
        }
        $this->criarCatalogo('modulos', ['nome' => 'Loja nova']);
        self::assertCount(1, $this->app->consultar("SELECT id FROM modulos WHERE id='loja-nova'"));

        // O administrador cria a operação sensível, concede a si, muda-a e continua alcançando a conta comum.
        $this->escrita()->exec("UPDATE usuarios SET senha=(SELECT senha FROM usuarios WHERE id='operador') WHERE id='p3'");
        $this->entrar('pessoa3', self::SENHA);
        $this->criarCatalogo('modulos-operacoes', ['nome' => 'Rodar', 'modulo' => 'admin-cron']);
        $this->editarPerfil('administradores', ['operacoes' => ['rodar']]);
        self::assertCount(1, $this->app->consultar("SELECT * FROM usuarios_perfis_modulos_operacoes WHERE perfil='administradores' AND operacao='rodar'"));
        $this->editarCatalogo('modulos-operacoes', 'rodar', ['nome' => 'Girar', 'modulo' => 'forms']);
        self::assertSame([['id' => 'girar', 'modulo_id' => 'forms']], $this->app->consultar("SELECT id, modulo_id FROM modulos_operacoes WHERE operacao='rodar'"));
        $this->acao('usuarios/', 'status', 'operador', 'I');
        self::assertSame('I', $this->conta('operador')['status']);
    }

    public function testAdministradorTemSaidaComItemQueSoOutroPerfilTem(): void
    {
        $this->iniciar(1);
        $banco = $this->escrita();
        $banco->exec("INSERT INTO modulos_operacoes (modulo_id, nome, id, operacao, status, language, versao) VALUES ('admin-cron', 'Chave', 'chave', 'chave', 'A', 'pt-br', 1), ('forms', 'Op cliente', 'op-cliente', 'op-cliente', 'A', 'pt-br', 1)");
        $banco->exec("INSERT INTO usuarios_perfis_modulos_operacoes (perfil, operacao) VALUES ('atendimento', 'chave'), ('consumidores', 'op-cliente')");
        $banco->exec("INSERT INTO usuarios_perfis_modulos (perfil, modulo) VALUES ('atendimento', 'admin-cron')");
        $banco->exec("UPDATE usuarios SET id_usuarios_perfis=5 WHERE id='p1'");
        $banco = null;
        $this->recusado('permissões administrativas que você não tem', fn() => $this->acao('usuarios/', 'status', 'p1', 'I'));
        $this->editarPerfil('atendimento', ['desmarcar' => ['chave']]);
        self::assertSame([], $this->app->consultar("SELECT * FROM usuarios_perfis_modulos_operacoes WHERE perfil='atendimento'"));
        $this->acao('usuarios/', 'status', 'p1', 'I');
        self::assertSame('I', $this->conta('p1')['status']);

        // Operação comum que só outro perfil tem: a recusa diz a saída, e ela funciona.
        $situacao = fn() => $this->app->consultar("SELECT status FROM modulos_operacoes WHERE id='op-cliente'")[0]['status'];
        $this->recusado('conceda-a antes ao seu perfil', fn() => $this->acao('modulos-operacoes/', 'status', 'op-cliente', 'I'));
        $this->editarPerfil('administradores', ['operacoes' => ['op-cliente']]);
        $this->acao('modulos-operacoes/', 'status', 'op-cliente', 'I');
        self::assertSame('I', $situacao());
    }

    // ===== Apoio

    private function criarCatalogo(string $rota, array $campos): CadastroHttpResposta
    {
        return $this->operador->post("$rota/adicionar/", $campos + $this->formulario("$rota/adicionar/"));
    }

    private function editarCatalogo(string $rota, string $id, array $campos): CadastroHttpResposta
    {
        $formulario = $this->formulario("$rota/editar/?id=$id");
        if (isset($campos['nome'])) unset($formulario['_gestor-nao-alterar-id']);

        $envio = $campos + $formulario;
        $resposta = $this->operador->post("$rota/editar/", $envio);
        // REQ-381: mover ou renomear com vínculos devolve a prévia; confirmar é reenviar com o token.
        if (preg_match('/name="confirmacao_impacto" value="([0-9a-f]+)"/', $resposta->html, $m)) $resposta = $this->operador->post("$rota/editar/", ['confirmacao_impacto' => $m[1]] + $envio);

        return $resposta;
    }

    private function iniciar(int $perfil): void
    {
        $this->app = CadastroHttpIsolado::iniciar(['APP_ENV' => 'development', 'AUTH_API_ALLOWED_PROFILES' => '1'],
            static function (PDO $banco) use ($perfil): void {
                foreach (['admin-environment', 'usuarios', 'usuarios-perfis', 'interface', 'perfil-usuario'] as $modulo) CadastroHttpIsolado::recursosPendentes($banco, $modulo);
                $banco->exec("INSERT INTO usuarios_perfis (id_usuarios_perfis, nome, id, language, status) VALUES (5, 'Atendimento', 'atendimento', 'pt-br', 'A')");
                foreach (['usuarios', 'usuarios-perfis', 'dashboard', 'perfil-usuario'] as $modulo) $banco->exec("INSERT INTO usuarios_perfis_modulos (perfil, modulo) VALUES ('atendimento', '$modulo')");
                $banco->prepare("UPDATE usuarios SET senha = ?, id_usuarios_perfis = ?, id = 'operador' WHERE usuario = 'admin'")->execute([password_hash(self::SENHA, PASSWORD_DEFAULT), $perfil]);
                $usuario = $banco->query("SELECT * FROM usuarios WHERE usuario = 'admin'")->fetch(PDO::FETCH_ASSOC);
                foreach ([1, 3, 4] as $outro) {
                    $pessoa = ['id_usuarios' => 100 + $outro, 'id_usuarios_perfis' => $outro, 'id' => 'p' . $outro, 'usuario' => 'pessoa' . $outro, 'email' => "p$outro@example.invalid"] + $usuario;
                    $banco->prepare('INSERT INTO usuarios (' . implode(',', array_keys($pessoa)) . ') VALUES (' . rtrim(str_repeat('?,', count($pessoa)), ',') . ')')->execute(array_values($pessoa));
                }
            });
        $this->entrar('admin', self::SENHA);
        $this->eu = (int)$this->conta('operador')['id_usuarios'];
    }

    private function entrar(string $usuario, string $senha): void
    {
        $this->operador = $this->app->visitante('203.0.113.7');
        $this->operador->post('signin/', ['usuario' => $usuario, 'senha' => $senha] + $this->operador->get('signin/')->campos('_gestor-form-logar'));
        $painel = $this->operador->get('usuarios/');
        self::assertSame(200, $painel->status, $painel->local . $this->app->log('servidor'));
        $this->csrf = $painel->csrf();
    }

    /** A ação não muda contas, perfis, permissões nem histórico, e a próxima tela explica. */
    private function recusado(string $trecho, callable $acao): void
    {
        $antes = $this->estado();
        $resposta = $acao();
        self::assertSame($antes, $this->estado(), $trecho);
        self::assertContains($resposta->status, [301, 302, 303], $resposta->html);
        $html = $this->operador->get($resposta->local)->html;
        $alerta = preg_match('/"alert":(\{.*?\})/', $html, $m) ? (json_decode($m[1], true)['msg'] ?? $m[1]) : 'sem alerta em ' . $resposta->local;
        self::assertTrue(str_contains($alerta, $trecho), $trecho . ' x ' . $alerta);
    }

    private function estado(): array
    {
        $tudo = [];
        foreach (['usuarios', 'usuarios_perfis', 'usuarios_perfis_modulos', 'usuarios_perfis_modulos_operacoes', 'historico', 'usuarios_exclusoes'] as $tabela) $tudo[$tabela] = $this->app->consultar("SELECT * FROM $tabela");

        return $tudo;
    }

    private function editarConta(string $id, array $campos): CadastroHttpResposta
    {
        $formulario = $this->formulario('usuarios/editar/?id=' . $id . (isset($campos['senha']) ? '&password-button=1' : ''));
        if (isset($campos['email'])) $campos['email-2'] = $campos['email'];
        if (isset($campos['senha'])) $campos['senha-2'] = $campos['senha'];

        return $this->operador->post('usuarios/editar/', $campos + $formulario);
    }

    private function criarConta(string $id, string $perfil): CadastroHttpResposta
    {
        return $this->operador->post('usuarios/adicionar/', ['nome' => $id, 'usuario' => $id, 'usuario-perfil' => $perfil, 'email' => "$id@example.invalid",
            'email-2' => "$id@example.invalid", 'senha' => self::NOVA, 'senha-2' => self::NOVA] + $this->formulario('usuarios/adicionar/'));
    }

    private function criarPerfil(string $nome, array $mudar): CadastroHttpResposta
    {
        return $this->operador->post('usuarios-perfis/adicionar/', $this->permissoes($this->formulario('usuarios-perfis/adicionar/', $todas), $todas, ['nome' => $nome] + $mudar));
    }

    private function editarPerfil(string $id, array $mudar): CadastroHttpResposta
    {
        return $this->operador->post('usuarios-perfis/editar/', $this->permissoes($this->formulario('usuarios-perfis/editar/?id=' . $id, $todas), $todas, $mudar));
    }

    private function permissoes(array $formulario, array $todas, array $mudar): array
    {
        foreach (array_merge($mudar['modulos'] ?? [], $mudar['operacoes'] ?? []) as $item) $formulario[$todas[$item] ?? self::fail('fora da tela: ' . $item)] = $item;
        foreach ($mudar['desmarcar'] ?? [] as $item) unset($formulario[$todas[$item]]);

        if (isset($mudar['nome'])) unset($formulario['_gestor-nao-alterar-id']);

        return array_filter(['nome' => $mudar['nome'] ?? null]) + $formulario;
    }

    private function acao(string $rota, string $acao, string $id, string $status = ''): CadastroHttpResposta
    {
        $resposta = $this->operador->get($rota . '?' . http_build_query(['opcao' => $acao, 'id' => $id, 'status' => $status, '_csrf_token' => $this->csrf, 'redirect' => $rota]));
        // REQ-381: desativar com vínculos leva à prévia; confirmar é o link dela.
        if (str_contains((string)$resposta->local, 'previa=desativar')
            && preg_match('/data-confirmar-impacto href="([^"]+)"/', $this->operador->get($resposta->local)->html, $m)) {
            $resposta = $this->operador->get(ltrim(html_entity_decode($m[1]), '/'));
        }

        return $resposta;
    }

    private function excluirPropria(): array
    {
        return $this->operador->ajax('perfil-usuario/', 'excluir-conta', ['senha' => self::SENHA], $this->csrf)->json();
    }

    /** Campos do formulário de edição como o navegador os enviaria. `$todas` recebe valor => nome de cada permissão. */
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

        // O `global.js` acrescenta o token da sessão no envio.
        return $campos + ['_csrf_token' => $resposta->csrf()];
    }

    private function conta(string $id): array
    {
        return $this->app->consultar('SELECT * FROM usuarios WHERE id = ?', [$id])[0];
    }

    private function modulos(string $perfil): array
    {
        return array_column($this->app->consultar('SELECT modulo FROM usuarios_perfis_modulos WHERE perfil = ? ORDER BY modulo', [$perfil]), 'modulo');
    }

    private function escrita(): PDO
    {
        $pdo = new PDO('sqlite:' . $this->app->banco(), null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('PRAGMA busy_timeout = 5000');

        return $pdo;
    }
}
