<?php
/**
 * Choques das entregas no banco (tabela `atualizacoes_choques`) — req-199 / BATCH-205.
 *
 * Liga o motor puro de `instalacao-manifesto.php` ao registro: lista, detalhe com as duas versões e
 * resolução. Usada pelo painel (`admin-atualizacoes`) e pela API (`/_api/project/conflicts` e `/resolve`),
 * para que a decisão seja a mesma venha de onde vier (painel, CLI, extensão do VS Code).
 */

// REQ-286: o atualizador pode ter carregado a biblioteca do staging (outro caminho); incluir a instalada de novo
// redeclararia as funções (erro fatal no fim da etapa de banco).
if (!function_exists('instalacao_planejar')) require_once __DIR__ . '/instalacao-manifesto.php';

/** A tabela existe (a migração pode não ter rodado ainda). */
function atualizacoes_choques_disponivel(): bool {
    if (!function_exists('banco_query')) return false;
    $r = @banco_query("SHOW TABLES LIKE 'atualizacoes_choques'");
    return $r && banco_num_rows($r) > 0;
}

/**
 * Choques do registro, mais recentes primeiro.
 *
 * @param bool $pendentes Só os sem resolução.
 * @return array Linhas sem o diff (id, data_criacao, origem, camada, versao, caminho, tipo, motivo,
 *               camada_dona, copia, resolucao, resolvido_em, resolvido_por, acoes).
 */
function atualizacoes_choques_listar(bool $pendentes = true, int $limite = 100): array {
    if (!atualizacoes_choques_disponivel()) return [];
    $limite = max(1, min(500, $limite));
    $res = banco_query('SELECT id_atualizacoes_choques AS id, data_criacao, execucao, origem, camada, versao, caminho, tipo, motivo, camada_dona, copia, resolucao, resolvido_em, resolvido_por'
        . ' FROM atualizacoes_choques' . ($pendentes ? ' WHERE resolucao IS NULL' : '') . ' ORDER BY id_atualizacoes_choques DESC LIMIT ' . $limite);
    $out = [];
    if ($res) while ($r = banco_fetch_assoc($res)) {
        $r['id'] = (int)$r['id'];
        $r['acoes'] = $r['resolucao'] ? [] : instalacao_choque_acoes($r);
        $out[] = $r;
    }
    return $out;
}

/**
 * REQ-286: resolve sozinhos os choques de arquivo que perderam o objeto (`instalacao_choque_superado`): o disco
 * já tem a versão entregue, ou o arquivo retirado já não existe. Nada muda no disco; só o registro.
 * Chamada depois de gravar os choques de uma entrega (atualização do sistema e deploy de projeto).
 *
 * @return int Quantos choques foram marcados como `superado`.
 */
function atualizacoes_choques_resolver_superados(string $base): int {
    // Biblioteca do manifesto anterior (sem a regra) carregada no processo: não faz nada.
    if (!function_exists('instalacao_choque_superado') || !atualizacoes_choques_disponivel()) return 0;
    $res = banco_query("SELECT id_atualizacoes_choques, caminho, camada, tipo, motivo, hash_novo FROM atualizacoes_choques WHERE resolucao IS NULL AND tipo IN ('arquivo','retirada')");
    if (!$res) return 0;
    $manifestos = instalacao_manifestos($base);
    $ids = [];
    while ($c = banco_fetch_assoc($res)) {
        if (instalacao_choque_superado($base, $c, $manifestos)) $ids[] = (int)$c['id_atualizacoes_choques'];
    }
    foreach (array_chunk($ids, 200) as $lote) {
        banco_query("UPDATE atualizacoes_choques SET resolucao='superado', resolvido_em=NOW(), resolvido_por='automático' WHERE resolucao IS NULL AND id_atualizacoes_choques IN (" . implode(',', $lote) . ')');
    }
    return count($ids);
}

/**
 * REQ-286: decisão em lote, com a confirmação do operador feita na tela. Cada choque passa pelo mesmo motor da
 * decisão individual (`atualizacoes_choques_resolver`); o que não aceita a ação (ex.: `sobrescrever` num
 * `sobreposto`) fica pendente e é contado. Mescla não existe em lote.
 *
 * REQ-442 (BL-181): os JS e CSS sobrescritos são publicados em `dist/` uma vez só, no fim. O que não chegar a
 * `dist/` conta como falha e continua pendente (`dist_falhou`); os outros são resolvidos.
 *
 * @param array $filtro `['versao' => ?, 'origem' => ?, 'camada' => ?]` (vazio: todos os pendentes).
 * @return array ['ok' => bool, 'erro' => string, 'resolvidos' => n, 'pulados' => n, 'falhas' => [id => erro], 'dist_falhou' => bool]
 */
