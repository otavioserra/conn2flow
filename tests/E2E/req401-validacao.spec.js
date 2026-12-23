/**
 * REQ-401: a validação do navegador nas telas reais (Gestor em PHP sobre SQLite, ver tests/E2E/apoio/gestor-sqlite.js).
 *
 *   npx playwright test tests/E2E/req401-validacao.spec.js --reporter=line
 *   C2F_REQ401_JS=<cópia de interface-tailwind.js> troca o runtime servido, para provar que o teste falha com o anterior.
 *   C2F_REQ401_IMAGENS=<pasta> guarda telas do erro.
 *   C2F_REQ401_SAIDA=<arquivo.json> grava o levantamento das regras.
 */
import { expect, test } from '@playwright/test';
import fs from 'node:fs';
import { DatabaseSync } from 'node:sqlite';
import { entrar, NAVEGADOR, subirGestor } from './apoio/gestor-sqlite.js';

test.use({ ...NAVEGADOR, trace: 'off', viewport: { width: 1440, height: 900 }, contextOptions: { reducedMotion: 'reduce' } });
test.describe.configure({ timeout: 120_000 });

let gestor, lado;
test.beforeAll(async () => { gestor = await subirGestor(); lado = gestor.desligada; });
test.afterAll(() => gestor?.parar());
test.beforeEach(async ({ page }) => {
    await entrar(page, lado, 901);
    if (process.env.C2F_REQ401_JS) await page.route('**/interface/interface-tailwind.js*', (r) => r.fulfill({ contentType: 'text/javascript', body: fs.readFileSync(process.env.C2F_REQ401_JS) }));
});

const banco = (fn) => { const db = new DatabaseSync(lado.banco, { timeout: 10_000 }); try { return fn(db); } finally { db.close(); } };
const valor = (sql, ...p) => banco((db) => Object.values(db.prepare(sql).get(...p) ?? {})[0]);
/** Os módulos da REQ, com a coluna do banco (`campo` da regra) e o name real do controle. */
const MODULOS = {
    'admin-templates': { registro: 'sessao-com-2-colunas', campos: { nome: 'template-nome' } },
    'admin-paginas': { registro: '404-pagina-nao-encontrada', campos: { nome: 'pagina-nome', caminho: 'paginaCaminho' } },
    'publisher-pages': { registro: '404-pagina-nao-encontrada', campos: { nome: 'pagina-nome', caminho: 'paginaCaminho' } },
};
const OPCOES = ['adicionar', 'editar', 'clonar'];
const rota = (m, op) => `${m}/${op}/${op === 'adicionar' ? '' : `?id=${MODULOS[m].registro}`}`;
const FORM = 'form[data-c2f-form="tailwind"]';
const enviar = (page) => page.evaluate((s) => document.querySelector(s).requestSubmit(), FORM);
/** Barra o POST do formulário e guarda o corpo de cada um. */
async function interceptar(page) {
    const enviados = [];
    await page.route((u) => u.origin === lado.base, (r) => {
        if (r.request().method() !== 'POST' || !r.request().isNavigationRequest()) return r.fallback();
        enviados.push(r.request().postData() ?? '');
        return r.fulfill({ status: 204, body: '' });
    });
    return enviados;
}
/** O que o formulário enviaria agora (arquivo vira o nome), menos o que o editor e o global.js (CSRF) preenchem ao enviar. */
const corpo = (page) => page.evaluate((s) => [...new FormData(document.querySelector(s))].filter(([n]) => !['css_compiled', 'htmlWithValues', '_csrf_token'].includes(n)).map(([n, v]) => [n, typeof v === 'string' ? v : v.name]), FORM);
const preencher = (page, dados) => page.evaluate(([s, d]) => {
    const f = document.querySelector(s);
    for (const [nome, v] of Object.entries(d)) f.elements[nome].value = v;
    // O layout é obrigatório e nasce vazio na inclusão.
    const layout = f.elements.layout;
    if (layout && !layout.value) layout.value = [...layout.options].find((o) => o.value).value;
}, [FORM, dados]);

