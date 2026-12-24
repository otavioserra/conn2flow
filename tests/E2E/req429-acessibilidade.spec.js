/**
 * REQ-429 (BL-107): escala de texto e contraste elevado no Gestor real sobre SQLite (tests/E2E/apoio/gestor-sqlite.js).
 * Amostra pequena: perfil, uma lista, um formulário e o Dashboard, a 1440 e 393 px, com 125% e contraste no Original (temas
 * desligados), no Clássico, no Claro, no Escuro e num tema de projeto.
 *
 *   npx playwright test tests/E2E/req429-acessibilidade.spec.js --reporter=line
 */
import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { assentar, contraste } from '../Fixtures/req388/contraste.js';
import { entrar, NAVEGADOR, subirGestor } from './apoio/gestor-sqlite.js';
import { foco } from './apoio/medidas-temas.js';
import { FICTICIO } from './apoio/temas.js';

test.use({ ...NAVEGADOR, trace: 'off', contextOptions: { reducedMotion: 'reduce' }, viewport: { width: 1440, height: 900 } });
test.describe.configure({ timeout: 120_000 });

const TELAS = ['perfil-usuario/?aba=personalizacoes', 'admin-categorias/', 'admin-categorias/adicionar/', 'dashboard/'];
let gestor;
test.beforeAll(async () => {
    gestor = await subirGestor();
    for (const { banco } of [gestor.desligada, gestor.ligada]) execFileSync('php', ['tests/Fixtures/req429/fontes.php', banco]);
});
test.afterAll(() => gestor?.parar());

const atributos = (page) => page.evaluate(() => Object.fromEntries([...document.documentElement.attributes].filter((a) => a.name.startsWith('data-c2f-')).map((a) => [a.name, a.value])));
/** Rolagem lateral da página e texto que vaza do próprio botão. */
const sobras = (page) => page.evaluate(() => {
    const achados = [], n = document.documentElement.scrollWidth - document.documentElement.clientWidth;
    if (n > 0) achados.push(`página +${n}: ${[...document.querySelectorAll('body *')].filter((e) => e.checkVisibility() && e.getBoundingClientRect().right > innerWidth + 1).slice(0, 4).map((e) => `${e.tagName}.${(e.getAttribute('class') || '').slice(0, 60)}`).join(' > ')}`);
    for (const b of document.querySelectorAll('.c2fc-botao')) if (b.checkVisibility() && b.scrollWidth > b.clientWidth + 1) achados.push(`botão cortado: ${b.textContent.trim().slice(0, 30)}`);
    return achados;
});
/** Tamanho de letra do que está escrito e largura dos ícones, por posição no documento. */
const letras = (page) => page.evaluate(() => [...document.querySelectorAll('#c2f-admin-shell *')].filter((e) => !e.closest('svg, script, style') && [...e.childNodes].some((n) => n.nodeType === 3 && n.data.trim())).map((e) => [`${e.tagName}.${(e.getAttribute('class') || '').slice(0, 70)}`, parseFloat(getComputedStyle(e).fontSize)]));
const icones = (page) => page.evaluate(() => [...document.querySelectorAll('#c2f-admin-shell svg')].filter((e) => e.checkVisibility()).map((e) => { const r = e.getBoundingClientRect(), v = e.viewBox.baseVal; return [r.width / r.height, v?.width ? v.width / v.height : 1]; }));

