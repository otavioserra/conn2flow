<?php

declare(strict_types=1);

namespace Conn2Flow\Cli\Support;

use Conn2Flow\Cli\Contracts\InputInterface;
use Conn2Flow\Cli\Contracts\OutputInterface;
use Throwable;

/**
 * REQ-423/REQ-434 — recusa de destino SSH não local em `project:update-all` e nas etapas avulsas `project:sync-core`,
 * `project:sync-files`, `project:sync-db` e `project:sync-hooks`.
 *
 * Mesmo contrato do CoreTransportResolver (REQ-314): sem `--confirmar-remoto`, só `local: true` é aceito.
 * Aqui o booleano é estrito: texto "true", 1 ou ausência da chave não provam que o destino é local.
 * A classe só lê o environment.json; deve ser chamada antes de qualquer trava, manutenção ou script.
 */
final class ProjectDestinationGuard
{
    /**
     * @return bool|null null = recusado (o motivo já foi escrito em $output; o comando termina com 1);
     *                   true = VM por SSH com `local: true`; false = destino não SSH, ou aceito pela flag.
     */
    public static function authorize(string $rootPath, string $project, InputInterface $input, OutputInterface $output): ?bool
    {
        // No Windows o escapeshellarg troca `!`, `%` e aspas por espaço: o script receberia o id de OUTRO
        // projeto. Por isso a flag não dispensa esta recusa (mesma regra do CoreTransportResolver).
        if (preg_match('/^[a-zA-Z0-9_-]+$/D', $project) !== 1) {
            $output->error("Identificador de alvo inválido: '{$project}'.");
            return null;
        }

        $confirmado = $input->hasOption('confirmar-remoto');
        try {
            $resolved = (new ProjectEnvironmentResolver($rootPath))->resolve($project);
        } catch (Throwable $e) {
            if ($confirmado) {
                // Com a flag, cada etapa continua responsável por reportar a configuração inválida.
                return false;
            }
            // O script de cópia lê o environment.json por conta própria (jq) e pode aceitar um destino SSH
            // que o resolvedor recusa, como um projeto sem `path`. Sem saber o destino, nada roda.
            $output->error($e->getMessage());
            $output->error("Não foi possível comprovar que o destino de '{$project}' é local; nada foi executado. "
                . 'Corrija o environment.json ou, com autorização do operador, use --confirmar-remoto.');
            return null;
        }

        if ($resolved['deployMode'] !== 'ssh') {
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
            . 'Peça autorização ao operador e use --confirmar-remoto.');

        return null;
    }
}
