/**
 * Runtime da interface administrativa em Tailwind (req-118 / BATCH-119).
 *
 * Substitui o `interface.js` legado nas requisições resolvidas como Tailwind puro. O legado chama
 * `$.fn.modal` do Fomantic em 16 pontos, sem guarda: com o Fomantic fora da página, ele quebraria
 * no primeiro alerta ou no modal de Área Restrita — que é uma trava de credenciais.
 *
 * **O contrato de dados é o MESMO.** Ele lê `gestor.interface.regrasValidacao` no formato do
 * validador do Fomantic (`{campo:{identifier,rules:[{type,prompt}]}}`) e responde aos mesmos eventos de
 * `#gestor-listener`. Por isso nenhuma função PHP que monta regra de validação precisou mudar —
 * `interface_formulario_validacao()` continua emitindo exatamente o que emitia.
 *
 * jQuery continua presente na página (é incluído incondicionalmente pelo core) e é usado apenas para
 * INTEROPERAR com quem dispara `$('#gestor-listener').trigger(...)`; nenhuma UI depende dele.
 */
(function () {
    'use strict';

    // ===================================================================================
    // Modais
    // ===================================================================================

    function modal(nome) {
        return document.querySelector('[data-c2f-modal="' + nome + '"]');
    }

    // REQ-396: diálogos abertos, do mais antigo ao mais novo. O foco entra na ação menos destrutiva, circula no
    // de cima e volta a quem abriu (origem e retorno no global.js; sem ele, o básico). O `carregando` fica fora.
    var pilha = [];

    function visivel(el) {
        return typeof el.checkVisibility === 'function' ? el.checkVisibility({ visibilityProperty: true }) : el.getClientRects().length > 0;
    }

    function focaveis(el) {
        return Array.prototype.slice.call(el.querySelectorAll('button, a[href], input:not([type="hidden"]), select, textarea, summary, [tabindex], [contenteditable]:not([contenteditable="false"])'))
            // `tabIndex` vale -1 em contenteditable sem o atributo, embora o Tab o alcance.
            .filter(function (no) { return (no.tabIndex >= 0 || (no.isContentEditable && !no.hasAttribute('tabindex'))) && !no.matches(':disabled') && visivel(no); });
    }

    function caixaDe(el) {
        return el.querySelector('[role="alertdialog"], [role="dialog"]') || el.firstElementChild || el;
    }

    // Sem alvo seguro, o foco fica na própria caixa: o teclado entra no diálogo sem estar sobre nenhuma ação.
    function focarCaixa(el) {
        var caixa = caixaDe(el);
        if (!caixa.hasAttribute('tabindex')) caixa.setAttribute('tabindex', '-1');
        caixa.focus();
    }

    function dialogosControles() {
        return Array.prototype.slice.call(document.querySelectorAll('.c2fc-overlay[data-c2fc-dialogo]:not(.c2fc-overlay-saindo)'));
    }

    // O <dialog> modal deixa inerte tudo o que está fora dele (mesma regra do controles.js).
    function modalNativo() {
        return Array.prototype.slice.call(document.querySelectorAll('dialog[open]')).filter(function (d) {
            try { return d.matches(':modal'); } catch (e) { return true; }
        }).pop() || null;
    }

    function soltar(item) {
        pilha.splice(pilha.indexOf(item), 1);
        item.el.style.zIndex = '';
        if (item.el.isConnected && item.el.parentNode !== item.casa) (item.casa.isConnected ? item.casa : document.body).appendChild(item.el);
    }

    // Diálogo escondido ou arrancado da página por outro código não segura o teclado.
    function limparPilha() {
        pilha.slice().forEach(function (item) {
            var el = item.el;
            if (!el.isConnected || el.classList.contains('hidden') || window.getComputedStyle(el).display === 'none') soltar(item);
        });
    }

    function itemDe(el) {
        return pilha.filter(function (item) { return item.el === el; })[0] || null;
    }

    /** Diálogo que manda no teclado agora, ou null quando outro foi aberto por cima dele. */
    function doTopo() {
        limparPilha();
        var item = pilha[pilha.length - 1];
        if (!item) return null;
        var nativo = modalNativo();
        if (nativo && !nativo.contains(item.el)) return null;
        return dialogosControles().every(function (d) { return item.abaixo.indexOf(d) >= 0; }) ? item : null;
    }

    function acomodar(item) {
        var destino = modalNativo() || item.casa;
        if (item.el.parentNode !== destino) destino.appendChild(item.el);
        var negar = item.el.querySelector('[data-c2f-modal-negar]');
        // Exclusão sem botão de negar conhecido (componente do projeto): nunca começar no de aprovar.
        var inicial = negar && focaveis(item.el).indexOf(negar) >= 0 ? negar
            : (item.el.getAttribute('data-c2f-modal') === 'delecao' ? null : focaveis(item.el)[0]);
        if (inicial) inicial.focus(); else focarCaixa(item.el);
    }

    // Nome e descrição pelo título e pelo texto da própria caixa, também em componente alterado pelo projeto.
    function nomear(el) {
        var caixa = caixaDe(el);
        if (!caixa.hasAttribute('role')) return;
        [['aria-labelledby', 'h2', 'titulo'], ['aria-describedby', '[data-c2f-modal-mensagem], p', 'texto']].forEach(function (par) {
            var no = caixa.querySelector(par[1]);
            if (!no || caixa.hasAttribute(par[0]) || (par[2] === 'titulo' && caixa.hasAttribute('aria-label'))) return;
            if (!no.id) no.id = 'c2f-modal-' + el.getAttribute('data-c2f-modal') + '-' + par[2];
            caixa.setAttribute(par[0], no.id);
        });
    }

    function abrirModal(el, origem) {
        if (!el) return;
        limparPilha();
        el.classList.remove('hidden');
        el.classList.add('flex');
        if (el.getAttribute('data-c2f-modal') === 'carregando' || itemDe(el)) return;

        nomear(el);
        var item = { el: el, casa: el.parentNode, abaixo: dialogosControles(),
            origem: origem || (window.gestorFoco ? window.gestorFoco.origem() : document.activeElement) };
        // Por cima de outro diálogo (os do controles.js têm z-index 100020), precisa aparecer na frente dele.
        if (item.abaixo.length || pilha.length) el.style.zIndex = String(100021 + pilha.length);
        pilha.push(item);
        acomodar(item);
    }

    function fecharModal(el) {
        if (!el) return;
        var item = itemDe(el);
        var ativo = document.activeElement;
        var devolver = item && (!ativo || ativo === document.body || el.contains(ativo));
        el.classList.add('hidden');
        el.classList.remove('flex');
        if (!item) return;

        soltar(item);
        if (!devolver) return;
        if (window.gestorFoco) window.gestorFoco.devolver(item.origem);
        else if (item.origem && item.origem.focus) item.origem.focus();
    }

    var carregandoAtivo = 0;

    function carregarAbrir() {
        carregandoAtivo++;
        abrirModal(modal('carregando'));
    }

    function carregarFechar() {
        // Contador em vez de booleano: duas chamadas AJAX simultâneas fechariam o loader na
        // primeira resposta, deixando a segunda sem indicação de progresso.
        carregandoAtivo = Math.max(0, carregandoAtivo - 1);
        if (carregandoAtivo === 0) fecharModal(modal('carregando'));
    }

    function alerta(p) {
        p = p || {};

        var el = modal('alerta');
        if (!el) return;

        var mensagem = el.querySelector('[data-c2f-modal-mensagem]');
        if (mensagem && p.msg) mensagem.innerHTML = p.msg;

        abrirModal(el);
    }

    function deletarConfirmacao(origem) {
        var el = modal('delecao');
        if (!el) return;
        abrirModal(el, origem);
    }

    /**
     * Mesmo contrato do `window.interfaceUrlCsrf` do `interface.js` (req-189, A2), que não é
     * carregado no modo Tailwind: links GET de `opcao=excluir|status` levam o token da sessão.
     */
    function urlCsrf(url) {
        url = String(url || '');
        if (!/[?&]opcao=(excluir|status)(&|$)/.test(url) || /[?&]_csrf_token=/.test(url)) return url;
        var token = (window.gestor && window.gestor.csrfToken) || '';
        if (!token) return url;
        return url + (url.indexOf('?') === -1 ? '?' : '&') + '_csrf_token=' + encodeURIComponent(token);
    }

    if (!window.interfaceUrlCsrf) window.interfaceUrlCsrf = urlCsrf;

    // Botão `excluir` do cabeçalho/rodapé (interface_botoes_html): a URL vem em `data-href` e só é
    // aberta depois da confirmação no modal de deleção — igual ao legado.
    function ligarExclusao() {
        document.addEventListener('click', function (evento) {
            var botao = evento.target.closest ? evento.target.closest('.excluir[data-href]') : null;
            if (!botao) return;
            evento.preventDefault();
            window.gestor = window.gestor || {};
            gestor.interface = gestor.interface || {};
            gestor.interface.excluir_url = botao.getAttribute('data-href');
            deletarConfirmacao(botao);
        });
    }

    // REQ-348: registro aberto em outro idioma (`?record_lang=`) mantém esse idioma nas chamadas AJAX.
    function idiomaRegistro(corpo) {
        var idioma = new URLSearchParams(window.location.search).get('record_lang');
        if (idioma) corpo.set('record_lang', idioma);
    }

    // REQ-348: o mesmo vale para as chamadas jQuery dos módulos (templates, páginas, publicadores…).
    if (window.jQuery && window.jQuery.ajaxPrefilter && !window.jQuery.__c2fRecordLang) {
        window.jQuery.__c2fRecordLang = true;
        window.jQuery.ajaxPrefilter(function (opcoes) {
            var idioma = new URLSearchParams(window.location.search).get('record_lang');
            if (!idioma || opcoes.crossDomain || (opcoes.data != null && typeof opcoes.data !== 'string')) return;
            if (/(^|&)record_lang=/.test(opcoes.data || '')) return;
            opcoes.data = (opcoes.data ? opcoes.data + '&' : '') + 'record_lang=' + encodeURIComponent(idioma);
        });
    }

    // req-219: troca de versão pelo select de backup (`interface-backup-dropdown-tailwind`). Mesmo contrato
    // do legado: POST `backup-campos-mudou` e o valor volta pelo evento `callback` no `#gestor-listener`,
    // que o editor HTML escuta por jQuery.
    function ligarBackup() {
        document.addEventListener('change', function (evento) {
            var select = evento.target;
            if (!select || !select.matches || !select.matches('select.backupDropdown')) return;
            var corpo = new URLSearchParams();
            corpo.set('opcao', 'editar');
            corpo.set('ajax', 'sim');
            corpo.set('ajaxOpcao', 'backup-campos-mudou');
            idiomaRegistro(corpo);
            corpo.set('ajaxRegistroId', (window.gestor && gestor.moduloRegistroId) || '');
            corpo.set('campo', select.getAttribute('data-campo') || '');
            corpo.set('id_numerico', select.getAttribute('data-id') || '');
            corpo.set('id', select.value);
            var token = (window.gestor && gestor.csrfToken) || '';
            if (token) corpo.set('_csrf_token', token);
            var callback = select.getAttribute('data-callback');
            var campoForm = select.getAttribute('data-campo-form');
            carregarAbrir();
            fetch((window.gestor ? gestor.raiz + gestor.moduloId : '') + '/', {
                method: 'POST', credentials: 'same-origin',
                headers: token ? { 'X-CSRF-Token': token } : {},
                body: corpo
            }).then(function (r) { return r.json(); }).then(function (dados) {
                if (dados && dados.status === 'Ok' && callback && window.jQuery) {
                    window.jQuery('#gestor-listener').trigger(callback, { valor: dados.valor, campo: campoForm });
                }
            }).catch(function () { /* mantém o conteúdo atual */ }).then(carregarFechar);
        });
    }

    // req-219: "carregar mais" do histórico de alterações. Mesmo contrato do legado: POST
    // `historico-mais-resultados` com a página seguinte; o HTML volta antes da linha do botão.
    function ligarHistorico() {
        var paginaAtual = 0;
        document.addEventListener('click', function (evento) {
            var botao = evento.target.closest ? evento.target.closest('#_gestor-interface-edit-historico-mais') : null;
            if (!botao || botao.disabled) return;
            evento.preventDefault();
            paginaAtual++;
            var corpo = new URLSearchParams();
            corpo.set('opcao', (window.gestor && gestor.moduloOpcao) || '');
            corpo.set('ajax', 'sim');
            corpo.set('ajaxOpcao', 'historico-mais-resultados');
            idiomaRegistro(corpo);
            corpo.set('ajaxRegistroId', (window.gestor && gestor.moduloRegistroId) || '');
            corpo.set('pagina', String(paginaAtual));
            corpo.set('id', (window.gestor && gestor.interface && gestor.interface.id) || '');
            var token = (window.gestor && gestor.csrfToken) || '';
            if (token) corpo.set('_csrf_token', token);
            botao.disabled = true;
            carregarAbrir();
            fetch(gestor.raiz + gestor.moduloId + '/', { method: 'POST', credentials: 'same-origin', headers: token ? { 'X-CSRF-Token': token } : {}, body: corpo })
                .then(function (r) { return r.json(); })
                .then(function (dados) {
                    if (!dados || dados.status !== 'Ok') return;
                    var linha = botao.parentNode && botao.parentNode.parentNode;
                    if (linha) linha.insertAdjacentHTML('beforebegin', dados.pagina || '');
                    var total = parseInt((gestor.interface && gestor.interface.totalPaginas) || '0', 10);
                    if (paginaAtual >= total - 1) botao.style.display = 'none';
                })
                .catch(function () { paginaAtual--; })
                .then(function () { botao.disabled = false; carregarFechar(); });
        });
    }

    function ligarModais() {
        var modais = document.querySelectorAll('[data-c2f-modal]');

        Array.prototype.forEach.call(modais, function (el) {
            var nome = el.getAttribute('data-c2f-modal');
            var obrigatorio = el.hasAttribute('data-c2f-modal-obrigatorio');

            var aprovar = el.querySelector('[data-c2f-modal-aprovar]');
            var negar = el.querySelector('[data-c2f-modal-negar]');

            if (aprovar) {
                aprovar.addEventListener('click', function () {
                    if (nome === 'delecao' && window.gestor && gestor.interface && gestor.interface.excluir_url) {
                        // Uma exclusão por abertura: Enter repetido ou clique duplo não a chamam de novo.
                        var item = itemDe(el);
                        if (item && item.disparado) return;
                        if (item) item.disparado = true;
                        try {
                            window.open(urlCsrf(gestor.interface.excluir_url), '_self');
                        } catch (erro) {
                            if (item) item.disparado = false;
                            throw erro;
                        }
                        return;
                    }
                    fecharModal(el);
                });
            }

            if (negar) negar.addEventListener('click', function () { fecharModal(el); });

            if (obrigatorio) return;

            // Clique no backdrop e Esc fecham — exceto o modal obrigatório (Área Restrita), onde
            // sair sem escolher equivaleria a burlar a trava.
            el.addEventListener('mousedown', function (evento) {
                if (evento.target !== el) return;
                evento.preventDefault(); // senão o próprio clique leva para o <body> o foco que acabou de voltar
                fecharModal(el);
            });
        });

        // Em captura: Esc e Tab são do diálogo de cima, e não do <dialog> ou do diálogo que estiver por baixo.
        document.addEventListener('keydown', function (evento) {
            var item = evento.key === 'Escape' || evento.key === 'Tab' ? doTopo() : null;
            if (!item) return;
            evento.preventDefault();
            evento.stopImmediatePropagation();
            if (evento.key === 'Escape') {
                if (!item.el.hasAttribute('data-c2f-modal-obrigatorio')) fecharModal(item.el);
                return;
            }
            var lista = focaveis(item.el);
            var i = lista.indexOf(document.activeElement);
            var proximo = evento.shiftKey ? (i > 0 ? i : lista.length) - 1 : (i + 1) % lista.length;
            if (lista[proximo]) lista[proximo].focus(); else focarCaixa(item.el);
        }, true);

        // Página trazida de volta pelo botão Voltar com o diálogo aberto: a exclusão pode ser tentada de novo.
        window.addEventListener('pageshow', function () {
            pilha.forEach(function (item) { item.disparado = false; });
        });

        // O <dialog> que hospedava o diálogo fechou: ele volta para a página, ainda aberto.
        document.addEventListener('close', function (evento) {
            pilha.forEach(function (item) { if (evento.target.contains(item.el)) acomodar(item); });
        }, true);

        // Sem diálogo na pilha, Esc ainda esconde o que estiver aberto (o carregando), como antes.
        document.addEventListener('keydown', function (evento) {
            if (evento.key !== 'Escape' || pilha.length) return;

            Array.prototype.forEach.call(document.querySelectorAll('[data-c2f-modal]:not(.hidden)'), function (el) {
                if (!el.hasAttribute('data-c2f-modal-obrigatorio')) fecharModal(el);
            });
        });
    }

    // ===================================================================================
    // Validação de formulário — mesmo dicionário de regras do validador do Fomantic
    // ===================================================================================

    /**
     * Interpreta um `type` de regra e devolve se o valor passa.
     *
     * Os tipos cobertos são exatamente os que `interface_formulario_validacao()` emite hoje:
     * notEmpty, minLength[n], maxLength[n], email, match[campo] e regExp[/…/flags].
     */
    function regraValida(tipo, valor, formulario) {
        valor = (valor === null || valor === undefined) ? '' : String(valor);

        if (tipo === 'notEmpty' || tipo === 'empty') return valor.trim() !== '';
        if (tipo === 'email') return /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(valor);

        var minimo = tipo.match(/^minLength\[(\d+)\]$/);
        if (minimo) return valor.length >= parseInt(minimo[1], 10);

        var maximo = tipo.match(/^maxLength\[(\d+)\]$/);
        if (maximo) return valor.length <= parseInt(maximo[1], 10);

        var igual = tipo.match(/^match\[(.+)\]$/);
        if (igual) {
            var outro = formulario.querySelector('[name="' + igual[1] + '"]');
            return outro ? valor === outro.value : true;
        }

        var diferente = tipo.match(/^different\[(.+)\]$/);
        if (diferente) {
            var comparado = formulario.querySelector('[name="' + diferente[1] + '"]');
            return comparado ? valor !== comparado.value : true;
        }

        var expressao = tipo.match(/^regExp\[\/(.*)\/([a-z]*)\]$/);
        if (expressao) {
            try {
                return new RegExp(expressao[1], expressao[2]).test(valor);
            } catch (e) {
                // Regex inválida vinda do PHP não pode reprovar um campo correto: o defeito é do
                // cadastro da regra, e barrar o usuário aqui seria um falso negativo silencioso.
                return true;
            }
        }

        // Tipo desconhecido é ignorado deliberadamente — o legado tem regras que este runtime ainda
        // não precisa, e reprovar por desconhecimento travaria formulários válidos.
        return true;
    }

    // Pelo getter do protótipo: um controle com name="elements" encobre `form.elements`.
    var lerControles = Object.getOwnPropertyDescriptor(HTMLFormElement.prototype, 'elements').get;

    function controlesDe(formulario) {
        return Array.prototype.slice.call(lerControles.call(formulario));
    }

    /**
     * REQ-401: acha, só entre os controles DESTE formulário, o campo de uma regra. A ordem é a de sempre
     * (name e id iguais a `campo`), depois o `identificador` do PHP, por name e por id, e por fim o name
     * de lista (`campo[]`). `campo` pode ser a coluna do banco, com outro nome no formulário
     * (`nome` → `pagina-nome`); vindo primeiro, nenhuma regra que já achava o campo passa a olhar outro.
     * A comparação é por igualdade, e não por seletor: nome com `[`, `"` ou número no início não quebra.
     */
    function campoDaRegra(formulario, campo, identificador) {
        var controles = controlesDe(formulario).filter(function (el) {
            return /^(INPUT|SELECT|TEXTAREA)$/.test(el.tagName);
        });
        var tentativas = [['name', campo], ['id', campo]];
        if (identificador) tentativas.push(['name', identificador], ['id', identificador]);
        tentativas.push(['name', campo + '[]']);
        if (identificador) tentativas.push(['name', identificador + '[]']);

        for (var i = 0; i < tentativas.length; i++) {
            var achado = controles.filter(function (el) { return el.getAttribute(tentativas[i][0]) === tentativas[i][1]; })[0];
            if (achado) return achado;
        }
        return null;
    }

    // Em radio e checkbox vale a opção marcada do grupo; o `value` do primeiro existe mesmo sem marcação.
    function valorDoCampo(formulario, elemento) {
        if (elemento.type !== 'radio' && elemento.type !== 'checkbox') return elemento.value;
        var marcado = controlesDe(formulario).filter(function (el) {
            return el.type === elemento.type && el.name === elemento.name && el.checked && !el.disabled;
        })[0];
        return marcado ? marcado.value : '';
    }

    /** Leva o teclado ao campo: abre a aba que o esconde e, no select do controles.js, foca o gatilho visível. */
    function focarCampo(elemento) {
        // O controles.js trata `invalid` abrindo a aba do campo (REQ-255).
        elemento.dispatchEvent(new Event('invalid', { cancelable: true }));
        var casca = elemento.parentElement;
        var gatilho = casca && casca.classList.contains('c2fc-select') ? casca.querySelector('.c2fc-select-gatilho') : null;
        (gatilho || elemento).focus();
    }

    var avisosCriados = 0;

    // A caixa de erros fica no fim do formulário e o foco vai para o campo: o motivo aparece também nele.
    function avisarNoCampo(elemento, mensagem) {
        var bloco = elemento.closest('.c2fc-campo');
        if (!bloco || !mensagem) return;
        var id = 'c2f-erro-regra-' + (++avisosCriados);
        bloco.insertAdjacentHTML('beforeend', '<p class="c2fc-campo-erro" data-c2f-erro-regra id="' + id + '">' + mensagem + '</p>');
        elemento.setAttribute('aria-describedby', ((elemento.getAttribute('aria-describedby') || '') + ' ' + id).trim());
    }

    function limparAvisos(formulario) {
        var ids = Array.prototype.map.call(formulario.querySelectorAll('[data-c2f-erro-regra]'), function (aviso) { aviso.remove(); return aviso.id; });
        if (!ids.length) return;
        controlesDe(formulario).forEach(function (el) {
            var tokens = (el.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean);
            var restam = tokens.filter(function (token) { return ids.indexOf(token) < 0; });
            if (restam.length === tokens.length) return;
            if (restam.length) el.setAttribute('aria-describedby', restam.join(' ')); else el.removeAttribute('aria-describedby');
        });
    }

    /**
     * Valida o formulário inteiro contra as regras declaradas.
     *
     * @param {Array} [invalidos] recebe os controles reprovados.
     * @return {Array} lista de mensagens de erro, na ordem em que os campos aparecem nas regras.
     */
    function validarFormulario(formulario, regras, invalidos) {
        var erros = [];

        limparAvisos(formulario);

        Object.keys(regras || {}).forEach(function (campo) {
            var definicao = regras[campo] || {};
            var lista = definicao.rules || [];
            var elemento = campoDaRegra(formulario, campo, definicao.identifier);

            // Campo declarado mas ausente do DOM é o caso normal do perfil: cada bloco de alteração
            // só é renderizado sob a querystring correspondente.
            if (!elemento) return;
            if (elemento.disabled) return;

            var invalido = false;
            var valor = valorDoCampo(formulario, elemento);

            for (var i = 0; i < lista.length; i++) {
                if (!regraValida(String(lista[i].type || ''), valor, formulario)) {
                    erros.push(lista[i].prompt || '');
                    invalido = true;
                    avisarNoCampo(elemento, lista[i].prompt);
                    break;
                }
            }

            if (invalido && invalidos) invalidos.push(elemento);
            elemento.setAttribute('aria-invalid', invalido ? 'true' : 'false');
            elemento.classList.toggle('border-red-500!', invalido);
        });

        return erros;
    }

    function mostrarErros(formulario, erros) {
        var caixa = formulario.querySelector('[data-c2f-form-erros]');
        if (!caixa) return;

        if (!erros.length) {
            caixa.classList.add('hidden');
            caixa.innerHTML = '';
            return;
        }

        // O foco vai para o campo: a caixa se anuncia sozinha ao leitor de tela.
        caixa.setAttribute('role', 'alert');
        caixa.classList.add('c2fc-alerta', 'c2fc-alerta-erro');
        // `c2fc-alerta-conteudo` põe a lista ao lado do ícone: sem ela o controles.css trata a caixa como texto solto (bloco).
        // Sem o Lucide na página (telas de entrada) o ícone não é desenhado e não pode reservar espaço.
        caixa.innerHTML = (window.lucide ? '<i data-lucide="circle-alert" class="c2fc-alerta-icone" aria-hidden="true"></i>' : '') + '<ul class="c2fc-alerta-conteudo space-y-1">'
            + erros.map(function (erro) { return '<li>' + erro + '</li>'; }).join('')
            + '</ul>';
        caixa.classList.remove('hidden');
        if (window.lucide) window.lucide.createIcons({ root: caixa });
    }

    function ligarFormularios() {
        var regras = (window.gestor && gestor.interface && gestor.interface.regrasValidacao)
            ? gestor.interface.regrasValidacao
            : null;

        var formularios = document.querySelectorAll('form[data-c2f-form="tailwind"]');

        Array.prototype.forEach.call(formularios, function (formulario) {
            // Contrato herdado do legado: a query string do momento do envio viaja com o POST.
            var campo = formulario.querySelector('input[name="_c2f_query_string_before_submit"]');

            if (!campo) {
                campo = document.createElement('input');
                campo.type = 'hidden';
                campo.name = '_c2f_query_string_before_submit';
                formulario.appendChild(campo);
            }

            campo.value = window.location.search;

            if (!regras) return;

            var validar = function (evento) {
                var invalidos = [];
                var erros = validarFormulario(formulario, regras, invalidos);

                if (erros.length) {
                    evento.preventDefault();
                    // Reenvio do editor HTML barrado: sem isto o próximo envio pularia a conferência do CSS dele.
                    if (formulario.dataset.c2fCssGerando === 'concluido') formulario.dataset.c2fCssGerando = '';
                    mostrarErros(formulario, erros);
                    // Envio pedido de dentro de um <dialog> modal (pré-visualização do editor): o formulário está
                    // inerte atrás dele, e o aviso precisa aparecer por cima.
                    var dialogo = modalNativo();
                    if (dialogo && !dialogo.contains(formulario)) { alerta({ msg: erros.join('<br>') }); return; }
                    var primeiro = controlesDe(formulario).filter(function (el) { return invalidos.indexOf(el) >= 0; })[0];
                    if (primeiro) focarCampo(primeiro);
                    return;
                }

                mostrarErros(formulario, []);
                carregarAbrir();
            };
            // Pelo jQuery (que está sempre na página) o mesmo ouvinte vale para o envio nativo e para
            // `$(form).trigger('submit')`, que termina em `form.submit()` sem disparar o evento nativo: é assim
            // que o editor HTML reenvia o formulário depois de gerar o CSS.
            if (window.jQuery) window.jQuery(formulario).on('submit', validar);
            else formulario.addEventListener('submit', validar);
        });
    }

    // ===================================================================================
    // Boot
    // ===================================================================================

    function iniciar() {
        ligarModais();
        ligarFormularios();
        ligarExclusao();
        ligarBackup();
        ligarHistorico();

        // O modal de Área Restrita nasce no HTML quando a autorização provisória expirou; abri-lo é
        // o que efetivamente bloqueia a tela.
        var autorizacao = modal('autorizacao-provisoria');
        if (autorizacao) abrirModal(autorizacao);

        if (window.gestor && gestor.interface) {
            if (gestor.interface.alerta) alerta(gestor.interface.alerta);
            if (gestor.interface.alert) alerta(gestor.interface.alert);
        }

        // Interoperabilidade com quem já dispara os eventos por jQuery (módulos e widgets legados).
        if (window.jQuery) {
            window.jQuery('#gestor-listener')
                .on('carregar_abrir', function () { carregarAbrir(); })
                .on('carregar_fechar', function () { carregarFechar(); })
                .on('alerta', function (e, p) { alerta(p); });
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', iniciar);
    } else {
        iniciar();
    }

    window.gestorInterfaceTailwind = {
        iniciar: iniciar,
        carregarAbrir: carregarAbrir,
        carregarFechar: carregarFechar,
        alerta: alerta,
        deletarConfirmacao: deletarConfirmacao,
        urlCsrf: urlCsrf,
        validarFormulario: validarFormulario,
        regraValida: regraValida
    };
})();
