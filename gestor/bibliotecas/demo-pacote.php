<?php
declare(strict_types=1);

/**
 * .c2fdemo v1: gzip over UTF-8 JSON. Row identity is portable and never uses
 * numeric IDs supplied by the source installation.
 */
final class DemoPacote
{
    public const COMPLETO = 'full_demo_plus_user';
    public const USUARIO = 'user_only';
    public const MAX_ARQUIVO = 16 * 1024 * 1024;
    private const MAX_JSON = 48 * 1024 * 1024;
    private const MAX_MIDIA = 8 * 1024 * 1024;
    private const TABELAS = [
        'layouts' => ['id language modulo', 'nome html css framework_css', 'id_usuarios', 'paginas'],
        'componentes' => ['id language modulo', 'nome html css framework_css', 'id_usuarios', 'paginas'],
        'paginas' => ['id language', 'nome caminho layout_id html css framework_css', 'id_usuarios', 'paginas'],
        'modulos' => ['id language', 'nome titulo', 'id_usuarios', 'modulos'],
        'forms' => ['id language', 'name description fields_schema', 'id_users', 'cadastros'],
    ];
    private const MIME = [
        'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
        'gif' => 'image/gif', 'webp' => 'image/webp', 'avif' => 'image/avif',
        'mp3' => 'audio/mpeg', 'ogg' => 'audio/ogg', 'mp4' => 'video/mp4', 'webm' => 'video/webm',
        'pdf' => 'application/pdf',
    ];

    private static function colunas(string $tabela): array
    {
        [$chave, $campos] = self::TABELAS[$tabela];
        return explode(' ', "$chave $campos");
    }

    private static function linhas(PDO $banco, string $tabela): iterable
    {
        $pk = 'id_' . $tabela;
        $where = "status = 'A'";
        if ($tabela === 'paginas') $where .= " AND tipo = 'pagina' AND (modulo IS NULL OR modulo = '')";
        if ($tabela === 'modulos') $where .= " AND (plugin IS NULL OR plugin = '')";
        if ($tabela === 'layouts' || $tabela === 'componentes') $where .= " AND (modulo IS NULL OR modulo = '')";
        $campos = implode(',', self::colunas($tabela));
        $modificado = $tabela === 'modulos' ? '0 AS user_modified' : 'user_modified';
        yield from $banco->query("SELECT $pk, $campos, $modificado FROM $tabela WHERE $where ORDER BY $pk");
    }

    private static function hashLinha(string $tabela, array $linha): string
    {
        return hash('sha256', self::json(array_intersect_key($linha, array_flip(self::colunas($tabela)))));
    }

    private static function identidade(string $tabela, array $campos): string
    {
        return self::json(array_map(static fn($campo) => strtolower($campos[$campo] ?? ''),
            explode(' ', self::TABELAS[$tabela][0])));
    }

    public static function registrarSemente(PDO $banco): void
    {
        $banco->exec('CREATE TABLE _c2f_demo_seed_hashes (tabela TEXT NOT NULL, registro TEXT NOT NULL,
            sha256 TEXT NOT NULL, PRIMARY KEY (tabela, registro))');
        $gravar = $banco->prepare('INSERT INTO _c2f_demo_seed_hashes VALUES (?, ?, ?)');
        foreach (self::TABELAS as $tabela => $_) {
            foreach (self::linhas($banco, $tabela) as $linha) {
                $gravar->execute([$tabela, self::identidade($tabela, $linha), self::hashLinha($tabela, $linha)]);
            }
        }
    }

