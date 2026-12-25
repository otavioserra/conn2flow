/**
 * REQ-440: o modo consolidado no Gestor real (roteador, banco, editor de páginas e Editbar), sobre SQLite temporário e sem Lab.
 * A ativação e os artefatos ficam na raiz do Gestor; por isso o teste sobe uma CÓPIA dele em pasta temporária, com um projeto
 * fictício e o bundle gerado pelo próprio build com o Tailwind real. A árvore do repositório não é tocada.
 *
 *   npx playwright test tests/E2E/req440-consolidado-gestor.spec.js --reporter=line --workers=1
 */
import { expect, test } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { entrar, NAVEGADOR } from './apoio/gestor-sqlite.js';

const RAIZ = path.resolve(__dirname, '../..');
test.use({ ...NAVEGADOR, trace: 'off', viewport: { width: 1280, height: 900 } });
test.describe.configure({ mode: 'serial', timeout: 120_000 });

let copia, gestor, lado;
const ligacoes = [];
const sql = (comando, ...valores) => JSON.parse(execFileSync('php', ['-r', '$p=new PDO("sqlite:".$argv[1],null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$p->exec("PRAGMA busy_timeout=5000");$q=$p->prepare($argv[2]);$q->execute(array_slice($argv,3));echo json_encode($q->fetchAll(PDO::FETCH_ASSOC));', lado.banco, comando, ...valores], { encoding: 'utf8' }));
const projeto = (acao) => JSON.parse(execFileSync('php', [path.join(copia, 'tests/Fixtures/req440/projeto.php'), acao, path.join(copia, 'gestor'), lado.banco], { cwd: copia, encoding: 'utf8' }).trim().split('\n').pop());

test.beforeAll(async () => {
    test.setTimeout(240_000);
    copia = fs.realpathSync(fs.mkdtempSync(path.join(os.tmpdir(), 'c2f-req440-')));
    const foraDaCopia = ['autenticacoes', 'logs', 'temp', 'vendor', '.tailwind-build'].map((nome) => path.join(RAIZ, 'gestor', nome));
    fs.cpSync(path.join(RAIZ, 'gestor'), path.join(copia, 'gestor'), { recursive: true, filter: (origem) => !foraDaCopia.includes(origem) });
    for (const nome of ['autenticacoes', 'logs', 'temp']) fs.mkdirSync(path.join(copia, 'gestor', nome));
    for (const nome of ['cli', 'tests/Fixtures', 'tests/E2E/apoio']) fs.cpSync(path.join(RAIZ, nome), path.join(copia, nome), { recursive: true });
    fs.copyFileSync(path.join(RAIZ, 'package.json'), path.join(copia, 'package.json'));
    for (const nome of ['vendor', 'node_modules', 'gestor/vendor']) {
        const origem = path.join(RAIZ, nome);
        if (!fs.existsSync(origem)) continue;
        fs.symlinkSync(fs.realpathSync(origem), path.join(copia, nome), 'junction');
        ligacoes.push(path.join(copia, nome));
    }
    // O apoio serve a raiz em que está: carregado da cópia, sobe a cópia. O Playwright só converte módulos no require.
    const { subirGestor } = require(path.join(copia, 'tests/E2E/apoio/gestor-sqlite.js'));
    gestor = await subirGestor();
    lado = gestor.ligada;
    expect(projeto('criar').layouts).toEqual(['layout-coberto']);
});
test.afterAll(async () => {
    await gestor?.parar();
    // Os atalhos saem antes: a remoção recursiva nunca pode alcançar o que está do outro lado deles.
    for (const atalho of ligacoes) if (fs.lstatSync(atalho).isSymbolicLink()) fs.unlinkSync(atalho);
    if (copia && ligacoes.every((atalho) => !fs.existsSync(atalho))) fs.rmSync(copia, { recursive: true, force: true, maxRetries: 10, retryDelay: 100 });
});

