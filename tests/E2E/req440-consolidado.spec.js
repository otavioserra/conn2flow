/**
 * REQ-440: Tailwind consolidado por projeto, com o Tailwind real e estilo computado no navegador. Não usa Lab.
 *
 *   npx playwright test tests/E2E/req440-consolidado.spec.js
 */
import { expect, test } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';

const RAIZ = path.resolve(__dirname, '../..');
const ORIGEM = 'http://req440.test';
const CLI = path.join(RAIZ, 'node_modules/@tailwindcss/cli/dist/index.mjs');
const PRECOMPILADO = (papel, css) => `<style data-tailwind-role="${papel}">${css}</style>`;
const LINK = '<link rel="stylesheet" href="/consolidado.css" data-tailwind-role="project-bundle">';

// O `flex` do layout e o `hidden` da página: a folha da página vem depois e, separada, apaga o menu do desktop.
const LAYOUT = '<nav id="menu" class="hidden lg:flex">menu</nav><aside id="lateral" class="lg:p-4 xl:p-8">lateral</aside>';
const PAGINA = '<div id="oculto" class="hidden">x</div><div id="caixa" class="lg:p-4">caixa</div><p id="outro" class="px-2 lg:p-4">outro</p>';
const EDITADA = '<div id="oculto" class="hidden">x</div><div id="caixa" class="p-7 lg:p-4">caixa</div>'
    + '<p id="outro" class="px-2 lg:p-4 p-7">outro</p><p id="largo" class="lg:p-4 2xl:p-9 p-7">largo</p>';
// `*:p-4` estiliza o filho: a classe nova pode estar nele ou no pai.
const FILHOS = '<div class="*:p-4"><b id="alvo" class="block p-7">x</b></div><div class="*:p-7"><b id="filho" class="lg:p-4">y</b></div>';

let pasta;
const css = {};

test.beforeAll(() => {
    pasta = fs.mkdtempSync(path.join(os.tmpdir(), 'c2f-req440-'));
    const compilar = (nome, html) => {
        fs.writeFileSync(path.join(pasta, `${nome}.html`), html);
        const entrada = path.join(pasta, `${nome}.in.css`), saida = path.join(pasta, `${nome}.out.css`);
        const tailwind = path.join(RAIZ, 'node_modules/tailwindcss/index.css').replaceAll('\\', '/');
        fs.writeFileSync(entrada, `@import "${tailwind}" source(none);\n@source "./${nome}.html";\n`);
        execFileSync(process.execPath, [CLI, '-i', entrada, '-o', saida, '--minify'], { cwd: pasta, stdio: 'pipe' });
        css[nome] = fs.readFileSync(saida, 'utf8');
    };
    compilar('layout', LAYOUT);
    compilar('pagina', PAGINA);
    compilar('consolidado', LAYOUT + PAGINA);
    compilar('so-hidden', '<i class="hidden"></i>');
    compilar('hidden-e-bloco', '<i class="hidden lg:block"></i>');
    compilar('com-filhos', '<div class="*:p-4"><b class="lg:p-4">x</b></div>');
    compilar('filhos-unica', FILHOS + '<div class="*:p-4"><b class="lg:p-4">x</b></div>');
});
test.afterAll(() => { if (pasta) fs.rmSync(pasta, { recursive: true, force: true }); });

/** Serve um documento e os assets reais do Core. `bundle` simula entrega lenta ou de outra origem. */
async function abrir(page, { head = '', body = '', largura = 1280, bundle = {}, folha = 'consolidado' }) {
    await page.setViewportSize({ width: largura, height: 800 });
    await page.route('**/*', async (rota) => {
        const url = new URL(rota.request().url());
        if (url.pathname === '/') return rota.fulfill({ contentType: 'text/html', body: `<!doctype html><html><head>${head}</head><body>${body}</body></html>` });
        if (url.pathname === '/consolidado.css') return rota.fulfill({ contentType: 'text/css', body: css[folha], headers: bundle.headers });
        const arquivo = path.join(RAIZ, 'gestor/assets', url.pathname);
        return fs.existsSync(arquivo) ? rota.fulfill({ path: arquivo }) : rota.fulfill({ status: 404, body: '' });
    });
    await page.goto(`${ORIGEM}/`);
}
const estilo = (page, id, propriedade) => page.evaluate(([i, p]) => getComputedStyle(document.getElementById(i))[p], [id, propriedade]);

