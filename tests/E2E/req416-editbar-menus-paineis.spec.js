/**
 * REQ-416: menus da barra do site e painéis flutuantes da edição no tema escuro do editor, no Gestor real sobre SQLite
 * temporário (apoio/gestor-sqlite.js). A página pública é do autor e não conhece os temas do painel: só a Editbar escurece.
 *
 *   npx playwright test tests/E2E/req416-editbar-menus-paineis.spec.js --reporter=line --workers=2
 */
import { expect, test } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import path from 'node:path';
import { entrar, NAVEGADOR, subirGestor } from './apoio/gestor-sqlite.js';
import { cssDoTema, DO_CORE, FICTICIO } from './apoio/temas.js';

const RAIZ = path.resolve(__dirname, '../..');
const FOTOS = process.env.C2F_REQ416_FOTOS;
/** Conteúdo e CSS do autor, com regra de campo que pinta só o fundo: o texto claro do painel não pode sumir nela. */
const AUTOR = { html: '<section id="autor" style="background:#fff7ed;color:#7c2d12;padding:40px"><h1>Página do autor</h1><p class="marca">Texto autoral</p><input value="campo do autor"></section>', css: 'input, textarea { background: #fffbe6; } .marca { color: #9a3412; }' };
/** Tema de projeto escuro, com `color-scheme` na regra de escopo. */
const PROJETO = `html[data-c2f-appearance="${FICTICIO}"] { --c2fc-fundo: #14101c; color-scheme: dark; }`;
const ESCURO = { fundo: 'rgb(21, 30, 48)', esquema: 'dark' }, CLARO = { fundo: 'rgb(255, 255, 255)', esquema: 'light' };
test.use({ ...NAVEGADOR, trace: 'off' });
test.describe.configure({ timeout: 180_000 });

let gestor;
const sql = ({ banco }, comando, valores = []) => JSON.parse(execFileSync('php', ['-r', '$p=new PDO("sqlite:".$argv[1],null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$q=$p->prepare($argv[2]);$q->execute(json_decode($argv[3]));echo json_encode($q->fetchAll(PDO::FETCH_ASSOC));', banco, comando, JSON.stringify(valores)], { encoding: 'utf8' }));
test.beforeAll(async () => {
    test.setTimeout(120_000);
    gestor = await subirGestor();
    // Com DEVELOPMENT_ENV o Gestor lê o recurso do arquivo: a barra já é a das fontes. O id novo faz a página inicial vir do banco.
    for (const lado of [gestor.ligada, gestor.desligada]) sql(lado, "UPDATE paginas SET id='pagina-do-autor', html=?, css=? WHERE id='pagina-raiz-do-sistema'", [AUTOR.html, AUTOR.css]);
});
test.afterAll(() => gestor?.parar());

const barra = (page) => page.frameLocator('#c2f-site-toolbar');
async function abrir(browser, { tema, largura = 1440, rota = '' }) {
    const contexto = await browser.newContext({ reducedMotion: 'reduce', viewport: { width: largura, height: 850 } }), page = await contexto.newPage(), lado = tema ? gestor.ligada : gestor.desligada;
    if (tema) gestor.preferir(lado, 901, tema);
    await entrar(page, lado, 901);
    await page.goto(`${lado.base}/${rota}`);
    await expect(barra(page).locator('#c2f-toolbar-bar')).toBeVisible();
    return page;
}
const foto = async (page, nome) => { if (FOTOS) await page.screenshot({ path: path.join(FOTOS, `${nome}.png`), animations: 'disabled' }); };

