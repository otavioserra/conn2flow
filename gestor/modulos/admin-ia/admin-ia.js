function adminIaMensagem(id) {
    var mensagens = document.getElementById('admin-ia-mensagens');
    return mensagens ? mensagens.getAttribute('data-' + id) || '' : '';
}

function adminIaToast(config) {
    if (!window.c2fControles) return;

    var classe = String(config && config.class || '');
    var tipo = /error|red|negative/.test(classe) ? 'erro' : (/success|green|positive/.test(classe) ? 'sucesso' : (/warning|orange|yellow/.test(classe) ? 'alerta' : 'info'));
    window.c2fControles.aviso(config && config.message || '', tipo);
}

function adminIaHistoricoRenderizar(lista, template, historico, mensagemVazia) {
    lista.replaceChildren();
    if (!Array.isArray(historico) || historico.length === 0) {
        lista.textContent = mensagemVazia;
        return;
    }

    historico.forEach(function (teste) {
        var item = template.content.firstElementChild.cloneNode(true);
        var sucesso = teste.sucesso === true || teste.sucesso === 1 || teste.sucesso === '1';
        item.querySelector('[data-history-success]').classList.toggle('hidden', !sucesso);
        item.querySelector('[data-history-error]').classList.toggle('hidden', sucesso);
        item.querySelector('[data-history-date]').textContent = teste.data || '';
        item.querySelector('[data-history-response]').textContent = teste.tempo_resposta || '';
        item.querySelector('[data-history-error-detail]').classList.toggle('hidden', !teste.mensagem_erro);
        item.querySelector('[data-history-error-message]').textContent = teste.mensagem_erro || '';
        lista.appendChild(item);
    });
}

// REQ-260: sugestões de endereço e modelos do provedor escolhido, mostradas como texto de exemplo dos campos.
function adminIaSugestoesProvedor(provedores, tipo) {
    var dados = provedores && typeof provedores === 'object' && Object.prototype.hasOwnProperty.call(provedores, tipo) ? provedores[tipo] : null;
    return {
        url_base: dados && dados.url_base ? String(dados.url_base) : '',
        modelo: dados && dados.modelo ? String(dados.modelo) : '',
        modelo_imagem: dados && dados.modelo_imagem ? String(dados.modelo_imagem) : ''
    };
}

function adminIaAplicarSugestoes(form, provedores) {
    if (!form) return;
    var tipo = form.querySelector('[name="tipo"]');
    var sugestoes = adminIaSugestoesProvedor(provedores, tipo ? tipo.value : '');
    ['url_base', 'modelo', 'modelo_imagem'].forEach(function (nome) {
        var campo = form.querySelector('[name="' + nome + '"]');
        if (campo) campo.setAttribute('placeholder', sugestoes[nome]);
    });
}

function adminIaCamposProvedor(form) {
    var saida = {};
    ['url_base', 'modelo', 'modelo_imagem'].forEach(function (nome) {
        var campo = form ? form.querySelector('[name="' + nome + '"]') : null;
        saida[nome] = campo ? String(campo.value || '').trim() : '';
    });
    return saida;
}

// ===== REQ-356 / BL-070: catálogo de modelos do servidor (descoberta via API, inclusão, edição, padrão e desativação)

// Filtra a lista vinda do provedor por texto (id ou nome, sem acento) e modalidade.
function adminIaCatalogoFiltrar(modelos, texto, modalidade) {
    var semAcento = function (valor) {
        var s = String(valor || '').toLowerCase();
        return s.normalize ? s.normalize('NFD').replace(/[\u0300-\u036f]/g, '') : s;
    };
    var termos = semAcento(texto).split(/\s+/).filter(Boolean);
    return (Array.isArray(modelos) ? modelos : []).filter(function (m) {
        if (!m || typeof m !== 'object') return false;
        if (modalidade && m.modalidade !== modalidade) return false;
        var chave = semAcento(String(m.modelo || '') + ' ' + String(m.nome || ''));
        return termos.every(function (t) { return chave.indexOf(t) !== -1; });
    });
}

function adminIaCatalogoRotulo(raiz, prefixo, valor) {
    return (raiz && raiz.getAttribute('data-' + prefixo + '-' + valor)) || String(valor || '');
}

