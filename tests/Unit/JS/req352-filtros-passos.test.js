import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import vm from 'node:vm';
import { afterEach, describe, expect, it, vi } from 'vitest';

/** REQ-352 (BATCH-362) — Frente 2.3.5: pills de filtro `[data-c2f-filtros]` e stepper `.c2fc-passos`. */

const ler = (arquivo) => readFileSync(resolve(process.cwd(), arquivo), 'utf8').replace(/\r\n/g, '\n');

function carregar() {
  delete window.c2fControles;
  delete window.jQuery;
  vm.runInThisContext(ler('gestor/assets/interface/controles.js'), { filename: 'controles.js' });
  return window.c2fControles;
}

const grupo = (tipo = '') => `<div id="f" data-c2f-filtros${tipo ? `="${tipo}"` : ''}>`
  + '<button data-c2f-filtro="todos" aria-pressed="true">Todos <span class="c2fc-filtro-contador">9</span></button>'
  + '<button data-c2f-filtro="ativos">Ativos</button><button data-c2f-filtro="inativos" disabled>Inativos</button></div>';

afterEach(() => { document.body.innerHTML = ''; });

describe('REQ-352: filtros', () => {
  it('único: um ativo por vez, emite mudou e c2f:mudou com o valor', () => {
    document.body.innerHTML = grupo();
    const c = carregar();
    const f = c.de(document.getElementById('f'));
    expect(document.getElementById('f').getAttribute('role')).toBe('group');
    expect(document.getElementById('f').getAttribute('aria-label')).toBe('Filters');
    expect(f.valor()).toBe('todos');
    const mudou = vi.fn();
    const evento = vi.fn();
    f.on('mudou', mudou);
    document.getElementById('f').addEventListener('c2f:mudou', (ev) => evento(ev.detail.valor));
    document.querySelector('[data-c2f-filtro="ativos"]').click();
    expect(f.valor()).toBe('ativos');
    expect(document.querySelector('[data-c2f-filtro="todos"]').getAttribute('aria-pressed')).toBe('false');
    expect(mudou).toHaveBeenCalledWith('ativos');
    expect(evento).toHaveBeenCalledWith('ativos');
  });

  it('desabilitado não muda; múltiplo liga e desliga cada um', () => {
    document.body.innerHTML = grupo('multiplo');
    const c = carregar();
    const f = c.de(document.getElementById('f'));
    document.querySelector('[data-c2f-filtro="inativos"]').click();
    expect(f.valor()).toEqual(['todos']);
    document.querySelector('[data-c2f-filtro="ativos"]').click();
    expect(f.valor()).toEqual(['todos', 'ativos']);
    document.querySelector('[data-c2f-filtro="todos"]').click();
    expect(f.valor()).toEqual(['ativos']);
    f.definir([], true);
    expect(f.valor()).toEqual([]);
  });

  it('CSS: pills com aria-pressed/aria-current na cor de ação', () => {
    const fonte = ler('gestor/assets/interface/controles.css');
    expect(fonte).toMatch(/\.c2fc-filtros \{ display: flex; flex-wrap: wrap;/);
    expect(fonte).toMatch(/\.c2fc-filtro\[aria-pressed="true"\], \.c2fc-filtro\[aria-current="page"\][^{]*\{[^}]*var\(--c2fc-acao\)/);
  });
});

describe('REQ-352: passos', () => {
  it('CSS: concluído e atual pelos tokens de ação; no celular empilha', () => {
    const fonte = ler('gestor/assets/interface/controles.css');
    expect(fonte).toMatch(/\.c2fc-passo\[data-estado="concluido"\] \.c2fc-passo-marcador \{[^}]*background: var\(--c2fc-acao\)/);
    expect(fonte).toMatch(/\.c2fc-passo\[data-estado="atual"\] \.c2fc-passo-marcador \{[^}]*var\(--c2fc-acao-anel\)/);
    expect(fonte).toMatch(/@media \(max-width: 639\.98px\) \{\n\s+\.c2fc-passos \{ flex-direction: column;/);
  });
});
