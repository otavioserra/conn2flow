import { readFileSync } from 'node:fs';
import { beforeEach, expect, it, vi } from 'vitest';

// REQ-430: aba Temas de admin-environment — só o que mudou vai ao servidor, e as notas acompanham os interruptores.
const root = 'gestor/modulos/admin-environment';
const jquery = readFileSync('gestor/assets/vendor/jquery/3.7.1/jquery.min.js', 'utf8');
const $ = new Function('module', 'exports', jquery + '\nreturn module.exports;')({ exports: {} }, {});
const script = readFileSync(root + '/admin-environment.js', 'utf8');
const html = readFileSync(`${root}/resources/pt-br/pages/admin-environment/admin-environment.html`, 'utf8');
const id = (x) => document.getElementById(x);
const radio = (nome, valor) => document.querySelector(`input[name="${nome}"][value="${valor}"]`);
const oculto = (x) => id(x).classList.contains('hidden');
let ajax;

/** O que admin_environment_temas_pagina() faz, com painel desligado pelo banco e site ligado. */
async function abrir(obsoleto = '') {
  const cartoes = (parte, padrao, ids) => (corpo) => corpo.replace(new RegExp(`<!-- temas-${parte}-cartao < -->([\\s\\S]*?)<!-- temas-${parte}-cartao > -->`), (_, celula) => ids
    .map((t) => celula.replace('#tema-id#', t).replace('#tema-marcado#', t === padrao && !(parte === 'site' && obsoleto) ? 'checked' : '').replace('#tema-situacao-classe#', t === padrao ? '' : 'hidden').replace('#tema-nome#', t)).join(''));
  let corpo = html.match(/<form class="space-y-8" id="form-temas"[\s\S]*?<\/form>/)[0];
  corpo = cartoes('painel', 'original', ['original', 'dark'])(corpo);
  corpo = cartoes('site', 'ficticio:vitrine', ['', 'ficticio:vitrine'])(corpo);
  for (const [k, v] of Object.entries({
    'painel-ligado': 'false', 'acesso-ligado': 'true', 'site-ligado': 'true', 'painel-checked': '', 'acesso-checked': 'checked', 'site-checked': 'checked', 'painel-padrao': 'original',
    'site-padrao': obsoleto || 'ficticio:vitrine', 'site-obsoleto-classe': obsoleto ? '' : 'hidden', 'painel-obsoleto-classe': 'hidden', 'painel-banco-classe': '', 'site-banco-classe': 'hidden', 'acesso-nota-classe': '', 'painel-desligado-classe': '', 'site-desligado-classe': 'hidden',
  })) corpo = corpo.split(`#temas-${k}#`).join(v);
  document.body.innerHTML = corpo + '<button id="btn-salvar"></button><div id="status-message"></div>';
  new Function('$', 'gestor', script)($, { moduloId: 'admin-environment' });
  await new Promise((ok) => $(ok));
}
const CAMPOS = ['admin_appearance_enabled', 'access_appearance_enabled', 'site_theme_enabled', 'theme_admin_default', 'theme_site_default'];
function salvar(status = 'success') {
  $('#btn-salvar').trigger('click');
  const pedido = ajax.mock.calls.at(-1)[0];
  pedido.success({ status, message: 'ok' });
  return Object.fromEntries(CAMPOS.filter((c) => c in pedido.data).map((c) => [c, pedido.data[c]]));
}
const clicar = (el) => { el.click(); };

beforeEach(async () => {
  vi.restoreAllMocks();
  ajax = vi.spyOn($, 'ajax').mockImplementation(() => {});
  await abrir();
});

it('sem mexer na aba, nenhum campo dela é enviado', () => {
  expect(salvar()).toEqual({});
});

it('envia só o que mudou e não repete depois de gravado', () => {
  clicar(id('admin_appearance_enabled'));
  clicar(radio('theme_admin_default', 'dark'));
  clicar(radio('theme_site_default', ''));
  const esperado = { admin_appearance_enabled: 'true', theme_admin_default: 'dark', theme_site_default: '' };
  // Recusado pelo servidor: continua pendente.
  expect(salvar('error')).toEqual(esperado);
  expect(oculto('temas-painel-banco')).toBe(false);
  expect(salvar()).toEqual(esperado);
  expect(oculto('temas-painel-banco')).toBe(true);
  expect(salvar()).toEqual({});

  const atuais = [...document.querySelectorAll('[data-tema-situacao]:not(.hidden)')].map((s) => s.closest('label').querySelector('input').value);
  expect(atuais).toEqual(['dark', '']);
});

it('voltar ao valor inicial não envia nada', () => {
  clicar(id('site_theme_enabled'));
  clicar(id('site_theme_enabled'));
  clicar(radio('theme_admin_default', 'dark'));
  clicar(radio('theme_admin_default', 'original'));
  expect(salvar()).toEqual({});
});

it('padrão gravado fora de uso: sem mexer não envia nada, e o que já vale pode ser escolhido e salvo', async () => {
  await abrir('ficticio:sumiu');
  expect(document.querySelectorAll('input[name="theme_site_default"]:checked')).toHaveLength(0);
  expect(salvar()).toEqual({});
  expect(oculto('temas-site-obsoleto')).toBe(false);
  clicar(radio('theme_site_default', 'ficticio:vitrine'));
  expect(salvar('error')).toEqual({ theme_site_default: 'ficticio:vitrine' });
  expect(oculto('temas-site-obsoleto')).toBe(false);
  expect(salvar()).toEqual({ theme_site_default: 'ficticio:vitrine' });
  expect(oculto('temas-site-obsoleto')).toBe(true);
  expect(salvar()).toEqual({});
});

it('as notas seguem os interruptores: o acesso público depende do painel, o site não', () => {
  expect(['temas-acesso-nota', 'temas-painel-desligado', 'temas-site-desligado'].map(oculto)).toEqual([false, false, true]);
  clicar(id('admin_appearance_enabled'));
  expect(['temas-acesso-nota', 'temas-painel-desligado', 'temas-site-desligado'].map(oculto)).toEqual([true, true, true]);
  clicar(id('site_theme_enabled'));
  expect(['temas-acesso-nota', 'temas-painel-desligado', 'temas-site-desligado'].map(oculto)).toEqual([true, true, false]);
});
