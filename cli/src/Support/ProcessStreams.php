<?php

declare(strict_types=1);

namespace Conn2Flow\Cli\Support;

/**
 * REQ-355 / BATCH-365 (diagnóstico REQ-351, correção 1) — executa um subprocesso e lê stdout e stderr sem
 * o travamento do padrão antigo.
 *
 * O padrão antigo lia o stdout até o fim e só depois o stderr. Se o filho escrevesse mais que o buffer do
 * pipe (~64 KB) em stderr — uma avalanche de warnings PHP —, ele travava na escrita e o pai no `fgets` do
 * stdout: travamento permanente. E os warnings só apareciam no fim.
 *
 * Duas estratégias, por plataforma:
 * - Linux/macOS: os dois pipes ficam não bloqueantes e são lidos alternadamente, com `stream_select`
 *   esperando dados. Linhas dos dois lados chegam na hora.
 * - Windows: pipes do `proc_open` NÃO aceitam modo não bloqueante e `stream_select` devolve todos como
 *   prontos; alternar leituras bloqueia no pipe vazio e trava o filho (revisão da 4A, PHP 8.5.8). Lá o
 *   stderr vai para um arquivo temporário do próprio processo e o stdout é lido bloqueante, linha a linha;
 *   a cada linha do stdout (e no fim) o conteúdo novo do arquivo de stderr é repassado. Sem pipe de stderr
 *   não há o que encher, então não há travamento.
 */
final class ProcessStreams
{
    /** Linha parcial maior que isto é entregue mesmo sem "\n" (barra de progresso, saída sem quebra). */
    private const PARCIAL_MAXIMO = 8192;

    /**
     * Executa `$cmd` (string via shell, ou lista de argumentos sem shell) com stdin fechado.
     *
     * @param string|list<string> $cmd
     * @param array<string, string>|null $env
     * @param callable(string): void $onStdout Recebe cada linha do stdout (com o "\n", se houver).
     * @param callable(string): void $onStderr Recebe cada linha do stderr (com o "\n", se houver).
     * @return array{started: bool, code: int, stdout: string, stderr: string, error: string}
     */
    public static function run($cmd, ?string $cwd, ?array $env, callable $onStdout, callable $onStderr, ?bool $windows = null): array
    {
        $windows = $windows ?? (PHP_OS_FAMILY === 'Windows');
        if (!function_exists('proc_open')) {
            return self::naoIniciado('proc_open is not available in this PHP (disable_functions); cannot run subprocesses.');
        }

        $tmpErr = null;
        $descritores = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        if ($windows) {
            $tmpErr = tempnam(sys_get_temp_dir(), 'c2f-stderr-');
            if ($tmpErr === false) {
                return self::naoIniciado('Could not create a temporary file for the subprocess stderr.');
            }
            $descritores[2] = ['file', $tmpErr, 'w'];
        }

        $process = @proc_open($cmd, $descritores, $pipes, $cwd, $env);
        if (!is_resource($process)) {
            if ($tmpErr !== null) @unlink($tmpErr);
            $erro = error_get_last();
            return self::naoIniciado('Failed to spawn process' . ($erro ? ': ' . $erro['message'] : '.'));
        }
        fclose($pipes[0]);

        $r = $windows
            ? self::bombearWindows($process, $pipes[1], (string)$tmpErr, $onStdout, $onStderr)
            : self::bombearAlternado($process, $pipes, $onStdout, $onStderr);
        if ($tmpErr !== null) @unlink($tmpErr);

        return ['started' => true, 'code' => $r['code'], 'stdout' => $r['stdout'], 'stderr' => $r['stderr'], 'error' => ''];
    }

    /** @return array{started: bool, code: int, stdout: string, stderr: string, error: string} */
    private static function naoIniciado(string $erro): array
    {
        return ['started' => false, 'code' => 1, 'stdout' => '', 'stderr' => '', 'error' => $erro];
    }

    /** Entrega as linhas completas de `$parcial` (e o resto, se `$final` ou grande demais). */
    private static function entregar(string &$parcial, callable $callback, bool $final): void
    {
        while (($pos = strpos($parcial, "\n")) !== false) {
            $callback(substr($parcial, 0, $pos + 1));
            $parcial = (string)substr($parcial, $pos + 1);
        }
        if ($parcial !== '' && ($final || strlen($parcial) > self::PARCIAL_MAXIMO)) {
            $callback($parcial);
            $parcial = '';
        }
    }

