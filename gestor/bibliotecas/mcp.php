<?php
/**
 * Servidor MCP remoto do Core (REQ-356 / BATCH-366 / BL-073).
 *
 * Protocolo: JSON-RPC 2.0 sobre Streamable HTTP em `POST /_api/mcp/`, na era "com initialize" da
 * especificação MCP (revisões 2025-11-25, 2025-06-18 e 2025-03-26). O servidor é SEM ESTADO: não emite
 * `Mcp-Session-Id`, não abre fluxo SSE (GET responde 405) e cada POST é atendido sozinho, o que funciona
 * em hospedagem PHP comum. A revisão 2026-07-28 (era "moderna", sem initialize, metadados por requisição
 * e `server/discover`) ainda não é atendida: requisição com `MCP-Protocol-Version` desconhecida recebe
 * 400 com erro JSON-RPC não moderno, o que faz um cliente de dupla era cair para o `initialize`.
 *
 * Segurança:
 * - Autenticação só por `Authorization: Bearer <PAT>` (o controlador `api-mcp.php` cuida disso); a
 *   identidade chega aqui já validada e com o escopo de entrada `mcp:read`.
 * - Cada ferramenta declara o escopo que exige (`mcp:read`, `mcp:write`, `mcp:delete`) e o RBAC do perfil
 *   é aplicado pelo motor `api-crud` (`$usuario['canal'] = 'mcp'`) ou por `gestor_acesso()` nas
 *   ferramentas de páginas: a permissão efetiva é RBAC ∩ escopo.
 * - Exclusão só lógica (`status='D'`, DEC-136); módulo com exclusão definitiva no manifesto é recusado.
 * - Todo `tools/call` gera uma linha de auditoria sem argumentos nem token (`mcp_auditar`).
 */

const MCP_VERSOES_SUPORTADAS = ['2025-11-25', '2025-06-18', '2025-03-26'];
const MCP_SERVIDOR_NOME = 'conn2flow';
const MCP_SERVIDOR_VERSAO = '1.0.0';
const MCP_POR_PAGINA_MAXIMO = 100;
const MCP_PAGINA_HTML_PARTE = 40000;
const MCP_MODULOS_MAXIMO = 200;

const MCP_ERRO_PARSE = -32700;
const MCP_ERRO_REQUISICAO = -32600;
const MCP_ERRO_METODO = -32601;
const MCP_ERRO_PARAMETROS = -32602;
const MCP_ERRO_INTERNO = -32603;
const MCP_ERRO_AUTENTICACAO = -32001;

// =========================== Utilidades

/**
 * Texto público do servidor MCP (variáveis globais `api-mcp-*`/`api-crud-*`), com `#nome#` trocados.
 * Variável ausente devolve o próprio id.
 */
function mcp_msg(string $id, array $troca = []): string {
    $texto = function_exists('gestor_variaveis') ? (string)gestor_variaveis(['id' => $id]) : '';
    if ($texto === '') $texto = $id;
    foreach ($troca as $chave => $valor) $texto = str_replace('#' . $chave . '#', (string)$valor, $texto);
    return $texto;
}

/** Identificador de módulo aceito pelo servidor (também protege o SQL de `gestor_acesso()`). */
function mcp_modulo_id_valido($modulo): bool {
    return is_string($modulo) && preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/D', $modulo) === 1;
}

/** Codifica JSON da resposta (UTF-8 inválido substituído, nunca falha em silêncio). */
function mcp_json($valor): string {
    $json = json_encode($valor, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    return $json === false ? '{"jsonrpc":"2.0","id":null,"error":{"code":-32603,"message":"Internal error"}}' : $json;
}

function mcp_jsonrpc_erro($id, int $codigo, string $mensagem, $dados = null): array {
    $erro = ['code' => $codigo, 'message' => $mensagem];
    if ($dados !== null) $erro['data'] = $dados;
    return ['jsonrpc' => '2.0', 'id' => $id, 'error' => $erro];
}

function mcp_jsonrpc_resultado($id, $resultado): array {
    return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $resultado];
}

// =========================== Versão e origem

function mcp_versoes_suportadas(): array {
    return MCP_VERSOES_SUPORTADAS;
}

/** Negociação do `initialize`: ecoa a versão pedida se suportada; senão, a mais recente do servidor. */
function mcp_negociar_versao($pedida): string {
    return (is_string($pedida) && in_array($pedida, MCP_VERSOES_SUPORTADAS, true)) ? $pedida : MCP_VERSOES_SUPORTADAS[0];
}

/** `esquema://host[:porta]` em minúsculas, sem porta padrão; null se não for uma origem válida. */
function mcp_origem_normalizar($origem): ?string {
    if (!is_string($origem)) return null;
    $partes = parse_url(trim($origem));
    if (!is_array($partes) || empty($partes['scheme']) || empty($partes['host'])) return null;
    $esquema = strtolower($partes['scheme']);
    if (!in_array($esquema, ['http', 'https'], true)) return null;
    $porta = isset($partes['port']) ? (int)$partes['port'] : null;
    if (($esquema === 'https' && $porta === 443) || ($esquema === 'http' && $porta === 80)) $porta = null;
    return $esquema . '://' . strtolower($partes['host']) . ($porta ? ':' . $porta : '');
}

