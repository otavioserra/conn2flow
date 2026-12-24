<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/Fixtures/AutoridadeBancoIsolado.php';

/** REQ-405 / BATCH-415: mudança de contas, perfis e equipe sob a trava, com banco real e processos separados. */
final class AutoridadeContasReq405IntegracaoTest extends TestCase
{
    use AutoridadeBancoIsolado;

    #[DataProvider('motores')]
    public function testContaPrivilegiadaSoMudaPorQuemTemOMesmoAlcance(string $motor): void
    {
        $this->montar($motor, '1');
        $this->atendimento();
        $nada = "UPDATE usuarios SET nome='tomada' WHERE id_usuarios=";
        foreach (['credencial', 'situacao', 'perfil'] as $campo) {
            self::assertSame(['NAO_PUBLICADOR', 'TERCEIRO_PRIVILEGIADO', 'TERCEIRO_PRIVILEGIADO', 'OK', 'FORBIDDEN', 'FORBIDDEN'], $this->passos([
                ['conta', 11, 10, ['credencial'], $nada . 10], // administra, mas a conta publica
                ['conta', 13, 11, [$campo], $nada . 11],
                ['conta', 13, 14, [$campo], $nada . 14],       // inativa, com perfil que administra e publica
                ['conta', 13, 12, [$campo], $nada . 12],
                ['conta', 12, 13, [$campo], $nada . 13],       // sem o módulo
                ['conta', 15, 12, [$campo], $nada . 12],       // membro de equipe
            ]), $campo);
        }
        self::assertSame(['b', 'e'], [$this->valor('SELECT nome FROM usuarios WHERE id_usuarios=11'), $this->valor('SELECT nome FROM usuarios WHERE id_usuarios=14')]);
        // Cadastro comum e dados próprios.
        self::assertSame(['OK', 'OK', 'REGISTRO_INEXISTENTE'], $this->passos([
            ['conta', 13, 11, [], $nada . 11], ['conta', 13, 13, ['credencial'], $nada . 13], ['conta', 13, 99, [], $nada . 99],
        ]));
    }

    #[DataProvider('motores')]
    public function testConcessaoAcimaEPublicacaoSaoDesfeitas(string $motor): void
    {
        $this->montar($motor, '1');
        $this->atendimento();
        $mover = static fn(int $conta, int $perfil) => "UPDATE usuarios SET id_usuarios_perfis=$perfil WHERE id_usuarios=$conta";
        $criar = static fn(int $perfil) => "INSERT INTO usuarios (id_usuarios, id_usuarios_perfis, nome, status) VALUES (20, $perfil, 'nova', 'A')";
        $modulo = "INSERT INTO usuarios_perfis_modulos (perfil, modulo) VALUES ('%s', 'admin-environment')";
        $antes = $this->retrato();
        self::assertSame(['CONCESSAO_ACIMA', 'CONCESSAO_ACIMA', 'CONCESSAO_ACIMA', 'NAO_PUBLICADOR', 'NAO_PUBLICADOR', 'NAO_PUBLICADOR',
            'CONCESSAO_ACIMA', 'CONCESSAO_ACIMA', 'CONCESSAO_ACIMA', 'TERCEIRO_PRIVILEGIADO', 'ESCRITA'], $this->passos([
            ['conta', 13, 12, ['perfil'], $mover(12, 3)],
            ['conta', 13, 13, ['perfil'], $mover(13, 3)],
            ['conta', 13, 0, ['credencial', 'perfil', 'situacao'], $criar(3), 20],
            ['conta', 11, 12, ['perfil'], $mover(12, 1)],
            ['conta', 11, 11, ['perfil'], $mover(11, 1)],
            ['conta', 11, 0, ['credencial', 'perfil', 'situacao'], $criar(1), 20],
            ['perfil', 13, 'editores', sprintf($modulo, 'editores')],
            ['perfil', 13, 'consumidores', sprintf($modulo, 'consumidores')],
            ['perfil', 13, '', sprintf($modulo, 'intermediario'), 'intermediario'],
            ['perfil', 13, 'administradores', "UPDATE usuarios_perfis SET nome='x' WHERE id='administradores'"],
            ['conta', 13, 12, ['perfil'], 'UPDATE inexistente SET x=1'],
        ]));
        self::assertSame($antes, $this->retrato());
        self::assertSame(['OK', 'OK'], $this->passos([['conta', 10, 12, ['perfil'], $mover(12, 1)], ['conta', 11, 13, ['perfil'], $mover(13, 3)]]));
    }

