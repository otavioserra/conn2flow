<?php
/**
 * REQ-444: registro consolidado das ações administrativas (`auditoria_eventos`).
 *
 * - Uma linha por ação, gravada por quem a executou, depois dela. Só de acréscimo: aqui não há função que altere ou apague linha.
 * - Quem registra carrega esta biblioteca só se ela existir: sem ela, a ação conclui e nada é gravado.
 * - Melhor esforço: a falha ao gravar vai para o `error_log`, sem os dados do evento, e nunca derruba a ação.
 * - Redação por lista permitida: cada ação declara em `AUDITORIA_ACOES` os campos que grava, e o resto é descartado. Segredo e chave
 *   do `.env` entram só pelo nome. IP, navegador, nome, e-mail e motivo em texto livre nunca entram.
 * - Toda leitura é da instalação atual, e a conexão distribuída não grava nem lê.
 */

// Sem uma delas nada é gravado nem lido (`auditoria_disponivel()`), e quem chamou segue.
foreach (['administracao-vinculo', 'ambiente-segredos'] as $auditoriaBiblioteca) {
    if (is_file(__DIR__ . '/' . $auditoriaBiblioteca . '.php')) require_once __DIR__ . '/' . $auditoriaBiblioteca . '.php';
}
unset($auditoriaBiblioteca);

const AUDITORIA_TABELA = 'auditoria_eventos';
const AUDITORIA_VERSAO = 1;
const AUDITORIA_CLASSES = ['concessoes', 'fatores', 'sessoes', 'pat', 'configuracao'];
const AUDITORIA_RESULTADOS = ['ok', 'recusado', 'falhou', 'incerto'];
const AUDITORIA_CANAIS = ['web', 'app', 'distribuido', 'pat', 'cli', 'cron', 'desconhecido'];
const AUDITORIA_LISTA_MAX = 100;

/**
 * Formato aceito em cada campo. Valor fora dele é descartado, sem deixar rastro do que era.
 *
 * `chave` é nome de variável do `.env` (com algarismo, só se tiver `_`); `hex` é o `uid` de um vínculo; `slug` cobre identificadores e escopos; `codigo` é o da recusa, sem
 * algarismos, para uma chave em base32 não passar por ele. O `slug` recusa o prefixo da chave de API (`USUARIO_API_TOKEN_PREFIXO`) em
 * qualquer posição e o que começa como resumo ou token em hexadecimal.
 */
const AUDITORIA_FORMATOS = [
    'numero' => '/^\d{1,18}$/D',
    'codigo' => '/^[a-z][a-z-]{0,59}$/D',
    'slug' => '/^(?!.*c2f_pat_)(?![0-9a-f]{32})[a-z0-9][a-z0-9_:-]{0,59}$/D',
    'hex' => '/^[0-9a-f]{32}$/D',
    'chave' => '/^[A-Z](?:[A-Z_]{1,63}|(?=[A-Z0-9]*_)[A-Z0-9_]{1,63})$/D',
    'data' => '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D',
];

/**
 * Ações registradas. Ação ausente daqui não é gravada; campo ausente de `campos` é descartado.
 *
 * `classe`; `recurso` => [tipo, campo com o id, formato]; `campos` => formato, com `[]` para lista; `resultado` quando o nome da ação
 * não o diz; `autor` => campo com a conta de quem agiu, no lugar de `operador`.
 */
