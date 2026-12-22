/**
 * REQ-393: tema do painel nos controles do editor HTML, sem tocar no conteúdo do autor.
 * O editor é o real (tests/Fixtures/req393/tela.php), sem banco, sem servidor e sem o Lab.
 *
 *   npx playwright test tests/E2E/req393-editor-html.spec.js --workers=4
 *   C2F_EDITOR_CAPTURAS=<pasta> grava as imagens. C2F_RAIZ_ANTES=<cópia do repositório> compara o Original com ela.
 *   C2F_RAIZ_AGORA=<cópia> testa outra cópia do Core, para provar que o teste falha sem a proteção.
 *   C2F_EDITOR_MIN=1 usa os .min.js, que são os servidos em produção.
 *   REQ393_GRAVAR=1 regrava tests/Fixtures/req393/serializado.json; só com a cópia de antes: C2F_RAIZ_ANTES, que passa a ser a fonte.
 */
import { expect, test } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { assentar, medir } from '../Fixtures/req388/contraste.js';
import { cobertura, COM_TEMA, CSS_TEMAS, DO_CORE, FICTICIO, papel } from './apoio/temas.js';

/**
 * As duas páginas que o editor abre. Na Tailwind, o iframe roda o Tailwind de navegador do repositório, a janela "Editar elemento" é
 * a do próprio editor (ensureFallbackModal) e o css_compiled entra no salvamento. Na Fomantic, a janela é o <dialog> do componente.
 */
const FRAMEWORKS = ['fomantic-ui', 'tailwindcss'];
let framework;
const prova = (titulo, fn) => { for (const f of FRAMEWORKS) test(`${titulo} [${f}]`, async ({ page }) => { framework = f; await fn({ page }); }); };
const SALVAR = '#html-editor-modal :is(.approve, .c2f-he-modal-save)', CANCELAR = '#html-editor-modal :is(.cancel, .c2f-he-modal-cancel)';

const RAIZ = path.resolve(__dirname, '../..');
const ANTES = process.env.C2F_RAIZ_ANTES, AGORA = process.env.C2F_RAIZ_AGORA || RAIZ;
const capturas = process.env.C2F_EDITOR_CAPTURAS;
const BASE = 'http://editor.invalid';
const GOLDEN = path.join(RAIZ, 'tests/Fixtures/req393/serializado.json');
/** Cada papel com uma cor própria: a cor medida diz de onde veio. */
const PAPEIS = ['superficie', 'superficie-2', 'superficie-3', 'selecao', 'tx-forte', 'tx', 'tx-medio', 'tx-2', 'tx-3', 'tx-4', 'borda-suave', 'borda-base', 'borda-forte', 'borda-hover', 'campo-bg', 'campo-borda', 'foco',
    'acao', 'acao-escuro', 'acao-texto', 'acao-claro', 'acao-suave', 'acao-borda', 'acao-realce', 'acao-foco', 'sobreposicao'];
const PROVA = `html[data-c2f-appearance="prova"] { ${PAPEIS.map((p, i) => `--c2fc-${p}: rgb(${101 + i}, 7, 9);`).join(' ')} }`;
const ESTILO_TEMAS = `${CSS_TEMAS}\n${PROVA}`;
const TIPOS = { '.css': 'text/css', '.js': 'text/javascript', '.png': 'image/png', '.svg': 'image/svg+xml', '.woff2': 'font/woff2' };

test.use({ actionTimeout: 10_000, trace: 'off', contextOptions: { reducedMotion: 'reduce' }, viewport: { width: 1440, height: 900 } });
test.describe.configure({ mode: 'parallel', timeout: 180_000 });

const php = (raiz, ...args) => execFileSync('php', ['-d', 'display_errors=stderr', path.join(RAIZ, 'tests/Fixtures/req393/tela.php'), ...args], { encoding: 'utf8', maxBuffer: 1e8, env: { ...process.env, C2F_RAIZ: raiz } });
// Uma folha só: o lote não cria classe, e comparar as versões com a mesma folha isola o CSS próprio do editor.
let tailwind;
async function abrir(page, { idioma = 'pt-br', alvo = 'publisher', raiz = AGORA, tema = 'original' } = {}) {
    const html = php(raiz, idioma, alvo, framework);
    tailwind ??= php(RAIZ, 'tailwind');
    await page.unrouteAll();
    await page.route('**/*', (rota) => {
        const { pathname, origin } = new URL(rota.request().url());
        if (origin !== BASE) return rota.abort();
        if (pathname === '/') return rota.fulfill({ contentType: 'text/html; charset=utf-8', body: html });
        if (pathname === '/duas') return rota.fulfill({ contentType: 'text/html', body: '<iframe name="a" src="/?a" width="1200" height="800"></iframe><iframe name="b" src="/?b" width="1200" height="800"></iframe>' });
        if (pathname === '/_galeria/tailwind.css') return rota.fulfill({ contentType: 'text/css', body: tailwind });
        let caminho = path.join(raiz, pathname.startsWith('/_galeria/') ? `tests/Fixtures/req388/${pathname.slice(10)}` : `gestor/assets${pathname}`);
        if (process.env.C2F_EDITOR_MIN && /\/html-editor[\w-]*\.js$/.test(pathname)) caminho = caminho.replace(/\.js$/, '.min.js');
        return fs.existsSync(caminho) && fs.statSync(caminho).isFile() ? rota.fulfill({ contentType: TIPOS[path.extname(caminho)] ?? 'application/octet-stream', body: fs.readFileSync(caminho) }) : rota.fulfill({ status: 404 });
    });
    if (page.url().startsWith(BASE)) await page.evaluate(() => document.body.appendChild(document.createElement('iframe')).contentWindow.localStorage.clear()); // opções de exibição da abertura anterior; o localStorage da moldura é fictício
    await page.goto(`${BASE}/`);
    await preparar(page, tema);
}
async function preparar(janela, tema) {
    await expect(janela.locator('html')).toHaveAttribute('data-galeria-pronta', '1');
    await janela.addStyleTag({ content: ESTILO_TEMAS });
    await aplicar(janela, tema);
}
const aplicar = (janela, tema) => janela.evaluate((t) => (t ? document.documentElement.setAttribute('data-c2f-appearance', t) : document.documentElement.removeAttribute('data-c2f-appearance')), tema);

