/**
 * REQ-388: galeria da UI 3.0 (tests/Fixtures/req388). Sobe e encerra o próprio servidor PHP; não usa banco nem o Lab.
 *
 *   npx playwright test tests/E2E/req388-galeria.spec.js
 *   C2F_GALERIA_CAPTURAS=<pasta> grava também as capturas e o contraste.json.
 */
import { expect, test } from '@playwright/test';
import { spawn } from 'node:child_process';
import { randomUUID } from 'node:crypto';
import fs from 'node:fs';
import http from 'node:http';
import net from 'node:net';
import path from 'node:path';

let BASE;
const ABAS = ['visao-geral', 'controles', 'formularios', 'navegacao', 'listas', 'feedback'];
const capturas = process.env.C2F_GALERIA_CAPTURAS;
let php;
let encerrou = null;

test.use({ contextOptions: { reducedMotion: 'reduce' }, viewport: { width: 1440, height: 900 } });

test.beforeAll(async () => {
    const porta = await new Promise((ok) => { const s = net.createServer().listen(0, '127.0.0.1', () => { const { port } = s.address(); s.close(() => ok(port)); }); });
    BASE = `http://127.0.0.1:${porta}`;
    encerrou = null;
    // O sinal volta em cada resposta: prova que quem responde é o servidor desta árvore, não outro na mesma porta.
    const sinal = randomUUID();
    php = spawn('php', ['-S', `127.0.0.1:${porta}`, 'tests/Fixtures/req388/galeria.php'], { cwd: path.resolve(test.info().config.rootDir, '../..'), stdio: 'ignore', env: { ...process.env, C2F_GALERIA_SINAL: sinal } });
    php.on('error', (e) => { encerrou = `php não iniciou: ${e.message}`; });
    php.on('exit', (codigo) => { encerrou ??= `php encerrou com código ${codigo}`; });
    const pedir = () => new Promise((ok) => http.get(`${BASE}/_galeria/tailwind.css`, (r) => { r.resume(); ok(`${r.statusCode} ${r.headers['x-c2f-galeria']}`); }).on('error', () => ok('')));
    // A primeira folha compila o Tailwind.
    for (let resposta = ''; !resposta;) {
        resposta = await pedir();
        if (encerrou) throw new Error(encerrou);
        if (resposta) expect(resposta).toBe(`200 ${sinal}`);
        else await new Promise((ok) => setTimeout(ok, 100));
    }
});
test.beforeEach(() => { expect(encerrou).toBeNull(); });
test.afterAll(() => { php?.kill(); });

const pronta = (alvo) => expect(alvo.locator('html')).toHaveAttribute('data-galeria-pronta', '1');
async function amostra(page, { tema = 'classic', idioma = 'pt-br', aba = 'visao-geral' } = {}) {
    await page.goto(`${BASE}/_galeria/amostra?idioma=${idioma}&tema=${tema}&tab=${aba}`);
    await pronta(page);
}
async function duas(page, a = 'original.pt-br.visao-geral', b = 'classic.en.visao-geral') {
    await page.goto(`${BASE}/?a=${a}&b=${b}`);
    const quadros = ['a', 'b'].map((id) => page.frameLocator(`[data-instancia="${id}"] iframe`));
    for (const quadro of quadros) await pronta(quadro);
    return quadros;
}
const DIALOGOS = ['confirmar', 'perguntar', 'drawer', 'modal-alerta', 'modal-delecao'];
async function abrirDialogo(page, acao, opcoes = {}) {
    await amostra(page, { aba: 'feedback', ...opcoes });
    await page.locator(acao === 'drawer' ? '[data-c2f-drawer-abrir]' : `[data-galeria="${acao}"]`).filter({ visible: true }).first().click();
    await expect(page.locator('dialog[open], [data-c2f-modal].flex, [role="dialog"]:visible').first()).toBeVisible();
}
const estilo = (alvo, ...nomes) => alvo.evaluate((el, lista) => lista.map((n) => getComputedStyle(el).getPropertyValue(n)), nomes);
const APARENCIA = ['background-color', 'border-top-color', 'color', 'box-shadow', 'outline-style', 'outline-color'];

