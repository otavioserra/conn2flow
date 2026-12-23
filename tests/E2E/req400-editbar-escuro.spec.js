/**
 * REQ-400: a barra do site (Editbar) e os outros iframes claros sobre página escura, no Gestor real sobre SQLite temporário (apoio/gestor-sqlite.js).
 * O documento da barra é claro e transparente. Se o esquema de cor do iframe for outro, o navegador pinta um fundo opaco nele, e
 * com o menu aberto a página some. Isso não aparece em estilo computado: aqui se compara o PIXEL atrás do iframe.
 *
 *   npx playwright test tests/E2E/req400-editbar-escuro.spec.js --reporter=line --workers=2
 */
import { expect, test } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { entrar, NAVEGADOR, subirGestor } from './apoio/gestor-sqlite.js';
import { aplicar } from './apoio/medidas-temas.js';
import { cssDoTema, cobertura, COM_TEMA, FICTICIO } from './apoio/temas.js';

const RAIZ = path.resolve(__dirname, '../..');
/** O tema fictício de projeto, aqui na versão escura. */
const PROJETO_ESCURO = `html[data-c2f-appearance="${FICTICIO}"][data-c2f-appearance] { color-scheme: dark; --c2fc-fundo: #14101c; --c2fc-superficie: #1e1829; --c2fc-tx: #ece6f5; --c2fc-tx-forte: #fff; }`;
const fonte = (modulo, idioma, acao) => fs.readFileSync(path.join(RAIZ, `gestor/modulos/${modulo}/resources/${idioma}/pages/${modulo}-${acao}/${modulo}-${acao}.html`), 'utf8');
const LARGURAS = [1440, 393];
test.use({ ...NAVEGADOR, trace: 'off' });
test.describe.configure({ timeout: 180_000 });
let gestor;
test.beforeAll(async () => { test.setTimeout(120_000); gestor = await subirGestor(); });
test.afterAll(() => gestor?.parar());

const barra = (page) => page.frameLocator('#c2f-site-toolbar');
/** O esquema vale desde a carga, como na vida real: trocado depois, o Chromium não refaz o fundo do iframe e o defeito não aparece. */
async function abrirPagina(browser, lado, largura, { rota = 'dashboard/', tema, css } = {}) {
    const contexto = await browser.newContext({ reducedMotion: 'reduce', viewport: { width: largura, height: 850 } }), page = await contexto.newPage();
    await entrar(page, lado, 901);
    if (tema) gestor.preferir(lado, 901, tema);
    if (css) await page.addInitScript((texto) => {
        if (window !== window.top) return;
        new MutationObserver((_, vigia) => {
            if (!document.head) return;
            vigia.disconnect();
            document.head.append(Object.assign(document.createElement('style'), { textContent: texto }));
        }).observe(document, { childList: true, subtree: true });
    }, css);
    await page.goto(`${lado.base}/${rota}`);
    await expect(barra(page).locator('#c2f-toolbar-menu')).toBeVisible();
    return page;
}

/** Pixels que mudam entre duas imagens do mesmo trecho. Diferença de até 3 em 255 é arredondamento da composição. */
const ARREDONDAMENTO = 20; // cantos de ícone que a composição redesenha; o fundo do iframe cobre milhares de pixels
const mudaram = (page, a, b) => page.evaluate(async (pngs) => {
    const [x, y] = await Promise.all(pngs.map(async (png) => {
        const imagem = await createImageBitmap(new Blob([Uint8Array.from(atob(png), (c) => c.charCodeAt(0))])), tela = new OffscreenCanvas(imagem.width, imagem.height).getContext('2d');
        tela.drawImage(imagem, 0, 0);
        return tela.getImageData(0, 0, imagem.width, imagem.height).data;
    }));
    let n = 0;
    for (let i = 0; i < x.length; i += 4) if ([0, 1, 2].some((c) => Math.abs(x[i + c] - y[i + c]) > 3)) n++;
    return n;
}, [a.toString('base64'), b.toString('base64')]);

const pixel = (page, png) => page.evaluate(async (b) => {
    const tela = new OffscreenCanvas(1, 1).getContext('2d');
    tela.drawImage(await createImageBitmap(new Blob([Uint8Array.from(atob(b), (c) => c.charCodeAt(0))])), 0, 0);
    return [...tela.getImageData(0, 0, 1, 1).data].slice(0, 3);
}, png.toString('base64'));