/** Abre o editor visual pelo botão real e devolve o documento do autor. */
async function editar(janela) {
    await janela.locator('.editorHtmlVisual').evaluate((el) => el.dispatchEvent(new MouseEvent('mouseup', { bubbles: true, button: 0 })));
    await expect(janela.locator('dialog.previsualizar')).toHaveAttribute('open', '');
    const quadro = await (await janela.locator('#iframe-preview').elementHandle()).contentFrame();
    await quadro.waitForFunction(() => window.htmlEditor && document.querySelector('.conn2flow-embed-wrapper'));
    await expect(janela.locator('#iframe-preview ~ .ui.dimmer')).not.toHaveClass(/\bactive\b/);
    return quadro;
}
// Clicar no elemento já selecionado o desmarca; daí a conferência.
const selecionar = async (quadro, seletor) => { if (!await quadro.evaluate((s) => htmlEditor.selectedElement === document.querySelector(s), seletor)) await quadro.locator(seletor).click(); await expect(quadro.locator('#html-editor-floating-toolbar')).toBeVisible(); };
const painelCss = (quadro) => quadro.evaluate(() => htmlEditor.setViewOption('cssSidebar', true));
const limpo = (quadro) => quadro.evaluate(() => window.htmlEditorGetCleanHtml());
const cor = (alvo, prop = 'background-color') => alvo.evaluate((el, p) => getComputedStyle(el).getPropertyValue(p), prop);

/** Tudo o que o editor põe no documento do autor. */
const DO_EDITOR = '[id^="html-editor-"]:not(style, datalist), .he-wrap-menu, #c2f-he-element-navbar, #c2f-he-css-sidebar, #c2f-he-embed-modal, #c2f-he-imagepick-overlay';
/** Contraste só dos controles: o conteúdo do autor fica invisível durante a medida, sem mudar de lugar. */
async function contrasteDoEditor(quadro) {
    await assentar(quadro);
    const folha = await quadro.addStyleTag({ content: `body > *:not(${DO_EDITOR}) { visibility: hidden !important; } ${DO_EDITOR} { visibility: visible; }` });
    const medida = await quadro.evaluate(medir);
    await folha.evaluate((el) => el.remove());
    return { ...medida, falhas: [...new Set(medida.falhas)] };
}
const contrasteDoPainel = async (janela) => { await assentar(janela); const m = await janela.evaluate(medir); return { ...m, falhas: [...new Set(m.falhas)] }; };

/** Estados do editor visual, cada um com a ação que o abre a partir do documento recém-aberto. */
const ESTADOS = {
    selecao: async (q) => { await selecionar(q, '#titulo'); await q.locator('#texto').hover(); },
    secoes: async (q) => { await painelCss(q); await selecionar(q, '#titulo'); await q.evaluate(() => document.querySelectorAll('.he-helper-section, .he-helper-section-body').forEach((el) => el.classList.add('active'))); await q.locator('.he-class-input').fill('bg-'); },
    embrulhar: async (q) => { await selecionar(q, '#titulo'); await q.locator('.he-tb-wrap').click(); },
    paineis: async (q) => { await q.evaluate(() => { htmlEditor.setViewOption('cssSidebar', true); htmlEditor.setViewOption('elementNavbar', true); }); },
    paineisComSelecao: async (q) => { await q.evaluate(() => { htmlEditor.setViewOption('cssSidebar', true); htmlEditor.setViewOption('elementNavbar', true); }); await q.evaluate(() => htmlEditor.selectElement(document.getElementById('titulo'))); },
    texto: async (q) => { await selecionar(q, '#titulo'); await q.locator('.he-tb-edit').click(); await expect(q.locator('#element-text')).toBeVisible(); },
    imagem: async (q) => { await selecionar(q, '#imagem'); await q.locator('.he-tb-edit').click(); await expect(q.locator('#element-src')).toBeVisible(); },
    embed: async (q) => { await q.locator('.conn2flow-embed-wrapper').dblclick(); await expect(q.locator('#c2f-he-embed-modal')).toBeVisible(); await q.evaluate(() => { document.querySelectorAll('.c2f-he-embed-pane, #c2f-he-embed-engine-warning, #c2f-he-embed-pdfjs-options').forEach((el) => { el.style.display = 'block'; }); htmlEditor.addEmbedParamRow('a', ''); }); },
};
const reabrir = async (page, opcoes) => { await abrir(page, opcoes); return editar(page); };

