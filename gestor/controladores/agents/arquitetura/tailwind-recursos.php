<?php

declare(strict_types=1);

/**
 * Builder incremental Tailwind por recurso (req-114).
 *
 * Este arquivo só é acionado pelo compilador CLI de recursos. O runtime web nunca executa
 * processos nem depende de Node/Tailwind.
 */

// req-284: 2 = fontes no fingerprint por raiz + caminho relativo (o 1 usava o caminho absoluto).
const TAILWIND_RECURSOS_MANIFEST_VERSION = 2;

/**
 * Pastas que a detecção automática do Tailwind não deve ler nos layouts e bundles (req-284).
 *
 * Nenhuma é fonte de autoria: `db/data` guarda os seeds compilados (126 MB no conn2flow-site, com o
 * HTML ANTERIOR à compilação em curso, que vazava classes mortas para o CSS), `logs`/`backups`/`temp`
 * são do runtime e `.tailwind-build` é do próprio compilador. PHP e JS de módulos continuam lidos.
 * O bundle consolidado e os registros dele realimentariam a compilação seguinte: o Tailwind lê as variáveis
 * `var(--x)` dos `.css` da árvore, e os registros guardam nomes de classe.
 */
const TAILWIND_RECURSOS_FORA_DA_DETECCAO = ['db/data', 'logs', 'backups', 'temp', '.tailwind-build', 'node_modules', 'vendor',
    'assets/tailwind-projeto', 'resources/.tailwind-consolidado.json', 'resources/.tailwind-consolidado-recursos.json'];

// Leitura do mapa de layout por perfil e do marcador de layouts cobertos: as mesmas funções do runtime.
if (!function_exists('gestor_layouts_perfis_mapa')) {
    require_once __DIR__ . '/../../../bibliotecas/gestor.php';
}

function tailwind_recursos_normalizar_path(string $path): string
{
    return str_replace('\\', '/', $path);
}

function tailwind_recursos_path_dentro(string $path, string $root): bool
{
    $path = rtrim(tailwind_recursos_normalizar_path($path), '/');
    $root = rtrim(tailwind_recursos_normalizar_path($root), '/');
    if (DIRECTORY_SEPARATOR === '\\') {
        $path = strtolower($path);
        $root = strtolower($root);
    }
    return $path === $root || str_starts_with($path, $root . '/');
}

/**
 * Chave estável de uma fonte no fingerprint (req-284).
 *
 * O caminho absoluto mudava com a pasta do checkout (worktree, outro clone) e com a caixa da letra do
 * drive (`c:\` no terminal do VS Code, `C:\` no PowerShell), e cada mudança derrubava o cache inteiro.
 * A chave é a raiz a que a fonte pertence mais o caminho relativo a ela: `gestor:` para a raiz em
 * compilação (o projeto, ou o próprio core no modo sistema) e `core:` para fontes do core usadas por
 * um projeto, como os modais de sistema. Fora das duas raízes, fica o caminho normalizado.
 */
function tailwind_recursos_chave_fonte(string $path): string
{
    $raizes = [];
    if (!empty($GLOBALS['GESTOR_DIR'])) $raizes['gestor'] = (string)$GLOBALS['GESTOR_DIR'];
    if (!empty($GLOBALS['SYSTEM_PATH'])) $raizes['core'] = $GLOBALS['SYSTEM_PATH'] . 'gestor';

    $normalizado = tailwind_recursos_normalizar_path($path);
    foreach ($raizes as $rotulo => $raiz) {
        if (!tailwind_recursos_path_dentro($path, $raiz)) continue;
        $tamanho = strlen(rtrim(tailwind_recursos_normalizar_path($raiz), '/'));
        return $rotulo . ':' . ltrim(substr($normalizado, $tamanho), '/');
    }
    return $normalizado;
}

function tailwind_recursos_relativo(string $fromDir, string $target): string
{
    $from = explode('/', trim(tailwind_recursos_normalizar_path($fromDir), '/'));
    $to = explode('/', trim(tailwind_recursos_normalizar_path($target), '/'));

    if (isset($from[0], $to[0]) && strcasecmp($from[0], $to[0]) !== 0) {
        return tailwind_recursos_normalizar_path($target);
    }

    while ($from && $to && strcasecmp((string)$from[0], (string)$to[0]) === 0) {
        array_shift($from);
        array_shift($to);
    }

    $relative = str_repeat('../', count($from)) . implode('/', $to);
    return $relative === '' ? './' : $relative;
}

function tailwind_recursos_css_string(string $value): string
{
    return str_replace(['\\', '"'], ['/', '\\"'], $value);
}

/** @return list<string> */
function tailwind_recursos_parse_command(string $command): array
{
    preg_match_all('/"((?:\\\\.|[^"])*)"|\'((?:\\\\.|[^\'])*)\'|([^\s]+)/', $command, $matches, PREG_SET_ORDER);
    $tokens = [];
    foreach ($matches as $match) {
        $token = $match[1] !== '' ? stripcslashes($match[1]) : ($match[2] !== '' ? stripcslashes($match[2]) : $match[3]);
        if ($token !== '') $tokens[] = $token;
    }
    return $tokens;
}

/** Remove input/output antigos de uma configuração legada e devolve somente o comando-base. */
function tailwind_recursos_command_base(array $tokens): array
{
    $base = [];
    for ($i = 0, $count = count($tokens); $i < $count; $i++) {
        $token = $tokens[$i];
        if (in_array($token, ['-i', '--input', '-o', '--output'], true)) {
            $i++;
            continue;
        }
        if (str_starts_with($token, '--input=') || str_starts_with($token, '--output=')) continue;
        if ($token === '--minify') continue;
        $base[] = $token;
    }
    return $base;
}

/**
 * Substitui runners de pacote por um binário Tailwind local já localizado.
 *
 * No Windows, `npx` normalmente é um arquivo .cmd. O proc_open com comando em
 * array não resolve esse shim pelo nome simples, embora consiga iniciar o
 * caminho absoluto gerado em node_modules/.bin.
 *
 * @param list<string> $tokens
 * @param list<string> $localCandidates
 * @return list<string>
 */
function tailwind_recursos_normalizar_runner(array $tokens, array $localCandidates): array
{
    if ($tokens === [] || $localCandidates === []) return $tokens;

    $executable = strtolower(basename(str_replace('\\', '/', $tokens[0])));
    $candidate = $localCandidates[0];

    if (
        !str_contains(str_replace('\\', '/', $tokens[0]), '/')
        && in_array($executable, ['tailwindcss', 'tailwindcss.cmd', 'tailwindcss.exe'], true)
    ) {
        return array_merge([$candidate], array_slice($tokens, 1));
    }

    if (
        in_array($executable, ['npx', 'npx.cmd', 'npx.exe'], true)
        && isset($tokens[1])
        && in_array(strtolower($tokens[1]), ['@tailwindcss/cli', 'tailwindcss'], true)
    ) {
        return array_merge([$candidate], array_slice($tokens, 2));
    }

    return $tokens;
}

/** @return list<string> */
function tailwind_recursos_local_candidates(): array
{
    global $SYSTEM_PATH, $GESTOR_DIR;

    $binary = PHP_OS_FAMILY === 'Windows' ? 'tailwindcss.cmd' : 'tailwindcss';
    $candidates = [
        $SYSTEM_PATH . 'node_modules' . DIRECTORY_SEPARATOR . '.bin' . DIRECTORY_SEPARATOR . $binary,
        $GESTOR_DIR . 'node_modules' . DIRECTORY_SEPARATOR . '.bin' . DIRECTORY_SEPARATOR . $binary,
    ];

    return array_values(array_unique(array_filter($candidates, 'is_file')));
}

/** @return list<string>|null */
function tailwind_recursos_resolver_command(): ?array
{
    $args = $GLOBALS['CLI_ARGS'] ?? [];
    $localCandidates = tailwind_recursos_local_candidates();
    $json = $args['tailwind-command-json'] ?? getenv('TAILWINDCSS_COMMAND_JSON') ?: null;
    if (is_string($json) && $json !== '') {
        $decoded = json_decode($json, true);
        if (is_array($decoded) && $decoded !== [] && count(array_filter($decoded, 'is_string')) === count($decoded)) {
            return tailwind_recursos_normalizar_runner(
                tailwind_recursos_command_base(array_values($decoded)),
                $localCandidates
            );
        }
        throw new RuntimeException('TAILWINDCSS_COMMAND_JSON deve ser um array JSON de argumentos.');
    }

    $configured = $args['tailwind-command'] ?? getenv('TAILWINDCSS_COMMAND') ?: null;
    if (is_string($configured) && trim($configured) !== '') {
        $tokens = tailwind_recursos_command_base(tailwind_recursos_parse_command($configured));
        if ($tokens !== []) return tailwind_recursos_normalizar_runner($tokens, $localCandidates);
    }

    if ($localCandidates !== []) return [$localCandidates[0]];

    // Instalações remotas enxutas podem expor o Tailwind apenas como binário global.
    // Resolver o caminho absoluto evita depender da interpretação do shell no proc_open().
    if (PHP_OS_FAMILY !== 'Windows') {
        try {
            $which = tailwind_recursos_exec(['which', 'tailwindcss']);
        } catch (RuntimeException) {
            return null; // Sem `which` não há como procurar: o mesmo que compilador não encontrado.
        }
        if ($which['code'] === 0) {
            $systemCandidate = trim(strtok($which['stdout'], "\r\n") ?: '');
            if ($systemCandidate !== '' && is_file($systemCandidate)) return [$systemCandidate];
        }
    }

    return null;
}

/** @return array{code:int,stdout:string,stderr:string} */
function tailwind_recursos_exec(array $command, ?string $cwd = null): array
{
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $process = @proc_open($command, $descriptors, $pipes, $cwd, null, ['bypass_shell' => true]);
    if (!is_resource($process)) {
        throw new RuntimeException('Não foi possível iniciar o Tailwind CLI: ' . ($command[0] ?? '(comando vazio)'));
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]) ?: '';
    $stderr = stream_get_contents($pipes[2]) ?: '';
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($process);
    return ['code' => $code, 'stdout' => $stdout, 'stderr' => $stderr];
}

