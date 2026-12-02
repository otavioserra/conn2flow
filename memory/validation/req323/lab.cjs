// REQ-323 / BATCH-332 — validação no Lab (Central) com Chromium e chamadas HTTP.
// Uso: node memory/validation/req323/lab.cjs
// Pré-requisitos (temp/req323/):
//   central.txt   — ./c2f auth:cookie --project=conn2flow-site-local --out=temp/req323/central.txt
//   descartavel.txt — sessão do usuário de teste criado no Lab (--user=<id>), senha em C2F_REQ323_SENHA
//   meta-secret   — App Secret da Meta do Lab (lido do formulário do admin, nunca impresso)
const assert = require('node:assert/strict');
const crypto = require('node:crypto');
const fs = require('node:fs');
const { chromium, request } = require('@playwright/test');

const out = 'temp/req323';
const central = 'https://conn2flow.local';
const report = { checks: [], failures: [] };

function cookies(nome) {
    const domain = new URL(central).hostname;
    return fs.readFileSync(`${out}/${nome}.txt`, 'utf8').split(/\r?\n/)
        .map(l => l.replace(/^#HttpOnly_/, '')).filter(l => l && !l.startsWith('#'))
        .map(l => l.split('\t')).filter(p => p.length >= 7)
        .map(([, , path, , , name, value]) => ({ domain, path, name, value, secure: true }));
}

async function check(nome, fn) {
    try { report.checks.push({ nome, ok: true, ...(await fn()) }); }
    catch (e) { report.failures.push({ nome, erro: String(e.message || e).slice(0, 400) }); }
}

const b64 = buf => Buffer.from(buf).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
function assinar(dados, segredo) {
    const payload = b64(JSON.stringify(dados));
    return b64(crypto.createHmac('sha256', segredo).update(payload).digest()) + '.' + payload;
}

(async () => {
    fs.mkdirSync(out + '/shots', { recursive: true });
    const browser = await chromium.launch();
    const api = await request.newContext({ ignoreHTTPSErrors: true });
    let codigoMeta = '';
    try {
        // Frente 1: páginas públicas.
        for (const [caminho, titulo] of [['/exclusao-de-dados/', 'Exclusão de dados do usuário'], ['/en/data-deletion/', 'User data deletion']]) {
            await check('pública ' + caminho, async () => {
                const context = await browser.newContext({ ignoreHTTPSErrors: true, viewport: { width: 390, height: 900 } });
                const page = await context.newPage();
                try {
                    const r = await page.goto(central + caminho, { waitUntil: 'networkidle' });
                    assert.equal(r.status(), 200);
                    const texto = await page.evaluate(() => document.body.innerText);
                    assert.ok(texto.includes(titulo));
                    assert.deepEqual(texto.match(/#[a-z][a-z0-9_-]+#/g) || [], []);
                    assert.equal(await page.locator('[data-exclusao-recibo]').count(), 0);
                    const r2 = await page.goto(central + caminho + '?code=' + 'f'.repeat(32), { waitUntil: 'networkidle' });
                    assert.equal(r2.status(), 200);
                    assert.equal(await page.locator('[data-exclusao-recibo-invalido]').count(), 1);
                    await page.screenshot({ path: `${out}/shots/publica${caminho.replace(/\//g, '-')}.png`, fullPage: true });
                    return { caminho };
                } finally { await context.close(); }
            });
        }

        // Frente 4: URLs no bloco da Meta.
        await check('admin-environment urls', async () => {
            const context = await browser.newContext({ ignoreHTTPSErrors: true });
            await context.addCookies(cookies('central'));
            const page = await context.newPage();
            try {
                await page.goto(central + '/admin-environment/', { waitUntil: 'networkidle' });
                const v = await page.evaluate(() => ({
                    url: document.getElementById('oauth-meta-deletion-url').value,
                    cb: document.getElementById('oauth-meta-deletion-callback').value,
                    naSecaoMeta: !!document.querySelector('#auth-meta-section #oauth-meta-deletion-callback'),
                }));
                assert.equal(v.url, central + '/exclusao-de-dados/');
                assert.equal(v.cb, central + '/_api/auth/meta-data-deletion');
                assert.ok(v.naSecaoMeta);
                return v;
            } finally { await context.close(); }
        });

        // Frente 3: callback da Meta.
        const segredo = fs.existsSync(out + '/meta-secret') ? fs.readFileSync(out + '/meta-secret', 'utf8').trim() : '';
        await check('meta callback', async () => {
            assert.ok(segredo, 'sem App Secret para o teste');
            const url = central + '/_api/auth/meta-data-deletion';
            const malformado = await api.post(url, { form: { signed_request: 'quebrado' } });
            const forjado = await api.post(url, { form: { signed_request: assinar({ algorithm: 'HMAC-SHA256', user_id: '555' }, 'outro-segredo') } });
            const uid = 'c2f-req323-' + Date.now();
            const valido = await api.post(url, { form: { signed_request: assinar({ algorithm: 'HMAC-SHA256', user_id: uid, issued_at: Math.floor(Date.now() / 1000) }, segredo) } });
            const json = await valido.json();
            const repetido = await (await api.post(url, { form: { signed_request: assinar({ algorithm: 'HMAC-SHA256', user_id: uid }, segredo) } })).json();
            const get = await api.get(url);
            assert.equal(malformado.status(), 400);
            assert.equal(forjado.status(), 403);
            assert.equal(valido.status(), 200);
            assert.deepEqual(Object.keys(json).sort(), ['confirmation_code', 'url']);
            assert.match(json.confirmation_code, /^[a-f0-9]{32}$/);
            assert.equal(json.url, central + '/exclusao-de-dados/?code=' + json.confirmation_code);
            assert.equal(repetido.confirmation_code, json.confirmation_code, 'idempotente');
            assert.equal(get.status(), 405);
            codigoMeta = json.confirmation_code;
            const pagina = await api.get(json.url);
            const html = await pagina.text();
            assert.equal(pagina.status(), 200);
            assert.ok(html.includes('data-status="concluida"'));
            assert.ok(!html.includes(uid), 'o recibo não mostra o identificador');
            return { http: [malformado.status(), forjado.status(), valido.status(), get.status()], idempotente: true };
        });

        // Frente 2: autoatendimento com o usuário descartável.
        await check('autoatendimento', async () => {
            const senha = process.env.C2F_REQ323_SENHA || '';
            assert.ok(senha && fs.existsSync(out + '/descartavel.txt'), 'sem usuário descartável');
            const context = await browser.newContext({ ignoreHTTPSErrors: true, viewport: { width: 1280, height: 900 } });
            await context.addCookies(cookies('descartavel'));
            const page = await context.newPage();
            const errors = [];
            page.on('pageerror', e => errors.push(String(e.message || e)));
            try {
                // EN: o registro PT-BR do Lab está com `user_modified=1` e o HTML novo pendente (ver BATCH-332).
                const r = await page.goto(central + '/en/perfil-usuario/', { waitUntil: 'networkidle' });
                assert.equal(r.status(), 200);
                assert.equal(new URL(page.url()).pathname, '/en/perfil-usuario/');
                await page.locator('[data-perfil-excluir]').scrollIntoViewIfNeeded();
                await page.screenshot({ path: `${out}/shots/perfil-cartao.png`, fullPage: false });
                await page.click('[data-perfil-excluir-abrir]');
                await page.fill('dialog[open] [data-perfil-excluir-campo="senha"] input', 'senha-errada');
                await page.click('dialog[open] [data-perfil-excluir-confirmar]');
                await page.waitForSelector('[data-perfil-excluir-mensagem]:not(.hidden)');
                const erroSenha = (await page.textContent('[data-perfil-excluir-mensagem]')).trim();
                await page.screenshot({ path: `${out}/shots/perfil-modal.png` });
                await page.fill('dialog[open] [data-perfil-excluir-campo="senha"] input', senha);
                await Promise.all([page.waitForURL(/\/en\/data-deletion\/\?code=[a-f0-9]{32}$/), page.click('dialog[open] [data-perfil-excluir-confirmar]')]);
                const status = await page.getAttribute('[data-exclusao-recibo]', 'data-status');
                await page.screenshot({ path: `${out}/shots/recibo.png`, fullPage: true });
                const depois = await page.goto(central + '/en/perfil-usuario/', { waitUntil: 'domcontentloaded' });
                const sessaoEncerrada = !new URL(page.url()).pathname.startsWith('/en/perfil-usuario/');
                assert.ok(erroSenha.length > 0);
                assert.equal(status, 'concluida');
                assert.ok(sessaoEncerrada, 'sessão continuou aberta');
                assert.deepEqual(errors, []);
                return { erroSenha, status, sessaoEncerrada, codigo: new URL(page.url()).search ? 'ok' : '' };
            } finally { await context.close(); }
        });
    } finally {
        await api.dispose();
        await browser.close();
        fs.writeFileSync('memory/validation/req323/lab.json', JSON.stringify(report, null, 2) + '\n');
        console.log(JSON.stringify({ ok: report.checks.length, falhas: report.failures }, null, 2));
        process.exitCode = report.failures.length ? 1 : 0;
    }
})();
