/**
 * REQ-399: a flag do servidor e a primeira pintura, no Gestor real (PHP, sessão, roteador e páginas do Core) sobre SQLite.
 * O mesmo servidor atende dois endereços: um com ADMIN_APPEARANCE_ENABLED=true no .env, outro com =false. A conta é fictícia e
 * entra pelo formulário. Ver tests/E2E/apoio/gestor-sqlite.js.
 *
 *   npx playwright test tests/E2E/req399-servidor.spec.js --reporter=line
 *
 * Limite: a gravação da preferência usa SQL que o SQLite recusa. Na troca pelo seletor, o pedido real sai do navegador e o
 * teste grava no banco o que ele pediu; o que volta na recarga é lido pelo servidor real.
 */
import { expect, test } from '@playwright/test';
import { assentar } from '../Fixtures/req388/contraste.js';
import { entrar, NAVEGADOR, subirGestor } from './apoio/gestor-sqlite.js';
import { CATALOGO, cobertura, COM_TEMA, cssDoTema, DO_CORE, papel } from './apoio/temas.js';

test.use({ ...NAVEGADOR, trace: 'off', contextOptions: { reducedMotion: 'reduce' }, viewport: { width: 1440, height: 900 } });
test.describe.configure({ timeout: 120_000 });

const ROTAS = ['dashboard/', 'en/dashboard/', 'perfil-usuario/', 'admin-categorias/'];
let gestor;
test.beforeAll(async () => { gestor = await subirGestor({ folhas: Object.fromEntries((process.env.C2F_TEMA_CSS || '').split(';').filter(Boolean).map((t) => t.split('='))) }); });
test.afterAll(() => gestor?.parar());

/** HTML entregue pelo servidor, com os valores de cada requisição (CSRF, endereço) neutralizados. */
async function entregue(page, lado, rota) {
    const [codigo, html] = await page.evaluate(async (url) => { const r = await fetch(url, { redirect: 'manual' }); return [r.status, await r.text()]; }, `${lado.base}/${rota}`);
    expect(codigo, `${rota} em ${lado.base}`).toBe(200);
    return html.replaceAll(lado.base, 'BASE').replaceAll(new URL(lado.base).hostname, 'HOST').replace(/\b[0-9a-f]{64}\b/g, 'CSRF');
}

/** O que a flag acrescenta à página, e só isso: devolve o resto, para comparar com a página sem ela. */
const semAparencia = (page, html) => page.evaluate((texto) => {
    const d = new DOMParser().parseFromString(texto, 'text/html'), achados = {};
    const contar = (nome, n) => { achados[nome] = n; };
    contar('atributo', d.documentElement.getAttribute('data-c2f-appearance'));
    d.documentElement.removeAttribute('data-c2f-appearance');
    const folhas = d.querySelectorAll('style[data-c2f-css-role="appearance"]');
    contar('folhas', folhas.length);
    folhas.forEach((el) => el.remove());
    const barra = d.querySelector('[data-topbar-state]'), estado = JSON.parse(barra.getAttribute('data-topbar-state'));
    contar('opcoes', estado.aparencia?.opcoes.map((o) => o.nome) ?? null);
    delete estado.aparencia;
    barra.setAttribute('data-topbar-state', JSON.stringify(estado));
    // Cartões do Meu Perfil, com o comentário que os precede.
    const cartoes = d.querySelector('[data-perfil-aparencia]');
    contar('cartoes', cartoes?.querySelectorAll('[data-aparencia-cartao]').length ?? 0);
    for (let n = cartoes?.previousSibling; n && n.nodeType !== 1; n = cartoes.previousSibling) n.remove();
    cartoes?.remove();
    // O item ativo do menu troca as duas classes de sempre por dois papéis (gestor.php, gestor_pagina_menu).
    const ativo = d.querySelectorAll('[data-admin-sidebar] [class*="bg-[var(--c2fc-lateral-ativo)]"]');
    contar('menu', ativo.length);
    ativo.forEach((el) => el.setAttribute('class', el.getAttribute('class').replace('bg-[var(--c2fc-lateral-ativo)] text-[var(--c2fc-lateral-ativo-texto)]', 'bg-slate-800 text-white')));
    return { achados, resto: d.documentElement.outerHTML.replace(/_C2FCL_[0-9A-F]+/g, 'COOKIE').replace(/>\s+</g, '><') };
}, html);
// As duas páginas podem cair em minutos diferentes.
const linhas = (html) => html.replace(/\d{2}\/\d{2}\/\d{4} \d{2}h\d{2}/g, '(hora)').replace(/></g, '>\n<').split('\n');

