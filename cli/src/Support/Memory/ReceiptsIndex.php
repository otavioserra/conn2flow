<?php

declare(strict_types=1);

namespace Conn2Flow\Cli\Support\Memory;

use Closure;
use RuntimeException;

/**
 * Index of the receipts in memory/raw/inbox, byte-identical to mdd_client.core.receipts.
 *
 * The MDD Hub owns that folder: it stores *.json receipts and rewrites index.md as
 * a plain list. Receipts are listed by name, never read, and handwritten content of
 * the index is kept. The Hub and editors do not take memory/.mdd.lock, so update()
 * writes only over the bytes it has just read.
 */
final class ReceiptsIndex
{
    private const ATTEMPTS = 100;
    private const PAUSE = 50_000; // Microseconds between attempts: five seconds in all.
    private const GRACE = 40; // Readings that an empty index is given before it counts as empty: two seconds.
    private const BOM = "\xEF\xBB\xBF";
    private const TITLE = '# Review inbox';
    private const GENERIC_TITLE = '# index — inbox';
    // Leftovers of the generic renderers.
    private const START = '<!-- mdd:index:start -->';
    private const END = '<!-- mdd:index:end -->';
    private const TABLE = ['| ID | Title | Executive summary | Relative link | Status |', '| --- | --- | --- | --- | --- |'];
    // Python's str.isspace() and \w: PCRE's \s and \w differ (U+001C-1F, and marks since PCRE2 10.43).
    private const S = '\x{09}-\x{0D}\x{1C}-\x{20}\x{85}\x{A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}';
    private const W = '\p{L}\p{N}_';
    private const SAFE = '/\A[' . self::W . '.~-]+\z/u'; // The same characters stay literal in a label and in a bare target.
    private const HEADING = '/\A {0,3}#{1,6}(?:[ \t]|\r?\n|\z)/u';
    private const FENCE = '/\A {0,3}(`{3,}|~{3,})/u';
    private const ITEM = '/\A ?[-*+][ \t]/u';
    private const UNDERLINE = '/\A {0,3}(?:=+|-+)\z/u';
    private const PRODUCED = '/\A- \[([^\/\\\\:]*)\]\((\1\.(?i:json))\)\z/u';
    private const ESCAPED = '/\A- \[[^\]]*\]\(<([^<>\/\\\\]*)>\)\z/u';
    private const LISTED = '/\A ?[-*+][ \t]+(?:\[[ xX]\][ \t]+)?\[.*?\]\('
        . '(?:<(?<angle>[^<>&]*)>|(?<bare>(?!<)[^()&' . self::S . ']*))(?:[ \t]+"[^"]*")?\)/u';
    private const ESCAPE = '/\\\\[!-\/:-@\[-`{-~]/u'; // Markdown reads the target without this backslash: another name.
    private const ROW = '/\A(?:\| (.*) \| \1 \| See source \| \[source\]\(<[^<>]*>\) \| indexed \|'
        . '|\| [^|]* \| [^|]* \| [^|]* \| \[source\]\(<[^<>\/]*\.md>\) \| [^|]* \|)\z/iu';
    private const DIRECTORIES = '/\A## Directories\r?\n\r?\n(?>- \[[^\n]*\]\(<[^<>\/\n]*\/index\.md>\)[' . self::S . ']*)++\z/u';

    private Closure $reader;
    private Closure $pause;
    private Closure $warn;

    /** The parameters replace the disk reading, the waiting and the warning in tests. */
    public function __construct(?Closure $reader = null, ?Closure $pause = null, ?Closure $warn = null)
    {
        $this->reader = $reader ?? static fn(string $path): string|false => @file_get_contents($path);
        $this->pause = $pause ?? static fn() => usleep(self::PAUSE);
        $this->warn = $warn ?? static fn(string $message) => file_put_contents('php://stderr', $message . PHP_EOL);
    }

    /** Only the repository's own memory/raw/inbox; other inbox or JSON folders keep the table. */
    public static function applies(string $root, string $directory): bool
    {
        $real = realpath($directory);
        $inbox = implode(DIRECTORY_SEPARATOR, [$root, 'memory', 'raw', 'inbox']);
        return $real !== false && (self::windows() ? strcasecmp($real, $inbox) === 0 : $real === $inbox);
    }

    /** Selection and order of the producer: sorted(Path.glob('*.json')). @return list<string> */
    public static function receipts(string $directory): array
    {
        $names = scandir($directory);
        if ($names === false) {
            throw new RuntimeException('Cannot read directory.');
        }
        $names = array_values(array_filter($names, static fn(string $name) =>
            str_ends_with(self::windows() ? strtolower($name) : $name, '.json')));
        $key = static fn(string $name) => self::windows() ? mb_strtolower($name, 'UTF-8') : $name;
        usort($names, static fn(string $a, string $b) => strcmp($key($a), $key($b)));
        return $names;
    }

