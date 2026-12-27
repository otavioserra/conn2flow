<?php
/**
 * REQ-445: apoio de req445-acessibilidade.spec.js.
 *   php banco.php fontes <banco>            põe a página de comunicação como está nas fontes, e não no *Data.json
 *   php banco.php preferencias <banco> <id> as preferências gravadas do usuário, em JSON
 */
if (PHP_SAPI !== 'cli') exit(1);
[, $acao, $banco] = $argv;
$pdo = new PDO("sqlite:$banco", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
if ($acao === 'preferencias') {
    $q = $pdo->prepare("SELECT chave, valor FROM usuarios_preferencias WHERE id_usuarios=? AND chave<>'avatar_gravatar_verificacao' ORDER BY chave");
    $q->execute([(int)$argv[3]]);
    echo json_encode($q->fetchAll(PDO::FETCH_KEY_PAIR), JSON_THROW_ON_ERROR);
    exit;
}
$pasta = str_replace('\\', '/', dirname(__DIR__, 3)) . '/gestor/modulos/admin-comunicacao/resources';
foreach (['pt-br', 'en'] as $idioma) {
    $q = $pdo->prepare("UPDATE paginas SET html=? WHERE id='admin-comunicacao' AND language=?");
    $q->execute([str_replace("\r\n", "\n", (string)file_get_contents("$pasta/$idioma/pages/admin-comunicacao/admin-comunicacao.html")), $idioma]);
    if ($q->rowCount() !== 1) throw new RuntimeException("Página não encontrada: $idioma");
}
