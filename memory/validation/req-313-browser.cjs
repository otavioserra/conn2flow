const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');
const { chromium } = require('playwright');

const gestor = resolve(__dirname, '../../gestor');
const read = (file) => readFileSync(resolve(gestor, file), 'utf8');

async function verify() {
    const browser = await chromium.launch({ channel: 'chrome' });
    try {
        const page = await browser.newPage({ viewport: { width: 1280, height: 800 } });
        const results = [];
        for (const language of ['pt-br', 'en']) {
            const css = read(`modulos/dashboard/resources/${language}/pages/dashboard/dashboard.precompiled.css`);
            const topbar = read(`resources/${language}/components/admin-topbar-tailwind/admin-topbar-tailwind.html`);
            await page.setContent(`<!doctype html><meta charset="utf-8"><style>${css}
                .subnav { position: sticky; top: 4rem; height: 2rem; }
                body.c2f-toolbar-ativa header { top: 30px; }
                body.c2f-toolbar-ativa .subnav { top: calc(4rem + 30px); }
                </style><body class="c2f-toolbar-ativa">
                <iframe id="c2f-site-toolbar" style="position:fixed;top:0;height:30px;border:0"></iframe>
                <main>${topbar}<nav class="subnav"></nav><div style="height:2000px"></div></main>`);
            await page.addScriptTag({ content: read('modulos/dashboard/dashboard.toolbar.min.js') });

            for (const width of [1280, 390]) {
                await page.setViewportSize({ width, height: 800 });
                for (const [offset, scroll] of [[30, 0], [30, 100], [74, 100], [30, 100]]) {
                    const measured = await page.evaluate(async ({ offset, scroll }) => {
                        window.scrollTo(0, scroll);
                        window.dispatchEvent(new MessageEvent('message', {
                            origin: location.origin,
                            data: { type: 'c2f-toolbar:resize', height: offset, offset }
                        }));
                        await new Promise((done) => requestAnimationFrame(() => requestAnimationFrame(done)));
                        const toolbar = document.querySelector('#c2f-site-toolbar').getBoundingClientRect();
                        const header = document.querySelector('[data-admin-topbar]');
                        const style = getComputedStyle(header);
                        return {
                            toolbar: [toolbar.y, toolbar.height],
                            header: [header.getBoundingClientRect().y, header.getBoundingClientRect().height],
                            subnav: document.querySelector('.subnav').getBoundingClientRect().y,
                            position: style.position, top: style.top, background: style.backgroundColor,
                            gap: style.gap, padding: style.paddingLeft, scroll: window.scrollY,
                            bodyActive: document.body.classList.contains('c2f-toolbar-ativa')
                        };
                    }, { offset, scroll });
                    assert.deepEqual(measured.toolbar, [0, offset]);
                    assert.deepEqual(measured.header, [offset, 64]);
                    assert.equal(measured.subnav, 64 + offset);
                    assert.equal(measured.position, 'sticky');
                    assert.equal(measured.top, offset + 'px');
                    assert.match(measured.background, /(?:\/ |, )0\.95\)$/);
                    assert.equal(measured.gap, width === 1280 ? '12px' : '8px');
                    assert.equal(measured.padding, width === 1280 ? '16px' : '12px');
                    assert.equal(measured.scroll, scroll);
                    assert.equal(measured.bodyActive, true);
                    results.push({ language, width, offset, ...measured });
                }
            }
        }
        console.log('[\n    ' + results.map((result) => JSON.stringify(result)).join(',\n    ') + '\n]');
    } finally {
        await browser.close();
    }
}

verify().catch((error) => {
    console.error(error);
    process.exitCode = 1;
});
