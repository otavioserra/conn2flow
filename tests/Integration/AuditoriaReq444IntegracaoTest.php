<?php
declare(strict_types=1);

use Phinx\Config\Config;
use Phinx\Migration\Manager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;

require_once dirname(__DIR__) . '/Fixtures/AutoridadeBancoIsolado.php';

/** REQ-444 / BATCH-454: registro consolidado em banco real, com a migration real e processos separados. */
final class AuditoriaReq444IntegracaoTest extends TestCase
{
    use AutoridadeBancoIsolado {
        montar as private montarBase;
    }

    private const MIGRATION = '20261227120000_create_auditoria_eventos_table.php';
    private const A = 'a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1';
    private const B = 'b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2';
    private static string $migrations = '';

    public static function setUpBeforeClass(): void
    {
        require_once CONN2FLOW_GESTOR_ROOT . '/vendor/autoload.php';
        self::$migrations = str_replace('\\', '/', (string)realpath(sys_get_temp_dir())) . '/c2f_req444_mig_' . bin2hex(random_bytes(6));
        mkdir(self::$migrations, 0700);
        // O arquivo real, uma vez só: outro teste do mesmo processo pode já ter carregado a classe.
        file_put_contents(self::$migrations . '/' . self::MIGRATION, "<?php\nif (!class_exists('CreateAuditoriaEventosTable', false)) require_once "
            . var_export(CONN2FLOW_GESTOR_ROOT . '/db/migrations/' . self::MIGRATION, true) . ";\n");
    }

    public static function tearDownAfterClass(): void
    {
        unlink(self::$migrations . '/' . self::MIGRATION);
        rmdir(self::$migrations);
    }

    #[DataProvider('motores')]
    public function testDuasInstalacoesNoMesmoBancoNaoSeVeem(string $motor): void
    {
        $this->montar($motor);
        $this->registrar(self::A, 'conta-alterada', ['operador' => 10, 'alvo' => 12, 'campos' => ['perfil']]);
        $this->registrar(self::B, 'pat-revogado', ['operador' => 11, 'pat' => 57]);
        $this->registrar(self::B, 'publicacao-recusada', ['operador' => 11, 'motivo' => 'nao-publicador']);

        // O filtro da requisição não escolhe a instalação.
        $truque = ['instalacao_id' => self::B, 'instalacao' => self::B, 'autor' => "11' OR '1'='1"];
        [$daA, $daB, $resumo] = $this->ler([self::A, [], $truque], [self::B, []], [self::A]);
        self::assertSame([['conta-alterada']], [array_column($daA['itens'], 'acao')]);
        self::assertSame(['publicacao-recusada', 'pat-revogado'], array_column($daB['itens'], 'acao'));
        self::assertSame([1, 2], [$daA['total'], $daB['total']]);
        self::assertSame(['identificada' => true, 'sem_instalacao' => 0, 'retencao_dias' => 0, 'alem_do_prazo' => 0], $resumo);
        self::assertStringNotContainsString(self::A, json_encode($daA));
        self::assertSame(['a', 10, 'conta', 'usuario', '12', 'cli'], [$daA['itens'][0]['autor_nome'], $daA['itens'][0]['autor_id'], $daA['itens'][0]['autor_tipo'],
            $daA['itens'][0]['recurso_tipo'], $daA['itens'][0]['recurso_id'], $daA['itens'][0]['canal']]);
    }

    #[DataProvider('motores')]
    public function testEventoDeAntesDoIdentificadorFicaOcultoComContagem(string $motor): void
    {
        $this->montar($motor);
        $this->registrar('', 'conta-alterada', ['operador' => 10, 'alvo' => 12]);
        [$sem, $resumoSem, $com, $resumoCom] = $this->ler(['', []], [''], [self::A, []], [self::A]);
        self::assertSame([1, false, 0], [$sem['total'], $resumoSem['identificada'], $resumoSem['sem_instalacao']]);
        self::assertSame([0, true, 1], [$com['total'], $resumoCom['identificada'], $resumoCom['sem_instalacao']]);
    }

