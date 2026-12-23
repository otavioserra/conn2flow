/**
 * REQ-419: janelas do painel com `admin-arquivos/?paginaIframe=sim` no Gestor real sobre SQLite temporário (apoio/gestor-sqlite.js).
 * Tema no documento da janela, moldura sem branco entre duas aberturas, e o que já funcionava: mensagem, fechamento e foco.
 *
 *   npx playwright test tests/E2E/req419-janelas-iframe.spec.js --reporter=line --workers=2
 *
 * O branco da reabertura não aparece em estilo computado: com o esquema do iframe diferente do esquema do documento em branco, é o
 * navegador que pinta o fundo. Por isso a moldura é conferida por PIXEL, com a resposta do servidor segurada.
 */
import { expect, test } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';
import { assentar, contraste } from '../Fixtures/req388/contraste.js';
import { entrar, NAVEGADOR, subirGestor } from './apoio/gestor-sqlite.js';
import { COM_TEMA, papel } from './apoio/temas.js';

test.use({ ...NAVEGADOR, trace: 'off', contextOptions: { reducedMotion: 'reduce' }, viewport: { width: 1440, height: 900 } });
test.describe.configure({ timeout: 120_000 });
const PNG = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', 'base64');
const ROTA = 'admin-arquivos/?paginaIframe=sim';
let gestor;
test.beforeAll(async () => {
    test.setTimeout(120_000);
    gestor = await subirGestor();
    fs.writeFileSync(path.join(path.dirname(gestor.ligada.banco), 'contents/exemplo.png'), PNG);
});
test.afterAll(() => gestor?.parar());

async function abrir(browser, lado, rota, tema) {
    const contexto = await browser.newContext(), page = await contexto.newPage();
    await entrar(page, lado, 901);
    gestor.preferir(lado, 901, tema);
    await page.goto(`${lado.base}/${rota}`, { waitUntil: 'load' });
    await expect(page.locator('html')).toHaveAttribute('data-c2f-appearance', tema);
    return page;
}
/** Documento da janela, já com a lista. */
async function documento(page, moldura) {
    const quadro = await (await page.locator(moldura).elementHandle()).contentFrame();
    await quadro.waitForURL(/paginaIframe=sim/);
    await quadro.waitForLoadState('load');
    return quadro;
}
const doDocumento = (quadro) => quadro.evaluate(() => { const h = document.documentElement; return { tema: h.dataset.c2fAppearance, esquema: getComputedStyle(h).colorScheme, fundo: getComputedStyle(document.body).backgroundColor }; });
const NO_TEMA = { dark: { tema: 'dark', esquema: 'dark', fundo: papel('dark', 'superficie-2') }, original: { tema: 'original', esquema: 'light', fundo: 'rgb(248, 250, 252)' } };
const pixel = async (page, moldura) => {
    const c = await page.locator(moldura).boundingBox(), png = await page.screenshot({ clip: { x: c.x + c.width / 2, y: c.y + c.height / 2, width: 1, height: 1 }, animations: 'disabled' });
    return page.evaluate(async (b) => {
        const tela = new OffscreenCanvas(1, 1).getContext('2d');
        tela.drawImage(await createImageBitmap(new Blob([Uint8Array.from(atob(b), (l) => l.charCodeAt(0))])), 0, 0);
        return `rgb(${[...tela.getImageData(0, 0, 1, 1).data].slice(0, 3).join(', ')})`;
    }, png.toString('base64'));
};

