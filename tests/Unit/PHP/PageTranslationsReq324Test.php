<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class PageTranslationsReq324Test extends TestCase
{
    public function testBuscaPorIdComFallbackPorIdioma(): void
    {
        $library = var_export(CONN2FLOW_GESTOR_ROOT . '/bibliotecas/gestor.php', true);
        $fixture = <<<'PHP'
            $db = new PDO('sqlite::memory:');
            $db->sqliteCreateFunction('NOW', static fn () => '2026-12-02 00:00:00');
            $db->exec("CREATE TABLE paginas (id TEXT, language TEXT, caminho TEXT, status TEXT,
                tipo TEXT, visivel INTEGER, data_publicacao_inicio TEXT, data_publicacao_fim TEXT)");
            $db->exec("INSERT INTO paginas VALUES
                ('data-deletion','pt-br','exclusao-de-dados/','A','pagina',1,NULL,NULL),
                ('data-deletion','en','data-deletion/','A','pagina',1,NULL,NULL),
                ('outro-id','en','exclusao-de-dados/','A','pagina',1,NULL,NULL),
                ('legacy','es','exclusao-de-dados/','A','pagina',1,NULL,NULL),
                ('data-deletion','fr','prive/','A','pagina',0,NULL,NULL),
                ('data-deletion','de','entwurf/','A','pagina',1,'2027-01-01',NULL),
                ('data-deletion','it','inattivo/','I','pagina',1,NULL,NULL),
                ('data-deletion','nl','disabled-language/','A','pagina',1,NULL,NULL)");
            $queries = [];
            function banco_campos_virgulas($fields) { return implode(',', $fields); }
            function banco_escape_field($value) { return str_replace("'", "''", $value); }
            function banco_select_name($fields, $table, $where) {
                global $db, $queries;
                $queries[] = $where;
                return $db->query("SELECT $fields FROM $table $where")->fetchAll(PDO::FETCH_ASSOC);
            }
            $base = 'https://example.test/site/';
            $id = 'data-deletion';
            $urls = gestor_pagina_traducoes($id, 'exclusao-de-dados/', 'pt-br',
                ['pt-br','en','es','fr','de','it'], 'pt-br', $base);
            echo json_encode([$urls, $queries]);
            PHP;

        $process = proc_open([PHP_BINARY], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        fwrite($pipes[0], "<?php\nrequire $library;\n" . $fixture);
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($process), $errors . $output);
        [$urls, $queries] = json_decode($output, true, 512, JSON_THROW_ON_ERROR);

        self::assertSame([
            'pt-br' => 'https://example.test/site/exclusao-de-dados/',
            'en' => 'https://example.test/site/en/data-deletion/',
            'es' => 'https://example.test/site/es/exclusao-de-dados/',
        ], $urls);
        self::assertCount(2, $queries);
        self::assertStringStartsWith("WHERE id='data-deletion' AND language IN", $queries[0]);
        self::assertStringStartsWith("WHERE caminho='exclusao-de-dados/' AND language IN ('es','fr','de','it')", $queries[1]);
    }

    public function testHreflangCompletaApenasIdiomasAusentes(): void
    {
        $urls = [
            'pt-br' => 'https://example.test/exclusao-de-dados/',
            'en' => 'https://example.test/en/data-deletion/',
            'es' => 'https://example.test/es/eliminacion-de-datos/',
        ];
        $html = '<link HREFLANG=EN href="https://example.test/en/data-deletion/" rel="ALTERNATE">'
            . '<link rel=canonical hreflang=es href="/">';

        self::assertSame([
            '<link rel="alternate" hreflang="pt-br" href="https://example.test/exclusao-de-dados/">',
            '<link rel="alternate" hreflang="es" href="https://example.test/es/eliminacion-de-datos/">',
        ], gestor_pagina_hreflang_tags($urls, $html));
        self::assertSame([], gestor_pagina_hreflang_tags(['en' => $urls['en']], ''));
    }
}
