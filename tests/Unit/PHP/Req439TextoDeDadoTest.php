<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** REQ-439: função única de texto, regra de origem do marcador, e-mails de conta e troca de nome. */
final class Req439TextoDeDadoTest extends TestCase
{
    private const NOME = 'Ana & "Bia" <b>x</b> @[[saudacao]]@ @#outro#[[x]]';

    private static function fonte(string $arquivo): string
    {
        return str_replace("\r\n", "\n", (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/' . $arquivo));
    }

    public function testTextoHtmlDecodificaParaOMesmoTexto(): void
    {
        foreach ([self::NOME, '', '0', 7, 1.5, "l1\nl2", 'ação 😀', '&amp;', "d'água"] as $valor) {
            $saida = gestor_texto_html($valor);
            self::assertStringNotContainsString('[', $saida);
            self::assertDoesNotMatchRegularExpression('/[<>"\']/', $saida);
            self::assertSame((string)$valor, html_entity_decode($saida, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }
        self::assertSame(['', '', '1', ''], [gestor_texto_html(null), gestor_texto_html(['x']), gestor_texto_html(true), gestor_texto_html(new stdClass())]);
        self::assertStringContainsString('ok', gestor_texto_html("ok\xC3"), 'texto fora de UTF-8 não some');
        self::assertSame('<b>@&#91;&#91;x]]@</b>', gestor_texto_sem_marcador('<b>@[[x]]@</b>'));
    }

    /** Uma função só: nenhuma outra troca de colchete por entidade no Core. */
    public function testNaoHaCopiaDaNeutralizacao(): void
    {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(CONN2FLOW_GESTOR_ROOT, FilesystemIterator::SKIP_DOTS)) as $arquivo) {
            $caminho = str_replace('\\', '/', $arquivo->getPathname());
            if ($arquivo->getExtension() !== 'php' || preg_match('~/(vendor|node_modules)/|/bibliotecas/gestor\.php$~', $caminho)) continue;
            self::assertDoesNotMatchRegularExpression('/str_replace\(\s*[\'"]\[[\'"]\s*,\s*[\'"]&#91;/', (string)file_get_contents($caminho), $caminho);
        }
    }

    /**
     * Guarda: o que entra num atributo ou num <textarea> passa por gestor_texto_html(). A lista de exceções diz por que cada uma não é
     * dado de registro. Uma troca nova de dado cru cai aqui.
     */
    public function testDadoEmAtributoPassaPelaFuncao(): void
    {
        $excecoes = [
            // Já escapado: funções que só repassam para gestor_texto_html(), ou HTML montado com ela.
            '~^\$?(?:admin_topbar_escape|equipe_html|forms_submissions_html|perfil_usuario_html|usuarios_html|esc|json)\(~', '~^\$fields_values_pretty$|^\(string\)\$iframe_url$~',
            // Escapado sem dado de registro: endereço, rótulo e código do sistema.
            '~^(?:\([^?]*\? ?)?htmlspecialchars\(|^\$h\(|^\$(?:tarefas|modulos)Json$|^admin_arquivos_query_seletor\(\)$|^\$_GESTOR\[\'url-full\'\] \. \'admin-arquivos/\'~',
            // Texto do sistema.
            '~^\(?(?:gestor_variaveis|\w+_var)\(~', '~^\$(?:titulo|rotulo|pnome|pid|provider)$~', '~^\$labels?\b~',
            // Número, contador e id numérico do banco.
            '~^(?:\(string\) ?)?(?:\(int\) ?)?\(?\$(?:count\w*|n|num|i|order_index|id_perfil|stats\[.+\]|dados\[\'recuperacao\'\]|(?:variavel|servidor|backup)\[\'id_\w+\'\])\)?$~', '~^\(string\) ?(?:\(int\)|usuario_avatar_upload_limite_bytes)~',
            // Classe, ícone e marcação fixos no código.
            '~^\$(?:bannerClasse|redirectClasse|cor|icone|checked|operacaoChecked|loginMethodDefault|modo_padrao|chave_api_mascarada|acao)$|^\$doc_links\[\'\w+_classe\'\]$~', '~^\(?[^?]+\? ?(?:\'[^\']*\'|\$menuClasseAtiva) ?: ?\'[^\']*\'\)?$~',
            // Nome de campo, de módulo e de opção definidos no código.
            '~^\$campo(?:_texto|_form)?$|^\$campo\[\'(?:id|nome)\'\](?:\.\'_(?:id|tipo)\')?$|^\$(?:callback|form_opcao)$|^\$_GESTOR\[\'(?:modulo|opcao)\'\]$|^\(string\)\$estado$~',
            // O seletor de imagem procura o marcador pelo id do campo; a troca seguinte escapa o valor.
            '~^\'#imagepick-field_\'\.\$field\[\'id\'\]\.\'#\'$~',
            // Endereço montado só com a raiz do sistema.
            '~^(?:\'<a href="\'\.)?\$_GESTOR\[\'url-raiz\'\] ?\. ?(?:\'[^\']*\'|\$rota\.\'[^\']*\'|\$_GESTOR\[\'pagina\#contato-url\'\])(?:\.|$)~', '~^(?:admin_ia_provedores_json|perfil_usuario_2fa_opcoes)\(~',
            // Prévia do valor do .env: o texto inteiro é escapado logo depois.
            '~^\$(?:valor|atual\[\'legado\'\]) === \'\' \? \'—\'~u',
            // Mensagem de validação, que vai em JSON para o JavaScript da página.
            '~^\(?\$(?:regra|campo|field)\[\'label\'\]~',
        ];
        // HTML e CSS do editor, escritos pelo administrador para serem HTML e CSS.
        $editor = ['#pagina-html#', '#pagina-css#', '#pagina-css-compiled#', '#pagina-html-extra-head#'];

        $arquivos = ['html' => [], 'php' => []];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(CONN2FLOW_GESTOR_ROOT, FilesystemIterator::SKIP_DOTS)) as $arquivo) {
            $caminho = str_replace('\\', '/', $arquivo->getPathname());
            if (isset($arquivos[$arquivo->getExtension()]) && !preg_match('~/(?:vendor|node_modules|db|assets|logs|temp)/~', $caminho)) $arquivos[$arquivo->getExtension()][$caminho] = str_replace("\r\n", "\n", (string)file_get_contents($caminho));
        }
        $marcador = '(?:#[\w-]+#|\[\[[\w-]+\]\])';
        $emAtributo = [];
        foreach ($arquivos['html'] as $html) {
            preg_match_all('~=\s*"[^"<>]*"|=\s*\'[^\'<>]*\'|<textarea[^>]*>.*?</textarea>~s', $html, $m);
            preg_match_all("~{$marcador}~", implode("\n", $m[0]), $m);
            $emAtributo += array_fill_keys($m[0], true);
        }
        self::assertGreaterThan(200, count($emAtributo));

        $conferidas = 0;
        $cruas = [];
        foreach ($arquivos['php'] as $caminho => $fonte) {
            if (!str_contains($fonte, 'modelo_var_troca') && !str_contains($fonte, 'str_replace')) continue;
            foreach (self::trocas($fonte) as [$linha, $alvo, $valor]) {
                if (!preg_match("~^{$marcador}$~", $alvo) || !isset($emAtributo[$alvo]) || in_array($alvo, $editor, true)) continue;
                $conferidas++;
                if (str_starts_with($valor, 'gestor_texto_html(') || str_contains($valor, 'gestor_json_script(') || preg_match('~^(?:\'[^\']*\'|"[^"$]*")$~', $valor)) continue;
                if ($alvo === '[[field-value]]' && str_contains($valor, "=== 'html' ? \$value_field : gestor_texto_html(")) continue; // texto rico do editor
                foreach ($excecoes as $regra) if (preg_match($regra, $valor)) continue 2;
                $cruas[] = substr($caminho, strlen(CONN2FLOW_GESTOR_ROOT) + 1) . ":{$linha} {$alvo} = {$valor}";
            }
        }
        self::assertGreaterThan(400, $conferidas);
        self::assertSame([], $cruas);
    }

