<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * REQ-356 / BL-070 (revisão M4) — as ações AJAX do catálogo de modelos rodando de verdade sobre SQLite em memória:
 * inclusão (limite e item inválido), restauração idempotente, padrão por grupo (texto/multimodal) com gravação na
 * coluna do servidor, soltar o padrão ao desativar ou trocar de grupo, alinhamento quando o formulário muda a
 * coluna e chave redigitada quando o destino muda.
 *
 * O controlador roda num processo à parte, com só as funções do catálogo e da edição (o resto do módulo e o
 * roteador ficam de fora), e stubs de variáveis e de acesso.
 */
final class AdminIaCatalogoSqliteReq356Test extends TestCase
{
    private const MODULO = CONN2FLOW_GESTOR_ROOT . '/modulos/admin-ia/admin-ia.php';

    private static ?array $r = null;

    private static function trecho(string $codigo, string $de, string $ate): string
    {
        $inicio = strpos($codigo, $de);
        $fim = strpos($codigo, $ate, (int)$inicio);
        self::assertNotFalse($inicio, $de);
        self::assertNotFalse($fim, $ate);

        return substr($codigo, $inicio, $fim - $inicio);
    }

    /** Roda o cenário inteiro uma vez e guarda os retratos de cada passo. */
    private static function rodar(): array
    {
        if (self::$r !== null) return self::$r;
        $codigo = (string)file_get_contents(self::MODULO);
        $funcoes = self::trecho($codigo, 'function admin_ia_campos_provedor(', 'function admin_ia_listar(')
            . self::trecho($codigo, 'function admin_ia_ajax_editar(', 'function admin_ia_ajax_testar_conexao(')
            . self::trecho($codigo, '// ==== Catálogo de modelos do servidor', '// ==== Start');
        $raiz = var_export(CONN2FLOW_GESTOR_ROOT, true);
        $chaves = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'req356-chaves-' . bin2hex(random_bytes(4)) . DIRECTORY_SEPARATOR;
        @mkdir($chaves);
        file_put_contents($chaves . 'privada.key', 'chave-privada-de-teste');
        $chavesExport = var_export($chaves, true);

        $script = <<<PHP
<?php
error_reporting(E_ALL);
ini_set('display_errors', 'stderr');
\$_GESTOR = ['linguagem-codigo' => 'pt-br', 'openssl-path' => {$chavesExport}];
\$_CONFIG = ['openssl-password' => 'x'];
require {$raiz} . '/bibliotecas/banco.php';
require {$raiz} . '/bibliotecas/banco-sqlite.php';
function gestor_incluir_biblioteca(\$b){ require_once {$raiz} . '/bibliotecas/' . \$b . '.php'; }
function gestor_variaveis(\$p){ return 'msg:' . \$p['id']; }
function modelo_var_troca_tudo(\$t, \$a, \$b){ return str_replace(\$a, \$b, \$t); }
function gestor_acesso(\$op = false){ return \$GLOBALS['acesso'] ?? true; }
function autenticacao_encriptar_chave_privada(\$p){ return 'cifrada:' . strlen((string)\$p['valor']); }
\$GLOBALS['acesso'] = true;
\$_BANCO = ['tipo' => 'sqlite', 'conexao' => banco_sqlite_conectar(':memory:')];
\$_BANCO['conexao']->exec("CREATE TABLE servidores_ia (id_servidores_ia INTEGER PRIMARY KEY AUTOINCREMENT, nome VARCHAR(255), tipo VARCHAR(50),
    padrao INTEGER DEFAULT 0, chave_api TEXT, status CHAR(1) DEFAULT 'A', url_base VARCHAR(255), modelo VARCHAR(150), modelo_imagem VARCHAR(150),
    data_criacao DATETIME, data_modificacao DATETIME)");
\$_BANCO['conexao']->exec("CREATE TABLE servidores_ia_modelos (id_servidores_ia_modelos INTEGER PRIMARY KEY AUTOINCREMENT, id_servidores_ia INTEGER NOT NULL,
    modelo VARCHAR(150) NOT NULL, nome VARCHAR(255), modalidade VARCHAR(20) NOT NULL DEFAULT 'texto', origem VARCHAR(20) NOT NULL DEFAULT 'manual',
    status CHAR(1) NOT NULL DEFAULT 'A', padrao INTEGER NOT NULL DEFAULT 0, data_criacao DATETIME, data_modificacao DATETIME,
    UNIQUE (id_servidores_ia, modelo))");
\$_BANCO['conexao']->exec("INSERT INTO servidores_ia (nome, tipo, chave_api, url_base, modelo, modelo_imagem) VALUES ('OpenAI', 'openai', 'cifrada', '', '', '')");
\$_BANCO['conexao']->exec("INSERT INTO servidores_ia (nome, tipo, chave_api, url_base, modelo, modelo_imagem) VALUES ('Outro', 'anthropic', 'cifrada', '', '', '')");
\$_BANCO['conexao']->exec("INSERT INTO servidores_ia (nome, tipo, chave_api, url_base, modelo, modelo_imagem) VALUES ('Ollama', 'openai-compativel', 'cifrada', 'http://10.0.0.5/v1', '', '')");
{$funcoes}
function passo(\$opcao, \$pedido){
    global \$_GESTOR;
    \$_REQUEST = \$pedido;
    \$_GESTOR['ajax-json'] = null;
    \$funcao = 'admin_ia_ajax_' . \$opcao;
    \$funcao();
    return \$_GESTOR['ajax-json'];
}
function retrato(\$id = 1){
    global \$_BANCO;
    \$id = (int)\$id;
    \$catalogo = [];
    foreach (\$_BANCO['conexao']->query("SELECT modelo, modalidade, status, padrao, origem FROM servidores_ia_modelos WHERE id_servidores_ia = \$id ORDER BY id_servidores_ia_modelos")->fetchAll(PDO::FETCH_ASSOC) as \$l) {
        \$catalogo[\$l['modelo']] = [\$l['modalidade'], \$l['status'], (int)\$l['padrao'], \$l['origem']];
    }
    \$s = \$_BANCO['conexao']->query("SELECT modelo, modelo_imagem, url_base, chave_api FROM servidores_ia WHERE id_servidores_ia = \$id")->fetch(PDO::FETCH_ASSOC);
    return ['catalogo' => \$catalogo, 'servidor' => \$s];
}
function idm(\$modelo){
    global \$_BANCO;
    \$st = \$_BANCO['conexao']->prepare("SELECT id_servidores_ia_modelos FROM servidores_ia_modelos WHERE modelo = ?");
    \$st->execute([\$modelo]);
    return (int)\$st->fetchColumn();
}
\$r = [];
\$r['adicionar'] = passo('modelos_adicionar', ['id' => 1, 'origem' => 'manual', 'modelos' => json_encode([
    ['modelo' => 'gpt-6-luna', 'nome' => 'Luna', 'modalidade' => 'texto'],
    ['modelo' => 'gpt-x-multi', 'modalidade' => 'multimodal'],
    ['modelo' => 'gpt-image-1', 'modalidade' => 'imagem'],
])]);
\$r['adicionar_repetido'] = passo('modelos_adicionar', ['id' => 1, 'origem' => 'api', 'modelos' => json_encode([['modelo' => 'GPT-6-LUNA', 'modalidade' => 'texto']])]);
\$r['invalido'] = passo('modelos_adicionar', ['id' => 1, 'modelos' => json_encode([['modelo' => 'gpt-ok', 'modalidade' => 'texto'], ['modelo' => "x'; DROP TABLE servidores_ia;--", 'modalidade' => 'texto']])]);
\$r['acima_do_limite'] = passo('modelos_adicionar', ['id' => 1, 'modelos' => json_encode(array_map(function(\$i){ return ['modelo' => 'm-' . \$i, 'modalidade' => 'texto']; }, range(1, 201)))]);
\$r['no_limite'] = passo('modelos_adicionar', ['id' => 2, 'modelos' => json_encode(array_map(function(\$i){ return ['modelo' => 'm-' . \$i, 'modalidade' => 'texto']; }, range(1, 200)))]);
\$r['depois_adicionar'] = retrato();
\$r['restaurar1'] = passo('modelos_restaurar', ['id' => 1]);
\$r['restaurar2'] = passo('modelos_restaurar', ['id' => 1]);
\$r['depois_restaurar'] = retrato();
\$r['padrao_texto'] = passo('modelos_padrao', ['id' => 1, 'id_modelo' => idm('gpt-6-luna')]);
\$r['depois_padrao_texto'] = retrato();
\$r['padrao_multi'] = passo('modelos_padrao', ['id' => 1, 'id_modelo' => idm('gpt-x-multi')]);
\$r['depois_padrao_multi'] = retrato();
\$r['editar_mesmo_grupo'] = passo('modelos_editar', ['id' => 1, 'id_modelo' => idm('gpt-x-multi'), 'nome' => 'Multi', 'modalidade' => 'texto']);
\$r['depois_mesmo_grupo'] = retrato();
\$r['editar_outro_grupo'] = passo('modelos_editar', ['id' => 1, 'id_modelo' => idm('gpt-x-multi'), 'nome' => 'Multi', 'modalidade' => 'imagem']);
\$r['depois_outro_grupo'] = retrato();
\$r['padrao_imagem'] = passo('modelos_padrao', ['id' => 1, 'id_modelo' => idm('gpt-image-1')]);
\$r['desativar_imagem'] = passo('modelos_status', ['id' => 1, 'id_modelo' => idm('gpt-image-1'), 'status' => 'I']);
\$r['depois_desativar'] = retrato();
\$r['padrao_inativo'] = passo('modelos_padrao', ['id' => 1, 'id_modelo' => idm('gpt-image-1')]);
\$r['modelo_de_outro_servidor'] = passo('modelos_status', ['id' => 1, 'id_modelo' => idm('m-1'), 'status' => 'I']);
\$r['servidor_inexistente'] = passo('modelos_listar', ['id' => 99]);
\$GLOBALS['acesso'] = false;
\$r['sem_acesso'] = passo('modelos_listar', ['id' => 1]);
\$GLOBALS['acesso'] = true;
// Formulário de edição muda a coluna `modelo` para um modelo do catálogo: a marca acompanha.
\$base = ['id' => 1, 'nome' => 'OpenAI', 'tipo' => 'openai', 'chave_api' => '******', 'padrao' => 'off', 'url_base' => '', 'modelo_imagem' => ''];
\$r['form_alinha'] = passo('editar', \$base + ['modelo' => 'gpt-4.1-mini']);
\$r['depois_form_alinha'] = retrato();
\$r['form_fora_do_catalogo'] = passo('editar', \$base + ['modelo' => 'gpt-nao-listado']);
\$r['depois_form_fora'] = retrato();
// Destino novo com a chave mascarada: recusa e não grava nada.
\$r['form_destino_sem_chave'] = passo('editar', array_merge(\$base, ['modelo' => 'gpt-nao-listado', 'url_base' => 'https://api.openai.com/v2']));
\$r['form_tipo_sem_chave'] = passo('editar', array_merge(\$base, ['tipo' => 'anthropic', 'modelo' => '']));
\$r['depois_recusas'] = retrato();
\$r['form_destino_com_chave'] = passo('editar', array_merge(\$base, ['modelo' => 'gpt-nao-listado', 'url_base' => 'https://api.openai.com/v2', 'chave_api' => 'sk-nova']));
\$r['depois_chave_nova'] = retrato();
// M-B: provedor sem modelo de texto de fábrica (openai-compativel) nunca fica com `modelo` vazio.
passo('modelos_adicionar', ['id' => 3, 'origem' => 'manual', 'modelos' => json_encode([
    ['modelo' => 'llama-a', 'modalidade' => 'texto'],
    ['modelo' => 'llama-b', 'modalidade' => 'texto'],
    ['modelo' => 'flux-c', 'modalidade' => 'imagem'],
])]);
passo('modelos_padrao', ['id' => 3, 'id_modelo' => idm('llama-a')]);
\$r['compat_inicio'] = retrato(3);
\$r['compat_desativar_promove'] = passo('modelos_status', ['id' => 3, 'id_modelo' => idm('llama-a'), 'status' => 'I']);
\$r['compat_depois_promove'] = retrato(3);
\$r['compat_desativar_ultimo'] = passo('modelos_status', ['id' => 3, 'id_modelo' => idm('llama-b'), 'status' => 'I']);
\$r['compat_trocar_grupo_ultimo'] = passo('modelos_editar', ['id' => 3, 'id_modelo' => idm('llama-b'), 'nome' => 'B', 'modalidade' => 'imagem']);
\$r['compat_depois_recusas'] = retrato(3);
\$r['compat_mesmo_grupo'] = passo('modelos_editar', ['id' => 3, 'id_modelo' => idm('llama-b'), 'nome' => 'B', 'modalidade' => 'multimodal']);
\$r['compat_depois_mesmo_grupo'] = retrato(3);
echo json_encode(\$r);
PHP;
        $arquivo = tempnam(sys_get_temp_dir(), 'req356sql') . '.php';
        file_put_contents($arquivo, $script);
        $saida = [];
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($arquivo) . ' 2>&1', $saida);
        @unlink($arquivo);
        @unlink($chaves . 'privada.key');
        @rmdir($chaves);
        $r = json_decode((string)end($saida), true);
        self::assertIsArray($r, implode("\n", $saida));

