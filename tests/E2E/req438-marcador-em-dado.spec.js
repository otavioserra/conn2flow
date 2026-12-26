/**
 * REQ-438: marcador de variável digitado por visitante ou guardado no nome de alguém é só texto, na busca pública e no painel.
 * Gestor real (PHP, sessão, roteador) sobre SQLite.
 *
 *   npx playwright test tests/E2E/req438-marcador-em-dado.spec.js --reporter=line
 */
import { expect, test } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import path from 'node:path';
import { entrar, NAVEGADOR, SENHA, subirGestor } from './apoio/gestor-sqlite.js';

test.use({ ...NAVEGADOR, trace: 'off' });
test.describe.configure({ timeout: 120_000 });

const RAIZ = path.resolve(__dirname, '../..');
const IDIOMAS = [['pt-br', ''], ['en', 'en/']];
let lado, gestor;

const sql = (comando, ...valores) => execFileSync('php', ['-r', '$p=new PDO("sqlite:".$argv[1],null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$p->exec("PRAGMA busy_timeout=5000");$q=$p->prepare($argv[2]);$q->execute(array_slice($argv,3));echo json_encode($q->fetchAll(PDO::FETCH_ASSOC));', lado.banco, comando, ...valores], { cwd: RAIZ, encoding: 'utf8' });
const inserir = (tabela, dados) => sql(`INSERT INTO ${tabela} (${Object.keys(dados)}) VALUES (${Object.keys(dados).map(() => '?')})`, ...Object.values(dados));

test.beforeAll(async () => {
    gestor = await subirGestor();
    lado = gestor.desligada;
    for (const [idioma] of IDIOMAS) {
        inserir('variaveis', { language: idioma, id: 'global-438', valor: 'VALOR-438-GLOBAL', tipo: 'string' });
        inserir('variaveis', { language: idioma, modulo: 'admin-environment', id: 'modulo-438', valor: 'VALOR-438-MODULO', tipo: 'string' });
        // Esta a página do próprio módulo pode ler: só o escape do dado impede a troca.
        inserir('variaveis', { language: idioma, modulo: 'perfil-usuario', id: 'perfil-438', valor: 'VALOR-438-PERFIL', tipo: 'string' });
    }
    // Sem versão em inglês do layout da busca, a página distribuída sai em branco: aqui ela usa outro do Core.
    sql("UPDATE paginas SET layout_id='layout-pagina-sem-permissao-tailwind' WHERE id='pages-index-search' AND language='en'");
});
test.afterAll(async () => { await gestor?.parar(); });

const TERMOS = {
    'variável global': '@[[global-438]]@',
    'variável de módulo': '@[[modulo-438]]@',
    maiúsculas: '@[[MODULO-438]]@',
    'no meio do texto, repetido': 'antes @[[modulo-438]]@ e @[[modulo-438]]@ depois',
    'sem arrobas': '[[modulo-438]]',
    'arrobas dobradas': '@@[[modulo-438]]@@',
    'entidades HTML': '&#64;[[modulo-438]]@ &commat;&lbrack;&lbrack;modulo-438]]@ @&#91;&#91;modulo-438]]@',
    aninhado: '@[@[[global-438]]@[modulo-438]]@ @[[@[[modulo-438]]@]]@',
    'partido por variável do índice': '@[[page_total]][[modulo-438]]@ @[[[search]][modulo-438]]@',
    'partido por comentário e controle': '@<!-- x -->[[modulo-438]]@ @[\u200b[modulo-438]]@',
    'variável de sistema': '@[[pagina#url-full-http]]@ @[[usuario#nome]]@',
    widget: '@[[widgets#pages-index->render({"grupo_slug":"padrao"})]]@',
    'texto comum': 'João & Maria "D\'Ávila" <b> [filial] @perfil ana@exemplo.test',
};

