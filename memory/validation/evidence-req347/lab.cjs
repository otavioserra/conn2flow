// REQ-347 / BATCH-357 — filtro global de idiomas nas listagens (admin-paginas e publisher-pages) no Lab.
// Uso: node memory/validation/evidence-req347/lab.cjs <cookies.txt>
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require('../../../node_modules/playwright');

const base = 'https://conn2flow.local';
const saida = __dirname;
const cookies = fs.readFileSync(process.argv[2], 'utf8').split(/\r?\n/)
    .filter(l => l.startsWith('#HttpOnly_') || (l && !l.startsWith('#')))
    .map(l => {
        const [domain, , p, secure, expires, name, value] = l.replace(/^#HttpOnly_/, '').split('\t');
        return { domain, path: p, secure: secure === 'TRUE', expires: Number(expires), name, value };
    });

const SEL = '[data-lista-idioma]';
const rotas = ['/admin-paginas/', '/publisher-pages/'];
const larguras = [1280, 390];

function esperarListar(pagina) {
    return pagina.waitForResponse(r => r.request().method() === 'POST'
        && new URLSearchParams(r.request().postData() || '').get('ajaxOpcao') === 'listar');
}

function resumo(dados) {
    return {
        total: Number(dados.recordsTotal), filtrados: Number(dados.recordsFiltered), linhas: dados.data.length,
        idiomas: [...new Set(dados.data.map(l => l.language).filter(Boolean))].sort(),
    };
}

(async () => {
    const navegador = await chromium.launch();
    const resultado = { data: new Date().toISOString(), casos: [] };
    let falhas = 0;
    for (const largura of larguras) {
        for (const rota of rotas) {
            const contexto = await navegador.newContext({ ignoreHTTPSErrors: true, viewport: { width: largura, height: 900 } });
            await contexto.addCookies(cookies);
            const pagina = await contexto.newPage();
            const erros = [];
            const http = [];
            pagina.on('pageerror', e => erros.push('pageerror: ' + e.message));
            pagina.on('console', m => { if (m.type() === 'error') erros.push('console: ' + m.text()); });
            pagina.on('response', r => { if (r.status() >= 400) http.push(r.status() + ' ' + r.url()); });
            const caso = { rota, largura };
            try {
                await pagina.goto(base + rota, { waitUntil: 'networkidle' });
                await pagina.evaluate(() => localStorage.removeItem('c2f-interface-list-language'));
                const inicial = esperarListar(pagina);
                const resp = await pagina.reload();
                assert.equal(resp.status(), 200);
                caso.inicial = resumo(await (await inicial).json());
                await pagina.waitForSelector(SEL, { state: 'visible' });
                caso.opcoes = await pagina.locator(SEL + ' option').evaluateAll(o => o.map(x => [x.value, x.textContent.trim()]));
                assert.equal(await pagina.inputValue(SEL), '');
                assert(caso.opcoes.some(o => o[0] === 'pt-br') && caso.opcoes.some(o => o[0] === 'en'));
                caso.cabecalhos = await pagina.locator('thead th').allTextContents().catch(() => []);
                for (const valor of ['pt-br', 'en', '']) {
                    const ajax = esperarListar(pagina);
                    await pagina.selectOption(SEL, valor);
                    const r = resumo(await (await ajax).json());
                    await pagina.waitForTimeout(400);
                    caso['filtro_' + (valor || 'todos')] = r;
                    if (valor) assert(r.idiomas.every(i => i === valor), `idiomas ${valor}: ${r.idiomas}`);
                }
                const todos = caso.filtro_todos, pt = caso.filtro_pt_br || caso['filtro_pt-br'], en = caso.filtro_en;
                assert(pt.filtrados > 0 && en.filtrados > 0, 'pt-br e en com registros');
                assert.equal(todos.filtrados, pt.filtrados + en.filtrados, 'Todos = pt-br + en');
                // seleção persiste após recarregar
                const ajaxEn = esperarListar(pagina);
                await pagina.selectOption(SEL, 'en');
                await ajaxEn;
                const ajaxReload = esperarListar(pagina);
                await pagina.reload();
                await ajaxReload;
                caso.persistido = await pagina.inputValue(SEL);
                assert.equal(caso.persistido, 'en');
                // volta ao padrão para não deixar preferência no navegador do operador
                await pagina.evaluate(() => localStorage.removeItem('c2f-interface-list-language'));
                caso.rolagemHorizontal = await pagina.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
                assert(caso.rolagemHorizontal <= 0, 'sem rolagem horizontal');
                const nome = `${rota.replace(/\//g, '')}-${largura}.png`;
                await pagina.screenshot({ path: path.join(saida, nome), fullPage: false });
                caso.screenshot = nome;
                caso.erros = erros; caso.http4xx5xx = http;
                assert.equal(erros.length, 0, 'erros de console: ' + erros.join(' | '));
                assert.equal(http.length, 0, 'HTTP >= 400: ' + http.join(' | '));
                caso.ok = true;
            } catch (e) {
                caso.ok = false; caso.falha = e.message; caso.erros = erros; caso.http4xx5xx = http; falhas++;
            }
            resultado.casos.push(caso);
            console.log(JSON.stringify({ rota, largura, ok: caso.ok, falha: caso.falha,
                todos: caso.filtro_todos, pt: caso['filtro_pt-br'], en: caso.filtro_en, scroll: caso.rolagemHorizontal }));
            await contexto.close();
        }
    }
    await navegador.close();
    resultado.falhas = falhas;
    fs.writeFileSync(path.join(saida, 'lab-results.json'), JSON.stringify(resultado, null, 2));
    process.exit(falhas ? 1 : 0);
})();
