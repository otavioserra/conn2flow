import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import { afterEach, describe, expect, it, vi } from 'vitest';

/**
 * REQ-352 (BATCH-362) — Ctrl+K / ⌘K com o foco no iframe de um módulo distribuído abre a paleta da topbar.
 * Quadro (distributed-frame.js): manda SÓ `{ type: 'c2f:distributed:palette' }` à origem exata do pai.
 * Pai (admin-topbar.js): aceita só se `event.source` for a janela de um iframe `[data-c2f-md-central]` da
 * página e `event.origin` for a origem do Central configurada nele (mesma validação do `pointerdown`).
 */

const ler = (arquivo) => readFileSync(arquivo, 'utf8').replace(/\r\n/g, '\n');
const topbar = ler('gestor/assets/global/admin-topbar.js');
const sender = ler('gestor/assets/global/distributed-frame.js');
const markup = ler('gestor/resources/pt-br/components/admin-topbar-tailwind/admin-topbar-tailwind.html');
const central = 'https://central.example:8443';
const cliente = 'https://client.example:9443';
const SINAL = { type: 'c2f:distributed:palette' };

afterEach(() => vi.restoreAllMocks());

describe('REQ-352: paleta pelo iframe distribuído — pai (admin-topbar.js)', () => {
  // Uma montagem só: cada carga do script deixa ouvintes em `window`.
  it('abre só com a mensagem certa, da janela do iframe distribuído e da origem do Central', () => {
    window.gestor = window.gestor || {};
    document.body.innerHTML = markup + `<main data-admin-main><iframe data-c2f-md-central="${central}/base/"></iframe>`
      + '<iframe id="outro"></iframe><iframe id="sem-origem" data-c2f-md-central="nada"></iframe></main>';
    const origem = window.location.origin;
    document.querySelector('[data-admin-topbar]').dataset.topbarState = JSON.stringify({
      favoritos: [], catalogo: [], paleta: [{ id: 'p:1', tipo: 'modulo', nome: 'Páginas', url: origem + '/admin-paginas/' }],
    });
    const paleta = document.getElementById('topbar-paleta');
    paleta.showModal = vi.fn(() => paleta.setAttribute('open', ''));
    paleta.close = vi.fn(() => { paleta.removeAttribute('open'); paleta.dispatchEvent(new Event('close')); });
    vm.runInThisContext(topbar);
    document.dispatchEvent(new Event('DOMContentLoaded'));

    const [distribuido, outro, semOrigem] = document.querySelectorAll('iframe');
    const avisar = (origin, source, data = SINAL) => {
      const evento = new Event('message');
      Object.assign(evento, { origin, source, data });
      window.dispatchEvent(evento);
    };

    avisar('https://outra.example', distribuido.contentWindow);   // origem errada
    avisar(central, outro.contentWindow);                          // iframe que não é distribuído
    avisar(central, semOrigem.contentWindow);                      // iframe distribuído sem origem válida
    avisar(origem, semOrigem.contentWindow);
    avisar(central, window);                                       // a própria página
    avisar(central, distribuido.contentWindow, { type: 'c2f:distributed:pointerdown' });
    avisar(central, distribuido.contentWindow, null);
    avisar(central, distribuido.contentWindow, 'c2f:distributed:palette');
    expect(paleta.showModal).not.toHaveBeenCalled();
    expect(paleta.open).toBe(false);

    const antes = window.location.href;
    avisar(central, distribuido.contentWindow, { ...SINAL, url: 'https://malicioso.example/', comando: 'sair' });
    expect(paleta.showModal).toHaveBeenCalledTimes(1);
    expect(paleta.open).toBe(true);
    // Nada além de abrir: nenhum dado da mensagem é usado (sem navegação, busca vazia).
    expect(window.location.href).toBe(antes);
    expect(paleta.querySelector('[data-topbar-paleta-busca]').value).toBe('');
    // Repetida com a paleta aberta, não fecha nem reabre.
    avisar(central, distribuido.contentWindow);
    expect(paleta.showModal).toHaveBeenCalledTimes(1);
    expect(paleta.open).toBe(true);
    document.body.innerHTML = '';
  });
});

describe('REQ-352: paleta pelo iframe distribuído — quadro (distributed-frame.js)', () => {
  function carregarQuadro() {
    const postMessage = vi.fn();
    const addEventListener = vi.fn();
    vm.runInNewContext(sender, {
      URL,
      window: { parent: { postMessage }, addEventListener: vi.fn() },
      document: { currentScript: { dataset: { distributedParent: cliente + '/base' } }, addEventListener },
    });
    const chamada = addEventListener.mock.calls.find(([tipo]) => tipo === 'keydown');
    expect(chamada).toBeTruthy();
    return { postMessage, teclado: chamada[1] };
  }
  const evento = (extra = {}) => ({
    key: 'k', ctrlKey: false, metaKey: false, altKey: false, shiftKey: false, defaultPrevented: false,
    target: { isContentEditable: false, closest: () => null }, preventDefault: vi.fn(), ...extra,
  });

  it('Ctrl+K e ⌘K: preventDefault e só o tipo, para a origem exata do pai', () => {
    const { postMessage, teclado } = carregarQuadro();
    const ctrl = evento({ ctrlKey: true });
    teclado(ctrl);
    expect(ctrl.preventDefault).toHaveBeenCalledTimes(1);
    const cmd = evento({ metaKey: true, key: 'K' });
    teclado(cmd);
    expect(cmd.preventDefault).toHaveBeenCalledTimes(1);
    expect(postMessage).toHaveBeenCalledTimes(2);
    postMessage.mock.calls.forEach(([dados, destino]) => {
      expect(dados).toEqual(SINAL);
      expect(Object.keys(dados)).toEqual(['type']);
      expect(destino).toBe(cliente);
    });
  });

  it('não repassa outras teclas, modificadores extras, editores ricos nem evento já tratado', () => {
    const { postMessage, teclado } = carregarQuadro();
    const casos = [
      evento({ key: 'k' }),
      evento({ key: 'j', ctrlKey: true }),
      evento({ ctrlKey: true, shiftKey: true }),
      evento({ ctrlKey: true, altKey: true }),
      evento({ ctrlKey: true, defaultPrevented: true }),
      evento({ ctrlKey: true, target: { isContentEditable: true, closest: () => null } }),
      evento({ ctrlKey: true, target: { isContentEditable: false, closest: (s) => (s.includes('.ql-editor') ? {} : null) } }),
    ];
    casos.forEach((ev) => { teclado(ev); expect(ev.preventDefault).not.toHaveBeenCalled(); });
    expect(postMessage).not.toHaveBeenCalled();
  });

  it('fora de iframe (janela do cliente), o atalho não é instalado pelo quadro', () => {
    const addEventListener = vi.fn();
    const janela = { addEventListener: vi.fn() };
    janela.parent = janela;
    vm.runInNewContext(sender, {
      URL,
      window: janela,
      document: { currentScript: { dataset: {} }, addEventListener, querySelector: () => null },
    });
    expect(addEventListener.mock.calls.some(([tipo]) => tipo === 'keydown')).toBe(false);
  });
});
