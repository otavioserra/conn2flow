// REQ-378 (BATCH-388): segredos do Ambiente no navegador real, contra a instalação descartável do Core
// (`tests/Fixtures/SegredosHttpIsoladoServir.php`). Segredos sintéticos, SMTP e provedores falsos; sem Lab nem rede.
//   npx playwright test tests/E2E/req378-segredos.spec.js
// `C2F_E2E_CAPTURAS=<pasta>` grava as capturas.
import { spawn } from 'node:child_process';
import { createHash, X509Certificate } from 'node:crypto';
import { mkdirSync } from 'node:fs';
import http from 'node:http';
import https from 'node:https';
import { createInterface } from 'node:readline';
import { chromium, expect, test } from '@playwright/test';

const CAPTURAS = process.env.C2F_E2E_CAPTURAS || '';
const CAMPOS = {
  email_pass: ['EMAIL_PASS', 'email'], turnstile_secret_key: ['TURNSTILE_SECRET_KEY', 'usuario'],
  usuario_recaptcha_server: ['USUARIO_RECAPTCHA_SERVER', 'usuario'], usuario_recaptcha_v2_server: ['USUARIO_RECAPTCHA_V2_SERVER', 'usuario'],
  oauth_google_client_secret: ['OAUTH_GOOGLE_CLIENT_SECRET', 'usuario'],
  oauth_meta_app_secret: ['OAUTH_META_APP_SECRET', 'usuario'],
};
let php;
let linhas;
let app;
let proxy;
let navegador;
let sequencia = 0;

const lerLinha = () => linhas.next().then((r) => JSON.parse(r.value));
const comando = (texto) => { php.stdin.write(`${texto}\n`); return lerLinha(); };

test.describe.configure({ mode: 'serial' });
test.setTimeout(150_000);

