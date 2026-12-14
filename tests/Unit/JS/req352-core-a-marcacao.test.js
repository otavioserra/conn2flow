import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join, resolve } from 'node:path';
import vm from 'node:vm';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';

/**
 * REQ-352 / BATCH-362 — Fase 2, partição Core-A (admin-*): conformidade UI 3.0.
 *
 * - todo <select> das telas administrativas da partição tem `data-c2f-select` (os legados Fomantic de reserva
 *   `lista-pagina-ou-sistema` e `layout-profile-*` ficam fora: zona vermelha);
 * - toda `.c2fc-abas-lista` tem `data-c2f-abas` (nela ou num invólucro);
 * - nenhum alert/confirm/prompt nativo nos JS da partição, salvo as reservas exigidas pelo REQ-300
 *   (admin-cron e admin-environment: `Promise.resolve(window.confirm(` só quando faltam os controles);
 * - alertas improvisados trocados por `.c2fc-alerta-*` / `.c2fc-nota` e títulos do admin-ia por `.c2fc-titulo-pagina`;
 * - funcional: as abas do admin-plugins e do admin-environment no modo `data-tab` do motor.
 */

const raiz = process.cwd();
const ler = (arquivo) => readFileSync(resolve(raiz, arquivo), 'utf8').replace(/\r\n/g, '\n');
const MOD = 'gestor/modulos';
const PARTICAO = ['admin-arquivos', 'admin-atualizacoes', 'admin-categorias', 'admin-comunicacao', 'admin-cron',
  'admin-environment', 'admin-ia', 'admin-paginas', 'admin-plugins', 'admin-templates', 'admin-componentes',
  'admin-layouts', 'admin-modos-ia', 'admin-prompts-ia'];
// Zona vermelha (REQ-352, auditoria §4): reservas Fomantic de interface_componente_variante(), não tocadas.
const LEGADOS = ['/components/lista-pagina-ou-sistema/', '/components/layout-profile-'];

function arquivos(dir, filtro) {
  const saida = [];
  for (const nome of readdirSync(resolve(raiz, dir))) {
    const caminho = join(dir, nome).replace(/\\/g, '/');
    if (statSync(resolve(raiz, caminho)).isDirectory()) saida.push(...arquivos(caminho, filtro));
    else if (filtro(caminho)) saida.push(caminho);
  }
  return saida;
}

const htmls = PARTICAO.flatMap((m) => arquivos(`${MOD}/${m}`, (c) => c.endsWith('.html')))
  .filter((c) => !LEGADOS.some((l) => c.includes(l)));

describe('Core-A — selects e abas', () => {
  it('todo <select> das telas administrativas tem data-c2f-select', () => {
    const sem = [];
    for (const arq of htmls) {
      for (const tag of ler(arq).match(/<select\b[^>]*>/g) || []) if (!tag.includes('data-c2f-select')) sem.push(`${arq}: ${tag}`);
    }
    const php = ler(`${MOD}/admin-atualizacoes/admin-atualizacoes.php`);
    for (const tag of php.match(/<select\b[^>]*>/g) || []) if (!tag.includes('data-c2f-select')) sem.push(`admin-atualizacoes.php: ${tag}`);
    expect(sem).toEqual([]);
  });

  it('o select da decisão em lote é UI 3.0 e mantém o gancho do JS', () => {
    expect(ler(`${MOD}/admin-atualizacoes/admin-atualizacoes.php`))
      .toContain('<select id="choques-lote-entrega" class="c2fc-campo-selecao" data-c2f-select="1" data-choques-lote-entrega>');
  });

  it('toda .c2fc-abas-lista tem data-c2f-abas (nela ou no invólucro)', () => {
    const sem = [];
    for (const arq of htmls) {
      const fonte = ler(arq);
      const re = /<div\b[^>]*class="[^"]*\bc2fc-abas-lista\b[^"]*"[^>]*>/g;
      let m;
      while ((m = re.exec(fonte))) {
        if (m[0].includes('data-c2f-abas')) continue;
        const antes = fonte.slice(Math.max(0, m.index - 400), m.index);
        if (/data-c2f-abas[\s>=]/.test(antes)) continue;
        sem.push(`${arq}: ${m[0]}`);
      }
    }
    expect(sem).toEqual([]);
  });
});

