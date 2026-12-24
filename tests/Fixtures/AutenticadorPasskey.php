<?php
declare(strict_types=1);

/**
 * Autenticador WebAuthn em software, só para testes (REQ-384). Faz o papel do navegador e do aparelho: gera a chave ES256 com o
 * OpenSSL, monta `clientDataJSON` e `authenticatorData` e assina. Quem confere é sempre o servidor real.
 *
 * `$desvios` troca uma parte da resposta para provar a recusa: `origem`, `rpId`, `tipo`, `desafio` (base64url), `crossOrigin`,
 * `topOrigin`, `flags`, `contador`, `handle` (bytes) `assinatura` (estraga um byte) e `packed`
 * (autoatestado no lugar de `none`).
 */
final class AutenticadorPasskey
{
    private const PRESENTE = 0x01;
    public const VERIFICADA = 0x04;

    public readonly string $id;
    public int $contador = 0;
    private OpenSSLAsymmetricKey $chave;
    private string $handle = '';

    public function __construct(private string $host)
    {
        $this->id = random_bytes(32);
        $chave = openssl_pkey_new(['config' => CONN2FLOW_GESTOR_ROOT . '/demo-wasm/openssl.cnf', 'private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        if ($chave === false) throw new RuntimeException('OpenSSL não gerou a chave: ' . openssl_error_string());
        $this->chave = $chave;
    }

    /** Resposta de `navigator.credentials.create()`. @param array $opcoes CreationOptionsJSON devolvido pelo servidor. */
    public function criar(array $opcoes, array $desvios = []): string
    {
        $this->handle = self::bytes($opcoes['user']['id']);
        $ec = openssl_pkey_get_details($this->chave)['ec'];
        // COSE_Key: {1: 2 (EC2), 3: -7 (ES256), -1: 1 (P-256), -2: x, -3: y}
        $cose = "\xA5\x01\x02\x03\x26\x20\x01\x21\x58\x20" . str_pad($ec['x'], 32, "\0", STR_PAD_LEFT) . "\x22\x58\x20" . str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);
        $dados = $this->dados($opcoes['rp']['id'], $desvios, 0x40) . str_repeat("\0", 16) . pack('n', strlen($this->id)) . $this->id . $cose;
        $cliente = $this->cliente('webauthn.create', $opcoes['challenge'], $desvios);
        $formato = self::texto('none') . self::texto('attStmt') . "\xA0";
        if (!empty($desvios['packed'])) {
            openssl_sign($dados . hash('sha256', $cliente, true), $assinatura, $this->chave, OPENSSL_ALGO_SHA256);
            $formato = self::texto('packed') . self::texto('attStmt') . "\xA2" . self::texto('alg') . "\x26" . self::texto('sig') . "\x58" . chr(strlen($assinatura)) . $assinatura;
        }
        $atestado = "\xA3" . self::texto('fmt') . $formato . self::texto('authData') . "\x59" . pack('n', strlen($dados)) . $dados;

        return $this->credencial(['clientDataJSON' => self::b64($cliente),
            'attestationObject' => self::b64($atestado), 'transports' => ['internal']]);
    }

    /** Resposta de `navigator.credentials.get()`. @param array $opcoes RequestOptionsJSON devolvido pelo servidor. */
    public function entrar(array $opcoes, array $desvios = []): string
    {
        $this->contador++;
        $cliente = $this->cliente('webauthn.get', $opcoes['challenge'], $desvios);
        $dados = $this->dados($opcoes['rpId'], $desvios);
        openssl_sign($dados . hash('sha256', $cliente, true), $assinatura, $this->chave, OPENSSL_ALGO_SHA256);
        if (!empty($desvios['assinatura'])) $assinatura[strlen($assinatura) - 1] = $assinatura[strlen($assinatura) - 1] ^ "\x01";

        return $this->credencial(['clientDataJSON' => self::b64($cliente), 'authenticatorData' => self::b64($dados),
            'signature' => self::b64($assinatura), 'userHandle' => self::b64($desvios['handle'] ?? $this->handle)]);
    }

    public function handle(): string
    {
        return $this->handle;
    }

    private function cliente(string $tipo, string $desafio, array $desvios): string
    {
        return json_encode(array_filter(['type' => $desvios['tipo'] ?? $tipo, 'challenge' => $desvios['desafio'] ?? $desafio, 'origin' => $desvios['origem'] ?? 'https://' . $this->host,
            'crossOrigin' => $desvios['crossOrigin'] ?? false, 'topOrigin' => $desvios['topOrigin'] ?? null], static fn($valor) => $valor !== null), JSON_UNESCAPED_SLASHES);
    }

    private function dados(string $rpId, array $desvios, int $extra = 0): string
    {
        return hash('sha256', $desvios['rpId'] ?? $rpId, true) . chr(($desvios['flags'] ?? self::PRESENTE | self::VERIFICADA) | $extra) . pack('N', $desvios['contador'] ?? $this->contador);
    }

    private function credencial(array $resposta): string
    {
        return json_encode(['id' => self::b64($this->id), 'rawId' => self::b64($this->id), 'type' => 'public-key', 'response' => $resposta,
            'clientExtensionResults' => new stdClass(), 'authenticatorAttachment' => 'platform'], JSON_THROW_ON_ERROR);
    }

    private static function texto(string $texto): string
    {
        return chr(0x60 | strlen($texto)) . $texto;
    }

    private static function b64(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    private static function bytes(string $b64): string
    {
        return (string)base64_decode(strtr($b64, '-_', '+/'));
    }
}
