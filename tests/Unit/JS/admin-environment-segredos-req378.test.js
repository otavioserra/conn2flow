import { readFileSync } from 'node:fs';
import { beforeEach, describe, expect, it, vi } from 'vitest';

// REQ-378 (BATCH-388): segredos na tela do Ambiente. A página inteira de autoria, com os marcadores como o PHP os entrega.
const root = 'gestor/modulos/admin-environment';
const jquery = readFileSync('gestor/assets/vendor/jquery/3.7.1/jquery.min.js', 'utf8');
const $ = new Function('module', 'exports', jquery + '\nreturn module.exports;')({ exports: {} }, {});
const script = readFileSync(root + '/admin-environment.js', 'utf8');
const resources = JSON.parse(readFileSync(root + '/admin-environment.json', 'utf8')).resources;

const SEGREDOS = {
  email_pass: 'EMAIL_PASS', turnstile_secret_key: 'TURNSTILE_SECRET_KEY', usuario_recaptcha_server: 'USUARIO_RECAPTCHA_SERVER',
  usuario_recaptcha_v2_server: 'USUARIO_RECAPTCHA_V2_SERVER',
  oauth_google_client_secret: 'OAUTH_GOOGLE_CLIENT_SECRET', oauth_meta_app_secret: 'OAUTH_META_APP_SECRET',
};
const NOVO = 'SEG-SINT-novo-378';

function pagina(idioma) {
  return readFileSync(`${root}/resources/${idioma}/pages/admin-environment/admin-environment.html`, 'utf8');
}

function textos(idioma) {
  return Object.fromEntries(resources[idioma].variables.map((v) => [v.id, v.value]));
}

