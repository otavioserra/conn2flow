/**
 * REQ-440: o aviso de atualização do Dashboard é legível em todos os temas, no Gestor real sobre SQLite temporário.
 * São duas formas: a caixa no topo do painel (#dashboard-update-notification) e o aviso temporário com ações (toast).
 *
 *   npx playwright test tests/E2E/req440-aviso-atualizacao.spec.js --reporter=line
 *   C2F_TEMA_CSS="dark=<folha anterior>" roda sobre outra folha, para provar que o teste reprova.
 *   C2F_AVISO_FOTOS=<pasta> grava as imagens; C2F_AVISO_TABELA=1 imprime os contrastes.
 */
import { expect, test } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { assentar } from '../Fixtures/req388/contraste.js';
import { entrar, NAVEGADOR, subirGestor } from './apoio/gestor-sqlite.js';
import { aplicar, foco, folhasEmEstudo } from './apoio/medidas-temas.js';
import { cobertura, DO_CORE, nomeDoTema } from './apoio/temas.js';

const RAIZ = path.resolve(__dirname, '../..');
const FOTOS = process.env.C2F_AVISO_FOTOS, TABELA = process.env.C2F_AVISO_TABELA;
const MODULO = JSON.parse(fs.readFileSync(path.join(RAIZ, 'gestor/modulos/dashboard/dashboard.json'), 'utf8'));
const texto = (idioma, id) => MODULO.resources[idioma].variables.find((v) => v.id === id).value;
const CAIXA = '#dashboard-update-notification', TOAST = '.c2fc-avisos .c2fc-aviso';
/** Cores que o Original sempre teve; a caixa dele não pode mudar. */
const ORIGINAL = { fundo: [240, 249, 255], texto: [2, 74, 112], fechar: [0, 166, 244], primario: [2, 132, 199] };
test.use({ ...NAVEGADOR, trace: 'off', contextOptions: { reducedMotion: 'reduce' } });
test.describe.configure({ timeout: 180_000 });

let gestor;
const sql = ({ banco }, comando, ...valores) => execFileSync('php', ['-r', '$p=new PDO("sqlite:".$argv[1],null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$p->exec("PRAGMA busy_timeout=5000");$p->prepare($argv[2])->execute(array_slice($argv,3));', banco, comando, ...valores], { cwd: RAIZ });
test.beforeAll(async () => {
    test.setTimeout(120_000);
    gestor = await subirGestor();
    // Tabela do hospedeiro, que só existe onde o aviso aparece.
    sql(gestor.ligada, 'CREATE TABLE IF NOT EXISTS hosts (id_hosts INTEGER PRIMARY KEY, gestor_cliente_versao_num INTEGER)');
    sql(gestor.ligada, 'INSERT INTO hosts VALUES (1, 1)');
});
test.afterAll(() => gestor?.parar());

/** Sessão de administrador do host com atualização já verificada: sem isso o PHP iria ao GitHub ou não mostraria o aviso. */
function liberar(lado) {
    const agora = Math.floor(Date.now() / 1000);
    for (const [nome, valor] of [['host-verificacao-901', { privilegios_admin: true, id_hosts: 1 }], ['dashboard_update_check_901', { timestamp: agora, update_available: true }]]) {
        sql(lado, 'DELETE FROM sessoes_variaveis WHERE variavel=?', nome);
        sql(lado, 'INSERT INTO sessoes_variaveis (id_sessoes, variavel, valor) SELECT id_sessoes, ?, ? FROM sessoes', nome, JSON.stringify(valor));
    }
}
/** O toast como `dashboard_toast_atualizacoes()` o monta, com os textos e opções do módulo; quem o mostra é o dashboard.js. */
function toasts(idioma) {
    const t = (id) => texto(idioma, `toast-update-${id}`);
    return {
        toasts: { update: { regra: 'update', opcoes: { title: t('title'), message: t('message') }, botoes: {
            'update-positivo': { text: t('button-positive-label'), icon: 'check', class: 'green', click: { message: t('button-positive-message'), showProgress: 'bottom', class: 'success', displayTime: 4000 } },
            'update-negativo': { text: t('button-negative-label'), icon: 'ban', class: 'icon red', click: { displayTime: 6000, showProgress: 'bottom', message: t('button-negative-message') } },
        } } },
        toasts_options: { ...MODULO.toasts, opcoes_padroes: { ...MODULO.toasts.opcoes_padroes, displayTime: 0 } },
    };
}
async function abrir(page, idioma, comToast) {
    const lado = gestor.ligada, url = `${lado.base}/${idioma === 'en' ? 'en/' : ''}dashboard/`;
    await entrar(page, lado, 901);
    liberar(lado);
    // Os dados entram logo antes do dashboard.js da árvore, no lugar em que o PHP os põe.
    if (comToast) await page.route((u) => /\/dashboard\/js\.js$/.test(u.pathname), (rota) => rota.fulfill({
        contentType: 'text/javascript',
        body: `Object.assign(gestor, ${JSON.stringify(toasts(idioma))});\n${fs.readFileSync(path.join(RAIZ, 'gestor/modulos/dashboard/dashboard.js'), 'utf8')}`,
    }));
    await page.goto(url);
    await folhasEmEstudo(page);
}

