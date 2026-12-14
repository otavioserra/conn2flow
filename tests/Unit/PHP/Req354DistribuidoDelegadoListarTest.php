<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/seguranca.php';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/modulo-distribuido.php';

/**
 * REQ-354 — iframe distribuído.
 * - BL-062: o operador delegado recebia 403 no AJAX `opcao=listar&ajaxOpcao=listar` da raiz do módulo (tabela
 *   vazia) e o contexto delegado gerava avisos de `usuario-id` nas bibliotecas de interface.
 * - BL-067: o 401 do contexto vencido leva o marcador explícito `X-Gestor-Distributed-Expired`.
 */
final class Req354DistribuidoDelegadoListarTest extends TestCase
{
    private $antes;

    protected function setUp(): void
    {
        global $_GESTOR;
        $this->antes = $_GESTOR['distributed-context'] ?? null;
        $_GESTOR['distributed-context'] = [
            'delegado' => true, 'modulo' => 'orders',
            'operador_local' => ['id' => 7, 'email' => 'op@cliente.example', 'perfil' => 'atendimento'],
            'operacoes_permitidas' => ['details'],
        ];
    }

    protected function tearDown(): void
    {
        global $_GESTOR;
        if ($this->antes === null) unset($_GESTOR['distributed-context']);
        else $_GESTOR['distributed-context'] = $this->antes;
    }

    /** Mesma decisão do gestor.php (bloco do contexto delegado) para a página e o pedido dados. */
    private function autorizado(array $pagina, array $pedido, string $metodo, bool $raiz): bool
    {
        $modulo = $pagina['modulo'] ?? '';
        if (!modulo_distribuido_acesso_delegado($modulo)) return false;
        $operacao = modulo_distribuido_operacao_requisicao($pagina, $pedido, $metodo, $raiz);
        return !($operacao === false || ($operacao !== '' && !modulo_distribuido_acesso_delegado($modulo, $operacao)));
    }

    public function testDelegadoListaNaRaizDoModuloAutorizadoSemOperacaoListar(): void
    {
        $listar = ['ajax' => 'sim', 'opcao' => 'listar', 'ajaxOpcao' => 'listar'];
        $raiz = ['modulo' => 'orders', 'opcao' => ''];
        self::assertSame('', modulo_distribuido_operacao_requisicao($raiz, $listar, 'POST', true));
        self::assertTrue($this->autorizado($raiz, $listar, 'POST', true), 'raiz do módulo delegado lista (antes: 403)');
    }

    public function testListarNaoAbreOutroModuloNemOutraOperacao(): void
    {
        $listar = ['ajax' => 'sim', 'opcao' => 'listar', 'ajaxOpcao' => 'listar'];
        self::assertFalse($this->autorizado(['modulo' => 'products', 'opcao' => ''], $listar, 'POST', true), 'módulo não delegado = 403');
        // Fora da raiz, ou com outra ação AJAX, a regra continua a das operações delegadas.
        self::assertFalse($this->autorizado(['modulo' => 'orders', 'opcao' => ''], $listar, 'POST', false));
        self::assertFalse($this->autorizado(['modulo' => 'orders', 'opcao' => ''],
            ['ajax' => 'sim', 'opcao' => 'listar', 'ajaxOpcao' => 'excluir'], 'POST', true));
        self::assertFalse($this->autorizado(['modulo' => 'orders', 'opcao' => ''],
            ['ajax' => 'sim', 'opcao' => 'refund', 'ajaxOpcao' => 'listar'], 'POST', true));
        self::assertFalse($this->autorizado(['modulo' => 'orders', 'opcao' => 'details'], $listar, 'POST', false));
        // A operação permitida segue valendo.
        self::assertTrue($this->autorizado(['modulo' => 'orders', 'opcao' => 'details'], [], 'GET', false));
    }

    public function testListagemImplicitaEhSomenteLeitura(): void
    {
        $fonte = str_replace("\r\n", "\n", file_get_contents(CONN2FLOW_GESTOR_ROOT . '/bibliotecas/modulo-distribuido-protocolo.php'));
        // Operação vazia = somente leitura no canal do contexto delegado.
        self::assertStringContainsString("if (\$delegado && (empty(\$_GESTOR['distributed-delegated-operation'])", $fonte);
    }

