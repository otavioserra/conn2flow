const assert = require('node:assert/strict');
const fs = require('node:fs');
const { execFileSync } = require('node:child_process');
const { chromium } = require('@playwright/test');

const lab = 'https://conn2flow.local';
const tunnel = 'https://conn2flow-dev.conn2flow.com';
const out = 'temp/req321';
const previous = '4e724ead';
const report = { select: [], guides: [], failures: [] };

function cookiesFor(origin) {
    const domain = new URL(origin).hostname;
    return fs.readFileSync(out + '/central.txt', 'utf8').split(/\r?\n/)
        .map(line => line.replace(/^#HttpOnly_/, ''))
        .filter(line => line && !line.startsWith('#'))
        .map(line => line.split('\t'))
        .filter(parts => parts.length >= 7)
        .map(([, , path, , , name, value]) => ({ domain, path, name, value, secure: true }));
}

async function open(browser, origin, width) {
    const context = await browser.newContext({ ignoreHTTPSErrors: true, viewport: { width, height: 850 } });
    await context.addCookies(cookiesFor(origin));
    const page = await context.newPage();
    const errors = [];
    page.on('pageerror', error => errors.push(error.name));
    return { context, page, errors };
}

async function select(browser, origin, width, baseline) {
    const { context, page, errors } = await open(browser, origin, width);
    try {
        if (baseline) {
            for (const [name, source] of [
                ['controles', 'gestor/assets/interface/controles.min.js'],
                ['dashboard.toolbar', 'gestor/modulos/dashboard/dashboard.toolbar.min.js'],
            ]) {
                const body = execFileSync('git', ['show', previous + ':' + source]);
                await page.route(url => new RegExp('/' + name.replace('.', '[./]') + '(?:\\.min)?\\.js$').test(url.pathname),
                    route => route.fulfill({ contentType: 'application/javascript', body }));
            }
        }
        const response = await page.goto(origin + '/host-manager/usuarios/#nova-conta', { waitUntil: 'domcontentloaded' });
        const toolbar = page.locator('#c2f-site-toolbar');
        assert.ok(response.ok() && new URL(page.url()).pathname === '/host-manager/usuarios/', new URL(page.url()).pathname);
        let fixture = false;
        if (process.env.C2F_REQ321_TOOLBAR_FIXTURE === '1' && !await toolbar.count()) {
            await page.evaluate(() => {
                const bar = document.createElement('iframe');
                bar.id = 'c2f-site-toolbar';
                bar.src = '/dashboard-site-toolbar/?page_id=host-manager-usuarios';
                bar.style.cssText = 'position:fixed;top:0;left:0;width:100%;height:34px;border:0;z-index:2147483000';
                document.body.classList.add('c2f-toolbar-ativa');
                document.body.prepend(bar);
            });
            await page.addScriptTag({ url: origin + '/dist/dashboard/toolbar.js' });
            fixture = true;
        }
        await toolbar.waitFor({ state: 'visible', timeout: 7000 });
        await page.waitForFunction(() => parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--c2f-toolbar-offset')) > 0);
        const trigger = page.locator('dialog .c2fc-select-gatilho:visible, .modal .c2fc-select-gatilho:visible').first();
        await trigger.click();
        await page.waitForFunction(() => document.querySelector('.c2fc-select-gatilho[aria-expanded="true"]'));
        await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
        const geometry = await trigger.evaluate(button => {
            const panel = button.closest('.c2fc-select').querySelector('.c2fc-select-painel');
            const bar = document.querySelector('#c2f-site-toolbar');
            const a = button.getBoundingClientRect();
            const b = panel.getBoundingClientRect();
            return {
                toolbar: bar.getBoundingClientRect().height,
                offset: parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--c2f-toolbar-offset')),
                gap: b.y >= a.y ? b.y - a.bottom : a.y - b.bottom,
                dx: b.x - a.x,
                dw: b.width - a.width,
                popover: panel.matches(':popover-open'),
            };
        });
        report.select.push({ origin, width, baseline, fixture, ...geometry, errors });
        await page.screenshot({ path: out + '/select-' + new URL(origin).hostname + '-' + width + '-' + (baseline ? 'before' : 'after') + '.png' });
        assert.ok(geometry.toolbar > 0 && geometry.offset > 0);
        if (!baseline) {
            assert.ok(geometry.gap >= 3 && geometry.gap <= 5, JSON.stringify(geometry));
            assert.ok(Math.abs(geometry.dx) <= 1 && Math.abs(geometry.dw) <= 1, JSON.stringify(geometry));
            assert.deepEqual(errors, []);
        }
    } finally {
        await context.close();
    }
}

async function guide(browser, origin, lang, width) {
    const { context, page, errors } = await open(browser, origin, width);
    try {
        await context.grantPermissions(['clipboard-read', 'clipboard-write'], { origin });
        await page.goto(origin + (lang === 'en' ? '/en' : '') + '/admin-environment/', { waitUntil: 'domcontentloaded' });
        await page.locator('button[data-tab="usuario"]').click();
        const section = page.locator('section[aria-labelledby="oauth-guide-title"]');
        const labels = lang === 'en'
            ? ['Social login setup guides', 'Google Login', 'Meta (Facebook) Login']
            : ['Guias de configuração de login social', 'Login com Google', 'Login com Meta (Facebook)'];
        assert.equal(await section.locator('h5').textContent(), labels[0]);
        for (const [index, provider] of ['google', 'meta'].entries()) {
            const details = section.locator('details').nth(index);
            assert.equal(await details.locator('summary').textContent(), labels[index + 1]);
            await details.locator('summary').click();
            const link = details.locator('a');
            assert.equal(await link.getAttribute('href'),
                provider === 'google' ? 'https://console.cloud.google.com/' : 'https://developers.facebook.com/apps/');
            assert.equal(await link.getAttribute('target'), '_blank');
            assert.equal(await link.getAttribute('rel'), 'noopener noreferrer');
            assert.equal(await details.locator('li').count(), 4);
            for (const id of provider === 'google' ? ['origin', 'google-uri'] : ['meta-uri']) {
                const expected = id === 'origin' ? origin : origin + '/oauth-callback/?provider=' + provider;
                assert.equal(await details.locator('#oauth-guide-' + id).inputValue(), expected);
                await details.locator('[data-oauth-copy="oauth-guide-' + id + '"]').click();
                await page.waitForFunction(() => {
                    const status = document.getElementById('oauth-guide-copy-status');
                    return status.textContent === status.dataset.copied;
                });
                assert.equal(await page.evaluate(() => navigator.clipboard.readText()), expected);
            }
            assert.equal(await section.locator('details[open]').count(), 1);
        }
        const overflow = await page.evaluate(() => document.documentElement.scrollWidth - innerWidth);
        assert.ok(overflow <= 1, 'horizontal overflow: ' + overflow);
        assert.deepEqual(errors, []);
        report.guides.push({ origin, lang, width, copied: 3, providers: 2, overflow, errors });
        await section.screenshot({ path: out + '/guide-' + lang + '-' + width + '.png' });
    } finally {
        await context.close();
    }
}

(async () => {
    const browser = await chromium.launch();
    try {
        const origin = process.env.C2F_REQ321_ORIGIN || tunnel;
        const check = async (name, task) => {
            try { await task(); }
            catch (error) { report.failures.push({ name, message: error.message }); }
        };
        if (process.env.C2F_REQ321_BASELINE === '1') {
            await check('baseline', () => select(browser, origin, 1280, true));
        } else {
            for (const target of [...new Set([origin, lab])]) {
                for (const width of [1280, 390]) {
                    await check('select ' + target + ' ' + width, () => select(browser, target, width, false));
                }
                for (const lang of ['pt-br', 'en']) {
                    for (const width of [1280, 390]) {
                        await check('guide ' + target + ' ' + lang + ' ' + width, () => guide(browser, target, lang, width));
                    }
                }
            }
        }
    } finally {
        await browser.close();
        fs.writeFileSync(out + '/lab' + (process.env.C2F_REQ321_BASELINE === '1' ? '-baseline' : '') + '.json', JSON.stringify(report, null, 2));
    }
    assert.deepEqual(report.failures, []);
})().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
