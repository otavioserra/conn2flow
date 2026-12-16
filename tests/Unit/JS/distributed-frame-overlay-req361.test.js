import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import { Window } from 'happy-dom';
import { afterEach, describe, expect, it, vi } from 'vitest';

/**
 * REQ-361 (BL-089) — overlay duplo no iframe distribuído, A3 e M5.
 * - Iframe: um detector só (`dialog:modal`, `.c2fc-overlay` visível e fora da saída, `[data-c2f-modal]` sem `.hidden`)
 *   e mensagem `{active, color, phase, dur}`: a saída sai já no início da animação de saída, com a duração dela.
 * - Pai: a sombra acompanha o ritmo (transition de opacity, remoção depois do fade), instantânea sob reduced motion
 *   e para mensagens sem `dur`; furo arredondado para dentro do iframe em pixel de dispositivo e ResizeObserver no painel.
 * - A3: no bloco reduced motion do controles.css, nenhum estado de diálogo com escala.
 * - M5: seletor fecha na hora (estado, foco), o nó sai depois da transição e nunca fica resíduo.
 * happy-dom não carrega o CSS nem implementa `:modal`: getComputedStyle, matchMedia e `:modal` são dublês.
 */
const script = readFileSync('gestor/assets/global/distributed-frame.js', 'utf8');
const central = 'https://central.example:8443';
const client = 'https://client.example:9443';
const ctx = 'b'.repeat(64);
const run = `${central}/base/_distributed/run/${ctx}/`;
const windows = [];

afterEach(() => {
  vi.useRealTimers();
  while (windows.length) windows.pop().happyDOM.abort();
});

function load(win, dataset) {
  Object.defineProperty(win.document, 'currentScript', { value: { dataset }, configurable: true });
  vm.runInNewContext(script, { window: win, document: win.document, URL, URLSearchParams, WeakMap });
}

function message(win, origin, source, data) {
  const ev = new win.Event('message');
  Object.assign(ev, { origin, source, data });
  win.dispatchEvent(ev);
}

const tick = () => new Promise((resolve) => setTimeout(resolve, 0));

function reduce(win, on) {
  win.matchMedia = (q) => ({ matches: !!on && /prefers-reduced-motion:\s*reduce/.test(q), media: q, addListener() {}, removeListener() {} });
}

/**
 * Estilos computados como os do controles.css: overlay entra em 200 ms e sai em 120 ms (`.c2fc-overlay-saindo`);
 * `::backdrop` de <dialog> em 200 ms; seletor com a transição de 280 ms (I2, `overlay: auto`).
 */
function fakeStyles(win) {
  const real = win.getComputedStyle.bind(win);
  win.getComputedStyle = (el, pseudo) => {
    const base = { animationName: 'none', animationDuration: '0s', animationDelay: '0s', transitionDuration: '0s', transitionDelay: '0s', backgroundColor: '' };
    if (pseudo === '::backdrop') return { ...base, transitionDuration: '0.2s', backgroundColor: 'rgba(15, 23, 42, 0.5)' };
    if (el.classList && el.classList.contains('c2fc-overlay')) {
      const saindo = el.classList.contains('c2fc-overlay-saindo');
      return { ...base, animationName: saindo ? 'c2fc-overlay-sai' : 'c2fc-overlay-entra', animationDuration: saindo ? '120ms' : '0.2s', backgroundColor: el.style.background || 'rgba(15, 23, 42, 0.6)' };
    }
    if (el.classList && el.classList.contains('c2f-distributed-picker')) return { ...base, transitionDuration: '0.2s, 0.28s, 0.28s, 0.28s' };
    if (el.hasAttribute && el.hasAttribute('data-c2f-modal')) return { ...base, backgroundColor: 'rgba(15, 23, 42, 0.6)' };
    return real(el, pseudo);
  };
}