    /** Perfil inativo que publica: reativá-lo devolve a publicação às contas dele. */
    #[DataProvider('motores')]
    public function testReativarPerfilQuePublicaExigePublicar(string $motor): void
    {
        $this->montar($motor, '1,6');
        $ativar = "UPDATE usuarios_perfis SET status='A' WHERE id='antigo'";
        self::assertSame(['NAO_PUBLICADOR', 'OK'], $this->passos([['perfil', 11, 'antigo', $ativar], ['perfil', 10, 'antigo', $ativar]]));
    }

    /** Cada pedido é válido sozinho; juntos deixariam a instalação sem ninguém. */
    #[DataProvider('motores')]
    public function testDoisProcessosNaoRetiramOsDoisUltimos(string $motor): void
    {
        $inativar = static fn(int $id) => "UPDATE usuarios SET status='I' WHERE id_usuarios=$id";
        for ($rodada = 0; $rodada < 4; $rodada++) {
            // Administradores: cada um inativa o outro. Quem perdeu o acesso antes de decidir já não decide.
            $this->montar($motor, '5');
            self::assertSame(['FORBIDDEN', 'OK'], $this->juntos([['conta', 10, 11, ['situacao'], $inativar(11), null, 200000]], [['conta', 11, 10, ['situacao'], $inativar(10), null, 200000]]));
            // Cada um inativa a si mesmo.
            $this->montar($motor, '5');
            self::assertSame(['OK', 'ULTIMO_ADMINISTRADOR'], $this->juntos([['conta', 10, 10, ['situacao'], $inativar(10), null, 200000]], [['conta', 11, 11, ['situacao'], $inativar(11), null, 200000]]));
            self::assertCount(1, $this->passos([['administradores']])[0]);
            // Publicadores: um troca o próprio perfil enquanto o outro sai da equipe do titular.
            $this->montar($motor, '1,7');
            self::assertSame(['OK', 'ULTIMO_PUBLICADOR'], $this->juntos([['conta', 10, 10, ['perfil'], 'UPDATE usuarios SET id_usuarios_perfis=3 WHERE id_usuarios=10', null, 200000]], [['equipe', 10, $inativar(15), 200000]]));
            self::assertCount(1, $this->passos([['publicadores']])[0]);
            // A conta sai do perfil enquanto o perfil da outra é desativado.
            $this->montar($motor, '5');
            $this->sql("UPDATE usuarios_perfis SET id='direcao' WHERE id_usuarios_perfis=1");
            $this->sql("INSERT INTO usuarios_perfis_modulos (perfil, modulo) SELECT 'direcao', modulo FROM usuarios_perfis_modulos WHERE perfil='administradores'");
            $this->sql("INSERT INTO usuarios_perfis_modulos_operacoes (perfil, operacao) VALUES ('direcao', 'gerenciar-publicacao-api')");
            self::assertSame(['OK', 'ULTIMO_ADMINISTRADOR'], $this->juntos([['conta', 11, 11, ['situacao'], $inativar(11), null, 200000]], [['perfil', 10, 'direcao', "UPDATE usuarios_perfis SET status='I' WHERE id='direcao'", null, 200000]]));
            self::assertCount(1, $this->passos([['administradores']])[0]);
        }
    }

    #[DataProvider('motores')]
    public function testInstalacaoSemPublicadorContinuaAdministravel(string $motor): void
    {
        $this->montar($motor, '99');
        self::assertSame(['OK', 'OK', 'OK'], $this->passos([
            ['conta', 10, 12, ['situacao'], "UPDATE usuarios SET status='I' WHERE id_usuarios=12"],
            ['conta', 10, 11, ['perfil'], 'UPDATE usuarios SET id_usuarios_perfis=4 WHERE id_usuarios=11'],
            ['perfil', 10, 'editores', "UPDATE usuarios_perfis SET nome='Autores' WHERE id='editores'"],
        ]));
    }

