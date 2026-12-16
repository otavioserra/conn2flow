import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import vm from 'node:vm';
import { afterEach, describe, expect, it } from 'vitest';

/**
 * REQ-365 / BATCH-375 (partição 1A).
 * CA-1: a dica (`::after`) pintava atrás do indicador azul das abas. Causa medida no Chromium: o
 * `.c2fc-botao:hover` tem `transform`, que forma contexto de empilhamento em z=0 no dono; o z-index do balão
 * só vale lá dentro, e o indicador (z=1) ganhava. O dono sobe enquanto mostra a dica e o contêiner do
 * indicador isola o z dele.
 * Adendo: select aberto não mostra a dica do dono.
 * CA-4: com a Editbar, `dashboard.toolbar.js` desce o `top` dos fixos em 30 px. O backdrop do pop-up de
 * configurações tinha ainda `margin-bottom: 24px` (irmão de `space-y-6`) e o painel `max-height: 100vh - 32px`:
 * faixa sem sombra embaixo e painel cortado em cima e embaixo.
 */
const ler = (arquivo) => readFileSync(resolve(process.cwd(), arquivo), 'utf8').replace(/\r\n/g, '\n');
const semComentarios = (css) => css.replace(/\/\*[\s\S]*?\*\//g, '');
const controlesCss = semComentarios(ler('gestor/assets/interface/controles.css'));

function carregar() {
  delete window.c2fControles;
  delete window.jQuery;
  vm.runInThisContext(ler('gestor/assets/interface/controles.js'), { filename: 'controles.js' });
  return window.c2fControles;
}

afterEach(() => { document.body.innerHTML = ''; });

describe('CA-1: dica acima das barras de abas e indicadores', () => {
  it('o dono da dica sobe só acima do indicador (z 2), sem campos de formulário (com e sem Fomantic)', () => {
    expect(controlesCss).toContain('[data-c2f-dica]:not(input, select, textarea):is(:hover, :focus-visible), .c2fc-sem-fomantic [data-tooltip]:not(input, select, textarea):is(:hover, :focus-visible) { z-index: 2; }');
    // Salto moderado: nenhuma regra de dono/faixa volta ao z do balão (passaria por cima da topbar sticky z-20).
    expect(controlesCss).not.toMatch(/:is\(:hover, :focus-visible\)\)? \{ z-index: 100050; \}/);
  });

  it('o contêiner com indicador (abas e subnav) isola o z do indicador e sobe quando um item dele mostra dica', () => {
    expect(controlesCss).toContain('.c2fc-com-indicador { isolation: isolate; }');
    expect(controlesCss).toContain('.c2fc-com-indicador:has(:is([data-c2f-dica], .c2fc-sem-fomantic [data-tooltip]):is(:hover, :focus-visible)) { z-index: 2; }');
    // O indicador continua com z próprio dentro do contêiner (FLIP intacto).
    expect(controlesCss).toMatch(/\.c2fc-abas-lista > \.c2fc-indicador-deslizante \{ z-index: 1;/);
  });

  it('o indicador deslizante de verdade fica dentro de um contêiner `.c2fc-com-indicador`', () => {
    const c = carregar();
    document.body.innerHTML = '<div class="c2fc-abas-lista"><button class="c2fc-aba" aria-selected="true">A</button><button class="c2fc-aba">B</button></div>';
    const lista = document.querySelector('.c2fc-abas-lista');
    c.movimento.deslizarIndicador(lista, lista.querySelector('.c2fc-aba'));
    expect(lista.classList.contains('c2fc-com-indicador')).toBe(true);
    expect(Array.from(lista.children).some((f) => f.classList.contains('c2fc-indicador-deslizante'))).toBe(true);
  });
});

describe('Adendo: select aberto esconde a dica do dono', () => {
  it('a folha esconde o balão com o combobox aberto ou com a marca de select clicado', () => {
    expect(controlesCss).toContain(':is([data-c2f-dica], .c2fc-sem-fomantic [data-tooltip]):is([data-c2f-dica-oculta], [aria-expanded="true"], :has(.c2fc-select-gatilho[aria-expanded="true"]))::after { display: none !important; content: none !important; }');
    // Descendente expandido qualquer (sanfona, submenu) não esconde a dica do dono.
    expect(controlesCss).not.toContain(':has([aria-expanded="true"])');
  });

  it('pointerdown num <select> nativo marca o dono; sair para fora libera; mover dentro mantém', () => {
    carregar();
    document.body.innerHTML = '<div id="dono" data-c2f-dica="Escolha o fuso"><select id="s"><option>1</option></select><span id="filho"></span></div><button id="fora">x</button>';
    const dono = document.getElementById('dono');
    document.getElementById('s').dispatchEvent(new Event('pointerdown', { bubbles: true }));
    expect(dono.hasAttribute('data-c2f-dica-oculta')).toBe(true);
    document.getElementById('s').dispatchEvent(new MouseEvent('mouseout', { bubbles: true, relatedTarget: document.getElementById('filho') }));
    expect(dono.hasAttribute('data-c2f-dica-oculta')).toBe(true);
    document.getElementById('s').dispatchEvent(new MouseEvent('mouseout', { bubbles: true, relatedTarget: document.getElementById('fora') }));
    expect(dono.hasAttribute('data-c2f-dica-oculta')).toBe(false);
  });

  it('teclado de abertura no gatilho UI 3.0 marca; outra tecla não; focusout para fora libera', () => {
    carregar();
    document.body.innerHTML = '<label id="dono" data-c2f-dica="Fuso"><div class="c2fc-select-gatilho" tabindex="0" id="g"></div></label><button id="fora">x</button>';
    const dono = document.getElementById('dono');
    const g = document.getElementById('g');
    g.dispatchEvent(new KeyboardEvent('keydown', { key: 'a', bubbles: true }));
    expect(dono.hasAttribute('data-c2f-dica-oculta')).toBe(false);
    g.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));
    expect(dono.hasAttribute('data-c2f-dica-oculta')).toBe(true);
    g.dispatchEvent(new FocusEvent('focusout', { bubbles: true, relatedTarget: document.getElementById('fora') }));
    expect(dono.hasAttribute('data-c2f-dica-oculta')).toBe(false);
  });

  it('clique num botão comum com dica não esconde a dica', () => {
    carregar();
    document.body.innerHTML = '<button id="b" data-c2f-dica="Salvar">Salvar</button>';
    const b = document.getElementById('b');
    b.dispatchEvent(new Event('pointerdown', { bubbles: true }));
    expect(b.hasAttribute('data-c2f-dica-oculta')).toBe(false);
  });
});

