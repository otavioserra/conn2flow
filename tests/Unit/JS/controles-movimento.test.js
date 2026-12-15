import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import vm from 'node:vm';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

/**
 * REQ-360 (BATCH-370) — camada de movimento de `gestor/assets/interface/controles.js`:
 * `c2fControles.movimento` (reduzido, deslizarIndicador, numero, escalonar, limparEscalonada), indicador
 * nas abas/subnav,
 * saída animada de diálogo e aviso e auto-hidratação de `[data-c2f-numero]`.
 * happy-dom não faz layout nem carrega o CSS: offsets, matchMedia, rAF e getComputedStyle são dublês.
 */

function carregar() {
  delete window.c2fControles;
  delete window.jQuery;
  const codigo = readFileSync(resolve(process.cwd(), 'gestor/assets/interface/controles.js'), 'utf8');
  vm.runInThisContext(codigo, { filename: 'controles.js' });
  return window.c2fControles;
}

const originais = {};
let fila = [];
let proximoId = 1;

/** rAF manual: `quadros(ts)` executa a fila atual com o timestamp dado. */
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

/** Simula o CSS da 1A com animação de saída declarada. */
function comAnimacaoDeSaida() {
  return vi.spyOn(window, 'getComputedStyle').mockImplementation(() => ({
    animationName: 'c2fc-sair', animationDuration: '0.2s', animationDelay: '0s', transitionDuration: '0s', transitionDelay: '0s'
  }));
}

function geometria(no, { x = 0, y = 0, w = 80, h = 32 } = {}) {
  Object.defineProperty(no, 'offsetLeft', { configurable: true, get: () => x });
  Object.defineProperty(no, 'offsetTop', { configurable: true, get: () => y });
  Object.defineProperty(no, 'offsetWidth', { configurable: true, get: () => w });
  Object.defineProperty(no, 'offsetHeight', { configurable: true, get: () => h });
}

const vars = (span) => ['x', 'y', 'w', 'h'].map((k) => span.style.getPropertyValue(`--c2fc-ind-${k}`));

beforeEach(() => {
  originais.raf = window.requestAnimationFrame;
  originais.caf = window.cancelAnimationFrame;
  originais.mm = window.matchMedia;
  originais.ro = window.ResizeObserver;
  document.body.innerHTML = '';
  document.documentElement.lang = 'pt-BR';
  window.history.replaceState(null, '', '/');
  window.sessionStorage.clear();
  window.gestor = { controlesTextos: {} };
  reduzir(false);
  instalarRaf();
});

afterEach(() => {
  window.requestAnimationFrame = originais.raf;
  window.cancelAnimationFrame = originais.caf;
  window.matchMedia = originais.mm;
  window.ResizeObserver = originais.ro;
  vi.restoreAllMocks();
});

describe('movimento.reduzido', () => {
  it('lê prefers-reduced-motion e é seguro sem matchMedia ou com exceção', () => {
    const m = carregar().movimento;
    expect(m.reduzido()).toBe(false);
    reduzir(true);
    expect(m.reduzido()).toBe(true);
    delete window.matchMedia;
    window.matchMedia = undefined;
    expect(m.reduzido()).toBe(false);
    window.matchMedia = () => { throw new Error('sem suporte'); };
    expect(m.reduzido()).toBe(false);
  });
});