// ===================================================================================
// REQ-359 — motor híbrido: worker Node persistente + pool paralelo (--jobs / --tailwind-mode)
// ===================================================================================

/** Concorrência padrão, calibrada pelo benchmark do BATCH-369 no Windows. */
const TAILWIND_RECURSOS_JOBS_PADRAO = 4;
const TAILWIND_RECURSOS_JOBS_MAXIMO = 32;

/** Número de compilações simultâneas: `--jobs=N`, depois `TAILWIND_JOBS`, depois o padrão. */
function tailwind_recursos_jobs(): int
{
    $args = $GLOBALS['CLI_ARGS'] ?? [];
    $valor = $args['jobs'] ?? (getenv('TAILWIND_JOBS') !== false && getenv('TAILWIND_JOBS') !== '' ? getenv('TAILWIND_JOBS') : null);
    if ($valor === null) return TAILWIND_RECURSOS_JOBS_PADRAO;
    if (!is_string($valor) && !is_int($valor)) throw new RuntimeException('--jobs exige um inteiro >= 1.');
    $texto = trim((string)$valor);
    if (!preg_match('/^[0-9]+$/', $texto) || (int)$texto < 1) {
        throw new RuntimeException('--jobs/TAILWIND_JOBS exige um inteiro >= 1 (recebido: ' . $texto . ').');
    }
    return min((int)$texto, TAILWIND_RECURSOS_JOBS_MAXIMO);
}

/** Motor: `auto` (padrão), `worker` ou `cli`; vem de `--tailwind-mode` ou `TAILWIND_MODE`. */
function tailwind_recursos_modo(): string
{
    $args = $GLOBALS['CLI_ARGS'] ?? [];
    $valor = $args['tailwind-mode'] ?? (getenv('TAILWIND_MODE') !== false && getenv('TAILWIND_MODE') !== '' ? getenv('TAILWIND_MODE') : 'auto');
    $modo = strtolower(trim(is_string($valor) ? $valor : ''));
    if (!in_array($modo, ['auto', 'worker', 'cli'], true)) {
        throw new RuntimeException('--tailwind-mode aceita auto, worker ou cli (recebido: ' . (is_string($valor) ? $valor : '?') . ').');
    }
    return $modo;
}

/** Há comando Tailwind configurado explicitamente? No modo `auto`, ele vence o worker. */
function tailwind_recursos_comando_configurado(): bool
{
    $args = $GLOBALS['CLI_ARGS'] ?? [];
    foreach (['tailwind-command-json' => 'TAILWINDCSS_COMMAND_JSON', 'tailwind-command' => 'TAILWINDCSS_COMMAND'] as $arg => $env) {
        $valor = $args[$arg] ?? getenv($env);
        if (is_string($valor) && trim($valor) !== '') return true;
    }
    return false;
}

/**
 * Pasta `node_modules` com `@tailwindcss/node`, `@tailwindcss/oxide` e `tailwindcss`, nas mesmas
 * raízes em que o binário local do CLI é procurado.
 */
function tailwind_recursos_node_modules(): ?string
{
    $candidatas = [];
    if (!empty($GLOBALS['SYSTEM_PATH'])) $candidatas[] = $GLOBALS['SYSTEM_PATH'] . 'node_modules';
    if (!empty($GLOBALS['GESTOR_DIR'])) $candidatas[] = rtrim((string)$GLOBALS['GESTOR_DIR'], '/\\') . DIRECTORY_SEPARATOR . 'node_modules';
    foreach ($candidatas as $pasta) {
        $ok = true;
        foreach (['@tailwindcss/node', '@tailwindcss/oxide', 'tailwindcss'] as $pacote) {
            if (!is_file($pasta . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $pacote) . DIRECTORY_SEPARATOR . 'package.json')) {
                $ok = false;
                break;
            }
        }
        if ($ok) return realpath($pasta) ?: $pasta;
    }
    return null;
}

/** Versão do pacote `tailwindcss` (a mesma que o CLI informa no `--help`). */
function tailwind_recursos_versao_pacote(string $nodeModules): string
{
    $json = json_decode((string)@file_get_contents($nodeModules . DIRECTORY_SEPARATOR . 'tailwindcss' . DIRECTORY_SEPARATOR . 'package.json'), true);
    return is_array($json) && is_string($json['version'] ?? null) ? $json['version'] : 'unknown';
}

/** Executável do Node: `--tailwind-node`, `TAILWIND_NODE` ou `node` do PATH. */
function tailwind_recursos_node_binario(): string
{
    $args = $GLOBALS['CLI_ARGS'] ?? [];
    $valor = $args['tailwind-node'] ?? getenv('TAILWIND_NODE');
    return is_string($valor) && trim($valor) !== '' ? trim($valor) : 'node';
}

/**
 * Encerra um processo filho e seus descendentes. No Windows o `proc_terminate` mata só o primeiro
 * processo: o `tailwindcss.cmd` é um `cmd.exe` cujo `node.exe` ficaria órfão. Por isso `taskkill /T`.
 *
 * @param resource $processo
 */
function tailwind_recursos_matar_arvore($processo): void
{
    if (!is_resource($processo)) return;
    $status = @proc_get_status($processo);
    if (is_array($status) && !empty($status['running'])) {
        if (PHP_OS_FAMILY === 'Windows' && !empty($status['pid'])) {
            $kill = @proc_open(['taskkill', '/F', '/T', '/PID', (string)$status['pid']], [
                0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w'],
            ], $pipes, null, null, ['bypass_shell' => true]);
            if (is_resource($kill)) {
                fclose($pipes[0]);
                stream_get_contents($pipes[1]);
                stream_get_contents($pipes[2]);
                fclose($pipes[1]);
                fclose($pipes[2]);
                proc_close($kill);
            }
        }
        @proc_terminate($processo);
    }
}

/**
 * Inicia o worker Node persistente e espera o aviso de prontidão.
 *
 * @return array{processo:resource,stdin:resource,stdout:resource,stderr_file:string,version:string,jobs:int}
 */
function tailwind_recursos_worker_iniciar(string $nodeBinario, string $nodeModules, int $jobs, string $cwd): array
{
    $script = __DIR__ . DIRECTORY_SEPARATOR . 'tailwind-worker.mjs';
    if (!is_file($script)) throw new RuntimeException('Worker Tailwind ausente: ' . $script);

    // stderr vai para arquivo: um pipe não lido poderia encher e travar o Node.
    $stderrFile = tempnam(sys_get_temp_dir(), 'c2f-tw-worker-');
    if ($stderrFile === false) throw new RuntimeException('Não foi possível criar o log temporário do worker Tailwind.');
    $processo = @proc_open(
        [$nodeBinario, $script, '--node-modules=' . $nodeModules, '--jobs=' . $jobs],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', $stderrFile, 'w']],
        $pipes,
        $cwd,
        null,
        ['bypass_shell' => true]
    );
    if (!is_resource($processo)) {
        @unlink($stderrFile);
        throw new RuntimeException('Não foi possível iniciar o Node (' . $nodeBinario . ') para o worker Tailwind.');
    }

    $worker = ['processo' => $processo, 'stdin' => $pipes[0], 'stdout' => $pipes[1], 'stderr_file' => $stderrFile, 'version' => '', 'jobs' => $jobs];
    $linha = fgets($pipes[1]);
    $aviso = is_string($linha) ? json_decode($linha, true) : null;
    if (!is_array($aviso) || empty($aviso['ready'])) {
        $detalhe = is_array($aviso) && isset($aviso['error']) ? (string)$aviso['error'] : trim((string)$linha . "\n" . (string)@file_get_contents($stderrFile));
        tailwind_recursos_worker_encerrar($worker, true);
        throw new RuntimeException('Worker Tailwind indisponível: ' . ($detalhe !== '' ? $detalhe : 'sem resposta do Node.'));
    }
    $worker['version'] = is_string($aviso['version'] ?? null) ? $aviso['version'] : 'unknown';
    return $worker;
}

/** Fecha a entrada do worker (ele sai sozinho) ou mata a árvore quando `$forcar`. */
function tailwind_recursos_worker_encerrar(array &$worker, bool $forcar = false): void
{
    if (isset($worker['stdin']) && is_resource($worker['stdin'])) @fclose($worker['stdin']);
    if ($forcar && isset($worker['processo'])) tailwind_recursos_matar_arvore($worker['processo']);
    if (isset($worker['stdout']) && is_resource($worker['stdout'])) {
        if (!$forcar) stream_get_contents($worker['stdout']);
        @fclose($worker['stdout']);
    }
    if (isset($worker['processo']) && is_resource($worker['processo'])) proc_close($worker['processo']);
    if (!empty($worker['stderr_file'])) @unlink($worker['stderr_file']);
    $worker = [];
}

/**
 * Compila as tarefas no worker persistente. Janela de pedidos em voo = 2 × jobs, para que nem o
 * PHP nem o Node fiquem bloqueados escrevendo num pipe cheio.
 *
 * @param list<array{input:string,output:string}> $tarefas
 * @param callable(int,bool,string):void $aoConcluir índice da tarefa, sucesso, detalhe do erro
 */
