/**
 * Polimento de Temas: controles do editor HTML no Escuro, no Gestor real sobre SQLite temporário (apoio/gestor-sqlite.js).
 *  - Painel (/admin-paginas/adicionar/ e /editar/): menu "+", Opções de Exibição, Estilização de Elementos e Editar elemento.
 *  - Página pública com a Editbar: Assistente IA, Modelos de sessão, Código customizado, Estilização e Editar elemento.
 *
 *   npx playwright test tests/E2E/polimento-editor-escuro.spec.js --reporter=line --workers=2
 *   C2F_POLIMENTO_FOTOS=<pasta> grava as imagens. C2F_MOTOR_ANTES=<html-editor.js de antes> compara o Original e o desligado
 *   com ele e, com C2F_MOTOR_TROCAR=1, roda os demais testes sobre ele, para provar que reprovam. C2F_EDITOR_MIN=1 usa os .min.js.
 */
import { expect, test } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { assentar, medir } from '../Fixtures/req388/contraste.js';
import { entrar, NAVEGADOR, subirGestor } from './apoio/gestor-sqlite.js';
import { DO_CORE, nomeDoTema, papel } from './apoio/temas.js';

const RAIZ = path.resolve(__dirname, '../..');
const FOTOS = process.env.C2F_POLIMENTO_FOTOS, ANTES = process.env.C2F_MOTOR_ANTES, TROCAR = process.env.C2F_MOTOR_TROCAR, MIN = process.env.C2F_EDITOR_MIN;
const IMAGEM = 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';
const HTML = `<section id="autor" class="p-4 meu-bloco" style="background:#fff7ed;color:#7c2d12;padding:40px"><h1>Página do autor</h1><p class="marca">Texto autoral</p><img id="foto" src="${IMAGEM}" width="200" height="80" alt=""><label>Rótulo <input value="campo do autor"></label></section>`;
/** A mesma página com um iframe comum e um incorporado que não é PDF. */
const COM_EMBED = HTML.replace('<label>', '<iframe id="emb" src="about:blank" width="300" height="90"></iframe><div class="conn2flow-embed-wrapper" data-embed-kind="iframe" style="width:300px;height:90px"><iframe src="about:blank" width="300" height="90"></iframe></div><label>');
const CSS = '.marca { color: #9a3412; }';
/** Autor que repinta os elementos comuns à força e já declara a página escura. */
const AGRESSIVO = ':root { color-scheme: dark; } div, span, b, pre, button, label, select, option, input, textarea { background: #fff !important; color: #111 !important; -webkit-text-fill-color: #111 !important; border-color: #fff !important; } input::placeholder, textarea::placeholder { color: #eee !important; }';
const ESCURO = 'rgb(21, 30, 48)', CLARO = 'rgb(255, 255, 255)';
test.use({ ...NAVEGADOR, trace: 'off', actionTimeout: 15_000 });
test.describe.configure({ timeout: 180_000 });

let gestor;
const sql = ({ banco }, comando, valores = []) => JSON.parse(execFileSync('php', ['-r', '$p=new PDO("sqlite:".$argv[1],null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$q=$p->prepare($argv[2]);$q->execute(json_decode($argv[3]));echo json_encode($q->fetchAll(PDO::FETCH_ASSOC));', banco, comando, JSON.stringify(valores)], { encoding: 'utf8' }));
const autorar = (lado, css) => sql(lado, "UPDATE paginas SET css=? WHERE id='pagina-do-autor'", [css]);
test.beforeAll(async () => {
    test.setTimeout(120_000);
    gestor = await subirGestor();
    for (const lado of [gestor.ligada, gestor.desligada]) sql(lado, "UPDATE paginas SET id='pagina-do-autor', html=?, css=? WHERE id='pagina-raiz-do-sistema'", [HTML, CSS]);
});
test.afterAll(() => gestor?.parar());

const foto = async (page, nome) => { if (FOTOS) await page.screenshot({ path: path.join(FOTOS, `${nome}.png`), animations: 'disabled' }); };
const servir = (contexto, arquivo) => contexto.route((u) => /\/interface\/html-editor\.js$/.test(u.pathname), (r) => r.fulfill({ path: arquivo, contentType: 'text/javascript' }));

