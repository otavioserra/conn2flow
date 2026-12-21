// REQ-373: compara o layout próprio com topbar entre a base e o lote, servido pelo Gestor real sobre SQLite.
// node tests/Fixtures/req373/layout-alternativo.mjs <pasta temporária> <raiz da main> <seed da main> <raiz do lote> <seed do lote> [rótulo]
// Os seeds saem de `c2f demo:build-sqlite` de cada raiz. Só lê as raízes; grava em <pasta temporária> e numa pasta
// `req373-*.invalid` de autenticacoes/ (ignorada pelo Git), apagada no fim.
import fs from 'node:fs'; import path from 'node:path'; import { execFileSync } from 'node:child_process'; import { createRequire } from 'node:module';
import { fileURLToPath } from 'node:url';
import { compile } from '@tailwindcss/node'; import { Scanner } from '@tailwindcss/oxide'; import { DatabaseSync } from 'node:sqlite';
const { chromium } = createRequire(import.meta.url)('@playwright/test');
const [tmp, raizMain, seedMain, raizLote, seedLote, rotulo = 'lote'] = process.argv.slice(2);
const aqui = path.dirname(fileURLToPath(import.meta.url)), ler = (p) => fs.readFileSync(p, 'utf8');
const [layout, painel, autoral] = ['layout-alternativo.html', 'painel-alternativo.html', 'layout-alternativo.css'].map((f) => ler(`${aqui}/${f}`));
const topbarMain = ler(`${raizMain}/gestor/resources/pt-br/components/admin-topbar-tailwind/admin-topbar-tailwind.html`);
const jsMain = ler(`${raizMain}/gestor/assets/global/admin-topbar.js`);
// O CSS do projeto foi compilado com o HTML da main: é o que está gravado numa instalação que só atualiza o Core.
async function compilar(partes) {
  const c = await compile('@import "tailwindcss" source(none);', { base: path.resolve('.'), onDependency() {} });
  return c.build(new Scanner({}).scanFiles(partes.map((content) => ({ content, extension: 'html' }))));
}
const bundle = await compilar([layout, painel, topbarMain, jsMain]), soLayout = await compilar([layout]), soPagina = await compilar([painel]);

