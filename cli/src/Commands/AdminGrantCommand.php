<?php

declare(strict_types=1);

namespace Conn2Flow\Cli\Commands;

use Conn2Flow\Cli\Contracts\InputInterface;

/** REQ-376: concede o vínculo administrativo a uma conta que já tem perfil administrativo. */
final class AdminGrantCommand extends BaseAdminCommand
{
    public function getName(): string
    {
        return 'admin:grant';
    }

    public function getDescription(): string
    {
        return 'Grant the administrative link to an account that already has an administrative profile.';
    }

    public function getHelp(): string
    {
        return "Usage: c2f admin:grant --project=ID --usuario=N --motivo=\"TEXT\" --confirmar [--json]\n\n"
            . "Without --confirmar, only shows the account. Does not change profile or permissions.\n"
            . "The first grant of an existing installation creates INSTALACAO_ID in the .env.\n\n"
            . "  --usuario=N          Account number (see admin:inventory).\n"
            . "  --motivo=TEXT        10 to 255 characters, one line; stored with the link.\n"
            . "  --confirmar          Write.\n\n"
            . self::targetHelp();
    }

    protected function action(): string
    {
        return 'conceder';
    }

    protected function options(): array
    {
        return ['usuario', 'motivo', 'confirmar'];
    }

    protected function arguments(InputInterface $input): array
    {
        return [...$this->account($input), ...$this->reason($input), ...$this->flag($input, 'confirmar')];
    }
}
