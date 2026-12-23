/**
 * Polimento de Temas: "Código da página" (#c2f-code-panel) da Editbar no tema escuro do editor, no Gestor real sobre SQLite
 * temporário. Continua a REQ-416: a página é do autor, só a interface da edição escurece.
 *
 *   npx playwright test tests/E2E/polimento-editbar-codigo-escuro.spec.js --reporter=line --workers=2
 */
import { expect, test } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import path from 'node:path';
import { entrar, NAVEGADOR, subirGestor } from './apoio/gestor-sqlite.js';

const FOTOS = process.env.C2F_POLIMENTO_FOTOS;
const HTML = '<section id="autor" class="faixa"><!-- comentário --><h1 title="Olá">Página do autor</h1><p class="marca">Texto autoral &amp; livre</p></section>';
const CSS = '/* comentário */ @media (min-width: 1px) { #autor, .faixa > p:hover { background: #fff7ed; margin: 10px auto; content: "x"; } } .marca { color: #9a3412 !important; }';
/** Autor que repinta os elementos comuns à força. */
const AGRESSIVO = 'div, span, pre, strong, button, textarea { background: #fff !important; color: #111 !important; border-color: #fff !important; } * { outline: none !important; }';
const ESCURO = 'rgb(21, 30, 48)', CLARO = 'rgb(255, 255, 255)';
const ABAS = ['html', 'html_extra_head', 'css', 'css_compiled'];
test.use({ ...NAVEGADOR, trace: 'off' });
test.describe.configure({ timeout: 180_000 });

let gestor;
const sql = ({ banco }, comando, valores = []) => JSON.parse(execFileSync('php', ['-r', '$p=new PDO("sqlite:".$argv[1],null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$q=$p->prepare($argv[2]);$q->execute(json_decode($argv[3]));echo json_encode($q->fetchAll(PDO::FETCH_ASSOC));', banco, comando, JSON.stringify(valores)], { encoding: 'utf8' }));
const autorar = (lado, css) => sql(lado, "UPDATE paginas SET css=? WHERE id='pagina-do-autor'", [css]);
test.beforeAll(async () => {
    test.setTimeout(120_000);
    gestor = await subirGestor();
    for (const lado of [gestor.ligada, gestor.desligada]) sql(lado, "UPDATE paginas SET id='pagina-do-autor', html=?, css=?, html_extra_head=? WHERE id='pagina-raiz-do-sistema'", [HTML, CSS, '<meta name="autor" content="exemplo">\n<script>var numero = 10; function soma(a) { return a + /x/.test("y"); }</script>']);
});
test.afterAll(() => gestor?.parar());

const barra = (page) => page.frameLocator('#c2f-site-toolbar');
const clicar = (page, botao) => barra(page).locator(botao).evaluate((el) => el.click());
const painelDe = (page) => page.locator('#c2f-code-panel');
const aba = (page, id) => page.locator(`[data-code-tab="${id}"]`);
const abrirPainel = async (page) => {
    // Pelo elemento: em telas estreitas o botão pode estar recolhido. Antes de o motor instanciar, o painel responde com um aviso.
    await expect(async () => {
        await clicar(page, '#c2f-code-btn');
        await expect(painelDe(page)).toBeVisible({ timeout: 500 });
    }).toPass({ timeout: 20_000 });
    await expect(page.locator('.CodeMirror').filter({ visible: true })).toContainText(/\S{4}/);
};
async function abrir(browser, { tema, largura = 1440, idioma }) {
    const contexto = await browser.newContext({ reducedMotion: 'reduce', viewport: { width: largura, height: 850 } }), page = await contexto.newPage(), lado = tema ? gestor.ligada : gestor.desligada;
    if (tema) gestor.preferir(lado, 901, tema);
    await entrar(page, lado, 901);
    await page.goto(`${lado.base}/`);
    await expect(barra(page).locator('#c2f-toolbar-bar')).toBeVisible();
    // Só o idioma dos textos do painel: é a mesma variável que o Gestor entrega à página.
    if (idioma) await page.evaluate((v) => { window.gestor = Object.assign(window.gestor || {}, { language: v }); }, idioma);
    await clicar(page, '#c2f-toolbar-edit');
    await expect(barra(page).locator('#c2f-toolbar-editbar')).toBeVisible();
    await page.waitForFunction(() => document.querySelector('[id^="c2f-he-"]'));
    await abrirPainel(page);
    return page;
}

