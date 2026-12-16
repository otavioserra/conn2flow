// Validador V1 (Chromium) REQ-361 / BATCH-371 - BL-089 overlay distribuido sincronizado
// Uso: node v1.cjs [tag...]   (tags: 1280-normal 1280-reduce 390-normal 390-reduce 1280-normal-dpr125)
const fs = require('fs');
const path = require('path');
const { chromium } = require('C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow/node_modules/playwright');
const { cookies } = require('./lib.cjs');
const DIR = __dirname;
const sleep = ms => new Promise(r => setTimeout(r, ms));
const HOST = 'https://distribuido-conn2flow.local';

const COMBOS = [
  { tag: '1280-normal', vp: { width: 1280, height: 800 }, reduce: false, dpr: 1 },
  { tag: '1280-reduce', vp: { width: 1280, height: 800 }, reduce: true, dpr: 1 },
  { tag: '390-normal', vp: { width: 390, height: 844 }, reduce: false, dpr: 1 },
  { tag: '390-reduce', vp: { width: 390, height: 844 }, reduce: true, dpr: 1 },
  { tag: '1280-normal-dpr110', vp: { width: 1280, height: 800 }, reduce: false, dpr: 1.1 },
  { tag: '1280-normal-dpr125', vp: { width: 1280, height: 800 }, reduce: false, dpr: 1.25 },
];

const PARENT_SAMPLER = () => {
  if (window.__S) return;
  window.__S = []; window.__M = [];
  const T = () => performance.timeOrigin + performance.now();
  window.addEventListener('message', e => { const d = e.data; if (d && typeof d === 'object' && typeof d.type === 'string' && d.type.startsWith('c2f:')) window.__M.push({ t: T(), type: d.type, active: d.active, phase: d.phase, dur: d.dur, color: d.color, full: d.full, own: d.own }); });
  (function loop() {
    const sh = [...document.querySelectorAll('.c2f-distributed-backdrop')];
    const s = { t: T(), n: sh.length };
    if (sh[0]) { const cs = getComputedStyle(sh[0]); s.op = +cs.opacity; s.tr = sh[0].style.transition; s.clip = sh[0].style.clipPath; s.bg = cs.backgroundColor; }
    const pk = document.querySelectorAll('.c2f-distributed-picker');
    s.pk = pk.length; if (pk[0]) { s.pkop = +getComputedStyle(pk[0]).opacity; s.pkopen = pk[0].open; }
    s.modal = !!document.querySelector(':modal');
    s.load = document.querySelectorAll('.c2f-distributed-loading').length;
    window.__S.push(s);
    if (window.__S.length < 40000) requestAnimationFrame(loop);
  })();
};
const FRAME_SAMPLER = () => {
  if (window.__F) return;
  window.__F = []; window.__C = [];
  const T = () => performance.timeOrigin + performance.now();
  document.addEventListener('click', e => { window.__C.push({ t: T(), what: (e.target.closest('button,a') || e.target).outerHTML.slice(0, 120) }); }, true);
  (function loop() {
    const ovs = [...document.querySelectorAll('.c2fc-overlay')].filter(o => !o.classList.contains('c2fc-oculto') && !o.closest('[hidden]'));
    const s = { t: T(), nov: ovs.length };
    if (ovs[0]) { const cs = getComputedStyle(ovs[0]); s.op = +cs.opacity; s.saindo = ovs[0].classList.contains('c2fc-overlay-saindo'); s.bg = cs.backgroundColor; }
    const tm = [...document.querySelectorAll('[data-c2f-modal]:not(.hidden)')];
    s.tw = tm.map(m => m.getAttribute('data-c2f-modal')).join(',');
    if (tm[0]) { s.twop = +getComputedStyle(tm[0]).opacity; s.twbg = getComputedStyle(tm[0]).backgroundColor; }
    s.dlg = document.querySelectorAll('dialog:modal').length;
    window.__F.push(s);
    if (window.__F.length < 40000) requestAnimationFrame(loop);
  })();
};

