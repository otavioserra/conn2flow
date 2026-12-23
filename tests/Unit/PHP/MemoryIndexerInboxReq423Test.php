<?php

declare(strict_types=1);

use Conn2Flow\Cli\Support\Memory\Indexer;
use Conn2Flow\Cli\Support\Memory\ReceiptsIndex;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once CONN2FLOW_ROOT . '/cli/src/Support/Memory/IndexBusy.php';
require_once CONN2FLOW_ROOT . '/cli/src/Support/Memory/ReceiptsIndex.php';
require_once CONN2FLOW_ROOT . '/cli/src/Support/Memory/Indexer.php';

/** REQ-423: c2f memory:index and memory:set keep the Hub's list of receipts. Expected bytes come from mdd_client. */
final class MemoryIndexerInboxReq423Test extends TestCase
{
    private const NOTE = "\nNota: revisão ✅ [guia](https://example.com/a.json).\n";
    private const LIST = "# Review inbox\n\n- [a](a.json)\n- [b](b.json)\n";
    private const TABLE = "| ID | Title | Executive summary | Relative link | Status |\n| --- | --- | --- | --- | --- |\n";

    private string $root;
    private string $inbox;
    private string $index;
    /** @var list<string> */
    private array $warnings = [];

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/c2f-memory-req423-' . bin2hex(random_bytes(6));
        $this->inbox = $this->root . '/memory/raw/inbox';
        $this->index = $this->inbox . '/index.md';
        mkdir($this->inbox, 0777, true);
        file_put_contents($this->inbox . '/a.json', "\xFF not JSON");
        file_put_contents($this->inbox . '/b.json', '{}');
    }

    protected function tearDown(): void
    {
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->root, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        @chmod($this->index, 0666); // Windows does not delete read-only files.
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->root);
    }

    /**
     * No real waiting. $onRead runs before each reading of the inbox index (1 = first;
     * the second is the check right before the replacement) and may return false: denied.
     */
    private function indexer(?Closure $onRead = null): Indexer
    {
        $readings = 0;
        $reader = function (string $path) use ($onRead, &$readings): string|false {
            if ($onRead && basename($path) === 'index.md' && $onRead(++$readings) === false) {
                return false;
            }
            return @file_get_contents($path);
        };
        return new Indexer($this->root, new ReceiptsIndex($reader, static fn() => null, function (string $message): void {
            $this->warnings[] = $message;
        }));
    }

    /** @return array<string, array{string, string}> */
    public static function indexes(): array
    {
        $region = "<!-- mdd:index:start -->\n" . self::TABLE . "| x | x | See source | [source](<x.json>) | indexed |\n<!-- mdd:index:end -->\n";
        $front = "---\nowner: x\nnote: |\n\n\n  text\n---\n";
        $annotated = "# Review inbox\n\n- [a](a.json) — lido\n  - detalhe\n- [gone](gone.json) — tratado\n\n```\n- [b](b.json)\n```\n";
        return [
            'notes below a stale list' => ["# Review inbox\n\n- [a](a.json)\n- [gone](gone.json)\n" . self::NOTE, self::LIST . self::NOTE],
            'annotated entries' => [$annotated, str_replace("inbox\n\n", "inbox\n\n- [b](b.json)\n", $annotated)],
            'BOM and CRLF' => ["\xEF\xBB\xBF# Review inbox\r\n\r\nMinha.\r\n", "\xEF\xBB\xBF# Review inbox\r\n\r\n- [a](a.json)\r\n- [b](b.json)\r\n\r\nMinha.\r\n"],
            'table of the previous c2f' => ["# Index — inbox\n\n" . self::TABLE . "| N | N | s | [source](<n.md>) | READY |\n\n## Directories\n\n- [x](<x/index.md>)\n", self::LIST],
            'table with a note' => ["# Index — inbox\n\n" . self::TABLE . self::NOTE, self::LIST . self::NOTE],
            'marked region' => [self::LIST . "\n## Minhas\n\nTexto.\n\n" . $region, self::LIST . "\n## Minhas\n\nTexto.\n\n"],
            'no title' => ["Solta.\n", self::LIST . "\nSolta.\n"],
            // mdd_client puts the title before the closing delimiter here, and repeats it at each attempt.
            'frontmatter with blank lines' => [$front . "Solta.\n", $front . self::LIST . "\nSolta.\n"],
        ];
    }

    #[DataProvider('indexes')]
    public function testIndexKeepsEveryHandwrittenByte(string $before, string $expected): void
    {
        file_put_contents($this->index, $before);
        $this->indexer()->index(); // Global route.
        self::assertSame($expected, file_get_contents($this->index));
        $this->indexer()->index('memory/raw/inbox');
        self::assertSame($expected, file_get_contents($this->index));
        self::assertSame([], $this->warnings);
    }

    public function testNamesThatWouldBreakMarkdownMakeOneEntryEach(): void
    {
        $names = ['a [b](c).json', "ac\u{327}ão.json", 'ação.json', "line\nbreak.json", 'x y.json', '日本.json'];
        $list = "# Review inbox\n\n- [a &#91;b&#93;(c)](<a%20%5Bb%5D%28c%29.json>)\n- [ac&#807;ão](<ac%CC%A7%C3%A3o.json>)\n"
            . "- [ação](ação.json)\n- [line break](<line%0Abreak.json>)\n- [x y](<x%20y.json>)\n- [日本](日本.json)\n";
        $raw = "# Review inbox\n\n" . implode("\n", array_map(static fn($name) => '- [' . substr($name, 0, -5) . "]($name)", $names)) . "\n";
        self::assertSame($list, ReceiptsIndex::render($names, null));
        self::assertSame($list, ReceiptsIndex::render($names, $raw)); // As old producers wrote them.
        self::assertSame($list, ReceiptsIndex::render($names, $list));
    }

    public function testOnlyTheRepositoryInboxIsSpecial(): void
    {
        $other = $this->root . '/memory/other/raw/inbox';
        mkdir($other, 0777, true);
        file_put_contents($other . '/x.json', '{}');
        file_put_contents($other . '/n.md', "# N-1 — T\n\ns\n");
        $this->indexer()->index('memory/other/raw/inbox');
        self::assertSame("# Index — inbox\n\n" . self::TABLE . "| N-1 | N-1 — T | s | [source](<n.md>) | indexed |\n", file_get_contents($other . '/index.md'));
    }

    public function testMemoryIndexKeepsTheThematicFolderCatalog(): void
    {
        $documents = [
            'index.md' => "# x\n", 'n.md' => "# N\n", 'raw/index.md' => "# Raw\n",
            'b c/README.md' => "# Ação | b\n", 'b c/index.md' => "# Menos\n", 'b c/sub/index.md' => "---\ntitle: \"Do YAML\"\n---\n# H\n",
            'B/Índice/readme.md' => "# Caixa errada\n", 'archive/index.md' => "# A\n", 'raw/archive-1/index.md' => "# A\n", '.git/index.md' => "# A\n",
        ];
        foreach ($documents as $name => $content) {
            $path = $this->root . '/memory/' . $name;
            is_dir(dirname($path)) || mkdir(dirname($path), 0777, true);
            file_put_contents($path, $content);
        }
        $catalog = "\n## Catálogo de Pastas Temáticas / Thematic Folder Catalog\n\n| Folder | Purpose |\n| --- | --- |\n"
            . "| [b c](<b%20c/README.md>) | Ação &#124; b |\n| [b c/sub](<b%20c/sub/index.md>) | Do YAML |\n| [raw](<raw/index.md>) | Raw |\n";
        $this->indexer()->index('memory');
        self::assertStringEndsWith($catalog, file_get_contents($this->root . '/memory/index.md'));
        $this->indexer()->set('memory/n.md', ['status' => 'READ']);
        $index = file_get_contents($this->root . '/memory/index.md');
        self::assertStringEndsWith($catalog, $index);
        self::assertStringContainsString('| READ |', $index);
    }

    public function testUnreadableFolderDocumentDoesNotStopTheOtherIndexes(): void
    {
        foreach (['', 'tema/', 'zz/'] as $folder) {
            is_dir($this->root . '/memory/' . $folder) || mkdir($this->root . '/memory/' . $folder);
            file_put_contents($this->root . '/memory/' . $folder . 'index.md', $folder === 'tema/' ? "# Cr\xE9dito\n" : "# x\n");
        }
        $this->indexer()->index();
        self::assertStringContainsString("| [tema](<tema/index.md>) | index |\n| [zz](<zz/index.md>) | x |\n", file_get_contents($this->root . '/memory/index.md'));
        foreach (['tema', 'zz'] as $folder) {
            self::assertSame("# Index — $folder\n\n" . self::TABLE, file_get_contents($this->root . "/memory/$folder/index.md"));
        }
        self::assertCount(1, $this->warnings);
        self::assertStringContainsString('tema', $this->warnings[0]);
    }

    public function testReadOnlyIndexLeavesNoTemporaryFile(): void
    {
        file_put_contents($this->index, "# Review inbox\n");
        chmod($this->index, 0444);
        try {
            $this->indexer()->index('memory/raw/inbox');
            self::markTestSkipped('Here a read-only file can be replaced.');
        } catch (RuntimeException $error) {
            self::assertStringContainsString('Cannot replace', $error->getMessage());
        }
        self::assertSame(['a.json', 'b.json', 'index.md'], array_values(array_diff(scandir($this->inbox), ['.', '..'])));
    }

    public function testSetInsideTheInbox(): void
    {
        file_put_contents($this->inbox . '/n.md', "# N\n");
        file_put_contents($this->index, "# Review inbox\n" . self::NOTE);
        $this->indexer()->set('memory/raw/inbox/n.md', ['status' => 'READ']);
        self::assertSame(self::LIST . self::NOTE, file_get_contents($this->index));
        self::assertSame('READ', $this->indexer()->get('memory/raw/inbox/n.md', 'status'));
        $this->indexer()->set('memory/raw/inbox/index.md', ['owner' => 'eu']);
        self::assertStringEndsWith("owner: \"eu\"\n---\n" . self::LIST . self::NOTE, file_get_contents($this->index));
    }

    /** @return array<string, array{string, bool}> */
    public static function failures(): array
    {
        return ['index is not UTF-8' => ["\xFF\xFE nota", false], 'access denied' => ["# Review inbox\n", true]];
    }

    #[DataProvider('failures')]
    public function testSetRestoresTheDocumentWhenTheIndexCannotBeWritten(string $index, bool $denied): void
    {
        file_put_contents($this->inbox . '/n.md', "# N\n");
        file_put_contents($this->index, $index);
        try {
            $this->indexer(static fn() => !$denied)->set('memory/raw/inbox/n.md', ['status' => 'READ']);
            self::fail('Expected the index failure to be reported');
        } catch (RuntimeException $error) {
            self::assertStringContainsString($denied ? 'Cannot read' : 'not UTF-8', $error->getMessage());
        }
        self::assertSame("# N\n", file_get_contents($this->inbox . '/n.md'));
        self::assertSame($index, file_get_contents($this->index));
        self::assertSame(['a.json', 'b.json', 'index.md', 'n.md'], array_values(array_diff(scandir($this->inbox), ['.', '..'])));
        self::assertFileDoesNotExist($this->root . '/memory/.mdd.lock');
    }

    /** Another program changes the index before the reading given by the key. @return array<string, array{array<int, string>, string, int}> */
    public static function interleavings(): array
    {
        $full = "# Review inbox\n" . self::NOTE;
        $kept = self::LIST . self::NOTE;
        return [
            'note saved right before the replacement' => [[2 => $full . "Mais.\n"], $kept . "Mais.\n", 0],
            'emptied, half written and complete' => [[1 => '', 4 => substr($full, 0, 20), 5 => $full], $kept, 0],
            'emptied right before the replacement' => [[2 => '', 6 => $full], $kept, 0],
            'stays empty' => [[1 => "\xEF\xBB\xBF\r\n"], "\xEF\xBB\xBF" . str_replace("\n", "\r\n", self::LIST), 1],
        ];
    }

    /** @param array<int, string> $script */
    #[DataProvider('interleavings')]
    public function testIndexSavedByAnotherProgramMeanwhile(array $script, string $expected, int $warnings): void
    {
        file_put_contents($this->index, "# Review inbox\n" . self::NOTE);
        $this->indexer(function (int $n) use ($script): void {
            if (isset($script[$n])) {
                file_put_contents($this->index, $script[$n]);
            }
        })->index('memory/raw/inbox');
        self::assertSame($expected, file_get_contents($this->index));
        self::assertCount($warnings, $this->warnings);
    }

    public function testIndexThatNeverSettlesWarnsAndKeepsEveryNote(): void
    {
        file_put_contents($this->index, $before = "# Review inbox\n" . self::NOTE);
        $this->indexer(fn() => (bool)file_put_contents($this->index, "x\n", FILE_APPEND))->index('memory/raw/inbox');
        self::assertSame($before . str_repeat("x\n", 200), file_get_contents($this->index)); // 100 attempts, two readings each.
        self::assertStringContainsString('kept changing', $this->warnings[0]);
    }
}
