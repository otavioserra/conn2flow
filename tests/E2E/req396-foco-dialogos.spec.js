/**
 * REQ-396: foco, teclado e nome acessível do aviso de manutenção e dos diálogos de alerta e exclusão.
 * Só fixtures: telas de tests/Fixtures/req388 e req389, 503 simulado com o corpo do `manutencao.php` real, e rota de exclusão falsa.
 *
 *   npx playwright test tests/E2E/req396-foco-dialogos.spec.js
 *   C2F_REQ396_JS=<pasta> troca global.js, controles.js e interface-tailwind.js (ex.: minificados ou os de antes).
 *   C2F_REQ396_MEDIDAS=<arquivo.json> grava o que foi medido em cada diálogo, sem afirmar nada.
 */
import { expect, test } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';

const RAIZ = path.resolve(__dirname, '../..');
const BASE = 'http://tela.invalid';
const TROCA = process.env.C2F_REQ396_JS;
const medidas = process.env.C2F_REQ396_MEDIDAS;
const TIPOS = { '.css': 'text/css', '.js': 'text/javascript', '.png': 'image/png', '.svg': 'image/svg+xml' };
const php = (...args) => execFileSync('php', ['-d', 'display_errors=stderr', ...args], { encoding: 'utf8', maxBuffer: 1e8 });
const IDIOMAS = ['pt-br', 'en'];
const LARGURAS = { 1440: { width: 1440, height: 900 }, 393: { width: 393, height: 852 } };
const PUBLICA = '<!DOCTYPE html><html lang="pt-br"><head><meta charset="utf-8"><title>Página</title><meta name="viewport" content="width=device-width, initial-scale=1"><script src="/vendor/jquery/3.7.1/jquery.min.js"></script><script src="/global/global.js"></script></head><body><button id="antes">x</button><main><h1>T</h1><button id="origem">a</button></main><button id="depois">z</button></body></html>';
const PAI = '<!DOCTYPE html><html lang="pt-br"><head><meta charset="utf-8"><title>Pai</title></head><body><button id="fora">f</button><iframe id="quadro" src="/publica" style="width:700px;height:500px"></iframe><button id="fim">g</button></body></html>';

const telas = {}, textos = {}, corpos = {};
let tailwind, tailwindGaleria;
test.beforeAll(() => {
    tailwind = php(path.join(RAIZ, 'tests/Fixtures/req389/tela.php'), 'tailwind');
    const amostra = `require '${RAIZ.replace(/\\/g, '/')}/tests/Fixtures/req388/amostra.php';`;
    tailwindGaleria = php('-r', `${amostra} echo galeria_tailwind();`);
    for (const idioma of IDIOMAS) {
        telas[`edicao.${idioma}`] = php(path.join(RAIZ, 'tests/Fixtures/req389/tela.php'), idioma, 'forms', 'forms-view').replaceAll('data-href="#"', 'data-href="/apagar?opcao=excluir&id=1"');
        telas[`galeria.${idioma}`] = php('-r', `${amostra} galeria_iniciar($argv[1]); echo galeria_amostra('original');`, idioma);
        textos[idioma] = JSON.parse(php('-r', `${amostra} galeria_iniciar($argv[1]); foreach (['alert-title','alert-button-ok','delete-confirm-title','delete-confirm-menssage','delete-confirm-button-cancel'] as $i) $r[$i] = galeria_variavel($i, 'interface'); echo json_encode($r);`, idioma));
        corpos[idioma] = { ...JSON.parse(php('-r', 'require $argv[1]; echo manutencao_json($argv[2], null, "");', path.join(RAIZ, 'gestor/bibliotecas/manutencao.php'), idioma)), retry_after: 3 };
    }
});
test.use({ trace: 'off', contextOptions: { reducedMotion: 'no-preference' }, viewport: LARGURAS[1440] });
test.describe.configure({ timeout: 60_000 });

