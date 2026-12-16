import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import { Window } from 'happy-dom';
import { afterEach, describe, expect, it, vi } from 'vitest';

/**
 * REQ-362 (BATCH-372, Frente 1.1) — iframe distribuído.
 * - CA-1: a Editbar (dashboard.toolbar.js) soma a própria altura ao `top` de todo elemento fixed da página que
 *   não tenha `[data-c2f-viewport-positioned]`; a sombra do pai descia 30 px e o furo também (faixa escura
 *   no topo do iframe, medida no Chromium). Sombra, cobertura de carregamento e seletor ficam fora do deslocamento.
 * - CA-2: o iframe cresce até a altura do conteúdo (relatório `height`), o pai faz a única rolagem e devolve a
 *   parte visível (`viewport`), onde ficam overlays, diálogos e avisos; foco, âncora e scrollIntoView rolam o pai.
 * - CA-3: link para OUTRO módulo do mesmo site (Agendamentos → Agendas) abre o módulo no pai, não no iframe
 *   (o contexto do iframe serve só ao próprio módulo: 403 e tela branca, medido no Lab).
 * happy-dom não faz layout: medidas, ResizeObserver e requestAnimationFrame são dublês.
 */
// C2F_FRAME_JS: prova de regressão contra outra versão do arquivo (ex.: `git show HEAD:...`).
const script = readFileSync(process.env.C2F_FRAME_JS || 'gestor/assets/global/distributed-frame.js', 'utf8');
const central = 'https://central.example:8443';
const client = 'https://client.example:9443';
const ctx = 'c'.repeat(64);
const run = `${central}/base/_distributed/run/${ctx}/`;
const shellBase = `${client}/en/distribuido/`;
const windows = [];

afterEach(() => {
  vi.useRealTimers();
  while (windows.length) windows.pop().happyDOM.abort();
});

function load(win, dataset) {
  Object.defineProperty(win.document, 'currentScript', { value: { dataset }, configurable: true });
  vm.runInNewContext(script, { window: win, document: win.document, URL, URLSearchParams, WeakMap, Date });
}

function message(win, origin, source, data) {
  const ev = new win.Event('message');
  Object.assign(ev, { origin, source, data });
  win.dispatchEvent(ev);
}

const tick = () => new Promise((resolve) => setTimeout(resolve, 0));

function rect(top, bottom, left = 0, right = 1000) {
  return { top, bottom, left, right, width: right - left, height: bottom - top, x: left, y: top };
}

/** Documento do Central no iframe com layout simulado: altura natural do conteúdo e do iframe. */
function frame(body = '', { route = 'scheduling/' } = {}) {
  const win = new Window({ url: run + route, width: 1000, height: 700 });
  windows.push(win);
  const parent = { postMessage: vi.fn() };
  Object.defineProperty(win, 'parent', { value: parent, configurable: true });
  win.document.body.innerHTML = body;
  const layout = { natural: 1800, inner: 700, overflow: 0, follow: false };
  const root = win.document.documentElement;
  // Sob a folha de medida (probe ativa) a raiz tem a altura do conteúdo; fora dela, nunca menos que o iframe.
  root.getBoundingClientRect = () => rect(0, layout.follow ? layout.inner + 300 : layout.natural);
  Object.defineProperty(root, 'scrollHeight', { configurable: true, get: () => Math.max(layout.inner, layout.follow ? layout.inner + 300 : layout.natural, layout.overflow) });
  Object.defineProperty(win, 'innerHeight', { configurable: true, get: () => layout.inner });
  const observers = [];
  win.ResizeObserver = class {
    constructor(cb) { this.cb = cb; this.targets = []; observers.push(this); }
    observe(t) { this.targets.push(t); this.off = false; }
    unobserve() {}
    disconnect() { this.targets = []; this.off = true; }
  };
  win.requestAnimationFrame = (fn) => setTimeout(fn, 0);
  load(win, { distributedParent: client + '/' });
  // Pai novo: responde ao pedido de capacidades; `shellOld` é o pai antigo, que nunca responde.
  const shellOld = (slug = 'scheduling') => message(win, client, parent, { type: 'c2f:distributed:shell', base: shellBase, slug });
  const shell = (slug = 'scheduling', features = ['module', 'fit']) => {
    shellOld(slug);
    message(win, client, parent, { type: 'c2f:distributed:features', features });
  };
  const viewport = (top, height) => message(win, client, parent, { type: 'c2f:distributed:viewport', top, height });
  const sent = (type) => parent.postMessage.mock.calls.filter(([data]) => data.type === type).map(([data, origin]) => {
    expect(origin).toBe(client);
    return data;
  });
  /** O pai aplicou a altura: o iframe passa a ter essa altura (ResizeObserver avisa). */
  const resize = async (h) => {
    layout.inner = h;
    win.dispatchEvent(new win.Event('resize'));
    observers.forEach((o) => !o.off && o.cb([]));
    await tick();
    await tick();
  };
  return { win, doc: win.document, root, parent, shell, shellOld, viewport, sent, layout, resize, observers };
}

