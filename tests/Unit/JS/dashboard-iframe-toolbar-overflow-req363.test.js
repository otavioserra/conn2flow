import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import vm from 'node:vm';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';

/**
 * REQ-363 / BATCH-373 — Editbar sem scroll horizontal: overflow automático por medição real nas duas
 * barras do iframe `#c2f-site-toolbar` (principal 30px e `#c2f-toolbar-editbar` 44px).
 *
 * O teste monta o TEMPLATE REAL (pt-br e en) e substitui o layout do navegador por um modelo de
 * larguras: cada elemento marcado com `data-tw` soma sua largura quando ele e os ancestrais estão
 * visíveis (respeitando os atributos do overflow e os utilitários `hidden sm:inline` / `md:inline`).
 * `scrollWidth`/`clientWidth` das barras saem desse modelo, então o algoritmo é exercitado do mesmo
 * jeito que no Chromium: compacta, mostra o "•••" e recolhe até `scrollWidth <= clientWidth`.
 */

const RAIZ = process.cwd();
const ARQ_JS = resolve(RAIZ, 'gestor/modulos/dashboard/dashboard.iframe-toolbar.js');
const template = (lang) => readFileSync(
  resolve(RAIZ, `gestor/modulos/dashboard/resources/${lang}/pages/dashboard-site-toolbar/dashboard-site-toolbar.html`), 'utf8');

const MENU_MODULOS = `
  <div id="c2f-toolbar-menu" class="relative group flex items-stretch">
    <button type="button" data-tw="95">Módulos</button>
    <ul><li class="c2f-menu-item"><a href="/admin-paginas/" target="_parent">Páginas</a></li></ul>
  </div>`;

// Larguras aproximadas do Chromium (px, incluindo o gap de 8px entre itens).
const LARGURAS = [
  // Barra principal
  ['#c2f-toolbar-bar > a', 40],
  ['#c2f-toolbar-bar > a [data-c2f-tb-compactar]', 75],
  ['#c2f-page-dropdown-btn', 60],
  ['#c2f-page-dropdown-btn [data-c2f-tb-compactar]', 45],
  ['#c2f-user-dropdown-btn', 60],
  ['#c2f-user-dropdown-btn [data-c2f-tb-compactar]', 90],
  ['#c2f-toolbar-bar [data-c2f-tb-mais]', 52],
  // Barra de edição
  ['#c2f-toolbar-editbar > span[data-c2f-tb-compactar="1"]', 113],
  ['#c2f-toolbar-editbar > button[data-c2f-tb-recolhivel]', 40],
  ['#html-editor-add-btn [data-c2f-tb-compactar]', 66],
  ['#c2f-backups-btn [data-c2f-tb-compactar]', 60],
  ['#c2f-templates-btn [data-c2f-tb-compactar]', 56],
  ['#c2f-tb-view-options [data-c2f-tb-compactar]', 128],
  ['#c2f-page-config-btn [data-c2f-tb-compactar]', 100],
  ['#c2f-ai-btn [data-c2f-tb-compactar]', 90],
  ['#c2f-code-btn [data-c2f-tb-compactar]', 48],
  ['#c2f-toolbar-editbar [data-c2f-tb-mais]', 40],
  ['#c2f-editbar-save', 40],
  ['#c2f-editbar-save [data-c2f-tb-compactar]', 126],
  ['#c2f-editbar-save [data-c2f-tb-expandir]', 42],
  ['#c2f-editbar-cancel', 62],
];
const PADDING = { 'c2f-toolbar-bar': 0, 'c2f-toolbar-editbar': 24 };

let vw = 1280;
const descritores = {};

function visivel(el, bar) {
  for (let n = el; n && n !== bar.parentNode; n = n.parentNode) {
    if (n.nodeType !== 1) continue;
    if (n.hidden || n.hasAttribute('data-c2f-tb-compactado') || n.hasAttribute('data-c2f-tb-recolhido')) return false;
    if (n.hasAttribute('data-c2f-tb-expandir') && !n.hasAttribute('data-c2f-tb-expandido')) return false;
    if (n.style && n.style.display === 'none') return false;
    if (n.classList.contains('hidden') && n.classList.contains('sm:inline') && vw < 640) return false;
    if (n.classList.contains('hidden') && n.classList.contains('md:inline') && vw < 768) return false;
  }
  return true;
}