const AUDITORIA_ACOES = [
    // Concessões
    'vinculo-concedido' => ['classe' => 'concessoes', 'recurso' => ['usuario', 'alvo', 'numero'], 'campos' => ['uid' => 'hex']],
    'vinculo-nao-concedido' => ['classe' => 'concessoes', 'recurso' => ['usuario', 'alvo', 'numero']],
    'vinculo-revogado' => ['classe' => 'concessoes', 'recurso' => ['usuario', 'alvo', 'numero'], 'campos' => ['uid' => 'hex']],
    'vinculo-nao-revogado' => ['classe' => 'concessoes', 'recurso' => ['usuario', 'alvo', 'numero']],
    'vinculo-recusado' => ['classe' => 'concessoes', 'recurso' => ['usuario', 'alvo', 'numero']],
    'vinculo-relacrado' => ['classe' => 'concessoes', 'campos' => ['total' => 'numero']],
    'conta-alterada' => ['classe' => 'concessoes', 'recurso' => ['usuario', 'alvo', 'numero'], 'campos' => ['campos' => 'slug[]']],
    'conta-recusada' => ['classe' => 'concessoes', 'recurso' => ['usuario', 'alvo', 'numero'], 'campos' => ['campos' => 'slug[]']],
    'perfil-alterado' => ['classe' => 'concessoes', 'recurso' => ['perfil', 'alvo', 'slug'], 'campos' => ['acao' => 'slug']],
    'perfil-recusado' => ['classe' => 'concessoes', 'recurso' => ['perfil', 'alvo', 'slug'], 'campos' => ['acao' => 'slug']],
    'padrao-alterado' => ['classe' => 'concessoes', 'recurso' => ['perfil', 'alvo', 'slug'], 'campos' => ['idioma' => 'slug', 'de' => 'numero[]', 'para' => 'numero']],
    'catalogo-alterado' => ['classe' => 'concessoes', 'recurso' => ['catalogo', 'alvo', 'slug'], 'campos' => ['tipo' => 'slug']],
    'catalogo-recusado' => ['classe' => 'concessoes', 'recurso' => ['catalogo', 'alvo', 'slug'], 'campos' => ['tipo' => 'slug']],
    'pacote-autorizado' => ['classe' => 'concessoes', 'recurso' => ['plugin', 'alvo', 'slug']],
    'pacote-recusado' => ['classe' => 'concessoes', 'recurso' => ['plugin', 'alvo', 'slug']],
    'publicacao-alterada' => ['classe' => 'concessoes', 'recurso' => ['env', 'AUTH_API_ALLOWED_PROFILES'], 'campos' => ['incluir' => 'numero[]', 'retirar' => 'numero[]']],
    'publicacao-recusada' => ['classe' => 'concessoes', 'recurso' => ['env', 'AUTH_API_ALLOWED_PROFILES'], 'campos' => ['incluir' => 'numero[]', 'retirar' => 'numero[]']],
    'publicacao-falhou-ao-gravar' => ['classe' => 'concessoes', 'recurso' => ['env', 'AUTH_API_ALLOWED_PROFILES'], 'campos' => ['incluir' => 'numero[]', 'retirar' => 'numero[]']],
    'publicacao-incerta' => ['classe' => 'concessoes', 'recurso' => ['env', 'AUTH_API_ALLOWED_PROFILES'], 'campos' => ['incluir' => 'numero[]', 'retirar' => 'numero[]']],
    'convite-gerado' => ['classe' => 'concessoes', 'recurso' => ['convite', 'geracao', 'numero'], 'campos' => ['prazo' => 'slug']],
    'convite-revogado' => ['classe' => 'concessoes', 'recurso' => ['convite', 'geracao', 'numero']],
    'convite-recusado' => ['classe' => 'concessoes', 'recurso' => ['convite', 'geracao', 'numero']],
    'convite-concluido' => ['classe' => 'concessoes', 'recurso' => ['convite', 'geracao', 'numero']],
    // Fatores
    'segundo-fator' => ['classe' => 'fatores', 'recurso' => ['usuario', 'conta', 'numero'], 'campos' => ['evento' => 'slug', 'aviso' => 'slug'], 'autor' => 'conta'],
    'segundo-fator-recuperado' => ['classe' => 'fatores', 'recurso' => ['usuario', 'alvo', 'numero'], 'campos' => ['pats' => 'numero']],
    'segundo-fator-nao-recuperado' => ['classe' => 'fatores', 'recurso' => ['usuario', 'alvo', 'numero']],
    'passkey' => ['classe' => 'fatores', 'campos' => ['evento' => 'slug'], 'resultado' => 'recusado'],
    // Sessões
    'sessao-encerrada' => ['classe' => 'sessoes', 'recurso' => ['sessao', ''], 'campos' => ['total' => 'numero']],
    'sessoes-encerradas' => ['classe' => 'sessoes', 'recurso' => ['sessao', ''], 'campos' => ['total' => 'numero']],
    // Chaves de API
    'pat-criado' => ['classe' => 'pat', 'recurso' => ['pat', 'pat', 'numero'], 'campos' => ['escopos' => 'slug[]', 'expiracao' => 'data']],
    'pat-revogado' => ['classe' => 'pat', 'recurso' => ['pat', 'pat', 'numero']],
    'chaves-revogadas' => ['classe' => 'pat', 'recurso' => ['usuario', 'alvo', 'numero'], 'campos' => ['pats' => 'numero']],
    // Configuração
    'modo-alterado' => ['classe' => 'configuracao', 'recurso' => ['env', 'ADMIN_AUTORIZACAO_MODO'], 'campos' => ['modo' => 'slug', 'contas' => 'numero[]']],
    'modo-nao-alterado' => ['classe' => 'configuracao', 'recurso' => ['env', 'ADMIN_AUTORIZACAO_MODO'], 'campos' => ['modo' => 'slug', 'contas' => 'numero[]']],
    'segredos' => ['classe' => 'configuracao', 'recurso' => ['env', ''],
        'campos' => ['trocou' => 'chave[]', 'limpou' => 'chave[]', 'mudou' => 'chave[]', 'rotacionou' => 'chave[]', 'emitiu' => 'chave[]']],
    'cadastro-publico' => ['classe' => 'configuracao', 'recurso' => ['env', 'SIGNUP_PUBLIC_ENABLED']],
    'ambiente-alterado' => ['classe' => 'configuracao', 'recurso' => ['env', ''], 'campos' => ['mudou' => 'chave[]']],
];

