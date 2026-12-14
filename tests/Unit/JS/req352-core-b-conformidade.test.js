import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join, relative, resolve } from 'node:path';
import vm from 'node:vm';
import { afterEach, describe, expect, it } from 'vitest';

/**
 * REQ-352 (BATCH-362), Fase 2, partição Core-B — conformidade UI 3.0 de forms, forms-search, galleries, menus,
 * pages-index, publisher, publisher-highlights, publisher-index, publisher-pages e variables.
 *
 * 1. Todo `<select>` de tela administrativa da partição tem `data-c2f-select` (no HTML ou no JS que o monta).
 *    Exceções documentadas: o esqueleto oculto do publisher (marcado só na cópia, ver publisher.js) e o
 *    componente legado `lista-pagina-ou-sistema-ou-publisher` (reserva Fomantic, zona vermelha).
 * 2. Toda barra de abas ligada por `data-tab` tem `data-c2f-abas` (modo ponte do motor).
 * 3. Nenhum `alert/confirm/prompt` nativo nos JS da partição.
 * Templates públicos (`resources/<lang>/templates/**`, `pages_index/**`) ficam fora: zona vermelha.
 */

const raiz = process.cwd();
const ler = (arquivo) => readFileSync(resolve(raiz, arquivo), 'utf8').replace(/\r\n/g, '\n');
const MODULOS = ['forms', 'forms-search', 'galleries', 'menus', 'pages-index', 'publisher', 'publisher-highlights',
  'publisher-index', 'publisher-pages', 'variables'];
const IDIOMAS = ['pt-br', 'en'];

function arquivos(dir, filtro) {
  const saida = [];
  for (const nome of readdirSync(resolve(raiz, dir))) {
    const caminho = join(dir, nome);
    if (statSync(resolve(raiz, caminho)).isDirectory()) { saida.push(...arquivos(caminho, filtro)); continue; }
    const rel = relative(raiz, resolve(raiz, caminho)).replace(/\\/g, '/');
    if (filtro(rel)) saida.push(rel);
  }
  return saida;
}

const ehPublico = (rel) => /\/resources\/[^/]+\/templates\//.test(rel) || rel.includes('/pages_index/');
const htmlAdministrativo = MODULOS.flatMap((m) => arquivos(`gestor/modulos/${m}/resources`, (rel) => rel.endsWith('.html') && !ehPublico(rel)));

// Selects que ficam de fora de propósito (ver cabeçalho).
const EXCECOES_SELECT = [
  /^gestor\/modulos\/publisher\/resources\/[^/]+\/pages\/publisher-(adicionar|clonar|editar)\/[^/]+\.html$/,
  /^gestor\/modulos\/publisher-pages\/resources\/pt-br\/components\/lista-pagina-ou-sistema-ou-publisher\//,
];

