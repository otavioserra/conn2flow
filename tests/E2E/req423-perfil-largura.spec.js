/**
 * REQ-423: em /perfil-usuario/ a página não ganha rolagem lateral e nenhum botão do painel sai do cartão.
 * Gestor real sobre SQLite (tests/E2E/apoio/gestor-sqlite.js), flag desligada e todos os temas, pt-br e en.
 * Cada página é carregada uma vez e mede todas as abas em todas as larguras.
 *
 *   npx playwright test tests/E2E/req423-perfil-largura.spec.js --reporter=line
 */
import { expect, test } from '@playwright/test';
import { entrar, NAVEGADOR, subirGestor } from './apoio/gestor-sqlite.js';
import { COM_TEMA } from './apoio/temas.js';

test.use({ ...NAVEGADOR, trace: 'off' });
test.describe.configure({ timeout: 150_000 });

const LARGURAS = [320, 360, 393, 768, 1280];
let gestor;
test.beforeAll(async () => { gestor = await subirGestor(); });
test.afterAll(() => gestor?.parar());

/** O que sobra para fora: do documento, do contêiner de cada botão e de dentro do próprio botão. */
const sobras = () => {
    const achados = [], documento = document.documentElement.scrollWidth - document.documentElement.clientWidth;
    if (documento > 0) achados.push(`página +${documento}`);
    for (const botao of document.querySelectorAll('#perfil-usuario-painel .c2fc-botao')) {
        if (!botao.checkVisibility() || botao.closest('dialog')) continue;
        const nome = [...botao.attributes].find((a) => a.name.startsWith('data-perfil-'))?.name ?? botao.id;
        const fora = botao.getBoundingClientRect().right - botao.parentElement.getBoundingClientRect().right;
        if (fora > 0.5) achados.push(`${nome} fora do cartão +${Math.round(fora)}`);
        if (botao.scrollWidth > botao.clientWidth + 1) achados.push(`${nome} rótulo cortado +${botao.scrollWidth - botao.clientWidth}`);
    }
    // As células de "Dados cadastrais" são retas: sem recorte no cartão, cobrem o arco da borda nos cantos de baixo.
    const dados = document.querySelector('#perfil-painel-dados dl');
    if (dados?.checkVisibility()) {
        dados.scrollIntoView({ block: 'center' });
        const r = dados.getBoundingClientRect();
        for (const x of [r.left + 0.5, r.right - 0.5]) if (dados.contains(document.elementFromPoint(x, r.bottom - 0.5))) achados.push('Dados cadastrais passam do canto arredondado');
    }
    return achados;
};

/**
 * Três quadros: o sublinhado das abas (absoluto, opacidade 0 quando a barra esteve compacta) guarda a posição da largura
 * anterior até o ResizeObserver de controles.js (quadro N) agendar o reposicionamento (quadro N+1). Medir antes disso
 * lê um excesso que nunca chega a ficar na tela (no Linux, +50 px em personalizacoes a 768).
 */
const assentar = () => new Promise((ok) => {
    let quadros = 3;
    const proximo = () => (--quadros ? requestAnimationFrame(proximo) : ok());
    requestAnimationFrame(proximo);
});

test('nenhuma rolagem lateral nem botão cortado, de 320 a 1280 px', async ({ browser }) => {
    const falhas = [];
    let medidas = 0;
    for (const tema of ['desligada', 'original', ...COM_TEMA]) {
        const lado = tema === 'desligada' ? gestor.desligada : gestor.ligada;
        const contexto = await browser.newContext({ reducedMotion: 'reduce', viewport: { width: 393, height: 852 } }), page = await contexto.newPage();
        await entrar(page, lado, 901);
        if (tema !== 'desligada') gestor.preferir(lado, 901, tema);
        for (const idioma of ['pt-br', 'en']) {
            await page.setViewportSize({ width: 393, height: 852 });
            await page.goto(`${lado.base}/${idioma === 'en' ? 'en/' : ''}perfil-usuario/`, { waitUntil: 'load' });
            await expect(page.locator('[data-perfil-aba="dados"]')).toHaveAttribute('aria-controls', 'perfil-painel-dados');
            const abas = await page.locator('[data-perfil-aba]').evaluateAll((els) => els.map((el) => el.dataset.perfilAba));
            expect(abas).toContain('dados');
            // Conta com foto mostra também "Remover foto"; o envio não funciona no SQLite do harness, então o botão é revelado aqui.
            await page.locator('[data-perfil-avatar-remover]').evaluate((el) => { el.hidden = false; });
            for (const aba of abas) {
                // Abaixo de 640 px a barra vira um seletor e o botão da aba fica oculto: o evento vai direto nele.
                await page.locator(`[data-perfil-aba="${aba}"]`).dispatchEvent('click');
                await expect(page.locator(`[data-perfil-painel="${aba}"]`)).toBeVisible();
                for (const width of LARGURAS) {
                    await page.setViewportSize({ width, height: 852 });
                    await page.evaluate(assentar);
                    medidas++;
                    for (const sobra of await page.evaluate(sobras)) falhas.push(`${tema} ${idioma} ${aba} ${width}: ${sobra}`);
                }
            }
        }
        await contexto.close();
    }
    test.info().annotations.push({ type: 'medidas', description: String(medidas) });
    console.log(`medidas: ${medidas}; falhas: ${falhas.length}`);
    expect(falhas).toEqual([]);
});