/** Contraste do que está visível dentro dos contêineres; o resto do documento fica invisível durante a medida. */
async function contraste(quadro, seletor) {
    await assentar(quadro);
    const folha = await quadro.addStyleTag({ content: `body *:not(${seletor}, :is(${seletor}) *) { visibility: hidden !important; } :is(${seletor}) { visibility: visible !important; }` });
    await assentar(quadro);
    const m = await quadro.evaluate(medir);
    // medir() lê `color`; o que se vê é -webkit-text-fill-color. Os dois precisam ser a mesma cor.
    m.falhas.push(...await quadro.evaluate((s) => [...document.querySelectorAll(`${s} *`)].filter((el) => el.checkVisibility({ visibilityProperty: true }) && [...el.childNodes].some((n) => n.nodeType === 3 && n.data.trim())).filter((el) => getComputedStyle(el).webkitTextFillColor !== getComputedStyle(el).color).map((el) => `preenchimento ${getComputedStyle(el).webkitTextFillColor} sobre color ${getComputedStyle(el).color} em ${el.tagName}.${el.className}`), seletor));
    await folha.evaluate((el) => el.remove());
    return { textos: m.texto, falhas: [...new Set(m.falhas)], semMedida: m.semMedida };
}
async function conferir(quadro, seletor, nome) {
    const m = await contraste(quadro, seletor);
    expect.soft(m.textos, `${nome}: há texto medido`).toBeGreaterThan(1);
    expect.soft([m.semMedida, m.falhas], nome).toEqual([0, []]);
}
/** A barra flutuante só tem ícones: aqui não há texto para contar. */
async function conferirIcones(quadro, nome) {
    const m = await contraste(quadro, '#html-editor-floating-toolbar');
    expect.soft([m.semMedida, m.falhas], nome).toEqual([0, []]);
}
/** Barra flutuante com o ponteiro em ações comuns e nas de cor própria. */
async function conferirBarraFlutuante(quadro, nome) {
    await conferirIcones(quadro, nome);
    for (const botao of ['dup', 'del', 'deselect']) { await quadro.locator(`.he-tb-${botao}`).hover(); await conferirIcones(quadro, `${nome}, ponteiro em ${botao}`); }
    await expect.soft(quadro.locator('.he-tb-deselect'), `${nome}: cor própria`).toHaveCSS('background-color', 'rgba(220, 38, 38, 0.85)');
}
/** Seleciona tudo no campo de código e mede o realce contra o fundo e cada cor do código contra o realce. */
async function conferirSelecao(alvo, nome, minimo) {
    await alvo.evaluate((el) => { el.CodeMirror.focus(); el.CodeMirror.execCommand('selectAll'); });
    await expect(alvo.locator('.CodeMirror-selected').first()).toBeAttached();
    const m = await alvo.evaluate((el) => {
        const tela = document.createElement('canvas').getContext('2d', { willReadFrequently: true });
        const luz = (cor) => { tela.clearRect(0, 0, 1, 1); tela.fillStyle = cor; tela.fillRect(0, 0, 1, 1); return [...tela.getImageData(0, 0, 1, 1).data].slice(0, 3).map((v) => ((v /= 255) <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4)).reduce((s, v, i) => s + v * [0.2126, 0.7152, 0.0722][i], 0); };
        const razao = (a, b) => { const [p, q] = [luz(a), luz(b)].sort((u, v) => v - u); return (p + 0.05) / (q + 0.05); };
        const realce = getComputedStyle(el.querySelector('.CodeMirror-selected')).backgroundColor;
        return { fundo: razao(realce, getComputedStyle(el).backgroundColor), codigo: [...el.querySelectorAll('.CodeMirror-line span')].map((e) => [razao(getComputedStyle(e).webkitTextFillColor, realce), e.className]).filter(([r]) => r < 4.5).map(([r, c]) => `${r.toFixed(2)} ${c}`) };
    });
    expect.soft(m.fundo, `${nome}: realce da seleção`).toBeGreaterThan(minimo);
    expect.soft([...new Set(m.codigo)], `${nome}: código sobre a seleção`).toEqual([]);
}
const cor = (alvo, prop = 'background-color') => alvo.evaluate((el, p) => getComputedStyle(el).getPropertyValue(p), prop);

