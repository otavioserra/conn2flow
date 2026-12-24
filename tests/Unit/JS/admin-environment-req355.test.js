import { readFileSync } from 'node:fs';
import { beforeEach, expect, it, vi } from 'vitest';

// REQ-355 (BL-068/BL-046/BL-060/BL-020): indexação, logo, APP_ENV, redirecionamento e EMAIL_SECURE no admin-environment.
const root = 'gestor/modulos/admin-environment';
const jquery = readFileSync('gestor/assets/vendor/jquery/3.7.1/jquery.min.js', 'utf8');
const $ = new Function('module', 'exports', jquery + '\nreturn module.exports;')({ exports: {} }, {});
const script = readFileSync(root + '/admin-environment.js', 'utf8');
const resources = JSON.parse(readFileSync(root + '/admin-environment.json', 'utf8')).resources;
const html = readFileSync(`${root}/resources/en/pages/admin-environment/admin-environment.html`, 'utf8');
const strings = Object.fromEntries(resources.en.variables.map((v) => [v.id, v.value]));

function trecho(regex) {
  return html.match(regex)[0];
}

function montar(ambiente) {
  const marcadores = {
    '#app-env-current#': ambiente,
    '#app-env-options#': ['production', 'staging', 'development']
      .map((o) => `<option value="${o}"${o === ambiente ? ' selected' : ''}>${o}</option>`).join(''),
    '#app-env-declared#': ambiente,
    '#imagepick-site-logo#': '<div id="site-logo"><input class="_gestor-widgetImage-file-caminho" value="files/logo.png"></div>',
    '#site-logo-effective#': '/files/logo.png',
    '#site-noindex-checked#': '',
    '#site-noindex-domains-list#': '<input type="checkbox" class="site-noindex-domain" data-domain="dev.site.com" checked>'
      + '<input type="checkbox" class="site-noindex-domain" data-domain="www.site.com">',
    '#site-noindex-domains-extra#': '*.trycloudflare.com\nqa.site.com',
    '#site-noindex-state#': '', '#site-noindex-state-class#': '',
    '#mail-redirect-state-class#': '', '#mail-redirect-blocked#': 'true', '#mail-redirect-active-checked#': 'checked',
    '#mail-redirect-to#': 'qa@site.com', '#mail-redirect-state#': '', '#mail-redirect-env#': ambiente,
    '#mail-redirect-shortcut-class#': '',
  };
  let corpo = trecho(/<section id="app-env"[\s\S]*?<\/section>/) + trecho(/<section id="site-logo-section"[\s\S]*?<\/section>/)
    + trecho(/<section id="site-noindex"[\s\S]*?<\/section>/) + trecho(/<div class="space-y-1.5 rounded border p-3 #mail-redirect-state-class#"[\s\S]*?id="mail-redirect-shortcut"[\s\S]*?<\/div>\s*<\/div>/)
    + '<select id="email_secure"><option value="false" selected>legacy</option><option value="tls">tls</option></select>'
    + '<button type="button" id="btn-salvar">Save</button><div id="status-message"></div>';
  Object.entries(marcadores).forEach(([k, v]) => { corpo = corpo.split(k).join(v); });
  document.body.innerHTML = corpo.replace(/@\[\[([\w-]+)\]\]@/g, (_, id) => strings[id] ?? id);
}

beforeEach(() => {
  vi.restoreAllMocks();
  delete window.c2fControles;
});

async function iniciar(ambiente) {
  montar(ambiente);
  new Function('$', 'gestor', script)($, { moduloId: 'admin-environment' });
  await new Promise((resolve) => $(resolve));
}

it('envia indexação, logo, ambiente, interruptor do redirecionamento e EMAIL_SECURE sem pedir confirmação', async () => {
  await iniciar('staging');
  // happy-dom não aplica o `selected` de um select montado por innerHTML no fim do body: fixa o valor.
  document.getElementById('email_secure').value = 'false';
  document.getElementById('app_env').value = 'staging';
  const ajax = vi.spyOn($, 'ajax').mockImplementation(() => {});
  $('#btn-salvar').trigger('click');
  // REQ-407: sem mudança, nada é declarado.
  expect(ajax.mock.calls[0][0].data).not.toHaveProperty('alteracoes');

  document.querySelector('.site-noindex-domain[data-domain="www.site.com"]').checked = true;
  document.querySelector('#site-logo input').value = 'files/novo.png';
  document.getElementById('app_env').value = 'development';
  document.getElementById('mail_redirect_active').checked = false;
  document.getElementById('email_secure').value = 'tls';
  ajax.mock.calls[0][0].success({ status: 'success', message: '' });
  $('#btn-salvar').trigger('click');
  expect(ajax).toHaveBeenCalledTimes(2);
  ajax.mock.calls.shift();
  expect(ajax.mock.calls[0][0].data).toMatchObject({
    site_noindex_domains: 'dev.site.com,www.site.com,*.trycloudflare.com,qa.site.com',
    site_logo: 'files/novo.png',
    app_env: 'development',
    mail_redirect_active: 'false',
    mail_redirect_to: 'qa@site.com',
    email_secure: 'tls',
  });
  expect(ajax.mock.calls[0][0].data).not.toHaveProperty('site_noindex');
  expect(ajax.mock.calls[0][0].data.app_env_confirmado).toBeUndefined();
});

it('sair de produção passa pelo diálogo da UI 3.0 e só salva confirmado', async () => {
  await iniciar('production');
  const confirmar = vi.fn().mockResolvedValueOnce(false).mockResolvedValueOnce(true);
  window.c2fControles = { dialogo: { confirmar } };
  const ajax = vi.spyOn($, 'ajax').mockImplementation(() => {});

  $('#btn-app-env-staging').trigger('click');
  expect(document.getElementById('app_env').value).toBe('staging');
  expect(ajax).not.toHaveBeenCalled();

  $('#btn-salvar').trigger('click');
  await Promise.resolve(); await Promise.resolve();
  expect(confirmar).toHaveBeenCalledWith(strings['app-env-confirm-leave-production'], { perigo: true });
  expect(ajax).not.toHaveBeenCalled();

  $('#btn-salvar').trigger('click');
  await Promise.resolve(); await Promise.resolve();
  expect(ajax).toHaveBeenCalledTimes(1);
  expect(ajax.mock.calls[0][0].data).toMatchObject({ app_env: 'staging', app_env_confirmado: 'true' });
});

it('o seletor de ambiente e o de EMAIL_SECURE seguem a UI 3.0 (data-c2f-select, fora de label)', () => {
  for (const idioma of ['pt-br', 'en']) {
    const pagina = readFileSync(`${root}/resources/${idioma}/pages/admin-environment/admin-environment.html`, 'utf8');
    for (const id of ['app_env', 'email_secure']) {
      const tag = pagina.match(new RegExp(`<select[^>]*id="${id}"[^>]*>`))[0];
      expect(tag).toContain('data-c2f-select');
    }
    expect(pagina).not.toMatch(/<label[^>]*>(?:(?!<\/label>)[\s\S])*<select/);
    expect(pagina).not.toContain('id="email_secure" name="email_secure" #email-secure-checked#');
  }
});
