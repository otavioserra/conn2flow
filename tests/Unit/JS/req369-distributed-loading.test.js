import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import { Window } from 'happy-dom';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

/**
 * REQ-369 Frente 2.4 (BL-093) — loading de navegação na área do iframe distribuído.
 * - O iframe avisa `c2f:distributed:navigating` (active/doc) ao sair para outra tela: clique simples em link,
 *   submit que sai do documento, beforeunload/pagehide. Ignora modificadores, botão do meio, target != _self,
 *   download, âncora na mesma página, javascript:/mailto: e eventos já cancelados pela página.
 * - Só com o pai que anunciou `navloading` no handshake `c2f:distributed:features` (pai antigo: nada muda).
 * - O pai cobre apenas a parte visível do iframe (abaixo das barras), um único `.c2fc-giro` (REQ-358), e
 *   encerra no `ready`/`load` do próximo documento, no `active:false` ou após 15 s.
 * happy-dom não faz layout: medidas são dublês.
 */
// C2F_FRAME_JS: prova de regressão contra outra versão do arquivo (ex.: `git show HEAD:...`).
const script = readFileSync(process.env.C2F_FRAME_JS || 'gestor/assets/global/distributed-frame.js', 'utf8');
const css = readFileSync('gestor/assets/interface/controles.css', 'utf8');
const central = 'https://central.example:8443';
const client = 'https://client.example:9443';
const run = `${central}/base/_distributed/run/${'c'.repeat(64)}/`;
const shellBase = `${client}/en/distribuido/`;
const navType = 'c2f:distributed:navigating';
const windows = [];

beforeEach(() => { vi.useFakeTimers(); });
afterEach(() => {
  vi.useRealTimers();
  while (windows.length) windows.pop().happyDOM.abort();
});

function load(win, dataset) {
  win.setTimeout = (fn, ms) => setTimeout(fn, ms);
  win.clearTimeout = (id) => clearTimeout(id);
  Object.defineProperty(win.document, 'currentScript', { value: { dataset }, configurable: true });
  vm.runInNewContext(script, { window: win, document: win.document, URL, URLSearchParams, WeakMap, Date });
}

function message(win, origin, source, data) {
  const ev = new win.Event('message');
  Object.assign(ev, { origin, source, data });
  win.dispatchEvent(ev);
}

function rect(top, bottom, left = 0, right = 1000) {
  return { top, bottom, left, right, width: right - left, height: bottom - top, x: left, y: top };
}

/** Documento do Central dentro do iframe; `features` = o que o pai anunciou (null = pai antigo, sem resposta). */
function frame(body, { features = ['module', 'fit', 'navloading'], shell = true } = {}) {
  const win = new Window({ url: `${run}scheduling/editar/?id=7`, width: 1000, height: 700 });
  windows.push(win);
  const parent = { postMessage: vi.fn() };
  Object.defineProperty(win, 'parent', { value: parent, configurable: true });
  win.document.body.innerHTML = body;
  load(win, { distributedParent: `${client}/` });
  if (shell) message(win, client, parent, { type: 'c2f:distributed:shell', base: shellBase, slug: 'scheduling' });
  if (shell && features) message(win, client, parent, { type: 'c2f:distributed:features', features });
  const sent = () => parent.postMessage.mock.calls.filter(([d]) => d.type === navType).map(([d, origin]) => {
    expect(origin).toBe(client);
    return d;
  });
  const click = (el, init = {}) => {
    const ev = new win.MouseEvent('click', { bubbles: true, cancelable: true, button: 0, ...init });
    el.dispatchEvent(ev);
    return ev;
  };
  return { win, doc: win.document, parent, sent, click };
}

