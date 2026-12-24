import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import vm from 'node:vm';
import { describe, expect, it, vi } from 'vitest';

/**
 * req-175 (BATCH-180) — renovação silenciosa de CSRF (silent refresh) e retry transparente em
 * `gestor/assets/global/global.js`.
 *
 * O IIFE roda num contexto `vm` isolado, com `window`, `document`, `fetch`, `XMLHttpRequest` e
 * relógio próprios: assim cada teste controla a rede e o tempo sem interferir nos demais.
 */

const CODIGO = (() => {
  const arquivo = readFileSync(resolve(process.cwd(), 'gestor/assets/global/global.js'), 'utf8');
  return arquivo.slice(0, arquivo.search(/\r?\n\r?\n\$\(document\)\.ready/));
})();

const ROTA = '/site/_gestor-csrf-token/';

function json(status, corpo, cabecalhos = {}) {
  return new Response(JSON.stringify(corpo), {
    status,
    headers: Object.assign({ 'Content-Type': 'application/json' }, cabecalhos)
  });
}

const csrf403 = () => json(403, { status: 'error', code: 'CSRF_INVALID_OR_EXPIRED', message: 'Token CSRF inválido ou ausente.' });
const tokenOk = (token = 'tok-novo') => json(200, { status: 'success', token, authenticated: true });

class EventoFalso {
  constructor(type) { this.type = type; }
}

/**
 * Dublê de XHR com a ordem do Chromium no próprio alvo: a de REGISTRO, sem prioridade para captura (o Firefox dá), e o
 * `on<evento>` no lugar em que foi atribuído pela primeira vez. `stopImmediatePropagation()` interrompe o resto.
 * Um dublê que chamava a captura primeiro escondeu, da REQ-175 à REQ-424, que o chamador recebia o 403.
 * A prova no navegador é `tests/E2E/req424-csrf-xhr.spec.js`.
 */
class XhrFalso {
  constructor() {
    this.ouvintes = [];
    this.readyState = 0;
    this.status = 0;
    this.responseType = '';
    this.responseText = '';
    this.cabResp = {};
    this.aberturas = [];
    this.envios = [];
    this.cabecalhos = [];
  }
  open(metodo, url) {
    this.aberturas.push([metodo, url]);
    this.cabecalhos = [];
    this.readyState = 1;
    this.status = 0;
  }
  setRequestHeader(nome, valor) { this.cabecalhos.push([nome, valor]); }
  send(corpo) { this.envios.push({ corpo, cabecalhos: this.cabecalhos.slice() }); }
  getResponseHeader(nome) { return this.cabResp[nome] ?? null; }
  addEventListener(tipo, callback) { this.ouvintes.push({ tipo, chamar: () => callback }); }
  dispatchEvent(evento) {
    let parar = false;
    evento.stopImmediatePropagation = () => { parar = true; };
    for (const { chamar } of this.ouvintes.filter((o) => o.tipo === evento.type)) {
      chamar()?.call(this, evento);
      if (parar) return;
    }
  }
  responder(status, corpo, cabecalhos = {}) {
    this.readyState = 4;
    this.status = status;
    this.responseText = JSON.stringify(corpo);
    this.cabResp = cabecalhos;
    ['readystatechange', 'load', 'loadend'].forEach((tipo) => this.dispatchEvent(new EventoFalso(tipo)));
  }
}

for (const tipo of ['readystatechange', 'load', 'loadend']) {
  const campo = '_on' + tipo;
  Object.defineProperty(XhrFalso.prototype, 'on' + tipo, {
    get() { return this[campo] ?? null; },
    set(callback) {
      if (!(campo in this)) this.ouvintes.push({ tipo, chamar: () => this[campo] });
      this[campo] = callback;
    }
  });
}

function criarMeta(valor) {
  const meta = {
    content: valor,
    getAttribute: () => meta.content,
    setAttribute: (_nome, v) => { meta.content = v; }
  };
  return meta;
}

function criarDocumento(meta, campos = []) {
  const ouvintes = {};
  return {
    visibilityState: 'visible',
    querySelector: (seletor) => (seletor.includes('csrf-token') ? meta : null),
    querySelectorAll: () => campos,
    addEventListener: (tipo, callback) => { (ouvintes[tipo] = ouvintes[tipo] || []).push(callback); },
    ouvintes
  };
}