/**
 * Origens aceitas no cabeçalho `Origin`: a do próprio site (domínio configurado, nunca o `Host` da
 * requisição, que um ataque de DNS rebinding controla) e as de `$_CONFIG['api']['cors-origins']`.
 */
function mcp_origens_permitidas(): array {
    global $_GESTOR, $_CONFIG;

    $lista = [];
    $site = mcp_origem_normalizar((string)($_GESTOR['url-full-http'] ?? ''));
    if ($site) $lista[] = $site;
    foreach ((array)($_CONFIG['api']['cors-origins'] ?? []) as $origem) {
        $normalizada = mcp_origem_normalizar((string)$origem);
        if ($normalizada) $lista[] = $normalizada;
    }
    return array_values(array_unique($lista));
}

/**
 * Validação do `Origin` exigida pela especificação (proteção contra DNS rebinding). Sem cabeçalho
 * (clientes de servidor, como o conector do claude.ai e o Claude Code) é aceito; presente, precisa
 * estar na lista. `null` literal (origem opaca) é recusado.
 */
function mcp_origem_permitida($origem, array $permitidas): bool {
    if ($origem === null || trim((string)$origem) === '') return true;
    $normalizada = mcp_origem_normalizar((string)$origem);
    return $normalizada !== null && in_array($normalizada, $permitidas, true);
}

// =========================== Catálogo de ferramentas

/** Esquema de entrada comum: módulo. */
function mcp_esquema_modulo(): array {
    return ['type' => 'string', 'pattern' => '^[a-z0-9][a-z0-9_-]{0,63}$', 'description' => 'Id do módulo, como devolvido por listar_modulos.'];
}

function mcp_esquema_id(): array {
    return ['type' => 'string', 'pattern' => '^[A-Za-z0-9._-]{1,255}$', 'description' => 'Id alfanumérico do registro ou o id numérico.'];
}

function mcp_esquema_idioma(): array {
    return ['type' => 'string', 'pattern' => '^[a-z]{2}(-[a-z]{2})?$', 'description' => 'Idioma do registro (ex.: pt-br, en). Padrão: idioma da instalação.'];
}

/**
 * Catálogo de ferramentas: nome => definição. `escopo` e `executor` são internos e não vão ao cliente.
 */
