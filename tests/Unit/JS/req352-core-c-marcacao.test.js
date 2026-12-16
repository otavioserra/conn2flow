import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import vm from 'node:vm';
import { afterEach, describe, expect, it } from 'vitest';

/**
 * REQ-352 / BATCH-362 — Fase 2, partição Core-C: marcação UI 3.0 (pt-br e en).
 *
 * - selects administrativos com `data-c2f-select` (lousa do dashboard, API tokens e 2FA do perfil); o
 *   select do fluxo PÚBLICO de 2FA (`perfil-usuario-2fa-campos`) fica como está (zona vermelha);
 * - barras de abas com `data-c2f-abas` (modo ponte `data-tab`; quem troca o painel continua sendo o JS
 *   do módulo): equipe, perfil-usuario, usuarios-perfis e cookie-consent;
 * - alertas improvisados → `.c2fc-alerta` / `.c2fc-nota`; título da equipe → `.c2fc-titulo-pagina`.
 */

const raiz = process.cwd();
const ler = (arquivo) => readFileSync(resolve(raiz, arquivo), 'utf8').replace(/\r\n/g, '\n');
const M = 'gestor/modulos';
const LANGS = ['pt-br', 'en'];
const microtarefas = () => new Promise((r) => setTimeout(r, 0));

function tag(fonte, regex) {
  const m = fonte.match(regex);
  expect(m, String(regex)).not.toBeNull();
  return m[0];
}

describe('Core-C — selects administrativos', () => {
  for (const lang of LANGS) {
    it(`${lang}: dashboard (lousa por modelo) com data-c2f-select, envolto para manter a linha flex`, () => {
      const f = ler(`${M}/dashboard/resources/${lang}/components/dashboard-cards-tailwind/dashboard-cards-tailwind.html`);
      expect(f).toMatch(/<div class="min-w-0 flex-1"><select id="dashboard-board-model" class="c2fc-campo-selecao w-full" data-c2f-select="1"/);
      expect(f).toMatch(/<\/select><\/div>\s*<button type="button" id="dashboard-board-from-model"/);
    });

    it(`${lang}: perfil-usuario (API tokens e 2FA do painel) com data-c2f-select; 2FA público intocado`, () => {
      const tokens = ler(`${M}/perfil-usuario/resources/${lang}/components/perfil-usuario-api-tokens/perfil-usuario-api-tokens.html`);
      const seg = ler(`${M}/perfil-usuario/resources/${lang}/components/perfil-usuario-seguranca/perfil-usuario-seguranca.html`);
      const publico = ler(`${M}/perfil-usuario/resources/${lang}/components/perfil-usuario-2fa-campos/perfil-usuario-2fa-campos.html`);
      expect(tag(tokens, /<select id="api-token-expiracao"[^>]*>/)).toBe('<select id="api-token-expiracao" class="c2fc-campo-selecao" data-c2f-select>');
      expect(tag(seg, /<select id="seg-2fa-metodo"[^>]*>/)).toBe('<select id="seg-2fa-metodo" class="c2fc-campo-selecao" data-c2f-select>');
      expect(tag(publico, /<select id="seg-2fa-metodo"[^>]*>/)).not.toContain('data-c2f-select');
      // As opções e os valores lidos pelo JS continuam os mesmos.
      ['30', '90', '180', '365', '0'].forEach((v) => expect(tokens).toContain(`<option value="${v}">`));
    });
  }
});