function carregar({ rede, token = 'tok-velho', pai = null, relogioFalso = null } = {}) {
  const relogio = { agora: 100000 };
  const meta = criarMeta(token);
  const campo = { value: token };
  const documentFake = criarDocumento(meta, [campo]);
  const assign = vi.fn();
  const XhrClasse = class extends XhrFalso { };

  const fetchImpl = vi.fn(async (input, init = {}) => {
    const url = typeof input === 'string' ? input : input.url;
    return rede(url, init);
  });

  const windowFake = {
    gestor: { raiz: '/site/', csrfToken: token },
    fetch: fetchImpl,
    location: {
      href: 'http://localhost/site/admin-paginas/editar/',
      origin: 'http://localhost',
      pathname: '/site/admin-paginas/editar/',
      assign
    }
  };
  windowFake.parent = pai || windowFake;
  windowFake.top = pai || windowFake;

  vm.runInNewContext(CODIGO, {
    window: windowFake,
    document: documentFake,
    gestor: windowFake.gestor,
    XMLHttpRequest: XhrClasse,
    Event: EventoFalso,
    Headers,
    URL,
    URLSearchParams,
    FormData,
    ReadableStream,
    Request,
    Response,
    setTimeout: relogioFalso?.setTimeout ?? setTimeout,
    clearTimeout: relogioFalso?.clearTimeout ?? clearTimeout,
    Date: { now: () => relogio.agora }
  }, { filename: 'global.js' });

  const chamadasRota = () => fetchImpl.mock.calls.filter(([u]) => String(typeof u === 'string' ? u : u.url).startsWith(ROTA));
  const chamadasApp = () => fetchImpl.mock.calls.filter(([u]) => !String(typeof u === 'string' ? u : u.url).startsWith(ROTA));

  return { windowFake, documentFake, meta, campo, assign, fetchImpl, relogio, XhrClasse: windowFake.XMLHttpRequest || XhrClasse, chamadasRota, chamadasApp };
}

const esperar = (ms = 50) => new Promise((r) => setTimeout(r, ms));
const tokenEnviado = (init) => new Headers(init.headers || {}).get('X-CSRF-Token');