/** Mesma sequência de edição em qualquer versão e tema; `entre` roda no meio de cada passo. */
async function roteiro(page, quadro, entre = async () => {}) {
    const passos = [await limpo(quadro)];
    const passo = async (acao) => { await acao(); await entre(); passos.push(await limpo(quadro)); };
    await passo(() => selecionar(quadro, '#titulo'));
    await passo(async () => { await painelCss(quadro); await quadro.locator('.he-class-input').fill('uppercase'); await quadro.locator('.he-class-input').press('Enter'); });
    await passo(() => quadro.locator('.he-tb-dup').click());
    await passo(() => quadro.evaluate(() => htmlEditor.undo()));
    await passo(() => quadro.evaluate(() => htmlEditor.redo()));
    await passo(async () => { await selecionar(quadro, '#texto'); await quadro.locator('.he-tb-edit').click(); await entre(); await quadro.locator('#element-text').fill('Texto novo'); await quadro.locator(SALVAR).click(); });
    await passo(async () => { await quadro.locator('.conn2flow-embed-wrapper').dblclick(); await entre(); await quadro.locator('.c2f-he-embed-apply').click(); });
    await passo(() => quadro.evaluate(() => { htmlEditor.setViewOption('cssSidebar', true); htmlEditor.setViewOption('elementNavbar', true); }));
    return passos;
}
/** Volta ao formulário e lê os campos como o navegador os enviaria. */
async function voltar(page, classe = '') {
    await page.locator('.previsualizarVoltar').click();
    await expect(page.locator('dialog.previsualizar')).not.toHaveAttribute('open', '');
    const compilado = () => page.evaluate(() => document.querySelector('textarea.codemirror-css-compiled').nextElementSibling.CodeMirror.getValue());
    if (framework === 'tailwindcss') { // a prévia recompila depois de voltar
        await expect.poll(compilado).toContain(classe);
        await expect(async () => { const v = await compilado(); await page.waitForTimeout(250); expect(await compilado()).toBe(v); }).toPass();
    }
    return page.evaluate(() => { document.querySelectorAll('.CodeMirror').forEach((el) => el.CodeMirror.save()); return Object.fromEntries(['html', 'css', 'css_compiled', 'html_extra_head'].map((n) => [n, document.querySelector(`textarea[name="${n}"]`).value])); });
}

/**
 * Serializar, abrir oito estados e trocar de largura por tema custa caro. O Clássico e o fictício fazem a matriz inteira. Os outros temas
 * do Core entram em todos os testes e, nos de contraste, em todos os estados, com a página Tailwind em pt-br e a Fomantic em en.
 */
const COMPLETOS = ['classic', FICTICIO];
const temasDe = (idioma) => COM_TEMA.filter((t) => COMPLETOS.includes(t) || (framework === 'tailwindcss') === (idioma === 'pt-br'));

/** O CSS que o editor aberto captura do Tailwind de navegador, com os próprios controles no documento. */
const capturado = async (quadro) => {
    if (framework !== 'tailwindcss') return '';
    const ler = () => quadro.evaluate(() => HtmlEditorCssCapture.extract(document).css);
    await expect.poll(ler).toContain('uppercase');
    return ler();
};
const percorrer = async (page, quadro, entre) => ({ passos: await roteiro(page, quadro, entre), capturado: await capturado(quadro), campos: await voltar(page, 'uppercase') });

if (process.env.REQ393_GRAVAR && ANTES) test('grava a serialização da versão de antes', async ({ page }) => {
    const saida = {};
    for (framework of FRAMEWORKS) saida[framework] = await percorrer(page, await reabrir(page, { raiz: ANTES }));
    fs.writeFileSync(GOLDEN, JSON.stringify(saida, null, 1) + '\n');
});

prova('serialização igual byte a byte à de antes, em qualquer tema e trocando de tema no meio da edição', async ({ page }) => {
    const esperado = JSON.parse(fs.readFileSync(GOLDEN, 'utf8'))[framework];
    if (framework === 'tailwindcss') expect(esperado.campos.css_compiled).toContain('uppercase');
    // Os demais temas do Core entram na troca, que passa por todos.
    const daTroca = [...COM_TEMA, 'original'], medidos = cobertura('Editor, serialização');
    for (const tema of [null, 'original', ...COMPLETOS, 'troca']) {
        const quadro = await reabrir(page, { tema: tema === 'troca' ? 'original' : tema });
        let i = 0;
        const entre = tema === 'troca' ? () => { const t = daTroca[i++ % daTroca.length]; medidos.anotar(t); return aplicar(page, t); } : undefined;
        expect(await percorrer(page, quadro, entre), `${tema}`).toEqual(esperado);
    }
    medidos.cobrar();
    expect(JSON.stringify(esperado)).not.toMatch(/c2f-he-tema|c2f-appearance/);
});