function mcp_ferramentas_catalogo(): array {
    $leitura = ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
    $escrita = ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false];

    return [
        'listar_modulos' => [
            'inputSchema' => ['type' => 'object', 'properties' => new stdClass(), 'additionalProperties' => false],
            'annotations' => $leitura,
            'escopo' => 'mcp:read',
            'executor' => 'mcp_ferramenta_listar_modulos',
        ],
        'descrever_modulo' => [
            'inputSchema' => ['type' => 'object', 'properties' => ['modulo' => mcp_esquema_modulo()], 'required' => ['modulo'], 'additionalProperties' => false],
            'annotations' => $leitura,
            'escopo' => 'mcp:read',
            'executor' => 'mcp_ferramenta_descrever_modulo',
        ],
        'listar_registros' => [
            'inputSchema' => ['type' => 'object', 'properties' => [
                'modulo' => mcp_esquema_modulo(),
                'pagina' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100000, 'description' => 'Página (padrão 1).'],
                'por_pagina' => ['type' => 'integer', 'minimum' => 1, 'maximum' => MCP_POR_PAGINA_MAXIMO, 'description' => 'Itens por página (padrão 20, máximo 100).'],
                'busca' => ['type' => 'string', 'maxLength' => 200, 'description' => 'Texto buscado nas colunas de busca do módulo.'],
                'status' => ['type' => 'string', 'enum' => ['A', 'I'], 'description' => 'A = ativo, I = inativo.'],
                'ordenar_por' => ['type' => 'string', 'pattern' => '^[A-Za-z_][A-Za-z0-9_]{0,63}$', 'description' => 'Coluna de ordenação (uma das devolvidas).'],
                'ordem' => ['type' => 'string', 'enum' => ['asc', 'desc']],
                'idioma' => mcp_esquema_idioma(),
            ], 'required' => ['modulo'], 'additionalProperties' => false],
            'annotations' => $leitura,
            'escopo' => 'mcp:read',
            'executor' => 'mcp_ferramenta_listar_registros',
        ],
        'ler_registro' => [
            'inputSchema' => ['type' => 'object', 'properties' => [
                'modulo' => mcp_esquema_modulo(),
                'id' => mcp_esquema_id(),
                'idioma' => mcp_esquema_idioma(),
            ], 'required' => ['modulo', 'id'], 'additionalProperties' => false],
            'annotations' => $leitura,
            'escopo' => 'mcp:read',
            'executor' => 'mcp_ferramenta_ler_registro',
        ],
        'listar_paginas' => [
            'inputSchema' => ['type' => 'object', 'properties' => [
                'tipo' => ['type' => 'string', 'enum' => ['paginas', 'publicacoes'], 'description' => 'Padrão: paginas.'],
                'pagina' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100000],
                'por_pagina' => ['type' => 'integer', 'minimum' => 1, 'maximum' => MCP_POR_PAGINA_MAXIMO],
                'busca' => ['type' => 'string', 'maxLength' => 200, 'description' => 'Texto buscado no nome e no caminho.'],
                'idioma' => mcp_esquema_idioma(),
            ], 'additionalProperties' => false],
            'annotations' => $leitura,
            'escopo' => 'mcp:read',
            'executor' => 'mcp_ferramenta_listar_paginas',
        ],
        'ler_pagina' => [
            'inputSchema' => ['type' => 'object', 'properties' => [
                'id' => mcp_esquema_id(),
                'parte' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 1000, 'description' => 'Parte do HTML (padrão 1).'],
                'idioma' => mcp_esquema_idioma(),
            ], 'required' => ['id'], 'additionalProperties' => false],
            'annotations' => $leitura,
            'escopo' => 'mcp:read',
            'executor' => 'mcp_ferramenta_ler_pagina',
        ],
        'criar_registro' => [
            'inputSchema' => ['type' => 'object', 'properties' => [
                'modulo' => mcp_esquema_modulo(),
                'dados' => ['type' => 'object', 'description' => 'Campo => valor (texto, número, booleano ou null).'],
                'idioma' => mcp_esquema_idioma(),
            ], 'required' => ['modulo', 'dados'], 'additionalProperties' => false],
            'annotations' => $escrita,
            'escopo' => 'mcp:write',
            'executor' => 'mcp_ferramenta_criar_registro',
        ],
        'atualizar_registro' => [
            'inputSchema' => ['type' => 'object', 'properties' => [
                'modulo' => mcp_esquema_modulo(),
                'id' => mcp_esquema_id(),
                'dados' => ['type' => 'object', 'description' => 'Campo => novo valor.'],
                'versao' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Versão lida do registro (opcional).'],
                'idioma' => mcp_esquema_idioma(),
            ], 'required' => ['modulo', 'id', 'dados'], 'additionalProperties' => false],
            'annotations' => $escrita + ['idempotentHint' => true],
            'escopo' => 'mcp:write',
            'executor' => 'mcp_ferramenta_atualizar_registro',
        ],
        'mudar_status' => [
            'inputSchema' => ['type' => 'object', 'properties' => [
                'modulo' => mcp_esquema_modulo(),
                'id' => mcp_esquema_id(),
                'status' => ['type' => 'string', 'enum' => ['A', 'I']],
                'idioma' => mcp_esquema_idioma(),
            ], 'required' => ['modulo', 'id', 'status'], 'additionalProperties' => false],
            'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            'escopo' => 'mcp:write',
            'executor' => 'mcp_ferramenta_mudar_status',
        ],
        'excluir_registro' => [
            'inputSchema' => ['type' => 'object', 'properties' => [
                'modulo' => mcp_esquema_modulo(),
                'id' => mcp_esquema_id(),
                'idioma' => mcp_esquema_idioma(),
            ], 'required' => ['modulo', 'id'], 'additionalProperties' => false],
            'annotations' => ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false],
            'escopo' => 'mcp:delete',
            'executor' => 'mcp_ferramenta_excluir_registro',
        ],
    ];
}

/** Ferramentas visíveis para a identidade: só as cujo escopo o token tem. */
function mcp_ferramentas_listar($auth): array {
    $lista = [];
    foreach (mcp_ferramentas_catalogo() as $nome => $def) {
        if (!usuario_api_escopo_permite($auth, $def['escopo'])) continue;
        $texto = 'api-mcp-ferramenta-' . str_replace('_', '-', $nome);
        $titulo = mcp_msg($texto . '-titulo');
        $lista[] = [
            'name' => $nome,
            'title' => $titulo,
            'description' => mcp_msg($texto . '-descricao'),
            'inputSchema' => $def['inputSchema'],
            'annotations' => ['title' => $titulo] + $def['annotations'],
        ];
    }
    return $lista;
}

// =========================== Validação de argumentos (subconjunto de JSON Schema usado no catálogo)

/** Array PHP que veio de um objeto JSON (ou vazio). */
function mcp_eh_objeto($valor): bool {
    return is_array($valor) && ($valor === [] || array_keys($valor) !== range(0, count($valor) - 1));
}

/**
 * Valida argumentos contra o esquema da ferramenta.
 *
 * @return string|null Descrição do primeiro problema (sem ecoar valores), ou null se válido.
 */