test('levantamento: toda regra que achava o campo continua nele, e as que não achavam passam a achar', async ({ page }) => {
    const linhas = [];
    for (const m of fs.readdirSync('gestor/modulos')) {
        const php = `gestor/modulos/${m}/${m}.php`;
        if (!fs.existsSync(php) || !/'validacao'\s*=>|interface_formulario_validacao/.test(fs.readFileSync(php, 'utf8'))) continue;
        const { nome: tabela, id: coluna } = JSON.parse(fs.readFileSync(`gestor/modulos/${m}/${m}.json`, 'utf8')).tabela ?? {};
        const registro = MODULOS[m]?.registro ?? banco((db) => {
            const colunas = tabela ? db.prepare(`PRAGMA table_info(${tabela})`).all().map((c) => c.name) : [];
            return colunas.length ? db.prepare(`SELECT ${coluna} v FROM ${tabela} WHERE status='A' ${colunas.includes('language') ? "AND language='pt-br'" : ''} LIMIT 1`).get()?.v : null;
        });
        for (const op of ['', ...OPCOES]) {
            if (/editar|clonar/.test(op) && !registro) continue;
            await page.goto(`${lado.base}/${m}/${op ? `${op}/` : ''}${/editar|clonar/.test(op) ? `?id=${registro}` : ''}`);
            linhas.push(...(await page.evaluate((s) => {
                const f = document.querySelector(s), nome = (el) => el && `${el.tagName.toLowerCase()}[name=${el.name}]`;
                return !f ? [] : Object.entries(window.gestor?.interface?.regrasValidacao ?? {}).map(([campo, d]) => {
                    const achados = [];
                    const antes = f.querySelector(`[name="${campo}"]`) || f.querySelector(`#${campo}`);
                    // Regra que nunca passa: o terceiro parâmetro devolve o controle que o runtime escolheu.
                    window.gestorInterfaceTailwind.validarFormulario(f, { [campo]: { identifier: d.identifier, rules: [{ type: 'regExp[/(?!)/]' }] } }, achados);
                    return { campo, identificador: d.identifier ?? null, tipos: d.rules.map((r) => r.type), antes: nome(antes) ?? null, depois: nome(achados[0]) ?? null, mesmo: antes === achados[0] };
                });
            }, FORM)).map((l) => ({ modulo: m, opcao: op || 'listar', ...l })));
        }
    }
    if (process.env.C2F_REQ401_SAIDA) fs.writeFileSync(process.env.C2F_REQ401_SAIDA, JSON.stringify(linhas, null, 1));
    expect(linhas.filter((l) => l.antes && !l.mesmo)).toEqual([]);
    const esperadas = Object.entries(MODULOS).flatMap(([m, { campos }]) => OPCOES.flatMap((op) => Object.entries(campos).map(([c, name]) => `${m}/${op} ${c} input[name=${name}]`)));
    expect(linhas.filter((l) => !l.antes && l.depois).map((l) => `${l.modulo}/${l.opcao} ${l.campo} ${l.depois}`).sort()).toEqual(esperadas.sort());
    expect(linhas.length).toBeGreaterThan(80);
});

