const assert = require('node:assert/strict');
const fs = require('node:fs');
const { chromium } = require('playwright');

const CENTRAL = 'https://conn2flow.local';
const CLIENTE = 'https://distribuido-conn2flow.local';
const OPERADOR = 'distribuido@conn2flow.local';
const RESTRITOS = ['orders', 'products', 'subscriptions', 'gateways-pagamentos'];
const EXCECOES = ['marketplace', 'user-subscription', 'minha-hospedagem'];
const resultados = {};

function cookies(jar) {
    return fs.readFileSync(jar, 'utf8').split(/\r?\n/)
        .map(linha => linha.replace(/^#HttpOnly_/, ''))
        .filter(linha => linha && !linha.startsWith('#')).map(linha => linha.split('\t'))
        .filter(campos => campos.length >= 7)
        .map(([domain, , path, , , name, value]) => ({ domain, path, name, value, secure: true }));
}

async function login(alvo) {
    assert.ok(process.env.REQ317_OWNER_PASS, 'Provide the Central sign-in password or seed the Lab session before running the iframe check.');
    await alvo.locator('input[name=usuario]').fill(OPERADOR);
    await alvo.locator('input[name=senha]').fill(process.env.REQ317_OWNER_PASS);
    await alvo.locator('form button[type=submit],form .login-button,form button').first().click();
}

async function linksDaPagina(pagina) {
    return pagina.locator('aside a[href], nav a[href], [data-admin-main] a[href], [data-module-id]')
        .evaluateAll(elementos => elementos.map(el => el.dataset.moduleId || new URL(el.href, location.origin).pathname));
}

async function main() {
    for (const variavel of ['REQ317_CLIENT_JAR', 'REQ317_ADMIN_JAR', 'REQ317_OUTPUT']) {
        assert.ok(process.env[variavel], `${variavel} is required`);
    }
    const browser = await chromium.launch({ executablePath: process.env.REQ317_CHROME, headless: true });
    try {
        const central = await browser.newContext({ ignoreHTTPSErrors: true });
        const paginaCentral = await central.newPage();
        if (process.env.REQ317_OWNER_JAR) {
            await central.addCookies(cookies(process.env.REQ317_OWNER_JAR));
        } else {
            await paginaCentral.goto(`${CENTRAL}/signin/`);
            await login(paginaCentral);
            await paginaCentral.waitForURL(url => !url.pathname.startsWith('/signin/'));
        }
        const painel = await paginaCentral.goto(`${CENTRAL}/dashboard/`);
        assert.equal(painel.status(), 200);
        assert.equal(new URL(paginaCentral.url()).pathname, '/dashboard/');
        await paginaCentral.locator('[data-admin-main]').first().waitFor();
        const links = await linksDaPagina(paginaCentral);
        resultados.direto = {};
        for (const modulo of RESTRITOS) {
            const html = await central.request.get(`${CENTRAL}/${modulo}/`, { maxRedirects: 0 });
            const ajax = await central.request.get(`${CENTRAL}/${modulo}/?ajax=sim&ajaxOpcao=listar`, { maxRedirects: 0 });
            const json = await ajax.json();
            const mostrado = links.some(link => link === modulo || link.startsWith(`/${modulo}/`));
            resultados.direto[modulo] = { pagina: html.status(), ajax: ajax.status(), codigo: json.message, menuOuDashboard: mostrado };
            assert.deepEqual(resultados.direto[modulo], { pagina: 403, ajax: 403, codigo: 'sem-permissao', menuOuDashboard: false });
        }

        resultados.excecoes = {};
        for (const modulo of EXCECOES) {
            const resposta = await central.request.get(`${CENTRAL}/${modulo}/`);
            resultados.excecoes[modulo] = resposta.status();
            assert.equal(resposta.status(), 200, modulo);
            assert.equal(new URL(resposta.url()).pathname.startsWith('/signin/'), false, modulo);
        }

        const admin = await browser.newContext({ ignoreHTTPSErrors: true });
        await admin.addCookies(cookies(process.env.REQ317_ADMIN_JAR));
        const diretoAdmin = await admin.request.get(`${CENTRAL}/orders/`);
        resultados.adminOrders = diretoAdmin.status();
        assert.equal(diretoAdmin.status(), 200);
        assert.equal(new URL(diretoAdmin.url()).pathname, '/orders/');

        const cliente = await browser.newContext({ ignoreHTTPSErrors: true });
        await cliente.addCookies(cookies(process.env.REQ317_CLIENT_JAR));
        const paginaCliente = await cliente.newPage();
        const documentos = new Map();
        paginaCliente.on('response', resposta => {
            if (resposta.request().resourceType() === 'document') documentos.set(new URL(resposta.url()).pathname, resposta.status());
        });
        const iframe = () => paginaCliente.frames().find(frame => frame.parentFrame() === paginaCliente.mainFrame());
        resultados.iframe = {};
        for (const modulo of ['orders', 'products']) {
            const moldura = await paginaCliente.goto(`${CLIENTE}/${modulo}/`);
            assert.equal(moldura.status(), 200);
            const localizador = paginaCliente.frameLocator('.c2f-md-iframe');
            const caminho = new RegExp(`^/_distributed/run/[0-9a-f]{64}/${modulo}/`);
            const frame = iframe();
            try {
                await frame.waitForURL(url => url.origin === CENTRAL && (caminho.test(url.pathname) || url.pathname.endsWith('/signin/')));
                if (new URL(frame.url()).pathname.endsWith('/signin/')) await login(localizador);
                await frame.waitForURL(url => url.origin === CENTRAL && caminho.test(url.pathname));
                assert.equal(new URL(paginaCliente.url()).origin, CLIENTE);
                const http = documentos.get(new URL(frame.url()).pathname);
                assert.equal(http, 200);
                const lista = await frame.evaluate(async () => {
                    const url = new URL(location.href);
                    url.searchParams.set('ajax', 'sim');
                    url.searchParams.set('opcao', 'listar');
                    url.searchParams.set('ajaxOpcao', 'listar');
                    url.searchParams.set('draw', '1');
                    url.searchParams.set('start', '0');
                    url.searchParams.set('length', '1');
                    const resposta = await fetch(url);
                    const dados = await resposta.json();
                    return { http: resposta.status, registros: dados.recordsFiltered, lista: Array.isArray(dados.data) };
                });
                assert.equal(lista.http, 200);
                assert.equal(lista.lista, true);
                assert.ok(Number.isFinite(Number(lista.registros)));
                resultados.iframe[modulo] = { moldura: moldura.status(), http, contextoCorreto: true, lista };
            } catch (erro) {
                const url = new URL(frame.url());
                resultados.iframe[modulo] = { caminho: url.pathname.replace(/[0-9a-f]{64}/g, '[contexto]'), http: documentos.get(url.pathname) };
                throw erro;
            }
        }
        return resultados;
    } finally {
        await browser.close();
        fs.writeFileSync(process.env.REQ317_OUTPUT, `${JSON.stringify(resultados, null, 2)}\n`);
    }
}

main().catch(erro => {
    console.error(erro.message.replace(/[a-f0-9]{40,}/g, '[contexto]'));
    process.exitCode = 1;
});
