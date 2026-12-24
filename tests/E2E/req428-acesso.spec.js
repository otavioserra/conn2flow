/**
 * REQ-428: aparência no acesso público e entrega de fonte instalada, no Gestor real (PHP, sessão, roteador) sobre SQLite.
 *
 *   npx playwright test tests/E2E/req428-acesso.spec.js --reporter=line
 */
import { expect, test } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { assentar, contraste } from '../Fixtures/req388/contraste.js';
import { CONTAS, NAVEGADOR, SENHA, subirGestor } from './apoio/gestor-sqlite.js';
import { DO_CORE, papel } from './apoio/temas.js';

test.use({ ...NAVEGADOR, trace: 'off', contextOptions: { reducedMotion: 'reduce' } });
test.describe.configure({ timeout: 120_000 });

const RAIZ = path.resolve(__dirname, '../..');
const CAPTURAS = process.env.C2F_ACESSO_CAPTURAS;
/** Temas que o seletor público oferece além do Original; o fundo sai da folha do catálogo. */
const FUNDO = Object.fromEntries(DO_CORE.filter((t) => ['light', 'dark'].includes(t)).map((t) => [t, papel(t, 'fundo')]));
const TEXTOS = { 'pt-br': ['Aparência', 'Claro', 'Escuro', 'Original'], en: ['Appearance', 'Light', 'Dark', 'Original'] };
let gestor;

test.beforeAll(async () => {
    gestor = await subirGestor();
    // `ligada` tem o motor e o acesso; `desligada`, só o acesso: o motor desligado precisa vencer.
    for (const lado of [gestor.ligada, gestor.desligada]) execFileSync('php', ['tests/Fixtures/req428/preparar.php', lado.banco, new URL(lado.base).hostname, 'true'], { cwd: RAIZ });
});
test.afterAll(() => gestor?.parar());

const aparencia = (page) => page.locator('html').getAttribute('data-c2f-appearance');
const fundo = (page) => page.evaluate(() => getComputedStyle(document.body).backgroundColor);
const cookies = async (page) => (await page.context().cookies()).filter((c) => c.name.startsWith('_C2FCAP'));
const isolar = (page, lado) => page.context().route((url) => url.origin !== lado.base, (rota) => rota.abort());
const capturar = async (page, nome) => { if (CAPTURAS) await page.screenshot({ path: path.join(CAPTURAS, `${nome}.png`), fullPage: true }); };
const logar = async (page, senha) => {
    await page.locator('#_gestor-form-logar [name="usuario"]').fill(CONTAS[901]);
    await page.locator('#_gestor-form-logar [name="senha"]').fill(senha);
    await page.locator('#_gestor-form-logar [type="submit"]').click();
};

