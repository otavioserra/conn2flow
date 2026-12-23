<?php

declare(strict_types=1);

namespace Conn2Flow\Cli\Commands;

use Conn2Flow\Cli\Contracts\InputInterface;

/** REQ-377: retira o segundo fator de um administrador sem aplicativo nem códigos e encerra as sessões dele. */
final class AdminTwoFactorRecoverCommand extends BaseAdminCommand
{
    public function getName(): string
    {
        return 'admin:2fa-recover';
    }

    public function getDescription(): string
    {
        return 'Remove the second factor of an administrator who lost the app and the recovery codes.';
    }

    public function getHelp(): string
    {
        return "Usage: c2f admin:2fa-recover --project=ID --usuario=N --motivo=\"TEXT\" --confirmar [--revogar-pats] [--json]\n\n"
            . "For an administrator who lost the authenticator app and the recovery codes. Confirm who is asking\n"
            . "by another channel first. Removes the second factor and ends the sessions and app access of the\n"
            . "account. Password, profile, link and policy stay as they are.\n"
            . "API tokens keep working unless --revogar-pats is given; it also works afterwards, when the\n"
            . "account no longer has a second factor, and then changes only the tokens.\n\n"
            . "  --usuario=N          Account number (see admin:inventory).\n"
            . "  --motivo=TEXT        10 to 255 characters, one line; stored in the account history.\n"
            . "  --confirmar          Write. Without it, only shows the account.\n"
            . "  --revogar-pats       Also revoke every active API token of the account.\n\n"
            . self::targetHelp();
    }

    protected function action(): string
    {
        return 'recuperar-2fa';
    }

    protected function options(): array
    {
        return ['usuario', 'motivo', 'confirmar', 'revogar-pats'];
    }

    protected function arguments(InputInterface $input): array
    {
        return [...$this->account($input), ...$this->reason($input), ...$this->flag($input, 'confirmar'), ...$this->flag($input, 'revogar-pats')];
    }
}
