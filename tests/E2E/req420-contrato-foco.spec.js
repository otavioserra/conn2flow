/**
 * REQ-420: papéis públicos opcionais `--c2fc-acao-sobre` e `--c2fc-lateral-foco` e contraste do foco do Claro, no Gestor real
 * sobre SQLite temporário. O tema de projeto que não declara os dois papéis tem de continuar como estava.
 *
 *   npx playwright test tests/E2E/req420-contrato-foco.spec.js --workers=2 --reporter=line
 */
import { expect, test } from '@playwright/test';
import { assentar } from '../Fixtures/req388/contraste.js';
import { NAVEGADOR, entrar, subirGestor } from './apoio/gestor-sqlite.js';
import { aplicar, foco } from './apoio/medidas-temas.js';
import { COLUNAS, FICTICIO, cssDoTema, papel } from './apoio/temas.js';

test.use({ ...NAVEGADOR, trace: 'off', viewport: { width: 1440, height: 900 }, contextOptions: { reducedMotion: 'reduce' } });
test.describe.configure({ timeout: 120_000 });
let gestor;
test.beforeAll(async () => { test.setTimeout(120_000); gestor = await subirGestor(); });
test.afterAll(() => gestor?.parar());

const OPCIONAIS = /\s*--c2fc-(acao-sobre|lateral-foco): [^;]+;/g;
const ANTIGO = cssDoTema(FICTICIO).replace(OPCIONAIS, '');
/** Folha do tema de projeto trocada na página; as do Core ficam como o servidor mandou. */
const folhaDeProjeto = (page, css) => page.evaluate((texto) => {
    const el = document.getElementById('req420') ?? document.head.appendChild(Object.assign(document.createElement('style'), { id: 'req420' }));
    document.querySelectorAll('style[data-c2f-css-role="appearance"]').forEach((s) => { s.textContent = s.textContent.replace(/html\[data-c2f-appearance="ficticio:marca"\][^{]*\{[^}]*\}/g, ''); });
    el.textContent = texto;
}, css);

const MENU = ['[data-admin-sidebar] [data-menu-item]:not([aria-current="page"])', '#gestor-menu-filtro', '[data-admin-dashboard3d]', '[data-admin-sidebar] a[data-c2f-dica]'];
const contornos = async (page) => {
    const saida = {};
    for (const seletor of MENU) {
        const alvo = page.locator(seletor).filter({ visible: true }).first();
        await page.keyboard.press('Shift');
        await alvo.focus();
        await assentar(page); // o Tailwind anima outline-color
        saida[seletor] = await alvo.evaluate((el) => { const s = getComputedStyle(el); return el.matches(':focus-visible') && [s.outlineColor, s.outlineStyle, s.outlineWidth, s.outlineOffset].join(' '); });
        await alvo.blur();
    }
    return saida;
};

test('foco do menu lateral: segue o papel opcional e, sem ele, fica como sempre', async ({ page }) => {
    await entrar(page, gestor.ligada, 901);
    await page.goto(`${gestor.ligada.base}/dashboard/`);
    const visto = {};
    for (const tema of COLUNAS) { await aplicar(page, tema); visto[tema] = await contornos(page); }
    const semTema = visto[null], item = MENU[0], cor = (t, nome) => papel(t, nome);
    for (const v of Object.values(semTema)) expect(v).toMatch(/ auto 1px \S+$/);
    expect(visto.original).toEqual(semTema);
    expect(visto.classic).toEqual(semTema);
    expect(visto.light).toEqual({ ...semTema, [item]: `${cor('light', 'foco')} solid 2px -2px` });
    for (const s of MENU) expect(visto.dark[s], s).toContain(cor('dark', 'foco'));

    await aplicar(page, FICTICIO);
    for (const s of MENU) {
        expect(visto[FICTICIO][s], s).toContain(cor(FICTICIO, 'lateral-foco'));
        expect(await foco(page, s), s).toBeGreaterThanOrEqual(3);
    }
    // Fora do menu o papel não vale.
    await page.keyboard.press('Shift');
    const topo = page.locator('[data-topbar-toggle="topbar-profile"]');
    await topo.focus();
    await assentar(page);
    expect(await topo.evaluate((el) => getComputedStyle(el).outlineColor)).not.toBe(cor(FICTICIO, 'lateral-foco'));

    // Tema antigo de projeto, sem os papéis opcionais.
    await folhaDeProjeto(page, ANTIGO);
    await aplicar(page, FICTICIO);
    expect(await contornos(page)).toEqual(semTema);
    expect(await foco(page, item)).toBeLessThan(1.5);
});

