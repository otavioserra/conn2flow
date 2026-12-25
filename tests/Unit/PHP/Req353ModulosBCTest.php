<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * REQ-353 / BATCH-363 — Fase 2, módulos Core-B e Core-C:
 * C-XSS-001 (forms-submissions), C-XSS-002 (usuarios), C-MODBC-001 (usuarios-perfis),
 * C-MODBC-002 (perfil-usuario), C-CSRF-002 (dashboard, forms-submissions, perfil-usuario,
 * publisher-pages) e C-AUTH-005 (limite de tentativas do segundo fator, zona AMARELA).
 *
 * Os módulos executam `*_start()` ao serem incluídos e outros testes os carregam por `eval`, então
 * as funções são extraídas do código-fonte e rodam num processo PHP à parte, com dublês de banco,
 * sessão e variáveis. `REQ353BC_RAIZ` aponta outra raiz do `gestor/` (ex.: cópia do HEAD anterior)
 * para conferir que os testes falham sem os patches.
 */
final class Req353ModulosBCTest extends TestCase
{
    private static function raiz(): string
    {
        $alternativa = getenv('REQ353BC_RAIZ');
        return is_string($alternativa) && $alternativa !== '' ? rtrim($alternativa, '/\\') : CONN2FLOW_GESTOR_ROOT;
    }

    private static function fonte(string $relativo): string
    {
        $conteudo = @file_get_contents(self::raiz() . '/' . $relativo);
        self::assertIsString($conteudo, 'arquivo ausente: ' . $relativo);
        return str_replace("\r\n", "\n", $conteudo);
    }

    /** Código de uma função de nível superior (até a primeira `}` na coluna 0). */
    private static function funcao(string $relativo, string $nome): string
    {
        $fonte = self::fonte($relativo);
        $inicio = strpos($fonte, "\nfunction " . $nome . '(');
        self::assertNotFalse($inicio, $nome . ' não encontrada em ' . $relativo);
        $fim = strpos($fonte, "\n}\n", $inicio + 1);
        self::assertNotFalse($fim, 'fim de ' . $nome);
        return substr($fonte, $inicio + 1, $fim + 2 - $inicio);
    }