    /**
     * Enquanto um pedido espera a trava, outro processo renomeia e o identificador textual passa a ser de outra conta. A
     * escrita é da conta conferida: nunca cai na privilegiada.
     */
    #[DataProvider('motores')]
    public function testRenomeacaoNoMeioNaoDesviaAEscritaDaConta(string $motor): void
    {
        $formulario = ['nome' => 'Conta Doze', 'nome_conta' => 'Conta Doze', '_gestor-nao-alterar-id' => '1',
            'usuario' => 'u12', 'email' => 'u12@example.invalid', 'usuario-perfil' => '4'];
        foreach (['status' => ['status' => 'I'], 'excluir' => [], 'editar' => $formulario + ['senha' => 'OutraSenha405!', 'senha-atualizar' => '1']] as $opcao => $campos) {
            $this->montar($motor, '99');
            $this->atendimento();
            $this->trocar('usuarios', 'c12', 'c11', ['tela', 'usuarios', $opcao, 13, 'c12', $campos]);
            self::assertSame(['A', 'x'], [$this->situacao(11), $this->valor('SELECT senha FROM usuarios WHERE id_usuarios=11')], $opcao);
            self::assertSame(['A', 'x'], [$this->situacao(12), $this->valor('SELECT senha FROM usuarios WHERE id_usuarios=12')], $opcao);
            self::assertSame('0', $this->valor('SELECT COUNT(*) FROM historico'), $opcao);
            // Sem a troca, o mesmo pedido grava.
            $this->passos([['tela', 'usuarios', $opcao, 13, 'fora', $campos]]);
            self::assertNotSame(['A', 'x'], [$this->situacao(12), $this->valor('SELECT senha FROM usuarios WHERE id_usuarios=12')], $opcao);
            self::assertNotSame('0', $this->valor('SELECT COUNT(*) FROM historico WHERE id=12'), $opcao);
        }
    }

    #[DataProvider('motores')]
    public function testRenomeacaoNoMeioNaoDesviaAEscritaDoPerfil(string $motor): void
    {
        foreach (['status', 'excluir'] as $opcao) {
            $this->montar($motor, '99');
            $this->trocar('usuarios_perfis', 'consumidores', 'editores', ['tela', 'usuarios-perfis', $opcao, 10, 'consumidores', ['status' => 'I']]);
            self::assertSame('0', $this->valor("SELECT COUNT(*) FROM usuarios_perfis WHERE id_usuarios_perfis IN (2, 4, 5) AND status!='A'"), $opcao);
            $this->passos([['tela', 'usuarios-perfis', $opcao, 10, 'fora', ['status' => 'I']]]);
            self::assertNotSame('A', $this->valor('SELECT status FROM usuarios_perfis WHERE id_usuarios_perfis=4'), $opcao);
            self::assertSame('A', $this->valor('SELECT status FROM usuarios_perfis WHERE id_usuarios_perfis=5'), $opcao);
        }
    }

    /** Perfil renomeado antes de a operação de publicação existir, ou módulo Ambiente desativado. */
    #[DataProvider('motores')]
    public function testContinuidadeDaAdministracaoSemADefinicaoCompleta(string $motor): void
    {
        foreach (["DELETE FROM usuarios_perfis_modulos_operacoes WHERE operacao='gerenciar-publicacao-api'", "UPDATE modulos SET status='I' WHERE id='admin-environment'"] as $i => $perda) {
            $this->montar($motor, '1');
            $this->sql($perda);
            $inativar = static fn(int $id) => ['conta', 10, $id, ['situacao'], "UPDATE usuarios SET status='I' WHERE id_usuarios=$id"];
            self::assertSame([[10, 11], 'OK', 'OK', 'OK', [10], 'ULTIMO_ADMINISTRADOR', 'ULTIMO_ADMINISTRADOR'], $this->passos([
                ['administradores'],
                ['conta', 10, 11, ['credencial'], "UPDATE usuarios SET senha='nova' WHERE id_usuarios=11"], // mesmo perfil
                ['conta', 10, 0, ['credencial', 'perfil', 'situacao'], "INSERT INTO usuarios (id_usuarios, id_usuarios_perfis, nome, status) VALUES (20, 4, 'nova', 'A')", 20],
                $inativar(11), ['administradores'], $inativar(10),
                ['perfil', 10, 'administradores', "DELETE FROM usuarios_perfis_modulos WHERE perfil='administradores' AND modulo IN ('usuarios', 'usuarios-perfis')"],
            ]), "caso $i");
        }
        // A operação que ninguém tem só volta pelo servidor.
        $this->montar($motor, '1');
        $this->sql("DELETE FROM usuarios_perfis_modulos_operacoes WHERE operacao='gerenciar-publicacao-api'");
        $dar = "INSERT INTO usuarios_perfis_modulos_operacoes (perfil, operacao) VALUES ('administradores', 'gerenciar-publicacao-api')";
        self::assertSame(['OPERACAO_SO_SERVIDOR'], $this->passos([['perfil', 10, 'administradores', $dar]]));
    }