// ===== Página pública =====
const barra = (page) => page.frameLocator('#c2f-site-toolbar');
const clicar = (page, botao) => barra(page).locator(botao).evaluate((el) => el.click());
const MODELOS = (pagina) => ({ status: 'Ok', data: { tem_mais: pagina === 1, modelos: ['Faixa de abertura', 'Contato'].map((nome) => ({ nome: `${nome} ${pagina}`, thumbnail: IMAGEM, html: '<p class="do-modelo">Modelo</p>', css: '' })) } });
const IA = { status: 'Ok', data: { prompts: [{ id: 'p', nome: 'Prompt fictício' }], modos: [{ id: 'paginas-editbar', nome: 'Editbar' }], servidores: [{ id: 's', nome: 'Conexão fictícia' }], modelos: [{ name: 'm', displayName: 'Modelo fictício' }], modelo_padrao: 'm', modo_padrao: '' } };
async function abrirPagina(browser, { tema, largura = 1440, idioma = 'pt-br', motor }) {
    const contexto = await browser.newContext({ reducedMotion: 'reduce', viewport: { width: largura, height: 850 } }), page = await contexto.newPage(), lado = tema ? gestor.ligada : gestor.desligada;
    if (tema) gestor.preferir(lado, 901, tema);
    await entrar(page, lado, 901);
    const arquivo = motor ?? (TROCAR ? ANTES : MIN ? path.join(RAIZ, 'gestor/assets/interface/html-editor.min.js') : null);
    if (arquivo) await servir(contexto, arquivo);
    await contexto.route((u) => /site-toolbar-(templates-load|ia-)/.test(u.search), (r) => {
        const u = new URL(r.request().url()), opcao = u.searchParams.get('ajaxOpcao');
        return r.fulfill({ json: opcao === 'site-toolbar-templates-load' ? MODELOS(Number(u.searchParams.get('params[pagina]'))) : opcao === 'site-toolbar-ia-init' ? IA : { status: 'Ok', prompt: '# Título\n**forte** `codigo` [link](https://exemplo.test) texto do modo' } });
    });
    await page.goto(`${lado.base}/`);
    await expect(barra(page).locator('#c2f-toolbar-bar')).toBeVisible();
    // Só o idioma dos textos do editor: a mesma variável que o Gestor entrega à página.
    await page.evaluate((v) => { window.gestor = Object.assign(window.gestor || {}, { language: v }); }, idioma);
    await clicar(page, '#c2f-toolbar-edit');
    await expect(barra(page).locator('#c2f-toolbar-editbar')).toBeVisible();
    await page.waitForFunction(() => window.htmlEditorGetCleanHtml && document.querySelector('#c2f-he-css-sidebar'));
    return page;
}
/** Clica perto da borda direita, longe da lateral fixa. Clicar no elemento já selecionado o desmarca: aí clica de novo. */
async function selecionar(page, seletor) {
    const alvo = page.locator(seletor).filter({ visible: true }), { width } = await alvo.boundingBox();
    await expect(async () => { await alvo.click({ position: { x: Math.min(width - 8, page.viewportSize().width - 40), y: 8 }, timeout: 3000 }); await expect(page.locator('#html-editor-floating-toolbar')).toBeVisible({ timeout: 800 }); }).toPass();
}
async function ligarEstilizacao(page) {
    if (await page.locator('#c2f-he-css-sidebar').isVisible()) return;
    await clicar(page, '#c2f-tb-view-options');
    await page.locator('#c2f-view-options-panel input').first().click();
    await expect(page.locator('#c2f-he-css-sidebar')).toBeVisible();
    await page.mouse.click(700, 840);
}

/** Cada painel: como abrir, o que medir depois e a superfície dele. */
const PAINEIS = {
    ia: { sel: '#c2f-ai-panel', caixa: '#c2f-ai-panel .c2f-he-live-box', abrir: async (page) => { await clicar(page, '#c2f-ai-btn'); await expect(page.locator('#c2f-ai-server option')).toHaveCount(1); await page.waitForTimeout(150); }, fechar: '.c2f-he-live-head button' },
    modelos: { sel: '#c2f-tpl-panel', caixa: '#c2f-tpl-panel .c2f-he-live-box', abrir: async (page) => { await clicar(page, '#c2f-templates-btn'); await expect(page.locator('.c2f-tpl-card').first()).toBeVisible(); }, fechar: '.c2f-he-live-head button' },
    codigo: { sel: '#c2f-custom-panel', caixa: '#c2f-custom-panel .c2f-he-live-box', abrir: async (page) => { await clicar(page, '#html-editor-add-btn'); await page.locator('#c2f-add-panel').getByText(/Código customizado|Custom code|Código \/|Custom/i).first().click(); await expect(page.locator('#c2f-custom-panel .CodeMirror')).toBeVisible(); await page.evaluate(() => document.querySelector('#c2f-custom-panel .CodeMirror').CodeMirror.setValue('<!-- nota --><p class="a" title="b">Olá &amp; <b>oi</b></p>\n<style>.a > b:hover { color: #123; margin: 1px }</style>')); }, fechar: '.c2f-he-live-head button' },
    elemento: { sel: '#html-editor-modal', caixa: '#html-editor-modal .c2f-he-modal-box', abrir: async (page) => { await selecionar(page, '#foto'); await page.locator('.he-tb-edit').click(); await expect(page.locator('#element-src')).toBeVisible(); }, fechar: '.c2f-he-modal-cancel' },
};
/** Estados internos de um painel aberto. */
const ESTADOS = {
    ia: [['modo', async (page) => { await page.locator('.c2f-ai-tabs [data-tab="mode"]').click(); await page.waitForTimeout(100); }], ['configuração', async (page) => { await page.locator('.c2f-ai-tabs [data-tab="config"]').click(); }], ['hover da aba e do botão', async (page) => { await page.locator('.c2f-ai-tabs [data-tab="prompt"]').click(); await page.locator('#ai-prompt-new').hover(); }]],
    modelos: [['carregar mais', async (page) => { await page.locator('.c2f-tpl-more').click(); await expect(page.locator('.c2f-tpl-card')).toHaveCount(4); }], ['substituir e hover do cartão', async (page) => { await page.locator('[data-rel="replace"]').click(); await page.locator('.c2f-tpl-card').first().hover(); }], ['busca preenchida', async (page) => { await page.locator('#modelos-search-input').fill('contato'); await page.waitForTimeout(500); await expect(page.locator('.c2f-tpl-card').first()).toBeVisible(); }]],
    codigo: [], elemento: [],
};

