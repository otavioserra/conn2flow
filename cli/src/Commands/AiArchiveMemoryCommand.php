<?php

declare(strict_types=1);

namespace Conn2Flow\Cli\Commands;

use Conn2Flow\Cli\Contracts\CommandInterface;
use Conn2Flow\Cli\Contracts\InputInterface;
use Conn2Flow\Cli\Contracts\OutputInterface;

/**
 * Enforces the "Rule of 10 Active Files" on the MDD memory root folders.
 *
 * Keeps only the N most recent sequenced files inside memory/human-requests/,
 * memory/implementation/ and memory/reports/ (legacy fallback: sdd/), moving the
 * older ones into their respective archive/ subfolder and deterministically
 * rewriting only the markdown links affected by those moves, so no index
 * reference is left orphaned and unrelated links keep their exact text.
 *
 * MDD (Memory Driven Development) is the evolution of SDD: `ai:archive-memory`
 * is the canonical name and `ai:archive-sdd` stays as a backward-compatible alias.
 */
final class AiArchiveMemoryCommand implements CommandInterface
{
    private const DEFAULT_KEEP = 10;

    private const DEFAULT_RAW_DAYS = 14;

    /** REQ-341: infrastructure folders that never follow the Rule of 10 (raw/ has its own hygiene). */
    private const EXCLUDED_DIRS = ['archive', 'compacted', 'original', 'scripts', 'process', 'inbox', 'learnings', 'proxies', 'handoffs', 'sessions', 'raw'];

    /** Structural files (lower-case) that are never archived and never counted as active documents. */
    private const INFRA_FILES = ['index.md', 'readme.md', 'current.md', 'batch-index.md', 'decision-log.md', 'backlog-index.md', 'validation-checklist.md'];

    private const HEAVY_EXTENSIONS = ['png', 'jpg', 'jpeg', 'webp', 'gif', 'html', 'htm', 'log', 'zip', 'mp4', 'webm', 'har', 'pdf'];

    private const HEAVY_JSON_BYTES = 51200;

    private const HEAVY_ANY_BYTES = 1048576;

    private const CATALOG_BEGIN = '<!-- BEGIN:THEMATIC-FOLDERS -->';

    private const CATALOG_END = '<!-- END:THEMATIC-FOLDERS -->';

    private const PURPOSE_PLACEHOLDER = '[descrever finalidade]';

    private const CATALOG_HIDDEN_DIRS = ['archive', 'compacted', 'original'];

    /**
     * Matches a fenced block or an inline code span BEFORE a markdown link, so
     * documentation examples such as `[file.md](archive/file.md)` are never
     * rewritten nor reported as orphaned.
     */
    private const LINK_SCAN_PATTERN = '/(```.*?```|`[^`\n]*`)|\]\(([^)\s]+)\)/s';

    /** How many ancestor folders the link repair walks up while re-anchoring. */
    private const REPAIR_MAX_DEPTH = 4;

    /**
     * Folders governed by the Rule of 10, with the files that are never moved.
     *
     * @var array<int, array{dir: string, protected: array<int, string>, by_date?: bool}>
     */
    private const TARGET_FOLDERS = [
        [
            'dir' => 'human-requests',
            'protected' => ['CURRENT.md', 'README.md', 'INDEX.md'],
        ],
        [
            'dir' => 'implementation',
            'protected' => ['BATCH-INDEX.md', 'README.md', 'INDEX.md', 'CURRENT.md'],
        ],
        [
            // REQ-090: executor reports (REP-XXX, BL-XXX) follow the same window,
            // ordered by frontmatter date because their prefixes mix.
            'dir' => 'reports',
            'protected' => ['README.md', 'INDEX.md'],
            'by_date' => true,
        ],
    ];

    /**
     * Matches <prefix>-<sequence>[-<slug>].md (req-048.md, BATCH-106-stripe.md,
     * local-batch-002-engineering-memories.md). Files without a sequence number
     * are treated as structural and never archived.
     */
    private const SEQUENCED_FILE_PATTERN = '/^(?P<prefix>[A-Za-z][A-Za-z0-9]*(?:-[A-Za-z][A-Za-z0-9]*)*)-(?P<seq>\d+)(?P<rest>-.*)?\.md$/';

    /**
     * Only the active-pointer lines of CURRENT.md pin a file to the root.
     * CURRENT.md also carries long historic backlogs in some repositories, and
     * those references must stay archivable (their links are rewritten).
     *
     * @var array<int, string>
     */
    private const ACTIVE_POINTER_MARKERS = [
        'ponteiro ativo',
        'requisição ativa',
        'requisicao ativa',
        'active request',
        'active pointer',
        'lote relacionado',
        'lote atual',
        'lote anterior',
    ];

    private string $rootPath;

    public function __construct(string $rootPath)
    {
        $this->rootPath = $rootPath;
    }

    public function getName(): string
    {
        return 'ai:archive-memory';
    }

    public function getDescription(): string
    {
        return 'Apply the Rule of 10 recursively to every canonical and thematic MDD memory folder (archive/original + archive/compacted), keep the thematic folder catalog in memory/index.md and alert on heavy evidence.';
    }

    public function getAliases(): array
    {
        // ai:archive-sdd and sdd:archive are kept for backward compatibility (SDD → MDD).
        return ['ai:archive-sdd', 'memory:archive', 'ai:archive', 'sdd:archive'];
    }

    public function getHelp(): string
    {
        return "Usage: c2f ai:archive-memory [options]   (alias: ai:archive-sdd)\n\n" .
               "REQ-341 (v2): keeps only the most recent sequenced files in EVERY canonical and thematic folder of\n" .
               "memory/ (recursive; legacy fallback: sdd/): human-requests, implementation, reports, validation, backlog,\n" .
               "decisions and thematic subfolders such as human-requests/3d-catalog/.\n" .
               "Older files move to <folder>/archive/original/ and <folder>/archive/compacted/index.md holds a\n" .
               "deterministic summary (no LLM). Infrastructure folders (archive, scripts, process, inbox, learnings,\n" .
               "proxies, handoffs, sessions, raw) are never governed. A block delimited by THEMATIC-FOLDERS markers in\n" .
               "memory/index.md catalogs the folders (manual content outside the block is preserved). Heavy evidence\n" .
               "in validation/ is reported, never moved or deleted (DEC-136).\n" .
               "Only the markdown links affected by the moves are rewritten (links that point to a\n" .
               "moved file, and the relative links inside each moved file); every other link keeps its exact text.\n\n" .
               "Options:\n" .
               "  --repo=PATH       Repository root to process (default: the current Core repository).\n" .
               "  --keep=N          How many sequenced files stay in each folder root (default: 10).\n" .
               "  --protect=A,B     Extra file names that must never be archived.\n" .
               "  --folders=A,B     Top-level memory folders to process (default: all canonical and thematic folders).\n" .
               "  --no-recursive    Do not descend into thematic subfolders (default is recursive).\n" .
               "  --by-date         Also govern dated documents without a sequence number, ordered by frontmatter date.\n" .
               "  --no-root-index   Do not update the THEMATIC-FOLDERS catalog block in memory/index.md.\n" .
               "  --prune-raw       Plan hygiene of memory/raw/active entries older than --raw-days=N (default 14).\n" .
               "                    With --apply (and without --dry-run) writes the compacted trace in raw/archive/compacted/\n" .
               "                    and MOVES the entries to raw/archive/original/. Nothing is ever deleted (DEC-136).\n" .
               "  --status=A,B      Only files whose status (frontmatter `status:` or a `**Status**:` line) is in the\n" .
               "                    list may be archived, e.g. --status=HOMOLOGATED,REVIEWED. Other files are held in\n" .
               "                    the root and occupy the active window, so pending reviews are never selected by\n" .
               "                    numeric order alone.\n" .
               "  --repair-links    Also re-anchor links already broken by earlier manual archiving.\n" .
               "  --dry-run         Show the plan without moving files or rewriting links.\n" .
               "  --verbose         List every archived file and every rewritten link.";
    }