/** Página do cliente com a moldura do painel distribuído, Editbar e top bar sticky. */
function shellPage({ panelTop = 94, inner = 800 } = {}) {
  const win = new Window({ url: `${shellBase}scheduling/`, width: 1280, height: inner, settings: { disableIframePageLoading: true } });
  windows.push(win);
  win.document.body.innerHTML = '<iframe id="c2f-site-toolbar" style="position:fixed;top:0"></iframe>'
    + '<header id="topo" style="position:sticky;top:0"></header>'
    + '<aside id="menu" style="position:fixed"></aside>'
    + `<main><iframe data-c2f-md-central="${central}/base/" src="/en/_distributed/frame/scheduling/?_gestor_md=1" aria-label="Agenda"></iframe></main>`;
  const doc = win.document;
  const panel = doc.querySelector('iframe[data-c2f-md-central]');
  const post = vi.fn();
  Object.defineProperty(panel, 'contentWindow', { value: { postMessage: post, location: { replace: vi.fn() } }, configurable: true });
  const state = { scrollY: 0, height: 706 };
  Object.defineProperty(win, 'scrollY', { configurable: true, get: () => state.scrollY });
  Object.defineProperty(win, 'innerHeight', { configurable: true, get: () => inner });
  win.scrollBy = vi.fn((x, y) => { state.scrollY = Math.max(0, state.scrollY + (typeof x === 'object' ? x.top : y)); });
  const h = () => parseFloat(panel.style.height) || state.height;
  panel.getBoundingClientRect = () => rect(panelTop - state.scrollY, panelTop - state.scrollY + h(), 260, 1280);
  // Editbar 0-30 e top bar sticky 30-94; o menu lateral não cobre a coluna do iframe.
  doc.getElementById('c2f-site-toolbar').getBoundingClientRect = () => rect(0, 30, 0, 1280);
  doc.getElementById('topo').getBoundingClientRect = () => rect(30, 94, 260, 1280);
  doc.getElementById('menu').getBoundingClientRect = () => rect(0, inner, 0, 260);
  win.ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };
  win.requestAnimationFrame = (fn) => { fn(); return 1; };
  win.setTimeout = (fn, ms) => setTimeout(fn, ms);
  win.clearTimeout = (id) => clearTimeout(id);
  load(win, { distributedPicker: '/en/admin-arquivos/', distributedShell: '/en/distribuido/', distributedSlug: 'scheduling' });
  const notify = (data) => message(win, central, panel.contentWindow, data);
  const sent = (type) => post.mock.calls.filter(([data]) => data.type === type).map(([data, origin]) => {
    expect(origin).toBe(central);
    return data;
  });
  const scroll = (y) => { state.scrollY = y; win.dispatchEvent(new win.Event('scroll')); };
  return { win, doc, panel, post, notify, sent, state, scroll };
}

