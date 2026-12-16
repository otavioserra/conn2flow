import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import { Window } from 'happy-dom';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

/**
 * REQ-360 (BATCH-370) — Frente 2.4 item 1: paleta Ctrl+K com entrada escalonada SÓ na abertura (busca vazia,
 * teto baixo), nunca na digitação/filtragem; degrada sem `c2fControles.movimento`; nada escalonado sob
 * reduced motion. E o distributed-frame.js deixa de contar `.c2fc-overlay-saindo` como modal aberto.
 */

const ler = (arquivo) => readFileSync(arquivo, 'utf8').replace(/\r\n/g, '\n');
const topbar = ler('gestor/assets/global/admin-topbar.js');
const controles = ler('gestor/assets/interface/controles.js');
const frameScript = ler('gestor/assets/global/distributed-frame.js');
const markup = ler('gestor/resources/pt-br/components/admin-topbar-tailwind/admin-topbar-tailwind.html');

const origem = window.location.origin;
const PALETA = [
  { id: 'p:1', tipo: 'modulo', nome: 'Páginas', grupo: 'Conteúdo', url: origem + '/admin-paginas/', icone: 'file-text' },
  { id: 'p:2', tipo: 'acao', nome: 'Adicionar página', grupo: 'Conteúdo', url: origem + '/admin-paginas/adicionar/', icone: 'plus' },
  { id: 'p:3', tipo: 'modulo', nome: 'Usuários', grupo: 'Acesso', url: origem + '/usuarios/', icone: 'users' },
  { id: 'c:perfil', tipo: 'conta', nome: 'Meu perfil', url: origem + '/perfil-usuario/' },
];

function montar() {
  window.gestor = window.gestor || {};
  document.body.innerHTML = markup + '<main data-admin-main></main>';
  document.querySelector('[data-admin-topbar]').dataset.topbarState = JSON.stringify({ favoritos: [], catalogo: [], paleta: PALETA });
  const paleta = document.getElementById('topbar-paleta');
  paleta.showModal = vi.fn(() => paleta.setAttribute('open', ''));
  paleta.close = vi.fn(() => { paleta.removeAttribute('open'); paleta.dispatchEvent(new Event('close')); });
  vm.runInThisContext(topbar);
  return {
    paleta,
    lista: paleta.querySelector('[data-topbar-paleta-lista]'),
    abrir: document.querySelector('[data-topbar-paleta-abrir]'),
    busca: paleta.querySelector('[data-topbar-paleta-busca]'),
    itens: () => Array.from(paleta.querySelectorAll('.c2fc-paleta-item')),
  };
}

const digitar = (busca, valor) => { busca.value = valor; busca.dispatchEvent(new Event('input', { bubbles: true })); };
const tecla = (alvo, key) => alvo.dispatchEvent(new KeyboardEvent('keydown', { key, bubbles: true, cancelable: true }));
const reduzir = (sim) => {
  window.matchMedia = (q) => ({ matches: !!sim && /prefers-reduced-motion: reduce/.test(q), media: q, addListener() {}, removeListener() {} });
};

let matchMediaOriginal;
beforeEach(() => { matchMediaOriginal = window.matchMedia; });
afterEach(() => {
  document.body.innerHTML = '';
  delete window.c2fControles;
  window.matchMedia = matchMediaOriginal;
  vi.restoreAllMocks();
});

