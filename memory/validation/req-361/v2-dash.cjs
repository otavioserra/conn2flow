// Uso: node v2-dash.cjs  -> v2-dash-<w>-<modo>.json
const { abrir, DIR } = require('./lib.cjs');
const fs = require('fs');
const sleep = ms => new Promise(r => setTimeout(r, ms));
const estado = () => { const g = document.getElementById('dashboard-widgets-grid'); return [...g.querySelectorAll('.dashboard-widget-card')].map(c => ({ id: c.dataset.widgetInstance, x: c.dataset.boardX, y: c.dataset.boardY, cols: c.dataset.widgetCols, h: c.style.height })); };
async function combo(w, h, reduce) {
  const tag = `${w}-${reduce ? 'reduce' : 'normal'}`;
  const { browser, page, logs } = await abrir('', 'cookies-local.txt', { width: w, height: h }, reduce);
  const R = { tag, passos: {} };
  await page.goto('https://conn2flow.local/dashboard/', { waitUntil: 'networkidle' }); await sleep(900);
  R.lsAntes = await page.evaluate(() => localStorage.getItem('dashboard_widgets_layout'));
  await page.click('#dashboard-tab-btn-widgets'); await sleep(400);
  R.antes = await page.evaluate(estado);
  R.modoLousa = await page.evaluate(() => document.getElementById('dashboard-widgets-grid').classList.contains('is-board'));
  R.editando0 = await page.evaluate(() => /Ativado/.test(document.getElementById('dashboard-edit-mode').textContent));
  if (!R.editando0) { await page.click('#dashboard-options > summary'); await page.click('#dashboard-edit-mode'); await sleep(500); await page.evaluate(() => { document.getElementById('dashboard-options').open = false; }); }
  R.editando = await page.evaluate(() => /Ativado/.test(document.getElementById('dashboard-edit-mode').textContent) || document.getElementById('dashboard-edit-mode').getAttribute('aria-checked') === 'true');
  const card0 = page.locator('.dashboard-widget-card').first();
  await card0.scrollIntoViewIfNeeded();
  // seleção por clique no título
  const t = card0.locator('.dashboard-widget-title').first();
  const box0 = await card0.boundingBox();
  await page.mouse.click(box0.x + box0.width / 2, box0.y + 40); await sleep(250);
  R.selecao = await page.evaluate(() => {
    const c = document.querySelector('.dashboard-widget-card.is-selected'); if (!c) return null;
    const tmp = document.createElement('i'); tmp.style.color = 'var(--c2fc-acao)'; document.body.appendChild(tmp); const acao = getComputedStyle(tmp).color; tmp.remove();
    const cs = getComputedStyle(c);
    const hs = [...c.querySelectorAll('.dashboard-widget-resize-handle, .dashboard-widget-edge-handle')];
    const clip = el => { const r = el.getBoundingClientRect(); let p = el.parentElement; const out = []; while (p && p !== document.documentElement) { const s = getComputedStyle(p); if (s.overflowX !== 'visible' || s.overflowY !== 'visible') { const q = p.getBoundingClientRect(); if (r.left < q.left - 1 || r.right > q.right + 1 || r.top < q.top - 1 || r.bottom > q.bottom + 1) out.push((p.id || p.className || p.tagName).toString().slice(0, 40)); } p = p.parentElement; } return out; };
    return { id: c.dataset.widgetInstance, outline: cs.outlineColor + ' ' + cs.outlineWidth + ' ' + cs.outlineStyle, boxShadow: cs.boxShadow.slice(0, 120), acao, handles: hs.length, resize: c.querySelectorAll('.dashboard-widget-resize-handle').length, edge: c.querySelectorAll('.dashboard-widget-edge-handle').length, corners: hs.map(x => x.dataset.corner || 'se'), visiveis: hs.filter(x => { const s = getComputedStyle(x); const r = x.getBoundingClientRect(); return s.display !== 'none' && s.visibility !== 'hidden' && +s.opacity > 0 && r.width > 0; }).length, cortadas: hs.map(x => [x.dataset.corner || 'se', clip(x)]).filter(a => a[1].length), tam: hs.map(x => { const r = x.getBoundingClientRect(); return Math.round(r.width) + 'x' + Math.round(r.height); }).slice(0, 3), rotateNoCard: c.querySelectorAll('.dashboard-widget-rotate-handle').length, board: { x: c.dataset.boardX, y: c.dataset.boardY } };
  });
  R.rotatePorCard = await page.evaluate(() => [...document.querySelectorAll('.dashboard-widget-card')].map(c => [c.dataset.widgetInstance.slice(0, 20), c.querySelectorAll('.dashboard-widget-rotate-handle').length]));
  await page.screenshot({ path: `${DIR}/v2-dash-${tag}-selecionado.png` });
  // arraste
  const handle = card0.locator('.dashboard-widget-drag-handle').first();
  R.dragHandle = await handle.count();
  if (R.dragHandle) {
    await page.evaluate(() => { window.__lt = []; try { new PerformanceObserver(l => l.getEntries().forEach(e => window.__lt.push(Math.round(e.duration)))).observe({ type: 'longtask', buffered: false }); } catch (e) { window.__lt = 'x'; } });
    const hb = await handle.boundingBox(); const sx = hb.x + hb.width / 2, sy = hb.y + hb.height / 2;
    await page.mouse.move(sx, sy); await page.mouse.down();
    const amostras = [];
    const amostra = async (rot) => amostras.push(await page.evaluate((rot) => {
      const c = document.querySelector('.dashboard-widget-card.is-dragging'); const gs = [...document.querySelectorAll('.dashboard-board-guide')];
      const g = gs[0]; const gcs = g && getComputedStyle(g); const ccs = c && getComputedStyle(c, '::after');
      const vis = gs.filter(x => !x.hidden);
      return { rot, dragging: !!c, geo: c && c.getAttribute('data-geometry'), tabular: c && getComputedStyle(c, '::after').fontVariantNumeric, guias: gs.length, guiasVisiveis: vis.length, larg: vis.map(x => { const r = x.getBoundingClientRect(); return Math.round(Math.min(r.width, r.height) * 10) / 10; }), transGuia: g && gcs.transitionDuration + '/' + gcs.transitionProperty.slice(0, 40), transSelo: ccs && ccs.transitionDuration, x: c && c.dataset.boardX, ghost: !!document.querySelector('.dashboard-board-ghost') };
    }, rot));
    for (let i = 1; i <= 30; i++) { await page.mouse.move(sx + i * 12, sy + i * 3, { steps: 1 }); if (i % 6 === 0) await amostra('dx' + i * 12); }
    let achou = null;
    for (let i = 0; i < 80 && !achou; i++) { await page.mouse.move(sx + 10 + i * 4, sy + 60); const n = await page.evaluate(() => [...document.querySelectorAll('.dashboard-board-guide')].filter(x => !x.hidden).length); if (n) achou = i; }
    if (achou === null) for (let i = 0; i < 100 && !achou; i++) { await page.mouse.move(sx + 5, sy + 20 + i * 3); const n = await page.evaluate(() => [...document.querySelectorAll('.dashboard-board-guide')].filter(x => !x.hidden).length); if (n) achou = i; }
    await amostra('varredura-guia'); R.guiaEncontradaEm = achou;
    await page.screenshot({ path: `${DIR}/v2-dash-${tag}-arraste.png` });
    await page.keyboard.down('Alt'); await page.mouse.move(sx + 10, sy + 61, { steps: 3 }); await amostra('alt'); await page.keyboard.up('Alt');
    await page.mouse.move(sx + 5, sy + 2); await page.mouse.up(); await sleep(150);
    R.amostras = amostras;
    R.posSolto = await page.evaluate(() => ({ geo: document.querySelectorAll('[data-geometry]').length, guias: document.querySelectorAll('.dashboard-board-guide').length, ghost: document.querySelectorAll('.dashboard-board-ghost').length, dragging: document.querySelectorAll('.is-dragging').length, lt: window.__lt }));
    await sleep(600);
  }
  // teclado
  await page.keyboard.press('Escape'); await sleep(150);
  R.escDesmarca = await page.evaluate(() => document.querySelectorAll('.dashboard-widget-card.is-selected').length === 0);
  await page.evaluate(() => { document.activeElement && document.activeElement.blur && document.activeElement.blur(); });
  const antesTab = await page.evaluate(estado);
  await page.evaluate(() => document.getElementById('dashboard-options').querySelector('summary').focus());
  let chegou = null;
  for (let i = 0; i < 80; i++) { await page.keyboard.press('Tab'); const on = await page.evaluate(() => { const a = document.activeElement; return a && a.classList.contains('dashboard-widget-card') ? a.dataset.widgetInstance : null; }); if (on) { chegou = { i, id: on }; if (i < 2) { await page.keyboard.press('Tab'); const o2 = await page.evaluate(() => { const a = document.activeElement; return a && a.classList.contains('dashboard-widget-card') ? a.dataset.widgetInstance : null; }); R.tabPrimeiro = chegou.id; if (o2) chegou = { i: i + 1, id: o2 }; } break; } }
  R.tabAteCard = chegou;
  if (chegou) {
    R.selPorFoco = await page.evaluate(() => !!document.querySelector('.dashboard-widget-card.is-selected'));
    chegou.id = await page.evaluate(() => { const c = [...document.querySelectorAll('.dashboard-widget-card')].pop(); c.focus({ preventScroll: true }); return c.dataset.widgetInstance; }); await sleep(200);
    const c = page.locator(`.dashboard-widget-card[data-widget-instance="${chegou.id}"]`);
    const p0 = await c.evaluate(e => [e.dataset.boardX, e.dataset.boardY]);
    await page.keyboard.press('ArrowLeft'); await page.keyboard.press('ArrowDown'); await sleep(100);
    R.setaSelo = await c.evaluate(e => e.getAttribute('data-geometry'));
    const p1 = await c.evaluate(e => [e.dataset.boardX, e.dataset.boardY]);
    await page.keyboard.press('ArrowRight'); await page.keyboard.press('ArrowUp'); await sleep(100);
    const p2 = await c.evaluate(e => [e.dataset.boardX, e.dataset.boardY]);
    R.setas = { p0, p1, p2 }; await sleep(700);
    // Ctrl+K e Esc
    await page.keyboard.press('Control+k'); await sleep(500);
    R.paletaAberta = await page.evaluate(() => [...document.querySelectorAll('dialog[open], [aria-modal="true"]')].filter(e => e.getBoundingClientRect().width > 0).map(e => e.tagName + '#' + e.id + '.' + String(e.className).slice(0, 30)));
    await page.keyboard.press('Escape'); await sleep(300);
    R.selecaoAposEscComPaleta = await page.evaluate(() => document.querySelectorAll('.dashboard-widget-card.is-selected').length);
    R.paletaFechou = await page.evaluate(() => [...document.querySelectorAll('dialog[open], [aria-modal="true"]')].filter(e => e.getBoundingClientRect().width > 0).length === 0);
    await page.evaluate((id) => document.querySelector(`.dashboard-widget-card[data-widget-instance="${id}"]`).focus(), chegou.id); await sleep(150);
    await page.keyboard.press('Escape'); await sleep(200);
    R.escSemPaletaDesmarca = await page.evaluate(() => document.querySelectorAll('.dashboard-widget-card.is-selected').length === 0);
    R.modaisFantasma = await page.evaluate(() => [...document.querySelectorAll('dialog[open], [aria-modal="true"]:not([hidden]):not(.hidden)')].map(e => e.id || e.getAttribute('role')));
    // diagnostico (so no DOM da pagina): sem os aria-modal fantasma, Esc desmarca e com paleta nao?
    await page.evaluate(() => { document.querySelectorAll('[aria-modal="true"]').forEach(e => { if (e.getBoundingClientRect().width === 0 || getComputedStyle(e).display === 'none' || e.closest('.hidden')) e.setAttribute('data-vfantasma', '1'), e.removeAttribute('aria-modal'); }); });
    await page.evaluate((id) => document.querySelector(`.dashboard-widget-card[data-widget-instance="${id}"]`).focus(), chegou.id); await sleep(150);
    R.diagSelecionado = await page.evaluate(() => document.querySelectorAll('.dashboard-widget-card.is-selected').length);
    await page.keyboard.press('Escape'); await sleep(200);
    R.diagEscSemFantasmaDesmarca = await page.evaluate(() => document.querySelectorAll('.dashboard-widget-card.is-selected').length === 0);
    await page.evaluate((id) => document.querySelector(`.dashboard-widget-card[data-widget-instance="${id}"]`).focus(), chegou.id); await sleep(150);
    await page.keyboard.press('Control+k'); await sleep(500);
    R.diagPaleta = await page.evaluate(() => [...document.querySelectorAll('dialog[open], [aria-modal="true"]:not([hidden]):not(.hidden)')].length);
    await page.keyboard.press('Escape'); await sleep(300);
    R.diagEscComPaletaMantem = await page.evaluate(() => document.querySelectorAll('.dashboard-widget-card.is-selected').length);
  }
  // restaurar edição ao estado inicial
  if (!R.editando0) { await page.click('#dashboard-options > summary'); await page.click('#dashboard-edit-mode'); await sleep(400); await page.evaluate(() => { document.getElementById('dashboard-options').open = false; }); }
  await sleep(800);
  R.depois = await page.evaluate(estado);
  R.restaurado = JSON.stringify(R.antes.map(a => [a.id, a.x, a.y, a.cols, a.h])) === JSON.stringify(R.depois.map(a => [a.id, a.x, a.y, a.cols, a.h]));
  R.lsDepois = await page.evaluate(() => { const v = localStorage.getItem('dashboard_widgets_layout'); return v && v.slice(0, 200); });
  await page.reload({ waitUntil: 'networkidle' }); await sleep(800); await page.click('#dashboard-tab-btn-widgets').catch(() => {}); await sleep(400);
  R.depoisReload = await page.evaluate(estado);
  R.restauradoReload = JSON.stringify(R.antes.map(a => [a.id, a.x, a.y])) === JSON.stringify(R.depoisReload.map(a => [a.id, a.x, a.y]));
  R.overflowX = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
  R.console = logs.filter(l => !/investor-mdd|ERR_FAILED|allowfullscreen/.test(l.text || l.url));
  R.consoleRuido = logs.length - R.console.length;
  fs.writeFileSync(`${DIR}/v2-dash-${tag}.json`, JSON.stringify(R, null, 1));
  console.log(tag, JSON.stringify({ sel: R.selecao && { out: R.selecao.outline, acao: R.selecao.acao, h: R.selecao.handles, vis: R.selecao.visiveis, cort: R.selecao.cortadas }, rest: R.restaurado, rl: R.restauradoReload, tab: R.tabAteCard, setas: R.setas, esc: R.escDesmarca, diag: [R.diagEscSemFantasmaDesmarca, R.diagPaleta, R.diagEscComPaletaMantem], alt: R.amostras && R.amostras.slice(-2).map(a=>a.guiasVisiveis), ctrlk: [R.paletaAberta, R.selecaoAposEscComPaleta], lt: R.posSolto && R.posSolto.lt }));
  await browser.close();
}
(async () => {
  const [w, h, red] = process.argv.slice(2);
  if (w) return combo(+w, +h, red === '1');
  for (const red of [false, true]) await combo(1280, 800, red);
  for (const red of [false, true]) await combo(390, 844, red);
})().catch(e => { console.error(e); process.exit(1); });