// Desenha o catálogo do servidor. Tudo entra por textContent: nada vindo do provedor vira HTML.
function adminIaCatalogoRenderizar(raiz, modelos, semPadrao) {
    var lista = raiz.querySelector('[data-catalogo-lista]');
    var template = raiz.querySelector('[data-catalogo-item-template]');
    var vazio = raiz.querySelector('[data-catalogo-vazio]');
    lista.replaceChildren();
    var itens = Array.isArray(modelos) ? modelos : [];
    vazio.classList.toggle('hidden', itens.length !== 0);
    lista.classList.toggle('hidden', itens.length === 0);
    itens.forEach(function (m) {
        var item = template.content.firstElementChild.cloneNode(true);
        var ativo = m.status === 'A';
        item.setAttribute('data-id', String(m.id));
        item.querySelector('[data-item-nome]').textContent = m.nome || m.modelo || '';
        item.querySelector('[data-item-modelo]').textContent = m.modelo || '';
        item.querySelector('[data-item-modalidade]').textContent = adminIaCatalogoRotulo(raiz, 'modalidade', m.modalidade);
        item.querySelector('[data-item-origem]').textContent = adminIaCatalogoRotulo(raiz, 'origem', m.origem);
        item.querySelector('[data-item-padrao]').classList.toggle('hidden', !m.padrao);
        item.querySelector('[data-item-ativo]').classList.toggle('hidden', !ativo);
        item.querySelector('[data-item-inativo]').classList.toggle('hidden', ativo);
        item.querySelector('[data-item-acao="padrao"]').classList.toggle('hidden', !ativo || !!m.padrao || !!semPadrao);
        item.querySelector('[data-item-acao="ativar"]').classList.toggle('hidden', ativo);
        item.querySelector('[data-item-acao="desativar"]').classList.toggle('hidden', !ativo);
        lista.appendChild(item);
    });
    if (window.lucide && typeof window.lucide.createIcons === 'function') window.lucide.createIcons();
}

// Desenha a lista do provedor; quem já está no catálogo aparece marcado e sem caixa de seleção.
function adminIaCatalogoApiRenderizar(raiz, modelos) {
    var lista = raiz.querySelector('[data-catalogo-api-lista]');
    var template = raiz.querySelector('[data-catalogo-api-template]');
    var vazio = raiz.querySelector('[data-catalogo-api-vazio]');
    lista.replaceChildren();
    var itens = Array.isArray(modelos) ? modelos : [];
    vazio.classList.toggle('hidden', itens.length !== 0);
    itens.forEach(function (m, indice) {
        var item = template.content.firstElementChild.cloneNode(true);
        var marcar = item.querySelector('[data-api-marcar]');
        var id = 'admin-ia-catalogo-api-' + indice;
        marcar.id = id;
        marcar.value = m.modelo || '';
        marcar.setAttribute('data-nome', m.nome || '');
        marcar.setAttribute('data-modalidade', m.modalidade || '');
        marcar.disabled = !!m.no_catalogo;
        marcar.checked = false;
        item.querySelector('[data-api-rotulo]').setAttribute('for', id);
        item.querySelector('[data-api-nome]').textContent = m.nome || m.modelo || '';
        item.querySelector('[data-api-modelo]').textContent = m.modelo || '';
        item.querySelector('[data-api-modalidade]').textContent = adminIaCatalogoRotulo(raiz, 'modalidade', m.modalidade);
        item.querySelector('[data-api-no-catalogo]').classList.toggle('hidden', !m.no_catalogo);
        lista.appendChild(item);
    });
}

// REQ-356 A1: depois de uma mudança no catálogo, os campos Modelo e Modelo de imagem do formulário mostram o
// que ficou gravado no servidor (senão salvar o formulário em seguida desfaria o padrão escolhido no catálogo).
// Só sobrescreve o campo quando o valor GRAVADO mudou entre a resposta anterior e esta: o que o operador digitou e
// ainda não salvou fica (sem resposta anterior, só registra a base).
function adminIaCatalogoServidorAtualizar(servidor, anterior) {
    if (!servidor || typeof servidor !== 'object' || !anterior || typeof anterior !== 'object') return;
    [['admin-ia-modelo', 'modelo'], ['admin-ia-modelo-imagem', 'modelo_imagem']].forEach(function (par) {
        var campo = document.getElementById(par[0]);
        var valor = servidor[par[1]];
        if (campo && typeof valor === 'string' && valor !== anterior[par[1]]) campo.value = valor;
    });
}

// Modelos marcados na lista do provedor, no formato que o servidor recebe.
function adminIaCatalogoSelecionados(raiz) {
    return Array.prototype.map.call(raiz.querySelectorAll('[data-api-marcar]:checked:not(:disabled)'), function (c) {
        return { modelo: c.value, nome: c.getAttribute('data-nome') || '', modalidade: c.getAttribute('data-modalidade') || '' };
    });
}

/**
 * Liga a seção do catálogo. `enviar(opcao, dados)` devolve uma Promise com a resposta JSON do servidor (no painel,
 * POST pelo `$.ajax` com o CSRF global; nos testes, um dublê). Devolve o estado, para os testes.
 */