describe('movimento.numero', () => {
  it('interpola até o valor final com casas, prefixo e sufixo (pt-BR)', async () => {
    const m = carregar().movimento;
    const alvo = document.createElement('span');
    const p = m.numero(alvo, 1234.5, { casas: 2, prefixo: 'R$ ', sufixo: '!', duracao: 600 });
    quadro(0);
    expect(alvo.textContent).toBe('R$ 0,00!');
    quadro(300);
    const meio = Number(alvo.textContent.replace(/[^\d,]/g, '').replace(',', '.'));
    expect(meio).toBeGreaterThan(617); // easeOutCubic: passa da metade na metade do tempo
    expect(meio).toBeLessThan(1234.5);
    quadro(600);
    expect(alvo.textContent).toBe('R$ 1.234,50!');
    await expect(p).resolves.toBe(true);
  });

  it('formatar(fn) substitui a formatação', () => {
    const m = carregar().movimento;
    const alvo = document.createElement('span');
    reduzir(true);
    m.numero(alvo, 7, { formatar: (v) => `[${v}]` });
    expect(alvo.textContent).toBe('[7]');
  });

  it('chamada concorrente cancela a anterior e continua do valor exibido, sem voltar a 0', async () => {
    const m = carregar().movimento;
    const alvo = document.createElement('span');
    const primeira = m.numero(alvo, 100, { duracao: 1000 });
    quadro(0);
    quadro(500);
    const exibido = Number(alvo.textContent);
    expect(exibido).toBeGreaterThan(80);
    const segunda = m.numero(alvo, 200, { duracao: 1000 });
    await expect(primeira).resolves.toBe(false);
    quadro(1000); // 1º quadro da nova animação: parte do valor corrente
    expect(Number(alvo.textContent)).toBeGreaterThanOrEqual(exibido);
    quadro(1500);
    expect(Number(alvo.textContent)).toBeGreaterThan(exibido);
    quadro(2000);
    expect(alvo.textContent).toBe('200');
    await expect(segunda).resolves.toBe(true);
  });

  it('sob reduced motion ou sem requestAnimationFrame escreve o final na hora', () => {
    const m = carregar().movimento;
    const a = document.createElement('span');
    reduzir(true);
    m.numero(a, 42);
    expect(a.textContent).toBe('42');
    expect(fila).toHaveLength(0);
    reduzir(false);
    const b = document.createElement('span');
    window.requestAnimationFrame = undefined;
    m.numero(b, 3.5);
    expect(b.textContent).toBe('3,5');
  });
});

