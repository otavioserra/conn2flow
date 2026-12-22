import { readFileSync } from 'node:fs';
import { describe, expect, it } from 'vitest';

/** REQ-388: a tabela de tokens do guia e os textos da galeria acompanham as fontes reais. */
const ler = (p) => readFileSync(p, 'utf8').replace(/\r\n/g, '\n');
const semComentarios = (s) => s.replace(/\/\*[\s\S]*?\*\//g, '');
const declaracoes = (css) => Object.fromEntries([...css.matchAll(/(--c2fc-[\w-]+):\s*([^;]+);/g)].map((m) => [m[1], m[2].trim()]));
const controles = semComentarios(ler('gestor/assets/interface/controles.css'));
const inicio = controles.indexOf('\n:root {');
const padrao = declaracoes(controles.slice(inicio, controles.indexOf('\n}', inicio)));
const folha = (id) => declaracoes(semComentarios(ler(`gestor/resources/themes/${id}/${id}.css`)));
const classico = folha('classic');
const claro = folha('light');
// Os papéis do Escuro estão no primeiro bloco; o fim da folha devolve os claros à tela sem adesão.
const doEscuro = semComentarios(ler('gestor/resources/themes/dark/dark.css'));
const escuro = declaracoes(doEscuro.slice(0, doEscuro.indexOf('}')));
// Fora da tabela: internos, tipografia, movimento e o verde de disponível, que é semântico.
const publicos = Object.keys(padrao).filter((t) => !/^--c2fc-(pg-|acao-painel|disponivel|avisos-|fonte-|texto-|linha-|dur-|vazio-|curva-|backdrop-)/.test(t)).sort();

describe.each(['pt-br', 'en'])('REQ-388: guia de temas (%s)', (idioma) => {
  const linhas = [...ler(`ai-workspace/${idioma}/docs/guides/ui-themes.md`).matchAll(/^\| `(--c2fc-[\w-]+)` \| .+? \| `(.+?)` \| `(.+?)` \| `(.+?)` \| `(.+?)` \|$/gm)];

  it('lista todos os papéis públicos, uma vez cada', () => {
    expect(linhas.map((l) => l[1]).sort()).toEqual(publicos);
  });

  it('mostra os valores atuais dos quatro temas', () => {
    for (const [, token, original, doClassico, doClaro, doEscuro] of linhas) {
      expect(original, `${token} no Original`).toBe(padrao[token].match(/^var\(--color-([\w-]+)/)?.[1] ?? padrao[token]);
      expect(doClassico, `${token} no Clássico`).toBe(classico[token]);
      expect(doClaro, `${token} no Claro`).toBe(claro[token]);
      expect(doEscuro, `${token} no Escuro`).toBe(escuro[token]);
    }
  });
});

it('os textos da galeria têm as mesmas chaves nos dois idiomas, sem vazio', () => {
  const textos = JSON.parse(ler('tests/Fixtures/req388/textos.json'));
  expect(Object.keys(textos.en)).toEqual(Object.keys(textos['pt-br']));
  for (const idioma of ['pt-br', 'en']) for (const [chave, valor] of Object.entries(textos[idioma])) expect(valor.trim(), `${idioma}: ${chave}`).not.toBe('');
});
