<?php

declare(strict_types=1);

namespace Conn2Flow\Cli\Support;

use Conn2Flow\Cli\Contracts\InputInterface;
use Conn2Flow\Cli\Contracts\OutputInterface;

/**
 * REQ-423/REQ-434 — executa os scripts de release sem perder o último argumento pedido (modo ou tipo do plugin).
 *
 * Os scripts assumem `automatic` quando o 4º argumento falta ou chega vazio, e uma release automática
 * publicada não tem volta. Por isso os argumentos chegam íntegros ao script ou o comando recusa antes de
 * criar o subprocesso. No plugin o risco é outro: `public` perdido vale `private` e publica o plugin errado.
 */
final class ReleaseScriptRunner
{
    private const MODES = ['automatic', 'manual'];

    /** Trecho comum da ajuda dos comandos de release. */
    public const HELP = "Refused before the script runs (exit 1): an invalid or empty last argument, extra arguments, any argument\n" .
        "starting with '-', and messages the shell cut or changed. For a multi-line message use ./c2f in Git Bash.";

    /**
     * Decodifica os argumentos (`=0A` é o byte 0x0A) e executa o script. O MSYS refaz a leitura da linha de
     * comando e, por exemplo, reduz `\\` a `\`; por isso só letras, dígitos e `=` atravessam o Windows.
     */
    private const DECODER = "b='\\x'; " . 'a=(); for x; do printf -v y %b "${x//=/"$b"}"; a+=("$y"); done; exec "$BASH" "${a[@]}"';

    /**
     * Motivo para não executar a release, ou null se os argumentos estão completos.
     *
     * @param string $name Nome do 4º argumento nas mensagens.
     * @param list<string> $values Valores aceitos no 4º argumento.
     */
    public static function refusal(InputInterface $input, OutputInterface $output, string $name = 'mode', array $values = self::MODES): ?string
    {
        foreach (array_slice($input->getRawArgv(), 1) as $token) {
            if (strlen($token) > 1 && $token[0] === '-') {
                return "Unexpected option '{$token}': release commands take only positional arguments, and a message cannot start with '-'.";
            }
        }

        $choices = implode(' or ', $values);
        $arguments = $input->getArguments();
        if (count($arguments) > 4) {
            return 'Too many arguments (' . count($arguments) . ', expected at most 4): a message was probably split by the shell quoting.';
        }
        foreach ([1, 2] as $i) {
            if (in_array(strtolower(trim($arguments[$i] ?? '')), $values, true)) {
                return "A message cannot be just '{$arguments[$i]}': an argument before the {$name} was probably lost by the shell.";
            }
        }
        $omitted = !isset($arguments[3]);
        if (!$omitted && !in_array($arguments[3], $values, true)) {
            return "Invalid release {$name} '{$arguments[3]}'. Use {$choices}.";
        }
        // Só há shell a conferir quando os argumentos são os deste processo.
        if (PHP_OS_FAMILY !== 'Windows' || $input->getRawArgv() !== ($_SERVER['argv'] ?? null)) {
            return null;
        }

        [$own, $parent] = self::commandTails((string)$input->getCommandName());
        if ($own === null) {
            if ($omitted) {
                return "Could not verify that the omitted {$name} was not lost by the shell. Pass the {$name} explicitly: {$choices}.";
            }
            $output->warning("Could not verify that the shell delivered the messages unchanged. The {$name} '{$arguments[3]}' is preserved.");
            return null;
        }

        return self::shellDamage($own, $parent, $omitted, $values)
            ? 'The shell cut or changed the arguments (line break, quote, %VARIABLE%, special character or empty argument). ' .
              'Run ./c2f in Git Bash, which keeps the messages intact; c2f.ps1 also keeps line breaks and %, but not double quotes.' .
              ($omitted ? " If the messages are correct, pass the {$name} explicitly: {$choices}." : '')
            : null;
    }

    /**
     * Compara o que o PHP recebeu com o que foi pedido. `$own` e `$parent` são o texto depois do nome do comando
     * na linha do php.exe e, se o c2f.bat/c2f.cmd foi aberto por `cmd.exe /c`, na linha desse cmd.exe.
     *
     * @param list<string> $values Valores aceitos no 4º argumento.
     */
    private static function shellDamage(string $own, ?string $parent, bool $omitted, array $values): bool
    {
        // O PowerShell 5.1 não escapa aspas: elas abrem ou fecham coladas em texto, ou ficam abertas no fim.
        $quoted = false;
        $backslashes = 0;
        $length = strlen($own);
        for ($i = 0; $i < $length; $i++) {
            if ($own[$i] === '"' && $backslashes % 2 === 0) {
                $before = $i === 0 ? ' ' : $own[$i - 1];
                $neighbor = $quoted ? ($own[$i + 1] ?? ' ') : $before;
                if (!ctype_space($neighbor)) {
                    return true;
                }
                $quoted = !$quoted;
            }
            $backslashes = $own[$i] === '\\' ? $backslashes + 1 : 0;
        }
        if ($quoted) {
            return true;
        }
        if ($parent === null) {
            // O PowerShell 5.1 descarta o argumento vazio e deixa só o espaço que o separava.
            return $omitted && str_ends_with($own, ' ');
        }

        // O cmd.exe corta na quebra de linha, expande %VAR% e interpreta & | < > ^ fora de aspas.
        $own = rtrim($own);
        if (!str_starts_with($parent, $own)) {
            return true;
        }
        // Com o 4º argumento omitido, o resto só pode ser o fim do `cmd /c` ou outro comando, nunca uma parte da mensagem.
        $rest = substr($parent, strlen($own));

        return $omitted && preg_match('/[\r\n]|\b(?:' . implode('|', $values) . ')\b|^\s+"$|^[&|<>^]/i', $rest) === 1;
    }

