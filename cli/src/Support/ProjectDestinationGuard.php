<?php

declare(strict_types=1);

namespace Conn2Flow\Cli\Support;

use Conn2Flow\Cli\Contracts\InputInterface;
use Conn2Flow\Cli\Contracts\OutputInterface;
use Throwable;

/**
 * REQ-423/REQ-434 — recusa de destino SSH não local em `project:update-all` e nas etapas avulsas `project:sync-core`,
 * `project:sync-files`, `project:sync-db` e `project:sync-hooks`.
 * REQ-437 — `project:deploy` e `project:update-system` publicam pela API (HTTPS): ali todo projeto sem `local: true`
 * é remoto, qualquer que seja o `deploy_mode`. A mesma regra vale para `auth:cookie`, que cria sessão de administrador no
 * destino, e para `update:core`, `update:rollback` e `update:resolve`.
 *
 * Mesmo contrato do CoreTransportResolver (REQ-314): sem `--confirmar-remoto`, só `local: true` é aceito.
 * Aqui o booleano é estrito: texto "true", 1 ou ausência da chave não provam que o destino é local.
 * A classe só lê o environment.json; deve ser chamada antes de qualquer trava, manutenção ou script.
 */
final class ProjectDestinationGuard
{
    /**
     * A flag vale só sem valor e com dois traços: `--confirmar-remoto=nao`, `=false`, `=` ou `-confirmar-remoto` (que
     * o parse guarda com o mesmo nome) não confirmam. Única leitura da confirmação
     * nos comandos que alcançam servidor (os `admin:*` recusam a flag com valor em BaseAdminCommand::flag()).
     */
    public static function confirmed(InputInterface $input): bool
    {
        return $input->getOption('confirmar-remoto') === true
            && in_array('--confirmar-remoto', array_slice($input->getRawArgv(), 1), true);
    }

    /**
     * Destino escrito de forma ambígua: `--project=a --project=b` (o parse guarda só o último), `--target` junto de
     * `--project` (cada comando prefere um) ou opção sem valor, que cairia no destino padrão. Nada disso é adivinhado.
     *
     * @return string|null motivo da recusa; null = sem ambiguidade
     */
    public static function ambiguity(InputInterface $input): ?string
    {
        $seen = [];
        foreach (array_slice($input->getRawArgv(), 1) as $token) {
            if (preg_match('/^-(project|target|confirmar-remoto)(?:=|$)/D', $token, $m) === 1) {
                return "Use dois traços: --{$m[1]}. Nada foi executado.";
            }
            if (preg_match('/^--(project|target|confirmar-remoto)(?:=|$)/D', $token, $m) !== 1) {
                continue;
            }
            if (isset($seen[$m[1]])) {
                return "Opção repetida: --{$m[1]}. Informe uma vez só. Nada foi executado.";
            }
            $seen[$m[1]] = true;
        }
        if (isset($seen['project'], $seen['target'])) {
            return 'Use --target ou --project, não os dois. Nada foi executado.';
        }
        foreach (['project', 'target'] as $name) {
            if (isset($seen[$name]) && in_array($input->getOption($name), [true, ''], true)) {
                return "A opção --{$name} precisa de valor, com \"=\": --{$name}=ID. Nada foi executado.";
            }
        }

        return null;
    }

    /**
     * Comandos que publicam pela API: resolve o projeto (pedido ou `devEnvironment.projectTarget`) e aplica a recusa.
     * O id devolvido deve ir explícito ao script, para o destino autorizado e o publicado serem o mesmo.
     *
     * Remoto exige o ID escrito no comando E a flag; o projeto padrão só é aceito se for local. Opção desconhecida e
     * argumento a mais também são recusados: `--projeto=ID` ou `-ID` cairiam no projeto padrão.
     *
     * @param list<string> $options opções do comando além de `project` e `confirmar-remoto`
     * @param int $arguments argumentos soltos que o comando aceita, contando o projeto
     * @return string|null id autorizado; null = recusado (o motivo já foi escrito em $output; o comando termina com 1)
     */
    public static function authorizeApi(
        string $rootPath,
        InputInterface $input,
        OutputInterface $output,
        array $options = [],
        int $arguments = 1
    ): ?string {
        if (!self::syntax($input, $output, $options, $arguments)) {
            return null;
        }

        $project = $input->getOption('project') ?? $input->getArgument(0);
        if ($project === '') {
            $output->error('Informe o projeto: --project=ID ou o ID como argumento. Nada foi executado.');
            return null;
        }
        if ($project === null) {
            try {
                $project = (new ProjectEnvironmentResolver($rootPath))->defaultProjectId();
            } catch (Throwable $e) {
                $output->error($e->getMessage());
                return null;
            }
            if ($project === null) {
                $output->error('Nenhum projeto informado e devEnvironment.projectTarget está vazio no environment.json. '
                    . 'Informe o ID do projeto.');
                return null;
            }

            return self::localDefault($rootPath, $project, $output) ? $project : null;
        }

        return self::authorize($rootPath, $project, $input, $output, true) === null ? null : $project;
    }

