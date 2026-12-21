<?php
/** Página hospedeira da galeria: escolhe tema e idioma de cada amostra. Tem aparência própria e não segue tema nenhum. */
$t = fn(string $chave) => controles_esc(galeria_texto($chave));
$temas = aparencia_catalogo();
$instancia = function (string $id, string $tema) use ($t, $temas, $idioma) { ?>
    <section class="instancia" data-instancia="<?= $id ?>" aria-label="<?= $t("instancia-$id") ?>">
        <header>
            <strong><?= $t("instancia-$id") ?></strong>
            <label><?= $t('rotulo-tema') ?> <select data-tema autocomplete="off"><?php foreach ($temas as $item): ?><option value="<?= controles_esc($item['id']) ?>"<?= $item['id'] === $tema ? ' selected' : '' ?>><?= controles_esc($item['nome']) ?></option><?php endforeach ?></select></label>
            <label><?= $t('rotulo-idioma') ?> <select data-idioma autocomplete="off"><?php foreach (GALERIA_IDIOMAS as $item): ?><option value="<?= $item ?>"<?= $item === $idioma ? ' selected' : '' ?>><?= $t("idioma-$item") ?></option><?php endforeach ?></select></label>
        </header>
        <iframe title="<?= $t("amostra-$id") ?>"></iframe>
    </section>
<?php } ?>
<!DOCTYPE html>
<html lang="<?= $idioma ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $t('titulo') ?></title>
    <link rel="icon" href="/favicon/favicon-32x32.png">
    <link rel="stylesheet" href="/_galeria/galeria.css">
    <script defer src="/_galeria/galeria.js"></script>
</head>
<body>
    <header class="cabecalho">
        <div>
            <h1><?= $t('titulo') ?></h1>
            <p><?= $t('subtitulo') ?></p>
        </div>
        <nav>
            <button type="button" id="comparar" aria-pressed="false"><?= $t('comparar') ?></button>
            <?php foreach (GALERIA_IDIOMAS as $item): if ($item !== $idioma): ?><a href="/?idioma=<?= $item ?>" lang="<?= $item ?>" hreflang="<?= $item ?>"><?= $t("idioma-$item") ?></a><?php endif; endforeach ?>
        </nav>
    </header>
    <main>
        <?php $instancia('a', 'original'); $instancia('b', 'classic') ?>
    </main>
</body>
</html>
