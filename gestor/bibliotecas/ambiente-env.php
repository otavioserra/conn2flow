<?php
/**
 * Escritor único do `.env` da instalação para os módulos do painel (REQ-378).
 *
 * Todo valor que chega de uma tela passa por aqui. Um escape próprio em cada módulo já deixou `${EMAIL_PASS}`
 * entrar cru: o Dotenv o trocava pela senha na leitura seguinte e a tela a exibia.
 */

/**
 * REQ-376: chaves que decidem quem administra a instalação. Nenhuma tela, API ou gravação comum do `.env` as muda: só a CLI
 * no servidor, por `autoridade_modo_gravar()` e `autoridade_vinculo_conceder()`, e o instalador, que cria o arquivo.
 */
const AMBIENTE_ENV_RESERVADAS = ['ADMIN_AUTORIZACAO_MODO', 'ADMIN_AUTORIZACAO_CONTAS', 'INSTALACAO_ID'];

/** Valor escrito de modo que o Dotenv o devolva igual: aspas, `\` e `$` escapados, sem interpolação. */
function ambiente_env_formatar($value){
    if (preg_match('/[\s\'"\\\\#$]/', $value)) {
        return '"' . addcslashes($value, "\\\x22\x24\n\r\t\v\f") . '"';
    }

    return $value;
}