function larguraConteudo(bar) {
  if (bar.style.display === 'none') return 0;
  let total = PADDING[bar.id] || 0;
  bar.querySelectorAll('[data-tw]').forEach((el) => { if (visivel(el, bar)) total += Number(el.getAttribute('data-tw')); });
  return total;
}

function instalarLayout() {
  for (const prop of ['scrollWidth', 'clientWidth']) {
    descritores[prop] = Object.getOwnPropertyDescriptor(window.HTMLElement.prototype, prop)
      || Object.getOwnPropertyDescriptor(window.Element.prototype, prop);
  }
  Object.defineProperty(window.HTMLElement.prototype, 'clientWidth', {
    configurable: true,
    get() {
      if (!this.hasAttribute || !this.hasAttribute('data-c2f-tb-overflow')) return 0;
      return this.style.display === 'none' ? 0 : vw;
    },
  });
  Object.defineProperty(window.HTMLElement.prototype, 'scrollWidth', {
    configurable: true,
    get() {
      if (!this.hasAttribute || !this.hasAttribute('data-c2f-tb-overflow')) return 0;
      return Math.max(larguraConteudo(this), this.style.display === 'none' ? 0 : vw);
    },
  });
}

function removerLayout() {
  for (const prop of ['scrollWidth', 'clientWidth']) {
    if (descritores[prop]) Object.defineProperty(window.HTMLElement.prototype, prop, descritores[prop]);
    else delete window.HTMLElement.prototype[prop];
  }
}

let postadas;