    public static function coletar(PDO $banco, PDO $semente, string $pasta): array
    {
        $semente->exec('PRAGMA query_only=ON');
        $dados = [];
        $temHashes = (bool)$semente->query("SELECT 1 FROM sqlite_master WHERE name='_c2f_demo_seed_hashes'")->fetchColumn();
        foreach (self::TABELAS as $tabela => $_) {
            $hashes = [];
            if ($temHashes) {
                $consulta = $semente->prepare('SELECT registro, sha256 FROM _c2f_demo_seed_hashes WHERE tabela=?');
                $consulta->execute([$tabela]);
                $hashes = $consulta->fetchAll(PDO::FETCH_KEY_PAIR);
            } else {
                foreach (self::linhas($semente, $tabela) as $linha) {
                    $hashes[self::identidade($tabela, $linha)] = self::hashLinha($tabela, $linha);
                }
            }
            foreach (self::linhas($banco, $tabela) as $linha) {
                $original = $hashes[self::identidade($tabela, $linha)] ?? '';
                $editado = !empty($linha['user_modified']) || !hash_equals($original, self::hashLinha($tabela, $linha));
                $dados[$tabela][] = [
                    'origem' => $editado ? 'user' : 'seed',
                    'campos' => array_intersect_key($linha, array_flip(self::colunas($tabela))),
                ];
            }
        }

        $midias = [];
        $total = 0;
        if (is_dir($pasta)) {
            $arquivos = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($pasta, FilesystemIterator::SKIP_DOTS));
            foreach ($arquivos as $arquivo) {
                if ($arquivo->isLink() || !$arquivo->isFile()) continue;
                $relativo = str_replace('\\', '/', substr($arquivo->getPathname(), strlen(rtrim($pasta, '/\\')) + 1));
                if (!self::mimeEsperado($relativo)) continue;
                if ($arquivo->getSize() > self::MAX_MIDIA || ($total += $arquivo->getSize()) > self::MAX_ARQUIVO) {
                    throw new LengthException('DEMO_PACKAGE_SIZE');
                }
                $bytes = file_get_contents($arquivo->getPathname(), false, null, 0, self::MAX_MIDIA + 1);
                if ($bytes === false) throw new RuntimeException('DEMO_PACKAGE_MEDIA_READ');
                self::validarMidia($relativo, $bytes);
                $midias[$relativo] = base64_encode($bytes);
            }
        }
        ksort($midias);
        return ['manifesto' => ['formato' => 'c2fdemo', 'versao' => 1, 'escopo' => self::COMPLETO],
            'dados' => $dados, 'midias' => $midias];
    }

    public static function selecionar(array $pacote, string $escopo): array
    {
        self::validarEscopo($escopo);
        if ($escopo === self::USUARIO) {
            foreach ($pacote['dados'] as &$registros) {
                $registros = array_values(array_filter($registros, static fn($r) => $r['origem'] === 'user'));
            }
            unset($registros);
            $pacote['manifesto']['escopo'] = self::USUARIO;
        }
        return $pacote;
    }

    public static function previa(array $pacote): array
    {
        $previa = [];
        foreach ([self::COMPLETO, self::USUARIO] as $escopo) {
            $selecionado = self::selecionar($pacote, $escopo);
            $resumo = array_fill_keys(['paginas', 'modulos', 'cadastros', 'arquivos'], ['total' => 0, 'exemplos' => []]);
            foreach ($selecionado['dados'] as $tabela => $registros) {
                $grupo = self::TABELAS[$tabela][3];
                $resumo[$grupo]['total'] += count($registros);
                foreach ($registros as $registro) {
                    if (count($resumo[$grupo]['exemplos']) >= 3) break;
                    $campos = $registro['campos'];
                    $resumo[$grupo]['exemplos'][] = $campos['nome'] ?? $campos['name'] ?? $campos['id'];
                }
            }
            $resumo['arquivos'] = ['total' => count($selecionado['midias']),
                'exemplos' => array_slice(array_keys($selecionado['midias']), 0, 3)];
            $previa[$escopo] = $resumo;
        }
        $previa['escopo'] = $pacote['manifesto']['escopo'];
        return $previa;
    }

    private static function json(array $dados): string
    {
        return json_encode($dados, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public static function exportar(array $pacote, string $escopo): string
    {
        $selecionado = self::selecionar($pacote, $escopo);
        $json = self::json($selecionado);
        if (strlen($json) > self::MAX_JSON) throw new LengthException('DEMO_PACKAGE_SIZE');
        $gzip = gzencode($json, 4);
        if ($gzip === false || strlen($gzip) > self::MAX_ARQUIVO) throw new LengthException('DEMO_PACKAGE_SIZE');
        hook_do_action('demo', 'pacote.exportar', $selecionado['manifesto'], self::previa($selecionado));
        return $gzip;
    }

    private static function validarEscopo(string $escopo): void
    {
        if (!in_array($escopo, [self::COMPLETO, self::USUARIO], true)) throw new UnexpectedValueException('DEMO_PACKAGE_SCOPE');
    }

    private static function validarChaves(array $objeto, array $chaves): void
    {
        if (count($objeto) !== count($chaves) || array_diff($chaves, array_keys($objeto))) {
            throw new UnexpectedValueException('DEMO_PACKAGE_SCHEMA');
        }
    }

    public static function ler(string $bytes): array
    {
        if (strlen($bytes) > self::MAX_ARQUIVO) throw new LengthException('DEMO_PACKAGE_SIZE');
        $json = @gzdecode($bytes, self::MAX_JSON);
        if ($json === false) throw new UnexpectedValueException('DEMO_PACKAGE_GZIP');
        if (substr_count($json, ',') + substr_count($json, '[') + substr_count($json, '{') > 250000) {
            throw new LengthException('DEMO_PACKAGE_SIZE');
        }
        $pacote = json_decode($json, true, 16, JSON_THROW_ON_ERROR);
        if (!is_array($pacote)) throw new UnexpectedValueException('DEMO_PACKAGE_SCHEMA');
        self::validarChaves($pacote, ['manifesto', 'dados', 'midias']);
        foreach ($pacote as $objeto) {
            if (!is_array($objeto)) throw new UnexpectedValueException('DEMO_PACKAGE_SCHEMA');
        }
        $manifesto = $pacote['manifesto'];
        self::validarChaves($manifesto, ['formato', 'versao', 'escopo']);
        if ($manifesto['formato'] !== 'c2fdemo' || $manifesto['versao'] !== 1 || !is_string($manifesto['escopo'])) {
            throw new UnexpectedValueException('DEMO_PACKAGE_SCHEMA');
        }
        self::validarEscopo($manifesto['escopo']);
        $total = 0;
        foreach ($pacote['dados'] as $tabela => $registros) {
            if (!isset(self::TABELAS[$tabela]) || !is_array($registros) || !array_is_list($registros)
                || ($total += count($registros)) > 10000) {
                throw new UnexpectedValueException('DEMO_PACKAGE_TABLE');
            }
            $identidades = [];
            foreach ($registros as $registro) {
                $chave = self::validarRegistro($tabela, $registro, $manifesto['escopo']);
                if (isset($identidades[$chave])) throw new UnexpectedValueException('DEMO_PACKAGE_DUPLICATE');
                $identidades[$chave] = true;
            }
        }
        $total = 0;
        foreach ($pacote['midias'] as $nome => $codificado) {
            $arquivo = is_string($codificado) ? base64_decode($codificado, true) : false;
            if (!is_string($nome) || $arquivo === false || ($total += strlen($arquivo)) > self::MAX_ARQUIVO) {
                throw new UnexpectedValueException('DEMO_PACKAGE_MEDIA');
            }
            self::validarMidia($nome, $arquivo);
        }
        return $pacote;
    }

    private static function validarRegistro(string $tabela, mixed $registro, string $escopo): string
    {
        if (!is_array($registro)) throw new UnexpectedValueException('DEMO_PACKAGE_SCHEMA');
        self::validarChaves($registro, ['origem', 'campos']);
        if (!in_array($registro['origem'], ['seed', 'user'], true) || !is_array($registro['campos'])
            || ($escopo === self::USUARIO && $registro['origem'] !== 'user')) {
            throw new UnexpectedValueException('DEMO_PACKAGE_SCHEMA');
        }
        $campos = $registro['campos'];
        self::validarChaves($campos, self::colunas($tabela));
        foreach ($campos as $coluna => $valor) {
            if ($valor === null && !in_array($coluna, ['id', 'language', 'nome', 'name', 'caminho'], true)) continue;
            if (!is_string($valor) || str_contains($valor, "\0") || strlen($valor) > 1024 * 1024) {
                throw new UnexpectedValueException('DEMO_PACKAGE_FIELD');
            }
            if (in_array($coluna, ['id', 'language', 'modulo', 'layout_id'], true)
                && !(in_array($coluna, ['modulo', 'layout_id'], true) && $valor === '')
                && !preg_match('~\A[a-z0-9][a-z0-9_.-]{0,99}\z~iD', $valor)) {
                throw new UnexpectedValueException('DEMO_PACKAGE_ID');
            }
            if ($coluna === 'caminho' && !preg_match('~\A(?:/|[a-z0-9][a-z0-9_-]*(?:/[a-z0-9][a-z0-9_-]*)*/?)\z~iD', $valor)) {
                throw new UnexpectedValueException('DEMO_PACKAGE_ROUTE');
            }
            if ($coluna === 'framework_css' && !in_array($valor, ['', 'tailwindcss', 'fomantic-ui'], true)) {
                throw new UnexpectedValueException('DEMO_PACKAGE_CSS_FRAMEWORK');
            }
            if (in_array($coluna, ['nome', 'name', 'titulo', 'description'], true)
                && (strpbrk($valor, '<>') !== false || str_contains($valor, '[['))) {
                throw new UnexpectedValueException('DEMO_PACKAGE_TEXT');
            }
            if ($coluna === 'fields_schema') self::formulario($valor);
        }
        return self::identidade($tabela, $campos);
    }

    private static function mimeEsperado(string $nome): ?string
    {
        if (strlen($nome) > 512 || !preg_match('~\A(?:[\pL\pN][\pL\pN _-]{0,99}/)*[\pL\pN][\pL\pN _-]{0,179}\.[a-zA-Z0-9]+\z~uD', $nome)) {
            return null;
        }
        if (preg_match('~(?:\A|/)(?:con|prn|aux|nul|com[1-9]|lpt[1-9])(?:[./]|\z)| (?:/|\.)~iD', $nome)) {
            return null;
        }
        return self::MIME[strtolower(pathinfo($nome, PATHINFO_EXTENSION))] ?? null;
    }

    private static function validarMidia(string $nome, string $bytes): void
    {
        $mime = self::mimeEsperado($nome);
        if (!$mime || $bytes === '' || strlen($bytes) > self::MAX_MIDIA || preg_match('~<\?(?:php\b|=)~i', $bytes)) {
            throw new UnexpectedValueException('DEMO_PACKAGE_MEDIA');
        }
        if (str_starts_with($mime, 'image/')) {
            $real = @getimagesizefromstring($bytes)['mime'] ?? null;
        } else {
            $real = class_exists(finfo::class) ? (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes) : null;
        }
        if ($real !== $mime) throw new UnexpectedValueException('DEMO_PACKAGE_MEDIA_MIME');
    }

    private static function formulario(string $json): array
    {
        $schema = json_decode($json, true, 16, JSON_THROW_ON_ERROR);
        if (!is_array($schema) || !is_array($schema['fields'] ?? null) || !array_is_list($schema['fields'])) {
            throw new UnexpectedValueException('DEMO_PACKAGE_FORM');
        }
        // Email routing belongs to the target installation. Form fields and local
        // redirects remain portable.
        $schema = array_intersect_key($schema, array_flip(['fields', 'field_name', 'field_email', 'redirects']));
        array_walk_recursive($schema, static function ($valor): void {
            if (is_string($valor) && (strpbrk($valor, '<>') !== false || str_contains($valor, '[['))) {
                throw new UnexpectedValueException('DEMO_PACKAGE_FORM');
            }
        });
        foreach ($schema['fields'] as $campo) {
            if (!is_array($campo) || !is_string($campo['type'] ?? null) || !is_string($campo['name'] ?? null)
                || !preg_match('~\A[a-zA-Z][a-zA-Z0-9_-]{0,63}\z~D', $campo['name'])) {
                throw new UnexpectedValueException('DEMO_PACKAGE_FORM');
            }
        }
        foreach (['success', 'error'] as $evento) {
            if (!isset($schema['redirects'][$evento])) continue;
            $path = $schema['redirects'][$evento]['path'] ?? null;
            if (!is_string($path) || !preg_match('~\A/?(?:[a-zA-Z0-9_-]+/)*[a-zA-Z0-9_-]*\z~D', $path)) {
                throw new UnexpectedValueException('DEMO_PACKAGE_FORM');
            }
        }
        return $schema;
    }

    private static function executar(PDO|mysqli $banco, string $sql, array $valores): ?array
    {
        $stmt = $banco->prepare($sql);
        try {
            $stmt->execute($valores);
            if (!str_starts_with($sql, 'SELECT ')) return null;
            if ($stmt instanceof PDOStatement) return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
            return $stmt->get_result()->fetch_assoc();
        } finally {
            if ($stmt instanceof PDOStatement) $stmt->closeCursor();
            else $stmt->close();
        }
    }

    private static function conteudoHtml(string $html, bool $layout = false): string
    {
        // Untrusted packages carry authoring markup. Gestor directives and active
        // content can resolve against the destination's privileged context.
        $corpo = 'demo-corpo-' . bin2hex(random_bytes(12));
        if ($layout) $html = str_replace('@[[pagina#corpo]]@', $corpo, $html);
        $html = preg_replace('/@?\[\[.*?\]\]@?/s', '', $html);
        $doc = new DOMDocument();
        $doc->loadHTML('<?xml encoding="UTF-8"><body>' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $body = $doc->getElementsByTagName('body')->item(0);
        $tags = explode(' ', 'a abbr article aside b blockquote br caption code dd del details div dl dt em figcaption figure footer h1 h2 h3 h4 h5 h6 header hr i img li main mark nav ol p picture pre s section small span strong sub summary sup table tbody td th thead tr u ul video audio source');
        $atributos = explode(' ', 'alt class controls colspan height href id loading loop muted open poster preload rel role rowspan src title width');
        $xpath = new DOMXPath($doc);
        foreach ($xpath->query('.//comment() | .//processing-instruction()', $body) as $no) $no->parentNode->removeChild($no);
        foreach ($xpath->query('.//*', $body) as $elemento) {
            if (!in_array($elemento->tagName, $tags, true)) {
                $elemento->parentNode?->removeChild($elemento);
                continue;
            }
            foreach (iterator_to_array($elemento->attributes) as $attr) {
                $nome = $attr->name;
                $valor = $attr->value;
                $urlInvalida = in_array($nome, ['href', 'src', 'poster'], true)
                    && (!preg_match('~\A(?:https://|/(?!/)|#|[a-z0-9_.-]+(?:/|\z))~iD', $valor)
                        || preg_match('~[\x00-\x20\\\\<>]~', $valor));
                if ($urlInvalida || str_contains($valor, $corpo)
                    || (!in_array($nome, $atributos, true) && !str_starts_with($nome, 'aria-'))) {
                    $elemento->removeAttributeNode($attr);
                }
            }
        }
        $saida = '';
        foreach ($body->childNodes as $no) $saida .= $doc->saveHTML($no);
        $saida = preg_replace('/@?\[\[.*?\]\]@?/s', '', $saida);
        if (!$layout) return $saida;
        if (!str_contains($saida, $corpo)) $saida .= $corpo;
        $saida = str_replace($corpo, '@[[pagina#corpo]]@', $saida);
        return '<!doctype html><html><head><!-- pagina#titulo --><!-- pagina#css --><!-- pagina#js --></head>'
            . '<body>' . $saida . '</body></html>';
    }

    private static function importarRegistro(PDO|mysqli $banco, string $tabela, array $registro, int $autor): bool
    {
        [$chaves, , $dono] = self::TABELAS[$tabela];
        $campos = $registro['campos'];
        $identidade = array_intersect_key($campos, array_flip(explode(' ', $chaves)));
        $where = implode(' AND ', array_map(static fn($c) => "COALESCE($c,'')=COALESCE(?,'')", array_keys($identidade)));
        $pk = 'id_' . $tabela;
        $atual = self::executar($banco, "SELECT * FROM $tabela WHERE $where", array_values($identidade));
        if ($atual && $registro['origem'] === 'seed') return false;
        if ($tabela === 'modulos') {
            // Preserve the descriptor without activating a module or granting permissions.
            if ($atual && !empty($atual['plugin'])) return false;
            if (!$atual) $campos['status'] = 'I';
        }
        if ($tabela === 'paginas') {
            if ($atual && ($atual['tipo'] !== 'pagina' || !empty($atual['modulo']))) {
                throw new UnexpectedValueException('DEMO_PACKAGE_PROTECTED');
            }
            $semBarra = rtrim($campos['caminho'], '/');
            $campos['caminho'] = $semBarra . '/';
            $rota = self::executar($banco, 'SELECT id_paginas FROM paginas WHERE caminho IN (?,?) AND language=? AND id<>?',
                [$semBarra, $campos['caminho'], $campos['language'], $campos['id']]);
            if ($rota) throw new UnexpectedValueException('DEMO_PACKAGE_ROUTE_CONFLICT');
            $campos['tipo'] = 'pagina';
            if (!$atual) $campos['sem_permissao'] = 1;
        }
        if ($tabela === 'layouts' || $tabela === 'componentes') {
            if (!empty($campos['modulo'])) throw new UnexpectedValueException('DEMO_PACKAGE_PROTECTED');
        }
        if ($tabela === 'layouts' && $atual && self::executar($banco,
            "SELECT id_paginas FROM paginas WHERE layout_id=? AND language=? AND tipo<>'pagina'",
            [$campos['id'], $campos['language']])) {
            throw new UnexpectedValueException('DEMO_PACKAGE_PROTECTED');
        }
        if (isset($campos['html'])) $campos['html'] = self::conteudoHtml($campos['html'], $tabela === 'layouts');
        if (isset($campos['fields_schema'])) $campos['fields_schema'] = self::json(self::formulario($campos['fields_schema']));
        if (isset($campos['css'])) {
            $campos['css'] = preg_replace('~@import\s+["\x27]tailwindcss["\x27]\s*;~i', '', $campos['css']);
            if (preg_match('~<\s*/\s*style\b|\\\\|@(?:import|reference|config|plugin|source)\b|\bsource\s*\(~i', $campos['css'])) {
                throw new UnexpectedValueException('DEMO_PACKAGE_CSS');
            }
        }
        if (array_key_exists('framework_css', $campos)) {
            $campos['css_compiled'] = null;
            $campos['css_precompiled'] = null;
            $campos['css_source_hash'] = null;
        }
        if ($tabela !== 'modulos') $campos['user_modified'] = 1;
        $campos[$dono] = $autor;
        if ($atual) {
            $atualizar = implode(',', array_map(static fn($c) => "$c=?", array_keys($campos)));
            self::executar($banco, "UPDATE $tabela SET $atualizar WHERE $pk=?", [...array_values($campos), $atual[$pk]]);
        } else {
            $colunas = implode(',', array_keys($campos));
            $valores = implode(',', array_fill(0, count($campos), '?'));
            self::executar($banco, "INSERT INTO $tabela ($colunas) VALUES ($valores)", array_values($campos));
        }
        return true;
    }

    public static function importar(PDO|mysqli $banco, string $pasta, string $bytes, string $escopo, int $autor): array
    {
        $pacote = self::ler($bytes);
        if ($escopo === self::COMPLETO && $pacote['manifesto']['escopo'] === self::USUARIO) {
            throw new UnexpectedValueException('DEMO_PACKAGE_SCOPE');
        }
        $pacote = self::selecionar($pacote, $escopo);
        if ($autor < 1 || !self::executar($banco, "SELECT id_usuarios FROM usuarios WHERE id_usuarios=? AND status='A'", [$autor])) {
            throw new UnexpectedValueException('DEMO_PACKAGE_AUTHOR');
        }
        $contexto = ['manifesto' => $pacote['manifesto'], 'autor' => $autor, 'previa' => self::previa($pacote)];
        hook_do_action('demo', 'pacote.importar.antes', $contexto);
        $gravados = [];
        $resultado = ['registros' => 0, 'arquivos' => 0, 'css' => []];
        if ($banco instanceof PDO) $banco->beginTransaction();
        else $banco->begin_transaction();
        try {
            foreach (self::TABELAS as $tabela => $_) {
                foreach ($pacote['dados'][$tabela] ?? [] as $registro) {
                    if (self::importarRegistro($banco, $tabela, $registro, $autor)) {
                        $resultado['registros']++;
                        if (($registro['campos']['framework_css'] ?? null) === 'tailwindcss') {
                            $resultado['css'][$tabela][$registro['campos']['id']] = true;
                        }
                    }
                }
            }
            foreach ($pacote['midias'] as $nome => $codificado) {
                $arquivo = self::destinoMidia($pasta, $nome);
                $conteudo = base64_decode($codificado, true);
                $fp = @fopen($arquivo, 'xb');
                if ($fp === false) {
                    if (!is_link($arquivo) && is_file($arquivo) && filesize($arquivo) === strlen($conteudo)
                        && hash_file('sha256', $arquivo) === hash('sha256', $conteudo)) continue;
                    throw new UnexpectedValueException('DEMO_PACKAGE_MEDIA_CONFLICT');
                }
                $gravados[] = $arquivo;
                try {
                    if (fwrite($fp, $conteudo) !== strlen($conteudo) || !fflush($fp)) {
                        throw new RuntimeException('DEMO_PACKAGE_MEDIA_WRITE');
                    }
                } finally {
                    fclose($fp);
                }
                $resultado['arquivos']++;
            }
            $banco->commit();
        } catch (Throwable $e) {
            try {
                $banco->rollback();
            } finally {
                foreach ($gravados as $arquivo) unlink($arquivo);
            }
            throw $e;
        }
        hook_do_action('demo', 'pacote.importar.depois', $contexto, $resultado);
        return $resultado;
    }

    private static function destinoMidia(string $pasta, string $nome): string
    {
        $base = realpath($pasta);
        if ($base === false || !is_dir($base)) throw new RuntimeException('DEMO_PACKAGE_MEDIA_ROOT');
        $segmentos = explode('/', $nome);
        $arquivo = array_pop($segmentos);
        foreach ($segmentos as $segmento) {
            $base .= DIRECTORY_SEPARATOR . $segmento;
            if (is_link($base) || (!is_dir($base) && !mkdir($base, 0755) && !is_dir($base)) || realpath($base) !== $base) {
                throw new UnexpectedValueException('DEMO_PACKAGE_MEDIA_PATH');
            }
        }
        return $base . DIRECTORY_SEPARATOR . $arquivo;
    }
}

function demo_pacote_recompilar(array $recursos, string $raiz, ?string $env = null): bool
{
    if (!$recursos) return true;
    $script = __DIR__ . '/../controladores/agents/arquitetura/css-regenerar.php';
    $php = in_array(PHP_SAPI, ['cli', 'cli-server'], true)
        ? PHP_BINARY : PHP_BINDIR . '/php' . (PHP_OS_FAMILY === 'Windows' ? '.exe' : '');
    if (!function_exists('proc_open') || !is_file($php) || !is_file($script)) return false;
    $lock = fopen(sys_get_temp_dir() . '/c2f-demo-css-' . hash('sha256', $raiz) . '.lock', 'c');
    if (!$lock) return false;
    try {
        if (!flock($lock, LOCK_EX | LOCK_NB)) return false;
        $base = [$php, $script, '--gestor=' . $raiz];
        if ($env && is_file($env)) $base[] = '--env=' . $env;
        $sink = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
        foreach ($recursos as $tabela => $ids) {
            foreach (array_keys($ids) as $id) {
                $processo = proc_open([...$base, '--tipo=' . $tabela, '--id=' . $id],
                    [0 => ['file', $sink, 'r'], 1 => ['file', $sink, 'w'], 2 => ['file', $sink, 'w']], $pipes);
                if (!is_resource($processo) || proc_close($processo) !== 0) return false;
            }
        }
        return true;
    } finally {
        fclose($lock);
    }
}

function demo_pacote_exportacao_http(string $operacao): never
{
    global $_BANCO, $_GESTOR;
    try {
        $semente = demo_sqlite_abrir($_GESTOR['demo-seed']);
        $pacote = DemoPacote::coletar($_BANCO['conexao'], $semente, $_GESTOR['contents-path']);
        if ($operacao === 'package-preview') {
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode(DemoPacote::previa($pacote), JSON_THROW_ON_ERROR);
        } else {
            $bytes = DemoPacote::exportar($pacote, (string)($_GET['scope'] ?? ''));
            header('Content-Type: application/octet-stream');
            header('Content-Disposition: attachment; filename="conn2flow.c2fdemo"');
            echo $bytes;
        }
        exit;
    } catch (LengthException) {
        demo_responder(413);
    } catch (UnexpectedValueException | JsonException) {
        demo_responder(422);
    } catch (Throwable $error) {
        error_log('Conn2Flow Demo package: ' . $error->getMessage());
        demo_responder(503);
    }
}

function demo_pacote_dialogo(string $modo, string $url): string
{
    $html = gestor_componente(['id' => 'demo-package', 'modulo' => 'dashboard']);
    if (!$html) return '';
    require_once __DIR__ . '/controles.php';
    controles_incluir();
    $escapar = static fn($valor) => htmlspecialchars((string)$valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $valores = [
        '#mode#' => $modo, '#url#' => $escapar($url),
        '#hide-upload#' => $modo === 'export' ? 'hidden' : '',
        '#title#' => $escapar(gestor_variaveis(['id' => 'demo-' . $modo, 'modulo' => 'dashboard'])),
    ];
    foreach (['close', 'file', 'full', 'full-text', 'user', 'user-text', 'user-scope', 'choose', 'pages', 'modules',
        'records', 'media', 'loading', 'error', 'done', 'css'] as $sufixo) {
        $valores['#' . $sufixo . '#'] = $escapar(gestor_variaveis(['id' => 'demo-package-' . $sufixo, 'modulo' => 'dashboard']));
    }
    gestor_pagina_javascript_incluir(['tipo' => 'demo-package', 'modulo_id' => 'dashboard',
        'asset_version' => gestor_modulo_asset_version('dashboard')]);
    return strtr($html, $valores);
}