    /** @return iterable<array{0: int, 1: string, 2: string}> linha, marcador e expressão de cada troca de marcador literal */
    private static function trocas(string $fonte): iterable
    {
        $tokens = PhpToken::tokenize($fonte);
        foreach ($tokens as $i => $token) {
            if ($token->id !== T_STRING || !in_array($token->text, ['modelo_var_troca', 'modelo_var_troca_tudo', 'modelo_var_troca_fim', 'str_replace'], true)) continue;
            $argumentos = [''];
            $nivel = 0;
            for ($j = $i + 1; isset($tokens[$j]); $j++) {
                $t = $tokens[$j];
                if (in_array($t->text, ['(', '[', '{'], true) && $nivel++ === 0) continue;
                if (in_array($t->text, [')', ']', '}'], true) && --$nivel === 0) break;
                if ($nivel === 0 && !$t->isIgnorable()) break;
                if ($t->text === ',' && $nivel === 1) $argumentos[] = '';
                elseif (!$t->is([T_COMMENT, T_DOC_COMMENT])) $argumentos[count($argumentos) - 1] .= $t->text;
            }
            $argumentos = array_map(static fn($a) => trim((string)preg_replace('/\s+/', ' ', $a)), $argumentos);
            [$alvo, $valor] = $token->text === 'str_replace' ? [$argumentos[0], $argumentos[1] ?? ''] : [$argumentos[1] ?? '', $argumentos[2] ?? ''];
            if (preg_match('/^([\'"])(.+)\1$/', $alvo, $m)) yield [$token->line, $m[2], $valor];
        }
    }