const LINK = 'link[data-tailwind-role="project-bundle"]';
const estilo = (alvo, id, p) => alvo.evaluate(([i, prop]) => getComputedStyle(document.getElementById(i))[prop], [id, p]);
/** Papel de cada folha do <head> do projeto, na ordem do documento. */
const folhas = (alvo) => alvo.evaluate(() => [...document.querySelectorAll('[data-tailwind-role], style[data-c2f-css-role="compiled"], style[data-c2f-css-role="authored"]')]
    .map((el) => el.dataset.tailwindRole ?? el.dataset.c2fCssRole));
const abrir = async (page, rota) => { const r = await page.goto(`${lado.base}/${rota}`); expect(r.status()).toBe(200); return r; };
const LEGADO = ['layout-precompiled', 'page-precompiled', 'authored', 'authored'];

test('página pública coberta: um <link> versionado no lugar das folhas, servido pela rota de assets', async ({ page }) => {
    const css = page.waitForResponse((r) => r.url().includes('/tailwind-projeto/consolidado.css'));
    await abrir(page, 'req440-coberta/');
    expect(await folhas(page)).toEqual(['project-bundle', 'authored', 'authored']);

    const resposta = await css, token = JSON.parse(fs.readFileSync(path.join(copia, 'gestor/assets/asset-versions.json'), 'utf8')).owners['tailwind-projeto'];
    expect(token).toMatch(/^[\w.-]{6,}$/);
    expect(new URL(resposta.url()).search).toBe(`?v=${token}`);
    expect([resposta.status(), resposta.headers()['content-type'].split(';')[0]]).toEqual([200, 'text/css']);
    expect(await resposta.text()).toBe(fs.readFileSync(path.join(copia, 'gestor/assets/tailwind-projeto/consolidado.css'), 'utf8'));

    for (const [largura, display] of [[1280, 'flex'], [393, 'none']]) {
        await page.setViewportSize({ width: largura, height: 900 });
        expect(await estilo(page, 'menu', 'display'), `${largura} px`).toBe(display);
        expect(await estilo(page, 'oculto', 'display')).toBe('none');
    }
});

test('layout fora da lista segue o legado, com o conflito que o modo resolve', async ({ page }) => {
    await abrir(page, 'req440-fora/');
    expect(await folhas(page)).toEqual(LEGADO);
    expect(await estilo(page, 'menu', 'display')).toBe('none');
});

test('iframe, painel e layout trocado por perfil', async ({ page }) => {
    await abrir(page, 'req440-coberta/?paginaIframe=sim');
    await expect(page.locator(LINK)).toHaveCount(0);
    await expect(page.locator('#menu')).toHaveCount(0);

    await entrar(page, lado, 901);
    for (const rota of ['dashboard/', 'admin-paginas/', 'admin-paginas/editar/?id=req440-coberta']) {
        await abrir(page, rota);
        await expect(page.locator(LINK), rota).toHaveCount(0);
    }
    // O mapa por perfil só vale em página que exige login; nas públicas o roteador não identifica o usuário.
    await abrir(page, 'req440-perfil-sai/');
    expect(await page.locator('#menu').getAttribute('data-layout')).toBe('layout-fora');
    expect(await folhas(page)).toEqual(LEGADO);
    await abrir(page, 'req440-perfil-entra/');
    expect(await page.locator('#menu').getAttribute('data-layout')).toBe('layout-coberto');
    expect(await folhas(page)).toEqual(['project-bundle', 'authored', 'authored']);
});