for (const [nome, css, largura, idioma] of [['comum', CSS, 1440, 'pt-br'], ['comum', CSS, 393, 'en'], ['agressivo', AGRESSIVO, 1440, 'en'], ['agressivo', AGRESSIVO, 393, 'pt-br']]) test(`página pública no Escuro, CSS ${nome}, ${largura} px, ${idioma}: painéis do editor`, async ({ browser }) => {
    autorar(gestor.ligada, css);
    const page = await abrirPagina(browser, { tema: 'dark', largura, idioma });
    const autor = () => page.evaluate(() => [document.documentElement, document.body, ...document.querySelectorAll('#autor, #autor *')].map((el) => [el.tagName, el.getAttribute('style'), getComputedStyle(el).color, getComputedStyle(el).backgroundColor, getComputedStyle(el).colorScheme, getComputedStyle(el).getPropertyValue('--c2fc-pg-t-superficie')].join('|')));
    const antes = await autor();
    await selecionar(page, '.marca');
    await conferirBarraFlutuante(page, `${nome} ${largura} barra flutuante`);
    for (const [painel, { sel, caixa, abrir, fechar }] of Object.entries(PAINEIS)) for (const vez of ['aberto', 'reaberto']) {
        await abrir(page);
        const id = `${nome}-${largura}-${painel}`;
        expect.soft([await cor(page.locator(caixa)), await cor(page.locator(sel), 'color-scheme')], `${id} ${vez}`).toEqual([ESCURO, 'dark']);
        await conferir(page, sel, `${id} ${vez}`);
        if (vez === 'aberto') {
            await foto(page, id);
            if (painel === 'codigo') await conferirSelecao(page.locator(`${sel} .CodeMirror`), id, 2);
            if (painel === 'ia') { const cm = page.locator(`${sel} .CodeMirror:visible`); await cm.evaluate((el) => el.CodeMirror.setValue('# Título\n**forte** `codigo` [link](https://exemplo.test) texto')); await conferirSelecao(cm, id, 2); await foto(page, `${id}-selecao`); }
            for (const [i, [estado, acao]] of ESTADOS[painel].entries()) { await acao(page); await conferir(page, sel, `${id}, ${estado}`); await foto(page, `${id}-${i}`); }
        }
        await page.locator(`${sel} ${fechar}`).first().click();
        await expect(page.locator(sel)).toBeHidden();
    }
    // Estilização de Elementos: fechada, cada seção aberta, realce e sugestão de classes.
    await ligarEstilizacao(page);
    const lateral = page.locator('#c2f-he-css-sidebar');
    await selecionar(page, '#autor');
    await expect(lateral.locator('.he-helper-section').first()).toBeVisible();
    expect.soft([await cor(lateral), await cor(lateral, 'color-scheme')], `${nome} lateral`).toEqual([ESCURO, 'dark']);
    await conferir(page, '#c2f-he-css-sidebar', `${nome} ${largura} lateral`);
    await foto(page, `${nome}-${largura}-lateral`);
    await page.evaluate(() => document.querySelectorAll('.he-helper-section, .he-helper-section-body').forEach((el) => el.classList.add('active')));
    await lateral.locator('.he-class-input').fill('bg-');
    await conferir(page, '#c2f-he-css-sidebar', `${nome} ${largura} lateral com as seções abertas`);
    await foto(page, `${nome}-${largura}-lateral-aberta`);
    for (const alvo of ['.he-helper-section', '.he-helper-btn:not(.active)', '.he-inline-css-apply']) { await lateral.locator(alvo).first().hover(); await conferir(page, '#c2f-he-css-sidebar', `${nome} ${largura} lateral, ponteiro em ${alvo}`); }
    // Nada na página do autor, e nos contornos sobre ela a cor é a de sempre.
    await page.keyboard.press('Escape');
    expect(await autor()).toEqual(antes);
    expect(await page.evaluate(() => ['html-editor-hover-overlay', 'html-editor-selection-overlay', 'html-editor-breadcrumb-hover-overlay'].filter((id) => document.getElementById(id).hasAttribute('data-c2f-he-tema')))).toEqual([]);
    expect(await page.evaluate(() => [...document.querySelectorAll('style')].filter((el) => /c2f-he-live|c2f-he-barra/.test(el.textContent) && el.getAttribute('data-c2f-tailwind-role') !== 'editor-ui').length)).toBe(0);
    // A Editbar volta ao claro com a página aberta: nada do escuro fica nos controles.
    const vestidos = await page.locator('[data-c2f-he-tema]').elementHandles();
    expect(vestidos.length).toBeGreaterThan(8);
    await page.evaluate(() => document.querySelector('#c2f-site-toolbar').contentDocument.querySelector('#c2f-toolbar-root').removeAttribute('data-c2f-tb-esquema'));
    await selecionar(page, '#autor');
    await PAINEIS.modelos.abrir(page);
    const restos = [];
    for (const el of vestidos) restos.push(...await el.evaluate((e) => [...[...e.style].filter((p) => /^--c2f|^color-scheme$/.test(p)), ...e.getAttributeNames().filter((a) => a.startsWith('data-c2f-he-'))].map((p) => `${e.id}: ${p}`)));
    expect(restos).toEqual([]);
    await page.context().close();
    autorar(gestor.ligada, CSS);
});