    /**
     * Windows: stdout bloqueante linha a linha; stderr acompanhado no arquivo temporário.
     *
     * @param resource $process
     * @param resource $stdout
     * @return array{code: int, stdout: string, stderr: string}
     */
    private static function bombearWindows($process, $stdout, string $arquivoErr, callable $onStdout, callable $onStderr): array
    {
        $tudoOut = '';
        $tudoErr = '';
        $parcialErr = '';
        $posicao = 0;
        $leitor = @fopen($arquivoErr, 'rb');

        $acompanharErr = static function (bool $final) use (&$leitor, &$posicao, &$parcialErr, &$tudoErr, $onStderr): void {
            if (!is_resource($leitor)) return;
            fseek($leitor, $posicao);
            while (($pedaco = fread($leitor, 65536)) !== false && $pedaco !== '') {
                $posicao += strlen($pedaco);
                $parcialErr .= $pedaco;
                $tudoErr .= $pedaco;
            }
            self::entregar($parcialErr, $onStderr, $final);
        };

        while (($linha = fgets($stdout)) !== false) {
            $tudoOut .= $linha;
            $onStdout($linha);
            $acompanharErr(false);
        }
        fclose($stdout);
        $codigo = proc_close($process);
        $acompanharErr(true);
        if (is_resource($leitor)) fclose($leitor);

        return ['code' => $codigo, 'stdout' => $tudoOut, 'stderr' => $tudoErr];
    }

    /**
     * Linux/macOS: os dois pipes não bloqueantes, lidos alternadamente.
     *
     * @param resource $process
     * @param array<int, resource> $pipes
     * @return array{code: int, stdout: string, stderr: string}
     */
    private static function bombearAlternado($process, array $pipes, callable $onStdout, callable $onStderr, int $pausaMicros = 20000): array
    {
        $abertos = [1 => $pipes[1], 2 => $pipes[2]];
        foreach ($abertos as $pipe) {
            stream_set_blocking($pipe, false);
        }
        $callbacks = [1 => $onStdout, 2 => $onStderr];
        $parcial = [1 => '', 2 => ''];
        $tudo = [1 => '', 2 => ''];
        $codigoSaida = null;

        while ($abertos !== []) {
            $leitura = array_values($abertos);
            $escrita = null;
            $excecao = null;
            $selecionados = @stream_select($leitura, $escrita, $excecao, 0, $pausaMicros);

            $leu = false;
            foreach ($abertos as $n => $pipe) {
                $pedaco = fread($pipe, 65536);
                if (is_string($pedaco) && $pedaco !== '') {
                    $leu = true;
                    $parcial[$n] .= $pedaco;
                    $tudo[$n] .= $pedaco;
                    self::entregar($parcial[$n], $callbacks[$n], false);
                }
                if (feof($pipe)) {
                    self::entregar($parcial[$n], $callbacks[$n], true);
                    fclose($pipe);
                    unset($abertos[$n]);
                }
            }
            if ($leu || $abertos === []) {
                continue;
            }

            // Nada chegou. Processo encerrado: o resto está no pipe (sem escritor); lê bloqueante e encerra.
            // `exitcode` só vale na primeira leitura de status sem execução (depois o proc_close devolve -1).
            if ($codigoSaida === null) {
                $status = proc_get_status($process);
                if (!$status['running']) {
                    $codigoSaida = (int)$status['exitcode'];
                }
            }
            if ($codigoSaida !== null) {
                foreach ($abertos as $n => $pipe) {
                    stream_set_blocking($pipe, true);
                    $resto = (string)stream_get_contents($pipe);
                    $parcial[$n] .= $resto;
                    $tudo[$n] .= $resto;
                    self::entregar($parcial[$n], $callbacks[$n], true);
                    fclose($pipe);
                    unset($abertos[$n]);
                }
                continue;
            }

            if ($selecionados !== 0) {
                usleep($pausaMicros);
            }
        }

        $fechamento = proc_close($process);

        return ['code' => $codigoSaida ?? $fechamento, 'stdout' => $tudo[1], 'stderr' => $tudo[2]];
    }
}
