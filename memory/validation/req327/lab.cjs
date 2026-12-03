const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require('@playwright/test');

const targets = [
    ['central', 'https://conn2flow.local'],
    ['distribuido', 'https://distribuido-conn2flow.local'],
];
const output = path.join(__dirname, 'lab.json');
const domain = 'req327-check.example.com';
const report = [];

function readCookies(file, host) {
    return fs.readFileSync(file, 'utf8').split(/\r?\n/)
        .map(line => line.replace(/^#HttpOnly_/, ''))
        .filter(line => line && !line.startsWith('#'))
        .map(line => line.split('\t'))
        .filter(parts => parts.length >= 7)
        .map(([, , path, , , name, value]) => ({ domain: host, path, name, value, secure: true }));
}

async function submit(page, settings) {
    return page.evaluate(async fields => {
        const response = await fetch(location.href, {
            method: 'POST',
            body: new URLSearchParams({ ajax: 'sim', ajaxOpcao: 'salvar', ...fields }),
        });
        return { code: response.status, ...await response.json() };
    }, settings);
}

async function open(page, origin, language) {
    const url = origin + (language === 'en' ? '/en' : '') + '/admin-environment/';
    const response = await page.goto(url, { waitUntil: 'domcontentloaded' });
    assert.equal(response.status(), 200);
    assert.equal(page.url(), url);
    const section = page.locator('#site-domains');
    await section.waitFor();
    return section;
}

async function runTarget(browser, label, origin) {
    const hostname = new URL(origin).hostname;
    const context = await browser.newContext({ ignoreHTTPSErrors: true, viewport: { width: 1280, height: 850 } });
    await context.addCookies(readCookies(process.argv[label === 'central' ? 2 : 3], hostname));
    const page = await context.newPage();
    const errors = [];
    page.on('pageerror', error => errors.push(error.name));
    const evidence = { origin, views: [], errors };
    report.push(evidence);
    let original;
    let changed = false;
    try {
        for (const language of ['pt-br', 'en']) {
            for (const width of [1280, 390]) {
                await page.setViewportSize({ width, height: 850 });
                const section = await open(page, origin, language);
                const title = await section.locator('h4').innerText();
                assert.equal(title, language === 'en' ? 'Site domains (Domain park)' : 'Domínios do Site (Parque de Domínios)');
                assert.ok((await section.locator('[data-domain-list] li').count()) > 0);
                const installation = section.locator('li').filter({ has: page.locator('[data-domain-installation]') });
                assert.ok((await installation.count()) > 0);
                assert.equal(await installation.locator('[data-domain-remove]').count(), 0);
                assert.equal(await section.locator('input[name="site_primary_domain"]:checked').count(), 1);
                assert.doesNotMatch(await section.innerText(), /@\[\[|#site-domains-/);
                const field = await section.locator('#site-domain-new').evaluate(input => {
                    const style = getComputedStyle(input);
                    const button = input.parentElement.querySelector('button');
                    return {
                        border: style.borderTopWidth,
                        radius: style.borderTopLeftRadius,
                        height: input.getBoundingClientRect().height,
                        buttonHeight: button.getBoundingClientRect().height,
                        placeholder: input.placeholder,
                    };
                });
                assert.equal(field.border, '1px');
                assert.equal(field.radius, '8px');
                assert.ok(field.height >= 40);
                assert.equal(field.height, field.buttonHeight);
                assert.equal(field.placeholder, language === 'en' ? 'e.g. www.example.com' : 'Ex.: www.exemplo.com');
                const overflow = await page.evaluate(() => document.documentElement.scrollWidth - innerWidth);
                assert.ok(overflow <= 0, String(overflow));
                if ((label === 'central' && language === 'pt-br' && width === 1280)
                    || (label === 'distribuido' && language === 'en' && width === 390)) {
                    await section.screenshot({ path: path.join(__dirname, label + '.png') });
                }
                evidence.views.push({ language, width, title, protected: await installation.count(), overflow, field });
            }
        }
        await page.setViewportSize({ width: 1280, height: 850 });
        const section = await open(page, origin, 'pt-br');
        original = {
            site_primary_domain: await section.getAttribute('data-primary'),
            site_parked_domains: await section.getAttribute('data-parked'),
        };
        const installation = (await section.getAttribute('data-installation')).split(',')[0];
        const input = section.locator('#site-domain-new');
        const messages = section.locator('#site-domain-message');
        await input.fill('*.example.com');
        await section.locator('[data-domain-add]').click();
        assert.equal(await messages.innerText(), 'Informe um hostname válido.');
        await input.fill(installation);
        await input.press('Enter');
        assert.equal(await messages.innerText(), 'Esse domínio já está no parque.');
        assert.equal((await submit(page, {
            site_primary_domain: installation, site_parked_domains: installation,
        })).status, 'error');
        evidence.rejectedProtectedChange = true;

        const testValue = [original.site_parked_domains, domain].filter(Boolean).join(',');
        assert.ok(!testValue.split(',').slice(0, -1).includes(domain));
        await input.fill('HTTPS://REQ327-CHECK.EXAMPLE.COM:443/path');
        await input.press('Enter');
        await section.locator('input[value="' + domain + '"]').check();
        // Exercise the real Save button, forwarding only the settings changed by this test.
        const saveUrl = page.url();
        await page.route(saveUrl, async route => {
            const request = route.request();
            if (request.method() !== 'POST') return route.continue();
            const payload = new URLSearchParams(request.postData());
            if (payload.get('ajaxOpcao') !== 'salvar') return route.continue();
            assert.equal(payload.get('site_primary_domain'), domain);
            assert.equal(payload.get('site_parked_domains'), testValue);
            const keys = ['ajax', 'ajaxOpcao', 'site_primary_domain', 'site_parked_domains'];
            return route.continue({ postData: new URLSearchParams(keys.map(key => [key, payload.get(key)])).toString() });
        });
        changed = true;
        const [saved] = await Promise.all([
            page.waitForResponse(response => response.url() === saveUrl && response.request().method() === 'POST'),
            page.locator('#btn-salvar').click(),
        ]);
        await page.unroute(saveUrl);
        assert.equal((await saved.json()).status, 'success');
        const base = 'https://' + domain;
        const values = {
            '#oauth-guide-google-uri': base + '/oauth-callback/?provider=google',
            '#oauth-guide-meta-uri': base + '/oauth-callback/?provider=meta',
            '#oauth-meta-deletion-callback': base + '/_api/auth/meta-data-deletion',
        };
        for (const [selector, value] of Object.entries(values)) {
            await page.waitForFunction(({ selector, value }) => document.querySelector(selector)?.value === value, { selector, value });
        }
        await open(page, origin, 'en');
        assert.equal(await section.getAttribute('data-primary'), domain);
        assert.equal(await section.locator('input[name="site_primary_domain"]:checked').inputValue(), domain);
        evidence.persistedAndCopied = true;
        for (const [selector, value] of Object.entries(values)) assert.equal(await page.locator(selector).inputValue(), value);

        const publicContext = await browser.newContext({ ignoreHTTPSErrors: true });
        try {
            const response = await publicContext.request.get(origin + '/', { maxRedirects: 0 });
            assert.equal(response.status(), 200);
            const head = await page.evaluate(html => {
                const doc = new DOMParser().parseFromString(html, 'text/html');
                return {
                    canonical: doc.querySelector('link[rel="canonical"]')?.getAttribute('href') ?? null,
                    alternates: [...doc.querySelectorAll('link[hreflang]')].map(link => link.getAttribute('href')),
                };
            }, await response.text());
            assert.equal(new URL(head.canonical).hostname, domain);
            assert.ok(head.alternates.length > 0);
            assert.ok(head.alternates.every(url => new URL(url).hostname === domain));
            const cookieDomains = response.headersArray()
                .filter(header => header.name.toLowerCase() === 'set-cookie')
                .map(header => /(?:^|;\s*)domain=([^;]+)/i.exec(header.value)?.[1] ?? hostname);
            assert.ok(cookieDomains.length > 0);
            assert.ok(cookieDomains.every(value => value.replace(/^\./, '') === hostname));
            evidence.publicUrls = { ...head, cookieDomains };

            const start = await publicContext.request.get(origin + '/social-login/?provider=google', { maxRedirects: 0 });
            const location = start.headers().location ?? '';
            evidence.oauthStart = location.startsWith(base + '/') ? 'primary' : 'provider-unavailable';
        } finally {
            await publicContext.close();
        }

        await section.locator('li').filter({ hasText: domain }).locator('[data-domain-remove]').click();
        assert.equal(await section.locator('input[name="site_primary_domain"]:checked').inputValue(), '');
        evidence.removedPrimaryFallback = true;
        assert.deepEqual(errors, []);
    } finally {
        try {
            if (changed) {
                await page.unrouteAll();
                assert.equal((await submit(page, original)).status, 'success');
                const restored = await open(page, origin, 'pt-br');
                assert.equal(await restored.getAttribute('data-primary'), original.site_primary_domain);
                assert.equal(await restored.getAttribute('data-parked'), original.site_parked_domains);
                evidence.restored = true;
            }
        } finally {
            await context.close();
        }
    }
}

(async () => {
    const browser = await chromium.launch();
    try {
        for (const [label, origin] of targets) await runTarget(browser, label, origin);
    } catch (error) {
        report.push({ failure: error.message });
        process.exitCode = 1;
    } finally {
        fs.writeFileSync(output, JSON.stringify(report, null, 2) + '\n');
        await browser.close();
    }
})();