for (const tema of ['dark', 'original']) {
    test(`foto do perfil, ${tema}: abre, navega, cancela, reabre sem branco e escolhe`, async ({ browser }) => {
        const page = await abrir(browser, gestor.ligada, 'perfil-usuario/', tema), IFRAME = '[data-perfil-avatar-iframe]';
        const abridor = page.locator('[data-perfil-avatar-galeria]'), dialogo = page.locator('[data-perfil-avatar-dialogo]'), superficie = tema === 'dark' ? papel(tema, 'superficie') : 'rgb(255, 255, 255)';
        await abridor.click();
        let quadro = await documento(page, IFRAME);
        await expect(quadro.locator('.c2f-file')).toHaveCount(1);
        expect(await doDocumento(quadro)).toEqual(NO_TEMA[tema]);
        expect(await dialogo.evaluate((el) => getComputedStyle(el).backgroundColor)).toBe(superficie);
        if (tema === 'dark') {
            expect(await dialogo.evaluate((el) => getComputedStyle(el).borderTopColor)).toBe(papel(tema, 'borda-base'));
            expect((await contraste(quadro)).falhas).toEqual([]);
        }
        await page.screenshot({ path: test.info().outputPath(`lista-${tema}.png`) });

        // Dentro da janela, a tela de envio e a volta continuam no modo seletor e no tema.
        await quadro.locator('[data-id="adicionar"]').click();
        await quadro.waitForURL(/adicionar\/\?.*paginaIframe=sim/);
        await quadro.waitForLoadState('load');
        expect(await doDocumento(quadro)).toEqual(NO_TEMA[tema]);
        await expect(quadro.locator('#c2f-dropzone')).toBeVisible();
        if (tema === 'dark') expect((await contraste(quadro)).falhas).toEqual([]);
        await page.screenshot({ path: test.info().outputPath(`envio-${tema}.png`) });
        await quadro.locator('#c2f-back-to-files').click();
        await expect(quadro.locator('.c2f-file')).toHaveCount(1);
        expect(await doDocumento(quadro)).toEqual(NO_TEMA[tema]);

        // Cancelar devolve o foco a quem abriu.
        await page.locator('[data-perfil-avatar-dialogo-fechar]').click();
        await expect(dialogo).toBeHidden();
        await expect(abridor).toBeFocused();

        // Reabertura com o servidor lento: enquanto espera, o que se vê é a superfície da moldura.
        let soltar;
        const preso = new Promise((ok) => { soltar = ok; });
        await page.route((u) => u.search.includes('paginaIframe=sim'), async (rota) => { await preso; await rota.continue(); }, { times: 1 });
        await abridor.click();
        await expect(dialogo).toBeVisible();
        await page.waitForTimeout(400); // o documento em branco termina de pintar
        expect(await pixel(page, IFRAME), 'moldura enquanto a página não chega').toBe(superficie);
        soltar();
        quadro = await documento(page, IFRAME);

        // A escolha chega por mensagem, fecha a janela e vira o pedido de sempre.
        const pedidos = [];
        await page.route('**/perfil-usuario/', (rota) => {
            const campos = new URLSearchParams(rota.request().postData() ?? ''), corpo = rota.request().postData() ?? '';
            if (!corpo.includes('avatar-galeria')) return rota.fallback();
            pedidos.push(campos.get('caminho') ?? corpo.match(/name="caminho"\s+([^\r\n]+)/)?.[1]);
            return rota.fulfill({ json: { status: 'error', message: 'x' } });
        });
        await quadro.locator('.c2f-file').hover();
        await quadro.locator('.c2f-file .c2f-select').click();
        await expect(dialogo).toBeHidden();
        await expect.poll(() => pedidos).toEqual(['exemplo.png']);
        await expect(abridor).toBeFocused();
        await page.context().close();
    });

    test(`seletor compartilhado, ${tema}: escolhe no formulário, cancela e reabre`, async ({ browser }) => {
        const page = await abrir(browser, gestor.ligada, 'admin-templates/adicionar/', tema), IFRAME = 'dialog.iframePagina iframe';
        // O endereço pronto do servidor não traz a porta, que só existe no servidor embutido do PHP.
        await page.evaluate(() => { const m = gestor.interface.imagepick.modal, u = new URL(m.url, location.href); m.url = u.pathname + u.search; });
        const abridor = page.locator('._gestor-widgetImage-btn-add').first(), dialogo = page.locator('dialog.iframePagina');
        await abridor.click();
        let quadro = await documento(page, IFRAME);
        await expect(quadro.locator('.c2f-file')).toHaveCount(1);
        expect(await doDocumento(quadro)).toEqual(NO_TEMA[tema]);
        await assentar(page);
        expect(await page.locator(IFRAME).evaluate((el) => getComputedStyle(el).borderTopColor)).toBe(tema === 'dark' ? papel(tema, 'borda-base') : 'oklch(0.929 0.013 255.508)');
        await page.screenshot({ path: test.info().outputPath(`seletor-${tema}.png`) });
        await dialogo.locator('.cancel').click();
        await expect(dialogo).toBeHidden();
        await expect(abridor).toBeFocused();

        // Quem abre pelo editor limpa o documento antes de pedir a página: é o mesmo branco entre as duas aberturas.
        await page.locator(IFRAME).evaluate((el) => { el.contentWindow.document.write('<body></body>'); });
        let soltar;
        const preso = new Promise((ok) => { soltar = ok; });
        await page.route((u) => u.search.includes('paginaIframe=sim'), async (rota) => { await preso; await rota.continue(); }, { times: 1 });
        await abridor.click();
        await page.waitForTimeout(400);
        expect(await pixel(page, IFRAME), 'moldura enquanto a página não chega').toBe(tema === 'dark' ? papel(tema, 'superficie') : 'rgb(255, 255, 255)');
        soltar();
        quadro = await documento(page, IFRAME);
        await quadro.locator('.c2f-file').hover();
        await quadro.locator('.c2f-file .c2f-select').click();
        await expect(dialogo).toBeHidden();
        await expect(page.locator('._gestor-widgetImage-cont').first()).toContainText('exemplo.png');
        await page.context().close();
    });
}

