<?php
declare(strict_types=1);

/**
 * Instalação descartável do Gestor para provar o cadastro pelo ESCRITOR REAL (REQ-374, reutilizável na REQ-385).
 *
 * Sobe `php -S` com o `gestor.php` desta árvore, banco SQLite em arquivo (migrações + sementes do Core,
 * pelo `demo:build-sqlite`), `.env` próprio em `gestor/autenticacoes/<host>.invalid/`, chaves RSA geradas
 * na hora, logs e sessões no diretório temporário. O teste só fala HTTP: nenhuma linha é inserida por PDO,
 * que aqui serve apenas para LER o resultado (conexão `query_only`).
 *
 * Isolamento: e-mail desligado (`EMAIL_ACTIVE=false`), sem captcha, funções de rede de saída desabilitadas
 * no processo servidor, e `CadastroHttpIsoladoRouter.php` recusa atender se o banco não for o SQLite daqui.
 *
 * Uso:
 *   $app = CadastroHttpIsolado::iniciar(['SIGNUP_PUBLIC_ENABLED' => 'true']);
 *   $ana = $app->visitante('198.51.100.10');          // cookies e IP próprios
 *   $r = $ana->cadastrar(['nome' => 'Ana', 'email' => 'ana@example.invalid', 'senha' => '...']);
 *   $app->env(['SIGNUP_PUBLIC_ENABLED' => 'false']);  // vale na requisição seguinte
 *   $app->consultar('SELECT ...', [...]);
 *   $app->encerrar();                                  // sempre em finally/tearDown
 *
 * Processo derrubado à força não chega ao `encerrar()`: a execução seguinte remove o que ele deixou (`recolher()`).
 *
 * Um IP cria uma conta (`ACESSOS_MAXIMO_CADASTROS_SIGNUP=1`, padrão do Core): use um visitante por pessoa.
 */
final class CadastroHttpIsolado
{
    /** Semente já construída nesta execução, para copiar em vez de migrar de novo a cada teste. */
    private static ?string $semente = null;

    public readonly string $host;
    public readonly string $workspace;
    private string $auth;
    private string $banco;
    private int $porta = 0;
    /** @var resource|null */
    private $processo = null;
    /** @var resource|null Trava que prova que a instalação tem dono vivo; o sistema a solta quando o processo morre. */
    private $emUso = null;
    private array $env;

    private function __construct(array $env)
    {
        $id = bin2hex(random_bytes(6));
        $this->host = 'cadastro-' . $id . '.invalid';
        $this->workspace = self::normalizar((string)realpath(sys_get_temp_dir())) . '/c2f-cadastro-' . $id;
        $this->auth = self::normalizar(CONN2FLOW_GESTOR_ROOT) . '/autenticacoes/' . $this->host;
        $this->banco = $this->workspace . '/banco.sqlite';
        $this->env = $env + [
            'DB_CONNECTION' => 'sqlite',
            'DB_DATABASE' => $this->banco,
            'LANGUAGE_DEFAULT' => 'pt-br',
            'LANGUAGES' => 'pt-br,en',
            'OPENSSL_PASSWORD' => 'somente-teste',
            'USUARIO_HASH_PASSWORD' => 'somente-teste',
            'EMAIL_ACTIVE' => 'false',
            'CAPTCHA_PROVIDER' => 'none',
            'USUARIO_RECAPTCHA_ACTIVE' => 'false',
        ];
    }

    /**
     * @param array<string,string> $env Chaves extras do `.env`. Sem `SIGNUP_PUBLIC_ENABLED`, vale o padrão fechado.
     * @param callable|null $preparar `fn(PDO $banco, string $workspace): void`, antes de o servidor subir: só recursos
     *                                de autoria (página, operação) e a senha do operador. Nunca contas ou convites.
     *                                Um `$workspace/preludio.php` gravado aqui é carregado pelo roteador antes do Core
     *                                (ex.: função sentinela de um hook registrado no banco).
     */
    public static function iniciar(array $env = [], ?callable $preparar = null): self
    {
        self::recolher();
        $app = new self($env);
        register_shutdown_function(static fn() => $app->encerrar());
        try {
            mkdir($app->workspace . '/logs', 0700, true);
            copy(self::semente(), $app->banco);
            if ($preparar !== null) $preparar(new PDO('sqlite:' . $app->banco, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]), $app->workspace);
            mkdir($app->auth . '/chaves/gestor', 0700, true);
            $app->emUso = fopen($app->auth . '/.em-uso', 'c');
            flock($app->emUso, LOCK_EX);
            $app->chaves();
            $app->env([]);
            $app->subir();
        } catch (Throwable $erro) {
            $app->encerrar();
            throw $erro;
        }

