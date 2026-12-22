/**
 * REQ-394: aviso de manutenção e sessão expirada (gestor/assets/global/global.js) no painel e na página pública.
 * Sem banco, servidor ou manutenção real: a tela vem de tests/Fixtures/req389/tela.php e as respostas 503/401 são simuladas,
 * com o corpo que o `manutencao.php` real produz.
 *
 *   npx playwright test tests/E2E/req394-avisos.spec.js
 *   C2F_AVISO_CAPTURAS=<pasta> grava imagens e medidas. C2F_GLOBAL_JS=<arquivo> troca o global.js (ex.: .min.js ou o de antes).
 */
import { expect, test } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { assentar, contraste } from '../Fixtures/req388/contraste.js';
import { COM_TEMA, CSS_TEMAS, DO_CORE, papel } from './apoio/temas.js';

const RAIZ = path.resolve(__dirname, '../..');
const BASE = 'http://tela.invalid';
const GLOBAL = process.env.C2F_GLOBAL_JS || path.join(RAIZ, 'gestor/assets/global/global.js');
const capturas = process.env.C2F_AVISO_CAPTURAS;
const TIPOS = { '.css': 'text/css', '.js': 'text/javascript', '.png': 'image/png', '.svg': 'image/svg+xml' };
const php = (...args) => execFileSync('php', ['-d', 'display_errors=stderr', ...args], { encoding: 'utf8', maxBuffer: 1e8 });
const corpo = (idioma) => php('-r', 'require $argv[1]; echo manutencao_json($argv[2], null, manutencao_logo($argv[3]));', path.join(RAIZ, 'gestor/bibliotecas/manutencao.php'), idioma, path.join(RAIZ, 'gestor'));
const TEXTOS = { 'pt-br': ['Estamos atualizando o sistema', 'Tentar novamente'], en: ['We are updating the system', 'Try again'] };
/** Projeto que redefine os tokens públicos com o recurso desligado: o aviso não pode mudar. */
const PROJETO = ':root { --c2fc-superficie: rgb(9, 9, 9); --c2fc-tx-forte: rgb(8, 8, 8); --c2fc-tx-2: rgb(7, 7, 7); --c2fc-acao: rgb(6, 6, 6); --c2fc-raio-md: 1px; --c2fc-raio-lg: 1px; }';
/** Página pública mínima: sem controles.css nem controles.js. */
const PUBLICA = '<!DOCTYPE html><html lang="pt-br"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><script src="/vendor/jquery/3.7.1/jquery.min.js"></script><script src="/global/global.js"></script></head><body><button id="origem">a</button></body></html>';

/** O desenho de sempre, valor a valor. */
const ORIGINAL = { caixa: ['rgb(255, 255, 255)', 'rgb(27, 28, 29)', '10px'], titulo: 'rgb(27, 28, 29)', texto: 'rgb(91, 95, 102)', botao: ['rgb(33, 133, 208)', 'rgb(255, 255, 255)', '6px'], fundo: 'rgba(15, 23, 42, 0.6)' };
const CLASSICO = { caixa: ['rgb(255, 255, 255)', 'rgb(44, 62, 80)', '8px'], titulo: 'rgb(44, 62, 80)', texto: 'rgb(95, 107, 108)', botao: ['rgb(21, 101, 168)', 'rgb(255, 255, 255)', '4px'], fundo: 'color(srgb 0.0823529 0.152941 0.25098 / 0.6)' };
const MARCA = { caixa: ['rgb(255, 255, 255)', 'rgb(42, 20, 52)', '12px'], titulo: 'rgb(42, 20, 52)', texto: 'rgb(85, 66, 94)', botao: ['rgb(107, 42, 138)', 'rgb(255, 255, 255)', '8px'], fundo: 'color(srgb 0.0588235 0.0901961 0.164706 / 0.6)' };
/** O que cada papel da folha tem de produzir no aviso. O Clássico e o fictício também estão escritos à mão, acima. */
const canais = (cor) => cor.match(/\d+/g).map((v) => +(v / 255).toPrecision(6)).join(' ');
const daFolha = (t) => ({ caixa: [papel(t, 'superficie'), papel(t, 'tx-forte'), papel(t, 'raio-lg', '12px')], titulo: papel(t, 'tx-forte'), texto: papel(t, 'tx-2'),
    botao: [papel(t, 'acao'), papel(t, 'acao-sobre', '#ffffff'), papel(t, 'raio-md', '8px')], fundo: `color(srgb ${canais(papel(t, 'sobreposicao', '#0f172a'))} / 0.6)` });