describe('movimento.escalonar', () => {
  it('aplica classe e variáveis por índice, com teto, e limpa depois', () => {
    vi.useFakeTimers();
    const m = carregar().movimento;
    const lista = document.createElement('ul');
    for (let i = 0; i < 15; i++) lista.appendChild(document.createElement('li'));
    document.body.appendChild(lista);
    expect(m.escalonar(lista, 'li')).toBe(15);
    const itens = lista.querySelectorAll('li');
    expect(itens[0].classList.contains('c2fc-entrada-escalonada')).toBe(true);
    expect(itens[14].style.getPropertyValue('--c2fc-stagger-i')).toBe('14');
    expect(itens[14].style.getPropertyValue('--c2fc-stagger-passo')).toBe('20ms');
    expect(itens[14].style.getPropertyValue('--c2fc-stagger-teto')).toBe('220ms');
    // animationend do próprio item limpa só ele
    itens[1].dispatchEvent(new Event('animationend'));
    expect(itens[1].classList.contains('c2fc-entrada-escalonada')).toBe(false);
    // reserva: teto (220) + duração (280) + margem — nunca espera i*passo de lista longa
    vi.advanceTimersByTime(600);
    expect(lista.querySelectorAll('.c2fc-entrada-escalonada')).toHaveLength(0);
    expect(itens[14].style.getPropertyValue('--c2fc-stagger-i')).toBe('');
  });

  it('respeita passoMs/tetoMs e não aplica nada sob reduced motion', () => {
    const m = carregar().movimento;
    const lista = document.createElement('div');
    lista.innerHTML = '<p></p><p></p>';
    expect(m.escalonar(lista, null, { passoMs: 35, tetoMs: 100 })).toBe(2);
    expect(lista.children[1].style.getPropertyValue('--c2fc-stagger-passo')).toBe('35ms');
    expect(lista.children[1].style.getPropertyValue('--c2fc-stagger-teto')).toBe('100ms');
    const outra = document.createElement('div');
    outra.innerHTML = '<p></p><p></p>';
    reduzir(true);
    expect(m.escalonar(outra, 'p')).toBe(0);
    expect(outra.querySelector('.c2fc-entrada-escalonada')).toBeNull();
  });

  it('M2: a reserva de limpeza usa a duração computada do CSS quando ela passa do mínimo', () => {
    vi.useFakeTimers();
    // CSS com entrada de 0,6 s + atraso de 0,1 s: a reserva fixa de 280 ms limparia no meio da animação.
    vi.spyOn(window, 'getComputedStyle').mockImplementation(() => ({
      animationName: 'c2fc-entrar', animationDuration: '0.6s', animationDelay: '0.1s', transitionDuration: '0s', transitionDelay: '0s'
    }));
    const m = carregar().movimento;
    const lista = document.createElement('ul');
    lista.innerHTML = '<li></li><li></li>';
    document.body.appendChild(lista);
    m.escalonar(lista, 'li');
    vi.advanceTimersByTime(500);
    expect(lista.querySelectorAll('.c2fc-entrada-escalonada')).toHaveLength(2);
    vi.advanceTimersByTime(400); // 700 ms medidos + 100 de margem
    expect(lista.querySelectorAll('.c2fc-entrada-escalonada')).toHaveLength(0);
    vi.useRealTimers();
  });

  it('M2: duracaoMs segue como mínimo quando o CSS declara menos (ou nada)', () => {
    vi.useFakeTimers();
    vi.spyOn(window, 'getComputedStyle').mockImplementation(() => ({
      animationName: 'c2fc-entrar', animationDuration: '0.05s', animationDelay: '0s', transitionDuration: '0s', transitionDelay: '0s'
    }));
    const m = carregar().movimento;
    const lista = document.createElement('ul');
    lista.innerHTML = '<li></li>';
    document.body.appendChild(lista);
    m.escalonar(lista, 'li', { duracaoMs: 400 });
    vi.advanceTimersByTime(450);
    expect(lista.querySelectorAll('.c2fc-entrada-escalonada')).toHaveLength(1);
    vi.advanceTimersByTime(100);
    expect(lista.querySelectorAll('.c2fc-entrada-escalonada')).toHaveLength(0);
    vi.useRealTimers();
  });

  it('M4: limparEscalonada retira classe e variáveis na hora e cancela a reserva', () => {
    vi.useFakeTimers();
    const m = carregar().movimento;
    const lista = document.createElement('ul');
    lista.innerHTML = '<li></li><li></li><li class="c2fc-entrada-escalonada" style="--c2fc-stagger-i: 9"></li>';
    document.body.appendChild(lista);
    m.escalonar(lista, 'li:not(:last-child)');
    expect(m.limparEscalonada(lista)).toBe(3);
    expect(lista.querySelectorAll('.c2fc-entrada-escalonada')).toHaveLength(0);
    lista.querySelectorAll('li').forEach((li) => {
      expect(li.style.getPropertyValue('--c2fc-stagger-i')).toBe('');
      expect(li.style.getPropertyValue('--c2fc-stagger-passo')).toBe('');
    });
    expect(vi.getTimerCount()).toBe(0);
    expect(m.limparEscalonada(lista)).toBe(0);
    expect(m.limparEscalonada(null)).toBe(0);
    vi.useRealTimers();
  });
});