function montar(lang, largura) {
  vw = largura;
  const html = template(lang)
    .replace(/<style>[\s\S]*?<\/style>/, '')
    .replace('<!-- menu -->', MENU_MODULOS)
    .replace(/#page_id#/g, 'pagina-teste')
    .replace(/#[a-z_]+#/g, '/x/')
    .replace(/@\[\[[^\]]+\]\]@/g, 'Otavio Serra');
  document.body.innerHTML = html;
  LARGURAS.forEach(([sel, w]) => document.querySelectorAll(sel).forEach((el) => el.setAttribute('data-tw', String(w))));
  postadas = [];
  window.parent.postMessage = (msg) => { postadas.push(msg); };
  vm.runInThisContext(readFileSync(ARQ_JS, 'utf8'), { filename: 'dashboard.iframe-toolbar.js' });
}

const $ = (s) => document.querySelector(s);
const bar = () => $('#c2f-toolbar-bar');
const editbar = () => $('#c2f-toolbar-editbar');
const semScroll = (b) => b.scrollWidth <= b.clientWidth;
const recolhidosIds = (b) => Array.from(b.querySelectorAll('[data-c2f-tb-recolhido]')).map((el) => el.id || el.getAttribute('title'));
const maisDe = (b) => b.querySelector('[data-c2f-tb-mais]');
const botaoMais = (b) => b.querySelector('[data-c2f-tb-mais-botao]');
const menuMais = (b) => b.querySelector('[data-c2f-tb-mais-menu]');

function redimensionar(largura) {
  vw = largura;
  window.dispatchEvent(new window.Event('resize'));
}

function entrarEdicao() {
  $('#c2f-toolbar-edit').click();
  expect(editbar().style.display).toBe('flex');
}

function clicar(el) { el.dispatchEvent(new window.MouseEvent('click', { bubbles: true, cancelable: true, detail: 1 })); }

beforeEach(() => { instalarLayout(); });
afterEach(() => { removerLayout(); document.body.innerHTML = ''; });

describe.each(['pt-br', 'en'])('REQ-363 — template %s: marcação do overflow', (lang) => {
  it('as duas barras têm o "•••" acessível e escondido por padrão', () => {
    montar(lang, 1280);
    for (const b of [bar(), editbar()]) {
      expect(b.hasAttribute('data-c2f-tb-overflow')).toBe(true);
      const botao = botaoMais(b);
      const menu = menuMais(b);
      expect(botao.getAttribute('aria-haspopup')).toBe('menu');
      expect(botao.getAttribute('aria-expanded')).toBe('false');
      expect(botao.getAttribute('aria-controls')).toBe(menu.id);
      expect(botao.getAttribute('aria-label')).toBeTruthy();
      expect(menu.getAttribute('role')).toBe('menu');
      expect(menu.hidden).toBe(true);
      expect(maisDe(b).hidden).toBe(true);
    }
  });

  it('toda ferramenta da barra de edição é recolhível com rótulo completo', () => {
    montar(lang, 1280);
    const ferramentas = editbar().querySelectorAll('button[data-c2f-tb-recolhivel]');
    expect(ferramentas.length).toBe(12);
    ferramentas.forEach((f) => expect((f.getAttribute('data-c2f-tb-rotulo') || '').length).toBeGreaterThan(2));
    // Salvar/Sair nunca vão para o menu.
    expect($('#c2f-editbar-save').hasAttribute('data-c2f-tb-recolhivel')).toBe(false);
    expect($('#c2f-editbar-cancel').hasAttribute('data-c2f-tb-recolhivel')).toBe(false);
  });

  it('o botão Assistente IA tem aria-label (REQ-366 §2.3.4)', () => {
    montar(lang, 1280);
    expect($('#c2f-ai-btn').getAttribute('aria-label')).toBe($('#c2f-ai-btn').getAttribute('title'));
  });
});

describe('REQ-363 — barra principal (30px)', () => {
  it('em 1280px nada é compactado nem recolhido (CA-3)', () => {
    montar('pt-br', 1280);
    expect(semScroll(bar())).toBe(true);
    expect(bar().querySelectorAll('[data-c2f-tb-compactado]').length).toBe(0);
    expect(recolhidosIds(bar())).toEqual([]);
    expect(maisDe(bar()).hidden).toBe(true);
  });

  it.each([393, 375])('em %ipx compacta só os rótulos necessários e não rola (CA-1)', (largura) => {
    montar('pt-br', largura);
    expect(semScroll(bar())).toBe(true);
    expect(recolhidosIds(bar())).toEqual([]);
    // A marca perde o texto primeiro; o rótulo "Página" é o último a sair.
    expect($('#c2f-toolbar-bar > a [data-c2f-tb-compactar]').hasAttribute('data-c2f-tb-compactado')).toBe(true);
    expect($('#c2f-page-dropdown-btn [data-c2f-tb-compactar]').hasAttribute('data-c2f-tb-compactado')).toBe(false);
  });

  it('largura extrema: recolhe Usuário antes de Página no "•••", na ordem visual', () => {
    // 255 compactado + 52 do "•••" = 307; sem Usuário (60) = 247 <= 250.
    montar('pt-br', 250);
    expect(semScroll(bar())).toBe(true);
    expect(recolhidosIds(bar())).toEqual(['c2f-user-dropdown']);
    redimensionar(200);
    expect(semScroll(bar())).toBe(true);
    expect(recolhidosIds(bar())).toEqual(['c2f-page-dropdown', 'c2f-user-dropdown']);
    expect(maisDe(bar()).hidden).toBe(false);
    expect(bar().querySelector('[data-c2f-tb-mais-contagem]').textContent).toBe('2');
  });

  it('volta ao estado completo ao alargar (sem estado preso)', () => {
    montar('pt-br', 200);
    redimensionar(1280);
    expect(recolhidosIds(bar())).toEqual([]);
    expect(bar().querySelectorAll('[data-c2f-tb-compactado]').length).toBe(0);
    expect(maisDe(bar()).hidden).toBe(true);
  });

  it('menu do "•••" lista as ações dos dropdowns recolhidos e "Editar Página" entra na edição', () => {
    montar('pt-br', 200);
    clicar(botaoMais(bar()));
    const menu = menuMais(bar());
    expect(menu.hidden).toBe(false);
    const grupos = Array.from(menu.querySelectorAll('.c2f-tb-mais-grupo')).map((g) => g.textContent.replace(/\s+/g, ' ').trim()); // REQ-364: o grupo pode levar o avatar
    expect(grupos).toEqual(['Página', 'Usuário']);
    const itens = Array.from(menu.querySelectorAll('.c2f-tb-mais-item'));
    // Cada item tem ícone + rótulo completo.
    itens.forEach((it) => { expect(it.querySelector('svg')).toBeTruthy(); expect(it.textContent.trim().length).toBeGreaterThan(2); });
    const editar = itens.find((it) => it.textContent.trim() === 'Editar Página');
    clicar(editar);
    expect(menu.hidden).toBe(true);
    expect(editbar().style.display).toBe('flex');
    expect(postadas.some((m) => m && m.type === 'c2f-toolbar:edit-start' && m.page_id === 'pagina-teste')).toBe(true);
    // Links continuam links com target _parent (navegação nativa).
    const perfil = itens.find((it) => it.tagName === 'A' && /perfil-usuario/.test(it.getAttribute('href')));
    expect(perfil.getAttribute('target')).toBe('_parent');
  });
});

describe('REQ-363 — barra do modo Editar Página (44px)', () => {
  it('em 1280px fica sem scroll recolhendo nada (CA-3) e só compactando o necessário', () => {
    montar('pt-br', 1280);
    entrarEdicao();
    expect(semScroll(editbar())).toBe(true);
    expect(recolhidosIds(editbar())).toEqual([]);
    expect(maisDe(editbar()).hidden).toBe(true);
    // Salvar mantém o rótulo longo no desktop.
    expect($('#c2f-editbar-save [data-c2f-tb-compactar]').hasAttribute('data-c2f-tb-compactado')).toBe(false);
  });

  it.each([393, 375])('em %ipx não rola; Salvar/Sair visíveis; menos prioritários no "•••" (CA-2)', (largura) => {
    montar('pt-br', largura);
    entrarEdicao();
    expect(semScroll(editbar())).toBe(true);
    expect(maisDe(editbar()).hidden).toBe(false);
    expect($('#c2f-editbar-save').hasAttribute('data-c2f-tb-recolhido')).toBe(false);
    expect($('#c2f-editbar-cancel').hasAttribute('data-c2f-tb-recolhido')).toBe(false);
    // Versão compacta de Salvar abaixo de 480px.
    expect($('#c2f-editbar-save [data-c2f-tb-expandir]').hasAttribute('data-c2f-tb-expandido')).toBe(true);
    // Desfazer (prioridade mais alta) fica na barra; modos de tela (mais baixa) saem primeiro.
    expect($('#html-editor-undo-btn').hasAttribute('data-c2f-tb-recolhido')).toBe(false);
    const recolhidos = recolhidosIds(editbar());
    expect(recolhidos).toEqual(expect.arrayContaining(['Desktop', 'Tablet', 'Mobile', 'c2f-code-btn']));
  });

  it('sem edição a barra oculta não recolhe nada; sair da edição fecha o menu', () => {
    montar('pt-br', 393);
    expect(recolhidosIds(editbar())).toEqual([]);
    entrarEdicao();
    clicar(botaoMais(editbar()));
    expect(menuMais(editbar()).hidden).toBe(false);
    clicar($('#c2f-editbar-cancel'));
    expect(menuMais(editbar()).hidden).toBe(true);
    expect(postadas.some((m) => m && m.type === 'c2f-toolbar:edit-cancel')).toBe(true);
  });
});

describe('REQ-363 — menu "•••": abrir/fechar acessível', () => {
  beforeEach(() => { montar('pt-br', 393); entrarEdicao(); });

  it('aria-expanded acompanha; clique fora fecha', () => {
    const botao = botaoMais(editbar());
    clicar(botao);
    expect(botao.getAttribute('aria-expanded')).toBe('true');
    expect(menuMais(editbar()).hidden).toBe(false);
    clicar(document.body);
    expect(botao.getAttribute('aria-expanded')).toBe('false');
    expect(menuMais(editbar()).hidden).toBe(true);
  });

  it('clicar de novo no "•••" fecha (toggle)', () => {
    const botao = botaoMais(editbar());
    clicar(botao);
    clicar(botao);
    expect(menuMais(editbar()).hidden).toBe(true);
  });

  it('Escape fecha e devolve o foco ao "•••"; setas percorrem os itens', () => {
    const botao = botaoMais(editbar());
    clicar(botao);
    const itens = Array.from(menuMais(editbar()).querySelectorAll('.c2f-tb-mais-item'));
    itens[0].focus();
    document.dispatchEvent(new window.KeyboardEvent('keydown', { key: 'ArrowDown', bubbles: true }));
    expect(document.activeElement).toBe(itens[1]);
    document.dispatchEvent(new window.KeyboardEvent('keydown', { key: 'ArrowUp', bubbles: true }));
    expect(document.activeElement).toBe(itens[0]);
    document.dispatchEvent(new window.KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
    expect(menuMais(editbar()).hidden).toBe(true);
    expect(document.activeElement).toBe(botao);
  });

  it('abrir o "•••" de uma barra fecha o da outra e os dropdowns por hover', () => {
    redimensionar(200);
    clicar(botaoMais(editbar()));
    expect(menuMais(editbar()).hidden).toBe(false);
    clicar(botaoMais(bar()));
    expect(menuMais(bar()).hidden).toBe(false);
    expect(menuMais(editbar()).hidden).toBe(true);
  });
});

describe('REQ-363 — proxies preservam handlers e postMessage', () => {
  beforeEach(() => { montar('pt-br', 393); entrarEdicao(); postadas.length = 0; });

  function item(rotulo) {
    clicar(botaoMais(editbar()));
    return Array.from(menuMais(editbar()).querySelectorAll('.c2f-tb-mais-item'))
      .find((it) => it.textContent.trim() === rotulo);
  }

  it('Código dispara c2f-toolbar:edit-code com coordenadas do "•••" (não 0,0)', () => {
    const rect = { left: 210, right: 250, top: 31, bottom: 71, width: 40, height: 40, x: 210, y: 31 };
    botaoMais(editbar()).getBoundingClientRect = () => rect;
    clicar(item('Código da página'));
    const msg = postadas.find((m) => m && m.type === 'c2f-toolbar:edit-code');
    expect(msg).toMatchObject({ x: 210, y: 71, page_id: 'pagina-teste' });
    expect(menuMais(editbar()).hidden).toBe(true);
  });

  it('modos de tela: estado ativo aparece no menu e no indicador do "•••"', () => {
    const mobile = item('Visualizar em Celular');
    expect(mobile.getAttribute('role')).toBe('menuitemradio');
    expect(mobile.getAttribute('aria-checked')).toBe('false');
    const desktop = Array.from(menuMais(editbar()).querySelectorAll('.c2f-tb-mais-item'))
      .find((it) => it.textContent.trim() === 'Visualizar em Desktop');
    expect(desktop.getAttribute('aria-checked')).toBe('true');
    // Desktop é o padrão: sem indicador.
    expect(botaoMais(editbar()).hasAttribute('data-c2f-tb-ativo')).toBe(false);
    clicar(mobile);
    expect(postadas).toContainEqual({ type: 'c2f-toolbar:edit-screen', width: '375px' });
    expect($('.screenPagina[data-width="375px"]').classList.contains('active')).toBe(true);
    expect(botaoMais(editbar()).hasAttribute('data-c2f-tb-ativo')).toBe(true);
    expect(item('Visualizar em Celular').getAttribute('aria-checked')).toBe('true');
  });

  it('cada ferramenta recolhida publica o MESMO tipo de mensagem do botão original', () => {
    const esperado = {
      'Backups': 'c2f-toolbar:edit-backups',
      'Opções de Exibição': 'c2f-toolbar:edit-view-options',
      'Modelos de sessão': 'c2f-toolbar:edit-templates',
    };
    for (const [rotulo, tipo] of Object.entries(esperado)) {
      const it = item(rotulo);
      if (!it) continue; // ficou visível na barra nesta largura
      clicar(it);
      expect(postadas.some((m) => m && m.type === tipo)).toBe(true);
    }
    expect(postadas.some((m) => m && m.type === 'c2f-toolbar:edit-view-options')).toBe(true);
  });

  it('botões que continuam na barra seguem com as próprias coordenadas', () => {
    const undo = $('#html-editor-undo-btn');
    expect(undo.hasAttribute('data-c2f-tb-recolhido')).toBe(false);
    clicar(undo);
    expect(postadas).toContainEqual({ type: 'c2f-toolbar:edit-undo' });
  });
});

describe('REQ-363 — pushHeight integra o menu "•••"', () => {
  it('abrir amplia o iframe até o fim do menu (+8) e fechar restaura a altura', () => {
    montar('pt-br', 393);
    const root = $('#c2f-toolbar-root');
    root.getBoundingClientRect = () => ({ top: 0, left: 0, right: 393, bottom: 74, width: 393, height: 74 });
    entrarEdicao();
    const menu = menuMais(editbar());
    menu.getBoundingClientRect = () => ({ top: 74, left: 150, right: 380, bottom: 520, width: 230, height: 446 });
    postadas.length = 0;
    clicar(botaoMais(editbar()));
    expect(postadas.filter((m) => m && m.type === 'c2f-toolbar:resize').pop()).toEqual({ type: 'c2f-toolbar:resize', height: 528, offset: 74 });
    clicar(document.body);
    expect(postadas.filter((m) => m && m.type === 'c2f-toolbar:resize').pop()).toEqual({ type: 'c2f-toolbar:resize', height: 74, offset: 74 });
  });
});

describe('REQ-364 CA-2 — avatar repassado pelo host ao iframe da Editbar', () => {
  // O `montar` só troca marcadores sem hífen: o src do template fica literal (o PHP o preenche no runtime).
  const INICIAL = '#c2f-avatar-url#';
  const URL_NOVA = () => window.location.origin + '/contents/avatares/u7-' + 'a'.repeat(32) + '.webp';
  const avisar = (data, extra = {}) => window.dispatchEvent(new window.MessageEvent('message', {
    data, origin: window.location.origin, source: window.parent, ...extra,
  }));
  const fotos = () => Array.from(document.querySelectorAll('[data-c2f-avatar]')).map((s) => {
    const img = s.querySelector('[data-c2f-avatar-img]');
    return img ? img.getAttribute('src') : null;
  });

  it('aplica no botão e no cabeçalho do dropdown, sem mexer nos atributos do overflow', () => {
    montar('pt-br', 1280);
    expect(fotos()).toEqual([INICIAL, INICIAL]);
    avisar({ type: 'c2f-toolbar:avatar', url: URL_NOVA(), origem: 'arquivo' });
    expect(fotos()).toEqual([URL_NOVA(), URL_NOVA()]);
    const img = $('#c2f-user-dropdown-btn [data-c2f-avatar-img]');
    expect(img.getAttribute('data-avatar-origem')).toBe('arquivo');
    expect(img.getAttribute('alt')).toBe('');
    const dd = $('#c2f-user-dropdown');
    expect(dd.hasAttribute('data-c2f-tb-recolhivel')).toBe(true);
    expect(dd.getAttribute('data-c2f-tb-prioridade')).toBe('40');
    expect($('#c2f-user-dropdown-btn [data-c2f-tb-compactar="2"]')).toBeTruthy();
  });

  it('remover (url vazia) volta ao ícone; imagem que falha sai em silêncio', () => {
    montar('pt-br', 1280);
    avisar({ type: 'c2f-toolbar:avatar', url: '', origem: 'nenhum' });
    expect(fotos()).toEqual([null, null]);
    avisar({ type: 'c2f-toolbar:avatar', url: 'https://www.gravatar.com/avatar/abc?s=160&d=404', origem: 'gravatar' });
    const img = $('#c2f-user-dropdown-btn [data-c2f-avatar-img]');
    expect(img.getAttribute('data-avatar-origem')).toBe('gravatar');
    img.dispatchEvent(new window.Event('error'));
    expect($('#c2f-user-dropdown-btn [data-c2f-avatar-img]')).toBeNull();
    expect($('#c2f-user-dropdown-btn svg')).toBeTruthy();
  });

  it('ignora origem estranha, remetente que não é o host, tipo errado e URL externa', () => {
    montar('pt-br', 1280);
    avisar({ type: 'c2f-toolbar:avatar', url: URL_NOVA() }, { origin: 'https://evil.example' });
    avisar({ type: 'c2f-toolbar:avatar', url: URL_NOVA() }, { source: null });
    avisar({ type: 'c2f-toolbar:outro', url: URL_NOVA() });
    avisar(JSON.stringify({ type: 'c2f-toolbar:avatar', url: URL_NOVA() }));
    expect(fotos()).toEqual([INICIAL, INICIAL]);
    // URL fora da origem e fora do Gravatar oficial: não vira <img> (cai no ícone).
    avisar({ type: 'c2f-toolbar:avatar', url: 'https://evil.example/a.png', origem: 'arquivo' });
    expect(fotos()).toEqual([null, null]);
    avisar({ type: 'c2f-toolbar:avatar', url: 'javascript:alert(1)', origem: 'arquivo' });
    expect(fotos()).toEqual([null, null]);
  });

  it('o grupo "Usuário" do "•••" mostra o avatar e acompanha a troca com o menu aberto', () => {
    montar('pt-br', 250);
    expect(recolhidosIds(bar())).toEqual(['c2f-user-dropdown']);
    clicar(botaoMais(bar()));
    const grupo = Array.from(menuMais(bar()).querySelectorAll('.c2f-tb-mais-grupo')).find((g) => g.textContent === 'Usuário');
    expect(grupo.querySelector('[data-c2f-avatar] [data-c2f-avatar-img]').getAttribute('src')).toBe(INICIAL);
    avisar({ type: 'c2f-toolbar:avatar', url: URL_NOVA(), origem: 'arquivo' });
    expect(grupo.querySelector('[data-c2f-avatar] [data-c2f-avatar-img]').getAttribute('src')).toBe(URL_NOVA());
    // Reaberto, a cópia nasce do botão já atualizado.
    clicar(botaoMais(bar()));
    clicar(botaoMais(bar()));
    const novo = Array.from(menuMais(bar()).querySelectorAll('.c2f-tb-mais-grupo')).find((g) => g.textContent === 'Usuário');
    expect(novo.querySelector('[data-c2f-avatar-img]').getAttribute('src')).toBe(URL_NOVA());
  });
});

describe('REQ-364 CA-2 — host repassa c2f:avatar-atualizado ao iframe', () => {
  it('posta c2f-toolbar:avatar só para a própria origem, com url e origem', () => {
    document.body.innerHTML = '<div id="c2f-site-toolbar"></div>';
    const enviadas = [];
    Object.defineProperty($('#c2f-site-toolbar'), 'contentWindow', {
      configurable: true, value: { postMessage: (msg, alvo) => enviadas.push([msg, alvo]) },
    });
    (0, eval)(readFileSync(resolve(RAIZ, 'gestor/modulos/dashboard/dashboard.toolbar.js'), 'utf8'));
    document.dispatchEvent(new window.CustomEvent('c2f:avatar-atualizado', { detail: { url: '/contents/a.webp', origem: 'arquivo', personalizada: true } }));
    document.dispatchEvent(new window.CustomEvent('c2f:avatar-atualizado', { detail: null }));
    expect(enviadas).toEqual([
      [{ type: 'c2f-toolbar:avatar', url: '/contents/a.webp', origem: 'arquivo' }, window.location.origin],
      [{ type: 'c2f-toolbar:avatar', url: '', origem: 'nenhum' }, window.location.origin],
    ]);
  });
});
