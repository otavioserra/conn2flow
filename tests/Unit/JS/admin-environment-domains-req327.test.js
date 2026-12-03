import { readFileSync } from 'node:fs';
import { beforeEach, expect, it, vi } from 'vitest';

const root = 'gestor/modulos/admin-environment';
const jquery = readFileSync('gestor/assets/vendor/jquery/3.7.1/jquery.min.js', 'utf8');
const $ = new Function('module', 'exports', jquery + '\nreturn module.exports;')({ exports: {} }, {});
const script = readFileSync(root + '/admin-environment.js', 'utf8');
const resources = JSON.parse(readFileSync(root + '/admin-environment.json', 'utf8')).resources;

function section(language) {
  return readFileSync(`${root}/resources/${language}/pages/admin-environment/admin-environment.html`, 'utf8')
    .match(/<section id="site-domains"[\s\S]*?<\/section>/)[0];
}

beforeEach(async () => {
  vi.restoreAllMocks();
  const strings = Object.fromEntries(resources.en.variables.map(variable => [variable.id, variable.value]));
  document.body.innerHTML = section('en')
    .replace('#site-domains-installation#', 'install.example')
    .replace('#site-domains-parked#', 'parked.example')
    .replace('#site-domains-primary#', 'parked.example')
    .replace('#site-domains-default-host#', 'install.example')
    .replace(/@\[\[([\w-]+)\]\]@/g, (_, id) => strings[id])
    + '<button type="button" id="btn-salvar">Save</button><input id="oauth-guide-google-uri">'
    + '<input id="oauth-meta-deletion-callback">';
  new Function('$', 'gestor', script)($, { moduloId: 'admin-environment' });
  await new Promise(resolve => $(resolve));
});

function add(value, withEnter = false) {
  const input = document.getElementById('site-domain-new');
  input.value = value;
  if (withEnter) input.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));
  else document.querySelector('[data-domain-add]').click();
}

it('renders the installation domain as protected and falls back when removing the primary', () => {
  const [installation, parked] = document.querySelectorAll('[data-domain-list] li');
  expect(installation.querySelector('[data-domain-installation]').textContent).toBe('Installation');
  expect(installation.querySelector('[data-domain-remove]')).toBeNull();
  expect(parked.querySelector('input').checked).toBe(true);
  parked.querySelector('[data-domain-remove]').click();
  expect(document.querySelector('input[name="site_primary_domain"]:checked').value).toBe('');

  const ajax = vi.spyOn($, 'ajax').mockImplementation(() => {});
  $('#btn-salvar').trigger('click');
  expect(ajax.mock.calls[0][0].data).toMatchObject({ site_primary_domain: '', site_parked_domains: '' });
});

it('rejects malformed and duplicate domains, normalizes new rows and submits the primary', () => {
  const message = document.getElementById('site-domain-message');
  add('*.example');
  expect(message.textContent).toBe('Enter a valid hostname.');
  add('https://INSTALL.example:443/');
  expect(message.textContent).toBe('This domain is already in the domain park.');
  add(' Parked.EXAMPLE. ');
  expect(message.textContent).toBe('This domain is already in the domain park.');
  add(' HTTPS://NEW.EXAMPLE:8443/path?x=1 ', true);
  expect(message.textContent).toBe('');
  document.querySelector('input[value="new.example"]').click();

  const ajax = vi.spyOn($, 'ajax').mockImplementation(() => {});
  $('#btn-salvar').trigger('click');
  const [{ data, success }] = ajax.mock.calls[0];
  expect(data).toMatchObject({ site_primary_domain: 'new.example', site_parked_domains: 'parked.example,new.example' });
  success({ status: 'success', oauthUrls: {
    google: 'https://new.example/oauth-callback/?provider=google',
    deletionCallback: 'https://new.example/_api/auth/meta-data-deletion',
  } });
  expect($('#oauth-guide-google-uri').val()).toBe('https://new.example/oauth-callback/?provider=google');
  expect($('#oauth-meta-deletion-callback').val()).toBe('https://new.example/_api/auth/meta-data-deletion');
});

it.each(['pt-br', 'en'])('resolves all site domain labels in %s', language => {
  const translated = new Set(resources[language].variables.map(variable => variable.id));
  for (const [, id] of section(language).matchAll(/@\[\[([\w-]+)\]\]@/g)) expect(translated.has(id)).toBe(true);
});
