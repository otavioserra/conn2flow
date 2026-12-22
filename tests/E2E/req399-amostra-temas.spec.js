/**
 * REQ-399: amostra por família (guia da Onda 4) de todo tema do catálogo do Core e do fictício de projeto, no Gestor real sobre
 * SQLite temporário (apoio/gestor-sqlite.js). Famílias, estados e exceções: apoio/familias-temas.js. O PDF usa o leitor real numa
 * página montada (req398-leitor-pdf.fixture.js), porque nenhuma rota do Core o abre no painel.
 *
 *   npx playwright test tests/E2E/req399-amostra-temas.spec.js --reporter=line
 *   C2F_TEMA_CSS="dark=<arquivo>" mede uma folha fora do catálogo.   C2F_AMOSTRA_MEDIDAS=<pasta> grava o que foi medido.
 * Cada família: pt-br a 1440 px e inglês a 393 px. A identidade da tela é conferida antes de cada medida (apoio/identidade.js).
 * Regra dos temas: texto 4,5:1, controle e foco 3:1, nenhuma cor do Original que não seja papel do tema, nada do autor muda,
 * nenhuma rolagem lateral nova. O Original só é comparado consigo: igual ao atributo ausente e igual depois de passar por todos.
 */
import { chromium, expect, test } from '@playwright/test';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { medir } from '../Fixtures/req388/contraste.js';
import { FAMILIAS } from './apoio/familias-temas.js';
import { NAVEGADOR, entrar, pedidosPerdidos, subirGestor } from './apoio/gestor-sqlite.js';
import { esperadoDaRota, exigirEstado, exigirTela, rotasDoCore } from './apoio/identidade.js';
import { aplicar, autoria, foco, folhasEmEstudo, fotografar, ilhas } from './apoio/medidas-temas.js';
import { COM_TEMA, DO_CORE, cobertura, nomeDoTema } from './apoio/temas.js';
import { abrir as abrirPdf, quadros } from './req398-leitor-pdf.fixture.js';

const RAIZ = path.resolve(__dirname, '../..');
const rotas = rotasDoCore(RAIZ), medidas = process.env.C2F_AMOSTRA_MEDIDAS;
const VISTAS = [{ idioma: 'pt-br', viewport: { width: 1440, height: 900 } }, { idioma: 'en', viewport: { width: 393, height: 852 } }];

/**
 * O que hoje não segue tema nenhum, com o motivo. A lista é exata: falha fora dela reprova, e item dela que não aparece mais na
 * família indicada também, para a dívida paga sair daqui. A família faz parte da chave: a mesma falha em outra tela é nova. Vale só para os temas em que foi vista: tema novo começa sem dívida.
 */
