<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/Fixtures/CadastroHttpIsolado.php';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/2fa.php';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/usuario.php';

/**
 * REQ-377 / BATCH-387 — entrada, matrícula e Segurança de quem administra, por HTTP no roteador real.
 *
 * `ana` tem perfil administrativo; `bia` é consumidora. Sem o arquivo `smtp` na pasta da instalação o e-mail está desligado, que é o
 * caso da instalação nova. A disputa entre duas trocas usa processos próprios em SQLite e, com `C2F_TEST_MARIADB`, em MariaDB.
 */
final class PerfilSegundoFatorAdminReq377Test extends TestCase
{
    private const SENHA = "Operador'Req377!";
    private const SEGREDO = 'JBSWY3DPEHPK3PXP';
    private const RECUPERACAO = 'ABCD-2345';
    private const PERFIL = 'perfil-usuario/';
    private const SEM_AVISO = 'O aviso por e-mail desta mudança não saiu.';

    private ?CadastroHttpIsolado $app = null;
    private string $pasta = '';

    protected function tearDown(): void
    {
        $this->app?->encerrar();
        $this->app = null;
        if ($this->pasta !== '') {
            foreach (array_merge(glob($this->pasta . '/api/*') ?: [], glob($this->pasta . '/*') ?: []) as $item) is_dir($item) ? rmdir($item) : unlink($item);
            rmdir($this->pasta);
        }
    }

    // ===== Entrada e matrícula

    /** Cookie do instalador: persistente, sem método, sem SMTP. Vai da senha aos códigos e ao destino, sem laço. */
    public function testSessaoDoInstaladorSeMatriculaSemEmail(): void
    {
        $this->subir('false');
        $ana = $this->entrar('ana', ['permanecer-logado' => '1']);
        $outra = $this->entrar('ana');
        $this->sql('UPDATE usuarios_tokens SET metodo_login=NULL');
        $antigas = array_column($this->sessoes('ana'), 'pubID');
        $this->app->env(['AUTH_2FA_ADMIN_REQUIRED' => 'true']);

        self::assertStringEndsWith('/signin-2fa/', $ana->get('admin-environment/')->local);
        $tela = $ana->get('signin-2fa/');
        self::assertSame([200, ''], [$tela->status, $tela->local], 'sem laço');
        self::assertStringContainsString('name="senha"', $tela->html);
        self::assertStringNotContainsString('otpauth:', $tela->html, 'o QR Code só depois da senha');
        $this->responder($ana, ['senha' => 'errada']);
        self::assertStringNotContainsString('otpauth:', $ana->get('signin-2fa/')->html);
        self::assertStringEndsWith('/signin-2fa/', $this->responder($ana, ['senha' => self::SENHA])->local);

        $segredo = self::segredoDaTela($ana->get('signin-2fa/')->html);
        self::assertStringEndsWith('/signin-2fa/', $this->responder($ana, ['codigo' => 'zero'])->local);
        self::assertSame($segredo, self::segredoDaTela($ana->get('signin-2fa/')->html), 'errar não troca o segredo');
        self::assertSame(0, (int)$this->conta('ana')['two_factor_enabled']);
        self::assertStringNotContainsString($segredo, json_encode($this->app->consultar('SELECT valor FROM sessoes_variaveis')), 'segredo cifrado na sessão');

        // Sessão nova recusada pelo banco: a matrícula é desfeita e o navegador continua com a que tinha.
        $this->sql("CREATE TRIGGER recusa BEFORE INSERT ON usuarios_tokens BEGIN SELECT RAISE(ABORT, 'teste'); END");
        $recusada = $this->responder($ana, ['codigo' => self::totp($segredo)]);
        self::assertSame([302, ''], [$recusada->status, $recusada->cabecalho('Set-Cookie')]);
        self::assertSame([$antigas, 0], [array_column($this->sessoes('ana'), 'pubID'), (int)$this->conta('ana')['two_factor_enabled']]);
        self::assertStringEndsWith('/signin-2fa/', $ana->get('admin-environment/')->local);
        $this->sql('DROP TRIGGER recusa');

        $final = $this->responder($ana, ['codigo' => self::totp($segredo)]);
        self::assertSame(200, $final->status, $final->local . $this->app->log('servidor'));
        self::assertStringContainsString('no-store', $final->cabecalho('Cache-Control'));
        $codigos = self::codigosDaTela($final->html);
        self::assertCount(10, array_unique($codigos));
        self::botaoComDica($final->html, 'data-2fa-codigos-copiar', 'Copia os códigos de recuperação para a área de transferência.', 'Copiar códigos');
        self::assertStringContainsString(self::SEM_AVISO, $final->html);
        self::assertStringNotContainsString('name="_gestor-2fa"', $final->html);

        $conta = $this->conta('ana');
        self::assertSame(['1', 'app', $segredo], [(string)$conta['two_factor_enabled'], $conta['two_factor_type'], $conta['two_factor_secret']]);
        self::assertSame(array_map('usuario_recovery_code_hash', $codigos), json_decode($conta['two_factor_recovery_codes'], true));
        $guardado = file_get_contents($this->app->banco()) . $this->app->log('servidor') . $this->app->log('*');
        foreach ($codigos as $codigo) self::assertStringNotContainsString($codigo, $guardado);

        $sessoes = $this->sessoes('ana');
        self::assertCount(1, $sessoes);
        self::assertNotContains($sessoes[0]['pubID'], $antigas);
        self::assertSame('password+2fa', $sessoes[0]['metodo_login']);
        self::assertGreaterThan(0, (int)$sessoes[0]['expiration'], 'continua persistente');
        self::assertStringContainsString('signin', $outra->get('admin-environment/')->local, 'a outra sessão caiu');

        self::assertStringEndsWith('/admin-environment/', $ana->get('signin-2fa/')->local, 'Continuar leva ao destino');
        self::assertSame(200, $ana->get('admin-environment/')->status);
        self::assertStringEndsWith('/signin/', $ana->get('signin-2fa/')->local, 'nada pendente');
        self::assertStringNotContainsString('PHP Warning', $this->app->log('servidor'));
    }

    /** Senha sozinha, código por e-mail e login social nunca dispensam senha e aplicativo. */
    public function testNenhumaEntradaDispensaSenhaEAplicativo(): void
    {
        $this->subir();
        $this->fator('ana');
        $ana = $this->entrar('ana');
        self::assertSame([], $this->sessoes('ana'));
        self::assertStringNotContainsString('name="senha"', $ana->get('signin-2fa/')->html, 'quem começou pela senha não a repete');
        $this->plena($ana, $this->responder($ana, ['codigo' => self::totp()]));

        // Código por e-mail: a caixa de correio não conta como fator.
        $ana = $this->app->visitante('203.0.113.8');
        $ana->post('signin/', ['usuario' => 'ana', 'login_method' => 'email'] + $ana->get('signin/')->campos('_gestor-form-logar'));
        self::assertStringEndsWith('/signin-2fa/', $this->responder($ana, ['codigo' => $this->conta('ana')['two_factor_email_code']])->local);
        $this->pedeSenhaEAplicativo($ana);

        // Login social: o desafio chega com a origem do provedor.
        $ana = $this->entrar('ana');
        $this->sql("UPDATE sessoes_variaveis SET valor=json_set(valor, '$.origin', 'oauth_google', '$.senha', '') WHERE variavel='pending_2fa'");
        $this->pedeSenhaEAplicativo($ana);

        // Sessões que já existiam.
        foreach (['password', 'google+2fa', 'session+2fa', 'email_code+2fa'] as $metodo) {
            $this->sql("UPDATE usuarios_tokens SET metodo_login='$metodo'");
            self::assertStringEndsWith('/signin-2fa/', $ana->get('admin-environment/')->local, $metodo);
            $this->pedeSenhaEAplicativo($ana);
        }
        self::assertCount(1, array_filter($this->sessoes('ana'), fn($s) => $s['pubID'] === $this->ultima), 'a sessão limitada foi trocada, não acumulada');
    }

