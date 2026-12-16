import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import { Window } from 'happy-dom';
import { afterEach, describe, expect, it, vi } from 'vitest';

/**
 * REQ-354 — iframe distribuído:
 * - BL-071: a URL real do navegador pai acompanha a tela do iframe (History API), com Voltar/Avançar;
 * - BL-067: sessão do Central perdida reabre o iframe pelo site do cliente, sem laço;
 * - BL-058: carregamento de página dentro do iframe cobre também a janela pai.
 */
const script = readFileSync('gestor/assets/global/distributed-frame.js', 'utf8');
const central = 'https://central.example:8443';
const client = 'https://client.example:9443';
const ctx = 'b'.repeat(64);
const run = `${central}/base/_distributed/run/${ctx}/`;
const windows = [];

afterEach(() => {
  while (windows.length) windows.pop().happyDOM.abort();
});

function load(win, dataset) {
  Object.defineProperty(win.document, 'currentScript', { value: { dataset }, configurable: true });
  // `Date` do teste: o vm tem o próprio, e o relógio da cota precisa ser controlável.
  vm.runInNewContext(script, { window: win, document: win.document, URL, URLSearchParams, WeakMap, Date });
}

function message(win, origin, source, data) {
  const ev = new win.Event('message');
  Object.assign(ev, { origin, source, data });
  win.dispatchEvent(ev);
}

const tick = () => new Promise((resolve) => setTimeout(resolve, 0));

function frame(route = 'products/', body = '', beforeLoad = null) {
  const win = new Window({ url: run + route });
  windows.push(win);
  const parent = { postMessage: vi.fn() };
  Object.defineProperty(win, 'parent', { value: parent, configurable: true });
  win.document.body.innerHTML = body;
  if (beforeLoad) beforeLoad(win);
  load(win, { distributedParent: client + '/' });
  const shell = () => message(win, client, parent, { type: 'c2f:distributed:shell', base: `${client}/en/distribuido/`, slug: 'products' });
  const sent = (type) => parent.postMessage.mock.calls.filter(([data]) => data.type === type).map(([data, origin]) => {
    expect(origin).toBe(client);
    return data;
  });
  return { win, doc: win.document, parent, shell, sent };
}

function shellPage(url = `${client}/en/distribuido/products/`) {
  const win = new Window({ url, width: 1200, height: 800, settings: { disableIframePageLoading: true } });
  windows.push(win);
  win.document.body.innerHTML = `<aside>menu</aside><iframe data-c2f-md-central="${central}/base/" `
    + `src="/en/_distributed/frame/products/?_gestor_md=1" aria-label="Produtos"></iframe><iframe></iframe>`;
  const [panel, other] = win.document.querySelectorAll('iframe');
  // Janelas dos iframes como dublês: o pai só lhes envia mensagens e troca o endereço (location.replace).
  const replaceFrame = vi.fn();
  Object.defineProperty(panel, 'contentWindow', { value: { postMessage: vi.fn(), location: { replace: replaceFrame } }, configurable: true });
  Object.defineProperty(other, 'contentWindow', { value: { postMessage: vi.fn() }, configurable: true });
  load(win, { distributedPicker: '/en/admin-arquivos/', distributedShell: '/en/distribuido/', distributedSlug: 'products' });
  const notify = (data, origin = central, source = panel.contentWindow) => message(win, origin, source, data);
  return { win, doc: win.document, panel, other, notify, replaceFrame };
}

const nav = (path, query = '', extra = {}) => ({ type: 'c2f:distributed:navigate', slug: 'products', path, query, mode: 'replace', doc: 'd1', ...extra });

