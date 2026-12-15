import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join, relative, resolve } from 'node:path';
import { describe, expect, it } from 'vitest';

/**
 * Ui3ComplianceGuard — REQ-352 (BATCH-362), guarda inicial da conformidade UI 3.0.
 *
 * 1. O `<select>` nativo por trás do `.c2fc-select` fica blindado (sr-only estrito com !important, também
 *    em `@layer theme`, para vencer utilitários Tailwind como `w-full!`).
 * 2. Nenhum JS de `gestor/assets/interface/` nem de `gestor/modulos/` chama `alert(`/`confirm(`/`prompt(`
 *    nativos, a não ser na lista abaixo. Cada entrada diz por quê. A lista só pode diminuir. Depois da
 *    Fase 2 da REQ-352 só ficam reservas: o nativo só roda quando `c2fControles` não está na página; nos
 *    módulos, cada arquivo tem uma única chamada nativa, e ela fica no ramo de reserva.
 * 3. Todo `<select>` de HTML administrativo de módulo (`gestor/modulos/**\/resources/**\/*.html`) tem
 *    `data-c2f-select`, e toda barra de abas (`.c2fc-abas-lista` ou pai de itens `data-tab`) tem
 *    `data-c2f-abas` (nela ou num invólucro). O que fica fora está em `EXCECOES_SELECT`/`EXCECOES_ABAS`,
 *    com motivo. As listas só podem diminuir: entrada que não acha mais nada para isentar faz o teste falhar.
 */

const raiz = process.cwd();
const ler = (arquivo) => readFileSync(resolve(raiz, arquivo), 'utf8').replace(/\r\n/g, '\n');

const PERMITIDOS = {
  // Reserva: só cai no nativo quando `c2fControles` não existe (barra de edição em página pública).
  'gestor/assets/interface/html-editor.js': 'reserva sem c2fControles',
  'gestor/assets/interface/html-editor-interface.js': 'reserva sem c2fControles',
  // Reserva exigida pelo REQ-300 (tests/Unit/JS/req300-controles.test.js): `Promise.resolve(window.confirm(`
  // só quando faltam os controles.
  'gestor/modulos/admin-cron/admin-cron.js': 'reserva sem c2fControles (exigida pelo REQ-300)',
  'gestor/modulos/admin-environment/admin-environment.js': 'reserva sem c2fControles (exigida pelo REQ-300)',
  // Barra do editor visual/demonstração na página pública do site, onde `controles.js` normalmente não carrega.
  'gestor/modulos/dashboard/dashboard.demo-toolbar.js': 'reserva sem c2fControles (página pública do site)',
  'gestor/modulos/dashboard/dashboard.toolbar.js': 'reserva sem c2fControles (página pública do site)',
  // Painel: o nativo só se a biblioteca faltar (carga parcial ou falha do asset).
  'gestor/modulos/equipe/equipe.js': 'reserva sem c2fControles',
  'gestor/modulos/perfil-usuario/perfil-usuario.js': 'reserva sem c2fControles',
};

