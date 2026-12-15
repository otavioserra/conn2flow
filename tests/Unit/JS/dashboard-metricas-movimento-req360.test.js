import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import vm from 'node:vm';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

/**
 * REQ-360 (BATCH-370) — Frente 2.4 item 2: métricas e cartões com movimento opt-in.
 *
 * Auditoria: o Dashboard (cards de módulo e cards de widget) não tem contadores numéricos; os cards
 * de resumo UI 3.0 com números ficam em Admin Cron (total/ativas/execuções) e Comunicação
 * (enviados hoje/na fila/falhas). Eles recebem `[data-c2f-numero]` + o utilitário `tabular-nums`.
 * NÃO usam `.c2fc-numero-valor`: essa classe do controles.css fica fora de camada e venceria os
 * utilitários (cor semântica e line-height do card) — revisão do BATCH-370, B1.
 * - carga inicial: o servidor já escreve o número final, a hidratação de controles.js só registra
 *   o estado, sem reescrever o texto e sem animar (sem flash nem atraso de LCP);
 * - refresh por AJAX: `c2fControles.movimento.numero` conta do valor exibido até o novo
 *   (instantâneo sob reduced motion; texto puro sem a camada de movimento).
 * A Lousa (dashboard-boards, medição REQ-259/252) fica fora.
 */

const raiz = process.cwd();
const ler = (arquivo) => readFileSync(resolve(raiz, arquivo), 'utf8').replace(/\r\n/g, '\n');

const CRON_JS = 'gestor/modulos/admin-cron/admin-cron.js';
const COM_JS = 'gestor/modulos/admin-comunicacao/admin-comunicacao.js';
const cronHtml = (lang) => ler(`gestor/modulos/admin-cron/resources/${lang}/pages/admin-cron/admin-cron.html`);
const comHtml = (lang) => ler(`gestor/modulos/admin-comunicacao/resources/${lang}/pages/admin-comunicacao/admin-comunicacao.html`);

function carregarControles() {
  delete window.c2fControles;
  delete window.jQuery;
  vm.runInThisContext(ler('gestor/assets/interface/controles.js'), { filename: 'controles.js' });
  return window.c2fControles;
}

let fila = [];
let proximoId = 1;
function instalarRaf() {
  fila = [];
  window.requestAnimationFrame = (fn) => { const id = proximoId++; fila.push({ id, fn }); return id; };
  window.cancelAnimationFrame = (id) => { fila = fila.filter((q) => q.id !== id); };
}
function quadro(ts) {
  const atual = fila;
  fila = [];
  atual.forEach((q) => q.fn(ts));
}
function reduzir(sim) {
  window.matchMedia = (q) => ({ matches: !!sim && /prefers-reduced-motion: reduce/.test(q), media: q, addListener() {}, removeListener() {} });
}
function fingirReadyState(valor) {
  Object.defineProperty(document, 'readyState', { configurable: true, get: () => valor });
}

const originais = {};
beforeEach(() => {
  originais.raf = window.requestAnimationFrame;
  originais.caf = window.cancelAnimationFrame;
  originais.mm = window.matchMedia;
  originais.fetch = window.fetch;
  instalarRaf();
  reduzir(false);
  fingirReadyState('complete');
  document.documentElement.lang = 'pt-BR';
  document.body.innerHTML = '';
});
afterEach(() => {
  window.requestAnimationFrame = originais.raf;
  window.cancelAnimationFrame = originais.caf;
  window.matchMedia = originais.mm;
  window.fetch = originais.fetch;
  delete window.c2fControles;
  vi.unstubAllGlobals();
});

describe('marcação opt-in nos cards de resumo (pt-br e en)', () => {
  const casos = [
    ['admin-cron', cronHtml, [['cron-stat-total', 'stat_total'], ['cron-stat-ativas', 'stat_ativas'], ['cron-stat-execucoes', 'stat_execucoes']], ['cron-stat-agendador']],
    ['admin-comunicacao', comHtml, [['com-stat-enviados', 'stat_enviados_hoje'], ['com-stat-fila', 'stat_na_fila'], ['com-stat-falhas', 'stat_falhas']], ['com-stat-limite']]
  ];
  for (const [modulo, html, numericos, textuais] of casos) {
    for (const lang of ['pt-br', 'en']) {
      it(`${modulo} ${lang}: números com data-c2f-numero + tabular-nums, sem .c2fc-numero-valor`, () => {
        const fonte = html(lang);
        for (const [id, marcador] of numericos) {
          const m = fonte.match(new RegExp(`<p class="([^"]*)" id="${id}" data-c2f-numero="#${marcador}#">#${marcador}#</p>`));
          expect(m, id).not.toBeNull();
          const classes = m[1].split(/\s+/);
          expect(classes).toContain('tabular-nums');
          // B1: a classe autoral fora de camada apagaria text-emerald/sky/rose e o leading do card.
          expect(classes).not.toContain('c2fc-numero-valor');
          expect(classes.some((c) => /^text-(slate|emerald|sky|rose)-\d+$/.test(c))).toBe(true);
        }
        expect(fonte).not.toContain('c2fc-numero-valor');
        // Card composto ("usados / limite") e card textual (agendador) não entram no opt-in.
        for (const id of textuais) {
          expect(fonte).toMatch(new RegExp(`<p class="(?![^"]*c2fc-numero-valor)[^"]*" id="${id}">`));
        }
        expect((fonte.match(/data-c2f-numero=/g) || []).length).toBe(3);
      });
    }
  }
});