/** Pixels do trecho que mudam quando a barra fica invisível: fora do menu, nenhum. */
async function cobertos(page, clip) {
    const com = await page.screenshot({ clip, animations: 'disabled' });
    await page.locator('#c2f-site-toolbar').evaluate((el) => { el.style.opacity = '0'; });
    const sem = await page.screenshot({ clip, animations: 'disabled' });
    await page.locator('#c2f-site-toolbar').evaluate((el) => { el.style.opacity = ''; });
    return page.evaluate(async (pngs) => {
        const [x, y] = await Promise.all(pngs.map(async (png) => {
            const i = await createImageBitmap(new Blob([Uint8Array.from(atob(png), (c) => c.charCodeAt(0))])), t = new OffscreenCanvas(i.width, i.height).getContext('2d');
            t.drawImage(i, 0, 0);
            return t.getImageData(0, 0, i.width, i.height).data;
        }));
        let n = 0;
        for (let i = 0; i < x.length; i += 4) if ([0, 1, 2].some((c) => Math.abs(x[i + c] - y[i + c]) > 3)) n++;
        return n;
    }, [com.toString('base64'), sem.toString('base64')]);
}

const pixel = async (page, clip) => page.evaluate(async (b) => {
    const t = new OffscreenCanvas(1, 1).getContext('2d');
    t.drawImage(await createImageBitmap(new Blob([Uint8Array.from(atob(b), (c) => c.charCodeAt(0))])), 0, 0);
    return `rgb(${[...t.getImageData(0, 0, 1, 1).data].slice(0, 3).join(', ')})`;
}, (await page.screenshot({ clip, animations: 'disabled' })).toString('base64'));

/** Superfície e pior contraste de texto (inclui valor e dica dos campos), de borda de campo e do contorno de foco, com o fundo efetivo de cada elemento. */
const medir = (caixa) => caixa.evaluate((raiz) => {
    const cor = (c) => { const t = new OffscreenCanvas(1, 1).getContext('2d'); t.fillStyle = c; t.fillRect(0, 0, 1, 1); const d = t.getImageData(0, 0, 1, 1).data; return [d[0], d[1], d[2], d[3] / 255]; };
    const sobre = (a, b) => [0, 1, 2].map((i) => a[i] * a[3] + b[i] * (1 - a[3]));
    const fundo = (el) => { const pilha = []; for (let e = el; e; e = e === raiz ? null : e.parentElement) pilha.unshift(cor(getComputedStyle(e).backgroundColor)); return pilha.reduce((b, c) => sobre(c, b), [255, 255, 255]); };
    const luz = (c) => { const [r, g, b] = c.map((v) => ((v /= 255) <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4)); return 0.2126 * r + 0.7152 * g + 0.0722 * b; };
    const razao = (a, b) => { const [x, y] = [luz(a), luz(b)].sort((m, n) => n - m); return (x + 0.05) / (y + 0.05); };
    const texto = { valor: 99, onde: '' }, borda = { valor: 99, onde: '' }, foco = { valor: 99, onde: '' };
    const anotar = (em, valor, onde) => { if (valor < em.valor) Object.assign(em, { valor, onde }); };
    for (const el of [raiz, ...raiz.querySelectorAll('*')]) {
        if (!el.checkVisibility() || el.closest('svg')) continue;
        const s = getComputedStyle(el), nome = `${el.tagName}.${el.className} ${el.textContent.trim().slice(0, 30)}`;
        if ([...el.childNodes].some((n) => n.nodeType === 3 && n.data.trim())) anotar(texto, razao(sobre(cor(s.color), fundo(el)), fundo(el)), nome);
        if (el.matches(':focus-visible')) anotar(foco, s.outlineStyle === 'none' ? 1 : razao(cor(s.outlineColor).slice(0, 3), fundo(el)), nome);
        if (el.matches('input:not([type=checkbox]), textarea')) {
            anotar(texto, razao(sobre(cor(s.color), fundo(el)), fundo(el)), `${nome} valor`);
            if (el.placeholder) { const p = getComputedStyle(el, '::placeholder'), c = cor(p.color); c[3] *= +p.opacity; anotar(texto, razao(sobre(c, fundo(el)), fundo(el)), `${nome} dica`); }
            anotar(borda, razao(cor(s.borderTopColor).slice(0, 3), fundo(el.parentElement)), nome);
        }
    }
    const s = getComputedStyle(raiz);
    return { fundo: s.backgroundColor, esquema: s.colorScheme.replace('normal', 'light'), texto, borda, foco };
});
function conferir(m, esperado, nome) {
    if (FOTOS) console.log(`MEDIDA ${test.info().title.split(':')[0]} | ${nome} | ${m.fundo} | texto ${m.texto.valor.toFixed(2)} | borda ${m.borda.valor === 99 ? '-' : m.borda.valor.toFixed(2)}`);
    expect.soft({ fundo: m.fundo, esquema: m.esquema }, nome).toEqual(esperado);
    if (esperado !== ESCURO) return;
    expect.soft(m.texto.valor, `${nome}: texto, ${m.texto.onde}`).toBeGreaterThanOrEqual(4.5);
    expect.soft(m.borda.valor, `${nome}: borda, ${m.borda.onde}`).toBeGreaterThanOrEqual(3);
}

