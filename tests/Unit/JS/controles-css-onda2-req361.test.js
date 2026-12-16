import { readFileSync } from 'node:fs';
import { describe, expect, it } from 'vitest';

/**
 * REQ-361 (BL-088), integração no controles.css: estados vazios `.c2fc-vazio*` (traço por stroke-dashoffset),
 * cartão de modelo tematizado, prévia do Editor (`.c2fc-previa-troca`) e o bloco reduced motion estático.
 * Também: o helper `window.c2fVazio` entra com os controles (controles.php), não mais duplicado na listagem.
 */
const bruto = readFileSync('gestor/assets/interface/controles.css', 'utf8').replace(/\r\n/g, '\n');
const css = bruto.replace(/\/\*[\s\S]*?\*\//g, '');

function bloco(texto, abre) {
  let nivel = 0;
  for (let i = abre; i < texto.length; i++) {
    if (texto[i] === '{') nivel++;
    else if (texto[i] === '}' && --nivel === 0) return texto.slice(abre + 1, i);
  }
  throw new Error('bloco sem fim');
}
const reduce = bloco(css, css.indexOf('{', css.lastIndexOf('@media (prefers-reduced-motion: reduce)')));
const foraReduce = css.slice(0, css.lastIndexOf('@media (prefers-reduced-motion: reduce)'));
/** Corpo da primeira regra (fora do reduce) cujo seletor é exatamente `sel`. */
function regra(texto, sel) {
  const esc = sel.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
  const m = new RegExp(`(?:^|[}\\n])\\s*${esc}\\s*\\{([^}]*)\\}`).exec(texto);
  return m ? m[1] : null;
}

describe('estados vazios .c2fc-vazio*', () => {
  it('as regras existem e o traço é desenhado por stroke-dashoffset 1 → 0 com tokens reais', () => {
    for (const sel of ['.c2fc-vazio', '.c2fc-vazio-svg', '.c2fc-vazio-titulo', '.c2fc-vazio-texto']) expect(regra(foraReduce, sel), sel).not.toBeNull();
    const traco = regra(foraReduce, '.c2fc-vazio-traco');
    expect(traco).toMatch(/stroke-dasharray:\s*1/);
    expect(traco).toMatch(/animation:\s*c2fc-vazio-desenhar var\(--c2fc-vazio-traco-dur, 420ms\) cubic-bezier\(\.4, 0, \.2, 1\)/); // REQ-362: duração visível
    expect(css).toMatch(/@keyframes c2fc-vazio-desenhar\s*\{\s*from\s*\{\s*stroke-dashoffset:\s*1;\s*\}\s*to\s*\{\s*stroke-dashoffset:\s*0;\s*\}\s*\}/);
    expect(css).not.toContain('--c2fc-curva-saida');
  });

  it('reduced motion: traços estáticos e já desenhados', () => {
    expect(regra(reduce, '.c2fc-vazio-traco')).toMatch(/animation:\s*none;\s*stroke-dashoffset:\s*0/);
  });
});

describe('cartão de modelo e prévia do Editor', () => {
  it('hover/foco/selecionado tematizados por --c2fc-acao*, só transform/sombra/cor; prévia só com opacity sutil', () => {
    const hover = regra(foraReduce, '.c2fc-modelo-cartao:hover, .c2fc-modelo-cartao:focus-within');
    expect(hover).toContain('var(--c2fc-acao');
    const props = [...hover.matchAll(/([a-z-]+)\s*:/g)].map((m) => m[1]);
    expect(props.every((p) => ['border-color', 'box-shadow', 'transform'].includes(p))).toBe(true);
    expect(regra(foraReduce, '.c2fc-modelo-cartao.c2fc-modelo-selecionado')).toContain('var(--c2fc-acao)');
    const troca = regra(foraReduce, '#iframe-visualizacao-pagina.c2fc-previa-troca');
    expect(troca.trim()).toMatch(/^opacity:\s*\.\d+;?$/);
    expect(parseFloat(troca.split(':')[1])).toBeGreaterThanOrEqual(0.6);
    // Nada de largura/altura/posição no iframe da prévia nem no palco do editor visual.
    expect(regra(foraReduce, '#iframe-visualizacao-pagina').trim()).toMatch(/^transition:\s*opacity [^;]+;?$/);
    expect(css).not.toMatch(/#iframe-preview[^{]*c2fc-previa/);
  });

  it('reduced motion: cartões, capa e prévia sem transição nem transform', () => {
    expect(regra(reduce, '.c2fc-modelo-cartao, .c2fc-modelo-capa > img, #iframe-visualizacao-pagina')).toMatch(/transition:\s*none/);
    expect(regra(reduce, '.c2fc-modelo-cartao:hover, .c2fc-modelo-cartao:focus-within, .c2fc-modelo-cartao:hover .c2fc-modelo-capa > img')).toMatch(/transform:\s*none/);
  });

  it('todo token --c2fc-* usado pelas regras novas existe no :root', () => {
    const root = bloco(css, css.indexOf('{', css.indexOf(':root')));
    const novas = [regra(foraReduce, '.c2fc-vazio'), regra(foraReduce, '.c2fc-vazio-svg'), regra(foraReduce, '.c2fc-vazio-traco'),
      regra(foraReduce, '.c2fc-modelo-cartao'), regra(foraReduce, '.c2fc-modelo-cartao:hover, .c2fc-modelo-cartao:focus-within'),
      regra(foraReduce, '.c2fc-modelo-capa > img'), regra(foraReduce, '#iframe-visualizacao-pagina'),
      ...bloco(css, css.indexOf('{', css.indexOf('@layer base {\n    .c2fc-vazio-titulo'))).split('\n')].join('\n');
    const usados = [...new Set([...novas.matchAll(/var\((--c2fc-[a-z0-9-]+)/g)].map((m) => m[1]))];
    expect(usados.length).toBeGreaterThan(5);
    for (const t of usados) expect(root, t).toMatch(new RegExp(`${t}\\s*:`));
  });
});

describe('helper window.c2fVazio com os controles', () => {
  it('controles.php inclui vazio-svg.js (uma vez, mesma versão) e a listagem Tailwind não o repete', () => {
    const php = readFileSync('gestor/bibliotecas/controles.php', 'utf8');
    expect(php).toMatch(/recursos_tag_js\('interface\/vazio-svg\.js', \$versao\)/);
    expect(php).toMatch(/if\(!in_array\(\$vazio, \$_GESTOR\['javascript'\], true\)\)/);
    const listar = readFileSync('gestor/bibliotecas/interface-listar-tailwind.php', 'utf8');
    expect(listar).not.toContain('vazio-svg.js');
    // A listagem chama interface_assets_incluir() (que inclui os controles) antes de enfileirar o seu script.
    const corpo = listar.slice(listar.indexOf('function interface_listar_tailwind_finalizar'));
    expect(corpo.indexOf('interface_assets_incluir()')).toBeGreaterThan(-1);
    expect(corpo.indexOf('interface_assets_incluir()')).toBeLessThan(corpo.indexOf("interface/interface-listar-tailwind.js"));
  });
});
