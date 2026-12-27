/**
 * REQ-445: aparência no acesso público, o que a REQ-428 deixou aberto: foco dos botões, telas de recusa (403) e os estados que
 * vieram depois (convite, chave de acesso, medidor de senha, códigos de recuperação). Gestor real sobre SQLite.
 *
 *   npx playwright test tests/E2E/req445-acesso.spec.js --reporter=line
 */
import { expect, test } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { assentar, contraste } from '../Fixtures/req388/contraste.js';
import { CONTAS, entrar, NAVEGADOR, SENHA, subirGestor } from './apoio/gestor-sqlite.js';
import { COM_TEMA, DO_CORE, papel } from './apoio/temas.js';

test.use({ ...NAVEGADOR, trace: 'off', contextOptions: { reducedMotion: 'reduce' } });
test.describe.configure({ timeout: 180_000 });

const RAIZ = path.resolve(__dirname, '../..');
const CAPTURAS = process.env.C2F_ACESSO_CAPTURAS;
const RECUSA = 'signin/?_gestor-logar=1'; // sinalizador de gravação por GET: recusa por CSRF sem precisar de sessão
/** O visitante só tem estes; a conta, todos os do catálogo. */
const DO_VISITANTE = DO_CORE.filter((t) => ['light', 'dark'].includes(t));
let gestor, cookie;

const php = (...args) => execFileSync('php', args, { cwd: RAIZ, stdio: ['ignore', 'pipe', 'inherit'] });
const apoio = (acao, lado, ...resto) => php('tests/Fixtures/req445-acesso.php', acao, lado.banco, ...resto);
const arquivoEnv = (lado) => path.join(RAIZ, 'gestor/autenticacoes', new URL(lado.base).hostname, '.env');
const aparencia = (page) => page.locator('html').getAttribute('data-c2f-appearance');
const isolar = (page, lado) => page.context().route((url) => url.origin !== lado.base, (rota) => rota.abort());
const visitante = (page, lado, valor) => page.context().addCookies([{ name: cookie, value: valor, url: lado.base }]);
const capturar = async (page, nome) => { if (CAPTURAS) await page.screenshot({ path: path.join(CAPTURAS, `445-${nome}.png`), fullPage: true }); };
const legivel = async (page, nome) => {
    await assentar(page);
    const { falhas, texto } = await contraste(page);
    expect(texto, `${nome}: há o que medir`).toBeGreaterThan(0);
    expect(falhas, nome).toEqual([]);
    await capturar(page, nome.replace(/\W+/g, '-'));
};
/** Muda o .env do host e devolve o que desfaz. */
const comEnv = (lado, texto) => { const arquivo = arquivoEnv(lado), antes = fs.readFileSync(arquivo); fs.appendFileSync(arquivo, texto); return () => fs.writeFileSync(arquivo, antes); };

test.beforeAll(async ({ browser }) => {
    gestor = await subirGestor();
    for (const lado of [gestor.ligada, gestor.desligada]) php('tests/Fixtures/req428/preparar.php', lado.banco, new URL(lado.base).hostname, 'true');
    apoio('telas', gestor.ligada);
    const contexto = await browser.newContext(), page = await contexto.newPage();
    await isolar(page, gestor.ligada);
    await page.goto(`${gestor.ligada.base}/signin/`);
    cookie = await page.locator('[data-acesso-aparencia]').getAttribute('data-cookie');
    await contexto.close();
});
test.afterAll(() => gestor?.parar());

/** Contorno do elemento em foco e o contraste dele com o fundo em volta. */
const foco = () => {
    const el = document.activeElement, tela = document.createElement('canvas').getContext('2d', { willReadFrequently: true });
    const rgb = (cor) => { tela.clearRect(0, 0, 1, 1); tela.fillStyle = cor; tela.fillRect(0, 0, 1, 1); return [...tela.getImageData(0, 0, 1, 1).data]; };
    const luz = (c) => c.slice(0, 3).map((v) => ((v /= 255) <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4)).reduce((s, v, i) => s + v * [0.2126, 0.7152, 0.0722][i], 0);
    let n = el.parentElement;
    while (n && rgb(getComputedStyle(n).backgroundColor)[3] < 255) n = n.parentElement;
    const s = getComputedStyle(el), [a, b] = [luz(rgb(s.outlineColor)), luz(rgb(getComputedStyle(n).backgroundColor))].sort((x, y) => y - x);
    return { nome: `${el.tagName} ${el.className.includes('login-method-toggle') ? 'aba ' + el.getAttribute('aria-selected') : el.textContent.trim().slice(0, 30)}`,
        estilo: s.outlineStyle, largura: parseFloat(s.outlineWidth), razao: (a + 0.05) / (b + 0.05) };
};