/** Contraste do que está visível: texto (4,5:1; 3:1 se grande), limite dos controles e desenho dos ícones sem texto (3:1). */
function medir() {
    const tela = document.createElement('canvas').getContext('2d', { willReadFrequently: true });
    const rgba = (cor) => { tela.clearRect(0, 0, 1, 1); tela.fillStyle = cor; tela.fillRect(0, 0, 1, 1); const d = [...tela.getImageData(0, 0, 1, 1).data]; d[3] /= 255; return d; };
    const sobre = (c, f) => [0, 1, 2].map((i) => c[i] * c[3] + f[i] * (1 - c[3]));
    const luz = (c) => c.map((v) => ((v /= 255) <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4)).reduce((s, v, i) => s + v * [0.2126, 0.7152, 0.0722][i], 0);
    const razao = (a, b) => { const [p, q] = [luz(a), luz(b)].sort((u, v) => v - u); return (p + 0.05) / (q + 0.05); };
    const fundo = (el) => {
        const camadas = [];
        for (let n = el; n; n = n.parentElement) {
            const s = getComputedStyle(n), c = rgba(s.backgroundColor);
            if (s.backgroundImage !== 'none') return null;
            if (c[3] > 0) camadas.push(c);
            if (c[3] === 1) break;
        }
        return camadas.reverse().reduce((f, c) => sobre(c, f), [255, 255, 255]);
    };
    const saida = { texto: 0, controle: 0, semMedida: 0, falhas: [] };
    const anotar = (tipo, el, r, minimo) => {
        saida[tipo]++;
        if (r < minimo - 0.005) saida.falhas.push(`${tipo} ${r.toFixed(2)} ${el.tagName.toLowerCase()}.${el.getAttribute('class') || ''}`.slice(0, 110));
    };
    for (const el of document.body.querySelectorAll('*')) {
        if (el.ownerSVGElement || /^(SCRIPT|STYLE|OPTION)$/.test(el.tagName) || !el.checkVisibility({ opacityProperty: true, visibilityProperty: true })) continue;
        if (el.getBoundingClientRect().width < 2 || el.closest(':disabled, [aria-disabled="true"], .desabilitado, [data-estado="desabilitado"]')) continue;
        const s = getComputedStyle(el), digitavel = el.matches('textarea, input:not([type=checkbox], [type=radio], [type=hidden])');
        const texto = [...el.childNodes].some((n) => n.nodeType === 3 && n.data.trim()) || (digitavel && (el.value || el.placeholder));
        const f = fundo(el);
        if (texto && !f) saida.semMedida++;
        if (texto && f && rgba(s.color)[3] > 0) {
            const cor = digitavel && !el.value ? getComputedStyle(el, '::placeholder').color : s.color;
            const grande = parseFloat(s.fontSize) >= 24 || (parseFloat(s.fontSize) >= 18.66 && Number(s.fontWeight) >= 700);
            anotar('texto', el, razao(sobre(rgba(cor), f), f), grande ? 3 : 4.5);
        }
        const fora = fundo(el.parentElement);
        const icone = el.matches('button, a') && !el.textContent.trim() && el.querySelector('svg');
        if (icone && !f) saida.semMedida++;
        if (!fora) continue;
        if (digitavel || el.matches('.c2fc-select-gatilho, .c2fc-botao:not(.c2fc-botao-fantasma), .c2fc-chave input')) {
            const alvo = el.matches('.c2fc-chave input') ? el.nextElementSibling ?? el : el, a = getComputedStyle(alvo);
            const borda = parseFloat(a.borderTopWidth) > 0 ? sobre(rgba(a.borderTopColor), fora) : fora;
            anotar('controle', alvo, Math.max(razao(borda, fora), razao(sobre(rgba(a.backgroundColor), fora), fora)), 3);
        } else if (f && icone) {
            anotar('controle', el, razao(sobre(rgba(getComputedStyle(icone).color), f), f), 3);
        }
    }
    return saida;
}

/** Mede depois que as aberturas terminam: durante a animação a lista está transparente e ficaria fora da conta. */
async function assentar(page) {
    await page.evaluate(async () => {
        for (let i = 0; i < 2; i++) await new Promise(requestAnimationFrame);
        await Promise.all(document.getAnimations().filter((a) => a.effect.getComputedTiming().iterations !== Infinity).map((a) => a.finished.catch(() => {})));
    });
}
async function contraste(page) {
    await assentar(page);
    const medida = await page.evaluate(medir);
    return { ...medida, falhas: [...new Set(medida.falhas)] };
}

