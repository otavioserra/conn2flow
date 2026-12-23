<?php

declare(strict_types=1);

namespace Conn2Flow\Cli\Commands;

use Conn2Flow\Cli\Contracts\InputInterface;

/** REQ-376: refaz os lacres depois da troca do segredo do servidor. O segredo anterior só entra pelo stdin. */
final class AdminResealCommand extends BaseAdminCommand
{
    public function getName(): string
    {
        return 'admin:reseal';
    }

    public function getDescription(): string
    {
        return 'Reseal administrative links after changing USUARIO_HASH_PASSWORD.';
    }

    public function getHelp(): string
    {
        return "Usage: c2f admin:reseal --project=ID --confirmar [--json] < file-with-previous-secret\n\n"
            . "Reads the previous secret from standard input, never from an argument. Only links that were valid\n"
            . "with it are resealed. Change the secret in observacao mode, reseal, then turn bloqueio back on.\n\n"
            . "  --confirmar          Write.\n\n"
            . self::targetHelp();
    }

    protected function action(): string
    {
        return 'relacrar';
    }

    protected function options(): array
    {
        return ['confirmar'];
    }

    protected function arguments(InputInterface $input): array
    {
        return $this->flag($input, 'confirmar');
    }
}
