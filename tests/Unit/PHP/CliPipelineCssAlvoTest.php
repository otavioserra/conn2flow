<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * BATCH-147 — o estágio de CSS dos pipelines precisa apontar para a base certa.
 *
 * O defeito medido: `c2f project:update-all transformamp-local` recebe o projeto como ARGUMENTO,
 * mas o `css:rebuild` o lê como OPÇÃO (`--project=`). Repassando o mesmo `$input`, a etapa caía no
 * default — o ambiente de teste do SISTEMA — e regenerava `conn2flow` em vez de `transformamp`.
 *
 * O pior é que falhava reportando SUCESSO: "analisados: 235 | regenerados: 0 | já coerentes: 235".
 * Números plausíveis, base errada. É a mesma classe de erro silencioso que o req-141 existe para
 * eliminar, e por isso a checagem é estrutural.
 */
final class CliPipelineCssAlvoTest extends TestCase
{
    private static function comando(string $arquivo): string
    {
        return (string)file_get_contents(
            dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'cli' . DIRECTORY_SEPARATOR . 'src'
            . DIRECTORY_SEPARATOR . 'Commands' . DIRECTORY_SEPARATOR . $arquivo
        );
    }

    public function testOPipelineDeProjetoDeclaraOProjetoParaOCssRebuild(): void
    {
        $codigo = self::comando('ProjectUpdateAllCommand.php');

        // Um `$input` novo, com o id explícito — e não o `$input` de quem chamou.
        self::assertStringContainsString("'css:rebuild', '--project=' . \$project", $codigo);
        self::assertStringContainsString('$cssCmd->execute(new Input($argv), $output)', $codigo);
        self::assertStringNotContainsString('$cssCmd->execute($input, $output)', $codigo);

        // A trava de ambiente remoto tem de sobreviver ao repasse.
        self::assertStringContainsString('ProjectDestinationGuard::confirmed($input)', $codigo);
    }

    public function testOPipelineDoSistemaRepassaOAlvoResolvido(): void
    {
        // req-314: o pipeline do SISTEMA resolve o alvo uma vez; CSS e dist/ recebem esse alvo, e não
        // o `$input` de quem chamou. `__core__` fora do SSH continua sem alvo (ambiente do sistema).
        $codigo = self::comando('ManagerUpdateAllCommand.php');

        self::assertStringContainsString("\$stage[] = '--target=' . \$target;", $codigo);
        self::assertStringContainsString('if ($target !== CoreTransportResolver::CORE_TARGET || $ssh)', $codigo);
        self::assertStringContainsString("\$cssCmd->execute(\$stageInput('css:rebuild'", $codigo);
        self::assertStringNotContainsString('$cssCmd->execute($input, $output)', $codigo);
    }

    public function testOsDoisPipelinesMantemOEstagioDeCssNaoFatal(): void
    {
        // A etapa é condicionada (sem Tailwind CLI ela apenas avisa). Se virar fatal, uma máquina
        // sem Node passa a não conseguir rodar o pipeline inteiro.
        foreach (['ProjectUpdateAllCommand.php', 'ManagerUpdateAllCommand.php'] as $arquivo) {
            $codigo = self::comando($arquivo);

            self::assertStringContainsString('$output->warning(', $codigo, $arquivo);
            self::assertStringContainsString("css:audit", $codigo, $arquivo);
        }
    }
}