for (const [nome, css] of [['comum', CSS], ['agressivo', AGRESSIVO]]) test(`página pública no Escuro, CSS ${nome}: conteúdo incorporado que não é PDF`, async ({ browser }) => {
    sql(gestor.ligada, "UPDATE paginas SET html=?, css=? WHERE id='pagina-do-autor'", [COM_EMBED, css]);
    const page = await abrirPagina(browser, { tema: 'dark' }), modal = page.locator('#c2f-he-embed-modal');
    const { x, y, width } = await page.locator('#emb').filter({ visible: true }).boundingBox();
    await page.mouse.click(x + width - 10, y + 20);
    await page.locator('.he-tb-edit').click();
    await expect(modal).toBeVisible();
    for (const aba of await modal.locator('.c2f-he-embed-tab').all()) { await aba.click(); await conferir(page, '#c2f-he-embed-modal', `embed ${nome}, ${await aba.innerText()}`); }
    await modal.locator('[data-tab="engine"]').click();
    await expect(modal.locator('#c2f-he-embed-engine-warning')).toBeVisible();
    await foto(page, `embed-${nome}`);
    await modal.locator('#c2f-he-embed-pdfjs-options').evaluate((el) => { el.style.display = 'block'; });
    await conferir(page, '#c2f-he-embed-modal', `embed ${nome}, opções do PDF.js`);
    await page.context().close();
    sql(gestor.ligada, "UPDATE paginas SET html=?, css=? WHERE id='pagina-do-autor'", [HTML, CSS]);
});

for (const tema of ['original', undefined]) test(`página pública, ${tema ?? 'recurso desligado'}, CSS do autor à força: fechar a lateral sob o ponteiro continua com a cor do autor`, async ({ browser }) => {
    const lado = tema ? gestor.ligada : gestor.desligada, medidas = [];
    autorar(lado, AGRESSIVO);
    for (const motor of ANTES && !TROCAR ? [undefined, ANTES] : [undefined]) {
        const page = await abrirPagina(browser, { tema, motor });
        await ligarEstilizacao(page);
        const fechar = page.locator('#c2f-he-css-sidebar .c2f-he-panel-close');
        await fechar.hover();
        await assentar(page);
        medidas.push(await fechar.evaluate((el) => { const c = getComputedStyle(el), i = getComputedStyle(el.querySelector('svg')); return [c.backgroundColor, c.color, c.opacity, c.borderColor, i.color]; }));
        await page.context().close();
    }
    autorar(lado, CSS);
    expect(medidas[0][0]).toBe(CLARO);
    for (const m of medidas) expect(m).toEqual(medidas[0]);
});