    /** Contas e perfis não bastam para ser administrador enquanto existir um pela definição completa. */
    #[DataProvider('motores')]
    public function testPerfilComumNaoSubstituiOUltimoAdministrador(string $motor): void
    {
        $this->montar($motor, '99');
        $this->atendimento();
        self::assertSame([[10, 11], 'OK', 'ULTIMO_ADMINISTRADOR', 'ULTIMO_ADMINISTRADOR'], $this->passos([
            ['administradores'], ['conta', 10, 11, ['situacao'], "UPDATE usuarios SET status='I' WHERE id_usuarios=11"],
            ['conta', 10, 10, ['situacao'], "UPDATE usuarios SET status='I' WHERE id_usuarios=10"],
            ['perfil', 10, 'administradores', "DELETE FROM usuarios_perfis_modulos WHERE perfil='administradores' AND modulo='admin-environment'"],
        ]));
    }

    /** O administrador desmarca e remarca; quem não é administrador não recolhe o que ficou sem dono. */
    #[DataProvider('motores')]
    public function testItemSensivelSemDonoVoltaPeloAdministrador(string $motor): void
    {
        $this->montar($motor, '99');
        $this->atendimento();
        $this->sql("INSERT INTO modulos (id, language, status) VALUES ('admin-cron', 'pt-br', 'A')");
        $dar = static fn(string $perfil, string $modulo) => "INSERT INTO usuarios_perfis_modulos (perfil, modulo) VALUES ('$perfil', '$modulo')";
        self::assertSame(['CONCESSAO_ACIMA', 'OK', 'CONCESSAO_ACIMA'], $this->passos([
            ['perfil', 13, 'editores', $dar('editores', 'admin-cron')], ['perfil', 10, 'administradores', $dar('administradores', 'admin-cron')],
            ['perfil', 13, 'editores', $dar('editores', 'admin-cron')],
        ]));
        // Com dono que não é o operador, continua acima.
        $this->montar($motor, '99');
        $this->sql("INSERT INTO modulos (id, language, status) VALUES ('admin-cron', 'pt-br', 'A')");
        $this->sql($dar('editores', 'admin-cron'));
        self::assertSame(['TERCEIRO_PRIVILEGIADO', 'CONCESSAO_ACIMA'], $this->passos([
            ['conta', 10, 13, ['credencial'], "UPDATE usuarios SET senha='nova' WHERE id_usuarios=13"], ['perfil', 10, 'administradores', $dar('administradores', 'admin-cron')],
        ]));
    }

    /** A semente cita módulos que a instalação não tem; eles não separam dois perfis iguais. */
    #[DataProvider('motores')]
    public function testModuloQueNaoExisteNaoConta(string $motor): void
    {
        $this->montar($motor, '99');
        $this->sql("INSERT INTO usuarios_perfis_modulos (perfil, modulo) SELECT 'editores', modulo FROM usuarios_perfis_modulos WHERE perfil='administradores' AND modulo!='admin-paginas'");
        $this->sql("INSERT INTO usuarios_perfis_modulos_operacoes (perfil, operacao) VALUES ('editores', 'gerenciar-publicacao-api')");
        $this->sql("INSERT INTO usuarios_perfis_modulos (perfil, modulo) VALUES ('administradores', 'admin-hosts')");
        self::assertSame(['OK'], $this->passos([['conta', 13, 11, ['credencial'], "UPDATE usuarios SET senha='nova' WHERE id_usuarios=11"]]));
    }

    /**
     * Ninguém atende à definição completa. Operador comum não vira administrador por isso: nem recolhe item sem dono, nem
     * substitui o administrador que sai.
     */
    #[DataProvider('motores')]
    public function testOperadorComumNaoGanhaNadaNaContinuidade(string $motor): void
    {
        $dar = static fn(string $perfil, string $modulo) => "INSERT INTO usuarios_perfis_modulos (perfil, modulo) VALUES ('$perfil', '$modulo')";
        $sair = static fn(int $id) => ['conta', $id, $id, ['situacao'], "UPDATE usuarios SET status='I' WHERE id_usuarios=$id"];
        foreach (["DELETE FROM usuarios_perfis_modulos_operacoes WHERE operacao='gerenciar-publicacao-api'", "UPDATE modulos SET status='I' WHERE id='admin-environment'"] as $i => $perda) {
            $this->montar($motor, '99');
            $this->atendimento();
            $this->sql($perda);
            $this->sql("INSERT INTO modulos (id, language, status) VALUES ('admin-cron', 'pt-br', 'A')");
            self::assertSame([[10, 11], 'CONCESSAO_ACIMA', 'OK', [10], 'ULTIMO_ADMINISTRADOR', 'ULTIMO_ADMINISTRADOR', 'OK'], $this->passos([
                ['administradores'], ['perfil', 13, 'editores', $dar('editores', 'admin-cron')], $sair(11), ['administradores'], $sair(10),
                ['perfil', 10, 'administradores', "UPDATE usuarios_perfis SET status='I' WHERE id='administradores'"],
                ['perfil', 10, 'administradores', $dar('administradores', 'admin-cron')],
            ]), "caso $i");
        }
        // Administradores com conjuntos diferentes: um pode sair, os dois não; e nenhum recolhe o que o outro não tem.
        $this->montar($motor, '99');
        $this->atendimento();
        $this->sql("INSERT INTO modulos (id, language, status) VALUES ('admin-cron', 'pt-br', 'A'), ('admin-ia', 'pt-br', 'A')");
        $this->sql("DELETE FROM usuarios_perfis_modulos WHERE modulo='admin-environment'");
        $this->sql($dar('administradores', 'variables'));
        $this->sql($dar('editores', 'admin-cron'));
        $this->sql("UPDATE usuarios SET status='I' WHERE id_usuarios=11");
        self::assertSame([[10, 13], 'CONCESSAO_ACIMA', 'CONCESSAO_ACIMA', 'OK', 'ULTIMO_ADMINISTRADOR'], $this->passos([
            ['administradores'], ['perfil', 10, 'administradores', $dar('administradores', 'admin-ia')], ['perfil', 13, 'editores', $dar('editores', 'admin-ia')], $sair(13), $sair(10),
        ]));
    }

