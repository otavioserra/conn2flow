import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import vm from 'node:vm';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';

/**
 * REQ-362 (BATCH-372) — Frente 1.3: o indicador deslizante vale para TODAS as barras de abas UI 3.0, inclusive as
 * que não têm `[data-c2f-abas]` (Editor HTML: .menuContainerPagina/.menuPaginas, .AIMenu) e as de 1-2 abas cuja
 * troca é feita pelo módulo.
 */

const ler = (arquivo) => readFileSync(resolve(process.cwd(), arquivo), 'utf8').replace(/\r\n/g, '\n');
const microtarefas = () => new Promise((r) => setTimeout(r, 0));

// Cada carregar() registra um observador de body; os das cargas anteriores são desligados (isolamento).
const observadoresAnteriores = [];
const MOOriginal = window.MutationObserver;
window.MutationObserver = class extends MOOriginal { constructor(cb) { super(cb); observadoresAnteriores.push(this); } };
function carregar() {
  observadoresAnteriores.splice(0).forEach((o) => o.disconnect());
  delete window.c2fControles;
  vm.runInThisContext(ler('gestor/assets/interface/controles.js'), { filename: 'controles.js' });
  return window.c2fControles;
}

/** happy-dom não tem layout: cada item ganha geometria fixa (80 px de largura, lado a lado). */
function geometria(barra) {
  Array.from(barra.children).forEach((no, i) => {
    if (no.classList.contains('c2fc-indicador-deslizante')) return;
    Object.defineProperty(no, 'offsetLeft', { configurable: true, get: () => i * 80 });
    Object.defineProperty(no, 'offsetTop', { configurable: true, get: () => 0 });
    Object.defineProperty(no, 'offsetWidth', { configurable: true, get: () => 80 });
    Object.defineProperty(no, 'offsetHeight', { configurable: true, get: () => 40 });
  });
}

// Barra como a do html-editor-tailwind: sem data-c2f-abas, itens <a data-tab> trocados pela ponte/Fomantic.
const barraEditor = (n = 5, extra = '') => `<div class="menuContainerPagina c2fc-abas-lista c2fc-anexa" role="tablist" ${extra}>`
  + Array.from({ length: n }, (_, i) => `<a class="item c2fc-aba${i === 0 ? ' active' : ''}" data-tab="t${i}">Aba ${i}</a>`).join('') + '</div>';

const x = (barra) => barra.querySelector('.c2fc-indicador-deslizante')?.style.getPropertyValue('--c2fc-ind-x');

beforeEach(() => { window.sessionStorage.clear(); });
afterEach(() => { document.body.innerHTML = ''; });

describe('REQ-362: indicador em barras sem [data-c2f-abas]', () => {
  it('barra do Editor HTML ganha o indicador e ele segue a classe .active trocada pelo módulo', async () => {
    document.body.innerHTML = barraEditor();
    const barra = document.querySelector('.menuContainerPagina');
    geometria(barra);
    carregar().iniciar(document);
    expect(barra.classList.contains('c2fc-com-indicador')).toBe(true);
    expect(x(barra)).toBe('0px');
    const itens = barra.querySelectorAll('.item');
    itens[0].classList.remove('active');
    itens[2].classList.add('active');
    await microtarefas();
    expect(x(barra)).toBe('160px');
    itens[2].classList.remove('active');
    itens[3].classList.add('active');
    await microtarefas();
    expect(x(barra)).toBe('240px');
    expect(barra.querySelectorAll('.c2fc-indicador-deslizante').length).toBe(1);
  });

  it('acompanha aria-selected e aria-current, não cria laço com as mudanças do próprio indicador', async () => {
    document.body.innerHTML = barraEditor(3);
    const barra = document.querySelector('.menuContainerPagina');
    geometria(barra);
    carregar().iniciar(document);
    const itens = barra.querySelectorAll('.item');
    itens[0].classList.remove('active');
    itens[1].setAttribute('aria-selected', 'true');
    await microtarefas();
    expect(x(barra)).toBe('80px');
    await microtarefas();
    await microtarefas();
    expect(barra.querySelectorAll('.c2fc-indicador-deslizante').length).toBe(1);
  });

  it('barra inserida depois (AJAX) também é montada, sem chamar iniciar de novo', async () => {
    const c = carregar();
    c.iniciar(document);
    document.body.insertAdjacentHTML('beforeend', barraEditor(4));
    const barra = document.querySelector('.menuContainerPagina');
    geometria(barra);
    await microtarefas();
    expect(barra.classList.contains('c2fc-com-indicador')).toBe(true);
    barra.querySelectorAll('.item')[0].classList.remove('active');
    barra.querySelectorAll('.item')[1].classList.add('active');
    await microtarefas();
    expect(x(barra)).toBe('80px');
  });

  it('opt-out data-c2f-abas-sem-indicador é respeitado', () => {
    document.body.innerHTML = barraEditor(3, 'data-c2f-abas-sem-indicador');
    carregar().iniciar(document);
    expect(document.querySelector('.c2fc-indicador-deslizante')).toBeNull();
  });

  it('barra conduzida por [data-c2f-abas] continua com um único indicador', async () => {
    document.body.innerHTML = '<div data-c2f-abas class="c2fc-abas-lista">'
      + '<button class="c2fc-aba" data-c2f-aba="a">A</button><button class="c2fc-aba" data-c2f-aba="b">B</button></div>'
      + '<div data-c2f-painel="a">PA</div><div data-c2f-painel="b">PB</div>';
    const barra = document.querySelector('[data-c2f-abas]');
    geometria(barra);
    carregar().iniciar(document);
    await microtarefas();
    expect(barra.querySelectorAll('.c2fc-indicador-deslizante').length).toBe(1);
  });
});