    public function testJsonDeScriptDecodificaParaOMesmoValor(): void
    {
        foreach ([[self::NOME, '</script><!--'], [[1], [[2]]], ['a@', '[[x]]@'], '\\@[[x]]@', (object)[], null, 1.0] as $valor) {
            $saida = gestor_json_script($valor);
            self::assertStringNotContainsString('@[', $saida);
            self::assertStringNotContainsString('<', $saida);
            self::assertEquals($valor, json_decode($saida, false, 512, JSON_THROW_ON_ERROR));
        }
    }

    public static function credenciais(): array
    {
        return [
            ['client-secret', 'abcdef0123456789', true], ['gateway_password', 'S3nh4-muito-longa-2026', true], ['api-access-token', 'x.y.z-0123456789abc', true], ['conta-token-data', '{"a":1}', true],
            ['form-password-label', 'Senha', false], ['password-help', 'Use 8 caracteres ou mais.', false], ['secret-label', 'Chave-secreta', false], ['token-url', 'https://a.test/0123456789', false],
            ['clientSecret', 'abcdef0123456789', true], ['smtp-pass', 'Abcd!1234#efgh$5678', true], ['api_token', 'a8f5f167f44f4964e6c998dee827110c', true], ['pedido-webhook', 'a8f5f167f44f4964e6c998dee827110c', true],
            ['nuvem-secret', 'abCdeFGhI/K7MDENG/bPxRfiCYEXAMPLE1', true], ['titulo', "-----BEGIN RSA PRIVATE KEY-----\nexemplo", true], ['titulo', '{"private_key":"-----BEGIN PRIVATE KEY-----\nexemplo"}', true], ['titulo', 'whsec_' . 'exemplo0123456789ab', true],
            ['img-password-banner', 'files/2026/12/banner.png', false], ['img-password-banner', 'files/2026/12/Banner_Novo-2.PNG', false], ['link-redefinir-senha', 'redefinir-senha-2fa/etapa-1/', false], ['link-senha', 'redefinir-senha-2026', false],
            ['form-senha-dica', '{min} caracteres', false], ['form-senha-dica', '{min}-{max}-caracteres-2026', false], ['token-validade', '2026-12-25T10:00:00', false], ['mapa-maps-token', 'exemplo0123456789abcdef', false], ['pagamento-token-public', 'pk_live_' . 'exemplo0123456789', false],
            ['email-senha-suporte', 'suporte.2026@exemplo.test', false], ['email-senha-suporte', 'mailto:suporte.2026@exemplo.test?subject=Senha', false], ['telefone-senha', 'tel:+55-16-3333-0000', false], ['telefone-senha', '+55.16.93333-0000', false],
            ['smtp-senha', '12345678901234567890', true], ['titulo', 'sk-' . 'exemplo-de-plano-2026', false], ['titulo', 'SG.' . 'EXEMPLO-DE-PLANO-2026', false], ['titulo', 'EAA' . 'EXEMPLO2026EXEMPLO', false],
            ['titulo', 'sk-' . 'Exemplo0123456789ab', true], ['titulo', 'SG.' . 'Exemplo0123456789ab', true], ['titulo', 'EAA' . 'Exemplo0123456789ab', true],
            ['forgot-password-path', '/redefine-password-2026/', false], ['titulo', 'abcdef0123456789', false], ['site-key', '6Lc0123456789abcdef', false], ['secretaria', 'abcdef0123456789', false],
        ];
    }

    #[DataProvider('credenciais')]
    public function testFormaDeCredencial(string $id, string $valor, bool $esperado): void
    {
        self::assertSame($esperado, gestor_variavel_credencial($id, $valor));
    }

    public static function emails(): array
    {
        return ['cadastro' => ['layout-email-novo-cadastro'], 'senha esquecida' => ['layout-email-esqueceu-senha'], 'senha redefinida' => ['layout-email-senha-redefinida']];
    }