describe('REQ-360: paleta Ctrl+K — entrada escalonada', () => {
  it('a abertura chama escalonar uma vez na lista, só nos itens visíveis e com teto baixo', () => {
    const escalonar = vi.fn(() => 4);
    window.c2fControles = { movimento: { escalonar } };
    const p = montar();
    p.abrir.click();
    expect(p.paleta.open).toBe(true);
    expect(escalonar).toHaveBeenCalledTimes(1);
    const [container, seletor, opcoes] = escalonar.mock.calls[0];
    expect(container).toBe(p.lista);
    expect(seletor).toBe('.c2fc-paleta-item:not([hidden])');
    expect(opcoes.passoMs).toBeGreaterThan(0);
    expect(opcoes.passoMs).toBeLessThanOrEqual(15);
    expect(opcoes.tetoMs).toBeLessThanOrEqual(120);
    // A lista já está montada e completa (busca vazia) quando a entrada é escalonada.
    expect(p.busca.value).toBe('');
    expect(p.lista.querySelectorAll(seletor)).toHaveLength(4);
  });

  it('digitação, filtragem, setas e mouse não escalonam; reabrir escalona de novo', () => {
    const escalonar = vi.fn(() => 4);
    window.c2fControles = { movimento: { escalonar } };
    const p = montar();
    p.abrir.click();
    expect(escalonar).toHaveBeenCalledTimes(1);
    digitar(p.busca, 'pag');
    digitar(p.busca, 'pagina adic');
    digitar(p.busca, '');
    tecla(p.busca, 'ArrowDown');
    tecla(p.busca, 'ArrowUp');
    p.itens()[2].dispatchEvent(new MouseEvent('mousemove', { bubbles: true }));
    expect(p.itens()[2].getAttribute('aria-selected')).toBe('true');
    expect(escalonar).toHaveBeenCalledTimes(1);
    p.paleta.close();
    p.abrir.click();
    expect(escalonar).toHaveBeenCalledTimes(2);
  });

  it('com o controles.js real: abertura marca os itens com a classe e o teto; digitação não', () => {
    reduzir(false);
    vm.runInThisContext(controles);
    expect(typeof window.c2fControles.movimento.escalonar).toBe('function');
    const p = montar();
    p.abrir.click();
    const itens = p.itens();
    expect(itens.every((li) => li.classList.contains('c2fc-entrada-escalonada'))).toBe(true);
    expect(itens.map((li) => li.style.getPropertyValue('--c2fc-stagger-i'))).toEqual(['0', '1', '2', '3']);
    expect(itens[0].style.getPropertyValue('--c2fc-stagger-teto')).toBe('120ms');
    // Fim da animação limpa a marca; a filtragem seguinte não a recoloca.
    itens.forEach((li) => li.dispatchEvent(new Event('animationend')));
    expect(itens.some((li) => li.classList.contains('c2fc-entrada-escalonada'))).toBe(false);
    digitar(p.busca, 'usu');
    digitar(p.busca, '');
    expect(p.itens().some((li) => li.classList.contains('c2fc-entrada-escalonada'))).toBe(false);
  });

  it('M4: digitar logo após abrir encerra a entrada na hora (controles.js real), sem reanimar itens', () => {
    reduzir(false);
    vm.runInThisContext(controles);
    const p = montar();
    p.abrir.click();
    expect(p.itens().every((li) => li.classList.contains('c2fc-entrada-escalonada'))).toBe(true);
    digitar(p.busca, 'pag'); // antes de qualquer animationend
    for (const li of p.itens()) {
      expect(li.classList.contains('c2fc-entrada-escalonada')).toBe(false);
      for (const v of ['i', 'passo', 'teto']) expect(li.style.getPropertyValue(`--c2fc-stagger-${v}`)).toBe('');
    }
    digitar(p.busca, '');
    expect(p.itens().some((li) => li.classList.contains('c2fc-entrada-escalonada'))).toBe(false);
  });

  it('M4: limparEscalonada só no 1º input depois de cada abertura', () => {
    const escalonar = vi.fn(() => 4);
    const limparEscalonada = vi.fn(() => 0);
    window.c2fControles = { movimento: { escalonar, limparEscalonada } };
    const p = montar();
    p.abrir.click();
    expect(limparEscalonada).not.toHaveBeenCalled();
    digitar(p.busca, 'p');
    digitar(p.busca, 'pa');
    expect(limparEscalonada).toHaveBeenCalledTimes(1);
    expect(limparEscalonada).toHaveBeenCalledWith(p.lista);
    p.paleta.close();
    p.abrir.click();
    digitar(p.busca, 'u');
    expect(limparEscalonada).toHaveBeenCalledTimes(2);
  });

  it.each([
    ['movimento sem limparEscalonada', () => undefined],
    ['limparEscalonada que lança erro', () => () => { throw new Error('x'); }],
  ])('M4 %s: a topbar retira classe e variáveis sozinha', (_nome, limpador) => {
    const escalonar = (lista, seletor) => {
      lista.querySelectorAll(seletor).forEach((li, i) => {
        li.classList.add('c2fc-entrada-escalonada');
        li.style.setProperty('--c2fc-stagger-i', String(i));
        li.style.setProperty('--c2fc-stagger-passo', '12ms');
        li.style.setProperty('--c2fc-stagger-teto', '120ms');
      });
    };
    const movimento = { escalonar };
    const fn = limpador();
    if (fn) movimento.limparEscalonada = fn;
    window.c2fControles = { movimento };
    const p = montar();
    p.abrir.click();
    expect(() => digitar(p.busca, 'pag')).not.toThrow();
    for (const li of p.itens()) {
      expect(li.classList.contains('c2fc-entrada-escalonada')).toBe(false);
      expect(li.style.getPropertyValue('--c2fc-stagger-i')).toBe('');
      expect(li.style.getPropertyValue('--c2fc-stagger-teto')).toBe('');
    }
    expect(p.itens().filter((li) => !li.hidden).length).toBeGreaterThan(0);
  });

  it('sob prefers-reduced-motion nada é escalonado e a paleta abre normalmente', () => {
    reduzir(true);
    vm.runInThisContext(controles);
    const p = montar();
    p.abrir.click();
    expect(p.paleta.open).toBe(true);
    expect(p.itens()).toHaveLength(4);
    expect(p.itens().some((li) => li.classList.contains('c2fc-entrada-escalonada'))).toBe(false);
    expect(p.itens()[0].style.getPropertyValue('--c2fc-stagger-i')).toBe('');
  });

  it.each([
    ['sem c2fControles', () => { delete window.c2fControles; }],
    ['c2fControles sem movimento', () => { window.c2fControles = {}; }],
    ['escalonar que lança erro', () => { window.c2fControles = { movimento: { escalonar: () => { throw new Error('x'); } } }; }],
  ])('%s: a paleta abre, lista, foca e navega sem erro', (_nome, preparar) => {
    preparar();
    const p = montar();
    expect(() => p.abrir.click()).not.toThrow();
    expect(p.paleta.open).toBe(true);
    expect(p.itens()).toHaveLength(4);
    expect(document.activeElement).toBe(p.busca);
    tecla(p.busca, 'ArrowDown');
    expect(p.itens()[1].getAttribute('aria-selected')).toBe('true');
  });

  it('o realce segue visível na navegação por teclado (scrollIntoView nearest), sem animação JS extra', () => {
    const escalonar = vi.fn(() => 4);
    window.c2fControles = { movimento: { escalonar } };
    const p = montar();
    p.abrir.click();
    const rolar = vi.fn();
    p.itens().forEach((li) => { li.scrollIntoView = rolar; });
    tecla(p.busca, 'ArrowDown');
    expect(rolar).toHaveBeenLastCalledWith({ block: 'nearest' });
    expect(escalonar).toHaveBeenCalledTimes(1);
  });
});

