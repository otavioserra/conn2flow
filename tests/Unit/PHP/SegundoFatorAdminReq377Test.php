<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CONN2FLOW_GESTOR_ROOT . '/vendor/autoload.php';
foreach (['oauth', 'comunicacao', '2fa', 'ambiente-entrada'] as $biblioteca) require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/' . $biblioteca . '.php';

/** REQ-377 / BATCH-387: política do segundo fator de quem administra. Só as funções puras. */
final class SegundoFatorAdminReq377Test extends TestCase
{
    private const LIGADA = ['AUTH_2FA_ADMIN_REQUIRED' => 'true'];
    private const ENVIO = ['EMAIL_ACTIVE' => 'true', 'EMAIL_HOST' => 'smtp.x'];

    public function testLeituraDaPolitica(): void
    {
        self::assertFalse(two_factor_politica_admin([]), 'ausente');
        foreach (['' => false, 'false' => false, ' FALSE ' => false, 'true' => true, 'TRUE' => true, '1' => true, 'talvez' => true, '0' => true] as $valor => $ligada) {
            $env = ['AUTH_2FA_ADMIN_REQUIRED' => (string)$valor];
            self::assertSame($ligada, two_factor_politica_admin($env), "[$valor]");
            self::assertSame($ligada, admin_environment_ligado($env, 'AUTH_2FA_ADMIN_REQUIRED'), "a tela lê como o runtime: [$valor]");
        }
    }

    public function testEntradaComAPolitica(): void
    {
        $semSenhaNoLogin = ['AUTH_METHOD_PASSWORD_ACTIVE' => 'false'];
        // [configuração, conta com senha: sem fator, aplicativo, e-mail; conta sem senha: aplicativo]
        foreach ([
            'padrão' => [[], true, true, false, false],
            'com envio, quem usa e-mail prova o fator atual' => [self::ENVIO, true, true, true, false],
            'só google: a senha é pedida depois' => [$semSenhaNoLogin + ['AUTH_METHOD_GOOGLE_ACTIVE' => 'true', 'AUTH_METHOD_GOOGLE_TESTED' => 'true'], true, true, false, false],
            'nenhum método' => [$semSenhaNoLogin, false, false, false, false],
        ] as $caso => $esperado) {
            $env = array_shift($esperado) + self::LIGADA;
            self::assertSame($esperado, [admin_environment_entrada_possivel($env, ''), admin_environment_entrada_possivel($env, 'app'),
                admin_environment_entrada_possivel($env, 'email'), admin_environment_entrada_possivel($env, 'app', false)], $caso);
        }
        self::assertTrue(admin_environment_entrada_possivel([], 'app', false), 'desligada, a senha local não importa');
    }

    public function testLigarAPoliticaNaoPodeTrancar(): void
    {
        $semApp = ['AUTH_2FA_METHOD_APP' => 'false'];
        $pronto = ['perfil' => '1', 'fator' => 'app', 'senha' => true, 'codigos' => 3];
        $decidir = static fn(array $contas, array $antes, array $depois, bool $provado = true) => admin_environment_politica_decidir($contas, $antes, $depois, $provado);

        self::assertSame('OK', $decidir([$pronto], [], self::LIGADA));
        self::assertSame('POLITICA_OPERADOR', $decidir([$pronto], [], self::LIGADA, false));
        self::assertSame('POLITICA_SEM_APLICATIVO', $decidir([$pronto], [], self::LIGADA + $semApp));
        self::assertSame('POLITICA_SEM_APLICATIVO', $decidir([$pronto], self::LIGADA, self::LIGADA + $semApp));
        foreach (['sem código' => ['codigos' => 0], 'sem senha' => ['senha' => false], 'fator por e-mail' => ['fator' => 'email'], 'sem fator' => ['fator' => '']] as $caso => $falta) {
            self::assertSame('POLITICA_SEM_TOTP', $decidir([$falta + $pronto], [], self::LIGADA + self::ENVIO), $caso);
        }
        self::assertSame('POLITICA_SEM_TOTP', $decidir([], [], self::LIGADA), 'ninguém com vínculo');
        self::assertSame('POLITICA_SEM_TOTP', $decidir([$pronto], [], self::LIGADA + ['SITE_RESTRICTED_ACCESS' => 'true', 'SITE_RESTRICTED_PROFILES' => '9']));
        // Só recusa o que piora: desligar é livre, e o que já estava assim não impede outra mudança.
        self::assertSame('OK', $decidir([], self::LIGADA, [], false));
        self::assertSame('OK', $decidir([], self::LIGADA, self::LIGADA, false));
        self::assertSame('OK', $decidir([], self::LIGADA + $semApp, self::LIGADA + $semApp, false));
        self::assertSame('OK', $decidir([], [], $semApp, false));
    }
}