const telas = {};
let tailwind;
test.beforeAll(() => {
    tailwind = php(path.join(RAIZ, 'tests/Fixtures/req389/tela.php'), 'tailwind');
    for (const idioma of ['pt-br', 'en']) telas[idioma] = { html: php(path.join(RAIZ, 'tests/Fixtures/req389/tela.php'), idioma, 'variables', 'variables'), manutencao: corpo(idioma) };
});
test.use({ trace: 'off', contextOptions: { reducedMotion: 'reduce' }, viewport: { width: 1440, height: 900 } });
test.describe.configure({ timeout: 60_000 });

/** `estado.manutencao` liga e desliga o 503 simulado; `estado.pedidos` guarda o que a página pediu. */
async function abrir(page, { publica = false, idioma = 'pt-br', tema = null, css = '' } = {}) {
    const estado = { manutencao: true, pedidos: [] };
    const indisponivel = { status: 503, headers: { 'X-C2F-Maintenance': '1', 'Retry-After': '8' }, contentType: 'application/json; charset=UTF-8', body: telas[idioma].manutencao };
    await page.route('**/*', (rota) => {
        const pedido = rota.request(), { pathname, origin } = new URL(pedido.url());
        if (origin !== BASE) return rota.abort();
        estado.pedidos.push(`${pedido.method()} ${pathname}`);
        if (pathname === '/acao') return estado.manutencao ? rota.fulfill(indisponivel) : rota.fulfill({ json: { status: 'Ok' } });
        if (pathname === '/expirada') return rota.fulfill({ status: 401, headers: { 'X-Gestor-Auth-Redirect': '/signin/' }, json: { error: 401, code: 'AUTH_REQUIRED', redirect: 'signin/' } });
        if (pathname === '/signin/') return rota.fulfill({ contentType: 'text/html', body: '<p id="login">login</p>' });
        if (pathname === '/') {
            if (pedido.headers()['x-c2f-maintenance-probe'] && estado.manutencao) return rota.fulfill(indisponivel);
            return rota.fulfill({ contentType: 'text/html; charset=utf-8', body: publica ? PUBLICA : telas[idioma].html });
        }
        if (pathname === '/_galeria/tailwind.css') return rota.fulfill({ contentType: 'text/css', body: tailwind });
        // A galeria e a tela.php trocam o fetch e o $.ajax e barram a navegação; aqui a rede e o login são o assunto.
        if (pathname === '/_galeria/amostra.js') return rota.fulfill({ contentType: 'text/javascript', body: "addEventListener('load', () => { document.documentElement.dataset.galeriaPronta = '1'; Object.assign(window.jQuery, { ajax: window.ajaxReal }); window.fetch = window.fetchReal; });" });
        if (pathname.endsWith('/jquery.min.js')) return rota.fulfill({ contentType: 'text/javascript', body: `${fs.readFileSync(path.join(RAIZ, 'gestor/assets', pathname), 'utf8')}\n;window.ajaxReal = window.jQuery.ajax;` });
        if (pathname === '/global/global.js') return rota.fulfill({ contentType: 'text/javascript', body: `${fs.readFileSync(GLOBAL, 'utf8')}\n;window.fetchReal = window.fetch;` });
        const arquivo = path.join(RAIZ, pathname.startsWith('/_galeria/') ? `tests/Fixtures/req388/${pathname.slice(10)}` : pathname.startsWith('/_modulo/') ? `gestor/modulos/${pathname.slice(9)}` : `gestor/assets${pathname}`);
        return fs.existsSync(arquivo) ? rota.fulfill({ contentType: TIPOS[path.extname(arquivo)] ?? 'application/octet-stream', body: fs.readFileSync(arquivo) }) : rota.fulfill({ status: 404 });
    });
    await page.goto(`${BASE}/`);
    if (!publica) await expect(page.locator('html')).toHaveAttribute('data-galeria-pronta', '1');
    await page.addStyleTag({ content: CSS_TEMAS + css });
    await page.evaluate((t) => {
        if (t) document.documentElement.setAttribute('data-c2f-appearance', t); else document.documentElement.removeAttribute('data-c2f-appearance');
        if (!document.getElementById('origem')) document.querySelector('[data-admin-main]').insertAdjacentHTML('afterbegin', '<button id="origem" type="button">a</button>');
    }, tema);
    return estado;
}
const aviso = (page) => page.locator('[data-c2f-maintenance-notice]');
/** A ação do usuário que cai na manutenção, pelo caminho real: $.ajax ou fetch. */
async function acionar(page, via = 'ajax') {
    await page.locator('#origem').focus();
    await page.evaluate((v) => { if (v === 'ajax') window.jQuery.ajax({ url: '/acao', type: 'POST' }); else window.fetch('/acao', { method: 'POST' }); }, via);
    await expect(aviso(page)).toBeVisible();
    await assentar(page);
}
const desenho = (page) => aviso(page).evaluate((fundo) => {
    const c = (el, ...p) => p.map((x) => getComputedStyle(el).getPropertyValue(x)), [caixa] = fundo.children, q = (s) => caixa.querySelector(s);
    return { caixa: c(caixa, 'background-color', 'color', 'border-top-left-radius'), titulo: c(q('h2'), 'color')[0], texto: c(q('p'), 'color')[0], botao: c(q('button'), 'background-color', 'color', 'border-top-left-radius'), fundo: c(fundo, 'background-color')[0] };
});
const luz = (cor) => cor.match(/\d+/g).slice(0, 3).map((v) => ((v /= 255) <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4)).reduce((s, v, i) => s + v * [0.2126, 0.7152, 0.0722][i], 0);
const razao = (a, b) => { const [p, q] = [luz(a), luz(b)].sort((x, y) => y - x); return (p + 0.05) / (q + 0.05); };

