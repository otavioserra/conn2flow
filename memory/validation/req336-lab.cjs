// REQ-336 / BATCH-345 — conexão distribuída persistente por instalação (Chromium real).
// Rode na raiz do Core com os jars em temp/req336-<alvo>-<usuario>.txt (c2f auth:cookie).
// REQ336_ADMIN_FIXTURE aponta para req187-fixture.php do Site (login descartável no Central do Lab).
// Roteiro: admin conecta ➔ logout ➔ operador ➔ logout ➔ admin em sessão nova, sem cookie do Central.
const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const { chromium } = require('playwright');

const targets = {
  'conn2flow-site-distribuido-lab': 'https://distribuido-conn2flow.local',
  'snapphoton-local': 'https://snapphoton.local',
};
const central = 'https://conn2flow.local';
const labSsh = ['-o', 'BatchMode=yes', 'otavio@lab.conn2flow.local'];
const modulo = process.env.REQ336_MODULE || 'products';
const results = { request: 'REQ-336', batch: 'BATCH-345', date: new Date().toISOString(), targets: {} };
let adminSenha;

function adminPassword() {
  if (!adminSenha) {
    const path = process.env.REQ336_ADMIN_FIXTURE;
    assert.ok(path, 'Informe REQ336_ADMIN_FIXTURE');
    const fixture = fs.readFileSync(path, 'utf8')
      .replaceAll('req187', 'req336').replaceAll('REQ187', 'REQ336')
      .replaceAll('/root/conn2flow-req092-lab.json', '/root/conn2flow-req336-lab.json')
      .replace('(string)file_get_contents($arquivoEstado)', "is_file($arquivoEstado) ? file_get_contents($arquivoEstado) : '{}'");
    execFileSync('ssh', [...labSsh, 'sudo -n php -- conn2flow.local criar'], { input: fixture });
    adminSenha = JSON.parse(execFileSync('ssh', [...labSsh, 'sudo -n cat /root/conn2flow-req336-lab.json'], { encoding: 'utf8' })).req336_admin_senha;
  }
  return adminSenha;
}

function jar(id, usuario) {
  // Cada auth:cookie abre sessão nova e encerra a anterior do mesmo usuário (equivale a logout + login).
  execFileSync('php', ['cli/c2f.php', 'auth:cookie', `--project=${id}`, `--user=${usuario}`, `--out=temp/req336-${id}-${usuario}.txt`], { stdio: 'ignore' });
  return fs.readFileSync(`temp/req336-${id}-${usuario}.txt`, 'utf8').split(/\r?\n/).flatMap((line) => {
    const httpOnly = line.startsWith('#HttpOnly_');
    const [domain, , path, secure, , name, value] = line.replace(/^#HttpOnly_/, '').split('\t');
    if (!name || (line.startsWith('#') && !httpOnly)) return [];
    return [{ name, value, domain, path, httpOnly, secure: secure === 'TRUE' }];
  });
}

/** Abre o módulo distribuído e diz se o iframe pediu login do Central ou abriu o painel. */
async function abrir(page, origin, permitirLogin) {
  const response = await page.goto(`${origin}/${modulo}/`, { waitUntil: 'domcontentloaded' });
  assert.equal(response.status(), 200);
  const frame = page.frameLocator('iframe[data-c2f-md-central]');
  const login = frame.locator('input[name="usuario"]');
  const painel = frame.locator('#_gestor-interface-insert-button, .c2fc-botao, table, [data-c2f-md-module], main');
  await login.or(painel).first().waitFor({ state: 'attached', timeout: 30000 });
  let pediuLogin = await login.isVisible().catch(() => false);
  if (pediuLogin && permitirLogin) {
    await login.fill('req336-admin');
    await frame.locator('input[name="senha"]').fill(adminPassword());
    await frame.locator('.login-submit-button').first().click();
    await painel.first().waitFor({ state: 'attached', timeout: 30000 });
  }
  await page.waitForTimeout(1500);
  const urls = page.frames().map((f) => f.url()).filter((u) => u.startsWith(central));
  return { pediuLogin, aindaLogin: await login.isVisible().catch(() => false), framesCentral: urls.map((u) => new URL(u).pathname) };
}

async function sair(page, origin) {
  const href = await page.locator('a[href*="signout"], a[href*="logout"], a[href*="sair"]').first().getAttribute('href').catch(() => null);
  const destino = href ? new URL(href, origin + '/').href : `${origin}/signout/`;
  await page.goto(destino, { waitUntil: 'domcontentloaded' }).catch(() => {});
  const depois = await page.goto(`${origin}/dashboard/`, { waitUntil: 'domcontentloaded' });
  return { logout: destino.replace(origin, ''), dashboardDepois: new URL(page.url()).pathname, status: depois.status() };
}

async function etapa(browser, id, usuario, permitirLogin) {
  const context = await browser.newContext({ ignoreHTTPSErrors: true, viewport: { width: 1280, height: 900 } });
  const erros = [];
  try {
    await context.addCookies(jar(id, usuario)); // só a sessão do cliente: nenhum cookie do Central
    const page = await context.newPage();
    page.on('pageerror', (e) => erros.push(e.message));
    const aberto = await abrir(page, targets[id], permitirLogin);
    const saida = await sair(page, targets[id]);
    return { usuario, ...aberto, ...saida, erros };
  } finally {
    await context.close();
  }
}

(async () => {
  const browser = await chromium.launch();
  try {
    for (const id of (process.env.REQ336_TARGETS || Object.keys(targets).join(',')).split(',')) {
      const r = results.targets[id] = [];
      r.push(await etapa(browser, id, 'admin', true));          // 1. admin conecta (login no Central se preciso)
      assert.equal(r[0].aindaLogin, false, `${id}: admin não conectou`);
      r.push(await etapa(browser, id, 'operador', false));      // 2. operador, depois do logout do admin
      r.push(await etapa(browser, id, 'admin', false));         // 3. admin de volta, sessão nova
      const final = r[r.length - 1];
      assert.equal(final.pediuLogin, false, `${id}: admin teve de logar de novo no Central`);
      assert.equal(final.aindaLogin, false, `${id}: módulo distribuído desconectado`);
    }
    results.ok = true;
  } finally {
    await browser.close();
    fs.writeFileSync('memory/validation/req336-lab.json', JSON.stringify(results, null, 2) + '\n');
    console.log(JSON.stringify(results, null, 2));
  }
})().catch((e) => { console.error(e.message); process.exitCode = 1; });