    #[DataProvider('motores')]
    public function testConexaoDistribuidaNaoGravaNemLe(string $motor): void
    {
        $this->montar($motor);
        $this->registrar(self::A, 'conta-alterada', ['operador' => 10, 'alvo' => 12]);
        $local = $this->banco;
        $this->banco['distribuido'] = true;
        $this->registrar(self::A, 'conta-alterada', ['operador' => 10, 'alvo' => 13]);
        self::assertSame(['EXCECAO', 'EXCECAO'], $this->ler([self::A, []], [self::A]));
        $this->banco = $local;
        self::assertSame(1, $this->contar());
    }

    #[DataProvider('motores')]
    public function testUmEventoPorClasseFiltrosEPaginacao(string $motor): void
    {
        $this->montar($motor);
        $this->registrar(self::A, 'perfil-recusado', ['operador' => 13, 'alvo' => 'administradores', 'acao' => 'editar', 'motivo' => 'terceiro-privilegiado']);
        $this->registrar(self::A, 'segundo-fator', ['evento' => 'ativado', 'conta' => 12, 'aviso' => 'enviado']);
        $this->registrar(self::A, 'segundo-fator-recuperado', ['operador' => 0, 'alvo' => 12, 'pats' => 1]);
        $this->registrar(self::A, 'segundo-fator', ['evento' => 'recuperado', 'conta' => 12]); // o mesmo ato, uma vez só
        $this->registrar(self::A, 'publicacao-incerta', ['operador' => 10, 'incluir' => [3], 'retirar' => []]);
        $this->passos([$this->chamar('autoridade_auditar', ['desconhecida', []]), $this->chamar('auditoria_registrar', ['sessoes-encerradas', ['operador' => 11, 'total' => 2]], self::A),
            $this->chamar('auditoria_registrar', ['ambiente-alterado', ['operador' => 10, 'mudou' => ['SITE_NAME']]], self::A),
            $this->chamar('auditoria_registrar', ['pat-criado', ['operador' => 12, 'pat' => 57, 'escopos' => ['read']]], self::A)]);

        $linhas = $this->linhas('SELECT classe, acao, resultado, autor_tipo, id_usuarios_autor, codigo FROM auditoria_eventos ORDER BY id_auditoria_eventos');
        $linhas = array_map(static fn(array $l) => implode('|', array_map(static fn($v) => $v ?? 'NULO', $l)), $linhas);
        self::assertSame(['concessoes|perfil-recusado|recusado|conta|13|terceiro-privilegiado', 'fatores|segundo-fator|ok|conta|12|NULO', 'fatores|segundo-fator-recuperado|ok|servidor|NULO|NULO',
            'concessoes|publicacao-incerta|incerto|conta|10|NULO', 'sessoes|sessoes-encerradas|ok|conta|11|NULO', 'configuracao|ambiente-alterado|ok|conta|10|NULO', 'pat|pat-criado|ok|conta|12|NULO'], $linhas);

        $hoje = date('Y-m-d');
        $ontem = date('Y-m-d', time() - 86400 * 2);
        $totais = array_column($this->ler([self::A, ['classe' => 'fatores']], [self::A, ['resultado' => 'incerto']], [self::A, ['canal' => 'web']], [self::A, ['autor' => '12']],
            [self::A, ['classe' => "x' OR 1=1 -- ", 'resultado' => ['ok'], 'autor' => '12 OR 1=1', 'data_de' => '2026-13-40']], [self::A, ['data_ate' => $ontem]],
            [self::A, ['data_de' => $ontem, 'data_ate' => date('Y-m-d', time() + 86400)]]), 'total');
        self::assertSame([2, 1, 0, 2, 7, 0, 7], $totais, $hoje);
        [$pagina, $ultima] = $this->ler([self::A, ['por_pagina' => 3, 'pagina' => 2]], [self::A, ['por_pagina' => 3, 'pagina' => 99]]);
        self::assertSame([3, 2, 3, 7], [count($pagina['itens']), $pagina['pagina'], $pagina['paginas'], $pagina['total']]);
        self::assertSame([1, 3, ['perfil-recusado']], [count($ultima['itens']), $ultima['pagina'], array_column($ultima['itens'], 'acao')]);
    }