describe('REQ-360: distributed-frame.js ignora overlay em saída', () => {
  const central = 'https://central.example:8443';
  const client = 'https://client.example:9443';
  const ctx = 'a'.repeat(64);
  const janelas = [];
  afterEach(() => { while (janelas.length) janelas.pop().happyDOM.abort(); });

  function carregar(win, dataset) {
    Object.defineProperty(win.document, 'currentScript', { value: { dataset }, configurable: true });
    vm.runInNewContext(frameScript, { window: win, document: win.document, URL, URLSearchParams, WeakMap });
  }
  const tick = () => new Promise((r) => setTimeout(r, 0));

  it('Escape no seletor fecha mesmo com um overlay interno ainda na transição de saída', () => {
    const win = new Window({ url: `${client}/en/distribuido/products/`, width: 1200, height: 800 });
    janelas.push(win);
    win.document.body.innerHTML = `<iframe data-c2f-md-central="${central}/base/" aria-label="Produtos"></iframe>`;
    const panel = win.document.querySelector('iframe');
    const post = vi.spyOn(panel.contentWindow, 'postMessage').mockImplementation(() => {});
    carregar(win, { distributedPicker: '/en/admin-arquivos/', distributedShell: '/en/distribuido/', distributedSlug: 'products' });
    const evento = new win.Event('message');
    Object.assign(evento, { origin: central, source: panel.contentWindow, data: { type: 'c2f:distributed-file-picker-open', id: 7, title: 'Arquivos', cancel: 'Cancelar', urlQuery: '' } });
    win.dispatchEvent(evento);
    const picker = win.document.querySelector('.c2f-distributed-picker');
    const frame = picker.querySelector('iframe');
    const inner = win.document.implementation.createHTMLDocument('Arquivos');
    Object.defineProperty(frame, 'contentDocument', { value: inner });
    frame.dispatchEvent(new win.Event('load'));
    const esc = () => inner.dispatchEvent(new win.KeyboardEvent('keydown', { key: 'Escape', cancelable: true }));
    inner.body.innerHTML = '<div class="c2fc-overlay" data-c2fc-dialogo="confirmar"></div>';
    esc();
    expect(picker.open).toBe(true);                       // overlay aberto: Escape é dele
    inner.querySelector('.c2fc-overlay').classList.add('c2fc-overlay-saindo');
    esc();                                                // ainda no DOM (~300 ms), mas já fechado
    expect(win.document.querySelector('.c2f-distributed-picker')).toBeNull();
    expect(post).toHaveBeenLastCalledWith({ type: 'c2f:distributed-file-picker-closed', id: 7, data: undefined }, central);
  });

  it('o backdrop do pai é desligado assim que o overlay entra em saída', async () => {
    const win = new Window({ url: `${central}/base/_distributed/run/${ctx}/products/` });
    janelas.push(win);
    const parent = { postMessage: vi.fn() };
    Object.defineProperty(win, 'parent', { value: parent, configurable: true });
    carregar(win, { distributedParent: client + '/' });
    const doc = win.document;
    parent.postMessage.mockClear();
    const fundo = doc.createElement('div');
    fundo.className = 'c2fc-overlay';
    fundo.dataset.c2fcDialogo = 'confirmar';
    doc.body.appendChild(fundo);
    await tick();
    fundo.classList.add('c2fc-overlay-saindo');
    await tick();
    const backdrop = parent.postMessage.mock.calls.map(([d]) => d).filter((d) => d.type === 'c2f:distributed:backdrop');
    expect(backdrop.map((d) => d.active)).toEqual([true, false]);
    expect(doc.body.contains(fundo)).toBe(true);
  });
});