function adminIaCatalogoIniciar(raiz, enviar) {
    if (!raiz || typeof enviar !== 'function') return null;
    var estado = { modelos: [], api: [], editando: null, servidor: null, tipoInicial: null, outroProvedor: false };
    var servidor = raiz.getAttribute('data-servidor') || '';
    var status = raiz.querySelector('[data-catalogo-status]');
    var faltando = raiz.querySelector('[data-catalogo-faltando]');
    var avisoTipo = raiz.querySelector('[data-catalogo-aviso-tipo]');
    var editor = raiz.querySelector('[data-catalogo-editor]');
    var manual = raiz.querySelector('[data-catalogo-manual]');
    var api = raiz.querySelector('[data-catalogo-api]');
    var filtro = raiz.querySelector('[data-catalogo-api-filtro]');
    var filtroModalidade = raiz.querySelector('[data-catalogo-api-modalidade]');
    var ocupado = false;

    function avisar(mensagem, tipo) {
        status.textContent = mensagem || '';
        if (mensagem) adminIaToast({ class: tipo === 'erro' ? 'error' : 'success', message: mensagem });
    }

    function aplicar(dados) {
        estado.modelos = Array.isArray(dados.modelos) ? dados.modelos : estado.modelos;
        if (dados.servidor && typeof dados.servidor === 'object') {
            adminIaCatalogoServidorAtualizar(dados.servidor, estado.servidor);
            estado.servidor = dados.servidor;
            // Tipo diferente do que a tela abriu: a lista pode ser do provedor anterior.
            if (estado.tipoInicial === null) estado.tipoInicial = String(dados.servidor.tipo || '');
            estado.outroProvedor = String(dados.servidor.tipo || '') !== estado.tipoInicial;
            if (avisoTipo) avisoTipo.classList.toggle('hidden', !estado.outroProvedor);
        }
        adminIaCatalogoRenderizar(raiz, estado.modelos, estado.outroProvedor);
        var total = parseInt(dados.padroes_faltando, 10) || 0;
        faltando.textContent = total > 0 ? String(total) : '';
        faltando.classList.toggle('hidden', total <= 0);
    }

    function chamar(opcao, dados, botao) {
        if (ocupado) return Promise.resolve(null);
        ocupado = true;
        if (botao) { botao.disabled = true; botao.setAttribute('aria-busy', 'true'); }
        raiz.setAttribute('aria-busy', 'true');
        var corpo = Object.assign({ id: servidor }, dados || {});
        return Promise.resolve(enviar(opcao, corpo)).then(function (resposta) {
            if (!resposta || resposta.status !== 'success') {
                avisar((resposta && resposta.message) || raiz.getAttribute('data-msg-error-communication'), 'erro');
                return null;
            }
            return resposta;
        }, function (falha) {
            avisar((falha && falha.message) || raiz.getAttribute('data-msg-error-communication'), 'erro');
            return null;
        }).then(function (resposta) {
            ocupado = false;
            if (botao) { botao.disabled = false; botao.removeAttribute('aria-busy'); }
            raiz.removeAttribute('aria-busy');
            return resposta;
        });
    }

    function redesenharApi() {
        adminIaCatalogoApiRenderizar(raiz, adminIaCatalogoFiltrar(estado.api, filtro.value, filtroModalidade.value));
    }

    function fecharEditor() {
        estado.editando = null;
        editor.classList.add('hidden');
    }

    raiz.querySelector('[data-catalogo-buscar]').addEventListener('click', function () {
        chamar('modelos_buscar_api', {}, this).then(function (r) {
            if (!r) return;
            estado.api = Array.isArray(r.modelos) ? r.modelos : [];
            api.classList.remove('hidden');
            redesenharApi();
            avisar(r.message, 'sucesso');
        });
    });

    raiz.querySelector('[data-catalogo-restaurar]').addEventListener('click', function () {
        chamar('modelos_restaurar', {}, this).then(function (r) {
            if (!r) return;
            aplicar(r);
            avisar(r.message, 'sucesso');
        });
    });

    raiz.querySelector('[data-catalogo-api-adicionar]').addEventListener('click', function () {
        var escolhidos = adminIaCatalogoSelecionados(raiz);
        if (!escolhidos.length) { avisar(raiz.getAttribute('data-msg-select-none'), 'erro'); return; }
        chamar('modelos_adicionar', { origem: 'api', modelos: JSON.stringify(escolhidos) }, this).then(function (r) {
            if (!r) return;
            aplicar(r);
            var noCatalogo = {};
            escolhidos.forEach(function (m) { noCatalogo[m.modelo] = true; });
            estado.api.forEach(function (m) { if (noCatalogo[m.modelo]) m.no_catalogo = true; });
            redesenharApi();
            avisar(r.message, 'sucesso');
        });
    });

    filtro.addEventListener('input', redesenharApi);
    filtroModalidade.addEventListener('change', redesenharApi);

    manual.addEventListener('submit', function (e) {
        e.preventDefault();
        var item = {
            modelo: String(manual.elements.catalogo_modelo.value || '').trim(),
            nome: String(manual.elements.nome.value || '').trim(),
            modalidade: manual.elements.modalidade.value
        };
        chamar('modelos_adicionar', { origem: 'manual', modelos: JSON.stringify([item]) }, manual.querySelector('[type="submit"]')).then(function (r) {
            if (!r) return;
            aplicar(r);
            manual.elements.catalogo_modelo.value = '';
            manual.elements.nome.value = '';
            avisar(r.message, 'sucesso');
        });
    });

    editor.addEventListener('submit', function (e) {
        e.preventDefault();
        if (!estado.editando) return;
        chamar('modelos_editar', {
            id_modelo: estado.editando.id,
            nome: String(editor.elements.nome.value || '').trim(),
            modalidade: editor.elements.modalidade.value
        }, editor.querySelector('[type="submit"]')).then(function (r) {
            if (!r) return;
            fecharEditor();
            aplicar(r);
            avisar(r.message, 'sucesso');
        });
    });
    raiz.querySelector('[data-catalogo-editor-cancelar]').addEventListener('click', fecharEditor);

    raiz.querySelector('[data-catalogo-lista]').addEventListener('click', function (e) {
        var botao = e.target.closest('[data-item-acao]');
        var linha = botao && botao.closest('[data-catalogo-item]');
        if (!linha) return;
        var id = linha.getAttribute('data-id');
        var modelo = estado.modelos.filter(function (m) { return String(m.id) === id; })[0];
        if (!modelo) return;
        var acao = botao.getAttribute('data-item-acao');
        var concluir = function (r) { if (r) { aplicar(r); avisar(r.message, 'sucesso'); } };

        if (acao === 'editar') {
            estado.editando = modelo;
            raiz.querySelector('[data-catalogo-editor-modelo]').textContent = modelo.modelo;
            editor.elements.nome.value = modelo.nome || '';
            editor.elements.modalidade.value = modelo.modalidade;
            editor.elements.modalidade.dispatchEvent(new Event('change', { bubbles: true }));
            editor.classList.remove('hidden');
            editor.elements.nome.focus();
        } else if (acao === 'padrao') {
            if (estado.outroProvedor) return;
            chamar('modelos_padrao', { id_modelo: id }, botao).then(concluir);
        } else if (acao === 'ativar') {
            chamar('modelos_status', { id_modelo: id, status: 'A' }, botao).then(concluir);
        } else if (acao === 'desativar') {
            var dialogo = window.c2fControles && window.c2fControles.dialogo;
            // M-B: desativar o padrão avisa que outro modelo do grupo será promovido (ou que a ação será recusada).
            var texto = raiz.getAttribute(modelo.padrao ? 'data-msg-confirm-deactivate-default' : 'data-msg-confirm-deactivate');
            var pergunta = dialogo ? dialogo.confirmar(texto, { perigo: true }) : Promise.resolve(true);
            Promise.resolve(pergunta).then(function (ok) {
                if (ok) chamar('modelos_status', { id_modelo: id, status: 'I' }, botao).then(concluir);
            });
        }
    });

    // Recarrega o catálogo (BAIXO 1: depois de "Atualizar" no formulário do servidor).
    estado.recarregar = function () {
        return chamar('modelos_listar', {}).then(function (r) {
            if (!r) return;
            status.textContent = '';
            aplicar(r);
        });
    };
    estado.recarregar();

    return estado;
}