/** Fundo da caixa e todo texto visível abaixo de 4,5:1, com o fundo efetivo (linha ativa e seleção do CodeMirror ficam atrás do texto e são medidas à parte). */
const medir = (page) => painelDe(page).evaluate((painel) => {
    const raiz = painel.querySelector('.c2f-code-box');
    const cor = (c) => { const t = new OffscreenCanvas(1, 1).getContext('2d'); t.fillStyle = c; t.fillRect(0, 0, 1, 1); const d = t.getImageData(0, 0, 1, 1).data; return [d[0], d[1], d[2], d[3] / 255]; };
    const sobre = (a, b) => [0, 1, 2].map((i) => a[i] * a[3] + b[i] * (1 - a[3]));
    const fundo = (el) => { const pilha = []; for (let e = el; e; e = e === raiz ? null : e.parentElement) pilha.unshift(cor(getComputedStyle(e).backgroundColor)); return pilha.reduce((b, c) => sobre(c, b), [255, 255, 255]); };
    const luz = (c) => { const [r, g, b] = c.map((v) => ((v /= 255) <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4)); return 0.2126 * r + 0.7152 * g + 0.0722 * b; };
    const razao = (a, b) => { const [x, y] = [luz(a), luz(b)].sort((m, n) => n - m); return (x + 0.05) / (y + 0.05); };
    const ativa = raiz.querySelector('.CodeMirror-activeline-background'), selecao = document.createElement('div');
    selecao.className = 'CodeMirror-selected';
    const cm = [...raiz.querySelectorAll('.CodeMirror')].find((el) => el.checkVisibility());
    cm?.querySelector('.CodeMirror-lines')?.append(selecao);
    const camadas = [ativa, selecao].filter((el) => el?.isConnected).map((el) => cor(getComputedStyle(el).backgroundColor));
    selecao.remove();
    // Seleção contra o fundo do editor e contra a linha ativa; traço da aba ativa contra o cabeçalho.
    const editor = cm && fundo(cm), marca = !camadas.length ? 0 : Math.min(...[editor, ...(ativa?.isConnected ? [sobre(camadas[0], editor)] : [])].map((f) => razao(sobre(camadas.at(-1), f), f)));
    const sombra = [...raiz.querySelectorAll('[data-code-tab]')].map((el) => [el.dataset.codeTab, getComputedStyle(el).boxShadow]).filter(([, v]) => v !== 'none');
    const traco = sombra.map(([id, v]) => [id, v.replace(/^.*\)\s*/, ''), razao(cor(v.match(/^.*\)/)[0]).slice(0, 3), fundo(raiz.querySelector('.c2f-code-head')))]);
    const ruins = [];
    let pior = 99;
    for (const el of [raiz, ...raiz.querySelectorAll('*')]) {
        if (!el.checkVisibility() || el.closest('.CodeMirror-measure') || ![...el.childNodes].some((n) => n.nodeType === 3 && n.data.replace(/[\s\u200b]/g, ''))) continue;
        const f = fundo(el), fundos = [f, ...(el.closest('.CodeMirror-line') ? camadas.map((c) => sobre(c, f)) : [])];
        for (const [i, x] of fundos.entries()) {
            const v = razao(sobre(cor(getComputedStyle(el).color), x), x);
            pior = Math.min(pior, v);
            if (v < 4.5) ruins.push(`${['fundo', 'linha ativa', 'seleção'][i]} ${v.toFixed(2)} ${el.tagName}.${el.className} ${el.textContent.trim().slice(0, 20)}`);
        }
    }
    const partes = ['.c2f-code-head', '.c2f-code-body', '.c2f-code-foot'].map((s) => `rgb(${fundo(raiz.querySelector(s)).map(Math.round).join(', ')})`);
    return { fundo: getComputedStyle(raiz).backgroundColor, partes, pior, marca, traco, ruins: [...new Set(ruins)] };
});
const foto = async (page, nome) => { if (FOTOS) await page.screenshot({ path: path.join(FOTOS, `${nome}.png`), animations: 'disabled' }); };
const conferirEscuro = async (page, nome) => {
    const m = await medir(page);
    if (FOTOS) console.log(`MEDIDA ${nome} | ${m.fundo} | pior texto ${m.pior.toFixed(2)} | seleção ${m.marca.toFixed(2)} | traço ${JSON.stringify(m.traco)}`);
    expect.soft([m.fundo, ...m.partes], nome).toEqual([ESCURO, ESCURO, ESCURO, ESCURO]);
    expect.soft(m.ruins, `${nome}: texto abaixo de 4,5:1`).toEqual([]);
    expect.soft(m.marca, `${nome}: seleção visível`).toBeGreaterThanOrEqual(2.09);
    // Uma única aba marcada, a ativa: o traço sai ao trocar.
    const ativa = await page.locator('[data-code-body]').filter({ visible: true }).getAttribute('data-code-body');
    expect.soft(m.traco, `${nome}: traço da aba ativa`).toEqual([[ativa, '0px -2px 0px 0px inset', expect.any(Number)]]);
    expect.soft(m.traco[0]?.[2], `${nome}: traço contra o cabeçalho`).toBeGreaterThanOrEqual(3);
};

