import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import vm from 'node:vm';
import { afterEach, describe, expect, it, vi } from 'vitest';

/**
 * REQ-352 (BATCH-362) — Frente 2.1: select UI 3.0 à prova de vazamento da caixa nativa, sincronização com
 * <option>/atributos mudados por script, hidratação de select inserido depois da carga e teclado.
 */

const ler = (arquivo) => readFileSync(resolve(process.cwd(), arquivo), 'utf8').replace(/\r\n/g, '\n');
const css = () => ler('gestor/assets/interface/controles.css');

function carregar() {
  delete window.c2fControles;
  delete window.jQuery;
  vm.runInThisContext(ler('gestor/assets/interface/controles.js'), { filename: 'controles.js' });
  return window.c2fControles;
}

const microtarefas = () => new Promise((r) => setTimeout(r, 0));
const tecla = (alvo, key, extra = {}) => alvo.dispatchEvent(new KeyboardEvent('keydown', { key, bubbles: true, cancelable: true, ...extra }));

afterEach(() => { document.body.innerHTML = ''; document.head.innerHTML = ''; });

describe('REQ-352: .c2fc-nativo blindado no CSS', () => {
  const declaracoes = ['position: absolute !important', 'width: 1px !important', 'height: 1px !important', 'min-width: 0 !important',
    'min-height: 0 !important', 'margin: -1px !important', 'padding: 0 !important', 'overflow: hidden !important',
    'clip: rect(0 0 0 0) !important', 'clip-path: inset(50%) !important', 'white-space: nowrap !important', 'border: 0 !important',
    'opacity: 0 !important', 'pointer-events: none !important', 'appearance: none !important'];

  it('a regra fora de camada tem o sr-only estrito completo da REQ', () => {
    const regra = css().split('\n').find((l) => l.startsWith('.c2fc-select select.c2fc-nativo {'));
    expect(regra).toBeTruthy();
    for (const d of declaracoes) expect(regra, d).toContain(d);
  });

  it('a mesma blindagem existe na camada `theme` (vence utilitário Tailwind v4 com `!`, que mora em `utilities`)', () => {
    const fonte = css();
    const inicio = fonte.indexOf('@layer theme {');
    expect(inicio).toBeGreaterThan(-1);
    const bloco = fonte.slice(inicio, fonte.indexOf('\n}', inicio));
    expect(bloco).toContain('.c2fc-select select.c2fc-nativo');
    expect(bloco).toContain('input.c2fc-calendario-nativo');
    for (const d of declaracoes) expect(bloco, d).toContain(d);
  });

  it('no navegador a regra vence .c2fc-campo-selecao, .ui.form select e utilitários com `!` fora de camada', () => {
    const estilo = document.createElement('style');
    // controles.css inteiro, depois o que hoje expõe a caixa nativa: a classe padronizada, o Fomantic e
    // utilitários `!` (aqui sem camada: o happy-dom não implementa @layer — a camada é provada no teste acima).
    estilo.textContent = css() + '\n.ui.form select { display: block; width: 100%; height: auto; padding: .67em 1em; border: 1px solid rgba(34,36,38,.15); opacity: 1; }'
      + '\n.w-full\\! { width: 100% !important; } .px-3\\! { padding-left: 12px !important; padding-right: 12px !important; } .opacity-100 { opacity: 1; }';
    document.head.appendChild(estilo);
    document.body.innerHTML = '<form class="ui form"><select data-c2f-select="1" class="c2fc-campo-selecao w-full! px-3! opacity-100" name="s"><option value="">--</option><option value="a">A</option></select></form>';
    carregar().iniciar(document);
    const nativo = document.querySelector('select');
    expect(nativo.classList.contains('c2fc-nativo')).toBe(true);
    const c = getComputedStyle(nativo);
    expect(c.position).toBe('absolute');
    expect(c.width).toBe('1px');
    expect(c.height).toBe('1px');
    expect(c.opacity).toBe('0');
    expect(c.paddingLeft).toBe('0px');
    expect(c.overflow).toBe('hidden');
    expect(c.pointerEvents).toBe('none');
  });
});

