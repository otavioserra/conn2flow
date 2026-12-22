/**
 * REQ-397: verificador de identidade e bloqueio de rede, com controles negativos. Tudo em 127.0.0.1; nada vai ao Lab.
 *   npx playwright test tests/E2E/req397-identidade.spec.js --reporter=line
 */
import { chromium, expect, test } from '@playwright/test';
import { execFile } from 'node:child_process';
import dns from 'node:dns';
import http from 'node:http';
import net from 'node:net';
import path from 'node:path';
import { pathToFileURL } from 'node:url';
import { promisify } from 'node:util';
import { esperadoDaRota, exigirEstado, exigirTela, lerNaPagina, verificarEstado, verificarTela } from './apoio/identidade.js';
import { argumentosRede, bloquearRedeNavegador, bloquearRedeNode } from './apoio/rede.js';
import { subirServidor } from './apoio/servidor-req397.js';
import { ESTADOS, LARGURAS, NAVEGADOR, RAIZ, TELAS, abrir, esperado, preparar, rotas } from './apoio/telas-req397.js';

test.use(NAVEGADOR);
let servidor, rede;
test.beforeAll(async () => { servidor = await subirServidor(RAIZ); rede = bloquearRedeNode([servidor.base]); });
test.afterAll(() => { rede?.soltar(); servidor?.parar(); });

for (const idioma of ['pt-br', 'en']) test(`as rotas pendentes montam e se identificam (${idioma})`, async ({ page }) => {
    const conferir = await preparar(page, servidor.base);
    for (const tela of Object.keys(TELAS)) await abrir(page, esperado(servidor.base, tela, idioma));
    conferir();
});

for (const [tela, estados] of Object.entries(ESTADOS)) for (const largura of Object.keys(LARGURAS)) test(`estados de ${tela} em ${largura}`, async ({ page }) => {
    const conferir = await preparar(page, servidor.base), alvo = esperado(servidor.base, tela, 'pt-br');
    await page.setViewportSize(LARGURAS[largura]);
    for (const [nome, [acao, exige]] of Object.entries(estados)) await test.step(nome, async () => {
        await abrir(page, alvo);
        expect((await verificarEstado(page, alvo, { exige })).motivos, 'antes da ação o componente não está lá').toEqual([`componente ausente: ${exige}`]);
        await acao(page);
        await expect(page.locator(exige).filter({ visible: true }).first()).toBeVisible();
        await exigirEstado(page, alvo, { exige });
    });
    conferir();
});

test('Equipe não tem os estados widgets-carregados e menu-opcoes da Onda 3', async ({ page }) => {
    await preparar(page, servidor.base);
    await abrir(page, esperado(servidor.base, 'equipe', 'pt-br'));
    await expect(page.locator('[data-admin-main] summary, #dashboard-options, #dashboard-widgets-grid, .dashboard-widget-card')).toHaveCount(0);
});

// cenário do servidor => [tela, motivo, a URL final é outra?]
for (const [nome, cenario, tela, motivo, desvia, url] of [
    ['302 real: conta sem cota de equipe', 'sem-cota', 'equipe', 'caminho', true],
    ['302 real: página da lousa apagada, como no Lab', '', 'dashboard-pages/editar', 'caminho', true, 'dashboard-pages/editar/?id=lousa-apagada'],
    ['302 real: clonar página apagada', '', 'dashboard-pages/clonar', 'caminho', true, 'dashboard-pages/clonar/?id=lousa-apagada'],
    ['302 real: plugin inexistente', '', 'admin-plugins/editar', 'caminho', true, 'admin-plugins/editar/?id=nao-existe'],
    ['200 com página genérica', 'generica', 'equipe', 'generica', false],
    ['200 com página genérica na edição', 'generica', 'admin-plugins/editar', 'generica', false],
    ['200 com login', 'login', 'dashboard-pages', 'login', false],
    ['200 com a lista no lugar da edição', 'lista-no-lugar', 'admin-plugins/editar', 'opcao', false],
    ['200 com a lista no lugar da edição da lousa', 'lista-no-lugar', 'dashboard-pages/editar', 'opcao', false],
    ['200 com outro registro', 'outro-registro', 'dashboard-pages/editar', 'registro', false],
    ['200 com outro registro no clonar, que não o declara', 'outro-registro', 'dashboard-pages/clonar', 'marca ausente', false],
    ['200 com outro módulo', 'outro-modulo', 'admin-plugins', 'modulo', false],
]) test(`reprova em rota: ${nome}`, async ({ page }) => {
    await preparar(page, servidor.base, cenario);
    const alvo = esperado(servidor.base, tela, 'pt-br');
    if (url) { alvo.url = `${servidor.base}/${url}`; alvo.registro = new URL(alvo.url).searchParams.get('id'); }
    const resposta = await page.goto(alvo.url);
    expect(resposta.status(), 'o HTTP não denuncia nada').toBe(200);
    expect(page.url() !== alvo.url).toBe(desvia);
    const { ok, motivos } = await verificarTela(page, alvo, { resposta });
    expect(ok).toBe(false);
    expect(motivos.join('; ')).toContain(motivo);
    if (!desvia) expect(motivos.filter((m) => m.startsWith('url'))).toEqual([]);
    await expect(exigirTela(page, alvo, { resposta })).rejects.toThrow(alvo.url);
});

