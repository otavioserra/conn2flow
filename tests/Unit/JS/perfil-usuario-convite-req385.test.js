import { readFileSync } from 'node:fs';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

// REQ-385 (BATCH-395): página signup-invite/ — o segredo do fragmento sai da URL antes de qualquer pedido.
const root = 'gestor/modulos/perfil-usuario';
const jquery = readFileSync('gestor/assets/vendor/jquery/3.7.1/jquery.min.js', 'utf8');
const $ = new Function('module', 'exports', jquery + '\nreturn module.exports;')({ exports: {} }, {});
const script = readFileSync(root + '/perfil-usuario.js', 'utf8');
const SEGREDO = 'segredo-sintetico-req385';

function montar(idioma = 'pt-br') {
  const html = readFileSync(`${root}/resources/${idioma}/pages/cadastro-convite/cadastro-convite.html`, 'utf8');
  // Como o servidor faz sem convite vigente: o formulário sai e a orientação fica.
  document.body.innerHTML = html.match(/<div class="space-y-4" data-convite-orientacao>[\s\S]*<!-- convite-orientacao > -->/)[0];
}

async function assentar() {
  for (let i = 0; i < 12; i++) await new Promise((resolve) => setTimeout(resolve, 0));
}

async function carregar(opcao = 'cadastro-convite', csrf = 'token-da-pagina') {
  window.gestor = { moduloOpcao: opcao, ...(csrf ? { csrfToken: csrf } : {}) };
  vi.spyOn(window, 'addEventListener').mockImplementation((tipo, f, o) => {
    if (tipo === 'hashchange') ouvintes.push(f);
    registrar(tipo, f, o);
  });
  new Function('$', 'gestor', script)($, window.gestor);
  await assentar();
}

const bloco = (estado) => document.querySelector(`[data-convite-estado="${estado}"]`);
const resposta = (corpo) => Promise.resolve({ json: () => Promise.resolve(corpo) });
let trocarEndereco;
let buscar;
let ouvintes = [];
const registrar = window.addEventListener.bind(window);

// Cada teste é uma "aba" nova: os ouvintes de `hashchange` do anterior saem.
afterEach(() => {
  ouvintes.forEach((f) => window.removeEventListener('hashchange', f));
  ouvintes = [];
});

beforeEach(() => {
  vi.restoreAllMocks();
  window.location.href = 'https://exemplo.invalid/signup-invite/';
  trocarEndereco = vi.spyOn(window.location, 'replace').mockImplementation(() => {});
  buscar = vi.spyOn(window, 'fetch').mockImplementation(() => new Promise(() => {}));
  window.localStorage.clear();
  delete window.c2fConviteFragmento;
  window.sessionStorage.clear();
});

