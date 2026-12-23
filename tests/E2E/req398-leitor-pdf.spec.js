/**
 * REQ-398: leitor de PDF sem `color-mix`, contraste, nomes acessíveis, documento intocado e PDF.js local.
 * Tudo é fixture (ver req398-leitor-pdf.fixture.js): nenhuma tela do Core monta o leitor no painel.
 *
 *   npx playwright test tests/E2E/req398-leitor-pdf.spec.js --reporter=line
 *   C2F_PDF_CAPTURAS=<pasta> grava imagens e a tabela de cores; C2F_PDFJS_DIRS liga os testes do motor real.
 */
import { expect, test } from '@playwright/test';
import crypto from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';
import { COM_TEMA, DO_CORE } from './apoio/temas.js';
import { abrir, BASE, diferentes, efetivas, hex, medirQuadros, PDF, pdfjsLocais, pixel, quadros, razao, REFERENCIA, SEM_ROLAGEM } from './req398-leitor-pdf.fixture.js';

const capturas = process.env.C2F_PDF_CAPTURAS;
const sha = (d) => crypto.createHash('sha256').update(d).digest('hex');
const perto = (a, b, folga, msg) => a.forEach((v, i) => expect(Math.abs(v - b[i]), `${msg}: ${a} x ${b}`).toBeLessThanOrEqual(folga));
const PROXIMO = '.c2f-pdfjs-next';
const ANTERIOR = '.c2f-pdfjs-prev';

test.use({ trace: 'off', contextOptions: { reducedMotion: 'reduce' }, viewport: { width: 1440, height: 900 } });
test.describe.configure({ timeout: 90_000 });

for (const tema of [...COM_TEMA, 'ficticio:escuro']) for (const semColorMix of [false, true]) {
    test(`cores efetivas e contraste, ${tema}, ${semColorMix ? 'sem' : 'com'} color-mix`, async ({ page }) => {
        await abrir(page, { tema, semColorMix });
        const linhas = [];
        const medir = async (estado, seletor) => {
            const m = await efetivas(page, seletor);
            const caixa = await page.locator(seletor).boundingBox();
            perto(await pixel(page, caixa.x + 4, caixa.y + caixa.height / 2), m.fundo, 3, `${estado}: fundo calculado x desenhado`);
            expect(m.alfaFundo, `${estado}: o fundo não é transparente`).toBeGreaterThan(estado === 'desabilitado com ponteiro' && semColorMix ? -1 : 0.1);
            expect(razao(m.texto, m.fundo), `${estado}: texto/ícone`).toBeGreaterThanOrEqual(4.5);
            expect(razao(m.contorno, m.barra), `${estado}: contorno`).toBeGreaterThanOrEqual(3);
            linhas.push(`${tema} ${semColorMix ? 'sem' : 'com'}-color-mix ${estado}: barra ${hex(m.barra)}, fundo ${hex(m.fundo)}, texto ${hex(m.texto)} (${razao(m.texto, m.fundo).toFixed(2)}), contorno ${hex(m.contorno)} (${razao(m.contorno, m.barra).toFixed(2)})${m.foco ? `, foco ${hex(m.foco)} (${razao(m.foco, m.barra).toFixed(2)})` : ''}`);
            return m;
        };
        await medir('repouso', PROXIMO);
        await medir('desabilitado', ANTERIOR);
        await page.locator(ANTERIOR).hover({ force: true });
        await medir('desabilitado com ponteiro', ANTERIOR);
        await page.locator(PROXIMO).hover();
        await medir('hover', PROXIMO);
        await page.mouse.move(0, 0);
        await page.locator('#antes').focus();
        await page.keyboard.press('Tab');
        await expect(page.locator(PROXIMO)).toBeFocused();
        const f = await medir('foco', PROXIMO);
        expect(f.foco, 'há contorno de foco').not.toBeNull();
        expect(razao(f.foco, f.barra), 'foco visível').toBeGreaterThanOrEqual(3);
        const caixa = await page.locator(PROXIMO).boundingBox();
        perto(await pixel(page, caixa.x - 3, caixa.y + caixa.height / 2), f.foco, 40, 'o contorno de foco é desenhado');
        if (capturas) {
            fs.appendFileSync(path.join(capturas, 'cores.txt'), `${linhas.join('\n')}\n`);
            await page.locator('.conn2flow-pdfjs-toolbar').screenshot({ path: path.join(capturas, `barra-${tema.replace(':', '-')}-${semColorMix ? 'sem' : 'com'}-mix.png`) });
        }
    });
}