test('clonar sem marca não passa: a tela não diz qual é a origem', async ({ page }) => {
    await preparar(page, servidor.base);
    const alvo = esperado(servidor.base, 'dashboard-pages/clonar', 'pt-br');
    await page.goto(alvo.url);
    expect((await verificarTela(page, { ...alvo, marca: undefined })).motivos).toEqual(['registro sem prova: a tela não o declara e não foi dada uma marca']);
});

test('reprova em estado: desvio, página genérica 200, lista, outro registro, componente ausente e estado sem exigência', async ({ page }) => {
    await preparar(page, servidor.base);
    const alvo = esperado(servidor.base, 'dashboard-pages/editar', 'pt-br'), painel = '[data-admin-main]';
    const motivos = async (exige = painel) => (await verificarEstado(page, alvo, { exige })).motivos.join('; ');
    await abrir(page, alvo);
    expect(await motivos()).toBe('');
    expect(await motivos('#nao-existe')).toBe('componente ausente: #nao-existe');
    await expect(verificarEstado(page, alvo)).rejects.toThrow('Estado sem componente');
    // O estado se perde no meio da interação e o seletor genérico continua na tela.
    await page.goto(`${servidor.base}/equipe/`);
    expect(await motivos()).toContain('caminho');
    for (const [cenario, motivo] of [['sem-cota', 'caminho'], ['generica', 'generica'], ['lista-no-lugar', 'opcao'], ['outro-registro', 'registro'], ['outro-modulo', 'modulo']]) {
        await page.context().clearCookies();
        await abrir(page, alvo);
        await page.context().addCookies([{ name: 'req397', value: cenario, url: servidor.base }]);
        if (cenario === 'sem-cota') await page.goto(`${servidor.base}/equipe/`); else await page.reload();
        await expect(page.locator(painel), cenario).toBeVisible();
        expect(await motivos(), cenario).toContain(motivo);
        await expect(exigirEstado(page, alvo, { exige: painel }), cenario).rejects.toThrow('Tela errada');
    }
});

