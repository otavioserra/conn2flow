/**
 * REQ-445 (BL-107): movimento reduzido na casca do painel, menu recolhido fora do teclado, foco à vista sob a barra do topo,
 * contraste dos avisos de lista vazia, tela muito estreita com texto ampliado e preferências que não se atropelam.
 * Gestor real sobre SQLite (tests/E2E/apoio/gestor-sqlite.js).
 *
 *   npx playwright test tests/E2E/req445-acessibilidade.spec.js --reporter=line
 */
import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { assentar, contraste } from '../Fixtures/req388/contraste.js';
import { entrar, NAVEGADOR, subirGestor } from './apoio/gestor-sqlite.js';
import { DO_CORE } from './apoio/temas.js';

test.use({ ...NAVEGADOR, trace: 'off', viewport: { width: 1280, height: 800 } });
test.describe.configure({ timeout: 120_000 });

const CONTA = 901, MENU = '[data-admin-sidebar]';
const banco = (acao, l, ...resto) => execFileSync('php', ['tests/Fixtures/req445-acessibilidade/banco.php', acao, l.banco, ...resto.map(String)], { encoding: 'utf8' });
const preferencias = (l) => JSON.parse(banco('preferencias', l, CONTA));
let gestor;
test.beforeAll(async () => {
    gestor = await subirGestor();
    for (const l of [gestor.ligada, gestor.desligada]) banco('fontes', l);
});
test.afterAll(() => gestor?.parar());
test.beforeEach(() => {
    for (const l of [gestor.ligada, gestor.desligada]) for (const c of ['admin_appearance', 'ui_reduzir_animacoes', 'ui_escala_texto', 'ui_contraste_elevado', 'admin_content_width', 'dashboard_densidade', 'dashboard_widgets_modo', 'editbar_ativa']) gestor.preferir(l, CONTA, null, c);
});

/** Quantas posições (ou alturas) diferentes o elemento assume, quadro a quadro, depois da ação. Instantâneo dá no máximo 2. */
const posicoes = (page, seletor, medida, acao) => page.evaluate(async ([s, m, a]) => {
    const ler = () => { const e = document.querySelector(s); return e ? Math.round(m === 'left' ? e.getBoundingClientRect().left : e.offsetHeight) : null; };
    const vistas = new Set([ler()]), fim = performance.now() + 500;
    document.querySelector(a).click();
    while (performance.now() < fim) { vistas.add(ler()); await new Promise(requestAnimationFrame); }
    return vistas.size;
}, [seletor, medida, acao]);
/** O que ainda se move por CSS na casca: transição ou animação com duração, fora dos giros de carregamento. */
const moveis = (page) => page.evaluate(() => [...document.querySelectorAll('#c2f-admin-shell *')].filter((e) => {
    if (e.matches('.animate-spin, .c2fc-giro, .loading')) return false;
    const s = getComputedStyle(e);
    return s.transitionDuration.split(', ').some((d) => parseFloat(d) > 0.02) || (s.animationName !== 'none' && parseFloat(s.animationDuration) > 0.02);
}).map((e) => `${e.tagName}.${(e.getAttribute('class') || '').slice(0, 60)}`));

