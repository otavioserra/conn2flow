<?php
/**
 * REQ-376: a semente não cria administrador.
 *
 * Usado pelos atualizadores do Core e de plugins antes de `sincronizarTabela()`. Tira da semente só a linha que daria módulo ou
 * operação que governa a instalação a um perfil que hoje não tem nenhum. Linha já gravada não muda.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../bibliotecas/administracao-vinculo.php';

/**
 * Linhas da semente que não podem entrar. Só lê o banco; falha de leitura interrompe a atualização, como na sincronização.
 *
 * @return array<int|string,array> As recusadas, com as chaves de `$registros`.
 */
function sementes_administracao_recusadas(PDO $pdo, string $tabela, array $registros): array
{
    $coluna = ['usuarios_perfis_modulos' => 'modulo', 'usuarios_perfis_modulos_operacoes' => 'operacao'][$tabela] ?? '';
    if ($coluna === '' || !$registros) return [];

    // O MariaDB compara sem distinguir maiúsculas nem espaço no fim; aqui também.
    $igualar = static fn($valor): string => strtolower(trim((string)$valor));
    $chave = static fn(array $linha): string => $igualar($linha['perfil'] ?? '') . '|' . $igualar($linha[$coluna] ?? '');
    $gravadas = [];
    foreach ($pdo->query("SELECT perfil, $coluna FROM $tabela")->fetchAll(PDO::FETCH_ASSOC) as $linha) $gravadas[$chave($linha)] = true;
    $novas = [];
    foreach ($registros as $i => $linha) {
        if (!isset($gravadas[$chave($linha)])) $novas[$i] = ['perfil' => $igualar($linha['perfil'] ?? ''), $coluna => $igualar($linha[$coluna] ?? '')];
    }
    if (!$novas) return [];

    $perfisComS = [];
    foreach ($pdo->query('SELECT DISTINCT perfil, modulo FROM usuarios_perfis_modulos')->fetchAll(PDO::FETCH_ASSOC) as $linha) {
        if ((ADMIN_CLASSES[$igualar($linha['modulo'])] ?? '') === 'S') $perfisComS[] = $igualar($linha['perfil']);
    }
    $operacoes = [];
    if ($coluna === 'operacao') {
        foreach ($pdo->query('SELECT DISTINCT id, modulo_id FROM modulos_operacoes')->fetchAll(PDO::FETCH_ASSOC) as $linha) {
            [$operacao, $modulo] = [$igualar($linha['id']), $igualar($linha['modulo_id'])];
            // A mesma operação em mais de um módulo: vale o que governa.
            if (!isset($operacoes[$operacao]) || (ADMIN_CLASSES[$modulo] ?? '') === 'S') $operacoes[$operacao] = $modulo;
        }
    }

    return array_intersect_key($registros, admin_semente_recusadas($tabela, $novas, array_values(array_unique($perfisComS)), $operacoes));
}

/** `perfil/item` das linhas recusadas, para o log. */
function sementes_administracao_lista(array $recusadas): string
{
    return implode(', ', array_map(static fn(array $linha): string => ($linha['perfil'] ?? '?') . '/' . ($linha['modulo'] ?? $linha['operacao'] ?? '?'), $recusadas));
}