test('trocar o tema muda só a amostra, sem nenhuma requisição', async ({ page }) => {
    const [a, b] = await duas(page);
    const botao = (q) => q.locator('[data-bloco="bloco-acoes"] .c2fc-botao').first();
    const antes = { a: await estilo(botao(a), ...APARENCIA), b: await estilo(botao(b), ...APARENCIA), corpo: await estilo(page.locator('body'), 'background-color', 'color') };
    expect(antes.a).not.toEqual(antes.b);
    const pedidos = [];
    page.on('request', (r) => pedidos.push(`${r.method()} ${r.url()}`));
    await page.locator('[data-instancia="a"] [data-tema]').selectOption('classic');
    await expect(a.locator('html')).toHaveAttribute('data-c2f-appearance', 'classic');
    await expect.poll(() => estilo(botao(a), ...APARENCIA)).toEqual(antes.b);
    await page.locator('[data-instancia="b"] [data-tema]').selectOption('original');
    await expect.poll(() => estilo(botao(b), ...APARENCIA)).toEqual(antes.a);
    expect(await estilo(page.locator('body'), 'background-color', 'color')).toEqual(antes.corpo);
    await expect(page.locator('html')).not.toHaveAttribute('data-c2f-appearance');
    expect(pedidos).toEqual([]);
    expect(await page.evaluate(() => [localStorage.length, document.cookie])).toEqual([0, '']);
});

test('trocar o idioma recarrega só a amostra e o endereço reproduz o estado', async ({ page }) => {
    const [a, b] = await duas(page);
    await a.getByRole('tab', { name: 'Listas' }).click();
    await b.locator('html').evaluate((el) => { el.dataset.marca = '1'; });
    await page.locator('[data-instancia="a"] [data-idioma]').selectOption('en');
    await expect(a.getByRole('tab', { name: 'Lists' })).toHaveAttribute('aria-selected', 'true');
    await expect(a.locator('html')).toHaveAttribute('lang', 'en');
    await expect(b.locator('html')).toHaveAttribute('data-marca', '1');
    expect(new URL(page.url()).searchParams.get('a')).toBe('original.en.listas');
    await page.reload();
    await expect(a.getByRole('tab', { name: 'Lists' })).toHaveAttribute('aria-selected', 'true');
    // O seletor da topbar real conversa com a hospedeira em vez de navegar.
    await pronta(a);
    await a.locator('#topbar-language').evaluate((el) => { el.value = 'pt-br'; el.dispatchEvent(new Event('change', { bubbles: true })); });
    await expect(a.locator('html')).toHaveAttribute('lang', 'pt-br');
    await expect(page.locator('[data-instancia="a"] [data-idioma]')).toHaveValue('pt-br');
});

test('tema e idioma trocados durante o carregamento não deixam seletor e amostra divergentes', async ({ page }) => {
    let liberar;
    let espera = new Promise((ok) => { liberar = ok; });
    await page.route('**/_galeria/amostra?*', async (rota) => { await espera; await rota.continue(); });
    await page.goto(`${BASE}/?a=original.pt-br.visao-geral`, { waitUntil: 'commit' });
    const tema = page.locator('[data-instancia="a"] [data-tema]'), idioma = page.locator('[data-instancia="a"] [data-idioma]');
    const raiz = page.frameLocator('[data-instancia="a"] iframe').locator('html');
    await tema.selectOption('classic');
    liberar();
    await expect(raiz).toHaveAttribute('data-galeria-pronta', '1');
    await expect(raiz).toHaveAttribute('data-c2f-appearance', 'classic');
    espera = new Promise((ok) => { liberar = ok; });
    await idioma.selectOption('en');
    await tema.selectOption('original');
    liberar();
    await expect(raiz).toHaveAttribute('lang', 'en');
    await expect(raiz).toHaveAttribute('data-c2f-appearance', 'original');
});