/** Documento do Central dentro do iframe, com um pai falso que registra as mensagens. */
function frame(body = '', { reduced = false } = {}) {
  const win = new Window({ url: `${run}products/` });
  windows.push(win);
  const parent = { postMessage: vi.fn() };
  Object.defineProperty(win, 'parent', { value: parent, configurable: true });
  win.document.body.innerHTML = body;
  fakeStyles(win);
  reduce(win, reduced);
  load(win, { distributedParent: client + '/' });
  parent.postMessage.mockClear();
  const sent = () => parent.postMessage.mock.calls.map(([data]) => data).filter((d) => d.type === 'c2f:distributed:backdrop');
  return { win, doc: win.document, parent, sent };
}

/** O que o c2fControles.dialogo.confirmar monta (controles.js:558-595) e como ele fecha (`sairDepois`). */
function confirmar(doc) {
  const fundo = doc.createElement('div');
  fundo.className = 'c2fc-overlay';
  fundo.dataset.c2fcDialogo = 'confirmar';
  fundo.innerHTML = '<div class="c2fc-dialogo" role="dialog" aria-modal="true"><button data-c2fc-cancelar>Cancelar</button></div>';
  doc.body.appendChild(fundo);
  return fundo;
}

describe('iframe: detector único e mensagem com fase e duração', () => {
  it('confirmar → exatamente uma mensagem active:true (enter, 200 ms); cancelar → active:false já na saída (exit, 120 ms)', async () => {
    const { doc, sent } = frame();
    const fundo = confirmar(doc);
    await tick();
    expect(sent()).toEqual([{ type: 'c2f:distributed:backdrop', active: true, color: 'rgba(15, 23, 42, 0.6)', phase: 'enter', dur: 200 }]);
    // Fechar: a classe de saída entra e o nó continua na página durante a animação.
    fundo.classList.add('c2fc-overlay-saindo');
    await tick();
    expect(sent()).toHaveLength(2);
    expect(sent()[1]).toEqual({ type: 'c2f:distributed:backdrop', active: false, phase: 'exit', dur: 120 });
    fundo.remove();
    await tick();
    expect(sent()).toHaveLength(2);
  });

  it('o modal de deleção Tailwind ([data-c2f-modal="delecao"]) conta como modal ao perder .hidden', async () => {
    const { doc, sent } = frame('<div data-c2f-modal="delecao" class="fixed inset-0 hidden items-center justify-center bg-slate-900/60"></div>');
    expect(sent()).toEqual([]);
    const modal = doc.querySelector('[data-c2f-modal="delecao"]');
    modal.classList.remove('hidden');
    modal.classList.add('flex');
    await tick();
    expect(sent()).toEqual([{ type: 'c2f:distributed:backdrop', active: true, color: 'rgba(15, 23, 42, 0.6)', phase: 'enter', dur: 0 }]);
    modal.classList.add('hidden');
    modal.classList.remove('flex');
    await tick();
    expect(sent()[1]).toEqual({ type: 'c2f:distributed:backdrop', active: false, phase: 'exit', dur: 0 });
  });

  it('modal Tailwind inserido já visível e overlay trocado por outro mantêm uma única sombra', async () => {
    const { doc, sent } = frame();
    const a = confirmar(doc);
    await tick();
    const wrap = doc.createElement('div');
    wrap.innerHTML = '<div data-c2f-modal="alerta" class="fixed inset-0 flex"></div>';
    doc.body.appendChild(wrap);
    a.classList.add('c2fc-overlay-saindo');
    await tick();
    expect(sent().map((m) => m.active)).toEqual([true]);
    wrap.remove();
    await tick();
    expect(sent().map((m) => [m.active, m.phase])).toEqual([[true, 'enter'], [false, 'exit']]);
  });

  it('<dialog> nativo modal segue com o ritmo do ::backdrop e sob reduced motion a duração é 0', async () => {
    for (const reduced of [false, true]) {
      const { doc, win, sent } = frame('<dialog id="d"></dialog>', { reduced });
      const proto = win.HTMLDialogElement.prototype;
      const { showModal, close, matches } = proto;
      proto.showModal = function () { this.modal = true; return showModal.call(this); };
      proto.close = function (...args) { this.modal = false; return close.apply(this, args); };
      proto.matches = function (selector) { return selector === ':modal' ? !!(this.open && this.modal) : matches.call(this, selector); };
      doc.getElementById('d').showModal();
      await tick();
      expect(sent()).toEqual([{ type: 'c2f:distributed:backdrop', active: true, color: 'rgba(15, 23, 42, 0.5)', phase: 'enter', dur: reduced ? 0 : 200 }]);
    }
  });

  it('reduced motion no iframe: a confirmação manda dur 0 na entrada e na saída', async () => {
    const { doc, sent } = frame('', { reduced: true });
    const fundo = confirmar(doc);
    await tick();
    fundo.classList.add('c2fc-overlay-saindo');
    await tick();
    expect(sent().map((m) => m.dur)).toEqual([0, 0]);
  });
});

