import { readFileSync } from 'node:fs';
import { beforeEach, describe, expect, it, vi } from 'vitest';

// REQ-407 / BATCH-417: o Salvar do Ambiente manda só o que mudou, com a versão de cada seção.
const jquery = readFileSync('gestor/assets/vendor/jquery/3.7.1/jquery.min.js', 'utf8');
const $ = new Function('module', 'exports', jquery + '\nreturn module.exports;')({ exports: {} }, {});
const script = readFileSync('gestor/modulos/admin-environment/admin-environment.js', 'utf8');
const el = (id) => document.getElementById(id);
const assentar = () => new Promise((resolve) => setTimeout(resolve, 0));
let ajax;
let confirmar;

async function iniciar(antesDoScript = () => {}) {
  document.body.innerHTML = `
    <div id="status-message"></div><div id="admin-environment-textos"></div>
    <input id="site_name" value="Antes"><input type="checkbox" id="email_active"><input type="checkbox" id="auth_2fa_admin_required">
    <input id="email_host" value="smtp.a">
    <select id="html_sanitize"><option value="__atual__" selected>outro</option><option value="auto">A</option><option value="off">D</option></select>
    <select id="captcha_provider" data-current="__atual__"><option value="__atual__" selected>x</option><option value="none">n</option></select>
    <input type="checkbox" id="mail_redirect_active" checked><input id="mail_redirect_to" value="qa@exemplo.com">
    <button type="button" id="btn-salvar">Salvar</button>
    <span id="admin-environment-versoes" hidden data-versoes='{"site":"s1","email":"e1","usuario":"u1"}'></span>`;
  // happy-dom não aplica o \`selected\` de um select montado por innerHTML.
  el('html_sanitize').value = '__atual__';
  antesDoScript();
  confirmar = vi.fn();
  window.c2fControles = { dialogo: { confirmar } };
  ajax = vi.spyOn($, 'ajax').mockImplementation(() => {});
  new Function('$', 'gestor', script)($, { moduloId: 'admin-environment', raiz: '/' });
  await new Promise((resolve) => $(resolve));
}
const salvar = async () => {
  $('#btn-salvar').trigger('click');
  await assentar();
  return ajax.mock.calls.at(-1)[0];
};

beforeEach(() => vi.restoreAllMocks());

