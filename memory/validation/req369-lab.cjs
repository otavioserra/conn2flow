// REQ-369 / BATCH-379: validação Chromium (Playwright headless) nos 2 Labs locais.
// Rode na raiz do Core: node memory/validation/req369-lab.cjs [ca1|ca2|ca3|ca4 ...]  (sem argumento = todos)
// Saída: memory/raw/active/req369/chromium/ (PNGs + resultado.json, mesclado por CA). Sem tokens/cookies nas evidências.
// CA-2 grava SITE_LOGO_ICON/SITE_FAVICON no Lab conn2flow-site-local pela UI e RESTAURA os valores originais no fim.
const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require('playwright');

const targets = {
  'conn2flow-site-local': { origin: 'https://conn2flow.local' },
  'conn2flow-site-distribuido-lab': { origin: 'https://distribuido-conn2flow.local' },
};
const UA_IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1';
const viewports = {
  m375: { viewport: { width: 375, height: 812 }, isMobile: true, hasTouch: true, deviceScaleFactor: 3, userAgent: UA_IPHONE },
  m393: { viewport: { width: 393, height: 852 }, isMobile: true, hasTouch: true, deviceScaleFactor: 3, userAgent: UA_IPHONE },
  d1280: { viewport: { width: 1280, height: 900 } },
};
const out = 'memory/raw/active/req369/chromium';
fs.mkdirSync(out, { recursive: true });
const redact = (v) => String(v).replace(/\b[a-f0-9]{32,}\b/gi, '[token]').replace(/(_C2F[A-Z]+_[0-9A-F]+=)[^;\s]+/g, '$1[cookie]');
const wait = (ms) => new Promise((r) => setTimeout(r, ms));
const modos = process.argv.slice(2).length ? process.argv.slice(2) : ['ca1', 'ca3', 'ca4', 'ca2'];

