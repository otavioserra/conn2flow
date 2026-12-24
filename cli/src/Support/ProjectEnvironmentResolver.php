<?php

declare(strict_types=1);

namespace Conn2Flow\Cli\Support;

use RuntimeException;

final class ProjectEnvironmentResolver
{
    /** Id reservado: o próprio devEnvironment como alvo (req-314). */
    public const CORE_TARGET = '__core__';

    private string $rootPath;

    /** @var array<string, mixed>|null */
    private ?array $environment = null;

    public function __construct(string $rootPath)
    {
        $this->rootPath = rtrim($rootPath, '/\\');
    }

    public function getEnvironmentJsonPath(): string
    {
        return $this->rootPath
            . DIRECTORY_SEPARATOR . 'dev-environment'
            . DIRECTORY_SEPARATOR . 'data'
            . DIRECTORY_SEPARATOR . 'environment.json';
    }

    /** Projeto usado quando nenhum é informado (`devEnvironment.projectTarget`); null quando não há um. */
    public function defaultProjectId(): ?string
    {
        $core = $this->loadEnvironment()['devEnvironment'] ?? null;

        return is_array($core) ? $this->stringValue($core['projectTarget'] ?? null) : null;
    }

    /**
     * @return array{
     *   id: string,
     *   gestorPath: string,
     *   dockerPath: ?string,
     *   envFile: string,
     *   host: string,
     *   accessUrl: string,
     *   deployMode: string,
     *   ssh: ?array{user: string, host: string, port: int, path: string, runAs: ?string, sudo: bool, publicPath: ?string},
     *   config: array<string, mixed>
     * }
     */
    public function resolve(string $projectId): array
    {
        $environment = $this->loadEnvironment();
        $projects = $environment['devProjects'] ?? null;

        // REQ-314: o próprio devEnvironment como alvo do pipeline do Core. `source` é a autoria.
        if ($projectId === self::CORE_TARGET && is_array($environment['devEnvironment'] ?? null)) {
            $core = $environment['devEnvironment'];
            $core['path'] ??= $core['source'] ?? $this->rootPath . DIRECTORY_SEPARATOR . 'gestor';
            $core['url'] ??= $core['accessURL'] ?? null;
            $projects = [$projectId => $core];
        }

        if (!is_array($projects) || !isset($projects[$projectId]) || !is_array($projects[$projectId])) {
            throw new RuntimeException("Project '{$projectId}' not found in environment.json (devProjects).");
        }

        /** @var array<string, mixed> $project */
        $project = $projects[$projectId];
        $configuredPath = $this->firstConfiguredString($project, ['path_tests', 'target', 'path']);
        if ($configuredPath === null) {
            throw new RuntimeException(
                "Project '{$projectId}' has no path_tests, target, or path configured in environment.json."
            );
        }

        // `deploy_mode: "ssh"` (req-034) diz que o Gestor publicado vive numa VM. O caminho acima
        // continua sendo o do repositório de autoria — é dele que o compilador lê —, mas quem
        // precisa do Gestor EM EXECUÇÃO (`.env`, banco, CSS derivado) tem de saber que ele não
        // está no disco local. Sem esta distinção, o comando abre um caminho válido, não acha o
        // `.env` e reporta "arquivo ausente" quando a causa real é o transporte.
        $deployMode = strtolower($this->stringValue($project['deploy_mode'] ?? null) ?? 'local');
        // REQ-314: transporte já escolhido pelo pipeline do Core para esta execução.
        $escolhido = getenv('C2F_PROJECT_TRANSPORT');
        if ($escolhido === 'ssh' || $escolhido === 'docker') {
            $deployMode = $escolhido;
        }

        $gestorPath = $this->normalizeHostPath($configuredPath);
        if (!is_file($gestorPath . DIRECTORY_SEPARATOR . 'config.php')) {
            $nestedGestorPath = $gestorPath . DIRECTORY_SEPARATOR . 'gestor';
            if (is_file($nestedGestorPath . DIRECTORY_SEPARATOR . 'config.php')) {
                $gestorPath = $nestedGestorPath;
            }
        }

        $accessUrl = $this->stringValue($project['url'] ?? null) ?? 'http://localhost/';
        $host = parse_url($accessUrl, PHP_URL_HOST);
        if (!is_string($host) || $host === '') {
            $host = 'localhost';
        }

        return [
            'id' => $projectId,
            'gestorPath' => $gestorPath,
            'dockerPath' => $this->resolveDockerPath($project, $gestorPath),
            'envFile' => $this->resolveEnvFile($gestorPath, $host),
            'host' => $host,
            'accessUrl' => $accessUrl,
            'deployMode' => $deployMode,
            'ssh' => $deployMode === 'ssh' ? $this->resolveSshTarget($project, $projectId) : null,
            'config' => $project,
        ];
    }