function atualizacoes_choques_resolver_lote(string $base, array $filtro, string $acao, string $quem): array {
    $out = ['ok' => false, 'erro' => '', 'resolvidos' => 0, 'pulados' => 0, 'falhas' => [], 'dist_falhou' => false];
    if (!in_array($acao, ['manter', 'sobrescrever'], true)) { $out['erro'] = 'decisão em lote só aceita manter ou sobrescrever'; return $out; }
    if (!atualizacoes_choques_disponivel()) { $out['erro'] = 'registro de choques indisponível'; return $out; }
    $w = ['resolucao IS NULL'];
    foreach (['versao', 'origem', 'camada'] as $k) {
        if (isset($filtro[$k]) && $filtro[$k] !== '') $w[] = $k . "='" . banco_escape_field((string)$filtro[$k]) . "'";
    }
    $res = banco_query('SELECT id_atualizacoes_choques, motivo, caminho, camada FROM atualizacoes_choques WHERE ' . implode(' AND ', $w) . ' ORDER BY id_atualizacoes_choques DESC');
    $itens = [];
    if ($res) while ($l = banco_fetch_assoc($res)) $itens[] = $l;
    $aPublicar = [];
    foreach ($itens as $l) {
        if (!in_array($acao, instalacao_choque_acoes($l), true)) { $out['pulados']++; continue; }
        $id = (int)$l['id_atualizacoes_choques'];
        // Versão anterior de um choque já aplicado neste lote: o registro do mais novo resolve as duas.
        $arquivo = $l['camada'] . '|' . $l['caminho'];
        if (isset($aPublicar[$arquivo])) continue;
        $r = atualizacoes_choques_aplicar($base, $id, $acao, null);
        if (!$r['ok']) {
            if ($r['erro'] !== '' && strpos($r['erro'], 'já resolvido') === false) $out['falhas'][$id] = $r['erro'];
            continue;
        }
        if (atualizacoes_choques_exige_dist($r['choque'], $acao)) { $aPublicar[$arquivo] = $r['choque']; continue; }
        atualizacoes_choques_registrar_decisao($r['choque'], $acao, $quem);
        $out['resolvidos'] += 1;
    }
    if ($aPublicar) {
        $semDist = atualizacoes_choques_publicar_dist($base, $aPublicar);
        $out['dist_falhou'] = $semDist !== [];
        foreach ($aPublicar as $c) {
            if (in_array($c['id'], $semDist, true)) { $out['falhas'][$c['id']] = ATUALIZACOES_CHOQUES_ERRO_DIST; continue; }
            atualizacoes_choques_registrar_decisao($c, $acao, $quem);
            $out['resolvidos'] += 1;
        }
    }
    $out['ok'] = true;
    return $out;
}

/**
 * REQ-286: entregas com choques pendentes, para a decisão em lote: `[['versao','origem','camada','total'], ...]`.
 */
function atualizacoes_choques_entregas_pendentes(): array {
    if (!atualizacoes_choques_disponivel()) return [];
    $res = banco_query('SELECT versao, origem, camada, COUNT(*) AS total, MAX(id_atualizacoes_choques) AS ultimo FROM atualizacoes_choques WHERE resolucao IS NULL GROUP BY versao, origem, camada ORDER BY ultimo DESC');
    $out = [];
    if ($res) while ($l = banco_fetch_assoc($res)) $out[] = ['versao' => (string)$l['versao'], 'origem' => (string)$l['origem'], 'camada' => (string)$l['camada'], 'total' => (int)$l['total']];
    return $out;
}

/** Uma linha do registro (com o diff), ou null. */
function atualizacoes_choques_obter(int $id): ?array {
    if (!atualizacoes_choques_disponivel()) return null;
    $res = banco_query('SELECT * FROM atualizacoes_choques WHERE id_atualizacoes_choques=' . (int)$id . ' LIMIT 1');
    $r = $res ? banco_fetch_assoc($res) : null;
    if (!$r) return null;
    $r['id'] = (int)$r['id_atualizacoes_choques'];
    $r['acoes'] = $r['resolucao'] ? [] : instalacao_choque_acoes($r);
    return $r;
}

/**
 * Detalhe para quem decide: a linha, as duas versões (no ar e nova) e o diff. Binário vai em base64.
 *
 * @return array|null ['choque' => linha, 'no_ar' => string|null, 'nova' => string|null, 'binario' => bool, 'codificacao' => 'texto'|'base64']
 */
