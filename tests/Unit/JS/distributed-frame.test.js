import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import { afterEach, expect, it, vi } from 'vitest';

const topbar = readFileSync('gestor/assets/global/admin-topbar.js', 'utf8');
const sender = readFileSync('gestor/assets/global/distributed-frame.js', 'utf8');
const markup = readFileSync('gestor/resources/pt-br/components/admin-topbar-tailwind/admin-topbar-tailwind.html', 'utf8');
const central = 'https://central.example:8443';
const signal = { type: 'c2f:distributed:pointerdown' };

function mountTopbar() {
  document.body.innerHTML = markup + `<iframe data-c2f-md-central="${central}/base/"></iframe><iframe></iframe>`;
  document.querySelector('[data-admin-topbar]').dataset.topbarState = JSON.stringify({ favoritos: [], catalogo: [] });
  vm.runInThisContext(topbar);
  document.dispatchEvent(new Event('DOMContentLoaded'));
  const toggle = document.querySelector('[data-topbar-toggle="topbar-profile"]');
  toggle.click();
  expect(toggle.getAttribute('aria-expanded')).toBe('true');
  return { toggle, frame: document.querySelector('iframe') };
}

afterEach(() => vi.restoreAllMocks());

it('fecha o perfil pelo sinal da janela distribuída na origem configurada', () => {
  const { toggle, frame } = mountTopbar();
  function notify(origin, source, data = signal) {
    const event = new Event('message');
    Object.assign(event, { origin, source, data });
    window.dispatchEvent(event);
  }
  notify('https://other.example', frame.contentWindow);
  notify(central, document.querySelectorAll('iframe')[1].contentWindow);
  notify(central, frame.contentWindow, { type: 'other' });
  expect(toggle.getAttribute('aria-expanded')).toBe('true');
  notify(central, frame.contentWindow);
  expect(toggle.getAttribute('aria-expanded')).toBe('false');
  expect(document.getElementById('topbar-profile').hidden).toBe(true);
});

it('fecha pelo blur apenas quando o iframe distribuído recebe foco', () => {
  vi.useFakeTimers();
  const { toggle, frame } = mountTopbar();
  window.dispatchEvent(new Event('blur'));
  vi.runAllTimers();
  expect(toggle.getAttribute('aria-expanded')).toBe('true');
  vi.spyOn(document, 'activeElement', 'get').mockReturnValue(frame);
  window.dispatchEvent(new Event('blur'));
  vi.runAllTimers();
  expect(toggle.getAttribute('aria-expanded')).toBe('false');
});

it('publica somente o tipo do evento, com destino exato e captura passiva', () => {
  const postMessage = vi.fn();
  const addEventListener = vi.fn();
  vm.runInNewContext(sender, {
    URL,
    window: { parent: { postMessage }, addEventListener: vi.fn() },
    document: { currentScript: { dataset: { distributedParent: 'https://client.example:9443/base' } }, addEventListener }
  });
  expect(addEventListener).toHaveBeenCalledWith('pointerdown', expect.any(Function), { capture: true, passive: true });
  addEventListener.mock.calls[0][1]();
  expect(postMessage).toHaveBeenCalledWith(signal, 'https://client.example:9443');
});