describe('global.js - silent refresh em fetch', () => {
  it('403 marcado por cabeçalho renova o token e repete o POST de forma transparente', async () => {
    let tentativas = 0;
    const ctx = carregar({
      rede: (url, init) => {
        if (url.startsWith(ROTA)) return tokenOk();
        tentativas++;
        return tentativas === 1
          ? json(403, { status: 'error' }, { 'X-Gestor-Csrf-Error': 'CSRF_INVALID_OR_EXPIRED' })
          : json(200, { status: 'ok', recebido: tokenEnviado(init) });
      }
    });

    const resposta = await ctx.windowFake.fetch('/site/admin-paginas/salvar/', { method: 'POST' });

    expect(resposta.status).toBe(200);
    expect(await resposta.json()).toEqual({ status: 'ok', recebido: 'tok-novo' });
    expect(ctx.chamadasRota()).toHaveLength(1);
    expect(tokenEnviado(ctx.chamadasApp()[0][1])).toBe('tok-velho');
  });

  it('reconhece o código CSRF_INVALID_OR_EXPIRED no corpo JSON quando falta o cabeçalho', async () => {
    let tentativas = 0;
    const ctx = carregar({
      rede: (url) => (url.startsWith(ROTA) ? tokenOk() : (++tentativas === 1 ? csrf403() : json(200, { ok: true })))
    });

    const resposta = await ctx.windowFake.fetch('/site/x/', { method: 'POST' });

    expect(resposta.status).toBe(200);
    expect(ctx.chamadasRota()).toHaveLength(1);
  });

  it('atualiza meta tag, gestor.csrfToken e campos ocultos com o token renovado', async () => {
    let tentativas = 0;
    const ctx = carregar({
      rede: (url) => (url.startsWith(ROTA) ? tokenOk('tok-renovado') : (++tentativas === 1 ? csrf403() : json(200, {})))
    });

    await ctx.windowFake.fetch('/site/x/', { method: 'POST' });

    expect(ctx.meta.content).toBe('tok-renovado');
    expect(ctx.windowFake.gestor.csrfToken).toBe('tok-renovado');
    expect(ctx.campo.value).toBe('tok-renovado');
    expect(ctx.windowFake.gestorCsrf.token()).toBe('tok-renovado');
  });

  it('403 legítimo de permissão (ACL) volta direto, sem renovação nem retry', async () => {
    const ctx = carregar({
      rede: (url) => (url.startsWith(ROTA) ? tokenOk() : json(403, { error: 403, status: 'error', message: 'Sem permissão' }))
    });

    const resposta = await ctx.windowFake.fetch('/site/x/', { method: 'POST' });

    expect(resposta.status).toBe(403);
    expect(ctx.chamadasRota()).toHaveLength(0);
    expect(ctx.chamadasApp()).toHaveLength(1);
  });

  // REQ-424: até 2 repetições extras, e só com token diferente do que acabou de falhar.
  it('se a sessão devolve o mesmo token depois da repetição, o segundo 403 de CSRF é definitivo', async () => {
    const ctx = carregar({ rede: (url) => (url.startsWith(ROTA) ? tokenOk() : csrf403()) });

    const resposta = await ctx.windowFake.fetch('/site/x/', { method: 'POST' });

    expect(resposta.status).toBe(403);
    expect(ctx.chamadasApp()).toHaveLength(2);
    expect(ctx.chamadasRota()).toHaveLength(2);
  });

  it('REQ-424: cookie trocado entre a renovação e a repetição — repete com o token seguinte', async () => {
    let n = 0;
    const usados = [];
    const ctx = carregar({
      rede: (url, init) => {
        if (url.startsWith(ROTA)) return tokenOk('tok-' + (++n));
        usados.push(new Headers(init.headers).get('X-CSRF-Token'));
        return usados.length < 3 ? csrf403() : json(200, {});
      }
    });

    const resposta = await ctx.windowFake.fetch('/site/x/', { method: 'POST', body: '_csrf_token=tok-velho' });

    expect(resposta.status).toBe(200);
    expect(usados).toEqual(['tok-velho', 'tok-1', 'tok-2']);
    expect(ctx.chamadasApp()[2][1].body).toBe('_csrf_token=tok-2');
  });

  it('REQ-424: tokens sempre novos param no teto de 2 repetições extras', async () => {
    let n = 0;
    const ctx = carregar({ rede: (url) => (url.startsWith(ROTA) ? tokenOk('tok-' + (++n)) : csrf403()) });

    const resposta = await ctx.windowFake.fetch(new Request('http://localhost/site/x/', { method: 'POST', body: 'a=1' }), { method: 'POST' });

    expect(resposta.status).toBe(403);
    expect(ctx.chamadasApp()).toHaveLength(4);
    expect(ctx.chamadasRota()).toHaveLength(3);
  });

  it('REQ-424: 403 sem a marca depois de uma repetição não repete de novo', async () => {
    let n = 0;
    const ctx = carregar({
      rede: (url) => (url.startsWith(ROTA) ? tokenOk('tok-' + (++n)) : (n ? json(403, { message: 'Sem permissão' }) : csrf403()))
    });

    expect((await ctx.windowFake.fetch('/site/x/', { method: 'POST' })).status).toBe(403);
    expect(ctx.chamadasApp()).toHaveLength(2);
    expect(ctx.chamadasRota()).toHaveLength(1);
  });

  it('REQ-424: corpo em stream continua sem repetição', async () => {
    const ctx = carregar({ rede: (url) => (url.startsWith(ROTA) ? tokenOk() : csrf403()) });

    const resposta = await ctx.windowFake.fetch('/site/x/', { method: 'POST', body: new ReadableStream(), duplex: 'half' });

    expect(resposta.status).toBe(403);
    expect(ctx.chamadasApp()).toHaveLength(1);
    expect(ctx.chamadasRota()).toHaveLength(0);
  });

  it('GET não entra em retry (CSRF só protege métodos mutáveis)', async () => {
    const ctx = carregar({ rede: (url) => (url.startsWith(ROTA) ? tokenOk() : csrf403()) });

    const resposta = await ctx.windowFake.fetch('/site/x/');

    expect(resposta.status).toBe(403);
    expect(ctx.chamadasRota()).toHaveLength(0);
  });

  it('atualiza o _csrf_token que viaja no corpo', async () => {
    let tentativas = 0;
    const ctx = carregar({
      rede: (url) => (url.startsWith(ROTA) ? tokenOk() : (++tentativas === 1 ? csrf403() : json(200, {})))
    });

    await ctx.windowFake.fetch('/site/x/', {
      method: 'POST',
      body: new URLSearchParams({ nome: 'a', _csrf_token: 'tok-velho' })
    });

    const corpoRepetido = ctx.chamadasApp()[1][1].body;
    expect(corpoRepetido.get('_csrf_token')).toBe('tok-novo');
    expect(corpoRepetido.get('nome')).toBe('a');
  });

  it('envia o caminho de retorno relativo à raiz para o pós-login', async () => {
    let tentativas = 0;
    const ctx = carregar({
      rede: (url) => (url.startsWith(ROTA) ? tokenOk() : (++tentativas === 1 ? csrf403() : json(200, {})))
    });

    await ctx.windowFake.fetch('/site/x/', { method: 'POST' });

    expect(ctx.chamadasRota()[0][0]).toBe(ROTA + '?retorno=admin-paginas%2Feditar%2F');
  });
});

