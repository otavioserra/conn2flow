import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

// REQ-365 (CA-3): animação stroke-drawing da cena "busca sem resultado".
const html = readFileSync('gestor/resources/pt-br/components/interface-listar-tailwind/interface-listar-tailwind.html', 'utf8');
const vazio = readFileSync('gestor/assets/interface/vazio-svg.js', 'utf8');
const lista = readFileSync('gestor/assets/interface/interface-listar-tailwind.js', 'utf8');
const css = readFileSync('gestor/assets/interface/controles.css', 'utf8');
const cfg = () => ({ url: 'p/', id: 'id', acoesId: 'id', status: false, pageLength: 10, order: [[1, 'asc']],
  columns: [{ data: 'id', orderable: false }, { data: 'nome', name: 'Nome' }], opcoes: {} });
const resp = (data, total) => ({ ok: true, status: 200, json: async () => ({ data, recordsFiltered: data.length, recordsTotal: total }) });
const mm = (reduce) => { window.matchMedia = vi.fn().mockImplementation((q) => ({ matches: reduce && /reduce/.test(q), media: q, addEventListener() {}, removeEventListener() {} })); };

describe('cena busca-vazia: traços (req-365)', () => {
  beforeEach(() => { delete window.c2fVazio; document.body.innerHTML = '<div id="c"></div>'; mm(false); vm.runInThisContext(vazio); });
  afterEach(() => { delete window.matchMedia; });

  it('4 traços (lupa, cabo, X) com classe, pathLength=1 e atrasos crescentes', () => {
    const raiz = window.c2fVazio.render(document.getElementById('c'), { cena: 'busca-vazia' });
    const t = [...raiz.querySelectorAll('svg .c2fc-vazio-traco')];
    expect(t).toHaveLength(4);
    t.forEach((p) => expect(p.getAttribute('pathLength')).toBe('1'));
    const ordem = t.map((p) => Number(p.style.getPropertyValue('--i')));
    expect(ordem).toEqual([...ordem].sort((a, b) => a - b));
    expect(new Set(ordem).size).toBe(4);
    // duração própria acima do padrão de 420 ms, lida pelo CSS via var(--c2fc-vazio-traco-dur)
    expect(raiz.querySelector('svg').style.getPropertyValue('--c2fc-vazio-traco-dur')).toBe('620ms');
    const regra = css.match(/\n\.c2fc-vazio-traco\s*\{[^}]*\}/)[0];
    expect(regra).toMatch(/stroke-dasharray:\s*1/);
    expect(regra).toMatch(/var\(--c2fc-vazio-traco-dur/);
    expect(raiz.querySelector('svg').getAttribute('data-movimento')).toBeNull();
  });

  it('prefers-reduced-motion: traços sem animação, já desenhados e sem atraso', () => {
    mm(true);
    const raiz = window.c2fVazio.render(document.getElementById('c'), { cena: 'busca-vazia' });
    const svg = raiz.querySelector('svg');
    expect(svg.getAttribute('data-movimento')).toBe('reduzido');
    expect(svg.style.getPropertyValue('--c2fc-vazio-traco-dur')).toBe('');
    svg.querySelectorAll('.c2fc-vazio-traco').forEach((p) => {
      expect(p.style.animation).toContain('none');
      expect(p.style.strokeDashoffset).toBe('0');
      expect(p.style.getPropertyValue('--i')).toBe('');
    });
  });

  it('as outras cenas mantêm o ritmo padrão (--i sequencial, sem duração própria)', () => {
    const raiz = window.c2fVazio.render(document.getElementById('c'), { cena: 'lista-vazia' });
    expect([...raiz.querySelectorAll('.c2fc-vazio-traco')].map((p) => p.style.getPropertyValue('--i'))).toEqual(['0', '1', '2', '3']);
    expect(raiz.querySelector('svg').style.getPropertyValue('--c2fc-vazio-traco-dur')).toBe('');
  });
});

describe('listagem: digitar com a busca vazia já na tela não reinicia nem pisca (req-365)', () => {
  let raiz, l;
  const ocioso = () => vi.waitFor(() => expect(raiz.getAttribute('aria-busy')).toBe('false'));
  beforeEach(async () => {
    delete window.c2fVazio; mm(false);
    vm.runInThisContext(vazio);
    document.body.innerHTML = html;
    raiz = document.querySelector('[data-c2f-listar]');
    raiz.dataset.vazia = 'Nada aqui';
    window.gestor = { raiz: '/', csrfToken: 't' };
    window.fetch = vi.fn().mockImplementation(async () => resp([], 5));
    window.c2fControles = { dialogo: { confirmar: vi.fn() } };
    vm.runInThisContext(lista);
    l = window.c2fListaTailwind.iniciar(raiz, cfg());
    await ocioso();
  });

  it('mais teclas no estado busca: mesmo nó, nunca visibility:hidden, mesmos traços', async () => {
    l.estado.busca = 'zz'; await l.carregar(); await ocioso();
    const no = raiz.querySelector('.c2fc-vazio');
    const traco = no.querySelector('.c2fc-vazio-traco');
    expect(raiz.getAttribute('data-lista-estado')).toBe('busca');
    let liberar;
    window.fetch.mockImplementationOnce(() => new Promise((r) => { liberar = r; }));
    l.estado.busca = 'zzz';
    const pendente = l.carregar();
    expect(raiz.getAttribute('aria-busy')).toBe('true');
    expect(no.style.visibility).not.toBe('hidden'); // sem piscar durante a requisição
    liberar(resp([], 5)); await pendente; await ocioso();
    expect(raiz.querySelector('.c2fc-vazio')).toBe(no);
    expect(no.querySelector('.c2fc-vazio-traco')).toBe(traco);
    expect(no.style.visibility).not.toBe('hidden');
  });

  it('sai da busca para resultados e volta: a cena nova recria os traços (o desenho roda de novo)', async () => {
    l.estado.busca = 'zz'; await l.carregar(); await ocioso();
    const primeira = raiz.querySelector('.c2fc-vazio');
    window.fetch.mockImplementationOnce(async () => resp([{ id: '1', nome: 'a' }], 5));
    l.estado.busca = 'z'; await l.carregar(); await ocioso();
    expect(raiz.querySelector('.c2fc-vazio')).toBeNull();
    l.estado.busca = 'zzzz'; await l.carregar(); await ocioso();
    const segunda = raiz.querySelector('.c2fc-vazio');
    expect(segunda).not.toBe(primeira);
    expect(segunda.querySelectorAll('.c2fc-vazio-traco')).toHaveLength(4);
  });
});
