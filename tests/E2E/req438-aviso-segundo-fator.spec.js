/**
 * REQ-438: `/signin-2fa/` e `/oauth-authenticate-2fa/` mostram o motivo da recusa, e o texto entre os marcadores de variável
 * não vira SQL na página pronta nem no editor. Gestor real (PHP, sessão, roteador) sobre SQLite.
 *
 *   npx playwright test tests/E2E/req438-aviso-segundo-fator.spec.js --reporter=line
 */
import { expect, test } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { CONTAS, entrar, NAVEGADOR, SENHA, subirGestor } from './apoio/gestor-sqlite.js';

test.use({ ...NAVEGADOR, trace: 'off', contextOptions: { reducedMotion: 'reduce' } });
test.describe.configure({ timeout: 120_000 });

const RAIZ = path.resolve(__dirname, '../..');
const CAPTURAS = process.env.C2F_AVISO_CAPTURAS;
const SEGREDO = 'JBSWY3DPEHPK3PXP';
const recursos = JSON.parse(fs.readFileSync(path.join(RAIZ, 'gestor/modulos/perfil-usuario/perfil-usuario.json'), 'utf8')).resources;
const texto = (idioma, id) => recursos[idioma].variables.find((v) => v.id === id).value;
let gestor;

test.beforeAll(async () => {
    gestor = await subirGestor();
    // A autenticação OAuth só atende os perfis desta lista: entra o da conta fictícia.
    const perfil = execFileSync('php', ['-r', 'echo (new PDO("sqlite:".$argv[1]))->query("SELECT id_usuarios_perfis FROM usuarios WHERE id_usuarios=901")->fetchColumn();', gestor.ligada.banco], { encoding: 'utf8' }).trim();
    fs.appendFileSync(path.join(RAIZ, 'gestor/autenticacoes', new URL(gestor.ligada.base).hostname, '.env'), `AUTH_API_ALLOWED_PROFILES=${perfil}\n`);
});
test.afterAll(async () => { await gestor?.parar(); });

const sql = (lado, comando, ...valores) => execFileSync('php', ['-r', '$p=new PDO("sqlite:".$argv[1],null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$p->exec("PRAGMA busy_timeout=5000");$p->prepare($argv[2])->execute(array_slice($argv,3));', lado.banco, comando, ...valores], { cwd: RAIZ });
const passo = () => Math.floor(Date.now() / 30000);
const codigo = (contador) => execFileSync('php', ['-r', 'require "gestor/bibliotecas/2fa.php"; echo two_factor_hotp($argv[1], (int)$argv[2]);', SEGREDO, String(contador)], { cwd: RAIZ, encoding: 'utf8' }).trim();
const fator = (lado) => sql(lado, "UPDATE usuarios SET two_factor_enabled=1, two_factor_type='app', two_factor_secret=? WHERE id_usuarios=901", SEGREDO);

const enviar = async (page, valor, botao = '_gestor-2fa') => {
    await page.locator('[name="codigo"]').fill(valor);
    await Promise.all([page.waitForResponse((r) => r.request().method() === 'POST'), page.locator(`[name="${botao}"]`).click()]);
    await page.waitForLoadState('load');
};
/** O aviso está à vista, inteiro na tela, com o texto dos recursos, e sai com o OK. */
const conferirAviso = async (page, esperado, nome) => {
    const aviso = page.getByRole('alertdialog');
    await expect(aviso, nome).toBeVisible();
    await expect(aviso.locator('[data-c2f-modal-mensagem]')).toHaveText(esperado);
    const caixa = await aviso.boundingBox(), tela = page.viewportSize();
    expect(Math.min(caixa.x, caixa.y), nome).toBeGreaterThanOrEqual(0);
    expect([caixa.x + caixa.width <= tela.width, caixa.y + caixa.height <= tela.height], nome).toEqual([true, true]);
    if (CAPTURAS) await page.screenshot({ path: path.join(CAPTURAS, `${nome}.png`) });
    await aviso.getByRole('button').click();
    await expect(aviso).toBeHidden();
};