const COM_BALAO = ['Cartões', 'Lista e formulário', 'Abas', 'Tabela', 'Exclusão e manutenção'];
const CONHECIDAS = [
    { falha: 'ilha fundo rgb(30, 41, 59) span.relative inline-flex size-8 shrink-0', familia: FAMILIAS.map((f) => f.nome), temas: ['classic', 'light', 'ficticio:marca'], motivo: 'círculo do avatar com `bg-slate-800` fixo (admin-topbar-tailwind.html:58); legível, texto branco' },
    { falha: 'ilha fundo rgb(29, 41, 61) span.relative inline-flex size-10 shrink-0', familia: 'Menus flutuantes', temas: ['classic', 'light', 'ficticio:marca'], motivo: 'o mesmo avatar dentro do menu da conta' },
    { falha: 'ilha fundo rgb(29, 41, 61) span.relative inline-flex size-20 shrink-0', familia: 'Perfil', temas: ['classic', 'light', 'ficticio:marca'], motivo: 'o mesmo avatar nos dados pessoais' },
    { falha: 'controle 1.00 input.c2fc-paleta-busca', familia: 'Busca', temas: ['classic', 'light', 'ficticio:marca'], motivo: 'campo da busca de telas sem contorno próprio, como no Original: quem o limita é a caixa do diálogo' },
    { falha: 'ilha fundo rgb(15, 23, 42) div.c2fc-dica-balao', familia: COM_BALAO, temas: ['classic', 'light', 'ficticio:marca'], motivo: 'balão de dica, invertido em todo tema' },
    { falha: 'ilha texto rgb(248, 250, 252) div.c2fc-dica-balao', familia: COM_BALAO, temas: ['classic', 'light', 'ficticio:marca'], motivo: 'texto do mesmo balão' },
    { falha: 'foco 1.32 #gestor-menu-filtro', familia: 'Shell e topbar', temas: ['ficticio:marca'], motivo: 'o menu usa --c2fc-foco, e o do tema fictício não contrasta com a lateral escura dele' },
    { falha: 'foco 1.32 [data-admin-sidebar]', familia: 'Shell e topbar', temas: ['ficticio:marca'], motivo: 'idem, nos itens do menu' },
    // Cores de informação, fixas de propósito: não são papel do tema.
    { falha: 'ilha borda rgb(186, 230, 253) p.c2fc-nota', familia: 'Abas', temas: ['classic'], motivo: 'nota informativa' },
    { falha: 'ilha fundo rgb(240, 249, 255) p.c2fc-nota', familia: 'Abas', temas: ['classic', 'ficticio:marca'], motivo: 'idem' },
    { falha: 'ilha texto rgb(7, 89, 133) p.c2fc-nota', familia: 'Abas', temas: ['classic', 'ficticio:marca'], motivo: 'idem' },
    { falha: 'ilha borda rgb(186, 230, 253) div.c2fc-alerta', familia: 'Editor e prévia do autor', temas: ['classic'], motivo: 'alerta informativo' },
    { falha: 'ilha fundo rgb(240, 249, 255) div.c2fc-alerta', familia: 'Editor e prévia do autor', temas: ['classic', 'ficticio:marca'], motivo: 'idem' },
    { falha: 'ilha texto rgb(7, 89, 133) div.c2fc-alerta', familia: 'Editor e prévia do autor', temas: ['classic', 'ficticio:marca'], motivo: 'idem' },
    { falha: 'ilha texto rgb(7, 89, 133) a.break-all underline', familia: 'Editor e prévia do autor', temas: ['classic', 'ficticio:marca'], motivo: 'link dentro dele' },
    { falha: 'ilha borda rgb(56, 189, 248) div.c2fc-aviso', familia: 'Alerta', temas: ['classic', 'light'], motivo: 'aviso temporário, escuro em todo tema' },
    { falha: 'ilha fundo rgb(15, 23, 42) div.c2fc-aviso', familia: 'Alerta', temas: ['classic', 'light', 'ficticio:marca'], motivo: 'idem' },
    { falha: 'ilha texto rgb(248, 250, 252) span.c2fc-aviso-texto', familia: 'Alerta', temas: ['classic', 'light', 'ficticio:marca'], motivo: 'idem' },
    { falha: 'ilha texto rgb(248, 250, 252) button.c2fc-aviso-fechar', familia: 'Alerta', temas: ['classic', 'light', 'ficticio:marca'], motivo: 'idem' },
];
const naFamilia = (c, familia) => [c.familia].flat().includes(familia);
const conhecida = (familia, tema, falha) => CONHECIDAS.find((c) => naFamilia(c, familia) && c.temas.includes(tema) && falha.startsWith(c.falha));
/** aplicar() já esperou a tela assentar. */
const medirContraste = async (page) => { const m = await page.evaluate(medir); return { ...m, falhas: [...new Set(m.falhas)] }; };

// O rastro fotografa o DOM a cada medida e multiplica o tempo por dez.
test.use({ ...NAVEGADOR, trace: 'off' });
test.describe.configure({ mode: 'parallel', timeout: 120_000 });
let gestor, sessao;
test.beforeAll(async ({ browser }) => {
    test.setTimeout(120_000);
    gestor = await subirGestor();
    const contexto = await browser.newContext(), page = await contexto.newPage();
    await entrar(page, gestor.ligada, 901);
    sessao = await contexto.storageState();
    await contexto.close();
});
test.afterAll(() => gestor?.parar());

