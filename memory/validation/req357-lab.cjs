// REQ-357 / BATCH-367: modais compartilhados em <dialog> UI 3.0 nos dois Labs (somente leitura).
// Rode na raiz da worktree do Core: node memory/validation/req357-lab.cjs
// Saída: memory/raw/active/req357/chromium/ (capturas + resultado.json).
const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require('playwright');

const targets = {
  'conn2flow-site-req242-lab': {
    origin: 'https://conn2flow.local',
    routes: ['/checkouts/adicionar/', '/subscriptions-config/', '/admin-paginas/', '/galleries/adicionar/'],
    editarPagina: true,
  },
  'conn2flow-site-req242-distribuido-lab': {
    origin: 'https://distribuido-conn2flow.local',
    routes: ['/checkouts/adicionar/', '/subscriptions-config/', '/admin-paginas/'],
    editarPagina: true,
  },
};
const viewports = { desktop: { width: 1280, height: 900 }, mobile: { width: 390, height: 844 } };
const out = 'memory/raw/active/req357/chromium';
fs.mkdirSync(out, { recursive: true });
const redact = (v) => String(v).replace(/\b[a-f0-9]{32,}\b/gi, '[token]');

function cookies(id) {
  const project = JSON.parse(fs.readFileSync('dev-environment/data/environment.json', 'utf8')).devProjects[id];
  assert.ok(project?.local === true && new URL(project.url).origin === targets[id].origin, `Alvo local divergente: ${id}`);
  const jar = path.join(out, `${id}.cookies`);
  execFileSync('php', ['cli/c2f.php', 'auth:cookie', `--project=${id}`, `--out=${jar}`], { stdio: 'ignore' });
  try {
    return fs.readFileSync(jar, 'utf8').split(/\r?\n/).flatMap((line) => {
      if (line.startsWith('#') && !line.startsWith('#HttpOnly_')) return [];
      const [domain, , p, secure, , name, value] = line.replace(/^#HttpOnly_/, '').split('\t');
      return name ? [{ domain, path: p, name, value, secure: secure === 'TRUE', httpOnly: line.startsWith('#HttpOnly_') }] : [];
    });
  } finally {
    fs.unlinkSync(jar);
  }
}

async function onlyLab(context) {
  const origins = Object.values(targets).map((t) => t.origin);
  await context.route(/.*/, (route) => {
    const req = route.request();
    const url = new URL(req.url());
    if (/(^|\.)(conn2flow\.com|snapphoton\.com)$/.test(url.hostname)) return route.abort();
    if (!origins.includes(url.origin) && !['GET', 'HEAD'].includes(req.method())) return route.abort();
    return route.continue();
  });
}

async function measure(page) {
  return page.evaluate(() => ({
    title: document.title,
    overflowX: document.documentElement.scrollWidth - window.innerWidth,
    rawMarkers: /\[\[|\]\]@|@\[\[/.test(document.body ? document.body.innerText : ''),
    uiModal: document.querySelectorAll('.ui.modal').length,
    uiModalClasses: [...document.querySelectorAll('.ui.modal')].map((m) => m.className).slice(0, 8),
    dialogos: [...document.querySelectorAll('dialog[data-c2f-dialogo]')].map((d) => d.className),
  }));
}

// Caminho legado usado pelos módulos do Site: $('.ui.modal.iframePagina').modal('show') deve abrir o <dialog>.
async function iframePagina(page) {
  return page.evaluate(async () => {
    const d = document.querySelector('dialog.iframePagina');
    if (!d) return { presente: false };
    if (!window.jQuery) return { presente: true, jquery: false };
    window.jQuery('.ui.modal.iframePagina').modal('show');
    await new Promise((r) => setTimeout(r, 400));
    const aberto = d.open && d.matches(':modal');
    const fundosVisiveis = [...document.querySelectorAll('.c2fc-overlay, .ui.dimmer.modals.active, .ui.dimmer.active')]
      .filter((el) => { const r = el.getBoundingClientRect(); const s = getComputedStyle(el); return r.width > 0 && r.height > 0 && s.display !== 'none' && s.visibility !== 'hidden'; }).length;
    return { presente: true, jquery: true, aberto, fundosVisiveis };
  });
}

(async () => {
  const browser = await chromium.launch();
  const result = { geradoEm: new Date().toISOString(), paginas: [] };
  try {
    for (const [id, target] of Object.entries(targets)) {
      const jar = cookies(id);
      for (const [vpName, viewport] of Object.entries(viewports)) {
        const context = await browser.newContext({ viewport, ignoreHTTPSErrors: true });
        await onlyLab(context);
        await context.addCookies(jar);
        const page = await context.newPage();
        page.on('dialog', (d) => d.dismiss());
        const rotas = [...target.routes];
        if (target.editarPagina) {
          try {
            await page.goto(target.origin + '/admin-paginas/', { waitUntil: 'networkidle', timeout: 45000 });
            const href = await page.evaluate(() => { const a = document.querySelector('a[href*="/admin-paginas/editar/"]'); return a ? new URL(a.href).pathname + new URL(a.href).search : null; });
            if (href) rotas.push(href);
          } catch (e) { /* registrado abaixo pela rota de listagem */ }
        }
        for (const route of rotas) {
          const errors = [];
          const onConsole = (m) => { if (m.type() === 'error') errors.push(redact(m.text()).slice(0, 300)); };
          const onError = (e) => errors.push('pageerror: ' + redact(e.message).slice(0, 300));
          page.on('console', onConsole);
          page.on('pageerror', onError);
          const row = { projeto: id, viewport: vpName, rota: route };
          try {
            const resp = await page.goto(target.origin + route, { waitUntil: 'networkidle', timeout: 45000 });
            row.status = resp ? resp.status() : null;
            row.urlFinal = new URL(page.url()).pathname + new URL(page.url()).search;
            // Distribuído: a rota abre no invólucro /distribuido/…, e a tela real roda no iframe do canal.
            let alvo = page;
            if (row.urlFinal.startsWith('/distribuido/')) {
              const base = route.split('?')[0];
              for (let i = 0; i < 40 && alvo === page; i++) {
                const f = page.frames().find((fr) => fr !== page.mainFrame() && /\/_distributed\/run\/[^/]+\//.test(fr.url()) && new URL(fr.url()).pathname.replace(/^\/_distributed\/run\/[^/]+/, '').startsWith(base));
                if (f) { await f.waitForLoadState('networkidle').catch(() => {}); alvo = f; } else await page.waitForTimeout(500);
              }
              row.mediuNoIframe = alvo !== page;
            }
            Object.assign(row, await measure(alvo));
            row.iframePagina = await iframePagina(alvo);
            if (row.iframePagina.aberto) {
              await page.screenshot({ path: path.join(out, `${id.replace('conn2flow-site-req242-', '')}-${vpName}-${route.replace(/[/?=&]/g, '_').replace(/^_+|_+$/g, '')}-dialog.png`) });
              await page.keyboard.press('Escape');
              await page.waitForTimeout(400);
              row.iframePagina.fechouComEsc = await alvo.evaluate(() => !document.querySelector('dialog.iframePagina').open);
            }
            const shot = `${id.replace('conn2flow-site-req242-', '')}-${vpName}-${route.replace(/[/?=&]/g, '_').replace(/^_+|_+$/g, '') || 'raiz'}.png`;
            await page.screenshot({ path: path.join(out, shot), fullPage: false });
            row.captura = shot;
          } catch (e) {
            row.falha = redact(e.message).slice(0, 300);
          }
          row.errosConsole = errors;
          page.off('console', onConsole);
          page.off('pageerror', onError);
          result.paginas.push(row);
        }
        await context.close();
      }
    }
  } finally {
    await browser.close();
    fs.writeFileSync(path.join(out, 'resultado.json'), JSON.stringify(result, null, 2));
  }
  const ruins = result.paginas.filter((p) => p.falha || (p.status && p.status !== 200) || p.overflowX > 0 || (p.errosConsole || []).length
    || (p.rawMarkers && !/galleries/.test(p.rota)) || p.uiModal > 0 || (p.iframePagina && p.iframePagina.presente && p.iframePagina.jquery && !(p.iframePagina.aberto && p.iframePagina.fechouComEsc && p.iframePagina.fundosVisiveis === 0)));
  console.log(`páginas: ${result.paginas.length}; com ressalva: ${ruins.length}`);
  for (const p of result.paginas) console.log(JSON.stringify({ projeto: p.projeto.replace('conn2flow-site-req242-', ''), vp: p.viewport, rota: p.rota, status: p.status, overflowX: p.overflowX, uiModal: p.uiModal, uiModalClasses: p.uiModal ? p.uiModalClasses : undefined, dialogos: (p.dialogos || []).length, noIframe: p.mediuNoIframe, iframe: p.iframePagina, erros: (p.errosConsole || []).length ? p.errosConsole : undefined, falha: p.falha }));
})();
