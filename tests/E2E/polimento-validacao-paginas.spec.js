/**
 * Homologação de Temas: em Páginas, com o Layout escolhido pela interface, nome e caminho vazios param no navegador,
 * e a caixa de erros do rodapé mostra ícone e texto na mesma linha.
 *
 *   npx playwright test tests/E2E/polimento-validacao-paginas.spec.js --reporter=line
 *   C2F_POL_JS=<cópia de interface-tailwind.js> troca o runtime servido, para provar que o teste falha com o anterior.
 *   C2F_POL_PAGINAS=<cópia de admin-paginas.js> faz o mesmo com o JavaScript do módulo Páginas.
 *   C2F_POL_IMAGENS=<pasta> guarda telas.
 */
import { expect, test } from '@playwright/test';
import fs from 'node:fs';
import { DatabaseSync } from 'node:sqlite';
import { entrar, NAVEGADOR, subirGestor } from './apoio/gestor-sqlite.js';
import { DO_CORE, nomeDoTema } from './apoio/temas.js';

test.use({ ...NAVEGADOR, trace: 'off', actionTimeout: 20_000, contextOptions: { reducedMotion: 'reduce' } });
test.describe.configure({ timeout: 150_000 });

let gestor;
test.beforeAll(async () => { gestor = await subirGestor(); });
test.afterAll(() => gestor?.parar());
// O Gestor entrega o `.min.js`; aqui vale sempre o arquivo de autoria.
const FONTE = process.env.C2F_POL_JS || 'gestor/assets/interface/interface-tailwind.js';
const PAGINAS = process.env.C2F_POL_PAGINAS || 'gestor/modulos/admin-paginas/admin-paginas.js';
test.beforeEach(async ({ page }) => {
    await page.route('**/interface/interface-tailwind.js*', (r) => r.fulfill({ contentType: 'text/javascript', body: fs.readFileSync(FONTE) }));
    await page.route(/\/admin-paginas\/[^?]*\.js(\?|$)/, (r) => r.fulfill({ contentType: 'text/javascript', body: fs.readFileSync(PAGINAS) }));
});

const FORM = 'form[data-c2f-form="tailwind"]';
const REGISTRO = '?id=404-pagina-nao-encontrada';
const MENSAGENS = {
    '': { vazio: 'É obrigatório preencher o campo', layout: 'É obrigatório selecionar pelo menos uma opção do campo Layout.' },
    'en/': { vazio: 'It is mandatory to fill in the field', layout: /Layout/ },
};
const foto = async (page, nome) => { if (process.env.C2F_POL_IMAGENS) await page.screenshot({ path: `${process.env.C2F_POL_IMAGENS}/${nome}.png` }); };
const enviar = (page) => page.locator(`${FORM} button[type="submit"]`).last().click();

/** Conta (e segura) os envios do formulário; os pedidos AJAX do editor seguem. */
async function gravacoes(page, base) {
    const enviados = [];
    await page.route((u) => u.origin === base, (r) => {
        if (r.request().method() !== 'POST' || !r.request().isNavigationRequest()) return r.fallback();
        enviados.push(r.request().postData() ?? '');
        return r.fulfill({ status: 204, body: '' });
    });
    return enviados;
}

/** Escolhe o layout como o operador: abre o seletor e clica numa opção diferente da atual. */
async function escolherLayout(page) {
    const select = page.locator(`${FORM} select[name="layout"]`), antes = await select.inputValue();
    await page.locator('.c2fc-select', { has: page.locator('select[name="layout"]') }).locator('.c2fc-select-gatilho').click();
    await page.locator('[role="option"]:visible').nth(3).click();
    await expect(select).not.toHaveValue(antes);
    await expect(select).not.toHaveValue('');
}

/** Medidas da caixa de erros: ícone, primeira linha e todas as linhas do texto. */
const medir = (page) => page.locator('[data-c2f-form-erros]').evaluate((caixa) => {
    const itens = [...caixa.querySelectorAll('li')], icone = caixa.querySelector('svg').getBoundingClientRect(), c = caixa.getBoundingClientRect();
    const linhas = itens.map((li) => { const r = document.createRange(); r.selectNodeContents(li); return [...r.getClientRects()].map((q) => ({ esq: q.left, dir: q.right, meio: q.top + q.height / 2 })); });
    return { icone: { dir: icone.right, meio: icone.top + icone.height / 2, larg: icone.width }, linhas, altura: c.height, linha: parseFloat(getComputedStyle(itens[0]).lineHeight), dir: c.right };
});
function conferirCaixa(m, onde) {
    expect(m.icone.larg, onde).toBeGreaterThan(12);
    expect(Math.abs(m.icone.meio - m.linhas[0][0].meio), `${onde}: ícone na altura da primeira linha`).toBeLessThanOrEqual(2);
    for (const q of m.linhas.flat()) {
        expect(q.esq, `${onde}: texto ao lado do ícone`).toBeGreaterThanOrEqual(m.icone.dir + 4);
        expect(q.dir, `${onde}: texto dentro da caixa`).toBeLessThanOrEqual(m.dir);
    }
}

