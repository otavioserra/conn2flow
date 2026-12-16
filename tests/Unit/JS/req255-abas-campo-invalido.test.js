import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import vm from 'node:vm';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';

/**
 * REQ-255 (Site) / BATCH-243 — item 1.4: campo `required` vazio numa aba fechada (`data-c2f-abas`).
 * No `invalid` (captura), a aba que esconde o campo é aberta pelo mesmo `definir` do clique e o campo
 * recebe o foco; só o PRIMEIRO inválido de um envio troca a aba.
 */

const ler = (arquivo) => readFileSync(resolve(process.cwd(), arquivo), 'utf8').replace(/\r\n/g, '\n');

function carregar() {
  delete window.c2fControles;
  vm.runInThisContext(ler('gestor/assets/interface/controles.js'), { filename: 'controles.js' });
  return window.c2fControles;
}

const proximaTarefa = () => new Promise((r) => setTimeout(r, 5));

function formularioDuasAbas() {
  return `
    <form id="f">
      <div data-c2f-abas id="grupo" data-c2f-abas-sem-memoria>
        <div><button type="button" data-c2f-aba="dados">Dados</button><button type="button" data-c2f-aba="extra">Extra</button></div>
        <div data-c2f-painel="dados" class="c2fc-painel-aba"><input id="nome" name="nome" value="ok"></div>
        <div data-c2f-painel="extra" class="c2fc-painel-aba" hidden><input id="obrigatorio" name="obrigatorio" required></div>
      </div>
      <button type="submit" id="enviar">Salvar</button>
    </form>`;
}

beforeEach(() => { window.sessionStorage.clear(); window.history.replaceState(null, '', '/products/editar/'); });
afterEach(() => { document.body.innerHTML = ''; });

