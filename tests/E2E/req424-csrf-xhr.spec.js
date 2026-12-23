/**
 * REQ-424: 403 de CSRF em XMLHttpRequest e $.ajax, no navegador de verdade. O chamador vê uma única resposta, a final, e uma
 * gravação recuperada executa uma vez. No próprio XHR, o Chromium chama os ouvintes na ordem de registro e o
 * Firefox chama antes os de captura: um dublê que só conhecia a segunda ordem já escondeu o defeito.
 *
 * `global.js` e jQuery são os do repositório. O servidor é fictício, para contar envios, renovações e gravações; o último teste
 * usa o Gestor real sobre SQLite. O Firefox entra se já estiver instalado.
 *
 *   npx playwright test tests/E2E/req424-csrf-xhr.spec.js --reporter=line
 *   C2F_GLOBAL_JS=<outro global.js>   roda contra outra versão
 */
import { chromium, expect, firefox, test } from '@playwright/test';
import fs from 'node:fs';
import http from 'node:http';
import path from 'node:path';
import { entrar, NAVEGADOR, subirGestor } from './apoio/gestor-sqlite.js';

test.use({ ...NAVEGADOR, trace: 'off' });

const RAIZ = path.resolve(__dirname, '../..');
const GLOBAL = process.env.C2F_GLOBAL_JS || path.join(RAIZ, 'gestor/assets/global/global.js');
const JQUERY = path.join(RAIZ, 'gestor/assets/vendor/jquery/3.7.1/jquery.min.js');
const MARCA = 'CSRF_INVALID_OR_EXPIRED';
const PAGINA = `<!doctype html><meta name="csrf-token" content="velho"><script src="/jquery.js"></script>
<script>var gestor = { raiz: '/', csrfToken: 'velho', language: 'pt-br' };</script><script src="/global.js"></script>
<script>
const TIPOS = ['readystatechange', 'loadstart', 'progress', 'load', 'loadend', 'error', 'abort', 'timeout'];
const anotar = (xhr, lista) => (e) => lista.push([e.type, xhr.readyState, xhr.status]);
/** Faz um POST e devolve tudo o que cada forma de ouvir recebeu: antes de open(), por on<evento> e depois de open(), em captura ou não. */
window.pedir = async ({ url = '/grava', corpo = 'a=1', async = true, prepara, durante, espera = 0 } = {}) => {
    const xhr = new XMLHttpRequest(), visto = { captura: [], antes: [], on: [], depois: [] };
    TIPOS.forEach((t) => { xhr.addEventListener(t, anotar(xhr, visto.captura), true); xhr.addEventListener(t, anotar(xhr, visto.antes)); xhr['on' + t] = anotar(xhr, visto.on); });
    const fim = new Promise((ok) => xhr.addEventListener('loadend', ok));
    xhr.open('POST', url, async);
    TIPOS.forEach((t) => xhr.addEventListener(t, anotar(xhr, visto.depois)));
    prepara?.(xhr);
    xhr.send(corpo);
    durante?.(xhr);
    if (async) await fim;
    await new Promise((ok) => setTimeout(ok, 150 + espera));
    return { ...visto, status: xhr.status, estado: xhr.readyState, resposta: xhr.responseType ? xhr.response : xhr.responseText,
        opcoes: [xhr.responseType, xhr.withCredentials, xhr.timeout] };
};
</script>`;

