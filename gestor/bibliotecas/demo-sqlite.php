<?php
declare(strict_types=1);

/**
 * Devolve a identidade provisionada na seed, apenas em runtime Demo explícito.
 * O chamador deve selecionar o banco isolado da sessão antes de invocar este helper.
 */
function demo_sqlite_admin_id(): ?int
{
    global $_BANCO;

    if (($_BANCO['tipo'] ?? '') !== 'sqlite'
        || !in_array($_ENV['DEMO_MODE'] ?? null, ['ephemeral', 'wasm'], true)
        || !empty($_BANCO['distribuido'])) {
        return null;
    }

    $marker = banco_query("SHOW TABLES LIKE 'demo_seed'");
    if (banco_num_rows($marker) !== 1 || banco_row($marker)[0] !== 'demo_seed') return null;

    $result = banco_query("SELECT u.id_usuarios FROM demo_seed d
        JOIN usuarios u ON u.id_usuarios = d.id_usuarios
        JOIN usuarios_perfis p ON p.id_usuarios_perfis = u.id_usuarios_perfis AND p.language = d.language
        WHERE u.id_usuarios = 1 AND u.id = 'administrador' AND u.status = 'A' AND u.senha IS NULL
          AND p.id = 'administradores' AND p.status = 'A'");
    return banco_num_rows($result) === 1 ? (int)banco_row($result)[0] : null;
}

/** Emite uma sessão normal do Gestor para a identidade Demo já validada. */
function demo_sqlite_login(): bool
{
    $admin = demo_sqlite_admin_id();
    if ($admin === null) return false;

    gestor_incluir_biblioteca('usuario');
    return usuario_gerar_token_autorizacao(['id_usuarios' => $admin, 'sessao' => true]);
}
