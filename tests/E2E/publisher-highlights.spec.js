import { test, expect } from '@playwright/test';
import { CREDENCIAIS, LAB, LAB_COM_LOGIN, desfazer, entrar, exigirInstalacaoLocal, sair } from './apoio/instalacao.js';

const runPublisherFlows = process.env.C2F_E2E_PUBLISHER_FLOWS === '1';
const publicPath = process.env.C2F_E2E_HIGHLIGHTS_PUBLIC_PATH;

test.use(LAB_COM_LOGIN);

const limpeza = [];
// No afterEach a limpeza acontece mesmo se o teste estourar o tempo.
test.afterEach(() => desfazer(limpeza));

test.describe('fluxo de publicacao e renderizacao de destaques', () => {
  test.skip(!runPublisherFlows, 'Defina C2F_E2E_PUBLISHER_FLOWS=1 para rodar este fluxo.');
  test.skip(!publicPath && !CREDENCIAIS, 'Defina C2F_E2E_HIGHLIGHTS_PUBLIC_PATH ou C2F_E2E_USER e C2F_E2E_PASSWORD (o teste cria e exclui a própria página).');

  test('renderiza um componente de destaques no site publico', async ({ page, browser }) => {
    test.setTimeout(120_000);
    if (publicPath) return conferir(page, publicPath);

    // Sem página indicada, o teste cria um bloco e uma página pelo painel e exclui os dois no fim.
    exigirInstalacaoLocal();
    const nome = `E2E destaques ${Date.now()}`;
    const id = nome.toLowerCase().replaceAll(' ', '-');
    limpeza.push(() => sair(page));
    await entrar(page);

    await page.goto('/publisher-highlights/adicionar/');
    const publicador = await page.locator('select[name="publisher_id"] option:not([value=""])').last().getAttribute('value');
    await criar(page, 'publisher-highlights', id, 'name', nome, {
      publisher_id: publicador,
      count: '2',
      fields_schema: JSON.stringify({ rule: 'latest', count: 2, order_by: 'date_desc', selected_items: [], variable_mapping: {}, template_id: '' }),
      html: '<section class="conn2flow-publisher-highlights grid"><!-- item < --><a class="e2e-destaque" href="[[item#url]]">[[item#titulo]]</a><!-- item > --></section>'
    });

    const parametros = JSON.stringify({ grupo_slug: id });
    await page.goto('/admin-paginas/adicionar/');
    await criar(page, 'admin-paginas', id, 'pagina-nome', nome, {
      paginaCaminho: `${id}/`,
      layout: 'pagina-simples-tailwindcss',
      html: `<!-- widgets#publisher-highlights->render(${parametros}) < --><p>modelo do editor</p><!-- widgets#publisher-highlights->render(${parametros}) > -->`
    });

    // Visitante sem sessão: é o site público que está em prova, não o painel.
    const visitante = await browser.newContext(LAB);
    limpeza.push(() => visitante.close());
    const publica = await visitante.newPage();
    await conferir(publica, new URL(`/${id}/`, page.url()).href);
    const destaques = publica.locator('.conn2flow-publisher-highlights .e2e-destaque');
    await expect(destaques).toHaveCount(2);
    for (const destaque of await destaques.all()) {
      await expect(destaque).toHaveText(/\S/);
      await expect(destaque).toHaveAttribute('href', /\S/);
    }
    await expect(publica.getByText('modelo do editor')).toHaveCount(0);
    await expect(publica.locator('body')).not.toContainText('[[item#');
  });
});

async function conferir(page, endereco) {
  await page.goto(endereco);
  const widget = page.locator('.conn2flow-publisher-highlights, [data-widget="publisher-highlights"]').first();

  await expect(widget).toBeVisible();
  await expect(widget).toHaveCSS('display', /block|grid|flex/);
}

/**
 * Envia o formulário de criação que está aberto. O id sai do nome, que é único; a exclusão fica marcada antes do envio, para valer
 * também quando a gravação acontece e a resposta vem diferente da esperada.
 */
async function criar(page, modulo, id, campoNome, nome, campos) {
  exigirInstalacaoLocal(page.url());
  limpeza.push(() => excluir(page, modulo, id, campoNome, nome));
  const destino = await page.evaluate(async ([formulario, valores]) => {
    const dados = new FormData(document.getElementById(formulario));
    for (const [chave, valor] of Object.entries(valores)) dados.set(chave, valor);
    const resposta = await fetch(location.href, { method: 'POST', body: dados, headers: { 'X-CSRF-Token': window.gestor.csrfToken } });

    return resposta.url;
  }, [modulo, { ...campos, [campoNome]: nome }]);
  expect(destino).toContain(`/${modulo}/editar/?id=${id}`);
}

/** Exclui só o registro que este teste criou: o id e o nome precisam bater. */
async function excluir(page, modulo, id, campoNome, nome) {
  const editar = `/${modulo}/editar/?id=${encodeURIComponent(id)}`;
  const aberto = async () => {
    await page.goto(editar);
    // Sem sessão não dá para saber se o registro existe: isso é falha da limpeza, não registro ausente.
    expect(page.url()).not.toMatch(/\/signin\/?$/);
    return new URL(page.url()).pathname === `/${modulo}/editar/`;
  };
  if (!(await aberto())) return; // a gravação não chegou a acontecer
  await expect(page.locator(`#${modulo} [name="${campoNome}"]`), `${modulo}/${id} é deste teste`).toHaveValue(nome);
  const token = await page.evaluate(() => window.gestor.csrfToken);
  await page.goto(`/${modulo}/?opcao=excluir&id=${encodeURIComponent(id)}&_csrf_token=${encodeURIComponent(token)}`);
  expect(await aberto(), `${modulo}/${id} foi excluído`).toBe(false);
  if (modulo === 'admin-paginas') expect((await page.request.get(`/${id}/`)).status(), 'a página de teste saiu do ar').toBe(404);
}
