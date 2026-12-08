// Rode na raiz do Core. --baseline só registra os sintomas. --widget-on ativa e restaura o widget no Central do Lab.
const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const { chromium } = require('playwright');
const { expect } = require('@playwright/test');

const targets = {
  'conn2flow-site-distribuido-lab': ['https://distribuido-conn2flow.local', '/3d-catalog/'],
  'snapphoton-local': ['https://snapphoton.local', '/products/'],
  'conn2flow-site-local': ['https://conn2flow.local', '/products/add/'],
};
const baseline = process.argv.includes('--baseline');
const mobile = process.argv.includes('--mobile');
const products = process.argv.includes('--products');
const widgetOn = process.argv.includes('--widget-on');
const restoreWidget = process.argv.includes('--restore-widget-off');
const selected = process.argv.slice(2).filter((arg) => !['--baseline', '--mobile', '--products', '--widget-on', '--restore-widget-off'].includes(arg));
const centralId = 'conn2flow-site-local';
const results = {};
const shots = 'temp/req339';
const imageButton = '._gestor-widgetImage-btn-add, .catalog3d-imagepick-btn';
const imagePath = 'input._gestor-widgetImage-file-caminho, input.catalog3d-image-input';
const pickerDialog = 'dialog.c2f-distributed-picker';
const shade = '.c2f-distributed-backdrop';
const redact = (value) => value.replace(/\b[a-f0-9]{64}\b/gi, '[contexto]');