    /**
     * @return array<int, string>
     */
    private static function folderNames(): array
    {
        return array_map(static fn (array $target): string => $target['dir'], self::TARGET_FOLDERS);
    }

    public function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->title('Conn2Flow — MDD Memory Archiving (Rule of 10)');

        $repoPath = $this->resolveRepoPath($input);
        if ($repoPath === null) {
            $output->error('Repository path not found. Check the --repo option.');
            return 1;
        }

        $memoryDir = is_dir($repoPath . '/memory') ? 'memory' : 'sdd';
        $memoryPath = $repoPath . '/' . $memoryDir;
        if (!is_dir($memoryPath)) {
            $output->error("No memory/ or sdd/ folder found at: {$repoPath}");
            return 1;
        }

        $keep = $this->resolveKeep($input);
        if ($keep < 1) {
            $output->error('The --keep option must be a positive integer.');
            return 1;
        }

        $dryRun = $input->hasOption('dry-run');
        $verbose = $input->hasOption('verbose');

        $output->info('Repository: ' . $this->displayPath($repoPath));
        $output->info("Active window: {$keep} file(s) per folder root" . ($dryRun ? '  [DRY-RUN]' : ''));

        $extraProtected = $this->resolveExtraProtected($input);

        $folders = $this->resolveFolders($input, $memoryPath);
        if ($folders === false) {
            $output->error('Unknown --folders value. Allowed: ' . implode(', ', $this->topLevelFolderNames($memoryPath)) . '.');
            return 1;
        }

        $statuses = $this->resolveStatuses($input);
        if ($statuses !== []) {
            $output->info('Archivable statuses: ' . implode(', ', $statuses));
        }

        $recursive = !$input->hasOption('no-recursive');
        $byDate = $input->hasOption('by-date');
        $pruneRaw = $input->hasOption('prune-raw');
        $apply = $input->hasOption('apply');
        $updateIndex = !$input->hasOption('no-root-index');
        $rawDays = $this->resolveRawDays($input);

        $output->info('Discovery: ' . ($recursive ? 'recursive (canonical and thematic folders)' : 'top-level folders only (--no-recursive)'));

        // 1. Build the move plan for every governed node (folder or thematic subfolder).
        $moves = [];
        $planRows = [];

        foreach ($this->discoverNodes($memoryPath, $memoryDir, $folders, $recursive) as $node) {
            $folder = $repoPath . '/' . $node['dir'];
            if (!is_dir($folder)) {
                $planRows[] = [$node['dir'], '-', '-', '-', 'not present'];
                continue;
            }

            $protected = $this->collectProtectedNames($folder, $node['protected'], $extraProtected, $memoryPath);
            $nodeByDate = $node['by_date'] || $byDate;
            $candidates = $this->collectSequencedFiles($folder, $protected, $nodeByDate, $byDate);

            // Pinned requests/batches occupy slots of the active window, so the
            // folder root never exceeds --keep sequenced files in total.
            $pinned = $this->countPinnedSequencedFiles($folder, $protected);
            $budget = max(0, $keep - $pinned);
            $total = count($candidates) + $pinned;

            if (!$node['canonical'] && $total === 0) {
                continue;
            }

            // --status: files outside the archivable statuses are held in the root
            // and consume the window first; only the oldest eligible files move.
            $held = 0;
            if ($statuses !== []) {
                $eligible = [];
                foreach ($candidates as $candidate) {
                    $candidate['status'] = $this->readStatus($folder . '/' . $candidate['name']);
                    if (in_array($candidate['status'], $statuses, true)) {
                        $eligible[] = $candidate;
                    } else {
                        $held++;
                    }
                }
                $candidates = $eligible;
                $budget = max(0, $budget - $held);
            }

            $toArchive = count($candidates) > $budget ? array_slice($candidates, $budget) : [];

            foreach ($toArchive as $candidate) {
                $moves[] = [
                    'folder' => $node['dir'],
                    'abs_folder' => $this->normalizePath($folder),
                    'name' => $candidate['name'],
                    'status' => $candidate['status'] ?? $this->readStatus($folder . '/' . $candidate['name']),
                    'old' => $this->normalizePath($folder . '/' . $candidate['name']),
                    'new' => $this->normalizePath($folder . '/archive/original/' . $candidate['name']),
                ];
            }

            $keptInRoot = $total - count($toArchive);
            $planRows[] = [
                $node['dir'],
                (string) $total,
                (string) $keptInRoot,
                (string) count($toArchive),
                count($toArchive) > 0
                    ? 'over the limit'
                    : ($keptInRoot > $keep ? "held by status ({$held})" : 'compliant'),
            ];
        }

        $output->section('Rule of 10 Analysis');
        $output->table(
            ['Memory Folder', 'Sequenced', 'Kept in root', 'To archive', 'Status'],
            $planRows
        );

        // Front 4: heavy evidence in validation/ is only reported (DEC-136).
        $this->reportHeavyEvidence($memoryPath, $memoryDir, $output);

        $rawPlan = [];
        if ($pruneRaw) {
            $rawPlan = $this->planRawPrune($memoryPath, $rawDays);
            $this->reportRawPlan($output, $memoryDir, $rawPlan, $rawDays, $apply && !$dryRun);
        }
        $rawMoves = ($pruneRaw && $apply && !$dryRun) ? $rawPlan : [];

        $repairLinks = $input->hasOption('repair-links');

        if ($verbose || $dryRun) {
            if ($moves !== []) {
                $output->section('Files selected for archiving');
                $moveRows = [];
                foreach ($moves as $move) {
                    $moveRows[] = [$move['folder'], $move['name'], $move['status'] ?: '-', $move['folder'] . '/archive/original/' . $move['name']];
                }
                $output->table(['Folder', 'File', 'Status', 'Destination'], $moveRows);
            }
        }

        if ($dryRun) {
            $output->info(sprintf('Dry run: %d file(s) would be archived and their links rewritten.', count($moves)));
            if ($updateIndex) {
                $this->syncThematicCatalog($memoryPath, $memoryDir, $output, true);
            }
            return 0;
        }

        if (empty($moves) && empty($rawMoves)) {
            $output->success('Every governed folder already respects the active window. Nothing to archive.');

            if ($updateIndex) {
                $this->syncThematicCatalog($memoryPath, $memoryDir, $output, false);
            }

            if ($repairLinks) {
                $this->runRepairPass($memoryPath, $output, $verbose);
            }

            $orphans = $this->findBrokenLinks($memoryPath);
            $this->reportBrokenLinks($output, $orphans);
            return empty($orphans) ? 0 : 1;
        }

        // 2. Snapshot every markdown file under memory/ (or sdd/) before moving anything.
        $markdownFiles = $this->collectMarkdownFiles($memoryPath);

        // 3. Physically move the files into archive/original/.
        $moveMap = [];
        $archived = 0;
        $touched = [];

        foreach ($moves as $move) {
            $archiveDir = dirname($move['new']);
            if (!is_dir($archiveDir) && !mkdir($archiveDir, 0775, true) && !is_dir($archiveDir)) {
                $output->error("Could not create archive folder: {$archiveDir}");
                return 1;
            }

            if (file_exists($move['new'])) {
                $output->warning("Skipped (already archived): {$move['folder']}/archive/original/{$move['name']}");
                continue;
            }

            if (!@rename($move['old'], $move['new'])) {
                $output->error("Could not move: {$move['old']}");
                return 1;
            }

            $moveMap[$this->mapKey($move['old'])] = $move['new'];
            $touched[$move['abs_folder']] = true;
            $archived++;
        }

        // 3b. Opt-in raw hygiene: trace first, then move (never delete â€” DEC-136).
        $rawMoved = 0;
        if ($rawMoves !== []) {
            $rawMoved = $this->applyRawPrune($memoryPath, $rawMoves, $moveMap, $output);
            if ($rawMoved < 0) {
                return 1;
            }
        }