for (const [idioma, prefixo] of [['pt-br', ''], ['en', 'en/']]) for (const largura of [1440, 393]) {
    test(`${idioma} em ${largura}px: escolha, teclado, erro, recuperação e contraste`, async ({ page }) => {
        const lado = gestor.ligada, [titulo, claro, escuro, original] = TEXTOS[idioma];
        await page.setViewportSize({ width: largura, height: 850 });
        await isolar(page, lado);
        const erros = [];
        page.on('pageerror', (e) => erros.push(e.message));
        await page.goto(`${lado.base}/${prefixo}signin/`);

        // Nome acessível, estado, alvo de toque e lugar na tela.
        const grupo = page.getByRole('radiogroup', { name: titulo });
        const opcoes = { light: grupo.getByRole('radio', { name: claro }), dark: grupo.getByRole('radio', { name: escuro }), original: grupo.getByRole('radio', { name: original }) };
        await expect(opcoes.original).toBeChecked();
        expect([await aparencia(page), await cookies(page)]).toEqual(['original', []]);
        for (const opcao of Object.values(opcoes)) {
            const caixa = await opcao.boundingBox();
            expect(Math.min(caixa.width, caixa.height)).toBeGreaterThanOrEqual(44);
            expect(caixa.x + caixa.width).toBeLessThanOrEqual(largura);
        }
        expect(await page.evaluate(() => document.documentElement.scrollWidth - innerWidth)).toBeLessThanOrEqual(0);
        const fundoOriginal = await fundo(page);

        // Teclado: o foco se vê e a seta troca. O que já foi digitado fica.
        await page.locator('[name="usuario"]').fill('digitado');
        await opcoes.original.focus();
        await page.keyboard.press('ArrowLeft');
        await expect(opcoes.dark).toBeChecked();
        expect(await opcoes.dark.evaluate((el) => getComputedStyle(el.nextElementSibling).outlineStyle)).toBe('solid');
        expect([await aparencia(page), await fundo(page)]).toEqual(['dark', FUNDO.dark]);
        await expect(page.locator('[name="usuario"]')).toHaveValue('digitado');
        const [cookie] = await cookies(page);
        expect(cookie).toMatchObject({ value: 'dark', path: '/', sameSite: 'Lax', secure: false });
        expect(cookie.domain.startsWith('.')).toBe(false);

        for (const tema of ['dark', 'light']) {
            if (tema === 'light') await opcoes.light.click();
            // Sem script a escolha já está no HTML: não há troca depois da pintura.
            const resposta = await page.goto(`${lado.base}/${prefixo}signin/`);
            expect(await resposta.text()).toContain(`<html data-c2f-appearance="${tema}"`);
            expect(resposta.headers()).toMatchObject({ vary: expect.stringContaining('Cookie'), 'cache-control': expect.stringMatching(/private|no-store/) });
            await expect(opcoes[tema]).toBeChecked();
            expect(await fundo(page)).toBe(FUNDO[tema]);
            await expect(page.locator('[data-login-social]')).toHaveCount(2);
            // Quadro de outro site (captcha): esquema claro, para o navegador não pôr fundo opaco sob ele.
            expect(await page.evaluate(() => { const q = document.body.appendChild(document.createElement('iframe')), e = getComputedStyle(q).colorScheme; q.remove(); return e; })).toBe('light');
            await assentar(page);
            expect((await contraste(page)).falhas, `${tema}: login`).toEqual([]);
            await capturar(page, `${idioma}-${largura}-${tema}-login`);
            await logar(page, 'senha-errada');
            await page.waitForLoadState('load');
            await expect(page.locator('#_gestor-form-logar')).toBeVisible();
            expect(await aparencia(page)).toBe(tema);
            await assentar(page);
            expect((await contraste(page)).falhas, `${tema}: erro`).toEqual([]);
            await capturar(page, `${idioma}-${largura}-${tema}-erro`);
            await page.goto(`${lado.base}/${prefixo}forgot-password/`);
            expect(await aparencia(page)).toBe(tema);
            await assentar(page);
            expect((await contraste(page)).falhas, `${tema}: recuperação`).toEqual([]);
            await capturar(page, `${idioma}-${largura}-${tema}-recuperacao`);
        }

        await opcoes.original.click();
        await page.goto(`${lado.base}/${prefixo}signin/`);
        expect([await aparencia(page), await fundo(page), (await cookies(page))[0].value]).toEqual(['original', fundoOriginal, 'original']);
        await capturar(page, `${idioma}-${largura}-original-login`);
        expect(erros).toEqual([]);
    });
}

test('dispositivo compartilhado: conta e visitante não trocam preferência, ao entrar, sair e trocar de conta', async ({ page }) => {
    const lado = gestor.ligada;
    gestor.preferir(lado, 901, 'dark');
    gestor.preferir(lado, 902, 'classic');
    await isolar(page, lado);
    await page.goto(`${lado.base}/signin/`);
    await page.getByRole('radio', { name: 'Claro' }).click();
    for (const [conta, tema] of [[901, 'dark'], [902, 'classic']]) {
        await page.goto(`${lado.base}/signin/`);
        expect(await aparencia(page)).toBe('light');
        await page.locator('[name="usuario"]').fill(CONTAS[conta]);
        await page.locator('[name="senha"]').fill(SENHA);
        await Promise.all([page.waitForURL((u) => !u.pathname.includes('signin'), { waitUntil: 'commit' }), page.locator('#_gestor-form-logar [type="submit"]').click()]);
        await page.goto(`${lado.base}/dashboard/`);
        expect(await aparencia(page), 'o painel segue a conta').toBe(tema);
        await page.goto(`${lado.base}/signout/`);
        await page.goto(`${lado.base}/signin/`);
        expect([await aparencia(page), (await cookies(page)).map((c) => c.value)], 'a tela pública segue o visitante').toEqual(['light', ['light']]);
        expect(gestor.ler(lado, conta), 'a conta não recebeu a escolha').toBe(tema);
    }
    // Sem o cookie, a saída também não deixa nada da conta.
    await page.context().clearCookies();
    await page.goto(`${lado.base}/signin/`);
    expect([await aparencia(page), await cookies(page)]).toEqual(['original', []]);
});