const MOTOR = '<script>window.__c2fHtmlEditorNoAutoInit = true;</script><script src="/vendor/jquery/3.7.1/jquery.min.js"></script>'
    + '<script src="/interface/html-editor.js"></script>';
const NAVEGADOR = '<script src="/vendor/tailwindcss-browser/4.3.0/dist/index.global.js"></script>';

/** Captura o delta como o editor faz: reagenda até a compilação ficar pronta. */
async function capturar(page) {
    let resultado;
    await expect.poll(async () => {
        resultado = await page.evaluate(() => window.HtmlEditorCssCapture?.extract(document) ?? { ready: false });
        return resultado.ready;
    }, { timeout: 15_000 }).toBe(true);
    return resultado.css;
}

/** Página servida depois de salvar: bundle, delta e nada mais. */
const publicada = (page, delta, body, largura) => abrir(page, { head: `${LINK}<style data-c2f-css-role="compiled">${delta}</style>`, body, largura });

const CAIXA = { 393: '28px', 1280: '16px', 1600: '16px' };

test('folhas separadas apagam o menu do layout no desktop; a consolidada não', async ({ page }) => {
    const separadas = PRECOMPILADO('layout-precompiled', css.layout) + PRECOMPILADO('page-precompiled', css.pagina);
    await abrir(page, { head: separadas, body: LAYOUT + PAGINA });
    expect(await estilo(page, 'menu', 'display')).toBe('none');

    for (const [largura, display] of [[1280, 'flex'], [393, 'none']]) {
        await abrir(page, { head: LINK, body: LAYOUT + PAGINA, largura });
        expect(await estilo(page, 'menu', 'display')).toBe(display);
        expect(await estilo(page, 'oculto', 'display')).toBe('none');
    }
});

/** Os dois editores: a Editbar lê o `<link>` da página pública; o clássico recebe o bundle como folha no iframe, sem o layout. */
const EDITORES = {
    editbar: () => ({ head: LINK + NAVEGADOR + MOTOR, body: LAYOUT + EDITADA }),
    clássico: () => ({ head: `<style data-c2f-tailwind-role="baseline" data-c2f-baseline-layout="site" data-c2f-baseline-bundle="project">${css.consolidado}</style>${NAVEGADOR}${MOTOR}`, body: EDITADA }),
};

for (const [nome, documento] of Object.entries(EDITORES)) {
    test(`delta do editor ${nome} por cima do bundle mantém a cascata`, async ({ page }) => {
        await abrir(page, documento());
        const delta = await capturar(page);
        expect(delta).toContain('.p-7');
        expect(delta).toContain('.\\32 xl\\:p-9 {');
        // Nada da fundação nem do que não vem depois de uma classe nova é regravado.
        expect(delta).not.toContain('box-sizing');
        expect(delta).not.toContain('.hidden');

        for (const [largura, esperado] of Object.entries(CAIXA)) {
            await publicada(page, delta, LAYOUT + EDITADA, Number(largura));
            expect(await estilo(page, 'caixa', 'paddingTop'), `p-7 lg:p-4 em ${largura}`).toBe(esperado);
            expect(await estilo(page, 'caixa', 'paddingLeft')).toBe(esperado);
            expect(await estilo(page, 'largo', 'paddingTop'), `2xl:p-9 em ${largura}`).toBe(largura === '1600' ? '36px' : esperado);
            // `px-2` vem depois de `p-7` no Tailwind, mas perde para `lg:p-4`.
            expect(await estilo(page, 'outro', 'paddingLeft'), `px-2 em ${largura}`).toBe(largura === '393' ? '8px' : '16px');
            // O layout não tem classe nova: `lg:p-4` regravado para a página não vence o `xl:p-8` dele.
            expect(await estilo(page, 'lateral', 'paddingTop')).toBe(largura === '393' ? '0px' : '32px');
            expect(await estilo(page, 'menu', 'display')).toBe(largura === '393' ? 'none' : 'flex');
        }
    });
}

