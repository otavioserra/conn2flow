import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const html = readFileSync('gestor/resources/pt-br/components/interface-listar-tailwind/interface-listar-tailwind.html', 'utf8');
const vazio = readFileSync('gestor/assets/interface/vazio-svg.js', 'utf8');
const lista = readFileSync('gestor/assets/interface/interface-listar-tailwind.js', 'utf8');
const cfg = () => ({ url: 'p/', id: 'id', acoesId: 'id', status: false, pageLength: 10, order: [[1, 'asc']],
  columns: [{ data: 'id', orderable: false }, { data: 'nome', name: 'Nome' }], opcoes: {} });
// REQ-362: `total` é a contagem da base sem busca (recordsTotal); por padrão igual ao filtrado.
const resp = (data, total = data.length) => ({ ok: true, status: 200, json: async () => ({ data, recordsFiltered: data.length, recordsTotal: total }) });

describe('c2fVazio (req-361)', () => {
  beforeEach(() => { delete window.c2fVazio; document.body.innerHTML = '<div id="c"></div>'; vm.runInThisContext(vazio); });

  it('expõe o contrato com 5 cenas', () => {
    expect(window.c2fVazio.cenas).toEqual(['lista-vazia', 'busca-vazia', 'sucesso', 'erro', 'boas-vindas']);
    window.c2fVazio.cenas.forEach((c) => expect(window.c2fVazio.svg(c)).toContain('<svg'));
  });

  it('marcação: classes, pathLength e aria', () => {
    window.c2fVazio.cenas.forEach((cena) => {
      const raiz = window.c2fVazio.render(document.getElementById('c'), { cena });
      const svg = raiz.querySelector('svg.c2fc-vazio-svg');
      expect(raiz.classList.contains('c2fc-vazio')).toBe(true);
      expect(svg.getAttribute('aria-hidden')).toBe('true');
      expect(svg.getAttribute('focusable')).toBe('false');
      const tracos = svg.querySelectorAll('.c2fc-vazio-traco');
      expect(tracos.length).toBeGreaterThan(0);
      tracos.forEach((t) => expect(t.getAttribute('pathLength')).toBe('1'));
    });
  });

  it('é idempotente e seguro sem container', () => {
    const c = document.getElementById('c');
    window.c2fVazio.render(c, { cena: 'erro' });
    window.c2fVazio.render(c, { cena: 'sucesso' });
    expect(c.querySelectorAll('.c2fc-vazio').length).toBe(1);
    expect(c.querySelector('.c2fc-vazio').dataset.cena).toBe('sucesso');
    expect(window.c2fVazio.render(null, { cena: 'erro' })).toBeNull();
  });

  it('texto vai por textContent (sem XSS)', () => {
    const raiz = window.c2fVazio.render(document.getElementById('c'),
      { cena: 'erro', titulo: '<img src=x onerror=alert(1)>', texto: '<b>x</b>' });
    expect(raiz.querySelector('img')).toBeNull();
    expect(raiz.querySelector('b')).toBeNull();
    expect(raiz.querySelector('.c2fc-vazio-titulo').textContent).toBe('<img src=x onerror=alert(1)>');
  });
});