/** O véu como o `global.js` o usa: token com a reserva da cor de sempre, sobre fundo branco. */
const VEU = '<div id="veu-fundo" style="position:fixed;left:0;bottom:0;width:40px;height:40px;background:#fff"><div id="veu" style="width:100%;height:100%;background:var(--c2fc-pg-t-sobreposicao,rgba(15,23,42,.6))"></div></div>';
const veu = async (page) => {
    const caixa = await page.locator('#veu').boundingBox();
    return { declarado: await page.locator('#veu').evaluate((el) => getComputedStyle(el).backgroundColor), token: await page.evaluate(() => getComputedStyle(document.documentElement).getPropertyValue('--c2fc-pg-t-sobreposicao').trim()), efetivo: await pixel(page, caixa.x + 20, caixa.y + 20) };
};

for (const tema of [null, 'original', ...COM_TEMA, 'ficticio:escuro']) {
    test(`véu (${tema ?? 'desligado'}): valor da base com color-mix e visível sem color-mix`, async ({ page }) => {
        await abrir(page, { tema, extra: VEU, antes: true });
        const base = await veu(page);
        await abrir(page, { tema, extra: VEU });
        const agora = await veu(page);
        expect(agora, 'nenhum valor calculado muda no navegador atual').toEqual(base);
        await abrir(page, { tema, extra: VEU, semColorMix: true });
        const antigo = await veu(page);
        perto(antigo.efetivo, [111, 116, 127], 2, 'sem color-mix vale a reserva, 60% de #0f172a sobre branco');
        if (tema && tema !== 'original') {
            await abrir(page, { tema, extra: VEU, semColorMix: true, antes: true });
            expect((await veu(page)).efetivo, 'o defeito da base: véu transparente').toEqual([255, 255, 255]);
        }
        if (capturas) fs.appendFileSync(path.join(capturas, 'cores.txt'), `veu ${tema ?? 'desligado'}: com color-mix ${hex(agora.efetivo)} (${agora.declarado}), sem color-mix ${hex(antigo.efetivo)}\n`);
    });
}

const NOMES = { 'pt-br': ['Controles do leitor de PDF', 'Página anterior', 'Próxima página', 'Diminuir zoom', 'Aumentar zoom', 'Página 2 / 3'], en: ['PDF viewer controls', 'Previous page', 'Next page', 'Zoom out', 'Zoom in', 'Page 2 / 3'] };
for (const [idioma, area] of [['pt-br', 'admin'], ['en', 'admin'], ['pt-br', 'sem'], ['en', 'sem'], [null, 'sem']]) {
    test(`nomes e estado da página (${idioma ?? 'página sem idioma'}, ${area === 'sem' ? 'público' : 'painel'})`, async ({ page }) => {
        const erros = [];
        page.on('pageerror', (e) => erros.push(e.message));
        const [grupo, anterior, proxima, menos, mais, pagina2] = NOMES[idioma ?? 'pt-br'];
        await abrir(page, { idioma, area, controles: area !== 'sem' });
        const barra = page.getByRole('group', { name: grupo });
        await expect(barra).toBeVisible();
        for (const nome of [anterior, proxima, menos, mais]) await expect(barra.getByRole('button', { name: nome, exact: true })).toHaveCount(1);
        const estado = barra.getByRole('status');
        await expect(estado).toHaveCount(1);
        await page.evaluate(() => { window.__mudancas = 0; new MutationObserver((l) => { window.__mudancas += l.length; }).observe(document.querySelector('[role="status"]'), { childList: true, characterData: true, subtree: true }); });
        await barra.getByRole('button', { name: mais, exact: true }).click();
        expect(await page.evaluate(() => window.__mudancas), 'zoom não repete o anúncio').toBe(0);
        await barra.getByRole('button', { name: proxima, exact: true }).click();
        await expect(estado).toHaveText(pagina2);
        expect(await page.evaluate(() => window.__mudancas)).toBeGreaterThan(0);
        expect(erros).toEqual([]);
    });
}

