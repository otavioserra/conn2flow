<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/Fixtures/AutoridadeBancoIsolado.php';

/** REQ-413 / BATCH-423: rótulo protegido e conferência de pacote na biblioteca, em SQLite e MariaDB. Operador limitado: 13. */
final class CatalogoAutoridadeReq413BibliotecaTest extends TestCase
{
    use AutoridadeBancoIsolado;

    private const OPERACAO = ['id' => 'gerenciar-publicacao-api', 'modulo_id' => 'admin-environment', 'language' => 'pt-br', 'status' => 'A', 'nome' => 'Publicar', 'operacao' => 'publicar'];

    #[DataProvider('motores')]
    public function testRotuloSensivelExigeOItem(string $motor): void
    {
        $this->preparar($motor);
        $nomear = static fn(int $conta, string $tipo, string $id, bool $rotulo = true) => ['catalogo', $conta, $tipo, $id,
            'UPDATE ' . ($tipo === 'modulos' ? 'modulos' : 'modulos_operacoes') . " SET nome='trocado' WHERE id='$id'", false, $rotulo];
        self::assertSame(['CATALOGO_PROTEGIDO', 'CATALOGO_PROTEGIDO', 'CATALOGO_PROTEGIDO', 'OK', 'OK', 'OK'], $this->passos([
            $nomear(13, 'operacoes', 'gerenciar-publicacao-api'),
            $nomear(13, 'modulos', 'admin-environment'),
            $nomear(15, 'operacoes', 'gerenciar-publicacao-api'), // membro de equipe com o item no perfil
            $nomear(13, 'operacoes', 'permissao-comum'),
            $nomear(13, 'modulos', 'admin-environment', false),   // organização do menu
            $nomear(10, 'operacoes', 'gerenciar-publicacao-api'),
        ]));
        // O nome de operação comum que só outro perfil usa muda; o identificador, não.
        $this->sql("DELETE FROM usuarios_perfis_modulos_operacoes WHERE perfil='editores'");
        $this->sql("INSERT INTO usuarios_perfis_modulos_operacoes (perfil, operacao) VALUES ('consumidores','permissao-comum')");
        self::assertSame(['OK', 'CATALOGO_PROTEGIDO'], $this->passos([$nomear(13, 'operacoes', 'permissao-comum'),
            ['catalogo', 13, 'operacoes', 'permissao-comum', "UPDATE modulos_operacoes SET id='outra' WHERE id='permissao-comum'"]]));
    }

    #[DataProvider('motores')]
    public function testPacoteDoOperadorLimitado(string $motor): void
    {
        $this->preparar($motor);
        $novo = ['id' => 'loja', 'nome' => 'Loja', 'language' => 'pt-br', 'status' => 'A'];
        $operacao = ['id' => 'loja-pagina', 'modulo_id' => 'loja', 'operacao' => 'permissao-pagina', 'nome' => 'Página', 'language' => 'pt-br', 'status' => 'A'];
        $limpo = ['modulos' => [$novo, ['language' => 'en'] + $novo], 'modulos_operacoes' => [$operacao, ['language' => 'en'] + $operacao],
            'variaveis' => [['id' => 'titulo', 'modulo' => 'loja', 'language' => 'en', 'valor' => 'Shop']], 'usuarios_perfis_modulos' => [['perfil' => 'editores', 'modulo' => 'loja']]];
        self::assertSame('OK', $this->pacote(13, $limpo));

        $recusas = [
            'nome sensível' => ['modulos_operacoes' => [['nome' => 'Inofensiva'] + self::OPERACAO]],
            'nome sensível em inglês' => ['modulos_operacoes' => [['language' => 'en', 'nome' => 'Harmless'] + self::OPERACAO]],
            'identificador com outra caixa' => ['modulos' => [['id' => 'ADMIN-Environment', 'language' => 'pt-br', 'nome' => 'x']]],
            'chave numérica' => ['modulos' => [['id_modulos' => 3] + $novo]],
            'operação sensível nova' => ['modulos_operacoes' => [['id' => 'nova', 'modulo_id' => 'usuarios'] + $operacao]],
            'operação comum em uso' => ['modulos_operacoes' => [['id' => 'alheia', 'modulo_id' => 'loja'] + $operacao]],
            'título sensível' => ['modulos' => [['id' => 'admin-environment', 'language' => 'en', 'titulo' => 'Reports']]],
            'texto' => ['variaveis' => [['id' => 'aviso', 'modulo' => 'admin-environment', 'language' => 'pt-br', 'valor' => 'Tudo certo']]],
            'concessão' => ['usuarios_perfis_modulos' => [['perfil' => 'editores', 'modulo' => 'usuarios']]],
            'concessão de operação' => ['usuarios_perfis_modulos_operacoes' => [['perfil' => 'editores', 'operacao' => 'gerenciar-publicacao-api']]],
            'perfil existente' => ['usuarios_perfis' => [['id' => 'consumidores', 'nome' => 'x', 'language' => 'pt-br']]],
            'conta' => ['usuarios' => [['id' => 'nova', 'id_usuarios_perfis' => 1]]],
            'token' => ['oauth2_tokens' => [['id_usuarios' => 10]]],
        ];
        $this->sql("INSERT INTO modulos_operacoes (id, modulo_id, language, status, nome) VALUES ('alheia','admin-paginas','pt-br','A','Alheia')");
        $this->sql("INSERT INTO usuarios_perfis_modulos_operacoes (perfil, operacao) VALUES ('consumidores','alheia')");
        $this->sql("UPDATE modulos SET plugin='loja' WHERE id='admin-environment' AND language='en'"); // só o título difere
        foreach ($recusas as $nome => $tabelas) {
            $resposta = $this->pacote(13, $tabelas);
            self::assertIsArray($resposta, $nome);
            self::assertSame('PACOTE_PROTEGIDO', $resposta[0], $nome);
            self::assertCount(2, $resposta, $nome . ' ' . json_encode($resposta));
            self::assertSame('OK', $this->pacote(10, $tabelas), $nome);
        }
        self::assertSame(['PACOTE_PROTEGIDO', 'db/migrations'], $this->pacote(13, [], true));
        self::assertSame('OK', $this->pacote(10, [], true));
        // Sem conta válida, nem o pacote vazio.
        self::assertSame([['FORBIDDEN'], ['FORBIDDEN']], [$this->pacote(99, []), $this->pacote(0, [])]);
    }