describe('REQ-352: select acompanha o que o script muda', () => {
  it('<option> trocada por script com o painel aberto redesenha gatilho e lista', async () => {
    document.body.innerHTML = '<select data-c2f-select="1" class="c2fc-campo-selecao"><option value="">--</option><option value="a">Alfa</option></select>';
    const api = carregar().criar('select', document.querySelector('select'));
    api.abrir();
    expect(Array.from(api.lista.querySelectorAll('.c2fc-select-opcao')).map((li) => li.textContent)).toEqual(['--', 'Alfa']);
    const nova = document.createElement('option');
    nova.value = 'b'; nova.textContent = 'Beta'; nova.selected = true;
    api.nativo.appendChild(nova);
    await microtarefas();
    expect(Array.from(api.lista.querySelectorAll('.c2fc-select-opcao')).map((li) => li.textContent)).toEqual(['--', 'Alfa', 'Beta']);
    expect(api.gatilho.textContent).toBe('Beta');
    api.nativo.options[1].textContent = 'Alfa 2';
    await microtarefas();
    expect(api.lista.textContent).toContain('Alfa 2');
  });

  it('disabled e required mudados por fora atualizam o gatilho (tabindex, aria-disabled, aria-required)', async () => {
    document.body.innerHTML = '<select data-c2f-select="1"><option value="">--</option><option value="a">A</option></select>';
    const api = carregar().criar('select', document.querySelector('select'));
    expect(api.gatilho.getAttribute('tabindex')).toBe('0');
    api.nativo.disabled = true;
    api.nativo.required = true;
    await microtarefas();
    expect(api.gatilho.getAttribute('tabindex')).toBe('-1');
    expect(api.gatilho.getAttribute('aria-disabled')).toBe('true');
    expect(api.gatilho.getAttribute('aria-required')).toBe('true');
    expect(api.raiz.classList.contains('c2fc-select-desabilitado')).toBe(true);
    api.nativo.removeAttribute('disabled');
    await microtarefas();
    expect(api.gatilho.getAttribute('tabindex')).toBe('0');
    expect(api.gatilho.hasAttribute('aria-disabled')).toBe(false);
    expect(api.raiz.classList.contains('c2fc-select-desabilitado')).toBe(false);
  });

  it('required: o nativo continua no formulário; envio barrado marca o gatilho e escolher um valor limpa', async () => {
    document.body.innerHTML = '<form><select data-c2f-select="1" required name="s"><option value="">--</option><option value="a">A</option></select></form>';
    const api = carregar().criar('select', document.querySelector('select'));
    expect(api.nativo.required).toBe(true);
    expect(api.nativo.getAttribute('tabindex')).toBe('-1');
    api.nativo.dispatchEvent(new Event('invalid', { cancelable: true }));
    expect(api.gatilho.getAttribute('aria-invalid')).toBe('true');
    api.definir('a');
    expect(api.gatilho.hasAttribute('aria-invalid')).toBe(false);
  });

  it('aria-invalid posto no nativo (validação do módulo) aparece no gatilho', async () => {
    document.body.innerHTML = '<select data-c2f-select="1"><option value="">--</option></select>';
    const api = carregar().criar('select', document.querySelector('select'));
    api.nativo.setAttribute('aria-invalid', 'true');
    await microtarefas();
    expect(api.gatilho.getAttribute('aria-invalid')).toBe('true');
  });
});

describe('REQ-352: hidratação de select inserido depois da carga', () => {
  it('select com data-c2f-select inserido por script vira controle uma vez só', async () => {
    document.body.innerHTML = '<div id="area"></div>';
    const c = carregar();
    document.getElementById('area').innerHTML = '<select data-c2f-select="1" class="c2fc-campo-selecao"><option value="x">X</option></select>';
    await microtarefas();
    // Pelo DOM: cada teste recarrega o script, e os observadores das cargas anteriores continuam no documento
    // (na página real o script carrega uma vez só).
    const nativo = document.querySelector('#area select');
    expect(nativo.parentElement.classList.contains('c2fc-select')).toBe(true);
    expect(nativo.classList.contains('c2fc-nativo')).toBe(true);
    c.iniciar(document);
    c.iniciar(document.getElementById('area'));
    await microtarefas();
    expect(document.querySelectorAll('.c2fc-select')).toHaveLength(1);
    expect(document.querySelectorAll('.c2fc-select-gatilho')).toHaveLength(1);
  });

  it('atributo data-c2f-select posto depois num select que já estava na página também hidrata', async () => {
    document.body.innerHTML = '<select id="s"><option value="x">X</option></select>';
    carregar();
    expect(document.querySelectorAll('.c2fc-select')).toHaveLength(0);
    document.getElementById('s').setAttribute('data-c2f-select', '1');
    await microtarefas();
    expect(document.getElementById('s').parentElement.classList.contains('c2fc-select')).toBe(true);
    expect(document.querySelectorAll('.c2fc-select')).toHaveLength(1);
  });

  it('select dentro de <template> não é montado; a linha clonada dele é', async () => {
    document.body.innerHTML = '<template id="t"><div><select data-c2f-select="1"><option value="1">Um</option></select></div></template><div id="lista"></div>';
    const c = carregar();
    c.iniciar(document);
    expect(document.querySelectorAll('.c2fc-select')).toHaveLength(0);
    document.getElementById('lista').appendChild(document.getElementById('t').content.cloneNode(true));
    await microtarefas();
    expect(document.querySelectorAll('#lista .c2fc-select')).toHaveLength(1);
  });

  it('ponte .dropdown() sobre um select já hidratado reaproveita a instância (sem dupla montagem)', async () => {
    document.body.innerHTML = '<select data-c2f-select="1" class="ui dropdown"><option value="">--</option><option value="a">A</option></select>';
    const c = carregar();
    c.iniciar(document);
    const antes = c.de(document.querySelector('select'));
    const onChange = vi.fn();
    // A ponte usa `criar`, que deduplica: a instância é a mesma e o onChange do módulo é ligado.
    const api = c.criar('select', document.querySelector('select'));
    api.on('mudou', onChange);
    expect(api).toBe(antes);
    api.definir('a');
    expect(onChange).toHaveBeenCalledTimes(1);
    expect(document.querySelectorAll('.c2fc-select')).toHaveLength(1);
  });
});