const INTOCADOS = [
    ['site público sem controles.css', { area: 'sem', tema: 'classic', controles: false }],
    ['fora de área, Clássico', { area: 'sem', tema: 'classic' }],
    ['área "nao", Clássico', { area: 'nao', tema: 'classic' }],
    ['trecho "nao" na área, Clássico', { area: 'aninhada', tema: 'classic' }],
    ['painel desligado', {}],
    ['painel Original', { tema: 'original' }],
];
for (const [nome, opcoes] of INTOCADOS) for (const [largura, altura] of [[1440, 900], [393, 852]]) {
    test(`aparência igual à do CSS da base, tela e impressão: ${nome}, ${largura}`, async ({ page }) => {
        await page.setViewportSize({ width: largura, height: altura });
        const fotos = async (antes) => {
            await abrir(page, { ...opcoes, antes });
            const leitor = page.locator('.conn2flow-pdfjs'), saida = { quadros: await quadros(page) };
            const foto = async (nome) => { saida[nome] = await leitor.screenshot(); };
            await foto('repouso');
            await page.locator(PROXIMO).hover();
            await foto('hover');
            await page.mouse.move(0, 0);
            await page.locator('#antes').focus();
            await page.keyboard.press('Tab');
            await foto('foco');
            await page.locator('#antes').focus();
            await page.emulateMedia({ media: 'print' });
            await foto('impressao');
            await page.emulateMedia({ media: 'screen' });
            return saida;
        };
        const base = await fotos(true);
        const agora = await fotos(false);
        expect(agora.quadros).toEqual(base.quadros);
        for (const estado of ['repouso', 'hover', 'foco', 'impressao']) expect(await diferentes(page, base[estado], agora[estado]), estado).toBe(0);
    });
}

// O documento contra o leitor anterior: tamanho do quadro e cores chapadas, sem hash, serrilhado ou barra de rolagem.
for (const [largura, altura] of [[1440, 900], [393, 852]]) test(`quadros do dublê com o tamanho e as cores da referência da base, ${largura}`, async ({ page }) => {
    await page.setViewportSize({ width: largura, height: altura });
    for (const opcoes of [{}, ...DO_CORE.map((tema) => ({ tema })), { tema: 'ficticio:escuro' }, { area: 'sem', controles: false }]) {
        await abrir(page, { ...opcoes, scroll: 'vertical', extra: SEM_ROLAGEM });
        expect(await medirQuadros(page), JSON.stringify(opcoes)).toEqual(REFERENCIA.telas[largura]);
    }
});

test('o tema não muda o documento: mesmos quadros entre temas e mesmos bytes, na tela e na impressão', async ({ page }) => {
    await abrir(page, { scroll: 'vertical' });
    const base = await quadros(page);
    expect(new Set(base.map((q) => q[2])).size).toBe(3);
    for (const tema of [null, 'original', ...COM_TEMA, 'ficticio:escuro']) {
        const pedidos = await abrir(page, { tema, scroll: 'vertical' });
        expect(await quadros(page), `${tema}`).toEqual(base);
        await page.emulateMedia({ media: 'print' });
        expect(await quadros(page), `${tema}: impressão`).toEqual(base);
        await page.emulateMedia({ media: 'screen' });
        expect(pedidos.filter((p) => !['GET /', 'GET /controles.css', 'GET /pdf-viewer.js', 'GET /doc.pdf'].includes(p))).toEqual([]);
        const bytes = await page.evaluate(async () => [...new Uint8Array(await (await fetch('/doc.pdf')).arrayBuffer())]);
        expect(sha(Buffer.from(bytes))).toBe(sha(PDF));
    }
});