describe('REQ-354 (BL-071) — iframe informa a tela ao pai', () => {
  it('só informa depois da resposta do pai; caminho relativo do módulo e consulta sem _gestor/ajax', () => {
    const { sent, shell } = frame('products/editar/?id=snap-1&_gestor_md=1&ajax=sim');
    expect(sent('c2f:distributed:navigate')).toHaveLength(0);
    shell();
    const [first] = sent('c2f:distributed:navigate');
    expect(first).toMatchObject({ slug: 'products', path: 'products/editar/', query: 'id=snap-1', mode: 'replace' });
    expect(first.doc).toMatch(/^[a-z0-9]{1,32}$/);
    shell();
    expect(sent('c2f:distributed:navigate')).toHaveLength(1);
  });

  it('history.pushState/replaceState do iframe viram replace no pai (a entrada já existe no histórico conjunto)', () => {
    const { win, sent, shell } = frame('products/');
    shell();
    win.history.pushState({}, '', `${run}products/?pagina=2`);
    win.history.replaceState({}, '', `${run}products/?pagina=2`);
    const reports = sent('c2f:distributed:navigate');
    expect(reports.map((r) => [r.query, r.mode])).toEqual([['', 'replace'], ['pagina=2', 'replace']]);
  });

  it('telas de ação e tokens não vão para a barra; c2fDistributedNavigate com push empilha', () => {
    const { win, sent, shell } = frame('products/?opcao=excluir&id=1');
    shell();
    expect(sent('c2f:distributed:navigate')).toHaveLength(0);
    expect(win.c2fDistributedNavigate(`${run}products/editar/?id=1&_csrf_token=x`)).toBe(false);
    expect(win.c2fDistributedNavigate('https://evil.example/products/')).toBe(false);
    expect(win.c2fDistributedNavigate(`${run}orders/`)).toBe(false);
    expect(win.c2fDistributedNavigate(`${run}products/?pagina=3`, { push: true })).toBe(true);
    expect(sent('c2f:distributed:navigate').pop()).toMatchObject({ path: 'products/', query: 'pagina=3', mode: 'push' });
  });
});

describe('REQ-354 (BL-071) — pai sincroniza a própria URL', () => {
  it('ignora origem, fonte e módulo errados e rejeita caminhos maliciosos', () => {
    const { win, other, notify } = shellPage();
    const replace = vi.spyOn(win.history, 'replaceState');
    const push = vi.spyOn(win.history, 'pushState');
    notify(nav('products/editar/', 'id=1'), 'https://evil.example');
    notify(nav('products/editar/', 'id=1'), client);
    notify(nav('products/editar/', 'id=1'), central, other.contentWindow);
    notify(nav('orders/', '', { slug: 'orders' }));
    for (const path of ['//evil.example/x/', 'javascript:alert(1)', 'https://evil.example/products/', 'products/../admin/',
      'products/%2e%2e/admin/', 'products/%2f%2fevil.example/', 'products//editar/', '/products/editar/', 'orders/', 'products/a b/',
      'products/\\evil/', 42]) {
      notify(nav(path));
    }
    notify(nav('products/editar/', 'id=1&_csrf_token=x'));
    notify(nav('products/editar/', 'id=1#x'));
    notify(nav('products/editar/', 'id=1', { mode: 'assign' }));
    notify(nav('products/editar/', 'id=1', { doc: '<x>' }));
    expect(replace).not.toHaveBeenCalled();
    expect(push).not.toHaveBeenCalled();
    expect(win.location.pathname).toBe('/en/distribuido/products/');
  });

  it('replace troca a URL do pai no mesmo idioma; push empilha; consulta é refeita sem _gestor/ajax', () => {
    const { win, notify } = shellPage();
    const replace = vi.spyOn(win.history, 'replaceState');
    const push = vi.spyOn(win.history, 'pushState');
    notify(nav('products/editar/', 'id=gestor-pro&_gestor_md=1&ajax=1'));
    expect(replace).toHaveBeenCalledOnce();
    expect(replace.mock.calls[0][2]).toBe(`${client}/en/distribuido/products/editar/?id=gestor-pro`);
    expect(replace.mock.calls[0][0]).toEqual({ c2fDistributed: { route: 'products/editar/?id=gestor-pro', doc: 'd1' } });
    notify(nav('products/', 'pagina=2', { mode: 'push' }));
    expect(push).toHaveBeenCalledOnce();
    expect(push.mock.calls[0][2]).toBe(`${client}/en/distribuido/products/?pagina=2`);
  });

  it('Voltar/Avançar: entrada de outro documento é restaurada pelo próprio iframe; do mesmo documento reabre o iframe', () => {
    const { win, notify, replaceFrame } = shellPage();
    notify(nav('products/editar/', 'id=1', { doc: 'd2' }));
    const pop = (url, state) => {
      win.history.replaceState(state, '', url);
      // O PopStateEvent do happy-dom ignora `state` no init: o estado vai como propriedade do evento.
      const ev = new win.Event('popstate');
      Object.defineProperty(ev, 'state', { value: state });
      win.dispatchEvent(ev);
    };
    pop(`${client}/en/distribuido/products/`, { c2fDistributed: { route: 'products/?', doc: 'd1' } });
    expect(replaceFrame).not.toHaveBeenCalled();

    notify(nav('products/', 'pagina=2', { doc: 'd3', mode: 'push' }));
    pop(`${client}/en/distribuido/products/`, { c2fDistributed: { route: 'products/?', doc: 'd3' } });
    expect(replaceFrame).toHaveBeenCalledExactlyOnceWith(`${client}/en/_distributed/frame/products/?_gestor_md=1`);

    pop(`${client}/en/distribuido/products/editar/?id=7`, null);
    expect(replaceFrame).toHaveBeenLastCalledWith(`${client}/en/_distributed/frame/products/editar/?id=7&_gestor_md=1`);
    pop(`${client}/en/outra-pagina/`, null);
    pop(`${client}/en/distribuido/products/%2f%2fevil/`, null);
    expect(replaceFrame).toHaveBeenCalledTimes(2);
  });
});

