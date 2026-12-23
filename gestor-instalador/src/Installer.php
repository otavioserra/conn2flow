<?php

require_once __DIR__ . DIRECTORY_SEPARATOR . 'InstallerGuard.php';
// O instalador emite mensagens traduzidas em qualquer entrada (web, CLI ou teste),
// então carrega o tradutor por conta própria em vez de depender da ordem de require.
require_once __DIR__ . DIRECTORY_SEPARATOR . 'Translator.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'helpers.php';

class Installer
{
    private $data;
    private $baseDir;
    private $tempDir;
    private $logFile;
    private $webServer;
    private $avisos = [];

    public function __construct(array $postData)
    {
        $this->data = $postData;
        $this->baseDir = realpath(dirname(__DIR__)); // Diretório do instalador robusto
        $this->tempDir = $this->baseDir . DIRECTORY_SEPARATOR . 'temp';
        $this->logFile = $this->baseDir . DIRECTORY_SEPARATOR . 'installer.log';

        // Servidor web declarado no payload; sem declaração, vale o detectado no ambiente.
        $detectado = InstallerGuard::detectWebServer();
        $this->webServer = InstallerGuard::normalizeWebServer(
            $this->data['web_server'] ?? '',
            $detectado !== '' ? $detectado : 'apache'
        );
        $this->data['web_server'] = $this->webServer;

        // Inicia o log
        $this->log("=== Iniciando instalação em " . date('Y-m-d H:i:s') . " ===");
        $this->log("Servidor web selecionado: {$this->webServer}" . ($detectado !== '' ? " (detectado: {$detectado})" : ' (não detectado no ambiente)'));
    }

    /**
     * Instancia PDO garantindo charset utf8mb4 em todas operações
     */
    private function getPdo()
    {
        $dsn = "mysql:host={$this->data['db_host']};dbname={$this->data['db_name']};charset=utf8mb4";
        $pdo = new PDO($dsn, $this->data['db_user'], $this->data['db_pass'] ?? '', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec("SET NAMES utf8mb4");
        return $pdo;
    }

    /**
     * Registra mensagens no log do instalador
     */
    private function log($message, $level = 'INFO')
    {
        $timestamp = date('Y-m-d H:i:s');
        $logMessage = "[{$timestamp}] [{$level}] {$message}" . PHP_EOL;
        file_put_contents($this->logFile, $logMessage, FILE_APPEND | LOCK_EX);
    }

    public function runStep(string $step)
    {
        $this->log("Executando etapa: {$step}");
        
        if (method_exists($this, $step)) {
            try {
                $result = $this->$step();
                $this->log("Etapa {$step} concluída com sucesso");
                if (($result['status'] ?? '') === 'finished') {
                    $this->finalizeInstallerCleanup();
                }
                return $result;
            } catch (Exception $e) {
                $this->log("Erro na etapa {$step}: " . $e->getMessage(), 'ERROR');
                throw $e;
            }
        }
        
        $this->log("Etapa inválida: {$step}", 'ERROR');
        throw new Exception(__('error_invalid_step', "Etapa de instalação inválida."));
    }

    private function validate_input()
    {
        $this->log("Iniciando validação dos dados de entrada");
        $this->assertSecurityKey();
        $this->log("Caminho de instalação solicitado: " . ($this->data['install_path'] ?? 'não informado'));
        $this->log("SSL habilitado: " . ($this->data['ssl_enabled'] ?? 'não informado'));
        
        // Validação básica do lado do servidor
        $required = ['db_host', 'db_name', 'db_user', 'domain', 'install_path', 'admin_name', 'admin_email', 'admin_pass'];
        foreach ($required as $field) {
            if (empty($this->data[$field])) {
                $this->log("Campo obrigatório vazio: {$field}", 'ERROR');
                throw new Exception(__('error_field_required', "Todos os campos são obrigatórios."));
            }
        }

        // ssl_enabled é opcional, mas se não estiver definido, assume como desabilitado
        if (!isset($this->data['ssl_enabled'])) {
            $this->data['ssl_enabled'] = '0';
        }

        // clean_install é opcional, mas se não estiver definido, assume como desabilitado
        if (!isset($this->data['clean_install'])) {
            $this->data['clean_install'] = '0';
        }
        
        // Log das opções selecionadas
        $this->log("Instalação limpa solicitada: " . ($this->data['clean_install'] === '1' ? 'SIM' : 'NÃO'));

        if ($this->data['admin_pass'] !== $this->data['admin_pass_confirm']) {
            $this->log("Senhas do administrador não coincidem", 'ERROR');
            throw new Exception(__('error_passwords_mismatch_server'));
        }

        // Valida o caminho de instalação
        $this->validateInstallPath($this->data['install_path']);

        // Testa conexão com o banco de dados
        $this->testDatabaseConnection();

        $this->log("Validação dos dados concluída com sucesso");
        return [
            'status' => 'success',
            'message' => __('progress_validating'),
            'next_step' => 'download_files'
        ];
    }

    private function download_files() 
    {
        // Cria diretório temporário se não existir
        if (!is_dir($this->tempDir)) {
            mkdir($this->tempDir, 0755, true);
        }

        // Busca a URL do release mais recente do gestor usando GitHub API
        $gestorUrl = $this->getLatestGestorReleaseUrl();
        $gestorZipPath = $this->tempDir . DIRECTORY_SEPARATOR . 'gestor.zip';
        $checksumPath = $this->tempDir . DIRECTORY_SEPARATOR . 'gestor.zip.sha256';

        $this->log("URL do gestor detectada: {$gestorUrl}");

        // Download do arquivo gestor.zip
        $this->downloadFile($gestorUrl, $gestorZipPath);
        $this->downloadFile($gestorUrl . '.sha256', $checksumPath);
        self::verifyZipSha256($gestorZipPath, $checksumPath);
        $this->log('Checksum SHA256 do release verificado antes da extração.');

        return [
            'status' => 'success',
            'message' => __('progress_downloading'),
            'next_step' => 'unzip_files'
        ];
    }

    private function unzip_files() 
    {
        $gestorZipPath = $this->tempDir . '/gestor.zip';
        $checksumPath = $this->tempDir . '/gestor.zip.sha256';
        // Usa o caminho de instalação personalizado
        $installPath = isset($this->data['install_path']) ? realpath($this->data['install_path']) ?: $this->data['install_path'] : null;
        $this->log("Descompactando arquivos para: {$installPath}");

        // Cria o diretório de instalação se não existir
        if (!is_dir($installPath)) {
            $this->log("Criando diretório de instalação: {$installPath}");
            mkdir($installPath, 0755, true);
        }

        // Verifica se deve pular a extração do ZIP (aceita SKIP_UNZIP ou skip_unzip)
        $skipUnzip = (
            (!empty($this->data['SKIP_UNZIP']) && $this->data['SKIP_UNZIP'] == '1') ||
            (!empty($this->data['skip_unzip']) && $this->data['skip_unzip'] == '1')
        );
        if ($skipUnzip) {
            $this->log("SKIP_UNZIP ativado: pulando extração do ZIP, mas executando correção de permissões e configuração do sistema");
        } else {
            self::verifyZipSha256($gestorZipPath, $checksumPath);
            // Descompacta o gestor.zip DENTRO do caminho especificado (não um nível acima)
            $this->extractZip($gestorZipPath, $installPath);
        }

        // Corrige permissões do Phinx após descompactação (ou após pular)
        $this->fixPhinxPermissions();

        // Configura os arquivos do sistema
        $this->configureSystem();

        $this->log("Descompactação e configuração concluídas");
        return [
            'status' => 'success',
            'message' => __('progress_unzipping'),
            'next_step' => 'run_update_steps'
        ];
    }

    private function run_update_steps()
    {
        $this->log("=== INICIANDO PROCESSO DE ATUALIZAÇÃO (MIGRAÇÕES e DADOS) ===");

        // 1. Limpeza opcional do banco
        if (!empty($this->data['clean_install'])) {
            $this->cleanDatabase();
        }

        // 2. Executa script de atualização centralizado do sistema
        $this->runUpdateScript();

        // 3. Garante usuário administrador conforme dados fornecidos
        $this->ensureAdminUser();

        // 4. Configura login automático do administrador
        $this->createAdminAutoLogin();

        // 5. Página de sucesso
        $this->createSuccessPage();

        // 6. Public access (index.php + .htaccess com RewriteBase corrigido)
        $this->setupPublicAccess();

        $publicAccess = $this->publicAccessReport();
        if ($publicAccess['status'] === 'failed') {
            $this->addWarning(__('public_access_failed'));
        }

        // 7. Limpeza installer final
        $this->cleanupInstaller();

        // Instalação sucesso!
        $this->log("✅ Instalação concluída com sucesso! ✅");

        $resposta = [
            'status' => 'finished',
            'message' => __('progress_configuring'),
            'redirect_url' => './instalacao-sucesso/',
            'public_access' => $publicAccess,
        ];
        if (!empty($this->avisos)) $resposta['warnings'] = $this->avisos;

        return $resposta;
    }

    /**
     * Limpa o banco de dados antes da instalação (apenas se usuário optou por instalação limpa)
     */
    private function cleanDatabase()
    {
        $this->log("=== LIMPEZA DO BANCO DE DADOS ===");
        $this->log("⚠️  ATENÇÃO: Usuário optou por instalação limpa - removendo todas as tabelas!");
        
        try {
            $pdo = $this->getPdo();
            // Desabilita verificação de chaves estrangeiras temporariamente
            $pdo->exec("SET FOREIGN_KEY_CHECKS = 0");
            
            // Lista todas as tabelas do banco
            $stmt = $pdo->query("SHOW TABLES");
            $tables = $stmt->fetchAll(PDO::FETCH_COLUMN);
            
            if (count($tables) > 0) {
                $this->log("Encontradas " . count($tables) . " tabelas para remoção");
                
                // Remove todas as tabelas
                foreach ($tables as $table) {
                    $pdo->exec("DROP TABLE IF EXISTS `$table`");
                    $this->log("  ✅ Tabela removida: $table");
                }
            } else {
                $this->log("✅ Banco de dados já está vazio");
            }
            
            // Reabilita verificação de chaves estrangeiras
            $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");
            $this->log("✅ Limpeza do banco concluída com sucesso!");
        } catch (PDOException $e) {
            $this->log("❌ Erro ao limpar banco de dados: " . $e->getMessage(), 'ERROR');
            throw new Exception("Falha ao limpar banco de dados: " . $e->getMessage());
        }
    }

    /**
     * Cria login automático para o usuário administrador criado
     */
    private function createAdminAutoLogin()
    {
        $this->log("=== CONFIGURANDO LOGIN AUTOMÁTICO DO ADMINISTRADOR ===");
        
        try {
            // Simular ambiente do gestor para usar as bibliotecas
            $this->setupGestorEnvironment();
            
            // Carrega manualmente as bibliotecas essenciais do gestor,
            // pois o instalador não executa o bootstrap completo do gestor.php.
            // A ordem é importante para resolver as dependências.
            $gestorPath = $this->getGestorPath();
            require_once $gestorPath . '/bibliotecas/banco.php';
            require_once $gestorPath . '/bibliotecas/gestor.php';
            require_once $gestorPath . '/bibliotecas/ip.php'; // Dependência de usuario.php
            require_once $gestorPath . '/bibliotecas/usuario.php';
            
            $this->log("📝 Gerando token de autorização para o usuário administrador (ID: 1)");
            
            // ID do usuário administrador criado (sempre 1 pelo seeder)
            $adminUserId = 1;
            
            // Gerar token de autorização com "permanecer logado" = true
            // Usa todas as configurações corretas do $_CONFIG carregado do .env
            $tokenResult = usuario_gerar_token_autorizacao([
                'id_usuarios' => $adminUserId
                // Não passa 'sessao' => true, para manter logado (cookie persistente)
            ]);

            global $_CONFIG;
            
            if ($tokenResult) {
                $this->log("✅ Login automático configurado com sucesso! Usuário administrador estará logado após instalação.");
                $this->log("🔑 Token de autorização gerado usando configurações do .env");
                $this->log("🍪 Cookie configurado: " . $_CONFIG['cookie-authname'] . " por " . ($_CONFIG['cookie-lifetime'] / 86400) . " dias");
            } else {
                $this->log("⚠️ Falha ao configurar login automático, mas instalação pode continuar", 'WARNING');
            }
            
        } catch (Exception $e) {
            $this->log("⚠️ Erro ao configurar login automático: " . $e->getMessage(), 'WARNING');
            // Não interrompemos a instalação por causa do login automático
            // Mas vamos registrar o erro detalhado para debug
            $this->log("Detalhes do erro: " . $e->getFile() . ':' . $e->getLine(), 'WARNING');
        }
    }

    /**
     * Configura ambiente mínimo do gestor para usar bibliotecas
     */
    private function setupGestorEnvironment()
    {
        global $_GESTOR, $_CONFIG, $_BANCO, $_INDEX;
        
        $gestorPath = $this->getGestorPath();

        // Define a variável que o config.php espera para o ROOT_PATH.
        // Sem isso, o caminho para a pasta 'autenticacoes' e, consequentemente,
        // para o .env, não é encontrado corretamente.
        if (!isset($_INDEX)) {
            $_INDEX = [];
        }
        $_INDEX['sistemas-dir'] = $gestorPath . '/';

        // Incluir o config.php do gestor que já carrega tudo do .env
        require_once $gestorPath . '/config.php';
        
        // O config.php já populou $_GESTOR, $_CONFIG e $_BANCO corretamente do .env
        // Só precisamos garantir algumas variáveis específicas para o contexto do instalador
        
        // Garantir que REQUEST_URI existe para detectUrlRaiz
        if (!isset($_SERVER['REQUEST_URI'])) {
            $_SERVER['REQUEST_URI'] = $this->detectUrlRaiz();
        }
        
        // Verificar se o ambiente foi configurado corretamente
        $this->log("🔧 Ambiente configurado - URL_RAIZ: " . $_GESTOR['url-raiz']);
        $this->log("🔧 Ambiente configurado - OpenSSL Path: " . $_GESTOR['openssl-path']);
        $this->log("🔧 Ambiente configurado - Cookie Name: " . $_CONFIG['cookie-authname']);
    }

    /**
     * Corrige permissões do Phinx após descompactação
     */
    private function fixPhinxPermissions()
    {
        $gestorPath = $this->getGestorPath();
        $phinxBinPath = $gestorPath . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . 'phinx';
        
        if (file_exists($phinxBinPath)) {
            chmod($phinxBinPath, 0755);
            $this->log("Permissões do Phinx corrigidas: {$phinxBinPath}");
        } else {
            $this->log("Arquivo Phinx não encontrado para correção de permissões: {$phinxBinPath}", 'WARNING');
        }
    }

    /**
     * Valida o caminho de instalação (cria pasta automaticamente como em hospedagem real)
     */
    private function validateInstallPath($installPath)
    {
        // Verifica se o caminho não está vazio
        if (empty($installPath)) {
            throw new Exception(__('error_install_path_required', 'O caminho de instalação é obrigatório.'));
        }

        // Normaliza o caminho (remove barras duplas, etc.)
        $installPath = rtrim(str_replace(['\\', '/'], DIRECTORY_SEPARATOR, $installPath), DIRECTORY_SEPARATOR);
        
        // Verifica se o caminho parece válido
        if (!preg_match('/^[a-zA-Z]:[\\\\\/]/', $installPath) && !preg_match('/^\//', $installPath)) {
            throw new Exception(__('error_install_path_invalid', 'O caminho de instalação informado não é válido.'));
        }

        // Verifica o diretório pai (ex: /home/usuario)
        $parentDir = dirname($installPath);
        if (!is_dir($parentDir)) {
            throw new Exception(__('error_install_path_invalid', 'O diretório pai do caminho de instalação não existe: ' . $parentDir));
        }

        // Verifica se é possível escrever no diretório pai
        if (!is_writable($parentDir)) {
            throw new Exception(__('error_install_path_not_writable', 'Não é possível escrever no diretório pai: ' . $parentDir));
        }

        // Cria a pasta de instalação se não existir (como hospedagem real)
        if (!is_dir($installPath)) {
            $this->log("Criando pasta de instalação: {$installPath}");
            
            if (!mkdir($installPath, 0755, true)) {
                throw new Exception(__('error_create_install_dir', 'Não foi possível criar a pasta de instalação: ' . $installPath));
            }
            
            // Define permissões corretas (755 = rwxr-xr-x)
            chmod($installPath, 0755);
            $this->log("Pasta criada com sucesso e permissões definidas (755)");
        }
        
        // Verifica se é possível escrever na pasta de instalação
        if (!is_writable($installPath)) {
            // Tenta corrigir permissões automaticamente
            $this->log("Corrigindo permissões da pasta de instalação");
            chmod($installPath, 0755);
            
            if (!is_writable($installPath)) {
                throw new Exception(__('error_install_path_not_writable', 'Não é possível escrever no caminho de instalação: ' . $installPath));
            }
        }

        $this->log("Caminho de instalação validado: {$installPath}");
        return true;
    }

    /**
     * Retorna o caminho de instalação do gestor
     */
    private function getGestorPath()
    {
        return isset($this->data['install_path']) ? realpath($this->data['install_path']) ?: $this->data['install_path'] : dirname($this->baseDir) . DIRECTORY_SEPARATOR + 'gestor';
    }

    /**
     * Testa a conexão com o banco de dados
     */
    private function testDatabaseConnection()
    {
        try {
            $pdo = $this->getPdo();
            return true;
        } catch (PDOException $e) {
            throw new Exception(__('error_database_connection', 'Erro na conexão com o banco de dados: ') . $e->getMessage());
        }
    }

    /**
     * Faz download de um arquivo
     */
    private function downloadFile($url, $destination)
    {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($ch, CURLOPT_USERAGENT, 'Conn2Flow-Installer/1.0');
        curl_setopt($ch, CURLOPT_TIMEOUT, 60);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 15);
        if (defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTPS')) {
            curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
            curl_setopt($ch, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTPS);
        }
        
        $data = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);
        