for (const tema of [null, ...DO_CORE]) for (const largura of [1440, 393]) test(`adicionar, ${nomeDoTema(tema)}, ${largura} px: com layout escolhido, nome e caminho vazios param no navegador`, async ({ page }) => {
    const lado = tema ? gestor.ligada : gestor.desligada;
    if (tema) gestor.preferir(lado, 901, tema);
    await page.setViewportSize({ width: largura, height: 900 });
    await entrar(page, lado, 901);
    const enviados = await gravacoes(page, lado.base);
    for (const [idioma, textos] of Object.entries(MENSAGENS)) {
        const onde = `${tema ?? 'desligado'}-${largura}-${idioma ? 'en' : 'pt-br'}`;
        await page.goto(`${lado.base}/${idioma}admin-paginas/adicionar/`);
        const nome = page.locator('[name="pagina-nome"]'), caminho = page.locator('[name="paginaCaminho"]'), itens = page.locator('[data-c2f-form-erros] li');
        if (tema) await expect(page.locator('html')).toHaveAttribute('data-c2f-appearance', tema);

        await enviar(page);
        await expect(itens).toHaveCount(3);
        conferirCaixa(await medir(page), `${onde} três erros`);

        await escolherLayout(page);
        await enviar(page);
        await expect(nome).toBeFocused();
        await expect(nome).toBeInViewport();
        await expect(itens).toHaveCount(2);
        for (const campo of [nome, caminho]) {
            await expect(campo).toHaveAttribute('aria-invalid', 'true');
            await expect(campo).toHaveAccessibleDescription(new RegExp(textos.vazio));
        }
        await foto(page, `campo-${onde}`);

        // Só o layout falta: um erro, uma linha (é a caixa da captura da homologação).
        await page.reload();
        await nome.fill('Nome válido');
        await caminho.fill('nome-valido/');
        await enviar(page);
        await expect(itens).toHaveText([textos.layout]);
        const uma = await medir(page);
        conferirCaixa(uma, `${onde} um erro`);
        if (largura === 1440) expect(uma.altura, `${onde}: um erro ocupa uma linha`).toBeLessThan(uma.linha * 2 + 24);
        await page.locator('[data-c2f-form-erros]').scrollIntoViewIfNeeded();
        await foto(page, `caixa-${onde}`);

        // Mensagem longa: quebra sem descer para baixo do ícone.
        await itens.first().evaluate((li) => { li.textContent = `${'mensagem longa '.repeat(40)}${'x'.repeat(300)}`; });
        const longa = await medir(page);
        expect(new Set(longa.linhas[0].map((q) => Math.round(q.meio))).size).toBeGreaterThan(2);
        conferirCaixa(longa, `${onde} mensagem longa`);
        expect(enviados, onde).toEqual([]);
    }
});

test('editar e clonar, em Páginas e no Publicador: trocar o layout não libera nome e caminho vazios', async ({ page }) => {
    const lado = gestor.desligada;
    await page.setViewportSize({ width: 1440, height: 900 });
    await entrar(page, lado, 901);
    const enviados = await gravacoes(page, lado.base);
    for (const rota of [`admin-paginas/editar/${REGISTRO}`, `admin-paginas/clonar/${REGISTRO}`, 'publisher-pages/adicionar/', `publisher-pages/editar/${REGISTRO}`, `publisher-pages/clonar/${REGISTRO}`]) {
        await page.goto(`${lado.base}/${rota}`);
        if (await page.locator(`${FORM} select[name="layout"]`).count()) await escolherLayout(page);
        else expect(rota, 'Páginas sempre tem o seletor de layout').not.toContain('admin-paginas');
        await page.locator('[name="pagina-nome"]').fill('');
        await page.locator('[name="paginaCaminho"]').fill('');
        await enviar(page);
        await expect(page.locator('[name="pagina-nome"]'), rota).toBeFocused({ timeout: 15_000 });
        await expect(page.locator('[data-c2f-form-erros] li').first()).toContainText(MENSAGENS[''].vazio);
        await expect(page.locator('[name="paginaCaminho"]')).toHaveAttribute('aria-invalid', 'true');
        conferirCaixa(await medir(page), rota);
        expect(enviados, rota).toEqual([]);
    }
});