describe('global.js - fila de renovação concorrente', () => {
  it('várias requisições falhando juntas disparam UMA renovação e todas são repetidas', async () => {
    let liberarRota;
    const rotaPendente = new Promise((r) => { liberarRota = r; });
    const vistas = new Map();
    const ctx = carregar({
      rede: async (url, init) => {
        if (url.startsWith(ROTA)) {
          await rotaPendente;
          return tokenOk();
        }
        const n = (vistas.get(url) || 0) + 1;
        vistas.set(url, n);
        return n === 1 ? csrf403() : json(200, { url, token: tokenEnviado(init) });
      }
    });

    const promessas = ['/site/a/', '/site/b/', '/site/c/'].map((u) => ctx.windowFake.fetch(u, { method: 'POST' }));
    await esperar();
    liberarRota();
    const respostas = await Promise.all(promessas);

    expect(respostas.map((r) => r.status)).toEqual([200, 200, 200]);
    expect(ctx.chamadasRota()).toHaveLength(1);
    for (const r of respostas) expect((await r.json()).token).toBe('tok-novo');
  });

  it('falha que chega depois de uma renovação concluída reaproveita o token atual', async () => {
    const vistas = new Map();
    const ctx = carregar({
      rede: (url) => {
        if (url.startsWith(ROTA)) return tokenOk();
        const n = (vistas.get(url) || 0) + 1;
        vistas.set(url, n);
        return n === 1 ? csrf403() : json(200, {});
      }
    });

    await ctx.windowFake.fetch('/site/a/', { method: 'POST' });
    // Simula uma requisição que partiu com o token antigo antes da renovação.
    ctx.windowFake.gestorCsrf.aplicarToken('tok-novo');
    const antigo = { method: 'POST', headers: { 'X-CSRF-Token': 'tok-velho' } };
    ctx.meta.content = 'tok-velho';
    const promessa = ctx.windowFake.fetch('/site/b/', antigo);
    ctx.meta.content = 'tok-novo';
    await promessa;

    expect(ctx.chamadasRota()).toHaveLength(1);
  });
});

