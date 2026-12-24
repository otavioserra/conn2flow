<?php

declare(strict_types=1);

namespace Conn2Flow\Cli\Support;

use RuntimeException;
use Throwable;

/**
 * REQ-314 / BATCH-323 — decide PARA ONDE e POR QUAL CANAL o Core é sincronizado.
 *
 * Ordem do modo `auto`: SSH declarado -> Docker comprovadamente ativo -> API do Conn2Flow. O alvo vem de
 * `--target`/`--project`, de `devEnvironment.projectTarget` ou da configuração própria de `devEnvironment`
 * (id reservado `__core__`). Nada aqui abre conexão: o resultado é um plano, ou o motivo de não haver um.
 *
 * Só o alvo `local: true` é implícito. Produção e servidores remotos exigem o alvo escrito (`--target=ID`) e
 * `--confirmar-remoto` (REQ-437): um `projectTarget` esquecido em um site remoto não pode transformar
 * `manager:update-all` em deploy, nem com a confirmação. O próprio `devEnvironment` segue a mesma regra quando
 * publica por SSH ou API; em pasta ou Docker desta máquina ele dispensa a chave `local`.
 */
final class CoreTransportResolver
{
    public const CORE_TARGET = ProjectEnvironmentResolver::CORE_TARGET;
    public const TRANSPORTS = ['auto', 'ssh', 'docker', 'api'];
    public const DOCKER_CONTAINER = 'conn2flow-app';

    private string $rootPath;

    /** @var callable(): bool */
    private $dockerProbe;

    /** @param (callable(): bool)|null $dockerProbe Substituível nos testes. */
    public function __construct(string $rootPath, ?callable $dockerProbe = null)
    {
        $this->rootPath = rtrim($rootPath, '/\\');
        $this->dockerProbe = $dockerProbe ?? [self::class, 'dockerContainerRunning'];
    }

    /**
     * @return array{transport: string, target: ?string, explicit: bool, project: ?array<string, mixed>, reasons: list<string>}
     *         `transport` = ssh | docker | api | none.
     */
    public function resolve(?string $target = null, string $transport = 'auto', bool $confirmRemote = false): array
    {
        if (!in_array($transport, self::TRANSPORTS, true)) {
            throw new RuntimeException(
                "Transporte '{$transport}' inválido. Use --transport=" . implode('|', self::TRANSPORTS) . '.'
            );
        }

        $resolver = new ProjectEnvironmentResolver($this->rootPath);
        if ($target !== null) {
            if (preg_match('/^[a-zA-Z0-9_-]+$/', $target) !== 1) {
                throw new RuntimeException("Identificador de alvo inválido: '{$target}'.");
            }
            $project = $resolver->resolve($target);
            $plan = $this->plan($target, $project, $transport, true, []);
            if (!self::isLocal($target, $project, $plan['transport']) && !$confirmRemote) {
                throw new RuntimeException($target === self::CORE_TARGET ? self::coreRefusal($plan['transport']) :
                    "O alvo '{$target}' não está marcado como local=true, booleano ({$project['accessUrl']}). "
                    . 'Peça autorização ao operador e use --confirmar-remoto.'
                );
            }

            return $plan;
        }

        // REQ-437: confirmar sem dizer o alvo é recusado mesmo com um padrão local. Um `--taget=ID` digitado errado
        // chega aqui sem alvo e não pode terminar em outro destino.
        if ($confirmRemote) {
            throw new RuntimeException(
                '--confirmar-remoto exige o alvo escrito: use --target=ID --confirmar-remoto, com autorização do operador. '
                . 'O alvo padrão (devEnvironment) só vale para destino local, sem a flag. Nada foi executado.'
            );
        }

        $reasons = [];
        $environment = $this->environment($resolver->getEnvironmentJsonPath());
        $default = $environment['devEnvironment']['projectTarget'] ?? null;
        $candidates = array_values(array_unique(array_filter(
            [is_string($default) ? trim($default) : '', is_array($environment['devEnvironment'] ?? null) ? self::CORE_TARGET : ''],
            static fn (string $id): bool => $id !== ''
        )));
        if ($environment === []) {
            $reasons[] = 'dev-environment/data/environment.json ausente ou inválido';
        }

        foreach ($candidates as $id) {
            try {
                $project = $resolver->resolve($id);
            } catch (Throwable $e) {
                $reasons[] = $e->getMessage();
                continue;
            }
            $plan = $this->plan($id, $project, $transport, false, $reasons);
            if (!self::isLocal($id, $project, $plan['transport'])) {
                // O próprio devEnvironment é o último candidato: sem outro destino, recusa antes de compilar.
                if ($id === self::CORE_TARGET && in_array($plan['transport'], ['ssh', 'api'], true)) {
                    throw new RuntimeException(implode(' ', [self::coreRefusal($plan['transport']), ...$reasons]));
                }
                $reasons[] = ($id === self::CORE_TARGET ? 'devEnvironment' : "devEnvironment.projectTarget '{$id}'")
                    . " ignorado: não é local=true, booleano ({$project['accessUrl']}); servidor remoto exige "
                    . "--target={$id} --confirmar-remoto, com autorização do operador";
                continue;
            }
            if ($plan['transport'] !== 'none') {
                return $plan;
            }
            $reasons = $plan['reasons'];
        }

        return ['transport' => 'none', 'target' => null, 'explicit' => false, 'project' => null, 'reasons' => $reasons];
    }

