/**
 * REQ-418: no Escuro, o cartão da lousa com imagem de fundo e sem cor mostra a imagem do usuário, composta como no Original.
 * Gestor real sobre SQLite temporário (apoio/gestor-sqlite.js); o que se mede é o PIXEL, com o tema já na carga.
 * Também confere a marca do projeto na topbar (fundo claro no Escuro, sem filtro na imagem).
 *
 *   npx playwright test tests/E2E/req418-cartao-imagem.spec.js --reporter=line --workers=2
 *   REQ418_CAPTURAS=<pasta> grava uma captura da lousa por tema
 */
import { expect, test } from '@playwright/test';
import { crc32, deflateSync } from 'node:zlib';
import fs from 'node:fs';
import path from 'node:path';
import { assentar } from '../Fixtures/req388/contraste.js';
import { entrar, NAVEGADOR, pedidosPerdidos, subirGestor } from './apoio/gestor-sqlite.js';
import { DO_CORE } from './apoio/temas.js';

test.use({ ...NAVEGADOR, trace: 'off' });
test.describe.configure({ mode: 'serial', timeout: 180_000 });
let gestor;
test.beforeAll(async () => {
    test.setTimeout(120_000);
    gestor = await subirGestor();
    gestor.preferir(gestor.ligada, 901, JSON.stringify(LOUSA), 'dashboard_widgets_layout');
    gestor.preferir(gestor.ligada, 901, 'lousa', 'dashboard_widgets_modo');
});
test.afterAll(() => gestor?.parar());

/** PNG liso de 8×8. */
function png(r, g, b) {
    const bloco = (tipo, dados) => {
        const corpo = Buffer.concat([Buffer.from(tipo), dados]), saida = Buffer.alloc(corpo.length + 8);
        saida.writeUInt32BE(dados.length, 0); corpo.copy(saida, 4); saida.writeUInt32BE(crc32(corpo), corpo.length + 4);
        return saida;
    };
    const cabeca = Buffer.alloc(13); cabeca.writeUInt32BE(8, 0); cabeca.writeUInt32BE(8, 4); cabeca.set([8, 2], 8);
    const linha = Buffer.concat([Buffer.from([0]), Buffer.from(Array(8).fill([r, g, b]).flat())]);
    return Buffer.concat([Buffer.from([137, 80, 78, 71, 13, 10, 26, 10]), bloco('IHDR', cabeca), bloco('IDAT', deflateSync(Buffer.concat(Array(8).fill(linha)))), bloco('IEND', Buffer.alloc(0))]);
}

const IMAGEM = '/req418-fundo.png';
const widget = (instance_id, options) => ({ id: 'forms', name: 'Formulários', instance_id, width: 6, height_px: 200, registro_id: 'form-contact', options });
const objeto = (instance_id, object, options) => ({ id: 'objeto', name: 'Objeto', instance_id, width: 6, height_px: 200, object, options });
const TEXTO = { type: 'text', text: 'Texto do autor', color: '#7c2d12', size: 28 };
const LOUSA = [
    widget('imagem', { bgImage: IMAGEM }),
    widget('imagem-cor', { bgImage: IMAGEM, background: '#fde68a' }),
    widget('cor', { background: '#fde68a' }),
    widget('nada', {}),
    widget('imagem-50', { bgImage: IMAGEM, bgOpacity: 50 }),
    objeto('texto-imagem', TEXTO, { bgImage: IMAGEM }),
    objeto('texto-nada', TEXTO, {}),
    objeto('icone-imagem-50', { type: 'icon', icon: 'star', color: '#7c2d12' }, { bgImage: IMAGEM, bgOpacity: 50 }),
    widget('contain', { bgImage: IMAGEM, bgFit: 'contain' }),
    widget('cor-limite', { background: '#b172b1' }),
    widget('cor-escura', { background: '#1e3a8a' }),
];
/** Cartões com cor clara escolhida; `#b172b1` é o pior caso que o dashboard.js ainda chama de claro (luma 140). */
const COR_CLARA = ['imagem-cor', 'cor', 'cor-limite'];
const VERMELHO = [220, 40, 40], MEIO = [238, 148, 148], COR = [253, 230, 138], BRANCO = [255, 255, 255];
/** Miolo de cada cartão no Original; no Escuro tem de ser o mesmo. */
const MIOLO = { imagem: VERMELHO, 'imagem-cor': VERMELHO, cor: COR, nada: BRANCO, 'imagem-50': MEIO, 'texto-imagem': VERMELHO, 'texto-nada': BRANCO, 'icone-imagem-50': MEIO, contain: BRANCO, 'cor-limite': [177, 114, 177], 'cor-escura': [30, 58, 138] };
const SEM_COR_COM_IMAGEM = ['imagem', 'imagem-50', 'texto-imagem', 'icone-imagem-50', 'contain'];

