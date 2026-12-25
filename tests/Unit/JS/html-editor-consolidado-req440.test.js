import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import vm from 'node:vm';
import { beforeEach, describe, expect, it } from 'vitest';
import { installJQueryStub } from './helpers/jquery-stub.js';

/**
 * REQ-440: o bundle consolidado do projeto como baseline do Editor Visual e da Editbar.
 * A cascata em si (estilo computado) é provada em `tests/E2E/req440-consolidado.spec.js`; aqui fica a regra de gravação.
 * O CSSOM é simulado porque o happy-dom não monta `@layer`.
 */
class CSSLayerBlockRule {
  constructor(name, cssRules) { Object.assign(this, { name, cssRules, cssText: `@layer ${name} { ... }` }); }
}
const regra = (selectorText, corpo) => ({ type: 1, selectorText, cssText: `${selectorText} { ${corpo} }` });
const media = (mediaText, cssRules) => ({ type: 4, media: { mediaText }, cssRules, cssText: '@media' });
const utilities = (...regras) => [new CSSLayerBlockRule('base', [regra('*', 'margin: 0;')]), new CSSLayerBlockRule('utilities', regras)];

function folha(tag, atributos, cssRules) {
  const elemento = document.createElement(tag);
  Object.entries(atributos).forEach(([nome, valor]) => elemento.setAttribute(nome, valor));
  Object.defineProperty(elemento, 'sheet', { value: cssRules && { cssRules }, configurable: true });
  document.head.appendChild(elemento);
  return elemento;
}
const link = (regras) => folha('link', { 'data-tailwind-role': 'project-bundle' }, regras);
const P7 = regra('.p-7', 'padding: 28px;'), PX2 = regra('.px-2', 'padding-inline: 8px;'), HIDDEN = regra('.hidden', 'display: none;');
const LG_P4 = regra('.lg\\:p-4', '@media (width >= 64rem) { padding: 16px; }');
// O build offline achata o aninhamento: a assinatura da regra não casa com a do navegador, só a classe.
const LG_P4_OFFLINE = media('(min-width: 64rem)', [regra('.lg\\:p-4', 'padding: 16px;')]);

describe('captura do delta sobre o bundle do projeto (REQ-440)', () => {
  let api;

  beforeEach(() => {
    document.head.innerHTML = '';
    document.body.innerHTML = '<div class="p-7 lg:p-4"></div>';
    installJQueryStub();
    window.__c2fHtmlEditorNoAutoInit = true;
    globalThis.fetch = () => Promise.resolve({ json: () => Promise.resolve({ status: 'error' }) });
    vm.runInThisContext(readFileSync(resolve(process.cwd(), 'gestor/assets/interface/html-editor.js'), 'utf8'));
    api = window.HtmlEditorCssCapture;
  });

  it('regrava só o que vem depois da utility nova, restrito aos elementos dela', () => {
    link(utilities(HIDDEN, PX2, LG_P4_OFFLINE));
    folha('style', {}, utilities(HIDDEN, P7, PX2, LG_P4));

    expect(api.extract(document).css).toBe([
      '@layer utilities {', '.p-7 { padding: 28px; }', ':where(.p-7) {',
      '&.px-2 { padding-inline: 8px; }', '&.lg\\:p-4 { @media (width >= 64rem) { padding: 16px; } }', '}', '}'
    ].join('\n'));
  });

  it('classe do bundle não é regravada quando nada é novo', () => {
    link(utilities(P7, LG_P4_OFFLINE));
    folha('style', {}, utilities(P7, LG_P4));
    expect(api.extract(document).css).toBe('');
  });

  it('sem o bundle o delta continua por assinatura, sem escopo', () => {
    folha('style', { 'data-tailwind-role': 'layout-precompiled' }, utilities(HIDDEN, PX2, LG_P4_OFFLINE));
    folha('style', {}, utilities(HIDDEN, P7, PX2, LG_P4));

    const css = api.extract(document).css;
    expect(css).not.toContain(':where(');
    expect(css).not.toContain('.px-2');
    expect(css).toContain('.lg\\:p-4');
  });

  it('com layout alternativo, só fica de fora o que as duas cascatas entregam', () => {
    folha('style', { 'data-c2f-tailwind-role': 'baseline', 'data-c2f-baseline-bundle': 'project' }, utilities(P7, LG_P4_OFFLINE));
    folha('style', { 'data-c2f-baseline-alt': 'outro' }, utilities(LG_P4_OFFLINE));
    folha('style', {}, utilities(P7, LG_P4));

    const css = api.extract(document).css;
    expect(css).toContain('.p-7 {');
    expect(css).toContain(':where(.p-7) {\n&.lg\\:p-4');
  });

  it('lê a classe da utility em seletor composto, escapado e em lista', () => {
    const casos = ['.group-hover\\:p-7:is(:where(.group):hover *)', '.a\\,b,.p-7', '.\\32xl\\:p-7', '.\\32 xl\\:p-7', ':where(.p-7 > :not(:last-child))'];
    for (const seletor of casos) {
      document.head.innerHTML = '';
      link(utilities(regra(seletor, 'x: 1;')));
      folha('style', {}, utilities(regra(seletor, 'y: 1;')));
      expect(api.extract(document).css, seletor).toBe('');
    }
    // A classe do ancestral no `:is()` não conta como utility entregue.
    document.head.innerHTML = '';
    link(utilities(regra('.x:is(:where(.p-7):hover *)', 'x: 1;')));
    folha('style', {}, utilities(P7));
    expect(api.extract(document).css).toContain('.p-7');
  });

  it('espera o bundle, busca uma vez a folha ilegível e preserva o valor se a busca falhar', async () => {
    const pedidos = [];
    globalThis.fetch = (url) => { pedidos.push(url); return Promise.resolve({ ok: true, text: () => Promise.resolve('.p-7{}') }); };
    link(null).setAttribute('href', 'http://estatico.test/consolidado.css');
    folha('style', {}, utilities(P7));

    expect(api.extract(document)).toMatchObject({ ready: false, motivo: 'bundle-pendente', css: '' });
    api.extract(document);
    await new Promise((r) => setTimeout(r));
    expect(pedidos).toEqual(['http://estatico.test/consolidado.css']);
    expect(document.querySelector('style[data-c2f-tailwind-role="project-bundle-copy"]').media).toBe('not all');
    expect(api.extract(document).ready).toBe(true);

    document.head.innerHTML = '';
    globalThis.fetch = () => Promise.resolve({ ok: false, status: 404 });
    link(null);
    folha('style', {}, utilities(P7));
    api.extract(document);
    await new Promise((r) => setTimeout(r));
    expect(api.extract(document).ready).toBe(false);
  });
});