describe('CA-4: overlays fixos com a Editbar', () => {
  const offset = 'var(--c2f-toolbar-offset, 0px)';
  it('as alturas de viewport dos diálogos/gavetas do controles.css descontam a Editbar', () => {
    for (const trecho of [
      `.c2fc-ponte-modal { position: relative; width: 100%; max-width: 56rem; max-height: calc(100vh - 32px - ${offset});`,
      `height: calc(100vh - 32px - ${offset}); display: flex !important;`,
      `height: calc(100dvh - ${offset}); max-height: calc(100dvh - ${offset}); margin: 0; padding: 0; border: 0; border-left`,
      `max-height: min(32rem, calc(100dvh - 48px - ${offset}));`,
      `max-height: calc(100dvh - 32px - ${offset}); margin: auto;`,
      `dialog[data-c2f-dialogo="fullscreen"] { width: calc(100vw - 32px); height: calc(100dvh - 32px - ${offset}); }`,
      `dialog[data-c2f-dialogo] { width: calc(100vw - 16px); max-height: calc(100dvh - 16px - ${offset}); }`,
      `height: calc(92dvh - ${offset});`,
    ]) expect(controlesCss).toContain(trecho);
    // Nenhuma altura "crua" de viewport sobrou nesses overlays.
    expect(controlesCss).not.toMatch(/(?:^|[\s;{])(?:max-)?height: (?:100dvh|100vh|calc\(100d?vh - \d+px\));/m);
  });

  for (const idioma of ['pt-br', 'en']) {
    it(`pop-ups do Dashboard (${idioma}): sem margem herdada e painel limitado ao espaço do backdrop`, () => {
      const css = semComentarios(ler(`gestor/modulos/dashboard/resources/${idioma}/components/dashboard-cards-tailwind/dashboard-cards-tailwind.css`));
      expect(css).toContain('#dashboard-image-picker, #dashboard-widgets-layouts-modal, #dashboard-widget-config-modal, #dashboard-widgets-modal { margin: 0; }');
      expect(css).toContain('#dashboard-widget-config-modal > div, #dashboard-widgets-modal > div { display: flex; max-height: 100%; flex-direction: column; }');
      expect(css).toContain('#dashboard-widget-config-modal > div > .space-y-4 { min-height: 0; overflow-y: auto; }');
      expect(css).not.toContain('calc(100vh - 32px)');
      // Acima do botão flutuante do Assistente (z 55); o seletor de imagem acima dos demais pop-ups.
      expect(css).toContain('#dashboard-widgets-layouts-modal, #dashboard-widget-config-modal, #dashboard-widgets-modal { z-index: 60; }');
      expect(css).toContain('#dashboard-image-picker { z-index: 61; }');
      // Só o meio do catálogo rola; cabeçalho e rodapé (Fechar) não encolhem.
      expect(css).toContain('#dashboard-widgets-modal > div > :not(:first-child):not(:last-child) { min-height: 0; overflow-y: auto; }');
      // Os quatro backdrops são `fixed inset-0` dentro de contêineres `space-y-*` (origem da margem).
      const html = ler(`gestor/modulos/dashboard/resources/${idioma}/components/dashboard-cards-tailwind/dashboard-cards-tailwind.html`);
      for (const id of ['dashboard-image-picker', 'dashboard-widgets-layouts-modal', 'dashboard-widget-config-modal', 'dashboard-widgets-modal']) {
        expect(html).toMatch(new RegExp(`id="${id}" class="fixed inset-0 `));
      }
    });
  }

  for (const idioma of ['pt-br', 'en']) {
    it(`botões de ação do Dashboard (${idioma}) com dica e aria-label vindos de variáveis do módulo`, () => {
      const html = ler(`gestor/modulos/dashboard/resources/${idioma}/components/dashboard-cards-tailwind/dashboard-cards-tailwind.html`);
      const json = JSON.parse(ler('gestor/modulos/dashboard/dashboard.json'));
      const variaveis = new Map(json.resources[idioma].variables.map((x) => [x.id, x.value]));
      const seletores = ['dashboard-update-dismiss', 'dashboard-btn-copy-profile', 'dashboard-btn-open-catalog', 'dashboard-image-picker-close',
        'dashboard-board-create', 'dashboard-board-from-model', 'dashboard-widgets-layout-save', 'dashboard-widgets-layout-publish',
        'dashboard-widgets-layouts-close', 'dashboard-widget-config-close', 'data-pick-image', 'data-clear-image', 'dashboard-widget-config-reset',
        'dashboard-widget-config-save', 'dashboard-widgets-modal-close', 'dashboard-widget-reset-selection'];
      const tags = html.match(/<button\b[^>]*>/g);
      for (const s of seletores) {
        const doSeletor = tags.filter((t) => t.includes(s));
        expect(doSeletor.length, s).toBeGreaterThan(0);
        for (const t of doSeletor) {
          const dica = /data-c2f-dica="@\[\[([a-z0-9-]+)\]\]@"/.exec(t);
          const rotulo = /aria-label="@\[\[([a-z0-9-]+)\]\]@"/.exec(t);
          expect(dica, s).not.toBeNull();
          expect(rotulo, s).not.toBeNull();
          expect(variaveis.get(dica[1]), dica[1]).toBeTruthy();
          expect(variaveis.get(rotulo[1]), rotulo[1]).toBeTruthy();
        }
      }
      // Botão posicionado por utilitário (`absolute`) não recebe dica: `[data-c2f-dica]` o tornaria `relative`.
      expect(tags.filter((t) => /\babsolute\b/.test(t) && t.includes('data-c2f-dica'))).toEqual([]);
    });
  }

  it('o componente subiu de versão nos dois idiomas', () => {
    const json = JSON.parse(ler('gestor/modulos/dashboard/dashboard.json'));
    const versoes = JSON.stringify(json).match(/"id":"dashboard-cards-tailwind","framework_css":"tailwindcss","version":"([\d.]+)"/g);
    expect(versoes).toHaveLength(2);
    // Acima da 1.37 de antes do lote (o resources:sync sobe de novo quando o checksum muda; não fixar o número).
    const maior = (a, b) => { const x = a.split('.').map(Number), y = b.split('.').map(Number);
      for (let i = 0; i < Math.max(x.length, y.length); i++) { if ((x[i] || 0) !== (y[i] || 0)) return (x[i] || 0) > (y[i] || 0); } return false; };
    for (const v of versoes) expect(maior(/"version":"([\d.]+)"/.exec(v)[1], '1.37'), v).toBe(true);
  });
});
