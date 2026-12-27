/**
 * REQ-389: telas reais do painel (tests/Fixtures/req389/tela.php) que aderem ao tema com `data-c2f-area-tema`.
 * Sem banco, sem servidor e sem o Lab: o HTML vem do PHP e os arquivos, do disco.
 *
 *   npx playwright test tests/E2E/req389-area-tema.spec.js
 * Padrão: uma tela de cada estrutura (RAPIDAS), em pt-br. O Original é protegido pelo teste unitário de mesmo nome.
 *   C2F_TELA_COMPLETA=1 roda todas as telas nos dois idiomas; use --workers.
 *   C2F_TELA_CAPTURAS=<pasta> grava as imagens. C2F_RAIZ_ANTES=<cópia do repositório> compara o Original com ela, também
 *   com o recurso desligado num projeto que redefine os tokens públicos.
 */
import { expect, test } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { assentar, contraste } from '../Fixtures/req388/contraste.js';
import { cobertura, COM_TEMA, corDoTema, CSS_TEMAS } from './apoio/temas.js';

const RAIZ = path.resolve(__dirname, '../..');
const ANTES = process.env.C2F_RAIZ_ANTES;
const capturas = process.env.C2F_TELA_CAPTURAS;
const COMPLETA = !!(process.env.C2F_TELA_COMPLETA || ANTES || capturas);
const RAPIDAS = ['admin-atualizacoes', 'admin-cron', 'admin-arquivos', 'forms-view', 'forms-submissions-view', 'perfil-usuario', 'autorizacao', 'dashboard', 'usuarios-perfis-editar', 'publisher-editar', 'galleries-editar', 'menus-editar'];
const BASE = 'http://tela.invalid';
/** Adesão própria da tela ou, nas telas de formulário, a do componente compartilhado (REQ-373). */
const ADESAO = '[data-c2f-area-tema], .interfaceFormPadrao';
const ESTILO_TEMAS = `${CSS_TEMAS}\nhtml[data-c2f-appearance="superficie"] { --c2fc-superficie: rgb(1, 2, 3); }`;