async function abrir(page, { tela = 'edicao', idioma = 'pt-br', url = '/', corpo } = {}) {
    const estado = { manutencao: true, pedidos: [] };
    const indisponivel = () => ({ status: 503, headers: { 'X-C2F-Maintenance': '1' }, contentType: 'application/json; charset=UTF-8', body: corpo ?? JSON.stringify(corpos[idioma]) });
    const galeria = tela === 'galeria';
    await page.route('**/*', (rota) => {
        const pedido = rota.request(), { pathname, origin } = new URL(pedido.url());
        if (origin !== BASE) return rota.abort();
        estado.pedidos.push(`${pedido.method()} ${pathname}`);
        if (pathname === '/acao') return estado.manutencao ? rota.fulfill(indisponivel()) : rota.fulfill({ json: { status: 'Ok' } });
        if (pathname === '/apagar') return rota.fulfill({ contentType: 'text/html', body: '<p id="apagado">simulado</p>' });
        if (pathname === '/pai') return rota.fulfill({ contentType: 'text/html', body: PAI });
        if (pathname === '/' || pathname === '/publica') {
            if (pedido.headers()['x-c2f-maintenance-probe'] && estado.manutencao) return rota.fulfill(indisponivel());
            return rota.fulfill({ contentType: 'text/html; charset=utf-8', body: pathname === '/publica' ? PUBLICA : telas[`${tela}.${idioma}`] });
        }
        if (pathname === '/_galeria/tailwind.css') return rota.fulfill({ contentType: 'text/css', body: galeria ? tailwindGaleria : tailwind });
        // Na tela de edição, a rede e a navegação são o assunto; na galeria, o amostra.js real entrega as linhas da lista.
        if (pathname === '/_galeria/amostra.js' && !galeria) return rota.fulfill({ contentType: 'text/javascript', body: "addEventListener('load', () => { document.documentElement.dataset.galeriaPronta = '1'; Object.assign(window.jQuery, { ajax: window.ajaxReal }); window.fetch = window.fetchReal; });" });
        if (pathname.endsWith('/jquery.min.js')) return rota.fulfill({ contentType: 'text/javascript', body: `${fs.readFileSync(path.join(RAIZ, 'gestor/assets', pathname), 'utf8')}\n;window.ajaxReal = window.jQuery.ajax;` });
        const trocado = TROCA && path.join(TROCA, path.basename(pathname));
        const arquivo = TROCA && /\/(global|controles|interface-tailwind)\.js$/.test(pathname) ? trocado
            : path.join(RAIZ, pathname.startsWith('/_galeria/') ? `tests/Fixtures/req388/${pathname.slice(10)}` : pathname.startsWith('/_modulo/') ? `gestor/modulos/${pathname.slice(9)}` : `gestor/assets${pathname}`);
        if (pathname === '/global/global.js') return rota.fulfill({ contentType: 'text/javascript', body: `${fs.readFileSync(arquivo, 'utf8')}\n;window.fetchReal = window.fetch;` });
        return fs.existsSync(arquivo) ? rota.fulfill({ contentType: TIPOS[path.extname(arquivo)] ?? 'application/octet-stream', body: fs.readFileSync(arquivo) }) : rota.fulfill({ status: 404 });
    });
    await page.goto(`${BASE}${url}`);
    if (url === '/') {
        await expect(page.locator('html')).toHaveAttribute('data-galeria-pronta', '1');
        if (!galeria) await page.evaluate(() => document.querySelector('[data-admin-main]').insertAdjacentHTML('afterbegin', '<button id="origem" type="button">a</button>'));
    }
    return estado;
}

/** Diálogo do controles.js que ainda manda: o que está saindo continua na página até o fim da animação. */
const VIVO = '.c2fc-overlay:not(.c2fc-overlay-saindo)';
const aviso = (alvo) => alvo.locator('[data-c2f-maintenance-notice]');
const modal = (page, nome) => page.locator(`[data-c2f-modal="${nome}"]`);
const pedir = (alvo, via = 'ajax') => alvo.locator('html').evaluate((_, v) => { if (v === 'ajax') window.jQuery.ajax({ url: '/acao', type: 'POST' }); else window.fetch('/acao', { method: 'POST' }); }, via);
const foco = (alvo) => alvo.locator('html').evaluate(() => { const a = document.activeElement; return a.id || a.tagName; });
/** Nome, descrição e foco como o Chromium os entrega à tecnologia assistiva. */
async function arvore(page, papel) {
    const cdp = await page.context().newCDPSession(page);
    await cdp.send('Accessibility.enable');
    const { nodes } = await cdp.send('Accessibility.getFullAXTree');
    await cdp.detach();
    const n = nodes.filter((x) => !x.ignored && x.role?.value === papel).pop();
    const prop = (nome) => n?.properties?.find((p) => p.name === nome)?.value?.value;
    return n && { nome: n.name?.value ?? '', descricao: n.description?.value ?? '', modal: prop('modal') };
}
/** Tab e Shift+Tab reais, mais vezes do que há controles: o foco nunca sai do diálogo. */
async function preso(page, dialogo, controles) {
    for (const tecla of ['Tab', 'Shift+Tab']) {
        const vistos = new Set();
        for (let i = 0; i < controles + 2; i++) {
            await page.keyboard.press(tecla);
            const i = await dialogo.evaluate((el) => (el.contains(document.activeElement) ? [...el.querySelectorAll('button, a[href]')].indexOf(document.activeElement) : -1));
            expect(i, tecla).toBeGreaterThanOrEqual(0);
            vistos.add(i);
        }
        expect(vistos.size, `${tecla} passa por todos os controles`).toBe(controles);
    }
}