describe('CA-1: camadas fixas do pai fora do deslocamento da Editbar', () => {
  it('sombra, cobertura de carregamento e seletor levam data-c2f-viewport-positioned', () => {
    const { doc, notify } = shellPage();
    notify({ type: 'c2f:distributed:backdrop', active: true });
    expect(doc.querySelector('.c2f-distributed-backdrop').hasAttribute('data-c2f-viewport-positioned')).toBe(true);
    notify({ type: 'c2f:distributed:loading', active: true, full: false });
    expect(doc.querySelector('.c2f-distributed-loading').hasAttribute('data-c2f-viewport-positioned')).toBe(true);
    const proto = doc.defaultView.HTMLDialogElement.prototype;
    proto.showModal = function () { this.setAttribute('open', ''); };
    notify({ type: 'c2f:distributed-file-picker-open', id: 1, title: 'Arquivos', cancel: 'Cancelar', urlQuery: '' });
    expect(doc.querySelector('.c2f-distributed-picker').hasAttribute('data-c2f-viewport-positioned')).toBe(true);
  });
});

describe('CA-2 no iframe: altura do conteúdo, parte visível e rolagem pelo pai', () => {
  it('relata a altura natural depois do shell e, com a resposta do pai, esconde a barra e centraliza na parte visível', async () => {
    const { root, shell, viewport, sent, resize } = frame('<div id="c">conteudo</div>');
    await tick();
    expect(sent('c2f:distributed:height')).toEqual([]);
    shell();
    await tick();
    expect(sent('c2f:distributed:height')).toEqual([{ type: 'c2f:distributed:height', height: 1800 }]);
    // Antes da resposta (pai antigo) a barra de rolagem do iframe continua.
    expect(root.hasAttribute('data-c2f-fit')).toBe(false);
    await resize(1800);
    expect(sent('c2f:distributed:height')).toHaveLength(1);
    viewport(500, 706);
    expect(root.hasAttribute('data-c2f-fit')).toBe(true);
    expect(root.style.getPropertyValue('--c2f-vp-top')).toBe('500px');
    expect(root.style.getPropertyValue('--c2f-vp-h')).toBe('706px');
    expect(root.style.getPropertyValue('--c2f-vp-bottom')).toBe('594px');
    expect(root.style.getPropertyValue('--c2fc-avisos-base')).toBe('610px');
    // A folha injetada só vale com o atributo e mantém a sombra inteira (padding, não inset) nos overlays.
    const css = [...root.querySelectorAll('style')].map((s) => s.textContent).join('\n');
    // Só sombras centralizadas; `data-c2f-fit-livre` recusa (overlays de tela cheia).
    expect(css).toContain('html[data-c2f-fit] :is(.c2fc-overlay,[data-c2f-modal].items-center,.c2fc-carregando.c2fc-pagina):not([data-c2f-fit-livre])');
    expect(css).toContain('padding-top:calc(var(--c2f-vp-top,0px) + 16px)!important');
    expect(css).toContain('dialog:modal:not([data-c2f-drawer]){inset-block:var(--c2f-vp-top,0px) var(--c2f-vp-bottom,0px)!important');
    // O iframe mudou de altura depois da mensagem: o vão de baixo acompanha.
    await resize(2000);
    expect(root.style.getPropertyValue('--c2f-vp-bottom')).toBe('794px');
    viewport(-5, 10);
    viewport('x', 10);
    expect(root.style.getPropertyValue('--c2f-vp-top')).toBe('500px');
  });

  it('encolhe quando o conteúdo diminui e um transbordo (dropdown absoluto) segura um piso até a próxima mudança do DOM', async () => {
    const { doc, shell, sent, layout, resize } = frame('<div id="c"></div>');
    shell();
    await tick();
    await resize(1800);
    layout.natural = 900;
    doc.getElementById('c').className = 'menor';
    await tick();
    await tick();
    expect(sent('c2f:distributed:height').map((m) => m.height)).toEqual([1800, 900]);
    await resize(900);
    layout.overflow = 1300;
    doc.getElementById('c').className = 'aberto';
    await tick();
    await tick();
    expect(sent('c2f:distributed:height').map((m) => m.height)).toEqual([1800, 900, 1300]);
    // Já com 1300, o piso evita voltar a 900 enquanto nada muda (sem laço).
    await resize(1300);
    await resize(1300);
    expect(sent('c2f:distributed:height').map((m) => m.height)).toEqual([1800, 900, 1300]);
  });

  it('documento que cresce com o próprio iframe (caixas 100vh) para o ajuste e devolve a rolagem interna', async () => {
    const { root, shell, viewport, sent, layout, resize } = frame();
    layout.follow = true;
    shell();
    await tick();
    viewport(0, 700);
    for (let i = 0; i < 6; i++) {
      const last = sent('c2f:distributed:height').slice(-1)[0];
      if (!last || !last.height) break;
      await resize(last.height);
    }
    const heights = sent('c2f:distributed:height').map((m) => m.height);
    expect(heights.slice(-1)[0]).toBe(0);
    expect(heights.length).toBeLessThanOrEqual(4);
    expect(root.hasAttribute('data-c2f-fit')).toBe(false);
    expect(root.style.getPropertyValue('--c2f-vp-top')).toBe('');
  });

  it('foco por teclado/script, âncora e scrollIntoView pedem ao pai que role até a caixa', async () => {
    const { win, doc, shell, viewport, sent } = frame('<input id="campo"><p id="alvo">x</p>');
    const campo = doc.getElementById('campo');
    const alvo = doc.getElementById('alvo');
    campo.getBoundingClientRect = () => rect(1500, 1530);
    alvo.getBoundingClientRect = () => rect(1200, 1220);
    shell();
    await tick();
    campo.focus();
    expect(sent('c2f:distributed:reveal')).toEqual([]);
    viewport(0, 700);
    campo.blur();
    campo.focus();
    expect(sent('c2f:distributed:reveal')).toEqual([{ type: 'c2f:distributed:reveal', top: 1500, bottom: 1530, align: 'nearest' }]);
    // Foco logo depois de um clique (ponteiro) não rola: o elemento está sob o ponteiro.
    campo.blur();
    doc.dispatchEvent(new win.Event('pointerdown'));
    campo.focus();
    expect(sent('c2f:distributed:reveal')).toHaveLength(1);
    alvo.scrollIntoView({ block: 'center' });
    alvo.scrollIntoView();
    expect(sent('c2f:distributed:reveal').slice(1).map((m) => m.align)).toEqual(['center', 'start']);
    win.location.hash = '#alvo';
    win.dispatchEvent(new win.Event('hashchange'));
    expect(sent('c2f:distributed:reveal').slice(-1)[0]).toEqual({ type: 'c2f:distributed:reveal', top: 1200, bottom: 1220, align: 'start' });
  });
});

