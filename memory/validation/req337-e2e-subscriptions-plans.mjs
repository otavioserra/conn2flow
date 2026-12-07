// REQ-337 / BATCH-346 — E2E real no painel distribuído de planos do dev.snapphoton.com.
//
// O admin do Dev abre /subscriptions-plans/, que é servido pelo Central beta.conn2flow.com num iframe;
// cada consulta do módulo volta assinada para o banco snapphoton_dev. Antes da REQ-337, o INSERT/UPDATE
// com `css_compiled` de 16 KB ou mais estourava o PCRE e caía no banco do Central (conn2flow_beta).
//
// Uso (a partir da raiz do conn2flow):
//   ./c2f auth:cookie --project=snapphoton-dev-inspecao
//   node memory/validation/req337-e2e-subscriptions-plans.mjs temp/agent-cookies.txt <pasta-de-saida> [editar|criar|tudo]
// A conferência no banco (versão, updated_at, pagamentos e zero linhas novas no conn2flow_beta) é feita
// por SELECT na VPS antes e depois; ver BATCH-346.
import { chromium } from 'playwright';
import fs from 'node:fs';
import path from 'node:path';

const [jar, saida = '.', modo = 'tudo'] = process.argv.slice(2);
if (!jar) throw new Error('informe o cookie jar do auth:cookie');
fs.mkdirSync(saida, { recursive: true });