/** Trecho coberto pelo iframe, ao lado do menu aberto: tem de ser a mesma imagem com e sem a barra desenhada. */
async function conferirFundo(page, alvo, nome) {
    const altura = () => page.locator('#c2f-site-toolbar').evaluate((el) => el.getBoundingClientRect().height);
    await page.mouse.move(5, 800);
    await expect.poll(altura, `${nome}: menu fechado`).toBeLessThanOrEqual(30);
    await barra(page).locator(alvo).hover();
    await expect.poll(altura, `${nome}: a barra cresce com o menu`).toBeGreaterThan(100);
    const menu = await barra(page).locator('.c2f-dropdown-force-open').boundingBox(), largura = page.viewportSize().width, fim = await altura();
    const folga = 20, direita = largura - (menu.x + menu.width) > menu.x;
    const clip = direita ? { x: menu.x + menu.width + folga, y: 36, width: largura - menu.x - menu.width - folga - 4, height: fim - 42 } : { x: 4, y: 36, width: menu.x - folga - 4, height: fim - 42 };
    expect(clip.width, `${nome}: há página à vista ao lado do menu`).toBeGreaterThan(40);
    expect(await page.evaluate(([x, y]) => document.elementFromPoint(x, y)?.id, [clip.x + clip.width / 2, clip.y + clip.height / 2])).toBe('c2f-site-toolbar');
    const comBarra = await page.screenshot({ clip, animations: 'disabled' });
    // Transparente, o iframe continua sob o ponteiro: nada muda de estado na página.
    await page.locator('#c2f-site-toolbar').evaluate((el) => { el.style.opacity = '0'; });
    const semBarra = await page.screenshot({ clip, animations: 'disabled' });
    await page.locator('#c2f-site-toolbar').evaluate((el) => { el.style.opacity = ''; });
    // `soft`: numa regressão, o relatório mostra todos os temas e menus atingidos.
    expect.soft(await mudaram(page, comBarra, semBarra), `${nome}: pixels da página cobertos pela barra`).toBeLessThan(ARREDONDAMENTO);
}
const MENUS = { módulos: '#c2f-toolbar-menu', página: '#c2f-page-dropdown', usuário: '#c2f-user-dropdown' };

for (const largura of LARGURAS) test(`menu aberto não cobre o painel, ${largura} px: todo tema, tema escuro de projeto e recurso desligado`, async ({ browser }) => {
    const medidos = cobertura('Barra do site');
    const casos = [...['original', ...COM_TEMA].map((tema) => ({ nome: tema, tema, esquema: tema === 'dark' ? 'dark' : 'light' })), { nome: 'projeto escuro', tema: FICTICIO, css: PROJETO_ESCURO, esquema: 'dark' }, { nome: 'desligado', esquema: 'normal' }];
    for (const { nome, tema, css, esquema } of casos) {
        const page = await abrirPagina(browser, tema ? gestor.ligada : gestor.desligada, largura, { tema, css });
        expect(await page.evaluate(() => [document.documentElement.dataset.c2fAppearance, getComputedStyle(document.documentElement).colorScheme]), nome).toEqual([tema, esquema]);
        for (const [menu, alvo] of Object.entries(MENUS)) await conferirFundo(page, alvo, `${nome}, ${menu}`);
        medidos.anotar(tema);
        await page.context().close();
    }
    medidos.cobrar();
});

test('menu aberto não cobre a página pública que o autor fez escura', async ({ browser }) => {
    const page = await abrirPagina(browser, gestor.desligada, 1440, { rota: '', css: ':root { color-scheme: dark; } html, body { background: #101820 !important; }' });
    for (const [menu, alvo] of Object.entries(MENUS)) await conferirFundo(page, alvo, `página do autor, ${menu}`);
    await page.context().close();
});

test('barra do Demo: o fundo do iframe não aparece em página escura', async ({ page }) => {
    // demo_toolbar() real, com o componente das fontes; só o que ela pede ao Gestor é dublê.
    const html = execFileSync('php', ['-r', `
        function gestor_modulo_asset_version($m) { return '1'; }
        function gestor_pagina_javascript_incluir($p) {}
        function gestor_componente($p) { $b = getcwd() . '/gestor/modulos/dashboard/resources/pt-br/components/' . $p['id'] . '/' . $p['id']; $h = (string)@file_get_contents("$b.html"); return empty($p['return_css']) ? $h : ['html' => $h, 'css' => (string)@file_get_contents("$b.css")]; }
        function gestor_variaveis($p) { return $p['id']; }
        function gestor_csrf_token() { return 'x'; }
        function gestor_incluir_biblioteca($b) {}
        function hook_apply_filters($a, $b, $v) { return $v; }
        function recursos_tag_css(...$p) { return ''; }
        function recursos_tag_js(...$p) { return ''; }
        function gestor_js_variavel_incluir(...$p) {}
        $_GESTOR = ['pagina' => '<!doctype html><html style="color-scheme:dark"><body style="margin:0;background:#101820"></body></html>', 'url-raiz' => '/', 'url-raiz-sem-lang' => '/', 'linguagem-codigo' => 'pt-br', 'demo-geracao' => '1', 'demo-base' => 'x', 'modulo-id' => 'dashboard'];
        $_CONFIG = ['demo' => ['action-url' => '']];
        require 'gestor/bibliotecas/demo.php';
        demo_toolbar();
        echo $_GESTOR['pagina'];`], { cwd: RAIZ, encoding: 'utf8' });
    await page.setContent(html);
    await expect(page.frameLocator('#c2f-demo-toolbar').locator('.demo-bar')).toBeVisible();
    // Mais alto que a barra: o que sobra é a página.
    await page.locator('#c2f-demo-toolbar').evaluate((el) => { el.style.height = '300px'; });
    const clip = { x: 100, y: 200, width: 200, height: 80 }, comBarra = await page.screenshot({ clip });
    await page.locator('#c2f-demo-toolbar').evaluate((el) => { el.style.opacity = '0'; });
    expect(await mudaram(page, comBarra, await page.screenshot({ clip })), 'pixels da página cobertos pela barra').toBeLessThan(ARREDONDAMENTO);
});