// Envio do painel: POST pelo $.ajax (o CSRF vai pelo cabeçalho global do Gestor). Erro HTTP vira mensagem limpa.
function adminIaCatalogoEnviar(opcao, dados) {
    return new Promise(function (resolver, rejeitar) {
        $.ajax({
            type: 'POST',
            url: gestor.raiz + gestor.moduloCaminho + '/',
            data: Object.assign({ ajax: 'sim', ajaxOpcao: opcao }, dados),
            dataType: 'json',
            success: resolver,
            error: function (txt) {
                if (txt.status === 401) {
                    window.open(gestor.raiz + (txt.responseJSON && txt.responseJSON.redirect ? txt.responseJSON.redirect : 'signin/'), '_self');
                    return;
                }
                rejeitar({ message: txt.responseJSON && txt.responseJSON.message ? String(txt.responseJSON.message) : '' });
            }
        });
    });
}

if (typeof module !== 'undefined' && module.exports) {
    module.exports = {
        adminIaHistoricoRenderizar: adminIaHistoricoRenderizar,
        adminIaSugestoesProvedor: adminIaSugestoesProvedor,
        adminIaAplicarSugestoes: adminIaAplicarSugestoes,
        adminIaCamposProvedor: adminIaCamposProvedor,
        adminIaCatalogoFiltrar: adminIaCatalogoFiltrar,
        adminIaCatalogoRenderizar: adminIaCatalogoRenderizar,
        adminIaCatalogoApiRenderizar: adminIaCatalogoApiRenderizar,
        adminIaCatalogoSelecionados: adminIaCatalogoSelecionados,
        adminIaCatalogoServidorAtualizar: adminIaCatalogoServidorAtualizar,
        adminIaCatalogoIniciar: adminIaCatalogoIniciar
    };
}