describe('movimento.deslizarIndicador', () => {
  function montar() {
    document.body.innerHTML = '<div id="c"><button id="a">A</button><button id="b">B</button><button id="d">D</button></div>';
    const [a, b, d] = ['a', 'b', 'd'].map((id) => document.getElementById(id));
    geometria(a, { x: 0, y: 0, w: 60 });
    geometria(b, { x: 70, y: 0, w: 90 });
    geometria(d, { x: 0, y: 40, w: 50 }); // segunda linha (flex-wrap)
    return { c: document.getElementById('c'), a, b, d };
  }

  it('cria um span só, escreve as variáveis e anima só na mesma linha', () => {
    const m = carregar().movimento;
    const { c, a, b, d } = montar();
    const h = m.deslizarIndicador(c, a);
    const span = c.querySelector('.c2fc-indicador-deslizante');
    expect(c.classList.contains('c2fc-com-indicador')).toBe(true);
    expect(span.getAttribute('aria-hidden')).toBe('true');
    expect(vars(span)).toEqual(['0px', '0px', '60px', '32px']);
    expect(span.classList.contains('c2fc-indicador-instantaneo')).toBe(true); // primeira colocação
    quadro(16); quadro(32);
    expect(span.classList.contains('c2fc-indicador-instantaneo')).toBe(false);

    expect(m.deslizarIndicador(c, b)).toBe(h);
    expect(c.querySelectorAll('.c2fc-indicador-deslizante')).toHaveLength(1);
    expect(vars(span)).toEqual(['70px', '0px', '90px', '32px']);
    expect(span.classList.contains('c2fc-indicador-instantaneo')).toBe(false);
    expect(span.classList.contains('c2fc-indicador-trocando')).toBe(false);

    h.atualizar(d); // mudou de linha: sem diagonal
    expect(span.classList.contains('c2fc-indicador-trocando')).toBe(true);
    expect(span.classList.contains('c2fc-indicador-instantaneo')).toBe(true);
    expect(vars(span)).toEqual(['0px', '40px', '50px', '32px']);
    quadro(48); quadro(64);
    expect(span.classList.contains('c2fc-indicador-trocando')).toBe(false);
    expect(span.classList.contains('c2fc-indicador-instantaneo')).toBe(false);
  });

  it('reduced motion: sempre instantâneo e sem troca de linha animada', () => {
    const m = carregar().movimento;
    const { c, a, b } = montar();
    m.deslizarIndicador(c, a);
    quadro(16); quadro(32);
    reduzir(true);
    m.deslizarIndicador(c, b);
    const span = c.querySelector('.c2fc-indicador-deslizante');
    expect(span.classList.contains('c2fc-indicador-instantaneo')).toBe(true);
  });

  it('item ausente ou oculto esconde o indicador sem erro; destruir limpa tudo', () => {
    const desconectar = vi.fn();
    const observar = vi.fn();
    window.ResizeObserver = function (cb) { this.cb = cb; this.observe = observar; this.unobserve = vi.fn(); this.disconnect = desconectar; };
    const m = carregar().movimento;
    const { c, a } = montar();
    const h = m.deslizarIndicador(c, a);
    expect(observar).toHaveBeenCalledWith(c);
    expect(observar).toHaveBeenCalledWith(a);
    const span = c.querySelector('.c2fc-indicador-deslizante');
    geometria(a, { w: 0 });
    h.atualizar(a);
    expect(span.style.opacity).toBe('0');
    expect(() => m.deslizarIndicador(c, null)).not.toThrow();
    h.destruir();
    expect(c.querySelector('.c2fc-indicador-deslizante')).toBeNull();
    expect(c.classList.contains('c2fc-com-indicador')).toBe(false);
    expect(desconectar).toHaveBeenCalled();
  });

  it('resize agrupa a medição num quadro e reposiciona instantâneo', () => {
    let cb = null;
    window.ResizeObserver = function (fn) { cb = fn; this.observe = () => {}; this.unobserve = () => {}; this.disconnect = () => {}; };
    const m = carregar().movimento;
    const { c, a } = montar();
    m.deslizarIndicador(c, a);
    quadro(16); quadro(32);
    const e = (target, width) => ({ target, contentRect: { width, height: 32 } });
    cb([e(c, 300), e(a, 60)]); // notificação inicial de observe(): só registra o tamanho
    expect(fila).toHaveLength(0);
    geometria(a, { x: 10, y: 0, w: 120 });
    cb([e(c, 360)]); cb([e(a, 120)]); // dois avisos de resize no mesmo quadro
    expect(fila).toHaveLength(1);
    quadro(48);
    const span = c.querySelector('.c2fc-indicador-deslizante');
    expect(vars(span)).toEqual(['10px', '0px', '120px', '32px']);
    expect(span.classList.contains('c2fc-indicador-instantaneo')).toBe(true);
    cb([e(c, 360)]); // mesmo tamanho: nada a fazer
    quadro(64); quadro(80);
    expect(fila).toHaveLength(0);
  });

  it('M8: observa o item ativo (troca o alvo a cada atualização) e reposiciona quando só a aba cresce', () => {
    let cb = null;
    const observados = new Set();
    window.ResizeObserver = function (fn) {
      cb = fn;
      this.observe = (n) => observados.add(n);
      this.unobserve = (n) => observados.delete(n);
      this.disconnect = () => observados.clear();
    };
    const m = carregar().movimento;
    const { c, a, b } = montar();
    const h = m.deslizarIndicador(c, a);
    expect([...observados]).toEqual([c, a]);
    quadro(16); quadro(32);
    h.atualizar(b);
    expect([...observados]).toEqual([c, b]);
    const span = c.querySelector('.c2fc-indicador-deslizante');
    expect(span.classList.contains('c2fc-indicador-instantaneo')).toBe(false); // deslize em curso
    // Notificação inicial do observe(b): não corta o deslize.
    cb([{ target: b, contentRect: { width: 90, height: 32 } }]);
    expect(fila.length).toBeLessThanOrEqual(1); // só a limpeza já agendada pelo mover
    quadro(48); quadro(64);
    expect(vars(span)).toEqual(['70px', '0px', '90px', '32px']);
    // Contador no rótulo alarga só a aba ativa: o container não muda, a aba sim.
    geometria(b, { x: 70, y: 0, w: 130 });
    cb([{ target: b, contentRect: { width: 130, height: 32 } }]);
    expect(fila).toHaveLength(1);
    quadro(80);
    expect(vars(span)).toEqual(['70px', '0px', '130px', '32px']);
    h.destruir();
    expect(observados.size).toBe(0);
  });

  it('M8: document.fonts.ready reposiciona uma vez, instantâneo', async () => {
    let liberar;
    const pronto = new Promise((r) => { liberar = r; });
    Object.defineProperty(document, 'fonts', { configurable: true, value: { ready: pronto } });
    try {
      const m = carregar().movimento;
      const { c, a } = montar();
      m.deslizarIndicador(c, a);
      quadro(16); quadro(32);
      const span = c.querySelector('.c2fc-indicador-deslizante');
      geometria(a, { x: 4, y: 0, w: 72 }); // fonte web chegou e alargou a aba
      liberar();
      await pronto;
      await Promise.resolve();
      expect(fila).toHaveLength(1);
      quadro(48);
      expect(vars(span)).toEqual(['4px', '0px', '72px', '32px']);
      expect(span.classList.contains('c2fc-indicador-instantaneo')).toBe(true);
    } finally {
      delete document.fonts;
    }
  });
});

