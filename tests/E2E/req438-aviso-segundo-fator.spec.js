/**
 * REQ-438: `/signin-2fa/` mostra o motivo da recusa, no fluxo comum e no de administrador, e o texto entre os marcadores de
 * variável não vira SQL na página pronta nem no editor. Gestor real (PHP, sessão, roteador) sobre SQLite.
 *
 *   npx playwright test tests/E2E/req438-aviso-segundo-fator.spec.js --reporter=line
 */
import { expect, test } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { createHash } from 'node:crypto';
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
/** Limite de tentativas da conta de teste: fica em arquivo, fora do banco temporário. */
const LIMITE = path.join(RAIZ, 'gestor/logs/api', `login_throttle_${createHash('md5').update('login_throttle_2fa:901_').digest('hex')}.cache`);
let gestor;

test.beforeAll(async () => { gestor = await subirGestor(); });
test.beforeEach(() => fs.rmSync(LIMITE, { force: true }));
test.afterAll(async () => { fs.rmSync(LIMITE, { force: true }); await gestor?.parar(); });

const sql = (lado, comando, ...valores) => execFileSync('php', ['-r', '$p=new PDO("sqlite:".$argv[1],null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$p->exec("PRAGMA busy_timeout=5000");$p->prepare($argv[2])->execute(array_slice($argv,3));', lado.banco, comando, ...valores], { cwd: RAIZ });
const passo = () => Math.floor(Date.now() / 30000);
const codigo = (contador) => execFileSync('php', ['-r', 'require "gestor/bibliotecas/2fa.php"; echo two_factor_hotp($argv[1], (int)$argv[2]);', SEGREDO, String(contador)], { cwd: RAIZ, encoding: 'utf8' }).trim();
const politica = (lado, valor) => {
    const arquivo = path.join(RAIZ, 'gestor/autenticacoes', new URL(lado.base).hostname, '.env');
    fs.writeFileSync(arquivo, fs.readFileSync(arquivo, 'utf8').replace(/^AUTH_2FA_ADMIN_REQUIRED=.*\n/m, '') + `AUTH_2FA_ADMIN_REQUIRED=${valor}\n`);
};
const fator = (lado, ligado) => sql(lado, 'UPDATE usuarios SET two_factor_enabled=?, two_factor_type=?, two_factor_secret=?, two_factor_ultimo_passo=NULL WHERE id_usuarios=901', ligado ? '1' : '0', ligado ? 'app' : '', ligado ? SEGREDO : '');
const vencer = (lado) => sql(lado, "UPDATE sessoes_variaveis SET valor=json_set(valor, '$.em', 1) WHERE variavel='pending_2fa'");

