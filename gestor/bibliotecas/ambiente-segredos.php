<?php
/**
 * REQ-378: segredos do `.env` geridos pelo painel Ambiente.
 *
 * Nenhum valor persistido sai daqui para o navegador. A tela recebe só o estado de cada segredo; trocar e
 * limpar são intenções explícitas do POST, e um campo vazio preserva o que está gravado.
 */

/** Campo do formulário => chave do `.env`. Só estas chaves podem ser trocadas ou limpas pelo protocolo. */
function ambiente_segredos_catalogo(): array
{
    return [
        'email_pass' => 'EMAIL_PASS',
        'turnstile_secret_key' => 'TURNSTILE_SECRET_KEY',
        'usuario_recaptcha_server' => 'USUARIO_RECAPTCHA_SERVER',
        'usuario_recaptcha_v2_server' => 'USUARIO_RECAPTCHA_V2_SERVER',
        'oauth_google_client_secret' => 'OAUTH_GOOGLE_CLIENT_SECRET',
        'oauth_meta_app_secret' => 'OAUTH_META_APP_SECRET',
    ];
}

/** @return array<string,string> campo => `configurado` ou `nao-configurado`. */
function ambiente_segredos_estados(array $env): array
{
    return array_map(
        static fn($chave) => trim((string)($env[$chave] ?? '')) !== '' ? 'configurado' : 'nao-configurado',
        ambiente_segredos_catalogo()
    );
}

/**
 * Marcadores da página. O marcador do valor (`#email-pass#`, ...) existe só para sair vazio.
 *
 * @param array $env Variáveis em vigor.
 * @param callable $rotulo `fn(string $id): string`.
 * @return array<string,string> Valores já escapados.
 */
function ambiente_segredos_marcadores(array $env, callable $rotulo): array
{
    $marcadores = [];
    foreach (ambiente_segredos_estados($env) as $campo => $estado) {
        $nome = str_replace('_', '-', $campo);
        $marcadores['#' . $nome . '#'] = '';
        $marcadores['#segredo-' . $nome . '-estado#'] = $estado;
        $marcadores['#segredo-' . $nome . '-texto#'] = htmlspecialchars(
            (string)$rotulo($estado === 'configurado' ? 'secrets-state-configured' : 'secrets-state-missing'), ENT_QUOTES, 'UTF-8');
    }

    return $marcadores;
}

/** Vazio (ou só espaços) não é valor. Caractere de controle nunca é aceito: seria quebra de linha no `.env`. */
function ambiente_segredos_valor_valido($valor): bool
{
    return is_string($valor) && strlen($valor) <= 4096 && !preg_match('/[\x00-\x1F\x7F]/', $valor);
}

/**
 * O que o POST pede para os segredos.
 *
 * Todo valor preenchido conta como troca, mesmo igual ao gravado: tratar "igual" de outro modo permitiria
 * descobrir o segredo por tentativa, sem reautenticação.
 *
 * @param array $post `<campo>` e `segredos_limpar[]` (chaves do `.env`).
 * @return array{trocar:array<string,string>,limpar:string[],code:?string,campos:string[]}
 */
function ambiente_segredos_intencao(array $post): array
{
    $catalogo = ambiente_segredos_catalogo();
    $recusa = static fn($code, $campos) => ['trocar' => [], 'limpar' => [], 'code' => $code, 'campos' => $campos];

    $limpar = $post['segredos_limpar'] ?? [];
    if (!is_array($limpar)) return $recusa('SEGREDO_INVALIDO', []);
    foreach ($limpar as $chave) {
        if (!is_string($chave) || !in_array($chave, $catalogo, true)) return $recusa('SEGREDO_INVALIDO', []);
    }
    $limpar = array_values(array_unique($limpar));

    $trocar = $invalidos = $conflitos = [];
    foreach ($catalogo as $campo => $chave) {
        $valor = $post[$campo] ?? '';
        if (!ambiente_segredos_valor_valido($valor)) {
            $invalidos[] = $campo;
            continue;
        }
        if (trim($valor) === '') continue;
        if (in_array($chave, $limpar, true)) $conflitos[] = $campo;
        $trocar[$chave] = $valor;
    }
    if ($invalidos) return $recusa('SEGREDO_INVALIDO', $invalidos);
    if ($conflitos) return $recusa('SEGREDO_CONFLITO', $conflitos);

    return ['trocar' => $trocar, 'limpar' => $limpar, 'code' => null, 'campos' => []];
}

/**
 * Segredo a usar em um teste de conexão: o digitado ou, com o campo vazio, o gravado.
 *
 * O gravado só serve ao mesmo destino e à mesma identidade que estão salvos. Sem isso, bastaria apontar o
 * teste para outro servidor para receber a senha.
 *
 * @param string $campo Campo do catálogo.
 * @param mixed $digitado Valor recebido no POST.
 * @param array $identidade Lista de pares `[informado, salvo]`.
 * @param array $env Variáveis em vigor.
 * @return array{valor:string,digitado:bool,code:?string}
 */