prova('documento do autor, prévia e folhas não recebem nada do tema', async ({ page }) => {
    const quadro = await reabrir(page);
    const retrato = () => quadro.evaluate((doEditor) => {
        const props = ['color', 'background-color', 'border-top-color', 'border-top-left-radius', 'box-shadow', 'outline-color', 'font-size', 'width', 'height'];
        const nos = [...document.querySelectorAll('*')].filter((el) => !el.closest(doEditor) && !el.closest('head'));
        return {
            raizes: [document.documentElement, document.body].map((el) => el.getAttributeNames().map((n) => `${n}=${el.getAttribute(n)}`)),
            folhas: [...document.querySelectorAll('style, link[rel=stylesheet]')].map((el) => el.outerHTML.length),
            autor: nos.map((el) => [el.tagName, el.id, el.getAttribute('style'), ...props.map((p) => getComputedStyle(el).getPropertyValue(p)), getComputedStyle(el).getPropertyValue('--c2fc-pg-t-acao'), getComputedStyle(el).getPropertyValue('--c2fc-superficie')].join('|')),
        };
    }, DO_EDITOR);
    await selecionar(quadro, '#texto');
    await assentar(quadro);
    const antes = await retrato();
    expect(antes.autor.length).toBeGreaterThan(8);
    expect(antes.autor.join()).toContain('rgb(255, 136, 0)'); // reserva do próprio autor, apesar do nome igual
    for (const tema of [...COM_TEMA, 'prova']) {
        await aplicar(page, tema);
        await expect(quadro.locator('#html-editor-floating-toolbar')).toHaveAttribute('data-c2f-he-tema', '');
        await assentar(quadro);
        expect(await retrato(), tema).toEqual(antes);
    }
    // Só os contêineres do editor carregam as variáveis.
    const donos = await quadro.evaluate((doEditor) => [...document.querySelectorAll('[data-c2f-he-tema], [style*="--c2fc-pg-t-superficie:"]')].map((el) => el.matches(doEditor)), DO_EDITOR);
    expect(donos.length).toBeGreaterThan(8);
    expect(donos.every(Boolean)).toBe(true);
    await aplicar(page, 'original');
    await expect(quadro.locator('[data-c2f-he-tema]')).toHaveCount(0);
    expect(await quadro.evaluate((d) => [...document.querySelectorAll(d)].filter((el) => el.style.cssText.includes('--c2fc')).length, DO_EDITOR)).toBe(0);

    // Prévia do painel: outro iframe, mesmo documento em qualquer tema.
    const previa = await (await page.locator('#iframe-visualizacao-pagina').elementHandle()).contentFrame();
    const fotoPrevia = () => previa.evaluate(() => document.documentElement.outerHTML);
    await page.locator('.previsualizarVoltar').click();
    await previa.waitForSelector('#abertura');
    await assentar(previa);
    const p = await fotoPrevia();
    await aplicar(page, 'classic');
    await assentar(previa);
    expect(await fotoPrevia()).toBe(p);
    expect(await cor(page.locator('#iframe-visualizacao-pagina'))).toBe('rgb(255, 255, 255)');
    await aplicar(page, 'prova');
    expect(await cor(page.locator('#iframe-visualizacao-pagina'))).toBe('rgb(255, 255, 255)');
});