    /** @param list<string> $arguments */
    public static function run(string $script, array $arguments, string $cwd, OutputInterface $output): int
    {
        $command = array_merge(['bash', $script], $arguments);
        if (PHP_OS_FAMILY === 'Windows') {
            $bash = self::findBash();
            if ($bash === null) {
                $output->error('Git Bash not found: neither bash.exe nor git.exe from Git for Windows is in PATH (the WSL bash is not used).');
                return 1;
            }
            $encode = static fn (string $value): string => (string)preg_replace_callback(
                '/[^A-Za-z0-9]/',
                static fn (array $m): string => sprintf('=%02X', ord($m[0])),
                $value
            );
            $command = array_merge([$bash, '-c', self::DECODER, 'c2f'], array_map($encode, array_slice($command, 1)));
        }

        $write = static function (string $line) use ($output): void {
            $output->write($line);
        };
        $result = ProcessStreams::run($command, $cwd, null, $write, $write);
        if (!$result['started']) {
            $output->error("Failed to spawn process: bash {$script}. " . $result['error']);
            return 1;
        }
        if ($result['code'] !== 0 && trim($result['stderr']) !== '') {
            $output->error("Process exited with code {$result['code']} (stderr shown above).");
        }

        return $result['code'];
    }

    /**
     * Git Bash na ordem do PATH ou, na instalação padrão (só `Git\cmd` no PATH), ao lado do git.exe. O bash do WSL
     * (System32 e WindowsApps) fica de fora: ele não entende os caminhos do Windows.
     */
    private static function findBash(): ?string
    {
        $directories = array_filter(array_map(
            static fn (string $directory): string => rtrim(trim($directory, ' "'), '\\/'),
            explode(PATH_SEPARATOR, (string)getenv('PATH'))
        ));
        $windows = strtolower((string)getenv('SystemRoot')) . '\\';
        foreach ($directories as $directory) {
            $isWsl = str_starts_with(strtolower($directory) . '\\', $windows) || strtolower(basename($directory)) === 'windowsapps';
            if (!$isWsl && is_file($directory . '\\bash.exe')) {
                return $directory . '\\bash.exe';
            }
        }
        foreach ($directories as $directory) {
            $candidate = dirname($directory) . '\\bin\\bash.exe';
            if (is_file($directory . '\\git.exe') && is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Texto depois do nome do comando na linha deste processo e na do cmd.exe que abriu o c2f.bat/c2f.cmd. O
     * primeiro é null se não der para conferir; o segundo, se o pai não for esse cmd.exe (por exemplo, um cmd interativo).
     *
     * @return array{?string, ?string}
     */
    private static function commandTails(string $command): array
    {
        $script = '$p = Get-CimInstance Win32_Process -Filter "ProcessId=' . getmypid() . '"; '
            . '$o = Get-CimInstance Win32_Process -Filter "ProcessId=$($p.ParentProcessId)"; '
            . '$p.CommandLine, $o.Name, $o.CommandLine | ForEach-Object { [Convert]::ToBase64String([Text.Encoding]::UTF8.GetBytes("=$_")) }';
        // -EncodedCommand (UTF-16LE em base64) dispensa escapar as aspas; a saída em base64 evita a página de código.
        $encoded = base64_encode(implode("\0", str_split($script)) . "\0");
        $ignore = static function (string $line): void {
        };
        $result = ProcessStreams::run(
            [getenv('SystemRoot') . '\\System32\\WindowsPowerShell\\v1.0\\powershell.exe', '-NoProfile', '-NonInteractive', '-EncodedCommand', $encoded],
            null,
            null,
            $ignore,
            $ignore
        );
        $lines = array_map(
            static fn (string $line): string => substr((string)base64_decode($line, true), 1),
            preg_split('/\s+/', trim($result['stdout'])) ?: []
        );
        if ($result['code'] !== 0 || count($lines) !== 3) {
            return [null, null];
        }
        [$own, $parentName, $parent] = $lines;
        $name = '"?\s+"?' . preg_quote($command, '/') . '"?(?=\s)\s?(.*)$/is';
        if (!preg_match('/c2f\.php' . $name, $own, $ownTail)) {
            return [null, null];
        }
        if (strcasecmp($parentName, 'cmd.exe') !== 0) {
            return [$ownTail[1], null];
        }
        if ($parent === '') {
            return [null, null];
        }

        if (preg_match('/\bc2f(?:\.bat|\.cmd)?' . $name, $parent, $parentTail)) {
            return [$ownTail[1], $parentTail[1]];
        }

        // Outro .bat chamou o c2f.bat: sem o que comparar, quebra de linha ou argumento vazio impede a conferência.
        return [preg_match('/[\r\n]|\s"$/', $parent) ? null : $ownTail[1], null];
    }
}
