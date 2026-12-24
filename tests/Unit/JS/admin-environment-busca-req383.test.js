import { readFileSync } from 'node:fs';
import { beforeEach, describe, expect, it, vi } from 'vitest';

// REQ-383 / BATCH-393: busca de configuração, origem e alterações não salvas, sobre a página real do Ambiente.
const root = 'gestor/modulos/admin-environment';
const jquery = readFileSync('gestor/assets/vendor/jquery/3.7.1/jquery.min.js', 'utf8');
const $ = new Function('module', 'exports', jquery + '\nreturn module.exports;')({ exports: {} }, {});
const script = readFileSync(root + '/admin-environment.js', 'utf8');
const resources = JSON.parse(readFileSync(root + '/admin-environment.json', 'utf8')).resources;
const el = (id) => document.getElementById(id);
const assentar = () => new Promise((resolve) => setTimeout(resolve, 5));
let ajax;
let confirmar;
let textos;

async function iniciar({ idioma = 'pt-br', criticos = [], origens = {} } = {}) {
  textos = Object.fromEntries(resources[idioma].variables.map((v) => [v.id, v.value]));
  const corpo = readFileSync(`${root}/resources/${idioma}/pages/admin-environment/admin-environment.html`, 'utf8')
    .replace(/<!--[\s\S]*?-->/g, '')
    .split('#email-host#').join('smtp.antigo')
    .split('#site-name#').join('Antes')
    .split('#captcha-provider#').join('none')
    .split('#turnstile-mode#').join('managed')
    .replace(/@\[\[([\w-]+)\]\]@/g, (_, id) => (textos[id] ?? id).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;'));
  document.body.innerHTML = corpo + '<span id="admin-environment-versoes" hidden></span>';
  $('#admin-environment-versoes').attr({
    'data-versoes': '{}', 'data-criticos': JSON.stringify(criticos), 'data-origens': JSON.stringify(origens),
    'data-origem-textos': JSON.stringify({ env: 'ORIGEM-ARQUIVO', default: 'ORIGEM-PADRAO', server: 'ORIGEM-SERVIDOR', reference: 'ORIGEM-REF' }),
  });
  confirmar = vi.fn(() => Promise.resolve(false));
  window.c2fControles = { dialogo: { confirmar } };
  window.localStorage.clear();
  ajax = vi.spyOn($, 'ajax').mockImplementation(() => {});
  new Function('$', 'gestor', script)($, { moduloId: 'admin-environment', raiz: '/' });
  await new Promise((resolve) => $(resolve));
}

const buscar = (texto) => {
  el('admin-environment-busca').value = texto;
  $('#admin-environment-busca').trigger('input');
  return Array.from(document.querySelectorAll('#admin-environment-busca-resultados button')).map((b) => b.textContent);
};
const tecla = (alvo, key) => alvo.dispatchEvent(new window.KeyboardEvent('keydown', { key, bubbles: true, cancelable: true }));
const escrever = async (id, valor) => {
  el(id).value = valor;
  el(id).dispatchEvent(new window.InputEvent('input', { bubbles: true, inputType: 'insertText' }));
  await assentar();
};
const abaAtiva = () => document.querySelector('.admin-environment-tab[aria-selected="true"]').getAttribute('data-tab');
const pendentes = () => Array.from(document.querySelectorAll('#admin-environment-pendentes-lista li')).map((li) => li.textContent);

beforeEach(() => vi.restoreAllMocks());

describe('Busca de configuração', () => {
  it('acha sem acento pela finalidade ou pela chave, e Enter abre a aba e foca o campo', async () => {
    await iniciar();
    expect(buscar('usuario smtp')[0]).toContain('Usuário SMTP');
    buscar('EMAIL_HOST');
    expect(el('admin-environment-busca-status').textContent).toBe(textos['search-results'].replace('#n#', '1'));
    tecla(el('admin-environment-busca'), 'Enter');
    expect(abaAtiva()).toBe('email');
    expect(document.activeElement).toBe(el('email_host'));
    expect(el('admin-environment-busca').value).toBe('');
  });

  it('acha a aba pelo nome, leva a campo de bloco fechado pelo seletor que o abre e Escape limpa', async () => {
    await iniciar({ idioma: 'en' });
    expect(buscar('email settings')[0]).not.toBe('');
    buscar(textos['turnstile-secret-label']);
    tecla(el('admin-environment-busca'), 'Enter');
    expect(abaAtiva()).toBe('usuario');
    expect(document.activeElement).toBe(el('captcha_provider'));
    expect(buscar('zzz-nada')).toEqual([]);
    expect(el('admin-environment-busca-status').textContent).toBe(textos['search-empty']);
    tecla(el('admin-environment-busca'), 'Escape');
    expect([el('admin-environment-busca').value, el('admin-environment-busca-status').textContent]).toEqual(['', '']);
  });

  it('avisa quantos ficaram de fora quando corta a lista, nos dois idiomas', async () => {
    for (const idioma of ['pt-br', 'en']) {
      await iniciar({ idioma });
      expect(buscar('e')).toHaveLength(10);
      const status = el('admin-environment-busca-status').textContent;
      const total = Number(status.match(/\d+/g).at(-1));
      expect(total).toBeGreaterThan(10);
      expect(status).toBe(textos['search-results-cut'].replace('#m#', 10).replace('#n#', total));
      expect(el('admin-environment-busca-status').getAttribute('role')).toBe('status');
    }
  });

  it('não mostra o que o operador não pode mudar nem o que a tela não tem', async () => {
    await iniciar({ criticos: ['email_host', 'email_pass'] });
    expect(buscar('EMAIL_HOST')).toEqual([]);
    expect(buscar('email_pass')).toEqual([]);
    expect(buscar('paypal')).toEqual([]);
    expect(buscar('email_port')).toHaveLength(1);
  });
});

describe('Alterações não salvas e origem', () => {
  it('aba Temas: a busca leva a ela, e a mudança pendente aparece pelo nome e some ao desfazer', async () => {
    await iniciar();
    buscar(textos['themes-site-switch']);
    tecla(el('admin-environment-busca'), 'Enter');
    expect(abaAtiva()).toBe('temas');
    expect(document.activeElement).toBe(el('site_theme_enabled'));
    el('site_theme_enabled').click();
    document.querySelector('input[name="theme_admin_default"]').click();
    await assentar();
    expect(pendentes().sort()).toEqual([`${textos['themes-panel-default-title']} (${textos['themes-tab']})`, `${textos['themes-site-switch']} (${textos['themes-tab']})`].sort());
    el('site_theme_enabled').click();
    await assentar();
    expect(pendentes()).toHaveLength(1);
  });

  it('lista pelos nomes antes de salvar, sem o valor do segredo em lugar nenhum, e some ao desfazer', async () => {
    await iniciar();
    expect(pendentes()).toEqual([]);
    expect(el('admin-environment-pendentes').hidden).toBe(true);
    await escrever('site_name', 'Depois');
    await escrever('email_pass', 'segredo-sintetico-383');
    expect(pendentes()).toHaveLength(2);
    expect(pendentes()[0]).toContain('Nome do Site');
    expect(pendentes()[1]).toContain('Senha SMTP');
    expect(el('admin-environment-pendentes').hidden).toBe(false);
    expect(document.body.innerHTML).not.toContain('segredo-sintetico-383');
    await escrever('site_name', 'Antes');
    expect(pendentes()).toHaveLength(1);
  });

  it('a nota de origem dos perfis da API continua depois de salvar', async () => {
    await iniciar({ origens: { auth_api_profiles: 'default' } });
    el('auth-api-profiles').innerHTML = '<input type="checkbox" class="auth-api-profile" value="7">';
    $('.auth-api-profile').prop('checked', true);
    $('#btn-salvar').trigger('click');
    ajax.mock.calls.at(-1)[0].success({ status: 'success', message: 'ok', versions: {},
      apiProfiles: '<input type="checkbox" class="auth-api-profile" value="7" checked>' });
    expect(el('auth_api_profiles-origem').textContent).toBe('ORIGEM-ARQUIVO');
  });

  it('a confirmação do servidor leva os nomes do que será salvo, nunca o segredo; salvo, a lista esvazia', async () => {
    await iniciar({ origens: { site_name: 'default', email_host: 'server', email_pass: 'default' } });
    expect(el('site_name-origem').textContent).toBe('ORIGEM-PADRAO');
    expect(el('site_name').getAttribute('aria-describedby')).toContain('site_name-origem');
    await escrever('site_name', 'Depois');
    await escrever('email_host', 'smtp.novo');
    await escrever('email_pass', 'segredo-sintetico-383');
    $('#btn-salvar').trigger('click');
    const pedido = ajax.mock.calls.at(-1)[0];
    pedido.error({ status: 409, responseJSON: { code: 'MUDANCA_CONFIRMAR', message: 'RESUMO', confirmacao: 'c', cancelado: 'x' } });
    const pergunta = confirmar.mock.calls.at(-1)[0];
    expect(pergunta.startsWith('RESUMO\n\n')).toBe(true);
    ['Nome do Site', 'Host SMTP', 'Senha SMTP'].forEach((nome) => expect(pergunta).toContain(nome));
    expect(pergunta).not.toContain('segredo-sintetico-383');
    pedido.success({ status: 'success', message: 'ok', versions: {} });
    expect(pendentes()).toEqual([]);
    // O que o servidor define continua dele; o resto passa a vir do arquivo.
    expect([el('site_name-origem').textContent, el('email_host-origem').textContent, el('email_pass-origem').textContent])
      .toEqual(['ORIGEM-ARQUIVO', 'ORIGEM-SERVIDOR', 'ORIGEM-ARQUIVO']);
    // A nota de origem não vira texto pesquisável.
    expect(buscar('ORIGEM-ARQUIVO')).toEqual([]);
  });
});