describe('REQ-362 revisão: compatibilidade, piso, transições, retomada e origem', () => {
  it('I-1: com pai antigo (shell sem resposta de capacidades) o link de outro módulo navega normalmente e não há ajuste de altura', async () => {
    const { win, doc, shellOld, sent } = frame(`<a id="agendas" href="/base/_distributed/run/${ctx}/scheduling-calendars/">Agendas</a>`);
    shellOld();
    await tick();
    expect(sent('c2f:distributed:features')).toEqual([{ type: 'c2f:distributed:features' }]);
    const ev = new win.MouseEvent('click', { bubbles: true, cancelable: true, button: 0 });
    doc.getElementById('agendas').dispatchEvent(ev);
    expect(ev.defaultPrevented).toBe(false);
    expect(sent('c2f:distributed:module')).toEqual([]);
    expect(sent('c2f:distributed:height')).toEqual([]);
    expect(doc.documentElement.querySelectorAll('style').length).toBe(0);
  });

  it('I-1: o pai responde ao pedido com as capacidades que fala', () => {
    const { notify, sent } = shellPage();
    notify({ type: 'c2f:distributed:features' });
    expect(sent('c2f:distributed:features')).toEqual([{ type: 'c2f:distributed:features', features: ['module', 'fit', 'navloading'] }]);
  });

  it('I-2a: mudanças do DOM com o dropdown ainda aberto mantêm o piso (sem salto); fechado, encolhe uma vez', async () => {
    const { doc, shell, sent, layout, resize } = frame('<div id="c"><ul id="menu"></ul></div>');
    layout.natural = 900;
    shell();
    await tick();
    await resize(900);
    const menu = doc.getElementById('menu');
    menu.getBoundingClientRect = () => rect(850, 1300);
    layout.overflow = 1300;
    menu.className = 'aberto';
    await tick();
    await tick();
    await resize(1300);
    expect(sent('c2f:distributed:height').map((m) => m.height)).toEqual([900, 1300]);
    for (let i = 0; i < 5; i++) {
      menu.className = 'aberto hover-' + i;
      await tick();
      await tick();
    }
    expect(sent('c2f:distributed:height').map((m) => m.height)).toEqual([900, 1300]);
    menu.getBoundingClientRect = () => rect(0, 0, 0, 0);
    layout.overflow = 0;
    menu.className = '';
    await tick();
    await tick();
    expect(sent('c2f:distributed:height').map((m) => m.height)).toEqual([900, 1300, 900]);
  });

  it('I-2b: transição longa (acordeão, 40 quadros crescendo) não desliga o ajuste; vaivém contínuo desliga e retoma uma vez no load', async () => {
    const { win, root, shell, viewport, sent, layout, resize } = frame('<div id="c"></div>');
    layout.natural = 600;
    shell();
    await tick();
    await resize(700);
    viewport(0, 700);
    for (let i = 1; i <= 40; i++) {
      layout.natural = 600 + i * 10;
      await resize(Math.max(700, layout.natural));
    }
    expect(sent('c2f:distributed:height').slice(-1)[0].height).toBe(1000);
    expect(sent('c2f:distributed:height').some((m) => m.height === 0)).toBe(false);
    expect(root.hasAttribute('data-c2f-fit')).toBe(true);
    // Vaivém: 1000 ↔ 1100 a cada quadro desliga o ajuste.
    for (let i = 0; i < 12; i++) {
      layout.natural = i % 2 ? 1000 : 1100;
      await resize(layout.natural);
    }
    expect(sent('c2f:distributed:height').slice(-1)[0].height).toBe(0);
    expect(root.hasAttribute('data-c2f-fit')).toBe(false);
    const stops = () => sent('c2f:distributed:height').filter((m) => m.height === 0).length;
    // Retomada única: o próximo load volta a relatar; um segundo desligamento é definitivo.
    win.dispatchEvent(new win.Event('load'));
    await tick();
    await tick();
    expect(sent('c2f:distributed:height').slice(-1)[0].height).toBeGreaterThan(0);
    for (let i = 0; i < 12; i++) {
      layout.natural = i % 2 ? 1000 : 1100;
      await resize(layout.natural);
    }
    expect(stops()).toBe(2);
    const count = sent('c2f:distributed:height').length;
    win.dispatchEvent(new win.Event('load'));
    await tick();
    await tick();
    expect(sent('c2f:distributed:height')).toHaveLength(count);
  });

  it('M-2: scrollIntoView dentro de modal aberto não rola o pai; com behavior smooth mede no scrollend e pede rolagem suave', async () => {
    const { win, doc, shell, viewport, sent } = frame('<div class="c2fc-overlay"><button id="b">ok</button></div><p id="alvo">x</p>');
    doc.getElementById('b').getBoundingClientRect = () => rect(300, 320);
    const alvo = doc.getElementById('alvo');
    alvo.getBoundingClientRect = () => rect(1200, 1220);
    shell();
    await tick();
    viewport(0, 700);
    doc.getElementById('b').scrollIntoView();
    expect(sent('c2f:distributed:reveal')).toEqual([]);
    alvo.scrollIntoView({ behavior: 'smooth', block: 'center' });
    expect(sent('c2f:distributed:reveal')).toEqual([]);
    doc.dispatchEvent(new win.Event('scrollend'));
    expect(sent('c2f:distributed:reveal')).toEqual([{ type: 'c2f:distributed:reveal', top: 1200, bottom: 1220, align: 'center', smooth: true }]);
  });

  it('M-2: o pai rola suave quando pedido, e instantâneo sob reduced motion', () => {
    for (const reduced of [false, true]) {
      const { win, notify } = shellPage();
      win.matchMedia = (q) => ({ matches: reduced && /reduce/.test(q), media: q, addListener() {}, removeListener() {} });
      notify({ type: 'c2f:distributed:height', height: 3000 });
      notify({ type: 'c2f:distributed:reveal', top: 1200, bottom: 1220, align: 'start', smooth: true });
      expect(win.scrollBy.mock.calls[0]).toEqual(reduced ? [0, 1200] : [{ top: 1200, behavior: 'smooth' }]);
    }
  });

  it('tipos novos recusados com origem ou fonte erradas, no iframe e no pai', async () => {
    const f = frame(`<a id="agendas" href="/base/_distributed/run/${ctx}/scheduling-calendars/">Agendas</a>`);
    f.shellOld();
    message(f.win, 'https://evil.example', f.parent, { type: 'c2f:distributed:features', features: ['module', 'fit'] });
    message(f.win, client, {}, { type: 'c2f:distributed:features', features: ['module', 'fit'] });
    await tick();
    const ev = new f.win.MouseEvent('click', { bubbles: true, cancelable: true, button: 0 });
    f.doc.getElementById('agendas').dispatchEvent(ev);
    expect(ev.defaultPrevented).toBe(false);
    expect(f.sent('c2f:distributed:height')).toEqual([]);
    f.shell();
    await tick();
    message(f.win, 'https://evil.example', f.parent, { type: 'c2f:distributed:viewport', top: 10, height: 10 });
    message(f.win, client, {}, { type: 'c2f:distributed:viewport', top: 10, height: 10 });
    expect(f.root.hasAttribute('data-c2f-fit')).toBe(false);

    const p = shellPage();
    const assign = vi.spyOn(p.win.location, 'assign').mockImplementation(() => {});
    const other = {};
    for (const [origin, source] of [['https://evil.example', p.panel.contentWindow], [central, other]]) {
      message(p.win, origin, source, { type: 'c2f:distributed:height', height: 2000 });
      message(p.win, origin, source, { type: 'c2f:distributed:reveal', top: 1200, bottom: 1220, align: 'start' });
      message(p.win, origin, source, { type: 'c2f:distributed:module', slug: 'scheduling-clients', path: 'scheduling-clients/', query: '' });
      message(p.win, origin, source, { type: 'c2f:distributed:features' });
    }
    expect(p.panel.style.height).toBe('');
    expect(p.win.scrollBy).not.toHaveBeenCalled();
    expect(assign).not.toHaveBeenCalled();
    expect(p.post).not.toHaveBeenCalled();
  });
});