    /** Quem só tem o fator por e-mail prova a senha e o e-mail antes de cadastrar o aplicativo. */
    #[DataProvider('provasDoEmail')]
    public function testFatorPorEmailViraAplicativo(string $prova): void
    {
        $this->subir();
        $this->smtp();
        $this->sql("UPDATE usuarios SET two_factor_enabled=1, two_factor_type='email', two_factor_recovery_codes='" . json_encode([usuario_recovery_code_hash(self::RECUPERACAO)]) . "' WHERE usuario='ana'");
        $ana = $this->entrar('ana');
        self::assertStringNotContainsString('otpauth:', $ana->get('signin-2fa/')->html, 'a senha sozinha não toma a conta');
        self::assertStringEndsWith('/signin-2fa/', $this->responder($ana, ['codigo' => 'zero'])->local);
        self::assertStringNotContainsString('otpauth:', $ana->get('signin-2fa/')->html);

        $this->responder($ana, ['codigo' => $prova === 'email' ? $this->conta('ana')['two_factor_email_code'] : self::RECUPERACAO]);
        self::assertSame([], $this->sessoes('ana'), 'o e-mail não conclui a entrada');
        $segredo = self::segredoDaTela($ana->get('signin-2fa/')->html);
        $final = $this->responder($ana, ['codigo' => self::totp($segredo)]);
        self::assertCount(10, self::codigosDaTela($final->html));
        self::assertStringNotContainsString(self::SEM_AVISO, $final->html);
        self::assertSame('app', $this->conta('ana')['two_factor_type']);
        self::assertSame('password+2fa', $this->sessoes('ana')[0]['metodo_login']);
        $this->avisou('O aplicativo autenticador da sua conta foi trocado.', [$segredo, self::RECUPERACAO]);
    }

    public static function provasDoEmail(): array
    {
        return ['código do e-mail' => ['email'], 'código de recuperação' => ['recuperacao']];
    }

    public function testCancelarSairESessaoEncerradaPorSenhaErrada(): void
    {
        $this->subir('false');
        $ana = $this->entrar('ana');
        $this->app->env(['AUTH_2FA_ADMIN_REQUIRED' => 'true']);
        $ana->get('signin-2fa/');
        for ($i = 0; $i < 2; $i++) self::assertStringEndsWith('/signin-2fa/', $this->responder($ana, ['senha' => 'errada'])->local);
        $fim = $this->responder($ana, ['senha' => 'errada']);
        self::assertSame(403, $fim->status);
        self::assertStringContainsString('Entre de novo', $fim->html);
        self::assertSame([], $this->sessoes('ana'));
        self::assertStringEndsWith('/signin/', $ana->get('signin-2fa/')->local);

        $this->app->env(['AUTH_2FA_ADMIN_REQUIRED' => 'false']);
        $ana = $this->entrar('ana');
        $this->app->env(['AUTH_2FA_ADMIN_REQUIRED' => 'true']);
        $ana->get('signin-2fa/');
        self::assertStringEndsWith('/signout/', $ana->get('signin-2fa/?cancelar=sim')->local);
        $ana->get('signout/');
        self::assertSame([], $this->sessoes('ana'));
    }

    /** Política desligada: administrador e consumidor entram como hoje. Ligada, a consumidora continua igual. */
    public function testQuemNaoEAlcancadoSegueComoHoje(): void
    {
        $this->subir('false');
        $ana = $this->entrar('ana');
        self::assertSame('password', $this->sessoes('ana')[0]['metodo_login']);
        self::assertSame(200, $ana->get('admin-environment/')->status);
        self::assertStringNotContainsString('Concluir verificação', $ana->get(self::PERFIL)->html);
        self::assertStringContainsString('"status":"success"', $this->acao($ana, 'api-token-gerar', ['nome' => 'cli', 'escopos' => ['read'], 'reautenticacao_senha' => self::SENHA])->html);

        $this->app->env(['AUTH_2FA_ADMIN_REQUIRED' => 'true']);
        $bia = $this->entrar('bia');
        self::assertSame('password', $this->sessoes('bia')[0]['metodo_login']);
        $this->fator('bia');
        $outra = $this->entrar('bia');
        $resposta = $this->responder($outra, ['codigo' => self::totp()]);
        self::assertStringNotContainsString('signin', $resposta->local);
        self::assertStringEndsWith('/signin/', $outra->get('signin-2fa/')->local);
        $desativar = fn() => $this->acao($outra, 'seguranca-2fa-desativar', ['senha' => self::SENHA, 'codigo' => self::totp(self::SEGREDO, 1)])->json();
        $retorno = $desativar();
        self::assertSame('success', $retorno['status'], json_encode($retorno, JSON_UNESCAPED_UNICODE));
        self::assertStringContainsString(self::SEM_AVISO, $retorno['message']);
        self::assertStringContainsString('2FA desativado com sucesso.', $outra->get(self::PERFIL)->html, 'aparece depois de recarregar');
        self::assertSame([0, 1], [(int)$this->conta('bia')['two_factor_enabled'], count($this->sessoes('bia'))]);
        self::assertStringContainsString('signin', $bia->get(self::PERFIL)->local, 'a outra sessão caiu');
        self::assertSame(200, $outra->get(self::PERFIL)->status, 'a atual continua');
    }

    // ===== Código repetido, limite e recuperação

    public function testCodigoRepetidoELimitePorConta(): void
    {
        $this->subir('true', ['AUTH_2FA_MAX_ATTEMPTS' => '0']);
        $this->fator('ana');
        $ana = $this->entrar('ana');
        $codigo = self::totp();
        $this->plena($ana, $this->responder($ana, ['codigo' => $codigo]));

        $outra = $this->entrar('ana');
        self::assertStringEndsWith('/signin-2fa/', $this->responder($outra, ['codigo' => $codigo])->local);
        self::assertStringContainsString('Espere o próximo', $outra->get('signin-2fa/')->html);
        for ($i = 2; $i < 5; $i++) self::assertStringEndsWith('/signin-2fa/', $this->responder($outra, ['codigo' => 'zero'])->local);
        self::assertStringEndsWith('/signin/', $this->responder($outra, ['codigo' => 'zero'])->local, 'o 0 da instalação não vale para quem administra');

        $outra = $this->entrar('ana');
        for ($i = 0; $i < 5; $i++) $this->responder($outra, ['codigo' => 'zero']);
        $this->sql('UPDATE usuarios SET two_factor_ultimo_passo=NULL');
        $outra = $this->entrar('ana');
        self::assertStringEndsWith('/signin/', $this->responder($outra, ['codigo' => self::totp()])->local, 'no limite nem o código certo entra');
        self::assertStringContainsString('Aguarde 15 minutos', $outra->get('signin/')->html);
        self::assertCount(1, $this->sessoes('ana'), 'quem já estava dentro continua');
        self::assertStringContainsString('Aguarde 15 minutos', $this->acao($ana, 'seguranca-2fa-codigos', ['senha' => self::SENHA, 'codigo' => self::totp()])->json()['message'], 'o mesmo contador vale no perfil');
    }

    public function testCodigoDeRecuperacaoEntraUmaVezELevaASeguranca(): void
    {
        $this->subir();
        $this->smtp();
        $this->fator('ana');
        $ana = $this->entrar('ana');
        $resposta = $this->responder($ana, ['codigo' => self::RECUPERACAO]);
        self::assertStringEndsWith('/perfil-usuario/?aba=seguranca', $resposta->local);
        self::assertSame('password+2fa', $this->sessoes('ana')[0]['metodo_login']);
        $this->avisou('Um código de recuperação foi usado para entrar na sua conta.', [self::RECUPERACAO]);
        self::assertStringContainsString('configurar-seguranca=trocar', $ana->get(self::PERFIL . '?aba=seguranca')->html);

        $outra = $this->entrar('ana');
        self::assertStringEndsWith('/signin-2fa/', $this->responder($outra, ['codigo' => self::RECUPERACAO])->local);
        self::assertCount(1, $this->sessoes('ana'));
    }