    /** Diminuir o que está em uso para depois cobrir tudo: cada etapa exige a autoridade que faltava. */
    #[DataProvider('motores')]
    public function testOperadorComumNaoReduzOQueEstaEmUso(string $motor): void
    {
        $dar = "INSERT INTO usuarios_perfis_modulos (perfil, modulo) VALUES ('editores', 'admin-cron')";
        $this->montar($motor, '99');
        $this->atendimento();
        $this->sql("INSERT INTO modulos (id, language, status) VALUES ('admin-cron', 'pt-br', 'A')");
        $terceiro = 'TERCEIRO_PRIVILEGIADO';
        self::assertSame([$terceiro, $terceiro, $terceiro, $terceiro, $terceiro, $terceiro, 'CONCESSAO_ACIMA'], $this->passos([
            ['conta', 13, 10, ['situacao'], "UPDATE usuarios SET status='I' WHERE id_usuarios=10"],
            ['conta', 13, 10, ['situacao'], "UPDATE usuarios SET status='D' WHERE id_usuarios=10"],
            ['conta', 13, 10, ['perfil'], 'UPDATE usuarios SET id_usuarios_perfis=4 WHERE id_usuarios=10'],
            ['perfil', 13, 'administradores', "UPDATE usuarios_perfis SET status='I' WHERE id='administradores'"],
            ['perfil', 13, 'administradores', "UPDATE usuarios_perfis SET id='outro' WHERE id='administradores'", 'outro'],
            ['perfil', 13, 'administradores', "DELETE FROM usuarios_perfis_modulos WHERE perfil='administradores'"],
            ['perfil', 13, 'editores', $dar],
        ]));
        // Quem tem a tela de módulos pode pausar ou renomear um módulo. A concessão continua contando.
        foreach (["UPDATE modulos SET status='I' WHERE id='admin-environment'", "UPDATE modulos SET id='x' WHERE id='admin-environment'"] as $sql) {
            $this->sql($sql);
            self::assertSame(['CONCESSAO_ACIMA', $terceiro, $terceiro], $this->passos([['perfil', 13, 'editores', $dar],
                ['conta', 13, 10, ['credencial'], "UPDATE usuarios SET senha='nova' WHERE id_usuarios=10"],
                ['conta', 13, 10, ['situacao'], "UPDATE usuarios SET status='I' WHERE id_usuarios=10"]]), $sql);
        }
    }