describe('REQ-354 (BL-067) — reentrada após a sessão do Central expirar', () => {
  it('o iframe pede ao pai a reentrada na tela atual (ou na entrada do módulo numa tela de ação)', () => {
    const { win, sent } = frame('products/editar/?id=9&_gestor_md=1');
    expect(win.c2fDistributedReentry()).toBe(true);
    expect(sent('c2f:distributed:reentry')).toEqual([{ type: 'c2f:distributed:reentry', id: 1, slug: 'products', path: 'products/editar/', query: 'id=9' }]);
    expect(win.c2fDistributedReentry()).toBe(false); // um pedido por vez
    const action = frame('products/excluir/?id=9');
    expect(action.win.c2fDistributedReentry()).toBe(true);
    expect(action.sent('c2f:distributed:reentry')[0]).toMatchObject({ path: 'products/', query: '' });
  });

  it('o iframe só confirma com o ack do pai (origem e fonte conferidas); recusa ou silêncio devolvem false', async () => {
    const { win, parent } = frame('products/editar/?id=9');
    const ack = (data, origin = client, source = parent) => message(win, origin, source, { type: 'c2f:distributed:reentry-ack', ...data });
    const done = vi.fn();
    win.c2fDistributedReentry(done);
    ack({ id: 1, ok: true }, 'https://evil.example');
    ack({ id: 1, ok: true }, client, {});
    ack({ id: 2, ok: true });
    expect(done).not.toHaveBeenCalled();
    ack({ id: 1, ok: true });
    expect(done).toHaveBeenCalledExactlyOnceWith(true);

    const refused = vi.fn();
    win.c2fDistributedReentry(refused);
    ack({ id: 2, ok: false });
    expect(refused).toHaveBeenCalledExactlyOnceWith(false);

    // Site do cliente com core antigo: ninguém responde e, em 1,5 s, o iframe desiste.
    const silent = vi.fn();
    win.c2fDistributedReentry(silent);
    await new Promise((resolve) => setTimeout(resolve, 1600));
    expect(silent).toHaveBeenCalledExactlyOnceWith(false);
  });

  it('o pai reabre /_distributed/frame/<rota>/ no próprio domínio com ack; cota de 2 em 2 minutos responde ok:false', () => {
    const { win, panel, notify, replaceFrame } = shellPage();
    win.sessionStorage.clear();
    let id = 0;
    const reentry = (path, query = '', extra = {}) => notify({ type: 'c2f:distributed:reentry', id: ++id, slug: 'products', path, query, ...extra });
    const acks = () => panel.contentWindow.postMessage.mock.calls.filter(([d]) => d.type === 'c2f:distributed:reentry-ack').map(([d, o]) => [d.id, d.ok, o]);
    reentry('products/editar/', 'id=9', { slug: 'orders' });
    reentry('products/editar/', 'id=9', { id: 'x' });
    message(win, 'https://evil.example', panel.contentWindow, { type: 'c2f:distributed:reentry', id: 99, slug: 'products', path: 'products/', query: '' });
    expect(acks()).toEqual([]);
    reentry('//evil.example/');
    reentry('products/editar/', 'token=1');
    reentry('products/editar/', 'id=9');
    expect(replaceFrame).toHaveBeenCalledExactlyOnceWith(`${client}/en/_distributed/frame/products/editar/?id=9&_gestor_md=1`);
    reentry('products/');
    reentry('products/');
    expect(replaceFrame).toHaveBeenCalledTimes(2);
    // ids 1 (outro módulo) e 'x' (id inválido) e a origem estranha não recebem resposta alguma.
    expect(acks()).toEqual([[3, false, central], [4, false, central], [5, true, central], [6, true, central], [7, false, central]]);
    expect(JSON.parse(win.sessionStorage.getItem('c2f:distributed:reentry:products'))).toHaveLength(2);
  });
});

