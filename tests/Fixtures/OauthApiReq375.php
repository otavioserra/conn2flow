<?php
declare(strict_types=1);

/**
 * REQ-375 — servidor descartável da API: `php -S` + SQLite em arquivo + chaves RSA geradas na hora.
 * Tudo fica numa pasta temporária removida em `encerrar()`. Nenhum banco, Lab ou rede externa é usado.
 *
 * Usuários: 1 = admin (perfil 1), 2 = comum (perfil 2, com o módulo admin-categorias), 3 = perfil 3 sem módulo.
 */
final class OauthApiReq375
{
    public const SENHA = 'SenhaReq375!';
    public readonly string $pasta;
    private int $porta;
    /** @var resource|null */
    private $processo = null;

    public function __construct()
    {
        $this->pasta = str_replace('\\', '/', (string)realpath(sys_get_temp_dir())) . '/c2f-req375-' . bin2hex(random_bytes(6));
        mkdir($this->pasta, 0700);
        $config = ['config' => CONN2FLOW_GESTOR_ROOT . '/demo-wasm/openssl.cnf', 'private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048];
        $chave = openssl_pkey_new($config);
        if ($chave === false || !openssl_pkey_export($chave, $privada, 'somente-teste', $config)) throw new RuntimeException('OpenSSL: ' . openssl_error_string());
        file_put_contents($this->pasta . '/privada.key', $privada);
        file_put_contents($this->pasta . '/publica.key', openssl_pkey_get_details($chave)['key']);
        $this->env([]);
        $this->banco();
        $this->subir();
    }

    /** Variáveis de ambiente do servidor, válidas na requisição seguinte. */
    public function env(array $env): void
    {
        file_put_contents($this->pasta . '/env.json', json_encode((object)$env), LOCK_EX);
    }

    public function pdo(): PDO
    {
        $pdo = new PDO('sqlite:' . $this->pasta . '/banco.sqlite', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('PRAGMA busy_timeout = 5000');
        return $pdo;
    }

    /** @return array{0:int,1:array,2:array<string,string>,3:string} status, JSON, cabeçalhos (nome minúsculo) e corpo bruto. */
    public function http(string $metodo, string $rota, ?string $token = null, ?array $corpo = null, array $cabecalhos = []): array
    {
        $cabecalhos[] = 'Connection: close';
        $cabecalhos[] = 'Content-Type: application/json';
        if ($token !== null) $cabecalhos[] = 'Authorization: Bearer ' . $token;
        $contexto = stream_context_create(['http' => ['method' => $metodo, 'header' => $cabecalhos, 'content' => $corpo === null ? '' : json_encode($corpo),
            'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 30]]);
        $conexao = fopen('http://127.0.0.1:' . $this->porta . '/' . ltrim($rota, '/'), 'rb', false, $contexto);
        if ($conexao === false) throw new RuntimeException('Sem resposta de ' . $rota);
        $bruto = (string)stream_get_contents($conexao);
        $status = 0;
        $recebidos = [];
        foreach (stream_get_meta_data($conexao)['wrapper_data'] as $linha) {
            if (preg_match('~^HTTP/\S+ (\d{3})~', $linha, $m)) $status = (int)$m[1];
            elseif (str_contains($linha, ':')) { [$n, $v] = explode(':', $linha, 2); $recebidos[strtolower($n)] = trim($v); }
        }
        fclose($conexao);
        return [$status, json_decode($bruto, true) ?? [], $recebidos, $bruto];
    }

    public function fixture(string $acao, array $dados = []): array
    {
        [$status, $json, , $bruto] = $this->http('POST', 'fixture/' . $acao, null, $dados);
        if ($status !== 200 || !$json) throw new RuntimeException("fixture/$acao: HTTP $status $bruto\n" . $this->log());
        return $json;
    }

    /** Par do OAuth antigo, assinado e registrado como os que já existem nas instalações; `$marca` null = anterior à marca. */
    public function legado(string $scope = 'read', ?string $marca = null, int $usuario = 1): array
    {
        $par = $this->fixture('distribuido', ['usuario' => $usuario]);
        foreach (['access_token', 'refresh_token'] as $nome) {
            $par[$nome] = $this->fixture('reassinar', ['token' => $par[$nome], 'claims' => ['scope' => $scope, 'oauth_canal' => $marca]])['token'];
        }
        return $par;
    }

    public static function claims(string $token): array
    {
        return json_decode((string)base64_decode(explode('.', $token)[1]), true);
    }

    public function log(): string
    {
        return (string)@file_get_contents($this->pasta . '/servidor.log');
    }

    public function encerrar(): void
    {
        if (is_resource($this->processo)) { proc_terminate($this->processo); proc_close($this->processo); }
        $this->processo = null;
        if (!preg_match('~/c2f-req375-[0-9a-f]{12}$~', $this->pasta) || !is_dir($this->pasta)) return;
        foreach (scandir($this->pasta) as $arquivo) if (is_file($this->pasta . '/' . $arquivo)) @unlink($this->pasta . '/' . $arquivo);
        @rmdir($this->pasta);
    }

    private function banco(): void
    {
        $pdo = $this->pdo();
        $pdo->exec("CREATE TABLE usuarios (id_usuarios INTEGER PRIMARY KEY, id_usuarios_pai INTEGER, id_usuarios_perfis INTEGER, id_hosts INTEGER, gestor_perfil TEXT, nome TEXT, email TEXT, usuario TEXT, senha TEXT, status TEXT);
CREATE TABLE usuarios_perfis (id_usuarios_perfis INTEGER, id TEXT, nome TEXT, language TEXT, status TEXT);
CREATE TABLE usuarios_perfis_modulos (id_usuarios_perfis_modulos INTEGER PRIMARY KEY, perfil TEXT, modulo TEXT);
CREATE TABLE usuarios_perfis_modulos_operacoes (id_usuarios_perfis_modulos_operacoes INTEGER PRIMARY KEY, perfil TEXT, operacao TEXT);
CREATE TABLE modulos (id_modulos INTEGER PRIMARY KEY, id TEXT, plugin TEXT, hooks TEXT, status TEXT, language TEXT);
CREATE TABLE modulos_operacoes (id TEXT, operacao TEXT, modulo_id TEXT, language TEXT, status TEXT);
CREATE TABLE categorias (id_categorias INTEGER PRIMARY KEY AUTOINCREMENT, id_usuarios INTEGER, id_modulos INTEGER, id_categorias_pai INTEGER, nome TEXT, id TEXT, plugin TEXT, status TEXT, versao INTEGER, data_criacao TEXT, data_modificacao TEXT);
CREATE TABLE oauth2_tokens (id_oauth2_tokens INTEGER PRIMARY KEY AUTOINCREMENT, id_usuarios INTEGER, pubID TEXT, pubIDValidation TEXT, expiration INTEGER, ip TEXT, user_agent TEXT, tipo TEXT, data_criacao TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE usuarios_api_tokens (id_usuarios_api_tokens INTEGER PRIMARY KEY AUTOINCREMENT, id_usuarios INTEGER, nome TEXT, token_prefix TEXT, token_hash TEXT, escopos TEXT, escopos_versao INTEGER, expiracao TEXT, ultimo_uso TEXT, status TEXT, data_criacao TEXT, data_modificacao TEXT);
CREATE TABLE api_rate_limits (id_api_rate_limits INTEGER PRIMARY KEY AUTOINCREMENT, route TEXT, subject TEXT, window_start INTEGER, request_count INTEGER, updated_at TEXT, UNIQUE(route,subject,window_start));
CREATE TABLE distributed_exchanges (id TEXT PRIMARY KEY, kind TEXT, payload TEXT, expires_at INTEGER, consumed INTEGER);
INSERT INTO usuarios_perfis VALUES (1,'administradores','Admin','pt-br','A'),(2,'comum','Comum','pt-br','A'),(3,'sem-modulo','Sem','pt-br','A');
INSERT INTO usuarios_perfis_modulos (perfil, modulo) VALUES ('administradores','admin-categorias'),('comum','admin-categorias');
INSERT INTO modulos VALUES (1,'admin-categorias',NULL,NULL,'A','pt-br');");
        $inserir = $pdo->prepare("INSERT INTO usuarios VALUES (?,NULL,?,NULL,NULL,?,?,?,?,'A')");
        $hash = password_hash(self::SENHA, PASSWORD_BCRYPT, ['cost' => 4]);
        foreach ([1 => 'admin', 2 => 'comum', 3 => 'semmodulo'] as $id => $nome) $inserir->execute([$id, $id, $nome, $nome . '@example.invalid', $nome, $hash]);
    }

    private function subir(): void
    {
        $reserva = stream_socket_server('tcp://127.0.0.1:0');
        $this->porta = (int)substr(strrchr((string)stream_socket_get_name($reserva, false), ':'), 1);
        fclose($reserva);
        $saida = ['file', $this->pasta . '/servidor.log', 'a'];
        // OPcache fora: no Windows ele é partilhado entre servidores com disable_functions diferentes e troca funções internas.
        $this->processo = proc_open([PHP_BINARY, '-d', 'opcache.enable=0', '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', 'error_log=',
            '-d', 'disable_functions=mail,fsockopen,pfsockopen,curl_exec,curl_multi_exec', '-S', '127.0.0.1:' . $this->porta, __DIR__ . '/OauthApiReq375Router.php'],
            [0 => ['pipe', 'r'], 1 => $saida, 2 => $saida], $pipes, $this->pasta, ['C2F_REQ375_PASTA' => $this->pasta] + getenv()) ?: null;
        if ($this->processo === null) throw new RuntimeException('php -S não iniciou');
        fclose($pipes[0]);
        for ($i = 0; $i < 100; $i++) {
            if ($c = @stream_socket_client('tcp://127.0.0.1:' . $this->porta, $e, $m, 0.2)) { fclose($c); return; }
            usleep(50000);
        }
        throw new RuntimeException('php -S não respondeu: ' . $this->log());
    }
}