describe('integração com abas e subnav', () => {
  it('abas: indicador na lista desktop acompanha a troca e sai no destruir', () => {
    document.body.innerHTML = '<div data-c2f-abas id="g"><div id="l"><button data-c2f-aba="a">A</button><button data-c2f-aba="b">B</button></div>'
      + '<div data-c2f-painel="a"></div><div data-c2f-painel="b"></div></div>';
    const [a, b] = document.querySelectorAll('[data-c2f-aba]');
    geometria(a, { x: 0, w: 50 });
    geometria(b, { x: 60, w: 70 });
    const c = carregar();
    const lista = document.getElementById('l');
    const span = lista.querySelector('.c2fc-indicador-deslizante');
    expect(span).not.toBeNull();
    expect(lista.classList.contains('c2fc-com-indicador')).toBe(true);
    expect(vars(span)[0]).toBe('0px');
    b.click();
    expect(vars(span)[0]).toBe('60px');
    expect(vars(span)[2]).toBe('70px');
    c.de(document.getElementById('g')).destruir();
    expect(lista.querySelector('.c2fc-indicador-deslizante')).toBeNull();
  });

  it('abas: lista oculta (seletor compacto <640 px) só esconde o indicador', () => {
    document.body.innerHTML = '<div data-c2f-abas><div><button data-c2f-aba="a">A</button><button data-c2f-aba="b">B</button><button data-c2f-aba="c">C</button></div></div>';
    // sem geometria: offsetWidth 0, como com a lista em display:none
    carregar();
    const span = document.querySelector('.c2fc-indicador-deslizante');
    expect(span.style.opacity).toBe('0');
    expect(document.querySelector('.c2fc-abas-seletor')).not.toBeNull();
  });

  it('subnav: indicador no item atual e acompanha aria-current trocado por JS', async () => {
    document.body.innerHTML = '<nav data-c2f-subnav aria-label="S"><a href="/x/" aria-current="page">X</a><a href="/y/">Y</a></nav>';
    const [x, y] = document.querySelectorAll('nav a');
    geometria(x, { x: 0, w: 40 });
    geometria(y, { x: 50, w: 45 });
    const c = carregar();
    const nav = document.querySelector('nav');
    const span = nav.querySelector('.c2fc-indicador-deslizante');
    expect(vars(span)[0]).toBe('0px');
    x.removeAttribute('aria-current');
    y.setAttribute('aria-current', 'page');
    await new Promise((r) => setTimeout(r, 0));
    expect(vars(span)[0]).toBe('50px');
    c.de(nav).destruir();
    expect(nav.querySelector('.c2fc-indicador-deslizante')).toBeNull();
    expect(nav.classList.contains('c2fc-com-indicador')).toBe(false);
  });

  it('opt-out data-c2f-abas-sem-indicador', () => {
    document.body.innerHTML = '<div data-c2f-abas data-c2f-abas-sem-indicador><div><button data-c2f-aba="a">A</button></div></div>';
    carregar();
    expect(document.querySelector('.c2fc-indicador-deslizante')).toBeNull();
  });
});