test('a utility nova gravada sozinha venceria a variante do bundle', async ({ page }) => {
    await publicada(page, '@layer utilities{.p-7{padding:28px}}', LAYOUT + EDITADA, 1280);
    expect(await estilo(page, 'caixa', 'paddingTop')).toBe('28px');
});

test('página sem classe nova não grava utilities', async ({ page }) => {
    await abrir(page, { head: LINK + NAVEGADOR + MOTOR, body: LAYOUT + PAGINA });
    expect(await capturar(page)).not.toContain('@layer utilities');
});

test('bundle cujas regras o navegador não deixa ler é buscado antes da captura', async ({ page }) => {
    const externo = LINK.replace('/consolidado.css', 'http://estatico.test/consolidado.css');
    await abrir(page, { head: externo + NAVEGADOR + MOTOR, body: LAYOUT + EDITADA, bundle: { headers: { 'access-control-allow-origin': '*' } } });
    const delta = await capturar(page);
    expect(delta).not.toContain('box-sizing');
    expect(delta).not.toContain('.hidden');
    expect(delta).toContain('.p-7');
});

// Tudo que o build não provou estar no bundle é servido à parte. A página nunca pode ficar pior do que no modo legado.
const PRECEDENCIA = {
    'layout não coberto': ['so-hidden layout-precompiled não', 'hidden-e-bloco page-precompiled sim'],
    'página não coberta e componente coberto depois dela': ['layout layout-precompiled sim', 'so-hidden page-precompiled não', 'hidden-e-bloco resource-precompiled sim'],
    'componente não coberto e delta coberto depois dele': ['layout layout-precompiled sim', 'so-hidden resource-precompiled não', 'hidden-e-bloco compiled sim'],
};
for (const [nome, sequencia] of Object.entries(PRECEDENCIA)) {
    test(`${nome}: a página fica como no legado`, async ({ page }) => {
        const folhas = sequencia.map((item) => { const [folha, papel, coberta] = item.split(' '); return { css: css[folha], papel, coberta: coberta === 'sim' }; });
        const projeto = fs.mkdtempSync(path.join(os.tmpdir(), 'c2f-req440-'));
        let head;
        try {
            head = JSON.parse(execFileSync('php', [path.join(RAIZ, 'tests/Fixtures/req440/head.php'), projeto], { input: JSON.stringify({ bundle: css['hidden-e-bloco'], folhas }), encoding: 'utf8' }));
        } finally {
            fs.rmSync(projeto, { recursive: true, force: true });
        }
        const link = /<link[^>]*project-bundle[^>]*>/;
        expect(link.test(head.legado)).toBe(false);
        expect(link.test(head.consolidado)).toBe(nome !== 'layout não coberto');
        for (const modo of ['legado', 'consolidado']) {
            for (const [largura, display] of [[1280, 'block'], [393, 'none']]) {
                await abrir(page, { head: head[modo].replace(link, `<style>${css['hidden-e-bloco']}</style>`), body: '<i id="alvo" class="hidden lg:block">x</i>', largura });
                expect(await estilo(page, 'alvo', 'display'), `${modo}, ${largura} px`).toBe(display);
            }
        }
    });
}

test('delta com `*:` no pai mantém a ordem, com a classe nova no filho ou no pai', async ({ page }) => {
    await abrir(page, { head: LINK + NAVEGADOR + MOTOR, body: FILHOS, folha: 'com-filhos' });
    const delta = await capturar(page);
    for (const [largura, alvo, filho] of [[1280, '16px', '16px'], [393, '16px', '28px']]) {
        for (const [nome, head, folha] of [['compilação única', LINK, 'filhos-unica'], ['bundle e delta', `${LINK}<style>${delta}</style>`, 'com-filhos']]) {
            await abrir(page, { head, body: FILHOS, largura, folha });
            expect([await estilo(page, 'alvo', 'paddingTop'), await estilo(page, 'filho', 'paddingTop')], `${nome}, ${largura} px`).toEqual([alvo, filho]);
        }
    }
});
