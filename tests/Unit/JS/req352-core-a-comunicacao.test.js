import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import vm from 'node:vm';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

/**
 * REQ-352 / BATCH-362 — Fase 2, partição Core-A: admin-comunicacao na UI 3.0.
 *
 * - selects com `data-c2f-select`, barra de abas com `data-c2f-abas` (modo `data-tab`), alerta `.c2fc-alerta`
 *   e modal como `<dialog>` (pt-br e en);
 * - cancelar/reenviar usam `c2fControles.dialogo.confirmar` (assíncrono): confirmar → chama o servidor;
 *   negar → não chama; sem os controles → não chama (nada de `window.confirm`).
 */

const raiz = process.cwd();
const ler = (arquivo) => readFileSync(resolve(raiz, arquivo), 'utf8').replace(/\r\n/g, '\n');
const JS = 'gestor/modulos/admin-comunicacao/admin-comunicacao.js';
const html = (lang) => ler(`gestor/modulos/admin-comunicacao/resources/${lang}/pages/admin-comunicacao/admin-comunicacao.html`);

function semComentarios(fonte) {
  return fonte.replace(/\/\*[\s\S]*?\*\//g, '').replace(/(^|[^:\\])\/\/.*$/gm, '$1');
}

describe('admin-comunicacao — marcação UI 3.0 (pt-br e en)', () => {
  for (const lang of ['pt-br', 'en']) {
    it(`${lang}: selects, abas, alerta e <dialog>`, () => {
      const fonte = html(lang);
      for (const id of ['com-filtro-status', 'com-filtro-canal', 'com-cfg-modo']) {
        expect(fonte).toMatch(new RegExp(`<select id="${id}"[^>]*data-c2f-select="1"`));
      }
      expect(fonte.match(/<select\b/g)).toHaveLength(3);
      expect(fonte).toMatch(/role="tablist" data-c2f-abas>/);
      expect(fonte).toContain('data-aba="fila" data-tab="fila"');
      expect(fonte).toContain('data-aba="config" data-tab="config"');
      expect(fonte).toMatch(/id="com-tabela-aviso" class="c2fc-alerta c2fc-alerta-erro mb-4 #tabela_aviso_classe#"/);
      expect(fonte).toMatch(/id="com-mensagem" class="c2fc-alerta mb-4 hidden"/);
      expect(fonte).toMatch(/<dialog id="com-modal"[^>]*aria-labelledby="com-modal-titulo"/);
      expect(fonte).not.toMatch(/id="com-modal"[^>]*fixed inset-0/);
      expect((fonte.match(/<dialog\b/g) || []).length).toBe((fonte.match(/<\/dialog>/g) || []).length);
      expect((fonte.match(/<div\b/g) || []).length).toBe((fonte.match(/<\/div>/g) || []).length);
    });
  }

  it('o JS não usa alert/confirm/prompt nativos', () => {
    expect(semComentarios(ler(JS))).not.toMatch(/(^|[^.\w$])(window\.)?(alert|confirm|prompt)\s*\(/);
  });
});

function montarPainel() {
  const fonte = html('pt-br')
    .replace(/@\[\[([^\]]+)\]\]@/g, '$1')
    .replace('#config_json#', '{}')
    .replace('#canais_json#', '[]')
    .replace('#tabela_disponivel#', '1')
    .replace(/#[a-z_]+#/g, '');
  document.body.innerHTML = fonte;
}

const ITEM = { id: 7, status: 'pendente', canal: 'email', destinatario: 'a@b.c', assunto: 'Oi', tentativas: 0, max_tentativas: 5, data_criacao: '2026-12-13 10:00:00' };

function resposta(json) {
  return Promise.resolve({ status: 200, ok: true, json: () => Promise.resolve(json) });
}

describe('admin-comunicacao.js — confirmação pelo diálogo da UI 3.0', () => {
  let opcoes;
  beforeEach(() => {
    montarPainel();
    opcoes = [];
    window.fetch = vi.fn((url, init) => {
      const p = new URLSearchParams(init.body);
      opcoes.push(p.get('ajaxOpcao'));
      if (p.get('ajaxOpcao') === 'mensagens') return resposta({ status: 'Ok', data: { itens: [ITEM], pagina: 1, paginas: 1, total: 1 } });
      return resposta({ status: 'Ok', message: 'feito', data: {} });
    });
  });
  afterEach(() => { delete window.c2fControles; });

  async function iniciar() {
    vm.runInThisContext(readFileSync(resolve(raiz, JS), 'utf8'), { filename: 'admin-comunicacao.js' });
    await vi.waitFor(() => expect(document.querySelector('button[data-acao="cancelar"]')).not.toBeNull());
  }

  it('confirmar → chama cancelar no servidor', async () => {
    const confirmar = vi.fn(() => Promise.resolve(true));
    window.c2fControles = { dialogo: { confirmar } };
    const nativo = vi.spyOn(window, 'confirm').mockImplementation(() => true);
    await iniciar();
    document.querySelector('button[data-acao="cancelar"]').click();
    await vi.waitFor(() => expect(opcoes).toContain('cancelar'));
    expect(confirmar).toHaveBeenCalledWith('msg-confirm-cancel', { perigo: true });
    expect(nativo).not.toHaveBeenCalled();
  });

  it('negar → não chama o servidor', async () => {
    const confirmar = vi.fn(() => Promise.resolve(false));
    window.c2fControles = { dialogo: { confirmar } };
    await iniciar();
    document.querySelector('button[data-acao="cancelar"]').click();
    await vi.waitFor(() => expect(confirmar).toHaveBeenCalled());
    await new Promise((r) => setTimeout(r, 10));
    expect(opcoes).not.toContain('cancelar');
  });

  it('sem os controles → não executa nem cai no confirm nativo', async () => {
    const nativo = vi.spyOn(window, 'confirm').mockImplementation(() => true);
    await iniciar();
    document.querySelector('button[data-acao="cancelar"]').click();
    await new Promise((r) => setTimeout(r, 10));
    expect(opcoes).not.toContain('cancelar');
    expect(nativo).not.toHaveBeenCalled();
  });

  it('ver abre o <dialog> e fechar limpa o preview', async () => {
    window.fetch = vi.fn((url, init) => {
      const p = new URLSearchParams(init.body);
      if (p.get('ajaxOpcao') === 'detalhe') return resposta({ status: 'Ok', data: { ...ITEM, html: '<p>x</p>', anexos: [] } });
      return resposta({ status: 'Ok', data: { itens: [ITEM], pagina: 1, paginas: 1, total: 1 } });
    });
    await iniciar();
    document.querySelector('button[data-acao="ver"]').click();
    const modal = document.getElementById('com-modal');
    await vi.waitFor(() => expect(modal.open || modal.hasAttribute('open')).toBe(true));
    expect(document.getElementById('com-det-preview').getAttribute('srcdoc')).toBe('<p>x</p>');
    document.getElementById('com-modal-fechar').click();
    expect(modal.open || modal.hasAttribute('open')).toBe(false);
    expect(document.getElementById('com-det-preview').getAttribute('srcdoc') || '').toBe('');
  });
});

describe('admin-comunicacao.js — REQ-361 A2: trocarAba preserva as classes do controle de abas', () => {
  afterEach(() => { delete window.c2fControles; });

  it('após a troca, c2fc-aba e as classes do indicador continuam nos botões; só as de cor/borda mudam', async () => {
    montarPainel();
    window.fetch = vi.fn(() => resposta({ status: 'Ok', data: { itens: [], pagina: 1, paginas: 1, total: 0 } }));
    // simula o que o controle de abas (modo ponte) já pôs nos botões antes do JS do módulo trocar de aba
    document.querySelectorAll('[data-aba]').forEach((b) => b.classList.add('c2fc-aba', 'c2fc-aba-indicador-teste'));
    vm.runInThisContext(readFileSync(resolve(raiz, JS), 'utf8'), { filename: 'admin-comunicacao.js' });
    const config = document.querySelector('[data-aba="config"]');
    const fila = document.querySelector('[data-aba="fila"]');
    config.click();
    for (const botao of [config, fila]) {
      expect(botao.classList.contains('c2fc-aba')).toBe(true);
      expect(botao.classList.contains('c2fc-aba-indicador-teste')).toBe(true);
    }
    expect(config.getAttribute('aria-selected')).toBe('true');
    expect(config.classList.contains('border-sky-700')).toBe(true);
    expect(config.classList.contains('border-transparent')).toBe(false);
    expect(fila.getAttribute('aria-selected')).toBe('false');
    expect(fila.classList.contains('border-transparent')).toBe(true);
    expect(fila.classList.contains('border-sky-700')).toBe(false);
  });
});