const CASOS = [{ nome: 'escuro', tema: 'dark', esperado: ESCURO }, { nome: 'original', tema: 'original', esperado: CLARO }, { nome: 'desligado', esperado: CLARO }];
const editar = async (page) => {
    // Pela mesma mensagem do botão: no celular ele pode estar recolhido em "mais opções".
    await barra(page).locator('#c2f-toolbar-edit').evaluate((el) => el.click());
    await expect(barra(page).locator('#c2f-toolbar-editbar')).toBeVisible();
    await page.waitForFunction(() => document.querySelector('[id^="c2f-he-"]'));
};
const PAINEIS = { adicionar: ['#html-editor-add-btn', '#c2f-add-panel', '.c2f-add-widget-group'], exibição: ['#c2f-tb-view-options', '#c2f-view-options-panel', 'input'], configurações: ['#c2f-page-config-btn', '#c2f-page-config-panel', '#c2f-pc-og-titulo'], backups: ['#c2f-backups-btn', '#c2f-backup-panel', 'div'] };
const clicar = (page, botao) => barra(page).locator(botao).evaluate((el) => el.click());

/** Abre a moldura com o servidor lento: à espera do documento, o que se vê é a superfície dela, sem clarão branco. */
async function molduraEmEspera(page) {
    let soltar;
    const preso = new Promise((ok) => { soltar = ok; });
    await page.route((u) => u.search.includes('paginaIframe=sim'), async (rota) => { await preso; await rota.continue(); }, { times: 1 });
    await page.locator('[data-page-config-action="pick"]').click();
    await page.waitForTimeout(400);
    const c = await page.locator('.c2f-pcp-frame').boundingBox();
    const cor = await pixel(page, { x: c.x + c.width / 2, y: c.y + c.height / 2, width: 1, height: 1 });
    soltar();
    await page.locator('.c2f-pcp-close').click();
    return cor;
}

