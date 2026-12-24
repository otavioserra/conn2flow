<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/Fixtures/CadastroHttpIsolado.php';
require_once dirname(__DIR__) . '/Fixtures/AutenticadorPasskey.php';
require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/2fa.php';

/** REQ-384 / BATCH-394: chaves de acesso por HTTP no roteador real, com um autenticador em software. */
final class PasskeysReq384IntegracaoTest extends TestCase
{
    private const SENHA = 'TitularReq384!';
    private const INSTALACAO = '0123456789abcdef0123456789abcdef';
    private const LIGADA = ['AUTH_METHOD_PASSKEY_ACTIVE' => 'true', 'INSTALACAO_ID' => self::INSTALACAO, 'ACESSOS_MAXIMO_LOGINS_SIMPLES' => '50', 'ACESSOS_MAXIMO_FALHAS_LOGINS' => '50'];
    private const PERFIL = 'perfil-usuario/';

    private ?CadastroHttpIsolado $app = null;
    private string $csrf = '';

    protected function setUp(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) self::markTestSkipped('pdo_sqlite necessário');
    }

    protected function tearDown(): void
    {
        $this->app?->encerrar();
        $this->app = null;
    }

    public function testCadastraListaEntraSemSenhaEAvisaSemExporACredencial(): void
    {
        $this->iniciar();
        $ana = $this->conectar('ana');
        $opcoes = $this->ajax($ana, 'passkey-cadastro-opcoes', ['senha' => self::SENHA])['opcoes'];
        self::assertSame([$this->app->host, 'required', 'required', 'none'],
            [$opcoes['rp']['id'], $opcoes['authenticatorSelection']['userVerification'], $opcoes['authenticatorSelection']['residentKey'], $opcoes['attestation']]);
        self::assertSame([], $opcoes['excludeCredentials']);
        self::assertStringNotContainsString('null', json_encode($opcoes), 'o navegador leria o nulo como texto');
        self::assertStringNotContainsString('ana@', base64_decode(strtr($opcoes['user']['id'], '-_', '+/')));

        $aparelho = new AutenticadorPasskey($this->app->host);
        $salvo = $this->ajax($ana, 'passkey-cadastro-salvar', ['credencial' => $aparelho->criar($opcoes), 'nome' => ' "><b>@[[passkeys-title]]@ ' . str_repeat('á', 80)]);
        self::assertSame('success', $salvo['status'], json_encode($salvo));
        self::assertStringContainsString('&quot;&gt;&lt;b&gt;&#64;[[passkeys-title]]@', $salvo['lista']);
        // Fora o nome digitado, nenhum marcador sobra.
        self::assertStringNotContainsString('@[[', str_replace('&#64;[[', '', $salvo['lista']));
        self::assertStringNotContainsString('#', preg_replace('/&#\d+;/', '', $salvo['lista']));
        $linha = $this->app->consultar('SELECT * FROM usuarios_passkeys')[0];
        self::assertSame([60, $this->app->host, self::INSTALACAO, null], [mb_strlen($linha['nome']), $linha['rp_id'], $linha['instalacao_id'], $linha['ultimo_uso_em']]);

        // O mesmo aparelho não é cadastrado duas vezes, nem se o navegador ignorar a lista de exclusão.
        $outra = $this->ajax($ana, 'passkey-cadastro-opcoes')['opcoes'];
        self::assertCount(1, $outra['excludeCredentials']);
        self::assertSame('PASSKEY_DUPLICADA', $this->ajax($ana, 'passkey-cadastro-salvar', ['credencial' => $aparelho->criar($outra)])['code']);

        $novo = $this->app->visitante('203.0.113.20');
        $entrada = $novo->get('signin/');
        self::assertStringContainsString('data-passkey-login-botao', $entrada->html);
        $pedido = $this->ajax($novo, 'passkey-login-opcoes', [], 'signin/', $entrada->csrf());
        self::assertSame([[], 'required', $this->app->host], [$pedido['opcoes']['allowCredentials'], $pedido['opcoes']['userVerification'], $pedido['opcoes']['rpId']]);
        self::assertStringNotContainsString('null', json_encode($pedido['opcoes']));
        $ok = $this->ajax($novo, 'passkey-login-verificar', ['credencial' => $aparelho->entrar($pedido['opcoes']), 'permanecer-logado' => '1'], 'signin/', $entrada->csrf());
        self::assertSame('success', $ok['status'], json_encode($ok) . $this->app->log('servidor'));

        // O endereço devolvido leva ao destino da conta, já conectada.
        $seguir = $novo->get((string)parse_url($ok['redirect'], PHP_URL_PATH));
        self::assertSame(302, $seguir->status);
        self::assertStringNotContainsString('signin', $seguir->local);
        $sessao = $this->app->consultar("SELECT metodo_login, expiration FROM usuarios_tokens ORDER BY id_usuarios_tokens DESC LIMIT 1")[0];
        self::assertSame('passkey', $sessao['metodo_login']);
        self::assertGreaterThan(time(), (int)$sessao['expiration'], 'permanecer conectado');
        $perfil = $novo->get(self::PERFIL)->html;
        self::assertStringContainsString('id="seg-passkeys"', $perfil);
        self::assertStringNotContainsString('ainda não usada', $perfil);
        self::assertStringContainsString('Chave de acesso', $perfil);

        $rastro = $this->app->log('autoridade-administrativa') . $this->app->log('servidor') . json_encode($this->app->consultar('SELECT * FROM historico'));
        self::assertStringContainsString('evento=passkey-added', $rastro);
        foreach ([$linha['credencial_hash'], rtrim(strtr(base64_encode($aparelho->id), '+/', '-_'), '=')] as $dado) self::assertStringNotContainsString($dado, $rastro);
    }

    public function testDesafioServeUmaVezNoFluxoENoPrazo(): void
    {
        $this->iniciar();
        [$ana, $aparelho] = $this->comChave('ana');

        // Repetido.
        [$quem, $csrf, $opcoes] = $this->pedirEntrada();
        $resposta = $aparelho->entrar($opcoes);
        self::assertSame('success', $this->verificar($quem, $csrf, $resposta)['status']);
        [$outro, $csrfOutro] = $this->pedirEntrada();
        self::assertSame('PASSKEY_RECUSADA', $this->verificar($outro, $csrfOutro, $resposta)['code'], 'resposta de outra sessão');

        // Vencido: não conta como tentativa.
        [$quem, $csrf, $opcoes] = $this->pedirEntrada();
        $falhas = $this->falhas();
        $this->sql("UPDATE sessoes_variaveis SET valor=replace(valor, '\"expira\":', '\"expira\":-') WHERE variavel='passkey_login'");
        self::assertSame('PASSKEY_RECUSADA', $this->verificar($quem, $csrf, $aparelho->entrar($opcoes))['code']);
        self::assertSame($falhas, $this->falhas());

        // Resposta recusada também gasta o desafio.
        [$quem, $csrf, $opcoes] = $this->pedirEntrada();
        self::assertSame('error', $this->verificar($quem, $csrf, $aparelho->entrar($opcoes, ['assinatura' => true]))['status']);
        self::assertSame('error', $this->verificar($quem, $csrf, $aparelho->entrar($opcoes))['status']);

        // Um fluxo não aceita o desafio do outro, nem com o tipo trocado.
        $cadastro = $this->ajax($ana, 'passkey-cadastro-opcoes', ['senha' => self::SENHA])['opcoes'];
        [$quem, $csrf] = $this->pedirEntrada();
        self::assertSame('error', $this->verificar($quem, $csrf, $aparelho->entrar(['challenge' => $cadastro['challenge'], 'rpId' => $this->app->host]))['status']);
        $novo = new AutenticadorPasskey($this->app->host);
        [, , $opcoes] = $this->pedirEntrada();
        self::assertSame('PASSKEY_RECUSADA', $this->ajax($ana, 'passkey-cadastro-salvar', ['credencial' => $novo->criar(['challenge' => $opcoes['challenge']] + $cadastro)])['code']);
        self::assertSame('PASSKEY_VENCIDA', $this->ajax($ana, 'passkey-cadastro-salvar', ['credencial' => $novo->criar($cadastro)])['code'], 'já gasto pela recusa');
        self::assertCount(1, $this->app->consultar('SELECT uid FROM usuarios_passkeys'));
    }

    public function testRespostaAdulteradaOuDeOutroLugarNaoEntraNemCadastra(): void
    {
        $this->iniciar();
        [$ana, $aparelho] = $this->comChave('ana');
        [, $doBeto] = $this->comChave('beto');
        $host = $this->app->host;
        $sessoes = $this->contarSessoes();

        $desvios = [
            'origem de outro site' => ['origem' => 'https://exemplo.invalid'],
            'origem sem HTTPS' => ['origem' => 'http://' . $host],
            'subdomínio' => ['origem' => 'https://a.' . $host],
            'outra porta' => ['origem' => 'https://' . $host . ':8443'],
            'iframe de outra origem' => ['crossOrigin' => true],
            'iframe com origem do topo' => ['crossOrigin' => true, 'topOrigin' => 'https://exemplo.invalid'],
            'RP ID de outro endereço' => ['rpId' => 'exemplo.invalid'],
            'desafio trocado' => ['desafio' => rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=')],
            'tipo trocado' => ['tipo' => 'webauthn.create'],
            'sem verificação da pessoa' => ['flags' => 0x01],
            'assinatura adulterada' => ['assinatura' => true],
            'dono trocado' => ['handle' => $doBeto->handle()],
            'dono ausente' => ['handle' => ''],
        ];
        $respostas = [];
        foreach ($desvios as $caso => $desvio) {
            [$quem, $csrf, $opcoes] = $this->pedirEntrada();
            $falhas = $this->falhas();
            $respostas[$caso] = $this->verificar($quem, $csrf, $aparelho->entrar($opcoes, $desvio));
            self::assertSame($falhas + 1, $this->falhas(), $caso . ': conta como tentativa');
        }
        // Chave que ninguém cadastrou.
        [$quem, $csrf, $opcoes] = $this->pedirEntrada();
        $respostas['desconhecida'] = $this->verificar($quem, $csrf, (new AutenticadorPasskey($host))->entrar($opcoes));
        // Lixo no lugar da resposta.
        foreach (['', '{}', '[1]', str_repeat('a', 40000)] as $lixo) {
            [$quem, $csrf] = $this->pedirEntrada();
            $respostas[] = $this->verificar($quem, $csrf, $lixo);
        }
        self::assertCount(1, array_unique(array_map('serialize', $respostas)), 'toda recusa tem a mesma resposta');
        self::assertSame('error', $respostas['desconhecida']['status']);
        self::assertSame($sessoes, $this->contarSessoes());

        foreach (['origem' => 'https://exemplo.invalid', 'rpId' => 'exemplo.invalid', 'flags' => 0x01, 'crossOrigin' => true, 'tipo' => 'webauthn.get'] as $chave => $valor) {
            $opcoes = $this->ajax($ana, 'passkey-cadastro-opcoes', ['senha' => self::SENHA])['opcoes'];
            self::assertSame('PASSKEY_RECUSADA', $this->ajax($ana, 'passkey-cadastro-salvar', ['credencial' => (new AutenticadorPasskey($host))->criar($opcoes, [$chave => $valor])])['code'], $chave);
        }
        self::assertCount(2, $this->app->consultar('SELECT uid FROM usuarios_passkeys'));

        // Outra instalação com o mesmo banco: a chave não vale lá.
        $this->app->env(['INSTALACAO_ID' => str_repeat('b', 32)]);
        [$quem, $csrf, $opcoes] = $this->pedirEntrada();
        self::assertSame('error', $this->verificar($quem, $csrf, $aparelho->entrar($opcoes))['status']);
        $this->app->env(['INSTALACAO_ID' => self::INSTALACAO]);
        [$quem, $csrf, $opcoes] = $this->pedirEntrada();
        self::assertSame('success', $this->verificar($quem, $csrf, $aparelho->entrar($opcoes))['status'], 'a chave boa continua valendo');
    }

    public function testContadorContaBloqueadaERevogacaoFechamAEntrada(): void
    {
        $this->iniciar();
        [$ana, $primeiro] = $this->comChave('ana', 'Notebook');
        $segundo = $this->cadastrar($ana, 'Celular');

        self::assertSame('success', $this->entrarCom($primeiro, ['contador' => 9])['status']);
        self::assertSame('error', $this->entrarCom($primeiro, ['contador' => 9])['status'], 'contador parado');
        self::assertSame('error', $this->entrarCom($primeiro, ['contador' => 3])['status'], 'contador para trás');
        self::assertSame('success', $this->entrarCom($primeiro, ['contador' => 10])['status']);

        // Perdeu o primeiro aparelho: o segundo entra e revoga o outro.
        $uid = $this->app->consultar("SELECT uid FROM usuarios_passkeys WHERE nome='Notebook'")[0]['uid'];
        $beto = $this->conectar('beto');
        self::assertSame('PASSKEY_INEXISTENTE', $this->ajax($beto, 'passkey-revogar', ['id' => $uid, 'senha' => self::SENHA])['code'], 'chave de outra conta');
        $ana = $this->conectar('ana');
        self::assertSame('REAUTH_REQUIRED', $this->ajax($ana, 'passkey-revogar', ['id' => $uid])['code']);
        self::assertSame('REAUTH_INVALID', $this->ajax($ana, 'passkey-revogar', ['id' => $uid, 'senha' => 'errada'])['code']);
        $revogou = $this->ajax($ana, 'passkey-revogar', ['id' => $uid, 'senha' => self::SENHA]);
        self::assertSame('success', $revogou['status'], json_encode($revogou));
        self::assertStringNotContainsString('Notebook', $revogou['lista']);
        self::assertStringContainsString('Celular', $revogou['lista']);
        self::assertStringContainsString('evento=passkey-revoked', $this->app->log('autoridade-administrativa'));
        self::assertSame('error', $this->entrarCom($primeiro, ['contador' => 20])['status']);
        self::assertSame('success', $this->entrarCom($segundo)['status']);
        self::assertCount(2, $this->app->consultar('SELECT uid FROM usuarios_passkeys'), 'a linha revogada fica');

        $this->sql("UPDATE usuarios SET status='I' WHERE usuario='ana'");
        self::assertSame('error', $this->entrarCom($segundo)['status'], 'conta inativa');
        $this->sql("UPDATE usuarios SET status='A', id_usuarios_pai=(SELECT id_usuarios FROM usuarios WHERE usuario='beto') WHERE usuario='ana'");
        $this->sql("UPDATE usuarios SET status='I' WHERE usuario='beto'");
        self::assertSame('error', $this->entrarCom($segundo)['status'], 'titular da equipe inativo');
        $this->sql("UPDATE usuarios SET id_usuarios_pai=NULL WHERE usuario='ana'");
        self::assertSame('success', $this->entrarCom($segundo)['status']);
    }

    public function testUltimoMetodoNaoERevogado(): void
    {
        $this->iniciar();
        [$ana] = $this->comChave('ana', 'Notebook');
        $this->cadastrar($ana, 'Celular');
        [$notebook, $celular] = array_column($this->app->consultar('SELECT uid FROM usuarios_passkeys ORDER BY id_usuarios_passkeys'), 'uid');

        // A instalação deixou de aceitar senha e código: só as chaves entram.
        $this->app->env(['AUTH_METHOD_PASSWORD_ACTIVE' => 'false']);
        self::assertSame('success', $this->ajax($ana, 'passkey-revogar', ['id' => $notebook, 'senha' => self::SENHA])['status'], 'sobra outra chave');
        self::assertSame('PASSKEY_ULTIMO_METODO', $this->ajax($ana, 'passkey-revogar', ['id' => $celular])['code']);
        $this->app->env(['AUTH_METHOD_PASSWORD_ACTIVE' => 'true']);
        self::assertSame('success', $this->ajax($ana, 'passkey-revogar', ['id' => $celular])['status'], 'sobra a senha');
    }

    /** REQ-437: a chave aparece no resumo de segurança e continua sem contar como única entrada da conta. */
    public function testResumoListaAChaveUtilizavelSemContarNaUltimaEntrada(): void
    {
        $this->iniciar();
        $ana = $this->conectar('ana');
        self::assertSame([true, false], $this->resumo($ana), 'ligada, conta sem chave');
        $this->cadastrar($ana, 'Notebook');
        self::assertSame([true, true], $this->resumo($ana));
        $this->sql("UPDATE usuarios_passkeys SET criado_em=1798113600");
        self::assertStringContainsString(date('d/m/Y H\\hi', 1798113600), $ana->get(self::PERFIL)->html, 'data da lista');

        // Conta só com um login social e a chave: desvincular segue recusado.
        $this->app->env(['AUTH_METHOD_GOOGLE_ACTIVE' => 'true', 'AUTH_METHOD_GOOGLE_TESTED' => 'true', 'AUTH_METHOD_PASSWORD_ACTIVE' => 'false']);
        $this->sql("INSERT INTO usuarios_provedores (usuario_id, provider_name, provider_uid) SELECT id_usuarios, 'google', 'g1' FROM usuarios WHERE usuario='ana'");
        self::assertSame([true, true], $this->resumo($ana));
        $recusa = $this->ajax($ana, 'seguranca-social-desvincular', ['provider' => 'google', 'reautenticacao_senha' => self::SENHA]);
        self::assertSame('ULTIMO_MEIO', $recusa['code'] ?? null, json_encode($recusa));
        self::assertCount(1, $this->app->consultar('SELECT provider_name FROM usuarios_provedores'));

        // Chave de um endereço que saiu da instalação não entra mais; revogada ou com o recurso desligado, também não.
        $this->sql("UPDATE usuarios_passkeys SET rp_id='saiu.invalid'");
        self::assertSame([true, false], $this->resumo($ana));
        $this->sql("UPDATE usuarios_passkeys SET rp_id='" . $this->app->host . "', revogado_em=1");
        self::assertSame([true, false], $this->resumo($ana));
        $this->sql('UPDATE usuarios_passkeys SET revogado_em=NULL');
        $this->app->env(['AUTH_METHOD_PASSKEY_ACTIVE' => 'false']);
        self::assertSame([false, false], $this->resumo($ana));
    }

    /** @return array{0:bool,1:bool} A chave aparece entre as entradas da instalação e da conta? */
    private function resumo(CadastroHttpVisitante $quem): array
    {
        $html = $quem->get(self::PERFIL)->html;
        $linhas = [];
        foreach (['Meios de entrada da instalação', 'Cadastrados na sua conta'] as $rotulo) {
            self::assertSame(1, preg_match('~<dt[^>]*>' . $rotulo . '</dt>.*?<span>(.*?)</span>~s', $html, $m), $rotulo);
            $linhas[] = str_contains($m[1], 'Chave de acesso');
        }

        return $linhas;
    }

    public function testTetoDeVinteChavesAtivasNasOpcoesENoSalvar(): void
    {
        $this->iniciar();
        [$ana] = $this->comChave('ana');
        $this->comChave('beto');
        $copiar = fn(int $de, int $ate) => array_map(fn(int $n) => $this->sql("INSERT INTO usuarios_passkeys (uid, id_usuarios, instalacao_id, rp_id, credencial_hash, registro, nome, contador, criado_em)
            SELECT printf('%032d', $n), id_usuarios, instalacao_id, rp_id, printf('%064d', $n), registro, 'Copia $n', 0, criado_em FROM usuarios_passkeys WHERE nome='Chave' ORDER BY id_usuarios_passkeys LIMIT 1"), range($de, $ate));

        $copiar(2, 19);
        $opcoes = $this->ajax($ana, 'passkey-cadastro-opcoes')['opcoes'];
        // A vigésima chega por outra janela enquanto o navegador pede o toque.
        $copiar(20, 20);
        $aparelho = new AutenticadorPasskey($this->app->host);
        $recusa = $this->ajax($ana, 'passkey-cadastro-salvar', ['credencial' => $aparelho->criar($opcoes)]);
        self::assertSame('PASSKEY_LIMITE', $recusa['code'] ?? null, json_encode($recusa));
        self::assertStringContainsString('já tem 20 chaves', $recusa['message']);
        self::assertSame($recusa, $this->ajax($ana, 'passkey-cadastro-opcoes'));
        self::assertCount(21, $this->app->consultar('SELECT uid FROM usuarios_passkeys'));
        $this->cadastrar($this->conectar('beto'), 'Outra conta segue');

        self::assertSame('success', $this->ajax($ana, 'passkey-revogar', ['id' => sprintf('%032d', 5)])['status']);
        $this->cadastrar($ana, 'No lugar da revogada');
    }

    public function testTrocarASenhaAvisaQueAsChavesContinuam(): void
    {
        $this->iniciar();
        $aviso = 'As chaves de acesso desta conta continuam valendo.';
        [$ana, $aparelho] = $this->comChave('ana');
        $beto = $this->conectar('beto');
        $this->ajax($beto, 'passkey-cadastro-opcoes', ['senha' => self::SENHA]);

        // No Perfil, com a confirmação de senha recente.
        $perfil = function (CadastroHttpVisitante $quem, string $senha): string {
            $tela = $quem->get(self::PERFIL . '?mudar-senha=sim');
            self::assertStringContainsString('name="mudar-senha-banco"', $tela->html);
            $quem->post(self::PERFIL, ['senha' => $senha, 'senha-2' => $senha, '_csrf_token' => $tela->csrf()] + $tela->campos('perfil-usuario'));

            return $quem->get(self::PERFIL)->html;
        };
        $hash = fn(string $usuario) => $this->app->consultar('SELECT senha FROM usuarios WHERE usuario=?', [$usuario])[0]['senha'];
        $html = $perfil($ana, 'NovaReq384Ana!');
        self::assertTrue(password_verify('NovaReq384Ana!', $hash('ana')));
        self::assertStringContainsString('Senha alterada. ' . $aviso, $html);
        self::assertStringNotContainsString($aviso, $perfil($beto, 'NovaReq384Beto!'), 'conta sem chave');
        self::assertTrue(password_verify('NovaReq384Beto!', $hash('beto')));

        // Na recuperação, sem conta conectada.
        $redefinir = function (string $usuario, string $senha) use ($hash): string {
            $link = bin2hex(random_bytes(16));
            $this->sql("INSERT INTO tokens (id_usuarios, id, pubID, expiration, data_criacao) SELECT id_usuarios, 'forgot-password', '" . hash_hmac('sha512', $link, 'somente-teste') . "', 4000000000, '2026-01-01 00:00:00' FROM usuarios WHERE usuario='$usuario'");
            $quem = $this->app->visitante('203.0.113.60');
            $quem->post('redefine-password/', ['senha' => $senha, 'senha-2' => $senha] + $quem->get('redefine-password/?id=' . $link)->campos('_gestor-form-redefine-password'));
            self::assertTrue(password_verify($senha, $hash($usuario)));

            return $quem->get('redefine-password-confirmation/')->html;
        };
        self::assertStringContainsString($aviso, $redefinir('ana', 'OutraReq384Ana!'));
        self::assertStringNotContainsString($aviso, $redefinir('beto', 'OutraReq384Beto!'));
        self::assertSame('success', $this->entrarCom($aparelho)['status'], 'a chave continua valendo mesmo');
        $this->app->env(['AUTH_METHOD_PASSKEY_ACTIVE' => 'false']);
        $desligada = $redefinir('ana', 'TerceiraReq384!');
        self::assertStringContainsString('Agora você pode acessar', $desligada);
        self::assertStringNotContainsString($aviso, $desligada);
    }

    public function testCadastroExigeSenhaRecenteEFicaPresoAoLogin(): void
    {
        $this->iniciar();
        $ana = $this->conectar('ana');
        self::assertSame('REAUTH_REQUIRED', $this->ajax($ana, 'passkey-cadastro-opcoes')['code']);
        $opcoes = $this->ajax($ana, 'passkey-cadastro-opcoes', ['senha' => self::SENHA])['opcoes'];
        $aparelho = new AutenticadorPasskey($this->app->host);
        $credencial = $aparelho->criar($opcoes);

        // A confirmação venceu enquanto o navegador pedia o toque: o desafio não se perde.
        $this->sql("DELETE FROM sessoes_variaveis WHERE variavel LIKE '%autorizacao%'");
        self::assertSame('REAUTH_REQUIRED', $this->ajax($ana, 'passkey-cadastro-salvar', ['credencial' => $credencial])['code']);

        // Outra conta no mesmo navegador não recebe a chave pedida pela primeira.
        $ana->post('signin/', ['usuario' => 'beto', 'senha' => self::SENHA, '_csrf_token' => $ana->get(self::PERFIL)->csrf()] + $ana->get('signin/')->campos('_gestor-form-logar'));
        self::assertSame('PASSKEY_VENCIDA', $this->ajax($ana, 'passkey-cadastro-salvar', ['credencial' => $credencial, 'senha' => self::SENHA])['code']);
        self::assertSame([], $this->app->consultar('SELECT uid FROM usuarios_passkeys'));

        self::assertSame(405, $ana->ajax(self::PERFIL, 'passkey-cadastro-opcoes', ['senha' => self::SENHA], $ana->get(self::PERFIL)->csrf(), 'GET')->status);
        self::assertSame(403, $ana->ajax(self::PERFIL, 'passkey-cadastro-opcoes', ['senha' => self::SENHA], 'x')->status);
    }

    public function testDesligadaOuSemPreRequisitoSomeSemMexerNaSenha(): void
    {
        $this->iniciar();
        [$ana, $aparelho] = $this->comChave('ana');
        [$quem, $csrf, $opcoes] = $this->pedirEntrada();
        $resposta = $aparelho->entrar($opcoes);

        $faltas = [
            'desligada' => [['AUTH_METHOD_PASSKEY_ACTIVE' => 'false'], 404],
            'valor desconhecido' => [['AUTH_METHOD_PASSKEY_ACTIVE' => '1'], 404],
            'sem identificador' => [['INSTALACAO_ID' => null], 403],
        ];
        foreach ($faltas as $caso => [$env, $http]) {
            $this->app->env($env);
            $this->conferirAusente($ana, $caso, $http, $quem, $csrf, $resposta);
            $this->app->env(self::LIGADA);
        }
        // Arquivos novos antes da migração.
        $this->sql('ALTER TABLE usuarios_passkeys RENAME TO guardada');
        $this->conferirAusente($ana, 'sem a tabela', 403, $quem, $csrf, $resposta);
        $this->sql('ALTER TABLE guardada RENAME TO usuarios_passkeys');

        touch($this->app->workspace . '/iframe');
        self::assertStringNotContainsString('data-passkey-login', $this->app->visitante('203.0.113.41')->get('signin/')->html, 'iframe distribuído');
        foreach (['passkey-login-opcoes', 'passkey-login-verificar'] as $opcao) {
            self::assertSame(403, $quem->ajax('signin/', $opcao, ['credencial' => $resposta], $csrf)->status, 'iframe distribuído: ' . $opcao);
        }
        unlink($this->app->workspace . '/iframe');

        self::assertCount(1, $this->app->consultar('SELECT uid FROM usuarios_passkeys WHERE revogado_em IS NULL'), 'nada é apagado');
        self::assertSame('success', $this->verificar($quem, $csrf, $resposta)['status'], 'religada, volta a entrar');
    }

    public function testSegundoFatorDaContaComumJaVemComAChave(): void
    {
        $this->iniciar();
        [, $aparelho] = $this->comChave('ana');
        $this->sql("UPDATE usuarios SET two_factor_enabled=1, two_factor_type='app', two_factor_secret='JBSWY3DPEHPK3PXP' WHERE usuario='ana'");
        $this->app->env(['AUTH_2FA_REQUIRED' => 'true']);
        // Veio de uma página fechada: volta para ela depois de entrar.
        $quem = $this->app->visitante('203.0.113.50');
        self::assertStringContainsString('signin', $quem->get(self::PERFIL)->local);
        $csrf = $quem->get('signin/')->csrf();
        $opcoes = $this->ajax($quem, 'passkey-login-opcoes', [], 'signin/', $csrf)['opcoes'];
        self::assertSame('success', $this->verificar($quem, $csrf, $aparelho->entrar($opcoes))['status']);
        self::assertStringContainsString('/' . self::PERFIL, $quem->get('signin-2fa/')->local);
        self::assertSame(200, $quem->get(self::PERFIL)->status);
    }

    public function testExcluirAContaApagaSoAsChavesDela(): void
    {
        $this->iniciar();
        [$ana, $aparelho] = $this->comChave('ana');
        $this->comChave('beto', 'Do Beto');
        // Autoatestado que alguns aparelhos mandam mesmo com `none`.
        $opcoes = $this->ajax($ana, 'passkey-cadastro-opcoes')['opcoes'];
        self::assertSame('success', $this->ajax($ana, 'passkey-cadastro-salvar', ['credencial' => (new AutenticadorPasskey($this->app->host))->criar($opcoes, ['packed' => true])])['status']);
        self::assertSame(['Chave', 'Do Beto', 'Meu aparelho'], array_column($this->app->consultar('SELECT nome FROM usuarios_passkeys ORDER BY nome'), 'nome'));

        self::assertSame('success', $this->ajax($ana, 'excluir-conta', ['senha' => self::SENHA])['status']);
        self::assertSame(['Do Beto'], array_column($this->app->consultar('SELECT nome FROM usuarios_passkeys'), 'nome'));
        self::assertSame('error', $this->entrarCom($aparelho)['status']);
    }

    public function testAdministradorAlcancadoAindaProvaSenhaEAplicativo(): void
    {
        $this->iniciar();
        [$anterior, $aparelho] = $this->comChave('admin');
        $this->sql("UPDATE usuarios SET two_factor_enabled=1, two_factor_type='app', two_factor_secret='JBSWY3DPEHPK3PXP' WHERE usuario='admin'");
        $this->app->env(['AUTH_2FA_ADMIN_REQUIRED' => 'true']);
        $sessoes = $this->contarSessoes();

        [$quem, $csrf, $opcoes] = $this->pedirEntrada();
        self::assertSame('success', $this->verificar($quem, $csrf, $aparelho->entrar($opcoes))['status']);
        self::assertSame($sessoes, $this->contarSessoes(), 'nenhuma sessão antes da senha e do aplicativo');
        $desafio = $quem->get('signin-2fa/');
        self::assertSame(200, $desafio->status);
        self::assertStringContainsString('name="senha"', $desafio->html);
        self::assertStringContainsString('signin', $quem->get('dashboard/')->local);
        $responder = static function (array $campos) use ($quem): CadastroHttpResposta {
            $tela = $quem->get('signin-2fa/');

            return $quem->post('signin-2fa/', $campos + ['_gestor-2fa' => '1', '_csrf_token' => $tela->csrf()] + $tela->campos('_gestor-form-2fa'));
        };
        $codigo = static fn() => two_factor_hotp('JBSWY3DPEHPK3PXP', intdiv(time(), 30));
        self::assertStringEndsWith('/signin-2fa/', $responder(['codigo' => $codigo()])->local, 'o aplicativo não substitui a senha');
        self::assertStringEndsWith('/signin-2fa/', $responder(['senha' => self::SENHA])->local);
        self::assertStringEndsWith('/signin-2fa/', $responder(['codigo' => '000000x'])->local);
        self::assertSame($sessoes, $this->contarSessoes(), 'chave e senha, sem o aplicativo, não abrem sessão');
        self::assertStringContainsString('signin', $quem->get('dashboard/')->local);
        self::assertSame('SEGUNDO_FATOR_PENDENTE', $this->ajax($anterior, 'passkey-cadastro-opcoes', ['senha' => self::SENHA])['code'] ?? null, 'sessão limitada não cadastra chave');

        self::assertStringNotContainsString('signin', $responder(['codigo' => $codigo()])->local, $this->app->log('servidor'));
        self::assertSame($sessoes + 1, $this->contarSessoes());
        self::assertSame('password+2fa', $this->app->consultar('SELECT metodo_login FROM usuarios_tokens ORDER BY id_usuarios_tokens DESC LIMIT 1')[0]['metodo_login']);
        self::assertSame(200, $quem->get('admin-environment/')->status);
    }

    public function testEntradaTrocaASessaoDoNavegadorEObedeceAoBloqueioPorIp(): void
    {
        $this->iniciar();
        [, $aparelho] = $this->comChave('ana');
        $beto = $this->conectar('beto');
        $id = static fn(string $usuario) => "SELECT COUNT(*) AS n FROM usuarios_tokens WHERE id_usuarios=(SELECT id_usuarios FROM usuarios WHERE usuario='$usuario')";
        $csrf = $beto->get(self::PERFIL)->csrf();
        $opcoes = $this->ajax($beto, 'passkey-login-opcoes', [], 'signin/', $csrf)['opcoes'];
        self::assertSame('success', $this->verificar($beto, $csrf, $aparelho->entrar($opcoes))['status']);
        self::assertSame(0, (int)$this->app->consultar($id('beto'))[0]['n'], 'a sessão anterior termina');

        self::assertSame(403, $beto->ajax('signin/', 'passkey-login-opcoes', [], 'errado')->status);
        self::assertSame(405, $beto->ajax('signin/', 'passkey-login-opcoes', [], '', 'GET')->status);

        $this->app->env(['ACESSOS_MAXIMO_FALHAS_LOGINS' => '2', 'ACESSOS_MAXIMO_LOGINS_SIMPLES' => '1']);
        for ($i = 0; $i < 6; $i++) {
            [$quem, $csrf, $opcoes] = $this->pedirEntrada('203.0.113.77', false);
            if ($opcoes === []) break;
            $this->verificar($quem, $csrf, $aparelho->entrar($opcoes, ['assinatura' => true]));
        }
        self::assertSame([], $opcoes, 'IP bloqueado não recebe opções');
        self::assertStringNotContainsString('data-passkey-login-botao', $quem->get('signin/')->html);
        self::assertNotSame([], $this->pedirEntrada('203.0.113.78')[2], 'outro IP segue');
    }

    // ===== Apoio

    private function iniciar(): void
    {
        $this->app = CadastroHttpIsolado::iniciar(self::LIGADA, static function (PDO $banco, string $workspace): void {
            // Com o arquivo `iframe`, o pedido chega como o do iframe distribuído.
            file_put_contents($workspace . '/preludio.php', '<?php if (is_file(__DIR__ . "/iframe")) $_GESTOR["distributed-frame"] = ["tipo" => "login"];');
            $hash = password_hash(self::SENHA, PASSWORD_DEFAULT);
            $banco->prepare("UPDATE usuarios SET senha=? WHERE usuario='admin'")->execute([$hash]);
            foreach (['ana', 'beto'] as $usuario) {
                $banco->prepare("INSERT INTO usuarios (id_usuarios_perfis, nome, id, usuario, email, senha, status, versao, data_criacao, data_modificacao)
                    SELECT MIN(id_usuarios_perfis), ?, ?, ?, ?, ?, 'A', 1, '2026-01-01 00:00:00', '2026-01-01 00:00:00' FROM usuarios_perfis WHERE id='consumidores'")
                    ->execute([$usuario, $usuario, $usuario, $usuario . '@example.invalid', $hash]);
            }
            CadastroHttpIsolado::recursosPendentes($banco, 'perfil-usuario');
            foreach (['pt-br', 'en'] as $idioma) {
                $banco->prepare("UPDATE componentes SET html=? WHERE id='perfil-usuario-seguranca' AND language=?")->execute([
                    file_get_contents(CONN2FLOW_GESTOR_ROOT . "/modulos/perfil-usuario/resources/$idioma/components/perfil-usuario-seguranca/perfil-usuario-seguranca.html"), $idioma]);
            }
        });
    }

    private function conectar(string $usuario): CadastroHttpVisitante
    {
        static $ip = 0;
        $visitante = $this->app->visitante('203.0.113.' . (100 + $ip++ % 100));
        $visitante->post('signin/', ['usuario' => $usuario, 'senha' => self::SENHA] + $visitante->get('signin/')->campos('_gestor-form-logar'));
        self::assertSame(200, $visitante->get(self::PERFIL)->status, 'entrada por senha: ' . $this->app->log('servidor'));

        return $visitante;
    }

    private function ajax(CadastroHttpVisitante $quem, string $opcao, array $campos = [], string $rota = self::PERFIL, ?string $csrf = null): array
    {
        $resposta = $quem->ajax($rota, $opcao, $campos, $csrf ?? $quem->get(self::PERFIL)->csrf());
        self::assertStringContainsString('application/json', $resposta->cabecalho('Content-Type'), $resposta->status . $resposta->html . $this->app->log('servidor'));

        return $resposta->json();
    }

    /** @return array{0:CadastroHttpVisitante,1:AutenticadorPasskey} */
    private function comChave(string $usuario, string $nome = 'Chave'): array
    {
        $quem = $this->conectar($usuario);

        return [$quem, $this->cadastrar($quem, $nome)];
    }

    private function cadastrar(CadastroHttpVisitante $quem, string $nome): AutenticadorPasskey
    {
        $aparelho = new AutenticadorPasskey($this->app->host);
        $opcoes = $this->ajax($quem, 'passkey-cadastro-opcoes', ['senha' => self::SENHA]);
        self::assertSame('success', $opcoes['status'], json_encode($opcoes));
        $salvo = $this->ajax($quem, 'passkey-cadastro-salvar', ['credencial' => $aparelho->criar($opcoes['opcoes']), 'nome' => $nome]);
        self::assertSame('success', $salvo['status'], json_encode($salvo));

        return $aparelho;
    }

    /** @return array{0:CadastroHttpVisitante,1:string,2:array} Visitante sem login, CSRF e opções. */
    private function pedirEntrada(string $ip = '203.0.113.30', bool $exigir = true): array
    {
        $quem = $this->app->visitante($ip);
        $csrf = $quem->get('signin/')->csrf();
        $json = $this->ajax($quem, 'passkey-login-opcoes', [], 'signin/', $csrf);
        if ($exigir) self::assertSame('success', $json['status'], json_encode($json));

        return [$quem, $csrf, $json['opcoes'] ?? []];
    }

    private function verificar(CadastroHttpVisitante $quem, string $csrf, string $credencial): array
    {
        return $this->ajax($quem, 'passkey-login-verificar', ['credencial' => $credencial], 'signin/', $csrf);
    }

    private function entrarCom(AutenticadorPasskey $aparelho, array $desvios = []): array
    {
        [$quem, $csrf, $opcoes] = $this->pedirEntrada();

        return $this->verificar($quem, $csrf, $aparelho->entrar($opcoes, $desvios));
    }

    private function conferirAusente(CadastroHttpVisitante $ana, string $caso, int $http, CadastroHttpVisitante $quem, string $csrf, string $resposta): void
    {
        $entrada = $this->app->visitante('203.0.113.40')->get('signin/')->html;
        self::assertStringNotContainsString('data-passkey-login', $entrada, $caso);
        self::assertStringContainsString('name="senha"', $entrada, $caso);
        $perfil = $ana->get(self::PERFIL);
        self::assertStringNotContainsString('id="seg-passkeys"', $perfil->html, $caso);
        self::assertStringNotContainsString('#bloco-passkeys#', $perfil->html, $caso);
        foreach (['passkey-cadastro-opcoes', 'passkey-cadastro-salvar', 'passkey-revogar'] as $opcao) {
            self::assertSame($http, $ana->ajax(self::PERFIL, $opcao, ['senha' => self::SENHA], $perfil->csrf())->status, "$caso: $opcao");
        }
        foreach (['passkey-login-opcoes', 'passkey-login-verificar'] as $opcao) {
            self::assertSame($http, $quem->ajax('signin/', $opcao, ['credencial' => $resposta], $csrf)->status, "$caso: $opcao");
        }
        $this->conectar('beto');
    }

    private function falhas(): int
    {
        return (int)$this->app->consultar("SELECT COALESCE(SUM(quantidade),0) AS n FROM acessos WHERE tipo='login'")[0]['n'];
    }

    private function contarSessoes(): int
    {
        return (int)$this->app->consultar('SELECT COUNT(*) AS n FROM usuarios_tokens')[0]['n'];
    }

    /** Prepara no banco a situação que a tela não produz sozinha. */
    private function sql(string $sql): void
    {
        $pdo = new PDO('sqlite:' . $this->app->banco(), null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('PRAGMA busy_timeout = 5000');
        $pdo->exec($sql);
    }
}