/** Dá para gravar e ler aqui? As bibliotecas do identificador e da redação estão presentes, a tabela existe e a conexão é a desta instalação. */
function auditoria_disponivel(): bool
{
    global $_BANCO;

    return function_exists('admin_instalacao_id') && function_exists('ambiente_segredos_redigir')
        && empty($_BANCO['distribuido']) && function_exists('gestor_schema_tabela_existe') && gestor_schema_tabela_existe(AUDITORIA_TABELA);
}

/** Resultado de uma ação pelo nome e pelo código da recusa. Função PURA. */
function auditoria_resultado(string $acao, string $codigo = ''): string
{
    if (str_ends_with($acao, '-incerta')) return 'incerto';
    if (preg_match('/-(nao|falhou)-/', $acao)) return 'falhou';
    if (preg_match('/-recusad[oa]$/D', $acao)) return 'recusado';

    // Ação sem nome próprio para a falha: o código diz que ela não aconteceu.
    return in_array($codigo, ['', 'ok'], true) ? 'ok' : 'falhou';
}

/**
 * Colunas do evento que dependem só da ação e dos campos. Função PURA.
 *
 * @param array $campos Os da ação, mais `operador`, `code` ou `motivo` (código da recusa) e `resultado`, para a ação que o informa.
 * @return array{classe:string,resultado:string,codigo:?string,recurso_tipo:string,recurso_id:string,autor:int,diferenca:array}|null
 *         `null` quando a ação não é registrada.
 */
function auditoria_mapear(string $acao, array $campos): ?array
{
    $regra = AUDITORIA_ACOES[$acao] ?? null;
    // A recuperação pelo servidor já tem evento próprio, com o autor certo.
    if ($regra === null || ($acao === 'segundo-fator' && ($campos['evento'] ?? '') === 'recuperado')) return null;

    $texto = static fn($valor) => is_scalar($valor) ? (string)$valor : '';
    $codigo = strtolower(str_replace('_', '-', $texto($campos['code'] ?? $campos['motivo'] ?? '')));
    if (!preg_match(AUDITORIA_FORMATOS['codigo'], $codigo)) $codigo = '';

    // Sem formato, o segundo item é o próprio id.
    [$tipo, $id, $formato] = ($regra['recurso'] ?? ['', '']) + [2 => ''];
    if ($formato !== '') {
        $id = $texto($campos[$id] ?? '');
        if (!preg_match(AUDITORIA_FORMATOS[$formato], $id)) $id = '';
    }
    $resultado = $campos['resultado'] ?? $regra['resultado'] ?? null;

    return [
        'classe' => $regra['classe'],
        'resultado' => in_array($resultado, AUDITORIA_RESULTADOS, true) ? $resultado : auditoria_resultado($acao, $codigo),
        'codigo' => in_array($codigo, ['', 'ok'], true) ? null : $codigo,
        'recurso_tipo' => $tipo,
        'recurso_id' => $id,
        'autor' => max(0, (int)$texto($campos[$regra['autor'] ?? 'operador'] ?? 0)),
        'diferenca' => auditoria_diferenca($regra['campos'] ?? [], $campos),
    ];
}

