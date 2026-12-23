<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/Fixtures/AutoridadeBancoIsolado.php';

/** REQ-404 / BATCH-414: autoridade administrativa com banco e `.env` reais, em processos separados. */
final class AutoridadeAdministrativaReq404IntegracaoTest extends TestCase
{
    use AutoridadeBancoIsolado;

    /** REQ-410: perfil que publica não serve ao cadastro. Incluir o único padrão aceito de um idioma pararia o cadastro. */
    #[DataProvider('motores')]
    public function testPerfilPadraoEmUsoNaoEntraNaLista(string $motor): void
    {
        $this->montar($motor, '1');
        $this->sql('UPDATE usuarios_perfis SET padrao=1 WHERE id_usuarios_perfis=4');
        $antes = $this->bytes();
        self::assertSame(['PADRAO_PUBLICA', 'PADRAO_PUBLICA'], $this->passos([['gravar', 10, ['4'], []], ['gravar', 10, ['3', '4'], []]]));
        self::assertSame($antes, $this->bytes());
        self::assertSame(['OK'], $this->passos([['gravar', 10, ['3'], []]]));
        // Com outro padrão no lugar, ou se ele já não era aceito, entra.
        $this->sql('UPDATE usuarios_perfis SET padrao=CASE id_usuarios_perfis WHEN 5 THEN 1 END');
        self::assertSame(['OK', 'OK'], $this->passos([['gravar', 10, ['4'], []], ['gravar', 10, ['5'], []]]));
    }

    #[DataProvider('motores')]
    public function testDecisaoPorConta(string $motor): void
    {
        $this->montar($motor, '1');
        self::assertSame(['OK', 'OK', 'NAO_PUBLICADOR', 'AUTOCONCESSAO', 'AUTOCONCESSAO', 'FORBIDDEN', 'FORBIDDEN', 'FORBIDDEN', 'FORBIDDEN', 'FORBIDDEN'], $this->passos([
            ['decidir', 10, ['4']],          // perfil diferente do seu
            ['decidir', 10, ['3']],          // o seu em outro idioma, que ele já tem
            ['decidir', 11, ['4']],          // administra e não publica
            ['decidir', 11, ['3']],          // o próprio
            ['decidir', 11, ['4', '3']],     // o próprio no meio
            ['decidir', 13, ['5']],          // sem o módulo
            ['decidir', 14, ['4']],          // conta inativa
            ['decidir', 15, ['4']],          // membro de equipe
            ['decidir', 99, ['4']],
            ['decidir', 0, ['4']],
        ]));
        // Sem publicador ninguém abre pela tela, nem para si nem para outro.
        $this->env('');
        self::assertSame(['SEM_PUBLICADOR', 'AUTOCONCESSAO'], $this->passos([['decidir', 10, ['4']], ['decidir', 10, ['1']]]));
    }

    #[DataProvider('motores')]
    public function testOperacaoAusenteInativaDeOutroIdiomaOuLeituraFalhaRecusam(string $motor): void
    {
        foreach ([
            "DELETE FROM modulos_operacoes WHERE id='gerenciar-publicacao-api'" => 'FORBIDDEN',
            "UPDATE modulos_operacoes SET status='I' WHERE id='gerenciar-publicacao-api'" => 'FORBIDDEN',
            "DELETE FROM modulos_operacoes WHERE id='gerenciar-publicacao-api' AND language='pt-br'" => 'FORBIDDEN',
            "DELETE FROM usuarios_perfis_modulos_operacoes WHERE operacao='gerenciar-publicacao-api'" => 'FORBIDDEN',
            "DELETE FROM usuarios_perfis_modulos WHERE modulo='admin-environment'" => 'FORBIDDEN',
            "UPDATE modulos SET status='I' WHERE id='admin-environment'" => 'FORBIDDEN',
            "UPDATE usuarios_perfis SET status='I' WHERE id_usuarios_perfis=1" => 'FORBIDDEN',
            'DROP TABLE modulos_operacoes' => 'AUTORIDADE_INDISPONIVEL',
            'DROP TABLE usuarios_perfis' => 'AUTORIDADE_INDISPONIVEL',
        ] as $sql => $esperado) {
            $this->montar($motor, '1');
            $this->sql($sql);
            $antes = $this->bytes();
            self::assertSame([$esperado, $esperado], $this->passos([['decidir', 10, ['4']], ['gravar', 10, ['4'], []]]), $sql);
            self::assertSame($antes, $this->bytes(), $sql);
        }
    }