/** Página do cliente com a moldura do painel distribuído. */
function shellPage({ reduced = false, dpr = 1, rect = { left: 256, top: 64, right: 1200, bottom: 800 } } = {}) {
  const win = new Window({ url: `${client}/en/distribuido/products/`, width: 1200, height: 800 });
  windows.push(win);
  win.document.body.innerHTML = `<aside>menu</aside><iframe data-c2f-md-central="${central}/base/" aria-label="Produtos"></iframe>`;
  const panel = win.document.querySelector('iframe');
  const post = vi.spyOn(panel.contentWindow, 'postMessage').mockImplementation(() => {});
  let box = { ...rect };
  panel.getBoundingClientRect = () => ({ ...box, width: box.right - box.left, height: box.bottom - box.top, x: box.left, y: box.top });
  Object.defineProperty(win, 'devicePixelRatio', { value: dpr, configurable: true });
  const observers = [];
  win.ResizeObserver = class {
    constructor(cb) { this.cb = cb; this.targets = []; observers.push(this); }
    observe(t) { this.targets.push(t); }
    unobserve() {}
    disconnect() { this.targets = []; }
  };
  const supports = win.CSS.supports.bind(win.CSS);
  win.CSS.supports = (p, v) => (p === 'overlay' ? true : supports(p, v));
  // Temporizadores do happy-dom são do próprio Window: delegam aos globais, que vi.useFakeTimers() controla.
  win.setTimeout = (fn, ms) => setTimeout(fn, ms);
  win.clearTimeout = (id) => clearTimeout(id);
  fakeStyles(win);
  reduce(win, reduced);
  load(win, { distributedPicker: '/en/admin-arquivos/', distributedShell: '/en/distribuido/', distributedSlug: 'products' });
  const notify = (data) => message(win, central, panel.contentWindow, data);
  const shades = () => win.document.querySelectorAll('.c2f-distributed-backdrop');
  return { win, doc: win.document, panel, post, notify, shades, observers, resize: (r) => { box = { ...r }; } };
}