const MENSAGENS = {
    '': { vazio: /É obrigatório preencher o campo/, curto: /deve ter no mínimo 3 caracteres/, barra: /É necessário definir no campo/ },
    'en/': { vazio: /It is mandatory to fill in the field/, curto: /must have at least 3 characters/, barra: /It is necessary to define/ },
};
for (const m of Object.keys(MODULOS)) test(`${m}: inválido fica no navegador com foco e mensagem; válido segue`, async ({ page }) => {
    const { campos } = MODULOS[m], enviados = await interceptar(page), bons = { [campos.nome]: 'Nome válido', ...(campos.caminho && { [campos.caminho]: 'nome-valido/' }) };
    for (const [idioma, textos] of Object.entries(MENSAGENS)) for (const op of OPCOES) {
        await page.goto(`${lado.base}/${idioma}${rota(m, op)}`);
        await preencher(page, bons);
        const antes = await corpo(page);
        const casos = [[campos.nome, '', textos.vazio], [campos.nome, 'ab', textos.curto], ...(campos.caminho ? [[campos.caminho, '', textos.vazio], [campos.caminho, 'sem-barra', textos.barra]] : [])];
        for (const [name, ruim, texto] of casos) {
            await preencher(page, { ...bons, [name]: ruim });
            await enviar(page);
            const campo = page.locator(`${FORM} [name="${name}"]`);
            await expect(campo, `${idioma}${m}/${op} ${name}="${ruim}"`).toBeFocused();
            await expect(campo).toBeInViewport();
            await expect(campo).toHaveAttribute('aria-invalid', 'true');
            await expect(page.locator('.c2fc-campo', { has: page.locator(`[name="${name}"]`) }).last().locator('[data-c2f-erro-regra]')).toHaveText(texto);
            await expect(page.locator('[data-c2f-form-erros] li')).toHaveText([texto]);
            await expect(page.locator('[data-c2f-modal="carregando"]')).toBeHidden();
            if (process.env.C2F_REQ401_IMAGENS && ruim === 'sem-barra') await page.screenshot({ path: `${process.env.C2F_REQ401_IMAGENS}/${m}-${op}-${idioma ? 'en' : 'pt-br'}.png` });
        }
        expect(enviados, `${idioma}${m}/${op}`).toEqual([]);
        await preencher(page, bons);
        expect(await corpo(page), 'barrar o envio não muda o que será enviado').toEqual(antes);
        await enviar(page);
        await expect.poll(() => enviados.length).toBe(1);
        expect(enviados.pop()).toContain('Nome válido');
        await expect(page.locator('[aria-invalid="true"], [data-c2f-erro-regra]')).toHaveCount(0);
    }
});

test('salvar de dentro da pré-visualização: o motivo aparece por cima dela', async ({ page }) => {
    const enviados = await interceptar(page);
    await page.goto(`${lado.base}/${rota('admin-templates', 'editar')}`);
    await preencher(page, { 'template-nome': '' });
    await page.locator('.editorHtmlVisual').evaluate((el) => el.dispatchEvent(new MouseEvent('mouseup', { bubbles: true, button: 0 })));
    await expect(page.locator('dialog.previsualizar')).toHaveAttribute('open', '');
    await enviar(page);
    await expect(page.locator('dialog.previsualizar [data-c2f-modal="alerta"]')).toBeVisible();
    await expect(page.locator('[data-c2f-modal="alerta"] [data-c2f-modal-mensagem]')).toHaveText(MENSAGENS[''].vazio);
    expect(enviados).toEqual([]);
});

// Com o CSS compilado defasado, o editor segura o envio, gera o CSS e reenvia por `$(form).trigger('submit')`, que não dispara o evento nativo.
test('HTML alterado no editor: o reenvio depois de gerar o CSS também é validado', async ({ page }) => {
    const enviados = await interceptar(page);
    await page.goto(`${lado.base}/${rota('admin-templates', 'editar')}`);
    await preencher(page, { 'template-nome': '' });
    const reenvios = await page.evaluateHandle((s) => { const r = []; window.jQuery(s).on('submit', (e) => r.push(!e.originalEvent)); return r; }, FORM);
    // Na mesma tarefa: uma captura de CSS da carga da página, ao terminar, deixaria o CSS em dia antes do envio.
    const alterarEEnviar = (html) => page.evaluate(([s, h]) => {
        document.querySelector(`${s} [name="html"]`).nextElementSibling.CodeMirror.setValue(h);
        window.htmlEditorCssCompiledOrigem = '';
        document.querySelector(s).requestSubmit();
    }, [FORM, html]);
    await alterarEEnviar('<p class="mt-4">REQ 401</p>');
    await expect(page.locator(`${FORM} [name="template-nome"]`)).toBeFocused({ timeout: 15_000 });
    expect(await reenvios.jsonValue()).toEqual([true]);
    expect(enviados).toEqual([]);
    // Corrigido o nome e mudado o HTML de novo, o editor volta a gerar o CSS antes de enviar.
    await preencher(page, { 'template-nome': 'Nome válido' });
    await alterarEEnviar('<p class="mt-8">REQ 401</p>');
    await expect.poll(() => enviados.length, { timeout: 15_000 }).toBe(1);
    expect(await reenvios.jsonValue()).toEqual([true, true]);
});