    /**
     * @param array<string, mixed> $project
     * @param list<string> $reasons
     * @return array{transport: string, target: ?string, explicit: bool, project: ?array<string, mixed>, reasons: list<string>}
     */
    private function plan(string $id, array $project, string $transport, bool $explicit, array $reasons): array
    {
        $config = $project['config'];
        $label = $id === self::CORE_TARGET ? 'devEnvironment' : $id;
        // Por referência: a arrow function guardaria os motivos ainda vazios.
        $plan = static function (string $chosen) use ($id, $explicit, $project, &$reasons): array {
            return ['transport' => $chosen, 'target' => $id, 'explicit' => $explicit, 'project' => $project, 'reasons' => $reasons];
        };

        if ($transport === 'auto' || $transport === 'ssh') {
            if (self::hasSsh($config)) {
                return $plan('ssh');
            }
            $reasons[] = "{$label}: sem SSH (deploy_mode=\"ssh\" ou ssh_host + ssh_user + ssh_target_path)";
        }

        if ($transport === 'auto' || $transport === 'docker') {
            $dockerPath = trim((string)($config['dockerPath'] ?? ''));
            if ($dockerPath === '' && strtolower((string)($config['deploy_mode'] ?? '')) !== 'docker') {
                $reasons[] = "{$label}: Docker não configurado (dockerPath)";
            } elseif (!($this->dockerProbe)()) {
                $reasons[] = "{$label}: Docker configurado, mas o contêiner " . self::DOCKER_CONTAINER . ' não está ativo';
            } else {
                return $plan('docker');
            }
        }

        if ($transport === 'auto' || $transport === 'api') {
            $url = trim((string)($config['api_url'] ?? $config['url'] ?? $config['accessURL'] ?? ''));
            if ($url === '' || self::apiToken($config) === '') {
                $reasons[] = "{$label}: API não configurada (url + api.access_token)";
            } else {
                return $plan('api');
            }
        }

        return $plan('none');
    }

    /** @param array<string, mixed> $config */
    public static function hasSsh(array $config): bool
    {
        $mode = strtolower(trim((string)($config['deploy_mode'] ?? '')));
        if ($mode === 'ssh') {
            return true;
        }
        // Modo declarado é uma escolha; só a ausência dele é completada pelas chaves ssh_*.
        if ($mode !== '') {
            return false;
        }
        foreach (['ssh_host', 'ssh_user', 'ssh_target_path'] as $key) {
            if (!is_string($config[$key] ?? null) || trim($config[$key]) === '') {
                return false;
            }
        }

        return true;
    }

    /** @param array<string, mixed> $config */
    public static function apiToken(array $config): string
    {
        return ProjectApiClient::tokenFrom($config);
    }

    /** @param array<string, mixed> $project */
    private static function isLocal(string $id, array $project, string $transport): bool
    {
        // REQ-434: booleano estrito, como no ProjectDestinationGuard; texto "true" ou 1 não provam destino local.
        // REQ-437: sem a chave, o devEnvironment só é local quando fica nesta máquina (pasta ou Docker).
        return ($project['config']['local']
            ?? ($id === self::CORE_TARGET && !in_array($transport, ['ssh', 'api'], true))) === true;
    }

    private static function coreRefusal(string $transport): string
    {
        $canal = in_array($transport, ['ssh', 'api'], true) ? ' publica por ' . strtoupper($transport) . ' e' : '';

        return "O devEnvironment{$canal} não está marcado como local=true, booleano. Se o servidor é local, declare "
            . '"local": true em devEnvironment no environment.json; se é remoto, use --target=' . self::CORE_TARGET
            . ' --confirmar-remoto, com autorização do operador. Nada foi executado.';
    }

    /** Instalado e com o contêiner em execução. Binário ausente ou daemon parado valem como inativo. */
    public static function dockerContainerRunning(): bool
    {
        $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
        $process = @proc_open(
            ['docker', 'ps', '--filter', 'name=^/' . self::DOCKER_CONTAINER . '$', '--format', '{{.Names}}'],
            [0 => ['file', $null, 'r'], 1 => ['pipe', 'w'], 2 => ['file', $null, 'w']],
            $pipes
        );
        if (!is_resource($process)) {
            return false;
        }
        $names = (string)stream_get_contents($pipes[1]);
        fclose($pipes[1]);

        return proc_close($process) === 0
            && in_array(self::DOCKER_CONTAINER, preg_split('/\R/', trim($names)) ?: [], true);
    }

    /** @return array<string, mixed> */
    private function environment(string $path): array
    {
        $decoded = is_file($path) ? json_decode((string)file_get_contents($path), true) : null;

        return is_array($decoded) ? $decoded : [];
    }
}