        return $app;
    }

    /** Altera o `.env` da instalação; `null` remove a chave. O Core relê o arquivo a cada requisição. */
    public function env(array $alteracoes): void
    {
        $this->env = array_filter($alteracoes + $this->env, static fn($valor) => $valor !== null);
        $linhas = '';
        foreach ($this->env as $chave => $valor) {
            $linhas .= $chave . '="' . $valor . "\"\n";
        }
        file_put_contents($this->auth . '/.env', $linhas, LOCK_EX);
    }

    /** Caminho do SQLite, para chamar uma biblioteca do Core com relógio controlado sobre esta instalação. */
    public function banco(): string
    {
        return $this->banco;
    }

    /**
     * Semeia operações, concessões, variáveis e o HTML das páginas de um módulo que já estão em `resources/` e ainda não foram compiladas em
     * `db/data`. Depois da compilação não faz nada.
     */
    public static function recursosPendentes(PDO $banco, string $modulo): void
    {
        $ler = static fn(string $arquivo) => json_decode((string)file_get_contents(CONN2FLOW_GESTOR_ROOT . $arquivo), true);
        $existe = static function (string $sql, array $valores) use ($banco): bool {
            $consulta = $banco->prepare($sql);
            $consulta->execute($valores);
            return $consulta->fetchColumn() !== false;
        };
        $doModulo = [];
        foreach (['pt-br', 'en'] as $idioma) {
            foreach ($ler("/resources/$idioma/module_operations.json") as $operacao) {
                if ($operacao['modulo_id'] !== $modulo) continue;
                $doModulo[$operacao['id']] = true;
                if ($existe('SELECT 1 FROM modulos_operacoes WHERE id = ? AND language = ?', [$operacao['id'], $idioma])) continue;
                $banco->prepare('INSERT INTO modulos_operacoes (modulo_id, nome, id, operacao, status, language, versao) VALUES (?, ?, ?, ?, ?, ?, 1)')
                    ->execute([$modulo, $operacao['nome'], $operacao['id'], $operacao['operacao'], $operacao['status'], $idioma]);
            }
            foreach ($ler("/modulos/$modulo/$modulo.json")['resources'][$idioma]['variables'] as $variavel) {
                $chave = [$modulo, $variavel['id'], $idioma];
                if ($existe('SELECT 1 FROM variaveis WHERE modulo = ? AND id = ? AND language = ?', $chave)) continue;
                $banco->prepare('INSERT INTO variaveis (modulo, id, language, valor, tipo) VALUES (?, ?, ?, ?, ?)')->execute([...$chave, $variavel['value'], 'string']);
            }
            foreach ($ler("/modulos/$modulo/$modulo.json")['resources'][$idioma]['pages'] ?? [] as $pagina) {
                $html = @file_get_contents(CONN2FLOW_GESTOR_ROOT . "/modulos/$modulo/resources/$idioma/pages/{$pagina['id']}/{$pagina['id']}.html");
                if ($html !== false) $banco->prepare('UPDATE paginas SET html = ? WHERE modulo = ? AND id = ? AND language = ?')->execute([$html, $modulo, $pagina['id'], $idioma]);
            }
        }
        foreach ($ler('/resources/user_profiles_modules_operations.json') as $concessao) {
            if (!isset($doModulo[$concessao['operacao']])
                || $existe('SELECT 1 FROM usuarios_perfis_modulos_operacoes WHERE perfil = ? AND operacao = ?', [$concessao['perfil'], $concessao['operacao']])) continue;
            $banco->prepare('INSERT INTO usuarios_perfis_modulos_operacoes (perfil, operacao) VALUES (?, ?)')->execute([$concessao['perfil'], $concessao['operacao']]);
        }
    }

    /** Cópia avulsa do banco migrado e semeado, sem servidor. Quem pede apaga. */
    public static function bancoAvulso(): string
    {
        $arquivo = self::normalizar((string)realpath(sys_get_temp_dir())) . '/c2f-cadastro-avulso-' . bin2hex(random_bytes(6)) . '.sqlite';
        copy(self::semente(), $arquivo);

        return $arquivo;
    }

    public function visitante(string $ip): CadastroHttpVisitante
    {
        return new CadastroHttpVisitante($this->host, $this->porta, $ip);
    }

    /** Leitura do banco da instalação. Escrita é recusada pelo próprio SQLite. */
    public function consultar(string $sql, array $parametros = []): array
    {
        $pdo = new PDO('sqlite:' . $this->banco, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('PRAGMA busy_timeout = 5000');
        $pdo->exec('PRAGMA query_only = ON');
        $consulta = $pdo->prepare($sql);
        $consulta->execute($parametros);

        return $consulta->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Totais das tabelas em que o cadastro escreve. @return array<string,int> */
    public function contagens(): array
    {
        $totais = [];
        foreach (['usuarios', 'tokens', 'usuarios_tokens', 'acessos'] as $tabela) {
            $totais[$tabela] = (int)$this->consultar("SELECT COUNT(*) AS total FROM $tabela")[0]['total'];
        }

        return $totais;
    }

    /** Conteúdo de um log do Core (`cadastro-publico`, ...) ou do servidor PHP (`servidor`). */
    public function log(string $nome): string
    {
        $arquivos = $nome === 'servidor' ? [$this->workspace . '/servidor.log'] : glob($this->workspace . "/logs/$nome-*.log");

        return implode('', array_map(static fn($arquivo) => (string)@file_get_contents($arquivo), $arquivos ?: []));
    }

    public function encerrar(): void
    {
        if (is_resource($this->processo)) {
            proc_terminate($this->processo);
            proc_close($this->processo);
        }
        $this->processo = null;
        if (is_resource($this->emUso)) fclose($this->emUso);
        $this->emUso = null;
        self::remover($this->auth);
        self::remover($this->workspace);
    }

    private function chaves(): void
    {
        // Configuração explícita: o PHP do Windows não acha o openssl.cnf padrão.
        $config = ['config' => CONN2FLOW_GESTOR_ROOT . '/demo-wasm/openssl.cnf'];
        $chave = openssl_pkey_new($config + ['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        if ($chave === false || !openssl_pkey_export($chave, $privada, $this->env['OPENSSL_PASSWORD'], $config)) {
            throw new RuntimeException('OpenSSL não gerou as chaves da instalação de teste: ' . openssl_error_string());
        }
        file_put_contents($this->auth . '/chaves/gestor/privada.key', $privada);
        file_put_contents($this->auth . '/chaves/gestor/publica.key', openssl_pkey_get_details($chave)['key']);
    }

    private function subir(): void
    {
        $reserva = stream_socket_server('tcp://127.0.0.1:0');
        $this->porta = (int)substr(strrchr((string)stream_socket_get_name($reserva, false), ':'), 1);
        fclose($reserva);

        // O Dotenv não sobrescreve variáveis já presentes: herdar um DB_* do terminal apontaria para outro banco.
        $ambiente = array_diff_key(getenv(), $this->env, array_flip(['DB_HOST', 'DB_USERNAME', 'DB_PASSWORD',
            'DEMO_MODE', 'SIGNUP_PUBLIC_ENABLED', 'SIGNUP_PLANOS_PERMITIDOS', 'AUTH_API_ALLOWED_PROFILES']));
        $ambiente['C2F_CADASTRO_HOST'] = $this->host;
        $ambiente['C2F_CADASTRO_WORKSPACE'] = $this->workspace;

        $saida = ['file', $this->workspace . '/servidor.log', 'a'];
        $this->processo = proc_open([PHP_BINARY, '-d', 'opcache.enable=0', '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', 'error_log=',
            '-d', 'disable_functions=mail,fsockopen,pfsockopen,stream_socket_client,curl_exec,curl_multi_exec',
            '-S', '127.0.0.1:' . $this->porta, __DIR__ . '/CadastroHttpIsoladoRouter.php'],
            [0 => ['pipe', 'r'], 1 => $saida, 2 => $saida], $pipes, $this->workspace, $ambiente) ?: null;
        if ($this->processo === null) throw new RuntimeException('php -S não iniciou');
        fclose($pipes[0]);

        for ($tentativa = 0; $tentativa < 100; $tentativa++) {
            $conexao = @stream_socket_client('tcp://127.0.0.1:' . $this->porta, $codigo, $mensagem, 0.2);
            if ($conexao) {
                fclose($conexao);
                return;
            }
            if (!proc_get_status($this->processo)['running']) break;
            usleep(50000);
        }
        throw new RuntimeException('php -S não respondeu: ' . $this->log('servidor'));
    }

    private static function semente(): string
    {
        if (self::$semente !== null && is_file(self::$semente)) return self::$semente;

        $pasta = self::normalizar((string)realpath(sys_get_temp_dir())) . '/c2f-cadastro-semente-' . bin2hex(random_bytes(6));
        mkdir($pasta, 0700);
        register_shutdown_function(static fn() => self::remover($pasta));
        $processo = proc_open([PHP_BINARY, 'cli/c2f.php', 'demo:build-sqlite', '--output=' . $pasta . '/seed.sqlite'],
            [0 => ['pipe', 'r'], 1 => ['file', $pasta . '/build.log', 'a'], 2 => ['file', $pasta . '/build.log', 'a']], $pipes, CONN2FLOW_ROOT);
        fclose($pipes[0]);
        if (proc_close($processo) !== 0) {
            throw new RuntimeException('demo:build-sqlite falhou: ' . file_get_contents($pasta . '/build.log'));
        }

        return self::$semente = $pasta . '/seed.sqlite';
    }

    /** Remove instalações desta fixture cujo dono morreu. Sem marca, com dono vivo ou recém-criada, não toca. */
    private static function recolher(): void
    {
        foreach (glob(self::normalizar(CONN2FLOW_GESTOR_ROOT) . '/autenticacoes/cadastro-*.invalid/.em-uso') ?: [] as $marca) {
            // Entre criar e travar o arquivo há um instante sem trava.
            if (time() - (int)@filemtime($marca) < 60 || !($arquivo = @fopen($marca, 'c'))) continue;
            $livre = flock($arquivo, LOCK_EX | LOCK_NB);
            fclose($arquivo);
            if (!$livre) continue;
            $id = substr(basename(dirname($marca)), strlen('cadastro-'), 12);
            try {
                @self::remover(self::normalizar((string)realpath(sys_get_temp_dir())) . '/c2f-cadastro-' . $id);
                @self::remover(dirname($marca));
            } catch (Throwable $erro) {
                // Outro processo recolheu primeiro, ou um servidor órfão ainda segura o arquivo: fica para a próxima.
            }
        }
    }

    private static function normalizar(string $caminho): string
    {
        return str_replace('\\', '/', $caminho);
    }

    /** Remove só diretórios criados por esta fixture. */
    private static function remover(string $pasta): void
    {
        if (!is_dir($pasta) || !preg_match('~/(c2f-cadastro-(semente-)?|cadastro-)[0-9a-f]{12}(\.invalid)?$~', $pasta)) return;
        $itens = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($pasta, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($itens as $item) {
            $item->isDir() && !$item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($pasta);
    }
}

/** Navegador mínimo: guarda cookies e chega ao Core com IP próprio. */
final class CadastroHttpVisitante
{
    /** @var array<string,string> */
    public array $cookies = [];

    public function __construct(private string $host, private int $porta, private string $ip)
    {
    }

    /** Visita uma rota. Só a ida e volta de verificação de cookie do Core é seguida, como o navegador faz. */
    public function get(string $rota): CadastroHttpResposta
    {
        $resposta = $this->requisitar('GET', $rota);
        if (str_contains($resposta->local, '/_gestor-cookie-verify/')) {
            $this->requisitar('GET', $resposta->local);
            $resposta = $this->requisitar('GET', $rota);
        }

        return $resposta;
    }

    /** @param array<string,string> $campos */
    public function post(string $rota, array $campos): CadastroHttpResposta
    {
        return $this->requisitar('POST', $rota, http_build_query($campos));
    }

    /** Chamada AJAX como a do `global.js`: marcador `ajax`, opção e CSRF no cabeçalho. @param array<string,string> $campos */
    public function ajax(string $rota, string $opcao, array $campos = [], string $csrf = '', string $metodo = 'POST'): CadastroHttpResposta
    {
        $campos += ['ajax' => 'sim', 'ajaxOpcao' => $opcao];
        $extras = ['X-Requested-With: XMLHttpRequest', 'X-CSRF-Token: ' . $csrf];

        return $metodo === 'GET'
            ? $this->requisitar('GET', $rota . '?' . http_build_query($campos), '', $extras)
            : $this->requisitar($metodo, $rota, http_build_query($campos), $extras);
    }

    /**
     * Abre o formulário e envia TODOS os campos ocultos que o Core emitiu (inclusive o CSRF da sessão).
     *
     * @param array<string,string|null> $campos Valores da pessoa; `null` retira um campo emitido (ex.: `_csrf_token`).
     */
    public function cadastrar(array $campos, string $rota = 'signup/'): CadastroHttpResposta
    {
        $formulario = $this->get($rota)->campos('_gestor-form-signup');
        if ($formulario === []) throw new RuntimeException('O Core não emitiu o formulário de cadastro em ' . $rota);
        if (isset($campos['email'])) $campos += ['email-2' => $campos['email']];
        if (isset($campos['senha'])) $campos += ['senha-2' => $campos['senha']];

        return $this->post($rota, array_filter($campos + $formulario, static fn($valor) => $valor !== null));
    }

    private function requisitar(string $metodo, string $rota, string $corpo = '', array $extras = []): CadastroHttpResposta
    {
        $pares = [];
        foreach ($this->cookies as $nome => $valor) $pares[] = $nome . '=' . $valor;
        $cabecalhos = ['Host: ' . $this->host, 'X-Forwarded-For: ' . $this->ip, 'Accept: text/html',
            'User-Agent: Conn2Flow teste isolado', 'Connection: close', ...$extras];
        if ($pares) $cabecalhos[] = 'Cookie: ' . implode('; ', $pares);
        if ($metodo === 'POST') $cabecalhos[] = 'Content-Type: application/x-www-form-urlencoded';
        $contexto = stream_context_create(['http' => ['method' => $metodo, 'header' => $cabecalhos, 'content' => $corpo,
            'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 60]]);
        $conexao = fopen('http://127.0.0.1:' . $this->porta . '/' . ltrim($rota, '/'), 'rb', false, $contexto);
        if ($conexao === false) throw new RuntimeException('Sem resposta de ' . $rota);
        $html = (string)stream_get_contents($conexao);
        $recebidos = stream_get_meta_data($conexao)['wrapper_data'];
        fclose($conexao);

        $status = 0;
        $local = '';
        foreach ($recebidos as $linha) {
            if (preg_match('~^HTTP/\S+ (\d{3})~', $linha, $m)) $status = (int)$m[1];
            if (preg_match('~^Location:\s*(.+)$~i', $linha, $m)) $local = trim($m[1]);
            if (preg_match('~^Set-Cookie:\s*([^=;\s]+)=([^;]*)(.*)$~i', $linha, $m)) {
                $expirado = $m[2] === '' || $m[2] === 'deleted' || preg_match('~max-age=0~i', $m[3]);
                if ($expirado) unset($this->cookies[$m[1]]);
                else $this->cookies[$m[1]] = $m[2];
            }
        }

        return new CadastroHttpResposta($status, $local, $html, $recebidos);
    }
}

final class CadastroHttpResposta
{
    public function __construct(public readonly int $status, public readonly string $local, public readonly string $html,
        public readonly array $cabecalhos = [])
    {
    }

    /** Valores de um cabeçalho, separados por `, `. */
    public function cabecalho(string $nome): string
    {
        $valores = [];
        foreach ($this->cabecalhos as $linha) {
            if (stripos($linha, $nome . ':') === 0) $valores[] = trim(substr($linha, strlen($nome) + 1));
        }

        return implode(', ', $valores);
    }

    public function json(): array
    {
        return json_decode($this->html, true, 512, JSON_THROW_ON_ERROR);
    }

    /** Token CSRF publicado em `gestor.csrfToken`. */
    public function csrf(): string
    {
        return preg_match('/"csrfToken":"([0-9a-f]+)"/', $this->html, $m) ? $m[1] : '';
    }

    /** Campos `name => value` do formulário com o `id` informado; vazio quando o formulário não existe. */
    public function campos(string $idFormulario): array
    {
        $dom = new DOMDocument();
        if ($this->html === '' || !@$dom->loadHTML('<?xml encoding="UTF-8">' . $this->html)) return [];
        $campos = [];
        foreach ((new DOMXPath($dom))->query('//form[@id="' . $idFormulario . '"]//input[@name]') as $campo) {
            if (!in_array($campo->getAttribute('type'), ['radio', 'checkbox', 'submit', 'button'], true)) {
                $campos[$campo->getAttribute('name')] = $campo->getAttribute('value');
            }
        }

        return $campos;
    }
}
