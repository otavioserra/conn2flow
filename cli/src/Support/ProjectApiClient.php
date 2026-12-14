<?php

declare(strict_types=1);

namespace Conn2Flow\Cli\Support;

use RuntimeException;

/**
 * Cliente da API de um projeto do `environment.json` (req-198/199): URL do projeto, token OAuth ou pessoal
 * (`api.access_token`) e, para ambientes sem DNS para o próprio nome (Lab), `api_resolve_ip`, que resolve o
 * host da URL para esse IP (como `curl --resolve`).
 *
 * REQ-355 / BL-081 (C-TLS-003): a verificação TLS (cadeia e nome) vale para TODO destino, inclusive Lab
 * `.local` com IP forçado. A confiança vem da CA do sistema ou de `api_ca_file` (CA do ambiente, ex.: a raiz
 * do Lab). Não há modo inseguro. Redirecionamentos não são seguidos: o `Authorization: Bearer` nunca é
 * reenviado a outro destino.
 */
final class ProjectApiClient
{
    /** CA do Lab usada antes do `api_ca_file` existir (mesma do deploy-project-v2.sh), só para `local: true`. */
    public const LAB_CA_LEGADA = '.conn2flow-lab-ca.crt';

    /** Erros do cURL que são falha de confiança/negociação TLS, e não indisponibilidade. */
    private const ERROS_TLS = [35, 51, 53, 54, 58, 59, 60, 64, 66, 77, 80, 82, 83, 90, 91];

    private string $baseUrl;
    private string $token;
    private string $projectId;
    private ?string $resolveIp;
    private ?string $caFile;

    /** @param array{accessUrl: string, id: string, config: array<string, mixed>} $projeto Saída do ProjectEnvironmentResolver. */
    public function __construct(array $projeto, ?string $home = null)
    {
        $config = $projeto['config'];
        $this->baseUrl = rtrim((string)($config['api_url'] ?? $projeto['accessUrl']), '/');
        $this->token = self::tokenFrom($config);
        $this->projectId = (string)$projeto['id'];
        $ip = trim((string)($config['api_resolve_ip'] ?? ''));
        $this->resolveIp = $ip !== '' ? $ip : null;
        if ($this->token === '') {
            throw new RuntimeException("Projeto '{$this->projectId}' sem api.access_token no environment.json; gere um token no perfil do usuário da instalação.");
        }
        $this->caFile = self::caFile($config, $home ?? self::home());
    }

    /** @param array<string, mixed> $config */
    public static function tokenFrom(array $config): string
    {
        return trim((string)($config['api']['access_token'] ?? $config['api_token'] ?? ''));
    }

    /**
     * CA para verificar o certificado do destino: `api_ca_file` do projeto; sem ele, num projeto `local: true`,
     * a CA legada do Lab em `~/.conn2flow-lab-ca.crt` se existir; senão null (CA do sistema). `api_ca_file`
     * declarado e ausente é erro: nunca cai para um modo sem verificação.
     *
     * @param array<string, mixed> $config
     */
    public static function caFile(array $config, ?string $home): ?string
    {
        $declarado = trim((string)($config['api_ca_file'] ?? ''));
        if ($declarado !== '') {
            if ($home !== null && $home !== '' && ($declarado === '~' || strncmp($declarado, '~/', 2) === 0)) {
                $declarado = rtrim($home, '/\\') . substr($declarado, 1);
            }
            if (!is_file($declarado) || !is_readable($declarado)) {
                throw new RuntimeException("api_ca_file não encontrado ou ilegível: {$declarado}. A verificação TLS continua obrigatória; corrija o caminho da CA no environment.json.");
            }
            return $declarado;
        }
        if (($config['local'] ?? false) === true && $home !== null && $home !== '') {
            $legada = rtrim($home, '/\\') . DIRECTORY_SEPARATOR . self::LAB_CA_LEGADA;
            if (is_file($legada) && is_readable($legada)) {
                return $legada;
            }
        }
        return null;
    }

    private static function home(): ?string
    {
        foreach (['HOME', 'USERPROFILE'] as $variavel) {
            $valor = getenv($variavel);
            if (is_string($valor) && $valor !== '') {
                return $valor;
            }
        }
        return null;
    }