    /** A ação conclui com a tabela ausente e com a escrita recusada, e o log do servidor não leva os dados. */
    #[DataProvider('motores')]
    public function testFalhaDaAuditoriaNaoDerrubaAAcao(string $motor): void
    {
        $this->montar($motor);
        $this->patCompleto();
        $revogar = fn() => $this->passos([$this->chamar('usuario_api_token_revogar', [57, 12], self::A)]);

        $this->sql('ALTER TABLE auditoria_eventos RENAME TO guardada');
        self::assertSame([true], $revogar());
        self::assertSame('R', $this->linhas('SELECT status FROM usuarios_api_tokens WHERE id_usuarios_api_tokens=57')[0]['status']);

        $this->sql('CREATE TABLE auditoria_eventos (outra INTEGER)');
        $this->sql("UPDATE usuarios_api_tokens SET status='A'");
        self::assertSame([true], $revogar());
        self::assertSame(0, $this->contar());
        $log = (string)@file_get_contents($this->pasta . '/erros.log');
        self::assertStringContainsString('AUDITORIA: evento não registrado: pat-revogado', $log);
        self::assertDoesNotMatchRegularExpression('/AUDITORIA:[^\n]*(57|recurso|' . self::A . ')/', $log);
    }

    #[DataProvider('motores')]
    public function testChaveCriadaRevogadaEJaRevogada(string $motor): void
    {
        $this->montar($motor);
        $this->patCompleto();
        [$criada, $foraDoAlcance] = $this->passos([$this->chamar('usuario_api_token_gerar', [12, 'Integração da Ana', ['read'], 30], self::A), $this->chamar('usuario_api_token_revogar', [57, 13], self::A)]);
        self::assertIsArray($criada, 'a chave foi criada');
        self::assertFalse($foraDoAlcance);
        self::assertSame([true, true], $this->passos([$this->chamar('usuario_api_token_revogar', [57, 12], self::A), $this->chamar('usuario_api_token_revogar', [57, 12], self::A)]));

        $linhas = $this->linhas('SELECT * FROM auditoria_eventos ORDER BY id_auditoria_eventos');
        self::assertSame(['pat-criado', 'pat-revogado'], array_column($linhas, 'acao'), 'a segunda revogação não é evento');
        $id = $this->linhas('SELECT MAX(id_usuarios_api_tokens) AS id FROM usuarios_api_tokens')[0]['id'];
        self::assertSame([(string)$id, '57', '12'], [$linhas[0]['recurso_id'], $linhas[1]['recurso_id'], (string)$linhas[0]['id_usuarios_autor']]);
        $gravado = json_encode($linhas, JSON_UNESCAPED_UNICODE);
        foreach ([$criada['token'], $criada['prefixo'], substr($criada['token'], 0, 12), hash('sha256', $criada['token']), 'Integração'] as $isca) self::assertStringNotContainsString($isca, $gravado);
        self::assertMatchesRegularExpression('/^\{"escopos":\["read"[^{}]*\],"expiracao":"\d{4}-/', $linhas[0]['diferenca']);
    }

    /** Sob a trava, o evento espera o fim da requisição: não entra na transação de quem chamou nem muda o último id. */
    #[DataProvider('motores')]
    public function testSobATravaGravaNoFimDaRequisicao(string $motor): void
    {
        $this->montar($motor);
        $curso = ['autoridade-em-curso' => true];
        $passos = $this->passos([$this->chamar('autoridade_auditar', ['conta-alterada', ['operador' => 10, 'alvo' => 12]], self::A, $curso),
            $this->chamar('admin_linhas', ['SELECT COUNT(*) AS n FROM auditoria_eventos'], self::A)]);
        self::assertSame(0, (int)$passos[1][0]['n']);
        self::assertSame(1, $this->contar());
    }

    #[DataProvider('motores')]
    public function testPrazoSoContaEAMigrationRepetidaPreserva(string $motor): void
    {
        $this->montar($motor);
        foreach ([1, 12] as $alvo) $this->registrar(self::A, 'conta-alterada', ['operador' => 10, 'alvo' => $alvo]);
        $this->sql('UPDATE auditoria_eventos SET instante=' . (time() - 40 * 86400) . " WHERE recurso_id='1'");
        $resumo = fn(int $dias) => $this->passos([['config', 'auditoria', ['retencao-dias' => $dias]], $this->chamar('autoridade_auditar', ['desconhecida', []], self::A), $this->chamar('auditoria_resumo', [], self::A)])[2];
        self::assertSame([[0, 0], [30, 1], [90, 0]], array_map(static fn(int $dias) => [$resumo($dias)['retencao_dias'], $resumo($dias)['alem_do_prazo']], [0, 30, 90]));
        $this->sql('DELETE FROM phinxlog');
        $this->migrar();
        self::assertSame(2, $this->contar());
    }