test('cada tema: a janela abre com o atributo e o fundo do próprio tema', async ({ browser }) => {
    for (const tema of COM_TEMA) {
        const page = await abrir(browser, gestor.ligada, ROTA, tema);
        await assentar(page);
        const { tema: marca, fundo } = await doDocumento(page);
        expect.soft({ marca, fundo }, tema).toEqual({ marca: tema, fundo: papel(tema, 'superficie-2') });
        await page.context().close();
    }
});

// REQ-417: no Escuro a ação escura do hover é um azul claro, e o ícone branco sumia sobre ela.
test('botão de escolher do gerenciador de arquivos, dark: ícone legível em repouso e no hover', async ({ browser }) => {
    const page = await abrir(browser, gestor.ligada, ROTA, 'dark'), botao = page.locator('.c2f-file .c2f-actions .c2f-select');
    const ler = async () => { await assentar(page); return botao.evaluate((el) => {
        const tela = document.createElement('canvas').getContext('2d', { willReadFrequently: true }), s = getComputedStyle(el);
        const luz = (cor) => { tela.clearRect(0, 0, 1, 1); tela.fillStyle = cor; tela.fillRect(0, 0, 1, 1); const d = [...tela.getImageData(0, 0, 1, 1).data]; if (d[3] < 255) throw new Error(`cor translúcida: ${cor}`); return d.slice(0, 3).map((v) => ((v /= 255) <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4)).reduce((t, v, i) => t + v * [0.2126, 0.7152, 0.0722][i], 0); };
        const [p, q] = [luz(s.color), luz(s.backgroundColor)].sort((x, y) => y - x);
        return { sobre: el.matches(':hover'), fundo: s.backgroundColor, razao: (p + 0.05) / (q + 0.05) };
    }); };
    for (const vista of ['medium', 'small']) {
        await page.locator(`.c2f-view-btn[data-view="${vista}"]`).click();
        await page.locator('.c2f-file').hover();
        const repouso = await ler();
        await botao.hover();
        const hover = await ler();
        expect([repouso.sobre, hover.sobre, repouso.fundo, hover.fundo], vista).toEqual([false, true, papel('dark', 'acao'), papel('dark', 'acao-escuro')]);
        for (const [estado, { razao }] of Object.entries({ repouso, hover })) expect(razao, `${vista} ${estado}`).toBeGreaterThanOrEqual(4.5);
    }
    await page.context().close();
});

test('Original e flag desligada: a janela tem o mesmo desenho', async ({ browser }) => {
    const vistas = [];
    for (const lado of [gestor.desligada, gestor.ligada]) {
        const contexto = await browser.newContext(), page = await contexto.newPage(), telas = [];
        await entrar(page, lado, 901);
        gestor.preferir(lado, 901, 'original');
        for (const rota of [ROTA, 'admin-arquivos/adicionar/?paginaIframe=sim']) {
            await page.goto(`${lado.base}/${rota}`, { waitUntil: 'load' });
            if (rota === ROTA) await expect(page.locator('.c2f-file')).toHaveCount(1);
            await assentar(page);
            telas.push(await page.evaluate(() => [...document.querySelectorAll('html, body, body *')].filter((el) => el.checkVisibility()).map((el) => {
                const s = getComputedStyle(el);
                return `${el.tagName}.${el.getAttribute('class') ?? ''} ${['colorScheme', 'color', 'backgroundColor', 'borderTopColor', 'boxShadow', 'borderTopLeftRadius', 'fontSize', 'width', 'height'].map((p) => s[p].replace('normal', 'light')).join('|')}`;
            })));
        }
        vistas.push(telas);
        await contexto.close();
    }
    expect(vistas[0].every((t) => t.length > 40)).toBe(true);
    expect(vistas[1]).toEqual(vistas[0]);
});

test('barra do site no Escuro continua no layout mínimo, sem tema', async ({ browser }) => {
    // O que a barra faz com o próprio desenho é dela: aqui, só que a janela não lhe deu marca, folha de temas nem fundo.
    const page = await abrir(browser, gestor.ligada, 'dashboard/', 'dark');
    const barra = page.frameLocator('#c2f-site-toolbar');
    await expect(barra.locator('#c2f-toolbar-menu')).toBeVisible();
    expect(await barra.locator('html').evaluate((h) => [h.hasAttribute('data-c2f-aparencias'), document.querySelectorAll('style[data-c2f-css-role="appearance"]').length, getComputedStyle(document.body).backgroundColor])).toEqual([false, 0, 'rgba(0, 0, 0, 0)']);
    await page.context().close();
});

