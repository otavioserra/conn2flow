import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import vm from 'node:vm';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { installJQueryStub } from './helpers/jquery-stub.js';

/**
 * REQ-357 (BATCH-367) — modais compartilhados do core em <dialog> nativo UI 3.0.
 *
 * Editor HTML (edição de elemento), editor visual, os 2 prompts da IA, o seletor `iframePagina` e o renomear
 * seção deixaram de ser `.ui.modal`. Quem chama continua com a API antiga (`$(…).modal()`, `.dimmer()`,
 * seletores `.ui.modal.iframePagina` dos módulos de projeto): o adaptador do controles.js leva tudo ao
 * <dialog>. Aqui se exercita o comportamento: abrir com showModal(), fechar por Esc, fundo e botões,
 * callbacks do Fomantic, seleção única (postMessage) e múltipla (galeria), e os prompts da IA.
 */

const raiz = process.cwd();
const ler = (arquivo) => readFileSync(resolve(raiz, arquivo), 'utf8');
const espera = () => new Promise((r) => setTimeout(r, 0));

// ----------------------------------------------------------------- navegador: `:modal` e Esc

// happy-dom não implementa `:modal`: emula a pseudo-classe para quem abriu com showModal().
const protoDialogo = window.HTMLDialogElement.prototype;
const original = { showModal: protoDialogo.showModal, close: protoDialogo.close };
const matchesOriginal = window.Element.prototype.matches;
beforeEach(() => {
  protoDialogo.showModal = function () { this.c2fTesteModal = true; return original.showModal.call(this); };
  protoDialogo.close = function (...args) { this.c2fTesteModal = false; return original.close.apply(this, args); };
  protoDialogo.matches = function (sel) { return sel === ':modal' ? !!(this.open && this.c2fTesteModal) : matchesOriginal.call(this, sel); };
});
afterEach(() => {
  protoDialogo.showModal = original.showModal;
  protoDialogo.close = original.close;
  delete protoDialogo.matches;
  delete window.c2fControles;
  delete window.galleries_imagepick;
  document.documentElement.classList.remove('c2fc-sem-fomantic');
});

const ehModal = (d) => d.matches(':modal');

/** O que o navegador faz no Esc sobre um <dialog> modal: `cancel` cancelável e, se ninguém segurar, close(). */
function esc(d) {
  const ev = new Event('cancel', { cancelable: true });
  if (d.dispatchEvent(ev)) d.close();
}

/** Gesto no fundo (fora da caixa), como o REQ-308 lê: começa e termina no próprio <dialog>, fora do retângulo. */
function cliqueNoFundo(d) {
  d.getBoundingClientRect = () => ({ left: 100, top: 100, right: 300, bottom: 300, width: 200, height: 200 });
  d.dispatchEvent(new MouseEvent('pointerdown', { bubbles: true, clientX: 20, clientY: 20 }));
  d.dispatchEvent(new MouseEvent('click', { bubbles: true, clientX: 20, clientY: 20 }));
}

// ----------------------------------------------------------------- jQuery mínimo (com `$.find`)

/**
 * Coleção com o que o core usa. Método desconhecido devolve a própria coleção (o código de módulo
 * encadeia chamadas de plugins que não importam aqui). `$.find` é por onde o jQuery real resolve
 * seletores: é nele que o adaptador traduz `.ui.modal.iframePagina`.
 */