for (const tema of ['classic', 'ficticio:escuro']) for (const idioma of ['pt-br', 'en']) for (const [largura, altura] of [[1440, 900], [393, 852]]) {
    test(`teclado e medidas (${tema}, ${idioma}, ${largura})`, async ({ page }) => {
        await page.setViewportSize({ width: largura, height: altura });
        await abrir(page, { tema, idioma });
        const P = idioma === 'en' ? 'Page' : 'Página';
        const status = page.getByRole('status');
        await page.locator('#antes').focus();
        const paginas = page.getByRole('group', { name: idioma === 'en' ? 'PDF pages' : 'Páginas do PDF' });
        const rola = await paginas.evaluate((el) => el.scrollHeight > el.clientHeight || el.scrollWidth > el.clientWidth);
        // Na página 1 o anterior está desabilitado e fora da ordem; a área das páginas só entra quando rola.
        for (const alvo of [PROXIMO, '.c2f-pdfjs-zoom-out', '.c2f-pdfjs-zoom-in', ...(rola ? ['.conn2flow-pdfjs-pages'] : []), '#depois']) {
            await page.keyboard.press('Tab');
            await expect(page.locator(alvo)).toBeFocused();
            if (alvo === '.conn2flow-pdfjs-pages') {
                const m = await paginas.evaluate((el) => { const s = getComputedStyle(el); return { contorno: s.outlineColor.match(/\d+/g).slice(0, 3).map(Number), fundo: s.backgroundColor.match(/\d+/g).slice(0, 3).map(Number), recuo: s.outlineOffset }; });
                expect(razao(m.contorno, m.fundo), 'foco da área das páginas').toBeGreaterThanOrEqual(3);
                expect(m.recuo, 'o contorno fica dentro, não é cortado').toBe('-2px');
            }
        }
        await page.locator(PROXIMO).focus();
        await page.keyboard.press('Enter');
        await expect(status).toHaveText(`${P} 2 / 3`);
        await page.keyboard.press('Shift+Tab');
        await expect(page.locator(ANTERIOR)).toBeFocused();
        await page.keyboard.press('Space');
        await expect(status).toHaveText(`${P} 1 / 3`);
        const larguraQuadro = () => page.evaluate(() => document.querySelector('.conn2flow-pdfjs canvas')?.width ?? 0);
        const antes = await larguraQuadro();
        await page.locator('.c2f-pdfjs-zoom-in').focus();
        await page.keyboard.press('Enter');
        await expect.poll(larguraQuadro).toBeGreaterThan(antes);
        await page.locator('.c2f-pdfjs-zoom-out').focus();
        await page.keyboard.press('Space');
        await expect.poll(larguraQuadro).toBe(antes);
        expect(await page.evaluate(() => [document.documentElement.scrollWidth <= innerWidth, (() => { const h = document.querySelector('.conn2flow-pdfjs-toolbar'); return h.scrollWidth <= h.clientWidth; })()])).toEqual([true, true]);
        if (capturas) await page.screenshot({ path: path.join(capturas, `leitor-${tema.replace(':', '-')}-${idioma}-${largura}.png`) });
    });
}

/**
 * O leitor não avisa quando termina de desenhar: o fim é o do próprio PDF.js, a promessa de cada `page.render()`. Aqui só se
 * observa. Contar pixels não basta (o quadro passa de 1000 no meio do desenho).
 */