// Páginas montadas na hora, na URL certa e com o `gestor` certo: só o que se vê denuncia o erro.
const cru = async (page, url, corpo, opcao = 'listar') => {
    await page.unroute('**/*');
    await page.route('**/*', (r) => r.fulfill({ contentType: 'text/html', body: `<!DOCTYPE html><script>var gestor = ${JSON.stringify({ moduloId: new URL(url).pathname.split('/')[1], moduloOpcao: opcao, language: 'pt-br' })}</script>${corpo}` }));
    return page.goto(url);
};
test('reprova página cortada: erro fatal, painel vazio, painel ou título escondidos', async ({ page }) => {
    const alvo = esperado(servidor.base, 'admin-plugins', 'pt-br');
    for (const [corpo, motivos] of [
        ['<main data-admin-main><h1>Plugins</h1></main>', []],
        ['<main data-admin-main></main>', ['painel', 'titulo']],
        ['<main data-admin-main><p>Warning</p></main>', ['titulo']],
        ['<h1>Plugins</h1>', ['painel']],
        ['<main data-admin-main hidden><h1>Plugins</h1></main>', ['painel', 'titulo']],
        ['<h1>Fora</h1><main data-admin-main><h1 style="opacity:0">Plugins</h1><p>x</p></main>', ['titulo']],
    ]) expect((await verificarTela(page, alvo, { resposta: await cru(page, alvo.url, corpo) })).motivos, corpo).toEqual(motivos.map((m) => `${m} ausente ou invisível`));
    const inteira = '<main data-admin-main><h1>Plugins</h1><p>x</p>#</main>';
    for (const erro of ['<br /><b>Fatal error</b>:  Uncaught Error: x in /a.php:1\nStack trace:\n#0 {main}\n  thrown in <b>/a.php</b> on line <b>1</b><br />', '<b>Warning</b>:  Undefined variable $x in <b>/a.php</b> on line <b>2</b>', 'Deprecated: f() in /a.php on line 3']) {
        await cru(page, alvo.url, inteira.replace('#', () => erro));
        expect((await verificarTela(page, alvo)).motivos, erro).toEqual([expect.stringContaining('erro do PHP na tela')]);
        expect((await verificarTela(page, { ...alvo, dispensa: ['erro'] })).motivos).toEqual([]);
    }
    await cru(page, alvo.url, inteira.replace('#', '<p>Warning: this deletes the plugin</p>'));
    expect((await verificarTela(page, alvo)).motivos, 'texto comum não é erro').toEqual([]);
});

test('reprova outro log na tela de detalhe, e a marca só vale à vista', async ({ page }) => {
    const alvo = esperadoDaRota(rotas, `${servidor.base}/admin-atualizacoes/detalhe/?log=a.log`), marca = { seletor: 'code', texto: 'a.log' };
    const abrirCom = (miolo) => cru(page, alvo.url, `<main data-admin-main><h1>Detalhe</h1>${miolo}</main>`, alvo.opcao);
    await abrirCom('<code>b.log</code>');
    expect((await verificarTela(page, alvo)).motivos).toEqual([expect.stringContaining('parametro sem prova: log')]);
    expect((await verificarTela(page, alvo, { marca })).motivos).toEqual(['marca ausente']);
    await abrirCom('<code hidden>a.log</code>');
    expect((await verificarTela(page, alvo, { marca })).motivos).toEqual(['marca ausente']);
    await abrirCom('<code>a.log</code>');
    await exigirTela(page, alvo, { marca });
    await exigirTela(page, alvo, { marcas: { log: marca } });
    expect((await verificarTela(page, alvo, { marcas: { log: { seletor: 'code', texto: 'b.log' } } })).motivos).toEqual(['marca ausente: log']);
});

test('a tela de execução de plugins não abre: a guarda aborta antes do servidor', async ({ page }) => {
    const bloqueios = await bloquearRedeNavegador(page.context(), [servidor.base]);
    await expect(page.goto(`${servidor.base}/admin-plugins/executar/?id=plugin-exemplo`)).rejects.toThrow('ERR_BLOCKED_BY_CLIENT');
    expect(bloqueios).toEqual([expect.objectContaining({ metodo: 'GET', motivo: 'rota proibida' })]);
});