$(document).ready(function () {

    // ===== Provedor: sugestões nos campos de endereço e modelos =====
    (function () {
        var origem = document.getElementById('admin-ia-provedores');
        var form = document.getElementById('form-servidor-ia') || document.getElementById('form-servidor-ia-edit');
        if (!origem || !form) return;
        var provedores = {};
        try { provedores = JSON.parse(origem.getAttribute('data-provedores') || '{}'); } catch (e) { provedores = {}; }
        adminIaAplicarSugestoes(form, provedores);
        var tipo = form.querySelector('[name="tipo"]');
        if (tipo) tipo.addEventListener('change', function () { adminIaAplicarSugestoes(form, provedores); });
    })();

    // ===== Catálogo de modelos (REQ-356 / BL-070) =====
    var catalogoIa = adminIaCatalogoIniciar(document.getElementById('admin-ia-catalogo'), adminIaCatalogoEnviar);

    // ===== Página Listar =====
    $('.testar-conexao').click(function () {
        var id = $(this).data('id');
        var button = $(this);

        var data = {
            ajax: 'sim',
            ajaxOpcao: 'testar_conexao',
            id: id
        };

        $.ajax({
            type: 'POST',
            url: gestor.raiz + gestor.moduloCaminho + '/',
            data: data,
            dataType: 'json',
            beforeSend: function () {
                button.prop('disabled', true).attr('aria-busy', 'true');
                $('#gestor-listener').trigger('carregar_abrir');
            },
            success: function (dados) {
                button.prop('disabled', false).removeAttr('aria-busy');

                switch (dados.status) {
                    case 'success':
                        adminIaToast({
                            class: 'success',
                            message: dados.message
                        });
                        break;
                    case 'error':
                        adminIaToast({
                            class: 'error',
                            message: dados.message
                        });
                        break;
                    default:
                        console.log('ERROR - testar_conexao - ' + dados.status);
                }

                $('#gestor-listener').trigger('carregar_fechar');
            },
            error: function (txt) {
                button.prop('disabled', false).removeAttr('aria-busy');

                switch (txt.status) {
                    case 401: window.open(gestor.raiz + (txt.responseJSON.redirect ? txt.responseJSON.redirect : "signin/"), "_self"); break;
                    default:
                        console.log('ERROR AJAX - testar_conexao - Dados:');
                        console.log(txt);
                        adminIaToast({
                            class: 'error',
                            message: 'Erro na comunicação com o servidor'
                        });
                        $('#gestor-listener').trigger('carregar_fechar');
                }
            }
        });
    });

    $('.ativar-conexao').click(function () {
        var id = $(this).data('id');
        var button = $(this);

        var data = {
            ajax: 'sim',
            ajaxOpcao: 'ativar',
            id: id
        };

        $.ajax({
            type: 'POST',
            url: gestor.raiz + gestor.moduloCaminho + '/',
            data: data,
            dataType: 'json',
            beforeSend: function () {
                button.prop('disabled', true).attr('aria-busy', 'true');
                $('#gestor-listener').trigger('carregar_abrir');
            },
            success: function (dados) {
                button.prop('disabled', false).removeAttr('aria-busy');

                switch (dados.status) {
                    case 'success':
                        adminIaToast({
                            class: 'success',
                            message: dados.message
                        });
                        // Reload da página após 1.5 segundos
                        setTimeout(function () {
                            window.location.reload();
                        }, 1500);
                        break;
                    case 'error':
                        adminIaToast({
                            class: 'error',
                            message: dados.message
                        });
                        break;
                    default:
                        console.log('ERROR - ativar - ' + dados.status);
                }

                $('#gestor-listener').trigger('carregar_fechar');
            },
            error: function (txt) {
                button.prop('disabled', false).removeAttr('aria-busy');

                switch (txt.status) {
                    case 401: window.open(gestor.raiz + (txt.responseJSON.redirect ? txt.responseJSON.redirect : "signin/"), "_self"); break;
                    default:
                        console.log('ERROR AJAX - ativar - Dados:');
                        console.log(txt);
                        adminIaToast({
                            class: 'error',
                            message: 'Erro na comunicação com o servidor'
                        });
                        $('#gestor-listener').trigger('carregar_fechar');
                }
            }
        });
    });


    $('.desativar-conexao').click(function () {
        var id = $(this).data('id');
        var button = $(this);

        var data = {
            ajax: 'sim',
            ajaxOpcao: 'desativar',
            id: id
        };

        $.ajax({
            type: 'POST',
            url: gestor.raiz + gestor.moduloCaminho + '/',
            data: data,
            dataType: 'json',
            beforeSend: function () {
                button.prop('disabled', true).attr('aria-busy', 'true');
                $('#gestor-listener').trigger('carregar_abrir');
            },
            success: function (dados) {
                button.prop('disabled', false).removeAttr('aria-busy');

                switch (dados.status) {
                    case 'success':
                        adminIaToast({
                            class: 'success',
                            message: dados.message
                        });
                        // Reload da página após 1.5 segundos
                        setTimeout(function () {
                            window.location.reload();
                        }, 1500);
                        break;
                    case 'error':
                        adminIaToast({
                            class: 'error',
                            message: dados.message
                        });
                        break;
                    default:
                        console.log('ERROR - ativar - ' + dados.status);
                }

                $('#gestor-listener').trigger('carregar_fechar');
            },
            error: function (txt) {
                button.prop('disabled', false).removeAttr('aria-busy');

                switch (txt.status) {
                    case 401: window.open(gestor.raiz + (txt.responseJSON.redirect ? txt.responseJSON.redirect : "signin/"), "_self"); break;
                    default:
                        console.log('ERROR AJAX - ativar - Dados:');
                        console.log(txt);
                        adminIaToast({
                            class: 'error',
                            message: 'Erro na comunicação com o servidor'
                        });
                        $('#gestor-listener').trigger('carregar_fechar');
                }
            }
        });
    });


    $('.excluir-servidor').click(function () {
        var id = $(this).data('id');
        var button = $(this);

        window.c2fControles.dialogo.confirmar(adminIaMensagem('confirm-delete'), { perigo: true }).then(function (confirmado) {
            if (!confirmado) return;

            var data = {
                ajax: 'sim',
                ajaxOpcao: 'excluir',
                id: id
            };

            $.ajax({
                type: 'POST',
                url: gestor.raiz + gestor.moduloCaminho + '/',
                data: data,
                dataType: 'json',
                beforeSend: function () {
                    button.prop('disabled', true).attr('aria-busy', 'true');
                    $('#gestor-listener').trigger('carregar_abrir');
                },
                success: function (dados) {
                    button.prop('disabled', false).removeAttr('aria-busy');

                    switch (dados.status) {
                        case 'success':
                            adminIaToast({
                                class: 'success',
                                message: dados.message
                            });
                            // Redirecionar para a página de listagem após 1.5 segundos
                            setTimeout(function () {
                                window.location.href = gestor.raiz + 'admin-ia/listar/';
                            }, 1500);
                            break;
                        case 'error':
                            adminIaToast({
                                class: 'error',
                                message: dados.message
                            });
                            break;
                        default:
                            console.log('ERROR - excluir - ' + dados.status);
                    }

                    $('#gestor-listener').trigger('carregar_fechar');
                },
                error: function (txt) {
                    button.prop('disabled', false).removeAttr('aria-busy');

                    switch (txt.status) {
                        case 401: window.open(gestor.raiz + (txt.responseJSON.redirect ? txt.responseJSON.redirect : "signin/"), "_self"); break;
                        default:
                            console.log('ERROR AJAX - excluir - Dados:');
                            console.log(txt);
                            adminIaToast({
                                class: 'error',
                                message: 'Erro na comunicação com o servidor'
                            });
                            $('#gestor-listener').trigger('carregar_fechar');
                    }
                }
            });
        });
    });

    // ===== Página Adicionar =====
    $('#form-servidor-ia').submit(function (e) {
        e.preventDefault();

        var formData = $(this).serializeArray();
        var testarConexao = $('input[name="testar_conexao"]').is(':checked');

        var data = {
            ajax: 'sim',
            ajaxOpcao: 'salvar',
            nome: formData.find(item => item.name === 'nome').value,
            tipo: formData.find(item => item.name === 'tipo').value,
            chave_api: formData.find(item => item.name === 'chave_api').value,
            padrao: formData.find(item => item.name === 'padrao') ? 'on' : 'off'
        };
        Object.assign(data, adminIaCamposProvedor(this));

        $.ajax({
            type: 'POST',
            url: gestor.raiz + gestor.moduloCaminho + '/',
            data: data,
            dataType: 'json',
            beforeSend: function () {
                $('.js-submit').prop('disabled', true).attr('aria-busy', 'true');
                $('#gestor-listener').trigger('carregar_abrir');
            },
            success: function (dados) {
                $('.js-submit').prop('disabled', false).removeAttr('aria-busy');

                switch (dados.status) {
                    case 'success':
                        adminIaToast({
                            class: 'success',
                            message: dados.message
                        });

                        if (testarConexao) {
                            // Testar conexão após salvar
                            setTimeout(function () {
                                testarConexaoAposSalvar(dados.id);
                            }, 1000);
                        } else {
                            setTimeout(function () {
                                window.location.href = gestor.raiz + 'admin-ia/listar/';
                            }, 1500);
                        }
                        break;
                    case 'error':
                        adminIaToast({
                            class: 'error',
                            message: dados.message
                        });
                        break;
                    default:
                        console.log('ERROR - salvar - ' + dados.status);
                }

                $('#gestor-listener').trigger('carregar_fechar');
            },
            error: function (txt) {
                $('.js-submit').prop('disabled', false).removeAttr('aria-busy');

                switch (txt.status) {
                    case 401: window.open(gestor.raiz + (txt.responseJSON.redirect ? txt.responseJSON.redirect : "signin/"), "_self"); break;
                    default:
                        console.log('ERROR AJAX - salvar - Dados:');
                        console.log(txt);
                        adminIaToast({
                            class: 'error',
                            message: 'Erro na comunicação com o servidor'
                        });
                        $('#gestor-listener').trigger('carregar_fechar');
                }
            }
        });
    });

    // ===== Página Editar =====
    // Carregar histórico de testes
    if ($('#historico-testes').length) {
        carregarHistoricoTestes();
    }

    $('#form-servidor-ia-edit').submit(function (e) {
        e.preventDefault();

        var formData = $(this).serializeArray();
        var testarConexao = $('input[name="testar_conexao"]').is(':checked');

        var data = {
            ajax: 'sim',
            ajaxOpcao: 'editar',
            id: formData.find(item => item.name === 'id').value,
            nome: formData.find(item => item.name === 'nome').value,
            tipo: formData.find(item => item.name === 'tipo').value,
            chave_api: formData.find(item => item.name === 'chave_api').value,
            padrao: formData.find(item => item.name === 'padrao') ? 'on' : 'off'
        };
        Object.assign(data, adminIaCamposProvedor(this));

        $.ajax({
            type: 'POST',
            url: gestor.raiz + gestor.moduloCaminho + '/',
            data: data,
            dataType: 'json',
            beforeSend: function () {
                $('.js-submit').prop('disabled', true).attr('aria-busy', 'true');
                $('#gestor-listener').trigger('carregar_abrir');
            },
            success: function (dados) {
                $('.js-submit').prop('disabled', false).removeAttr('aria-busy');

                switch (dados.status) {
                    case 'success':
                        adminIaToast({
                            class: 'success',
                            message: dados.message
                        });

                        if (catalogoIa) catalogoIa.recarregar();

                        if (testarConexao) {
                            // Testar conexão após salvar
                            setTimeout(function () {
                                testarConexaoAtual();
                            }, 1000);
                        }
                        break;
                    case 'error':
                        adminIaToast({
                            class: 'error',
                            message: dados.message
                        });
                        break;
                    default:
                        console.log('ERROR - editar - ' + dados.status);
                }

                $('#gestor-listener').trigger('carregar_fechar');
            },
            error: function (txt) {
                $('.js-submit').prop('disabled', false).removeAttr('aria-busy');

                switch (txt.status) {
                    case 401: window.open(gestor.raiz + (txt.responseJSON.redirect ? txt.responseJSON.redirect : "signin/"), "_self"); break;
                    default:
                        console.log('ERROR AJAX - editar - Dados:');
                        console.log(txt);
                        adminIaToast({
                            class: 'error',
                            message: 'Erro na comunicação com o servidor'
                        });
                        $('#gestor-listener').trigger('carregar_fechar');
                }
            }
        });
    });

    function testarConexaoAtual(id = null) {
        if (!id) {
            id = $('input[name="id"]').val();
        }

        var data = {
            ajax: 'sim',
            ajaxOpcao: 'testar_conexao',
            id: id
        };

        $.ajax({
            type: 'POST',
            url: gestor.raiz + gestor.moduloCaminho + '/',
            data: data,
            dataType: 'json',
            beforeSend: function () {
                $('#gestor-listener').trigger('carregar_abrir');
            },
            success: function (dados) {
                switch (dados.status) {
                    case 'success':
                        adminIaToast({
                            class: 'success',
                            message: 'Conexão testada: ' + dados.message
                        });
                        break;
                    case 'error':
                        adminIaToast({
                            class: 'warning',
                            message: 'Erro no teste de conexão: ' + dados.message
                        });
                        break;
                    default:
                        console.log('ERROR - testar_conexao_atual - ' + dados.status);
                }

                $('#gestor-listener').trigger('carregar_fechar');
            },
            error: function (txt) {
                switch (txt.status) {
                    case 401: window.open(gestor.raiz + (txt.responseJSON.redirect ? txt.responseJSON.redirect : "signin/"), "_self"); break;
                    default:
                        console.log('ERROR AJAX - testar_conexao_atual - Dados:');
                        console.log(txt);
                        adminIaToast({
                            class: 'warning',
                            message: 'Erro na comunicação para teste de conexão'
                        });
                        $('#gestor-listener').trigger('carregar_fechar');
                }
            }
        });
    }

    function testarConexaoAposSalvar(id) {
        var data = {
            ajax: 'sim',
            ajaxOpcao: 'testar_conexao',
            id: id
        };

        $.ajax({
            type: 'POST',
            url: gestor.raiz + gestor.moduloCaminho + '/',
            data: data,
            dataType: 'json',
            beforeSend: function () {
                $('#gestor-listener').trigger('carregar_abrir');
            },
            success: function (dados) {
                switch (dados.status) {
                    case 'success':
                        adminIaToast({
                            class: 'success',
                            message: 'Conexão testada: ' + dados.message
                        });
                        break;
                    case 'error':
                        adminIaToast({
                            class: 'warning',
                            message: 'Servidor salvo, mas erro no teste: ' + dados.message
                        });
                        break;
                    default:
                        console.log('ERROR - testar_conexao_apos_salvar - ' + dados.status);
                }

                setTimeout(function () {
                    window.location.href = gestor.raiz + 'admin-ia/listar/';
                }, 2000);

                $('#gestor-listener').trigger('carregar_fechar');
            },
            error: function (txt) {
                switch (txt.status) {
                    case 401: window.open(gestor.raiz + (txt.responseJSON.redirect ? txt.responseJSON.redirect : "signin/"), "_self"); break;
                    default:
                        console.log('ERROR AJAX - testar_conexao_apos_salvar - Dados:');
                        console.log(txt);
                        adminIaToast({
                            class: 'warning',
                            message: 'Servidor salvo, mas erro na comunicação para teste'
                        });
                        setTimeout(function () {
                            window.location.href = gestor.raiz + 'admin-ia/listar/';
                        }, 2000);
                        $('#gestor-listener').trigger('carregar_fechar');
                }
            }
        });
    }

    function carregarHistoricoTestes() {
        var id = $('input[name="id"]').val();
        var lista = document.getElementById('historico-testes');
        var template = document.getElementById('admin-ia-history-template');
        if (!lista || !template) return;

        var data = {
            ajax: 'sim',
            ajaxOpcao: 'historico_testes',
            id: id
        };

        $.ajax({
            type: 'POST',
            url: gestor.raiz + gestor.moduloCaminho + '/',
            data: data,
            dataType: 'json',
            beforeSend: function () {
                lista.setAttribute('aria-busy', 'true');
            },
            success: function (dados) {
                lista.removeAttribute('aria-busy');
                if (dados.status === 'success') {
                    adminIaHistoricoRenderizar(lista, template, dados.historico, adminIaMensagem('history-empty'));
                } else {
                    lista.replaceChildren();
                    lista.textContent = adminIaMensagem('error-history') + (dados.message ? ' ' + dados.message : '');
                }
            },
            error: function (txt) {
                lista.removeAttribute('aria-busy');
                console.log('ERROR AJAX - historico_testes - Dados:');
                console.log(txt);
                lista.textContent = adminIaMensagem('error-history');
            }
        });
    }

});