// Pelo DOM: no celular, três abas ou mais viram o seletor compacto e a aba fica oculta.
const clicar = (seletor) => (page) => page.locator(seletor).first().evaluate((el) => el.click());
const mostrar = (seletor) => (page) => page.locator(seletor).evaluateAll((els) => els.forEach((el) => el.classList.remove('hidden')));
/** Todos os painéis de aba à mostra e todos os `details` abertos. */
const abrirPaineis = (page) => page.evaluate(() => { document.querySelectorAll('[data-admin-main] .c2fc-painel-aba').forEach((el) => el.classList.add('active')); document.querySelectorAll('[data-admin-main] details').forEach((el) => { el.open = true; }); });
/** Tudo o que a tela esconde, mais um editor de código como o do editor visual. */
const abertos = async (page) => {
    await abrirPaineis(page);
    await page.evaluate(() => { document.querySelectorAll('[data-admin-main] .hidden:not([data-c2f-modal], [data-c2f-modal] *)').forEach((el) => el.classList.remove('hidden')); document.querySelectorAll('.modelos-container [id^="modelos-"]').forEach((el) => { el.style.display = ''; }); const caixa = document.createElement('div'); document.querySelector('.interfaceFormPadrao').append(caixa); window.CodeMirror(caixa, { value: '<p class="a">a</p>\n<br>', mode: 'htmlmixed', theme: 'tomorrow-night-bright', lineNumbers: true }); });
};
const esvaziar = (seletor, classe) => (page) => page.locator(seletor).evaluate((el, c) => { el.innerHTML = `<div class="${c}">a</div>`; }, classe);
/** Aba de widgets em edição, com as classes que o dashboard.js escreve (dashboard.js, `renderWidgets`). */
const painelEmEdicao = (page) => page.evaluate(() => {
    document.querySelectorAll('.dashboard-tab-panel').forEach((el) => el.classList.toggle('hidden', el.id !== 'dashboard-tab-widgets'));
    const grade = document.querySelector('#dashboard-widgets-grid');
    grade.classList.add('is-editing', 'is-interacting');
    grade.innerHTML = `<div class="dashboard-widget-card is-resizing flex flex-col overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm"><div class="dashboard-widget-card-header flex min-w-0 items-center gap-2 border-b border-slate-100 px-4 py-3"><span class="dashboard-widget-title">a</span></div>
        <div class="dashboard-widget-card-body"><iframe class="dashboard-widget-frame" srcdoc="<style>p{color:rgb(1,2,3);background:rgb(4,5,6)}</style><p>a</p>"></iframe></div><button type="button" class="dashboard-widget-resize-handle" aria-label="a"></button></div><div class="dashboard-board-ghost" style="height:80px"></div>`;
    document.querySelector('#dashboard-options').open = true;
});
/** módulo, página, estados (nome: ação que o abre). */
const TELAS = [
    ['admin-atualizacoes', 'admin-atualizacoes', { log: async (page) => { await mostrar('.fallback-log, #atualizacoes-progress-bar')(page); await page.locator('.fallback-log').evaluate((el) => { el.textContent = 'ok'; }); await page.locator('.upd-mode-btn').first().click(); await page.locator('details summary').click(); },
        automatico: clicar('[data-c2f-aba="automatico"]'), choques: clicar('[data-c2f-aba="choques"]') }],
    ['admin-atualizacoes', 'admin-atualizacoes-detalhe', { mescla: mostrar('[data-choque-mescla]') }],
    ['admin-environment', 'admin-environment', { usuario: clicar('[data-tab="usuario"]'), email: clicar('[data-tab="email"]'), linguagem: clicar('[data-tab="linguagem"]'), paypal: clicar('[data-tab="paypal"]'), api: clicar('[data-tab="api"]') }],
    ['admin-cron', 'admin-cron', { edicao: clicar('[data-acao="edit"]'), saida: clicar('[data-acao="logs"]') }],
    ['admin-comunicacao', 'admin-comunicacao', { config: clicar('[data-aba="config"]'), mensagem: (page) => page.locator('#com-modal').evaluate((el) => el.showModal()) }],
    ['admin-auditoria', 'admin-auditoria', { detalhe: async (page) => {
        await mostrar('#aud-tabela, #aud-diferenca-vazia')(page);
        await page.locator('#aud-corpo').evaluate((el) => { el.innerHTML = ['ativo', 'recusado', 'inativo'].map((s) => `<tr><td>a</td><td colspan="6"><span class="c2fc-selo c2fc-selo-${s}">a</span></td><td class="text-right"><button type="button" class="c2fc-botao c2fc-botao-pequeno">a</button></td></tr>`).join(''); });
        await page.locator('#aud-modal').evaluate((el) => { el.querySelectorAll('dl').forEach((dl) => { dl.innerHTML = '<div><dt class="c2fc-campo-rotulo">a</dt><dd class="m-0 break-words">b</dd></div>'; }); el.showModal(); });
    } }],
    ['admin-arquivos', 'admin-arquivos', { selecao: async (page) => { await page.locator('.c2f-sel').nth(1).check(); await mostrar('#c2f-move-bar, #c2f-usage, #c2f-pick-tray, #c2f-thumbs-bar')(page); await page.locator('details summary').click(); } }],
    ['admin-arquivos', 'admin-arquivos-adicionar', { envio: async (page) => { await mostrar('.fileButtonsAll, .fileWaitAll, .fileProgressAll, .filesHeader')(page); } }],
    ['variables', 'variables', {}],
    ['admin-ia', 'admin-ia-listar', {}],
    ['admin-ia', 'admin-ia-adicionar', { oculto: mostrar('form .hidden, form [hidden]') }],
    ['admin-ia', 'admin-ia-editar', { oculto: mostrar('section .hidden') }],
    ['admin-plugins', 'admin-plugins-teste', {}],
    ['admin-plugins', 'admin-plugins-executar', { progresso: mostrar('#admin-plugins-exec-root .hidden') }],
    ['forms', 'forms-view', { informacoes: abrirPaineis }],
    ['forms-search', 'forms-search-view', { informacoes: abrirPaineis }],
    ['forms-submissions', 'forms-submissions-view', { respostas: clicar('[data-c2f-aba="submission-replies"]'), json: clicar('[data-c2f-aba="submission-json"]') }],
    ['perfil-usuario', 'Area-restrita', { erro: mostrar('[data-c2f-form-erros]') }],
    ['perfil-usuario', 'perfil-usuario', { seguranca: clicar('#perfil-aba-seguranca'), sessoes: clicar('#perfil-aba-sessoes'), tokens: clicar('#perfil-aba-api-tokens'), personalizacoes: clicar('#perfil-aba-personalizacoes'), dialogo: (page) => page.locator('[data-perfil-excluir-dialogo]').evaluate((el) => el.showModal()) }],
    ...['adicionar', 'editar'].map((s) => ['usuarios-perfis', `usuarios-perfis-${s}`, { sugestoes: (page) => page.locator('#pagina-inicial-suggestions').evaluate((el) => { el.hidden = false; el.innerHTML = '<div class="item">a</div><div class="item disabled">b</div>'; }) }]),
    ['dashboard', 'autorizacao', {}],
    ['dashboard', 'dashboard', { edicao: painelEmEdicao, pacote: (page) => page.locator('[data-demo-package]').evaluate((el) => { el.querySelectorAll('[hidden]').forEach((n) => { n.hidden = false; }); el.showModal(); }),
        dialogoArquivos: (page) => page.locator('dialog.iframePagina').evaluate((el) => el.showModal()),
        ...Object.fromEntries(['image-picker', 'widgets-layouts-modal', 'widget-config-modal', 'widgets-modal'].map((id) => [`dialogo-${id}`, mostrar(`#dashboard-${id}`)])) }],
    ...[['forms', 'adicionar clonar editar'], ['forms-search', 'adicionar clonar editar'], ['cookie-consent', 'adicionar clonar editar'], ['pages-index', 'adicionar clonar editar'], ['publisher-highlights', 'adicionar clonar editar'], ['publisher-index', 'adicionar clonar editar'], ['modulos-grupos', 'adicionar clonar editar'],
        ['admin-componentes', 'adicionar editar'], ['admin-layouts', 'adicionar editar'], ['admin-paginas', 'adicionar clonar editar'], ['admin-templates', 'adicionar clonar editar'], ['publisher', 'editar'], ['admin-plugins', 'adicionar editar'], ['admin-categorias', 'adicionar-filho'], ['publisher-pages', 'adicionar clonar editar']]
        .flatMap(([m, s]) => s.split(' ').map((sufixo) => [m, `${m}-${sufixo}`, { abertos }])),
    ...['adicionar', 'clonar', 'editar'].flatMap((s) => [
        ['menus', `menus-${s}`, { abertos, vazio: esvaziar('#menu-tree', 'menu-tree-empty'), arraste: (page) => page.locator('#menu-tree').evaluate((el) => { el.querySelector('.menu-tree-row').classList.add('selected'); el.insertAdjacentHTML('beforeend', '<div class="menu-tree-placeholder"><span class="ph-text">1</span></div>'); }) }],
        ['galleries', `galleries-${s}`, { abertos, vazio: esvaziar('#gallery-items', 'gallery-empty') }],
    ]),
];