function mcp_validar_argumentos(array $esquema, $argumentos): ?string {
    if (!mcp_eh_objeto($argumentos)) return 'arguments';

    $propriedades = (array)($esquema['properties'] ?? []);
    foreach ((array)($esquema['required'] ?? []) as $obrigatorio) {
        if (!array_key_exists($obrigatorio, $argumentos) || $argumentos[$obrigatorio] === null) return $obrigatorio;
    }

    foreach ($argumentos as $nome => $valor) {
        if (!isset($propriedades[$nome])) {
            if (($esquema['additionalProperties'] ?? true) === false) return (string)$nome;
            continue;
        }
        $regra = $propriedades[$nome];
        switch ($regra['type'] ?? '') {
            case 'string':
                if (!is_string($valor)) return (string)$nome;
                if (isset($regra['maxLength']) && mb_strlen($valor) > (int)$regra['maxLength']) return (string)$nome;
                if (isset($regra['pattern']) && preg_match('/' . str_replace('/', '\/', $regra['pattern']) . '/D', $valor) !== 1) return (string)$nome;
                break;
            case 'integer':
                if (!is_int($valor)) return (string)$nome;
                if (isset($regra['minimum']) && $valor < $regra['minimum']) return (string)$nome;
                if (isset($regra['maximum']) && $valor > $regra['maximum']) return (string)$nome;
                break;
            case 'object':
                if (!mcp_eh_objeto($valor)) return (string)$nome;
                foreach ($valor as $chave => $item) {
                    if (!is_string($chave) || ($item !== null && !is_scalar($item))) return (string)$nome;
                }
                break;
        }
        if (isset($regra['enum']) && !in_array($valor, $regra['enum'], true)) return (string)$nome;
    }

    return null;
}

// =========================== Execução das ferramentas

/** Resultado de ferramenta com sucesso. */
function mcp_ferramenta_ok(array $dados): array {
    return ['ok' => $dados];
}

/** Resultado de ferramenta com erro (vira `isError: true`). `negado` marca recusa de escopo/RBAC. */
function mcp_ferramenta_erro(int $codigo, string $mensagem, $detalhes = null): array {
    return ['erro' => $codigo, 'mensagem' => $mensagem, 'detalhes' => $detalhes];
}

/** Identidade enviada ao motor api-crud: o canal MCP faz o motor exigir `mcp:*`. */
function mcp_usuario_crud(array $auth): array {
    $auth['canal'] = 'mcp';
    return $auth;
}

/** Módulo que no Central exige o contexto do site gerenciado: o MCP não o alcança (falha fechada). */
function mcp_modulo_exige_central(string $modulo): bool {
    return function_exists('modulo_distribuido_exige_contexto_central') && modulo_distribuido_exige_contexto_central($modulo);
}

/** Chama o motor api-crud e converte o contrato do hook `api` no resultado da ferramenta. */
function mcp_crud(string $modulo, string $acao, string $metodo, array $parametros, array $corpo, array $auth, ?string $if_match = null): array {
    if (mcp_modulo_exige_central($modulo)) {
        return mcp_ferramenta_erro(403, mcp_msg('api-crud-perfil-sem-modulo', ['modulo' => $modulo]));
    }

    if (function_exists('gestor_incluir_biblioteca')) gestor_incluir_biblioteca('api-crud');
    $resultado = api_crud_despachar($modulo, $acao, $metodo, $parametros, $corpo, mcp_usuario_crud($auth), $if_match);

    if ($resultado === null) return mcp_ferramenta_erro(404, mcp_msg('api-mcp-modulo-sem-crud', ['modulo' => $modulo]));
    if (!empty($resultado['erro'])) {
        return mcp_ferramenta_erro((int)($resultado['code'] ?? 500), (string)($resultado['mensagem'] ?? ''), $resultado['detalhes'] ?? null);
    }

    $dados = $resultado['dados'] ?? [];
    return mcp_ferramenta_ok(mcp_eh_objeto($dados) ? $dados : ['itens' => $dados]);
}

function mcp_idioma(array $args): string {
    global $_GESTOR;
    return isset($args['idioma']) ? (string)$args['idioma'] : (string)($_GESTOR['linguagem-codigo'] ?? 'pt-br');
}

function mcp_ferramenta_listar_modulos(array $args, array $auth): array {
    global $_GESTOR;

    if (function_exists('gestor_incluir_biblioteca')) gestor_incluir_biblioteca('api-crud');

    $linhas = banco_select([
        'tabela' => 'modulos',
        'campos' => ['id', 'nome', 'plugin'],
        'extra' => "WHERE status='A' AND language='" . banco_escape_field((string)($_GESTOR['linguagem-codigo'] ?? 'pt-br')) . "' ORDER BY id ASC",
    ]) ?: [];

    // B9: o RBAC filtra ANTES do corte; um corte no SQL esconderia módulos acessíveis atrás dos outros.
    $modulos = [];
    $truncado = false;
    foreach ($linhas as $linha) {
        if (count($modulos) >= MCP_MODULOS_MAXIMO) { $truncado = true; break; }
        $id = (string)($linha['id'] ?? '');
        if (!mcp_modulo_id_valido($id) || mcp_modulo_exige_central($id)) continue;
        if (!admin_consultar(static fn() => gestor_acesso(false, $id, $auth))) continue;
        $plugin = isset($linha['plugin']) && $linha['plugin'] !== '' ? (string)$linha['plugin'] : null;
        $modulos[] = [
            'id' => $id,
            'nome' => (string)($linha['nome'] ?? $id),
            'crud' => api_crud_config($id, $plugin) !== null,
        ];
    }

    return mcp_ferramenta_ok(['modulos' => $modulos, 'total' => count($modulos), 'truncado' => $truncado]);
}