describe('REQ-354 (BL-067) — documento do iframe sem contexto (signin/ do run) sinaliza o pai', () => {
  it('c2f:distributed:lost reabre o iframe na última tela; origem/fonte erradas ignoradas; respeita a cota', () => {
    const { win, panel, other, notify, replaceFrame } = shellPage(`${client}/en/distribuido/products/editar/?id=5`);
    win.sessionStorage.clear();
    const lost = { type: 'c2f:distributed:lost' };
    notify(lost, 'https://evil.example');
    notify(lost, central, other.contentWindow);
    expect(replaceFrame).not.toHaveBeenCalled();
    notify(lost);
    expect(replaceFrame).toHaveBeenCalledExactlyOnceWith(`${client}/en/_distributed/frame/products/editar/?id=5&_gestor_md=1`);
    notify(nav('products/', 'pagina=2'));
    notify(lost);
    expect(replaceFrame).toHaveBeenLastCalledWith(`${client}/en/_distributed/frame/products/?pagina=2&_gestor_md=1`);
    expect(JSON.parse(win.sessionStorage.getItem('c2f:distributed:reentry:products'))).toHaveLength(1); // mesmo evento (< 5 s)
    expect(panel.contentWindow.postMessage.mock.calls.filter(([d]) => d.type === 'c2f:distributed:reentry-ack')).toHaveLength(0);
  });

  it('reentrada aceita seguida do lost (o módulo navegou para signin/) gasta uma só cota; esgotada, não reabre', () => {
    const { win, notify, replaceFrame } = shellPage();
    win.sessionStorage.clear();
    const now = vi.spyOn(Date, 'now');
    let t = 1_000_000;
    now.mockImplementation(() => t);
    notify({ type: 'c2f:distributed:reentry', id: 1, slug: 'products', path: 'products/', query: '' });
    notify({ type: 'c2f:distributed:lost' });
    expect(replaceFrame).toHaveBeenCalledTimes(2);
    expect(JSON.parse(win.sessionStorage.getItem('c2f:distributed:reentry:products'))).toHaveLength(1);
    t += 10_000;
    notify({ type: 'c2f:distributed:lost' });
    t += 10_000;
    notify({ type: 'c2f:distributed:lost' });
    expect(replaceFrame).toHaveBeenCalledTimes(3); // 2 em 2 minutos: a terceira tentativa fica parada (sem laço)
  });
});