test('flag desligada no servidor: nada do recurso sai; ligada no Original, só o que ele acrescenta', async ({ browser }) => {
    const paginas = {};
    for (const nome of ['desligada', 'ligada']) {
        const contexto = await browser.newContext(), page = await contexto.newPage(), lado = gestor[nome];
        await entrar(page, lado, 901);
        paginas[nome] = { page, html: {} };
        for (const rota of ROTAS) paginas[nome].html[rota] = await entregue(page, lado, rota);
    }
    const { desligada, ligada } = paginas;
    for (const rota of ROTAS) {
        const html = desligada.html[rota];
        for (const resto of ['<html data-c2f-appearance', 'data-c2f-css-role="appearance"', 'data-perfil-aparencia', '&quot;aparencia&quot;', ...DO_CORE.map((t) => `appearance="${t}"`), 'c2fc-lateral-ativo)]']) expect(html.includes(resto), `${rota}: ${resto} com a flag desligada`).toBe(false);
        const a = await semAparencia(ligada.page, ligada.html[rota]), b = await semAparencia(ligada.page, html);
        const nomes = rota.startsWith('en/') ? CATALOGO.map((t) => t.name) : CATALOGO.map((t) => t.nome);
        expect(b.achados).toEqual({ atributo: null, folhas: 0, opcoes: null, cartoes: 0, menu: 0 });
        expect({ ...a.achados, opcoes: [...a.achados.opcoes].sort() }).toEqual({ atributo: 'original', folhas: 1, opcoes: [...nomes, 'Marca Fictícia'].sort(), cartoes: rota === 'perfil-usuario/' ? CATALOGO.length + 1 : 0, menu: 1 });
        const [x, y] = [linhas(a.resto), linhas(b.resto)];
        expect(x.filter((l, i) => l !== y[i]).slice(0, 3), `${rota}: o resto da página é o mesmo`).toEqual([]);
        expect(x.length).toBe(y.length);
        // A folha vem inteira no <head>, depois de todo CSS da página: a troca não busca nada e nenhum outro estilo a vence por ordem.
        const cru = ligada.html[rota], folha = cru.indexOf('<style data-c2f-css-role="appearance">'), corpo = cru.search(/<body\b/);
        expect(folha > 0 && folha < corpo && !/<style|rel="stylesheet"/.test(cru.slice(folha + 6, corpo)), `${rota}: folha de temas no fim do <head>`).toBe(true);
    }
    // CSS em arquivo: os mesmos endereços (acima) e os mesmos bytes.
    const arquivos = [...desligada.html['dashboard/'].matchAll(/<link[^>]*rel="stylesheet"[^>]*href="([^"]+)"/g)].map((m) => m[1].replace('BASE', ''));
    expect(arquivos.length).toBeGreaterThan(0);
    const baixar = (page) => page.evaluate((urls) => Promise.all(urls.map((u) => fetch(u).then((r) => r.text()))), arquivos);
    expect(await baixar(ligada.page)).toEqual(await baixar(desligada.page));

    // Preferência gravada e flag desligada: a página é a mesma de quem nunca escolheu.
    gestor.preferir(gestor.desligada, 901, DO_CORE.at(-1));
    expect(await entregue(desligada.page, gestor.desligada, 'dashboard/')).toBe(desligada.html['dashboard/']);
    gestor.preferir(gestor.desligada, 901, null);
    await Promise.all([desligada.page.context().close(), ligada.page.context().close()]);
});

/** Cor de cada elemento à vista, para comparar duas páginas inteiras. */
const cores = (page) => page.evaluate(() => [...document.querySelectorAll('body, body *')].filter((el) => !el.closest('iframe, canvas') && el.checkVisibility()).map((el) => {
    const s = getComputedStyle(el);
    return `${el.tagName}#${el.id}.${el.closest('[data-admin-sidebar] [aria-current]') ? '(item ativo do menu)' : el.getAttribute('class') ?? ''} ${['color', 'backgroundColor', 'borderTopColor', 'boxShadow', 'borderTopLeftRadius', 'fontSize'].map((p) => s[p]).join('|')}`;
}));