// `*` casa um trecho de um segmento do caminho. Valor: motivo, ou `{ motivo, apenas }` para isentar só as
// tags que casam com `apenas` (o resto do arquivo continua vigiado).
const EXCECOES_SELECT = {
  // Templates públicos: widgets renderizados no site do cliente, sem controles.js (auditoria §6.1, zona vermelha).
  'gestor/modulos/forms/resources/*/templates/': 'template público do site (sem controles.js)',
  'gestor/modulos/forms-search/resources/*/templates/': 'template público do site (sem controles.js)',
  'gestor/modulos/pages-index/resources/*/templates/': 'template público do site (sem controles.js)',
  'gestor/modulos/pages-index/resources/*/pages_index/': 'índice público do site (sem controles.js)',
  'gestor/modulos/publisher-index/resources/*/templates/': 'template público do site (sem controles.js)',
  // Fluxo público de login com 2FA (layout sem o motor); o 2FA do painel já é UI 3.0 (perfil-usuario-seguranca).
  'gestor/modulos/perfil-usuario/resources/*/components/perfil-usuario-2fa-campos/': 'fluxo público de 2FA (sem controles.js)',
  // Componentes Fomantic legados de reserva de interface_componente_variante() (auditoria §6.2, DEC-136).
  'gestor/modulos/admin-paginas/resources/*/components/lista-pagina-ou-sistema/': 'componente Fomantic legado (reserva)',
  'gestor/modulos/publisher-pages/resources/*/components/lista-pagina-ou-sistema-ou-publisher/': 'componente Fomantic legado (reserva)',
  // Esqueleto oculto fora de <template>: marcado só na cópia (publisher.js), senão a cópia sai com duas cascas.
  'gestor/modulos/publisher/resources/*/pages/publisher-adicionar/': { motivo: 'esqueleto oculto do publisher', apenas: /\bdropdownTemplate\b/ },
  'gestor/modulos/publisher/resources/*/pages/publisher-clonar/': { motivo: 'esqueleto oculto do publisher', apenas: /\bdropdownTemplate\b/ },
  'gestor/modulos/publisher/resources/*/pages/publisher-editar/': { motivo: 'esqueleto oculto do publisher', apenas: /\bdropdownTemplate\b/ },
};
const TETO_EXCECOES_SELECT = 11;

// Nenhuma barra administrativa fora de conformidade ao fechar a Fase 2.
const EXCECOES_ABAS = {};
const TETO_EXCECOES_ABAS = 0;

function arquivosJs(dir) {
  const saida = [];
  for (const nome of readdirSync(resolve(raiz, dir))) {
    const caminho = join(dir, nome);
    const st = statSync(resolve(raiz, caminho));
    if (st.isDirectory()) { if (nome !== 'node_modules' && nome !== 'vendor') saida.push(...arquivosJs(caminho)); continue; }
    if (nome.endsWith('.js') && !nome.endsWith('.min.js')) saida.push(relative(raiz, resolve(raiz, caminho)).replace(/\\/g, '/'));
  }
  return saida;
}

// Sem comentários (inclusive `//` de linha) e sem o conteúdo de strings simples, para não contar texto.
function codigo(fonte) {
  return fonte
    .replace(/\/\*[\s\S]*?\*\//g, '')
    .replace(/(^|[^:\\])\/\/.*$/gm, '$1')
    .replace(/'(?:[^'\\\n]|\\.)*'|"(?:[^"\\\n]|\\.)*"/g, "''");
}