test('painéis da edição pela barra: trocar o tema da página não altera os campos nativos', async ({ browser }) => {
    const page = await abrirPagina(browser, gestor.ligada, 1440, { tema: 'dark' });
    await barra(page).locator('#c2f-page-dropdown').hover();
    await barra(page).locator('#c2f-toolbar-edit').click();
    for (const [botao, painel] of [['#c2f-tb-view-options', '#c2f-view-options-panel'], ['#c2f-page-config-btn', '#c2f-page-config-panel'], ['#html-editor-add-btn', '#c2f-add-panel']]) {
        await barra(page).locator(botao).click();
        const campo = page.locator(painel).locator('input, textarea').filter({ visible: true }).first();
        await expect(campo).toBeVisible();
        if (await campo.getAttribute('type') !== 'checkbox') await campo.fill('Texto');
        await campo.evaluate((el) => el.blur());
        const fotos = {};
        for (const tema of ['original', 'dark']) { await aplicar(page, tema); fotos[tema] = { cor: await campo.evaluate((el) => { const s = getComputedStyle(el); return [s.color, s.backgroundColor, s.colorScheme.replace('normal', 'light')]; }), png: await campo.screenshot({ animations: 'disabled' }) }; }
        expect(fotos.dark.cor, painel).toEqual(fotos.original.cor);
        expect(await mudaram(page, fotos.dark.png, fotos.original.png), `${painel}: mesma imagem`).toBe(0);
    }
    // Backups não tem campo nativo: vale o esquema do painel, que define barra de rolagem e seleção. Aberta no Escuro, a barra o leva aos painéis (REQ-416); a troca ao vivo não os muda.
    await barra(page).locator('#c2f-backups-btn').click();
    await expect(page.locator('#c2f-backup-panel')).toBeVisible();
    await aplicar(page, 'dark');
    expect(await page.locator('#c2f-backup-panel').evaluate((el) => getComputedStyle(el).colorScheme)).toBe('dark');
    await page.context().close();
});

test('menu lateral no Escuro: linha externa, que some com o menu fechado', async ({ browser }) => {
    // Linha interna mais a alça que passa da borda: em parte das cargas o Chromium deixava 2 px brancos ao lado do menu.
    const page = await abrirPagina(browser, gestor.ligada, 1440, { tema: 'dark' }), sombra = () => page.locator('[data-admin-sidebar]').evaluate((el) => getComputedStyle(el).boxShadow);
    await aplicar(page, 'dark');
    expect(await sombra()).toMatch(/ 1px 0px 0px 0px$/);
    await page.locator('[data-admin-fechar]').first().click();
    await expect.poll(sombra).toBe('none');
    const sessao = await page.context().storageState();
    await page.context().close();
    // No celular o menu nasce fechado, ainda com `lg:translate-x-0`. O admin-tailwind.js tira essa classe; sem script se vê o primeiro quadro.
    const celular = await browser.newContext({ viewport: { width: 393, height: 850 }, javaScriptEnabled: false, storageState: sessao }), fechado = (await celular.newPage());
    await fechado.goto(`${gestor.ligada.base}/dashboard/`);
    const menu = fechado.locator('[data-admin-sidebar]');
    await expect(menu).toHaveClass(/-translate-x-full.*lg:translate-x-0/);
    await expect(fechado.locator('html')).toHaveAttribute('data-c2f-appearance', 'dark');
    expect(await menu.evaluate((el) => getComputedStyle(el).boxShadow), '393 px, antes do script').toBe('none');
    await celular.close();
});