describe('REQ-362: Abas com 1-2 abas (sem seletor compacto) seguem a troca feita pelo módulo', () => {
  it('aria-selected trocado direto pelo JS do módulo move o indicador', async () => {
    document.body.innerHTML = '<div data-c2f-abas class="c2fc-abas-lista">'
      + '<button class="c2fc-aba" data-c2f-aba="a">A</button><button class="c2fc-aba" data-c2f-aba="b">B</button></div>'
      + '<div data-c2f-painel="a">PA</div><div data-c2f-painel="b">PB</div>';
    const barra = document.querySelector('[data-c2f-abas]');
    geometria(barra);
    carregar().iniciar(document);
    expect(x(barra)).toBe('0px');
    const [a, b] = barra.querySelectorAll('.c2fc-aba');
    a.setAttribute('aria-selected', 'false');
    b.setAttribute('aria-selected', 'true');
    await microtarefas();
    expect(x(barra)).toBe('80px');
  });
});

describe('REQ-362 (M-5): varredura de barras agregada', () => {
  it('muitos nós inseridos no mesmo ciclo = uma varredura por raiz, só Elements', async () => {
    const c = carregar();
    c.iniciar(document);
    const original = Element.prototype.querySelectorAll;
    let chamadas = 0; const alvos = [];
    Element.prototype.querySelectorAll = function (s) { if (s === '.c2fc-abas-lista') { chamadas++; alvos.push(this.tagName + this.childNodes.length); } return original.call(this, s); };
    try {
      const raiz = document.createElement('div');
      document.body.appendChild(raiz);
      for (let i = 0; i < 20; i++) { raiz.appendChild(document.createTextNode('x')); raiz.appendChild(document.createElement('span')); }
      expect(chamadas).toBe(0);
      await microtarefas();
      expect(chamadas).toBe(1);
      expect(alvos).toEqual(['DIV40']);
    } finally { Element.prototype.querySelectorAll = original; }
  });
});

describe('REQ-362 (N-1): lote grande tem custo linear', () => {
  it('5000 nós aninhados no mesmo ciclo = 1 varredura e nenhum contains()', async () => {
    const c = carregar();
    c.iniciar(document);
    const orig = Element.prototype.querySelectorAll;
    const origContains = Node.prototype.contains;
    let varreduras = 0, contains = 0;
    Element.prototype.querySelectorAll = function (s) { if (s === '.c2fc-abas-lista') varreduras++; return orig.call(this, s); };
    Node.prototype.contains = function (n) { contains++; return origContains.call(this, n); };
    try {
      const raiz = document.createElement('div');
      document.body.appendChild(raiz);
      for (let i = 0; i < 5000; i++) raiz.appendChild(document.createElement('span'));
      await microtarefas();
      expect(varreduras).toBe(1);
      expect(contains).toBe(0);
    } finally { Element.prototype.querySelectorAll = orig; Node.prototype.contains = origContains; }
  });
});

describe('REQ-362 (M-1): Select._posicionar usa a parte visível com html[data-c2f-fit]', () => {
  function posicionar(fit) {
    document.body.innerHTML = '<select data-c2f-select><option value="a">A</option></select>';
    const c = carregar();
    const sel = c.criar('select', document.querySelector('select'));
    const raiz = document.documentElement;
    if (fit) { raiz.setAttribute('data-c2f-fit', ''); raiz.style.setProperty('--c2f-vp-top', '1000px'); raiz.style.setProperty('--c2f-vp-h', '600px'); }
    Object.defineProperty(window, 'innerHeight', { configurable: true, value: 3000 });
    sel.gatilho.getBoundingClientRect = () => ({ top: 1500, bottom: 1540, left: 10, right: 210, width: 200, height: 40 });
    sel._posicionar();
    const acima = sel.painel.classList.contains('c2fc-acima');
    raiz.removeAttribute('data-c2f-fit'); raiz.style.removeProperty('--c2f-vp-top'); raiz.style.removeProperty('--c2f-vp-h');
    return acima;
  }
  it('sem fit usa innerHeight (abre para baixo)', () => { expect(posicionar(false)).toBe(false); });
  it('com fit, select perto do fim da parte visível (1000..1600) abre para cima', () => { expect(posicionar(true)).toBe(true); });
});
