import { expect, test } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { createHash, generateKeyPairSync, sign } from 'node:crypto';
import { mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { createServer } from 'node:http';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { gunzipSync, gzipSync } from 'node:zlib';

const png = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j7x8AAAAASUVORK5CYII=';

async function listen(handler) {
    const server = createServer(handler);
    await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
    return { server, url: 'http://127.0.0.1:' + server.address().port };
}

function hash(bytes) {
    return createHash('sha256').update(bytes).digest('hex');
}

function release(directory, manifest, configure) {
    const files = JSON.parse(gunzipSync(readFileSync(join(directory, manifest.core.file))));
    configure(files);
    const bytes = gzipSync(JSON.stringify(files));
    const sha256 = hash(bytes);
    const file = 'core-' + sha256 + '.pack';
    writeFileSync(join(directory, file), bytes);
    return { ...manifest, version: hash(file), core: { file, sha256 } };
}

test('executa o Gestor no Chromium, persiste edições e uploads e atualiza offline com rollback', async ({ browser }) => {
    test.setTimeout(140000);
    const directory = mkdtempSync(join(tmpdir(), 'c2f-wasm-e2e-'));
    const { privateKey, publicKey } = generateKeyPairSync('rsa', { modulusLength: 2048 });
    const requests = { host: [], cdn: [] };
    let active;
    let validSignature = true;
    let cdnOnline = true;
    let networkAvailable = true;
    let disableOpfs = false;
    function serve(target) {
        return (request, response) => {
            if (!networkAvailable) return request.socket.destroy();
            const url = new URL(request.url, 'http://localhost');
            requests[target].push([request.method, url.pathname]);
            response.setHeader('Access-Control-Allow-Origin', '*');
            if (target === 'cdn' && !cdnOnline) return response.writeHead(503).end();
            if (url.pathname === '/central' && target === 'cdn') {
                const slug = url.searchParams.get('module');
                const format = url.searchParams.get('format');
                const output = format === 'html' ? '<h1>Rendered Central</h1>' : JSON.stringify({ rendered: true });
                const timestamp = Math.floor(Date.now() / 1000);
                const signature = sign('sha256', Buffer.from(`conn2flow-demo-v1\n${slug}\n${format}\n${timestamp}\n${output}`), privateKey);
                return response.writeHead(200, {
                    'Content-Type': format === 'html' ? 'text/html' : 'application/json',
                    'Access-Control-Expose-Headers': 'X-C2F-Demo-Timestamp, X-C2F-Demo-Signature',
                    'X-C2F-Demo-Timestamp': timestamp,
                    'X-C2F-Demo-Signature': validSignature ? signature.toString('base64') : 'AAAA',
                }).end(output);
            }
            const file = url.pathname === '/' ? 'index.html' : url.pathname.slice(1);
            if (file === 'manifest.json') {
                return response.writeHead(200, { 'Content-Type': 'application/json' }).end(JSON.stringify(active));
            }
            if (!/^(?:index\.html|demo-[a-z-]+\.js|[a-z0-9-]+\.(?:pack|wasm))$/.test(file)) {
                return response.writeHead(404).end();
            }
            try {
                let bytes = readFileSync(join(directory, file));
                if (file === 'demo-service-worker.js' && disableOpfs) {
                    bytes = Buffer.concat([
                        Buffer.from("navigator.storage.getDirectory = () => Promise.reject(new Error('OPFS unavailable'));\n"),
                        bytes,
                    ]);
                }
                const mime = file.endsWith('.js') ? 'text/javascript' : file.endsWith('.wasm') ? 'application/wasm'
                    : file.endsWith('.html') ? 'text/html; charset=utf-8' : 'application/octet-stream';
                return response.writeHead(200, { 'Content-Type': mime }).end(bytes);
            } catch {
                return response.writeHead(404).end();
            }
        };
    }
    const host = await listen(serve('host'));
    const cdn = await listen(serve('cdn'));
    const context = await browser.newContext({ viewport: { width: 1366, height: 900 }, acceptDownloads: true });
    try {
        execFileSync('php', ['cli/c2f.php', 'demo:build-wasm', '--output=' + directory], {
            env: { ...process.env, DEMO_CDN_BASE_URL: cdn.url, DEMO_CENTRAL_ENDPOINT: cdn.url + '/central',
                DEMO_CENTRAL_MODULES: 'sample-central', DEMO_ACTION_URL: '/dashboard/',
                DEMO_CENTRAL_PUBLIC_KEY: publicKey.export({ type: 'spki', format: 'der' }).toString('base64') },
        });
        const original = JSON.parse(readFileSync(join(directory, 'manifest.json')));
        active = original;
        let page = await context.newPage();
        const dashboardResponse = page.waitForResponse((response) =>
            response.url() === host.url + '/dashboard/' && response.status() === 200);
        await page.goto(host.url + '/');
        const dashboard = await dashboardResponse;
        expect(dashboard.fromServiceWorker()).toBe(true);
        expect(dashboard.headers()['x-c2f-demo-runtime']).toBe('php-wasm');
        expect(requests.cdn.some(([, path]) => path === '/' + original.core.file)).toBe(true);
        expect(requests.host.some(([, path]) => path === '/dashboard/')).toBe(false);
        const toolbar = () => page.frameLocator('#c2f-demo-toolbar');
        await expect(toolbar().getByRole('status')).toHaveText('Salvo neste navegador');
        await expect(toolbar().getByRole('button', { name: 'Resetar Demo' })).toBeVisible();
        await expect(toolbar().getByRole('button', { name: 'Exportar .c2fdemo' })).toBeVisible();
        const modules = await page.goto(host.url + '/admin-paginas/');
        expect(modules.status()).toBe(200);
        expect(modules.fromServiceWorker()).toBe(true);

        await page.goto(host.url + '/');
        const editor = page.locator('#c2f-site-toolbar');
        const pageId = await editor.evaluate((el) => new URL(el.src).searchParams.get('page_id'));
        const label = 'REQ-332 edição local no navegador';
        const edit = await page.evaluate(async ({ pageId, label }) => {
            const frame = document.querySelector('#c2f-demo-toolbar');
            const response = await fetch('/dashboard/?ajax=1&ajaxOpcao=site-toolbar-save', {
                method: 'POST', headers: { 'X-CSRF-Token': frame.dataset.token },
                body: new URLSearchParams({ page_id: pageId, html: '<section data-id="1" data-title="REQ-332"><h1>' + label + '</h1></section>' }),
            });
            return [response.status, await response.text()];
        }, { pageId, label });
        expect(edit[0], edit[1]).toBe(200);
        expect(JSON.parse(edit[1]).status).toBe('Ok');

        const upload = await page.evaluate(async (bytes) => {
            const frame = document.querySelector('#c2f-demo-toolbar');
            const body = new FormData();
            body.append('files[]', new Blob([Uint8Array.fromBase64(bytes)], { type: 'image/png' }), 'req332.png');
            const response = await fetch('/admin-arquivos/?ajax=1&ajaxOpcao=uploadFile', {
                method: 'POST', headers: { 'X-CSRF-Token': frame.dataset.token }, body,
            });
            return [response.status, await response.text()];
        }, png);
        expect(upload[0], upload[1]).toBe(200);
        expect(JSON.parse(upload[1]).status, upload[1]).toBe('Ok');
        const fileStatus = () => page.evaluate(async () => {
            const response = await fetch('/req332.png');
            return [response.status, response.headers.get('Content-Type'), (await response.arrayBuffer()).byteLength];
        });
        expect(await fileStatus()).toEqual([200, 'image/png', Buffer.from(png, 'base64').length]);

        const install = await page.evaluate(async () => {
            const frame = document.querySelector('#c2f-demo-toolbar');
            return (await fetch('/_api/demo/install-module/contatos', { method: 'POST', headers: {
                'X-CSRF-Token': frame.dataset.token, 'X-Demo-Generation': frame.dataset.generation,
            } })).status;
        });
        expect(install).toBe(204);
        expect(requests.cdn.some(([, path]) => path === '/' + original.modules.contatos.file)).toBe(true);
        await page.goto(host.url + '/dashboard/');
        await expect(page.getByRole('link', { name: 'Contatos', exact: true }).first()).toBeVisible();

        const remote = await page.evaluate(async () => {
            const json = await fetch('/demo-central/sample-central/json/');
            const html = await fetch('/demo-central/sample-central/');
            return [await json.json(), await html.text(), html.headers.get('Content-Security-Policy')];
        });
        expect(remote).toEqual([{ rendered: true }, '<h1>Rendered Central</h1>',
            "sandbox; default-src 'none'; style-src 'unsafe-inline'; img-src data:"]);
        validSignature = false;
        expect(await page.evaluate(async () => (await fetch('/demo-central/sample-central/json/')).status)).toBe(502);

        const download = page.waitForEvent('download');
        await toolbar().getByRole('button', { name: 'Exportar .c2fdemo' }).click();
        const pacote = page.getByRole('dialog', { name: 'Exportar .c2fdemo' });
        await expect(pacote).toBeVisible();
        await expect(pacote.getByRole('heading', { name: 'Com dados do Demo' })).toBeVisible();
        const somenteUsuario = pacote.locator('[data-package-scope="user_only"]');
        await expect(somenteUsuario).toContainText('1 arquivos');
        await somenteUsuario.getByRole('button', { name: 'Usar este escopo' }).click();
        const exported = readFileSync(await (await download).path());
        const data = JSON.parse(gunzipSync(exported));
        expect(data.manifesto.escopo).toBe('user_only');
        expect(data.dados.paginas.some((item) => item.campos.html.includes(label))).toBe(true);
        expect(data.midias['req332.png']).toBe(png);
        await pacote.getByRole('button', { name: 'Fechar' }).click();
        const snapshot = await page.evaluate(async () => {
            const frame = document.querySelector('#c2f-demo-toolbar');
            const response = await fetch('/_api/demo/export-snapshot', { method: 'POST', headers: {
                'X-CSRF-Token': frame.dataset.token, 'X-Demo-Generation': frame.dataset.generation,
            } });
            return Array.from(new Uint8Array(await response.arrayBuffer()));
        });
        const sqlite = gunzipSync(Buffer.from(snapshot));
        expect(sqlite.subarray(0, 16).toString()).toBe('SQLite format 3\0');
        const exportPath = join(directory, 'visitor-test.sqlite');
        writeFileSync(exportPath, sqlite);
        const edited = execFileSync('php', ['-r',
            'echo (new PDO("sqlite:" . $argv[1]))->query("SELECT user_modified FROM paginas WHERE caminho = \'/\' AND language = \'pt-br\'")->fetchColumn();',
            exportPath], { encoding: 'utf8' });
        expect(edited).toBe('1');
        const opfs = await page.evaluate(async () => {
            const directory = await navigator.storage.getDirectory();
            return (await (await directory.getFileHandle('conn2flow-wasm')).getFile()).size;
        });
        expect(opfs).toBeGreaterThan(sqlite.length);

        const downloads = requests.cdn.filter(([, path]) => path.endsWith('.pack') || path.endsWith('.wasm')).length;
        await page.goto(host.url + '/index.html');
        await page.waitForURL('**/dashboard/');
        expect(requests.cdn.filter(([, path]) => path.endsWith('.pack') || path.endsWith('.wasm'))).toHaveLength(downloads);

        // Exercise both restoration after losing the active SW and version replacement on a fresh boot.
        const session = await context.newCDPSession(page);
        await session.send('ServiceWorker.enable');
        await session.send('ServiceWorker.stopAllWorkers');
        await session.detach();
        const replacement = await context.newPage();
        await page.close();
        page = replacement;
        networkAvailable = false;
        await page.goto(host.url + '/');
        await expect(page.getByRole('heading', { name: label })).toBeVisible();
        expect(await fileStatus()).toEqual([200, 'image/png', Buffer.from(png, 'base64').length]);
        networkAvailable = true;

        active = release(directory, original, (files) => { files['demo-wasm/release.txt'] = Buffer.from('next').toString('base64'); });
        const upgraded = active;
        cdnOnline = false;
        await page.goto(host.url + '/index.html');
        await page.waitForURL('**/dashboard/');
        expect(await page.evaluate(async () => (await fetch('/dashboard/')).headers.get('X-C2F-Demo-Version'))).toBe(upgraded.version);
        await page.goto(host.url + '/');
        await expect(page.getByRole('heading', { name: label })).toBeVisible();
        expect(await fileStatus()).toEqual([200, 'image/png', Buffer.from(png, 'base64').length]);

        active = release(directory, original, (files) => { delete files['demo-wasm/maintenance.php']; });
        await page.goto(host.url + '/index.html');
        await page.waitForURL('**/dashboard/');
        expect(await page.evaluate(async () => (await fetch('/dashboard/')).headers.get('X-C2F-Demo-Version'))).toBe(upgraded.version);
        await page.goto(host.url + '/');
        await expect(page.getByRole('heading', { name: label })).toBeVisible();
        expect(await fileStatus()).toEqual([200, 'image/png', Buffer.from(png, 'base64').length]);

        active = upgraded;
        await page.setViewportSize({ width: 390, height: 844 });
        await page.goto(host.url + '/en/dashboard/');
        await expect(toolbar().getByRole('status')).toHaveText('Saved in this browser');
        await expect(toolbar().getByRole('button', { name: 'Reset Demo' })).toBeVisible();
        expect(await toolbar().locator('body').evaluate((body) => body.scrollWidth)).toBeLessThanOrEqual(390);
        let resetRequested = false;
        page.on('request', (request) => { if (request.url().endsWith('/_api/demo/reset')) resetRequested = true; });
        const reset = page.waitForResponse((response) => response.url().endsWith('/_api/demo/reset'));
        const reloaded = page.waitForEvent('framenavigated', { predicate: (frame) => frame === page.mainFrame() });
        await toolbar().getByRole('button', { name: 'Reset Demo' }).click();
        // REQ-352: inside the panel the reset is confirmed by the UI 3.0 dialog (c2fControles), not window.confirm.
        const confirmation = page.getByRole('dialog', { name: 'Confirm' });
        await expect(confirmation).toBeVisible();
        expect(resetRequested).toBe(false);
        await confirmation.getByRole('button', { name: 'OK' }).click();
        expect((await reset).status()).toBe(204);
        await reloaded;
        await page.goto(host.url + '/');
        await expect(page.getByRole('heading', { name: label })).toHaveCount(0);
        expect((await fileStatus())[0]).toBe(404);

        disableOpfs = true;
        const indexedDbContext = await browser.newContext();
        try {
            let fallback = await indexedDbContext.newPage();
            await fallback.goto(host.url + '/');
            await fallback.waitForURL('**/dashboard/');
            await expect(fallback.locator('#c2f-demo-toolbar')).toBeVisible();
            const savedToIndexedDb = await fallback.evaluate(() => new Promise((resolve, reject) => {
                const open = indexedDB.open('conn2flow-wasm', 1);
                open.onerror = () => reject(open.error);
                open.onsuccess = () => {
                    const db = open.result;
                    const read = db.transaction('state').objectStore('state').get('visitor');
                    read.onsuccess = () => resolve(read.result.files['/demo/visitor.sqlite'].byteLength);
                    read.onerror = () => reject(read.error);
                    read.transaction.oncomplete = () => db.close();
                };
            }));
            expect(savedToIndexedDb).toBeGreaterThan(0);
            const fallbackSession = await indexedDbContext.newCDPSession(fallback);
            await fallbackSession.send('ServiceWorker.enable');
            await fallbackSession.send('ServiceWorker.stopAllWorkers');
            await fallbackSession.detach();
            const nextTab = await indexedDbContext.newPage();
            await fallback.close();
            fallback = nextTab;
            networkAvailable = false;
            expect((await fallback.goto(host.url + '/dashboard/')).fromServiceWorker()).toBe(true);
            await expect(fallback.locator('#c2f-demo-toolbar')).toBeVisible();
            networkAvailable = true;
        } finally {
            await indexedDbContext.close();
        }
    } finally {
        await context.close();
        await Promise.all([host, cdn].map(({ server }) => new Promise((resolve) => server.close(resolve))));
        rmSync(directory, { recursive: true, force: true });
    }
});

/**
 * REQ-425: o que a topbar grava (largura e favorito) fica no SQLite do visitante e volta depois que o service worker morre.
 * Aparência não existe no Demo: request.php não liga ADMIN_APPEARANCE_ENABLED e o pacote não leva os temas. Recusa sem gravar.
 */
test('grava preferências e favoritos no SQLite do visitante', async ({ browser }) => {
    test.setTimeout(140000);
    const directory = mkdtempSync(join(tmpdir(), 'c2f-wasm-prefs-'));
    const host = await listen((request, response) => {
        const file = new URL(request.url, 'http://localhost').pathname.slice(1) || 'index.html';
        if (!/^(?:index\.html|manifest\.json|demo-[a-z-]+\.js|[a-z0-9-]+\.(?:pack|wasm))$/.test(file)) return response.writeHead(404).end();
        const mime = file.endsWith('.js') ? 'text/javascript' : file.endsWith('.wasm') ? 'application/wasm'
            : file.endsWith('.html') ? 'text/html; charset=utf-8' : file.endsWith('.json') ? 'application/json' : 'application/octet-stream';
        try {
            return response.writeHead(200, { 'Content-Type': mime }).end(readFileSync(join(directory, file)));
        } catch {
            return response.writeHead(404).end();
        }
    });
    const context = await browser.newContext({ viewport: { width: 1366, height: 900 } });
    try {
        execFileSync('php', ['cli/c2f.php', 'demo:build-wasm', '--output=' + directory], {
            env: { ...process.env, DEMO_CDN_BASE_URL: '', DEMO_CENTRAL_ENDPOINT: '', DEMO_CENTRAL_MODULES: '', DEMO_CENTRAL_PUBLIC_KEY: '', DEMO_ACTION_URL: '/dashboard/' },
        });
        let page = await context.newPage();
        const topbar = (option, fields) => page.evaluate(async ([option, fields]) => {
            const response = await fetch('/dashboard/', {
                method: 'POST', headers: { 'X-CSRF-Token': document.querySelector('#c2f-demo-toolbar').dataset.token },
                body: new URLSearchParams({ ajax: 'sim', ajaxOpcao: 'admin-topbar-' + option, ...fields }),
            });
            const text = await response.text();
            return [response.status, response.ok ? JSON.parse(text).data : text];
        }, [option, fields]);
        const saved = async () => {
            const bytes = await page.evaluate(async () => {
                const frame = document.querySelector('#c2f-demo-toolbar');
                const response = await fetch('/_api/demo/export-snapshot', { method: 'POST', headers: {
                    'X-CSRF-Token': frame.dataset.token, 'X-Demo-Generation': frame.dataset.generation,
                } });
                return Array.from(new Uint8Array(await response.arrayBuffer()));
            });
            const file = join(directory, 'visitor-prefs.sqlite');
            writeFileSync(file, gunzipSync(Buffer.from(bytes)));
            return JSON.parse(execFileSync('php', ['-r', `$p = new PDO("sqlite:" . $argv[1]);
                echo json_encode([$p->query("SELECT chave, valor FROM usuarios_preferencias WHERE chave LIKE 'admin%' ORDER BY chave")->fetchAll(PDO::FETCH_NUM),
                    $p->query("SELECT pagina_id, ordem FROM usuarios_topbar_favoritos ORDER BY ordem")->fetchAll(PDO::FETCH_NUM)]);`, file], { encoding: 'utf8' }));
        };

        await page.goto(host.url + '/index.html');
        await page.waitForURL('**/dashboard/');
        await expect(page.locator('#c2f-demo-toolbar')).toBeVisible();
        for (const largura of ['expanded', 'full']) expect(await topbar('largura', { largura })).toEqual([200, { larguraConteudo: largura }]);
        for (let i = 0; i < 2; i++) {
            const [status, data] = await topbar('adicionar', { paginaId: 'admin-paginas' });
            expect(status, String(data)).toBe(200);
            expect(data.favoritos.map(({ id }) => id)).toEqual(['admin-paginas']);
        }
        expect((await topbar('aparencia', { aparencia: 'dark' }))[0]).toBe(503);
        const expected = [[['admin_content_width', 'full']], [['admin-paginas', 1]]];
        expect(await saved()).toEqual(expected);

        const session = await context.newCDPSession(page);
        await session.send('ServiceWorker.enable');
        await session.send('ServiceWorker.stopAllWorkers');
        await session.detach();
        const replacement = await context.newPage();
        await page.close();
        page = replacement;
        await page.goto(host.url + '/dashboard/');
        await expect(page.locator('#c2f-demo-toolbar')).toBeVisible();
        const state = JSON.parse(await page.locator('[data-topbar-state]').first().getAttribute('data-topbar-state'));
        expect([state.larguraConteudo, state.favoritos.map(({ id }) => id)]).toEqual(['full', ['admin-paginas']]);
        expect(await saved()).toEqual(expected);
    } finally {
        await context.close();
        await new Promise((resolve) => host.server.close(resolve));
        rmSync(directory, { recursive: true, force: true });
    }
});