for (const [nome, opcoes, esperado] of [
    ['painel, recurso desligado', {}, ORIGINAL],
    ['painel, desligado e projeto com tokens próprios', { css: PROJETO }, ORIGINAL],
    ['painel, Original', { tema: 'original' }, ORIGINAL],
    ['página pública, sem controles.css', { publica: true }, ORIGINAL],
    ['página pública com tokens do projeto', { publica: true, css: PROJETO }, ORIGINAL],
    ['página com atributo e sem controles.css', { publica: true, tema: 'classic' }, ORIGINAL],
    ['painel, Clássico', { tema: 'classic' }, CLASSICO],
    ['painel, tema de projeto', { tema: 'ficticio:marca' }, MARCA],
    ...DO_CORE.map((tema) => [`painel, ${tema}, pelos papéis da folha`, { tema }, daFolha(tema)]),
]) test(`manutenção: ${nome}`, async ({ page }) => {
    await abrir(page, opcoes);
    await acionar(page);
    expect(await desenho(page)).toEqual(esperado);
});

for (const tema of COM_TEMA) for (const idioma of ['pt-br', 'en']) test(`manutenção em ${tema}, ${idioma}: leitura, contraste e medidas em 1440, 393 e zoom de 200%`, async ({ browser }) => {
    for (const [nome, viewport, deviceScaleFactor] of [['1440', { width: 1440, height: 900 }, 1], ['393', { width: 393, height: 852 }, 1], ['zoom200', { width: 720, height: 450 }, 2]]) {
        const contexto = await browser.newContext({ viewport, deviceScaleFactor, reducedMotion: 'reduce' }), page = await contexto.newPage();
        await abrir(page, { tema, idioma });
        await acionar(page);
        const [titulo, botao] = TEXTOS[idioma], dialogo = page.getByRole('alertdialog');
        await expect(dialogo).toHaveAttribute('aria-modal', 'true');
        await expect(dialogo.getByRole('heading', { name: titulo })).toBeVisible();
        await expect(dialogo.getByRole('button', { name: botao })).toBeVisible();
        await expect(dialogo.locator('p')).toHaveText(JSON.parse(telas[idioma].manutencao).text);
        const caixa = await dialogo.locator('> div').boundingBox();
        expect(caixa.x >= 0 && caixa.y >= 0 && caixa.x + caixa.width <= viewport.width && caixa.y + caixa.height <= viewport.height, `${nome}: aviso inteiro na tela`).toBe(true);
        const d = await desenho(page);
        expect(razao(d.botao[0], d.caixa[0]), `${nome}: botão`).toBeGreaterThanOrEqual(3);
        await dialogo.getByRole('button').focus();
        if (capturas) await page.screenshot({ path: path.join(capturas, `manutencao-${tema.replace(':', '-')}-${idioma}-${nome}.png`) });
        // Só o aviso: o resto da tela é medido pela REQ-389.
        await aviso(page).evaluate((el) => { for (const irmao of document.body.children) if (irmao !== el) irmao.style.setProperty('display', 'none', 'important'); });
        const medida = await contraste(page);
        expect(medida.texto).toBe(3);
        expect([medida.semMedida, medida.falhas], nome).toEqual([0, []]);
        await contexto.close();
    }
});