    public function warn(string $message): void
    {
        ($this->warn)('[INDEX-WARNING] ' . $message);
    }

    /** Null when the index does not exist. */
    public function read(string $path): ?string
    {
        clearstatcache(true, $path);
        $data = ($this->reader)($path);
        if ($data !== false) {
            return $data;
        }
        clearstatcache(true, $path);
        if (file_exists($path)) {
            throw new IndexBusy('Cannot read ' . $path, true);
        }
        return null;
    }

    /** The index once it is neither empty nor half written, for who changes it outside update(). */
    public function readSettled(string $path): ?string
    {
        $settled = self::settling();
        $cause = null;
        for ($n = 0; $n < self::ATTEMPTS; $n++) {
            if ($cause) {
                ($this->pause)();
            }
            try {
                $current = $this->read($path);
                if ($settled($current)) {
                    return $current;
                }
                $cause = new IndexBusy($path . ' is still being saved by another program');
            } catch (IndexBusy $e) {
                $cause = $e;
            }
        }
        throw $cause;
    }

    /**
     * Render and write until the index matches the folder.
     *
     * An index that keeps changing is a warning, not an error: an error would make
     * memory:set undo the document, and the next run completes the list.
     *
     * @param callable(?string): string $render
     * @param callable(string, callable(): bool): void $write asks the second argument right before replacing
     */
    public function update(string $path, callable $render, callable $write): void
    {
        $settled = self::settling();
        $cause = null;
        for ($n = 0; $n < self::ATTEMPTS; $n++) {
            if ($cause) {
                ($this->pause)();
            }
            try {
                $current = $this->read($path);
                if (!$settled($current)) {
                    throw new IndexBusy($path . ' is empty or still being saved by another program');
                }
                $data = $render($current);
                if ($data === $current) {
                    return;
                }
                $write($data, fn(): bool => $this->read($path) === $current);
                if (self::blank($current)) {
                    $this->warn($path . ' stayed empty and was rebuilt from the receipts; if it had notes, restore them.');
                }
                $cause = null;
            } catch (IndexBusy $e) {
                $cause = $e;
            }
        }
        if ($cause?->denied) {
            throw $cause;
        }
        $this->warn($path . ' kept changing; run c2f memory:index memory/raw/inbox again.');
    }

    /** The index exists without any text: nobody wrote it, or another program has just emptied it to save it. */
    private static function blank(?string $current): bool
    {
        return $current !== null && trim($current, self::BOM . " \t\r\n") === '';
    }

    /**
     * Tell an empty index from one that another program is still saving.
     *
     * An empty index only counts after GRACE + 1 readings in a row, and the text that
     * returns only counts when two readings agree: it may be half written.
     *
     * @return Closure(?string): bool
     */
    private static function settling(): Closure
    {
        $blanks = 0;
        $busy = false;
        $last = null;
        return static function (?string $current) use (&$blanks, &$busy, &$last): bool {
            [$previous, $last] = [$last, $current];
            if (self::blank($current)) {
                $busy = true;
                return ++$blanks > self::GRACE;
            }
            $blanks = 0;
            $busy = $busy && $current !== $previous;
            return !$busy;
        };
    }