describe('pai: sombra no mesmo ritmo e furo sem sobreposição', () => {
  it('entra com fade (0 → 1, mesma duração e curva) e sai com fade antes de remover o nó', () => {
    vi.useFakeTimers();
    const { notify, shades } = shellPage();
    notify({ type: 'c2f:distributed:backdrop', active: true, color: 'rgba(15, 23, 42, 0.6)', phase: 'enter', dur: 200 });
    const shade = shades()[0];
    expect(shade.style.opacity).toBe('1');
    expect(shade.style.transition).toContain('opacity 200ms');
    expect(shade.style.transition).toContain('--c2fc-curva-padrao');

    notify({ type: 'c2f:distributed:backdrop', active: false, phase: 'exit', dur: 120 });
    expect(shades()).toHaveLength(1);
    expect(shade.style.opacity).toBe('0');
    expect(shade.style.transition).toContain('opacity 120ms');
    vi.advanceTimersByTime(169);
    expect(shades()).toHaveLength(1);
    vi.advanceTimersByTime(2);
    expect(shades()).toHaveLength(0);
  });

  it('transitionend de opacity remove na hora; voltar a escurecer durante a saída reaproveita o mesmo nó', () => {
    vi.useFakeTimers();
    const { win, notify, shades } = shellPage();
    notify({ type: 'c2f:distributed:backdrop', active: true, phase: 'enter', dur: 200 });
    const shade = shades()[0];
    notify({ type: 'c2f:distributed:backdrop', active: false, phase: 'exit', dur: 120 });
    notify({ type: 'c2f:distributed:backdrop', active: true, phase: 'enter', dur: 200 });
    expect(shades()).toHaveLength(1);
    expect(shades()[0]).toBe(shade);
    expect(shade.style.opacity).toBe('1');
    vi.advanceTimersByTime(500);
    expect(shades()).toHaveLength(1);

    notify({ type: 'c2f:distributed:backdrop', active: false, phase: 'exit', dur: 120 });
    const other = new win.Event('transitionend');
    Object.assign(other, { propertyName: 'background-color' });
    shade.dispatchEvent(other);
    expect(shades()).toHaveLength(1);
    const end = new win.Event('transitionend');
    Object.assign(end, { propertyName: 'opacity' });
    shade.dispatchEvent(end);
    expect(shades()).toHaveLength(0);
  });

  it.each(['temporizador', 'transitionend'])('C2/M1: ao remover a sombra de saída (%s) desliga resize, scroll e ResizeObserver', (via) => {
    vi.useFakeTimers();
    const { win, notify, shades, observers, panel } = shellPage();
    const add = vi.spyOn(win, 'addEventListener');
    const remove = vi.spyOn(win, 'removeEventListener');
    notify({ type: 'c2f:distributed:backdrop', active: true, phase: 'enter', dur: 200 });
    expect(observers[0].targets).toContain(panel);
    expect(add.mock.calls.map(([t]) => t)).toEqual(expect.arrayContaining(['resize', 'scroll']));
    const shade = shades()[0];
    notify({ type: 'c2f:distributed:backdrop', active: false, phase: 'exit', dur: 120 });
    // Ainda saindo: o furo continua acompanhando o painel.
    expect(observers[0].targets).toContain(panel);
    expect(remove.mock.calls.map(([t]) => t)).not.toContain('resize');
    if (via === 'temporizador') vi.advanceTimersByTime(171);
    else {
      const end = new win.Event('transitionend');
      Object.assign(end, { propertyName: 'opacity' });
      shade.dispatchEvent(end);
    }
    expect(shades()).toHaveLength(0);
    expect(observers[0].targets).toEqual([]);
    expect(remove.mock.calls.map(([t]) => t)).toEqual(expect.arrayContaining(['resize', 'scroll']));
  });

  it('sob reduced motion (ou mensagem antiga sem dur) é instantâneo, sem transition', () => {
    for (const [reduced, extra] of [[true, { dur: 200 }], [false, {}]]) {
      const { notify, shades } = shellPage({ reduced });
      notify({ type: 'c2f:distributed:backdrop', active: true, ...extra });
      expect(shades()[0].style.transition).toBe('');
      expect(shades()[0].style.opacity).toBe('1');
      notify({ type: 'c2f:distributed:backdrop', active: false, ...extra });
      expect(shades()).toHaveLength(0);
    }
  });

  it('furo arredondado para DENTRO no pixel de dispositivo (1,25×) e recalculado quando o painel muda de tamanho', () => {
    const { notify, shades, observers, panel, resize } = shellPage({ dpr: 1.25, rect: { left: 256.3, top: 64.1, right: 1199.7, bottom: 799.9 } });
    notify({ type: 'c2f:distributed:backdrop', active: true });
    const clip = shades()[0].style.clipPath;
    // Esquerda/topo para cima, direita/base para baixo: 256.3 × 1.25 = 320.375 → 321 → 256.8; 64.1 → 80.125 → 81 → 64.8;
    // 1199.7 → 1499.625 → 1499 → 1199.2; 799.9 → 999.875 → 999 → 799.2.
    expect(clip).toContain('256.8px 64.8px, 256.8px 799.2px, 1199.2px 799.2px, 1199.2px 64.8px, 256.8px 64.8px');
    expect(observers).toHaveLength(1);
    expect(observers[0].targets).toContain(panel);
    resize({ left: 80.4, top: 64, right: 1200, bottom: 800 });
    observers[0].cb([]);
    // 80.4 × 1.25 = 100.5 → 101 → 80.8; 64 × 1.25 = 80 (já na grade) fica.
    expect(shades()[0].style.clipPath).toContain('80.8px 64px, 80.8px 800px');
    notify({ type: 'c2f:distributed:backdrop', active: false });
    expect(observers[0].targets).toEqual([]);
  });

  it('DPR 1,1 (zoom 110%, medido no Lab): topo e esquerda entram no iframe, sem fresta clara', () => {
    const { notify, shades } = shellPage({ dpr: 1.1 });
    notify({ type: 'c2f:distributed:backdrop', active: true });
    // 64 × 1.1 = 70.4 → 71 → 64.545 (a sombra cobre 0,6 px de dispositivo do iframe, nunca deixa fresta);
    // 256 × 1.1 = 281.6 → 282 → 256.364; 1200 × 1.1 = 1320 e 800 × 1.1 = 880 já na grade.
    expect(shades()[0].style.clipPath).toContain('256.364px 64.545px, 256.364px 800px, 1200px 800px, 1200px 64.545px, 256.364px 64.545px');
  });

  it.each([1, 1.25, 1.5, 1.75])('furo nunca sai do iframe e fica a menos de 1 px de dispositivo da borda (DPR %s)', (dpr) => {
    const rect = { left: 256.3, top: 64.45, right: 1199.6, bottom: 799.7 };
    const { notify, shades } = shellPage({ dpr, rect });
    notify({ type: 'c2f:distributed:backdrop', active: true });
    const nums = shades()[0].style.clipPath.match(/-?[\d.]+px/g).map(parseFloat).slice(10);
    const [left, top, , bottom, right] = [nums[0], nums[1], nums[2], nums[3], nums[4]];
    for (const [v, edge, inside] of [[left, rect.left, 1], [top, rect.top, 1], [right, rect.right, -1], [bottom, rect.bottom, -1]]) {
      expect((v - edge) * inside).toBeGreaterThanOrEqual(-0.001);
      expect(Math.abs(v - edge) * dpr).toBeLessThan(1);
    }
  });

  it('em 1× valores inteiros ficam intactos (sem encolher 1 px por erro de ponto flutuante)', () => {
    const { notify, shades } = shellPage();
    notify({ type: 'c2f:distributed:backdrop', active: true });
    expect(shades()[0].style.clipPath).toContain('256px 64px, 256px 800px, 1200px 800px, 1200px 64px, 256px 64px');
  });
});

