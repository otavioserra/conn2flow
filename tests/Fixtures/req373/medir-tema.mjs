// REQ-373: contraste das telas do piloto com os temas fictícios, no Gestor real sobre SQLite, com o medidor do Lab.
// node tests/Fixtures/req373/medir-tema.mjs <pasta temporária> <seed do lote> <contraste.mjs do Lab> [tema...]
// O nome deste arquivo não pode terminar em "contraste.mjs": o medidor abriria o Lab ao ser importado.
// Sai com 1 se um tema entregue falhar ou se `ficticio:marca-negativa` passar.
import fs from 'node:fs'; import path from 'node:path'; import { execFileSync, spawn } from 'node:child_process'; import { createRequire } from 'node:module';
import { fileURLToPath, pathToFileURL } from 'node:url'; import { DatabaseSync } from 'node:sqlite';
const { chromium } = createRequire(import.meta.url)('@playwright/test');
const [tmp, seed, medidor, ...pedidos] = process.argv.slice(2), { medir } = await import(pathToFileURL(path.resolve(medidor)).href);
const temas = pedidos.length ? pedidos : ['original', 'classic', 'ficticio:marca', 'ficticio:marca-negativa'];
const aqui = path.dirname(fileURLToPath(import.meta.url)), raiz = path.resolve(aqui, '../../..').replace(/\\/g, '/');
const host = `req373-c${process.pid}.invalid`, auth = `${raiz}/gestor/autenticacoes/${host}`, banco = `${tmp}/contraste.sqlite`, porta = 8300 + (process.pid % 500);
for (const f of ['', '-wal', '-shm']) fs.rmSync(banco + f, { force: true });
fs.copyFileSync(seed, banco); fs.mkdirSync(`${auth}/chaves/gestor`, { recursive: true });
fs.writeFileSync(`${auth}/.env`, `DB_CONNECTION=sqlite\nDB_DATABASE="${banco}"\nLANGUAGE_DEFAULT=pt-br\nLANGUAGES=pt-br,en\nOPENSSL_PASSWORD=req373\nUSUARIO_HASH_PASSWORD=req373\n`);
const db = new DatabaseSync(banco), css = (f) => fs.readFileSync(`${aqui}/${f}.css`, 'utf8');
for (const [id, nome] of [['marca', 'Marca Fictícia'], ['marca-negativa', 'Marca Fictícia (negativa)']]) {
  db.prepare("INSERT INTO themes (owner,id,name,contexts,css,status,project) VALUES ('ficticio',?,?,'admin',?,'A','ficticio')").run(id, nome, css(id));
  db.prepare("INSERT INTO themes_languages (owner,language,id,name,css,status,project) VALUES ('ficticio','pt-br',?,?,?,'A','ficticio')").run(id, nome, css(`${id}.pt-br`));
}
db.exec("INSERT INTO categorias (id_usuarios,id_modulos,nome,id,status,versao,data_criacao,data_modificacao) SELECT 1,id_modulos,'Exemplo','exemplo-req373','A',1,'2026-01-01','2026-01-01' FROM modulos LIMIT 1");
const env = { ADMIN_APPEARANCE_ENABLED: 'true' };
execFileSync('php', [`${aqui}/render.php`, raiz, host, 'dashboard/', JSON.stringify({ usuario: true, env })], { maxBuffer: 1e8 });
const preferir = (tema) => { db.exec("DELETE FROM usuarios_preferencias WHERE chave='admin_appearance'"); db.prepare("INSERT INTO usuarios_preferencias (id_usuarios,chave,valor) VALUES (1,'admin_appearance',?)").run(tema); };
const servidor = spawn('php', ['-S', `localhost:${porta}`, `${aqui}/servidor.php`], { env: { ...process.env, REQ373_HOST: host, REQ373_ENV: JSON.stringify(env) }, stdio: ['ignore', 'ignore', fs.openSync(`${tmp}/servidor.log`, 'w')] });
const saida = {}; let ruim = false; const b = await chromium.launch();
try {
  await new Promise((r) => setTimeout(r, 1500));
  for (const tema of temas) {
    preferir(tema); saida[tema] = [];
    for (const pagina of ['dashboard/', 'admin-categorias/', 'admin-categorias/editar/?id=exemplo-req373', 'perfil-usuario/#personalizacoes']) for (const viewport of [{ width: 1440, height: 900 }, { width: 393, height: 852 }]) {
      const c = await b.newContext({ viewport, reducedMotion: 'reduce', locale: 'pt-BR' }), g = await c.newPage(); await g.route(/gravatar\.com/, (r) => r.fulfill({ status: 404, body: '' }));
      await g.goto(`http://localhost:${porta}/${pagina}`, { waitUntil: 'load', timeout: 60000 }); await g.waitForLoadState('networkidle', { timeout: 15000 }).catch(() => {});
      await g.addStyleTag({ content: '*,*::before,*::after{transition:none!important;animation:none!important}' });
      const atributo = await g.evaluate(() => document.documentElement.getAttribute('data-c2f-appearance'));
      if (atributo !== tema) throw new Error(`${pagina}: atributo ${atributo} em vez de ${tema} (${g.url()})`);
      const r = await g.evaluate(medir); await g.click('[data-topbar-toggle="topbar-profile"]'); await g.waitForTimeout(80); const m = await g.evaluate(medir);
      await g.screenshot({ path: `${tmp}/c-${tema.replace(':', '-')}-${pagina.replace(/\W+/g, '-')}${viewport.width}.png` }); await c.close();
      const falhas = [...new Set([...r.falhas, ...m.falhas].map((f) => `${f.tipo} ${f.r} ${f.cor} em ${f.fundo} ${f.el}`))];
      saida[tema].push({ pagina, largura: viewport.width, texto: r.texto, controle: r.controle, indeterminado: r.indeterminado, minimo: r.minimo, falhas });
    }
    const n = saida[tema].reduce((s, x) => s + x.falhas.length, 0); if (tema !== 'original' && (n > 0) !== (tema === 'ficticio:marca-negativa')) ruim = true;
    console.log(`${tema}: ${n} ocorrências; ${saida[tema].map((x) => `${x.pagina.slice(0, 24)}@${x.largura} t${x.texto} c${x.controle} i${x.indeterminado} f${x.falhas.length}`).join(' | ')}`);
    const u = new Map(); for (const x of saida[tema]) for (const f of x.falhas) u.set(f, (u.get(f) || 0) + 1); for (const [f, k] of u) console.log(`   ${k}x ${f}`);
  }
} finally { await b.close(); servidor.kill(); db.close(); fs.rmSync(auth, { recursive: true, force: true }); }
fs.writeFileSync(`${tmp}/contraste.json`, JSON.stringify(saida, null, 1)); process.exitCode = ruim ? 1 : 0;
