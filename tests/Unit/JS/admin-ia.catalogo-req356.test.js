import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { beforeEach, describe, expect, it } from 'vitest';

// REQ-356 / BL-070: catálogo de modelos no admin-ia (filtro, desenho seguro, busca no provedor, inclusão,
// padrão e desativação), com envio por dublê: nenhuma chamada real ao servidor ou ao provedor.
function carregar() {
    const code = readFileSync(resolve(process.cwd(), 'gestor/modulos/admin-ia/admin-ia.js'), 'utf8');
    const modulo = { exports: {} };
    const jqueryFalso = () => ({ ready: () => { }, length: 0 });
    // eslint-disable-next-line no-new-func
    new Function('module', 'exports', '$', 'window', 'document', code)(modulo, modulo.exports, jqueryFalso, globalThis, document);
    return modulo.exports;
}

const { adminIaCatalogoFiltrar, adminIaCatalogoIniciar } = carregar();

function secaoDoTemplate(lingua) {
    const html = readFileSync(resolve(process.cwd(), `gestor/modulos/admin-ia/resources/${lingua}/pages/admin-ia-editar/admin-ia-editar.html`), 'utf8');
    const inicio = html.indexOf('<section id="admin-ia-catalogo"');
    // A seção tem um único </section> próprio (não há section aninhada dentro dela).
    return html.slice(inicio, html.indexOf('</section>', inicio) + '</section>'.length).replace('[[id]]', '42');
}

const esperar = () => new Promise((r) => setTimeout(r, 0));

const CATALOGO = [
    { id: 1, modelo: 'models/gemini-3.8-flash', nome: 'Gemini 3.8 Flash', modalidade: 'texto', origem: 'padrao_plataforma', status: 'A', padrao: true },
    { id: 2, modelo: 'models/gemini-3-flash-preview', nome: '<img src=x onerror=alert(1)>', modalidade: 'texto', origem: 'api', status: 'I', padrao: false }
];

function dubleEnvio(respostas) {
    const chamadas = [];
    const enviar = (opcao, dados) => {
        chamadas.push({ opcao, dados });
        const r = respostas[opcao];
        return Promise.resolve(typeof r === 'function' ? r(dados) : r);
    };
    return { enviar, chamadas };
}