/** O que foi gravado é só o delta, e a página publicada segue a ordem do Tailwind até e depois de o build absorvê-lo. */
async function conferirPublicada(browser, id) {
    const [{ css_compiled: delta, html }] = sql('SELECT css_compiled, html FROM paginas WHERE id=?', id);
    expect(html).toMatch(/id="caixa" class="[^"]*\bp-13\b/);
    expect(html).toContain('lg:p-4');
    expect(delta).toContain('.p-13 {');
    expect(delta).toContain(':where(.p-13)');
    expect(delta).not.toMatch(/box-sizing|\.hidden|@layer base \{/);
    expect(delta.length, 'delta pequeno').toBeLessThan(4000);

    const page = await (await browser.newContext()).newPage();
    await page.context().route((u) => u.origin !== lado.base, (r) => r.abort());
    const medir = async (nome) => {
        for (const [largura, caixa, menu, lateral] of [[1280, '16px', 'flex', '32px'], [393, '52px', 'none', '0px']]) {
            await page.setViewportSize({ width: largura, height: 900 });
            await abrir(page, `${id}/`);
            expect([await estilo(page, 'caixa', 'paddingTop'), await estilo(page, 'menu', 'display'), await estilo(page, 'lateral', 'paddingTop')], `${nome}, ${largura} px`).toEqual([caixa, menu, lateral]);
        }
    };
    await medir('com o delta');
    expect(await folhas(page)).toEqual(['project-bundle', 'compiled', 'authored', 'authored']);

    const antes = await page.locator(LINK).getAttribute('href');
    projeto('gerar');
    await medir('delta absorvido');
    expect(await folhas(page)).toEqual(['project-bundle', 'authored', 'authored']);
    expect(await page.locator(LINK).getAttribute('href'), 'token novo').not.toBe(antes);
    expect(sql('SELECT css_compiled FROM paginas WHERE id=?', id)[0].css_compiled, 'o dado gravado não muda').toBe(delta);
    await page.context().close();
}

const codigo = (page, seletor, valor) => page.evaluate(([s, v]) => {
    const editor = document.querySelector(`textarea.${s}`)?.nextElementSibling?.CodeMirror;
    if (editor && v !== undefined) editor.setValue(v);
    return editor ? editor.getValue() : null;
}, [seletor, valor]);
/** Abre um editor do painel, troca o HTML e salva pelo formulário; o CSS compilado é gerado pelo próprio editor. */
async function salvarNoPainel(page, rota, trocar) {
    await abrir(page, rota);
    await expect.poll(() => codigo(page, 'codemirror-html')).toContain('lg:p-4');
    const config = await page.evaluate(() => ({ baseline: atob(gestor.html_editor.cssPrecompiledBase64), consolidado: gestor.html_editor.cssPrecompiledConsolidado }));
    await codigo(page, 'codemirror-html', trocar(await codigo(page, 'codemirror-html')));
    await page.locator('.editorHtmlVisual').first().evaluate((el) => el.dispatchEvent(new MouseEvent('mouseup', { bubbles: true, button: 0 })));
    await expect(page.locator('dialog.previsualizar')).toHaveAttribute('open', '');
    await expect.poll(() => codigo(page, 'codemirror-css-compiled'), { timeout: 15_000 }).toContain('.p-13');
    await Promise.all([page.waitForNavigation(), page.evaluate(() => document.querySelector('textarea.codemirror-html').form.requestSubmit())]);
    return config;
}
// p-13: válida no Tailwind 4 e em nenhum recurso do Core; uma classe que o bundle já tivesse não geraria delta.
const comNova = (html) => html.replace('id="caixa" class="lg:p-4"', 'id="caixa" class="p-13 lg:p-4"');

test('editor de páginas: o p-13 novo é salvo como delta e publicado na ordem certa', async ({ page, browser }) => {
    await entrar(page, lado, 901);
    const { baseline, consolidado } = await salvarNoPainel(page, 'admin-paginas/editar/?id=req440-editor', comNova);
    expect(consolidado).toBe(true);
    expect(baseline).toBe(fs.readFileSync(path.join(copia, 'gestor/assets/tailwind-projeto/consolidado.css'), 'latin1'));
    await conferirPublicada(browser, 'req440-editor');
});