/** Página já com sessão, rede fechada e o que a família precisa antes de abrir. */
async function preparar(contexto, familia) {
    const { base } = gestor.ligada, page = await contexto.newPage(), erros = [];
    await contexto.route((url) => url.origin !== base, (rota) => (familia.qr && /qrcode/.test(rota.request().url()) ? rota.fulfill({ contentType: 'text/javascript', body: familia.qr }) : rota.abort()));
    page.on('pageerror', (e) => erros.push(e.message));
    return { page, erros, perdidos: pedidosPerdidos(page, gestor.ligada) };
}
const alvoDe = (familia, idioma) => esperadoDaRota(rotas, `${gestor.ligada.base}/${idioma === 'en' ? 'en/' : ''}${familia.rota}`, familia.opcoes);
async function abrir(page, alvo) {
    await exigirTela(page, alvo, { resposta: await page.goto(alvo.url, { waitUntil: 'load' }) });
    await folhasEmEstudo(page);
}

for (const familia of FAMILIAS) test(familia.nome, async ({ browser }) => {
    const medidos = Object.fromEntries(familia.passos.map((p) => [p.nome, cobertura(`${familia.nome}, ${p.nome}`)])), achadas = {}, registro = [];
    if (familia.preferencia) gestor.preferir(gestor.ligada, 901, familia.preferencia[1], familia.preferencia[0]);
    for (const { idioma, viewport } of VISTAS) {
        const contexto = await browser.newContext({ viewport, storageState: sessao, reducedMotion: 'reduce' });
        const { page, erros, perdidos } = await preparar(contexto, familia), alvo = alvoDe(familia, idioma);
        await abrir(page, alvo);
        for (const passo of familia.passos) await test.step(`${passo.nome}, ${idioma} ${viewport.width}`, async () => {
            if (passo.nova) await abrir(page, alvo);
            else await page.mouse.move(0, 0);
            await passo.acao?.(page);
            // Pedido que não chegou ao servidor deixa a tela em erro: a falha tem de dizer isso, não só que a peça faltou.
            const comPedidos = (e) => { throw new Error(`${e.message}\nPedidos perdidos: ${perdidos.join(', ') || 'nenhum'}`); };
            const exige = typeof passo.exige === 'function' ? passo.exige(page) : passo.exige;
            await expect(page.locator(exige).filter({ visible: true }).first()).toBeVisible().catch(comPedidos);
            await expect(page.locator('.c2fc-giro').filter({ visible: true }), 'carregamento terminado').toHaveCount(0);
            const ver = async (tema) => { await aplicar(page, tema); await exigirEstado(page, alvo, { exige }); return { ...await fotografar(page), autor: await autoria(page, passo.isolados ?? []) }; };
            const desligado = await ver(null), original = await ver('original');
            expect(original.linhas, 'Original igual ao atributo ausente').toEqual(desligado.linhas);
            expect(original.autor, 'conteúdo isolado no Original').toEqual(desligado.autor);
            const somar = (tema, falhas) => { if (falhas.length) { (achadas[passo.nome] ??= {})[tema] ??= new Set(); falhas.forEach((f) => achadas[passo.nome][tema].add(f)); } };
            for (const tema of COM_TEMA) {
                const vista = await ver(tema), c = await medirContraste(page), falhas = [...c.falhas, ...ilhas(original, vista, tema)];
                expect(vista.linhas, `${tema} não teve efeito`).not.toEqual(original.linhas);
                expect(vista.autor, `${nomeDoTema(tema)}: o tema tocou no conteúdo isolado`).toEqual(desligado.autor);
                if (c.semMedida) falhas.push(`sem medida: ${c.semMedida}`);
                if (vista.sobra > original.sobra) falhas.push(`rolagem lateral: ${vista.sobra} px`);
                for (const [apagado, normal] of passo.desabilitado ? [passo.desabilitado] : []) {
                    const [a, b] = await Promise.all([apagado, normal].map((s) => page.locator(s).evaluate((el) => { const e = getComputedStyle(el); return [e.backgroundColor, e.color, e.opacity, e.cursor].join('|'); })));
                    if (a === b) falhas.push(`desabilitado igual ao normal: ${apagado}`);
                }
                somar(tema, falhas);
                registro.push({ passo: passo.nome, tipo: passo.tipo, simulado: passo.simulado ?? null, idioma, largura: viewport.width, tema, textos: c.texto, controles: c.controle, pecas: vista.pecas.length, focos: {}, isolados: passo.isolados ?? [], falhas });
                medidos[passo.nome].anotar(tema);
            }
            await aplicar(page, 'original');
            expect((await fotografar(page)).linhas, 'volta ao Original').toEqual(original.linhas);
            // Por último, porque mover o foco muda o estado da tela.
            if (passo.focos) for (const tema of COM_TEMA) {
                await aplicar(page, tema);
                const { focos, falhas } = registro.findLast((r) => r.tema === tema);
                for (const seletor of passo.focos) {
                    focos[seletor] = +(await foco(page, seletor)).toFixed(2);
                    if (focos[seletor] < 3) falhas.push(`foco ${focos[seletor]} ${seletor}`);
                }
                somar(tema, falhas);
            }
        });
        expect(erros).toEqual([]);
        await contexto.close();
    }
    if (medidas) fs.writeFileSync(path.join(medidas, `${familia.nome}.json`), JSON.stringify(registro, null, 1));
    for (const m of Object.values(medidos)) m.cobrar();
    const vistas = new Set(), novas = [];
    for (const [passo, temas] of Object.entries(achadas)) for (const [tema, falhas] of Object.entries(temas)) for (const falha of falhas) {
        const c = conhecida(familia.nome, tema, falha);
        if (c) vistas.add(`${tema}: ${c.falha}`); else novas.push(`${passo} | ${tema} | ${falha}`);
    }
    expect(novas.sort(), 'falhas do tema').toEqual([]);
    expect(CONHECIDAS.filter((c) => naFamilia(c, familia.nome)).flatMap((c) => c.temas.map((t) => `${t}: ${c.falha}`)).filter((c) => !vistas.has(c)), 'dívida que sumiu: tire de CONHECIDAS').toEqual([]);
});

