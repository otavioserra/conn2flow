/**
 * REQ-397: a parte da amostra da Onda 4 que roda nestas montagens (lista, formulário, busca, select, abas, tabela, exclusão, editor).
 * Os temas saem do catálogo (apoio/temas.js). As outras famílias têm suíte própria;
 * a tabela inteira está em memory/raw/active/req397/amostra.md.
 *   npx playwright test tests/E2E/req397-amostra.spec.js --reporter=line      C2F_AMOSTRA_CAPTURAS=<pasta> grava as imagens
 * Padrão: cada tela e estado em pt-br a 1440 px e em inglês a 393 px. C2F_AMOSTRA_COMPLETA=1 roda os dois idiomas nas duas larguras.
 * O recurso desligado e o tema são o atributo trocado no navegador: não provam a flag do servidor (essa é a req399-servidor.spec.js).
 * Hover, foco, desabilitado e zoom estão em req399-amostra-temas.spec.js.
 */
import { expect, test } from '@playwright/test';
import path from 'node:path';
import { assentar, contraste } from '../Fixtures/req388/contraste.js';
import { exigirEstado } from './apoio/identidade.js';
import { subirServidor } from './apoio/servidor-req397.js';
import { COLUNAS, CSS_TEMAS, cobertura, nomeDoTema } from './apoio/temas.js';
import { ESTADOS, LARGURAS, NAVEGADOR, RAIZ, TELAS, abrir, esperado, preparar } from './apoio/telas-req397.js';

const capturas = process.env.C2F_AMOSTRA_CAPTURAS;
const COMPLETA = !!process.env.C2F_AMOSTRA_COMPLETA;
const aplicar = async (page, tema) => { await page.evaluate((t) => { const h = document.documentElement; if (t) h.dataset.c2fAppearance = t; else delete h.dataset.c2fAppearance; }, tema); await assentar(page); };
/** Cores de tudo o que está à vista: igual entre desligado e Original, diferente nos demais. */
const cores = (page) => page.evaluate(() => [...document.querySelectorAll('body *')].filter((el) => !el.closest('.CodeMirror, iframe') && el.checkVisibility()).map((el) => { const s = getComputedStyle(el); return [s.color, s.backgroundColor, s.borderTopColor, s.boxShadow].join('|'); }).join('\n'));

test.use({ ...NAVEGADOR, trace: 'off' });
let servidor;
test.beforeAll(async () => { servidor = await subirServidor(RAIZ); });
test.afterAll(() => servidor?.parar());

for (const tela of Object.keys(TELAS)) for (const idioma of ['pt-br', 'en']) for (const largura of COMPLETA ? Object.keys(LARGURAS) : [idioma === 'en' ? '393' : '1440']) test(`${tela}, ${idioma}, ${largura}`, async ({ page }, info) => {
    test.setTimeout(90_000);
    const conferir = await preparar(page, servidor.base), alvo = esperado(servidor.base, tela, idioma), herdadas = {}, medidos = cobertura(tela);
    await page.setViewportSize(LARGURAS[largura]);
    for (const [nome, [acao, exige]] of [['repouso', [() => {}, '[data-admin-main] h1']], ...Object.entries(ESTADOS[tela] ?? {})]) await test.step(nome, async () => {
        await abrir(page, alvo);
        await page.addStyleTag({ content: CSS_TEMAS });
        await acao(page);
        await expect(page.locator(exige).filter({ visible: true }).first()).toBeVisible();
        // O editor entrega a pré-visualização num iframe e a cobre até o `load`; sob carga, a cobertura ainda estava na tela na
        // primeira medida (desligado) e já não estava na seguinte.
        await expect(page.locator('.c2fc-cobertura.active').filter({ visible: true }), `${nome}: ainda carregando`).toHaveCount(0);
        const vistas = {};
        for (const tema of COLUNAS) {
            await aplicar(page, tema);
            await exigirEstado(page, alvo, { exige });
            vistas[tema] = await cores(page);
            const { falhas } = await contraste(page);
            if (!tema || tema === 'original') herdadas[`${nome} ${tema ?? 'desligado'}`] = falhas.length;
            else expect.soft(falhas, `${nome}: contraste em ${nomeDoTema(tema)}`).toEqual([]);
            medidos.anotar(tema);
            expect.soft(await page.evaluate(() => document.documentElement.scrollWidth - innerWidth), `${nome}: rolagem lateral em ${tema}`).toBeLessThanOrEqual(0);
            if (capturas) await page.screenshot({ path: path.join(capturas, `${tela.replace('/', '-')}-${nome}-${idioma}-${largura}-${(tema ?? 'desligado').replace(':', '-')}.png`) });
        }
        expect(vistas.original, `${nome}: Original igual ao recurso desligado`).toBe(vistas[null]);
        for (const tema of COLUNAS.slice(2)) expect(vistas[tema], `${nome}: ${tema} não teve efeito`).not.toBe(vistas.original);
    });
    info.annotations.push({ type: 'contraste do Original, só registro', description: JSON.stringify(herdadas) });
    medidos.cobrar();
    conferir();
});