function jQueryMinimo() {
  const dados = new WeakMap();
  function Colecao(els) { els.forEach((e, i) => { this[i] = e; }); this.length = els.length; }
  const embrulhar = (c) => new Proxy(c, {
    get(alvo, prop, receptor) {
      if (typeof prop === 'symbol' || prop in alvo) return Reflect.get(alvo, prop, receptor);
      if (/^\d+$/.test(prop)) return undefined;
      return function () { return receptor; };
    }
  });
  function $(x, ctx) {
    if (typeof x === 'function') { x(); return embrulhar(new Colecao([document])); }
    if (x && x.jquery) return x;
    if (typeof x === 'string') {
      const t = x.trim();
      if (t.startsWith('<')) {
        const tpl = document.createElement('template');
        tpl.innerHTML = t;
        return embrulhar(new Colecao(Array.from(tpl.content.children)));
      }
      return embrulhar(new Colecao($.find(x, ctx)));
    }
    return embrulhar(new Colecao(x && (x.nodeType || x === window) ? [x] : Array.from(x || [])));
  }
  $.find = (sel, ctx) => { try { return Array.from((ctx || document).querySelectorAll(sel)); } catch (e) { return []; } };
  $.fn = Colecao.prototype;
  const fn = $.fn;
  fn.jquery = 'minimo';
  fn.ready = function (f) { f(); return this; };
  fn.each = function (f) { for (let i = 0; i < this.length; i++) f.call(this[i], i, this[i]); return this; };
  fn.get = function (i) { return i === undefined ? Array.from({ length: this.length }, (_, k) => this[k]) : this[i]; };
  fn.eq = function (i) { return $(this[i] ? [this[i]] : []); };
  fn.find = function (sel) { const r = []; this.each(function () { r.push(...$.find(sel, this)); }); return $(r); };
  fn.closest = function (sel) { const r = []; this.each(function () { const c = this.closest && this.closest(sel); if (c && !r.includes(c)) r.push(c); }); return $(r); };
  fn.on = function (eventos, sel, f) {
    if (typeof sel === 'function') { f = sel; sel = null; }
    String(eventos).split(/\s+/).filter(Boolean).forEach((nome) => this.each(function () {
      const el = this;
      el.addEventListener(nome, (ev) => {
        if (!sel) { f.call(el, ev, ev.detail); return; }
        const alvo = ev.target && ev.target.closest ? ev.target.closest(sel) : null;
        if (alvo && (el === document || el.contains(alvo))) f.call(alvo, ev, ev.detail);
      });
    }));
    return this;
  };
  fn.val = function (v) { if (v === undefined) return this[0] ? this[0].value : undefined; return this.each(function () { this.value = v; }); };
  fn.html = function (v) { if (v === undefined) return this[0] ? this[0].innerHTML : ''; return this.each(function () { this.innerHTML = v; }); };
  fn.text = function (v) { if (v === undefined) return this[0] ? this[0].textContent : ''; return this.each(function () { this.textContent = v; }); };
  fn.attr = function (n, v) { if (v === undefined) return this[0] ? this[0].getAttribute(n) : undefined; return this.each(function () { this.setAttribute(n, v); }); };
  fn.addClass = function (c) { return this.each(function () { this.classList.add(...String(c).split(/\s+/).filter(Boolean)); }); };
  fn.removeClass = function (c) { return this.each(function () { this.classList.remove(...String(c).split(/\s+/).filter(Boolean)); }); };
  fn.hasClass = function (c) { return !!(this[0] && this[0].classList.contains(c)); };
  fn.append = function (x) {
    return this.each(function () {
      if (typeof x === 'string') this.insertAdjacentHTML('beforeend', x);
      else if (x && x.jquery) for (let i = 0; i < x.length; i++) this.appendChild(x[i]);
      else if (x && x.nodeType) this.appendChild(x);
    });
  };
  fn.data = function (n, v) {
    const el = this[0];
    if (!el) return v === undefined ? undefined : this;
    const mapa = dados.get(el) || {};
    if (v === undefined) return n in mapa ? mapa[n] : el.getAttribute('data-' + n) ?? undefined;
    mapa[n] = v; dados.set(el, mapa); return this;
  };
  fn.empty = function () { return this.each(function () { this.innerHTML = ''; }); };
  fn.remove = function () { return this.each(function () { this.remove(); }); };
  fn.trigger = function (nome) { return this.each(function () { this.dispatchEvent(new Event(nome, { bubbles: true })); }); };
  $.extend = (...objs) => Object.assign(...(typeof objs[0] === 'boolean' ? objs.slice(1) : objs));
  $.ajax = vi.fn();
  window.$ = window.jQuery = $;
  return $;
}