describe('REQ-255 1.4: campo inválido em aba fechada', () => {
  it('requestSubmit abre a aba do campo required vazio, mostra o painel e foca o campo', async () => {
    document.body.innerHTML = formularioDuasAbas();
    const c = carregar();
    c.iniciar();
    const abas = c.de(document.getElementById('grupo'));
    expect(abas.valor()).toBe('dados');
    const painelExtra = document.querySelector('[data-c2f-painel="extra"]');
    expect(painelExtra.hidden).toBe(true);

    let enviado = false;
    document.getElementById('f').addEventListener('submit', (ev) => { ev.preventDefault(); enviado = true; });
    document.getElementById('f').requestSubmit();

    expect(enviado).toBe(false);
    expect(abas.valor()).toBe('extra');
    expect(painelExtra.hidden).toBe(false);
    expect(document.querySelector('[data-c2f-painel="dados"]').hidden).toBe(true);
    expect(document.querySelector('[data-c2f-aba="extra"]').getAttribute('aria-selected')).toBe('true');
    expect(document.querySelector('[data-c2f-aba="dados"]').getAttribute('aria-selected')).toBe('false');
    expect(document.activeElement).toBe(document.getElementById('obrigatorio'));
  });

  it('checkValidity também troca a aba (e emite mudou como o clique)', async () => {
    document.body.innerHTML = formularioDuasAbas();
    const c = carregar();
    c.iniciar();
    const abas = c.de(document.getElementById('grupo'));
    const mudancas = [];
    abas.on('mudou', (v) => mudancas.push(v));
    expect(document.getElementById('f').checkValidity()).toBe(false);
    expect(abas.valor()).toBe('extra');
    expect(mudancas).toEqual(['extra']);
    expect(document.activeElement).toBe(document.getElementById('obrigatorio'));
  });

  it('formulário válido ou sem abas não troca nada nem quebra', async () => {
    document.body.innerHTML = formularioDuasAbas() + '<form id="g"><input id="solto" required></form>';
    const c = carregar();
    c.iniciar();
    document.getElementById('obrigatorio').value = 'preenchido';
    expect(document.getElementById('f').checkValidity()).toBe(true);
    expect(c.de(document.getElementById('grupo')).valor()).toBe('dados');
    expect(() => document.getElementById('g').checkValidity()).not.toThrow();
    expect(c.de(document.getElementById('grupo')).valor()).toBe('dados');
  });

  it('abas aninhadas: abre da mais externa para a interna', async () => {
    document.body.innerHTML = `
      <form id="f">
        <div data-c2f-abas id="externo" data-c2f-abas-sem-memoria>
          <div><button type="button" data-c2f-aba="a">A</button><button type="button" data-c2f-aba="b">B</button></div>
          <div data-c2f-painel="a" class="c2fc-painel-aba"><input value="x"></div>
          <div data-c2f-painel="b" class="c2fc-painel-aba" hidden>
            <div data-c2f-abas id="interno" data-c2f-abas-sem-memoria>
              <div><button type="button" data-c2f-aba="b1">B1</button><button type="button" data-c2f-aba="b2">B2</button></div>
              <div data-c2f-painel="b1" class="c2fc-painel-aba"><input value="y"></div>
              <div data-c2f-painel="b2" class="c2fc-painel-aba" hidden><input id="fundo" required></div>
            </div>
          </div>
        </div>
      </form>`;
    const c = carregar();
    c.iniciar();
    const externo = c.de(document.getElementById('externo'));
    const interno = c.de(document.getElementById('interno'));
    const ordem = [];
    externo.on('mudou', (v) => ordem.push('externo:' + v));
    interno.on('mudou', (v) => ordem.push('interno:' + v));
    expect(externo.valor()).toBe('a');
    expect(interno.valor()).toBe('b1');

    document.getElementById('f').checkValidity();

    expect(ordem).toEqual(['externo:b', 'interno:b2']);
    expect(document.querySelector('[data-c2f-painel="b"]').hidden).toBe(false);
    expect(document.querySelector('[data-c2f-painel="b2"]').hidden).toBe(false);
    expect(document.activeElement).toBe(document.getElementById('fundo'));
  });

  it('dois inválidos em abas diferentes: só o primeiro abre a aba; no envio seguinte volta a valer', async () => {
    document.body.innerHTML = `
      <form id="f">
        <div data-c2f-abas id="grupo" data-c2f-abas-sem-memoria>
          <div><button type="button" data-c2f-aba="um">1</button><button type="button" data-c2f-aba="dois">2</button><button type="button" data-c2f-aba="tres">3</button></div>
          <div data-c2f-painel="um" class="c2fc-painel-aba"><input value="ok"></div>
          <div data-c2f-painel="dois" class="c2fc-painel-aba" hidden><input id="primeiro" required></div>
          <div data-c2f-painel="tres" class="c2fc-painel-aba" hidden><input id="segundo" required></div>
        </div>
      </form>`;
    const c = carregar();
    c.iniciar();
    const abas = c.de(document.getElementById('grupo'));
    const mudancas = [];
    abas.on('mudou', (v) => mudancas.push(v));

    document.getElementById('f').requestSubmit();
    expect(mudancas).toEqual(['dois']);
    expect(abas.valor()).toBe('dois');
    expect(document.activeElement).toBe(document.getElementById('primeiro'));

    // Corrige o primeiro; no próximo envio (outra tarefa) o segundo passa a ser o primeiro inválido.
    await proximaTarefa();
    document.getElementById('primeiro').value = 'preenchido';
    document.getElementById('f').requestSubmit();
    expect(mudancas).toEqual(['dois', 'tres']);
    expect(document.activeElement).toBe(document.getElementById('segundo'));
  });

  it('modo ponte (data-tab, REQ-352): clica na aba do módulo que esconde o campo', async () => {
    document.body.innerHTML = `
      <form id="f">
        <div class="c2fc-abas-lista menu" data-c2f-abas id="barra">
          <a class="item active" data-tab="t0">0</a><a class="item" data-tab="t1">1</a>
        </div>
        <div class="tab active" data-tab="t0"><input value="ok"></div>
        <div class="tab" data-tab="t1" style="display:none"><input id="campo" required></div>
      </form>`;
    // O módulo é dono da troca: no clique ativa a aba e o painel.
    document.querySelectorAll('#barra .item').forEach((item) => item.addEventListener('click', () => {
      const nome = item.getAttribute('data-tab');
      document.querySelectorAll('[data-tab]').forEach((n) => {
        const sim = n.getAttribute('data-tab') === nome;
        n.classList.toggle('active', sim);
        if (n.classList.contains('tab')) n.style.display = sim ? '' : 'none';
      });
    }));
    const c = carregar();
    c.iniciar();
    const abas = c.de(document.getElementById('barra'));
    expect(abas.modoTab).toBe(true);
    document.getElementById('f').checkValidity();
    expect(abas.valor()).toBe('t1');
    expect(document.querySelector('.tab[data-tab="t1"]').style.display).toBe('');
    expect(document.activeElement).toBe(document.getElementById('campo'));
  });

  it('primeiro inválido já visível: não pula para a aba do segundo', async () => {
    document.body.innerHTML = `
      <form id="f">
        <div data-c2f-abas id="grupo" data-c2f-abas-sem-memoria>
          <div><button type="button" data-c2f-aba="um">1</button><button type="button" data-c2f-aba="dois">2</button></div>
          <div data-c2f-painel="um" class="c2fc-painel-aba"><input id="visivel" required></div>
          <div data-c2f-painel="dois" class="c2fc-painel-aba" hidden><input required></div>
        </div>
      </form>`;
    const c = carregar();
    c.iniciar();
    document.getElementById('f').checkValidity();
    expect(c.de(document.getElementById('grupo')).valor()).toBe('um');
  });
});
