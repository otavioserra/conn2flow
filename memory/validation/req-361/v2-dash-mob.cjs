const { abrir, DIR } = require('./lib.cjs');
const fs = require('fs');
const sleep = ms => new Promise(r => setTimeout(r, ms));
(async () => {
  const out = {};
  for (const red of [false, true]) {
    const { browser, page } = await abrir('', 'cookies-local.txt', { width: 390, height: 844 }, red);
    await page.goto('https://conn2flow.local/dashboard/', { waitUntil: 'networkidle' }); await sleep(800);
    await page.click('#dashboard-tab-btn-widgets'); await sleep(300);
    await page.click('#dashboard-options > summary'); await page.click('#dashboard-edit-mode'); await sleep(500);
    await page.evaluate(() => document.querySelector('.dashboard-widget-card').scrollIntoView({ block: 'center' })); await sleep(300);
    const info = await page.evaluate(() => { const dh = document.querySelector('.dashboard-widget-card .dashboard-widget-drag-handle'); const r = dh.getBoundingClientRect(); const top = document.elementFromPoint(r.x + r.width / 2, r.y + r.height / 2); return { r: [r.x, r.y], top: top && (top.className || top.tagName).toString().slice(0, 60), same: top === dh || dh.contains(top) }; });
    const dh = page.locator('.dashboard-widget-card .dashboard-widget-drag-handle').first(); const hb = await dh.boundingBox();
    const sx = hb.x + 14, sy = hb.y + 14;
    await page.mouse.move(sx, sy); await page.mouse.down(); await page.mouse.move(sx + 5, sy + 30, { steps: 3 }); await page.mouse.move(sx + 10, sy + 80, { steps: 4 });
    const s = await page.evaluate(() => { const c = document.querySelector('.is-dragging'); return { dragging: !!c, geo: c && c.getAttribute('data-geometry'), guias: [...document.querySelectorAll('.dashboard-board-guide')].filter(x => !x.hidden).length }; });
    await page.screenshot({ path: `${DIR}/v2-dash-390-${red ? 'reduce' : 'normal'}-arraste.png` });
    await page.mouse.move(sx, sy, { steps: 4 }); await page.mouse.up(); await sleep(1200);
    out[red ? 'reduce' : 'normal'] = { info, durante: s, aposSolto: await page.evaluate(() => document.querySelectorAll('[data-geometry], .dashboard-board-guide, .is-dragging').length) };
    await browser.close();
  }
  fs.writeFileSync(DIR + '/v2-dash-mob.json', JSON.stringify(out, null, 1)); console.log(JSON.stringify(out));
})();