    /**
     * Só a forma do comando, sem olhar o destino: opção desconhecida, argumento a mais e destino ambíguo são recusados.
     *
     * @param list<string> $options opções do comando além de `project` e `confirmar-remoto`
     * @param int $arguments argumentos soltos aceitos, contando o projeto; `--project` ocupa o lugar de um
     */
    public static function syntax(InputInterface $input, OutputInterface $output, array $options, int $arguments = 1): bool
    {
        $known = ['project', 'confirmar-remoto', ...$options];
        foreach (array_slice($input->getRawArgv(), 1) as $token) {
            $name = explode('=', ltrim($token, '-'), 2)[0];
            $long = str_starts_with($token, '--');
            if (str_starts_with($token, '-') && !($long ? in_array($name, [...$known, 'verbose'], true) : $token === '-v')) {
                $output->error('Opção desconhecida: ' . ($long ? '--' : '-') . $name . '. Aceitas: --' . implode(', --', $known)
                    . '. Nada foi executado.');
                return false;
            }
        }
        if (count($input->getArguments()) > max(0, $arguments - ($input->hasOption('project') ? 1 : 0))) {
            $output->error($arguments === 0
                ? 'Argumento a mais: escreva o projeto como --project=ID e os valores das opções com "=". Nada foi executado.'
                : 'Argumento a mais: informe um só projeto, por --project=ID ou como argumento, e os valores das '
                    . 'opções com "=". Nada foi executado.');
            return false;
        }

        // Inclui `--project=` e `--project ID`, que não podem virar deploy do projeto padrão.
        if (($motivo = self::ambiguity($input)) !== null) {
            $output->error($motivo);
            return false;
        }

        return true;
    }

    /** O projeto padrão só serve para destino local; a flag não muda isso. */
    private static function localDefault(string $rootPath, string $project, OutputInterface $output): bool
    {
        if (preg_match('/^[a-zA-Z0-9_-]+$/D', $project) !== 1) {
            $output->error("Identificador de alvo inválido em devEnvironment.projectTarget: '{$project}'.");
            return false;
        }
        try {
            $resolved = (new ProjectEnvironmentResolver($rootPath))->resolve($project);
        } catch (Throwable $e) {
            $output->error($e->getMessage());
            $output->error('Não foi possível comprovar que o projeto padrão é local; nada foi executado.');
            return false;
        }
        if (($resolved['config']['local'] ?? null) === true) {
            return true;
        }
        $output->error("O projeto padrão '{$project}' (devEnvironment.projectTarget) não está marcado como local=true "
            . "({$resolved['accessUrl']}) e não é publicado sem o ID escrito, nem com --confirmar-remoto. Use o comando ou a "
            . 'tarefa com ID. Destino remoto exige também --confirmar-remoto no comando, com autorização do operador.');

        return false;
    }

    /**
     * @param bool $viaApi o comando publica por HTTPS: `deploy_mode` não prova que o destino é local
     * @return bool|null null = recusado (o motivo já foi escrito em $output; o comando termina com 1);
     *                   true = destino com `local: true` (por SSH, ou pela API); false = destino não SSH, ou aceito pela flag.
     */
    public static function authorize(
        string $rootPath,
        string $project,
        InputInterface $input,
        OutputInterface $output,
        bool $viaApi = false
    ): ?bool {
        if (($motivo = self::ambiguity($input)) !== null) {
            $output->error($motivo);
            return null;
        }
        // No Windows o escapeshellarg troca `!`, `%` e aspas por espaço: o script receberia o id de OUTRO
        // projeto. Por isso a flag não dispensa esta recusa (mesma regra do CoreTransportResolver).
        if (preg_match('/^[a-zA-Z0-9_-]+$/D', $project) !== 1) {
            $output->error("Identificador de alvo inválido: '{$project}'.");
            return null;
        }

        $confirmado = self::confirmed($input);
        try {
            $resolved = (new ProjectEnvironmentResolver($rootPath))->resolve($project);
        } catch (Throwable $e) {
            // O script de cópia lê o environment.json por conta própria (jq) e pode aceitar um destino SSH que o resolvedor
            // recusa, como um projeto sem `path`. Sem saber o destino nada roda, nem com a flag: ninguém confirma o que não existe.
            $output->error($e->getMessage());
            $output->error("Não foi possível determinar o destino de '{$project}'; nada foi executado. Corrija o ID ou o "
                . 'environment.json; --confirmar-remoto não dispensa isso.');
            return null;
        }

        if (!$viaApi && $resolved['deployMode'] !== 'ssh') {
            return false;
        }
        $local = $resolved['config']['local'] ?? null;
        if ($local === true) {
            return true;
        }
        if ($confirmado) {
            return false;
        }

        $output->error("O alvo '{$project}' não está marcado como local=true ({$resolved['accessUrl']}). "
            . ($local !== null && $local !== false ? 'Só o booleano true vale em "local"; texto ou número não. ' : '')
            . ($input->hasOption('confirmar-remoto') ? '--confirmar-remoto não recebe valor. ' : '')
            . 'Peça autorização ao operador e use --confirmar-remoto.');

        return null;
    }
}
