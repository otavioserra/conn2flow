import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import vm from 'node:vm';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

/**
 * REQ-352 (BATCH-362) — Frente 2.1.8: `[data-c2f-abas]` em barras cujas abas usam `data-tab` (marcação da
 * ponte Fomantic). O controle ganha seletor compacto, teclado e aria, mas a troca continua do módulo.
 */

const ler = (arquivo) => readFileSync(resolve(process.cwd(), arquivo), 'utf8').replace(/\r\n/g, '\n');

function carregar() {
  delete window.c2fControles;
  vm.runInThisContext(ler('gestor/assets/interface/controles.js'), { filename: 'controles.js' });
  return window.c2fControles;
}

const microtarefas = () => new Promise((r) => setTimeout(r, 0));

/** jQuery mínimo: só o que a ponte `$.fn.tab` usa (each, [0] e $(seletor)). */
function jqueryFalso() {
  function $(alvo) {
    const nos = typeof alvo === 'string' ? Array.from(document.querySelectorAll(alvo)) : (alvo && alvo.nodeType ? [alvo] : Array.from(alvo || []));
    const obj = Object.create($.fn);
    nos.forEach((n, i) => { obj[i] = n; });
    obj.length = nos.length;
    return obj;
  }
  $.fn = { each(fn) { for (let i = 0; i < this.length; i++) fn.call(this[i], i, this[i]); return this; } };
  return $;
}

// Barra como a do forms-editar: <a class="c2fc-aba item" data-tab>, painéis `.tab[data-tab]` irmãos da barra.
function barra(atributos = 'data-c2f-abas', n = 4) {
  const itens = Array.from({ length: n }, (_, i) => `<a class="c2fc-aba item${i === 0 ? ' active' : ''}" data-tab="t${i}"><svg viewBox="0 0 24 24"><path d="M${i} 1"/></svg> Aba ${i}</a>`).join('');
  const paineis = Array.from({ length: n }, (_, i) => `<div class="c2fc-painel-aba tab segment${i === 0 ? ' active' : ''}" data-tab="t${i}">P${i}</div>`).join('');
  return `<div class="c2fc-abas c2fc-abas-lista c2fc-anexa top attached tabular menu menuX" ${atributos}>${itens}</div>${paineis}`;
}

beforeEach(() => { window.sessionStorage.clear(); window.history.replaceState(null, '', '/forms/editar/'); });
afterEach(() => { document.body.innerHTML = ''; delete window.jQuery; });