function atualizacoes_choques_detalhe(string $base, int $id): ?array {
    $c = atualizacoes_choques_obter($id);
    if (!$c) return null;
    $v = instalacao_choque_versoes($base, $c);
    $b64 = $v['binario'];
    $cod = function ($t) use ($b64) { return $t === null ? null : ($b64 ? base64_encode($t) : $t); };
    return ['choque' => $c, 'no_ar' => $cod($v['no_ar']), 'nova' => $cod($v['nova']), 'binario' => $b64, 'codificacao' => $b64 ? 'base64' : 'texto'];
}

/**
 * req-199 / BATCH-207: choque de **registro** (`db:<tabela>?<chave>`), de uma retirada declarativa em que o
 * registro foi editado online. `sobrescrever` aceita a retirada (`status='D'` quando a tabela tem status,
 * senão sai); `manter` deixa o registro (o manifesto do dono já não o lista, então não volta a chocar).
 *
 * @return array ['ok' => bool, 'erro' => string, 'acao' => string]
 */
function atualizacoes_choques_resolver_registro(array $c, string $acao): array {
    if (!in_array($acao, instalacao_choque_acoes($c), true)) return ['ok' => false, 'erro' => 'decisão "' . $acao . '" não vale para este choque', 'acao' => $acao];
    if ($acao === 'manter') return ['ok' => true, 'erro' => '', 'acao' => $acao];
    $u = parse_url((string)$c['caminho']);
    $tabela = (string)($u['path'] ?? '');
    parse_str((string)($u['query'] ?? ''), $chave);
    if (($u['scheme'] ?? '') !== 'db' || !preg_match('/^[a-zA-Z0-9_]+$/', $tabela) || !$chave) return ['ok' => false, 'erro' => 'registro inválido: ' . $c['caminho'], 'acao' => $acao];
    $cols = [];
    $res = banco_query('SHOW COLUMNS FROM `' . $tabela . '`');
    if ($res) while ($l = banco_fetch_assoc($res)) $cols[$l['Field']] = true;
    $conds = [];
    foreach ($chave as $col => $v) {
        if ($col === 'language' && !isset($cols['language']) && isset($cols['linguagem_codigo'])) $col = 'linguagem_codigo';
        if (!preg_match('/^[a-zA-Z0-9_]+$/', (string)$col) || !isset($cols[$col])) continue;
        $conds[] = '`' . $col . "`='" . banco_escape_field((string)$v) . "'";
    }
    if (!$conds) return ['ok' => false, 'erro' => 'chave do registro sem colunas válidas', 'acao' => $acao];
    $where = implode(' AND ', $conds);
    $ok = isset($cols['status'])
        ? banco_query('UPDATE `' . $tabela . "` SET `status`='D' WHERE " . $where)
        : banco_query('DELETE FROM `' . $tabela . '` WHERE ' . $where);
    return $ok ? ['ok' => true, 'erro' => '', 'acao' => $acao] : ['ok' => false, 'erro' => 'falha ao retirar o registro', 'acao' => $acao];
}

/** Erro da decisão cujo arquivo foi gravado, mas não chegou a `dist/` (o painel troca pelo texto traduzido). */
const ATUALIZACOES_CHOQUES_ERRO_DIST = 'arquivo sobrescrito, mas a publicação em dist/ falhou; o choque continua pendente';

/**
 * Caminho em `dist/` de um arquivo do gestor, pelo contrato de `recursos_dist_mapear_fonte()`. O `.min.js` usa o
 * caminho do arquivo de autoria, porque é ele que vai para lá. Devolve '' quando o arquivo não é publicado.
 */
function atualizacoes_choques_dist_url(string $rel): string {
    if (!function_exists('recursos_dist_mapear_fonte')) require_once __DIR__ . '/recursos.php';
    return recursos_dist_mapear_fonte(preg_replace('/\.min\.js$/i', '.js', $rel));
}

/** REQ-442 (BL-181): a decisão sobrescreveu um JS ou CSS que o navegador recebe de `dist/`? */
function atualizacoes_choques_exige_dist(array $c, string $acao): bool {
    $rel = (string)($c['caminho'] ?? '');
    return $acao === 'sobrescrever' && ($c['tipo'] ?? '') !== 'registro' && preg_match('/\.(js|css)$/i', $rel)
        && atualizacoes_choques_dist_url($rel) !== '';
}

/**
 * REQ-442 (BL-181): republica `dist/` pela rotina do deploy, sem remover nada, e confere o arquivo de cada choque
 * (`dist_publicacao_divergentes()`). Falha em arquivo de fora destes choques só vai para o log.
 *
 * Instalação que nunca publicou `dist/` entrega os assets direto da árvore do gestor: não há cópia defasada e nada
 * é criado.
 *
 * @param array $choques Linhas já aplicadas no disco (`id`, `caminho`).
 * @return int[] Ids dos choques cujo arquivo não chegou a `dist/`.
 */