describe('global.js - REQ-424: renovação sem resposta', () => {
  /** Temporizadores que só andam quando o teste manda. */
  function criarRelogio() {
    let agora = 0, n = 0;
    const fila = new Map();
    return {
      fila,
      setTimeout: (f, ms = 0) => { fila.set(++n, { f, em: agora + ms }); return n; },
      clearTimeout: (id) => { fila.delete(id); },
      async andar(ms) {
        agora += ms;
        await esperar(5);
        for (const [id, { f, em }] of [...fila]) if (em <= agora && fila.delete(id)) f();
        await esperar(5);
      }
    };
  }

  it('fetch e XHR recebem o 403 em 15 s, uma vez; a resposta tardia não reenvia e a próxima tentativa renova', async () => {
    const relogioFalso = criarRelogio(), presas = [];
    const ctx = carregar({
      relogioFalso,
      rede: (url, init) => {
        if (url.startsWith(ROTA)) return new Promise((ok) => presas.push(ok));
        return tokenEnviado(init) === 'tok-bom' ? json(200, {}) : csrf403();
      }
    });
    const xhr = new ctx.XhrClasse();
    xhr.onload = vi.fn();
    xhr.open('POST', '/site/x/');
    xhr.send();
    xhr.responder(403, { code: 'CSRF_INVALID_OR_EXPIRED' });
    const chegou = vi.fn();
    ctx.windowFake.fetch('/site/y/', { method: 'POST' }).then((r) => chegou(r.status));

    await relogioFalso.andar(14999);
    expect(xhr.onload).not.toHaveBeenCalled();
    expect(chegou).not.toHaveBeenCalled();
    await relogioFalso.andar(1);
    await relogioFalso.andar(0);
    expect(xhr.onload).toHaveBeenCalledOnce();
    expect(xhr.status).toBe(403);
    expect(chegou.mock.calls).toEqual([[403]]);
    expect(ctx.chamadasRota()).toHaveLength(1);

    presas[0](tokenOk('tok-tardio'));
    await relogioFalso.andar(100);
    expect(xhr.envios).toHaveLength(1);
    expect(xhr.onload).toHaveBeenCalledOnce();
    expect(ctx.chamadasApp()).toHaveLength(1);
    expect(ctx.meta.content).toBe('tok-velho');

    const nova = ctx.windowFake.fetch('/site/y/', { method: 'POST' });
    await vi.waitFor(() => expect(presas).toHaveLength(2));
    presas[1](tokenOk('tok-bom'));
    expect((await nova).status).toBe(200);
    expect(relogioFalso.fila.size).toBe(0);
  });
});

describe('global.js - sessão encerrada', () => {
  it('renovação com 401 AUTH_EXPIRED leva ao login e devolve o 403 original', async () => {
    const ctx = carregar({
      rede: (url) => (url.startsWith(ROTA)
        ? json(401, { status: 'error', code: 'AUTH_EXPIRED', redirect: 'signin/' }, { 'X-Gestor-Auth-Redirect': '/site/signin/' })
        : csrf403())
    });

    const resposta = await ctx.windowFake.fetch('/site/x/', { method: 'POST' });

    expect(resposta.status).toBe(403);
    expect(ctx.chamadasApp()).toHaveLength(1);
    expect(ctx.assign).toHaveBeenCalledOnce();
    expect(ctx.assign).toHaveBeenCalledWith('http://localhost/site/signin/');
  });

  it('sem cabeçalho de destino, cai no signin da raiz', async () => {
    const ctx = carregar({
      rede: (url) => (url.startsWith(ROTA) ? json(401, { status: 'error', code: 'AUTH_EXPIRED' }) : csrf403())
    });

    await ctx.windowFake.fetch('/site/x/', { method: 'POST' });

    expect(ctx.assign).toHaveBeenCalledWith('http://localhost/site/signin/');
  });
});

describe('global.js - propagação para a página hospedeira (iframe)', () => {
  it('o token renovado chega a parent.gestor.csrfToken e à meta do pai', async () => {
    const metaPai = criarMeta('tok-velho');
    const pai = {
      gestor: { raiz: '/site/', csrfToken: 'tok-velho' },
      document: criarDocumento(metaPai)
    };
    const ctx = carregar({ rede: () => tokenOk('tok-pai'), pai });

    await ctx.windowFake.gestorCsrf.renovar();

    expect(pai.gestor.csrfToken).toBe('tok-pai');
    expect(metaPai.content).toBe('tok-pai');
    expect(ctx.meta.content).toBe('tok-pai');
  });
});