test.use({ trace: 'off', contextOptions: { reducedMotion: 'reduce' }, viewport: { width: 1440, height: 900 } });
test.describe.configure({ mode: 'parallel', timeout: 600_000 });

const php = (raiz, ...args) => execFileSync('php', ['-d', 'display_errors=stderr', path.join(RAIZ, 'tests/Fixtures/req389/tela.php'), ...args], { encoding: 'utf8', maxBuffer: 1e8, env: { ...process.env, C2F_RAIZ: raiz } });
let tailwind;
test.beforeAll(() => { tailwind = php(RAIZ, 'tailwind'); });

const TIPOS = { '.css': 'text/css', '.js': 'text/javascript', '.png': 'image/png', '.svg': 'image/svg+xml' };
/** Abre a tela. `folha`: CSS compilado no lugar do gerado agora. */
async function abrir(page, modulo, pagina, { idioma = 'pt-br', raiz = RAIZ, folha = tailwind } = {}) {
    const html = php(raiz, idioma, modulo, pagina);
    await page.unrouteAll();
    await page.route('**/*', (rota) => {
        const { pathname, origin } = new URL(rota.request().url());
        if (origin !== BASE) return rota.abort();
        if (pathname === '/') return rota.fulfill({ contentType: 'text/html; charset=utf-8', body: html });
        if (pathname === '/_galeria/tailwind.css') return rota.fulfill({ contentType: 'text/css', body: folha });
        const arquivo = pathname.startsWith('/_galeria/') ? `tests/Fixtures/req388/${pathname.slice(10)}` : pathname.startsWith('/_modulo/') ? `gestor/modulos/${pathname.slice(9)}` : `gestor/assets${pathname}`;
        const caminho = path.join(raiz, arquivo);
        return fs.existsSync(caminho) ? rota.fulfill({ contentType: TIPOS[path.extname(caminho)] ?? 'application/octet-stream', body: fs.readFileSync(caminho) }) : rota.fulfill({ status: 404 });
    });
    await page.goto(`${BASE}/`);
    await expect(page.locator('html')).toHaveAttribute('data-galeria-pronta', '1');
    await page.addStyleTag({ content: ESTILO_TEMAS });
}
const aplicar = (page, tema) => page.evaluate((t) => (t ? document.documentElement.setAttribute('data-c2f-appearance', t) : document.documentElement.removeAttribute('data-c2f-appearance')), tema);

