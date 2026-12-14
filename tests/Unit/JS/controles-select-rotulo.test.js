import { readFileSync, readdirSync } from 'node:fs';
import { join, resolve } from 'node:path';
import vm from 'node:vm';
import { beforeEach, describe, expect, it } from 'vitest';

/**
 * REQ-352 — "select duplo": <select data-c2f-select> dentro de <label>. O clique no rótulo é repassado pelo
 * navegador ao controle rotulado (o <select> nativo escondido) e o menu nativo abria por cima do painel UI 3.0.
 * O controle cancela esse repasse; o painel próprio abre, o valor continua no nativo.
 */

function carregar() {
  delete window.c2fControles;
  delete window.jQuery;
  const codigo = readFileSync(resolve(process.cwd(), 'gestor/assets/interface/controles.js'), 'utf8');
  vm.runInThisContext(codigo, { filename: 'controles.js' });
  return window.c2fControles;
}

/** Conta os cliques que chegam ao <select> nativo (o repasse do rótulo é um clique nele). */
function contarCliques(no) {
  const conta = { n: 0 };
  no.addEventListener('click', () => { conta.n += 1; });
  return conta;
}

function clicar(no) {
  const ev = new MouseEvent('click', { bubbles: true, cancelable: true });
  no.dispatchEvent(ev);
  return ev;
}

const OPCOES = '<option value="">Escolha</option><option value="a">Alfa</option><option value="b">Beta</option>';

beforeEach(() => {
  document.body.innerHTML = '';
  window.gestor = { controlesTextos: { buscar: 'Buscar…', semResultado: 'Nenhum resultado' } };
});

describe('select UI 3.0 dentro de <label>', () => {
  it('clique no gatilho abre só o painel: o repasse ao nativo é cancelado', () => {
    document.body.innerHTML = `<form><label><span class="t">Status</span><select name="status" data-c2f-select="1">${OPCOES}</select></label></form>`;
    const c = carregar();
    const nativo = document.querySelector('select');
    const controle = c.de(nativo) || c.select(nativo, { busca: false });
    const cliques = contarCliques(nativo);

    const ev = clicar(controle.gatilho);

    expect(ev.defaultPrevented).toBe(true);
    expect(cliques.n).toBe(0);
    expect(controle.painel.classList.contains('c2fc-oculto')).toBe(false);
    expect(controle.gatilho.getAttribute('aria-expanded')).toBe('true');
  });

  it('clique no texto do rótulo não ativa o nativo e leva o foco ao gatilho', () => {
    document.body.innerHTML = `<label><span class="t">Status</span><select name="status" data-c2f-select="1">${OPCOES}</select></label>`;
    const c = carregar();
    const nativo = document.querySelector('select');
    const controle = c.de(nativo) || c.select(nativo, { busca: false });
    const cliques = contarCliques(nativo);

    const ev = clicar(document.querySelector('.t'));

    expect(ev.defaultPrevented).toBe(true);
    expect(cliques.n).toBe(0);
    expect(document.activeElement).toBe(controle.gatilho);
    expect(nativo.getAttribute('tabindex')).toBe('-1');
    expect(nativo.getAttribute('aria-hidden')).toBe('true');
  });

  it('escolher no painel sincroniza o valor do nativo, dispara change e vai no envio do formulário', () => {
    document.body.innerHTML = `<form><label>Status <select name="status" data-c2f-select="1">${OPCOES}</select></label></form>`;
    const c = carregar();
    const nativo = document.querySelector('select');
    const controle = c.de(nativo) || c.select(nativo, { busca: false });
    let mudou = 0;
    nativo.addEventListener('change', () => { mudou += 1; });

    clicar(controle.gatilho);
    const beta = Array.from(controle.lista.querySelectorAll('[role="option"]')).find((li) => li.textContent === 'Beta');
    beta.dispatchEvent(new MouseEvent('mousedown', { bubbles: true, cancelable: true }));

    expect(nativo.value).toBe('b');
    expect(mudou).toBe(1);
    expect(new FormData(document.querySelector('form')).get('status')).toBe('b');
    expect(controle.painel.classList.contains('c2fc-oculto')).toBe(true);
    expect(controle.gatilho.textContent).toBe('Beta');
  });

  it('o rótulo ancestral nomeia o gatilho por aria-labelledby', () => {
    document.body.innerHTML = `<label>Status <select name="status" data-c2f-select="1">${OPCOES}</select></label>`;
    const c = carregar();
    const nativo = document.querySelector('select');
    const controle = c.de(nativo) || c.select(nativo, { busca: false });
    const rotulo = document.querySelector('label');

    expect(rotulo.id).not.toBe('');
    expect(controle.gatilho.getAttribute('aria-labelledby')).toBe(rotulo.id);
    expect(controle.gatilho.hasAttribute('aria-label')).toBe(false);
  });

  it('conteúdo interativo próprio do rótulo (link) segue o comportamento padrão', () => {
    document.body.innerHTML = `<label>Status <a href="#ajuda" class="ajuda">ajuda</a><select data-c2f-select="1">${OPCOES}</select></label>`;
    const c = carregar();
    const nativo = document.querySelector('select');
    c.de(nativo) || c.select(nativo, { busca: false });

    const ev = clicar(document.querySelector('.ajuda'));
    expect(ev.defaultPrevented).toBe(false);
  });
});

