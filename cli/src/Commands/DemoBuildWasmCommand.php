<?php
declare(strict_types=1);

namespace Conn2Flow\Cli\Commands;

use Conn2Flow\Cli\Contracts\InputInterface;
use Conn2Flow\Cli\Contracts\OutputInterface;
use Conn2Flow\Cli\Support\DemoWasmBundle;
use Throwable;

final class DemoBuildWasmCommand extends BaseProcessCommand
{
    public function getName(): string
    {
        return 'demo:build-wasm';
    }

    public function getDescription(): string
    {
        return 'Build the public Conn2Flow browser demo and CDN artifacts.';
    }

    public function getAliases(): array
    {
        return [];
    }

    public function getHelp(): string
    {
        return 'Usage: c2f demo:build-wasm [--output=gestor/temp/demo-wasm] [--lang=pt-br|en]';
    }

    public function execute(InputInterface $input, OutputInterface $output): int
    {
        $directory = $input->getOption('output', 'gestor/temp/demo-wasm');
        $language = $input->getOption('lang', 'pt-br');
        if (!is_string($directory) || $directory === '' || !in_array($language, ['pt-br', 'en'], true)) {
            $output->error($this->getHelp());
            return 1;
        }
        if (!preg_match('~^(?:/|[a-z]:[/\\\\])~i', $directory)) {
            $directory = $this->rootPath . '/' . $directory;
        }
        try {
            $manifest = (new DemoWasmBundle($this->rootPath))->build($directory, $language);
            $output->info($directory . '/manifest.json (' . $manifest['version'] . ')');
            return 0;
        } catch (Throwable $error) {
            $output->error($error->getMessage());
            return 1;
        }
    }
}
