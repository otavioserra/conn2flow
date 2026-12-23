import { execFileSync } from 'node:child_process';
import { readFileSync, writeFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { compile, optimize } from '@tailwindcss/node';
import { expect, it } from 'vitest';

/**
 * REQ-373 (BATCH-383): o CSS compilado de um projeto (`tailwind-page-bundle`) foi feito com o HTML antigo do layout e
 * da topbar e não conhece as utilities `*-[var(--c2fc-…)]`. O controles.css as entrega já compiladas pelo Tailwind.
 * Para regerar o bloco: REQ373_GERAR_PONTE=1 npx vitest run tests/Unit/JS/req373-ponte-utilities.test.js
 */
const FOLHA = 'gestor/assets/interface/controles.css';
const INICIO = '/* c2f:ponte-utilities:inicio */';
const FIM = '/* c2f:ponte-utilities:fim */';
const ler = (p) => readFileSync(p, 'utf8').replace(/\r\n/g, '\n');

function classes() {
  const arquivos = execFileSync('git', ['ls-files', '-co', '--exclude-standard', '--', 'gestor/*.html', 'gestor/*.js', 'gestor/*.php'], { encoding: 'utf8', maxBuffer: 1e8 })
    .split('\n').filter((p) => p && !/\.min\.js$|assets\/vendor|controladores\/agents/.test(p));
  const achadas = new Set();
  for (const p of arquivos) for (const [c] of ler(p).matchAll(/[^\s"'`<>]*-\[var\(--c2fc-[^\s"'`<>]*/g)) achadas.add(c);
  return [...achadas].sort();
}

async function gerar(lista) {
  const base = resolve('gestor/assets/tailwindcss');
  const compilador = await compile('@reference "./system-input.css"; @import "tailwindcss/utilities.css" layer(utilities) source(none);', { base, onDependency() {} });
  const css = optimize(compilador.build(lista), { minify: true }).code;
  const de = css.indexOf('@layer utilities{') + '@layer utilities{'.length;
  let fundo = 1; let i = de;
  while (fundo) { if (css[i] === '{') fundo++; else if (css[i] === '}') fundo--; i++; }
  // Uma regra por linha, na ordem do compilador.
  const regras = []; let inicio = de; fundo = 0;
  for (let k = de; k < i - 1; k++) { if (css[k] === '{') fundo++; else if (css[k] === '}' && --fundo === 0) { regras.push(css.slice(inicio, k + 1)); inicio = k + 1; } }
  return regras;
}

it('toda utility com papel de aparência tem no controles.css a regra que o Tailwind gera', async () => {
  const folha = ler(FOLHA);
  // Item ativo do menu: já tem regra própria, fora de camada, porque vence o literal do hover.
  const lista = classes().filter((c) => !folha.includes(`\n.${c.replace(/[[\]()]/g, '\\$&')} {`));
  expect(lista.length).toBeGreaterThan(40);
  const regras = await gerar(lista);
  const corpo = `\n@layer utilities { @layer c2f-ponte {\n${regras.join('\n')}\n} }\n`;
  const [i, f] = [folha.indexOf(INICIO), folha.indexOf(FIM)];
  expect([i > 0, f > i]).toEqual([true, true]);
  if (process.env.REQ373_GERAR_PONTE) {
    const original = readFileSync(FOLHA, 'utf8');
    const nova = folha.slice(0, i + INICIO.length) + corpo + folha.slice(f);
    writeFileSync(FOLHA, original.includes('\r\n') ? nova.replace(/\n/g, '\r\n') : nova);
    return;
  }
  expect(folha.slice(i + INICIO.length, f)).toBe(corpo);
  const semEscape = corpo.replace(/\\/g, '');
  for (const c of lista) expect(semEscape, c).toContain(`.${c}`);
}, 30_000); // compila o Tailwind: os 5 s padrão estouram com a bateria em paralelo

it('a ordem das camadas é a do Tailwind v4 e vem antes de qualquer regra', () => {
  const css = ler(FOLHA).replace(/\/\*[\s\S]*?\*\//g, '').trim();
  expect(css.startsWith('@layer properties, theme, base, components, utilities;')).toBe(true);
});
