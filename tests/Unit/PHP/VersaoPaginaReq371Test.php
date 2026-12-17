<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/** REQ-371 (1.4): conteúdo igual no banco nunca rebaixa a `versao` (página raiz: 19 → 9 na 3.3.0). */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class VersaoPaginaReq371Test extends TestCase
{
    public static function caminhos(): iterable
    {
        yield 'core, chave natural' => ['atualizacoes/atualizacoes-banco-de-dados.php', 'natural'];
        yield 'core, linha sem idioma' => ['atualizacoes/atualizacoes-banco-de-dados.php', 'fallback'];
        yield 'core, pk' => ['atualizacoes/atualizacoes-banco-de-dados.php', 'pk'];
        yield 'plugin' => ['plugins/atualizacao-plugin-banco-de-dados.php', 'natural'];
    }

    #[DataProvider('caminhos')]
    public function testVersionOnlyDropsWhenStoredContentChanges(string $script, string $modo): void
    {
        define('SDD_NO_AUTORUN', true);
        require_once CONN2FLOW_GESTOR_ROOT . '/controladores/' . $script;
        $dir = sys_get_temp_dir() . '/req371-' . bin2hex(random_bytes(6));
        mkdir($dir);
        file_put_contents($dir . '/schema-metadata.json', json_encode(['tables' => ['paginas' => [
            'nome' => 'paginas', 'id' => 'id', 'id_numerico' => 'id_paginas', 'strategy' => $modo === 'pk' ? 'pk' : 'natural_key',
            'natural_key_columns' => ['language', 'modulo', 'id'], 'preserve_on_user_modified' => ['html', 'css'], 'insert_only' => false,
        ]]]));
        $GLOBALS['DB_DATA_DIR'] = $dir . '/';
        $GLOBALS['CLI_OPTS'] = ['orphans-mode' => 'ignore'];
        if (function_exists('schemaMetadata')) schemaMetadata(true);
        $pdo = new Req371Pdo('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('CREATE TABLE paginas (id_paginas INTEGER PRIMARY KEY, id TEXT, language TEXT, modulo TEXT, html TEXT, css TEXT,
            html_updated TEXT, css_updated TEXT, system_updated INTEGER, user_modified INTEGER, versao INTEGER, checksum TEXT, linguagem_codigo TEXT)');

        // [user_modified, html do pacote, versao do pacote] => [html, versao, html_updated, updated]
        $casos = [
            'protegida, pacote com outro html' => [[1, 'sistema', 9], ['no ar', 19, 'sistema', 1]],
            'html idêntico' => [[0, 'no ar', 9], ['no ar', 19, null, 0]],
            'html idêntico, versão maior entra' => [[0, 'no ar', 20], ['no ar', 20, null, 1]],
            'html diferente segue a versão do pacote' => [[0, 'sistema', 9], ['sistema', 9, null, 1]],
        ];
        try {
            foreach ($casos as $nome => [[$protegida, $html, $versao], [$htmlFinal, $versaoFinal, $espelho, $atualizadas]]) {
                $pdo->exec('DELETE FROM paginas');
                // Linha sem `language` (só o apelido legado) entra pelo índice de recuperação.
                [$idioma, $legado] = $modo === 'fallback' ? ['', 'en'] : ['pt-br', ''];
                $pdo->exec("INSERT INTO paginas VALUES (7, 'raiz', '$idioma', '', 'no ar', '', NULL, NULL, 0, $protegida, 19, 'c', '$legado')");
                $linha = ['id' => 'raiz', 'language' => 'pt-br', 'modulo' => '', 'html' => $html, 'css' => null, 'html_updated' => null,
                    'versao' => $versao, 'checksum' => 'c', 'linguagem_codigo' => $legado];
                if ($html === 'no ar') $linha['css'] = '';
                if ($espelho === null) unset($linha['html_updated']);
                if ($modo === 'pk') $linha['id_paginas'] = 7;
                if ($modo === 'fallback') $atualizadas = 1; // o idioma que faltava é sempre preenchido
                ob_start();
                try { $r = sincronizarTabela($pdo, 'paginas', [$linha], false); } finally { ob_end_clean(); }
                $db = $pdo->query('SELECT * FROM paginas')->fetchAll(PDO::FETCH_ASSOC);
                self::assertCount(1, $db, $nome);
                self::assertSame($htmlFinal, $db[0]['html'], $nome);
                self::assertSame($versaoFinal, (int)$db[0]['versao'], $nome);
                if (str_starts_with($script, 'atualizacoes/')) self::assertSame($espelho, $db[0]['html_updated'], $nome);
                self::assertSame($atualizadas, $r['updated'], $nome);
            }
        } finally {
            unlink($dir . '/schema-metadata.json');
            rmdir($dir);
        }
    }
}

final class Req371Pdo extends PDO
{
    public function query(string $query, ?int $fetchMode = null, mixed ...$args): PDOStatement|false
    {
        if (preg_match('/^SHOW COLUMNS FROM `([a-z0-9_]+)`$/', $query, $m)) $query = "SELECT name AS Field FROM pragma_table_info('" . $m[1] . "')";
        return $fetchMode === null ? parent::query($query) : parent::query($query, $fetchMode, ...$args);
    }
}