    /** O corpo do e-mail é montado com as variáveis que o módulo passa, tiradas da fonte dele. */
    #[DataProvider('emails')]
    public function testNomeNosEmailsDeContaSaiComoTexto(string $layout): void
    {
        $fonte = self::fonte('modulos/perfil-usuario/perfil-usuario.php');
        self::assertSame(1, preg_match("/^(\t+)'htmlLayoutID' => '{$layout}',\n\\1'htmlVariaveis' => (Array\(.*?\n\\1\)),\n/ms", $fonte, $m), 'variáveis do e-mail');
        self::assertSame(1, preg_match('/^function perfil_usuario_html\(.*?^\}/ms', $fonte, $f));
        $espaco = 'Req439Email' . str_replace('-', '', $layout);
        $variaveis = (static function (string $codigo) {
            $_CONFIG = ['token-lifetime' => 7200];
            $_GESTOR = ['url-raiz' => '/'];
            $tokenPubId = 'abc';
            $nome = self::NOME;
            return eval($codigo);
        })("namespace {$espaco}; {$f[0]} function gestor_componente(\$p) { return 'assinatura'; } return {$m[2]};");

        foreach (['pt-br', 'en'] as $idioma) {
            $html = self::fonte("resources/{$idioma}/components/{$layout}/{$layout}.html");
            self::assertStringContainsString('#nome#', $html);
            foreach ($variaveis as $v) $html = str_ireplace($v['variavel'], (string)$v['valor'], $html);
            self::assertStringContainsString('Ana &amp; &quot;Bia&quot; &lt;b&gt;x&lt;/b&gt; @&#91;&#91;saudacao]]@ @#outro#&#91;&#91;x]]', $html, $idioma);
            self::assertStringNotContainsString('<b>x</b>', $html);
            self::assertStringNotContainsString('@[[saudacao', $html);
        }
    }

    public static function nomes(): array
    {
        return ['um' => ['Ana', ['Ana', null, null]], 'dois' => ['Ana Souza', ['Ana', null, 'Souza']], 'três' => ['Ana Lima Souza', ['Ana', 'Lima', 'Souza']], 'cinco' => ['Ana de Lima e Souza', ['Ana', 'de Lima e', 'Souza']]];
    }

    /** A separação do nome não gera aviso e grava as mesmas partes, na conta e no cadastro. */
    #[DataProvider('nomes')]
    public function testNomeDoMeioSemAviso(string $nome, array $esperado): void
    {
        $total = 0;
        foreach (['perfil-usuario/perfil-usuario.php', 'usuarios/usuarios.php'] as $modulo) {
            preg_match_all('/for\(\$i=0;\$i<count\(\$nomes\);\$i\+\+\)\{(?:(?!\bfor\().)*?\$nome_do_meio = [^\n]+\n\s*\}\n\s*\}\n/s', self::fonte('modulos/' . $modulo), $m);
            foreach ($m[0] as $laco) {
                $total++;
                $partes = (static function (string $laco, string $nome): array {
                    $nomes = explode(' ', $nome);
                    set_error_handler(static function (int $n, string $texto): never { throw new ErrorException($texto); });
                    try {
                        if (count($nomes) > 2) eval($laco);
                    } finally {
                        restore_error_handler();
                    }
                    return [$primeiro_nome ?? $nomes[0], $nome_do_meio ?? null, $ultimo_nome ?? $nomes[1] ?? null];
                })($laco, $nome);
                self::assertSame($esperado, $partes, $modulo);
            }
        }
        self::assertSame(4, $total);
    }

    /** Toda regra enviada à validação do formulário é uma regra: item solto gera aviso em interface_formulario_validacao(). */
    public function testValidacaoDoPerfilSoTemRegras(): void
    {
        self::assertSame(4, preg_match_all("/^\t\\\$formulario\['validacao'\] = (Array\(\n.*?\n\t\));\n/ms", self::fonte('modulos/perfil-usuario/perfil-usuario.php'), $m));
        foreach ($m[1] as $i => $lista) {
            $regras = eval("namespace Req439Validacao{$i}; function gestor_variaveis(\$p) { return ''; } \$_GESTOR = ['modulo-id' => 'perfil-usuario']; return {$lista};");
            self::assertNotEmpty($regras);
            foreach ($regras as $chave => $regra) self::assertArrayHasKey('regra', $regra, "lista {$i}, item {$chave}");
        }
    }
}
