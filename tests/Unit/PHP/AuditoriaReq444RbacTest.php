<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/Fixtures/OperadorComSenha.php';

/** REQ-444 / BATCH-454: a tela de auditoria só lê, e só para quem tem o módulo, na página e no AJAX. */
#[RunTestsInSeparateProcesses]
final class AuditoriaReq444RbacTest extends TestCase
{
    private const INSTALACAO = 'a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1';
    private const OUTRA = 'b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2';

    private function carregar(bool $permitido, string $idioma = 'pt-br'): void
    {
        global $_GESTOR, $_BANCO;
        OperadorComSenha::montar('Senha-444!');
        $_BANCO['conexao']->exec('ALTER TABLE usuarios ADD nome TEXT; CREATE TABLE auditoria_eventos (id_auditoria_eventos INTEGER PRIMARY KEY, uid TEXT, instalacao_id TEXT, instante INTEGER, classe TEXT, acao TEXT,
            resultado TEXT, codigo TEXT, canal TEXT, autor_tipo TEXT, id_usuarios_autor INTEGER, recurso_tipo TEXT, recurso_id TEXT, diferenca TEXT, versao INTEGER);
            UPDATE usuarios SET nome=\'<b>Ana</b>\';');
        $inserir = $_BANCO['conexao']->prepare("INSERT INTO auditoria_eventos VALUES (NULL, ?, ?, 1767225600, 'pat', 'pat-criado', 'ok', NULL, 'web', 'conta', 5, 'pat', ?, ?, 1)");
        $inserir->execute(['u1', self::INSTALACAO, '3', '{"escopos":["read"],"token":"c2f_ISCA"}']);
        $inserir->execute(['u2', self::OUTRA, '888', null]);
        $GLOBALS['__req444'] = ['permitido' => $permitido, 'pedidos' => [], 'js' => 0];
        $_ENV['INSTALACAO_ID'] = self::INSTALACAO;
        unset($_GESTOR['schema-tabelas']);
        $_GESTOR['variaveis']['admin-auditoria'] = array_column(self::manifesto()['resources'][$idioma]['variables'], 'value', 'id');
        $_GESTOR['pagina'] = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . "/modulos/admin-auditoria/resources/$idioma/pages/admin-auditoria/admin-auditoria.html");
        $_GESTOR['opcao'] = 'painel';
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/modelo.php';
        if (!function_exists('gestor_acesso')) {
            function gestor_acesso($operacao = false, $modulo = false) { $GLOBALS['__req444']['pedidos'][] = [$operacao, $modulo]; return $GLOBALS['__req444']['permitido']; }
            function gestor_pagina_javascript_incluir() { $GLOBALS['__req444']['js']++; }
        }
        if (!defined('CONN2FLOW_DISABLE_MODULE_START')) define('CONN2FLOW_DISABLE_MODULE_START', true);
        require_once CONN2FLOW_GESTOR_ROOT . '/modulos/admin-auditoria/admin-auditoria.php';
    }

    private static function manifesto(): array
    {
        return json_decode((string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/modulos/admin-auditoria/admin-auditoria.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    private function pedir(string $opcao, string $metodo = 'POST', array $campos = []): array
    {
        global $_GESTOR;
        $_SERVER['REQUEST_METHOD'] = $metodo;
        $_POST = $campos;
        $_GESTOR['ajax-opcao'] = $opcao;
        unset($_GESTOR['ajax-json']);
        http_response_code(200);
        admin_auditoria_ajax();

        return [http_response_code(), $_GESTOR['ajax-json']];
    }

    public function testSemOModuloAPaginaEOAjaxNegam(): void
    {
        global $_GESTOR;
        $this->carregar(false);
        admin_auditoria_painel();
        self::assertSame([403, 0], [http_response_code(), $GLOBALS['__req444']['js']]);
        self::assertStringContainsString('@[[aud-msg-negado]]@', $_GESTOR['pagina']);
        foreach (['aud-corpo', 'aud-modal', 'aud-atualizar', 'aud-filtro', '#opcoes', '#avisos#', 'Ana'] as $trecho) self::assertStringNotContainsString($trecho, $_GESTOR['pagina']);
        foreach (['eventos', 'listar', 'exportar'] as $opcao) {
            [$http, $json] = $this->pedir($opcao);
            self::assertSame([403, 'Erro', false], [$http, $json['status'], isset($json['data'])], $opcao);
        }
        // Primeiro a operação, depois o módulo.
        self::assertSame([[false, 'admin-auditoria']], array_values(array_unique($GLOBALS['__req444']['pedidos'], SORT_REGULAR)));
    }

    public function testComOModuloAPaginaMostraAConsultaSemRestos(): void
    {
        global $_GESTOR;
        foreach (['pt-br', 'en'] as $idioma) {
            $this->carregar(true, $idioma);
            admin_auditoria_painel();
            self::assertSame(1, $GLOBALS['__req444']['js']);
            self::assertStringNotContainsString('aud-msg-negado', $_GESTOR['pagina']);
            self::assertDoesNotMatchRegularExpression('/#[a-z_]+#/', $_GESTOR['pagina']);
            self::assertStringContainsString('data-disponivel="1"', $_GESTOR['pagina']);
            self::assertStringContainsString('value="incerto"', $_GESTOR['pagina']);
            self::assertStringNotContainsString('c2f_ISCA', $_GESTOR['pagina']);
        }
    }

    public function testAjaxSoAceitaEventosPorPostEDevolveSoEstaInstalacao(): void
    {
        $this->carregar(true);
        [$http, $json] = $this->pedir('eventos', 'POST', ['instalacao_id' => self::OUTRA, 'por_pagina' => '9999', 'classe' => 'nada']);
        self::assertSame([200, 'Ok', 1, 20], [$http, $json['status'], $json['data']['total'], $json['data']['por_pagina']]);
        $item = $json['data']['itens'][0];
        self::assertSame(['Chave de API criada', '<b>Ana</b> (conta 5)', 'Chave de API 3', 'Painel', 'Concluído'], [$item['acao'], $item['autor'], $item['recurso'], $item['canal'], $item['resultado_rotulo']]);
        self::assertSame([['campo' => 'Permissões da chave', 'valores' => 'read']], $item['diferenca']);
        $texto = json_encode($json);
        foreach (['c2f_ISCA', self::INSTALACAO, self::OUTRA, '888'] as $isca) self::assertStringNotContainsString($isca, $texto);

        self::assertSame(405, $this->pedir('eventos', 'GET')[0]);
        foreach (['', 'listar', 'exportar', 'excluir', 'historico-mais-resultados', 'verificar-campo'] as $opcao) self::assertSame(400, $this->pedir($opcao)[0], $opcao);
        self::assertSame(2, (int)$GLOBALS['_BANCO']['conexao']->query('SELECT COUNT(*) FROM auditoria_eventos')->fetchColumn());
    }

    public function testTabelaAusenteAvisaNaTelaENoAjax(): void
    {
        global $_GESTOR, $_BANCO;
        $this->carregar(true);
        $_BANCO['conexao']->exec('DROP TABLE auditoria_eventos');
        unset($_GESTOR['schema-tabelas']);
        admin_auditoria_painel();
        self::assertStringContainsString('data-disponivel="0"', $_GESTOR['pagina']);
        self::assertStringContainsString('não pôde ser lido agora', $_GESTOR['pagina']);
        [$http, $json] = $this->pedir('eventos');
        self::assertSame([503, 'Erro'], [$http, $json['status']]);
    }

    public function testAvisosDeInstalacaoEDePrazo(): void
    {
        global $_GESTOR, $_BANCO, $_CONFIG;
        $this->carregar(true);
        $_BANCO['conexao']->exec("INSERT INTO auditoria_eventos (uid, instalacao_id, instante) VALUES ('u3', '', 1)");
        $_CONFIG['auditoria']['retencao-dias'] = 30;
        admin_auditoria_painel();
        self::assertMatchesRegularExpression('/identificador, que não aparecem na lista: 1\..*mais de 30 dias.*: 1\. Nada é apagado/s', $_GESTOR['pagina']);
        $_ENV['INSTALACAO_ID'] = '';
        $_GESTOR['pagina'] = '#avisos#';
        admin_auditoria_painel();
        self::assertStringContainsString('ainda não tem identificador', $_GESTOR['pagina']);
    }

    #[DataProvider('idiomas')]
    public function testTodoValorDoRegistroTemRotuloNosDoisIdiomas(string $idioma): void
    {
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/auditoria.php';
        $textos = array_column(self::manifesto()['resources'][$idioma]['variables'], 'value', 'id');
        $esperados = ['campo-omitidos', 'autor-servidor', 'autor-anonimo', 'autor-conta-modelo', 'autor-removido'];
        foreach (['classe' => AUDITORIA_CLASSES, 'resultado' => AUDITORIA_RESULTADOS, 'canal' => AUDITORIA_CANAIS] as $grupo => $valores) foreach ($valores as $valor) $esperados[] = "$grupo-$valor";
        foreach (AUDITORIA_ACOES as $acao => $regra) {
            $esperados[] = "acao-$acao";
            if (isset($regra['recurso'])) $esperados[] = 'recurso-' . $regra['recurso'][0];
            foreach (array_keys($regra['campos'] ?? []) as $campo) $esperados[] = "campo-$campo";
        }
        $html = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . "/modulos/admin-auditoria/resources/$idioma/pages/admin-auditoria/admin-auditoria.html");
        preg_match_all('/@\[\[([\w-]+)\]\]@/', $html, $usados);
        preg_match_all("/admin_auditoria_(?:var|erro)\((?:\d+, )?'([\w-]+)'\)/", (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/modulos/admin-auditoria/admin-auditoria.php'), $php);
        $comPrefixo = array_map(static fn(string $id) => "aud-$id", array_merge($esperados, $php[1]));
        foreach (array_merge($comPrefixo, $usados[1]) as $id) self::assertNotSame('', $textos[$id] ?? '', "$idioma: $id");
        $outro = array_column(self::manifesto()['resources'][$idioma === 'en' ? 'pt-br' : 'en']['variables'], 'value', 'id');
        self::assertSame(array_keys($outro), array_keys($textos));
        preg_match_all('/#\w+#/', implode("\n", $textos), $marcas);
        preg_match_all('/#\w+#/', implode("\n", $outro), $marcasOutro);
        self::assertSame($marcasOutro[0], $marcas[0]);
    }

    public static function idiomas(): array
    {
        return ['pt-br' => ['pt-br'], 'en' => ['en']];
    }

    /** Só o perfil nativo recebe o módulo, e ele é sensível. */
    public function testSementeSoDaOModuloAosAdministradores(): void
    {
        $ler = static fn(string $arquivo) => json_decode((string)file_get_contents(CONN2FLOW_GESTOR_ROOT . "/resources/$arquivo"), true);
        self::assertSame(['administradores'], array_column(array_filter($ler('user_profiles_modules.json'), static fn(array $l) => $l['modulo'] === 'admin-auditoria'), 'perfil'));
        foreach (['pt-br', 'en'] as $idioma) {
            $modulo = array_values(array_filter($ler("$idioma/modules.json"), static fn(array $l) => $l['id'] === 'admin-auditoria'));
            self::assertSame([1, 'administracao-sistema', 'A'], [count($modulo), $modulo[0]['modulo_grupo_id'], $modulo[0]['status']]);
        }
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/autoridade-administrativa.php';
        self::assertTrue(autoridade_modulo_sensivel('admin-auditoria'));
        self::assertSame('S', admin_modulo_classe('admin-auditoria'));
    }
}