    /**
     * Risco nº 1. O perfil 8 foi criado na instalação com tudo o que `administradores` tinha. A atualização dá o módulo novo só a este:
     * o alcance do outro sobre contas, perfis e catálogo não pode mudar, e quem não tinha tudo não pode ganhar nada.
     */
    #[DataProvider('motores')]
    public function testPerfilPersonalizadoNaoPerdeAutoridadeComOModuloNovo(string $motor): void
    {
        $this->montar($motor);
        $this->sql("INSERT INTO usuarios_perfis (id_usuarios_perfis, id, nome, language, status) VALUES (8,'gestao','Gestão','pt-br','A')");
        $this->sql("INSERT INTO usuarios (id_usuarios, id_usuarios_perfis, id, usuario, nome, email, senha, versao, status) VALUES (20,8,'c20','u20','p','u20@example.invalid','x',1,'A')");
        foreach (['usuarios', 'usuarios-perfis', 'admin-environment', 'admin-paginas'] as $modulo) $this->sql("INSERT INTO usuarios_perfis_modulos (perfil, modulo) VALUES ('gestao','$modulo')");
        foreach (['usuarios', 'usuarios-perfis'] as $modulo) $this->sql("INSERT INTO usuarios_perfis_modulos (perfil, modulo) VALUES ('editores','$modulo')"); // atendimento delegado: conta 13

        $semPublicar = $this->autoridade();
        $this->sql("INSERT INTO usuarios_perfis_modulos_operacoes (perfil, operacao) VALUES ('gestao','gerenciar-publicacao-api')");
        $antes = $this->autoridade();
        self::assertSame([true, 'OK', 'OK', 'OK', 'OK'], array_slice($antes, 0, 5), 'antes da atualização administra tudo');
        self::assertContains(20, $antes['administradores']);
        self::assertSame('TERCEIRO_PRIVILEGIADO', $antes['delegado']);

        foreach (['pt-br', 'en'] as $idioma) $this->sql("INSERT INTO modulos (id, language, status) VALUES ('admin-auditoria','$idioma','A')");
        $this->sql("INSERT INTO usuarios_perfis_modulos (perfil, modulo) VALUES ('administradores','admin-auditoria')");
        self::assertSame($antes, $this->autoridade());
        $this->sql("DELETE FROM usuarios_perfis_modulos_operacoes WHERE perfil='gestao'");
        self::assertSame($semPublicar, $this->autoridade(), 'também sem a operação de publicação');
        $this->sql("INSERT INTO usuarios_perfis_modulos_operacoes (perfil, operacao) VALUES ('gestao','gerenciar-publicacao-api')");

        // A comparação crua é a que derrubaria: falta exatamente o módulo novo.
        $cru = $this->passos([$this->chamar('autoridade_sensiveis_do_perfil', ['administradores']), $this->chamar('autoridade_sensiveis_do_perfil', ['gestao'])]);
        self::assertSame(['admin-auditoria'], array_values(array_diff($cru[0]['modulos'], $cru[1]['modulos'])));

        // Quem tem o resto pode conceder; o atendimento não concede nem a si mesmo.
        $dar = static fn(string $perfil) => "INSERT INTO usuarios_perfis_modulos (perfil, modulo) VALUES ('$perfil','admin-auditoria')";
        self::assertSame(['CONCESSAO_ACIMA', 'CONCESSAO_ACIMA', 'OK'], $this->passos([['perfil', 13, 'editores', $dar('editores')], ['perfil', 13, 'consumidores', $dar('consumidores')], ['perfil', 20, 'gestao', $dar('gestao')]]));
        self::assertNotContains('admin-auditoria', $this->passos([['sensiveis', 13]])[0]['modulos']);
        self::assertSame([], $this->passos([['sensiveis', 15]])[0]['modulos'], 'membro de equipe');
    }

