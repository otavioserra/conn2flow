// Grade de Modelos + previa dual-pane no editor de paginas (sem aplicar/salvar)
const { abrir, DIR } = require('./lib.cjs');
const fs = require('fs');
const sleep = ms => new Promise(r => setTimeout(r, ms));
async function combo(w, h, reduce) {
  const tag = `${w}-${reduce ? 'reduce' : 'normal'}`;
  const { browser, page, logs } = await abrir('', 'cookies-local.txt', { width: w, height: h }, reduce);
  const R = { tag };
  await page.goto('https://conn2flow.local/admin-paginas/editar/?id=docs-whats-new-3.0&record_lang=en', { waitUntil: 'networkidle' }); await sleep(1500);
  await page.evaluate(() => { window.__cls = 0; window.__ls = []; window.__ifr = []; new PerformanceObserver(l => l.getEntries().forEach(e => { if (!e.hadRecentInput) { window.__cls += e.value; window.__ls.push(+e.value.toFixed(4)); } })).observe({ type: 'layout-shift', buffered: false }); const f = document.getElementById('iframe-visualizacao-pagina'); if (f) new MutationObserver(() => window.__ifr.push([performance.now() | 0, f.className, f.hasAttribute('srcdoc')])).observe(f, { attributes: true, attributeFilter: ['class', 'srcdoc'] }); R_url = location.href; });
  const aba = page.locator('a.c2fc-aba[data-tab="modelos"]');
  R.abaTexto = (await aba.textContent()).trim().slice(0, 30);
  await aba.click();
  // observa entrada escalonada
  const t0 = Date.now(); const amostras = [];
  for (let i = 0; i < 12; i++) { await sleep(80); amostras.push(await page.evaluate(() => [...document.querySelectorAll('.c2fc-modelo-cartao')].slice(0, 6).map(c => { const cs = getComputedStyle(c); return [+cs.opacity, cs.transform === 'none' ? 0 : cs.transform.slice(0, 40)]; }))); }
  await sleep(1500);
  R.entrada = { amostrasPrimeiras: amostras.slice(0, 5), n: await page.evaluate(() => document.querySelectorAll('.c2fc-modelo-cartao').length) };
  R.cartao = await page.evaluate(() => { const c = document.querySelector('.c2fc-modelo-cartao'); if (!c) return null; const cs = getComputedStyle(c); const capa = c.querySelector('.c2fc-modelo-capa'); const rc = capa && capa.getBoundingClientRect(); const tmp = document.createElement('i'); tmp.style.color = 'var(--c2fc-acao)'; document.body.appendChild(tmp); const acao = getComputedStyle(tmp).color; tmp.remove(); const imgs = [...document.querySelectorAll('.c2fc-modelo-capa')].slice(0, 8).map(x => { const r = x.getBoundingClientRect(); return +(r.width / r.height).toFixed(3); }); return { anim: cs.animationName, animDur: cs.animationDuration, animDelay: cs.animationDelay, trans: cs.transitionProperty.slice(0, 60) + ' ' + cs.transitionDuration, border: cs.borderColor, shadow: cs.boxShadow.slice(0, 80), acao, capa: rc && [Math.round(rc.width), Math.round(rc.height), +(rc.width / rc.height).toFixed(3)], razoes: imgs, delays: [...document.querySelectorAll('.c2fc-modelo-cartao')].slice(0, 5).map(x => getComputedStyle(x).animationDelay) }; });
  const card = page.locator('.c2fc-modelo-cartao').first();
  if (R.cartao) {
    await card.scrollIntoViewIfNeeded(); await page.mouse.move(2, 2); await sleep(400);
    R.repouso = await card.evaluate(c => { const cs = getComputedStyle(c); return { t: cs.transform, b: cs.borderColor, s: cs.boxShadow.slice(0, 80) }; });
    await card.hover(); await sleep(450);
    R.hover = await card.evaluate(c => { const cs = getComputedStyle(c); return { t: cs.transform, b: cs.borderColor, s: cs.boxShadow.slice(0, 80) }; });
    await page.screenshot({ path: `${DIR}/v2-modelos-${tag}-hover.png` });
    await page.mouse.move(2, 2); await sleep(300);
    await card.locator('a, button, [tabindex]').first().focus().catch(() => card.focus()); await sleep(450);
    R.foco = await card.evaluate(c => { const cs = getComputedStyle(c); return { t: cs.transform, b: cs.borderColor, s: cs.boxShadow.slice(0, 80), focusWithin: c.matches(':focus-within') }; });
  }
  await page.screenshot({ path: `${DIR}/v2-modelos-${tag}-grade.png` });
  R.cls = await page.evaluate(() => ({ url: location.href, total: window.__cls === undefined ? null : +window.__cls.toFixed(4), n: (window.__ls || []).length, valores: (window.__ls || []).slice(0, 8) }));
  // previa: o evento que dispara previewHtml é a troca para a aba de visualizacao
  await page.evaluate(() => { window.__ifr = []; });
  const abaPrev = page.locator('a.c2fc-aba[data-tab="visualizacao-pagina"]');
  await abaPrev.click().catch(() => {}); await sleep(100);
  const seq = []; for (let i = 0; i < 14; i++) { seq.push(await page.evaluate(() => { const f = document.getElementById('iframe-visualizacao-pagina'); const cs = f && getComputedStyle(f); return [f && f.classList.contains('c2fc-previa-troca'), cs && +cs.opacity, f && f.hasAttribute('srcdoc'), cs && cs.transitionDuration]; })); await sleep(120); }
  R.previa = { seq, mut: await page.evaluate(() => window.__ifr), srcdocLen: await page.evaluate(() => { const f = document.getElementById('iframe-visualizacao-pagina'); return f && (f.getAttribute('srcdoc') || '').length; }), temClasseAlgumaVez: seq.some(s => s[0]) };
  // forca nova previa pelo botao de atualizar, se houver (nao altera conteudo)
  R.botoesPrev = await page.evaluate(() => [...document.querySelectorAll('[id*=previa], [id*=preview], [class*=preview], [data-acao*=prev]')].slice(0, 6).map(e => e.id || e.className.toString().slice(0, 40)));
  await page.screenshot({ path: `${DIR}/v2-modelos-${tag}-previa.png` });
  R.overflowX = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
  R.console = logs.filter(l => !/investor-mdd|ERR_FAILED|allowfullscreen/.test(l.text || ''));
  fs.writeFileSync(`${DIR}/v2-modelos-${tag}.json`, JSON.stringify(R, null, 1));
  console.log(tag, JSON.stringify({ n: R.entrada.n, cart: R.cartao && { anim: R.cartao.anim, delays: R.cartao.delays, capa: R.cartao.capa, razoes: R.cartao.razoes }, rep: R.repouso, hov: R.hover, cls: R.cls, prev: R.previa.temClasseAlgumaVez, src: R.previa.srcdocLen, ov: R.overflowX, con: R.console }));
  await browser.close();
}
(async () => { for (const [w, h] of [[1280, 800], [390, 844]]) for (const red of [false, true]) await combo(w, h, red); })().catch(e => { console.error(e); process.exit(1); });
