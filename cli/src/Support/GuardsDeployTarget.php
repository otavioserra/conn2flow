<?php

declare(strict_types=1);

namespace Conn2Flow\Cli\Support;

use Conn2Flow\Cli\Contracts\InputInterface;
use Conn2Flow\Cli\Contracts\OutputInterface;
use Throwable;

/**
 * Trava de deploy por destino (req-197) e tela de manutenção (req-210), comuns aos pipelines de projeto
 * e do Core (REQ-314): os dois alcançam o mesmo ambiente e precisam enxergar a mesma trava.
 */
trait GuardsDeployTarget
{
    /**
     * Liga ou desliga a manutenção no Gestor de destino (`temp/maintenance.json`).
     *
     * Não é fatal: sem conseguir ligar, o pipeline segue como antes, só que sem a tela. A validade do
     * arquivo (30 min) cobre o pipeline que morre antes de desligar.
     */
    private function maintenance(string $project, bool $on, OutputInterface $output): bool
    {
        try {
            $resolved = (new ProjectEnvironmentResolver($this->rootPath))->resolve($project);
        } catch (Throwable) {
            return false;
        }

        $agora = time();
        $json = (string)json_encode(['owner' => 'pipeline', 'detail' => $this->getName() . ' ' . $project, 'started_at' => $agora, 'expires_at' => $agora + 1800]);

        if (is_array($resolved['ssh'] ?? null)) {
            try {
                $transport = new SshRemoteTransport($resolved['ssh'], is_array($resolved['config'] ?? null) ? $resolved['config'] : []);
            } catch (Throwable) {
                return false;
            }
            // O conteúdo vai em base64: no Windows o `escapeshellarg` do PHP troca aspas e `%` por
            // espaço, e o JSON chegava ilegível ao destino (a manutenção era ignorada).
            $shell = $on
                ? 'mkdir -p temp && echo ' . base64_encode($json) . ' | base64 -d > temp/maintenance.json'
                : 'rm -f temp/maintenance.json';
            $code = $this->runShell($transport->buildRemoteCommand(['sh', '-c', $shell], $transport->remotePath()), $output);
            $ok = $code === 0;
        } else {
            require_once $this->rootPath . '/gestor/bibliotecas/manutencao.php';
            $base = (string)$resolved['gestorPath'];
            $ok = $on ? manutencao_ligar($base, ['owner' => 'pipeline', 'detail' => $this->getName() . ' ' . $project], 1800) : manutencao_desligar($base);
        }

        if ($on) {
            $ok ? $output->info('Manutenção ligada no destino: o site mostra a tela de atualização até o fim do pipeline.')
                : $output->warning('Não foi possível ligar a manutenção no destino; o pipeline segue sem a tela de atualização.');
        } elseif (!$ok) {
            $output->warning('Não foi possível desligar a manutenção no destino. Ela vence sozinha em até 30 minutos; para desligar já, apague temp/maintenance.json no Gestor.');
        } else {
            $output->info('Manutenção desligada no destino.');
        }

        return $ok;
    }

    /**
     * @return array{file: string, token: string}|null
     */
    private function acquireLock(string $project, InputInterface $input, OutputInterface $output): ?array
    {
        require_once $this->rootPath . '/gestor/bibliotecas/deploy-lock.php';
        // A trava é do DESTINO, não do id: ids diferentes podem apontar para o mesmo ambiente (o mesmo
        // Lab por SSH ou a mesma pasta local), e é o ambiente que não aguenta dois deploys juntos.
        $target = $project;
        try {
            $resolved = (new ProjectEnvironmentResolver($this->rootPath))->resolve($project);
            $ssh = $resolved['ssh'] ?? null;
            $target = is_array($ssh)
                ? 'ssh:' . $ssh['user'] . '@' . $ssh['host'] . ':' . $ssh['port'] . $ssh['path']
                : 'local:' . strtolower(str_replace('\\', '/', (string)($resolved['gestorPath'] ?? $project)));
        } catch (Throwable) {
            // Sem configuração resolvível, a trava fica pelo id (as etapas reportam o erro real).
        }
        // Pasta comum a todos os clones e worktrees do core (irmã do repositório, a mesma no Windows e
        // no WSL): cada worktree tem o seu `dev-environment/data/`, e as travas precisam se enxergar.
        $dir = getenv('C2F_LOCK_DIR') ?: dirname($this->rootPath) . '/.c2f-deploy-locks';
        $file = rtrim($dir, '/\\') . '/deploy-' . substr(sha1($target), 0, 16) . '.lock';
        $owner = ['owner' => 'pipeline', 'detail' => $this->getName() . ' ' . $project . ' -> ' . $target];
        $waitMinutes = $input->hasOption('no-wait') ? 0 : max(0, (int)$input->getOption('lock-wait', 30));
        $deadline = time() + $waitMinutes * 60;
        $lastNotice = 0;

        while (true) {
            $result = deploy_lock_acquire($file, $owner, 3 * 3600);
            if ($result['ok']) {
                if (!empty($result['stale'])) {
                    $output->warning('Trava vencida assumida: ' . deploy_lock_describe($result['stale']));
                }
                return ['file' => $file, 'token' => $result['token']];
            }
            $holder = deploy_lock_describe($result['holder'] ?? null);
            if (time() >= $deadline) {
                $output->error("Outro pipeline deste projeto está em execução: {$holder}. "
                    . ($waitMinutes > 0 ? "Esperei {$waitMinutes} min. " : '')
                    . 'Tente de novo quando ele terminar.');
                return null;
            }
            if (time() - $lastNotice >= 60) {
                $output->info("Aguardando a trava do projeto ({$holder})...");
                $lastNotice = time();
            }
            sleep(15);
        }
    }
}