for (const tema of [null, ...DO_CORE]) test(`manutenção (${tema ?? 'desligado'}): um aviso só, sem CSS, JS ou requisição a mais; teclado e fim`, async ({ page }) => {
    const estado = await abrir(page, { tema });
    const contar = () => page.evaluate(() => [document.querySelectorAll('style, link[rel=stylesheet]').length, document.scripts.length]);
    const antes = await contar();
    estado.pedidos.length = 0;
    await acionar(page);
    await acionar(page, 'fetch');
    await expect(aviso(page)).toHaveCount(1);
    expect(await contar()).toEqual(antes);
    expect(estado.pedidos).toEqual(['POST /acao', 'POST /acao']);

    // Teclado: o botão está na ordem de tabulação, tem foco visível e consulta o próprio endereço.
    const botao = aviso(page).getByRole('button');
    for (let i = 0; i < 200 && !(await botao.evaluate((el) => el === document.activeElement)); i++) await page.keyboard.press('Shift+Tab');
    await expect(botao).toBeFocused();
    expect(await botao.evaluate((el) => getComputedStyle(el).outlineStyle)).not.toBe('none');
    await Promise.all([page.waitForResponse((r) => r.url() === `${BASE}/`), page.keyboard.press('Enter')]);
    await expect(aviso(page)).toHaveCount(1);
    estado.manutencao = false;
    await page.keyboard.press('Enter');
    await expect(aviso(page)).toHaveCount(0);
    expect(estado.pedidos).toEqual(['POST /acao', 'POST /acao', 'GET /', 'GET /']);
    expect(page.url()).toBe(`${BASE}/`);
});

for (const [nome, opcoes] of [['desligado', {}], ['Clássico', { tema: 'classic' }], ['página pública', { publica: true }]]) for (const via of ['ajax', 'fetch']) test(`sessão expirada (${nome}, ${via}): vai ao login, sem aviso desenhado`, async ({ page }) => {
    const estado = await abrir(page, opcoes);
    estado.pedidos.length = 0;
    await page.evaluate((v) => { if (v === 'ajax') window.jQuery.ajax({ url: '/expirada', type: 'POST' }); else window.fetch('/expirada', { method: 'POST' }); }, via);
    await page.waitForURL(`${BASE}/signin/`);
    await expect(page.locator('#login')).toBeVisible();
    expect(estado.pedidos).toEqual(['POST /expirada', 'GET /signin/']);
});

test('medidas de foco e nome do aviso (só registro; o contrato é da REQ-396)', async ({ page }) => {
    test.skip(!capturas, 'grava em C2F_AVISO_CAPTURAS');
    const saida = {};
    for (const tema of [null, ...DO_CORE]) {
        await page.unrouteAll();
        const estado = await abrir(page, { tema }), id = () => page.evaluate(() => document.activeElement.id || document.activeElement.tagName);
        await acionar(page);
        const m = saida[tema ?? 'desligado'] = { focoAoAbrir: await id(), nome: await aviso(page).evaluate((el) => el.getAttribute('aria-label') || el.getAttribute('aria-labelledby')), arvore: await aviso(page).ariaSnapshot() };
        await aviso(page).getByRole('button').focus();
        m.contornoDoFoco = await aviso(page).getByRole('button').evaluate((el) => getComputedStyle(el).outline);
        await page.keyboard.press('Tab');
        m.tabDepoisDoBotao = await page.evaluate(() => !!document.activeElement.closest('[data-c2f-maintenance-notice]'));
        await page.keyboard.press('Escape');
        m.escFecha = (await aviso(page).count()) === 0;
        estado.manutencao = false;
        await aviso(page).getByRole('button').click();
        await expect(aviso(page)).toHaveCount(0);
        m.focoAoFechar = await id();
        // Diálogo nativo aberto: a camada de cima do navegador cobre o aviso.
        estado.manutencao = true;
        await page.evaluate(() => { const d = document.createElement('dialog'); d.style.cssText = 'width:100vw;height:100vh;max-width:none;max-height:none'; document.body.append(d); d.showModal(); window.jQuery.ajax({ url: '/acao', type: 'POST' }); });
        await expect(aviso(page)).toHaveCount(1);
        m.cobertoPorDialogoNativo = await aviso(page).getByRole('button').evaluate((el) => { const r = el.getBoundingClientRect(); return document.elementFromPoint(r.x + 5, r.y + 5) !== el; });
    }
    fs.writeFileSync(path.join(capturas, 'foco-e-leitura.json'), JSON.stringify(saida, null, 1));
});
