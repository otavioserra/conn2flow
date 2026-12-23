<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/Fixtures/AutoridadeBancoIsolado.php';

/** REQ-434: a prévia de um perfil que ganha e perde módulos e operações não pode emitir avisos do PHP. */
final class PreviaPerfilReq434IntegracaoTest extends TestCase
{
    use AutoridadeBancoIsolado;

    #[DataProvider('motores')]
    public function testPreviaComModulosIncluidosERetiradosNaoEmiteAvisos(string $motor): void
    {
        $this->montar($motor, '1');
        foreach (['modulos ADD nome VARCHAR(80)', 'modulos ADD modulo_grupo_id VARCHAR(80)', 'modulos ADD host VARCHAR(10)',
            'modulos_operacoes ADD nome VARCHAR(80)', 'usuarios_perfis ADD pagina_inicial VARCHAR(255)'] as $coluna) $this->sql("ALTER TABLE $coluna");
        $auto = $motor === 'mariadb' ? ' AUTO_INCREMENT' : '';
        foreach (['sessoes' => "id_sessoes INTEGER PRIMARY KEY$auto, id VARCHAR(100), acesso INTEGER",
            'sessoes_variaveis' => "id_sessoes_variaveis INTEGER PRIMARY KEY$auto, id_sessoes INTEGER, variavel TEXT, valor TEXT"] as $tabela => $colunas) {
            $this->sql("DROP TABLE IF EXISTS $tabela");
            $this->sql("CREATE TABLE $tabela ($colunas)");
        }
        foreach (['pt-br', 'en'] as $idioma) $this->sql("INSERT INTO modulos (id, language, status) VALUES ('dashboard','$idioma','A')");
        $this->sql("INSERT INTO modulos_operacoes (id, modulo_id, language, status) VALUES ('atalho','dashboard','pt-br','A'), ('atalho','dashboard','en','A')");
        $this->sql("UPDATE modulos SET nome=id, modulo_grupo_id='geral'");
        $this->sql('UPDATE modulos_operacoes SET nome=id');

        // Inclui: módulo `dashboard` e a operação dele.
        $incluir = $this->previa(['admin-paginas', 'dashboard'], ['permissao-comum', 'atalho']);
        self::assertSame([], $incluir['avisos']);
        self::assertSame(['dashboard'], $incluir['resposta']['diferencas']['modulo']['incluir']);
        self::assertSame(['atalho'], $incluir['resposta']['diferencas']['operacao']['incluir']);
        self::assertSame(1, $this->linhas("usuarios_perfis_modulos WHERE perfil='editores'"), 'A prévia não pode gravar');

        // Retira: o que o perfil já tem.
        $this->sql("INSERT INTO usuarios_perfis_modulos (perfil, modulo) VALUES ('editores','dashboard')");
        $this->sql("INSERT INTO usuarios_perfis_modulos_operacoes (perfil, operacao) VALUES ('editores','atalho')");
        $retirar = $this->previa([], []);
        self::assertSame([], $retirar['avisos']);
        self::assertEqualsCanonicalizing(['admin-paginas', 'dashboard'], $retirar['resposta']['diferencas']['modulo']['retirar']);
        self::assertEqualsCanonicalizing(['permissao-comum', 'atalho'], $retirar['resposta']['diferencas']['operacao']['retirar']);
        self::assertSame(2, $this->linhas("usuarios_perfis_modulos WHERE perfil='editores'"), 'A prévia não pode gravar');
    }

    private function previa(array $modulos, array $operacoes): array
    {
        $pedido = json_encode(['banco' => $this->banco, 'pasta' => $this->pasta, 'modulos' => $modulos, 'operacoes' => $operacoes], JSON_THROW_ON_ERROR);
        $processo = proc_open([PHP_BINARY, dirname(__DIR__) . '/Fixtures/PreviaPerfilReq434Processo.php', $pedido],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', $this->pasta . '/erros.log', 'a']], $pipes);

        return $this->resposta($processo, $pipes);
    }

    private function linhas(string $de): int
    {
        $linha = $this->conexao()->query("SELECT COUNT(*) FROM $de");

        return (int)($linha instanceof PDOStatement ? $linha->fetchColumn() : $linha->fetch_row()[0]);
    }
}
