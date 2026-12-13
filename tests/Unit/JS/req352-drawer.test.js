import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import vm from 'node:vm';
import { afterEach, describe, expect, it, vi } from 'vitest';

/** REQ-352 (BATCH-362) — Frente 2.3.3: drawer `<dialog data-c2f-drawer="right|left">`. */

const ler = (arquivo) => readFileSync(resolve(process.cwd(), arquivo), 'utf8').replace(/\r\n/g, '\n');
const css = () => ler('gestor/assets/interface/controles.css');

function carregar() {
  delete window.c2fControles;
  delete window.jQuery;
  vm.runInThisContext(ler('gestor/assets/interface/controles.js'), { filename: 'controles.js' });
  return window.c2fControles;
}

// happy-dom: showModal()/close() e `:modal` emulados como nos testes req300/req308.
function emularDialogo(d) {
  d.showModal = vi.fn(() => { d.setAttribute('open', ''); });
  d.close = vi.fn(() => { d.removeAttribute('open'); d.dispatchEvent(new Event('close')); });
  const original = d.matches.bind(d);
  d.matches = (sel) => (sel === ':modal' ? d.open : original(sel));
  return d;
}

const drawer = (atributos = 'data-c2f-drawer="right"') => `<button id="abre" data-c2f-drawer-abrir="filtros">Filtros</button>
<dialog id="filtros" ${atributos} aria-labelledby="filtros-t">
  <header class="c2fc-drawer-cabecalho"><h2 id="filtros-t" class="c2fc-drawer-titulo">Filtros</h2><button type="button" class="c2fc-drawer-fechar" data-c2f-drawer-fechar aria-label="Fechar">×</button></header>
  <div class="c2fc-drawer-corpo"><input id="campo"></div>
  <footer class="c2fc-drawer-rodape"><button type="button" data-c2f-drawer-fechar>Cancelar</button></footer>
</dialog>`;

afterEach(() => { document.body.innerHTML = ''; });

describe('REQ-352: drawer', () => {
  it('botão data-c2f-drawer-abrir abre com showModal, foca o primeiro campo e o fechar devolve o foco', () => {
    document.body.innerHTML = drawer();
    const d = emularDialogo(document.getElementById('filtros'));
    carregar();
    const abre = document.getElementById('abre');
    abre.focus();
    abre.click();
    expect(d.showModal).toHaveBeenCalledTimes(1);
    expect(d.open).toBe(true);
    expect(document.activeElement).toBe(document.getElementById('campo'));
    document.querySelector('.c2fc-drawer-fechar').click();
    expect(d.close).toHaveBeenCalled();
    expect(d.open).toBe(false);
    expect(document.activeElement).toBe(abre);
  });

  it('API c2fControles.drawer.abrir/fechar; elemento que não é drawer é ignorado', () => {
    document.body.innerHTML = drawer('data-c2f-drawer="left"') + '<dialog id="comum"></dialog>';
    const d = emularDialogo(document.getElementById('filtros'));
    const c = carregar();
    expect(c.drawer.abrir('comum')).toBeNull();
    expect(c.drawer.abrir('filtros')).toBe(d);
    expect(d.getAttribute('data-c2f-drawer')).toBe('left');
    c.drawer.fechar(d);
    expect(d.open).toBe(false);
  });

  it('largura configurável só com valor válido; lado inválido vira right', () => {
    document.body.innerHTML = drawer('data-c2f-drawer="cima" data-c2f-drawer-largura="40rem"')
      + '<dialog id="mau" data-c2f-drawer data-c2f-drawer-largura="calc(100vw);background:red"></dialog>';
    const c = carregar();
    c.iniciar(document);
    const d = document.getElementById('filtros');
    expect(d.style.getPropertyValue('--c2fc-drawer-largura')).toBe('40rem');
    expect(d.getAttribute('data-c2f-drawer')).toBe('right');
    expect(document.getElementById('mau').style.getPropertyValue('--c2fc-drawer-largura')).toBe('');
  });

  it('clique no fundo fecha (regra REQ-308 de todo <dialog> modal), com Esc nativo do <dialog>', () => {
    document.body.innerHTML = drawer();
    const d = emularDialogo(document.getElementById('filtros'));
    const c = carregar();
    c.drawer.abrir('filtros');
    d.getBoundingClientRect = () => ({ left: 600, right: 1024, top: 0, bottom: 768, width: 424, height: 768 });
    d.dispatchEvent(new PointerEvent('pointerdown', { bubbles: true, clientX: 100, clientY: 100 }));
    d.dispatchEvent(new MouseEvent('click', { bubbles: true, clientX: 100, clientY: 100 }));
    expect(d.close).toHaveBeenCalled();
  });

  it('CSS: cabeçalho e rodapé fixos, corpo rola, 100% no celular, largura por token e fundo', () => {
    const fonte = css();
    expect(fonte).toContain('width: min(var(--c2fc-drawer-largura, 28rem), 100vw)');
    expect(fonte).toContain('dialog[data-c2f-drawer][open] { display: flex; flex-direction: column;');
    expect(fonte).toMatch(/\.c2fc-drawer-corpo \{ flex: 1 1 auto; min-height: 0; overflow-y: auto;/);
    expect(fonte).toMatch(/\.c2fc-drawer-cabecalho \{ flex: none;/);
    expect(fonte).toMatch(/\.c2fc-drawer-rodape \{ flex: none;/);
    expect(fonte).toContain('@media (max-width: 639.98px) { dialog[data-c2f-drawer] { width: 100vw;');
    expect(fonte).toContain('dialog[data-c2f-drawer="left"] { inset: 0 auto 0 0;');
    expect(fonte).toContain('dialog[data-c2f-drawer]::backdrop');
  });
});
