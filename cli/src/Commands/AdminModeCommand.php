<?php

declare(strict_types=1);

namespace Conn2Flow\Cli\Commands;

use Conn2Flow\Cli\Contracts\InputInterface;
use InvalidArgumentException;

/** REQ-376: lê ou muda o modo da autorização administrativa. Só existe aqui: nenhuma tela o muda. */
final class AdminModeCommand extends BaseAdminCommand
{
    public function getName(): string
    {
        return 'admin:mode';
    }

    public function getDescription(): string
    {
        return 'Show or change the administrative authorization mode (observacao or bloqueio).';
    }

    public function getHelp(): string
    {
        return "Usage: c2f admin:mode [observacao|bloqueio] --project=ID [--motivo=\"TEXT\"] [--somente=N,N] [--confirmar] [--json]\n\n"
            . "Without a mode, shows the current one. Going back is immediate and needs no confirmation:\n"
            . "  c2f admin:mode observacao --project=ID\n\n"
            . "bloqueio requires a linked administrator who can sign in. Without --confirmar, it only lists who\n"
            . "would lose access.\n\n"
            . "  --motivo=TEXT        Required for bloqueio; 10 to 255 characters.\n"
            . "  --somente=N,N        Test scope: only these accounts are blocked. PARTIAL block, not a protection.\n"
            . "  --confirmar          Write bloqueio.\n\n"
            . "A variable with the same name set in the web server environment overrides the .env and is not seen\n"
            . "from here.\n\n"
            . self::targetHelp();
    }

    protected function action(): string
    {
        return 'modo';
    }

    protected function options(): array
    {
        return ['motivo', 'somente', 'confirmar'];
    }

    protected function arguments(InputInterface $input): array
    {
        $mode = $input->getArgument(0, '');
        if (!in_array($mode, ['', 'observacao', 'bloqueio'], true) || count($input->getArguments()) > 1) {
            throw new InvalidArgumentException('Use observacao ou bloqueio.');
        }
        $scope = [];
        if ($input->hasOption('somente')) {
            // Lista vazia segue adiante para ser recusada: nunca vira "todas".
            $list = $input->getOption('somente') === true ? '' : $this->text($input, 'somente');
            if (preg_match('/^[0-9,]*$/D', $list) !== 1) {
                throw new InvalidArgumentException('Use --somente=NUMERO,NUMERO.');
            }
            $scope = ['--somente=' . $list];
        }

        return [...($mode === '' ? [] : ['--modo=' . $mode]), ...$this->reason($input), ...$scope, ...$this->flag($input, 'confirmar')];
    }
}