describe('listagem + vazio (req-361)', () => {
  let raiz;
  const montar = async (dados, busca) => {
    document.body.innerHTML = html;
    raiz = document.querySelector('[data-c2f-listar]');
    raiz.dataset.vazia = 'Nada aqui';
    window.gestor = { raiz: '/', csrfToken: 't' };
    window.fetch = vi.fn().mockResolvedValue(resp(dados, busca ? 5 : dados.length));
    window.c2fControles = { dialogo: { confirmar: vi.fn() } };
    vm.runInThisContext(lista);
    const l = window.c2fListaTailwind.iniciar(raiz, cfg());
    await vi.waitFor(() => expect(raiz.getAttribute('aria-busy')).toBe('false'));
    if (busca) {
      l.estado.busca = busca; await l.carregar();
      await vi.waitFor(() => expect(raiz.getAttribute('aria-busy')).toBe('false'));
    }
  };
  const montarComLista = async (dados) => {
    document.body.innerHTML = html;
    raiz = document.querySelector('[data-c2f-listar]');
    raiz.dataset.vazia = 'Nada aqui';
    window.gestor = { raiz: '/', csrfToken: 't' };
    window.fetch = vi.fn().mockImplementation(async () => resp(dados, raiz.c2fLista && raiz.c2fLista.estado.busca ? 5 : dados.length));
    window.c2fControles = { dialogo: { confirmar: vi.fn() } };
    vm.runInThisContext(lista);
    const l = window.c2fListaTailwind.iniciar(raiz, cfg());
    await vi.waitFor(() => expect(raiz.getAttribute('aria-busy')).toBe('false'));
    return l;
  };
  beforeEach(() => { delete window.c2fVazio; });

  it('sem dados mostra cena e mantém o texto em role=status', async () => {
    vm.runInThisContext(vazio);
    await montar([]);
    expect(raiz.querySelector('.c2fc-vazio').dataset.cena).toBe('lista-vazia');
    const msg = raiz.querySelector('[data-lista-mensagem]');
    expect(msg.textContent).toBe('Nada aqui');
    expect(msg.getAttribute('role')).toBe('status');
  });

  it('busca ativa usa busca-vazia', async () => {
    vm.runInThisContext(vazio);
    await montar([], 'zzz');
    expect(raiz.querySelectorAll('.c2fc-vazio').length).toBe(1);
    expect(raiz.querySelector('.c2fc-vazio').dataset.cena).toBe('busca-vazia');
  });

  it('com dados limpa a cena', async () => {
    vm.runInThisContext(vazio);
    await montar([{ id: '1', nome: 'a' }]);
    expect(raiz.querySelector('.c2fc-vazio')).toBeNull();
  });

  // C2 / M3: carregando esconde a cena, erro mostra a cena `erro`, buscas vazias seguidas não recriam o nó.
  const ocioso = () => vi.waitFor(() => expect(raiz.getAttribute('aria-busy')).toBe('false'));
  const visivel = () => [...raiz.querySelectorAll('.c2fc-vazio')].filter((n) => n.style.visibility !== 'hidden');

  it('vazio → carregando: nenhuma cena visível enquanto carrega', async () => {
    vm.runInThisContext(vazio);
    const l = await montarComLista([]);
    let liberar;
    window.fetch.mockImplementationOnce(() => new Promise((r) => { liberar = r; }));
    const pendente = l.carregar();
    expect(raiz.getAttribute('aria-busy')).toBe('true');
    expect(visivel()).toHaveLength(0);
    liberar(resp([{ id: '1', nome: 'a' }]));
    await pendente;
    await ocioso();
    expect(raiz.querySelector('.c2fc-vazio')).toBeNull();
  });

  it('vazio → erro: a cena passa a ser `erro`', async () => {
    vm.runInThisContext(vazio);
    const l = await montarComLista([]);
    window.fetch.mockResolvedValueOnce({ ok: false, status: 500, json: async () => ({}) });
    await l.carregar();
    await ocioso();
    expect(visivel().map((n) => n.dataset.cena)).toEqual(['erro']);
    expect(raiz.querySelectorAll('.c2fc-vazio')).toHaveLength(1);
  });

  it('duas buscas vazias seguidas com a mesma cena mantêm o mesmo nó (o desenho não reinicia)', async () => {
    vm.runInThisContext(vazio);
    const l = await montarComLista([]);
    l.estado.busca = 'z'; await l.carregar(); await ocioso();
    const primeiro = raiz.querySelector('.c2fc-vazio');
    expect(primeiro.dataset.cena).toBe('busca-vazia');
    l.estado.busca = 'zz'; await l.carregar(); await ocioso();
    expect(raiz.querySelector('.c2fc-vazio')).toBe(primeiro);
    expect(primeiro.style.visibility).toBe('');
    l.estado.busca = ''; await l.carregar(); await ocioso();
    expect(raiz.querySelector('.c2fc-vazio')).not.toBe(primeiro);
    expect(raiz.querySelector('.c2fc-vazio').dataset.cena).toBe('lista-vazia');
  });

  it('sem o helper cai no texto', async () => {
    await montar([]);
    expect(raiz.querySelector('.c2fc-vazio')).toBeNull();
    expect(raiz.querySelector('[data-lista-mensagem]').textContent).toBe('Nada aqui');
  });
});
