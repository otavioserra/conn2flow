import { readFileSync } from 'node:fs';
import path from 'node:path';
import vm from 'node:vm';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

/**
 * REQ-396 (BATCH-406): contrato de foco dos avisos e diálogos. Cada arquivo também precisa funcionar sem os outros.
 * O teclado real, a árvore de acessibilidade e a camada de cima são medidos em tests/E2E/req396-foco-dialogos.spec.js.
 */
const pasta = process.env.C2F_REQ396_JS;
const ler = (p) => readFileSync(pasta ? path.join(pasta, path.basename(p)) : p, 'utf8').replace(/\r\n/g, '\n');
const DADOS = { title: 'Título', text: 'Texto', retry: 'Tentar', retry_after: 8 };
const rodar = (p) => vm.runInThisContext(ler(p), { filename: p });

/** global.js real com jQuery e XHR simulados. */
function carregarGlobal() {
  let ajaxError;
  const consultas = [];
  const jquery = () => ({ ajaxError: (f) => { ajaxError = f; }, on: () => {} });
  jquery.ajaxPrefilter = () => {};
  class Xhr {
    open() {}
    setRequestHeader() {}
    send() { consultas.push(this); }
    getResponseHeader() { return this.manutencao ? '1' : null; }
    responder(status, manutencao = false) { Object.assign(this, { readyState: 4, status, manutencao }); this.onreadystatechange(); }
  }
  const fonte = ler('gestor/assets/global/global.js');
  const fim = fonte.search(/\n\n\$\(document\)\.ready/);
  const teclas = [];
  const janela = { gestor: { raiz: '/' }, jQuery: jquery, location: { href: 'http://localhost/a/', origin: 'http://localhost', pathname: '/a/' },
    addEventListener: (tipo, f) => { if (tipo === 'keydown') teclas.push(f); }, removeEventListener: (tipo, f) => { if (tipo === 'keydown') teclas.splice(teclas.indexOf(f), 1); } };
  janela.parent = janela.top = janela;
  vm.runInNewContext(fim > 0 ? fonte.slice(0, fim) : fonte, { window: janela, document, gestor: janela.gestor, XMLHttpRequest: Xhr, Headers, URL, setInterval, clearInterval, setTimeout, $: () => ({ ready() {} }) });
  window.gestorFoco = janela.gestorFoco;
  return { consultas, teclas, manutencao: () => ajaxError(null, { status: 503, responseJSON: DADOS, getResponseHeader: (n) => (n === 'X-C2F-Maintenance' ? '1' : null) }, { url: '/x' }) };
}
const id = (i) => document.getElementById(i);
// Comparação por identidade fora do expect: a falha imprimiria o DOM inteiro.
const focado = (el) => document.activeElement === el;
const tecla = (key) => { const ev = new window.KeyboardEvent('keydown', { key, bubbles: true, cancelable: true }); document.activeElement.dispatchEvent(ev); return ev; };

// Cada teste recarrega os arquivos no mesmo documento: os ouvintes do anterior saem junto com ele.
const ouvintes = [];
const adicionar = document.addEventListener.bind(document);

beforeEach(() => {
  vi.useFakeTimers();
  document.addEventListener = (...a) => { ouvintes.push(a); adicionar(...a); };
  delete window.gestorFoco;
  delete window.c2fControles;
  delete window.jQuery;
  delete window.gestorInterfaceTailwind;
  window.gestor = {};
  document.body.innerHTML = '<main><button id="origem">a</button><button id="outro">b</button></main>';
});
afterEach(() => { for (const a of ouvintes.splice(0)) document.removeEventListener(...a); document.addEventListener = adicionar; vi.useRealTimers(); document.body.innerHTML = ''; });