/** Troca ou acrescenta as chaves de `$data`; o restante do arquivo sai byte a byte igual. */
function ambiente_env_mesclar(string $content, array $data): string
{
    $bom = str_starts_with($content, "\xEF\xBB\xBF") ? substr($content, 0, 3) : '';
    $parts = preg_split('/(\r\n|\n|\r)/', substr($content, strlen($bom)), -1, PREG_SPLIT_DELIM_CAPTURE);
    $pending = $data;
    $updated = $bom;
    $offset = 0;
    foreach (\Dotenv\Parser\Lines::process(array_filter($parts, static fn($i) => $i % 2 === 0, ARRAY_FILTER_USE_KEY)) as $entry) {
        $entryLines = explode("\n", $entry);
        while ($parts[$offset] !== $entryLines[0]) {
            $updated .= $parts[$offset] . $parts[$offset + 1];
            $offset += 2;
        }

        $length = count($entryLines) * 2 - 1;
        $original = implode('', array_slice($parts, $offset, $length));
        $offset += $length;

        // An entry can span several physical lines. Keep unrelated entries byte-for-byte.
        if (preg_match(<<<'PATTERN'
~\A(\h*(?:export\h+)?(["']?)(\w+)\2\h*=\h*)(?:"(?:[^"\\]|\\.)*"|'[^']*'|[^\r\n#]*?)(\h*(?:\#.*)?)\z~sD
PATTERN
            , $original, $match) && array_key_exists($match[3], $data)) {
            $original = $match[1] . ambiente_env_formatar($data[$match[3]]) . $match[4];
            unset($pending[$match[3]]);
        }
        $updated .= $original . ($parts[$offset] ?? '');
        $offset++;
    }
    $updated .= implode('', array_slice($parts, $offset));

    $eol = $parts[1] ?? PHP_EOL;
    foreach ($pending as $name => $value) {
        if ($updated !== $bom && !preg_match('/[\r\n]\z/', $updated)) {
            $updated .= $eol;
        }
        $updated .= $name . '=' . ambiente_env_formatar($value) . $eol;
    }

    return $updated;
}

/** Valores de um conteúdo de `.env`, sem tocar em `$_ENV`. Conteúdo inválido lança `InvalidFileException`. */
function ambiente_env_valores(string $content): array
{
    return \Dotenv\Dotenv::parse(str_starts_with($content, "\xEF\xBB\xBF") ? substr($content, 3) : $content);
}

/**
 * Troca o conteúdo de um `.env` com trava, temporário na mesma pasta, dono e permissões mantidos e `rename`.
 *
 * Todo escritor do `.env` passa por aqui: o painel e o atualizador (REQ-412). Não depende do Dotenv nem de `$_GESTOR`.
 *
 * @param callable $novo `fn(string $conteudo): ?string`, chamada com o arquivo travado. `null` não grava nada.
 * @return bool `false` sem tocar o arquivo quando algo falha ou quando `$novo` desiste.
 */
function ambiente_env_transformar(string $envPath, callable $novo): bool
{
    global $_GESTOR;

    if (!is_file($envPath)) return false;

    // Use a separate lock so concurrent saves still share it after the atomic rename.
    $criada = !file_exists($envPath . '.lock');
    $lock = @fopen($envPath . '.lock', 'c');
    if ($lock === false) return false;
    // Criada pelo atualizador como root, a trava ficaria fora do alcance do servidor web e o painel não salvaria mais.
    if ($criada) ambiente_env_copiar_dono($envPath, $envPath . '.lock');
    // `.env` que é link simbólico continua link: a troca acontece no arquivo de destino. A trava fica no caminho que os leitores usam.
    $arquivo = realpath($envPath) ?: $envPath;
    $temporary = null;
    try {
        if (!flock($lock, LOCK_EX)) return false;
        clearstatcache(true, $arquivo);
        $content = @file_get_contents($arquivo);
        $mode = @fileperms($arquivo);
        if ($content === false || $mode === false) return false;
        $updated = $novo($content);
        if (!is_string($updated)) return false;
        if ($content === $updated) return true;

        $temporary = @tempnam(dirname($arquivo), '.env-');
        unset($_GESTOR['ambiente-env-interpola']);
        if ($temporary === false || realpath(dirname($temporary)) !== realpath(dirname($arquivo))
            || @file_put_contents($temporary, $updated) !== strlen($updated)) return false;
        ambiente_env_copiar_dono($arquivo, $temporary);
        return @chmod($temporary, $mode & 0777) && @rename($temporary, $arquivo);
    } finally {
        if (is_string($temporary) && is_file($temporary)) unlink($temporary);
        // Um processo filho pode ter herdado o descritor: só fechar não soltaria a trava.
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

/** Dono e grupo de um arquivo em outro. Só o root consegue trocar o dono; para os demais, fica como está. */
function ambiente_env_copiar_dono(string $de, string $para): void
{
    $dono = @fileowner($de);
    $grupo = @filegroup($de);
    if ($dono !== false && $dono !== @fileowner($para)) @chown($para, $dono);
    if ($grupo !== false && $grupo !== @filegroup($para)) @chgrp($para, $grupo);
}

/**
 * Grava as chaves no `.env` da instalação, por `ambiente_env_transformar()`.
 *
 * @param callable|null $sobTrava `fn(array $envAtual): ?array` (REQ-404), chamada com o arquivo travado e os valores em
 *                                disco. Devolve as chaves a gravar no lugar de `$data`, ou `null` para não gravar nada.
 * @param bool $reservadas Aceita `AMBIENTE_ENV_RESERVADAS`, e só na linha de comando. Fora disso, um pedido que traga uma delas
 *                         não grava nada.
 * @return bool `false` sem tocar o arquivo quando algo falha.
 */
function ambiente_env_gravar(array $data, ?callable $sobTrava = null, bool $reservadas = false): bool
{
    if ((function_exists('demo_ativo') && demo_ativo())) return false;
    global $_GESTOR;

    try {
        return ambiente_env_transformar($_GESTOR['AUTH_PATH_SERVER'] . '.env', static function (string $content) use ($data, $sobTrava, $reservadas): ?string {
            if ($sobTrava !== null) {
                $data = $sobTrava(ambiente_env_valores($content));
                if (!is_array($data)) return null;
            }
            if (!($reservadas && PHP_SAPI === 'cli') && array_intersect(array_keys($data), AMBIENTE_ENV_RESERVADAS)) {
                error_log('AMBIENTE: gravação recusada; o pedido trazia uma chave reservada à administração pela linha de comando.');
                return null;
            }
            $updated = ambiente_env_mesclar($content, $data);
            if ($content !== $updated) (new \Dotenv\Parser\Parser())->parse(str_starts_with($updated, "\xEF\xBB\xBF") ? substr($updated, 3) : $updated);

            return $updated;
        });
    } catch (\Dotenv\Exception\InvalidFileException | TypeError $e) {
        return false;
    }
}

/** E-mail que pode ir para o `.env`. O filtro do PHP aceita `$`, `{` e `}`, que nenhum endereço de uso real tem. */
function ambiente_env_email_valido(string $email): bool
{
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false && strpbrk($email, '${}') === false;
}

/**
 * O valor gravado desta chave traz outra variável do `.env` (`${CHAVE}`)?
 *
 * Quem a lê já resolvida pode estar com um segredo na mão: não exibir nem usar. Arquivo ilegível conta como sim;
 * ausente, como não. Lê o arquivo uma vez por requisição, até a próxima gravação.
 */
function ambiente_env_interpola(string $chave): bool
{
    global $_GESTOR;

    $pasta = (string)($_GESTOR['AUTH_PATH_SERVER'] ?? '');
    $arquivo = $pasta . '.env';
    if ($pasta === '' || !file_exists($arquivo)) return false;
    if (!isset($_GESTOR['ambiente-env-interpola'][$arquivo])) {
        $chaves = null;
        try {
            $conteudo = is_file($arquivo) ? @file_get_contents($arquivo) : false;
            if ($conteudo !== false) {
                $chaves = [];
                foreach ((new \Dotenv\Parser\Parser())->parse(preg_replace('/^\xEF\xBB\xBF/', '', $conteudo)) as $entrada) {
                    if ($entrada->getValue()->isDefined() && $entrada->getValue()->get()->getVars() !== []) $chaves[$entrada->getName()] = true;
                }
            }
        } catch (\Dotenv\Exception\InvalidFileException $e) {
            $chaves = null;
        }
        $_GESTOR['ambiente-env-interpola'][$arquivo] = $chaves ?? 'ilegivel';
    }
    $chaves = $_GESTOR['ambiente-env-interpola'][$arquivo];

    return $chaves === 'ilegivel' || isset($chaves[$chave]);
}

/**
 * Leitura do `.env` em disco agora, sem o valor guardado da requisição (REQ-407). Um processo demorado, como o da fila
 * de e-mail, usa esta: o arquivo pode ter mudado depois que ele começou.
 *
 * @return array{valores:array<string,?string>,interpoladas:string[]}|null|false `null` sem arquivo; `false` ilegível.
 */
function ambiente_env_disco(): array|null|false
{
    global $_GESTOR;

    $pasta = (string)($_GESTOR['AUTH_PATH_SERVER'] ?? '');
    if ($pasta === '' || !file_exists($pasta . '.env')) return null;
    $conteudo = is_file($pasta . '.env') ? @file_get_contents($pasta . '.env') : false;
    if ($conteudo === false) return false;
    try {
        $interpoladas = [];
        foreach ((new \Dotenv\Parser\Parser())->parse(preg_replace('/^\xEF\xBB\xBF/', '', $conteudo)) as $entrada) {
            if ($entrada->getValue()->isDefined() && $entrada->getValue()->get()->getVars() !== []) $interpoladas[] = $entrada->getName();
        }

        return ['valores' => ambiente_env_valores($conteudo), 'interpoladas' => $interpoladas];
    } catch (\Dotenv\Exception\InvalidFileException $e) {
        return false;
    }
}

/**
 * Executa `$corpo` sem que o `.env` mude no meio: leitor da mesma trava de `ambiente_env_gravar()`.
 *
 * A espera é curta e o corpo roda mesmo sem a trava, porque quem chama já pode ter linhas do banco presas e a gravação
 * também usa o banco. O arquivo da trava nunca é criado aqui: criado pela rotina agendada, poderia ficar fora do alcance
 * do servidor web e impedir o painel de salvar.
 */
function ambiente_env_estavel(callable $corpo, float $espera = 2.0): mixed
{
    global $_GESTOR;

    $arquivo = (string)($_GESTOR['AUTH_PATH_SERVER'] ?? '') . '.env.lock';
    $trava = $arquivo !== '.env.lock' && is_file($arquivo) ? @fopen($arquivo, 'r') : false;
    if ($trava !== false) {
        $limite = microtime(true) + $espera;
        while (!flock($trava, LOCK_SH | LOCK_NB) && microtime(true) < $limite) usleep(20000);
    }
    try {
        return $corpo();
    } finally {
        if ($trava !== false) {
            flock($trava, LOCK_UN);
            fclose($trava);
        }
    }
}