    // ===== Sessão limitada no perfil

    public function testSessaoLimitadaSoFazOQueEstaNaLista(): void
    {
        $this->subir('false');
        $ana = $this->entrar('ana');
        $this->sql("INSERT INTO usuarios_api_tokens (id_usuarios_api_tokens, id_usuarios, nome, token_hash, token_prefix, escopos, status, data_criacao) VALUES (900, 101, 'x', 'h', 'c2f_pat_x', '[\"read\"]', 'A', '2026-01-01 00:00:00')");
        // Confirmação de senha recente não vence a política.
        $this->acao($ana, 'api-token-gerar', ['nome' => 'cli', 'escopos' => ['read'], 'reautenticacao_senha' => self::SENHA]);
        $chaves = count($this->app->consultar('SELECT 1 FROM usuarios_api_tokens'));
        $this->app->env(['AUTH_2FA_ADMIN_REQUIRED' => 'true', 'AUTH_METHOD_GOOGLE_ACTIVE' => 'true', 'AUTH_METHOD_GOOGLE_TESTED' => 'true']);
        $antes = $this->conta('ana');

        $pagina = $ana->get(self::PERFIL);
        self::assertSame(200, $pagina->status);
        self::assertStringContainsString('Concluir verificação', $pagina->html);
        foreach (['api-token-gerar' => ['nome' => 'y', 'escopos' => ['read']], 'seguranca-social-vincular' => ['provider' => 'google'], 'seguranca-social-desvincular' => ['provider' => 'google'],
            'excluir-conta' => ['senha' => self::SENHA], 'seguranca-2fa-desativar' => ['senha' => self::SENHA, 'codigo' => '1'], 'seguranca-2fa-trocar' => [], 'seguranca-2fa-codigos' => [],
            'preferencia-salvar' => [], 'acao-futura' => []] as $opcao => $campos) {
            $resposta = $this->acao($ana, $opcao, $campos + ['reautenticacao_senha' => self::SENHA]);
            self::assertSame([403, 'SEGUNDO_FATOR_PENDENTE'], [$resposta->status, $resposta->json()['code'] ?? $resposta->html], $opcao);
        }
        foreach (['nome', 'email', 'usuario', 'senha'] as $campo) {
            $formulario = $ana->get(self::PERFIL . "?mudar-$campo=sim")->campos('_gestor-interface-edit-dados') ?: ['_gestor-atualizar' => '1', '_gestor-registro-id' => 'ana'];
            $resposta = $ana->post(self::PERFIL, ["mudar-$campo-banco" => '1', $campo => 'novo.valor@example.invalid', '_gestor-atualizar' => '1', '_csrf_token' => $pagina->csrf()] + $formulario);
            self::assertSame(403, $resposta->status, $campo);
        }
        self::assertSame($antes, $this->conta('ana'));
        self::assertCount($chaves, $this->app->consultar('SELECT 1 FROM usuarios_api_tokens'));
        self::assertSame([], $this->app->consultar('SELECT 1 FROM usuarios_provedores'));
        self::assertSame('success', $this->acao($ana, 'api-token-revogar', ['id' => 900])->json()['status'], 'revogar continua');
        self::assertSame('success', $this->acao($ana, 'sessoes-revogar-outras')->json()['status']);

        // Matrícula pelo próprio perfil: a sessão sai plena e com outro identificador.
        $pubID = $this->sessoes('ana')[0]['pubID'];
        $segredo = self::segredoDaTela($ana->get(self::PERFIL . '?configurar-seguranca=sim')->html);
        $ativar = fn(array $campos) => $this->acao($ana, 'seguranca-2fa-ativar', $campos + ['metodo' => 'app', 'codigo' => self::totp($segredo)]);
        self::assertSame(409, $ativar(['metodo' => 'email', 'reautenticacao_senha' => self::SENHA])->status);
        self::assertSame('REAUTH_REQUIRED', $ativar([])->json()['code'], 'a senha é deste pedido');
        self::assertCount(10, $ativar(['reautenticacao_senha' => self::SENHA])->json()['recovery_codes']);
        self::assertSame(['password+2fa'], array_column($this->sessoes('ana'), 'metodo_login'));
        self::assertNotSame($pubID, $this->sessoes('ana')[0]['pubID']);
        self::assertSame(200, $ana->get('admin-environment/')->status);
    }

    // ===== Senha trocada no meio, falha ao gravar e retorno distribuído

    public static function desafiosAbertos(): array
    {
        return ['matrícula de quem administra' => ['ana', false, 'password'], 'entrada de quem administra' => ['ana', true, 'password'], 'senha dada na sessão limitada' => ['ana', false, 'session'],
            'senha dada depois do login social' => ['ana', true, 'oauth_google'], 'matrícula de consumidor' => ['bia', false, 'password'], 'entrada de consumidor' => ['bia', true, 'password']];
    }

    /** Quem entrou com a senha vazada perde o desafio quando o titular a redefine pela tela. */
    #[DataProvider('desafiosAbertos')]
    public function testRedefinirASenhaEncerraODesafioAberto(string $usuario, bool $comFator, string $origem): void
    {
        $obrigatorio = $usuario === 'bia' ? ['AUTH_2FA_REQUIRED' => 'true'] : [];
        $this->subir($origem === 'session' ? 'false' : 'true', $obrigatorio);
        if ($comFator) $this->fator($usuario);
        $intruso = $this->entrar($usuario);
        if ($origem === 'session') $this->app->env(['AUTH_2FA_ADMIN_REQUIRED' => 'true']);
        if ($origem === 'oauth_google') $this->sql("UPDATE sessoes_variaveis SET valor=json_set(valor, '$.origin', 'oauth_google', '$.senha', '') WHERE variavel='pending_2fa'");
        if ($origem !== 'password') $this->responder($intruso, ['senha' => self::SENHA]);
        $tela = $intruso->get('signin-2fa/')->html;
        self::assertStringContainsString('name="codigo"', $tela);
        $segredo = $comFator ? self::SEGREDO : self::segredoDaTela($tela);
        $envio = ['codigo' => self::totp($segredo), 'metodo' => 'app', '_gestor-2fa' => '1', '_csrf_token' => $intruso->get('signin-2fa/')->csrf()] + $intruso->get('signin-2fa/')->campos('_gestor-form-2fa');

        $this->redefinirSenha($usuario, 'Outra-Senha-Req377!');
        $destino = $origem === 'session' ? '/signin-2fa/' : '/signin/';
        $resposta = $intruso->post('signin-2fa/', $envio);
        if ($resposta->status !== 403) self::assertMatchesRegularExpression('~/signin(-2fa)?/$~', $resposta->local, $destino);
        self::assertSame($comFator ? 1 : 0, (int)$this->conta($usuario)['two_factor_enabled']);
        self::assertSame([], $this->sessoes($usuario));
        if ($origem !== 'session') self::assertStringContainsString('mudou depois que esta entrada começou', $intruso->get('signin/')->html);
        self::assertStringEndsWith('/signin/', $intruso->get('signin-2fa/')->local);

        $titular = $this->entrar($usuario, ['senha' => 'Outra-Senha-Req377!']);
        self::assertSame(200, $titular->get('signin-2fa/')->status, 'o titular entra com a senha nova');
    }

    /** A troca de aplicativo aberta morre com a sessão; e a senha antiga não a conclui. */
    public function testRedefinirASenhaEncerraATrocaAberta(): void
    {
        $this->subir();
        $ana = $this->plenaNova();
        $tela = $ana->get(self::PERFIL . '?configurar-seguranca=trocar');
        $novo = self::segredoDaTela($tela->html);
        $this->redefinirSenha('ana', 'Outra-Senha-Req377!');
        $ana->ajax(self::PERFIL, 'seguranca-2fa-trocar', ['senha' => self::SENHA, 'codigo' => self::totp(), 'codigo_novo' => self::totp($novo)], $tela->csrf());
        self::assertSame(self::SEGREDO, $this->conta('ana')['two_factor_secret']);
        self::assertSame([], $this->sessoes('ana'));
    }

