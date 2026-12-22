import { readFileSync } from 'node:fs';
import { beforeEach, describe, expect, it } from 'vitest';

/** REQ-395 (BATCH-405): a moldura do leitor de PDF segue o tema só dentro de área administrativa. As cores são medidas em tests/E2E/req395-leitor-pdf.spec.js. */
const ler = (p) => readFileSync(p, 'utf8').replace(/\r\n/g, '\n');
const fonte = ler(process.env.C2F_PDF_VIEWER || 'gestor/assets/interface/pdf-viewer.js');

/** Roda o IIFE com um `pdfjsLib` simulado e devolve o CSS injetado e o DOM do leitor. */
function carregar(html = '<div class="conn2flow-pdfjs" data-pdf-src="/a.pdf" data-pdf-scroll="page"></div>') {
  document.head.innerHTML = '';
  document.body.innerHTML = html;
  window.pdfjsLib = { GlobalWorkerOptions: { workerSrc: 'x' }, getDocument: () => ({ promise: new Promise(() => {}) }) };
  new Function(fonte)();
  return document.getElementById('conn2flow-pdfjs-styles')?.textContent ?? '';
}
const regras = (css) => [...css.matchAll(/([^{}]+)\{([^{}]*)\}/g)].map(([, seletor, corpo]) => [seletor.trim(), corpo]);
const COR = /#[0-9a-f]{3,8}\b|rgba?\(/gi;