describe('Core-C — barras de abas com data-c2f-abas', () => {
  for (const lang of LANGS) {
    it(`${lang}: equipe sem rolagem lateral nem emerald, com data-tab espelhando data-equipe-aba`, () => {
      const f = ler(`${M}/equipe/resources/${lang}/pages/equipe/equipe.html`);
      expect(f).toContain('<div class="c2fc-abas-lista" role="tablist" aria-label="@[[team-tabs-label]]@" data-c2f-abas>');
      // A barra (não as tabelas, que rolam de propósito) não rola de lado nem usa emerald fora do token.
      const barraAbas = f.slice(f.indexOf('role="tablist"') - 60, f.indexOf('</div>', f.indexOf('role="tablist"')));
      expect(barraAbas).not.toContain('overflow-x-auto');
      expect(f).not.toMatch(/emerald/);
      expect(f).toContain('data-tab="membros" data-equipe-aba="membros"');
      expect(f).toContain('data-tab="perfis" data-equipe-aba="perfis"');
    });

    it(`${lang}: perfil-usuario com data-c2f-abas e data-tab em cada aba`, () => {
      const f = ler(`${M}/perfil-usuario/resources/${lang}/pages/perfil-usuario/perfil-usuario.html`);
      expect(f).toContain('aria-label="@[[profile-tabs-label]]@" data-c2f-abas>');
      const abas = [...f.matchAll(/data-perfil-aba="([a-z-]+)"/g)].map((m) => m[1]);
      // REQ-364: + aba Personalizações (dados, segurança, sessões, chaves de API, personalizações).
      expect(abas.length).toBe(5);
      abas.forEach((nome) => expect(f).toContain(`data-tab="${nome}" data-perfil-aba="${nome}"`));
    });

    it(`${lang}: usuarios-perfis (adicionar/editar) e cookie-consent (3 telas, 2 barras)`, () => {
      for (const p of ['adicionar', 'editar']) {
        expect(ler(`${M}/usuarios-perfis/resources/${lang}/pages/usuarios-perfis-${p}/usuarios-perfis-${p}.html`))
          .toContain('<div class="profile-tabs c2fc-abas-lista c2fc-anexa" role="tablist" data-c2f-abas>');
      }
      for (const p of ['adicionar', 'clonar', 'editar']) {
        const f = ler(`${M}/cookie-consent/resources/${lang}/pages/cookie-consent-${p}/cookie-consent-${p}.html`);
        expect(f).toContain('tabular menu menuOpcoesWidget" data-c2f-abas>');
        expect(f).toContain('<div class="c2fc-abas-lista c2fc-anexa top attached tabular menu menuConteudoWidget" data-c2f-abas>');
      }
    });
  }

  it('equipe.json declara team-tabs-label em pt-br e en', () => {
    const json = JSON.parse(ler(`${M}/equipe/equipe.json`));
    const valor = (lang) => json.resources[lang].variables.find((v) => v.id === 'team-tabs-label')?.value;
    expect(valor('pt-br')).toBe('Seções da equipe');
    expect(valor('en')).toBe('Team sections');
  });
});

describe('Core-C — alertas e tipografia', () => {
  for (const lang of LANGS) {
    it(`${lang}: avisos do painel em .c2fc-alerta/.c2fc-nota`, () => {
      const equipe = ler(`${M}/equipe/resources/${lang}/pages/equipe/equipe.html`);
      expect(equipe).toContain('<div class="c2fc-alerta c2fc-alerta-aviso" role="status"><i data-lucide="triangle-alert" class="c2fc-alerta-icone"></i><div class="c2fc-alerta-conteudo"><p class="c2fc-alerta-corpo">@[[team-quota-full]]@</p>');
      expect(equipe).toContain('<div class="c2fc-alerta c2fc-alerta-info" role="status"><i data-lucide="info" class="c2fc-alerta-icone"></i><div class="c2fc-alerta-conteudo"><p class="c2fc-alerta-corpo">@[[team-profile-first]]@</p>');
      expect(equipe).toContain('<h1 class="c2fc-titulo-pagina flex items-center gap-2">');
      expect(ler(`${M}/dashboard-pages/resources/${lang}/pages/dashboard-pages-editar/dashboard-pages-editar.html`)).toMatch(/^<div class="c2fc-nota mb-4">/);
      expect(ler(`${M}/usuarios/resources/${lang}/pages/usuarios-editar/usuarios-editar.html`)).toContain('<!-- usuario-pai < --><div class="c2fc-nota mb-6 space-y-1">');
      expect(ler(`${M}/perfil-usuario/resources/${lang}/pages/Area-restrita/Area-restrita.html`)).toContain('<div class="c2fc-nota">');
      expect(ler(`${M}/perfil-usuario/resources/${lang}/pages/perfil-usuario/perfil-usuario.html`)).toContain('<p class="c2fc-nota c2fc-nota-alerta mt-3" data-perfil-excluir-bloqueado>');
      expect(ler(`${M}/perfil-usuario/resources/${lang}/components/perfil-usuario-seguranca/perfil-usuario-seguranca.html`)).toContain('<p class="c2fc-nota c2fc-nota-alerta">');
    });
  }
});