describe('saída animada de diálogo e aviso (Frente 2.2)', () => {
  it('dialogo: Promise resolve na hora, foco volta e o fundo sai depois da reserva', async () => {
    vi.useFakeTimers();
    comAnimacaoDeSaida();
    const c = carregar();
    const origem = document.createElement('button');
    document.body.appendChild(origem);
    origem.focus();
    const p = c.dialogo.confirmar('Excluir?');
    const fundo = document.querySelector('.c2fc-overlay[data-c2fc-dialogo]');
    fundo.querySelector('[data-c2fc-ok]').click();
    await expect(p).resolves.toBe(true);
    expect(document.activeElement).toBe(origem);
    expect(fundo.classList.contains('c2fc-overlay-saindo')).toBe(true);
    expect(fundo.parentNode).toBe(document.body);
    fundo.querySelector('[data-c2fc-ok]').click(); // segundo clique durante a saída não faz nada
    vi.advanceTimersByTime(300);
    expect(fundo.parentNode).toBeNull();
  });

  it('dialogo: overlay saindo é ignorado pelo Esc do diálogo de baixo', async () => {
    vi.useFakeTimers();
    comAnimacaoDeSaida();
    const c = carregar();
    const debaixo = c.dialogo.confirmar('Debaixo');
    const cima = c.dialogo.confirmar('Cima');
    const [, fundoCima] = document.querySelectorAll('.c2fc-overlay[data-c2fc-dialogo]');
    fundoCima.querySelector('[data-c2fc-cancelar]').click();
    await expect(cima).resolves.toBe(false);
    expect(fundoCima.classList.contains('c2fc-overlay-saindo')).toBe(true);
    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
    await expect(debaixo).resolves.toBe(false);
  });

  it('dialogo: sob reduced motion o fundo sai na hora', async () => {
    comAnimacaoDeSaida();
    reduzir(true);
    const c = carregar();
    const p = c.dialogo.alerta('Oi');
    document.querySelector('[data-c2fc-ok]').click();
    await p;
    expect(document.querySelector('.c2fc-overlay')).toBeNull();
  });

  it('aviso: classe de saída, remoção pela reserva e fechar idempotente', () => {
    vi.useFakeTimers();
    comAnimacaoDeSaida();
    const c = carregar();
    const fechar = c.aviso('Salvo', 'sucesso', 0);
    const item = document.querySelector('.c2fc-aviso');
    fechar();
    fechar();
    expect(item.classList.contains('c2fc-aviso-saindo')).toBe(true);
    expect(item.parentNode).not.toBeNull();
    vi.advanceTimersByTime(300);
    expect(item.parentNode).toBeNull();
  });

  it('aviso: animationend remove antes da reserva', () => {
    vi.useFakeTimers();
    comAnimacaoDeSaida();
    const c = carregar();
    c.aviso('Oi', 'info', 0)();
    const item = document.querySelector('.c2fc-aviso');
    item.dispatchEvent(new Event('animationend'));
    expect(item.parentNode).toBeNull();
  });

  it('aviso: dedupe e limite de 3 desconsideram os que estão saindo', () => {
    vi.useFakeTimers();
    comAnimacaoDeSaida();
    const c = carregar();
    c.aviso('A', 'info', 0);
    const fecharB = c.aviso('B', 'info', 0);
    c.aviso('C', 'info', 0);
    const [itemA] = document.querySelectorAll('.c2fc-aviso');
    fecharB();
    c.aviso('D', 'info', 0); // 2 vivos + D = 3: ninguém mais precisa sair
    expect(itemA.classList.contains('c2fc-aviso-saindo')).toBe(false);
    const vivos = () => Array.from(document.querySelectorAll('.c2fc-aviso:not(.c2fc-aviso-saindo)')).map((n) => n.getAttribute('data-c2fc-mensagem'));
    expect(vivos()).toEqual(['A', 'C', 'D']);
    c.aviso('B', 'info', 0); // a mensagem B saindo não conta como repetida; o limite fecha só A
    expect(vivos()).toEqual(['C', 'D', 'B']);
    expect(itemA.classList.contains('c2fc-aviso-saindo')).toBe(true);
    vi.advanceTimersByTime(300);
    expect(document.querySelectorAll('.c2fc-aviso')).toHaveLength(3);
  });
});

