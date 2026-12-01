const assert = require('node:assert/strict');
const fs = require('node:fs');
const { spawnSync } = require('node:child_process');
const { chromium } = require('playwright');

const central = 'https://conn2flow.local';
const client = 'https://distribuido-conn2flow.local';
const result = { startedAt: new Date().toISOString(), login: [], panels: [], timing: [] };

function pageErrors(page) {
    const errors = [];
    page.on('pageerror', error => errors.push(error.name));
    page.on('console', message => {
        if (message.type() !== 'error') return;
        const url = message.location().url;
        const path = URL.canParse(url) ? new URL(url).pathname.replace(/\b[0-9a-f]{64}\b/g, '[contexto]') : '';
        errors.push({ path, text: message.text().replace(/https?:\/\/\S+/g, '[url]').slice(0, 140) });
    });
    return errors;
}

function documentTiming(request) {
    const url = new URL(request.url());
    const route = url.pathname.replace(/\b[0-9a-f]{64}\b/g, '[contexto]');
    const time = request.timing();
    return { host: url.hostname, route, ttfbMs: Math.round(time.responseStart), totalMs: Math.round(time.responseEnd) };
}

function readJar(file) {
    return fs.readFileSync(file, 'utf8').split(/\r?\n/)
        .map(line => line.replace(/^#HttpOnly_/, ''))
        .filter(line => line && !line.startsWith('#')).map(line => line.split('\t'))
        .filter(fields => fields.length >= 7)
        .map(([domain, , path, , , name, value]) => ({ domain, path, name, value, secure: true }));
}

function fixture(role, session, bundle) {
    const source = fs.readFileSync(require('node:path').join(__dirname, 'lab-fixture.php'), 'utf8');
    const input = Buffer.from(JSON.stringify({ role, session, bundle })).toString('base64');
    const tenant = ['panel', 'handshake'].includes(role) ? 'distribuido' : 'admin';
    const config = '$input = json_decode(base64_decode(' + JSON.stringify(input) + '), true);';
    const child = spawnSync('ssh', ['-o', 'BatchMode=yes', 'otavio@lab.conn2flow.local', 'sudo', '-n', '-u', tenant, 'php'], {
        input: source.replace('// __LAB_FIXTURE_INPUT__', config), encoding: 'utf8'
    });
    assert.equal(child.status, 0, 'Lab fixture failed for ' + role);
    return JSON.parse(child.stdout);
}

async function session(context, host) {
    const cookies = await context.cookies();
    const domain = new URL(host).hostname;
    const selected = cookies.find(cookie => cookie.domain.replace(/^\./, '') === domain && cookie.name.startsWith('_C2FSID'));
    assert.ok(selected, 'Missing Lab session cookie for ' + domain);
    return selected.value;
}

function embed(page) {
    return page.frameLocator('.c2f-md-iframe');
}

async function authGeometry(frame, selector, expectedLang) {
    const form = frame.locator(selector);
    await form.waitFor();
    const details = await form.evaluate(element => {
        const main = element.closest('[data-distributed-content]');
        const box = main?.getBoundingClientRect();
        return {
            language: document.documentElement.lang,
            chrome: document.querySelectorAll('header, footer, nav').length,
            overflow: document.documentElement.scrollWidth - innerWidth,
            mode: document.body.dataset.distributedEmbed,
            centeredX: box ? Math.abs(box.left - (innerWidth - box.right)) < 2 : false,
            centeredY: box ? Math.abs(box.top - (innerHeight - box.bottom)) < 2 : false,
            geometry: box ? [box.top, box.bottom, innerHeight, getComputedStyle(document.body).display,
                ...Array.from(document.body.children, node => [node.tagName, node.getBoundingClientRect().height])] : []
        };
    });
    const { geometry, ...checks } = details;
    assert.deepEqual(checks, { language: expectedLang, chrome: 0, overflow: 0, mode: 'login', centeredX: true, centeredY: true },
        JSON.stringify(geometry));
    return details;
}

async function checkLogin(browser, viewport, lang) {
    const context = await browser.newContext({ viewport, ignoreHTTPSErrors: true });
    try {
        await context.addCookies(readJar(process.env.REQ318_CLIENT_JAR).filter(cookie => !cookie.name.startsWith('_C2FSID')));
        const page = await context.newPage();
        const errors = pageErrors(page);
        const prefix = lang === 'en' ? '/en' : '';
        assert.equal((await page.goto(client + prefix + '/products/')).status(), 200);
        const frame = embed(page);
        const login = await authGeometry(frame, '#_gestor-form-logar', lang);
        if (process.env.REQ318_SCREENSHOTS) {
            await frame.locator('[data-distributed-content]').screenshot({ path: process.env.REQ318_SCREENSHOTS + '/signin-' + viewport.width + '-' + lang + '.png' });
        }
        const pendingSession = await session(context, central);
        fixture('2fa', pendingSession);
        const child = page.frames().find(item => item.parentFrame() === page.mainFrame());
        const current = new URL(child.url());
        current.pathname = current.pathname.replace(/signin\/$/, 'signin-2fa/');
        try {
            assert.equal((await child.goto(current.href)).status(), 200);
            result.login.push({ width: viewport.width, lang, login, factor: await authGeometry(frame, '#_gestor-form-2fa', lang) });
            assert.deepEqual(errors, []);
        } finally {
            fixture('2fa-clear', pendingSession);
        }
    } finally {
        await context.close();
    }
}

async function checkPanels(browser) {
    const context = await browser.newContext({ viewport: { width: 1440, height: 900 }, ignoreHTTPSErrors: true });
    try {
        await context.addInitScript(expected => {
            if (window !== top || location.origin !== expected) return;
            window.addEventListener('blur', event => event.stopImmediatePropagation());
        }, client);
        await context.addCookies(readJar(process.env.REQ318_CLIENT_JAR));
        fixture('panel', await session(context, client), fixture('token').bundle);
        const page = await context.newPage();
        const errors = pageErrors(page);
        const toggle = page.locator('[data-topbar-toggle="topbar-profile"]');
        assert.equal((await page.goto(client + '/dashboard/')).status(), 200);
        const nativePadding = await page.locator('[data-admin-main]').evaluate(element => {
            const style = getComputedStyle(element);
            return [style.paddingInlineStart, style.paddingBlockStart];
        });
        let documents = [];
        page.on('requestfinished', request => {
            if (request.isNavigationRequest()) documents.push(documentTiming(request));
        });
        for (const width of [1440, 1920]) {
            await page.setViewportSize({ width, height: 900 });
            for (const slug of [...(width === 1440 ? ['products'] : []), 'products', 'product-types', 'shipping-methods']) {
                documents = [];
                const start = performance.now();
                assert.equal((await page.goto(client + '/' + slug + '/', { waitUntil: 'domcontentloaded' })).status(), 200);
                const frame = embed(page);
                const main = frame.locator('[data-distributed-content]');
                await main.waitFor();
                const elapsed = Math.round(performance.now() - start);
                const child = page.frames().find(item => item.parentFrame() === page.mainFrame());
                assert.equal(new URL(child.url()).origin, central);
                assert.ok(new URL(child.url()).pathname.endsWith('/' + slug + '/'));
                const sizes = await main.evaluate(element => {
                    const style = getComputedStyle(element);
                    const legacy = element.querySelector(':scope > main');
                    return { padding: [style.paddingInlineStart, style.paddingBlockStart],
                        width: element.getBoundingClientRect().width, viewport: innerWidth,
                        overflow: document.documentElement.scrollWidth - innerWidth,
                        nestedPadding: legacy ? getComputedStyle(legacy).padding : null };
                });
                const outer = await page.locator('[data-admin-main]').evaluate(element => ({
                    width: element.getBoundingClientRect().width, max: getComputedStyle(element).maxWidth
                }));
                assert.deepEqual(sizes.padding, nativePadding, slug);
                assert.equal(sizes.width, sizes.viewport);
                assert.equal(sizes.overflow, 0);
                if (slug === 'shipping-methods') assert.equal(sizes.nestedPadding, '0px');
                assert.ok(outer.width <= parseFloat(outer.max));
                if (width === 1920) assert.ok(outer.width < width);
                const timing = await child.evaluate(() => {
                    const nav = performance.getEntriesByType('navigation')[0];
                    const resources = performance.getEntriesByType('resource');
                    return { documentTtfbMs: Math.round(nav.responseStart),
                        domInteractiveMs: Math.round(nav.domInteractive),
                        assetCount: resources.length,
                        assetCacheCount: resources.filter(item => item.transferSize === 0 && item.decodedBodySize > 0).length };
                });
                result.timing.push({ width, slug, elapsedMs: elapsed, documents: [...documents], ...timing });
                await toggle.click();
                assert.equal(await toggle.getAttribute('aria-expanded'), 'true');
                await main.click({ position: { x: 4, y: 4 } });
                await page.waitForFunction(() => document.querySelector('[data-topbar-toggle="topbar-profile"]').getAttribute('aria-expanded') === 'false');
                result.panels.push({ width, slug, outer, inner: sizes, topbarClosedViaMessage: true });
            }
        }
        assert.deepEqual(errors, []);
    } finally {
        await context.close();
    }
}

async function main() {
    const browser = await chromium.launch({ executablePath: process.env.REQ318_CHROME, headless: true });
    try {
        for (const width of process.env.REQ318_PANELS_ONLY ? [] : [390, 1280]) {
            for (const lang of ['pt-br', 'en']) await checkLogin(browser, { width, height: 900 }, lang);
        }
        await checkPanels(browser);
        result.handshake = fixture('handshake');
    } finally {
        await browser.close();
        fs.writeFileSync(process.env.REQ318_OUTPUT, JSON.stringify(result, null, 2) + '\n');
    }
}

main().catch(error => {
    console.error(error.message.replace(/[a-f0-9]{40,}/gi, '[contexto]'));
    process.exitCode = 1;
});