/** Estilo visual de cada elemento e dos pseudoelementos. */
function fotografar() {
    const props = ['color', 'background-color', 'background-image', 'border-top-color', 'border-right-color', 'border-bottom-color', 'border-left-color', 'border-top-left-radius', 'border-bottom-right-radius', 'border-top-width',
        'box-shadow', 'outline-color', 'outline-style', 'opacity', 'fill', 'stroke', 'accent-color', 'display', 'width', 'height', 'font-size', 'font-weight', 'text-decoration-color'];
    return [...document.body.querySelectorAll('*')].map((el) => [el, el.checkVisibility()]).flatMap(([el, visivel]) => ['', '::before', '::after', '::placeholder', '::backdrop'].map((pseudo) => {
        const s = getComputedStyle(el, pseudo || null);
        if (pseudo && pseudo !== '::placeholder' && pseudo !== '::backdrop' && s.content === 'none') return '';
        // Dentro de `details` fechado a medida depende de o navegador já ter calculado o bloco.
        return `${el.tagName}.${el.getAttribute('class') || ''}${pseudo}\t${props.filter((p) => visivel || !/^(width|height)$/.test(p)).map((p) => s.getPropertyValue(p)).join('|')}`;
    }));
}
const foto = async (page) => { await assentar(page); return page.evaluate(fotografar); };