    #[DataProvider('motores')]
    public function testGravacaoLegitimaVersaoObsoletaEUltimoPublicador(string $motor): void
    {
        $this->montar($motor, '1');
        $antes = $this->bytes();
        [$versao] = $this->passos([['versao']]);
        self::assertSame(['FORMULARIO_OBSOLETO', 'FORMULARIO_OBSOLETO', 'ULTIMO_PUBLICADOR'], $this->passos([
            ['gravar', 10, ['4'], [], ''], ['gravar', 10, ['4'], [], str_repeat('0', 64)], ['gravar', 10, ['6'], ['1']],
        ]));
        self::assertSame($antes, $this->bytes());
        self::assertSame(['OK', 'FORMULARIO_OBSOLETO'], $this->passos([['gravar', 10, ['4'], [], $versao], ['gravar', 10, [], ['4'], $versao]]));
        $env = $this->valores();
        self::assertSame(['1,4', '4:57', 'Mudou', 'intacto # e $x'], [$env['AUTH_API_ALLOWED_PROFILES'], $env['AUTH_API_PROFILES_PAT_CUTOFF'], $env['SITE_NAME'], $env['OUTRA']]);
        // A própria saída é permitida enquanto sobra outro publicador; depois dela, ele já não decide.
        self::assertSame(['OK', 'NAO_PUBLICADOR'], $this->passos([['gravar', 10, [], ['1']], ['decidir', 10, ['5']]]));
        self::assertSame('4', $this->valores()['AUTH_API_ALLOWED_PROFILES']);
    }

    #[DataProvider('motores')]
    public function testEfetivosIgnoramInativosEquipeEIdsSemConta(string $motor): void
    {
        $this->montar($motor, '1,3,5,6,99');
        self::assertSame([[10, 11], [10, 11, 13]], $this->ordenar($this->passos([['administradores'], ['publicadores']])));
        self::assertSame([['1' => '', '3' => '', '5' => 'nao-administrativo', '6' => 'inativo', '99' => 'inexistente']], $this->passos([['inventario']]));
        $this->sql("UPDATE usuarios SET status='I' WHERE id_usuarios=13");
        $this->sql("UPDATE usuarios_perfis SET status='I' WHERE id_usuarios_perfis=1");
        self::assertSame([[11], [11]], $this->passos([['administradores'], ['publicadores']]));
        $this->env('1');
        self::assertSame(['1' => 'inativo', '3' => 'administrativo-fora'], $this->passos([['inventario']])[0]);
        // Operação ainda não semeada: os administradores continuam reconhecidos pelos módulos.
        $this->sql('DELETE FROM modulos_operacoes');
        self::assertSame([[11]], $this->passos([['administradores']]));
    }

    #[DataProvider('motores')]
    public function testUltimoAdministradorEUltimoPublicadorSaoPreservadosSemEscritaParcial(string $motor): void
    {
        $this->montar($motor, '1');
        $inativar = static fn(int $id) => "UPDATE usuarios SET status='I' WHERE id_usuarios=$id";
        self::assertSame(['ULTIMO_PUBLICADOR', 'OK', 'ULTIMO_ADMINISTRADOR', 'ESCRITA', 'AUTORIDADE_INDISPONIVEL'], $this->passos([
            ['mudar', $inativar(10)], ['mudar', $inativar(11)], ['mudar', "UPDATE usuarios_perfis SET status='I' WHERE id='administradores'"],
            ['mudar', 'UPDATE inexistente SET x=1'], ['explodir', "UPDATE usuarios SET status='I' WHERE id_usuarios=12"],
        ]));
        self::assertSame(['A', 'I', 'A'], [$this->situacao(10), $this->situacao(11), $this->situacao(12)]);
        // Aninhada: uma transação só; a recusa desfaz as duas escritas.
        self::assertSame(['ULTIMO_ADMINISTRADOR'], $this->passos([['aninhar', $inativar(12), $inativar(10)]]));
        self::assertSame(['A', 'A'], [$this->situacao(10), $this->situacao(12)]);
        // Quem já estava sem publicador não fica travado.
        $this->env('99');
        self::assertSame(['OK'], $this->passos([['mudar', $inativar(12)]]));
    }

    #[DataProvider('motores')]
    public function testTransacaoAlheiaNaoEConfirmada(string $motor): void
    {
        $this->montar($motor, '1');
        [$code] = $this->passos([['transacao-alheia', "UPDATE usuarios SET status='I' WHERE id_usuarios=13", "UPDATE usuarios SET status='I' WHERE id_usuarios=12"]]);
        self::assertContains($code, ['AUTORIDADE_INDISPONIVEL', 'AUTORIDADE_OCUPADA']);
        self::assertSame(['A', 'A'], [$this->situacao(12), $this->situacao(13)]);
    }