describe('CA-2 no pai: altura do iframe, parte visível e rolagem única', () => {
  it('aplica a altura relatada (no mínimo até o fim da janela) e devolve a parte visível abaixo da Editbar e da top bar', () => {
    const { panel, notify, sent, scroll } = shellPage();
    notify({ type: 'c2f:distributed:height', height: 1876 });
    expect(panel.style.height).toBe('1876px');
    expect(panel.hasAttribute('data-c2f-fit')).toBe(true);
    expect(sent('c2f:distributed:viewport')).toEqual([{ type: 'c2f:distributed:viewport', top: 0, height: 706 }]);
    // Rolou 600: a parte visível começa sob a top bar sticky (94 px) e vai até o fim da janela.
    scroll(600);
    expect(sent('c2f:distributed:viewport').slice(-1)[0]).toEqual({ type: 'c2f:distributed:viewport', top: 600, height: 706 });
    scroll(600);
    expect(sent('c2f:distributed:viewport')).toHaveLength(2);
    // Conteúdo curto: o iframe ainda chega ao fim da janela (sem faixa vazia nem rolagem extra).
    notify({ type: 'c2f:distributed:height', height: 300 });
    expect(panel.style.height).toBe('706px');
    notify({ type: 'c2f:distributed:height', height: 0 });
    expect(panel.style.height).toBe('');
    expect(panel.hasAttribute('data-c2f-fit')).toBe(false);
  });

  it('com a sombra aberta e a página rolada, o furo começa sob as barras (elas também escurecem)', () => {
    const { doc, notify, scroll } = shellPage();
    notify({ type: 'c2f:distributed:height', height: 1876 });
    scroll(600);
    notify({ type: 'c2f:distributed:backdrop', active: true });
    const clip = doc.querySelector('.c2f-distributed-backdrop').style.clipPath;
    expect(clip).toContain('260px 94px');
    expect(clip).not.toContain('-506px');
  });

  it('rola a janela para a caixa pedida pelo iframe (nearest, start, center) e ignora valores inválidos', () => {
    const { win, notify, state } = shellPage();
    notify({ type: 'c2f:distributed:height', height: 3000 });
    notify({ type: 'c2f:distributed:reveal', top: 100, bottom: 120, align: 'nearest' });
    expect(win.scrollBy).not.toHaveBeenCalled();
    notify({ type: 'c2f:distributed:reveal', top: 1500, bottom: 1530, align: 'nearest' });
    // Fim da caixa no fim da janela: 94 + 1530 - 800.
    expect(state.scrollY).toBe(824);
    notify({ type: 'c2f:distributed:reveal', top: 1200, bottom: 1220, align: 'start' });
    // Início da caixa logo abaixo da top bar: 94 + 1200 - 94.
    expect(state.scrollY).toBe(1200);
    notify({ type: 'c2f:distributed:reveal', top: 2000, bottom: 2100, align: 'center' });
    expect(state.scrollY).toBe(1200 + (94 + 2050 - 1200) - (94 + 800) / 2);
    const calls = win.scrollBy.mock.calls.length;
    notify({ type: 'c2f:distributed:reveal', top: 'x', bottom: 10 });
    notify({ type: 'c2f:distributed:reveal', top: 50, bottom: 10 });
    expect(win.scrollBy.mock.calls.length).toBe(calls);
  });

  it('documento novo volta ao topo do iframe; documento sem a ponte (sem ready) devolve a altura do CSS', () => {
    const { win, panel, notify, state, scroll, sent } = shellPage();
    notify({ type: 'c2f:distributed:ready' });
    notify({ type: 'c2f:distributed:height', height: 3000 });
    scroll(1500);
    panel.dispatchEvent(new win.Event('load'));
    expect(panel.style.height).toBe('3000px');
    notify({ type: 'c2f:distributed:ready' });
    expect(state.scrollY).toBe(0);
    // A parte visível vai de novo ao documento novo, mesmo igual à última.
    const before = sent('c2f:distributed:viewport').length;
    notify({ type: 'c2f:distributed:height', height: 2000 });
    expect(sent('c2f:distributed:viewport')).toHaveLength(before + 1);
    panel.dispatchEvent(new win.Event('load'));
    panel.dispatchEvent(new win.Event('load'));
    expect(panel.style.height).toBe('');
  });

  it('sem relatório de altura (Central antigo) nada muda no iframe', () => {
    const { panel, notify } = shellPage();
    notify({ type: 'c2f:distributed:ready' });
    notify({ type: 'c2f:distributed:height', height: 'muito' });
    notify({ type: 'c2f:distributed:height', height: -1 });
    expect(panel.style.height).toBe('');
  });
});