/** Elemento visível com utility de cor que continua igual à do Original: a cor que o tema não alcançou. */
async function ilhas(page, tema, original) {
    const ler = () => page.evaluate(() => [...document.querySelectorAll('[data-admin-main] *')].filter((el) => el.checkVisibility()).map((el) => {
        const s = getComputedStyle(el), classe = el.getAttribute('class') || '';
        const usa = (re) => re.test(classe);
        const saida = [];
        if (usa(/(^|\s)text-(slate-[4-9]00|sky-[6-8]00)/)) saida.push(['texto', s.color]);
        // `.c2fc-botao` pinta o próprio fundo por cima da utility.
        if (usa(/(^|\s)bg-(slate-(50|100|200|300)|sky-[67]00)(\s|$)/) && !el.matches('.c2fc-botao')) saida.push(['fundo', s.backgroundColor]);
        // Faixa e painel de abas são controles compartilhados: leem --c2fc-borda-base direto, e um tema pode não mudá-lo.
        if (usa(/(^|\s)border-(slate-(200|300)|sky-[67]00)/) && !el.matches('.c2fc-abas-lista, .c2fc-painel-aba') && parseFloat(s.borderTopWidth || 0) + parseFloat(s.borderBottomWidth || 0) > 0) saida.push(['borda', parseFloat(s.borderBottomWidth) ? s.borderBottomColor : s.borderTopColor]);
        // De propósito com a cor do Tailwind: informação e fundo escuro.
        return el.closest('.bg-sky-50:not(.border-sky-600), .bg-slate-900, .bg-slate-950, [data-c2f-area-tema=nao]') ? [] : saida.filter(([, cor]) => cor !== 'rgba(0, 0, 0, 0)').map(([papel, cor]) => [papel, cor, classe.slice(0, 90)]);
    }));
    // As cores do Original são as mesmas para todos os temas do estado: lê uma vez.
    if (!original.lido) {
        await aplicar(page, 'original');
        await assentar(page);
        original.lido = await ler();
    }
    const a = original.lido;
    await aplicar(page, tema);
    await assentar(page);
    const b = await ler();
    expect(b.map((l) => l.length)).toEqual(a.map((l) => l.length));
    return [...new Set(a.flatMap((lista, i) => lista.filter(([papel, cor], n) => cor === b[i][n][1] && !corDoTema(tema, papel, cor)).map(([papel, , classe]) => `${papel}: ${classe}`)))];
}

/** Fundo branco da tela que não vira a superfície de um tema em que ela não é branca. Iframe, imagem e área de fora ficam brancos. */
async function brancos(page) {
    const ler = () => page.evaluate(() => [...document.querySelectorAll('[data-admin-main] :is(.bg-white, .c2f-filter-accordion)')].map((el) => getComputedStyle(el).backgroundColor));
    await aplicar(page, 'original');
    await assentar(page);
    const antes = await ler();
    await aplicar(page, 'superficie');
    await assentar(page);
    // Quem já não era branco no Original (item selecionado) não conta; nem o oculto, cuja transição o navegador não termina.
    return page.evaluate((antes) => [...document.querySelectorAll('[data-admin-main] :is(.bg-white, .c2f-filter-accordion)')]
        .filter((el, i) => el.checkVisibility() && antes[i] === 'rgb(255, 255, 255)' && (getComputedStyle(el).backgroundColor === 'rgb(1, 2, 3)') === el.matches('iframe, img, [data-c2f-area-tema="nao"], [data-c2f-area-tema="nao"] *')).map((el) => `${el.tagName} ${el.className}`), antes);
}

