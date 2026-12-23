<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** REQ-391 / BATCH-401: regras puras da lista de perfis da API. Por HTTP: AmbientePerfisApiReq391IntegracaoTest. */
final class AmbientePerfisApiReq391Test extends TestCase
{
    /** [id numérico, id textual, nome, idioma, status, dono] */
    private const LINHAS = [
        [1, 'administradores', 'Administrators', 'en', 'A', null], [2, 'consumidores', 'Consumers', 'en', 'A', null],
        [3, 'administradores', 'Administradores', 'pt-br', 'A', null], [4, 'consumidores', 'Consumidores', 'pt-br', 'I', null],
        [5, 'administradores', 'Administradores ES', 'es', 'A', null], [6, 'only-en', '<b>Only</b>', 'en', 'A', null],
        [7, 'antigo', 'Antigo', 'pt-br', 'D', null], [8, 'antigo', 'Old', 'en', 'A', null],
        [9, 'consumidores', 'Equipe', 'fr', 'A', 40],
    ];

    private array $gestorAnterior;

    protected function setUp(): void
    {
        global $_GESTOR;
        $this->gestorAnterior = $_GESTOR;
        $_GESTOR = ['ajax' => true, 'ajax-opcao' => 'test-bootstrap'] + $_GESTOR;
        $_GESTOR['bibliotecas-dados'] = ['interface' => ['interface.php'], 'html' => ['html.php']] + ($_GESTOR['bibliotecas-dados'] ?? []);
        require_once CONN2FLOW_GESTOR_ROOT . '/vendor/autoload.php';
        require_once CONN2FLOW_GESTOR_ROOT . '/modulos/admin-environment/admin-environment.php';
    }

    protected function tearDown(): void
    {
        global $_GESTOR;
        $_GESTOR = $this->gestorAnterior;
    }

    private static function linhas(): array
    {
        return array_map(static fn($l) => array_combine(['id_usuarios_perfis', 'id', 'nome', 'language', 'status', 'id_usuarios_dono'], $l), self::LINHAS);
    }

    public function testEquivalenteEOMesmoIdentificadorEntreOsPerfisDoSistema(): void
    {
        foreach (['1' => ['1', '3', '5'], '5' => ['1', '3', '5'], '2' => ['2', '4'], '6' => ['6'], '8' => ['8'], '7' => [], '9' => [], '99' => []] as $id => $esperado) {
            self::assertSame($esperado, admin_environment_api_perfis_equivalentes((string)$id, self::linhas()), "#$id");
        }
    }

    public function testMudancasPedidasEOQueFicaComoEsta(): void
    {
        $casos = [
            // [em vigor, incluir, retirar, resultado]
            [['1'], '', '', []],
            [['1'], '3', '', '1,3,5'],
            [['1', '3', '5'], '1', '', []],
            [['1'], '', '4', []],
            [['99', 'lixo', '1'], '2', '', '99,lixo,1,2,4'],
            [['99', '9', '7', '1'], '4', '3', '99,9,7,2,4'],
            [['99', '1'], '', '99', '1'],
            [['1', '9'], '', '9', '1'],
        ];
        foreach ($casos as [$atuais, $incluir, $retirar, $esperado]) {
            $saida = admin_environment_api_perfis_settings(['auth_api_profiles_add' => $incluir, 'auth_api_profiles_remove' => $retirar], $atuais, self::linhas());
            self::assertSame($esperado === [] ? [] : ['AUTH_API_ALLOWED_PROFILES' => $esperado], $saida, json_encode([$atuais, $incluir, $retirar]));
        }
    }

    public function testRecusas(): void
    {
        $linhas = self::linhas();
        $erro = static fn(array $pedido, array $atuais = ['1']) => admin_environment_api_perfis_settings($pedido, $atuais, $linhas)['error'] ?? null;
        foreach (['9', '7', '99', '0', '1;2', ['1']] as $id) self::assertSame('api-profiles-invalid', $erro(['auth_api_profiles_add' => $id]), json_encode($id));
        self::assertSame('api-profiles-invalid', $erro(['auth_api_profiles_remove' => '99']), 'retirar id que não está gravado nem existe');
        self::assertSame('api-profiles-invalid', $erro(['auth_api_profiles_remove' => 'lixo'], ['1', 'lixo']), 'só ids numéricos chegam à lista');
        self::assertSame('api-profiles-invalid', $erro(['auth_api_profiles_add' => '1', 'auth_api_profiles_remove' => '3'], ['2']));
        // Sobrar só id inexistente ou removido também bloqueia a API inteira.
        self::assertSame('api-profiles-lockout', $erro(['auth_api_profiles_remove' => '3']));
        self::assertSame('api-profiles-lockout', $erro(['auth_api_profiles_remove' => '3'], ['1', '99', '7']));
        // Lista completa da tela antiga: só passa igual à atual.
        self::assertNull($erro(['auth_api_allowed_profiles' => '3,1'], ['1', '3']));
        foreach (['', '1', '1,3,2'] as $lista) self::assertSame('api-profiles-invalid', $erro(['auth_api_allowed_profiles' => $lista], ['1', '3']), $lista);
    }

