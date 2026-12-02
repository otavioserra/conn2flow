// REQ-322 / BATCH-331 — validação no Lab (Central e Distribuído) com Chromium.
// Uso: node memory/validation/req322/lab.cjs <fase>
//   fase "antes":  provedores ligados e ainda não testados → nenhum botão social no /signin/.
//   fase "teste":  clica "Testar conexão" (Google e Meta) com as credenciais já gravadas no Lab.
//   fase "depois": /signin/ com o login social primeiro (1280 e 390 px), guias, /usuarios/.
// Sessão: ./c2f auth:cookie --project=<id> --out=temp/req322/<alvo>.txt (central.txt / distribuido.txt).
const assert = require('node:assert/strict');
const fs = require('node:fs');
const { chromium } = require('@playwright/test');

const out = 'temp/req322';
const fase = process.argv[2] || 'depois';
const alvos = {
    central: 'https://conn2flow.local',
    distribuido: 'https://distribuido-conn2flow.local',
};
const report = { fase, checks: [], failures: [] };

function cookies(alvo, origin) {
    const arquivo = out + '/' + alvo + '.txt';
    if (!fs.existsSync(arquivo)) return [];
    const domain = new URL(origin).hostname;
    return fs.readFileSync(arquivo, 'utf8').split(/\r?\n/)
        .map(line => line.replace(/^#HttpOnly_/, ''))
        .filter(line => line && !line.startsWith('#'))
        .map(line => line.split('\t'))
        .filter(parts => parts.length >= 7)
        .map(([, , path, , , name, value]) => ({ domain, path, name, value, secure: true }));
}

async function abrir(browser, alvo, width, autenticado) {
    const origin = alvos[alvo];
    const context = await browser.newContext({ ignoreHTTPSErrors: true, viewport: { width, height: 900 } });
    if (autenticado) await context.addCookies(cookies(alvo, origin));
    const page = await context.newPage();
    const errors = [];
    page.on('pageerror', error => errors.push(String(error.message || error)));
    return { origin, context, page, errors };
}

async function check(nome, fn) {
    try {
        const dados = await fn();
        report.checks.push({ nome, ok: true, ...dados });
    } catch (error) {
        report.failures.push({ nome, erro: String(error.message || error).slice(0, 400) });
    }
}

async function signin(browser, alvo, lang, width, esperado) {
    const { origin, context, page, errors } = await abrir(browser, alvo, width, false);
    try {
        const url = origin + (lang === 'en' ? '/en' : '') + '/signin/';
        const resposta = await page.goto(url, { waitUntil: 'networkidle' });
        assert.equal(resposta.status(), 200, url);
        const dados = await page.evaluate(() => {
            const botoes = [...document.querySelectorAll('[data-login-social]')];
            const form = document.querySelector('#_gestor-form-logar');
            const usuario = document.querySelector('#c2f-usuario');
            const ultimoSocial = botoes[botoes.length - 1];
            return {
                provedores: botoes.map(b => b.dataset.loginSocial),
                svgs: botoes.map(b => b.querySelectorAll('svg path').length),
                alturas: botoes.map(b => Math.round(b.getBoundingClientRect().height)),
                larguras: botoes.map(b => Math.round(b.getBoundingClientRect().width)),
                socialAntesDoUsuario: !!(ultimoSocial && usuario
                    && (ultimoSocial.compareDocumentPosition(usuario) & Node.DOCUMENT_POSITION_FOLLOWING)),
                overflow: document.documentElement.scrollWidth > window.innerWidth,
                cru: /#(rotulo|url|sigla|cor)#/.test(form ? form.innerHTML : ''),
            };
        });
        await page.screenshot({ path: `${out}/signin-${alvo}-${lang}-${width}.png`, fullPage: true });
        assert.deepEqual(dados.provedores, esperado, 'provedores visíveis');
        assert.equal(dados.cru, false, 'marcador cru no formulário');
        assert.equal(dados.overflow, false, 'overflow horizontal');
        if (esperado.length) {
            assert.equal(dados.socialAntesDoUsuario, true, 'login social antes do campo de usuário');
            assert.ok(dados.alturas.every(h => h === 44), 'altura 44 px: ' + dados.alturas);
        }
        assert.deepEqual(errors, []);
        return { alvo, lang, width, ...dados };
    } finally {
        await context.close();
    }
}

async function ambiente(browser, alvo, lang, width) {
    const { origin, context, page, errors } = await abrir(browser, alvo, width, true);
    try {
        const url = origin + (lang === 'en' ? '/en' : '') + '/admin-environment/';
        const resposta = await page.goto(url, { waitUntil: 'networkidle' });
        assert.equal(resposta.status(), 200, url);
        assert.equal(new URL(page.url()).pathname.replace(/^\/en/, ''), '/admin-environment/', 'sem sessão: ' + page.url());
        const html = await page.content();
        const crus = html.match(/#(oauth|auth-(google|meta))-[a-z-]+#/g) || [];
        await page.evaluate(() => {
            const painel = document.querySelector('#auth-google-section').closest('.admin-environment-panel');
            document.querySelector('.admin-environment-tab[data-tab="' + painel.dataset.tab + '"]').click();
        });
        const estado = () => page.evaluate(() => ['google', 'meta'].map(p => {
            const secao = document.querySelector('#auth-' + p + '-section');
            const guia = secao.querySelector('details[name="oauth-guide"]');
            const campoUri = document.querySelector('#oauth_' + p + '_redirect_uri');
            return {
                p,
                ligado: document.querySelector('#auth_method_' + p + '_active').checked,
                secaoVisivel: secao.getClientRects().length > 0,
                guiaNaSecao: !!guia,
                uri: campoUri.value,
                testado: secao.querySelector('[data-oauth-test-status]').dataset.tested,
            };
        }));
        const inicial = await estado();
        for (const e of inicial) {
            assert.equal(e.secaoVisivel, e.ligado, e.p + ': guia/campos acompanham o switch');
            assert.ok(e.guiaNaSecao, e.p + ': guia dentro da seção');
            assert.match(e.uri, new RegExp('^' + origin.replace(/[.]/g, '\\.') + '/oauth-callback/\\?provider=' + e.p + '$'));
        }
        // Desligar o switch esconde guia + campos e invalida o selo; religar mostra de novo.
        await page.click('#auth_method_google_active');
        const desligado = (await estado())[0];
        await page.click('#auth_method_google_active');
        const religado = (await estado())[0];
        // O primeiro clique inverte o switch (o Distribuído começa com o Google desligado).
        assert.equal(desligado.secaoVisivel, !inicial[0].ligado);
        if (inicial[0].ligado) assert.equal(desligado.testado, 'false', 'desligar invalida o selo');
        assert.equal(religado.secaoVisivel, inicial[0].ligado);
        await page.screenshot({ path: `${out}/env-${alvo}-${lang}-${width}.png`, fullPage: false });
        assert.deepEqual(errors, []);
        return { alvo, lang, width, crus: crus.length, inicial, desligado: desligado.secaoVisivel };
    } finally {
        await context.close();
    }
}

async function testarConexao(browser, alvo) {
    const { origin, context, page, errors } = await abrir(browser, alvo, 1280, true);
    try {
        await page.goto(origin + '/admin-environment/', { waitUntil: 'networkidle' });
        await page.evaluate(() => {
            const painel = document.querySelector('#auth-google-section').closest('.admin-environment-panel');
            document.querySelector('.admin-environment-tab[data-tab="' + painel.dataset.tab + '"]').click();
        });
        const resultado = {};
        for (const p of ['google', 'meta']) {
            const [resposta] = await Promise.all([
                page.waitForResponse(r => r.request().method() === 'POST' && (r.request().postData() || '').includes('ajaxOpcao=testar-oauth')),
                page.click(`[data-oauth-test="${p}"]`),
            ]);
            const json = await resposta.json();
            resultado[p] = { status: json.status, code: json.code, selo: await page.getAttribute(`[data-oauth-test-status="${p}"]`, 'data-tested') };
        }
        assert.deepEqual(errors, []);
        return { alvo, resultado };
    } finally {
        await context.close();
    }
}

async function usuarios(browser, alvo, lang) {
    const { origin, context, page, errors } = await abrir(browser, alvo, 1280, true);
    try {
        const url = origin + (lang === 'en' ? '/en' : '') + '/usuarios/';
        const resposta = await page.goto(url, { waitUntil: 'networkidle' });
        assert.equal(resposta.status(), 200);
        const cabecalhos = await page.$$eval('table thead th', ths => ths.map(th => th.textContent.trim()).filter(Boolean));
        const celulaEmail = await page.$$eval('table tbody tr td', tds => tds.some(td => /@/.test(td.textContent)));
        assert.ok(cabecalhos.some(t => /^e-?mail$/i.test(t)), 'coluna E-mail: ' + cabecalhos.join('|'));
        assert.ok(!cabecalhos.some(t => /Nome da Conta|Account Name/i.test(t)), 'coluna antiga ainda presente');
        assert.ok(celulaEmail, 'nenhuma célula com e-mail');
        assert.deepEqual(errors, []);
        return { alvo, lang, cabecalhos };
    } finally {
        await context.close();
    }
}

(async () => {
    fs.mkdirSync(out, { recursive: true });
    const browser = await chromium.launch();
    try {
        if (fase === 'antes') {
            for (const lang of ['pt-br', 'en']) await check('signin sem teste ' + lang, () => signin(browser, 'central', lang, 1280, []));
        }
        if (fase === 'teste') {
            await check('testar conexão central', () => testarConexao(browser, 'central'));
        }
        if (fase === 'depois') {
            const esperado = JSON.parse(process.env.C2F_REQ322_PROVEDORES || '["google","meta"]');
            for (const lang of ['pt-br', 'en']) {
                for (const width of [1280, 390]) {
                    await check(`signin ${lang} ${width}`, () => signin(browser, 'central', lang, width, esperado));
                    await check(`ambiente ${lang} ${width}`, () => ambiente(browser, 'central', lang, width));
                }
                await check('usuarios ' + lang, () => usuarios(browser, 'central', lang));
            }
            if (fs.existsSync(out + '/distribuido.txt')) {
                await check('ambiente distribuido', () => ambiente(browser, 'distribuido', 'pt-br', 1280));
                await check('usuarios distribuido', () => usuarios(browser, 'distribuido', 'pt-br'));
            }
        }
    } finally {
        await browser.close();
        fs.writeFileSync(`memory/validation/req322/lab-${fase}.json`, JSON.stringify(report, null, 2) + '\n');
        console.log(JSON.stringify({ fase, ok: report.checks.length, falhas: report.failures }, null, 2));
        process.exitCode = report.failures.length ? 1 : 0;
    }
})();