const sql = (lado, comando) => execFileSync('php', ['-r', '$p=new PDO("sqlite:".$argv[1],null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$p->exec("PRAGMA busy_timeout=5000");$p->exec($argv[2]);', lado.banco, comando], { cwd: RAIZ });
const codigo = (segredo) => execFileSync('php', ['-r', 'require "gestor/bibliotecas/2fa.php"; echo two_factor_hotp($argv[1], (int)floor(time() / 30));', segredo], { cwd: RAIZ, encoding: 'utf8' }).trim();
/** Senha certa, com o segundo fator pendente na sessão: a tela seguinte é a real. */
const pendente = async (page, lado, prefixo, opcao) => {
    await page.goto(`${lado.base}/${prefixo}signin/`);
    await page.getByRole('radio', { name: opcao }).click();
    await logar(page, SENHA);
    await page.waitForURL(/signin-2fa/);
    await page.waitForLoadState('load');
};

for (const [idioma, prefixo, largura, tema] of [['pt-br', '', 393, 'dark'], ['en', 'en/', 1440, 'light']]) test(`segundo fator, verificação em ${idioma}: campo, erro e entrada no ${tema}`, async ({ page }) => {
    const lado = gestor.ligada, segredo = 'JBSWY3DPEHPK3PXP', [, claro, escuro, original] = TEXTOS[idioma];
    sql(lado, `UPDATE usuarios SET two_factor_enabled=1, two_factor_type='app', two_factor_secret='${segredo}', two_factor_ultimo_passo=NULL WHERE id_usuarios=901`);
    try {
        await page.setViewportSize({ width: largura, height: 850 });
        await isolar(page, lado);
        await pendente(page, lado, prefixo, tema === 'dark' ? escuro : claro);
        const campo = page.locator('[name="codigo"]');
        expect(await aparencia(page)).toBe(tema);
        // A troca não recarrega nem apaga o código.
        await campo.fill('12');
        await page.getByRole('radio', { name: original }).click();
        await page.getByRole('radio', { name: tema === 'dark' ? escuro : claro }).click();
        await expect(campo).toHaveValue('12');
        expect((await contraste(page)).falhas, 'verificação').toEqual([]);
        await capturar(page, `2fa-${idioma}-${tema}`);
        await campo.fill('000000');
        await Promise.all([page.waitForResponse((r) => r.request().method() === 'POST'), page.locator('[name="_gestor-2fa"]').click()]);
        await page.waitForLoadState('load');
        expect([new URL(page.url()).pathname.includes('signin-2fa'), await aparencia(page)]).toEqual([true, tema]);
        expect((await contraste(page)).falhas, 'código errado').toEqual([]);
        await page.goto(`${lado.base}/${prefixo}signin-2fa/`);
        await campo.fill(codigo(segredo));
        await Promise.all([page.waitForURL((u) => !u.pathname.includes('signin'), { waitUntil: 'commit' }), page.locator('[name="_gestor-2fa"]').click()]);
    } finally {
        sql(lado, 'UPDATE usuarios SET two_factor_enabled=0, two_factor_type=NULL, two_factor_secret=NULL WHERE id_usuarios=901');
    }
});