    /**
     * Producer's list for the names, followed by the handwritten content of $current.
     *
     * Only the generated list right under the title is rewritten. Everything after the
     * first handwritten line stays, even if it links to a receipt that left.
     *
     * @param list<string> $names
     */
    public static function render(array $names, ?string $current): string
    {
        $text = $current ?? '';
        if (preg_match('//u', $text) !== 1) {
            throw new RuntimeException('The receipts index is not UTF-8 and was left untouched; save it as UTF-8.');
        }
        $bom = str_starts_with($text, self::BOM) ? self::BOM : '';
        $text = substr($text, strlen($bom));
        $newline = str_ends_with(explode("\n", $text, 2)[0], "\r") ? "\r\n" : "\n";

        $lines = self::lines($text);
        $front = self::frontmatter($text);
        $first = count(self::lines($front));
        if ($front !== '' && !str_ends_with($front, "\n")) {
            $lines[$first - 1] .= $newline;
        }
        $scan = static fn(array $lines): array => array_merge(array_fill(0, $first, true), self::opaque(array_slice($lines, $first)));

        $opaque = $scan($lines);
        $title = $generic = null;
        foreach ($lines as $n => $line) {
            if (!$opaque[$n]) {
                $line = self::rstrip($line);
                $title ??= $line === self::TITLE ? $n : null;
                $generic ??= mb_strtolower($line, 'UTF-8') === self::GENERIC_TITLE ? $n : null;
            }
        }
        $title ??= $generic;
        if ($title !== null) {
            $lines[$title] = self::TITLE . $newline;
        } else { // Handwritten index without the producer's title: it goes on top.
            $title = $first;
            array_splice($lines, $title, 0, [self::TITLE . $newline, $newline]);
        }
        $lines = self::upgrade($lines, $title, $names);
        while (($repaired = self::repair($lines, $opaque = $scan($lines), $title)) !== $lines) { // A leftover may hide another.
            $lines = $repaired;
        }

        $end = self::sectionEnd($lines, $opaque, $title);
        $before = implode('', array_slice($lines, 0, $title));
        $section = array_slice($lines, $title + 1, $end - $title - 1);
        $rest = implode('', array_slice($lines, $end));
        [$start, $stop] = self::run($section);
        $notes = array_slice($section, $stop);
        $listed = [];
        foreach ($notes as $n => $line) {
            if (!$opaque[$title + 1 + $stop + $n]) {
                $listed[] = self::listed($line, $names);
            }
        }
        // The list never shrinks because of a remark below it.
        $listed = array_diff(array_filter($listed, is_string(...)), array_map(self::generated(...), array_slice($section, $start, $stop - $start)));
        $entries = array_map(self::entry(...), array_values(array_diff($names, $listed)));
        $head = $bom . $before . self::TITLE . $newline . $newline;
        $kept = implode('', $notes);
        if (self::isBlank($kept)) {
            return $head . implode($newline, $entries) . $newline . ($rest !== '' && $entries ? $newline : '') . $rest;
        }
        if ($entries) {
            $below = [$lines[$title], ...array_slice($lines, $title + 1 + $stop)];
            $entry = self::generated($notes[0]) !== null || self::upgrade($below, 0, $names) !== $below;
            $glued = $start < $stop || (self::match(self::ITEM, $notes[0]) && !$entry); // Else it would join the list next time.
            return $head . implode($newline, $entries) . $newline . ($glued ? '' : $newline) . $kept . $rest;
        }
        return $start < $stop
            ? $head . $newline . ltrim($kept, "\r\n") . $rest
            : $bom . $before . implode('', array_slice($lines, $title));
    }

    private static function windows(): bool
    {
        return DIRECTORY_SEPARATOR === '\\';
    }

    /** @return array<int|string, ?string> Empty without a match; a PCRE failure must not pass for one. */
    private static function match(string $pattern, string $subject): array
    {
        $found = preg_match($pattern, $subject, $match, PREG_UNMATCHED_AS_NULL);
        if ($found === false) {
            throw new RuntimeException('Cannot analyze the receipts index: ' . preg_last_error_msg());
        }
        return $match;
    }

    /** @return list<string> Lines with their endings; only "\n" separates. */
    private static function lines(string $text): array
    {
        $lines = explode("\n", $text);
        $last = array_pop($lines);
        $lines = array_map(static fn(string $line) => $line . "\n", $lines);
        return $last === '' ? $lines : [...$lines, $last];
    }

    /** Including both delimiters; empty when there is none. Two steps, because one lazy pattern exhausts PCRE on long files. */
    private static function frontmatter(string $text): string
    {
        $open = strlen(self::match('/\A---\r?\n/', $text)[0] ?? '');
        if ($open === 0 || preg_match('/\n---(?:\r?\n|\z)/', $text, $close, PREG_OFFSET_CAPTURE, $open) !== 1) {
            return '';
        }
        return substr($text, 0, $close[0][1] + strlen($close[0][0]));
    }

    private static function rstrip(string $text): string
    {
        // Possessive from the last visible character: linear even on long runs of spaces.
        return self::match('/\A(?:[' . self::S . ']*+[^' . self::S . ']++)*+/u', $text)[0];
    }

    private static function isBlank(string $text): bool
    {
        return self::rstrip($text) === '';
    }

    private static function stem(string $name): string
    {
        $dot = strrpos($name, '.');
        return $dot === false || $dot === 0 || $dot === strlen($name) - 1 ? $name : substr($name, 0, $dot);
    }