/**
 * Só os campos declarados e no formato. Função PURA.
 *
 * @param array<string,string> $permitidos Campo => formato de `AUDITORIA_FORMATOS`, com `[]` para lista.
 * @return array<string,string|string[]> `omitidos` diz quantos itens passaram do limite de uma lista.
 */
function auditoria_diferenca(array $permitidos, array $campos): array
{
    $saida = [];
    $omitidos = 0;
    foreach ($permitidos as $nome => $formato) {
        if (!isset($campos[$nome])) continue;
        $lista = str_ends_with($formato, '[]');
        $regra = AUDITORIA_FORMATOS[$lista ? substr($formato, 0, -2) : $formato];
        $validos = array_values(array_filter(array_map(static fn($valor) => is_string($valor) || is_int($valor) ? (string)$valor : '',
            $lista ? (array)$campos[$nome] : [$campos[$nome]]), static fn(string $valor) => preg_match($regra, $valor) === 1));
        if (!$validos) continue;
        $omitidos += max(0, count($validos) - AUDITORIA_LISTA_MAX);
        $saida[$nome] = $lista ? array_slice($validos, 0, AUDITORIA_LISTA_MAX) : $validos[0];
    }

    return $omitidos ? $saida + ['omitidos' => (string)$omitidos] : $saida;
}

/** Última defesa: se isto mudar algo, a lista permitida tem um defeito. */
function auditoria_redigir(array $diferenca): array
{
    $segredos = ambiente_segredos_valores($_ENV);
    array_walk_recursive($diferenca, static function (&$valor) use ($segredos): void {
        $valor = ambiente_segredos_redigir((string)$valor, $segredos);
    });

    return $diferenca;
}

/** Linha de comando sem requisição? O cron também é. */
function auditoria_servidor(): bool
{
    return PHP_SAPI === 'cli' && empty($_SERVER['REQUEST_METHOD']);
}

/** Por onde a ação entrou. Sem como saber, `desconhecido`, nunca um palpite. */
function auditoria_canal(): string
{
    if (auditoria_servidor()) return isset($GLOBALS['_CRON']) ? 'cron' : 'cli';
    try {
        $canal = admin_canal([]);
    } catch (Throwable $e) {
        return 'desconhecido';
    }

    return in_array($canal, AUDITORIA_CANAIS, true) ? $canal : 'desconhecido';
}

/**
 * Recusa a quem não se identificou, que não entra no registro: não há limite para elas, e nada aqui é apagado. O log em disco de quem
 * chamou continua a recebê-las. A exceção é a chave de acesso recusada, que conta no limite de tentativas da entrada; o desafio
 * vencido ou ausente não conta, e por isso também fica de fora. Função PURA.
 */
function auditoria_recusa_anonima(string $acao, array $evento, bool $servidor): bool
{
    return $evento['resultado'] === 'recusado' && $evento['autor'] === 0 && !$servidor
        && ($acao !== 'passkey' || in_array($evento['codigo'], [null, 'desafio'], true));
}

/**
 * Registra uma ação já executada. Nunca lança exceção.
 *
 * Muda o último id e as linhas afetadas do banco: quem precisa deles lê antes. Sob a trava da autoridade a escrita espera o fim da
 * requisição, para não entrar na transação de quem chamou.
 *
 * @param string $acao Uma de `AUDITORIA_ACOES`; outra não grava.
 * @param array $campos Ver `auditoria_mapear()`.
 * @return bool Gravou, ou deixou para o fim da requisição.
 */