        if ($httpCode !== 200 || $data === false) {
            throw new Exception(__('error_download_failed', 'Falha no download do arquivo: ') . $url . ($curlError ? ' (' . $curlError . ')' : ''));
        }
        
        if (file_put_contents($destination, $data) === false) {
            throw new Exception(__('error_save_file', 'Erro ao salvar arquivo: ') . $destination);
        }
    }

    /**
     * Verifica estritamente um ZIP contra o arquivo SHA256 publicado no release.
     * Aceita o formato "hash  nome" ou somente o hash.
     */
    public static function verifyZipSha256(string $zipPath, string $checksumFile): array
    {
        if (!is_file($zipPath) || !is_readable($zipPath)) {
            throw new Exception('Arquivo ZIP indisponível para verificação de integridade.');
        }
        if (!is_file($checksumFile) || !is_readable($checksumFile)) {
            throw new Exception('Arquivo de checksum SHA256 ausente.');
        }

        $checksum = trim((string)file_get_contents($checksumFile));
        if (!preg_match('/^([a-f0-9]{64})(?:\s+\*?.+)?$/i', $checksum, $matches)) {
            throw new Exception('Formato do arquivo SHA256 inválido.');
        }

        $expected = strtolower($matches[1]);
        $got = hash_file('sha256', $zipPath);
        if (!is_string($got) || !hash_equals($expected, strtolower($got))) {
            throw new Exception('Checksum SHA256 do ZIP divergente. Instalação abortada.');
        }

        return ['expected' => $expected, 'got' => strtolower($got), 'file' => basename($zipPath)];
    }

    /**
     * Extrai um arquivo ZIP
     */
    private function extractZip($zipPath, $destination)
    {
        if (!file_exists($zipPath)) {
            throw new Exception(__('error_zip_not_found', 'Arquivo ZIP não encontrado: ') . $zipPath);
        }

        $zip = new ZipArchive();
        $result = $zip->open($zipPath);
        
        if ($result !== TRUE) {
            throw new Exception(__('error_zip_open', 'Erro ao abrir arquivo ZIP: ') . $result);
        }
        
        if (!$zip->extractTo($destination)) {
            throw new Exception(__('error_zip_extract', 'Erro ao extrair arquivo ZIP'));
        }
        
        $zip->close();
    }

    /**
     * Configura os arquivos do sistema
     */
    private function configureSystem()
    {
        $gestorPath = $this->getGestorPath();
        
        // Cria arquivos de autenticação a partir dos exemplos
        $this->setupAuthenticationFiles($gestorPath);
    }

    /**
     * Configura o arquivo .env
     */
    private function envValueLiteral($value)
    {
        $value = (string)$value;
        if ($value !== '' && preg_match('/^[A-Za-z0-9_@.\/:+-]+$/', $value)) return $value;

        return '"' . str_replace(['\\', '"', '$', "\r", "\n"], ['\\\\', '\\"', '\\$', '', '\\n'], $value) . '"';
    }

    /** Substitui uma linha do .env sem interpretar $1, barras ou outros metacaracteres. */
    private function envSetLiteral($content, $key, $value)
    {
        $line = $key . '=' . $this->envValueLiteral($value);
        $eol = strpos((string)$content, "\r\n") !== false ? "\r\n" : "\n";
        $linhas = explode("\n", str_replace("\r\n", "\n", (string)$content));
        $encontrado = false;

        foreach($linhas as &$linhaAtual){
            if(str_starts_with($linhaAtual, $key . '=')){
                $linhaAtual = $line;
                $encontrado = true;
            }
        }
        unset($linhaAtual);

        if(!$encontrado) $linhas[] = $line;

        return implode($eol, $linhas);
    }

    private function configureEnvFile($domainDir, $exigir2fa = false)
    {
        $envPath = $domainDir . '/.env';
        
        if (file_exists($envPath)) {
            $envContent = file_get_contents($envPath);
            
            // Substitui as variáveis do banco de dados
            $envContent = $this->envSetLiteral($envContent, 'DB_HOST', $this->data['db_host']);
            $envContent = $this->envSetLiteral($envContent, 'DB_DATABASE', $this->data['db_name']);
            $envContent = $this->envSetLiteral($envContent, 'DB_USERNAME', $this->data['db_user']);
            $envContent = $this->envSetLiteral($envContent, 'DB_PASSWORD', $this->data['db_pass'] ?? '');
            
            // Substitui o domínio em todas as ocorrências
            $domain = $this->data['domain'];
            $envContent = str_replace('dominio', $domain, $envContent);
            
            // Gera senhas aleatórias para segurança
            $opensslPassword = bin2hex(random_bytes(16));
            $envContent = $this->envSetLiteral($envContent, 'OPENSSL_PASSWORD', $opensslPassword);
            
            $userHashPassword = bin2hex(random_bytes(16));
            $envContent = $this->envSetLiteral($envContent, 'USUARIO_HASH_PASSWORD', $userHashPassword);
            
            // Gera chaves aleatórias para reCAPTCHA (placeholder)
            $recaptchaSite = bin2hex(random_bytes(20));
            $recaptchaServer = bin2hex(random_bytes(20));
            $envContent = $this->envSetLiteral($envContent, 'USUARIO_RECAPTCHA_SITE', $recaptchaSite);
            $envContent = $this->envSetLiteral($envContent, 'USUARIO_RECAPTCHA_SERVER', $recaptchaServer);
            
            // Configura email básico (pode ser configurado depois)
            $envContent = $this->envSetLiteral($envContent, 'EMAIL_HOST', $domain);
            $envContent = $this->envSetLiteral($envContent, 'EMAIL_USER', 'noreply@' . $domain);
            $envContent = $this->envSetLiteral($envContent, 'EMAIL_PASS', '');
            $envContent = $this->envSetLiteral($envContent, 'EMAIL_FROM', 'noreply@' . $domain);
            $envContent = $this->envSetLiteral($envContent, 'EMAIL_REPLY_TO', 'noreply@' . $domain);
            
            // REQ-376: identificador próprio desta instalação. A autorização administrativa nasce só observando.
            $envContent = $this->envSetLiteral($envContent, 'INSTALACAO_ID', bin2hex(random_bytes(16)));
            $envContent = $this->envSetLiteral($envContent, 'ADMIN_AUTORIZACAO_MODO', 'observacao');

            // REQ-377: a chave só existe no modelo do Core que conhece a regra; no anterior, nada a ligar.
            if (preg_match('/^AUTH_2FA_ADMIN_REQUIRED=/m', $envContent)) {
                $envContent = $this->envSetLiteral($envContent, 'AUTH_2FA_ADMIN_REQUIRED', $exigir2fa ? 'true' : 'false');
            }

            // Detecta se estamos numa subpasta e configura URL_RAIZ
            $urlRaiz = $this->detectUrlRaiz();
            $this->log("Configurando URL_RAIZ detectada: {$urlRaiz}");
            $envContent = $this->envSetLiteral($envContent, 'URL_RAIZ', $urlRaiz);
            
            // Configura a linguagem padrão selecionada na instalação
            $defaultLanguage = $this->data['lang'] ?? 'pt-br';
            $this->log("Configurando LANGUAGE_DEFAULT: {$defaultLanguage}");
            $envContent = $this->envSetLiteral($envContent, 'LANGUAGE_DEFAULT', $defaultLanguage);
            
            // Salva o arquivo modificado
            if (file_put_contents($envPath, $envContent) === false) {
                throw new Exception(__('error_create_env', 'Erro ao criar arquivo .env'));
            }
        } else {
            throw new Exception(__('error_env_template_not_found', 'Arquivo .env de template não encontrado'));
        }
    }

    /**
     * Gera as chaves OpenSSL usando a função do gestor
     */
    private function generateSSLKeys($domainDir)
    {
        $chavesDir = $domainDir . '/chaves/gestor';
        
        if (!is_dir($chavesDir)) {
            mkdir($chavesDir, 0755, true);
        }
        
        // Carrega a função do gestor para gerar as chaves
        $gestorPath = $this->getGestorPath();
        $autenticacaoLibPath = $gestorPath . '/bibliotecas/autenticacao.php';
        
        if (file_exists($autenticacaoLibPath)) {
            require_once $autenticacaoLibPath;
            
            try {
                // Lê a senha do arquivo .env já configurado
                $envPath = $domainDir . '/.env';
                $opensslPassword = null;
                
                if (file_exists($envPath)) {
                    $envContent = file_get_contents($envPath);
                    if (preg_match('/^OPENSSL_PASSWORD=(.*)$/m', $envContent, $matches)) {
                        $opensslPassword = trim($matches[1]);
                        $this->log("🔑 Usando senha OpenSSL do .env para gerar chaves");
                    }
                }
                
                // Gera as chaves RSA usando a função específica da plataforma COM SENHA
                $this->log("Tentando gerar chaves OpenSSL com senha...");
                $chaves = autenticacao_openssl_gerar_chaves([
                    'tipo' => 'RSA',
                    'senha' => $opensslPassword // USA A SENHA DO .ENV
                ]);
                
                if ($chaves && isset($chaves['publica']) && isset($chaves['privada'])) {
                    // Salva a chave pública
                    $publicaPath = $chavesDir . '/publica.key';
                    file_put_contents($publicaPath, $chaves['publica']);
                    $this->log("Chave pública salva em: {$publicaPath}");
                    
                    // Salva a chave privada
                    $privadaPath = $chavesDir . '/privada.key';
                    file_put_contents($privadaPath, $chaves['privada']);
                    $this->log("Chave privada salva em: {$privadaPath}");
                } else {
                    throw new Exception("Função retornou dados inválidos");
                }
            } catch (Exception $e) {
                $this->log("Erro na geração de chaves OpenSSL: " . $e->getMessage(), 'ERROR');
                $this->log("Tentando fallback para chaves pré-geradas...", 'WARNING');
                
                // Fallback: criar chaves de exemplo para instalação funcionar
                $this->generateFallbackKeys($chavesDir);
            }
        } else {
            throw new Exception(__('error_missing_auth_lib', 'Biblioteca de autenticação não encontrada'));
        }
    }

    /**
     * Configura arquivos de autenticação
     */
    private function setupAuthenticationFiles($gestorPath)
    {
        $authExampleDir = $gestorPath . '/autenticacoes.exemplo';
        $authDir = $gestorPath . '/autenticacoes';
        $domain = $this->data['domain'];
        
        if (is_dir($authExampleDir)) {
            // Cria a pasta de autenticações
            if (!is_dir($authDir)) {
                mkdir($authDir, 0755, true);
            }
            
            // Cria a pasta específica do domínio
            $domainDir = $authDir . '/' . $domain;
            if (!is_dir($domainDir)) {
                mkdir($domainDir, 0755, true);
            }
            
            // Antes da cópia, que troca o .env: depois dela não dá para saber o que já existia.
            $exigir2fa = $this->decideAdminTwoFactor($domainDir . '/.env');

            // Copia o conteúdo da pasta exemplo/dominio para autenticacoes/{domain}
            $exampleDomainDir = $authExampleDir . '/dominio';
            if (is_dir($exampleDomainDir)) {
                $this->copyDirectory($exampleDomainDir, $domainDir);
            }
            
            // Configura o arquivo .env
            $this->configureEnvFile($domainDir, $exigir2fa);
            
            // Gera as chaves OpenSSL
            $this->generateSSLKeys($domainDir);
        }
    }

    /**
     * REQ-377: exigir aplicativo autenticador de quem administra? Só instalação nova liga.
     *
     * Nova é a que começa sem contas: banco vazio ou instalação limpa. Por cima de dados existentes, fica o que já valia. Sem
     * conseguir ler o banco, não liga.
     *
     * @param string $envPath `.env` do domínio antes de ser refeito.
     */
    private function decideAdminTwoFactor($envPath)
    {
        if (!empty($this->data['clean_install'])) return true;
        if ($this->adminTwoFactorOn($envPath)) return true;
        try {
            $pdo = $this->getPdo();
            $existe = $pdo->query("SHOW TABLES LIKE 'usuarios'")->fetch() !== false;

            return !$existe || (int)$pdo->query('SELECT COUNT(*) AS total FROM usuarios')->fetch()['total'] === 0;
        } catch (Throwable $e) {
            $this->log('Não foi possível saber se a instalação é nova; o aplicativo autenticador não será exigido.', 'WARNING');
            return false;
        }
    }

    /** A exigência está ligada neste `.env`? Mesma leitura do Core: só vazio e `false` desligam. */
    private function adminTwoFactorOn($envPath)
    {
        $conteudo = is_file($envPath) ? (string)file_get_contents($envPath) : '';
        if (!preg_match('/^AUTH_2FA_ADMIN_REQUIRED=(.*)$/m', $conteudo, $m)) return false;

        return !in_array(strtolower(trim($m[1], " \t\r\"'")), ['', 'false'], true);
    }

    /**
     * Copia um diretório recursivamente
     */
    private function copyDirectory($source, $destination)
    {
        if (!is_dir($destination)) {
            mkdir($destination, 0755, true);
        }
        
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($source, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        
        foreach ($iterator as $item) {
            $target = $destination . DIRECTORY_SEPARATOR . $iterator->getSubPathName();
            if ($item->isDir()) {
                if (!is_dir($target)) {
                    mkdir($target, 0755, true);
                }
            } else {
                copy($item->getPathname(), $target);
            }
        }
    }

    /**
     * Configura o public-access na raiz
     */
    private function setupPublicAccess()
    {
        $this->log("Configurando acesso público...");

        // A sonda roda antes de o index.php do instalador ser substituído pelo
        // front-controller do gestor; depois da troca ela não teria como responder.
        $sondaRewrite = $this->webServer === 'apache' ? null : $this->probeRewrite($this->detectUrlRaiz());

        // Os arquivos processados ficam na própria pasta do instalador
        $targetPath = $this->baseDir;
        
        $this->log("Pasta do instalador (onde ficarão os arquivos finais): {$targetPath}");
        
        // A pasta public-access está local no instalador
        $publicAccessPath = $this->baseDir . '/public-access';
        
        if (is_dir($publicAccessPath)) {
            // Processa e salva o index.php na pasta do instalador
            $sourceIndex = $publicAccessPath . '/index.php';
            $targetIndex = $targetPath . '/index.php';
            
            if (file_exists($sourceIndex)) {
                $indexContent = file_get_contents($sourceIndex);

                global $_CONFIG;
                
                // Pega os valores do formulário para substituir no template
                $serverName = $this->data['domain'] ?? 'localhost';
                $gestorFullPath = $this->data['install_path'] . '/';
                
                $this->log("Server name: {$serverName}");
                $this->log("Caminho completo do gestor: {$gestorFullPath}");
                
                // Substitui os placeholders no template
                $indexContent = str_replace('"dominio"', '"' . $serverName . '"', $indexContent);
                $indexContent = str_replace("'caminho'", "'" . $gestorFullPath . "'", $indexContent);
                
                $this->log("Template processado - domínio: {$serverName}, caminho: {$gestorFullPath}");
                
                // Sobrescreve o index.php do instalador com o processado
                file_put_contents($targetIndex, $indexContent);
                $this->log("Index.php processado e salvo em {$targetIndex}");
            } else {
                $this->log("Arquivo source index.php não encontrado: {$sourceIndex}", 'ERROR');
            }

            // Processa e salva o .htaccess na pasta do instalador (exclusivo do Apache)
            $sourceHtaccess = $publicAccessPath . '/.htaccess';
            $targetHtaccess = $targetPath . '/.htaccess';

            if ($this->webServer !== 'apache') {
                // No Nginx o .htaccess é inerte: em vez de forçá-lo, o instalador registra o
                // snippet equivalente e verifica se o front-controller recebe `_gestor-caminho`.
                $this->log("Servidor Nginx selecionado - .htaccess do Apache não será gravado.");
                $this->setupNginxFrontController($sondaRewrite);
            } elseif (file_exists($sourceHtaccess)) {
                $htaccessContent = file_get_contents($sourceHtaccess);

                // Nova detecção robusta de subpasta
                $rewriteBase = $this->detectUrlRaiz(); // já retorna com barra final ou '/'
                if ($rewriteBase !== '/') {
                    $this->log("Detectada instalação em subpasta: {$rewriteBase}");
                    // Remove RewriteBase existente
                    $htaccessContent = preg_replace('/^\s*RewriteBase\s+.*$/mi', '', $htaccessContent);
                    // Garante linha RewriteEngine On seguida de RewriteBase correta
                    if (preg_match('/RewriteEngine\s+On/i', $htaccessContent)) {
                        $htaccessContent = preg_replace('/(RewriteEngine\s+On)/i', "$1\n\tRewriteBase {$rewriteBase}", $htaccessContent, 1);
                    } else {
                        // Caso excepcional: não encontrou RewriteEngine On
                        $htaccessContent = "RewriteEngine On\n\tRewriteBase {$rewriteBase}\n" . $htaccessContent;
                    }
                } else {
                    $this->log("Instalação na raiz - mantendo .htaccess padrão");
                }
                
                // Se SSL não está habilitado, remove as linhas de redirect HTTPS
                if (empty($this->data['ssl_enabled']) || $this->data['ssl_enabled'] == '0') {
                    $this->log("SSL não habilitado - removendo redirect HTTPS do .htaccess");
                    
                    // Remove as linhas que forçam redirect para HTTPS
                    $htaccessContent = preg_replace('/^\s*RewriteCond\s+%\{HTTPS\}\s+off.*$/m', '', $htaccessContent);
                    $htaccessContent = preg_replace('/^\s*RewriteRule\s+\^\(\.\*\)\$\s+https:\/\/.*$/m', '', $htaccessContent);
                    
                    // Remove linhas vazias múltiplas
                    $htaccessContent = preg_replace('/\n\s*\n\s*\n/', "\n\n", $htaccessContent);
                } else {
                    $this->log("SSL habilitado - mantendo redirect HTTPS no .htaccess");
                }
                
                // Normaliza quebras de linha múltiplas
                $htaccessContent = preg_replace("/\n{3,}/", "\n\n", $htaccessContent);

                file_put_contents($targetHtaccess, $htaccessContent);
                $this->log("Arquivo .htaccess processado e salvo em {$targetHtaccess}");
            }
            
            // Remove a pasta public-access após processar os arquivos
            $this->removeDirectory($publicAccessPath);
            $this->log("Pasta public-access removida: {$publicAccessPath}");
            
        } else {
            $this->log("Diretório public-access não encontrado: {$publicAccessPath}", 'ERROR');
        }
    }

    /**
     * Remove os artefatos executáveis e dados sensíveis do instalador concluído.
     */
    private function cleanupInstallerFiles()
    {
        $this->log("Removendo integralmente os artefatos do instalador...");
        
        // Lista de pastas para remover completamente
        $foldersToRemove = [
            'src',
            'views', 
            'assets',
            'lang',
            'temp',
            'public-access'
        ];
        
        // O log, o lock e a chave de segurança são removidos por último para não
        // deixar credenciais nem resíduos executáveis na pasta pública.
        // A cópia do vhost de exemplo gerada no health check fica na pasta pública; a que
        // interessa ao operador é a gravada em `install_path`, que não é tocada aqui.
        $filesToRemove = [
            'teste-seguranca.txt',
            '.env.debug',
            InstallerGuard::NGINX_SAMPLE_FILE,
            InstallerGuard::LOCK_FILE,
            InstallerGuard::KEY_FILE,
            'installer.log'
        ];
        
        // Remove pastas
        foreach ($foldersToRemove as $folder) {
            $folderPath = $this->baseDir . '/' . $folder;
            if (is_dir($folderPath)) {
                $this->removeDirectory($folderPath);
            }
        }
        
        // Remove arquivos
        foreach ($filesToRemove as $file) {
            $filePath = $this->baseDir . '/' . $file;
            if (file_exists($filePath)) {
                @unlink($filePath);
            }
        }
    }

    /** Executada somente depois de a resposta final estar montada e registrada em log. */
    private function finalizeInstallerCleanup()
    {
        $this->cleanupInstallerFiles();
    }
    
    /**
     * Remove todos os arquivos do instalador
     */
    private function cleanupInstaller()
    {
        // Remove diretório temporário
        if (is_dir($this->tempDir)) {
            $this->removeDirectory($this->tempDir);
            $this->log("Diretório temporário removido: {$this->tempDir}");
        }
        
        // A remoção final ocorre em runStep(), depois que a resposta de sucesso foi montada.
    }

    /**
     * Calcula o caminho relativo entre dois diretórios
     */
    private function getRelativePath($from, $to) 
    {
        $from = rtrim(str_replace('\\', '/', $from), '/');
        $to = rtrim(str_replace('\\', '/', $to), '/');
        
        $fromParts = explode('/', $from);
        $toParts = explode('/', $to);
        
        // Remove partes comuns
        while (count($fromParts) && count($toParts) && $fromParts[0] === $toParts[0]) {
            array_shift($fromParts);
            array_shift($toParts);
        }
        
        // Adiciona "../" para cada parte restante em $from
        $relativeParts = array_fill(0, count($fromParts), '..');
        
        // Adiciona as partes restantes de $to
        $relativeParts = array_merge($relativeParts, $toParts);
        
        return implode('/', $relativeParts);
    }

    /**
     * Cria uma página de sucesso da instalação no gestor
     */
    private function createSuccessPage()
    {
        try {
            $this->log("Iniciando criação/atualização da página de sucesso...");
            $pdo = $this->getPdo();
            
            // Determina a linguagem baseada na seleção da instalação
            $language = $this->data['lang'] ?? 'pt-br';
            $this->log("Criando página de sucesso na linguagem: {$language}");
            
            // Verifica existência
            $stmt = $pdo->query("SELECT COUNT(*) as c FROM paginas WHERE id='instalacao-sucesso'");
            $exists = (int)$stmt->fetch()['c'] > 0;

            if ($exists) {
                $this->log('Página existente, sobrescrevendo HTML/CSS...');
                $sql = "UPDATE paginas SET html=:html, css=:css, language=:language, data_modificacao=NOW() WHERE id='instalacao-sucesso'";
                $up = $pdo->prepare($sql);
                $up->execute([
                    'html' => $this->getSuccessPageHtml($language),
                    'css'  => $this->getSuccessPageCss(),
                    'language' => $language
                ]);
                $this->log('Página de sucesso atualizada.');
            } else {
                $this->log('Criando nova página de sucesso...');
                $sql = "INSERT INTO paginas (id, html, css, language, data_criacao, data_modificacao) VALUES ('instalacao-sucesso', :html, :css, :language, NOW(), NOW())";
                $ins = $pdo->prepare($sql);
                $ins->execute([
                    'html' => $this->getSuccessPageHtml($language),
                    'css'  => $this->getSuccessPageCss(),
                    'language' => $language
                ]);
                $this->log('Página de sucesso criada.');
            }
        } catch (Exception $e) {
            $this->log('Falha ao criar/atualizar página de sucesso: ' . $e->getMessage(), 'WARNING');
        }
    }

    /** Aviso da página de sucesso sobre o primeiro acesso com aplicativo autenticador. */
    private function adminTwoFactorNotice()
    {
        return '<div class="ui info message">
                <div class="header">
                    <i class="mobile alternate icon"></i>
                    ' . htmlspecialchars(__('success_2fa_title'), ENT_QUOTES, 'UTF-8') . '
                </div>
                <p>' . htmlspecialchars(__('success_2fa_message'), ENT_QUOTES, 'UTF-8') . '</p>
            </div>

            ';
    }

    /**
     * Retorna o HTML da página de sucesso
     */
     private function getSuccessPageHtml($language = 'pt-br')
     {
         // REQ-377: avisa antes do primeiro clique, que já vai pedir a senha e o aplicativo.
         $exige2fa = $this->adminTwoFactorOn($this->getGestorPath() . '/autenticacoes/' . ($this->data['domain'] ?? '') . '/.env');
         if ($language === 'en') {
             return '
<div class="ui main container">
    <div class="ui centered grid">
        <div class="twelve wide column">
            <!-- Success Message -->
            <div class="ui positive message">
                <div class="header">
                    <i class="exclamation triangle icon"></i>
                    Installation Completed Successfully!
                </div>
                <p>Conn2Flow has been successfully installed and configured on your server.</p>
            </div>
            
            <!-- Next Steps -->
            <div class="ui segment">
                <div class="ui header">
                    <i class="list icon"></i>
                    <div class="content">
                        Next Steps
                        <div class="sub header">Follow these steps to start using Conn2Flow</div>
                    </div>
                </div>
                
                <div class="ui ordered steps">
                    <div class="step">
                        <i class="user icon"></i>
                        <div class="content">
                            <div class="title">Access Dashboard</div>
                            <div class="description">Log into your site\'s administrative panel</div>
                        </div>
                    </div>
                    <div class="step">
                        <i class="settings icon"></i>
                        <div class="content">
                            <div class="title">Configure System</div>
                            <div class="description">Adjust your system preferences</div>
                        </div>
                    </div>
                    <div class="step">
                        <i class="paint brush icon"></i>
                        <div class="content">
                            <div class="title">Customize Design</div>
                            <div class="description">Customize the visual and content</div>
                        </div>
                    </div>
                    <div class="step">
                        <i class="rocket icon"></i>
                        <div class="content">
                            <div class="title">Start Using</div>
                            <div class="description">Enjoy all the features!</div>
                        </div>
                    </div>
                </div>
            </div>
            
            ' . ($exige2fa ? $this->adminTwoFactorNotice() : '') . '<!-- Access Button -->
            <div class="ui center aligned segment">
                <a href="@[[pagina#url-raiz]]@dashboard" class="ui huge primary button">
                    <i class="sign in icon"></i>
                    Access Administrative Panel
                </a>
            </div>
            
            <!-- Final Note -->
            <div class="ui info message">
                <div class="header">
                    <i class="info circle icon"></i>
                    Note
                </div>
                <p>This page will be automatically removed when you access the administrative panel for the first time.</p>
            </div>
        </div>
    </div>
</div>';
         } else {
             // Default: Portuguese (pt-br)
             return '
<div class="ui main container">
    <div class="ui centered grid">
        <div class="twelve wide column">
            <!-- Mensagem de Sucesso -->
            <div class="ui positive message">
                <div class="header">
                    <i class="exclamation triangle icon"></i>
                    Instalação Concluída com Sucesso!
                </div>
                <p>O Conn2Flow foi instalado e configurado com sucesso em seu servidor.</p>
            </div>
            
            <!-- Próximos Passos -->
            <div class="ui segment">
                <div class="ui header">
                    <i class="list icon"></i>
                    <div class="content">
                        Próximos Passos
                        <div class="sub header">Siga estas etapas para começar a usar o Conn2Flow</div>
                    </div>
                </div>
                
                <div class="ui ordered steps">
                    <div class="step">
                        <i class="user icon"></i>
                        <div class="content">
                            <div class="title">Acesse o Painel</div>
                            <div class="description">Entre no painel administrativo do seu site</div>
                        </div>
                    </div>
                    <div class="step">
                        <i class="settings icon"></i>
                        <div class="content">
                            <div class="title">Configure o Sistema</div>
                            <div class="description">Ajuste suas preferências de sistema</div>
                        </div>
                    </div>
                    <div class="step">
                        <i class="paint brush icon"></i>
                        <div class="content">
                            <div class="title">Personalize o Design</div>
                            <div class="description">Customize o visual e conteúdo</div>
                        </div>
                    </div>
                    <div class="step">
                        <i class="rocket icon"></i>
                        <div class="content">
                            <div class="title">Comece a Usar</div>
                            <div class="description">Aproveite todas as funcionalidades!</div>
                        </div>
                    </div>
                </div>
            </div>
            
            ' . ($exige2fa ? $this->adminTwoFactorNotice() : '') . '<!-- Botão de Acesso -->
            <div class="ui center aligned segment">
                <a href="@[[pagina#url-raiz]]@dashboard" class="ui huge primary button">
                    <i class="sign in icon"></i>
                    Acessar Painel Administrativo
                </a>
            </div>
            
            <!-- Nota Final -->
            <div class="ui info message">
                <div class="header">
                    <i class="info circle icon"></i>
                    Nota
                </div>
                <p>Esta página será removida automaticamente quando você acessar o painel administrativo pela primeira vez.</p>
            </div>
        </div>
    </div>
</div>';
         }
     }

    /**
     * Retorna o CSS da página de sucesso
     */
    private function getSuccessPageCss()
    {
        return '
body {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    min-height: 100vh;
    margin: 0;
    display: flex;
    align-items: center;
    justify-content: center;
}';
    }

    /**
     * Busca a URL do release mais recente do gestor usando GitHub API
     */
    private function getLatestGestorReleaseUrl()
    {
        $this->log("Buscando release mais recente do gestor via GitHub API...");
        
        // Tenta usar a API do GitHub para buscar releases
        $apiUrl = 'https://api.github.com/repos/otavioserra/conn2flow/releases';
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $apiUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($ch, CURLOPT_USERAGENT, 'Conn2Flow-Installer/1.0');
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);
        
        // Log detalhado para debug
        $this->log("API Response HTTP Code: {$httpCode}");
        if (!empty($curlError)) {
            $this->log("CURL Error: {$curlError}", 'WARNING');
        }
        
        if ($httpCode === 200 && $response !== false) {
            $releases = json_decode($response, true);
            
            if (is_array($releases)) {
                $this->log("Encontrados " . count($releases) . " releases no repositório");
                
                // Procura pelo release mais recente do gestor
                foreach ($releases as $release) {
                    if (isset($release['tag_name']) && strpos($release['tag_name'], 'gestor-v') === 0) {
                        // Encontrou um release do gestor
                        $tag = $release['tag_name'];
                        $url = "https://github.com/otavioserra/conn2flow/releases/download/{$tag}/gestor.zip";
                        $this->log("✅ Release do gestor encontrado automaticamente: {$tag}");
                        $this->log("URL do download: {$url}");
                        return $url;
                    }
                }
                
                $this->log("Nenhum release do gestor encontrado na API", 'WARNING');
            } else {
                $this->log("Resposta da API inválida - não é um array", 'WARNING');
            }
        }

        // Se a API do GitHub estiver inacessível ou com rate limit (ex: HTTP 403), usa o último release estável conhecido
        $defaultFallbackTag = 'gestor-v2.10.1';
        $defaultFallbackUrl = "https://github.com/otavioserra/conn2flow/releases/download/{$defaultFallbackTag}/gestor.zip";
        $this->log("⚠️ API do GitHub retornou HTTP {$httpCode} ou falhou. Usando release estável de fallback: {$defaultFallbackTag}", 'WARNING');
        $this->log("URL do download fallback: {$defaultFallbackUrl}");
        return $defaultFallbackUrl;
    }

    // Métodos de seeders removidos.

    /**
     * Executa o script de atualização central (substitui migrações/seeders)
     */
    private function runUpdateScript()
    {
        $gestorPath = $this->getGestorPath();
        $scriptPath = $gestorPath . '/controladores/atualizacoes/atualizacoes-banco-de-dados.php';
        $this->log("Executando script de atualização: {$scriptPath}");

        if (!file_exists($scriptPath)) {
            throw new Exception('Script de atualização não encontrado: ' . $scriptPath);
        }

        try {
            global $GLOBALS;

            $GLOBALS['CLI_OPTS'] = [
                'env-dir' => $this->data['domain'],
                'installing' => true,
                'db' => [
                    'host' => $this->data['db_host'],
                    'name' => $this->data['db_name'],
                    'user' => $this->data['db_user'],
                    'pass' => $this->data['db_pass'] ?? '',
                ]
            ];

            $this->setupGestorEnvironment();
            $this->log('Executando script de atualização (migrando banco)...');
            require $scriptPath;
            $this->log('✅ Script de atualização executado.');
        } catch (Exception $e) {
            $this->log('❌ Falha ao executar script de atualização: ' . $e->getMessage(), 'ERROR');
            throw $e;
        }

        $dbDir = $gestorPath . '/db';
        if (is_dir($dbDir)) {
            $this->removeDirectory($dbDir);
            $this->log('Pasta db removida após atualização: ' . $dbDir);
        }
    }

    /**
     * Remove um diretório e todo o seu conteúdo recursivamente
     */
    private function removeDirectory($dir)
    {
        if (!file_exists($dir)) {
            return true;
        }
        if (!is_dir($dir)) {
            return unlink($dir);
        }
        foreach (scandir($dir) as $item) {
            if ($item == '.' || $item == '..') {
                continue;
            }
            if (!$this->removeDirectory($dir . DIRECTORY_SEPARATOR . $item)) {
                return false;
            }
        }
        return rmdir($dir);
    }

    /**
     * Garante existência/atualização do usuário administrador conforme dados fornecidos
     *
     * REQ-376: conta, perfil e vínculo administrativo entram na mesma transação; falha desfaz os três e interrompe a
     * instalação. Pacote de Core anterior à REQ-376 não tem vínculo e segue como antes: a falha vira aviso.
     */
    private function ensureAdminUser()
    {
        $this->log('Garantindo usuário administrador...');
        $bibliotecaVinculo = $this->getGestorPath() . '/bibliotecas/administracao-vinculo.php';
        $comVinculo = is_file($bibliotecaVinculo);
        $pdo = null;
        try {
            if ($comVinculo) require_once $bibliotecaVinculo;
            $pdo = $this->getPdo();
            if ($comVinculo) $pdo->beginTransaction();
            $adminName = $this->data['admin_name'];
            $adminEmail = $this->data['admin_email'];
            $adminPass = $this->data['admin_pass'];

            if (defined('PASSWORD_ARGON2ID')) {
                $hash = password_hash($adminPass, PASSWORD_ARGON2ID, [
                    'memory_cost' => 65536,
                    'time_cost' => 4,
                    'threads' => 2,
                ]);
            } else {
                $hash = password_hash($adminPass, PASSWORD_BCRYPT, ['cost' => 12]);
            }

            // Processar nome
            $adminName = preg_replace('/\s+/', ' ', trim($adminName));
            $nomes = explode(' ',$adminName);

            if(count($nomes) > 2){
                for($i=0;$i<count($nomes);$i++){
                    if($i==0){
                        $primeiro_nome = $nomes[$i];
                    } else if($i==count($nomes) - 1){
                        $ultimo_nome = $nomes[$i];
                    } else {
                        $nome_do_meio .= (isset($nome_do_meio) ? ' ':'') . $nomes[$i];
                    }
                }
            } else if(count($nomes) > 1){
                $primeiro_nome = $nomes[0];
                $ultimo_nome = $nomes[1];
            } else {
                $primeiro_nome = $nomes[0];
            }

            $sql = "INSERT INTO usuarios (id_usuarios, nome, nome_conta, usuario, senha, email, status".
                (isset($primeiro_nome) ? ', primeiro_nome' : '').
                (isset($nome_do_meio) ? ', nome_do_meio' : '').
                (isset($ultimo_nome) ? ', ultimo_nome' : '').
                ") VALUES (1, :nome, :nome_conta, :email, :senha, :email, 'A'".
                (isset($primeiro_nome) ? ', :primeiro_nome' : '').
                (isset($nome_do_meio) ? ', :nome_do_meio' : '').
                (isset($ultimo_nome) ? ', :ultimo_nome' : '').
                ") ON DUPLICATE KEY UPDATE nome = VALUES(nome), nome_conta = VALUES(nome_conta), usuario = VALUES(email), senha = VALUES(senha), email = VALUES(email)".
                (isset($primeiro_nome) ? ', primeiro_nome = VALUES(primeiro_nome)' : '').
                (isset($nome_do_meio) ? ', nome_do_meio = VALUES(nome_do_meio)' : '').
                (isset($ultimo_nome) ? ', ultimo_nome = VALUES(ultimo_nome)' : '').
                ";";

            $params = [
                'nome' => $adminName,
                'nome_conta' => $adminName,
                'senha' => $hash,
                'email' => $adminEmail
            ];
            if (isset($primeiro_nome)) {
                $params['primeiro_nome'] = $primeiro_nome;
            }
            if (isset($nome_do_meio)) {
                $params['nome_do_meio'] = $nome_do_meio;
            }
            if (isset($ultimo_nome)) {
                $params['ultimo_nome'] = $ultimo_nome;
            }
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);

            // REQ-131 (site): desde a REQ-202 a semente de usuários não traz perfil. Sem ele o
            // administrador não abre módulo algum e o /dashboard/ redirecionava para si mesmo.
            $pdo->exec("UPDATE usuarios SET id_usuarios_perfis = (SELECT id_usuarios_perfis FROM usuarios_perfis".
                " WHERE id = 'administradores' ORDER BY id_usuarios_perfis LIMIT 1)".
                " WHERE id_usuarios = 1 AND (id_usuarios_perfis IS NULL OR id_usuarios_perfis = 0)");
            $vinculado = !$comVinculo || $this->ensureAdminLink($pdo);
            if ($comVinculo) $pdo->commit();
            $this->log('✅ Usuário administrador garantido/atualizado.');
        } catch (Throwable $e) {
            if ($pdo !== null && $pdo->inTransaction()) $pdo->rollBack();
            $this->log('⚠️  Falha ao garantir usuário administrador: ' . $e->getMessage(), $comVinculo ? 'ERROR' : 'WARNING');
            if ($comVinculo) throw new Exception(__('error_admin_account'));
            return;
        }
        if (!$vinculado) $this->addWarning(__('admin_link_not_granted'));
    }

    /**
     * Grava o vínculo administrativo da conta 1, dentro da transação de quem chama.
     *
     * @return bool `false` quando a conta já existia com outro perfil, inativa ou dependente: instalar por cima não promove ninguém.
     */
    private function ensureAdminLink($pdo)
    {
        $conta = $pdo->query("SELECT u.status, u.id_usuarios_pai, u.id_hosts, p.id AS perfil, p.status AS perfil_status FROM usuarios u".
            " LEFT JOIN usuarios_perfis p ON p.id_usuarios_perfis = u.id_usuarios_perfis WHERE u.id_usuarios = 1")->fetch(PDO::FETCH_ASSOC);
        if (!$conta || $conta['status'] !== 'A' || $conta['perfil'] !== ADMIN_PERFIL || $conta['perfil_status'] !== 'A'
            || !empty($conta['id_usuarios_pai']) || !empty($conta['id_hosts'])) return false;

        // Direto do arquivo do domínio instalado: o config.php carregado pode ser o de outro domínio do servidor. Os dois valores
        // são hexadecimais, gravados por configureEnvFile().
        $env = (string) file_get_contents($this->getGestorPath() . '/autenticacoes/' . $this->data['domain'] . '/.env');
        $ler = static fn($chave) => preg_match('/^' . $chave . '="?([0-9a-f]{32})"?\s*$/m', $env, $m) ? $m[1] : '';
        $segredo = $ler('USUARIO_HASH_PASSWORD');
        $instalacao = $ler(ADMIN_ENV_INSTALACAO);

        // Etapa repetida na mesma instalação: o vínculo válido fica como está.
        $consulta = $pdo->prepare('SELECT * FROM ' . ADMIN_TABELA . ' WHERE id_usuarios = 1 AND instalacao_id = ? AND vigente = 1');
        $consulta->execute([$instalacao]);
        $atual = $consulta->fetch(PDO::FETCH_ASSOC);
        if ($atual && $atual['estado'] === 'ativo' && admin_lacre_confere($atual, $segredo)) return true;

        $linha = admin_vinculo_linha(['id_usuarios' => 1, 'instalacao_id' => $instalacao, 'origem' => 'instalador',
            'motivo' => __('admin_link_reason')], $segredo);
        $colunas = array_keys($linha);
        $pdo->prepare('INSERT INTO ' . ADMIN_TABELA . ' (' . implode(', ', $colunas) . ') VALUES (:' . implode(', :', $colunas) . ')')->execute($linha);

        return true;
    }

    /** Registra um aviso não fatal que acompanha o resultado da instalação. */
    private function addWarning($mensagem)
    {
        $this->avisos[] = $mensagem;
        $this->log('⚠️  ' . $mensagem, 'WARNING');
    }

    /** Avisos acumulados durante a instalação. */
    public function getWarnings()
    {
        return $this->avisos;
    }

    /** Sonda CLI da página inicial; evita declarar funcional uma resposta 200 vazia. */
    public function publicAccessReport($transport = null)
    {
        if (!InstallerGuard::isCli()) return ['status' => 'unavailable'];
        $domain = trim((string) ($this->data['domain'] ?? ''));
        if (!preg_match('/^[a-z0-9][a-z0-9.-]*$/i', $domain)) return ['status' => 'unavailable'];
        $ssl = !empty($this->data['ssl_enabled']) && (string) $this->data['ssl_enabled'] !== '0';
        $url = ($ssl ? 'https://' : 'http://') . $domain . ($this->normalizeUrlRaiz($this->data['url_raiz'] ?? '/') ?: '/');
        if ($transport === null) {
            if (!function_exists('curl_init')) return ['status' => 'unavailable'];
            $transport = static function ($url) use ($domain) {
                $ch = curl_init($url);
                curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8,
                    CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_FOLLOWLOCATION => false,
                    CURLOPT_SSL_VERIFYPEER => !str_ends_with(strtolower($domain), '.local'),
                    CURLOPT_SSL_VERIFYHOST => str_ends_with(strtolower($domain), '.local') ? 0 : 2]);
                $body = curl_exec($ch);
                return ['http_status' => (int) curl_getinfo($ch, CURLINFO_HTTP_CODE), 'body' => $body];
            };
        }
        $response = $transport($url);
        $code = (int) ($response['http_status'] ?? 0);
        $body = trim((string) ($response['body'] ?? ''));
        $ok = ($code >= 200 && $code < 300 && $body !== '') || in_array($code, [301, 302, 303, 307, 308], true);
        return ['status' => $ok ? 'ok' : 'failed', 'http_status' => $code, 'bytes' => strlen($body)];
    }

    /**
     * Exige a chave de segurança pré-instalação.
     * No modo web o desbloqueio acontece em index.php, antes de qualquer etapa; aqui é
     * tratada a execução CLI/headless, onde `skip_security_key` é aceito.
     */
    private function assertSecurityKey()
    {
        $chaveExiste = InstallerGuard::readKey($this->baseDir) !== '';

        if (!InstallerGuard::isCli()) {
            if (!empty($this->data['skip_security_key'])) {
                $this->log('skip_security_key ignorado: aceito apenas em execução CLI local.', 'WARNING');
            }
            return;
        }

        if (isset($this->data['skip_security_key']) && (string)$this->data['skip_security_key'] === '1') {
            $this->log('Chave de segurança dispensada por skip_security_key em execução CLI local.');
            return;
        }

        if (InstallerGuard::validateKey($this->baseDir, $this->data['install_key'] ?? '')) {
            $this->log('Chave de segurança validada na execução CLI.');
            return;
        }

        if (!$chaveExiste) {
            $this->log('Nenhuma chave de segurança presente no instalador; execução CLI local liberada.');
            return;
        }

        $this->log('Chave de segurança ausente ou inválida na execução CLI.', 'ERROR');
        throw new Exception(__('security_key_invalid', 'Chave de segurança inválida.'));
    }

    /** Normaliza um URL_RAIZ para o formato `/` ou `/subpasta/`. */
    private function normalizeUrlRaiz($value)
    {
        $value = trim((string)$value);
        if ($value === '') return '';

        $value = str_replace(DIRECTORY_SEPARATOR, '/', $value);
        if (substr($value, 0, 1) !== '/') $value = '/' . $value;
        if (substr($value, -1) !== '/') $value .= '/';

        return preg_replace('#/+#', '/', $value);
    }

    /**
     * Grava o snippet de front-controller do Nginx e reporta o resultado da sonda de rewrite.
     * O arquivo vai para o diretório de instalação (fora da pasta pública) para não ficar
     * acessível pela web depois que o instalador se remove.
     */
    private function setupNginxFrontController($sondaRewrite = null)
    {
        $urlRaiz = $this->detectUrlRaiz();
        $destinoBase = rtrim((string)($this->data['install_path'] ?? ''), DIRECTORY_SEPARATOR . '/');
        if ($destinoBase === '' || !is_dir($destinoBase)) $destinoBase = $this->baseDir;

        $arquivo = $destinoBase . DIRECTORY_SEPARATOR . 'nginx-conn2flow.conf.example';
        if (file_put_contents($arquivo, $this->getNginxSnippet($urlRaiz)) === false) {
            $this->addWarning('Não foi possível gravar o snippet de configuração do Nginx.');
        } else {
            @chmod($arquivo, 0640);
            $this->log("Snippet de configuração do Nginx gravado em {$arquivo}");
        }

        // VirtualHost completo pronto para copiar (REQ-027), ao lado do snippet parcial.
        $this->writeNginxVhostSample($urlRaiz, $destinoBase);

        if ($sondaRewrite === true) {
            $this->log('✅ Rewrite do Nginx confirmado: _gestor-caminho chega ao front-controller.');
        } elseif ($sondaRewrite === false) {
            $this->addWarning('O Nginx não repassou _gestor-caminho ao front-controller. Aplique o nginx-conn2flow.conf.example e recarregue o Nginx.');
        } else {
            $this->addWarning('Não foi possível verificar o rewrite do Nginx automaticamente. Confirme que a diretiva de front-controller está aplicada.');
        }
    }

    /**
     * Conteúdo do snippet Nginx equivalente ao .htaccess do Apache.
     * Contrato validado no BATCH-020: `break` na named location preserva `REQUEST_URI`,
     * fixa o script PHP e evita uma segunda seleção de location.
     */
    private function getNginxSnippet($urlRaiz)
    {
        $urlRaiz = $this->normalizeUrlRaiz($urlRaiz);
        if ($urlRaiz === '') $urlRaiz = '/';

        $snippet = <<<'NGINX'
# Conn2Flow - front-controller do Nginx.
# Inclua estes blocos no `server` do dominio e recarregue: nginx -t && systemctl reload nginx
# O nome `_gestor-caminho` e obrigatorio: sem ele o core interpreta toda requisicao como raiz.

location @C2F_RAIZ@ {
    try_files $uri $uri/ @c2f_rewrite;

    location ~* ^.+\.(jpeg|jpg|png|webp|gif|bmp|ico|svg|css|js)$ {
        expires max;
        # Assets do Conn2Flow sao servidos pelo controlador arquivo-estatico quando
        # nao existem em disco; sem este try_files o Nginx devolveria 404.
        try_files $uri @c2f_rewrite;
    }

    location ~ [^/]\.php(/|$) {
        try_files $uri =404;
        include /etc/nginx/fastcgi_params;
        fastcgi_index index.php;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_pass @C2F_FPM@;
    }
}

location @c2f_rewrite {
    # `break` mantem o processamento nesta location: por isso o FastCGI e despachado
    # aqui mesmo. A interrogacao final impede que o Nginx reanexe a query string original.
    rewrite ^@C2F_RAIZ@(.*)$ @C2F_RAIZ@index.php?_gestor-caminho=$1&$args? break;
    include /etc/nginx/fastcgi_params;
    fastcgi_index index.php;
    fastcgi_param SCRIPT_NAME @C2F_RAIZ@index.php;
    fastcgi_param SCRIPT_FILENAME $document_root@C2F_RAIZ@index.php;
    fastcgi_pass @C2F_FPM@;
}
NGINX;

        return str_replace(
            ['@C2F_RAIZ@', '@C2F_FPM@'],
            [$urlRaiz, $this->detectPhpFpmBackend()],
            $snippet
        ) . PHP_EOL;
    }

    /**
     * Descobre o backend PHP-FPM mais provável para o snippet.
     * O HestiaCP cria um pool por domínio; fora dele vale o socket de maior versão.
     */
    private function detectPhpFpmBackend()
    {
        $candidatos = [];
        foreach (['/run/php', '/var/run/php', '/run/php-fpm', '/var/run/php-fpm'] as $diretorio) {
            if (!is_dir($diretorio)) continue;
            foreach ((array)glob($diretorio . '/*.sock') as $socket) {
                $candidatos[] = $socket;
            }
        }

        if (empty($candidatos)) return 'unix:/run/php/php8.3-fpm.sock';

        $dominio = trim((string)($this->data['domain'] ?? ''));
        if ($dominio !== '') {
            foreach ($candidatos as $socket) {
                if (strpos(basename($socket), $dominio) !== false) return 'unix:' . $socket;
            }
        }

        natsort($candidatos);
        $candidatos = array_values($candidatos);

        return 'unix:' . end($candidatos);
    }

    /** VirtualHost Nginx completo, pronto para copiar e colar (REQ-027). */
    private function getNginxVhostSample($urlRaiz)
    {
        $urlRaiz = $this->normalizeUrlRaiz($urlRaiz);
        if ($urlRaiz === '') $urlRaiz = '/';

        $dominio = trim((string)($this->data['domain'] ?? ''));
        if ($dominio === '') $dominio = 'exemplo.com';

        $docRoot = trim((string)($this->data['document_root'] ?? ''));
        if ($docRoot === '') $docRoot = str_replace(DIRECTORY_SEPARATOR, '/', (string)$this->baseDir);
        $docRoot = rtrim($docRoot, '/');

        $cabecalho = <<<'NGINX'
# Conn2Flow @C2F_VERSAO@ - exemplo de VirtualHost Nginx.
# Ajuste `server_name`, `root` e `fastcgi_pass` conforme o seu servidor, aplique em
# /etc/nginx/sites-available/ e recarregue: nginx -t && systemctl reload nginx

server {
    listen 80;
    server_name @C2F_DOMINIO@;
    root @C2F_DOCROOT@;
    index index.php index.html;

    # O gestor fica fora da pasta publica; arquivos ocultos nunca sao servidos.
    location ~ /\.(?!well-known/) {
        deny all;
        return 404;
    }

NGINX;

        $rodape = PHP_EOL . '}' . PHP_EOL;

        $cabecalho = str_replace(
            ['@C2F_VERSAO@', '@C2F_DOMINIO@', '@C2F_DOCROOT@'],
            [InstallerGuard::VERSION, $dominio, $docRoot],
            $cabecalho
        );

        // O snippet entra indentado dentro do bloco `server`.
        $corpo = $this->getNginxSnippet($urlRaiz);
        $corpo = preg_replace('/^(?!$)/m', '    ', rtrim($corpo));

        return $cabecalho . PHP_EOL . $corpo . $rodape;
    }

    /**
     * Grava `nginx-vhost.conf.sample` e devolve o caminho gravado ('' em caso de falha).
     * Preferimos o diretório de instalação (fora da pasta pública); quando ele ainda não
     * existe — caso do health check antes da instalação — o arquivo fica na pasta do
     * instalador, que é removida inteira em `cleanupInstallerFiles()`.
     */
    private function writeNginxVhostSample($urlRaiz, $destinoBase = null)
    {
        if ($destinoBase === null) {
            $destinoBase = rtrim((string)($this->data['install_path'] ?? ''), DIRECTORY_SEPARATOR . '/');
            if ($destinoBase === '' || !is_dir($destinoBase)) $destinoBase = $this->baseDir;
        }

        $arquivo = $destinoBase . DIRECTORY_SEPARATOR . InstallerGuard::NGINX_SAMPLE_FILE;
        if (file_put_contents($arquivo, $this->getNginxVhostSample($urlRaiz)) === false) {
            $this->addWarning('Não foi possível gravar o ' . InstallerGuard::NGINX_SAMPLE_FILE . '.');
            return '';
        }

        @chmod($arquivo, 0640);
        $this->log("VirtualHost de exemplo do Nginx gravado em {$arquivo}");

        return $arquivo;
    }

    /**
     * Garante que o Apache tenha o `.htaccess` de rewrite já durante o health check.
     * O redirect para HTTPS é removido nesta cópia provisória: o operador pode estar em
     * HTTP puro e a sonda receberia um 301 em vez do resultado do rewrite. O arquivo
     * definitivo é reescrito por `setupPublicAccess()` no fim da instalação.
     */
    private function ensureApacheRewrite()
    {
        $destino = $this->baseDir . DIRECTORY_SEPARATOR . '.htaccess';
        if (is_file($destino)) {
            $this->log('.htaccess já presente na pasta do instalador.');
            return ['acao' => 'existente', 'arquivo' => $destino];
        }

        $origem = $this->baseDir . DIRECTORY_SEPARATOR . 'public-access' . DIRECTORY_SEPARATOR . '.htaccess';
        if (!is_file($origem)) {
            $this->addWarning('Modelo de .htaccess não encontrado em public-access/.');
            return ['acao' => 'indisponivel', 'arquivo' => ''];
        }

        $conteudo = (string)file_get_contents($origem);
        $conteudo = preg_replace('/^\s*RewriteCond\s+%\{HTTPS\}\s+off.*$/m', '', $conteudo);
        $conteudo = preg_replace('/^\s*RewriteRule\s+\^\(\.\*\)\$\s+https:.*$/m', '', $conteudo);
        $conteudo = preg_replace("/\n{3,}/", "\n\n", $conteudo);

        if (file_put_contents($destino, $conteudo) === false) {
            $this->addWarning('Não foi possível gravar o .htaccess na pasta do instalador.');
            return ['acao' => 'falhou', 'arquivo' => ''];
        }

        $this->log("Arquivo .htaccess provisório gravado em {$destino}");

        return ['acao' => 'criado', 'arquivo' => $destino];
    }

    /**
     * Relatório de pré-requisitos do rewrite consumido pelo health check (REQ-027).
     *
     * A sonda HTTP nunca é disparada pelo próprio PHP-FPM em modo web: o instalador roda
     * dentro do mesmo pool e uma requisição a si mesmo pode esgotar os workers. Em modo web
     * quem sonda é o navegador, que devolve o veredito em `rewrite_ok`. Em CLI/headless não
     * há navegador, então o próprio instalador executa `probeRewrite()`.
     */
    public function rewriteProbeReport(array $opcoes = [])
    {
        $urlRaiz = $this->detectUrlRaiz();
        if ($urlRaiz === '') $urlRaiz = '/';

        $relatorio = [
            'status' => 'success',
            'versao' => InstallerGuard::VERSION,
            'web_server' => $this->webServer,
            'web_server_detectado' => InstallerGuard::detectWebServer(),
            'url_raiz' => $urlRaiz,
            'probe_url' => $urlRaiz . InstallerGuard::REWRITE_PROBE,
            'probe_expected' => InstallerGuard::REWRITE_PROBE_OK,
            'rewrite_ok' => null,
            'origem' => 'pendente',
            'snippet' => '',
            'sample_file' => '',
            'htaccess' => null,
        ];

        if ($this->webServer === 'apache') {
            $relatorio['htaccess'] = $this->ensureApacheRewrite();
        } else {
            $relatorio['snippet'] = $this->getNginxSnippet($urlRaiz);
            $arquivo = $this->writeNginxVhostSample($urlRaiz);
            $relatorio['sample_file'] = $arquivo === '' ? '' : basename($arquivo);
        }

        if (array_key_exists('rewrite_ok', $opcoes) && $opcoes['rewrite_ok'] !== null) {
            $relatorio['rewrite_ok'] = (bool)$opcoes['rewrite_ok'];
            $relatorio['origem'] = 'cliente';
        } elseif (InstallerGuard::isCli()) {
            $relatorio['rewrite_ok'] = $this->probeRewrite($urlRaiz);
            $relatorio['origem'] = $relatorio['rewrite_ok'] === null ? 'indisponivel' : 'servidor';
        }

        $veredito = $relatorio['rewrite_ok'] === null
            ? 'indeterminado'
            : ($relatorio['rewrite_ok'] ? 'ativo' : 'inativo');
        $this->log("Health check de rewrite ({$this->webServer}, origem {$relatorio['origem']}): {$veredito}");

        $relatorio['avisos'] = $this->getWarnings();

        return $relatorio;
    }

    /**
     * Confirma que o servidor web injeta `_gestor-caminho` no front-controller.
     * Roda apenas em CLI: no modo web a requisicao atingiria o mesmo pool PHP-FPM que
     * conduz a instalação, com risco de esgotar os workers e travar o processo.
     * Devolve true, false, ou null quando não foi possível concluir a checagem.
     */
    private function probeRewrite($urlRaiz)
    {
        if (!InstallerGuard::isCli()) return null;
        if (!function_exists('curl_init')) return null;

        $domain = trim((string)($this->data['domain'] ?? ''));
        if ($domain === '') return null;

        $urlRaiz = $this->normalizeUrlRaiz($urlRaiz);
        if ($urlRaiz === '') $urlRaiz = '/';

        $ssl = !(empty($this->data['ssl_enabled']) || (string)$this->data['ssl_enabled'] === '0');
        $url = ($ssl ? 'https://' : 'http://') . $domain . $urlRaiz . InstallerGuard::REWRITE_PROBE;

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_FOLLOWLOCATION => false,
            // Sonda local contra o próprio host recém-provisionado: certificados
            // autoassinados são a regra e a resposta apenas alimenta um aviso.
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0,
        ]);
        $corpo = curl_exec($ch);
        $erro = curl_error($ch);
        curl_close($ch);

        if ($corpo === false) {
            $this->log("Sonda de rewrite não concluída em {$url}: {$erro}", 'WARNING');
            return null;
        }

        return strpos((string)$corpo, InstallerGuard::REWRITE_PROBE_OK) !== false;
    }

    /**
     * Determina o URL_RAIZ do gestor.
     * Precedência: `url_raiz` do payload, `document_root` conhecido e, só então, as
     * heurísticas de `$_SERVER`. Em CLI as heurísticas são ignoradas porque apontariam
     * para o caminho físico do runner, gravando um caminho de disco no .env.
     */
    private function detectUrlRaiz()
    {
        $this->log("=== Iniciando detecção de URL_RAIZ ===");

        // 1) Valor explícito do payload (instalações headless e orquestradas).
        $urlRaizPayload = $this->normalizeUrlRaiz($this->data['url_raiz'] ?? '');
        if ($urlRaizPayload !== '') {
            $this->log("✅ URL_RAIZ informado no payload: {$urlRaizPayload}");
            return $urlRaizPayload;
        }

        // 2) DocumentRoot conhecido: o caminho relativo sai da pasta do instalador.
        $docRoot = (string)($this->data['document_root'] ?? ($_SERVER['DOCUMENT_ROOT'] ?? ''));
        if ($docRoot !== '') {
            $docRootReal = realpath($docRoot);
            $baseReal = realpath($this->baseDir);
            $this->log("DOCUMENT_ROOT considerado: " . ($docRootReal ?: $docRoot));
            $this->log("Diretório do instalador: " . ($baseReal ?: $this->baseDir));

            if ($docRootReal && $baseReal) {
                if ($docRootReal === $baseReal) {
                    $this->log("✅ Instalador na raiz do DocumentRoot, retornando '/'");
                    return '/';
                }
                if (strpos($baseReal, $docRootReal . DIRECTORY_SEPARATOR) === 0) {
                    $relativo = substr($baseReal, strlen($docRootReal));
                    $urlRaiz = $this->normalizeUrlRaiz($relativo);
                    if ($urlRaiz !== '') {
                        $this->log("✅ Subpasta detectada pelo DocumentRoot: {$urlRaiz}");
                        return $urlRaiz;
                    }
                }
            }
        }

        // 3) Em CLI não há requisição HTTP: `$_SERVER` descreveria o runner, não o site.
        if (InstallerGuard::isCli()) {
            $this->log("Execução CLI sem url_raiz ou document_root utilizáveis: assumindo '/'", 'WARNING');
            return '/';
        }

        // 4) Fallback web: usar SCRIPT_NAME
        $mainName = $_SERVER['SCRIPT_NAME'] ?? null;
        if ($mainName) {
            $dirPath = dirname($mainName);
            $this->log("Diretório do SCRIPT_NAME: {$dirPath}");
            if ($dirPath !== '/' && !empty($dirPath) && $dirPath !== '.') {
                $urlRaiz = $this->normalizeUrlRaiz($dirPath);
                $this->log("✅ Subpasta detectada via SCRIPT_NAME: {$urlRaiz}");
                return $urlRaiz;
            }
        }

        // 5) Fallback web: usar REQUEST_URI
        if (isset($_SERVER['REQUEST_URI']) && !empty($_SERVER['REQUEST_URI'])) {
            $requestUri = $_SERVER['REQUEST_URI'];
            $this->log("Analisando REQUEST_URI: {$requestUri}");
            $path = parse_url($requestUri, PHP_URL_PATH);
            $dirPath = dirname((string)$path);
            $this->log("Diretório do caminho: {$dirPath}");
            if ($dirPath !== '/' && !empty($dirPath) && $dirPath !== '.') {
                $urlRaiz = $this->normalizeUrlRaiz($dirPath);
                $this->log("✅ Subpasta detectada via REQUEST_URI: {$urlRaiz}");
                return $urlRaiz;
            }
        }

        // 6) Fallback web: padrões conhecidos de pastas de instalação
        $possiblePaths = ['instalador', 'install', 'setup', 'installer'];
        $mainDirName = basename((string)$this->baseDir);
        $parentDirName = basename(dirname((string)$this->baseDir));
        $this->log("Nome do diretório do instalador: {$mainDirName}");
        $this->log("Nome do diretório pai: {$parentDirName}");
        foreach ($possiblePaths as $folder) {
            if ($mainDirName === $folder || $parentDirName === $folder) {
                $urlRaiz = '/' . $folder . '/';
                $this->log("✅ Subpasta detectada por nome de diretório: {$urlRaiz}");
                return $urlRaiz;
            }
        }

        // Padrão: raiz
        $this->log("❌ Nenhuma subpasta detectada, usando raiz: /");
        return '/';
    }
}
