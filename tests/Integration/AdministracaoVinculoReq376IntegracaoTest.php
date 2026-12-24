<?php
declare(strict_types=1);

use Phinx\Config\Config;
use Phinx\Migration\Manager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;

require_once dirname(__DIR__) . '/Fixtures/AutoridadeBancoIsolado.php';
require_once CONN2FLOW_GESTOR_ROOT . '/vendor/autoload.php';

/** REQ-376 / BATCH-386: vínculo administrativo com a migration, o banco e o `.env` reais, em processos separados. */
final class AdministracaoVinculoReq376IntegracaoTest extends TestCase
{
    use AutoridadeBancoIsolado {
        montar as private montarBase;
    }

    private const MIGRATION = '20261223210000_create_usuarios_administracao_table.php';

    private static string $migrations = '';

    /** REQ-437: o "Desde" sai no relógio do `NOW()` das outras datas da conta, seja qual for o fuso do PHP. */
    #[DataProvider('motores')]
    public function testDataDoVinculoNoRelogioDoBanco(string $motor): void
    {
        $this->montar($motor, '1');
        // 1798113600 = 2026-12-24 12:00:00 UTC. No SQLite o `NOW()` do Core é o relógio do PHP; no MariaDB os dois fusos são independentes.
        $casos = $motor === 'sqlite'
            ? [['UTC', null, '2026-12-24 12:00:00'], ['America/Sao_Paulo', null, '2026-12-24 09:00:00'], ['Asia/Tokyo', null, '2026-12-24 21:00:00']]
            : [['UTC', '-03:00', '2026-12-24 09:00:00'], ['America/Sao_Paulo', '+00:00', '2026-12-24 12:00:00'], ['Asia/Tokyo', '+05:30', '2026-12-24 17:30:00']];
        foreach ($casos as [$php, $banco, $esperada]) {
            $this->fusos = array_filter(['fuso' => $php, 'fuso_banco' => $banco]);
            self::assertSame([$esperada], $this->passos([['vinculo-data', 1798113600]]), "$php $banco");
        }
    }

    /** A volta restaura o banco e o `phinxlog`, mas a tabela permanece: publicar de novo não pode falhar nem perder linhas. */
    #[DataProvider('motores')]
    public function testMigrationRodaDeNovoSobreATabelaExistente(string $motor): void
    {
        $this->montar($motor);
        self::assertSame(['OK'], $this->passos([['conceder', 10]]));
        $antes = $this->linhas('SELECT * FROM usuarios_administracao');
        $this->sql('DELETE FROM phinxlog');
        $this->migrar();
        self::assertSame($antes, $this->linhas('SELECT * FROM usuarios_administracao'));
        self::assertSame([['ativo', true]], $this->passos([['vinculo', 10]]));
    }

    #[DataProvider('motores')]
    public function testConcessaoPeloServidorEPeloPainel(string $motor): void
    {
        $this->montar($motor);
        self::assertSame(['CONTA_INELEGIVEL', 'CONTA_INELEGIVEL', 'CONTA_INELEGIVEL', 'REGISTRO_INEXISTENTE', 'MOTIVO_OBRIGATORIO', 'FORBIDDEN'], $this->passos([
            ['conceder', 13], ['conceder', 14], ['conceder', 15], ['conceder', 99], ['conceder', 10, 0, 'curto'], ['conceder', 11, 10],
        ]));
        self::assertArrayNotHasKey('INSTALACAO_ID', $this->valores());
        // A segunda pelo painel só depois de o operador ter vínculo; ninguém concede a si mesmo.
        self::assertSame(['OK', 'VINCULO_EXISTENTE', 'AUTOACAO', 'FORBIDDEN', 'OK'], $this->passos([
            ['conceder', 10], ['conceder', 10], ['conceder', 10, 10], ['conceder', 11, 13], ['conceder', 11, 10],
        ]));
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/D', $this->valores()['INSTALACAO_ID']);
        self::assertSame([['cli', null], ['painel', '10']], array_map(static fn($l) => [$l['origem'], $l['id_usuarios_autor'] === null ? null : (string)$l['id_usuarios_autor']],
            $this->linhas('SELECT origem, id_usuarios_autor FROM usuarios_administracao ORDER BY id_usuarios_administracao')));
    }