for (const [idioma, prefixo] of [['pt-br', ''], ['en', 'en/']]) for (const largura of [1280, 393]) {
    test(`segundo fator, ${idioma}, ${largura}px: código errado, vencido e tentativas esgotadas`, async ({ page }) => {
        const lado = gestor.ligada, nome = (caso) => `${idioma}-${largura}-${caso}`, erros = [], recusa = texto(idioma, 'security-2fa-code-invalid');
        page.on('pageerror', (e) => erros.push(e.message));
        fator(lado);
        await page.setViewportSize({ width: largura, height: 850 });
        await page.context().route((url) => url.origin !== lado.base, (rota) => rota.abort());
        const pendente = async () => {
            await page.goto(`${lado.base}/${prefixo}signin/`);
            await page.locator('#_gestor-form-logar [name="usuario"]').fill(CONTAS[901]);
            await page.locator('#_gestor-form-logar [name="senha"]').fill(SENHA);
            await Promise.all([page.waitForURL(/signin-2fa/), page.locator('#_gestor-form-logar [type="submit"]').click()]);
            await page.waitForLoadState('load');
        };
        await pendente();
        await expect(page.getByRole('alertdialog'), 'sem recusa não há aviso').toBeHidden();

        await enviar(page, '000000');
        await conferirAviso(page, recusa, nome('errado'));
        await page.reload();
        await expect(page.getByRole('alertdialog'), 'o aviso aparece uma vez').toBeHidden();
        await enviar(page, codigo(passo() - 20));
        await conferirAviso(page, recusa, nome('codigo-vencido'));

        // O limite é de 5: na quinta recusa o login recomeça, com o motivo à vista.
        for (let i = 0; i < 2; i++) { await enviar(page, '000000'); await conferirAviso(page, recusa, nome(`errado-${i}`)); }
        await enviar(page, '000000');
        expect(new URL(page.url()).pathname).toBe(`/${prefixo}signin/`);
        await conferirAviso(page, recusa, nome('esgotado'));

        await pendente();
        await enviar(page, codigo(passo()));
        expect(page.url()).not.toContain('signin');
        expect(erros).toEqual([]);
    });

    test(`segundo fator da autenticação OAuth, ${idioma}, ${largura}px: código errado`, async ({ page }) => {
        const lado = gestor.ligada;
        fator(lado);
        await page.setViewportSize({ width: largura, height: 850 });
        await page.context().route((url) => url.origin !== lado.base, (rota) => rota.abort());
        await page.goto(`${lado.base}/${prefixo}oauth-authenticate/`);
        await page.locator('[name="usuario"]').fill(CONTAS[901]);
        await page.locator('[name="senha"]').fill(SENHA);
        await Promise.all([page.waitForURL(/oauth-authenticate-2fa/), page.locator('form:has([name="senha"]) [type="submit"]').first().click()]);
        await page.waitForLoadState('load');
        await enviar(page, '000000', '_gestor-oauth-2fa');
        await conferirAviso(page, texto(idioma, 'security-2fa-code-invalid'), `oauth-${idioma}-${largura}`);
    });
}

test('marcador com aspas ou JavaScript fica como texto na página e no editor', async ({ page }) => {
    const lado = gestor.desligada;
    // Sem o escape, as duas partes se juntam na consulta e formam o id da variável.
    const marcador = "@[[global'||'-438]]@";
    sql(lado, "INSERT INTO variaveis (language,id,valor,tipo) VALUES ('pt-br','global-438','VALOR-438-GLOBAL','string')");
    const trecho = "[['[data-docs-expand-all]', true], ['[data-docs-collapse-all]', false]]";
    sql(lado, "INSERT INTO paginas (id_usuarios,nome,id,language,caminho,layout_id,tipo,html,framework_css,sem_permissao,status,versao) SELECT 1,nome,'exemplo-438',language,'exemplo-438/',layout_id,'pagina',?,framework_css,1,'A',1 FROM paginas WHERE id='redefinir-senha' AND language='pt-br'",
        `<p id="alvo-438">${marcador}</p><script>window.par438 = ${trecho};</script>`);
    await entrar(page, lado, 901);
    const antes = gestor.log().length;
    await page.goto(`${lado.base}/exemplo-438/`);
    await expect(page.locator('#alvo-438')).toHaveText(marcador);
    expect(await page.evaluate(() => window.par438.length)).toBe(2);
    const editor = await page.goto(`${lado.base}/admin-paginas/editar/?id=exemplo-438`);
    expect([editor.status(), (await editor.text()).includes('data-docs-expand-all')]).toEqual([200, true]);
    expect(await editor.text()).not.toContain('VALOR-438');
    expect(gestor.log().slice(antes)).not.toMatch(/SQLITE_QUERY_FAILED|PHP (Warning|Fatal)/);
});