    public function url(string $endpoint): string
    {
        return $this->baseUrl . '/' . ltrim($endpoint, '/');
    }

    /**
     * Opções do cURL para uma chamada. Função PURA (exposta para teste): TLS sempre verificado, sem seguir
     * redirecionamento e com prazo de conexão.
     *
     * @return array<int, mixed>
     */
    public static function curlOptions(string $metodo, string $url, string $token, string $projectId, ?string $corpoJson, int $timeout, ?string $resolveIp, ?string $caFile): array
    {
        $opcoes = [
            CURLOPT_CUSTOMREQUEST => strtoupper($metodo),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token, 'X-Project-ID: ' . $projectId, 'Content-Type: application/json', 'Accept: application/json'],
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            // Um 3xx volta como resposta: o Bearer não segue para outro host, porta ou esquema.
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_MAXREDIRS => 0,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP,
        ];
        if ($corpoJson !== null) {
            $opcoes[CURLOPT_POSTFIELDS] = $corpoJson;
        }
        if ($caFile !== null && $caFile !== '') {
            $opcoes[CURLOPT_CAINFO] = $caFile;
        }
        $resolve = self::resolveEntry($url, $resolveIp);
        if ($resolve !== null) {
            // IP forçado (Lab sem DNS): o nome do certificado continua conferido contra o host da URL.
            $opcoes[CURLOPT_RESOLVE] = [$resolve];
        }
        return $opcoes;
    }

    /**
     * Chamada JSON. Devolve o código HTTP e a resposta decodificada.
     *
     * @return array{http: int, json: array<string, mixed>|null, corpo: string, erro: string, tls: bool, redirect: string}
     */
    public function request(string $metodo, string $endpoint, ?array $corpo = null, int $timeout = 300): array
    {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('A extensão cURL do PHP é necessária para falar com a API.');
        }
        $url = $this->url($endpoint);
        $ch = curl_init($url);
        $corpoJson = $corpo !== null ? (string)json_encode($corpo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
        curl_setopt_array($ch, self::curlOptions($metodo, $url, $this->token, $this->projectId, $corpoJson, $timeout, $this->resolveIp, $this->caFile));
        $resposta = (string)curl_exec($ch);
        $http = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $redirect = (string)curl_getinfo($ch, CURLINFO_REDIRECT_URL);
        $errno = curl_errno($ch);
        $erro = curl_error($ch);
        $json = json_decode($resposta, true);
        return [
            'http' => $http, 'json' => is_array($json) ? $json : null, 'corpo' => $resposta, 'erro' => $erro,
            'tls' => $http === 0 && in_array($errno, self::ERROS_TLS, true), 'redirect' => $redirect,
        ];
    }

    /** Entrada `host:porta:ip` do CURLOPT_RESOLVE para a URL, ou null sem IP forçado. */
    public static function resolveEntry(string $url, ?string $ip): ?string
    {
        if ($ip === null || $ip === '') {
            return null;
        }
        $u = parse_url($url);
        $porta = (int)($u['port'] ?? ((($u['scheme'] ?? 'https') === 'http') ? 80 : 443));
        return ($u['host'] ?? '') . ':' . $porta . ':' . $ip;
    }

    /** Mensagem legível para uma resposta de erro. */
    public static function describeError(array $r): string
    {
        if ($r['http'] === 0) {
            if (!empty($r['tls'])) {
                return 'falha de confiança TLS (certificado não verificado): ' . $r['erro']
                    . ' — configure api_ca_file com a CA do ambiente no environment.json; a verificação não é desligada';
            }
            return 'sem resposta da API: ' . $r['erro'];
        }
        if ($r['http'] === 401) {
            return 'token recusado (401): renove o token do projeto e tente de novo';
        }
        if ($r['http'] >= 300 && $r['http'] < 400) {
            $destino = (string)($r['redirect'] ?? '');
            return 'HTTP ' . $r['http'] . ': redirecionamento não seguido' . ($destino !== '' ? ' (para ' . $destino . ')' : '')
                . '; o token não é reenviado a outro destino — ajuste url/api_url do projeto';
        }
        $m = is_array($r['json']) ? (string)($r['json']['message'] ?? '') : substr($r['corpo'], 0, 300);
        return 'HTTP ' . $r['http'] . ($m !== '' ? ': ' . $m : '');
    }
}
