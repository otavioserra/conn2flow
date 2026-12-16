import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import { Window } from 'happy-dom';
import { afterEach, expect, it, vi } from 'vitest';

// REQ-338: links do iframe no domínio do pai, backdrop coordenado e iframe sem `title`.
const script = readFileSync('gestor/assets/global/distributed-frame.js', 'utf8');
const central = 'https://central.example:8443';
const client = 'https://client.example:9443';
const ctx = 'a'.repeat(64);
const run = `${central}/base/_distributed/run/${ctx}/`;
const shellBase = `${client}/en/distribuido/`;
const windows = [];

afterEach(() => {
  while (windows.length) windows.pop().happyDOM.abort();
});

function load(win, dataset) {
  Object.defineProperty(win.document, 'currentScript', { value: { dataset }, configurable: true });
  vm.runInNewContext(script, {
    window: win, document: win.document, URL, URLSearchParams, WeakMap
  });
}

function message(win, origin, source, data) {
  const ev = new win.Event('message');
  Object.assign(ev, { origin, source, data });
  win.dispatchEvent(ev);
}

const tick = () => new Promise((resolve) => setTimeout(resolve, 0));

/** Documento do Central dentro do iframe, com um pai falso que registra as mensagens. */
function frame(route = 'products/', body = '') {
  const win = new Window({ url: run + route });
  windows.push(win);
  const parent = { postMessage: vi.fn() };
  Object.defineProperty(win, 'parent', { value: parent, configurable: true });
  win.document.body.innerHTML = body;
  load(win, { distributedParent: client + '/' });
  return { win, doc: win.document, parent, shell: (data) => message(win, client, parent, data) };
}

const links = `
  <a id="add" href="/base/_distributed/run/${ctx}/products/adicionar/">Adicionar</a>
  <a id="edit" href="/base/_distributed/run/${ctx}/products/editar/?id=snap-1&amp;_gestor_md_app=x&amp;ajax=1#dados">Editar</a>
  <a id="page" href="?pagina=2">2</a>
  <a id="delete" href="/base/_distributed/run/${ctx}/products/?opcao=excluir&amp;id=1">Excluir</a>
  <a id="status" href="/base/_distributed/run/${ctx}/products/?opcao=status&amp;id=1&amp;_csrf_token=t">Status</a>
  <a id="clone" href="/base/_distributed/run/${ctx}/products/clonar/?id=1">Clonar</a>
  <a id="csrf" href="/base/_distributed/run/${ctx}/products/editar/?_gestor-csrf=1">CSRF</a>
  <a id="download" download href="/base/_distributed/run/${ctx}/products/export/">Baixar</a>
  <a id="blank" target="_blank" href="/base/_distributed/run/${ctx}/products/ajuda/">Ajuda</a>
  <a id="hash" href="#topo">Topo</a>
  <a id="js" href="javascript:void(0)">JS</a>
  <a id="other" href="/base/_distributed/run/${ctx}/orders/">Pedidos</a>
  <a id="outside" href="https://other.example/products/">Fora</a>`;

it('anuncia o carregamento ao pai e só reescreve depois da base validada', () => {
  const { doc, parent, shell } = frame('products/', links);
  expect(parent.postMessage).toHaveBeenCalledWith({ type: 'c2f:distributed:ready' }, client);
  const add = doc.getElementById('add');
  const original = add.href;
  shell({ type: 'c2f:distributed:shell', base: 'https://evil.example/en/distribuido/', slug: 'products' });
  shell({ type: 'c2f:distributed:shell', base: shellBase, slug: 'orders' });
  shell({ type: 'c2f:distributed:shell', base: `${client}/en/distribuido`, slug: 'products' });
  expect(add.href).toBe(original);
  expect(add.dataset.c2fIframeHref).toBeUndefined();
});

it('mostra o endereço do site pai nos links de navegação e preserva ações, CSRF e destinos externos', () => {
  const { doc, win, shell } = frame('products/', links);
  const before = Object.fromEntries([...doc.querySelectorAll('a')].map((a) => [a.id, a.getAttribute('href')]));
  message(win, central, win.parent, { type: 'c2f:distributed:shell', base: shellBase, slug: 'products' });
  expect(doc.getElementById('add').getAttribute('href')).toBe(before.add);
  shell({ type: 'c2f:distributed:shell', base: shellBase, slug: 'products' });

  const add = doc.getElementById('add');
  expect(add.getAttribute('href')).toBe(`${shellBase}products/adicionar/`);
  expect(add.dataset.c2fIframeHref).toBe(`${run}products/adicionar/`);
  expect(doc.getElementById('edit').getAttribute('href')).toBe(`${shellBase}products/editar/?id=snap-1#dados`);
  expect(doc.getElementById('page').getAttribute('href')).toBe(`${shellBase}products/?pagina=2`);
  for (const id of ['delete', 'status', 'clone', 'csrf', 'download', 'blank', 'hash', 'js', 'other', 'outside']) {
    expect(doc.getElementById(id).getAttribute('href'), id).toBe(before[id]);
    expect(doc.getElementById(id).dataset.c2fIframeHref, id).toBeUndefined();
  }
});