async function iniciar({ idioma = 'pt-br', ausentes = [], criticos = [] } = {}) {
  const t = textos(idioma);
  let html = pagina(idioma);
  for (const id of Object.keys(SEGREDOS)) {
    const nome = id.replaceAll('_', '-');
    const estado = ausentes.includes(id) ? 'nao-configurado' : 'configurado';
    html = html.split(`#segredo-${nome}-estado#`).join(estado)
      .split(`#segredo-${nome}-texto#`).join(t[estado === 'configurado' ? 'secrets-state-configured' : 'secrets-state-missing']);
  }
  html = html.replace(/@\[\[([\w-]+)\]\]@/g, (_, id) => t[id] ?? id).replace(/#[a-z0-9_-]+#/g, '');
  document.body.innerHTML = html + '<div id="gestor-listener"></div>'
    + `<span id="admin-environment-versoes" hidden data-criticos='${JSON.stringify(criticos)}' data-critico-aviso="Não pode"></span>`;
  new Function('$', 'gestor', script)($, { moduloId: 'admin-environment', raiz: '/' });
  await new Promise((resolve) => $(resolve));
  return t;
}

const el = (id) => document.getElementById(id);
const bloco = (id) => el(id).closest('[data-segredo]');
const selo = (id) => bloco(id).querySelector('[data-segredo-selo]').textContent;
const limpar = (id) => bloco(id).querySelector('[data-segredo-limpar]');

function digitar(id, valor, tipo = 'insertText') {
  el(id).value = valor;
  el(id).dispatchEvent(new InputEvent('input', { bubbles: true, inputType: tipo }));
}

/** Como o preenchimento automático: o valor aparece e só há um `input` sem `inputType`. */
function preencherSozinho(id, valor) {
  el(id).value = valor;
  el(id).dispatchEvent(new Event('input', { bubbles: true }));
  el(id).dispatchEvent(new Event('change', { bubbles: true }));
}

async function assentar() {
  for (let i = 0; i < 12; i++) await new Promise((resolve) => setTimeout(resolve, 0));
}

/** Servidor falso: respostas em fila; guarda o que recebeu. */
function servidor(...fila) {
  const pedidos = [];
  vi.spyOn($, 'ajax').mockImplementation((o) => {
    pedidos.push(o.data);
    const r = fila.shift();
    if (!r) throw new Error('pedido inesperado: ' + o.data.ajaxOpcao);
    setTimeout(() => {
      if (r.http) o.error({ status: r.http, responseJSON: r.corpo, responseText: r.texto ?? '' });
      else o.success(r.corpo);
      o.complete?.();
    }, 0);
  });
  return pedidos;
}

const ok = (extra = {}) => ({ corpo: { status: 'success', message: 'Salvo', ...extra } });
const recusa = (http, code, message = code, fields) => ({ http, corpo: { status: 'error', code, message, ...(fields ? { fields } : {}) } });
const estados = (extra = {}) => Object.fromEntries(Object.keys(SEGREDOS).map((id) => [id, extra[id] ?? 'configurado']));
const salvar = async () => { el('btn-salvar').click(); await assentar(); };

async function senha(valor) {
  const janela = el('signup-invite-reauth');
  expect(janela.open).toBe(true);
  expect(document.activeElement.id).toBe('signup-invite-password');
  el('signup-invite-password').value = valor;
  janela.querySelector('[data-convite-confirmar]').click();
  await assentar();
}

let confirmar;
beforeEach(() => {
  vi.restoreAllMocks();
  localStorage.clear();
  confirmar = vi.fn().mockResolvedValue(true);
  window.c2fControles = { dialogo: { confirmar, alerta: vi.fn().mockResolvedValue() } };
});

describe.each(['pt-br', 'en'])('segredos no Ambiente (%s)', (idioma) => {
  it('os seis campos saem vazios, com new-password, selo, ajuda e Limpar só quando há valor salvo', async () => {
    const t = await iniciar({ idioma, ausentes: ['usuario_recaptcha_server'] });
    for (const id of Object.keys(SEGREDOS)) {
      expect(el(id).value, id).toBe('');
      expect(el(id).getAttribute('autocomplete'), id).toBe('new-password');
      expect(bloco(id).querySelector(`#${id}-ajuda`).textContent).toBe(t['secrets-field-help']);
      expect(selo(id)).toBe(t[id === 'usuario_recaptcha_server' ? 'secrets-state-missing' : 'secrets-state-configured']);
      expect(limpar(id).hidden).toBe(id === 'usuario_recaptcha_server');
    }
    expect(limpar('email_pass').getAttribute('aria-label')).toContain(t['secrets-clear-button'] + ': ');
    // O diálogo de senha não pode estar numa aba escondida nem no cartão que some sem a operação do convite.
    expect(el('signup-invite-reauth').closest('.admin-environment-panel, #signup-invite')).toBeNull();
    expect(Object.keys(t).filter((k) => k.startsWith('env-switch-auth-api'))).toEqual([]);
    expect(pagina(idioma)).not.toMatch(/auth_api_(method|2fa)|auth-api-(method|2fa)/);
    expect(document.querySelector('.admin-environment').textContent).not.toMatch(/OAuth antig|@\[\[/);
    expect(el('admin-environment-textos').dataset.requestErrorNetwork).toBe(t['request-error-network']);
  });
});

describe('salvar', () => {
  it('sem mexer, nenhum segredo vai no pedido; o preenchimento automático é ignorado e avisado', async () => {
    const t = await iniciar();
    preencherSozinho('email_pass', 'autofill-do-navegador');
    preencherSozinho('usuario_recaptcha_server', 'autofill-do-navegador');
    el('oauth_google_client_secret').value = 'preenchido-sem-evento';
    digitar('oauth_meta_app_secret', 'substituto', 'insertReplacementText');
    expect(el('email_pass-nota').textContent).toBe(t['secrets-autofill-ignored']);
    const pedidos = servidor(ok({ secrets: estados() }));
    await salvar();
    for (const id of Object.keys(SEGREDOS)) expect(pedidos[0]).not.toHaveProperty(id);
    expect(pedidos[0]).not.toHaveProperty('segredos_limpar');
    expect(Object.keys(pedidos[0]).filter((k) => /^auth_api_(method|2fa)/.test(k))).toEqual([]);
    expect(Object.keys(pedidos[0]).filter((k) => k.startsWith('auth_api'))).toEqual([]);
  });

  it('digitado ou colado vai; o que foi autopreenchido é descartado antes de a pessoa escrever', async () => {
    await iniciar();
    preencherSozinho('email_pass', 'autofill');
    el('email_pass').dispatchEvent(new InputEvent('beforeinput', { bubbles: true, inputType: 'insertText' }));
    expect(el('email_pass').value).toBe('');
    digitar('email_pass', NOVO);
    digitar('usuario_recaptcha_server', NOVO + '-colado', 'insertFromPaste');
    const pedidos = servidor(ok({ secrets: estados() }));
    await salvar();
    expect(pedidos[0].email_pass).toBe(NOVO);
    expect(pedidos[0].usuario_recaptcha_server).toBe(NOVO + '-colado');
    expect(el('email_pass').value).toBe('');
    expect(el('usuario_recaptcha_server').value).toBe('');
    expect(document.body.innerHTML).not.toContain(NOVO);
    expect(JSON.stringify(localStorage)).not.toContain(NOVO);
    // O salvamento seguinte não repete o segredo.
    const depois = servidor(ok({ secrets: estados() }));
    await salvar();
    expect(depois[0]).not.toHaveProperty('email_pass');
  });

  it('limpar pede confirmação, pode ser desfeito e os selos seguem `secrets`', async () => {
    const t = await iniciar();
    confirmar.mockResolvedValueOnce(false);
    limpar('usuario_recaptcha_server').click();
    await assentar();
    expect(el('usuario_recaptcha_server').disabled).toBe(false);

    limpar('usuario_recaptcha_server').click();
    await assentar();
    expect(confirmar).toHaveBeenLastCalledWith(t['secrets-clear-confirm'], expect.objectContaining({ perigo: true, ok: t['secrets-clear-ok'] }));
    expect([el('usuario_recaptcha_server').disabled, selo('usuario_recaptcha_server'), limpar('usuario_recaptcha_server').textContent])
      .toEqual([true, t['secrets-state-pending-clear'], t['secrets-clear-undo']]);
    limpar('usuario_recaptcha_server').click();
    expect([el('usuario_recaptcha_server').disabled, selo('usuario_recaptcha_server')]).toEqual([false, t['secrets-state-configured']]);

    limpar('usuario_recaptcha_server').click();
    await assentar();
    const pedidos = servidor(recusa(403, 'REAUTH_REQUIRED'), ok({ secrets: estados({ usuario_recaptcha_server: 'nao-configurado' }) }));
    await salvar();
    await senha('minha-senha');
    expect(pedidos[1]).toEqual({ ...pedidos[0], reautenticacao_senha: 'minha-senha' });
    expect(pedidos[1].segredos_limpar).toEqual(['USUARIO_RECAPTCHA_SERVER']);
    expect([selo('usuario_recaptcha_server'), limpar('usuario_recaptcha_server').hidden, el('usuario_recaptcha_server').disabled]).toEqual([t['secrets-state-missing'], true, false]);
    expect(el('signup-invite-password').value).toBe('');
  });

  it('REAUTH: diz o motivo, repete o mesmo pedido, insiste na senha errada e cancelar preserva o digitado', async () => {
    const t = await iniciar();
    // Só mudou o servidor de e-mail.
    el('email_host').value = 'novo.invalid';
    let pedidos = servidor(recusa(403, 'REAUTH_REQUIRED'), recusa(403, 'REAUTH_INVALID', 'Senha incorreta.'), ok({ secrets: estados() }));
    await salvar();
    expect(el('signup-invite-reauth-reason').textContent).toBe(t['secrets-reauth-reason-smtp']);
    await senha('errada');
    expect(el('signup-invite-reauth-error').textContent).toBe('Senha incorreta.');
    await senha('certa');
    expect(pedidos.map((p) => p.reautenticacao_senha)).toEqual([undefined, 'errada', 'certa']);
    expect(pedidos[2].email_host).toBe('novo.invalid');

    digitar('email_pass', NOVO);
    pedidos = servidor(recusa(403, 'REAUTH_REQUIRED'));
    await salvar();
    expect(el('signup-invite-reauth-reason').textContent).toBe(t['secrets-reauth-reason-change']);
    el('signup-invite-reauth').querySelector('[data-convite-cancelar]').click();
    await assentar();
    expect(pedidos).toHaveLength(1);
    expect(el('email_pass').value).toBe(NOVO);
    expect(el('status-message').textContent).toBe(t['secrets-reauth-cancelled']);
  });

  it.each([
    ['403 FORBIDDEN', recusa(403, 'FORBIDDEN', 'Sem permissão.'), 'Sem permissão.'],
    ['403 REAUTH_UNAVAILABLE', recusa(403, 'REAUTH_UNAVAILABLE', 'Sem senha local.'), 'Sem senha local.'],
    ['422 SEGREDO_INVALIDO', recusa(422, 'SEGREDO_INVALIDO', 'Valor inválido.', ['usuario_recaptcha_server']), 'Valor inválido.'],
    ['falha de gravação', { corpo: { status: 'error', code: 'ENV_WRITE_FAILED', message: 'Não gravou.' } }, 'Não gravou.'],
    ['sem resposta', { http: 500 }, null],
  ])('%s mostra a mensagem e preserva o que foi digitado', async (_, resposta, mensagem) => {
    const t = await iniciar();
    digitar('usuario_recaptcha_server', NOVO);
    servidor(resposta);
    await salvar();
    expect(el('status-message').textContent).toBe(mensagem ?? t['request-error-network']);
    expect(el('usuario_recaptcha_server').value).toBe(NOVO);
    expect(el('signup-invite-reauth').open).toBeFalsy();
  });

  it('422 marca o campo, abre a aba dele e leva o foco', async () => {
    await iniciar();
    digitar('usuario_recaptcha_server', NOVO);
    servidor(recusa(422, 'SEGREDO_CONFLITO', 'Escolha um.', ['usuario_recaptcha_server']));
    await salvar();
    expect(el('usuario_recaptcha_server').getAttribute('aria-invalid')).toBe('true');
    expect(el('usuario_recaptcha_server-erro').textContent).toBe('Escolha um.');
    expect(document.activeElement.id).toBe('usuario_recaptcha_server');
    expect(document.querySelector('[data-tab="usuario"][role="tabpanel"]').classList.contains('hidden')).toBe(false);
    digitar('usuario_recaptcha_server', NOVO + 'x');
    expect(el('usuario_recaptcha_server').hasAttribute('aria-invalid')).toBe(false);
    expect(el('usuario_recaptcha_server-erro').textContent).toBe('');
  });
});

describe('testes de conexão', () => {
  it('campo vazio usa o salvo: envia vazio, com a identidade, e trata SEGREDO_OBRIGATORIO', async () => {
    await iniciar();
    preencherSozinho('email_pass', 'autofill');
    el('email_host').value = 'outro.invalid';
    const pedidos = servidor(recusa(422, 'SEGREDO_OBRIGATORIO', 'Dados diferentes.', ['email_pass']));
    el('testar-email-debug').checked = true;
    el('btn-testar-email').click();
    await assentar();
    expect(pedidos[0].email_pass).toBe('');
    expect(el('email_pass-erro').textContent).toBe('Dados diferentes.');
    expect(document.activeElement.id).toBe('email_pass');
    expect(document.querySelector('.debug-logs').classList.contains('hidden')).toBe(true);
  });

  it('o retorno de depuração em texto continua aparecendo', async () => {
    await iniciar();
    el('testar-email-debug').checked = true;
    $('#testar-email-debug').trigger('change');
    servidor({ http: 200, texto: '### relatório SMTP ###' });
    el('btn-testar-email').click();
    await assentar();
    expect(document.querySelector('.debug-logs-output').textContent).toBe('### relatório SMTP ###');
    expect(document.querySelector('.debug-logs').classList.contains('hidden')).toBe(false);
  });

  it('turnstile e reCAPTCHA v3 enviam a identidade e não exigem segredo digitado', async () => {
    const t = await iniciar();
    let retorno;
    window.turnstile = { render: (_, o) => { retorno = o.callback; return 'w'; }, remove: () => {} };
    el('turnstile_site_key').value = 'chave-do-site';
    let pedidos = servidor(ok());
    el('btn-testar-turnstile').click();
    retorno('tok');
    await assentar();
    expect(pedidos[0]).toMatchObject({ ajaxOpcao: 'testar-turnstile', turnstile_site_key: 'chave-do-site', turnstile_secret_key: '' });

    window.grecaptcha = { ready: (f) => f(), execute: () => Promise.resolve('tok3') };
    el('usuario_recaptcha_site').value = 'v3';
    pedidos = servidor(ok());
    el('btn-testar-recaptcha').click();
    await assentar();
    expect(pedidos[0]).toMatchObject({ ajaxOpcao: 'testar-recaptcha', site_key: 'v3', server_key: '' });
    delete window.grecaptcha;
    delete window.turnstile;
    expect(t['captcha-test-missing-site']).toBeTruthy();
  });

  it('sem segredo salvo nem digitado, ou marcado para limpeza, o teste não sai', async () => {
    const t = await iniciar({ ausentes: ['turnstile_secret_key'] });
    const pedidos = servidor();
    el('turnstile_site_key').value = 'x';
    el('btn-testar-turnstile').click();
    expect(el('status-message').textContent).toBe(t['secrets-test-missing']);
    limpar('usuario_recaptcha_server').click();
    await assentar();
    el('usuario_recaptcha_site').value = 'x';
    el('btn-testar-recaptcha').click();
    expect(el('status-message').textContent).toBe(t['secrets-test-pending-clear']);
    expect(pedidos).toHaveLength(0);
  });

  it('testar-oauth e rotacionar-jwt pedem a senha e repetem; o segredo aprovado sai da tela', async () => {
    const t = await iniciar({ ausentes: ['oauth_google_client_secret'] });
    el('oauth_google_client_id').value = 'id-google';
    digitar('oauth_google_client_secret', NOVO);
    let pedidos = servidor(recusa(403, 'REAUTH_REQUIRED'), ok({ label: 'Validado' }));
    document.querySelector('[data-oauth-test="google"]').click();
    await assentar();
    await senha('certa');
    expect(pedidos[1]).toEqual({ ...pedidos[0], reautenticacao_senha: 'certa' });
    expect(pedidos[1].client_secret).toBe(NOVO);
    expect(el('oauth_google_client_secret').value).toBe('');
    expect(selo('oauth_google_client_secret')).toBe(t['secrets-state-configured']);
    expect(document.querySelector('[data-oauth-test-status="google"]').textContent).toBe('Validado');

    pedidos = servidor(recusa(403, 'REAUTH_REQUIRED'), ok());
    el('btn-rotacionar-jwt').click();
    await assentar();
    expect(el('signup-invite-reauth-reason').textContent).toBe(t['secrets-reauth-reason-jwt']);
    await senha('certa');
    expect(pedidos[1]).toEqual({ ajax: 'sim', ajaxOpcao: 'rotacionar-jwt', reautenticacao_senha: 'certa' });
  });

  // REQ-412: trocar o aplicativo mostra o resumo do servidor antes da senha.
  it('testar-oauth pergunta com o resumo do servidor; cancelar não repete', async () => {
    await iniciar({ ausentes: ['oauth_google_client_secret'] });
    el('oauth_google_client_id').value = 'id-novo';
    digitar('oauth_google_client_secret', NOVO);
    const resumo = { http: 409, corpo: { status: 'error', code: 'MUDANCA_CONFIRMAR', message: 'velho → id-novo', confirmacao: 'c1', cancelado: 'Nada foi salvo.' } };
    let pedidos = servidor(resumo, recusa(403, 'REAUTH_REQUIRED'), ok({ label: 'Validado' }));
    document.querySelector('[data-oauth-test="google"]').click();
    await assentar();
    expect(confirmar).toHaveBeenCalledWith('velho → id-novo', expect.anything());
    await senha('certa');
    expect(pedidos[2]).toEqual({ ...pedidos[0], mudanca_confirmacao: 'c1', reautenticacao_senha: 'certa' });

    digitar('oauth_google_client_secret', NOVO);
    confirmar.mockResolvedValueOnce(false);
    pedidos = servidor(resumo);
    document.querySelector('[data-oauth-test="google"]').click();
    await assentar();
    expect(pedidos).toHaveLength(1);
    expect(el('status-message').textContent).toBe('Nada foi salvo.');
  });

  it('o passe do site restrito pede a senha com o motivo do servidor e repete o mesmo pedido', async () => {
    const t = await iniciar();
    const pedir = recusa(403, 'REAUTH_REQUIRED');
    pedir.corpo.reason = t['site-restricted-bypass-reauth'];
    const pedidos = servidor(pedir, ok({ state: 'ativo', state_text: 'Autorizado' }), recusa(403, 'FORBIDDEN', 'Sem permissão.'));
    el('btn-navegador-autorizar').click();
    await assentar();
    expect(el('signup-invite-reauth-reason').textContent).toBe(t['site-restricted-bypass-reauth']);
    await senha('certa');
    expect(pedidos).toEqual([{ ajax: 'sim', ajaxOpcao: 'navegador-autorizar' }, { ajax: 'sim', ajaxOpcao: 'navegador-autorizar', reautenticacao_senha: 'certa' }]);
    expect(el('site-restricted-bypass-status').textContent).toBe('Autorizado');
    el('btn-navegador-revogar-todos').click();
    await assentar();
    expect(el('status-message').textContent).toBe('Sem permissão.');
  });

  it('quem não pode mudar um campo crítico lê o aviso junto dele; os demais ficam sem aviso', async () => {
    await iniciar({ criticos: ['email_active', 'email_host', 'site_restricted_profiles', 'site_primary_domain', 'captcha_provider', 'usuario_recaptcha_server'] });
    for (const [id, campo] of [['email_active', 'email_active'], ['email_host', 'email_host'], ['site_restricted_profiles', 'site_restricted_profiles_busca'],
      ['site_primary_domain', 'site-domain-new'], ['captcha_provider', 'captcha_provider'], ['usuario_recaptcha_server', 'usuario_recaptcha_server']]) {
      expect(el(id + '-restrito').textContent).toBe('Não pode');
      expect(el(campo).getAttribute('aria-describedby').split(' ')).toContain(id + '-restrito');
      expect(el(campo).disabled).toBe(false);
    }
    expect(document.querySelectorAll('[id$="-restrito"]')).toHaveLength(6);
    await iniciar();
    expect(document.querySelectorAll('[id$="-restrito"]')).toHaveLength(0);
  });
});

// REQ-407 (D1): a recusa tardia de um pedido cobria o sucesso do outro ("Nada foi salvo" depois de salvar).
describe('salvar e rotacionar JWT, um de cada vez', () => {
  /** Cada pedido fica no caminho até o teste responder. */
  function servidorPreso() {
    const pedidos = [];
    vi.spyOn($, 'ajax').mockImplementation((o) => pedidos.push(o));
    return pedidos;
  }
  const respostas = {
    sucesso: (o) => o.success({ status: 'success', message: 'Pronto' }),
    'recusa em 200': (o) => o.success({ status: 'error', message: 'Recusado' }),
    'recusa 403': (o) => o.error({ status: 403, responseJSON: { status: 'error', code: 'FORBIDDEN', message: 'Sem permissão.' } }),
    'erro de rede': (o) => o.error({ status: 0 }),
    'resposta que não é JSON': (o) => o.error({ status: 200, responseText: '<html>' }),
    'resposta vazia (null)': (o) => o.success(null),
  };
  const pares = [['btn-rotacionar-jwt', 'rotacionar-jwt', 'btn-salvar', 'salvar'], ['btn-salvar', 'salvar', 'btn-rotacionar-jwt', 'rotacionar-jwt']];
  const casos = pares.flatMap((par) => Object.keys(respostas).map((nome) => [par[1], nome, par]));

  it.each(casos)('%s no caminho segura o outro e libera com %s', async (_, nome, [primeiro, opcao, segundo, outra]) => {
    await iniciar();
    digitar('email_pass', NOVO);
    el('email_host').value = 'novo.invalid';
    const pedidos = servidorPreso();
    el(primeiro).click();
    expect(pedidos.map((o) => o.data.ajaxOpcao)).toEqual([opcao]);

    el(segundo).focus();
    el(segundo).click();
    el(primeiro).click();
    await assentar();
    expect(pedidos).toHaveLength(1);
    expect(document.activeElement.id).toBe(segundo);
    for (const id of [primeiro, segundo]) expect([el(id).getAttribute('aria-disabled'), el(id).disabled]).toEqual(['true', false]);
    expect([el('email_pass').value, el('email_host').value]).toEqual([NOVO, 'novo.invalid']);

    respostas[nome](pedidos[0]);
    await assentar();
    expect(el('status-message').textContent).not.toBe('');
    for (const id of [primeiro, segundo]) expect(el(id).hasAttribute('aria-disabled')).toBe(false);
    el(segundo).click();
    await assentar();
    expect(pedidos.map((o) => o.data.ajaxOpcao)).toEqual([opcao, outra]);
  });

  it('pedido de senha na rotação: cancelar libera e o digitado continua', async () => {
    await iniciar();
    digitar('email_pass', NOVO);
    const pedidos = servidorPreso();
    el('btn-rotacionar-jwt').click();
    pedidos[0].error({ status: 403, responseJSON: { status: 'error', code: 'REAUTH_REQUIRED', message: 'Senha' } });
    await assentar();
    el('signup-invite-reauth').querySelector('[data-convite-cancelar]').click();
    await assentar();
    el('btn-salvar').click();
    expect(pedidos.map((o) => o.data.ajaxOpcao)).toEqual(['rotacionar-jwt', 'salvar']);
    expect(pedidos[1].data.email_pass).toBe(NOVO);
  });
});