function mcp_ferramenta_descrever_modulo(array $args, array $auth): array {
    $modulo = $args['modulo'];
    if (mcp_modulo_exige_central($modulo) || !gestor_acesso(false, $modulo, $auth)) {
        return mcp_ferramenta_erro(403, mcp_msg('api-crud-perfil-sem-modulo', ['modulo' => $modulo]));
    }

    if (function_exists('gestor_incluir_biblioteca')) gestor_incluir_biblioteca('api-crud');
    $cfg = api_crud_modulo($modulo);
    if (!$cfg) return mcp_ferramenta_erro(404, mcp_msg('api-mcp-modulo-sem-crud', ['modulo' => $modulo]));

    // Operação => escopo exigido pelo MCP. A operação vale se o token tem o escopo E o perfil a permissão.
    $mapa = ['listar' => 'mcp:read', 'visualizar' => 'mcp:read', 'adicionar' => 'mcp:write', 'editar' => 'mcp:write', 'status' => 'mcp:write', 'excluir' => 'mcp:delete'];
    $operacoes = [];
    foreach ($mapa as $operacao => $escopo) {
        if ($operacao === 'excluir' && $cfg['exclusao'] !== 'logica') continue;
        if (usuario_api_escopo_permite($auth, $escopo) && admin_consultar(static fn() => gestor_acesso($operacao, $modulo, $auth))) $operacoes[] = $operacao;
    }

    return mcp_ferramenta_ok([
        'modulo' => $modulo,
        'campos' => $cfg['campos'],
        'obrigatorios' => $cfg['obrigatorios'],
        'leitura' => $cfg['leitura'],
        'busca' => $cfg['busca'],
        'idioma' => $cfg['idioma'],
        'id' => $cfg['tabela']['id'],
        'id_numerico' => $cfg['tabela']['id_numerico'],
        'versao' => $cfg['tabela']['versao'],
        'exclusao' => $cfg['exclusao'],
        'operacoes_permitidas' => $operacoes,
    ]);
}

function mcp_ferramenta_listar_registros(array $args, array $auth): array {
    $parametros = [
        'page' => (string)($args['pagina'] ?? 1),
        'per_page' => (string)($args['por_pagina'] ?? 20),
        'language' => mcp_idioma($args),
    ];
    if (isset($args['busca'])) $parametros['search'] = $args['busca'];
    if (isset($args['status'])) $parametros['status'] = $args['status'];
    if (isset($args['ordenar_por'])) $parametros['sort'] = $args['ordenar_por'];
    if (isset($args['ordem'])) $parametros['order'] = $args['ordem'];

    return mcp_crud($args['modulo'], '', 'GET', $parametros, [], $auth);
}

function mcp_ferramenta_ler_registro(array $args, array $auth): array {
    return mcp_crud($args['modulo'], $args['id'], 'GET', ['language' => mcp_idioma($args)], [], $auth);
}

function mcp_ferramenta_criar_registro(array $args, array $auth): array {
    return mcp_crud($args['modulo'], '', 'POST', [], $args['dados'] + ['language' => mcp_idioma($args)], $auth);
}

function mcp_ferramenta_atualizar_registro(array $args, array $auth): array {
    $versao = isset($args['versao']) ? (string)$args['versao'] : null;
    return mcp_crud($args['modulo'], $args['id'], 'PATCH', [], $args['dados'] + ['language' => mcp_idioma($args)], $auth, $versao);
}

function mcp_ferramenta_mudar_status(array $args, array $auth): array {
    return mcp_crud($args['modulo'], $args['id'] . '/status', 'POST', [], ['status' => $args['status'], 'language' => mcp_idioma($args)], $auth);
}

function mcp_ferramenta_excluir_registro(array $args, array $auth): array {
    // DEC-136: pelo MCP a exclusão é sempre lógica. O motor (canal `mcp`) recusa módulo com exclusão
    // definitiva no manifesto, e só DEPOIS do RBAC, para não revelar a configuração a quem não acessa.
    return mcp_crud($args['modulo'], $args['id'], 'DELETE', ['language' => mcp_idioma($args)], [], $auth);
}

/** Colunas de página devolvidas pelas ferramentas (nunca `checksum` nem campos internos de sincronização). */
function mcp_paginas_colunas(): array {
    return ['id_paginas', 'id', 'nome', 'caminho', 'tipo', 'modulo', 'publisher_id', 'layout_id', 'language', 'status', 'versao', 'data_modificacao'];
}