        // 4. Rewrite every markdown link that referenced a moved file, and
        //    re-anchor the relative links inside the moved files themselves.
        $rewrittenFiles = 0;
        $rewrittenLinks = 0;
        $rewriteRows = [];

        foreach ($markdownFiles as $oldFilePath) {
            $newFilePath = $moveMap[$this->mapKey($oldFilePath)] ?? $oldFilePath;
            if (!is_file($newFilePath)) {
                continue;
            }

            $content = file_get_contents($newFilePath);
            if ($content === false) {
                continue;
            }

            $changes = 0;
            $updated = $this->rewriteLinks($content, $oldFilePath, $newFilePath, $moveMap, $changes, $rewriteRows);

            if ($changes > 0 && $updated !== $content) {
                file_put_contents($newFilePath, $updated);
                $rewrittenFiles++;
                $rewrittenLinks += $changes;
            }
        }

        // 5. Deterministic compacted layer for every folder that received files.
        $compactedFiles = 0;
        foreach (array_keys($touched) as $absFolder) {
            if ($this->writeCompactedIndex($absFolder)) {
                $compactedFiles++;
            }
        }

        // 6. Thematic folder catalog in memory/index.md.
        if ($updateIndex) {
            $this->syncThematicCatalog($memoryPath, $memoryDir, $output, false);
        }

        $output->section('Execution Summary');
        $summary = [
            ['Files archived', (string) $archived],
            ['Compacted indexes written', (string) $compactedFiles],
            ['Markdown files rewritten', (string) $rewrittenFiles],
            ['Links rewritten', (string) $rewrittenLinks],
        ];
        if ($pruneRaw) {
            $summary[] = ['raw/active entries moved to raw/archive/original', (string) $rawMoved];
        }
        $output->table(['Metric', 'Value'], $summary);

        if ($verbose && !empty($rewriteRows)) {
            $output->section('Rewritten links');
            $output->table(['Markdown file', 'Old target', 'New target'], $rewriteRows);
        }

        // 7. Optional repair of links already broken by earlier manual archiving.
        if ($repairLinks) {
            $this->runRepairPass($memoryPath, $output, $verbose);
        }

        // 8. Final integrity gate: no relative markdown link may stay orphaned.
        $orphans = $this->findBrokenLinks($memoryPath);
        $this->reportBrokenLinks($output, $orphans);

        if (!empty($orphans)) {
            return 1;
        }

        $output->success(sprintf(
            '%d file(s) archived and %d link(s) rewritten with zero broken references.',
            $archived,
            $rewrittenLinks
        ));