test('Voltar sai da galeria e Avançar a devolve no mesmo estado', async ({ page }) => {
    await page.goto(`${BASE}/favicon/favicon-32x32.png`);
    await page.goto(`${BASE}/?a=original.pt-br.visao-geral`);
    const raiz = page.frameLocator('[data-instancia="a"] iframe').locator('html');
    const passos = await page.evaluate(() => history.length);
    await page.locator('[data-instancia="a"] [data-idioma]').selectOption('en');
    await expect(raiz).toHaveAttribute('lang', 'en');
    await page.locator('[data-instancia="a"] [data-tema]').selectOption('classic');
    expect(await page.evaluate(() => history.length)).toBe(passos);
    await page.goBack();
    expect(page.url()).toContain('favicon');
    await page.goForward();
    await expect(raiz).toHaveAttribute('lang', 'en');
    await expect(raiz).toHaveAttribute('data-c2f-appearance', 'classic');
    await expect(page.locator('[data-instancia="a"] [data-idioma]')).toHaveValue('en');
    await expect(page.locator('[data-instancia="a"] [data-tema]')).toHaveValue('classic');
});

test('duas amostras não colidem em id, atalho, diálogo, foco nem memória', async ({ page }) => {
    const [a, b] = await duas(page, 'classic.pt-br.visao-geral', 'classic.pt-br.visao-geral');
    for (const quadro of [a, b]) {
        const repetidos = await quadro.locator('html').evaluate(() => { const ids = [...document.querySelectorAll('[id]')].filter((e) => !e.ownerSVGElement).map((e) => e.id); return ids.filter((id, i) => ids.indexOf(id) !== i); });
        expect(repetidos).toEqual([]);
    }
    const dialogos = (quadro) => quadro.locator('dialog[open], [role="dialog"]:visible, [aria-modal="true"]:visible');
    const excluir = a.getByRole('button', { name: 'Excluir' });
    await excluir.click();
    await expect(dialogos(a)).toHaveCount(1);
    await expect(dialogos(b)).toHaveCount(0);
    await b.locator('#c2fc-vg-nome, [name="vg-nome"]').first().fill('Outro');
    await expect(dialogos(a)).toHaveCount(1);
    await expect(a.locator('[name="vg-nome"]')).toHaveValue('Loja Modelo');
    await dialogos(a).getByRole('button').first().focus();
    await page.keyboard.press('Escape');
    await expect(dialogos(a)).toHaveCount(0);
    await expect(excluir).toBeFocused();
    await page.keyboard.press('Control+k');
    await expect(dialogos(a)).toHaveCount(1);
    await expect(dialogos(b)).toHaveCount(0);
    await page.keyboard.press('Escape');
    await a.locator('html').evaluate(() => localStorage.setItem('x', '1'));
    expect(await b.locator('html').evaluate(() => localStorage.getItem('x'))).toBeNull();
});

test('nada sai da amostra: formulário, link e gravação ficam locais', async ({ page }) => {
    await amostra(page, { aba: 'formularios' });
    const pedidos = [];
    page.on('request', (r) => pedidos.push(`${r.method()} ${r.url()}`));
    await page.locator('#form-real [name="nome"]').fill('Teste');
    await page.locator('#form-real [type="submit"], #form-real button.c2fc-botao').last().click();
    await expect(page.getByText('nada foi enviado').or(page.locator('#form-real [aria-invalid="true"]')).first()).toBeVisible();
    await page.locator('nav a', { hasText: 'Usuários' }).first().click();
    expect(await page.evaluate(() => fetch('/', { method: 'POST' }).then((r) => r.status))).toBe(503);
    expect(page.url()).toContain('/_galeria/amostra');
    expect(pedidos).toEqual([]);
    const post = await page.request.post(`${BASE}/`);
    expect(post.status()).toBe(405);
});

test('teclado: setas nas abas, foco visível e Escape no select e no menu', async ({ page }) => {
    await amostra(page);
    await page.getByRole('tab', { name: 'Visão geral' }).focus();
    await page.keyboard.press('ArrowRight');
    const controles = page.getByRole('tab', { name: 'Controles' });
    await expect(controles).toBeFocused();
    await expect(controles).toHaveAttribute('aria-selected', 'true');
    const parado = await estilo(controles, 'outline-style', 'box-shadow', 'outline-width');
    await page.keyboard.press('Tab');
    await expect(controles).not.toBeFocused();
    expect(await estilo(controles, 'outline-style', 'box-shadow', 'outline-width')).not.toEqual(parado);
    const gatilho = page.locator('[data-estado="aberto"] .c2fc-select-gatilho');
    await gatilho.focus();
    await page.keyboard.press('Enter');
    await expect(gatilho).toHaveAttribute('aria-expanded', 'true');
    await page.keyboard.press('Escape');
    await expect(gatilho).toHaveAttribute('aria-expanded', 'false');
    await expect(gatilho).toBeFocused();
    // Hospedeira: do seletor de tema o Tab chega ao de idioma, com contorno visível.
    await page.goto(`${BASE}/?a=original.pt-br.visao-geral`);
    await page.locator('[data-tema]').first().focus();
    await page.keyboard.press('Tab');
    await expect(page.locator('[data-idioma]').first()).toBeFocused();
    expect(await estilo(page.locator('[data-idioma]').first(), 'outline-style')).toEqual(['solid']);
});