for (const tema of [...DO_VISITANTE, 'original']) test(`foco pelo teclado em botões, links e alternador: ${tema}`, async ({ page }) => {
    const lado = gestor.ligada, desfazer = comEnv(lado, 'AUTH_METHOD_EMAIL_ACTIVE=true\n');
    try {
        await isolar(page, lado);
        await visitante(page, lado, tema);
        const vistos = [];
        for (const rota of ['signin/', 'exemplo-acessar-sistema/', 'exemplo-signin-2fa/']) {
            await page.goto(`${lado.base}/${rota}`);
            await page.evaluate(() => { for (const el of document.querySelectorAll('main [hidden], main .hidden')) { el.hidden = false; el.classList.remove('hidden'); } document.activeElement?.blur(); });
            const total = await page.locator('main :is(a[href], button)').count();
            for (let i = 0; i < total; i++) {
                const alvo = page.locator('main :is(a[href], button)').nth(i);
                if (!(await alvo.isVisible())) continue;
                await page.keyboard.press('Shift'); // o foco por script só é "visível" depois do teclado
                await alvo.focus();
                await assentar(page);
                vistos.push({ rota, ...(await page.evaluate(foco)) });
            }
        }
        expect(vistos.filter((v) => /aba true/.test(v.nome)).length).toBeGreaterThan(0);
        expect(vistos.filter((v) => /aba false/.test(v.nome)).length).toBeGreaterThan(0);
        if (tema === 'original') { // o Original continua como sempre foi
            expect(vistos.filter((v) => v.nome.startsWith('BUTTON')).every((v) => v.estilo === 'none')).toBe(true);
            return;
        }
        expect(vistos.filter((v) => v.estilo !== 'solid' || v.largura < 2 || v.razao < 3)).toEqual([]);
    } finally { desfazer(); }
});

const cor = (page, seletor, propriedade = 'backgroundColor') => page.locator(seletor).evaluate((el, p) => getComputedStyle(el)[p], propriedade);

for (const [tema, prefixo, largura] of [['dark', '', 390], ['light', 'en/', 1280]]) test(`sessão expirada, visitante no ${tema}`, async ({ page }) => {
    const lado = gestor.ligada;
    await page.setViewportSize({ width: largura, height: 850 });
    await isolar(page, lado);
    await visitante(page, lado, tema);
    const resposta = await page.goto(`${lado.base}/${prefixo}${RECUSA}`);
    expect([resposta.status(), resposta.headers()['x-gestor-csrf-error'], await aparencia(page)]).toEqual([403, 'CSRF_INVALID_OR_EXPIRED', tema]);
    expect([await cor(page, 'body'), await cor(page, '.c2f-box'), await cor(page, 'button')]).toEqual([papel(tema, 'fundo'), papel(tema, 'superficie'), papel(tema, 'acao')]);
    await legivel(page, `${tema}: sessão expirada`);
    await page.keyboard.press('Tab');
    expect((await page.evaluate(foco)).razao).toBeGreaterThanOrEqual(3);
    // O botão continua levando a um formulário novo.
    await page.locator('button').click();
    await expect(page.locator('#_gestor-form-logar')).toBeVisible();
    expect(await aparencia(page)).toBe(tema);
});

/** Status, cabeçalhos e corpo, sem o que varia a cada pedido. */
const resposta = async (page, lado, rota) => {
    const r = await page.goto(`${lado.base}/${rota}`), { date, 'set-cookie': _, ...cabecalhos } = r.headers();
    return JSON.parse(JSON.stringify([r.status(), cabecalhos, await r.text()]).replaceAll(new URL(lado.base).host, 'HOST'));
};