const enviar = async (page, campo, valor) => {
    await page.locator(`[name="${campo}"]`).fill(valor);
    await Promise.all([page.waitForResponse((r) => r.request().method() === 'POST'), page.locator('[name="_gestor-2fa"]').click()]);
    await page.waitForLoadState('load');
};
/** Entra com a senha e para na tela do segundo fator. */
const abrirDesafio = async (page, lado, prefixo) => {
    await page.goto(`${lado.base}/${prefixo}signin/`);
    await page.locator('#_gestor-form-logar [name="usuario"]').fill(CONTAS[901]);
    await page.locator('#_gestor-form-logar [name="senha"]').fill(SENHA);
    await Promise.all([page.waitForURL(/signin-2fa/), page.locator('#_gestor-form-logar [type="submit"]').click()]);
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

for (const fluxo of ['comum', 'administrador']) for (const [idioma, prefixo] of [['pt-br', ''], ['en', 'en/']]) for (const largura of [1280, 393]) {
    test(`fluxo ${fluxo}, ${idioma}, ${largura}px: código errado, repetido e expirado`, async ({ page }) => {
        const lado = gestor.ligada, nome = (caso) => `${fluxo}-${idioma}-${largura}-${caso}`, erros = [];
        page.on('pageerror', (e) => erros.push(e.message));
        politica(lado, fluxo === 'administrador');
        fator(lado, true);
        await page.setViewportSize({ width: largura, height: 850 });
        await page.context().route((url) => url.origin !== lado.base, (rota) => rota.abort());
        const pendente = () => abrirDesafio(page, lado, prefixo);
        await pendente();
        await expect(page.getByRole('alertdialog'), 'sem recusa não há aviso').toBeHidden();

        await enviar(page, 'codigo', '000000');
        await conferirAviso(page, texto(idioma, 'security-2fa-code-invalid'), nome('errado'));
        await page.reload();
        await expect(page.getByRole('alertdialog'), 'o aviso aparece uma vez').toBeHidden();

        // Aceito uma vez, o mesmo código não vale de novo.
        const usado = passo();
        await enviar(page, 'codigo', codigo(usado));
        expect(page.url()).not.toContain('signin');
        await page.goto(`${lado.base}/${prefixo}signout/`);
        await pendente();
        await enviar(page, 'codigo', codigo(usado));
        await conferirAviso(page, texto(idioma, 'security-2fa-code-used'), nome('repetido'));

        await enviar(page, 'codigo', codigo(usado - 20));
        await conferirAviso(page, texto(idioma, 'security-2fa-code-invalid'), nome('codigo-vencido'));

        // O prazo do desafio acaba: a entrada recomeça e nem o código certo serve.
        vencer(lado);
        await enviar(page, 'codigo', codigo(passo() + 1));
        expect(new URL(page.url()).pathname).toBe(`/${prefixo}signin/`);
        await conferirAviso(page, texto(idioma, 'login-2fa-expired'), nome('expirado'));
        expect(erros).toEqual([]);
    });
}

for (const fluxo of ['comum', 'administrador']) for (const [idioma, prefixo] of [['pt-br', ''], ['en', 'en/']]) for (const largura of [1280, 393]) {
    test(`fluxo ${fluxo}, ${idioma}, ${largura}px: tentativas esgotadas`, async ({ page }) => {
        const lado = gestor.ligada, erros = [], recusa = texto(idioma, 'security-2fa-code-invalid');
        const nome = (caso) => `${fluxo}-${idioma}-${largura}-${caso}`, caminho = () => new URL(page.url()).pathname;
        page.on('pageerror', (e) => erros.push(e.message));
        politica(lado, fluxo === 'administrador');
        fator(lado, true);
        await page.setViewportSize({ width: largura, height: 850 });
        await page.context().route((url) => url.origin !== lado.base, (rota) => rota.abort());
        await abrirDesafio(page, lado, prefixo);

        // O limite é de 5: até a quarta recusa a tela é a mesma; na quinta o login recomeça, com o motivo à vista.
        for (let i = 1; i <= 4; i++) {
            await enviar(page, 'codigo', '000000');
            expect(caminho(), `recusa ${i}`).toBe(`/${prefixo}signin-2fa/`);
            await conferirAviso(page, recusa, nome(`recusa-${i}`));
        }
        await enviar(page, 'codigo', '000000');
        expect(caminho()).toBe(`/${prefixo}signin/`);
        await conferirAviso(page, recusa, nome('esgotado'));

        // O desafio terminou: a tela do segundo fator não abre sem nova senha.
        await page.goto(`${lado.base}/${prefixo}signin-2fa/`);
        expect(caminho()).toBe(`/${prefixo}signin/`);

        // O limite por conta é maior (10): quem refaz o login entra com o código certo.
        await abrirDesafio(page, lado, prefixo);
        await enviar(page, 'codigo', codigo(passo()));
        expect(page.url()).not.toContain('signin');
        expect(erros).toEqual([]);
    });
}

for (const [idioma, prefixo, largura] of [['pt-br', '', 393], ['en', 'en/', 1280]]) {
    test(`administrador com sessão limitada, ${idioma}, ${largura}px: senha errada, prazo vencido e código da matrícula`, async ({ page }) => {
        const lado = gestor.ligada;
        politica(lado, false);
        fator(lado, false);
        await page.setViewportSize({ width: largura, height: 850 });
        await entrar(page, lado, 901);
        politica(lado, true);
        await page.goto(`${lado.base}/${prefixo}signin-2fa/`);
        await enviar(page, 'senha', 'errada');
        await conferirAviso(page, 'pt-br' === idioma ? /Senha/ : /[Pp]assword/, `sessao-${idioma}-senha`);
        vencer(lado);
        await enviar(page, 'senha', SENHA);
        expect(new URL(page.url()).pathname, 'a tela seguinte é a mesma').toBe(`/${prefixo}signin-2fa/`);
        await conferirAviso(page, texto(idioma, 'login-2fa-expired'), `sessao-${idioma}-expirado`);
        await enviar(page, 'senha', SENHA);
        await enviar(page, 'codigo', '000000');
        await conferirAviso(page, texto(idioma, 'login-2fa-setup-invalid'), `sessao-${idioma}-matricula`);
    });
}

test('marcador com SQL ou JavaScript fica como texto na página e no editor', async ({ page }) => {
    const lado = gestor.desligada;
    const ataque = "@[[x' AND 0 UNION SELECT email FROM usuarios WHERE id_usuarios=901 -- ]]@";
    // Sem o escape, as duas partes se juntam na consulta e formam o id da variável.
    const partido = "@[[global'||'-438]]@";
    sql(lado, "INSERT INTO variaveis (language,id,valor,tipo) VALUES ('pt-br','global-438','VALOR-438-GLOBAL','string')");
    const trecho = "[['[data-docs-expand-all]', true], ['[data-docs-collapse-all]', false]]";
    sql(lado, "INSERT INTO paginas (id_usuarios,nome,id,language,caminho,layout_id,tipo,html,framework_css,sem_permissao,status,versao) SELECT 1,nome,'exemplo-438',language,'exemplo-438/',layout_id,'pagina',?,framework_css,1,'A',1 FROM paginas WHERE id='redefinir-senha' AND language='pt-br'",
        `<p id="alvo-438">${ataque}</p><p id="partido-438">${partido}</p><script>window.par438 = ${trecho};</script>`);
    await entrar(page, lado, 901);
    const antes = gestor.log().length;
    await page.goto(`${lado.base}/exemplo-438/`);
    await expect(page.locator('#alvo-438')).toHaveText(ataque);
    await expect(page.locator('#partido-438')).toHaveText(partido);
    expect(await page.evaluate(() => window.par438.length)).toBe(2);
    const editor = await page.goto(`${lado.base}/admin-paginas/editar/?id=exemplo-438`);
    expect([editor.status(), (await editor.text()).includes('data-docs-expand-all')]).toEqual([200, true]);
    expect(await editor.text()).not.toContain('VALOR-438');
    expect(gestor.log().slice(antes)).not.toMatch(/SQLITE_QUERY_FAILED|PHP (Warning|Fatal)/);
});