    /** Tornar sensível o que só o operador comum tem o deixaria fora do alcance do administrador. */
    #[DataProvider('motores')]
    public function testItemSensivelNovoSoNascePorQuemTemTodos(string $motor): void
    {
        $this->montar($motor, '99');
        $this->atendimento();
        $operacao = static fn(string $id, string $modulo) => "INSERT INTO modulos_operacoes (id, modulo_id, language, status) VALUES ('$id', '$modulo', 'pt-br', 'A')";
        $catalogo = static fn(int $conta, string $tipo, string $id, string $sql, bool $define = true) => ['catalogo', $conta, $tipo, $id, $sql, $define];
        $this->sql($operacao('parada', 'admin-environment'));
        $this->sql("UPDATE modulos_operacoes SET status='I' WHERE id='parada'");
        $casos = [
            ['operacoes', 'chave', $operacao('chave', 'admin-environment'), false],
            ['operacoes', 'permissao-comum', "UPDATE modulos_operacoes SET modulo_id='admin-environment' WHERE id='permissao-comum'"],
            ['operacoes', 'permissao-comum', "UPDATE modulos_operacoes SET id='gerenciar-segredos-ambiente' WHERE id='permissao-comum'"],
            ['operacoes', 'parada', "UPDATE modulos_operacoes SET status='A' WHERE id='parada'", false],
            ['modulos', 'admin-cron', "INSERT INTO modulos (id, language, status) VALUES ('admin-cron', 'pt-br', 'A')", false],
            ['modulos', 'admin-paginas', "UPDATE modulos SET id='admin-cron' WHERE id='admin-paginas'"],
        ];
        self::assertSame(array_fill(0, 6, 'CATALOGO_SENSIVEL'), $this->passos(array_map(static fn(array $c) => $catalogo(13, ...$c), $casos)));
        // Item comum e campo que não define permissão continuam livres; o administrador cria e concede a si.
        $dar = "INSERT INTO usuarios_perfis_modulos_operacoes (perfil, operacao) VALUES ('administradores', 'chave')";
        self::assertSame(['OK', 'OK', 'OK', 'OK', 'OK', 'CATALOGO_PROTEGIDO'], $this->passos([
            $catalogo(13, 'operacoes', 'comum', $operacao('comum', 'admin-paginas'), false),
            $catalogo(13, 'modulos', 'admin-environment', "UPDATE modulos SET status='A' WHERE id='admin-environment'", false),
            $catalogo(10, 'operacoes', 'chave', $operacao('chave', 'admin-environment'), false), ['perfil', 10, 'administradores', $dar],
            $catalogo(10, 'operacoes', 'chave', "UPDATE modulos_operacoes SET modulo_id='admin-paginas' WHERE id='chave'"),
            $catalogo(13, 'operacoes', 'chave', "UPDATE modulos_operacoes SET modulo_id='admin-environment' WHERE id='chave'"),
        ]));
        // Item sensível pelo filtro do projeto, que passa a citar um módulo criado agora.
        $filtro = ['itens-sensiveis' => ['modulos' => ['usuarios', 'usuarios-perfis', 'admin-environment', 'plug-x'], 'operacoes' => []]];
        self::assertSame(['CATALOGO_SENSIVEL', 'OK'], $this->passos(array_map(static fn(int $c) => $catalogo($c, 'modulos', 'plug-x', "INSERT INTO modulos (id, language, status) VALUES ('plug-x', 'pt-br', 'A')", false), [13, 10]), $filtro));
    }

    /** Instalação antiga: o perfil comum tem um item sensível que o administrador não tem. */
    #[DataProvider('motores')]
    public function testAdministradorRetiraItemSensivelDePerfilComum(string $motor): void
    {
        $this->montar($motor, '99');
        $this->atendimento();
        $this->sql("INSERT INTO modulos_operacoes (id, modulo_id, language, status) VALUES ('chave', 'admin-environment', 'pt-br', 'A')");
        $this->sql("INSERT INTO usuarios_perfis_modulos_operacoes (perfil, operacao) VALUES ('editores', 'chave')");
        $retirar = static fn(string $perfil) => "DELETE FROM usuarios_perfis_modulos_operacoes WHERE perfil='$perfil' AND operacao='chave'";
        $senha = ['conta', 10, 13, ['credencial'], "UPDATE usuarios SET senha='nova' WHERE id_usuarios=13"];
        $terceiro = 'TERCEIRO_PRIVILEGIADO';
        self::assertSame([$terceiro, $terceiro, $terceiro, 'OK', 'OK'], $this->passos([
            $senha, ['perfil', 10, 'editores', "UPDATE usuarios_perfis SET nome='Outro' WHERE id='editores'"],
            ['perfil', 13, 'administradores', "DELETE FROM usuarios_perfis_modulos WHERE perfil='administradores'"],
            ['perfil', 10, 'editores', $retirar('editores')], $senha,
        ]));
        $this->sql("INSERT INTO usuarios_perfis_modulos_operacoes (perfil, operacao) VALUES ('consumidores', 'chave')");
        self::assertSame([$terceiro, 'OK'], $this->passos([['perfil', 13, 'consumidores', $retirar('consumidores')], ['perfil', 10, 'consumidores', $retirar('consumidores')]]));
        // Quem tem tudo, menos um item do administrador, não o retira dele; nem quem não tem o conjunto do Core.
        $this->sql("INSERT INTO usuarios_perfis_modulos_operacoes (perfil, operacao) VALUES ('administradores', 'chave')");
        $tirar = ['perfil', 13, 'administradores', $retirar('administradores')];
        self::assertSame([$terceiro], $this->passos([$tirar]));
        $this->sql("INSERT INTO usuarios_perfis_modulos (perfil, modulo) VALUES ('editores', 'admin-environment')");
        $this->sql("INSERT INTO usuarios_perfis_modulos_operacoes (perfil, operacao) VALUES ('editores', 'gerenciar-publicacao-api')");
        self::assertSame([$terceiro], $this->passos([$tirar]));
    }