describe('REQ-352: teclado do select', () => {
  function montar(html) {
    document.body.innerHTML = html;
    return carregar().criar('select', document.querySelector('select'));
  }

  it('seta para cima abre; Home/End vão às pontas; PageDown anda de 8 em 8', () => {
    const opcoes = Array.from({ length: 20 }, (_, i) => `<option value="${i}">Item ${i}</option>`).join('');
    const api = montar(`<select data-c2f-select="1">${opcoes}</select>`);
    tecla(api.gatilho, 'ArrowUp');
    expect(api.gatilho.getAttribute('aria-expanded')).toBe('true');
    // No campo de busca, Home/End movem o cursor do texto; no gatilho, vão às pontas da lista.
    tecla(api.busca, 'End');
    expect(api.ativa).toBe(0);
    tecla(api.gatilho, 'End');
    expect(api.ativa).toBe(19);
    tecla(api.gatilho, 'Home');
    expect(api.ativa).toBe(0);
    tecla(api.gatilho, 'PageDown');
    expect(api.ativa).toBe(8);
    tecla(api.gatilho, 'Escape');
    expect(api.gatilho.getAttribute('aria-expanded')).toBe('false');
  });

  it('sem busca, digitar escolhe a primeira opção que começa com o texto, sem acento', () => {
    const api = montar('<select data-c2f-select="1"><option value="">--</option><option value="b">Banana</option><option value="m">Maçã</option><option value="o">Ônibus</option></select>');
    expect(api.busca).toBeNull();
    const mudou = vi.fn();
    api.nativo.addEventListener('change', mudou);
    tecla(api.gatilho, 'o');
    expect(api.valor()).toBe('o');
    expect(mudou).toHaveBeenCalledTimes(1);
  });

  it('busca no painel filtra sem acento', () => {
    const api = montar('<select data-c2f-select="1" data-c2f-busca><option value="1">Configurações</option><option value="2">Páginas</option></select>');
    api.abrir();
    api.busca.value = 'configuracoes';
    api.busca.dispatchEvent(new Event('input'));
    expect(Array.from(api.lista.querySelectorAll('.c2fc-select-opcao')).map((li) => li.textContent)).toEqual(['Configurações']);
  });
});

describe('REQ-352: painel flutuante dentro da tela', () => {
  it('em <dialog> o painel flutua e não passa da borda direita da janela', () => {
    document.body.innerHTML = '<dialog open><select data-c2f-select="1"><option value="a">A</option></select></dialog>';
    const api = carregar().criar('select', document.querySelector('select'));
    const largura = document.documentElement.clientWidth || window.innerWidth;
    api.gatilho.getBoundingClientRect = () => ({ left: largura - 40, right: largura + 160, top: 100, bottom: 138, width: 200, height: 38 });
    api.abrir();
    expect(api.painel.classList.contains('c2fc-flutuante')).toBe(true);
    const esquerda = parseInt(api.painel.style.left, 10);
    const w = parseInt(api.painel.style.width, 10);
    expect(w).toBe(200);
    expect(esquerda + w).toBeLessThanOrEqual(largura - 8);
    expect(esquerda).toBeGreaterThanOrEqual(8);
    api.fechar();
    expect(api.painel.style.left).toBe('');
  });

  it('sem 300 px embaixo e com mais espaço em cima, abre para cima e encurta a lista', () => {
    document.body.innerHTML = '<div style="overflow:auto"><select data-c2f-select="1"><option value="a">A</option></select></div>';
    const api = carregar().criar('select', document.querySelector('select'));
    const altura = window.innerHeight;
    api.gatilho.getBoundingClientRect = () => ({ left: 10, right: 210, top: altura - 60, bottom: altura - 22, width: 200, height: 38 });
    api.abrir();
    expect(api.painel.classList.contains('c2fc-acima')).toBe(true);
    expect(api.painel.style.top).toBe('auto');
  });
});