test('hover e foco forçados são iguais aos verdadeiros nos dois temas', async ({ page }) => {
    for (const tema of ['original', 'classic']) {
        await amostra(page, { tema, aba: 'controles' });
        for (const controle of ['botao-primario', 'botao-secundario', 'botao-perigo', 'botao-linha', 'entrada', 'selecao']) {
            const celula = (estado) => page.locator(`[data-controle="${controle}"] [data-estado="${estado}"]`).locator('.c2fc-select-gatilho, input:not(.c2fc-nativo), button').first();
            const normal = celula('normal');
            const base = await estilo(normal, ...APARENCIA);
            const [hover, foco] = [await estilo(celula('hover'), ...APARENCIA), await estilo(celula('foco'), ...APARENCIA)];
            expect(hover, `${tema} ${controle}: hover`).not.toEqual(base);
            expect(foco, `${tema} ${controle}: foco`).not.toEqual(base);
            await normal.hover();
            await expect.poll(() => estilo(normal, ...APARENCIA), { message: `${tema} ${controle}: hover` }).toEqual(hover);
            await page.mouse.move(0, 0);
            await page.keyboard.press('Tab');
            await normal.focus();
            await expect.poll(() => estilo(normal, ...APARENCIA), { message: `${tema} ${controle}: foco` }).toEqual(foco);
        }
    }
});

test('estados da listagem, dos avisos e do carregando vêm dos controladores reais', async ({ page }) => {
    await amostra(page, { aba: 'listas' });
    const lista = page.locator('[data-c2f-listar]'), linhas = lista.locator('tbody tr');
    const estado = (nome) => page.locator('#galeria-lista-estado').getByText(nome, { exact: true }).click();
    await expect(linhas).toHaveCount(4);
    await lista.locator('[data-lista-busca]').fill('padaria');
    await expect(linhas).toHaveCount(1);
    await estado('Vazia');
    await expect(lista.locator('.c2fc-vazio')).toBeVisible();
    await estado('Busca sem resultado');
    await expect(lista.locator('.c2fc-vazio-busca-vazia, .c2fc-vazio[data-cena*="busca"]')).toBeVisible();
    await estado('Erro');
    await expect(page.locator('.c2fc-vazio-erro, [role="alert"]').filter({ visible: true }).first()).toBeVisible();
    await estado('Carregando');
    await expect(lista).toHaveAttribute('aria-busy', 'true');
    await estado('Com registros');
    await expect(linhas).toHaveCount(4);
    await page.getByRole('tab', { name: 'Feedback' }).click();
    await page.getByRole('button', { name: 'Ligar ou desligar' }).click();
    await expect(page.locator('[data-galeria-carregando] .c2fc-carregando')).toBeVisible();
    await page.getByRole('button', { name: 'Sucesso' }).click();
    await expect(page.getByText('Mensagem de exemplo.').first()).toBeVisible();
});

test('sem rolagem lateral em 1440, 720 (zoom de 200%) e 393 px', async ({ page }) => {
    for (const width of [1440, 720, 393]) {
        await page.setViewportSize({ width, height: 850 });
        const [a] = await duas(page);
        const sobra = (alvo) => alvo.locator('html').evaluate((el) => el.scrollWidth - el.clientWidth);
        expect(await sobra(page), `hospedeira ${width}`).toBeLessThanOrEqual(0);
        for (const aba of ABAS) {
            await page.goto(`${BASE}/_galeria/amostra?idioma=pt-br&tema=classic&tab=${aba}`);
            expect(await sobra(page), `${aba} ${width}`).toBeLessThanOrEqual(0);
        }
    }
});