    /** O projeto acrescenta um item pelo filtro: ele conta sempre, sem cadastro nem pasta. */
    #[DataProvider('motores')]
    public function testModuloAcrescentadoPeloProjetoContaSempre(string $motor): void
    {
        $this->montar($motor, '99');
        $this->atendimento();
        $this->sql("INSERT INTO usuarios_perfis_modulos (perfil, modulo) SELECT 'editores', 'admin-environment'");
        $this->sql("INSERT INTO usuarios_perfis_modulos_operacoes (perfil, operacao) VALUES ('editores', 'gerenciar-publicacao-api')");
        $tomar = [['conta', 13, 11, ['credencial'], "UPDATE usuarios SET senha='nova' WHERE id_usuarios=11"]];
        $this->sql("INSERT INTO usuarios_perfis_modulos (perfil, modulo) VALUES ('administradores', 'plug-x')");
        self::assertSame(['TERCEIRO_PRIVILEGIADO'], $this->passos($tomar, ['itens-sensiveis' => ['modulos' => ['usuarios', 'usuarios-perfis', 'admin-environment', 'plug-x'], 'operacoes' => []]]));
        self::assertSame(['OK'], $this->passos($tomar));
    }

    /** Com a tela de perfis pausada ninguém administra pela definição completa, e o último ainda não pode sair. */
    #[DataProvider('motores')]
    public function testModuloPerfisPausadoNaoLiberaOUltimoAdministrador(string $motor): void
    {
        $this->montar($motor, '99');
        $this->atendimento();
        $this->sql("UPDATE modulos SET status='I' WHERE id='usuarios-perfis'");
        $sair = static fn(int $id) => ['conta', $id, $id, ['situacao'], "UPDATE usuarios SET status='I' WHERE id_usuarios=$id"];
        self::assertSame([[10, 11], 'OK', 'ULTIMO_ADMINISTRADOR'], $this->passos([['administradores'], $sair(11), $sair(10)]));
    }

    /** Mover a conta para um perfil que publica não dá a publicação às chaves que ela já tinha. */
    #[DataProvider('motores')]
    public function testMoverContaNaoAmpliaPatAntigo(string $motor): void
    {
        $this->montar($motor, '1,3');
        $mover = static fn(int $conta, int $perfil) => ['conta', 10, $conta, ['perfil'], "UPDATE usuarios SET id_usuarios_perfis=$perfil WHERE id_usuarios=$conta"];
        self::assertSame(['OK', 'OK'], $this->passos([$mover(13, 3), $mover(12, 5)]));
        self::assertArrayNotHasKey('AUTH_API_PROFILES_PAT_CUTOFF', $this->valores()); // sem PAT, ou sem publicação
        self::assertSame(['OK'], $this->passos([$mover(12, 3)]));
        self::assertSame('u12:57', $this->valores()['AUTH_API_PROFILES_PAT_CUTOFF']);
        // Entre perfis que publicam, o que já valia continua; o limite do perfil anterior acompanha a conta.
        $this->sql('INSERT INTO usuarios_api_tokens (id_usuarios_api_tokens, id_usuarios) VALUES (60, 12), (61, 11)');
        self::assertSame(['OK', 'OK'], $this->passos([$mover(12, 1), $mover(11, 1)]));
        self::assertSame('u12:57', $this->valores()['AUTH_API_PROFILES_PAT_CUTOFF']);
        file_put_contents($this->pasta . '/.env', str_replace('u12:57', '1:58', $this->bytes()));
        self::assertSame(['OK'], $this->passos([$mover(11, 3)]));
        self::assertSame('1:58,u11:58', $this->valores()['AUTH_API_PROFILES_PAT_CUTOFF']);
        // O mesmo pela equipe do titular.
        $this->sql("INSERT INTO usuarios_perfis (id_usuarios_perfis, id, nome, language, status, id_usuarios_dono) VALUES (8, 'equipe-2', 'Dois', 'pt-br', 'A', 10)");
        $this->sql('INSERT INTO usuarios_api_tokens (id_usuarios_api_tokens, id_usuarios) VALUES (62, 15)');
        file_put_contents($this->pasta . '/.env', str_replace(['1:58,u11:58', '"1,3"'], ['1:58', '"1,3,8"'], $this->bytes()));
        self::assertSame([true], $this->passos([['equipe-perfil', 10, 15, 8]]));
        self::assertSame('1:58,u15:62', $this->valores()['AUTH_API_PROFILES_PAT_CUTOFF']);
        // Limite ilegível: não muda nada.
        file_put_contents($this->pasta . '/.env', str_replace('1:58,u15:62', 'lixo', $this->bytes()));
        $this->sql('UPDATE usuarios SET id_usuarios_perfis=4 WHERE id_usuarios=12');
        self::assertSame(['AUTORIDADE_INDISPONIVEL'], $this->passos([$mover(12, 3)]));
        self::assertSame('4', $this->valor('SELECT id_usuarios_perfis FROM usuarios WHERE id_usuarios=12'));
    }

