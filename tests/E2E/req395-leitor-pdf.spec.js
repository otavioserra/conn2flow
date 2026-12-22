/**
 * REQ-395: moldura do leitor de PDF (gestor/assets/interface/pdf-viewer.js) segue o tema só em área administrativa.
 * Sem banco, servidor, CDN ou PDF.js real: o PDF é gerado aqui (bytes válidos de 3 páginas) e `window.pdfjsLib` é um dublê
 * que lê esses bytes e desenha cada página de forma determinística. O que se prova é a moldura (CSS e marcação do leitor),
 * não o motor do PDF.js, que não é carregado: a CDN é abortada.
 *
 *   npx playwright test tests/E2E/req395-leitor-pdf.spec.js --reporter=line
 *   C2F_PDF_VIEWER=<arquivo> troca o pdf-viewer.js (ex.: a cópia de antes). C2F_PDF_CAPTURAS=<pasta> grava imagens e medidas.
 */
import { expect, test } from '@playwright/test';
import crypto from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';
import { assentar, contraste } from '../Fixtures/req388/contraste.js';
import { cobertura, COM_TEMA, CSS_TEMAS, DO_CORE, papel } from './apoio/temas.js';

const RAIZ = path.resolve(__dirname, '../..');
const BASE = 'http://pdf.invalid';
const VIEWER = process.env.C2F_PDF_VIEWER || path.join(RAIZ, 'gestor/assets/interface/pdf-viewer.js');
const capturas = process.env.C2F_PDF_CAPTURAS;
/** Tema escuro sintético: superfície e fundos escuros, texto forte claro. */
const ESCURO = 'html[data-c2f-appearance="ficticio:escuro"] { --c2fc-superficie: #101418; --c2fc-superficie-2: #1b2128; --c2fc-superficie-3: #232b33; --c2fc-tx-forte: #e8edf2; --c2fc-borda-base: #3a444e; --c2fc-acao-escuro: #8ec5ff; --c2fc-raio-sm: 2px; --c2fc-raio-md: 2px; }';
const TEMAS = `${CSS_TEMAS}\n${ESCURO}`;
/** Projeto que redefine os tokens públicos com o recurso desligado: o leitor não pode mudar. */
const PROJETO = ':root { --c2fc-superficie: rgb(9, 9, 9); --c2fc-superficie-2: rgb(9, 9, 9); --c2fc-superficie-3: rgb(9, 9, 9); --c2fc-tx-forte: rgb(8, 8, 8); --c2fc-borda-base: rgb(7, 7, 7); --c2fc-acao-escuro: rgb(6, 6, 6); --c2fc-raio-sm: 1px; --c2fc-raio-md: 1px; }';

/** PDF válido de `n` páginas, montado em bytes (cabeçalho, objetos, tabela xref e trailer). */
function gerarPdf(n) {
    const objetos = ['<< /Type /Catalog /Pages 2 0 R >>', `<< /Type /Pages /Kids [${[...Array(n).keys()].map((i) => `${3 + i * 2} 0 R`).join(' ')}] /Count ${n} >>`];
    for (let i = 0; i < n; i++) {
        objetos.push(`<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents ${4 + i * 2} 0 R >>`);
        const fluxo = `BT /F1 24 Tf 72 700 Td (Pagina ${i + 1}) Tj ET`;
        objetos.push(`<< /Length ${fluxo.length} >>\nstream\n${fluxo}\nendstream`);
    }
    let saida = '%PDF-1.4\n';
    const posicoes = objetos.map((o, i) => { const p = saida.length; saida += `${i + 1} 0 obj\n${o}\nendobj\n`; return p; });
    const xref = saida.length;
    saida += `xref\n0 ${objetos.length + 1}\n0000000000 65535 f \n${posicoes.map((p) => `${String(p).padStart(10, '0')} 00000 n \n`).join('')}trailer\n<< /Size ${objetos.length + 1} /Root 1 0 R >>\nstartxref\n${xref}\n%%EOF\n`;
    return Buffer.from(saida, 'latin1');
}
const PDF = gerarPdf(3);
const SHA_PDF = crypto.createHash('sha256').update(PDF).digest('hex');
const INVALIDO = Buffer.from('isto nao e um pdf');