for (const [origem, sistema, preferencia] of [['nenhuma', 'no-preference', null], ['preferência do usuário', 'no-preference', '1'], ['sistema', 'reduce', null]]) {
    test(`movimento reduzido na casca: ${origem}`, async ({ browser }) => {
        const l = gestor.ligada, reduz = origem !== 'nenhuma', contexto = await browser.newContext({ reducedMotion: sistema, viewport: { width: 1280, height: 800 } }), page = await contexto.newPage();
        const conferir = (n, oque) => (reduz ? expect(n, oque).toBeLessThanOrEqual(2) : expect(n, oque).toBeGreaterThan(4));
        await entrar(page, l, CONTA);
        gestor.preferir(l, CONTA, preferencia, 'ui_reduzir_animacoes');
        for (const tela of ['dashboard/', 'admin-atualizacoes/', 'admin-arquivos/adicionar/']) {
            await page.goto(`${l.base}/${tela}`, { waitUntil: 'load' });
            const achados = await moveis(page);
            if (reduz) expect(achados, tela).toEqual([]); else expect(achados.length, tela).toBeGreaterThan(0);
        }
        // Os giros de carregamento continuam: são eles que dizem que algo está em andamento.
        // `c2f-andamento` é a marca neutra para o indicador de um módulo; `loader` é o do Fomantic, que gira no ::after.
        const voltas = await page.evaluate(() => {
            document.querySelector('[data-admin-main]').insertAdjacentHTML('beforeend', '<style>.r445, .r445-depois::after { content: ""; animation: spin 1s linear infinite; }</style>'
                + '<i class="r445 animate-spin"></i><i class="ui loader r445-depois"></i><i class="r445 animate-pulse c2f-andamento"></i><i class="c2f-andamento"><b class="r445"></b></i><i class="r445 animate-pulse"></i>');
            return [...document.querySelectorAll('.r445, .r445-depois')].map((e) => getComputedStyle(e, e.matches('.r445') ? null : '::after').animationIterationCount);
        });
        expect(voltas).toEqual(['infinite', 'infinite', 'infinite', 'infinite', reduz ? '1' : 'infinite']);
        // Faixa do envio fora da casca, como numa janela embutida: parada, inteira e esmaecida.
        const faixa = await page.evaluate(() => {
            document.body.insertAdjacentHTML('beforeend', '<div class="c2f-progress c2f-progress-indeterminate" style="width:200px"><div class="c2f-progress-track"><div class="bar"></div></div></div>');
            const b = document.body.lastElementChild.querySelector('.bar'), s = getComputedStyle(b);
            return [s.animationName, s.opacity, b.offsetWidth === b.parentElement.clientWidth];
        });
        expect(faixa).toEqual(reduz ? ['none', '0.5', true] : ['c2f-upload-vaivem', '1', false]);
        conferir(await posicoes(page, MENU, 'left', '[data-admin-fechar]'), 'fechar o menu');
        conferir(await posicoes(page, MENU, 'left', '[data-admin-abrir]'), 'abrir o menu');
        // jQuery: a condição de exibição do menu abre por slideDown.
        await page.goto(`${l.base}/menus/adicionar/`, { waitUntil: 'load' });
        await page.evaluate(() => { const s = [...document.querySelectorAll('select')].find((x) => [...x.options].some((o) => o.value === 'condicional')); s.value = 'condicional'; jQuery(s).trigger('change'); });
        await expect(page.locator('#btn-add-condition')).toBeAttached();
        conferir(await posicoes(page, '#menu-condition-form', 'offsetHeight', '#btn-add-condition'), 'jQuery');
        await expect(page.locator('#menu-condition-form')).toBeVisible();
        // Nada fica preso à espera de um fim de transição: a paleta e a confirmação de exclusão abrem e fecham.
        await page.keyboard.press('Control+k');
        await expect(page.locator('dialog.c2fc-paleta')).toBeVisible();
        await page.keyboard.press('Escape');
        await expect(page.locator('dialog.c2fc-paleta')).toBeHidden();
        const escolha = page.evaluate(() => window.c2fControles.dialogo.confirmar({ titulo: 'a', mensagem: 'b' }).then(String, String));
        await expect(page.locator('.c2fc-overlay')).toBeVisible();
        await page.keyboard.press('Escape');
        expect(await escolha).toBe('false');
        await expect(page.locator('.c2fc-overlay')).toHaveCount(0);
        await contexto.close();
    });
}

for (const [origem, sistema, preferencia] of [['preferência do usuário', 'no-preference', '1'], ['sistema', 'reduce', null]]) {
    test(`trocar o tema com movimento reduzido já deixa as cores do novo: ${origem}`, async ({ browser }) => {
        const l = gestor.ligada, contexto = await browser.newContext({ reducedMotion: sistema, viewport: { width: 393, height: 852 } }), page = await contexto.newPage(), atrasadas = [];
        await entrar(page, l, CONTA);
        gestor.preferir(l, CONTA, preferencia, 'ui_reduzir_animacoes');
        for (const tela of ['perfil-usuario/', 'admin-categorias/adicionar/', 'admin-atualizacoes/']) {
            await page.goto(`${l.base}/${tela}`, { waitUntil: 'load' });
            await assentar(page);
            for (const tema of [...DO_CORE, 'original', ...DO_CORE.toReversed(), 'original']) atrasadas.push(...await page.evaluate(async ([t, onde]) => {
                const pecas = [...document.body.querySelectorAll('*')].filter((e) => e.checkVisibility() && !e.closest('.c2fc-giro, .loading'));
                const cores = () => pecas.map((e) => { const s = getComputedStyle(e); return [s.color, s.backgroundColor, s.borderTopColor].join('|'); });
                document.documentElement.dataset.c2fAppearance = t;
                const logo = cores();
                await new Promise((fim) => setTimeout(fim, 400));
                return cores().flatMap((c, i) => (c === logo[i] ? [] : [`${onde} ${t}: ${pecas[i].tagName}.${(pecas[i].getAttribute('class') || '').slice(0, 50)} ${logo[i]} depois ${c}`]));
            }, [tema, tela]));
        }
        expect(atrasadas).toEqual([]);
        await contexto.close();
    });
}