test('segundo fator, configuração obrigatória: o QR no Escuro é o mesmo do Original', async ({ page }) => {
    const lado = gestor.ligada, env = path.join(RAIZ, 'gestor/autenticacoes', new URL(lado.base).hostname, '.env'), antes = fs.readFileSync(env);
    fs.appendFileSync(env, 'AUTH_2FA_REQUIRED=true\nSITE_LOGO=https://exemplo.test/logo.png\n');
    try {
        // A biblioteca do QR vem de um CDN; aqui, a cópia do repositório.
        await page.context().route((url) => url.origin !== lado.base, (rota) => (/qrcode/.test(rota.request().url())
            ? rota.fulfill({ contentType: 'text/javascript', path: path.join(RAIZ, 'gestor/assets/vendor/qrcodejs/1.0.0/qrcode.min.js') }) : rota.abort()));
        await pendente(page, lado, '', 'Escuro');
        const qr = page.locator('#seg-2fa-qr');
        await expect(qr.locator('img')).toBeVisible();
        await expect(qr).toHaveAttribute('data-otpauth', /^otpauth:/);
        // Só o miolo: a borda e os cantos arredondados mostram a cor do tema.
        const miolo = async () => { await assentar(page); const c = await qr.boundingBox(); return page.screenshot({ clip: { x: Math.ceil(c.x) + 4, y: Math.ceil(c.y) + 4, width: Math.floor(c.width) - 9, height: Math.floor(c.height) - 9 } }); };
        const fotos = {};
        for (const [tema, nome] of [['dark', 'Escuro'], ['light', 'Claro'], ['original', 'Original']]) {
            await page.getByRole('radio', { name: nome }).click();
            expect(await aparencia(page)).toBe(tema);
            await expect(qr, `${tema}: margem do código`).toHaveCSS('background-color', 'rgb(255, 255, 255)');
            // No Original valem as cores de sempre, que não são deste recurso.
            if (tema !== 'original') expect((await contraste(page)).falhas, `${tema}: configuração`).toEqual([]);
            // Logo do projeto: fundo claro só no Escuro.
            await expect(page.locator('header img')).toHaveCSS('background-color', tema === 'dark' ? 'rgb(226, 232, 240)' : 'rgba(0, 0, 0, 0)');
            fotos[tema] = await miolo();
            await capturar(page, `2fa-qr-${tema}`);
        }
        expect(fotos.dark.equals(fotos.original), 'mesmos pontos, claros e escuros, do Original').toBe(true);
        expect(fotos.light.equals(fotos.original)).toBe(true);
    } finally {
        fs.writeFileSync(env, antes);
    }
});

test('redefinição e página comum com o layout; motor desligado não deixa rastro', async ({ page }) => {
    const { ligada, desligada } = gestor;
    // Página de exemplo e telas que dependem de etapa anterior: o mesmo layout, servido pelo roteador.
    execFileSync('php', ['-r', `$p=new PDO("sqlite:".$argv[1]);foreach(["redefinir-senha"] as $id){$p->exec("INSERT INTO paginas (id_usuarios,nome,id,language,caminho,layout_id,tipo,html,css_precompiled,framework_css,sem_permissao,status,versao) SELECT 1,nome,'exemplo-'||id,language,'exemplo-'||id||'/',layout_id,'pagina',html,css_precompiled,framework_css,1,'A',1 FROM paginas WHERE id='$id' AND language='pt-br'");}`, ligada.banco], { cwd: RAIZ });
    await page.context().addCookies([{ name: '_C2FCAP_INVALIDO', value: 'dark', url: ligada.base }]);
    await isolar(page, ligada);
    await page.goto(`${ligada.base}/signin/`);
    await page.getByRole('radio', { name: 'Escuro' }).click();
    for (const rota of ['exemplo-redefinir-senha/', 'signup/']) {
        const resposta = await page.goto(`${ligada.base}/${rota}`);
        expect(resposta.status(), rota).toBe(200);
        expect(await aparencia(page), rota).toBe('dark');
        await assentar(page);
        expect((await contraste(page)).falhas, rota).toEqual([]);
        await capturar(page, rota.replace('/', ''));
    }

    const outra = await page.context().browser().newContext(), sem = await outra.newPage();
    const html = await (await sem.goto(`${desligada.base}/signin/`)).text();
    for (const resto of ['data-c2f-appearance', 'acesso-aparencia', 'aparencia-acesso', 'data-c2f-area-tema', '_C2FCAP']) expect(html).not.toContain(resto);
    await outra.close();
});

test('fonte instalada sai do contents pelo endereço do dist, com tipo e cache', async ({ request }) => {
    const { ligada } = gestor, url = new URL(ligada.base), pasta = path.join(path.dirname(ligada.banco), 'contents/fonts/themes/meu-projeto');
    fs.mkdirSync(pasta, { recursive: true });
    fs.writeFileSync(path.join(pasta, 'inter-400.woff2'), 'wOF2conteudo');
    const pedir = (rota) => request.get(`http://127.0.0.1:${url.port}${rota}`, { headers: { Host: url.host } });
    const fonte = await pedir('/dist/fonts/themes/meu-projeto/inter-400.woff2');
    expect([fonte.status(), await fonte.text()]).toEqual([200, 'wOF2conteudo']);
    expect(fonte.headers()).toMatchObject({ 'content-type': 'font/woff2', 'cache-control': expect.stringContaining('public, max-age=') });
    expect((await pedir('/dist/fonts/themes/meu-projeto/%2e%2e/%2e%2e/x.woff2')).status()).toBeGreaterThanOrEqual(400);
    expect((await pedir('/dist/fonts/themes/meu-projeto/nao-existe.woff2')).status()).toBe(404);
});