test('flag ligada no Original: na tela, as mesmas cores da flag desligada', async ({ browser }) => {
    const vistas = [];
    for (const lado of [gestor.desligada, gestor.ligada]) {
        const contexto = await browser.newContext(), page = await contexto.newPage();
        await entrar(page, lado, 901);
        await page.goto(`${lado.base}/admin-categorias/`);
        await expect(page.locator('[data-admin-topbar]')).toHaveAttribute('data-topbar-ready', '1');
        await assentar(page);
        vistas.push(await cores(page));
        await contexto.close();
    }
    const [desligada, ligada] = vistas;
    expect(desligada.length).toBeGreaterThan(100);
    const diferentes = ligada.filter((l, i) => l !== desligada[i]);
    // Diferença de sempre da REQ-373, no texto do item ativo do menu: branco sem o recurso, --c2fc-lateral-ativo-texto com ele.
    expect(diferentes.filter((l) => !l.includes('(item ativo do menu)'))).toEqual([]);
});

/** Do primeiro byte ao fim da carga: todo valor que o atributo e a cor do menu tiveram, quadro a quadro. */
const vigiar = () => {
    window.vistos = { atributo: [], menu: [] };
    const anotar = () => {
        const a = document.documentElement?.getAttribute('data-c2f-appearance'), menu = document.querySelector('[data-admin-sidebar]');
        if (document.documentElement && !window.vistos.atributo.includes(a)) window.vistos.atributo.push(a);
        const cor = menu && getComputedStyle(menu).backgroundColor;
        if (cor && !window.vistos.menu.includes(cor)) window.vistos.menu.push(cor);
    };
    const quadro = () => { if (document.body) anotar(); requestAnimationFrame(quadro); };
    requestAnimationFrame(quadro);
    new MutationObserver(() => { if (document.body) anotar(); }).observe(document, { subtree: true, attributes: true, attributeFilter: ['data-c2f-appearance'], childList: true });
};
const MENU = Object.fromEntries(COM_TEMA.map((t) => [t, papel(t, 'lateral')]));
const FUNDO = Object.fromEntries(COM_TEMA.map((t) => [t, papel(t, 'fundo')]));

test('primeira pintura: o tema da conta já vem no HTML, vale sem JavaScript e não pisca', async ({ browser }) => {
    const medidos = cobertura('Primeira pintura'), lado = gestor.ligada;
    const contexto = await browser.newContext(), page = await contexto.newPage();
    await entrar(page, lado, 901);
    const sessao = await contexto.storageState();
    const semJs = await browser.newContext({ javaScriptEnabled: false, storageState: sessao }), crua = await semJs.newPage();
    await semJs.route((url) => url.origin !== lado.base, (rota) => rota.abort());
    await page.addInitScript(vigiar);
    for (const tema of COM_TEMA) {
        gestor.preferir(lado, 901, tema);
        // Sem script nenhum: o que se vê é só o HTML e o CSS que o servidor mandou.
        const resposta = await crua.goto(`${lado.base}/admin-categorias/`);
        expect((await resposta.text()).slice(0, 400)).toContain(`<html data-c2f-appearance="${tema}"`);
        const cor = (alvo) => crua.locator(alvo).evaluate((el) => getComputedStyle(el).backgroundColor);
        expect([await cor('[data-admin-sidebar]'), await cor('body')], `${tema}: sem JavaScript`).toEqual([MENU[tema], FUNDO[tema]]);
        // Com os scripts do painel: um valor só, do começo ao fim.
        await page.goto(`${lado.base}/admin-categorias/`, { waitUntil: 'load' });
        await expect(page.locator('[data-admin-topbar]')).toHaveAttribute('data-topbar-ready', '1');
        await assentar(page);
        expect(await page.evaluate(() => window.vistos), `${tema}: sem outra cor no caminho`).toEqual({ atributo: [tema], menu: [MENU[tema]] });
        medidos.anotar(tema);
    }
    medidos.cobrar();
    // Escolha que saiu do catálogo: Original, sem regravar o banco.
    gestor.preferir(lado, 901, 'tema-que-nao-existe');
    expect(await entregue(page, lado, 'admin-categorias/')).toContain('<html data-c2f-appearance="original"');
    expect(gestor.ler(lado, 901)).toBe('tema-que-nao-existe');
    gestor.preferir(lado, 901, null);
    await Promise.all([contexto.close(), semJs.close()]);
});