        return self::$r = $r;
    }

    public function testAdicionarComLimiteItemInvalidoESemDuplicar(): void
    {
        $r = self::rodar();
        $this->assertSame('success', $r['adicionar']['status']);
        $this->assertSame('msg:msg-models-added', $r['adicionar']['message']);
        $this->assertCount(3, $r['adicionar']['modelos']);
        // Mesmo modelo em outra caixa: nada entra.
        $this->assertSame('msg:msg-models-already', $r['adicionar_repetido']['message']);
        // Um item inválido recusa o lote inteiro; acima de 200, recusa.
        $this->assertSame(['status' => 'error', 'message' => 'msg:msg-models-invalid'], $r['invalido']);
        $this->assertSame(['status' => 'error', 'message' => 'msg:msg-models-invalid'], $r['acima_do_limite']);
        $this->assertSame('success', $r['no_limite']['status']);
        $this->assertCount(200, $r['no_limite']['modelos']);
        $this->assertSame(['gpt-6-luna', 'gpt-x-multi', 'gpt-image-1'], array_keys($r['depois_adicionar']['catalogo']));
        $this->assertSame(['texto', 'A', 0, 'manual'], $r['depois_adicionar']['catalogo']['gpt-6-luna']);
    }

    public function testRestaurarPadroesEIdempotente(): void
    {
        $r = self::rodar();
        // Catálogo de fábrica da OpenAI: gpt-4.1-mini e gpt-image-1 (este já estava): entra só um.
        $this->assertSame('success', $r['restaurar1']['status']);
        $this->assertSame('msg:msg-models-added', $r['restaurar1']['message']);
        $this->assertSame(0, $r['restaurar1']['padroes_faltando']);
        $this->assertSame('msg:msg-models-already', $r['restaurar2']['message']);
        $this->assertSame(['texto', 'A', 0, 'padrao_plataforma'], $r['depois_restaurar']['catalogo']['gpt-4.1-mini']);
        $this->assertSame('manual', $r['depois_restaurar']['catalogo']['gpt-image-1'][3], 'o que já existia não muda');
        $this->assertCount(4, $r['depois_restaurar']['catalogo']);
    }

    public function testPadraoPorGrupoGravaAColunaEDevolveOServidor(): void
    {
        $r = self::rodar();
        $this->assertSame(1, $r['depois_padrao_texto']['catalogo']['gpt-6-luna'][2]);
        $this->assertSame('gpt-6-luna', $r['depois_padrao_texto']['servidor']['modelo']);
        $this->assertSame(['tipo' => 'openai', 'modelo' => 'gpt-6-luna', 'modelo_imagem' => ''], $r['padrao_texto']['servidor']);

        // Multimodal divide o padrão com texto: a marca passa, a coluna acompanha.
        $this->assertSame(0, $r['depois_padrao_multi']['catalogo']['gpt-6-luna'][2]);
        $this->assertSame(1, $r['depois_padrao_multi']['catalogo']['gpt-x-multi'][2]);
        $this->assertSame('gpt-x-multi', $r['padrao_multi']['servidor']['modelo']);
    }

    public function testSoltarPadraoSoQuandoMudaDeGrupoOuDesativa(): void
    {
        $r = self::rodar();
        // B2: multimodal -> texto é o mesmo grupo: mantém a marca e a coluna.
        $this->assertSame(['texto', 'A', 1, 'manual'], $r['depois_mesmo_grupo']['catalogo']['gpt-x-multi']);
        $this->assertSame('gpt-x-multi', $r['depois_mesmo_grupo']['servidor']['modelo']);
        // Texto -> imagem: a marca sai e a coluna volta ao padrão da plataforma (vazio).
        $this->assertSame(['imagem', 'A', 0, 'manual'], $r['depois_outro_grupo']['catalogo']['gpt-x-multi']);
        $this->assertSame('', $r['depois_outro_grupo']['servidor']['modelo']);
        $this->assertSame('', $r['editar_outro_grupo']['servidor']['modelo']);

        $this->assertSame('gpt-image-1', $r['padrao_imagem']['servidor']['modelo_imagem']);
        // Desativar não apaga, tira a marca e solta a coluna.
        $this->assertSame(['imagem', 'I', 0, 'manual'], $r['depois_desativar']['catalogo']['gpt-image-1']);
        $this->assertSame('', $r['depois_desativar']['servidor']['modelo_imagem']);
        $this->assertSame('', $r['desativar_imagem']['servidor']['modelo_imagem']);
        $this->assertSame(['status' => 'error', 'message' => 'msg:msg-model-inactive-default'], $r['padrao_inativo']);
    }

    public function testProvedorSemModeloDeFabricaPromoveOuRecusa(): void
    {
        $r = self::rodar();
        $this->assertSame('llama-a', $r['compat_inicio']['servidor']['modelo']);
        // Desativar o padrão promove outro ativo do mesmo grupo; a coluna acompanha.
        $this->assertSame('success', $r['compat_desativar_promove']['status']);
        $this->assertSame('msg:msg-model-deactivated-promoted', $r['compat_desativar_promove']['message']);
        $this->assertSame('llama-b', $r['compat_desativar_promove']['servidor']['modelo']);
        $this->assertSame(['texto', 'I', 0, 'manual'], $r['compat_depois_promove']['catalogo']['llama-a']);
        $this->assertSame(['texto', 'A', 1, 'manual'], $r['compat_depois_promove']['catalogo']['llama-b']);
        $this->assertSame('llama-b', $r['compat_depois_promove']['servidor']['modelo']);
        // Sem outro ativo no grupo (o de imagem não conta): desativar ou trocar de grupo é recusado e nada muda.
        $this->assertSame(['status' => 'error', 'message' => 'msg:msg-model-last-default'], $r['compat_desativar_ultimo']);
        $this->assertSame(['status' => 'error', 'message' => 'msg:msg-model-last-default'], $r['compat_trocar_grupo_ultimo']);
        $this->assertSame(['texto', 'A', 1, 'manual'], $r['compat_depois_recusas']['catalogo']['llama-b']);
        $this->assertSame('llama-b', $r['compat_depois_recusas']['servidor']['modelo']);
        $this->assertSame('http://10.0.0.5/v1', $r['compat_depois_recusas']['servidor']['url_base']);
        // Mesmo grupo (texto -> multimodal) segue liberado.
        $this->assertSame('success', $r['compat_mesmo_grupo']['status']);
        $this->assertSame(['multimodal', 'A', 1, 'manual'], $r['compat_depois_mesmo_grupo']['catalogo']['llama-b']);
        $this->assertSame('llama-b', $r['compat_depois_mesmo_grupo']['servidor']['modelo']);
    }

    public function testAcessoServidorEModeloDeOutroServidor(): void
    {
        $r = self::rodar();
        $this->assertSame(['status' => 'error', 'message' => 'msg:msg-model-not-found'], $r['modelo_de_outro_servidor']);
        $this->assertSame(['status' => 'error', 'message' => 'msg:msg-server-not-found'], $r['servidor_inexistente']);
        $this->assertSame(['status' => 'error', 'message' => 'msg:msg-access-denied'], $r['sem_acesso']);
    }

    public function testFormularioAlinhaAMarcaDoCatalogo(): void
    {
        $r = self::rodar();
        $this->assertSame('success', $r['form_alinha']['status']);
        $this->assertSame('gpt-4.1-mini', $r['depois_form_alinha']['servidor']['modelo']);
        $this->assertSame(1, $r['depois_form_alinha']['catalogo']['gpt-4.1-mini'][2]);
        foreach (['gpt-6-luna', 'gpt-x-multi'] as $outro) {
            $this->assertSame(0, $r['depois_form_alinha']['catalogo'][$outro][2], $outro);
        }
        // Modelo fora do catálogo: nenhuma linha fica marcada no grupo.
        $this->assertSame('gpt-nao-listado', $r['depois_form_fora']['servidor']['modelo']);
        $this->assertSame([0], array_values(array_unique(array_column($r['depois_form_fora']['catalogo'], 2))));
    }

    public function testDestinoNovoExigeRedigitarAChave(): void
    {
        $r = self::rodar();
        $this->assertSame(['status' => 'error', 'message' => 'msg:msg-key-retype'], $r['form_destino_sem_chave']);
        $this->assertSame(['status' => 'error', 'message' => 'msg:msg-key-retype'], $r['form_tipo_sem_chave']);
        $this->assertSame('', $r['depois_recusas']['servidor']['url_base']);
        $this->assertSame('cifrada', $r['depois_recusas']['servidor']['chave_api']);

        $this->assertSame('success', $r['form_destino_com_chave']['status']);
        $this->assertSame('https://api.openai.com/v2', $r['depois_chave_nova']['servidor']['url_base']);
        $this->assertSame('cifrada:7', $r['depois_chave_nova']['servidor']['chave_api']);
    }
}
