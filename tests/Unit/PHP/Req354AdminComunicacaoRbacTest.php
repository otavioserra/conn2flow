<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * REQ-354 / BATCH-364 — RBAC do admin-comunicacao: só `administradores` lê o corpo das mensagens
 * (redefinição de senha, 2FA, código por e-mail). Processo separado: os dublês da fila e do
 * `gestor_usuario()` não podem vazar para os demais testes.
 */
#[RunTestsInSeparateProcesses]
final class Req354AdminComunicacaoRbacTest extends TestCase
{
    private const CORPO = '<p>Redefina: https://site.example/redefine-password/?id=SEGREDO123</p><p>Código 482913</p>';

    private function carregar(string $perfil, string $canal = 'email'): void
    {
        global $_GESTOR;
        $GLOBALS['__req354_perfil'] = $perfil;
        $GLOBALS['__req354_linha'] = [
            'id_comunicacao_mensagens' => 7, 'canal' => $canal, 'status' => 'enviado', 'prioridade' => 1,
            'destinatario' => 'alvo@example.com', 'assunto' => 'Redefinição de senha', 'tentativas' => 1,
            'max_tentativas' => 4, 'erro_ultimo' => '',
            'payload_json' => json_encode([
                'sender' => ['from' => 'no-reply@site.example', 'fromName' => 'Site'],
                'message' => ['body' => self::CORPO, 'attachments' => [['nome' => 'a.pdf']]],
                'codigo' => '482913',
            ]),
        ];
        $_GESTOR['variaveis']['admin-comunicacao']['msg-content-restricted'] = 'Conteúdo restrito';
        $_GESTOR['variaveis']['admin-comunicacao']['msg-not-found'] = 'Não encontrada';
        foreach (['msg-admin-only', 'msg-config-saved', 'msg-resend-queued', 'msg-config-save-error'] as $v) {
            $_GESTOR['variaveis']['admin-comunicacao'][$v] = $v;
        }
        $_GET['id'] = '7';

        if (!function_exists('gestor_usuario')) {
            function gestor_usuario() { return ['id_usuarios' => '5', 'perfil_slug' => $GLOBALS['__req354_perfil']]; }
        }
        if (!function_exists('comunicacao_fila_disponivel')) {
            function comunicacao_fila_disponivel() { return true; }
            function comunicacao_fila_obter($id) { return (int)$id === 7 ? $GLOBALS['__req354_linha'] : null; }
            function comunicacao_mascarar_segredos($d) { return $d; }
            function comunicacao_email_preview_html($html, $imgs = []) { return $html; }
            function comunicacao_fila_reenviar($id) { $GLOBALS['__req354_reenviado'] = $id; return ['id' => $id, 'aceito' => true, 'status' => 'pendente']; }
            function comunicacao_fila_estatisticas() { return []; }
            function comunicacao_config() { return ['modo' => 'hibrido', 'rate_limit' => 30, 'max_tentativas' => 4, 'retencao_dias' => 90]; }
            function comunicacao_redirecionamento_status() { return ['configurado' => $_ENV['MAIL_REDIRECT_TO'] ?? '', 'ativo' => false, 'bloqueado' => false, 'ambiente' => 'local']; }
        }
        if (!defined('CONN2FLOW_DISABLE_MODULE_START')) define('CONN2FLOW_DISABLE_MODULE_START', true);
        require_once CONN2FLOW_GESTOR_ROOT . '/modulos/admin-comunicacao/admin-comunicacao.php';
    }

    public function testSoAdministradoresLeemOConteudoIntegral(): void
    {
        $this->carregar('administradores');
        self::assertFalse(admin_comunicacao_conteudo_restrito(['perfil_slug' => 'administradores']));
        foreach ([['perfil_slug' => 'editores'], ['perfil_slug' => ''], [], null, ['perfil_slug' => 'Administradores ']] as $u) {
            self::assertTrue(admin_comunicacao_conteudo_restrito($u), json_encode($u));
        }
    }

