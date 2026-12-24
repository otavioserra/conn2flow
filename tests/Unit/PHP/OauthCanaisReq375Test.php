<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/oauth-canais.php';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/usuario.php';

/** REQ-375 / BATCH-385 — regras puras de canal, renovação, encerramento e medição (`oauth-canais.php`). */
final class OauthCanaisReq375Test extends TestCase
{
    public function testCanalVemSoDaMarcaDoEmissorNuncaDoEscopo(): void
    {
        self::assertSame('mobile', oauth_canal_de_claims(['oauth_canal' => 'mobile', 'scope' => 'read']));
        self::assertSame('distribuido', oauth_canal_de_claims(['oauth_canal' => 'distribuido']));
        foreach ([[], ['scope' => 'mobile'], ['scope' => 'distributed'], ['oauth_canal' => 'MOBILE'], ['oauth_canal' => 'outro'],
            ['oauth_canal' => null], ['oauth_canal' => ['mobile']], ['canal' => 'mobile']] as $claims) {
            self::assertSame('legado', oauth_canal_de_claims($claims), json_encode($claims));
        }
    }

    public function testRenovacaoSoAceitaCanalAtivoENuncaAmplia(): void
    {
        $base = ['id_usuarios' => 1, 'id_usuarios_perfis' => 1];
        foreach ([null, 'mobile', 'distribuido', 'legado', 'outro'] as $canal) {
            foreach (['read', 'write', 'read write', 'mobile', 'read mobile', 'distributed', 'DISTRIBUTED', 'mobile distributed', 'deploy', '', null, ['distributed']] as $scope) {
                foreach ([null, OAUTH_CANAL_DISTRIBUIDO] as $rota) {
                    $claims = ['scope' => $scope] + ($canal === null ? [] : ['oauth_canal' => $canal]);
                    $r = oauth_renovacao_decidir($claims, $rota);
                    $caso = json_encode([$claims, $rota, $r]);
                    $esperado = $rota === null ? $canal === 'mobile' : ($canal === 'distribuido' || ($canal === null && $scope === 'distributed'));
                    self::assertSame($esperado, $r['permitido'], $caso);
                    if (!$esperado) { self::assertSame('', $r['scope'], $caso); continue; }
                    self::assertSame($rota === null ? ['mobile', 'mobile'] : ['distributed', 'distribuido'], [$r['scope'], $r['oauth_canal']], $caso);
                    self::assertNotContains('deploy', usuario_api_escopos_efetivos($base + ['scope' => $r['scope']]), $caso);
                }
            }
        }
        self::assertSame('encerrado', oauth_renovacao_decidir(['scope' => 'read'])['motivo']);
        self::assertSame('canal-distribuido', oauth_renovacao_decidir(['oauth_canal' => 'distribuido'])['motivo']);
        self::assertSame('canal-incompativel', oauth_renovacao_decidir(['oauth_canal' => 'legado', 'scope' => 'distributed'], 'distribuido')['motivo'], 'página imitando o canal');
    }

    /** O corte é definitivo: não há chave, no ambiente nem no código, que devolva o canal legado. */
    public function testLegadoNaoTemChaveDeReabertura(): void
    {
        foreach (['mobile' => true, 'distribuido' => true, 'legado' => false, 'outro' => false, '' => false] as $canal => $ativo) self::assertSame($ativo, oauth_canal_ativo($canal), $canal);

        foreach (['bibliotecas/oauth-canais.php', 'bibliotecas/oauth2.php'] as $arquivo) {
            self::assertStringNotContainsString('$_ENV', (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/' . $arquivo), $arquivo);
        }
        $achados = [];
        $arvore = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator(CONN2FLOW_GESTOR_ROOT, FilesystemIterator::SKIP_DOTS),
            // `autenticacoes/` guarda o .env das instalações: não é lido aqui. `autenticacoes.exemplo/` é o modelo.
            static fn($f) => !$f->isDir() || !in_array($f->getFilename(), ['vendor', 'node_modules', 'autenticacoes', 'logs', 'temp', 'assets', 'contents'], true)
        ));
        foreach ($arvore as $arquivo) {
            if (!in_array($arquivo->getExtension(), ['php', 'json', 'env', 'exemplo', 'example', 'html', 'js', ''], true)) continue;
            if (str_contains((string)file_get_contents($arquivo->getPathname()), 'OAUTH_LEGADO_ENCERRADO')) $achados[] = $arquivo->getFilename();
        }
        self::assertSame([], $achados);
    }

    public function testCaminhosEncerrados(): void
    {
        foreach (['oauth-authenticate', 'oauth-authenticate-2fa'] as $rota) {
            foreach ([$rota, "$rota/", "/$rota/", strtoupper($rota) . '/', "pt-br/$rota", "en/$rota/", "EN//$rota/"] as $caminho) self::assertTrue(oauth_encerrado_rota($caminho), $caminho);
        }
        foreach (['', '/', 'signin/', 'oauth-callback/', 'oauth-authenticate-3/', 'x-oauth-authenticate/', 'docs/oauth-authenticate/', 'oauth-authenticate/ajuda/', '_api/oauth/', null, ['oauth-authenticate']] as $caminho) {
            self::assertFalse(oauth_encerrado_rota($caminho), json_encode($caminho));
        }
    }

    public function testTipoEGrupoDaMedicao(): void
    {
        $id = ['id_usuarios' => 7];
        self::assertSame('pat', oauth_uso_tipo($id + ['api_token' => true, 'escopos_legado' => false]));
        self::assertSame('pat-legado', oauth_uso_tipo($id + ['api_token' => true, 'escopos_legado' => true]));
        self::assertSame('mobile', oauth_uso_tipo($id + ['oauth_canal' => 'mobile', 'scope' => 'mobile']));
        self::assertSame('distribuido', oauth_uso_tipo($id + ['oauth_canal' => 'distribuido']));
        self::assertSame('legado', oauth_uso_tipo($id + ['scope' => 'mobile']));
        foreach ([false, null, [], 'x', ['scope' => 'read']] as $invalido) self::assertSame('invalido', oauth_uso_tipo($invalido));

        self::assertSame('project', oauth_uso_grupo('project'));
        self::assertSame('modulo', oauth_uso_grupo('qualquer-coisa'), 'texto da URL não vira linha própria');
        self::assertNull(oauth_uso_grupo('modulo-distribuido'));
    }
}