test.describe('aviso de manutenção', () => {
    for (const idioma of IDIOMAS) for (const largura of Object.keys(LARGURAS)) for (const via of ['ajax', 'fetch']) test(`nome, foco, teclado e volta (${idioma}, ${largura}, ${via})`, async ({ page }) => {
        await page.setViewportSize(LARGURAS[largura]);
        const estado = await abrir(page, { idioma });
        await page.locator('#origem').focus();
        await pedir(page, via);
        const botao = aviso(page).getByRole('button', { name: corpos[idioma].retry });
        await expect(botao).toBeFocused();
        expect(await arvore(page, 'alertdialog')).toEqual({ nome: corpos[idioma].title, descricao: corpos[idioma].text, modal: true });
        await preso(page, aviso(page), 1);
        await page.keyboard.press('Escape');
        await expect(aviso(page)).toBeVisible();
        await expect(botao).toBeFocused();
        // Ainda em manutenção: o botão consulta e o aviso fica.
        await Promise.all([page.waitForResponse((r) => r.url() === `${BASE}/`), page.keyboard.press('Enter')]);
        await expect(botao).toBeFocused();
        estado.manutencao = false;
        await page.keyboard.press('Space');
        await expect(aviso(page)).toHaveCount(0);
        await expect(page.locator('#origem')).toBeFocused();
        // Depois de fechado, o teclado é da página outra vez.
        await page.keyboard.press('Tab');
        expect(await foco(page)).not.toBe('origem');
    });

    test('consulta automática: fecha sozinho e devolve o foco', async ({ page }) => {
        const estado = await abrir(page);
        await page.locator('#origem').focus();
        await pedir(page);
        await expect(aviso(page).getByRole('button')).toBeFocused();
        estado.manutencao = false;
        await expect(aviso(page)).toHaveCount(0, { timeout: 8000 });
        await expect(page.locator('#origem')).toBeFocused();
        const consultas = estado.pedidos.filter((p) => p === 'GET /').length;
        await page.waitForTimeout(3500);
        expect(estado.pedidos.filter((p) => p === 'GET /')).toHaveLength(consultas);
    });

    for (const [nome, preparar, esperado] of [
        ['removido', (el) => el.remove(), 'MAIN'],
        ['escondido', (el) => { el.hidden = true; }, 'MAIN'],
        ['desabilitado de vez', (el) => { el.disabled = true; }, 'MAIN'],
        ['desabilitado e reabilitado', (el) => { el.disabled = true; setTimeout(() => { el.disabled = false; }, 1200); }, 'origem'],
    ]) test(`acionador ${nome}: o foco vai para ${esperado}`, async ({ page }) => {
        const estado = await abrir(page);
        await page.locator('#origem').focus();
        await pedir(page);
        await expect(aviso(page).getByRole('button')).toBeFocused();
        await page.locator('#origem').evaluate(preparar);
        await page.waitForTimeout(1500);
        estado.manutencao = false;
        await page.keyboard.press('Enter');
        await expect(aviso(page)).toHaveCount(0);
        await expect.poll(() => page.evaluate(() => document.activeElement.id === 'origem' ? 'origem' : document.activeElement.tagName)).toBe(esperado);
        if (esperado === 'MAIN') {
            await page.keyboard.press('Tab');
            expect(await page.evaluate(() => document.querySelector('main').contains(document.activeElement))).toBe(true);
            await expect(page.locator('main')).not.toHaveAttribute('tabindex');
        }
    });

    test('botão que se desabilita durante a requisição continua sendo a origem', async ({ page }) => {
        const estado = await abrir(page);
        await page.locator('#origem').focus();
        await page.locator('#origem').evaluate((el) => { el.disabled = true; });
        await expect.poll(() => foco(page)).toBe('BODY');
        await pedir(page);
        await expect(aviso(page).getByRole('button')).toBeFocused();
        await page.locator('#origem').evaluate((el) => { el.disabled = false; });
        estado.manutencao = false;
        await page.keyboard.press('Enter');
        await expect(page.locator('#origem')).toBeFocused();
    });

    test('várias respostas: um aviso só, uma volta só', async ({ page }) => {
        const estado = await abrir(page);
        await page.locator('#origem').focus();
        await page.evaluate(() => { for (let i = 0; i < 3; i++) { window.jQuery.ajax({ url: '/acao', type: 'POST' }); window.fetch('/acao', { method: 'POST' }); } });
        await expect(aviso(page).getByRole('button')).toBeFocused();
        await expect.poll(() => estado.pedidos.filter((p) => p === 'POST /acao').length).toBe(6);
        await expect(aviso(page)).toHaveCount(1);
        estado.manutencao = false;
        await page.keyboard.press('Enter');
        await page.keyboard.press('Enter');
        await expect(aviso(page)).toHaveCount(0);
        await expect(page.locator('#origem')).toBeFocused();
        // Abre de novo: a origem é a da vez.
        estado.manutencao = true;
        await page.locator('.excluir').focus();
        await pedir(page);
        await expect(aviso(page).getByRole('button')).toBeFocused();
        estado.manutencao = false;
        await page.keyboard.press('Enter');
        await expect(page.locator('.excluir')).toBeFocused();
    });

    test('página pública, sem controles.js', async ({ page }) => {
        const estado = await abrir(page, { url: '/publica' });
        expect(await page.evaluate(() => typeof window.c2fControles)).toBe('undefined');
        await page.locator('#origem').focus();
        await pedir(page);
        await expect(aviso(page).getByRole('button')).toBeFocused();
        await preso(page, aviso(page), 1);
        await page.keyboard.press('Escape');
        await expect(aviso(page)).toHaveCount(1);
        estado.manutencao = false;
        await page.keyboard.press('Enter');
        await expect(page.locator('#origem')).toBeFocused();
    });

    test('resposta sem textos ainda tem nome', async ({ page }) => {
        await abrir(page, { url: '/publica', corpo: '<html>' });
        await pedir(page);
        await expect(aviso(page)).toHaveCount(1);
        expect((await arvore(page, 'alertdialog')).nome).toBe('Página');
    });

    test('iframe: o foco é da janela que recebeu a resposta', async ({ page }) => {
        const estado = await abrir(page, { url: '/pai' }), quadro = page.frameLocator('#quadro');
        await quadro.locator('#origem').focus();
        await pedir(quadro);
        await expect(aviso(quadro).getByRole('button')).toBeFocused();
        await expect(aviso(page)).toHaveCount(0);
        for (const tecla of ['Tab', 'Shift+Tab', 'Escape']) {
            await page.keyboard.press(tecla);
            await expect(aviso(quadro).getByRole('button')).toBeFocused();
            expect(await foco(page)).toBe('quadro');
        }
        estado.manutencao = false;
        await page.keyboard.press('Enter');
        await expect(aviso(quadro)).toHaveCount(0);
        await expect(quadro.locator('#origem')).toBeFocused();
        expect(await foco(page)).toBe('quadro');
    });

    test('iframe em segundo plano não tira o foco da página de fora', async ({ page }) => {
        const estado = await abrir(page, { url: '/pai' }), quadro = page.frameLocator('#quadro');
        await quadro.locator('#origem').focus();
        await page.locator('#fora').focus();
        await pedir(quadro);
        await expect(aviso(quadro)).toHaveCount(1);
        expect(await foco(page)).toBe('fora');
        // Ao entrar no iframe pelo teclado, o foco cai no aviso.
        await page.keyboard.press('Tab');
        await expect(aviso(quadro).getByRole('button')).toBeFocused();
        await page.locator('#fora').focus();
        estado.manutencao = false;
        await expect(aviso(quadro)).toHaveCount(0, { timeout: 8000 });
        expect(await foco(page)).toBe('fora');
    });

    for (const [nome, estilo] of [['simples', ''], ['pequeno, com transform e overflow', 'width:200px;height:100px;overflow:hidden;transform:translateX(10px)']]) test(`<dialog> modal aberto (${nome}): o aviso fica por cima, com foco`, async ({ page }) => {
        const estado = await abrir(page);
        await page.evaluate((css) => {
            document.body.insertAdjacentHTML('beforeend', `<dialog id="d" style="${css}"><button id="no-dialogo">x</button></dialog>`);
            document.getElementById('origem').focus();
            document.getElementById('d').showModal();
        }, estilo);
        await pedir(page);
        const botao = aviso(page).getByRole('button');
        await expect(botao).toBeFocused();
        const r = await aviso(page).evaluate((el) => { const c = el.getBoundingClientRect(), b = el.querySelector('button').getBoundingClientRect(); return { tela: [c.x, c.y, c.width, c.height], cobre: el.contains(document.elementFromPoint(2, 2)), botao: el.querySelector('button').contains(document.elementFromPoint(b.x + b.width / 2, b.y + b.height / 2)) }; });
        expect(r).toEqual({ tela: [0, 0, 1440, 900], cobre: true, botao: true });
        await page.keyboard.press('Escape');
        await page.keyboard.press('Escape');
        await expect(aviso(page)).toBeVisible();
        await expect(page.locator('#d')).toHaveAttribute('open', '');
        estado.manutencao = false;
        await botao.click();
        await expect(aviso(page)).toHaveCount(0);
        await expect(page.locator('#no-dialogo')).toBeFocused();
        await page.keyboard.press('Escape');
        await expect(page.locator('#d')).not.toHaveAttribute('open', '');
        await expect(page.locator('#origem')).toBeFocused();
    });

    test('<dialog> aberto ou fechado por código durante a manutenção', async ({ page }) => {
        const estado = await abrir(page);
        await page.evaluate(() => document.body.insertAdjacentHTML('afterbegin', '<dialog id="d1"><button id="b1">1</button></dialog><dialog id="d2"><button id="b2">2</button></dialog>'));
        await page.locator('#origem').focus();
        await pedir(page);
        const botao = aviso(page).getByRole('button');
        await expect(botao).toBeFocused();
        // O de cima é o último aberto, não o último do documento.
        for (const id of ['d2', 'd1']) { await page.evaluate((i) => document.getElementById(i).showModal(), id); await expect(botao).toBeFocused(); }
        expect(await aviso(page).evaluate((el) => el.parentNode.id)).toBe('d1');
        for (const id of ['d1', 'd2']) { await page.evaluate((i) => document.getElementById(i).close(), id); await expect(botao).toBeFocused(); }
        expect(await aviso(page).evaluate((el) => el.parentNode.tagName)).toBe('BODY');
        // Hospedeiro removido da página: a próxima consulta recoloca o aviso.
        await page.evaluate(() => { document.getElementById('d2').showModal(); });
        await expect(botao).toBeFocused();
        await page.evaluate(() => document.getElementById('d2').remove());
        await expect(aviso(page)).toBeVisible({ timeout: 8000 });
        await expect(botao).toBeFocused();
        estado.manutencao = false;
        await page.keyboard.press('Enter');
        await expect(aviso(page)).toHaveCount(0);
        expect(await foco(page)).not.toBe('BODY');
    });

    test('hospedeiro que fecha sem devolver foco a ninguém: o aviso volta na hora, sem esperar a consulta', async ({ page }) => {
        await abrir(page, { corpo: JSON.stringify({ ...corpos['pt-br'], retry_after: 60 }) });
        await page.evaluate(() => { document.body.insertAdjacentHTML('beforeend', '<dialog id="d"><button>x</button></dialog>'); document.getElementById('d').showModal(); });
        await pedir(page);
        await expect(aviso(page).getByRole('button')).toBeFocused();
        await page.evaluate(() => document.getElementById('d').close());
        await expect(aviso(page)).toBeVisible();
        await expect(aviso(page).getByRole('button')).toBeFocused();
    });

    test('<dialog> que perde só o atributo `open`: a consulta seguinte volta a mostrar o aviso, que fecha sozinho', async ({ page }) => {
        const estado = await abrir(page);
        await page.evaluate(() => { document.body.insertAdjacentHTML('beforeend', '<dialog id="d"><button>x</button></dialog>'); document.getElementById('d').showModal(); });
        await pedir(page);
        await expect(aviso(page).getByRole('button')).toBeFocused();
        await page.evaluate(() => document.getElementById('d').removeAttribute('open'));
        await expect(aviso(page)).toBeHidden();
        await expect(aviso(page)).toBeVisible({ timeout: 8000 });
        // Sem `close()`, o Chromium mantém a página inteira inerte: o botão não responde, mas a consulta automática encerra.
        estado.manutencao = false;
        await expect(aviso(page)).toHaveCount(0, { timeout: 8000 });
    });

    test('alerta dos controles aberto depois do aviso: o aviso segue na frente e o foco passa ao alerta quando ele fecha', async ({ page }) => {
        const estado = await abrir(page);
        await page.locator('#origem').focus();
        await pedir(page);
        await expect(aviso(page).getByRole('button')).toBeFocused();
        await page.evaluate(() => { window.c2fControles.dialogo.alerta('falhou'); });
        await expect(aviso(page).getByRole('button')).toBeFocused();
        await page.keyboard.press('Escape');
        await expect(page.locator(VIVO)).toHaveCount(1);
        estado.manutencao = false;
        await page.keyboard.press('Enter');
        await expect(aviso(page)).toHaveCount(0);
        await expect(page.locator(`${VIVO} [data-c2fc-ok]`)).toBeFocused();
        await page.keyboard.press('Enter');
        await expect(page.locator(VIVO)).toHaveCount(0);
        await expect(page.locator('#origem')).toBeFocused();
    });
});

