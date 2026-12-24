import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import vm from 'node:vm';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { installJQueryStub } from './helpers/jquery-stub.js';

/**
 * REQ-379 (BATCH-389) — confirmação de senha pedida pelo servidor nas ações sensíveis do perfil.
 *
 * O HTML é o de `resources/`: diálogo da página e painel de chaves.
 */
const raiz = 'gestor/modulos/perfil-usuario/';
const ler = (arquivo) => readFileSync(resolve(process.cwd(), raiz + arquivo), 'utf8');

function montar({ comDialogo = true } = {}) {
  const dialogo = ler('resources/pt-br/pages/perfil-usuario/perfil-usuario.html').match(/<dialog[^>]*data-perfil-reautenticar[\s\S]*?<\/dialog>/)[0];
  const chaves = ler('resources/pt-br/components/perfil-usuario-api-tokens/perfil-usuario-api-tokens.html')
    .match(/<!-- conteiner < -->([\s\S]*?)<!-- conteiner > -->/)[1]
    .replace('<!-- escopo -->', '<input type="checkbox" class="api-token-escopo" value="read" checked><input type="checkbox" class="api-token-escopo" value="write" checked>');
  document.body.innerHTML = `<form id="gestor"><div id="perfil-usuario-painel" data-perfil-aba-padrao="dados">
    <div id="seg-seguranca"><div id="seg-msg" class="hidden"></div>
      <input id="seg-2fa-senha" value="digitada"><input id="seg-2fa-codigo" value="123456">
      <button type="button" id="btn-2fa-desativar"></button></div>
    ${chaves}${comDialogo ? dialogo : ''}</div></form>`;
  document.getElementById('api-token-nome').value = 'CLI';
}

describe('Perfil — reautenticação (REQ-379)', () => {
  let pedidos;
  let respostas;
  const clicar = (seletor) => document.querySelector(seletor).dispatchEvent(new window.Event('click', { bubbles: true }));
  const aberto = () => document.querySelector('[data-perfil-reautenticar]').hasAttribute('open');
  const senha = () => document.querySelector('[data-perfil-reautenticar-senha]');
  const msg = (seletor) => document.querySelector(seletor);

  beforeEach(() => {
    window.localStorage.clear();
    window.gestor = { raiz: '/', perfilUsuario: { 'reauth-cancelled': 'Nada foi alterado.', 'api-tokens-valid-until': 'Válida até #data#.', 'api-tokens-valid-forever': 'Sem expiração.' } };
    pedidos = [];
    respostas = [];
    window.fetch = vi.fn((url, init) => {
      pedidos.push(new URLSearchParams(init.body));
      return Promise.resolve({ status: 200, json: () => Promise.resolve(respostas.shift()) });
    });
    installJQueryStub();
    vm.runInThisContext(ler('perfil-usuario.js'), { filename: 'perfil-usuario.js' });
  });

  const iniciar = (opcoes) => { montar(opcoes); window.perfilUsuarioPainel.iniciar(); };

  it('repete o mesmo pedido com a senha, mostra o erro na reabertura e só então exibe o segredo', async () => {
    iniciar();
    respostas = [{ status: 'error', code: 'REAUTH_REQUIRED', message: 'Confirme' }, { status: 'error', code: 'REAUTH_INVALID', message: 'Senha incorreta.' },
      { status: 'success', message: 'ok', token: 'c2f_pat_x', validade: 'Válida até 22/01/2027.' }];
    clicar('#btn-api-token-criar');
    await vi.waitFor(() => expect(aberto()).toBe(true));
    expect(document.activeElement).toBe(senha());
    clicar('[data-perfil-reautenticar-confirmar]');
    expect(pedidos.length).toBe(1);

    senha().value = 'errada';
    clicar('[data-perfil-reautenticar-confirmar]');
    await vi.waitFor(() => expect(msg('[data-perfil-reautenticar-mensagem]').textContent).toBe('Senha incorreta.'));
    expect(aberto()).toBe(true);
    expect(senha().value).toBe('');

    // Enter confirma sem enviar o formulário do Gestor, que envolve a página.
    senha().value = 'certa';
    const enter = new window.KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true });
    senha().dispatchEvent(enter);
    expect(enter.defaultPrevented).toBe(true);
    await vi.waitFor(() => expect(msg('#api-token-valor').textContent).toBe('c2f_pat_x'));
    expect(aberto()).toBe(false);
    expect(senha().value).toBe('');
    expect(pedidos.map((p) => p.get('reautenticacao_senha'))).toEqual([null, 'errada', 'certa']);
    expect(pedidos[2].getAll('escopos[]')).toEqual(['read', 'write']);
    expect(msg('#api-token-novo-validade').textContent).toContain('22/01/2027');
    expect(document.activeElement.id).toBe('btn-api-token-copiar');

    clicar('#btn-api-token-novo');
    expect(msg('#api-token-valor').textContent).toBe('');
  });

  it('cancelar não repete o pedido e devolve o foco', async () => {
    iniciar();
    respostas = [{ status: 'error', code: 'REAUTH_REQUIRED', message: 'Confirme' }];
    const botao = document.querySelector('#btn-api-token-criar');
    botao.focus();
    clicar('#btn-api-token-criar');
    await vi.waitFor(() => expect(aberto()).toBe(true));
    clicar('[data-perfil-reautenticar-cancelar]');
    await vi.waitFor(() => expect(msg('#api-tokens-msg').textContent).toBe('Nada foi alterado.'));
    expect(pedidos.length).toBe(1);
    expect(document.activeElement).toBe(botao);
  });

  it('recusa que a senha não resolve só mostra o motivo, sem laço', async () => {
    iniciar();
    respostas = [{ status: 'error', code: 'REAUTH_UNAVAILABLE', message: 'Sem <a href="/forgot-password/">senha</a>' }];
    clicar('#btn-2fa-desativar');
    await vi.waitFor(() => expect(msg('#seg-msg a').getAttribute('href')).toBe('/forgot-password/'));
    expect(pedidos[0].get('senha')).toBe('digitada');
    expect(aberto()).toBe(false);
  });

  it('a validade acompanha o prazo escolhido', () => {
    iniciar();
    expect(msg('#api-token-validade').textContent).toMatch(/^Válida até .*\d/);
    const prazo = document.getElementById('api-token-expiracao');
    prazo.value = '0';
    prazo.dispatchEvent(new window.Event('change'));
    expect(msg('#api-token-validade').textContent).toBe('Sem expiração.');
  });
});
