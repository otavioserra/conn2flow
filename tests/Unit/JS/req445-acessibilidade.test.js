import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';

/** REQ-445 (BL-107): os efeitos do jQuery no painel seguem a leitura única de movimento reduzido (preferência ou sistema). */
const codigo = readFileSync('gestor/assets/interface/controles.js', 'utf8');
const raiz = document.documentElement, matchMedia = window.matchMedia;
let sistema, ouvintes;

function abrir({ painel = true, desligadoPorOutro = false } = {}) {
  document.body.innerHTML = painel ? '<div id="c2f-admin-shell"></div>' : '<main></main>';
  // Só o que o controles.js consulta no jQuery sem o Fomantic.
  window.jQuery = Object.assign(() => ({}), { fn: { dropdown() {}, modal() {} }, fx: { off: desligadoPorOutro } });
  delete window.c2fControles;
  delete document.c2fcMovimentoObservado;
  vm.runInThisContext(codigo, { filename: 'controles.js' });
  return window.jQuery.fx;
}
const mudarSistema = (valor) => { sistema = valor; ouvintes.forEach((fn) => fn({ matches: valor })); };
function mudarPreferencia(valor) {
  if (valor) raiz.setAttribute('data-c2f-reduced-motion', '1'); else raiz.removeAttribute('data-c2f-reduced-motion');
  document.dispatchEvent(new CustomEvent('c2f:preferencia-atualizada', { detail: { chave: 'ui_reduzir_animacoes', valor: valor ? '1' : '0' } }));
}

beforeEach(() => {
  sistema = false;
  ouvintes = [];
  window.matchMedia = (q) => ({ get matches() { return sistema && /reduce/.test(q); }, media: q, addEventListener: (_t, fn) => ouvintes.push(fn), removeEventListener() {} });
});
afterEach(() => {
  raiz.removeAttribute('data-c2f-reduced-motion');
  window.matchMedia = matchMedia;
  delete window.jQuery;
  delete window.c2fControles;
});

describe('jQuery.fx.off no painel', () => {
  it('sem redução pedida nada muda; acompanha a preferência na hora', () => {
    const fx = abrir();
    expect(fx.off).toBe(false);
    mudarPreferencia(true);
    expect(fx.off).toBe(true);
    mudarPreferencia(false);
    expect(fx.off).toBe(false);
  });

  it('acompanha o sistema, e uma origem não religa o que a outra ainda pede', () => {
    sistema = true;
    const fx = abrir();
    expect(fx.off).toBe(true);
    mudarPreferencia(true);
    mudarSistema(false);
    expect(fx.off).toBe(true);
    mudarPreferencia(false);
    expect(fx.off).toBe(false);
    mudarSistema(true);
    expect(fx.off).toBe(true);
  });

  it('não religa o que outro código desligou', () => {
    const fx = abrir({ desligadoPorOutro: true });
    mudarPreferencia(true);
    mudarPreferencia(false);
    expect(fx.off).toBe(true);
  });

  it('página pública fica como está', () => {
    sistema = true;
    expect(abrir({ painel: false }).off).toBe(false);
  });
});

describe('módulo distribuído', () => {
  it('a leitura é a dos controles quando eles estão na página', () => {
    const fonte = readFileSync('gestor/assets/global/distributed-frame.js', 'utf8').replace(/\r\n/g, '\n');
    const inicio = fonte.indexOf('    function reducedMotion() {'), corpo = fonte.slice(inicio, fonte.indexOf('\n    }\n', inicio) + 6);
    const ler = new Function(`${corpo}\nreturn reducedMotion;`)();
    expect(ler()).toBe(false);
    sistema = true;
    expect(ler()).toBe(true);
    sistema = false;
    abrir();
    raiz.setAttribute('data-c2f-reduced-motion', '1');
    expect(ler()).toBe(true);
  });
});