/** Dublê do PDF.js: lê os bytes servidos, conta as páginas e desenha o mesmo quadro para a mesma página e escala. */
const DUBLE = `(() => {
  window.pdfjsLib = { GlobalWorkerOptions: { workerSrc: 'x' }, getDocument(src) {
    return { promise: fetch(src).then((r) => { if (!r.ok) throw new Error('HTTP ' + r.status); return r.arrayBuffer(); }).then((buf) => {
      const texto = new TextDecoder('latin1').decode(buf);
      if (!texto.startsWith('%PDF-')) throw new Error('PDF inválido');
      const total = (texto.match(/\\/Type \\/Page\\b/g) || []).length;
      return { numPages: total, getPage: (n) => Promise.resolve({
        getViewport: ({ scale }) => ({ width: 612 * scale, height: 792 * scale }),
        render: ({ canvasContext: c, viewport: v }) => { c.fillStyle = '#ffffff'; c.fillRect(0, 0, v.width, v.height);
          c.fillStyle = ['#c0392b', '#27ae60', '#2980b9'][n - 1]; c.fillRect(v.width * 0.1, v.height * 0.1, v.width * 0.3, v.height * 0.2);
          c.fillStyle = '#000'; c.font = Math.round(v.width / 20) + 'px monospace'; c.fillText('Pagina ' + n, v.width * 0.1, v.height * 0.5); return { promise: Promise.resolve() }; } }) };
    }) }; } };
})();`;

const IDIOMAS = { 'pt-br': { status: (p, t) => `Página ${p} / ${t}`, paginas: (t) => `${t} páginas`, erro: 'Não foi possível exibir o PDF neste navegador.', abrir: 'Abrir o arquivo' }, en: { status: (p, t) => `Page ${p} / ${t}`, paginas: (t) => `${t} pages`, erro: 'This browser could not display the PDF.', abrir: 'Open the file' } };

/** Fundo do botão na área com tema: 14% da cor do texto da barra (a serialização do navegador para color-mix). */
const FUNDO_BOTAO = (rgb) => `color(srgb ${rgb.split(', ').map((v) => +(v / 255).toFixed(3)).join(' ')} / 0.14)`;
/** O desenho de sempre, valor a valor. Barra: fundo, texto; botão: raio; páginas: fundo; link do erro. */
const ORIGINAL = { host: ['rgb(241, 245, 249)', 'rgb(203, 213, 225)', '4px'], barra: ['rgb(31, 41, 55)', 'rgb(248, 250, 252)'], botao: ['rgb(248, 250, 252)', '6px', 'rgba(255, 255, 255, 0.14)'], paginas: 'rgb(226, 232, 240)', link: 'rgb(29, 78, 216)', canvas: ['rgb(255, 255, 255)', 'rgba(15, 23, 42, 0.25) 0px 1px 6px 0px'], erro: ['rgb(127, 29, 29)', 'rgb(254, 242, 242)'] };
const CLASSICO = { ...ORIGINAL, host: ['rgb(248, 249, 250)', 'rgb(222, 226, 230)', '4px'], barra: ['rgb(44, 62, 80)', 'rgb(255, 255, 255)'], botao: ['rgb(255, 255, 255)', '4px', FUNDO_BOTAO('255, 255, 255')], paginas: 'rgb(238, 241, 244)', link: 'rgb(17, 79, 133)' };
const MARCA = { ...ORIGINAL, host: ['rgb(250, 248, 243)', 'rgb(226, 232, 240)', '6px'], barra: ['rgb(42, 20, 52)', 'rgb(255, 255, 255)'], botao: ['rgb(255, 255, 255)', '8px', FUNDO_BOTAO('255, 255, 255')], paginas: 'rgb(241, 236, 244)', link: 'rgb(79, 29, 104)' };
/** O que os papéis da folha têm de produzir na moldura. O Clássico e o fictício também estão escritos à mão, acima. */
/** No Escuro o texto forte é claro e a caixa de erro continua clara: barra e link usam os papéis que a folha dele escolhe. O contraste dos dois é medido adiante. */
const PROPRIO = { dark: () => ({ barra: [papel('dark', 'superficie-3'), papel('dark', 'tx-forte')], botao: [papel('dark', 'tx-forte'), papel('dark', 'raio-md'), 'rgba(255, 255, 255, 0.14)'], link: ORIGINAL.link }) };
const daFolha = (t) => ({ ...ORIGINAL, host: [papel(t, 'superficie-2'), papel(t, 'borda-base', '#e2e8f0'), papel(t, 'raio-sm', '6px')], barra: [papel(t, 'tx-forte'), papel(t, 'superficie')],
    botao: [papel(t, 'superficie'), papel(t, 'raio-md', '8px'), FUNDO_BOTAO(papel(t, 'superficie').match(/\d+/g).join(', '))], paginas: papel(t, 'superficie-3'), link: papel(t, 'acao-escuro'), ...PROPRIO[t]?.() });