const pixel = (page, imagem) => page.evaluate(async (b) => {
    const tela = new OffscreenCanvas(1, 1).getContext('2d');
    tela.drawImage(await createImageBitmap(new Blob([Uint8Array.from(atob(b), (c) => c.charCodeAt(0))])), 0, 0);
    return [...tela.getImageData(0, 0, 1, 1).data].slice(0, 3);
}, imagem.toString('base64'));
const perto = (a, b) => a.every((v, i) => Math.abs(v - b[i]) <= 3);

async function abrir(browser, tema, largura = 1440) {
    const contexto = await browser.newContext({ reducedMotion: 'reduce', viewport: { width: largura, height: 1000 } }), page = await contexto.newPage();
    await entrar(page, gestor.ligada, 901);
    await page.route(`**${IMAGEM}`, (rota) => rota.fulfill({ contentType: 'image/png', body: png(...VERMELHO) }));
    gestor.preferir(gestor.ligada, 901, tema);
    page.perdidos = pedidosPerdidos(page, gestor.ligada);
    await page.goto(`${gestor.ligada.base}/dashboard/`);
    await expect(page.locator('html')).toHaveAttribute('data-c2f-appearance', tema);
    return page;
}

/** Contraste das cores do cabeçalho contra a cor do cartão: título, controles (repouso, hover sobre o próprio véu e anel de foco) e divisória. */
const contrastes = (card) => card.evaluate(async (el) => {
    const tela = document.createElement('canvas').getContext('2d', { willReadFrequently: true });
    const pintar = (...cores) => { for (const c of cores) { tela.fillStyle = c; tela.fillRect(0, 0, 1, 1); } return [...tela.getImageData(0, 0, 1, 1).data].slice(0, 3); };
    const lum = (rgb) => rgb.map((v) => v / 255).map((v) => (v <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4)).reduce((t, v, i) => t + v * [0.2126, 0.7152, 0.0722][i], 0);
    const razao = (a, b) => { const [x, y] = [lum(a), lum(b)].sort((m, n) => n - m); return Math.round(((x + 0.05) / (y + 0.05)) * 100) / 100; };
    const fundo = getComputedStyle(el).backgroundColor, base = pintar(fundo), sobre = (cor) => razao(pintar(fundo, cor), base);
    const cabecalho = el.querySelector('.dashboard-widget-card-header'), botoes = [...cabecalho.querySelectorAll('.c2fc-botao-fantasma')];
    for (const b of botoes) b.style.transition = 'none';
    const config = cabecalho.querySelector('.dashboard-widget-config-btn') || botoes[0];
    return {
        titulo: sobre(getComputedStyle(cabecalho.querySelector('.dashboard-widget-title')).color),
        controles: Math.min(...botoes.map((b) => sobre(getComputedStyle(b).color))),
        divisoria: sobre(getComputedStyle(cabecalho).borderBottomColor),
        botao: config.className,
    };
});
/** O mesmo para o botão sob o ponteiro e com foco de teclado. */
async function estados(page, card) {
    const botao = card.locator('.dashboard-widget-card-header .c2fc-botao-fantasma:visible').first();
    const ler = () => botao.evaluate((b) => {
        const tela = document.createElement('canvas').getContext('2d', { willReadFrequently: true });
        const pintar = (...cores) => { for (const c of cores) { tela.fillStyle = c; tela.fillRect(0, 0, 1, 1); } return [...tela.getImageData(0, 0, 1, 1).data].slice(0, 3); };
        const lum = (rgb) => rgb.map((v) => v / 255).map((v) => (v <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4)).reduce((t, v, i) => t + v * [0.2126, 0.7152, 0.0722][i], 0);
        const razao = (a, c) => { const [x, y] = [lum(a), lum(c)].sort((m, n) => n - m); return Math.round(((x + 0.05) / (y + 0.05)) * 100) / 100; };
        const e = getComputedStyle(b), cartao = getComputedStyle(b.closest('.dashboard-widget-card')).backgroundColor, base = pintar(cartao);
        return { icone: razao(pintar(cartao, e.backgroundColor, e.color), pintar(cartao, e.backgroundColor)), anel: razao(pintar(cartao, e.outlineColor), base) };
    });
    await botao.evaluate((b) => { b.style.transition = 'none'; });
    await botao.hover();
    const hover = (await ler()).icone;
    await page.mouse.move(2, 2);
    await page.keyboard.press('Shift');
    await botao.focus();
    const foco = (await ler()).anel;
    await botao.blur();
    return { hover, foco };
}

