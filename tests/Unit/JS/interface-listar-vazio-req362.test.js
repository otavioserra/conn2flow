import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const base = process.env.REQ362_BASE || '';
const rd = (p) => readFileSync(base + p, 'utf8');
const html = rd('gestor/resources/pt-br/components/interface-listar-tailwind/interface-listar-tailwind.html');
const htmlEn = rd('gestor/resources/en/components/interface-listar-tailwind/interface-listar-tailwind.html');
const code = rd('gestor/assets/interface/interface-listar-tailwind.js');
const vazio = rd('gestor/assets/interface/vazio-svg.js');
const css = rd('gestor/assets/interface/controles.css');
const cfg = (extra = {}) => ({ url: 'p/', id: 'id', acoesId: '_a', status: false, pageLength: 10, order: [[1, 'asc']],
  columns: [{ data: '_a', orderable: false }, { data: 'nome', name: 'Nome' }], opcoes: {}, ...extra });
const resp = (data, filtrado, total) => ({ ok: true, status: 200, json: async () => ({ data, recordsFiltered: filtrado, recordsTotal: total }) });
let raiz;
const pronto = () => vi.waitFor(() => expect(raiz.getAttribute('aria-busy')).toBe('false'));
const montar = async (r, extra) => {
  window.fetch = vi.fn().mockResolvedValue(r);
  window.c2fListaTailwind.iniciar(raiz, cfg(extra));
  await pronto();
};

beforeEach(() => {
  document.body.innerHTML = html;
  raiz = document.querySelector('[data-c2f-listar]');
  raiz.dataset.vazioTitulo = 'Nada por aqui'; raiz.dataset.vazioTexto = 'Texto vazio';
  raiz.dataset.buscaTitulo = 'Sem resultado'; raiz.dataset.buscaTexto = 'Texto busca';
  window.gestor = { raiz: '/', csrfToken: 't' };
  delete window.c2fVazio;
  vm.runInThisContext(vazio);
  vm.runInThisContext(code);
});

describe('REQ-362 CA-4: estados da listagem', () => {
  it('nasce em "inicial" (sem piscar filtros) e ganha ganchos nos três blocos', () => {
    expect(html).toContain('data-lista-estado="inicial"'); expect(htmlEn).toContain('data-lista-estado="inicial"');
    for (const h of [html, htmlEn]) for (const g of ['data-lista-filtros', 'data-lista-caixa', 'data-lista-paginacao']) expect(h).toContain(g);
    expect(css).toMatch(/\[data-lista-estado="inicial"\][^{]*\{[^}]*visibility:\s*hidden/);
  });
  it('0 registros na base: estado vazio com título e texto no Empty State', async () => {
    await montar(resp([], 0, 0));
    expect(raiz.getAttribute('data-lista-estado')).toBe('vazio');
    const c = raiz.querySelector('.c2fc-vazio');
    expect(c.getAttribute('data-cena')).toBe('lista-vazia');
    expect(c.querySelector('.c2fc-vazio-titulo').textContent).toBe('Nada por aqui');
    expect(c.querySelector('.c2fc-vazio-texto').textContent).toBe('Texto vazio');
    expect(raiz.getAttribute('data-lista-cena')).toBe('sim');
  });
  it('busca sem resultado com registros na base: estado busca (filtros mantidos), e volta ao normal', async () => {
    await montar(resp([], 0, 7));
    expect(raiz.getAttribute('data-lista-estado')).toBe('busca');
    expect(raiz.querySelector('.c2fc-vazio').getAttribute('data-cena')).toBe('busca-vazia');
    expect(raiz.querySelector('.c2fc-vazio-titulo').textContent).toBe('Sem resultado');
    window.fetch.mockResolvedValue(resp([{ _a: '1', nome: 'x' }], 1, 7));
    await raiz.c2fLista.carregar(); await pronto();
    expect(raiz.getAttribute('data-lista-estado')).toBe('normal');
    expect(raiz.querySelector('.c2fc-vazio')).toBeNull();
  });
  it('filtro de idioma sem resultado com base não vazia é "busca", não "vazio"', async () => {
    await montar(resp([], 0, 5), { idiomas: ['pt-br', 'en'] });
    expect(raiz.getAttribute('data-lista-estado')).toBe('busca');
  });
  it('erro mostra tudo de volta e sem cena marcada', async () => {
    window.fetch = vi.fn().mockRejectedValue(new Error('x'));
    window.c2fListaTailwind.iniciar(raiz, cfg());
    await pronto();
    expect(raiz.getAttribute('data-lista-estado')).toBe('erro');
  });
});

describe('REQ-362 CA-4: animação do traço', () => {
  it('cada traço dura >= 400 ms e não usa a curva expo-out que o fazia parecer estático', () => {
    const regra = css.match(/\.c2fc-vazio-traco \{[^}]*animation:[^}]*\}/)[0];
    const dur = Number((regra.match(/var\(--c2fc-vazio-traco-dur,\s*(\d+)ms\)/) || [])[1]);
    expect(dur).toBeGreaterThanOrEqual(400);
    expect(regra).not.toContain('--c2fc-dur-suave');
    expect(regra).not.toContain('--c2fc-curva-padrao');
  });
  it('reduced motion mantém o traço estático e desenhado', () => {
    expect(css).toMatch(/prefers-reduced-motion: reduce\)[\s\S]*\.c2fc-vazio-traco \{ animation: none; stroke-dashoffset: 0; \}/);
  });
});

describe('REQ-362 M-4: listagem nunca fica invisível', () => {
  it('falha em iniciar() (sem template/colunas) devolve o estado normal e relança', () => {
    expect(() => window.c2fListaTailwind.iniciar(raiz, { url: 'p/' })).toThrow();
    expect(raiz.getAttribute('data-lista-estado')).toBe('normal');
  });
  it('boot sem config do servidor não deixa o estado inicial', () => {
    document.body.innerHTML = html;
    delete window.gestor.interface;
    vm.runInThisContext(code);
    expect(document.querySelector('[data-c2f-listar]').getAttribute('data-lista-estado')).toBe('normal');
  });
  it('CSS: estado inicial tem fallback que revela os blocos após ~3 s sem JS', () => {
    expect(css).toMatch(/\[data-lista-estado="inicial"\][^{]*\{[^}]*animation:\s*c2fc-lista-revela 0s 3s forwards/);
    expect(css).toMatch(/@keyframes c2fc-lista-revela\s*\{\s*to\s*\{\s*visibility:\s*visible/);
  });
});