const links = '<a id="interno" href="lista/?pagina=2">Lista</a>'
  + '<a id="mesmo" href="editar/?id=7">Recarregar</a>'
  + '<a id="blank" href="lista/" target="_blank">Nova aba</a>'
  + '<a id="nomeado" href="lista/" target="outro">Outra janela</a>'
  + '<a id="self" href="lista/" target="_self">Self</a>'
  + '<a id="baixar" href="exportar/" download>Baixar</a>'
  + '<a id="ancora" href="#secao">Âncora</a>'
  + '<a id="ancora-abs" href="?id=7#secao">Âncora absoluta</a>'
  + '<a id="js" href="javascript:void(0)">JS</a>'
  + '<a id="mail" href="mailto:a@b.c">Mail</a>'
  + '<a id="ajax" href="lista/">AJAX</a>'
  + '<a id="com-span" href="lista/"><span id="dentro">Texto</span></a>';

describe('REQ-369 (BL-093) — gatilhos no iframe', () => {
  it('clique simples em link interno avisa o pai (active + doc), depois dos handlers da página', () => {
    const { doc, sent, click } = frame(links);
    click(doc.getElementById('interno'));
    expect(sent()).toEqual([]);
    vi.advanceTimersByTime(0);
    expect(sent()).toHaveLength(1);
    expect(sent()[0]).toMatchObject({ type: navType, active: true });
    expect(sent()[0].doc).toMatch(/^[a-z0-9]{1,32}$/);
  });

  it('clique num filho do link e target="_self" também contam; recarregar a mesma tela conta', () => {
    for (const id of ['dentro', 'self', 'mesmo']) {
      const { doc, sent, click } = frame(links);
      click(doc.getElementById(id));
      vi.advanceTimersByTime(0);
      expect(sent().map((d) => d.active), id).toEqual([true]);
    }
  });

  const ignored = [
    ['Ctrl', 'interno', { ctrlKey: true }],
    ['Cmd', 'interno', { metaKey: true }],
    ['Shift', 'interno', { shiftKey: true }],
    ['Alt', 'interno', { altKey: true }],
    ['botão do meio', 'interno', { button: 1 }],
    ['target=_blank', 'blank', {}],
    ['target nomeado', 'nomeado', {}],
    ['download', 'baixar', {}],
    ['âncora #', 'ancora', {}],
    ['âncora na mesma página', 'ancora-abs', {}],
    ['javascript:', 'js', {}],
    ['mailto:', 'mail', {}],
  ];
  for (const [name, id, init] of ignored) {
    it(`ignora: ${name}`, () => {
      const { doc, sent, click } = frame(links);
      click(doc.getElementById(id), init);
      vi.advanceTimersByTime(0);
      expect(sent()).toEqual([]);
    });
  }

  it('ignora clique já cancelado pela página (modal/AJAX), mesmo registrado depois do script', () => {
    const { doc, sent, click } = frame(links);
    doc.getElementById('ajax').addEventListener('click', (ev) => ev.preventDefault());
    click(doc.getElementById('ajax'));
    vi.advanceTimersByTime(0);
    expect(sent()).toEqual([]);
  });

  it('ignora link quando <base target="_blank"> manda abrir fora', () => {
    const { doc, sent, click } = frame(links);
    const base = doc.createElement('base');
    base.setAttribute('target', '_blank');
    doc.head.appendChild(base);
    click(doc.getElementById('interno'));
    vi.advanceTimersByTime(0);
    expect(sent()).toEqual([]);
  });

  it('submit que sai do documento avisa só a área do iframe (sem cobertura full do BL-058)', () => {
    const { doc, sent, parent } = frame('<form id="f" action="salvar/" method="post"><button>Salvar</button></form>');
    doc.getElementById('f').dispatchEvent(new doc.defaultView.Event('submit', { bubbles: true, cancelable: true }));
    vi.advanceTimersByTime(0);
    expect(sent().map((d) => d.active)).toEqual([true]);
    const loading = parent.postMessage.mock.calls.filter(([d]) => d.type === 'c2f:distributed:loading').map(([d]) => d);
    expect(loading.some((d) => d.full)).toBe(false);
  });

  it('submit ignorado: AJAX (preventDefault), target=_blank, formtarget e method=dialog', () => {
    const { doc, sent } = frame('<form id="ajax"></form><form id="nova" target="_blank"></form>'
      + '<form id="dlg" method="dialog"></form><form id="ft"><button id="b" formtarget="_blank">x</button></form>');
    const win = doc.defaultView;
    doc.getElementById('ajax').addEventListener('submit', (ev) => ev.preventDefault());
    for (const id of ['ajax', 'nova', 'dlg']) doc.getElementById(id).dispatchEvent(new win.Event('submit', { bubbles: true, cancelable: true }));
    const ev = new win.Event('submit', { bubbles: true, cancelable: true });
    Object.defineProperty(ev, 'submitter', { value: doc.getElementById('b') });
    doc.getElementById('ft').dispatchEvent(ev);
    vi.advanceTimersByTime(0);
    expect(sent()).toEqual([]);
  });

  it('beforeunload avisa; se a página pediu confirmação e o usuário ficou, encerra', () => {
    const a = frame('');
    a.win.dispatchEvent(new a.win.Event('beforeunload', { cancelable: true }));
    vi.advanceTimersByTime(0);
    expect(a.sent().map((d) => d.active)).toEqual([true]);

    const b = frame('');
    b.win.addEventListener('beforeunload', (ev) => ev.preventDefault());
    b.win.dispatchEvent(new b.win.Event('beforeunload', { cancelable: true }));
    vi.advanceTimersByTime(0);
    expect(b.sent().map((d) => d.active)).toEqual([true, false]);
  });

  it('clique já avisado: beforeunload não repete o início; pagehide só acrescenta `left` (o documento saiu)', () => {
    const { doc, win, sent, click } = frame(links);
    click(doc.getElementById('interno'));
    vi.advanceTimersByTime(0);
    win.dispatchEvent(new win.Event('beforeunload', { cancelable: true }));
    win.dispatchEvent(new win.Event('pagehide'));
    expect(sent().map((d) => [d.active, d.left === true])).toEqual([[true, false], [true, true]]);
  });

  it('pagehide isolado (navegação por script, sem clique nem beforeunload) avisa uma vez, já com `left`', () => {
    const { win, sent } = frame('');
    win.dispatchEvent(new win.Event('pagehide'));
    expect(sent()).toHaveLength(1);
    expect(sent()[0]).toMatchObject({ type: navType, active: true, left: true });
  });

  it('documento ainda vivo (download, 204, navegação cancelada): após 1,5 s o primeiro clique ou tecla encerra', () => {
    for (const [type, init] of [['click', {}], ['keydown', { key: 'Tab' }]]) {
      const { doc, win, sent, click } = frame(links + '<p id="texto">x</p>');
      click(doc.getElementById('interno'));
      vi.advanceTimersByTime(1500);
      const ev = type === 'click' ? new win.MouseEvent('click', { bubbles: true, cancelable: true })
        : new win.KeyboardEvent('keydown', { bubbles: true, ...init });
      doc.getElementById('texto').dispatchEvent(ev);
      expect(sent().map((d) => d.active), type).toEqual([true, false]);
    }
  });

  it('rolagem por toque sobre o iframe (pointerdown/touch, sem click) não encerra a espera', () => {
    const { doc, win, sent, click } = frame(links + '<p id="texto">x</p>');
    click(doc.getElementById('interno'));
    vi.advanceTimersByTime(2000);
    const down = new win.PointerEvent('pointerdown', { bubbles: true, pointerType: 'touch' });
    doc.getElementById('texto').dispatchEvent(down);
    doc.getElementById('texto').dispatchEvent(new win.Event('touchstart', { bubbles: true }));
    doc.getElementById('texto').dispatchEvent(new win.Event('pointerup', { bubbles: true }));
    expect(sent().map((d) => d.active)).toEqual([true]);
  });

  it('tecla repetida (ev.repeat) ou só modificador não encerram', () => {
    const { doc, win, sent, click } = frame(links);
    click(doc.getElementById('interno'));
    vi.advanceTimersByTime(2000);
    for (const key of ['Shift', 'Control', 'Alt', 'Meta']) doc.body.dispatchEvent(new win.KeyboardEvent('keydown', { bubbles: true, key }));
    doc.body.dispatchEvent(new win.KeyboardEvent('keydown', { bubbles: true, key: 'ArrowDown', repeat: true }));
    expect(sent().map((d) => d.active)).toEqual([true]);
    doc.body.dispatchEvent(new win.KeyboardEvent('keydown', { bubbles: true, key: 'ArrowDown' }));
    expect(sent().map((d) => d.active)).toEqual([true, false]);
  });

  it('clique duplo nos primeiros 120 ms é a mesma navegação: nada encerra', () => {
    const { doc, sent, click } = frame(links);
    const a = doc.getElementById('interno');
    click(a);
    vi.advanceTimersByTime(60);
    click(a);
    vi.advanceTimersByTime(60);
    expect(sent().map((d) => d.active)).toEqual([true]);
  });

  it('submit que vira anexo (sem pagehide): o clique seguinte no documento encerra', () => {
    const { doc, win, sent } = frame('<form id="f" action="exportar/"><input id="campo"></form>');
    doc.getElementById('f').dispatchEvent(new win.Event('submit', { bubbles: true, cancelable: true }));
    vi.advanceTimersByTime(2000);
    expect(sent().map((d) => d.active)).toEqual([true]);
    doc.getElementById('campo').dispatchEvent(new win.Event('pointerdown', { bubbles: true }));
    expect(sent().map((d) => d.active)).toEqual([true]);
    doc.getElementById('campo').dispatchEvent(new win.MouseEvent('click', { bubbles: true, cancelable: true }));
    expect(sent().map((d) => d.active)).toEqual([true, false]);
  });

  it('encerrada por interação, a saída real depois (pagehide) reabre com `left`', () => {
    const { doc, win, sent, click } = frame(links + '<p id="texto">x</p>');
    click(doc.getElementById('interno'));
    vi.advanceTimersByTime(1500);
    doc.getElementById('texto').dispatchEvent(new win.MouseEvent('click', { bubbles: true, cancelable: true }));
    win.dispatchEvent(new win.Event('pagehide'));
    expect(sent().map((d) => [d.active, d.left === true])).toEqual([[true, false], [false, false], [true, true]]);
  });

  it('volta do bfcache (pageshow persisted) encerra; e pode sair de novo', () => {
    const { doc, win, sent, click } = frame(links);
    click(doc.getElementById('interno'));
    vi.advanceTimersByTime(0);
    const ev = new win.Event('pageshow');
    Object.defineProperty(ev, 'persisted', { value: true });
    win.dispatchEvent(ev);
    click(doc.getElementById('interno'));
    vi.advanceTimersByTime(0);
    expect(sent().map((d) => d.active)).toEqual([true, false, true]);
  });

  it('timeout de segurança de 8 s encerra (alinhado ao loader BL-058)', () => {
    const { doc, sent, click } = frame(links);
    click(doc.getElementById('interno'));
    vi.advanceTimersByTime(7999);
    expect(sent().map((d) => d.active)).toEqual([true]);
    vi.advanceTimersByTime(1);
    expect(sent().map((d) => d.active)).toEqual([true, false]);
  });

  it('zero giro duplo: o carregamento de página do próprio iframe fica oculto enquanto o pai cobre', () => {
    const { doc, click } = frame(links + '<div class="c2fc-carregando c2fc-pagina"><div class="c2fc-giro"></div></div>');
    const own = doc.querySelector('.c2fc-carregando.c2fc-pagina');
    click(doc.getElementById('interno'));
    vi.advanceTimersByTime(0);
    expect(own.style.visibility).toBe('hidden');
    vi.advanceTimersByTime(8000);
    expect(own.style.visibility).toBe('');
  });

  it('P2-1: com a navegação ativa o iframe deixa de informar o próprio loading (o pai solta o BL-058)', () => {
    const { doc, parent, click } = frame(links + '<div class="c2fc-carregando c2fc-pagina"><div class="c2fc-giro"></div></div>');
    const loading = () => parent.postMessage.mock.calls.filter(([d]) => d.type === 'c2f:distributed:loading').map(([d]) => d);
    expect(loading().at(-1)).toMatchObject({ active: true, own: true });
    click(doc.getElementById('interno'));
    vi.advanceTimersByTime(0);
    expect(loading().at(-1)).toMatchObject({ active: false, full: false, own: false });
    // Aviso de loading antes do de navegação: o pai nunca mostra os dois juntos.
    const types = parent.postMessage.mock.calls.map(([d]) => d.type);
    expect(types.lastIndexOf('c2f:distributed:loading')).toBeLessThan(types.lastIndexOf(navType));
  });

  it('feature gate: pai antigo (sem resposta) ou sem `navloading` — nenhum aviso, submit mantém o BL-058', () => {
    for (const opts of [{ features: null }, { features: ['module', 'fit'] }, { shell: false }]) {
      const { doc, win, sent, click, parent } = frame(links + '<form id="f"></form>', opts);
      click(doc.getElementById('interno'));
      win.dispatchEvent(new win.Event('beforeunload', { cancelable: true }));
      win.dispatchEvent(new win.Event('pagehide'));
      doc.getElementById('f').dispatchEvent(new win.Event('submit', { bubbles: true, cancelable: true }));
      vi.advanceTimersByTime(0);
      expect(sent(), JSON.stringify(opts)).toEqual([]);
      const loading = parent.postMessage.mock.calls.filter(([d]) => d.type === 'c2f:distributed:loading').map(([d]) => d);
      expect(loading.some((d) => d.active && d.full)).toBe(true);
    }
  });
});

