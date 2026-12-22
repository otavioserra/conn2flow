/**
 * REQ-400: o que a amostra por família (req399-amostra-temas) não alcança, no Gestor real sobre SQLite temporário (apoio/gestor-sqlite.js).
 * Em todo tema: cores devolvidas ao conteúdo do autor, fundo dos diálogos do perfil e impressão. Só no Escuro: tons de status e `bg-white!`.
 *
 *   npx playwright test tests/E2E/req400-escuro.spec.js --reporter=line
 */
import { expect, test } from '@playwright/test';
import { medir } from '../Fixtures/req388/contraste.js';
import { NAVEGADOR, entrar, subirGestor } from './apoio/gestor-sqlite.js';
import { aplicar } from './apoio/medidas-temas.js';
import { COM_TEMA, papel } from './apoio/temas.js';

test.use({ ...NAVEGADOR, trace: 'off', viewport: { width: 1440, height: 900 } });
test.describe.configure({ mode: 'serial', timeout: 120_000 });
let gestor, contexto, page;
test.beforeAll(async ({ browser }) => {
    test.setTimeout(120_000);
    gestor = await subirGestor();
    contexto = await browser.newContext({ reducedMotion: 'reduce' });
    page = await contexto.newPage();
    await entrar(page, gestor.ligada, 901);
});
test.afterAll(async () => { await contexto?.close(); await gestor?.parar(); });

const fundo = (seletor) => page.locator(seletor).first().evaluate((el) => getComputedStyle(el).backgroundColor);
/** Fundo de cada seletor, por tema; `desligado` é sem o atributo. */
async function fundos(...seletores) {
    const saida = {};
    for (const tema of [null, 'original', ...COM_TEMA]) {
        await aplicar(page, tema);
        for (const s of seletores) (saida[s] ??= {})[tema ?? 'desligado'] = await fundo(s);
    }
    return saida;
}

test('vermelho claro fica fundo na tela que aderiu e volta ao tom do Tailwind no conteúdo do autor', async () => {
    await page.goto(`${gestor.ligada.base}/admin-categorias/adicionar/`);
    await page.locator('.interfaceFormPadrao').first().evaluate((el) => {
        const caixas = (prefixo) => ['red-50', 'red-100'].map((c) => `<i id="${prefixo}-${c}" style="background: var(--color-${c}, #ff0)">a</i>`).join('');
        // A tela só traz as cores que usa: o vermelho 100 entra como no CSS compilado de outra.
        el.insertAdjacentHTML('beforeend', `<style>@layer theme { :root { --color-red-100: oklch(93.6% .032 17.717); } }</style><div data-c2f-area-tema>${caixas('tela')}</div><div data-c2f-area-tema="nao">${caixas('autor')}</div>`);
    });
    const v = await fundos('#tela-red-50', '#tela-red-100', '#autor-red-50', '#autor-red-100');
    expect([v['#tela-red-50'].dark, v['#tela-red-100'].dark]).toEqual(['rgb(59, 23, 25)', 'rgb(75, 28, 31)']);
    for (const [id, { desligado, original, ...temas }] of Object.entries(v)) {
        expect(desligado, `${id}: a tela tem a cor do Tailwind`).not.toBe('rgb(255, 255, 0)');
        expect(original, id).toBe(desligado);
        if (id.startsWith('#autor')) for (const tema of COM_TEMA) expect(temas[tema], `${id} ${tema}`).toBe(desligado);
    }
});

test('campos com `bg-white!` seguem o campo do tema', async () => {
    await page.goto(`${gestor.ligada.base}/perfil-usuario/`);
    const campo = '[data-admin-main] input[class~="bg-white!"]';
    expect(await page.locator(campo).count()).toBeGreaterThan(0);
    const { desligado, original, dark } = (await fundos(campo))[campo];
    expect([desligado, original, dark]).toEqual(['rgb(255, 255, 255)', 'rgb(255, 255, 255)', papel('dark', 'campo-bg')]);
});

for (const lingua of ['', 'en/']) test(`diálogos do perfil têm a superfície do tema: ${lingua || 'pt-br'}`, async () => {
    await page.goto(`${gestor.ligada.base}/${lingua}perfil-usuario/`);
    const dialogos = page.locator('[data-admin-main] dialog:is([data-perfil-avatar-dialogo], [data-perfil-excluir-dialogo])');
    const nomes = await dialogos.evaluateAll((lista) => lista.map((d) => { d.id = d.hasAttribute('data-perfil-avatar-dialogo') ? 'dialogo-foto' : 'dialogo-excluir'; return `#${d.id}`; }));
    expect(nomes).toContain('#dialogo-excluir');
    for (const cores of Object.values(await fundos(...nomes))) expect(cores).toEqual({ desligado: 'rgb(255, 255, 255)', original: 'rgb(255, 255, 255)', ...Object.fromEntries(COM_TEMA.map((t) => [t, papel(t, 'superficie', '#ffffff')])) });
});

test('impressão: página clara, sem texto ou contorno abaixo do piso que o Original não tenha', async () => {
    for (const rota of ['dashboard/', 'admin-categorias/', 'admin-paginas/adicionar/']) {
        await page.goto(`${gestor.ligada.base}/${rota}`);
        await page.emulateMedia({ media: 'print' });
        const falhas = {};
        for (const tema of ['original', ...COM_TEMA]) {
            await aplicar(page, tema);
            const m = await page.evaluate(medir);
            expect(m.texto, rota).toBeGreaterThan(20);
            falhas[tema] = new Set(m.falhas.map((f) => f.replace(/ [\d.]+ /, ' ')));
            expect([...falhas[tema]].filter((f) => !falhas.original.has(f)), `${rota} ${tema}`).toEqual([]);
            expect(await page.evaluate(() => getComputedStyle(document.documentElement).colorScheme), `${rota} ${tema}`).not.toContain('dark');
        }
        await page.emulateMedia({ media: 'screen' });
    }
});