describe('auto-hidratação [data-c2f-numero]', () => {
  it('I1: 1ª hidratação só registra o estado — texto do servidor intocado, nenhum quadro', () => {
    document.body.innerHTML = '<span id="s" data-c2f-numero="1234" data-c2f-numero-sufixo=" un">1.234 un</span>'
      + '<b id="r" data-c2f-numero="10.5" data-c2f-numero-prefixo="R$ ">R$ 10,50</b>'
      + '<i id="n" data-c2f-numero="1234">1234</i>';
    const c = carregar();
    expect(fila).toHaveLength(0);
    expect(document.getElementById('s').textContent).toBe('1.234 un');
    expect(document.getElementById('r').textContent).toBe('R$ 10,50');
    expect(document.getElementById('n').textContent).toBe('1234');
    c.iniciar(document);
    expect(fila).toHaveLength(0); // mesmo valor: não reanima
    expect(document.getElementById('n').textContent).toBe('1234');
  });

  it('hidratação seguinte com valor novo anima do valor registrado (sem voltar a 0)', () => {
    document.body.innerHTML = '<span data-c2f-numero="1234" data-c2f-numero-sufixo=" un">1234</span>';
    const c = carregar();
    const s = document.querySelector('span');
    s.setAttribute('data-c2f-numero', '1300');
    c.iniciar(document);
    quadro(0);
    expect(s.textContent).toBe('1.234 un'); // parte do registrado
    quadro(300);
    const meio = Number(s.textContent.replace(/\D/g, ''));
    expect(meio).toBeGreaterThan(1234);
    expect(meio).toBeLessThan(1300);
    quadro(700);
    expect(s.textContent).toBe('1.300 un');
  });

  it('data-c2f-numero-de="<n>": partida explícita anima já na 1ª hidratação, com opções', () => {
    document.body.innerHTML = '<b data-c2f-numero="2.5" data-c2f-numero-de="0" data-c2f-numero-casas="1" data-c2f-numero-prefixo="x">2,5</b>'
      + '<i data-c2f-numero="7" data-c2f-numero-de="abc">7</i>';
    carregar();
    const b = document.querySelector('b');
    quadro(0);
    expect(b.textContent).toBe('x0,0');
    quadro(700);
    expect(b.textContent).toBe('x2,5');
    expect(document.querySelector('i').textContent).toBe('7'); // partida inválida: só registra
  });

  it('refresh por movimento.numero depois da hidratação parte do estado registrado', () => {
    document.body.innerHTML = '<p data-c2f-numero="40">40</p>';
    const c = carregar();
    const p = document.querySelector('p');
    p.setAttribute('data-c2f-numero', '50');
    c.movimento.numero(p, 50);
    quadro(0);
    expect(p.textContent).toBe('40');
    quadro(700);
    expect(p.textContent).toBe('50');
  });

  it('sob reduced motion: sem partida explícita não reescreve; com partida escreve o alvo na hora', () => {
    reduzir(true);
    document.body.innerHTML = '<span data-c2f-numero="99">99</span><b data-c2f-numero="99" data-c2f-numero-de="0">0</b>';
    carregar();
    expect(document.querySelector('span').textContent).toBe('99');
    expect(document.querySelector('b').textContent).toBe('99');
    expect(fila).toHaveLength(0);
  });
});
