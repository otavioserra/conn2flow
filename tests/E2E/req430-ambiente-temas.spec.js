/**
 * REQ-430: aba Temas de /admin-environment/ no Gestor real sobre SQLite (apoio/gestor-sqlite.js), com a tela das fontes.
 *
 *   npx playwright test tests/E2E/req430-ambiente-temas.spec.js --reporter=line
 *   C2F_FOTOS=<pasta> grava as telas.   C2F_CSS_DAS_FONTES=1 compila o CSS na hora, para conferir antes de gerar os derivados.
 */
import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { assentar, medir } from '../Fixtures/req388/contraste.js';
import { entrar, NAVEGADOR, subirGestor } from './apoio/gestor-sqlite.js';
import { DO_CORE, nomeDoTema } from './apoio/temas.js';

test.use({ ...NAVEGADOR, trace: 'off', contextOptions: { reducedMotion: 'reduce' } });
test.describe.configure({ timeout: 90_000 });

const FIXTURE = 'tests/Fixtures/req430/ambiente.php';
let gestor, css = '';
test.beforeAll(async () => {
    gestor = await subirGestor();
    execFileSync('php', [FIXTURE, 'textos', gestor.ligada.banco, 'com-temas']);
    execFileSync('php', [FIXTURE, 'textos', gestor.desligada.banco]);
    if (process.env.C2F_CSS_DAS_FONTES) css = execFileSync('php', [FIXTURE, 'css'], { encoding: 'utf8', maxBuffer: 1e8 });
});
test.afterAll(() => gestor?.parar());

async function abrir(page, lado, idioma = 'pt-br') {
    await page.goto(`${lado.base}/${idioma === 'en' ? 'en/' : ''}admin-environment/`, { waitUntil: 'load' });
    if (css) await page.addStyleTag({ content: css });
    // No celular a barra vira um seletor e o botão da aba fica oculto: o evento vai direto nele.
    await page.locator('[role="tab"][data-tab="temas"]').dispatchEvent('click');
    await expect(page.locator('#form-temas')).toBeVisible();
    await assentar(page);
}
/** Rolagem lateral, texto cortado, forma dos cartões e contraste do que está na aba. */
const conferir = async (page) => {
    const sobra = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    const cortados = await page.locator('#form-temas *').evaluateAll((els) => els.filter((e) => e.checkVisibility() && !e.closest('[data-aparencia-miniatura], .c2fc-chave-trilho') && e.scrollWidth > e.clientWidth + 1 && e.clientWidth > 0 && getComputedStyle(e).display !== 'inline').map((e) => `${e.tagName}.${(e.getAttribute('class') || '').slice(0, 50)}`));
    const cartoes = page.locator('#form-temas [data-tema-cartao]');
    const colunas = new Set(await cartoes.evaluateAll((els) => els.map((e) => Math.round(e.getBoundingClientRect().left)))).size;
    const alturas = [...new Set(await page.locator('#form-temas [data-aparencia-miniatura]').evaluateAll((els) => els.map((e) => Math.round(e.getBoundingClientRect().height))))];
    // O resto da página não é desta aba: some só para medir o contraste.
    await page.addStyleTag({ content: 'body.so-a-aba *:not(:has(#form-temas), #form-temas, #form-temas *) { visibility: hidden !important; transition: none !important; }' });
    await page.evaluate(() => document.body.classList.add('so-a-aba'));
    const { falhas } = await page.evaluate(medir);
    await page.evaluate(() => document.body.classList.remove('so-a-aba'));
    return { sobra, cortados, colunas, alturas, contraste: [...new Set(falhas)] };
};

