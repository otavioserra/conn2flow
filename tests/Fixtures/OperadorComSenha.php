<?php
declare(strict_types=1);

/** REQ-407: conta #5 administradora com a operação dos segredos e senha, em SQLite na memória, lida pelas funções reais. */
final class OperadorComSenha
{
    public static function montar(string $senha): void
    {
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/banco-sqlite.php';
        require_once CONN2FLOW_GESTOR_ROOT . '/bibliotecas/usuario-exclusao.php';
        global $_BANCO, $_GESTOR, $_CONFIG;
        $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec("CREATE TABLE usuarios (id_usuarios INTEGER, id_usuarios_pai INTEGER, id_usuarios_perfis INTEGER, senha TEXT, status TEXT);
            CREATE TABLE usuarios_perfis (id_usuarios_perfis INTEGER, id TEXT, id_usuarios_dono INTEGER, status TEXT);
            CREATE TABLE modulos (id TEXT, language TEXT, status TEXT);
            CREATE TABLE modulos_operacoes (id TEXT, modulo_id TEXT, language TEXT, status TEXT);
            CREATE TABLE usuarios_perfis_modulos (perfil TEXT, modulo TEXT);
            CREATE TABLE usuarios_perfis_modulos_operacoes (perfil TEXT, operacao TEXT);
            CREATE TABLE usuarios_tokens (pubID TEXT, id_usuarios INTEGER, senha_incorreta_tentativas INTEGER);
            CREATE TABLE sessoes (id_sessoes INTEGER PRIMARY KEY, id TEXT, acesso INTEGER);
            CREATE TABLE sessoes_variaveis (id_sessoes_variaveis INTEGER PRIMARY KEY, id_sessoes INTEGER, variavel TEXT, valor TEXT);
            INSERT INTO usuarios_perfis VALUES (1, 'administradores', NULL, 'A');
            INSERT INTO modulos VALUES ('admin-environment', 'pt-br', 'A');
            INSERT INTO modulos_operacoes VALUES ('gerenciar-segredos-ambiente', 'admin-environment', 'pt-br', 'A');
            INSERT INTO usuarios_perfis_modulos VALUES ('administradores', 'admin-environment');
            INSERT INTO usuarios_perfis_modulos_operacoes VALUES ('administradores', 'gerenciar-segredos-ambiente');
            INSERT INTO usuarios_tokens VALUES ('sessao-teste', 5, NULL);");
        $pdo->prepare("INSERT INTO usuarios VALUES (5, NULL, 1, ?, 'A')")->execute([password_hash($senha, PASSWORD_BCRYPT, ['cost' => 4])]);
        $_BANCO = ['tipo' => 'sqlite', 'conexao' => $pdo];
        $_GESTOR['usuario-token-id'] = 'sessao-teste';
        $_GESTOR['session-id'] = 'sessao-teste';
        $_GESTOR['bibliotecas-inseridas'] = ['usuario' => true, 'usuario-exclusao' => true, 'log' => true] + ($_GESTOR['bibliotecas-inseridas'] ?? []);
        foreach (['required', 'invalid'] as $v) $_GESTOR['variaveis']['admin-environment']['secrets-error-reauth-' . $v] = $v;
        ini_set('error_log', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null'); // a leitura que falha é proposital
        $_CONFIG['usuario-maximo-senhas-invalidas'] = 3;
        $_CONFIG['session-lifetime'] = 3600;
        $_CONFIG['usuario-autorizacao-lifetime'] = 600;
    }
}
