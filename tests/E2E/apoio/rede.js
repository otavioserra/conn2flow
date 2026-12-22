/**
 * REQ-397: nenhum pedido sai para onde não foi liberado, nem pelo navegador nem pelo Node.
 * O BATCH-402 teve 6 GETs no Lab feitos pelo Node (`route.fetch()`), que ignora a guarda do navegador.
 *
 *   const rede = bloquearRedeNode([BASE]);                      // antes de qualquer pedido; `rede.soltar()` no fim
 *   const browser = await chromium.launch({ args: argumentosRede([BASE]) });
 *   const bloqueios = await bloquearRedeNavegador(context, [BASE], { leitura: ['listar'] });
 *   C2F_REDE_LIVRE=http://127.0.0.1:8397 NODE_OPTIONS="--import <URL file:// deste arquivo>"  cobre também os processos Node filhos.
 *
 * Não cobre: processo que não é Node (php, curl, ssh); node:dgram; worker_threads, que têm o próprio node:net; sessão HTTP/2 que já
 * estava aberta, que escreve direto no descritor. Bloqueie antes do primeiro pedido e, em Worker, importe este arquivo nele.
 * No navegador, o destino de redirecionamento (30x) é checado nas páginas abertas até a chamada; página aberta depois só tem argumentosRede(), que é por nome.
 * Web Worker e service worker do navegador não foram exercitados.
 */
import dns from 'node:dns';
import net from 'node:net';

const LOCAIS = new Set(['localhost', '127.0.0.1', '::1', '[::1]']);
const destino = (host, porta) => `${LOCAIS.has(String(host).replace('::ffff:', '')) ? 'local' : String(host).toLowerCase()}:${Number(porta)}`;
const daUrl = (url) => { const u = new URL(url); return destino(u.hostname, u.port || (u.protocol === 'https:' ? 443 : 80)); };

/**
 * Aborta a conexão TCP para fora da lista. Vale para fetch, http(s), route.fetch() e context.request.
 * O Playwright resolve o nome antes e conecta pelo IP, com o nome em `hostname`: esse par só passa se o nome está na lista e o IP
 * saiu da consulta dele. O IP sozinho, ou com outro nome, continua fora.
 */
export function bloquearRedeNode(livres = []) {
    const lista = new Set(livres.map(daUrl)), bloqueios = [], aprovados = new WeakSet(), resolvidos = new Set(), original = net.Socket.prototype.connect, consulta = dns.promises.lookup;
    dns.promises.lookup = async (nome, ...resto) => {
        const r = await consulta.call(dns.promises, nome, ...resto);
        for (const { address } of [].concat(r)) resolvidos.add(`${nome} ${address}`.toLowerCase());
        return r;
    };
    net.Socket.prototype.connect = function (...args) {
        const a = Array.isArray(args[0]) ? args[0] : args; // node:net entrega os argumentos já normalizados num vetor
        const o = typeof a[0] === 'object' && a[0] !== null ? a[0] : /^\d+$/.test(String(a[0])) ? { port: a[0], host: typeof a[1] === 'string' ? a[1] : 'localhost' } : { path: a[0] };
        if (o.path && !o.port) return original.apply(this, args); // pipe local entre processos
        const alvo = destino(o.host ?? 'localhost', o.port);
        const peloNome = o.hostname && lista.has(destino(o.hostname, o.port)) && resolvidos.has(`${o.hostname} ${o.host}`.toLowerCase());
        if (lista.has(alvo) || peloNome) { aprovados.add(this); return original.apply(this, args); }
        bloqueios.push(alvo);
        process.nextTick(() => this.destroy(Object.assign(new Error(`Rede bloqueada: ${alvo}`), { code: 'EC2FREDE' })));
        return this;
    };
    // Conexão aberta antes do bloqueio (keep-alive) é reutilizada sem passar por connect(): barra na escrita, por onde passam write() e end().
    const escrever = net.Socket.prototype._writeGeneric;
    net.Socket.prototype._writeGeneric = function (varios, dados, codificacao, fim) {
        const alvo = this.server || aprovados.has(this) || !this.remotePort ? null : destino(this.remoteAddress, this.remotePort);
        if (!alvo || lista.has(alvo)) return escrever.call(this, varios, dados, codificacao, fim);
        bloqueios.push(alvo);
        const erro = Object.assign(new Error(`Rede bloqueada: ${alvo}`), { code: 'EC2FREDE' });
        this.destroy(erro);
        fim(erro);
    };
    return { bloqueios, soltar: () => { dns.promises.lookup = consulta; net.Socket.prototype.connect = original; net.Socket.prototype._writeGeneric = escrever; } };
}

/** Segunda camada do Chromium: nome de host fora da lista não resolve. É por nome, não por porta: outra porta do mesmo host é com a guarda. */
export const argumentosRede = (livres) => [`--host-resolver-rules=${['MAP * ~NOTFOUND', ...new Set(livres.map((u) => `EXCLUDE ${new URL(u).hostname}`))].join(' , ')}`];