describe('global.js - visibilitychange', () => {
  function alternar(ctx, estado) {
    ctx.documentFake.visibilityState = estado;
    ctx.documentFake.ouvintes.visibilitychange.forEach((cb) => cb());
  }

  it('renova o token ao voltar para uma aba que ficou em segundo plano', async () => {
    const ctx = carregar({ rede: () => tokenOk('tok-foco') });

    alternar(ctx, 'hidden');
    ctx.relogio.agora += 45000;
    alternar(ctx, 'visible');
    await esperar();

    expect(ctx.chamadasRota()).toHaveLength(1);
    expect(ctx.meta.content).toBe('tok-foco');
  });

  it('ausência curta não consulta o servidor', async () => {
    const ctx = carregar({ rede: () => tokenOk() });

    alternar(ctx, 'hidden');
    ctx.relogio.agora += 5000;
    alternar(ctx, 'visible');
    await esperar();

    expect(ctx.chamadasRota()).toHaveLength(0);
  });

  it('não repete a consulta se o token foi renovado há menos de 30 segundos', async () => {
    const ctx = carregar({ rede: () => tokenOk() });

    // Um retry em segundo plano renovou o token enquanto a aba estava oculta.
    alternar(ctx, 'hidden');
    ctx.relogio.agora += 20000;
    await ctx.windowFake.gestorCsrf.renovar();
    ctx.relogio.agora += 15000;
    alternar(ctx, 'visible');
    await esperar();
    expect(ctx.chamadasRota()).toHaveLength(1);

    // Passados 30 s da última renovação, uma nova ausência longa volta a consultar.
    alternar(ctx, 'hidden');
    ctx.relogio.agora += 31000;
    alternar(ctx, 'visible');
    await esperar();
    expect(ctx.chamadasRota()).toHaveLength(2);
  });

  it('dentro de um iframe da mesma origem, deixa a checagem para a página hospedeira', async () => {
    const pai = { gestor: { raiz: '/site/' }, gestorCsrf: {}, document: criarDocumento(criarMeta('x')) };
    const ctx = carregar({ rede: () => tokenOk(), pai });

    alternar(ctx, 'hidden');
    ctx.relogio.agora += 45000;
    alternar(ctx, 'visible');
    await esperar();

    expect(ctx.chamadasRota()).toHaveLength(0);
  });

  it('checagem proativa com sessão expirada NÃO redireciona (preserva o formulário)', async () => {
    const ctx = carregar({
      rede: () => json(401, { status: 'error', code: 'AUTH_EXPIRED' }, { 'X-Gestor-Auth-Redirect': '/site/signin/' })
    });

    alternar(ctx, 'hidden');
    ctx.relogio.agora += 45000;
    alternar(ctx, 'visible');
    await esperar();

    expect(ctx.chamadasRota()).toHaveLength(1);
    expect(ctx.assign).not.toHaveBeenCalled();
  });
});

