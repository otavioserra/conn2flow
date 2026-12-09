<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/seguranca.php';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/modulo-distribuido.php';

/**
 * BL-072 / REQ-344 — `_gestor-csrf-token` respondia 401 vazio dentro do iframe distribuído.
 *
 * beta.conn2flow.com, 09/12: todos os 401 (0 bytes) vinham de contextos `/_distributed/run/<id>/`
 * criados havia mais de 3 h (`SESSION_LIFETIME=10800`); os criados depois respondiam 200. O contexto
 * vive na sessão, e o cookie dela nascia com validade fixa: o iframe em uso perdia o contexto.
 */
final class ModuloDistribuidoCsrfContextoBl072Req344Test extends TestCase
{
    public function testSoOGetDaRotaDeTokenEhARotaCsrfDoContexto(): void
    {
        self::assertTrue(modulo_distribuido_rota_csrf(['_gestor-csrf-token'], 'GET'));
        self::assertFalse(modulo_distribuido_rota_csrf(['_gestor-csrf-token'], 'POST'));
        self::assertFalse(modulo_distribuido_rota_csrf(['_gestor-csrf-token', 'x'], 'GET'));
        self::assertFalse(modulo_distribuido_rota_csrf(['subscriptions-plans'], 'GET'));
        self::assertFalse(modulo_distribuido_rota_csrf([], 'GET'));
    }

    public function testContextoForaDaSessaoRespondeJsonSemTokenNemRedirecionamento(): void
    {
        $r = modulo_distribuido_csrf_contexto_resposta();

        self::assertSame(401, $r['http']);
        self::assertSame(['status' => 'error', 'code' => 'DISTRIBUTED_CONTEXT_EXPIRED', 'authenticated' => false], $r['corpo']);
        self::assertArrayNotHasKey('token', $r['corpo']);
        self::assertArrayNotHasKey('X-Gestor-Auth-Redirect', $r['headers']);
        self::assertStringStartsWith('application/json', $r['headers']['Content-Type']);
        self::assertStringContainsString('no-store', $r['headers']['Cache-Control']);
    }

    public function testContextoVencidoApontaAReentradaDoCliente(): void
    {
        $dados = ['modulo' => 'subscriptions-plans', 'route' => 'subscriptions-plans/', 'expires_at' => time() - 1];
        $retorno = seguranca_csrf_retorno_normalizar('subscriptions-plans/editar/');
        $reentrada = modulo_distribuido_contexto_reentrada_url($dados, ['url' => 'https://dev.snapphoton.com'],
            explode('/', trim($retorno, '/')), []);

        $r = modulo_distribuido_csrf_contexto_resposta($reentrada);

        self::assertSame(401, $r['http']);
        self::assertSame('https://dev.snapphoton.com/_distributed/frame/subscriptions-plans/editar/', $r['headers']['X-Gestor-Auth-Redirect']);
    }

    public function testRetornoDeOutroModuloVoltaParaARotaDoContexto(): void
    {
        $dados = ['modulo' => 'subscriptions-plans', 'route' => 'subscriptions-plans/'];

        self::assertSame('https://cliente.example/_distributed/frame/subscriptions-plans/',
            modulo_distribuido_contexto_reentrada_url($dados, ['url' => 'https://cliente.example'], ['host-manager'], []));
    }

    /** @return array<string, array{string}> */
    public static function reentradasRecusadas(): array
    {
        return [
            'quebra de linha' => ["https://cliente.example/_distributed/frame/x/\r\nSet-Cookie: a=b"],
            'http' => ['http://cliente.example/_distributed/frame/x/'],
            'outro caminho' => ['https://cliente.example/signin/'],
            'relativo' => ['/_distributed/frame/x/'],
            'javascript' => ['javascript:alert(1)//_distributed/frame/'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('reentradasRecusadas')]
    public function testCabecalhoSoLevaReentradaHttpsDoFrame(string $reentrada): void
    {
        $r = modulo_distribuido_csrf_contexto_resposta($reentrada);

        if (isset($r['headers']['X-Gestor-Auth-Redirect'])) {
            // Só sobra o caso da quebra de linha: removida, o valor continua sendo uma reentrada https.
            self::assertStringNotContainsString("\n", $r['headers']['X-Gestor-Auth-Redirect']);
            self::assertStringNotContainsString("\r", $r['headers']['X-Gestor-Auth-Redirect']);
            self::assertStringStartsWith('https://cliente.example/_distributed/frame/', $r['headers']['X-Gestor-Auth-Redirect']);
        } else {
            self::assertSame(401, $r['http']);
        }
    }

    public function testRotaCentralTrataACsrfAntesDoSemContextoEDaReentradaPorRedirect(): void
    {
        $fonte = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/bibliotecas/modulo-distribuido-protocolo.php');
        $inicio = strpos($fonte, 'function modulo_distribuido_central_rota()');
        self::assertIsInt($inicio);
        $corpo = substr($fonte, $inicio, 6000);

        $posCsrfSem = strpos($corpo, 'if ($rotaCsrf) modulo_distribuido_csrf_contexto_emitir(modulo_distribuido_csrf_contexto_resposta());');
        $posSem = strpos($corpo, 'modulo_distribuido_sem_contexto();');
        $posCsrfVencido = strpos($corpo, 'modulo_distribuido_contexto_reentrada_url($dados, $instalacao, $rota, [])');
        $posRenovar = strpos($corpo, 'modulo_distribuido_contexto_renovar($dados, $instalacao, $caminho);');

        self::assertIsInt($posCsrfSem);
        self::assertIsInt($posCsrfVencido);
        self::assertLessThan($posSem, $posCsrfSem);
        self::assertLessThan($posRenovar, $posCsrfVencido);
        // A instalação é validada antes de qualquer cabeçalho apontar para ela.
        self::assertLessThan($posCsrfVencido, strpos($corpo, "if (!\$instalacao) { http_response_code(403); exit; }"));
    }

    public function testCookieDeSessaoSoDeslizaNoCanalDistribuido(): void
    {
        global $_GESTOR;
        $anterior = $_GESTOR['distributed-cookie'] ?? null;
        try {
            unset($_GESTOR['distributed-cookie']);
            self::assertFalse(gestor_sessao_cookie_deslizante());
            $_GESTOR['distributed-cookie'] = true;
            self::assertTrue(gestor_sessao_cookie_deslizante());
        } finally {
            if ($anterior === null) unset($_GESTOR['distributed-cookie']);
            else $_GESTOR['distributed-cookie'] = $anterior;
        }

        $fonte = (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/bibliotecas/gestor.php');
        $inicio = strpos($fonte, 'function gestor_sessao_iniciar()');
        $corpo = substr($fonte, $inicio, (int)strpos($fonte, 'function gestor_sessao_cookie_deslizante()') - $inicio);
        // Renova no ramo do cookie existente, com a mesma sessão e nova validade.
        self::assertMatchesRegularExpression(
            "/else\s*\{.*gestor_sessao_cookie_deslizante\(\).*gestor_cookie_emitir\(\\\$_CONFIG\['session-authname'\], \(string\)\\\$_GESTOR\['session-id'\].*'expires' => time\(\) \+ \\\$_CONFIG\['session-lifetime'\]/s",
            $corpo
        );
    }
}
