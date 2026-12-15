import { readFileSync } from 'node:fs';
import { beforeEach, describe, expect, it } from 'vitest';

// REQ-349 — etapa de sequência do widget forms: avança na mesma página ou segue para a próxima.
const jquery = readFileSync('gestor/assets/vendor/jquery/3.7.1/jquery.min.js', 'utf8');
const $ = new Function('module', 'exports', jquery + '\nreturn module.exports;')({ exports: {} }, {});
const source = readFileSync('gestor/assets/interface/formulario.js', 'utf8');
const start = source.indexOf('function advanceSequence(');
const end = source.indexOf('function injectRecaptchaV2(', start);

let nav;
let dimmer;
function load(raiz = '/') {
  nav = { location: { href: '' } };
  dimmer = 0;
  return new Function('$', 'gestor', 'removeDimmer', 'window', source.slice(start, end) + '\nreturn advanceSequence;')(
    $, { raiz }, () => { dimmer++; }, nav);
}

function step(n, { next = '', url = '', hidden = false } = {}) {
  return `<div class="c2f-forms-step" data-c2f-sequence="onb" data-c2f-step="${n}" data-c2f-next-step="${next}" data-c2f-next-url="${url}"${hidden ? ' hidden' : ''}>`
    + `<form class="conn2flow-form" id="f${n}"><input type="hidden" name="_c2f_sequence_token" value=""><input name="campo${n}"></form></div>`;
}

describe('REQ-349 advanceSequence', () => {
  beforeEach(() => { document.body.innerHTML = ''; });

  it('reveals the next step on the same page and shares the token', () => {
    document.body.innerHTML = step(1, { next: '2' }) + step(2, { next: '3', hidden: true }) + step(3, { hidden: true });
    const advance = load();
    expect(advance($('#f1'), {}, { status: 'success', sequence_token: 'abc' })).toBe(true);
    expect($('[data-c2f-step="1"]').attr('hidden')).toBe('hidden');
    expect($('[data-c2f-step="2"]').attr('hidden')).toBeUndefined();
    expect($('[data-c2f-step="3"]').attr('hidden')).toBe('hidden');
    expect($('input[name="_c2f_sequence_token"]').map((_, el) => el.value).get()).toEqual(['abc', 'abc', 'abc']);
    expect(nav.location.href).toBe('');
    expect(dimmer).toBe(1);
  });

  it('follows next_url carrying c2f_seq under the site root', () => {
    document.body.innerHTML = step(1, { url: '/etapa-2/?plan=x' });
    const advance = load('/sub/');
    expect(advance($('#f1'), {}, { sequence_token: 't1' })).toBe(true);
    expect(nav.location.href).toBe('/sub/etapa-2/?plan=x&c2f_seq=t1');
  });

  it('leaves the default redirect for the last step and for forms outside a sequence', () => {
    document.body.innerHTML = step(3) + '<form class="conn2flow-form" id="solto"></form>';
    const advance = load();
    expect(advance($('#f3'), {}, { sequence_token: 't' })).toBe(false);
    expect(advance($('#solto'), {}, {})).toBe(false);
  });
});

// REQ-358 (par da Site REQ-254): sem pulo de rolagem ao avançar a etapa do quiz.
describe('REQ-358 advanceSequence scroll', () => {
  beforeEach(() => { document.body.innerHTML = ''; });

  function prepare(top, { margin = '96px', height = 800 } = {}) {
    document.body.innerHTML = step(1, { next: '2' }) + step(2, { hidden: true });
    const el = document.querySelector('[data-c2f-step="2"]');
    const calls = [];
    el.scrollIntoView = (opts) => calls.push(opts);
    el.getBoundingClientRect = () => ({ top, bottom: top + 300, left: 0, right: 0, width: 0, height: 300 });
    const focos = [];
    el.querySelector('input[name="campo2"]').focus = (opts) => focos.push(opts);
    nav = { location: { href: '' }, innerHeight: height, getComputedStyle: () => ({ scrollMarginTop: margin }) };
    const advance = new Function('$', 'gestor', 'removeDimmer', 'window', source.slice(start, end) + '\nreturn advanceSequence;')(
      $, { raiz: '/' }, () => {}, nav);
    advance($("#f1"), {}, { status: "success", sequence_token: "x" });
    return { calls, focos };
  }

  it('não rola quando a etapa nova já está visível abaixo do cabeçalho; foco sem rolagem', () => {
    const { calls, focos } = prepare(200);
    expect(calls).toEqual([]);
    expect(focos).toEqual([{ preventScroll: true }]);
  });

  it('alinha suave ao topo quando o topo da etapa ficou acima do cabeçalho fixo (scroll-margin)', () => {
    const { calls, focos } = prepare(-150);
    expect(calls).toEqual([{ behavior: 'smooth', block: 'start' }]);
    expect(focos).toEqual([{ preventScroll: true }]);
    expect(prepare(60).calls).toHaveLength(1);
  });

  it('alinha quando o topo está abaixo da metade da janela', () => {
    expect(prepare(600).calls).toHaveLength(1);
    expect(prepare(390, { height: 800 }).calls).toHaveLength(0);
  });
});