// O caminho é refeito pela tela 400 ms depois da tecla: apagado, virava "/" (a página inicial) e passava na regra.
test('caminho apagado continua vazio e é barrado, logo após a tecla e depois do atraso; "/" digitado vale', async ({ page }) => {
    const lado = gestor.desligada, atraso = () => page.waitForTimeout(700);
    await page.setViewportSize({ width: 1440, height: 900 });
    await entrar(page, lado, 901);
    const enviados = await gravacoes(page, lado.base);
    const nome = page.locator('[name="pagina-nome"]'), caminho = page.locator('[name="paginaCaminho"]');
    const barrado = async (onde, campo = caminho) => {
        await enviar(page);
        await expect(campo, onde).toBeFocused();
        await expect(campo, onde).toHaveAccessibleDescription(new RegExp(MENSAGENS[''].vazio));
        expect(enviados, onde).toEqual([]);
    };
    const apagar = async (campo) => { await campo.click(); await page.keyboard.press('Control+A'); await page.keyboard.press('Delete'); };
    for (const rota of ['adicionar/', `editar/${REGISTRO}`, `clonar/${REGISTRO}`]) {
        await page.goto(`${lado.base}/admin-paginas/${rota}`);
        await escolherLayout(page);
        await apagar(nome);
        await nome.pressSequentially('Minha Página');
        await expect(caminho, `${rota}: gerado pelo nome`).toHaveValue('minha-pagina/');

        await apagar(caminho);
        await barrado(`${rota} envio imediato`);
        await atraso();
        await expect(caminho).toHaveValue('');
        await barrado(`${rota} depois do atraso`);

        await caminho.pressSequentially('   ');
        await atraso();
        await expect(caminho).toHaveValue('');
        await barrado(`${rota} só espaços`);

        // Passar pelo campo vazio com o teclado também dispara a tecla (o Shift solta dentro dele).
        await caminho.focus();
        await page.keyboard.press('Tab');
        await page.keyboard.press('Shift+Tab');
        await expect(caminho).toBeFocused();
        await atraso();
        await expect(caminho).toHaveValue('');
        await barrado(`${rota} Tab`);

        await apagar(nome);
        await nome.pressSequentially('   ');
        await atraso();
        await expect(caminho, `${rota}: nome em branco não gera caminho`).toHaveValue('');
        await barrado(`${rota} nome em branco`, nome);

        await nome.fill('Página inicial');
        await caminho.pressSequentially('/');
        await atraso();
        await expect(caminho).toHaveValue('/');
        await enviar(page);
        await expect.poll(() => enviados.length, rota).toBe(1);
        expect(enviados.pop()).toMatch(/name="paginaCaminho"\r\n\r\n\/\r\n/);
    }
    // Página que já é a inicial: abre com "/" e salva sem tocar no caminho.
    const db = new DatabaseSync(lado.banco, { timeout: 10_000 });
    let id; try { id = db.prepare("SELECT id FROM paginas WHERE caminho='/' AND language='pt-br' AND status='A'").get()?.id; } finally { db.close(); }
    await page.goto(`${lado.base}/admin-paginas/editar/?id=${id}`);
    await expect(caminho).toHaveValue('/');
    await enviar(page);
    await expect.poll(() => enviados.length, { timeout: 15_000 }).toBe(1);
    expect(enviados[0]).toMatch(/name="paginaCaminho"\r\n\r\n\/\r\n/);
});

// Com HTML novo o editor segura o envio, gera o CSS do layout escolhido e reenvia sozinho.
test('layout escolhido e HTML novo no editor: o reenvio também para no navegador; válido grava', async ({ page }) => {
    const lado = gestor.desligada;
    await page.setViewportSize({ width: 1440, height: 900 });
    await entrar(page, lado, 901);
    const posts = [];
    page.on('request', (r) => { if (r.method() === 'POST' && r.isNavigationRequest()) posts.push(r.url()); });
    await page.goto(`${lado.base}/admin-paginas/adicionar/`);
    await escolherLayout(page);
    await page.evaluate((s) => document.querySelector(`${s} [name="html"]`).nextElementSibling.CodeMirror.setValue('<p class="mt-4">Polimento</p>'), FORM);
    await enviar(page);
    await expect(page.locator('[name="pagina-nome"]')).toBeFocused({ timeout: 20_000 });
    expect(posts).toEqual([]);

    await page.locator('[name="pagina-nome"]').fill('Página Polimento');
    await page.locator('[name="paginaCaminho"]').fill('polimento-valida/');
    // O nome e o caminho são refeitos pela tela alguns instantes depois da digitação.
    await expect(page.locator('[name="paginaCaminho"]')).toHaveValue('polimento-valida/');
    await Promise.all([page.waitForNavigation({ timeout: 30_000 }), enviar(page)]);
    const db = new DatabaseSync(lado.banco, { timeout: 10_000 });
    try { expect(db.prepare("SELECT nome FROM paginas WHERE caminho='polimento-valida/'").get()?.nome).toBe('Página Polimento'); } finally { db.close(); }
});

// A tela de entrada não carrega o Lucide: a caixa fica como sempre foi, só com o texto, sem espaço de ícone.
test('a mesma caixa na tela de entrada (Perfil do Usuário)', async ({ page }) => {
    for (const largura of [1440, 393]) {
        await page.setViewportSize({ width: largura, height: 900 });
        await page.goto(`${gestor.desligada.base}/signin/`);
        await page.locator('#_gestor-form-logar').evaluate((f) => f.requestSubmit());
        await expect(page.locator('[data-c2f-form-erros] li').first()).toBeVisible();
        const recuo = await page.locator('[data-c2f-form-erros]').evaluate((c) => {
            const r = document.createRange(); r.selectNodeContents(c.querySelector('li'));
            return r.getBoundingClientRect().left - c.getBoundingClientRect().left - parseFloat(getComputedStyle(c).paddingLeft);
        });
        expect(recuo).toBeLessThanOrEqual(2);
        await foto(page, `entrada-${largura}`);
    }
});