describe('Salvar por seção', () => {
  it('sem mudança não declara nada e a opção desconhecida não vira a primeira da lista', async () => {
    await iniciar();
    const { data } = await salvar();
    expect(data).toEqual({ ajax: 'sim', ajaxOpcao: 'salvar', versoes: { site: 's1', email: 'e1', usuario: 'u1' } });
    expect(el('captcha_provider').value).toBe('__atual__');
  });

  it('declara só o campo mudado e, depois de salvo, usa a versão nova sem repetir o que já foi', async () => {
    await iniciar();
    el('site_name').value = 'Depois';
    const primeiro = await salvar();
    expect(primeiro.data).toMatchObject({ site_name: 'Depois', alteracoes: ['site_name'] });
    // Digitado enquanto o pedido andava: continua sendo mudança.
    el('email_host').value = 'smtp.b';
    primeiro.success({ status: 'success', message: 'ok', versions: { site: 's2' } });
    const { data } = await salvar();
    expect(data.alteracoes).toEqual(['email_host']);
    expect(data).not.toHaveProperty('site_name');
    expect(data.versoes).toEqual({ site: 's2', email: 'e1', usuario: 'u1' });
  });

  it('campo que o navegador restaurou antes do script conta como mudança, não como valor salvo', async () => {
    await iniciar(() => { el('email_active').checked = true; el('site_name').value = 'Restaurado'; });
    expect((await salvar()).data.alteracoes).toEqual(['site_name', 'email_active']);
  });

  // REQ-384
  it('o aviso da chave de acesso aparece e some conforme a resposta, e fica como está quando ela não fala dele', async () => {
    await iniciar(() => document.body.insertAdjacentHTML('beforeend', '<p id="auth-passkey-note" hidden></p>'));
    const pedido = await salvar();
    pedido.success({ status: 'success', message: 'ok', passkeyNote: 'Falta <b>x</b>' });
    expect([el('auth-passkey-note').textContent, el('auth-passkey-note').hidden]).toEqual(['Falta <b>x</b>', false]);
    pedido.success({ status: 'success', message: 'ok' });
    expect(el('auth-passkey-note').hidden).toBe(false);
    pedido.success({ status: 'success', message: 'ok', passkeyNote: '' });
    expect(el('auth-passkey-note').hidden).toBe(true);
  });

  it('recusa por conflito preserva o que foi digitado e continua declarado', async () => {
    await iniciar();
    el('site_name').value = 'Digitado';
    const pedido = await salvar();
    pedido.error({ status: 409, responseJSON: { status: 'error', code: 'FORMULARIO_OBSOLETO', message: 'Recarregue.' } });
    expect(el('status-message').textContent).toBe('Recarregue.');
    expect(el('site_name').value).toBe('Digitado');
    expect((await salvar()).data).toMatchObject({ alteracoes: ['site_name'], versoes: { site: 's1' } });
  });

  it('desligar o redirecionamento pergunta com o texto do servidor e só repete confirmado', async () => {
    await iniciar();
    el('mail_redirect_active').checked = false;
    const pedido = await salvar();
    expect(pedido.data).toMatchObject({ mail_redirect_active: 'false', mail_redirect_to: 'qa@exemplo.com' });
    const recusa = { status: 409, responseJSON: { code: 'REDIRECIONAMENTO_CONFIRMAR', message: 'Há 3 na fila', confirmacao: 'abc.3', cancelado: 'Nada mudou' } };
    confirmar.mockResolvedValueOnce(false).mockResolvedValueOnce(true);

    pedido.error(recusa);
    await assentar();
    expect(confirmar).toHaveBeenCalledWith('Há 3 na fila', { perigo: true });
    expect(ajax).toHaveBeenCalledTimes(1);
    expect(el('status-message').textContent).toBe('Nada mudou');

    pedido.error(recusa);
    await assentar();
    expect(ajax.mock.calls.at(-1)[0].data).toEqual({ ...pedido.data, redirecionamento_confirmacao: 'abc.3' });
  });

  // REQ-412
  it('configuração crítica: mostra o resumo do servidor; cancelar não repete e a senha vem depois, com a confirmação junto', async () => {
    await iniciar();
    el('email_active').checked = true;
    const pedido = await salvar();
    const recusa = { status: 409, responseJSON: { code: 'MUDANCA_CONFIRMAR', message: 'Envio: desligado → ligado', confirmacao: 'tok', cancelado: 'Nada foi salvo' } };
    confirmar.mockResolvedValueOnce(false).mockResolvedValue(true);
    pedido.error(recusa);
    await assentar();
    expect(confirmar).toHaveBeenCalledWith('Envio: desligado → ligado', { perigo: true });
    expect(ajax).toHaveBeenCalledTimes(1);
    expect(el('status-message').textContent).toBe('Nada foi salvo');
    expect(el('email_active').checked).toBe(true);

    pedido.error(recusa);
    await assentar();
    expect(ajax.mock.calls.at(-1)[0].data).toEqual({ ...pedido.data, mudanca_confirmacao: 'tok' });
    // As duas perguntas no mesmo salvamento: a segunda resposta não perde a primeira.
    ajax.mock.calls.at(-1)[0].error({ status: 409, responseJSON: { code: 'REDIRECIONAMENTO_CONFIRMAR', message: 'fila', confirmacao: 'abc.1' } });
    await assentar();
    expect(ajax.mock.calls.at(-1)[0].data).toMatchObject({ mudanca_confirmacao: 'tok', redirecionamento_confirmacao: 'abc.1' });
  });

  // REQ-377
  it('exigência do aplicativo para quem administra vai no pedido ao ligar e ao desligar', async () => {
    await iniciar();
    el('auth_2fa_admin_required').checked = true;
    const ligar = await salvar();
    expect(ligar.data).toMatchObject({ auth_2fa_admin_required: 'true', alteracoes: ['auth_2fa_admin_required'] });
    ligar.success({ status: 'success', message: 'ok', versions: { usuario: 'u2' } });
    el('auth_2fa_admin_required').checked = false;
    expect((await salvar()).data).toMatchObject({ auth_2fa_admin_required: 'false', alteracoes: ['auth_2fa_admin_required'], versoes: { usuario: 'u2' } });
  });

  it('número que o navegador esvaziou não é declarado; apagado ou trocado por alguém, é', async () => {
    await iniciar(() => {
      el('site_name').insertAdjacentHTML('afterend', '<input type="number" id="email_port" value="587 "><input type="number" id="auth_jwt_rotation_days" value="30">');
      el('email_port').value = '';
    });
    el('site_name').value = 'Depois';
    const primeiro = await salvar();
    expect(primeiro.data.alteracoes).toEqual(['site_name']);
    primeiro.success({ status: 'success', message: 'ok', versions: {} });
    el('email_port').value = '2525';
    el('auth_jwt_rotation_days').value = '';
    expect((await salvar()).data).toMatchObject({ email_port: '2525', auth_jwt_rotation_days: '' });
  });
});
