/**
 * REQ-430: tema das páginas públicas, Editbar e prévia assinada, no Gestor real (PHP, sessão, roteador) sobre SQLite.
 *
 *   npx playwright test tests/E2E/req430-previa-site.spec.js --reporter=line        C2F_FOTOS=<pasta> grava as telas
 */
import { execFileSync } from 'node:child_process';
import { chromium, expect, test } from '@playwright/test';
import { entrar, NAVEGADOR, subirGestor } from './apoio/gestor-sqlite.js';
import { DO_CORE } from './apoio/temas.js';

test.describe.configure({ mode: 'serial', timeout: 90_000 });

const php = (...args) => execFileSync('php', ['tests/Fixtures/req430/previa.php', ...args], { encoding: 'utf8' });
const NOITE = { tema: 'ficticio:noite', fundo: 'rgb(11, 16, 32)', titulo: 'rgb(248, 250, 252)' };
const SOL = { tema: 'ficticio:sol', fundo: 'rgb(255, 251, 235)', titulo: 'rgb(124, 45, 18)' };
const PROJETO = { tema: null, fundo: 'rgb(255, 255, 255)', titulo: 'rgb(15, 23, 42)' };
let gestor, lado, navegador, admin;

test.beforeAll(async () => {
    test.setTimeout(120_000);
    gestor = await subirGestor();
    lado = gestor.ligada;
    php('preparar', lado.banco, new URL(lado.base).hostname);
    php('padrao', lado.banco, NOITE.tema);
    // O navegador só envia Sec-Fetch-* a origem segura, e o servidor de teste fala HTTP num host fictício. A declaração só chega ao
    // serviço de rede se ele rodar no processo principal.
    navegador = await chromium.launch({ args: [...NAVEGADOR.launchOptions.args, `--unsafely-treat-insecure-origin-as-secure=${lado.base}`, '--enable-features=NetworkServiceInProcess2'] });
    admin = await navegador.newPage({ viewport: { width: 1280, height: 720 }, reducedMotion: 'reduce' });
    gestor.preferir(lado, 901, 'light');
    await entrar(admin, lado, 901);
});
test.afterAll(async () => {
    await navegador?.close();
    await gestor?.parar();
});

const foto = async (page, nome) => { if (process.env.C2F_FOTOS) await page.screenshot({ path: `${process.env.C2F_FOTOS}/previa-${nome}.png`, animations: 'disabled' }); };
/** Tema, cores e marcas de um documento (página ou frame). */
const ver = (documento) => documento.evaluate(() => ({
    tema: document.documentElement.getAttribute('data-c2f-site-theme'),
    fundo: getComputedStyle(document.body).backgroundColor,
    titulo: getComputedStyle(document.querySelector('h1')).color,
    barra: !!document.querySelector('#c2f-site-toolbar'),
    previa: document.documentElement.getAttribute('data-c2f-site-previa'),
}));
const folha = (page) => page.evaluate(() => [...document.querySelectorAll('style[data-c2f-css-role="site-theme"]')].map((s) => s.textContent));
const url = async (caminho, tema, idioma = 'pt-br') => {
    const sessao = (await admin.context().cookies()).find((c) => c.name.startsWith('_C2FSID')).value;
    return php('url', lado.banco, sessao, '901', idioma, caminho, tema);
};
/** Abre o endereço num iframe da mesma origem, dentro da página atual. */
async function emIframe(page, endereco) {
    const resposta = page.waitForResponse((r) => r.url() === lado.base + endereco);
    await page.evaluate((src) => new Promise((ok) => {
        document.querySelector('#req430')?.remove();
        const f = Object.assign(document.createElement('iframe'), { id: 'req430', src, onload: ok });
        f.style.cssText = 'position:fixed;inset:60px 40px 40px;width:calc(100% - 80px);height:600px;z-index:2147483646;background:#fff';
        document.body.append(f);
    }), endereco);
    return { cabecalhos: await (await resposta).allHeaders(), ...await ver(await (await page.$('#req430')).contentFrame()) };
}
/** Estilo computado inteiro da Editbar: o iframe na página (primeiro item) e cada elemento de dentro dele. */
async function estiloDaBarra(page) {
    await page.goto(`${lado.base}/sobre/`, { waitUntil: 'load' });
    await expect(page.frameLocator('#c2f-site-toolbar').locator('#c2f-toolbar-bar')).toBeVisible();
    await page.waitForLoadState('networkidle');
    const estilos = (raiz) => [raiz, ...raiz.querySelectorAll('*')].map((el) => { const s = getComputedStyle(el); return [`${el.tagName}#${el.id}`, Object.fromEntries([...s].map((p) => [p, s.getPropertyValue(p)]))]; });
    const moldura = await page.$('#c2f-site-toolbar');
    return [...await moldura.evaluate(estilos), ...await (await moldura.contentFrame()).evaluate(`(${estilos})(document.documentElement)`)];
}
/** `elemento propriedade: antes -> depois` do que mudou. O iframe herda da página a cor do texto, que nele não pinta nada: essa não conta. */
const diferencas = (a, b) => {
    expect(a.map(([nome]) => nome)).toEqual(b.map(([nome]) => nome));
    const herdada = (i, p) => i === 0 && [a, b].every((x) => x[0][1][p] === x[0][1].color);
    return a.flatMap(([nome, s], i) => Object.keys(s).filter((p) => s[p] !== b[i][1][p] && !herdada(i, p)).map((p) => `${nome} ${p}: ${s[p]} -> ${b[i][1][p]}`));
};