function cookies(id) {
  const project = JSON.parse(fs.readFileSync('dev-environment/data/environment.json', 'utf8')).devProjects[id];
  assert.ok(project?.local === true && new URL(project.url).origin === targets[id][0], `Alvo local divergente: ${id}`);
  const out = `${shots}/${id}.cookies`;
  execFileSync('php', ['cli/c2f.php', 'auth:cookie', `--project=${id}`, '--user=admin', `--out=${out}`], { stdio: 'ignore' });
  try {
    return fs.readFileSync(out, 'utf8').split(/\r?\n/).flatMap((line) => {
      if (line.startsWith('#') && !line.startsWith('#HttpOnly_')) return [];
      const [domain, , path, secure, , name, value] = line.replace(/^#HttpOnly_/, '').split('\t');
      return name ? [{ domain, path, name, value, secure: secure === 'TRUE', httpOnly: line.startsWith('#HttpOnly_') }] : [];
    });
  } finally {
    fs.unlinkSync(out);
  }
}

async function limitToLab(context) {
  await context.route(/.*/, (route) => {
    const request = route.request();
    const url = new URL(request.url());
    if (/(^|\.)(conn2flow\.com|snapphoton\.com)$/.test(url.hostname)) return route.abort();
    if (!Object.values(targets).some(([site]) => site === url.origin) && !['GET', 'HEAD'].includes(request.method())) return route.abort();
    return route.continue();
  });
}

async function setWidget(page, enabled) {
  const status = await page.evaluate(async (active) => {
    const body = new URLSearchParams({ ajax: 'sim', ajaxOpcao: 'salvar', language_widget_active: String(active) });
    const response = await fetch(location.pathname, { method: 'POST', body });
    return response.ok ? (await response.json()).status : response.status;
  }, enabled);
  assert.equal(status, 'success');
  await page.reload();
  assert.equal(await page.locator('#language_widget_active').isChecked(), enabled);
}

async function openWidgetSettings(page) {
  await page.context().clearCookies();
  await page.context().addCookies(cookies(centralId));
  const url = targets[centralId][0] + '/admin-environment/';
  assert.equal((await page.goto(url)).status(), 200);
  assert.equal(page.url(), url);
}

async function check(browser, id, result) {
  const [origin, configuredPath] = targets[id];
  const path = products && id === 'conn2flow-site-distribuido-lab' ? '/products/' : configuredPath;
  const direct = id === centralId;
  const viewport = result.viewport = mobile ? { width: 390, height: 844 } : { width: 1366, height: 900 };
  const context = await browser.newContext({ viewport, ignoreHTTPSErrors: true });
  try {
    await limitToLab(context);
    await context.addCookies(cookies(id));
    const page = await context.newPage();
    const cdp = await context.newCDPSession(page);
    const errors = result.errors = [];
    const unauthorized = result.http401 = [];
    context.on('response', (response) => {
      if (response.status() === 401 && Object.values(targets).some(([site]) => site === new URL(response.url()).origin)) {
        unauthorized.push(redact(new URL(response.url()).pathname));
      }
    });
    const pickerRequests = result.pickerRequests = [];
    const failures = result.frameFailures = [];
    const navigations = result.frameNavigations = [];
    page.on('console', (message) => {
      if (/X-Frame-Options|Refused to display/i.test(message.text())) errors.push(redact(message.text()));
    });
    page.on('pageerror', (error) => errors.push(redact(error.message)));
    page.on('requestfailed', (request) => {
      if (request.isNavigationRequest()) failures.push({ url: redact(request.url()), error: request.failure().errorText });
    });
    page.on('response', (response) => {
      if (response.request().method() === 'POST' && new URL(response.url()).pathname.includes('admin-arquivos')) {
        pickerRequests.push({ status: response.status(), url: redact(response.url()) });
      }
      if (!response.request().isNavigationRequest()) return;
      const headers = response.headers();
      navigations.push({ url: redact(response.url()).replace(/([?&]ticket=)[^&]+/, '$1[omitido]'), status: response.status(),
        xfo: headers['x-frame-options'], csp: headers['content-security-policy'] });
    });
    assert.equal((await page.goto(origin + path)).status(), 200);
    await Promise.all([page.waitForEvent('load'), cdp.send('Page.reload', { ignoreCache: true })]);
    result.hardReload = true;
    const panel = page.locator('iframe[data-c2f-md-central]');
    const form = direct ? page : panel.contentFrame();
    if (direct && widgetOn) {
      await page.locator('#gestor-language-iframe').waitFor({ state: 'attached' });
      result.directLanguageWidget = true;
    }
    if (!direct) {
      await panel.waitFor();
      result.panel = await panel.evaluate((element) => ({ title: element.getAttribute('title'), label: element.getAttribute('aria-label') }));
      if (!baseline) {
        assert.equal(result.panel.title, null);
        assert.ok(result.panel.label);
      }
      const add = form.locator('a:is([href*="/add/"], [href*="/adicionar/"])').first();
      if (!(await form.locator(imageButton).first().isVisible())) {
        await add.waitFor({ timeout: 15000 });
        if (!baseline && !mobile) {
          const href = await add.getAttribute('href');
          assert.ok(href.startsWith(`${origin}/distribuido/`));
          for (const options of [{ button: 'middle' }, { modifiers: ['Control'] }]) {
            const [tab] = await Promise.all([context.waitForEvent('page'), add.click(options)]);
            await tab.waitForURL(href, { waitUntil: 'domcontentloaded' });
            assert.equal(tab.url(), href);
            await tab.locator('iframe[data-c2f-md-central]').contentFrame().locator(imageButton).first().waitFor();
            await tab.close();
          }
          result.newTabs = true;
          const remove = form.locator('button[data-lista-acao="excluir"], button.excluir[data-href]').first();
          if (await remove.count()) {
            const rows = await form.locator('button[data-lista-acao="excluir"], button.excluir[data-href]').count();
            await remove.click();
            await page.locator(shade).waitFor();
            const covered = await panel.evaluate((iframe) => {
              const box = iframe.getBoundingClientRect();
              return {
                sidebar: document.elementFromPoint(30, 300)?.matches('.c2f-distributed-backdrop'),
                panel: document.elementFromPoint(box.left + box.width / 2, box.top + box.height / 2) === iframe,
              };
            });
            assert.deepEqual(covered, { sidebar: true, panel: true });
            await page.keyboard.press('Escape');
            await page.locator(shade).waitFor({ state: 'detached' });
            assert.equal(await form.locator('button[data-lista-acao="excluir"], button.excluir[data-href]').count(), rows);
            result.deleteBackdrop = covered;
          }
        }
        await add.click();
        assert.equal(page.url(), origin + path);
      }
      if (!baseline) assert.equal(await form.locator('#gestor-language-iframe').count(), 0);
    }
    result.pickerConfig = direct ? null : await page.locator('script[data-distributed-picker]').getAttribute('data-distributed-picker');
    const input = form.locator(imagePath).first();
    const previous = baseline ? null : await input.inputValue();
    await form.locator(imageButton).first().click({ timeout: 15000 });
    const selector = direct ? '.ui.modal.iframePagina iframe' : `${pickerDialog} iframe`;
    const frame = page.locator(selector);
    await frame.waitFor({ timeout: 7000 });
    result.iframe = { src: await frame.getAttribute('src'), box: await frame.boundingBox() };
    const picker = frame.contentFrame();
    await picker.locator('.c2f-item').first().waitFor({ timeout: 5000 }).catch(() => {});
    result.pickerContents = await picker.locator('body').evaluate((body) => ({
      path: location.pathname, title: document.title, items: body.querySelectorAll('.c2f-item').length
    }), null, { timeout: 5000 }).catch(() => null);
    if (!direct) {
      result.backdrop = await page.locator(pickerDialog).evaluate((dialog) => ({
        native: getComputedStyle(dialog, '::backdrop').backgroundColor,
        parent: document.querySelectorAll('.c2f-distributed-backdrop').length,
        hit: dialog.contains(document.elementFromPoint(dialog.getBoundingClientRect().left + 20, dialog.getBoundingClientRect().top + 20)),
      }));
    }
    await page.screenshot({ path: `${shots}/${id}${products ? '-products' : ''}-${baseline ? 'before' : 'picker'}-${viewport.width}.png` });
    if (baseline) return;
    const pickerUrl = new URL(result.iframe.src, origin);
    assert.equal(pickerUrl.origin, origin);
    assert.equal(pickerUrl.pathname, '/admin-arquivos/');
    assert.equal(pickerUrl.searchParams.get('paginaIframe'), 'sim');
    assert.ok(result.iframe.box.height > 200);
    if (!direct) {
      assert.equal(result.backdrop.parent, 0);
      assert.equal(result.backdrop.hit, true);
      assert.match(result.backdrop.native, /0\.65/);
    }
    await picker.locator('.c2f-item').first().waitFor();
    const image = picker.locator('.c2f-file[data-mime^="image/"] .c2f-select').first();
    if (!(await image.count())) await picker.locator('.c2f-folder[data-caminho="project"] .c2f-folder-open').click();
    await image.click();
    await frame.waitFor({ state: 'hidden' });
    await expect(input).not.toHaveValue(previous);
    const value = await input.inputValue();
    assert.ok(value);
    const preview = form.locator('.widgetImage-image').first();
    await preview.evaluate((img) => img.decode());
    assert.equal(new URL(value, origin).origin, origin);
    if (!direct) assert.equal(await page.locator(shade).count(), 0);
    result.selected = true;
    if (!direct) {
      result.closedBy = [];
      for (const close of ['button', 'escape']) {
        await form.locator(imageButton).first().click();
        await frame.waitFor();
        if (close === 'button') {
          await page.locator(`${pickerDialog} > button`).click();
        } else {
          await picker.locator('.c2f-item').first().waitFor();
          const handle = await frame.elementHandle();
          await (await handle.contentFrame()).waitForLoadState('load');
          await picker.locator('dialog:modal, .c2fc-overlay:not(.c2fc-oculto):not([hidden], [hidden] *)').first().waitFor({ state: 'hidden' });
          await picker.locator('#c2f-search').focus();
          await page.keyboard.press('Escape');
        }
        await frame.waitFor({ state: 'detached' });
        assert.equal(await page.locator(shade).count(), 0);
        result.closedBy.push(close);
      }
    }
    assert.deepEqual(errors, []);
    assert.deepEqual(unauthorized, []);
    result.ok = true;
  } finally {
    await context.close();
  }
}

(async () => {
  assert.ok(!baseline || !(widgetOn || restoreWidget), '--baseline não altera a configuração do Lab');
  assert.ok(selected.every((id) => Object.hasOwn(targets, id)), 'Alvo fora do Lab');
  fs.mkdirSync(shots, { recursive: true });
  const browser = await chromium.launch();
  let admin;
  let originalWidget;
  try {
    if (widgetOn || restoreWidget) {
      const context = await browser.newContext({ ignoreHTTPSErrors: true });
      await limitToLab(context);
      admin = await context.newPage();
      await openWidgetSettings(admin);
      if (restoreWidget) {
        await setWidget(admin, false);
        results.languageWidget = { restored: true };
        return;
      }
      originalWidget = await admin.locator('#language_widget_active').isChecked();
      if (!originalWidget) await setWidget(admin, true);
      results.languageWidget = { enabledDuringRun: true, before: originalWidget };
    }
    for (const id of selected.length ? selected : Object.keys(targets)) {
      try {
        await check(browser, id, results[id] = {});
      } catch (error) {
        (results[id] ||= {}).failure = redact(error.message);
        process.exitCode = 1;
      }
    }
  } finally {
    try {
      if (originalWidget === false) {
        await openWidgetSettings(admin);
        await setWidget(admin, false);
        (results.languageWidget ||= {}).restored = true;
      }
    } finally {
      await browser.close();
      console.log(JSON.stringify(results, null, 2));
    }
  }
})().catch((error) => { console.error(error.message); process.exitCode = 1; });
