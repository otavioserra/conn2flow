import { describe, expect, it, vi, afterEach } from 'vitest';
import fs from 'node:fs';

/**
 * REQ-361 / BATCH-371 (BL-088, Frente 2.4): grade de modelos com entrada escalonada só nos cartões novos e
 * transição de opacidade na prévia do Editor (sem atrasar o srcdoc).
 */
const fonte = fs.readFileSync('gestor/assets/interface/html-editor-interface.js', 'utf8').replace(/\r\n/g, '\n');

function extrair(nome) {
  const ini = fonte.indexOf('function ' + nome + '(');
  if (ini < 0) throw new Error(nome + ' não encontrada');
  let i = fonte.indexOf('{', ini), prof = 0, fim = -1;
  for (; i < fonte.length; i++) {
    if (fonte[i] === '{') prof++;
    else if (fonte[i] === '}' && --prof === 0) { fim = i + 1; break; }
  }
  return new Function('window', 'document', fonte.slice(ini, fim) + '\nreturn ' + nome + ';')(window, document);
}

describe('modelosEscalonarNovos', () => {
  afterEach(() => { delete window.c2fControles; document.body.innerHTML = ''; });

  function grade() {
    document.body.innerHTML = '<div id="g"><div data-modelo-id="1"></div><div data-modelo-id="2" data-modelo-novo="1"></div><div data-modelo-id="3" data-modelo-novo="1"></div></div>';
    return document.getElementById('g');
  }

  it('chama escalonar só com o seletor dos cartões novos e depois desmarca', () => {
    const escalonar = vi.fn(() => 2);
    window.c2fControles = { movimento: { escalonar } };
    const g = grade();
    expect(extrair('modelosEscalonarNovos')(g, 'data-modelo-novo')).toBe(2);
    expect(escalonar).toHaveBeenCalledTimes(1);
    expect(escalonar.mock.calls[0][0]).toBe(g);
    expect(escalonar.mock.calls[0][1]).toBe('[data-modelo-novo]');
    expect(escalonar.mock.calls[0][2].tetoMs).toBeLessThanOrEqual(220);
    expect(g.querySelectorAll('[data-modelo-novo]').length).toBe(0);
  });

  it('sem c2fControles (ou sem movimento) não quebra e ainda desmarca', () => {
    const g = grade();
    expect(extrair('modelosEscalonarNovos')(g, 'data-modelo-novo')).toBe(0);
    expect(g.querySelectorAll('[data-modelo-novo]').length).toBe(0);
    window.c2fControles = {};
    const g2 = grade();
    expect(extrair('modelosEscalonarNovos')(g2, 'data-modelo-novo')).toBe(0);
  });

  it('escalonar que lança erro não impede a grade', () => {
    window.c2fControles = { movimento: { escalonar: () => { throw new Error('x'); } } };
    const g = grade();
    expect(() => extrair('modelosEscalonarNovos')(g, 'data-modelo-novo')).not.toThrow();
    expect(g.querySelectorAll('[data-modelo-novo]').length).toBe(0);
  });

  it('modelosRenderizar marca os cartões novos e chama o escalonamento depois do append', () => {
    const corpo = fonte.slice(fonte.indexOf('function modelosRenderizar('), fonte.indexOf('// ===== Filtro de Modelos de Páginas'));
    expect(corpo).toMatch(/attr\(marca_novos, '1'\)/);
    expect(corpo.indexOf('container.append')).toBeLessThan(corpo.indexOf('modelosEscalonarNovos(container[0], marca_novos)'));
  });
});

describe('previaTransicaoIniciar', () => {
  function jq(el) {
    const dados = {};
    const o = {
      length: 1,
      addClass: (c) => { el.classList.add(c); return o; },
      removeClass: (c) => { el.classList.remove(c); return o; },
      data: (k, v) => (v === undefined ? dados[k] : (dados[k] = v, o)),
      off: () => { o._h = null; return o; },
      one: (ev, fn) => { o._h = fn; return o; },
    };
    return o;
  }

  it('aplica a classe de transição sem tocar no srcdoc e remove no load', () => {
    const el = document.createElement('iframe');
    el.setAttribute('srcdoc', '<p>antigo</p>');
    const iframe = jq(el);
    extrair('previaTransicaoIniciar')(iframe);
    expect(el.classList.contains('c2fc-previa-troca')).toBe(true);
    expect(el.getAttribute('srcdoc')).toBe('<p>antigo</p>');
    iframe._h();
    expect(el.classList.contains('c2fc-previa-troca')).toBe(false);
  });

  it('reserva por tempo remove a classe se o load não vier', () => {
    vi.useFakeTimers();
    const el = document.createElement('iframe');
    extrair('previaTransicaoIniciar')(jq(el));
    expect(el.classList.contains('c2fc-previa-troca')).toBe(true);
    vi.advanceTimersByTime(1300);
    expect(el.classList.contains('c2fc-previa-troca')).toBe(false);
    vi.useRealTimers();
  });

  it('previewHtml aplica a transição ANTES de gravar o srcdoc (não atrasa a gravação)', () => {
    const corpo = fonte.slice(fonte.indexOf('function previewHtml()'), fonte.indexOf('function getUpdatedHtmlWithValues'));
    expect(corpo.indexOf('previaTransicaoIniciar(iframe)')).toBeGreaterThan(-1);
    expect(corpo).not.toMatch(/setTimeout/);
    expect(corpo).toContain("iframe.attr('srcdoc'");
  });
});
