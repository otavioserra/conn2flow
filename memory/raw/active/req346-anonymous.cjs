const { chromium } = require('playwright');
const fs = require('node:fs');
const path = require('node:path');

(async () => {
  const browser = await chromium.launch({ headless: true });
  const context = await browser.newContext({ ignoreHTTPSErrors: true, viewport: { width: 1280, height: 900 } });
  const root = 'https://conn2flow.local';
  const results = [];
  try {
    for (const [route, expected] of [['/contacts/', 200], ['/subscription/', 200], ['/subscriptions/', 403], ['/orders/', 403], ['/products/', 403], ['/store/', 200], ['/cart/', 200]]) {
      const page = await context.newPage();
      const errors = [];
      page.on('pageerror', error => errors.push(error.message));
      page.on('console', message => { if (message.type() === 'error') errors.push(message.text()); });
      const response = await page.goto(root + route, { waitUntil: 'networkidle' });
      const text = await page.locator('body').innerText();
      const result = { route, expected, status: response.status(), url: page.url(), bodyLength: text.length, excerpt: text.slice(0, 350), errors };
      if (expected === 200 && ['/contacts/', '/subscription/'].includes(route)) {
        result.formCount = await page.locator('form').count();
        result.desktopOverflow = await page.evaluate(() => document.documentElement.scrollWidth - innerWidth);
        await page.screenshot({ path: path.join(__dirname, `req346-${route.split('/')[1]}-desktop.png`), fullPage: true });
        await page.setViewportSize({ width: 390, height: 844 });
        result.mobileOverflow = await page.evaluate(() => document.documentElement.scrollWidth - innerWidth);
        await page.screenshot({ path: path.join(__dirname, `req346-${route.split('/')[1]}-mobile.png`), fullPage: true });
      }
      results.push(result);
      await page.close();
    }
    // GET with no slug returns the public handler's validation response without changing data.
    const publicAjax = await context.request.get(root + '/subscription/?ajax=sim&ajaxOpcao=check-slug');
    const publicAjaxBody = await publicAjax.json();
    const adminAjax = await context.request.get(root + '/subscriptions/?ajax=sim&ajaxOpcao=check-slug&sem_permissao=1');
    const ajax = { publicStatus: publicAjax.status(), publicBody: publicAjaxBody, administrativeStatus: adminAjax.status(), administrativeBody: await adminAjax.json() };
    const cookies = await context.cookies();
    const report = { anonymousContext: true, authenticatedCookiesInjected: 0, cookieNames: cookies.map(cookie => cookie.name), results, ajax };
    fs.writeFileSync(path.join(__dirname, 'req346-anonymous.json'), JSON.stringify(report, null, 2) + '\n');
    console.log(JSON.stringify(report, null, 2));
    if (results.some(result => result.status !== result.expected || (result.expected === 200 && result.errors.length)) || ajax.publicStatus !== 200 || publicAjaxBody.data?.reason !== 'too-short' || ajax.administrativeStatus !== 403) process.exitCode = 1;
  } finally {
    await context.close();
    await browser.close();
  }
})().catch(error => { console.error(error); process.exitCode = 1; });
