<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/auditoria.php';

/** REQ-444 / BATCH-454: mapa das ações, redação por lista permitida e fontes que gravam no registro consolidado. */
final class AuditoriaReq444Test extends TestCase
{
    /** O que nunca pode sair de um evento, no formato real de cada um. */
    private const ISCAS = [
        'pat' => 'c2f_pat_0a1b2c3d4e5f60718293a4b5c6d7e8f90a1b2c3d4e5f60718293a4b5c6d7e8f9', 'prefixo' => 'c2f_pat_0a1b2c3d', 'pat_cortado' => 'x-c2f_pat_0a1b2c3d4e5f', 'sha1' => 'da39a3ee5e6b4b0d3255bfef95601890afd80709', 'totp' => 'JBSWY3DPEHPK3PXP', 'pubID' => 'aB3dEf6HiJ9kLmN0pQrS',
        'hash' => '$2y$10$abcdefghijklmnopqrstuuXyZ0123456789ABCDEFGHIJKLMNOPQR', 'senha' => 'Senha Forte!2026', 'email' => 'ana.isca@example.invalid',
        'nome' => 'Ana Isca da Silva', 'ip' => '203.0.113.77', 'env' => 'smtp://usuario:valor@host', 'motivo_livre' => 'Pedido da Ana, ramal 12',
    ];

