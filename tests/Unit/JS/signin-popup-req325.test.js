import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import vm from 'node:vm';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { installJQueryStub } from './helpers/jquery-stub.js';

// REQ-325: login social do iframe distribuído numa popup do Central.
const fechamento = readFileSync(resolve(process.cwd(), 'gestor/assets/global/distributed-popup.js'), 'utf8');
const perfil = readFileSync(resolve(process.cwd(), 'gestor/modulos/perfil-usuario/perfil-usuario.js'), 'utf8');
const central = 'https://central.example';
const contexto = '/_distributed/run/' + 'c'.repeat(64) + '/';
const concluir = contexto + 'signin/?distributed_oauth=done';

describe('Popup: página de fechamento', () => {
  function rodar({ destino = concluir, opener, origem = central } = {}) {
    const close = vi.fn();
    const janela = { opener, close, location: { href: origem + '/oauth-callback/', origin: origem } };
    vm.runInNewContext(fechamento, {
      URL,
      window: janela,
      document: { currentScript: { dataset: { distributedPopupDone: destino } } },
    });
    return { close };
  }

  it('avisa só a janela que abriu, com destino exato na mesma origem, e fecha', () => {
    const postMessage = vi.fn();
    const { close } = rodar({ opener: { closed: false, postMessage } });
    expect(postMessage).toHaveBeenCalledWith({ type: 'c2f:distributed-oauth-done', redirectUrl: concluir }, central);
    expect(close).toHaveBeenCalledTimes(1);
  });

  it('não anuncia endereço de outra origem', () => {
    const postMessage = vi.fn();
    const { close } = rodar({ destino: 'https://evil.example/x', opener: { closed: false, postMessage } });
    expect(postMessage).not.toHaveBeenCalled();
    expect(close).not.toHaveBeenCalled();
  });

  it('sem opener (cortado pelo provedor) fica aberta com o link de continuar', () => {
    const { close } = rodar({ opener: null });
    expect(close).not.toHaveBeenCalled();
  });
});

