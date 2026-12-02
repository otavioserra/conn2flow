const assert = require('node:assert/strict');
const fs = require('node:fs');
const { spawnSync } = require('node:child_process');
const { chromium } = require('@playwright/test');

const lab = 'https://conn2flow.local';
const tunnel = 'https://conn2flow-dev.conn2flow.com';
const client = 'https://distribuido-conn2flow.local';
const out = 'temp/req321';
const report = {};

function fixture(action, args = {}) {
    const tenant = ['write-bundle', 'read-bundle'].includes(action) ? 'distribuido' : 'admin';
    const php = fs.readFileSync(__dirname + '/sessions-fixture.php', 'utf8');
    const input = Buffer.from(JSON.stringify({ action, ...args })).toString('base64');
    const result = spawnSync('ssh', ['-o', 'BatchMode=yes', 'otavio@lab.conn2flow.local', 'sudo', '-n', '-u', tenant, 'php'], {
        input: php.replace('// __INPUT__', '$input = json_decode(base64_decode("' + input + '"), true);'), encoding: 'utf8'
    });
    assert.equal(result.status, 0, 'Lab fixture ' + action + ' failed');
    return JSON.parse(result.stdout);
}

async function browserSession(browser, origin, jar, fresh = false) {
    const context = await browser.newContext({ ignoreHTTPSErrors: true });
    const domain = new URL(origin).hostname;
    const cookies = fs.readFileSync(out + '/' + jar + '.txt', 'utf8').split(/\r?\n/)
        .map(line => line.replace(/^#HttpOnly_/, '')).filter(line => line && !line.startsWith('#'))
        .map(line => line.split('\t')).filter(parts => parts.length >= 7)
        .map(([, , path, , , name, value]) => ({ domain, path, name, value, secure: true }))
        .filter(cookie => !fresh || !cookie.name.startsWith('_C2FSID'));
    await context.addCookies(cookies);
    return { context, page: await context.newPage() };
}

async function sessionId(context, origin, distributed = false) {
    const host = new URL(origin).hostname;
    const cookies = await context.cookies();
    const session = cookies.find(cookie => cookie.domain.replace(/^\./, '') === host &&
        cookie.name.startsWith('_C2FSID') && cookie.name.endsWith('-distributed') === distributed);
    assert.ok(session, 'Session cookie absent for ' + host);
    if (distributed) {
        assert.ok(session.secure && session.sameSite === 'None' && session.partitionKey);
        report.cookie = { secure: session.secure, sameSite: session.sameSite, partitioned: true, path: session.path };
    }
    return session.value;
}

async function oauth(browser) {
    const { context, page } = await browserSession(browser, tunnel, 'central', true);
    try {
        await page.route('https://accounts.google.com/**', route => route.fulfill({ body: 'OAuth authorization intercepted' }));
        await page.goto(tunnel + '/social-login/?provider=google');
        const auth = new URL(page.url());
        const expected = tunnel + '/oauth-callback/?provider=google';
        assert.equal(auth.hostname, 'accounts.google.com');
        const state = auth.searchParams.get('state');
        assert.ok(state);
        assert.equal(auth.searchParams.get('redirect_uri'), expected);
        const session = await sessionId(context, tunnel);
        assert.equal(fixture('oauth-uri', { session }).redirect, expected);
        // Um código deliberadamente inválido exercita a rota de callback sem autenticar no Google.
        await page.goto(expected + '&code=invalid-lab-code&state=' + encodeURIComponent(state));
        assert.equal(new URL(page.url()).pathname, '/signin/');
        assert.equal(fixture('oauth-uri', { session }).redirect, '');
        report.oauth = { authorizationRedirect: expected, stateBound: true, callbackConsumedState: true, providerGrant: false };
    } finally {
        await context.close();
    }
}

async function renew(browser) {
    const { context, page } = await browserSession(browser, client, 'distribuido', true);
    try {
        await page.goto(client + '/dashboard/');
        const session = await sessionId(context, client);
        const bundle = fixture('issue');
        assert.ok(bundle.access_token && bundle.refresh_token);
        assert.ok(fixture('write-bundle', { session, bundle }).ok);
        const old = fixture('read-bundle', { session });
        await page.goto(client + '/products/?probe=c2f321');
        const frame = page.frameLocator('.c2f-md-iframe');
        await frame.locator('[data-distributed-content]').waitFor();
        const initial = new URL(await frame.locator('body').evaluate(() => location.href));
        const id = initial.pathname.split('/')[3];
        const initialTtl = fixture('expire-context', { session: await sessionId(context, lab, true), context: id }).ttl;
        assert.ok(initialTtl > 900);
        await new Promise(resolve => setTimeout(resolve, 46000));
        const requests = [];
        page.on('request', request => {
            if (request.isNavigationRequest()) requests.push(new URL(request.url()).pathname);
        });
        const iframe = await page.locator('.c2f-md-iframe').elementHandle();
        const child = await iframe.contentFrame();
        const response = await child.goto(initial.href);
        assert.equal(response.status(), 200);
        await frame.locator('[data-distributed-content]').waitFor();
        const final = new URL(child.url());
        assert.equal(final.searchParams.get('probe'), 'c2f321');
        assert.notEqual(final.pathname.split('/')[3], id);
        assert.ok(requests.includes('/_distributed/frame/products/'));
        assert.ok(requests.includes('/_distributed/embed/'));
        assert.ok(!requests.some(path => /signin|\/login\//.test(path)));
        const rotated = fixture('read-bundle', { session });
        assert.notEqual(rotated.access, old.access);
        assert.notEqual(rotated.refresh, old.refresh);
        report.renewal = { status: response.status(), initialTtl, newContext: true, rotatedAccess: true, rotatedRefresh: true,
            queryPreserved: true, navigatedToLogin: false };
    } finally {
        await context.close();
    }
}

async function invalidRefresh(browser) {
    const { context, page } = await browserSession(browser, client, 'distribuido', true);
    const navigations = [];
    page.on('response', response => {
        if (response.request().isNavigationRequest()) {
            const route = new URL(response.url()).pathname.replace(/[a-f0-9]{64}/g, '[context]');
            navigations.push([route, response.status()]);
        }
    });
    try {
        await page.goto(client + '/dashboard/');
        const session = await sessionId(context, client);
        const bundle = { access_token: 'expired-fixture-token', refresh_token: 'invalid-fixture-token', expires_in: -1 };
        assert.ok(fixture('write-bundle', { session, bundle }).ok);
        await page.goto(client + '/products/');
        const frame = page.frameLocator('.c2f-md-iframe');
        await frame.locator('#form-entrar, [data-distributed-content]').first().waitFor({ timeout: 6000 });
        const location = new URL(await frame.locator('body').evaluate(() => window.location.href));
        assert.equal(location.origin, lab);
        assert.match(location.pathname, /^\/_distributed\/run\/[0-9a-f]{64}\/signin\//);
        report.invalidRefresh = { navigatedToLogin: true };
    } catch (error) {
        report.invalidRefresh = { navigations };
        throw error;
    } finally {
        await context.close();
    }
}

(async () => {
    const browser = await chromium.launch();
    try {
        const tasks = process.env.C2F_REQ321_INVALID_ONLY === '1'
            ? [invalidRefresh(browser)] : [oauth(browser), renew(browser), invalidRefresh(browser)];
        const checks = await Promise.allSettled(tasks);
        report.errors = checks.filter(check => check.status === 'rejected').map(check => String(check.reason));
        assert.deepEqual(report.errors, []);
    } finally {
        await browser.close();
        const name = process.env.C2F_REQ321_INVALID_ONLY === '1' ? 'invalid-refresh' : 'sessions';
        fs.writeFileSync(out + '/' + name + '.json', JSON.stringify(report, null, 2));
    }
})().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