for (const idioma of ['pt-br', 'en']) prova(`controles seguem o tema e passam no contraste: ${idioma}`, async ({ page }) => {
    for (const [nome, acao] of Object.entries(ESTADOS)) {
        const quadro = await reabrir(page, { idioma });
        await acao(quadro);
        for (const tema of temasDe(idioma)) {
            await aplicar(page, tema);
            for (const [largura, altura] of [[1440, 900], [393, 852], [720, 450]]) { // 720 px: 1440 com zoom de 200%
                await page.setViewportSize({ width: largura, height: altura });
                const medida = await contrasteDoEditor(quadro);
                expect(medida.texto + medida.controle, `${nome} ${tema} ${largura}`).toBeGreaterThan(3);
                expect([medida.semMedida, medida.falhas], `${nome} ${tema} ${largura}`).toEqual([0, []]);
            }
            await page.setViewportSize({ width: 1440, height: 900 });
        }
        // Com uma cor por papel, toda cor de controle vem do tema; o que sobra é sinal (aviso, excluir) ou amostra de cor do autor.
        await aplicar(page, 'prova');
        await assentar(quadro);
        const soltas = await quadro.evaluate((doEditor) => {
            const sinal = '#c2f-he-embed-engine-warning, .c2f-he-embed-param-del, .he-helper-color, .he-tw-tag-custom, .he-tw-tag-custom *, #html-editor-insert-ghost, #html-editor-insert-ghost *, #html-editor-parent-highlight-overlay, .CodeMirror, .CodeMirror *';
            return [...new Set([...document.querySelectorAll(doEditor)].flatMap((c) => [c, ...c.querySelectorAll('*')]).filter((el) => !el.matches(sinal) && !el.ownerSVGElement && !/^(OPTION|BR)$/.test(el.tagName) && el.checkVisibility()).flatMap((el) => {
                const s = getComputedStyle(el), lados = ['top', 'right', 'bottom', 'left'].filter((l) => parseFloat(s.getPropertyValue(`border-${l}-width`)) && s.getPropertyValue(`border-${l}-style`) !== 'none');
                const comTexto = el.matches('input:not([type=checkbox], [type=radio]), textarea, select') || [...el.childNodes].some((n) => n.nodeName === 'svg' || (n.nodeType === 3 && n.data.trim()));
                return [...(comTexto ? [['color', s.color]] : []), ['fundo', s.backgroundColor], ...lados.map((l) => ['borda', s.getPropertyValue(`border-${l}-color`)])]
                    .filter(([, v]) => !/^rgb\(1\d\d, 7, 9\)$|^rgba\(.*, 0\)$|^color(-mix)?\(srgb 0\.[345]/.test(v)).map(([papel, v]) => `${papel} ${v} ${el.tagName}#${el.id}.${el.className}`);
            }))];
        }, DO_EDITOR);
        // Texto branco sobre a cor de ação, como no botão primário do painel.
        expect(soltas.filter((s) => !/^color rgb\(255, 255, 255\) BUTTON#\.(c2f-he-embed-apply|approve c2fc-botao c2fc-botao-primario|c2f-he-modal-save)$/.test(s)), `${nome}: cor fora do tema`).toEqual([]);
    }
});

for (const idioma of ['pt-br', 'en']) prova(`moldura, abas, janelas e menus do painel: ${idioma}`, async ({ page }) => {
    await abrir(page, { idioma });
    const abas = ['visualizacao-pagina', 'modelos', 'assistente-ia', 'visualizacao-codigo', 'seo-compartilhamento', 'publisher-variables'];
    for (const tema of temasDe(idioma)) {
        await aplicar(page, tema);
        for (const [largura, altura] of [[1440, 900], [393, 852], [720, 450]]) {
            await page.setViewportSize({ width: largura, height: altura });
            for (const aba of abas) {
                await page.locator(`.menuContainerPagina [data-tab="${aba}"]`).evaluate((el) => el.click());
                await expect(page.locator(`.containerPagina[data-tab="${aba}"]`)).toBeVisible();
                await page.evaluate(() => document.querySelectorAll('.html-editor-component :is(.page-modification-container, .hep-initially-hidden)').forEach((el) => el.classList.remove('hidden', 'hep-initially-hidden')));
                const medida = await contrasteDoPainel(page);
                expect([medida.semMedida, medida.falhas], `${aba} ${tema} ${largura}`).toEqual([0, []]);
            }
        }
        await page.setViewportSize({ width: 1440, height: 900 });
        await page.locator('.menuContainerPagina [data-tab="visualizacao-pagina"]').evaluate((el) => el.click());
        await editar(page);
        for (const [botao, painel] of [['.html-editor-add-btn', '.html-editor-add-panel'], ['.c2f-tb-view-options', '.html-editor-view-options-panel']]) {
            await page.locator(botao).click();
            await expect(page.locator(painel)).toBeVisible();
            if (botao === '.html-editor-add-btn') await page.locator('.he-add-widget-head').first().click();
            const medida = await contrasteDoPainel(page);
            expect([medida.semMedida, medida.falhas], `${painel} ${tema}`).toEqual([0, []]);
            await page.locator('#html-editor-visual-modal-titulo').click();
            await expect(page.locator(painel)).toBeHidden();
        }
        await page.locator('.previsualizarVoltar').click();
        await expect(page.locator('dialog.previsualizar')).not.toHaveAttribute('open', '');
        for (const dialogo of ['.page-modification-rename-modal', '#html-editor-modal']) {
            await page.evaluate((s) => { const el = document.querySelector(s); document.body.append(el); el.querySelectorAll('[style*="display"]').forEach((n) => { n.style.display = ''; }); const codigo = el.querySelector('.codemirror-html-editor'); if (codigo) codigo.style.display = 'none'; el.showModal(); }, dialogo);
            const medida = await contrasteDoPainel(page);
            expect([medida.semMedida, medida.falhas], `${dialogo} ${tema}`).toEqual([0, []]);
            await page.locator(dialogo).evaluate((el) => el.close());
        }
        await page.reload();
        await preparar(page, tema);
    }
});

prova('trocar de tema com o editor aberto não salva, não perde a seleção nem o histórico', async ({ page }) => {
    const quadro = await reabrir(page);
    await painelCss(quadro);
    await selecionar(quadro, '#titulo');
    await quadro.locator('.he-class-input').fill('italic');
    await quadro.locator('.he-class-input').press('Enter');
    const barra = quadro.locator('#html-editor-floating-toolbar');
    const estado = () => quadro.evaluate(() => [htmlEditor.selectedElement.id, htmlEditor.undoStack.length, htmlEditor.redoStack.length, window.scrollY, htmlEditorGetCleanHtml()]);
    const antes = await estado(), pedidos = await page.evaluate(() => telaPedidos.length), codigo = await page.evaluate(() => html_editor_get_html());
    expect(await cor(barra)).toBe('rgb(31, 41, 55)');
    await aplicar(page, 'classic');
    await expect.poll(() => cor(barra)).toBe('rgb(255, 255, 255)');
    expect(await cor(barra.locator('.he-tb-edit'), 'color')).toBe('rgb(44, 62, 80)');
    expect(await estado()).toEqual(antes);
    expect(await page.evaluate(() => telaPedidos.length)).toBe(pedidos);
    expect(await page.evaluate(() => html_editor_get_html())).toBe(codigo);
    // O modal montado depois da troca já nasce com o tema.
    await quadro.locator('.conn2flow-embed-wrapper').dblclick();
    expect(await cor(quadro.locator('.c2f-he-embed-apply'))).toBe('rgb(21, 101, 168)');
    for (const tema of DO_CORE) {
        await aplicar(page, tema);
        await expect.poll(async () => [await cor(barra), await cor(quadro.locator('.c2f-he-embed-apply'))], tema).toEqual([papel(tema, 'superficie'), papel(tema, 'acao')]);
    }
    await quadro.locator('.c2f-he-embed-cancel').click();
    await aplicar(page, null);
    await expect.poll(() => cor(barra)).toBe('rgb(31, 41, 55)');
});

prova('teclado: desfazer, refazer, Esc, foco visível, cancelar e reabrir', async ({ page }) => {
    let quadro = await reabrir(page, { tema: 'classic' });
    await selecionar(quadro, '#titulo');
    const antes = await limpo(quadro);
    await quadro.locator('.he-tb-dup').click();
    const depois = await limpo(quadro);
    expect(depois).not.toBe(antes);
    // O botão do painel muda por mensagem do iframe, depois do documento: cada passo espera a mudança.
    const desfazer = page.locator('.html-editor-undo-btn');
    await expect(desfazer).toBeEnabled();
    await page.keyboard.press('Control+z');
    await expect(desfazer).toBeDisabled();
    expect(await limpo(quadro)).toBe(antes);
    await page.keyboard.press('Control+y');
    await expect(desfazer).toBeEnabled();
    expect(await limpo(quadro)).toBe(depois);
    // Pela barra do painel, com o foco fora do iframe.
    await page.locator('.html-editor-undo-btn').focus();
    await page.keyboard.press('Enter');
    await expect.poll(() => limpo(quadro)).toBe(antes);
    await expect(page.locator('.html-editor-undo-btn')).toBeDisabled();

    await selecionar(quadro, '#titulo');
    await quadro.locator('.he-tb-drag').focus();
    await page.keyboard.press('Tab');
    const foco = await quadro.evaluate(() => { const s = getComputedStyle(document.activeElement); return [document.activeElement.className, s.outlineStyle, s.outlineWidth, s.outlineColor]; });
    expect(foco).toEqual(['he-tb-btn he-tb-dup', 'solid', '2px', 'rgb(21, 101, 168)']);
    await painelCss(quadro);
    await quadro.locator('.he-class-input').focus();
    expect(await cor(quadro.locator('.he-class-input'), 'outline-color')).toBe('rgb(21, 101, 168)');
    // O foco do conteúdo do autor continua o dele.
    await quadro.locator('#botao-autor').evaluate((el) => el.focus());
    expect(await cor(quadro.locator('#botao-autor'), 'outline-color')).toBe('rgb(0, 170, 85)');

    // Cancelar a edição do elemento descarta o texto; Esc tira a seleção.
    await selecionar(quadro, '#titulo');
    await quadro.locator('.he-tb-edit').click();
    await quadro.locator('#element-text').fill('descartado');
    await quadro.locator(CANCELAR).click();
    await expect(quadro.locator('#html-editor-modal')).toBeHidden();
    expect(await limpo(quadro)).toBe(antes);
    await quadro.locator('body').press('Escape');
    await expect(quadro.locator('#html-editor-floating-toolbar')).toBeHidden();

    // Reabrir mantém o tema; reaberto no Original, volta às cores antigas.
    await voltar(page);
    quadro = await editar(page);
    await selecionar(quadro, '#titulo');
    expect(await cor(quadro.locator('#html-editor-floating-toolbar'))).toBe('rgb(255, 255, 255)');
    // Ao voltar, o editor de código reindenta o HTML, como antes deste lote.
    const semRecuo = (t) => t.replace(/^\s+/gm, '');
    expect(semRecuo(await limpo(quadro))).toBe(semRecuo(antes));
    await voltar(page);
    await aplicar(page, 'original');
    quadro = await editar(page);
    await selecionar(quadro, '#titulo');
    expect(await cor(quadro.locator('#html-editor-floating-toolbar'))).toBe('rgb(31, 41, 55)');
});

prova('hover dos botões de perigo e do painel lateral fica legível nos temas do Core', async ({ page }) => {
    const quadro = await reabrir(page, { tema: 'classic' }), medidos = cobertura('Editor, hover');
    await selecionar(quadro, '#titulo');
    const passar = async (botoes) => {
        for (const botao of botoes) {
            await quadro.locator(botao).hover();
            for (const tema of DO_CORE) {
                await aplicar(page, tema);
                const medida = await contrasteDoEditor(quadro);
                expect([medida.semMedida, medida.falhas], `${botao} ${tema}`).toEqual([0, []]);
                medidos.anotar(tema);
            }
        }
    };
    await passar(['.he-tb-edit', '.he-tb-del', '.he-tb-deselect']);
    await painelCss(quadro);
    await passar(['.c2f-he-panel-side', '.c2f-he-panel-close'].map((b) => `#c2f-he-css-sidebar ${b}`));
    medidos.cobrar();
});

prova('duas instâncias: cada editor segue só o painel que o contém', async ({ page }) => {
    await abrir(page);
    await page.goto(`${BASE}/duas`);
    const [a, b] = ['a', 'b'].map((n) => page.frame(n));
    await preparar(a, 'original');
    await preparar(b, 'classic');
    const quadros = [await editar(a), await editar(b)];
    for (const q of quadros) await q.evaluate(() => htmlEditor.selectElement(document.getElementById('titulo')));
    const cores = () => Promise.all(quadros.map((q) => cor(q.locator('#html-editor-floating-toolbar'))));
    await expect.poll(cores).toEqual(['rgb(31, 41, 55)', 'rgb(255, 255, 255)']);
    await aplicar(a, 'ficticio:marca');
    await aplicar(b, 'original');

    await expect.poll(async () => (await cores())[1]).toBe('rgb(31, 41, 55)');
    await expect(quadros[0].locator('#html-editor-floating-toolbar')).toHaveAttribute('data-c2f-he-tema', '');
    expect(await limpo(quadros[0])).toBe(await limpo(quadros[1]));
});

prova('seletor de arquivos: nasce com o tema, acompanha a troca e não entra no HTML', async ({ page }) => {
    const quadro = await reabrir(page, { tema: 'classic' });
    const antes = await limpo(quadro);
    await quadro.locator('.conn2flow-embed-wrapper').dblclick();
    await quadro.locator('.c2f-he-embed-pick').click();
    const seletor = quadro.locator('#c2f-he-imagepick-overlay'), fechar = seletor.locator('.c2f-he-ip-close');
    await expect(seletor).toBeVisible();
    await expect(seletor).toHaveAttribute('data-c2f-he-tema', '');
    const cores = async () => [await cor(fechar), await cor(fechar, 'color')];
    const noPainel = () => page.evaluate(() => ['superficie-3', 'tx-forte'].map((n) => { const el = document.body.appendChild(document.createElement('i')); el.style.color = `var(--c2fc-pg-t-${n})`; const v = getComputedStyle(el).color; el.remove(); return v; }));
    const vistas = new Set();
    for (const tema of COM_TEMA) {
        await aplicar(page, tema);
        await expect.poll(cores, tema).toEqual(await noPainel());
        vistas.add(String(await cores()));
    }
    expect(vistas.size).toBe(COM_TEMA.length);
    await aplicar(page, 'original');
    await expect.poll(cores).toEqual(['rgb(226, 232, 240)', 'rgb(15, 23, 42)']);
    await aplicar(page, 'classic');
    expect(await limpo(quadro)).toBe(antes);
    await fechar.click();
    await expect(seletor).toBeHidden();
    expect(await limpo(quadro)).toBe(antes);
});

prova('fechar e reabrir o editor não deixa observador ativo no painel', async ({ page }) => {
    await page.addInitScript(() => {
        if (window.top !== window) {
            // Só ler o painel não basta: a janela descartada perde o `parent` e o observador esquecido deixa de ler, mas continua ligado.
            const { observe, disconnect } = MutationObserver.prototype, painel = window.top;
            MutationObserver.prototype.observe = function (alvo, opcoes) { if (alvo === painel.document.documentElement) painel.observadoresDoTema.add(this); return observe.call(this, alvo, opcoes); };
            MutationObserver.prototype.disconnect = function () { painel.observadoresDoTema.delete(this); return disconnect.call(this); };
            return;
        }
        window.observadoresDoTema = new Set();
        const original = window.getComputedStyle;
        window.leiturasDoTema = 0;
        window.getComputedStyle = function (el, pseudo) { if (el === document.documentElement && new Error().stack.includes('aplicarTemaDoPainel')) window.leiturasDoTema++; return original.call(window, el, pseudo); };
    });
    await abrir(page);
    const trocar = async (tema) => { await page.evaluate(() => { window.leiturasDoTema = 0; }); await aplicar(page, tema); await page.waitForTimeout(150); return page.evaluate(() => window.leiturasDoTema); };
    for (let vez = 1; vez <= 3; vez++) {
        const quadro = await editar(page);
        expect([await trocar('classic'), await page.evaluate(() => observadoresDoTema.size)], `abertura ${vez}: leituras e observadores`).toEqual([1, 1]);
        await expect(quadro.locator('#html-editor-floating-toolbar')).toHaveAttribute('data-c2f-he-tema', '');
        await aplicar(page, 'original');
        await voltar(page);
    }
});

prova('tema escuro com light-dark(): controles seguem o esquema do painel, o documento do autor não', async ({ page }) => {
    await abrir(page);
    await page.addStyleTag({ content: 'html[data-c2f-appearance="escuro"] { color-scheme: dark; --c2fc-superficie: light-dark(#ffffff, #111827); --c2fc-tx-forte: light-dark(#111827, #f9fafb); }' });
    const quadro = await editar(page), barra = quadro.locator('#html-editor-floating-toolbar');
    await selecionar(quadro, '#titulo');
    const autor = () => quadro.evaluate(() => [document.documentElement, document.body, document.querySelector('#campo-autor')].map((el) => [el.getAttribute('style'), ...['color-scheme', 'color', 'background-color'].map((p) => getComputedStyle(el).getPropertyValue(p))]));
    const antes = await autor(), html = await limpo(quadro);
    await aplicar(page, 'escuro');
    await expect.poll(() => cor(barra)).toBe('rgb(17, 24, 39)');
    expect(await cor(barra, 'color-scheme')).toBe('dark');
    expect(await autor()).toEqual(antes);
    expect(await limpo(quadro)).toBe(html);
    await aplicar(page, 'classic');
    await expect.poll(() => cor(barra)).toBe('rgb(255, 255, 255)');
    await aplicar(page, 'original');
    await expect.poll(() => cor(barra)).toBe('rgb(31, 41, 55)');
    expect(await barra.evaluate((el) => el.style.colorScheme)).toBe('');
});

/** Estilo de cada elemento do painel e do documento do autor, com pseudoelementos. */
function fotografar() {
    const props = ['color', 'background-color', 'background-image', 'border-top-color', 'border-right-color', 'border-bottom-color', 'border-left-color', 'border-top-left-radius', 'border-top-width', 'box-shadow', 'outline-color', 'outline-style', 'opacity',
        'accent-color', 'caret-color', '-webkit-text-fill-color', 'display', 'width', 'height', 'font-size', 'font-weight'];
    // O traço que desliza sob a aba tem posição e classe passageiras.
    return [...document.body.querySelectorAll('*:not(.c2fc-indicador-deslizante)')].flatMap((el) => { const v = el.checkVisibility() && !el.closest('.CodeMirror'); /* o CodeMirror remede a própria altura depois de aberto */ return ['', '::before', '::after', '::placeholder', '::backdrop'].map((pseudo) => {
        const s = getComputedStyle(el, pseudo || null);
        return pseudo && pseudo !== '::placeholder' && pseudo !== '::backdrop' && s.content === 'none' ? '' : `${el.tagName}#${el.id.replace(/^(c2fc-[a-z]+-).*/, '$1')}.${el.getAttribute('class') || ''}${pseudo}\t${props.filter((p) => v || !/^(width|height)$/.test(p)).map((p) => s.getPropertyValue(p)).join('|')}`;
    }); });
}
/** Projeto que redefine os tokens públicos sem ligar o recurso. */
const DO_PROJETO = `:root { ${PAPEIS.map((p, i) => `--c2fc-${p}: rgb(${i + 1}, 90, 40);`).join(' ')} }`;

if (ANTES) for (const [nome, acao] of [['painel', null], ...Object.entries(ESTADOS)]) prova(`Original e recurso desligado idênticos à cópia de antes: ${nome}`, async ({ page }) => {
    for (const idioma of ['pt-br', 'en']) for (const largura of [1440, 393]) for (const tema of [null, 'original', 'projeto']) {
        const fotos = [];
        for (const raiz of [ANTES, RAIZ]) {
            await page.setViewportSize({ width: 1440, height: 900 });
            await abrir(page, { idioma, raiz, tema: tema === 'projeto' ? null : tema });
            if (tema === 'projeto') await page.addStyleTag({ content: DO_PROJETO });
            const partes = [];
            if (acao) { const q = await editar(page); await acao(q); await page.setViewportSize({ width: largura, height: 900 }); await assentar(q); partes.push(...await q.evaluate(fotografar)); } else {
                await page.evaluate(() => document.querySelectorAll('.html-editor-component :is(.hidden, .hep-initially-hidden)').forEach((el) => el.classList.remove('hidden', 'hep-initially-hidden')));
                await page.setViewportSize({ width: largura, height: 900 });
            }
            await assentar(page);
            partes.push(...await page.evaluate(fotografar));
            fotos.push(partes);
        }
        expect(fotos[0].length).toBeGreaterThan(500);
        expect(fotos[1].filter((v, i) => v !== fotos[0][i]).slice(0, 5), `${idioma} ${largura} ${tema}`).toEqual([]);
        expect(fotos[1].length).toBe(fotos[0].length);
    }
});

if (capturas) for (const [nome, acao] of Object.entries(ESTADOS)) prova(`capturas: ${nome}`, async ({ page }) => {
    for (const idioma of ['pt-br', 'en']) {
        const quadro = await reabrir(page, { idioma });
        await acao(quadro);
        for (const [largura, altura] of [[1440, 900], [393, 852]]) for (const tema of ['original', ...COM_TEMA]) {
            await page.setViewportSize({ width: largura, height: altura });
            await aplicar(page, tema);
            await assentar(quadro);
            await page.screenshot({ path: path.join(capturas, `${framework === 'tailwindcss' ? 'tailwind-' : ''}${nome}-${tema.replace(':', '-')}-${idioma}-${largura}.png`) });
        }
        await page.setViewportSize({ width: 1440, height: 900 });
    }
});