test.use({ trace: 'off', contextOptions: { reducedMotion: 'reduce' }, viewport: { width: 1440, height: 900 } });
test.describe.configure({ timeout: 60_000 });

/**
 * area: 'admin' = dentro de data-c2f-area-tema; 'nao' = área com conteúdo do autor (="nao") ao redor do leitor;
 * 'aninhada' = leitor num trecho ="nao" dentro da área; 'sem' = fora de qualquer área (site público, página do autor, prévia).
 * `controles: false` omite o controles.css (tokens inexistentes), como no site público.
 */
async function abrir(page, { area = 'admin', idioma = 'pt-br', tema = null, css = '', controles = true, src = '/doc.pdf', scroll = 'page', pagina = null, duble = true, toolbar = true, preparar = null } = {}) {
    const estado = { pedidos: [], pdf: PDF, status: 200 };
    if (preparar) preparar(estado);
    await page.route('**/*', (rota) => {
        const pedido = rota.request(), { pathname, origin } = new URL(pedido.url());
        if (origin !== BASE) { estado.pedidos.push(`BLOQUEADO ${origin}`); return rota.abort(); }
        estado.pedidos.push(`${pedido.method()} ${pathname}`);
        if (pathname === '/') return rota.fulfill({ contentType: 'text/html; charset=utf-8', body: html() });
        if (pathname === '/doc.pdf') return estado.status === 200 ? rota.fulfill({ contentType: 'application/pdf', body: estado.pdf }) : rota.fulfill({ status: estado.status });
        if (pathname === '/invalido.pdf') return rota.fulfill({ contentType: 'application/pdf', body: INVALIDO });
        if (pathname === '/interface/pdf-viewer.js') return rota.fulfill({ contentType: 'text/javascript', body: fs.readFileSync(VIEWER) });
        const arquivo = path.join(RAIZ, 'gestor/assets', pathname);
        return fs.existsSync(arquivo) ? rota.fulfill({ contentType: pathname.endsWith('.css') ? 'text/css' : 'text/javascript', body: fs.readFileSync(arquivo) }) : rota.fulfill({ status: 404 });
    });
    const leitor = `<div class="conn2flow-pdfjs" data-pdf-src="${src}" data-pdf-zoom="page-width" data-pdf-toolbar="${toolbar ? 1 : 0}" data-pdf-scroll="${scroll}"${pagina ? ` data-pdf-page="${pagina}"` : ''} style="width:100%;height:600px"></div>`;
    const miolo = { admin: `<main data-c2f-area-tema>${leitor}</main>`, nao: `<main data-c2f-area-tema="nao">${leitor}</main>`, aninhada: `<main data-c2f-area-tema><div data-c2f-area-tema="nao">${leitor}</div></main>`, sem: `<main>${leitor}</main>`, proprio: `<main data-c2f-area-tema>${leitor.replace('class="conn2flow-pdfjs"', 'class="conn2flow-pdfjs" data-c2f-area-tema="nao"')}</main>` }[area];
    const html = () => `<!DOCTYPE html><html lang="${idioma}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">${controles ? '<link rel="stylesheet" href="/interface/controles.css">' : ''}</head><body style="margin:0"><button id="antes" type="button">a</button>${miolo}<button id="depois" type="button">b</button></body></html>`;
    await page.addInitScript((i) => { window.gestor = { language: i }; }, idioma);
    if (duble) await page.addInitScript(DUBLE);
    await page.goto(`${BASE}/`);
    await page.addStyleTag({ content: TEMAS + css });
    await page.evaluate((t) => { if (t) document.documentElement.setAttribute('data-c2f-appearance', t); else document.documentElement.removeAttribute('data-c2f-appearance'); }, tema);
    // O script do leitor entra depois do CSS de tema, como o `srcdoc` do editor e a página pública o fazem.
    await page.addScriptTag({ url: `${BASE}/interface/pdf-viewer.js` });
    await pronto(page);
    return estado;
}
/** Espera o leitor terminar: canvas das páginas ou caixa de erro. */
const pronto = (page) => page.waitForFunction(() => { const h = document.querySelector('.conn2flow-pdfjs'); return h && (h.querySelector('canvas') || h.querySelector('.conn2flow-pdfjs-error') || (!h.hasAttribute('data-c2f-pdfjs-ready') && !h.getAttribute('data-pdf-src'))); });
const leitor = (page) => page.locator('.conn2flow-pdfjs');
const cores = (page) => page.evaluate(() => {
    const c = (el, ...p) => { const s = getComputedStyle(el); return p.map((x) => s.getPropertyValue(x)); }, q = (s) => document.querySelector(s);
    const fotografia = (s, ...p) => (q(s) ? c(q(s), ...p) : null);
    const host = c(q('.conn2flow-pdfjs'), 'background-color', 'border-top-color', 'border-top-left-radius');
    return { host, barra: fotografia('.conn2flow-pdfjs-toolbar', 'background-color', 'color'), botao: fotografia('.conn2flow-pdfjs-toolbar button', 'color', 'border-top-left-radius', 'background-color'), paginas: fotografia('.conn2flow-pdfjs-pages', 'background-color')?.[0] ?? null, link: fotografia('.conn2flow-pdfjs-error a', 'color')?.[0] ?? null, canvas: fotografia('.conn2flow-pdfjs-pages canvas', 'background-color', 'box-shadow'), erro: fotografia('.conn2flow-pdfjs-error', 'color', 'background-color') };
});
/** Compara só o que existe na tela: sem barra, sem erro etc. */
const mesmo = (obtido, esperado) => { const r = {}; for (const k of Object.keys(obtido)) r[k] = obtido[k] === null ? null : esperado[k]; return r; };
const sha = (dados) => crypto.createHash('sha256').update(dados).digest('hex');
const quadros = (page) => page.evaluate(() => [...document.querySelectorAll('.conn2flow-pdfjs-pages canvas')].map((c) => [c.width, c.height, c.toDataURL()]));
const status = (page) => page.locator('.conn2flow-pdfjs-status').textContent();
const luz = (cor) => cor.match(/[\d.]+/g).slice(0, 3).map((v) => ((v /= 255) <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4)).reduce((s, v, i) => s + v * [0.2126, 0.7152, 0.0722][i], 0);
const razao = (a, b) => { const [p, q] = [luz(a), luz(b)].sort((x, y) => y - x); return (p + 0.05) / (q + 0.05); };

