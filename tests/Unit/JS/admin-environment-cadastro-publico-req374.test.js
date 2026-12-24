import { readFileSync } from 'node:fs';
import { beforeEach, expect, it, vi } from 'vitest';

// REQ-374 (R1-3): encadeamento de confirmações (reabertura de cadastro público + troca de APP_ENV),
// atualização de data-current/estado/origem/prévia após sucesso, fechar+reabrir na mesma tela e erro de gravação.
const root = 'gestor/modulos/admin-environment';
const jquery = readFileSync('gestor/assets/vendor/jquery/3.7.1/jquery.min.js', 'utf8');
const $ = new Function('module', 'exports', jquery + '\nreturn module.exports;')({ exports: {} }, {});
const script = readFileSync(root + '/admin-environment.js', 'utf8');
const resources = JSON.parse(readFileSync(root + '/admin-environment.json', 'utf8')).resources;
const html = readFileSync(`${root}/resources/pt-br/pages/admin-environment/admin-environment.html`, 'utf8');
const strings = Object.fromEntries(resources['pt-br'].variables.map((v) => [v.id, v.value]));

function trecho(regex) {
  return html.match(regex)[0];
}

function montar({ ambiente = 'production', aberto = false } = {}) {
  const marcadores = {
    '#app-env-current#': ambiente,
    '#app-env-options#': ['production', 'staging', 'development']
      .map((o) => `<option value="${o}"${o === ambiente ? ' selected' : ''}>${o}</option>`).join(''),
    '#app-env-declared#': ambiente,
    '#signup-public-checked#': aberto ? 'checked' : '',
    '#signup-public-current#': aberto ? 'true' : 'false',
    '#signup-public-state#': aberto ? strings['signup-public-state-open'] : strings['signup-public-state-closed'],
    '#signup-public-origin#': aberto ? strings['signup-public-origin-env'] : strings['signup-public-origin-ausente'],
    '#signup-public-language#': 'pt-br',
    '#signup-public-profile#': 'Consumidores',
    '#signup-public-permissions#': 'dashboard, perfil-usuario',
    '#signup-public-preview#': aberto ? strings['signup-public-preview-open'] : strings['signup-public-preview-closed'],
  };
  let corpo = trecho(/<section id="app-env"[\s\S]*?<\/section>/)
    + trecho(/<section id="signup-public"[\s\S]*?<\/section>/)
    + '<button type="button" id="btn-salvar">Salvar</button><div id="status-message"></div><div id="gestor-listener"></div>';
  Object.entries(marcadores).forEach(([k, v]) => { corpo = corpo.split(k).join(v); });
  document.body.innerHTML = corpo.replace(/@\[\[([\w-]+)\]\]@/g, (_, id) => strings[id] ?? id);
  document.getElementById('app_env').value = ambiente;
}

async function iniciar(opcoes) {
  montar(opcoes);
  new Function('$', 'gestor', script)($, { moduloId: 'admin-environment', raiz: '/' });
  await new Promise((resolve) => $(resolve));
}

async function tick() {
  await new Promise((resolve) => setTimeout(resolve, 0));
}

beforeEach(() => {
  vi.restoreAllMocks();
  delete window.c2fControles;
});

it('encadeia confirmações de reabertura de cadastro e saída de produção antes de um único envio', async () => {
  await iniciar({ ambiente: 'production', aberto: false });
  const confirmar = vi.fn().mockResolvedValueOnce(true).mockResolvedValueOnce(true);
  window.c2fControles = { dialogo: { confirmar } };
  const ajax = vi.spyOn($, 'ajax').mockImplementation((opts) => {
    opts.success({ status: 'success', message: 'Salvo' });
  });

  $('#signup_public_enabled').prop('checked', true).trigger('change');
  $('#app_env').val('staging');
  $('#btn-salvar').trigger('click');
  await tick();

  expect(confirmar).toHaveBeenCalledTimes(2);
  expect(confirmar.mock.calls[0][0]).toBe(strings['signup-public-confirm-reopen']);
  expect(confirmar.mock.calls[1][0]).toBe(strings['app-env-confirm-leave-production']);
  expect(ajax).toHaveBeenCalledTimes(1);
  expect(ajax.mock.calls[0][0].data).toMatchObject({
    signup_public_enabled: 'true',
    signup_public_confirmado: 'true',
    app_env: 'staging',
    app_env_confirmado: 'true',
  });
  expect($('#signup-public').attr('data-current')).toBe('true');
  expect($('#app-env').attr('data-current')).toBe('staging');
  expect($('#signup-public-state').text()).toBe(strings['signup-public-state-open']);
  expect($('#signup-public-origin').text()).toBe(strings['signup-public-origin-env']);
  expect($('#signup-public-preview').text()).toBe(strings['signup-public-preview-open']);
});