test('recusa: desligado, Original e cookie inválido saem iguais, e o JSON nunca muda', async ({ browser }) => {
    const abrir = async (lado, valor) => { const c = await browser.newContext(), page = await c.newPage(); await isolar(page, lado); if (valor) await visitante(page, lado, valor); return page; };
    const semNada = await abrir(gestor.desligada), base = await resposta(semNada, gestor.desligada, RECUSA), json = await resposta(semNada, gestor.desligada, `${RECUSA}&ajax=sim`);
    expect([base[0], base[2].includes('data-c2f'), json[2].includes('"code":')]).toEqual([403, true, true]);
    expect(base[2]).not.toContain('data-c2f-appearance');
    for (const valor of [null, 'original', 'classic', 'DARK', 'ficticio%3Amarca', '%22%3E%3Cscript%3E', 'x'.repeat(2000)]) {
        expect(await resposta(await abrir(gestor.ligada, valor), gestor.ligada, RECUSA), String(valor).slice(0, 20)).toEqual(base);
    }
    expect(await resposta(await abrir(gestor.desligada, 'dark'), gestor.desligada, RECUSA)).toEqual(base);
    const escuro = await abrir(gestor.ligada, 'dark'), pedido = await resposta(escuro, gestor.ligada, RECUSA);
    expect(pedido.slice(0, 2), 'mesmo código e mesmos cabeçalhos com tema').toEqual(base.slice(0, 2));
    expect(await resposta(escuro, gestor.ligada, `${RECUSA}&ajax=sim`)).toEqual(json);
    const desfazer = comEnv(gestor.ligada, 'ACCESS_APPEARANCE_ENABLED=false\n');
    try { expect(await resposta(escuro, gestor.ligada, RECUSA), 'só o acesso desligado').toEqual(base); } finally { desfazer(); }
    for (const c of browser.contexts()) await c.close();
});

test('recusa com conta: vale a preferência dela, nunca o cookie do visitante', async ({ page }) => {
    const lado = gestor.ligada;
    await entrar(page, lado, 901);
    await visitante(page, lado, 'light');
    // Só o acesso público desligado: a conta segue a flag do painel.
    const desfazer = comEnv(lado, 'ACCESS_APPEARANCE_ENABLED=false\n');
    try {
        for (const tema of COM_TEMA) {
            gestor.preferir(lado, 901, tema);
            expect((await page.goto(`${lado.base}/${RECUSA}`)).status()).toBe(403);
            expect(await aparencia(page)).toBe(tema);
            if (!tema.includes(':')) {
                expect([await cor(page, 'body'), await cor(page, 'button')]).toEqual([papel(tema, 'fundo'), papel(tema, 'acao')]);
                await legivel(page, `${tema}: recusa com conta`);
            }
        }
        for (const [antes, valor] of [['dark', 'original'], ['light', null], ['dark', 'tema-que-nao-existe']]) {
            await visitante(page, lado, antes);
            gestor.preferir(lado, 901, valor);
            await page.goto(`${lado.base}/${RECUSA}`);
            expect(await aparencia(page), `visitante em ${antes}, conta em ${valor}`).toBeNull();
        }
    } finally { desfazer(); }

    // Sessão encerrada no servidor: o cookie de entrada que sobrou não vale como conta, e a escolha é a do visitante.
    gestor.preferir(lado, 901, 'dark');
    await visitante(page, lado, 'light');
    php('-r', '$p=new PDO("sqlite:".$argv[1]);$p->exec("DELETE FROM usuarios_tokens WHERE id_usuarios=901");', lado.banco);
    await page.goto(`${lado.base}/${RECUSA}`);
    expect(await aparencia(page)).toBe('light');
    gestor.preferir(lado, 901, null);
});