const CONTEXTOS = [
    ['painel, recurso desligado', { area: 'admin' }, ORIGINAL],
    ['painel, desligado e projeto com tokens próprios', { area: 'admin', css: PROJETO }, ORIGINAL],
    ['painel, Original', { area: 'admin', tema: 'original' }, ORIGINAL],
    ['painel, Original e projeto com tokens próprios', { area: 'admin', tema: 'original', css: PROJETO }, ORIGINAL],
    ['site público, sem controles.css, com o atributo', { area: 'sem', tema: 'classic', controles: false }, ORIGINAL],
    ['página do autor (fora de área), Clássico', { area: 'sem', tema: 'classic' }, ORIGINAL],
    ['conteúdo do autor (área "nao"), Clássico', { area: 'nao', tema: 'classic' }, ORIGINAL],
    ['trecho "nao" dentro da área, Clássico', { area: 'aninhada', tema: 'classic' }, ORIGINAL],
    ['"nao" no próprio leitor, dentro da área, Clássico', { area: 'proprio', tema: 'classic' }, ORIGINAL],
    ['área sem controles.css, Clássico', { area: 'admin', tema: 'classic', controles: false }, ORIGINAL],
    ['painel, Clássico', { area: 'admin', tema: 'classic' }, CLASSICO],
    ['painel, tema de projeto', { area: 'admin', tema: 'ficticio:marca' }, MARCA],
    ...DO_CORE.map((tema) => [`painel, ${tema}, pelos papéis da folha`, { area: 'admin', tema }, daFolha(tema)]),
    ...DO_CORE.filter((t) => t !== 'classic').map((tema) => [`conteúdo do autor (área "nao"), ${tema}`, { area: 'nao', tema }, ORIGINAL]),
];

for (const [nome, opcoes, esperado] of CONTEXTOS) test(`moldura: ${nome}`, async ({ page }) => {
    await abrir(page, opcoes);
    const obtido = await cores(page);
    expect(obtido.barra).not.toBeNull();
    expect(obtido.canvas).not.toBeNull();
    expect(obtido).toEqual(mesmo(obtido, esperado));
});

test('o canvas não muda com o tema (pixels iguais)', async ({ page }) => {
    const base = [];
    const todos = [['desligado', { area: 'admin' }], ['Original', { area: 'admin', tema: 'original' }], ...COM_TEMA.map((tema) => [`${tema} no painel`, { area: 'admin', tema }]), ['Clássico fora de área', { area: 'sem', tema: 'classic' }]];
    for (const [nome, opcoes] of todos) {
        await page.unrouteAll();
        await abrir(page, { ...opcoes, scroll: 'vertical' });
        const q = await quadros(page);
        expect(q, nome).toHaveLength(3);
        base.push([nome, q]);
    }
    for (const [nome, q] of base.slice(1)) expect(q, nome).toEqual(base[0][1]);
    // O quadro tem de ser o desenho do dublê (garante que a comparação não é entre páginas em branco).
    expect(new Set(base[0][1].map(([, , dados]) => dados)).size).toBe(3);
});

