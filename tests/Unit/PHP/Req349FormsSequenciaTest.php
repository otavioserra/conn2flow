<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * REQ-349 — widget `forms`: campos omitidos, rótulo de envio, sequência de etapas e login social
 * que cria conta só por filtro do consumidor.
 *
 * A fixture roda em processo isolado (dublês de sessão sem banco) e devolve um JSON com o que o
 * widget e a biblioteca produziram.
 */
final class Req349FormsSequenciaTest extends TestCase
{
    private static array $r;

    public static function setUpBeforeClass(): void
    {
        $fixture = dirname(__DIR__, 2) . '/Fixtures/req349-forms-sequencia.php';
        $saida = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($fixture) . ' ' . escapeshellarg(CONN2FLOW_GESTOR_ROOT) . ' 2>&1');
        $dados = json_decode((string)$saida, true);
        self::assertIsArray($dados, 'Saída da fixture: ' . $saida);
        self::$r = $dados;
    }

    public function testOmiteCamposResolvidosNoServidor(): void
    {
        self::assertSame(['tem_domain' => true, 'tem_name' => false, 'tem_email' => false], self::$r['omit']);
        self::assertSame(['name', 'email'], self::$r['omit_csv']);
    }

    public function testTrocaRotuloDoEnvioSemInterpretarReferencias(): void
    {
        self::assertSame('Continuar para pagamento → $1 \\1', self::$r['submit']);
    }

    public function testNextUrlAceitaSoCaminhoInterno(): void
    {
        self::assertSame(['/etapa-2/', 'etapa-2/?a=1', '', '', '', ''], self::$r['next_url']);
    }

    public function testEtapasNaMesmaPagina(): void
    {
        $s = self::$r['seq'];
        self::assertSame('onboarding', $s['grupo']);
        self::assertFalse($s['h1_oculto'], 'a primeira etapa do grupo na página fica visível');
        self::assertTrue($s['h2_oculto'], 'as seguintes nascem ocultas');
        self::assertTrue($s['h1_progresso']);
        self::assertTrue($s['h1_campos']);
        self::assertTrue($s['h1_next']);
        self::assertTrue($s['h2_next_url']);
        self::assertSame(0, $s['next_invalido'], 'next_step anterior à etapa atual é ignorado');
        self::assertNull($s['sem_grupo']);
    }

    public function testVinculoDeSubmissoesSoComTokenDaPropriaSessao(): void
    {
        $g = self::$r['registro'];
        self::assertTrue($g['token_hex']);
        self::assertTrue($g['continua']);
        self::assertTrue($g['alheio_reinicia']);
        self::assertNull($g['sem_grupo']);
    }

    public function testPaginaEncadeadaRetomaSoComTokenDaSessao(): void
    {
        self::assertTrue(self::$r['retomada']);
        self::assertSame('', self::$r['retomada_alheia']);
    }

    public function testFormularioJsAvancaEtapaAntesDoRedirect(): void
    {
        $js = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/assets/interface/formulario.js');
        self::assertMatchesRegularExpression("/if \\(advanceSequence\\(form, data, response\\)\\) return;\\s*window\\.location\\.href = gestor\\.raiz \\+ response\\.redirect;/", $js);
        self::assertStringContainsString("'c2f_seq=' + encodeURIComponent(token)", $js);
    }

    public function testCallbackOauthSoCriaContaPorFiltroComEmailVerificado(): void
    {
        $php = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/modulos/perfil-usuario/perfil-usuario.php');
        self::assertMatchesRegularExpression("/!\\\$id_usuarios && \\\$email !== '' && !empty\\(\\\$perfil\\['email_verified'\\]\\) && empty\\(\\\$usuarios\\)/", $php);
        // REQ-374: o filtro recebe também a decisão da política, e só depois de ela permitir.
        self::assertSame(1, substr_count($php, "hook_apply_filters('perfil-usuario', 'oauth.usuario-novo', 0, \$perfil, \$decisaoOauth)"));
        self::assertSame(1, substr_count($php, "'oauth.usuario-novo'"));

        // A conta devolvida pelo filtro precisa estar ativa e ter o mesmo e-mail do provedor.
        if (!defined('CONN2FLOW_DISABLE_MODULE_START')) define('CONN2FLOW_DISABLE_MODULE_START', true);
        foreach (['bibliotecas/cadastro-publico.php', 'bibliotecas/usuario.php', 'modulos/perfil-usuario/perfil-usuario.php'] as $arquivo) {
            require_once CONN2FLOW_GESTOR_ROOT . '/' . $arquivo;
        }
        $resolver = static function (array $conta, bool $permitido = true) use (&$chamadas, &$vinculos): int {
            $chamadas = $vinculos = 0;
            return perfil_usuario_oauth_novo_resolver('google', 'uid', 'novo@site.test', ['email_verified' => true], [
                'decidir' => static fn() => ['permitido' => $permitido, 'motivo' => 'teste', 'finalidade' => 'oauth-novo'],
                'auditar' => static function () {},
                'hook' => static function () use (&$chamadas) { $chamadas++; return 42; },
                'buscar_usuario' => static fn($id) => $conta + ['id_usuarios' => $id, 'status' => 'A', 'email' => 'NOVO@site.test', 'id_usuarios_perfis' => 3],
                'buscar_perfil' => static fn() => ['perfil' => ['id_usuarios_perfis' => '3', 'id' => 'consumidores', 'status' => 'A', 'language' => 'pt-br'],
                    'ok' => true, 'modulos' => ['dashboard'], 'operacoes' => [], 'apiPermitidos' => ['1']],
                'vincular' => static function () use (&$vinculos) { $vinculos++; },
            ], 'pt-br');
        };
        self::assertSame([42, 1, 1], [$resolver([]), $chamadas, $vinculos], 'ativa e com o mesmo e-mail, sem diferenciar maiúsculas');
        self::assertSame([0, 0], [$resolver(['status' => 'I']), $vinculos]);
        self::assertSame([0, 0], [$resolver(['email' => 'outro@site.test']), $vinculos]);
        self::assertSame([0, 0, 0], [$resolver([], false), $chamadas, $vinculos], 'cadastro fechado: o filtro nem é chamado');

        $oauth = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/bibliotecas/oauth.php');
        self::assertStringContainsString("'email_verified' => \$verificado", $oauth);
    }
}