function tailwind_recursos_lote_worker(array &$worker, array $tarefas, string $cwd, callable $aoConcluir): void
{
    $total = count($tarefas);
    $janela = max(1, $worker['jobs'] * 2);
    $enviados = 0;
    $emVoo = 0;
    $concluidos = 0;
    while ($concluidos < $total) {
        while ($enviados < $total && $emVoo < $janela) {
            $pedido = json_encode([
                'id' => (string)$enviados,
                'input' => $tarefas[$enviados]['input'],
                'output' => $tarefas[$enviados]['output'],
                'cwd' => $cwd,
                'minify' => true,
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if (@fwrite($worker['stdin'], $pedido . "\n") === false) {
                throw new RuntimeException('Worker Tailwind fechou a entrada durante o lote.');
            }
            $enviados++;
            $emVoo++;
        }
        fflush($worker['stdin']);
        $linha = fgets($worker['stdout']);
        if ($linha === false) {
            $stderr = trim((string)@file_get_contents($worker['stderr_file']));
            throw new RuntimeException('Worker Tailwind terminou antes do fim do lote.' . ($stderr !== '' ? ' ' . $stderr : ''));
        }
        $resposta = json_decode($linha, true);
        if (!is_array($resposta) || !array_key_exists('id', $resposta)) continue;
        if ($resposta['id'] === null) throw new RuntimeException((string)($resposta['error'] ?? 'Worker Tailwind falhou.'));
        $emVoo--;
        $concluidos++;
        $aoConcluir((int)$resposta['id'], !empty($resposta['ok']), (string)($resposta['error'] ?? ''));
    }
}

/**
 * Compila as tarefas com o Tailwind CLI. `jobs = 1` é o caminho sequencial legado; acima disso, um
 * pool de `proc_open` com stdout/stderr em arquivos (pipes não multiplexam no Windows) e consulta
 * por `proc_get_status`. Em erro, mata a árvore de todos os processos ainda ativos.
 *
 * @param list<string> $command
 * @param list<array{input:string,output:string}> $tarefas
 * @param callable(int,bool,string):void $aoConcluir
 */
function tailwind_recursos_lote_cli(array $command, array $tarefas, int $jobs, string $cwd, callable $aoConcluir): void
{
    if ($jobs <= 1) {
        foreach ($tarefas as $indice => $tarefa) {
            $result = tailwind_recursos_exec(array_merge($command, ['-i', $tarefa['input'], '-o', $tarefa['output'], '--minify']), $cwd);
            $ok = $result['code'] === 0 && is_file($tarefa['output']);
            $aoConcluir($indice, $ok, $ok ? '' : trim($result['stderr'] . "\n" . $result['stdout']));
        }
        return;
    }

    $ativos = [];
    $proximo = 0;
    $total = count($tarefas);
    try {
        while ($proximo < $total || $ativos) {
            while ($proximo < $total && count($ativos) < $jobs) {
                $tarefa = $tarefas[$proximo];
                $log = $tarefa['output'] . '.log';
                $processo = @proc_open(
                    array_merge($command, ['-i', $tarefa['input'], '-o', $tarefa['output'], '--minify']),
                    [0 => ['pipe', 'r'], 1 => ['file', $log, 'w'], 2 => ['file', $log, 'a']],
                    $pipes,
                    $cwd,
                    null,
                    ['bypass_shell' => true]
                );
                if (!is_resource($processo)) {
                    throw new RuntimeException('Não foi possível iniciar o Tailwind CLI: ' . ($command[0] ?? '(comando vazio)'));
                }
                fclose($pipes[0]);
                $ativos[$proximo] = ['processo' => $processo, 'log' => $log];
                $proximo++;
            }

            $terminou = false;
            foreach ($ativos as $indice => $ativo) {
                $status = proc_get_status($ativo['processo']);
                if ($status['running']) continue;
                // O exitcode só vale na primeira consulta após o fim; proc_close devolveria -1.
                $codigo = (int)$status['exitcode'];
                proc_close($ativo['processo']);
                unset($ativos[$indice]);
                $terminou = true;
                $detalhe = trim((string)@file_get_contents($ativo['log']));
                @unlink($ativo['log']);
                $ok = $codigo === 0 && is_file($tarefas[$indice]['output']);
                $aoConcluir($indice, $ok, $ok ? '' : $detalhe);
            }
            if (!$terminou) usleep(10000);
        }
    } finally {
        foreach ($ativos as $ativo) {
            tailwind_recursos_matar_arvore($ativo['processo']);
            proc_close($ativo['processo']);
            @unlink($ativo['log']);
        }
    }
}

/**
 * Fila da máquina (REQ-359): só uma compilação Tailwind por vez, entre todos os agentes, checkouts
 * e worktrees. Com o worker o lote leva segundos, então esperar a vez sai mais barato do que vários
 * pools disputando CPU e disco. A trava é um `flock` em arquivo do temp do sistema: o sistema
 * operacional a solta se o processo morrer, sem lock órfão. `TAILWIND_QUEUE=0` desliga;
 * `TAILWIND_QUEUE_FILE` troca o arquivo.
 *
 * @return resource|null handle que mantém a vaga (null quando a fila está desligada)
 */
function tailwind_recursos_fila_entrar()
{
    $args = $GLOBALS['CLI_ARGS'] ?? [];
    $desligada = $args['tailwind-queue'] ?? getenv('TAILWIND_QUEUE');
    if ($desligada === '0' || $desligada === 'off') return null;

    // O css:audit e os testes carregam esta biblioteca sem a CLI que declara o progresso.
    $avisar = static function (string $mensagem, bool $forcar = false): void {
        if (function_exists('cliProgress')) cliProgress($mensagem, $forcar);
    };
    $arquivo = getenv('TAILWIND_QUEUE_FILE');
    if (!is_string($arquivo) || $arquivo === '') $arquivo = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'c2f-tailwind-build.lock';
    $handle = @fopen($arquivo, 'c+');
    if ($handle === false) {
        $avisar('       [aviso] Fila Tailwind indisponível (' . $arquivo . '); compilando sem esperar.', false);
        return null;
    }

    $inicio = microtime(true);
    $avisado = 0.0;
    while (!flock($handle, LOCK_EX | LOCK_NB)) {
        $espera = microtime(true) - $inicio;
        if ($avisado === 0.0 || $espera - $avisado >= 15) {
            $dono = trim((string)@file_get_contents($arquivo));
            $avisar('       Tailwind: aguardando a fila da máquina' . ($dono !== '' ? ' (em uso por ' . $dono . ')' : '') . ', ' . (int)$espera . ' s...');
            $avisado = $espera > 0 ? $espera : 0.001;
        }
        usleep(500000);
    }
    $espera = microtime(true) - $inicio;
    if ($espera >= 1) $avisar('       Tailwind: vez na fila após ' . number_format($espera, 1, ',', '') . ' s.');
    ftruncate($handle, 0);
    fwrite($handle, 'pid ' . getmypid() . ' ' . rtrim(tailwind_recursos_normalizar_path((string)($GLOBALS['GESTOR_DIR'] ?? '')), '/') . ' desde ' . date('H:i:s'));
    fflush($handle);
    return $handle;
}

/** @param resource|null $handle */
function tailwind_recursos_fila_sair($handle): void
{
    if (!is_resource($handle)) return;
    @ftruncate($handle, 0);
    flock($handle, LOCK_UN);
    fclose($handle);
}

function tailwind_recursos_cli_version(array $command): string
{
    $result = tailwind_recursos_exec(array_merge($command, ['--help']));
    $text = $result['stdout'] . "\n" . $result['stderr'];
    return tailwind_recursos_cli_version_from_output($text);
}

function tailwind_recursos_cli_version_from_output(string $text): string
{
    $text = preg_replace('/\x1b\[[0-9;]*[a-zA-Z]/', '', $text) ?? $text;
    if (preg_match('/tailwindcss\s+v?([0-9]+(?:\.[0-9]+){1,3})/i', $text, $match)) return $match[1];
    return 'unknown';
}

function tailwind_recursos_input_central(): ?string
{
    global $GESTOR_DIR, $isProjectMode;
    $args = $GLOBALS['CLI_ARGS'] ?? [];
    if (isset($args['tailwind-input']) && is_string($args['tailwind-input'])) {
        $candidate = realpath($args['tailwind-input']);
        if ($candidate === false || !is_file($candidate)) throw new RuntimeException('Input Tailwind informado não existe.');
        return $candidate;
    }

    $candidate = $isProjectMode
        ? $GESTOR_DIR . 'contents' . DIRECTORY_SEPARATOR . 'tailwindcss' . DIRECTORY_SEPARATOR . 'input.css'
        : $GESTOR_DIR . 'assets' . DIRECTORY_SEPARATOR . 'tailwindcss' . DIRECTORY_SEPARATOR . 'system-input.css';

    return is_file($candidate) ? realpath($candidate) ?: $candidate : null;
}

/** @return list<string> */
function tailwind_recursos_sources(array $metadata, string $resourceDir, ?string $root = null): array
{
    global $GESTOR_DIR;
    $sources = [];
    $declaredSources = (array)($metadata['tailwind_sources'] ?? []);
    if ($declaredSources !== []) {
        $reason = $metadata['tailwind_sources_reason'] ?? null;
        if (!is_string($reason) || trim($reason) === '') {
            $id = is_string($metadata['id'] ?? null) ? $metadata['id'] : '(sem id)';
            throw new RuntimeException("Recurso {$id} usa tailwind_sources sem tailwind_sources_reason.");
        }
    }
    foreach ($declaredSources as $source) {
        if (!is_string($source) || trim($source) === '') continue;
        $candidate = realpath($resourceDir . DIRECTORY_SEPARATOR . $source);
        if ($candidate === false || !is_file($candidate)) {
            throw new RuntimeException("Fonte Tailwind adicional não encontrada: {$source}");
        }
        if (!tailwind_recursos_path_dentro($candidate, $root ?? $GESTOR_DIR)) {
            throw new RuntimeException("Fonte Tailwind fora da raiz permitida: {$source}");
        }
        $sources[] = $candidate;
    }
    sort($sources, SORT_STRING);
    return array_values(array_unique($sources));
}

/**
 * Resolve dependências semânticas de recursos somente durante o build.
 *
 * O metadado referencia IDs do Gestor, nunca caminhos publicados. Os arquivos
 * físicos existem no repositório de desenvolvimento e são removidos do pacote
 * depois que o css_precompiled já foi persistido nos Data.json.
 *
 * @return list<string>
 */
/**
 * Componentes que a biblioteca de interface injeta em runtime, em qualquer tela (req-148).
 *
 * São as variantes TAILWIND: `interface_componente_variante()` escolhe a variante conforme o
 * framework da página, e uma página Fomantic não precisa destas utilities (elas já vêm da folha
 * global do Fomantic).
 *
 * @return list<string>
 */
function tailwind_recursos_modais_de_sistema(): array
{
    return [
        'interface-alerta-modal-tailwind',      // interface_alerta() — qualquer tela com alerta
        'interface-carregando-modal-tailwind',  // dimmer de carregamento das chamadas AJAX
        'interface-delecao-modal-tailwind',     // confirmação de exclusão nas listagens
    ];
}

/**
 * Layouts com que uma página de layout por perfil é compilada: o padrão e cada alternativo
 * declarado em `layouts_users_profiles` (`perfil => layout`).
 *
 * Layout que não existe nesta árvore fica de fora sem erro: a página de um módulo do núcleo pode
 * ser mapeada para um layout que só o projeto tem, e esse par é compilado pelo `css:rebuild`, que
 * lê os layouts do banco.
 *
 * @return array<string,string> id do layout => caminho do HTML. Vazio quando não há mapeamento.
 */
function tailwind_recursos_layouts_da_pagina(array $metadata, ?string $module, string $language): array
{
    $layouts = [];
    foreach (tailwind_recursos_layout_dependencies($metadata, $module, $language) as $dependency) {
        $path = tailwind_recursos_dependency_path($dependency);
        $layouts[$dependency['id']] = realpath($path) ?: $path;
    }
    return $layouts;
}

function tailwind_recursos_layout_dependencies(array $metadata, ?string $module, string $language, bool $includeDefault = false): array
{
    $alternativos = array_values(array_unique(gestor_layouts_perfis_mapa($metadata['layouts_users_profiles'] ?? null)));
    if ($alternativos === [] && !$includeDefault) return [];

    $layoutLanguage = is_string($metadata['tailwind_layout_language'] ?? null) && $metadata['tailwind_layout_language'] !== ''
        ? $metadata['tailwind_layout_language'] : $language;
    $encontrados = [];
    foreach (array_merge([(string)($metadata['layout'] ?? '')], $alternativos) as $layoutId) {
        if ($layoutId === '' || isset($encontrados[$layoutId])) continue;
        $dependency = ['type' => 'layouts', 'id' => $layoutId, 'language' => $layoutLanguage];
        foreach ($module !== null ? [$dependency + ['module' => $module], $dependency + ['scope' => 'global']] : [$dependency + ['scope' => 'global']] as $candidate) {
            $path = tailwind_recursos_dependency_path($candidate);
            if ($path !== null && is_file($path)) {
                $encontrados[$layoutId] = $candidate + ['opcional' => true];
                break;
            }
        }
    }

    return $encontrados;
}

function tailwind_recursos_dependencies(array $metadata, string $scope, ?string $module, string $language, string $type): array
{
    $resolved = tailwind_recursos_resolve_dependencies(
        tailwind_recursos_declared_dependencies($metadata, $module, $language, $type), $module, $language
    );
    $paths = array_column($resolved, 'path');
    sort($paths, SORT_STRING);
    return array_values(array_unique($paths));
}

function tailwind_recursos_declared_dependencies(array $metadata, ?string $module, string $language, string $type): array
{
    $dependencies = (array)($metadata['tailwind_dependencies'] ?? []);
    if ($dependencies !== []) {
        $reason = $metadata['tailwind_dependencies_reason'] ?? null;
        if (!is_string($reason) || trim($reason) === '') {
            $id = is_string($metadata['id'] ?? null) ? $metadata['id'] : '(sem id)';
            throw new RuntimeException("Recurso {$id} usa tailwind_dependencies sem tailwind_dependencies_reason.");
        }
    }

    // Um bundle de página sempre inclui o layout já declarado no contrato da
    // própria página. Primeiro procura no módulo e depois nos recursos globais.
    if (($metadata['tailwind_bundle'] ?? false) === true && $type === 'pages') {
        $pageId = is_string($metadata['id'] ?? null) ? $metadata['id'] : '(sem id)';
        $layoutId = $metadata['layout'] ?? null;
        if (!is_string($layoutId) || trim($layoutId) === '') {
            throw new RuntimeException("Página {$pageId} usa tailwind_bundle sem layout.");
        }
        $layoutLanguage = $metadata['tailwind_layout_language'] ?? $language;
        if (!is_string($layoutLanguage) || $layoutLanguage === '') {
            throw new RuntimeException("Página {$pageId} possui tailwind_layout_language inválido.");
        }
        $layoutDependency = ['type' => 'layouts', 'id' => $layoutId, 'language' => $layoutLanguage];
        $moduleCandidate = $module !== null
            ? tailwind_recursos_dependency_path($layoutDependency + ['module' => $module])
            : null;
        if ($moduleCandidate !== null && is_file($moduleCandidate)) {
            $dependencies[] = $layoutDependency + ['module' => $module];
        } else {
            $dependencies[] = $layoutDependency + ['scope' => 'global'];
        }
    }

    // ===== Modais de sistema: dependência AUTOMÁTICA de toda página Tailwind (req-148).
    //
    // `interface_alerta()` injeta `interface-alerta-modal` em QUALQUER página onde um alerta
    // dispare — não só nas que se lembraram de declará-lo. Enquanto a declaração era manual, a
    // lista era uma lista de EXCEÇÕES, e bastava ela estar incompleta uma vez para a tela quebrar.
    //
    // Foi o que aconteceu no `signin` do Photon: `perfil-usuario` e `Area-restrita` declaravam os
    // modais, `acessar-sistema` não. Com senha inválida, o modal aparecia SEM regra nenhuma —
    // `shadow-xl` virava `box-shadow: none` e `bg-sky-600` virava `rgba(0,0,0,0)`, deixando o botão
    // "Ok" com texto branco sobre fundo transparente, ilegível.
    //
    // Nas variantes Fomantic o problema nunca existiu: as classes delas vivem na folha global do
    // Fomantic. É uma armadilha exclusiva do Tailwind, onde cada utility precisa ser compilada.
    //
    // Anexar aqui torna a cobertura estrutural: nenhuma página nova precisa lembrar de nada.
    // `opcional` porque a ausência aqui não é erro: uma instalação pode não ter o componente
    // naquele idioma. Medido no Photon, que traz os modais em `pt-br` e não em `en` — exigi-los
    // abortava a compilação do projeto inteiro. Dependência DECLARADA continua falhando alto, que é
    // o certo: ali a ausência significa erro de digitação.
    if ($type === 'pages') {
        foreach (tailwind_recursos_modais_de_sistema() as $modalId) {
            $dependencies[] = [
                'type' => 'components',
                'id' => $modalId,
                'scope' => 'global',
                'opcional' => true,
            ];
        }
    }

    return $dependencies;
}

function tailwind_recursos_resolve_dependencies(array $dependencies, ?string $module, string $language, bool $inheritCore = false): array
{
    global $GESTOR_DIR;
    $coreRoot = isset($GLOBALS['SYSTEM_PATH']) ? realpath($GLOBALS['SYSTEM_PATH'] . 'gestor') : false;
    $root = realpath($GESTOR_DIR) ?: $GESTOR_DIR;
    $resolved = [];
    foreach ($dependencies as $dependency) {
        if (!is_array($dependency)) {
            throw new RuntimeException('Cada tailwind_dependencies deve ser um objeto com type e id.');
        }
        $dependency += ['language' => $language];
        if ($inheritCore && !isset($dependency['module'])) $dependency += ['scope' => 'global'];
        if (!array_key_exists('module', $dependency) && ($dependency['scope'] ?? null) !== 'global') {
            $dependency['module'] = $module;
        }
        if (($dependency['scope'] ?? null) === 'global') $dependency['module'] = null;
        $candidate = tailwind_recursos_dependency_path($dependency);
        if ($candidate === null || !is_file($candidate)) {
            if (!empty($dependency['opcional'])) {
                continue;
            }

            $id = (string)($dependency['id'] ?? '(sem id)');
            throw new RuntimeException("Dependência Tailwind do Gestor não encontrada: {$id}");
        }
        $candidate = realpath($candidate) ?: $candidate;
        $coreDependency = ($dependency['scope'] ?? null) === 'global'
            && $coreRoot !== false && tailwind_recursos_path_dentro($candidate, $coreRoot);
        $localDependency = tailwind_recursos_path_dentro($candidate, $root);
        if (!$localDependency && !$coreDependency) {
            throw new RuntimeException("Dependência Tailwind fora da raiz permitida: {$candidate}");
        }
        $dependency['root'] = $localDependency ? $root : $coreRoot;
        $dependency['scope'] = $localDependency ? (isset($dependency['module']) ? 'module' : 'global') : 'core';
        $dependency['path'] = $candidate;
        $resolved[] = $dependency;
    }

    return $resolved;
}

function tailwind_recursos_incluir_dependencia(array $dependency, array &$sources, array &$safelist, array &$visited): void
{
    ['scope' => $scope, 'root' => $root, 'language' => $language, 'type' => $type, 'id' => $id, 'path' => $path] = $dependency;
    $module = $dependency['module'] ?? null;
    $key = implode('|', [$scope, $module ?? '', $language, $type, $id]);
    if (isset($visited[$key])) return;
    $visited[$key] = true;
    $sources[] = $path;

    if ($module === null) {
        $items = jsonRead(dirname($path, 3) . DIRECTORY_SEPARATOR . $type . '.json') ?? [];
    } else {
        $manifest = jsonRead($root . '/modulos/' . $module . '/' . $module . '.json');
        $items = $manifest['resources'][$language][$type] ?? [];
    }
    foreach ($items as $metadata) {
        if (($metadata['id'] ?? null) !== $id) continue;
        $sources = array_merge($sources, tailwind_recursos_sources($metadata, dirname($path), $root));
        $safelist = array_merge($safelist, (array)($metadata['tailwind_safelist'] ?? []));
        $declared = tailwind_recursos_declared_dependencies($metadata, $module, $language, $type);
        $children = tailwind_recursos_resolve_dependencies($declared, $module, $language, $scope === 'core');
        foreach ($children as $child) {
            tailwind_recursos_incluir_dependencia($child, $sources, $safelist, $visited);
        }
        break;
    }
}

function tailwind_recursos_dependency_path(array $dependency): ?string
{
    global $GESTOR_DIR;

    $allowedTypes = ['layouts', 'components', 'pages', 'templates'];
    $type = $dependency['type'] ?? null;
    $id = $dependency['id'] ?? null;
    $language = $dependency['language'] ?? null;
    if (!is_string($type) || !in_array($type, $allowedTypes, true)
        || !is_string($id) || $id === '' || str_contains($id, '/') || str_contains($id, '\\')
        || !is_string($language) || $language === '') {
        return null;
    }

    $module = $dependency['module'] ?? null;
    if (($dependency['scope'] ?? null) === 'global') $module = null;
    if ($module !== null && (!is_string($module) || $module === '' || str_contains($module, '/') || str_contains($module, '\\'))) {
        return null;
    }

    $base = $module === null
        ? $GESTOR_DIR . DIRECTORY_SEPARATOR . 'resources'
        : $GESTOR_DIR . DIRECTORY_SEPARATOR . 'modulos' . DIRECTORY_SEPARATOR . $module . DIRECTORY_SEPARATOR . 'resources';

    $relative = DIRECTORY_SEPARATOR . $language . DIRECTORY_SEPARATOR . $type
        . DIRECTORY_SEPARATOR . $id . DIRECTORY_SEPARATOR . $id . '.html';
    $candidate = $base . $relative;
    // Projetos usam os componentes globais do Core sem duplicar sua autoria.
    if (!is_file($candidate) && ($dependency['scope'] ?? null) === 'global'
        && isset($GLOBALS['SYSTEM_PATH'])) {
        $core = $GLOBALS['SYSTEM_PATH'] . 'gestor' . DIRECTORY_SEPARATOR . 'resources' . $relative;
        if (is_file($core)) return $core;
    }
    return $candidate;
}

/**
 * Registra um aviso de build (findings F1 e F4c do review de 2026-08-15).
 *
 * Avisa por padrão e só interrompe com `--tailwind-strict`: os defeitos cobertos são silenciosos e
 * antigos, então transformá-los em erro de imediato pararia builds que hoje passam. O flag existe
 * para o CI apertar quando o inventário estiver limpo.
 */
function tailwind_recursos_aviso(string $mensagem): void
{
    if (!isset($GLOBALS['TAILWIND_RECURSOS_AVISOS'])) $GLOBALS['TAILWIND_RECURSOS_AVISOS'] = [];
    $GLOBALS['TAILWIND_RECURSOS_AVISOS'][] = $mensagem;
    cliProgress('       [aviso] ' . $mensagem, false);
}

function tailwind_recursos_descriptor(array $metadata, string $scope, ?string $module, string $language, string $type, string $base, bool $baseIsResourcesDir): ?array
{
    $id = $metadata['id'] ?? null;
    if (!is_string($id) || $id === '' ) return null;

    // F4c(a): recurso com utilities no HTML mas sem `framework_css` é IGNORADO pelo compilador e
    // nunca ganha `.precompiled.css` — em silêncio. Foi assim que o `form-ui`, que serve overlay e
    // mensagens de erro a todos os formulários, ficou sem estilo por lotes inteiros.
    if (getFrameworkCss($metadata) !== 'tailwindcss') {
        $candidato = resourcePaths($base, $language, $type, $id, $baseIsResourcesDir);
        if (is_file($candidato['html']) && tailwind_recursos_html_usa_tailwind((string)file_get_contents($candidato['html']))) {
            tailwind_recursos_aviso(
                ($module ? $module . '/' : '') . $type . '/' . $id . ' (' . $language . '): ' .
                'o HTML usa utilities Tailwind mas o recurso não declara framework_css=tailwindcss — ele não será compilado.'
            );
        }
        return null;
    }

    $paths = resourcePaths($base, $language, $type, $id, $baseIsResourcesDir);
    if (!is_file($paths['html'])) return null;
    $key = implode('|', [$scope, $module ?? '', $language, $type, $id]);
    $sources = tailwind_recursos_sources($metadata, $paths['dir']);
    $safelist = (array)($metadata['tailwind_safelist'] ?? []);
    $dependencies = tailwind_recursos_declared_dependencies($metadata, $module, $language, $type);
    $layoutsDaPagina = $type === 'pages' ? tailwind_recursos_layout_dependencies($metadata, $module, $language, true) : [];
    $visited = [$key => true];
    foreach (tailwind_recursos_resolve_dependencies(array_merge($dependencies, array_values($layoutsDaPagina)), $module, $language) as $dependency) {
        if ($type === 'pages' && $dependency['type'] === 'layouts') {
            tailwind_recursos_incluir_dependencia($dependency, $sources, $safelist, $visited);
        } else {
            $sources[] = $dependency['path'];
        }
    }
    sort($sources, SORT_STRING);
    $sources = array_values(array_unique($sources));
    $bundle = ($metadata['tailwind_bundle'] ?? false) === true;
    if ($bundle && $type !== 'pages') {
        throw new RuntimeException("tailwind_bundle só pode ser usado em páginas: {$id}");
    }
    if ($bundle && $sources === []) {
        throw new RuntimeException("Página {$id} usa tailwind_bundle sem dependências ou fontes resolvidas.");
    }
    $safelist = array_values(array_unique(array_filter($safelist, fn($v) => is_string($v) && trim($v) !== '')));
    sort($safelist, SORT_STRING);
    return [
        'key' => $key,
        'scope' => $scope,
        'module' => $module,
        'language' => $language,
        'type' => $type,
        'id' => $id,
        'layout' => $type === 'layouts',
        'layout_id' => (string)($metadata['layout'] ?? ''), // F3: liga a página ao layout que a serve.
        'bundle' => $bundle,
        // Layout por perfil: a página compila com todos os layouts que pode receber e carimba quais.
        'layouts_cobertos' => gestor_layouts_perfis_mapa($metadata['layouts_users_profiles'] ?? null) === [] ? [] : array_keys($layoutsDaPagina),
        'html' => $paths['html'],
        'css' => $paths['css'], // F1: CSS autoral do recurso, conferido contra os tokens da saída.
        'output' => $paths['css_precompiled'],
        'dir' => $paths['dir'],
        'sources' => $sources,
        'safelist' => $safelist,
    ];
}

/** @return list<array<string,mixed>> */
function tailwind_recursos_descobrir(array $map): array
{
    global $RESOURCES_DIR, $MODULES_DIR;
    $found = [];
    $languages = array_keys($map['languages'] ?? []);

    foreach ($languages as $language) {
        $dataFiles = $map['languages'][$language]['data'] ?? [];
        foreach (['layouts' => 'layouts', 'components' => 'components', 'pages' => 'pages', 'templates' => 'templates'] as $dataKey => $type) {
            if (empty($dataFiles[$dataKey])) continue;
            $items = jsonRead($RESOURCES_DIR . $language . DIRECTORY_SEPARATOR . $dataFiles[$dataKey]) ?? [];
            foreach ($items as $metadata) {
                if (!is_array($metadata)) continue;
                $descriptor = tailwind_recursos_descriptor($metadata, 'global', null, $language, $type, $RESOURCES_DIR, true);
                if ($descriptor !== null) $found[$descriptor['key']] = $descriptor;
            }
        }
    }

    if (is_dir($MODULES_DIR)) {
        foreach (glob($MODULES_DIR . '*', GLOB_ONLYDIR) ?: [] as $modulePath) {
            $module = basename($modulePath);
            $moduleData = jsonRead($modulePath . DIRECTORY_SEPARATOR . $module . '.json');
            if (!$moduleData) continue;
            foreach ($languages as $language) {
                $resources = $moduleData['resources'][$language] ?? [];
                foreach (['layouts', 'components', 'pages', 'templates'] as $type) {
                    foreach ((array)($resources[$type] ?? []) as $metadata) {
                        if (!is_array($metadata)) continue;
                        $descriptor = tailwind_recursos_descriptor($metadata, 'module', $module, $language, $type, $modulePath, false);
                        if ($descriptor !== null) $found[$descriptor['key']] = $descriptor;
                    }
                }
            }
        }
    }

    ksort($found, SORT_STRING);
    return array_values($found);
}

/** @return array{resources_with_sources:int,additional_sources:int} */
function tailwind_recursos_estatisticas_fontes(array $resources): array
{
    $resourcesWithSources = 0;
    $additionalSources = 0;
    foreach ($resources as $resource) {
        $count = count((array)($resource['sources'] ?? []));
        if ($count === 0) continue;
        $resourcesWithSources++;
        $additionalSources += $count;
    }
    return [
        'resources_with_sources' => $resourcesWithSources,
        'additional_sources' => $additionalSources,
    ];
}

function tailwind_recursos_browser_contract(string $centralInput): array
{
    $content = is_file($centralInput) ? (string)file_get_contents($centralInput) : '';
    if (preg_match('/@(plugin|config)\b/i', $content, $match)) {
        throw new RuntimeException("Diretiva @{$match[1]} não é suportada pelo contrato Tailwind do navegador.");
    }

    $content = preg_replace('/@import\s+["\']tailwindcss(?:\/[^"\']*)?["\'][^;]*;/i', '', $content) ?? $content;
    $content = preg_replace('/@source\s+[^;]+;/i', '', $content) ?? $content;
    $content = trim($content) . "\n";

    $path = dirname($centralInput) . DIRECTORY_SEPARATOR . 'browser-contract.css';
    $hash = hash('sha256', $content);
    if (!is_file($path) || hash('sha256', (string)file_get_contents($path)) !== $hash) {
        tailwind_recursos_atomic_write($path, $content);
    }
    return ['path' => $path, 'hash' => $hash, 'content' => $content];
}

/**
 * `rename` com novas tentativas curtas (req-197). No Windows, o OneDrive e o antivírus seguram o
 * arquivo por instantes ("O arquivo já está sendo usado por outro processo"); sem isto, uma trava
 * de milissegundos derrubava o pipeline inteiro na etapa de recursos. Espera 0,2 s, 0,4 s... até 5 vezes.
 */
function tailwind_recursos_rename(string $from, string $to, int $tentativas = 5): bool
{
    for ($i = 1; $i <= $tentativas; $i++) {
        if ($i < $tentativas ? @rename($from, $to) : rename($from, $to)) return true;
        clearstatcache(true, $from);
        if (!file_exists($from)) return false;
        usleep(200000 * $i);
    }
    return false;
}

function tailwind_recursos_atomic_write(string $path, string $content): void
{
    $directory = dirname($path);
    if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
        throw new RuntimeException("Falha ao criar diretório: {$directory}");
    }
    $new = $path . '.new-' . getmypid() . '-' . bin2hex(random_bytes(3));
    if (file_put_contents($new, $content, LOCK_EX) === false) throw new RuntimeException("Falha ao gravar temporário: {$new}");

    $backup = null;
    if (is_file($path)) {
        $backup = $path . '.bak-' . getmypid() . '-' . bin2hex(random_bytes(3));
        if (!tailwind_recursos_rename($path, $backup)) {
            @unlink($new);
            throw new RuntimeException("Falha ao preparar substituição atômica: {$path}");
        }
    }

    if (!tailwind_recursos_rename($new, $path)) {
        if ($backup !== null) @rename($backup, $path);
        @unlink($new);
        throw new RuntimeException("Falha ao publicar arquivo: {$path}");
    }
    if ($backup !== null) @unlink($backup);
}

function tailwind_recursos_input_temporario(array $resource, string $centralInput, string $tempDir): string
{
    $central = tailwind_recursos_css_string(tailwind_recursos_relativo($tempDir, $centralInput));
    // Layouts e bundles canônicos precisam carregar theme/base/preflight. Recursos
    // isolados importam apenas utilities porque recebem essas camadas do layout.
    $completo = $resource['layout'] || !empty($resource['bundle']) || !empty($resource['layouts_cobertos']);
    $lines = $completo
        ? ['@import "' . $central . '";']
        : ['@reference "' . $central . '";', '@import "tailwindcss/utilities.css" layer(utilities) source(none);'];

    // req-284: o input completo mantém a detecção automática (layouts dependem das classes de PHP/JS
    // dos módulos), mas sem ler seeds, logs e saídas do próprio build.
    if ($completo && !empty($GLOBALS['GESTOR_DIR'])) {
        foreach (TAILWIND_RECURSOS_FORA_DA_DETECCAO as $pasta) {
            $alvo = rtrim((string)$GLOBALS['GESTOR_DIR'], '/\\') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $pasta);
            if (!file_exists($alvo)) continue;
            $lines[] = '@source not "' . tailwind_recursos_css_string(tailwind_recursos_relativo($tempDir, $alvo)) . '";';
        }
    }

    foreach (array_merge([$resource['html']], $resource['sources']) as $source) {
        $relative = tailwind_recursos_css_string(tailwind_recursos_relativo($tempDir, $source));
        $lines[] = '@source "' . $relative . '";';
    }
    foreach ($resource['safelist'] as $token) {
        $lines[] = '@source inline("' . tailwind_recursos_css_string($token) . '");';
    }
    return implode("\n", $lines) . "\n";
}

