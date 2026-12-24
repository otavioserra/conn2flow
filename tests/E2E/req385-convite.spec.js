// REQ-385 (BATCH-395): convite por link no navegador real, contra a instalação descartável do Core
// (`tests/Fixtures/CadastroHttpIsolado.php`). Não usa Lab nem rede externa.
//   npx playwright test tests/E2E/req385-convite.spec.js
// `C2F_E2E_CAPTURAS=<pasta>` grava as capturas; o campo do link sai sempre mascarado.
import { spawn } from 'node:child_process';
import { createHash, X509Certificate } from 'node:crypto';
import { mkdirSync } from 'node:fs';
import http from 'node:http';
import https from 'node:https';
import { createInterface } from 'node:readline';
import { chromium, expect, test } from '@playwright/test';

const CAPTURAS = process.env.C2F_E2E_CAPTURAS || '';
const SENHA = 'SenhaForteReq385!';
let php;
let linhas;
let app;
let proxy;
let navegador;
let sequencia = 0;

const lerLinha = () => linhas.next().then((r) => JSON.parse(r.value));

test.describe.configure({ mode: 'serial' });
test.setTimeout(90_000);
test.use({ actionTimeout: 15_000 });

test.beforeAll(async () => {
  if (CAPTURAS) mkdirSync(CAPTURAS, { recursive: true });
  php = spawn(process.env.C2F_PHP || 'php', ['tests/Fixtures/CadastroHttpIsoladoServir.php'], { stdio: ['pipe', 'pipe', 'inherit'] });
  linhas = createInterface({ input: php.stdout })[Symbol.asyncIterator]();
  app = await lerLinha();

  proxy = https.createServer({ cert: app.cert, key: app.key }, (pedido, resposta) => {
    // Cada contexto do navegador é uma pessoa com IP próprio.
    const ip = pedido.headers['x-ip-teste'] || '203.0.113.1';
    const ida = http.request({ host: '127.0.0.1', port: app.porta, path: pedido.url, method: pedido.method,
      headers: { ...pedido.headers, host: app.host, 'x-forwarded-for': ip } }, (volta) => {
      resposta.writeHead(volta.statusCode, volta.headers);
      volta.pipe(resposta);
    });
    ida.on('error', () => resposta.destroy());
    pedido.pipe(ida);
  });
  await new Promise((resolve) => proxy.listen(0, '127.0.0.1', resolve));
  // O certificado do proxy é aceito pela chave, já no primeiro aperto de mão. Com `ignoreHTTPSErrors` o Chromium recusa e
  // refaz cada conexão, e essas tentativas podem se esgotar (ERR_TOO_MANY_RETRIES).
  const chave = createHash('sha256').update(new X509Certificate(app.cert).publicKey.export({ type: 'spki', format: 'der' })).digest('base64');
  navegador = await chromium.launch({ args: [`--host-resolver-rules=MAP ${app.host} 127.0.0.1:${proxy.address().port}, MAP * ~NOTFOUND`,
    `--ignore-certificate-errors-spki-list=${chave}`] });
});

test.afterAll(async () => {
  // A instalação sai primeiro: o Chromium pode levar mais de 30 s para fechar com a máquina ocupada.
  test.setTimeout(120_000);
  proxy?.close();
  if (php) {
    php.stdin.end('fim\n');
    await new Promise((resolve) => php.once('exit', resolve));
  }
  await navegador?.close();
});

async function pessoa(largura) {
  sequencia += 1;
  const contexto = await navegador.newContext({ baseURL: `https://${app.host}/`,
    viewport: { width: largura, height: 900 }, extraHTTPHeaders: { 'x-ip-teste': `198.51.100.${sequencia}` },
    permissions: ['clipboard-read', 'clipboard-write'] });
  const pagina = await contexto.newPage();
  const registro = { pedidos: [], problemas: [] };
  // `request` inclui o que a CSP bloqueia antes de sair.
  pagina.on('request', (r) => registro.pedidos.push(r.url()));
  pagina.on('console', (m) => { if (['error', 'warning'].includes(m.type())) registro.problemas.push(m.text() + ' ' + (m.location().url || '')); });
  pagina.setDefaultTimeout(15_000);
  pagina.on('pageerror', (e) => registro.problemas.push(String(e)));
  return { contexto, pagina, registro };
}

