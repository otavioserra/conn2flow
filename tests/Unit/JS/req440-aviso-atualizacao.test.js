import { readFileSync } from 'node:fs';
import { describe, expect, it } from 'vitest';

/**
 * REQ-440: contraste do aviso de atualização do Dashboard no Escuro, calculado das folhas, sem navegador. A tela real, com
 * ponteiro, foco e os quatro temas, está em tests/E2E/req440-aviso-atualizacao.spec.js.
 */
const ler = (p) => readFileSync(p, 'utf8').replace(/\r\n/g, '\n');
const regras = [...ler('gestor/resources/themes/dark/dark.css').replace(/\/\*[^]*?\*\//g, '').matchAll(/([^{}]+)\{([^{}]*)\}/g)].map(([, seletor, corpo]) => ({ seletor: seletor.trim(), corpo }));
const declaracoes = (corpo) => Object.fromEntries([...corpo.matchAll(/(--[\w-]+):\s*([^;]+);/g)].map(([, nome, valor]) => [nome, valor.trim()]));
const papeis = declaracoes(regras.find((r) => r.seletor === 'html[data-c2f-appearance="dark"]').corpo);
/** Variáveis que o Escuro troca no próprio aviso, na ordem da folha. */
const doAviso = Object.assign({}, ...regras.filter((r) => /\.dashboard-update-message(?![\w-])/.test(r.seletor)).map((r) => declaracoes(r.corpo)));
/** Tons do Tailwind v4 que valem quando o tema não troca a variável. */
const TAILWIND = { 'sky-50': '#f0f9ff', 'sky-200': '#b8e6fe', 'sky-500': '#00a6f4', 'sky-800': '#00598a', 'sky-900': '#024a70' };
const cor = (tom) => { const valor = doAviso[`--color-${tom}`] ?? TAILWIND[tom], papel = valor.match(/^var\((--c2fc-[\w-]+)\)$/); return papel ? papeis[papel[1]] : valor; };
const luz = (hex) => hex.slice(1).match(/../g).map((c) => parseInt(c, 16) / 255).map((v) => (v <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4)).reduce((s, v, i) => s + v * [0.2126, 0.7152, 0.0722][i], 0);
const razao = (a, b) => { const [p, q] = [luz(a), luz(b)].sort((x, y) => y - x); return (p + 0.05) / (q + 0.05); };
const caixa = (idioma) => ler(`gestor/modulos/dashboard/resources/${idioma}/components/dashboard-cards-tailwind/dashboard-cards-tailwind.html`).match(/<!-- update-notification < -->([^]*?)<!-- update-notification > -->/)[1];

describe('REQ-440: aviso de atualização no Escuro', () => {
  it.each(['sky-900', 'sky-500', 'sky-800'])('text-%s passa de 4,5:1 sobre o fundo da caixa', (tom) => {
    expect(razao(cor(tom), cor('sky-50'))).toBeGreaterThanOrEqual(4.5);
  });

  it('fundo, borda e "×" usam papéis do tema', () => {
    for (const tom of ['sky-50', 'sky-200', 'sky-500', 'sky-800']) expect(doAviso[`--color-${tom}`], tom).toMatch(/^var\(--c2fc-[\w-]+\)$/);
  });

  it.each(['pt-br', 'en'])('todo tom da caixa em %s está entre os medidos e nenhuma cor é fixa', (idioma) => {
    const html = caixa(idioma);
    expect(html).toContain('dashboard-update-message');
    expect(new Set([...html.matchAll(/(?:bg|text|border)-([a-z]+-\d+)/g)].map((m) => m[1]))).toEqual(new Set(Object.keys(TAILWIND)));
    expect(html).not.toMatch(/#[0-9a-f]{3,8}\b(?!\]\])|rgba?\(/i);
  });
});