    public function testFiltroEndureceOuLiberaTerceirosMasNaoElevacaoPropria(): void
    {
        $this->montar('sqlite', '5');
        $this->atendimento();
        $perfil = static fn(int $conta) => ['conta', 13, $conta, ['perfil'], "UPDATE usuarios SET id_usuarios_perfis=3 WHERE id_usuarios=$conta"];
        self::assertSame(['CONCESSAO_ACIMA', 'CONCESSAO_ACIMA', 'OK', 'OK'], $this->passos([$perfil(13), ['perfil', 13, 'editores', "INSERT INTO usuarios_perfis_modulos (perfil, modulo) VALUES ('editores', 'admin-environment')"],
            $perfil(12), ['conta', 13, 11, ['situacao'], "UPDATE usuarios SET status='I' WHERE id_usuarios=11"]], ['mudanca.decidir' => ['ok' => true, 'code' => 'OK']]));
        $this->montar('sqlite', '1');
        $comum = ['conta', 10, 12, ['situacao'], "UPDATE usuarios SET status='I' WHERE id_usuarios=12"];
        self::assertSame(['SEGUNDA_APROVACAO'], $this->passos([$comum], ['mudanca.decidir' => ['ok' => false, 'code' => 'SEGUNDA_APROVACAO']]));
        foreach ([null, true, ['ok' => 1, 'code' => 'OK'], ['ok' => true]] as $invalido) self::assertSame(['FORBIDDEN'], $this->passos([$comum], ['mudanca.decidir' => $invalido]));
        self::assertSame('A', $this->situacao(12));
    }

    /** A conta 13 passa a administrar contas e perfis, sem Ambiente nem publicação. */
    private function atendimento(): void
    {
        $this->sql("INSERT INTO usuarios_perfis_modulos (perfil, modulo) VALUES ('editores', 'usuarios'), ('editores', 'usuarios-perfis')");
    }

    /** Outro processo segura a trava, já com `$de` renomeado para `fora` e `$para` para `$de`, enquanto a tela lê e espera. */
    private function trocar(string $tabela, string $de, string $para, array $tela): void
    {
        foreach (['trava-tomada', 'tela-leu'] as $sinal) if (is_file("$this->pasta/$sinal")) unlink("$this->pasta/$sinal");
        $troca = $this->processo([['mudar-durante', "UPDATE $tabela SET id=CASE id WHEN '$de' THEN 'fora' ELSE '$de' END WHERE id IN ('$de', '$para')"]], 0, [], $pipesTroca);
        $pedido = $this->processo([['esperar', 'trava-tomada'], $tela], 0, [], $pipesPedido);
        self::assertSame(['OK'], $this->resposta($troca, $pipesTroca));
        self::assertSame(['FIM'], $this->resposta($pedido, $pipesPedido));
        self::assertSame($de, $this->valor("SELECT id FROM $tabela WHERE id_$tabela=" . ($tabela === 'usuarios' ? 11 : 5)));
    }

    private function retrato(): array
    {
        $tudo = [];
        foreach (array_keys(self::ESQUEMA) as $tabela) {
            $linhas = $this->conexao()->query("SELECT * FROM $tabela");
            $tudo[$tabela] = $linhas instanceof PDOStatement ? $linhas->fetchAll(PDO::FETCH_ASSOC) : $linhas->fetch_all(MYSQLI_ASSOC);
        }

        return $tudo;
    }

    private function valor(string $sql): string
    {
        $linha = $this->conexao()->query($sql);

        return (string)($linha instanceof PDOStatement ? $linha->fetchColumn() : $linha->fetch_row()[0]);
    }
}
