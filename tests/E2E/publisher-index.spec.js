import { test, expect } from '@playwright/test';
import { LAB } from './apoio/instalacao.js';

const publicPath = process.env.C2F_E2E_PUBLISHER_INDEX_PATH;

test.use(LAB);

test.describe('fluxo do publicador indice', () => {
  test.skip(!publicPath, 'Defina C2F_E2E_PUBLISHER_INDEX_PATH (página com busca, ordenação e mais itens que uma página da lista).');

  test('busca, ordena e carrega mais itens por AJAX', async ({ page }) => {
    await page.goto(publicPath);

    const root = page.locator('.conn2flow-publisher-index').first();
    const lista = root.locator('.publisher-index-items');
    const itens = lista.locator('> *');
    await expect(lista).toBeVisible();

    // Cada ação espera a resposta do próprio pedido: o widget atende um por vez.
    const pedir = async (acao, esperado) => {
      const [resposta] = await Promise.all([
        page.waitForResponse((r) => {
          const corpo = new URLSearchParams(r.request().postData() || '');
          return corpo.get('ajaxOpcao') === 'publisher-index-load'
            && Object.entries(esperado).every(([nome, valor]) => corpo.get(`params[${nome}]`) === valor);
        }),
        acao()
      ]);
      expect(resposta.status()).toBe(200);
      const dados = await resposta.json();
      expect(dados.status).toBe('Ok');
      const recebidos = await page.evaluate((html) => new DOMParser().parseFromString(html, 'text/html').body.children.length, dados.html);

      return { total: Number(dados.total), recebidos, temMais: Boolean(dados.tem_mais) };
    };
    const busca = root.locator('.publisher-index-search');
    const ordem = root.locator('.publisher-index-sort');
    const mais = root.locator('.publisher-index-load-more');

    // Busca: a primeira linha longa do item (o título, em qualquer modelo) acha esse item e reduz a lista.
    const inicio = await itens.count();
    const endereco = (item) => item.evaluate((no) => (no.matches('a[href]') ? no : no.querySelector('a[href]')).getAttribute('href'));
    const alvo = await endereco(itens.first());
    const titulo = (await itens.first().innerText()).split('\n').map((linha) => linha.trim()).find((linha) => linha.length > 25);
    const achado = await pedir(() => busca.fill(titulo), { busca: titulo });
    expect(achado.total).toBeGreaterThan(0);
    expect(achado.total).toBeLessThan(inicio);
    await expect(itens).toHaveCount(achado.total);
    expect(await endereco(itens.first())).toBe(alvo);

    // Sem correspondência, nenhum item antigo fica na tela.
    const vazio = await pedir(() => busca.fill('zzz-sem-correspondencia-zzz'), { busca: 'zzz-sem-correspondencia-zzz' });
    expect(vazio.total).toBe(0);
    await expect(lista).not.toContainText(titulo);

    // Limpar a busca traz a lista de volta.
    const tudo = await pedir(() => busca.fill(''), { busca: '' });
    await expect(itens).toHaveCount(inicio);

    // Ordenação: das mais antigas para as mais novas, a lista não começa pelo mesmo item.
    await pedir(() => ordem.selectOption('date_asc'), { ordenacao: 'date_asc' });
    await expect(itens).toHaveCount(inicio);
    await expect.poll(() => endereco(itens.first())).not.toBe(alvo);

    // Carregar mais: os itens novos entram depois dos que já estavam.
    expect(tudo.temMais, 'a página precisa ter mais itens que uma página da lista').toBe(true);
    await expect(mais).toBeVisible();
    const antes = await itens.allInnerTexts();
    const segunda = await pedir(() => mais.click(), { pagina: '2', ordenacao: 'date_asc' });
    expect(segunda.recebidos).toBeGreaterThan(0);
    await expect(itens).toHaveCount(antes.length + segunda.recebidos);
    expect((await itens.allInnerTexts()).slice(0, antes.length)).toEqual(antes);
  });
});
