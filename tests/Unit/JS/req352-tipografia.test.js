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

describe('REQ-352: .c2fc-titulo-pagina vence `[data-admin-main] h1` do layout administrativo', () => {
  // Especificidade simplificada (ids, classes/atributos, tipos) — basta para seletores simples como estes.
  const especificidade = (sel) => [
    (sel.match(/#[\w-]+/g) || []).length,
    (sel.match(/\.[\w-]+|\[[^\]]+\]|:(?!:)[\w-]+/g) || []).length,
    (sel.replace(/\[[^\]]+\]|\.[\w-]+|#[\w-]+/g, ' ').match(/(^|[\s>+~])[a-z][\w-]*/gi) || []).length,
  ];
  const maior = (a, b) => (a[0] - b[0] || a[1] - b[1] || a[2] - b[2]) > 0;
  // Regra fora de qualquer `@layer` (camada perde para CSS sem camada, independentemente da especificidade).
  const foraDeCamada = (fonte, trecho) => {
    const i = fonte.indexOf(trecho);
    let nivel = 0;
    for (let j = 0; j < i; j++) { if (fonte[j] === '{') nivel++; else if (fonte[j] === '}') nivel--; }
    return i > -1 && nivel === 0;
  };
  const LANGS = ['pt-br', 'en'];
  const layout = (lang) => readFileSync(resolve(process.cwd(), `gestor/resources/${lang}/layouts/layout-administrativo-tailwind/layout-administrativo-tailwind.css`), 'utf8')
    .replace(/\r\n/g, '\n').replace(/\/\*[\s\S]*?\*\//g, '');

  it('o motor tem a regra escopada, fora de camada, com especificidade maior que a do layout', () => {
    const regra = '[data-admin-main] .c2fc-titulo-pagina { font-size: var(--c2fc-titulo-pagina-tamanho, var(--c2fc-texto-xl)); line-height: var(--c2fc-linha-xl); }';
    expect(semComentarios).toContain(regra);
    expect(foraDeCamada(semComentarios, regra)).toBe(true);
    for (const lang of LANGS) {
      const l = layout(lang);
      expect(l, lang).toContain('[data-admin-main] h1 { display: flex; align-items: center; gap: .5rem; font-size: 1.5rem; line-height: 2rem;');
      expect(foraDeCamada(l, '[data-admin-main] h1 {'), lang).toBe(true);
    }
    expect(especificidade('[data-admin-main] h1')).toEqual([0, 1, 1]);
    expect(especificidade('.c2fc-titulo-pagina')).toEqual([0, 1, 0]);
    expect(especificidade('[data-admin-main] .c2fc-titulo-pagina')).toEqual([0, 2, 0]);
    // Contraprova: só a classe perdia.
    expect(maior(especificidade('.c2fc-titulo-pagina'), especificidade('[data-admin-main] h1'))).toBe(false);
    expect(maior(especificidade('[data-admin-main] .c2fc-titulo-pagina'), especificidade('[data-admin-main] h1'))).toBe(true);
  });

  it('no DOM: h1 com a classe fica em 22px; h1 sem a classe continua em 24px (1.5rem)', () => {
    const estilo = (texto) => { const s = document.createElement('style'); s.textContent = texto; document.head.appendChild(s); return s; };
    // Ordem real de carga não importa aqui: o layout vem depois, como pior caso.
    const s1 = estilo(css);
    const s2 = estilo(layout('pt-br'));
    document.body.innerHTML = '<main data-admin-main><h1 id="com" class="c2fc-titulo-pagina">A</h1><h1 id="sem">B</h1></main>';
    const com = getComputedStyle(document.getElementById('com'));
    const sem = getComputedStyle(document.getElementById('sem'));
    expect(com.fontSize).toBe('22px');
    expect(['24px', '1.5rem']).toContain(sem.fontSize);
    s1.remove(); s2.remove(); document.body.innerHTML = '';
  });
});