for (const [modulo, pagina, estados] of COMPLETA ? TELAS : TELAS.filter(([, p]) => RAPIDAS.includes(p))) {
    test(`${pagina}: Original igual com e sem o atributo; temas cobrem a tela e passam no contraste`, async ({ page }) => {
        const medidos = cobertura(pagina);
        for (const idioma of COMPLETA ? ['pt-br', 'en'] : ['pt-br']) {
            await abrir(page, modulo, pagina, { idioma });
            expect(await page.locator('[data-admin-main]').locator(ADESAO).count()).toBeGreaterThan(0);
            for (const [nome, acao] of [['inicial', () => {}], ...Object.entries(estados)]) {
                if (nome !== 'inicial') { await page.reload(); await expect(page.locator('html')).toHaveAttribute('data-galeria-pronta', '1'); await page.addStyleTag({ content: ESTILO_TEMAS }); }
                await acao(page);
                await page.mouse.move(0, 0);
                for (const tema of COMPLETA ? [null, 'original'] : [null]) {
                    await aplicar(page, tema);
                    const com = await foto(page);
                    const marcas = await page.evaluateHandle(() => [...document.querySelectorAll('[data-c2f-area-tema]')].map((el) => { const valor = el.getAttribute('data-c2f-area-tema'); el.removeAttribute('data-c2f-area-tema'); return [el, valor]; }));
                    const sem = await foto(page);
                    await marcas.evaluate((els) => els.forEach(([el, valor]) => el.setAttribute('data-c2f-area-tema', valor)));
                    expect(com.length).toBeGreaterThan(200);
                    expect(com.filter((v, i) => v !== sem[i]), `${idioma} ${nome} ${tema}`).toEqual([]);
                }
                const original = {};
                for (const tema of COM_TEMA) {
                    expect(await ilhas(page, tema, original), `${idioma} ${nome} ${tema}: sem a cor do tema`).toEqual([]);
                    const medida = await contraste(page);
                    expect(medida.texto).toBeGreaterThan(5);
                    expect([medida.semMedida, medida.falhas], `${idioma} ${nome} ${tema}: sem medida, contraste`).toEqual([0, []]);
                    medidos.anotar(tema);
                }
                expect(await brancos(page), `${idioma} ${nome}: fundo branco fora da superfície`).toEqual([]);
                if (capturas) {
                    for (const [largura, altura] of [[1440, 900], [393, 852]]) {
                        await page.setViewportSize({ width: largura, height: altura });
                        if (largura < 1024) await page.locator('[data-admin-fechar]').first().evaluate((el) => el.click());
                        await page.evaluate(() => window.scrollTo(0, 0));
                        for (const tema of idioma === 'pt-br' ? ['original', ...COM_TEMA] : ['classic']) {
                            await aplicar(page, tema);
                            await assentar(page);
                            await page.screenshot({ path: path.join(capturas, `${pagina}-${nome}-${tema.replace(':', '-')}-${idioma}-${largura}.png`), fullPage: !/edicao|saida|mensagem|dialogo/.test(nome) });
                        }
                    }
                    await page.setViewportSize({ width: 1440, height: 900 });
                }
            }
        }
        medidos.cobrar();
    });
}