describe('Iframe: botões sociais em popup', () => {
  afterEach(() => {
    vi.restoreAllMocks();
    vi.useRealTimers();
    document.body.innerHTML = '';
  });

  const origem = () => window.location.origin;

  function montar() {
    installJQueryStub();
    document.body.innerHTML = `<div class="login-social" data-distributed-popup-status="${contexto}signin/?distributed_oauth=status"
        data-distributed-popup-done="${concluir}">
      <a href="${contexto}signin/?distributed_oauth=start&amp;provider=google" data-distributed-popup="1" data-login-social="google"><span>Google</span></a>
      <p data-distributed-popup-aviso hidden>Bloqueada <a href="#" data-distributed-popup-link>Nova aba</a></p>
    </div>`;
    vm.runInThisContext(perfil, { filename: 'perfil-usuario.js' });
    const assign = vi.fn();
    const controle = window.perfilUsuarioSocialPopup;
    return { assign, controle };
  }

  function respostas(mapa) {
    window.fetch = vi.fn((url) => {
      const chave = Object.keys(mapa).find((k) => url.includes(k));
      return Promise.resolve({ ok: true, json: () => Promise.resolve(mapa[chave]) });
    });
  }

  const espera = () => new Promise((r) => setTimeout(r, 0));

  it('abre a popup no clique e leva a janela ao endereço de uso único do Central', async () => {
    montar();
    const popup = { closed: false, location: { href: 'about:blank' }, focus: vi.fn(), close: vi.fn() };
    const open = vi.spyOn(window, 'open').mockReturnValue(popup);
    respostas({ 'distributed_oauth=start': { url: '/social-login/?provider=google&distributed_popup=' + 'f'.repeat(64) } });
    document.querySelector('[data-login-social] span').click();
    expect(open).toHaveBeenCalledWith('', 'c2f_social_login', expect.stringMatching(/^popup=yes,width=520,height=680,left=\d+,top=\d+$/));
    await espera(); await espera();
    expect(window.fetch.mock.calls[0][0]).toBe(origem() + contexto + 'signin/?distributed_oauth=start&provider=google');
    expect(popup.location.href).toBe(origem() + '/social-login/?provider=google&distributed_popup=' + 'f'.repeat(64));
    expect(document.querySelector('[data-distributed-popup-aviso]').hidden).toBe(true);
  });

  it('popup bloqueada: mostra o aviso com o link para nova aba', async () => {
    montar();
    vi.spyOn(window, 'open').mockReturnValue(null);
    respostas({ 'distributed_oauth=start': { url: '/social-login/?provider=google&distributed_popup=1' } });
    document.querySelector('[data-login-social]').click();
    await espera(); await espera();
    const aviso = document.querySelector('[data-distributed-popup-aviso]');
    expect(aviso.hidden).toBe(false);
    expect(aviso.querySelector('a').getAttribute('href')).toBe(origem() + '/social-login/?provider=google&distributed_popup=1');
  });

  it('nunca leva a popup a outra origem', async () => {
    montar();
    const popup = { closed: false, location: { href: 'about:blank' }, close: vi.fn() };
    vi.spyOn(window, 'open').mockReturnValue(popup);
    respostas({ 'distributed_oauth=start': { url: 'https://evil.example/social-login/' } });
    document.querySelector('[data-login-social]').click();
    await espera(); await espera();
    expect(popup.location.href).toBe('about:blank');
    expect(popup.close).toHaveBeenCalled();
  });

  it('aceita a mensagem só da mesma origem, do tipo exato e com o endereço de conclusão deste iframe', () => {
    montar();
    const ir = vi.fn();
    const original = window.location.assign;
    try {
      Object.defineProperty(window.location, 'assign', { configurable: true, value: ir });
    } catch (e) {
      vi.spyOn(window.location, 'assign').mockImplementation(ir);
    }
    const enviar = (origin, data) => window.dispatchEvent(new MessageEvent('message', { origin, data }));
    enviar('https://evil.example', { type: 'c2f:distributed-oauth-done', redirectUrl: concluir });
    enviar(origem(), { type: 'outro', redirectUrl: concluir });
    enviar(origem(), { type: 'c2f:distributed-oauth-done', redirectUrl: 'https://evil.example' + concluir });
    enviar(origem(), { type: 'c2f:distributed-oauth-done', redirectUrl: contexto + 'dashboard/' });
    expect(ir).not.toHaveBeenCalled();
    enviar(origem(), { type: 'c2f:distributed-oauth-done', redirectUrl: concluir });
    expect(ir).toHaveBeenCalledWith(origem() + concluir);
    try { Object.defineProperty(window.location, 'assign', { configurable: true, value: original }); } catch (e) { /* restaurado pelo restoreAllMocks */ }
  });

  it('sem mensagem (opener cortado), descobre o resultado consultando o próprio servidor a cada 2 s', async () => {
    montar();
    vi.spyOn(window, 'open').mockReturnValue(null);
    const intervalo = vi.spyOn(window, 'setInterval').mockReturnValue(7);
    const ir = vi.fn();
    try { Object.defineProperty(window.location, 'assign', { configurable: true, value: ir }); } catch (e) { vi.spyOn(window.location, 'assign').mockImplementation(ir); }
    respostas({ 'distributed_oauth=start': { url: '/social-login/?provider=google&distributed_popup=1' }, 'distributed_oauth=status': { pronto: false } });
    document.querySelector('[data-login-social]').click();
    await espera(); await espera();
    expect(intervalo).toHaveBeenCalledWith(expect.any(Function), 2000);
    const consultar = intervalo.mock.calls[0][0];
    await consultar();
    expect(ir).not.toHaveBeenCalled();
    respostas({ 'distributed_oauth=status': { pronto: true } });
    await consultar();
    expect(window.fetch.mock.calls[0][0]).toBe(origem() + contexto + 'signin/?distributed_oauth=status');
    expect(ir).toHaveBeenCalledWith(origem() + concluir);
  });

  it('fora do iframe (sem os atributos) não intercepta os botões', () => {
    installJQueryStub();
    document.body.innerHTML = '<div class="login-social"><a href="/social-login/?provider=google" data-login-social="google">G</a></div>';
    vm.runInThisContext(perfil, { filename: 'perfil-usuario.js' });
    const open = vi.spyOn(window, 'open');
    expect(window.perfilUsuarioSocialPopup.iniciar(document)).toBeNull();
    const evento = new MouseEvent('click', { bubbles: true, cancelable: true });
    document.querySelector('a').dispatchEvent(evento);
    expect(open).not.toHaveBeenCalled();
  });
});