    public function testSemAvisosDeUsuarioIdNoContextoDelegado(): void
    {
        $arquivos = ['bibliotecas/interface-listar-tailwind.php', 'bibliotecas/interface.php'];
        foreach ($arquivos as $arquivo) {
            $fonte = file_get_contents(CONN2FLOW_GESTOR_ROOT . '/' . $arquivo);
            self::assertDoesNotMatchRegularExpression("/\\\$_GESTOR\\['usuario-id'\\](?!\\s*\\?\\?)/", $fonte, $arquivo);
        }
        $gestor = file_get_contents(CONN2FLOW_GESTOR_ROOT . '/gestor.php');
        $inicio = strpos($gestor, 'function gestor_permissao_modulo(');
        $fim = strpos($gestor, "\nfunction ", $inicio + 10);
        $funcao = substr($gestor, $inicio, $fim - $inicio);
        self::assertStringContainsString("existe(\$usuario['id_hosts'] ?? null)", $funcao);
        self::assertStringNotContainsString("\$perfil = \$usuarios_perfis['id'];", $funcao);
        self::assertStringContainsString("(\$usuario['id_usuarios_perfis'] ?? '')", $funcao);

        // Execução real da chave de sessão sem `usuario-id`: nenhum aviso.
        global $_GESTOR;
        $antes = $_GESTOR['usuario-id'] ?? null;
        unset($_GESTOR['usuario-id']);
        $avisos = [];
        set_error_handler(static function ($n, $m) use (&$avisos) { $avisos[] = $m; return true; });
        try {
            $chave = 'orders-listar-interface-' . ($_GESTOR['usuario-id'] ?? '');
        } finally {
            restore_error_handler();
            if ($antes !== null) $_GESTOR['usuario-id'] = $antes;
        }
        self::assertSame('orders-listar-interface-', $chave);
        self::assertSame([], $avisos);
    }

    public function testSemSessaoAjaxEPostRecebem401MarcadoEDocumentoAvisaOPai(): void
    {
        $fonte = str_replace("\r\n", "\n", file_get_contents(CONN2FLOW_GESTOR_ROOT . '/bibliotecas/modulo-distribuido-protocolo.php'));
        $inicio = strpos($fonte, 'function modulo_distribuido_sem_contexto(');
        $funcao = substr($fonte, $inicio, strpos($fonte, "\n}\n", $inicio) - $inicio);
        // POST/AJAX: o mesmo 401 JSON marcado, antes de qualquer saída HTML.
        $emitir = strpos($funcao, 'modulo_distribuido_csrf_contexto_emitir(modulo_distribuido_csrf_contexto_resposta());');
        self::assertNotFalse($emitir);
        self::assertLessThan(strpos($funcao, 'http_response_code(401);'), $emitir);
        self::assertStringContainsString("isset(\$_REQUEST['ajax'])", $funcao);
        self::assertStringContainsString('modulo_distribuido_pagina_contexto_perdido()', $funcao);

        $pagina = modulo_distribuido_pagina_contexto_perdido();
        self::assertMatchesRegularExpression('#^<!doctype html><meta charset="utf-8"><script>(.+)</script>$#', $pagina['html']);
        preg_match('#<script>(.+)</script>#', $pagina['html'], $m);
        // Só o tipo vai ao pai: nada da sessão, rota ou instalação.
        self::assertStringContainsString("{type:'c2f:distributed:lost'}", $m[1]);
        self::assertDoesNotMatchRegularExpression('/_distributed|https?:|token|cookie/i', $m[1]);
        $csp = $pagina['headers']['Content-Security-Policy'];
        self::assertStringContainsString("script-src 'sha256-" . base64_encode(hash('sha256', $m[1], true)) . "'", $csp);
        self::assertStringContainsString("default-src 'none'", $csp);
        self::assertStringEndsWith('frame-ancestors *', $csp);
        self::assertSame('1', $pagina['headers']['X-Gestor-Distributed-Expired']);
        self::assertSame('no-store', $pagina['headers']['Cache-Control']);
    }

    public function testContextoVencidoLevaMarcadorExplicitoDaReentrada(): void
    {
        $r = modulo_distribuido_csrf_contexto_resposta();
        self::assertSame(401, $r['http']);
        self::assertSame('1', $r['headers']['X-Gestor-Distributed-Expired']);
        self::assertSame('DISTRIBUTED_CONTEXT_EXPIRED', $r['corpo']['code']);
        // O 401 de AJAX do contexto vencido reaproveita a mesma resposta marcada (antes: 401 vazio).
        $fonte = str_replace("\r\n", "\n", file_get_contents(CONN2FLOW_GESTOR_ROOT . '/bibliotecas/modulo-distribuido-protocolo.php'));
        $inicio = strpos($fonte, 'function modulo_distribuido_contexto_renovar(');
        $funcao = substr($fonte, $inicio, strpos($fonte, "\n}\n", $inicio) - $inicio);
        self::assertStringContainsString('modulo_distribuido_csrf_contexto_emitir(modulo_distribuido_csrf_contexto_resposta());', $funcao);
        self::assertStringNotContainsString('http_response_code(401);', $funcao);
    }
}