/** Projeto que redefine os tokens públicos e não liga o recurso: toda cor e todo raio diferentes do padrão. */
const PROJETO = 'desligado, tokens do projeto';
const TOKENS_DO_PROJETO = `:root { ${[...fs.readFileSync(path.join(RAIZ, 'gestor/assets/interface/controles.css'), 'utf8').match(/^:root\s*\{[^}]*\}/m)[0].matchAll(/(--c2fc-(?!pg-|texto|altura)[\w-]+)\s*:\s*([^;]+);/g)]
    .map(([, nome, valor], i) => `${nome}: ${/^#|^rgb/.test(valor) ? `rgb(${i + 1}, 90, 40)` : /raio/.test(nome) ? '3px' : valor}`).join('; ')} }`;

for (const [modulo, pagina, estados] of ANTES ? TELAS : []) test(`Original idêntico ao da cópia de antes: ${pagina}`, async ({ page }) => {
    test.setTimeout(900_000);
    const medidas = [];
    for (const idioma of ['pt-br', 'en']) for (const largura of [1440, 393]) for (const tema of [null, 'original', PROJETO]) {
        await page.setViewportSize({ width: largura, height: 900 });
        const fotos = [];
        for (const raiz of [ANTES, RAIZ]) {
            await abrir(page, modulo, pagina, { idioma, raiz });
            const preparar = async () => { await aplicar(page, tema === PROJETO ? null : tema); if (tema === PROJETO) await page.addStyleTag({ content: TOKENS_DO_PROJETO }); };
            await preparar();
            const partes = [await foto(page)];
            for (const acao of Object.values(estados)) { await page.reload(); await expect(page.locator('html')).toHaveAttribute('data-galeria-pronta', '1'); await preparar(); await acao(page); await page.mouse.move(0, 0); partes.push(await foto(page)); }
            fotos.push(partes.flat());
        }
        const diferentes = fotos[0].filter((v, i) => v !== fotos[1][i]);
        medidas.push({ pagina, idioma, largura, tema: tema ?? 'desligado', medidos: fotos[0].length, diferentes: diferentes.length });
        const nomes = fotos.map((f) => f.map((v) => v.split('\t')[0]));
        expect(nomes[1].filter((v, i) => v !== nomes[0][i]).slice(0, 3), `${pagina} ${idioma} ${largura}: elementos`).toEqual([]);
        expect(fotos[1].length).toBe(fotos[0].length);
        expect(diferentes.slice(0, 5), `${pagina} ${idioma} ${largura} ${tema}`).toEqual([]);
    }
    if (capturas) fs.writeFileSync(path.join(capturas, `original-antes-depois-${pagina}.json`), JSON.stringify(medidas, null, 1));
});

const cor = (alvo, prop = 'background-color') => alvo.evaluate((el, p) => getComputedStyle(el).getPropertyValue(p), prop);
const provar = (page, html) => page.locator('[data-c2f-area-tema]').first().evaluate((el, h) => { el.insertAdjacentHTML('afterbegin', `<div id="prova">${h}</div>`); }, html);

test('papéis: estado, informação, fundo escuro, campo e área de fora', async ({ page }) => {
    await abrir(page, 'admin-cron', 'admin-cron');
    // Tema com superfície e texto diferentes do branco e do preto, para a prova não passar por coincidência.
    await page.addStyleTag({ content: 'html[data-c2f-appearance="prova"] { --c2fc-superficie: rgb(1, 2, 3); --c2fc-tx-forte: rgb(4, 5, 6); --c2fc-tx-3: rgb(7, 8, 9); --c2fc-selecao: rgb(10, 11, 12); --c2fc-campo-borda: rgb(13, 14, 15); --c2fc-acao: rgb(16, 17, 18); --c2fc-acao-escuro: rgb(19, 20, 21); --c2fc-sobreposicao: rgb(22, 23, 24); --c2fc-acao-texto: rgb(25, 26, 27); }' });
    await provar(page, `<div id="estado" class="border border-slate-300 bg-white text-slate-500">a</div><div id="info" class="bg-sky-50 text-sky-800">a</div>
        <pre id="log" class="bg-slate-900 text-slate-100">a</pre><input id="campo" class="border border-slate-300"><input id="caixa" type="checkbox"><input id="caixa-perigo" type="checkbox" class="accent-red-600"><div class="bg-white"><button id="botao" class="bg-sky-600 text-white">a</button></div>
        <iframe id="quadro" class="bg-white"></iframe><div id="autor" data-c2f-area-tema="nao" class="bg-white text-slate-500"><p id="autor-filho" class="bg-white text-slate-900">a</p><input id="autor-campo" class="border border-slate-300"></div>`);
    const no = (id) => page.locator(`#${id}`);
    const fixos = async () => [await cor(no('info')), await cor(no('info'), 'color'), await cor(no('log')), await cor(no('log'), 'color'), await cor(no('quadro')), await cor(no('autor')), await cor(no('autor'), 'color'), await cor(no('autor-filho')),
        await cor(no('autor-filho'), 'color'), await cor(no('autor-campo'), 'border-top-color'), await cor(no('botao'), 'color'), await cor(no('caixa-perigo'), 'accent-color')];
    await aplicar(page, 'original');
    const antes = await fixos();
    await aplicar(page, 'prova');
    expect(await fixos()).toEqual(antes);
    expect([await cor(no('estado')), await cor(no('estado'), 'color')]).toEqual(['rgb(1, 2, 3)', 'rgb(7, 8, 9)']);
    expect(await cor(no('campo'), 'border-top-color')).toBe('rgb(13, 14, 15)');
    expect(await cor(no('botao'))).toBe('rgb(16, 17, 18)');
    expect(await cor(no('caixa'), 'accent-color')).toBe('rgb(16, 17, 18)');
    // Fundo do diálogo é sobreposição; o título dentro dele continua texto.
    await clicar('[data-acao="edit"]')(page);
    expect(await cor(page.locator('#cron-modal'))).toMatch(/^(oklab|color)\(.*\/ 0\.5\)$/);
    const fundo = await cor(page.locator('#cron-modal'));
    await page.addStyleTag({ content: 'html[data-c2f-appearance="prova"] { --c2fc-sobreposicao: rgb(200, 0, 0); }' });
    expect(await cor(page.locator('#cron-modal'))).not.toBe(fundo);
    expect(await cor(page.locator('#cron-modal-titulo'), 'color')).toBe('rgb(4, 5, 6)');
    // O mesmo elemento, com a classe trocada por JS, muda de papel sem outro ajuste.
    await no('estado').evaluate((el) => { el.className = 'border border-sky-600 bg-sky-50 text-sky-800'; });
    expect([await cor(no('estado')), await cor(no('estado'), 'color')]).toEqual(['rgb(10, 11, 12)', 'rgb(25, 26, 27)']);
});

test('botão de ação cinza: no hover com tema ativo, fundo cheio e ícone branco legível', async ({ page }) => {
    await abrir(page, 'admin-cron', 'admin-cron');
    await provar(page, '<button id="grey" class="c2fc-acao c2fc-cor-grey">a</button> <button id="black" class="c2fc-acao c2fc-cor-black">a</button>');
    await page.addStyleTag({ content: '.c2fc-acao { transition: none !important; }' });
    for (const tema of ['original', ...COM_TEMA]) {
        await aplicar(page, tema);
        for (const id of ['grey', 'black']) {
            const botao = page.locator(`#${id}`);
            await page.mouse.move(0, 0);
            const repouso = await cor(botao);
            await botao.hover();
            expect(await cor(botao, 'color'), `${tema} ${id}`).toBe('rgb(255, 255, 255)');
            expect(await cor(botao), `${tema} ${id}`).not.toBe(repouso);
            // O Original tem contrastes baixos herdados no resto da tela.
            if (tema !== 'original') expect((await contraste(page)).falhas, `${tema} ${id}`).toEqual([]);
        }
    }
});

test('CSS já compilado de um projeto recebe o tema sem recompilar', async ({ page }) => {
    const folha = fs.readFileSync(path.join(RAIZ, 'gestor/modulos/admin-cron/resources/pt-br/pages/admin-cron/admin-cron.precompiled.css'), 'utf8');
    expect(folha).not.toContain('area-tema');
    await abrir(page, 'admin-cron', 'admin-cron', { folha });
    const titulo = page.locator('#admin-cron-painel table .font-medium').first(), cartao = page.locator('#admin-cron-painel section > div').first();
    await aplicar(page, 'classic');
    expect([await cor(titulo, 'color'), await cor(cartao, 'border-top-color')]).toEqual(['rgb(44, 62, 80)', 'rgb(222, 226, 230)']);
    await page.locator('#admin-cron-painel').evaluate((el) => el.removeAttribute('data-c2f-area-tema'));
    expect(await cor(titulo, 'color')).not.toBe('rgb(44, 62, 80)');
});

test('Clássico no celular: menu fechado não deixa sombra na borda; aberto mantém a sombra', async ({ page }) => {
    await page.setViewportSize({ width: 393, height: 852 });
    await abrir(page, 'variables', 'variables');
    await aplicar(page, 'classic');
    const menu = page.locator('[data-admin-sidebar]');
    expect(await cor(menu, 'box-shadow')).toBe('none');
    await page.locator('[data-admin-abrir]').filter({ visible: true }).first().click();
    expect(await cor(menu, 'box-shadow')).not.toBe('none');
});