describe('select UI 3.0 com rótulo irmão e sem rótulo', () => {
  it('<label for> irmão: clique foca o gatilho, não ativa o nativo, e nomeia o gatilho', () => {
    document.body.innerHTML = `<label for="s1" class="r">Status</label><select id="s1" data-c2f-select="1">${OPCOES}</select>`;
    const c = carregar();
    const nativo = document.querySelector('select');
    const controle = c.de(nativo) || c.select(nativo, { busca: false });
    const cliques = contarCliques(nativo);

    const ev = clicar(document.querySelector('.r'));

    expect(ev.defaultPrevented).toBe(true);
    expect(cliques.n).toBe(0);
    expect(document.activeElement).toBe(controle.gatilho);
    expect(controle.gatilho.getAttribute('aria-labelledby')).toBe(document.querySelector('.r').id);
  });

  it('sem rótulo: gatilho abre normalmente, clique não é cancelado e aria-label continua vindo do name', () => {
    document.body.innerHTML = `<select name="cor" data-c2f-select="1">${OPCOES}</select>`;
    const c = carregar();
    const nativo = document.querySelector('select');
    const controle = c.de(nativo) || c.select(nativo, { busca: false });

    const ev = clicar(controle.gatilho);

    expect(ev.defaultPrevented).toBe(false);
    expect(controle.painel.classList.contains('c2fc-oculto')).toBe(false);
    expect(controle.gatilho.getAttribute('aria-label')).toBe('cor');
    expect(controle.gatilho.hasAttribute('aria-labelledby')).toBe(false);
  });

  it('aria-label explícito no nativo tem precedência sobre o rótulo', () => {
    document.body.innerHTML = `<label>Status <select aria-label="Situação" data-c2f-select="1">${OPCOES}</select></label>`;
    const c = carregar();
    const nativo = document.querySelector('select');
    const controle = c.de(nativo) || c.select(nativo, { busca: false });

    expect(controle.gatilho.getAttribute('aria-label')).toBe('Situação');
    expect(controle.gatilho.hasAttribute('aria-labelledby')).toBe(false);
  });
});

describe('guarda estática: <select data-c2f-select> fora de <label> no Core', () => {
  const RAIZES = ['gestor/modulos', 'gestor/resources'];

  function varrer(dir, achados) {
    for (const e of readdirSync(dir, { withFileTypes: true })) {
      const p = join(dir, e.name);
      if (e.isDirectory()) { if (e.name !== 'node_modules' && e.name !== 'vendor') varrer(p, achados); continue; }
      if (!/\.(html|php|js)$/.test(e.name) || /\.min\.js$/.test(e.name)) continue;
      const fonte = readFileSync(p, 'utf8');
      if (!fonte.includes('data-c2f-select')) continue;
      const re = /<select\b[^>]*data-c2f-select/gi;
      let m;
      while ((m = re.exec(fonte))) {
        const antes = fonte.slice(0, m.index).toLowerCase();
        // Rótulo aberto e ainda não fechado antes do <select>: o select está dentro dele.
        if (antes.lastIndexOf('<label') > antes.lastIndexOf('</label')) achados.push(`${p}:${antes.split('\n').length}`);
      }
    }
    return achados;
  }

  it('nenhum <select data-c2f-select> aninhado em <label> (use <label for> irmão)', () => {
    const achados = [];
    for (const r of RAIZES) varrer(resolve(process.cwd(), r), achados);
    expect(achados).toEqual([]);
  }, 30000); // varredura de disco (OneDrive) junto com a suíte inteira passa dos 5 s padrão
});