for (const largura of [1440, 393]) for (const { nome, tema, esperado } of CASOS) test(`${nome}, ${largura} px: menus sem fundo opaco, quatro painéis e moldura`, async ({ browser }) => {
    const page = await abrir(browser, { tema, largura }), quadro = page.locator('#c2f-site-toolbar'), raiz = barra(page).locator('#c2f-toolbar-root');
    expect.soft(await raiz.getAttribute('data-c2f-tb-esquema')).toBe(esperado === ESCURO ? 'dark' : null);
    // O documento da barra segue claro e transparente em qualquer tema; a barra já era escura e não muda.
    expect(await raiz.evaluate((el) => { const d = el.ownerDocument; return [getComputedStyle(d.documentElement).colorScheme.replace('normal', 'light'), getComputedStyle(d.body).backgroundColor, getComputedStyle(el.querySelector('#c2f-toolbar-bar')).backgroundColor]; })).toEqual(['light', 'rgba(0, 0, 0, 0)', expect.stringMatching(/oklch|rgb\(29, 41, 61\)|rgb\(30, 41, 59\)/)]);

    const altura = () => quadro.evaluate((el) => el.getBoundingClientRect().height);
    for (const [menu, caixa] of [['#c2f-toolbar-menu', '#c2f-toolbar-menu > ul'], ['#c2f-page-dropdown', '#c2f-page-dropdown .c2f-dropdown-menu'], ['#c2f-user-dropdown', '#c2f-user-dropdown .c2f-dropdown-menu'], ['#c2f-toolbar-bar [data-c2f-tb-mais-botao]', '#c2f-toolbar-bar-mais']]) {
        if (!await barra(page).locator(menu).isVisible()) continue;
        await page.mouse.move(5, 800);
        await expect.poll(altura).toBeLessThanOrEqual(30);
        if (menu.includes('mais')) await barra(page).locator(menu).click(); else await barra(page).locator(menu).hover();
        await expect.poll(altura).toBeGreaterThan(100);
        const alvo = barra(page).locator(caixa);
        await expect(alvo).toBeVisible();
        conferir(await medir(alvo), esperado, menu);
        const m = await alvo.boundingBox(), fim = await altura(), direita = largura - m.x - m.width > m.x;
        const clip = direita ? { x: m.x + m.width + 20, y: 36, width: largura - m.x - m.width - 24, height: fim - 42 } : { x: 4, y: 36, width: m.x - 24, height: fim - 42 };
        expect(clip.width).toBeGreaterThan(40);
        expect.soft(await cobertos(page, clip), `${menu}: pixels da página cobertos`).toBeLessThan(20);
        await foto(page, `${nome}-${largura}-menu-${menu.replace(/\W+/g, '')}`);
    }
    await page.mouse.move(5, 800);

    await editar(page);
    // No celular as ferramentas que não cabem ficam no menu de opções da barra de edição, com o item ativo realçado.
    const mais = barra(page).locator('#c2f-toolbar-editbar [data-c2f-tb-mais-botao]');
    if (largura === 393) await expect(mais).toBeVisible();
    if (await mais.isVisible()) {
        await mais.click();
        const caixa = barra(page).locator('#c2f-toolbar-editbar-mais');
        await expect(caixa.locator('.c2f-tb-mais-item').first()).toBeVisible();
        await caixa.locator('.c2f-tb-mais-item').last().hover();
        conferir(await medir(caixa), esperado, 'mais ferramentas');
        await foto(page, `${nome}-${largura}-menu-mais`);
        await mais.click();
        await expect(caixa).toBeHidden();
    }
    for (const [painel, [botao, id, pronto]] of Object.entries(PAINEIS)) {
        await clicar(page, botao);
        await expect(page.locator(`${id} ${pronto}`).first()).toBeVisible();
        await expect(page.locator(id)).not.toContainText('Carregando');
        conferir(await medir(page.locator(id)), esperado, painel);
        await foto(page, `${nome}-${largura}-painel-${painel.normalize('NFD').replace(/\W/g, '')}`);
        // Item realçado pelo ponteiro.
        const item = page.locator(id).locator('.c2f-add-el, .c2f-view-option, .c2f-backup-item').first();
        if (await item.count()) { await item.hover(); conferir(await medir(page.locator(id)), esperado, `${painel}, realce`); }
        if (painel === 'configurações') {
            await page.locator('[data-page-config-action="pick"]').click();
            const moldura = page.locator('#c2f-page-config-picker > div').nth(1);
            await expect(page.locator('.c2f-pcp-frame')).toBeVisible();
            conferir({ ...await medir(moldura), esquema: esperado.esquema }, esperado, 'moldura');
            await page.frameLocator('.c2f-pcp-frame').locator('.c2f-files, #c2f-files-cont, body').first().waitFor();
            await page.waitForTimeout(800);
            await foto(page, `${nome}-${largura}-moldura`);
            await page.locator('.c2f-pcp-close').click();
            expect.soft(await molduraEmEspera(page), 'moldura reaberta, antes da resposta').toBe(esperado.fundo);
        }
        await page.mouse.click(5, 800);
        await expect(page.locator(id)).toBeHidden();
    }
    // Isolamento: as variáveis ficam no elemento do painel; a página do autor não herda nada e conserva as próprias cores.
    expect(await page.evaluate(() => [getComputedStyle(document.documentElement).getPropertyValue('--c2f-tb-fundo'), getComputedStyle(document.querySelector('#autor')).getPropertyValue('--c2f-tb-fundo'), getComputedStyle(document.querySelector('#autor')).backgroundColor, getComputedStyle(document.querySelector('.marca')).color, getComputedStyle(document.querySelector('#autor input')).backgroundColor])).toEqual(['', '', 'rgb(255, 247, 237)', 'rgb(154, 52, 18)', 'rgb(255, 251, 230)']);
    await page.context().close();
});