test('contorno de foco escolhido pelo layout do projeto vence o papel da lateral', async ({ page }) => {
    await entrar(page, gestor.ligada, 901);
    await page.goto(`${gestor.ligada.base}/dashboard/`);
    // Item próprio do projeto (sem `data-menu-item`, que é do menu do Core) e a utilitária como o Tailwind a compila.
    await page.evaluate(() => {
        document.head.appendChild(Object.assign(document.createElement('style'), { textContent: '@layer utilities { .req420-contorno:focus-visible { outline: 2px solid rgb(250, 204, 21); } }' }));
        document.querySelector('[data-admin-sidebar]').insertAdjacentHTML('afterbegin', '<a href="#a" class="req420-contorno">a</a><a href="#b" class="req420-puro">b</a>');
    });
    const cor = async (seletor) => { await page.keyboard.press('Shift'); await page.locator(seletor).focus(); await assentar(page); return page.locator(seletor).evaluate((el) => el.matches(':focus-visible') && getComputedStyle(el).outlineColor); };
    for (const tema of ['classic', 'light', FICTICIO]) { await aplicar(page, tema); expect(await cor('.req420-contorno'), tema).toBe('rgb(250, 204, 21)'); }
    expect(await cor('.req420-puro'), 'sem utilitária, o papel vale').toBe(papel(FICTICIO, 'lateral-foco'));
});

test('texto e ícone sobre a ação: papel opcional alcança todo consumidor; sem ele, branco', async ({ page }) => {
    await entrar(page, gestor.ligada, 901);
    await page.goto(`${gestor.ligada.base}/dashboard/`);
    await page.locator('[data-admin-main]').evaluate((el) => {
        el.insertAdjacentHTML('beforeend', `<div id="amostra420">
            <button class="c2fc-botao c2fc-botao-primario" id="s-botao">a</button><button class="c2fc-botao c2fc-botao-primario loading" id="s-giro">a</button>
            <button class="c2fc-botao c2fc-botao-perigo loading" id="n-perigo">a</button>
            <label class="c2fc-chave" id="s-chave"><input type="checkbox" checked><span class="c2fc-chave-trilho"></span></label>
            <label class="c2fc-chave" id="n-chave"><input type="checkbox"><span class="c2fc-chave-trilho"></span></label>
            <div data-c2f-area-tema><button class="bg-sky-700 text-white" id="s-azul7">a</button><button class="bg-sky-600 text-white" id="s-azul6">a</button><button class="bg-emerald-600 text-white" id="n-verde">a</button></div>
            <div class="interfaceFormPadrao"><button class="bg-sky-600 text-white" id="s-form">a</button></div>
            <button class="bg-sky-700 text-white" id="n-fora">a</button>
            <div data-c2f-area-tema="nao"><button class="bg-sky-700 text-white" id="n-autor">a</button></div></div>`);
    });
    const ler = () => page.evaluate(() => {
        const cor = (el, pseudo, nome) => getComputedStyle(el, pseudo)[nome], saida = { 's-3d': cor(document.querySelector('[data-admin-dashboard3d]'), null, 'color') };
        for (const el of document.querySelectorAll('#amostra420 [id]')) saida[el.id] = el.matches('.loading') ? cor(el, '::after', 'borderTopColor') : el.matches('.c2fc-chave') ? cor(el.lastElementChild, '::after', 'backgroundColor') : cor(el, null, 'color');
        return saida;
    });
    const BRANCO = 'rgb(255, 255, 255)', iguais = (visto, s) => { for (const [id, cor] of Object.entries(visto)) expect(cor, id).toBe(id.startsWith('s-') ? s : BRANCO); };
    for (const tema of COLUNAS.filter((t) => t !== 'dark')) { await aplicar(page, tema); iguais(await ler(), BRANCO); }
    const acaoClara = (css) => css.replace(/--c2fc-acao: [^;]+/, '--c2fc-acao: #e3b8f7').replace(/--c2fc-acao-escuro: [^;]+/, '--c2fc-acao-escuro: #edd0fb');
    await folhaDeProjeto(page, acaoClara(ANTIGO));
    await aplicar(page, FICTICIO);
    iguais(await ler(), BRANCO);
    await folhaDeProjeto(page, acaoClara(cssDoTema(FICTICIO)).replace(/--c2fc-acao-sobre: [^;]+/, '--c2fc-acao-sobre: #2a1434'));
    await aplicar(page, FICTICIO);
    iguais(await ler(), 'rgb(42, 20, 52)');
});

