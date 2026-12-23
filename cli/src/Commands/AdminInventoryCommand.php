<?php

declare(strict_types=1);

namespace Conn2Flow\Cli\Commands;

use Conn2Flow\Cli\Contracts\InputInterface;

/** REQ-376: quem administra a instalação hoje e quem perderia acesso em bloqueio. Não grava nada. */
final class AdminInventoryCommand extends BaseAdminCommand
{
    public function getName(): string
    {
        return 'admin:inventory';
    }

    public function getDescription(): string
    {
        return 'Read-only inventory of administrators, links, publishing tokens and observed refusals.';
    }

    public function getHelp(): string
    {
        return "Usage: c2f admin:inventory --project=ID [--dias=7] [--com-nomes] [--json]\n\n"
            . "Writes nothing. Accounts are shown by number, never by e-mail or token.\n\n"
            . "  --dias=N             Days of observed refusals to add up (default: 7).\n"
            . "  --com-nomes          Also show the account names.\n\n"
            . self::targetHelp();
    }

    protected function action(): string
    {
        return 'inventario';
    }

    protected function options(): array
    {
        return ['dias', 'com-nomes'];
    }

    protected function arguments(InputInterface $input): array
    {
        $days = $this->text($input, 'dias');

        return [...($days === '' ? [] : ['--dias=' . $days]), ...$this->flag($input, 'com-nomes')];
    }
}
