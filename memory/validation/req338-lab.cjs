// REQ-338 / BATCH-347 — links no domínio do pai, backdrop coordenado e iframe sem title (Chromium real).
// Rode na raiz do Core: node memory/validation/req338-lab.cjs. Gera jars com c2f auth:cookie (só cookie do cliente).
const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const { chromium } = require('playwright');

const id = process.env.REQ338_TARGET || 'conn2flow-site-distribuido-lab';
const origin = process.env.REQ338_ORIGIN || 'https://distribuido-conn2flow.local';
const central = 'https://conn2flow.local';
const modulo = process.env.REQ338_MODULE || 'products';
const shots = 'temp/req338';
const results = { request: 'REQ-338', batch: 'BATCH-347', date: new Date().toISOString(), target: id, modulo, checks: {} };

function jar(usuario) {
  const out = `temp/req338-${id}-${usuario}.txt`;
  execFileSync('php', ['cli/c2f.php', 'auth:cookie', `--project=${id}`, `--user=${usuario}`, `--out=${out}`], { stdio: 'ignore' });
  return fs.readFileSync(out, 'utf8').split(/\r?\n/).flatMap((line) => {
    const httpOnly = line.startsWith('#HttpOnly_');
    const [domain, , path, secure, , name, value] = line.replace(/^#HttpOnly_/, '').split('\t');
    if (!name || (line.startsWith('#') && !httpOnly)) return [];
    return [{ name, value, domain, path, httpOnly, secure: secure === 'TRUE' }];
  });
}

function panelFrame(page, path = '') {
  return page.frames().find((f) => f.url().startsWith(central) && f.url().includes('/_distributed/run/') && f.url().includes(`/${modulo}/${path}`));
}

async function waitPanel(page, path = '') {
  for (let i = 0; i < 60; i++) {
    const frame = panelFrame(page, path);
    if (frame) {
      try {
        await frame.waitForLoadState('domcontentloaded');
        const ok = await frame.evaluate(() => document.querySelectorAll('a[data-c2f-iframe-href]').length);
        if (ok) return frame;
      } catch (e) { /* navegação em curso */ }
    }
    await page.waitForTimeout(500);
  }
  throw new Error(`painel ${modulo}/${path} não carregou com links reescritos`);
}

async function links(frame) {
  return frame.evaluate(() => [...document.querySelectorAll('a[href]')].map((a) => ({
    text: a.textContent.trim().slice(0, 40), href: a.getAttribute('href'), iframe: a.dataset.c2fIframeHref || null
  })));
}

(async () => {
  fs.mkdirSync(shots, { recursive: true });
  const browser = await chromium.launch();
  const context = await browser.newContext({ ignoreHTTPSErrors: true, viewport: { width: 1366, height: 900 } });
  const statuses = [];
  context.on('response', (r) => { if (r.status() === 401) statuses.push(r.url()); });
  const errors = [];
  try {
    await context.addCookies(jar('admin'));
    const page = await context.newPage();
    page.on('pageerror', (e) => errors.push(e.message));
    const response = await page.goto(`${origin}/${modulo}/`, { waitUntil: 'domcontentloaded' });
    assert.equal(response.status(), 200);

    // CA-3: aria-label na moldura, sem title.
    const iframeAttrs = await page.locator('iframe[data-c2f-md-central]').evaluate((f) => ({
      ariaLabel: f.getAttribute('aria-label'), title: f.getAttribute('title')
    }));
    results.checks.ca3 = iframeAttrs;
    assert.ok(iframeAttrs.ariaLabel, 'iframe sem aria-label');
    assert.equal(iframeAttrs.title, null, 'iframe ainda tem title');

    // CA-1: links do módulo exibem o endereço do cliente; ações e CSRF ficam intactos.
    let frame = await waitPanel(page);
    const all = await links(frame);
    const rewritten = all.filter((l) => l.iframe);
    const kept = all.filter((l) => !l.iframe && /opcao=(excluir|status)|_csrf_token/.test(l.href || ''));
    results.checks.ca1Links = { rewritten: rewritten.slice(0, 12), actionLinksKept: kept.slice(0, 6), total: all.length };
    for (const l of rewritten) assert.ok(l.href.startsWith(`${origin}/distribuido/${modulo}/`), `href fora do pai: ${l.href}`);
    for (const l of kept) assert.ok(!l.href.startsWith(origin), `ação reescrita: ${l.href}`);
    const target = rewritten.find((l) => /\?(.*&)?id=/.test(l.href)) || rewritten.find((l) => !/\/$/.test(new URL(l.href).pathname.replace(`/distribuido/${modulo}/`, '')) || new URL(l.href).pathname !== `/distribuido/${modulo}/`);
    assert.ok(target, 'nenhum link de sub-rota reescrito');
    results.checks.ca1Target = target;

    // Hover: o link apontado tem o endereço do pai no momento do mouse.
    const anchor = frame.locator(`a[data-c2f-iframe-href="${target.iframe}"]`).first();
    await anchor.scrollIntoViewIfNeeded();
    await anchor.hover();
    results.checks.ca1Hover = await anchor.getAttribute('href');
    assert.equal(results.checks.ca1Hover, target.href);
    await page.screenshot({ path: `${shots}/1-hover.png` });

    // Ctrl+Click e botão do meio: nova aba no domínio do cliente, autenticada, na tela certa.
    for (const [name, opts] of [['ctrl', { modifiers: ['Control'] }], ['middle', { button: 'middle' }]]) {
      const [popup] = await Promise.all([context.waitForEvent('page'), anchor.click(opts)]);
      const popupResponse = await popup.waitForNavigation({ waitUntil: 'domcontentloaded' }).catch(() => null);
      await popup.waitForLoadState('domcontentloaded');
      const sub = new URL(target.iframe).pathname.split(`/${modulo}/`)[1] || '';
      const inner = await waitPanel(popup, sub.split('?')[0]);
      results.checks[`ca1NewTab_${name}`] = {
        url: popup.url(), status: popupResponse ? popupResponse.status() : 'same-document', iframe: inner.url().replace(/run\/[a-f0-9]{64}/, 'run/<ctx>')
      };
      assert.equal(popup.url(), target.href);
      assert.ok(new URL(inner.url()).search.includes(new URL(target.iframe).search.replace(/^\?/, '')), 'query não preservada no iframe');
      await popup.screenshot({ path: `${shots}/2-nova-aba-${name}.png` });
      await popup.close();
    }
    assert.deepEqual(page.url(), `${origin}/${modulo}/`);

    // Clique esquerdo simples: navega dentro do iframe, a moldura do pai não recarrega.
    const marker = await page.evaluate(() => (window.__req338 = Math.random()));
    await anchor.click();
    const sub = new URL(target.iframe).pathname.split(`/${modulo}/`)[1] || '';
    frame = await waitPanel(page, sub.split('?')[0]);
    results.checks.ca1LeftClick = {
      parentUrl: page.url(), parentKept: await page.evaluate((m) => window.__req338 === m, marker),
      iframe: frame.url().replace(/run\/[a-f0-9]{64}/, 'run/<ctx>')
    };
    assert.equal(results.checks.ca1LeftClick.parentKept, true, 'a moldura do pai recarregou');
    assert.equal(page.url(), `${origin}/${modulo}/`);
    await page.goBack({ waitUntil: 'domcontentloaded' }).catch(() => {});
    frame = await waitPanel(page);

    // CA-2: <dialog> modal dentro do iframe escurece o pai; fechar ou recarregar remove o overlay.
    const shade = page.locator('.c2f-distributed-backdrop');
    const opened = await frame.evaluate(() => {
      // Só abre o modal de confirmação; o roteiro cancela com Escape e nada é excluído.
      const botao = document.querySelector('button[data-lista-acao="excluir"], button.excluir[data-href]');
      if (botao) { botao.click(); return 'excluir'; }
      const d = document.createElement('dialog');
      d.id = 'req338-dialog';
      d.textContent = 'REQ-338';
      document.body.appendChild(d);
      d.showModal();
      return 'sintetico';
    });
    await shade.waitFor({ state: 'attached', timeout: 10000 });
    const box = await page.locator('iframe[data-c2f-md-central]').boundingBox();
    results.checks.ca2 = {
      dialog: opened,
      shade: await shade.evaluate((el) => ({ background: getComputedStyle(el).backgroundColor, clip: el.style.clipPath.slice(0, 60), z: getComputedStyle(el).zIndex })),
      innerBackdrop: await frame.evaluate(() => {
        const d = [...document.querySelectorAll('dialog[open]')].find((x) => x.matches(':modal'));
        if (d) return getComputedStyle(d, '::backdrop').backgroundColor;
        const o = document.querySelector('.c2fc-overlay:not(.c2fc-oculto)');
        return o ? getComputedStyle(o).backgroundColor : null;
      }),
      sidebarBlocked: await page.evaluate(() => document.elementFromPoint(40, 300)?.className === 'c2f-distributed-backdrop'),
      iframeReachable: await page.evaluate(([x, y]) => document.elementFromPoint(x, y)?.matches('iframe[data-c2f-md-central]'),
        [box.x + box.width / 2, box.y + box.height / 2])
    };
    assert.equal(results.checks.ca2.sidebarBlocked, true, 'sidebar não ficou coberta');
    assert.equal(results.checks.ca2.iframeReachable, true, 'iframe ficou coberto');
    await page.screenshot({ path: `${shots}/3-backdrop.png` });
    await page.keyboard.press('Escape');
    await shade.waitFor({ state: 'detached', timeout: 5000 }).catch(async () => {
      results.checks.ca2.escapeFallback = true;
      await frame.evaluate(() => [...document.querySelectorAll('dialog[open]')].forEach((d) => d.close()));
      await shade.waitFor({ state: 'detached', timeout: 5000 });
    });
    results.checks.ca2.closedRemoves = true;
    results.checks.ca2.rowsAfterCancel = await frame.evaluate(() => document.querySelectorAll('button[data-lista-acao="excluir"]').length);

    await frame.evaluate(() => {
      const d = document.createElement('dialog');
      document.body.appendChild(d);
      d.showModal();
    });
    await shade.waitFor({ state: 'attached', timeout: 5000 });
    await frame.evaluate(() => location.reload());
    await shade.waitFor({ state: 'detached', timeout: 10000 });
    results.checks.ca2.reloadRemoves = true;

    results.http401 = statuses;
    results.pageErrors = errors;
    assert.deepEqual(statuses, [], 'houve HTTP 401');
    results.ok = true;
  } finally {
    await browser.close();
    fs.writeFileSync('memory/validation/req338-lab.json', JSON.stringify(results, null, 2) + '\n');
    console.log(JSON.stringify(results, null, 2));
  }
})().catch((e) => { console.error(e.stack || e.message); process.exitCode = 1; });