describe('global.js - silent refresh em XMLHttpRequest (e $.ajax, que delega ao XHR)', () => {
  function novoXhr(ctx) {
    const xhr = new ctx.XhrClasse();
    xhr.onload = vi.fn();
    return xhr;
  }

  it('segura o 403 de CSRF, renova e reenvia o mesmo objeto; quem chamou só vê o sucesso', async () => {
    const ctx = carregar({ rede: () => tokenOk() });
    const xhr = novoXhr(ctx);
    const ouvinteComum = vi.fn();
    xhr.addEventListener('load', ouvinteComum);

    xhr.open('POST', '/site/admin-arquivos/');
    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    xhr.send('nome=a&_csrf_token=tok-velho');
    xhr.responder(403, { status: 'error', code: 'CSRF_INVALID_OR_EXPIRED' });

    expect(xhr.onload).not.toHaveBeenCalled();
    expect(ouvinteComum).not.toHaveBeenCalled();

    await vi.waitFor(() => expect(xhr.aberturas).toHaveLength(2));

    const reenvio = xhr.envios[1];
    expect(reenvio.corpo).toBe('nome=a&_csrf_token=tok-novo');
    expect(reenvio.cabecalhos).toContainEqual(['Content-Type', 'application/x-www-form-urlencoded']);
    expect(reenvio.cabecalhos.filter(([n]) => n.toLowerCase() === 'x-csrf-token')).toEqual([['X-CSRF-Token', 'tok-novo']]);

    xhr.responder(200, { status: 'ok' });

    expect(xhr.onload).toHaveBeenCalledOnce();
    expect(ouvinteComum).toHaveBeenCalledOnce();
    expect(xhr.status).toBe(200);
  });

  it('403 de permissão chega imediatamente a quem chamou, sem renovação', async () => {
    const ctx = carregar({ rede: () => tokenOk() });
    const xhr = novoXhr(ctx);

    xhr.open('POST', '/site/x/');
    xhr.send();
    xhr.responder(403, { error: 403, status: 'error' });
    await vi.waitFor(() => expect(xhr.onload).toHaveBeenCalledOnce());

    expect(ctx.chamadasRota()).toHaveLength(0);
    expect(xhr.aberturas).toHaveLength(1);
  });

  it('403 do segundo fator pendente leva ao destino; outro 403 com o mesmo cabeçalho, não (REQ-377)', async () => {
    for (const [code, destinos] of [['ACESSO_NEGADO', []], ['SEGUNDO_FATOR_PENDENTE', [['http://localhost/site/signin-2fa/']]]]) {
      const ctx = carregar({ rede: () => tokenOk() });
      const xhr = novoXhr(ctx);

      xhr.open('POST', '/site/x/');
      xhr.send();
      xhr.responder(403, { error: 403, code }, { 'X-Gestor-Auth-Redirect': '/site/signin-2fa/' });
      await vi.waitFor(() => expect(xhr.onload).toHaveBeenCalledOnce());

      expect(ctx.assign.mock.calls).toEqual(destinos);
      expect(ctx.chamadasRota()).toHaveLength(0);
    }
  });

  it('se a renovação falhar, entrega a resposta 403 original', async () => {
    const ctx = carregar({ rede: () => json(500, {}) });
    const xhr = novoXhr(ctx);

    xhr.open('POST', '/site/x/');
    xhr.send();
    xhr.responder(403, {}, { 'X-Gestor-Csrf-Error': 'CSRF_INVALID_OR_EXPIRED' });
    expect(xhr.onload).not.toHaveBeenCalled();

    await vi.waitFor(() => expect(xhr.onload).toHaveBeenCalledOnce());

    expect(xhr.status).toBe(403);
    expect(xhr.aberturas).toHaveLength(1);
  });

  it('segundo 403 de CSRF após o retry com o mesmo token é entregue sem novo laço', async () => {
    const ctx = carregar({ rede: () => tokenOk() });
    const xhr = novoXhr(ctx);

    xhr.open('POST', '/site/x/');
    xhr.send();
    xhr.responder(403, { code: 'CSRF_INVALID_OR_EXPIRED' });
    await vi.waitFor(() => expect(xhr.aberturas).toHaveLength(2));
    xhr.responder(403, { code: 'CSRF_INVALID_OR_EXPIRED' });
    await vi.waitFor(() => expect(xhr.onload).toHaveBeenCalledOnce());

    expect(xhr.aberturas).toHaveLength(2);
    expect(ctx.chamadasRota()).toHaveLength(2);
  });

  it('REQ-424: repete com cada token novo até passar, e para no teto de 2 repetições extras', async () => {
    for (const passa of [true, false]) {
      let n = 0;
      const ctx = carregar({ rede: () => tokenOk('tok-' + (++n)) });
      const xhr = novoXhr(ctx);

      xhr.open('POST', '/site/x/');
      xhr.send();
      for (let envio = 1; envio <= (passa ? 2 : 3); envio++) {
        xhr.responder(403, { code: 'CSRF_INVALID_OR_EXPIRED' });
        await vi.waitFor(() => expect(xhr.envios).toHaveLength(envio + 1));
        expect(xhr.onload).not.toHaveBeenCalled();
      }
      xhr.responder(passa ? 200 : 403, passa ? {} : { code: 'CSRF_INVALID_OR_EXPIRED' });
      await vi.waitFor(() => expect(xhr.onload).toHaveBeenCalledOnce());

      expect(xhr.status).toBe(passa ? 200 : 403);
      expect(xhr.envios).toHaveLength(passa ? 3 : 4);
      expect(xhr.envios.map((e) => e.cabecalhos.find(([nome]) => nome === 'X-CSRF-Token')[1]))
        .toEqual(['tok-velho', 'tok-1', 'tok-2', 'tok-3'].slice(0, passa ? 3 : 4));
    }
  });

  it('XHR síncrono não entra em retry', async () => {
    const ctx = carregar({ rede: () => tokenOk() });
    const xhr = novoXhr(ctx);

    xhr.open('POST', '/site/x/', false);
    xhr.send();
    xhr.responder(403, { code: 'CSRF_INVALID_OR_EXPIRED' });
    await vi.waitFor(() => expect(xhr.onload).toHaveBeenCalledOnce());

    expect(ctx.chamadasRota()).toHaveLength(0);
  });
});

