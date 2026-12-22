/** REQ-397: as quatro rotas que o Lab não abre e os estados delas, sobre o servidor local. Montagem não é execução real. */
import { expect } from '@playwright/test';
import path from 'node:path';
import { esperadoDaRota, exigirTela, rotasDoCore } from './identidade.js';
import { argumentosRede, bloquearRedeNavegador } from './rede.js';

export const RAIZ = path.resolve(__dirname, '../../..');
export const rotas = rotasDoCore(RAIZ);
/** Para `test.use()`: os servidores locais são sempre 127.0.0.1; nenhum outro nome resolve no navegador. */
export const NAVEGADOR = { launchOptions: { args: argumentosRede(['http://127.0.0.1']) } };
export const LARGURAS = { 1440: { width: 1440, height: 900 }, 393: { width: 393, height: 852 } };
/** Clonar abre com o nome em branco e não declara a origem: o que a prova é a lousa copiada dela, à vista no seletor. */
export const TELAS = {
    equipe: ['equipe/', { registro: null }],
    'dashboard-pages': ['dashboard-pages/', { registro: null }],
    'dashboard-pages/editar': ['dashboard-pages/editar/?id=lousa-exemplo'],
    'dashboard-pages/clonar': ['dashboard-pages/clonar/?id=lousa-exemplo', { marca: { seletor: '.c2fc-select:has(#board_id) .c2fc-select-gatilho', texto: 'Vendas' } }],
    'admin-plugins': ['admin-plugins/', { registro: null }],
    'admin-plugins/editar': ['admin-plugins/editar/?id=plugin-exemplo'],
};
export const esperado = (base, tela, idioma) => esperadoDaRota(rotas, `${base}/${idioma === 'en' ? 'en/' : ''}${TELAS[tela][0]}`, TELAS[tela][1]);

/** Pedidos que o navegador não completou, por página: sem um CSS a montagem nunca fica pronta, e o erro precisa dizer isso. */
const perdidos = new WeakMap();

/** Prepara a página: rede fechada, cenário do servidor e, no fim, `conferir()` cobra zero bloqueio e zero erro de script. */
export async function preparar(page, base, cenario) {
    const bloqueios = await bloquearRedeNavegador(page.context(), [base], { leitura: ['listar'] }), erros = [];
    page.on('pageerror', (e) => erros.push(e.message));
    perdidos.set(page, []);
    page.on('requestfailed', (p) => perdidos.get(page).push(`${p.failure()?.errorText} ${p.url()}`));
    if (cenario) await page.context().addCookies([{ name: 'req397', value: cenario, url: base }]);
    return () => { expect(bloqueios).toEqual([]); expect(erros).toEqual([]); };
}
export async function abrir(page, alvo) {
    perdidos.set(page, []);
    const resposta = await page.goto(alvo.url);
    await expect(page.locator('html'), 'montagem pronta').toHaveAttribute('data-galeria-pronta', '1').catch((e) => { throw new Error(`${e.message}\nPedidos perdidos: ${perdidos.get(page).join(', ') || 'nenhum'}`); });
    // Último `ready` da página: os do módulo e do editor já rodaram, e o clique encontra quem o trate.
    await expect(page.locator('html')).toHaveAttribute('data-modulo-pronto', '1');
    await exigirTela(page, alvo, { resposta });
}

const clicar = (seletor) => (page) => page.locator(seletor).filter({ visible: true }).first().click();
const aba = (nome) => clicar(`a.c2fc-aba[data-tab="${nome}"]`);
const abrirSelect = (seletor) => (page) => page.locator(seletor).locator('xpath=ancestor-or-self::*[.//*[contains(@class,"c2fc-select-gatilho")]][1]').locator('.c2fc-select-gatilho').first().click();
const LISTA = {
    'lista-vazia': [(page) => page.locator('#c2f-lista-busca').fill('zzqxj-sem-resultado'), '.c2fc-vazio-busca-vazia'],
    'dialogo-exclusao': [clicar('[data-lista-acao="excluir"]'), '.c2fc-dialogo'],
    'select-quantidade': [abrirSelect('#c2f-lista-quantidade'), '.c2fc-select-aberto .c2fc-select-lista'],
};
/** tela => estado => [ação de usuário que o abre, componente que tem de aparecer]. Os 12 primeiros são os pendentes que existem na tela. */
export const ESTADOS = {
    'admin-plugins': LISTA,
    'dashboard-pages': LISTA,
    'dashboard-pages/editar': {
        'dialogo-exclusao': [clicar('button.excluir, [data-id="excluir"]'), '._interfaceDelecaoModal'],
        'editor-aba-ia': [aba('assistente-ia'), 'div[data-tab="assistente-ia"] .ai-send-prompt'],
        'editor-codigo-html': [aba('visualizacao-codigo'), 'div[data-tab="codigo-html"] .CodeMirror'],
        'editor-visual': [clicar('.editorHtmlVisual'), 'dialog[open]:has(#html-editor-visual-modal-titulo)'],
        'editor-prompt-salvar': [async (page) => { await aba('assistente-ia')(page); await clicar('.ai-prompt-new')(page); }, 'dialog[open]:has(#ai-prompt-save-modal-titulo)'],
        'seletor-layout-aberto': [abrirSelect('#layout_id'), '.c2fc-select-aberto .c2fc-select-lista'],
    },
    // Estados próprios da Equipe. `widgets-carregados` e `menu-opcoes`, da Onda 3, são do dashboard e não existem nesta tela.
    equipe: {
        'aba-perfis': [clicar('[data-equipe-aba="perfis"]'), '[data-equipe-aba="perfis"].active, [data-equipe-aba="perfis"][aria-selected="true"]'],
        'novo-membro': [clicar('#btn-equipe-novo'), '#equipe-membro-form'],
    },
};
