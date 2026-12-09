<?php
/**
 * Escolha da pasta de `autenticacoes/` quando o `SERVER_NAME` não tem pasta própria (BL-063 / REQ-344).
 *
 * Carregada pelo `config.php` antes de qualquer outra biblioteca: não pode depender de `$_GESTOR`,
 * banco ou Composer.
 */

if (!function_exists('gestor_config_env_candidatos')) {
    /**
     * Ordena as pastas candidatas ao fallback do `.env`.
     *
     * - Pastas `*.invalid` (fixtures de teste, RFC 2606) ficam de fora: nunca são ambiente real.
     * - Pastas cujo `.env` declara `DB_DATABASE` com valor vêm primeiro, na ordem original.
     * - As demais vêm depois, na ordem original (comportamento anterior preservado).
     *
     * @param string[] $dirs Pastas retornadas por `glob(<autenticacoes>/*, GLOB_ONLYDIR)`.
     * @return string[] Pastas com barra final, sem duplicatas.
     */
    function gestor_config_env_candidatos(array $dirs): array
    {
        $comBanco = [];
        $semBanco = [];
        $vistos = [];

        foreach ($dirs as $dir) {
            $dir = rtrim((string)$dir, '/\\') . '/';
            if (isset($vistos[$dir])) {
                continue;
            }
            $vistos[$dir] = true;

            if (substr(strtolower(basename(rtrim($dir, '/'))), -8) === '.invalid') {
                continue;
            }

            if (gestor_config_env_tem_banco($dir . '.env')) {
                $comBanco[] = $dir;
            } else {
                $semBanco[] = $dir;
            }
        }

        return array_merge($comBanco, $semBanco);
    }
}

if (!function_exists('gestor_config_env_tem_banco')) {
    /**
     * Diz se o `.env` declara `DB_DATABASE` com valor não vazio, sem carregá-lo no ambiente.
     */
    function gestor_config_env_tem_banco(string $arquivo): bool
    {
        if (!is_file($arquivo) || !is_readable($arquivo)) {
            return false;
        }

        $conteudo = (string)@file_get_contents($arquivo);

        return preg_match('/^[\t ]*(?:export[\t ]+)?DB_DATABASE[\t ]*=[\t ]*(?![\t ]*(?:#|""|\'\'|$))\S/m', $conteudo) === 1;
    }
}