describe('cascata do iframe do editor (REQ-440)', () => {
  const fonte = readFileSync(resolve(process.cwd(), 'gestor/assets/interface/html-editor-interface.js'), 'utf8');
  const inicio = fonte.indexOf('function tailwindPreviewIncludes('), fim = fonte.indexOf('\n    }', inicio) + 6;
  const montar = (config, layouts = ['a'], ativo = 'a', cache = {}) => new Function('gestor', 'window', 'layouts', 'ativo', `
    const htmlEditorDecodeBase64 = (v) => v, htmlEditorAssetUrl = () => 'tw.js';
    const htmlEditorLayoutsDaPagina = () => layouts, htmlEditorLayoutVisualizado = () => ativo;
    const htmlEditorCssPrecompiledConcatenar = (l, r) => [l, r].filter(Boolean).join('|');
    ${fonte.slice(inicio, fim)} return tailwindPreviewIncludes();`)({ html_editor: config }, { htmlEditorLayoutsCss: cache }, layouts, ativo);

  it('marca o bundle e não repete o recurso que ele já contém', () => {
    const config = { cssPrecompiledBase64: 'BUNDLE', cssPrecompiledRecursoBase64: 'REC', cssPrecompiledConsolidado: true, cssPrecompiledRecursoCoberto: true };
    const cache = { a: { precompiled: 'BUNDLE', consolidado: true }, b: { precompiled: 'LEGADO', consolidado: false } };

    const padrao = montar(config, ['a', 'b'], 'a', cache);
    expect(padrao).toContain('data-c2f-baseline-layout="a" data-c2f-baseline-bundle="project">BUNDLE</style>');
    expect(padrao).toContain('data-c2f-baseline-alt="b">LEGADO|REC</style>');

    const outro = montar(config, ['a', 'b'], 'b', cache);
    expect(outro).toContain('data-c2f-baseline-layout="b">LEGADO|REC</style>');
    expect(outro).toContain('data-c2f-baseline-alt="a" data-c2f-baseline-bundle="project">BUNDLE</style>');
  });

  it('sem o modo consolidado a saída não tem marca nenhuma', () => {
    const saida = montar({ cssPrecompiledBase64: 'L|REC', cssPrecompiledRecursoBase64: 'REC' }, ['a', 'b'], 'a', { b: { precompiled: 'B' } });
    expect(saida).not.toContain('baseline-bundle');
    expect(saida).toContain('data-c2f-baseline-layout="a">L|REC</style>');
    expect(saida).toContain('data-c2f-baseline-alt="b">B|REC</style>');
  });
});
