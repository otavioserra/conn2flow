<?php

declare(strict_types=1);

/** REQ-439: as funções de saída de texto da `gestor.php`, tiradas da fonte, para o teste que simula o resto da biblioteca. */
(static function (): void {
    $fonte = str_replace("\r\n", "\n", (string) file_get_contents(dirname(__DIR__, 2) . '/gestor/bibliotecas/gestor.php'));
    foreach (['gestor_texto_html', 'gestor_texto_sem_marcador', 'gestor_json_script'] as $funcao) {
        if (function_exists($funcao)) continue;
        if (preg_match('/^function ' . $funcao . '\(.*?^\}/ms', $fonte, $m) !== 1) throw new RuntimeException("{$funcao} ausente");
        eval($m[0]);
    }
})();
