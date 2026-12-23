<?php

declare(strict_types=1);

namespace Conn2Flow\Cli\Commands;

use Conn2Flow\Cli\Contracts\InputInterface;

/** REQ-376: revoga o vínculo e, junto, as sessões e as chaves de publicação da conta. */
final class AdminRevokeCommand extends BaseAdminCommand
{
    public function getName(): string
    {
        return 'admin:revoke';
    }

    public function getDescription(): string
    {
        return 'Revoke an administrative link, ending the sessions and publishing tokens of the account.';
    }

    public function getHelp(): string
    {
        return "Usage: c2f admin:revoke --project=ID --usuario=N --motivo=\"TEXT\" --confirmar [--ultimo] [--json]\n\n"
            . "In one transaction: closes the link, ends the sessions and revokes the tokens that publish.\n"
            . "The last linked administrator is refused.\n\n"
            . "  --usuario=N          Account number.\n"
            . "  --motivo=TEXT        10 to 255 characters, one line.\n"
            . "  --confirmar          Write. Without it, only shows the account.\n"
            . "  --ultimo             Accept revoking the last link; only in observacao mode.\n\n"
            . self::targetHelp();
    }

    protected function action(): string
    {
        return 'revogar';
    }

    protected function options(): array
    {
        return ['usuario', 'motivo', 'confirmar', 'ultimo'];
    }

    protected function arguments(InputInterface $input): array
    {
        return [...$this->account($input), ...$this->reason($input), ...$this->flag($input, 'confirmar'), ...$this->flag($input, 'ultimo')];
    }
}
