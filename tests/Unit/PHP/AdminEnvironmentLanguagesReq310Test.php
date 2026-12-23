<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class AdminEnvironmentLanguagesReq310Test extends TestCase
{
    private string $root;
    private array $previousGestor;

    protected function setUp(): void
    {
        global $_GESTOR;
        $this->previousGestor = $_GESTOR;
        $_GESTOR['ajax'] = true;
        $_GESTOR['ajax-opcao'] = 'test-bootstrap';
        $_GESTOR['bibliotecas-dados']['interface'] = ['interface.php'];
        $_GESTOR['bibliotecas-dados']['html'] = ['html.php'];
        require_once CONN2FLOW_GESTOR_ROOT . '/vendor/autoload.php';
        require_once CONN2FLOW_GESTOR_ROOT . '/modulos/admin-environment/admin-environment.php';

        $this->root = sys_get_temp_dir() . '/c2f-languages-' . bin2hex(random_bytes(8));
        mkdir($this->root . '/resources', 0700, true);
        mkdir($this->root . '/project/resources', 0700, true);
        $_GESTOR['ROOT_PATH'] = $this->root . '/';
        $_GESTOR['AUTH_PATH_SERVER'] = $this->root . '/';
        $_GESTOR['modulo-id'] = 'admin-environment';
        $_GESTOR['languages'] = ['pt-br', 'en'];
    }

    protected function tearDown(): void
    {
        global $_GESTOR;
        $_GESTOR = $this->previousGestor;
        foreach (['/.env', '/.env.lock', '/resources/resources.map.php', '/project/resources/resources.map.php'] as $file) {
            if (is_file($this->root . $file)) {
                unlink($this->root . $file);
            }
        }
        foreach (['/project/resources', '/project', '/resources', ''] as $dir) {
            rmdir($this->root . $dir);
        }
    }

    public function testRuntimeNormalizesLanguagesAndKeepsTheDefault(): void
    {
        self::assertSame(['en', 'pt-br', 'es-mx'], idiomas_ativos_normalizar(' EN, pt-BR , en,, es-MX, !bad ', 'PT-BR'));
        self::assertSame(['en', 'es'], idiomas_ativos_normalizar('en', ' ES '));
        self::assertSame(['pt-br'], idiomas_ativos_normalizar('', ''));
        self::assertSame(['pt-br'], idiomas_ativos_normalizar(',,,', 'invalid'));

        $previous = $_ENV;
        try {
            unset($_ENV['LANGUAGES']);
            self::assertSame('', admin_environment_env_read()['LANGUAGES']);
            self::assertSame(['en'], idiomas_ativos_normalizar($_ENV['LANGUAGES'] ?? '', 'en'));
        } finally {
            $_ENV = $previous;
        }
    }

    public function testCatalogMergesCoreProjectAndActiveCodesInOrder(): void
    {
        file_put_contents($this->root . '/resources/resources.map.php', '<?php return ' . var_export([
            'languages' => ['pt-br' => ['name' => 'Português'], 'en' => ['name' => 'English'], 'broken!' => []],
        ], true) . ';');
        $expected = ['pt-br' => 'Português', 'en' => 'English', 'fr' => ''];
        self::assertSame($expected, admin_environment_language_catalog($this->root, ['en', 'fr']));

        $projectMap = $this->root . '/project/resources/resources.map.php';
        file_put_contents($projectMap, '<?php return false;');
        self::assertSame($expected, admin_environment_language_catalog($this->root, ['en', 'fr']));

        file_put_contents($projectMap, '<?php return ' . var_export([
            'languages' => ['EN' => ['name' => 'Duplicate'], 'es' => ['name' => 'Español']],
        ], true) . ';');
        self::assertSame(['pt-br' => 'Português', 'en' => 'English', 'es' => 'Español', 'fr' => ''],
            admin_environment_language_catalog($this->root, ['en', 'fr']));
    }

    public function testLabelPrefersTranslationThenMapNameThenCode(): void
    {
        $translated = static fn(string $id) => ['language-label-es' => 'Espanhol'][$id] ?? $id;
        self::assertSame('Espanhol', idiomas_rotulo('es', $translated, 'Español'));
        self::assertSame('English', idiomas_rotulo('en', $translated, 'English'));
        self::assertSame('fr', idiomas_rotulo('fr', $translated));
        self::assertSame('French', idiomas_rotulo('fr', static fn() => ' ', 'French'));
    }

    public function testEnvWritePreservesNearbyKeysCommentsAndLineEndings(): void
    {
        $path = $this->root . '/.env';
        $original = "\xEF\xBB\xBF# Header\r\n"
            . "export LANGUAGES = 'en'  # active\r\n"
            . "LANGUAGE_DEFAULT=pt-br\r\nLANGUAGE_COOKIE=example\n"
            . "LANGUAGE_WIDGET_ACTIVE=true\r\nLANGUAGE_AUTO_DETECT=false\r\n"
            . "UNRELATED=\"first\r\nLANGUAGES=fr\r\nlast\"\r\n"
            . "# LANGUAGES=ignored\r\nOTHER = 'a # b'";
        file_put_contents($path, $original);
        self::assertTrue(admin_environment_env_write(['LANGUAGES' => 'pt-br,en,es']));
        self::assertSame(str_replace("'en'  # active", 'pt-br,en,es  # active', $original), file_get_contents($path));

        $legacy = "# Legacy without a list\r\nLANGUAGE_DEFAULT=en";
        file_put_contents($path, $legacy);
        self::assertTrue(admin_environment_env_write(['LANGUAGES' => 'en,es']));
        self::assertSame($legacy . "\r\nLANGUAGES=en,es\r\n", file_get_contents($path));
        self::assertFalse(admin_environment_env_write(['LANGUAGES' => ['en']]));
        self::assertSame($legacy . "\r\nLANGUAGES=en,es\r\n", file_get_contents($path));
    }

    public function testSubmittedLanguagesMustBeKnownAndIncludeTheSelectedDefault(): void
    {
        $active = ['pt-br', 'en'];
        $catalog = ['pt-br' => 'Português', 'en' => 'English', 'es' => 'Español'];
        $validate = static fn(array $input) => admin_environment_language_settings($input, $active, 'pt-br', $catalog);

        foreach (['', [], ['en', []], ['PT-BR', 'fr'], "pt-br,es\r\nOTHER=1", "pt-br,es\n"] as $invalid) {
            self::assertSame(['error' => 'languages-invalid'], $validate(['languages' => $invalid]));
        }
        self::assertSame(['error' => 'language-default-invalid'], $validate(['language_default' => 'fr']));
        self::assertSame(['error' => 'language-default-required'], $validate(['languages' => 'en']));
        self::assertSame(['error' => 'language-default-required'], $validate(['language_default' => 'es']));
        self::assertSame(['LANGUAGES' => 'en,es', 'LANGUAGE_DEFAULT' => 'es'],
            $validate(['languages' => [' EN ', 'Es', 'en'], 'language_default' => ' ES ']));
        self::assertSame(['LANGUAGES' => 'pt-br,en', 'LANGUAGE_DEFAULT' => 'en'], $validate(['language_default' => 'en']));
    }

    public function testAjaxRejectsWithoutWritingAndSavesAValidDefaultChange(): void
    {
        global $_GESTOR;
        $previousPost = $_POST;
        $previousRequest = $_REQUEST;
        $previousServer = $_SERVER;
        $path = $this->root . '/.env';
        $original = "LANGUAGES=pt-br,en\nLANGUAGE_DEFAULT=pt-br\nOTHER=example\n";
        file_put_contents($path, $original);
        $_GESTOR['variaveis']['admin-environment'] = [
            'language-default-required' => 'O idioma padrão deve permanecer ativo.',
            'save-success' => 'Configurações salvas.',
        ];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $GLOBALS['_CONFIG']['usuario-hash-password'] = 'segredo-de-teste';
        require_once dirname(__DIR__, 2) . '/Fixtures/AmbienteFormulario.php';
        try {
            $_POST = AmbienteFormulario::salvar(['languages' => 'en', 'language_default' => 'pt-br', 'site_name' => 'Ignored'], admin_environment_versoes());
            admin_environment_ajax_salvar();
            self::assertSame([
                'status' => 'error', 'code' => 'language-default-required', 'message' => 'O idioma padrão deve permanecer ativo.',
            ], $_GESTOR['ajax-json']);
            self::assertSame($original, file_get_contents($path));
            self::assertFileDoesNotExist($path . '.lock');

            $_POST = AmbienteFormulario::salvar(['languages' => 'en', 'language_default' => 'en'], admin_environment_versoes());
            admin_environment_ajax_salvar();
            self::assertSame('success', $_GESTOR['ajax-json']['status']);
            self::assertSame("LANGUAGES=en\nLANGUAGE_DEFAULT=en\nOTHER=example\n", file_get_contents($path));
        } finally {
            $_POST = $previousPost;
            $_REQUEST = $previousRequest;
            $_SERVER = $previousServer;
        }
    }
}
