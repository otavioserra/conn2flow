import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { beforeEach, describe, expect, it, vi } from 'vitest';

// REQ-391 (BATCH-401): perfis da API no Ambiente. O HTML da lista vem do próprio PHP da tela; o pedido leva só o que mudou.
const root = 'gestor/modulos/admin-environment';
const jquery = readFileSync('gestor/assets/vendor/jquery/3.7.1/jquery.min.js', 'utf8');
const $ = new Function('module', 'exports', jquery + '\nreturn module.exports;')({ exports: {} }, {});
const script = readFileSync(root + '/admin-environment.js', 'utf8');
const php = readFileSync(root + '/admin-environment.php', 'utf8').replaceAll('\r\n', '\n');

const funcoes = ['equivalentes', 'eficaz', 'grupos', 'html'].map((nome) => php.match(new RegExp(`function admin_environment_api_perfis_${nome}\\([\\s\\S]*?\\n}\\n`))[0]).join('\n');
const LINHAS = `[[1,'administradores','Administrators','en'],[2,'consumidores','Consumers','en'],[3,'administradores','Administradores','pt-br'],[4,'consumidores','Consumidores','pt-br']]`;
function lista(gravados, idioma) {
  return execFileSync('php', ['-r', `${funcoes}
    $l = array_map(fn($p) => ['id_usuarios_perfis'=>$p[0],'id'=>$p[1],'nome'=>$p[2],'language'=>$p[3],'status'=>'A','id_usuarios_dono'=>null], ${LINHAS});
    echo admin_environment_api_perfis_html($l, ${JSON.stringify(gravados)}, '${idioma}', []);`], { encoding: 'utf8' });
}

async function iniciar(gravados, idioma = 'pt-br', extra = '') {
  document.body.innerHTML = `<div id="auth-api-profiles">${lista(gravados, idioma)}</div><button type="button" id="btn-salvar">Salvar</button><div id="status-message"></div>${extra}`;
  new Function('$', 'gestor', script)($, { moduloId: 'admin-environment', raiz: '/' });
  await new Promise((resolve) => $(resolve));
}
const chave = (valor, classe = 'auth-api-profile') => document.querySelector(`input.${classe}[value="${valor}"]`);
const perfis = (pedido) => Object.fromEntries(Object.entries(pedido).filter(([nome]) => nome.startsWith('auth_api')));

function salvar(resposta = { status: 'success', message: 'ok' }) {
  let pedido;
  vi.spyOn($, 'ajax').mockImplementation((o) => { pedido = o.data; o.success(resposta); });
  $('#btn-salvar').trigger('click');
  return perfis(pedido);
}

beforeEach(() => vi.restoreAllMocks());

describe('perfis da API no pedido do Salvar', () => {
  it.each([['pt-br', '3'], ['en', '1']])('sem mexer, nada vai no pedido e o perfil aparece marcado (%s)', async (idioma, valor) => {
    await iniciar(['1', '99'], idioma);
    expect(chave(valor).checked).toBe(true);
    expect(chave('99').checked).toBe(true);
    expect(salvar()).toEqual({});
    // Marcar e desmarcar de volta também não é mudança.
    chave(valor).click();
    chave(valor).click();
    expect(salvar()).toEqual({});
  });

  it('marcar, desmarcar e completar vão separados; desmarcar o perfil desliga a chave que completa', async () => {
    await iniciar(['1']);
    chave('4').click();
    chave('3', 'auth-api-profile-missing').click();
    expect(salvar()).toEqual({ auth_api_profiles_add: '3,4' });
    chave('3').click();
    expect(chave('3', 'auth-api-profile-missing').checked).toBe(false);
    expect(chave('3', 'auth-api-profile-missing').disabled).toBe(true);
    expect(salvar()).toEqual({ auth_api_profiles_add: '4', auth_api_profiles_remove: '3' });
  });

  it('depois de salvar a lista vem do servidor e o próximo Salvar não repete a mudança; na recusa a escolha fica', async () => {
    await iniciar(['1']);
    chave('4').click();
    expect(salvar({ status: 'error', message: 'não' })).toEqual({ auth_api_profiles_add: '4' });
    expect(chave('4').checked).toBe(true);
    expect(salvar({ status: 'success', message: 'ok', apiProfiles: lista(['1', '2', '4'], 'pt-br') })).toEqual({ auth_api_profiles_add: '4' });
    expect(chave('4').checked).toBe(true);
    expect(salvar()).toEqual({});
    chave('4').click();
    expect(salvar()).toEqual({ auth_api_profiles_remove: '4' });
  });

  // REQ-404
  it('a mudança leva a versão que a tela mostrou; sem mudança, nada vai', async () => {
    await iniciar(['1']);
    const marca = (v) => `<span hidden data-api-profiles-version="${v}"></span>`;
    document.getElementById('auth-api-profiles').insertAdjacentHTML('afterbegin', marca('v1'));
    expect(salvar()).toEqual({});
    chave('4').click();
    expect(salvar({ status: 'success', message: 'ok', apiProfiles: marca('v2') + lista(['1', '2', '4'], 'pt-br') }))
      .toEqual({ auth_api_profiles_add: '4', auth_api_profiles_version: 'v1' });
    chave('4').click();
    expect(salvar()).toEqual({ auth_api_profiles_remove: '4', auth_api_profiles_version: 'v2' });
  });

  it('o pedido de senha explica que a mudança é de publicação', async () => {
    await iniciar(['1'], 'pt-br', `<div id="admin-environment-textos" data-api-authority-reauth-reason="PUBLICAÇÃO" data-secrets-reauth-reason-smtp="SMTP"></div>
      <dialog id="signup-invite-reauth"><p id="signup-invite-reauth-reason" hidden></p><p id="signup-invite-reauth-error" hidden></p><input id="signup-invite-password"></dialog>`);
    document.getElementById('signup-invite-reauth').showModal = () => {};
    chave('4').click();
    vi.spyOn($, 'ajax').mockImplementation((o) => o.error({ status: 403, responseJSON: { code: 'REAUTH_REQUIRED', message: 'x' } }));
    $('#btn-salvar').trigger('click');
    expect(document.getElementById('signup-invite-reauth-reason').textContent).toBe('PUBLICAÇÃO');
  });
});