const NATIVO = /(^|[^.\w$])(?:window\.)?(alert|confirm|prompt)\s*\(|window\.(alert|confirm|prompt)\s*\(/;

describe('Ui3ComplianceGuard', () => {
  it('select nativo do .c2fc-select fica blindado, também em @layer theme', () => {
    const css = ler('gestor/assets/interface/controles.css');
    const exigidos = ['position: absolute !important', 'width: 1px !important', 'height: 1px !important',
      'margin: -1px !important', 'overflow: hidden !important', 'clip: rect(0 0 0 0) !important', 'clip-path: inset(50%) !important',
      'white-space: nowrap !important', 'border: 0 !important', 'opacity: 0 !important', 'pointer-events: none !important'];
    const sem = css.replace(/\/\*[\s\S]*?\*\//g, '');
    const fora = sem.slice(sem.indexOf('.c2fc-select select.c2fc-nativo'));
    const regraFora = fora.slice(0, fora.indexOf('}'));
    const tema = sem.slice(sem.indexOf('@layer theme {'));
    const regraTema = tema.slice(0, tema.indexOf('}'));
    expect(regraTema).toContain('.c2fc-select select.c2fc-nativo');
    exigidos.forEach((d) => { expect(regraFora).toContain(d); expect(regraTema).toContain(d); });
  });

  it('sem alert/confirm/prompt nativos fora da lista de permitidos', () => {
    const achados = [...arquivosJs('gestor/assets/interface'), ...arquivosJs('gestor/modulos')]
      .filter((arquivo) => NATIVO.test(codigo(readFileSync(resolve(raiz, arquivo), 'utf8'))));
    const novos = achados.filter((arquivo) => !(arquivo in PERMITIDOS));
    expect(novos, 'use c2fControles.dialogo (alerta/confirmar/perguntar)').toEqual([]);
  });

  it('a lista de permitidos aponta para arquivos que existem', () => {
    Object.keys(PERMITIDOS).forEach((arquivo) => {
      expect(() => statSync(resolve(raiz, arquivo)), arquivo).not.toThrow();
    });
  });

  it('controles.js não usa diálogo nativo', () => {
    expect(NATIVO.test(codigo(ler('gestor/assets/interface/controles.js')))).toBe(false);
  });

  it('cada entrada da lista ainda tem nativo (senão sai da lista); nos módulos, uma só chamada, na reserva', () => {
    const NATIVO_G = new RegExp(NATIVO.source, 'g');
    Object.keys(PERMITIDOS).forEach((arquivo) => {
      const fonte = codigo(ler(arquivo));
      const achados = [...fonte.matchAll(NATIVO_G)];
      expect(achados.length, `${arquivo}: sem nativo, retire da lista`).toBeGreaterThan(0);
      if (!arquivo.startsWith('gestor/modulos/')) return;
      expect(achados.length, arquivo).toBe(1);
      // O teste do ramo (`c2fControles`) vem logo antes da chamada nativa, na mesma função.
      const antes = fonte.slice(Math.max(0, achados[0].index - 600), achados[0].index);
      expect(antes, arquivo).toContain('c2fControles');
    });
  });
});

// ----------------------------------------------------------------- HTML administrativo dos módulos

function arquivosHtml(dir) {
  const saida = [];
  for (const nome of readdirSync(resolve(raiz, dir))) {
    const caminho = join(dir, nome);
    if (statSync(resolve(raiz, caminho)).isDirectory()) { saida.push(...arquivosHtml(caminho)); continue; }
    const rel = relative(raiz, resolve(raiz, caminho)).replace(/\\/g, '/');
    if (rel.endsWith('.html') && rel.includes('/resources/')) saida.push(rel);
  }
  return saida;
}

const padrao = (chave) => new RegExp('^' + chave.replace(/[.+?^${}()|[\]\\]/g, '\\$&').replace(/\*/g, '[^/]*'));
const isencao = (lista, rel, tag) => Object.entries(lista).find(([chave, valor]) => padrao(chave).test(rel)
  && (typeof valor === 'string' || !valor.apenas || valor.apenas.test(tag)));

// Selects sem o atributo (comentários HTML fora; conteúdo de <template> conta, pois vira tela ao clonar).
function selectsSemAtributo(fonte) {
  return [...fonte.replace(/<!--[\s\S]*?-->/g, '').matchAll(/<select\b[^>]*>/gi)]
    .map((m) => m[0]).filter((tag) => !tag.includes('data-c2f-select'));
}

// Barras de abas sem `data-c2f-abas` nela ou num ancestral. Barra = `.c2fc-abas-lista` ou pai de item `data-tab`
// que não é painel (mesma regra do modo ponte em controles.js: `.tab` e `role=tabpanel` são painéis).
function barrasSemAtributo(fonte) {
  const tpl = document.createElement('template');
  tpl.innerHTML = fonte;
  const raizes = [tpl.content];
  for (let i = 0; i < raizes.length; i++) raizes[i].querySelectorAll('template').forEach((t) => raizes.push(t.content));
  const sem = [];
  for (const r of raizes) {
    const barras = new Set(r.querySelectorAll('.c2fc-abas-lista'));
    r.querySelectorAll('[data-tab]').forEach((el) => {
      if (el.classList.contains('tab') || el.getAttribute('role') === 'tabpanel' || !el.parentElement) return;
      barras.add(el.parentElement);
    });
    barras.forEach((b) => { if (!b.closest('[data-c2f-abas]')) sem.push(b.outerHTML.slice(0, b.outerHTML.indexOf('>') + 1)); });
  }
  return sem;
}

const HTMLS = arquivosHtml('gestor/modulos');

describe('Ui3ComplianceGuard — HTML administrativo dos módulos', () => {
  it('a varredura acha o HTML dos módulos', () => {
    expect(HTMLS.length).toBeGreaterThan(400);
  });

  it('os detectores pegam o que devem (contraprova)', () => {
    expect(selectsSemAtributo('<select id="a"></select><select data-c2f-select="1"></select><!-- <select> -->')).toEqual(['<select id="a">']);
    expect(selectsSemAtributo('<template><tr><td><select class="x"></select></td></tr></template>')).toHaveLength(1);
    expect(barrasSemAtributo('<div class="c2fc-abas-lista"><button>A</button></div>')).toHaveLength(1);
    expect(barrasSemAtributo('<nav class="x"><a data-tab="a">A</a><a data-tab="b">B</a></nav><div class="ui tab" data-tab="a"></div>')).toEqual(['<nav class="x">']);
    expect(barrasSemAtributo('<div data-c2f-abas><div class="tabular menu"><a class="item" data-tab="a">A</a></div></div>')).toEqual([]);
    expect(barrasSemAtributo('<template><div class="c2fc-abas-lista"></div></template>')).toHaveLength(1);
  });

  // Varre todo o HTML dos módulos: isolado ~1,7 s, com a suíte inteira em paralelo passa de 5 s (medido 8,8 s).
  it('todo <select> administrativo tem data-c2f-select (fora as exceções nomeadas)', () => {
    const faltando = [];
    for (const rel of HTMLS) {
      for (const tag of selectsSemAtributo(ler(rel))) if (!isencao(EXCECOES_SELECT, rel, tag)) faltando.push(`${rel}: ${tag.slice(0, 100)}`);
    }
    expect(faltando, 'use data-c2f-select (ou controles_select() no PHP)').toEqual([]);
  }, 30000);

  // Varre todo o HTML dos módulos: isolado ~1,7 s, com a suíte inteira em paralelo passa de 5 s (medido 8,8 s).
  it('toda barra de abas administrativa tem data-c2f-abas (fora as exceções nomeadas)', () => {
    const faltando = [];
    for (const rel of HTMLS) {
      for (const tag of barrasSemAtributo(ler(rel))) if (!isencao(EXCECOES_ABAS, rel, tag)) faltando.push(`${rel}: ${tag.slice(0, 100)}`);
    }
    expect(faltando, 'ponha data-c2f-abas na barra ou no invólucro').toEqual([]);
  }, 30000);

  it('as listas de exceções só diminuem e não guardam entrada morta', () => {
    expect(Object.keys(EXCECOES_SELECT).length).toBeLessThanOrEqual(TETO_EXCECOES_SELECT);
    expect(Object.keys(EXCECOES_ABAS).length).toBeLessThanOrEqual(TETO_EXCECOES_ABAS);
    const usar = (lista, detector) => Object.keys(lista).forEach((chave) => {
      const valor = lista[chave];
      const usada = HTMLS.some((rel) => padrao(chave).test(rel)
        && detector(ler(rel)).some((tag) => typeof valor === 'string' || !valor.apenas || valor.apenas.test(tag)));
      expect(usada, `${chave}: nada mais a isentar, retire da lista e baixe o teto`).toBe(true);
      expect(typeof valor === 'string' ? valor : valor.motivo, chave).toMatch(/\S/);
    });
    usar(EXCECOES_SELECT, selectsSemAtributo);
    usar(EXCECOES_ABAS, barrasSemAtributo);
  });
});
