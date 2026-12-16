// Restaura o layout original da Lousa: reaplica x,y originais no JSON salvo (mesma rota que a UI usa) e confere.
const { abrir } = require('./lib.cjs');
const sleep = ms => new Promise(r => setTimeout(r, ms));
const ORDEM = ['widget-1791317489743-xix48ox8wxj', 'req244-pages-index', 'req244-galleries', 'req244-cookie-consent', 'widget-1791325715486-yv9uwpd270o', 'widget-1791454536319-gwwyebvjxur', 'widget-1791454554245-ajoa39hdgti'];
const POS = { 'widget-1791317489743-xix48ox8wxj': [0, 0], 'req244-pages-index': [6, 35], 'req244-galleries': [0, 70], 'widget-1791325715486-yv9uwpd270o': [0, 119], 'req244-cookie-consent': [0, 152], 'widget-1791454536319-gwwyebvjxur': [4, 152], 'widget-1791454554245-ajoa39hdgti': [5, 161] };
(async () => {
  const { browser, page } = await abrir('', 'cookies-local.txt', { width: 1280, height: 800 }, false);
  await page.goto('https://conn2flow.local/dashboard/', { waitUntil: 'networkidle' }); await sleep(800);
  await page.click('#dashboard-tab-btn-widgets'); await sleep(300);
  await page.click('#dashboard-options > summary'); await page.click('#dashboard-edit-mode'); await sleep(500);
  await page.evaluate(() => { const c = [...document.querySelectorAll('.dashboard-widget-card')].pop(); c.focus({ preventScroll: true }); }); await sleep(200);
  await page.keyboard.press('ArrowDown'); await sleep(100); await page.keyboard.press('ArrowUp'); await sleep(1200);
  const r = await page.evaluate(async ({ ORDEM, POS }) => {
    const raw = JSON.parse(localStorage.getItem('dashboard_widgets_layout')); const arr = raw.value;
    const antes = arr.map(w => [w.instance_id, w.x, w.y, w.width, w.height_px]);
    arr.forEach(w => { if (POS[w.instance_id]) { w.x = POS[w.instance_id][0]; w.y = POS[w.instance_id][1]; } });
    arr.sort((a, b) => ORDEM.indexOf(a.instance_id) - ORDEM.indexOf(b.instance_id));
    localStorage.setItem('dashboard_widgets_layout', JSON.stringify({ value: arr, expires: Date.now() + 43200 * 60000 }));
    const params = new URLSearchParams({ opcao: 'inicio', ajax: 'sim', ajaxOpcao: 'salvar-preferencias', chave: 'dashboard_widgets_layout', valor: JSON.stringify(arr) });
    const res = await fetch('/dashboard/', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: params.toString() });
    return { antes, status: res.status, txt: (await res.text()).slice(0, 80) };
  }, { ORDEM, POS });
  console.log(JSON.stringify(r));
  await page.reload({ waitUntil: 'networkidle' }); await sleep(900); await page.click('#dashboard-tab-btn-widgets'); await sleep(300);
  const fim = await page.evaluate(() => [...document.querySelectorAll('.dashboard-widget-card')].map(c => [c.dataset.widgetInstance, +c.dataset.boardX, +c.dataset.boardY, c.dataset.widgetCols, c.style.height]));
  console.log(JSON.stringify(fim), fim.every(f => POS[f[0]][0] === f[1] && POS[f[0]][1] === f[2]));
  await browser.close();
})();
