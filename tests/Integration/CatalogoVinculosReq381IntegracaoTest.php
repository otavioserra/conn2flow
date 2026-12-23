<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/Fixtures/CadastroHttpIsolado.php';

/**
 * REQ-381 / BATCH-391: idioma do registro, prévia de impacto, vínculos e permissões efetivas pelas telas reais.
 *
 * O operador é a conta inicial: no perfil #1 (administrador) ou no #5 (`catalogo`: só as três telas do catálogo).
 */
final class CatalogoVinculosReq381IntegracaoTest extends TestCase
{
    private const SENHA = 'OperadorReq381!';

    private ?CadastroHttpIsolado $app = null;
    private CadastroHttpVisitante $operador;

    protected function setUp(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) self::markTestSkipped('pdo_sqlite necessário');
    }

    protected function tearDown(): void
    {
        $this->app?->encerrar();
        $this->app = null;
    }

    public function testNomeGravaSoNoIdiomaDoRegistro(): void
    {
        $this->iniciar(1);
        foreach ([['modulos', 'modulos', 'forms'], ['modulos-operacoes', 'modulos_operacoes', 'livre-a'], ['modulos-grupos', 'modulos_grupos', 'geral']] as [$rota, $tabela, $id]) {
            foreach (['pt-br' => 'en', 'en' => 'pt-br'] as $editado => $outro) {
                $linha = fn(string $idioma) => $this->app->consultar("SELECT * FROM $tabela WHERE id=? AND language=?", [$id, $idioma]);
                $intacta = $linha($outro);
                $nome = "Nome $editado";
                $this->editarEConfirmar($rota, $id, ['nome' => $nome], $editado === 'pt-br' ? '' : "record_lang=$editado");
                self::assertSame($nome, $linha($editado)[0]['nome'] ?? null, "$tabela $editado");
                self::assertSame($intacta, $linha($outro), "$tabela: a linha $outro mudou");
            }
            // A tela do outro idioma mostra o nome daquele idioma, não o primeiro que o banco devolver.
            self::assertStringContainsString('value="Nome en"', $this->operador->get("$rota/editar/?id=$id&record_lang=en")->html, $tabela);
        }
        self::assertStringNotContainsString('Undefined array key "host"', $this->app->log('servidor'));
    }

    public function testPreviaNaoGravaAteConfirmar(): void
    {
        $this->iniciar(1);
        $antes = $this->estado();
        $envio = ['nome' => 'Formulários novos', 'grupo' => 'bibliotecas'] + $this->formulario('modulos/editar/?id=forms');
        unset($envio['_gestor-nao-alterar-id']);
        // Envio direto, sem ter visto a prévia: o servidor não grava.
        $previa = $this->operador->post('modulos/editar/', $envio);
        self::assertSame(200, $previa->status, (string)$previa->local);
        self::assertSame($antes, $this->estado());
        self::assertStringContainsString('id="catalogo-previa"', $previa->html);
        self::assertStringContainsString('Menu (não muda quem pode acessar)', $previa->html);
        self::assertStringContainsString('O identificador muda de &quot;forms&quot; para &quot;formularios-novos&quot;', $previa->html);
        self::assertStringContainsString('value="Formulários novos"', $previa->html);
        // Cancelar é só abrir a tela de novo.
        self::assertStringNotContainsString('id="catalogo-previa"', $this->operador->get('modulos/editar/?id=forms')->html);
        self::assertSame($antes, $this->estado());

        // O token vale só para o que foi mostrado.
        preg_match('/name="confirmacao_impacto" value="([0-9a-f]+)"/', $previa->html, $m);
        $this->operador->post('modulos/editar/', ['nome' => 'Outra coisa', 'confirmacao_impacto' => $m[1]] + $envio);
        self::assertSame($antes, $this->estado());

        $concessoes = $this->concessoes();
        $this->operador->post('modulos/editar/', ['confirmacao_impacto' => $m[1]] + $envio);
        self::assertSame(['formularios-novos'], array_values(array_unique(array_column($this->app->consultar("SELECT id FROM modulos WHERE id_modulos IN (SELECT id_modulos FROM modulos WHERE nome IN ('Formulários novos') OR id='formularios-novos')"), 'id'))));
        self::assertSame(2, (int)$this->app->consultar("SELECT COUNT(*) AS n FROM modulos WHERE id='formularios-novos'")[0]['n'], 'o identificador vale nos dois idiomas');
        // Nada é reparado: as concessões continuam como estavam.
        self::assertSame($concessoes, $this->concessoes());
    }

    public function testDesativarMostraAntesECancelaLimpo(): void
    {
        $this->iniciar(1);
        foreach ([['modulos', 'modulos', 'forms'], ['modulos-operacoes', 'modulos_operacoes', 'livre-a'], ['modulos-grupos', 'modulos_grupos', 'geral']] as [$rota, $tabela, $id]) {
            $situacao = fn() => array_column($this->app->consultar("SELECT status FROM $tabela WHERE id=? ORDER BY language", [$id]), 'status');
            $csrf = $this->operador->get("$rota/editar/?id=$id")->csrf();
            $resposta = $this->operador->get("$rota/?" . http_build_query(['opcao' => 'status', 'status' => 'I', 'id' => $id, '_csrf_token' => $csrf, 'redirect' => "$rota/"]));
            self::assertStringContainsString('previa=desativar', (string)$resposta->local, $rota);
            self::assertSame(['A', 'A'], $situacao(), $rota);
            $tela = $this->operador->get($resposta->local)->html;
            self::assertSame(1, preg_match('/data-confirmar-impacto href="([^"]+)"/', $tela, $m), $rota);
            self::assertSame(['A', 'A'], $situacao(), "$rota: ver a prévia não grava");
            $this->operador->get(ltrim(html_entity_decode($m[1]), '/'));
            self::assertSame(['I', 'I'], $situacao(), $rota);
        }
    }

    public function testOperacoesHomonimasNaoSeMisturam(): void
    {
        $this->iniciar(1);
        $html = $this->quadro($this->operador->get('modulos-operacoes/editar/?id=livre-a')->html, 'catalogo-vinculos');
        self::assertStringContainsString('usuarios-perfis/editar/?id=so-a', $html);
        self::assertStringNotContainsString('so-b', $html);
        $html = $this->quadro($this->operador->get('modulos/editar/?id=forms')->html, 'catalogo-vinculos');
        self::assertStringContainsString('modulos-operacoes/editar/?id=livre-a', $html);
        self::assertStringNotContainsString('id=livre-b', $html);

        // Só o perfil da operação editada entra na contagem.
        $previa = $this->operador->post('modulos-operacoes/editar/', ['modulo' => 'menus'] + $this->formulario('modulos-operacoes/editar/?id=livre-a'));
        $quadro = $this->quadro($previa->html, 'catalogo-previa');
        self::assertStringContainsString('cujas permissões não mudam: 2', $quadro);
        self::assertStringContainsString('sem o módulo de destino: 1', $quadro);
        self::assertStringContainsString('já tem uma operação com a chave &quot;comum&quot;', $quadro);
    }

    public function testQuemNaoAbreODestinoNaoRecebeLinkNemDado(): void
    {
        $this->iniciar(5);
        $html = $this->quadro($this->operador->get('modulos-operacoes/editar/?id=livre-a')->html, 'catalogo-vinculos');
        self::assertStringContainsString('modulos/editar/?id=forms', $html);
        self::assertStringNotContainsString('usuarios-perfis', $html);
        self::assertStringNotContainsString('Só A', $html);
        $previa = $this->operador->post('modulos-operacoes/editar/', ['modulo' => 'menus'] + $this->formulario('modulos-operacoes/editar/?id=livre-a'));
        $quadro = $this->quadro($previa->html, 'catalogo-previa');
        self::assertStringContainsString('o seu perfil não abre', $quadro);
        self::assertStringNotContainsString('permissões não mudam', $quadro);
        $consulta = $this->operador->get('modulos/?consulta=permissoes&perfil=so-a')->html;
        self::assertStringContainsString('a consulta de permissões não está disponível', $consulta);
        self::assertStringNotContainsString('id="catalogo-permissoes"', $consulta);
    }

    public function testPermissoesEfetivasComOrigem(): void
    {
        $this->iniciar(1);
        $perfil = $this->quadro($this->operador->get('modulos/?consulta=permissoes&perfil=so-a')->html, 'catalogo-permissoes', '</table>');
        self::assertStringContainsString('Concedida pelo perfil &quot;Só A&quot;', $perfil);
        self::assertMatchesRegularExpression('~Operação: Livre A \(módulo [^<]*</td><td>[^<]*</td><td>Sem efeito nas telas~', $perfil);

        // Sem o módulo, a operação gravada no perfil não vale para a conta.
        $semModulo = $this->operador->get('modulos/?consulta=permissoes&usuario=pessoa-a')->html;
        self::assertStringContainsString('Nenhuma permissão.', $semModulo);
        self::assertStringNotContainsString('id="catalogo-permissoes"', $semModulo);
        $usuario = $this->quadro($this->operador->get('modulos/?consulta=permissoes&usuario=pessoa-b')->html, 'catalogo-permissoes', '</table>');
        self::assertStringContainsString('Operação: Livre B (módulo ', $usuario);
        self::assertStringNotContainsString('Livre A', $usuario);
        self::assertStringContainsString('Concedida pelo perfil &quot;Só B&quot;', $usuario);
    }

    /** O gerador de identificador apagava a linha excluída antes da confirmação. */
    public function testPreviaNaoApagaLinhaExcluida(): void
    {
        $this->iniciar(1);
        $banco = $this->escrita();
        foreach (['pt-br', 'en'] as $idioma) {
            $banco->exec("INSERT INTO modulos (id, nome, language, status, versao) VALUES ('antigo-excluido', 'Antigo Excluido', '$idioma', 'D', 1)");
            $banco->exec("INSERT INTO modulos_grupos (id, nome, language, status, versao) VALUES ('antigo-excluido', 'Antigo Excluido', '$idioma', 'D', 1)");
            $banco->exec("INSERT INTO modulos_operacoes (modulo_id, nome, id, operacao, status, language, versao) VALUES ('forms', 'Antigo Excluido', 'antigo-excluido', 'chave-apagada', 'D', '$idioma', 1),
                ('menus', 'Chave Apagada', 'outra-apagada', 'chave-apagada', 'D', '$idioma', 1)");
        }
        $banco = null;
        $excluidas = function (): array {
            $linhas = [];
            foreach (['modulos', 'modulos_grupos', 'modulos_operacoes'] as $tabela) $linhas[$tabela] = $this->app->consultar("SELECT * FROM $tabela WHERE status='D' ORDER BY id, language");

            return $linhas;
        };
        $antes = $excluidas();
        self::assertCount(6 - 2, $antes['modulos_operacoes']);

        $casos = [
            ['modulos', 'forms', ['nome' => 'Antigo Excluido'], 'formularios'],
            ['modulos-grupos', 'geral', ['nome' => 'Antigo Excluido'], 'grupo'],
            ['modulos-operacoes', 'livre-a', ['nome' => 'Antigo Excluido', 'operacao' => 'chave-apagada', 'modulo' => 'menus'], 'operacao'],
        ];
        foreach ($casos as [$rota, $id, $campos, $caso]) {
            $envio = $campos + $this->formulario("$rota/editar/?id=$id");
            unset($envio['_gestor-nao-alterar-id']);
            $previa = $this->operador->post("$rota/editar/", $envio);
            self::assertSame(1, preg_match('/name="confirmacao_impacto" value="([0-9a-f]+)"/', $previa->html, $m), "$caso sem prévia");
            self::assertSame($antes, $excluidas(), "$caso: prévia");
            $this->operador->get("$rota/editar/?id=$id");
            self::assertSame($antes, $excluidas(), "$caso: cancelar");
            $this->operador->post("$rota/editar/", ['confirmacao_impacto' => $m[1]] + $envio);
            self::assertSame($antes, $excluidas(), "$caso: confirmar");
        }
        // O excluído ocupa o identificador e a chave; o item renomeado recebe sufixo.
        self::assertSame(['antigo-excluido-1', 'chave-apagada-1'], array_values($this->app->consultar("SELECT id, operacao FROM modulos_operacoes WHERE modulo_id='menus' AND nome='Antigo Excluido'")[0]));
        foreach (['modulos', 'modulos_grupos'] as $tabela) self::assertNotSame([], $this->app->consultar("SELECT 1 FROM $tabela WHERE id='antigo-excluido-1'"), $tabela);
    }

    public function testSoAAtivaEADesativacaoNaoSeContorna(): void
    {
        $this->iniciar(1);
        foreach ([['modulos', 'modulos', 'forms'], ['modulos-operacoes', 'modulos_operacoes', 'livre-a'], ['modulos-grupos', 'modulos_grupos', 'geral']] as [$rota, $tabela, $id]) {
            $csrf = $this->operador->get("$rota/editar/?id=$id")->csrf();
            foreach (['i', 'X', 'D'] as $valor) {
                $this->operador->get("$rota/?" . http_build_query(['opcao' => 'status', 'status' => $valor, 'id' => $id, '_csrf_token' => $csrf, 'redirect' => "$rota/"]));
                self::assertSame(['A', 'A'], array_column($this->app->consultar("SELECT status FROM $tabela WHERE id=?", [$id]), 'status'), "$rota $valor");
            }
        }
    }

    /** Sem `listLanguage` a gravação alcança todos os idiomas, inclusive o que o painel não mostra. */
    public function testPreviaDeDesativacaoContaOsIdiomasGravados(): void
    {
        $this->iniciar(1);
        $banco = $this->escrita();
        $banco->exec("INSERT INTO modulos_grupos (id, nome, language, status, versao) VALUES ('so-en', 'Only EN', 'en', 'A', 1)");
        $banco->exec("INSERT INTO modulos (id, nome, language, status, versao, modulo_grupo_id) VALUES ('mod-en', 'Only EN module', 'en', 'A', 1, 'so-en')");
        $banco = null;
        $csrf = $this->operador->get('modulos-grupos/')->csrf();
        $resposta = $this->operador->get('modulos-grupos/?' . http_build_query(['opcao' => 'status', 'status' => 'I', 'id' => 'so-en', '_csrf_token' => $csrf, 'redirect' => 'modulos-grupos/']));
        self::assertStringContainsString('previa=desativar', (string)$resposta->local);
        self::assertSame('A', $this->app->consultar("SELECT status FROM modulos_grupos WHERE id='so-en'")[0]['status']);
        $tela = $this->operador->get($resposta->local)->html;
        self::assertStringContainsString('organização no menu é afetada: 1', $tela);
        self::assertSame(1, preg_match('/data-confirmar-impacto href="([^"]+)"/', $tela, $m));
        $this->operador->get(ltrim(html_entity_decode($m[1]), '/'));
        self::assertSame('I', $this->app->consultar("SELECT status FROM modulos_grupos WHERE id='so-en'")[0]['status']);
    }

    /** A consulta diz o que `gestor_acesso()` faz, chamado de verdade na mesma requisição. */
    public function testOperacaoDesativadaValePeloModuloComoEmGestorAcesso(): void
    {
        $this->iniciar(1);
        $banco = $this->escrita();
        foreach (['pt-br', 'en'] as $idioma) $banco->exec("INSERT INTO modulos_operacoes (modulo_id, nome, id, operacao, status, language, versao) VALUES
            ('menus', 'Parada B', 'parada-b', 'parada', 'I', '$idioma', 1), ('menus', 'Apagada B', 'apagada-b', 'apagada', 'D', '$idioma', 1), ('menus', 'Fechada B', 'fechada-b', 'fechada', 'A', '$idioma', 1)");
        $banco = null;
        $esperado = ['livre-b' => true, 'parada-b' => true, 'apagada-b' => true, 'fechada-b' => false];
        $html = $this->operador->get('modulos/?consulta=permissoes&usuario=pessoa-b&sonda_acesso=1')->html;
        self::assertSame(1, preg_match('/<!--sonda:(.*?)-->/', $html, $m), 'sem sonda');
        self::assertSame($esperado, json_decode($m[1], true));

        $peloModulo = 'Vale pelo acesso ao módulo na verificação comum';
        foreach (['usuario=pessoa-b', 'perfil=so-b'] as $consulta) {
            $tabela = $this->quadro($this->operador->get("modulos/?consulta=permissoes&$consulta")->html, 'catalogo-permissoes', '</table>');
            foreach (['Parada B', 'Apagada B'] as $nome) self::assertMatchesRegularExpression("~Operação: $nome [^<]*</td><td>[^<]*</td><td>$peloModulo~", $tabela, $consulta);
            self::assertMatchesRegularExpression('~Operação: Livre B [^<]*</td><td>[^<]*</td><td>Vale</td>~', $tabela, $consulta);
            self::assertStringNotContainsString('Fechada B', $tabela, $consulta);
        }
    }

    public function testNomeDoGrupoSoParaQuemAbreGrupos(): void
    {
        $this->iniciar(5);
        $this->escrita()->exec("DELETE FROM usuarios_perfis_modulos WHERE perfil='catalogo' AND modulo IN ('modulos', 'modulos-grupos')");
        $html = $this->quadro($this->operador->get('modulos-operacoes/editar/?id=livre-a')->html, 'catalogo-vinculos');
        self::assertStringNotContainsString('Grupo do menu', $html);
        self::assertStringNotContainsString('modulos-grupos/', $html);
    }

    // ===== Apoio

    private function escrita(): PDO
    {
        $pdo = new PDO('sqlite:' . $this->app->banco(), null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('PRAGMA busy_timeout = 5000');

        return $pdo;
    }

    private function iniciar(int $perfil): void
    {
        $this->app = CadastroHttpIsolado::iniciar(['APP_ENV' => 'development'], static function (PDO $banco, string $pasta) use ($perfil): void {
            // Sonda do teste: no fim da requisição, com o Core carregado, pergunta ao `gestor_acesso()` pela conta 102.
            file_put_contents("$pasta/preludio.php", <<<'PHP'
<?php
if (isset($_GET['sonda_acesso'])) register_shutdown_function(static function (): void {
    $conta = ['id_usuarios' => 102, 'id_usuarios_perfis' => 7];
    $r = [];
    foreach (['livre-b', 'parada-b', 'apagada-b', 'fechada-b'] as $operacao) $r[$operacao] = gestor_acesso($operacao, 'menus', $conta);
    echo '<!--sonda:' . json_encode($r) . '-->';
});
PHP);
            foreach (['interface', 'modulos', 'modulos-operacoes'] as $modulo) CadastroHttpIsolado::recursosPendentes($banco, $modulo);
            $banco->exec("INSERT INTO usuarios_perfis (id_usuarios_perfis, nome, id, language, status) VALUES (5, 'Catálogo', 'catalogo', 'pt-br', 'A'), (6, 'Só A', 'so-a', 'pt-br', 'A'), (7, 'Só B', 'so-b', 'pt-br', 'A')");
            foreach (['modulos', 'modulos-operacoes', 'modulos-grupos', 'dashboard', 'forms'] as $modulo) $banco->exec("INSERT INTO usuarios_perfis_modulos (perfil, modulo) VALUES ('catalogo', '$modulo')");
            // Duas operações com a mesma chave em módulos diferentes, cada uma num perfil.
            foreach (['pt-br', 'en'] as $idioma) {
                $banco->exec("INSERT INTO modulos_operacoes (modulo_id, nome, id, operacao, status, language, versao) VALUES ('forms', 'Livre A', 'livre-a', 'comum', 'A', '$idioma', 1), ('menus', 'Livre B', 'livre-b', 'comum', 'A', '$idioma', 1)");
            }
            // Operação em uso só muda por quem a tem: o operador (perfil 1 ou 5) recebe a que edita.
            $banco->exec("INSERT INTO usuarios_perfis_modulos_operacoes (perfil, operacao) VALUES ('" . ($perfil === 1 ? 'administradores' : 'catalogo') . "', 'livre-a')");
            $banco->exec("INSERT INTO usuarios_perfis_modulos (perfil, modulo) VALUES ('so-b', 'menus')");
            $banco->exec("INSERT INTO usuarios_perfis_modulos_operacoes (perfil, operacao) VALUES ('so-a', 'livre-a'), ('so-b', 'livre-b')");
            $banco->prepare("UPDATE usuarios SET senha = ?, id_usuarios_perfis = ? WHERE usuario = 'admin'")->execute([password_hash(self::SENHA, PASSWORD_DEFAULT), $perfil]);
            $base = $banco->query("SELECT * FROM usuarios WHERE usuario = 'admin'")->fetch(PDO::FETCH_ASSOC);
            foreach ([[101, 6, 'pessoa-a'], [102, 7, 'pessoa-b']] as [$numero, $doPerfil, $login]) {
                $pessoa = ['id_usuarios' => $numero, 'id_usuarios_perfis' => $doPerfil, 'id' => $login, 'usuario' => $login, 'email' => "$login@example.invalid"] + $base;
                $banco->prepare('INSERT INTO usuarios (' . implode(',', array_keys($pessoa)) . ') VALUES (' . rtrim(str_repeat('?,', count($pessoa)), ',') . ')')->execute(array_values($pessoa));
            }
        });
        $this->operador = $this->app->visitante('203.0.113.8');
        $this->operador->post('signin/', ['usuario' => 'admin', 'senha' => self::SENHA] + $this->operador->get('signin/')->campos('_gestor-form-logar'));
        self::assertSame(200, $this->operador->get('modulos/')->status, $this->app->log('servidor'));
    }

    private function editarEConfirmar(string $rota, string $id, array $campos, string $query): void
    {
        $destino = "$rota/editar/" . ($query === '' ? '' : "?$query");
        $envio = $campos + $this->formulario("$rota/editar/?id=$id" . ($query === '' ? '' : "&$query"));
        $resposta = $this->operador->post($destino, $envio);
        if (preg_match('/name="confirmacao_impacto" value="([0-9a-f]+)"/', $resposta->html, $m)) $resposta = $this->operador->post($destino, ['confirmacao_impacto' => $m[1]] + $envio);
        self::assertContains($resposta->status, [301, 302, 303], "$rota $query " . $this->app->log('servidor'));
    }

    private function quadro(string $html, string $id, string $fim = '</div></div>'): string
    {
        $inicio = strpos($html, 'id="' . $id . '"');
        self::assertNotFalse($inicio, "sem o quadro $id");

        return substr($html, $inicio, strpos($html, $fim, $inicio) - $inicio);
    }

    private function estado(): array
    {
        $tudo = [];
        foreach (['modulos', 'modulos_operacoes', 'modulos_grupos'] as $tabela) $tudo[$tabela] = md5(json_encode($this->app->consultar("SELECT * FROM $tabela")));

        return $tudo;
    }

    private function concessoes(): array
    {
        return [$this->app->consultar('SELECT * FROM usuarios_perfis_modulos'), $this->app->consultar('SELECT * FROM usuarios_perfis_modulos_operacoes')];
    }

    private function formulario(string $rota): array
    {
        $resposta = $this->operador->get($rota);
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">' . $resposta->html);
        $xpath = new DOMXPath($dom);
        $campos = [];
        foreach ($xpath->query('//form[.//input[@name="_gestor-atualizar"]]//*[self::input or self::select][@name]') as $campo) {
            $nome = $campo->getAttribute('name');
            if ($campo->nodeName === 'select') $campos[$nome] = (string)$xpath->evaluate('string(.//option[@selected]/@value)', $campo);
            elseif ($campo->getAttribute('type') !== 'checkbox') $campos[$nome] = $campo->getAttribute('value');
            elseif ($campo->getAttribute('data-checked') === 'checked' || $campo->hasAttribute('checked')) $campos[$nome] = $campo->getAttribute('value') ?: 'on';
        }
        self::assertNotSame([], $campos, $rota . ' ' . $resposta->status . ' ' . $resposta->local);

        return $campos + ['_csrf_token' => $resposta->csrf()];
    }
}
