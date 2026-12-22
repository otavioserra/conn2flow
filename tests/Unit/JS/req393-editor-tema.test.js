import { readFileSync, writeFileSync } from 'node:fs';
import vm from 'node:vm';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { installJQueryStub } from './helpers/jquery-stub.js';

/**
 * REQ-393 (BATCH-403): tema do painel nos controles do editor HTML. As cores são medidas em tests/E2E/req393-editor-html.spec.js.
 * Reservas mudadas de propósito: REQ393_GRAVAR=1 npx vitest run tests/Unit/JS/req393-editor-tema.test.js, e confira o diff da fixture.
 */
const ler = (p) => readFileSync(p, 'utf8').replace(/\r\n/g, '\n');
const MOTOR = 'gestor/assets/interface/html-editor.js';
const FONTES = [MOTOR, 'gestor/assets/interface/html-editor-visual-controls.js'];
const FIXTURE = 'tests/Fixtures/req393/reservas.json';
const USO = /var\(--c2fc-pg-t-([\w-]+)(?:,\s*((?:[^()]|\([^()]*\))*))?\)/g;
const semComentario = (s) => s.replace(/\/\*[\s\S]*?\*\//g, '');
/** Regras do CSS injetado no documento do autor: [seletor, corpo]. */
const css = semComentario(ler(MOTOR).match(/injectStyles\(\) \{[\s\S]*?const css = `([\s\S]*?)`;/)?.[1] ?? '');
const regras = [...css.matchAll(/([^{}]+)\{([^{}]*)\}/g)].map((m) => [m[1].trim(), m[2]]);
/** Vírgulas dentro de :is() e :not() não separam seletores. */
const partes = (s) => { let nivel = 0; return [...s].map((c) => { if (c === '(') nivel++; if (c === ')') nivel--; return c === ',' && !nivel ? '\n,' : c; }).join('').split('\n,').map((p) => p.trim()).filter(Boolean); };

describe('REQ-393: cores do editor', () => {
  const usos = (p) => {
    // As regras que só valem com tema não têm reserva: ficam fora desta lista e caem no teste seguinte.
    const fonte = p === MOTOR
      ? regras.filter(([s]) => !s.includes('[data-c2f-he-tema]')).map(([, c]) => c).join('\n') + ler(p).split("const style = document.createElement('style')").slice(1).join('')
      : ler(p).split('\n').filter((l) => !l.includes(':root[data-c2f-appearance]')).join('\n');
    return [...fonte.matchAll(USO)].map(([, nome, reserva]) => `${nome} ${reserva ?? 'SEM RESERVA'}`);
  };
  if (process.env.REQ393_GRAVAR) writeFileSync(FIXTURE, JSON.stringify(Object.fromEntries(FONTES.map((p) => [p, usos(p)])), null, 1) + '\n');

  it.each(FONTES)('%s: toda cor trocada fora das regras com tema mantém a de antes na reserva', (p) => {
    const atual = usos(p);
    expect(atual.length).toBeGreaterThan(10);
    expect(atual.join('\n')).not.toContain('SEM RESERVA');
    expect(atual).toEqual(JSON.parse(ler(FIXTURE))[p]);
  });

  it('regra sem cor de reserva só existe sob o marcador que o editor põe nos próprios controles', () => {
    expect(regras.length).toBeGreaterThan(80);
    const semReserva = regras.filter(([, corpo]) => [...corpo.matchAll(USO)].some((m) => !m[2]));
    expect(semReserva.length).toBeGreaterThan(10);
    for (const [seletor] of semReserva) for (const parte of partes(seletor)) expect(parte).toContain('[data-c2f-he-tema]');
  });

  it('nenhuma regra com tema alcança html, body, :root ou o atributo de tema no documento do autor', () => {
    for (const [seletor] of regras.filter(([s, c]) => /data-c2f-he-tema|--c2fc/.test(s + c))) expect(seletor).not.toMatch(/(^|[\s,>])(html|body|\*)([\s,.:[{]|$)|:root|data-c2f-appearance/);
  });

  it('todo token usado existe em controles.css, só com tema ativo', () => {
    const controles = semComentario(ler('gestor/assets/interface/controles.css'));
    for (const p of FONTES) for (const [, nome] of ler(p).matchAll(/var\(--c2fc-pg-t-([\w-]+)/g)) expect(controles, nome).toMatch(new RegExp(`--c2fc-pg-t-${nome}\\s*:`));
  });

  it.each(['pt-br', 'en'])('a moldura do editor adere ao tema: %s', (l) => {
    expect(ler(`gestor/resources/${l}/components/html-editor-tailwind/html-editor-tailwind.html`).match(/<div class="html-editor-component" data-c2f-area-tema>/g)).toHaveLength(1);
  });
});

describe('REQ-393: o tema chega só aos controles do editor', () => {
  const pai = Object.getOwnPropertyDescriptor(window, 'parent');
  const usarPai = (descritor) => Object.defineProperty(window, 'parent', { configurable: true, ...descritor });
  let editor, painel, tokens;

  beforeEach(() => {
    document.head.innerHTML = '';
    document.body.innerHTML = '<section id="autor" style="color:var(--c2fc-pg-t-tx,#123)"><p>Texto</p></section>';
    installJQueryStub();
    window.__c2fHtmlEditorNoAutoInit = true;
    vm.runInThisContext(readFileSync(MOTOR, 'utf8'), { filename: 'html-editor.js' });
    painel = document.implementation.createHTMLDocument('painel');
    tokens = Object.fromEntries([...ler('gestor/assets/interface/controles.css').matchAll(/(--c2fc-pg-t-[\w-]+)\s*:/g)].map((m) => [m[1], 'rgb(1, 2, 3)']));
  });
  afterEach(() => { Object.defineProperty(window, 'parent', pai); });

  const comPainel = () => usarPai({ value: { document: painel, getComputedStyle: () => ({ getPropertyValue: (n) => (painel.documentElement.dataset.c2fAppearance === 'classic' ? tokens[n] ?? '' : '') }) } });
  // O happy-dom guarda o callback do MutationObserver em WeakRef: uma coleta de lixo entre duas trocas de tema o apagaria, e a
  // troca seguinte se perderia. Num navegador o observador ligado não é coletado; aqui a referência é forte enquanto o editor liga.
  const montar = () => {
    const Fraca = globalThis.WeakRef;
    globalThis.WeakRef = class { constructor(alvo) { this.alvo = alvo; } deref() { return this.alvo; } };
    try { editor = new window.HtmlEditorClass(); } finally { globalThis.WeakRef = Fraca; }
    return editor;
  };
  const marcados = () => [...document.querySelectorAll('[data-c2f-he-tema]')];
  const autor = () => [document.documentElement, document.body, document.getElementById('autor')].map((el) => el.cloneNode(false).outerHTML).join();
  const esperarObservador = () => new Promise((r) => setTimeout(r, 0));

  it('aplica nos contêineres do editor, retira ao voltar ao Original e não toca no autor nem na extração', async () => {
    comPainel();
    montar();
    const antes = autor(), html = window.htmlEditorGetCleanHtml?.() ?? editor.extractUserHtml();
    expect(marcados()).toHaveLength(0);
    painel.documentElement.dataset.c2fAppearance = 'classic';
    await esperarObservador();
    expect(marcados().length).toBeGreaterThan(8);
    for (const el of marcados()) { expect(editor.isEditorOwned(el), el.id || el.className).toBe(true); expect(el.style.getPropertyValue('--c2fc-pg-t-acao')).toBe('rgb(1, 2, 3)'); }
    expect(autor()).toBe(antes);
    expect(window.htmlEditorGetCleanHtml?.() ?? editor.extractUserHtml()).toBe(html);
    painel.documentElement.dataset.c2fAppearance = 'original';
    await esperarObservador();
    expect(marcados()).toHaveLength(0);
    expect(document.body.innerHTML).not.toContain('--c2fc-pg-t-acao:');
  });

  it('o texto sobre a ação é opcional: chega ao editor quando o tema o define e sai com ele (REQ-400)', async () => {
    const sobre = () => [...new Set(editor.controlesComTema().map((el) => el.style.getPropertyValue('--c2fc-acao-sobre')))];
    comPainel();
    painel.documentElement.dataset.c2fAppearance = 'classic';
    montar();
    expect([marcados().length > 8, sobre()]).toEqual([true, ['']]);
    tokens['--c2fc-acao-sobre'] = 'rgb(8, 32, 50)';
    editor.aplicarTemaDoPainel();
    expect(sobre()).toEqual(['rgb(8, 32, 50)']);
    painel.documentElement.dataset.c2fAppearance = 'original';
    await esperarObservador();
    expect([marcados().length, sobre()]).toEqual([0, ['']]);
  });

  it('tema incompleto não entra pela metade', () => {
    comPainel();
    painel.documentElement.dataset.c2fAppearance = 'classic';
    delete tokens['--c2fc-pg-t-sobreposicao'];
    montar();
    expect(marcados()).toHaveLength(0);
  });

  it.each([
    ['página pública (sem painel por fora)', () => usarPai({ value: window })],
    ['painel de outra origem', () => usarPai({ value: { get document() { throw new DOMException('bloqueado', 'SecurityError'); } } })],
  ])('sem tema e sem erro: %s', (_, preparar) => {
    preparar();
    document.documentElement.setAttribute('data-c2f-appearance', 'classic');
    for (const [n, v] of Object.entries(tokens)) document.documentElement.style.setProperty(n, v); // a página tem os tokens e ainda assim não vale
    expect(getComputedStyle(document.documentElement).getPropertyValue('--c2fc-pg-t-acao')).toBe('rgb(1, 2, 3)');
    expect(() => montar()).not.toThrow();
    expect(marcados()).toHaveLength(0);
    document.documentElement.removeAttribute('data-c2f-appearance');
    document.documentElement.removeAttribute('style');
  });
});