test('a preferência ligada na tela vale na hora, também para o jQuery', async ({ page }) => {
    const l = gestor.desligada;
    await entrar(page, l, CONTA);
    await page.goto(`${l.base}/perfil-usuario/?aba=personalizacoes`, { waitUntil: 'load' });
    for (const ligado of [true, false]) {
        const gravou = page.waitForResponse((r) => r.request().postData()?.includes('ui_reduzir_animacoes'));
        await page.locator('#perfil-pref-ui_reduzir_animacoes').focus();
        await page.keyboard.press('Space');
        await gravou;
        await expect.poll(() => page.evaluate(() => !!jQuery.fx.off)).toBe(ligado);
        expect((await moveis(page)).length > 0).toBe(!ligado);
    }
});

for (const [largura, recolhido] of [[390, false], [1280, true]]) {
    test(`menu recolhido fora do Tab, foco e Esc a ${largura} px`, async ({ page }) => {
        const l = gestor.ligada;
        await page.setViewportSize({ width: largura, height: 800 });
        await entrar(page, l, CONTA);
        await page.evaluate((v) => localStorage.setItem('gestor-menu-closed', String(v)), recolhido);
        await page.goto(`${l.base}/admin-categorias/`, { waitUntil: 'load' });
        const noMenu = () => page.evaluate((m) => !!document.activeElement.closest(m), MENU);
        const contar = async (n) => { let dentro = 0; for (let i = 0; i < n; i++) { await page.keyboard.press('Tab'); if (await noMenu()) dentro++; } return dentro; };
        expect(await contar(12)).toBe(0);
        await page.locator('[data-admin-abrir]').focus();
        await page.keyboard.press('Enter');
        await expect(page.locator('[data-admin-fechar]')).toBeFocused();
        expect(await contar(6)).toBe(6);
        // A busca do menu continua funcionando, e a seta entra na lista.
        await page.locator('#gestor-menu-filtro').fill('categ');
        await page.keyboard.press('ArrowDown');
        await expect(page.locator(`${MENU} [data-menu-item]:not(.hidden)`).first()).toBeFocused();
        if (largura === 390) {
            await page.locator('#gestor-menu-filtro').focus();
            await page.keyboard.press('Escape');
            await expect(page.locator('#gestor-menu-filtro')).toHaveValue('');
            await expect(page.locator(MENU)).toBeInViewport();
            await page.keyboard.press('Escape');
        } else {
            await page.keyboard.press('Escape');
            await expect(page.locator(MENU)).toBeInViewport();
            await page.locator('[data-admin-fechar]').click();
        }
        await expect(page.locator('[data-admin-abrir]')).toBeFocused();
        await expect(page.locator(MENU)).not.toBeInViewport();
        // Girar ou redimensionar: à vista nunca é inerte, recolhido sempre é.
        for (const abrir of [false, true]) {
            if (abrir) await page.locator('[data-admin-abrir]').click();
            for (const w of [1280, 390, 1280]) {
                await page.setViewportSize({ width: w, height: 800 });
                await expect.poll(() => page.locator(MENU).evaluate((e) => [e.inert, e.getBoundingClientRect().right > 0])).toEqual([!abrir, abrir]);
            }
        }
    });
}

