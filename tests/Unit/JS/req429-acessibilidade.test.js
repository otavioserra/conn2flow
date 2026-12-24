import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import vm from 'node:vm';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { installJQueryStub } from './helpers/jquery-stub.js';
import { CATALOGO, FICTICIO, papeis } from '../../E2E/apoio/temas.js';

/** REQ-429 (BL-107): escala de texto e contraste elevado na aba Personalizações e no controles.css. Cores e rolagem reais: tests/E2E/req429-acessibilidade.spec.js. */
const ler = (rel) => readFileSync(resolve(process.cwd(), rel), 'utf8').replace(/\r\n/g, '\n');
const executar = (rel) => vm.runInThisContext(ler(rel), { filename: rel });
const css = ler('gestor/assets/interface/controles.css');
const bloco = css.slice(css.indexOf('/* ---------- REQ-429'), css.indexOf('/* fim REQ-429 */')).replace(/\/\*[\s\S]*?\*\//g, '');
const esperar = () => new Promise((r) => setTimeout(r, 0));
const raiz = () => document.documentElement;

describe.each(['pt-br', 'en'])('REQ-429: controles da aba Personalizações (%s)', (lang) => {
  let respostas, pedidos;
  const html = ler(`gestor/modulos/perfil-usuario/resources/${lang}/pages/perfil-usuario/perfil-usuario.html`);
  const escolher = async (controle, valor) => {
    if (controle.type === 'checkbox') controle.checked = valor; else controle.value = valor;
    controle.dispatchEvent(new window.Event('change', { bubbles: true }));
    await esperar(); await esperar();
  };

  beforeEach(() => {
    document.body.innerHTML = '';
    respostas = []; pedidos = [];
    window.fetch = vi.fn((url, init) => {
      pedidos.push(new URLSearchParams(init.body));
      return Promise.resolve({ status: 200, json: () => Promise.resolve(respostas.shift()) });
    });
    executar('gestor/assets/global/admin-topbar.js');
    installJQueryStub();
    executar('gestor/modulos/perfil-usuario/perfil-usuario.js');
    document.body.innerHTML = html.replace('#sel-ui_escala_texto-100#', 'selected').replace(/#[a-z0-9_-]+#/g, '');
    raiz().setAttribute('data-c2f-appearance', 'dark');
    window.perfilUsuarioPainel.iniciar();
  });
  afterEach(() => { for (const a of ['data-c2f-escala-texto', 'data-c2f-contraste', 'data-c2f-appearance', 'data-c2f-reduced-motion']) raiz().removeAttribute(a); });

  it('escala: grava, aplica na hora, volta ao padrão sem deixar atributo e não toca no tema', async () => {
    const escala = document.getElementById('perfil-pref-ui_escala_texto');
    expect([...escala.options].map((o) => o.value)).toEqual(['100', '112', '125']);
    respostas.push({ status: 'success', chave: 'ui_escala_texto', valor: '125' });
    await escolher(escala, '125');
    expect([pedidos[0].get('chave'), pedidos[0].get('valor')]).toEqual(['ui_escala_texto', '125']);
    expect(raiz().getAttribute('data-c2f-escala-texto')).toBe('125');
    respostas.push({ status: 'success', chave: 'ui_escala_texto', valor: '100' });
    await escolher(escala, '100');
    expect(raiz().hasAttribute('data-c2f-escala-texto')).toBe(false);
    expect(raiz().getAttribute('data-c2f-appearance')).toBe('dark');
  });

  it('contraste: liga e desliga o atributo', async () => {
    const chave = document.getElementById('perfil-pref-ui_contraste_elevado');
    respostas.push({ status: 'success', chave: 'ui_contraste_elevado', valor: '1' }, { status: 'success', chave: 'ui_contraste_elevado', valor: '0' });
    await escolher(chave, true);
    expect(raiz().getAttribute('data-c2f-contraste')).toBe('alto');
    await escolher(chave, false);
    expect(raiz().hasAttribute('data-c2f-contraste')).toBe(false);
  });

  it('gravação recusada: o controle volta e a página não muda', async () => {
    const escala = document.getElementById('perfil-pref-ui_escala_texto'), chave = document.getElementById('perfil-pref-ui_contraste_elevado');
    respostas.push({ status: 'error', message: 'x' }, { status: 'error', message: 'x' });
    await escolher(escala, '112');
    await escolher(chave, true);
    expect([escala.value, chave.checked, escala.disabled, chave.disabled]).toEqual(['100', false, false, false]);
    expect([raiz().hasAttribute('data-c2f-escala-texto'), raiz().hasAttribute('data-c2f-contraste')]).toEqual([false, false]);
    expect(document.getElementById('perfil-preferencias-msg').classList.contains('hidden')).toBe(false);
  });

  it('os dois têm nome acessível e texto em variável que existe no idioma', () => {
    const variaveis = new Map(JSON.parse(ler('gestor/modulos/perfil-usuario/perfil-usuario.json')).resources[lang].variables.map((v) => [v.id, v.value]));
    const trecho = html.slice(html.indexOf('<!-- REQ-429'), html.indexOf('for="perfil-pref-idioma"'));
    const usadas = [...trecho.matchAll(/@\[\[((?:prefs-text|prefs-contrast|sw-contraste)[\w-]*)\]\]@/g)].map((m) => m[1]);
    expect(new Set(usadas).size).toBe(8);
    for (const id of usadas) expect(variaveis.get(id), id).toBeTruthy();
    for (const chave of ['ui_escala_texto', 'ui_contraste_elevado']) expect(trecho).toContain(`<label class="${chave === 'ui_escala_texto' ? 'text-sm' : 'cursor-pointer text-sm'} font-semibold text-[var(--c2fc-pg-tx-forte,var(--color-slate-900))]" for="perfil-pref-${chave}">`);
  });
});

describe('REQ-429: controles.css', () => {
  it('nada vale sem os atributos e não há cor literal no bloco', () => {
    const seletores = [...bloco.matchAll(/([^{}]+)\{/g)].map((m) => m[1].trim()).filter((s) => !s.startsWith('@'));
    expect(seletores.length).toBeGreaterThan(12);
    for (const s of seletores) for (const parte of s.split('\n')) expect(parte.trim(), parte).toMatch(/^(:root)?\[data-c2f-(escala-texto|contraste)/);
    expect(bloco.replaceAll('color-mix(in srgb, red, blue)', '')).not.toMatch(/#[0-9a-f]{3,8}\b|rgba?\(|oklch|\b(white|black)\b/i);
    expect(bloco).not.toContain('!important');
  });

  it('a cor de ação pública não é redefinida; os tons internos só mudam sem tema', () => {
    const donos = [...bloco.matchAll(/([^{}]+)\{([^{}]*)\}/g)].flatMap(([, s, corpo]) => [...corpo.matchAll(/(--c2fc-(?:pg-)?acao[\w-]*)\s*:/g)].map((m) => [m[1], s.includes('[data-c2f-appearance="original"]')]));
    expect(donos).toEqual([['--c2fc-acao-anel', false], ['--c2fc-pg-acao', true], ['--c2fc-acao-painel', true]]);
  });

  it('tamanho de letra em px dos controles acompanha a escala', () => {
    const fora = css.replace(/\/\*[\s\S]*?\*\//g, '').split('\n').filter((l) => /font(-size)?: [^;]*\b\d+px/.test(l) && !l.includes('var(--c2fc-escala, 1)'));
    // Só o "i" dentro do círculo de 16 px do histórico, que é ícone.
    expect(fora.map((l) => l.slice(0, l.indexOf('{')).trim())).toEqual(['[data-c2f-historico] .list > .item > i.icon']);
    for (const t of ['xs', 'sm', 'base', 'md', 'lg', 'xl', '2xl']) {
      const px = css.match(new RegExp(`\\n    --c2fc-texto-${t}: (\\d+px);`))[1];
      expect(bloco).toContain(`--c2fc-texto-${t}: calc(${px} * var(--c2fc-escala, 1));`);
    }
  });

  // As misturas do bloco, calculadas com os papéis de cada tema: a cor que o navegador mostra é medida no Playwright.
  const rgb = (h) => { const x = h.replace('#', ''); return (x.length === 3 ? [...x].map((c) => c + c) : x.match(/../g)).map((c) => parseInt(c, 16)); };
  const luz = (c) => { const [r, g, b] = c.map((v) => { const s = v / 255; return s <= 0.04045 ? s / 12.92 : ((s + 0.055) / 1.055) ** 2.4; }); return 0.2126 * r + 0.7152 * g + 0.0722 * b; };
  const contraste = (a, b) => { const [x, y] = [luz(a), luz(b)].sort((p, q) => q - p); return (x + 0.05) / (y + 0.05); };
  const padrao = Object.fromEntries([...css.match(/\n:root \{([\s\S]*?)\n\}/)[1].matchAll(/--c2fc-([\w-]+): (#[0-9a-f]+);/g)].map((m) => [m[1], m[2]]));

  it.each([...CATALOGO.map((t) => t.id), FICTICIO])('piso de contraste e ganho sobre o tema: %s', (tema) => {
    const p = { ...padrao, ...(tema === 'original' ? {} : papeis(tema)) };
    const [forte, fundo] = [rgb(p['tx-forte']), rgb(p.superficie)];
    const mistura = (papel) => { const n = Number(bloco.match(new RegExp(`--c2fc-${papel}: color-mix\\(in srgb, var\\(--c2fc-tx-forte\\) (\\d+)%`))[1]) / 100; return forte.map((v, i) => v * n + fundo[i] * (1 - n)); };
    for (const [papel, piso] of [['tx-2', 7], ['tx-3', 7], ['tx-4', 5], ['borda-base', 3], ['borda-forte', 3], ['campo-borda', 4.5]]) {
      const novo = contraste(mistura(papel), fundo);
      expect(novo, `${papel} ${novo.toFixed(2)}`).toBeGreaterThanOrEqual(piso);
      if (/^#/.test(p[papel] ?? '')) expect(novo, `${papel} não perde para o tema`).toBeGreaterThanOrEqual(contraste(rgb(p[papel]), fundo));
    }
  });

  // Menu lateral: cada papel contra o fundo em que aparece. Os tons do Original vêm da paleta slate.
  const SLATE = { 100: '#f1f5f9', 300: '#cbd5e1', 700: '#334155', 800: '#1e293b', 900: '#0f172a' };
  const lateralPadrao = Object.fromEntries([...css.match(/\n:root \{([\s\S]*?)\n\}/)[1].matchAll(/--c2fc-(lateral[\w-]*): ([^;]+);/g)].map((m) => [m[1], m[2].startsWith('#') ? m[2] : m[2].includes('--color-white') ? '#ffffff' : SLATE[m[2].match(/slate-(\d+)/)[1]]]));
  it.each([...CATALOGO.map((t) => t.id), FICTICIO])('menu lateral: piso e nenhuma perda contra o próprio fundo: %s', (tema) => {
    const p = { ...lateralPadrao, ...(tema === 'original' ? {} : papeis(tema)) };
    const cor = (papel) => {
      const regras = [...bloco.matchAll(new RegExp(`--c2fc-${papel}: ([^;]+);`, 'g'))].map((m) => m[1]);
      if (!regras.length) return rgb(p[papel]);
      const m = regras.at(-1).match(/^(?:color-mix\(in srgb, )?var\(--c2fc-([\w-]+)\)(?: (\d+)%, var\(--c2fc-lateral\)\))?$/);
      const n = m[2] ? Number(m[2]) / 100 : 1, [a, b] = [cor(m[1]), rgb(p.lateral)];
      return a.map((v, i) => v * n + b[i] * (1 - n));
    };
    for (const [papel, fundo, piso] of [
      ['lateral-texto', 'lateral', 7], ['lateral-texto', 'lateral-hover', 7], ['lateral-titulo', 'lateral', 7], ['lateral-texto-2', 'lateral-controle', 7],
      ['lateral-texto-forte', 'lateral-controle-hover', 4.5], ['lateral-ativo-texto', 'lateral-ativo', 4.5], ['lateral-versao-texto', 'lateral-versao', 4.5],
      ['lateral-borda', 'lateral', 3], ['lateral-alca', 'lateral', 3], ['lateral-rolagem', 'lateral', 3],
    ]) {
      const novo = contraste(cor(papel), cor(fundo));
      expect(novo, `${papel} sobre ${fundo} ${novo.toFixed(2)}`).toBeGreaterThanOrEqual(piso);
      expect(novo, `${papel} não perde para o tema`).toBeGreaterThanOrEqual(contraste(rgb(p[papel]), rgb(p[fundo])));
    }
  });
});
