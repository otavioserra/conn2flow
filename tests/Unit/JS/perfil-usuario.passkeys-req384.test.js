import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import vm from 'node:vm';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { installJQueryStub } from './helpers/jquery-stub.js';

/**
 * REQ-384 (BATCH-394) — chaves de acesso: entrada sem senha e gestão no perfil.
 *
 * O HTML é o de `resources/`; o navegador e o servidor são simulados.
 */
const raiz = 'gestor/modulos/perfil-usuario/';
const ler = (arquivo) => readFileSync(resolve(process.cwd(), raiz + arquivo), 'utf8');
const bloco = (html, nome) => html.match(new RegExp(`<!-- ${nome} < -->([\\s\\S]*?)<!-- ${nome} > -->`))[1];
const textos = (html) => html.replace(/@\[\[([\w#-]+)\]\]@/g, '$1');
const bytes = (...v) => new Uint8Array(v).buffer;

const componente = ler('resources/pt-br/components/perfil-usuario-seguranca/perfil-usuario-seguranca.html');
const item = (uid, nome) => textos(bloco(componente, 'passkeys-item')).replaceAll('#uid#', uid).replaceAll('#nome#', nome);
const listaCom = (...itens) => textos(bloco(componente, 'passkeys-lista')).replace('<!-- passkeys-item -->', itens.join(''));

let pedidos;
let respostas;
const clicar = (seletor) => document.querySelector(seletor).dispatchEvent(new window.Event('click', { bubbles: true }));
const el = (seletor) => document.querySelector(seletor);

function navegador({ suporte = true, create, get } = {}) {
  window.PublicKeyCredential = suporte ? function () {} : undefined;
  Object.defineProperty(window.navigator, 'credentials', { configurable: true, value: suporte ? { create, get } : undefined });
}

function carregar() {
  vm.runInThisContext(ler('perfil-usuario.js'), { filename: 'perfil-usuario.js' });
}

beforeEach(() => {
  window.gestor = { raiz: '/', perfilUsuario: { 'reauth-cancelled': 'Nada foi alterado.' } };
  pedidos = [];
  respostas = [];
  window.fetch = vi.fn((url, init) => {
    pedidos.push({ url, corpo: new URLSearchParams(init.body), cabecalhos: init.headers });
    return Promise.resolve({ status: 200, json: () => Promise.resolve(respostas.shift()) });
  });
  delete window.c2fControles;
  installJQueryStub();
});

afterEach(() => {
  document.body.innerHTML = '';
  delete window.PublicKeyCredential;
});

describe('Entrada com chave de acesso', () => {
  function montar({ suporte = true, get, social = false } = {}) {
    const pagina = textos(bloco(ler('resources/pt-br/pages/acessar-sistema/acessar-sistema.html'), 'login-passkey'));
    document.body.innerHTML = `<form id="_gestor-form-logar" action="/signin/">
      <input type="hidden" name="_csrf_token" value="tk">${pagina}${social ? '<div class="login-social"></div>' : ''}
      <input id="c2f-usuario" name="usuario"><input type="checkbox" name="permanecer-logado" value="1"></form>`;
    navegador({ suporte, create: vi.fn(), get });
    carregar();
    window.perfilUsuarioPasskeys.iniciarEntrada();
  }

  it('sem WebAuthn o botão continua escondido e o formulário de senha fica como estava', () => {
    montar({ suporte: false });
    expect(el('[data-passkey-login]').hidden).toBe(true);
    expect(el('#c2f-usuario')).not.toBeNull();
  });

  it('converte as opções, devolve a credencial com "permanecer logado" e segue o redirecionamento', async () => {
    const get = vi.fn().mockResolvedValue({
      id: 'AQID', rawId: bytes(1, 2, 3), type: 'public-key', getClientExtensionResults: () => ({}),
      response: { clientDataJSON: bytes(251, 255), authenticatorData: bytes(4), signature: bytes(5), userHandle: bytes(6) }
    });
    montar({ get });
    expect(el('[data-passkey-login]').hidden).toBe(false);
    expect(el('[data-passkey-login-divisor]').hidden).toBe(false);
    el('input[name="permanecer-logado"]').checked = true;
    respostas = [{ status: 'success', opcoes: { challenge: '-_8', rpId: 'x.local', allowCredentials: [], userVerification: 'required' } },
      { status: 'success', redirect: '#dentro' }];
    clicar('[data-passkey-login-botao]');
    await vi.waitFor(() => expect(window.location.hash).toBe('#dentro'));

    const enviado = get.mock.calls[0][0].publicKey;
    expect([...enviado.challenge]).toEqual([251, 255]);
    expect(enviado.userVerification).toBe('required');
    expect(pedidos.map((p) => [p.url, p.corpo.get('ajaxOpcao'), p.cabecalhos['X-CSRF-Token']])).toEqual([
      ['/signin/', 'passkey-login-opcoes', 'tk'], ['/signin/', 'passkey-login-verificar', 'tk']]);
    expect(pedidos[1].corpo.get('permanecer-logado')).toBe('1');
    expect(JSON.parse(pedidos[1].corpo.get('credencial'))).toEqual({
      id: 'AQID', rawId: 'AQID', type: 'public-key', clientExtensionResults: {},
      response: { clientDataJSON: '-_8', authenticatorData: 'BA', signature: 'BQ', userHandle: 'Bg' }
    });
  });

  it('cancelamento é neutro e libera o botão; erro do servidor aparece como texto', async () => {
    const get = vi.fn().mockRejectedValue(Object.assign(new Error('x'), { name: 'NotAllowedError' }));
    montar({ get, social: true });
    expect(el('[data-passkey-login-divisor]').hidden).toBe(true);
    respostas = [{ status: 'success', opcoes: { challenge: 'AA' } }, { status: 'error', message: '<b>Falhou</b>' }];
    clicar('[data-passkey-login-botao]');
    await vi.waitFor(() => expect(el('[data-passkey-login-mensagem]').textContent).toBe('login-passkey-cancelled'));
    await vi.waitFor(() => expect(el('[data-passkey-login-botao]').disabled).toBe(false));

    clicar('[data-passkey-login-botao]');
    await vi.waitFor(() => expect(el('[data-passkey-login-mensagem]').textContent).toBe('<b>Falhou</b>'));
    expect(el('[data-passkey-login-mensagem] b')).toBeNull();
    expect(get).toHaveBeenCalledTimes(1);
  });
});

describe('Perfil — chaves de acesso', () => {
  function montar({ suporte = true, create } = {}) {
    const dialogo = ler('resources/pt-br/pages/perfil-usuario/perfil-usuario.html').match(/<dialog[^>]*data-perfil-reautenticar[\s\S]*?<\/dialog>/)[0];
    const secao = textos(bloco(componente, 'passkeys')).replace('#passkeys-lista#', listaCom(item('u1', 'Notebook')));
    document.body.innerHTML = `<form><div id="perfil-usuario-painel" data-perfil-aba-padrao="seguranca">
      <div id="seg-seguranca"><div id="seg-msg" class="hidden"></div>${secao}</div>${textos(dialogo)}</div></form>`;
    navegador({ suporte, create, get: vi.fn() });
    carregar();
    window.perfilUsuarioPainel.iniciar();
  }
  const msg = () => el('[data-passkeys-msg]');

  it('pede a senha quando o servidor exige, repete o mesmo pedido e cadastra com os métodos nativos', async () => {
    const create = vi.fn().mockResolvedValue({ toJSON: () => ({ id: 'nativa' }) });
    montar({ create });
    window.PublicKeyCredential.parseCreationOptionsFromJSON = vi.fn(() => ({ nativo: true }));
    respostas = [{ status: 'error', code: 'REAUTH_REQUIRED', message: 'Confirme' }, { status: 'success', opcoes: { challenge: 'AA' } },
      { status: 'success', message: 'Cadastrada', lista: listaCom(item('u1', 'Notebook'), item('u2', 'Celular')) }];
    el('#seg-passkeys-nome').value = ' Celular ';
    clicar('#btn-passkey-cadastrar');
    await vi.waitFor(() => expect(el('dialog').hasAttribute('open')).toBe(true));
    el('[data-perfil-reautenticar-senha]').value = 'certa';
    clicar('[data-perfil-reautenticar-confirmar]');
    await vi.waitFor(() => expect(msg().textContent).toBe('Cadastrada'));

    expect(pedidos.map((p) => [p.corpo.get('ajaxOpcao'), p.corpo.get('senha')])).toEqual([
      ['passkey-cadastro-opcoes', null], ['passkey-cadastro-opcoes', 'certa'], ['passkey-cadastro-salvar', null]]);
    expect(create).toHaveBeenCalledWith({ publicKey: { nativo: true } });
    expect(pedidos[2].corpo.get('nome')).toBe('Celular');
    expect(JSON.parse(pedidos[2].corpo.get('credencial'))).toEqual({ id: 'nativa' });
    expect(document.querySelectorAll('[data-passkey-revogar]')).toHaveLength(2);
    expect(el('#seg-passkeys-nome').value).toBe('');
  });

  it('cancelar no navegador não grava, avisa sem tom de erro e libera o botão; sem método nativo converte os bytes', async () => {
    const create = vi.fn().mockRejectedValue(Object.assign(new Error('x'), { name: 'NotAllowedError' }));
    montar({ create });
    respostas = [{ status: 'success', opcoes: { challenge: 'AQ', user: { id: 'Ag', name: 'a' }, excludeCredentials: [{ type: 'public-key', id: 'Aw' }] } }];
    clicar('#btn-passkey-cadastrar');
    await vi.waitFor(() => expect(msg().textContent).toBe('passkeys-cancelled'));
    expect(msg().classList.contains('text-red-700')).toBe(false);
    await vi.waitFor(() => expect(el('#btn-passkey-cadastrar').disabled).toBe(false));
    expect(pedidos).toHaveLength(1);
    const opcoes = create.mock.calls[0][0].publicKey;
    expect([...opcoes.challenge, ...opcoes.user.id, ...opcoes.excludeCredentials[0].id]).toEqual([1, 2, 3]);
  });

  it('revoga só depois de confirmar, com o id do item, e mostra a recusa do servidor como texto', async () => {
    montar();
    const confirmar = vi.fn().mockResolvedValueOnce(false).mockResolvedValue(true);
    window.c2fControles = { dialogo: { confirmar } };
    clicar('[data-passkey-revogar]');
    await vi.waitFor(() => expect(el('[data-passkey-revogar]').disabled).toBe(false));
    expect(pedidos).toHaveLength(0);

    respostas = [{ status: 'error', code: 'PASSKEY_ULTIMO_METODO', message: '<img src=x>' }];
    clicar('[data-passkey-revogar]');
    await vi.waitFor(() => expect(msg().textContent).toBe('<img src=x>'));
    expect(msg().querySelector('img')).toBeNull();
    expect([pedidos[0].corpo.get('ajaxOpcao'), pedidos[0].corpo.get('id')]).toEqual(['passkey-revogar', 'u1']);
    expect(el('[data-passkey-revogar]')).not.toBeNull();
  });

  it('em navegador incompatível esconde o cadastro e mantém a lista e a revogação', async () => {
    montar({ suporte: false });
    expect(el('[data-passkeys-cadastro]').hidden).toBe(true);
    expect(el('[data-passkeys-incompativel]').hidden).toBe(false);
    window.c2fControles = { dialogo: { confirmar: () => Promise.resolve(true) } };
    respostas = [{ status: 'success', message: 'Revogada', lista: '<p>vazio</p>' }];
    clicar('[data-passkey-revogar]');
    await vi.waitFor(() => expect(el('[data-passkeys-lista]').textContent).toBe('vazio'));
    // O botão revogado saiu da página: o foco fica na seção.
    await vi.waitFor(() => expect(document.activeElement).toBe(el('#seg-passkeys')));
  });
});