function findFrame(page, re) { return page.frames().find(f => /_distributed\/run\//.test(f.url()) && (!re || re.test(f.url()))); }
const at = (arr, t) => { let best = null; for (const s of arr) { if (s.t <= t) best = s; else break; } return best; };
const pick = (s, keys) => s ? Object.fromEntries(keys.filter(k => s[k] !== undefined).map(k => [k, s[k]])) : null;

function parseClip(clip) {
  if (!clip) return null;
  const nums = [...clip.matchAll(/(-?[\d.]+)px\s+(-?[\d.]+)px/g)].map(m => [+m[1], +m[2]]);
  if (nums.length < 10) return null;
  return { l: nums[5][0], t: nums[5][1], b: nums[6][1], r: nums[8][0] };
}

async function decodePixels(helper, buf, points) {
  return helper.evaluate(async ({ b64, points }) => {
    const blob = await (await fetch('data:image/png;base64,' + b64)).blob();
    const bmp = await createImageBitmap(blob);
    const c = new OffscreenCanvas(bmp.width, bmp.height); const x = c.getContext('2d'); x.drawImage(bmp, 0, 0);
    const d = x.getImageData(0, 0, bmp.width, bmp.height).data;
    const lum = (px, py) => { px = Math.max(0, Math.min(bmp.width - 1, Math.round(px))); py = Math.max(0, Math.min(bmp.height - 1, Math.round(py))); const i = (py * bmp.width + px) * 4; return +(0.2126 * d[i] + 0.7152 * d[i + 1] + 0.0722 * d[i + 2]).toFixed(1); };
    return { w: bmp.width, h: bmp.height, v: points.map(p => lum(p[0], p[1])) };
  }, { b64: buf.toString('base64'), points });
}

// luminancia: pontos em pixels de dispositivo
async function luminancia(helper, base, open, rect, dpr, vp) {
  const pts = []; const labels = [];
  const add = (lab, x, y) => { labels.push(lab); pts.push([x * dpr, y * dpr]); };
  add('topbar-pai', Math.min(vp.width - 40, rect.left + rect.width * 0.7), Math.max(4, rect.top / 2));
  add('iframe-interior', rect.left + 15, rect.top + 15);
  add('iframe-interior2', rect.right - 15, rect.bottom - 15);
  // perfil vertical cruzando a borda superior do iframe (em px de dispositivo, -4..+4)
  const cx = rect.left + rect.width * 0.85;
  const topDev = rect.top * dpr;
  for (let k = -4; k <= 4; k++) { labels.push('top' + (k >= 0 ? '+' : '') + k); pts.push([cx * dpr, Math.floor(topDev) + k]); }
  if (rect.left >= 2) {
    const cy = rect.top + rect.height * 0.85; const leftDev = rect.left * dpr;
    for (let k = -4; k <= 4; k++) { labels.push('left' + (k >= 0 ? '+' : '') + k); pts.push([Math.floor(leftDev) + k, cy * dpr]); }
  }
  const a = await decodePixels(helper, base, pts); const b = await decodePixels(helper, open, pts);
  const out = {};
  labels.forEach((l, i) => { out[l] = { base: a.v[i], open: b.v[i], ratio: a.v[i] ? +(b.v[i] / a.v[i]).toFixed(3) : null }; });
  return out;
}

async function runCombo(c) {
  const browser = await chromium.launch({ headless: true });
  const ctx = await browser.newContext({ ignoreHTTPSErrors: true, viewport: c.vp, deviceScaleFactor: c.dpr, reducedMotion: c.reduce ? 'reduce' : 'no-preference' });
  await ctx.addCookies(cookies('cookies-dist.txt'));
  const page = await ctx.newPage();
  const helper = await ctx.newPage();
  const logs = [];
  page.on('console', m => { if (['error', 'warning'].includes(m.type())) { const u = (m.location() && m.location().url) || ''; logs.push({ t: m.type(), origem: u.includes('conn2flow.local/_distributed') ? 'frame' : 'pai', url: u.slice(0, 140), text: m.text().slice(0, 300) }); } });
  page.on('pageerror', e => logs.push({ t: 'pageerror', text: String(e).slice(0, 300) }));
  page.on('response', r => { if (r.status() >= 400) logs.push({ t: 'http' + r.status(), url: r.url().slice(0, 200) }); });
  const R = { tag: c.tag, vp: c.vp, reduce: c.reduce, dpr: c.dpr };
  const shot = async name => { const p = path.join(DIR, `v1-${c.tag}-${name}.png`); const buf = await page.screenshot({ path: p }); return buf; };
  const overflow = async () => {
    const pai = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
    const f = findFrame(page); let fr = null; try { fr = f ? await f.evaluate(() => document.documentElement.scrollWidth - window.innerWidth) : null; } catch (e) { fr = 'erro:' + e.message.slice(0, 60); }
    return { pai, frame: fr };
  };

  // ---------- 1. listagem de produtos: Excluir real + Cancelar ----------
  const resp = await page.goto(HOST + '/products/', { waitUntil: 'networkidle', timeout: 60000 });
  R.status = resp.status();
  await sleep(2000);
  let frame = findFrame(page, /\/products\//);
  R.frameUrl = frame && frame.url().replace(/run\/[a-f0-9]{64}/, 'run/<hash>');
  await page.evaluate(PARENT_SAMPLER); await frame.evaluate(FRAME_SAMPLER);
  R.overflowListagem = await overflow();
  const baseBuf = await shot('lista-base');
  const geo = await page.evaluate(() => { const f = document.querySelector('iframe[data-c2f-md-central]'); const r = f.getBoundingClientRect(); const cs = getComputedStyle(f); return { left: r.left, top: r.top, right: r.right, bottom: r.bottom, width: r.width, height: r.height, border: cs.borderTopWidth + '/' + cs.borderLeftWidth, dpr: devicePixelRatio }; });
  R.iframeRect = geo;
  const btn = frame.locator('button[data-lista-acao="excluir"]').first();
  await btn.scrollIntoViewIfNeeded();
  await sleep(300);
  await btn.click();
  await sleep(450);
  const openBuf = await shot('lista-excluir-aberto');
  // geometria no momento aberto (pode ter mudado com scroll)
  const geo2 = await page.evaluate(() => { const f = document.querySelector('iframe[data-c2f-md-central]'); const r = f.getBoundingClientRect(); return { left: r.left, top: r.top, right: r.right, bottom: r.bottom, width: r.width, height: r.height }; });
  await frame.locator('.c2fc-overlay [data-c2fc-cancelar]').click();
  await sleep(700);
  R.dialogoTexto = await frame.evaluate(() => (document.querySelector('.c2fc-overlay') || {}).textContent?.trim().replace(/\s+/g, ' ').slice(0, 120) || null);
  {
    const S = await page.evaluate(() => window.__S); const F = await frame.evaluate(() => window.__F); const C = await frame.evaluate(() => window.__C); const M = await page.evaluate(() => window.__M);
    const tClick = C[C.length - 2].t; const tCancel = C[C.length - 1].t;
    R.cliques = C.slice(-2).map(x => x.what.slice(0, 80));
    const K = ['n', 'op', 'tr', 'clip', 'bg'];
    R.abrir = [0, 16, 50, 100, 150, 200, 300].map(ms => ({ ms, pai: pick(at(S, tClick + ms), K), frame: pick(at(F, tClick + ms), ['nov', 'op', 'saindo', 'bg']) }));
    R.fechar = [0, 40, 80, 120, 200, 300, 400].map(ms => ({ ms, pai: pick(at(S, tCancel + ms), K), frame: pick(at(F, tCancel + ms), ['nov', 'op', 'saindo']) }));
    const after = S.filter(s => s.t >= tCancel);
    const zero = after.find(s => s.n === 0); R.removidoEmMs = zero ? Math.round(zero.t - tCancel) : null;
    const firstShade = S.find(s => s.t >= tClick && s.n > 0); R.sombraApareceEmMs = firstShade ? Math.round(firstShade.t - tClick) : null;
    const full = S.find(s => s.t >= tClick && s.op >= 0.99); R.sombraOpaca1EmMs = full ? Math.round(full.t - tClick) : null;
    const ff = F.find(s => s.t >= tClick && s.op >= 0.99); R.overlayInternoOpaco1EmMs = ff ? Math.round(ff.t - tClick) : null;
    const pIn = S.find(s => s.t >= tClick && s.n > 0 && s.op > 0.01), fIn = F.find(s => s.t >= tClick && s.op > 0.01);
    const pOut = S.find(s => s.t >= tCancel && (s.n === 0 || s.op < 0.99)), fOut = F.find(s => s.t >= tCancel && (s.nov === 0 || s.op < 0.99));
    R.sincronia = { entradaPaiMenosFrameMs: pIn && fIn ? Math.round(pIn.t - fIn.t) : null, saidaPaiMenosFrameMs: pOut && fOut ? Math.round(pOut.t - fOut.t) : null, saidaFrameInicioMs: fOut ? Math.round(fOut.t - tCancel) : null, saidaPaiInicioMs: pOut ? Math.round(pOut.t - tCancel) : null, frameRemovidoMs: (F.find(s => s.t >= tCancel && s.nov === 0) || {}).t ? Math.round(F.find(s => s.t >= tCancel && s.nov === 0).t - tCancel) : null };
    R.amostrasCruas = { abrir: S.filter(s => s.t >= tClick - 20 && s.t <= tClick + 260).map(s => [Math.round(s.t - tClick), s.n, s.op === undefined ? null : +s.op.toFixed(3)]), abrirFrame: F.filter(s => s.t >= tClick - 20 && s.t <= tClick + 260).map(s => [Math.round(s.t - tClick), s.nov, s.op === undefined ? null : +s.op.toFixed(3)]), fechar: S.filter(s => s.t >= tCancel - 20 && s.t <= tCancel + 260).map(s => [Math.round(s.t - tCancel), s.n, s.op === undefined ? null : +s.op.toFixed(3)]), fecharFrame: F.filter(s => s.t >= tCancel - 20 && s.t <= tCancel + 260).map(s => [Math.round(s.t - tCancel), s.nov, s.op === undefined ? null : +s.op.toFixed(3)]) };
    R.maxSombrasSimultaneas = Math.max(...S.filter(s => s.t >= tClick).map(s => s.n));
    R.mensagens = M.filter(m => m.t >= tClick - 50).map(m => ({ ms: Math.round(m.t - tClick), type: m.type, active: m.active, phase: m.phase, dur: m.dur, color: m.color }));
    // contorno
    const openSample = at(S, tClick + 400);
    const hole = parseClip(openSample && openSample.clip);
    if (hole) {
      const d = geo.dpr;
      const ed = { left: geo2.left - hole.l, top: geo2.top - hole.t, right: hole.r - geo2.right, bottom: hole.b - geo2.bottom }; // >=0: furo contem o iframe (sem sobreposicao)
      R.contorno = { furo: hole, iframe: geo2, folgaCssPx: Object.fromEntries(Object.entries(ed).map(([k, v]) => [k, +v.toFixed(3)])), folgaDevPx: Object.fromEntries(Object.entries(ed).map(([k, v]) => [k, +(v * d).toFixed(3)])), furoEmPixelInteiroDev: [hole.l, hole.t, hole.r, hole.b].every(v => Math.abs(v * d - Math.round(v * d)) < 0.01) };
    }
    R.luminancia = await luminancia(helper, baseBuf, openBuf, geo2, geo.dpr, c.vp);
  }
  R.aposCancelarLista = await page.evaluate(() => ({ sombras: document.querySelectorAll('.c2f-distributed-backdrop').length, modal: !!document.querySelector(':modal') }));

  // ---------- 3. Ctrl+K com foco no frame ----------
  try {
    await frame.evaluate(() => { document.body.setAttribute('tabindex', '-1'); document.body.focus(); });
    await frame.locator('body').press('Control+k');
    await sleep(450);
    R.paleta = await page.evaluate(() => { const p = document.getElementById('topbar-paleta'); return p ? { open: p.open, modal: p.matches(':modal') } : 'sem #topbar-paleta'; });
    await shot('paleta');
    await page.keyboard.press('Escape'); await sleep(500);
    R.paletaFechada = await page.evaluate(() => { const p = document.getElementById('topbar-paleta'); return { open: p && p.open, algumModal: !!document.querySelector(':modal'), sombras: document.querySelectorAll('.c2f-distributed-backdrop').length }; });
  } catch (e) { R.paleta = 'erro: ' + e.message.slice(0, 120); }

  // ---------- 2. tela de edicao: Excluir ([data-c2f-modal=delecao]) + Cancelar ----------
  const tNav = await page.evaluate(() => performance.timeOrigin + performance.now());
  await frame.locator('a[data-lista-acao="editar"]').first().click();
  for (let i = 0; i < 40; i++) { await sleep(250); const f = findFrame(page, /\/products\/edit\//); if (f) { try { await f.waitForLoadState('load', { timeout: 15000 }); frame = f; break; } catch (e) { } } }
  await sleep(2500);
  R.editar = { urlPai: page.url().replace(HOST, '') };
  {
    const S = await page.evaluate(() => window.__S);
    const nav = S.filter(s => s.t >= tNav);
    R.navegacao = { sombrasMax: Math.max(...nav.map(s => s.n)), loadingPaiMax: Math.max(...nav.map(s => s.load)), loadingPaiMs: nav.filter(s => s.load > 0).length ? Math.round(nav.filter(s => s.load > 0).slice(-1)[0].t - nav.find(s => s.load > 0).t) : 0 };
  }
  await frame.evaluate(FRAME_SAMPLER);
  R.overflowEdicao = await overflow();
  await shot('edicao');
  try {
    const ex = frame.locator('button.excluir[data-id="excluir"]').first();
    await ex.scrollIntoViewIfNeeded(); await sleep(300);
    const t0 = await page.evaluate(() => performance.timeOrigin + performance.now());
    await ex.click();
    await sleep(450);
    await shot('edicao-delecao-aberto');
    R.editar.aberto = { pai: await page.evaluate(() => [...document.querySelectorAll('.c2f-distributed-backdrop')].map(s => ({ op: getComputedStyle(s).opacity, bg: getComputedStyle(s).backgroundColor }))), modalFrame: await frame.evaluate(() => { const m = document.querySelector('[data-c2f-modal="delecao"]'); return { visivel: !m.classList.contains('hidden'), bg: getComputedStyle(m).backgroundColor }; }) };
    const t1 = await page.evaluate(() => performance.timeOrigin + performance.now());
    await frame.locator('[data-c2f-modal="delecao"] [data-c2f-modal-negar]').click();
    await sleep(600);
    const S = await page.evaluate(() => window.__S); const M = await page.evaluate(() => window.__M);
    const a = S.filter(s => s.t >= t0 && s.t < t1); const b = S.filter(s => s.t >= t1);
    R.editar.sombraAbertaMax = Math.max(...a.map(s => s.n)); R.editar.opAberta = (a.slice(-1)[0] || {}).op;
    const z = b.find(s => s.n === 0); R.editar.removidoEmMs = z ? Math.round(z.t - t1) : null;
    R.editar.fechar = [40, 80, 200, 400].map(ms => ({ ms, ...pick(at(S, t1 + ms), ['n', 'op', 'tr']) }));
    R.editar.mensagens = M.filter(m => m.t >= t0 - 50 && m.type === 'c2f:distributed:backdrop').map(m => ({ ms: Math.round(m.t - t0), active: m.active, phase: m.phase, dur: m.dur, color: m.color }));
    R.editar.modalFechado = await frame.evaluate(() => document.querySelector('[data-c2f-modal="delecao"]').classList.contains('hidden'));
    R.editar.final = await page.evaluate(() => ({ sombras: document.querySelectorAll('.c2f-distributed-backdrop').length, modal: !!document.querySelector(':modal') }));
    R.carregandoObservado = await frame.evaluate(() => window.__F.filter(s => /carregando/.test(s.tw)).length);
  } catch (e) { R.editar.erro = e.message.slice(0, 200); }

  // ---------- 4. M5 seletor de arquivos distribuido ----------
  try {
    const add = frame.locator('button._gestor-widgetImage-btn-add').first();
    await add.scrollIntoViewIfNeeded(); await sleep(300);
    const t0 = await page.evaluate(() => performance.timeOrigin + performance.now());
    await add.click();
    let ok = false; for (let i = 0; i < 20; i++) { await sleep(150); if (await page.evaluate(() => !!document.querySelector('.c2f-distributed-picker[open]'))) { ok = true; break; } }
    R.picker = { abriu: ok };
    if (ok) {
      await sleep(1200);
      R.picker.aberto = await page.evaluate(() => { const d = document.querySelector('.c2f-distributed-picker'); return { open: d.open, modal: d.matches(':modal'), titulo: d.querySelector('h2')?.textContent, sombras: document.querySelectorAll('.c2f-distributed-backdrop').length, transicao: getComputedStyle(d).transition.slice(0, 200) }; });
      await shot('picker-aberto');
      const t1 = await page.evaluate(() => performance.timeOrigin + performance.now());
      await page.locator('.c2f-distributed-picker > button.c2fc-botao').click();
      await sleep(600);
      const S = await page.evaluate(() => window.__S);
      const b = S.filter(s => s.t >= t1);
      R.picker.fechar = [16, 50, 100, 150, 200, 300].map(ms => ({ ms, ...pick(at(S, t1 + ms), ['pk', 'pkop', 'pkopen', 'modal', 'n']) }));
      const z = b.find(s => s.pk === 0); R.picker.removidoEmMs = z ? Math.round(z.t - t1) : null;
      R.picker.saidaAnimada = b.some(s => s.pk === 1 && s.pkopen === false && s.pkop > 0 && s.pkop < 1);
      R.picker.final = await page.evaluate(() => ({ pickers: document.querySelectorAll('.c2f-distributed-picker').length, foco: document.activeElement && (document.activeElement.matches('iframe[data-c2f-md-central]') ? 'iframe-central' : document.activeElement.tagName + '.' + document.activeElement.className), modal: !!document.querySelector(':modal'), sombras: document.querySelectorAll('.c2f-distributed-backdrop').length }));
    }
  } catch (e) { R.picker = Object.assign(R.picker || {}, { erro: e.message.slice(0, 200) }); }

  R.console = logs;
  await browser.close();
  return R;
}

(async () => {
  const want = process.argv.slice(2);
  const out = {};
  const file = path.join(DIR, 'evidencias-v1.json');
  if (want.length && fs.existsSync(file)) Object.assign(out, JSON.parse(fs.readFileSync(file, 'utf8')));
  for (const c of COMBOS.filter(c => !want.length || want.includes(c.tag))) {
    try { out[c.tag] = await runCombo(c); } catch (e) { out[c.tag] = { erro: String(e.stack || e).slice(0, 800) }; }
    console.log('==', c.tag, 'ok');
  }
  fs.writeFileSync(file, JSON.stringify(out, null, 1));
  console.log('salvo', file);
})();
