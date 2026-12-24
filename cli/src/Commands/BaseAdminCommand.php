<?php

declare(strict_types=1);

namespace Conn2Flow\Cli\Commands;

use Closure;
use Conn2Flow\Cli\Contracts\CommandInterface;
use Conn2Flow\Cli\Contracts\InputInterface;
use Conn2Flow\Cli\Contracts\OutputInterface;
use Conn2Flow\Cli\Support\ProjectDestinationGuard;
use Conn2Flow\Cli\Support\ProjectEnvironmentResolver;
use Conn2Flow\Cli\Support\SshRemoteTransport;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * REQ-376: base dos comandos `admin:*`. Acha a instalação e executa nela o `administracao-vinculos.php`, aqui ou por SSH.
 *
 * As regras são todas do executável da instalação. A saída dele passa direto: com `--json`, nada mais sai no stdout.
 * Códigos: 0 feito, 1 recusado por regra, 2 uso errado, 3 indisponível.
 */
abstract class BaseAdminCommand implements CommandInterface
{
    private const SCRIPT = 'controladores/administracao/administracao-vinculos.php';
    private const COMMON_OPTIONS = ['project', 'target', 'gestor', 'dominio', 'json', 'confirmar-remoto', 'simular-remoto'];

    private Closure $runner;

    /** @param (callable(string|list<string>): int)|null $runner Executa o comando e devolve o código de saída; os testes trocam. */
    public function __construct(private readonly string $rootPath, ?callable $runner = null)
    {
        $this->runner = $runner !== null ? Closure::fromCallable($runner) : Closure::fromCallable([$this, 'runProcess']);
    }

    public function getAliases(): array
    {
        return [];
    }

    /** Ação do executável. */
    abstract protected function action(): string;

    /** @return list<string> Opções aceitas além das de destino. */
    abstract protected function options(): array;

    /** @return list<string> Argumentos do executável, já validados. */
    abstract protected function arguments(InputInterface $input): array;

