import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import vm from 'node:vm';
import { beforeEach, describe, expect, it } from 'vitest';
import { installJQueryStub } from './helpers/jquery-stub.js';

/**
 * REQ-363 (achado do Chromium) — no modo Editar Página a 375px, o widget de login do header recebia o
 * `.conn2flow-widget-wrapper` de edição com `border:2px` + `padding:18px 4px 4px`: +12px de largura
 * (188 → 200px), o hambúrguer era empurrado e o host passava a ter `scrollWidth` 382 > 375, arrastando a
 * Editbar junto. O contorno agora é `outline` (fora do layout), sem padding lateral e limitado a 100%.
 *
 * Lê a folha REAL injetada por `injectStyles()` do motor (`html-editor.js`).
 */
function loadEngine() {
  installJQueryStub();
  window.__c2fHtmlEditorNoAutoInit = true;
  if (!window.btoa) window.btoa = (s) => Buffer.from(s, 'binary').toString('base64');
  globalThis.fetch = () => Promise.resolve({ json: () => Promise.resolve({ status: 'error' }) });
  const code = readFileSync(resolve(process.cwd(), 'gestor/assets/interface/html-editor.js'), 'utf8');
  vm.runInThisContext(code, { filename: 'html-editor.js' });
  return window.HtmlEditorClass;
}

/** Corpo (declarações) da regra cujo seletor é exatamente `seletor` na folha injetada. */
function regra(css, seletor) {
  const esc = seletor.replace(/[.*+?^${}()|[\]\\>]/g, '\\$&');
  const m = css.match(new RegExp('(?:^|[}\\s])' + esc + '\\s*\\{([^}]*)\\}'));
  return m ? m[1].replace(/\s+/g, '') : null;
}

describe('html-editor.js — wrapper de widget não acrescenta largura (REQ-363)', () => {
  let css;

  beforeEach(() => {
    document.head.innerHTML = '';
    document.body.innerHTML = '';
    const Cls = loadEngine();
    const root = document.createElement('div');
    root.id = 'c2f-page-content';
    document.body.appendChild(root);
    // eslint-disable-next-line no-new
    new Cls({ contentRoot: root });
    const style = document.getElementById('html-editor-visual-styles');
    expect(style).toBeTruthy();
    css = style.textContent;
  });

  it('o contorno é outline (fora do layout), sem border nem padding lateral', () => {
    const w = regra(css, '.conn2flow-widget-wrapper');
    expect(w).toBeTruthy();
    expect(w).toContain('outline:2pxdashed#f59e0b');
    expect(w).toContain('outline-offset:-2px');
    expect(w).toContain('border:0');
    expect(w).not.toMatch(/border:2px/);
    // padding só no topo (espaço do rótulo): 0 à direita/esquerda.
    expect(w).toMatch(/padding:18px00(;|$)/);
    expect(w).not.toMatch(/padding:18px4px4px/);
  });

  it('wrapper e rótulo ficam limitados a 100% da largura disponível', () => {
    const w = regra(css, '.conn2flow-widget-wrapper');
    expect(w).toContain('box-sizing:border-box');
    expect(w).toContain('max-width:100%');
    expect(w).toContain('min-width:0');
    const label = regra(css, '.conn2flow-widget-wrapper>.conn2flow-widget-label');
    expect(label).toBeTruthy();
    expect(label).toContain('max-width:100%');
    expect(label).toContain('overflow:hidden');
    expect(label).toContain('text-overflow:ellipsis');
    expect(label).toContain('white-space:nowrap');
  });

  it('o visual do contorno continua o mesmo (cor, fundo, raio, rótulo)', () => {
    const w = regra(css, '.conn2flow-widget-wrapper');
    expect(w).toContain('background:rgba(245,158,11,0.06)');
    expect(w).toContain('border-radius:4px');
    const label = regra(css, '.conn2flow-widget-wrapper>.conn2flow-widget-label');
    expect(label).toContain('background:#f59e0b');
  });
});