test('página pública: o HTML e o CSS gravados são iguais no Escuro e no Original', async ({ browser }) => {
    const salvos = {};
    for (const tema of ['original', 'dark']) {
        sql(gestor.ligada, "UPDATE paginas SET html=?, css=?, css_compiled=NULL WHERE id='pagina-do-autor'", [HTML, CSS]);
        const page = await abrirPagina(browser, { tema });
        await selecionar(page, '.marca');
        for (const { sel, abrir, fechar } of Object.values(PAINEIS)) { await abrir(page); await page.locator(`${sel} ${fechar}`).first().click(); }
        await selecionar(page, '.marca');
        await PAINEIS.modelos.abrir(page);
        await page.locator('.c2f-tpl-card').first().click();
        await expect(page.locator('.do-modelo').filter({ visible: true })).toBeVisible();
        const envio = page.waitForRequest((r) => r.url().includes('site-toolbar-save') && r.method() === 'POST');
        await clicar(page, '#c2f-editbar-save');
        const corpo = Object.fromEntries(new URLSearchParams((await envio).postData()));
        await expect(barra(page).locator('#c2f-toolbar-editbar')).toBeHidden();
        salvos[tema] = { html: corpo.html, css: corpo.css, css_compiled: corpo.css_compiled, banco: sql(gestor.ligada, "SELECT html, css, css_compiled FROM paginas WHERE id='pagina-do-autor' AND language='pt-br'") };
        await page.context().close();
    }
    expect(salvos.original.html).toContain('do-modelo');
    expect(JSON.stringify(salvos.dark)).not.toMatch(/c2f-tb-|c2fc-pg-t|c2f-he-/);
    expect(salvos.dark).toEqual(salvos.original);
    sql(gestor.ligada, "UPDATE paginas SET html=?, css=? WHERE id='pagina-do-autor'", [HTML, CSS]);
});

/**
 * Duas aberturas do MESMO motor já variam: 1 nível na sombra da lateral e 6 pixels (até 21 níveis) na quina do cartão com o
 * ponteiro em cima. É só isso que se tolera; uma borda ou um texto de outra cor passa de 12 pixels.
 */
async function iguais(browser, a, b) {
    const page = await browser.newPage();
    const [maior, pixels] = await page.evaluate(async (imagens) => {
        const [x, y] = await Promise.all(imagens.map(async (dados) => {
            const img = new Image(); img.src = `data:image/png;base64,${dados}`; await img.decode();
            const tela = Object.assign(document.createElement('canvas'), { width: img.width, height: img.height }).getContext('2d');
            tela.drawImage(img, 0, 0);
            return tela.getImageData(0, 0, img.width, img.height).data;
        }));
        if (x.length !== y.length) return [255, x.length];
        let maior = 0; const pixels = new Set();
        x.forEach((v, i) => { const d = Math.abs(v - y[i]); maior = Math.max(maior, d); if (d > 1) pixels.add(i >> 2); });
        return [maior, pixels.size];
    }, [a, b]);
    await page.close();
    return pixels <= 12 && maior <= 24;
}

for (const tema of ['original', undefined]) test(`página pública, ${tema ?? 'recurso desligado'}: painéis claros${ANTES ? ' e iguais aos de antes' : ''}`, async ({ browser }) => {
    test.skip(!!TROCAR, 'compara com o motor de antes');
    for (const largura of [1440, 393]) {
        const fotos = {};
        for (const motor of ANTES ? ['agora', ANTES] : ['agora']) {
            const page = await abrirPagina(browser, { tema, largura, motor: motor === 'agora' ? undefined : motor }), tiradas = (fotos[motor] = []);
            const tirar = async (nome) => {
                await assentar(page);
                // Cursor piscando e contorno que segue o ponteiro: dependem do instante, não do motor.
                await page.evaluate(() => { document.activeElement?.blur(); document.getElementById('html-editor-hover-overlay').style.display = 'none'; });
                tiradas.push([nome, (await page.screenshot({ animations: 'disabled' })).toString('base64')]);
            };
            await selecionar(page, '.marca');
            for (const [painel, { sel, caixa, abrir, fechar }] of Object.entries(PAINEIS)) {
                await abrir(page);
                expect(await cor(page.locator(caixa)), painel).toBe(CLARO);
                await tirar(painel);
                for (const [estado, acao] of ESTADOS[painel]) { await acao(page); await tirar(`${painel}, ${estado}`); }
                await page.locator(`${sel} ${fechar}`).first().click();
            }
            await ligarEstilizacao(page);
            await selecionar(page, '#autor');
            await page.evaluate(() => document.querySelectorAll('.he-helper-section, .he-helper-section-body').forEach((el) => el.classList.add('active')));
            await tirar('lateral');
            expect(await page.locator('[data-c2f-he-tema], [data-c2f-he-barra]').count()).toBe(0);
            await page.context().close();
        }
        if (ANTES) for (const [i, [nome, png]] of fotos.agora.entries()) {
            const igual = png === fotos[ANTES][i][1] || await iguais(browser, png, fotos[ANTES][i][1]);
            if (FOTOS && !igual) for (const [q, b] of [['agora', png], ['antes', fotos[ANTES][i][1]]]) fs.writeFileSync(path.join(FOTOS, `diferente-${tema}-${largura}-${i}-${q}.png`), Buffer.from(b, 'base64'));
            expect.soft(igual, `${largura} ${nome}: imagem igual à de antes`).toBe(true);
        }
    }
});

