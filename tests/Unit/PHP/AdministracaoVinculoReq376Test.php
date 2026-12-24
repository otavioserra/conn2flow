<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once CONN2FLOW_GESTOR_ROOT . '/vendor/autoload.php';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/autoridade-administrativa.php';

/** REQ-376 / BATCH-386: partes puras do vínculo administrativo e chaves reservadas do `.env`. */
final class AdministracaoVinculoReq376Test extends TestCase
{
    private const SEGREDO = 'somente-teste';
    private const INSTALACAO = '0123456789abcdef0123456789abcdef';

    public function testTodoModuloDoCoreTemClasseESoAsDiferencasConhecidas(): void
    {
        $modulos = array_map(static fn($json) => basename(dirname($json)), array_filter(glob(CONN2FLOW_GESTOR_ROOT . '/modulos/*/*.json') ?: [],
            static fn($json) => basename($json, '.json') === basename(dirname($json))));
        foreach (['pt-br', 'en'] as $idioma) {
            $modulos = array_merge($modulos, array_column(json_decode((string)file_get_contents(CONN2FLOW_GESTOR_ROOT . "/resources/$idioma/modules.json"), true), 'id'));
        }
        $modulos = array_unique($modulos);
        self::assertGreaterThan(30, count($modulos));
        self::assertSame([], array_values(array_diff($modulos, array_keys(ADMIN_CLASSES))), 'Módulo sem classe: declare em ADMIN_CLASSES');
        self::assertSame([], array_diff(ADMIN_CLASSES, ['S', 'C', 'P']));

        $sensiveis = autoridade_itens_sensiveis(true);
        $s = array_keys(ADMIN_CLASSES, 'S', true);
        self::assertSame([], array_values(array_diff($sensiveis['modulos'], $s)));
        self::assertEqualsCanonicalizing(['admin-modos-ia', 'ftp'], array_diff($s, $sensiveis['modulos']));
        self::assertEqualsCanonicalizing(ADMIN_OPERACOES_S, $sensiveis['operacoes']);
        // O plano que entrega telas `admin-*` a clientes não pode exigir vínculo.
        foreach (['admin-arquivos', 'admin-layouts', 'admin-paginas', 'admin-prompts-ia', 'admin-templates'] as $modulo) self::assertSame('C', ADMIN_CLASSES[$modulo]);
    }

    public function testLacrePrendeCadaCampoOSegredoEOTipo(): void
    {
        $linha = $this->linha();
        self::assertTrue(admin_lacre_confere($linha, self::SEGREDO));
        // O driver devolve texto: o lacre é o mesmo.
        self::assertTrue(admin_lacre_confere(array_map(static fn($v) => $v === null ? null : (string)$v, $linha), self::SEGREDO));
        foreach (ADMIN_LACRE_CAMPOS as $campo) {
            $outra = $linha;
            $outra[$campo] = in_array($campo, ADMIN_LACRE_INTEIROS, true) ? (int)$linha[$campo] + 1 : $linha[$campo] . 'x';
            self::assertFalse(admin_lacre_confere($outra, self::SEGREDO), $campo);
        }
        foreach (['outro', '', 'SECRET'] as $segredo) self::assertFalse(admin_lacre_confere($linha, $segredo));
        self::assertFalse(admin_lacre_confere(['lacre' => ''] + $linha, ''));
    }