test.describe('bloqueio de rede', () => {
    /** Faz o papel do Lab: só conta quem chegou. `porta` é o servidor liberado, que também desvia para o vigia. */
    let vigia, porta, chegaram;
    const ouvir = (fn) => new Promise((ok) => { const s = http.createServer(fn).listen(0, '127.0.0.1', () => ok(s)); });
    const base = (s, host = '127.0.0.1') => `http://${host}:${s.address().port}`;
    test.beforeEach(async () => {
        rede.soltar();
        chegaram = [];
        vigia = await ouvir((q, r) => { chegaram.push(q.url); r.setHeader('Access-Control-Allow-Origin', '*'); r.end('vigia'); });
        vigia.on('upgrade', (q, s) => { chegaram.push(q.url); s.destroy(); });
        const destinos = { '/para-porta': `${base(vigia)}/para-porta`, '/para-rota': '/signout/', '/em-cadeia': '/para-rota', '/permitido': '/', '/para-acao': '/?opcao=excluir' };
        // `?v=` diz por qual caminho o navegador pediu e segue no desvio; os de POST desviam com 307, que repete o corpo.
        porta = await ouvir((q, r) => {
            q.resume();
            const u = new URL(q.url, base(vigia)), v = u.searchParams.get('v'), alvo = destinos[u.pathname], rotulo = v ? ` ${v}` : '';
            if (u.pathname === '/signout/') chegaram.push(`SAIDA${rotulo}`);
            if (u.searchParams.has('opcao')) chegaram.push(`ACAO${rotulo}`);
            if (alvo) return r.writeHead(v?.startsWith('post') ? 307 : 302, { Location: v ? `${alvo}${alvo.includes('?') ? '&' : '?'}v=${v}` : alvo }).end();
            if (u.pathname === '/desvio') return r.writeHead(302, { Location: `${base(vigia, 'localhost')}/desvio` }).end();
            r.setHeader('Content-Type', 'text/html').end('<!DOCTYPE html><title>porta</title><p>porta</p>');
        });
    });
    test.afterEach(async () => { for (const s of [vigia, porta]) { s.closeAllConnections(); await new Promise((ok) => s.close(ok)); } rede = bloquearRedeNode([servidor.base]); });

    /** Todos os caminhos pelos quais o Node do teste pede algo, inclusive o que vazou no BATCH-402. */
    const peloNode = async (page) => {
        const pegar = (p) => p.then(() => 'passou', (e) => String(e.cause?.code ?? e.code ?? e.message));
        await page.context().unrouteAll();
        let fetchDaRota;
        await page.context().route('**/rota', async (rota) => { fetchDaRota = await pegar(rota.fetch({ url: `${base(vigia)}/route.fetch` })); await rota.abort(); });
        await page.goto(`${base(porta)}/rota`).catch(() => {});
        return {
            fetch: await pegar(fetch(`${base(vigia)}/fetch`)),
            http: await pegar(new Promise((ok, erro) => http.get(`${base(vigia)}/http`, (r) => { r.resume(); ok(); }).on('error', erro))),
            pedido: await pegar(page.context().request.get(`${base(vigia)}/context.request`)),
            desviado: await pegar(fetch(`${base(porta)}/desvio`)),
            rota: fetchDaRota,
        };
    };

    // As conexões do primeiro turno ficam abertas (keep-alive): o segundo prova que elas também são cortadas.
    test('Node: sem o bloqueio todos chegam; com ele, nenhum, e o liberado segue', async ({ page }) => {
        expect(Object.values(await peloNode(page))).toEqual(Array(5).fill('passou'));
        expect(chegaram.sort()).toEqual(['/context.request', '/desvio', '/fetch', '/http', '/route.fetch']);
        chegaram.length = 0;
        const trava = bloquearRedeNode([base(porta)]);
        try {
            const r = await peloNode(page);
            for (const [caminho, valor] of Object.entries(r)) expect(valor, caminho).toMatch(/EC2FREDE|Rede bloqueada/);
            expect(await (await fetch(base(porta))).text()).toContain('porta');
            expect(trava.bloqueios.length).toBeGreaterThanOrEqual(5);
        } finally { trava.soltar(); }
        expect(chegaram).toEqual([]);
    });

    test('Node: processo filho herda o bloqueio por NODE_OPTIONS', async () => {
        const rodar = (env) => promisify(execFile)(process.execPath, ['-e', `fetch(${JSON.stringify(`${base(vigia)}/filho`)}).then(() => console.log('passou'), (e) => console.log(e.cause?.code))`], { env: { ...process.env, NODE_OPTIONS: '', ...env } });
        expect((await rodar({})).stdout.trim()).toBe('passou');
        expect(chegaram).toEqual(['/filho']);
        chegaram.length = 0;
        const modulo = pathToFileURL(path.join(RAIZ, 'tests/E2E/apoio/rede.js')).href;
        expect((await rodar({ C2F_REDE_LIVRE: base(porta), NODE_OPTIONS: `--import ${modulo}` })).stdout.trim()).toBe('EC2FREDE');
        expect(chegaram).toEqual([]);
    });

    // Nada é pedido antes do bloqueio: conexão reaproveitada cairia na escrita e esconderia a falta da checagem de nome ou de IP.
    test('Node: host liberado pelo nome passa no context.request; outro nome no mesmo IP, IP sozinho e IP não consultado, não', async ({ page }) => {
        const real = dns.promises.lookup, antes = dns.lookup;
        const falso = (nome) => /^(liberado|outro)\.invalid$/.test(nome);
        dns.promises.lookup = async (nome, o) => (falso(nome) ? (o?.family === 6 ? [] : [{ address: '127.0.0.1', family: 4 }]) : real(nome, o));
        const nome = (n) => `http://${n}.invalid:${vigia.address().port}/${n}`;
        const pedir = (url) => page.context().request.get(url).then(() => 'passou', (e) => (/Rede bloqueada/.test(e.message) ? 'barrado' : e.message));
        const direto = (host, hostname) => new Promise((ok) => { const s = net.connect({ host, hostname, port: vigia.address().port }, () => { s.destroy(); ok('passou'); }).on('error', (e) => ok(e.code)); });
        const trava = bloquearRedeNode([nome('liberado')]);
        try {
            expect(await direto('127.0.0.1', 'liberado.invalid'), 'IP que ainda não saiu da consulta').toBe('EC2FREDE');
            expect(await pedir(nome('outro')), 'consultado, mas fora da lista').toBe('barrado');
            expect(await pedir(nome('liberado'))).toBe('passou');
            expect(await direto('127.0.0.1', 'liberado.invalid'), 'agora saiu').toBe('passou');
            expect(await direto('127.0.0.2', 'liberado.invalid'), 'outro IP').toBe('EC2FREDE');
            expect(await pedir(`${base(vigia)}/ip`)).toBe('barrado');
        } finally { trava.soltar(); dns.promises.lookup = real; }
        expect(chegaram).toEqual(['/liberado']);
        expect(await pedir(nome('outro')), 'controle: sem o bloqueio, chega').not.toBe('barrado');
        expect(dns.lookup).toBe(antes);
    });

    test('navegador: 302 para outra porta do mesmo host ou para rota proibida não chega; sem a guarda, chega', async ({ browser }) => {
        const tentar = async (fechado) => {
            chegaram.length = 0;
            const contexto = await browser.newContext(), page = await contexto.newPage();
            const bloqueios = fechado ? await bloquearRedeNavegador(contexto, [base(porta)]) : [];
            await page.goto(`${base(porta)}/permitido`);
            await expect(page.locator('p')).toHaveText('porta');
            await page.evaluate(() => fetch('/para-rota').catch(() => {}));
            for (const u of ['/para-porta', '/para-rota', '/em-cadeia']) await page.goto(base(porta) + u).catch((e) => expect(e.message).toContain('ERR_BLOCKED_BY_CLIENT'));
            await contexto.close();
            return { chegaram: chegaram.filter((u) => u !== '/favicon.ico'), bloqueios: bloqueios.map((b) => b.motivo) };
        };
        expect(await tentar(false)).toEqual({ chegaram: ['SAIDA', '/para-porta', 'SAIDA', 'SAIDA'], bloqueios: [] });
        expect(await tentar(true)).toEqual({ chegaram: [], bloqueios: ['rota proibida', 'externo', 'rota proibida', 'rota proibida'] });
    });

    test('navegador: desvio de fetch, XHR e imagem, em GET 302 e em POST 307, não chega; sem a guarda, chega', async ({ browser }) => {
        const tentar = async (fechado) => {
            chegaram.length = 0;
            const contexto = await browser.newContext(), page = await contexto.newPage();
            const bloqueios = fechado ? await bloquearRedeNavegador(contexto, [base(porta)], { leitura: ['listar'] }) : [];
            await page.goto(base(porta));
            await page.evaluate(async () => {
                const body = 'ajaxOpcao=listar', headers = { 'Content-Type': 'application/x-www-form-urlencoded' };
                const xhr = (metodo, url) => new Promise((fim) => { const x = new XMLHttpRequest(); x.onloadend = fim; x.open(metodo, url); if (metodo === 'POST') x.setRequestHeader('Content-Type', headers['Content-Type']); x.send(metodo === 'POST' ? body : null); });
                for (const alvo of ['/para-porta', '/para-rota', '/para-acao']) {
                    await fetch(`${alvo}?v=fetch`).catch(() => {});
                    await xhr('GET', `${alvo}?v=xhr`);
                    await fetch(`${alvo}?v=post-fetch`, { method: 'POST', body, headers }).catch(() => {});
                    await xhr('POST', `${alvo}?v=post-xhr`);
                    await new Promise((fim) => { const i = new Image(); i.onload = i.onerror = fim; i.src = `${alvo}?v=imagem`; });
                }
            });
            await contexto.close();
            // Sem repetição: o Chromium pode pedir a mesma imagem duas vezes.
            return { chegaram: [...new Set(chegaram)].filter((u) => u !== '/favicon.ico'), bloqueios: [...new Set(bloqueios.map((b) => `${b.metodo} ${b.motivo}`))] };
        };
        const vias = ['fetch', 'xhr', 'post-fetch', 'post-xhr', 'imagem'], motivos = ['externo', 'rota proibida', 'acao na url'];
        expect(await tentar(false)).toEqual({ chegaram: ['/para-porta?v=', 'SAIDA ', 'ACAO '].flatMap((x) => vias.map((v) => x + v)), bloqueios: [] });
        expect(await tentar(true)).toEqual({ chegaram: [], bloqueios: motivos.flatMap((m) => [`GET ${m}`, `POST ${m}`]) });
    });

    test('navegador: imagem, fetch, WebSocket, navegação e desvio não chegam; sem a guarda, chegam', async () => {
        const tentar = async (fechado) => {
            chegaram.length = 0;
            const navegador = await chromium.launch({ args: fechado ? argumentosRede([base(porta)]) : [] });
            try {
                const contexto = await navegador.newContext(), bloqueios = fechado ? await bloquearRedeNavegador(contexto, [base(porta)]) : [];
                const page = await contexto.newPage();
                await page.goto(base(porta));
                await expect(page.locator('p')).toHaveText('porta');
                await page.evaluate(async (v) => {
                    await new Promise((fim) => { const i = new Image(); i.onload = i.onerror = fim; i.src = `${v}/img`; });
                    await fetch(`${v}/fetch`).catch(() => {});
                    await new Promise((fim) => { const w = new WebSocket(`${v.replace('http', 'ws')}/ws`); w.onclose = w.onerror = fim; });
                }, base(vigia));
                await page.goto(`${base(vigia)}/navegacao`).catch(() => {});
                const desvio = await (await contexto.newPage()).goto(`${base(porta)}/desvio`).then(() => 'passou', (e) => e.message.match(/ERR_\w+/)?.[0]);
                return { desvio, bloqueios: bloqueios.map((b) => b.motivo), chegaram: [...new Set(chegaram)].filter((u) => u !== '/favicon.ico').sort() };
            } finally { await navegador.close(); }
        };
        expect(await tentar(false)).toEqual({ desvio: 'passou', bloqueios: [], chegaram: ['/desvio', '/fetch', '/img', '/navegacao', '/ws'] });
        const r = await tentar(true);
        expect(r.chegaram).toEqual([]);
        expect(r.desvio).toBe('ERR_NAME_NOT_RESOLVED');
        expect(r.bloqueios).toEqual(['externo', 'externo', 'externo', 'externo', 'desvio: externo']);
    });
});

// Leitura e observação na mesma tarefa do navegador: nada da página roda no meio, e o que ela anima não entra na conta.
test('lerTela só lê: não faz pedido nem muda a tela', async ({ page }) => {
    await preparar(page, servidor.base);
    await abrir(page, esperado(servidor.base, 'equipe', 'pt-br'));
    const medir = (fn) => page.evaluate(`(() => {
        const olho = new MutationObserver(() => {}), dela = [window.fetch, XMLHttpRequest.prototype.send];
        let pedidos = 0;
        window.fetch = () => { pedidos++; return new Promise(() => {}); };
        XMLHttpRequest.prototype.send = () => { pedidos++; };
        olho.observe(document, { subtree: true, childList: true, attributes: true, characterData: true });
        try { (${fn})(); return { mudancas: olho.takeRecords().length, pedidos }; } finally { olho.disconnect(); [window.fetch, XMLHttpRequest.prototype.send] = dela; }
    })()`);
    expect(await medir(lerNaPagina)).toEqual({ mudancas: 0, pedidos: 0 });
    expect(await medir("() => { document.body.dataset.x = '1'; fetch('/x'); }"), 'o medidor acusa').toEqual({ mudancas: 1, pedidos: 1 });
});