        return 0;
    }

    // ------------------------------------------------------------------
    // Option resolution
    // ------------------------------------------------------------------

    private function resolveRepoPath(InputInterface $input): ?string
    {
        $repo = $input->getOption('repo');
        if (!is_string($repo) || $repo === '') {
            return $this->normalizePath($this->rootPath);
        }

        $resolved = realpath($repo);
        if ($resolved === false) {
            return null;
        }

        return $this->normalizePath($resolved);
    }

    private function resolveKeep(InputInterface $input): int
    {
        $keep = $input->getOption('keep', self::DEFAULT_KEEP);
        if (is_string($keep) && ctype_digit($keep)) {
            return (int) $keep;
        }

        if (is_int($keep)) {
            return $keep;
        }

        return self::DEFAULT_KEEP;
    }

    /**
     * @return array<int, string>
     */
    private function resolveExtraProtected(InputInterface $input): array
    {
        $raw = $input->getOption('protect');
        if (!is_string($raw) || $raw === '') {
            return [];
        }

        $names = array_map('trim', explode(',', $raw));

        return array_values(array_filter($names, static fn (string $name): bool => $name !== ''));
    }

    /**
     * @return array<int, string>|false|null Null means every folder; false when an unknown folder is requested.
     */
    private function resolveFolders(InputInterface $input, string $memoryPath): array|false|null
    {
        $raw = $input->getOption('folders');
        if (!is_string($raw) || trim($raw) === '') {
            return null;
        }

        $known = array_merge($this->topLevelFolderNames($memoryPath), self::folderNames());

        $requested = array_values(array_filter(array_map('trim', explode(',', $raw)), static fn (string $name): bool => $name !== ''));
        foreach ($requested as $name) {
            if (!in_array($name, $known, true)) {
                return false;
            }
        }

        return $requested;
    }

    /**
     * @return array<int, string> Upper-case statuses; empty means "no status filter".
     */
    private function resolveStatuses(InputInterface $input): array
    {
        $raw = $input->getOption('status');
        if (!is_string($raw) || trim($raw) === '') {
            return [];
        }

        $statuses = array_map(static fn (string $value): string => strtoupper(trim($value, " \t\"'`")), explode(',', $raw));

        return array_values(array_unique(array_filter($statuses, static fn (string $value): bool => $value !== '')));
    }

    /**
     * Reads a document status: YAML frontmatter `status:` first, then the first
     * `**Status**:` bullet (legacy records). Returns '' when none is declared.
     */
    private function readStatus(string $file): string
    {
        $status = $this->readFrontmatterField($file, 'status');
        if ($status !== '') {
            return strtoupper($status);
        }

        $content = @file_get_contents($file, false, null, 0, 16384);
        if ($content !== false && preg_match('/^\s*[*-]\s*\*\*Status\*\*\s*:\s*`?([A-Za-z0-9_-]+)/mi', $content, $match) === 1) {
            return strtoupper($match[1]);
        }

        return '';
    }

    // ------------------------------------------------------------------
    // Planning
    // ------------------------------------------------------------------

    /**
     * Structural files plus every file the active pointer (CURRENT.md) links to.
     *
     * @param array<int, string> $baseProtected
     * @param array<int, string> $extraProtected
     * @return array<string, true>
     */
    private function collectProtectedNames(string $folder, array $baseProtected, array $extraProtected, string $memoryPath): array
    {
        $protected = [];

        foreach (array_merge($baseProtected, $extraProtected) as $name) {
            $protected[strtolower($name)] = true;
        }

        $currentFile = $folder . '/CURRENT.md';
        if (!is_file($currentFile)) {
            $currentFile = $memoryPath . '/human-requests/CURRENT.md';
        }

        if (is_file($currentFile)) {
            foreach ((array) file($currentFile) as $line) {
                if (!$this->isActivePointerLine((string) $line)) {
                    continue;
                }

                if (preg_match_all('/[A-Za-z0-9_.-]+\.md/', (string) $line, $matches)) {
                    foreach ($matches[0] as $name) {
                        $protected[strtolower($name)] = true;
                    }
                }
            }
        }

        return $protected;
    }

    private function isActivePointerLine(string $line): bool
    {
        $normalized = mb_strtolower($line);

        foreach (self::ACTIVE_POINTER_MARKERS as $marker) {
            if (str_contains($normalized, $marker)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Sequenced files in the folder root, most recent first.
     *
     * Folders that mix prefixes (reports/: REP-002 next to BL-028) are ordered by
     * the frontmatter `date:` first, because their sequence numbers are not
     * comparable; files without a date sort as the oldest. Other folders keep the
     * numeric order.
     *
     * @param array<string, true> $protected
     * @return array<int, array{name: string, seq: int, date: string}>
     */
    private function collectSequencedFiles(string $folder, array $protected, bool $byDate = false, bool $includeDated = false): array
    {
        $entries = scandir($folder);
        if ($entries === false) {
            return [];
        }

        $files = [];

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            if (!is_file($folder . '/' . $entry)) {
                continue;
            }

            if (isset($protected[strtolower($entry)])) {
                continue;
            }

            $isSequenced = preg_match(self::SEQUENCED_FILE_PATTERN, $entry, $matches) === 1;
            // --by-date also governs dated documents without a sequence number.
            if (!$isSequenced && !($includeDated && str_ends_with(strtolower($entry), '.md') && $this->readFrontmatterField($folder . '/' . $entry, 'date') !== '')) {
                continue;
            }

            $files[] = [
                'name' => $entry,
                'seq' => $isSequenced ? (int) $matches['seq'] : 0,
                'date' => $byDate ? $this->readFrontmatterField($folder . '/' . $entry, 'date') : '',
            ];
        }

        usort($files, static function (array $a, array $b): int {
            return strcmp($b['date'], $a['date'])
                ?: ($b['seq'] <=> $a['seq'] ?: strcmp(strtolower($b['name']), strtolower($a['name'])));
        });

        return $files;
    }

    private function readFrontmatterField(string $file, string $field): string
    {
        $content = @file_get_contents($file, false, null, 0, 16384);
        if ($content === false) {
            return '';
        }

        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;
        if (preg_match('/\A---\r?\n(.*?)\r?\n---\r?\n/s', $content, $frontmatter) !== 1) {
            return '';
        }

        if (preg_match('/^' . preg_quote($field, '/') . ':\s*(.+?)\s*$/mi', $frontmatter[1], $match) !== 1) {
            return '';
        }

        return trim($match[1], " \t\"'`");
    }

    /**
     * Sequenced files kept in the root by an explicit protection rule.
     *
     * @param array<string, true> $protected
     */
    private function countPinnedSequencedFiles(string $folder, array $protected): int
    {
        $entries = scandir($folder);
        if ($entries === false) {
            return 0;
        }

        $pinned = 0;

        foreach ($entries as $entry) {
            if (!is_file($folder . '/' . $entry)) {
                continue;
            }

            if (!isset($protected[strtolower($entry)])) {
                continue;
            }

            if (preg_match(self::SEQUENCED_FILE_PATTERN, $entry) === 1) {
                $pinned++;
            }
        }

        return $pinned;
    }

    /**
     * @return array<int, string>
     */
    private function collectMarkdownFiles(string $memoryPath): array
    {
        $files = [];
        $stack = [$memoryPath];

        while ($stack !== []) {
            $dir = array_pop($stack);
            $entries = scandir($dir);
            if ($entries === false) {
                continue;
            }

            foreach ($entries as $entry) {
                if ($entry === '.' || $entry === '..') {
                    continue;
                }

                $path = $dir . '/' . $entry;
                if (is_dir($path)) {
                    $stack[] = $path;
                    continue;
                }

                if (str_ends_with(strtolower($entry), '.md')) {
                    $files[] = $this->normalizePath($path);
                }
            }
        }

        sort($files);

        return $files;
    }

    // ------------------------------------------------------------------
    // Link rewriting
    // ------------------------------------------------------------------

    /**
     * @param array<string, string> $moveMap
     * @param array<int, array<int, string>> $rewriteRows
     */
    private function rewriteLinks(
        string $content,
        string $oldFilePath,
        string $newFilePath,
        array $moveMap,
        int &$changes,
        array &$rewriteRows
    ): string {
        $oldDir = dirname($oldFilePath);
        $newDir = dirname($newFilePath);
        $label = basename($newFilePath);

        return (string) preg_replace_callback(
            self::LINK_SCAN_PATTERN,
            function (array $match) use ($oldDir, $newDir, $moveMap, &$changes, &$rewriteRows, $label): string {
                if (($match[1] ?? '') !== '') {
                    return $match[0];
                }

                $target = $match[2] ?? '';
                // `[x](<target>)` destinations (generated index.md tables) keep their brackets.
                [$inner, $wrapped] = $this->unwrapAngleTarget($target);
                $rewritten = $this->rewriteTarget($inner, $oldDir, $newDir, $moveMap);

                if ($rewritten === null || $rewritten === $inner) {
                    return $match[0];
                }

                if ($wrapped) {
                    $rewritten = '<' . $rewritten . '>';
                }

                $changes++;
                $rewriteRows[] = [$label, $target, $rewritten];

                return '](' . $rewritten . ')';
            },
            $content
        );
    }

    /**
     * @param array<string, string> $moveMap
     */
    private function rewriteTarget(string $target, string $oldDir, string $newDir, array $moveMap): ?string
    {
        [$path, $anchor] = $this->splitAnchor($target);

        if ($path === '') {
            return null;
        }

        // file:///c:/... absolute references used by the Architect toolkits.
        if (stripos($path, 'file:///') === 0) {
            $fsPath = $this->normalizePath(rawurldecode(substr($path, strlen('file:///'))));
            $moved = $moveMap[$this->mapKey($fsPath)] ?? null;
            if ($moved === null) {
                return null;
            }

            return 'file:///' . $moved . $anchor;
        }

        // Anything that is not a plain relative POSIX path is left untouched.
        if (!$this->isRewritableRelativeTarget($target)) {
            return null;
        }

        $resolvedOld = $this->normalizePath($oldDir . '/' . rawurldecode($path));
        $movedTarget = $moveMap[$this->mapKey($resolvedOld)] ?? null;
        $documentMoved = $this->mapKey($oldDir) !== $this->mapKey($newDir);

        // REQ-090 / REP-011: only links affected by a move change. A document that
        // stayed in place keeps the exact text of every link to a file that did not
        // move (no normalization of `./`, `..`, case or trailing slashes).
        if ($movedTarget === null && !$documentMoved) {
            return null;
        }

        $resolvedNew = $movedTarget ?? $resolvedOld;

        // Moved documents also re-anchor links to folders (e.g. `../scripts/`).
        if (!file_exists($resolvedNew)) {
            return null;
        }

        $relative = $this->relativePath($newDir, $resolvedNew);
        if ($relative === null) {
            return null;
        }

        if (str_ends_with($path, '/') && !str_ends_with($relative, '/')) {
            $relative .= '/';
        }

        return $relative . $anchor;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function splitAnchor(string $target): array
    {
        $pos = strpos($target, '#');
        if ($pos === false) {
            return [$target, ''];
        }

        return [substr($target, 0, $pos), substr($target, $pos)];
    }

    // ------------------------------------------------------------------
    // Integrity gate
    // ------------------------------------------------------------------

    /**
     * @return array<int, array<int, string>>
     */
    private function findBrokenLinks(string $memoryPath): array
    {
        $broken = [];

        foreach ($this->collectMarkdownFiles($memoryPath) as $file) {
            $content = file_get_contents($file);
            if ($content === false) {
                continue;
            }

            $dir = dirname($file);

            foreach ($this->extractLinkTargets($content) as $target) {
                if (!$this->isRewritableRelativeTarget($target)) {
                    continue;
                }

                [$path] = $this->splitAnchor($target);
                $resolved = $this->normalizePath($dir . '/' . rawurldecode($path));

                if (!file_exists($resolved)) {
                    $broken[] = [$this->displayPath($file), $target];
                }
            }
        }

        return $broken;
    }

    /**
     * Link targets outside fenced blocks and inline code spans.
     *
     * @return array<int, string>
     */
    private function extractLinkTargets(string $content): array
    {
        if (!preg_match_all(self::LINK_SCAN_PATTERN, $content, $matches, PREG_SET_ORDER)) {
            return [];
        }

        $targets = [];

        foreach ($matches as $match) {
            if (($match[1] ?? '') !== '') {
                continue;
            }

            [$target] = $this->unwrapAngleTarget($match[2] ?? '');
            if ($target !== '') {
                $targets[] = $target;
            }
        }

        return $targets;
    }

    /**
     * Splits a CommonMark `<destination>` into its inner target.
     *
     * @return array{0: string, 1: bool} Inner target and whether it was wrapped.
     */
    private function unwrapAngleTarget(string $target): array
    {
        if (strlen($target) > 2 && $target[0] === '<' && str_ends_with($target, '>')) {
            return [substr($target, 1, -1), true];
        }

        return [$target, false];
    }

    /**
     * True only for plain relative POSIX targets: URLs, absolute paths, Windows
     * paths and template placeholders are outside the tool's contract.
     */
    private function isRewritableRelativeTarget(string $target): bool
    {
        [$path] = $this->splitAnchor($target);

        if ($path === '' || str_contains($path, '\\')) {
            return false;
        }

        if (preg_match('/[{}<>$*|"]/', $path) === 1) {
            return false;
        }

        if (preg_match('#^[a-zA-Z][a-zA-Z0-9+.-]*://#', $path) === 1) {
            return false;
        }

        if (str_starts_with($path, '/') || preg_match('/^[A-Za-z]:/', $path) === 1) {
            return false;
        }

        return true;
    }

    // ------------------------------------------------------------------
    // Historic link repair
    // ------------------------------------------------------------------

    /**
     * Re-anchors relative links that were already broken by earlier manual
     * archiving, when the intended target can be located unambiguously.
     *
     * @param array<int, array<int, string>> $repairRows
     */
    private function repairBrokenLinks(string $memoryPath, array &$repairRows): int
    {
        $repaired = 0;

        foreach ($this->collectMarkdownFiles($memoryPath) as $file) {
            $content = file_get_contents($file);
            if ($content === false) {
                continue;
            }

            $dir = dirname($file);
            $label = basename($file);
            $changes = 0;

            $updated = (string) preg_replace_callback(
                self::LINK_SCAN_PATTERN,
                function (array $match) use ($dir, $memoryPath, $label, &$changes, &$repairRows): string {
                    if (($match[1] ?? '') !== '') {
                        return $match[0];
                    }

                    $target = $match[2] ?? '';
                    if (!$this->isRewritableRelativeTarget($target)) {
                        return $match[0];
                    }

                    [$path, $anchor] = $this->splitAnchor($target);
                    $resolved = $this->normalizePath($dir . '/' . rawurldecode($path));

                    if (file_exists($resolved)) {
                        return $match[0];
                    }

                    $fixed = $this->findRepairCandidate($path, $dir, $memoryPath);
                    if ($fixed === null) {
                        return $match[0];
                    }

                    $relative = $this->relativePath($dir, $fixed);
                    if ($relative === null || $relative === $path) {
                        return $match[0];
                    }

                    $changes++;
                    $repairRows[] = [$label, $target, $relative . $anchor];

                    return '](' . $relative . $anchor . ')';
                },
                $content
            );

            if ($changes > 0 && $updated !== $content) {
                file_put_contents($file, $updated);
                $repaired += $changes;
            }
        }

        return $repaired;
    }

    /**
     * Deterministic candidate lookup: archive sibling, ancestor re-anchoring,
     * then a unique basename match under the selected memory/ (or sdd/) tree.
     */
    private function findRepairCandidate(string $path, string $dir, string $memoryPath): ?string
    {
        $decoded = rawurldecode($path);
        $resolved = $this->normalizePath($dir . '/' . $decoded);

        $archiveSibling = $this->normalizePath(dirname($resolved) . '/archive/' . basename($resolved));
        if (is_file($archiveSibling)) {
            return $archiveSibling;
        }

        // The file itself moved deeper: re-anchor from an ancestor folder.
        $ancestor = $dir;
        for ($depth = 0; $depth < self::REPAIR_MAX_DEPTH; $depth++) {
            $ancestor = dirname($ancestor);
            if ($ancestor === '' || $ancestor === dirname($ancestor)) {
                break;
            }

            $candidate = $this->normalizePath($ancestor . '/' . $decoded);
            if (file_exists($candidate)) {
                return $candidate;
            }
        }

        // The link climbs too far up: drop one leading '../' at a time.
        $trimmed = $decoded;
        for ($depth = 0; $depth < self::REPAIR_MAX_DEPTH && str_starts_with($trimmed, '../'); $depth++) {
            $trimmed = substr($trimmed, 3);
            $candidate = $this->normalizePath($dir . '/' . $trimmed);
            if (file_exists($candidate)) {
                return $candidate;
            }
        }

        return $this->findUniqueByBasename($memoryPath, basename($decoded));
    }

    private function findUniqueByBasename(string $memoryPath, string $basename): ?string
    {
        if (!str_ends_with(strtolower($basename), '.md')) {
            return null;
        }

        $matches = [];

        foreach ($this->collectMarkdownFiles($memoryPath) as $file) {
            if (strcasecmp(basename($file), $basename) === 0) {
                $matches[] = $file;
            }
        }

        return count($matches) === 1 ? $matches[0] : null;
    }

    private function runRepairPass(string $memoryPath, OutputInterface $output, bool $verbose): void
    {
        $repairRows = [];
        $repaired = $this->repairBrokenLinks($memoryPath, $repairRows);

        if ($repaired === 0) {
            $output->info('Link repair: no previously broken relative link could be re-anchored.');
            return;
        }

        $output->success("Link repair: {$repaired} previously broken relative link(s) re-anchored.");

        if ($verbose) {
            $output->section('Repaired links');
            $output->table(['Markdown file', 'Old target', 'New target'], array_slice($repairRows, 0, 60));
        }
    }

    /**
     * @param array<int, array<int, string>> $orphans
     */
    private function reportBrokenLinks(OutputInterface $output, array $orphans): void
    {
        if (empty($orphans)) {
            $output->success('Link integrity gate: no orphaned relative markdown links under the selected memory/ or sdd/ tree.');
            return;
        }

        $output->section('Broken relative links detected');
        $output->table(['Markdown file', 'Target'], array_slice($orphans, 0, 40));
        $output->error(sprintf('%d broken relative link(s) found under the selected memory/ or sdd/ tree.', count($orphans)));
    }

    // ------------------------------------------------------------------
    // Path helpers
    // ------------------------------------------------------------------

    private function normalizePath(string $path): string
    {
        $path = str_replace('\\', '/', $path);

        $isUnc = str_starts_with($path, '//');
        $prefix = '';

        if (preg_match('#^([A-Za-z]:)#', $path, $matches) === 1) {
            $prefix = $matches[1];
            $path = substr($path, strlen($prefix));
        }

        $isAbsolute = str_starts_with($path, '/');
        $segments = [];

        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment === '..') {
                if ($segments !== [] && end($segments) !== '..') {
                    array_pop($segments);
                } elseif (!$isAbsolute) {
                    $segments[] = '..';
                }
                continue;
            }

            $segments[] = $segment;
        }

        $result = implode('/', $segments);

        if ($isUnc) {
            return '//' . $result;
        }

        if ($isAbsolute) {
            return $prefix . '/' . $result;
        }

        return $prefix . $result;
    }

    private function relativePath(string $fromDir, string $toPath): ?string
    {
        $from = explode('/', $this->normalizePath($fromDir));
        $to = explode('/', $this->normalizePath($toPath));

        if (strcasecmp($from[0], $to[0]) !== 0) {
            return null;
        }

        while ($from !== [] && $to !== [] && strcasecmp($from[0], $to[0]) === 0) {
            array_shift($from);
            array_shift($to);
        }

        if ($to === []) {
            return null;
        }

        $relative = array_merge(array_fill(0, count($from), '..'), $to);

        return implode('/', $relative);
    }

    private function mapKey(string $path): string
    {
        return strtolower($this->normalizePath($path));
    }

    private function displayPath(string $path): string
    {
        return str_replace('\\', '/', $path);
    }

    // ------------------------------------------------------------------
    // REQ-341: discovery of canonical and thematic folders
    // ------------------------------------------------------------------

    /**
     * Governed nodes: every canonical and thematic folder under memory/, each one
     * with its own active window. Infrastructure folders are never governed.
     *
     * @param array<int, string>|null $folders Top-level filter; null means all.
     * @return array<int, array{dir: string, protected: array<int, string>, by_date: bool, canonical: bool}>
     */
    private function discoverNodes(string $memoryPath, string $memoryDir, ?array $folders, bool $recursive): array
    {
        $nodes = [];
        $seen = [];

        $canonical = [];
        foreach (self::TARGET_FOLDERS as $target) {
            $canonical[$target['dir']] = $target;
        }

        foreach ($this->topLevelFolderNames($memoryPath) as $name) {
            if ($folders !== null && !in_array($name, $folders, true)) {
                continue;
            }
            $seen[$name] = true;
            $this->collectNodes($memoryPath, $memoryDir, $name, $canonical[$name] ?? null, isset($canonical[$name]), $recursive, $nodes);
        }

        // Canonical folders that do not exist are still reported as "not present".
        foreach ($canonical as $name => $target) {
            if (isset($seen[$name]) || ($folders !== null && !in_array($name, $folders, true))) {
                continue;
            }
            $nodes[] = [
                'dir' => $memoryDir . '/' . $name,
                'protected' => array_merge($target['protected'], self::INFRA_FILES),
                'by_date' => (bool) ($target['by_date'] ?? false),
                'canonical' => true,
            ];
        }

        return $nodes;
    }

    /**
     * @return array<int, string>
     */
    private function topLevelFolderNames(string $memoryPath): array
    {
        $names = [];
        foreach ((array) scandir($memoryPath) as $entry) {
            if ($entry === '.' || $entry === '..' || $entry[0] === '.') {
                continue;
            }
            if (is_dir($memoryPath . '/' . $entry) && !in_array(strtolower($entry), self::EXCLUDED_DIRS, true)) {
                $names[] = $entry;
            }
        }
        sort($names, SORT_NATURAL | SORT_FLAG_CASE);

        return $names;
    }

    /**
     * @param array<string, mixed>|null $target
     * @param array<int, array<string, mixed>> $nodes
     */
    private function collectNodes(string $memoryPath, string $memoryDir, string $relative, ?array $target, bool $canonical, bool $recursive, array &$nodes): void
    {
        $nodes[] = [
            'dir' => $memoryDir . '/' . $relative,
            'protected' => array_merge($target['protected'] ?? [], self::INFRA_FILES),
            'by_date' => (bool) ($target['by_date'] ?? false),
            'canonical' => $canonical,
        ];

        if (!$recursive) {
            return;
        }

        $subs = [];
        foreach ((array) scandir($memoryPath . '/' . $relative) as $entry) {
            if ($entry === '.' || $entry === '..' || $entry[0] === '.') {
                continue;
            }
            if (is_dir($memoryPath . '/' . $relative . '/' . $entry) && !in_array(strtolower($entry), self::EXCLUDED_DIRS, true)) {
                $subs[] = $entry;
            }
        }
        sort($subs, SORT_NATURAL | SORT_FLAG_CASE);

        foreach ($subs as $sub) {
            // Thematic subfolders inherit the by_date rule of their canonical parent.
            $this->collectNodes($memoryPath, $memoryDir, $relative . '/' . $sub, $target, false, true, $nodes);
        }
    }

    private function resolveRawDays(InputInterface $input): int
    {
        $days = $input->getOption('raw-days', self::DEFAULT_RAW_DAYS);
        if (is_string($days) && ctype_digit($days)) {
            return (int) $days;
        }

        return is_int($days) ? $days : self::DEFAULT_RAW_DAYS;
    }

    // ------------------------------------------------------------------
    // REQ-341: compacted layer (archive/compacted/index.md)
    // ------------------------------------------------------------------

    /**
     * Rebuilds <folder>/archive/compacted/index.md from archive/original/ (and
     * legacy flat archive/ files) without any LLM: frontmatter first, H1 fallback.
     */
    private function writeCompactedIndex(string $folder): bool
    {
        $archive = $folder . '/archive';
        $sources = [];

        foreach ([['original', $archive . '/original'], ['flat', $archive]] as [$kind, $dir]) {
            if (!is_dir($dir)) {
                continue;
            }
            foreach ((array) scandir($dir) as $entry) {
                if (!is_file($dir . '/' . $entry) || !str_ends_with(strtolower($entry), '.md')) {
                    continue;
                }
                if (in_array(strtolower($entry), self::INFRA_FILES, true)) {
                    continue;
                }
                $sources[] = ['path' => $dir . '/' . $entry, 'name' => $entry, 'link' => $kind === 'original' ? '../original/' : '../'];
            }
        }

        usort($sources, static fn (array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));

        $rows = [];
        foreach ($sources as $source) {
            $stem = (string) preg_replace('/\.md$/i', '', $source['name']);
            $id = $this->readFrontmatterField($source['path'], 'id');
            $title = $this->readFrontmatterField($source['path'], 'title');
            $date = $this->readFrontmatterField($source['path'], 'date');
            $status = $this->readStatus($source['path']);
            $summary = $this->readFrontmatterField($source['path'], 'summary_short');
            if ($summary === '') {
                $summary = $this->readFrontmatterField($source['path'], 'summary_medium');
            }
            $head = $this->readHeadFallback($source['path']);
            if ($title === '') {
                $title = $head['title'];
            }
            if ($summary === '') {
                $summary = $head['summary'];
            }

            $rows[] = sprintf(
                '| %s | %s | %s | %s | %s | [%s](%s%s) |',
                $this->cell($id !== '' ? $id : $stem),
                $this->cell($title !== '' ? $title : $stem),
                $this->cell($date !== '' ? $date : '-'),
                $this->cell($status !== '' ? $status : '-'),
                $this->cell($this->truncate($summary !== '' ? $summary : '-', 220)),
                $this->cell($source['name']),
                $source['link'],
                str_replace('%2F', '/', rawurlencode($source['name']))
            );
        }

        $label = basename($folder);
        $content = "---\n"
            . "id: \"COMPACTED-" . strtoupper($label) . "\"\n"
            . "title: \"SÃ­ntese compactada de {$label}/archive/original/\"\n"
            . "status: \"generated\"\n"
            . "generated_by: \"c2f ai:archive-memory v2 (REQ-341)\"\n"
            . "---\n\n"
            . "# SÃ­ntese compactada â€” {$label}\n\n"
            . "Gerado deterministicamente por `c2f ai:archive-memory` (sem LLM) a partir do frontmatter e do cabeÃ§alho de cada original. NÃ£o edite Ã  mÃ£o: a prÃ³xima execuÃ§Ã£o regenera este arquivo.\n\n"
            . "| ID | TÃ­tulo | Data | Status | Resumo Executivo | Original |\n"
            . "| --- | --- | --- | --- | --- | --- |\n"
            . ($rows === [] ? '' : implode("\n", $rows) . "\n");

        $target = $archive . '/compacted/index.md';
        if (is_file($target) && file_get_contents($target) === $content) {
            return false;
        }
        if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0775, true) && !is_dir(dirname($target))) {
            return false;
        }
        file_put_contents($target, $content);

        return true;
    }

    /**
     * @return array{title: string, summary: string}
     */
    private function readHeadFallback(string $file): array
    {
        $content = @file_get_contents($file, false, null, 0, 8192);
        $result = ['title' => '', 'summary' => ''];
        if ($content === false) {
            return $result;
        }

        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;
        $content = preg_replace('/\A---\r?\n.*?\r?\n---\r?\n/s', '', $content) ?? $content;

        foreach (preg_split('/\r?\n/', $content) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if ($result['title'] === '' && preg_match('/^#\s+(.+)$/', $line, $match) === 1) {
                $result['title'] = trim($match[1]);
                continue;
            }
            if ($result['title'] !== '' && $result['summary'] === '' && preg_match('/^[#|<>`-]/', $line) !== 1) {
                $result['summary'] = $line;
                break;
            }
        }

        return $result;
    }

    /** Escapes a table cell: strips markdown links (no orphan risk) and pipes/newlines. */
    private function cell(string $text): string
    {
        $text = (string) preg_replace('/\[([^\]]*)\]\([^)]*\)/', '$1', $text);
        $text = str_replace(["\r", "\n", '|'], [' ', ' ', '\\|'], $text);

        return trim($text);
    }

    private function truncate(string $text, int $max): string
    {
        return mb_strlen($text) > $max ? rtrim(mb_substr($text, 0, $max - 1)) . 'â€¦' : $text;
    }

    // ------------------------------------------------------------------
    // REQ-341: thematic folder catalog in memory/index.md
    // ------------------------------------------------------------------

    private function syncThematicCatalog(string $memoryPath, string $memoryDir, OutputInterface $output, bool $dryRun): void
    {
        $indexFile = $memoryPath . '/index.md';
        if (!is_file($indexFile)) {
            $output->info("{$memoryDir}/index.md not found: thematic folder catalog skipped.");
            return;
        }

        $content = (string) file_get_contents($indexFile);
        $eol = str_contains($content, "\r\n") ? "\r\n" : "\n";
        $block = str_replace("\n", $eol, $this->buildCatalogBlock($memoryPath));

        $pattern = '/' . preg_quote(self::CATALOG_BEGIN, '/') . '.*?' . preg_quote(self::CATALOG_END, '/') . '/s';
        if (preg_match($pattern, $content) === 1) {
            $updated = (string) preg_replace_callback($pattern, static fn (): string => $block, $content, 1);
        } else {
            $updated = rtrim($content, "\r\n") . $eol . $eol . '## Pastas TemÃ¡ticas (gerado por ai:archive-memory)' . $eol . $eol . $block . $eol;
        }

        if ($updated === $content) {
            $output->info("Thematic folder catalog in {$memoryDir}/index.md is up to date.");
            return;
        }

        if ($dryRun) {
            $output->info("Dry run: thematic folder catalog in {$memoryDir}/index.md would be updated.");
            return;
        }

        file_put_contents($indexFile, $updated);
        $output->success("Thematic folder catalog updated in {$memoryDir}/index.md (content outside the block preserved).");
    }

    private function buildCatalogBlock(string $memoryPath): string
    {
        $rows = [];
        $this->collectCatalogRows($memoryPath, '', 1, $rows);

        return self::CATALOG_BEGIN . "\n"
            . "<!-- Gerado por `c2f ai:archive-memory` (REQ-341). Edite fora deste bloco; a finalidade vem do index.md/README.md de cada pasta. -->\n\n"
            . "| Pasta | Finalidade | Ativos | Arquivados |\n"
            . "| --- | --- | ---: | ---: |\n"
            . implode("\n", $rows) . ($rows === [] ? '' : "\n")
            . self::CATALOG_END;
    }

    /**
     * @param array<int, string> $rows
     */
    private function collectCatalogRows(string $memoryPath, string $relative, int $depth, array &$rows): void
    {
        $dir = $memoryPath . ($relative === '' ? '' : '/' . $relative);
        $names = [];
        foreach ((array) scandir($dir) as $entry) {
            if ($entry === '.' || $entry === '..' || $entry[0] === '.') {
                continue;
            }
            if (is_dir($dir . '/' . $entry) && !in_array(strtolower($entry), self::CATALOG_HIDDEN_DIRS, true)) {
                $names[] = $entry;
            }
        }
        sort($names, SORT_NATURAL | SORT_FLAG_CASE);

        foreach ($names as $name) {
            $path = ($relative === '' ? '' : $relative . '/') . $name;
            $abs = $memoryPath . '/' . $path;
            $active = $this->countActiveMarkdown($abs);

            // Depth 2 only lists thematic subfolders that hold their own documents.
            if ($depth > 1 && $active === 0 && $this->findPurposeFile($abs) === null) {
                continue;
            }

            $link = str_replace('%2F', '/', rawurlencode($path)) . '/';
            $rows[] = sprintf(
                '| [%s/](%s) | %s | %d | %d |',
                $this->cell($path),
                $link,
                $this->cell($this->extractPurpose($abs)),
                $active,
                $this->countArchivedMarkdown($abs)
            );

            if ($depth < 2) {
                $this->collectCatalogRows($memoryPath, $path, $depth + 1, $rows);
            }
        }
    }

    private function countActiveMarkdown(string $dir): int
    {
        $count = 0;
        foreach ((array) scandir($dir) as $entry) {
            if (is_file($dir . '/' . $entry) && str_ends_with(strtolower($entry), '.md') && !in_array(strtolower($entry), self::INFRA_FILES, true)) {
                $count++;
            }
        }

        return $count;
    }

    private function countArchivedMarkdown(string $dir): int
    {
        $count = 0;
        foreach (['/archive/original', '/archive'] as $suffix) {
            if (!is_dir($dir . $suffix)) {
                continue;
            }
            foreach ((array) scandir($dir . $suffix) as $entry) {
                if (is_file($dir . $suffix . '/' . $entry) && str_ends_with(strtolower($entry), '.md') && !in_array(strtolower($entry), self::INFRA_FILES, true)) {
                    $count++;
                }
            }
        }

        return $count;
    }

    private function findPurposeFile(string $dir): ?string
    {
        foreach (['README.md', 'index.md', 'INDEX.md'] as $name) {
            if (is_file($dir . '/' . $name)) {
                return $dir . '/' . $name;
            }
        }

        return null;
    }

    private function extractPurpose(string $dir): string
    {
        $file = $this->findPurposeFile($dir);
        if ($file === null) {
            return self::PURPOSE_PLACEHOLDER;
        }

        foreach (['summary_short', 'description', 'purpose'] as $field) {
            $value = $this->readFrontmatterField($file, $field);
            if ($value !== '') {
                return $this->truncate($value, 140);
            }
        }

        $head = $this->readHeadFallback($file);
        $text = $head['summary'] !== '' ? $head['summary'] : '';
        if ($text === '') {
            return self::PURPOSE_PLACEHOLDER;
        }

        return $this->truncate((string) preg_replace('/[*_]{1,2}/', '', $text), 140);
    }

    // ------------------------------------------------------------------
    // REQ-341: evidence hygiene (validation/ alert, raw/active prune)
    // ------------------------------------------------------------------

    /**
     * Reports heavy evidence (screenshots, logs, HTML, big JSON dumps) sitting in
     * memory/validation/. Report only: nothing is moved or deleted (DEC-136).
     */
    private function reportHeavyEvidence(string $memoryPath, string $memoryDir, OutputInterface $output): int
    {
        $validation = $memoryPath . '/validation';
        if (!is_dir($validation)) {
            return 0;
        }

        $groups = [];
        $total = 0;
        $bytes = 0;
        $stack = [$validation];

        while ($stack !== []) {
            $dir = array_pop($stack);
            foreach ((array) scandir($dir) as $entry) {
                if ($entry === '.' || $entry === '..') {
                    continue;
                }
                $path = $dir . '/' . $entry;
                if (is_dir($path)) {
                    $stack[] = $path;
                    continue;
                }

                $extension = strtolower(pathinfo($entry, PATHINFO_EXTENSION));
                $size = (int) @filesize($path);
                $heavy = in_array($extension, self::HEAVY_EXTENSIONS, true)
                    || ($extension === 'json' && $size > self::HEAVY_JSON_BYTES)
                    || ($extension !== 'md' && $size > self::HEAVY_ANY_BYTES);
                if (!$heavy) {
                    continue;
                }

                $relative = ltrim(substr($this->normalizePath($dir), strlen($this->normalizePath($validation))), '/');
                $key = $relative === '' ? '.' : explode('/', $relative)[0];
                $groups[$key] ??= ['files' => 0, 'bytes' => 0, 'types' => []];
                $groups[$key]['files']++;
                $groups[$key]['bytes'] += $size;
                $groups[$key]['types'][$extension] = true;
                $total++;
                $bytes += $size;
            }
        }

        if ($total === 0) {
            return 0;
        }

        ksort($groups, SORT_NATURAL | SORT_FLAG_CASE);
        $rows = [];
        foreach (array_slice($groups, 0, 25, true) as $key => $group) {
            $types = array_keys($group['types']);
            sort($types);
            $rows[] = [$memoryDir . '/validation/' . ($key === '.' ? '' : $key . '/'), (string) $group['files'], $this->formatBytes($group['bytes']), implode(',', $types)];
        }

        $output->section('Heavy evidence in validation/ (alert)');
        $output->table(['Location', 'Heavy files', 'Size', 'Types'], $rows);
        $output->warning(sprintf(
            '%d heavy evidence file(s) (%s) in %s/validation/. Relocate screenshots, logs, HTML and dumps to %s/raw/active/ (validation/ keeps only checklists and light Markdown reports). Nothing was moved or deleted (DEC-136); use --prune-raw --apply only for raw/active.',
            $total,
            $this->formatBytes($bytes),
            $memoryDir,
            $memoryDir
        ));

        return $total;
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 1) . ' MB';
        }

        return number_format($bytes / 1024, 1) . ' KB';
    }

    /**
     * Top-level entries of raw/active/ whose newest file is older than $days.
     *
     * @return array<int, array{name: string, path: string, is_dir: bool, files: int, bytes: int, mtime: int}>
     */
    private function planRawPrune(string $memoryPath, int $days): array
    {
        $active = $memoryPath . '/raw/active';
        if (!is_dir($active)) {
            return [];
        }

        $limit = time() - ($days * 86400);
        $plan = [];

        foreach ((array) scandir($active) as $entry) {
            if ($entry === '.' || $entry === '..' || in_array(strtolower($entry), ['.gitkeep', 'readme.md', 'index.md'], true)) {
                continue;
            }
            $path = $active . '/' . $entry;
            $info = $this->inventory($path);
            if ($info['files'] === 0 && !is_dir($path)) {
                continue;
            }
            if ($info['mtime'] > $limit) {
                continue;
            }
            $plan[] = ['name' => $entry, 'path' => $this->normalizePath($path), 'is_dir' => is_dir($path)] + $info;
        }

        usort($plan, static fn (array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));

        return $plan;
    }

    /**
     * @return array{files: int, bytes: int, mtime: int, sha256: string}
     */
    private function inventory(string $path): array
    {
        if (is_file($path)) {
            return ['files' => 1, 'bytes' => (int) filesize($path), 'mtime' => (int) filemtime($path), 'sha256' => (string) hash_file('sha256', $path)];
        }

        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $files[$this->normalizePath($file->getPathname())] = $file;
            }
        }
        ksort($files);

        $base = $this->normalizePath($path);
        $hash = hash_init('sha256');
        $bytes = 0;
        $mtime = (int) @filemtime($path);
        $newest = 0;
        foreach ($files as $name => $file) {
            hash_update($hash, substr($name, strlen($base)) . ':' . hash_file('sha256', $file->getPathname()) . "\n");
            $bytes += (int) $file->getSize();
            $newest = max($newest, (int) $file->getMTime());
        }

        return ['files' => count($files), 'bytes' => $bytes, 'mtime' => $newest > 0 ? $newest : $mtime, 'sha256' => hash_final($hash)];
    }

    /**
     * @param array<int, array<string, mixed>> $plan
     */
    private function reportRawPlan(OutputInterface $output, string $memoryDir, array $plan, int $days, bool $applying): void
    {
        $output->section('raw/active hygiene (--prune-raw)');
        if ($plan === []) {
            $output->info("No {$memoryDir}/raw/active entry is older than {$days} day(s).");
            return;
        }

        $rows = [];
        foreach ($plan as $item) {
            $rows[] = [$item['name'] . ($item['is_dir'] ? '/' : ''), (string) $item['files'], $this->formatBytes((int) $item['bytes']), date('Y-m-d', (int) $item['mtime'])];
        }
        $output->table(['Entry', 'Files', 'Size', 'Last modified'], $rows);

        if ($applying) {
            $output->info("Compacted trace goes to {$memoryDir}/raw/archive/compacted/ first; originals are moved (never deleted) to {$memoryDir}/raw/archive/original/.");
        } else {
            $output->info('Plan only. Re-run with --prune-raw --apply (without --dry-run) to write the compacted trace and move the entries. Nothing is ever deleted (DEC-136).');
        }
    }

    /**
     * Writes the compacted trace, then moves entries into raw/archive/original/.
     *
     * @param array<int, array<string, mixed>> $plan
     * @param array<string, string> $moveMap
     * @return int Entries moved, or -1 on failure.
     */
    private function applyRawPrune(string $memoryPath, array $plan, array &$moveMap, OutputInterface $output): int
    {
        $archive = $memoryPath . '/raw/archive';
        $original = $archive . '/original';
        $compacted = $archive . '/compacted';

        foreach ([$original, $compacted] as $dir) {
            if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
                $output->error("Could not create folder: {$dir}");
                return -1;
            }
        }

        // 1. Trace first: existing originals plus the planned entries.
        $entries = [];
        foreach ((array) scandir($original) as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $entries[$entry] = $this->inventory($original . '/' . $entry) + ['is_dir' => is_dir($original . '/' . $entry)];
        }
        foreach ($plan as $item) {
            if (!isset($entries[$item['name']])) {
                $entries[$item['name']] = ['files' => $item['files'], 'bytes' => $item['bytes'], 'mtime' => $item['mtime'], 'sha256' => $this->inventory($item['path'])['sha256'], 'is_dir' => $item['is_dir']];
            }
        }
        ksort($entries, SORT_NATURAL | SORT_FLAG_CASE);

        $rows = [];
        foreach ($entries as $name => $info) {
            $rows[] = sprintf(
                '| %s | %d | %s | %s | `%s` | [%s](../original/%s) |',
                $this->cell($name . ($info['is_dir'] ? '/' : '')),
                $info['files'],
                $this->formatBytes((int) $info['bytes']),
                date('Y-m-d', (int) $info['mtime']),
                substr((string) $info['sha256'], 0, 16),
                $this->cell($name),
                str_replace('%2F', '/', rawurlencode($name)) . ($info['is_dir'] ? '/' : '')
            );
        }

        $trace = "---\nid: \"COMPACTED-RAW\"\ntitle: \"Rastro compactado de raw/archive/original/\"\nstatus: \"generated\"\ngenerated_by: \"c2f ai:archive-memory v2 (REQ-341)\"\n---\n\n"
            . "# Rastro compactado â€” raw/archive\n\n"
            . "InventÃ¡rio determinÃ­stico (arquivos, tamanho, Ãºltima modificaÃ§Ã£o e SHA-256 truncado) das evidÃªncias brutas preservadas em `../original/`. Nada Ã© apagado (DEC-136).\n\n"
            . "| Entrada | Arquivos | Tamanho | Modificado | SHA-256 | Original |\n| --- | ---: | ---: | --- | --- | --- |\n"
            . implode("\n", $rows) . "\n";
        file_put_contents($compacted . '/index.md', $trace);

        // 2. Move (never delete), mapping every markdown file for link rewriting.
        $moved = 0;
        foreach ($plan as $item) {
            $destination = $original . '/' . $item['name'];
            if (file_exists($destination)) {
                $output->warning("Skipped (already in raw/archive/original): {$item['name']}");
                continue;
            }

            $markdown = [];
            if ($item['is_dir']) {
                $markdown = $this->collectMarkdownFiles($item['path']);
            } elseif (str_ends_with(strtolower($item['name']), '.md')) {
                $markdown = [$item['path']];
            }

            if (!@rename($item['path'], $destination)) {
                $output->error("Could not move: {$item['path']}");
                return -1;
            }

            $base = $this->normalizePath($destination);
            foreach ($markdown as $file) {
                $suffix = $item['is_dir'] ? substr($file, strlen($item['path'])) : '';
                $moveMap[$this->mapKey($file)] = $base . $suffix;
            }
            $moved++;
        }

        return $moved;
    }
}
