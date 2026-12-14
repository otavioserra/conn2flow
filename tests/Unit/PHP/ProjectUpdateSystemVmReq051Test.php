<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** REQ-051 / BATCH-053 — TLS local e diagnóstico verboso do updater por API. */
final class ProjectUpdateSystemVmReq051Test extends TestCase
{
    /** REQ-355 / BL-081 substituiu o opt-in inseguro da REQ-051: TLS sempre verificado, CA do ambiente. */
    public function testScriptVerificaTlsSempreComCaDoAmbiente(): void
    {
        $script = $this->source('ai-workspace/en/scripts/projects/update-system.sh');

        self::assertStringNotContainsString('CURL_INSECURE_ARGS', $script);
        self::assertStringNotContainsString('insecure_ssl', $script);
        self::assertStringNotContainsString('\\.local([:/]|$)', $script, 'sem reclassificar .local como inseguro');
        self::assertStringContainsString('. "$SCRIPT_DIR/../lib/api-tls.sh"', $script);
        self::assertStringContainsString('c2f_api_tls_opts "$ENV_FILE" "$PROJECT_TARGET"', $script);
        self::assertStringContainsString('"${C2F_API_TLS_OPTS[@]}"', $script);
        self::assertMatchesRegularExpression('/--insecure\)\s*\n(?:\s*#[^\n]*\n)*\s*log_error "--insecure was removed[^\n]*\n\s*exit 1/', $script);
    }

    public function testFalhaDeTransporteNaoEhEngolidaPeloSetE(): void
    {
        $script = $this->source('ai-workspace/en/scripts/projects/update-system.sh');

        self::assertStringContainsString('2>"$curl_error_file") || API_CURL_EXIT=$?', $script);
        self::assertStringContainsString('log_error "cURL: $API_CURL_ERROR"', $script);
        self::assertStringContainsString('log_error "Response body:"', $script);
        self::assertStringContainsString('HTTP ${API_HTTP_CODE:-unknown}', $script);
    }

    public function testTodosOsPassosHttpUsamDiagnosticoCompartilhado(): void
    {
        $script = $this->source('ai-workspace/en/scripts/projects/update-system.sh');

        foreach (['Starting update session', 'Deploy', 'Database update', 'Finalize'] as $step) {
            self::assertStringContainsString('print_api_failure "' . $step . '"', $script);
        }
    }

    /** REQ-355 / BL-081: a flag `--insecure` falha pedindo `api_ca_file` e não chega mais ao script. */
    public function testComandoPhpRecusaFlagInsecure(): void
    {
        $command = $this->source('cli/src/Commands/ProjectUpdateSystemCommand.php');

        self::assertStringContainsString("hasOption('insecure')", $command);
        self::assertStringNotContainsString("' --insecure'", $command);
        self::assertStringNotContainsString('[--insecure]', $command);
        self::assertMatchesRegularExpression("/hasOption\\('insecure'\\)\\) \\{\\s*\\\$output->error\\([^;]*api_ca_file[^;]*;\\s*return 1;/", $command);
    }

    public function testTemplateDocumentaOptInSeguroPorPadrao(): void
    {
        $template = json_decode(
            $this->source('dev-environment/templates/environment/environment.json'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        self::assertFalse($template['devProjects']['project_ID']['api']['insecure_ssl']);
    }

    private function source(string $relativePath): string
    {
        $path = dirname(CONN2FLOW_GESTOR_ROOT) . '/' . $relativePath;
        self::assertFileExists($path);
        return (string) file_get_contents($path);
    }
}