/** A aba é do painel: cabe no Original, em todo tema do Core e com o motor desligado. */
for (const [nome, lado, tema] of [...['original', ...DO_CORE].map((t) => [nomeDoTema(t), 'ligada', t]), ['motor desligado', 'desligada', null]]) {
    test(`a aba cabe em 1440 e 390 px, em pt-br e en: ${nome}`, async ({ page }) => {
        await page.setViewportSize({ width: 1440, height: 1100 });
        await entrar(page, gestor[lado], 901);
        gestor.preferir(gestor[lado], 901, tema);
        for (const [idioma, largura] of [['pt-br', 1440], ['en', 1440], ['pt-br', 390], ['en', 390]]) {
            await page.setViewportSize({ width: largura, height: 1100 });
            await abrir(page, gestor[lado], idioma);
            if (process.env.C2F_FOTOS) await page.screenshot({ path: `${process.env.C2F_FOTOS}/temas-${lado}-${tema}-${idioma}-${largura}.png`, fullPage: true });
            expect(await conferir(page), `${idioma} ${largura}`).toEqual({ sobra: 0, cortados: [], colunas: largura === 390 ? 1 : 3, alturas: [112], contraste: [] });
            await expect(page.locator('input[name="theme_site_default"]')).toHaveCount(lado === 'ligada' ? 3 : 1);
            expect(await page.locator('#form-temas').innerText()).not.toMatch(/#tema|@\[\[|themes-/);
        }
    });
}

test('pelo teclado: liga o site, escolhe os padrões, salva e a tela volta como ficou', async ({ page }) => {
    const lado = gestor.ligada;
    gestor.preferir(lado, 901, null);
    await page.setViewportSize({ width: 1440, height: 1100 });
    await entrar(page, lado, 901);
    await abrir(page, lado);
    await expect(page.locator('#temas-site-desligado')).toBeVisible();
    await page.locator('#site_theme_enabled').focus();
    await page.keyboard.press('Space');
    await expect(page.locator('#temas-site-desligado')).toBeHidden();

    const escolhido = (grupo) => page.locator(`input[name="${grupo}"]:checked`);
    await escolhido('theme_admin_default').focus();
    await page.keyboard.press('ArrowRight');
    await expect(escolhido('theme_admin_default')).toHaveValue('classic');
    await page.keyboard.press('Tab');
    await expect(escolhido('theme_site_default')).toBeFocused();
    await page.keyboard.press('ArrowRight');
    await expect(escolhido('theme_site_default')).toHaveValue('ficticio:nome-longo');

    const resposta = page.waitForResponse((r) => r.request().method() === 'POST' && r.url().includes('admin-environment'));
    await page.locator('#btn-salvar').click();
    const pedido = await resposta;
    expect(await pedido.json()).toMatchObject({ status: 'success' });
    // O acesso público não mudou e por isso não foi enviado.
    expect(pedido.request().postData()).not.toContain('access_appearance_enabled');

    await abrir(page, lado);
    await expect(page.locator('#site_theme_enabled')).toBeChecked();
    await expect(page.locator('#admin_appearance_enabled')).toBeChecked();
    await expect(escolhido('theme_admin_default')).toHaveValue('classic');
    await expect(escolhido('theme_site_default')).toHaveValue('ficticio:nome-longo');
    // Quem não escolheu tema no perfil recebe o novo padrão do painel.
    await expect(page.locator('html')).toHaveAttribute('data-c2f-appearance', 'classic');
});

test('padrão gravado que saiu de uso: a tela avisa, e o que já vale pode ser fixado', async ({ page }) => {
    const lado = gestor.ligada;
    execFileSync('php', ['tests/Fixtures/req430/previa.php', 'padrao', lado.banco, 'ficticio:tema-de-site-que-foi-desativado', 'ficticio:sumiu']);
    gestor.preferir(lado, 901, 'dark');
    await page.setViewportSize({ width: 1440, height: 1100 });
    await entrar(page, lado, 901);
    const notas = page.locator('#temas-painel-obsoleto, #temas-site-obsoleto');
    for (const [idioma, largura] of [['en', 390], ['pt-br', 1440]]) {
        await page.setViewportSize({ width: largura, height: 1100 });
        await abrir(page, lado, idioma);
        await expect(notas).toHaveText([/ficticio:sumiu$/, /ficticio:tema-de-site-que-foi-desativado$/]);
        await expect(notas.filter({ visible: true })).toHaveCount(2);
        await expect(page.locator('#form-temas [data-tema-cartao] input:checked')).toHaveCount(0);
        if (process.env.C2F_FOTOS) await page.screenshot({ path: `${process.env.C2F_FOTOS}/temas-obsoleto-${idioma}-${largura}.png`, fullPage: true });
        expect(await conferir(page), `${idioma} ${largura}`).toMatchObject({ sobra: 0, cortados: [], contraste: [] });
    }
    // O cartão com o aviso de atual é o que vale agora. Pelo teclado, escolhê-lo já conta como mudança.
    await expect(page.locator('#temas-site [data-tema-cartao]').filter({ has: page.locator('[data-tema-situacao]:visible') }).locator('input')).toHaveValue('');
    await page.locator('input[name="theme_site_default"][value=""]').focus();
    await page.keyboard.press('Space');
    const resposta = page.waitForResponse((r) => r.request().method() === 'POST' && r.url().includes('admin-environment'));
    await page.locator('#btn-salvar').click();
    const pedido = await resposta;
    expect(await pedido.json()).toMatchObject({ status: 'success' });
    expect(pedido.request().postData()).not.toContain('theme_admin_default');
    await expect(notas.filter({ visible: true })).toHaveCount(1);
    await abrir(page, lado);
    await expect(page.locator('input[name="theme_site_default"]:checked')).toHaveValue('');
    await expect(notas.filter({ visible: true })).toHaveText([/ficticio:sumiu$/]);
});
