import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import vm from 'node:vm';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { installJQueryStub } from './helpers/jquery-stub.js';

/**
 * REQ-356 / BATCH-366 (BL-074 fatia 1) — escopos granulares na criação de chave de API.
 *
 * Espelha o HTML de `perfil_usuario_editar_api_tokens()`: cada escopo traz `data-implica` (o que ele
 * inclui), e os atalhos `data-api-token-preset` marcam um conjunto recomendado. O servidor normaliza de
 * novo; aqui se cobre o que o usuário vê e o que vai no corpo do POST.
 */
function carregarPainel() {
  installJQueryStub();
  const code = readFileSync(resolve(process.cwd(), 'gestor/modulos/perfil-usuario/perfil-usuario.js'), 'utf8');
  vm.runInThisContext(code, { filename: 'perfil-usuario.js' });
  return window.perfilUsuarioPainel;
}

const ESCOPOS = [
  ['read', ''], ['write', 'read'], ['mcp:read', ''], ['mcp:write', 'mcp:read'], ['mcp:delete', 'mcp:write'], ['deploy', ''],
];

function montarPainel() {
  const campos = ESCOPOS.map(([valor, implica]) => `
    <label><input type="checkbox" class="api-token-escopo" value="${valor}" data-implica="${implica}" ${valor === 'read' ? 'checked' : ''}></label>`).join('');
  document.body.innerHTML = `
    <div id="perfil-usuario-painel" data-perfil-aba-padrao="api-tokens">
      <nav role="tablist"><button type="button" data-perfil-aba="api-tokens"></button></nav>
      <section data-perfil-painel="api-tokens">
        <div id="seg-api-tokens">
          <div id="api-tokens-msg" class="hidden"></div>
          <button type="button" id="btn-api-token-novo"></button>
          <div id="api-token-form" class="hidden">
            <input type="text" id="api-token-nome" value="">
            <select id="api-token-expiracao" data-c2f-select><option value="90" selected>90</option></select>
            <button type="button" data-api-token-preset="mcp:read mcp:write" id="preset-ia"></button>
            <button type="button" data-api-token-preset="read" id="preset-leitura"></button>
            ${campos}
            <button type="button" id="btn-api-token-criar"></button>
            <button type="button" id="btn-api-token-cancelar"></button>
          </div>
          <div id="api-token-novo" class="hidden"><code id="api-token-valor"></code><button type="button" id="btn-api-token-copiar"></button></div>
          <table id="api-tokens-lista"><tbody>
            <tr data-token-id="7">
              <td><div><span class="bg-sky-50">Leitura</span></div></td>
              <td><span data-token-situacao class="bg-emerald-50 text-emerald-700">Ativa</span></td>
              <td><button type="button" class="btn-api-token-revogar" data-id="7"></button></td>
            </tr>
          </tbody></table>
        </div>
      </section>
    </div>`;
}

const marcados = () => [...document.querySelectorAll('.api-token-escopo:checked')].map((c) => c.value);
const campo = (valor) => document.querySelector(`.api-token-escopo[value="${valor}"]`);
const clicar = (id) => document.getElementById(id).dispatchEvent(new window.Event('click', { bubbles: true }));
function alternar(valor) {
  const c = campo(valor);
  c.checked = !c.checked;
  c.dispatchEvent(new window.Event('change', { bubbles: true }));
}

describe('Perfil — escopos granulares da chave de API (REQ-356)', () => {
  let T;
  let requisicoes;

  beforeEach(() => {
    document.body.innerHTML = '';
    window.localStorage.clear();
    requisicoes = [];
    window.fetch = vi.fn((url, init) => {
      requisicoes.push({ url, body: init && init.body });
      return Promise.resolve({ status: 200, json: () => Promise.resolve({ status: 'success', message: 'ok', token: 'c2f_pat_x' }) });
    });
    window.gestor = { perfilUsuario: { 'api-tokens-scopes-required': 'Selecione ao menos um escopo para a chave.' } };
    window.c2fControles = { dialogo: { confirmar: vi.fn(() => Promise.resolve(true)) } };
    T = carregarPainel();
    montarPainel();
    T.iniciar();
  });

  it('marcar escrita marca a leitura que ela inclui; exclusão por IA traz escrita e leitura por IA', () => {
    alternar('write');
    expect(marcados()).toEqual(['read', 'write']);
    alternar('mcp:delete');
    expect(marcados()).toEqual(['read', 'write', 'mcp:read', 'mcp:write', 'mcp:delete']);
  });

  it('desmarcar um escopo desmarca os que dependem dele', () => {
    alternar('mcp:delete');
    alternar('mcp:read');
    expect(marcados()).toEqual(['read']);
    alternar('write');
    alternar('read');
    expect(marcados()).toEqual([]);
  });

  it('atalho "Token para assistente de IA" marca só leitura e escrita por IA (sem exclusão, sem REST, sem deploy)', () => {
    alternar('deploy');
    clicar('preset-ia');
    expect(marcados()).toEqual(['mcp:read', 'mcp:write']);
    clicar('preset-leitura');
    expect(marcados()).toEqual(['read']);
  });

  it('sem nenhum escopo não chama o servidor e avisa pelo dicionário do módulo', () => {
    alternar('read');
    document.getElementById('api-token-nome').value = 'Claude';
    clicar('btn-api-token-criar');
    expect(requisicoes).toHaveLength(0);
    const msg = document.getElementById('api-tokens-msg');
    expect(msg.classList.contains('hidden')).toBe(false);
    expect(msg.textContent).toBe('Selecione ao menos um escopo para a chave.');
  });

  it('envia os escopos MCP no corpo do POST (o segredo nunca vai na URL)', () => {
    clicar('preset-ia');
    document.getElementById('api-token-nome').value = 'Claude';
    clicar('btn-api-token-criar');
    expect(requisicoes).toHaveLength(1);
    expect(requisicoes[0].url).not.toContain('c2f_pat_');
    expect(requisicoes[0].body).toContain('escopos%5B%5D=mcp%3Aread');
    expect(requisicoes[0].body).toContain('escopos%5B%5D=mcp%3Awrite');
    expect(requisicoes[0].body).not.toContain('escopos%5B%5D=read');
  });

  it('revogar atualiza a etiqueta de situação, não a etiqueta de escopo', async () => {
    document.querySelector('.btn-api-token-revogar').dispatchEvent(new window.Event('click', { bubbles: true }));
    const situacao = document.querySelector('[data-token-situacao]');
    await vi.waitFor(() => expect(situacao.classList.contains('bg-slate-100')).toBe(true));
    expect(document.querySelector('.bg-sky-50').textContent).toBe('Leitura');
  });
});