describe('Core-A — diálogos nativos', () => {
  const semComentarios = (f) => f.replace(/\/\*[\s\S]*?\*\//g, '').replace(/(^|[^:\\])\/\/.*$/gm, '$1');
  const NATIVO = /(^|[^.\w$])(window\.)?(alert|confirm|prompt)\s*\(/g;
  const RESERVAS = { 'admin-cron/admin-cron.js': 1, 'admin-environment/admin-environment.js': 1 };

  it('só as reservas do REQ-300 (cron e environment) chamam o nativo, e só sem os controles', () => {
    const js = PARTICAO.flatMap((m) => arquivos(`${MOD}/${m}`, (c) => c.endsWith('.js') && !c.endsWith('.min.js')));
    for (const arq of js) {
      const rel = arq.slice(MOD.length + 1);
      const fonte = semComentarios(ler(arq));
      const achados = (fonte.match(NATIVO) || []).length;
      expect(achados, rel).toBe(RESERVAS[rel] || 0);
      if (RESERVAS[rel]) {
        expect(fonte, rel).toContain('Promise.resolve(window.confirm(');
        expect(fonte, rel).toContain('window.c2fControles.dialogo.confirmar(');
      }
    }
  });
});

describe('Core-A — alertas, notas e tipografia (pt-br e en)', () => {
  const casos = [
    ['admin-arquivos/resources/{l}/pages/admin-arquivos-adicionar/admin-arquivos-adicionar.html', 'class="c2fc-alerta c2fc-alerta-erro" role="alert"'],
    ['admin-paginas/resources/{l}/pages/admin-paginas-editar/admin-paginas-editar.html', 'class="c2fc-alerta c2fc-alerta-info"'],
    ['admin-templates/resources/{l}/pages/admin-templates-editar/admin-templates-editar.html', 'class="c2fc-alerta c2fc-alerta-info"'],
    ['admin-categorias/resources/{l}/pages/admin-categorias-adicionar-filho/admin-categorias-adicionar-filho.html', 'class="c2fc-nota mb-4 inline-flex items-center gap-2"'],
    ['admin-plugins/resources/{l}/pages/admin-plugins-teste/admin-plugins-teste.html', '<aside class="c2fc-nota">'],
    ['admin-cron/resources/{l}/pages/admin-cron/admin-cron.html', 'id="cron-form-aviso" class="c2fc-alerta c2fc-alerta-aviso hidden text-xs"'],
    ['admin-ia/resources/{l}/pages/admin-ia-listar/admin-ia-listar.html', '<h1 class="c2fc-titulo-pagina flex items-center gap-2">'],
    ['admin-ia/resources/{l}/pages/admin-ia-adicionar/admin-ia-adicionar.html', '<h1 class="c2fc-titulo-pagina flex items-center gap-2">'],
    ['admin-ia/resources/{l}/pages/admin-ia-editar/admin-ia-editar.html', '<h1 class="c2fc-titulo-pagina flex items-center gap-2">'],
  ];
  for (const lang of ['pt-br', 'en']) {
    it(`${lang}: componentes do motor no lugar das cores à mão`, () => {
      for (const [modelo, esperado] of casos) expect(ler(`${MOD}/${modelo.replace('{l}', lang)}`), modelo).toContain(esperado);
    });
  }

  it('alertas montados em PHP usam .c2fc-alerta (atualizações e teste de plugins)', () => {
    const atual = ler(`${MOD}/admin-atualizacoes/admin-atualizacoes.php`);
    expect(atual).not.toMatch(/border-amber-300 bg-amber-50|border-emerald-300 bg-emerald-50/);
    expect(atual.match(/c2fc-alerta c2fc-alerta-aviso/g)).toHaveLength(3);
    expect(atual).toContain('<div class="c2fc-alerta c2fc-alerta-sucesso" data-choque-resolvido>');
    const plug = ler(`${MOD}/admin-plugins/admin-plugins.php`);
    expect(plug).not.toMatch(/bg-(emerald|rose|amber)-50 p-4/);
    expect(plug.match(/c2fc-alerta c2fc-alerta-(sucesso|erro|aviso)/g)).toHaveLength(10);
  });
});

// ----------------------------------------------------------------- funcional: abas no modo `data-tab` do motor

function carregarControles() {
  delete window.c2fControles;
  vm.runInThisContext(ler('gestor/assets/interface/controles.js'), { filename: 'controles.js' });
  return window.c2fControles;
}

function carregarPlugins() {
  const code = ler(`${MOD}/admin-plugins/admin-plugins.js`);
  const modulo = { exports: {} };
  // eslint-disable-next-line no-new-func
  new Function('module', 'exports', '$', 'window', 'document', code)(modulo, modulo.exports, () => ({ ready: () => {}, length: 0 }), globalThis, document);
  return modulo.exports;
}

const tecla = (alvo, key) => alvo.dispatchEvent(new KeyboardEvent('keydown', { key, bubbles: true }));
const microtarefas = () => new Promise((r) => setTimeout(r, 0));

describe('Core-A — abas reais no motor (modo data-tab)', () => {
  beforeEach(() => { window.sessionStorage.clear(); window.history.replaceState(null, '', '/admin-plugins/adicionar/'); });
  afterEach(() => { document.body.innerHTML = ''; });

  it('admin-plugins: seta → troca pelo JS do módulo, hidden input e seletor compacto acompanham', async () => {
    const pagina = ler(`${MOD}/admin-plugins/resources/pt-br/pages/admin-plugins-adicionar/admin-plugins-adicionar.html`)
      .replace(/@\[\[([^\]]+)\]\]@/g, '$1');
    document.body.innerHTML = pagina;
    const fonte = document.querySelector('[data-admin-plugins-source]');
    expect(fonte).not.toBeNull();
    const { adminPluginsOrigemInicializar } = carregarPlugins();
    adminPluginsOrigemInicializar(fonte);
    const c = carregarControles();
    c.iniciar(document);
    const barra = document.querySelector('[data-c2f-abas]');
    const abas = Array.from(barra.querySelectorAll('[data-tab]'));
    expect(abas).toHaveLength(3);
    expect(c.de(barra).valor()).toBe('arquivo');
    expect(document.querySelector('.c2fc-abas-gatilho')).not.toBeNull(); // 3 abas → seletor compacto
    tecla(abas[0], 'ArrowRight');
    await microtarefas();
    expect(abas[1].getAttribute('aria-selected')).toBe('true');
    expect(document.querySelector('[data-plugin-source-panel="publico"]').hidden).toBe(false);
    expect(document.querySelector('[data-plugin-source-panel="arquivo"]').hidden).toBe(true);
    expect(document.getElementById('origem_selecionada').value).toBe('publico');
    expect(c.de(barra).valor()).toBe('publico');
  });

  it('admin-environment: a barra entra no modo data-tab sem trocar painel sozinha', () => {
    const pagina = ler(`${MOD}/admin-environment/resources/pt-br/pages/admin-environment/admin-environment.html`);
    const ini = pagina.indexOf('<div class="admin-environment-tabs');
    const fim = pagina.indexOf('</div>', ini) + 6;
    document.body.innerHTML = pagina.slice(ini, fim) + '<div class="admin-environment-panel" data-tab="site">S</div><div class="admin-environment-panel hidden" data-tab="usuario">U</div>';
    const c = carregarControles();
    c.iniciar(document);
    const barra = document.querySelector('.admin-environment-tabs');
    expect(barra.hasAttribute('data-c2f-abas')).toBe(true);
    const abas = Array.from(barra.querySelectorAll('.admin-environment-tab'));
    expect(abas.length).toBeGreaterThanOrEqual(3);
    expect(c.de(barra).valor()).toBe('site');
    expect(abas[0].getAttribute('tabindex')).toBe('0');
    expect(abas[1].getAttribute('tabindex')).toBe('-1');
    expect(document.querySelector('.c2fc-abas-gatilho')).not.toBeNull();
    // O motor só clica na aba; quem esconde/mostra o painel é o admin-environment.js (aqui ausente).
    abas[1].click();
    expect(document.querySelector('.admin-environment-panel[data-tab="usuario"]').classList.contains('hidden')).toBe(true);
  });
});