    public function testDetalheParaPerfilDelegadoNaoExpoeCorpoNemCodigo(): void
    {
        global $_GESTOR;
        $this->carregar('editores');
        admin_comunicacao_ajax_detalhe();
        $json = json_encode($_GESTOR['ajax-json'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        self::assertSame('Ok', $_GESTOR['ajax-json']['status']);
        self::assertTrue($_GESTOR['ajax-json']['data']['conteudo_restrito']);
        self::assertStringContainsString('Conteúdo restrito', $_GESTOR['ajax-json']['data']['html']);
        self::assertStringNotContainsString('SEGREDO123', $json);
        self::assertStringNotContainsString('482913', $json);
        self::assertSame([], $_GESTOR['ajax-json']['data']['anexos']);
    }

    public function testDetalheDeCanalNaoEmailTambemERestrito(): void
    {
        global $_GESTOR;
        $this->carregar('editores', 'whatsapp');
        admin_comunicacao_ajax_detalhe();
        self::assertStringNotContainsString('482913', json_encode($_GESTOR['ajax-json'], JSON_UNESCAPED_SLASHES));
    }

    public function testDetalheParaAdministradorMostraOCorpo(): void
    {
        global $_GESTOR;
        $this->carregar('administradores');
        admin_comunicacao_ajax_detalhe();

        self::assertFalse($_GESTOR['ajax-json']['data']['conteudo_restrito']);
        self::assertStringContainsString('SEGREDO123', $_GESTOR['ajax-json']['data']['html']);
        self::assertSame(['a.pdf'], $_GESTOR['ajax-json']['data']['anexos']);
    }

    private function envTemporario(string $conteudo): string
    {
        global $_GESTOR;
        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'c2f-rbac-' . bin2hex(random_bytes(4)) . DIRECTORY_SEPARATOR;
        mkdir($dir);
        file_put_contents($dir . '.env', $conteudo);
        $_GESTOR['AUTH_PATH_SERVER'] = $dir;
        return $dir;
    }

    private function postSalvar(string $redirect): void
    {
        $_POST = ['modo' => 'hibrido', 'rate_limit' => '40', 'max_tentativas' => '4', 'retencao_dias' => '90', 'mail_redirect_to' => $redirect];
    }

    public function testDelegadoNaoAlteraMailRedirectTo(): void
    {
        global $_GESTOR;
        $this->carregar('editores');
        $_ENV['MAIL_REDIRECT_TO'] = '';
        $dir = $this->envTemporario("COMUNICACAO_RATE_LIMIT=30\nMAIL_REDIRECT_TO=\n");
        try {
            $this->postSalvar('atacante@evil.example');
            admin_comunicacao_ajax_salvar();
            self::assertSame('msg-admin-only', $_GESTOR['ajax-json']['message']);
            self::assertStringNotContainsString('evil.example', (string) file_get_contents($dir . '.env'));

            // Sem mexer no redirecionamento, o delegado salva o restante.
            $this->postSalvar('');
            admin_comunicacao_ajax_salvar();
            self::assertSame('Ok', $_GESTOR['ajax-json']['status']);
            $env = (string) file_get_contents($dir . '.env');
            self::assertStringContainsString('COMUNICACAO_RATE_LIMIT=40', $env);
            self::assertStringContainsString("MAIL_REDIRECT_TO=\n", $env);
        } finally {
            @unlink($dir . '.env');
            @rmdir($dir);
        }
    }

    public function testAdministradorAlteraMailRedirectTo(): void
    {
        global $_GESTOR;
        $this->carregar('administradores');
        $_ENV['MAIL_REDIRECT_TO'] = '';
        $dir = $this->envTemporario("MAIL_REDIRECT_TO=\n");
        try {
            $this->postSalvar('qa@site.example');
            admin_comunicacao_ajax_salvar();
            self::assertSame('Ok', $_GESTOR['ajax-json']['status']);
            self::assertStringContainsString('MAIL_REDIRECT_TO=qa@site.example', (string) file_get_contents($dir . '.env'));
        } finally {
            @unlink($dir . '.env');
            @rmdir($dir);
        }
    }

    public function testReenviarSoParaAdministradores(): void
    {
        global $_GESTOR;
        $this->carregar('editores');
        admin_comunicacao_ajax_reenviar();
        self::assertSame('msg-admin-only', $_GESTOR['ajax-json']['message']);
        self::assertArrayNotHasKey('__req354_reenviado', $GLOBALS);

        $GLOBALS['__req354_perfil'] = 'administradores';
        admin_comunicacao_ajax_reenviar();
        self::assertSame('Ok', $_GESTOR['ajax-json']['status']);
        self::assertSame(7, $GLOBALS['__req354_reenviado']);
    }
}