test('escuro: prévia de dispositivo, salvar as configurações e a página, e reabrir', async ({ browser }) => {
    const page = await abrir(browser, { tema: 'dark' });
    await editar(page);
    await clicar(page, '.screenPagina[data-width="375px"]');
    const previa = page.locator('#c2f-device-preview iframe');
    await expect(previa).toBeVisible();
    await expect(page.frameLocator('#c2f-device-preview iframe').locator('.marca')).toHaveText('Texto autoral');
    expect(await previa.evaluate((el) => [getComputedStyle(el).backgroundColor, el.getBoundingClientRect().width, getComputedStyle(el.parentElement).backgroundColor])).toEqual(['rgb(255, 255, 255)', 375, 'rgb(51, 65, 85)']);
    await clicar(page, '.screenPagina[data-width="100%"]');
    await expect(previa).toBeHidden();

    await clicar(page, '#c2f-page-config-btn');
    await page.locator('#c2f-pc-og-titulo').fill('Título do teste');
    await page.locator('[data-page-config-action="save"]').click();
    const estado = page.locator('.c2f-page-config-status');
    await expect(estado).not.toBeEmpty();
    await expect(estado).not.toContainText('Salvando');
    conferir(await medir(page.locator('#c2f-page-config-panel')), ESCURO, `configurações salvas (${await estado.textContent()})`);
    expect(await estado.evaluate((el) => getComputedStyle(el).color)).toBe('rgb(110, 231, 183)');
    await page.mouse.click(5, 800);
    await clicar(page, '#c2f-page-config-btn');
    await expect(page.locator('#c2f-pc-og-titulo')).toHaveValue('Título do teste');
    await page.mouse.click(5, 800);

    await page.locator('.marca').filter({ visible: true }).evaluate((el) => { el.textContent = 'Texto alterado'; });
    const envio = page.waitForResponse((r) => r.url().includes('site-toolbar-save') && r.request().method() === 'POST');
    await clicar(page, '#c2f-editbar-save');
    const resposta = await envio, corpo = new URLSearchParams(resposta.request().postData());
    for (const [campo, valor] of corpo) expect(valor, campo).not.toMatch(/c2f-tb-/);
    expect(corpo.get('html')).toContain('<p class="marca">Texto alterado</p>');
    // Só a gravação aceita recarrega a página, e a recarga fecha a barra de edição.
    await expect(barra(page).locator('#c2f-toolbar-editbar')).toBeHidden();
    await expect(page.locator('.marca').filter({ visible: true })).toHaveText('Texto alterado');
    const [salva] = sql(gestor.ligada, "SELECT html, css, css_compiled FROM paginas WHERE id='pagina-do-autor' AND language='pt-br'");
    expect(JSON.stringify(salva)).not.toContain('c2f-tb-');
    await editar(page);
    await clicar(page, '#c2f-page-config-btn');
    await expect(page.locator('#c2f-pc-og-titulo')).toHaveValue('Título do teste');
    conferir(await medir(page.locator('#c2f-page-config-panel')), ESCURO, 'configurações depois de salvar a página');
    await page.context().close();
});