    /** Falha ao gravar não é código errado nem gasta tentativa; e a matrícula obrigatória entrega os códigos de recuperação. */
    #[DataProvider('pessoas')]
    public function testFalhaAoGravarAMatriculaNaoGastaTentativa(string $usuario): void
    {
        $this->subir($usuario === 'ana' ? 'true' : 'false', $usuario === 'ana' ? [] : ['AUTH_2FA_REQUIRED' => 'true']);
        $pessoa = $this->entrar($usuario);
        $segredo = self::segredoDaTela($pessoa->get('signin-2fa/')->html);
        $this->sql("CREATE TRIGGER recusa BEFORE UPDATE ON usuarios BEGIN SELECT RAISE(ABORT, 'teste'); END");
        for ($i = 0; $i < 6; $i++) {
            self::assertStringEndsWith('/signin-2fa/', $this->responder($pessoa, ['codigo' => self::totp($segredo), 'metodo' => 'app'])->local);
        }
        $tela = $pessoa->get('signin-2fa/')->html;
        self::assertStringNotContainsString('Código inválido', $tela);
        self::assertStringContainsString($segredo, $tela, 'o desafio continua');
        self::assertSame([], $this->app->consultar("SELECT 1 FROM sessoes_variaveis WHERE variavel='pending_2fa_tentativas'"));
        self::assertSame([], $this->sessoes($usuario));
        $this->sql('DROP TRIGGER recusa');

        $final = $this->responder($pessoa, ['codigo' => self::totp($segredo), 'metodo' => 'app']);
        self::assertStringContainsString('no-store', $final->cabecalho('Cache-Control'));
        $codigos = self::codigosDaTela($final->html);
        self::assertCount(10, $codigos);
        self::assertSame(array_map('usuario_recovery_code_hash', $codigos), json_decode($this->conta($usuario)['two_factor_recovery_codes'], true));
        self::assertSame(['password+2fa'], array_column($this->sessoes($usuario), 'metodo_login'));
        self::assertStringNotContainsString('signin', $pessoa->get('signin-2fa/')->local);
        self::assertSame([], self::codigosDaTela($pessoa->get('signin-2fa/')->html), 'uma vez só');
    }

    public static function pessoas(): array
    {
        return ['administradora' => ['ana'], 'consumidora' => ['bia']];
    }

    /** Com uma sessão anterior no mesmo navegador, o retorno à instalação distribuída usa a sessão que acabou de nascer.
     *  Vai até a emissão do acesso, onde a recusa virava 503; o código de troca usa uma conexão MySQL própria, que aqui não existe. */
    public function testRetornoDistribuidoComSessaoAnterior(): void
    {
        $this->subir();
        file_put_contents($this->app->workspace . '/distribuido', '1');
        if (!$this->app->consultar("SELECT 1 FROM hooks WHERE evento='login.distribuido'")) {
            $this->sql("INSERT INTO hooks (modulo, namespace, evento, callback, tipo, prioridade, habilitado, status) VALUES ('perfil-usuario', 'perfil-usuario', 'login.distribuido', 'perfil_usuario_distribuido_login_hook', 'action', 5, 1, 'A')");
        }
        $volta = function (CadastroHttpResposta $resposta): void {
            self::assertNotSame(503, $resposta->status);
            self::assertNotSame([], $this->app->consultar('SELECT 1 FROM oauth2_tokens'), 'a instalação recebeu o acesso');
            $this->sql('DELETE FROM oauth2_tokens; UPDATE usuarios SET two_factor_ultimo_passo=NULL');
        };

        $ana = $this->plenaNova();
        $this->sql("UPDATE usuarios_tokens SET metodo_login='password'");
        self::assertStringEndsWith('/signin-2fa/', $ana->get('admin-environment/')->local);
        $this->responder($ana, ['senha' => self::SENHA]);
        $this->pedidoDistribuido();
        $volta($this->responder($ana, ['codigo' => self::totp()]));
        self::assertCount(1, $this->sessoes('ana'), 'a anterior foi trocada');

        // Matrícula: o retorno acontece depois dos códigos.
        $this->sql("UPDATE usuarios SET two_factor_enabled=0; UPDATE usuarios_tokens SET metodo_login='password'");
        $ana->get('signin-2fa/');
        $this->responder($ana, ['senha' => self::SENHA]);
        $segredo = self::segredoDaTela($ana->get('signin-2fa/')->html);
        $this->pedidoDistribuido();
        self::assertCount(10, self::codigosDaTela($this->responder($ana, ['codigo' => self::totp($segredo)])->html));
        $volta($ana->get('signin-2fa/'));

        // Consumidora só com senha, já conectada neste navegador.
        $bia = $this->entrar('bia');
        $formulario = $bia->get('signin/');
        $this->pedidoDistribuido();
        $volta($bia->post('signin/', ['usuario' => 'bia', 'senha' => self::SENHA, '_csrf_token' => $formulario->csrf()] + $formulario->campos('_gestor-form-logar')));
    }

    /** Sessão aberta pelo canal distribuído não prova senha e aplicativo: não cria chave de API. */
    public function testSessaoDistribuidaDeAdministradorNaoCriaChave(): void
    {
        $this->subir();
        $ana = $this->plenaNova();
        $csrf = $ana->get(self::PERFIL)->csrf();
        $gerar = fn() => $ana->ajax(self::PERFIL, 'api-token-gerar', ['nome' => 'cli', 'escopos' => ['read'], 'reautenticacao_senha' => self::SENHA], $csrf);
        $this->sql("UPDATE usuarios_tokens SET metodo_login='distributed'");
        self::assertSame([403, 'SEGUNDO_FATOR_PENDENTE'], [$gerar()->status, $gerar()->json()['code']]);
        self::assertSame([], $this->app->consultar('SELECT 1 FROM usuarios_api_tokens'));
        $this->sql("UPDATE usuarios_tokens SET metodo_login='password+2fa'");
        self::assertSame('success', $gerar()->json()['status']);
    }

    /** `AUTH_2FA_MAX_ATTEMPTS=0` continua sem limite para a consumidora, com a política ligada ou não. */
    #[DataProvider('politicas')]
    public function testZeroContinuaSemLimiteParaConsumidora(string $politica): void
    {
        $this->subir($politica, ['AUTH_2FA_MAX_ATTEMPTS' => '0']);
        $this->fator('bia');
        $bia = $this->entrar('bia');
        for ($i = 0; $i < 12; $i++) self::assertStringEndsWith('/signin-2fa/', $this->responder($bia, ['codigo' => 'zero'])->local, "envio $i");
        self::assertStringNotContainsString('signin', $this->responder($bia, ['codigo' => self::totp()])->local);
        self::assertCount(1, $this->sessoes('bia'));
    }

    public static function politicas(): array
    {
        return ['desligada' => ['false'], 'ligada' => ['true']];
    }

    // ===== Trocar, códigos novos e desativar