/** Pixels do miolo e do cabeçalho e a cor do título de cada cartão. */
async function medir(page) {
    // Os cartões nascem no `ready` do dashboard.js: com eles na página, a aba já responde. Script perdido pela rede pede outra carga; 5xx reprova.
    const erros5xx = [];
    const falhasDeRede = () => {
        const perdidos = page.perdidos.splice(0), servidor = (p) => /^5\d\d /.test(p);
        erros5xx.push(...perdidos.filter(servidor));
        return perdidos.filter((p) => !servidor(p));
    };
    await expect(async () => {
        const rede = falhasDeRede();
        expect(erros5xx, 'resposta 5xx do Gestor').toEqual([]);
        if (rede.length) {
            for (const description of rede) test.info().annotations.push({ type: 'pedido-perdido', description });
            await page.reload();
        }
        await expect(page.locator('.dashboard-widget-card')).toHaveCount(LOUSA.length);
    }).toPass({ timeout: 60_000 });
    await page.locator('#dashboard-tab-btn-widgets').click();
    await expect(page.locator('#dashboard-tab-widgets')).toBeVisible();
    const quadros = page.locator('.dashboard-widget-frame');
    await expect(quadros).toHaveCount(LOUSA.filter((w) => w.id === 'forms').length);
    // Documentos isolados carregados, imagem decodificada e dois quadros pintados.
    for (const quadro of await quadros.elementHandles()) await (await quadro.contentFrame()).waitForLoadState('load');
    await page.evaluate((src) => Object.assign(new Image(), { src }).decode(), IMAGEM);
    await assentar(page);
    const medidas = {};
    for (const { instance_id: id } of LOUSA) {
        const card = page.locator(`[data-widget-instance="${id}"]`);
        await card.scrollIntoViewIfNeeded();
        await page.mouse.move(2, 2);
        const c = await card.boundingBox(), ponto = async (x, y) => pixel(page, await page.screenshot({ clip: { x, y, width: 2, height: 2 }, animations: 'disabled' }));
        medidas[id] = {
            miolo: await ponto(c.x + 4, c.y + c.height - 8),
            cabecalho: await card.locator('.dashboard-widget-card-header').isVisible() ? await ponto(c.x + 6, c.y + 6) : null,
            titulo: await card.locator('.dashboard-widget-title').evaluate((el) => getComputedStyle(el).color),
            centro: await ponto(c.x + c.width / 2, c.y + c.height - 8),
            tom: await card.getAttribute('data-widget-tone'),
        };
    }
    // Os botões do cabeçalho aparecem no modo de edição: é nele que se mede.
    await page.locator('#dashboard-options summary').click();
    await page.locator('#dashboard-edit-mode').click();
    await expect(page.locator('#dashboard-widgets-grid.is-editing')).toBeVisible();
    await page.locator('#dashboard-options summary').click();
    for (const id of COR_CLARA) {
        const card = page.locator(`[data-widget-instance="${id}"]`);
        await card.scrollIntoViewIfNeeded();
        await card.evaluate((el) => el.scrollIntoView({ block: 'center' }));
        const { botao, ...razoes } = await contrastes(card);
        medidas[id].contraste = { ...razoes, ...await estados(page, card) };
        if (process.env.REQ418_CAPTURAS) await card.screenshot({ path: path.join(process.env.REQ418_CAPTURAS, `edicao-${await page.locator('html').getAttribute('data-c2f-appearance')}-${page.viewportSize().width}-${id}.png`) });
    }
    falhasDeRede();
    expect(erros5xx, 'resposta 5xx do Gestor').toEqual([]);
    return medidas;
}

