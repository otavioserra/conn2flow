<?php
declare(strict_types=1);

// Roteador do segundo servidor de AmbienteSegredosReq378IntegracaoTest: o de CadastroHttpIsolado, mais a única peça que o
// SQLite não tem (GET_LOCK), pelo ponto de injeção da fila de e-mail. O histórico de envios é gravado de verdade.
// O config.php zera $_GESTOR: carrega antes, com o mesmo preparo do roteador (que depois usa require_once).
$_INDEX = ['sistemas-dir' => str_replace('\\', '/', dirname(__DIR__, 2)) . '/gestor/'];
$_SERVER['SERVER_NAME'] = $_SERVER['HTTP_HOST'] = (string)getenv('C2F_CADASTRO_HOST');
require_once $_INDEX['sistemas-dir'] . 'config.php';

$_GESTOR['comunicacao-fila-db'] = [
    'consultar' => static function ($sql) {
        if (str_contains($sql, '_LOCK(')) return [['adquirida' => 1]];
        $linhas = [];
        $consulta = banco_query($sql);
        while ($consulta && $consulta !== true && ($linha = banco_fetch_assoc($consulta))) $linhas[] = $linha;
        return $linhas;
    },
    'executar' => static fn($sql) => banco_query($sql) === false ? false : (int)banco_linhas_afetadas(),
    'inserir' => static fn($sql) => banco_query($sql) === false ? false : (int)banco_last_id(),
    'escapar' => static fn($valor) => banco_escape_field((string)$valor),
    'disponivel' => static fn() => true,
];

require __DIR__ . '/CadastroHttpIsoladoRouter.php';