function carregarControles() {
  delete window.c2fControles;
  vm.runInThisContext(ler('gestor/assets/interface/controles.js'), { filename: 'controles.js' });
  return window.c2fControles;
}

/** HTML do componente como o PHP entrega (marcadores do interface.php trocados). */
function componente(lang, id) {
  return ler(`gestor/resources/${lang}/components/${id}/${id}.html`)
    .replace('#titulo#', '').replace('#cancelar#', lang === 'en' ? 'Cancel' : 'Cancelar').replace('#fechar#', lang === 'en' ? 'Close' : 'Fechar');
}

function montar(html) {
  const caixa = document.createElement('div');
  caixa.innerHTML = html;
  document.body.appendChild(caixa);
  return caixa;
}

// =================================================================== 1. marcação dos componentes

const COMPONENTES = {
  'html-editor-modal': ['#html-editor-modal', 'large'],
  'html-editor-visual-modal': ['dialog.previsualizar', 'fullscreen'],
  'ia-prompt-modais': ['dialog.ai-prompt-save-modal', 'tiny', 'dialog.ai-prompt-del-modal'],
  'interface-iframe-modal': ['dialog.iframePagina', 'fullscreen'],
  'html-editor-page-modification': ['dialog.page-modification-rename-modal', 'tiny'],
};