    #[DataProvider('motores')]
    public function testLinhaForjadaNaoValeESubstituida(string $motor): void
    {
        $this->montar($motor);
        $this->passos([['conceder', 10]]);
        // Quem só escreve no banco copia o vínculo de outra conta para si.
        $this->sql("INSERT INTO usuarios_administracao (uid, id_usuarios, instalacao_id, estado, vigente, origem, motivo, criado_em, versao, lacre)
            SELECT 'forjado', 11, instalacao_id, estado, vigente, origem, motivo, criado_em, versao, lacre FROM usuarios_administracao WHERE id_usuarios=10");
        self::assertSame([['lacre-invalido', false], ['ativo', true], 'OK', ['ativo', true]], $this->passos([['vinculo', 11], ['vinculo', 10], ['conceder', 11], ['vinculo', 11]]));
        self::assertSame('revogado', $this->linhas("SELECT estado FROM usuarios_administracao WHERE uid='forjado'")[0]['estado']);
        // Banco copiado para outra instalação.
        file_put_contents($this->pasta . '/.env', preg_replace('/INSTALACAO_ID=\w+/', 'INSTALACAO_ID=' . str_repeat('a', 32), $this->bytes()));
        self::assertSame([['ausente', false]], $this->passos([['vinculo', 10]]));
    }

    #[DataProvider('motores')]
    public function testRevogacaoEncerraAcessosEDesfazTudoSeFalhar(string $motor): void
    {
        $this->montar($motor);
        $this->passos([['conceder', 10], ['conceder', 11]]);
        $this->sql("INSERT INTO usuarios_tokens (id_usuarios, pubID) VALUES (11,'a'), (10,'b')");
        $this->sql('INSERT INTO oauth2_tokens (id_usuarios) VALUES (11), (10)');
        $this->sql("INSERT INTO usuarios_api_tokens (id_usuarios_api_tokens, id_usuarios, status, escopos, escopos_versao) VALUES
            (60,11,'A','[]',NULL), (61,11,'A','[\"deploy\"]',2), (62,11,'A','[\"read\"]',2), (63,10,'A','[\"deploy\"]',2)");
        $estado = fn() => [array_column($this->linhas('SELECT id_usuarios FROM usuarios_tokens'), 'id_usuarios'), array_column($this->linhas('SELECT id_usuarios FROM oauth2_tokens'), 'id_usuarios'),
            implode('', array_column($this->linhas('SELECT status FROM usuarios_api_tokens WHERE id_usuarios_api_tokens>=60 ORDER BY id_usuarios_api_tokens'), 'status')),
            $this->passos([['vinculo', 11]])[0][0]];

        $antes = $estado();
        $this->sql($motor === 'sqlite' ? "CREATE TRIGGER falha BEFORE DELETE ON oauth2_tokens BEGIN SELECT RAISE(ABORT, 'falha'); END"
            : "CREATE TRIGGER falha BEFORE DELETE ON oauth2_tokens FOR EACH ROW SIGNAL SQLSTATE '45000'");
        self::assertSame(['AUTORIDADE_INDISPONIVEL'], $this->passos([['revogar', 11, 10]]));
        self::assertSame($antes, $estado());
        $this->sql('DROP TRIGGER falha');

        self::assertSame(['AUTOACAO', 'OK', 'VINCULO_INEXISTENTE'], $this->passos([['revogar', 10, 10], ['revogar', 11, 10], ['revogar', 11, 10]]));
        // PAT legado publica e cai; o de leitura e os da outra conta ficam.
        [$sessoes, $oauth, $pats, $vinculo] = $estado();
        self::assertEquals([[10], [10], 'RRAA', 'ausente'], [$sessoes, $oauth, $pats, $vinculo]);
        self::assertSame(['OK'], $this->passos([['conceder', 11]]));
        self::assertCount(2, $this->linhas('SELECT uid FROM usuarios_administracao WHERE id_usuarios=11'));
    }

    #[DataProvider('motores')]
    public function testUltimoVinculoNosDoisModos(string $motor): void
    {
        $this->montar($motor);
        $this->passos([['conceder', 10], ['conceder', 11]]);
        self::assertSame(['OK', 'ULTIMO_ADMINISTRADOR'], $this->passos([['revogar', 10], ['revogar', 11]]));
        self::assertSame(['OK', 'ULTIMO_ADMINISTRADOR', 'ULTIMO_ADMINISTRADOR'], array_map(static fn($r) => $r['code'] ?? $r, $this->passos([
            ['modo', 'bloqueio'], ['revogar', 11, 0, true], ['mudar', "UPDATE usuarios SET status='I' WHERE id_usuarios=11"]])));
        // Em observação o servidor pode desfazer uma prova.
        self::assertSame(['OK', 'OK'], array_map(static fn($r) => $r['code'] ?? $r, $this->passos([['modo', 'observacao'], ['revogar', 11, 0, true]])));
        // Conta apagada fora do sistema: o servidor encerra o vínculo órfão.
        $this->passos([['conceder', 10]]);
        $this->sql('DELETE FROM usuarios WHERE id_usuarios=10');
        self::assertSame(['OK'], $this->passos([['revogar', 10]]));
    }

    /** Dois administradores se revogam ao mesmo tempo: um dos dois tem de sobrar. */
    #[DataProvider('motores')]
    public function testRevogacaoMutuaDeixaUmAdministrador(string $motor): void
    {
        foreach (['observacao', 'bloqueio'] as $modo) {
            $this->montar($motor, '1,3');
            $this->passos([['conceder', 10], ['conceder', 11], ['modo', $modo]]);
            $codigos = $this->juntos([['revogar', 11, 10, false, 200000]], [['revogar', 10, 11, false, 200000]]);
            self::assertSame(['FORBIDDEN', 'OK'], $codigos, $modo);
            self::assertCount(1, array_keys($this->passos([['situacao']])[0], 'ativo', true));
            // Pelo servidor não há operador a conferir: quem segura é a contagem.
            $this->montar($motor, '1,3');
            $this->passos([['conceder', 10], ['conceder', 11], ['modo', $modo]]);
            self::assertSame(['OK', 'ULTIMO_ADMINISTRADOR'], $this->juntos([['revogar', 11, 0, false, 200000]], [['revogar', 10, 0, false, 200000]]), $modo);
        }
    }

    #[DataProvider('motores')]
    public function testContaQueMudaPerdeOVinculoNaMesmaTransacao(string $motor): void
    {
        $this->montar($motor);
        $this->passos([['conceder', 10], ['conceder', 11], ['modo', 'bloqueio']]);
        $inativar = static fn(int $id) => ['encerrar-da-conta', $id, "UPDATE usuarios SET status='I' WHERE id_usuarios=$id"];
        [$primeira, $segunda] = $this->passos([$inativar(11), $inativar(10)]);
        self::assertSame([1, 'ULTIMO_ADMINISTRADOR'], [$primeira['n'], $segunda['code']]);
        self::assertSame(['A', 'I'], [$this->situacao(10), $this->situacao(11)]);
        // Reativar no banco não devolve o vínculo.
        $this->sql("UPDATE usuarios SET status='A' WHERE id_usuarios=11");
        self::assertSame([['ausente', false], ['ativo', true]], $this->passos([['vinculo', 11], ['vinculo', 10]]));
        // Antes da migration as telas de conta seguem funcionando.
        $this->montarBase($motor, '1');
        $this->sql('DROP TABLE IF EXISTS usuarios_administracao');
        self::assertSame(0, $this->passos([['encerrar-da-conta', 11, "UPDATE usuarios SET status='I' WHERE id_usuarios=11"]])[0]['n']);
    }

    #[DataProvider('motores')]
    public function testModoSoLigaComAdministradorUtilizavelEVoltaSempre(string $motor): void
    {
        $this->montar($motor);
        $antes = $this->bytes();
        self::assertSame([['code' => 'SEM_ADMINISTRADOR_UTILIZAVEL'], ['code' => 'MODO_INVALIDO'], ['code' => 'MODO_INVALIDO']],
            $this->passos([['modo', 'bloqueio'], ['modo', 'desligado'], ['modo', 'observacao', [10]]]));
        self::assertSame($antes, $this->bytes());

        $this->passos([['conceder', 11]]);
        $antes = $this->bytes();
        [$inexistente, $vazio, $previa] = $this->passos([['modo', 'bloqueio', [11, 99]], ['modo', 'bloqueio', []], ['modo', 'bloqueio', null, true]]);
        self::assertSame(['CONTA_INEXISTENTE', 'CONTA_INEXISTENTE', 'OK'], [$inexistente['code'], $vazio['code'], $previa['code']]);
        self::assertSame([[10], [11], false], [$previa['perdem'], $previa['utilizaveis'], $previa['parcial']]);
        self::assertSame($antes, $this->bytes());

        // Vinculado, mas sem método de entrada em vigor.
        $this->acrescentar("AUTH_METHOD_PASSWORD_ACTIVE=false\n");
        self::assertSame('SEM_ADMINISTRADOR_UTILIZAVEL', $this->passos([['modo', 'bloqueio']])[0]['code']);
        $this->acrescentar("AUTH_METHOD_PASSWORD_ACTIVE=true\n");

        [$parcial] = $this->passos([['modo', 'bloqueio', [11, 13]]]);
        self::assertSame([true, [11, 13], []], [$parcial['parcial'], $parcial['contas'], $parcial['perdem']]);
        self::assertSame(['bloqueio', '11,13'], [$this->valores()['ADMIN_AUTORIZACAO_MODO'], $this->valores()['ADMIN_AUTORIZACAO_CONTAS']]);

        // Volta: limpa o escopo, conserta valor desconhecido e não depende do banco.
        file_put_contents($this->pasta . '/.env', str_replace('=bloqueio', '=estranho', $this->bytes()));
        $this->sql('DROP TABLE usuarios_perfis');
        self::assertSame('OK', $this->passos([['modo', 'observacao']])[0]['code']);
        self::assertSame(['observacao', ''], [$this->valores()['ADMIN_AUTORIZACAO_MODO'], $this->valores()['ADMIN_AUTORIZACAO_CONTAS']]);
        self::assertSame(['Antes', 'intacto # e $x'], [$this->valores()['SITE_NAME'], $this->valores()['OUTRA']]);
    }

    #[DataProvider('motores')]
    public function testDecisaoPorModoContaModuloECanal(string $motor): void
    {
        $this->montar($motor);
        $this->passos([['conceder', 10]]);
        $this->sql("INSERT INTO usuarios_perfis_modulos (perfil, modulo) VALUES ('equipe-1','admin-paginas')");
        $this->sql("INSERT INTO usuarios (id_usuarios, id_usuarios_perfis, id_usuarios_pai, status) VALUES (17,7,11,'A')");
        $pat = ['id_usuarios' => 10, 'api_token' => true];
        // [pedido, permitido em bloqueio total, permitido no escopo de prova {11}]
        $casos = [
            'vinculado abre S' => [[10, 'usuarios'], true, true],
            'sem vínculo não abre S' => [[11, 'usuarios'], false, false],
            'nem C com perfil administrativo' => [[11, 'admin-paginas'], false, false],
            'área pessoal e painel seguem' => [[11, 'dashboard'], true, true],
            'operação pessoal também' => [[11, 'perfil-usuario', 'trocar-senha'], true, true],
            'operação do painel exige' => [[11, 'dashboard', 'importar'], false, false],
            'editor sem S fica como hoje' => [[13, 'admin-paginas'], true, true],
            'consumidor promovido no banco' => [[13, 'usuarios'], false, true],
            'PAT do vinculado' => [[$pat, 'usuarios'], true, true],
            'app nunca abre S' => [[['id_usuarios' => 10, 'oauth_canal' => 'mobile'], 'usuarios'], false, true],
            'distribuído nunca abre S' => [[10, 'usuarios', false, 'distribuido'], false, true],
            'app abre C com vínculo' => [[10, 'admin-paginas', false, 'app'], true, true],
            'membro nunca abre S' => [[15, 'admin-environment'], false, true],
            'membro vale pelo titular vinculado' => [[15, 'admin-paginas'], true, true],
            'membro vale pelo titular sem vínculo' => [[17, 'admin-paginas'], false, false],
            'operador delegado sem conta' => [[0, 'usuarios', false, 'distribuido'], false, true],
        ];
        $pedir = fn() => array_combine(array_keys($casos), $this->passos(array_map(static fn($caso) => ['autorizar', ...$caso[0]], array_values($casos))));

        self::assertSame(array_fill_keys(array_keys($casos), true), $pedir());
        $contagem = $this->linhas("SELECT route, subject FROM api_rate_limits WHERE route LIKE 'OBS:%' ORDER BY route");
        self::assertCount(count(array_filter($casos, static fn($caso) => !$caso[1])), $contagem);
        self::assertContains(['route' => 'OBS:web:usuarios:sem-vinculo', 'subject' => 'conta:11'], $contagem);
        self::assertContains(['route' => 'OBS:app:usuarios:canal', 'subject' => 'conta:10'], $contagem);

        $this->passos([['modo', 'bloqueio']]);
        self::assertSame(array_map(static fn($caso) => $caso[1], $casos), $pedir());
        $this->passos([['modo', 'bloqueio', [11]]]);
        self::assertSame(array_map(static fn($caso) => $caso[2], $casos), $pedir());
        $this->passos([['modo', 'observacao']]);
        self::assertSame(array_fill_keys(array_keys($casos), true), $pedir());

        // Sem a tabela (arquivos chegam antes da migration): observação permite, bloqueio recusa.
        $this->sql('DROP TABLE usuarios_administracao');
        self::assertSame([true, true, ['ilegivel', false]], $this->passos([['autorizar', 10, 'usuarios'], ['autorizar', 13, 'admin-paginas'], ['vinculo', 10]]));
        file_put_contents($this->pasta . '/.env', str_replace('=observacao', '=bloqueio', $this->bytes()));
        self::assertSame([false, true, true], $this->passos([['autorizar', 10, 'usuarios'], ['autorizar', 13, 'admin-paginas'], ['autorizar', 10, 'dashboard']]));
        self::assertSame(['EXCECAO'], $this->passos([['administradores']]));
    }

    /** O que o painel, o canal distribuído, os menus e as telas decidem: em observação, sem vínculo nenhum, é o que era antes. */
    #[DataProvider('motores')]
    public function testPontosDeDecisaoReais(string $motor): void
    {
        $this->montarPontos($motor);
        $this->passos([['conceder', 10]]);
        $acesso = static fn(int $conta, string $modulo, string $canal = 'web', array $operacoes = ['nao-cadastrada']) => ['op' => 'acesso', 'conta' => $conta, 'modulo' => $modulo, 'canal' => $canal, 'operacoes' => $operacoes];
        $sim = [[true, true, true]];
        $nao = [[false, false, false]];
        // [pedido, hoje e em observação, bloqueio total, prova só com a conta 11]
        $casos = [
            'vinculado em S' => [$acesso(10, 'usuarios'), $sim, $sim, $sim],
            'vinculado, operação S' => [$acesso(10, 'admin-environment', 'web', ['publicar']), $sim, $sim, $sim],
            'sem vínculo em S' => [$acesso(11, 'usuarios'), $sim, $nao, $nao],
            'sem vínculo, operação S' => [$acesso(11, 'admin-environment', 'web', ['publicar']), $sim, $nao, $nao],
            'sem vínculo em C' => [$acesso(11, 'admin-paginas'), $sim, $nao, $nao],
            'sem vínculo na área pessoal' => [$acesso(11, 'perfil-usuario'), $sim, $sim, $sim],
            'editor em C, operação cadastrada' => [$acesso(13, 'admin-paginas', 'web', ['comum']), $sim, $sim, $sim],
            'recusa de hoje não vira permissão' => [$acesso(13, 'usuarios'), $nao, $nao, $nao],
            'membro do vinculado em C' => [$acesso(15, 'admin-paginas'), $sim, $sim, $sim],
            'membro do sem vínculo em C' => [$acesso(17, 'admin-paginas'), $sim, $nao, $nao],
            'painel aberto pelo módulo distribuído em S' => [$acesso(10, 'usuarios', 'distribuido'), $sim, $nao, $sim],
            'conta de host em C' => [$acesso(18, 'admin-paginas'), $sim, $sim, $sim],
            'canal distribuído em S' => [['op' => 'distribuido', 'conta' => 10, 'modulo' => 'usuarios'], true, false, true],
            'canal distribuído em C' => [['op' => 'distribuido', 'conta' => 10, 'modulo' => 'admin-paginas'], true, true, true],
            'app em S' => [['op' => 'api-acesso', 'conta' => 10, 'modulo' => 'usuarios', 'canal' => 'app'], true, false, true],
            'app em C' => [['op' => 'api-acesso', 'conta' => 10, 'modulo' => 'admin-paginas', 'canal' => 'app'], true, true, true],
            'chave do vinculado em S' => [['op' => 'api-acesso', 'conta' => 10, 'modulo' => 'usuarios', 'canal' => 'read'], true, true, true],
            'telas do vinculado' => [['op' => 'telas', 'conta' => 10], $todas = [['admin-environment', 'admin-paginas', 'dashboard', 'perfil-usuario', 'usuarios', 'usuarios-perfis'], ['gerenciar-publicacao-api'], 'administradores', 'deploy'], $todas, $todas],
            'telas do sem vínculo' => [['op' => 'telas', 'conta' => 11], $todas, $pessoal = [['dashboard', 'perfil-usuario'], [], '', null], $pessoal],
            'telas do editor' => [['op' => 'telas', 'conta' => 13], $editor = [['admin-paginas'], ['permissao-comum'], 'editores', null], $editor, $editor],
            'telas do promovido no banco' => [['op' => 'telas', 'conta' => 19], [['admin-paginas', 'usuarios'], [], 'promovido', null], [[], [], '', null], [['admin-paginas', 'usuarios'], [], 'promovido', null]],
        ];
        $pedir = function () use ($casos): array {
            $r = array_combine(array_keys($casos), $this->pontos(array_column(array_values($casos), 0)));
            // Dos escopos da tela de chaves, só o que muda.
            foreach ($r as $nome => $valor) if (str_starts_with($nome, 'telas')) $r[$nome][3] = in_array('deploy', $valor[3], true) ? 'deploy' : null;
            return $r;
        };
        $coluna = static fn(int $i) => array_map(static fn($caso) => $caso[$i], $casos);

        self::assertSame($coluna(1), $pedir());
        // Contado uma vez por requisição, com o canal certo, e só o que seria recusado.
        $contagem = $this->linhas("SELECT route, subject, request_count AS n FROM api_rate_limits ORDER BY route, subject");
        $rotas = array_map(static fn($l) => $l['route'] . ' ' . $l['subject'], $contagem);
        self::assertSame([1], array_values(array_unique(array_map(static fn($l) => (int)$l['n'], $contagem))));
        foreach (['OBS:app:usuarios:canal conta:10', 'OBS:distribuido:usuarios:canal conta:10', 'OBS:web:usuarios:sem-vinculo conta:11'] as $rota) self::assertContains($rota, $rotas);
        self::assertSame([], preg_grep('/^REC:|:perfil-usuario:|conta:(13|15|18)$|^OBS:pat:/', $rotas));

        $this->passos([['modo', 'bloqueio']]);
        self::assertSame($coluna(2), $pedir());
        $this->passos([['modo', 'bloqueio', [11]]]);
        self::assertSame($coluna(3), $pedir());

        // Antes da migration: observação segue igual; em bloqueio sobra a área pessoal.
        $this->passos([['modo', 'observacao']]);
        $this->sql('DROP TABLE usuarios_administracao');
        self::assertSame($coluna(1), $pedir());
        file_put_contents($this->pasta . '/.env', str_replace('=observacao', '=bloqueio', $this->bytes()));
        self::assertSame([$nao, $pessoal[0]], [$pedir()['vinculado em S'], $pedir()['telas do vinculado'][0]]);
    }

    /**
     * REQ-377, mesmo em observação: com a política ligada, a sessão sem senha e aplicativo não abre `S` nem `C`, e quem não prova o
     * segundo fator (app e canal distribuído) não alcança `S`. Consumidor, editor, equipe e chave de API seguem como hoje.
     */
    #[DataProvider('motores')]
    public function testSegundoFatorNosPontosDeDecisao(string $motor): void
    {
        $this->montarPontos($motor);
        foreach (['two_factor_enabled INTEGER', 'two_factor_type VARCHAR(20)'] as $coluna) $this->sql("ALTER TABLE usuarios ADD $coluna");
        $acesso = static fn(int $conta, string $modulo, string $canal = 'web', string $operacao = 'nao-cadastrada') => ['op' => 'acesso', 'conta' => $conta, 'modulo' => $modulo, 'canal' => $canal, 'operacoes' => [$operacao]];
        $sim = [[true, true, true]];
        $nao = [[false, false, false]];
        $todas = [['admin-environment', 'admin-paginas', 'dashboard', 'perfil-usuario', 'usuarios', 'usuarios-perfis'], ['gerenciar-publicacao-api'], 'administradores'];
        $semS = [['admin-paginas', 'dashboard', 'perfil-usuario'], [], ''];
        $pessoal = [['perfil-usuario'], [], ''];
        // [pedido, política desligada, só com a senha, com senha e aplicativo]
        $casos = [
            'S' => [$acesso(10, 'usuarios'), $sim, $nao, $sim],
            'operação S' => [$acesso(10, 'admin-environment', 'web', 'publicar'), $sim, $nao, $sim],
            'C' => [$acesso(10, 'admin-paginas'), $sim, $nao, $sim],
            'painel' => [$acesso(10, 'dashboard'), $sim, $nao, $sim],
            'área pessoal' => [$acesso(10, 'perfil-usuario'), $sim, [[true, true, false]], $sim],
            'sessão sem método' => [$acesso(10, 'admin-paginas', 'antiga'), $sim, $nao, $nao],
            'editor em C' => [$acesso(13, 'admin-paginas'), $sim, $sim, $sim],
            'equipe em C' => [$acesso(15, 'admin-paginas'), $sim, $sim, $sim],
            'recusa de hoje não vira permissão' => [$acesso(13, 'usuarios'), $nao, $nao, $nao],
            'módulo distribuído em S' => [$acesso(10, 'usuarios', 'distribuido'), $sim, $nao, $nao],
            'módulo distribuído em C' => [$acesso(10, 'admin-paginas', 'distribuido'), $sim, $nao, $nao],
            'módulo distribuído em C, no iframe' => [$acesso(10, 'admin-paginas', 'iframe'), $sim, $nao, $nao],
            'módulo distribuído em C, editor' => [$acesso(13, 'admin-paginas', 'iframe'), $sim, $sim, $sim],
            'token distribuído em S' => [['op' => 'distribuido', 'conta' => 10, 'modulo' => 'usuarios'], true, false, false],
            'token distribuído em C' => [['op' => 'distribuido', 'conta' => 10, 'modulo' => 'admin-paginas'], true, true, true],
            'app em S' => [['op' => 'api-acesso', 'conta' => 10, 'modulo' => 'usuarios', 'canal' => 'app'], true, false, false],
            'app em C' => [['op' => 'api-acesso', 'conta' => 10, 'modulo' => 'admin-paginas', 'canal' => 'app'], true, true, true],
            'chave de API em S' => [['op' => 'api-acesso', 'conta' => 10, 'modulo' => 'usuarios', 'canal' => 'read'], true, true, true],
            'telas' => [['op' => 'telas', 'conta' => 10], $todas, $pessoal, $todas],
            'telas pelo módulo distribuído' => [['op' => 'telas', 'conta' => 10, 'canal' => 'iframe'], $todas, $pessoal, $pessoal],
            'telas do editor' => [['op' => 'telas', 'conta' => 13], $editor = [['admin-paginas'], ['permissao-comum'], 'editores'], $editor, $editor],
        ];
        $pedir = function () use ($casos): array {
            $r = array_combine(array_keys($casos), $this->pontos(array_column(array_values($casos), 0)));
            foreach ($r as $nome => $valor) if (str_starts_with($nome, 'telas')) $r[$nome] = array_slice($valor, 0, 3);
            return $r;
        };
        $coluna = static fn(int $i) => array_map(static fn($caso) => $caso[$i], $casos);
        self::assertSame($coluna(1), $pedir());

        $this->acrescentar("AUTH_2FA_ADMIN_REQUIRED=true\n");
        self::assertSame($coluna(2), $pedir());
        $rotas = array_column($this->linhas("SELECT DISTINCT route FROM api_rate_limits WHERE route LIKE 'REC:%' ORDER BY route"), 'route');
        foreach (['REC:app:usuarios:canal', 'REC:distribuido:usuarios:canal', 'REC:web:admin-paginas:segundo-fator'] as $rota) self::assertContains($rota, $rotas);

        $this->sql("UPDATE usuarios SET two_factor_enabled=1, two_factor_type='app'");
        self::assertSame($nao, $pedir()['C'], 'ativar o aplicativo não promove a sessão aberta só com a senha');
        $this->sql("UPDATE usuarios_tokens SET metodo_login='password+2fa' WHERE pubID='w'");
        self::assertSame($coluna(3), $pedir());
        // Par nascido de senha e aplicativo: abre C e segue sem S, só dentro do iframe.
        $this->sql("UPDATE usuarios_tokens SET metodo_login='distributed+2fa' WHERE pubID='d'");
        $agora = $pedir();
        self::assertSame([$sim, $nao, $nao, $semS], [$agora['módulo distribuído em C, no iframe'], $agora['módulo distribuído em C'], $this->pontos([$acesso(10, 'usuarios', 'iframe')])[0], $agora['telas pelo módulo distribuído']]);
        $this->sql("UPDATE usuarios SET two_factor_type='email'");
        self::assertSame([$nao, $sim], [$pedir()['C'], $pedir()['editor em C']]);
    }

    /** Rotas da API que respondem e encerram: módulo por gancho e publicação, com chave antiga, granular e sessão do app. */
    #[DataProvider('motores')]
    public function testApiRecusaSemVinculoEmBloqueio(string $motor): void
    {
        $this->montarPontos($motor);
        $this->passos([['conceder', 10]]);
        $http = fn(string $op, int $conta, string $canal, string $modulo = '') => $this->pontos([['op' => $op, 'conta' => $conta, 'canal' => $canal, 'modulo' => $modulo]])[0];
        $ler = fn() => [
            'publica com vínculo' => $http('publicar', 10, 'deploy'), 'publica sem vínculo' => $http('publicar', 11, 'deploy'), 'publica sem vínculo, chave antiga' => $http('publicar', 11, 'legado'),
            'publica pelo app' => $http('publicar', 10, 'app'), 'S com vínculo' => $http('modulo', 10, 'legado', 'usuarios'), 'S sem vínculo, chave antiga' => $http('modulo', 11, 'legado', 'usuarios'),
            'S sem vínculo, granular' => $http('modulo', 11, 'read', 'usuarios'), 'S pelo app' => $http('modulo', 10, 'app', 'usuarios'), 'C pelo app' => $http('modulo', 10, 'app', 'admin-paginas'),
        ];
        $hoje = ['publica com vínculo' => 'publica', 'publica sem vínculo' => 'publica', 'publica sem vínculo, chave antiga' => 'publica', 'publica pelo app' => 403,
            'S com vínculo' => 404, 'S sem vínculo, chave antiga' => 404, 'S sem vínculo, granular' => 404, 'S pelo app' => 404, 'C pelo app' => 404];
        self::assertSame($hoje, $ler());
        $rotas = array_map(static fn($l) => $l['route'] . ' ' . $l['subject'] . ' ' . $l['n'], $this->linhas("SELECT route, subject, request_count AS n FROM api_rate_limits WHERE route LIKE 'OBS:%' ORDER BY route"));
        self::assertSame(['OBS:app:usuarios:canal conta:10 1', 'OBS:pat:publicacao:sem-vinculo conta:11 2', 'OBS:pat:usuarios:sem-vinculo conta:11 2'], $rotas);

        $this->passos([['modo', 'bloqueio']]);
        self::assertSame(['publica sem vínculo' => 403, 'publica sem vínculo, chave antiga' => 403, 'S sem vínculo, chave antiga' => 403, 'S sem vínculo, granular' => 403, 'S pelo app' => 403],
            array_diff_assoc($ler(), $hoje));
    }

    #[DataProvider('motores')]
    public function testExclusaoDaContaEncerraOVinculo(string $motor): void
    {
        $this->montarPontos($motor);
        $this->passos([['conceder', 10], ['conceder', 11]]);
        $excluir = fn(int $conta) => $this->pontos([['op' => 'excluir', 'conta' => $conta]])[0];
        $vigente = fn(int $conta) => count($this->linhas("SELECT uid FROM usuarios_administracao WHERE id_usuarios=$conta AND vigente=1"));
        // O vínculo não pôde ser encerrado: a conta volta como estava.
        $this->sql($motor === 'sqlite' ? "CREATE TRIGGER falha BEFORE UPDATE ON usuarios_administracao BEGIN SELECT RAISE(ABORT, 'falha'); END"
            : "CREATE TRIGGER falha BEFORE UPDATE ON usuarios_administracao FOR EACH ROW SIGNAL SQLSTATE '45000'");
        self::assertSame([['ok' => false, 'motivo' => 'receipt'], 'A', 1], [$excluir(11), $this->situacao(11), $vigente(11)]);
        $this->sql('DROP TRIGGER falha');
        self::assertSame([['ok' => true, 'motivo' => ''], 'D', 0, 1], [$excluir(11), $this->situacao(11), $vigente(11), $vigente(10)]);
        self::assertSame([['ok' => false, 'motivo' => 'last-admin'], 'A', 1], [$excluir(10), $this->situacao(10), $vigente(10)]);
    }

    /**
     * Em bloqueio, o último administrador que consegue entrar não sai por nenhum caminho, mesmo sobrando outro com vínculo. A conta 11
     * administra e tem vínculo, mas o acesso restrito só deixa passar o perfil da 10.
     */
    #[DataProvider('motores')]
    public function testUltimoAdministradorQueConsegueEntrar(string $motor): void
    {
        $this->montarPontos($motor);
        $this->sql("UPDATE usuarios_perfis SET id='gestores' WHERE id_usuarios_perfis=3");
        $this->sql("INSERT INTO usuarios_perfis_modulos (perfil, modulo) SELECT 'gestores', modulo FROM usuarios_perfis_modulos WHERE perfil='administradores'");
        $this->sql("INSERT INTO usuarios_perfis_modulos_operacoes (perfil, operacao) SELECT 'gestores', operacao FROM usuarios_perfis_modulos_operacoes WHERE perfil='administradores'");
        $this->passos([['conceder', 10], ['conceder', 11]]);
        $this->acrescentar("SITE_RESTRICTED_ACCESS=true\n");
        $this->acrescentar("SITE_RESTRICTED_PROFILES=1\n");
        $caminhos = [
            'suspender' => ['conta', 11, 10, ['situacao'], "UPDATE usuarios SET status='I' WHERE id_usuarios=10"],
            'excluir' => ['conta', 11, 10, ['situacao'], "UPDATE usuarios SET status='D' WHERE id_usuarios=10"],
            'trocar perfil' => ['conta', 11, 10, ['perfil'], 'UPDATE usuarios SET id_usuarios_perfis=3 WHERE id_usuarios=10'],
            'editar perfil' => ['perfil', 11, 'administradores', "DELETE FROM usuarios_perfis_modulos WHERE perfil='administradores' AND modulo='usuarios'"],
            'desativar perfil' => ['perfil', 11, 'administradores', "UPDATE usuarios_perfis SET status='I' WHERE id_usuarios_perfis=1"],
            'revogar' => ['revogar', 10, 11],
        ];
        $pedir = fn(array $quais) => array_combine($quais, $this->passos(array_map(static fn($nome) => $caminhos[$nome], $quais)));
        self::assertSame([10], $this->passos([['modo', 'bloqueio', null, true]])[0]['utilizaveis']);
        self::assertSame('OK', $this->passos([['modo', 'bloqueio']])[0]['code']);

        self::assertSame(array_fill_keys(array_keys($caminhos), 'ULTIMO_ADMINISTRADOR'), $pedir(array_keys($caminhos)));
        self::assertSame([['ok' => false, 'motivo' => 'last-admin']], $this->pontos([['op' => 'excluir', 'conta' => 10]]));
        self::assertSame(['A', [10, 11]], [$this->situacao(10), $this->ordenar($this->passos([['administradores']]))[0]]);
        // Quem não entra pode sair: não era ele que mantinha a instalação.
        self::assertSame(['OK'], $this->passos([['conta', 10, 11, ['situacao'], "UPDATE usuarios SET status='I' WHERE id_usuarios=11"]]));
        $this->sql("UPDATE usuarios SET status='A' WHERE id_usuarios=11");

        // Já não entrava ninguém: a regra não atrapalha quem está consertando.
        $this->acrescentar("SITE_RESTRICTED_PROFILES=99\n");
        self::assertSame(['trocar perfil' => 'OK', 'revogar' => 'OK'], $pedir(['trocar perfil', 'revogar']));

        // Em observação vale a contagem de sempre, sem conferir entrada.
        $this->acrescentar("SITE_RESTRICTED_PROFILES=1\n");
        $this->sql('UPDATE usuarios SET id_usuarios_perfis=1 WHERE id_usuarios=10');
        $this->passos([['modo', 'observacao']]);
        self::assertSame(['suspender' => 'OK'], $pedir(['suspender']));
    }

    /** Encerrar uma linha forjada não a torna autêntica: desfeito o encerramento no banco, continua sem valer. */
    #[DataProvider('motores')]
    public function testEncerrarNaoAutenticaLinhaForjada(string $motor): void
    {
        foreach (['revogar' => ['revogar', 11], 'conceder de novo' => ['conceder', 11]] as $caso => $passo) {
            $this->montar($motor);
            $this->passos([['conceder', 10]]);
            $this->sql("INSERT INTO usuarios_administracao (uid, id_usuarios, instalacao_id, estado, vigente, origem, motivo, criado_em, versao, lacre)
                SELECT 'forjado', 11, instalacao_id, 'ativo', 1, 'painel', 'motivo forjado qualquer', 5, 1, 'x' FROM usuarios_administracao WHERE id_usuarios=10");
            self::assertSame(['OK'], $this->passos([$passo]), $caso);
            self::assertSame([['estado' => 'revogado', 'lacre' => '']], $this->linhas("SELECT estado, lacre FROM usuarios_administracao WHERE uid='forjado'"), $caso);
            $this->sql("DELETE FROM usuarios_administracao WHERE id_usuarios=11 AND uid<>'forjado'");
            $this->sql("UPDATE usuarios_administracao SET estado='ativo', vigente=1 WHERE uid='forjado'");
            self::assertSame([['lacre-invalido', false]], $this->passos([['vinculo', 11]]), $caso);
        }
        // A autêntica continua lacrada depois de encerrada.
        $this->passos([['conceder', 11], ['revogar', 10]]);
        self::assertNotSame('', $this->linhas('SELECT lacre FROM usuarios_administracao WHERE id_usuarios=10')[0]['lacre']);
    }

    /** Menu e atalhos perguntam por dezenas de módulos: em observação não contam nem mudam; em bloqueio somem sem contar. */
    #[DataProvider('motores')]
    public function testSoContaUso(string $motor): void
    {
        $this->montarPontos($motor);
        $contagem = fn() => array_map(static fn($l) => $l['route'], $this->linhas('SELECT route FROM api_rate_limits ORDER BY route'));
        $topbar = ['op' => 'topbar', 'conta' => 11];
        $outra = ['op' => 'acesso', 'conta' => 11, 'modulo' => 'usuarios', 'pagina' => 'dashboard'];
        self::assertSame([['p-admin-paginas', 'p-perfil-usuario', 'p-usuarios'], [[true, true, true]]], $this->pontos([$topbar, $outra]));
        self::assertSame([], $contagem());
        $this->passos([['conceder', 10], ['modo', 'bloqueio']]);
        self::assertSame([['p-perfil-usuario'], [[false, false, false]]], $this->pontos([$topbar, $outra]));
        self::assertSame([], $contagem());
        $this->pontos([['op' => 'acesso', 'conta' => 11, 'modulo' => 'usuarios']]);
        self::assertSame(['REC:web:usuarios:sem-vinculo'], $contagem());
    }

    /** Vinculado em sessão do canal distribuído, conta de host e membro de equipe não governam; e a situação é a que o projeto decide. */
    #[DataProvider('motores')]
    public function testQuemNaoGovernaEmBloqueio(string $motor): void
    {
        $this->montarPontos($motor);
        $this->passos([['conceder', 10]]);
        $this->sql("INSERT INTO usuarios (id_usuarios, id_usuarios_perfis, id_usuarios_pai, id_hosts, status) VALUES (30,1,NULL,7,'A'), (31,1,10,NULL,'A')");
        $delegado = static fn(string $modulo) => ['op' => 'acesso', 'conta' => 0, 'canal' => 'delegado', 'modulo' => $modulo, 'operacoes' => ['editar']];
        $slugs = fn() => array_column($this->pontos([['op' => 'telas', 'conta' => 10], ['op' => 'telas', 'conta' => 10, 'canal' => 'distribuido'], ['op' => 'telas', 'conta' => 30], ['op' => 'telas', 'conta' => 31],
            ['op' => 'telas', 'conta' => 10, 'canal' => 'antiga'], ['op' => 'telas', 'conta' => 10, 'canal' => 'apagada']]), 2);
        $acessos = fn() => array_map(static fn($r) => $r[0], $this->pontos([$delegado('usuarios'), $delegado('admin-paginas'), ['op' => 'acesso', 'conta' => 10, 'canal' => 'antiga', 'modulo' => 'usuarios'],
            ['op' => 'acesso', 'conta' => 10, 'canal' => 'apagada', 'modulo' => 'usuarios']]));
        $sim = [true, true, true];
        self::assertSame(array_fill(0, 6, 'administradores'), $slugs());
        self::assertSame([$sim, $sim, $sim, $sim], $acessos());
        $this->passos([['modo', 'bloqueio']]);
        self::assertSame(['administradores', '', '', '', 'administradores', ''], $slugs());
        self::assertSame([[false, false, false], $sim, $sim, [false, false, false]], $acessos());

        // Perfil inativo no banco que o projeto mantém em vigor continua administrativo: sem vínculo, não passa.
        $this->sql("UPDATE usuarios_perfis SET status='P' WHERE id_usuarios_perfis=3");
        $pedido = [['op' => 'acesso', 'conta' => 11, 'modulo' => 'admin-paginas']];
        self::assertSame([[[false, false, false]]], $this->pontos($pedido, '', ['filtros' => ['perfil.vigente' => true]]));
    }

    /** Outra tela segura a trava enquanto o projeto limpa os dados: a exclusão termina, com ou sem vínculo. */
    public function testExclusaoNaoDependeDaTravaDepoisDoProjetoNoMariadb(): void
    {
        $this->montarPontos('mariadb');
        $this->passos([['conceder', 10], ['conceder', 11]]);
        foreach ([12, 11] as $conta) {
            self::assertSame([['ok' => true, 'motivo' => '']], $this->pontos([['op' => 'excluir', 'conta' => $conta]], '', ['gancho' => 'trava']), (string)$conta);
            self::assertSame('D', $this->situacao($conta));
        }
        self::assertSame([], $this->linhas('SELECT uid FROM usuarios_administracao WHERE id_usuarios=11 AND vigente=1'));
        // Trava ocupada antes: recusa sem chamar o projeto, e a conta fica como estava.
        unlink($this->pasta . '/projeto-limpou');
        $nome = $this->passos([['trava-nome']])[0];
        $outra = $this->conexao();
        $outra->query("SELECT GET_LOCK('$nome', 1)");
        self::assertSame([['ok' => false, 'motivo' => 'receipt']], $this->pontos([['op' => 'excluir', 'conta' => 13]]));
        self::assertSame(['A', false], [$this->situacao(13), is_file($this->pasta . '/projeto-limpou')]);
        $outra->close();
    }

    #[DataProvider('motores')]
    public function testContagensIgnoramSemVinculoSoEmBloqueio(string $motor): void
    {
        $this->montar($motor, '1,3');
        $this->passos([['conceder', 10]]);
        $ler = fn() => [...$this->ordenar($this->passos([['administradores'], ['publicadores']])), $this->passos([['sensiveis', 11]])[0]['modulos'] !== []];
        self::assertSame([[10, 11], [10, 11], true], $ler());
        $this->passos([['modo', 'bloqueio']]);
        self::assertSame([[10], [10], false], $ler());
        $this->passos([['modo', 'bloqueio', [13]]]);
        self::assertSame([[10, 11], [10, 11], true], $ler());
    }

    #[DataProvider('motores')]
    public function testCanalDaSessao(string $motor): void
    {
        $this->montar($motor);
        $this->sql("INSERT INTO usuarios_tokens (id_usuarios, pubID, metodo_login) VALUES (10,'w','password+2fa'), (10,'d','distributed'), (10,'n',NULL)");
        $sessao = static fn(string $id) => ['canal', ['id_usuarios' => 10], ['usuario-token-id' => $id]];
        self::assertSame(['web', 'distribuido', 'web'], [$this->passos([$sessao('w')])[0], $this->passos([$sessao('d')])[0], $this->passos([$sessao('n')])[0]]);
        self::assertSame(['pat', 'app', 'distribuido'], $this->passos([['canal', ['api_token' => true]], ['canal', ['oauth_canal' => 'mobile']], ['canal', ['oauth_canal' => 'distribuido']]]));
        // Conta relida do banco numa requisição da API: vale a credencial que a API aceitou.
        $api = static fn(array $identidade) => ['canal', ['id_usuarios' => 10], ['api-identidade' => $identidade]];
        self::assertSame(['app', 'pat', 'distribuido'], array_map(fn($p) => $this->passos([$p])[0], [$api(['oauth_canal' => 'mobile']), $api(['api_token' => true]), $api(['id_usuarios' => 10])]));
    }

    #[DataProvider('motores')]
    public function testTrocaDoSegredoSoRelacraOQueConferia(string $motor): void
    {
        $this->montar($motor);
        $this->passos([['conceder', 10], ['conceder', 11]]);
        $this->sql("UPDATE usuarios_administracao SET motivo='alterado no banco' WHERE id_usuarios=11");
        [, $antes, , $errado, , $certo, $dez, $onze] = $this->passos([['segredo', 'novo'], ['vinculo', 10], ['segredo', 'novo'], ['relacrar', 'palpite'], ['segredo', 'novo'],
            ['relacrar', 'somente-teste'], ['vinculo', 10], ['vinculo', 11]]);
        self::assertSame(['lacre-invalido', [0, 2], [1, 1], 'ativo', 'lacre-invalido'],
            [$antes[0], [$errado['relacrados'], $errado['recusados']], [$certo['relacrados'], $certo['recusados']], $dez[0], $onze[0]]);
    }

    public static function setUpBeforeClass(): void
    {
        self::$migrations = str_replace('\\', '/', (string)realpath(sys_get_temp_dir())) . '/c2f_onda5_c_' . bin2hex(random_bytes(6));
        mkdir(self::$migrations, 0700);
        // O arquivo real, uma vez só: outro teste do mesmo processo pode já ter carregado a classe.
        file_put_contents(self::$migrations . '/' . self::MIGRATION, "<?php\nif (!class_exists('CreateUsuariosAdministracaoTable', false)) require_once "
            . var_export(CONN2FLOW_GESTOR_ROOT . '/db/migrations/' . self::MIGRATION, true) . ";\n");
    }

    public static function tearDownAfterClass(): void
    {
        unlink(self::$migrations . '/' . self::MIGRATION);
        rmdir(self::$migrations);
    }

    private function montar(string $motor, string $lista = '1'): void
    {
        $this->montarBase($motor, $lista);
        foreach (['usuarios_administracao', 'api_rate_limits', 'phinxlog'] as $tabela) $this->sql("DROP TABLE IF EXISTS $tabela");
        $this->sql('CREATE TABLE api_rate_limits (route VARCHAR(190), subject VARCHAR(190), window_start BIGINT, request_count INTEGER, updated_at DATETIME, UNIQUE (route, subject, window_start))');
        foreach (['usuarios_tokens ADD pubID VARCHAR(80)', 'usuarios_tokens ADD metodo_login VARCHAR(64)', 'usuarios_api_tokens ADD escopos VARCHAR(200)', 'usuarios_api_tokens ADD escopos_versao INTEGER'] as $coluna) $this->sql("ALTER TABLE $coluna");
        $this->migrar();
    }

    /** O que as funções reais do painel e da API leem além do esquema comum. Conta 17: equipe da 11; 18: de host antigo; 19: perfil que ganhou `usuarios` no banco. */
    private function montarPontos(string $motor): void
    {
        $this->montar($motor);
        foreach (['modulos ADD id_modulos INTEGER', 'modulos ADD hooks TEXT', 'modulos ADD plugin VARCHAR(80)', 'modulos_operacoes ADD operacao VARCHAR(80)', 'usuarios ADD gestor VARCHAR(80)', 'usuarios ADD gestor_perfil VARCHAR(80)',
            'usuarios_perfis_modulos ADD id_usuarios_perfis_modulos INTEGER', 'usuarios_perfis_modulos_operacoes ADD id_usuarios_perfis_modulos_operacoes INTEGER'] as $coluna) $this->sql("ALTER TABLE $coluna");
        foreach (['hosts' => 'id_hosts INTEGER, id_usuarios INTEGER', 'usuarios_provedores' => 'usuario_id INTEGER', 'usuarios_gestores_perfis_modulos' => 'id_usuarios_gestores_perfis_modulos INTEGER, perfil VARCHAR(80), modulo VARCHAR(80), id_hosts INTEGER',
            'usuarios_exclusoes' => 'id_usuarios_exclusoes INTEGER PRIMARY KEY' . ($motor === 'mariadb' ? ' AUTO_INCREMENT' : '') . ', confirmation_code VARCHAR(80), id_usuarios INTEGER, origem VARCHAR(40), status VARCHAR(20), referencia_hash VARCHAR(64), data_criacao DATETIME, data_modificacao DATETIME'] as $tabela => $colunas) {
            $this->sql("DROP TABLE IF EXISTS $tabela");
            $this->sql("CREATE TABLE $tabela ($colunas)");
        }
        $this->sql("UPDATE modulos_operacoes SET operacao=CASE id WHEN 'gerenciar-publicacao-api' THEN 'publicar' ELSE 'comum' END");
        $this->sql("INSERT INTO modulos (id, language, status) VALUES ('dashboard','pt-br','A'), ('perfil-usuario','pt-br','A')");
        $this->sql("INSERT INTO usuarios_perfis (id_usuarios_perfis, id, nome, language, status, max_sub_users, sub_users_active) VALUES (8,'promovido','Promovido','pt-br','A',0,0), (9,'equipe-2','Equipe','pt-br','A',0,0)");
        $this->sql("UPDATE usuarios_perfis SET max_sub_users=-1, sub_users_active=1 WHERE id='administradores'");
        $this->sql("INSERT INTO usuarios_perfis_modulos (perfil, modulo) VALUES ('administradores','dashboard'), ('administradores','perfil-usuario'), ('promovido','usuarios'), ('promovido','admin-paginas'), ('equipe-1','admin-paginas'), ('equipe-2','admin-paginas')");
        $this->sql("INSERT INTO usuarios (id_usuarios, id_usuarios_perfis, id_usuarios_pai, id_hosts, status) VALUES (17,9,11,NULL,'A'), (18,5,NULL,7,'A'), (19,8,NULL,NULL,'A')");
        $this->sql('INSERT INTO hosts VALUES (7, 13)');
        $this->sql("INSERT INTO usuarios_tokens (id_usuarios, pubID, metodo_login) VALUES (0,'w','password'), (0,'d','distributed'), (0,'n',NULL)");
        $this->sql('DROP TABLE IF EXISTS paginas');
        $this->sql('CREATE TABLE paginas (id VARCHAR(80), nome VARCHAR(80), caminho VARCHAR(80), modulo VARCHAR(80), opcao VARCHAR(80), raiz INTEGER, status CHAR(1), language VARCHAR(10), sem_permissao INTEGER)');
        foreach (['usuarios', 'admin-paginas', 'perfil-usuario'] as $m) $this->sql("INSERT INTO paginas VALUES ('p-$m','$m','$m/','$m',NULL,1,'A','pt-br',NULL)");
        $this->acrescentar("AUTH_API_ALLOWED_PROFILES=1,3\n");
    }

    /** Pontos de decisão reais. @param string $raiz `gestor/` de outra versão, para comparar com o de hoje. */
    private function pontos(array $pedidos, string $raiz = '', array $extra = []): array
    {
        $pedido = json_encode(['banco' => $this->banco, 'pasta' => $this->pasta, 'pedidos' => $pedidos] + ($raiz === '' ? [] : ['raiz' => $raiz]) + $extra, JSON_THROW_ON_ERROR);
        $processo = proc_open([PHP_BINARY, dirname(__DIR__) . '/Fixtures/AdministracaoPontosProcesso.php'],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', $this->pasta . '/erros.log', 'a']], $pipes);
        // Pela entrada: na linha de comando do Windows uma lista grande não cabe.
        fwrite($pipes[0], $pedido);
        fclose($pipes[0]);

        return $this->resposta($processo, $pipes);
    }

    /** Só a migration do vínculo, pelo Phinx de verdade e numa pasta própria. */
    private function migrar(): void
    {
        $banco = $this->banco['tipo'] === 'sqlite' ? ['adapter' => 'sqlite', 'name' => $this->banco['nome'], 'suffix' => '']
            : ['adapter' => 'mysql', 'host' => $this->banco['host'], 'user' => $this->banco['usuario'], 'pass' => $this->banco['senha'], 'name' => $this->banco['nome'], 'charset' => 'utf8mb4'];
        $config = new Config(['paths' => ['migrations' => self::$migrations], 'environments' => ['default_migration_table' => 'phinxlog', 'teste' => $banco]]);
        $manager = new Manager($config, new ArrayInput([]), new NullOutput());
        $manager->migrate('teste');
        $manager->getEnvironment('teste')->getAdapter()->disconnect();
    }

    private function acrescentar(string $linha): void
    {
        $chave = strtok($linha, '=');
        file_put_contents($this->pasta . '/.env', preg_replace("/^$chave=.*\n/m", '', $this->bytes()) . $linha);
    }

    /** @return array<int,array<string,mixed>> */
    private function linhas(string $sql): array
    {
        $r = $this->conexao()->query($sql);

        return $r instanceof PDOStatement ? $r->fetchAll(PDO::FETCH_ASSOC) : $r->fetch_all(MYSQLI_ASSOC);
    }
}