describe('M5: saída do seletor distribuído', () => {
  const abrir = (notify, id = 1) => notify({ type: 'c2f:distributed-file-picker-open', id, title: 'Arquivos', cancel: 'Cancelar', urlQuery: '' });

  it('fecha na hora (foco no painel, resposta ao iframe) e remove o nó só depois da transição, sem resíduo', () => {
    vi.useFakeTimers();
    const { doc, notify, panel, post } = shellPage();
    abrir(notify);
    const picker = doc.querySelector('.c2f-distributed-picker');
    picker.querySelector('button').click();
    expect(picker.open).toBe(false);
    expect(doc.activeElement).toBe(panel);
    expect(post).toHaveBeenLastCalledWith({ type: 'c2f:distributed-file-picker-closed', id: 1, data: undefined }, central);
    expect(post.mock.calls.filter(([d]) => d.type === 'c2f:distributed-file-picker-closed')).toHaveLength(1);
    // Ainda animando a saída: o nó continua; repetir o fechamento é inofensivo (idempotente).
    expect(picker.isConnected).toBe(true);
    picker.dispatchEvent(new doc.defaultView.Event('close'));
    picker.querySelector('button').click();
    expect(post.mock.calls.filter(([d]) => d.type === 'c2f:distributed-file-picker-closed')).toHaveLength(1);
    vi.advanceTimersByTime(329);
    expect(picker.isConnected).toBe(true);
    vi.advanceTimersByTime(2);
    expect(doc.querySelectorAll('.c2f-distributed-picker')).toHaveLength(0);
  });

  it('transitionend da propriedade mais longa remove antes do temporizador; a de opacity (mais curta) não', () => {
    const { doc, win, notify } = shellPage();
    abrir(notify);
    const picker = doc.querySelector('.c2f-distributed-picker');
    picker.querySelector('button').click();
    const end = (elapsedTime) => { const ev = new win.Event('transitionend'); Object.assign(ev, { elapsedTime }); picker.dispatchEvent(ev); };
    end(0.2);
    expect(picker.isConnected).toBe(true);
    end(0.28);
    expect(picker.isConnected).toBe(false);
  });

  it('abrir de novo com o anterior ainda saindo remove o nó antigo na hora', () => {
    vi.useFakeTimers();
    const { doc, notify } = shellPage();
    abrir(notify, 1);
    const first = doc.querySelector('.c2f-distributed-picker');
    first.querySelector('button').click();
    abrir(notify, 2);
    expect(first.isConnected).toBe(false);
    const all = doc.querySelectorAll('.c2f-distributed-picker');
    expect(all).toHaveLength(1);
    expect(all[0].open).toBe(true);
    // Abrir por cima de um seletor ainda aberto também não deixa dois.
    abrir(notify, 3);
    expect(doc.querySelectorAll('.c2f-distributed-picker')).toHaveLength(1);
    vi.advanceTimersByTime(1000);
    expect(doc.querySelectorAll('.c2f-distributed-picker')).toHaveLength(1);
  });

  it('sob reduced motion o nó sai na hora', () => {
    const { doc, notify, panel } = shellPage({ reduced: true });
    abrir(notify);
    doc.querySelector('.c2f-distributed-picker button').click();
    expect(doc.querySelectorAll('.c2f-distributed-picker')).toHaveLength(0);
    expect(doc.activeElement).toBe(panel);
  });
});