test('lousa: imagem sem cor aparece no Escuro como no Original; os outros casos e os outros temas não mudam', async ({ browser }) => {
    const medidas = {};
    for (const tema of ['original', ...DO_CORE]) {
        const page = await abrir(browser, tema);
        medidas[tema] = await medir(page);
        if (process.env.REQ418_CAPTURAS) {
            await page.locator('#dashboard-widgets-grid').screenshot({ path: path.join(process.env.REQ418_CAPTURAS, `lousa-${tema}.png`) });
        }
        await page.context().close();
    }
    for (const tema of Object.keys(medidas)) console.log(tema, JSON.stringify(medidas[tema]));
    for (const [tema, cards] of Object.entries(medidas)) for (const [id, cor] of Object.entries(MIOLO))
        expect.soft(perto(cards[id].miolo, cor), `${tema} ${id}: miolo ${cards[id].miolo} esperado ${cor}`).toBe(true);
    for (const id of SEM_COR_COM_IMAGEM) {
        expect.soft(perto(medidas.dark[id].cabecalho, medidas.original[id].cabecalho), `${id}: cabeçalho no Escuro como no Original`).toBe(true);
        expect.soft(medidas.dark[id].titulo, `${id}: título escuro sobre a base clara`).toBe('rgb(30, 41, 59)');
    }
    // `contain`: imagem no centro, branco nas sobras.
    for (const [tema, cards] of Object.entries(medidas)) expect.soft(perto(cards.contain.centro, VERMELHO), `${tema} contain: centro ${cards.contain.centro}`).toBe(true);
    // O tom é `light` também sem cor: quem separa a cor escolhida é o `background-color` no estilo.
    expect.soft([medidas.dark.nada.tom, medidas.dark.cor.tom, medidas.dark['cor-limite'].tom, medidas.dark['cor-escura'].tom]).toEqual(['light', 'light', 'light', 'dark']);
    for (const id of COR_CLARA) {
        const c = medidas.dark[id].contraste;
        expect.soft(c.titulo, `${id}: título ${c.titulo}:1`).toBeGreaterThanOrEqual(4.5);
        for (const nome of ['controles', 'hover', 'foco']) expect.soft(c[nome], `${id}: ${nome} ${c[nome]}:1`).toBeGreaterThanOrEqual(3);
        expect.soft(c.divisoria, `${id}: divisória ${c.divisoria}:1`).toBeGreaterThan(1.2);
    }
    expect.soft(medidas.dark['cor-escura'].titulo, 'cor escura como no componente').toBe('rgb(248, 250, 252)');
    // Sem imagem, o cabeçalho continua o do tema.
    for (const id of ['nada', 'texto-nada']) expect.soft(medidas.dark[id].titulo, id).not.toBe('rgb(30, 41, 59)');
});

test('393 px: imagem sem cor (cover e contain) no Escuro como no Original; sem cor continua no tema', async ({ browser }) => {
    const medidas = {};
    for (const tema of ['original', 'dark']) {
        const page = await abrir(browser, tema, 393);
        medidas[tema] = await medir(page);
        await page.context().close();
    }
    for (const id of ['imagem', 'imagem-50', 'contain']) for (const ponto of ['miolo', 'centro']) expect.soft(perto(medidas.dark[id][ponto], medidas.original[id][ponto]), `${id} ${ponto}: ${medidas.dark[id][ponto]} x ${medidas.original[id][ponto]}`).toBe(true);
    for (const id of COR_CLARA) expect.soft(medidas.dark[id].contraste?.titulo, `${id} 393`).toBeGreaterThanOrEqual(4.5);
    expect.soft(medidas.dark.nada.titulo).not.toBe('rgb(30, 41, 59)');
});

test('marca do projeto na topbar: fundo claro só no Escuro, imagem sem filtro; a do Core não ganha fundo', async ({ browser }) => {
    // A marca vem do servidor, pelo SITE_LOGO: trocada por DOM, o Chromium só refaz o `:has` no quadro seguinte.
    const { ligada } = gestor, MARCA = 'marca-ficticia.svg';
    fs.writeFileSync(path.join(path.dirname(ligada.banco), 'contents', MARCA), '<svg xmlns="http://www.w3.org/2000/svg" width="80" height="80"><rect width="80" height="80"/></svg>');
    for (const marca of [false, true]) {
        if (marca) fs.appendFileSync(path.resolve(__dirname, '../../gestor/autenticacoes', new URL(ligada.base).hostname, '.env'), `\nSITE_LOGO=${MARCA}\nSITE_LOGO_ICON=${MARCA}\n`);
        for (const largura of [1440, 393]) for (const tema of ['original', 'dark']) {
            const page = await abrir(browser, tema, largura), estreito = largura < 640;
            const img = page.locator(estreito ? '[data-admin-topbar] .c2fc-topbar-logo-icone' : '[data-admin-topbar] .c2fc-topbar-logo-largo > img');
            const caixa = estreito ? img : page.locator('[data-admin-topbar] .c2fc-topbar-logo-largo');
            await expect(img).toBeVisible();
            await expect(img).toHaveAttribute('src', marca ? new RegExp(MARCA) : /images\/logo/i);
            expect({ fundo: await caixa.evaluate((el) => getComputedStyle(el).backgroundColor), filtro: await img.evaluate((el) => getComputedStyle(el).filter) }, `${marca ? 'projeto' : 'Core'} ${tema} ${largura}`)
                .toEqual({ fundo: marca && tema === 'dark' ? 'rgb(226, 232, 240)' : 'rgba(0, 0, 0, 0)', filtro: 'none' });
            await page.context().close();
        }
    }
});