describe('REQ-352: abas com data-tab (modo ponte)', () => {
  it('a ponte .tab() continua trocando; o controle acompanha aria-selected, seletor e emite mudou', async () => {
    window.jQuery = jqueryFalso();
    document.body.innerHTML = barra();
    const c = carregar();
    const onLoad = vi.fn();
    window.jQuery('.menuX .item').tab({ onLoad });
    const abas = c.de(document.querySelector('[data-c2f-abas]'));
    expect(abas).toBeTruthy();
    expect(abas.modoTab).toBe(true);
    expect(abas.valor()).toBe('t0');
    const itens = document.querySelectorAll('.menuX .item');
    expect(itens[0].getAttribute('aria-selected')).toBe('true');
    expect(itens[0].getAttribute('tabindex')).toBe('0');
    expect(itens[1].getAttribute('tabindex')).toBe('-1');
    expect(document.querySelector('.menuX').getAttribute('role')).toBe('tablist');

    const mudou = vi.fn();
    abas.on('mudou', mudou);
    itens[2].click();
    expect(onLoad).toHaveBeenCalledWith('t2', [], false);
    expect(document.querySelector('.tab[data-tab="t2"]').classList.contains('active')).toBe(true);
    await microtarefas();
    expect(itens[2].getAttribute('aria-selected')).toBe('true');
    expect(itens[0].getAttribute('aria-selected')).toBe('false');
    expect(mudou).toHaveBeenCalledWith('t2');
    expect(document.querySelector('.c2fc-abas-gatilho-atual').textContent).toBe('Aba 2');
  });

  it('seletor compacto (3+ abas) clica na aba original, então o JS do módulo roda', async () => {
    document.body.innerHTML = barra();
    carregar();
    const cliqueModulo = vi.fn((ev) => {
      // JS próprio do módulo (como admin-environment): troca as classes por conta própria.
      document.querySelectorAll('.menuX .item').forEach((i) => i.classList.toggle('active', i === ev.currentTarget));
    });
    document.querySelectorAll('.menuX .item').forEach((i) => i.addEventListener('click', cliqueModulo));
    const seletor = document.querySelector('.c2fc-abas-seletor');
    expect(seletor).toBeTruthy();
    expect(seletor.nextElementSibling.classList.contains('c2fc-abas-com-seletor')).toBe(true);
    expect(Array.from(seletor.querySelectorAll('.c2fc-abas-opcao')).map((o) => o.getAttribute('data-c2f-abas-opcao'))).toEqual(['t0', 't1', 't2', 't3']);
    seletor.querySelector('.c2fc-abas-gatilho').click();
    seletor.querySelector('[data-c2f-abas-opcao="t3"]').click();
    expect(cliqueModulo).toHaveBeenCalledTimes(1);
    await microtarefas();
    expect(seletor.querySelector('[aria-current="true"]').getAttribute('data-c2f-abas-opcao')).toBe('t3');
  });

  it('módulo que troca a aba por conta própria (só aria-selected, sem .active) é acompanhado', async () => {
    document.body.innerHTML = '<div class="c2fc-abas-lista" data-c2f-abas role="tablist">'
      + '<button type="button" role="tab" aria-selected="true" data-tab="site">Site</button>'
      + '<button type="button" role="tab" aria-selected="false" data-tab="usuario">Usuário</button>'
      + '<button type="button" role="tab" aria-selected="false" data-tab="email">E-mail</button></div>'
      + '<div role="tabpanel" data-tab="site"></div>';
    const c = carregar();
    const abas = c.de(document.querySelector('[data-c2f-abas]'));
    expect(abas.botoes).toHaveLength(3);
    expect(abas.valor()).toBe('site');
    document.querySelector('[data-tab="site"]').setAttribute('aria-selected', 'false');
    document.querySelector('[data-tab="email"]').setAttribute('aria-selected', 'true');
    await microtarefas();
    expect(abas.valor()).toBe('email');
    expect(document.querySelector('.c2fc-abas-gatilho-atual').textContent).toBe('E-mail');
  });

  it('não grava memória nem restaura aba por conta própria (a persistência é do módulo)', async () => {
    window.sessionStorage.setItem('c2f:abas:/forms/editar/:@0', 't3');
    window.history.replaceState(null, '', '/forms/editar/?tab=t2');
    document.body.innerHTML = barra();
    const c = carregar();
    const abas = c.de(document.querySelector('[data-c2f-abas]'));
    expect(abas.valor()).toBe('t0');
    document.querySelectorAll('.menuX .item')[1].classList.add('active');
    document.querySelectorAll('.menuX .item')[0].classList.remove('active');
    await microtarefas();
    expect(window.sessionStorage.getItem('c2f:abas:/forms/editar/:@0')).toBe('t3');
  });

  it('teclado: setas clicam na próxima aba e levam o foco; Enter clica', () => {
    document.body.innerHTML = barra();
    carregar();
    const itens = Array.from(document.querySelectorAll('.menuX .item'));
    const cliques = itens.map((i) => { const f = vi.fn(); i.addEventListener('click', f); return f; });
    itens[0].dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowRight', bubbles: true }));
    expect(cliques[1]).toHaveBeenCalledTimes(1);
    expect(document.activeElement).toBe(itens[1]);
    itens[0].dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowLeft', bubbles: true }));
    expect(cliques[3]).toHaveBeenCalledTimes(1);
    itens[2].dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));
    expect(cliques[2]).toHaveBeenCalledTimes(1);
  });

  it('data-c2f-abas num invólucro acha a barra; abas de outra barra aninhada num painel não entram no grupo', () => {
    const aninhada = '<div class="c2fc-abas-lista menuZ"><a class="item" data-tab="z1">Z1</a><a class="item" data-tab="z2">Z2</a></div>';
    document.body.innerHTML = `<section data-c2f-abas>${barra('').replace('>P1<', '>' + aninhada + '<')}</section>`;
    const c = carregar();
    const abas = c.de(document.querySelector('section'));
    expect(abas.modoTab).toBe(true);
    expect(abas.botoes.map((b) => b.getAttribute('data-tab'))).toEqual(['t0', 't1', 't2', 't3']);
  });

  it('as barras conformes (data-c2f-aba) seguem no modo de sempre: troca, painéis e memória', () => {
    document.body.innerHTML = '<div id="g" data-c2f-abas><div><button data-c2f-aba="a">A</button><button data-c2f-aba="b">B</button><button data-c2f-aba="c">C</button></div>'
      + '<div data-c2f-painel="a">PA</div><div data-c2f-painel="b">PB</div><div data-c2f-painel="c">PC</div></div>';
    const c = carregar();
    const abas = c.de(document.getElementById('g'));
    expect(abas.modoTab).toBeFalsy();
    abas.definir('b');
    expect(document.querySelector('[data-c2f-painel="b"]').hidden).toBe(false);
    expect(document.querySelector('[data-c2f-painel="a"]').hidden).toBe(true);
    expect(window.sessionStorage.getItem('c2f:abas:/forms/editar/:g')).toBe('b');
  });

  it('opt-out do seletor e barra com 2 abas ficam sem seletor', () => {
    document.body.innerHTML = barra('data-c2f-abas data-c2f-abas-sem-seletor-mobile') + barra('data-c2f-abas', 2).replace(/menuX/g, 'menuY');
    carregar();
    expect(document.querySelector('.c2fc-abas-seletor')).toBeNull();
  });
});