describe('REQ-352 Core-B: selects administrativos', () => {
  it('todo <select> de tela administrativa da partição tem data-c2f-select', () => {
    const faltando = [];
    for (const rel of htmlAdministrativo) {
      if (EXCECOES_SELECT.some((re) => re.test(rel))) continue;
      for (const m of ler(rel).matchAll(/<select\b[^>]*>/gi)) {
        if (!m[0].includes('data-c2f-select')) faltando.push(`${rel}: ${m[0].slice(0, 90)}`);
      }
    }
    expect(faltando).toEqual([]);
  });

  it('linha-modelo de campo de forms e forms-search (dentro de <template>) é select UI 3.0', () => {
    for (const [mod, cls] of [['forms', 'forms-field-type'], ['forms-search', 'forms-search-field-type']]) {
      for (const lang of IDIOMAS) {
        for (const pg of ['adicionar', 'clonar', 'editar']) {
          const html = ler(`gestor/modulos/${mod}/resources/${lang}/pages/${mod}-${pg}/${mod}-${pg}.html`);
          expect(html, `${mod}-${pg} ${lang}`).toContain(`<select data-c2f-select="1" class="c2fc-campo-selecao ${cls} dropdown">`);
        }
      }
    }
  });

  it('selects montados por JS em galleries e menus nascem com data-c2f-select', () => {
    const gal = ler('gestor/modulos/galleries/galleries.js');
    expect(gal.match(/\$\('<select data-c2f-select="1" class="c2fc-campo-selecao"><\/select>'\)/g)).toHaveLength(2);
    expect(gal).not.toMatch(/\$\('<select class=/);
    const men = ler('gestor/modulos/menus/menus.js');
    expect(men).toContain('<select data-c2f-select="1" id="condition_type" class="c2fc-campo-selecao dropdown">');
    expect(men).toContain(`$('<select data-c2f-select="1" class="c2fc-campo-selecao fluid dropdown"></select>')`);
    // O display:block inline expunha a caixa nativa por trás do controle.
    expect(men).not.toMatch(/<select[^>]*style="display:block;"/);
  });

  it('publisher: esqueleto oculto sem o atributo e marcação feita só na cópia, antes de entrar no DOM', () => {
    for (const lang of IDIOMAS) {
      for (const pg of ['adicionar', 'clonar', 'editar']) {
        const html = ler(`gestor/modulos/publisher/resources/${lang}/pages/publisher-${pg}/publisher-${pg}.html`);
        const esqueleto = html.match(/<select class="c2fc-campo-selecao dropdownTemplate field-type"[^>]*>/);
        expect(esqueleto, `publisher-${pg} ${lang}`).not.toBeNull();
      }
    }
    const js = ler('gestor/modulos/publisher/publisher.js');
    const clone = js.indexOf("$('#template-skeletons .field-row-skeleton').clone()");
    const marca = js.indexOf("rowClone.find('.dropdownTemplate').attr('data-c2f-select', '1')");
    const anexa = js.indexOf('schemaContainer.append(rowClone)');
    expect(clone).toBeGreaterThan(-1);
    expect(marca).toBeGreaterThan(clone);
    expect(anexa).toBeGreaterThan(marca);
  });
});

describe('REQ-352 Core-B: barras de abas', () => {
  it('toda barra de abas administrativa (data-tab) tem data-c2f-abas', () => {
    const faltando = [];
    let destaFatia = 0;
    for (const rel of htmlAdministrativo) {
      for (const m of ler(rel).matchAll(/<(div|nav|ul)\b[^>]*class="[^"]*\b(c2fc-abas-lista|tabular)\b[^"]*"[^>]*>/g)) {
        if (/\b(menuForms|menuConteudoForm|menuConteudoGaleria|menuConteudoMenu|menuConteudoDestaque)\b/.test(m[0])) destaFatia++;
        if (!m[0].includes('data-c2f-abas')) faltando.push(`${rel}: ${m[0].slice(0, 100)}`);
      }
    }
    expect(faltando).toEqual([]);
    // Por idioma: forms 7, forms-search 7 e 3 em cada um de galleries, menus, pages-index, publisher-index e
    // publisher-highlights = 29; × 2 idiomas = 58.
    expect(destaFatia).toBe(58);
  });
});

describe('REQ-352 Core-B: tipografia', () => {
  it('CSS montado por galleries e menus usa os tokens --c2fc-texto-* (com o mesmo valor de reserva) nos tamanhos da escala', () => {
    for (const arq of ['gestor/modulos/galleries/galleries.js', 'gestor/modulos/menus/menus.js']) {
      const js = ler(arq);
      // 12/13/18 px existem na escala: só podem aparecer como reserva dentro do token.
      expect(js.match(/font-size:\s*(12|13|18)px/g), arq).toBeNull();
      expect(js, arq).toMatch(/font-size:var\(--c2fc-texto-(xs,12px|sm,13px|lg,18px)\)/);
    }
  });
});

describe('REQ-352 Core-B: diálogos nativos', () => {
  it('nenhum JS da partição chama alert/confirm/prompt nativo', () => {
    const nativo = /(^|[^.\w$])(?:window\.)?(alert|confirm|prompt)\s*\(|window\.(alert|confirm|prompt)\s*\(/;
    const codigo = (f) => f.replace(/\/\*[\s\S]*?\*\//g, '').replace(/(^|[^:\\])\/\/.*$/gm, '$1')
      .replace(/'(?:[^'\\\n]|\\.)*'|"(?:[^"\\\n]|\\.)*"/g, "''");
    const achados = MODULOS.flatMap((m) => arquivos(`gestor/modulos/${m}`, (rel) => rel.endsWith('.js') && !rel.endsWith('.min.js')))
      .filter((rel) => nativo.test(codigo(ler(rel))));
    expect(achados).toEqual([]);
  });
});

// ---------------------------------------------------------------------------------------- funcional (motor real)

function carregarMotor() {
  delete window.c2fControles;
  vm.runInThisContext(ler('gestor/assets/interface/controles.js'), { filename: 'controles.js' });
  return window.c2fControles;
}
const microtarefas = () => new Promise((r) => setTimeout(r, 0));

afterEach(() => { document.body.innerHTML = ''; window.sessionStorage.clear(); });

describe('REQ-352 Core-B: HTML real com o motor', () => {
  it('forms-editar: as duas barras entram no modo ponte e a linha clonada do <template> vira um único select UI 3.0', async () => {
    window.history.replaceState(null, '', '/forms/editar/');
    document.body.innerHTML = ler('gestor/modulos/forms/resources/pt-br/pages/forms-editar/forms-editar.html')
      + '<table id="t"><tbody></tbody></table>';
    carregarMotor();

    for (const classe of ['menuForms', 'menuConteudoForm']) {
      const barra = document.querySelector(`.${classe}`);
      expect(barra.getAttribute('role'), classe).toBe('tablist');
      const abas = Array.from(barra.children).filter((c) => c.hasAttribute('data-tab'));
      expect(abas.every((a) => a.getAttribute('role') === 'tab')).toBe(true);
      expect(abas[0].getAttribute('aria-selected')).toBe('true');
      // 3+ abas: seletor compacto como irmão anterior; a barra continua com os mesmos `.item` que o forms.js usa.
      expect(barra.previousElementSibling.classList.contains('c2fc-abas-seletor')).toBe(true);
      expect(barra.querySelectorAll('.item[data-tab]').length).toBe(abas.length);
    }
    // A troca continua sendo do módulo: o controle só acompanha a classe `active`.
    const barra = document.querySelector('.menuForms');
    const [a0, a1] = barra.querySelectorAll('.item');
    a0.classList.remove('active'); a1.classList.add('active');
    await microtarefas();
    expect(a1.getAttribute('aria-selected')).toBe('true');
    expect(a0.getAttribute('aria-selected')).toBe('false');

    // O select dentro do <template> não é montado na carga…
    const tpl = document.querySelector('#field-row-template');
    expect(tpl.content.querySelector('.c2fc-select')).toBeNull();
    // …e a cópia (como em buildFieldRow) é montada pelo observador ao entrar no DOM, preservando o valor.
    const linha = tpl.content.querySelector('tr').cloneNode(true);
    linha.querySelector('.forms-field-type').value = 'email';
    document.querySelector('#t tbody').appendChild(linha);
    window.c2fControles.criar('select', linha.querySelector('.forms-field-type')); // = .dropdown() da ponte
    await microtarefas();
    expect(linha.querySelectorAll('.c2fc-select')).toHaveLength(1);
    expect(linha.querySelector('.forms-field-type').value).toBe('email');
  });

  it('publisher-highlights: barra sem c2fc-abas-lista também entra no modo ponte', () => {
    window.history.replaceState(null, '', '/publisher-highlights/editar/');
    document.body.innerHTML = ler('gestor/modulos/publisher-highlights/resources/pt-br/pages/publisher-highlights-editar/publisher-highlights-editar.html');
    carregarMotor();
    const barra = document.querySelector('.menuConteudoDestaque');
    expect(barra.getAttribute('role')).toBe('tablist');
    expect(barra.classList.contains('c2fc-abas-lista')).toBe(true);
    expect(barra.querySelector('.item.active').getAttribute('aria-selected')).toBe('true');
  });

  it('publisher: marcar só a cópia evita a casca duplicada que o esqueleto montado causaria', async () => {
    const esqueleto = (marcado) => `<div id="sk" style="display:none"><div class="field-row-skeleton"><select ${marcado ? 'data-c2f-select="1" ' : ''}class="c2fc-campo-selecao dropdownTemplate field-type"><option value="text">T</option><option value="html">H</option></select></div></div><div id="dest"></div>`;
    const adicionar = () => {
      const copia = document.querySelector('#sk .field-row-skeleton').cloneNode(true);
      copia.querySelector('.dropdownTemplate').setAttribute('data-c2f-select', '1'); // publisher.js
      copia.querySelector('.field-type').value = 'html';
      document.querySelector('#dest').appendChild(copia);
      window.c2fControles.criar('select', copia.querySelector('.field-type')); // .dropdown() síncrono da ponte
      return copia;
    };

    // Como ficou: esqueleto sem atributo.
    document.body.innerHTML = esqueleto(false);
    carregarMotor();
    let copia = adicionar();
    await microtarefas();
    expect(copia.querySelectorAll('.c2fc-select')).toHaveLength(1);
    expect(copia.querySelector('.field-type').value).toBe('html');

    // Contraprova: com o atributo no HTML do esqueleto, a cópia sai com duas cascas.
    document.body.innerHTML = esqueleto(true);
    carregarMotor();
    copia = adicionar();
    await microtarefas();
    expect(copia.querySelectorAll('.c2fc-select').length).toBeGreaterThan(1);
  });
});