/** Módulo do painel que governa o tipo: páginas em `admin-paginas`, publicações em `publisher-pages`. */
function mcp_paginas_modulo(bool $publicacao): string {
    return $publicacao ? 'publisher-pages' : 'admin-paginas';
}

function mcp_ferramenta_listar_paginas(array $args, array $auth): array {
    $publicacoes = ($args['tipo'] ?? 'paginas') === 'publicacoes';
    $modulo = mcp_paginas_modulo($publicacoes);
    if (mcp_modulo_exige_central($modulo) || !gestor_acesso(false, $modulo, $auth)) {
        return mcp_ferramenta_erro(403, mcp_msg('api-crud-perfil-sem-modulo', ['modulo' => $modulo]));
    }

    $pagina = (int)($args['pagina'] ?? 1);
    $por_pagina = (int)($args['por_pagina'] ?? 20);

    $where = "WHERE status!='D' AND language='" . banco_escape_field(mcp_idioma($args)) . "'"
        . ($publicacoes ? " AND publisher_id IS NOT NULL AND publisher_id!=''" : " AND (publisher_id IS NULL OR publisher_id='')");
    $busca = trim((string)($args['busca'] ?? ''));
    if ($busca !== '') {
        $termo = addcslashes(banco_escape_field($busca), '%_');
        $where .= " AND (nome LIKE '%" . $termo . "%' OR caminho LIKE '%" . $termo . "%')";
    }

    $contagem = banco_select(['unico' => true, 'tabela' => 'paginas', 'campos' => ['COUNT(*)'], 'extra' => $where]);
    $total = (int)($contagem['COUNT(*)'] ?? 0);

    $itens = $total > 0 ? (banco_select([
        'tabela' => 'paginas',
        'campos' => mcp_paginas_colunas(),
        'extra' => $where . " ORDER BY id_paginas DESC LIMIT " . $por_pagina . " OFFSET " . (($pagina - 1) * $por_pagina),
    ]) ?: []) : [];

    return mcp_ferramenta_ok([
        'tipo' => $publicacoes ? 'publicacoes' : 'paginas',
        'itens' => $itens,
        'paginacao' => ['pagina' => $pagina, 'por_pagina' => $por_pagina, 'total' => $total, 'total_paginas' => (int)ceil($total / $por_pagina)],
    ]);
}

function mcp_ferramenta_ler_pagina(array $args, array $auth): array {
    $ref = $args['id'];

    // Quem não alcança nem páginas nem publicações não fica sabendo se o id existe.
    $alcanca = function (string $modulo) use ($auth): bool {
        return !mcp_modulo_exige_central($modulo) && gestor_acesso(false, $modulo, $auth);
    };
    if (!$alcanca(mcp_paginas_modulo(false)) && !$alcanca(mcp_paginas_modulo(true))) {
        return mcp_ferramenta_erro(403, mcp_msg('api-crud-perfil-sem-modulo', ['modulo' => mcp_paginas_modulo(false)]));
    }

    $base = " AND status!='D' AND language='" . banco_escape_field(mcp_idioma($args)) . "'";
    $campos = array_merge(mcp_paginas_colunas(), ['html']);

    $linha = banco_select(['unico' => true, 'tabela' => 'paginas', 'campos' => $campos, 'extra' => "WHERE id='" . banco_escape_field($ref) . "'" . $base]);
    if (!$linha && ctype_digit($ref)) {
        $linha = banco_select(['unico' => true, 'tabela' => 'paginas', 'campos' => $campos, 'extra' => "WHERE id_paginas='" . (int)$ref . "'" . $base]);
    }
    if (!$linha) return mcp_ferramenta_erro(404, mcp_msg('api-crud-registro-nao-encontrado', ['ref' => $ref]));

    // O RBAC é decidido pelo tipo do registro encontrado, não por um argumento do cliente.
    $modulo = mcp_paginas_modulo((string)($linha['publisher_id'] ?? '') !== '');
    if (!$alcanca($modulo)) {
        return mcp_ferramenta_erro(403, mcp_msg('api-crud-perfil-sem-modulo', ['modulo' => $modulo]));
    }

    $html = (string)($linha['html'] ?? '');
    unset($linha['html']);
    $total_partes = max(1, (int)ceil(mb_strlen($html) / MCP_PAGINA_HTML_PARTE));
    $parte = (int)($args['parte'] ?? 1);
    if ($parte > $total_partes) {
        return mcp_ferramenta_erro(400, mcp_msg('api-mcp-argumentos-invalidos', ['campo' => 'parte']));
    }

    return mcp_ferramenta_ok([
        'pagina' => $linha,
        'html' => mb_substr($html, ($parte - 1) * MCP_PAGINA_HTML_PARTE, MCP_PAGINA_HTML_PARTE),
        'parte' => $parte,
        'total_partes' => $total_partes,
    ]);
}

// =========================== Auditoria