    /**
     * Revisão, M1. Nativo reduzido e sem contas; quem administra é `gestao` (conta 20), com tudo. O delegado (conta 13) só tem contas e
     * perfis, que é tudo o que sobrou no nativo: cobri-lo não o deixa dar a auditoria a ninguém, por nenhum caminho.
     */
    #[DataProvider('motores')]
    public function testDelegadoQueCobreONativoReduzidoNaoConcedeAAuditoria(string $motor): void
    {
        $this->montarGestao($motor);
        $this->sql("DELETE FROM usuarios_perfis_modulos WHERE perfil='administradores' AND modulo='admin-environment'");
        $this->sql("DELETE FROM usuarios_perfis_modulos_operacoes WHERE perfil='administradores'");
        $this->sql('UPDATE usuarios SET id_usuarios_perfis=8 WHERE id_usuarios IN (10,11,14)');
        foreach (['usuarios', 'usuarios-perfis'] as $modulo) $this->sql("INSERT INTO usuarios_perfis_modulos (perfil, modulo) VALUES ('editores','$modulo')");

        $dar = static fn(string $perfil) => "INSERT INTO usuarios_perfis_modulos (perfil, modulo) VALUES ('$perfil','admin-auditoria')";
        $mover = static fn(int $conta) => "UPDATE usuarios SET id_usuarios_perfis=3 WHERE id_usuarios=$conta";
        $pacote = ['usuarios_perfis_modulos' => [['perfil' => 'editores', 'modulo' => 'admin-auditoria']]];
        $nome = "UPDATE usuarios_perfis SET nome=nome WHERE id='administradores'";
        [$cobre, $sensiveis, $proprio, $outro, $novo, $mesmo, $terceiro, $acima, $comparacao, $doPacote] = $this->passos([
            $this->chamar('autoridade_cobre_em_uso', [13]), ['sensiveis', 13],
            ['perfil', 13, 'editores', $dar('editores')], ['perfil', 13, 'consumidores', $dar('consumidores')], ['perfil', 13, '', $dar('novo'), 'novo'],
            ['conta', 13, 13, ['perfil'], $mover(13)], ['conta', 13, 12, ['perfil'], $mover(12)], ['acima', 13, ['admin-auditoria']],
            ['perfil', 13, 'administradores', $nome], ['pacote', 13, 'plugin-x', $pacote],
        ]);
        self::assertFalse($cobre);
        self::assertContains('admin-auditoria', $sensiveis['modulos'], 'na comparação continua valendo');
        self::assertSame(array_fill(0, 5, 'CONCESSAO_ACIMA'), [$proprio, $outro, $novo, $mesmo, $terceiro]);
        self::assertSame(['admin-auditoria'], array_values($acima));
        self::assertSame('OK', $comparacao, 'editar o nativo sem dar nada segue como antes');
        self::assertSame(['PACOTE_PROTEGIDO', 'usuarios_perfis_modulos: admin-auditoria'], $doPacote);
        self::assertSame([['perfil' => 'administradores']], $this->linhas("SELECT perfil FROM usuarios_perfis_modulos WHERE modulo='admin-auditoria'"), 'nada ficou gravado');

        // Quem administra de fato segue concedendo, nos mesmos caminhos.
        self::assertSame(['OK', 'OK', []], $this->passos([['perfil', 20, 'gestao', $dar('gestao')], ['conta', 20, 12, ['perfil'], $mover(12)], ['acima', 20, ['admin-auditoria']]]));
    }

    /** Quem cobre o nativo, mas não um item do projeto que está num terceiro perfil, mantém as decisões de antes e só não dá o módulo novo. */
    #[DataProvider('motores')]
    public function testItemDeProjetoDeTerceiroPerfilNaoTiraAAutoridadeSobreContas(string $motor): void
    {
        $this->montarGestao($motor, false);
        foreach (['pt-br', 'en'] as $idioma) $this->sql("INSERT INTO modulos_operacoes (id, modulo_id, language, status) VALUES ('do-projeto','usuarios','$idioma','A')");
        $this->sql("INSERT INTO usuarios_perfis_modulos_operacoes (perfil, operacao) VALUES ('editores','do-projeto')");
        $antes = $this->autoridade();
        self::assertSame([false, 'OK', 'OK', 'OK'], array_slice($antes, 0, 4), 'antes da atualização');
        $this->semear();
        self::assertSame($antes, $this->autoridade());
        self::assertSame(['CONCESSAO_ACIMA'], $this->passos([['perfil', 20, 'gestao', "INSERT INTO usuarios_perfis_modulos (perfil, modulo) VALUES ('gestao','admin-auditoria')"]]));
    }