describe('REQ-354 (BL-067) — global.js só reentra com marcador, mesma origem e ack', () => {
  function globalNoIframe({ ganchoResponde } = {}) {
    const fonte = readFileSync('gestor/assets/global/global.js', 'utf8');
    const codigo = fonte.slice(0, fonte.search(/\r?\n\r?\n\$\(document\)\.ready/));
    const assign = vi.fn();
    const pendentes = [];
    const gancho = vi.fn((done) => {
      if (ganchoResponde === undefined) { pendentes.push(done); return true; }
      return ganchoResponde;
    });
    let ajaxError;
    const jquery = () => ({ ajaxError(cb) { ajaxError = cb; }, on: vi.fn() });
    jquery.ajaxPrefilter = vi.fn();
    const respostas = [];
    const fetchImpl = vi.fn(async () => respostas.shift());
    const janela = {
      gestor: { raiz: '/base/' }, jQuery: jquery, fetch: fetchImpl, parent: {}, c2fDistributedReentry: gancho,
      location: { href: `${run}products/`, origin: central, assign }
    };
    vm.runInNewContext(codigo, {
      window: janela, document: { querySelector: vi.fn(() => null), addEventListener: vi.fn() }, gestor: janela.gestor, Headers, URL
    }, { filename: 'global.js' });
    const xhr = (corpo, cabecalhos = {}) => ({ status: 401, responseJSON: corpo, responseText: JSON.stringify(corpo), getResponseHeader: (n) => cabecalhos[n] ?? null });
    return { janela, assign, gancho, pendentes, respostas, erro: (x, url = 'editar/') => ajaxError(null, x, { url }), xhr };
  }
  const expirado = { code: 'DISTRIBUTED_CONTEXT_EXPIRED', authenticated: false };
  const signin = '/base/signin/';

  it('401 sem marcador (negócio) ou de outra origem não reentra; o fluxo antigo segue', () => {
    const g = globalNoIframe();
    g.erro(g.xhr({}));
    g.erro(g.xhr({ code: 'OUTRO' }));
    g.erro(g.xhr(expirado), 'https://api.example/v1/');
    g.erro(g.xhr({}, { 'X-Gestor-Distributed-Expired': '1' }), 'https://api.example/v1/');
    expect(g.gancho).not.toHaveBeenCalled();
    expect(g.assign).not.toHaveBeenCalled();
    g.erro(g.xhr({ code: 'AUTH_REQUIRED' }));
    expect(g.assign).toHaveBeenCalledExactlyOnceWith(`${central}/base/signin/`);
  });

  it('com o code no corpo ou o cabeçalho, pede a reentrada e só trava com o ack', () => {
    const g = globalNoIframe();
    g.erro(g.xhr(expirado, { 'X-Gestor-Auth-Redirect': signin }));
    expect(g.gancho).toHaveBeenCalledOnce();
    g.erro(g.xhr({}, { 'X-Gestor-Distributed-Expired': '1' }));
    expect(g.gancho).toHaveBeenCalledOnce(); // pedido em andamento: não duplica
    g.pendentes[0](true);
    g.erro(g.xhr(expirado, { 'X-Gestor-Auth-Redirect': signin }));
    expect(g.gancho).toHaveBeenCalledOnce();
    expect(g.assign).not.toHaveBeenCalled();
  });

  it('sem ack (core antigo) ou cota esgotada (ok:false), cai no fluxo anterior com o destino de sempre', () => {
    const g = globalNoIframe();
    g.erro(g.xhr(expirado, { 'X-Gestor-Auth-Redirect': signin }));
    g.pendentes[0](false);
    expect(g.assign).toHaveBeenCalledExactlyOnceWith(`${central}/base/signin/`);
    // Sem ponte que aceite o pedido (gancho devolve false): fluxo antigo direto.
    const h = globalNoIframe({ ganchoResponde: false });
    h.erro(h.xhr(expirado, { 'X-Gestor-Auth-Redirect': signin }));
    expect(h.assign).toHaveBeenCalledExactlyOnceWith(`${central}/base/signin/`);
  });

  it('fetch: marcador de mesma origem reentra; 401 cross-origin com marcador não', async () => {
    const g = globalNoIframe();
    const resposta = (url, cabecalhos) => ({ status: 401, url, headers: { get: (n) => cabecalhos[n] ?? null } });
    g.respostas.push(resposta('https://api.example/x', { 'X-Gestor-Distributed-Expired': '1' }));
    await g.janela.fetch('https://api.example/x');
    expect(g.gancho).not.toHaveBeenCalled();
    g.respostas.push(resposta(`${run}products/listar/`, { 'X-Gestor-Distributed-Expired': '1' }));
    await g.janela.fetch(`${run}products/listar/`);
    expect(g.gancho).toHaveBeenCalledOnce();
  });
});

describe('REQ-354 — cleanRoute: chaves com colchetes, segmentos com + , : @ = e segredos', () => {
  it('pai aceita filtros[status], ids[] e segmentos com + , : @ =; recusa %2e e segredos', () => {
    const { win, notify } = shellPage();
    const replace = vi.spyOn(win.history, 'replaceState');
    notify(nav('products/a+b,c:d@e=f/', 'filtros[status]=ativo&ids[]=1&ids[]=2'));
    expect(replace).toHaveBeenCalledOnce();
    expect(replace.mock.calls[0][2]).toBe(`${client}/en/distribuido/products/a+b,c:d@e=f/?filtros%5Bstatus%5D=ativo&ids%5B%5D=1&ids%5B%5D=2`);
    for (const path of ['products/%2e%2e/admin/', 'products/%2E/', 'products/x%2Ey/', 'products//a/', 'products/\\a/']) notify(nav(path));
    for (const key of ['code', 'api_key', 'apiKey', 'secret', 'sig', 'signature', 'hash', 'senha', 'password', 'pass', 'otp', 'session', 'PHPSESSID', 'csrf', 'token', 'nonce']) {
      notify(nav('products/', `${key}=x`));
    }
    expect(replace).toHaveBeenCalledOnce();
    // Palavras comuns que só contêm as siglas não são segredo.
    notify(nav('products/', 'design=1&codigo_barras=2&passo=3'));
    expect(replace).toHaveBeenCalledTimes(2);
  });

  it('iframe também recusa segredos e %2e ao informar a tela', () => {
    const { win, sent, shell } = frame('products/?signature=abc');
    shell();
    expect(sent('c2f:distributed:navigate')).toHaveLength(0);
    expect(win.c2fDistributedNavigate(`${run}products/%2e%2e/orders/`)).toBe(false);
    expect(win.c2fDistributedNavigate(`${run}products/?filtros[status]=ativo`)).toBe(true);
    expect(sent('c2f:distributed:navigate').pop()).toMatchObject({ path: 'products/', query: 'filtros%5Bstatus%5D=ativo' });
  });
});