describe('global.js - REQ-424: idioma da aba nas chamadas AJAX', () => {
  const doFetch = async (ctx, url, init) => {
    await ctx.windowFake.fetch(url, init);
    return new Headers(ctx.chamadasApp().at(-1)[1]?.headers).get('X-Gestor-Language');
  };
  const doXhr = (ctx, metodo, url, valor) => {
    const xhr = new ctx.XhrClasse();
    xhr.open(metodo, url);
    if (valor) xhr.setRequestHeader('X-Gestor-Language', valor);
    xhr.send();
    return xhr.envios[0].cabecalhos.filter(([nome]) => nome === 'X-Gestor-Language').map(([, v]) => v);
  };
  const comIdioma = (opcoes = {}) => {
    const ctx = carregar({ rede: () => json(200, {}), ...opcoes });
    ctx.windowFake.gestor.language = 'pt-br';
    return ctx;
  };

  it('vai nos métodos mutáveis e em GET com ajax=, só para a própria origem', async () => {
    const ctx = comIdioma();
    expect(await doFetch(ctx, '/site/x/', { method: 'POST' })).toBe('pt-br');
    expect(await doFetch(ctx, '/site/x/?ajax=sim')).toBe('pt-br');
    expect(await doFetch(ctx, '/site/x/')).toBeNull();
    expect(await doFetch(ctx, 'https://outra.example/x/', { method: 'POST' })).toBeNull();
    expect(doXhr(ctx, 'POST', '/site/x/')).toEqual(['pt-br']);
    expect(doXhr(ctx, 'GET', '/site/x/?a=1&ajax=sim')).toEqual(['pt-br']);
    expect(doXhr(ctx, 'GET', '/site/x/')).toEqual([]);
    expect(doXhr(ctx, 'POST', 'https://outra.example/x/')).toEqual([]);
  });

  it('alvo como URL ou Request: token e idioma só saem para a própria origem', async () => {
    const ctx = comIdioma();
    const externo = 'https://outra.example/x/?ajax=sim';
    const interno = 'http://localhost/site/x/?ajax=sim';
    const enviados = async (alvo, init) => {
      await ctx.windowFake.fetch(alvo, init);
      const h = new Headers(ctx.chamadasApp().at(-1)[1]?.headers);
      return [h.get('X-CSRF-Token'), h.get('X-Gestor-Language')];
    };
    const POST = { method: 'POST' };

    for (const alvo of [externo, new URL(externo), new Request(externo)]) {
      expect(await enviados(alvo)).toEqual([null, null]);
      expect(await enviados(alvo, POST)).toEqual([null, null]);
    }
    for (const alvo of [interno, new URL(interno), new Request(interno)]) {
      expect(await enviados(alvo)).toEqual([null, 'pt-br']);
      expect(await enviados(alvo, POST)).toEqual(['tok-velho', 'pt-br']);
    }
    expect(await enviados('http://[', POST)).toEqual([null, null]);
  });

  it('XHR aberto com objeto URL segue o mesmo critério', () => {
    const ctx = comIdioma();
    const nomes = (metodo, url) => {
      const xhr = new ctx.XhrClasse();
      xhr.open(metodo, new URL(url));
      xhr.send();
      return xhr.envios[0].cabecalhos.map(([nome]) => nome).sort();
    };
    expect(nomes('POST', 'https://outra.example/x/')).toEqual([]);
    expect(nomes('GET', 'https://outra.example/x/?ajax=sim')).toEqual([]);
    expect(nomes('POST', 'http://localhost/site/x/')).toEqual(['X-CSRF-Token', 'X-Gestor-Language']);
  });

  it('não troca o valor informado por quem chamou e preserva os outros cabeçalhos', async () => {
    const ctx = comIdioma();
    expect(await doFetch(ctx, '/site/x/', { method: 'POST', headers: { 'X-Gestor-Language': 'en' } })).toBe('en');
    expect(doXhr(ctx, 'POST', '/site/x/', 'en')).toEqual(['en']);
    await ctx.windowFake.fetch('/site/x/', { method: 'POST', headers: { 'X-Outro': '1' } });
    expect(new Headers(ctx.chamadasApp().at(-1)[1].headers).get('X-Outro')).toBe('1');
  });

  it('sem idioma na página usa o da hospedeira; sem nenhum, não envia', async () => {
    const pai = { gestor: { raiz: '/site/', language: 'en' }, document: criarDocumento(criarMeta('x')) };
    expect(await doFetch(carregar({ rede: () => json(200, {}), pai }), '/site/x/', { method: 'POST' })).toBe('en');
    expect(await doFetch(carregar({ rede: () => json(200, {}) }), '/site/x/', { method: 'POST' })).toBeNull();
  });
});