it('reescreve links inseridos depois (DataTables/AJAX) e links cujo href mudou por script', async () => {
  const { doc, shell } = frame('products/', '<table><tbody></tbody></table>');
  shell({ type: 'c2f:distributed:shell', base: shellBase, slug: 'products' });
  doc.querySelector('tbody').innerHTML = `<tr><td><a id="row" href="editar/?id=9">Editar</a></td></tr>`;
  await tick();
  const row = doc.getElementById('row');
  expect(row.getAttribute('href')).toBe(`${shellBase}products/editar/?id=9`);
  row.setAttribute('href', `/base/_distributed/run/${ctx}/products/?opcao=excluir&id=9`);
  row.dispatchEvent(new doc.defaultView.Event('pointerover', { bubbles: true }));
  expect(row.getAttribute('href')).toBe(`/base/_distributed/run/${ctx}/products/?opcao=excluir&id=9`);
  expect(row.dataset.c2fIframeHref).toBe(`${run}products/editar/?id=9`);
  row.setAttribute('href', 'editar/?id=10');
  row.dispatchEvent(new doc.defaultView.Event('focusin', { bubbles: true }));
  expect(row.getAttribute('href')).toBe(`${shellBase}products/editar/?id=10`);
});

it('clique esquerdo simples navega no próprio iframe; meio e modificadores seguem o endereço do pai', async () => {
  const { doc, win, shell } = frame('products/', links);
  shell({ type: 'c2f:distributed:shell', base: shellBase, slug: 'products' });
  const add = doc.getElementById('add');
  const seen = [];
  doc.addEventListener('click', (ev) => { seen.push([ev.defaultPrevented, add.getAttribute('href')]); ev.preventDefault(); });
  doc.addEventListener('auxclick', (ev) => { seen.push(['aux', add.getAttribute('href')]); ev.preventDefault(); });
  const click = (init, type = 'click') => add.dispatchEvent(new win.MouseEvent(type, { bubbles: true, cancelable: true, ...init }));

  click({ button: 0 });
  expect(seen.pop()).toEqual([false, `${run}products/adicionar/`]);
  await tick();
  expect(add.getAttribute('href')).toBe(`${shellBase}products/adicionar/`);
  for (const mod of [{ ctrlKey: true }, { metaKey: true }, { shiftKey: true }, { altKey: true }]) {
    click({ button: 0, ...mod });
    expect(seen.pop(), JSON.stringify(mod)).toEqual([false, `${shellBase}products/adicionar/`]);
  }
  click({ button: 1 }, 'auxclick');
  expect(seen.pop()).toEqual(['aux', `${shellBase}products/adicionar/`]);
});

it('não reescreve nada fora do contexto do módulo (login, portal ou outro módulo)', () => {
  const { doc, shell } = frame('signin/', `<a id="forgot" href="/base/_distributed/run/${ctx}/forgot-password/">Esqueci</a>`);
  shell({ type: 'c2f:distributed:shell', base: shellBase, slug: 'products' });
  expect(doc.getElementById('forgot').getAttribute('href')).toBe(`/base/_distributed/run/${ctx}/forgot-password/`);
});

it('sinaliza o backdrop ao pai só nas transições de 0 para 1+ diálogos modais e de volta', async () => {
  const { doc, win, parent } = frame('products/', '<dialog id="a"></dialog><dialog id="b"></dialog><dialog id="c"></dialog>');
  // happy-dom não implementa `:modal`: emula a pseudo-classe para quem abriu com showModal().
  const proto = win.HTMLDialogElement.prototype;
  const { showModal, close, matches } = proto;
  proto.showModal = function () { this.modal = true; return showModal.call(this); };
  proto.close = function (...args) { this.modal = false; return close.apply(this, args); };
  proto.matches = function (selector) { return selector === ':modal' ? !!(this.open && this.modal) : matches.call(this, selector); };
  parent.postMessage.mockClear();
  const backdrop = () => parent.postMessage.mock.calls.map(([data, origin]) => [data.type, data.active, origin]);
  doc.getElementById('c').show();
  await tick();
  expect(backdrop()).toEqual([]);
  doc.getElementById('a').showModal();
  await tick();
  doc.getElementById('b').showModal();
  await tick();
  expect(backdrop()).toEqual([['c2f:distributed:backdrop', true, client]]);
  doc.getElementById('b').close();
  await tick();
  expect(backdrop()).toHaveLength(1);
  doc.getElementById('a').remove();
  await tick();
  expect(backdrop()).toEqual([['c2f:distributed:backdrop', true, client], ['c2f:distributed:backdrop', false, client]]);
});