test('PDF: moldura no tema, páginas intactas (página montada, motor dublê)', async ({ browser }) => {
    const medidos = cobertura('PDF');
    for (const { idioma, viewport } of VISTAS) {
        const contexto = await browser.newContext({ viewport, reducedMotion: 'reduce' }), page = await contexto.newPage();
        await abrirPdf(page, { idioma });
        const desligado = [await fotografar(page), await quadros(page)];
        expect(desligado[1].length).toBeGreaterThan(0);
        for (const tema of ['original', ...COM_TEMA]) {
            await aplicar(page, tema);
            const vista = await fotografar(page);
            expect(await quadros(page), `${tema}: páginas do PDF`).toEqual(desligado[1]);
            if (tema === 'original') { expect(vista.linhas).toEqual(desligado[0].linhas); continue; }
            expect(vista.linhas, `${tema} não teve efeito`).not.toEqual(desligado[0].linhas);
            const c = await medirContraste(page);
            expect([c.falhas, c.semMedida, vista.sobra], `${idioma} ${tema}`).toEqual([[], 0, desligado[0].sobra]);
            expect(await foco(page, '.c2f-pdfjs-next'), `${idioma} ${tema}: foco`).toBeGreaterThanOrEqual(3);
            medidos.anotar(tema);
        }
        await contexto.close();
    }
    medidos.cobrar();
});