test('visitante recebe o tema padrão do site; a barra do administrador é a mesma com e sem ele', async () => {
    const visitante = await navegador.newPage();
    for (const caminho of ['/sobre/', '/en/sobre/']) {
        await visitante.goto(lado.base + caminho);
        expect(await ver(visitante)).toEqual({ ...NOITE, barra: false, previa: null });
    }
    await foto(visitante, 'visitante');
    await visitante.context().close();

    const comTema = await estiloDaBarra(admin);
    expect(await ver(admin)).toEqual({ ...NOITE, barra: true, previa: null });
    await foto(admin, 'administrador-noite');
    php('padrao', lado.banco, '-');
    const semTema = await estiloDaBarra(admin);
    expect(await ver(admin)).toEqual({ ...PROJETO, barra: true, previa: null });
    expect(await folha(admin)).toEqual([]);
    await foto(admin, 'administrador-sem-tema');
    php('padrao', lado.banco, NOITE.tema);
    expect(comTema.length).toBeGreaterThan(20);
    expect(diferencas(semTema, comTema)).toEqual([]);
});

test('trocar o tema do painel muda a barra e não o site', async () => {
    const medir = async (tema) => {
        gestor.preferir(lado, 901, tema);
        const barra = await estiloDaBarra(admin);
        await foto(admin, `painel-${tema}`);
        return { barra, site: { ...await ver(admin), folha: await folha(admin), painel: await admin.locator('html').getAttribute('data-c2f-appearance') } };
    };
    const medidos = {};
    for (const tema of ['original', ...DO_CORE]) medidos[tema] = await medir(tema);
    gestor.preferir(lado, 901, 'light');
    const { original } = medidos;
    expect(diferencas(medidos.light.barra, medidos.dark.barra)).not.toEqual([]);
    for (const tema of DO_CORE) expect(medidos[tema].site, tema).toEqual(original.site);
    expect(original.site).toMatchObject({ ...NOITE, painel: null });
    expect(original.site.folha).toHaveLength(1);
});