/** Consulta ou muda o banco do lado; o SQL vai por argumento. */
const sql = (lado, comando) => JSON.parse(php('-r', '$p=new PDO("sqlite:".$argv[1]);$p->setAttribute(3,2);echo json_encode($p->query($argv[2])->fetchAll(2));', lado.banco, comando).toString());
const configurar = (lado, valor) => {
    sql(lado, "DELETE FROM variaveis WHERE modulo='_sistema' AND grupo='aparencias'");
    if (valor) sql(lado, `INSERT INTO variaveis (language, modulo, grupo, id, valor, tipo) VALUES ('pt-br', '_sistema', 'aparencias', 'configuracao', '${JSON.stringify(valor)}', 'string')`);
};
/** Aparência da recusa e da tela que precisa concordar com ela. */
const recusaE = async (page, lado, rota) => {
    const saida = [];
    for (const r of [RECUSA, rota]) { await page.goto(`${lado.base}/${r}`); saida.push(await aparencia(page)); }
    return saida;
};

test('a recusa decide como o painel e como a tela de entrada', async ({ page, browser }) => {
    const lado = gestor.ligada, contexto = await browser.newContext(), publica = await contexto.newPage();
    try {
        await entrar(page, lado, 901);
        await visitante(page, lado, 'light');
        await visitante(publica, lado, 'dark');
        gestor.preferir(lado, 901, 'dark');
        expect(await recusaE(page, lado, 'dashboard/')).toEqual(['dark', 'dark']);
        expect(await recusaE(publica, lado, 'signin/')).toEqual(['dark', 'dark']);

        configurar(lado, { ativa: false });
        expect(await recusaE(page, lado, 'dashboard/'), 'conta, desligada no banco').toEqual([null, null]);
        expect(await recusaE(publica, lado, 'signin/'), 'visitante, desligada no banco').toEqual([null, null]);

        configurar(lado, { padrao: 'dark' });
        gestor.preferir(lado, 901, null);
        expect(await recusaE(page, lado, 'dashboard/'), 'conta sem escolha, padrão da instalação').toEqual(['dark', 'dark']);
        configurar(lado, null);

        sql(lado, "UPDATE themes SET status='I' WHERE id='dark'");
        gestor.preferir(lado, 901, 'dark');
        expect(await recusaE(page, lado, 'dashboard/'), 'conta, tema inativo').toEqual([null, 'original']);
        expect(await recusaE(publica, lado, 'signin/'), 'visitante, tema inativo').toEqual([null, 'original']);
    } finally {
        configurar(lado, null);
        sql(lado, "UPDATE themes SET status='A' WHERE id='dark'");
        gestor.preferir(lado, 901, null);
        await contexto.close();
    }
});

test('recusa por CSRF: a sessão só vale como conta se passar nas conferências de sempre, e só é lida', async ({ page }) => {
    const lado = gestor.ligada, TOKENS = 'SELECT * FROM usuarios_tokens WHERE id_usuarios=901';
    const ver = async (p) => { await p.goto(`${lado.base}/${RECUSA}`); return aparencia(p); };
    sql(lado, 'DELETE FROM usuarios_tokens WHERE id_usuarios=901'); // as entradas dos outros testes
    await entrar(page, lado, 901);
    await visitante(page, lado, 'light');
    gestor.preferir(lado, 901, 'dark');
    const estado = () => [TOKENS, 'SELECT * FROM sessoes ORDER BY id_sessoes', 'SELECT * FROM sessoes_variaveis ORDER BY 1'].map((c) => sql(lado, c));
    const antes = estado(), [token] = antes[0], cookies = await page.context().cookies();
    expect(antes[0]).toHaveLength(1);
    expect(await ver(page)).toBe('dark');
    expect(estado(), 'nada gravado').toEqual(antes);
    expect(await page.context().cookies(), 'nenhum cookie trocado').toEqual(cookies);

    const mudar = (campos) => sql(lado, `UPDATE usuarios_tokens SET ${campos} WHERE id_usuarios=901`);
    const volta = `pubIDValidation='${token.pubIDValidation}', expiration=${token.expiration}, data_criacao='${token.data_criacao}'`, agora = Math.floor(Date.now() / 1000);
    try {
        for (const [nome, campos, esperado] of [
            ['código que não confere', "pubIDValidation='x'", 'light'],
            ['persistente vencida', `expiration=${agora - 5}`, 'light'],
            ['persistente válida', `expiration=${agora + 600}`, 'dark'],
            ['de sessão, antiga', "expiration=0, data_criacao='2020-01-01 00:00:00'", 'light'],
        ]) {
            mudar(campos);
            expect(await ver(page), nome).toBe(esperado);
            mudar(volta);
            expect(await ver(page), `depois de ${nome}`).toBe('dark');
        }
        sql(lado, "UPDATE usuarios SET status='I' WHERE id_usuarios=901");
        expect(await ver(page), 'conta inativa').toBe('light');
    } finally {
        mudar(volta);
        sql(lado, "UPDATE usuarios SET status='A' WHERE id_usuarios=901");
    }
    expect(await ver(page)).toBe('dark');
    gestor.preferir(lado, 901, null);
});

