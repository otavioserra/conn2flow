<?php

function idiomas_codigo_normalizar(string $codigo): ?string
{
    $codigo = strtolower(trim($codigo));
    return preg_match('/\A[a-z]{2}(?:-[a-z0-9]{2,8})?\z/', $codigo) ? $codigo : null;
}

function idiomas_ativos_normalizar(string $csv, string $padrao): array
{
    $idiomas = array_filter(array_map('idiomas_codigo_normalizar', explode(',', $csv)));
    $idiomas[] = idiomas_codigo_normalizar($padrao) ?? 'pt-br';

    return array_values(array_unique($idiomas));
}

function idiomas_rotulo(string $codigo, callable $buscar, string $nome = ''): string
{
    $chave = 'language-label-' . $codigo;
    $rotulo = $buscar($chave);
    if (is_string($rotulo) && trim($rotulo) !== '' && trim($rotulo) !== $chave) {
        return $rotulo;
    }

    return trim($nome) !== '' ? $nome : $codigo;
}