    private static function entry(string $name): string
    {
        $stem = self::stem($name);
        if (preg_match(self::SAFE, $name) === 1) {
            return "- [$stem]($name)";
        }
        if (preg_match('//u', $stem) !== 1) { // POSIX accepts any byte in a name.
            $stem = preg_replace('/(?:[\x00-\x7F]|[\xC2-\xDF][\x80-\xBF]|\xE0[\xA0-\xBF][\x80-\xBF]|[\xE1-\xEC\xEE\xEF][\x80-\xBF]{2}'
                . '|\xED[\x80-\x9F][\x80-\xBF]|\xF0[\x90-\xBF][\x80-\xBF]{2}|[\xF1-\xF3][\x80-\xBF]{3}|\xF4[\x80-\x8F][\x80-\xBF]{2})(*SKIP)(*FAIL)|./s', '?', $stem);
        }
        $label = trim(preg_replace('/[' . self::S . ']+/u', ' ', $stem), ' ');
        $label = preg_replace_callback('/[^' . self::W . ' .,~()-]/u', static fn(array $match) => '&#' . mb_ord($match[0], 'UTF-8') . ';', $label);
        return "- [$label](<" . rawurlencode($name) . '>)';
    }

    private static function decode(string $target): ?string
    {
        $name = rawurldecode(str_starts_with($target, './') ? substr($target, 2) : $target);
        return self::windows() && preg_match('//u', $name) !== 1 ? null : $name;
    }

    /** Receipt name when the line carries nothing beyond a generated entry. */
    private static function generated(string $line): ?string
    {
        $line = self::rstrip($line);
        if ($match = self::match(self::PRODUCED, $line)) {
            return $match[2];
        }
        if ($match = self::match(self::ESCAPED, $line)) {
            $name = self::decode($match[1]);
            return $name !== null && self::entry($name) === $line ? $name : null;
        }
        return null;
    }

    /** @param list<string> $names */
    private static function listed(string $line, array $names): ?string
    {
        $match = self::match(self::LISTED, $line);
        if (!$match) {
            return null;
        }
        $target = $match['angle'] ?? $match['bare'];
        if (self::match(self::ESCAPE, $target)) {
            return null;
        }
        $name = self::decode($target);
        return $name !== null && in_array($name, $names, true) ? $name : null;
    }

    /**
     * Mark fenced code and HTML comments: neither headings nor entries live there.
     *
     * @param list<string> $lines
     * @return list<bool>
     */
    private static function opaque(array $lines): array
    {
        $result = [];
        $fence = '';
        $comment = false;
        foreach ($lines as $line) {
            $mark = self::match(self::FENCE, $line);
            if ($fence !== '') {
                $result[] = true;
                if ($mark && $mark[1][0] === $fence[0] && strlen($mark[1]) >= strlen($fence) && self::isBlank(substr($line, strlen($mark[0])))) {
                    $fence = '';
                }
            } elseif ($comment) {
                $result[] = true;
                $comment = !str_contains($line, '-->');
            } elseif (in_array(self::rstrip($line), [self::START, self::END], true)) {
                $result[] = false;
            } elseif ($mark) {
                $result[] = true;
                $fence = $mark[1];
            } elseif (self::match('/\A[' . self::S . ']*+<!--/u', $line)) {
                $result[] = true;
                $comment = !str_contains($line, '-->');
            } else {
                $result[] = false;
            }
        }
        return $result;
    }

    /** First ATX or setext heading after the title. */
    private static function sectionEnd(array $lines, array $opaque, int $title): int
    {
        for ($n = $title + 1; $n < count($lines); $n++) {
            if ($opaque[$n]) {
                continue;
            }
            if (self::match(self::HEADING, $lines[$n])) {
                return $n;
            }
            if (isset($lines[$n + 1]) && !self::isBlank($lines[$n]) && !self::match(self::ITEM, $lines[$n])
                && self::match(self::UNDERLINE, self::rstrip($lines[$n + 1]))) {
                return $n;
            }
        }
        return count($lines);
    }

    /** Drop generated rows, and the header once no other row depends on it. */
    private static function withoutTable(array $lines, array $opaque): array
    {
        $result = [];
        for ($i = 0; $i < count($lines);) {
            if ($opaque[$i] || array_map(self::rstrip(...), array_slice($lines, $i, 2)) !== self::TABLE) {
                $result[] = $lines[$i++];
                continue;
            }
            $header = array_slice($lines, $i, 2);
            $rows = [];
            for ($i += 2; $i < count($lines) && str_starts_with($lines[$i], '|'); $i++) {
                if (!self::match(self::ROW, self::rstrip($lines[$i]))) {
                    $rows[] = $lines[$i];
                }
            }
            if ($rows) {
                array_push($result, ...$header, ...$rows);
            }
        }
        return $result;
    }