for (const [idioma, prefixo] of IDIOMAS) test(`busca pública, ${idioma}: o termo do visitante volta como texto`, async ({ page }) => {
    await page.context().route((url) => url.origin !== lado.base, (rota) => rota.abort());
    const conferir = async (consulta, esperado, nome) => {
        const resposta = await page.goto(`${lado.base}/${prefixo}pages-index-search/?search=${consulta}`);
        const html = await resposta.text();
        expect(resposta.status(), nome).toBe(200);
        expect.soft(html, nome).not.toContain('VALOR-438');
        expect.soft(await page.locator('.pages-index-search').evaluateAll((campos) => campos.map((c) => c.value)), nome).toEqual([esperado]);
        // A mesma busca pelo AJAX público.
        const ajax = await page.evaluate(async (termo) => {
            const dados = new URLSearchParams({ ajax: 'sim', ajaxOpcao: 'pages-index-load', ajaxRegistroId: 'padrao', ajaxWidgets: window.gestor.widgetsToAjax, 'params[busca]': termo, 'params[pagina]': '1' });
            return (await fetch(location.pathname, { method: 'POST', body: dados })).text();
        }, esperado);
        expect.soft(JSON.parse(ajax).status, nome).toBe('Ok');
        expect.soft(ajax, nome).not.toContain('VALOR-438');
    };
    for (const [nome, termo] of Object.entries(TERMOS)) await conferir(encodeURIComponent(termo), termo, nome);
    // Codificado duas vezes, só a primeira camada sai.
    const simples = encodeURIComponent('@[[modulo-438]]@');
    await conferir(encodeURIComponent(simples), simples, 'codificação dupla');
});

test('nome de usuário e de envio com marcador ou HTML é só texto no painel', async ({ page }) => {
    const nomear = (id, nome) => sql('UPDATE usuarios SET nome=?, primeiro_nome=? WHERE id_usuarios=?', nome, nome, id);
    const hostil = 'Ana @[[modulo-438]]@ </title><i id="solto-438">';
    const comum = 'José D\'Ávila & Cia [Filial] ana@b.test';
    const envio = 'Visitante @[[modulo-438]]@ </title><i id="solto-438">';
    const quando = '2026-12-01 00:00:00';
    inserir('historico', { id_usuarios: 902, modulo: 'usuarios', id: '902', versao: 1, campo: 'form-name-label', valor_antes: '@[[modulo-438]]@', valor_depois: comum, data: quando });
    inserir('forms_submissions', { id: 'envio-438', form_id: 'contato', name: envio, language: 'pt-br', status: 'A', form_status: 'new', created_at: quando, updated_at: quando, fields_values: '{"fields":[]}' });
    await entrar(page, lado, 901);
    await page.waitForLoadState('load');

    const abrir = async (rota) => {
        const resposta = await page.goto(`${lado.base}/${rota}`);
        expect(resposta.status(), rota).toBe(200);
        expect.soft(await resposta.text(), rota).not.toContain('VALOR-438');
        expect.soft(await page.locator('#solto-438').count(), rota).toBe(0);
    };
    for (const nome of [hostil, comum]) {
        nomear(901, nome);
        nomear(902, nome);
        await abrir('perfil-usuario/');
        expect.soft(await page.title()).toContain(nome);
        await expect.soft(page.locator('.c2fc-topbar-user-name').first()).toHaveText(nome);
        await abrir('dashboard-site-toolbar/');
        await expect.soft(page.locator('[data-c2f-tb-compactar="2"]').filter({ hasText: nome }).first()).toHaveText(nome);
        await abrir('usuarios/editar/?id=ficticia-902');
        expect.soft(await page.title()).toContain(nome);
        const historico = page.locator('.c2fc-lista-historico');
        await expect.soft(historico.locator('.header a').first()).toHaveText(nome);
        await expect.soft(historico).toContainText('@[[modulo-438]]@');
        await expect.soft(historico).toContainText(comum);
    }
    await abrir('forms-submissions/view/?id=envio-438');
    expect.soft(await page.title()).toContain(envio);
});

