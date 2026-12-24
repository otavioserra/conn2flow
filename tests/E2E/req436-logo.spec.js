/**
 * REQ-436 (BL-153): o marcador da origem do logo, trocado pelo Gestor real, e o fundo claro só no logo do projeto, no Escuro.
 * Em desenvolvimento o Gestor lê o layout das fontes.
 *
 *   npx playwright test tests/E2E/req436-logo.spec.js --reporter=line
 */
import { expect, test } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { NAVEGADOR, subirGestor } from './apoio/gestor-sqlite.js';

test.use({ ...NAVEGADOR, trace: 'off' });
test.describe.configure({ timeout: 120_000 });

const RAIZ = path.resolve(__dirname, '../..');
const CAPTURAS = process.env.C2F_ACESSO_CAPTURAS;
let gestor;

test.beforeAll(async () => {
    gestor = await subirGestor();
    const lado = gestor.ligada;
    execFileSync('php', ['tests/Fixtures/req428/preparar.php', lado.banco, new URL(lado.base).hostname, 'true'], { cwd: RAIZ });
});
test.afterAll(() => gestor?.parar());

test('logo do Core sem fundo claro; logo do projeto com o mesmo final, com ele', async ({ page }) => {
    const lado = gestor.ligada, host = new URL(lado.base).hostname;
    const env = path.join(RAIZ, 'gestor/autenticacoes', host, '.env'), antes = fs.readFileSync(env);
    const pasta = path.join(path.dirname(lado.banco), 'contents/files/images');
    fs.mkdirSync(pasta, { recursive: true });
    fs.copyFileSync(path.join(RAIZ, 'gestor/assets/images/LogomarcaIcone.png'), path.join(pasta, 'logo-principal.png'));
    await page.context().route((url) => url.origin !== lado.base, (rota) => rota.abort());

    const logo = page.locator('header img');
    const conferir = async (nome, origem, fundoEscuro) => {
        for (const prefixo of ['', 'en/']) {
            await page.context().clearCookies();
            const html = await (await page.goto(`${lado.base}/${prefixo}signin/`)).text();
            expect(html).not.toContain('pagina#logo-origem');
            await expect(logo).toHaveAttribute('data-c2f-logo', origem);
            await expect(logo).toHaveAttribute('src', /images\/logo-principal\.png/);
            expect(await logo.evaluate((img) => img.complete && img.naturalWidth > 0), 'imagem carregada').toBe(true);
            await expect(logo).toHaveCSS('background-color', 'rgba(0, 0, 0, 0)');
            await page.locator('[data-acesso-opcao="dark"] input').click();
            await expect(logo).toHaveCSS('background-color', fundoEscuro);
            if (CAPTURAS) await page.screenshot({ path: path.join(CAPTURAS, `logo-${nome}-${prefixo ? 'en' : 'pt-br'}-dark.png`) });
        }
    };

    try {
        await conferir('core', 'padrao', 'rgba(0, 0, 0, 0)');
        fs.appendFileSync(env, 'SITE_LOGO=files/images/logo-principal.png\n');
        await conferir('projeto', 'projeto', 'rgb(226, 232, 240)');
    } finally {
        fs.writeFileSync(env, antes);
    }
});