test('acesso recusado, no painel e no site restrito', async ({ page }) => {
    const lado = gestor.ligada;
    await entrar(page, lado, 901);
    await visitante(page, lado, 'light');
    apoio('sem-modulos', lado);
    const desfazer = comEnv(lado, 'SITE_RESTRICTED_ACCESS=true\nSITE_RESTRICTED_PROFILES=99999\n');
    try {
        for (const [idioma, rota] of [['pt-br', ''], ['en', 'en/']]) for (const tema of [...DO_CORE, 'original']) {
            gestor.preferir(lado, 901, tema);
            expect((await page.goto(`${lado.base}/${rota}`)).status()).toBe(403);
            expect([await page.locator('html').getAttribute('lang'), await aparencia(page)]).toEqual([idioma, tema === 'original' ? null : tema]);
            if (tema !== 'original') await legivel(page, `${tema}: site restrito ${idioma}`);
        }
    } finally { desfazer(); }
    gestor.preferir(lado, 901, 'dark');
    const resposta = await page.goto(`${lado.base}/dashboard/`);
    expect([resposta.status(), await aparencia(page), await cor(page, 'a')]).toEqual([403, 'dark', papel('dark', 'acao')]);
    await legivel(page, 'dark: painel recusado');
    const [json, tipo] = await page.evaluate(async () => { const r = await fetch('?ajax=sim'); return [await r.json(), r.headers.get('content-type')]; });
    expect([json.error, json.status, tipo]).toEqual([403, 'error', 'application/json; charset=UTF-8']);
    await page.goto(`${lado.base}/signin/`);
    expect(await aparencia(page), 'a tela pública segue o visitante').toBe('light');
});

for (const largura of [390, 1280]) test(`estados internos em ${largura}px: legíveis no Escuro e no Claro`, async ({ page }) => {
    const lado = gestor.ligada;
    await page.setViewportSize({ width: largura, height: 850 });
    await isolar(page, lado);
    for (const tema of DO_VISITANTE) {
        await visitante(page, lado, tema);
        for (const id of ['acessar-sistema', 'signin-2fa', 'cadastro-convite', 'cadastrar-no-sistema', 'confirmacao-de-email', 'esqueceu-a-senha-email-enviado', 'redefinir-senha-confirmacao', 'exclusao-de-dados']) {
            await page.goto(`${lado.base}/exemplo-${id}/`);
            expect(await aparencia(page), id).toBe(tema);
            await page.evaluate(() => { for (const el of document.querySelectorAll('main [hidden], main .hidden')) { el.hidden = false; el.classList.remove('hidden'); if (!el.textContent.trim()) el.textContent = 'Mensagem'; } });
            for (const situacao of id === 'exclusao-de-dados' ? ['concluida', 'em_andamento'] : ['']) {
                if (situacao) await page.locator('[data-exclusao-recibo]').evaluate((el, s) => el.setAttribute('data-status', s), situacao);
                await legivel(page, `${tema}: ${id} ${situacao} ${largura}`);
            }
            expect(await page.evaluate(() => document.documentElement.scrollWidth - innerWidth), id).toBeLessThanOrEqual(0);
        }
    }
});