const cookies = fs.readFileSync(jar, 'utf8').split(/\r?\n/)
  .filter(l => l && (!l.startsWith('#') || l.startsWith('#HttpOnly_')))
  .map(l => l.replace(/^#HttpOnly_/, '').split('\t')).filter(p => p.length >= 7)
  .map(([domain, , caminho, secure, , name, value]) => ({ name, value, domain: domain.replace(/^\./, ''), path: caminho,
    secure: secure === 'TRUE', httpOnly: true, sameSite: 'Lax' }));

const BASE = 'https://dev.snapphoton.com/subscriptions-plans/';
const SLUG_TESTE = 'e2e-req337-plano-grande';
const resultado = { inicio: new Date().toISOString(), passos: [] };

const browser = await chromium.launch();
const ctx = await browser.newContext({ viewport: { width: 1440, height: 1000 } });
await ctx.addCookies(cookies);
const page = await ctx.newPage();
const erros = [];
page.on('pageerror', e => erros.push(String(e)));
page.on('dialog', d => d.accept());
const respostas = [];
page.on('response', r => { if (r.url().includes('/_distributed/run/') && r.request().method() === 'POST') respostas.push({ status: r.status(), url: r.url().replace(/run\/[a-f0-9]{64}/, 'run/<ctx>') }); });

const iframe = async () => {
  for (let i = 0; i < 40; i++) {
    const f = page.frames().find(x => x.url().includes('beta.conn2flow.com/_distributed/run/'));
    if (f) return f;
    await page.waitForTimeout(250);
  }
  throw new Error('iframe do Central não apareceu');
};
const semCtx = u => u.replace(/run\/[a-f0-9]{64}/, 'run/<ctx>');

async function listar(nome) {
  await page.goto(BASE, { waitUntil: 'networkidle', timeout: 60000 });
  const f = await iframe();
  await f.waitForSelector('table', { timeout: 30000 });
  const linhas = await f.evaluate(() => [...document.querySelectorAll('table tbody tr')].map(tr => tr.innerText.replace(/\s+/g, ' ').trim()));
  await page.screenshot({ path: path.join(saida, nome + '.png') });
  return linhas;
}

async function enviar(f, rotulo, botao = '#_gestor-interface-edit-button') {
  const antes = respostas.length;
  await f.locator(botao).click();
  await page.waitForTimeout(8000);
  const g = await iframe();
  const alerta = await g.evaluate(() => [...document.querySelectorAll('.ui.message, [role="alert"], .alerta, .toast, .c2f-alert')]
    .map(e => e.innerText.trim()).filter(Boolean).slice(0, 5));
  resultado.passos.push({ passo: rotulo, posts: respostas.slice(antes), url_depois: semCtx(g.url()), alertas: alerta });
  await page.screenshot({ path: path.join(saida, rotulo + '.png') });
  return g;
}

if (modo === 'editar' || modo === 'tudo') {
  // 1. Editar e salvar o Plano Essencial sem mudar nada: o UPDATE leva o css_compiled de ~16 KB.
  await page.goto(BASE, { waitUntil: 'networkidle', timeout: 60000 });
  let f = await iframe();
  await f.locator('a[href*="editar/?id=snapphoton-academico"]').first().click();
  await page.waitForTimeout(6000);
  f = await iframe();
  const css = await f.evaluate(() => (document.querySelector('textarea[name="css_compiled"]') || {}).value?.length || 0);
  resultado.passos.push({ passo: 'abrir-edicao', url: semCtx(f.url()), css_compiled_bytes: css });
  await enviar(f, 'salvar-plano-essencial');
  resultado.listagem_apos_editar = await listar('listagem-apos-editar');
}

if (modo === 'criar' || modo === 'tudo') {
  // 2. Criar um plano de teste com css_compiled acima de 50 KB.
  await page.goto(BASE + 'adicionar/', { waitUntil: 'networkidle', timeout: 60000 });
  let f = await iframe();
  await f.waitForSelector('#sp-name', { timeout: 30000 });
  const bloco = '.e2e-req337-a:where(.x){color:rgb(1 2 3)} /* comentário */ .content-\\[\\\'\\\'\\]::before{content:\'\'}\n'
    + '.font-\\[\\"Inter\\"\\]{font-family:"Inter",sans-serif} @media (min-width:768px){.md\\:p-4{padding:1rem}}\n';
  const cssGrande = bloco.repeat(Math.ceil(60 * 1024 / bloco.length));
  await f.fill('#sp-name', 'E2E REQ-337 plano grande');
  const slug = f.locator('#sp-id_slug');
  if (await slug.count()) await slug.first().fill(SLUG_TESTE);
  await f.evaluate(css => {
    const t = document.querySelector('textarea[name="css_compiled"]');
    t.value = css;
    t.dispatchEvent(new Event('input', { bubbles: true }));
    t.dispatchEvent(new Event('change', { bubbles: true }));
    const d = document.querySelector('textarea[name="description"]');
    if (d) d.value = 'Plano fictício do E2E da REQ-337 (css_compiled > 50 KB). Pode ser removido.';
  }, cssGrande);
  resultado.passos.push({ passo: 'preencher-plano-grande', css_compiled_bytes_enviado: Buffer.byteLength(cssGrande) });
  await enviar(f, 'criar-plano-grande', '#_gestor-interface-insert-button');
  resultado.listagem_apos_criar = await listar('listagem-apos-criar');
}

if (modo === 'grande' || modo === 'tudo') {
  // 3. O servidor recompila css_compiled a partir do HTML. Para o UPDATE levar literais acima de 50 KB, o
  // plano de teste recebe HTML com classes Tailwind e CSS autoral grandes, pelos editores CodeMirror.
  await page.goto(BASE, { waitUntil: 'networkidle', timeout: 60000 });
  let f = await iframe();
  await f.locator(`a[href*="editar/?id=${SLUG_TESTE}"]`).first().click();
  await page.waitForTimeout(6000);
  f = await iframe();
  const cartoes = Array.from({ length: 180 }, (_, i) => `<div class="rounded-2xl bg-slate-${(i % 9 + 1) * 100} p-${i % 12} md:grid-cols-${i % 6 + 1} text-[${12 + i % 20}px] shadow-lg hover:scale-105"><h3 class="font-['Inter'] text-xl">Cartão ${i} d'água "aspas"</h3><p>Texto com \\barra e 'aspas' ${'x'.repeat(120)}</p></div>`).join('\n');
  const autoral = Array.from({ length: 700 }, (_, i) => `/* regra ${i} */ .e2e-req337-${i}:where(.a){content:'${i}\\'';color:rgb(${i % 255} 2 3)}`).join('\n');
  const aplicado = await f.evaluate(({ html, css }) => {
    const r = {};
    for (const el of document.querySelectorAll('.CodeMirror')) {
      const cm = el.CodeMirror;
      const nome = cm && cm.getTextArea && cm.getTextArea() ? cm.getTextArea().name : '';
      if (nome === 'html') { cm.setValue(html); r.html = html.length; }
      if (nome === 'css') { cm.setValue(css); r.css = css.length; }
    }
    for (const [nome, valor] of [['html', html], ['css', css]]) {
      const t = document.querySelector(`textarea[name="${nome}"]`);
      if (t && !r[nome]) { t.value = valor; r[nome] = valor.length + ' (textarea)'; }
    }
    return r;
  }, { html: cartoes, css: autoral });
  resultado.passos.push({ passo: 'preencher-html-css-grandes', aplicado, html_bytes: Buffer.byteLength(cartoes), css_bytes: Buffer.byteLength(autoral) });
  await enviar(f, 'salvar-plano-grande');
  resultado.listagem_apos_grande = await listar('listagem-apos-grande');
}

resultado.erros_console = erros;
resultado.fim = new Date().toISOString();
fs.writeFileSync(path.join(saida, 'resultado.json'), JSON.stringify(resultado, null, 2));
console.log(JSON.stringify(resultado, null, 2));
await browser.close();