test('campo inválido em aba fechada: a aba abre e o campo recebe o foco, com o motivo ligado a ele', async ({ page }) => {
    const enviados = await interceptar(page);
    await page.goto(`${lado.base}/forms-search/adicionar/`);
    const campo = page.locator(`${FORM} input[name="name"]`);
    // Nenhuma tela do Core tem campo com regra em aba: leva o campo real para uma aba fechada da própria tela.
    await campo.evaluate((el) => [...document.querySelectorAll('form .tab[data-tab]')].find((p) => !p.checkVisibility() && p.parentElement.checkVisibility()).prepend(el.closest('.c2fc-campo')));
    await expect(campo).toBeHidden();
    await enviar(page);
    await expect(campo).toBeVisible();
    await expect(campo).toBeFocused();
    await expect(campo).toHaveAccessibleDescription(MENSAGENS[''].vazio);
    expect(enviados).toEqual([]);
});

test('controle chamado "elements" não desliga a validação', async ({ page }) => {
    const enviados = await interceptar(page);
    await page.goto(`${lado.base}/${rota('admin-templates', 'editar')}`);
    await preencher(page, { 'template-nome': '' });
    await page.locator(FORM).evaluate((f) => f.insertAdjacentHTML('beforeend', '<input type="hidden" name="elements" value="x">'));
    await enviar(page);
    await expect(page.locator(`${FORM} [name="template-nome"]`)).toBeFocused();
    expect(enviados).toEqual([]);
});

// `form.submit()` não dispara o evento `submit`: é o envio sem a validação do navegador, com o CSRF que o servidor exige.
test('sem a validação do navegador, o servidor continua recusando', async ({ page }) => {
    const semValidar = (dados) => Promise.all([page.waitForNavigation(), preencher(page, dados).then(() => page.evaluate((s) => { HTMLFormElement.prototype.submit.call(document.querySelector(s)); }, FORM))]);
    const casos = [
        ['admin-templates', { 'template-nome': 'ab' }, 'templates'],
        ['admin-paginas', { 'pagina-nome': 'ab', paginaCaminho: 'req401-recusa/' }, 'paginas'],
        ['admin-paginas', { 'pagina-nome': 'Nome válido', paginaCaminho: '' }, 'paginas'],
        ['publisher-pages', { 'pagina-nome': 'ab', paginaCaminho: 'req401-recusa/' }, 'paginas'],
        ['publisher-pages', { 'pagina-nome': 'Nome válido', paginaCaminho: '' }, 'paginas'],
    ];
    for (const [m, dados, tabela] of casos) for (const op of OPCOES) {
        const foto = () => banco((db) => JSON.stringify(db.prepare(`SELECT id, nome, versao FROM ${tabela} ORDER BY 1, 2, 3`).all()));
        const antes = foto();
        await page.goto(`${lado.base}/${rota(m, op)}`);
        await semValidar(dados);
        await expect(page.locator('[data-c2f-modal="alerta"] [data-c2f-modal-mensagem]'), `${m}/${op}`).toContainText(/caracteres/);
        expect(foto(), `${m}/${op} gravou ${JSON.stringify(dados)}`).toBe(antes);
    }
});

test('envio válido grava no banco: incluir página, editar modelo e clonar modelo', async ({ page }) => {
    const salvar = async (m, op, dados) => {
        await page.goto(`${lado.base}/${rota(m, op)}`);
        await preencher(page, dados);
        await Promise.all([page.waitForNavigation(), enviar(page)]);
    };
    await salvar('admin-paginas', 'adicionar', { 'pagina-nome': 'Página REQ 401', paginaCaminho: 'req401-valida/' });
    expect(valor("SELECT nome FROM paginas WHERE caminho='req401-valida/'")).toBe('Página REQ 401');
    await salvar('admin-templates', 'clonar', { 'template-nome': 'Clone REQ 401' });
    expect(valor("SELECT count(*) FROM templates WHERE nome='Clone REQ 401'")).toBe(1);
    await salvar('admin-templates', 'editar', { 'template-nome': 'Modelo REQ 401' });
    expect(valor("SELECT nome FROM templates WHERE id=? AND language='pt-br'", MODULOS['admin-templates'].registro)).toBe('Modelo REQ 401');
});
