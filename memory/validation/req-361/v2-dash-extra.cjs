const { abrir, DIR } = require('./lib.cjs');
const fs = require('fs');
const sleep = ms => new Promise(r => setTimeout(r, ms));
(async () => {
  const out = {};
  for (const [w, h] of [[1280, 800], [390, 844]]) for (const red of [false, true]) {
    const { browser, page } = await abrir('', 'cookies-local.txt', { width: w, height: h }, red);
    await page.goto('https://conn2flow.local/dashboard/', { waitUntil: 'networkidle' }); await sleep(800);
    await page.click('#dashboard-tab-btn-widgets'); await sleep(300);
    await page.click('#dashboard-options > summary'); await page.click('#dashboard-edit-mode'); await sleep(500);
    const r = await page.evaluate(() => { const c = document.querySelector('.dashboard-widget-card'); const dh = c.querySelector('.dashboard-widget-drag-handle'); const cs = dh && getComputedStyle(dh); const rr = dh && dh.getBoundingClientRect(); return { board: document.getElementById('dashboard-widgets-grid').classList.contains('is-board'), dh: !!dh, display: cs && cs.display, rect: rr && [Math.round(rr.width), Math.round(rr.height)], cols: document.getElementById('dashboard-widgets-grid').dataset.boardCols }; });
    await page.evaluate(() => { const c = [...document.querySelectorAll('.dashboard-widget-card')].pop(); c.focus({ preventScroll: true }); }); await sleep(200);
    await page.keyboard.down('ArrowDown'); await sleep(120);
    r.seloTeclado = await page.evaluate(() => { const c = document.activeElement; const cs = getComputedStyle(c, '::after'); return { geo: c.getAttribute('data-geometry'), tab: cs.fontVariantNumeric, trans: cs.transitionDuration, content: cs.content.slice(0, 30) }; });
    await page.keyboard.up('ArrowDown'); await sleep(100);
    r.seloSumiu = await page.evaluate(() => document.querySelectorAll('[data-geometry]').length === 0);
    await page.keyboard.press('ArrowUp'); await sleep(1200);
    out[`${w}-${red ? 'reduce' : 'normal'}`] = r;
    await browser.close();
  }
  fs.writeFileSync(DIR + '/v2-dash-extra.json', JSON.stringify(out, null, 1)); console.log(JSON.stringify(out));
})();
