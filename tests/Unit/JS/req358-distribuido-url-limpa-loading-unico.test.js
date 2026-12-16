import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import { Window } from 'happy-dom';
import { afterEach, describe, expect, it, vi } from 'vitest';

/**
 * REQ-358 — polimento do iframe distribuído:
 * - 1.1: sem colisão com módulo local, o endereço do pai é o limpo `/<slug>/...` (sem `/distribuido/`);
 * - 1.2: exatamente um spinner de carregamento na tela (pai e iframe nunca desenham dois).
 */
const script = readFileSync('gestor/assets/global/distributed-frame.js', 'utf8');
const central = 'https://central.example:8443';
const client = 'https://client.example:9443';
const run = `${central}/base/_distributed/run/${'c'.repeat(64)}/`;
const windows = [];

afterEach(() => {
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

function shellPage(url, shell) {
  const win = new Window({ url, width: 1200, height: 800, settings: { disableIframePageLoading: true } });
  windows.push(win);
  win.document.body.innerHTML = `<aside>menu</aside><iframe data-c2f-md-central="${central}/base/" `
    + 'src="/_distributed/frame/subscriptions-plans/?_gestor_md=1" aria-label="Planos"></iframe>';
  const panel = win.document.querySelector('iframe');
  const replaceFrame = vi.fn();
  const post = vi.fn();
  Object.defineProperty(panel, 'contentWindow', { value: { postMessage: post, location: { replace: replaceFrame } }, configurable: true });
  load(win, { distributedPicker: '/admin-arquivos/', distributedShell: shell, distributedSlug: 'subscriptions-plans' });
  const notify = (data) => message(win, central, panel.contentWindow, data);
  return { win, doc: win.document, panel, post, notify, replaceFrame };
}

function frame(body) {
  const win = new Window({ url: `${run}subscriptions-plans/editar/?id=7` });
  windows.push(win);
  const parent = { postMessage: vi.fn() };
  Object.defineProperty(win, 'parent', { value: parent, configurable: true });
  win.document.body.innerHTML = body;
  load(win, { distributedParent: `${client}/` });
  const sent = () => parent.postMessage.mock.calls.filter(([d]) => d.type === 'c2f:distributed:loading').map(([d]) => d);
  return { win, doc: win.document, sent };
}

const nav = (path, query = '', extra = {}) => ({ type: 'c2f:distributed:navigate', slug: 'subscriptions-plans', path, query, mode: 'replace', doc: 'd1', ...extra });

describe('REQ-358 (1.1) — URL limpa no navegador pai', () => {
  it('shell na raiz: a tela do iframe vira /<slug>/... sem /distribuido/', () => {
    const { win, panel, post, notify } = shellPage(`${client}/subscriptions-plans/`, '/');
    panel.dispatchEvent(new win.Event('load'));
    expect(post.mock.calls.some(([d]) => d.type === 'c2f:distributed:shell' && d.base === `${client}/`)).toBe(true);
    const replace = vi.spyOn(win.history, 'replaceState');
    notify(nav('subscriptions-plans/editar/', 'id=gestor-pro'));
    expect(replace.mock.calls[0][2]).toBe(`${client}/subscriptions-plans/editar/?id=gestor-pro`);
    expect(win.location.pathname).not.toContain('/distribuido/');
    notify({ ...nav('orders/editar/', 'id=1'), slug: 'orders' });
    expect(replace).toHaveBeenCalledTimes(1);
  });

  it('F5/nova aba na URL limpa e Voltar reabrem a tela certa', () => {
    const { win, notify, replaceFrame } = shellPage(`${client}/subscriptions-plans/editar/?id=5`, '/');
    notify(nav('subscriptions-plans/editar/', 'id=5'));
    win.history.pushState(null, '', `${client}/subscriptions-plans/?pagina=2`);
    win.dispatchEvent(new win.PopStateEvent('popstate', { state: null }));
    expect(replaceFrame).toHaveBeenCalledWith(`${client}/_distributed/frame/subscriptions-plans/?pagina=2&_gestor_md=1`);
  });

  it('alias antigo /distribuido/<slug>/ é corrigido para a URL limpa no primeiro relato', () => {
    const { win, notify } = shellPage(`${client}/distribuido/subscriptions-plans/editar/?id=3`, '/');
    const replace = vi.spyOn(win.history, 'replaceState');
    notify(nav('subscriptions-plans/editar/', 'id=3'));
    expect(replace.mock.calls[0][2]).toBe(`${client}/subscriptions-plans/editar/?id=3`);
  });

  it('colisão com módulo local: mantém /distribuido/<slug>/', () => {
    const { win, notify } = shellPage(`${client}/distribuido/subscriptions-plans/`, '/distribuido/');
    const replace = vi.spyOn(win.history, 'replaceState');
    notify(nav('subscriptions-plans/editar/', 'id=1'));
    expect(replace.mock.calls[0][2]).toBe(`${client}/distribuido/subscriptions-plans/editar/?id=1`);
  });
});

describe('REQ-358 (1.2) — exatamente um spinner', () => {
  const giros = (doc) => [...doc.querySelectorAll('.c2fc-giro')].filter((g) => g.style.display !== 'none'
    && (!g.closest('.c2fc-carregando') || g.closest('.c2fc-carregando').style.visibility !== 'hidden'));

  it('pai: com overlay próprio do iframe, o furo não desenha spinner; cobrindo o iframe, desenha um', () => {
    const { doc, notify } = shellPage(`${client}/subscriptions-plans/`, '/');
    notify({ type: 'c2f:distributed:loading', active: true, full: false, own: true });
    expect(doc.querySelectorAll('.c2f-distributed-loading')).toHaveLength(1);
    expect(giros(doc)).toHaveLength(0);
    notify({ type: 'c2f:distributed:loading', active: true, full: true, own: true });
    expect(giros(doc)).toHaveLength(1);
    notify({ type: 'c2f:distributed:loading', active: true, full: false, own: false });
    expect(giros(doc)).toHaveLength(1);
    notify({ type: 'c2f:distributed:loading', active: false, full: false, own: false });
    expect(doc.querySelector('.c2f-distributed-loading')).toBeNull();
  });

  it('iframe: ao salvar (submit clássico) oculta o próprio overlay enquanto o pai cobre tudo', async () => {
    const { win, doc, sent } = frame('<form id="salvar"></form>');
    const camada = doc.createElement('div');
    camada.className = 'c2fc-carregando c2fc-pagina';
    camada.innerHTML = '<div class="c2fc-giro"></div>';
    doc.body.appendChild(camada);
    await tick();
    expect(sent().pop()).toEqual({ type: 'c2f:distributed:loading', active: true, full: false, own: true });
    expect(giros(doc)).toHaveLength(1);
    doc.getElementById('salvar').dispatchEvent(new win.Event('submit', { bubbles: true, cancelable: true }));
    await tick();
    expect(sent().pop()).toEqual({ type: 'c2f:distributed:loading', active: true, full: true, own: true });
    expect(giros(doc)).toHaveLength(0);
  });

  it('soma pai + iframe = 1 spinner em cada fase do salvamento', async () => {
    const page = shellPage(`${client}/subscriptions-plans/editar/?id=7`, '/');
    const { win, doc, sent } = frame('<form id="salvar"></form>');
    const relay = () => { const m = sent().pop(); if (m) page.notify(m); };
    const camada = doc.createElement('div');
    camada.className = 'c2fc-carregando c2fc-pagina';
    camada.innerHTML = '<div class="c2fc-giro"></div>';
    doc.body.appendChild(camada);
    await tick();
    relay();
    expect(giros(doc).length + giros(page.doc).length).toBe(1);
    doc.getElementById('salvar').dispatchEvent(new win.Event('submit', { bubbles: true, cancelable: true }));
    await tick();
    relay();
    expect(giros(doc).length + giros(page.doc).length).toBe(1);
  });
});

describe('REQ-358 (1.4) — filtro Idioma sem seta nativa', () => {
  it('o select do filtro Idioma das listagens é controle UI 3.0 (data-c2f-select), como Registros por página', () => {
    for (const lang of ['pt-br', 'en']) {
      const html = readFileSync(`gestor/resources/${lang}/components/interface-listar-tailwind/interface-listar-tailwind.html`, 'utf8');
      expect(html).toMatch(/<select id="c2f-lista-idioma" data-lista-idioma data-c2f-select="1" class="c2fc-campo-selecao">/);
      expect(html.match(/<select\b[^>]*>/g).every((tag) => tag.includes('data-c2f-select="1"'))).toBe(true);
    }
  });
});
