// Executar no Core: node memory/validation/req324/lab.cjs [cookie-jar-do-Lab]
const assert = require('node:assert/strict');
const fs = require('node:fs');
const { chromium, request } = require('@playwright/test');

const central = 'https://conn2flow.local';
const slugs = [
    ['plataforma/', 'platform/'],
    ['plataforma/editor/', 'platform/editor/'],
    ['plataforma/ia/', 'platform/ai/'],
    ['plataforma/modulos-e-plugins/', 'platform/modules-and-plugins/'],
    ['plataforma/deploy-e-atualizacao/', 'platform/deploy-and-updates/'],
    ['plataforma/seguranca/', 'platform/security/'],
    ['plataforma/desenvolvimento-com-agentes/', 'platform/building-with-agents/'],
    ['comece-a-construir/', 'start-building/'],
    ['apresentacoes/conn2flow/', 'presentations/conn2flow/'],
    ['codeflow-para-devs/', 'codeflow-for-devs/'],
];

async function conferirAlternativas(page, pt, en, base = central) {
    const tags = await page.locator('head link[rel="alternate"][hreflang]').evaluateAll(
        links => links.map(link => [link.hreflang, link.href]).sort((a, b) => a[0].localeCompare(b[0]))
    );
    assert.deepEqual(tags, [['en', base + en], ['pt-br', base + pt]]);
    assert.deepEqual(await page.evaluate(() => window.gestor.pageLanguageUrls), {
        'pt-br': base + pt,
        en: base + en,
    });
}

async function conferirTopbar(browser, jarPath) {
    const page = await browser.newPage({ ignoreHTTPSErrors: true, viewport: { width: 1280, height: 900 } });
    try {
        const cookies = fs.readFileSync(jarPath, 'utf8').split(/\r?\n/)
            .map(line => line.replace(/^#HttpOnly_/, '')).filter(line => line && !line.startsWith('#'))
            .map(line => line.split('\t')).filter(columns => columns.length >= 7)
            .map(([, , path, , , name, value]) => ({ domain: new URL(central).hostname, path, name, value, secure: true }));
        await page.context().addCookies(cookies);
        const query = '?qa=req324#language';
        const response = await page.goto(central + '/admin-environment/' + query);
        assert.equal(response.status(), 200);
        const checks = [];
        for (const [language, path] of [['en', '/en/admin-environment/'], ['pt-br', '/admin-environment/']]) {
            await Promise.all([
                page.waitForURL(central + path + query),
                page.locator('#topbar-language').selectOption(language, { force: true }),
            ]);
            checks.push({ language, path, queryAndHashPreserved: true });
        }
        return checks;
    } finally {
        await page.close();
    }
}

async function main() {
    const api = await request.newContext({ ignoreHTTPSErrors: true });
    const browser = await chromium.launch();
    const report = { redirects: [], hreflang: [], selector: [], menus: [] };
    try {
        for (const [oldSlug, newSlug] of slugs) {
            const oldPath = '/en/' + oldSlug;
            const newPath = '/en/' + newSlug;
            const redirect = await api.get(central + oldPath + '?ref=req324', { maxRedirects: 0 });
            assert.equal(redirect.status(), 301, oldPath);
            const destination = new URL(redirect.headers().location, central);
            assert.equal(destination.href, central + newPath + '?ref=req324', oldPath);
            const [english, portuguese] = await Promise.all([
                api.get(destination.href, { maxRedirects: 0 }),
                api.get(central + '/' + oldSlug, { maxRedirects: 0 }),
            ]);
            assert.equal(english.status(), 200, newPath);
            assert.equal(portuguese.status(), 200, '/' + oldSlug);
            report.redirects.push({ oldPath, newPath, oldStatus: 301, newStatus: 200, portugueseStatus: 200 });
        }

        const page = await browser.newPage({ ignoreHTTPSErrors: true, viewport: { width: 390, height: 900 } });
        for (const [pt, en] of [
            ['/exclusao-de-dados/', '/en/data-deletion/'],
            ['/novidades/', '/en/news/'],
            ['/plataforma/', '/en/platform/'],
        ]) {
            for (const route of [pt, en]) {
                const response = await page.goto(central + route);
                assert.equal(response.status(), 200, route);
                await conferirAlternativas(page, pt, en);
                report.hreflang.push(route);
            }
        }
        const menuTarget = await page.locator('header a[href$="/en/platform/"], footer a[href$="/en/platform/"]').count();
        assert.ok(menuTarget > 0, 'Menu EN deve apontar para /en/platform/');
        report.menus.push({ path: '/en/platform/', links: menuTarget });

        const query = '?code=123#status';
        await page.goto(central + '/exclusao-de-dados/' + query);
        const widgetConfigured = await page.evaluate(() => window.gestor.languages?.widgetActive === true);
        if (!widgetConfigured) {
            // O Lab pode ter o seletor desativado. Exercita o widget real sem mudar a configuração do servidor.
            await page.addInitScript(() => {
                let config;
                Object.defineProperty(window, 'gestor', {
                    configurable: true,
                    get: () => config,
                    set: (value) => {
                        config = value;
                        value.languages = {
                            widgetActive: true,
                            codigos: value.pageLanguages.map(codigo => ({ codigo, nome: codigo })),
                        };
                    },
                });
            });
            await page.reload();
        }
        for (const [language, route] of [['en', '/en/data-deletion/'], ['pt-br', '/exclusao-de-dados/']]) {
            const widget = page.frameLocator('#gestor-language-iframe');
            await widget.locator('#gestor-language-btn').click({ timeout: 10000 });
            await Promise.all([
                page.waitForURL(central + route + query),
                widget.locator('#gestor-language-popup .item[data-lang="' + language + '"]').click(),
            ]);
            report.selector.push({ language, path: new URL(page.url()).pathname, queryAndHashPreserved: true, widgetConfigured });
        }
        if (process.argv[2]) report.topbar = await conferirTopbar(browser, process.argv[2]);
        const distributed = 'https://distribuido-conn2flow.local';
        const distributedPage = await browser.newPage({ ignoreHTTPSErrors: true });
        for (const route of ['/exclusao-de-dados/', '/en/data-deletion/']) {
            const response = await distributedPage.goto(distributed + route);
            assert.equal(response.status(), 200, route);
            await conferirAlternativas(distributedPage, '/exclusao-de-dados/', '/en/data-deletion/', distributed);
            report.hreflang.push(distributed + route);
        }
        return report;
    } finally {
        await browser.close();
        await api.dispose();
    }
}

main().then(result => console.log(JSON.stringify(result, null, 2))).catch(error => {
    console.error(error);
    process.exitCode = 1;
});