const jarCache = {};
function cookies(id) {
  if (jarCache[id]) return jarCache[id];
  const project = JSON.parse(fs.readFileSync('dev-environment/data/environment.json', 'utf8')).devProjects[id];
  assert.ok(project?.local === true && new URL(project.url).origin === targets[id].origin, `Alvo local divergente: ${id}`);
  const jar = path.join(out, `${id}.cookies`);
  execFileSync('php', ['cli/c2f.php', 'auth:cookie', `--project=${id}`, `--out=${jar}`], { stdio: 'ignore' });
  try {
    const list = fs.readFileSync(jar, 'utf8').split(/\r?\n/).flatMap((line) => {
      if (line.startsWith('#') && !line.startsWith('#HttpOnly_')) return [];
      const [domain, , p, secure, , name, value] = line.replace(/^#HttpOnly_/, '').split('\t');
      return name ? [{ domain, path: p, name, value, secure: secure === 'TRUE', httpOnly: line.startsWith('#HttpOnly_') }] : [];
    });
    // REQ-365: Editbar real exige o cookie de perfil `_C2FCP_<sufixo>` (só a existência é checada).
    const sid = list.find((c) => /^_C2FSID_/.test(c.name));
    if (sid) list.push({ ...sid, name: sid.name.replace('_C2FSID_', '_C2FCP_'), value: '1', httpOnly: false });
    // Cookies do canal distribuído são Partitioned: replicar para o iframe é tarefa do próprio Lab (o auth do frame vem do canal).
    jarCache[id] = list;
    return list;
  } finally {
    fs.unlinkSync(jar);
  }
}

async function novoContexto(browser, id, vpName, opts = {}) {
  const context = await browser.newContext({ ...viewports[vpName], ignoreHTTPSErrors: true });
  const origins = Object.values(targets).map((t) => t.origin);
  await context.route(/.*/, async (route) => {
    const req = route.request();
    const url = new URL(req.url());
    if (/(^|\.)(conn2flow\.com|snapphoton\.com)$/.test(url.hostname)) return route.abort();
    if (!origins.includes(url.origin) && !['GET', 'HEAD'].includes(req.method())) return route.abort();
    if (opts.atrasoFrame && opts.atrasoFrame.ativo && req.resourceType() === 'document' && /\/_distributed\/run\//.test(url.pathname)) {
      opts.atrasoFrame.n = (opts.atrasoFrame.n || 0) + 1;
      await wait(opts.atrasoFrame.ms);
    }
    return route.continue();
  });
  await context.addCookies(cookies(id));
  const page = await context.newPage();
  page.on('dialog', (d) => d.dismiss());
  const erros = [];
  page.on('console', (m) => { if (m.type() === 'error') erros.push(redact(m.text()).slice(0, 300)); });
  page.on('pageerror', (e) => erros.push('pageerror: ' + redact(e.message).slice(0, 300)));
  return { context, page, erros };
}

// Funções injetadas na página (string para usar em qualquer frame).
const HELPERS = `
  window.__vis = function (el) {
    if (!el) return false;
    var r = el.getBoundingClientRect(); if (!(r.width > 0 && r.height > 0)) return false;
    for (var n = el; n && n.nodeType === 1; n = n.parentElement) {
      var s = getComputedStyle(n);
      if (n.hidden || s.display === 'none' || s.visibility === 'hidden' || parseFloat(s.opacity) === 0) return false;
    }
    return true;
  };
  window.__rect = function (el) { if (!el) return null; var r = el.getBoundingClientRect(); return { x: Math.round(r.left*10)/10, y: Math.round(r.top*10)/10, w: Math.round(r.width*10)/10, h: Math.round(r.height*10)/10, right: Math.round(r.right*10)/10, bottom: Math.round(r.bottom*10)/10 }; };
  window.__giros = function () { return Array.prototype.filter.call(document.querySelectorAll('.c2fc-giro'), window.__vis).length; };
`;
async function helpers(frame) { await frame.evaluate(HELPERS); }
async function geral(frame) {
  return frame.evaluate(() => ({
    overflowX: document.documentElement.scrollWidth - window.innerWidth,
    marcadoresCrus: (document.body ? document.body.innerText : '').match(/@\[\[[^\]]*\]\]@?|#[a-z][a-z0-9_-]{2,}#/gi) || [],
  }));
}
const shot = async (page, nome) => { await page.screenshot({ path: path.join(out, nome) }); return nome; };

// ============================================================================ CA-1
async function ca1(browser, result) {
  const id = 'conn2flow-site-local';
  const origin = targets[id].origin;
  result.ca1 = [];
  for (const vpName of Object.keys(viewports)) {
    const mobile = vpName !== 'd1280';
    const { context, page, erros } = await novoContexto(browser, id, vpName);
    const row = { viewport: vpName };
    try {
      // (a)/(b) Editbar numa página pública.
      const resp = await page.goto(origin + '/', { waitUntil: 'networkidle', timeout: 45000 });
      row.publica = { status: resp && resp.status(), url: new URL(page.url()).pathname };
      const iframeEl = await page.waitForSelector('#c2f-site-toolbar', { timeout: 15000 });
      const tb = await iframeEl.contentFrame();
      await tb.waitForLoadState('networkidle').catch(() => {});
      await page.waitForTimeout(600);
      await helpers(tb); await helpers(page);
      row.publica.geral = await geral(page);
      row.editbar = await tb.evaluate(() => {
        const img = document.querySelector('#c2f-toolbar-bar img.c2f-tb-logo, img[data-c2f-logo-icone]');
        return {
          innerWidth: window.innerWidth,
          overflowX: document.documentElement.scrollWidth - window.innerWidth,
          logo: img ? { rect: window.__rect(img), naturalWidth: img.naturalWidth, complete: img.complete, visivel: window.__vis(img), src: img.getAttribute('src').replace(/^https?:\/\/[^/]+/, '') } : null,
          paginaVisivel: window.__vis(document.getElementById('c2f-page-dropdown-btn')),
          usuarioVisivel: window.__vis(document.getElementById('c2f-user-dropdown-btn')),
          maisVisivel: window.__vis(document.querySelector('[data-c2f-tb-mais-botao]')),
        };
      });
      row.editbar.iframeRect = await page.evaluate(() => window.__rect(document.getElementById('c2f-site-toolbar')));
      await shot(page, `ca1-${vpName}-editbar.png`);
      const menus = [
        ['pagina', '#c2f-page-dropdown-btn', '#c2f-page-dropdown .c2f-dropdown-menu'],
        ['administrador', '#c2f-user-dropdown-btn', '#c2f-user-dropdown .c2f-dropdown-menu'],
        ['mais', '[data-c2f-tb-mais-botao]', '[data-c2f-tb-mais-menu]'],
      ];
      row.dropdowns = {};
      let tbAtual = tb;
      for (const [nome, btnSel, menuSel] of menus) {
        if (nome !== 'pagina') {
          // Página nova a cada menu: fechar tocando fora pode acionar um link da página pública.
          await page.goto(origin + '/', { waitUntil: 'networkidle', timeout: 45000 });
          tbAtual = await (await page.waitForSelector('#c2f-site-toolbar', { timeout: 15000 })).contentFrame();
          await tbAtual.waitForLoadState('networkidle').catch(() => {});
          await page.waitForTimeout(600);
          await helpers(tbAtual);
        }
        const tb = tbAtual;
        const btn = tb.locator(btnSel).first();
        if (!(await btn.isVisible().catch(() => false))) { row.dropdowns[nome] = { botaoVisivel: false }; continue; }
        if (mobile) await btn.tap(); else await btn.hover();
        await page.waitForTimeout(500);
        const m = await tb.evaluate((sel) => {
          const el = document.querySelector(sel);
          return { visivel: window.__vis(el), rect: window.__rect(el), innerWidth: window.innerWidth, transform: el ? el.style.transform : null };
        }, menuSel);
        m.iframeAltura = await page.evaluate(() => document.getElementById('c2f-site-toolbar').getBoundingClientRect().height);
        m.dentro8px = !!(m.visivel && m.rect.x >= 8 && m.rect.right <= m.innerWidth - 8);
        m.captura = await shot(page, `ca1-${vpName}-editbar-${nome}.png`);
        row.dropdowns[nome] = m;
      }

      // (c) Topbar admin.
      const r2 = await page.goto(origin + '/dashboard/', { waitUntil: 'networkidle', timeout: 45000 });
      await page.waitForTimeout(500);
      await helpers(page);
      row.topbar = await page.evaluate(() => {
        const icone = document.querySelector('.c2fc-topbar-logo-icone');
        const largo = document.querySelector('.c2fc-topbar-logo-largo');
        const gatilho = document.querySelector('[data-topbar-paleta-abrir]');
        const avatar = document.querySelector('[data-topbar-toggle="topbar-profile"]');
        const logoVis = window.__vis(icone) ? icone : (window.__vis(largo) ? largo : null);
        const a = logoVis && logoVis.getBoundingClientRect(); const g = gatilho && gatilho.getBoundingClientRect();
        const inter = a && g ? Math.max(0, Math.min(a.right, g.right) - Math.max(a.left, g.left)) * Math.max(0, Math.min(a.bottom, g.bottom) - Math.max(a.top, g.top)) : null;
        const av = avatar && avatar.getBoundingClientRect();
        return {
          icone: { visivel: window.__vis(icone), rect: window.__rect(icone), naturalWidth: icone && icone.naturalWidth, src: icone && icone.getAttribute('src').replace(/^https?:\/\/[^/]+/, '') },
          largoVisivel: window.__vis(largo), largoRect: window.__rect(largo),
          gatilho: { visivel: window.__vis(gatilho), rect: window.__rect(gatilho) },
          intersecaoLogoGatilhoPx2: inter,
          avatar: { rect: window.__rect(avatar), dentro: !!(av && av.left >= 0 && av.right <= window.innerWidth && av.top >= 0) },
          favicons: Array.prototype.map.call(document.querySelectorAll('head link[rel~="icon"]'), (l) => l.getAttribute('href').replace(/^https?:\/\/[^/]+/, '')),
          overflowX: document.documentElement.scrollWidth - window.innerWidth,
        };
      });
      row.topbar.status = r2 && r2.status();
      row.topbar.captura = await shot(page, `ca1-${vpName}-topbar.png`);

      // (d) Paleta Ctrl+K: abrir, fechar pelo ×, reabrir, fechar pelo "Esc fechar".
      const abrir = async () => {
        if (mobile) await page.locator('[data-topbar-paleta-abrir]').tap(); else await page.keyboard.press('Control+k');
        await page.waitForTimeout(500);
        return page.evaluate(() => !!document.getElementById('topbar-paleta').open);
      };
      const toque = async (sel) => { const l = page.locator(sel).first(); if (mobile) await l.tap(); else await l.click(); await page.waitForTimeout(500); return page.evaluate(() => !document.getElementById('topbar-paleta').open); };
      const pal = {};
      pal.abriu1 = await abrir();
      pal.botaoX = await page.evaluate(() => { const b = document.querySelector('.c2fc-paleta-fechar'); return { visivel: window.__vis(b), rect: window.__rect(b), ariaLabel: b && b.getAttribute('aria-label'), dica: b && b.getAttribute('data-c2f-dica') }; });
      pal.rodape = await page.evaluate(() => { const b = document.querySelector('.c2fc-paleta-rodape-fechar'); return { visivel: window.__vis(b), rect: window.__rect(b), texto: b && b.textContent.trim() }; });
      pal.captura = await shot(page, `ca1-${vpName}-paleta.png`);
      pal.fechouPeloX = pal.abriu1 ? await toque('.c2fc-paleta-fechar') : null;
      pal.abriu2 = await abrir();
      pal.fechouPeloRodape = pal.abriu2 ? (pal.rodape.visivel ? await toque('.c2fc-paleta-rodape-fechar') : 'rodape-oculto') : null;
      if (pal.fechouPeloRodape === 'rodape-oculto') { await page.keyboard.press('Escape'); }
      row.paleta = pal;
    } catch (e) {
      row.falha = redact(e.message).slice(0, 400);
    }
    row.errosConsole = erros;
    result.ca1.push(row);
    await context.close();
  }
}

// ============================================================================ CA-3
async function ca3(browser, result) {
  result.ca3 = [];
  for (const [id, vpName] of [['conn2flow-site-local', 'd1280'], ['conn2flow-site-local', 'm375'], ['conn2flow-site-distribuido-lab', 'd1280']]) {
    const origin = targets[id].origin;
    const { context, page, erros } = await novoContexto(browser, id, vpName);
    let rotas = ['/admin-environment/', '/forms/adicionar/', '/admin-paginas/adicionar/', '/publisher-pages/adicionar/'];
    try {
      await page.goto(origin + '/usuarios-perfis/', { waitUntil: 'networkidle', timeout: 45000 });
      const href = await page.evaluate(() => { const a = document.querySelector('a[href*="/usuarios-perfis/editar/"]'); return a ? new URL(a.href).pathname + new URL(a.href).search : null; });
      if (href) rotas.splice(1, 0, href);
    } catch (e) { /* listagem indisponível: segue sem */ }
    if (id === 'conn2flow-site-distribuido-lab' || vpName === 'm375') rotas = rotas.slice(0, 2);
    for (const rota of rotas) {
      erros.length = 0;
      const row = { projeto: id, viewport: vpName, rota };
      try {
        const resp = await page.goto(origin + rota, { waitUntil: 'networkidle', timeout: 45000 });
        row.status = resp && resp.status();
        row.urlFinal = new URL(page.url()).pathname;
        let alvo = page;
        if (row.urlFinal.startsWith('/distribuido/')) {
          for (let i = 0; i < 30 && alvo === page; i++) {
            const f = page.frames().find((fr) => /\/_distributed\/run\//.test(fr.url()));
            if (f) { await f.waitForLoadState('networkidle').catch(() => {}); alvo = f; } else await page.waitForTimeout(500);
          }
          row.noIframe = alvo !== page;
        }
        await page.waitForTimeout(400);
        await helpers(alvo);
        Object.assign(row, await geral(alvo));
        Object.assign(row, await alvo.evaluate(() => {
          const chaves = Array.from(document.querySelectorAll('.c2fc-chave'));
          const semDica = [], semAria = [];
          let comDica = 0, comAria = 0;
          chaves.forEach((c, i) => {
            const dono = c.closest('[data-c2f-dica]');
            const dica = dono ? dono.getAttribute('data-c2f-dica') : '';
            const input = c.querySelector('input');
            const aria = input ? (input.getAttribute('aria-label') || '') : '';
            const cru = /#[a-z][\w-]*#|@\[\[/i;
            if (dica && !cru.test(dica)) comDica++; else semDica.push((c.textContent.trim() || (input && (input.name || input.id)) || 'idx' + i).slice(0, 60) + (dica ? ' [cru:' + dica.slice(0, 40) + ']' : ''));
            if (aria && !cru.test(aria)) comAria++; else semAria.push(((input && (input.name || input.id)) || 'idx' + i).slice(0, 60) + (aria ? ' [cru:' + aria.slice(0, 90) + ']' : ''));
          });
          return { chaves: chaves.length, comDica, comAria, semDica: semDica.slice(0, 15), semAria: semAria.slice(0, 15) };
        }));
        // Hover/foco no primeiro switch visível: balão flutuante dentro da viewport.
        const idx = await alvo.evaluate(() => Array.from(document.querySelectorAll('.c2fc-chave')).findIndex((c) => window.__vis(c)));
        if (idx >= 0) {
          const loc = alvo.locator('.c2fc-chave').nth(idx);
          await loc.scrollIntoViewIfNeeded();
          if (vpName === 'm375') await loc.locator('input').focus(); else await loc.hover();
          await page.waitForTimeout(700);
          row.balao = await alvo.evaluate(() => {
            const b = document.querySelector('.c2fc-dica-balao');
            const r = b && b.getBoundingClientRect();
            return { existe: !!b, visivel: window.__vis(b), texto: b ? b.textContent.trim().slice(0, 120) : null, rect: window.__rect(b),
              dentro: !!(r && r.width > 0 && r.left >= 0 && r.right <= window.innerWidth && r.top >= 0 && r.bottom <= window.innerHeight) };
          });
          row.captura = await shot(page, `ca3-${id.replace('conn2flow-site-', '')}-${vpName}-${rota.replace(/[/?=&]/g, '_').replace(/^_+|_+$/g, '')}.png`);
        }
      } catch (e) { row.falha = redact(e.message).slice(0, 300); }
      row.errosConsole = [...erros];
      result.ca3.push(row);
    }
    await context.close();
  }
}

// ============================================================================ CA-4
async function frameDistribuido(page) {
  for (let i = 0; i < 40; i++) {
    const f = page.frames().find((fr) => /\/_distributed\/run\//.test(fr.url()));
    if (f) { await f.waitForLoadState('load').catch(() => {}); return f; }
    await page.waitForTimeout(500);
  }
  return null;
}

async function ca4(browser, result) {
  const id = 'conn2flow-site-distribuido-lab';
  const origin = targets[id].origin;
  result.ca4 = [];
  const cenarios = [['d1280', 0], ['d1280', 1500], ['m375', 1500]];
  for (const [vpName, atraso] of cenarios) {
    const atrasoFrame = { ativo: false, ms: atraso };
    const { context, page, erros } = await novoContexto(browser, id, vpName, { atrasoFrame });
    const row = { viewport: vpName, atrasoDocumentoFrameMs: atraso };
    try {
      let rota = null;
      for (const r of ['/subscriptions-plans/', '/products/']) {
        const resp = await page.goto(origin + r, { waitUntil: 'networkidle', timeout: 45000 });
        if (resp && resp.status() === 200 && page.frames().some((fr) => /\/_distributed\/run\//.test(fr.url()))) { rota = r; row.status = resp.status(); break; }
      }
      row.rota = rota;
      row.urlFinal = new URL(page.url()).pathname;
      let frame = await frameDistribuido(page);
      assert.ok(frame, 'frame distribuído não encontrado');
      await page.waitForTimeout(800);
      await helpers(page); await helpers(frame);
      row.geralPai = await geral(page);
      row.geralFrame = await geral(frame);
      // Link interno navegável do frame.
      const link = await frame.evaluate(() => {
        const as = Array.from(document.querySelectorAll('a[href]')).filter((a) => {
          const h = a.getAttribute('href') || '';
          if (!h || h.startsWith('#') || /^javascript:/i.test(h) || a.target === '_blank' || a.hasAttribute('download')) return false;
          let u; try { u = new URL(a.href); } catch (e) { return false; }
          return ['https://distribuido-conn2flow.local', location.origin].includes(u.origin) && /\/(adicionar|editar)\//.test(u.pathname) && !/clonar|excluir|status/.test(u.href) && window.__vis(a) && !a.closest('[data-c2f-dica-flutuante]');
        });
        const a = as.find((x) => x.textContent.trim() !== '') || as[0];
        if (!a) { window.__req369links = Array.from(document.querySelectorAll('a[href]')).slice(0, 25).map((x) => (x.getAttribute('href') || '') + ' |' + x.textContent.trim().slice(0, 20) + '| tgt=' + x.target + ' vis=' + window.__vis(x)); return null; }
        a.setAttribute('data-req369-alvo', '1');
        return { href: new URL(a.href).pathname, rel: new URL(a.href).pathname.replace(/^\/_distributed\/run\/[^/]+/, ''), texto: a.textContent.trim().slice(0, 40), total: as.length };
      });
      row.link = link;
      if (!link) row.linksDoFrame = await frame.evaluate(() => window.__req369links).catch(() => null);
      assert.ok(link, 'nenhum link interno no frame');
      // Pontos de prova na sidebar e na topbar do pai.
      const pontos = await page.evaluate(() => {
        const ifr = Array.from(document.querySelectorAll('iframe')).find((i) => /\/_distributed\/run\//.test(i.src) || /_distributed/.test(i.getAttribute('src') || '')) || document.querySelector('iframe');
        const side = document.querySelector('[data-admin-sidebar], aside, nav[aria-label]');
        const top = document.querySelector('[data-admin-topbar]');
        const ponto = (el) => { if (!el || !window.__vis(el)) return null; const r = el.getBoundingClientRect(); if (r.right <= 0 || r.left >= window.innerWidth) return null; return { x: Math.round(r.left + Math.min(r.width / 2, 40)), y: Math.round(r.top + Math.min(r.height / 2, Math.max(r.height - 5, 5), 200)) }; };
        if (ifr) ifr.setAttribute('data-req369-iframe', '1');
        return { iframe: window.__rect(ifr), sidebar: ponto(side), sidebarTag: side && (side.tagName + (side.id ? '#' + side.id : '')), topbar: ponto(top) };
      });
      row.pontos = pontos;
      const amostrar = () => page.evaluate(() => {
        const cover = document.querySelector('.c2f-distributed-navegando');
        const ifr = document.querySelector('iframe[data-req369-iframe]');
        const side = document.querySelector('[data-admin-sidebar], aside, nav[aria-label]');
        const top = document.querySelector('[data-admin-topbar]');
        const ehDe = (el, p) => { if (!el || !p) return null; const h = document.elementFromPoint(p.x, p.y); return !!(h && el.contains(h)); };
        const pts = window.__req369pts || {};
        let contido = null;
        if (cover && ifr) { const c = cover.getBoundingClientRect(); const i = ifr.getBoundingClientRect(); contido = c.left >= i.left - 0.5 && c.top >= i.top - 0.5 && c.right <= i.right + 0.5 && c.bottom <= i.bottom + 0.5; }
        return { t: performance.now(), cover: !!cover, coverVis: window.__vis(cover), coverRect: window.__rect(cover), livre: cover ? cover.hasAttribute('data-c2f-livre') : null, contido,
          girosPai: window.__giros(), sidebarClicavel: ehDe(side, pts.sidebar), topbarClicavel: ehDe(top, pts.topbar) };
      });
      await page.evaluate((p) => { window.__req369pts = p; }, pontos);

      // Clique normal com amostragem a cada ~20 ms.
      atrasoFrame.ativo = atraso > 0;
      const amostras = [];
      const t0 = Date.now();
      const alvoLink = frame.locator('a[data-req369-alvo]');
      const clique = vpName === 'm375' ? alvoLink.tap() : alvoLink.click();
      let novoFrameCarregado = null;
      clique.catch(() => {});
      for (let i = 0; i < 250; i++) {
        const s = await amostrar().catch(() => null);
        if (s) {
          // giros do frame (documento atual do iframe; troca durante a navegação).
          const f = page.frames().find((fr) => /\/_distributed\/run\//.test(fr.url()));
          s.girosFrame = f ? await f.evaluate(() => Array.prototype.filter.call(document.querySelectorAll('.c2fc-giro'), (el) => { const r = el.getBoundingClientRect(); if (!(r.width > 0 && r.height > 0)) return false; for (let n = el; n && n.nodeType === 1; n = n.parentElement) { const st = getComputedStyle(n); if (n.hidden || st.display === 'none' || st.visibility === 'hidden' || parseFloat(st.opacity) === 0) return false; } return true; }).length).catch(() => null) : null;
          s.dt = Date.now() - t0;
          s.frameUrl = f ? new URL(f.url()).pathname.replace(/^\/_distributed\/run\/[^/]+/, '') : null;
          amostras.push(s);
          if (s.cover && !row.capturaCamada) {
            row.capturaCamada = await shot(page, `ca4-${vpName}-atraso${atraso}-camada.png`);
            row.estiloCamada = await page.evaluate(() => { const c = document.querySelector('.c2f-distributed-navegando'); if (!c) return null; const st = getComputedStyle(c); const g = c.querySelector('.c2fc-giro'); const gs = g && getComputedStyle(g);
              return { opacity: st.opacity, background: st.backgroundColor, zIndex: st.zIndex, display: st.display, animacoes: c.getAnimations().map((x) => x.animationName + ':' + x.playState + ':' + Math.round(x.currentTime || 0)), giro: g ? { display: gs.display, opacity: gs.opacity, w: g.getBoundingClientRect().width, inline: g.style.display, vis: window.__vis(g) } : null }; }).catch(() => null);
            if (atraso) { await wait(400); row.capturaCamada400 = await shot(page, `ca4-${vpName}-atraso${atraso}-camada-400ms.png`); row.estiloCamada400 = await page.evaluate(() => { const c = document.querySelector('.c2f-distributed-navegando'); if (!c) return null; const st = getComputedStyle(c); const g = c.querySelector('.c2fc-giro'); return { opacity: st.opacity, background: st.backgroundColor, giroVis: window.__vis(g), giroDisplay: g && g.style.display }; }).catch(() => null); }
          }
          if (!s.cover && amostras.some((a) => a.cover) && s.frameUrl && s.frameUrl.split('?')[0] === link.rel.split('?')[0] ) { novoFrameCarregado = s.dt; break; }
          if (!s.cover && i > 20 && s.frameUrl && s.frameUrl.split('?')[0] === link.rel.split('?')[0] && !amostras.some((a) => a.cover)) { novoFrameCarregado = s.dt; break; }
        }
        await wait(20);
      }
      atrasoFrame.ativo = false;
      const comCamada = amostras.filter((a) => a.cover);
      row.girosPorAmostra = comCamada.map((a) => (a.girosPai || 0) + '+' + (a.girosFrame === null ? 'x' : a.girosFrame)).join(' ');
      row.navegacao = {
        amostras: amostras.length,
        amostrasComCamada: comCamada.length,
        camadaPrimeiraMs: comCamada.length ? comCamada[0].dt : null,
        camadaUltimaMs: comCamada.length ? comCamada[comCamada.length - 1].dt : null,
        fimMs: novoFrameCarregado,
        camadaSumiu: comCamada.length ? !amostras[amostras.length - 1].cover : null,
        sempreContidaNoIframe: comCamada.length ? comCamada.every((a) => a.contido) : null,
        maxGirosSomados: Math.max(0, ...amostras.map((a) => (a.girosPai || 0) + (a.girosFrame || 0))),
        maxGirosDuranteCamada: Math.max(0, ...comCamada.map((a) => (a.girosPai || 0) + (a.girosFrame || 0))),
        sidebarClicavelDuranteCamada: pontos.sidebar ? comCamada.every((a) => a.sidebarClicavel) : 'sem-sidebar-visivel',
        topbarClicavelDuranteCamada: pontos.topbar ? comCamada.every((a) => a.topbarClicavel) : 'sem-topbar-visivel',
        exemploRectCamada: comCamada.length ? comCamada[0].coverRect : null,
        liberouAposMs: (comCamada.find((a) => a.livre) || {}).dt || null,
        frameFinal: amostras.length ? amostras[amostras.length - 1].frameUrl : null,
        atrasosAplicados: atrasoFrame.n || 0,
      };
      await page.waitForTimeout(1500);
      row.depois = await amostrar().catch(() => null);
      row.captura = await shot(page, `ca4-${vpName}-atraso${atraso}-depois.png`);

      // Ctrl+clique e target=_blank não mostram camada (só desktop).
      if (vpName === 'd1280') {
        await page.goto(origin + rota, { waitUntil: 'networkidle', timeout: 45000 });
        frame = await frameDistribuido(page);
        await page.waitForTimeout(800);
        await helpers(frame);
        const preparado = await frame.evaluate(() => {
          const as = Array.from(document.querySelectorAll('a[href]')).filter((a) => { const h = a.getAttribute('href') || ''; let u; try { u = new URL(a.href); } catch (e) { return false; } return h && !h.startsWith('#') && !/^javascript:/i.test(h) && ['https://distribuido-conn2flow.local', location.origin].includes(u.origin) && /\/(adicionar|editar)\//.test(u.pathname) && !/clonar|excluir|status/.test(u.href) && window.__vis(a); });
          if (!as.length) return false;
          as[0].setAttribute('data-req369-ctrl', '1');
          const b = as[as.length > 1 ? 1 : 0]; b.setAttribute('data-req369-blank', '1'); b.setAttribute('target', '_blank');
          return true;
        });
        context.on('page', (p) => p.close().catch(() => {}));
        const semCamada = async (acao) => {
          const vistos = [];
          await acao().catch(() => {});
          for (let i = 0; i < 30; i++) { vistos.push(await page.evaluate(() => !!document.querySelector('.c2f-distributed-navegando')).catch(() => null)); await wait(20); }
          return { amostras: vistos.length, comCamada: vistos.filter(Boolean).length };
        };
        if (preparado) {
          row.ctrlClique = await semCamada(() => frame.locator('a[data-req369-ctrl]').click({ modifiers: ['Control'] }));
          row.targetBlank = await semCamada(() => frame.locator('a[data-req369-blank]').click());
        }
      }
    } catch (e) { row.falha = redact(e.message).slice(0, 400); }
    row.errosConsole = erros;
    result.ca4.push(row);
    await context.close();
  }
}

// ============================================================================ CA-2
async function ca2(browser, result) {
  const id = 'conn2flow-site-local';
  const origin = targets[id].origin;
  const r = { etapas: [] };
  result.ca2 = r;
  const { context, page, erros } = await novoContexto(browser, id, 'd1280');
  const ler = async () => {
    await page.goto(origin + '/admin-environment/', { waitUntil: 'networkidle', timeout: 45000 });
    await helpers(page);
    return page.evaluate(() => {
      const v = (sel) => { const el = document.querySelector(sel); return el ? el.value : null; };
      return {
        logo: v('#site-logo input._gestor-widgetImage-file-caminho'),
        logoIcone: v('#site-logo-icon input._gestor-widgetImage-file-caminho'),
        favicon: v('#site-favicon input._gestor-widgetImage-file-caminho'),
        secLogoIcone: !!document.getElementById('site-logo-icon-section'), secFavicon: !!document.getElementById('site-favicon-section'),
        tituloLogoIcone: (document.getElementById('site-logo-icon-title') || {}).textContent?.trim(),
        tituloFavicon: (document.getElementById('site-favicon-title') || {}).textContent?.trim(),
        efetivoLogoIcone: (document.querySelector('#site-logo-icon-section img[class*="size-11"]') || {}).src?.replace(/^https?:\/\/[^/]+/, ''),
        efetivoFavicon: (document.querySelector('#site-favicon-section img[class*="size-8"]') || {}).src?.replace(/^https?:\/\/[^/]+/, ''),
        faviconsHead: Array.prototype.map.call(document.querySelectorAll('head link[rel~="icon"]'), (l) => l.getAttribute('href').replace(/^https?:\/\/[^/]+/, '')),
        topbarIcone: (document.querySelector('.c2fc-topbar-logo-icone') || {}).getAttribute?.('src')?.replace(/^https?:\/\/[^/]+/, ''),
      };
    });
  };
  const salvar = async () => {
    const resp = page.waitForResponse((res) => res.request().method() === 'POST' && /admin-environment/.test(res.url()), { timeout: 30000 });
    await page.locator('#btn-salvar').click();
    const res = await resp;
    let corpo = null; try { corpo = await res.json(); } catch (e) { /* */ }
    await page.waitForTimeout(600);
    return { http: res.status(), status: corpo && corpo.status, mensagem: corpo && corpo.message ? String(corpo.message).slice(0, 160) : null };
  };
  // Escolhe pelo seletor UI 3.0 (modal com admin-arquivos) o arquivo de imagem cuja extensão serve.
  const escolher = async (caixaSel, extRe) => {
    await page.locator('[role="tab"][data-tab="site"]').first().click().catch(() => {});
    await page.locator(`${caixaSel} ._gestor-widgetImage-btn-add`).first().scrollIntoViewIfNeeded();
    await page.locator(`${caixaSel} ._gestor-widgetImage-btn-add`).first().click();
    let f = null;
    for (let i = 0; i < 30 && !f; i++) { f = page.frames().find((fr) => /admin-arquivos/.test(fr.url())); if (!f) await page.waitForTimeout(300); }
    if (!f) return { ok: false, motivo: 'iframe do admin-arquivos não abriu' };
    await f.waitForLoadState('networkidle').catch(() => {});
    await f.waitForSelector('.c2f-item', { timeout: 15000 }).catch(() => {});
    const alvo = await f.evaluate((re) => {
      const rx = new RegExp(re, 'i');
      const it = Array.from(document.querySelectorAll('.c2f-item')).find((x) => /^image\//.test(x.getAttribute('data-mime') || '') && rx.test(x.getAttribute('data-caminho') || ''));
      if (!it) return null; it.setAttribute('data-req369-escolha', '1'); return it.getAttribute('data-caminho');
    }, extRe.source);
    if (!alvo) return { ok: false, motivo: 'nenhuma imagem compatível na listagem' };
    await f.locator('.c2f-item[data-req369-escolha] .c2f-select').first().click({ force: true });
    await page.waitForTimeout(800);
    const valor = await page.evaluate((sel) => document.querySelector(sel + ' input._gestor-widgetImage-file-caminho').value, caixaSel);
    return { ok: valor === alvo, escolhido: alvo, valorCampo: valor };
  };
  const definirValor = async (caixaSel, valor) => {
    if (valor) {
      const url = page.locator(`${caixaSel} [data-c2f-imagem-url]`).first();
      if (await url.count()) { await url.fill(valor); await url.dispatchEvent('input'); }
      else await page.evaluate(([s, v]) => window.c2fControles.imagemPreencher(document.querySelector(s), { fileId: '-1', caminho: v, imgSrc: v }), [caixaSel, valor]);
    } else {
      await page.locator(`${caixaSel} ._gestor-widgetImage-btn-del`).first().click(); // Restaurar padrão / Remover
    }
    return page.evaluate((sel) => document.querySelector(sel + ' input._gestor-widgetImage-file-caminho').value, caixaSel);
  };
  let original = null;
  try {
    original = await ler();
    r.original = original;
    r.etapas.push({ etapa: 'antes', ...original });
    await shot(page, 'ca2-antes.png');
    r.escolhaLogoIcone = await escolher('#site-logo-icon', /\.(png|webp|svg|jpe?g)$/);
    await page.keyboard.press('Escape').catch(() => {});
    r.escolhaFavicon = await escolher('#site-favicon', /\.(png|webp|svg|ico)$/);
    r.salvar1 = await salvar();
    const depois = await ler();
    r.depois = depois;
    await page.locator('#site-logo-icon-section').scrollIntoViewIfNeeded().catch(() => {});
    await shot(page, 'ca2-depois-salvar.png');
    // Reflexo: <head> do painel e de página pública; topbar mobile e Editbar.
    const pub = await page.goto(origin + '/', { waitUntil: 'networkidle', timeout: 45000 });
    r.publica = { status: pub && pub.status(), favicons: await page.evaluate(() => Array.prototype.map.call(document.querySelectorAll('head link[rel~="icon"]'), (l) => l.getAttribute('href').replace(/^https?:\/\/[^/]+/, ''))) };
    const tbEl = await page.$('#c2f-site-toolbar');
    if (tbEl) { const tb = await tbEl.contentFrame(); await tb.waitForLoadState('load').catch(() => {}); await page.waitForTimeout(500); r.publica.editbarLogo = await tb.evaluate(() => { const i = document.querySelector('img[data-c2f-logo-icone]'); return i ? { src: i.getAttribute('src').replace(/^https?:\/\/[^/]+/, ''), naturalWidth: i.naturalWidth, w: i.getBoundingClientRect().width } : null; }); }
    const mob = await novoContexto(browser, id, 'm375');
    await mob.page.goto(origin + '/dashboard/', { waitUntil: 'networkidle', timeout: 45000 });
    r.topbarMobile = await mob.page.evaluate(() => { const i = document.querySelector('.c2fc-topbar-logo-icone'); const r = i && i.getBoundingClientRect(); return i ? { src: i.getAttribute('src').replace(/^https?:\/\/[^/]+/, ''), naturalWidth: i.naturalWidth, w: r.width, h: r.height } : null; });
    await mob.page.screenshot({ path: path.join(out, 'ca2-topbar-mobile-com-icone.png') });
    await mob.page.goto(origin + '/', { waitUntil: 'networkidle', timeout: 45000 });
    await mob.page.waitForTimeout(800);
    await mob.page.screenshot({ path: path.join(out, 'ca2-editbar-mobile-com-icone.png') });
    r.errosMobile = mob.erros.slice();
    await mob.context.close();
    const nome = (c) => (c || '').split('/').pop();
    r.reflexo = {
      painelHead: (depois.faviconsHead || []).some((h) => nome(r.escolhaFavicon.escolhido) && h.includes(nome(r.escolhaFavicon.escolhido))),
      publicaHead: (r.publica.favicons || []).some((h) => nome(r.escolhaFavicon.escolhido) && h.includes(nome(r.escolhaFavicon.escolhido))),
      topbarMobile: !!(r.topbarMobile && nome(r.escolhaLogoIcone.escolhido) && r.topbarMobile.src.includes(nome(r.escolhaLogoIcone.escolhido))),
      editbar: !!(r.publica.editbarLogo && nome(r.escolhaLogoIcone.escolhido) && r.publica.editbarLogo.src.includes(nome(r.escolhaLogoIcone.escolhido))),
      persistiu: depois.logoIcone === r.escolhaLogoIcone.escolhido && depois.favicon === r.escolhaFavicon.escolhido,
    };
  } catch (e) {
    r.falha = redact(e.message).slice(0, 400);
  } finally {
    // Restauração obrigatória dos valores originais.
    if (original) {
      try {
        await page.goto(origin + '/admin-environment/', { waitUntil: 'networkidle', timeout: 45000 });
        r.restaurar = { logoIcone: await definirValor('#site-logo-icon', original.logoIcone), favicon: await definirValor('#site-favicon', original.favicon) };
        r.salvar2 = await salvar();
        r.final = await ler();
        r.restaurado = r.final.logoIcone === original.logoIcone && r.final.favicon === original.favicon && r.final.logo === original.logo;
        await shot(page, 'ca2-restaurado.png');
        const pub2 = await page.goto(origin + '/', { waitUntil: 'networkidle', timeout: 45000 });
        r.publicaFinal = { status: pub2 && pub2.status(), favicons: await page.evaluate(() => Array.prototype.map.call(document.querySelectorAll('head link[rel~="icon"]'), (l) => l.getAttribute('href').replace(/^https?:\/\/[^/]+/, ''))) };
      } catch (e) { r.falhaRestauracao = redact(e.message).slice(0, 400); }
    }
    r.errosConsole = erros;
    await context.close();
  }
}

(async () => {
  const arq = path.join(out, 'resultado.json');
  const result = fs.existsSync(arq) ? JSON.parse(fs.readFileSync(arq, 'utf8')) : {};
  result.geradoEm = new Date().toISOString();
  const browser = await chromium.launch();
  try {
    for (const m of modos) {
      const fn = { ca1, ca2, ca3, ca4 }[m];
      if (fn) { await fn(browser, result); fs.writeFileSync(arq, JSON.stringify(result, null, 2)); console.log(m + ':', JSON.stringify(result[m], null, 1).slice(0, 20000)); }
    }
  } finally {
    await browser.close();
    fs.writeFileSync(arq, JSON.stringify(result, null, 2));
  }
})();
