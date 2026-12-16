import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, it } from 'vitest';

/**
 * REQ-360 (BATCH-370) — guarda estática do CSS de movimento em `gestor/assets/interface/controles.css`.
 * Lê o arquivo como texto (CRLF normalizado), tira os comentários e percorre as regras com um parser mínimo
 * de chaves, guardando os at-rules que envolvem cada regra (`@media`, `@supports`, `@layer`, `@starting-style`).
 *
 * Garante: tokens de movimento no primeiro `:root`; bloco de reduced motion com durações zeradas, uma iteração
 * e o spinner de fora; painel do select sem transform/translate/scale (REQ-320 mede e posiciona o painel);
 * nenhum `@keyframes` animando geometria; blindagem do `<select>` nativo intacta; saída de diálogo com
 * `overlay` só dentro de `@supports (overlay: auto)` (I2: sem `overlay` o diálogo fecha como "fantasma" no
 * fluxo da página em Safari/Firefox); e as classes do contrato JS × CSS.
 */

const CAMINHO = 'gestor/assets/interface/controles.css';
const bruto = readFileSync(resolve(process.cwd(), CAMINHO), 'utf8').replace(/\r\n/g, '\n');
const css = bruto.replace(/\/\*[\s\S]*?\*\//g, '');

/** Fecha a chave aberta em `abre` (índice do `{`) e devolve o índice do `}` correspondente. */
function fechar(texto, abre) {
  let nivel = 0;
  let aspas = null;
  for (let i = abre; i < texto.length; i++) {
    const c = texto[i];
    if (aspas) { if (c === '\\') { i++; } else if (c === aspas) { aspas = null; } continue; }
    if (c === '"' || c === "'") { aspas = c; continue; }
    if (c === '{') nivel++;
    else if (c === '}' && --nivel === 0) return i;
  }
  throw new Error('chave sem par em ' + abre);
}

const AGRUPADORES = /^@(media|supports|layer|starting-style|container|document)\b/;

/** Lista plana de regras: { prelude, corpo, pais: [preludes dos at-rules], keyframes: bool }. */
function regras(texto, pais = []) {
  const saida = [];
  let i = 0;
  let inicio = 0;
  while (i < texto.length) {
    const c = texto[i];
    if (c === ';' ) { inicio = i + 1; i++; continue; }
    if (c === '{') {
      const fim = fechar(texto, i);
      const prelude = texto.slice(inicio, i).trim();
      const corpo = texto.slice(i + 1, fim);
      if (AGRUPADORES.test(prelude)) {
        saida.push(...regras(corpo, [...pais, prelude]));
      } else if (/^@(-webkit-)?keyframes\b/.test(prelude)) {
        saida.push({ prelude, corpo, pais, keyframes: true });
      } else {
        saida.push({ prelude, corpo, pais, keyframes: false });
      }
      i = fim + 1;
      inicio = i;
      continue;
    }
    i++;
  }
  return saida;
}

/** Nomes das propriedades declaradas num corpo (inclui os dos passos de um @keyframes). */
function propriedades(corpo) {
  const semBlocos = corpo.replace(/[{}]/g, ';');
  return semBlocos.split(';').map((d) => d.split(':')[0].trim().toLowerCase()).filter(Boolean);
}

const TODAS = regras(css);
const nomeKeyframes = (r) => r.prelude.replace(/^@(-webkit-)?keyframes\s+/, '').trim();

describe('controles.css — movimento REQ-360', () => {
  it('o parser enxerga o arquivo (sanidade)', () => {
    expect(TODAS.length).toBeGreaterThan(200);
    expect(TODAS.some((r) => r.keyframes)).toBe(true);
    expect(TODAS.some((r) => r.pais.some((p) => p.startsWith('@supports')))).toBe(true);
  });

  it('os tokens de movimento estão no primeiro :root', () => {
    const raiz = TODAS.find((r) => r.prelude === ':root' && r.pais.length === 0);
    expect(raiz).toBeDefined();
    for (const token of ['--c2fc-dur-rapida', '--c2fc-dur-base', '--c2fc-dur-suave', '--c2fc-curva-padrao', '--c2fc-curva-mola', '--c2fc-curva-mola-suave', '--c2fc-backdrop-blur']) {
      expect(propriedades(raiz.corpo), token).toContain(token);
    }
  });

  it('reduced motion zera as durações, força uma iteração e deixa o spinner girar', () => {
    const reduzido = TODAS.filter((r) => r.pais.some((p) => /prefers-reduced-motion:\s*reduce/.test(p)));
    expect(reduzido.length).toBeGreaterThan(0);
    const raiz = reduzido.find((r) => r.prelude === ':root');
    expect(raiz).toBeDefined();
    for (const token of ['--c2fc-dur-rapida', '--c2fc-dur-base', '--c2fc-dur-suave']) {
      expect(raiz.corpo).toMatch(new RegExp(token + ':\\s*(0\\.01ms|0ms|0s|0)\\s*(;|$)'));
    }
    const geral = reduzido.find((r) => /animation-duration/.test(r.corpo));
    expect(geral).toBeDefined();
    expect(geral.corpo).toMatch(/animation-iteration-count:\s*1\s*!important/);
    expect(geral.prelude).toContain(':not(.c2fc-giro)');
    expect(geral.prelude).toContain(':not(.loading)');
  });

  it('o painel do select (inclusive .c2fc-flutuante e seus keyframes) não usa transform/translate/scale (REQ-320)', () => {
    const proibidas = /^(-webkit-)?(transform|translate|scale)$/;
    const painel = TODAS.filter((r) => !r.keyframes && /\.c2fc-select-painel|\.c2fc-flutuante/.test(r.prelude));
    expect(painel.length).toBeGreaterThan(2);
    for (const r of painel) {
      expect(propriedades(r.corpo).filter((p) => proibidas.test(p)), r.prelude).toEqual([]);
    }
    for (const nome of ['c2fc-painel-abaixo', 'c2fc-painel-acima']) {
      const kf = TODAS.find((r) => r.keyframes && nomeKeyframes(r) === nome);
      expect(kf, nome).toBeDefined();
      expect(propriedades(kf.corpo).filter((p) => proibidas.test(p)), nome).toEqual([]);
    }
  });

  it('nenhum @keyframes anima geometria (width/height/top/left/right/bottom)', () => {
    const geometria = /^(width|height|top|left|right|bottom|min-width|min-height|max-width|max-height|inset)$/;
    const ruins = TODAS.filter((r) => r.keyframes)
      .map((r) => [nomeKeyframes(r), propriedades(r.corpo).filter((p) => geometria.test(p))])
      .filter(([, props]) => props.length);
    expect(ruins).toEqual([]);
  });

  it('@layer theme continua e a blindagem do <select> nativo está intacta', () => {
    expect(bruto).toContain('@layer theme {');
    const blindagem = 'position: absolute !important; width: 1px !important; height: 1px !important; min-width: 0 !important; min-height: 0 !important; margin: -1px !important; padding: 0 !important; overflow: hidden !important; clip: rect(0 0 0 0) !important; clip-path: inset(50%) !important; white-space: nowrap !important; border: 0 !important; opacity: 0 !important; pointer-events: none !important; appearance: none !important; -webkit-appearance: none !important;';
    expect(bruto).toContain('.c2fc-select select.c2fc-nativo { ' + blindagem + ' }');
    const tema = TODAS.find((r) => r.pais.includes('@layer theme') && r.prelude.includes('.c2fc-select select.c2fc-nativo'));
    expect(tema).toBeDefined();
    expect(tema.corpo.trim()).toBe(blindagem);
  });

  it('a saída com overlay/allow-discrete dos diálogos só vale dentro de @supports (overlay: auto) (I2)', () => {
    const discretas = TODAS.filter((r) => !r.keyframes && /transition-property:[^;]*\b(overlay|display)\b|allow-discrete/.test(r.corpo));
    expect(discretas.length).toBeGreaterThanOrEqual(3);
    for (const r of discretas) {
      expect(r.pais.some((p) => /^@supports\s*\(\s*overlay:\s*auto\s*\)$/.test(p)), r.prelude).toBe(true);
    }
    for (const alvo of ['dialog[data-c2f-dialogo]', 'dialog[data-c2f-drawer]', '::backdrop']) {
      expect(discretas.some((r) => r.prelude.includes(alvo)), alvo).toBe(true);
    }
    // Fora do @supports a entrada continua animada (opacity/transform) e o fundo em fade.
    const base = TODAS.filter((r) => !r.keyframes && r.pais.length === 0 && /transition-property/.test(r.corpo));
    expect(base.some((r) => r.prelude.startsWith('dialog[data-c2f-dialogo], dialog.c2fc-paleta') && /transition-property:\s*opacity,\s*transform;/.test(r.corpo))).toBe(true);
    expect(base.some((r) => r.prelude === 'dialog[data-c2f-drawer]' && /transition-property:\s*transform;/.test(r.corpo))).toBe(true);
  });

  it('as classes do contrato JS × CSS existem', () => {
    for (const classe of ['.c2fc-indicador-deslizante', '.c2fc-indicador-instantaneo', '.c2fc-indicador-trocando', '.c2fc-com-indicador', '.c2fc-overlay-saindo', '.c2fc-aviso-saindo', '.c2fc-entrada-escalonada', '.c2fc-divisor-hachura']) {
      expect(TODAS.some((r) => !r.keyframes && new RegExp(classe.replace('.', '\\.') + '(?![\\w-])').test(r.prelude)), classe).toBe(true);
    }
  });
});