// ===== Editor no painel =====
for (const rota of ['adicionar/', 'editar/?id=pagina-do-autor']) for (const framework of ['tailwindcss', 'fomantic-ui']) test(`painel no Escuro, ${rota.split('/')[0]}, página ${framework}: menu "+", opções, estilização e editar elemento`, async ({ browser }) => {
    const contexto = await browser.newContext({ reducedMotion: 'reduce', viewport: { width: 1440, height: 900 } }), page = await contexto.newPage();
    gestor.preferir(gestor.ligada, 901, 'dark');
    await entrar(page, gestor.ligada, 901);
    if (TROCAR) await servir(contexto, ANTES);
    if (MIN) await contexto.route((u) => /\/interface\/html-editor[\w-]*\.js$/.test(u.pathname) && !u.pathname.endsWith('.min.js'), (r) => r.fulfill({ path: path.join(RAIZ, 'gestor/assets/interface', path.basename(new URL(r.request().url()).pathname, '.js') + '.min.js'), contentType: 'text/javascript' }));
    await page.goto(`${gestor.ligada.base}/admin-paginas/${rota}`);
    await expect.poll(() => page.evaluate(() => !!document.querySelector('textarea.codemirror-html')?.nextElementSibling?.CodeMirror)).toBe(true);
    await page.evaluate(([html, fw]) => {
        const campo = document.querySelector('[name="framework_css"]');
        if (campo) { campo.value = fw; window.jQuery(campo).trigger('change'); }
        document.querySelector('textarea.codemirror-html').nextElementSibling.CodeMirror.setValue(html);
    }, [HTML, framework]);
    await page.locator('.editorHtmlVisual').first().evaluate((el) => el.dispatchEvent(new MouseEvent('mouseup', { bubbles: true, button: 0 })));
    await expect(page.locator('dialog.previsualizar')).toHaveAttribute('open', '');
    const quadro = await (await page.locator('#iframe-preview').elementHandle()).contentFrame();
    await quadro.waitForFunction(() => window.htmlEditor && document.querySelector('#foto'));
    const id = `painel-${rota.split('/')[0]}-${framework}`;
    for (const [botao, painel] of [['.html-editor-add-btn', '.html-editor-add-panel'], ['.c2f-tb-view-options', '.html-editor-view-options-panel']]) {
        await page.locator(botao).click();
        await expect(page.locator(painel)).toBeVisible();
        if (painel === '.html-editor-add-panel') { await expect(page.locator('.he-add-widget-head').first()).toBeVisible(); await page.locator('.he-add-widget-head').first().click(); }
        expect.soft(await cor(page.locator(painel)), painel).toBe(ESCURO);
        await conferir(page, painel, `${id} ${painel}`);
        await foto(page, `${id}${painel}`);
        await page.locator('#html-editor-visual-modal-titulo').click();
        await expect(page.locator(painel)).toBeHidden();
    }
    await quadro.evaluate(() => { window.htmlEditor.setViewOption('cssSidebar', true); window.htmlEditor.selectElement(document.querySelector('#autor')); });
    expect.soft(await cor(quadro.locator('#c2f-he-css-sidebar'))).toBe(ESCURO);
    await quadro.evaluate(() => document.querySelectorAll('.he-helper-section, .he-helper-section-body').forEach((el) => el.classList.add('active')));
    await conferir(quadro, '#c2f-he-css-sidebar', `${id} lateral`);
    await foto(page, `${id}-lateral`);
    await quadro.evaluate(() => window.htmlEditor.selectElement(document.querySelector('#foto')));
    await quadro.locator('.he-tb-edit').click();
    await expect(quadro.locator('#element-src')).toBeVisible();
    await conferir(quadro, '#html-editor-modal', `${id} editar elemento`);
    expect.soft(await quadro.locator('#html-editor-modal').evaluate((el) => getComputedStyle(el.matches('dialog') ? el : el.querySelector('.c2f-he-modal-box')).backgroundColor)).toBe(ESCURO);
    await foto(page, `${id}-editar`);
    await contexto.close();
});

