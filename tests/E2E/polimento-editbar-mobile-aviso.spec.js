/**
 * Polimento da Editbar, sem Lab nem Gestor: página estática com o dashboard.toolbar.js real e os tons escuros reais da barra.
 * O ✕ de "Código da página" cabe e é clicável no celular; o aviso "Salvando página…" segue o tema.
 *
 *   npx playwright test tests/E2E/polimento-editbar-mobile-aviso.spec.js --reporter=line
 *   C2F_POL_TOOLBAR=<cópia de dashboard.toolbar.js> troca o script, para provar que o teste falha com o anterior.
 */
import { expect, test } from '@playwright/test';
import { readFileSync } from 'node:fs';

const SCRIPT = readFileSync(process.env.C2F_POL_TOOLBAR || 'gestor/modulos/dashboard/dashboard.toolbar.js', 'utf8');
const ESCURO = readFileSync('gestor/modulos/dashboard/resources/pt-br/pages/dashboard-site-toolbar/dashboard-site-toolbar.html', 'utf8')
    .match(/#c2f-toolbar-root\[data-c2f-tb-esquema="dark"\] \{[^}]*\}/)[0];
const BASE = 'http://editbar.local';

async function abrir(page, { escuro, idioma = 'pt-br' }) {
    await page.route(`${BASE}/**`, (r) => r.fulfill({
        contentType: 'text/html; charset=utf-8',
        body: r.request().url().endsWith('/barra')
            ? `<style>${ESCURO}</style><div id="c2f-toolbar-root"${escuro ? ' data-c2f-tb-esquema="dark"' : ''}></div>`
            // Página do autor com uma cor própria em `span`, como qualquer site pode ter.
            : '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
              + '<style>span { color: #111; }</style><iframe id="c2f-site-toolbar" src="/barra"></iframe>',
    }));
    await page.goto(`${BASE}/`);
    const fim = SCRIPT.lastIndexOf('})();');
    await page.addScriptTag({ content: `${SCRIPT.slice(0, fim)}
        window.__codigo = function () { c2fEditor = { getCleanHtml: function () { return ''; } }; openCodePanel(); };
        window.__salvando = showSaveLoader;
        ${SCRIPT.slice(fim)}` });
    await page.evaluate((language) => { window.gestor = { language }; }, idioma);
}

const medirPainel = (page) => page.evaluate(() => {
    const r = (s) => { const q = document.querySelector(s).getBoundingClientRect(); return { x: q.left, y: q.top, dir: q.right, base: q.bottom, larg: q.width, alt: q.height }; };
    const fechar = r('[data-code-action="close"]');
    const alvo = document.elementFromPoint(fechar.x + fechar.larg / 2, fechar.y + fechar.alt / 2);
    return {
        fechar, caixa: r('.c2f-code-box'), cabeca: r('.c2f-code-head'),
        abas: [...document.querySelectorAll('[data-code-tab]')].map((el) => r(`[data-code-tab="${el.dataset.codeTab}"]`)),
        alvoEhFechar: !!alvo && !!alvo.closest('[data-code-action="close"]'),
    };
});

for (const largura of [320, 360, 393, 600]) for (const idioma of ['pt-br', 'en']) test(`✕ dentro da tela e clicável em ${largura} px, ${idioma}`, async ({ page }) => {
    await page.setViewportSize({ width: largura, height: 852 });
    await abrir(page, { escuro: false, idioma });
    await page.evaluate(() => window.__codigo());
    // Com a aba HTML aberta aparece também "Aplicar ao conteúdo": é o cabeçalho mais cheio.
    await expect(page.locator('[data-code-action="apply-html"]')).toBeVisible();
    const m = await medirPainel(page);
    console.log(`MEDIDA ${largura} ${idioma} ✕ ${JSON.stringify(m.fechar)} caixa ${m.caixa.x}..${m.caixa.dir}`);
    for (const q of [m.caixa, m.fechar, ...m.abas]) {
        expect(q.x).toBeGreaterThanOrEqual(0);
        expect(q.dir).toBeLessThanOrEqual(largura);
    }
    expect(m.fechar.dir).toBeLessThanOrEqual(m.caixa.dir);
    expect(m.fechar.y).toBeGreaterThanOrEqual(m.caixa.y);
    expect(m.alvoEhFechar).toBe(true);
    await page.mouse.click(m.fechar.x + m.fechar.larg / 2, m.fechar.y + m.fechar.alt / 2);
    await expect(page.locator('#c2f-code-panel')).toBeHidden();
});

test('desktop: cabeçalho continua em uma linha, com o ✕ no fim dela', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 850 });
    await abrir(page, { escuro: false });
    await page.evaluate(() => window.__codigo());
    const m = await medirPainel(page);
    console.log(`MEDIDA 1440 cabeça ${m.cabeca.alt} caixa ${m.caixa.larg} ✕ ${JSON.stringify(m.fechar)}`);
    const meio = (q) => q.y + q.alt / 2;
    expect(m.caixa.larg).toBe(900);
    expect(m.cabeca.alt).toBeLessThan(60);
    for (const aba of m.abas) expect(Math.abs(meio(aba) - meio(m.fechar))).toBeLessThanOrEqual(2);
    expect(m.cabeca.dir - m.fechar.dir).toBeCloseTo(14, 0);
});

for (const escuro of [false, true]) test(`aviso de salvamento, ${escuro ? 'escuro' : 'claro'}: cores e contraste`, async ({ page }) => {
    await page.setViewportSize({ width: 393, height: 852 });
    await abrir(page, { escuro });
    await page.evaluate(() => window.__salvando());
    const m = await page.locator('#c2f-save-loader').evaluate((ov) => {
        const cartao = ov.firstElementChild, [roda, texto] = cartao.children;
        const rgb = (c) => c.match(/\d+/g).slice(0, 3).map(Number);
        const luz = (c) => { const [r, g, b] = c.map((v) => ((v /= 255) <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4)); return 0.2126 * r + 0.7152 * g + 0.0722 * b; };
        const fundo = getComputedStyle(cartao).backgroundColor, cor = getComputedStyle(texto).color, s = getComputedStyle(roda);
        const [a, b] = [luz(rgb(fundo)), luz(rgb(cor))].sort((x, y) => y - x);
        return { fundo, cor, trilho: s.borderLeftColor, giro: s.borderTopColor, veu: getComputedStyle(ov).backgroundColor, contraste: (a + 0.05) / (b + 0.05), raiz: document.documentElement.getAttribute('style') };
    });
    console.log(`MEDIDA aviso ${escuro ? 'escuro' : 'claro'} ${JSON.stringify(m)}`);
    expect(m.contraste).toBeGreaterThanOrEqual(4.5);
    expect(m.veu).toBe('rgba(15, 23, 42, 0.6)');
    expect(m.raiz).toBeNull();
    if (escuro) {
        expect([m.fundo, m.cor, m.trilho, m.giro]).toEqual(['rgb(21, 30, 48)', 'rgb(226, 232, 240)', 'rgb(49, 64, 91)', 'rgb(125, 211, 252)']);
    } else {
        // Como antes, inclusive a cor de `span` que a página do autor define.
        expect([m.fundo, m.cor, m.trilho, m.giro]).toEqual(['rgb(255, 255, 255)', 'rgb(17, 17, 17)', 'rgb(226, 232, 240)', 'rgb(37, 99, 235)']);
    }
});