    /** O que o servidor já instalou pode ser atualizado de novo pelo limitado, enquanto nada sensível mudar. */
    #[DataProvider('motores')]
    public function testAtualizacaoRepetidaIgualNaoExigeMais(string $motor): void
    {
        $this->preparar($motor);
        $tabelas = ['modulos_operacoes' => [self::OPERACAO], 'usuarios_perfis_modulos' => [['perfil' => 'administradores', 'modulo' => 'usuarios']]];
        $this->sql("UPDATE modulos_operacoes SET nome='Publicar', operacao='publicar', plugin='loja' WHERE id='gerenciar-publicacao-api'");
        self::assertSame(['OK', 'OK'], [$this->pacote(13, $tabelas), $this->pacote(13, $tabelas)]);
        self::assertSame(['PACOTE_PROTEGIDO', 'modulos_operacoes: gerenciar-publicacao-api'], $this->pacote(13, ['modulos_operacoes' => [['status' => 'I'] + self::OPERACAO]]));
    }

    /** O que tiraria do cadastro um perfil padrão hoje aceito é recusado a qualquer operador pela web. */
    #[DataProvider('motores')]
    public function testPacotePreservaOPerfilPadraoAceito(string $motor): void
    {
        $this->preparar($motor);
        $this->sql('UPDATE usuarios_perfis SET padrao=1 WHERE id_usuarios_perfis IN (2, 4)');
        $casos = [
            'consumidores/permissao-comum' => ['usuarios_perfis_modulos_operacoes' => [['perfil' => 'consumidores', 'operacao' => 'permissao-comum']]],
            'consumidores/admin-paginas' => ['usuarios_perfis_modulos' => [['perfil' => 'consumidores', 'modulo' => 'admin-paginas']]],
            'consumidores' => ['usuarios_perfis' => [['id' => 'consumidores', 'language' => 'pt-br', 'status' => 'I']]],
        ];
        foreach ($casos as $item => $tabelas) self::assertSame(['PACOTE_PADRAO', array_key_first($tabelas) . ': ' . $item], $this->pacote(10, $tabelas));
        self::assertSame('OK', $this->pacote(10, ['usuarios_perfis_modulos' => [['perfil' => 'consumidores', 'modulo' => 'loja'], ['perfil' => 'editores', 'modulo' => 'admin-paginas']]]));
        // O padrão que já não era aceito não impede a instalação.
        $this->sql("INSERT INTO usuarios_perfis_modulos (perfil, modulo) VALUES ('consumidores', 'admin-paginas')");
        self::assertSame('OK', $this->pacote(10, $casos['consumidores/permissao-comum']));
    }

    public function testFiltroSoEndureceEErroDeLeituraRecusa(): void
    {
        $this->preparar('sqlite');
        $sensivel = ['modulos_operacoes' => [['nome' => 'Inofensiva'] + self::OPERACAO]];
        self::assertSame('PACOTE_PROTEGIDO', $this->passos([['pacote', 13, 'loja', $sensivel]], ['mudanca.decidir' => ['ok' => true, 'code' => 'OK']])[0][0]);
        self::assertSame('BLOQUEADO', $this->passos([['pacote', 10, 'loja', []]], ['mudanca.decidir' => ['ok' => false, 'code' => 'BLOQUEADO']])[0][0]);
        $this->sql('DROP TABLE usuarios_perfis_modulos_operacoes');
        self::assertSame(['AUTORIDADE_INDISPONIVEL'], $this->pacote(10, $sensivel));
    }

    // ===== Apoio

    private function preparar(string $motor): void
    {
        $this->montar($motor, '1');
        foreach (['modulos' => ['id_modulos INTEGER', 'nome VARCHAR(80)', 'titulo VARCHAR(80)', 'plugin VARCHAR(80)', 'host INTEGER', 'hooks TEXT'],
            'modulos_operacoes' => ['nome VARCHAR(80)', 'operacao VARCHAR(80)', 'plugin VARCHAR(80)']] as $tabela => $colunas) {
            foreach ($colunas as $coluna) $this->sql("ALTER TABLE $tabela ADD COLUMN $coluna");
        }
        $this->sql("UPDATE modulos SET id_modulos=3 WHERE id='admin-environment' AND language='pt-br'");
        $this->sql('DROP TABLE IF EXISTS variaveis');
        $this->sql('CREATE TABLE variaveis (id VARCHAR(80), modulo VARCHAR(80), language VARCHAR(10), valor TEXT)');
    }

    private function pacote(int $operador, array $tabelas, bool $migracoes = false): string|array
    {
        return $this->passos([['pacote', $operador, 'loja', $tabelas, $migracoes]])[0];
    }
}