    #[DataProvider('codigosAntigos')]
    public function testTrocarOAplicativo(string $antigo): void
    {
        $this->subir();
        $this->smtp();
        $ana = $this->plenaNova();
        $this->sql("INSERT INTO usuarios_tokens (id_usuarios, pubID, pubIDValidation, expiration, ip, user_agent, data_criacao) VALUES (101, 'outra', 'x', 4000000000, '203.0.113.9', 'x', '" . date('Y-m-d H:i:s') . "')");
        $this->sql("INSERT INTO oauth2_tokens (id_usuarios, pubID, pubIDValidation, expiration, ip, user_agent, tipo) VALUES (101, 'app', 'x', 4000000000, '203.0.113.9', 'x', 'access')");
        $this->sql("INSERT INTO usuarios_api_tokens (id_usuarios_api_tokens, id_usuarios, nome, token_hash, token_prefix, escopos, status, data_criacao) VALUES (900, 101, 'x', 'h', 'c2f_pat_x', '[\"read\"]', 'A', '2026-01-01 00:00:00')");
        $pubID = $this->ultima;
        $codigo = $antigo === 'aplicativo' ? self::totp() : self::RECUPERACAO;

        $tela = $ana->get(self::PERFIL . '?configurar-seguranca=trocar');
        $novo = self::segredoDaTela($tela->html);
        self::assertNotSame(self::SEGREDO, $novo);
        $trocar = fn(array $campos = []) => $this->acao($ana, 'seguranca-2fa-trocar', $campos + ['senha' => self::SENHA, 'codigo' => $codigo, 'codigo_novo' => self::totp($novo)])->json();
        $antes = $this->conta('ana');
        self::assertSame('REAUTH_INVALID', $trocar(['senha' => 'errada'])['code']);
        self::assertSame('CODIGO_NOVO', $trocar(['codigo_novo' => self::totp()])['code']);
        self::assertSame('CODIGO_ATUAL', $trocar(['codigo' => 'zero'])['code']);
        // O encerramento das sessões falha: fator, código gasto e sessões ficam como estavam.
        $this->sql("CREATE TRIGGER recusa BEFORE DELETE ON oauth2_tokens BEGIN SELECT RAISE(ABORT, 'teste'); END");
        self::assertSame('error', $trocar()['status']);
        self::assertSame($antes, $this->conta('ana'));
        self::assertCount(2, $this->sessoes('ana'));
        $this->sql('DROP TRIGGER recusa');
        self::assertFileDoesNotExist($this->app->workspace . '/correio.log');

        $retorno = $trocar();
        self::assertSame('success', $retorno['status'], json_encode($retorno) . $this->app->log('servidor'));
        self::assertCount(10, $retorno['recovery_codes']);
        self::assertStringNotContainsString(self::SEM_AVISO, $retorno['message']);
        self::assertSame($novo, $this->conta('ana')['two_factor_secret']);
        self::assertSame(['password+2fa'], array_column($this->sessoes('ana'), 'metodo_login'));
        self::assertNotContains($this->sessoes('ana')[0]['pubID'], [$pubID, 'outra']);
        self::assertSame([], $this->app->consultar('SELECT 1 FROM oauth2_tokens WHERE id_usuarios=101'));
        self::assertSame('A', $this->app->consultar('SELECT status FROM usuarios_api_tokens WHERE id_usuarios_api_tokens=900')[0]['status'], 'a chave de API fica');
        self::assertSame(200, $ana->get('admin-environment/')->status, 'a sessão atual continua');
        $this->avisou('O aplicativo autenticador da sua conta foi trocado.', [$novo, self::SEGREDO, ...$retorno['recovery_codes']]);

        $de_novo = $this->entrar('ana');
        foreach ([self::totp(), self::RECUPERACAO] as $velho) self::assertStringEndsWith('/signin-2fa/', $this->responder($de_novo, ['codigo' => $velho])->local, 'o aparelho antigo não entra');
        $this->plena($de_novo, $this->responder($de_novo, ['codigo' => $retorno['recovery_codes'][0]]));
    }

    public static function codigosAntigos(): array
    {
        return ['com o aplicativo antigo' => ['aplicativo'], 'com código de recuperação' => ['recuperacao']];
    }

    public function testGerarCodigosNovosEFatorObrigatorio(): void
    {
        $this->subir();
        $this->smtp('erro');
        $ana = $this->plenaNova();
        $gerar = fn(array $campos = []) => $this->acao($ana, 'seguranca-2fa-codigos', $campos + ['senha' => self::SENHA, 'codigo' => self::totp()])->json();
        self::assertSame('REAUTH_REQUIRED', $gerar(['senha' => ''])['code']);
        self::assertSame('error', $gerar(['codigo' => self::RECUPERACAO])['status'], 'exige o aplicativo');
        $retorno = $gerar();
        self::assertCount(10, $retorno['recovery_codes']);
        self::assertStringContainsString(self::SEM_AVISO, $retorno['message'], 'SMTP com erro');
        self::assertSame(array_map('usuario_recovery_code_hash', $retorno['recovery_codes']), json_decode($this->conta('ana')['two_factor_recovery_codes'], true));
        self::assertSame([$this->ultima], array_column($this->sessoes('ana'), 'pubID'), 'códigos novos não mexem nas sessões');
        self::assertStringContainsString('já foi usado', $gerar()['message']);

        $pagina = $ana->get(self::PERFIL)->html;
        self::assertStringNotContainsString('btn-2fa-desativar', $pagina);
        self::botaoComDica($pagina, 'id="btn-2fa-codigos"', 'Cria dez códigos novos e invalida os anteriores.', 'Gerar códigos de recuperação');
        self::assertStringNotContainsString('<!-- 2fa-', $pagina);
        $resposta = $this->acao($ana, 'seguranca-2fa-desativar', ['senha' => self::SENHA, 'codigo' => self::totp(self::SEGREDO, 1)]);
        self::assertSame([409, 'FATOR_OBRIGATORIO'], [$resposta->status, $resposta->json()['code']]);
        self::assertSame(1, (int)$this->conta('ana')['two_factor_enabled']);

        $ingles = $ana->get('en/' . self::PERFIL . '?configurar-seguranca=trocar')->html;
        self::botaoComDica($ingles, 'id="btn-2fa-trocar"', 'Moves two-step verification to another device.', 'Change app');
        foreach (['Code from the new app', 'Change app'] as $texto) self::assertStringContainsString($texto, $ingles);

        // Senha redefinida entre a conferência e a gravação: os códigos em vigor continuam.
        $antes = $this->conta('ana')['two_factor_recovery_codes'];
        $this->sql("CREATE TRIGGER redefine AFTER UPDATE OF two_factor_ultimo_passo ON usuarios BEGIN UPDATE usuarios SET senha='outra' WHERE id_usuarios=NEW.id_usuarios; END");
        self::assertSame('SENHA_MUDOU', $gerar(['codigo' => self::totp(self::SEGREDO, 1)])['code'] ?? null);
        self::assertSame(['outra', $antes], [$this->conta('ana')['senha'], $this->conta('ana')['two_factor_recovery_codes']]);
    }

    public static function motores(): array
    {
        return ['sqlite' => ['sqlite'], 'mariadb' => ['mariadb']];
    }