// ===== Salvar Modelos Globais =====
function salvarModelosGlobais() {
    var enabledModels = [];
    $('#form-global-models input[name="global_model[]"]:checked').each(function () {
        enabledModels.push($(this).val());
    });

    var data = {
        ajax: 'sim',
        ajaxOpcao: 'salvar_modelos_globais',
        enabled_models: JSON.stringify(enabledModels)
    };

    var btn = $('#btn-save-global-models');

    $.ajax({
        type: 'POST',
        url: gestor.raiz + gestor.moduloCaminho + '/',
        data: data,
        dataType: 'json',
        beforeSend: function () {
            btn.prop('disabled', true).attr('aria-busy', 'true');
        },
        success: function (dados) {
            btn.prop('disabled', false).removeAttr('aria-busy');
            if (dados.status === 'success') {
                adminIaToast({ class: 'success', message: dados.message });
            } else {
                adminIaToast({ class: 'error', message: dados.message || 'Erro desconhecido' });
            }
        },
        error: function (txt) {
            btn.prop('disabled', false).removeAttr('aria-busy');
            if (txt.status === 401 && txt.responseJSON && txt.responseJSON.redirect) {
                window.open(gestor.raiz + txt.responseJSON.redirect, '_self');
            } else {
                adminIaToast({ class: 'error', message: 'Erro na comunicação com o servidor' });
            }
        }
    });
}
