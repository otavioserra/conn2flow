<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** REQ-411 / BATCH-421 — decisão do segundo fator por origem do login (senha, social e código de e-mail). */
final class InterceptarSegundoFatorReq411Test extends TestCase
{
    /** Executa a função real em processo separado, com a exigência da conta simulada. */
    private static function decidir(array $exigencia, string $origem, array $env = [], bool $permanecer = true): array
    {
        $fonte = str_replace("\r\n", "\n", (string)file_get_contents(CONN2FLOW_GESTOR_ROOT . '/modulos/perfil-usuario/perfil-usuario.php'));
        $funcoes = '';
        foreach (['perfil_usuario_2fa_interceptar', 'perfil_usuario_2fa_desafio_abrir', 'perfil_usuario_2fa_pendente_gravar', 'perfil_usuario_2fa_senha_marca', 'perfil_usuario_2fa_limpar_sessao', 'perfil_usuario_2fa_indisponivel'] as $nome) {
            self::assertSame(1, preg_match('/^function ' . $nome . '\(.*?^\}/ms', $fonte, $m), $nome);
            $funcoes .= $m[0] . "\n";
        }
        $script = '$_ENV = ' . var_export($env, true) . '; $_GESTOR = ["modulo-id" => "perfil-usuario"]; $_CONFIG = ["usuario-hash-password" => "teste"]; $s = []; $ida = null; $envios = 0;'
            . 'function gestor_incluir_biblioteca($b) {} function gestor_variaveis($p) { return $p["id"]; } function interface_alerta($p) { $GLOBALS["alerta"] = $p["msg"]; }'
            . 'function gestor_sessao_variavel($k, $v = null) { if ($v !== null) $GLOBALS["s"][$k] = $v; } function gestor_sessao_variavel_del($k) { unset($GLOBALS["s"][$k]); }'
            . 'function gestor_sessao_id() { return 1; } function banco_delete($t, $w) { foreach (array_keys($GLOBALS["s"]) as $k) if (strpos($w, chr(39) . $k . chr(39))) unset($GLOBALS["s"][$k]); }'
            . 'function gestor_redirecionar($l) { $GLOBALS["ida"] = $l; } function banco_select($p) { return ["email" => "ana@example.invalid"]; } function banco_select_name($c, $t, $e) { return [["senha" => "hash"]]; }'
            . 'function two_factor_email_send_code($i, $e) { $GLOBALS["envios"]++; } function two_factor_exigencia($i) { return ' . var_export($exigencia, true) . '; }'
            . $funcoes
            . '$r = perfil_usuario_2fa_interceptar(7, ' . var_export($permanecer, true) . ', ' . var_export($origem, true) . ');'
            . 'echo json_encode(["r" => $r, "ida" => $ida, "envios" => $envios, "pendente" => $s["pending_2fa"] ?? null, "alerta" => $alerta ?? null]);';
        $arquivo = tempnam(sys_get_temp_dir(), 'req411');
        file_put_contents($arquivo, '<?php ' . $script);
        try {
            exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($arquivo) . ' 2>&1', $saida);
        } finally {
            unlink($arquivo);
        }

        return json_decode(implode("\n", $saida), true) ?? self::fail(implode("\n", $saida));
    }

    private static function exigencia(string $modo, string $tipo = ''): array
    {
        return ['exigido' => $modo !== '', 'modo' => $modo, 'tipo' => $tipo];
    }

    public function testMesmaExigenciaParaTodasAsOrigens(): void
    {
        foreach (['password' => 'password', 'oauth_google' => 'oauth_google', 'email_code' => 'email_code+2fa'] as $origem => $gravada) {
            self::assertFalse(self::decidir(self::exigencia(''), $origem)['r'], $origem);
            foreach (['verify' => 'app', 'setup' => ''] as $modo => $tipo) {
                $d = self::decidir(self::exigencia($modo, $tipo), $origem);
                self::assertSame([true, 'signin-2fa/', 0], [$d['r'], $d['ida'], $d['envios']], "$origem $modo");
                self::assertEqualsWithDelta(time(), $d['pendente']['em'], 60, 'prazo da primeira etapa');
                // REQ-377: só quem entrou pela senha leva a marca dela, nunca o hash.
                self::assertSame($origem === 'password' ? hash_hmac('sha256', 'senha-2fa-7:hash', 'teste') : '', $d['pendente']['senha']);
                unset($d['pendente']['em'], $d['pendente']['senha']);
                self::assertSame(['user' => 7, 'keep' => 1, 'mode' => $modo, 'type' => $tipo, 'origin' => $gravada], $d['pendente']);
            }
            $falha = self::decidir(self::exigencia('indisponivel'), $origem);
            self::assertSame([true, 'signin/', null, 'login-2fa-unavailable'], [$falha['r'], $falha['ida'], $falha['pendente'], $falha['alerta']], "$origem: sem ler a conta, não entra");
        }
    }

    public function testFatorPorEmailNaoSeRepeteDepoisDoCodigoDeEmail(): void
    {
        foreach (['password', 'oauth_meta'] as $origem) {
            $d = self::decidir(self::exigencia('verify', 'email'), $origem);
            self::assertSame([true, 1, 'email'], [$d['r'], $d['envios'], $d['pendente']['type']]);
        }
        $d = self::decidir(self::exigencia('verify', 'email'), 'email_code');
        self::assertSame([false, 0, null], [$d['r'], $d['envios'], $d['pendente']]);
    }

    public function testConfiguracaoSoEhDispensadaQuandoAInstalacaoSoAceitaEmail(): void
    {
        $casos = [['true', 'true', true], ['true', 'false', true], ['false', 'false', true], ['false', 'true', false]];
        foreach ($casos as [$app, $email, $esperado]) {
            $env = ['AUTH_2FA_METHOD_APP' => $app, 'AUTH_2FA_METHOD_EMAIL' => $email];
            self::assertSame($esperado, self::decidir(self::exigencia('setup'), 'email_code', $env)['r'], "app=$app email=$email");
            self::assertTrue(self::decidir(self::exigencia('setup'), 'password', $env)['r']);
        }
        // Conta com aplicativo já configurado continua devendo o aplicativo, mesmo que a instalação só ofereça e-mail.
        self::assertTrue(self::decidir(self::exigencia('verify', 'app'), 'email_code', ['AUTH_2FA_METHOD_APP' => 'false'])['r']);
    }
}