const marcarFimDoDesenho = () => {
    let lib;
    const prontos = window.__desenhados = new WeakSet();
    const pagina = (p) => ({ getViewport: (o) => p.getViewport(o), render: (o) => { const t = p.render(o); t.promise.then(() => prontos.add(o.canvasContext.canvas), () => {}); return t; } });
    const documento = (d) => ({ numPages: d.numPages, getPage: (n) => d.getPage(n).then(pagina) });
    Object.defineProperty(window, 'pdfjsLib', { configurable: true, get: () => lib, set: (real) => { lib = { GlobalWorkerOptions: real.GlobalWorkerOptions, getDocument: (src) => ({ promise: real.getDocument(src).promise.then(documento) }) }; } });
};

/** Sem `C2F_PDFJS_DIRS` fica um item vazio, para os testes do motor real aparecerem como pulados. */
const MOTORES = pdfjsLocais();
const SEM_MOTOR = 'PDF.js real: defina C2F_PDFJS_DIRS';

for (const motor of MOTORES.length ? MOTORES : [null]) {
    const versao = motor?.versao ?? 'ausente';
    test(`PDF.js real ${versao}: desenha, navega e não muda com tema nem no público`, async ({ page }) => {
        test.skip(!motor, SEM_MOTOR);
        const erros = [];
        page.on('pageerror', (e) => erros.push(e.message));
        const pintados = () => page.evaluate(() => [...document.querySelectorAll('.conn2flow-pdfjs canvas')].map((c) => { const d = c.getContext('2d').getImageData(0, 0, c.width, c.height).data; let n = 0; for (let i = 0; i < d.length; i += 4) if (d[i] < 250 || d[i + 1] < 250 || d[i + 2] < 250) n++; return n; }));
        await page.addInitScript(marcarFimDoDesenho);
        const desenhados = () => page.evaluate(() => [...document.querySelectorAll('.conn2flow-pdfjs canvas')].every((c) => window.__desenhados.has(c)));
        const pronto = () => expect.poll(async () => { const p = await pintados(); return p.length === 3 && p.every((n) => n > 1000) && await desenhados(); }).toBe(true);
        // Referência desta execução: o leitor atual sem tema. A comparação é entre temas, não contra o leitor anterior.
        await abrir(page, { motor, scroll: 'vertical' });
        await pronto();
        const base = await quadros(page);
        expect(new Set(base.map((q) => q[2])).size).toBe(3);
        for (const opcoes of [{}, { tema: 'original' }, ...COM_TEMA.map((tema) => ({ tema })), { tema: 'ficticio:escuro' }, { tema: 'classic', semColorMix: true }, { area: 'sem', tema: 'classic', controles: false }]) {
            const pedidos = await abrir(page, { ...opcoes, motor, scroll: 'vertical' });
            await pronto();
            expect(await quadros(page), JSON.stringify(opcoes)).toEqual(base);
            await page.emulateMedia({ media: 'print' });
            expect(await quadros(page), 'impressão').toEqual(base);
            await page.emulateMedia({ media: 'screen' });
            expect(pedidos.filter((p) => p.startsWith('BLOQUEADO'))).toEqual([]);
        }
        // Página a página pelo teclado, com o motor real.
        await abrir(page, { motor, tema: 'classic' });
        await page.getByRole('button', { name: 'Próxima página' }).focus();
        await page.keyboard.press('Enter');
        await expect(page.getByRole('status')).toHaveText('Página 2 / 3');
        await expect.poll(async () => (await pintados())[0] ?? 0).toBeGreaterThan(1000);
        if (capturas) await page.screenshot({ path: path.join(capturas, `pdfjs-real-${versao}.png`) });
        expect(erros).toEqual([]);
    });

    test(`PDF.js real ${versao}: PDF inválido mostra o link e ele entrega os bytes servidos`, async ({ page }) => {
        test.skip(!motor, SEM_MOTOR);
        const ruim = Buffer.from('%PDF-1.4\nisto nao e um documento');
        await abrir(page, { motor, tema: 'classic', pdf: ruim });
        const link = page.getByRole('link', { name: 'Abrir o arquivo' });
        await expect(link).toBeVisible();
        const bytes = await page.evaluate(async (u) => [...new Uint8Array(await (await fetch(u)).arrayBuffer())], new URL(await link.getAttribute('href'), BASE).href);
        expect(sha(Buffer.from(bytes))).toBe(sha(ruim));
    });
}