test.describe('alerta e exclusão', () => {
    for (const idioma of IDIOMAS) for (const largura of Object.keys(LARGURAS)) test(`exclusão da tela de edição (${idioma}, ${largura})`, async ({ page }) => {
        await page.setViewportSize(LARGURAS[largura]);
        const estado = await abrir(page, { idioma }), t = textos[idioma], excluir = page.locator('.excluir'), el = modal(page, 'delecao');
        await excluir.focus();
        await page.keyboard.press('Enter');
        const cancelar = el.getByRole('button', { name: t['delete-confirm-button-cancel'] });
        await expect(cancelar).toBeFocused();
        expect(await arvore(page, 'alertdialog')).toEqual({ nome: t['delete-confirm-title'], descricao: t['delete-confirm-menssage'], modal: true });
        await preso(page, el, 2);
        await page.keyboard.press('Escape');
        await expect(el).toBeHidden();
        await expect(excluir).toBeFocused();
        for (const tecla of ['Enter', 'Space']) {
            await page.keyboard.press(tecla);
            await expect(cancelar).toBeFocused();
            await page.keyboard.press(tecla);
            await expect(el).toBeHidden();
            await expect(excluir).toBeFocused();
        }
        await excluir.click();
        await expect(cancelar).toBeFocused();
        await page.mouse.click(2, 2);
        await expect(el).toBeHidden();
        await expect(excluir).toBeFocused();
        expect(estado.pedidos.filter((p) => p.includes('/apagar'))).toEqual([]);
        // Confirmar continua sendo o único caminho que exclui.
        await excluir.click();
        await page.keyboard.press('Tab');
        await page.keyboard.press('Enter');
        await expect(page.locator('#apagado')).toBeVisible();
        expect(estado.pedidos.filter((p) => p.includes('/apagar'))).toEqual(['GET /apagar']);
    });

    for (const idioma of IDIOMAS) test(`alerta: nome, foco, Esc e volta (${idioma})`, async ({ page }) => {
        await abrir(page, { idioma });
        const el = modal(page, 'alerta'), t = textos[idioma];
        for (const tecla of ['Escape', 'Enter']) {
            await page.locator('#origem').focus();
            await page.evaluate(() => window.jQuery('#gestor-listener').trigger('alerta', { msg: 'Mensagem <b>de teste</b>' }));
            await expect(el.getByRole('button', { name: t['alert-button-ok'] })).toBeFocused();
            expect(await arvore(page, 'alertdialog')).toEqual({ nome: t['alert-title'], descricao: 'Mensagem de teste', modal: true });
            await preso(page, el, 1);
            await page.keyboard.press(tecla);
            await expect(el).toBeHidden();
            await expect(page.locator('#origem')).toBeFocused();
        }
    });

    test('acionador removido: o foco vai para o conteúdo principal', async ({ page }) => {
        await abrir(page);
        await page.locator('.excluir').click();
        await page.locator('.excluir').evaluate((el) => el.remove());
        await page.keyboard.press('Escape');
        expect(await foco(page)).toBe('MAIN');
    });

    test('empilhamento: alerta sobre exclusão, confirmação dos controles por cima e por baixo, e <dialog>', async ({ page }) => {
        await abrir(page);
        const delecao = modal(page, 'delecao'), alerta = modal(page, 'alerta'), negar = delecao.locator('[data-c2f-modal-negar]'), ok = alerta.locator('button');
        const mostrar = () => page.evaluate(() => window.gestorInterfaceTailwind.alerta({ msg: 'x' }));
        const naFrente = (alvo) => alvo.evaluate((el) => { const r = el.getBoundingClientRect(); return el.contains(document.elementFromPoint(r.x + r.width / 2, r.y + r.height / 2)); });
        await page.locator('.excluir').click();
        // Alerta e exclusão têm o mesmo z-index: a frente, o Esc e o foco são do último aberto.
        await mostrar();
        await expect(ok).toBeFocused();
        expect(await naFrente(ok)).toBe(true);
        await page.keyboard.press('Escape');
        await expect(alerta).toBeHidden();
        await expect(negar).toBeFocused();
        // Confirmação dos controles por cima.
        await page.evaluate(() => { window.c2fControles.dialogo.confirmar('x', { perigo: true }).then((r) => { window.resposta = r; }); });
        await expect(page.locator(`${VIVO} [data-c2fc-cancelar]`)).toBeFocused();
        await page.keyboard.press('Tab');
        await expect(page.locator(`${VIVO} [data-c2fc-ok]`)).toBeFocused();
        await page.keyboard.press('Escape');
        expect(await page.evaluate(() => window.resposta)).toBe(false);
        await expect(delecao).toBeVisible();
        await expect(negar).toBeFocused();
        await page.keyboard.press('Escape');
        await expect(page.locator('.excluir')).toBeFocused();
        // Alerta aberto por cima de uma confirmação dos controles.
        await page.evaluate(() => { window.resposta = null; window.c2fControles.dialogo.confirmar('y').then((r) => { window.resposta = r; }); });
        await mostrar();
        await expect(ok).toBeFocused();
        expect(await naFrente(ok)).toBe(true);
        await page.keyboard.press('Tab');
        await expect(ok).toBeFocused();
        await page.keyboard.press('Escape');
        await expect(alerta).toBeHidden();
        expect(await page.evaluate(() => window.resposta)).toBeNull();
        await expect(page.locator(`${VIVO} [data-c2fc-ok]`)).toBeFocused();
        await page.keyboard.press('Escape');
        await expect(page.locator('.excluir')).toBeFocused();
        // Alerta aberto de dentro de um <dialog> modal, que é fechado por código com o alerta ainda aberto.
        await page.evaluate(() => { document.body.insertAdjacentHTML('beforeend', '<dialog id="d"><button id="no-dialogo">x</button></dialog>'); document.getElementById('d').showModal(); });
        await mostrar();
        await expect(ok).toBeFocused();
        expect(await naFrente(ok)).toBe(true);
        await page.keyboard.press('Escape');
        await expect(page.locator('#d')).toHaveAttribute('open', '');
        await expect(page.locator('#no-dialogo')).toBeFocused();
        await mostrar();
        await page.evaluate(() => document.getElementById('d').close());
        await expect(ok).toBeVisible();
        await expect(ok).toBeFocused();
        await page.keyboard.press('Enter');
        expect(await alerta.evaluate((el) => el.closest('dialog'))).toBeNull();
        // <dialog> aberto por cima da exclusão: o Esc é só dele.
        await page.locator('.excluir').click();
        await page.evaluate(() => document.getElementById('d').showModal());
        await expect(page.locator('#no-dialogo')).toBeFocused();
        await page.keyboard.press('Escape');
        await expect(page.locator('#d')).not.toHaveAttribute('open', '');
        await expect(delecao).toBeVisible();
        await expect(negar).toBeFocused();
    });

    for (const [nome, alterar] of [
        ['sem o botão de cancelar', (el) => el.querySelector('[data-c2f-modal-negar]').remove()],
        ['com o Cancelar sem o atributo', (el) => el.querySelector('[data-c2f-modal-negar]').removeAttribute('data-c2f-modal-negar')],
        ['com o Cancelar escondido', (el) => { el.querySelector('[data-c2f-modal-negar]').style.display = 'none'; }],
        ['com Confirmar antes de Cancelar', (el) => el.querySelector('[data-c2f-modal-negar]').before(el.querySelector('[data-c2f-modal-aprovar]'))],
    ]) test(`exclusão personalizada ${nome}: segurar Enter não exclui`, async ({ page }) => {
        const estado = await abrir(page), el = modal(page, 'delecao');
        await el.evaluate(alterar);
        await page.evaluate(() => { window.chamadas = 0; window.open = () => { window.chamadas++; return window; }; });
        await page.locator('.excluir').focus();
        await page.keyboard.down('Enter');
        await expect(el).toBeVisible();
        await expect(nome.startsWith('com Confirmar') ? el.locator('[data-c2f-modal-negar]') : el.locator('[role="alertdialog"]')).toBeFocused();
        for (let i = 0; i < 4; i++) await page.keyboard.down('Enter');
        await page.keyboard.up('Enter');
        expect(await page.evaluate(() => window.chamadas)).toBe(0);
        expect(estado.pedidos.filter((p) => p.includes('/apagar'))).toEqual([]);
    });

    test('componente personalizado com campos: todos ao alcance do Tab', async ({ page }) => {
        await abrir(page);
        const el = modal(page, 'delecao');
        await el.evaluate((e) => e.querySelector('p').insertAdjacentHTML('afterend', '<input id="i"><input type="hidden"><input disabled><select id="s"><option>1</option></select><textarea id="t"></textarea><span id="x" tabindex="0">x</span><details><summary id="r">r</summary></details><div id="e" contenteditable>e</div><div contenteditable="false">f</div><button tabindex="-1">n</button><button style="visibility:hidden">h</button>'));
        await page.locator('.excluir').click();
        await expect(el.locator('[data-c2f-modal-negar]')).toBeFocused();
        const vistos = [];
        for (let i = 0; i < 8; i++) { await page.keyboard.press('Tab'); vistos.push(await page.evaluate(() => { const a = document.activeElement; return a.id || (a.hasAttribute('data-c2f-modal-aprovar') ? 'aprovar' : 'negar'); })); }
        expect(vistos).toEqual(['aprovar', 'i', 's', 't', 'x', 'r', 'e', 'negar']);
        await el.evaluate((e) => e.querySelectorAll('button, input, select, textarea, span, details, div[contenteditable]').forEach((n) => n.remove()));
        await page.keyboard.press('Tab');
        await expect(el.locator('[role="alertdialog"]')).toBeFocused();
    });

    test('diálogo escondido por outro código solta o teclado e reabre com foco', async ({ page }) => {
        await abrir(page);
        const el = modal(page, 'delecao');
        const esconder = () => el.evaluate((e) => { e.classList.add('hidden'); e.classList.remove('flex'); });
        await page.locator('.excluir').click();
        await esconder();
        await page.locator('.excluir').click();
        await expect(el.locator('[data-c2f-modal-negar]')).toBeFocused();
        await esconder();
        await page.locator('#origem').focus();
        await page.keyboard.press('Tab');
        await expect(page.locator('#origem')).not.toBeFocused();
        await page.locator('.excluir').click();
        await expect(el.locator('[data-c2f-modal-negar]')).toBeFocused();
        await page.keyboard.press('Escape');
        await expect(el).toBeHidden();
        await expect(page.locator('.excluir')).toBeFocused();
    });

    test('Confirmar chama a exclusão uma vez por abertura', async ({ page }) => {
        await abrir(page);
        const el = modal(page, 'delecao'), aprovar = el.locator('[data-c2f-modal-aprovar]'), chamadas = () => page.evaluate(() => window.chamadas);
        await page.evaluate(() => { window.chamadas = 0; window.open = () => { window.chamadas++; return window; }; });
        await page.locator('.excluir').click();
        await aprovar.focus();
        for (let i = 0; i < 4; i++) await page.keyboard.down('Enter');
        await page.keyboard.up('Enter');
        await aprovar.dblclick();
        expect(await chamadas()).toBe(1);
        await page.keyboard.press('Escape');
        await page.locator('.excluir').click();
        await aprovar.click();
        expect(await chamadas()).toBe(2);
        // Chamada que falha libera nova tentativa na mesma abertura.
        await page.keyboard.press('Escape');
        await page.evaluate(() => { window.open = () => { window.chamadas++; throw new Error('simulado'); }; });
        await page.locator('.excluir').click();
        await aprovar.click();
        await aprovar.click();
        expect(await chamadas()).toBe(4);
    });

    for (const [idioma, movimento] of [['pt-br', 'no-preference'], ['en', 'no-preference'], ['pt-br', 'reduce']]) test(`exclusão da listagem: Cancelar primeiro, e o foco volta à linha (${idioma}, movimento ${movimento})`, async ({ page }) => {
        await page.emulateMedia({ reducedMotion: movimento });
        await abrir(page, { tela: 'galeria', idioma, url: '/' });
        await page.locator('[role="tab"]').filter({ hasText: idioma === 'en' ? 'Lists' : 'Listas' }).first().click();
        const excluir = page.locator('[data-lista-acao="excluir"]').filter({ visible: true }).first(), url = page.url();
        await excluir.focus();
        await page.keyboard.press('Enter');
        await expect(page.locator(`${VIVO} [data-c2fc-cancelar]`)).toBeFocused();
        const t = textos[idioma];
        expect(await arvore(page, 'dialog')).toEqual({ nome: t['delete-confirm-title'], descricao: t['delete-confirm-menssage'], modal: true });
        await preso(page, page.locator(`${VIVO} .c2fc-dialogo`), 2);
        for (const sair of ['Escape', 'Enter']) {
            if (sair === 'Enter') { await excluir.focus(); await page.keyboard.press('Enter'); await expect(page.locator(`${VIVO} [data-c2fc-cancelar]`)).toBeFocused(); }
            await page.keyboard.press(sair);
            await expect(page.locator(VIVO)).toHaveCount(0);
            await expect(excluir).toBeFocused();
        }
        expect(page.url()).toBe(url);
    });

    test('confirmar({ perigo }): Enter na caixa não aprova; sem perigo segue como antes', async ({ page }) => {
        await abrir(page);
        await page.locator('#origem').focus();
        const abrirConfirmacao = (perigo) => page.evaluate((p) => { window.resposta = 'aberta'; window.c2fControles.dialogo.confirmar('x', { perigo: p }).then((r) => { window.resposta = r; }); }, perigo);
        await abrirConfirmacao(true);
        await page.locator(`${VIVO} .c2fc-dialogo-corpo`).click();
        await page.keyboard.press('Enter');
        expect(await page.evaluate(() => window.resposta)).toBe('aberta');
        await page.keyboard.press('Escape');
        expect(await page.evaluate(() => window.resposta)).toBe(false);
        await expect(page.locator('#origem')).toBeFocused();
        await abrirConfirmacao(true);
        await page.mouse.click(2, 2);
        expect(await page.evaluate(() => window.resposta)).toBe(false);
        await expect(page.locator('#origem')).toBeFocused();
        await abrirConfirmacao(false);
        await expect(page.locator(`${VIVO} [data-c2fc-ok]`)).toBeFocused();
        await page.keyboard.press('Enter');
        expect(await page.evaluate(() => window.resposta)).toBe(true);
        await expect(page.locator('#origem')).toBeFocused();
    });

    for (const perigo of [true, false]) for (const movimento of ['no-preference', 'reduce']) test(`acionador desabilitado enquanto pergunta (perigo ${perigo}, movimento ${movimento}), também com duas perguntas seguidas`, async ({ page }) => {
        await page.emulateMedia({ reducedMotion: movimento });
        await abrir(page);
        const origem = page.locator('#origem'), alvo = page.locator(`${VIVO} [data-c2fc-${perigo ? 'cancelar' : 'ok'}]`);
        await origem.evaluate((el, p) => el.addEventListener('click', async () => {
            el.disabled = true;
            try { for (let i = 0; i < window.perguntas; i++) await window.c2fControles.dialogo.confirmar(`${i}`, { perigo: p }); } finally { el.disabled = false; }
        }), perigo);
        for (const perguntas of [1, 2]) {
            await page.evaluate((n) => { window.perguntas = n; }, perguntas);
            await origem.focus();
            await page.keyboard.press('Enter');
            for (let i = 0; i < perguntas; i++) {
                await expect(page.locator(`${VIVO} .c2fc-dialogo-corpo`)).toHaveText(`${i}`);
                await expect(alvo).toBeFocused();
                await page.keyboard.press('Escape');
            }
            await expect(page.locator('.c2fc-overlay')).toHaveCount(0);
            await expect(origem).toBeFocused();
        }
    });

    for (const idioma of IDIOMAS) test(`exclusão de prompt da IA, em <dialog> nativo (${idioma})`, async ({ page }) => {
        await abrir(page, { idioma });
        await page.evaluate((html) => {
            document.body.insertAdjacentHTML('beforeend', html);
            window.jQuery('.ai-prompt-del-modal').modal({ onApprove() { window.apagou = true; } });
            document.getElementById('origem').focus();
            window.jQuery('.ai-prompt-del-modal').modal('show');
        }, fs.readFileSync(path.join(RAIZ, `gestor/resources/${idioma}/components/ia-prompt-modais-tailwind/ia-prompt-modais-tailwind.html`), 'utf8'));
        await expect(page.locator('.ai-prompt-del-modal .deny')).toBeFocused();
        await page.keyboard.press('Enter');
        await expect(page.locator('.ai-prompt-del-modal')).not.toHaveAttribute('open', '');
        await expect(page.locator('#origem')).toBeFocused();
        await page.evaluate(() => window.jQuery('.ai-prompt-del-modal').modal('show'));
        await page.keyboard.press('Escape');
        await expect(page.locator('#origem')).toBeFocused();
        expect(await page.evaluate(() => window.apagou)).toBeUndefined();
    });

    test('Área Restrita: recebe o foco na saída e o Esc não a dispensa', async ({ page }) => {
        telas['autorizacao.pt-br'] ??= php(path.join(RAIZ, 'tests/Fixtures/req389/tela.php'), 'pt-br', 'dashboard', 'autorizacao');
        await abrir(page, { tela: 'autorizacao' });
        const el = modal(page, 'autorizacao-provisoria');
        await expect(el).toBeVisible();
        await expect(el.locator('a').first()).toBeFocused();
        await preso(page, el, 2);
        await page.keyboard.press('Escape');
        await expect(el).toBeVisible();
    });
});