describe('admin-ia catálogo de modelos (REQ-356 / BL-070)', () => {
    let raiz;

    beforeEach(() => {
        document.body.innerHTML = secaoDoTemplate('pt-br');
        raiz = document.getElementById('admin-ia-catalogo');
        delete window.c2fControles;
    });

    it('filtra por texto (sem acento) e por modalidade', () => {
        const lista = [
            { modelo: 'gpt-6-luna', nome: 'GPT-6 Luna', modalidade: 'texto' },
            { modelo: 'gpt-image-2.6-flare', nome: 'Imagem Flare', modalidade: 'imagem' },
            { modelo: 'gpt-transcribe', nome: 'Transcrição', modalidade: 'audio' },
            null
        ];
        expect(adminIaCatalogoFiltrar(lista, 'luna', '').map((m) => m.modelo)).toEqual(['gpt-6-luna']);
        expect(adminIaCatalogoFiltrar(lista, 'TRANSCRICAO', '').map((m) => m.modelo)).toEqual(['gpt-transcribe']);
        expect(adminIaCatalogoFiltrar(lista, 'gpt', 'imagem').map((m) => m.modelo)).toEqual(['gpt-image-2.6-flare']);
        expect(adminIaCatalogoFiltrar(lista, '', '')).toHaveLength(3);
        expect(adminIaCatalogoFiltrar(null, 'x', '')).toEqual([]);
    });

    it('carrega o catálogo por POST do servidor e desenha só como texto', async () => {
        const { enviar, chamadas } = dubleEnvio({ modelos_listar: { status: 'success', modelos: CATALOGO, padroes_faltando: 3 } });
        adminIaCatalogoIniciar(raiz, enviar);
        await esperar();

        expect(chamadas[0]).toEqual({ opcao: 'modelos_listar', dados: { id: '42' } });
        const itens = raiz.querySelectorAll('[data-catalogo-item]');
        expect(itens).toHaveLength(2);
        expect(itens[1].querySelector('[data-item-nome]').textContent).toBe('<img src=x onerror=alert(1)>');
        expect(raiz.querySelector('img')).toBeNull();
        // Padrão e ativo: sem botão de padrão nem de ativar; inativo: só ativar e editar.
        expect(itens[0].querySelector('[data-item-padrao]').classList.contains('hidden')).toBe(false);
        expect(itens[0].querySelector('[data-item-acao="padrao"]').classList.contains('hidden')).toBe(true);
        expect(itens[1].querySelector('[data-item-acao="ativar"]').classList.contains('hidden')).toBe(false);
        expect(itens[1].querySelector('[data-item-acao="desativar"]').classList.contains('hidden')).toBe(true);
        expect(itens[0].querySelector('[data-item-origem]').textContent).toBe(raiz.getAttribute('data-origem-padrao_plataforma'));
        expect(raiz.querySelector('[data-catalogo-faltando]').textContent).toBe('3');
    });

    it('busca no provedor, filtra, e inclui só os marcados que não estão no catálogo', async () => {
        const { enviar, chamadas } = dubleEnvio({
            modelos_listar: { status: 'success', modelos: [], padroes_faltando: 0 },
            modelos_buscar_api: {
                status: 'success', message: '3 modelos', modelos: [
                    { modelo: 'models/gemini-3.8-flash', nome: 'Gemini 3.8 Flash', modalidade: 'texto', no_catalogo: true },
                    { modelo: 'models/gemini-3.5-flash-lite', nome: 'Flash-Lite', modalidade: 'texto', no_catalogo: false },
                    { modelo: 'models/gemini-3.1-flash-image', nome: 'Nano Banana 2', modalidade: 'imagem', no_catalogo: false }
                ]
            },
            modelos_adicionar: { status: 'success', message: 'ok', modelos: [], padroes_faltando: 0 }
        });
        adminIaCatalogoIniciar(raiz, enviar);
        await esperar();

        raiz.querySelector('[data-catalogo-buscar]').click();
        await esperar();
        expect(raiz.querySelector('[data-catalogo-api]').classList.contains('hidden')).toBe(false);
        const caixas = raiz.querySelectorAll('[data-api-marcar]');
        expect(caixas).toHaveLength(3);
        expect(caixas[0].disabled).toBe(true);

        const filtro = raiz.querySelector('[data-catalogo-api-filtro]');
        filtro.value = 'banana';
        filtro.dispatchEvent(new Event('input'));
        expect(raiz.querySelectorAll('[data-api-marcar]')).toHaveLength(1);
        filtro.value = '';
        filtro.dispatchEvent(new Event('input'));

        raiz.querySelectorAll('[data-api-marcar]').forEach((c) => { c.checked = true; });
        raiz.querySelector('[data-catalogo-api-adicionar]').click();
        await esperar();

        const adicionar = chamadas.find((c) => c.opcao === 'modelos_adicionar');
        expect(adicionar.dados.origem).toBe('api');
        expect(JSON.parse(adicionar.dados.modelos).map((m) => m.modelo)).toEqual(['models/gemini-3.5-flash-lite', 'models/gemini-3.1-flash-image']);
        // Quem entrou passa a aparecer como já no catálogo.
        expect([...raiz.querySelectorAll('[data-api-marcar]')].every((c) => c.disabled)).toBe(true);
    });

    it('sem seleção não envia; erro do servidor aparece com a mensagem limpa', async () => {
        const { enviar, chamadas } = dubleEnvio({
            modelos_listar: { status: 'success', modelos: [] },
            modelos_buscar_api: { status: 'error', message: 'O provedor recusou a chave de API deste servidor.' }
        });
        adminIaCatalogoIniciar(raiz, enviar);
        await esperar();

        raiz.querySelector('[data-catalogo-api-adicionar]').click();
        expect(chamadas.some((c) => c.opcao === 'modelos_adicionar')).toBe(false);
        expect(raiz.querySelector('[data-catalogo-status]').textContent).toBe(raiz.getAttribute('data-msg-select-none'));

        raiz.querySelector('[data-catalogo-buscar]').click();
        await esperar();
        expect(raiz.querySelector('[data-catalogo-status]').textContent).toBe('O provedor recusou a chave de API deste servidor.');
        expect(raiz.querySelector('[data-catalogo-api]').classList.contains('hidden')).toBe(true);
    });

    it('inclusão manual, padrão e desativação com confirmação do c2fControles', async () => {
        const perguntas = [];
        window.c2fControles = {
            aviso: () => { },
            dialogo: { confirmar: (texto, opcoes) => { perguntas.push({ texto, opcoes }); return Promise.resolve(true); } }
        };
        const { enviar, chamadas } = dubleEnvio({
            modelos_listar: { status: 'success', modelos: CATALOGO },
            modelos_adicionar: { status: 'success', modelos: CATALOGO, message: 'ok' },
            modelos_status: { status: 'success', modelos: CATALOGO, message: 'ok' },
            modelos_padrao: { status: 'success', modelos: CATALOGO, message: 'ok' }
        });
        adminIaCatalogoIniciar(raiz, enviar);
        await esperar();

        const manual = raiz.querySelector('[data-catalogo-manual]');
        manual.elements.catalogo_modelo.value = '  gpt-6-luna ';
        manual.elements.nome.value = 'Luna';
        manual.elements.modalidade.value = 'texto';
        manual.dispatchEvent(new Event('submit', { cancelable: true }));
        await esperar();
        const manualEnvio = chamadas.find((c) => c.opcao === 'modelos_adicionar');
        expect(manualEnvio.dados.origem).toBe('manual');
        expect(JSON.parse(manualEnvio.dados.modelos)).toEqual([{ modelo: 'gpt-6-luna', nome: 'Luna', modalidade: 'texto' }]);
        expect(manual.elements.catalogo_modelo.value).toBe('');

        raiz.querySelectorAll('[data-catalogo-item]')[0].querySelector('[data-item-acao="desativar"]').click();
        await esperar(); await esperar();
        expect(perguntas).toHaveLength(1);
        expect(perguntas[0].opcoes).toEqual({ perigo: true });
        expect(perguntas[0].texto).toBe(raiz.getAttribute('data-msg-confirm-deactivate-default'));
        expect(chamadas.find((c) => c.opcao === 'modelos_status').dados).toEqual({ id: '42', id_modelo: '1', status: 'I' });

        raiz.querySelectorAll('[data-catalogo-item]')[1].querySelector('[data-item-acao="padrao"]').click();
        await esperar();
        expect(chamadas.find((c) => c.opcao === 'modelos_padrao').dados).toEqual({ id: '42', id_modelo: '2' });
    });

    it('campos Modelo e Modelo de imagem só mudam quando o valor gravado muda (A1 / BAIXO 2)', async () => {
        document.body.insertAdjacentHTML('afterbegin', '<input id="admin-ia-modelo" value="digitado"><input id="admin-ia-modelo-imagem" value="img-digitada">');
        const { enviar } = dubleEnvio({
            modelos_listar: { status: 'success', modelos: CATALOGO, servidor: { tipo: 'gemini', modelo: 'models/gemini-3.8-flash', modelo_imagem: 'img-gravada' } },
            modelos_padrao: { status: 'success', modelos: CATALOGO, message: 'ok', servidor: { tipo: 'gemini', modelo: 'models/gemini-3-flash-preview', modelo_imagem: 'img-gravada' } },
            modelos_status: { status: 'success', modelos: CATALOGO, message: 'ok' }
        });
        adminIaCatalogoIniciar(raiz, enviar);
        await esperar();
        // A primeira resposta só registra a base: o que o operador digitou e não salvou fica.
        expect(document.getElementById('admin-ia-modelo').value).toBe('digitado');
        expect(document.getElementById('admin-ia-modelo-imagem').value).toBe('img-digitada');

        raiz.querySelectorAll('[data-catalogo-item]')[1].querySelector('[data-item-acao="padrao"]').click();
        await esperar();
        // Só o modelo de texto mudou no banco; o de imagem não é sobrescrito.
        expect(document.getElementById('admin-ia-modelo').value).toBe('models/gemini-3-flash-preview');
        expect(document.getElementById('admin-ia-modelo-imagem').value).toBe('img-digitada');

        // Resposta sem `servidor` não mexe nos campos.
        document.getElementById('admin-ia-modelo').value = 'outro digitado';
        raiz.querySelectorAll('[data-catalogo-item]')[1].querySelector('[data-item-acao="ativar"]').click();
        await esperar();
        expect(document.getElementById('admin-ia-modelo').value).toBe('outro digitado');
    });

    it('recarregar() após salvar o formulário; tipo trocado avisa e bloqueia "Definir padrão" (BAIXO 1)', async () => {
        let tipo = 'gemini';
        const { enviar, chamadas } = dubleEnvio({
            modelos_listar: () => ({ status: 'success', modelos: CATALOGO.map((m) => ({ ...m, status: 'A' })), servidor: { tipo, modelo: 'models/gemini-3.8-flash', modelo_imagem: '' } }),
            modelos_padrao: { status: 'success', modelos: CATALOGO, message: 'ok' }
        });
        const estado = adminIaCatalogoIniciar(raiz, enviar);
        await esperar();
        const aviso = raiz.querySelector('[data-catalogo-aviso-tipo]');
        expect(aviso.classList.contains('hidden')).toBe(true);
        expect(raiz.querySelectorAll('[data-catalogo-item]')[1].querySelector('[data-item-acao="padrao"]').classList.contains('hidden')).toBe(false);

        tipo = 'openai';
        await estado.recarregar();
        expect(chamadas.filter((c) => c.opcao === 'modelos_listar')).toHaveLength(2);
        expect(aviso.classList.contains('hidden')).toBe(false);
        const botao = raiz.querySelectorAll('[data-catalogo-item]')[1].querySelector('[data-item-acao="padrao"]');
        expect(botao.classList.contains('hidden')).toBe(true);
        botao.click();
        await esperar();
        expect(chamadas.some((c) => c.opcao === 'modelos_padrao')).toBe(false);

        // Voltar ao tipo original tira o aviso.
        tipo = 'gemini';
        await estado.recarregar();
        expect(aviso.classList.contains('hidden')).toBe(true);
    });

    it('desativar o modelo padrão usa a confirmação específica (M-B)', async () => {
        const perguntas = [];
        window.c2fControles = { aviso: () => { }, dialogo: { confirmar: (texto) => { perguntas.push(texto); return Promise.resolve(false); } } };
        const ativos = CATALOGO.map((m) => ({ ...m, status: 'A' }));
        const { enviar, chamadas } = dubleEnvio({ modelos_listar: { status: 'success', modelos: ativos } });
        adminIaCatalogoIniciar(raiz, enviar);
        await esperar();

        const itens = raiz.querySelectorAll('[data-catalogo-item]');
        itens[0].querySelector('[data-item-acao="desativar"]').click();
        await esperar();
        itens[1].querySelector('[data-item-acao="desativar"]').click();
        await esperar();
        expect(raiz.getAttribute('data-msg-confirm-deactivate-default')).toBeTruthy();
        expect(perguntas).toEqual([raiz.getAttribute('data-msg-confirm-deactivate-default'), raiz.getAttribute('data-msg-confirm-deactivate')]);
        // Recusado no diálogo: nada é enviado.
        expect(chamadas.some((c) => c.opcao === 'modelos_status')).toBe(false);
    });

    it('editor preenche nome e modalidade e envia a edição', async () => {
        const { enviar, chamadas } = dubleEnvio({
            modelos_listar: { status: 'success', modelos: CATALOGO },
            modelos_editar: { status: 'success', modelos: CATALOGO, message: 'ok' }
        });
        adminIaCatalogoIniciar(raiz, enviar);
        await esperar();

        raiz.querySelectorAll('[data-catalogo-item]')[0].querySelector('[data-item-acao="editar"]').click();
        const editor = raiz.querySelector('[data-catalogo-editor]');
        expect(editor.classList.contains('hidden')).toBe(false);
        expect(editor.elements.nome.value).toBe('Gemini 3.8 Flash');
        expect(raiz.querySelector('[data-catalogo-editor-modelo]').textContent).toBe('models/gemini-3.8-flash');
        editor.elements.nome.value = 'Flash rápido';
        editor.elements.modalidade.value = 'multimodal';
        editor.dispatchEvent(new Event('submit', { cancelable: true }));
        await esperar();
        expect(chamadas.find((c) => c.opcao === 'modelos_editar').dados).toEqual({ id: '42', id_modelo: 1, nome: 'Flash rápido', modalidade: 'multimodal' });
        expect(editor.classList.contains('hidden')).toBe(true);
    });

    it('as duas línguas têm a mesma estrutura do catálogo', () => {
        const limpar = (s) => s.replace(/@\[\[[a-z0-9-]+\]\]@/g, '');
        expect(limpar(secaoDoTemplate('en'))).toBe(limpar(secaoDoTemplate('pt-br')));
    });
});