test('troca rápida em sequência: cada escolha vale na hora, sem buscar nada, e a última fica para a recarga e só para a conta', async ({ browser }) => {
    const lado = gestor.ligada, contexto = await browser.newContext(), page = await contexto.newPage();
    const outro = await browser.newContext(), vizinha = await outro.newPage();
    gestor.preferir(lado, 902, 'classic');
    await entrar(vizinha, lado, 902);
    await entrar(page, lado, 901);
    await page.goto(`${lado.base}/admin-categorias/`);
    await expect(page.locator('[data-admin-topbar]')).toHaveAttribute('data-topbar-ready', '1');

    // O primeiro pedido fica preso até a última escolha: o seletor não trava e a fila guarda só a mais recente.
    let soltar;
    const preso = new Promise((ok) => { soltar = ok; }), gravados = [], pedidos = [];
    await page.route('**/admin-categorias/', async (rota) => {
        const campos = new URLSearchParams(rota.request().postData() ?? '');
        if (campos.get('ajaxOpcao') !== 'admin-topbar-aparencia') return rota.fallback();
        expect(rota.request().headers()['x-csrf-token']).toMatch(/^[0-9a-f]{64}$/);
        gravados.push(campos.get('aparencia'));
        await preso;
        gestor.preferir(lado, 901, campos.get('aparencia'));
        return rota.fulfill({ json: { data: { aparencia: campos.get('aparencia') } } });
    });
    page.on('request', (p) => pedidos.push(`${p.method()} ${new URL(p.url()).pathname}`));
    const sequencia = [...COM_TEMA, 'original', ...DO_CORE], menu = page.locator('[data-admin-sidebar]');
    const esperado = { original: await menu.evaluate((el) => getComputedStyle(el).backgroundColor), ...MENU };
    // Sem transição a cor lida é a final, e a troca pode ser medida no mesmo instante.
    await page.addStyleTag({ content: '* { transition: none !important; }' });
    const vistos = await page.evaluate((temas) => temas.map((t) => {
        const el = document.querySelector('[data-topbar-appearance]');
        el.value = t;
        el.dispatchEvent(new Event('change', { bubbles: true }));
        return [document.documentElement.getAttribute('data-c2f-appearance'), getComputedStyle(document.querySelector('[data-admin-sidebar]')).backgroundColor];
    }), sequencia);
    expect(vistos).toEqual(sequencia.map((t) => [t, esperado[t]]));
    const ultima = sequencia.at(-1);
    soltar();
    await expect.poll(() => gestor.ler(lado, 901)).toBe(ultima);
    expect(gravados).toEqual([sequencia[0], ultima]);
    expect(pedidos).toEqual(['POST /admin-categorias/', 'POST /admin-categorias/']);
    await page.reload();
    await expect(page.locator('html')).toHaveAttribute('data-c2f-appearance', ultima);
    await expect(menu).toHaveCSS('background-color', MENU[ultima]);
    // A outra conta continua com a escolha dela.
    await vizinha.goto(`${lado.base}/admin-categorias/`);
    await expect(vizinha.locator('html')).toHaveAttribute('data-c2f-appearance', 'classic');

    // Clássico e de volta ao Original, também pela recarga.
    for (const tema of ['classic', 'original']) {
        gestor.preferir(lado, 901, tema);
        await page.goto(`${lado.base}/admin-categorias/`);
        await expect(menu).toHaveCSS('background-color', esperado[tema]);
    }
    test.info().annotations.push({ type: 'folha de temas por página, em bytes', description: JSON.stringify(Object.fromEntries(CATALOGO.map((t) => [t.id, Buffer.byteLength(cssDoTema(t.id))]))) });
    await Promise.all([contexto.close(), outro.close()]);
});
