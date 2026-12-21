import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import vm from 'node:vm';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';

/**
 * REQ-366 (Frente 2.2, itens 2.3.2 e 2.3.3) — motor global da dica flutuante.
 * O `::after` ficava preso ao `overflow` de tabelas/cartões (Capturas 101824 e 103145), disputava z-index com
 * abas e com o menu do usuário (Ctrl+K) e ficava translúcido no arraste de /menus/. Agora um balão único
 * `.c2fc-dica-balao` em `position: fixed` (body ou `<dialog open>`), posicionado contra a janela.
 */
const ler = (arquivo) => readFileSync(resolve(process.cwd(), arquivo), 'utf8').replace(/\r\n/g, '\n');
const semComentarios = (css) => css.replace(/\/\*[\s\S]*?\*\//g, '');
const controlesCss = semComentarios(ler('gestor/assets/interface/controles.css'));

function carregar() {
  delete window.c2fControles;
  delete window.jQuery;
  vm.runInThisContext(ler('gestor/assets/interface/controles.js'), { filename: 'controles.js' });
  return window.c2fControles;
}
const ret = (left, top, width = 32, height = 32) => ({ left, top, width, height, right: left + width, bottom: top + height, x: left, y: top });
const AREA = { esquerda: 0, direita: 1280, topo: 0, base: 800 };
const W = 200, H = 30, M = 8;
const dentro = (p, area = AREA) => p.left >= area.esquerda + M && p.left + W <= area.direita - M && p.top >= area.topo + M && p.top + H <= area.base - M;
const balao = () => document.querySelector('.c2fc-dica-balao');
const visivel = () => !!balao() && !balao().hidden;
function apontar(no, extra = {}) { no.dispatchEvent(new MouseEvent('mouseover', { bubbles: true, ...extra })); }
function sair(no, para) { no.dispatchEvent(new MouseEvent('mouseout', { bubbles: true, relatedTarget: para || null })); }

let c;
beforeEach(() => { delete window.gestor; c = carregar(); });
afterEach(() => { if (c && c.dica) c.dica.esconder(); document.body.innerHTML = ''; document.documentElement.removeAttribute('data-c2f-reduced-motion'); delete window.gestor; });

describe('cálculo de posição com colisão nas 4 bordas', () => {
  it('borda esquerda: alinha no início e cresce para a direita, dentro da janela', () => {
    const p = c.dica.calcular(ret(2, 300), W, H, AREA, 'top');
    expect(p.alinhamento).toBe('inicio');
    expect(p.lado).toBe('cima');
    expect(dentro(p)).toBe(true);
    // Âncora parcialmente fora pela esquerda (tabela rolada): ainda dentro.
    expect(dentro(c.dica.calcular(ret(-40, 300, 60), W, H, AREA, 'top'))).toBe(true);
  });

  it('borda direita: alinha no fim e cresce para a esquerda, dentro da janela', () => {
    const p = c.dica.calcular(ret(1250, 300), W, H, AREA, 'top');
    expect(p.alinhamento).toBe('fim');
    expect(p.left + W).toBeLessThanOrEqual(1280 - M);
    expect(dentro(c.dica.calcular(ret(1270, 300, 80), W, H, AREA, 'top'))).toBe(true);
  });

  it('topo: sem espaço em cima abre embaixo; com Editbar (área.topo 30) também', () => {
    const p = c.dica.calcular(ret(600, 10), W, H, AREA, 'top');
    expect(p.lado).toBe('baixo');
    expect(p.top).toBe(10 + 32 + 6);
    const comBarra = { ...AREA, topo: 30 };
    const q = c.dica.calcular(ret(600, 50), W, H, comBarra, 'top');
    expect(q.lado).toBe('baixo');
    expect(dentro(q, comBarra)).toBe(true);
  });

  it('base: pedido embaixo sem espaço abre em cima', () => {
    const p = c.dica.calcular(ret(600, 760), W, H, AREA, 'bottom center');
    expect(p.lado).toBe('cima');
    expect(dentro(p)).toBe(true);
    expect(c.dica.calcular(ret(600, 300), W, H, AREA, 'bottom').lado).toBe('baixo');
  });

  it('lateral: usa o lado pedido quando cabe; sem espaço lateral cai para cima/baixo', () => {
    expect(c.dica.calcular(ret(600, 300), W, H, AREA, 'right center').lado).toBe('direita');
    expect(c.dica.calcular(ret(600, 300), W, H, AREA, 'left center').lado).toBe('esquerda');
    expect(c.dica.calcular(ret(20, 300), W, H, AREA, 'left center').lado).toBe('direita');
    const estreita = { ...AREA, direita: 390 };
    const p = c.dica.calcular(ret(150, 300, 90), W, H, estreita, 'left center');
    expect(['cima', 'baixo']).toContain(p.lado);
    expect(dentro(p, estreita)).toBe(true);
  });

  it('varredura: em 1280 e 390 px nenhuma posição sai da janela', () => {
    for (const direita of [1280, 390]) {
      const area = { ...AREA, direita };
      for (let x = -50; x <= direita + 20; x += 37) {
        for (let y = 0; y <= 770; y += 55) {
          for (const pos of ['top', 'bottom', 'top left', 'top right', 'left center', 'right center']) {
            expect(dentro(c.dica.calcular(ret(x, y, 40, 30), W, H, area, pos), area), `${direita} ${x},${y} ${pos}`).toBe(true);
          }
        }
      }
    }
  });
});

describe('motor no DOM', () => {
  it('liga `html.c2fc-dica-motor`; um balão único no body, marcado para a Editbar não o deslocar', () => {
    expect(document.documentElement.classList.contains('c2fc-dica-motor')).toBe(true);
    document.body.innerHTML = '<div style="overflow:hidden"><button id="a" data-c2f-dica="Clique para Editar">E</button><button id="b" data-c2f-dica="Outra">O</button></div>';
    const a = document.getElementById('a');
    a.getBoundingClientRect = () => ret(4, 300);
    apontar(a);
    expect(visivel()).toBe(true);
    expect(balao().parentNode).toBe(document.body);
    expect(balao().textContent).toBe('Clique para Editar');
    expect(balao().hasAttribute('data-c2f-viewport-positioned')).toBe(true);
    expect(balao().getAttribute('data-c2f-dica-alinhamento')).toBe('inicio');
    expect(parseFloat(balao().style.left)).toBeGreaterThanOrEqual(M);
    apontar(document.getElementById('b'));
    expect(document.querySelectorAll('.c2fc-dica-balao').length).toBe(1);
    expect(balao().textContent).toBe('Outra');
    sair(document.getElementById('b'), document.body);
    expect(visivel()).toBe(false);
  });

  it('recarregar o runtime não duplica o balão (só o motor mais novo age)', () => {
    c = carregar();
    document.body.innerHTML = '<button id="a" data-c2f-dica="Uma">U</button>';
    apontar(document.getElementById('a'));
    expect(document.querySelectorAll('.c2fc-dica-balao').length).toBe(1);
  });

  it('dono dentro de <dialog open>: o balão é montado dentro do diálogo (top layer do modal)', () => {
    document.body.innerHTML = '<dialog open id="d"><button id="a" data-c2f-dica="Criar novo publicador">+</button></dialog><button id="f" data-c2f-dica="Fora">F</button>';
    apontar(document.getElementById('a'));
    expect(balao().parentNode).toBe(document.getElementById('d'));
    apontar(document.getElementById('f'));
    expect(balao().parentNode).toBe(document.body);
  });

  it('balão não recebe o ponteiro: sair do dono (mesmo em direção ao balão) esconde', () => {
    document.body.innerHTML = '<button id="a" data-c2f-dica="Aplica este modelo">A</button>';
    const a = document.getElementById('a');
    apontar(a);
    expect(visivel()).toBe(true);
    sair(a, document.body);
    expect(visivel()).toBe(false);
  });

  it('arraste (ponteiro pressionado que anda) esconde e bloqueia até soltar; dragstart idem', () => {
    document.body.innerHTML = '<li id="item" data-c2f-dica="Arraste para ordenar">Item</li><li id="outro" data-c2f-dica="Outro">2</li>';
    const item = document.getElementById('item');
    apontar(item);
    expect(visivel()).toBe(true);
    const P = window.PointerEvent ? PointerEvent : MouseEvent;
    item.dispatchEvent(new P(window.PointerEvent ? 'pointerdown' : 'mousedown', { bubbles: true, button: 0, buttons: 1, clientX: 10, clientY: 10 }));
    expect(visivel()).toBe(true); // clique simples não esconde
    item.dispatchEvent(new P(window.PointerEvent ? 'pointermove' : 'mousemove', { bubbles: true, buttons: 1, clientX: 30, clientY: 12 }));
    expect(visivel()).toBe(false);
    apontar(document.getElementById('outro'));
    expect(visivel()).toBe(false);
    document.dispatchEvent(new P(window.PointerEvent ? 'pointerup' : 'mouseup', { bubbles: true }));
    apontar(document.getElementById('outro'));
    expect(visivel()).toBe(true);
    item.dispatchEvent(new Event('dragstart', { bubbles: true }));
    expect(visivel()).toBe(false);
    apontar(item);
    expect(visivel()).toBe(false);
    item.dispatchEvent(new Event('dragend', { bubbles: true }));
    apontar(item);
    expect(visivel()).toBe(true);
  });

  it('abrir select esconde o balão; `data-c2f-dica-oculta` e combobox expandido bloqueiam', () => {
    document.body.innerHTML = '<div id="dono" data-c2f-dica="Fuso"><select id="s"><option>1</option></select></div><div id="g" data-c2f-dica="Idioma"><div class="c2fc-select-gatilho" aria-expanded="true"></div></div>';
    const dono = document.getElementById('dono');
    apontar(dono);
    expect(visivel()).toBe(true);
    document.getElementById('s').dispatchEvent(new Event('pointerdown', { bubbles: true }));
    expect(dono.hasAttribute('data-c2f-dica-oculta')).toBe(true);
    expect(visivel()).toBe(false);
    apontar(dono);
    expect(visivel()).toBe(false);
    apontar(document.getElementById('g'));
    expect(visivel()).toBe(false);
  });

  it('Escape esconde e só volta depois que o ponteiro sai do dono', () => {
    document.body.innerHTML = '<button id="a" data-c2f-dica="Salvar">S</button>';
    const a = document.getElementById('a');
    apontar(a);
    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
    expect(visivel()).toBe(false);
    apontar(a);
    expect(visivel()).toBe(false);
    sair(a, document.body);
    apontar(a);
    expect(visivel()).toBe(true);
  });

  it('teclado: foco visível mostra; perder o foco esconde', () => {
    document.body.innerHTML = '<button id="a" data-c2f-dica="Ctrl+K">K</button><button id="b">x</button>';
    const a = document.getElementById('a');
    a.matches = (s) => (s === ':focus-visible' ? true : Element.prototype.matches.call(a, s));
    a.dispatchEvent(new FocusEvent('focusin', { bubbles: true }));
    expect(visivel()).toBe(true);
    a.dispatchEvent(new FocusEvent('focusout', { bubbles: true, relatedTarget: document.getElementById('b') }));
    expect(visivel()).toBe(false);
  });

  it('teclado: acionar o botão remove o dono do DOM sem focusout; o balão some no quadro seguinte', async () => {
    document.body.innerHTML = '<div id="linha"><button id="a" data-c2f-dica="Excluir">X</button></div>';
    const a = document.getElementById('a');
    a.matches = (s) => (s === ':focus-visible' ? true : Element.prototype.matches.call(a, s));
    a.dispatchEvent(new FocusEvent('focusin', { bubbles: true }));
    expect(visivel()).toBe(true);
    a.dispatchEvent(new KeyboardEvent('keyup', { key: 'Enter', bubbles: true }));
    a.remove(); // a ação removeu a linha, sem focusout
    await new Promise((ok) => setTimeout(ok, 50));
    expect(visivel()).toBe(false);
    expect(c.dica.dono()).toBeNull();
  });

  it('dono desconectado também some no próximo pointerover/focusin, e foco em algo sem dica tira a dica do foco', () => {
    document.body.innerHTML = '<button id="a" data-c2f-dica="Salvar">S</button><input id="campo">';
    const a = document.getElementById('a');
    a.matches = (s) => (s === ':focus-visible' ? true : Element.prototype.matches.call(a, s));
    a.dispatchEvent(new FocusEvent('focusin', { bubbles: true }));
    expect(visivel()).toBe(true);
    // Foco vai para um campo sem dica (focusout perdido): o balão do foco sai.
    document.getElementById('campo').dispatchEvent(new FocusEvent('focusin', { bubbles: true }));
    expect(visivel()).toBe(false);
    a.dispatchEvent(new FocusEvent('focusin', { bubbles: true }));
    expect(visivel()).toBe(true);
    a.remove();
    apontar(document.body);
    expect(visivel()).toBe(false);
  });

  it('dica vazia e `data-tooltip` com Fomantic presente não abrem o balão', () => {
    document.body.innerHTML = '<button id="a" data-c2f-dica="">A</button><button id="b" data-tooltip="Fomantic">B</button>';
    apontar(document.getElementById('a'));
    apontar(document.getElementById('b'));
    expect(visivel()).toBe(false);
    document.documentElement.classList.add('c2fc-sem-fomantic');
    apontar(document.getElementById('b'));
    expect(balao().textContent).toBe('Fomantic');
    document.documentElement.classList.remove('c2fc-sem-fomantic');
  });
});

describe('2.3.2 switches (.c2fc-chave) e 2.3.3 seletor de cor', () => {
  it('dica no switch: a âncora é o trilho visível; o input sem rótulo herda a dica como aria-label', () => {
    document.body.innerHTML = '<label class="c2fc-chave" data-c2f-dica="Ativar ou desativar a busca"><input type="checkbox" id="i"><span class="c2fc-chave-trilho" aria-hidden="true"></span></label>';
    c.iniciar(document);
    const input = document.getElementById('i');
    expect(input.getAttribute('aria-label')).toBe('Ativar ou desativar a busca');
    const trilho = document.querySelector('.c2fc-chave-trilho');
    trilho.getBoundingClientRect = () => ret((document.documentElement.clientWidth || window.innerWidth) - 44, 300, 40, 22);
    input.matches = (s) => (s === ':focus-visible' ? true : Element.prototype.matches.call(input, s));
    input.dispatchEvent(new FocusEvent('focusin', { bubbles: true }));
    expect(visivel()).toBe(true);
    expect(c.dica.dono()).toBe(document.querySelector('.c2fc-chave'));
    expect(balao().getAttribute('data-c2f-dica-alinhamento')).toBe('fim');
  });

  it('dica no próprio checkbox (data-c2f-controle="chave"): âncora no trilho, rótulo visível preservado', () => {
    document.body.innerHTML = '<input type="checkbox" id="i" data-c2f-controle="chave" data-c2f-dica="Ativar controles">';
    c.iniciar(document);
    const input = document.getElementById('i');
    expect(input.closest('.c2fc-chave')).not.toBeNull();
    expect(input.getAttribute('aria-label')).toBe('Ativar controles');
    // Pairar no trilho visível mostra a dica do checkbox (que tem 1 px e opacidade 0).
    apontar(input.closest('.c2fc-chave').querySelector('.c2fc-chave-trilho'));
    expect(visivel()).toBe(true);
    expect(balao().textContent).toBe('Ativar controles');
    expect(c.dica.dono()).toBe(input);
    // Andar do trilho para o próprio label mantém; sair do switch esconde.
    sair(input.closest('.c2fc-chave').querySelector('.c2fc-chave-trilho'), input.closest('.c2fc-chave'));
    expect(visivel()).toBe(true);
    sair(input.closest('.c2fc-chave'), document.body);
    expect(visivel()).toBe(false);
    document.body.innerHTML = '<label class="c2fc-chave"><input type="checkbox" id="j" data-c2f-dica="Dica"><span class="c2fc-chave-trilho"></span><span>Rótulo</span></label>';
    c.iniciar(document);
    expect(document.getElementById('j').hasAttribute('aria-label')).toBe(false);
  });

  it('input color sem dica própria: "Select color" por padrão e o texto de controlesTextos quando houver', () => {
    document.body.innerHTML = '<input type="color" id="c">';
    c.iniciar(document);
    expect(document.getElementById('c').getAttribute('aria-label')).toBe('Select color');
    apontar(document.getElementById('c'));
    expect(balao().textContent).toBe('Select color');
    window.gestor = { controlesTextos: { selecionarCor: 'Selecionar cor' } };
    document.body.innerHTML = '<input type="color" id="c">';
    apontar(document.getElementById('c'));
    expect(balao().textContent).toBe('Selecionar cor');
    expect(document.getElementById('c').getAttribute('aria-label')).toBe('Selecionar cor');
  });

  it('input color com dica própria, title ou rótulo: o padrão não se sobrepõe', () => {
    document.body.innerHTML = '<input type="color" id="a" data-c2f-dica="Cor do fundo"><input type="color" id="b" title="Nativa"><label for="d">Cor</label><input type="color" id="d">';
    c.iniciar(document);
    apontar(document.getElementById('a'));
    expect(balao().textContent).toBe('Cor do fundo');
    c.dica.esconder();
    apontar(document.getElementById('b'));
    expect(visivel()).toBe(false);
    expect(document.getElementById('b').hasAttribute('aria-label')).toBe(false);
    expect(document.getElementById('d').hasAttribute('aria-label')).toBe(false);
  });

  it('texto vem de variável global bilíngue (controles-selecionar-cor) exportada em controlesTextos', () => {
    const php = ler('gestor/bibliotecas/controles.php');
    expect(php).toContain("'selecionarCor' => 'selecionar-cor'");
    for (const [idioma, valor] of [['pt-br', 'Selecionar cor'], ['en', 'Select color']]) {
      const vars = JSON.parse(ler(`gestor/resources/${idioma}/variables.json`));
      expect(vars.find((v) => v.id === 'controles-selecionar-cor')?.value).toBe(valor);
    }
  });
});

describe('folha: balão opaco, acima de tudo, e ::after desligado com o motor', () => {
  it('balão fixed, z-index máximo prático, fundo sólido e opacidade 1', () => {
    const regra = /\.c2fc-dica-balao \{([^}]*)\}/.exec(controlesCss)[1];
    expect(regra).toMatch(/position: fixed;/);
    expect(regra).toMatch(/z-index: 2147483600;/);
    expect(regra).toMatch(/background: #0f172a;/);
    expect(regra).toMatch(/opacity: 1;/);
    expect(regra).toMatch(/pointer-events: none;/);
    expect(regra).not.toMatch(/pointer-events: auto/);
    expect(controlesCss).toContain('.c2fc-dica-balao[hidden] { display: none !important; }');
    expect(controlesCss).toMatch(/\.c2fc-dica-balao\[popover\] \{ inset: auto;/);
  });

  it('com o motor, o ::after de hover/foco some (exceto o giro de .loading); sem JS ele continua valendo', () => {
    expect(controlesCss).toContain('html.c2fc-dica-motor :is([data-c2f-dica], .c2fc-sem-fomantic [data-tooltip]):not(.loading):is(:hover, :focus-visible)::after { content: none !important; display: none !important; }');
    expect(controlesCss).toContain('content: attr(data-c2f-dica); position: absolute;');
  });
});

describe('REQ-364: html[data-c2f-reduced-motion="1"] equivale a prefers-reduced-motion', () => {
  it('a folha repete as regras de movimento reduzido presas ao atributo', () => {
    expect(controlesCss).toContain(':root[data-c2f-reduced-motion="1"] { --c2fc-dur-rapida: 0.01ms; --c2fc-dur-base: 0.01ms; --c2fc-dur-suave: 0.01ms;');
    expect(controlesCss).toMatch(/:root\[data-c2f-reduced-motion="1"\] :is\(:is\(\[class\^="c2fc-"\], \[class\*=" c2fc-"\]\):not\(\.c2fc-giro\)[\s\S]*?transition-duration: 0\.01ms !important;/);
    expect(controlesCss).toContain(':root[data-c2f-reduced-motion="1"] .c2fc-vazio-traco { animation: none; stroke-dashoffset: 0; }');
  });

  it('o JS (`movimento.reduzido`) respeita o atributo', () => {
    expect(c.movimento.reduzido()).toBe(false);
    document.documentElement.setAttribute('data-c2f-reduced-motion', '1');
    expect(c.movimento.reduzido()).toBe(true);
  });
});