    /** O mesmo código de recuperação em duas trocas ao mesmo tempo: só uma vale. */
    #[DataProvider('motores')]
    public function testDuasTrocasSimultaneas(string $motor): void
    {
        $this->pasta = str_replace('\\', '/', (string)realpath(sys_get_temp_dir())) . '/c2f_onda5_h_' . bin2hex(random_bytes(6));
        mkdir($this->pasta, 0700);
        if ($motor === 'mariadb') {
            $partes = explode(';', (string)getenv('C2F_TEST_MARIADB'));
            if (count($partes) !== 4) self::markTestSkipped('MariaDB descartável não informado (C2F_TEST_MARIADB)');
            if (!preg_match('/^c2f_onda\d+_/', $partes[3])) self::fail('Banco sem nome descartável');
            $banco = ['tipo' => 'mysqli'] + array_combine(['host', 'usuario', 'senha', 'nome'], $partes);
            $conexao = new mysqli(...$partes);
        } else {
            $banco = ['tipo' => 'sqlite', 'nome' => $this->pasta . '/banco.sqlite'];
            $conexao = new PDO('sqlite:' . $banco['nome'], null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $conexao->query('PRAGMA journal_mode=WAL');
        }
        foreach (['DROP TABLE IF EXISTS usuarios', 'DROP TABLE IF EXISTS usuarios_tokens', 'DROP TABLE IF EXISTS oauth2_tokens',
            'CREATE TABLE usuarios (id_usuarios INTEGER PRIMARY KEY, two_factor_enabled INTEGER, two_factor_type VARCHAR(10), two_factor_secret VARCHAR(64), two_factor_email_code VARCHAR(10), two_factor_recovery_codes TEXT, two_factor_ultimo_passo BIGINT, senha VARCHAR(60), status CHAR(1))',
            'CREATE TABLE usuarios_tokens (id_usuarios INTEGER, pubID VARCHAR(80))', 'CREATE TABLE oauth2_tokens (id_usuarios INTEGER)',
            "INSERT INTO usuarios VALUES (1, 1, 'app', '" . self::SEGREDO . "', '', '" . json_encode([usuario_recovery_code_hash(self::RECUPERACAO)]) . "', NULL, 'hash', 'A')",
            "INSERT INTO usuarios_tokens VALUES (1, 'a'), (2, 'b')"] as $sql) $conexao->query($sql);

        $processos = $codigos = [];
        $inicio = microtime(true) + 1.5;
        // O terceiro conferiu uma senha que deixou de valer: não grava nem gasta o código.
        foreach (['KRSXG5CTMVRXEZLU' => 'hash', 'MFRGGZDFMZTWQ2LK' => 'hash', 'GEZDGNBVGY3TQOJQ' => 'hash antigo'] as $segredo => $senha) {
            $pedido = json_encode(['banco' => $banco, 'inicio' => $inicio, 'pasta' => $this->pasta, 'segredo' => $segredo, 'codigo' => self::RECUPERACAO, 'senha' => $senha]);
            $processos[$segredo] = [proc_open([PHP_BINARY, dirname(__DIR__) . '/Fixtures/SegundoFatorTrocaReq377Processo.php', $pedido], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes), $pipes];
        }
        foreach ($processos as $segredo => [$processo, $pipes]) {
            $linhas = explode("\n", trim((string)stream_get_contents($pipes[1])));
            $codigos[$segredo] = end($linhas) . stream_get_contents($pipes[2]);
            proc_close($processo);
        }
        $vencedor = array_search('"OK"', $codigos, true);
        self::assertNotFalse($vencedor, json_encode($codigos));
        self::assertEqualsCanonicalizing(['"OK"', '"CODIGO_ATUAL"', '"SENHA_MUDOU"'], array_values($codigos));
        self::assertSame('"SENHA_MUDOU"', $codigos['GEZDGNBVGY3TQOJQ']);
        $linha = $conexao->query('SELECT two_factor_secret, two_factor_recovery_codes FROM usuarios');
        $linha = $linha instanceof PDOStatement ? $linha->fetch(PDO::FETCH_NUM) : $linha->fetch_row();
        self::assertSame([$vencedor, '["novo-' . $vencedor . '"]'], $linha);
    }

    /**
     * Com a trava da instalação ocupada por outra conexão, a entrada não espera: só a linha da própria conta serializa. E a senha
     * trocada entre as duas conferências ainda derruba o desafio.
     */
    public function testEntradaNaoEsperaATravaDaInstalacao(): void
    {
        $conexao = $this->mariaDaEntrada();
        $partes = $this->maria;
        $trava = 'c2f-autoridade-' . substr(hash('sha256', $partes[3]), 0, 32);
        self::assertSame('1', (string)$conexao->query("SELECT GET_LOCK('$trava', 0)")->fetch_row()[0]);
        $dono = $conexao->query('SELECT CONNECTION_ID()')->fetch_row()[0];
        foreach ([1 => true, 2 => false] as $conta => $admin) {
            $r = $this->lerEntrada($this->abrirEntrada($conta));
            self::assertSame([$admin, 'destino/', null], [$r['admin'], $r['ida'], $r['alerta']], json_encode($r));
            self::assertLessThan(5, $r['tempo']);
            self::assertSame([['password+2fa']], $conexao->query("SELECT metodo_login FROM usuarios_tokens WHERE id_usuarios=$conta")->fetch_all());
        }
        self::assertSame($dono, $conexao->query("SELECT IS_USED_LOCK('$trava')")->fetch_row()[0], 'a trava esteve ocupada o tempo todo');

        // A redefinição já escreveu a senha e ainda não confirmou: a primeira conferência passa, a da transação não.
        $conexao->query('START TRANSACTION');
        $conexao->query("UPDATE usuarios SET senha='outra' WHERE id_usuarios=3");
        $processo = $this->abrirEntrada(3);
        $this->esperarConferencia(3);
        $conexao->query('COMMIT');
        $r = $this->lerEntrada($processo);
        self::assertSame(['signin/', 'login-2fa-password-changed', null], [$r['ida'], $r['alerta'], $r['pendente']]);
        self::assertSame([], $conexao->query('SELECT 1 FROM usuarios_tokens WHERE id_usuarios=3')->fetch_all());
    }

    /** Duas contas com sessão anterior entram juntas: `usuarios_tokens` não tem índice, e apagar a anterior na transação as travaria. */
    public function testDuasEntradasComSessaoAnterior(): void
    {
        $conexao = $this->mariaDaEntrada();
        $conexao->query("INSERT INTO usuarios_tokens (id_usuarios, pubID, metodo_login) VALUES (1, 'velha1', 'password'), (2, 'velha2', 'password')");
        // Segura cada transação aberta depois do INSERT, para as duas se cruzarem.
        $conexao->query('CREATE TRIGGER demora AFTER INSERT ON usuarios_tokens FOR EACH ROW SET @c2f = SLEEP(2)');
        $processos = [1 => $this->abrirEntrada(1, 'velha1'), 2 => $this->abrirEntrada(2, 'velha2')];
        foreach ($processos as $conta => $processo) {
            $r = $this->lerEntrada($processo);
            self::assertSame(['destino/', null, ['a', 'b'], ''], [$r['ida'], $r['alerta'], $r['cookies'], $r['erros']]);
            self::assertGreaterThan(2, $r['tempo'], 'as transações se cruzaram');
            self::assertSame([['password+2fa']], $conexao->query("SELECT metodo_login FROM usuarios_tokens WHERE id_usuarios=$conta")->fetch_all());
        }
    }

    /** Sessão que o banco não gravou: nada de cookie novo, e a sessão anterior continua. */
    public function testInsertRecusadoPreservaASessaoAnterior(): void
    {
        $conexao = $this->mariaDaEntrada();
        $conexao->query("INSERT INTO usuarios_tokens (id_usuarios, pubID, metodo_login) VALUES (2, 'velha2', 'password')");
        $conexao->query("CREATE TRIGGER recusa BEFORE INSERT ON usuarios_tokens FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'recusado'");
        $r = $this->lerEntrada($this->abrirEntrada(2, 'velha2'));
        self::assertSame(['signin-2fa/', 'security-2fa-change-error', []], [$r['ida'], $r['alerta'], $r['cookies']]);
        self::assertSame(2, $r['pendente']['user']);
        self::assertSame([['velha2']], $conexao->query('SELECT pubID FROM usuarios_tokens')->fetch_all());
    }

    /** Escolhida como vítima de um deadlock, a entrada repete a transação e conclui com o mesmo código. */
    public function testDeadlockRepeteSemOutroCodigo(): void
    {
        $conexao = $this->mariaDaEntrada();
        $conexao->query('START TRANSACTION');
        // Mais escritas deste lado: o banco desfaz a transação mais leve.
        for ($i = 0; $i < 30; $i++) $conexao->query("INSERT INTO usuarios_perfis_modulos VALUES ('x', 'y')");
        $conexao->query('SELECT * FROM usuarios_tokens FOR UPDATE');
        $processo = $this->abrirEntrada(4);
        $this->esperarConferencia(4);
        $conexao->query("UPDATE usuarios SET two_factor_email_code='x' WHERE id_usuarios=4");
        $conexao->query('COMMIT');
        $r = $this->lerEntrada($processo);
        self::assertStringContainsString('(1213)', $r['erros'], 'o deadlock aconteceu');
        self::assertSame(['destino/', null, ['a', 'b']], [$r['ida'], $r['alerta'], $r['cookies']]);
        self::assertSame([['password+2fa']], $conexao->query('SELECT metodo_login FROM usuarios_tokens WHERE id_usuarios=4')->fetch_all());
    }

    // ===== Apoio

    private array $maria = [];

    /** Banco descartável com as tabelas da entrada, sem índice em `usuarios_tokens` além da chave, como na instalação. */
    private function mariaDaEntrada(): mysqli
    {
        $partes = explode(';', (string)getenv('C2F_TEST_MARIADB'));
        if (count($partes) !== 4) self::markTestSkipped('MariaDB descartável não informado (C2F_TEST_MARIADB)');
        if (!preg_match('/^c2f_onda\d+_/', $partes[3])) self::fail('Banco sem nome descartável');
        $this->pasta = realpath(sys_get_temp_dir()) . '/c2f_onda5_h_' . bin2hex(random_bytes(6));
        mkdir($this->pasta, 0700);
        openssl_pkey_export($par = openssl_pkey_new(['private_key_bits' => 2048]), $privada);
        file_put_contents($this->pasta . '/publica.key', openssl_pkey_get_details($par)['key']);
        $conexao = new mysqli(...$partes);
        $this->maria = $partes;
        foreach (['usuarios', 'usuarios_tokens', 'usuarios_perfis', 'usuarios_perfis_modulos', 'sessoes_variaveis'] as $tabela) $conexao->query("DROP TABLE IF EXISTS $tabela");
        foreach (['CREATE TABLE usuarios (id_usuarios INTEGER PRIMARY KEY, id_usuarios_pai INTEGER, id_usuarios_perfis INTEGER, id_hosts INTEGER, status CHAR(1), senha VARCHAR(60), two_factor_enabled INTEGER, two_factor_type VARCHAR(10), two_factor_secret VARCHAR(64), two_factor_email_code VARCHAR(10), two_factor_recovery_codes TEXT, two_factor_ultimo_passo BIGINT)',
            'CREATE TABLE usuarios_tokens (id_usuarios_tokens INTEGER AUTO_INCREMENT PRIMARY KEY, id_usuarios INTEGER, pubID VARCHAR(80), pubIDValidation VARCHAR(255), expiration BIGINT, ip VARCHAR(64), user_agent VARCHAR(255), data_criacao DATETIME, metodo_login VARCHAR(30))',
            'CREATE TABLE usuarios_perfis (id_usuarios_perfis INTEGER, id VARCHAR(40), status CHAR(1))', 'CREATE TABLE usuarios_perfis_modulos (perfil VARCHAR(40), modulo VARCHAR(40))', 'CREATE TABLE sessoes_variaveis (id_sessoes INTEGER, variavel VARCHAR(40))',
            "INSERT INTO usuarios_perfis VALUES (1, 'administradores', 'A'), (2, 'consumidores', 'A')"] as $sql) $conexao->query($sql);
        foreach ([1 => 1, 2 => 2, 3 => 2, 4 => 2] as $id => $perfil) $conexao->query("INSERT INTO usuarios VALUES ($id, NULL, $perfil, NULL, 'A', 'hash', 1, 'app', '" . self::SEGREDO . "', '', '[]', NULL)");

        return $conexao;
    }

    /** Responde à tela `signin-2fa/` da conta noutro processo. `$anterior` é a sessão que o navegador já tinha. */
    private function abrirEntrada(int $conta, ?string $anterior = null): array
    {
        $pedido = json_encode(['banco' => ['tipo' => 'mysqli'] + array_combine(['host', 'usuario', 'senha', 'nome'], $this->maria), 'pasta' => $this->pasta, 'entrar' => $conta, 'anterior' => $anterior, 'segredo' => self::SEGREDO, 'senha' => 'hash']);

        return [proc_open([PHP_BINARY, dirname(__DIR__) . '/Fixtures/SegundoFatorTrocaReq377Processo.php', $pedido], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes), $pipes];
    }

    private function lerEntrada(array $processo): array
    {
        $linhas = explode("\n", trim((string)stream_get_contents($processo[1][1])));
        $erros = (string)stream_get_contents($processo[1][2]);
        proc_close($processo[0]);
        $r = json_decode(end($linhas), true);

        return is_array($r) ? $r + ['erros' => $erros] : self::fail(implode("\n", $linhas) . $erros);
    }

    /** A primeira conferência passou e o processo já teve tempo de parar na trava. */
    private function esperarConferencia(int $conta): void
    {
        $sinal = $this->pasta . '/conferiu-' . $conta;
        for ($i = 0; $i < 100 && !is_file($sinal); $i++) { usleep(50000); clearstatcache(); }
        self::assertFileExists($sinal);
        usleep(1000000);
    }

    private string $ultima = '';

    private function subir(string $politica = 'true', array $env = []): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) self::markTestSkipped('pdo_sqlite necessário');
        $this->app = CadastroHttpIsolado::iniciar($env + ['AUTH_METHOD_EMAIL_ACTIVE' => 'true', 'AUTH_API_ALLOWED_PROFILES' => '1,2,3,4,5,6', 'AUTH_2FA_ADMIN_REQUIRED' => $politica], static function (PDO $banco, string $workspace): void {
            CadastroHttpIsolado::recursosPendentes($banco, 'perfil-usuario');
            foreach (['pt-br', 'en'] as $idioma) {
                $modulo = CONN2FLOW_GESTOR_ROOT . "/modulos/perfil-usuario/resources/$idioma/components/";
                foreach (['perfil-usuario-seguranca' => $modulo, 'perfil-usuario-2fa-campos' => $modulo, 'layout-email-segundo-fator' => CONN2FLOW_GESTOR_ROOT . "/resources/$idioma/components/"] as $id => $pasta) {
                    $html = file_get_contents("$pasta$id/$id.html");
                    $troca = $banco->prepare('UPDATE componentes SET html=? WHERE id=? AND language=?');
                    $troca->execute([$html, $id, $idioma]);
                    if ($troca->rowCount() === 0) $banco->prepare("INSERT INTO componentes (id, nome, language, html, status, versao) VALUES (?, ?, ?, ?, 'A', 1)")->execute([$id, $id, $idioma, $html]);
                }
            }
            $modelo = $banco->query("SELECT * FROM usuarios WHERE usuario='admin'")->fetch(PDO::FETCH_ASSOC);
            $perfis = array_column($banco->query('SELECT id, id_usuarios_perfis FROM usuarios_perfis')->fetchAll(PDO::FETCH_NUM), 1, 0);
            $senha = password_hash(str_replace("'", "''", self::SENHA), PASSWORD_BCRYPT, ['cost' => 4]);
            foreach (['ana' => 'administradores', 'bia' => 'consumidores'] as $nome => $perfil) {
                $pessoa = ['id_usuarios' => $nome === 'ana' ? 101 : 102, 'id' => $nome, 'usuario' => $nome, 'nome' => $nome, 'email' => "$nome@example.invalid", 'id_usuarios_perfis' => $perfis[$perfil], 'senha' => $senha] + $modelo;
                $banco->prepare('INSERT INTO usuarios (' . implode(',', array_keys($pessoa)) . ') VALUES (' . rtrim(str_repeat('?,', count($pessoa)), ',') . ')')->execute(array_values($pessoa));
            }
            // SMTP simulado: o arquivo `smtp` liga (`ok`) ou faz falhar (`erro`); cada mensagem vira uma linha de `correio.log`.
            file_put_contents($workspace . '/preludio.php', <<<'PHP'
<?php
if (is_file(__DIR__ . '/distribuido')) $GLOBALS['_CONFIG']['modulo-distribuido']['installations']['loja'] = ['secret' => str_repeat('s', 40), 'url' => 'https://loja.example.invalid', 'modules' => ['pedidos']];
$modo = @file_get_contents(__DIR__ . '/smtp');
if ($modo !== false) {
    $GLOBALS['_GESTOR']['comunicacao-fila-disponivel'] = false; // envio direto: a trava da fila (GET_LOCK) só existe no MySQL
    $GLOBALS['_CONFIG']['email'] = ['ativo' => true, 'server' => ['host' => 'smtp.invalid', 'user' => 'x', 'pass' => 'x', 'port' => 465, 'secure' => true], 'sender' => ['from' => 'de@example.invalid']];
    $GLOBALS['_GESTOR']['comunicacao-mailer-factory'] = static fn() => new class($modo === 'erro') extends PHPMailer\PHPMailer\PHPMailer {
        public function __construct(private bool $falha) { parent::__construct(true); }
        public function send()
        {
            if ($this->falha) throw new PHPMailer\PHPMailer\Exception('recusado');
            return file_put_contents(__DIR__ . '/correio.log', json_encode([array_column($this->getToAddresses(), 0), $this->Subject, $this->Body], JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND) > 0;
        }
    };
}
PHP);
        });
    }