it('trata o overlay de confirmação da UI 3.0 (.c2fc-overlay) como modal, com a cor do próprio fundo', async () => {
  const { doc, parent } = frame('products/', '<div class="c2fc-overlay c2fc-oculto" data-c2fc-ponte-modal></div>');
  parent.postMessage.mockClear();
  const sent = () => parent.postMessage.mock.calls.map(([data]) => data);
  const confirm = doc.createElement('div');
  confirm.className = 'c2fc-overlay';
  confirm.dataset.c2fcDialogo = 'confirmar';
  confirm.style.background = 'rgba(15, 23, 42, 0.6)';
  confirm.innerHTML = '<div class="c2fc-dialogo" role="dialog" aria-modal="true"></div>';
  doc.body.appendChild(confirm);
  await tick();
  // REQ-361: o contrato ganhou `phase` e `dur` (sem CSS carregado no happy-dom, dur = 0).
  expect(sent()).toEqual([{ type: 'c2f:distributed:backdrop', active: true, color: 'rgba(15, 23, 42, 0.6)', phase: 'enter', dur: 0 }]);
  confirm.remove();
  await tick();
  expect(sent()[1]).toEqual({ type: 'c2f:distributed:backdrop', active: false, phase: 'exit', dur: 0 });
  const bridge = doc.querySelector('[data-c2fc-ponte-modal]');
  bridge.classList.remove('c2fc-oculto');
  await tick();
  bridge.classList.add('c2fc-oculto');
  await tick();
  expect(sent().slice(2).map((m) => m.active)).toEqual([true, false]);
});

/** Página do cliente com a moldura do painel distribuído. */
function shellPage() {
  const win = new Window({ url: `${client}/en/distribuido/products/`, width: 1200, height: 800 });
  windows.push(win);
  win.document.body.innerHTML = `<aside>menu</aside><iframe data-c2f-md-central="${central}/base/" aria-label="Produtos"></iframe><iframe></iframe>`;
  const [panel, other] = win.document.querySelectorAll('iframe');
  const post = vi.spyOn(panel.contentWindow, 'postMessage').mockImplementation(() => {});
  load(win, {
    distributedPicker: '/en/admin-arquivos/', distributedShell: '/en/distribuido/', distributedSlug: 'products'
  });
  return { win, doc: win.document, panel, other, post };
}

it('responde ao iframe do painel com a base do idioma atual e o módulo', () => {
  const { win, panel, other, post } = shellPage();
  message(win, 'https://other.example', panel.contentWindow, { type: 'c2f:distributed:ready' });
  message(win, central, other.contentWindow, { type: 'c2f:distributed:ready' });
  expect(post).not.toHaveBeenCalled();
  message(win, central, panel.contentWindow, { type: 'c2f:distributed:ready' });
  expect(post).toHaveBeenCalledExactlyOnceWith({ type: 'c2f:distributed:shell', base: shellBase, slug: 'products' }, central);
  panel.dispatchEvent(new win.Event('load'));
  expect(post).toHaveBeenCalledTimes(2);
});