// Download pelo caminho do produto: o link que o leitor mostra na caixa de erro (biblioteca indisponível) leva ao arquivo, e os bytes têm o SHA-256 do gerado.
test('o download pelo link do leitor entrega os mesmos bytes em qualquer tema', async ({ page }) => {
    for (const [nome, opcoes] of [['desligado', {}], ['Original', { tema: 'original' }], ...COM_TEMA.map((tema) => [`${tema} no painel`, { tema }]), ['tema escuro', { tema: 'ficticio:escuro' }], ['Clássico fora de área', { area: 'sem', tema: 'classic' }]]) {
        await page.unrouteAll();
        await abrir(page, { ...opcoes, duble: false });
        const link = page.locator('.conn2flow-pdfjs-error a');
        await expect(link, nome).toBeVisible();
        const href = await link.getAttribute('href');
        const baixado = await page.evaluate(async (url) => { const r = await fetch(new URL(url, location.href)); return { tipo: r.headers.get('content-type'), bytes: [...new Uint8Array(await r.arrayBuffer())] }; }, await link.evaluate((el) => el.href));
        expect(href, nome).toBe('/doc.pdf');
        expect(baixado.tipo, nome).toBe('application/pdf');
        expect(sha(Buffer.from(baixado.bytes)), nome).toBe(SHA_PDF);
    }
});

/** Tema escuro sintético: a barra (tx-forte) fica clara e o texto da barra (superficie) escuro. */
for (const idioma of ['pt-br', 'en']) test(`tema escuro sintético (${idioma}): botões da barra continuam visíveis e legíveis, só dentro da área`, async ({ page }) => {
    const dentro = async (opcoes) => { await page.unrouteAll(); await abrir(page, { ...opcoes, idioma }); return page.evaluate(() => {
        const b = document.querySelector('.c2f-pdfjs-next'), bar = document.querySelector('.conn2flow-pdfjs-toolbar'), c = (el, p) => getComputedStyle(el).getPropertyValue(p);
        return { barra: c(bar, 'background-color'), texto: c(b, 'color'), botao: c(b, 'background-color') }; }); };
    const sobre = (c, f) => { const [r, g, b, a = 1] = c.match(/[\d.]+/g).map(Number); const q = f.match(/\d+/g).map(Number); return `rgb(${[r, g, b].map((v, i) => Math.round(v * a + q[i] * (1 - a))).join(',')})`; };
    // color-mix volta como color(srgb ...): lê pelo canvas.
    const rgba = (c) => page.evaluate((x) => { const t = document.createElement('canvas').getContext('2d'); t.fillStyle = x; t.fillRect(0, 0, 1, 1); const d = t.getImageData(0, 0, 1, 1).data; return `rgba(${d[0]}, ${d[1]}, ${d[2]}, ${(d[3] / 255).toFixed(3)})`; }, c);
    const m = await dentro({ tema: 'ficticio:escuro' });
    const [barra, texto, botao] = [m.barra, m.texto, await rgba(m.botao)];
    const [r, g, b, a] = botao.match(/[\d.]+/g).map(Number);
    expect(a, 'o fundo do botão acompanha o texto da barra, não o branco').toBeGreaterThan(0.13);
    expect(r + g + b, 'escuro sobre barra clara').toBeLessThan(150);
    const fundoBotao = sobre(botao, barra);
    expect(razao(texto, fundoBotao), 'seta sobre o botão').toBeGreaterThanOrEqual(4.5);
    expect(razao(fundoBotao, barra), 'o botão não some na barra').toBeGreaterThanOrEqual(1.3);
    // Hover medido no navegador, com o ponteiro no botão: 28% da cor do texto da barra.
    await page.locator('.c2f-pdfjs-next').hover();
    const hover = await rgba(await page.locator('.c2f-pdfjs-next').evaluate((el) => getComputedStyle(el).backgroundColor));
    const [hr, hg, hb, ha] = hover.match(/[\d.]+/g).map(Number);
    expect(ha, 'o hover acompanha o texto da barra, não o branco').toBeGreaterThan(0.27);
    expect(hr + hg + hb, 'hover escuro sobre barra clara').toBeLessThan(150);
    expect(razao(sobre(hover, barra), barra), 'o hover não some na barra').toBeGreaterThan(razao(fundoBotao, barra));
    expect(razao(texto, sobre(hover, barra)), 'seta sobre o hover').toBeGreaterThanOrEqual(4.5);
    await page.mouse.move(0, 0); // as telas seguintes são medidas sem o ponteiro sobre o botão
    // Fora da área o tema escuro não chega: barra e botão de sempre.
    const fora = await dentro({ area: 'sem', tema: 'ficticio:escuro' });
    expect([fora.barra, fora.texto, fora.botao]).toEqual(['rgb(31, 41, 55)', 'rgb(248, 250, 252)', 'rgba(255, 255, 255, 0.14)']);
    // Clássico não perde: seta sobre botão e botão sobre barra como antes (7,18:1 e 1,53:1).
    const c = await dentro({ tema: 'classic' });
    const fc = sobre(await rgba(c.botao), c.barra);
    expect(razao(c.texto, fc)).toBeGreaterThanOrEqual(7);
    expect(razao(fc, c.barra)).toBeGreaterThanOrEqual(1.5);
});