const externos = (registro) => registro.pedidos.filter((u) => !u.startsWith('data:') && !u.startsWith('blob:') && new URL(u).host !== app.host);

async function capturar(pagina, nome, opcoes = {}) {
  if (CAPTURAS) await pagina.screenshot({ path: `${CAPTURAS}/${nome}.png`, animations: 'disabled', mask: [pagina.locator('#signup-invite-url')], ...opcoes });
}

async function semTransbordo(pagina) {
  expect(await pagina.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth)).toBeLessThanOrEqual(0);
}

async function painel(largura, idioma) {
  const p = await pessoa(largura);
  const prefixo = idioma === 'en' ? 'en/' : '';
  await p.pagina.goto('signin/');
  await p.pagina.fill('#_gestor-form-logar input[name="usuario"]', 'admin');
  await p.pagina.fill('#_gestor-form-logar input[name="senha"]', app.senha);
  await Promise.all([p.pagina.waitForURL((u) => !u.pathname.endsWith('signin/')), p.pagina.locator('#_gestor-form-logar button[type="submit"]').click()]);
  await p.pagina.goto(`${prefixo}admin-environment/`);
  await p.pagina.waitForLoadState('networkidle');
  const aba = p.pagina.locator('.admin-environment-tab[data-tab="usuario"]');
  if (await aba.isVisible()) await aba.click();
  else {
    // No celular as abas viram um seletor.
    await p.pagina.locator('.c2fc-abas-gatilho').click();
    await p.pagina.locator('.c2fc-abas-opcao[data-c2f-abas-opcao="usuario"]').click();
  }
  await expect(p.pagina.locator('#signup-invite')).toBeVisible();
  return p;
}

/** Gera (ou troca) pelo painel; devolve o link lido do campo. */
async function gerar(pagina, nomeCaptura) {
  await pagina.locator('#signup-invite-generate').click();
  const confirmacao = pagina.locator('.c2fc-overlay[data-c2fc-dialogo="confirmar"]');
  await expect(confirmacao).toBeVisible();
  if (nomeCaptura) await capturar(pagina, `${nomeCaptura}-previa`);
  await confirmacao.locator('[data-c2fc-ok]').click();
  const senha = pagina.locator('#signup-invite-reauth');
  const link = pagina.locator('#signup-invite-url');
  await expect(pagina.locator('#signup-invite-reauth[open], #signup-invite-result:not([hidden])')).toBeVisible();
  if (await senha.isVisible()) {
    await expect(pagina.locator('#signup-invite-password')).toBeFocused();
    if (nomeCaptura) await capturar(pagina, `${nomeCaptura}-senha`);
    await pagina.fill('#signup-invite-password', app.senha);
    await senha.locator('[data-convite-confirmar]').click();
  }
  await expect(link).toBeVisible();
  await expect(link).toBeFocused();
  return link.inputValue();
}

async function contar() {
  php.stdin.write('contar\n');
  return lerLinha();
}

async function preencher(pagina, nome) {
  const email = `${nome}@example.invalid`;
  await pagina.fill('#c2f-nome', `${nome} Teste`);
  await pagina.fill('#c2f-email', email);
  await pagina.fill('#c2f-email-2', email);
  await pagina.fill('#c2f-senha', SENHA);
  await pagina.fill('#c2f-senha-2', SENHA);
}