/**
 * Registra uma chamada de ferramenta. Campos fixos e escalares: nunca argumentos, valores de registro,
 * cabeçalhos ou o token — só o id da linha do token (`api_token_id`), que não é segredo.
 */
function mcp_auditar(array $auth, string $ferramenta, ?string $modulo, string $resultado, int $codigo, float $inicio): void {
    global $_GESTOR;

    $linha = 'mcp-audit ' . mcp_json([
        'evento' => 'tools/call',
        'usuario' => (int)($auth['id_usuarios'] ?? 0),
        'api_token_id' => isset($auth['api_token_id']) ? (int)$auth['api_token_id'] : null,
        'ferramenta' => $ferramenta,
        'modulo' => $modulo,
        'resultado' => $resultado,
        'codigo' => $codigo,
        'duracao_ms' => (int)round((microtime(true) - $inicio) * 1000),
    ]);

    // log_disco() imprime na tela em modo debug, o que corromperia a resposta JSON.
    if (function_exists('log_disco') && empty($_GESTOR['debug'])) {
        log_disco($linha, 'mcp-audit');
    } else {
        error_log($linha);
    }
}

// =========================== tools/call

/**
 * Atende `tools/call`.
 *
 * @return array ['resultado' => CallToolResult] ou ['erro' => [codigo, mensagem]] (erro de protocolo).
 */
function mcp_tools_call($params, array $auth): array {
    $inicio = microtime(true);
    $catalogo = mcp_ferramentas_catalogo();
    $nome = is_array($params) && is_string($params['name'] ?? null) ? $params['name'] : null;
    $nome_log = ($nome !== null && preg_match('/^[a-z_]{1,64}$/D', $nome)) ? $nome : '(invalida)';

    if ($nome === null || !isset($catalogo[$nome])) {
        mcp_auditar($auth, $nome_log, null, 'erro', MCP_ERRO_PARAMETROS, $inicio);
        return ['erro' => [MCP_ERRO_PARAMETROS, mcp_msg('api-mcp-ferramenta-desconhecida', ['nome' => $nome_log])]];
    }

    $argumentos = $params['arguments'] ?? [];
    if (!is_array($argumentos)) {
        mcp_auditar($auth, $nome, null, 'erro', MCP_ERRO_PARAMETROS, $inicio);
        return ['erro' => [MCP_ERRO_PARAMETROS, mcp_msg('api-mcp-argumentos-invalidos', ['campo' => 'arguments'])]];
    }

    $def = $catalogo[$nome];
    $modulo = (isset($argumentos['modulo']) && mcp_modulo_id_valido($argumentos['modulo'])) ? $argumentos['modulo'] : null;

    // Escopo do token antes de qualquer outra coisa (inclusive da validação, que revelaria o esquema).
    if (!usuario_api_escopo_permite($auth, $def['escopo'])) {
        $saida = mcp_ferramenta_erro(403, mcp_msg('api-crud-escopo-insuficiente'), ['necessario' => $def['escopo']]);
    } elseif (($problema = mcp_validar_argumentos($def['inputSchema'], $argumentos)) !== null) {
        $saida = mcp_ferramenta_erro(400, mcp_msg('api-mcp-argumentos-invalidos', ['campo' => $problema]));
    } elseif (isset($argumentos['modulo']) && !(function_exists('api_identificador_rota') && api_identificador_rota($argumentos['modulo']) !== null)) {
        // Revisão BL-074 (MÉDIO 1): o módulo vindo do modelo passa pela mesma normalização do
        // roteador antes de chegar a `gestor_acesso()` (que o interpola no SQL). Falha fechada.
        $saida = mcp_ferramenta_erro(400, mcp_msg('api-mcp-argumentos-invalidos', ['campo' => 'modulo']));
    } else {
        try {
            $saida = call_user_func($def['executor'], $argumentos, $auth);
        } catch (Throwable $e) {
            error_log('mcp [' . $nome . ']: ' . get_class($e) . ' em ' . basename($e->getFile()) . ':' . $e->getLine());
            $saida = mcp_ferramenta_erro(500, mcp_msg('api-mcp-erro-interno'));
        }
    }

    if (isset($saida['ok'])) {
        mcp_auditar($auth, $nome, $modulo, 'ok', 200, $inicio);
        return ['resultado' => [
            'content' => [['type' => 'text', 'text' => mcp_json($saida['ok'])]],
            'structuredContent' => $saida['ok'],
            'isError' => false,
        ]];
    }

    $codigo = (int)($saida['erro'] ?? 500);
    mcp_auditar($auth, $nome, $modulo, $codigo === 403 ? 'negado' : 'erro', $codigo, $inicio);

    $erro = ['erro' => $codigo, 'mensagem' => (string)($saida['mensagem'] ?? '')];
    if (($saida['detalhes'] ?? null) !== null) $erro['detalhes'] = $saida['detalhes'];

    return ['resultado' => [
        'content' => [['type' => 'text', 'text' => $erro['mensagem']]],
        'structuredContent' => $erro,
        'isError' => true,
    ]];
}

