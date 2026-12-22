import { readFileSync } from 'node:fs';
import { beforeEach, describe, expect, it } from 'vitest';

/** REQ-398 (BATCH-408): nomes e estado do leitor de PDF, e reservas sem color-mix. Cores efetivas em tests/E2E/req398-leitor-pdf.spec.js. */
const ler = (p) => readFileSync(p, 'utf8').replace(/\r\n/g, '\n');
const fonte = ler(process.env.C2F_PDF_VIEWER || 'gestor/assets/interface/pdf-viewer.js');
const controles = ler(process.env.C2F_CONTROLES || 'gestor/assets/interface/controles.css').replace(/\/\*[\s\S]*?\*\//g, '');

function carregar(idioma) {
  document.head.innerHTML = '';
  document.body.innerHTML = '<div class="conn2flow-pdfjs" data-pdf-src="/a.pdf" data-pdf-scroll="page"></div>';
  if (idioma) window.gestor = { language: idioma }; else delete window.gestor;
  window.pdfjsLib = { GlobalWorkerOptions: { workerSrc: 'x' }, getDocument: () => ({ promise: new Promise(() => {}) }) };
  new Function(fonte)();
  return document.getElementById('conn2flow-pdfjs-styles').textContent;
}
/** Tira os blocos `@supports` (com as regras dentro): é o que um navegador sem color-mix lê. */
const semSupports = (css) => css.replace(/@supports[^{]*\{(?:[^{}]*\{[^{}]*\})*\s*\}/g, '');
const NOMES = {
  'pt-br': ['Controles do leitor de PDF', 'Página anterior', 'Próxima página', 'Diminuir zoom', 'Aumentar zoom', 'Páginas do PDF'],
  en: ['PDF viewer controls', 'Previous page', 'Next page', 'Zoom out', 'Zoom in', 'PDF pages'],
};

describe('REQ-398: leitor de PDF acessível', () => {
  beforeEach(() => { delete window.conn2flowPdfViewerInit; });

  it.each(['pt-br', 'en', undefined])('grupo, botões, estado e páginas têm nome (%s)', (idioma) => {
    carregar(idioma);
    const q = (s) => document.querySelector(s);
    const barra = q('.conn2flow-pdfjs-toolbar');
    expect([barra.getAttribute('role'), q('.conn2flow-pdfjs-pages').getAttribute('role'), q('.conn2flow-pdfjs-status').getAttribute('role')]).toEqual(['group', 'group', 'status']);
    expect([barra, ...barra.querySelectorAll('button'), q('.conn2flow-pdfjs-pages')].map((e) => e.getAttribute('aria-label'))).toEqual(NOMES[idioma ?? 'pt-br']);
  });

  it('sem color-mix sobra um valor que o navegador calcula: nenhuma declaração com a função fora de @supports', () => {
    const css = carregar('pt-br');
    expect(css).toContain('color-mix(');
    expect(semSupports(css)).not.toContain('color-mix(');
    expect(css).toContain('background:var(--c2f-pdfjs-botao,rgba(255,255,255,.14))');
    const veu = semSupports(controles).match(/--c2fc-pg-t-sobreposicao:\s*([^;]+);/)[1];
    expect(veu).toBe('var(--c2fc-veu-mistura, rgba(15, 23, 42, .6))');
    expect(controles.match(/--c2fc-veu-mistura:\s*([^;]+);/)[1]).toBe('color-mix(in srgb, var(--c2fc-sobreposicao) 60%, transparent)');
    expect(semSupports(controles)).not.toMatch(/--c2fc-veu-mistura:/);
  });

  /** Carrega com o PDF pendente, para focar um botão antes de o leitor decidir quais ficam desabilitados. */
  async function comFoco(classe, total, atributos = 'data-pdf-scroll="page"') {
    document.head.innerHTML = '';
    document.body.innerHTML = `<div class="conn2flow-pdfjs" data-pdf-src="/a.pdf" ${atributos}></div>`;
    window.gestor = { language: 'pt-br' };
    let entregar;
    const pagina = { getViewport: () => ({ width: 100, height: 100 }), render: () => ({ promise: Promise.resolve() }) };
    window.pdfjsLib = { GlobalWorkerOptions: { workerSrc: 'x' }, getDocument: () => ({ promise: new Promise((r) => { entregar = r; }) }) };
    HTMLCanvasElement.prototype.getContext = () => ({});
    new Function(fonte)();
    if (classe) document.querySelector(classe).focus(); else document.body.focus();
    entregar({ numPages: total, getPage: () => Promise.resolve(pagina) });
    await new Promise((r) => setTimeout(r));
    return document.activeElement;
  }

  it('botão focado que fica desabilitado entrega o foco ao outro ou à área das páginas, e só quem tinha o foco', async () => {
    expect((await comFoco('.c2f-pdfjs-prev', 3)).className).toBe('c2f-pdfjs-next');
    delete window.conn2flowPdfViewerInit;
    const paginas = await comFoco('.c2f-pdfjs-next', 1);
    expect([paginas.className, paginas.getAttribute('tabindex')]).toEqual(['conn2flow-pdfjs-pages', '-1']);
    paginas.blur();
    expect(paginas.hasAttribute('tabindex'), 'o tabindex só existe enquanto há foco').toBe(false);
    delete window.conn2flowPdfViewerInit;
    expect((await comFoco('.c2f-pdfjs-prev', 3, 'data-pdf-scroll="vertical"')).className).toBe('conn2flow-pdfjs-pages');
    delete window.conn2flowPdfViewerInit;
    expect(await comFoco(null, 3), 'sem foco no leitor, nada é focado').toBe(document.body);
  });

  it('hover engrossa o contorno com tema ativo e as cores forçadas ganham borda', () => {
    const css = carregar('pt-br');
    expect(css).toContain('.conn2flow-pdfjs-toolbar button:hover:not([disabled]){box-shadow:inset 0 0 0 2px currentColor;}');
    expect(css).toContain('@media (forced-colors:active){.conn2flow-pdfjs-toolbar button{border:1px solid ButtonText;}.conn2flow-pdfjs-toolbar button[disabled]{border-color:GrayText;}}');
  });

  it('contorno, foco e desabilitado só com tema ativo dentro da área, sem cor própria', () => {
    const css = carregar('pt-br');
    const regras = [...css.matchAll(/(:root[^{}]*)\{([^{}]*)\}/g)];
    expect(regras).toHaveLength(6);
    for (const [, seletor, corpo] of regras) {
      expect(seletor.startsWith(':root[data-c2f-appearance]:not([data-c2f-appearance="original"]) [data-c2f-area-tema]:not([data-c2f-area-tema="nao"]) .conn2flow-pdfjs:not(')).toBe(true);
      expect(corpo).not.toMatch(/#[0-9a-f]{3}|rgb/i);
    }
  });
});