/** Contraste, com camadas translúcidas compostas, de cada texto e ícone à vista dentro do alvo. */
const medir = (page, seletor) => page.locator(seletor).evaluate((raiz) => {
    const tela = document.createElement('canvas').getContext('2d', { willReadFrequently: true });
    const rgba = (cor) => { tela.clearRect(0, 0, 1, 1); tela.fillStyle = cor; tela.fillRect(0, 0, 1, 1); const d = [...tela.getImageData(0, 0, 1, 1).data]; d[3] /= 255; return d; };
    const sobre = (c, f, a = 1) => [0, 1, 2].map((i) => c[i] * c[3] * a + f[i] * (1 - c[3] * a));
    const luz = (c) => c.map((v) => ((v /= 255) <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4)).reduce((s, v, i) => s + v * [0.2126, 0.7152, 0.0722][i], 0);
    const razao = (a, b) => { const [p, q] = [luz(a), luz(b)].sort((u, v) => v - u); return (p + 0.05) / (q + 0.05); };
    const fundo = (el) => { const c = []; for (let n = el; n; n = n.parentElement) { const cor = rgba(getComputedStyle(n).backgroundColor); if (cor[3] > 0) c.push(cor); if (cor[3] === 1) break; } return c.reverse().reduce((f, cor) => sobre(cor, f), [255, 255, 255]); };
    const itens = [];
    for (const el of [raiz, ...raiz.querySelectorAll('*')]) {
        const svg = el.matches('svg'), rotulo = [...el.childNodes].filter((n) => n.nodeType === 3).map((n) => n.data.trim()).join('');
        if ((!svg && (el.ownerSVGElement || !rotulo)) || !el.checkVisibility()) continue;
        const f = fundo(el), dono = el.closest('a, button');
        itens.push({ nome: svg ? `ícone${dono ? ` em ${dono.textContent.trim()}` : ''}` : rotulo.slice(0, 30), minimo: svg ? 3 : 4.5, r: +razao(sobre(rgba(getComputedStyle(el).color), f, Number(getComputedStyle(el).opacity)), f).toFixed(2) });
    }
    return itens;
});
const cor = (page, seletor, propriedade) => page.locator(seletor).evaluate((el, p) => {
    const tela = document.createElement('canvas').getContext('2d'); tela.fillStyle = getComputedStyle(el)[p]; tela.fillRect(0, 0, 1, 1); return [...tela.getImageData(0, 0, 1, 1).data].slice(0, 3);
}, propriedade);

/** Mede em repouso, com o ponteiro e com o foco em cada botão. `isentos`: nomes que o Original já tinha abaixo do mínimo. */
async function conferir(page, seletor, botoes, nome, isentos = []) {
    const estados = { repouso: async () => { await page.mouse.move(0, 0); } };
    for (const b of botoes) {
        estados[`ponteiro em ${b}`] = () => page.locator(`${seletor} ${b}`).hover();
        estados[`foco em ${b}`] = async () => { await page.mouse.move(0, 0); await page.keyboard.press('Shift'); await page.locator(`${seletor} ${b}`).focus(); };
    }
    for (const [estado, agir] of Object.entries(estados)) {
        await agir();
        await assentar(page);
        const itens = await medir(page, seletor);
        expect(itens.length, `${nome}, ${estado}: há o que medir`).toBeGreaterThan(4);
        if (TABELA) console.log(`${nome} | ${estado} | ${itens.map((i) => `${i.nome} ${i.r}`).join(' ; ')}`);
        expect.soft(itens.filter((i) => i.r < i.minimo && !isentos.includes(i.nome)), `${nome}, ${estado}`).toEqual([]);
    }
    await page.evaluate(() => document.activeElement.blur());
    await page.mouse.move(0, 0);
}
const fotografar = async (page, seletor, nome) => { if (FOTOS) await page.locator(seletor).screenshot({ path: path.join(FOTOS, `${nome}.png`) }); };