for (const [nome, lado, tema] of [['Original, temas desligados', 'desligada', null], ['Clássico', 'ligada', 'classic'], ['Claro', 'ligada', 'light'], ['Escuro', 'ligada', 'dark'], ['tema de projeto', 'ligada', FICTICIO]]) {
    test(`125% com contraste: ${nome}`, async ({ page }) => {
        const l = gestor[lado], falhas = [], antes = {};
        await entrar(page, l, 901);
        gestor.preferir(l, 901, tema);
        for (const c of ['ui_escala_texto', 'ui_contraste_elevado']) gestor.preferir(l, 901, null, c);
        for (const [c, v] of [['admin_content_width', 'expanded'], ['dashboard_densidade', 'p'], ['ui_reduzir_animacoes', '1']]) gestor.preferir(l, 901, v, c);
        for (const tela of TELAS) {
            await page.goto(`${l.base}/${tela}`, { waitUntil: 'load' });
            await assentar(page);
            antes[tela] = { letras: await letras(page), contraste: await contraste(page), atributos: await atributos(page) };
            expect(antes[tela].atributos, tela).not.toHaveProperty('data-c2f-escala-texto');
            expect(antes[tela].atributos, tela).not.toHaveProperty('data-c2f-contraste');
        }
        gestor.preferir(l, 901, '125', 'ui_escala_texto');
        gestor.preferir(l, 901, '1', 'ui_contraste_elevado');
        for (const tela of TELAS) {
            await page.setViewportSize({ width: 1440, height: 900 });
            await page.goto(`${l.base}/${tela}`, { waitUntil: 'load' });
            await assentar(page);
            // Ortogonal: as preferências de antes continuam, as duas novas somam.
            expect(await atributos(page), tela).toEqual({ ...antes[tela].atributos, 'data-c2f-escala-texto': '125', 'data-c2f-contraste': 'alto' });
            if (process.env.C2F_FOTOS) await page.screenshot({ path: `${process.env.C2F_FOTOS}/${lado}-${(tema || 'original').replace(/\W/g, '')}-${tela.replace(/\W/g, '')}-1440.png` });
            const agora = await letras(page);
            if (agora.length === antes[tela].letras.length) agora.forEach(([el, px], i) => { const r = px / antes[tela].letras[i][1]; if (Math.abs(r - 1.25) > 0.02) falhas.push(`${tela} letra ${r.toFixed(2)}x ${el}`); });
            else falhas.push(`${tela}: ${antes[tela].letras.length} textos antes, ${agora.length} depois`);
            for (const [r, v] of await icones(page)) if (Math.abs(r - v) > 0.02) falhas.push(`${tela} ícone distorcido ${r.toFixed(2)}`);
            for (const largura of [1440, 393]) {
                await page.setViewportSize({ width: largura, height: 852 });
                // Carga nova: a casca decide na abertura se o menu lateral fica aberto.
                if (largura === 393) await page.goto(`${l.base}/${tela}`, { waitUntil: 'load' });
                await assentar(page);
                for (const s of await sobras(page)) falhas.push(`${tela} ${largura}: ${s}`);
                // Botão de perigo suave, que estas telas não têm: o contorno acompanha o texto, medido logo abaixo.
                await page.evaluate(() => document.querySelector('[data-admin-main]').insertAdjacentHTML('beforeend', '<button type="button" class="c2fc-botao c2fc-botao-perigo-suave" id="req429-perigo">Remover</button>'));
                expect(await page.locator('#req429-perigo').evaluate((el) => { const e = getComputedStyle(el); return e.borderTopColor === e.color; }), `${tela} perigo suave`).toBe(true);
                // Cabeçalho ordenável da lista: 3 px, apesar da regra com id.
                if (tela === 'admin-categorias/' && largura === 1440) {
                    const th = '#_gestor-interface-listar thead th > button:not(:disabled)', nota = await foco(page, th);
                    if (nota < 4.5) falhas.push(`foco do cabeçalho ${nota.toFixed(2)}`);
                    await page.locator(th).first().focus();
                    expect(await page.locator(th).first().evaluate((el) => getComputedStyle(el).outlineWidth)).toBe('3px');
                    await page.locator(th).first().blur();
                }
                const c = await contraste(page);
                expect(c.texto, tela).toBeGreaterThan(5);
                for (const f of c.falhas) falhas.push(`${tela} ${largura}: ${f}`);
                const alvo = await foco(page, '[data-topbar-toggle="topbar-profile"]');
                if (alvo < 4.5) falhas.push(`${tela} ${largura}: foco ${alvo.toFixed(2)}`);
                if (largura === 393 && process.env.C2F_FOTOS) await page.screenshot({ path: `${process.env.C2F_FOTOS}/${lado}-${(tema || 'original').replace(/\W/g, '')}-${tela.replace(/\W/g, '')}-393.png` });
            }
        }
        expect([...new Set(falhas)]).toEqual([]);
    });
}

test('perfil: grava pela tela, aplica na hora, chega na recarga e a página pública não muda', async ({ page }) => {
    const l = gestor.desligada;
    for (const c of ['ui_escala_texto', 'ui_contraste_elevado', 'ui_reduzir_animacoes']) gestor.preferir(l, 902, null, c);
    await entrar(page, l, 902);
    const publica = async () => (await page.evaluate(async (u) => (await fetch(u)).text(), `${l.base}/`)).match(/<html\b[^>]*>/i)[0];
    const semNada = await publica();
    await page.goto(`${l.base}/perfil-usuario/?aba=personalizacoes`, { waitUntil: 'load' });
    const gravou = () => page.waitForResponse((r) => r.request().method() === 'POST' && r.request().postData()?.includes('preferencia-salvar'));
    let resposta = gravou();
    await page.locator('#perfil-pref-ui_contraste_elevado').focus();
    await page.keyboard.press('Space');
    expect((await resposta).status()).toBe(200);
    await expect(page.locator('html')).toHaveAttribute('data-c2f-contraste', 'alto');
    resposta = gravou();
    await page.locator('#perfil-pref-ui_escala_texto').evaluate((el) => { el.value = '112'; el.dispatchEvent(new Event('change', { bubbles: true })); });
    expect((await resposta).status()).toBe(200);
    await expect(page.locator('html')).toHaveAttribute('data-c2f-escala-texto', '112');
    expect(await page.evaluate(() => getComputedStyle(document.documentElement).fontSize)).toBe('17.92px');
    await page.reload();
    expect(await atributos(page)).toMatchObject({ 'data-c2f-contraste': 'alto', 'data-c2f-escala-texto': '112' });
    await expect(page.locator('#perfil-pref-ui_escala_texto')).toHaveValue('112');
    expect(await publica()).toBe(semNada);
    // Página do painel em iframe: os mesmos atributos, também com os temas desligados.
    const quadro = await page.evaluate(async (u) => (await fetch(u)).text(), `${l.base}/admin-arquivos/?paginaIframe=sim`);
    expect(quadro.match(/<html\b[^>]*>/i)[0]).toBe('<html data-c2f-escala-texto="112" data-c2f-contraste="alto">');
});