describe('troca do convite', () => {
  it('limpa a URL antes de pedir a troca e não deixa o segredo em DOM, storage, console ou dataLayer', async () => {
    montar();
    window.location.hash = '#c=' + SEGREDO;
    window.dataLayer = [];
    const console_ = ['log', 'info', 'warn', 'error', 'debug'].map((m) => vi.spyOn(console, m));
    const ordem = [];
    const substituir = window.history.replaceState.bind(window.history);
    vi.spyOn(window.history, 'replaceState').mockImplementation((...a) => { ordem.push('limpar'); substituir(...a); });
    buscar.mockImplementation((url, o) => {
      ordem.push('pedir');
      expect(window.location.hash).toBe('');
      expect(url).toBe('/signup-invite/');
      expect(o.method).toBe('POST');
      expect(Object.fromEntries(o.body)).toEqual({ ajax: 'sim', ajaxOpcao: 'convite-trocar', convite: SEGREDO });
      return resposta({ status: 'Ok' });
    });

    await carregar();

    expect(ordem).toEqual(['limpar', 'pedir']);
    expect(trocarEndereco).toHaveBeenCalledWith('/signup-invite/');
    expect(document.documentElement.outerHTML).not.toContain(SEGREDO);
    expect(JSON.stringify([window.localStorage, window.sessionStorage, window.dataLayer, window.history.state])).not.toContain(SEGREDO);
    console_.forEach((c) => expect(c).not.toHaveBeenCalled());
  });

  it('mostra "verificando" enquanto troca', async () => {
    montar();
    window.location.hash = '#c=' + SEGREDO;
    await carregar();
    expect(bloco('trocando').hidden).toBe(false);
    expect(bloco('invalido').hidden).toBe(true);
  });

  it.each(['pt-br', 'en'])('%s: recusa mostra a mensagem única, com login e foco no título', async (idioma) => {
    montar(idioma);
    window.location.hash = '#c=' + SEGREDO;
    buscar.mockImplementation(() => resposta({ status: 'error', code: 'CONVITE_INVALIDO', message: 'x' }));
    await carregar();
    expect(bloco('invalido').hidden).toBe(false);
    expect(bloco('trocando').hidden).toBe(true);
    expect(document.querySelector('[data-convite-rede]').hidden).toBe(true);
    expect(document.activeElement).toBe(bloco('invalido').querySelector('h2'));
    expect(document.querySelector('a[href$="signin/"]')).not.toBeNull();
    expect(document.querySelectorAll('a')).toHaveLength(1);
    expect(trocarEndereco).not.toHaveBeenCalled();
  });

  it('falha de rede pede para abrir o link de novo', async () => {
    montar();
    window.location.hash = '#c=' + SEGREDO;
    buscar.mockImplementation(() => Promise.reject(new Error('rede')));
    await carregar();
    expect(bloco('invalido').hidden).toBe(false);
    expect(document.querySelector('[data-convite-rede]').hidden).toBe(false);
  });

  it('sem fragmento mostra convite não válido sem pedir nada nem roubar o foco', async () => {
    montar();
    await carregar();
    expect(bloco('invalido').hidden).toBe(false);
    expect(buscar).not.toHaveBeenCalled();
    expect(document.activeElement).toBe(document.body);
  });

  it('link novo colado na mesma aba também é limpo e trocado', async () => {
    montar();
    await carregar();
    buscar.mockImplementation(() => resposta({ status: 'Ok' }));
    window.location.hash = '#c=' + SEGREDO;
    window.dispatchEvent(new window.Event('hashchange'));
    expect(window.location.hash).toBe('');
    await assentar();
    expect(trocarEndereco).toHaveBeenCalled();
  });

  it('usa o segredo entregue pelo script do servidor, que já limpou a URL', async () => {
    montar();
    const entregar = vi.fn().mockReturnValueOnce(SEGREDO).mockReturnValue(null);
    window.c2fConviteFragmento = entregar;
    buscar.mockImplementation(() => resposta({ status: 'Ok' }));
    await carregar();
    expect(Object.fromEntries(buscar.mock.calls[0][1].body).convite).toBe(SEGREDO);
    expect(trocarEndereco).toHaveBeenCalled();
    expect(buscar).toHaveBeenCalledTimes(1);
  });

  it('troca mesmo quando a página abre com o formulário', async () => {
    document.body.innerHTML = '<form id="_gestor-form-signup"><input type="hidden" name="_csrf_token" value="do-formulario"></form>';
    window.c2fConviteFragmento = vi.fn().mockReturnValueOnce(SEGREDO).mockReturnValue(null);
    buscar.mockImplementation(() => resposta({ status: 'Ok' }));
    await carregar('cadastro-convite', '');
    expect(buscar).toHaveBeenCalledTimes(1);
    expect(buscar.mock.calls[0][1].headers['X-CSRF-Token']).toBe('do-formulario');
    expect(trocarEndereco).toHaveBeenCalled();
  });

  it('a célula de conta conectada tem saída e painel nos dois idiomas', () => {
    for (const idioma of ['pt-br', 'en']) {
      const html = readFileSync(`${root}/resources/${idioma}/pages/cadastro-convite/cadastro-convite.html`, 'utf8');
      const celula = html.match(/<!-- convite-conectado < -->([\s\S]*?)<!-- convite-conectado > -->/)[1];
      expect(celula).toContain('@[[pagina#url-raiz]]@signout/');
      expect(celula).toContain('@[[pagina#url-raiz]]@dashboard/');
      expect(celula).toContain('signup-invite-connected-title');
    }
  });

  it('não toca no fragmento das outras telas do módulo', async () => {
    window.location.hash = '#c=outra';
    await carregar('signin');
    expect(window.location.hash).toBe('#c=outra');
    expect(buscar).not.toHaveBeenCalled();
  });

  it('a orientação sem JavaScript existe nos dois idiomas e nada carrega de fora', () => {
    for (const idioma of ['pt-br', 'en']) {
      const html = readFileSync(`${root}/resources/${idioma}/pages/cadastro-convite/cadastro-convite.html`, 'utf8');
      expect(html).toContain('<noscript>');
      expect(html).toContain('signup-invite-noscript');
      expect(html).not.toMatch(/(src|href)="(https?:)?\/\//);
      expect(html).not.toContain('plano');
      expect(html).not.toContain('cadastro-fechado');
    }
  });
});