it('encaminha apenas o seletor e entrega a seleção do pai no pedido atual', () => {
  const parent = { postMessage: vi.fn() };
  const receive = vi.fn();
  const events = {};
  const child = {
    parent, location: new URL(central + '/_distributed/run/context/products/adicionar/'),
    addEventListener(type, listener) { events[type] = listener; }
  };
  const client = 'https://client.example:9443';
  vm.runInNewContext(sender, {
    URL, window: child,
    document: { currentScript: { dataset: { distributedParent: client + '/base/' } }, addEventListener: vi.fn() }
  });
  const modal = { head: 'Files', cancel: 'Cancel' };
  expect(child.c2fDistributedFilePicker({ ...modal, url: '/templates/' }, receive)).toBe(false);
  expect(child.c2fDistributedFilePicker({ ...modal, url: '/admin-arquivos/?paginaIframe=sim' }, receive)).toBe(true);
  const request = parent.postMessage.mock.calls[0][0];
  expect(parent.postMessage).toHaveBeenCalledWith({
    type: 'c2f:distributed-file-picker-open', id: request.id, title: 'Files', cancel: 'Cancel', urlQuery: '?paginaIframe=sim'
  }, client);
  const data = { caminho: 'photos/example.png', imgSrc: client + '/base/photos/example.png', tipo: 'image/png' };
  const result = { type: 'c2f:distributed-file-picker-selected', id: request.id, data };
  events.message({ origin: central, source: parent, data: result });
  events.message({ origin: client, source: {}, data: result });
  events.message({ origin: client, source: parent, data: { ...result, id: request.id + 1 } });
  expect(receive).not.toHaveBeenCalled();
  events.message({ origin: client, source: parent, data: result });
  events.message({ origin: client, source: parent, data: result });
  expect(receive).toHaveBeenCalledExactlyOnceWith(data);
});

it('abre os arquivos do cliente e devolve somente a seleção do iframe local ativo', () => {
  const client = 'https://client.example:9443';
  const events = {};
  document.body.innerHTML = `<iframe data-c2f-md-central="${central}/base/"></iframe><iframe></iframe>`;
  const [panel, otherFrame] = document.querySelectorAll('iframe');
  const postMessage = vi.spyOn(panel.contentWindow, 'postMessage').mockImplementation(() => {});
  const clientWindow = {
    location: new URL(client + '/base/products/adicionar/'),
    addEventListener(type, listener) { events[type] = listener; }
  };
  clientWindow.parent = clientWindow;
  const clientDocument = Object.create(document, {
    currentScript: { value: { dataset: { distributedPicker: client + '/base/admin-arquivos/' } } },
    createElement: { value: document.createElement.bind(document) },
    querySelector: { value: document.querySelector.bind(document) }
  });
  vm.runInNewContext(sender, { URL, URLSearchParams, window: clientWindow, document: clientDocument });
  const request = {
    type: 'c2f:distributed-file-picker-open', id: 1, title: '<Files>', cancel: 'Cancel',
    urlQuery: '?paginaIframe=sim&url=https://other.example&opcao=delete'
  };
  events.message({ origin: client, source: panel.contentWindow, data: request });
  events.message({ origin: central, source: otherFrame.contentWindow, data: request });
  expect(document.querySelector('dialog')).toBeNull();
  events.message({ origin: central, source: panel.contentWindow, data: request });
  const dialog = document.querySelector('dialog');
  expect(dialog.open).toBe(true);
  expect(dialog.querySelector('h2').textContent).toBe('<Files>');
  const picker = dialog.querySelector('iframe');
  expect(picker.src).toBe(client + '/base/admin-arquivos/?paginaIframe=sim');
  const file = { id: 'photos/a%20b.png', caminho: 'photos/a%20b.png', imgSrc: 'photos/mini/a%20b.png', tipo: 'image/png' };
  const payload = (data) => JSON.stringify({ moduloId: 'admin-arquivos', data: JSON.stringify(data) });
  events.message({ origin: central, source: picker.contentWindow, data: payload(file) });
  events.message({ origin: client, source: otherFrame.contentWindow, data: payload(file) });
  events.message({ origin: client, source: picker.contentWindow, data: payload({ ...file, caminho: '//other.example/x.png' }) });
  expect(postMessage).not.toHaveBeenCalled();
  events.message({ origin: client, source: picker.contentWindow, data: payload(file) });
  expect(document.querySelector('dialog')).toBeNull();
  expect(postMessage).toHaveBeenCalledExactlyOnceWith({
    type: 'c2f:distributed-file-picker-selected', id: 1,
    data: { ...file, url: client + '/base/photos/a%20b.png', imgSrc: client + '/base/photos/mini/a%20b.png' }
  }, central);
});