describe('REQ-396: aviso de manutenção', () => {
  const aviso = () => document.querySelector('[data-c2f-maintenance-notice]');

  it('nome e descrição vêm da resposta; o foco entra e volta', () => {
    const { consultas, manutencao, teclas } = carregarGlobal();
    id('origem').focus();
    manutencao();
    expect(['aria-labelledby', 'aria-describedby'].map((a) => id(aviso().getAttribute(a)).textContent)).toEqual(['Título', 'Texto']);
    expect(focado(aviso().querySelector('button'))).toBe(true);
    expect(teclas).toHaveLength(1);
    aviso().querySelector('button').click();
    consultas[0].responder(200);
    expect(!!aviso()).toBe(false);
    expect(focado(id('origem'))).toBe(true);
    expect(teclas).toHaveLength(0);
  });

  it('ao fechar, os ouvintes de foco e de `close` saem do documento', () => {
    const { consultas, manutencao } = carregarGlobal();
    const antes = ouvintes.length, retirar = vi.spyOn(document, 'removeEventListener');
    manutencao();
    const doAviso = ouvintes.slice(antes);
    expect(doAviso.map(([tipo]) => tipo).sort()).toEqual(['close', 'focusin']);
    aviso().querySelector('button').click();
    consultas[0].responder(200);
    const retirados = retirar.mock.calls;
    retirar.mockRestore();
    for (const [tipo, f, captura] of doAviso) expect(retirados.some((r) => r[0] === tipo && r[1] === f && r[2] === captura), tipo).toBe(true);
  });

  it('foco que tenta sair volta ao aviso, e o alvo vira o ponto de retorno', () => {
    const { consultas, manutencao } = carregarGlobal();
    id('origem').focus();
    manutencao();
    id('outro').focus();
    expect(focado(aviso().querySelector('button'))).toBe(true);
    vi.advanceTimersByTime(8000);
    consultas[0].responder(200);
    expect(focado(id('outro'))).toBe(true);
  });

  it('outra trava de foco na página não entra em disputa sem fim', () => {
    const { manutencao } = carregarGlobal();
    let voltas = 0;
    document.addEventListener('focusin', (ev) => { if (!ev.target.closest('main') && ++voltas < 50) id('outro').focus(); }, true);
    manutencao();
    id('origem').focus();
    expect(voltas).toBeLessThan(5);
  });

  it('consulta atrasada de um aviso já fechado não fecha o aviso novo', () => {
    const { consultas, manutencao } = carregarGlobal();
    manutencao();
    aviso().querySelector('button').click();
    aviso().querySelector('button').click();
    consultas[0].responder(200);
    expect(!!aviso()).toBe(false);
    manutencao();
    consultas[1].responder(200);
    expect(!!aviso()).toBe(true);
  });

  it('acionador removido: foco no <main>, com tabindex só enquanto dura', () => {
    const { consultas, manutencao } = carregarGlobal();
    id('origem').focus();
    manutencao();
    id('origem').remove();
    aviso().querySelector('button').click();
    consultas[0].responder(200);
    const principal = document.querySelector('main');
    expect(focado(principal)).toBe(true);
    id('outro').focus();
    expect(principal.hasAttribute('tabindex')).toBe(false);
  });

  it('aviso arrancado da página volta na consulta seguinte e em nova resposta', () => {
    const { consultas, manutencao } = carregarGlobal();
    manutencao();
    aviso().remove();
    manutencao();
    expect(document.querySelectorAll('[data-c2f-maintenance-notice]')).toHaveLength(1);
    aviso().remove();
    vi.advanceTimersByTime(8000);
    consultas[0].responder(503, true);
    expect(document.querySelectorAll('[data-c2f-maintenance-notice]')).toHaveLength(1);
  });
});

