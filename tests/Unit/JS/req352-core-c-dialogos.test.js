import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

/**
 * REQ-352 / BATCH-362 — Fase 2, partição Core-C: diálogos da barra de edição do site.
 *
 * `dashboard.toolbar.js` e `dashboard.demo-toolbar.js` também rodam na página pública, onde
 * `c2fControles` pode não estar carregado. Com a biblioteca, o aviso/confirmação vai para
 * `c2fControles.dialogo` (o fundo do aviso sobe acima dos painéis do editor); sem ela, o nativo
 * continua como reserva.
 */

const raiz = process.cwd();
const ler = (arquivo) => readFileSync(resolve(raiz, arquivo), 'utf8').replace(/\r\n/g, '\n');
const TOOLBAR = 'gestor/modulos/dashboard/dashboard.toolbar.js';
const DEMO = 'gestor/modulos/dashboard/dashboard.demo-toolbar.js';

function carregarToolbar() {
  let code = ler(TOOLBAR);
  const idx = code.lastIndexOf('})();');
  if (idx < 0) throw new Error('IIFE não encontrada em dashboard.toolbar.js');
  code = code.slice(0, idx)
    + 'window.__coreCRestore=function(id,type){return restoreBackup(id,type);};\n'
    + 'window.__coreCAvisar=function(m){return avisar(m);};\n'
    + code.slice(idx);
  (0, eval)(code);
}

/** Dublê de `c2fControles.dialogo.alerta`: cria o fundo como o motor (`.c2fc-overlay[data-c2fc-dialogo]`). */
function controlesFalsos() {
  const alerta = vi.fn(() => {
    const fundo = document.createElement('div');
    fundo.className = 'c2fc-overlay';
    fundo.setAttribute('data-c2fc-dialogo', 'alerta');
    document.body.appendChild(fundo);
    return Promise.resolve();
  });
  const confirmar = vi.fn(() => Promise.resolve(true));
  return { dialogo: { alerta, confirmar } };
}

describe('dashboard.toolbar.js — avisos pelo diálogo do painel, nativo só como reserva', () => {
  beforeEach(() => {
    window.fetch = vi.fn(() => Promise.resolve({ json: () => Promise.resolve({ status: 'Erro', message: 'falhou' }) }));
    window.alert = vi.fn();
  });
  afterEach(() => {
    delete window.c2fControles;
    delete window.__coreCRestore;
    delete window.__coreCAvisar;
    document.body.innerHTML = '';
  });

  it('com c2fControles: usa dialogo.alerta, não chama window.alert e eleva o fundo acima dos painéis', async () => {
    window.c2fControles = controlesFalsos();
    carregarToolbar();
    window.__coreCRestore('15', 'layout');
    await new Promise((r) => setTimeout(r, 0));

    expect(window.c2fControles.dialogo.alerta).toHaveBeenCalledWith('falhou');
    expect(window.alert).not.toHaveBeenCalled();
    const fundo = document.querySelector('.c2fc-overlay[data-c2fc-dialogo]');
    expect(fundo.style.zIndex).toBe('2147483647');
  });

  it('sem c2fControles (página pública): cai no window.alert', async () => {
    carregarToolbar();
    const r = window.__coreCAvisar('mensagem');
    expect(window.alert).toHaveBeenCalledWith('mensagem');
    await expect(r).resolves.toBeUndefined();
  });

  it('nenhum window.alert direto fora do ajudante avisar()', () => {
    const fonte = ler(TOOLBAR);
    const inicio = fonte.indexOf('function avisar(mensagem)');
    const fim = fonte.indexOf('\n\t}\n', inicio);
    expect(inicio).toBeGreaterThan(0);
    const fora = fonte.slice(0, inicio) + fonte.slice(fim);
    expect(fora).not.toMatch(/window\.alert\s*\(/);
    expect((fonte.match(/\bavisar\(/g) || []).length).toBeGreaterThanOrEqual(9);
  });
});

describe('dashboard.demo-toolbar.js — confirmação de reinício', () => {
  const fonte = ler(DEMO);
  const ini = fonte.indexOf('function confirmReset(message)');
  const fim = fonte.indexOf('\n    }\n', ini) + 6;
  // eslint-disable-next-line no-new-func
  const confirmReset = new Function(`${fonte.slice(ini, fim)}; return confirmReset;`)();

  afterEach(() => { delete window.c2fControles; });

  it('com c2fControles: dialogo.confirmar com perigo, sem window.confirm', async () => {
    window.c2fControles = controlesFalsos();
    window.confirm = vi.fn(() => true);
    await expect(confirmReset('Reiniciar?')).resolves.toBe(true);
    expect(window.c2fControles.dialogo.confirmar).toHaveBeenCalledWith('Reiniciar?', { perigo: true });
    expect(window.confirm).not.toHaveBeenCalled();
  });

  it('sem c2fControles: reserva no window.confirm, devolvendo Promise', async () => {
    window.confirm = vi.fn(() => false);
    await expect(confirmReset('Reiniciar?')).resolves.toBe(false);
    expect(window.confirm).toHaveBeenCalledWith('Reiniciar?');
  });

  it('o botão de reinício espera a confirmação assíncrona antes de reiniciar', () => {
    const trecho = fonte.slice(fonte.indexOf("querySelector('[data-demo-reset]')"));
    expect(trecho).toMatch(/confirmReset\(settings\.confirm\)\.then\(function \(accepted\) \{\s*if \(!accepted\) return;/);
    expect(trecho.slice(0, trecho.indexOf('run(initialize)'))).not.toMatch(/window\.confirm\s*\(/);
  });
});