/** Página do cliente com Editbar fixa (0-30), topbar sticky (30-94, sobre a coluna do iframe) e menu (0-260). */
function shellPage({ panelTop = 94, inner = 800 } = {}) {
  const win = new Window({ url: `${shellBase}scheduling/`, width: 1280, height: inner, settings: { disableIframePageLoading: true } });
  windows.push(win);
  win.document.body.innerHTML = '<div id="c2f-site-toolbar" style="position:fixed;top:0"></div>'
    + '<header id="topo" style="position:sticky;top:0"></header>'
    + '<aside id="menu" style="position:fixed"></aside>'
    + `<main><iframe data-c2f-md-central="${central}/base/" src="/en/_distributed/frame/scheduling/?_gestor_md=1" aria-label="Agenda"></iframe></main>`;
  const doc = win.document;
  const panel = doc.querySelector('iframe[data-c2f-md-central]');
  const post = vi.fn();
  Object.defineProperty(panel, 'contentWindow', { value: { postMessage: post, location: { replace: vi.fn() } }, configurable: true });
  const state = { scrollY: 0 };
  Object.defineProperty(win, 'scrollY', { configurable: true, get: () => state.scrollY });
  Object.defineProperty(win, 'innerHeight', { configurable: true, get: () => inner });
  Object.defineProperty(win, 'innerWidth', { configurable: true, get: () => 1280 });
  panel.getBoundingClientRect = () => rect(panelTop - state.scrollY, panelTop - state.scrollY + 1500, 260, 1280);
  doc.getElementById('c2f-site-toolbar').getBoundingClientRect = () => rect(0, 30, 0, 1280);
  doc.getElementById('topo').getBoundingClientRect = () => rect(30, 94, 260, 1280);
  doc.getElementById('menu').getBoundingClientRect = () => rect(0, inner, 0, 260);
  win.ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };
  win.requestAnimationFrame = (fn) => { fn(); return 1; };
  win.c2fControles = { texto: (k) => (k === 'carregando' ? 'Carregando…' : k) };
  load(win, { distributedPicker: '/en/admin-arquivos/', distributedShell: '/en/distribuido/', distributedSlug: 'scheduling' });
  const notify = (data, origin = central) => message(win, origin, panel.contentWindow, data);
  const cover = () => doc.querySelector('.c2f-distributed-navegando');
  const scroll = (y) => { state.scrollY = y; win.dispatchEvent(new win.Event('scroll')); };
  /** `.c2fc-giro` visíveis na página (subindo pelos pais: display/visibility/hidden). */
  const spinners = () => [...doc.querySelectorAll('.c2fc-giro')].filter((g) => {
    for (let n = g; n && n !== doc.body; n = n.parentElement) if (n.hidden || n.style.display === 'none' || n.style.visibility === 'hidden') return false;
    return true;
  });
  /** Início + atraso de exibição (120 ms). */
  const begin = (d = 'docum1', extra = {}) => { notify({ type: navType, active: true, doc: d, ...extra }); vi.advanceTimersByTime(120); };
  return { win, doc, panel, post, notify, cover, scroll, spinners, begin };
}

