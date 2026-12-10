<?php

declare(strict_types=1);

use Conn2Flow\Cli\Commands\AiArchiveMemoryCommand;
use Conn2Flow\Cli\Console\Input;
use Conn2Flow\Cli\Contracts\OutputInterface;
use PHPUnit\Framework\TestCase;

foreach (['Contracts/CommandInterface.php', 'Contracts/InputInterface.php', 'Contracts/OutputInterface.php',
    'Console/Input.php', 'Commands/AiArchiveMemoryCommand.php'] as $file) {
    require_once CONN2FLOW_ROOT . '/cli/src/' . $file;
}

/**
 * REQ-341 / ai:archive-memory v2: recursive universal archiving, real dual layout
 * (archive/original + archive/compacted), thematic folder catalog and evidence hygiene.
 */
final class MemoryArchiveReq341Test extends TestCase
{
    private string $root;

    /** @var array<int, string> */
    private array $messages = [];

    protected function setUp(): void
    {
        $this->root = str_replace('\\', '/', sys_get_temp_dir()) . '/c2f-req341-' . bin2hex(random_bytes(6));
        mkdir($this->root . '/memory/human-requests', 0777, true);
        $this->messages = [];
    }

    protected function tearDown(): void
    {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->root, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->root);
    }

    private function write(string $relative, string $content): void
    {
        $path = $this->root . '/' . $relative;
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }
        file_put_contents($path, $content);
    }

    private function read(string $relative): string
    {
        return (string) file_get_contents($this->root . '/' . $relative);
    }

    private function archive(array $options, int &$errors = 0): int
    {
        $this->messages = [];
        $output = $this->createMock(OutputInterface::class);
        foreach (['info', 'success', 'warning'] as $method) {
            $output->method($method)->willReturnCallback(function (string $message): void {
                $this->messages[] = $message;
            });
        }
        $output->method('error')->willReturnCallback(function (string $message) use (&$errors): void {
            $errors++;
            $this->messages[] = $message;
        });

        $command = new AiArchiveMemoryCommand($this->root . '/unused');

        return $command->execute(new Input(['c2f', 'ai:archive-memory', '--repo=' . $this->root, ...$options]), $output);
    }

    private function doc(string $id, string $status = 'homologated', string $extra = ''): string
    {
        return "---\nid: \"{$id}\"\ntitle: \"Title {$id}\"\ndate: \"2026-12-01\"\nstatus: \"{$status}\"\nsummary_short: \"Summary of {$id} | with pipe\"\n---\n\n# {$id}\n{$extra}";
    }

    private function messagesContain(string $needle): bool
    {
        foreach ($this->messages as $message) {
            if (str_contains($message, $needle)) {
                return true;
            }
        }

        return false;
    }

    public function testRecursiveThematicSubfoldersAndPreviouslyIgnoredFoldersAreGoverned(): void
    {
        foreach (['human-requests/3d-catalog', 'human-requests/host-manager', 'validation', 'backlog', 'human-reviews', 'custom-topic'] as $folder) {
            $this->write("memory/{$folder}/doc-001.md", $this->doc('D-001'));
            $this->write("memory/{$folder}/doc-002.md", $this->doc('D-002'));
        }

        // Dry run plans everything and touches nothing.
        self::assertSame(0, $this->archive(['--keep=1', '--status=HOMOLOGATED', '--dry-run']));
        self::assertFileExists($this->root . '/memory/custom-topic/doc-001.md');

        self::assertSame(0, $this->archive(['--keep=1', '--status=HOMOLOGATED']));
        foreach (['human-requests/3d-catalog', 'human-requests/host-manager', 'validation', 'backlog', 'human-reviews', 'custom-topic'] as $folder) {
            self::assertFileExists($this->root . "/memory/{$folder}/archive/original/doc-001.md", $folder);
            self::assertFileExists($this->root . "/memory/{$folder}/archive/compacted/index.md", $folder);
            self::assertFileExists($this->root . "/memory/{$folder}/doc-002.md", $folder);
        }

        // --no-recursive keeps the thematic subfolders out of scope.
        $this->write('memory/human-requests/other/x-001.md', $this->doc('X-001'));
        $this->write('memory/human-requests/other/x-002.md', $this->doc('X-002'));
        self::assertSame(0, $this->archive(['--keep=1', '--no-recursive']));
        self::assertFileExists($this->root . '/memory/human-requests/other/x-001.md');
    }

    public function testInfrastructureFoldersAreNeverGoverned(): void
    {
        foreach (['scripts', 'process', 'inbox', 'learnings', 'proxies', 'handoffs', 'sessions', 'raw'] as $folder) {
            $this->write("memory/{$folder}/doc-001.md", $this->doc('I-001'));
            $this->write("memory/{$folder}/doc-002.md", $this->doc('I-002'));
        }

        self::assertSame(0, $this->archive(['--keep=1']));
        foreach (['scripts', 'process', 'inbox', 'learnings', 'proxies', 'handoffs', 'sessions', 'raw'] as $folder) {
            self::assertFileExists($this->root . "/memory/{$folder}/doc-001.md", $folder);
        }
    }

    public function testDualLayoutCompactedIndexAndLinksStayIntactAtTwoLevels(): void
    {
        $this->write('memory/00-baseline.md', "# Base\n");
        $this->write('memory/human-requests/3d-catalog/req-001.md', $this->doc('REQ-001', 'homologated', "[up](../../00-baseline.md) [sib](req-002.md)\n"));
        $this->write('memory/human-requests/3d-catalog/req-002.md', $this->doc('REQ-002'));
        $this->write('memory/human-requests/3d-catalog/req-003.md', $this->doc('REQ-003'));
        $this->write('memory/implementation/BATCH-001.md', "# B\n[r](../human-requests/3d-catalog/req-001.md)\n");

        $errors = 0;
        self::assertSame(0, $this->archive(['--keep=1'], $errors));
        self::assertSame(0, $errors);

        $original = 'memory/human-requests/3d-catalog/archive/original/';
        self::assertFileExists($this->root . '/' . $original . 'req-001.md');
        self::assertFileExists($this->root . '/' . $original . 'req-002.md');
        self::assertStringContainsString('[up](../../../../00-baseline.md) [sib](req-002.md)', $this->read($original . 'req-001.md'));
        self::assertStringContainsString('(../human-requests/3d-catalog/archive/original/req-001.md)', $this->read('memory/implementation/BATCH-001.md'));

        $compacted = $this->read('memory/human-requests/3d-catalog/archive/compacted/index.md');
        self::assertStringContainsString('| REQ-001 | Title REQ-001 | 2026-12-01 | HOMOLOGATED | Summary of REQ-001 \\| with pipe | [req-001.md](../original/req-001.md) |', $compacted);
        self::assertStringContainsString('(../original/req-002.md)', $compacted);

        // Idempotent: a second run changes nothing.
        $before = $compacted;
        self::assertSame(0, $this->archive(['--keep=1']));
        self::assertSame($before, $this->read('memory/human-requests/3d-catalog/archive/compacted/index.md'));
    }

    public function testOpenStatusesAreNeverArchived(): void
    {
        $this->write('memory/human-requests/req-001.md', $this->doc('REQ-001', 'in-progress'));
        $this->write('memory/human-requests/req-002.md', $this->doc('REQ-002', 'ready-for-intake'));
        $this->write('memory/human-requests/req-003.md', $this->doc('REQ-003', 'implemented-pending-review'));
        $this->write('memory/human-requests/req-004.md', $this->doc('REQ-004', 'homologated'));
        $this->write('memory/human-requests/req-005.md', $this->doc('REQ-005', 'homologated'));

        self::assertSame(0, $this->archive(['--keep=2', '--status=HOMOLOGATED,REVIEWED,COMPLETE,RELEASED']));
        foreach (['001', '002', '003'] as $open) {
            self::assertFileExists($this->root . "/memory/human-requests/req-{$open}.md");
        }
        self::assertFileExists($this->root . '/memory/human-requests/archive/original/req-004.md');
    }

    public function testThematicCatalogIsIdempotentAndPreservesManualContent(): void
    {
        $manual = "# Memory\n\nManual intro | keep.\n\n## Tabela manual\n\n| a | b |\n";
        $this->write('memory/index.md', $manual);
        $this->write('memory/custom-topic/README.md', "# Custom\n\nPasta temática de testes do REQ-341.\n");
        $this->write('memory/custom-topic/doc-001.md', $this->doc('C-001'));
        $this->write('memory/validation/VALIDATION-CHECKLIST.md', "# Checklist\n");

        self::assertSame(0, $this->archive(['--keep=10', '--dry-run']));
        self::assertSame($manual, $this->read('memory/index.md'));

        self::assertSame(0, $this->archive(['--keep=10']));
        $first = $this->read('memory/index.md');
        self::assertStringStartsWith($manual, $first);
        self::assertStringContainsString('<!-- BEGIN:THEMATIC-FOLDERS -->', $first);
        self::assertStringContainsString('| [custom-topic/](custom-topic/) | Pasta temática de testes do REQ-341. | 1 | 0 |', $first);
        self::assertStringContainsString('| [validation/](validation/) | [descrever finalidade] | 0 | 0 |', $first);
        self::assertSame(1, substr_count($first, '<!-- BEGIN:THEMATIC-FOLDERS -->'));

        self::assertSame(0, $this->archive(['--keep=10']));
        self::assertSame($first, $this->read('memory/index.md'));

        // Text before and after a hand-placed block is preserved on update.
        $this->write('memory/index.md', "intro\n<!-- BEGIN:THEMATIC-FOLDERS -->\nold\n<!-- END:THEMATIC-FOLDERS -->\noutro\n");
        self::assertSame(0, $this->archive(['--keep=10']));
        $updated = $this->read('memory/index.md');
        self::assertStringStartsWith("intro\n<!-- BEGIN", $updated);
        self::assertStringEndsWith("<!-- END:THEMATIC-FOLDERS -->\noutro\n", $updated);
        self::assertStringNotContainsString("\nold\n", $updated);

        // --no-root-index leaves the file untouched.
        $this->write('memory/index.md', "plain\n");
        self::assertSame(0, $this->archive(['--keep=10', '--no-root-index']));
        self::assertSame("plain\n", $this->read('memory/index.md'));
    }

    public function testHeavyEvidenceInValidationIsReportedButNeverMovedOrDeleted(): void
    {
        $this->write('memory/validation/VALIDATION-CHECKLIST.md', "# Checklist\n");
        $this->write('memory/validation/batch-350/shot.png', str_repeat('x', 2048));
        $this->write('memory/validation/batch-350/run.log', "log\n");
        $this->write('memory/validation/dump.json', str_repeat('a', 60000));
        $this->write('memory/validation/small.json', '{}');

        self::assertSame(0, $this->archive(['--keep=10']));
        self::assertTrue($this->messagesContain('3 heavy evidence file(s)'));
        self::assertTrue($this->messagesContain('raw/active'));
        self::assertTrue($this->messagesContain('DEC-136'));
        foreach (['batch-350/shot.png', 'batch-350/run.log', 'dump.json', 'small.json'] as $file) {
            self::assertFileExists($this->root . '/memory/validation/' . $file);
        }
    }

    public function testPruneRawIsPlanOnlyUntilApplyAndNeverDeletes(): void
    {
        $this->write('memory/raw/active/old-evidence/shot.png', 'png');
        $this->write('memory/raw/active/old-evidence/notes.md', "# Notes\n[x](../../../validation/VALIDATION-CHECKLIST.md)\n");
        $this->write('memory/raw/active/fresh.log', 'fresh');
        $this->write('memory/validation/VALIDATION-CHECKLIST.md', "# Checklist\n");
        $old = time() - 40 * 86400;
        touch($this->root . '/memory/raw/active/old-evidence/shot.png', $old);
        touch($this->root . '/memory/raw/active/old-evidence/notes.md', $old);
        touch($this->root . '/memory/raw/active/old-evidence', $old);

        self::assertSame(0, $this->archive(['--prune-raw', '--raw-days=14']));
        self::assertFileExists($this->root . '/memory/raw/active/old-evidence/shot.png');

        self::assertSame(0, $this->archive(['--prune-raw', '--apply', '--dry-run']));
        self::assertFileExists($this->root . '/memory/raw/active/old-evidence/shot.png');

        $errors = 0;
        self::assertSame(0, $this->archive(['--prune-raw', '--apply', '--raw-days=14'], $errors));
        self::assertSame(0, $errors);
        self::assertFileDoesNotExist($this->root . '/memory/raw/active/old-evidence');
        self::assertFileExists($this->root . '/memory/raw/archive/original/old-evidence/shot.png');
        self::assertFileExists($this->root . '/memory/raw/active/fresh.log');
        $trace = $this->read('memory/raw/archive/compacted/index.md');
        self::assertStringContainsString('old-evidence/', $trace);
        self::assertStringContainsString('../original/old-evidence/', $trace);
        self::assertStringContainsString('(../../../../validation/VALIDATION-CHECKLIST.md)', $this->read('memory/raw/archive/original/old-evidence/notes.md'));
    }

    public function testDatedDocumentsWithoutSequenceAreOnlyGovernedByDate(): void
    {
        $this->write('memory/custom-topic/alpha.md', "---\ndate: \"2026-01-01\"\nstatus: \"homologated\"\n---\n# A\n");
        $this->write('memory/custom-topic/beta.md', "---\ndate: \"2026-02-01\"\nstatus: \"homologated\"\n---\n# B\n");
        $this->write('memory/custom-topic/README.md', "# Readme\n");

        self::assertSame(0, $this->archive(['--keep=1']));
        self::assertFileExists($this->root . '/memory/custom-topic/alpha.md');

        self::assertSame(0, $this->archive(['--keep=1', '--by-date']));
        self::assertFileExists($this->root . '/memory/custom-topic/archive/original/alpha.md');
        self::assertFileExists($this->root . '/memory/custom-topic/beta.md');
        self::assertFileExists($this->root . '/memory/custom-topic/README.md');
    }
}