describe('A3: controles.css sob prefers-reduced-motion', () => {
  const css = readFileSync('gestor/assets/interface/controles.css', 'utf8').replace(/\r\n/g, '\n').replace(/\/\*[\s\S]*?\*\//g, '');
  /** Corpo do último `@media (prefers-reduced-motion: reduce)`. */
  function reduceBlock() {
    const at = css.lastIndexOf('@media (prefers-reduced-motion: reduce)');
    const open = css.indexOf('{', at);
    let level = 0;
    for (let i = open; i < css.length; i++) {
      if (css[i] === '{') level++;
      else if (css[i] === '}' && --level === 0) return css.slice(open + 1, i);
    }
    throw new Error('bloco sem fim');
  }

  it('dialog[data-c2f-dialogo] (fechado e @starting-style) fica com transform: none, sem scale', () => {
    const block = reduceBlock();
    expect(block).not.toMatch(/scale\(/);
    expect(block).toMatch(/dialog\[data-c2f-dialogo\][^{]*\{\s*transform:\s*none;\s*\}/);
    const starting = block.slice(block.indexOf('@starting-style'));
    expect(starting).toMatch(/dialog\[data-c2f-dialogo\]\[open\][^{]*\{\s*transform:\s*none;\s*\}/);
    for (const sel of ['dialog.c2fc-paleta', '.c2f-distributed-picker', 'dialog[data-c2f-dialogo="fullscreen"]']) expect(block).toContain(sel);
  });

  it('a caixa do diálogo dinâmico (.c2fc-overlay > .c2fc-dialogo) não anima a escala', () => {
    expect(reduceBlock()).toMatch(/\.c2fc-overlay > \.c2fc-dialogo[^{]*\{\s*animation:\s*none;\s*\}/);
  });
});