    /** Revisão, M3. Com o Ambiente pausado vale a continuidade: a falta do módulo novo não faz de `gestao` um perfil menor que o nativo. */
    #[DataProvider('motores')]
    public function testContinuidadeNaoPesaAAuditoria(string $motor): void
    {
        $this->montarGestao($motor);
        $this->sql("UPDATE modulos SET status='I' WHERE id='admin-environment'");
        [$completa, $emVigor] = $this->passos([$this->chamar('autoridade_administradores', [false]), ['administradores']]);
        sort($emVigor);
        self::assertSame([[], [10, 11, 20]], [$completa, $emVigor]);
    }

    /** Revisão, M3. `gestao` tem o conjunto do Core mesmo sem o módulo novo: quem não tem um item dela não pode retirá-lo. */
    #[DataProvider('motores')]
    public function testPerfilDeCoberturaTotalNaoPerdeItensParaQuemNaoOsTem(string $motor): void
    {
        $this->montarGestao($motor);
        $retirar = static fn(string $perfil, string $operacao) => ['perfil', 11, $perfil, "DELETE FROM usuarios_perfis_modulos_operacoes WHERE perfil='$perfil' AND operacao='$operacao'"];
        foreach (['pt-br', 'en'] as $idioma) $this->sql("INSERT INTO modulos_operacoes (id, modulo_id, language, status) VALUES ('do-projeto','usuarios','$idioma','A')");
        $this->sql("INSERT INTO usuarios_perfis_modulos_operacoes (perfil, operacao) VALUES ('gestao','do-projeto'), ('editores','do-projeto')");
        self::assertSame(['TERCEIRO_PRIVILEGIADO', 'OK'], $this->passos([$retirar('gestao', 'do-projeto'), $retirar('editores', 'do-projeto')]), 'do perfil comum, pode');

        // Item do Core que o operador não tem: a publicação, que ficou só em `gestao`, hoje sem contas.
        $this->sql("DELETE FROM usuarios_perfis_modulos_operacoes WHERE operacao='do-projeto' OR perfil='administradores'");
        $this->sql("UPDATE usuarios SET status='I' WHERE id_usuarios=20");
        self::assertSame(['TERCEIRO_PRIVILEGIADO'], $this->passos([$retirar('gestao', 'gerenciar-publicacao-api')]));
        self::assertCount(1, $this->linhas("SELECT perfil FROM usuarios_perfis_modulos_operacoes WHERE operacao='gerenciar-publicacao-api' AND perfil='gestao'"));
    }

    /** `gestao` (perfil 8, conta 20) com tudo o que o nativo tinha; depois da atualização, só o nativo tem o módulo novo. */
    private function montarGestao(string $motor, bool $semear = true): void
    {
        $this->montar($motor);
        $this->sql("INSERT INTO usuarios_perfis (id_usuarios_perfis, id, nome, language, status) VALUES (8,'gestao','Gestão','pt-br','A')");
        $this->sql("INSERT INTO usuarios (id_usuarios, id_usuarios_perfis, id, usuario, nome, email, senha, versao, status) VALUES (20,8,'c20','u20','p','u20@example.invalid','x',1,'A')");
        foreach (['usuarios', 'usuarios-perfis', 'admin-environment', 'admin-paginas'] as $modulo) $this->sql("INSERT INTO usuarios_perfis_modulos (perfil, modulo) VALUES ('gestao','$modulo')");
        $this->sql("INSERT INTO usuarios_perfis_modulos_operacoes (perfil, operacao) VALUES ('gestao','gerenciar-publicacao-api')");
        if ($semear) $this->semear();
    }

    private function semear(): void
    {
        foreach (['pt-br', 'en'] as $idioma) $this->sql("INSERT INTO modulos (id, language, status) VALUES ('admin-auditoria','$idioma','A')");
        $this->sql("INSERT INTO usuarios_perfis_modulos (perfil, modulo) VALUES ('administradores','admin-auditoria')");
    }

