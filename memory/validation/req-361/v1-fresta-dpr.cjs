// Experimento (somente no navegador): variantes do furo no DPR fracionario, mede linhas de dispositivo na borda superior do iframe
const { chromium } = require('C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow/node_modules/playwright');
const { cookies } = require('./lib.cjs');
const sleep = ms => new Promise(r => setTimeout(r, ms));
(async () => {
  const out = {};
  for (const dpr of [1.1, 1.25, 1.5, 1.75]) {
    const b = await chromium.launch(); const ctx = await b.newContext({ ignoreHTTPSErrors: true, viewport: { width: 1280, height: 800 }, deviceScaleFactor: dpr });
    await ctx.addCookies(cookies('cookies-dist.txt')); const page = await ctx.newPage(); const helper = await ctx.newPage();
    await page.goto('https://distribuido-conn2flow.local/products/', { waitUntil: 'networkidle' }); await sleep(2000);
    const fr = page.frames().find(f => /_distributed\/run\/.*products/.test(f.url()));
    const base = await page.screenshot();
    await fr.locator('button[data-lista-acao="excluir"]').first().click(); await sleep(500);
    const rows = async (buf) => helper.evaluate(async ({ b64, dpr }) => { const bmp = await createImageBitmap(await (await fetch('data:image/png;base64,' + b64)).blob()); const c = new OffscreenCanvas(bmp.width, bmp.height); const x = c.getContext('2d'); x.drawImage(bmp, 0, 0); const X = Math.round(1100 * dpr); const top = 64 * dpr; const r = {}; for (let y = Math.floor(top) - 2; y <= Math.floor(top) + 3; y++) { const d = x.getImageData(X, y, 1, 1).data; r[y] = +(0.2126 * d[0] + 0.7152 * d[1] + 0.0722 * d[2]).toFixed(1); } return r; }, { b64: buf.toString('base64'), dpr });
    const rb = await rows(base);
    const res = { topDev: 64 * dpr, base: rb };
    const orig = await page.evaluate(() => document.querySelector('.c2f-distributed-backdrop').style.clipPath);
    for (const [nome, topCss] of [['atual(floor)', null], ['exato', 64], ['ceil', Math.ceil(64 * dpr - 0.01) / dpr], ['round', Math.round(64 * dpr) / dpr]]) {
      if (topCss !== null) await page.evaluate(t => { const s = document.querySelector('.c2f-distributed-backdrop'); s.style.clipPath = s.style.clipPath.replace(/260px [\d.]+px/g, '260px ' + t + 'px').replace(/1280px ([\d.]+)px\)$/, '1280px ' + t + 'px)').replace(/1280px [\d.]+px, 260px/, '1280px ' + t + 'px, 260px'); }, topCss);
      await sleep(150);
      const clip = await page.evaluate(() => document.querySelector('.c2f-distributed-backdrop').style.clipPath);
      const ro = await rows(await page.screenshot());
      res[nome] = { topCss, clip: clip.split(', ').slice(5).join(', '), ratio: Object.fromEntries(Object.keys(ro).map(k => [k, +(ro[k] / rb[k]).toFixed(3)])) };
      await page.evaluate(o => { document.querySelector('.c2f-distributed-backdrop').style.clipPath = o; }, orig);
    }
    await fr.locator('.c2fc-overlay [data-c2fc-cancelar]').click(); await sleep(400);
    out['dpr' + dpr] = res; await b.close();
  }
  require('fs').writeFileSync(__dirname + '/evidencias-v1-fresta-dpr.json', JSON.stringify(out, null, 1));
  console.log(JSON.stringify(out, null, 1));
})();