for (const idioma of ['pt-br', 'en']) for (const tema of [null, 'classic']) test(`navegação, zoom e teclado (${tema ?? 'desligado'}, ${idioma}): igual em qualquer tema`, async ({ page }) => {
    const L = IDIOMAS[idioma];
    await abrir(page, { tema, idioma });
    const observado = [];
    const nota = async (rotulo) => observado.push([rotulo, await status(page), (await quadros(page)).map(([l, a, d]) => [l, a, sha(d)]), await page.locator('.c2f-pdfjs-prev').isDisabled(), await page.locator('.c2f-pdfjs-next').isDisabled()]);
    await nota('inicio');
    expect(observado[0].slice(1, 2)).toEqual([L.status(1, 3)]);
    expect(observado[0][3]).toBe(true);
    // Teclado: Tab chega ao próximo, Enter e Espaço acionam; o botão desabilitado fica fora da ordem.
    await page.locator('#antes').focus();
    await page.keyboard.press('Tab');
    await expect(page.locator('.c2f-pdfjs-next')).toBeFocused();
    expect(await page.locator('.c2f-pdfjs-next').evaluate((el) => el.matches(':focus-visible') && getComputedStyle(el).outlineStyle !== 'none')).toBe(true);
    await page.keyboard.press('Enter');
    await expect(page.locator('.conn2flow-pdfjs-status')).toHaveText(L.status(2, 3));
    await nota('pagina 2');
    await page.locator('.c2f-pdfjs-next').focus();
    await page.keyboard.press('Space');
    await expect(page.locator('.conn2flow-pdfjs-status')).toHaveText(L.status(3, 3));
    expect(await page.locator('.c2f-pdfjs-next').isDisabled()).toBe(true);
    await nota('pagina 3');
    await page.locator('.c2f-pdfjs-prev').focus();
    await page.keyboard.press('Enter');
    await expect(page.locator('.conn2flow-pdfjs-status')).toHaveText(L.status(2, 3));
    // Zoom: cada passo multiplica por 1,25 e volta ao tamanho.
    const largura = () => page.evaluate(() => document.querySelector('.conn2flow-pdfjs-pages canvas').width);
    const antes = await largura();
    await page.locator('.c2f-pdfjs-zoom-in').click();
    await expect.poll(largura).toBe(Math.floor(antes * 1.25));
    await nota('zoom +');
    await page.locator('.c2f-pdfjs-zoom-out').focus();
    await page.keyboard.press('Enter');
    await expect.poll(largura).toBe(antes);
    await nota('zoom -');
    // Rolagem contínua: um canvas por página e total no estado.
    await page.unrouteAll();
    await abrir(page, { tema, idioma, scroll: 'vertical' });
    expect(await status(page)).toBe(L.paginas(3));
    expect(await page.locator('.conn2flow-pdfjs-pages canvas').count()).toBe(3);
    expect(await page.locator('.c2f-pdfjs-prev').isDisabled()).toBe(true);
    await nota('vertical');
    // Página inicial pelo atributo e fora do intervalo.
    await page.unrouteAll();
    await abrir(page, { tema, idioma, pagina: 3 });
    expect(await status(page)).toBe(L.status(3, 3));
    await page.unrouteAll();
    await abrir(page, { tema, idioma, pagina: 9 });
    expect(await status(page)).toBe(L.status(1, 3));
    if (capturas) fs.writeFileSync(path.join(capturas, `navegacao-${tema ?? 'desligado'}-${idioma}.json`), JSON.stringify(observado, null, 1));
});