function ambiente_segredos_para_teste(string $campo, $digitado, array $identidade, array $env): array
{
    if (!ambiente_segredos_valor_valido($digitado ?? '')) return ['valor' => '', 'digitado' => true, 'code' => 'SEGREDO_INVALIDO'];
    if (trim((string)$digitado) !== '') return ['valor' => $digitado, 'digitado' => true, 'code' => null];

    $gravado = (string)($env[ambiente_segredos_catalogo()[$campo]] ?? '');
    if (trim($gravado) === '') return ['valor' => '', 'digitado' => false, 'code' => null];
    foreach ($identidade as [$informado, $salvo]) {
        if (!is_string($informado) || trim($informado) !== trim((string)$salvo)) {
            return ['valor' => '', 'digitado' => false, 'code' => 'SEGREDO_OBRIGATORIO'];
        }
    }

    return ['valor' => $gravado, 'digitado' => false, 'code' => null];
}

/**
 * Segredos da instalação, para redigir textos que possam trazê-los. Valor curto fica de fora: apagaria texto comum.
 *
 * @return string[]
 */
function ambiente_segredos_valores(array $env): array
{
    $chaves = array_merge(array_values(ambiente_segredos_catalogo()),
        // REQ-382: PAYPAL_SECRET não é mais lido, mas continua gravado em instalações antigas.
        ['PAYPAL_SECRET', 'DB_PASSWORD', 'OPENSSL_PASSWORD', 'USUARIO_HASH_PASSWORD', 'MODULO_DISTRIBUIDO_SECRET', 'SITE_RESTRICTED_BYPASS_SALT']);

    return array_values(array_filter(array_map(static fn($chave) => (string)($env[$chave] ?? ''), $chaves), static fn($valor) => strlen($valor) >= 6));
}

/** Retira os segredos de um texto livre, também nas formas em que os protocolos os transmitem. */
function ambiente_segredos_redigir(string $texto, array $segredos): string
{
    $formas = [];
    foreach ($segredos as $segredo) {
        $segredo = (string)$segredo;
        if (trim($segredo) === '') continue;
        array_push($formas, $segredo, base64_encode($segredo), rawurlencode($segredo), urlencode($segredo),
            htmlspecialchars($segredo, ENT_QUOTES, 'UTF-8'), trim((string)json_encode($segredo), '"'));
    }
    $formas = array_unique(array_filter($formas, static fn($forma) => $forma !== ''));
    usort($formas, static fn($a, $b) => strlen($b) <=> strlen($a));

    return str_replace($formas, '***', $texto);
}

/**
 * Status HTTP, variável da mensagem e variável de reserva (já existente no módulo) de cada recusa.
 *
 * @return array{0:int,1:string,2:string}
 */
function ambiente_segredos_erro(string $code): array
{
    $erros = [
        'FORBIDDEN' => [403, 'secrets-error-forbidden', 'msg-access-denied'],
        'AUTORIDADE_INDISPONIVEL' => [503, 'secrets-error-unavailable', 'msg-access-denied'],
        'REAUTH_REQUIRED' => [403, 'secrets-error-reauth-required', 'msg-access-denied'],
        'REAUTH_INVALID' => [403, 'secrets-error-reauth-invalid', 'msg-access-denied'],
        'REAUTH_BLOCKED' => [403, 'secrets-error-reauth-blocked', 'msg-access-denied'],
        'REAUTH_UNAVAILABLE' => [403, 'secrets-error-reauth-unavailable', 'msg-access-denied'],
        'SEGREDO_CONFLITO' => [422, 'secrets-error-conflict', 'save-error'],
        'SEGREDO_INVALIDO' => [422, 'secrets-error-invalid', 'save-error'],
        'SEGREDO_OBRIGATORIO' => [422, 'secrets-error-required', 'save-error'],
    ];

    return $erros[$code] ?? [403, 'secrets-error-forbidden', 'msg-access-denied'];
}

/**
 * Registra nomes de chaves e ações. Nunca valor, tamanho ou qualquer derivado do valor.
 *
 * @param array<string,string[]> $acoes Ação => chaves, ex.: `['trocou' => ['EMAIL_PASS']]`.
 * @param callable|null $logger `fn(string $linha, string $arquivo): void` (padrão: `log_disco` e o registro consolidado).
 */
function ambiente_segredos_auditar(array $acoes, int $operador, ?callable $logger = null): void
{
    if ($logger === null) {
        ambiente_segredos_registrar($acoes, $operador);
        if (!function_exists('log_disco')) gestor_incluir_biblioteca('log');
        $logger = 'log_disco';
    }
    foreach ($acoes as $acao => $chaves) {
        foreach ($chaves as $chave) $logger('ambiente-segredos ' . $acao . ' ' . $chave . ' operador=' . $operador, 'ambiente-segredos');
    }
}

/** REQ-444: um evento por chamada, com os nomes das chaves. O prefixo da ação diz se a gravação falhou ou ficou incerta. */
function ambiente_segredos_registrar(array $acoes, int $operador): void
{
    $campos = [];
    $resultado = 'ok';
    foreach (array_filter($acoes) as $acao => $chaves) {
        $partes = explode(':', (string)$acao);
        if (count($partes) > 1) $resultado = $partes[0] === 'resultado-incerto' ? 'incerto' : 'falhou';
        $campos[end($partes)] = $chaves;
    }
    if (!$campos) return;
    if (!function_exists('auditoria_registrar') && is_file(__DIR__ . '/auditoria.php')) require_once __DIR__ . '/auditoria.php';
    if (function_exists('auditoria_registrar')) auditoria_registrar('segredos', $campos + ['operador' => $operador, 'resultado' => $resultado]);
}