test('id do registro vindo do pedido não vira variável na página', async ({ page }) => {
    sql("INSERT INTO paginas (id_usuarios,nome,id,language,caminho,layout_id,tipo,html,framework_css,sem_permissao,status,versao) SELECT 1,nome,'registro-438',language,'registro-438/',layout_id,'pagina',?,framework_css,1,'A',1 FROM paginas WHERE id='redefinir-senha' AND language='pt-br'", '<p id="alvo-438">@[[pagina#registro-id]]@</p>');
    for (const id of ['@[[modulo-438]]@', 'registro-comum-1']) {
        await page.goto(`${lado.base}/registro-438/?ajaxRegistroId=${encodeURIComponent(id)}`);
        await expect.soft(page.locator('#alvo-438')).toHaveText(id);
    }
});

/** Marcador pronto e marcador que só se completa na troca de outro campo da mesma tela. */
const MARCADORES = ['@[[modulo-438]]@', '@#nome_do_meio#[[modulo-438]]@', '@#ultimo_nome#[[modulo-438]]@', '@[#nome_do_meio#[modulo-438]]@'];

/** A conta 902 vira conta comum: só os módulos do perfil Consumidores, mais a equipe. */
function contaComum() {
    const [{ p, id }] = JSON.parse(sql("SELECT id_usuarios_perfis p, id FROM usuarios_perfis WHERE id='consumidores' ORDER BY 1 LIMIT 1"));
    sql('UPDATE usuarios SET id_usuarios_perfis=? WHERE id_usuarios=902', p);
    return { p, id };
}

test('conta comum: nome com colchetes vai e volta igual e não lê variável de outro módulo', async ({ page }) => {
    contaComum();
    await entrar(page, lado, 902);
    await page.waitForLoadState('load');
    // Cada gravação consome a confirmação de senha.
    const editar = async () => {
        await page.goto(`${lado.base}/restrict-area/?redirect=${encodeURIComponent('perfil-usuario/')}&mudar-nome=sim`);
        const senha = page.locator('[name="senha"]').first();
        await senha.fill(SENHA);
        await Promise.all([page.waitForURL((u) => u.pathname === '/perfil-usuario/'), senha.evaluate((e) => e.form.submit())]);
        return page.goto(`${lado.base}/perfil-usuario/?mudar-nome=sim`);
    };
    const campo = page.locator('#perfil-campo-nome');
    const salvo = () => JSON.parse(sql('SELECT nome, primeiro_nome, ultimo_nome, nome_do_meio FROM usuarios WHERE id_usuarios=902'))[0];
    const gravar = async (nome) => {
        await campo.fill(nome);
        await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), campo.evaluate((e) => e.form.submit())]);
        expect(salvo().nome).toBe(nome);
    };
    for (const nome of ['José [Filial] D\'Ávila & "Cia" [1]', '[[Ana]] #email# [x] &#91;y&#91;', ...MARCADORES]) {
        await editar();
        await gravar(nome);
        const resposta = await editar();
        expect.soft(await resposta.text(), nome).not.toContain('VALOR-438');
        // O que o campo devolve, regravado, não muda o dado.
        if (!nome.includes('#')) await expect.soft(campo).toHaveValue(nome);
        if (!nome.includes('#')) await expect.soft(page.locator('dd.first-name').first()).toHaveText(salvo().primeiro_nome);
        if (nome.includes('Filial')) {
            await gravar(`${await campo.inputValue()} [2]`);
            expect(salvo()).toEqual({ nome: `${nome} [2]`, primeiro_nome: 'José', ultimo_nome: '[2]', nome_do_meio: '[Filial] D\'Ávila & "Cia" [1]' });
        }
    }
    // Nome do perfil: na equipe, quem escreve é o titular e quem vê é o membro.
    sql("UPDATE usuarios_perfis SET nome=? WHERE id='consumidores'", '@[[modulo-438]]@ <i id="solto-438">');
    const perfil = await page.goto(`${lado.base}/perfil-usuario/`);
    expect.soft(await perfil.text()).not.toContain('VALOR-438');
    expect.soft(await page.locator('#solto-438').count()).toBe(0);
    sql("UPDATE usuarios_perfis SET nome='Consumidores' WHERE id='consumidores'");
    // A barra do site também devolve o que veio no pedido.
    const barra = await page.goto(`${lado.base}/dashboard-site-toolbar/?page_id=${encodeURIComponent('@[[modulo-438]]@')}`);
    expect.soft(await barra.text()).not.toContain('VALOR-438');
    await expect.soft(page.locator('#c2f-toolbar-root')).toHaveAttribute('data-page-id', '@[[modulo-438]]@');
});