for (const idioma of ['pt-br', 'en']) for (const largura of [1280, 393]) {
    test(`caixa do topo legível em todos os temas, ${idioma}, ${largura}px`, async ({ page }) => {
        await page.setViewportSize({ width: largura, height: 852 });
        await abrir(page, idioma, false);
        const caixa = page.locator(CAIXA), medidos = cobertura('Aviso de atualização');
        await expect(caixa).toBeVisible();
        await expect(caixa).toContainText(texto(idioma, 'update-notification-message'));
        await expect(caixa.locator('svg'), 'ícones desenhados').toHaveCount(3);
        const botoes = ['a.c2fc-botao', '.dashboard-update-dismiss', '.close.icon'];

        // Original: a mesma imagem com o recurso ausente, e as cores de sempre.
        await aplicar(page, null);
        const semTema = await caixa.screenshot({ animations: 'disabled' });
        await aplicar(page, 'original');
        expect((await caixa.screenshot({ animations: 'disabled' })).equals(semTema), 'Original igual ao recurso ausente').toBe(true);
        expect({ fundo: await cor(page, CAIXA, 'backgroundColor'), texto: await cor(page, CAIXA, 'color'), fechar: await cor(page, `${CAIXA} .close.icon`, 'color'), primario: await cor(page, `${CAIXA} a.c2fc-botao`, 'backgroundColor') }).toEqual(ORIGINAL);
        await fotografar(page, CAIXA, `caixa-${idioma}-${largura}-original`);
        // O "×" e o botão de ação do Original já não chegavam a 4,5:1; a aparência dele é preservada.
        await conferir(page, CAIXA, botoes, `caixa ${idioma} ${largura} Original`, ['×', texto(idioma, 'update-notification-btn-update')]);

        for (const tema of DO_CORE) {
            await aplicar(page, tema);
            await fotografar(page, CAIXA, `caixa-${idioma}-${largura}-${tema}`);
            await conferir(page, CAIXA, botoes, `caixa ${idioma} ${largura} ${nomeDoTema(tema)}`);
            for (const b of botoes) expect.soft(await foco(page, `${CAIXA} ${b}`), `${tema}: foco visível em ${b}`).toBeGreaterThanOrEqual(3);
            medidos.anotar(tema);
        }
        const limites = await caixa.evaluate((el) => { const r = el.getBoundingClientRect(); return [r.left >= 0, r.right <= innerWidth, el.scrollWidth <= el.clientWidth]; });
        expect(limites, 'a caixa cabe na tela').toEqual([true, true, true]);
        medidos.cobrar();
        await caixa.locator('.dashboard-update-dismiss').click();
        await expect(caixa).toBeHidden();
    });

    test(`toast com ações legível em todos os temas, ${idioma}, ${largura}px`, async ({ page }) => {
        await page.setViewportSize({ width: largura, height: 852 });
        await abrir(page, idioma, true);
        const aviso = page.locator(TOAST), medidos = cobertura('Toast de atualização');
        await expect(aviso).toHaveCount(1);
        await expect(aviso).toContainText(texto(idioma, 'toast-update-message'));
        const botoes = ['button.c2fc-aviso-acao >> nth=0', 'button.c2fc-aviso-acao >> nth=1', '.c2fc-aviso-fechar'];
        for (const tema of ['original', ...DO_CORE]) {
            await aplicar(page, tema);
            await fotografar(page, TOAST, `toast-${idioma}-${largura}-${tema}`);
            await conferir(page, TOAST, botoes, `toast ${idioma} ${largura} ${nomeDoTema(tema)}`);
            medidos.anotar(tema);
        }
        medidos.cobrar();
        // Resposta ao "Não atualizar": outro aviso, sem ações.
        await aviso.locator('button.c2fc-aviso-acao').nth(1).click();
        await expect(aviso).toHaveCount(1);
        await expect(aviso.locator('.c2fc-aviso-acao')).toHaveCount(0);
        for (const tema of ['original', ...DO_CORE]) {
            await aplicar(page, tema);
            const itens = await medir(page, TOAST);
            expect.soft(itens.filter((i) => i.r < i.minimo), `resposta, ${idioma} ${largura} ${nomeDoTema(tema)}`).toEqual([]);
        }
    });
}