test('prévia só para o administrador, em iframe da mesma origem, no idioma do endereço', async () => {
    const sobre = await url('sobre/', SOL.tema), en = await url('en/sobre/', SOL.tema);
    expect([sobre.split('?')[0], en.split('?')[0]]).toEqual(['/sobre/', '/en/sobre/']);
    await admin.goto(`${lado.base}/admin-environment/`, { waitUntil: 'load' });
    for (const endereco of [sobre, en]) {
        const { cabecalhos, ...visto } = await emIframe(admin, endereco);
        expect(visto).toEqual({ ...SOL, barra: false, previa: '1' });
        expect(cabecalhos).toMatchObject({ 'cache-control': 'no-store', 'x-robots-tag': 'noindex, nofollow', 'x-frame-options': 'SAMEORIGIN', 'content-security-policy': "object-src 'none'; frame-ancestors 'self', connect-src 'none'; form-action 'none'; worker-src 'none'" });
        expect(cabecalhos['set-cookie']).toBeUndefined();
    }
    await foto(admin, 'iframe');
    // Sem tema no endereço: a página como está publicada, ainda sem a barra.
    expect(await emIframe(admin, await url('sobre/', ''))).toMatchObject({ ...NOITE, barra: false, previa: '1' });

    // O token de um idioma não abre a prévia no outro.
    const trocado = await emIframe(admin, en.replace('/en/', '/'));
    expect(trocado).toMatchObject({ ...NOITE, barra: true, previa: null });
    expect(trocado.cabecalhos['content-security-policy']).toBe("object-src 'none'");

    // Fora do iframe, a mesma URL é a página normal, com a barra.
    await admin.goto(lado.base + sobre);
    expect(await ver(admin)).toEqual({ ...NOITE, barra: true, previa: null });
    await foto(admin, 'fora-do-iframe');

    const visitante = await navegador.newPage();
    await visitante.goto(lado.base + sobre);
    expect(await ver(visitante)).toEqual({ ...NOITE, barra: false, previa: null });
    expect(await emIframe(visitante, sobre)).toMatchObject({ ...NOITE, barra: false, previa: null });
    await visitante.context().close();
});

test('na prévia o navegador barra os envios da página, e ela continua inteira', async () => {
    /** O que carregou e o que aconteceu com um fetch, um beacon, um worker e um envio de formulário feitos pela página. */
    const agir = (documento) => documento.evaluate(async () => {
        const barradas = [];
        document.addEventListener('securitypolicyviolation', (e) => barradas.push(e.effectiveDirective));
        await document.fonts.ready;
        const visual = { fonte: document.fonts.check('16px Local') && [...document.fonts].some((f) => f.family === 'Local' && f.status === 'loaded'), imagem: document.querySelector('img').naturalWidth > 0, titulo: getComputedStyle(document.querySelector('h1')).color };
        const pedido = await fetch('/sobre/?pedido=1').then((r) => r.status, () => 'barrado');
        try { new Worker('/global/global.js?worker=1').addEventListener('error', () => {}); } catch { /* barrado já no construtor */ }
        navigator.sendBeacon('/sobre/?beacon=1');
        await new Promise((ok) => setTimeout(ok, 300));
        document.querySelector('form').submit();
        await new Promise((ok) => setTimeout(ok, 300));
        return { ...visual, pedido, barradas: [...new Set(barradas)].sort() };
    });
    const pedidos = [];
    admin.on('request', (r) => { if (/pedido=|beacon=|worker=|enviado=/.test(r.url())) pedidos.push(r.url()); });
    await admin.goto(`${lado.base}/admin-environment/`, { waitUntil: 'load' });
    await emIframe(admin, await url('sobre/', SOL.tema));
    const quadro = await (await admin.$('#req430')).contentFrame();
    expect(await agir(quadro)).toEqual({ fonte: true, imagem: true, titulo: SOL.titulo, pedido: 'barrado', barradas: ['connect-src', 'form-action', 'worker-src'] });
    expect(quadro.url()).toContain('/sobre/?c2f-site-previa=');
    expect(pedidos).toEqual([]);
    await foto(admin, 'envios-barrados');

    // A mesma página fora da prévia: o pedido responde e o formulário navega.
    const visitante = await navegador.newPage();
    await visitante.goto(`${lado.base}/sobre/`);
    expect(await visitante.evaluate(() => fetch('/sobre/?pedido=1').then((r) => r.status))).toBe(200);
    await Promise.all([visitante.waitForURL('**/en/sobre/?enviado=1'), visitante.evaluate(() => document.querySelector('form').submit())]);
    await expect(visitante.locator('h1')).toHaveText('About us');
    await visitante.context().close();
});