// =========================== Despacho JSON-RPC

/**
 * Processa uma mensagem JSON-RPC (corpo de um POST já autenticado).
 *
 * @param string $corpo      Corpo bruto.
 * @param array  $cabecalhos Cabeçalhos com nome em minúsculas (usa `mcp-protocol-version`).
 * @param array  $auth       Identidade autenticada com `mcp:read`.
 * @return array ['status' => int, 'corpo' => array|null] (null = sem corpo, 202).
 */
function mcp_processar(string $corpo, array $cabecalhos, array $auth): array {
    $mensagem = json_decode($corpo, true);
    if (!is_array($mensagem) && json_last_error() !== JSON_ERROR_NONE) {
        return ['status' => 400, 'corpo' => mcp_jsonrpc_erro(null, MCP_ERRO_PARSE, 'Parse error')];
    }

    // Lote JSON-RPC não existe desde a revisão 2025-06-18.
    if (!mcp_eh_objeto($mensagem) || $mensagem === []) {
        return ['status' => 400, 'corpo' => mcp_jsonrpc_erro(null, MCP_ERRO_REQUISICAO, 'Invalid Request')];
    }

    $tem_id = array_key_exists('id', $mensagem);
    $id = $tem_id ? $mensagem['id'] : null;
    $id_valido = $tem_id && (is_string($id) || is_int($id));

    if (($mensagem['jsonrpc'] ?? null) !== '2.0' || ($tem_id && !$id_valido)) {
        return ['status' => 400, 'corpo' => mcp_jsonrpc_erro($id_valido ? $id : null, MCP_ERRO_REQUISICAO, 'Invalid Request')];
    }

    // Resposta do cliente (sem `method`, com `result` ou `error`): aceita e ignorada.
    if (!isset($mensagem['method'])) {
        if ($tem_id && (array_key_exists('result', $mensagem) || array_key_exists('error', $mensagem))) {
            return ['status' => 202, 'corpo' => null];
        }
        return ['status' => 400, 'corpo' => mcp_jsonrpc_erro($id_valido ? $id : null, MCP_ERRO_REQUISICAO, 'Invalid Request')];
    }

    $metodo = $mensagem['method'];
    if (!is_string($metodo) || $metodo === '') {
        return ['status' => 400, 'corpo' => mcp_jsonrpc_erro($id_valido ? $id : null, MCP_ERRO_REQUISICAO, 'Invalid Request')];
    }

    // Notificação (sem id): nada a responder (`notifications/initialized` e as demais).
    if (!$tem_id) return ['status' => 202, 'corpo' => null];

    // Cabeçalho de versão (obrigatório depois do initialize a partir de 2025-06-18). Ausente = 2025-03-26.
    $versao = $cabecalhos['mcp-protocol-version'] ?? null;
    if ($metodo !== 'initialize' && $versao !== null && $versao !== '' && !in_array($versao, MCP_VERSOES_SUPORTADAS, true)) {
        return ['status' => 400, 'corpo' => mcp_jsonrpc_erro($id, MCP_ERRO_REQUISICAO, mcp_msg('api-mcp-versao-nao-suportada', ['versao' => preg_replace('/[^0-9A-Za-z.\-]/', '', (string)$versao)]), ['supported' => MCP_VERSOES_SUPORTADAS])];
    }

    $params = $mensagem['params'] ?? [];
    if (!is_array($params) || ($params !== [] && !mcp_eh_objeto($params))) {
        return ['status' => 200, 'corpo' => mcp_jsonrpc_erro($id, MCP_ERRO_PARAMETROS, 'Invalid params')];
    }

    switch ($metodo) {
        case 'initialize':
            return ['status' => 200, 'corpo' => mcp_jsonrpc_resultado($id, [
                'protocolVersion' => mcp_negociar_versao($params['protocolVersion'] ?? null),
                'capabilities' => ['tools' => ['listChanged' => false]],
                'serverInfo' => ['name' => MCP_SERVIDOR_NOME, 'title' => mcp_msg('api-mcp-servidor-titulo'), 'version' => MCP_SERVIDOR_VERSAO],
                'instructions' => mcp_msg('api-mcp-instrucoes'),
            ])];

        case 'ping':
            return ['status' => 200, 'corpo' => mcp_jsonrpc_resultado($id, new stdClass())];

        case 'tools/list':
            return ['status' => 200, 'corpo' => mcp_jsonrpc_resultado($id, ['tools' => mcp_ferramentas_listar($auth)])];

        case 'tools/call':
            $retorno = mcp_tools_call($params, $auth);
            if (isset($retorno['erro'])) {
                return ['status' => 200, 'corpo' => mcp_jsonrpc_erro($id, $retorno['erro'][0], $retorno['erro'][1])];
            }
            return ['status' => 200, 'corpo' => mcp_jsonrpc_resultado($id, $retorno['resultado'])];
    }

    return ['status' => 200, 'corpo' => mcp_jsonrpc_erro($id, MCP_ERRO_METODO, 'Method not found')];
}
