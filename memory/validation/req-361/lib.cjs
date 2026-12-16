const path = require('path');
const fs = require('fs');
const { chromium } = require('C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow/node_modules/playwright');
const DIR = __dirname;
function cookies(file) {
  return fs.readFileSync(path.join(DIR, file), 'utf8').split(/\r?\n/).filter(l => l && !l.startsWith('#')).map(l => {
    const p = l.split('\t');
    return { name: p[5], value: p[6], domain: p[0], path: p[2], expires: Number(p[4]), secure: true, httpOnly: true, sameSite: 'Lax' };
  });
}
async function abrir(host, jar, vp, reduce) {
  const browser = await chromium.launch({ headless: true });
  const ctx = await browser.newContext({ ignoreHTTPSErrors: true, viewport: vp, reducedMotion: reduce ? 'reduce' : 'no-preference' });
  await ctx.addCookies(cookies(jar));
  const page = await ctx.newPage();
  const logs = [];
  page.on('console', m => { if (['error', 'warning'].includes(m.type())) logs.push({ t: m.type(), url: page.url(), text: m.text().slice(0, 300) }); });
  page.on("pageerror", e => logs.push({ t: "pageerror", url: page.url(), text: String(e).slice(0, 300), stack: String(e.stack || "").slice(0, 900) }));
  page.on('response', r => { if (r.status() >= 400) logs.push({ t: 'http' + r.status(), url: r.url().slice(0, 200) }); });
  return { browser, ctx, page, logs };
}
module.exports = { abrir, DIR, cookies };