function atualizacoes_choques_publicar_dist(string $base, array $choques): array {
    $dist = rtrim((string)($GLOBALS['_GESTOR']['dist-path'] ?? ''), '/\\');
    if ($dist === '' || !file_exists($dist . '/.manifest.json')) return [];
    if (!function_exists('dist_publicar_completo')) require_once __DIR__ . '/dist-publicacao.php';
    $falhas = [];
    $r = dist_publicar_completo($base, $dist, ['preservar_modo' => true, 'relatar' => static function (string $acao, string $url) use (&$falhas): void {
        if ($acao === 'falha') $falhas[] = $url;
    }]);
    if ($r['falhas']) error_log('[atualizacoes-choques] publicação em dist/ com ' . $r['falhas'] . ' falha(s): ' . ($falhas ? implode(', ', array_slice($falhas, 0, 10)) : $dist));

    $urls = [];
    foreach ($choques as $c) $urls[$c['id']] = atualizacoes_choques_dist_url((string)$c['caminho']);
    return array_keys(array_intersect($urls, dist_publicacao_divergentes($base, $dist, array_values($urls))));
}

/**
 * Aplica a decisão no disco (ou no registro do banco), sem marcar o choque como resolvido.
 *
 * @return array ['ok' => bool, 'erro' => string, 'choque' => linha|null]
 */
function atualizacoes_choques_aplicar(string $base, int $id, string $acao, ?string $mesclado): array {
    $c = atualizacoes_choques_obter($id);
    if (!$c) return ['ok' => false, 'erro' => 'choque não encontrado', 'choque' => null];
    if ($c['resolucao']) return ['ok' => false, 'erro' => 'choque já resolvido (' . $c['resolucao'] . ')', 'choque' => $c];
    $r = ($c['tipo'] ?? '') === 'registro' ? atualizacoes_choques_resolver_registro($c, $acao) : instalacao_choque_resolver($base, $c, $acao, $mesclado);
    return ['ok' => $r['ok'], 'erro' => $r['erro'], 'choque' => $c];
}

/**
 * Registra a decisão já aplicada: a linha e as outras pendentes do mesmo arquivo e camada (versões anteriores do
 * mesmo choque) recebem a resolução, a data e quem decidiu.
 *
 * @return int Linhas resolvidas (no mínimo 1).
 */
function atualizacoes_choques_registrar_decisao(array $c, string $acao, string $quem): int {
    $e = function ($v) { return banco_escape_field((string)$v); };
    banco_query("UPDATE atualizacoes_choques SET resolucao='" . $e($acao) . "', resolvido_em=NOW(), resolvido_por='" . $e(substr($quem, 0, 150)) . "'"
        . " WHERE resolucao IS NULL AND caminho='" . $e($c['caminho']) . "' AND camada='" . $e($c['camada']) . "'");
    return max(1, banco_linhas_afetadas() ?? 1);
}

/**
 * Aplica a decisão (motor) e registra. Só `sobrescrever` num JS ou CSS também republica `dist/`: `mesclar` grava o
 * arquivo, mas a cópia em `dist/` espera a próxima publicação. Se o arquivo sobrescrito não chegar a `dist/`, o choque
 * continua pendente: repetir `sobrescrever` grava o mesmo conteúdo e tenta publicar de novo.
 *
 * @return array ['ok' => bool, 'erro' => string, 'acao' => string, 'resolvidos' => int, 'dist_falhou' => bool]
 */
function atualizacoes_choques_resolver(string $base, int $id, string $acao, ?string $mesclado, string $quem): array {
    $falha = function (string $erro, bool $dist = false) use ($acao) { return ['ok' => false, 'erro' => $erro, 'acao' => $acao, 'resolvidos' => 0, 'dist_falhou' => $dist]; };
    $r = atualizacoes_choques_aplicar($base, $id, $acao, $mesclado);
    if (!$r['ok']) return $falha($r['erro']);
    if (atualizacoes_choques_exige_dist($r['choque'], $acao) && atualizacoes_choques_publicar_dist($base, [$r['choque']])) return $falha(ATUALIZACOES_CHOQUES_ERRO_DIST, true);
    return ['ok' => true, 'erro' => '', 'acao' => $acao, 'resolvidos' => atualizacoes_choques_registrar_decisao($r['choque'], $acao, $quem), 'dist_falhou' => false];
}