describe('hidratação do card renderizado pelo servidor', () => {
  it('texto final já presente: não agenda quadros e não reescreve o texto do servidor', () => {
    const c2f = carregarControles();
    document.body.innerHTML = '<p class="tabular-nums" id="a" data-c2f-numero="12">12</p><p class="tabular-nums" id="b" data-c2f-numero="1234">1234</p>';
    c2f.iniciar(document.body);
    expect(fila).toHaveLength(0);
    expect(document.getElementById('a').textContent).toBe('12');
    // I1: o texto do servidor fica intocado na carga (sem "1234" → "1.234").
    expect(document.getElementById('b').textContent).toBe('1234');
  });
});

function painelCron(total) {
  return `
    <div id="admin-cron-painel" data-cron-tarefas='[]' data-cron-modulos='[]' data-msg-generic-error="erro">
      <button type="button" id="cron-btn-sync"></button>
      <button type="button" id="cron-btn-new"></button>
      <div id="cron-mensagem" class="hidden"></div>
      <p class="tabular-nums" id="cron-stat-total" data-c2f-numero="${total}">${total}</p>
      <p class="tabular-nums" id="cron-stat-ativas" data-c2f-numero="0">0</p>
      <p class="tabular-nums" id="cron-stat-execucoes" data-c2f-numero="0">0</p>
      <input id="cron-filtro-busca">
      <select id="cron-filtro-frequencia"><option value=""></option></select>
      <select id="cron-filtro-modulo"><option value=""></option></select>
      <table><tbody id="cron-tabela-corpo"></tbody></table>
    </div>`;
}

async function sincronizarCron(estatisticas) {
  const fetchMock = vi.fn(() => Promise.resolve({
    ok: true, status: 200,
    json: () => Promise.resolve({ status: 'Ok', data: { tarefas: [], estatisticas } })
  }));
  vi.stubGlobal('fetch', fetchMock);
  vm.runInThisContext(ler(CRON_JS), { filename: 'admin-cron.js' });
  document.getElementById('cron-btn-sync').dispatchEvent(new Event('click', { bubbles: true }));
  await vi.waitFor(() => expect(document.getElementById('cron-stat-total').getAttribute('data-c2f-numero')).toBe(String(estatisticas.total)));
  return fetchMock;
}

describe('admin-cron.js — refresh por AJAX anima com movimento.numero', () => {
  it('conta do valor exibido até o novo e atualiza o atributo', async () => {
    const c2f = carregarControles();
    document.body.innerHTML = painelCron(2);
    c2f.iniciar(document.body);
    expect(fila).toHaveLength(0);
    const espiao = vi.spyOn(c2f.movimento, 'numero');

    await sincronizarCron({ total: 10, ativas: 0, execucoes: 0 });

    const total = document.getElementById('cron-stat-total');
    expect(espiao).toHaveBeenCalledWith(total, 10);
    // Ativas/execuções não mudaram: escrita instantânea, sem animação.
    expect(document.getElementById('cron-stat-ativas').textContent).toBe('0');
    expect(fila.length).toBeGreaterThan(0);
    quadro(0);
    quadro(300);
    const meio = Number(total.textContent);
    expect(meio).toBeGreaterThan(2);
    expect(meio).toBeLessThan(10);
    quadro(1000);
    expect(total.textContent).toBe('10');
    // Uma nova passada de iniciar() não reanima (atributo == valor exibido).
    c2f.iniciar(document.body);
    expect(fila).toHaveLength(0);
    expect(total.textContent).toBe('10');
  });

  it('reduced motion: valor final na hora, nenhum quadro agendado', async () => {
    reduzir(true);
    const c2f = carregarControles();
    document.body.innerHTML = painelCron(2);
    c2f.iniciar(document.body);
    await sincronizarCron({ total: 7, ativas: 3, execucoes: 1234 });
    expect(fila).toHaveLength(0);
    expect(document.getElementById('cron-stat-total').textContent).toBe('7');
    expect(document.getElementById('cron-stat-ativas').textContent).toBe('3');
    expect(document.getElementById('cron-stat-execucoes').textContent).toBe('1.234');
  });

  it('sem a camada de movimento: grava o texto como antes', async () => {
    document.body.innerHTML = painelCron(2);
    const fetchMock = vi.fn(() => Promise.resolve({ ok: true, status: 200, json: () => Promise.resolve({ status: 'Ok', data: { tarefas: [], estatisticas: { total: 5, ativas: 1, execucoes: 0 } } }) }));
    vi.stubGlobal('fetch', fetchMock);
    vm.runInThisContext(ler(CRON_JS), { filename: 'admin-cron.js' });
    document.getElementById('cron-btn-sync').dispatchEvent(new Event('click', { bubbles: true }));
    await vi.waitFor(() => expect(document.getElementById('cron-stat-total').textContent).toBe('5'));
    expect(document.getElementById('cron-stat-total').getAttribute('data-c2f-numero')).toBe('2');
    expect(fila).toHaveLength(0);
  });
});