    /**
     * @param array<string, mixed> $project
     * @return array{user: string, host: string, port: int, path: string, runAs: ?string, sudo: bool, publicPath: ?string}
     */
    private function resolveSshTarget(array $project, string $projectId): array
    {
        $user = $this->stringValue($project['ssh_user'] ?? null);
        $host = $this->stringValue($project['ssh_host'] ?? null);
        $path = $this->stringValue($project['ssh_target_path'] ?? null);

        if ($user === null || $host === null || $path === null) {
            throw new RuntimeException(
                "Project '{$projectId}' declares deploy_mode \"ssh\" but is missing ssh_user, "
                . 'ssh_host or ssh_target_path in environment.json.'
            );
        }

        $port = (int)($project['ssh_port'] ?? 22);

        return [
            'user' => $user,
            'host' => $host,
            'port' => $port > 0 ? $port : 22,
            'path' => rtrim($path, '/'),
            'runAs' => $this->stringValue($project['ssh_run_as'] ?? null),
            'sudo' => filter_var($project['ssh_sudo'] ?? false, FILTER_VALIDATE_BOOLEAN),
            // req-050: docroot da VM. Sem ele o `assets:publish` não tem para onde publicar o
            // `dist/` do projeto e cai no DocumentRoot do CORE — que serve outro site.
            'publicPath' => $this->trimTrailingSlash($this->stringValue($project['ssh_public_path'] ?? null)),
        ];
    }

    private function trimTrailingSlash(?string $path): ?string
    {
        if ($path === null) {
            return null;
        }

        $normalized = rtrim(str_replace('\\', '/', $path), '/');

        return $normalized === '' ? null : $normalized;
    }

    /** @return array<string, mixed> */
    private function loadEnvironment(): array
    {
        if ($this->environment !== null) {
            return $this->environment;
        }

        $path = $this->getEnvironmentJsonPath();
        if (!is_file($path)) {
            throw new RuntimeException("environment.json not found at: {$path}");
        }

        $contents = file_get_contents($path);
        if ($contents === false) {
            throw new RuntimeException("Unable to read environment.json at: {$path}");
        }

        $decoded = json_decode($contents, true);
        if (!is_array($decoded)) {
            throw new RuntimeException("Invalid environment.json at: {$path}");
        }

        $this->environment = $decoded;

        return $decoded;
    }

    /**
     * @param array<string, mixed> $values
     * @param list<string> $keys
     */
    private function firstConfiguredString(array $values, array $keys): ?string
    {
        foreach ($keys as $key) {
            $value = $this->stringValue($values[$key] ?? null);
            if ($value !== null) {
                return $value;
            }
        }

        return null;
    }

    private function stringValue(mixed $value): ?string
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }

        return trim($value);
    }

    private function normalizeHostPath(string $path): string
    {
        $path = trim($path);

        if (DIRECTORY_SEPARATOR === '\\' && preg_match('#^/([A-Za-z])(?:/(.*))?$#', $path, $matches)) {
            $path = strtoupper($matches[1]) . ':\\' . str_replace('/', '\\', $matches[2] ?? '');
        } elseif (!$this->isAbsolutePath($path)) {
            $path = $this->rootPath . DIRECTORY_SEPARATOR . $path;
        }

        $path = rtrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path), DIRECTORY_SEPARATOR);
        $realPath = realpath($path);

        return $realPath !== false ? $realPath : $path;
    }

    private function isAbsolutePath(string $path): bool
    {
        return str_starts_with($path, '/')
            || str_starts_with($path, '\\')
            || preg_match('/^[A-Za-z]:[\\\\\/]/', $path) === 1;
    }

    /** @param array<string, mixed> $project */
    private function resolveDockerPath(array $project, string $gestorPath): ?string
    {
        $configured = $this->stringValue($project['dockerPath'] ?? null);
        if ($configured !== null) {
            return '/' . trim(str_replace('\\', '/', $configured), '/') . '/';
        }

        $sitesRoot = $this->normalizeHostPath(
            $this->rootPath . DIRECTORY_SEPARATOR . 'dev-environment' . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'sites'
        );
        $normalizedRoot = strtolower(rtrim(str_replace('\\', '/', $sitesRoot), '/')) . '/';
        $normalizedGestor = str_replace('\\', '/', $gestorPath);

        if (!str_starts_with(strtolower($normalizedGestor . '/'), $normalizedRoot)) {
            return null;
        }

        $relativePath = ltrim(substr($normalizedGestor, strlen(rtrim($normalizedRoot, '/'))), '/');

        return '/var/www/sites/' . ($relativePath !== '' ? rtrim($relativePath, '/') . '/' : '');
    }

    private function resolveEnvFile(string $gestorPath, string $host): string
    {
        $authenticationEnv = $gestorPath
            . DIRECTORY_SEPARATOR . 'autenticacoes'
            . DIRECTORY_SEPARATOR . $host
            . DIRECTORY_SEPARATOR . '.env';
        if (is_file($authenticationEnv)) {
            return $authenticationEnv;
        }

        $rootEnv = $gestorPath . DIRECTORY_SEPARATOR . '.env';
        if (is_file($rootEnv)) {
            return $rootEnv;
        }

        return $authenticationEnv;
    }
}