for (const { idioma, largura } of [{ idioma: 'pt-br', largura: 1280 }, { idioma: 'en', largura: 393 }, { idioma: 'pt-br', largura: 393 }, { idioma: 'en', largura: 1280 }]) {
  test(`${idioma} ${largura}px: link, URL limpa, formulário, conta criada e link inválido`, async () => {
    const marca = `${idioma}-${largura}`;
    const prefixo = idioma === 'en' ? 'en/' : '';
    const admin = await painel(largura, idioma);
    const link = await gerar(admin.pagina, `painel-${marca}`);
    expect(link).toMatch(new RegExp(`^https://${app.host}/${idioma}/signup-invite/#c=[A-Za-z0-9_-]{43}$`));
    const segredo = link.split('#c=')[1];
    await admin.pagina.locator('#signup-invite-copy').click();
    await expect(admin.pagina.locator('#signup-invite-copy-status')).toHaveText(idioma === 'en' ? 'Link copied.' : 'Link copiado.');
    expect(await admin.pagina.evaluate(() => navigator.clipboard.readText())).toBe(link);
    await semTransbordo(admin.pagina);
    await admin.pagina.locator('#signup-invite').scrollIntoViewIfNeeded();
    await capturar(admin.pagina, `painel-${marca}-gerado`);
    // O 403 é o pedido de senha (REAUTH_REQUIRED); fora dele o console fica limpo.
    expect(admin.registro.problemas.filter((t) => !/status of 403/.test(t))).toEqual([]);
    expect(externos(admin.registro).filter((u) => u.includes('segredo') || u.includes(segredo))).toEqual([]);

    const visita = await pessoa(largura);
    const antes = await contar();
    const troca = visita.pagina.waitForRequest((r) => r.method() === 'POST' && r.url().includes('signup-invite/'));
    await visita.pagina.goto(link);
    const pedido = await troca;
    // No instante do POST a URL já está limpa e o segredo só vai no corpo.
    expect(pedido.url()).not.toContain(segredo);
    expect(pedido.headers().referer || '').not.toContain(segredo);
    await expect(visita.pagina.locator('#_gestor-form-signup')).toBeVisible();
    const limpa = new RegExp(`^https://${app.host}/((pt-br|en)/)?signup-invite/$`);
    expect(visita.pagina.url()).toMatch(limpa);
    // Link reaberto na mesma sessão, com o formulário já na tela: a URL volta a ficar limpa.
    await visita.pagina.goto('dashboard/').catch(() => {});
    const retroca = visita.pagina.waitForResponse((r) => r.request().method() === 'POST' && r.url().includes('signup-invite/'));
    await visita.pagina.goto(link);
    expect((await retroca).status()).toBe(200);
    await expect(visita.pagina.locator('#_gestor-form-signup')).toBeVisible();
    await expect(visita.pagina).toHaveURL(limpa);
    await visita.pagina.waitForLoadState('networkidle');
    expect(externos(visita.registro)).toEqual([]);
    expect(await visita.pagina.evaluate((s) => [document.documentElement.outerHTML, JSON.stringify(localStorage), JSON.stringify(sessionStorage),
      JSON.stringify(window.dataLayer || null)].some((t) => t.includes(s)), segredo)).toBe(false);
    await semTransbordo(visita.pagina);
    await capturar(visita.pagina, `convite-${marca}-formulario`, { fullPage: true });

    const nome = `pessoa${idioma.replace('-', '')}${largura}`;
    await preencher(visita.pagina, nome);
    expect(visita.registro.problemas).toEqual([]);
    await Promise.all([visita.pagina.waitForURL(/dashboard\/$/), visita.pagina.locator('#_gestor-form-signup button[type="submit"]').click()]);
    const depois = await contar();
    expect(depois.usuarios - antes.usuarios).toBe(1);
    // O painel de destino fica fora deste lote: o avatar dele consulta o Gravatar (bloqueado neste teste).
    await capturar(visita.pagina, `convite-${marca}-conta-criada`);

    const ruim = await pessoa(largura);
    await ruim.pagina.goto(`${prefixo}signup-invite/#c=${'A'.repeat(43)}`);
    const aviso = ruim.pagina.locator('[data-convite-estado="invalido"]');
    await expect(aviso).toBeVisible();
    await expect(aviso.locator('h2')).toBeFocused();
    await expect(aviso.locator('h2')).toHaveText(idioma === 'en' ? 'Invitation not valid' : 'Convite não válido');
    expect(ruim.pagina.url()).toBe(`https://${app.host}/${prefixo}signup-invite/`);
    await expect(ruim.pagina.locator('#_gestor-form-signup')).toHaveCount(0);
    expect(externos(ruim.registro)).toEqual([]);
    await semTransbordo(ruim.pagina);
    await capturar(ruim.pagina, `convite-${marca}-invalido`, { fullPage: true });
    // A recusa é um 403 esperado; o navegador o anota no console. Nada além disso.
    expect(ruim.registro.problemas.filter((t) => !/status of 403/.test(t))).toEqual([]);

    // Teclado: revogar pela tela; o formulário aberto antes deixa de valer.
    const aberta = await pessoa(largura);
    await aberta.pagina.goto(link);
    await expect(aberta.pagina.locator('#_gestor-form-signup')).toBeVisible();
    await admin.pagina.locator('#signup-invite-revoke').focus();
    await admin.pagina.keyboard.press('Enter');
    const confirmacao = admin.pagina.locator('.c2fc-overlay[data-c2fc-dialogo="confirmar"]');
    await expect(confirmacao).toBeVisible();
    await capturar(admin.pagina, `painel-${marca}-revogar`);
    await confirmacao.locator('[data-c2fc-ok]').click();
    await expect(admin.pagina.locator('#signup-invite-state')).toHaveText(idioma === 'en' ? 'Revoked' : 'Revogado');
    await expect(admin.pagina.locator('#signup-invite-result')).toBeHidden();
    await preencher(aberta.pagina, `tarde${idioma.replace('-', '')}${largura}`);
    const antesTarde = await contar();
    await Promise.all([aberta.pagina.waitForLoadState('load'), aberta.pagina.locator('#_gestor-form-signup button[type="submit"]').click()]);
    await expect(aberta.pagina.locator('[data-convite-estado="invalido"]')).toBeVisible();
    expect((await contar()).usuarios).toBe(antesTarde.usuarios);

    await Promise.all([admin, visita, ruim, aberta].map((p) => p.contexto.close()));
  });
}