test('navegação e zoom: o resultado em todo tema é o mesmo do recurso desligado', async ({ page }) => {
    const rodar = async (tema) => {
        await page.unrouteAll();
        await abrir(page, { tema });
        const saida = [];
        for (const clique of ['.c2f-pdfjs-next', '.c2f-pdfjs-zoom-in', '.c2f-pdfjs-prev', '.c2f-pdfjs-zoom-out']) {
            await page.locator(clique).click();
            await assentar(page);
            saida.push([await status(page), (await quadros(page)).map(([l, a, d]) => [l, a, sha(d)])]);
        }
        return saida;
    };
    const desligado = await rodar(null);
    for (const tema of ['original', ...COM_TEMA]) expect(await rodar(tema), tema).toEqual(desligado);
});

test('sem barra (data-pdf-toolbar=0) e sem origem: sem botão, sem erro de script', async ({ page }) => {
    const erros = [];
    page.on('pageerror', (e) => erros.push(e.message));
    await abrir(page, { tema: 'classic', toolbar: false, scroll: 'vertical' });
    expect(await page.locator('.conn2flow-pdfjs-toolbar').count()).toBe(0);
    expect(await page.locator('.conn2flow-pdfjs-pages canvas').count()).toBe(3);
    await page.unrouteAll();
    await abrir(page, { tema: 'classic', src: '' });
    await expect(page.locator('.conn2flow-pdfjs-error')).toBeVisible();
    expect(await page.locator('.conn2flow-pdfjs-error a').count()).toBe(0);
    expect(erros).toEqual([]);
});

for (const idioma of ['pt-br', 'en']) for (const [rotulo, preparar] of [
    ['arquivo ausente (404)', (estado) => { estado.status = 404; }],
    ['PDF inválido', (estado) => { estado.pdf = INVALIDO; }],
    ['biblioteca indisponível (CDN abortada)', null],
]) test(`falha controlada (${rotulo}, ${idioma}): caixa de erro, link do arquivo e cores fixas`, async ({ page }) => {
    const L = IDIOMAS[idioma], medidos = cobertura('PDF, erro');
    for (const tema of [null, ...DO_CORE]) {
        await page.unrouteAll();
        const estado = await abrir(page, { tema, idioma, duble: preparar !== null, preparar });
        await expect(page.locator('.conn2flow-pdfjs-error p').first()).toHaveText(L.erro);
        const link = page.locator('.conn2flow-pdfjs-error a');
        await expect(link).toHaveText(L.abrir);
        await expect(link).toHaveAttribute('href', '/doc.pdf');
        await expect(link).toHaveAttribute('target', '_blank');
        await expect(link).toHaveAttribute('rel', 'noopener');
        expect(await page.locator('.conn2flow-pdfjs-pages canvas').count()).toBe(0);
        const c = await cores(page);
        expect(c.erro).toEqual(['rgb(127, 29, 29)', 'rgb(254, 242, 242)']);
        // Dentro do painel só a moldura e o link acompanham o tema; o aviso de erro fica como está.
        expect(c.link).toBe(tema ? daFolha(tema).link : 'rgb(29, 78, 216)');
        medidos.anotar(tema);
        const medida = await contraste(page);
        expect([medida.semMedida, medida.falhas], `${tema}: contraste da caixa de erro`).toEqual([0, []]);
        if (tema) expect(razao(c.link, c.erro[1]), 'link sobre o fundo do aviso').toBeGreaterThanOrEqual(4.5);
        const bloqueados = estado.pedidos.filter((p) => p.startsWith('BLOQUEADO'));
        expect(bloqueados, 'biblioteca indisponível tenta a CDN uma vez; nas demais não há terceiros').toHaveLength(preparar ? 0 : 1);
        // O link de erro é o único meio de baixar: leva ao arquivo, que segue com os mesmos bytes.
        if (preparar === null) expect(sha(PDF)).toBe(SHA_PDF);
    }
    medidos.cobrar();
});