test('Editbar na página pública: mesmo ciclo', async ({ page, browser }) => {
    // O bundle de um teste anterior já tem o p-13: volta ao projeto sem ele.
    sql("UPDATE paginas SET html=replace(html,'p-13 lg:p-4','lg:p-4'), css_compiled=NULL WHERE id LIKE 'req440-%'");
    projeto('gerar');
    await entrar(page, lado, 901);
    await abrir(page, 'req440-editbar/');
    const barra = page.frameLocator('#c2f-site-toolbar'), clicar = (botao) => barra.locator(botao).evaluate((el) => el.click());
    await expect(barra.locator('#c2f-toolbar-bar')).toBeVisible();
    await clicar('#c2f-toolbar-edit');
    await expect(barra.locator('#c2f-toolbar-editbar')).toBeVisible();
    // O CodeMirror do modal é o último passo da carga: só depois dele a barra aceita salvar.
    await page.waitForFunction(() => window.CodeMirrorHtmlEditor && window.HtmlEditorCssCapture);
    await page.locator('#c2f-layout-root #caixa').evaluate((el) => el.classList.add('p-13'));
    // O Tailwind do navegador compila de forma assíncrona: a classe nova aparece na tela antes de salvar.
    await expect.poll(() => page.evaluate(() => window.HtmlEditorCssCapture.extract(document).css), { timeout: 15_000 }).toContain('.p-13');
    const envio = page.waitForResponse((r) => r.url().includes('site-toolbar-save'), { timeout: 20_000 });
    await clicar('#c2f-editbar-save');
    expect((await envio).status()).toBe(200);
    await expect(barra.locator('#c2f-toolbar-editbar')).toBeHidden();
    await conferirPublicada(browser, 'req440-editbar');
});

test('editor de layouts parte do bundle; o que não tem layout conhecido segue o legado', async ({ page }) => {
    await entrar(page, lado, 901);
    const config = async (rota) => { await abrir(page, rota); return page.evaluate(() => ({ baseline: atob(gestor.html_editor.cssPrecompiledBase64), recurso: atob(gestor.html_editor.cssPrecompiledRecursoBase64), autoral: gestor.html_editor.layoutCssAutoralBase64, consolidado: gestor.html_editor.cssPrecompiledConsolidado })); };
    const bundle = fs.readFileSync(path.join(copia, 'gestor/assets/tailwind-projeto/consolidado.css'), 'latin1');

    expect(await config('admin-layouts/editar/?id=layout-coberto')).toEqual({ baseline: bundle, recurso: '', autoral: '', consolidado: true });
    const [{ css_precompiled: fora }] = sql("SELECT css_precompiled FROM layouts WHERE id='layout-fora'");
    expect(await config('admin-layouts/editar/?id=layout-fora')).toEqual({ baseline: Buffer.from(fora).toString('latin1'), recurso: '', autoral: '', consolidado: false });

    for (const [modulo, tabela] of [['admin-componentes', 'componentes'], ['admin-templates', 'templates']]) {
        const [linha] = sql(`SELECT id, css_precompiled FROM ${tabela} WHERE framework_css='tailwindcss' AND length(css_precompiled)>0 AND language='pt-br' LIMIT 1`);
        const c = await config(`${modulo}/editar/?id=${linha.id}`), folha = Buffer.from(linha.css_precompiled).toString('latin1');
        expect([c.baseline === folha, c.recurso === folha, c.consolidado], modulo).toEqual([true, true, false]);
    }
});

test('editor de página com layout fora da lista grava o delta legado', async ({ page }) => {
    sql("UPDATE paginas SET html=replace(html,'p-13 lg:p-4','lg:p-4'), css_compiled=NULL WHERE id LIKE 'req440-%'");
    await entrar(page, lado, 901);
    const { consolidado } = await salvarNoPainel(page, 'admin-paginas/editar/?id=req440-editor-fora', comNova);
    expect(consolidado).toBe(false);
    expect(sql("SELECT css_compiled FROM paginas WHERE id='req440-editor-fora'")[0].css_compiled).not.toContain(':where(.p-13)');
});

test('folha do layout que o bundle não contém: página e editor voltam ao legado', async ({ page }) => {
    // Como um layout sincronizado depois do último build.
    sql("UPDATE layouts SET css_precompiled=css_precompiled||'@layer utilities{.sobra{margin:0}}' WHERE id='layout-coberto'");
    await abrir(page, 'req440-coberta/');
    expect(await folhas(page)).toEqual(LEGADO);
    await entrar(page, lado, 901);
    await abrir(page, 'admin-paginas/editar/?id=req440-coberta');
    const [baseline, consolidado] = await page.evaluate(() => [atob(gestor.html_editor.cssPrecompiledBase64), gestor.html_editor.cssPrecompiledConsolidado]);
    expect([baseline.includes('.sobra{'), consolidado]).toEqual([true, false]);
});