test('tela do painel que não pinta o próprio <body> recebe fundo e texto do tema na janela', async ({ browser }) => {
    const page = await abrir(browser, gestor.ligada, 'admin-categorias/?paginaIframe=sim', 'dark');
    const corpo = () => page.evaluate(() => { const s = getComputedStyle(document.body); return [s.backgroundColor, s.color]; });
    expect(await corpo()).toEqual([papel('dark', 'fundo'), papel('dark', 'tx')]);
    await assentar(page);
    await page.screenshot({ path: test.info().outputPath('categorias-dark.png') });
    await page.evaluate(() => { document.documentElement.dataset.c2fAppearance = 'original'; });
    expect((await corpo())[0], 'no Original, transparente como antes').toBe('rgba(0, 0, 0, 0)');
    await page.context().close();
});

// Reabertura das duas molduras cujo iframe herdava o `color-scheme: dark` do painel: o seletor do Dashboard e o do editor HTML.
async function semBrancoAoReabrir(page, moldura, lista, abrir, fechar) {
    await abrir();
    await (await lista()).locator('.c2f-file').waitFor();
    await fechar();
    let soltar;
    const preso = new Promise((ok) => { soltar = ok; });
    await page.route((u) => u.search.includes('paginaIframe=sim'), async (rota) => { await preso; await rota.continue(); }, { times: 1 });
    await abrir();
    await page.waitForTimeout(400);
    const cartao = await moldura.evaluate((el) => getComputedStyle(el.parentElement).backgroundColor);
    const box = await moldura.boundingBox();
    const png = await page.screenshot({ clip: { x: box.x + box.width / 2, y: box.y + box.height / 2, width: 1, height: 1 }, animations: 'disabled' });
    const visto = await page.evaluate(async (b) => {
        const tela = new OffscreenCanvas(1, 1).getContext('2d');
        tela.drawImage(await createImageBitmap(new Blob([Uint8Array.from(atob(b), (l) => l.charCodeAt(0))])), 0, 0);
        return `rgb(${[...tela.getImageData(0, 0, 1, 1).data].slice(0, 3).join(', ')})`;
    }, png.toString('base64'));
    soltar();
    expect([cartao, visto], 'cartão e moldura enquanto a página não chega').toEqual([papel('dark', 'superficie'), papel('dark', 'superficie')]);
}

test('seletor de imagem do widget do Dashboard, dark: reabre sem branco', async ({ browser }) => {
    const page = await abrir(browser, gestor.ligada, 'dashboard/', 'dark');
    const moldura = page.locator('#dashboard-image-picker iframe');
    await semBrancoAoReabrir(page, moldura,
        async () => documento(page, '#dashboard-image-picker iframe'),
        () => page.locator('[data-pick-image]').first().evaluate((el) => el.click()),
        () => page.locator('.dashboard-image-picker-close').click());
    await page.context().close();
});

test('seletor de imagem do editor HTML, dark: reabre sem branco', async ({ browser }) => {
    const page = await abrir(browser, gestor.ligada, 'perfil-usuario/', 'dark');
    // O documento do autor é um iframe do painel; nele, o método real do editor, sem montar o resto da ferramenta.
    await page.evaluate(() => {
        const autor = Object.assign(document.createElement('iframe'), { id: 'autor' });
        autor.style.cssText = 'position:fixed;inset:0;width:100%;height:100%;border:0;z-index:2147483647;background:#fff';
        document.body.appendChild(autor);
    });
    const autor = await (await page.locator('#autor').elementHandle()).contentFrame();
    await autor.evaluate(() => { window.__c2fHtmlEditorNoAutoInit = true; window.$ = () => ({ ready: (f) => f() }); });
    await autor.addScriptTag({ path: path.resolve(__dirname, '../../gestor/assets/interface/html-editor.js') });
    await autor.evaluate(() => { window.editor = Object.assign(Object.create(window.HtmlEditorClass.prototype), { t: (pt) => pt }); });
    const moldura = autor.locator('.c2f-he-ip-frame');
    await semBrancoAoReabrir(page, moldura,
        async () => documento(autor, '.c2f-he-ip-frame'),
        () => autor.evaluate(() => window.editor.openFilePickerOverlay('/')),
        () => autor.locator('.c2f-he-ip-close').click());
    await page.context().close();
});