// N1: o hover com tema ativo não depende da mistura de cor; o contorno interno engrossa e o foco continua por fora.
for (const semColorMix of [false, true]) test(`hover visível sem depender do fundo, barra clara, ${semColorMix ? 'sem' : 'com'} color-mix`, async ({ page }) => {
    await abrir(page, { tema: 'ficticio:escuro', semColorMix });
    const botao = page.locator(PROXIMO);
    const caixa = await botao.boundingBox();
    // Segundo pixel para dentro da borda esquerda: fundo em repouso, contorno no hover. A borda desenhada é o `x` da caixa
    // arredondado (o Chromium ajusta a caixa ao pixel); o `x` é fracionário e muda com a fonte do sistema.
    const amostra = () => pixel(page, Math.round(caixa.x) + 1, caixa.y + caixa.height / 2);
    const repouso = await amostra();
    await botao.hover();
    const hover = await amostra();
    expect(razao(hover, repouso), `${repouso} -> ${hover}`).toBeGreaterThanOrEqual(3);
    expect(await botao.evaluate((el) => getComputedStyle(el).outlineStyle), 'hover não desenha o anel do foco').toBe('none');
    await page.mouse.move(0, 0);
    await page.locator('#antes').focus();
    await page.keyboard.press('Tab');
    await expect(botao).toBeFocused();
    expect(await botao.evaluate((el) => [getComputedStyle(el).outlineStyle, getComputedStyle(el).boxShadow.includes('2px')])).toEqual(['solid', false]);
});

// N2: o botão que fica desabilitado sob o foco não deixa o foco cair no body.
for (const [nome, opcoes] of [['painel', { tema: 'classic' }], ['público', { area: 'sem', controles: false }]]) test(`foco na primeira e na última página (${nome})`, async ({ page }) => {
    await abrir(page, opcoes);
    await page.locator(PROXIMO).focus();
    await page.keyboard.press('Enter');
    await page.keyboard.press('Enter');
    await expect(page.getByRole('status')).toHaveText('Página 3 / 3');
    await expect(page.locator(ANTERIOR)).toBeFocused();
    await page.keyboard.press('Space');
    await page.keyboard.press('Space');
    await expect(page.getByRole('status')).toHaveText('Página 1 / 3');
    await expect(page.locator(PROXIMO)).toBeFocused();
});

// N4: nas cores forçadas os botões têm borda real; fora delas nada muda.
for (const [nome, opcoes] of [['painel', { tema: 'classic' }], ['público', { area: 'sem', controles: false }]]) test(`cores forçadas: borda nos botões (${nome})`, async ({ page }) => {
    await abrir(page, opcoes);
    const bordas = () => page.locator('.conn2flow-pdfjs-toolbar button').evaluateAll((l) => l.map((el) => `${getComputedStyle(el).borderTopWidth} ${getComputedStyle(el).borderTopStyle}`));
    expect(await bordas()).toEqual(Array(4).fill('0px none'));
    await page.emulateMedia({ forcedColors: 'active' });
    expect(await bordas()).toEqual(Array(4).fill('1px solid'));
    if (capturas) await page.locator('.conn2flow-pdfjs-toolbar').screenshot({ path: path.join(capturas, `barra-cores-forcadas-${nome}.png`) });
});