test.beforeAll(async () => {
  if (CAPTURAS) mkdirSync(CAPTURAS, { recursive: true });
  php = spawn(process.env.C2F_PHP || 'php', ['tests/Fixtures/SegredosHttpIsoladoServir.php'], { stdio: ['pipe', 'pipe', 'inherit'] });
  linhas = createInterface({ input: php.stdout })[Symbol.asyncIterator]();
  app = await lerLinha();
  proxy = https.createServer({ cert: app.cert, key: app.key }, (pedido, resposta) => {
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
  // refaz cada conexão; sair do painel com imagens na fila esgota essas tentativas (ERR_TOO_MANY_RETRIES).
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

/** Pessoa nova (sessão nova, portanto sem autorização provisória) já no Ambiente. */
async function painel(largura, idioma) {
  sequencia += 1;
  const contexto = await navegador.newContext({ baseURL: `https://${app.host}/`,
    viewport: { width: largura, height: 900 }, extraHTTPHeaders: { 'x-ip-teste': `198.51.100.${sequencia}` } });
  const pagina = await contexto.newPage();
  pagina.setDefaultTimeout(15_000);
  const registro = { corpos: [], console: [], erros: [], urls: [], envios: [] };
  pagina.on('console', (m) => registro.console.push(`${m.type()} ${m.text()}`));
  pagina.on('pageerror', (e) => registro.erros.push(String(e)));
  pagina.on('request', (r) => {
    registro.urls.push(r.url());
    if (r.method() === 'POST' && r.url().includes('admin-environment')) registro.envios.push(new URLSearchParams(r.postData() || ''));
  });
  pagina.on('response', async (r) => {
    if (new URL(r.url()).host !== app.host || !r.url().includes('admin-environment')) return;
    registro.corpos.push(await r.text().catch(() => ''));
  });
  // Scripts dos CAPTCHAs: substitutos locais que devolvem um token.
  await pagina.route('https://challenges.cloudflare.com/**', (r) => r.fulfill({ contentType: 'application/javascript',
    body: 'window.turnstile={render:function(e,o){setTimeout(function(){o.callback("tok")},50);return "w"},remove:function(){}};' }));
  await pagina.route('https://www.google.com/recaptcha/**', (r) => r.fulfill({ contentType: 'application/javascript',
    body: 'window.grecaptcha={ready:function(f){f()},execute:function(){return Promise.resolve("tok")},render:function(e,o){setTimeout(function(){o.callback("tok")},50)}};if(window.onRecaptchaV2Load)setTimeout(window.onRecaptchaV2Load,0);' }));

  await pagina.goto('signin/');
  await pagina.fill('#_gestor-form-logar input[name="usuario"]', 'admin');
  await pagina.fill('#_gestor-form-logar input[name="senha"]', app.senha);
  await Promise.all([pagina.waitForURL((u) => !u.pathname.endsWith('signin/')), pagina.locator('#_gestor-form-logar button[type="submit"]').click()]);
  await pagina.goto(`${idioma === 'en' ? 'en/' : ''}admin-environment/`);
  await pagina.waitForLoadState('networkidle');
  return { contexto, pagina, registro };
}

async function aba(pagina, nome) {
  const botao = pagina.locator(`.admin-environment-tab[data-tab="${nome}"]`);
  if (await botao.isVisible()) await botao.click();
  else {
    await pagina.locator('.c2fc-abas-gatilho').click();
    await pagina.locator(`.c2fc-abas-opcao[data-c2f-abas-opcao="${nome}"]`).click();
  }
}

async function capturar(pagina, nome, alvo) {
  if (!CAPTURAS) return;
  if (alvo) await pagina.locator(alvo).evaluate((e) => e.scrollIntoView({ block: 'center' }));
  await pagina.screenshot({ path: `${CAPTURAS}/${nome}.png`, animations: 'disabled' });
}

async function semTransbordo(pagina) {
  expect(await pagina.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth)).toBeLessThanOrEqual(0);
}

const bloco = (pagina, id) => pagina.locator('[data-segredo]').filter({ has: pagina.locator(`#${id}`) });
const selo = (pagina, id) => bloco(pagina, id).locator('[data-segredo-selo]');
const mensagem = (pagina) => pagina.locator('#status-message');
const janela = (pagina) => pagina.locator('#signup-invite-reauth');

async function confirmarSenha(pagina, senha) {
  await expect(janela(pagina)).toBeVisible();
  await expect(pagina.locator('#signup-invite-password')).toBeFocused();
  await pagina.fill('#signup-invite-password', senha);
  await pagina.keyboard.press('Enter');
}

/** Nada de `valores` no DOM, nas respostas, no console, no armazenamento, nas URLs ou no histórico. */
async function semSegredo(p, valores) {
  const estado = await p.pagina.evaluate(() => [document.documentElement.outerHTML, JSON.stringify(localStorage),
    JSON.stringify(sessionStorage), document.cookie, location.href, JSON.stringify(history.state),
    [...document.querySelectorAll('input, textarea')].map((e) => e.value).join('\n')].join('\n'));
  const tudo = [estado, ...p.registro.corpos, ...p.registro.console, ...p.registro.urls].join('\n');
  for (const valor of valores) expect(tudo.includes(valor), `vazou ${valor.slice(0, 30)}`).toBe(false);
}

const ROTULOS = {
  'pt-br': { configurado: 'Configurado', ausente: 'Não configurado', pendente: 'Será limpo ao salvar', smtp: /para onde vão os e-mails/,
    mudanca: /alterando um segredo/, errada: /Senha incorreta/, semPermissao: /não tem permissão/, obrigatorio: /diferentes dos salvos/, autofill: /preenchimento automático/,
    resumo: 'Confira antes de salvar:', porta: 'Porta SMTP', efeito: 'Todos os e-mails do site, inclusive os de redefinição de senha, passam por este servidor.', continuar: 'Deseja continuar?', cancelado: 'Mudança cancelada. Nada foi salvo.' },
  en: { configurado: 'Configured', ausente: 'Not configured', pendente: 'Will be cleared on save', smtp: /where e-mails go/,
    mudanca: /changing a secret/, errada: /Incorrect password/, semPermissao: /not allowed/, obrigatorio: /differ from the saved/, autofill: /Autofill was ignored/,
    resumo: 'Check before saving:', porta: 'SMTP port', efeito: 'Every e-mail from the site, including password resets, goes through this server.', continuar: 'Do you want to continue?', cancelado: 'Change cancelled. Nothing was saved.' },
};

for (const { idioma, largura } of [{ idioma: 'pt-br', largura: 1280 }, { idioma: 'en', largura: 393 }, { idioma: 'pt-br', largura: 393 }, { idioma: 'en', largura: 1280 }]) {
  test(`${idioma} ${largura}px: ausência, manter, autofill, trocar, limpar, desfazer, senha errada`, async () => {
    const t = ROTULOS[idioma];
    const marca = `${idioma}-${largura}`;
    await comando('restaurar');
    const p = await painel(largura, idioma);
    const { pagina } = p;
    const gravados = Object.values(app.segredos);

    for (const [id, [, nomeAba]] of Object.entries(CAMPOS)) {
      await expect(pagina.locator(`#${id}`)).toHaveValue('');
      await expect(pagina.locator(`#${id}`)).toHaveAttribute('autocomplete', 'new-password');
      await expect(selo(pagina, id)).toHaveText(t.configurado);
      expect(await pagina.locator(`#${id}`).getAttribute('value'), nomeAba).toBe('');
    }
    expect(await pagina.locator('[id^="auth_api_method"], [id^="auth_api_2fa"]').count()).toBe(0);
    await semSegredo(p, gravados);
    for (const nome of ['usuario', 'email', 'api']) {
      await aba(pagina, nome);
      await semTransbordo(pagina);
      await capturar(pagina, `ambiente-${marca}-${nome}`, nome === 'email' ? '#email_pass' : nome === 'usuario' ? '#turnstile_secret_key, #captcha_provider >> nth=0' : '#form-api');
    }

    // Manter + preenchimento automático simulado: salvar sem mexer não toca segredo nem pede senha.
    for (const id of Object.keys(CAMPOS)) {
      await pagina.locator(`#${id}`).evaluate((e) => {
        Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value').set.call(e, 'autofill-do-navegador');
        e.dispatchEvent(new Event('input', { bubbles: true }));
        e.dispatchEvent(new Event('change', { bubbles: true }));
      });
    }
    await aba(pagina, 'email');
    await expect(pagina.locator('#email_pass-nota')).toHaveText(t.autofill);
    p.registro.envios.length = 0;
    await pagina.locator('#btn-salvar').click();
    await expect(mensagem(pagina)).toHaveClass(/sucesso/);
    await expect(janela(pagina)).toBeHidden();
    for (const id of Object.keys(CAMPOS)) expect(p.registro.envios[0].has(id), id).toBe(false);
    let estado = await comando('env');
    for (const [chave, valor] of Object.entries(app.segredos)) expect(estado.env[chave]).toBe(valor);

    // Trocar: digitado, senha errada, senha certa; o mesmo pedido é repetido.
    const novo = `SEG-SINT-novo-${marca}`;
    await aba(pagina, 'usuario');
    // Segredo visível nesta instalação (Google ativo); o do Turnstile fica oculto com o CAPTCHA desligado.
    await pagina.locator('#oauth_google_client_secret').click();
    await pagina.keyboard.type(novo);
    p.registro.envios.length = 0;
    await pagina.locator('#btn-salvar').click();
    await expect(pagina.locator('#signup-invite-reauth-reason')).toHaveText(t.mudanca);
    await semTransbordo(pagina);
    await capturar(pagina, `ambiente-${marca}-senha`);
    await confirmarSenha(pagina, 'errada');
    await expect(pagina.locator('#signup-invite-reauth-error')).toHaveText(t.errada);
    await expect(pagina.locator('#oauth_google_client_secret')).toHaveValue(novo);
    await confirmarSenha(pagina, app.senha);
    await expect(mensagem(pagina)).toHaveClass(/sucesso/);
    await expect(pagina.locator('#oauth_google_client_secret')).toHaveValue('');
    await expect(selo(pagina, 'oauth_google_client_secret')).toHaveText(t.configurado);
    expect(p.registro.envios.map((e) => e.get('oauth_google_client_secret'))).toEqual([novo, novo, novo]);
    estado = await comando('env');
    expect(estado.env.OAUTH_GOOGLE_CLIENT_SECRET).toBe(novo);
    expect(estado.env.EMAIL_PASS).toBe(app.segredos.EMAIL_PASS);
    await semSegredo(p, [...gravados, novo, app.senha]);
    expect(estado.logs.includes(novo)).toBe(false);

    // Limpar pelo teclado, desfazer e limpar de novo.
    const limpar = bloco(pagina, 'oauth_google_client_secret').locator('[data-segredo-limpar]');
    const confirmacao = pagina.locator('.c2fc-overlay[data-c2fc-dialogo="confirmar"]:not(.c2fc-overlay-saindo)');
    await limpar.focus();
    await pagina.keyboard.press('Enter');
    await expect(confirmacao).toBeVisible();
    await capturar(pagina, `ambiente-${marca}-limpar-confirmacao`);
    await confirmacao.locator('[data-c2fc-ok]').click();
    await expect(selo(pagina, 'oauth_google_client_secret')).toHaveText(t.pendente);
    await expect(pagina.locator('#oauth_google_client_secret')).toBeDisabled();
    await expect(limpar).toBeFocused();
    await semTransbordo(pagina);
    await capturar(pagina, `ambiente-${marca}-limpar-pendente`, '#oauth_google_client_secret');
    await pagina.keyboard.press('Enter');
    await expect(selo(pagina, 'oauth_google_client_secret')).toHaveText(t.configurado);
    await expect(pagina.locator('#oauth_google_client_secret')).toBeEnabled();
    await limpar.click();
    await confirmacao.locator('[data-c2fc-ok]').click();
    await pagina.locator('#btn-salvar').click();
    await expect(selo(pagina, 'oauth_google_client_secret')).toHaveText(t.ausente);
    await expect(limpar).toBeHidden();
    estado = await comando('env');
    expect(estado.env.OAUTH_GOOGLE_CLIENT_SECRET).toBe('');
    expect(estado.env.EMAIL_PASS).toBe(app.segredos.EMAIL_PASS);
    expect(p.registro.erros).toEqual([]);
    await p.contexto.close();
  });
}

for (const { idioma, largura } of [{ idioma: 'pt-br', largura: 1280 }, { idioma: 'en', largura: 393 }]) {
  test(`${idioma} ${largura}px: testes de conexão, servidor SMTP alterado, sem permissão e os dois diálogos`, async () => {
    const t = ROTULOS[idioma];
    const marca = `${idioma}-${largura}`;
    await comando('restaurar');
    const p = await painel(largura, idioma);
    const { pagina } = p;
    const gravados = Object.values(app.segredos);

    // Campo vazio usa o segredo salvo.
    await aba(pagina, 'email');
    await pagina.locator('#btn-testar-email').click();
    await expect(mensagem(pagina)).toHaveClass(/sucesso/);
    let estado = await comando('env');
    expect(JSON.parse(estado.smtp.trim().split('\n').pop()).senha).toBe(app.segredos.EMAIL_PASS);
    const porta = await pagina.locator('#email_port').inputValue();
    await pagina.fill('#email_port', '2525');
    await pagina.locator('#btn-testar-email').click();
    await expect(pagina.locator('#email_pass-erro')).toHaveText(t.obrigatorio);
    await expect(pagina.locator('#email_pass')).toBeFocused();
    await semTransbordo(pagina);
    await capturar(pagina, `ambiente-${marca}-segredo-obrigatorio`, '#email_pass');
    await pagina.fill('#email_port', porta);

    await aba(pagina, 'usuario');
    p.registro.envios.length = 0;
    await pagina.locator('[data-oauth-test="google"]').click();
    await expect(pagina.locator('[data-oauth-test-status="google"]')).toHaveAttribute('data-tested', 'true');
    await pagina.locator('#captcha_provider').evaluate((e) => { e.value = 'cloudflare-turnstile'; e.dispatchEvent(new Event('change', { bubbles: true })); });
    const respostaTurnstile = pagina.waitForResponse((r) => (r.request().postData() || '').includes('testar-turnstile'));
    await pagina.locator('#btn-testar-turnstile').click();
    expect((await (await respostaTurnstile).json()).status).toBe('success');
    expect(p.registro.envios.at(-1).get('turnstile_site_key')).toBe('turnstile-salvo');
    await pagina.locator('#captcha_provider').evaluate((e) => { e.value = 'google-recaptcha'; e.dispatchEvent(new Event('change', { bubbles: true })); });
    for (const [botao, opcao, site] of [['#btn-testar-recaptcha', 'testar-recaptcha', 'v3-salvo'], ['#btn-testar-recaptcha-v2', 'testar-recaptcha-v2', 'v2-salvo']]) {
      // O v2 só aparece com o v3 ligado.
      await pagina.locator('#recaptcha-v2-section').evaluate((e) => e.classList.remove('hidden'));
      const resposta = pagina.waitForResponse((r) => new URLSearchParams(r.request().postData() || '').get('ajaxOpcao') === opcao);
      await pagina.locator(botao).click();
      expect((await (await resposta).json()).status, opcao).toBe('success');
      expect(p.registro.envios.at(-1).get('site_key')).toBe(site);
      expect(p.registro.envios.at(-1).get('server_key')).toBe('');
    }
    await semSegredo(p, gravados);

    // Os dois diálogos convivem: o convite pede a senha sem o motivo dos segredos.
    await pagina.locator('#signup-invite-generate').click();
    const confirmacao = pagina.locator('.c2fc-overlay[data-c2fc-dialogo="confirmar"]:not(.c2fc-overlay-saindo)');
    await confirmacao.locator('[data-c2fc-ok]').click();
    await expect(janela(pagina)).toBeVisible();
    await expect(pagina.locator('#signup-invite-reauth-reason')).toBeHidden();
    await confirmarSenha(pagina, app.senha);
    await expect(pagina.locator('#signup-invite-url')).toBeVisible();
    await expect(pagina.locator('#signup-invite-url')).not.toHaveValue('');
    await expect(pagina.locator('#signup-invite-reauth')).toHaveCount(1);
    await p.contexto.close();

    // Sessão nova: mudar só a porta do e-mail mostra o resumo (REQ-412) e depois pede a senha, com o motivo certo.
    const s = await painel(largura, idioma);
    await aba(s.pagina, 'email');
    await s.pagina.fill('#email_port', '2525');
    const resumo = s.pagina.locator('.c2fc-overlay[data-c2fc-dialogo="confirmar"]:not(.c2fc-overlay-saindo)');
    const salvamentos = () => s.registro.envios.filter((e) => e.get('ajaxOpcao') === 'salvar');
    await s.pagina.locator('#btn-salvar').click();
    for (const trecho of [t.resumo, `${t.porta}: ${porta} → 2525`, t.efeito, t.continuar]) await expect(resumo).toContainText(trecho);
    expect(await resumo.innerText()).not.toContain('SEG-SINT');
    await expect(janela(s.pagina)).toBeHidden();
    await semTransbordo(s.pagina);
    await capturar(s.pagina, `ambiente-${marca}-resumo-smtp`);

    // Cancelar o resumo não repete o pedido, não pede senha e não grava.
    await resumo.locator('[data-c2fc-cancelar]').click();
    await expect(mensagem(s.pagina)).toHaveText(t.cancelado);
    await expect(resumo).toHaveCount(0);
    await expect(janela(s.pagina)).toBeHidden();
    expect(salvamentos().map((e) => e.has('mudanca_confirmacao'))).toEqual([false]);
    expect((await comando('env')).env.EMAIL_PORT).toBe(porta);
    await expect(s.pagina.locator('#email_port')).toHaveValue('2525');

    // Confirmado o resumo, vem a senha; desistir dela também não grava.
    await s.pagina.locator('#btn-salvar').click();
    await resumo.locator('[data-c2fc-ok]').click();
    await expect(s.pagina.locator('#signup-invite-reauth-reason')).toHaveText(t.smtp);
    await capturar(s.pagina, `ambiente-${marca}-senha-smtp`);
    await s.pagina.keyboard.press('Escape');
    await expect(janela(s.pagina)).toBeHidden();
    expect((await comando('env')).env.EMAIL_PORT).toBe(porta);
    await expect(s.pagina.locator('#email_port')).toHaveValue('2525');
    await s.pagina.locator('#btn-salvar').click();
    await expect(resumo).toContainText(`${t.porta}: ${porta} → 2525`);
    await resumo.locator('[data-c2fc-ok]').click();
    await confirmarSenha(s.pagina, app.senha);
    await expect(mensagem(s.pagina)).toHaveClass(/sucesso/);
    expect(salvamentos().at(-1).has('mudanca_confirmacao')).toBe(true);
    expect((await comando('env')).env.EMAIL_PORT).toBe('2525');
    await s.contexto.close();

    // Sessão nova: OAuth com segredo digitado e rotação JWT pedem a senha.
    const o = await painel(largura, idioma);
    await aba(o.pagina, 'usuario');
    const digitado = `SEG-SINT-oauth-${marca}`;
    await o.pagina.fill('#oauth_google_client_secret', digitado);
    await o.pagina.locator('[data-oauth-test="google"]').click();
    await confirmarSenha(o.pagina, app.senha);
    await expect(o.pagina.locator('[data-oauth-test-status="google"]')).toHaveAttribute('data-tested', 'true');
    await expect(o.pagina.locator('#oauth_google_client_secret')).toHaveValue('');
    estado = await comando('env');
    expect(estado.env.OAUTH_GOOGLE_CLIENT_SECRET).toBe(digitado);
    // A mensagem de sucesso do teste anterior ainda está na tela.
    const rotacao = o.pagina.waitForResponse((r) => (r.request().postData() || '').includes('rotacionar-jwt'));
    await o.pagina.locator('#btn-rotacionar-jwt').click();
    expect((await (await rotacao).json()).status).toBe('success');
    await expect(mensagem(o.pagina)).toHaveClass(/sucesso/);
    await semSegredo(o, [...gravados, digitado]);
    expect(o.registro.erros).toEqual([]);

    // Sem a operação: nada de segredo, o salvamento comum segue.
    await comando('sem-operacao');
    const recusado = `SEG-SINT-recusado-${marca}`;
    await aba(o.pagina, 'usuario');
    await o.pagina.fill('#oauth_google_client_secret', recusado);
    await o.pagina.locator('#btn-salvar').click();
    await expect(mensagem(o.pagina)).toHaveText(t.semPermissao);
    await expect(o.pagina.locator('#oauth_google_client_secret')).toHaveValue(recusado);
    await capturar(o.pagina, `ambiente-${marca}-sem-permissao`, '#status-message');
    // O valor em vigor é o gravado acima, nesta mesma sessão.
    expect((await comando('env')).env.OAUTH_GOOGLE_CLIENT_SECRET).toBe(digitado);
    await o.pagina.fill('#oauth_google_client_secret', '');
    await o.pagina.locator('#btn-salvar').click();
    await expect(mensagem(o.pagina)).toHaveClass(/sucesso/);
    await comando('com-operacao');
    await o.contexto.close();
  });
}

// REQ-407 (D1): a recusa tardia da rotação cobria "Configurações salvas" com "Nada foi salvo".
test('rotação JWT demorada: salvar espera, pelo teclado, e a mensagem do salvar é a última', async () => {
  await comando('restaurar');
  const { contexto, pagina, registro } = await painel(1280, 'pt-br');
  const opcoes = () => registro.envios.map((e) => e.get('ajaxOpcao')).filter((o) => o === 'salvar' || o === 'rotacionar-jwt');
  const resposta = (opcao) => pagina.waitForResponse((r) => (r.request().postData() || '').includes(opcao));
  const rotacionar = pagina.locator('#btn-rotacionar-jwt');
  const salvar = pagina.locator('#btn-salvar');
  let atraso = 'rotacionar-jwt';
  await pagina.route('**/admin-environment/**', async (rota) => {
    if (atraso && (rota.request().postData() || '').includes(atraso)) await new Promise((resolve) => setTimeout(resolve, 2500));
    await rota.continue();
  });
  await comando('sem-operacao');
  await aba(pagina, 'email');
  await pagina.fill('#email_from_name', 'Nome D1');
  await aba(pagina, 'usuario');

  // Rotação no caminho: Enter e Espaço em Salvar não enviam, o foco e o digitado ficam.
  const recusa = resposta('rotacionar-jwt');
  await rotacionar.focus();
  await pagina.keyboard.press('Enter');
  await salvar.focus();
  await pagina.keyboard.press('Enter');
  await pagina.keyboard.press('Space');
  await expect(salvar).toHaveAttribute('aria-disabled', 'true');
  await expect(salvar).toBeFocused();
  expect((await recusa).status()).toBe(403);
  await expect(mensagem(pagina)).toHaveText(ROTULOS['pt-br'].semPermissao);
  await expect(salvar).not.toHaveAttribute('aria-disabled', /.*/);
  await expect(salvar).toBeFocused();
  await expect(pagina.locator('#email_from_name')).toHaveValue('Nome D1');
  expect(opcoes()).toEqual(['rotacionar-jwt']);

  // Salvar no caminho: a rotação espera; o sucesso do salvar fica na tela.
  atraso = 'salvar';
  const salvo = resposta('salvar');
  await pagina.keyboard.press('Enter');
  await rotacionar.focus();
  await pagina.keyboard.press('Enter');
  await expect(rotacionar).toBeFocused();
  expect((await (await salvo).json()).status).toBe('success');
  await expect(mensagem(pagina)).toHaveClass(/sucesso/);
  expect(opcoes()).toEqual(['rotacionar-jwt', 'salvar']);
  expect((await comando('env')).env.EMAIL_FROM_NAME).toBe('Nome D1');
  expect(registro.erros).toEqual([]);
  await comando('com-operacao');
  await contexto.close();
});

test('senha errada com o diálogo ainda saindo: reabre com o foco na senha', async () => {
  await comando('restaurar');
  const { contexto, pagina } = await painel(1280, 'pt-br');
  // A resposta chega com a saída em curso e a encerra ali, sem recálculo de estilo: o mesmo estado de quando a
  // transição acaba sozinha no instante da resposta (cerca de 280 ms depois do Enter).
  await pagina.evaluate(() => {
    document.documentElement.style.setProperty('--c2fc-dur-suave', '10s');
    window.saidasEncerradas = 0;
    const abrir = XMLHttpRequest.prototype.open;
    XMLHttpRequest.prototype.open = function (...argumentos) {
      this.addEventListener('load', () => {
        const janelaSenha = document.getElementById('signup-invite-reauth');
        if (janelaSenha.open) return;
        const saida = janelaSenha.getAnimations();
        saida.forEach((animacao) => animacao.cancel());
        if (saida.length) window.saidasEncerradas += 1;
      });
      return abrir.apply(this, argumentos);
    };
  });
  await aba(pagina, 'usuario');
  await pagina.locator('#oauth_google_client_secret').click();
  await pagina.keyboard.type('SEG-SINT-foco');
  await pagina.locator('#btn-salvar').click();
  await confirmarSenha(pagina, 'errada');
  await expect(pagina.locator('#signup-invite-reauth-error')).toHaveText(ROTULOS['pt-br'].errada);
  expect(await pagina.evaluate(() => window.saidasEncerradas)).toBe(1);
  await expect(pagina.locator('#signup-invite-password')).toBeFocused();
  await contexto.close();
});

// REQ-391: o administrador da semente é o #1 em inglês e o #3 em português; o `.env` parte do padrão ("1", chave ausente).
test('perfis da API: salvar sem mexer mantém a lista nos dois idiomas; publicador concede, desmarcar tudo é recusado', async () => {
  await comando('restaurar');
  const perfis = async () => (await comando('env')).env.AUTH_API_ALLOWED_PROFILES;
  const antes = await perfis();
  for (const [idioma, valor] of [['pt-br', '3'], ['en', '1']]) {
    const p = await painel(idioma === 'en' ? 393 : 1280, idioma);
    const { pagina } = p;
    await aba(pagina, 'api');
    await expect(pagina.locator(`#form-api .auth-api-profile[value="${valor}"]`)).toBeChecked();
    p.registro.envios.length = 0;
    await pagina.locator('#btn-salvar').click();
    await expect(mensagem(pagina)).toHaveClass(/sucesso/);
    expect(await perfis(), idioma).toBe(antes);
    expect([...p.registro.envios[0].keys()].filter((k) => k.startsWith('auth_api'))).toEqual([]);
    await semTransbordo(pagina);
    await capturar(pagina, `ambiente-perfis-api-${idioma}`, '#auth-api-profiles');
    await p.contexto.close();
  }

  // REQ-404: fora da lista, o operador (#3 em português) só vê a situação; sem publicador ativo, a tela não abre o acesso.
  const fora = await painel(1280, 'pt-br');
  await aba(fora.pagina, 'api');
  await expect(fora.pagina.locator('#form-api .auth-api-profile[value="3"]')).toBeDisabled();
  await expect(fora.pagina.locator('#auth-api-profiles')).toContainText('Nenhuma conta ativa pode publicar');
  await fora.contexto.close();

  await comando('perfis-api 3');
  const marcar = async () => {
    const sessao = await painel(1280, 'pt-br');
    await aba(sessao.pagina, 'api');
    const lista = sessao.pagina.locator('#auth-api-profiles');
    const alternar = (valor) => lista.locator(`label:has(.auth-api-profile[value="${valor}"])`).click();
    return { ...sessao, lista, alternar };
  };

  // REQ-413: o perfil padrão do cadastro (#4 na semente) não entra na lista de publicação; a recusa vem com a senha certa.
  const r = await marcar();
  await r.alternar('3');
  await r.pagina.locator('#btn-salvar').click();
  await expect(mensagem(r.pagina)).toContainText('Autorize ao menos um perfil');
  expect(await perfis()).toBe('3');
  await r.alternar('3');
  await r.alternar('4');
  await r.pagina.locator('#btn-salvar').click();
  await expect(r.pagina.locator('#signup-invite-reauth-reason')).toContainText('quem pode publicar pela API');
  await confirmarSenha(r.pagina, app.senha);
  await expect(mensagem(r.pagina)).toContainText('Este é o perfil padrão do cadastro');
  await expect(mensagem(r.pagina)).toContainText('Nada foi salvo');
  await expect(mensagem(r.pagina)).toHaveClass(/erro/);
  expect(await perfis()).toBe('3');
  expect(r.registro.erros).toEqual([]);
  await r.contexto.close();

  // Perfil que não é o padrão: pede a senha e é concedido.
  const p = await marcar();
  const { pagina } = p;
  const parceiros = p.lista.locator('label:has(.auth-api-profile)').filter({ hasText: 'Parceiros' }).locator('.auth-api-profile');
  const id = await parceiros.getAttribute('value');
  await p.alternar(id);
  await pagina.locator('#btn-salvar').click();
  await expect(pagina.locator('#signup-invite-reauth-reason')).toContainText('quem pode publicar pela API');
  await confirmarSenha(pagina, app.senha);
  await expect(mensagem(pagina)).toHaveClass(/sucesso/);
  expect((await perfis()).split(',').sort()).toEqual(['3', id].sort());
  await capturar(pagina, 'ambiente-perfis-api-completo', '#auth-api-profiles');
  expect(p.registro.erros).toEqual([]);
  await p.contexto.close();
  await comando('restaurar');
});