/** Hash canônico de texto, independente das quebras de linha do checkout. */
function tailwind_recursos_hash_arquivo(string $path): string
{
    if (!in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['html', 'css', 'js'], true)) {
        return hash_file('sha256', $path) ?: '';
    }
    $conteudo = file_get_contents($path);
    if ($conteudo === false) return '';
    return hash('sha256', str_replace(["\r\n", "\r"], "\n", $conteudo));
}

function tailwind_recursos_fingerprint(array $resource, string $centralHash, string $version): string
{
    $sourceHashes = [];
    foreach (array_merge([$resource['html']], $resource['sources']) as $source) {
        $sourceHashes[tailwind_recursos_chave_fonte($source)] = tailwind_recursos_hash_arquivo($source);
    }
    ksort($sourceHashes, SORT_STRING);
    $entradas = [
        'manifest_version' => TAILWIND_RECURSOS_MANIFEST_VERSION,
        'central' => $centralHash,
        'tailwind' => $version,
        'layout' => $resource['layout'],
        'bundle' => !empty($resource['bundle']),
        'sources' => $sourceHashes,
        'safelist' => $resource['safelist'],
        'minify' => true,
    ];
    // Só entra quando existe, para o fingerprint dos demais recursos não mudar.
    if (!empty($resource['layouts_cobertos'])) $entradas['layouts_cobertos'] = $resource['layouts_cobertos'];

    return hash('sha256', json_encode($entradas, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
}

function tailwind_recursos_output_valido(string $path): bool
{
    return is_file($path) && trim((string)file_get_contents($path)) !== '';
}

// ===================================================================================
// Guardas de build — findings F1 e F4c do review de 2026-08-15
// ===================================================================================
//
// As três funções abaixo são PURAS (string → array), justamente porque o defeito que elas cobrem é
// mudo: nenhuma delas quebra hoje, e sem teste voltariam a passar despercebidas.

/**
 * F1 — tokens de `@theme` consumidos pelo CSS autoral e AUSENTES na saída compilada.
 *
 * O Tailwind v4 só emite a variável de tema que ele VÊ sendo usada, e ele vê apenas as utilities do
 * HTML escaneado. O CSS autoral (`<recurso>.css`) é concatenado no runtime e nunca passa pelo
 * compilador: se ele consome `var(--color-…)` de um token podado, a declaração inteira é invalidada
 * no cômputo e a propriedade cai para o valor inicial — `border: 2px solid var(--color-photon-accent)`
 * vira "sem borda", sem erro no build, no console ou no PHP. Medido no lumix: 23 tokens
 * referenciados, 9 presentes.
 *
 * Só considera tokens de tema (`--color-`, `--font-`, `--spacing-`, `--text-`…): variáveis que o
 * próprio CSS autoral declara ficam de fora, e é por isso que as declaradas no arquivo são
 * descontadas antes da comparação.
 *
 * @return list<string> nomes de token ausentes, em ordem estável.
 */
function tailwind_recursos_tokens_ausentes(string $cssAutoral, string $cssCompilado): array
{
    if (trim($cssAutoral) === '') return [];

    preg_match_all('/var\(\s*(--[A-Za-z0-9_-]+)/', $cssAutoral, $usados);
    if (empty($usados[1])) return [];

    // Tokens que o próprio arquivo define não dependem do `@theme`.
    preg_match_all('/(^|[;{\s])(--[A-Za-z0-9_-]+)\s*:/m', $cssAutoral, $declarados);
    $proprios = array_flip($declarados[2] ?? []);

    $ausentes = [];
    foreach (array_unique($usados[1]) as $token) {
        if (isset($proprios[$token])) continue;
        // Só cobra o que tem cara de token de tema — `--tw-*` e variáveis locais de componente não.
        if (!preg_match('/^--(color|font|text|spacing|radius|shadow|breakpoint|container|leading|tracking|ease|animate|blur|perspective|aspect)-/', $token)) continue;
        if (strpos($cssCompilado, $token . ':') === false) $ausentes[] = $token;
    }

    sort($ausentes, SORT_STRING);
    return $ausentes;
}

/**
 * F4c(b) — utilities do Tailwind v3 removidas na v4, ainda presentes no HTML.
 *
 * Elas somem sem erro: o compilador não gera regra e o markup fica com uma classe inerte. Foi o caso
 * do `bg-opacity-50` no dimmer do componente `form-ui` — o overlay era injetado no DOM e ficava
 * invisível.
 *
 * @return list<string> classes encontradas, em ordem estável.
 */
function tailwind_recursos_utilities_removidas(string $html): array
{
    if (trim($html) === '') return [];

    $padroes = [
        '/\b(?:bg|text|border|placeholder|divide|ring)-opacity-\d+\b/', // viraram modificador `/50`
        '/\bflex-(?:shrink|grow)-\d+\b/',                              // viraram `shrink-*`/`grow-*`
        '/\boverflow-(?:x-|y-)?clip\b(?!-)/',                          // renomeadas
        '/\bdecoration-(?:slice|clone)\b/',                            // viraram `box-decoration-*`
    ];

    $encontradas = [];
    foreach ($padroes as $padrao) {
        if (preg_match_all($padrao, $html, $m)) {
            foreach ($m[0] as $classe) $encontradas[$classe] = true;
        }
    }

    $lista = array_keys($encontradas);
    sort($lista, SORT_STRING);
    return $lista;
}

/**
 * F3 — o CSS de um layout inverte desktop/mobile quando concatenado fora de ordem?
 *
 * O sintoma medido na Busca Clínica: `.hidden` de um sidecar posterior anulava o `lg:flex` do
 * layout e o menu aparecia invertido — sidebar sumindo no desktop, hambúrguer aparecendo nele. É o
 * conflito que o bundle canônico existe para evitar, e o build não avisava: quem via o defeito
 * suspeitava do markup, que estava correto.
 *
 * O compilador tem informação suficiente para alertar: ele conhece o CSS que gerou para cada layout.
 * Layout que emite `display` sob variante responsiva E um `display` incondicional concorrente é
 * candidato ao conflito; página sob ele que não declara `tailwind_bundle` é candidata ao aviso.
 *
 * Função PURA sobre o CSS compilado.
 */
function tailwind_recursos_layout_display_sensivel(string $css): bool
{
    if (trim($css) === '') return false;

    // `display` dentro de bloco `@media` (variante responsiva: `lg:flex`, `md:grid`, …).
    $temResponsivo = false;
    if (preg_match_all('/@media[^{]*\{(.*?)\}\s*\}/s', $css, $blocos)) {
        foreach ($blocos[1] as $bloco) {
            if (strpos($bloco, 'display:') !== false || strpos($bloco, 'display :') !== false) {
                $temResponsivo = true;
                break;
            }
        }
    }
    if (!$temResponsivo) return false;

    // …e um `display` incondicional que possa vencê-lo se a ordem se perder.
    return (bool)preg_match('/\.(hidden|block|flex|grid|inline-flex)\s*\{\s*display\s*:/', $css);
}

/**
 * F4c(a) — indício de que o HTML usa utilities Tailwind.
 *
 * Serve para avisar quando um recurso com cara de Tailwind NÃO declara `framework_css`: o compilador
 * simplesmente o ignora e ele nunca ganha `.precompiled.css`, sem que nada reclame. Foi o caso do
 * componente `form-ui`, que fornece overlay e mensagens de erro a TODOS os formulários.
 *
 * Heurística deliberadamente estreita, calibrada contra o inventário real do core: as utilities sem
 * hífen (`flex`, `grid`, `hidden`) ficaram DE FORA porque colidem com o Fomantic UI (`ui grid`,
 * `ui items`) e faziam o aviso disparar em 176 recursos administrativos — um aviso que soa sempre é
 * um aviso que ninguém lê. Exigem-se DUAS utilities distintas com valor, padrão que o Fomantic não
 * produz.
 */
function tailwind_recursos_html_usa_tailwind(string $html): bool
{
    if (trim($html) === '') return false;

    $prefixos = 'p|m|px|py|mx|my|pt|pb|pl|pr|mt|mb|ml|mr|w|h|min-w|max-w|gap|space-x|space-y|text|bg|border|rounded|shadow|ring|opacity|z|inset|top|left|right|bottom|grid-cols|col-span|flex-col|flex-row|items|justify|leading|tracking|font';

    // Classes do Bootstrap que casariam os prefixos acima sem nunca serem utilities Tailwind.
    // `mb-4`/`px-2` existem nos dois e não dão para separar — por isso o limiar de duas classes.
    $bootstrap = '/^(?:justify-content|align-items|align-self|text-(?:primary|secondary|success|danger|warning|info|muted|body|white-50))-/';

    if (!preg_match_all('/class\s*=\s*["\']([^"\']*)["\']/', $html, $atributos)) return false;

    $encontradas = [];
    foreach ($atributos[1] as $valor) {
        if (preg_match_all('/(?:^|\s)((?:[a-z]{2}:|hover:|focus:)?(?:' . $prefixos . ')-[a-z0-9\[\]\/.%#-]+)(?=\s|$)/', $valor, $m)) {
            foreach ($m[1] as $classe) {
                if (preg_match($bootstrap, $classe)) continue;
                $encontradas[$classe] = true;
            }
        }
    }

    return count($encontradas) >= 2;
}

/**
 * @return array{enabled:bool,discovered:int,compiled:int,cached:int,removed:int,failed:int,resources_with_sources:int,additional_sources:int,version:string,browser_contract:?string,warnings:int}
 */
function tailwind_recursos_filtrar_resource(array $resources, ?string $resourceId): array
{
    if ($resourceId === null) return $resources;
    $resourceId = trim($resourceId);
    if ($resourceId === '') throw new RuntimeException('--resource exige um id.');

    $selected = array_values(array_filter(
        $resources,
        static fn(array $resource): bool => (string)($resource['id'] ?? '') === $resourceId
    ));
    if (!$selected) throw new RuntimeException('Tailwind: recurso não encontrado: ' . $resourceId);

    $identities = [];
    foreach ($selected as $resource) {
        $identity = implode('|', [
            (string)($resource['module'] ?? ''),
            (string)($resource['type'] ?? ''),
            (string)($resource['id'] ?? ''),
        ]);
        $identities[$identity] = true;
    }
    if (count($identities) > 1) throw new RuntimeException('--resource é ambíguo: ' . $resourceId);

    return $selected;
}

function tailwind_recursos_compilar(array $map): array
{
    global $GESTOR_DIR, $RESOURCES_DIR, $LOG_FILE;
    $stats = [
        'enabled' => false,
        'discovered' => 0,
        'compiled' => 0,
        'cached' => 0,
        'removed' => 0,
        'failed' => 0,
        'resources_with_sources' => 0,
        'additional_sources' => 0,
        'version' => '',
        'browser_contract' => null,
        'warnings' => 0, // findings F1/F4c do review de 2026-08-15.
    ];
    $args = $GLOBALS['CLI_ARGS'] ?? [];

    if (isset($args['skip-css'])) {
        cliProgress('       Tailwind por recurso: ignorado por --skip-css.', false);
        return $stats;
    }

    $centralInput = tailwind_recursos_input_central();
    if ($centralInput === null || isset($args['no-tailwind'])) {
        cliProgress('       Tailwind por recurso: ignorado (sem input ou --no-tailwind).', false);
        return $stats;
    }

    $allResources = tailwind_recursos_descobrir($map);
    $resourceOption = $args['resource'] ?? null;
    if ($resourceOption !== null && !is_string($resourceOption)) throw new RuntimeException('--resource exige um id.');
    $resources = tailwind_recursos_filtrar_resource($allResources, $resourceOption);
    $stats['enabled'] = true;
    $stats['discovered'] = count($resources);
    $sourceStats = tailwind_recursos_estatisticas_fontes($resources);
    $stats['resources_with_sources'] = $sourceStats['resources_with_sources'];
    $stats['additional_sources'] = $sourceStats['additional_sources'];
    $centralHash = tailwind_recursos_hash_arquivo($centralInput);
    $contract = tailwind_recursos_browser_contract($centralInput);
    $stats['browser_contract'] = $contract['path'];

    $manifestPath = $RESOURCES_DIR . '.tailwind-build-manifest.json';
    $oldManifest = jsonRead($manifestPath) ?? [];
    $oldEntries = is_array($oldManifest['resources'] ?? null) ? $oldManifest['resources'] : [];
    $newEntries = $resourceOption !== null ? $oldEntries : [];

    // REQ-359: motor e concorrência. O worker Node persistente é preferido no `auto` quando os
    // pacotes estão em node_modules e não há comando Tailwind configurado explicitamente; senão,
    // o CLI (com `--jobs=1` é exatamente o caminho sequencial legado).
    $modo = tailwind_recursos_modo();
    $jobs = tailwind_recursos_jobs();
    $command = null;
    $engine = 'import-only';
    $nodeModules = null;
    $version = 'import-only';
    $usarCli = static function () use (&$command, &$engine, &$version): void {
        $command = tailwind_recursos_resolver_command();
        if ($command === null) {
            throw new RuntimeException('Tailwind CLI não encontrado. Use --tailwind-command, TAILWINDCSS_COMMAND ou --tailwind-import-only.');
        }
        $engine = 'cli';
        $version = tailwind_recursos_cli_version($command);
    };
    if (!isset($args['tailwind-import-only'])) {
        if ($modo === 'worker' || ($modo === 'auto' && !tailwind_recursos_comando_configurado())) {
            $nodeModules = tailwind_recursos_node_modules();
        }
        if ($nodeModules !== null) {
            $engine = 'worker';
            $version = tailwind_recursos_versao_pacote($nodeModules);
        } elseif ($modo === 'worker') {
            throw new RuntimeException('--tailwind-mode=worker exige @tailwindcss/node, @tailwindcss/oxide e tailwindcss em node_modules.');
        } else {
            $usarCli();
        }
    }

    $tempDir = $GESTOR_DIR . '.tailwind-build' . DIRECTORY_SEPARATOR . 'inputs';
    ensureDir($tempDir, $LOG_FILE);
    $force = isset($args['tailwind-force']);
    $entradasBase = $newEntries;

    $verificarCache = static function (string $version) use ($resources, $oldEntries, $force, $centralHash, $entradasBase): array {
        $toCompile = [];
        $entries = $entradasBase;
        $cached = 0;
        foreach ($resources as $resource) {
            $fingerprint = tailwind_recursos_fingerprint($resource, $centralHash, $version);
            $old = $oldEntries[$resource['key']] ?? null;
            if (!$force && is_array($old) && ($old['fingerprint'] ?? '') === $fingerprint && tailwind_recursos_output_valido($resource['output'])) {
                $outputHash = tailwind_recursos_hash_arquivo($resource['output']);
                if (($old['output_hash'] ?? '') === $outputHash) {
                    $cached++;
                    $entries[$resource['key']] = $old;
                    continue;
                }
            }
            $resource['fingerprint'] = $fingerprint;
            $toCompile[] = $resource;
        }
        return [$toCompile, $entries, $cached];
    };
    [$toCompile, $newEntries, $stats['cached']] = $verificarCache($version);

    // Fila da máquina: só quem tem o que compilar entra; cache quente não espera ninguém.
    $fila = $toCompile !== [] && $engine !== 'import-only' ? tailwind_recursos_fila_entrar() : null;

    // O worker só sobe se houver o que compilar. No `auto`, falha ao subir cai para o CLI.
    $worker = [];
    if ($engine === 'worker' && $toCompile !== []) {
        try {
            $worker = tailwind_recursos_worker_iniciar(tailwind_recursos_node_binario(), (string)$nodeModules, min($jobs, count($toCompile)), $GESTOR_DIR);
        } catch (RuntimeException $erro) {
            if ($modo === 'worker') throw $erro;
            cliProgress('       [aviso] ' . $erro->getMessage() . ' Usando o Tailwind CLI.', false);
            $versaoWorker = $version;
            $usarCli();
            if ($version !== $versaoWorker) [$toCompile, $newEntries, $stats['cached']] = $verificarCache($version);
        }
    }
    $stats['version'] = $version;
    $stats['engine'] = $engine;
    $stats['jobs'] = $engine === 'import-only' ? 0 : $jobs;

    cliProgress(
        '       Tailwind: ' . count($resources) . ' recursos, ' . count($toCompile) .
        ' para compilar, ' . $stats['cached'] . ' em cache; ' .
        $stats['resources_with_sources'] . ' recursos usam ' . $stats['additional_sources'] . ' fontes adicionais.' .
        ($toCompile !== [] && $engine !== 'import-only' ? ' Motor: ' . $engine . ', jobs=' . $jobs . '.' : '')
    );

    $rotulo = static fn(array $resource): string => ($resource['module'] ? $resource['module'] . '/' : '') . $resource['type'] . '/' . $resource['id'] . ' (' . $resource['language'] . ')';
    $registrar = static function (array $resource) use (&$newEntries, $version, $GESTOR_DIR): void {
        $newEntries[$resource['key']] = [
            'fingerprint' => $resource['fingerprint'],
            'output_hash' => tailwind_recursos_hash_arquivo($resource['output']),
            'output' => tailwind_recursos_normalizar_path(tailwind_recursos_relativo($GESTOR_DIR, $resource['output'])),
            'tailwind_version' => $version,
            'sources' => array_map(fn($v) => tailwind_recursos_normalizar_path(tailwind_recursos_relativo($GESTOR_DIR, $v)), array_merge([$resource['html']], $resource['sources'])),
            'safelist' => $resource['safelist'],
            'built_at' => gmdate(DATE_ATOM),
        ];
    };

    if ($engine === 'import-only') {
        foreach ($toCompile as $index => $resource) {
            $label = $rotulo($resource);
            cliProgress('       [' . ($index + 1) . '/' . count($toCompile) . '] ' . $label);
            $GLOBALS['CLI_PROGRESS_LAST_CONTEXT'] = 'Tailwind ' . $label;
            if (!tailwind_recursos_output_valido($resource['output'])) {
                throw new RuntimeException("Sidecar ausente ou vazio no modo import-only: {$label}");
            }
            $registrar($resource);
        }
    } elseif ($toCompile !== []) {
        // Cada recurso tem input e saída temporária próprios: nada é compartilhado entre compilações.
        // A saída temporária fica em `.tailwind-build/outputs`, fora da detecção automática: o Oxide
        // ignora `.css`, mas lê `*.tmp-*`, e um layout compilado em paralelo leria as classes do CSS
        // de outro recurso ainda em escrita (medido na REQ-359).
        $outputDir = $GESTOR_DIR . '.tailwind-build' . DIRECTORY_SEPARATOR . 'outputs';
        ensureDir($outputDir, $LOG_FILE);
        $tarefas = [];
        foreach ($toCompile as $index => $resource) {
            $inputPath = $tempDir . DIRECTORY_SEPARATOR . hash('sha256', $resource['key']) . '.css';
            tailwind_recursos_atomic_write($inputPath, tailwind_recursos_input_temporario($resource, $centralInput, $tempDir));
            $tarefas[$index] = [
                'input' => $inputPath,
                'output' => $outputDir . DIRECTORY_SEPARATOR . hash('sha256', $resource['key']) . '-' . getmypid() . '-' . bin2hex(random_bytes(3)) . '.css',
            ];
        }

        // Publica o sidecar final de um recurso já compilado e roda as guardas F1/F4c.
        $finalizar = static function (int $index) use ($toCompile, $tarefas, $rotulo, $registrar, &$stats): void {
            $resource = $toCompile[$index];
            $label = $rotulo($resource);
            $tempOutput = $tarefas[$index]['output'];
            $compiled = (string)file_get_contents($tempOutput);
            @unlink($tempOutput);
            if (trim($compiled) === '') throw new RuntimeException("Tailwind gerou saída vazia para {$label}");
            $marcador = gestor_css_layouts_marcador($resource['layouts_cobertos'] ?? []);
            if ($marcador !== '') $compiled = $marcador . "\n" . $compiled;
            tailwind_recursos_atomic_write($resource['output'], $compiled);
            $stats['compiled']++;

            // F1: o CSS autoral consome tokens que o `@theme` pode ter podado. Aqui é o único ponto
            // do sistema que enxerga as duas pontas (o autoral e a saída) ao mesmo tempo.
            if (isset($resource['css']) && is_file($resource['css'])) {
                $ausentes = tailwind_recursos_tokens_ausentes((string)file_get_contents($resource['css']), $compiled);
                if ($ausentes) {
                    tailwind_recursos_aviso(
                        $label . ': o CSS autoral usa ' . count($ausentes) . ' token(s) de tema ausentes na saída (' .
                        implode(', ', array_slice($ausentes, 0, 6)) . (count($ausentes) > 6 ? ', …' : '') .
                        '). Use `@theme static` no input do projeto — var() indefinida invalida a declaração em silêncio.'
                    );
                }
            }

            // F4c(b): utility da v3 removida na v4 não gera regra e nem aviso — some do markup.
            $removidas = tailwind_recursos_utilities_removidas((string)file_get_contents($resource['html']));
            if ($removidas) {
                tailwind_recursos_aviso(
                    $label . ': utilities removidas no Tailwind v4 presentes no HTML (' . implode(', ', $removidas) . ').'
                );
            }
            $registrar($resource);
        };

        // As compilações terminam fora de ordem. Os sidecars só são publicados depois do lote, na
        // ordem original: nenhuma varredura vê a árvore mudando no meio do build, e avisos e
        // manifest saem iguais aos do modo sequencial.
        $total = count($tarefas);
        $concluidos = 0;
        $aoConcluir = static function (int $index, bool $ok, string $detalhe) use (&$concluidos, &$stats, $total, $toCompile, $rotulo): void {
            $label = $rotulo($toCompile[$index]);
            $concluidos++;
            $GLOBALS['CLI_PROGRESS_LAST_CONTEXT'] = 'Tailwind ' . $label;
            cliProgress('       [' . $concluidos . '/' . $total . '] ' . $label);
            if (!$ok) {
                $stats['failed']++;
                throw new RuntimeException("Falha ao compilar {$label}: {$detalhe}");
            }
        };

        try {
            if ($engine === 'worker') {
                tailwind_recursos_lote_worker($worker, array_values($tarefas), $GESTOR_DIR, $aoConcluir);
                tailwind_recursos_worker_encerrar($worker);
            } else {
                tailwind_recursos_lote_cli($command, array_values($tarefas), min($jobs, $total), $GESTOR_DIR, $aoConcluir);
            }
            foreach (array_keys($toCompile) as $index) $finalizar($index);
        } finally {
            if ($worker !== []) tailwind_recursos_worker_encerrar($worker, true);
            tailwind_recursos_fila_sair($fila);
            $fila = null;
            foreach ($tarefas as $tarefa) {
                @unlink($tarefa['input']);
                if (is_file($tarefa['output'])) @unlink($tarefa['output']);
            }
        }
    }

    foreach ($oldEntries as $key => $entry) {
        if ($resourceOption !== null) break;
        if (isset($newEntries[$key]) || !is_array($entry)) continue;
        $relative = $entry['output'] ?? null;
        if (is_string($relative) && $relative !== '') {
            $candidate = $GESTOR_DIR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
            if (tailwind_recursos_path_dentro($candidate, $GESTOR_DIR) && str_ends_with($candidate, '.precompiled.css') && is_file($candidate)) {
                if (@unlink($candidate)) $stats['removed']++;
            }
        }
    }

    ksort($newEntries, SORT_STRING);
    tailwind_recursos_atomic_write($manifestPath, json_encode([
        'version' => TAILWIND_RECURSOS_MANIFEST_VERSION,
        'tailwind_version' => $version,
        'central_input' => tailwind_recursos_normalizar_path(tailwind_recursos_relativo($GESTOR_DIR, $centralInput)),
        'central_hash' => $centralHash,
        'browser_contract' => tailwind_recursos_normalizar_path(tailwind_recursos_relativo($GESTOR_DIR, $contract['path'])),
        'browser_contract_hash' => $contract['hash'],
        'resources' => $newEntries,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");

    // F3: página sob layout com variante responsiva de `display` e SEM bundle canônico volta à
    // concatenação de sidecars, onde a ordem global das utilities se perde. O compilador conhece as
    // duas pontas — o CSS que gerou para o layout e a declaração da página —, então é aqui que o
    // aviso cabe. Roda depois de tudo compilado, para ler o sidecar final de cada layout.
    $layoutsSensiveis = [];
    foreach ($allResources as $recurso) {
        if (!$recurso['layout'] || !tailwind_recursos_output_valido($recurso['output'])) continue;
        if (tailwind_recursos_layout_display_sensivel((string)file_get_contents($recurso['output']))) {
            $layoutsSensiveis[$recurso['language'].'|'.$recurso['id']] = true;
        }
    }

    if ($layoutsSensiveis) {
        foreach ($allResources as $recurso) {
            if ($recurso['type'] !== 'pages' || !empty($recurso['bundle'])) continue;
            $layoutId = (string)($recurso['layout_id'] ?? '');
            if ($layoutId === '') continue;
            if (!isset($layoutsSensiveis[$recurso['language'].'|'.$layoutId])) continue;

            tailwind_recursos_aviso(
                ($recurso['module'] ? $recurso['module'].'/' : '').'pages/'.$recurso['id'].' ('.$recurso['language'].'): '
                .'o layout `'.$layoutId.'` emite `display` sob variante responsiva e a página não declara '
                .'tailwind_bundle — a concatenação de sidecars pode inverter desktop/mobile.'
            );
        }
    }

    // Findings F1/F3/F4c: o resumo aparece sempre; `--tailwind-strict` promove os avisos a erro de
    // build, para o CI travar assim que o inventário estiver limpo.
    $avisos = $GLOBALS['TAILWIND_RECURSOS_AVISOS'] ?? [];
    $stats['warnings'] = count($avisos);

    cliProgress('       Tailwind concluído: ' . $stats['compiled'] . ' compilados, ' . $stats['cached'] . ' em cache, ' . $stats['removed'] . ' removidos' . ($avisos ? ', ' . count($avisos) . ' aviso(s)' : '') . '.');

    if ($avisos && isset($args['tailwind-strict'])) {
        throw new RuntimeException('Tailwind: ' . count($avisos) . ' aviso(s) com --tailwind-strict:' . "\n - " . implode("\n - ", $avisos));
    }

    return $stats;
}
