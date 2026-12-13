import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, it } from 'vitest';

/** REQ-352 (BATCH-362) — Frente 2.1.1/2.1.2: escala tipográfica e fim dos shorthands `font: … inherit`. */

const css = readFileSync(resolve(process.cwd(), 'gestor/assets/interface/controles.css'), 'utf8').replace(/\r\n/g, '\n');
const semComentarios = css.replace(/\/\*[\s\S]*?\*\//g, '');
const raiz = semComentarios.slice(semComentarios.indexOf(':root'), semComentarios.indexOf('}', semComentarios.indexOf(':root')));

describe('REQ-352: tipografia dos controles', () => {
  it('declara a escala em :root (fonte, tamanhos e alturas de linha)', () => {
    expect(raiz).toMatch(/--c2fc-fonte-sans: system-ui/);
    expect(raiz).toMatch(/--c2fc-fonte-mono: ui-monospace/);
    const tamanhos = { xs: 12, sm: 13, base: 14, md: 15, lg: 18, xl: 22, '2xl': 26 };
    Object.entries(tamanhos).forEach(([nome, px]) => {
      expect(raiz).toContain(`--c2fc-texto-${nome}: ${px}px;`);
      expect(raiz).toMatch(new RegExp(`--c2fc-linha-${nome}: 1\\.\\d+;`));
    });
  });

  it('`--c2fc-texto` continua sendo COR (não foi renomeado nem virou tamanho)', () => {
    expect(semComentarios).toMatch(/\.c2fc-acao \{[^}]*--c2fc-texto: #334155;[^}]*color: var\(--c2fc-texto\)/);
    expect(semComentarios).not.toMatch(/--c2fc-texto:\s*\d+px/);
  });

  it('nenhum shorthand `font:` combina valores com `inherit` (declaração inválida, descartada pelo navegador)', () => {
    const invalidos = semComentarios.match(/font:\s*[^;}]*\S\s+inherit\b/g) || [];
    expect(invalidos).toEqual([]);
  });

  it('valores de base de botão/entrada/busca ficam em @layer base para perder para utilitários Tailwind', () => {
    const base = semComentarios.slice(semComentarios.indexOf('@layer base {'));
    const bloco = base.slice(0, base.indexOf('\n}\n'));
    expect(bloco).toMatch(/\.c2fc-botao \{ font-family: inherit; font-size: var\(--c2fc-texto-base\); font-weight: 500;/);
    expect(bloco).toMatch(/\.c2fc-entrada, \.c2fc-campo-entrada \{ font-size: var\(--c2fc-texto-base\)/);
    expect(bloco).toMatch(/\.c2fc-select-busca \{/);
    expect(bloco).toMatch(/\.c2f-painel-pagina \{ font-family: var\(--c2fc-fonte-sans\); font-size: var\(--c2fc-texto-base\)/);
  });

  it('classes semânticas de texto usam a escala', () => {
    [
      ['c2fc-titulo-pagina', 'var(--c2fc-titulo-pagina-tamanho, var(--c2fc-texto-xl))'],
      ['c2fc-titulo-secao', 'var(--c2fc-texto-lg)'],
      ['c2fc-subtitulo', 'var(--c2fc-texto-md)'],
      ['c2fc-rotulo-campo', 'var(--c2fc-texto-base)'],
      ['c2fc-texto-ajuda', 'var(--c2fc-texto-xs)'],
    ].forEach(([classe, tamanho]) => {
      expect(semComentarios).toMatch(new RegExp(`\\.${classe} \\{[^}]*font-size: ${tamanho.replace(/[()]/g, '\\$&')}`));
    });
    expect(semComentarios).toContain('.c2fc-mono { font-family: var(--c2fc-fonte-mono); }');
  });
});