it('cancelar a primeira confirmação (reabertura) aborta sem perguntar a segunda nem enviar', async () => {
  await iniciar({ ambiente: 'production', aberto: false });
  const confirmar = vi.fn().mockResolvedValueOnce(false);
  window.c2fControles = { dialogo: { confirmar } };
  const ajax = vi.spyOn($, 'ajax').mockImplementation(() => {});

  $('#signup_public_enabled').prop('checked', true).trigger('change');
  $('#app_env').val('staging');
  $('#btn-salvar').trigger('click');
  await tick();

  expect(confirmar).toHaveBeenCalledTimes(1);
  expect(ajax).not.toHaveBeenCalled();
  expect($('#signup-public').attr('data-current')).toBe('false');
});

it('cancelar a segunda confirmação (APP_ENV) aborta o envio inteiro', async () => {
  await iniciar({ ambiente: 'production', aberto: false });
  const confirmar = vi.fn().mockResolvedValueOnce(true).mockResolvedValueOnce(false);
  window.c2fControles = { dialogo: { confirmar } };
  const ajax = vi.spyOn($, 'ajax').mockImplementation(() => {});

  $('#signup_public_enabled').prop('checked', true).trigger('change');
  $('#app_env').val('staging');
  $('#btn-salvar').trigger('click');
  await tick();

  expect(confirmar).toHaveBeenCalledTimes(2);
  expect(ajax).not.toHaveBeenCalled();
  expect($('#signup-public').attr('data-current')).toBe('false');
});

it('fechar e reabrir na mesma tela atualiza o cartão e exige confirmação ao reabrir', async () => {
  await iniciar({ ambiente: 'staging', aberto: true });
  const confirmar = vi.fn().mockResolvedValueOnce(true);
  window.c2fControles = { dialogo: { confirmar } };
  const ajax = vi.spyOn($, 'ajax').mockImplementation((opts) => {
    opts.success({ status: 'success', message: 'Salvo' });
  });

  // 1) Fechar: sem confirmação, atualiza data-current para false e textos do cartão
  $('#signup_public_enabled').prop('checked', false).trigger('change');
  $('#btn-salvar').trigger('click');
  await tick();

  expect(confirmar).not.toHaveBeenCalled();
  expect(ajax).toHaveBeenCalledTimes(1);
  expect(ajax.mock.calls[0][0].data.signup_public_enabled).toBe('false');
  expect($('#signup-public').attr('data-current')).toBe('false');
  expect($('#signup-public-state').text()).toBe(strings['signup-public-state-closed']);
  expect($('#signup-public-preview').text()).toBe(strings['signup-public-preview-closed']);

  // 2) Reabrir na mesma tela: exige confirmação e atualiza para aberto
  $('#signup_public_enabled').prop('checked', true).trigger('change');
  $('#btn-salvar').trigger('click');
  await tick();

  expect(confirmar).toHaveBeenCalledTimes(1);
  expect(ajax).toHaveBeenCalledTimes(2);
  expect(ajax.mock.calls[1][0].data).toMatchObject({
    signup_public_enabled: 'true',
    signup_public_confirmado: 'true',
  });
  expect($('#signup-public').attr('data-current')).toBe('true');
  expect($('#signup-public-state').text()).toBe(strings['signup-public-state-open']);
});

it('erro de gravação preserva data-current, estado, origem e prévia anteriores', async () => {
  await iniciar({ ambiente: 'staging', aberto: false });
  const confirmar = vi.fn().mockResolvedValueOnce(true);
  window.c2fControles = { dialogo: { confirmar } };
  const ajax = vi.spyOn($, 'ajax').mockImplementation((opts) => {
    opts.success({ status: 'error', message: 'Falha ao gravar .env' });
  });

  $('#signup_public_enabled').prop('checked', true).trigger('change');
  $('#btn-salvar').trigger('click');
  await tick();

  expect(ajax).toHaveBeenCalledTimes(1);
  expect($('#signup-public').attr('data-current')).toBe('false');
  expect($('#signup-public-state').text()).toBe(strings['signup-public-state-closed']);
  expect($('#signup-public-origin').text()).toBe(strings['signup-public-origin-ausente']);
  expect($('#signup-public-preview').text()).toBe(strings['signup-public-preview-closed']);
});
