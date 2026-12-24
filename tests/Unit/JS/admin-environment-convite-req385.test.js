import { readFileSync } from 'node:fs';
import { beforeEach, describe, expect, it, vi } from 'vitest';

// REQ-385 (BATCH-395): cartão "Convite por link" em Ambiente → Usuário.
const root = 'gestor/modulos/admin-environment';
const jquery = readFileSync('gestor/assets/vendor/jquery/3.7.1/jquery.min.js', 'utf8');
const $ = new Function('module', 'exports', jquery + '\nreturn module.exports;')({ exports: {} }, {});
const script = readFileSync(root + '/admin-environment.js', 'utf8');
const resources = JSON.parse(readFileSync(root + '/admin-environment.json', 'utf8')).resources;
const URL_CONVITE = 'https://exemplo.invalid/pt-br/signup-invite/#c=segredo-sintetico';

function textos(idioma) {
  return Object.fromEntries(resources[idioma].variables.map((v) => [v.id, v.value]));
}

function dados(extra = {}) {
  return {
    estado: 'ativo', estado_texto: 'Em vigor', geracao: 1, expira_em_texto: '22/12/2026 10:00 (UTC)',
    autor: 'Operadora', concluidos: 0, publico_aberto: false, perfil_nome: 'Consumidores', perfil_valido: true, ...extra,
  };
}

function montar({ estado = 'nenhum', publico = false, idioma = 'pt-br' } = {}) {
  const t = textos(idioma);
  const html = readFileSync(`${root}/resources/${idioma}/pages/admin-environment/admin-environment.html`, 'utf8');
  let secao = html.match(/<section id="signup-invite"[\s\S]*?<\/section>/)[0];
  const marcadores = {
    '#signup-invite-state#': estado, '#signup-invite-state-text#': t['signup-invite-state-' + estado],
    '#signup-invite-generation#': estado === 'nenhum' ? '0' : '1', '#signup-invite-expires#': '—',
    '#signup-invite-author#': '—', '#signup-invite-completed#': '0', '#signup-invite-profile#': 'Consumidores',
    '#signup-invite-profile-valid#': 'true', '#signup-invite-public-open#': publico ? 'true' : 'false',
    '#signup-invite-deadline-options#': ['1h', '24h', '3d', '7d', '30d']
      .map((p) => `<option value="${p}"${p === '24h' ? ' selected' : ''}>${t['signup-invite-deadline-' + p]}</option>`).join(''),
  };
  Object.entries(marcadores).forEach(([k, v]) => { secao = secao.split(k).join(v); });
  document.body.innerHTML = '<button type="button" class="admin-environment-tab" data-tab="site">s</button>'
    + '<button type="button" class="admin-environment-tab" data-tab="usuario">u</button>'
    + '<form id="form-usuario">' + secao + '</form><div id="gestor-listener"></div>'
    // REQ-378: o diálogo de senha passou a ser comum, fora do cartão do convite.
    + html.match(/<dialog id="signup-invite-reauth"[\s\S]*?<\/dialog>/)[0];
  document.body.innerHTML = document.body.innerHTML.replace(/@\[\[([\w-]+)\]\]@/g, (_, id) => t[id] ?? id);
  return t;
}

async function iniciar(opcoes) {
  const t = montar(opcoes);
  new Function('$', 'gestor', script)($, { moduloId: 'admin-environment', raiz: '/' });
  await new Promise((resolve) => $(resolve));
  return t;
}

async function assentar() {
  for (let i = 0; i < 12; i++) await new Promise((resolve) => setTimeout(resolve, 0));
}

/** Simula o servidor: cada opção tem uma fila de respostas. */
function servidor(filas) {
  return vi.spyOn($, 'ajax').mockImplementation((o) => {
    const fila = filas[o.data.ajaxOpcao];
    if (!fila || !fila.length) throw new Error('pedido inesperado: ' + o.data.ajaxOpcao);
    const r = fila.shift();
    setTimeout(() => {
      if (r.http) o.error({ status: r.http, responseJSON: r.corpo, responseText: r.texto ?? '' });
      else o.success({ status: 'Ok', data: r });
    }, 0);
  });
}