    private function smtp(string $modo = 'ok'): void
    {
        file_put_contents($this->app->workspace . '/smtp', $modo);
    }

    /** Redefine pela tela de verdade, com um link de recuperação já emitido. */
    private function redefinirSenha(string $usuario, string $senha): void
    {
        $link = bin2hex(random_bytes(16));
        $this->sql("INSERT INTO tokens (id_usuarios, id, pubID, expiration, data_criacao) VALUES (" . $this->conta($usuario)['id_usuarios'] . ", 'forgot-password', '" . hash_hmac('sha512', $link, 'somente-teste') . "', 4000000000, '2026-01-01 00:00:00')");
        $titular = $this->app->visitante('203.0.113.50');
        $tela = $titular->get('redefine-password/?id=' . $link);
        $resposta = $titular->post('redefine-password/', ['senha' => $senha, 'senha-2' => $senha] + $tela->campos('_gestor-form-redefine-password'));
        self::assertStringEndsWith('/redefine-password-confirmation/', $resposta->local, $resposta->status . $this->app->log('servidor'));
    }

    /** O login começado por uma instalação distribuída, já validado e guardado na sessão deste navegador. */
    private function pedidoDistribuido(): void
    {
        $dados = json_encode(['app_id' => 'loja', 'modulo' => 'pedidos', 'state' => str_repeat('a', 64), 'distribuido_url' => 'https://loja.example.invalid', 'expires_at' => time() + 900]);
        $this->sql("INSERT INTO sessoes_variaveis (id_sessoes, variavel, valor) SELECT id_sessoes, 'distributed-login', '$dados' FROM sessoes_variaveis ORDER BY rowid DESC LIMIT 1");
    }

