/**
 * REQ-397: a parte da amostra da Onda 4 que roda nestas montagens (lista, formulário, busca, select, abas, tabela, exclusão, editor).
 * Os temas saem de gestor/resources/themes: Claro e Escuro entram sozinhos quando existirem. As outras famílias têm suíte própria;
 * a tabela inteira está em memory/raw/active/req397/amostra.md.
 *   npx playwright test tests/E2E/req397-amostra.spec.js --reporter=line      C2F_AMOSTRA_CAPTURAS=<pasta> grava as imagens
 * O recurso desligado e o tema são o atributo trocado no navegador: não provam a flag do servidor.
 * Não exercita hover, foco, desabilitado nem zoom: ficam para as REQ-399 e REQ-400.
 */
import { expect, test } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';
import { assentar, contraste } from '../Fixtures/req388/contraste.js';
import { exigirEstado } from './apoio/identidade.js';
import { subirServidor } from './apoio/servidor-req397.js';
import { ESTADOS, LARGURAS, NAVEGADOR, RAIZ, TELAS, abrir, esperado, preparar } from './apoio/telas-req397.js';

const capturas = process.env.C2F_AMOSTRA_CAPTURAS;
const pasta = path.join(RAIZ, 'gestor/resources/themes');
const TEMAS = fs.readdirSync(pasta, { withFileTypes: true }).filter((d) => d.isDirectory()).map((d) => d.name);
const CSS = [...TEMAS.flatMap((t) => fs.readdirSync(path.join(pasta, t)).filter((f) => f.endsWith('.css') && !f.endsWith('.min.css')).map((f) => path.join(pasta, t, f))), path.join(RAIZ, 'tests/Fixtures/req373/marca.css')]
    .map((f) => fs.readFileSync(f, 'utf8')).join('\n');
const NOMES = { original: 'Original', classic: 'Clássico' };
/** Defeito achado aqui e ainda aberto: a ajuda da Equipe usa cor fixa sobre o fundo do tema, porque a página não tem `data-c2f-area-tema`. Só vale para os temas em que foi medido; num tema novo reprova. */
const ABERTAS = { classic: ['texto 4.38 p.mt-1 text-sm text-slate-500'], 'ficticio:marca': ['texto 4.15 p.mt-1 text-sm text-slate-500'] };
/** null = recurso desligado, sem atributo. O último é o tema fictício de projeto. */
const COLUNAS = [null, 'original', ...TEMAS.filter((t) => t !== 'original'), 'ficticio:marca'];

const aplicar = async (page, tema) => { await page.evaluate((t) => { const h = document.documentElement; if (t) h.dataset.c2fAppearance = t; else delete h.dataset.c2fAppearance; }, tema); await assentar(page); };
/** Cores de tudo o que está à vista: igual entre desligado e Original, diferente nos demais. */
const cores = (page) => page.evaluate(() => [...document.querySelectorAll('body *')].filter((el) => !el.closest('.CodeMirror, iframe') && el.checkVisibility()).map((el) => { const s = getComputedStyle(el); return [s.color, s.backgroundColor, s.borderTopColor, s.boxShadow].join('|'); }).join('\n'));

test.use(NAVEGADOR);
let servidor;
test.beforeAll(async () => { servidor = await subirServidor(RAIZ); });
test.afterAll(() => servidor?.parar());

for (const tela of Object.keys(TELAS)) for (const idioma of ['pt-br', 'en']) for (const largura of Object.keys(LARGURAS)) test(`${tela}, ${idioma}, ${largura}`, async ({ page }, info) => {
    test.setTimeout(90_000);
    const conferir = await preparar(page, servidor.base), alvo = esperado(servidor.base, tela, idioma), herdadas = {};
    await page.setViewportSize(LARGURAS[largura]);
    for (const [nome, [acao, exige]] of [['repouso', [() => {}, '[data-admin-main] h1']], ...Object.entries(ESTADOS[tela] ?? {})]) await test.step(nome, async () => {
        await abrir(page, alvo);
        await page.addStyleTag({ content: CSS });
        await acao(page);
        await expect(page.locator(exige).filter({ visible: true }).first()).toBeVisible();
        const vistas = {};
        for (const tema of COLUNAS) {
            await aplicar(page, tema);
            await exigirEstado(page, alvo, { exige });
            vistas[tema] = await cores(page);
            const { falhas } = await contraste(page);
            if (!tema || tema === 'original') herdadas[`${nome} ${tema ?? 'desligado'}`] = falhas.length;
            else expect.soft(falhas.filter((f) => tela !== 'equipe' || !ABERTAS[tema]?.includes(f)), `${nome}: contraste em ${NOMES[tema] ?? tema}`).toEqual([]);
            expect.soft(await page.evaluate(() => document.documentElement.scrollWidth - innerWidth), `${nome}: rolagem lateral em ${tema}`).toBeLessThanOrEqual(0);
            if (capturas) await page.screenshot({ path: path.join(capturas, `${tela.replace('/', '-')}-${nome}-${idioma}-${largura}-${(tema ?? 'desligado').replace(':', '-')}.png`) });
        }
        expect(vistas.original, `${nome}: Original igual ao recurso desligado`).toBe(vistas[null]);
        for (const tema of COLUNAS.slice(2)) expect(vistas[tema], `${nome}: ${tema} não teve efeito`).not.toBe(vistas.original);
    });
    info.annotations.push({ type: 'contraste do Original, só registro', description: JSON.stringify(herdadas) });
    conferir();
});