/** Uma rota por módulo. A Equipe não abre no banco de demonstração (falta a permissão); a tela dela está em req397-amostra. */
const ZOOM = ['dashboard/', 'perfil-usuario/', 'admin-categorias/', 'admin-paginas/adicionar/', 'admin-environment/', 'modulos/variaveis/?id=dashboard'];
/** Zoom da página, como o Ctrl e +: o nível vem do perfil do navegador. Só o Chromium completo obedece; o shell sem janela, não. */
async function medirNoZoom(perfil, medidos) {
    let passo = Date.now(), fim;
    fs.mkdirSync(path.join(perfil, 'Default'));
    fs.writeFileSync(path.join(perfil, 'Default/Preferences'), JSON.stringify({ partition: { default_zoom_level: { x: Math.log(2) / Math.log(1.2) } } }));
    const contexto = await chromium.launchPersistentContext(perfil, { channel: 'chromium', headless: true, viewport: null, deviceScaleFactor: undefined, reducedMotion: 'reduce', args: ['--window-size=1440,900', ...NAVEGADOR.launchOptions.args] });
    const medir = async () => {
        const page = contexto.pages()[0], falhas = [];
        await entrar(page, gestor.ligada, 901);
        for (const rota of ZOOM) {
            passo = Date.now();
            await abrir(page, esperadoDaRota(rotas, `${gestor.ligada.base}/${rota}`));
            const [largura, escala] = await page.evaluate(() => [innerWidth, devicePixelRatio]);
            expect([escala, largura < 760], `${rota}: o navegador não aplicou o zoom`).toEqual([2, true]);
            await aplicar(page, 'original');
            const { sobra } = await fotografar(page);
            for (const tema of DO_CORE) {
                await aplicar(page, tema);
                const vista = await fotografar(page), c = await medirContraste(page);
                falhas.push(...c.falhas.filter((f) => !conhecida('Zoom', tema, f)).map((f) => `${rota} ${tema} ${f}`));
                if (vista.sobra > sobra) falhas.push(`${rota} ${tema} rolagem ${vista.sobra} px`);
                if (await foco(page, '[data-topbar-toggle="topbar-profile"]') < 3) falhas.push(`${rota} ${tema} foco`);
                medidos.anotar(tema);
                passo = Date.now();
            }
        }
        return falhas;
    };
    try { return await atePararDeAndar(medir(), () => passo, 60_000); } finally { await atePararDeAndar(contexto.close(), () => fim ??= Date.now(), 10_000); }
}
/** `undefined` quando nada anda por `ms`: máquina lenta que ainda avança não reprova, por mais que demore. */
const atePararDeAndar = (promessa, ultimoPasso, ms) => { let relogio; return Promise.race([promessa, new Promise((ok) => { relogio = setInterval(() => { if (Date.now() - ultimoPasso() > ms) ok(); }, 500); })]).finally(() => clearInterval(relogio)); };
test('zoom real de 200% do navegador: sem rolagem lateral nova, contraste e foco', async () => {
    test.setTimeout(900_000);
    // Com a máquina cheia, o Chromium completo às vezes para de pintar e requestAnimationFrame nunca volta. Só essa parada reabre o
    // navegador; falha medida ou asserção reprova na hora.
    for (let vez = 1; vez <= 3; vez++) {
        const perfil = fs.mkdtempSync(path.join(os.tmpdir(), 'c2f-zoom-')), medidos = cobertura('Zoom');
        const apagar = () => { try { fs.rmSync(perfil, { recursive: true, force: true, maxRetries: 5, retryDelay: 100 }); } catch { /* navegador parado ainda segura a pasta */ } };
        process.once('exit', apagar);
        const falhas = await medirNoZoom(perfil, medidos).finally(apagar);
        if (falhas) {
            expect(falhas).toEqual([]);
            return medidos.cobrar();
        }
        test.info().annotations.push({ type: 'navegador parado', description: `tentativa ${vez}` });
    }
    throw new Error('O Chromium parou de pintar em três tentativas; nada foi medido no zoom.');
});