for (const tema of COM_TEMA) for (const idioma of ['pt-br', 'en']) test(`contraste e medidas em ${tema}, ${idioma}: 1440, 393 e zoom de 200%`, async ({ browser }) => {
    const L = IDIOMAS[idioma];
    for (const [nome, viewport, deviceScaleFactor] of [['1440', { width: 1440, height: 900 }, 1], ['393', { width: 393, height: 852 }, 1], ['zoom200', { width: 720, height: 450 }, 2]]) {
        const contexto = await browser.newContext({ viewport, deviceScaleFactor, reducedMotion: 'reduce' }), page = await contexto.newPage();
        await abrir(page, { tema, idioma });
        await expect(page.locator('.conn2flow-pdfjs-status')).toHaveText(L.status(1, 3));
        // O leitor cabe na tela, sem rolagem horizontal da página nem do contêiner.
        const medidas = await page.evaluate(() => { const h = document.querySelector('.conn2flow-pdfjs'), r = h.getBoundingClientRect(); return { dentro: r.left >= 0 && r.right <= innerWidth, rolagemPagina: document.documentElement.scrollWidth > innerWidth, rolagemLeitor: h.scrollWidth > h.clientWidth, barra: document.querySelector('.conn2flow-pdfjs-toolbar').getBoundingClientRect().height }; });
        expect(medidas, nome).toMatchObject({ dentro: true, rolagemPagina: false, rolagemLeitor: false });
        await page.locator('.c2f-pdfjs-next').focus();
        if (capturas) await page.screenshot({ path: path.join(capturas, `leitor-${tema.replace(':', '-')}-${idioma}-${nome}.png`) });
        // Texto da barra (estado e setas) em 4,5:1; controles em 3:1 sobre a barra.
        const medida = await contraste(page);
        expect([medida.semMedida, medida.falhas], nome).toEqual([0, []]);
        const barra = await cores(page);
        // O fundo do botão volta do navegador como color(srgb ... / alfa): lê pelo canvas.
        const botao = await page.locator('.c2f-pdfjs-next').evaluate((el) => { const t = document.createElement('canvas').getContext('2d'); t.fillStyle = getComputedStyle(el).backgroundColor; t.fillRect(0, 0, 1, 1); const d = t.getImageData(0, 0, 1, 1).data; return `rgba(${d[0]}, ${d[1]}, ${d[2]}, ${d[3] / 255})`; });
        const [r, g, b, a = 1] = botao.match(/[\d.]+/g).map(Number), fundo = barra.barra[0].match(/\d+/g).map(Number);
        const mistura = `rgb(${[r, g, b].map((v, i) => Math.round(v * a + fundo[i] * (1 - a))).join(',')})`;
        expect(razao(barra.botao[0], mistura), `${nome}: seta sobre o botão`).toBeGreaterThanOrEqual(4.5);
        if (capturas) fs.appendFileSync(path.join(capturas, 'contraste.txt'), `${tema} ${idioma} ${nome}: texto da barra ${razao(barra.barra[1], barra.barra[0]).toFixed(2)}, seta sobre botão ${razao(barra.botao[0], mistura).toFixed(2)}, botão sobre barra ${razao(mistura, barra.barra[0]).toFixed(2)}, altura da barra ${medidas.barra}px\n`);
        await contexto.close();
    }
});

for (const tema of [null, 'classic']) test(`pedidos e injeção (${tema ?? 'desligado'}): nenhum arquivo, estilo ou script além dos de sempre`, async ({ page }) => {
    const estado = await abrir(page, { tema });
    const contar = () => page.evaluate(() => [document.querySelectorAll('style').length, document.querySelectorAll('link[rel=stylesheet]').length, document.scripts.length, document.querySelectorAll('#conn2flow-pdfjs-styles').length]);
    expect(await contar()).toEqual([2, 1, 1, 1]);
    // Só o documento, o CSS dos controles, o leitor e o PDF: nenhuma requisição a terceiros, nenhuma busca nova.
    expect([...new Set(estado.pedidos)].sort()).toEqual(['GET /', 'GET /doc.pdf', 'GET /interface/controles.css', 'GET /interface/pdf-viewer.js']);
    // Chamar a inicialização de novo não duplica folha nem leitor.
    await page.evaluate(() => { window.conn2flowPdfViewerInit(); window.conn2flowPdfViewerInit(); });
    expect(await contar()).toEqual([2, 1, 1, 1]);
    expect(await page.locator('.conn2flow-pdfjs-toolbar').count()).toBe(1);
});

test('a marcação do leitor não ganha atributo, classe nem estilo em linha por causa do tema', async ({ page }) => {
    const fotografia = async (tema) => { await page.unrouteAll(); await abrir(page, { tema }); return page.evaluate(() => document.querySelector('.conn2flow-pdfjs').outerHTML.replace(/<canvas[^>]*>/g, '<canvas>')); };
    const desligado = await fotografia(null);
    for (const tema of COM_TEMA) expect(await fotografia(tema), tema).toBe(desligado);
    expect(desligado).toContain('data-c2f-pdfjs-ready="1"');
    expect(desligado).not.toMatch(/data-c2f-(pdfjs-moldura|appearance)/);
});