    /** O último e-mail é o aviso esperado, foi para a titular e não leva segredo nem IP completo. */
    private function avisou(string $texto, array $segredos): void
    {
        $linhas = file($this->app->workspace . '/correio.log', FILE_IGNORE_NEW_LINES);
        [$para, $assunto, $corpo] = json_decode(end($linhas), true);
        self::assertSame([['ana@example.invalid'], 'Mudança na verificação em duas etapas da sua conta'], [$para, $assunto]);
        self::assertStringContainsString($texto, $corpo);
        foreach ([...$segredos, '203.0.113.7', 'signin'] as $proibido) self::assertStringNotContainsString($proibido, $corpo);
    }

    private function entrar(string $usuario, array $extras = []): CadastroHttpVisitante
    {
        $visitante = $this->app->visitante('203.0.113.7');
        $visitante->post('signin/', $extras + ['usuario' => $usuario, 'senha' => self::SENHA] + $visitante->get('signin/')->campos('_gestor-form-logar'));

        return $visitante;
    }

    private function responder(CadastroHttpVisitante $visitante, array $campos): CadastroHttpResposta
    {
        $tela = $visitante->get('signin-2fa/');

        return $visitante->post('signin-2fa/', $campos + ['_gestor-2fa' => '1', '_csrf_token' => $tela->csrf()] + $tela->campos('_gestor-form-2fa'));
    }

    private function acao(CadastroHttpVisitante $visitante, string $opcao, array $campos = []): CadastroHttpResposta
    {
        return $visitante->ajax(self::PERFIL, $opcao, $campos, $visitante->get(self::PERFIL)->csrf());
    }

    /** O desafio aberto pede a senha, depois o aplicativo, e só então abre a sessão plena. */
    private function pedeSenhaEAplicativo(CadastroHttpVisitante $visitante): void
    {
        $this->sql('UPDATE usuarios SET two_factor_ultimo_passo=NULL');
        $sessoes = $this->sessoes('ana');
        self::assertStringEndsWith('/signin-2fa/', $this->responder($visitante, ['codigo' => self::totp()])->local, 'o aplicativo sozinho não basta');
        self::assertStringContainsString('name="senha"', $visitante->get('signin-2fa/')->html);
        self::assertStringEndsWith('/signin-2fa/', $this->responder($visitante, ['senha' => self::SENHA])->local);
        self::assertSame($sessoes, $this->sessoes('ana'), 'nem a senha sozinha');
        $this->plena($visitante, $this->responder($visitante, ['codigo' => self::totp()]));
    }

    private function plena(CadastroHttpVisitante $visitante, CadastroHttpResposta $resposta): void
    {
        self::assertStringNotContainsString('signin', $resposta->local, $this->app->log('servidor'));
        $sessoes = $this->sessoes('ana');
        self::assertSame('password+2fa', end($sessoes)['metodo_login']);
        $this->ultima = end($sessoes)['pubID'];
        self::assertSame(200, $visitante->get('admin-environment/')->status);
    }

    private function plenaNova(): CadastroHttpVisitante
    {
        $this->fator('ana');
        $ana = $this->entrar('ana');
        $this->plena($ana, $this->responder($ana, ['codigo' => self::totp()]));
        $this->sql('UPDATE usuarios SET two_factor_ultimo_passo=NULL');

        return $ana;
    }

    private function fator(string $usuario): void
    {
        $this->sql("UPDATE usuarios SET two_factor_enabled=1, two_factor_type='app', two_factor_secret='" . self::SEGREDO . "', two_factor_recovery_codes='" . json_encode([usuario_recovery_code_hash(self::RECUPERACAO)]) . "' WHERE usuario='$usuario'");
    }

    private function conta(string $usuario): array
    {
        return $this->app->consultar('SELECT * FROM usuarios WHERE usuario=?', [$usuario])[0];
    }

    private function sessoes(string $usuario): array
    {
        return $this->app->consultar('SELECT t.pubID, t.metodo_login, t.expiration FROM usuarios_tokens t JOIN usuarios u ON u.id_usuarios=t.id_usuarios WHERE u.usuario=? ORDER BY t.id_usuarios_tokens', [$usuario]);
    }

    private function sql(string $sql): void
    {
        $pdo = new PDO('sqlite:' . $this->app->banco(), null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('PRAGMA busy_timeout = 5000');
        $pdo->exec($sql);
    }

    private static function segredoDaTela(string $html): string
    {
        self::assertSame(1, preg_match('/secret=([A-Z2-7]{16,})/', $html, $m), 'sem QR Code');
        self::assertStringContainsString('>' . $m[1] . '</code>', $html, 'chave digitável');

        return $m[1];
    }

    /** No HTML entregue: dica, nome acessível e texto preenchidos, sem marcador sobrando. */
    private static function botaoComDica(string $html, string $marca, string $dica, string $nome): void
    {
        self::assertSame(1, preg_match('~<button\b[^>]*' . preg_quote($marca, '~') . '[^>]*>[^<]*</button>~', $html, $m), $marca);
        self::assertStringContainsString('data-c2f-dica="' . $dica . '" aria-label="' . $nome . '">' . $nome . '<', html_entity_decode($m[0], ENT_QUOTES));
    }

    private static function codigosDaTela(string $html): array
    {
        preg_match_all('~<li[^>]*>([A-Z0-9]{4}-[A-Z0-9]{4})</li>~', $html, $m);

        return $m[1];
    }

    private static function totp(string $segredo = self::SEGREDO, int $mais = 0): string
    {
        return two_factor_hotp($segredo, intdiv(time(), 30) + $mais);
    }
}
