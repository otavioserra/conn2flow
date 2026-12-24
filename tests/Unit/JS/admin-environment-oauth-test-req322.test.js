import { readFileSync } from 'node:fs';
import { beforeEach, expect, it, vi } from 'vitest';

// REQ-322: "Testar conexão" do Login Social em /admin-environment/.
const jquerySource = readFileSync('gestor/assets/vendor/jquery/3.7.1/jquery.min.js', 'utf8');
const $ = new Function('module', 'exports', jquerySource + '\nreturn module.exports;')({ exports: {} }, {});
const script = readFileSync('gestor/modulos/admin-environment/admin-environment.js', 'utf8');

beforeEach(async () => {
  vi.restoreAllMocks();
  document.body.innerHTML = `
    <div id="status-message"></div>
    <input type="checkbox" id="auth_method_google_active" checked>
    <div id="auth-google-section" class="space-y-3">
      <input id="oauth_google_client_id" value=" 1-a.apps.googleusercontent.com ">
      <input id="oauth_google_client_secret">
      <button type="button" data-oauth-test="google" data-error-message="Falha de rede">Testar conexão</button>
      <span data-oauth-test-status="google" data-tested="false" data-label-ok="Conexão validada"
        data-label-pending="Ainda não testado">Ainda não testado</span>
    </div>
    <input type="checkbox" id="auth_method_meta_active" checked>
    <div id="auth-meta-section" class="space-y-3">
      <input id="oauth_meta_app_id" value="123456">
      <input id="oauth_meta_app_secret">
      <button type="button" data-oauth-test="meta" data-error-message="Falha de rede">Testar conexão</button>
      <span data-oauth-test-status="meta" data-tested="true" data-label-ok="Conexão validada"
        data-label-pending="Ainda não testado">Conexão validada</span>
    </div>`;
  new Function('$', 'gestor', script)($, { moduloId: 'admin-environment', raiz: '/' });
  await new Promise(resolve => $(resolve));
  // REQ-378: só o segredo digitado vai no pedido.
  digitar('oauth_google_client_secret', 'segredo');
});

function digitar(id, valor) {
  const campo = document.getElementById(id);
  campo.value = valor;
  campo.dispatchEvent(new InputEvent('input', { bubbles: true, inputType: 'insertText' }));
}

const status = provider => document.querySelector(`[data-oauth-test-status="${provider}"]`);

it('posts the typed credentials of the clicked provider and marks it validated', () => {
  const ajax = vi.spyOn($, 'ajax').mockImplementation(options => {
    options.success({ status: 'success', message: 'ok', label: 'Conexão validada' });
    options.complete();
  });
  const botao = document.querySelector('[data-oauth-test="google"]');
  botao.click();

  expect(ajax).toHaveBeenCalledWith(expect.objectContaining({
    type: 'POST',
    data: {
      ajax: 'sim',
      ajaxOpcao: 'testar-oauth',
      provider: 'google',
      client_id: '1-a.apps.googleusercontent.com',
      client_secret: 'segredo',
      versao: ''
    }
  }));
  expect(status('google').dataset.tested).toBe('true');
  expect(status('google').textContent).toBe('Conexão validada');
  expect(botao.disabled).toBe(false);
});

it('keeps the provider pending when the test fails', () => {
  vi.spyOn($, 'ajax').mockImplementation(options => {
    options.success({ status: 'error', message: 'O provedor recusou as credenciais.' });
    options.complete();
  });
  document.querySelector('[data-oauth-test="meta"]').click();
  expect(status('meta').dataset.tested).toBe('false');
  expect(status('meta').textContent).toBe('Ainda não testado');
  expect(document.getElementById('status-message').textContent).toBe('O provedor recusou as credenciais.');
});

it('invalidates the badge when a credential is edited or the provider is turned off', () => {
  digitar('oauth_meta_app_secret', 'outro');
  expect(status('meta').dataset.tested).toBe('false');

  status('google').dataset.tested = 'true';
  const google = document.getElementById('auth_method_google_active');
  google.checked = false;
  $(google).trigger('change');
  expect(status('google').dataset.tested).toBe('false');
  expect(document.getElementById('auth-google-section').classList.contains('hidden')).toBe(true);
});

it('restores the saved badge when the provider is turned back on with the same credentials', () => {
  const meta = document.getElementById('auth_method_meta_active');
  meta.checked = false;
  $(meta).trigger('change');
  expect(status('meta').dataset.tested).toBe('false');
  meta.checked = true;
  $(meta).trigger('change');
  expect(status('meta').dataset.tested).toBe('true');
  expect(status('meta').textContent).toBe('Conexão validada');

  // Credencial trocada: religar não devolve o selo.
  meta.checked = false;
  $(meta).trigger('change');
  document.getElementById('oauth_meta_app_id').value = '999999';
  meta.checked = true;
  $(meta).trigger('change');
  expect(status('meta').dataset.tested).toBe('false');
});
