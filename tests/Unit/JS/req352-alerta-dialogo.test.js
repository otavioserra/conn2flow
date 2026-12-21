import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import vm from 'node:vm';
import { afterEach, describe, expect, it, vi } from 'vitest';

/**
 * REQ-352 (BATCH-362) — Frente 2.1.4 a 2.1.6: alerta dispensável com quatro variantes, aviso e diálogo dentro
 * de <dialog> sem fundo duplo, e dica que respeita a borda da janela (ou do iframe).
 */

const ler = (arquivo) => readFileSync(resolve(process.cwd(), arquivo), 'utf8').replace(/\r\n/g, '\n');
const css = () => ler('gestor/assets/interface/controles.css');

function carregar() {
  delete window.c2fControles;
  delete window.jQuery;
  vm.runInThisContext(ler('gestor/assets/interface/controles.js'), { filename: 'controles.js' });
  return window.c2fControles;
}

// happy-dom não implementa `:modal`: o <dialog open> passa a ser modal só para `matches(':modal')`.
function emularModal(dialogo) {
  const original = dialogo.matches.bind(dialogo);
  dialogo.matches = (sel) => (sel === ':modal' ? dialogo.open : original(sel));
  return dialogo;
}

afterEach(() => { document.body.innerHTML = ''; });

describe('REQ-352: alerta .c2fc-alerta', () => {
  it('a folha tem as quatro variantes e o botão de dispensar', () => {
    const fonte = css();
    for (const v of ['info', 'sucesso', 'aviso', 'erro']) expect(fonte).toMatch(new RegExp(`\\.c2fc-alerta-${v} \\{[^}]*border-color`));
    expect(fonte).toContain('.c2fc-alerta[hidden] { display: none !important; }');
    expect(fonte).toContain('.c2fc-alerta .c2fc-alerta-fechar {');
    expect(fonte).toContain('.c2fc-alerta > .c2fc-alerta-icone {');
    expect(fonte).toContain('.c2fc-alerta:not(:has(> .content, > .c2fc-alerta-conteudo)) { display: block; }');
  });

  it('data-c2f-alerta-fechar esconde o alerta (sem remover) e dispara c2f:alerta-fechado', () => {
    document.body.innerHTML = '<div class="c2fc-alerta c2fc-alerta-aviso" id="a"><div class="c2fc-alerta-conteudo"><p class="c2fc-alerta-titulo">T</p><p class="c2fc-alerta-corpo">C</p></div><button data-c2f-alerta-fechar>×</button></div>';
    carregar().iniciar(document);
    const botao = document.querySelector('[data-c2f-alerta-fechar]');
    expect(botao.getAttribute('aria-label')).toBe('Close');
    expect(botao.getAttribute('type')).toBe('button');
    const ouvinte = vi.fn();
    document.getElementById('a').addEventListener('c2f:alerta-fechado', ouvinte);
    botao.click();
    expect(ouvinte).toHaveBeenCalledTimes(1);
    expect(document.getElementById('a').hidden).toBe(true);
    expect(document.getElementById('a').isConnected).toBe(true);
  });

  it('preventDefault no evento mantém o alerta visível', () => {
    document.body.innerHTML = '<div class="c2fc-alerta" id="a"><button type="button" data-c2f-alerta-fechar aria-label="Fechar">×</button></div>';
    carregar();
    document.getElementById('a').addEventListener('c2f:alerta-fechado', (ev) => ev.preventDefault());
    document.querySelector('[data-c2f-alerta-fechar]').click();
    expect(document.getElementById('a').hidden).toBe(false);
    expect(document.querySelector('[data-c2f-alerta-fechar]').getAttribute('aria-label')).toBe('Fechar');
  });
});

describe('REQ-352: diálogo e aviso dentro de <dialog>', () => {
  it('fora de modal: overlay no body, com o fundo normal', async () => {
    const api = carregar();
    const r = api.dialogo.confirmar('Excluir?');
    const overlay = document.querySelector('.c2fc-overlay[data-c2fc-dialogo]');
    expect(overlay.parentNode).toBe(document.body);
    expect(overlay.classList.contains('c2fc-overlay-aninhado')).toBe(false);
    overlay.querySelector('[data-c2fc-cancelar]').click();
    expect(await r).toBe(false);
  });

  it('dentro de <dialog> modal: overlay nasce no dialog e marca o fundo leve (sem fundo duplo)', async () => {
    document.body.innerHTML = '<dialog id="m" open><p>conteúdo</p></dialog>';
    emularModal(document.getElementById('m'));
    const api = carregar();
    const r = api.dialogo.alerta('Pronto');
    const overlay = document.querySelector('.c2fc-overlay[data-c2fc-dialogo]');
    expect(overlay.parentNode).toBe(document.getElementById('m'));
    expect(overlay.classList.contains('c2fc-overlay-aninhado')).toBe(true);
    expect(css()).toContain('.c2fc-overlay.c2fc-overlay-aninhado { background: color-mix(in srgb, var(--c2fc-sobreposicao, #0f172a) 25%, transparent); }');
    overlay.querySelector('[data-c2fc-ok]').click();
    await r;
  });

  it('<dialog open> não modal: aviso e diálogo ficam na página (o dialog não é top layer)', () => {
    document.body.innerHTML = '<dialog id="n" open>x</dialog>';
    const d = document.getElementById('n');
    const original = d.matches.bind(d);
    d.matches = (sel) => (sel === ':modal' ? false : original(sel));
    const api = carregar();
    api.aviso('Salvo', 'sucesso');
    expect(document.querySelector('.c2fc-avisos').parentNode).toBe(document.body);
  });

  it('aviso entra no modal aberto e volta para o body quando ele fecha', () => {
    document.body.innerHTML = '<dialog id="m" open></dialog>';
    const m = emularModal(document.getElementById('m'));
    const api = carregar();
    api.aviso('Oi');
    expect(document.querySelector('.c2fc-avisos').parentNode).toBe(m);
    m.removeAttribute('open');
    m.dispatchEvent(new Event('close'));
    expect(document.querySelector('.c2fc-avisos').parentNode).toBe(document.body);
  });
});