const start = (doc = 'docum1') => ({ type: navType, active: true, doc });

describe('REQ-369 (BL-093) — cobertura no pai', () => {
  it('handshake: o pai anuncia `navloading` entre as capacidades', () => {
    const { notify, post } = shellPage();
    notify({ type: 'c2f:distributed:features' });
    const answer = post.mock.calls.map(([d]) => d).find((d) => d.type === 'c2f:distributed:features');
    expect(answer.features).toContain('navloading');
  });

  it('cobre só o retângulo visível do iframe: abaixo da topbar, à direita do menu, um único giro', () => {
    const { begin, cover, spinners, panel } = shellPage();
    begin();
    const c = cover();
    expect(c).not.toBeNull();
    expect(c.getAttribute('role')).toBe('status');
    expect(c.getAttribute('aria-live')).toBe('polite');
    // Texto visualmente oculto dentro da região viva; o giro é decorativo.
    // Entra vazia (uma região viva já preenchida pode não ser anunciada) e é preenchida no tick seguinte.
    expect(c.textContent).toBe('');
    vi.advanceTimersByTime(1);
    expect(c.textContent).toBe('Carregando…');
    expect(c.querySelector('span').style.position).toBe('absolute');
    expect(c.querySelector('.c2fc-giro').getAttribute('aria-hidden')).toBe('true');
    expect(panel.getAttribute('aria-busy')).toBe('true');
    expect(c.hasAttribute('data-c2f-viewport-positioned')).toBe(true);
    expect(c.style.position).toBe('fixed');
    expect([c.style.top, c.style.left, c.style.width, c.style.height]).toEqual(['94px', '260px', '1020px', '706px']);
    expect(c.querySelectorAll('.c2fc-giro')).toHaveLength(1);
    expect(spinners()).toHaveLength(1);
    // Não é um loading de página (controles.js remove `.c2fc-carregando.c2fc-pagina` ao terminar o dele).
    expect(c.matches('.c2fc-carregando, .c2fc-pagina')).toBe(false);
  });

  it('P1-1: fica abaixo da topbar (`sticky top-0 z-20`) e dos dropdowns dela, acima do iframe', () => {
    const { begin, cover } = shellPage();
    begin();
    const z = Number(cover().style.zIndex);
    expect(z).toBeGreaterThan(0);
    expect(z).toBeLessThan(20);
    const topbar = readFileSync('gestor/resources/pt-br/components/admin-topbar-tailwind/admin-topbar-tailwind.html', 'utf8');
    const zTopbar = Number(/sticky top-0 z-(\d+)/.exec(topbar)[1]);
    expect(z).toBeLessThan(zTopbar);
    // A folha não sobrescreve o z-index inline.
    const block = css.slice(css.indexOf('/* REQ-369 Frente 4 (BL-093)'), css.indexOf('/* fim REQ-369 Frente 4 */'));
    expect(block.replace(/\/\*[\s\S]*?\*\//g, '')).not.toMatch(/z-index/);
  });

  it('atraso de 120 ms: navegação rápida não pisca a camada', () => {
    const { notify, cover, panel } = shellPage();
    notify(start());
    vi.advanceTimersByTime(119);
    expect(cover()).toBeNull();
    notify({ type: 'c2f:distributed:ready' });
    vi.advanceTimersByTime(500);
    expect(cover()).toBeNull();
    expect(panel.hasAttribute('aria-busy')).toBe(false);
  });

  it('com o pai rolado, acompanha a parte visível (topo preso sob as barras)', () => {
    const { begin, cover, scroll } = shellPage();
    begin();
    scroll(300);
    expect([cover().style.top, cover().style.height]).toEqual(['94px', '706px']);
    scroll(1200);
    // Iframe termina em 94 - 1200 + 1500 = 394 px.
    expect([cover().style.top, cover().style.height]).toEqual(['94px', '300px']);
  });

  it('encerra no ready do próximo documento e no active:false', () => {
    const a = shellPage();
    a.begin();
    expect(a.cover()).not.toBeNull();
    a.notify({ type: 'c2f:distributed:ready' });
    expect(a.cover()).toBeNull();
    expect(a.panel.hasAttribute('aria-busy')).toBe(false);

    const c = shellPage();
    c.begin();
    expect(c.cover()).not.toBeNull();
    c.notify({ type: navType, active: false, doc: 'docum1' });
    expect(c.cover()).toBeNull();
  });

  it('P2-2: o load do documento antigo (ainda carregando) não encerra; o load depois do `left` encerra', () => {
    const { begin, cover, panel, win } = shellPage();
    begin();
    panel.dispatchEvent(new win.Event('load'));
    expect(cover()).not.toBeNull();
    begin('docum1', { left: true });
    panel.dispatchEvent(new win.Event('load'));
    expect(cover()).toBeNull();
  });

  it('P1-2: depois de 1,5 s a camada deixa de bloquear (clique chega ao iframe); teto de 8 s', () => {
    const { begin, cover, doc } = shellPage();
    begin();
    expect(cover().style.pointerEvents).toBe('');
    vi.advanceTimersByTime(1500 - 120 - 1);
    expect(cover().style.pointerEvents).toBe('');
    vi.advanceTimersByTime(1);
    expect(cover().style.pointerEvents).toBe('none');
    expect(cover().hasAttribute('data-c2f-livre')).toBe(true);
    vi.advanceTimersByTime(8000 - 1500 - 1);
    expect(cover()).not.toBeNull();
    vi.advanceTimersByTime(1);
    expect(cover()).toBeNull();
    expect(doc.querySelectorAll('.c2f-distributed-navegando')).toHaveLength(0);
  });

  it('P1-2: exibida já depois de 1,5 s (atraso) nasce não bloqueante', () => {
    const { notify, cover } = shellPage();
    notify(start());
    vi.advanceTimersByTime(1600);
    expect(cover().style.pointerEvents).toBe('none');
  });

  it('zero giro duplo: com o loading BL-058 do pai desenhando giro, a cobertura não desenha outro', () => {
    const { notify, begin, cover, spinners } = shellPage();
    notify({ type: 'c2f:distributed:loading', active: true, full: false, own: false });
    begin();
    expect(cover()).not.toBeNull();
    expect(spinners()).toHaveLength(1);
    expect(spinners()[0].closest('.c2f-distributed-navegando')).toBeNull();
    notify({ type: 'c2f:distributed:loading', active: false, full: false, own: false });
    expect(spinners()).toHaveLength(1);
    expect(spinners()[0].closest('.c2f-distributed-navegando')).not.toBeNull();
  });

  it('P2-1: o loader BL-058 (tela inteira) sai quando o iframe deixa de informá-lo; a camada assume', () => {
    const { notify, begin, doc, cover } = shellPage();
    notify({ type: 'c2f:distributed:loading', active: true, full: false, own: true });
    expect(doc.querySelector('.c2f-distributed-loading')).not.toBeNull();
    notify({ type: 'c2f:distributed:loading', active: false, full: false, own: false });
    begin();
    expect(doc.querySelector('.c2f-distributed-loading')).toBeNull();
    expect(cover()).not.toBeNull();
  });

  it('zero giro duplo: loading de página do controles.js no pai também suprime o giro da cobertura', () => {
    const { doc, begin, cover, spinners } = shellPage();
    doc.body.insertAdjacentHTML('beforeend', '<div class="c2fc-carregando c2fc-pagina"><div class="c2fc-giro"></div></div>');
    begin();
    expect(cover()).not.toBeNull();
    expect(spinners()).toHaveLength(1);
  });

  it('encerrada por interação (active:false), o `left` da saída real reabre a camada e o load a fecha', () => {
    const { notify, begin, cover, panel, win } = shellPage();
    begin();
    vi.advanceTimersByTime(1500);
    notify({ type: navType, active: false, doc: 'docum1' });
    expect(cover()).toBeNull();
    begin('docum1', { left: true });
    expect(cover()).not.toBeNull();
    expect(panel.getAttribute('aria-busy')).toBe('true');
    panel.dispatchEvent(new win.Event('load'));
    expect(cover()).toBeNull();
  });

  it('um segundo aviso não cria segunda camada', () => {
    const { doc, begin } = shellPage();
    begin();
    begin();
    expect(doc.querySelectorAll('.c2f-distributed-navegando')).toHaveLength(1);
  });

  it('aviso atrasado de um documento já substituído (depois do ready) é descartado', () => {
    const { notify, begin, cover } = shellPage();
    notify({ type: 'c2f:distributed:navigate', slug: 'scheduling', path: 'scheduling/', query: '', mode: 'replace', doc: 'velho1' });
    notify({ type: 'c2f:distributed:ready' });
    begin('velho1', { left: true });
    expect(cover()).toBeNull();
    begin('novo22');
    expect(cover()).not.toBeNull();
  });

  it('mensagem de outra origem, `active` inválido ou `doc` malformado é ignorada', () => {
    const { notify, cover } = shellPage();
    notify(start(), 'https://evil.example');
    notify({ type: navType, active: 'sim' });
    notify({ type: navType, active: true, doc: 'X/../y' });
    notify({ type: navType, active: true, doc: 42 });
    vi.advanceTimersByTime(500);
    expect(cover()).toBeNull();
  });

  it('clique na cobertura (ainda bloqueante) não vaza; menu e topbar ficam fora do retângulo', () => {
    const { doc, begin, cover } = shellPage();
    begin();
    const ev = new doc.defaultView.MouseEvent('click', { bubbles: true, cancelable: true });
    cover().dispatchEvent(ev);
    expect(ev.defaultPrevented).toBe(true);
    expect(parseFloat(cover().style.left)).toBeGreaterThanOrEqual(260);
    expect(parseFloat(cover().style.top)).toBeGreaterThanOrEqual(94);
  });
});

describe('REQ-369 (BL-093) — controles.css', () => {
  it('bloco da Frente 4 no fim, depois da Frente 1, com fundo translúcido e movimento reduzido', () => {
    const f1 = css.indexOf('/* fim REQ-369 Frente 1 */');
    const f4 = css.indexOf('/* REQ-369 Frente 4 (BL-093)');
    const f4End = css.indexOf('/* fim REQ-369 Frente 4 */');
    expect(f1).toBeGreaterThan(0);
    expect(f4).toBeGreaterThan(f1);
    expect(f4End).toBeGreaterThan(f4);
    const block = css.slice(f4, f4End);
    expect(block).toMatch(/\.c2f-distributed-navegando\s*\{[^}]*align-items:\s*center[^}]*justify-content:\s*center/);
    expect(block).toMatch(/background:\s*rgb\(255 255 255 \/ \d+%\)/);
    expect(block).toMatch(/\.c2f-distributed-navegando\[data-c2f-livre\]\s*\{[^}]*pointer-events:\s*none/);
    // Movimento reduzido: o fade usa o token que a camada de movimento zera (sem @media próprio, que deslocaria
    // o "último bloco reduce" lido pelas suítes REQ-361).
    expect(block).toMatch(/animation:[^;]*var\(--c2fc-dur-rapida/);
    expect(block).not.toMatch(/@media/);
    expect(css).toMatch(/@media \(prefers-reduced-motion: reduce\) \{\s*:root \{ --c2fc-dur-rapida: 0\.01ms/);
  });
});