test('sem JavaScript a página orienta e não mostra formulário', async () => {
  const contexto = await navegador.newContext({ javaScriptEnabled: false, baseURL: `https://${app.host}/`,
    viewport: { width: 393, height: 800 } });
  const pagina = await contexto.newPage();
  await pagina.goto('signup-invite/');
  await expect(pagina.locator('noscript p')).toBeVisible();
  await expect(pagina.locator('noscript p')).toContainText('ative o JavaScript');
  await expect(pagina.locator('#_gestor-form-signup')).toHaveCount(0);
  await capturar(pagina, 'convite-pt-br-393-sem-javascript');
  await contexto.close();
});

// Fica por último: depende de o servidor remover a célula `convite-conectado` para quem não está conectado.
for (const { idioma, largura } of [{ idioma: 'pt-br', largura: 1280 }, { idioma: 'en', largura: 393 }]) {
  test(`${idioma} ${largura}px: aviso de conta conectada só para quem está conectado`, async () => {
    const prefixo = idioma === 'en' ? 'en/' : '';
    const titulo = idioma === 'en' ? 'An account is already signed in' : 'Já há uma conta conectada';
    const anonimo = await pessoa(largura);
    await anonimo.pagina.goto(`${prefixo}signup-invite/`);
    await expect(anonimo.pagina.locator('[data-convite-estado="invalido"]')).toBeVisible();
    await expect(anonimo.pagina.getByText(titulo)).toHaveCount(0);

    const conectada = await painel(largura, idioma);
    await conectada.pagina.goto(`${prefixo}signup-invite/`);
    await expect(conectada.pagina.getByText(titulo)).toBeVisible();
    await expect(conectada.pagina.locator('main a[href$="signout/"]')).toBeVisible();
    await expect(conectada.pagina.locator('main a[href$="dashboard/"]')).toBeVisible();
    await expect(conectada.pagina.locator('#_gestor-form-signup')).toHaveCount(0);
    await semTransbordo(conectada.pagina);
    await capturar(conectada.pagina, `convite-${idioma}-${largura}-conectada`, { fullPage: true });
    await Promise.all([anonimo, conectada].map((p) => p.contexto.close()));
  });
}
