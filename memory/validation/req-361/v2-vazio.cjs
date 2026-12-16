// Empty states na listagem /modulos/ (interface-listar-tailwind)
const { abrir, DIR } = require('./lib.cjs');
const fs = require('fs');
const sleep = ms => new Promise(r => setTimeout(r, ms));
const snap = () => { const c = document.querySelector('[data-c2f-listar] .c2fc-vazio, .c2fc-vazio'); const p = document.querySelector('[data-lista-mensagem]'); const tr = c && c.querySelectorAll('svg .c2fc-vazio-traco'); const cs = tr && tr[0] && getComputedStyle(tr[0]); const vis = c && getComputedStyle(c).visibility; return { cena: !!c, cls: c && c.className, dataCena: c && c.getAttribute('data-cena'), visibility: vis, tracos: tr ? tr.length : 0, animName: cs && cs.animationName, animDur: cs && cs.animationDuration, dashoffset: cs && cs.strokeDashoffset, anims: tr && tr[0] ? tr[0].getAnimations().map(a => a.animationName + ':' + a.playState) : [], msg: p && p.textContent.trim().slice(0, 80), role: p && p.getAttribute('role'), msgVisivel: p && p.getBoundingClientRect().height > 0, pOculto: p && getComputedStyle(p).display }; };
async function combo(w, h, reduce) {
  const tag = `${w}-${reduce ? 'reduce' : 'normal'}`;
  const { browser, page, logs } = await abrir('', 'cookies-local.txt', { width: w, height: h }, reduce);
  const R = { tag };
  await page.goto('https://conn2flow.local/modulos/', { waitUntil: 'networkidle' }); await sleep(600);
  R.inicial = await page.evaluate(snap);
  R.linhas0 = await page.evaluate(() => document.querySelectorAll('[data-lista-linhas] tr').length);
  const busca = page.locator('[data-lista-busca]');
  await busca.fill('zzxq' + Math.random().toString(36).slice(2, 8)); await sleep(1500);
  R.busca = await page.evaluate(snap);
  R.dataCenaSvg = await page.evaluate(() => { const s = document.querySelector('.c2fc-vazio svg'); return s && { ariaHidden: s.getAttribute('aria-hidden'), w: s.getBoundingClientRect().width }; });
  await page.screenshot({ path: `${DIR}/v2-vazio-${tag}-busca-vazia.png` });
  // animacao no início (nova cena): recarrega para pegar frames? medir tamanhos de traço
  R.linhasBusca = await page.evaluate(() => document.querySelectorAll('[data-lista-linhas] tr').length);
  // carregamento lento: atrasa a próxima resposta de dados
  await page.route(/modulos\/?(\?|$)|ajax|lista/, async route => { if (route.request().method() === 'POST') await new Promise(r => setTimeout(r, 1800)); route.continue(); });
  await busca.fill(''); await sleep(450);
  R.carregando = await page.evaluate(() => { const snapx = (() => { const c = document.querySelector('.c2fc-vazio'); return c ? { vis: getComputedStyle(c).visibility, rect: c.getBoundingClientRect().height } : null; })(); const p = document.querySelector('[data-lista-mensagem]'); return { cena: snapx, msg: p.textContent.trim() }; });
  await sleep(2600);
  R.limpa = await page.evaluate(snap);
  R.linhasLimpa = await page.evaluate(() => document.querySelectorAll('[data-lista-linhas] tr').length);
  await page.screenshot({ path: `${DIR}/v2-vazio-${tag}-limpa.png` });
  R.overflowX = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
  R.console = logs.filter(l => !/investor-mdd|ERR_FAILED|allowfullscreen/.test(l.text || ''));
  fs.writeFileSync(`${DIR}/v2-vazio-${tag}.json`, JSON.stringify(R, null, 1));
  console.log(tag, JSON.stringify({ ini: R.inicial.cena, busca: [R.busca.cls, R.busca.tracos, R.busca.animName, R.busca.anims, R.busca.dashoffset, R.busca.msg, R.busca.role], carr: R.carregando, limpa: R.limpa.cena, l: [R.linhas0, R.linhasLimpa], ov: R.overflowX, con: R.console }));
  await browser.close();
}
(async () => { for (const [w, h] of [[1280, 800], [390, 844]]) for (const red of [false, true]) await combo(w, h, red); })().catch(e => { console.error(e); process.exit(1); });
