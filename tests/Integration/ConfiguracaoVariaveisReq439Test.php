<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * REQ-439: na tela de variáveis, nome, descrição, grupo e valor saem como texto, iguais ao que está gravado.
 *
 * `C2F_REQ439_RAIZ` aponta outra pasta `gestor`, para rodar o mesmo roteiro sobre outra versão do código.
 */
final class ConfiguracaoVariaveisReq439Test extends TestCase
{
    private const TEXTO = 'a & b <b title="t">x</b> &amp; &nbsp; [x] @[[saudacao]]@ $1 \' ';

    public static function casos(): array
    {
        $casos = [];
        foreach (['clássica' => '', 'tailwind' => '-tailwind'] as $tela => $sufixo) {
            foreach (['completa' => [self::TEXTO . '3', self::TEXTO . '4'], 'sem descrição' => ['', self::TEXTO . '4'], 'sem grupo' => [self::TEXTO . '3', null], 'sem os dois' => [null, ''],
                'marcador do modelo' => ['#variavelGrupo# #variavelValor#', '#variavelNome#']] as $nome => [$descricao, $grupo]) {
                $casos["{$tela}, {$nome}"] = [$sufixo, $descricao, $grupo];
            }
        }
        return $casos;
    }

    #[DataProvider('casos')]
    public function testTextosDaVariavelSaemIguais(string $sufixo, ?string $descricao, ?string $grupo): void
    {
        $linhas = [];
        foreach (['string', 'text', 'html', 'css', 'js', 'editor-texto'] as $i => $tipo) {
            $linhas[] = ['id_variaveis' => (string)(10 + $i), 'id' => self::TEXTO . $i, 'valor' => self::TEXTO . "\n" . $tipo, 'tipo' => $tipo, 'grupo' => $grupo, 'descricao' => $descricao];
        }
        $processo = proc_open([PHP_BINARY, dirname(__DIR__) . '/Fixtures/ConfiguracaoVariaveisReq439.php'], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, CONN2FLOW_ROOT);
        fwrite($pipes[0], json_encode(['raiz' => (string)getenv('C2F_REQ439_RAIZ') ?: CONN2FLOW_GESTOR_ROOT, 'sufixo' => $sufixo, 'variaveis' => $linhas], JSON_THROW_ON_ERROR));
        fclose($pipes[0]);
        $html = (string)stream_get_contents($pipes[1]);
        $erros = (string)stream_get_contents($pipes[2]);
        self::assertSame(0, proc_close($processo), $html . $erros);
        self::assertStringNotContainsString('@[[saudacao', $html, 'marcador escrito no dado não é lido');

        $dom = new DOMDocument();
        self::assertTrue(@$dom->loadHTML('<?xml encoding="UTF-8">' . $html));
        $xpath = new DOMXPath($dom);
        $itens = $xpath->query('//*[contains(concat(" ", @class, " "), " variavelCont ")]');
        self::assertSame(count($linhas), $itens->length);
        $um = static function (string $classe, DOMNode $item) use ($xpath): DOMElement {
            $achados = $xpath->query('.//*[contains(concat(" ", @class, " "), " ' . $classe . ' ")]', $item);
            self::assertSame(1, $achados->length, $classe);
            return $achados->item(0);
        };
        $oculta = $sufixo === '' ? 'escondido' : 'hidden';
        foreach ($linhas as $i => $linha) {
            $item = $itens->item($i);
            self::assertSame([$linha['id_variaveis'], (string)$i, $linha['tipo']], [$item->getAttribute('data-id'), $item->getAttribute('data-num'), $item->getAttribute('data-tipo')]);
            foreach (['variavelNome' => $linha['id'], 'variavelDescricao' => (string)$descricao, 'variavelGrupo' => (string)$grupo] as $classe => $esperado) {
                self::assertSame($esperado, $um($classe, $item)->textContent, $classe);
                self::assertSame(0, $xpath->query('.//*', $um($classe, $item))->length, $classe . ' sem marcação');
            }
            self::assertSame((string)$descricao === '', in_array($oculta, explode(' ', $um('variavelDescricaoCont', $item)->getAttribute('class')), true));
            self::assertSame((string)$grupo === '', in_array($oculta, explode(' ', $um('variavelGrupoCont', $item)->getAttribute('class')), true));
            $campo = $um('campo', $item);
            self::assertSame('valor-' . $i, $campo->getAttribute('name'));
            self::assertSame($linha['valor'], $campo->nodeName === 'textarea' ? $campo->textContent : $campo->getAttribute('value'), $linha['tipo']);
        }
    }
}
