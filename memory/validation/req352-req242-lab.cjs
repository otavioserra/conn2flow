// REQ-352/353 (Core) e REQ-242/243 (Site): validação visual somente leitura nos dois Labs.
// Rode na raiz da worktree do Core: node memory/validation/req352-req242-lab.cjs
// Saída: memory/raw/active/req352/chromium/ (capturas + resultado.json).
const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require('playwright');

const targets = {
  'conn2flow-site-req242-lab': {
    origin: 'https://conn2flow.local',
    routes: [
      '/dashboard/', '/admin-environment/', '/admin-comunicacao/', '/admin-plugins/', '/perfil-usuario/',
      '/usuarios/', '/usuarios-perfis/', '/forms-submissions/',
      '/host-manager/', '/host-manager/planos/', '/host-manager/distribuido/',
      '/checkouts/', '/checkouts/adicionar/', '/subscriptions-plans/', '/subscriptions-config/',
      '/scheduling/', '/products/',
    ],
  },
  'conn2flow-site-req242-distribuido-lab': {
    origin: 'https://distribuido-conn2flow.local',
    routes: ['/dashboard/', '/admin-environment/', '/perfil-usuario/', '/usuarios/', '/products/'],
  },
};
const viewports = { desktop: { width: 1280, height: 900 }, mobile: { width: 390, height: 844 } };
const out = 'memory/raw/active/req352/chromium';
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
  return page.evaluate(() => {
    const visible = (el) => { const r = el.getBoundingClientRect(); const s = getComputedStyle(el); return r.width > 0 && r.height > 0 && s.display !== 'none' && s.visibility !== 'hidden'; };
    const text = document.body ? document.body.innerText : '';
    const abas = [...document.querySelectorAll('[data-c2f-abas]')];
    return {
      title: document.title,
      overflowX: document.documentElement.scrollWidth - window.innerWidth,
      rawMarkers: /\[\[|\]\]@|@\[\[/.test(text),
      c2fSelectShells: document.querySelectorAll('.c2fc-select').length,
      dataC2fSelect: document.querySelectorAll('select[data-c2f-select]').length,
      abasBars: abas.length,
      abasCompactVisible: abas.filter((bar) => [...(bar.parentElement || bar).querySelectorAll('select, .c2fc-select')].some(visible)).length,
      subnav: document.querySelectorAll('[data-c2f-subnav]').length,
      trilha: document.querySelectorAll('.c2fc-trilha').length,
      tituloPagina: (() => { const h = document.querySelector('[data-admin-main] .c2fc-titulo-pagina'); return h ? getComputedStyle(h).fontSize : null; })(),
      fomanticModals: document.querySelectorAll('.ui.modal').length,
    };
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
        for (const route of target.routes) {
          const errors = [];
          const onConsole = (m) => { if (m.type() === 'error') errors.push(redact(m.text()).slice(0, 300)); };
          const onError = (e) => errors.push('pageerror: ' + redact(e.message).slice(0, 300));
          page.on('console', onConsole);
          page.on('pageerror', onError);
          const row = { projeto: id, viewport: vpName, rota: route };
          try {
            const resp = await page.goto(target.origin + route, { waitUntil: 'networkidle', timeout: 45000 });
            row.status = resp ? resp.status() : null;
            row.urlFinal = new URL(page.url()).pathname;
            Object.assign(row, await measure(page));
            const shot = `${id.replace('conn2flow-site-req242-', '')}-${vpName}-${route.replace(/\//g, '_').replace(/^_|_$/g, '') || 'raiz'}.png`;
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
        // Ctrl+K na primeira rota (paleta de comandos da casca)
        try {
          await page.goto(target.origin + target.routes[0], { waitUntil: 'networkidle' });
          await page.keyboard.press('Control+k');
          await page.waitForTimeout(600);
          result.paginas.push({ projeto: id, viewport: vpName, rota: 'Ctrl+K', paletaAberta: await page.evaluate(() => [...document.querySelectorAll('dialog[open], [role="dialog"]')].some((d) => d.getBoundingClientRect().height > 0)) });
          await page.screenshot({ path: path.join(out, `${id.replace('conn2flow-site-req242-', '')}-${vpName}-ctrl-k.png`) });
        } catch (e) {
          result.paginas.push({ projeto: id, viewport: vpName, rota: 'Ctrl+K', falha: redact(e.message).slice(0, 300) });
        }
        await context.close();
      }
    }
  } finally {
    await browser.close();
    fs.writeFileSync(path.join(out, 'resultado.json'), JSON.stringify(result, null, 2));
  }
  const ruins = result.paginas.filter((p) => p.falha || (p.status && p.status !== 200) || p.overflowX > 0 || (p.errosConsole || []).length || p.rawMarkers || (p.urlFinal && p.rota !== 'Ctrl+K' && p.urlFinal !== p.rota));
  console.log(`páginas: ${result.paginas.length}; com ressalva: ${ruins.length}`);
  for (const p of ruins) console.log(JSON.stringify({ projeto: p.projeto, vp: p.viewport, rota: p.rota, status: p.status, final: p.urlFinal, overflowX: p.overflowX, erros: p.errosConsole, falha: p.falha }));
})();