test('conta comum: chave de API e equipe mostram o nome digitado como texto', async ({ page }) => {
    const { p, id } = contaComum();
    const nomes = [...MARCADORES, 'Filial [Sul] & D\'Ávila', 'x</td><i id="solto-438">'];
    sql('UPDATE usuarios SET nome=?, primeiro_nome=?, nome_do_meio=NULL, ultimo_nome=NULL WHERE id_usuarios=902', 'Titular', 'Titular');
    sql('UPDATE usuarios_perfis SET sub_users_active=1, max_sub_users=-1 WHERE id_usuarios_perfis=?', p);
    sql("INSERT INTO usuarios_perfis_modulos (perfil, modulo) SELECT ?, 'equipe' WHERE NOT EXISTS (SELECT 1 FROM usuarios_perfis_modulos WHERE perfil=? AND modulo='equipe')", id, id);
    nomes.forEach((nome, i) => {
        inserir('usuarios_api_tokens', { id_usuarios: 902, nome, token_prefix: `c2f_${i}`, token_hash: `hash-438-${i}`, escopos: '["read"]', status: 'A', data_criacao: '2026-12-01 00:00:00' });
        inserir('usuarios_perfis', { id_usuarios_perfis: 9500 + i, id: `equipe-438-${i}`, nome, language: 'pt-br', status: 'A', versao: 1, id_usuarios_dono: 902 });
        inserir('usuarios', { id_usuarios: 9500 + i, id_usuarios_pai: 902, id_usuarios_perfis: 9500 + i, id: `membro-438-${i}`, nome, usuario: `membro438${i}`, email: `"@[[modulo-438]]@${i}"@b.test`, senha: 'x', status: 'A', versao: 1 });
    });
    await entrar(page, lado, 902);
    await page.waitForLoadState('load');
    const abrir = async (rota) => {
        const resposta = await page.goto(`${lado.base}/${rota}`);
        expect(new URL(page.url()).pathname).toBe(`/${rota}`);
        expect.soft(await resposta.text(), rota).not.toContain('VALOR-438');
        expect.soft(await page.locator('#solto-438').count(), rota).toBe(0);
    };
    const ordem = (lista) => [...lista].sort();

    await abrir('perfil-usuario/');
    const revogar = page.locator('#seg-api-tokens [data-id][aria-label]');
    expect.soft(ordem(await revogar.evaluateAll((b) => b.map((e) => e.getAttribute('aria-label').replace(/^[^:]*: /, ''))))).toEqual(ordem(nomes));
    expect.soft(ordem(await revogar.evaluateAll((b) => b.map((e) => e.closest('tr').cells[0].textContent)))).toEqual(ordem(nomes));

    await abrir('equipe/');
    const linhas = page.locator('#equipe-lista tbody tr');
    expect.soft(ordem(await linhas.evaluateAll((l) => l.map((e) => e.cells[0].textContent)))).toEqual(ordem(nomes));
    expect.soft(ordem(await page.locator('.btn-equipe-editar').evaluateAll((l) => l.map((e) => e.dataset.nome)))).toEqual(ordem(nomes));
    expect.soft(await linhas.first().locator('td').nth(1).textContent()).toMatch(/^"@\[\[modulo-438\]\]@\d"@b\.test$/);
    expect.soft(ordem(await linhas.first().locator('select option').allTextContents())).toEqual(ordem(nomes));
    // O diálogo de edição recebe o nome inteiro, pronto para regravar.
    await page.locator('.btn-equipe-editar[data-id="9504"]').click();
    await expect.soft(page.locator('#equipe-nome')).toHaveValue(nomes[4]);
});

