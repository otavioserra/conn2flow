<?php
declare(strict_types=1);

/**
 * REQ-445: apoio de tests/E2E/req445-acesso.spec.js, sobre o banco temporário de tests/Fixtures/req399/preparar.php.
 *
 *   php req445-acesso.php telas <banco>            cópias das telas de acesso com todos os blocos à mostra, em `exemplo-<id>/`
 *   php req445-acesso.php sem-modulos <banco>      a conta 901 passa a um perfil sem nenhum módulo
 *   php req445-acesso.php redefinir <banco> <token> um pedido de redefinição de senha válido para a conta 902
 */
if (PHP_SAPI !== 'cli') exit(1);
[, $acao, $banco] = $argv;
if (preg_match('~/req373-[a-f0-9]+\.invalid\.sqlite$~D', str_replace('\\', '/', $banco)) !== 1) exit(1);
$pdo = new PDO("sqlite:$banco", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('PRAGMA busy_timeout=5000');

if ($acao === 'sem-modulos') {
    $pdo->exec("INSERT INTO usuarios_perfis (nome, id, status, versao) VALUES ('Sem módulos', 'sem-modulos-ficticio', 'A', 1)");
    $pdo->exec('UPDATE usuarios SET id_usuarios_perfis=' . $pdo->lastInsertId() . ' WHERE id_usuarios=901');
    exit;
}
if ($acao === 'redefinir') {
    $pdo->prepare("INSERT INTO tokens (id, id_usuarios, pubID, expiration) VALUES ('forgot-password', 902, ?, ?)")
        ->execute([hash_hmac('sha512', $argv[3], 'req399-test-only'), time() + 3600]);
    exit;
}
if ($acao !== 'telas') exit(1);

$variaveis = [];
foreach ($pdo->query("SELECT id, valor FROM variaveis WHERE language='pt-br' AND modulo IN ('', 'perfil-usuario')") as $v) $variaveis["@[[{$v['id']}]]@"] = $v['valor'];
$componente = fn(string $id): string => (string)$pdo->query("SELECT html FROM componentes WHERE id='$id' AND language='pt-br'")->fetchColumn();
$ler = $pdo->prepare("SELECT * FROM paginas WHERE id=? AND language='pt-br'");
$gravar = $pdo->prepare("INSERT INTO paginas (id_usuarios, nome, id, language, caminho, layout_id, tipo, html, css_precompiled, framework_css, sem_permissao, status, versao)
    VALUES (1, ?, ?, 'pt-br', ?, ?, 'pagina', ?, ?, ?, 1, 'A', 1)");
foreach (['acessar-sistema', 'signin-2fa', 'cadastro-convite', 'cadastrar-no-sistema', 'confirmacao-de-email', 'esqueceu-a-senha-email-enviado', 'redefinir-senha-confirmacao', 'exclusao-de-dados'] as $id) {
    $ler->execute([$id]);
    $p = $ler->fetch(PDO::FETCH_ASSOC);
    if (!$p) throw new RuntimeException("Tela ausente: $id");
    $html = strtr($p['html'], ['#conteudo-2fa#' => $componente('perfil-usuario-2fa-campos'), '#login-method-switch#' => $componente('perfil-usuario-login-metodos'), '#login-social#' => '']);
    // Texto de uma variável pode citar outra.
    for ($i = 0; $i < 3; $i++) $html = strtr($html, $variaveis);
    $gravar->execute([$p['nome'], "exemplo-$id", "exemplo-$id/", $p['layout_id'], $html, $p['css_precompiled'], $p['framework_css']]);
}
