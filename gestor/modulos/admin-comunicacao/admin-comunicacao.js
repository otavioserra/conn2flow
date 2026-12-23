/**
 * Painel de comunicação (REQ-304 / BATCH-313).
 *
 * Fila & histórico (listagem paginada, filtros, preview isolado, reenvio e cancelamento) e
 * configurações da fila + redirecionamento de teste. Todo texto visível vem de atributos data-*
 * preenchidos com variáveis do sistema — nenhum literal de interface mora neste arquivo.
 *
 * O preview do HTML enviado vai para um iframe `sandbox=""` via `srcdoc`: sem scripts, sem
 * formulários e sem a origem do painel, então o conteúdo da mensagem não alcança a sessão.
 */
(function iniciarPainelComunicacao() {
    'use strict';

    // O marcador `<!-- pagina#js -->` fica no <head> dos layouts do gestor (REQ-038).
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', iniciarPainelComunicacao, { once: true });
        return;
    }

    var painel = document.getElementById('admin-comunicacao-painel');
    if (!painel) return;

    var rotulos = painel.dataset;

    var estado = {
        pagina: 1,
        paginas: 1,
        total: 0,
        itens: [],
        aberto: null,
        buscaTimer: null,
        config: lerJson(rotulos.config, {}),
        canais: lerJson(rotulos.canais, []),
        disponivel: rotulos.tabelaDisponivel === '1'
    };

    var el = {
        mensagem: document.getElementById('com-mensagem'),
        banner: document.getElementById('com-banner'),
        bannerTexto: document.getElementById('com-banner-texto'),
        corpo: document.getElementById('com-tabela-corpo'),
        info: document.getElementById('com-paginacao-info'),
        anterior: document.getElementById('com-pagina-anterior'),
        proxima: document.getElementById('com-pagina-proxima'),
        atualizar: document.getElementById('com-btn-atualizar'),
        busca: document.getElementById('com-filtro-busca'),
        status: document.getElementById('com-filtro-status'),
        canal: document.getElementById('com-filtro-canal'),
        de: document.getElementById('com-filtro-de'),
        ate: document.getElementById('com-filtro-ate'),
        statEnviados: document.getElementById('com-stat-enviados'),
        statFila: document.getElementById('com-stat-fila'),
        statFalhas: document.getElementById('com-stat-falhas'),
        statLimite: document.getElementById('com-stat-limite'),
        formConfig: document.getElementById('com-form-config'),
        cfgModo: document.getElementById('com-cfg-modo'),
        cfgRate: document.getElementById('com-cfg-rate'),
        cfgTentativas: document.getElementById('com-cfg-tentativas'),
        cfgRetencao: document.getElementById('com-cfg-retencao'),
        cfgRedirect: document.getElementById('com-cfg-redirect'),
        cfgAmbiente: document.getElementById('com-cfg-ambiente'),
        btnSalvar: document.getElementById('com-btn-salvar'),
        formTeste: document.getElementById('com-form-teste'),
        testeDestino: document.getElementById('com-teste-destino'),
        btnTestar: document.getElementById('com-btn-testar'),
        modal: document.getElementById('com-modal'),
        modalTitulo: document.getElementById('com-modal-titulo'),
        modalFechar: document.getElementById('com-modal-fechar'),
        detDestinatario: document.getElementById('com-det-destinatario'),
        detOriginal: document.getElementById('com-det-original'),
        detRemetente: document.getElementById('com-det-remetente'),
        detStatus: document.getElementById('com-det-status'),
        detTentativas: document.getElementById('com-det-tentativas'),
        detDatas: document.getElementById('com-det-datas'),
        detAnexos: document.getElementById('com-det-anexos'),
        detErro: document.getElementById('com-det-erro'),
        detPreview: document.getElementById('com-det-preview'),
        detCancelar: document.getElementById('com-det-cancelar'),
        detReenviar: document.getElementById('com-det-reenviar')
    };

    // ===== Utilidades

    function lerJson(valor, padrao) {
        if (!valor) return padrao;
        try {
            return JSON.parse(valor);
        } catch (e) {
            return padrao;
        }
    }

    function escapar(texto) {
        var div = document.createElement('div');
        div.textContent = texto === null || texto === undefined ? '' : String(texto);
        return div.innerHTML;
    }

    function nada(texto) {
        return texto ? texto : rotulos.labelNone;
    }

    function rotuloStatus(status) {
        var mapa = {
            pendente: rotulos.labelStatusPendente,
            enviando: rotulos.labelStatusEnviando,
            enviado: rotulos.labelStatusEnviado,
            falhou: rotulos.labelStatusFalhou,
            cancelado: rotulos.labelStatusCancelado
        };
        return mapa[status] || status;
    }

    function classeStatus(status) {
        if (status === 'enviado') return 'bg-emerald-50 text-emerald-700 ring-emerald-600/20';
        if (status === 'falhou') return 'bg-rose-50 text-rose-700 ring-rose-600/20';
        if (status === 'pendente') return 'bg-sky-50 text-sky-800 ring-sky-600/20';
        if (status === 'enviando') return 'bg-amber-50 text-amber-800 ring-amber-600/20';
        return 'bg-slate-100 text-slate-600 ring-slate-500/20';
    }

    function rotuloCanal(id) {
        for (var i = 0; i < estado.canais.length; i++) {
            if (estado.canais[i].id === id) return estado.canais[i].rotulo;
        }
        return id;
    }

    function formatarData(valor) {
        return valor ? String(valor).replace('T', ' ').slice(0, 16) : '';
    }

    function texto(modelo, valores) {
        var saida = String(modelo || '');
        Object.keys(valores).forEach(function (chave) {
            saida = saida.split('#' + chave + '#').join(valores[chave]);
        });
        return saida;
    }

    // REQ-352: alerta em linha da UI 3.0 (`.c2fc-alerta`), no lugar das cores montadas à mão.
    function mostrarMensagem(conteudo, erro) {
        if (!el.mensagem) return;
        el.mensagem.textContent = conteudo;
        el.mensagem.className = 'c2fc-alerta mb-4 ' + (erro ? 'c2fc-alerta-erro' : 'c2fc-alerta-sucesso');
    }

    function limparMensagem() {
        if (!el.mensagem) return;
        el.mensagem.textContent = '';
        el.mensagem.className = 'c2fc-alerta mb-4 hidden';
    }

    /**
     * REQ-352: confirmação pelo diálogo da UI 3.0 (assíncrono). O painel administrativo sempre carrega os
     * controles; se faltarem, a ação NÃO segue (nada é cancelado ou reenviado sem confirmação).
     */
    function confirmarAcao(mensagem, perigo) {
        if (!window.c2fControles || !window.c2fControles.dialogo) return Promise.resolve(false);
        return window.c2fControles.dialogo.confirmar(mensagem, { perigo: !!perigo });
    }

    // ===== Transporte (contrato AJAX do Gestor: `ajax=sim`; o global.js injeta o X-CSRF-Token)

    function chamar(ajaxOpcao, dados) {
        var params = new URLSearchParams({ opcao: 'painel', ajax: 'sim', ajaxOpcao: ajaxOpcao });
        if (dados) {
            Object.keys(dados).forEach(function (chave) {
                params.set(chave, dados[chave] === null || dados[chave] === undefined ? '' : dados[chave]);
            });
        }

        return fetch(window.location.pathname, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: params
        }).then(function (resposta) {
            if (resposta.status === 401) {
                window.location.href = (window.gestor && window.gestor.raiz ? window.gestor.raiz : '/') + 'signin/';
                throw new Error('unauthorized');
            }
            if (resposta.ok) return resposta.json();
            // A recusa traz a explicação no corpo.
            return resposta.json().catch(function () { throw new Error('HTTP ' + resposta.status); });
        }).then(function (json) {
            if (!json || json.status !== 'Ok') {
                var recusa = new Error((json && json.message) || rotulos.msgGenericError);
                recusa.corpo = json || {};
                throw recusa;
            }
            return json;
        });
    }

    // REQ-360 (Frente 2.4): cards de resumo com `[data-c2f-numero]` + `tabular-nums`. A carga inicial
    // já vem com o número final do servidor (a hidratação de controles.js só registra o estado, sem
    // reescrever o texto nem animar: sem flash/LCP); no refresh por AJAX o número conta do valor
    // registrado até o novo via `c2fControles.movimento.numero`
    // (instantâneo sob reduced motion). Sem a camada de movimento, grava o texto como antes.
    // O card de limite ("usados / limite") é composto e segue só texto.
    function escreverNumero(no, valor) {
        if (!no) return;
        var mov = window.c2fControles && window.c2fControles.movimento;
        var alvo = Number(valor);
        if (mov && typeof mov.numero === 'function' && no.hasAttribute('data-c2f-numero') &&
            valor !== null && valor !== undefined && String(valor).trim() !== '' && isFinite(alvo)) {
            no.setAttribute('data-c2f-numero', String(alvo));
            mov.numero(no, alvo);
            return;
        }
        no.textContent = valor;
    }

    function aplicarEstatisticas(stats) {
        if (!stats) return;
        escreverNumero(el.statEnviados, stats.enviados_hoje);
        escreverNumero(el.statFila, stats.na_fila);
        escreverNumero(el.statFalhas, stats.falhas);
        el.statLimite.textContent = stats.usados_minuto + ' / ' + stats.limite_minuto;
    }

    function aplicarBanner(textoBanner, config) {
        if (!el.banner) return;
        var base = 'mb-4 rounded-lg border-2 px-4 py-3 text-sm font-medium ';
        if (config.redirect_ativo) {
            el.banner.className = base + 'border-amber-300 bg-amber-50 text-amber-900';
        } else if (config.redirect_bloqueado) {
            el.banner.className = base + 'border-rose-300 bg-rose-50 text-rose-900';
        } else {
            el.banner.className = base + 'hidden';
        }
        el.bannerTexto.textContent = textoBanner || '';
    }

    // ===== Listagem

    function filtros() {
        return {
            status: el.status.value,
            canal: el.canal.value,
            busca: el.busca.value.trim(),
            data_de: el.de.value,
            data_ate: el.ate.value,
            pagina: estado.pagina
        };
    }

    function carregar() {
        if (!estado.disponivel) {
            renderizar();
            return Promise.resolve();
        }
        // `listar` é opção reservada do núcleo (interface_ajax_finalizar).
        return chamar('mensagens', filtros()).then(function (json) {
            estado.itens = json.data.itens || [];
            estado.pagina = json.data.pagina || 1;
            estado.paginas = json.data.paginas || 1;
            estado.total = json.data.total || 0;
            aplicarEstatisticas(json.data.estatisticas);
            renderizar();
        }).catch(function (erro) {
            mostrarMensagem(erro.message, true);
        });
    }

    function botaoAcao(acao, id, rotulo, primario, dica) {
        // REQ-365: dica UI 3.0 (efeito da ação) + aria-label igual ao rótulo visível.
        return '<button type="button" class="c2fc-botao c2fc-botao-pequeno' + (primario ? ' c2fc-botao-primario' : '') + '"'
            + ' data-acao="' + acao + '" data-id="' + id + '"'
            + (dica ? ' data-c2f-dica="' + escapar(dica) + '"' : '')
            + ' aria-label="' + escapar(rotulo) + '">' + escapar(rotulo) + '</button>';
    }

    function renderizar() {
        if (!estado.itens.length) {
            el.corpo.innerHTML = '<tr><td colspan="6" class="px-4 py-8 text-center text-slate-500">' + escapar(rotulos.msgEmpty) + '</td></tr>';
        } else {
            el.corpo.innerHTML = estado.itens.map(function (item) {
                var destino = '<div class="break-all text-slate-900">' + escapar(item.destinatario) + '</div>';
                if (item.destinatario_original) {
                    destino += '<div class="break-all text-xs text-amber-700">' + escapar(texto(rotulos.msgRedirectedFrom, { original: item.destinatario_original })) + '</div>';
                }

                var status = '<span class="inline-flex items-center rounded-md px-2 py-1 text-xs font-medium ring-1 ring-inset ' + classeStatus(item.status) + '">' + escapar(rotuloStatus(item.status)) + '</span>'
                    + '<div class="mt-1 text-xs text-slate-500">' + escapar(texto(rotulos.msgAttempts, { n: item.tentativas, max: item.max_tentativas })) + '</div>';
                if (item.status === 'pendente' && item.proxima_tentativa_em) {
                    status += '<div class="text-xs text-slate-500">' + escapar(texto(rotulos.msgNextTry, { data: formatarData(item.proxima_tentativa_em) })) + '</div>';
                }
                if (item.erro_ultimo && item.status !== 'enviado') {
                    status += '<div class="mt-1 max-w-xs truncate text-xs text-rose-700" title="' + escapar(item.erro_ultimo) + '">' + escapar(item.erro_ultimo) + '</div>';
                }

                var acoes = botaoAcao('ver', item.id, rotulos.labelView, false, rotulos.tipView);
                if (item.status === 'falhou' || item.status === 'enviado') acoes += ' ' + botaoAcao('reenviar', item.id, rotulos.labelResend, true, rotulos.tipResend);
                if (item.status === 'pendente') acoes += ' ' + botaoAcao('cancelar', item.id, rotulos.labelCancel, false, rotulos.tipCancel);

                return '<tr class="align-top hover:bg-slate-50">'
                    + '<td class="px-4 py-3 whitespace-nowrap text-slate-600">' + escapar(formatarData(item.data_criacao)) + '</td>'
                    + '<td class="px-4 py-3 whitespace-nowrap text-slate-600">' + escapar(rotuloCanal(item.canal)) + '</td>'
                    + '<td class="px-4 py-3">' + destino + '</td>'
                    + '<td class="px-4 py-3 text-slate-900">' + escapar(item.assunto) + '</td>'
                    + '<td class="px-4 py-3">' + status + '</td>'
                    + '<td class="px-4 py-3 text-right whitespace-nowrap">' + acoes + '</td>'
                    + '</tr>';
            }).join('');
        }

        el.info.textContent = texto(rotulos.msgPage, { pagina: estado.pagina, paginas: estado.paginas, total: estado.total });
        el.anterior.disabled = estado.pagina <= 1;
        el.proxima.disabled = estado.pagina >= estado.paginas;
    }

    // ===== Ações

    function cancelar(id) {
        return confirmarAcao(rotulos.msgConfirmCancel, true).then(function (confirmado) {
            if (!confirmado) return;
            return chamar('cancelar', { id: id }).then(function (json) {
                mostrarMensagem(json.message, false);
                fecharModal();
                return carregar();
            }).catch(function (erro) {
                mostrarMensagem(erro.message, true);
            });
        });
    }

    function reenviar(id) {
        function enviar(dados) {
            return chamar('reenviar', dados).then(function (json) {
                mostrarMensagem(json.message, false);
                fecharModal();
                return carregar();
            }).catch(function (erro) {
                // REQ-407: falha antiga que pode ser um teste e iria a uma pessoa real.
                if (dados.confirmado || !erro.corpo || erro.corpo.code !== 'REENVIO_SEM_PROVA') {
                    mostrarMensagem(erro.message, true);
                    return;
                }
                return confirmarAcao(erro.message, true).then(function (confirmado) {
                    if (confirmado) return enviar({ id: id, confirmado: 'true' });
                });
            });
        }
        return confirmarAcao(rotulos.msgConfirmResend, false).then(function (confirmado) {
            if (confirmado) return enviar({ id: id });
        });
    }

    function abrirModal(id) {
        chamar('detalhe', { id: id }).then(function (json) {
            var d = json.data;
            estado.aberto = d;

            el.modalTitulo.textContent = d.assunto || rotulos.labelNone;
            el.detDestinatario.textContent = nada(d.destinatario);
            el.detOriginal.textContent = nada(d.destinatario_original);
            el.detRemetente.textContent = nada(d.remetente);
            el.detStatus.textContent = rotuloStatus(d.status) + ' · ' + rotuloCanal(d.canal);
            el.detTentativas.textContent = texto(rotulos.msgAttempts, { n: d.tentativas, max: d.max_tentativas });
            el.detDatas.textContent = formatarData(d.data_criacao) + (d.enviado_em ? ' → ' + formatarData(d.enviado_em) : '');
            el.detAnexos.textContent = d.anexos && d.anexos.length ? d.anexos.join(', ') : rotulos.labelNone;
            el.detErro.textContent = nada(d.erro_ultimo);
            el.detPreview.srcdoc = d.html || '';

            el.detCancelar.classList.toggle('hidden', d.status !== 'pendente');
            el.detReenviar.classList.toggle('hidden', d.status !== 'falhou' && d.status !== 'enviado');

            // REQ-352: modal nativo (<dialog>): foco preso, Esc e clique fora fecham (controles.js).
            if (typeof el.modal.showModal === 'function') {
                if (!el.modal.open) el.modal.showModal();
            } else {
                el.modal.setAttribute('open', '');
            }
        }).catch(function (erro) {
            mostrarMensagem(erro.message, true);
        });
    }

    function limparDetalhe() {
        el.detPreview.srcdoc = '';
        estado.aberto = null;
    }

    function fecharModal() {
        if (typeof el.modal.close === 'function') {
            if (el.modal.open) el.modal.close();
        } else {
            el.modal.removeAttribute('open');
        }
        limparDetalhe();
    }

    // ===== Configurações

    function preencherConfig(config) {
        estado.config = config;
        el.cfgModo.value = config.modo || 'hibrido';
        el.cfgRate.value = config.rate_limit;
        el.cfgTentativas.value = config.max_tentativas;
        el.cfgRetencao.value = config.retencao_dias;
        el.cfgRedirect.value = config.mail_redirect_to || '';
        el.cfgAmbiente.textContent = config.ambiente || '';
    }

    /**
     * REQ-407: a versão recusa a tela aberta antes de outra gravação, e o servidor pede confirmação antes de mudar o
     * redirecionamento com e-mails na fila. Nas recusas nada é gravado e os campos ficam como estão.
     */
    function salvarConfig(evento, extra) {
        if (evento) evento.preventDefault();
        el.btnSalvar.disabled = true;
        var redirecionar = el.cfgRedirect.value.trim();
        return chamar('salvar', Object.assign({
            versao: estado.config.versao,
            modo: el.cfgModo.value,
            rate_limit: el.cfgRate.value,
            max_tentativas: el.cfgTentativas.value,
            retencao_dias: el.cfgRetencao.value
        }, redirecionar !== (estado.config.mail_redirect_to || '') ? { mail_redirect_to: redirecionar } : {}, extra)).then(function (json) {
            preencherConfig(json.data.config);
            aplicarBanner(json.data.banner, json.data.config);
            aplicarEstatisticas(json.data.estatisticas);
            mostrarMensagem(json.message, false);
        }).catch(function (erro) {
            var corpo = erro.corpo || {};
            if (corpo.code === 'REAUTH_INVALID' || (corpo.code === 'REAUTH_REQUIRED' && !(extra && extra.reautenticacao_senha))) {
                return pedirSenha(corpo.code === 'REAUTH_INVALID' ? erro.message : '').then(function (senha) {
                    if (senha !== null) return salvarConfig(null, Object.assign({}, extra, { reautenticacao_senha: senha }));
                    mostrarMensagem(rotulos.msgReauthCancelled, true);
                });
            }
            if (corpo.code !== 'REDIRECIONAMENTO_CONFIRMAR') {
                mostrarMensagem(erro.message, true);
                return;
            }
            return confirmarAcao(erro.message, true).then(function (confirmado) {
                if (confirmado) return salvarConfig(null, Object.assign({}, extra, { redirecionamento_confirmacao: corpo.confirmacao }));
                mostrarMensagem(corpo.cancelado, true);
            });
        }).then(function () {
            el.btnSalvar.disabled = false;
        });
    }

    /** Resolve com a senha digitada ou `null` (cancelou ou Esc). O campo é sempre esvaziado. */
    function pedirSenha(erro) {
        return new Promise(function (resolver) {
            var janela = document.getElementById('com-reauth');
            var campo = document.getElementById('com-reauth-senha');
            var aviso = document.getElementById('com-reauth-erro');
            var form = document.getElementById('com-reauth-form');
            var senha = null;
            function enviar(evento) {
                evento.preventDefault();
                senha = campo.value;
                janela.close();
            }
            function cancelar() { janela.close(); }
            form.addEventListener('submit', enviar);
            document.getElementById('com-reauth-cancelar').addEventListener('click', cancelar);
            janela.addEventListener('close', function () {
                form.removeEventListener('submit', enviar);
                document.getElementById('com-reauth-cancelar').removeEventListener('click', cancelar);
                campo.value = '';
                resolver(senha);
            }, { once: true });
            campo.value = '';
            aviso.textContent = erro;
            aviso.hidden = !erro;
            janela.showModal();
            campo.focus();
        });
    }

    function enviarTeste(evento) {
        evento.preventDefault();
        el.btnTestar.disabled = true;
        chamar('testar', { destino: el.testeDestino.value.trim() }).then(function (json) {
            mostrarMensagem(json.message, false);
            aplicarEstatisticas(json.data.estatisticas);
            return carregar();
        }).catch(function (erro) {
            mostrarMensagem(erro.message, true);
        }).then(function () {
            el.btnTestar.disabled = false;
        });
    }

    // ===== Abas

    function trocarAba(aba) {
        painel.querySelectorAll('[data-aba]').forEach(function (botao) {
            var ativa = botao.dataset.aba === aba;
            botao.setAttribute('aria-selected', ativa ? 'true' : 'false');
            // REQ-361 (A2): só troca as classes de estado; atribuir `className` apagava `c2fc-aba` e as do
            // indicador FLIP que o controle de abas põe no botão, e o indicador não deslizava na 1ª troca.
            var base = ['-mb-px', 'border-b-2', 'px-4', 'py-2', 'text-sm'];
            var ligadas = ativa ? ['border-sky-700', 'font-semibold', 'text-sky-800'] : ['border-transparent', 'font-medium', 'text-slate-600', 'hover:text-slate-900'];
            var desligadas = ativa ? ['border-transparent', 'font-medium', 'text-slate-600', 'hover:text-slate-900'] : ['border-sky-700', 'font-semibold', 'text-sky-800'];
            botao.classList.remove.apply(botao.classList, desligadas);
            botao.classList.add.apply(botao.classList, base.concat(ligadas));
        });
        painel.querySelectorAll('[data-painel]').forEach(function (bloco) {
            bloco.classList.toggle('hidden', bloco.dataset.painel !== aba);
        });
    }

    // ===== Eventos

    function filtrar() {
        estado.pagina = 1;
        limparMensagem();
        carregar();
    }

    estado.canais.forEach(function (canal) {
        var opcao = document.createElement('option');
        opcao.value = canal.id;
        opcao.textContent = canal.rotulo;
        el.canal.appendChild(opcao);
    });

    [el.status, el.canal, el.de, el.ate].forEach(function (campo) {
        campo.addEventListener('change', filtrar);
    });

    el.busca.addEventListener('input', function () {
        clearTimeout(estado.buscaTimer);
        estado.buscaTimer = setTimeout(filtrar, 350);
    });

    el.anterior.addEventListener('click', function () {
        if (estado.pagina > 1) { estado.pagina--; carregar(); }
    });
    el.proxima.addEventListener('click', function () {
        if (estado.pagina < estado.paginas) { estado.pagina++; carregar(); }
    });
    el.atualizar.addEventListener('click', function () { limparMensagem(); carregar(); });

    el.corpo.addEventListener('click', function (evento) {
        var botao = evento.target.closest('button[data-acao]');
        if (!botao) return;
        var id = botao.dataset.id;
        if (botao.dataset.acao === 'ver') abrirModal(id);
        else if (botao.dataset.acao === 'reenviar') reenviar(id);
        else if (botao.dataset.acao === 'cancelar') cancelar(id);
    });

    el.modalFechar.addEventListener('click', fecharModal);
    // Esc e o clique fora fecham o <dialog> sem passar por fecharModal: limpar o detalhe no `close`.
    el.modal.addEventListener('close', limparDetalhe);
    el.detCancelar.addEventListener('click', function () { if (estado.aberto) cancelar(estado.aberto.id); });
    el.detReenviar.addEventListener('click', function () { if (estado.aberto) reenviar(estado.aberto.id); });

    painel.querySelectorAll('[data-aba]').forEach(function (botao) {
        botao.addEventListener('click', function () { trocarAba(botao.dataset.aba); });
    });

    el.formConfig.addEventListener('submit', salvarConfig);
    el.formTeste.addEventListener('submit', enviarTeste);

    preencherConfig(estado.config);
    carregar();
})();
