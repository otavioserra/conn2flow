/**
 * REQ-399: as famílias da amostra (guia da Onda 4). Cada passo parte da tela real do Gestor (apoio/gestor-sqlite.js) e diz o que
 * abre, o que tem de estar à vista (`exige`), onde medir o foco do teclado (`focos`) e o que o tema não pode tocar (`isolados`).
 * `simulado` diz o que não é execução real. Passo com `nova` recarrega a tela; os outros continuam de onde o anterior parou.
 */
import { expect } from '@playwright/test';
import { inserirAutor } from './medidas-temas.js';

const visivel = (page, seletor) => page.locator(seletor).filter({ visible: true }).first();
const clicar = (seletor) => (page) => visivel(page, seletor).click();
const pairar = (seletor) => (page) => visivel(page, seletor).hover();
const AUTOR = { tipo: 'exceção', nome: 'conteúdo do autor na mesma área', acao: (page) => inserirAutor(page), exige: '#conteudo-do-autor button', isolados: ['#conteudo-do-autor section', '#autor-sem-fundo', '#autor-fundo-escuro'], simulado: 'marcação do autor inserida na tela' };
const celular = (page) => page.viewportSize().width < 1024;
/** No celular o menu lateral abre pelo botão; no computador já está à vista. */
const menu = async (page) => { if (celular(page) && !(await page.locator('[data-admin-sidebar] [data-menu-item]').first().isVisible().catch(() => false) && await page.locator('[data-admin-overlay]').isVisible())) await clicar('[data-admin-abrir]')(page); await expect(visivel(page, '[data-admin-sidebar] [data-menu-item]')).toBeInViewport(); };

/** Aviso de indisponível do servidor, com o corpo real de manutencao.php seria outra suíte (req394); aqui basta o cabeçalho e o JSON. */
const MANUTENCAO = { status: 503, headers: { 'X-C2F-Maintenance': '1', 'Retry-After': '8' }, contentType: 'application/json; charset=UTF-8', body: JSON.stringify({ maintenance: true, title: 'Estamos atualizando o sistema', text: 'Volte em instantes.', button: 'Tentar novamente' }) };
/** Objetos da lousa com cor escolhida pelo usuário e um widget do Core, no formato que a tela grava na conta. */
const LOUSA = [
    { id: 'objeto', name: 'Texto', instance_id: 'a', width: 6, height_px: 160, object: { type: 'text', text: 'Texto do autor', color: '#7c2d12', size: 28 } },
    { id: 'objeto', name: 'Botão', instance_id: 'b', width: 6, height_px: 160, object: { type: 'button', text: 'Botão do autor', color: '#fef3c7', fill: '#7c2d12' } },
    { id: 'forms', name: 'Formulários', instance_id: 'c', width: 12, height_px: 300, registro_id: 'form-contact' },
];
/** A biblioteca do QR vem de CDN, que o teste bloqueia: o dublê desenha um quadro preto sobre branco do mesmo tamanho. */
const QR = 'window.QRCode = function (el, o) { const c = document.createElement("canvas"); c.width = o.width; c.height = o.height; const p = c.getContext("2d"); p.fillStyle = "#fff"; p.fillRect(0, 0, o.width, o.height); p.fillStyle = "#000"; for (let i = 0; i < 18; i++) for (let j = 0; j < 18; j++) if ((i * 7 + j * 11 + i * j) % 3 === 0) p.fillRect(i * 10, j * 10, 10, 10); el.append(c); };';

const aba = (nome) => (page) => (celular(page) ? page.locator(`[data-perfil-aba="${nome}"]`).evaluate((el) => el.click()) : clicar(`[data-perfil-aba="${nome}"]`)(page));