/** Abre a prévia do painel já no tema, com a página dos incorporados. */
for (const tema of DO_CORE) test(`painel, ${nomeDoTema(tema)}: campo de código do elemento e conteúdo incorporado`, async ({ browser }) => {
    const contexto = await browser.newContext({ reducedMotion: 'reduce', viewport: { width: 1440, height: 900 } }), page = await contexto.newPage();
    gestor.preferir(gestor.ligada, 901, tema);
    await entrar(page, gestor.ligada, 901);
    if (TROCAR) await servir(contexto, ANTES);
    await page.goto(`${gestor.ligada.base}/admin-paginas/adicionar/`);
    await expect.poll(() => page.evaluate(() => !!document.querySelector('textarea.codemirror-html')?.nextElementSibling?.CodeMirror)).toBe(true);
    await page.evaluate((html) => document.querySelector('textarea.codemirror-html').nextElementSibling.CodeMirror.setValue(html), COM_EMBED);
    await page.locator('.editorHtmlVisual').first().evaluate((el) => el.dispatchEvent(new MouseEvent('mouseup', { bubbles: true, button: 0 })));
    await expect(page.locator('dialog.previsualizar')).toHaveAttribute('open', '');
    const quadro = await (await page.locator('#iframe-preview').elementHandle()).contentFrame();
    await quadro.waitForFunction(() => window.htmlEditor && document.querySelector('#emb'));
    await quadro.evaluate(() => window.htmlEditor.selectElement(document.querySelector('#emb')));
    await quadro.locator('.he-tb-edit').evaluate((el) => el.click());
    const codigo = quadro.locator('#html-editor-modal .CodeMirror:visible');
    await expect(codigo).toHaveCount(1);
    await codigo.evaluate((el) => el.CodeMirror.setValue('<!-- nota --><p class="a" title="b">Olá &amp; <b>oi</b></p>\n<style>.a > b:hover { color: #123; margin: 1px }</style>\n<script>var n = 10, s = null;</script>'));
    await conferir(quadro, '#html-editor-modal', `${tema} campo de código`);
    await foto(page, `painel-${tema}-codigo`);
    expect.soft(await cor(codigo), `${tema}: fundo do código`).toBe(tema === 'dark' ? papel(tema, 'campo-bg') : 'rgb(0, 0, 0)');
    if (tema === 'dark') await conferirSelecao(codigo, 'painel, campo de código', 1.9);
    await quadro.locator('#html-editor-modal').evaluate((el) => [...el.querySelectorAll('button')].find((b) => /cancel/i.test(b.className + b.textContent)).click());
    await quadro.evaluate(() => window.htmlEditor.openEmbedModal(document.querySelector('.conn2flow-embed-wrapper'), 'engine'));
    await expect(quadro.locator('#c2f-he-embed-engine-warning')).toBeVisible();
    await quadro.locator('#c2f-he-embed-pdfjs-options').evaluate((el) => { el.style.display = 'block'; });
    await conferir(quadro, '#c2f-he-embed-modal', `${tema} incorporado`);
    await foto(page, `painel-${tema}-embed`);
    await contexto.close();
});

test('visitante: a página pública não recebe nada do editor', async ({ browser }) => {
    const contexto = await browser.newContext(), page = await contexto.newPage();
    await page.route((url) => url.origin !== gestor.ligada.base, (rota) => rota.abort());
    const html = await (await page.goto(`${gestor.ligada.base}/`)).text();
    expect(html).toContain('Página do autor');
    expect(html).not.toMatch(/c2f-tb-|c2f-he-|c2fc-pg-t|html-editor/);
    await contexto.close();
});

test('os .min.js do editor trazem as cores das fontes', () => {
    test.skip(!MIN, 'os derivados são gerados no fechamento');
    for (const nome of ['html-editor', 'html-editor-visual-controls']) {
        const tokens = (arquivo) => [...new Set(fs.readFileSync(path.join(RAIZ, 'gestor/assets/interface', arquivo), 'utf8').match(/--c2f(?:c-pg-t|-tb)-[\w-]+/g))].sort();
        expect(tokens(`${nome}.min.js`), nome).toEqual(tokens(`${nome}.js`));
    }
});