    /** REQ-404 */
    public function testLimiteDosPatsAnterioresAConcessao(): void
    {
        $rota = static fn(int $id, ?string $cortes, array $auth = []) => usuario_api_rota_privilegiada_autorizada(
            $auth + ['id_usuarios' => 7, 'id_usuarios_perfis' => '4', 'api_token' => true, 'api_token_id' => $id], ['1', '4'], $cortes);
        self::assertSame([true, true, false, false, true], [$rota(1, ''), $rota(1, '1:50'), $rota(49, '4:50'), $rota(50, '4:50'), $rota(51, '1:90,4:50')]);
        self::assertFalse($rota(0, '4:50'), 'sem o id da chave não há como conferir');
        foreach (['lixo', '4', '4:', '4:50,', '4:-1'] as $ilegivel) self::assertFalse($rota(99, $ilegivel), $ilegivel);
        self::assertSame([4 => 60, 2 => 5], usuario_api_perfis_cortes('4:50,2:5,4:60'));
        // Limite da conta (REQ-405): vale o maior dos dois, e só para ela.
        self::assertSame([[4 => 50, 'u7' => 60], [false, true, true, false]], [usuario_api_perfis_cortes('4:50,u7:60,u7:9'),
            [$rota(60, '4:50,u7:60'), $rota(61, '4:50,u7:60'), $rota(60, '4:50,u8:60'), $rota(50, '4:50,u7:9')]]);
        foreach (['u:5', '4:5,', ',4:5', "4:5\n,2:1", '4:5,2'] as $invalido) self::assertNull(usuario_api_perfis_cortes($invalido));
        // Uma instalação grande passa do limite que a expressão regular aguenta no texto inteiro.
        $muitos = implode(',', array_map(static fn($n) => "u$n:999999999", range(1, 60000)));
        self::assertCount(60000, usuario_api_perfis_cortes($muitos) ?? []);
        self::assertNull(usuario_api_perfis_cortes($muitos . ',lixo'));
    }

    /** REQ-404: cada recusa tem texto nos dois idiomas, e a operação nasce só para o administrador. */
    public function testRecusasTemTextoEAOperacaoESoDoAdministrador(): void
    {
        $json = json_decode((string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/modulos/admin-environment/admin-environment.json'), true);
        $ids = ['api-authority-nothing-saved', 'api-authority-reauth-reason', 'api-review-title'];
        foreach (['FORBIDDEN', 'SEM_PUBLICADOR', 'NAO_PUBLICADOR', 'AUTOCONCESSAO', 'ULTIMO_PUBLICADOR', 'FORMULARIO_OBSOLETO', 'AUTORIDADE_OCUPADA', 'AUTORIDADE_INDISPONIVEL'] as $code) $ids[] = admin_environment_autoridade_erro($code)[1];
        foreach (['nao-administrativo', 'inativo', 'inexistente', 'sem-conta', 'administrativo-fora'] as $aviso) $ids[] = 'api-review-' . $aviso;
        foreach (['pt-br', 'en'] as $idioma) {
            $textos = array_column($json['resources'][$idioma]['variables'], 'value', 'id');
            foreach ($ids as $id) self::assertNotSame('', $textos[$id] ?? '', "$idioma $id");
            $operacoes = json_decode((string)file_get_contents(CONN2FLOW_GESTOR_ROOT . "/resources/$idioma/module_operations.json"), true);
            self::assertCount(1, array_filter($operacoes, static fn($o) => $o['id'] === 'gerenciar-publicacao-api' && $o['modulo_id'] === 'admin-environment'));
        }
        $concessoes = json_decode((string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/resources/user_profiles_modules_operations.json'), true);
        self::assertSame(['administradores'], array_column(array_filter($concessoes, static fn($c) => $c['operacao'] === 'gerenciar-publicacao-api'), 'perfil'));
    }

    public function testListaDaTela(): void
    {
        $grupos = static fn($gravados, $idioma) => array_map(static fn($g) => [$g['valor'], implode(',', $g['autorizados']), implode(',', $g['faltam'])],
            admin_environment_api_perfis_grupos(self::linhas(), $gravados, $idioma));
        self::assertSame([['3', '1', '3,5'], ['4', '', '2,4']], $grupos(['1'], 'pt-br'));
        self::assertSame([['1', '1', '3,5'], ['2', '', '2,4'], ['6', '', '6'], ['8', '', '8']], $grupos(['1'], 'en'));
        // Gravado e invisível no idioma do painel: entra no fim, marcado.
        self::assertSame([['3', '', '1,3,5'], ['4', '', '2,4'], ['6', '6', ''], ['9', '9', ''], ['7', '7', ''], ['99', '99', '']], $grupos(['6', '9', '7', '99', 'lixo'], 'pt-br'));

        $html = admin_environment_api_perfis_html(self::linhas(), ['6', '99'], 'pt-br', ['api-profiles-lockout' => 'TRAVA', 'api-profiles-empty' => 'VAZIO']);
        self::assertStringContainsString('&lt;b&gt;Only&lt;/b&gt; <small class="c2fc-campo-ajuda">#6 en</small>', $html);
        self::assertStringNotContainsString('<b>Only', $html);
        self::assertStringNotContainsString('TRAVA', $html);
        self::assertStringNotContainsString('VAZIO', $html);
        self::assertStringContainsString('TRAVA', admin_environment_api_perfis_html(self::linhas(), ['99', '7'], 'pt-br', ['api-profiles-lockout' => 'TRAVA']));
        self::assertStringContainsString('VAZIO', admin_environment_api_perfis_html([], [], 'pt-br', ['api-profiles-empty' => 'VAZIO']));
    }
}