    /** P2/P3 do BATCH-401: cada pedido é válido sozinho; juntos deixariam a API sem ninguém. */
    #[DataProvider('motores')]
    public function testDoisProcessosNaoRetiramOsDoisUltimos(string $motor): void
    {
        for ($rodada = 0; $rodada < 4; $rodada++) {
            // Duas telas abertas na mesma versão, cada uma retirando um perfil.
            $this->montar($motor, '1,3');
            [$versao] = $this->passos([['versao']]);
            $codigos = $this->juntos([['gravar', 10, [], ['1'], $versao, 200000]], [['gravar', 11, [], ['3'], $versao, 200000]]);
            self::assertSame(['FORMULARIO_OBSOLETO', 'OK'], $codigos);
            self::assertContains($this->valores()['AUTH_API_ALLOWED_PROFILES'], ['1', '3']);

            // A tela retira um perfil enquanto outra conta inativa o usuário do que sobraria.
            $this->montar($motor, '1,3');
            $codigos = $this->juntos([['gravar', 10, [], ['1'], null, 200000]], [['mudar', "UPDATE usuarios SET status='I' WHERE id_usuarios=11", 200000]]);
            self::assertContains($codigos, [['OK', 'ULTIMO_PUBLICADOR']]);
            self::assertNotSame([], $this->passos([['publicadores']])[0]);

            // Dois administradores inativados ao mesmo tempo.
            $this->montar($motor, '5');
            $codigos = $this->juntos([['mudar', "UPDATE usuarios SET status='I' WHERE id_usuarios=10", 200000]], [['mudar', "UPDATE usuarios SET status='I' WHERE id_usuarios=11", 200000]]);
            self::assertSame(['OK', 'ULTIMO_ADMINISTRADOR'], $codigos);
            self::assertCount(1, $this->passos([['administradores']])[0]);
        }
    }

    #[DataProvider('motores')]
    public function testItensSensiveisEConcessaoAcimaDaAutoridade(string $motor): void
    {
        $this->montar($motor, '1');
        [$admin, $editor, $membro, $livre, $acima, $sensivel, $comum] = $this->passos([
            ['sensiveis', 10], ['sensiveis', 13], ['sensiveis', 15],
            ['acima', 10, ['usuarios', 'admin-paginas'], ['gerenciar-publicacao-api']],
            ['acima', 13, ['usuarios', 'admin-paginas'], ['gerenciar-publicacao-api', 'permissao-comum']],
            ['sensivel', 'usuarios-perfis', 'qualquer', 'admin-environment'], ['sensivel', 'admin-paginas', 'permissao-comum', 'admin-paginas'],
        ]);
        sort($admin['modulos']);
        self::assertSame([['admin-environment', 'usuarios', 'usuarios-perfis'], ['gerenciar-publicacao-api']], [$admin['modulos'], $admin['operacoes']]);
        self::assertSame(['modulos' => [], 'operacoes' => []], $editor);
        self::assertSame($editor, $membro);
        self::assertSame([], $livre);
        self::assertSame(['usuarios', 'gerenciar-publicacao-api'], $acima);
        self::assertSame([[true, true], [false, false]], [$sensivel, $comum]);
    }

    public function testFiltrosSubstituemADecisaoMasNaoLiberamAutoconcessao(): void
    {
        $this->montar('sqlite', '1');
        $passos = [['decidir', 11, ['4']], ['decidir', 11, ['3']], ['decidir', 10, ['4']], ['sensivel', 'host-manager', 'x'], ['sensivel', 'usuarios', 'x']];
        self::assertSame(['OK', 'AUTOCONCESSAO', 'OK', [true, false], [false, false]], $this->passos($passos,
            ['publicacao.decidir' => ['ok' => true, 'code' => 'OK'], 'itens-sensiveis' => ['modulos' => ['host-manager'], 'operacoes' => []]]));
        // Retorno inválido: decisão recusa e lista volta à do Core.
        foreach ([null, true, ['ok' => 1, 'code' => 'OK'], ['ok' => true]] as $invalido) {
            self::assertSame(['FORBIDDEN', 'FORBIDDEN', 'FORBIDDEN', [false, false], [true, false]], $this->passos($passos,
                ['publicacao.decidir' => $invalido, 'itens-sensiveis' => ['modulos' => [1]]]), json_encode($invalido));
        }
    }
}