for (const [tema, prefixo] of [['dark', ''], ['light', 'en/']]) test(`redefinição com pedido válido no ${tema}: medidor, erro, sucesso e pedido usado`, async ({ page }) => {
    const lado = gestor.ligada, token = `pedido-ficticio-${tema}`, nova = 'Senha!Ficticia445';
    await page.setViewportSize({ width: 390, height: 850 });
    await isolar(page, lado);
    await visitante(page, lado, tema);
    apoio('redefinir', lado, token);
    await page.goto(`${lado.base}/${prefixo}redefine-password/?id=${token}`);
    const senha = page.locator('#c2f-senha'), rotulo = page.locator('[data-perfil-senha-rotulo]'), textos = new Set([await rotulo.textContent()]);
    await legivel(page, `${tema}: redefinição`);
    for (const valor of ['abc', 'abcdefABCDEF', 'abcdefABCDEF1', 'abcdefABCDEF1!x']) {
        await senha.fill(valor);
        textos.add(await rotulo.textContent());
        await legivel(page, `${tema}: medidor ${valor.length}`);
    }
    expect(textos.size, 'vazio e quatro níveis').toBe(5);
    await senha.fill(nova);
    await page.locator('#c2f-senha-2').fill('Outra!Senha445');
    await page.locator('main [type="submit"]').click();
    await expect(page.locator('[data-c2f-form-erros]')).toBeVisible();
    await legivel(page, `${tema}: senhas diferentes`);
    await page.locator('#c2f-senha-2').fill(nova);
    await page.locator('main [type="submit"]').click();
    await page.waitForURL(/redefine-password-confirmation/);
    expect(await aparencia(page)).toBe(tema);
    await legivel(page, `${tema}: senha redefinida`);
    await page.context().clearCookies();
    await visitante(page, lado, tema);
    await page.goto(`${lado.base}/${prefixo}signin/`);
    await page.goto(`${lado.base}/${prefixo}redefine-password/?id=${token}`);
    await page.waitForURL(/forgot-password/);
    expect(await aparencia(page)).toBe(tema);
    await legivel(page, `${tema}: pedido já usado`);
});

test('convite aberto por quem já está conectado segue o visitante', async ({ page }) => {
    const lado = gestor.ligada;
    await isolar(page, lado);
    // A senha da 902 muda no teste da redefinição.
    for (const senha of [SENHA, 'Senha!Ficticia445']) {
        await page.goto(`${lado.base}/signin/`); // o aviso da tentativa anterior cobre o formulário
        await page.locator('[name="usuario"]').fill(CONTAS[902]);
        await page.locator('[name="senha"]').fill(senha);
        await Promise.all([page.waitForResponse((r) => r.request().method() === 'POST'), page.locator('#_gestor-form-logar [type="submit"]').click()]);
        await page.waitForLoadState('load');
        if (!page.url().includes('signin')) break;
    }
    gestor.preferir(lado, 902, 'light');
    await visitante(page, lado, 'dark');
    await page.goto(`${lado.base}/signup-invite/`);
    await expect(page.locator('main a[href$="signout/"]')).toBeVisible();
    expect(await aparencia(page)).toBe('dark');
    await legivel(page, 'dark: convite com conta conectada');
    gestor.preferir(lado, 902, null);
});

test('o conteúdo das telas é o mesmo com o recurso ligado e desligado', async ({ browser }) => {
    const conteudo = async (lado, rota, valor) => {
        const c = await browser.newContext(), page = await c.newPage();
        await isolar(page, lado);
        await page.goto(`${lado.base}/signin/`); // a primeira visita só confere os cookies
        if (valor) await visitante(page, lado, valor);
        const html = await (await page.goto(`${lado.base}/${rota}`)).text();
        await c.close();
        return html.match(/<main\b[\s\S]*<\/main>/)[0].replaceAll(new URL(lado.base).host, 'HOST');
    };
    // Formulários, campos ocultos e endereços da entrada social.
    for (const rota of ['signin/', 'en/signin/', 'forgot-password/', 'signup/', 'signup-invite/', 'exclusao-de-dados/']) {
        const antes = await conteudo(gestor.desligada, rota);
        for (const valor of [null, 'dark']) expect(await conteudo(gestor.ligada, rota, valor), `${rota} ${valor}`).toBe(antes);
        if (rota === 'signin/') expect(antes).toContain('social-login/?provider=google');
    }
});
