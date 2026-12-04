// Rode na raiz com jars Netscape em temp/req335-<alvo>.txt.
// REQ335_ADMIN_FIXTURE aponta para req187-fixture.php do Site quando o iframe pedir login.
// REQ335_EXISTING_PRODUCT permite conferir o produto já criado em uma rodada anterior.
const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const { chromium } = require('playwright');

const targets = {
  'conn2flow-site-local': 'https://conn2flow.local',
  'conn2flow-site-distribuido-lab': 'https://distribuido-conn2flow.local',
  'snapphoton-local': 'https://snapphoton.local',
};
const central = targets['conn2flow-site-local'];
const labSsh = ['-o', 'BatchMode=yes', 'otavio@lab.conn2flow.local'];
const widget = '._gestor-widgetImage-cont';
const imageButton = '._gestor-widgetImage-btn-add';
const results = {};
let adminFixture;

function adminPassword() {
  if (!adminFixture) {
    const path = process.env.REQ335_ADMIN_FIXTURE;
    assert.ok(path, 'Informe a fixture de usuário descartável do Lab em REQ335_ADMIN_FIXTURE');
    adminFixture = fs.readFileSync(path, 'utf8')
      .replaceAll('req187', 'req335').replaceAll('REQ187', 'REQ335')
      .replaceAll('/root/conn2flow-req092-lab.json', '/root/conn2flow-req335-lab.json')
      .replace('(string)file_get_contents($arquivoEstado)', "is_file($arquivoEstado) ? file_get_contents($arquivoEstado) : '{}'");
    execFileSync('ssh', [...labSsh, 'sudo -n php -- conn2flow.local criar'], { input: adminFixture });
  }
  const state = JSON.parse(execFileSync('ssh', [...labSsh, 'sudo -n cat /root/conn2flow-req335-lab.json'], { encoding: 'utf8' }));
  return state.req335_admin_senha;
}

function cookies(id) {
  return fs.readFileSync('temp/req335-' + id + '.txt', 'utf8').split(/\r?\n/).flatMap((line) => {
    const httpOnly = line.startsWith('#HttpOnly_');
    const [domain, , path, secure, , name, value] = line.replace(/^#HttpOnly_/, '').split('\t');
    if (!name || (line.startsWith('#') && !httpOnly)) return [];
    return [{ name, value, domain, path, httpOnly, secure: secure === 'TRUE' }];
  });
}

async function waitForImage(image, origin) {
  await image.waitFor();
  await image.evaluate((img) => img.decode());
  assert.equal(await image.evaluate((img) => new URL(img.src).origin), origin);
}

async function enterPanel(form) {
  const login = form.locator('input[name="usuario"]');
  await login.or(form.locator(imageButton)).first().waitFor({ state: 'attached' });
  if (await login.isVisible()) {
    const password = adminPassword();
    await login.fill('req335-admin');
    await form.locator('input[name="senha"]').fill(password);
    await form.locator('.login-submit-button').first().click();
  }
}

async function check(browser, id) {
  const origin = targets[id];
  const direct = origin === central;
  const context = await browser.newContext({ ignoreHTTPSErrors: true, viewport: { width: 1280, height: 900 } });
  try {
    await context.addCookies(cookies('conn2flow-site-local'));
    if (!direct) await context.addCookies(cookies(id));
    const page = await context.newPage();
    const result = results[id] = { errors: [] };
    page.on('pageerror', (error) => result.errors.push(error.message));
    const response = await page.goto(origin + '/products/add/', { waitUntil: 'domcontentloaded' });
    assert.equal(response.status(), 200);
    const form = direct ? page : page.frameLocator('iframe[data-c2f-md-central]');
    if (!direct) await enterPanel(form);
    await form.locator(imageButton).click();
    const pickerSelector = direct ? '.ui.modal.iframePagina iframe' : 'dialog.c2f-distributed-picker iframe';
    const picker = page.frameLocator(pickerSelector);
    await picker.locator('.c2f-item').first().waitFor();
    const pickerUrl = new URL(await picker.locator('html').evaluate(() => location.href));
    assert.equal(pickerUrl.origin, origin);
    assert.equal(pickerUrl.pathname, '/admin-arquivos/');
    result.picker = pickerUrl.origin + pickerUrl.pathname;
    if (!(await picker.locator('.c2f-file[data-mime^="image/"]').count())) {
      await picker.locator('.c2f-folder[data-caminho="project"] .c2f-folder-open').click();
    }
    await picker.locator('.c2f-file[data-mime^="image/"] .c2f-select').first().click();
    const image = form.locator(widget + ' .widgetImage-image');
    await waitForImage(image, origin);
    result.preview = true;
    const path = form.locator('input._gestor-widgetImage-file-caminho');
    const fileUrl = await path.inputValue();
    assert.ok(fileUrl);
    assert.equal(new URL(fileUrl, origin + '/').origin, origin);
    result.path = fileUrl;
    if (direct) return;

    const existing = JSON.parse(process.env.REQ335_EXISTING_PRODUCT || '{}')[id];
    let url;
    let savedImage;
    if (existing) {
      savedImage = existing.image;
      assert.equal(savedImage, fileUrl);
      url = new URL(existing.publicPath, origin).href;
    } else {
      const name = 'REQ335 Picker ' + Date.now();
      result.product = name;
      await form.locator('[name="name"]').fill(name);
      await form.locator('[name="price"]').fill('25');
      await form.locator('#_gestor-interface-insert-button').click();
      const publicLink = form.locator('a[target="_blank"].c2fc-botao[href*="/store/"]').first();
      await publicLink.waitFor({ state: 'attached', timeout: 20000 });
      url = new URL(await publicLink.getAttribute('href'), origin).href;
      savedImage = await path.inputValue();
      assert.equal(savedImage, fileUrl);
    }
    assert.equal(new URL(url).origin, origin);
    const publicContext = await browser.newContext({ ignoreHTTPSErrors: true });
    try {
      const publicPage = await publicContext.newPage();
      assert.equal((await publicPage.goto(url, { waitUntil: 'domcontentloaded' })).status(), 200);
      const productImage = publicPage.locator('img[src=' + JSON.stringify(savedImage) + ']').first();
      await waitForImage(productImage, origin);
      result.saved = true;
      result.publicUrl = url;
    } finally {
      await publicContext.close();
    }
    assert.deepEqual(result.errors, []);
  } finally {
    await context.close();
  }
}

(async () => {
  const browser = await chromium.launch({ headless: true });
  try {
    for (const id of process.argv.slice(2).length ? process.argv.slice(2) : Object.keys(targets)) {
      try {
        await check(browser, id);
      } catch (error) {
        (results[id] ||= {}).failure = error.message.replace(/\/_distributed\/run\/[a-f0-9]+/g, '/_distributed/run/[contexto]');
        process.exitCode = 1;
      }
    }
  } finally {
    await browser.close();
    if (adminFixture) execFileSync('ssh', [...labSsh, 'sudo -n php -- conn2flow.local limpar'], { input: adminFixture });
    console.log(JSON.stringify(results, null, 2));
  }
})();