export const FAMILIAS = [
    { nome: 'Shell e topbar', rota: 'dashboard/', passos: [
        { tipo: 'comum', nome: 'repouso', exige: '[data-admin-topbar]', focos: ['[data-topbar-paleta-abrir]', '[data-topbar-toggle="topbar-profile"]'], isolados: ['.c2fc-topbar-marca img'] },
        { tipo: 'interação', nome: 'menu lateral, item sob o ponteiro', acao: async (page) => { await menu(page); await pairar('[data-admin-sidebar] [data-menu-item]:not([aria-current="page"])')(page); }, exige: '[data-admin-sidebar] [data-menu-item]:hover', focos: ['[data-admin-sidebar] [data-menu-item]:not([aria-current="page"])', '#gestor-menu-filtro'] },
    ] },
    { nome: 'Perfil', rota: 'perfil-usuario/', passos: [
        { tipo: 'comum', nome: 'dados pessoais', exige: '[data-perfil-avatar-enviar]', focos: ['[data-perfil-avatar-enviar]'] },
        { tipo: 'interação', nome: 'escolha do tema', acao: aba('personalizacoes'), exige: '[data-aparencia-cartao]', focos: ['[data-aparencia-cartao] input'], isolados: ['[data-aparencia-miniatura]'] },
        AUTOR,
    ] },
    { nome: 'QR', rota: 'perfil-usuario/?configurar-seguranca=sim', opcoes: { tolera: ['configurar-seguranca'] }, qr: QR, passos: [
        { tipo: 'exceção', nome: 'segundo fator', exige: '#seg-2fa-qr canvas', isolados: ['#seg-2fa-qr'], simulado: 'desenho do QR (a biblioteca é externa)' },
    ] },
    { nome: 'Lista e formulário', rota: 'admin-categorias/adicionar/', passos: [
        { tipo: 'comum', nome: 'repouso', exige: 'form [name="nome"]', focos: ['form [name="nome"]', 'form button[type="submit"]'] },
        { tipo: 'interação', nome: 'erro de campo e botão sob o ponteiro', acao: async (page) => { await clicar('form button[type="submit"]')(page); await expect(visivel(page, '[aria-invalid="true"], .c2fc-campo-erro')).toBeVisible(); await pairar('form button[type="submit"]')(page); }, exige: '.c2fc-campo-erro, [data-c2f-form-erros]' },
        AUTOR,
    ] },
    { nome: 'Interruptor e select', rota: 'admin-paginas/adicionar/', passos: [
        { tipo: 'comum', nome: 'repouso, com campo desabilitado', exige: '#page-visibility-link', focos: ['.c2fc-chave input', '.c2fc-select-gatilho'], desabilitado: ['#page-visibility-link', '#pagina-caminho'] },
        { tipo: 'interação', nome: 'select aberto', acao: async (page) => { await visivel(page, '.c2fc-select-gatilho').focus(); await page.keyboard.press('Enter'); await page.keyboard.press('ArrowDown'); }, exige: '.c2fc-select-aberto .c2fc-select-lista' },
        { ...AUTOR, nova: true },
    ] },
    { nome: 'Abas', rota: 'admin-environment/', passos: [
        { tipo: 'comum', nome: 'repouso', exige: '#site_name', focos: ['#site_name'] },
        { tipo: 'interação', nome: 'outra aba pelo teclado', acao: async (page) => { if (celular(page)) return page.locator('[role="tab"][data-tab="email"]').evaluate((el) => el.click()); await visivel(page, '[role="tab"][data-tab="site"]').focus(); await page.keyboard.press('ArrowRight'); await page.keyboard.press('Enter'); }, exige: (page) => (celular(page) ? '[data-admin-main] .c2fc-select-gatilho' : '[role="tab"][data-tab="usuario"][aria-selected="true"]'), focos: ['[role="tab"][aria-selected="true"], .c2fc-select-gatilho'] },
        AUTOR,
    ] },
    { nome: 'Tabela', rota: 'modulos/', passos: [
        { tipo: 'comum', nome: 'registros', exige: '[data-lista-acao="editar"]', focos: ['[data-lista-acao="editar"]', '[data-lista-proxima]'] },
        { tipo: 'interação', nome: 'linha sob o ponteiro', acao: pairar('[data-lista-acao="editar"]'), exige: '[data-lista-acao="editar"]:hover' },
        AUTOR,
    ] },
    { nome: 'Busca', rota: 'admin-categorias/', passos: [
        { tipo: 'comum', nome: 'sem resultado', acao: (page) => page.locator('#c2f-lista-busca').fill('zzqxj-sem-resultado'), exige: '.c2fc-vazio-busca-vazia', focos: ['#c2f-lista-busca'] },
        { tipo: 'interação', nome: 'busca de telas aberta, com texto', acao: async (page) => { await page.keyboard.press('Control+k'); await page.locator('[data-topbar-paleta-busca]').fill('a'); await page.keyboard.press('ArrowDown'); }, exige: '[data-topbar-paleta-lista] [role="option"]' },
        { ...AUTOR, nova: true },
    ] },
    { nome: 'Menus flutuantes', rota: 'admin-categorias/', passos: [
        { tipo: 'comum', nome: 'menu da conta', acao: clicar('[data-topbar-toggle="topbar-profile"]'), exige: '#topbar-profile', focos: ['#topbar-profile a, #topbar-profile button'] },
        { tipo: 'interação', nome: 'item do menu sob o ponteiro', acao: pairar('#topbar-profile a, #topbar-profile button'), exige: '#topbar-profile :is(a, button):hover' },
        { ...AUTOR, nova: true },
    ] },
    { nome: 'Alerta', rota: 'admin-categorias/', passos: [
        { tipo: 'comum', nome: 'caixa de alerta', acao: (page) => page.evaluate(() => { window.c2fControles.dialogo.alerta('Mensagem de exemplo.', { titulo: 'Atenção' }); }), exige: '.c2fc-dialogo', focos: ['.c2fc-dialogo button'], simulado: 'a chamada; a caixa é a do produto' },
        { tipo: 'interação', nome: 'avisos dos quatro tipos', nova: true, acao: (page) => page.evaluate(() => { for (const tipo of ['sucesso', 'erro', 'aviso', 'info']) window.c2fControles.aviso('Mensagem de exemplo.', tipo); }), exige: '.c2fc-aviso', simulado: 'a chamada; o aviso é o do produto' },
        { ...AUTOR, nova: true },
    ] },
    { nome: 'Exclusão e manutenção', rota: 'admin-categorias/', passos: [
        { tipo: 'comum', nome: 'exclusão', acao: clicar('[data-lista-acao="excluir"]'), exige: '.c2fc-dialogo', focos: ['.c2fc-dialogo button'] },
        { tipo: 'interação', nome: 'manutenção', nova: true, acao: async (page) => { await page.route('**/acao-simulada', (r) => r.fulfill(MANUTENCAO)); await page.evaluate(() => { window.jQuery.ajax({ url: '/acao-simulada', type: 'POST' }); }); }, exige: '[data-c2f-maintenance-notice] button', focos: ['[data-c2f-maintenance-notice] button'], simulado: 'a resposta 503' },
        { ...AUTOR, nova: true },
    ] },
    { nome: 'Cartões', rota: 'dashboard/', passos: [
        { tipo: 'comum', nome: 'repouso', exige: '.dashboard-card-title', focos: ['#dashboard-tab-modulos .c2fc-botao-primario'], isolados: ['[data-admin-main] img'] },
        { tipo: 'interação', nome: 'cartão sob o ponteiro', acao: pairar('#dashboard-tab-modulos .c2fc-botao-primario'), exige: '#dashboard-tab-modulos .c2fc-botao-primario:hover' },
    ] },
    { nome: 'Widget e lousa', rota: 'dashboard/', preferencia: ['dashboard_widgets_layout', JSON.stringify(LOUSA)], passos: [
        { tipo: 'exceção', nome: 'cores do usuário e documento do widget', acao: async (page) => { await clicar('#dashboard-tab-btn-widgets')(page); await expect(page.locator('.dashboard-widget-frame')).toBeVisible(); }, exige: '.dashboard-object-action', isolados: ['.dashboard-object-text', '.dashboard-object-action', '.dashboard-widget-frame'], simulado: 'a disposição da lousa, gravada no banco pelo teste' },
        { tipo: 'interação', nome: 'em edição', acao: async (page) => { await page.locator('#dashboard-options summary').click(); await visivel(page, '#dashboard-options :is([role="switch"], label:has(input[type="checkbox"]))').click(); }, exige: '#dashboard-widgets-grid.is-editing .dashboard-widget-config-btn', focos: ['.dashboard-widget-config-btn'], isolados: ['.dashboard-object-text', '.dashboard-object-action'] },
    ] },
    { nome: 'Editor e prévia do autor', rota: 'admin-paginas/editar/?id=pagina-raiz-do-sistema', passos: [
        { tipo: 'comum', nome: 'prévia da página', acao: (page) => expect.poll(() => page.frameLocator('#iframe-visualizacao-pagina').locator('body *').count()).toBeGreaterThan(0), exige: '#iframe-visualizacao-pagina', focos: ['.editorHtmlVisual'], isolados: ['#iframe-visualizacao-pagina'] },
        { tipo: 'interação', nome: 'editor visual aberto', acao: clicar('.editorHtmlVisual'), exige: 'dialog[open]:has(#html-editor-visual-modal-titulo)', focos: ['dialog[open] button'] },
    ] },
];
