import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const html = readFileSync('gestor/resources/pt-br/components/interface-listar-tailwind/interface-listar-tailwind.html', 'utf8');
const code = readFileSync('gestor/assets/interface/interface-listar-tailwind.js', 'utf8');
const config = () => ({ url: 'piloto/', id: 'id', acoesId: '_gestor_acoes_id', status: 'status', pageLength: 10,
  order: [[1, 'asc']], columns: [{ data: '_gestor_acoes_id', orderable: false }, { data: 'nome', name: 'Nome' }, { data: 'formatado', name: 'Host', html: true }],
  opcoes: {
    editar: { url: 'editar/', tooltip: 'Editar', lucide: 'pencil' },
    ativar: { opcao: 'status', status_atual: 'I', status_mudar: 'A', tooltip: 'Ativar', lucide: 'eye' },
    desativar: { opcao: 'status', status_atual: 'A', status_mudar: 'I', tooltip: 'Desativar', lucide: 'eye-off' },
    excluir: { opcao: 'excluir', tooltip: 'Excluir', lucide: 'trash-2' }
  }
});
const rows = [{ _gestor_acoes_id: 'a&?b', nome: '<img src=x onerror=alert(1)>', formatado: '<b>Sim</b>', status: 'A' }];
const response = (data = rows, total = 21) => ({ ok: true, status: 200, json: async () => ({ data, recordsFiltered: total, recordsTotal: total }) });
let raiz;
function montar() { return window.c2fListaTailwind.iniciar(raiz, config()); }
async function pronto() { await vi.waitFor(() => expect(raiz.getAttribute('aria-busy')).toBe('false')); }

beforeEach(() => {
  window.localStorage.clear();
  document.body.innerHTML = html;
  raiz = document.querySelector('[data-c2f-listar]');
  window.gestor = { raiz: '/', csrfToken: 'teste' };
  window.fetch = vi.fn().mockResolvedValue(response());
  window.c2fControles = { dialogo: { confirmar: vi.fn().mockResolvedValue(false) } };
  vm.runInThisContext(code);
});