/** `renova`: o que a rota de token responde. O token aceito é sempre o último emitido, salvo nas rotas que sempre recusam. */
async function servidor({ renova = 'novo', atraso = 0 } = {}) {
    const s = { token: 'atual', renovacoes: 0, posts: [], gravacoes: 0, presas: [] };
    const app = http.createServer((req, res) => {
        const partes = [];
        req.on('data', (d) => partes.push(d));
        req.on('end', () => {
            const corpo = Buffer.concat(partes), rota = req.url.split('?')[0];
            const json = (status, dados, cab = {}) => { res.writeHead(status, { 'Content-Type': 'application/json', ...cab }); res.end(JSON.stringify(dados)); };
            if (req.method === 'OPTIONS') { res.writeHead(204, { 'Access-Control-Allow-Origin': '*', 'Access-Control-Allow-Headers': '*' }); return res.end(); }
            if (rota === '/jquery.js') return res.end(fs.readFileSync(JQUERY));
            if (rota === '/global.js') return res.end(fs.readFileSync(GLOBAL));
            if (rota === '/_gestor-csrf-token/') {
                s.renovacoes++;
                if (renova === 'presa') return s.presas.push(() => json(200, { status: 'success', token: s.token }));
                return setTimeout(() => {
                    if (renova === 'falha') return json(500, {});
                    if (renova === 'sempre-outro') s.token = `outro-${s.renovacoes}`;
                    json(200, { status: 'success', token: s.token });
                }, atraso);
            }
            if (req.method !== 'POST') { res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' }); return res.end(PAGINA); }
            s.posts.push({ rota, token: req.headers['x-csrf-token'], cab: req.headers, corpo: corpo.toString('latin1') });
            const recusar = (marcado) => json(403, { status: 'error', code: MARCA }, marcado ? { 'X-Gestor-Csrf-Error': MARCA } : {});
            if (rota === '/acl') return json(403, { message: 'Sem permissão' });
            if (rota === '/externo') return json(403, { code: MARCA }, { 'Access-Control-Allow-Origin': '*', 'Access-Control-Expose-Headers': '*', 'X-Gestor-Csrf-Error': MARCA });
            if (rota === '/recusa' || req.headers['x-csrf-token'] !== s.token) return recusar(rota !== '/marca-no-corpo');
            s.gravacoes++;
            setTimeout(() => json(200, { ok: s.gravacoes }), rota === '/devagar' ? 1500 : 0);
        });
    });
    await new Promise((ok) => app.listen(0, '127.0.0.1', ok));
    s.base = `http://127.0.0.1:${app.address().port}`;
    s.parar = () => { app.closeAllConnections(); return new Promise((ok) => app.close(ok)); };
    return s;
}

const conta = (eventos, tipo, estado) => eventos.filter(([t, e]) => t === tipo && (estado === undefined || e === estado)).length;

for (const motor of [chromium, firefox]) {
    test.describe(motor.name(), () => {
        test.skip(!fs.existsSync(motor.executablePath()), 'navegador não instalado');
        let navegador, s, page;
        test.beforeAll(async () => { navegador = await motor.launch(); });
        test.afterAll(() => navegador?.close());
        test.afterEach(async () => { await page?.close(); await s?.parar(); });
        const abrir = async (opcoes) => { s = await servidor(opcoes); page = await navegador.newPage(); await page.goto(s.base); };

        /** Uma resposta final em cada forma de ouvir, e nada do 403 intermediário. */
        const umaSo = (r, status, marcaNoCorpo = false) => {
            for (const forma of ['captura', 'antes', 'on', 'depois']) {
                const vistos = r[forma];
                expect(vistos.filter(([t]) => t === 'load' || t === 'loadend'), forma).toEqual([['load', 4, status], ['loadend', 4, status]]);
                expect(vistos.filter(([t, e]) => t === 'readystatechange' && e === 4), forma).toEqual([['readystatechange', 4, status]]);
                expect(conta(vistos, 'loadstart'), forma).toBe(1);
                expect(conta(vistos, 'readystatechange', 1), forma).toBe(forma === 'depois' ? 0 : 1);
                if (status !== 403 && !marcaNoCorpo) expect(vistos.filter(([, , st]) => st === 403), forma).toEqual([]);
            }
            expect(r.status).toBe(status);
        };

        test('recuperado: só o 200 chega, e a gravação executa uma vez', async () => {
            for (const url of ['/grava', '/marca-no-corpo']) {
                await abrir();
                umaSo(await page.evaluate((url) => pedir({ url }), url), 200, url !== '/grava');
                expect([s.posts.map((p) => p.token), s.gravacoes, s.renovacoes], url).toEqual([['velho', 'atual'], 1, 1]);
                await page.close(); await s.parar();
            }
        });

        test('não recuperável: só o 403 final, uma vez; token igual para e o teto vale', async () => {
            for (const [renova, envios, renovacoes] of [['falha', 1, 1], ['novo', 2, 2], ['sempre-outro', 4, 3]]) {
                await abrir({ renova });
                umaSo(await page.evaluate(() => pedir({ url: '/recusa' })), 403);
                expect([s.posts.length, s.renovacoes, s.gravacoes], renova).toEqual([envios, renovacoes, 0]);
                await page.close(); await s.parar();
            }
        });

        test('$.ajax: success, error, complete e eventos globais uma vez, com a resposta final', async () => {
            const ajax = (opcoes) => page.evaluate((o) => new Promise((ok) => {
                const v = []; $(document).on('ajaxSuccess ajaxError ajaxComplete', (e, x) => v.push([e.type, x.status]));
                $.ajax({ type: 'POST', url: '/grava', data: { a: 1 }, success: () => v.push('success'), error: (x, t) => v.push(['error', t]), complete: (x, t) => { v.push(['complete', t]); setTimeout(() => ok(v), 600); }, ...o });
            }), opcoes ?? {});
            await abrir();
            expect(await ajax()).toEqual(['success', ['ajaxSuccess', 200], ['complete', 'success'], ['ajaxComplete', 200]]);
            expect([s.posts.length, s.gravacoes]).toEqual([2, 1]);
            await page.close(); await s.parar();
            await abrir({ renova: 'falha' });
            expect(await ajax()).toEqual([['error', 'error'], ['ajaxError', 403], ['complete', 'error'], ['ajaxComplete', 403]]);
            expect([s.posts.length, s.gravacoes]).toEqual([1, 0]);
            await page.close(); await s.parar();
            // O prazo do jQuery vence durante a renovação: a gravação não acontece depois do erro.
            await abrir({ atraso: 400 });
            expect(await ajax({ timeout: 150 })).toEqual([['error', 'timeout'], ['ajaxError', 0], ['complete', 'timeout'], ['ajaxComplete', 0]]);
            expect([s.posts.length, s.gravacoes]).toEqual([1, 0]);
        });

        test('403 sem a marca passa direto; outra origem fica intocada', async () => {
            await abrir({ atraso: 5000 });
            umaSo(await page.evaluate(() => pedir({ url: '/acl' })), 403);
            const outra = await servidor();
            try {
                umaSo(await page.evaluate((url) => pedir({ url }), `${outra.base}/externo`), 403);
                expect(outra.posts).toHaveLength(1);
                expect([outra.posts[0].cab['x-csrf-token'], outra.posts[0].cab['x-gestor-language']]).toEqual([undefined, undefined]);
            } finally { await outra.parar(); }
            expect([s.posts.length, s.renovacoes]).toEqual([1, 0]);
        });

        test('a repetição leva cabeçalhos, corpo e opções; FormData com arquivo e progresso de envio', async () => {
            await abrir();
            const r = await page.evaluate(() => pedir({ corpo: 'nome=é&_csrf_token=velho&z=2', prepara: (x) => {
                x.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded'); x.setRequestHeader('X-Meu', '7');
                x.responseType = 'json'; x.withCredentials = true; x.timeout = 9000;
            } }));
            umaSo(r, 200);
            expect([r.resposta, r.opcoes]).toEqual([{ ok: 1 }, ['json', true, 9000]]);
            expect(Buffer.from(s.posts[1].corpo, 'latin1').toString()).toBe('nome=é&_csrf_token=atual&z=2');
            expect([s.posts[1].cab['x-meu'], s.posts[1].cab['content-type'].split(';')[0], s.posts[1].cab['x-gestor-language']]).toEqual(['7', 'application/x-www-form-urlencoded', 'pt-br']);

            await page.close(); await s.parar(); await abrir();
            const envio = await page.evaluate(async () => {
                const f = new FormData(), up = []; f.append('_csrf_token', 'velho'); f.append('arquivo', new File(['x'.repeat(300000)], 'foto.png'));
                const r = await pedir({ corpo: f, prepara: (x) => { x.upload.onprogress = (e) => up.push(e.loaded === e.total); } });
                return { ...r, completou: up.at(-1) };
            });
            umaSo(envio, 200);
            expect([envio.completou, s.gravacoes]).toEqual([true, 1]);
            expect(s.posts[1].corpo).toContain('filename="foto.png"');
            expect(s.posts[1].corpo.length).toBeGreaterThan(300000);
            expect(s.posts[1].corpo).toMatch(/name="_csrf_token"\r\n\r\natual\r\n/);
        });

        test('abort e timeout durante a renovação encerram sem repetir; timeout também vale para a repetição', async () => {
            const casos = [['abort', 300, 0], ['timeout', 600, 200]];
            for (const [tipo, atraso, prazo] of casos) {
                await abrir({ atraso });
                const r = await page.evaluate((prazo) => pedir({ espera: 700, prepara: (x) => { if (prazo) x.timeout = prazo; },
                    durante: (x) => { if (!prazo) setTimeout(() => x.abort(), 150); } }), prazo);
                for (const forma of ['captura', 'antes', 'on', 'depois']) {
                    expect(r[forma].filter(([t]) => ['load', 'error', 'abort', 'timeout', 'loadend'].includes(t)), `${tipo} ${forma}`).toEqual([[tipo, 0, 0], ['loadend', 0, 0]]);
                }
                expect([r.status, s.posts.length, s.gravacoes], tipo).toEqual([0, 1, 0]);
                await page.close(); await s.parar();
            }
            await abrir();
            const r = await page.evaluate(() => pedir({ url: '/devagar', prepara: (x) => { x.timeout = 500; } }));
            expect([conta(r.on, 'timeout'), conta(r.on, 'load'), conta(r.on, 'loadend'), s.posts.length]).toEqual([1, 0, 1, 2]);
        });

        test('renovação sem resposta: o 403 chega em 15 s, uma vez; a resposta tardia não reenvia e a tentativa seguinte renova', async () => {
            s = await servidor({ renova: 'presa' }); page = await navegador.newPage();
            await page.clock.install(); await page.goto(s.base);
            await page.evaluate(() => {
                window.fim = []; window.ajax = [];
                pedir().then((r) => fim.push(r));
                $.ajax({ type: 'POST', url: '/grava', success: () => ajax.push('success'), error: (x) => ajax.push(x.status) });
                fetch('/grava', { method: 'POST' }).then((r) => ajax.push('fetch ' + r.status));
            });
            await expect.poll(() => [s.posts.length, s.presas.length]).toEqual([3, 1]);
            await page.clock.fastForward(10_000);
            expect(await page.evaluate(() => [fim.length, ajax.length])).toEqual([0, 0]);
            await page.clock.fastForward(5_000);
            await expect.poll(() => page.evaluate(() => [fim.length, [...ajax].sort()])).toEqual([1, [403, 'fetch 403']]);
            s.presas[0]();
            await page.clock.runFor(1_000);
            umaSo(await page.evaluate(() => fim[0]), 403);
            expect([s.posts.length, s.gravacoes, await page.evaluate(() => ajax.length)]).toEqual([3, 0, 2]);

            const seguinte = page.evaluate(() => pedir());
            await expect.poll(() => s.presas.length).toBe(2);
            s.presas[1]();
            umaSo(await seguinte, 200);
            expect([s.posts.length, s.gravacoes]).toEqual([5, 1]);
        });

        test('exceção no open() ou no send() do reenvio: um erro só, e o objeto continua utilizável', async () => {
            for (const metodo of ['open', 'send']) {
                await abrir();
                const r = await page.evaluate(async (metodo) => {
                    let x, n = 0;
                    const r = structuredClone(await pedir({ prepara: (y) => { x = y; y[metodo] = function (...a) { if (++n > (metodo === 'send' ? 1 : 0)) throw new Error('reenvio'); return XMLHttpRequest.prototype[metodo].apply(this, a); }; } }));
                    delete x[metodo];
                    r.depoisDoErro = await new Promise((ok) => { x.onload = () => ok(x.status); x.open('POST', '/grava'); x.send(); });
                    return r;
                }, metodo);
                for (const forma of ['captura', 'antes', 'on', 'depois']) {
                    expect(r[forma].filter(([t]) => ['load', 'error', 'abort', 'timeout', 'loadend'].includes(t)).map(([t, , st]) => [t, st]), `${metodo} ${forma}`).toEqual([['error', 0], ['loadend', 0]]);
                }
                expect([r.status, r.depoisDoErro, s.gravacoes], metodo).toEqual([0, 200, 1]);
                await page.close(); await s.parar();
            }
        });

        test('XHR síncrono não repete; a mesma instância serve de novo, inclusive durante a renovação', async () => {
            await abrir({ atraso: 200 });
            const r = await page.evaluate(() => pedir({ async: false }));
            expect([r.status, conta(r.on, 'load'), s.posts.length, s.renovacoes]).toEqual([403, 1, 1, 0]);

            const visto = await page.evaluate(async () => {
                const x = new XMLHttpRequest(), v = [], vez = (url) => new Promise((ok) => { x.onload = () => { v.push([url, x.status]); ok(); }; x.open('POST', url); x.send(url); });
                await vez('/grava?1');
                document.querySelector('meta').content = gestor.csrfToken = 'velho';
                await vez('/grava?2');
                // Terceira largada durante a renovação da segunda leva: só a última responde.
                document.querySelector('meta').content = gestor.csrfToken = 'velho';
                x.onload = () => v.push(['descartada', x.status]);
                x.open('POST', '/grava?3'); x.send('descartada');
                await new Promise((ok) => setTimeout(ok, 100));
                await vez('/grava?4');
                await new Promise((ok) => setTimeout(ok, 400));
                return v;
            });
            expect(visto).toEqual([['/grava?1', 200], ['/grava?2', 200], ['/grava?4', 200]]);
            expect(s.gravacoes).toBe(3);
            expect(s.posts.filter((p) => p.corpo === 'descartada')).toHaveLength(1);
        });
    });
}

test.describe('Gestor real', () => {
    test.describe.configure({ timeout: 90_000 });
    let gestor;
    test.beforeAll(async () => { gestor = await subirGestor(); });
    test.afterAll(() => gestor?.parar());

    test('$.ajax que grava com token vencido: a tela recebe sucesso e o servidor aceita uma única gravação', async ({ page }) => {
        const lado = gestor.ligada;
        await entrar(page, lado, 901);
        if (process.env.C2F_GLOBAL_JS) await page.route(/\/global\/global(\.min)?\.js/, (r) => r.fulfill({ contentType: 'text/javascript', body: fs.readFileSync(GLOBAL) }));
        await page.goto(`${lado.base}/dashboard/`, { waitUntil: 'load' });
        const rede = [];
        page.on('response', (r) => { if (r.request().postData()?.includes('dashboard_densidade')) rede.push(r.status()); });
        const tela = await page.evaluate(() => new Promise((ok) => {
            const v = [];
            document.querySelector('meta[name="csrf-token"]').content = gestor.csrfToken = '0'.repeat(64);
            window.jQuery.ajax({ type: 'POST', url: gestor.raiz + 'dashboard/', dataType: 'json', data: { opcao: 'inicio', ajax: 'sim', ajaxOpcao: 'salvar-preferencias', chave: 'dashboard_densidade', valor: 'p' },
                success: (d) => v.push(['success', d.status]), error: (x) => v.push(['error', x.status]), complete: () => setTimeout(() => ok(v), 1500) });
        }));
        expect(tela).toEqual([['success', expect.stringMatching(/^(ok|success)$/i)]]);
        expect(rede).toEqual([403, 200]);
        await page.reload({ waitUntil: 'load' });
        expect(await page.evaluate(() => gestor.dashboard_user_prefs.densidade)).toBe('p');
    });
});