function auditoria_registrar(string $acao, array $campos): bool
{
    static $espera = null;

    try {
        $evento = auditoria_mapear($acao, $campos);
        if ($evento === null || auditoria_recusa_anonima($acao, $evento, auditoria_servidor()) || !auditoria_disponivel()) return false;
        $diferenca = auditoria_redigir($evento['diferenca']);
        $linha = [
            'uid' => bin2hex(random_bytes(16)),
            'instalacao_id' => admin_instalacao_id(),
            'instante' => time(),
            'classe' => $evento['classe'],
            'acao' => $acao,
            'resultado' => $evento['resultado'],
            'codigo' => $evento['codigo'],
            'canal' => auditoria_canal(),
            'autor_tipo' => $evento['autor'] > 0 ? 'conta' : (auditoria_servidor() ? 'servidor' : 'anonimo'),
            'id_usuarios_autor' => $evento['autor'] ?: null,
            'recurso_tipo' => $evento['recurso_tipo'],
            'recurso_id' => $evento['recurso_id'],
            'diferenca' => $diferenca ? json_encode($diferenca, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) : null,
            'versao' => AUDITORIA_VERSAO,
        ];
        if (empty($GLOBALS['_GESTOR']['autoridade-em-curso'])) return auditoria_gravar($linha);

        // Limitação: a espera não sabe do desfecho. Se quem chamou desfizer a transação depois, o evento é gravado assim mesmo.
        if ($espera === null) {
            $espera = [];
            register_shutdown_function(static function () use (&$espera): void {
                foreach ($espera as $linha) auditoria_gravar($linha);
                $espera = [];
            });
        }
        $espera[] = $linha;

        return true;
    } catch (Throwable $e) {
        error_log('AUDITORIA: evento não registrado: ' . preg_replace('/[^a-z-]/', '', $acao) . ' (' . get_class($e) . ')');

        return false;
    }
}

/** Escrita de uma linha pronta. Falhar não muda nada para quem fez a ação. */
function auditoria_gravar(array $linha): bool
{
    global $_BANCO;

    try {
        // Sob a trava, a conexão distribuída pode ter sido ligada depois do evento.
        if (!empty($_BANCO['distribuido'])) return false;
        $valores = array_map(static fn($valor) => $valor === null ? 'NULL' : (is_int($valor) ? (string)$valor : "'" . banco_escape_field($valor) . "'"), $linha);
        if (banco_query('INSERT INTO ' . AUDITORIA_TABELA . ' (' . implode(', ', array_keys($linha)) . ') VALUES (' . implode(', ', $valores) . ')') !== false) return true;
        $falha = 'escrita recusada';
    } catch (Throwable $e) {
        $falha = get_class($e);
    }
    error_log('AUDITORIA: evento não registrado: ' . $linha['acao'] . ' (' . $falha . ')');

    return false;
}

// ===== Leitura

/** Dias de guarda informados pelo operador; `0` guarda sem prazo. O prazo só conta eventos: nada é apagado. */
function auditoria_retencao_dias(): int
{
    return max(0, (int)($GLOBALS['_CONFIG']['auditoria']['retencao-dias'] ?? 0));
}

/** Condição que toda leitura leva. O identificador vem do servidor, nunca da requisição. */
function auditoria_instalacao_sql(): string
{
    return "instalacao_id='" . banco_escape_field(admin_instalacao_id()) . "'";
}

/**
 * Eventos desta instalação, do mais novo para o mais antigo. Filtro com valor fora da lista é ignorado.
 *
 * @param array $filtros `classe`, `resultado`, `canal`, `autor` (id), `data_de` e `data_ate` (AAAA-MM-DD), `pagina` e `por_pagina`.
 * @return array{itens:array,total:int,pagina:int,paginas:int,por_pagina:int}
 * @throws AutoridadeIndisponivelException Leitura que falhou ou conexão distribuída: não é o mesmo que lista vazia.
 */