it('escurece o pai em volta do iframe e remove o overlay ao fechar ou recarregar o iframe', () => {
  const { win, doc, panel, other } = shellPage();
  const shade = () => doc.querySelector('.c2f-distributed-backdrop');
  message(win, central, other.contentWindow, { type: 'c2f:distributed:backdrop', active: true });
  message(win, client, panel.contentWindow, { type: 'c2f:distributed:backdrop', active: true });
  message(win, central, panel.contentWindow, { type: 'c2f:distributed:backdrop', active: 'yes' });
  expect(shade()).toBeNull();

  message(win, central, panel.contentWindow, { type: 'c2f:distributed:backdrop', active: true, color: 'rgba(15, 23, 43, 0.5)' });
  expect(shade().style.position).toBe('fixed');
  expect(shade().style.background).toContain('rgba(15, 23, 43, 0.5)');
  expect(shade().style.clipPath).toMatch(/^polygon\(evenodd,/);
  expect(shade().getAttribute('aria-hidden')).toBe('true');
  message(win, central, panel.contentWindow, { type: 'c2f:distributed:backdrop', active: true, color: 'url(https://evil.example/x)' });
  expect(doc.querySelectorAll('.c2f-distributed-backdrop')).toHaveLength(1);
  expect(shade().style.background).not.toContain('evil');

  message(win, central, panel.contentWindow, { type: 'c2f:distributed:backdrop', active: false });
  expect(shade()).toBeNull();
  message(win, central, panel.contentWindow, { type: 'c2f:distributed:backdrop', active: true });
  panel.dispatchEvent(new win.Event('load'));
  expect(shade()).toBeNull();
});

it('o iframe da moldura e o do seletor usam aria-label, sem title', () => {
  for (const lang of ['pt-br', 'en']) {
    const html = readFileSync(`gestor/resources/${lang}/components/modulo-distribuido-app/modulo-distribuido-app.html`, 'utf8');
    const tag = html.match(/<iframe class="c2f-md-iframe"[^>]*>/)[0];
    expect(tag).toContain('aria-label="#c2f-md-iframe-title#"');
    expect(tag).not.toMatch(/\stitle=/);
  }
  const { win, panel } = shellPage();
  message(win, central, panel.contentWindow, {
    type: 'c2f:distributed-file-picker-open', id: 1, title: 'Arquivos', cancel: 'Cancelar', urlQuery: '?paginaIframe=sim'
  });
  const picker = win.document.querySelector('dialog iframe');
  expect(picker.getAttribute('aria-label')).toBe('Arquivos');
  expect(picker.hasAttribute('title')).toBe(false);
});

it('suspende o backdrop do painel durante o seletor e restaura o modal ainda aberto ao cancelar', () => {
  const { win, doc, panel, post } = shellPage();
  const shade = () => doc.querySelector('.c2f-distributed-backdrop');
  const notify = (data) => message(win, central, panel.contentWindow, data);
  const color = 'rgba(15, 23, 42, 0.6)';
  notify({ type: 'c2f:distributed:backdrop', active: true, color });
  expect(shade()).not.toBeNull();
  notify({ type: 'c2f:distributed-file-picker-open', id: 1, title: 'Arquivos', cancel: 'Cancelar', urlQuery: '?multiplo=sim' });
  const picker = doc.querySelector('.c2f-distributed-picker');
  expect(picker.querySelector('iframe').src).toBe(`${client}/en/admin-arquivos/?paginaIframe=sim&multiplo=sim`);
  expect(shade()).toBeNull();
  notify({ type: 'c2f:distributed:backdrop', active: true, color });
  expect(shade()).toBeNull();
  picker.querySelector('button').click();
  expect(shade().style.background).toBe(color);
  expect(post).toHaveBeenLastCalledWith({ type: 'c2f:distributed-file-picker-closed', id: 1, data: undefined }, central);
});

it.each(['modal fecha', 'painel navega'])('descarta o backdrop pendente enquanto o seletor está aberto quando %s', (evento) => {
  const { win, doc, panel } = shellPage();
  const notify = (data) => message(win, central, panel.contentWindow, data);
  notify({ type: 'c2f:distributed-file-picker-open', id: 1, title: 'Arquivos', cancel: 'Cancelar', urlQuery: '' });
  notify({ type: 'c2f:distributed:backdrop', active: true });
  if (evento === 'modal fecha') notify({ type: 'c2f:distributed:backdrop', active: false });
  else panel.dispatchEvent(new win.Event('load'));
  doc.querySelector('.c2f-distributed-picker button').click();
  expect(doc.querySelector('.c2f-distributed-backdrop')).toBeNull();
});

it('fecha com Escape dentro do iframe do seletor e dá prioridade aos modais internos', () => {
  const { win, doc, panel, post } = shellPage();
  message(win, central, panel.contentWindow, {
    type: 'c2f:distributed-file-picker-open', id: 1, title: 'Arquivos', cancel: 'Cancelar', urlQuery: ''
  });
  const picker = doc.querySelector('.c2f-distributed-picker');
  const frame = picker.querySelector('iframe');
  const inner = doc.implementation.createHTMLDocument('Arquivos');
  Object.defineProperty(frame, 'contentDocument', { value: inner });
  frame.dispatchEvent(new win.Event('load'));
  const press = () => inner.dispatchEvent(new win.KeyboardEvent('keydown', { key: 'Escape', cancelable: true }));
  inner.body.innerHTML = '<div class="c2fc-overlay" role="dialog" aria-modal="true"></div>';
  press();
  expect(picker.open).toBe(true);
  inner.querySelector('.c2fc-overlay').classList.add('c2fc-oculto');
  press();
  expect(doc.querySelector('.c2f-distributed-picker')).toBeNull();
  expect(post).toHaveBeenLastCalledWith({ type: 'c2f:distributed-file-picker-closed', id: 1, data: undefined }, central);
});
