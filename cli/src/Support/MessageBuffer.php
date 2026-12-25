<?php

declare(strict_types=1);

namespace Conn2Flow\Cli\Support;

use Conn2Flow\Cli\Contracts\OutputInterface;

/** Guarda as mensagens em vez de imprimi-las: com `--json`, a recusa da trava precisa sair dentro do JSON. */
final class MessageBuffer implements OutputInterface
{
    /** @var list<string> */
    private array $messages = [];

    public function text(): string
    {
        return implode(' ', $this->messages);
    }

    public function write(string $message): void
    {
        $this->messages[] = $message;
    }

    public function writeln(string $message = ''): void
    {
        $this->messages[] = $message;
    }

    public function success(string $message): void
    {
        $this->messages[] = $message;
    }

    public function info(string $message): void
    {
        $this->messages[] = $message;
    }

    public function warning(string $message): void
    {
        $this->messages[] = $message;
    }

    public function error(string $message): void
    {
        $this->messages[] = $message;
    }

    public function title(string $title): void
    {
        $this->messages[] = $title;
    }

    public function section(string $section): void
    {
        $this->messages[] = $section;
    }

    public function table(array $headers, array $rows): void
    {
    }
}