test('toque leva o foco ao menu; clique por código com o foco num campo não o tira dali', async ({ browser }) => {
    const l = gestor.ligada, contexto = await browser.newContext({ hasTouch: true, isMobile: true, viewport: { width: 390, height: 800 } }), page = await contexto.newPage();
    await entrar(page, l, CONTA);
    await page.goto(`${l.base}/admin-categorias/`, { waitUntil: 'load' });
    await page.locator('[data-admin-abrir]').tap();
    await expect(page.locator('[data-admin-fechar]')).toBeFocused();
    await page.touchscreen.tap(380, 500);
    await expect(page.locator('[data-admin-abrir]')).toBeFocused();
    await page.evaluate(() => { document.querySelector('[data-admin-main]').insertAdjacentHTML('beforeend', '<input id="r445-campo">'); document.getElementById('r445-campo').focus(); document.querySelector('[data-admin-abrir]').click(); });
    await expect(page.locator(MENU)).toBeInViewport();
    await expect(page.locator('#r445-campo')).toBeFocused();
    // Fundo de diálogo guardado no documento, mas oculto, não segura o Esc.
    await page.evaluate(() => document.body.insertAdjacentHTML('beforeend', '<div class="c2fc-overlay c2fc-oculto"></div><div hidden><div class="c2fc-overlay"></div></div>'));
    await page.keyboard.press('Escape');
    await expect(page.locator(MENU)).not.toBeInViewport();
    await contexto.close();
});

test('sem JavaScript o menu do desktop continua no Tab', async ({ browser, page }) => {
    const l = gestor.ligada;
    await entrar(page, l, CONTA);
    const contexto = await browser.newContext({ javaScriptEnabled: false, storageState: await page.context().storageState(), viewport: { width: 1280, height: 800 } }), sem = await contexto.newPage();
    await sem.goto(`${l.base}/admin-categorias/`);
    await expect(sem.locator(MENU)).toBeInViewport();
    expect(await sem.locator(MENU).getAttribute('inert')).toBeNull();
    await contexto.close();
});

