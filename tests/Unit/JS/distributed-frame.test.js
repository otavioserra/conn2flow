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
    window: { parent: { postMessage } },
    document: { currentScript: { dataset: { distributedParent: 'https://client.example:9443/base' } }, addEventListener }
  });
  expect(addEventListener).toHaveBeenCalledWith('pointerdown', expect.any(Function), { capture: true, passive: true });
  addEventListener.mock.calls[0][1]();
  expect(postMessage).toHaveBeenCalledWith(signal, 'https://client.example:9443');
});