test('medidas de foco (só registro)', async ({ page }) => {
    test.skip(!medidas, 'grava em C2F_REQ396_MEDIDAS');
    const saida = {}, dentro = (alvo) => alvo.evaluate((el) => el.contains(document.activeElement));
    const medir = async (nome, alvo, papel, fechar) => {
        const m = saida[nome] = { focoEntra: await dentro(alvo), focoInicial: await page.evaluate(() => (document.activeElement.textContent || '').trim().slice(0, 40)), ...(await arvore(page, papel)) };
        await page.keyboard.press('Tab');
        m.tabFicaDentro = await dentro(alvo);
        await fechar(m);
        await page.waitForTimeout(600); // depois da animação de saída
        m.focoAoFechar = await page.evaluate(() => { const a = document.activeElement; return a.id || a.dataset?.listaAcao || (a.matches('.excluir') ? 'excluir' : a.tagName); });
    };
    const estado = await abrir(page);
    await page.locator('#origem').focus();
    await pedir(page);
    await expect(aviso(page)).toHaveCount(1);
    await medir('manutenção', aviso(page), 'alertdialog', async (m) => {
        await page.keyboard.press('Escape');
        m.escFecha = (await aviso(page).count()) === 0;
        estado.manutencao = false;
        await aviso(page).getByRole('button').click();
        await expect(aviso(page)).toHaveCount(0);
    });
    for (const [nome, el, abrirModal] of [['exclusão na edição', 'delecao', () => page.keyboard.press('Enter')], ['alerta', 'alerta', () => page.evaluate(() => window.gestorInterfaceTailwind.alerta({ msg: 'x' }))]]) {
        await page.locator('.excluir').focus();
        await abrirModal();
        await medir(nome, modal(page, el), 'alertdialog', async (m) => { await page.keyboard.press('Escape'); m.escFecha = await modal(page, el).isHidden(); });
    }
    await page.unrouteAll();
    await abrir(page, { tela: 'galeria' });
    await page.locator('[role="tab"]').filter({ hasText: 'Listas' }).first().click();
    await page.locator('[data-lista-acao="excluir"]').filter({ visible: true }).first().focus();
    await page.keyboard.press('Enter');
    await medir('exclusão na listagem', page.locator(`${VIVO} .c2fc-dialogo`), 'dialog', async (m) => { await page.keyboard.press('Escape'); m.escFecha = (await page.locator(VIVO).count()) === 0; });
    fs.writeFileSync(medidas, JSON.stringify(saida, null, 1) + '\n');
});
