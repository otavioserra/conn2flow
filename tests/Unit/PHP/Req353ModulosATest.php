<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * REQ-353 / BATCH-363 — Fase 2, partição Core-A (módulos `admin-*`).
 *
 * C-CSRF-002: cada módulo tem UM ponto de checagem (`<modulo>_ajax_metodo_recusado`) que recusa
 * em GET as ações AJAX que alteram estado. O Core só valida o CSRF em POST, então um link
 * forjado em GET não pode alcançar a gravação.
 *
 * Os módulos terminam em `<modulo>_start()` e abririam a interface se fossem incluídos; as funções
 * PURAS são extraídas do código-fonte e avaliadas com prefixo `req353a_`.
 */
final class Req353ModulosATest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        self::carregarFuncao('modulos/admin-cron/admin-cron.php', 'admin_cron_ajax_metodo_recusado');
        self::carregarFuncao('modulos/admin-plugins/admin-plugins.php', 'admin_plugins_ajax_metodo_recusado');
        self::carregarFuncao('modulos/admin-plugins/admin-plugins.php', 'admin_plugins_curl_tls_opcoes');
        self::carregarFuncao('modulos/admin-atualizacoes/admin-atualizacoes.php', 'admin_atualizacoes_ajax_metodo_recusado');
        self::carregarFuncao('modulos/admin-ia/admin-ia.php', 'admin_ia_ajax_metodo_recusado');
        self::carregarFuncao('modulos/admin-arquivos/admin-arquivos.php', 'admin_arquivos_ajax_metodo_recusado');
        self::carregarFuncao('modulos/admin-environment/admin-environment.php', 'admin_environment_ajax_metodo_recusado');
        self::carregarFuncao('modulos/admin-paginas/admin-paginas.php', 'admin_paginas_ajax_metodo_recusado');
    }

    private static function fonte(string $relativo): string
    {
        return (string) file_get_contents(CONN2FLOW_GESTOR_ROOT . '/' . $relativo);
    }

    private static function carregarFuncao(string $relativo, string $nome): void
    {
        if (function_exists('req353a_' . $nome)) return;
        $fonte = self::fonte($relativo);
        $inicio = strpos($fonte, 'function ' . $nome . '(');
        self::assertNotFalse($inicio, $nome . ' não encontrada em ' . $relativo);
        if (!preg_match('/\n}\r?\n/', $fonte, $m, PREG_OFFSET_CAPTURE, $inicio)) self::fail('fim de ' . $nome);
        $codigo = substr($fonte, $inicio, $m[0][1] + 2 - $inicio);
        eval(preg_replace('/^function ' . preg_quote($nome, '/') . '\(/', 'function req353a_' . $nome . '(', $codigo));
    }

    /** Trecho do `<modulo>_start()` até o primeiro `switch` do ramo AJAX. */
    private static function inicioDoRamoAjax(string $relativo, string $start): string
    {
        $fonte = self::fonte($relativo);
        $inicio = strpos($fonte, 'function ' . $start . '(');
        self::assertNotFalse($inicio, $start . ' não encontrada');
        $ajax = strpos($fonte, 'interface_ajax_iniciar();', $inicio);
        $switch = strpos($fonte, 'switch($_GESTOR[\'ajax-opcao\'])', $inicio);
        self::assertNotFalse($ajax);
        self::assertNotFalse($switch);

        return substr($fonte, $ajax, $switch - $ajax);
    }

    // ===== C-CSRF-002: o ponto de checagem roda antes do despacho

    public static function modulosComGuarda(): array
    {
        return [
            'admin-cron' => ['modulos/admin-cron/admin-cron.php', 'admin_cron_start', 'admin_cron_ajax_metodo_recusado'],
            'admin-plugins' => ['modulos/admin-plugins/admin-plugins.php', 'admin_plugins_start', 'admin_plugins_ajax_metodo_recusado'],
            'admin-atualizacoes' => ['modulos/admin-atualizacoes/admin-atualizacoes.php', 'admin_atualizacoes_start', 'admin_atualizacoes_ajax_metodo_recusado'],
            'admin-ia' => ['modulos/admin-ia/admin-ia.php', 'admin_ia_start', 'admin_ia_ajax_metodo_recusado'],
            'admin-arquivos' => ['modulos/admin-arquivos/admin-arquivos.php', 'admin_arquivos_start', 'admin_arquivos_ajax_metodo_recusado'],
            'admin-environment' => ['modulos/admin-environment/admin-environment.php', 'admin_environment_start', 'admin_environment_ajax_metodo_recusado'],
            'admin-paginas' => ['modulos/admin-paginas/admin-paginas.php', 'admin_paginas_start', 'admin_paginas_ajax_metodo_recusado'],
        ];
    }

    /** @dataProvider modulosComGuarda */
    public function testGuardaRodaAntesDoSwitchEResponde405(string $arquivo, string $start, string $guarda): void
    {
        $trecho = self::inicioDoRamoAjax($arquivo, $start);
        self::assertStringContainsString($guarda . '(', $trecho, 'A checagem precisa vir antes do switch de ajax-opcao.');
        self::assertStringContainsString('http_response_code(405)', $trecho);
        self::assertStringContainsString('return;', $trecho, 'Recusado, o despacho não pode continuar.');
    }

    public function testCronRecusaMutacaoEmGet(): void
    {
        foreach (['sincronizar', 'disparar', 'alternar', 'salvar', 'excluir'] as $opcao) {
            self::assertTrue(req353a_admin_cron_ajax_metodo_recusado($opcao, 'GET'), $opcao);
            self::assertTrue(req353a_admin_cron_ajax_metodo_recusado($opcao, 'HEAD'), $opcao);
            self::assertFalse(req353a_admin_cron_ajax_metodo_recusado($opcao, 'POST'), $opcao);
            self::assertFalse(req353a_admin_cron_ajax_metodo_recusado($opcao, 'post'), $opcao);
        }
        self::assertFalse(req353a_admin_cron_ajax_metodo_recusado('tarefas', 'GET'), 'Leitura segue em GET.');
    }

    public function testPluginsRecusaInstalacaoEmGetMasNaoAConsultaDeStatus(): void
    {
        foreach (['instalar', 'atualizar', 'reprocessar', '', 'desconhecida'] as $acao) {
            self::assertTrue(req353a_admin_plugins_ajax_metodo_recusado('update', 'GET', ['acao' => $acao]), $acao);
            self::assertFalse(req353a_admin_plugins_ajax_metodo_recusado('update', 'POST', ['acao' => $acao]), $acao);
        }
        self::assertTrue(req353a_admin_plugins_ajax_metodo_recusado('update', 'GET', 'lixo'));
        self::assertFalse(req353a_admin_plugins_ajax_metodo_recusado('update', 'GET', ['acao' => 'status']));
        self::assertFalse(req353a_admin_plugins_ajax_metodo_recusado('outra', 'GET', []));
    }

    public function testAtualizacoesSoDeixaStatusEmGet(): void
    {
        foreach (['start', 'deploy', 'db', 'finalize', 'cancel', 'unlock', ''] as $acao) {
            self::assertTrue(req353a_admin_atualizacoes_ajax_metodo_recusado('update', 'GET', ['acao' => $acao]), $acao);
            self::assertFalse(req353a_admin_atualizacoes_ajax_metodo_recusado('update', 'POST', ['acao' => $acao]), $acao);
        }
        // O próprio painel consulta o status por GET (`admin-atualizacoes.js`, `ajax({acao:'status'}, 'GET')`).
        self::assertFalse(req353a_admin_atualizacoes_ajax_metodo_recusado('update', 'GET', ['acao' => 'status']));

        foreach (['choque-resolver', 'choques-resolver-lote', 'auto'] as $opcao) {
            self::assertTrue(req353a_admin_atualizacoes_ajax_metodo_recusado($opcao, 'GET', []), $opcao);
            self::assertFalse(req353a_admin_atualizacoes_ajax_metodo_recusado($opcao, 'POST', []), $opcao);
        }
    }

    public function testIaRecusaMutacaoEmGet(): void
    {
        foreach (['salvar', 'editar', 'testar_conexao', 'excluir', 'ativar', 'desativar', 'salvar_modelos_globais'] as $opcao) {
            self::assertTrue(req353a_admin_ia_ajax_metodo_recusado($opcao, 'GET'), $opcao);
            self::assertFalse(req353a_admin_ia_ajax_metodo_recusado($opcao, 'POST'), $opcao);
        }
        self::assertFalse(req353a_admin_ia_ajax_metodo_recusado('historico_testes', 'GET'));
    }

    public function testArquivosRecusaMutacaoEmGet(): void
    {
        foreach (['uploadFile', 'excluir', 'pasta-criar', 'renomear', 'mover'] as $opcao) {
            self::assertTrue(req353a_admin_arquivos_ajax_metodo_recusado($opcao, 'GET', []), $opcao);
            self::assertFalse(req353a_admin_arquivos_ajax_metodo_recusado($opcao, 'POST', []), $opcao);
        }
        // `categorias-arquivo` lê sem `categorias` e grava com ele.
        self::assertFalse(req353a_admin_arquivos_ajax_metodo_recusado('categorias-arquivo', 'GET', ['caminho' => 'a.png']));
        self::assertTrue(req353a_admin_arquivos_ajax_metodo_recusado('categorias-arquivo', 'GET', ['caminho' => 'a.png', 'categorias' => '']));
        self::assertFalse(req353a_admin_arquivos_ajax_metodo_recusado('categorias-arquivo', 'POST', ['categorias' => '1']));
        foreach (['navegar', 'miniaturas'] as $leitura) {
            self::assertFalse(req353a_admin_arquivos_ajax_metodo_recusado($leitura, 'GET', []), $leitura);
        }
    }

    public function testEnvironmentRecusaMutacaoETesteExternoEmGet(): void
    {
        $mutacoes = ['salvar', 'testar-recaptcha', 'testar-turnstile', 'testar-recaptcha-v2', 'testar-email',
            'testar-paypal', 'testar-oauth', 'rotacionar-jwt', 'navegador-autorizar', 'navegador-revogar',
            'navegador-revogar-todos'];
        foreach ($mutacoes as $opcao) {
            self::assertTrue(req353a_admin_environment_ajax_metodo_recusado($opcao, 'GET'), $opcao);
            self::assertFalse(req353a_admin_environment_ajax_metodo_recusado($opcao, 'POST'), $opcao);
        }
        self::assertFalse(req353a_admin_environment_ajax_metodo_recusado('buscar-perfis', 'GET'));
        self::assertFalse(req353a_admin_environment_ajax_metodo_recusado('opcao', 'GET'));
    }

    public function testPaginasRecusaTrocaDoEditorEmGet(): void
    {
        self::assertTrue(req353a_admin_paginas_ajax_metodo_recusado('editor-html-switch', 'GET'));
        self::assertFalse(req353a_admin_paginas_ajax_metodo_recusado('editor-html-switch', 'POST'));
        self::assertFalse(req353a_admin_paginas_ajax_metodo_recusado('listar', 'GET'));
    }

    // ===== Os clientes legítimos já usam POST nas mutações (o 405 não pode quebrar o painel)

    public function testJsDosModulosEnviaMutacoesPorPost(): void
    {
        $cron = self::fonte('modulos/admin-cron/admin-cron.js');
        self::assertMatchesRegularExpression('/function chamar\([\s\S]{0,800}method:\s*\'POST\'/', $cron);

        $plugins = self::fonte('modulos/admin-plugins/admin-plugins.js');
        self::assertMatchesRegularExpression('/type:\s*\'POST\'[\s\S]{0,200}ajaxOpcao:\s*\'update\'/', $plugins);

        $atualizacoes = self::fonte('modulos/admin-atualizacoes/admin-atualizacoes.js');
        // O único GET explícito do atualizador é a consulta de status.
        self::assertSame(2, preg_match_all("/'GET'/", $atualizacoes));
        self::assertSame(2, preg_match_all("/acao:\s*'status',\s*sid:\s*currentSid\s*\},\s*'GET'\)/", $atualizacoes));

        $ia = self::fonte('modulos/admin-ia/admin-ia.js');
        self::assertSame(0, preg_match_all("/type:\s*'GET'/i", $ia));

        $environment = self::fonte('modulos/admin-environment/admin-environment.js');
        self::assertSame(0, preg_match_all("/type:\s*'GET'/i", $environment));

        $arquivos = self::fonte('modulos/admin-arquivos/admin-arquivos.js');
        self::assertSame(0, preg_match_all("/type:\s*'GET'/i", $arquivos));
    }

    public function testFormularioDeTesteDePluginsEhPost(): void
    {
        foreach (['pt-br', 'en'] as $idioma) {
            $html = self::fonte('modulos/admin-plugins/resources/' . $idioma . '/pages/admin-plugins-teste/admin-plugins-teste.html');
            self::assertSame(3, preg_match_all('/<form[^>]*method="post"/i', $html), $idioma);
        }
        $php = self::fonte('modulos/admin-plugins/admin-plugins.php');
        self::assertMatchesRegularExpression("/function admin_plugins_teste\(\)\{[\s\S]{0,600}REQUEST_METHOD[\s\S]{0,80}'POST'/", $php);
    }

    // ===== C-MODA-001: id da tela de execução de plugin escapado

    public function testExecutarPluginEscapaOIdNaConsulta(): void
    {
        $php = self::fonte('modulos/admin-plugins/admin-plugins.php');
        $inicio = strpos($php, 'function admin_plugins_executar(){');
        $fim = strpos($php, 'function admin_plugins_interfaces_padroes(');
        $corpo = substr($php, $inicio, $fim - $inicio);
        self::assertStringNotContainsString("'='\".\$id.\"'\"", $corpo);
        self::assertStringContainsString('banco_escape_field((string)$id)', $corpo);
        // C-MODA-002: os campos do registro entram escapados no componente.
        self::assertStringContainsString("'#nome#',\$esc(\$plugin_data['nome'])", $corpo);
    }

    // ===== C-TLS-002: verificação de certificado ligada por padrão no gerenciador de plugins

    public function testPluginsVerificaCertificadoPorPadrao(): void
    {
        $opcoes = req353a_admin_plugins_curl_tls_opcoes(false, '');
        self::assertTrue($opcoes[CURLOPT_SSL_VERIFYPEER]);
        self::assertSame(2, $opcoes[CURLOPT_SSL_VERIFYHOST]);
        self::assertSame(CURLPROTO_HTTPS, $opcoes[CURLOPT_PROTOCOLS]);
        self::assertSame(CURLPROTO_HTTPS, $opcoes[CURLOPT_REDIR_PROTOCOLS]);
        self::assertArrayHasKey(CURLOPT_CONNECTTIMEOUT, $opcoes);
        self::assertArrayNotHasKey(CURLOPT_CAINFO, $opcoes);
    }

    public function testPluginsAceitaCaBundleEOptOutExplicito(): void
    {
        $comBundle = req353a_admin_plugins_curl_tls_opcoes(false, '/etc/ssl/ca.pem');
        self::assertSame('/etc/ssl/ca.pem', $comBundle[CURLOPT_CAINFO]);
        self::assertTrue($comBundle[CURLOPT_SSL_VERIFYPEER]);

        $inseguro = req353a_admin_plugins_curl_tls_opcoes(true, '');
        self::assertFalse($inseguro[CURLOPT_SSL_VERIFYPEER]);
        self::assertSame(0, $inseguro[CURLOPT_SSL_VERIFYHOST]);
        // Mesmo no opt-out o canal continua restrito a HTTPS.
        self::assertSame(CURLPROTO_HTTPS, $inseguro[CURLOPT_PROTOCOLS]);
    }

    public function testChamadasCurlDosPluginsUsamAsOpcoesCentrais(): void
    {
        $php = self::fonte('modulos/admin-plugins/admin-plugins.php');
        self::assertSame(0, preg_match_all('/CURLOPT_SSL_VERIFYPEER\s*=>\s*false/', $php));
        self::assertSame(3, preg_match_all('/curl_setopt_array\(\$ch, admin_plugins_curl_tls\(\) \+ \[/', $php));
        self::assertSame(3, preg_match_all('/curl_setopt_array\(/', $php), 'Toda chamada cURL do módulo passa pelas opções TLS.');
        self::assertSame(0, preg_match('/CURLOPT_UNRESTRICTED_AUTH\s*(=>|,)/', $php), 'O token não pode seguir para outro host.');
    }
}