test('Claro: borda e halo do campo em foco com 3:1', async ({ page }) => {
    await entrar(page, gestor.ligada, 901);
    await page.goto(`${gestor.ligada.base}/admin-environment/`);
    await aplicar(page, 'light');
    const campo = page.locator('#site_name');
    const ler = () => campo.evaluate((el) => {
        const tela = document.createElement('canvas').getContext('2d', { willReadFrequently: true });
        const rgba = (cor) => { tela.clearRect(0, 0, 1, 1); tela.fillStyle = cor; tela.fillRect(0, 0, 1, 1); const d = [...tela.getImageData(0, 0, 1, 1).data]; d[3] /= 255; return d; };
        let pai = el.parentElement;
        while (rgba(getComputedStyle(pai).backgroundColor)[3] < 1) pai = pai.parentElement;
        const s = getComputedStyle(el);
        return { borda: rgba(s.borderTopColor), campo: rgba(s.backgroundColor), fora: rgba(getComputedStyle(pai).backgroundColor), anel: s.boxShadow === 'none' ? null : rgba(s.boxShadow.match(/^(?:rgba?|color)\([^)]*\)/)[0]) };
    });
    const luz = (c) => c.slice(0, 3).map((v) => ((v /= 255) <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4)).reduce((s, v, i) => s + v * [0.2126, 0.7152, 0.0722][i], 0);
    const razao = (a, b) => { const [p, q] = [luz(a), luz(b)].sort((u, v) => v - u); return (p + 0.05) / (q + 0.05); };
    await campo.focus();
    await campo.blur();
    await page.mouse.move(0, 0); // o ponteiro do login pode estar sobre o campo
    await assentar(page);
    const repouso = await ler();
    await campo.focus();
    await aplicar(page, 'light');
    const emFoco = await ler(), halo = [0, 1, 2].map((i) => emFoco.anel[i] * emFoco.anel[3] + emFoco.fora[i] * (1 - emFoco.anel[3]));
    const medido = { 'borda x repouso': razao(emFoco.borda, repouso.borda), 'borda x campo': razao(emFoco.borda, emFoco.campo), 'halo x superfície': razao(halo, emFoco.fora), 'borda x halo': razao(emFoco.borda, halo) };
    test.info().annotations.push({ type: 'contraste', description: JSON.stringify(medido) });
    if (process.env.C2F_AMOSTRA_MEDIDAS) console.log(JSON.stringify(medido));
    for (const [nome, valor] of Object.entries(medido)) expect(valor, nome).toBeGreaterThanOrEqual(3);
});