test('escuro: foco pelo teclado nos itens de "mais ferramentas", também no marcado', async ({ browser }) => {
    const page = await abrir(browser, { tema: 'dark', largura: 393 });
    await editar(page);
    const mais = barra(page).locator('#c2f-toolbar-editbar [data-c2f-tb-mais-botao]'), caixa = barra(page).locator('#c2f-toolbar-editbar-mais');
    await mais.focus();
    await page.keyboard.press('Enter');
    for (const [nome, item] of [['comum', caixa.locator('.c2f-tb-mais-item:not([aria-checked="true"])').first()], ['marcado', caixa.locator('.c2f-tb-mais-item[aria-checked="true"]').first()]]) {
        // Abrir o "•••" redimensiona o iframe, que remonta o menu (recalcular() em dashboard.iframe-toolbar.js) e tira do DOM o item focado.
        await expect(async () => {
            await item.focus();
            const m = await medir(caixa);
            if (FOTOS) console.log(`MEDIDA foco ${nome} | ${m.foco.valor.toFixed(2)}`);
            expect(m.foco.onde, `${nome}: item com foco visível`).toContain('c2f-tb-mais-item');
            expect(m.foco.valor, `${nome}: contorno sobre o item`).toBeGreaterThanOrEqual(3);
            expect(await item.evaluate((el) => { const s = getComputedStyle(el); return [s.outlineStyle, s.outlineWidth, s.outlineOffset]; }), nome).toEqual(['solid', '2px', '-2px']);
        }).toPass({ timeout: 10_000 });
        await foto(page, `escuro-393-foco-${nome}`);
    }
    await page.context().close();
});

test('escuro: página do autor com color-scheme escuro não faz a moldura piscar em branco', async ({ browser }) => {
    sql(gestor.ligada, "UPDATE paginas SET css=? WHERE id='pagina-do-autor'", [`:root { color-scheme: dark; } ${AUTOR.css}`]);
    try {
        const page = await abrir(browser, { tema: 'dark' });
        expect(await page.evaluate(() => getComputedStyle(document.documentElement).colorScheme)).toBe('dark');
        await editar(page);
        await clicar(page, '#c2f-page-config-btn');
        await expect(page.locator('#c2f-pc-og-titulo')).toBeVisible();
        // Só a reabertura mostra o defeito: na primeira vez o iframe ainda não carregou documento nenhum.
        await page.locator('[data-page-config-action="pick"]').click();
        await page.frameLocator('.c2f-pcp-frame').locator('#c2f-files-app').waitFor({ timeout: 20_000 });
        await page.locator('.c2f-pcp-close').click();
        expect(await molduraEmEspera(page)).toBe(ESCURO.fundo);
        await page.context().close();
    } finally { sql(gestor.ligada, "UPDATE paginas SET css=? WHERE id='pagina-do-autor'", [AUTOR.css]); }
});

test('tema escuro de projeto segue as cores escuras da barra; projeto claro, não', async ({ browser }) => {
    const original = sql(gestor.ligada, "SELECT css FROM themes WHERE owner='ficticio'")[0].css;
    try {
        for (const [css, marca] of [[original, null], [PROJETO, 'dark']]) {
            sql(gestor.ligada, "UPDATE themes SET css=? WHERE owner='ficticio'", [css]);
            const page = await abrir(browser, { tema: FICTICIO });
            expect(await barra(page).locator('#c2f-toolbar-root').getAttribute('data-c2f-tb-esquema')).toBe(marca);
            await page.context().close();
        }
    } finally { sql(gestor.ligada, "UPDATE themes SET css=? WHERE owner='ficticio'", [original]); }
});

test('cada tema do Core: as cores escuras da barra só com folha de color-scheme escuro', async ({ browser }) => {
    for (const tema of DO_CORE) {
        const page = await abrir(browser, { tema }), marca = /color-scheme:\s*dark/.test(cssDoTema(tema)) ? 'dark' : null;
        expect.soft(await barra(page).locator('#c2f-toolbar-root').getAttribute('data-c2f-tb-esquema'), tema).toBe(marca);
        await page.context().close();
    }
});

test('visitante: a página pública não recebe nada da Editbar', async ({ browser }) => {
    const contexto = await browser.newContext(), page = await contexto.newPage();
    await page.route((url) => url.origin !== gestor.ligada.base, (rota) => rota.abort());
    const html = await (await page.goto(`${gestor.ligada.base}/`)).text();
    expect(html).toContain('Página do autor');
    expect(html).not.toMatch(/c2f-tb-|c2f-site-toolbar|dashboard\/toolbar\.js/);
    await contexto.close();
});
