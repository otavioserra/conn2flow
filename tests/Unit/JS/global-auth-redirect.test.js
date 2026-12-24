import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import vm from 'node:vm';
import { describe, expect, it, vi } from 'vitest';

function carregarInterceptadores(fetchImpl = vi.fn()) {
  const arquivo = readFileSync(resolve(process.cwd(), 'gestor/assets/global/global.js'), 'utf8');
  const fimIife = arquivo.search(/\r?\n\r?\n\$\(document\)\.ready/);
  const codigo = arquivo.slice(0, fimIife);
  const assign = vi.fn();
  let ajaxError;

  function jquery() {
    return {
      ajaxError(callback) {
        ajaxError = callback;
      },
      // req-109: o global.js passou a registrar um handler delegado de `submit` no document para
      // cobrir formulários submetidos por código (`$(form).submit()` não dispara evento nativo).
      on: vi.fn()
    };
  }
  jquery.ajaxPrefilter = vi.fn();

  const windowFake = {
    gestor: { raiz: '/conn2flow-site/' },
    jQuery: jquery,
    fetch: fetchImpl,
    location: {
      href: 'http://localhost/conn2flow-site/admin-atualizacoes/',
      origin: 'http://localhost',
      assign
    }
  };
  const documentFake = {
    querySelector: vi.fn(() => null),
    addEventListener: vi.fn()
  };

  vm.runInNewContext(codigo, {
    window: windowFake,
    document: documentFake,
    gestor: windowFake.gestor,
    Headers, setTimeout, clearTimeout,
    URL
  }, { filename: 'global.js' });

  return { windowFake, assign, obterAjaxError: () => ajaxError };
}

describe('global.js - expiracao de autenticacao durante AJAX', () => {
  it('redireciona uma resposta jQuery marcada como AUTH_REQUIRED', () => {
    const contexto = carregarInterceptadores();
    contexto.obterAjaxError()(null, {
      status: 401,
      responseJSON: { code: 'AUTH_REQUIRED', redirect: 'signin/' },
      getResponseHeader: vi.fn(() => '/conn2flow-site/signin/')
    });

    expect(contexto.assign).toHaveBeenCalledOnce();
    expect(contexto.assign).toHaveBeenCalledWith('http://localhost/conn2flow-site/signin/');
  });

  it('nao redireciona 401 comum de falta de permissao', () => {
    const contexto = carregarInterceptadores();
    contexto.obterAjaxError()(null, {
      status: 401,
      responseJSON: { redirect: 'dashboard/' },
      getResponseHeader: vi.fn(() => null)
    });

    expect(contexto.assign).not.toHaveBeenCalled();
  });

  it('redireciona fetch quando o backend sinaliza sessao expirada', async () => {
    const resposta = {
      status: 401,
      headers: { get: vi.fn(() => '/conn2flow-site/signin/') }
    };
    const fetchImpl = vi.fn(async () => resposta);
    const contexto = carregarInterceptadores(fetchImpl);

    await contexto.windowFake.fetch('/conn2flow-site/admin-atualizacoes/', { method: 'POST' });

    expect(contexto.assign).toHaveBeenCalledWith('http://localhost/conn2flow-site/signin/');
  });

  // REQ-377: sessão de administrador sem o segundo fator. Os outros 403 continuam com quem chamou.
  const PENDENTE = { error: 403, code: 'SEGUNDO_FATOR_PENDENTE', redirect: 'signin-2fa/' };
  const DESTINO = '/conn2flow-site/signin-2fa/';
  const casos403 = [
    ['segundo fator pendente', PENDENTE, DESTINO, true],
    ['403 comum, mesmo com destino', { error: 403, code: 'ACESSO_NEGADO' }, DESTINO, false],
    ['403 de CSRF sem destino', { code: 'CSRF_INVALID_OR_EXPIRED' }, null, false],
    ['código certo sem o cabeçalho', PENDENTE, null, false]
  ];

  it.each(casos403)('jQuery: %s', (_nome, corpo, destino, segue) => {
    const contexto = carregarInterceptadores();
    contexto.obterAjaxError()(null, { status: 403, responseJSON: corpo, getResponseHeader: vi.fn(() => destino) });
    expect(contexto.assign.mock.calls).toEqual(segue ? [['http://localhost' + DESTINO]] : []);
  });

  it.each(casos403.flatMap((caso) => [['GET', ...caso], ['POST', ...caso]]))('fetch %s: %s', async (method, _nome, corpo, destino, segue) => {
    const resposta = () => new Response(JSON.stringify(corpo), { status: 403, headers: destino ? { 'X-Gestor-Auth-Redirect': destino } : {} });
    const contexto = carregarInterceptadores(vi.fn(async () => resposta()));
    const recebida = await contexto.windowFake.fetch('/conn2flow-site/admin-paginas/', { method });
    await new Promise((pronto) => setTimeout(pronto, 0));

    expect(contexto.assign.mock.calls).toEqual(segue ? [['http://localhost' + DESTINO]] : []);
    expect(await recebida.json()).toEqual(corpo);
  });
});