    public function testLinhaInvalidaNaoELacrada(): void
    {
        foreach ([['id_usuarios' => 0], ['instalacao_id' => 'curto'], ['origem' => 'web'], ['motivo' => 'curto'], ['motivo' => "motivo com\nquebra"], ['motivo' => str_repeat('a', 256)]] as $ruim) {
            try {
                $this->linha($ruim);
                self::fail(json_encode($ruim));
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
        $this->expectException(InvalidArgumentException::class);
        admin_vinculo_linha(['id_usuarios' => 1, 'instalacao_id' => self::INSTALACAO, 'origem' => 'cli', 'motivo' => 'motivo de teste'], 'SECRET');
    }

    #[DataProvider('modos')]
    public function testModoEEscopo(?string $modo, ?string $contas, string $esperado, array $bloqueadas): void
    {
        $env = array_filter([ADMIN_ENV_MODO => $modo, ADMIN_ENV_CONTAS => $contas], static fn($v) => $v !== null);
        $log = ini_set('error_log', $arquivo = (string)tempnam(sys_get_temp_dir(), 'c2f376'));
        try {
            self::assertSame($esperado, admin_modo($env));
            self::assertSame($bloqueadas, array_values(array_filter([1, 10, 11], static fn($id) => admin_bloqueia($id, $env))));
        } finally {
            ini_set('error_log', (string)$log);
            unlink($arquivo);
        }
    }

    public static function modos(): array
    {
        return [
            'ausente' => [null, null, 'observacao', []],
            'vazio' => ['', '10', 'observacao', []],
            'observacao' => ['observacao', '10', 'observacao', []],
            'total' => ['bloqueio', '', 'bloqueio', [1, 10, 11]],
            'parcial' => [' Bloqueio ', '10, 11', 'bloqueio', [10, 11]],
            'escopo ilegível vale para todos' => ['bloqueio', '10;11', 'bloqueio', [1, 10, 11]],
            'erro de digitação bloqueia' => ['observaçao', null, 'bloqueio', [1, 10, 11]],
        ];
    }

    public function testModoDesconhecidoFicaNoLogComOComandoDeCorrecao(): void
    {
        $codigo = 'require ' . var_export(CONN2FLOW_GESTOR_ROOT . '/bibliotecas/administracao-vinculo.php', true) . ';'
            . 'ini_set("error_log", $argv[1]); admin_modo(["ADMIN_AUTORIZACAO_MODO" => "valor-estranho"]); admin_modo(["ADMIN_AUTORIZACAO_MODO" => "valor-estranho"]);';
        $arquivo = (string)tempnam(sys_get_temp_dir(), 'c2f376');
        exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg(str_replace('"', "'", $codigo)) . ' ' . escapeshellarg($arquivo));
        $log = (string)file_get_contents($arquivo);
        unlink($arquivo);
        self::assertSame(1, substr_count($log, 'c2f admin:mode'));
        self::assertStringNotContainsString('valor-estranho', $log);
    }

    public function testSementeSoRecusaPoderNovoAPerfilComum(): void
    {
        $modulos = [
            4 => ['perfil' => 'administradores', 'modulo' => 'usuarios'], 5 => ['perfil' => 'cloud-nano', 'modulo' => 'admin-paginas'],
            6 => ['perfil' => 'cloud-nano', 'modulo' => 'usuarios'], 7 => ['perfil' => 'suporte', 'modulo' => 'admin-cron'], 8 => ['perfil' => 'cloud-nano', 'modulo' => 'modulo-do-projeto'],
        ];
        self::assertSame([6], array_keys(admin_semente_recusadas('usuarios_perfis_modulos', $modulos, ['suporte'])));
        $operacoes = [['perfil' => 'cloud-nano', 'operacao' => 'gerenciar-publicacao-api'], ['perfil' => 'cloud-nano', 'operacao' => 'op-de-usuarios'], ['perfil' => 'cloud-nano', 'operacao' => 'comum']];
        self::assertSame([0, 1], array_keys(admin_semente_recusadas('usuarios_perfis_modulos_operacoes', $operacoes, [], ['op-de-usuarios' => 'usuarios', 'comum' => 'admin-paginas'])));
        self::assertSame([], admin_semente_recusadas('paginas', $modulos, []));
    }

    public function testChavesReservadasSoComPedidoExplicito(): void
    {
        global $_GESTOR;
        $antes = $_GESTOR['AUTH_PATH_SERVER'] ?? null;
        $pasta = sys_get_temp_dir() . '/c2f376_' . bin2hex(random_bytes(6)) . '/';
        mkdir($pasta);
        file_put_contents($pasta . '.env', $original = "SITE_NAME=Antes\nADMIN_AUTORIZACAO_MODO=observacao\n");
        $log = ini_set('error_log', $pasta . 'log');
        $_GESTOR['AUTH_PATH_SERVER'] = $pasta;
        try {
            foreach (AMBIENTE_ENV_RESERVADAS as $chave) {
                self::assertFalse(ambiente_env_gravar(['SITE_NAME' => 'Depois', $chave => 'x']));
                self::assertFalse(ambiente_env_gravar([], static fn(array $env) => [$chave => 'x']));
            }
            self::assertSame($original, file_get_contents($pasta . '.env'));
            self::assertTrue(ambiente_env_gravar(['SITE_NAME' => 'Depois']));
            self::assertTrue(ambiente_env_gravar([ADMIN_ENV_MODO => 'bloqueio'], null, true));
            self::assertSame("SITE_NAME=Depois\nADMIN_AUTORIZACAO_MODO=bloqueio\n", file_get_contents($pasta . '.env'));
        } finally {
            ini_set('error_log', (string)$log);
            $_GESTOR['AUTH_PATH_SERVER'] = $antes;
            foreach (['.env', '.env.lock', 'log'] as $arquivo) if (is_file($pasta . $arquivo)) unlink($pasta . $arquivo);
            rmdir($pasta);
        }
    }

    /** O atualizador copia do modelo o que falta: um identificador ali seria o mesmo em todas as instalações. */
    public function testModeloDoEnvNasceEmObservacaoSemIdentificadorNemEscopo(): void
    {
        $env = ambiente_env_valores((string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/autenticacoes.exemplo/dominio/.env'));
        self::assertSame('observacao', $env[ADMIN_ENV_MODO] ?? null);
        self::assertArrayNotHasKey(ADMIN_ENV_CONTAS, $env);
        self::assertArrayNotHasKey(ADMIN_ENV_INSTALACAO, $env);
    }

    private function linha(array $troca = []): array
    {
        return admin_vinculo_linha($troca + ['id_usuarios' => 10, 'instalacao_id' => self::INSTALACAO, 'origem' => 'cli', 'motivo' => 'Concessão inicial, ação 1', 'criado_em' => 1700000000], self::SEGREDO);
    }
}