describe('CA-3: link para outro módulo do mesmo site abre no pai', () => {
  const links = `
    <a id="agendas" href="/base/_distributed/run/${ctx}/scheduling-calendars/">Agendas</a>
    <a id="editar" href="/base/_distributed/run/${ctx}/scheduling-calendars/editar/?id=7">Editar agenda</a>
    <a id="proprio" href="/base/_distributed/run/${ctx}/scheduling/view/?id=1">Ver</a>
    <a id="excluir" href="/base/_distributed/run/${ctx}/scheduling-calendars/?opcao=excluir&amp;id=1">Excluir</a>
    <a id="nova" target="_blank" href="/base/_distributed/run/${ctx}/scheduling-clients/">Clientes</a>
    <a id="fora" href="${central}/base/admin-paginas/">Fora</a>`;

  function click(win, el, init = {}) {
    const ev = new win.MouseEvent('click', { bubbles: true, cancelable: true, button: 0, ...init });
    el.dispatchEvent(ev);
    return ev;
  }

  it('clique simples pede ao pai o módulo; o href continua o do Central (REQ-338) e ações, nova aba e modificadores seguem o navegador', async () => {
    const { win, doc, shell, sent } = frame(links);
    const before = click(win, doc.getElementById('agendas'));
    expect(before.defaultPrevented).toBe(false);
    expect(sent('c2f:distributed:module')).toEqual([]);
    shell();
    await tick();
    expect(doc.getElementById('agendas').getAttribute('href')).toBe(`/base/_distributed/run/${ctx}/scheduling-calendars/`);
    const ev = click(win, doc.getElementById('agendas'));
    expect(ev.defaultPrevented).toBe(true);
    click(win, doc.getElementById('editar'));
    expect(sent('c2f:distributed:module')).toEqual([
      { type: 'c2f:distributed:module', slug: 'scheduling-calendars', path: 'scheduling-calendars/', query: '' },
      { type: 'c2f:distributed:module', slug: 'scheduling-calendars', path: 'scheduling-calendars/editar/', query: 'id=7' }
    ]);
    for (const [id, init] of [['excluir', {}], ['nova', {}], ['fora', {}], ['agendas', { ctrlKey: true }], ['agendas', { button: 1 }]]) {
      expect(click(win, doc.getElementById(id), init).defaultPrevented, id).toBe(false);
    }
    expect(sent('c2f:distributed:module')).toHaveLength(2);
    // O próprio módulo continua navegando o iframe (REQ-338).
    click(win, doc.getElementById('proprio'));
    expect(sent('c2f:distributed:module')).toHaveLength(2);
  });

  it('o pai navega para o endereço do módulo sob a base do site e recusa slug, rota ou origem inválidos', () => {
    const { win, notify } = shellPage();
    const assign = vi.spyOn(win.location, 'assign').mockImplementation(() => {});
    notify({ type: 'c2f:distributed:module', slug: 'scheduling-calendars', path: 'scheduling-calendars/editar/', query: 'id=7' });
    expect(assign).toHaveBeenCalledExactlyOnceWith(`${shellBase}scheduling-calendars/editar/?id=7`);
    notify({ type: 'c2f:distributed:module', slug: 'scheduling', path: 'scheduling/', query: '' });
    notify({ type: 'c2f:distributed:module', slug: 'Bad Slug', path: 'Bad Slug/', query: '' });
    notify({ type: 'c2f:distributed:module', slug: 'scheduling-clients', path: 'outro/', query: '' });
    notify({ type: 'c2f:distributed:module', slug: 'scheduling-clients', path: 'scheduling-clients/../x/', query: '' });
    notify({ type: 'c2f:distributed:module', slug: 'scheduling-clients', path: 'scheduling-clients/', query: 'token=1' });
    message(win, 'https://evil.example', win.document.querySelector('iframe[data-c2f-md-central]').contentWindow, { type: 'c2f:distributed:module', slug: 'scheduling-clients', path: 'scheduling-clients/', query: '' });
    expect(assign).toHaveBeenCalledTimes(1);
  });
});

describe('CA-2: moldura sem relatório de altura também desconta a Editbar', () => {
  it('pt-br e en: a altura padrão do iframe no layout administrativo subtrai --c2f-toolbar-offset', () => {
    for (const lang of ['pt-br', 'en']) {
      const css = readFileSync(`gestor/resources/${lang}/components/modulo-distribuido-app/modulo-distribuido-app.css`, 'utf8');
      expect(css, lang).toContain('main[data-admin-main] .c2f-md-iframe { height: calc(100vh - 4rem - var(--c2f-toolbar-offset, 0px)); height: calc(100dvh - 4rem - var(--c2f-toolbar-offset, 0px)); min-height: 480px; }');
    }
  });
});
