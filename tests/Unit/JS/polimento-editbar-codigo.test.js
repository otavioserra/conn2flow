import { afterEach, describe, expect, it } from 'vitest';
import { readFileSync } from 'node:fs';

/**
 * "Código da página" da Editbar: sem a marca escura da barra, as cores são exatamente as de sempre e nenhuma regra nova entra;
 * com ela, os valores ficam só no elemento do painel. O contraste é medido em tests/E2E/polimento-editbar-codigo-escuro.spec.js.
 */
const TONS = [...readFileSync('gestor/modulos/dashboard/resources/pt-br/pages/dashboard-site-toolbar/dashboard-site-toolbar.html', 'utf8')
  .split('#c2f-toolbar-root[data-c2f-tb-esquema="dark"] {')[1].split('}')[0].matchAll(/(--c2f-tb-[\w-]+):\s*([^;]+);/g)].map(([, nome, valor]) => [nome, valor]);

function montar(escuro) {
  const barra = document.createElement('div');
  barra.id = 'c2f-site-toolbar';
  Object.defineProperty(barra, 'contentWindow', { value: {
    document: { querySelector: () => (escuro ? {} : null) },
    getComputedStyle: () => ({ getPropertyValue: (nome) => Object.fromEntries(TONS)[nome] || '' }),
  } });
  document.body.append(barra);
  const codigo = readFileSync('gestor/modulos/dashboard/dashboard.toolbar.js', 'utf8'), fim = codigo.lastIndexOf('})();');
  (0, eval)(`${codigo.slice(0, fim)}window.__codigo = function () { c2fEditor = { getCleanHtml: function () { return ''; } }; openCodePanel(); }; window.__salvando = showSaveLoader;\n${codigo.slice(fim)}`);
  window.CodeMirror = undefined;
}
function abrir(escuro) {
  montar(escuro);
  // Sem o CodeMirror carregado o painel segue com o textarea; as abas são trocadas pelo clique.
  window.__codigo();
  const painel = document.getElementById('c2f-code-panel');
  painel.querySelector('[data-code-tab="css"]').dispatchEvent(new window.Event('click', { bubbles: true }));
  return { painel, css: document.getElementById('c2f-code-panel-styles').textContent };
}
const semVariavel = (texto) => texto.replace(/var\(--c2f-tb-[\w-]+,\s*([^()]+)\)/g, '$1');

afterEach(() => {
  document.body.innerHTML = '';
  document.head.innerHTML = '';
  delete window.__codigo;
  delete window.__salvando;
});

describe('Editbar: painel "Código da página"', () => {
  it('sem o tema escuro, as reservas são as cores de sempre e não há regra a mais', () => {
    const { painel, css } = abrir(false), puro = semVariavel(css), estilo = (s) => semVariavel(painel.querySelector(s).getAttribute('style'));
    expect(css).toContain('var(--c2f-tb-fundo,#fff)');
    for (const trecho of ['color:#0f172a !important', 'background:#fff !important', 'border-bottom:1px solid #e5e7eb', 'border-top:1px solid #e5e7eb', 'color:#94a3b8']) expect(puro).toContain(trecho);
    expect(css).not.toMatch(/color-scheme|cm-|focus-visible/);
    expect(estilo('[data-code-tab="css"]')).toMatch(/background: ?#0f172a;.*color: ?#f8fafc/);
    expect(estilo('[data-code-tab="html"]')).toMatch(/background: ?transparent;.*color: ?#475569/);
    expect(estilo('[data-code-action="apply-html"]')).toMatch(/background: ?#2563eb; ?color: ?#fff/);
    expect(estilo('[data-code-action="close"]')).toMatch(/background: ?#e2e8f0;.*color: ?#0f172a/);
    expect(painel.innerHTML).not.toContain('!important');
  });

  it('no escuro, os tons da barra ficam só no painel e a aba resiste ao CSS do autor', () => {
    const { painel, css } = abrir(true), ativa = painel.querySelector('[data-code-tab="css"]').style;
    for (const [nome, valor] of TONS) expect(painel.style.getPropertyValue(nome), nome).toBe(valor);
    expect(document.documentElement.getAttribute('style') || '').not.toContain('--c2f-tb-');
    expect(ativa.getPropertyPriority('background')).toBe('important');
    expect(ativa.getPropertyValue('color')).toContain('--c2f-tb-ativo-texto');
    // Todo seletor da folha está preso ao painel e toda variável usada existe na barra.
    for (const regra of css.split('}').filter(Boolean)) expect(regra).toMatch(/^(@media \([^)]+\)\{)?#c2f-code-panel/);
    const nomes = new Set(TONS.map(([nome]) => nome));
    expect([...css.matchAll(/--c2f-tb-[\w-]+/g)].map(([n]) => n).filter((n) => !nomes.has(n))).toEqual([]);
  });

  it('em tela estreita o cabeçalho quebra linha e o ✕ fica preso no canto; o desktop não muda', () => {
    const { css } = abrir(false), estreito = css.split('@media (max-width:720px){')[1] || '';
    expect(estreito).toContain('#c2f-code-panel .c2f-code-box{min-width:0;}');
    expect(estreito).toContain('flex-wrap:wrap');
    expect(estreito).toContain('[data-code-action="close"]{position:absolute;');
    expect(css.split('@media')[0]).not.toContain('flex-wrap');
  });
});

describe('Editbar: aviso "Salvando página…"', () => {
  const avisar = (escuro) => {
    montar(escuro);
    window.__salvando();
    const ov = document.getElementById('c2f-save-loader'), roda = ov.firstElementChild.firstElementChild;
    return { ov, cartao: ov.firstElementChild.getAttribute('style'), roda: roda.getAttribute('style') };
  };

  it('sem o tema escuro, as reservas são as cores de sempre', () => {
    const { ov, cartao, roda } = avisar(false);
    expect(semVariavel(cartao)).toMatch(/background: ?#fff;.*color: ?#0f172a/);
    expect(semVariavel(roda)).toMatch(/border: ?4px solid #e2e8f0;.*border-top-color: ?#2563eb/);
    expect(ov.getAttribute('style')).not.toContain('--c2f-tb-');
    expect(ov.querySelector('span').getAttribute('style')).toBeNull();
  });

  it('no escuro, o aviso recebe os tons da barra só nele', () => {
    const { ov, cartao } = avisar(true);
    for (const [nome, valor] of TONS) expect(ov.style.getPropertyValue(nome), nome).toBe(valor);
    expect(cartao).toContain('var(--c2f-tb-fundo');
    expect(ov.querySelector('span').style.getPropertyValue('color')).toBe('var(--c2f-tb-texto)');
    expect(document.documentElement.getAttribute('style') || '').not.toContain('--c2f-tb-');
  });
});
