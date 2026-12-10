// REQ-348 / BATCH-358 — Editar/Clonar registro `en` com o painel em pt-br (record_lang) no Lab.
// Uso: node memory/validation/evidence-req348/lab.cjs <cookies.txt> [rota] [prefixo-saida]
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require('../../../node_modules/playwright');

const base = 'https://conn2flow.local';
const saida = __dirname;
const rota = process.argv[3] || '/admin-paginas/';
const prefixo = process.argv[4] || rota.replace(/\//g, '');
const cookies = fs.readFileSync(process.argv[2], 'utf8').split(/\r?\n/)
    .filter(l => l.startsWith('#HttpOnly_') || (l && !l.startsWith('#')))
    .map(l => {
        const [domain, , p, secure, expires, name, value] = l.replace(/^#HttpOnly_/, '').split('\t');
        return { domain, path: p, secure: secure === 'TRUE', expires: Number(expires), name, value };
    });

const larguras = [1280, 390];
const CHAVE = 'c2f-interface-list-language';

function esperarListar(pagina) {
    return pagina.waitForResponse(r => r.request().method() === 'POST'
        && new URLSearchParams(r.request().postData() || '').get('ajaxOpcao') === 'listar');
}

async function painel(pagina) {
    return pagina.evaluate(() => ({
        gestorLanguage: window.gestor && window.gestor.language,
        htmlLang: document.documentElement.lang,
        caminho: location.pathname,
        recordLang: new URLSearchParams(location.search).get('record_lang'),
        aviso: (document.querySelector('[data-record-lang]') || {}).textContent || '',
        avisoIdioma: (document.querySelector('[data-record-lang]') || { dataset: {} }).dataset.recordLang || '',
        botaoSalvar: ((document.querySelector('#_gestor-interface-edit-button, #_gestor-interface-insert-button') || {}).textContent || '').trim(),
        action: (document.querySelector('form.interfaceFormPadrao') || {}).action || '',
        nome: (document.querySelector('form.interfaceFormPadrao [name="pagina-nome"], form.interfaceFormPadrao [name="nome"], form.interfaceFormPadrao [name="name"]') || {}).value || '',
        rolagemHorizontal: document.documentElement.scrollWidth - window.innerWidth,
        // Rodada 4: espaço entre o aviso e o elemento seguinte (o operador viu o aviso encostado).
        avisoEspaco: (() => {
            const aviso = document.querySelector('[data-record-lang]');
            const proximo = aviso && aviso.nextElementSibling;
            return proximo ? Math.round(proximo.getBoundingClientRect().top - aviso.getBoundingClientRect().bottom) : null;
        })(),
    }));
}

(async () => {
    const navegador = await chromium.launch();
    const resultado = { data: new Date().toISOString(), rota, casos: [] };
    let falhas = 0;
    for (const largura of larguras) {
        const contexto = await navegador.newContext({ ignoreHTTPSErrors: true, viewport: { width: largura, height: 900 } });
        await contexto.addCookies(cookies);
        const pagina = await contexto.newPage();
        const erros = [];
        const http = [];
        pagina.on('pageerror', e => erros.push('pageerror: ' + e.message));
        pagina.on('console', m => { if (m.type() === 'error') erros.push('console: ' + m.text()); });
        pagina.on('response', r => { if (r.status() >= 400) http.push(r.status() + ' ' + r.url()); });
        const caso = { largura };
        try {
            await pagina.goto(base + rota, { waitUntil: 'networkidle' });
            await pagina.evaluate((k) => localStorage.setItem(k, ''), CHAVE);
            const listar = esperarListar(pagina);
            await pagina.reload();
            const dados = await (await listar).json();
            caso.listagem = { total: Number(dados.recordsTotal), filtrados: Number(dados.recordsFiltered) };
            caso.painelListagem = await pagina.evaluate(() => window.gestor && window.gestor.language);
            assert.equal(caso.painelListagem, 'pt-br', 'painel da listagem em pt-br');
            let linhaEn = dados.data.find(l => l.language === 'en');
            if (!linhaEn) {
                const so = esperarListar(pagina);
                await pagina.selectOption('[data-lista-idioma]', 'en');
                linhaEn = (await (await so).json()).data.find(l => l.language === 'en');
                await pagina.selectOption('[data-lista-idioma]', '');
                await pagina.waitForTimeout(500);
            }
            assert(linhaEn, 'listagem tem registro en');
            const id = linhaEn._gestor_acoes_id;
            caso.registro = { id, nomeListagem: linhaEn.nome || linhaEn.name || '' };
            await pagina.waitForSelector('[data-lista-acao="editar"]');
            const links = await pagina.locator('[data-lista-acao="editar"], [data-lista-acao="clonar"]')
                .evaluateAll(as => as.map(a => ({ acao: a.dataset.listaAcao, href: a.href })));
            const doRegistro = (acao) => links.find(l => {
                const u = new URL(l.href);
                return l.acao === acao && u.searchParams.get('id') === id && u.searchParams.get('record_lang') === 'en';
            });
            const editar = doRegistro('editar');
            assert(editar, 'link Editar do registro en com record_lang=en');
            const uEditar = new URL(editar.href);
            assert.equal(uEditar.pathname, rota + 'editar/', 'sem prefixo /en/');
            caso.linkEditar = uEditar.pathname + uEditar.search;
            const clonar = doRegistro('clonar');
            if (clonar) caso.linkClonar = new URL(clonar.href).pathname + new URL(clonar.href).search;

            // Editar
            let resp = await pagina.goto(editar.href, { waitUntil: 'networkidle' });
            assert.equal(resp.status(), 200);
            caso.editar = await painel(pagina);
            assert.equal(caso.editar.gestorLanguage, 'pt-br', 'painel continua pt-br no editar');
            assert.equal(caso.editar.caminho, rota + 'editar/');
            assert.equal(caso.editar.avisoIdioma, 'en', 'badge en');
            assert.match(caso.editar.aviso, /Editando registro em: English \(en\)/);
            assert.match(caso.editar.action, /record_lang=en/, 'action mantém record_lang');
            assert(caso.editar.avisoEspaco === null || caso.editar.avisoEspaco >= 12, 'aviso afastado do elemento seguinte: ' + caso.editar.avisoEspaco);
            if (caso.registro.nomeListagem && caso.editar.nome) assert.equal(caso.editar.nome, caso.registro.nomeListagem, 'registro en carregado');
            assert(caso.editar.rolagemHorizontal <= 0, 'sem rolagem horizontal (editar)');
            await pagina.screenshot({ path: path.join(saida, `${prefixo}-editar-${largura}.png`) });

            // Salvar sem alterar (só a 1280 px): o retorno precisa continuar no registro en com o painel em pt-br.
            if (largura === 1280) {
                const botao = pagina.locator('#_gestor-interface-edit-button');
                const post = pagina.waitForRequest(r => r.method() === 'POST' && r.isNavigationRequest());
                await Promise.all([pagina.waitForNavigation({ waitUntil: 'networkidle' }), botao.click()]);
                const req = await post;
                const corpo = req.postData() || '';
                caso.salvarPost = { url: req.url().replace(base, ''), atualizar: corpo.includes('_gestor-atualizar'), status: (await req.response())?.status() };
                assert.match(caso.salvarPost.url, /editar\/\?record_lang=en/, 'POST no action com record_lang');
                assert(caso.salvarPost.atualizar, 'POST de atualização');
                caso.salvar = await painel(pagina);
                assert.equal(caso.salvar.nome, caso.editar.nome, 'mesmo registro en após salvar');
                assert.equal(caso.salvar.recordLang, 'en', 'redirect pós-salvar mantém record_lang');
                assert.equal(caso.salvar.gestorLanguage, 'pt-br');
                assert.equal(caso.salvar.avisoIdioma, 'en');
            }

            // Clonar (abre o formulário; não grava para não deixar lixo)
            if (clonar) {
                resp = await pagina.goto(clonar.href, { waitUntil: 'networkidle' });
                assert.equal(resp.status(), 200);
                caso.clonar = await painel(pagina);
                assert.equal(caso.clonar.gestorLanguage, 'pt-br', 'painel continua pt-br no clonar');
                assert.equal(caso.clonar.caminho, rota + 'clonar/');
                assert.equal(caso.clonar.avisoIdioma, 'en');
                assert.match(caso.clonar.aviso, /Clonando registro em: English \(en\)/);
                assert.match(caso.clonar.action, /record_lang=en/);
                assert(caso.clonar.rolagemHorizontal <= 0, 'sem rolagem horizontal (clonar)');
                await pagina.screenshot({ path: path.join(saida, `${prefixo}-clonar-${largura}.png`) });
            }
            await pagina.evaluate((k) => localStorage.removeItem(k), CHAVE);
            caso.erros = erros; caso.http4xx5xx = http;
            assert.equal(erros.length, 0, 'erros de console: ' + erros.join(' | '));
            assert.equal(http.length, 0, 'HTTP >= 400: ' + http.join(' | '));
            caso.ok = true;
        } catch (e) {
            caso.ok = false; caso.falha = e.message; caso.erros = erros; caso.http4xx5xx = http; falhas++;
            await pagina.screenshot({ path: path.join(saida, `${prefixo}-falha-${largura}.png`) }).catch(() => {});
        }
        resultado.casos.push(caso);
        console.log(JSON.stringify(caso));
        await contexto.close();
    }
    await navegador.close();
    resultado.falhas = falhas;
    fs.writeFileSync(path.join(saida, `${prefixo}-results.json`), JSON.stringify(resultado, null, 2));
    process.exit(falhas ? 1 : 0);
})();