/** URL que age. `admin-plugins/executar` é proibida pelo guia da onda, por qualquer método. */
const ACOES = ['opcao', 'ajax_opcao', 'acao', 'action'];
const ROTA_PROIBIDA = /\/(?:signout|logout|sair)(?:\/|$)|\/admin-plugins\/executar(?:\/|$)/i;

/** Como o servidor lê: decodificado uma vez, sem barra repetida; na chave, sem espaço à esquerda nem colchetes. */
const caminhoLido = (u) => { let c = u.pathname; try { c = decodeURIComponent(c); } catch { /* sequência inválida: compara como veio */ } return c.replace(/\/{2,}/g, '/'); };
const valores = (params, chave) => [...params].filter(([k]) => k.trimStart().replace(/\[.*$/s, '').toLowerCase() === chave.toLowerCase()).map(([, v]) => v);

/** Motivo do bloqueio, ou null. POST só com `ajaxOpcao` em `leitura` e sem ação na URL; os demais métodos nunca. */
export function motivoDoBloqueio(metodo, url, corpo, livres, leitura = []) {
    const u = new URL(url);
    if (['data:', 'blob:', 'about:'].includes(u.protocol)) return null;
    if (!livres.some((l) => daUrl(l) === daUrl(url))) return 'externo';
    if (ROTA_PROIBIDA.test(caminhoLido(u))) return 'rota proibida';
    if (ACOES.some((a) => valores(u.searchParams, a).length)) return 'acao na url';
    const naUrl = valores(u.searchParams, 'ajaxOpcao');
    if (metodo === 'GET' || metodo === 'HEAD') return naUrl.length ? 'acao na url' : null;
    if (metodo !== 'POST') return `metodo ${metodo}`;
    const campos = /;\s*name="/.test(corpo || '') ? [...corpo.matchAll(/;\s*name="([^"]*)"\r?\n\r?\n([^\r\n]*)/g)].map((m) => [m[1], m[2]]) : new URLSearchParams(corpo || '');
    const opcoes = [...naUrl, ...valores(campos, 'ajaxOpcao')];
    return opcoes.length && opcoes.every((o) => leitura.includes(o)) ? null : `escrita ${opcoes.join(',') || 'sem ajaxOpcao'}`;
}

/** Guarda do contexto. Chame depois de abrir a página e antes do primeiro goto. POST grande ou binário, cujo corpo o Chromium não entrega, é barrado. */
export async function bloquearRedeNavegador(contexto, livres, { leitura = [] } = {}) {
    const bloqueios = [];
    const anotar = (metodo, url, motivo) => bloqueios.push({ metodo, url: url.split('?')[0].slice(0, 160), motivo });
    await contexto.route('**/*', async (rota) => {
        const p = rota.request(), motivo = motivoDoBloqueio(p.method(), p.url(), p.postData(), livres, leitura);
        if (!motivo) return rota.continue();
        anotar(p.method(), p.url(), motivo);
        return rota.abort('blockedbyclient');
    });
    await contexto.routeWebSocket(/.*/, (ws) => {
        const url = ws.url().replace(/^ws/, 'http');
        if (livres.some((l) => daUrl(l) === daUrl(url))) return ws.connectToServer();
        anotar('WS', ws.url(), 'externo');
        return ws.close();
    });
    // O Playwright não intercepta o destino de um redirecionamento. Nas páginas já abertas, o protocolo do Chromium examina todo pedido, antes da
    // rota acima; não dá para olhar só os desvios, porque os de fetch, XHR e imagem chegam sem `redirectedRequestId`. Nas páginas abertas depois,
    // o desvio só é denunciado.
    contexto.on('request', (p) => {
        const motivo = p.redirectedFrom() && motivoDoBloqueio(p.method(), p.url(), p.postData(), livres, leitura);
        if (motivo) anotar(p.method(), p.url(), `desvio: ${motivo}`);
    });
    for (const page of contexto.pages()) {
        const cdp = await contexto.newCDPSession(page);
        cdp.on('Fetch.requestPaused', ({ requestId, request: r }) => {
            const barrar = motivoDoBloqueio(r.method, r.url, r.postData, livres, leitura);
            if (barrar) anotar(r.method, r.url, barrar);
            cdp.send(barrar ? 'Fetch.failRequest' : 'Fetch.continueRequest', barrar ? { requestId, errorReason: 'BlockedByClient' } : { requestId }).catch(() => {}); // página fechada no meio
        });
        await cdp.send('Fetch.enable', { patterns: [{ urlPattern: '*' }] });
    }
    return bloqueios;
}

if (process.env.C2F_REDE_LIVRE) bloquearRedeNode(process.env.C2F_REDE_LIVRE.split(','));
