import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, it } from 'vitest';

/**
 * REQ-416: a página do site não carrega os temas do painel, então a barra repete os tons do Escuro em `--c2f-tb-*`.
 * Aqui os dois lados são comparados, para que uma mudança em dark.css não deixe a Editbar para trás.
 */
const ler = (arquivo) => readFileSync(resolve(process.cwd(), arquivo), 'utf8').replace(/\r\n/g, '\n');
const bloco = (css, seletor) => {
  const inicio = css.indexOf(`${seletor} {`);
  expect(inicio, seletor).toBeGreaterThan(-1);
  return css.slice(inicio, css.indexOf('}', inicio) + 1);
};
const tokens = (texto) => Object.fromEntries([...texto.matchAll(/(--[\w-]+):\s*([^;]+);/g)].map(([, nome, valor]) => [nome, valor.trim()]));
const barra = (idioma) => bloco(ler(`gestor/modulos/dashboard/resources/${idioma}/pages/dashboard-site-toolbar/dashboard-site-toolbar.html`), '#c2f-toolbar-root[data-c2f-tb-esquema="dark"]');

const PARES = {
  fundo: '--c2fc-superficie', borda: '--c2fc-borda-base', realce: '--c2fc-superficie-3', texto: '--c2fc-tx', 'texto-2': '--c2fc-tx-3',
  ativo: '--c2fc-selecao', 'ativo-texto': '--c2fc-acao-escuro', campo: '--c2fc-campo-bg', 'campo-borda': '--c2fc-campo-borda',
  erro: '--tema-dark-erro', 'erro-fundo': '--tema-dark-erro-fundo', ok: '--c2fc-disponivel', 'ok-sobre': '--c2fc-acao-sobre',
};

describe('REQ-416: tons escuros da Editbar', () => {
  it('são os do tema Escuro do Core', () => {
    const tema = tokens(bloco(ler('gestor/resources/themes/dark/dark.css'), 'html[data-c2f-appearance="dark"]'));
    const esperado = Object.fromEntries(Object.entries(PARES).map(([nome, papel]) => [`--c2f-tb-${nome}`, tema[papel]]));
    expect(Object.values(esperado)).not.toContain(undefined);
    expect(tokens(barra('pt-br'))).toEqual({ '--c2f-tb-esquema': 'dark', ...esperado });
  });

  it('são iguais em pt-br e en', () => {
    expect(barra('en')).toBe(barra('pt-br'));
  });
});