for (const largura of [1440, 393]) for (const idioma of ['pt-br', 'en']) test(`escuro, ${largura} px, ${idioma}: cabeçalho, quatro abas, editor e rodapé`, async ({ browser }) => {
    const page = await abrir(browser, { tema: 'dark', largura, idioma });
    await expect(painelDe(page).locator('strong')).toHaveText(idioma === 'en' ? 'Page code' : 'Código da página');
    for (const id of ABAS) {
        // Pelo elemento: em 393 px o cabeçalho é mais largo que a caixa, em qualquer tema.
        await aba(page, id).evaluate((el) => el.click());
        await expect(page.locator(`[data-code-body="${id}"]`)).toBeVisible();
        await conferirEscuro(page, `${largura} ${idioma} ${id}`);
        const [ativa, outra] = await Promise.all([aba(page, id), aba(page, ABAS.find((a) => a !== id))].map((b) => b.evaluate((el) => [getComputedStyle(el).backgroundColor, getComputedStyle(el).color])));
        expect.soft(ativa, 'aba ativa').toEqual(['rgb(18, 52, 76)', 'rgb(125, 211, 252)']);
        expect.soft(outra, 'aba inativa').toEqual(['rgba(0, 0, 0, 0)', 'rgb(166, 179, 199)']);
        await foto(page, `escuro-${largura}-${idioma}-${id}`);
    }
    // As variáveis ficam no painel: a página do autor não herda nada.
    expect(await page.evaluate(() => [document.documentElement, document.querySelector('#autor')].map((el) => getComputedStyle(el).getPropertyValue('--c2f-tb-fundo')))).toEqual(['', '']);
    await page.context().close();
});