for (const comGlobal of [true, false]) describe(`REQ-396: diálogos ${comGlobal ? 'com' : 'sem'} global.js`, () => {
  beforeEach(() => { if (comGlobal) carregarGlobal(); });

  it('confirmar({ perigo }) começa em Cancelar; sem perigo, no OK; os dois têm descrição', async () => {
    rodar('gestor/assets/interface/controles.js');
    for (const [perigo, alvo] of [[true, 'cancelar'], [false, 'ok']]) {
      id('origem').focus();
      const resposta = window.c2fControles.dialogo.confirmar('Excluir?', { perigo });
      expect(document.activeElement.hasAttribute(`data-c2fc-${alvo}`)).toBe(true);
      const caixa = document.querySelector('.c2fc-dialogo');
      expect(id(caixa.getAttribute('aria-describedby')).textContent).toBe('Excluir?');
      document.activeElement.click();
      expect(await resposta).toBe(!perigo);
      expect(focado(id('origem'))).toBe(true);
    }
  });

  it('o alerta sem ação destrutiva continua no OK, e fechar um diálogo não rouba o foco de outro lugar', async () => {
    rodar('gestor/assets/interface/controles.js');
    id('origem').focus();
    const resposta = window.c2fControles.dialogo.alerta('x');
    const ok = document.querySelector('[data-c2fc-ok]');
    expect(focado(ok)).toBe(true);
    id('outro').focus();
    ok.click();
    await resposta;
    expect(focado(id('outro'))).toBe(true);
  });

  describe('interface-tailwind.js', () => {
    const el = (nome) => document.querySelector(`[data-c2f-modal="${nome}"]`);
    beforeEach(() => {
      const componente = (nome) => readFileSync(`gestor/resources/pt-br/components/interface-${nome}-modal-tailwind/interface-${nome}-modal-tailwind.html`, 'utf8');
      document.body.insertAdjacentHTML('beforeend', componente('alerta') + componente('delecao') + componente('carregando'));
      id('origem').className = 'excluir';
      id('origem').setAttribute('data-href', '/x?opcao=excluir');
      rodar('gestor/assets/interface/interface-tailwind.js');
    });

    it('exclusão: origem é o botão clicado, foco em Cancelar, Tab circula, Esc cancela', () => {
      const abrir = vi.spyOn(window, 'open').mockReturnValue(null);
      id('origem').click();
      const [cancelar, confirmar] = el('delecao').querySelectorAll('button');
      expect(focado(cancelar)).toBe(true);
      const caixa = el('delecao').querySelector('[role="alertdialog"]');
      expect(['aria-labelledby', 'aria-describedby'].map((a) => id(caixa.getAttribute(a)).tagName)).toEqual(['H2', 'P']);
      expect(tecla('Tab').defaultPrevented).toBe(true);
      expect(focado(confirmar)).toBe(true);
      tecla('Tab');
      expect(focado(cancelar)).toBe(true);
      tecla('Escape');
      expect(el('delecao').classList.contains('hidden')).toBe(true);
      expect(focado(id('origem'))).toBe(true);
      expect(abrir).not.toHaveBeenCalled();
      abrir.mockRestore();
    });

    it('Esc fecha só o de cima, e o foco volta ao de baixo', () => {
      id('origem').click();
      window.gestorInterfaceTailwind.alerta({ msg: 'x' });
      window.gestorInterfaceTailwind.alerta({ msg: 'y' });
      tecla('Escape');
      expect([el('alerta'), el('delecao')].map((e) => e.classList.contains('hidden'))).toEqual([true, false]);
      expect(focado(el('delecao').querySelector('button'))).toBe(true);
      tecla('Escape');
      expect(focado(id('origem'))).toBe(true);
      expect(tecla('Tab').defaultPrevented).toBe(false);
    });

    it('o carregando não mexe no foco e o Esc ainda o esconde', () => {
      id('origem').focus();
      window.gestorInterfaceTailwind.carregarAbrir();
      expect(focado(id('origem'))).toBe(true);
      tecla('Escape');
      expect(el('carregando').classList.contains('hidden')).toBe(true);
    });

    it('prefere o botão de negar mesmo quando o de aprovar vem antes; sem ele, a caixa', () => {
      const negar = el('delecao').querySelector('[data-c2f-modal-negar]');
      negar.parentNode.append(negar);
      id('origem').click();
      expect(focado(negar)).toBe(true);
      tecla('Escape');
      negar.remove();
      id('origem').click();
      expect(focado(el('delecao').querySelector('[role="alertdialog"]'))).toBe(true);
    });

    it('com um <dialog> por cima, o Esc não fecha o diálogo de baixo; o que fecha devolve o hospedado à página', () => {
      id('origem').click();
      document.body.insertAdjacentHTML('beforeend', '<dialog id="d" open><button id="no-dialogo">x</button></dialog>');
      const d = id('d'), original = d.matches.bind(d);
      d.matches = (s) => (s === ':modal' ? d.open : original(s));
      id('no-dialogo').focus();
      expect(tecla('Escape').defaultPrevented).toBe(false);
      expect(el('delecao').classList.contains('hidden')).toBe(false);
      window.gestorInterfaceTailwind.alerta({ msg: 'x' });
      expect(d.contains(el('alerta'))).toBe(true);
      d.removeAttribute('open');
      d.dispatchEvent(new window.Event('close'));
      expect(d.contains(el('alerta'))).toBe(false);
      expect(focado(el('alerta').querySelector('button'))).toBe(true);
    });

    it('exclusão dispara uma vez por abertura, e de novo quando a página volta ou o diálogo reabre', () => {
      const abrir = vi.spyOn(window, 'open').mockReturnValue(null);
      const confirmar = el('delecao').querySelector('[data-c2f-modal-aprovar]');
      id('origem').click();
      confirmar.click(); confirmar.click();
      expect(abrir).toHaveBeenCalledTimes(1);
      window.dispatchEvent(new window.Event('pageshow'));
      confirmar.click();
      expect(abrir).toHaveBeenCalledTimes(2);
      tecla('Escape');
      id('origem').click();
      confirmar.click();
      expect(abrir).toHaveBeenCalledTimes(3);
      abrir.mockRestore();
    });

    it('nome dado pelo projeto é preservado', () => {
      const caixa = el('alerta').querySelector('[role="alertdialog"]');
      caixa.setAttribute('aria-label', 'Do projeto');
      window.gestorInterfaceTailwind.alerta({ msg: 'x' });
      expect([caixa.getAttribute('aria-label'), caixa.hasAttribute('aria-labelledby'), caixa.hasAttribute('aria-describedby')]).toEqual(['Do projeto', false, true]);
    });
  });
});
