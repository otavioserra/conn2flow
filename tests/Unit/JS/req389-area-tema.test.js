import { execFileSync } from 'node:child_process';
import { readFileSync, writeFileSync } from 'node:fs';
import { describe, expect, it } from 'vitest';

/** REQ-389 (BATCH-399): adesão de uma tela ao tema com `data-c2f-area-tema`. As cores são medidas em tests/E2E/req389-area-tema.spec.js. */
const ler = (p) => readFileSync(p, 'utf8').replace(/\r\n/g, '\n');
const controles = ler('gestor/assets/interface/controles.css').replace(/\/\*[\s\S]*?\*\//g, '');
const ATIVO = ':root:where([data-c2f-appearance]:not([data-c2f-appearance="original"]))';
const regras = [...controles.matchAll(/([^{}]+)\{([^{}]*)\}/g)].map((m) => [m[1].trim(), m[2]]).filter(([s]) => s.includes('data-c2f-area-tema'))
  .filter(([s]) => !s.startsWith(':root[data-c2f-contraste')); // preferência independente do tema: req429-acessibilidade.test.js
/** A única regra fora do gancho geral (REQ-400): só no Escuro, na camada base e na tela, fundo e texto do conteúdo do autor. */
const AUTOR_NO_ESCURO = 'html[data-c2f-appearance="dark"] [data-c2f-area-tema="nao"]:not([data-c2f-area-tema="nao"] *)';
/** Sem a camada base e o `@media screen`, a regra venceria o CSS do autor ou valeria na impressão. */
const AUTOR_EMBRULHADO = new RegExp(`@layer base\\s*\\{\\s*@media screen\\s*\\{\\s*${AUTOR_NO_ESCURO.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}\\s*\\{[^{}]*\\}\\s*\\}\\s*\\}`);

/** Telas e componentes que já aderiram; tela nova entra aqui. */
const TELAS = [
  ...[['admin-atualizacoes', 'admin-atualizacoes'], ['admin-atualizacoes', 'admin-atualizacoes-detalhe'], ['admin-environment', 'admin-environment'], ['admin-cron', 'admin-cron'], ['admin-comunicacao', 'admin-comunicacao'], ['admin-auditoria', 'admin-auditoria'],
    ['admin-arquivos', 'admin-arquivos'], ['admin-arquivos', 'admin-arquivos-adicionar'], ['variables', 'variables'], ['equipe', 'equipe'], ['modulos', 'modulos-variaveis']].map(([m, p]) => [`gestor/modulos/${m}/resources`, `pages/${p}/${p}.html`]),
  ...[['admin-ia', 'admin-ia-listar'], ['admin-ia', 'admin-ia-adicionar'], ['admin-ia', 'admin-ia-editar'], ['admin-plugins', 'admin-plugins-teste'], ['admin-plugins', 'admin-plugins-executar'], ['forms', 'forms-view'],
    ['forms-search', 'forms-search-view'], ['forms-submissions', 'forms-submissions-view'], ['perfil-usuario', 'Area-restrita'], ['perfil-usuario', 'perfil-usuario']].map(([m, p]) => [`gestor/modulos/${m}/resources`, `pages/${p}/${p}.html`]),
  ...[['dashboard', 'demo-package'], ['usuarios-perfis', 'home-page-autocomplete-tailwind'], ['perfil-usuario', 'perfil-usuario-seguranca']].map(([m, c]) => [`gestor/modulos/${m}/resources`, `components/${c}/${c}.html`]),
  ...['interface-alerta-modal-tailwind', 'interface-delecao-modal-tailwind', 'interface-iframe-modal-tailwind', 'interface-formulario-autorizacao-provisoria-tailwind', 'interface-formulario-visualizacao-tailwind', 'html-editor-modelos-tailwind'].map((c) => ['gestor/resources', `components/${c}/${c}.html`]),
];

describe('REQ-389: data-c2f-area-tema', () => {
  it('toda regra do gancho exige tema ativo diferente do Original', () => {
    expect(regras.length).toBeGreaterThan(8);
    expect(controles, 'regra do autor fora de `@layer base { @media screen`').toMatch(AUTOR_EMBRULHADO);
    expect(regras.filter(([s]) => s === AUTOR_NO_ESCURO).map(([, corpo]) => corpo.trim())).toEqual(['background-color: #fff; color: #1e293b;']);
    for (const [seletor] of regras) if (seletor !== AUTOR_NO_ESCURO) for (const parte of seletor.split('\n').map((s) => s.trim().replace(/,$/, ''))) expect(parte.startsWith(ATIVO), parte).toBe(true);
  });

  it('as regras trocam variáveis, não propriedades: hover, foco e disabled continuam da própria classe', () => {
    for (const [seletor, corpo] of regras) {
      if (seletor === AUTOR_NO_ESCURO || /::placeholder$|:not\(\[class\*="accent-"\]\)$|\.bg-slate-900\\\/\d+$/.test(seletor)) continue;
      for (const [, nome] of corpo.matchAll(/(?:^|;)\s*([\w-]+)\s*:/g)) expect(nome, seletor).toMatch(/^--(color|radius)-/);
    }
  });

  it.each(TELAS)('%s/{pt-br,en}/%s declara o gancho nos dois idiomas', (raiz, recurso) => {
    const vezes = ['pt-br', 'en'].map((l) => ler(`${raiz}/${l}/${recurso}`).split('data-c2f-area-tema').length - 1);
    expect(vezes[0]).toBeGreaterThan(0);
    expect(vezes[1]).toBe(vezes[0]);
  });

  it('nenhum layout e nenhum conteúdo de projeto recebe o gancho por herança do painel', () => {
    const layouts = execFileSync('git', ['ls-files', '--', 'gestor/resources/*/layouts/*.html', 'gestor/modulos/*/layouts/*.html'], { encoding: 'utf8' }).split('\n').filter(Boolean);
    expect(layouts.length).toBeGreaterThan(5);
    for (const p of layouts) expect(ler(p), p).not.toContain('data-c2f-area-tema');
    expect(regras.map(([s]) => s).join()).not.toMatch(/\[data-admin-main\](?!:has\(> \.interfaceFormPadrao\) > div)/);
  });
});

/**
 * O que protege o Original (REQ-389), em tests/Fixtures/req389/original.json:
 *  - regras: toda regra que só vale com tema ativo, por arquivo, com o corpo. Perder a guarda, uma regra ou um token falha aqui.
 *  - trocas: em cada arquivo, os `--c2fc-pg-t-*` usados e a reserva, que é a cor de antes. Cor diferente muda o Original.
 * Mudou de propósito: REQ389_GRAVAR=1 npx vitest run tests/Unit/JS/req389-area-tema.test.js, e confira o diff da fixture.
 */
const FIXTURE = 'tests/Fixtures/req389/original.json';
const semIdioma = (p) => p.replace(/\/resources\/(pt-br|en)\//, '/resources/{idioma}/');
const COM_REGRAS = ['gestor/assets/interface/controles.css', 'gestor/modulos/admin-arquivos/resources/{idioma}/pages/admin-arquivos/admin-arquivos.css', 'gestor/modulos/dashboard/resources/{idioma}/components/dashboard-cards-tailwind/dashboard-cards-tailwind.css'];
/** [seletor, corpo] de cada seletor do arquivo; a vírgula dentro de parênteses não separa. */
const seletores = (p) => [...ler(p).replace(/\/\*[\s\S]*?\*\//g, '').matchAll(/([^{}]+)\{([^{}]*)\}/g)].flatMap(([, s, corpo]) => {
  const partes = ['']; let nivel = 0;
  for (const c of s) { if (c === '(' || c === '[') nivel++; if (c === ')' || c === ']') nivel--; if (c === ',' && !nivel) partes.push(''); else partes[partes.length - 1] += c; }
  return partes.map((x) => [x.trim().replace(/\s+/g, ' '), corpo.trim().replace(/\s+/g, ' ')]);
});
const USO = /var\((--c2fc-pg-t-[\w-]+)(?:,\s*((?:[^()]|\([^()]*\))*))?\)/g;
const usos = () => {
  const arquivos = execFileSync('git', ['grep', '-lF', '--untracked', '--', '--c2fc-pg-t-', 'gestor/modulos', 'gestor/resources'], { encoding: 'utf8' }).split('\n').filter((p) => /\.(html|css|js|php)$/.test(p) && !/\.(min|precompiled)\./.test(p));
  return arquivos.map((p) => [p, [...ler(p).matchAll(USO)].map(([, nome, reserva]) => `${nome.slice(12)} ${reserva ?? 'SEM RESERVA'}`)]);
};
const guardadas = (p) => seletores(p).filter(([s]) => s.startsWith(ATIVO)).map(([s, corpo]) => `${s.slice(ATIVO.length).trim()} { ${corpo} }`);

describe('REQ-389: o Original e o recurso desligado não mudam', () => {
  if (process.env.REQ389_GRAVAR) {
    const trocas = Object.fromEntries(usos().filter(([p]) => !p.includes('/resources/en/')).map(([p, l]) => [semIdioma(p), l]));
    writeFileSync(FIXTURE, JSON.stringify({ regras: Object.fromEntries(COM_REGRAS.map((p) => [p, guardadas(p.replace('{idioma}', 'pt-br'))])), trocas }, null, 1) + '\n');
  }
  const esperado = JSON.parse(ler(FIXTURE));
  const idiomas = (p) => (p.includes('{idioma}') ? ['pt-br', 'en'].map((l) => p.replace('{idioma}', l)) : [p]);

  it.each(COM_REGRAS.flatMap((p) => idiomas(p).map((q) => [q, p])))('%s: as regras novas exigem tema ativo e estão completas', (arquivo, chave) => {
    expect(esperado.regras[chave].length).toBeGreaterThan(5);
    expect(guardadas(arquivo)).toEqual(esperado.regras[chave]);
    const soltas = new Set(seletores(arquivo).filter(([s]) => !s.startsWith(ATIVO)).map(([s, corpo]) => `${s} { ${corpo} }`));
    for (const regra of esperado.regras[chave]) expect(soltas.has(regra), `sem a guarda: ${regra}`).toBe(false);
  });

  it('o cinza com tema ativo vem antes do hover de .c2fc-acao, que tem a mesma especificidade', () => {
    const lista = seletores(COM_REGRAS[0]).map(([s]) => s);
    const hover = lista.indexOf('.c2fc-acao:hover');
    for (const nome of ['grey', 'black']) {
      const i = lista.indexOf(`${ATIVO} .c2fc-cor-${nome}`);
      expect(i, nome).toBeGreaterThan(-1);
      expect(i, nome).toBeLessThan(hover);
    }
  });

  it('cada troca de cor fixa por token mantém a cor de antes na reserva', () => {
    const atual = usos();
    expect(atual.map(([p]) => p).sort()).toEqual(Object.keys(esperado.trocas).flatMap(idiomas).sort());
    for (const [p, lista] of atual) expect(lista, p).toEqual(esperado.trocas[semIdioma(p)]);
  });

  it('--c2fc-pg-t-* só é definido com tema ativo, e todo nome usado existe', () => {
    const donos = seletores(COM_REGRAS[0]).filter(([, corpo]) => /--c2fc-pg-t-[\w-]+\s*:/.test(corpo));
    expect(donos.map(([s]) => s)).toEqual([ATIVO]);
    const definidos = new Set([...donos[0][1].matchAll(/--c2fc-pg-t-([\w-]+)\s*:/g)].map((m) => m[1]));
    for (const [p, lista] of usos()) for (const uso of lista) expect(definidos.has(uso.split(' ')[0]), `${p}: ${uso}`).toBe(true);
  });
});