test('envio de formulário: rótulo, nome e valores saem como texto', async ({ page }) => {
    const [a, b] = ['@[[modulo-438]]@ <i id="solto-438">', '@#form_id#[[modulo-438]]@'];
    const campos = [{ name: 'c1', type: 'text', label: a }, { name: 'c2', type: 'textarea', label: 'Obra [A]' }, { name: 'c3', type: 'email', label: 'E-mail' }];
    inserir('forms', { id: 'rotulo-438', name: 'Rótulo', language: 'pt-br', status: 'A', fields_schema: JSON.stringify({ fields: campos }) });
    const quando = '2026-12-01 00:00:00';
    inserir('forms_submissions', { id: 'rotulo-438', form_id: 'rotulo-438', name: b, language: 'pt-br', status: 'A', form_status: 'new', created_at: quando, updated_at: quando, fields_values: JSON.stringify({ fields: [{ name: 'c1', value: '@#reply_email#[[modulo-438]]@' }, { name: 'c2', value: a }, { name: 'c3', value: '@[#id_numerico#[modulo-438]]@' }] }) });
    // Tentativa de senha: o navegador do visitante fica no histórico da conta.
    inserir('historico', { id_usuarios: 902, modulo: 'usuarios', id: '902', versao: 1, alteracao: 'reset-password', alteracao_txt: '<b>Navegador-438 @[[modulo-438]]@</b>', data: quando });
    await entrar(page, lado, 901);
    await page.waitForLoadState('load');
    let resposta = await page.goto(`${lado.base}/forms-submissions/view/?id=rotulo-438`);
    expect(resposta.status()).toBe(200);
    expect.soft(await resposta.text()).not.toContain('VALOR-438');
    expect.soft(await page.locator('#solto-438').count()).toBe(0);
    for (const rotulo of [a, 'Obra [A]', 'E-mail']) await expect.soft(page.locator('td strong').getByText(rotulo, { exact: true })).toHaveCount(1);
    resposta = await page.goto(`${lado.base}/usuarios/editar/?id=ficticia-902`);
    expect.soft(await resposta.text()).not.toContain('VALOR-438');
    await expect.soft(page.locator('.c2fc-lista-historico b').filter({ hasText: 'Navegador-438' })).toHaveText('Navegador-438 @[[modulo-438]]@');
});

for (const [conta, rotas] of [['visitante', ['validate-user/']], ['conta comum', ['validate-user/', 'restrict-area/']]]) test(`query string do pedido volta igual no formulário, ${conta}`, async ({ page }) => {
    await page.context().route((url) => url.origin !== lado.base, (rota) => rota.abort());
    if (conta !== 'visitante') await entrar(page, lado, 902);
    const consultas = {
        'variável global': 'a=@[[global-438]]@',
        'variável do módulo da página': 'a=@[[perfil-438]]@',
        'arrobas dobradas': 'a=@@[[global-438]]@@&b=[[global-438]]',
        aninhado: 'a=@[@[[global-438]]@[global-438]]@',
        'entidades HTML': 'a=&#91;&amp;&lt;b&gt;&quot;'.replace(/#/g, '%23'),
        'texto comum': 'redirect=usuarios%2Feditar%2F%3Fid%3D1&nome=Jo%C3%A3o+%26+Cia&acento=ção&desconto=10%25&lista[]=1&lista[]=[2]&vazio=&aspas="\'&menor=<i>',
    };
    for (const [idioma, prefixo] of IDIOMAS) for (const rota of rotas) for (const [nome, consulta] of Object.entries(consultas)) {
        const caso = `${idioma} ${rota} ${nome}`;
        const resposta = await page.goto(`${lado.base}/${prefixo}${rota}?${consulta}`);
        const html = await resposta.text(), pedida = new URL(resposta.request().url()).search.slice(1);
        expect(resposta.status(), caso).toBe(200);
        expect.soft(html, caso).not.toContain('VALOR-438');
        const campo = page.locator('input[name$="-querystring"]');
        // O valor que o formulário envia de volta é a query string que o navegador pediu.
        expect.soft(await campo.evaluate((c) => new FormData(c.form).get(c.name)), caso).toBe(pedida);
    }
});