    /** As decisões que comparam a conta 20 com `administradores`. Tudo é desfeito depois. */
    private function autoridade(): array
    {
        $nada = 'UPDATE usuarios SET versao=versao WHERE id_usuarios=';
        $r = $this->passos([
            $this->chamar('autoridade_cobre_em_uso', [20]),
            ['conta', 20, 11, ['situacao'], $nada . 11],
            ['conta', 20, 12, ['perfil'], 'UPDATE usuarios SET id_usuarios_perfis=3 WHERE id_usuarios=12'],
            ['perfil', 20, 'administradores', "UPDATE usuarios_perfis SET nome=nome WHERE id='administradores'"],
            ['catalogo', 20, 'operacao', 'permissao-comum', "UPDATE modulos_operacoes SET status='A' WHERE id='permissao-comum'"],
            ['conta', 13, 11, ['situacao'], $nada . 11], ['administradores'],
        ]);
        $this->sql('UPDATE usuarios SET id_usuarios_perfis=4 WHERE id_usuarios=12');

        return array_slice($r, 0, 5) + ['delegado' => $r[5], 'administradores' => $r[6]];
    }

    private function montar(string $motor): void
    {
        $this->montarBase($motor, '');
        foreach (['auditoria_eventos', 'guardada', 'phinxlog'] as $tabela) $this->sql("DROP TABLE IF EXISTS $tabela");
        $this->migrar();
    }

    private function patCompleto(): void
    {
        foreach (['nome VARCHAR(120)', 'token_prefix VARCHAR(32)', 'token_hash VARCHAR(64)', 'escopos TEXT', 'escopos_versao INTEGER', 'expiracao DATETIME', 'data_criacao DATETIME'] as $coluna) $this->sql("ALTER TABLE usuarios_api_tokens ADD $coluna");
        if ($this->banco['tipo'] === 'mysqli') $this->sql('ALTER TABLE usuarios_api_tokens MODIFY id_usuarios_api_tokens INTEGER AUTO_INCREMENT');
        $this->sql("UPDATE usuarios_api_tokens SET status='A'");
    }

    /** Passo que chama a função real numa requisição desta instalação. */
    private function chamar(string $funcao, array $argumentos, ?string $instalacao = null, array $gestor = []): array
    {
        return ['chamar', $funcao, $argumentos, $gestor + ['usuario-token-id' => ''], $instalacao === null ? [] : ['INSTALACAO_ID' => $instalacao]];
    }

    private function registrar(string $instalacao, string $acao, array $campos): void
    {
        $this->passos([$this->chamar('autoridade_auditar', [$acao, $campos], $instalacao)]);
    }

    /** Cada pedido: [instalação, filtros, extra da requisição] lista; [instalação] resume. */
    private function ler(array ...$pedidos): array
    {
        return array_map(function (array $pedido): mixed {
            $passo = isset($pedido[1]) ? $this->chamar('auditoria_listar', [($pedido[2] ?? []) + $pedido[1]], $pedido[0]) : $this->chamar('auditoria_resumo', [], $pedido[0]);
            return $this->passos([$this->chamar('autoridade_auditar', ['desconhecida', []], $pedido[0]), $passo])[1];
        }, $pedidos);
    }

    private function contar(): int
    {
        return (int)$this->linhas('SELECT COUNT(*) AS n FROM auditoria_eventos')[0]['n'];
    }

    private function linhas(string $sql): array
    {
        $r = $this->conexao()->query($sql);

        return $r instanceof PDOStatement ? $r->fetchAll(PDO::FETCH_ASSOC) : $r->fetch_all(MYSQLI_ASSOC);
    }

    /** Só a migration do registro, pelo Phinx de verdade e numa pasta própria. */
    private function migrar(): void
    {
        $banco = $this->banco['tipo'] === 'sqlite' ? ['adapter' => 'sqlite', 'name' => $this->banco['nome'], 'suffix' => '']
            : ['adapter' => 'mysql', 'host' => $this->banco['host'], 'user' => $this->banco['usuario'], 'pass' => $this->banco['senha'], 'name' => $this->banco['nome'], 'charset' => 'utf8mb4'];
        $manager = new Manager(new Config(['paths' => ['migrations' => self::$migrations], 'environments' => ['default_migration_table' => 'phinxlog', 'teste' => $banco]]), new ArrayInput([]), new NullOutput());
        $manager->migrate('teste');
        $manager->getEnvironment('teste')->getAdapter()->disconnect();
    }
}