function servir(raiz, seed, comBundle, env) {
  const host = `req373-${process.pid}.invalid`, auth = `${raiz}/gestor/autenticacoes/${host}`, banco = `${tmp}/caso.sqlite`;
  for (const f of ['', '-wal', '-shm']) fs.rmSync(banco + f, { force: true });
  fs.copyFileSync(seed, banco); fs.mkdirSync(`${auth}/chaves/gestor`, { recursive: true });
  fs.writeFileSync(`${auth}/.env`, `DB_CONNECTION=sqlite\nDB_DATABASE="${banco}"\nLANGUAGE_DEFAULT=pt-br\nLANGUAGES=pt-br,en\nOPENSSL_PASSWORD=req373\nUSUARIO_HASH_PASSWORD=req373\n`);
  const db = new DatabaseSync(banco);
  db.prepare("INSERT INTO layouts (nome,id,language,html,css,css_precompiled,framework_css,status) VALUES ('Fictício','layout-ficticio-topbar','pt-br',?,?,?,'tailwindcss','A')").run(layout, autoral, comBundle ? '' : soLayout);
  db.prepare("INSERT INTO paginas (layout_id,nome,id,language,caminho,tipo,sem_permissao,html,css_precompiled,framework_css,status) VALUES ('layout-ficticio-topbar','Fictício','painel-ficticio','pt-br','painel-ficticio/','sistema',NULL,?,?,'tailwindcss','A')").run(painel, comBundle ? bundle : soPagina);
  db.close();
  try {
    return execFileSync('php', [`${aqui}/render.php`, raiz, host, 'painel-ficticio/', JSON.stringify({ usuario: true, env, gestor: comBundle ? { 'project-page-tailwind-bundles': ['painel-ficticio'] } : {} })], { encoding: 'utf8', maxBuffer: 1e8 });
  } finally { fs.rmSync(auth, { recursive: true, force: true }); }
}
const ativos = (h) => ({
  js: [...h.matchAll(/<script[^>]*\bsrc="([^"?]+)/g)].map((m) => m[1]), css: [...h.matchAll(/<link[^>]*stylesheet[^>]*href="([^"?]+)/g)].map((m) => m[1]),
  estilos: [...h.matchAll(/<style[^>]*>([\s\S]*?)<\/style>/g)].map((m) => m[1].length),
});
// Retrato: estilo calculado de cada elemento, em repouso e em foco; as classes trocadas pela REQ não entram na chave.
const retrato = () => [...document.querySelectorAll('body, body *')].filter((e) => !e.closest('script,style,[data-topbar-aparencia]')).map((e, i) => {
  const s = getComputedStyle(e), r = e.getBoundingClientRect(), o = {};
  for (const p of s) if (!p.startsWith('--')) o[p] = s.getPropertyValue(p);
  return { k: `${e.tagName}${e.id && !/^c2fc-/.test(e.id) ? '#' + e.id : ''}`, s: o, r: [r.x, r.y, r.width, r.height].map(Math.round).join() };
});
async function medir(b, raiz, html, vp) {
  const c = await b.newContext({ viewport: vp, reducedMotion: 'reduce', locale: 'pt-BR' }), g = await c.newPage(), erros = [], faltas = [];
  g.on('pageerror', (e) => erros.push(e.message));
  await g.route('**/*', (r) => {
    const u = new URL(r.request().url());
    if (u.pathname === '/painel-ficticio/') return r.fulfill({ contentType: 'text/html; charset=utf-8', body: html });
    const f = `${raiz}/gestor/assets${u.pathname}`;
    if (u.host === 'c2f.invalid' && fs.existsSync(f) && fs.statSync(f).isFile()) return r.fulfill({ path: f });
    faltas.push(u.pathname); return r.fulfill({ status: 404, body: '' });
  });
  await g.goto('https://c2f.invalid/painel-ficticio/', { waitUntil: 'load' }); await g.waitForTimeout(400);
  const parado = async () => { await g.waitForTimeout(300); return g.evaluate(retrato); }; // fim das transições
  const fases = { repouso: await g.evaluate(retrato) }, foto = await g.screenshot({ fullPage: true }), foco = [];
  for (let i = 0; i < 26; i++) { await g.keyboard.press('Tab'); foco.push(await g.evaluate(() => { const e = document.activeElement, s = getComputedStyle(e); return `${e.tagName}#${/^c2fc-/.test(e.id) ? '' : e.id} ${s.outlineStyle} ${s.outlineWidth} ${s.outlineColor} ${s.boxShadow}`; })); }
  await g.click('[data-topbar-toggle="topbar-profile"]'); fases.menu = await parado(); await g.keyboard.press('Escape');
  const menuFechou = await g.locator('#topbar-profile').isHidden(), focoVolta = await g.evaluate(() => document.activeElement.getAttribute('data-topbar-toggle'));
  await g.hover('[data-topbar-toggle="topbar-more"]'); fases.hover = await parado();
  const uso = await g.evaluate(() => {
    const $ = (s) => document.querySelector(s), antes = $('#preco').value; $('#preco').focus(); $('#preco').dispatchEvent(new Event('input', { bubbles: true }));
    return { selectsProjetoTrocados: document.querySelectorAll('main .c2fc-select-gatilho').length, selectsTopbarTrocados: document.querySelectorAll('header .c2fc-select-gatilho').length, abas: !!$('main [role=tablist]'), preco: [antes, $('#preco').value], envio: new URLSearchParams(new FormData($('#f'))).toString(),
      cursorBotao: getComputedStyle($('#abrir')).cursor, controles: !!window.c2fControles, dropdown: typeof window.jQuery?.fn?.dropdown, modal: getComputedStyle($('.ui.modal')).display };
  });
  await g.click('#abrir'); fases.dialogo = await parado(); await g.keyboard.press('Escape');
  uso.dialogoFechou = !(await g.$eval('#dlg', (d) => d.open)); await c.close();
  return { fases, foco, uso: { ...uso, menuFechou, focoVolta }, foto, erros, faltas: [...new Set(faltas)].sort() };
}
const b = await chromium.launch(), linhas = [];
const comparar = (x, y) => { let n = 0; const ex = {}; for (const f of Object.keys(x)) { if (x[f].length !== y[f].length) { n++; ex[`${f}: elementos ${x[f].length}/${y[f].length}`] = 1; } x[f].forEach((e, i) => { const z = y[f][i]; if (!z) return; for (const p in e.s) if (e.s[p] !== z.s[p]) { n++; const q = `${f} ${e.k} ${p}: ${e.s[p]} → ${z.s[p]}`; ex[q.slice(0, 170)] = 1; } if (e.r !== z.r) { n++; ex[`${f} ${e.k} caixa ${e.r} → ${z.r}`] = 1; } }); } return [n, Object.keys(ex)]; };
for (const comBundle of [true, false]) for (const flag of ['false', 'true']) {
  const hm = servir(raizMain, seedMain, comBundle, {}), hl = servir(raizLote, seedLote, comBundle, { ADMIN_APPEARANCE_ENABLED: flag });
  fs.writeFileSync(`${tmp}/${rotulo}-${comBundle}-${flag}.html`, hl); fs.writeFileSync(`${tmp}/main-${comBundle}.html`, hm);
  const [am, al] = [ativos(hm), ativos(hl)];
  for (const vp of [{ width: 1440, height: 900 }, { width: 393, height: 852 }]) {
    const m = await medir(b, raizMain, hm, vp), l = await medir(b, raizLote, hl, vp), [n, ex] = comparar(m.fases, l.fases);
    fs.writeFileSync(`${tmp}/${rotulo}-${comBundle}-${flag}-${vp.width}.png`, l.foto); fs.writeFileSync(`${tmp}/main-${comBundle}-${vp.width}.png`, m.foto);
    linhas.push({ bundle: comBundle, flag, largura: vp.width, difEstilo: n, exemplos: ex.slice(0, 12), fotoIgual: m.foto.equals(l.foto), focoIgual: JSON.stringify(m.foco) === JSON.stringify(l.foco), focoDif: m.foco.map((f, i) => (f === l.foco[i] ? null : `${f} → ${l.foco[i]}`)).filter(Boolean).slice(0, 3), usoIgual: JSON.stringify(m.uso) === JSON.stringify(l.uso), usoMain: m.uso, usoLote: l.uso, jsNovo: al.js.filter((x) => !am.js.includes(x)), cssNovo: al.css.filter((x) => !am.css.includes(x)), estilos: [am.estilos, al.estilos], erros: [m.erros, l.erros], faltas: l.faltas.filter((f) => !m.faltas.includes(f)) });
  }
}
await b.close(); fs.writeFileSync(`${tmp}/${rotulo}.json`, JSON.stringify(linhas, null, 1));
for (const l of linhas) console.log(`bundle ${l.bundle} flag ${l.flag} ${l.largura}px: estilos diferentes ${l.difEstilo}, foto igual ${l.fotoIgual}, foco igual ${l.focoIgual}, uso igual ${l.usoIgual}, JS novo [${l.jsNovo}], CSS novo [${l.cssNovo}]`);
process.exitCode = linhas.some((l) => l.difEstilo || !l.fotoIgual || !l.focoIgual || !l.usoIgual || l.jsNovo.length || l.cssNovo.length || l.erros[1].length) ? 1 : 0;