describe('REQ-357: componentes compartilhados sem `.ui.modal`', () => {
  for (const lang of ['pt-br', 'en']) {
    for (const [base, [seletor, tamanho, outro]] of Object.entries(COMPONENTES)) {
      for (const id of [base, base + '-tailwind']) {
        it(`${lang}/${id}: <dialog data-c2f-dialogo> com título rotulado e nenhum .ui.modal`, () => {
          const caixa = montar(componente(lang, id));
          expect(caixa.querySelectorAll('.ui.modal, .modal.ui')).toHaveLength(0);
          [seletor, outro].filter(Boolean).forEach((s) => {
            const d = caixa.querySelector(s);
            expect(d, s).toBeTruthy();
            expect(d.tagName).toBe('DIALOG');
            expect(d.getAttribute('data-c2f-dialogo')).toBe(tamanho);
            expect(d.classList.contains('hidden')).toBe(false);
            const titulo = document.getElementById(d.getAttribute('aria-labelledby'));
            expect(titulo && d.contains(titulo)).toBe(true);
            // O título do seletor de arquivos vem de quem o abre (JS); os demais já nascem com texto.
            if (base !== 'interface-iframe-modal') expect(titulo.textContent.trim().length).toBeGreaterThan(0);
            expect(d.open).toBe(false);
          });
          if (base === 'interface-iframe-modal') {
            const d = caixa.querySelector(seletor);
            expect(d.querySelector('.ui.dimmer')).toBeNull();
            // Carregamento com a classe-gancho `dimmer` do contrato da variante (sem `ui`: nada de estilo Fomantic).
            const carregando = Array.from(d.children).find((c) => c.hasAttribute('data-c2f-dialogo-carregando'));
            expect(carregando && carregando.classList.contains('dimmer') && !carregando.classList.contains('ui')).toBe(true);
            expect(d.querySelector('.cancel.button').textContent).toBe(lang === 'en' ? 'Cancel' : 'Cancelar');
            expect(d.querySelector('.close').getAttribute('aria-label')).toBe(lang === 'en' ? 'Close' : 'Fechar');
            expect(d.querySelector('.iframe-container iframe')).toBeTruthy();
            expect(caixa.innerHTML).not.toMatch(/#(titulo|cancelar|fechar)#/);
          }
        });
      }
    }
  }
});

// =================================================================== 2. adaptador `$.fn.modal` -> <dialog>

describe('REQ-357: adaptador do controles.js (API antiga do modal sobre o <dialog>)', () => {
  function abrirPrompt(config) {
    const $ = jQueryMinimo();
    carregarControles();
    montar(componente('pt-br', 'ia-prompt-modais-tailwind'));
    const d = document.querySelector('dialog.ai-prompt-save-modal');
    if (config) $('.ai-prompt-save-modal').modal(config);
    $('.ai-prompt-save-modal').modal('show');
    return { $, d };
  }

  it('show abre com showModal (top layer, um fundo só) e Esc fecha chamando onHide e onHidden', () => {
    const ordem = [];
    const { $, d } = abrirPrompt({ onShow: () => ordem.push('show'), onVisible: () => ordem.push('visible'), onHide: () => ordem.push('hide'), onHidden: () => ordem.push('hidden') });
    expect(d.open).toBe(true);
    expect(ehModal(d)).toBe(true);
    expect($('.ai-prompt-save-modal').modal('is active')).toBe(true);
    expect(document.querySelector('.c2fc-overlay')).toBeNull();
    esc(d);
    expect(d.open).toBe(false);
    expect($('.ai-prompt-save-modal').modal('is active')).toBe(false);
    expect(ordem).toEqual(['show', 'visible', 'hide', 'hidden']);
  });

  it('clique no fundo fecha; `closable: false` segura Esc e fundo, mas o Cancelar fecha', () => {
    let { d } = abrirPrompt();
    cliqueNoFundo(d);
    expect(d.open).toBe(false);
    document.body.innerHTML = '';
    ({ d } = abrirPrompt({ closable: false }));
    esc(d);
    expect(d.open).toBe(true);
    cliqueNoFundo(d);
    expect(d.open).toBe(true);
    d.querySelector('.actions .deny').click();
    expect(d.open).toBe(false);
  });

  it('onApprove que devolve false mantém aberto; onHide false segura o Esc; onDeny recebe o botão', () => {
    let aprovar = false;
    let ocultar = false;
    const negados = [];
    const { d } = abrirPrompt({ onApprove: () => aprovar, onHide: () => ocultar, onDeny: ($b) => { negados.push($b[0]); } });
    d.querySelector('.actions .approve').click();
    expect(d.open).toBe(true);
    esc(d);
    expect(d.open).toBe(true);
    ocultar = true;
    aprovar = true;
    d.querySelector('.actions .approve').click();
    expect(d.open).toBe(false);
    window.jQuery('.ai-prompt-save-modal').modal('show');
    d.querySelector('.actions .deny').click();
    expect(negados).toEqual([d.querySelector('.actions .deny')]);
    expect(d.open).toBe(false);
  });

  it('o X (`.close`) fecha; toggle alterna; setting lê e grava', () => {
    const { $, d } = abrirPrompt();
    d.querySelector('.close').click();
    expect(d.open).toBe(false);
    $('.ai-prompt-save-modal').modal('toggle');
    expect(d.open).toBe(true);
    $('.ai-prompt-save-modal').modal('toggle');
    expect(d.open).toBe(false);
    $('.ai-prompt-save-modal').modal('setting', 'closable', false);
    expect($('.ai-prompt-save-modal').modal('setting', 'closable')).toBe(false);
  });

  it('com o Fomantic na página: o <dialog> vai ao nativo e o `.ui.modal` de outro módulo segue no Fomantic', () => {
    const $ = jQueryMinimo();
    const fomantic = vi.fn(function () { return this; });
    $.fn.dropdown = function () { return this; };
    $.fn.modal = fomantic;
    $.fn.modal.settings = { name: 'Modal' };
    carregarControles();
    expect(window.c2fControles.ponteAtiva).toBeUndefined();
    expect($.fn.modal.settings).toEqual({ name: 'Modal' });
    montar(componente('pt-br', 'ia-prompt-modais') + '<div class="ui modal legado"></div>');
    $('.ai-prompt-del-modal, .legado').modal('show');
    expect(document.querySelector('dialog.ai-prompt-del-modal').open).toBe(true);
    expect(fomantic).toHaveBeenCalledTimes(1);
    expect(Array.from(fomantic.mock.contexts[0])).toEqual([document.querySelector('.legado')]);
  });

  it('seletores antigos dos módulos de projeto (`.ui.modal.iframePagina`) acham o <dialog>; os demais não mudam', () => {
    const $ = jQueryMinimo();
    const c = carregarControles();
    montar(componente('pt-br', 'interface-iframe-modal-tailwind') + '<div class="ui modal outro"></div>');
    const d = document.querySelector('dialog.iframePagina');
    expect($('.ui.modal.iframePagina')[0]).toBe(d);
    expect($('.modal.iframePagina iframe')[0]).toBe(d.querySelector('iframe'));
    expect($('body').find('.ui.modal.iframePagina .header')[0]).toBe(d.querySelector('.header'));
    expect($('.ui.modal.outro')).toHaveLength(1);
    expect(c.seletorDialogo('.ui.modal.alerta, .ui.modal.iframePagina > .cancel')).toBe('.ui.modal.alerta, .iframePagina > .cancel');
    // E pelo seletor antigo o modal abre, carrega e fecha como antes (catalog-3d, presentations).
    $('.ui.modal.iframePagina').dimmer('show').modal('show');
    expect(d.open).toBe(true);
    expect(d.querySelector('[data-c2f-dialogo-carregando]').classList.contains('active')).toBe(true);
    $('.ui.modal.iframePagina').dimmer('hide');
    expect(d.querySelector('[data-c2f-dialogo-carregando]').classList.contains('active')).toBe(false);
    $('.ui.modal.iframePagina').modal('hide');
    expect(d.open).toBe(false);
  });

  it('o <dialog> guardado num pai escondido vai ao <body> ao abrir (renomear seção do editor)', () => {
    const $ = jQueryMinimo();
    carregarControles();
    montar('<div class="hidden">' + componente('pt-br', 'html-editor-page-modification-tailwind') + '</div>');
    const d = document.querySelector('dialog.page-modification-rename-modal');
    let renomeado = null;
    $('.page-modification-rename-modal').modal({ closable: false, onApprove: () => { renomeado = d.querySelector('input').value; } }).modal('show');
    expect(d.parentNode).toBe(document.body);
    expect(ehModal(d)).toBe(true);
    esc(d);
    expect(d.open).toBe(true);
    d.querySelector('input').value = 'Hero';
    d.querySelector('.actions .approve').click();
    expect(renomeado).toBe('Hero');
    expect(d.open).toBe(false);
  });

  it('sem jQuery, `c2fControles.modal` abre e fecha o <dialog>', () => {
    delete window.jQuery;
    const c = carregarControles();
    montar(componente('en', 'html-editor-visual-modal-tailwind'));
    const d = document.querySelector('dialog.previsualizar');
    c.modal.abrir(d);
    expect(c.modal.aberto(d)).toBe(true);
    c.modal.fechar(d);
    expect(d.open).toBe(false);
  });
});

// =================================================================== 3. iframePagina: seleção única e múltipla

function caixaImagem() {
  return '<div class="_gestor-widgetImage-cont"><img class="widgetImage-image" src="">'
    + '<span class="widgetImage-nome"></span><input class="_gestor-widgetImage-file-id" value="">'
    + '<input class="_gestor-widgetImage-file-caminho" value=""><button type="button" class="_gestor-widgetImage-btn-add">+</button></div>';
}

function mensagemArquivo(dialogo, dados, moduloId = 'admin-arquivos') {
  const quadro = dialogo.querySelector('iframe');
  window.dispatchEvent(new MessageEvent('message', {
    data: JSON.stringify({ moduloId, data: encodeURI(JSON.stringify(dados)) }),
    origin: window.location.origin,
    source: quadro.contentWindow,
  }));
}

describe('REQ-357: seletor iframePagina em <dialog>', () => {
  it('seleção única (widget de imagem): abre com título do sistema, preenche pelo postMessage e fecha', () => {
    jQueryMinimo();
    window.gestor.interface = { imagepick: { modal: { url: 'about:blank', head: 'Escolher imagem', cancel: 'Voltar' }, alertas: { naoImagem: 'Não é imagem' }, padroes: {} } };
    montar(caixaImagem() + componente('pt-br', 'interface-iframe-modal-tailwind'));
    carregarControles();
    const d = document.querySelector('dialog.iframePagina');
    document.querySelector('._gestor-widgetImage-btn-add').click();
    expect(ehModal(d)).toBe(true);
    expect(d.querySelector('.header').textContent).toBe('Escolher imagem');
    expect(d.querySelector('.cancel').textContent).toBe('Voltar');
    expect(d.querySelector('iframe').getAttribute('src')).toBe('about:blank');
    expect(d.querySelector('[data-c2f-dialogo-carregando]').classList.contains('active')).toBe(true);

    mensagemArquivo(d, { id: '42', caminho: 'files/a.png', imgSrc: '/files/a.png', nome: 'a.png', tipo: 'image/png' });
    expect(document.querySelector('._gestor-widgetImage-file-id').value).toBe('42');
    expect(document.querySelector('._gestor-widgetImage-file-caminho').value).toBe('files/a.png');
    expect(document.querySelector('.widgetImage-nome').textContent).toBe('a.png');
    expect(d.open).toBe(false);
    delete window.gestor.interface;
  });

  it('seleção única: arquivo que não é imagem não fecha o seletor; Esc fecha sem preencher', async () => {
    jQueryMinimo();
    window.gestor.interface = { imagepick: { modal: { url: 'about:blank', head: 'H', cancel: 'C' }, alertas: { naoImagem: 'Não é imagem' }, padroes: {} } };
    montar(caixaImagem() + componente('pt-br', 'interface-iframe-modal-tailwind'));
    carregarControles();
    const d = document.querySelector('dialog.iframePagina');
    document.querySelector('._gestor-widgetImage-btn-add').click();
    mensagemArquivo(d, { id: '7', caminho: 'files/a.pdf', tipo: 'application/pdf' });
    expect(d.open).toBe(true);
    expect(document.querySelector('._gestor-widgetImage-file-id').value).toBe('');
    // O alerta do controles nasce dentro do <dialog> aberto (top layer), não atrás dele.
    expect(d.querySelector('.c2fc-overlay[data-c2fc-dialogo="alerta"]')).toBeTruthy();
    d.querySelector('[data-c2fc-ok]').click();
    await espera();
    esc(d);
    expect(d.open).toBe(false);
    expect(document.querySelector('._gestor-widgetImage-file-id').value).toBe('');
    delete window.gestor.interface;
  });

  it('seleção múltipla (galeria): fica aberto a cada imagem, marca o modo e fecha quando o seletor conclui', async () => {
    // A pré-visualização da galeria agenda AJAX com setTimeout: relógio falso, nada vaza para depois do teste.
    vi.useFakeTimers();
    jQueryMinimo();
    window.Sortable = { create: vi.fn() };
    window.galleries_imagepick = { url: 'about:blank', head: 'Selecionar imagens', cancel: 'Fechar' };
    window.galleries_initial_schema = { selected_items: [] };
    // A tela real da galeria (lista, modelo de linha, botão Selecionar) e o seletor como o PHP entrega.
    montar('<form><input type="hidden" id="_gestor-interface-insert-dados">'
      + ler('gestor/modulos/galleries/resources/pt-br/pages/galleries-adicionar/galleries-adicionar.html') + '</form>'
      + componente('pt-br', 'interface-iframe-modal'));
    carregarControles();
    vm.runInThisContext(ler('gestor/modulos/galleries/galleries.js'), { filename: 'galleries.js' });
    const d = document.querySelector('dialog.iframePagina');
    document.getElementById('btn-select-images').dispatchEvent(new MouseEvent('mouseup', { bubbles: true, button: 0 }));
    expect(ehModal(d)).toBe(true);
    expect(d.classList.contains('c2f-seletor-multiplo')).toBe(true);
    expect(d.querySelector('.header').textContent).toBe('Selecionar imagens');

    mensagemArquivo(d, { id: '1', caminho: 'files/a.png', imgSrc: '/a.png', nome: 'a.png', tipo: 'image/png' });
    mensagemArquivo(d, { id: '2', caminho: 'files/b.png', imgSrc: '/b.png', nome: 'b.png', tipo: 'image/png' });
    expect(d.open).toBe(true);
    expect(window.msg_erro_mostrar).not.toHaveBeenCalled();
    expect(Array.from(document.querySelectorAll('#gallery-items .gallery-item-name')).map((n) => n.textContent)).toEqual(['a.png', 'b.png']);

    window.dispatchEvent(new MessageEvent('message', { data: JSON.stringify({ moduloId: 'admin-arquivos-seletor', acao: 'concluir' }), origin: window.location.origin }));
    expect(d.open).toBe(false);
    await vi.advanceTimersByTimeAsync(0);
    expect(d.classList.contains('c2f-seletor-multiplo')).toBe(false);
    delete window.Sortable;
    delete window.galleries_initial_schema;
  });
});

// =================================================================== 4. prompts da IA (salvar e excluir)

describe('REQ-357: modais de prompt da IA (ia.js) no <dialog>', () => {
  function carregarIa(respostas = {}) {
    const $ = jQueryMinimo();
    const chamadas = [];
    $.ajax = vi.fn((opcoes) => {
      chamadas.push({ opcao: opcoes.data.ajaxOpcao, params: JSON.parse(JSON.stringify(opcoes.data.params)) });
      const r = respostas[opcoes.data.ajaxOpcao];
      if (r) opcoes.success.call(opcoes, r);
    });
    window.gestor.ia = { alvo: 'paginas', msgs: { prompt_name_empty: 'Informe o nome' } };
    montar('<div class="ai-conteiner"><textarea class="ai-prompt-textarea"></textarea>'
      + '<select class="ai-prompt-select"><option value="">-</option><option value="9">Meu prompt</option></select>'
      + '<button type="button" class="ai-prompt-new">Novo</button><button type="button" class="ai-prompt-del disabled">Excluir</button></div>'
      + componente('pt-br', 'ia-prompt-modais-tailwind'));
    carregarControles();
    vm.runInThisContext(ler('gestor/assets/interface/ia.js'), { filename: 'ia.js' });
    return chamadas;
  }
  const mouseup = (sel) => document.querySelector(sel).dispatchEvent(new MouseEvent('mouseup', { bubbles: true, button: 0 }));

  afterEach(() => { delete window.gestor.ia; });

  it('salvar: abre no botão Novo, nome vazio mantém aberto com erro, nome válido envia ia-prompt-new e fecha', () => {
    const chamadas = carregarIa();
    const d = document.querySelector('dialog.ai-prompt-save-modal');
    mouseup('.ai-prompt-new');
    expect(ehModal(d)).toBe(true);
    d.querySelector('.actions .approve').click();
    expect(d.open).toBe(true);
    expect(d.querySelector('[role="alert"]').textContent).toBe('Informe o nome');
    expect(chamadas).toEqual([]);
    d.querySelector('input[name="prompt-nome"]').value = 'Resumo';
    d.querySelector('.actions .approve').click();
    expect(d.open).toBe(false);
    expect(chamadas).toEqual([{ opcao: 'ia-prompt-new', params: { target: 'paginas', prompt: '', nome: 'Resumo' } }]);
    expect(d.querySelector('input[name="prompt-nome"]').value).toBe('');
  });

  it('salvar: Esc e Cancelar fecham sem enviar', () => {
    const chamadas = carregarIa();
    const d = document.querySelector('dialog.ai-prompt-save-modal');
    mouseup('.ai-prompt-new');
    esc(d);
    expect(d.open).toBe(false);
    mouseup('.ai-prompt-new');
    d.querySelector('.actions .deny').click();
    expect(d.open).toBe(false);
    expect(chamadas).toEqual([]);
  });

  it('excluir: confirma o prompt escolhido e envia ia-prompt-del; o fundo fecha sem excluir', () => {
    const chamadas = carregarIa({ 'ia-prompts': { status: 'Ok', prompt: 'texto' }, 'ia-prompt-del': { status: 'Ok' } });
    const select = document.querySelector('select.ai-prompt-select');
    select.value = '9';
    select.dispatchEvent(new Event('change', { bubbles: true }));
    const dePrompt = (opcao) => chamadas.filter((c) => c.opcao === opcao);
    expect(dePrompt('ia-prompts')[0]).toEqual({ opcao: 'ia-prompts', params: { target: 'paginas', prompt_id: '9' } });
    const d = document.querySelector('dialog.ai-prompt-del-modal');

    mouseup('.ai-prompt-del');
    expect(ehModal(d)).toBe(true);
    cliqueNoFundo(d);
    expect(d.open).toBe(false);
    expect(dePrompt('ia-prompt-del')).toEqual([]);

    mouseup('.ai-prompt-del');
    d.querySelector('.actions .approve').click();
    expect(d.open).toBe(false);
    expect(dePrompt('ia-prompt-del')).toEqual([{ opcao: 'ia-prompt-del', params: { target: 'paginas', prompt_id: '9' } }]);
  });
});

// =================================================================== 5. editor HTML: modal de edição de elemento

describe('REQ-357: html-editor.js com o <dialog id="html-editor-modal">', () => {
  function editor(lang = 'pt-br') {
    installJQueryStub();
    window.__c2fHtmlEditorNoAutoInit = true;
    globalThis.fetch = () => Promise.resolve({ json: () => Promise.resolve({ status: 'error' }) });
    // No iframe do editor visual o componente chega clonado no fim do <body>.
    montar(componente(lang, 'html-editor-modal'));
    vm.runInThisContext(ler('gestor/assets/interface/html-editor.js'), { filename: 'html-editor.js' });
    const raizConteudo = document.createElement('div');
    raizConteudo.id = 'c2f-page-content';
    raizConteudo.innerHTML = '<p id="alvo">Olá</p>';
    document.body.appendChild(raizConteudo);
    const ed = new window.HtmlEditorClass({ contentRoot: raizConteudo, raiz: 'https://site.test/' });
    return { ed, d: document.getElementById('html-editor-modal'), alvo: document.getElementById('alvo') };
  }

  it('abre com showModal no lugar do modal Fomantic, Salvar grava e fecha', () => {
    const { ed, d, alvo } = editor();
    expect(d.tagName).toBe('DIALOG');
    expect(document.querySelectorAll('#html-editor-modal')).toHaveLength(1);
    ed.openEditModal(alvo);
    expect(ehModal(d)).toBe(true);
    expect(ed.isModalActive).toBe(true);
    expect(document.getElementById('element-text').value).toBe('Olá');
    document.getElementById('element-text').value = 'Novo texto';
    d.querySelector('.actions .approve').click();
    expect(d.open).toBe(false);
    expect(ed.isModalActive).toBe(false);
    expect(alvo.textContent).toBe('Novo texto');
  });

  it('Esc, clique no fundo e Cancelar fecham sem gravar e devolvem o editor ao estado normal', () => {
    const { ed, d, alvo } = editor('en');
    for (const fechar of [() => esc(d), () => cliqueNoFundo(d), () => d.querySelector('.actions .cancel').click()]) {
      ed.openEditModal(alvo);
      document.getElementById('element-text').value = 'não grava';
      fechar();
      expect(d.open).toBe(false);
      expect(ed.isModalActive).toBe(false);
      expect(alvo.textContent).toBe('Olá');
    }
  });
});
