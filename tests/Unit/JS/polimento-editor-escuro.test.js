import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { installJQueryStub } from './helpers/jquery-stub.js';

/**
 * Polimento de Temas: na página pública os controles do editor HTML seguem a Editbar escura. As cores são medidas no
 * navegador em tests/E2E/polimento-editor-escuro.spec.js; o tema vindo do painel continua em req393-editor-tema.test.js.
 */
const MOTOR = 'gestor/assets/interface/html-editor.js';
const BARRA = 'gestor/modulos/dashboard/resources/pt-br/pages/dashboard-site-toolbar/dashboard-site-toolbar.html';
const PAINEIS = { 'c2f-tpl-panel': 'openTemplatesPanel', 'c2f-ai-panel': 'openAiPanel', 'c2f-custom-panel': 'openCustomCodePanel' };
const cores = Object.fromEntries([...readFileSync(BARRA, 'utf8').matchAll(/(--c2f-tb-[\w-]+):\s*([^;]+);/g)].map((m) => [m[1], m[2].trim()]));

describe('editor na página pública com a Editbar', () => {
  const original = Object.getOwnPropertyDescriptor(window, 'parent'), fetchDeAntes = window.fetch;
  let editor, tokens, esquema;

  beforeEach(() => {
    document.head.innerHTML = '';
    document.body.innerHTML = '<div id="c2f-page-content"><section id="autor"><p id="texto">Texto</p></section></div><iframe id="c2f-site-toolbar"></iframe>';
    tokens = { ...cores };
    esquema = 'dark';
    const raiz = {};
    Object.defineProperty(document.getElementById('c2f-site-toolbar'), 'contentWindow', { configurable: true, value: {
      document: { querySelector: (s) => (s.includes(`[data-c2f-tb-esquema="${esquema}"]`) ? raiz : null) },
      getComputedStyle: (el) => ({ getPropertyValue: (n) => (el === raiz ? tokens[n] ?? '' : '') }),
    } });
    Object.defineProperty(window, 'parent', { configurable: true, value: window });
    window.fetch = globalThis.fetch = () => new Promise(() => {});
    installJQueryStub();
    window.__c2fHtmlEditorNoAutoInit = true;
    vm.runInThisContext(readFileSync(MOTOR, 'utf8'), { filename: 'html-editor.js' });
  });
  afterEach(() => { Object.defineProperty(window, 'parent', original); window.fetch = globalThis.fetch = fetchDeAntes; });

  const montar = () => {
    editor = new window.HtmlEditorClass({ contentRoot: document.getElementById('c2f-page-content') });
    editor.selectedElement = document.getElementById('texto');
    return editor;
  };
  const marcados = () => [...document.querySelectorAll('[data-c2f-he-tema], [data-c2f-he-barra], [style*="--c2fc-pg-t-superficie:"]')];
  const autor = () => document.documentElement.cloneNode(false).outerHTML + document.body.cloneNode(false).outerHTML + document.getElementById('c2f-page-content').outerHTML;

  it('a barra define todas as cores que o editor lê', () => {
    expect(Object.keys(cores).length).toBeGreaterThan(12);
    montar();
    expect(editor.coresDaBarra()).not.toBeNull();
  });

  it.each(Object.entries(PAINEIS))('%s nasce escuro e se refaz a cada abertura', (id, abrir) => {
    montar()[abrir]();
    const painel = document.getElementById(id), vestido = () => [painel.style.getPropertyValue('--c2fc-pg-t-superficie'), painel.style.getPropertyValue('--c2fc-pg-t-tx-forte'), painel.hasAttribute('data-c2f-he-barra')];
    expect(vestido()).toEqual([cores['--c2f-tb-fundo'], cores['--c2f-tb-texto'], true]);
    tokens['--c2f-tb-fundo'] = 'rgb(1, 2, 3)';
    editor[abrir]();
    expect(vestido()[0]).toBe('rgb(1, 2, 3)');
    esquema = 'light';
    editor[abrir]();
    expect(vestido()).toEqual(['', '', false]);
    const restos = editor.controlesComTema().flatMap((el) => [...(el.getAttribute('style') ?? '').matchAll(/(?:^|;)\s*(--c2f[\w-]+|color-scheme):/g)].map((m) => m[1]).concat(el.getAttributeNames().filter((a) => a.startsWith('data-c2f-he-'))));
    expect(restos).toEqual([]);
  });

  it('só os controles do editor recebem as cores; página, contornos e HTML extraído não', () => {
    const antes = autor();
    montar();
    for (const abrir of Object.values(PAINEIS)) editor[abrir]();
    expect(marcados().length).toBeGreaterThan(8);
    for (const el of marcados()) expect(editor.isEditorOwned(el), el.id || el.className).toBe(true);
    expect(autor()).toBe(antes);
    for (const el of [editor.hoverOverlay, editor.selectionOverlay, editor.breadcrumbHoverOverlay]) expect(marcados()).not.toContain(el);
    expect(editor.extractUserHtml()).not.toMatch(/--c2f|c2f-he-/);
  });

  it.each([
    ['barra clara (Original, recurso desligado)', () => { esquema = 'light'; }],
    ['conjunto de cores incompleto', () => { delete tokens['--c2f-tb-campo']; }],
    ['sem barra', () => document.getElementById('c2f-site-toolbar').remove()],
    ['barra de outra origem', () => Object.defineProperty(document.getElementById('c2f-site-toolbar'), 'contentWindow', { value: { get document() { throw new DOMException('bloqueado', 'SecurityError'); } } })],
  ])('nada é gravado: %s', (_, preparar) => {
    preparar();
    montar();
    for (const abrir of Object.values(PAINEIS)) editor[abrir]();
    expect(marcados()).toHaveLength(0);
  });

  it('dentro do painel valem as cores do painel, não as de uma barra', () => {
    const painel = document.implementation.createHTMLDocument('painel');
    Object.defineProperty(window, 'parent', { configurable: true, value: { document: painel, getComputedStyle: () => ({ getPropertyValue: (n) => (n.startsWith('--c2fc-pg-t-') ? 'rgb(9, 9, 9)' : '') }) } });
    montar();
    expect(editor.styler.style.getPropertyValue('--c2fc-pg-t-superficie')).toBe('rgb(9, 9, 9)');
    expect(document.querySelectorAll('[data-c2f-he-barra]')).toHaveLength(0);
  });
});