describe('Listagem Tailwind (req-220)', () => {
  it('restaura o idioma entre módulos, reinicia a página e ignora preferência desativada', async () => {
    const cfg = { ...config(), idiomas: ['pt-br', 'en', 'es'] };
    const seletor = () => raiz.querySelector('[data-lista-idioma]');
    const filtro = () => window.fetch.mock.lastCall[1].body;
    const iniciar = (configuracao) => {
      document.body.innerHTML = html;
      raiz = document.querySelector('[data-c2f-listar]');
      window.c2fListaTailwind.iniciar(raiz, configuracao);
    };
    await prontoDepois(cfg);
    expect(filtro().get('listLanguage')).toBe('');
    expect(Array.from(seletor().options, o => o.value)).toEqual(['', 'pt-br', 'en', 'es']);
    raiz.querySelector('[data-lista-proxima]').click();
    await pronto();
    seletor().value = 'en';
    seletor().dispatchEvent(new Event('change'));
    await pronto();
    expect(filtro().get('start')).toBe('0');
    expect(filtro().get('listLanguage')).toBe('en');
    await prontoDepois({ ...cfg, url: 'outro/' });
    expect(seletor().value).toBe('en');
    expect(filtro().get('listLanguage')).toBe('en');
    await prontoDepois({ ...cfg, idiomas: ['pt-br', 'es'] });
    expect(filtro().get('listLanguage')).toBe('');
    await prontoDepois(config());
    expect(seletor()).toBeNull();
    expect(filtro().has('listLanguage')).toBe(false);

    async function prontoDepois(configuracao) {
      iniciar(configuracao);
      await pronto();
    }
  });

  it('direciona as ações para o idioma da linha com o id e o CSRF originais', async () => {
    const cfg = { ...config(), idiomas: ['pt-br', 'en'] };
    cfg.columns[2].htmlIdioma = true;
    window.gestor = { ...window.gestor, raiz: '/painel/pt-br/', raizSemLang: '/painel/', language: 'pt-br' };
    window.fetch.mockResolvedValue(response([{ ...rows[0], language: 'en', formatado: '<a href="/painel/pt-br/teste/">Ver</a>' }]));
    window.c2fListaTailwind.iniciar(raiz, cfg);
    await pronto();
    const editar = new URL(raiz.querySelector('[data-lista-acao="editar"]').href);
    const status = new URL(raiz.querySelector('[data-lista-acao="desativar"]').href);
    // REQ-348: Editar fica no idioma do painel e leva o idioma do registro em record_lang.
    expect(editar.pathname).toBe('/painel/pt-br/piloto/editar/');
    expect(editar.searchParams.get('id')).toBe('a&?b');
    expect(editar.searchParams.get('record_lang')).toBe('en');
    expect(editar.search.indexOf('id=')).toBeLessThan(editar.search.indexOf('record_lang='));
    expect(status.pathname).toBe('/painel/en/piloto/');
    expect(status.searchParams.get('_csrf_token')).toBe('teste');
    expect(status.searchParams.get('listLanguage')).toBe('en');
    expect(status.searchParams.has('record_lang')).toBe(false);
    expect(new URL(raiz.querySelector('tbody a.c2fc-rotulo').href).pathname).toBe('/painel/en/teste/');
  });

  it('REQ-348: Editar/Clonar de outro idioma usam record_lang; mesmo idioma e outras ações não', async () => {
    const cfg = { ...config(), idiomas: ['pt-br', 'en'] };
    cfg.opcoes = { ...cfg.opcoes, clonar: { url: 'clonar/', tooltip: 'Clonar' }, ver: { url: 'view/', tooltip: 'Ver' }, curto: { url: 'edit/', tooltip: 'Edit' } };
    window.gestor = { ...window.gestor, raiz: '/painel/pt-br/', raizSemLang: '/painel/', language: 'pt-br' };
    window.fetch.mockResolvedValue(response([
      { ...rows[0], _gestor_acoes_id: 'ingles', language: 'en' },
      { ...rows[0], _gestor_acoes_id: 'portugues', language: 'pt-br' },
      { ...rows[0], _gestor_acoes_id: 'alemao', language: 'de' },
    ]));
    window.c2fListaTailwind.iniciar(raiz, cfg);
    await pronto();
    const linhas = raiz.querySelectorAll('tbody tr');
    const href = (linha, acao) => { const a = linhas[linha].querySelector('[data-lista-acao="' + acao + '"]'); return a ? new URL(a.href) : null; };
    const clonar = href(0, 'clonar');
    expect(clonar.pathname).toBe('/painel/pt-br/piloto/clonar/');
    expect(clonar.searchParams.get('id')).toBe('ingles');
    expect(clonar.searchParams.get('record_lang')).toBe('en');
    // Rota curta `edit/` (módulos products/product-types do Site) segue a mesma regra.
    expect(href(0, 'curto').pathname).toBe('/painel/pt-br/piloto/edit/');
    expect(href(0, 'curto').searchParams.get('record_lang')).toBe('en');
    expect(href(0, 'ver').pathname).toBe('/painel/en/piloto/view/');
    expect(href(0, 'ver').searchParams.has('record_lang')).toBe(false);
    expect(href(1, 'editar').pathname).toBe('/painel/pt-br/piloto/editar/');
    expect(href(1, 'editar').searchParams.has('record_lang')).toBe(false);
    // Idioma fora da allowlist: sem link (nem prefixo nem record_lang).
    expect(href(2, 'editar')).toBeNull();
  });

  it('usa o parâmetro de rota id quando a chave SQL tem nome próprio (req-237)', async () => {
    const cfg = config(); cfg.id = 'id_subscriptions_service_stages';
    window.c2fListaTailwind.iniciar(raiz, cfg); await pronto();
    const edit = new URL(raiz.querySelector('[data-lista-acao="editar"]').href);
    expect(edit.searchParams.get('id')).toBe('a&?b');
    expect(edit.searchParams.has(cfg.id)).toBe(false);
    const status = new URL(raiz.querySelector('[data-lista-acao="desativar"]').href);
    expect(status.searchParams.get('id')).toBe('a&?b');
    expect(status.searchParams.get('_csrf_token')).toBe('teste');
  });
  it('envia contrato AJAX, índices de coluna e nenhum nome SQL do navegador', async () => {
    montar(); await pronto();
    const [url, opts] = window.fetch.mock.calls[0];
    expect(url).toContain('/piloto/');
    expect(opts.body.get('ajax')).toBe('sim');
    expect(opts.body.get('opcao')).toBe('listar');
    expect(opts.body.get('ajaxOpcao')).toBe('listar');
    expect(opts.body.get('order[0][column]')).toBe('1');
    expect(opts.body.get('columns[1][data]')).toBeNull();
    expect(raiz.querySelector('tbody').textContent).toContain('<img');
    expect(raiz.querySelector('tbody img')).toBeNull();
    expect(raiz.querySelector('tbody').textContent).toContain('Sim');
  });

  it('pagina, altera quantidade e ordena no servidor com indicação acessível', async () => {
    const lista = montar(); await pronto();
    raiz.querySelector('[data-lista-proxima]').click(); await pronto();
    expect(window.fetch.mock.lastCall[1].body.get('start')).toBe('10');
    raiz.querySelector('[data-lista-anterior]').click(); await pronto();
    expect(lista.estado.inicio).toBe(0);
    raiz.querySelectorAll('th button')[1].click(); await pronto();
    expect(window.fetch.mock.lastCall[1].body.get('order[0][dir]')).toBe('desc');
    expect(raiz.querySelectorAll('th')[1].getAttribute('aria-sort')).toBe('descending');
    const select = raiz.querySelector('select'); select.value = '25'; select.dispatchEvent(new Event('change')); await pronto();
    expect(window.fetch.mock.lastCall[1].body.get('length')).toBe('25');
  });

  it('busca com debounce e Enter imediato, incluindo consulta vazia', async () => {
    montar(); await pronto();
    const input = raiz.querySelector('input'); input.value = 'abc'; input.dispatchEvent(new Event('input'));
    expect(window.fetch).toHaveBeenCalledTimes(1);
    await vi.waitFor(() => expect(window.fetch).toHaveBeenCalledTimes(2)); await pronto();
    expect(window.fetch.mock.lastCall[1].body.get('search[value]')).toBe('abc');
    input.value = ''; input.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter' })); await pronto();
    expect(window.fetch.mock.lastCall[1].body.get('search[value]')).toBe('');
  });

  it('ações usam id cru codificado, CSRF e confirmação perigosa sem navegação na recusa', async () => {
    montar(); await pronto();
    const edit = raiz.querySelector('[data-lista-acao="editar"]');
    expect(new URL(edit.href).searchParams.get('id')).toBe('a&?b');
    expect(raiz.querySelector('[data-lista-acao="ativar"]')).toBeNull();
    const status = raiz.querySelector('[data-lista-acao="desativar"]');
    expect(new URL(status.href).searchParams.get('_csrf_token')).toBe('teste');
    expect(new URL(status.href).searchParams.get('status')).toBe('I');
    const button = raiz.querySelector('[data-lista-acao="excluir"]'); button.click();
    await vi.waitFor(() => expect(button.disabled).toBe(false));
    expect(window.c2fControles.dialogo.confirmar).toHaveBeenCalledWith('#mensagem-excluir#', expect.objectContaining({ perigo: true }));
    expect(button.classList.contains('excluir')).toBe(false);
  });

  it('confirmação aceita inclui token atual e não permite duas confirmações simultâneas', async () => {
    const assign = vi.spyOn(window.location, 'assign').mockImplementation(() => {});
    let confirmar; window.c2fControles.dialogo.confirmar.mockImplementation(() => new Promise(resolve => { confirmar = resolve; }));
    montar(); await pronto();
    const button = raiz.querySelector('[data-lista-acao="excluir"]'); button.click(); button.click();
    expect(window.c2fControles.dialogo.confirmar).toHaveBeenCalledTimes(1);
    window.gestor.csrfToken = 'renovado'; confirmar(true);
    await vi.waitFor(() => expect(assign).toHaveBeenCalled());
    const url = new URL(assign.mock.lastCall[0]);
    expect(url.searchParams.get('opcao')).toBe('excluir');
    expect(url.searchParams.get('_csrf_token')).toBe('renovado');
  });

  it('resposta vazia tem mensagem e navegação desabilitada', async () => {
    window.fetch.mockResolvedValue(response([], 0)); montar(); await pronto();
    expect(raiz.querySelector('[data-lista-mensagem]').textContent).toBe('#vazia#');
    expect(raiz.querySelector('[data-lista-anterior]').disabled).toBe(true);
    expect(raiz.querySelector('[data-lista-proxima]').disabled).toBe(true);
  });

  it('falha e JSON inválido liberam carregamento e mostram texto da variável', async () => {
    window.fetch.mockResolvedValue({ ok: false, status: 403 }); const lista = montar(); await pronto();
    expect(raiz.querySelector('[data-lista-mensagem]').textContent).toBe('#erro#');
    window.fetch.mockResolvedValue({ ok: true, status: 200, json: async () => ({ status: 'Erro' }) });
    await lista.carregar();
    expect(raiz.querySelector('[data-lista-mensagem]').textContent).toBe('#erro#');
  });

  it('sessão expirada redireciona e boot repetido não duplica cabeçalho nem pedidos', async () => {
    const assign = vi.spyOn(window.location, 'assign').mockImplementation(() => {});
    window.fetch.mockResolvedValue({ ok: false, status: 401 });
    montar(); await pronto(); montar();
    expect(assign).toHaveBeenCalledWith(expect.stringContaining('/signin/'));
    expect(window.fetch).toHaveBeenCalledTimes(1);
    expect(raiz.querySelectorAll('th')).toHaveLength(3);
  });

  it('resposta antiga não substitui busca mais recente mesmo sem respeitar AbortSignal', async () => {
    let liberar; window.fetch.mockImplementationOnce(() => new Promise(resolve => { liberar = resolve; }));
    const lista = montar();
    await lista.carregar(); liberar(response([{ nome: 'antiga' }], 1));
    await pronto();
    expect(raiz.querySelector('tbody').textContent).not.toContain('antiga');
  });

  it('volta à primeira página quando a contagem diminui', async () => {
    const lista = montar(); await pronto();
    lista.estado.inicio = 20; window.fetch.mockResolvedValue(response(rows, 1)); await lista.carregar(); await pronto();
    expect(lista.estado.inicio).toBe(0);
    expect(window.fetch.mock.lastCall[1].body.get('start')).toBe('0');
  });

  it('req-219: formatador vira rótulo-link só para o mesmo site; externo e atributos perigosos não passam', async () => {
    window.fetch.mockResolvedValue(response([{ _gestor_acoes_id: '1', nome: 'x', status: 'A',
      formatado: '<a href="/docs/" class="ui basic label" onclick="alert(1)">docs/</a> <a href="https://mal.example/">fora</a> <span class="ui info text">N/A</span><img src=x onerror=alert(1)>' }], 1));
    montar(); await pronto();
    const td = raiz.querySelectorAll('tbody td')[2];
    const links = td.querySelectorAll('a');
    expect(links.length).toBe(1);
    expect(links[0].className).toBe('c2fc-rotulo');
    expect(links[0].getAttribute('href')).toBe(new URL('/docs/', location.href).href);
    expect(links[0].hasAttribute('onclick')).toBe(false);
    expect(td.textContent).toContain('fora');
    expect(td.querySelector('.c2fc-texto-suave').textContent).toBe('N/A');
    expect(td.querySelector('img')).toBeNull();
  });

  it('req-219: rótulo colorido mantém só a cor da paleta', async () => {
    window.fetch.mockResolvedValue(response([{ _gestor_acoes_id: '1', nome: 'x', status: 'A',
      formatado: '<div class="ui green basic label">Ok</div><span class="c2fc-rotulo c2fc-cor-violet" style="x">Stripe</span><span class="c2fc-rotulo c2fc-cor-xyz">Sem cor</span>' }], 1));
    montar(); await pronto();
    const rotulos = raiz.querySelectorAll('tbody td')[2].querySelectorAll('span');
    expect(Array.from(rotulos).map((r) => r.className)).toEqual(['c2fc-rotulo c2fc-cor-green', 'c2fc-rotulo c2fc-cor-violet', 'c2fc-rotulo']);
    expect(rotulos[1].hasAttribute('style')).toBe(false);
  });

  it('req-219: ações com a cor da opção, botão menor e dica da biblioteca no lugar do title', async () => {
    const c = config();
    c.opcoes.editar.cor = 'basic blue';
    c.opcoes.desativar.cor = 'basic green';
    window.c2fListaTailwind.iniciar(raiz, c); await pronto();
    const editar = raiz.querySelector('[data-lista-acao="editar"]');
    expect(editar.className).toBe('c2fc-acao c2fc-cor-blue');
    expect(raiz.querySelector('[data-lista-acao="desativar"]').className).toBe('c2fc-acao c2fc-cor-green');
    expect(raiz.querySelector('[data-lista-acao="excluir"]').className).toBe('c2fc-acao c2fc-cor-red');
    expect(editar.getAttribute('data-c2f-dica')).toBe('Editar');
    expect(editar.getAttribute('data-c2f-dica-pos')).toBe('top');
    expect(editar.getAttribute('aria-label')).toBe('Editar');
    expect(editar.hasAttribute('data-tooltip')).toBe(false);
    expect(editar.hasAttribute('data-position')).toBe(false);
    expect(editar.hasAttribute('title')).toBe(false);
  });

  it('ordem: clique simples troca a coluna; com Ctrl soma, alterna e tira', () => {
    const p = window.c2fListaTailwind.proximaOrdem;
    expect(p([[1, 'asc']], 2, false)).toEqual([[2, 'asc']]);
    expect(p([[1, 'asc']], 1, false)).toEqual([[1, 'desc']]);
    expect(p([[1, 'asc']], 2, true)).toEqual([[1, 'asc'], [2, 'asc']]);
    expect(p([[1, 'asc'], [2, 'asc']], 2, true)).toEqual([[1, 'asc'], [2, 'desc']]);
    expect(p([[1, 'asc'], [2, 'desc']], 2, true)).toEqual([[1, 'asc']]);
    expect(p([[1, 'desc']], 1, true)).toEqual([[1, 'asc']]);
  });

  it('Ctrl+clique envia duas ordenações e mostra a prioridade no cabeçalho', async () => {
    montar(); await pronto();
    const botoes = raiz.querySelectorAll('[data-lista-colunas] th button');
    botoes[2].dispatchEvent(new MouseEvent('click', { bubbles: true, ctrlKey: true }));
    await vi.waitFor(() => expect(window.fetch).toHaveBeenCalledTimes(2));
    await pronto();
    const body = window.fetch.mock.calls[1][1].body;
    expect(body.get('order[0][column]')).toBe('1');
    expect(body.get('order[1][column]')).toBe('2');
    expect(body.get('order[1][dir]')).toBe('asc');
    expect(botoes[1].querySelector('[data-lista-direcao]').textContent).toBe('↑1');
    expect(botoes[2].querySelector('[data-lista-direcao]').textContent).toBe('↑2');
  });
});