    public function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->assertKnownOptions($input);
            [$command, $description] = $this->buildCommand($input);
        } catch (InvalidArgumentException $e) {
            return $this->fail($input, $output, 2, 'USO', $e->getMessage());
        } catch (Throwable $e) {
            return $this->fail($input, $output, 3, 'DESTINO_INDISPONIVEL', $e->getMessage());
        }

        $json = $input->hasOption('json');
        if ($input->hasOption('simular-remoto')) {
            $output->writeln(is_array($command) ? implode(' ', $command) : $command);
            return 0;
        }
        if (!$json) {
            $output->writeln('Destino: ' . $description);
        }
        $code = ($this->runner)($command);
        if ($code >= 0 && $code <= 3) {
            return $code;
        }

        return $this->fail($input, $output, 3, 'DESTINO_INDISPONIVEL', "A execução no destino falhou (código {$code}).");
    }

    /** @return array{0:string|list<string>,1:string} Comando (texto para SSH, lista para esta máquina) e descrição do destino. */
    private function buildCommand(InputInterface $input): array
    {
        $arguments = ['--acao=' . $this->action(), ...$this->arguments($input)];
        if ($input->hasOption('json')) {
            $arguments[] = '--json';
        }
        $project = $this->text($input, 'project') ?: $this->text($input, 'target');
        $gestor = $this->text($input, 'gestor');
        $domain = $this->text($input, 'dominio');
        if ($project !== '' && $gestor !== '') {
            throw new InvalidArgumentException('Use --project ou --gestor, não os dois.');
        }

        $ssh = null;
        $config = [];
        if ($project !== '') {
            $resolved = (new ProjectEnvironmentResolver($this->rootPath))->resolve($project);
            $gestor = $resolved['gestorPath'];
            $domain = $domain ?: $resolved['host'];
            $ssh = $resolved['ssh'];
            $config = $resolved['config'];
            // REQ-434: só o booleano true vale; texto "true" ou 1 exigem a confirmação.
            if (($config['local'] ?? false) !== true && $this->flag($input, 'confirmar-remoto') === []) {
                throw new InvalidArgumentException("Projeto '{$project}' não está marcado como local=true (booleano) em environment.json. "
                    . 'Peça autorização ao operador e use --confirmar-remoto.');
            }
        } elseif ($gestor === '') {
            // Instalação completa: o c2f fica na raiz do próprio gestor.
            $gestor = $this->rootPath;
        }
        if ($domain === '') {
            throw new InvalidArgumentException('Informe --project, ou --dominio com o domínio da instalação.');
        }
        if (preg_match('/^[a-z0-9][a-z0-9.-]*$/iD', $domain) !== 1) {
            throw new InvalidArgumentException('Domínio inválido.');
        }
        array_unshift($arguments, '--dominio=' . $domain);

        if ($ssh !== null) {
            $transport = new SshRemoteTransport($ssh, $config);
            $quoted = implode(' ', array_map([$transport, 'posixQuote'], ['php', self::SCRIPT, ...$arguments]));
            // Sem a conferência, o PHP sairia com 1, que aqui quer dizer "recusado por regra".
            $remote = 'if [ -f ' . $transport->posixQuote(self::SCRIPT) . ' ]; then ' . $quoted
                . '; else echo ' . $transport->posixQuote('O sistema deste destino ainda não tem os comandos admin.') . ' >&2; exit 3; fi';

            return [$transport->buildRemoteCommand(['sh', '-c', $remote], $transport->remotePath()), $domain . ' por ssh ' . $transport->describe()];
        }
        if ($input->hasOption('simular-remoto')) {
            throw new InvalidArgumentException('--simular-remoto só vale para projeto com deploy_mode "ssh".');
        }
        $script = rtrim($gestor, '/\\') . '/' . self::SCRIPT;
        if (!is_file($script)) {
            throw new RuntimeException('O sistema deste destino ainda não tem os comandos admin: ' . $script);
        }

        return [[PHP_BINARY, $script, ...$arguments], $domain . ' em ' . $gestor];
    }

    private function assertKnownOptions(InputInterface $input): void
    {
        foreach (array_slice($input->getRawArgv(), 2) as $token) {
            if (!str_starts_with($token, '--')) {
                continue;
            }
            $name = explode('=', substr($token, 2), 2)[0];
            if (!in_array($name, [...self::COMMON_OPTIONS, ...$this->options()], true)) {
                throw new InvalidArgumentException("Opção desconhecida: --{$name}.");
            }
        }
        if (($motivo = ProjectDestinationGuard::ambiguity($input)) !== null) {
            throw new InvalidArgumentException($motivo);
        }
    }

    protected function text(InputInterface $input, string $name): string
    {
        $value = $input->getOption($name, '');
        if (!is_string($value)) {
            throw new InvalidArgumentException("A opção --{$name} precisa de valor.");
        }

        return trim($value);
    }

    /** @return list<string> `--nome` quando pedido. Chave não recebe valor: `--confirmar=nao` não pode confirmar. */
    protected function flag(InputInterface $input, string $name): array
    {
        if (!$input->hasOption($name)) {
            return [];
        }
        if ($input->getOption($name) !== true) {
            throw new InvalidArgumentException("A opção --{$name} não recebe valor.");
        }

        return ['--' . $name];
    }

    /** O motivo vai em base64: acento, aspas e `%` chegam iguais por qualquer shell. @return list<string> */
    protected function reason(InputInterface $input): array
    {
        $reason = $this->text($input, 'motivo');

        return $reason === '' ? [] : ['--motivo-b64=' . base64_encode($reason)];
    }

    /** @return list<string> */
    protected function account(InputInterface $input): array
    {
        $account = $this->text($input, 'usuario');
        if (preg_match('/^[1-9][0-9]{0,9}$/D', $account) !== 1) {
            throw new InvalidArgumentException('Informe --usuario com o número da conta.');
        }

        return ['--usuario=' . $account];
    }

    protected static function targetHelp(): string
    {
        return "Target:\n"
            . "  --project=ID         Project from environment.json; deploy_mode=\"ssh\" runs inside the server.\n"
            . "  --gestor=PATH        Installation on this machine; requires --dominio.\n"
            . "  --dominio=HOST       Domain folder in autenticacoes/ (default: host of the project URL).\n"
            . "  --confirmar-remoto   Required unless the project is local=true (JSON boolean).\n"
            . "  --simular-remoto     Print the SSH command without running it.\n"
            . "  --json               One JSON line: {ok, code, ...}.\n\n"
            . "Exit codes: 0 done, 1 refused by a rule, 2 wrong usage, 3 unavailable.";
    }

    private function fail(InputInterface $input, OutputInterface $output, int $exit, string $code, string $message): int
    {
        if ($input->hasOption('json')) {
            $output->writeln((string)json_encode(['ok' => false, 'code' => $code, 'mensagem' => $message],
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
        } else {
            $output->error($message);
        }

        return $exit;
    }

    /** Entrada e saídas herdadas: o segredo do `admin:reseal` entra pelo stdin e não passa por aqui. */
    private function runProcess(string|array $command): int
    {
        $process = proc_open($command, [STDIN, STDOUT, STDERR], $pipes, $this->rootPath);

        return is_resource($process) ? proc_close($process) : 255;
    }
}