const erro = (http, code, message = code) => ({ http, corpo: { status: 'error', code, message } });
const opcoes = (ajax) => ajax.mock.calls.map((c) => c[0].data.ajaxOpcao);
const clicar = (seletor) => $(seletor).get(0).click();
let confirmar;

beforeEach(() => {
  vi.restoreAllMocks();
  confirmar = vi.fn().mockResolvedValue(true);
  window.c2fControles = { dialogo: { confirmar } };
});

async function digitarSenha(senha) {
  const janela = document.getElementById('signup-invite-reauth');
  expect(janela.open).toBe(true);
  expect(document.activeElement.id).toBe('signup-invite-password');
  $('#signup-invite-password').val(senha);
  clicar('[data-convite-confirmar]');
  await assentar();
}

describe('convite por link no Ambiente', () => {
  it('mostra a prévia, pede a senha, gera e só então exibe o link', async () => {
    const t = await iniciar();
    expect($('#signup-invite-generate').text()).toBe(t['signup-invite-generate']);
    expect($('#signup-invite-revoke').prop('hidden')).toBe(true);
    expect($('#signup-invite-result').prop('hidden')).toBe(true);
    const ajax = servidor({
      'convite-previa': [{ expira_em_texto: '22/12/2026 10:00 (UTC)', perfil_nome: 'Consumidores', perfil_valido: true }],
      'convite-gerar': [erro(403, 'REAUTH_REQUIRED'), dados({ url: URL_CONVITE })],
    });

    clicar('#signup-invite-generate');
    await assentar();
    const [mensagem, opc] = confirmar.mock.calls[0];
    expect(mensagem).toContain('22/12/2026 10:00 (UTC)');
    expect(mensagem).toContain('Consumidores');
    expect(mensagem).toContain(t['signup-invite-preview-forward']);
    expect(mensagem).not.toContain(t['signup-invite-preview-replace']);
    expect(opc.titulo).toBe(t['signup-invite-confirm-generate']);

    await digitarSenha('senha-sintetica');
    expect(opcoes(ajax)).toEqual(['convite-previa', 'convite-gerar', 'convite-gerar']);
    expect(ajax.mock.calls[1][0].data).toMatchObject({ prazo: '24h', geracao_esperada: '0' });
    expect(ajax.mock.calls[1][0].data.reautenticacao_senha).toBeUndefined();
    expect(ajax.mock.calls[2][0].data.reautenticacao_senha).toBe('senha-sintetica');
    expect(ajax.mock.calls[2][0].type).toBe('POST');
    expect($('#signup-invite-password').val()).toBe('');
    expect($('#signup-invite-url').val()).toBe(URL_CONVITE);
    expect($('#signup-invite-result').prop('hidden')).toBe(false);
    expect(document.activeElement.id).toBe('signup-invite-url');
    expect($('#signup-invite-state').text()).toBe('Em vigor');
    expect($('#signup-invite').attr('data-generation')).toBe('1');
    expect($('#signup-invite-generate').text()).toBe(t['signup-invite-replace']);
    expect($('#signup-invite-revoke').prop('hidden')).toBe(false);
  });

  it('clique duplo não gera dois', async () => {
    await iniciar();
    const ajax = servidor({
      'convite-previa': [{ expira_em_texto: 'x', perfil_nome: 'p', perfil_valido: true }],
      'convite-gerar': [dados({ url: URL_CONVITE })],
    });
    clicar('#signup-invite-generate');
    clicar('#signup-invite-generate');
    expect($('#signup-invite-generate').attr('aria-disabled')).toBe('true');
    await assentar();
    expect(opcoes(ajax)).toEqual(['convite-previa', 'convite-gerar']);
    expect($('#signup-invite-generate').attr('aria-disabled')).toBe('false');
  });

  it('cancelar a prévia ou a senha não altera nada; Enter na senha não envia o formulário', async () => {
    await iniciar();
    const ajax = servidor({
      'convite-previa': [
        { expira_em_texto: 'x', perfil_nome: 'p', perfil_valido: true },
        { expira_em_texto: 'x', perfil_nome: 'p', perfil_valido: true },
      ],
      'convite-gerar': [erro(403, 'REAUTH_REQUIRED')],
    });
    confirmar.mockResolvedValueOnce(false);
    clicar('#signup-invite-generate');
    await assentar();
    expect(opcoes(ajax)).toEqual(['convite-previa']);

    clicar('#signup-invite-generate');
    await assentar();
    const enter = new window.KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true });
    document.getElementById('signup-invite-password').dispatchEvent(enter);
    expect(enter.defaultPrevented).toBe(true);
    clicar('[data-convite-cancelar]');
    await assentar();
    expect(document.getElementById('signup-invite-reauth').open).toBe(false);
    expect(opcoes(ajax)).toEqual(['convite-previa', 'convite-previa', 'convite-gerar']);
    expect($('#signup-invite-result').prop('hidden')).toBe(true);
    expect($('#signup-invite-generate').attr('aria-disabled')).toBe('false');
  });

  it('senha errada pergunta de novo com o erro; bloqueio leva ao login', async () => {
    await iniciar();
    const abrir = vi.spyOn(window, 'open').mockImplementation(() => null);
    const alerta = vi.fn().mockResolvedValue(undefined);
    window.c2fControles.dialogo.alerta = alerta;
    servidor({
      'convite-previa': [{ expira_em_texto: 'x', perfil_nome: 'p', perfil_valido: true }],
      'convite-gerar': [erro(403, 'REAUTH_REQUIRED'), erro(403, 'REAUTH_INVALID', 'senha errada'), erro(403, 'REAUTH_BLOCKED', 'bloqueado')],
    });
    clicar('#signup-invite-generate');
    await assentar();
    await digitarSenha('a');
    expect($('#signup-invite-reauth-error').text()).toBe('senha errada');
    expect($('#signup-invite-reauth-error').prop('hidden')).toBe(false);
    await digitarSenha('b');
    expect(alerta).toHaveBeenCalledWith('bloqueado');
    expect(abrir).toHaveBeenCalledWith('/signin/', '_self');
  });

  it('trocar explica o efeito; conflito recarrega a situação e não mostra link', async () => {
    const t = await iniciar({ estado: 'ativo', publico: true });
    expect($('#signup-invite-public-note').prop('hidden')).toBe(false);
    const ajax = servidor({
      'convite-previa': [{ expira_em_texto: 'x', perfil_nome: 'p', perfil_valido: true }],
      'convite-gerar': [erro(409, 'CONVITE_CONFLITO', 'mudou em outra tela')],
      'convite-estado': [dados({ geracao: 5, estado: 'revogado', estado_texto: 'Revogado' })],
    });
    clicar('#signup-invite-generate');
    await assentar();
    expect(confirmar.mock.calls[0][0]).toContain(t['signup-invite-preview-replace']);
    expect(confirmar.mock.calls[0][0]).toContain(t['signup-invite-public-open-note']);
    expect(confirmar.mock.calls[0][1].perigo).toBe(true);
    expect(opcoes(ajax)).toEqual(['convite-previa', 'convite-gerar', 'convite-estado']);
    expect($('#signup-invite').attr('data-generation')).toBe('5');
    expect($('#signup-invite-state').text()).toBe('Revogado');
    expect($('#signup-invite-revoke').prop('hidden')).toBe(true);
    expect($('#signup-invite-message').text()).toBe('mudou em outra tela');
    expect($('#signup-invite-message').attr('role')).toBe('alert');
    expect(document.activeElement.id).toBe('signup-invite-message');
    expect($('#signup-invite-url').val()).toBe('');
  });

  it.each([
    ['revogação explica formulários abertos e contas criadas', 'pt-br'],
    ['revocation explains open forms and existing accounts', 'en'],
  ])('%s', async (_, idioma) => {
    const t = await iniciar({ estado: 'expirado', idioma });
    const ajax = servidor({ 'convite-revogar': [dados({ estado: 'revogado', estado_texto: 'R', geracao: 2 })] });
    clicar('#signup-invite-revoke');
    await assentar();
    expect(confirmar.mock.calls[0][0]).toBe(t['signup-invite-revoke-confirm']);
    expect(ajax.mock.calls[0][0].data).toMatchObject({ geracao_esperada: '1' });
    expect($('#signup-invite-message').text()).toBe(t['signup-invite-revoked']);
    expect($('#signup-invite-generate').text()).toBe(t['signup-invite-generate']);
  });

  it.each([[503, 'CONVITE_INDISPONIVEL'], [403, 'FORBIDDEN'], [409, 'CONVITE_PERFIL_INELEGIVEL']])(
    'erro %i mostra a mensagem do servidor', async (http, code) => {
      await iniciar({ estado: 'ativo' });
      servidor({ 'convite-revogar': [erro(http, code, 'mensagem do servidor')] });
      clicar('#signup-invite-revoke');
      await assentar();
      expect($('#signup-invite-message').text()).toBe('mensagem do servidor');
      expect($('#signup-invite').attr('data-state')).toBe('ativo');
    });

  it('resposta sem JSON não declara sucesso e relê a situação', async () => {
    const t = await iniciar({ estado: 'ativo' });
    servidor({ 'convite-revogar': [{ http: 500, texto: '<html>' }], 'convite-estado': [dados()] });
    clicar('#signup-invite-revoke');
    await assentar();
    expect($('#signup-invite-message').text()).toBe(t['signup-invite-error-network']);
  });

  it('copia com confirmação anunciada e o link some ao sair da seção e da página', async () => {
    const t = await iniciar();
    const escrever = vi.fn().mockResolvedValue(undefined);
    Object.defineProperty(window.navigator, 'clipboard', { configurable: true, value: { writeText: escrever } });
    servidor({
      'convite-previa': [{ expira_em_texto: 'x', perfil_nome: 'p', perfil_valido: true }, { expira_em_texto: 'x', perfil_nome: 'p', perfil_valido: true }],
      'convite-gerar': [dados({ url: URL_CONVITE }), dados({ url: URL_CONVITE, geracao: 2 })],
    });
    const gerar = async () => { clicar('#signup-invite-generate'); await assentar(); };

    await gerar();
    clicar('#signup-invite-copy');
    await assentar();
    expect(escrever).toHaveBeenCalledWith(URL_CONVITE);
    expect($('#signup-invite-copy-status').text()).toBe(t['signup-invite-copied']);
    expect($('#signup-invite-copy-status').attr('aria-live')).toBe('polite');
    clicar('[data-tab="usuario"]');
    expect($('#signup-invite-url').val()).toBe(URL_CONVITE);
    clicar('[data-tab="site"]');
    expect($('#signup-invite-url').val()).toBe('');
    expect($('#signup-invite-result').prop('hidden')).toBe(true);

    await gerar();
    window.dispatchEvent(new window.Event('pagehide'));
    expect($('#signup-invite-url').val()).toBe('');
  });

  it('perfil inelegível na prévia impede gerar', async () => {
    const t = await iniciar();
    const ajax = servidor({ 'convite-previa': [{ expira_em_texto: 'x', perfil_nome: '', perfil_valido: false }] });
    clicar('#signup-invite-generate');
    await assentar();
    expect(confirmar).not.toHaveBeenCalled();
    expect(opcoes(ajax)).toEqual(['convite-previa']);
    expect($('#signup-invite-profile-note').prop('hidden')).toBe(false);
    expect($('#signup-invite-message').text()).toBe(t['signup-invite-error-profile']);
  });
});