describe('REQ-354 (BL-058) — carregamento coordenado com a janela pai', () => {
  it('o iframe sinaliza o carregamento de página e o submit clássico (full), não o submit AJAX', async () => {
    const { win, doc, sent } = frame('products/', '<form id="ajax"></form><form id="classico"></form><form id="nova" target="_blank"></form>');
    const camada = doc.createElement('div');
    camada.className = 'c2fc-carregando c2fc-pagina';
    doc.body.appendChild(camada);
    await tick();
    camada.remove();
    await tick();
    expect(sent('c2f:distributed:loading')).toEqual([
      { type: 'c2f:distributed:loading', active: true, full: false, own: true },
      { type: 'c2f:distributed:loading', active: false, full: false, own: false }
    ]);
    doc.getElementById('ajax').addEventListener('submit', (ev) => ev.preventDefault());
    for (const id of ['ajax', 'nova', 'classico']) doc.getElementById(id).dispatchEvent(new win.Event('submit', { bubbles: true, cancelable: true }));
    await tick();
    expect(sent('c2f:distributed:loading').slice(2)).toEqual([{ type: 'c2f:distributed:loading', active: true, full: true, own: false }]);
    win.dispatchEvent(new win.Event('pagehide'));
    expect(sent('c2f:distributed:loading')).toHaveLength(3);
  });

  it('submit que não sai do documento (download/resposta lenta): tela cheia só 1,5 s, depois furo, fim em 6 s', () => {
    const timers = [];
    const { win, doc, sent } = frame('products/', '<form id="baixar"></form>', (w) => {
      w.setTimeout = (fn, ms) => { timers.push({ fn, ms }); return timers.length; };
      w.clearTimeout = () => {};
    });
    const run = (ms) => timers.filter((t) => t.ms === ms && !t.done).forEach((t) => { t.done = true; t.fn(); });
    doc.getElementById('baixar').dispatchEvent(new win.Event('submit', { bubbles: true, cancelable: true }));
    run(0);
    run(1500);
    run(6000);
    expect(sent('c2f:distributed:loading').map(({ active, full }) => [active, full])).toEqual([[true, true], [true, false], [false, false]]);
    expect(timers.every((t) => t.ms <= 6000)).toBe(true);
  });

  it('o pai cobre a tela (com furo sobre o iframe ou inteira) e limpa no load do iframe', () => {
    const { win, doc, panel, other, notify } = shellPage();
    win.c2fControles = { texto: (k) => (k === 'carregando' ? 'Carregando…' : k) };
    const loader = () => doc.querySelector('.c2f-distributed-loading');
    notify({ type: 'c2f:distributed:loading', active: true }, central, other.contentWindow);
    notify({ type: 'c2f:distributed:loading', active: 'sim' });
    expect(loader()).toBeNull();
    notify({ type: 'c2f:distributed:loading', active: true, full: false });
    expect(loader().className).toContain('c2fc-carregando c2fc-pagina');
    expect(loader().getAttribute('role')).toBe('status');
    expect(loader().getAttribute('aria-label')).toBe('Carregando…');
    expect(loader().style.clipPath).toMatch(/^polygon\(evenodd,/);
    expect(loader().querySelector('.c2fc-giro')).not.toBeNull();
    notify({ type: 'c2f:distributed:loading', active: true, full: true });
    expect(doc.querySelectorAll('.c2f-distributed-loading')).toHaveLength(1);
    expect(loader().style.clipPath).toBe('');
    panel.dispatchEvent(new win.Event('load'));
    expect(loader()).toBeNull();
    notify({ type: 'c2f:distributed:loading', active: true, full: true });
    notify({ type: 'c2f:distributed:loading', active: false, full: false });
    expect(loader()).toBeNull();
  });
});