    public function testValorIscaNaoPassaEmNenhumaAcaoNemComoCampoDeclarado(): void
    {
        foreach (AUDITORIA_ACOES as $acao => $regra) {
            foreach (self::ISCAS as $tipo => $isca) {
                // Como campo não declarado, como valor de cada campo declarado, no recurso e no código da recusa.
                $campos = array_fill_keys(array_merge(array_keys(self::ISCAS), array_keys($regra['campos'] ?? []), ['alvo', 'conta', 'geracao', 'code', 'motivo', 'operador', 'resultado']), $isca);
                foreach ([$campos, array_map(static fn($v) => [$v, [$v]], $campos), array_map(static fn($v) => (object)['v' => $v], $campos)] as $forma) {
                    $evento = auditoria_mapear($acao, $forma);
                    self::assertNotNull($evento, $acao);
                    self::assertStringNotContainsStringIgnoringCase($isca, json_encode($evento, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "$acao: $tipo");
                    self::assertContains($evento['resultado'], AUDITORIA_RESULTADOS);
                }
            }
        }
    }

    /** As iscas têm o formato que o código gera, e nenhum identificador real cai na recusa. */
    public function testIscaDeChaveTemOFormatoRealEOSlugLegitimoPassa(): void
    {
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/usuario.php';
        self::assertSame(self::ISCAS['prefixo'], usuario_api_token_prefixo(self::ISCAS['pat']));
        self::assertMatchesRegularExpression('/^' . USUARIO_API_TOKEN_PREFIXO . '[0-9a-f]{64}$/D', self::ISCAS['pat']);
        self::assertStringContainsString(USUARIO_API_TOKEN_PREFIXO, AUDITORIA_FORMATOS['slug']);
        foreach (['read', 'write:pages', 'administradores', 'equipe-1', 'pt-br', '24h', 'c2f_pat', 'cafe-2026', 'deadbeef'] as $slug) self::assertMatchesRegularExpression(AUDITORIA_FORMATOS['slug'], $slug);
    }

    /** Recusa sem conta não entra no registro: qualquer visitante a repete sem limite. */
    public function testRecusaAnonimaFicaForaDoRegistro(): void
    {
        $fora = static fn(string $acao, array $campos, bool $servidor = false) => auditoria_recusa_anonima($acao, auditoria_mapear($acao, $campos), $servidor);
        foreach (['sem-convite-em-vigor', 'ja-conectado', 'geracao-divergente', 'link', 'perfil-invalido'] as $motivo) self::assertTrue($fora('convite-recusado', ['motivo' => $motivo]), $motivo);
        self::assertTrue($fora('passkey', ['evento' => 'entrada-recusada', 'motivo' => 'desafio']), 'não conta no limite de tentativas');
        self::assertFalse($fora('passkey', ['evento' => 'entrada-recusada', 'motivo' => 'recusada']), 'conta no limite de tentativas');
        self::assertFalse($fora('convite-recusado', ['operador' => 10, 'motivo' => 'convite-conflito']));
        foreach (['convite-gerado' => ['operador' => 10], 'convite-revogado' => ['operador' => 10], 'convite-concluido' => ['geracao' => 1]] as $acao => $campos) self::assertFalse($fora($acao, $campos), $acao);
        self::assertFalse($fora('pacote-recusado', ['operador' => 0], true), 'a linha de comando é o servidor');
    }

    /** Uma linha gravada por fora, com segredo e com campo que a ação não declara, também não aparece na leitura. */
    public function testSaidaReaplicaAListaPermitida(): void
    {
        $_ENV['EMAIL_PASS'] = 'segredo-em-uso-444';
        try {
            $linha = ['uid' => str_repeat('a', 32), 'instalacao_id' => str_repeat('b', 32), 'instante' => 1, 'classe' => 'pat', 'acao' => 'pat-criado', 'resultado' => 'ok', 'codigo' => null,
                'canal' => 'web', 'autor_tipo' => 'conta', 'id_usuarios_autor' => 7, 'recurso_tipo' => 'pat', 'recurso_id' => '3',
                'diferenca' => json_encode(['escopos' => ['read', 'segredo-em-uso-444', 'A B'], 'token' => self::ISCAS['pat'], 'expiracao' => self::ISCAS['nome']])];
            $item = auditoria_item($linha);
        } finally {
            unset($_ENV['EMAIL_PASS']);
        }
        self::assertSame(['escopos'], array_column($item['diferenca'], 'campo'));
        self::assertStringNotContainsString('segredo-em-uso-444', json_encode($item));
        self::assertArrayNotHasKey('instalacao_id', $item);
        self::assertSame([], auditoria_item(['diferenca' => '{"x":1}', 'acao' => 'desconhecida'] + $linha)['diferenca']);
        self::assertSame([], auditoria_item(['diferenca' => 'não é json'] + $linha)['diferenca']);
    }

    public function testCampoNaoDeclaradoSaiEAcaoDesconhecidaNaoEntra(): void
    {
        self::assertNull(auditoria_mapear('acao-que-nao-existe', ['operador' => 1]));
        self::assertNull(auditoria_mapear('segundo-fator', ['evento' => 'recuperado', 'conta' => 3]), 'a recuperação tem evento próprio');
        $evento = auditoria_mapear('conta-alterada', ['operador' => '10', 'alvo' => 12, 'campos' => ['perfil', 'Ruim!', 'situacao'], 'extra' => 'x']);
        self::assertSame(['classe' => 'concessoes', 'resultado' => 'ok', 'codigo' => null, 'recurso_tipo' => 'usuario', 'recurso_id' => '12', 'autor' => 10,
            'diferenca' => ['campos' => ['perfil', 'situacao']]], $evento);
        $lista = auditoria_diferenca(['campos' => 'slug[]'], ['campos' => array_map(static fn(int $n) => "c$n", range(1, AUDITORIA_LISTA_MAX + 7))]);
        self::assertSame([AUDITORIA_LISTA_MAX, '7'], [count($lista['campos']), $lista['omitidos']]);
    }

    public function testResultadoCodigoEAutorDeCadaAcao(): void
    {
        foreach ([
            'publicacao-incerta' => 'incerto', 'publicacao-falhou-ao-gravar' => 'falhou', 'publicacao-recusada' => 'recusado', 'publicacao-alterada' => 'ok',
            'vinculo-nao-concedido' => 'falhou', 'vinculo-recusado' => 'recusado', 'segundo-fator-nao-recuperado' => 'falhou', 'modo-nao-alterado' => 'falhou',
            'convite-recusado' => 'recusado', 'convite-gerado' => 'ok', 'passkey' => 'recusado', 'conta-recusada' => 'recusado', 'pacote-recusado' => 'recusado',
        ] as $acao => $esperado) {
            self::assertSame($esperado, auditoria_mapear($acao, [])['resultado'], $acao);
        }
        // Ação sem nome próprio para a falha.
        self::assertSame(['falhou', 'segredo-ausente'], array_values(array_intersect_key(auditoria_mapear('vinculo-relacrado', ['code' => 'SEGREDO_AUSENTE']), ['resultado' => 1, 'codigo' => 1])));
        self::assertSame(['ok', null], array_values(array_intersect_key(auditoria_mapear('vinculo-relacrado', ['code' => 'OK']), ['resultado' => 1, 'codigo' => 1])));
        self::assertSame('incerto', auditoria_mapear('segredos', ['mudou' => ['A_B'], 'resultado' => 'incerto'])['resultado']);
        self::assertSame(12, auditoria_mapear('segundo-fator', ['evento' => 'ativado', 'conta' => 12])['autor'], 'o autor é a própria conta');
        self::assertSame(0, auditoria_mapear('chaves-revogadas', ['operador' => 0, 'alvo' => 12])['autor']);
        foreach (AUDITORIA_ACOES as $acao => $regra) {
            self::assertContains($regra['classe'], AUDITORIA_CLASSES, $acao);
            self::assertLessThanOrEqual(60, strlen($acao));
            foreach ($regra['campos'] ?? [] as $formato) self::assertArrayHasKey(str_replace('[]', '', $formato), AUDITORIA_FORMATOS, $acao);
        }
    }

    /** Ação nova sem entrada no mapa sumiria do registro em silêncio. */
    public function testTodaAcaoAuditadaNoCodigoEstaNoMapa(): void
    {
        $usadas = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(CONN2FLOW_GESTOR_ROOT, FilesystemIterator::SKIP_DOTS)) as $arquivo) {
            $caminho = str_replace('\\', '/', $arquivo->getPathname());
            if (!str_ends_with($caminho, '.php') || str_contains($caminho, '/vendor/')) continue;
            $codigo = (string)file_get_contents($caminho);
            preg_match_all('/(autoridade_auditar|auditoria_registrar|perfil_usuario_sessoes_registrar|cadastro_convite_auditar)\((?!string )((?:[^,()]|\((?:[^()]|\([^()]*\))*\))*),/', $codigo, $chamadas, PREG_SET_ORDER);
            foreach ($chamadas as [, $funcao, $argumento]) {
                preg_match_all("/'([a-z][a-z-]*)'/", $argumento, $textos);
                // Índices e comparações dentro da escolha não são ações.
                $acoes = array_diff($textos[1], ['ok', 'incerta', 'convite-gerar']);
                if (!$acoes) self::assertMatchesRegularExpression('/^\$(acao|evento)$/', trim($argumento), "$caminho: ação montada em execução");
                foreach ($acoes as $acao) $usadas[($funcao === 'cadastro_convite_auditar' ? 'convite-' : '') . $acao] = $caminho;
            }
            preg_match_all('/ambiente_segredos_auditar\(\s*(?:\[|Array\()(.*?)\);/s', $codigo, $segredos);
            preg_match_all("/'([a-z]+)' =>/", implode("\n", $segredos[1]), $verbos);
            foreach ($verbos[1] as $verbo) self::assertArrayHasKey($verbo, AUDITORIA_ACOES['segredos']['campos'], $caminho);
        }
        unset($usadas['convite-']);
        self::assertSame([], array_diff_key($usadas, AUDITORIA_ACOES));
        self::assertGreaterThanOrEqual(35, count($usadas), 'a varredura deixou de achar as chamadas');
        self::assertSame([], array_values(array_diff(array_keys(AUDITORIA_ACOES), array_keys($usadas))), 'ação no mapa que ninguém grava');
    }

    /** DEC-136: o registro só cresce. */
    public function testBibliotecaNaoAlteraNemApagaLinha(): void
    {
        $codigo = (string)preg_replace('#/\*.*?\*/|//[^\n]*#s', '', (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/bibliotecas/auditoria.php'));
        self::assertDoesNotMatchRegularExpression('/\b(UPDATE|DELETE|TRUNCATE|DROP|REPLACE\s+INTO|banco_update\w*|banco_delete\w*)\b/i', $codigo);
        self::assertSame(1, substr_count($codigo, 'INSERT INTO'));
        $fora = [];
        foreach (['bibliotecas', 'modulos', 'controladores'] as $pasta) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(CONN2FLOW_GESTOR_ROOT . '/' . $pasta, FilesystemIterator::SKIP_DOTS)) as $arquivo) {
                if ($arquivo->getExtension() === 'php' && $arquivo->getFilename() !== 'auditoria.php' && str_contains((string)file_get_contents($arquivo->getPathname()), 'auditoria_eventos')) $fora[] = $arquivo->getFilename();
            }
        }
        self::assertSame([], $fora, 'só a biblioteca toca a tabela');
    }

    public function testRetencaoSoAceitaNumeroPositivo(): void
    {
        global $_CONFIG;
        $antes = $_CONFIG['auditoria'] ?? null;
        foreach ([[null, 0], [0, 0], [-5, 0], [90, 90]] as [$valor, $esperado]) {
            $_CONFIG['auditoria'] = ['retencao-dias' => $valor];
            self::assertSame($esperado, auditoria_retencao_dias());
        }
        $_CONFIG['auditoria'] = $antes;
    }
}
