/**
 * REQ-399: guarda da lista de temas e folha de comparação para homologar.
 *
 *   npx playwright test tests/E2E/req399-temas.spec.js
 *   C2F_COMPARACAO=<pasta> grava uma imagem por tela, com o Original e todo tema do Core lado a lado, na mesma tela e estado.
 */
import { expect, test } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';
import { FAMILIAS } from './apoio/familias-temas.js';
import { NAVEGADOR, entrar, subirGestor } from './apoio/gestor-sqlite.js';
import { esperadoDaRota, exigirEstado, exigirTela, rotasDoCore } from './apoio/identidade.js';
import { aplicar, folhasEmEstudo } from './apoio/medidas-temas.js';
import { DO_CORE, nomeDoTema } from './apoio/temas.js';

const RAIZ = path.resolve(__dirname, '../..');
const comparacao = process.env.C2F_COMPARACAO;
test.use({ ...NAVEGADOR, trace: 'off' });

test('toda suíte que troca de tema tira a lista de apoio/temas.js', () => {
    const fora = [];
    for (const nome of fs.readdirSync(__dirname).filter((f) => f.endsWith('.js'))) {
        const fonte = fs.readFileSync(path.join(__dirname, nome), 'utf8');
        if (/resources\/themes/.test(fonte) && nome !== path.basename(__filename)) fora.push(`${nome}: lê a pasta de temas por conta própria`);
        if (nome === path.basename(__filename) || !/data-c2f-appearance|c2fAppearance|aplicar\(page, tema\)/.test(fonte)) continue;
        const direto = /from '\.\/apoio\/temas\.js'/.test(fonte);
        if (!direto || !/\b(COM_TEMA|DO_CORE|COLUNAS|CSS_TEMAS)\b/.test(fonte)) fora.push(`${nome}: não usa a lista do catálogo`);
    }
    expect(fora).toEqual([]);
});

/** Poucas telas, cada uma com vários componentes; no celular, três delas juntas. */
const TELAS = [
    ['1-painel', 'Cartões', 'cartão sob o ponteiro'], ['2-lista-com-menu', 'Menus flutuantes', 'item do menu sob o ponteiro'], ['3-formulario-com-erro', 'Lista e formulário', 'erro de campo e botão sob o ponteiro'],
    ['4-select-aberto', 'Interruptor e select', 'select aberto'], ['5-exclusao', 'Exclusão e manutenção', 'exclusão'], ['6-perfil-tema', 'Perfil', 'escolha do tema'], ['7-editor', 'Editor e prévia do autor', 'prévia da página'],
];
const NO_CELULAR = ['1-painel', '3-formulario-com-erro', '5-exclusao'];

test('folha de comparação', async ({ browser }) => {
    test.skip(!comparacao, 'defina C2F_COMPARACAO');
    test.setTimeout(400_000);
    fs.mkdirSync(comparacao, { recursive: true });
    const gestor = await subirGestor(), rotas = rotasDoCore(RAIZ), temas = ['original', ...DO_CORE], celular = [];
    const { base } = gestor.ligada;
    /** Junta as imagens numa página só, com o nome em cima de cada uma. */
    const montar = async (arquivo, fotos, colunas, largura) => {
        const page = await browser.newPage({ viewport: { width: colunas * largura + (colunas + 1) * 24, height: 800 } });
        await page.setContent(`<body style="margin:0;padding:24px;background:#d4d4d4;font:600 20px sans-serif;display:grid;grid-template-columns:repeat(${colunas},${largura}px);gap:24px">${fotos.map(([t, f]) => `<figure style="margin:0"><figcaption style="padding:0 0 8px">${t}</figcaption><img style="width:100%;display:block" src="data:image/png;base64,${f.toString('base64')}"></figure>`).join('')}</body>`);
        await page.screenshot({ path: path.join(comparacao, `${arquivo}.png`), fullPage: true });
        await page.close();
    };
    try {
        for (const [aparelho, viewport] of [['1440', { width: 1440, height: 900 }], ['393', { width: 393, height: 852 }]]) {
            const contexto = await browser.newContext({ viewport, reducedMotion: 'reduce' }), page = await contexto.newPage();
            await entrar(page, gestor.ligada, 901);
            for (const [nome, qual, estado] of TELAS.filter(([n]) => aparelho === '1440' || NO_CELULAR.includes(n))) {
                const familia = FAMILIAS.find((f) => f.nome === qual), alvo = esperadoDaRota(rotas, `${base}/${familia.rota}`, familia.opcoes), fotos = [];
                await exigirTela(page, alvo, { resposta: await page.goto(alvo.url) });
                await folhasEmEstudo(page);
                for (const passo of familia.passos) { if (passo.tipo === 'exceção') break; await passo.acao?.(page); if (passo.nome === estado) { await exigirEstado(page, alvo, { exige: passo.exige }); break; } }
                for (const tema of temas) { await aplicar(page, tema); fotos.push([nomeDoTema(tema), await page.screenshot()]); }
                if (aparelho === '1440') await montar(nome, fotos, 2, 1000); else celular.push(...fotos);
            }
            await contexto.close();
        }
        await montar('8-celular', celular, temas.length, 393);
    } finally { await gestor.parar(); }
    expect(fs.readdirSync(comparacao).filter((f) => f.endsWith('.png')).length).toBeGreaterThanOrEqual(TELAS.length + 1);
});
