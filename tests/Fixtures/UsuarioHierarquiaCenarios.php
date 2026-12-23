<?php
/**
 * REQ-297 — cenários da hierarquia de usuários. Cada `test*` roda num processo à parte, disparado
 * por UsuarioHierarquiaReq297Test: uso `php UsuarioHierarquiaCenarios.php <nome>`, saída 0 = aprovado.
 */

require dirname(__DIR__, 2) . '/vendor/autoload.php';
require __DIR__ . '/UsuarioHierarquiaHarness.php';

final class UsuarioHierarquiaCenarios extends PHPUnit\Framework\Assert
{
    private const TITULAR = 10;
    private const OUTRO_TITULAR = 20;
    private const SENHA = 'senha-bem-longa-1';
    private const PERFIL_EQUIPE = 100;
    private const PERFIL_OUTRA_EQUIPE = 200;

    public function preparar(): void
    {
        $this->sql("INSERT INTO usuarios_perfis (id_usuarios_perfis, id, language, max_sub_users, sub_users_active, id_usuarios_dono, status) VALUES
            (1, 'sem-equipe', 'pt-br', 0, 0, NULL, 'A'), (2, 'clinica', 'pt-br', 2, 1, NULL, 'A'), (3, 'ilimitado', 'pt-br', -1, 1, NULL, 'A'),
            (" . self::PERFIL_EQUIPE . ", 'equipe-10-recepcao', 'pt-br', 0, 0, " . self::TITULAR . ", 'A'),
            (" . self::PERFIL_OUTRA_EQUIPE . ", 'equipe-20-recepcao', 'pt-br', 0, 0, " . self::OUTRO_TITULAR . ", 'A')");
        $this->sql("INSERT INTO usuarios (id_usuarios, id_usuarios_perfis, nome, id, usuario, email, status) VALUES
            (" . self::TITULAR . ", 2, 'Clínica', 'clinica', 'clinica', 'clinica@teste.local', 'A'),
            (" . self::OUTRO_TITULAR . ", 3, 'Outra', 'outra', 'outra', 'outra@teste.local', 'A'),
            (30, 1, 'Solo', 'solo', 'solo', 'solo@teste.local', 'A')");
        $this->sql("INSERT INTO modulos (id, nome, modulo_grupo_id, language, status) VALUES
            ('agenda', 'Agenda', 'g', 'pt-br', 'A'), ('pacientes', 'Pacientes', 'g', 'pt-br', 'A'), ('financeiro', 'Financeiro', 'g', 'pt-br', 'A'),
            ('equipe', 'Equipe', 'g', 'pt-br', 'A'), ('perfil-usuario', 'Perfil', 'g', 'pt-br', 'A')");
        $this->sql("INSERT INTO modulos_operacoes (id, nome, modulo_id, language, status) VALUES
            ('agenda-exportar', 'Exportar', 'agenda', 'pt-br', 'A'), ('financeiro-baixar', 'Baixar', 'financeiro', 'pt-br', 'A')");
        $this->sql("INSERT INTO usuarios_perfis_modulos (perfil, modulo) VALUES
            ('clinica', 'agenda'), ('clinica', 'pacientes'), ('clinica', 'equipe'), ('clinica', 'perfil-usuario'),
            ('equipe-10-recepcao', 'agenda'), ('equipe-10-recepcao', 'perfil-usuario')");
        $this->sql("INSERT INTO usuarios_perfis_modulos_operacoes (perfil, operacao) VALUES ('clinica', 'agenda-exportar')");
        $GLOBALS['_GESTOR']['linguagem-codigo'] = 'pt-br';
    }

    private function sql(string $sql): void
    {
        $GLOBALS['pdo']->exec($sql);
    }

    private function valor(string $sql)
    {
        return $GLOBALS['pdo']->query($sql)->fetch(PDO::FETCH_NUM)[0] ?? null;
    }

    private function criar(string $email = 'membro@teste.local', int $titular = self::TITULAR, int $perfil = self::PERFIL_EQUIPE): array
    {
        return usuario_equipe_membro_criar($titular, ['nome' => 'Ana Maria Souza', 'email' => $email, 'senha' => self::SENHA, 'id_perfil' => $perfil]);
    }

    private function filho(int $id, string $status = 'A', int $pai = self::TITULAR, int $perfil = self::PERFIL_EQUIPE): int
    {
        $this->sql("INSERT INTO usuarios (id_usuarios, id_usuarios_pai, id_usuarios_perfis, nome, id, usuario, email, status)
            VALUES ({$id}, {$pai}, {$perfil}, 'Filho {$id}', 'filho-{$id}', 'f{$id}', 'f{$id}@teste.local', '{$status}')");
        return $id;
    }

    /** Executa o filtro de permissão como as leituras reais do sistema. */
    private function modulosEfetivos(int $id_usuario, string $perfil): array
    {
        $sql = "SELECT modulo FROM usuarios_perfis_modulos WHERE perfil='{$perfil}'" . usuario_equipe_permissao_sql($id_usuario);
        return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_COLUMN);
    }

    /** REQ-406/V9: titular com módulos e operações administrativos, e perfil de equipe antigo que já os guarda. */
    private function prepararSensiveis(): void
    {
        $this->sql("INSERT INTO modulos (id, nome, modulo_grupo_id, language, status) VALUES
            ('usuarios', 'Usuários', 'g', 'pt-br', 'A'), ('admin-environment', 'Ambiente', 'g', 'pt-br', 'A'), ('admin-paginas', 'Páginas', 'g', 'pt-br', 'A'), ('host-manager', 'Hosts', 'g', 'pt-br', 'A')");
        $this->sql("INSERT INTO modulos_operacoes (id, nome, modulo_id, language, status) VALUES
            ('usuarios-exportar', 'Exportar', 'usuarios', 'pt-br', 'A'), ('gerenciar-segredos-ambiente', 'Segredos', 'agenda', 'pt-br', 'A'), (NULL, 'Sem id', 'usuarios', 'pt-br', 'A')");
        foreach (['clinica', 'equipe-10-recepcao'] as $perfil) {
            $this->sql("INSERT INTO usuarios_perfis_modulos (perfil, modulo) VALUES ('{$perfil}', 'usuarios'), ('{$perfil}', 'admin-environment'), ('{$perfil}', 'admin-paginas'), ('{$perfil}', 'host-manager')");
            $this->sql("INSERT INTO usuarios_perfis_modulos_operacoes (perfil, operacao) VALUES ('{$perfil}', 'usuarios-exportar'), ('{$perfil}', 'gerenciar-segredos-ambiente')");
        }
        $this->sql("INSERT INTO usuarios_perfis_modulos_operacoes (perfil, operacao) VALUES ('equipe-10-recepcao', 'agenda-exportar')");
    }

    private function operacoesEfetivas(int $id_usuario, string $perfil): array
    {
        return $GLOBALS['pdo']->query("SELECT operacao FROM usuarios_perfis_modulos_operacoes WHERE perfil='{$perfil}'" . usuario_equipe_permissao_sql($id_usuario, 'operacao'))->fetchAll(PDO::FETCH_COLUMN);
    }

    public function testTitularNaoVeNemConcedeItemSensivelAEquipe(): void
    {
        $this->prepararSensiveis();
        $disponiveis = usuario_equipe_permissoes_disponiveis(self::TITULAR);
        $this->assertEqualsCanonicalizing(['agenda', 'pacientes', 'admin-paginas', 'host-manager'], array_keys($disponiveis['modulos']));
        $this->assertSame(['agenda-exportar'], array_keys($disponiveis['operacoes']));

        $antes = $this->valor("SELECT COUNT(*) FROM usuarios_perfis_modulos");
        foreach ([[['agenda', 'usuarios'], []], [['agenda', 'admin-environment'], []], [['agenda'], ['gerenciar-segredos-ambiente']], [['agenda'], ['usuarios-exportar']]] as [$modulos, $operacoes]) {
            foreach ([0, self::PERFIL_EQUIPE] as $id_perfil) {
                $this->assertSame(['ok' => false, 'erro' => 'team-permission-denied'],
                    usuario_equipe_perfil_salvar(self::TITULAR, ['id_perfil' => $id_perfil, 'nome' => 'Tentativa', 'modulos' => $modulos, 'operacoes' => $operacoes]));
            }
        }
        $this->assertSame($antes, $this->valor("SELECT COUNT(*) FROM usuarios_perfis_modulos"), 'recusa inteira, nada gravado');
        $this->assertTrue(usuario_equipe_perfil_salvar(self::TITULAR, ['nome' => 'Comum', 'modulos' => ['agenda', 'admin-paginas'], 'operacoes' => ['agenda-exportar']])['ok']);
    }

    public function testPerfilDeEquipeAntigoPerdeSoOItemSensivel(): void
    {
        $this->prepararSensiveis();
        $filho = $this->filho(41);
        $this->assertEqualsCanonicalizing(['agenda', 'perfil-usuario', 'admin-paginas', 'host-manager'], $this->modulosEfetivos($filho, 'equipe-10-recepcao'));
        $this->assertSame(['agenda-exportar'], $this->operacoesEfetivas($filho, 'equipe-10-recepcao'));
        $this->assertContains('usuarios', $this->modulosEfetivos(self::TITULAR, 'clinica'), 'a conta própria não muda');
        $this->assertContains('usuarios-exportar', $this->operacoesEfetivas(self::TITULAR, 'clinica'));
    }

    public function testProjetoAcrescentaItemSensivelPeloFiltro(): void
    {
        $this->prepararSensiveis();
        $filho = $this->filho(41);
        $GLOBALS['filtros']['itens-sensiveis'] = static function (array $itens): array { $itens['modulos'][] = 'host-manager'; return $itens; };
        $this->assertNotContains('host-manager', $this->modulosEfetivos($filho, 'equipe-10-recepcao'));
        $this->assertArrayNotHasKey('host-manager', usuario_equipe_permissoes_disponiveis(self::TITULAR)['modulos']);
        $GLOBALS['filtros']['itens-sensiveis'] = static fn() => null;
        $this->assertNotContains('usuarios', $this->modulosEfetivos($filho, 'equipe-10-recepcao'), 'filtro inválido não libera');
    }

    public function testEquipeAcompanhaOPerfilAtualDoTitular(): void
    {
        $filho = $this->filho(41);
        $this->assertContains('agenda', $this->modulosEfetivos($filho, 'equipe-10-recepcao'));
        $this->sql("UPDATE usuarios SET id_usuarios_perfis=3 WHERE id_usuarios=" . self::TITULAR);
        $this->assertSame([], $this->modulosEfetivos($filho, 'equipe-10-recepcao'), 'o perfil novo do titular não tem agenda');
        $this->sql("UPDATE usuarios SET id_usuarios_perfis=2 WHERE id_usuarios=" . self::TITULAR);
        $this->assertFalse(usuario_hierarquia_bloqueado($filho));
        $this->sql("UPDATE usuarios_perfis SET status='I' WHERE id_usuarios_perfis=2");
        $this->assertSame([], $this->modulosEfetivos($filho, 'equipe-10-recepcao'));
        $this->assertTrue(usuario_hierarquia_bloqueado($filho), 'perfil do titular inativo fecha a equipe');
        $this->assertFalse(usuario_equipe_habilitada(self::TITULAR));
    }

    public function testOrganizacaoDeContaPropriaEOProprioUsuario(): void
    {
        $this->assertSame(self::TITULAR, usuario_organizacao_id(self::TITULAR));
    }

    public function testOrganizacaoDoFilhoEOTitular(): void
    {
        $this->assertSame(self::TITULAR, usuario_organizacao_id($this->filho(40)));
    }

    public function testOrganizacaoSemArgumentoUsaUsuarioAutenticado(): void
    {
        $GLOBALS['_GESTOR']['usuario-id'] = $this->filho(40);

        $this->assertSame(self::TITULAR, usuario_organizacao_id());
    }

    public function testOrganizacaoSemAutenticacaoEZero(): void
    {
        $this->assertSame(0, usuario_organizacao_id());
    }

    public function testBancoSemAColunaMantemOContratoDoProprioUsuario(): void
    {
        $this->sql('ALTER TABLE usuarios DROP COLUMN id_usuarios_pai');

        $this->assertSame(self::TITULAR, usuario_organizacao_id(self::TITULAR));
        $this->assertFalse(usuario_hierarquia_bloqueado(self::TITULAR));
        $this->assertSame('', usuario_equipe_permissao_sql(self::TITULAR));
    }

    public function testCriaMembroComOPerfilDaEquipe(): void
    {
        $resultado = $this->criar();

        $this->assertTrue($resultado['ok']);
        $id = $resultado['id_usuarios'];
        $this->assertSame(self::TITULAR, (int)$this->valor("SELECT id_usuarios_pai FROM usuarios WHERE id_usuarios={$id}"));
        $this->assertSame(self::PERFIL_EQUIPE, (int)$this->valor("SELECT id_usuarios_perfis FROM usuarios WHERE id_usuarios={$id}"));
        $this->assertSame('membro@teste.local', $this->valor("SELECT usuario FROM usuarios WHERE id_usuarios={$id}"));
    }

    public function testReq299EditaCadastroLoginEPerfilSemMudarOrganizacao(): void
    {
        $id = $this->criar()['id_usuarios'];
        $perfil = usuario_equipe_perfil_salvar(self::TITULAR, ['nome' => 'Segundo', 'modulos' => ['agenda'], 'operacoes' => []]);
        $this->assertTrue($perfil['ok']);
        $idPerfil = (int)$this->valor("SELECT id_usuarios_perfis FROM usuarios_perfis WHERE nome='Segundo'");
        $this->sql("INSERT INTO usuarios_tokens VALUES ({$id}, 'sessao')");
        $this->assertTrue(usuario_equipe_membro_alterar(self::TITULAR, $id, 'editar', ['nome' => "Lia D'Ávila", 'email' => 'lia@teste.local', 'id_perfil' => $idPerfil])['ok']);
        $this->assertSame("Lia D'Ávila", $this->valor("SELECT nome FROM usuarios WHERE id_usuarios={$id}"));
        $this->assertSame('lia@teste.local', $this->valor("SELECT usuario FROM usuarios WHERE id_usuarios={$id}"));
        $this->assertSame('lia@teste.local', $this->valor("SELECT email FROM usuarios WHERE id_usuarios={$id}"));
        $this->assertSame($idPerfil, (int)$this->valor("SELECT id_usuarios_perfis FROM usuarios WHERE id_usuarios={$id}"));
        $this->assertSame(self::TITULAR, usuario_organizacao_id($id));
        $this->assertSame(0, (int)$this->valor("SELECT COUNT(*) FROM usuarios_tokens WHERE id_usuarios={$id}"));
    }

    public function testReq299ValidaEdicaoSemAlterarCadastro(): void
    {
        $id = $this->criar()['id_usuarios'];
        $validos = ['nome' => 'Lia', 'email' => 'lia@teste.local', 'id_perfil' => self::PERFIL_EQUIPE];
        foreach ([['nome' => ''], ['nome' => str_repeat('a', 256)], ['email' => 'invalido'], ['email' => 'outra@teste.local'], ['id_perfil' => self::PERFIL_OUTRA_EQUIPE], ['id_perfil' => 2]] as $invalido) {
            $this->assertFalse(usuario_equipe_membro_alterar(self::TITULAR, $id, 'editar', array_replace($validos, $invalido))['ok']);
        }
        $this->assertSame('Ana Maria Souza', $this->valor("SELECT nome FROM usuarios WHERE id_usuarios={$id}"));
        $this->assertTrue(usuario_equipe_membro_alterar(self::TITULAR, $id, 'editar', array_replace($validos, ['email' => 'membro@teste.local']))['ok']);
    }

    public function testReq299RedefineSenhaEEncerraSessoes(): void
    {
        $id = $this->criar()['id_usuarios'];
        $senha = "nova-senha-com-'aspas";
        $this->sql("INSERT INTO usuarios_tokens VALUES ({$id}, 'sessao')");
        $this->assertFalse(usuario_equipe_membro_alterar(self::TITULAR, $id, 'senha', ['senha' => 'curta'])['ok']);
        $this->assertTrue(usuario_equipe_membro_alterar(self::TITULAR, $id, 'senha', ['senha' => $senha])['ok']);
        $hash = $this->valor("SELECT senha FROM usuarios WHERE id_usuarios={$id}");
        $this->assertTrue(password_verify(banco_escape_field($senha), $hash));
        $this->assertFalse(password_verify(banco_escape_field(self::SENHA), $hash));
        $this->assertSame(0, (int)$this->valor("SELECT COUNT(*) FROM usuarios_tokens WHERE id_usuarios={$id}"));
    }

    public function testReq299ExclusaoDefinitivaLiberaAssento(): void
    {
        $id = $this->criar()['id_usuarios'];
        $this->criar('segundo@teste.local');
        $this->assertFalse(usuario_equipe_cota(self::TITULAR)['disponivel']);
        $this->assertTrue(usuario_equipe_membro_alterar(self::TITULAR, $id, 'excluir')['ok']);
        $this->assertSame(0, (int)$this->valor("SELECT COUNT(*) FROM usuarios WHERE id_usuarios={$id}"));
        $this->assertTrue(usuario_equipe_cota(self::TITULAR)['disponivel']);
        $this->assertTrue($this->criar('terceiro@teste.local')['ok']);
    }

    public function testReq299AcoesRecusamOutraEquipeTitularFilhoEExcluido(): void
    {
        $id = $this->filho(40);
        $excluido = $this->filho(41, 'D');
        foreach (['editar', 'senha', 'excluir'] as $acao) {
            $dados = ['nome' => 'Ataque', 'email' => 'ataque@teste.local', 'senha' => self::SENHA, 'id_perfil' => self::PERFIL_EQUIPE];
            foreach ([[self::OUTRO_TITULAR, $id], [self::TITULAR, self::TITULAR], [$id, self::TITULAR], [self::TITULAR, $excluido]] as [$titular, $alvo]) {
                $this->assertFalse(usuario_equipe_membro_alterar($titular, $alvo, $acao, $dados)['ok']);
            }
        }
        $this->assertSame(5, (int)$this->valor('SELECT COUNT(*) FROM usuarios'));
    }

    public function testReq299FalhaDeEscritaReverteRevogacaoELiberaTrava(): void
    {
        $id = $this->criar()['id_usuarios'];
        $this->sql("INSERT INTO usuarios_tokens VALUES ({$id}, 'sessao')");
        $GLOBALS['falhar_sql'] = 'DELETE FROM usuarios WHERE';
        $this->assertFalse(usuario_equipe_membro_alterar(self::TITULAR, $id, 'excluir')['ok']);
        $this->assertSame(1, (int)$this->valor("SELECT COUNT(*) FROM usuarios_tokens WHERE id_usuarios={$id}"));
        $this->assertSame(1, usuario_equipe_cota(self::TITULAR)['usados']);
        $this->assertSame(count($GLOBALS['travas']), count($GLOBALS['liberadas']));
    }

    private function assinatura(string $status, string $pagamento = ''): void
    {
        unset($GLOBALS['_GESTOR']['schema-tabelas']);
        $this->sql('CREATE TABLE IF NOT EXISTS subscriptions (id_subscriptions INTEGER PRIMARY KEY, user_id INTEGER, status TEXT, payment_status TEXT, status_controle TEXT)');
        $this->sql('DELETE FROM subscriptions');
        $this->sql("INSERT INTO subscriptions VALUES (1, 10, '{$status}', '{$pagamento}', 'A')");
    }

    public function testReq299AssinaturaBloqueiaMembroESemAlterarSeuStatus(): void
    {
        $id = $this->filho(40);
        foreach (['inactive', 'cancelled', 'canceled', 'suspended', 'paused', 'expired', 'past_due', 'unpaid', 'pending-payment', 'incomplete_expired'] as $status) {
            $this->assinatura($status);
            $this->assertTrue(usuario_hierarquia_bloqueado($id), $status);
            $this->assertFalse(gestor_acesso(false, 'agenda', ['id_usuarios' => $id, 'id_usuarios_perfis' => self::PERFIL_EQUIPE]));
            $this->assertFalse(usuario_hierarquia_bloqueado(self::TITULAR));
            $this->assertSame('A', $this->valor("SELECT status FROM usuarios WHERE id_usuarios={$id}"));
        }
        foreach (['failed', 'past_due', 'overdue', 'unpaid'] as $pagamento) {
            $this->assinatura('payment-confirmed', $pagamento);
            $this->assertTrue(usuario_hierarquia_bloqueado($id));
        }
        $this->assinatura('payment-confirmed', 'completed');
        $this->assertFalse(usuario_hierarquia_bloqueado($id));
        $this->assertEmpty($GLOBALS['_GESTOR']['usuario-assinatura-bloqueada'][$id]);
    }

    public function testReq299SemAssinaturaOuTabelaPreservaAcesso(): void
    {
        $id = $this->filho(40);
        $this->assertFalse(usuario_hierarquia_bloqueado($id));
        $this->assinatura('active');
        $this->assertFalse(usuario_hierarquia_bloqueado($id));
        $this->assinatura('trialing');
        $this->assertFalse(usuario_hierarquia_bloqueado($id));
        $this->assinatura('cancelled');
        $this->sql("UPDATE subscriptions SET user_id=20");
        $this->assertFalse(usuario_hierarquia_bloqueado($id));
        $this->sql("UPDATE subscriptions SET user_id=10, status_controle='D'");
        $this->assertFalse(usuario_hierarquia_bloqueado($id));
        $this->assertEmpty($GLOBALS['erros_sql']);
    }

    public function testMembroNaoNasceComOPerfilDoTitularNemDeOutraConta(): void
    {
        foreach ([2, 1, self::PERFIL_OUTRA_EQUIPE, 0] as $perfil) {
            $this->assertSame(['ok' => false, 'erro' => 'team-profile-required'], $this->criar('a@teste.local', self::TITULAR, $perfil), "perfil {$perfil}");
        }
    }

    public function testSenhaDoMembroValeNoLogin(): void
    {
        $id = $this->criar()['id_usuarios'];

        // O login compara a senha depois de banco_escape_field().
        $hash = $this->valor("SELECT senha FROM usuarios WHERE id_usuarios={$id}");
        $this->assertTrue(password_verify(banco_escape_field(self::SENHA), $hash));
    }

    public function testSeparaNomesDoMembro(): void
    {
        $id = $this->criar()['id_usuarios'];

        $this->assertSame('Ana', $this->valor("SELECT primeiro_nome FROM usuarios WHERE id_usuarios={$id}"));
        $this->assertSame('Maria', $this->valor("SELECT nome_do_meio FROM usuarios WHERE id_usuarios={$id}"));
        $this->assertSame('Souza', $this->valor("SELECT ultimo_nome FROM usuarios WHERE id_usuarios={$id}"));
    }

    public function testCotaTravaNoLimiteDoPerfil(): void
    {
        $this->assertTrue($this->criar('a@teste.local')['ok']);
        $this->assertTrue($this->criar('b@teste.local')['ok']);

        $this->assertSame(['ok' => false, 'erro' => 'team-quota-reached'], $this->criar('c@teste.local'));
        $this->assertSame(2, (int)$this->valor('SELECT COUNT(*) FROM usuarios WHERE id_usuarios_pai=' . self::TITULAR));
    }

    public function testPerfilSemEquipeNaoCriaMembro(): void
    {
        $this->assertSame(['ok' => false, 'erro' => 'team-not-allowed'], $this->criar('a@teste.local', 30));
        $this->assertFalse(usuario_equipe_habilitada(30));
    }

    public function testCotaMenosUmEIlimitada(): void
    {
        foreach (range(1, 5) as $n) {
            $this->assertTrue($this->criar("m{$n}@teste.local", self::OUTRO_TITULAR, self::PERFIL_OUTRA_EQUIPE)['ok']);
        }

        $cota = usuario_equipe_cota(self::OUTRO_TITULAR);
        $this->assertTrue($cota['ilimitado']);
        $this->assertTrue($cota['disponivel']);
        $this->assertSame(5, $cota['usados']);
    }

    public function testChaveDesligadaDesligaAEquipeMesmoComLimite(): void
    {
        $this->sql("UPDATE usuarios_perfis SET sub_users_active=0 WHERE id='clinica'");

        $cota = usuario_equipe_cota(self::TITULAR);
        $this->assertFalse($cota['ativa']);
        $this->assertFalse($cota['disponivel']);
        $this->assertSame(2, $cota['limite']);
        $this->assertFalse(usuario_equipe_habilitada(self::TITULAR));
    }

    public function testLimiteZeroDesligaAEquipeMesmoComAChaveLigada(): void
    {
        $this->sql("UPDATE usuarios_perfis SET max_sub_users=0 WHERE id='clinica'");

        $this->assertFalse(usuario_equipe_cota(self::TITULAR)['ativa']);
        $this->assertFalse(usuario_equipe_habilitada(self::TITULAR));
    }

    public function testChaveDesligadaBloqueiaMembroExistenteEReligarDevolve(): void
    {
        $filho = $this->filho(40);
        $this->assertFalse(usuario_hierarquia_bloqueado($filho));

        $this->sql("UPDATE usuarios_perfis SET sub_users_active=0 WHERE id='clinica'");
        $this->assertTrue(usuario_hierarquia_bloqueado($filho));

        $this->sql("UPDATE usuarios_perfis SET sub_users_active=1 WHERE id='clinica'");
        $this->assertFalse(usuario_hierarquia_bloqueado($filho));
        $this->assertSame('A', $this->valor("SELECT status FROM usuarios WHERE id_usuarios={$filho}"));
    }

    public function testLimiteZeroBloqueiaMembroExistente(): void
    {
        $filho = $this->filho(40);
        $this->sql("UPDATE usuarios_perfis SET max_sub_users=0 WHERE id='clinica'");

        $this->assertTrue(usuario_hierarquia_bloqueado($filho));
    }

    public function testMembroInativoNaoOcupaAssento(): void
    {
        $this->filho(40, 'I');
        $this->filho(41, 'I');
        $this->filho(42);

        $cota = usuario_equipe_cota(self::TITULAR);

        $this->assertSame(1, $cota['usados']);
        $this->assertTrue($cota['disponivel']);
    }

    public function testMembroExcluidoNaoApareceNemOcupaAssento(): void
    {
        $this->filho(40, 'D');

        $this->assertSame([], usuario_equipe_membros(self::TITULAR));
        $this->assertSame(0, usuario_equipe_cota(self::TITULAR)['usados']);
    }

    public function testAtivarAcimaDaCotaERecusado(): void
    {
        $this->filho(40);
        $this->filho(41);
        $inativo = $this->filho(42, 'I');

        $this->assertSame(['ok' => false, 'erro' => 'team-quota-reached'], usuario_equipe_membro_status(self::TITULAR, $inativo, 'A'));
        $this->assertSame('I', $this->valor("SELECT status FROM usuarios WHERE id_usuarios={$inativo}"));
    }

    public function testAtivarComAssentoLivreFunciona(): void
    {
        $inativo = $this->filho(40, 'I');

        $this->assertTrue(usuario_equipe_membro_status(self::TITULAR, $inativo, 'A')['ok']);
        $this->assertSame('A', $this->valor("SELECT status FROM usuarios WHERE id_usuarios={$inativo}"));
    }

    public function testDesativarIgnoraACotaMesmoAcimaDoLimite(): void
    {
        $this->filho(40);
        $this->filho(41);
        $excedente = $this->filho(42);

        $this->assertTrue(usuario_equipe_membro_status(self::TITULAR, $excedente, 'I')['ok']);
        $this->assertSame('I', $this->valor("SELECT status FROM usuarios WHERE id_usuarios={$excedente}"));
    }

    public function testTitularNaoAlteraMembroDeOutraOrganizacao(): void
    {
        $alheio = $this->filho(40, 'A', self::OUTRO_TITULAR, self::PERFIL_OUTRA_EQUIPE);

        $this->assertSame(['ok' => false, 'erro' => 'team-member-not-found'], usuario_equipe_membro_status(self::TITULAR, $alheio, 'I'));
        $this->assertSame(['ok' => false, 'erro' => 'team-member-not-found'], usuario_equipe_membro_perfil(self::TITULAR, $alheio, self::PERFIL_EQUIPE));
        $this->assertSame('A', $this->valor("SELECT status FROM usuarios WHERE id_usuarios={$alheio}"));
    }

    public function testStatusFicaRestritoAAtivoEInativo(): void
    {
        $membro = $this->filho(40);

        foreach (['D', '', "A' OR '1'='1"] as $status) {
            $this->assertSame(['ok' => false, 'erro' => 'team-not-allowed'], usuario_equipe_membro_status(self::TITULAR, $membro, $status));
        }
        $this->assertSame('A', $this->valor("SELECT status FROM usuarios WHERE id_usuarios={$membro}"));
    }

    public function testSubUsuarioNaoGereEquipe(): void
    {
        $filho = $this->filho(40);

        $this->assertSame(['ok' => false, 'erro' => 'team-not-allowed'], $this->criar('a@teste.local', $filho));
        $this->assertFalse(usuario_equipe_habilitada($filho));
        $this->assertSame(['ok' => false, 'erro' => 'team-not-allowed'], usuario_equipe_perfil_salvar($filho, ['nome' => 'X', 'modulos' => ['agenda']]));
    }

    public function testTitularInativoNaoCriaMembro(): void
    {
        $this->sql("UPDATE usuarios SET status='I' WHERE id_usuarios=" . self::TITULAR);

        $this->assertSame(['ok' => false, 'erro' => 'team-not-allowed'], $this->criar());
    }

    public function testValidaOsCampos(): void
    {
        $base = ['nome' => 'Ana', 'email' => 'a@teste.local', 'senha' => self::SENHA, 'id_perfil' => self::PERFIL_EQUIPE];
        $casos = [
            'team-name-required' => ['nome' => '   '] + $base,
            'team-email-invalid' => ['email' => 'nao-e-email'] + $base,
            'team-password-weak' => ['senha' => 'curta'] + $base,
        ];

        foreach ($casos as $erro => $dados) {
            $this->assertSame(['ok' => false, 'erro' => $erro], usuario_equipe_membro_criar(self::TITULAR, $dados));
        }
    }

    public function testEmailRepetidoERecusado(): void
    {
        $this->assertSame(['ok' => false, 'erro' => 'team-email-taken'], $this->criar('outra@teste.local'));
    }

    public function testEmailComAspasNaoQuebraAConsulta(): void
    {
        $this->assertTrue($this->criar("o'neil@teste.local")['ok']);
        $this->assertEmpty($GLOBALS['erros_sql'] ?? []);
    }

    public function testTravaOcupadaNaoGravaESempreLibera(): void
    {
        $GLOBALS['trava_ocupada'] = true;

        $this->assertSame(['ok' => false, 'erro' => 'team-busy'], $this->criar());
        $this->assertSame(0, (int)$this->valor('SELECT COUNT(*) FROM usuarios WHERE id_usuarios_pai=' . self::TITULAR));

        unset($GLOBALS['trava_ocupada']);
        $this->filho(40);
        $this->filho(41);
        $this->assertFalse($this->criar()['ok']);
        $this->assertSame(['c2f-equipe-' . self::TITULAR], $GLOBALS['liberadas']);
    }

    public function testContaPropriaNuncaEBloqueadaPelaHierarquia(): void
    {
        $this->sql("UPDATE usuarios SET status='I' WHERE id_usuarios=" . self::TITULAR);

        $this->assertFalse(usuario_hierarquia_bloqueado(self::TITULAR));
    }

    public function testFilhoEBloqueadoEnquantoOPaiEstiverInativo(): void
    {
        $filho = $this->filho(40);

        foreach (['I', 'D'] as $status) {
            $this->sql("UPDATE usuarios SET status='{$status}' WHERE id_usuarios=" . self::TITULAR);
            $this->assertTrue(usuario_hierarquia_bloqueado($filho), "pai com status {$status}");
        }

        $this->sql("UPDATE usuarios SET status='A' WHERE id_usuarios=" . self::TITULAR);
        $this->assertFalse(usuario_hierarquia_bloqueado($filho));
        $this->assertSame('A', $this->valor("SELECT status FROM usuarios WHERE id_usuarios={$filho}"));
    }

    public function testFilhoDesativadoEBloqueado(): void
    {
        $this->assertTrue(usuario_hierarquia_bloqueado($this->filho(40, 'I')));
    }

    public function testDisponivelSoTrazOQueOTitularRecebeu(): void
    {
        $d = usuario_equipe_permissoes_disponiveis(self::TITULAR);

        $this->assertSame(['agenda', 'pacientes'], array_keys($d['modulos']));
        $this->assertSame(['agenda-exportar'], array_keys($d['operacoes']));
    }

    public function testEquipeEPerfilUsuarioFicamForaDaEscolha(): void
    {
        $d = usuario_equipe_permissoes_disponiveis(self::TITULAR);

        $this->assertArrayNotHasKey('equipe', $d['modulos']);
        $this->assertArrayNotHasKey('perfil-usuario', $d['modulos']);
    }

    public function testCriaPerfilDaEquipeESempreIncluiPerfilUsuario(): void
    {
        $r = usuario_equipe_perfil_salvar(self::TITULAR, ['nome' => 'Fisio', 'modulos' => ['pacientes'], 'operacoes' => []]);

        $this->assertTrue($r['ok']);
        $id = $this->valor("SELECT id FROM usuarios_perfis WHERE id_usuarios_perfis={$r['id_perfil']}");
        $this->assertStringContainsString('equipe-10', $id);
        $this->assertSame(self::TITULAR, (int)$this->valor("SELECT id_usuarios_dono FROM usuarios_perfis WHERE id_usuarios_perfis={$r['id_perfil']}"));
        $modulos = $GLOBALS['pdo']->query("SELECT modulo FROM usuarios_perfis_modulos WHERE perfil='{$id}' ORDER BY modulo")->fetchAll(PDO::FETCH_COLUMN);
        $this->assertSame(['pacientes', 'perfil-usuario'], $modulos);
    }

    public function testNaoDistribuiModuloQueOTitularNaoTem(): void
    {
        foreach (['financeiro', 'equipe', 'inexistente'] as $modulo) {
            $this->assertSame(['ok' => false, 'erro' => 'team-permission-denied'], usuario_equipe_perfil_salvar(self::TITULAR, ['nome' => 'X', 'modulos' => ['agenda', $modulo]]), $modulo);
        }
        $this->assertSame(0, (int)$this->valor("SELECT COUNT(*) FROM usuarios_perfis WHERE nome='X'"));
    }

    public function testNaoDistribuiOperacaoQueOTitularNaoTem(): void
    {
        $this->assertSame(['ok' => false, 'erro' => 'team-permission-denied'], usuario_equipe_perfil_salvar(self::TITULAR, ['nome' => 'X', 'modulos' => ['agenda'], 'operacoes' => ['financeiro-baixar']]));
    }

    public function testPerfilExigeNomeEModulo(): void
    {
        $this->assertSame(['ok' => false, 'erro' => 'team-profile-name-required'], usuario_equipe_perfil_salvar(self::TITULAR, ['nome' => ' ', 'modulos' => ['agenda']]));
        $this->assertSame(['ok' => false, 'erro' => 'team-profile-modules-required'], usuario_equipe_perfil_salvar(self::TITULAR, ['nome' => 'X', 'modulos' => []]));
    }

    public function testAlterarPerfilTrocaAsPermissoes(): void
    {
        $r = usuario_equipe_perfil_salvar(self::TITULAR, ['id_perfil' => self::PERFIL_EQUIPE, 'nome' => 'Recepção 2', 'modulos' => ['pacientes'], 'operacoes' => []]);

        $this->assertTrue($r['ok']);
        $this->assertSame('Recepção 2', $this->valor('SELECT nome FROM usuarios_perfis WHERE id_usuarios_perfis=' . self::PERFIL_EQUIPE));
        $this->assertSame(['pacientes', 'perfil-usuario'], $GLOBALS['pdo']->query("SELECT modulo FROM usuarios_perfis_modulos WHERE perfil='equipe-10-recepcao' ORDER BY modulo")->fetchAll(PDO::FETCH_COLUMN));
    }

    public function testNaoAlteraNemExcluiPerfilDeOutraConta(): void
    {
        $this->assertSame(['ok' => false, 'erro' => 'team-profile-not-found'], usuario_equipe_perfil_salvar(self::TITULAR, ['id_perfil' => self::PERFIL_OUTRA_EQUIPE, 'nome' => 'X', 'modulos' => ['agenda']]));
        $this->assertSame(['ok' => false, 'erro' => 'team-profile-not-found'], usuario_equipe_perfil_salvar(self::TITULAR, ['id_perfil' => 2, 'nome' => 'X', 'modulos' => ['agenda']]));
        $this->assertSame(['ok' => false, 'erro' => 'team-profile-not-found'], usuario_equipe_perfil_excluir(self::TITULAR, self::PERFIL_OUTRA_EQUIPE));
        $this->assertSame(['ok' => false, 'erro' => 'team-profile-not-found'], usuario_equipe_perfil_excluir(self::TITULAR, 2));
    }

    public function testNaoExcluiPerfilEmUso(): void
    {
        $this->filho(40, 'I');

        $this->assertSame(['ok' => false, 'erro' => 'team-profile-in-use'], usuario_equipe_perfil_excluir(self::TITULAR, self::PERFIL_EQUIPE));
    }

    public function testExcluirPerfilLivreRemoveAsPermissoes(): void
    {
        $this->assertTrue(usuario_equipe_perfil_excluir(self::TITULAR, self::PERFIL_EQUIPE)['ok']);

        $this->assertSame('D', $this->valor('SELECT status FROM usuarios_perfis WHERE id_usuarios_perfis=' . self::PERFIL_EQUIPE));
        $this->assertSame(0, (int)$this->valor("SELECT COUNT(*) FROM usuarios_perfis_modulos WHERE perfil='equipe-10-recepcao'"));
        $this->assertSame([], usuario_equipe_perfis(self::TITULAR));
    }

    public function testMembroPodeTrocarSoParaPerfilDaEquipe(): void
    {
        $membro = $this->filho(40);

        $this->assertSame(['ok' => false, 'erro' => 'team-profile-required'], usuario_equipe_membro_perfil(self::TITULAR, $membro, 2));
        $this->assertSame(['ok' => false, 'erro' => 'team-profile-required'], usuario_equipe_membro_perfil(self::TITULAR, $membro, self::PERFIL_OUTRA_EQUIPE));

        $novo = usuario_equipe_perfil_salvar(self::TITULAR, ['nome' => 'Fisio', 'modulos' => ['pacientes']])['id_perfil'];

        $this->assertTrue(usuario_equipe_membro_perfil(self::TITULAR, $membro, $novo)['ok']);
        $this->assertSame($novo, (int)$this->valor("SELECT id_usuarios_perfis FROM usuarios WHERE id_usuarios={$membro}"));
    }

    public function testContaPropriaNaoRecebeFiltroDePermissao(): void
    {
        $this->assertSame('', usuario_equipe_permissao_sql(self::TITULAR));
        $this->assertSame('', usuario_equipe_permissao_sql(0));
    }

    public function testMembroPerdeModuloJuntoComOTitular(): void
    {
        $membro = $this->filho(40);
        $this->assertContains('agenda', $this->modulosEfetivos($membro, 'equipe-10-recepcao'));

        $this->sql("DELETE FROM usuarios_perfis_modulos WHERE perfil='clinica' AND modulo='agenda'");
        $GLOBALS['_GESTOR']['usuario-organizacao'] = [];

        $this->assertNotContains('agenda', $this->modulosEfetivos($membro, 'equipe-10-recepcao'));
        $this->assertContains('perfil-usuario', $this->modulosEfetivos($membro, 'equipe-10-recepcao'));
    }

    public function testFiltroDeOperacaoUsaAsOperacoesDoTitular(): void
    {
        $sql = usuario_equipe_permissao_sql($this->filho(40), 'operacao');

        $this->assertStringContainsString("usuarios_perfis_modulos_operacoes WHERE perfil='clinica'", $sql);
        $this->assertStringContainsString(' AND operacao IN ', $sql);
    }
}

$cenarios = new UsuarioHierarquiaCenarios();
$cenarios->preparar();
$cenarios->{$argv[1]}();