describe('REQ-395: moldura do leitor de PDF', () => {
  beforeEach(() => { delete window.conn2flowPdfViewerInit; });

  it('o CSS é injetado uma vez e só com um leitor na página', () => {
    expect(carregar('<p>sem leitor</p>')).toBe('');
    const css = carregar();
    expect(css).toContain('.conn2flow-pdfjs');
    window.conn2flowPdfViewerInit();
    expect(document.querySelectorAll('#conn2flow-pdfjs-styles')).toHaveLength(1);
  });

  it('só tokens internos --c2fc-pg-t-*, só dentro da área administrativa, e a cor de sempre como reserva em cada uso', () => {
    const css = carregar();
    const [area, ...resto] = regras(css);
    // REQ-398: o fundo translúcido fica num segundo bloco, igual no seletor e só dentro de @supports.
    const [mistura] = resto.splice(resto.findIndex(([s]) => s === area[0]), 1);
    expect(css).toContain(`@supports (color:color-mix(in srgb,red,blue)){${area[0]}{`);
    // O gancho é a área do painel, sem "nao", e sem tokens públicos.
    expect(area[0]).toBe('[data-c2f-area-tema]:not([data-c2f-area-tema="nao"]) .conn2flow-pdfjs:not([data-c2f-area-tema="nao"], [data-c2f-area-tema="nao"] *)');
    expect([...area[1].matchAll(/--c2f-pdfjs-([\w-]+):var\((--c2fc-[\w-]+)\)/g)].map(([, variavel, token]) => `${variavel} ${token}`)).toEqual([
      'fundo --c2fc-pg-t-superficie-2', 'borda --c2fc-pg-t-borda', 'raio --c2fc-pg-t-raio-sm', 'barra --c2fc-pg-t-tx-forte',
      'barra-tx --c2fc-pg-t-superficie', 'botao-raio --c2fc-pg-t-raio-md', 'paginas --c2fc-pg-t-superficie-3', 'link --c2fc-pg-t-acao-escuro',
    ]);
    expect(area[1]).not.toContain('color-mix');
    expect(mistura[1]).toBe('--c2f-pdfjs-botao:color-mix(in srgb,var(--c2fc-pg-t-superficie) 14%,transparent);--c2f-pdfjs-botao-hover:color-mix(in srgb,var(--c2fc-pg-t-superficie) 28%,transparent);');
    expect(css).not.toMatch(/var\(--c2fc-(?!pg-t-)/);
    expect(css.match(/--c2fc-pg-t-/g)).toHaveLength(10);
    // As regras com tema (contorno, foco, desabilitado) não trazem cor própria: usam a do texto da barra.
    for (const [s, c] of resto.filter(([s]) => s.startsWith(':root'))) expect(c, s).not.toMatch(COR);
    // Cada uso da variável leva a cor ou o raio de antes de reserva (o que o leitor sempre usou), e nenhuma variável fica sem uso.
    const usos = [...resto.filter(([s]) => !s.startsWith(':root')).map(([, c]) => c).join(';').matchAll(/var\(--c2f-pdfjs-([\w-]+),((?:[^()]|\([^)]*\))*)\)/g)].map(([, variavel, reserva]) => `${variavel} ${reserva}`);
    expect(usos).toEqual([
      'fundo #f1f5f9', 'borda #cbd5e1', 'raio 4px', 'barra #1f2937', 'barra-tx #f8fafc', 'botao rgba(255,255,255,.14)', 'barra-tx #f8fafc', 'botao-raio 6px', 'botao-hover rgba(255,255,255,.28)', 'paginas #e2e8f0', 'link #1d4ed8',
    ]);
    // Os tokens só existem com tema ativo, e só nesse bloco de controles.css.
    const blocos = [...ler('gestor/assets/interface/controles.css').replace(/\/\*[\s\S]*?\*\//g, '').matchAll(/([^{}]+)\{([^{}]*)\}/g)];
    for (const [, token] of area[1].matchAll(/var\((--c2fc-[\w-]+)\)/g)) {
      expect(blocos.filter(([, , corpo]) => new RegExp(`${token}\\s*:`).test(corpo)).map(([, s]) => s.trim()), token).toEqual([':root:where([data-c2f-appearance]:not([data-c2f-appearance="original"]))']);
    }
  });

  it('o que não é moldura segue fixo: canvas, sombra, aviso de erro e a sombra seguem fixos; o fundo dos botões só muda pela variável da área', () => {
    const css = carregar();
    // REQ-398: o bloco de cores forçadas repete os seletores do botão e não é a regra de sempre.
    const porSeletor = Object.fromEntries(regras(css.replace(/@media \(forced-colors:active\)\{(?:[^{}]*\{[^{}]*\})*\}/, '')));
    expect(Object.keys(porSeletor).filter((s) => s.startsWith(':root')).every((s) => s.startsWith(':root[data-c2f-appearance]:not([data-c2f-appearance="original"]) [data-c2f-area-tema]'))).toBe(true);
    expect(porSeletor['.conn2flow-pdfjs-pages canvas']).toBe('max-width:100%;height:auto;background:#fff;box-shadow:0 1px 6px rgba(15,23,42,.25);');
    expect(porSeletor['.conn2flow-pdfjs-error']).toBe('padding:18px;text-align:center;font:14px/1.5 system-ui,sans-serif;color:#7f1d1d;background:#fef2f2;');
    expect(porSeletor['.conn2flow-pdfjs-toolbar button:hover']).toBe('background:var(--c2f-pdfjs-botao-hover,rgba(255,255,255,.28));');
    expect(porSeletor['.conn2flow-pdfjs-toolbar button[disabled]']).toBe('opacity:.45;cursor:default;');
    expect(porSeletor['.conn2flow-pdfjs-toolbar button']).toContain('background:var(--c2f-pdfjs-botao,rgba(255,255,255,.14));');
    // Fora dos usos com variável, as únicas cores literais são as fixas acima.
    const literais = regras(css).filter(([s]) => !s.startsWith('[data-c2f-area-tema]') && !s.startsWith(':root')).flatMap(([s, c]) => (c.replace(/var\((?:[^()]|\([^)]*\))*\)/g, '').match(COR) ? [s] : []));
    expect(literais).toEqual(['.conn2flow-pdfjs-pages canvas', '.conn2flow-pdfjs-error']);
  });

  it('a marcação e o comportamento não mudaram: sem atributo novo, classe nova nem arquivo de terceiros', () => {
    carregar();
    const host = document.querySelector('.conn2flow-pdfjs');
    expect(host.getAttributeNames().sort()).toEqual(['class', 'data-c2f-pdfjs-ready', 'data-pdf-scroll', 'data-pdf-src']);
    expect([...host.querySelector('.conn2flow-pdfjs-toolbar').children].map((e) => `${e.tagName} ${e.className} ${e.textContent}`)).toEqual([
      'BUTTON c2f-pdfjs-prev ←', 'SPAN conn2flow-pdfjs-status ', 'BUTTON c2f-pdfjs-next →', 'BUTTON c2f-pdfjs-zoom-out &minus;', 'BUTTON c2f-pdfjs-zoom-in +',
    ]);
    expect(host.querySelector('.conn2flow-pdfjs-pages')).not.toBeNull();
    expect([...new Set(fonte.match(/https?:\/\/[^'"\s]+/g))]).toEqual(['https://cdnjs.cloudflare.com/ajax/libs/pdf.js/']);
    expect(fonte).toContain("var PDFJS_VERSION = '3.11.174';");
  });
});