test('escuro: foco pelo teclado, aplicar HTML e CSS, fechar e reabrir', async ({ browser }) => {
    const page = await abrir(browser, { tema: 'dark' });
    const conteudo = page.locator('#c2f-page-content');
    await aba(page, 'html').click();
    await aba(page, 'html').focus();
    for (let i = 0; i < 6; i++) {
        const foco = await page.evaluate(() => { const el = document.activeElement, s = getComputedStyle(el); return el.closest('.c2f-code-head') && [el.matches(':focus-visible'), s.outlineStyle, s.outlineWidth, s.outlineColor]; });
        if (i) expect.soft(foco, `foco ${i}`).toEqual([true, 'solid', '2px', 'rgb(125, 211, 252)']);
        if (i < 5) await page.keyboard.press('Tab');
    }
    await page.locator('[data-code-body="html"] .CodeMirror').evaluate((el) => el.CodeMirror.setValue('<section id="autor"><p class="marca">Texto aplicado</p></section>'));
    await page.locator('[data-code-action="apply-html"]').click();
    await expect(conteudo.locator('.marca')).toHaveText('Texto aplicado');
    await aba(page, 'css').click();
    await expect(page.locator('[data-code-action="apply-html"]')).toBeHidden();
    await page.locator('[data-code-body="css"] .CodeMirror').evaluate((el) => el.CodeMirror.setValue('.marca { color: rgb(1, 2, 3); }'));
    await expect(conteudo.locator('.marca')).toHaveCSS('color', 'rgb(1, 2, 3)');
    await page.locator('[data-code-action="close"]').click();
    await expect(painelDe(page)).toBeHidden();
    await abrirPainel(page);
    await expect(page.locator('[data-code-body="css"] .CodeMirror')).toContainText('rgb');
    await conferirEscuro(page, 'reaberto');
    await page.mouse.click(5, 800);
    await expect(painelDe(page)).toBeHidden();
    await page.context().close();
});

test('escuro: CSS agressivo do autor não clareia o painel', async ({ browser }) => {
    autorar(gestor.ligada, AGRESSIVO);
    try {
        const page = await abrir(browser, { tema: 'dark' });
        for (const id of ABAS) {
            await aba(page, id).click();
            await conferirEscuro(page, `agressivo ${id}`);
        }
        await foto(page, 'escuro-agressivo');
        await aba(page, 'html').focus();
        await page.keyboard.press('Tab');
        expect(await page.evaluate(() => getComputedStyle(document.activeElement).outlineStyle)).toBe('solid');
        await page.context().close();
    } finally { autorar(gestor.ligada, CSS); }
});

for (const largura of [1440, 393]) for (const [nome, tema] of [['original', 'original'], ['desligado', undefined]]) test(`${nome}, ${largura} px: cores de sempre`, async ({ browser }) => {
    const page = await abrir(browser, { tema, largura });
    for (const id of ABAS) {
        await aba(page, id).evaluate((el) => el.click());
        const m = await medir(page);
        expect([m.fundo, ...m.partes]).toEqual([CLARO, CLARO, CLARO, CLARO]);
        expect(m.traco).toEqual([]);
        await foto(page, `${nome}-${largura}-${id}`);
    }
    const cores = (s) => page.locator(s).evaluate((el) => [getComputedStyle(el).backgroundColor, getComputedStyle(el).color]);
    expect(await cores('[data-code-tab="css_compiled"]')).toEqual(['rgb(15, 23, 42)', 'rgb(248, 250, 252)']);
    expect(await cores('[data-code-tab="html"]')).toEqual(['rgba(0, 0, 0, 0)', 'rgb(71, 85, 105)']);
    expect(await cores('[data-code-action="apply-html"]')).toEqual(['rgb(37, 99, 235)', 'rgb(255, 255, 255)']);
    expect(await cores('[data-code-action="close"]')).toEqual(['rgb(226, 232, 240)', 'rgb(15, 23, 42)']);
    expect(await cores('.c2f-code-foot')).toEqual(['rgba(0, 0, 0, 0)', 'rgb(148, 163, 184)']);
    expect(await cores('[data-code-body="css_compiled"] .CodeMirror')).toEqual(['rgb(0, 0, 0)', 'rgb(234, 234, 234)']);
    await page.context().close();
});

test('visitante: a página pública não recebe o painel nem o editor de código', async ({ browser }) => {
    const contexto = await browser.newContext(), page = await contexto.newPage();
    const html = await (await page.goto(`${gestor.ligada.base}/`)).text();
    expect(html).toContain('Página do autor');
    // O registro de assets cita o CodeMirror em toda página; carregar é outra coisa.
    expect(html).not.toMatch(/c2f-tb-|c2f-code-|c2f-site-toolbar|<(?:link|script)[^>]+codemirror/i);
    await contexto.close();
});