test('seletor de idioma no Escuro: o iframe não cobre a página', async ({ browser }) => {
    const env = path.join(RAIZ, 'gestor/autenticacoes', new URL(gestor.ligada.base).hostname, '.env'), antes = fs.readFileSync(env, 'utf8');
    fs.writeFileSync(env, `${antes}LANGUAGE_WIDGET_ACTIVE=true\n`);
    try {
        const page = await abrirPagina(browser, gestor.ligada, 1440, { rota: 'admin-paginas/', tema: 'dark' }), idioma = page.locator('#gestor-language-iframe');
        await expect(idioma).toBeAttached();
        // O tamanho vem do documento do seletor, que usa jQuery de CDN, bloqueado aqui: vale o medido com ele aberto.
        await idioma.evaluate((el) => { el.style.width = '270px'; el.style.height = '124px'; });
        const clip = await idioma.boundingBox(), com = await page.screenshot({ clip, animations: 'disabled' });
        await idioma.evaluate((el) => { el.style.opacity = '0'; });
        expect(await mudaram(page, com, await page.screenshot({ clip, animations: 'disabled' })), 'pixels da página cobertos').toBeLessThan(ARREDONDAMENTO);
        await page.context().close();
    } finally { fs.writeFileSync(env, antes); }
});

const PREVIAS = { 'cookie-consent': 'iframe-widget-preview', ...Object.fromEntries(['forms', 'forms-search', 'galleries', 'menus', 'publisher-highlights'].map((m) => [m, `iframe-${m}-preview`])) };
test('prévia de modelo: trocar o tema com a tela aberta não muda o fundo do conteúdo', async ({ browser }) => {
    // As 36 telas usam a mesma peça e a mesma regra: todas têm um id que ela cobre, e uma é medida.
    const regra = cssDoTema('dark').match(/:is\((#iframe-widget-preview[^)]*)\) \{ background: #fff; \}/)?.[1].split(', ') ?? [];
    expect.soft(regra.sort()).toEqual(Object.values(PREVIAS).map((id) => `#${id}`).sort());
    for (const [modulo, id] of Object.entries(PREVIAS)) for (const idioma of ['pt-br', 'en']) for (const acao of ['adicionar', 'clonar', 'editar'])
        expect.soft(fonte(modulo, idioma, acao), `${modulo}-${acao} (${idioma})`).toContain(`<iframe id="${id}"`);
    const page = await abrirPagina(browser, gestor.ligada, 1440, { rota: 'cookie-consent/adicionar/', tema: 'original' }), previa = page.locator('#iframe-widget-preview');
    await expect.poll(() => previa.evaluate((el) => el.srcdoc.length)).toBeGreaterThan(0);
    await previa.evaluate((el) => el.scrollIntoView({ block: 'center' }));
    // Longe da borda e da barra do topo, que mudam com o tema.
    const miolo = async () => { const c = await previa.boundingBox(); return page.screenshot({ clip: { x: c.x + 2, y: c.y + 250, width: c.width - 4, height: 200 }, animations: 'disabled' }); };
    await page.waitForTimeout(1500); // o documento da prévia termina de pintar
    const original = await miolo();
    for (const tema of ['classic', 'light', 'dark']) { await aplicar(page, tema); expect.soft(await mudaram(page, original, await miolo()), tema).toBeLessThan(ARREDONDAMENTO); }
    await page.context().close();
});

test('widget do dashboard no Escuro: a cor que o usuário deu ao card aparece; sem cor, branco, também na troca ao vivo', async ({ browser }) => {
    const card = (instance_id, options) => ({ id: 'forms', name: 'Formulários', instance_id, width: 6, height_px: 300, registro_id: 'form-contact', options });
    gestor.preferir(gestor.ligada, 901, JSON.stringify([card('a', {}), card('b', { background: '#fde68a' })]), 'dashboard_widgets_layout');
    for (const inicio of ['dark', 'original']) {
        const page = await abrirPagina(browser, gestor.ligada, 1440, { tema: inicio });
        await page.locator('#dashboard-tab-btn-widgets').click();
        await expect(page.locator('.dashboard-widget-frame')).toHaveCount(2);
        await page.waitForTimeout(1500); // os documentos isolados terminam de pintar
        await aplicar(page, 'dark');
        for (const [i, cor] of [[0, [255, 255, 255]], [1, [253, 230, 138]]]) {
            const c = await page.locator('.dashboard-widget-frame').nth(i).boundingBox();
            const png = await page.screenshot({ clip: { x: c.x + 2, y: c.y + c.height - 12, width: 6, height: 6 }, animations: 'disabled' });
            expect.soft(await pixel(page, png), `aberto em ${inicio}, card ${i}`).toEqual(cor);
        }
        await page.context().close();
    }
});