function montarComunicacao() {
  document.body.innerHTML = comHtml('pt-br')
    .replace(/@\[\[([^\]]+)\]\]@/g, '$1')
    .replace('#config_json#', '{}')
    .replace('#canais_json#', '[]')
    .replace('#tabela_disponivel#', '1')
    .replace(/#stat_enviados_hoje#/g, '4')
    .replace(/#stat_na_fila#/g, '0')
    .replace(/#stat_falhas#/g, '1')
    .replace(/#[a-z_]+#/g, '');
}

describe('admin-comunicacao.js — estatísticas da fila', () => {
  function servidor(estatisticas) {
    window.fetch = vi.fn(() => Promise.resolve({
      status: 200, ok: true,
      json: () => Promise.resolve({ status: 'Ok', data: { itens: [], pagina: 1, paginas: 1, total: 0, estatisticas } })
    }));
  }

  it('números animam com movimento.numero; o card de limite segue texto', async () => {
    const c2f = carregarControles();
    montarComunicacao();
    c2f.iniciar(document.body);
    expect(document.getElementById('com-stat-enviados').textContent).toBe('4');
    const espiao = vi.spyOn(c2f.movimento, 'numero');
    servidor({ enviados_hoje: 9, na_fila: 0, falhas: 1, usados_minuto: 2, limite_minuto: 60 });
    vm.runInThisContext(ler(COM_JS), { filename: 'admin-comunicacao.js' });
    await vi.waitFor(() => expect(espiao).toHaveBeenCalledWith(document.getElementById('com-stat-enviados'), 9));
    expect(document.getElementById('com-stat-limite').textContent).toBe('2 / 60');
    expect(espiao.mock.calls.some(([no]) => no.id === 'com-stat-limite')).toBe(false);
    quadro(0);
    quadro(2000);
    expect(document.getElementById('com-stat-enviados').textContent).toBe('9');
    expect(document.getElementById('com-stat-enviados').getAttribute('data-c2f-numero')).toBe('9');
  });

  it('reduced motion: sem quadros agendados', async () => {
    reduzir(true);
    const c2f = carregarControles();
    montarComunicacao();
    c2f.iniciar(document.body);
    servidor({ enviados_hoje: 9, na_fila: 3, falhas: 0, usados_minuto: 0, limite_minuto: 60 });
    vm.runInThisContext(ler(COM_JS), { filename: 'admin-comunicacao.js' });
    await vi.waitFor(() => expect(document.getElementById('com-stat-fila').textContent).toBe('3'));
    expect(document.getElementById('com-stat-enviados').textContent).toBe('9');
    expect(fila).toHaveLength(0);
  });
});

describe('Lousa intocada', () => {
  it('dashboard.js e o widget da Lousa não usam o opt-in de número nem a entrada escalonada', () => {
    const fontes = [
      'gestor/modulos/dashboard/dashboard.js',
      'gestor/modulos/dashboard/dashboard.widget.js',
      'gestor/modulos/dashboard/dashboard.widget.php',
      'gestor/modulos/dashboard/resources/pt-br/components/dashboard-lousa-widget/dashboard-lousa-widget.html',
      'gestor/modulos/dashboard/resources/en/components/dashboard-lousa-widget/dashboard-lousa-widget.html'
    ];
    for (const f of fontes) {
      const fonte = ler(f);
      expect(fonte).not.toMatch(/data-c2f-numero|c2fc-numero-valor|movimento\.(numero|escalonar)|c2fc-entrada-escalonada/);
    }
  });
});