function auditoria_listar(array $filtros): array
{
    if (!auditoria_disponivel()) throw new AutoridadeIndisponivelException('auditoria indisponível');
    $filtro = static fn(string $nome) => is_scalar($filtros[$nome] ?? null) ? trim((string)$filtros[$nome]) : '';

    $onde = [auditoria_instalacao_sql()];
    foreach (['classe' => AUDITORIA_CLASSES, 'resultado' => AUDITORIA_RESULTADOS, 'canal' => AUDITORIA_CANAIS] as $campo => $aceitos) {
        if (in_array($filtro($campo), $aceitos, true)) $onde[] = $campo . "='" . $filtro($campo) . "'";
    }
    if (preg_match('/^[1-9]\d{0,9}$/D', $filtro('autor'))) $onde[] = 'id_usuarios_autor=' . $filtro('autor');
    foreach (['data_de' => ['>=', ''], 'data_ate' => ['<', ' +1 day']] as $campo => [$operador, $soma]) {
        $dia = DateTimeImmutable::createFromFormat('!Y-m-d', $filtro($campo));
        if ($dia && $dia->format('Y-m-d') === $filtro($campo)) $onde[] = 'instante' . $operador . $dia->modify('midnight' . $soma)->getTimestamp();
    }
    $condicao = ' FROM ' . AUDITORIA_TABELA . ' WHERE ' . implode(' AND ', $onde);

    $porPagina = max(1, min(100, (int)($filtro('por_pagina') ?: 20)));
    $total = (int)(admin_linhas('SELECT COUNT(*) AS total' . $condicao)[0]['total'] ?? 0);
    $paginas = max(1, (int)ceil($total / $porPagina));
    $pagina = max(1, min($paginas, (int)$filtro('pagina')));
    $linhas = admin_linhas('SELECT *' . $condicao . ' ORDER BY instante DESC, id_auditoria_eventos DESC LIMIT ' . $porPagina . ' OFFSET ' . (($pagina - 1) * $porPagina));

    $autores = array_values(array_unique(array_filter(array_map('intval', array_column($linhas, 'id_usuarios_autor')))));
    $nomes = $autores ? array_column(admin_linhas("SELECT id_usuarios, nome FROM usuarios WHERE status!='D' AND id_usuarios IN (" . implode(',', $autores) . ')'), 'nome', 'id_usuarios') : [];

    return [
        'itens' => array_map(static fn(array $linha) => auditoria_item($linha + ['autor_nome' => $nomes[(int)$linha['id_usuarios_autor']] ?? '']), $linhas),
        'total' => $total, 'pagina' => $pagina, 'paginas' => $paginas, 'por_pagina' => $porPagina,
    ];
}

/**
 * Único formatador de saída. A diferença passa de novo pela lista permitida: uma linha gravada por fora não mostra o que não deve.
 *
 * @param array $linha Linha da tabela, com `autor_nome` já lido. Texto sem escape: quem mostra escapa.
 * @return array<string,mixed> Sem o identificador da instalação nem a chave numérica.
 */
function auditoria_item(array $linha): array
{
    $gravada = json_decode((string)($linha['diferenca'] ?? ''), true);
    $permitidos = AUDITORIA_ACOES[(string)$linha['acao']]['campos'] ?? [];
    $diferenca = auditoria_redigir(auditoria_diferenca($permitidos + ['omitidos' => 'numero'], is_array($gravada) ? $gravada : []));
    $autor = (int)($linha['id_usuarios_autor'] ?? 0);

    return [
        'uid' => (string)$linha['uid'],
        'instante' => (int)$linha['instante'],
        'horario' => date('Y-m-d H:i:s', (int)$linha['instante']),
        'classe' => (string)$linha['classe'],
        'acao' => (string)$linha['acao'],
        'resultado' => (string)$linha['resultado'],
        'codigo' => (string)($linha['codigo'] ?? ''),
        'canal' => (string)$linha['canal'],
        'autor_tipo' => (string)$linha['autor_tipo'],
        'autor_id' => $autor,
        'autor_nome' => (string)($linha['autor_nome'] ?? ''),
        'recurso_tipo' => (string)$linha['recurso_tipo'],
        'recurso_id' => (string)$linha['recurso_id'],
        'diferenca' => array_map(static fn($campo, $valor) => ['campo' => $campo, 'valores' => (array)$valor], array_keys($diferenca), $diferenca),
    ];
}

/**
 * O que a tela avisa: instalação sem identificador, eventos guardados antes dele e eventos além do prazo.
 *
 * @return array{identificada:bool,sem_instalacao:int,retencao_dias:int,alem_do_prazo:int}
 * @throws AutoridadeIndisponivelException Leitura que falhou.
 */
function auditoria_resumo(): array
{
    if (!auditoria_disponivel()) throw new AutoridadeIndisponivelException('auditoria indisponível');
    $contar = static fn(string $onde) => (int)(admin_linhas('SELECT COUNT(*) AS total FROM ' . AUDITORIA_TABELA . ' WHERE ' . $onde)[0]['total'] ?? 0);
    $dias = auditoria_retencao_dias();
    $identificada = admin_instalacao_id() !== '';

    return [
        'identificada' => $identificada,
        'sem_instalacao' => $identificada ? $contar("instalacao_id=''") : 0,
        'retencao_dias' => $dias,
        'alem_do_prazo' => $dias ? $contar(auditoria_instalacao_sql() . ' AND instante<' . (time() - $dias * 86400)) : 0,
    ];
}
