<?php
declare(strict_types=1);

/** REQ-419: a mesma rota de tests/Fixtures/req373/render.php, aberta como o painel abre as janelas: `?paginaIframe=sim`. */
$_GET['paginaIframe'] = $_REQUEST['paginaIframe'] = 'sim';
require dirname(__DIR__) . '/req373/render.php';