    /** Undo the generic layouts: whole marked regions anywhere, loose tables only under the title. */
    private static function repair(array $lines, array $opaque, int $title): array
    {
        $count = count($lines);
        $marker = static function (int $from, array $marks) use ($lines, $opaque, $count): ?int {
            for ($n = $from; $n < $count; $n++) {
                if (!$opaque[$n] && in_array(self::rstrip($lines[$n]), $marks, true)) {
                    return $n;
                }
            }
            return null;
        };
        $end = self::sectionEnd($lines, $opaque, $title);
        $result = array_slice($lines, 0, $title + 1);
        $i = $title + 1;
        while ($i < $count) {
            if (self::rstrip($lines[$i]) !== self::START) {
                $stop = $marker($i + 1, [self::START]) ?? $count;
                $limit = max($i, min($stop, $end));
                $loose = self::withoutTable(array_slice($lines, $i, $limit - $i), array_slice($opaque, $i, $limit - $i));
                array_push($result, ...$loose);
                if ($limit === $end && count($loose) < $limit - $i && self::match(self::DIRECTORIES, implode('', array_slice($lines, $end)))) {
                    return $result;
                }
                array_push($result, ...array_slice($lines, $limit, $stop - $limit));
                $i = $stop;
                continue;
            }
            $close = $marker($i + 1, [self::START, self::END]);
            if ($close === null || self::rstrip($lines[$close]) === self::START) {
                $result[] = $lines[$i++];
                continue;
            }
            $inner = self::withoutTable(array_slice($lines, $i + 1, $close - $i - 1), array_slice($opaque, $i + 1, $close - $i - 1));
            if (!self::isBlank(implode('', $inner))) {
                array_push($result, $lines[$i], ...$inner, ...[$lines[$close]]);
            }
            $i = $close + 1;
        }
        return $result;
    }

    /** Whether something written by hand hangs from the entry that ends right before line $n. */
    private static function remark(array $lines, int $n): bool
    {
        $adjacent = $lines[$n] ?? '';
        if (!self::isBlank($adjacent) && !self::match(self::ITEM, $adjacent) && !self::match(self::HEADING, $adjacent)) {
            return true;
        }
        for (; $n < count($lines); $n++) {
            if (!self::isBlank($lines[$n])) {
                return str_starts_with($lines[$n], '  ') || str_starts_with($lines[$n], "\t");
            }
        }
        return false;
    }

    /**
     * Escape the raw entries that no line rule recognizes, such as names with a line break.
     *
     * Old producers wrote names as they are. Inside the generated list (same limits as
     * run()), the exact text of an entry for a receipt still in the folder is not
     * handwriting and must not hide the entries below it.
     */
    private static function upgrade(array $lines, int $title, array $names): array
    {
        $raw = [];
        foreach ($names as $name) {
            $text = '- [' . self::stem($name) . "]($name)";
            // Text that is not UTF-8 cannot be in the index.
            if (preg_match('//u', $name) === 1 && (str_contains($name, "\n") || self::generated($text) === null)) {
                $raw[$name] = $text;
            }
        }
        $first = self::firstText($lines, $title + 1);
        if (!$raw || $first > $title + 2) {
            return $lines;
        }
        $result = array_slice($lines, 0, $first);
        for ($n = $first; $n < count($lines); $n += $size) {
            [$entry, $size] = [$lines[$n], 1];
            foreach ($raw as $name => $text) {
                $height = substr_count($text, "\n") + 1;
                $found = implode('', array_slice($lines, $n, $height));
                $body = rtrim($found, "\r\n");
                if (str_replace("\r\n", "\n", $body) === $text) {
                    [$entry, $size] = [self::entry((string)$name) . substr($found, strlen($body)), $height];
                    break;
                }
            }
            if (self::generated($entry) === null || self::remark($lines, $n + $size)) {
                break;
            }
            $result[] = $entry;
        }
        return [...$result, ...array_slice($lines, $n)];
    }

    private static function firstText(array $lines, int $from): int
    {
        for ($n = $from; $n < count($lines) && self::isBlank($lines[$n]); $n++);
        return $n;
    }

    /**
     * The generated list: entries right after the title, up to the first line of any other kind.
     *
     * Two blank lines under the title are the empty list, so nothing below them is generated.
     *
     * @return array{int, int}
     */
    private static function run(array $section): array
    {
        $first = $n = self::firstText($section, 0);
        while ($first < 2 && $n < count($section) && self::generated($section[$n]) !== null && !self::remark($section, $n + 1)) {
            $n++;
        }
        return [$first, $n];
    }
}
