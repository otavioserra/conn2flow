// A2: primeira troca de aba em /admin-comunicacao/
const { abrir, DIR } = require('./lib.cjs');
const fs = require('fs');
const sleep = ms => new Promise(r => setTimeout(r, ms));
async function combo(w, h, reduce) {
  const tag = `${w}-${reduce ? 'reduce' : 'normal'}`;
  const { browser, page, logs } = await abrir('', 'cookies-local.txt', { width: w, height: h }, reduce);
  const R = { tag };
  await page.goto('https://conn2flow.local/admin-comunicacao/', { waitUntil: 'networkidle' }); await sleep(900);
  R.antes = await page.evaluate(() => { const c = document.querySelector('[data-c2f-abas]'); const ts = [...c.querySelectorAll('.c2fc-aba, [role=tab]')].filter(t => t.closest('[data-c2f-abas]') === c); const i = c.querySelector('.c2fc-indicador-deslizante'); return { listaDisplay: getComputedStyle(c).display, n: ts.length, classes: ts.map(t => t.className.slice(0, 60)), todosC2fcAba: ts.every(t => t.classList.contains('c2fc-aba')), ind: !!i, indTag: i && i.tagName, vars: i && ['x', 'w'].map(k => i.style.getPropertyValue('--c2fc-ind-' + k)), seletor: !!document.querySelector('.c2fc-abas-seletor') && getComputedStyle(document.querySelector('.c2fc-abas-seletor')).display }; });
  if (R.antes.listaDisplay !== 'none') {
    const alvo = await page.evaluate(() => { const c = document.querySelector('[data-c2f-abas]'); const ts = [...c.querySelectorAll('.c2fc-aba, [role=tab]')].filter(t => t.offsetWidth > 0); const t = ts[1] || ts[ts.length - 1]; t.setAttribute('data-v2-alvo', '1'); return t.textContent.trim().slice(0, 25); });
    R.alvo = alvo;
    await page.click('[data-v2-alvo]'); await sleep(90);
    R.meio = await page.evaluate(() => { const i = document.querySelector('[data-c2f-abas] .c2fc-indicador-deslizante'); return i && { trans: getComputedStyle(i).transitionDuration + ' ' + getComputedStyle(i).transitionProperty.slice(0, 40), anims: i.getAnimations().map(a => a.transitionProperty + ':' + a.playState), transform: getComputedStyle(i).transform }; });
    await sleep(700);
    R.depois = await page.evaluate(() => { const c = document.querySelector('[data-c2f-abas]'); const ts = [...c.querySelectorAll('.c2fc-aba, [role=tab]')].filter(t => t.closest('[data-c2f-abas]') === c); const i = c.querySelector('.c2fc-indicador-deslizante'); const a = c.querySelector('[data-v2-alvo]'); const ri = i.getBoundingClientRect(), ra = a.getBoundingClientRect(); return { todosC2fcAba: ts.every(t => t.classList.contains('c2fc-aba')), semAba: ts.filter(t => !t.classList.contains('c2fc-aba')).map(t => t.className), ativo: a.getAttribute('aria-selected') || a.className.slice(0, 40), dx: +(ri.left - ra.left).toFixed(1), dw: +(ri.width - ra.width).toFixed(1), vars: ['x', 'w'].map(k => i.style.getPropertyValue('--c2fc-ind-' + k)), mesmoPai: i.parentElement === c, painelVisivel: [...document.querySelectorAll('[data-tab].tab, [role=tabpanel]')].filter(p => p.getBoundingClientRect().height > 0 && !p.hidden).length }; });
    await page.screenshot({ path: `${DIR}/v2-abas-${tag}.png` });
  } else {
    await page.click('.c2fc-abas-seletor button'); await sleep(350);
    const opc = page.locator('.c2fc-abas-seletor .c2fc-abas-opcao, .c2fc-abas-seletor [role=option]');
    R.opcoes = await opc.count();
    if (R.opcoes > 1) { R.alvo = (await opc.nth(1).textContent()).trim().slice(0, 25); await opc.nth(1).click(); await sleep(700); }
    R.depois = await page.evaluate(() => { const c = document.querySelector('[data-c2f-abas]'); const ts = [...c.querySelectorAll('.c2fc-aba, [role=tab]')]; return { todosC2fcAba: ts.every(t => t.classList.contains('c2fc-aba')), semAba: ts.filter(t => !t.classList.contains('c2fc-aba')).length, ativo: (ts.find(t => t.getAttribute('aria-selected') === 'true') || {}).textContent, trigger: document.querySelector('.c2fc-abas-seletor button').textContent.trim().slice(0, 30), overflowX: document.documentElement.scrollWidth - window.innerWidth }; });
    await page.screenshot({ path: `${DIR}/v2-abas-${tag}.png` });
  }
  R.overflowX = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
  R.console = logs.filter(l => !/investor-mdd|ERR_FAILED|allowfullscreen/.test(l.text || ''));
  fs.writeFileSync(`${DIR}/v2-abas-${tag}.json`, JSON.stringify(R, null, 1));
  console.log(tag, JSON.stringify({ antes: R.antes, alvo: R.alvo, meio: R.meio, depois: R.depois, ov: R.overflowX, con: R.console }));
  await browser.close();
}
(async () => { for (const [w, h] of [[1280, 800], [390, 844]]) for (const red of [false, true]) await combo(w, h, red); })().catch(e => { console.error(e); process.exit(1); });