    /** Roda um script PHP isolado e devolve o JSON que ele imprime. */
    private function rodar(string $script): array
    {
        $arquivo = tempnam(sys_get_temp_dir(), 'req353bc-');
        try {
            file_put_contents($arquivo, "<?php\n" . $script);
            exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($arquivo) . ' 2>&1', $linhas, $status);
            $saida = implode("\n", $linhas);
            self::assertSame(0, $status, $saida);
            return json_decode($saida, true, 512, JSON_THROW_ON_ERROR);
        } finally {
            @unlink($arquivo);
        }
    }

    // ===== C-XSS-001: visualização de submissão com dados do visitante

    private function renderizarSubmissao(array $registro, array $campos, array $schema): string
    {
        $modulo = 'modulos/forms-submissions/';
        $codigo = self::funcao($modulo . 'forms-submissions.php', 'forms_submissions_get_status_label') . "\n"
            . (str_contains(self::fonte($modulo . 'forms-submissions.php'), "\nfunction forms_submissions_html(")
                ? self::funcao($modulo . 'forms-submissions.php', 'forms_submissions_html') . "\n" : '')
            . self::funcao($modulo . 'forms-submissions.php', 'forms_submissions_visualizar');

        $registro['fields_values'] = json_encode(['fields' => $campos, 'responses' => [['message' => '@[[resposta]]@ <b>x</b>', 'date' => '2026-12-13', 'status' => 'sent']]], JSON_UNESCAPED_UNICODE);

        $script = 'error_reporting(E_ALL);' . "\n"
            . '$GLOBALS["_GESTOR"] = ["modulo-id" => "forms-submissions", "linguagem-codigo" => "pt-br", "modulo-registro-id" => ' . var_export((string)($registro['id'] ?? ''), true) . ', "url-raiz" => "/"];' . "\n"
            . 'global $_GESTOR;' . "\n"
            . 'require ' . var_export(CONN2FLOW_GESTOR_ROOT . '/bibliotecas/modelo.php', true) . ";\n"
            . '$_GESTOR["modulo#forms-submissions"] = json_decode(file_get_contents(' . var_export(CONN2FLOW_GESTOR_ROOT . '/' . $modulo . 'forms-submissions.json', true) . '), true);' . "\n"
            . '$_GESTOR["pagina"] = file_get_contents(' . var_export(CONN2FLOW_GESTOR_ROOT . '/' . $modulo . 'resources/pt-br/pages/forms-submissions-view/forms-submissions-view.html', true) . ');' . "\n"
            . '$GLOBALS["registro"] = ' . var_export($registro, true) . ";\n"
            . '$GLOBALS["schema"] = ' . var_export(json_encode($schema), true) . ";\n"
            . 'function assets_externos_incluir($x){}' . "\n"
            . 'function banco_campos_virgulas($c){ return implode(",", $c); }' . "\n"
            . 'function banco_select_editar($c, $t, $e){ $GLOBALS["_GESTOR"]["banco-resultado"] = true; return $GLOBALS["registro"]; }' . "\n"
            . 'function banco_select($p){ return ["fields_schema" => $GLOBALS["schema"]]; }' . "\n"
            . 'function gestor_variaveis($p){ return "var:" . $p["id"]; }' . "\n"
            . 'function interface_formatar_dado($p){ return (string)$p["dado"]; }' . "\n"
            . 'function interface_status_selo($s){ return "selo"; }' . "\n"
            . 'function gestor_redirecionar_raiz(){ throw new Exception("redirect"); }' . "\n"
            . 'function gestor_js_variavel_incluir($a, $b){}' . "\n"
            . 'function gestor_pagina_javascript_incluir(){}' . "\n"
            . $codigo . "\n"
            . 'forms_submissions_visualizar();' . "\n"
            . 'echo json_encode(["pagina" => $_GESTOR["pagina"]]);';

        return (string)$this->rodar($script)['pagina'];
    }

    public function testSubmissaoEscapaNomeEmailECamposDoVisitante(): void
    {
        $nome = '<img src=x onerror=alert(1)>';
        $email = '"\"><svg/onload=alert(2)>"@x.com';
        $pagina = $this->renderizarSubmissao(
            ['id' => 'sub-1', 'id_forms_submissions' => '7', 'form_id' => 'contato', 'name' => $nome, 'form_status' => 'new', 'status' => 'A'],
            [
                ['name' => 'nome', 'value' => $nome],
                ['name' => 'email', 'value' => $email],
                ['name' => 'mensagem', 'value' => "@[[segredo]]@\n<script>alert(3)</script>"],
            ],
            ['fields' => [
                ['name' => 'nome', 'type' => 'text', 'label' => 'Nome'],
                ['name' => 'email', 'type' => 'email', 'label' => 'E-mail'],
                ['name' => 'mensagem', 'type' => 'textarea', 'label' => 'Mensagem'],
            ]]
        );

        self::assertStringNotContainsString('<img src=x', $pagina);
        self::assertStringNotContainsString('<svg/onload', $pagina);
        self::assertStringNotContainsString('<script>alert(3)', $pagina);
        self::assertStringContainsString('<strong>&lt;img src=x onerror=alert(1)&gt;</strong>', $pagina);
        // O atributo `value` do e-mail de resposta não pode ser fechado pelo valor do visitante.
        self::assertMatchesRegularExpression('/id="reply-to-email" value="[^"<>]*" readonly/', $pagina);
        // Marcador de variável do sistema digitado pelo visitante fica desarmado.
        self::assertStringNotContainsString('@[[segredo]]@', $pagina);
        self::assertStringNotContainsString('@[[resposta]]@', $pagina);
        self::assertStringContainsString('@&#91;&#91;segredo]]', $pagina);
    }

    // ===== C-XSS-002 / C-MODBC-001 / C-MODBC-002: escape no ponto de saída

    public function testEditarUsuarioEscapaTodosOsCamposDoRegistro(): void
    {
        $fonte = self::fonte('modulos/usuarios/usuarios.php');
        foreach (['nome', 'nome_conta', 'email', 'usuario', 'primeiro_nome', 'ultimo_nome', 'nome_do_meio'] as $campo) {
            self::assertStringContainsString("'#{$campo}#',usuarios_html(\${$campo})", $fonte, $campo);
        }
        self::assertStringContainsString("'#nomePai#',usuarios_html(\$usuarios['nome'])", $fonte);
        self::assertStringNotContainsString('"#value#",banco_escape_field($_REQUEST', $fonte);
    }

    public function testHelpersDeEscapeDosModulos(): void
    {
        $script = self::funcao('modulos/usuarios/usuarios.php', 'usuarios_html') . "\n"
            . self::funcao('modulos/perfil-usuario/perfil-usuario.php', 'perfil_usuario_html') . "\n"
            . self::funcao('modulos/forms-submissions/forms-submissions.php', 'forms_submissions_html') . "\n"
            . '$v = "\"><img src=x onerror=1> @[[segredo]]@ & \'";'
            . 'echo json_encode([usuarios_html($v), perfil_usuario_html($v), forms_submissions_html($v), perfil_usuario_html(["x"])]);';
        $saida = $this->rodar($script);

        $esperado = '&quot;&gt;&lt;img src=x onerror=1&gt; @&#91;&#91;segredo]]@ &amp; &#039;';
        self::assertSame([$esperado, $esperado, $esperado, ''], $saida);
    }

    public function testPerfilDeEquipeEPerfilUsuarioEscapamNoPontoDeSaida(): void
    {
        $perfis = self::fonte('modulos/usuarios-perfis/usuarios-perfis.php');
        self::assertMatchesRegularExpression("/'#nome#',str_replace\('\[', '&#91;', htmlspecialchars\(\(string\)\\\$nome, ENT_QUOTES/", $perfis);

        $perfil = self::fonte('modulos/perfil-usuario/perfil-usuario.php');
        foreach (['nome_conta', 'nome', 'email', 'usuario', 'primeiro_nome', 'ultimo_nome', 'nome_do_meio'] as $campo) {
            self::assertStringContainsString("'#{$campo}#',perfil_usuario_html(\${$campo})", $perfil, $campo);
        }
        self::assertStringNotContainsString('"#value#",banco_escape_field($_REQUEST', $perfil);
        self::assertStringContainsString('"#email#",perfil_usuario_html(stripslashes((string)$email))', $perfil);
        self::assertStringContainsString('"#email#",perfil_usuario_html($email)', $perfil);
    }

    // ===== C-CSRF-002: ações AJAX que gravam só em POST

    public function testDashboardRecusaGetNasAcoesQueGravamEAceitaLeitura(): void
    {
        $fonte = self::fonte('modulos/dashboard/dashboard.php');
        $inicio = strpos($fonte, "const DASHBOARD_AJAX_OPCOES_SO_POST");
        self::assertNotFalse($inicio, 'lista de ações só POST ausente');
        $fim = strpos($fonte, ");\n", $inicio);
        $script = substr($fonte, $inicio, $fim + 3 - $inicio) . "\n"
            . self::funcao('modulos/dashboard/dashboard.php', 'dashboard_ajax_metodo_recusar') . "\n"
            . '$r = []; foreach (["lousa-excluir","lousa-salvar","site-toolbar-backup-restore","site-toolbar-save","widgets-layout-publicar","site-toolbar-ia-request","site-toolbar-ia-prompt-del","site-toolbar-page-config-save","salvar-preferencias","demo-package-import"] as $o) { $r["get:".$o] = dashboard_ajax_metodo_recusar($o, "GET"); $r["post:".$o] = dashboard_ajax_metodo_recusar($o, "post"); }'
            . 'foreach (["lousas-listar","lousa-obter","site-toolbar-backups","site-toolbar-ia-init","widgets-catalogo","site-toolbar-render"] as $o) { $r["leitura:".$o] = dashboard_ajax_metodo_recusar($o, "GET"); }'
            . 'echo json_encode($r);';
        foreach ($this->rodar($script) as $chave => $recusado) {
            self::assertSame(str_starts_with($chave, 'get:'), $recusado, $chave);
        }
    }

    public function testOutrosModulosRecusamGetNasAcoesQueGravam(): void
    {
        $script = self::funcao('modulos/forms-submissions/forms-submissions.php', 'forms_submissions_ajax_metodo_recusar') . "\n"
            . self::funcao('modulos/publisher-pages/publisher-pages.php', 'publisher_pages_ajax_metodo_recusar') . "\n"
            . self::funcao('modulos/perfil-usuario/perfil-usuario.php', 'perfil_usuario_ajax_metodo_recusar') . "\n"
            . 'echo json_encode(['
            . 'forms_submissions_ajax_metodo_recusar("update-status","GET"), forms_submissions_ajax_metodo_recusar("reply","HEAD"), forms_submissions_ajax_metodo_recusar("reply","POST"), forms_submissions_ajax_metodo_recusar("listar","GET"),'
            . 'publisher_pages_ajax_metodo_recusar("mover-publicador","GET"), publisher_pages_ajax_metodo_recusar("editor-html-switch","GET"), publisher_pages_ajax_metodo_recusar("mover-publicador","POST"), publisher_pages_ajax_metodo_recusar("listar","GET"),'
            . 'perfil_usuario_ajax_metodo_recusar("GET"), perfil_usuario_ajax_metodo_recusar("POST")]);';
        self::assertSame([true, true, false, false, true, true, false, false, true, false], $this->rodar($script));
    }

    public function testGuardaDeMetodoRodaAntesDoSwitchEmCadaModulo(): void
    {
        $casos = [
            'modulos/dashboard/dashboard.php' => ['dashboard_ajax_metodo_recusar(', "case 'lousa-excluir'"],
            'modulos/forms-submissions/forms-submissions.php' => ['forms_submissions_ajax_metodo_recusar(', "case 'update-status'"],
            'modulos/publisher-pages/publisher-pages.php' => ['publisher_pages_ajax_metodo_recusar(', "case 'mover-publicador'"],
            'modulos/perfil-usuario/perfil-usuario.php' => ['perfil_usuario_ajax_metodo_recusar(', "case 'excluir-conta'"],
        ];
        foreach ($casos as $arquivo => [$guarda, $caso]) {
            $fonte = self::fonte($arquivo);
            $chamada = strpos($fonte, 'if(' . $guarda);
            self::assertNotFalse($chamada, $arquivo . ': guarda não chamada');
            self::assertLessThan(strpos($fonte, $caso), $chamada, $arquivo . ': guarda depois do switch');
            self::assertStringContainsString('http_response_code(405);', substr($fonte, $chamada, 400), $arquivo);
        }
    }

    public function testRestauracaoDeBackupDoLiveEditorVaiPorPost(): void
    {
        $js = self::fonte('modulos/dashboard/dashboard.toolbar.js');
        $inicio = strpos($js, 'function restoreBackup(');
        $corpo = substr($js, $inicio, strpos($js, 'function buildBackupPanel(') - $inicio);
        self::assertStringContainsString("method: 'POST'", $corpo);
        self::assertStringNotContainsString('ajaxJson(url', $corpo);
        self::assertStringNotContainsString("&id=' + encodeURIComponent(id)", $corpo);

        $versao = json_decode(self::fonte('modulos/dashboard/dashboard.json'), true)['versao'];
        self::assertTrue(version_compare($versao, '1.0.35', '>'), 'versão do dashboard sem bump: ' . $versao);
    }

    public function testJsDoUsuarioNaoInterpretaNomeComoHtml(): void
    {
        $js = self::fonte('modulos/usuarios/usuarios.js');
        self::assertStringNotContainsString(".html(firstName)", $js);
        self::assertStringContainsString(".text(firstName)", $js);
        $versao = json_decode(self::fonte('modulos/usuarios/usuarios.json'), true)['versao'];
        self::assertTrue(version_compare($versao, '1.0.2', '>'), 'versão de usuarios sem bump: ' . $versao);
    }

    // ===== C-AUTH-005 (AMARELA): limite de tentativas do segundo fator

    private function scriptTentativas(string $corpo, array $env = []): array
    {
        $modulo = 'modulos/perfil-usuario/perfil-usuario.php';
        $script = '$_ENV = ' . var_export($env, true) . ";\n"
            . '$GLOBALS["sessao"] = []; $GLOBALS["updates"] = [];' . "\n"
            . 'function gestor_sessao_variavel($k, $v = null){ if($v !== null){ $GLOBALS["sessao"][$k] = $v; return; } return $GLOBALS["sessao"][$k] ?? null; }' . "\n"
            . 'function gestor_sessao_variavel_del($k){ unset($GLOBALS["sessao"][$k]); }' . "\n"
            . 'function banco_update_campo($c, $v){ $GLOBALS["updates"][] = [$c, $v]; }' . "\n"
            . 'function banco_update_executar($t, $e){ $GLOBALS["updates"][] = [$t, $e]; }' . "\n"
            . self::funcao($modulo, 'perfil_usuario_2fa_tentativas_max') . "\n"
            . self::funcao($modulo, 'perfil_usuario_2fa_tentativa_registrar') . "\n"
            . self::funcao($modulo, 'perfil_usuario_2fa_falha_registrar') . "\n"
            . $corpo;
        return $this->rodar($script);
    }

    public function testQuintaFalhaEncerraODesafioEDescartaOCodigoPorEmail(): void
    {
        $saida = $this->scriptTentativas(
            '$r = []; for($i = 1; $i <= 6; $i++){ $r[] = perfil_usuario_2fa_falha_registrar("pending_2fa_tentativas", 42); }'
            . 'echo json_encode(["r" => $r, "sessao" => $GLOBALS["sessao"], "updates" => $GLOBALS["updates"]]);'
        );

        self::assertSame([false, false, false, false, true, false], $saida['r']);
        // Depois de esgotar, o contador recomeça (o chamador já encerrou o desafio).
        self::assertSame(['pending_2fa_tentativas' => 1], $saida['sessao']);
        self::assertSame([['two_factor_email_code', ''], ['usuarios', "WHERE id_usuarios='42'"]], $saida['updates']);
    }

    public function testLimiteConfiguravelEZeroDesliga(): void
    {
        $tres = $this->scriptTentativas('$r = []; for($i = 1; $i <= 3; $i++){ $r[] = perfil_usuario_2fa_falha_registrar("t", 1); } echo json_encode($r);', ['AUTH_2FA_MAX_ATTEMPTS' => '3']);
        self::assertSame([false, false, true], $tres);

        $desligado = $this->scriptTentativas('$r = []; for($i = 1; $i <= 20; $i++){ $r[] = perfil_usuario_2fa_falha_registrar("t", 1); } echo json_encode([max($r), $GLOBALS["updates"]]);', ['AUTH_2FA_MAX_ATTEMPTS' => '0']);
        self::assertSame([false, []], $desligado);

        $invalido = $this->scriptTentativas('echo json_encode([perfil_usuario_2fa_tentativas_max()]);', ['AUTH_2FA_MAX_ATTEMPTS' => 'abc']);
        self::assertSame([5], $invalido);
    }

    public function testFluxosDeSegundoFatorUsamOLimite(): void
    {
        $fonte = self::fonte('modulos/perfil-usuario/perfil-usuario.php');
        foreach ([['perfil_usuario_signin_2fa', 'pending_2fa_tentativas', "gestor_redirecionar('signin/')"], ['perfil_usuario_oauth_authenticate_2fa', 'pending_oauth_tentativas', "gestor_redirecionar('oauth-authenticate/')"]] as [$funcao, $chave, $redirect]) {
            $corpo = self::funcao('modulos/perfil-usuario/perfil-usuario.php', $funcao);
            $falha = strpos($corpo, "perfil_usuario_2fa_falha_registrar('" . $chave . "'");
            self::assertNotFalse($falha, $funcao);
            self::assertStringContainsString($redirect, substr($corpo, $falha, 300), $funcao);
        }
        self::assertStringContainsString("gestor_sessao_variavel_del('pending_2fa_tentativas');", self::funcao('modulos/perfil-usuario/perfil-usuario.php', 'perfil_usuario_2fa_limpar_sessao'));
        self::assertStringContainsString("gestor_sessao_variavel_del('pending_oauth_tentativas');", self::funcao('modulos/perfil-usuario/perfil-usuario.php', 'perfil_usuario_oauth_limpar_sessao'));
        unset($fonte);
    }
}