describe('REQ-352: dica dentro da tela', () => {
  function dica(html, retangulo) {
    document.body.innerHTML = html;
    const no = document.querySelector('[data-c2f-dica], [data-tooltip]');
    no.getBoundingClientRect = () => retangulo;
    return no;
  }
  const largura = () => document.documentElement.clientWidth || window.innerWidth;

  it('perto da borda esquerda encosta no início; perto da direita, no fim', () => {
    carregar();
    const esquerda = dica('<button data-c2f-dica="Texto longo da dica que não cabe centralizado">x</button>', { left: 2, right: 34, top: 200, bottom: 232, width: 32, height: 32 });
    esquerda.dispatchEvent(new MouseEvent('mouseover', { bubbles: true }));
    expect(esquerda.getAttribute('data-c2f-dica-ajuste')).toBe('inicio');
    const w = largura();
    const direita = dica('<button data-c2f-dica="Texto longo da dica que não cabe centralizado">x</button>', { left: w - 34, right: w - 2, top: 200, bottom: 232, width: 32, height: 32 });
    direita.dispatchEvent(new FocusEvent('focusin', { bubbles: true }));
    expect(direita.getAttribute('data-c2f-dica-ajuste')).toBe('fim');
  });

  it('no topo da janela a dica de cima desce; no meio da tela nada muda', () => {
    carregar();
    const topo = dica('<button data-c2f-dica="Dica">x</button>', { left: 300, right: 332, top: 4, bottom: 36, width: 32, height: 32 });
    topo.dispatchEvent(new MouseEvent('mouseover', { bubbles: true }));
    expect(topo.getAttribute('data-c2f-dica-ajuste')).toBe('baixo');
    const meio = dica('<button data-c2f-dica="Dica">x</button>', { left: 300, right: 332, top: 300, bottom: 332, width: 32, height: 32 });
    meio.setAttribute('data-c2f-dica-ajuste', 'baixo');
    meio.dispatchEvent(new MouseEvent('mouseover', { bubbles: true }));
    expect(meio.hasAttribute('data-c2f-dica-ajuste')).toBe(false);
  });

  it('dica lateral sem espaço passa para cima/baixo e centraliza', () => {
    carregar();
    const no = dica('<button data-c2f-dica="Explicação" data-c2f-dica-pos="right center">x</button>', { left: largura() - 40, right: largura() - 8, top: 300, bottom: 332, width: 32, height: 32 });
    no.dispatchEvent(new MouseEvent('mouseover', { bubbles: true }));
    expect(no.getAttribute('data-c2f-dica-ajuste')).toMatch(/^cima (fim|centro)$/);
  });

  it('data-tooltip só é ajustado sem o Fomantic (com o Fomantic, a dica é dele)', () => {
    carregar();
    document.documentElement.classList.remove('c2fc-sem-fomantic');
    const no = dica('<button data-tooltip="Dica">x</button>', { left: 300, right: 332, top: 2, bottom: 34, width: 32, height: 32 });
    no.dispatchEvent(new MouseEvent('mouseover', { bubbles: true }));
    expect(no.hasAttribute('data-c2f-dica-ajuste')).toBe(false);
  });

  it('CSS: os ajustes vencem as posições e o balão não passa da largura da janela', () => {
    const fonte = css();
    expect(fonte).toContain('max-width: min(260px, calc(100vw - 16px))');
    expect(fonte).toContain(':is([data-c2f-dica], [data-tooltip])[data-c2f-dica-ajuste~="inicio"]:is(:hover, :focus-visible)::after { left: 0; right: auto; transform: none; }');
    expect(fonte).toContain(':is([data-c2f-dica], [data-tooltip])[data-c2f-dica-ajuste~="baixo"]:is(:hover, :focus-visible)::after { top: calc(100% + 6px); bottom: auto; }');
  });
});