test('voltar com Shift+Tab não esconde o foco sob a barra do topo, com e sem a barra de demonstração', async ({ page }) => {
    const l = gestor.ligada, falhas = [];
    await entrar(page, l, CONTA);
    for (const [largura, altura] of [[1280, 800], [390, 844], [320, 256]]) for (const tela of ['dashboard/', 'admin-environment/']) for (const semBarra of [false, true]) {
        await page.setViewportSize({ width: largura, height: altura });
        await page.goto(`${l.base}/${tela}`, { waitUntil: 'load' });
        await assentar(page);
        const deslocamento = () => page.evaluate(() => parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--c2f-toolbar-offset')) || 0);
        if (semBarra) {
            // Tirada do documento, dashboard.toolbar.js desfaz o deslocamento que ela causava.
            expect(await page.evaluate(() => { const b = document.querySelectorAll('#c2f-demo-toolbar, #c2f-site-toolbar'); b.forEach((e) => e.remove()); return b.length; })).toBeGreaterThan(0);
            await expect.poll(deslocamento).toBe(0);
        } else expect(await deslocamento()).toBeGreaterThan(0);
        // O espaço é a altura da barra do topo (e da de demonstração, uma vez só) mais a folga do contorno.
        const [espaco, base] = await page.evaluate(() => [parseFloat(getComputedStyle(document.documentElement).scrollPaddingTop), document.querySelector('[data-admin-topbar]').offsetHeight + (parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--c2f-toolbar-offset')) || 0)]);
        expect(espaco - base, `${tela} ${largura} ${semBarra}`).toBe(8);
        await page.evaluate(() => [...document.querySelectorAll('[data-admin-main] :is(a, button, input)')].filter((e) => e.checkVisibility()).at(-1).focus());
        for (let n = 0; n < 60; n++) {
            await page.keyboard.press('Shift+Tab');
            const coberto = await page.evaluate(() => { const e = document.activeElement; if (!e.closest('[data-admin-main]')) return null; const r = e.getBoundingClientRect(), b = document.querySelector('[data-admin-topbar]').getBoundingClientRect(); return r.bottom <= b.bottom ? (e.getAttribute('aria-label') || e.id || e.textContent).trim().slice(0, 30) : ''; });
            if (coberto === null) break;
            if (coberto) falhas.push(`${tela} ${largura} ${semBarra ? 'sem' : 'com'} barra: ${coberto}`);
        }
        // Âncora e scrollIntoView param abaixo da barra, com a folga.
        expect(await page.evaluate(() => {
            const alvo = document.createElement('p'), fim = document.createElement('div'), barra = document.querySelector('[data-admin-topbar]'), folga = () => Math.round(alvo.getBoundingClientRect().top - barra.getBoundingClientRect().bottom);
            alvo.id = 'r445-alvo'; alvo.textContent = 'a'; fim.style.height = '3000px';
            document.querySelector('[data-admin-main]').append(alvo, fim);
            const medidas = [];
            window.scrollTo({ top: 0, behavior: 'instant' }); location.hash = 'r445-alvo'; medidas.push(folga());
            window.scrollTo({ top: 0, behavior: 'instant' }); alvo.scrollIntoView({ behavior: 'instant' }); medidas.push(folga());
            return medidas;
        }), `${tela} ${largura} ${semBarra}`).toEqual([8, 8]);
    }
    expect(falhas).toEqual([]);
    // Página pública não ganha o espaço.
    await page.goto(`${l.base}/`, { waitUntil: 'load' });
    expect(await page.evaluate(() => !!document.querySelector('#c2f-admin-shell'))).toBe(false);
    expect(await page.evaluate(() => getComputedStyle(document.documentElement).scrollPaddingTop)).not.toMatch(/^72px/);
});

test('contraste elevado no Original alcança os avisos de lista vazia', async ({ page }) => {
    for (const [l, tema] of [[gestor.desligada, null], [gestor.ligada, 'original']]) {
        await page.context().unrouteAll();
        await entrar(page, l, CONTA);
        gestor.preferir(l, CONTA, tema);
        for (const [tela, aviso] of [['galleries/adicionar/', '.gallery-empty'], ['menus/adicionar/', '.menu-tree-empty']]) {
            gestor.preferir(l, CONTA, null, 'ui_contraste_elevado');
            await page.goto(`${l.base}/${tela}`, { waitUntil: 'load' });
            await expect(page.locator(aviso).first()).toBeVisible();
            expect(await page.locator(aviso).first().evaluate((e) => getComputedStyle(e).color), 'sem a preferência a cor é a de sempre').toBe('rgb(153, 153, 153)');
            gestor.preferir(l, CONTA, '1', 'ui_contraste_elevado');
            await page.reload({ waitUntil: 'load' });
            await expect(page.locator(aviso).first()).toBeVisible();
            expect((await contraste(page)).falhas, tela).toEqual([]);
        }
    }
});

test('320 px com 125% e contraste: a página não rola de lado; a 100% o botão continua numa linha', async ({ page }) => {
    const l = gestor.ligada, falhas = [];
    await entrar(page, l, CONTA);
    await page.setViewportSize({ width: 320, height: 640 });
    for (const [escala, tema] of [['125', 'original'], ['125', 'dark'], [null, 'original']]) {
        gestor.preferir(l, CONTA, tema);
        gestor.preferir(l, CONTA, escala, 'ui_escala_texto');
        gestor.preferir(l, CONTA, escala && '1', 'ui_contraste_elevado');
        for (const tela of ['admin-comunicacao/', 'admin-ia/listar/', 'galleries/adicionar/']) {
            await page.goto(`${l.base}/${tela}`, { waitUntil: 'load' });
            await assentar(page);
            const sobra = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
            if (sobra > 0) falhas.push(`${tema} ${escala} ${tela} +${sobra}`);
        }
        expect(await page.locator('#btn-select-images').evaluate((e) => getComputedStyle(e).whiteSpace)).toBe(escala ? 'normal' : 'nowrap');
    }
    expect(falhas).toEqual([]);
});

const ESCOLHAS = { admin_content_width: 'expanded', dashboard_densidade: 'p', dashboard_widgets_modo: 'lousa', editbar_ativa: '0', ui_contraste_elevado: '1', ui_escala_texto: '125', ui_reduzir_animacoes: '1' };
const atributos = (page) => page.evaluate(() => Object.fromEntries(['appearance', 'escala-texto', 'contraste', 'reduced-motion'].map((n) => [n, document.documentElement.getAttribute(`data-c2f-${n}`)])));
const gravarTela = async (page, chave, valor) => {
    const gravou = page.waitForResponse((r) => r.request().method() === 'POST' && !!r.request().postData()?.includes(chave));
    await page.locator(`#perfil-pref-${chave}`).evaluate((e, v) => { e.value = v; e.dispatchEvent(new Event('change', { bubbles: true })); }, valor);
    expect((await gravou).status()).toBe(200);
};
const rajada = (page, itens) => page.evaluate((is) => Promise.all(is.map(([chave, valor]) => fetch(`${gestor.raiz}perfil-usuario/`, { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-Token': gestor.csrfToken || document.querySelector('meta[name=csrf-token]').content }, body: new URLSearchParams({ ajax: 'sim', ajaxOpcao: 'preferencia-salvar', chave, valor }) }).then((r) => r.status))), itens);

test('trocar o tema pelo topo, segunda aba e gravações em rajada preservam as escolhas', async ({ page, context }) => {
    const l = gestor.ligada;
    await entrar(page, l, CONTA);
    gestor.preferir(l, CONTA, 'classic');
    for (const [c, v] of Object.entries(ESCOLHAS)) gestor.preferir(l, CONTA, v, c);
    const outra = await context.newPage();
    await outra.goto(`${l.base}/perfil-usuario/?aba=personalizacoes`, { waitUntil: 'load' });
    await page.goto(`${l.base}/dashboard/`, { waitUntil: 'load' });
    const fixos = { 'escala-texto': '125', contraste: 'alto', 'reduced-motion': '1' };
    for (const tema of ['original', ...DO_CORE.filter((t) => t !== 'dark'), 'dark']) {
        const gravou = page.waitForResponse((r) => !!r.request().postData()?.includes('admin-topbar-aparencia'));
        await page.locator('[data-topbar-appearance]').evaluate((e, v) => { e.value = v; e.dispatchEvent(new Event('change', { bubbles: true })); }, tema);
        expect((await gravou).status()).toBe(200);
        await expect.poll(() => atributos(page)).toEqual({ appearance: tema, ...fixos });
        expect(preferencias(l)).toEqual({ ...ESCOLHAS, admin_appearance: tema });
    }
    await expect(page.locator('[data-admin-main]')).toHaveAttribute('data-admin-max-width', 'expanded');
    await expect(page.locator('.density-p').first()).toBeAttached();
    // A outra aba ainda mostra o tema antigo; gravar acessibilidade nela não o traz de volta.
    expect((await atributos(outra)).appearance).toBe('classic');
    await gravarTela(outra, 'ui_escala_texto', '112');
    expect(preferencias(l)).toEqual({ ...ESCOLHAS, ui_escala_texto: '112', admin_appearance: 'dark' });
    await page.reload({ waitUntil: 'load' });
    expect(await atributos(page)).toEqual({ appearance: 'dark', ...fixos, 'escala-texto': '112' });
    const respostas = await Promise.all([rajada(page, [['admin_appearance', 'light'], ['ui_contraste_elevado', '0'], ['dashboard_densidade', 'g']]), rajada(outra, [['ui_escala_texto', '125'], ['ui_reduzir_animacoes', '0'], ['admin_content_width', 'full']])]);
    expect(respostas.flat()).toEqual(Array(6).fill(200));
    expect(preferencias(l)).toEqual({ ...ESCOLHAS, admin_appearance: 'light', ui_contraste_elevado: '0', dashboard_densidade: 'g', ui_escala_texto: '125', ui_reduzir_animacoes: '0', admin_content_width: 'full' });
});

test('com os temas desligados a acessibilidade vale e o tema gravado fica guardado', async ({ page }) => {
    const l = gestor.desligada;
    await entrar(page, l, CONTA);
    gestor.preferir(l, CONTA, 'dark');
    for (const [c, v] of Object.entries(ESCOLHAS)) gestor.preferir(l, CONTA, v, c);
    await page.goto(`${l.base}/perfil-usuario/?aba=personalizacoes`, { waitUntil: 'load' });
    expect(await atributos(page)).toEqual({ appearance: null, 'escala-texto': '125', contraste: 'alto', 'reduced-motion': '1' });
    await gravarTela(page, 'ui_escala_texto', '112');
    expect(preferencias(l)).toEqual({ ...ESCOLHAS, ui_escala_texto: '112', admin_appearance: 'dark' });
});