test('contraste do Clássico passa em todas as abas; o do Original é só registrado', async ({ page }) => {
    test.setTimeout(90_000);
    const registro = {};
    for (const tema of ['classic', 'original']) {
        for (const aba of ABAS) {
            await amostra(page, { tema, aba });
            if (aba === 'feedback') for (const nome of ['Aviso', 'Sucesso', 'Erro']) await page.getByRole('button', { name: nome, exact: true }).click();
            registro[`${tema}/${aba}`] = await contraste(page);
            expect(registro[`${tema}/${aba}`].texto).toBeGreaterThan(20);
        }
    }
    // Os dois modais de componente ainda usam cor fixa (fila da REQ-389): entram no registro, não na exigência.
    for (const acao of DIALOGOS) {
        await abrirDialogo(page, acao);
        registro[`${acao.startsWith('modal') ? 'pendente' : 'classic'}/dialogo-${acao}`] = await contraste(page);
    }
    // Na lista aberta, a busca não tem contorno próprio (também na fila): só ela pode falhar.
    await amostra(page, { aba: 'controles' });
    await page.locator('[data-estado="aberto"] .c2fc-select-gatilho').click();
    registro['pendente/select-aberto'] = await contraste(page);
    expect(registro['pendente/select-aberto'].texto).toBeGreaterThan(registro['classic/controles'].texto);
    expect(registro['pendente/select-aberto'].falhas.filter((f) => !f.includes('c2fc-select-busca'))).toEqual([]);
    await test.info().attach('contraste.json', { body: JSON.stringify(registro, null, 1), contentType: 'application/json' });
    if (capturas) fs.writeFileSync(path.join(capturas, 'contraste.json'), JSON.stringify(registro, null, 1));
    const problemas = Object.entries(registro).filter(([k, v]) => k.startsWith('classic') && (v.falhas.length || v.semMedida)).map(([k, v]) => [k, v.semMedida, v.falhas]);
    expect(problemas, 'aba, itens sem medida, falhas').toEqual([]);
});

test('controle negativo: o medidor acusa texto e campo apagados', async ({ page }) => {
    await amostra(page);
    expect((await page.evaluate(medir)).falhas).toEqual([]);
    await page.addStyleTag({ content: 'html[data-c2f-appearance="classic"] { --c2fc-tx-forte: #b0b0b0; --c2fc-campo-borda: #e5e5e5; }' });
    // As cores do painel têm transição curta: espera assentar.
    await expect.poll(async () => [...new Set((await page.evaluate(medir)).falhas.map((f) => f.split(' ')[0]))].sort()).toEqual(['controle', 'texto']);
});

test('capturas comparáveis', async ({ browser }) => {
    test.skip(!capturas, 'defina C2F_GALERIA_CAPTURAS');
    test.setTimeout(180_000);
    for (const [nome, viewport, deviceScaleFactor] of [['1440', { width: 1440, height: 900 }, 1], ['393', { width: 393, height: 852 }, 1], ['zoom200', { width: 720, height: 450 }, 2]]) {
        const contexto = await browser.newContext({ viewport, deviceScaleFactor, reducedMotion: 'reduce' });
        const page = await contexto.newPage();
        for (const aba of nome === 'zoom200' ? ['visao-geral', 'formularios'] : ABAS) {
            for (const tema of ['original', 'classic']) {
                await amostra(page, { tema, aba });
                await page.screenshot({ path: path.join(capturas, `${aba}-${nome}-${tema}.png`), fullPage: true });
            }
        }
        await duas(page);
        await page.screenshot({ path: path.join(capturas, `hospedeira-${nome}.png`) });
        // Abertos: nos dois temas, e uma tela em inglês.
        const abertas = nome === '1440' ? [['original', 'pt-br'], ['classic', 'pt-br'], ['classic', 'en']] : [];
        for (const [tema, idioma] of abertas) {
            const foto = async (item) => {
                await assentar(page);
                await page.screenshot({ path: path.join(capturas, `aberto-${item}-${nome}-${tema}${idioma === 'en' ? '-en' : ''}.png`) });
            };
            for (const acao of idioma === 'en' ? ['confirmar'] : DIALOGOS) { await abrirDialogo(page, acao, { tema, idioma }); await foto(acao); }
            if (idioma === 'en') continue;
            await amostra(page, { tema, idioma, aba: 'controles' });
            await page.locator('[data-estado="aberto"] .c2fc-select-gatilho').click();
            await foto('select');
        }
        await contexto.close();
    }
});
