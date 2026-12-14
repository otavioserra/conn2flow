import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import vm from 'node:vm';
import { afterEach, describe, expect, it } from 'vitest';

/**
 * REQ-354 (BL-063) — dica junto à borda direita: com o elemento parcialmente fora da janela (tabela rolando
 * a 390 px, botão "Recuperação" em /orders/), nenhuma âncora cabia e o balão passava da borda.
 */
const ler = (arquivo) => readFileSync(resolve(process.cwd(), arquivo), 'utf8').replace(/\r\n/g, '\n');

function carregar() {
  delete window.c2fControles;
  delete window.jQuery;
  vm.runInThisContext(ler('gestor/assets/interface/controles.js'), { filename: 'controles.js' });
  return window.c2fControles;
}

function dica(html, retangulo) {
  document.body.innerHTML = html;
  const no = document.querySelector('[data-c2f-dica]');
  no.getBoundingClientRect = () => retangulo;
  no.dispatchEvent(new MouseEvent('mouseover', { bubbles: true }));
  return no;
}
const largura = () => document.documentElement.clientWidth || window.innerWidth;
const texto = 'Recuperação de carrinho abandonado';

afterEach(() => { document.body.innerHTML = ''; });

describe('REQ-354: dica na borda direita', () => {
  it('elemento passando da borda direita: o balão anda para dentro e termina na borda', () => {
    carregar();
    const w = largura();
    const no = dica(`<button data-c2f-dica="${texto}">Recuperação</button>`, { left: w - 20, right: w + 60, top: 300, bottom: 332, width: 80, height: 32 });
    expect(no.getAttribute('data-c2f-dica-ajuste')).toMatch(/\bdesvio\b/);
    const desvio = parseFloat(no.style.getPropertyValue('--c2f-dica-desvio'));
    expect(desvio).toBeLessThan(0);
    // O balão (âncora + desvio) não passa da largura da janela.
    const balao = Math.max(40, texto.length * 6.5 + 16);
    const ancora = no.getAttribute('data-c2f-dica-ajuste').includes('fim') ? w + 60 - balao
      : no.getAttribute('data-c2f-dica-ajuste').includes('inicio') ? w - 20 : w + 20 - balao / 2;
    expect(ancora + desvio + balao).toBeLessThanOrEqual(w + 0.5);
    expect(ancora + desvio).toBeGreaterThanOrEqual(-0.5);
  });

  it('elemento passando da borda esquerda anda para a direita; dentro da tela, sem desvio', () => {
    carregar();
    const esquerda = dica(`<button data-c2f-dica="${texto}">x</button>`, { left: -50, right: 10, top: 300, bottom: 332, width: 60, height: 32 });
    expect(parseFloat(esquerda.style.getPropertyValue('--c2f-dica-desvio'))).toBeGreaterThan(0);
    const w = largura();
    const dentro = dica(`<button data-c2f-dica="${texto}">x</button>`, { left: w - 34, right: w - 2, top: 300, bottom: 332, width: 32, height: 32 });
    expect(dentro.getAttribute('data-c2f-dica-ajuste')).toBe('fim');
    expect(dentro.style.getPropertyValue('--c2f-dica-desvio')).toBe('');
  });

  it('a folha aplica o desvio por `translate`, somado à âncora', () => {
    expect(ler('gestor/assets/interface/controles.css')).toContain(
      ':is([data-c2f-dica], [data-tooltip])[data-c2f-dica-ajuste~="desvio"]:is(:hover, :focus-visible)::after { translate: var(--c2f-dica-desvio, 0px) 0; }');
  });
});