// Motor real (controles.js) sobre a marcação real: o JS do módulo troca o painel; o controle acompanha.
describe('Core-C — motor UI 3.0 sobre a marcação real', () => {
  function carregarControles() {
    delete window.c2fControles;
    vm.runInThisContext(ler('gestor/assets/interface/controles.js'), { filename: 'controles.js' });
    return window.c2fControles;
  }
  function trecho(fonte, inicio, fim) {
    const i = fonte.indexOf(inicio);
    return fonte.slice(i, fonte.indexOf(fim, i) + fim.length);
  }
  afterEach(() => { document.body.innerHTML = ''; delete window.c2fControles; });

  it('equipe: barra vira tablist; clique do módulo (aria-selected/.active) é espelhado no tabindex', async () => {
    const f = ler(`${M}/equipe/resources/pt-br/pages/equipe/equipe.html`);
    document.body.innerHTML = trecho(f, '<div class="c2fc-abas-lista"', '</div>');
    const C = carregarControles();
    C.iniciar(document);
    const [membros, perfis] = document.querySelectorAll('[data-equipe-aba]');
    expect(membros.getAttribute('role')).toBe('tab');
    expect(membros.getAttribute('tabindex')).toBe('0');
    expect(perfis.getAttribute('tabindex')).toBe('-1');
    // O que equipe.js faz em ativarAba():
    membros.classList.remove('active'); membros.setAttribute('aria-selected', 'false');
    perfis.classList.add('active'); perfis.setAttribute('aria-selected', 'true');
    await microtarefas();
    expect(perfis.getAttribute('tabindex')).toBe('0');
    expect(membros.getAttribute('tabindex')).toBe('-1');
  });

  it('perfil-usuario: 4 abas ganham o seletor compacto, que clica na aba original', async () => {
    const f = ler(`${M}/perfil-usuario/resources/pt-br/pages/perfil-usuario/perfil-usuario.html`);
    document.body.innerHTML = trecho(f, '<nav ', '</nav>');
    const cliques = [];
    document.querySelectorAll('[data-perfil-aba]').forEach((b) => b.addEventListener('click', () => cliques.push(b.getAttribute('data-perfil-aba'))));
    const C = carregarControles();
    C.iniciar(document);
    expect(document.querySelector('.c2fc-abas-seletor')).not.toBeNull();
    document.querySelector('[data-c2f-abas-opcao="sessoes"]').click();
    expect(cliques).toEqual(['sessoes']);
  });

  it('dashboard: select de modelo montado; opções trocadas pelo dashboard.js redesenham o gatilho', async () => {
    const f = ler(`${M}/dashboard/resources/pt-br/components/dashboard-cards-tailwind/dashboard-cards-tailwind.html`);
    document.body.innerHTML = trecho(f, '<div class="min-w-0 flex-1"><select id="dashboard-board-model"', '</select></div>');
    const C = carregarControles();
    C.iniciar(document);
    const select = document.getElementById('dashboard-board-model');
    expect(select.parentElement.classList.contains('c2fc-select')).toBe(true);
    expect(select.parentElement.parentElement.className).toBe('min-w-0 flex-1');
    const opcao = document.createElement('option'); opcao.value = 'm1'; opcao.textContent = 'Modelo 1';
    select.appendChild(opcao);
    select.value = 'm1';
    await microtarefas();
    expect(select.parentElement.querySelector('.c2fc-select-gatilho').textContent).toContain('Modelo 1');
  });
});
