/**
 * Controles do painel (req-219 / BATCH-227) — `window.c2fControles`.
 *
 * Sem framework: vale igual nas páginas Fomantic, Tailwind e híbridas. Textos de `gestor.controlesTextos`
 * (variáveis `controles-*` do core), com o padrão em inglês só como último recurso.
 *
 * PADRÃO DOS CONTROLES
 * --------------------
 * Todo controle é uma classe que estende `c2fControles.Controle` e é registrada por tipo:
 *
 *   class MeuControle extends c2fControles.Controle {
 *       montar() { ... }              // chamado pelo construtor; monta o DOM e liga eventos
 *       valor() { ... }               // valor atual
 *       definir(valor, silencioso) {} // muda o valor; sem `silencioso`, emite 'mudou'
 *       habilitar(sim) { ... }
 *       destruir() { ... }            // devolve o DOM original
 *   }
 *   c2fControles.registrar('meu-tipo', MeuControle);
 *
 * Eventos: `controle.on('mudou', fn)` e, no elemento, `c2f:mudou` (CustomEvent, `detail` = {valor, controle}).
 * HTML: `<elemento data-c2f-controle="tipo">` é montado sozinho por `c2fControles.iniciar(raiz)` (também
 * no carregamento da página). `c2fControles.criar(tipo, elemento, opcoes)` cria à mão; `c2fControles.de(elemento)`
 * devolve a instância.
 *
 * Tipos: `select` (busca, múltiplo, opções por AJAX), `chave` (liga/desliga), `abas`.
 * Serviços: `dialogo.alerta|confirmar|perguntar` (Promise), `aviso`, `carregando`.
 *
 * Ponte: quando o Fomantic não está na página e o jQuery está, `$.fn.dropdown`, `checkbox`, `tab`, `modal`,
 * `dimmer` e `popup` passam a usar estes controles, com a parte da API do Fomantic que o core usa. Com o
 * Fomantic carregado, a ponte não entra e nada muda.
 */
(function (global) {
    'use strict';

    if (global.c2fControles) return;

    var PADRAO = { ok: 'OK', cancelar: 'Cancel', buscar: 'Search…', semResultado: 'No results', carregando: 'Loading…',
        fechar: 'Close', selecione: 'Select…', confirmar: 'Confirm', remover: 'Remove', atencao: 'Attention',
        mesAnterior: 'Previous month', proximoMes: 'Next month', disponivel: 'Available', indisponivel: 'Unavailable',
        secaoAtual: 'Current section' };

    function texto(chave) {
        var t = (global.gestor && global.gestor.controlesTextos) || {};
        return t[chave] || PADRAO[chave] || chave;
    }

    function el(tag, attrs, filhos) {
        var n = document.createElement(tag);
        Object.keys(attrs || {}).forEach(function (k) {
            var v = attrs[k];
            if (v === null || v === undefined || v === false) return;
            if (k === 'text') n.textContent = v;
            else if (k === 'class') n.className = v;
            else if (k.indexOf('on') === 0) n.addEventListener(k.slice(2), v);
            else n.setAttribute(k, v === true ? '' : v);
        });
        (filhos || []).forEach(function (f) { if (f) n.appendChild(typeof f === 'string' ? document.createTextNode(f) : f); });
        return n;
    }

    // REQ-300: JSON de atributo (parâmetros fixos do select AJAX, datas do calendário); inválido = vazio.
    function lerJson(bruto, padrao) {
        if (!bruto) return padrao === undefined ? {} : padrao;
        try { return JSON.parse(bruto); } catch (e) { return padrao === undefined ? {} : padrao; }
    }

    function opcaoNova(rotulo, valor) {
        var o = document.createElement('option');
        o.value = String(valor);
        o.textContent = String(rotulo);
        return o;
    }

    function disparar(alvo, tipo, detalhe) {
        var evento;
        try {
            evento = detalhe !== undefined ? new CustomEvent(tipo, { bubbles: true, detail: detalhe }) : new Event(tipo, { bubbles: true });
        } catch (e) {
            evento = document.createEvent('CustomEvent');
            evento.initCustomEvent(tipo, true, true, detalhe);
        }
        alvo.dispatchEvent(evento);
    }

    function semAcento(t) {
        t = String(t || '').toLowerCase();
        return t.normalize ? t.normalize('NFD').replace(/[̀-ͯ]/g, '') : t;
    }

    function idNovo(prefixo) { return prefixo + Math.random().toString(36).slice(2); }

    // =========================================================================== base e registro

    var instancias = typeof WeakMap === 'function' ? new WeakMap() : null;
    var tipos = {};

    /** Base de todo controle: elemento, opções, eventos e registro da instância. */
    function Controle(elemento, opcoes) {
        this.elemento = elemento;
        this.opcoes = opcoes || {};
        this.ouvintes = {};
        if (instancias) instancias.set(elemento, this);
        this.montar();
    }
    Controle.prototype.montar = function () {};
    Controle.prototype.valor = function () { return null; };
    Controle.prototype.definir = function () { return this; };
    Controle.prototype.habilitar = function () { return this; };
    Controle.prototype.destruir = function () { if (instancias) instancias.delete(this.elemento); };
    Controle.prototype.on = function (evento, fn) { (this.ouvintes[evento] = this.ouvintes[evento] || []).push(fn); return this; };
    Controle.prototype.emitir = function (evento) {
        var args = Array.prototype.slice.call(arguments, 1);
        var self = this;
        (this.ouvintes[evento] || []).forEach(function (fn) { try { fn.apply(self, args); } catch (e) { if (global.console) console.error(e); } });
        disparar(this.elemento, 'c2f:' + evento, { valor: args[0], controle: this });
        return this;
    };

    /** Herança sem `class` (funciona em qualquer navegador do painel). */
    function estender(Pai, metodos) {
        function Filho(elemento, opcoes) { Pai.call(this, elemento, opcoes); }
        Filho.prototype = Object.create(Pai.prototype);
        Filho.prototype.constructor = Filho;
        Object.keys(metodos).forEach(function (k) { Filho.prototype[k] = metodos[k]; });
        return Filho;
    }

    function registrar(tipo, Classe) { tipos[tipo] = Classe; return Classe; }
    function de(elemento) { return instancias && elemento ? instancias.get(elemento) || null : null; }
    function criar(tipo, elemento, opcoes) {
        if (!elemento || !tipos[tipo]) return null;
        return de(elemento) || new tipos[tipo](elemento, opcoes);
    }

    // =========================================================================== diálogos

    var focoAnterior = [];

    // REQ-300 (BATCH-308): um <dialog> aberto com showModal() fica na top layer e deixa o resto da página
    // inerte. Diálogo dos controles aberto de dentro dele precisa nascer DENTRO dele, senão fica por trás e
    // sem clique. Devolve o modal aberto mais recente (navegador sem `:modal`: qualquer <dialog open>).
    function modalAberto() {
        var abertos = document.querySelectorAll('dialog[open]');
        for (var i = abertos.length - 1; i >= 0; i--) {
            try { if (abertos[i].matches(':modal')) return abertos[i]; } catch (e) { return abertos[i]; }
        }
        return null;
    }

    // Mensagem com ênfase vinda das variáveis do sistema (`<b>NÃO</b>`): só as tags de ênfase desta lista
    // viram elemento, e sem atributo nenhum; o resto da marcação entra como texto.
    var TAGS_FORMATADAS = { B: 1, STRONG: 1, I: 1, EM: 1, U: 1, BR: 1, CODE: 1 };
    function formatado(destino, mensagem) {
        var origem = new DOMParser().parseFromString('<body>' + String(mensagem === undefined || mensagem === null ? '' : mensagem) + '</body>', 'text/html').body;
        (function copiar(de, para) {
            Array.prototype.forEach.call(de.childNodes, function (no) {
                if (no.nodeType === 3) { para.appendChild(document.createTextNode(no.nodeValue)); return; }
                if (no.nodeType !== 1) return;
                if (/^(SCRIPT|STYLE|IFRAME|OBJECT|EMBED|TEMPLATE)$/.test(no.tagName)) return;
                if (!TAGS_FORMATADAS[no.tagName]) { copiar(no, para); return; }
                var limpo = document.createElement(no.tagName.toLowerCase());
                para.appendChild(limpo);
                copiar(no, limpo);
            });
        })(origem, destino);
        return destino;
    }

    function dialogo(tipo, mensagem, valor, opcoes) {
        opcoes = opcoes || {};
        return new Promise(function (resolver) {
            var entrada = tipo === 'perguntar' ? el('input', { type: 'text', 'class': 'c2fc-entrada', value: valor === undefined || valor === null ? '' : String(valor) }) : null;
            var corpo = el('div', { 'class': 'c2fc-dialogo-corpo' });
            var paragrafo = el('p');
            if (opcoes.html) paragrafo.innerHTML = String(mensagem);
            else if (opcoes.formatado) formatado(paragrafo, mensagem);
            else paragrafo.textContent = String(mensagem === undefined ? '' : mensagem);
            corpo.appendChild(paragrafo);
            if (entrada) corpo.appendChild(entrada);
            var titulo = opcoes.titulo || (tipo === 'alerta' ? texto('atencao') : texto('confirmar'));
            var idTitulo = idNovo('c2fc-t-');
            var caixa = el('div', { 'class': 'c2fc-dialogo', role: tipo === 'alerta' ? 'alertdialog' : 'dialog', 'aria-modal': 'true', 'aria-labelledby': idTitulo, tabindex: '-1' }, [
                el('h2', { 'class': 'c2fc-dialogo-titulo', id: idTitulo, text: titulo }), corpo]);
            var acoes = el('div', { 'class': 'c2fc-dialogo-acoes' });
            var cancelar = tipo !== 'alerta' ? el('button', { type: 'button', 'class': 'c2fc-botao', 'data-c2fc-cancelar': true, text: opcoes.cancelar || texto('cancelar') }) : null;
            var ok = el('button', { type: 'button', 'class': 'c2fc-botao ' + (opcoes.perigo ? 'c2fc-botao-perigo' : 'c2fc-botao-primario'), 'data-c2fc-ok': true, text: opcoes.ok || texto('ok') });
            if (cancelar) acoes.appendChild(cancelar);
            acoes.appendChild(ok);
            caixa.appendChild(acoes);
            var fundo = el('div', { 'class': 'c2fc-overlay', 'data-c2fc-dialogo': tipo }, [caixa]);
            focoAnterior.push(document.activeElement);

            function fechar(resultado) {
                document.removeEventListener('keydown', teclas, true);
                if (fundo.parentNode) fundo.parentNode.removeChild(fundo);
                var anterior = focoAnterior.pop();
                if (anterior && anterior.focus) { try { anterior.focus(); } catch (e) { /* elemento saiu da página */ } }
                resolver(resultado);
            }
            function aprovar() { fechar(tipo === 'perguntar' ? entrada.value : (tipo === 'confirmar' ? true : undefined)); }
            function negar() { fechar(tipo === 'perguntar' ? null : (tipo === 'confirmar' ? false : undefined)); }
            function teclas(ev) {
                var abertos = document.querySelectorAll('.c2fc-overlay[data-c2fc-dialogo]');
                if (abertos[abertos.length - 1] !== fundo) return;
                if (ev.key === 'Escape') { ev.preventDefault(); ev.stopPropagation(); negar(); }
                else if (ev.key === 'Enter' && (ev.target === entrada || ev.target === ok || ev.target === caixa)) { ev.preventDefault(); aprovar(); }
                else if (ev.key === 'Tab') {
                    // Foco preso no diálogo.
                    var focaveis = [entrada, cancelar, ok].filter(Boolean);
                    var i = focaveis.indexOf(document.activeElement);
                    ev.preventDefault();
                    focaveis[(i + (ev.shiftKey ? -1 : 1) + focaveis.length) % focaveis.length].focus();
                }
            }
            ok.addEventListener('click', aprovar);
            if (cancelar) cancelar.addEventListener('click', negar);
            fundo.addEventListener('mousedown', function (ev) { if (ev.target === fundo && tipo !== 'alerta') negar(); });
            document.addEventListener('keydown', teclas, true);
            (modalAberto() || document.body).appendChild(fundo);
            (entrada || ok).focus();
            if (entrada) entrada.select();
        });
    }

    var dialogos = {
        alerta: function (mensagem, opcoes) { return dialogo('alerta', mensagem, null, opcoes); },
        // REQ-300 (BL-049): também na forma objeto, `confirmar({ titulo, mensagem, ok, cancelar, perigo })`.
        confirmar: function (mensagem, opcoes) {
            if (mensagem && typeof mensagem === 'object' && opcoes === undefined) { opcoes = mensagem; mensagem = opcoes.mensagem; }
            return dialogo('confirmar', mensagem, null, opcoes);
        },
        perguntar: function (mensagem, valor, opcoes) { return dialogo('perguntar', mensagem, valor, opcoes); }
    };

    // =========================================================================== <dialog> ao clicar fora

    // REQ-308: todo <dialog> aberto com showModal() (modal, drawer, lightbox) fecha com clique no fundo, em
    // qualquer módulo ou projeto, sem código no módulo. Só fecha se o gesto COMEÇA e TERMINA fora da caixa:
    // selecionar texto dentro e soltar o mouse no fundo não fecha. Clique sintetizado por teclado
    // (clientX/Y = 0) também não. Antes de fechar dispara `cancel` (cancelável, como o Esc): o módulo pode
    // impedir com preventDefault(). Fecha com dialog.close(), então a limpeza no evento `close` vale igual.
    // Opt-out: `data-c2f-sem-fechar-fora` no <dialog> (alertas bloqueantes, formulários que não podem sumir).
    function dialogoModal(d) {
        try { return d.matches(':modal'); } catch (e) { return !!d.open; }
    }
    function dialogoFora(ev) {
        var d = ev.target;
        if (!d || d.tagName !== 'DIALOG' || !d.open || d.hasAttribute('data-c2f-sem-fechar-fora') || !dialogoModal(d)) return null;
        if (ev.clientX === 0 && ev.clientY === 0) return null;
        var r = d.getBoundingClientRect();
        var fora = ev.clientX < r.left || ev.clientX > r.right || ev.clientY < r.top || ev.clientY > r.bottom;
        return fora ? d : null;
    }
    var gestoFora = null;
    function inicioGesto(ev) { gestoFora = dialogoFora(ev); }
    document.addEventListener('pointerdown', inicioGesto, true);
    document.addEventListener('mousedown', function (ev) { if (!global.PointerEvent) inicioGesto(ev); }, true);
    document.addEventListener('click', function (ev) {
        var d = gestoFora;
        gestoFora = null;
        if (!d || ev.target !== d || dialogoFora(ev) !== d) return;
        var cancelar;
        try { cancelar = new Event('cancel', { cancelable: true }); } catch (e) { cancelar = document.createEvent('Event'); cancelar.initEvent('cancel', false, true); }
        if (d.dispatchEvent(cancelar)) d.close();
    }, true);

    // =========================================================================== avisos e carregando

    // REQ-308: o aviso (toast) é o único da plataforma. Tipos em português ou inglês (`success`, `error`,
    // `warning`, `info`), ícone por tipo, a mesma mensagem não empilha, no máximo 3 na tela e o tempo pausa
    // com o mouse em cima. Projeto muda posição/cores por tokens (`--c2fc-avisos-base`, ver controles.css).
    var TIPOS_AVISO = { success: 'sucesso', error: 'erro', warning: 'alerta', info: 'info', sucesso: 'sucesso', erro: 'erro', alerta: 'alerta' };
    var ICONES_AVISO = {
        sucesso: ['M20 6 9 17l-5-5'],
        erro: ['M12 2a10 10 0 1 0 0 20 10 10 0 1 0 0-20Z', 'm15 9-6 6', 'm9 9 6 6'],
        alerta: ['m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3', 'M12 9v4', 'M12 17h.01'],
        info: ['M12 2a10 10 0 1 0 0 20 10 10 0 1 0 0-20Z', 'M12 16v-4', 'M12 8h.01']
    };
    var MAXIMO_AVISOS = 3;

    function iconeSvg(caminhos, classe) {
        var ns = 'http://www.w3.org/2000/svg';
        var svg = document.createElementNS(ns, 'svg');
        var attrs = { 'class': classe, viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', 'stroke-width': '2', 'stroke-linecap': 'round', 'stroke-linejoin': 'round', 'aria-hidden': 'true', focusable: 'false' };
        Object.keys(attrs).forEach(function (k) { svg.setAttribute(k, attrs[k]); });
        caminhos.forEach(function (d) { var p = document.createElementNS(ns, 'path'); p.setAttribute('d', d); svg.appendChild(p); });
        return svg;
    }

    function aviso(mensagem, tipo, ms) {
        var opcoes = ms && typeof ms === 'object' ? ms : { tempo: ms };
        tipo = TIPOS_AVISO[tipo] || 'info';
        var conteudo = String(mensagem === undefined || mensagem === null ? '' : mensagem);
        var area = document.querySelector('.c2fc-avisos');
        if (!area) area = el('div', { 'class': 'c2fc-avisos', 'aria-live': 'polite' });
        // Com um <dialog> modal aberto (top layer), a área entra nele; senão o aviso ficaria por trás do fundo.
        var destino = modalAberto() || document.body;
        if (area.parentNode !== destino) destino.appendChild(area);
        Array.prototype.slice.call(area.children).forEach(function (antigo) {
            if (antigo.getAttribute('data-c2fc-mensagem') === conteudo && antigo.c2fcFechar) antigo.c2fcFechar();
        });
        while (area.children.length >= MAXIMO_AVISOS) {
            var primeiro = area.firstElementChild;
            if (primeiro.c2fcFechar) primeiro.c2fcFechar(); else area.removeChild(primeiro);
        }
        var item = el('div', { 'class': 'c2fc-aviso' + (tipo !== 'info' ? ' c2fc-aviso-' + tipo : ''), role: tipo === 'erro' ? 'alert' : 'status', 'data-c2fc-mensagem': conteudo },
            [iconeSvg(ICONES_AVISO[tipo], 'c2fc-aviso-icone'), el('span', { 'class': 'c2fc-aviso-texto', text: conteudo })]);
        var relogio = null;
        var fechar = function () {
            clearTimeout(relogio);
            if (item.parentNode) item.parentNode.removeChild(item);
        };
        item.c2fcFechar = fechar;
        item.appendChild(el('button', { type: 'button', 'class': 'c2fc-aviso-fechar', 'aria-label': texto('fechar'), text: '×', onclick: fechar }));
        var tempo = opcoes.tempo === 0 ? 0 : (opcoes.tempo || (tipo === 'erro' ? 8000 : 4500));
        function armar() { clearTimeout(relogio); if (tempo > 0) relogio = setTimeout(fechar, tempo); }
        item.addEventListener('mouseenter', function () { clearTimeout(relogio); });
        item.addEventListener('mouseleave', armar);
        area.appendChild(item);
        armar();
        return fechar;
    }

    // O modal que hospedava os avisos fechou: eles voltam para o próximo modal aberto ou para a página.
    // `close` não borbulha, mas passa pela captura do documento.
    document.addEventListener('close', function (ev) {
        var area = document.querySelector('.c2fc-avisos');
        if (area && ev.target && ev.target.tagName === 'DIALOG' && ev.target.contains(area)) (modalAberto() || document.body).appendChild(area);
    }, true);

    var carregandoPagina = 0;

    function carregando(alvo, ligar) {
        if (!alvo) {
            carregandoPagina = Math.max(0, carregandoPagina + (ligar === false ? -1 : 1));
            var existente = document.querySelector('.c2fc-carregando.c2fc-pagina');
            if (carregandoPagina > 0 && !existente) document.body.appendChild(el('div', { 'class': 'c2fc-carregando c2fc-pagina', role: 'status', 'aria-label': texto('carregando') }, [el('div', { 'class': 'c2fc-giro' })]));
            if (carregandoPagina === 0 && existente) existente.parentNode.removeChild(existente);
            return;
        }
        var camada = null;
        Array.prototype.forEach.call(alvo.children, function (c) { if (c.classList.contains('c2fc-carregando')) camada = c; });
        if (ligar === false) { if (camada) camada.parentNode.removeChild(camada); return; }
        if (camada) return;
        alvo.classList.add('c2fc-carregando-alvo');
        alvo.appendChild(el('div', { 'class': 'c2fc-carregando', role: 'status', 'aria-label': texto('carregando') }, [el('div', { 'class': 'c2fc-giro' })]));
    }

    // =========================================================================== select

    /**
     * Select acessível sobre um <select> nativo, que continua sendo a fonte de verdade (o formulário envia
     * o nativo e o evento `change` é disparado nele). Opções: busca (bool), ajax ({url, opcao, parametros,
     * minimo}), aoMudar (fn). Atributos equivalentes: data-c2f-busca, data-c2f-ajax-opcao, data-c2f-ajax-url,
     * data-c2f-ajax-minimo, data-c2f-placeholder.
     */
    var Select = estender(Controle, {
        montar: function () {
            var self = this;
            var nativo = this.nativo = this.elemento;
            var op = this.opcoes;
            this.multiplo = nativo.multiple;
            this.ajax = op.ajax || (nativo.getAttribute('data-c2f-ajax-opcao') ? { url: nativo.getAttribute('data-c2f-ajax-url') || global.location.pathname,
                opcao: nativo.getAttribute('data-c2f-ajax-opcao'), minimo: parseInt(nativo.getAttribute('data-c2f-ajax-minimo') || '2', 10),
                parametros: lerJson(nativo.getAttribute('data-c2f-ajax-parametros')) } : null);
            // REQ-300 (BL-048): modo híbrido. As opções que vêm no HTML (as ~50 mais recentes/frequentes) são a
            // lista de termo vazio ou curto; a busca remota troca a lista e, ao apagar o termo, elas voltam.
            this._iniciais = this.ajax ? Array.prototype.filter.call(nativo.options, function (o) { return o.value !== ''; })
                .map(function (o) { return { texto: o.textContent, valor: o.value }; }) : [];
            this._buscaSeq = 0;
            var comBusca = op.busca !== undefined ? !!op.busca : (nativo.hasAttribute('data-c2f-busca') || !!this.ajax || nativo.options.length > 8);
            var idLista = idNovo('c2fc-l-');
            this.raiz = el('div', { 'class': 'c2fc-select' + (nativo.disabled ? ' c2fc-select-desabilitado' : '') });
            this.raiz.c2fcViva = true;
            this.gatilho = el('div', { 'class': 'c2fc-select-gatilho', role: 'combobox', tabindex: nativo.disabled ? '-1' : '0', 'aria-haspopup': 'listbox',
                'aria-expanded': 'false', 'aria-controls': idLista, 'aria-label': nativo.getAttribute('aria-label') || nativo.getAttribute('name') || '' });
            this.painel = el('div', { 'class': 'c2fc-select-painel c2fc-oculto', 'data-c2f-viewport-positioned': '' });
            this.busca = comBusca ? el('input', { type: 'search', 'class': 'c2fc-select-busca', placeholder: texto('buscar'), 'aria-label': texto('buscar') }) : null;
            this.lista = el('ul', { 'class': 'c2fc-select-lista', role: 'listbox', id: idLista, 'aria-multiselectable': this.multiplo ? 'true' : null });
            if (this.busca) this.painel.appendChild(this.busca);
            this.painel.appendChild(this.lista);
            nativo.parentNode.insertBefore(this.raiz, nativo);
            this.raiz.appendChild(nativo);
            this.raiz.appendChild(this.gatilho);
            this.raiz.appendChild(this.painel);
            nativo.classList.add('c2fc-nativo');
            nativo.setAttribute('tabindex', '-1');
            nativo.setAttribute('aria-hidden', 'true');
            this.ativa = -1;
            this.visiveis = [];
            if (op.aoMudar) this.on('mudou', op.aoMudar);

            this.gatilho.addEventListener('click', function () { if (self.painel.classList.contains('c2fc-oculto')) self.abrir(); else self.fechar(true); });
            var navegar = function (ev) { self._teclado(ev); };
            this.gatilho.addEventListener('keydown', navegar);
            if (this.busca) {
                this.busca.addEventListener('keydown', navegar);
                this.busca.addEventListener('input', function () { if (self.ajax) self._buscarRemoto(self.busca.value); else self._desenharLista(self.busca.value); });
            }
            this._foraDeFoco = function (ev) { if (!self.raiz.contains(ev.target)) self.fechar(false); };
            document.addEventListener('mousedown', this._foraDeFoco);
            // Quem muda o nativo por fora (script antigo) vê o controle acompanhar.
            nativo.addEventListener('change', function () { self._desenharGatilho(); });
            // REQ-243: script que escreve `select.value = x` (ou `selectedIndex`, ou troca as opções) não
            // dispara `change`; sem acompanhar, o gatilho continuava mostrando a opção antiga.
            ['value', 'selectedIndex'].forEach(function (prop) {
                var original = global.HTMLSelectElement && Object.getOwnPropertyDescriptor(global.HTMLSelectElement.prototype, prop);
                if (!original || !original.set || !original.get) return;
                Object.defineProperty(nativo, prop, {
                    configurable: true,
                    enumerable: original.enumerable,
                    get: function () { return original.get.call(this); },
                    set: function (v) { original.set.call(this, v); self._desenharGatilho(); }
                });
            });
            if (global.MutationObserver) {
                this._observador = new global.MutationObserver(function () { self._desenharGatilho(); });
                this._observador.observe(nativo, { childList: true, subtree: true });
            }
            this._desenharGatilho();
        },

        _selecionados: function () { return Array.prototype.filter.call(this.nativo.options, function (o) { return o.selected && o.value !== ''; }); },

        _desenharGatilho: function () {
            var self = this;
            var g = this.gatilho;
            while (g.firstChild) g.removeChild(g.firstChild);
            var marcados = this._selecionados();
            if (!marcados.length) {
                var vazio = Array.prototype.filter.call(this.nativo.options, function (o) { return o.value === ''; })[0];
                g.appendChild(el('span', { 'class': 'c2fc-select-vazio', text: (vazio && vazio.textContent) || this.nativo.getAttribute('data-c2f-placeholder') || texto('selecione') }));
                return;
            }
            if (!this.multiplo) { g.appendChild(el('span', { text: marcados[0].textContent })); return; }
            marcados.forEach(function (o) {
                g.appendChild(el('span', { 'class': 'c2fc-ficha' }, [o.textContent, el('button', { type: 'button', 'aria-label': texto('remover') + ' ' + o.textContent, text: '×',
                    onclick: function (ev) { ev.stopPropagation(); o.selected = false; self._mudou(); } })]));
            });
        },

        _desenharLista: function (filtro) {
            var self = this;
            var lista = this.lista;
            while (lista.firstChild) lista.removeChild(lista.firstChild);
            this.visiveis = [];
            var termo = semAcento(filtro);
            Array.prototype.forEach.call(this.nativo.children, function (filho) {
                var grupo = filho.tagName === 'OPTGROUP' ? filho : null;
                var achadas = (grupo ? Array.prototype.slice.call(grupo.children) : [filho]).filter(function (o) {
                    return !termo || semAcento(o.textContent).indexOf(termo) >= 0;
                });
                if (!achadas.length) return;
                if (grupo) lista.appendChild(el('li', { 'class': 'c2fc-select-grupo', role: 'presentation', text: grupo.label }));
                achadas.forEach(function (o) {
                    var item = el('li', { 'class': 'c2fc-select-opcao', role: 'option', id: idNovo('c2fc-o-'), 'aria-selected': o.selected && o.value !== '' ? 'true' : 'false',
                        'aria-disabled': o.disabled ? 'true' : null, 'data-valor': o.value, text: o.textContent });
                    // A escolha fecha o painel já no mousedown; sem isolar, o mouseup e o click do mesmo gesto
                    // caem no que estava atrás do painel (um botão, um link) e o acionam.
                    item.addEventListener('mousedown', function (ev) {
                        ev.preventDefault(); ev.stopPropagation();
                        if (ev.isTrusted && !self.multiplo) self._engolirClique();
                        self._escolher(o);
                    });
                    item.addEventListener('click', function (ev) { ev.preventDefault(); ev.stopPropagation(); });
                    lista.appendChild(item);
                    self.visiveis.push({ opcao: o, item: item });
                });
            });
            if (!this.visiveis.length) {
                var curto = this.ajax && String(filtro || '').length < (this.ajax.minimo || 0);
                lista.appendChild(el('li', { 'class': 'c2fc-select-nada', role: 'presentation', text: curto ? texto('buscar') : texto('semResultado') }));
            }
            var marcada = -1;
            this.visiveis.forEach(function (v, i) { if (marcada < 0 && v.opcao.selected) marcada = i; });
            this.ativa = Math.max(0, marcada);
            this._marcarAtiva();
        },

        _marcarAtiva: function () {
            var self = this;
            this.visiveis.forEach(function (v, i) { v.item.classList.toggle('c2fc-ativa', i === self.ativa); });
            var atual = this.visiveis[this.ativa];
            if (!atual) return;
            this.gatilho.setAttribute('aria-activedescendant', atual.item.id);
            var item = atual.item;
            if (item.offsetTop < this.lista.scrollTop) this.lista.scrollTop = item.offsetTop;
            else if (item.offsetTop + item.offsetHeight > this.lista.scrollTop + this.lista.clientHeight) this.lista.scrollTop = item.offsetTop + item.offsetHeight - this.lista.clientHeight;
        },

        _teclado: function (ev) {
            var aberto = !this.painel.classList.contains('c2fc-oculto');
            if (ev.key === 'ArrowDown') { ev.preventDefault(); if (!aberto) this.abrir(); else { this.ativa = Math.min(this.visiveis.length - 1, this.ativa + 1); this._marcarAtiva(); } }
            else if (ev.key === 'ArrowUp') { ev.preventDefault(); this.ativa = Math.max(0, this.ativa - 1); this._marcarAtiva(); }
            else if (ev.key === 'Enter' || (ev.key === ' ' && ev.target === this.gatilho)) { ev.preventDefault(); if (!aberto) this.abrir(); else if (this.visiveis[this.ativa]) this._escolher(this.visiveis[this.ativa].opcao); }
            else if (ev.key === 'Escape' && aberto) { ev.preventDefault(); ev.stopPropagation(); this.fechar(true); }
            else if (ev.key === 'Tab' && aberto) this.fechar(false);
        },

        // Segura o restante do gesto do mouse (pointerup, mouseup e click) na fase de captura, até o botão ser
        // solto. O mouseup entra na conta: boa parte dos botões antigos do painel age em `mouseup`.
        _engolirClique: function () {
            var parar = function (ev) { ev.preventDefault(); ev.stopPropagation(); };
            var soltar = function (ev) {
                parar(ev);
                document.removeEventListener('mouseup', soltar, true);
                setTimeout(function () {
                    document.removeEventListener('click', parar, true);
                    document.removeEventListener('pointerup', parar, true);
                }, 0);
            };
            document.addEventListener('click', parar, true);
            document.addEventListener('pointerup', parar, true);
            document.addEventListener('mouseup', soltar, true);
        },

        _escolher: function (o) {
            if (o.disabled) return;
            if (this.multiplo) { o.selected = !o.selected; this._mudou(); this._desenharLista(this.busca ? this.busca.value : ''); if (this.busca) this.busca.focus(); return; }
            var mudouValor = !o.selected;
            Array.prototype.forEach.call(this.nativo.options, function (x) { x.selected = x === o; });
            this.fechar(true);
            if (mudouValor) this._mudou(); else this._desenharGatilho();
        },

        _mudou: function (silencioso) {
            this._desenharGatilho();
            if (silencioso) return;
            disparar(this.nativo, 'change');
            this.emitir('mudou', this.valor(), this.rotulo());
        },

        _buscarRemoto: function (termo) {
            var self = this;
            var ajax = this.ajax;
            clearTimeout(this._temporizador);
            var seq = ++this._buscaSeq;
            if (termo.length < (ajax.minimo || 0)) { this._restaurarIniciais(); this._desenharLista(termo); return; }
            this._temporizador = setTimeout(function () {
                var corpo = new URLSearchParams({ ajax: 'sim', ajaxOpcao: ajax.opcao, q: termo });
                Object.keys(ajax.parametros || {}).forEach(function (k) { corpo.set(k, ajax.parametros[k]); });
                carregando(self.painel, true);
                fetch(ajax.url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: corpo })
                    .then(function (r) { return r.json(); })
                    .then(function (j) {
                        // Resposta de uma digitação anterior que chegou depois da última: descartada.
                        if (seq !== self._buscaSeq) return;
                        var itens = (j && j.data && (j.data.items || j.data.results)) || (j && (j.items || j.results)) || [];
                        self._trocarOpcoes(itens.map(function (it) {
                            var valor = String(it.value !== undefined ? it.value : it.id);
                            return { texto: it.text !== undefined ? it.text : (it.name || valor), valor: valor };
                        }));
                        self._desenharLista('');
                    })
                    .catch(function () { if (seq === self._buscaSeq) self._desenharLista(termo); })
                    .then(function () { if (seq === self._buscaSeq) carregando(self.painel, false); });
            }, 300);
        },

        /** Troca as opções não selecionadas pelas da lista dada (as selecionadas ficam, sem duplicar). */
        _trocarOpcoes: function (itens) {
            var self = this;
            var mantidos = this._selecionados();
            Array.prototype.slice.call(this.nativo.options).forEach(function (o) { if (!o.selected && o.value !== '') self.nativo.removeChild(o); });
            itens.forEach(function (it) {
                if (mantidos.some(function (m) { return m.value === it.valor; })) return;
                self.nativo.appendChild(opcaoNova(it.texto, it.valor));
            });
        },

        _restaurarIniciais: function () { if (this.ajax && this._iniciais.length) this._trocarOpcoes(this._iniciais); },

        abrir: function () {
            if (this.nativo.disabled || !this.painel.classList.contains('c2fc-oculto')) return this;
            this.painel.classList.remove('c2fc-oculto');
            this.raiz.classList.add('c2fc-select-aberto');
            this.gatilho.setAttribute('aria-expanded', 'true');
            if (this._precisaFlutuar()) {
                this.painel.classList.add('c2fc-flutuante');
                if (typeof this.painel.showPopover === 'function') {
                    this.painel.setAttribute('popover', 'manual');
                    this.painel.showPopover();
                }
            }
            this._posicionar();
            var self = this;
            this._reposicionar = function (ev) {
                if (!ev.target || !ev.target.nodeType || !self.painel.contains(ev.target)) self._posicionar();
            };
            global.addEventListener('scroll', this._reposicionar, true);
            global.addEventListener('resize', this._reposicionar);
            global.addEventListener('c2f-toolbar-offset', this._reposicionar);
            this._dialogo = this.raiz.closest('dialog[open]');
            if (this._dialogo) {
                this._aoFecharDialogo = function () { self.fechar(false); };
                this._dialogo.addEventListener('close', this._aoFecharDialogo, { once: true });
            }
            if (this.busca) { this.busca.value = ''; this.busca.focus({ preventScroll: true }); }
            // BL-048: reabrir mostra de novo a lista inicial, não o resultado da última busca remota.
            if (this.ajax) { ++this._buscaSeq; this._restaurarIniciais(); }
            this._desenharLista('');
            return this;
        },

        // A top layer libera o painel do recorte e dos containing blocks de ancestrais transformados,
        // mantendo o DOM dentro do controle e do dialog para foco, teclado e eventos.
        _precisaFlutuar: function () {
            for (var no = this.raiz.parentElement; no; no = no.parentElement) {
                if (no.matches('dialog, .modal')) return true;
                var estilo = global.getComputedStyle(no);
                if (/(auto|scroll|hidden|clip)/.test(estilo.overflow + ' ' + estilo.overflowX + ' ' + estilo.overflowY)) return true;
                if (['transform', 'translate', 'rotate', 'scale', 'filter', 'backdropFilter', 'perspective'].some(function (prop) {
                    return estilo[prop] && estilo[prop] !== 'none';
                })) return true;
                if (/(layout|paint|strict|content)/.test(estilo.contain) || /(transform|translate|rotate|scale|filter|perspective|contain)/.test(estilo.willChange)) return true;
            }
            return false;
        },

        // Abre para cima quando falta espaço embaixo. Dentro de ancestral que recorta, o painel passa a
        // `position: fixed` na medida do gatilho e acompanha a rolagem enquanto estiver aberto.
        _posicionar: function () {
            var caixa = this.gatilho.getBoundingClientRect();
            var acima = caixa.bottom + 300 > global.innerHeight && caixa.top > 300;
            var estilo = this.painel.style;
            this.painel.classList.toggle('c2fc-acima', acima);
            if (!this.painel.classList.contains('c2fc-flutuante')) return;
            estilo.left = Math.round(caixa.left) + 'px';
            estilo.width = Math.round(caixa.width) + 'px';
            estilo.top = acima ? 'auto' : Math.round(caixa.bottom + 4) + 'px';
            estilo.bottom = acima ? Math.round(global.innerHeight - caixa.top + 4) + 'px' : 'auto';
        },

        fechar: function (focar) {
            if (this.painel.classList.contains('c2fc-oculto')) return this;
            if (this.painel.hasAttribute('popover')) {
                this.painel.hidePopover();
                this.painel.removeAttribute('popover');
            }
            this.painel.classList.remove('c2fc-flutuante', 'c2fc-acima');
            this.painel.style.left = this.painel.style.top = this.painel.style.bottom = this.painel.style.width = '';
            this.painel.classList.add('c2fc-oculto');
            this.raiz.classList.remove('c2fc-select-aberto');
            this.gatilho.setAttribute('aria-expanded', 'false');
            if (this._reposicionar) {
                global.removeEventListener('scroll', this._reposicionar, true);
                global.removeEventListener('resize', this._reposicionar);
                global.removeEventListener('c2f-toolbar-offset', this._reposicionar);
                this._reposicionar = null;
            }
            if (this._dialogo) {
                this._dialogo.removeEventListener('close', this._aoFecharDialogo);
                this._dialogo = this._aoFecharDialogo = null;
            }
            if (focar === true) this.gatilho.focus();
            return this;
        },

        valor: function () { var v = this._selecionados().map(function (o) { return o.value; }); return this.multiplo ? v : (v[0] || ''); },
        rotulo: function () { var v = this._selecionados().map(function (o) { return o.textContent; }); return this.multiplo ? v : (v[0] || ''); },

        definir: function (valor, silencioso) {
            var lista = Array.isArray(valor) ? valor.map(String)
                : (this.multiplo && typeof valor === 'string' && valor.indexOf(',') >= 0 ? valor.split(',') : [String(valor === null || valor === undefined ? '' : valor)]);
            var antes = this.valor().toString();
            Array.prototype.forEach.call(this.nativo.options, function (o) { o.selected = lista.indexOf(o.value) >= 0; });
            if (!this.multiplo && !this._selecionados().length) {
                var vazio = Array.prototype.filter.call(this.nativo.options, function (o) { return o.value === ''; })[0];
                if (vazio) vazio.selected = true;
            }
            this._mudou(silencioso || antes === this.valor().toString());
            return this;
        },
        limpar: function (silencioso) { return this.definir(this.multiplo ? [] : '', silencioso); },
        atualizar: function () { this._desenharGatilho(); if (!this.painel.classList.contains('c2fc-oculto')) this._desenharLista(this.busca ? this.busca.value : ''); return this; },
        definirOpcoes: function (lista, manterValor) {
            var self = this;
            var atual = this.valor();
            Array.prototype.slice.call(this.nativo.options).forEach(function (o) { if (o.value !== '' || self.multiplo) self.nativo.removeChild(o); });
            (lista || []).forEach(function (it) { self.nativo.appendChild(opcaoNova(it.text !== undefined ? it.text : it.name, it.value)); });
            if (manterValor) this.definir(atual, true); else this._desenharGatilho();
            return this;
        },
        habilitar: function (sim) {
            this.nativo.disabled = !sim;
            this.raiz.classList.toggle('c2fc-select-desabilitado', !sim);
            this.gatilho.setAttribute('tabindex', sim ? '0' : '-1');
            return this;
        },
        aoMudar: function (fn) { return this.on('mudou', fn); },
        destruir: function () {
            this.fechar(false);
            document.removeEventListener('mousedown', this._foraDeFoco);
            if (this._observador) this._observador.disconnect();
            delete this.nativo.value;
            delete this.nativo.selectedIndex;
            this.raiz.parentNode.insertBefore(this.nativo, this.raiz);
            this.raiz.parentNode.removeChild(this.raiz);
            this.nativo.classList.remove('c2fc-nativo');
            this.nativo.removeAttribute('aria-hidden');
            this.nativo.removeAttribute('tabindex');
            Controle.prototype.destruir.call(this);
        }
    });

    // =========================================================================== chave

    /** Chave liga/desliga sobre um checkbox nativo; aceita o input sozinho ou já dentro de `label.c2fc-chave`. */
    var Chave = estender(Controle, {
        montar: function () {
            var self = this;
            var input = this.input = this.elemento.tagName === 'INPUT' ? this.elemento : this.elemento.querySelector('input[type="checkbox"]');
            if (!input.closest('.c2fc-chave')) {
                var rotulo = el('label', { 'class': 'c2fc-chave' });
                input.parentNode.insertBefore(rotulo, input);
                rotulo.appendChild(input);
                rotulo.appendChild(el('span', { 'class': 'c2fc-chave-trilho', 'aria-hidden': 'true' }));
                if (this.opcoes.rotulo) rotulo.appendChild(el('span', { text: this.opcoes.rotulo }));
            }
            if (this.opcoes.aoMudar) this.on('mudou', this.opcoes.aoMudar);
            input.addEventListener('change', function () { self.emitir('mudou', input.checked); });
        },
        valor: function () { return this.input.checked; },
        definir: function (valor, silencioso) {
            var novo = !!valor;
            if (this.input.checked === novo) return this;
            this.input.checked = novo;
            if (!silencioso) { disparar(this.input, 'change'); }
            return this;
        },
        alternar: function () { return this.definir(!this.input.checked); },
        habilitar: function (sim) { this.input.disabled = !sim; return this; }
    });

    // =========================================================================== abas

    function chaveMemoriaAbas(elemento, query) {
        if (elemento.hasAttribute('data-c2f-abas-sem-memoria')) return null;
        var grupo = elemento.getAttribute('data-c2f-abas-chave') || elemento.id;
        var indice = Array.prototype.indexOf.call(document.querySelectorAll('[data-c2f-abas]'), elemento);
        if (!grupo && indice < 0) return null;

        var chave = 'c2f:abas:' + global.location.pathname + ':' + (grupo ? encodeURIComponent(grupo) : '@' + indice);
        var parametro = elemento.getAttribute('data-c2f-abas-param');
        if (parametro) return chave + '?param=' + encodeURIComponent(parametro) + ':' + JSON.stringify(query.getAll(parametro));
        if (elemento.getAttribute('data-c2f-abas-escopo') === 'query') {
            query.delete('tab');
            query.sort();
            return chave + '?query=' + query.toString();
        }
        return chave;
    }

    /** Abas: botões [data-c2f-aba="x"] e painéis [data-c2f-painel="x"] dentro do elemento. */
    var Abas = estender(Controle, {
        montar: function () {
            var self = this;
            function pertenceAoGrupo(item) {
                for (var pai = item.parentElement; pai && pai !== self.elemento; pai = pai.parentElement) {
                    if (pai.hasAttribute('data-c2f-abas')) return false;
                }
                return true;
            }
            this.botoes = Array.prototype.filter.call(this.elemento.querySelectorAll('[data-c2f-aba]'), pertenceAoGrupo);
            this.paineis = Array.prototype.filter.call(this.elemento.querySelectorAll('[data-c2f-painel]'), pertenceAoGrupo);
            this.botoes.forEach(function (b, i) {
                b.setAttribute('role', 'tab');
                b.classList.add('c2fc-aba');
                b.addEventListener('click', function () { self.definir(b.getAttribute('data-c2f-aba')); });
                b.addEventListener('keydown', function (ev) {
                    if (ev.key !== 'ArrowRight' && ev.key !== 'ArrowLeft') return;
                    var j = (i + (ev.key === 'ArrowRight' ? 1 : -1) + self.botoes.length) % self.botoes.length;
                    self.definir(self.botoes[j].getAttribute('data-c2f-aba'));
                    self.botoes[j].focus();
                });
            });
            this.lista = this.botoes[0] ? this.botoes[0].parentNode : null;
            if (this.lista) { this.lista.setAttribute('role', 'tablist'); this.lista.classList.add('c2fc-abas-lista'); }
            this.paineis.forEach(function (p) { p.setAttribute('role', 'tabpanel'); });
            if (this.lista && this.botoes.length >= 3 && !this.elemento.hasAttribute('data-c2f-abas-sem-seletor-mobile')) this._montarSeletor();
            var query = new global.URLSearchParams(global.location.search);
            var hash = global.location.hash.slice(1);
            try { hash = decodeURIComponent(hash); } catch (e) { hash = ''; }
            var tab = query.get('tab');
            this.chaveMemoria = chaveMemoriaAbas(this.elemento, query);
            var salva = null;
            if (this.chaveMemoria) {
                try { salva = global.sessionStorage.getItem(this.chaveMemoria); } catch (e) { /* armazenamento indisponível */ }
            }
            var inicial = this.encontrar(tab) || (hash && this.encontrar(hash)) || this.encontrar(salva);
            if (this.opcoes.aoMudar) this.on('mudou', this.opcoes.aoMudar);
            if (inicial) {
                this.definir(inicial.getAttribute('data-c2f-aba'), true);
                this.emitir('mudou', this.valor());
            } else {
                inicial = this.botoes.filter(function (b) { return b.getAttribute('aria-selected') === 'true'; })[0] || this.botoes[0];
                if (inicial) this.definir(inicial.getAttribute('data-c2f-aba'), true);
            }
        },
        encontrar: function (nome) {
            return this.botoes.find(function (b) { return b.getAttribute('data-c2f-aba') === nome; });
        },
        valor: function () { var a = this.botoes.filter(function (b) { return b.getAttribute('aria-selected') === 'true'; })[0]; return a ? a.getAttribute('data-c2f-aba') : null; },
        definir: function (nome, silencioso) {
            var antes = this.valor();
            this.botoes.forEach(function (b) {
                var sim = b.getAttribute('data-c2f-aba') === nome;
                b.setAttribute('aria-selected', sim ? 'true' : 'false');
                b.setAttribute('tabindex', sim ? '0' : '-1');
            });
            this.paineis.forEach(function (p) { p.hidden = p.getAttribute('data-c2f-painel') !== nome; });
            if (!silencioso && this.chaveMemoria && this.encontrar(nome)) {
                try { global.sessionStorage.setItem(this.chaveMemoria, nome); } catch (e) { /* armazenamento indisponível */ }
            }
            this._sincronizarSeletor();
            if (!silencioso && antes !== nome) this.emitir('mudou', nome);
            return this;
        },

        /**
         * REQ-308: abaixo de 640 px a faixa de abas (3 ou mais) dá lugar a um seletor compacto: botão com o
         * rótulo "Seção atual" (ou `data-c2f-abas-rotulo-mobile`), o nome e o ícone da aba ativa e uma seta,
         * que abre um painel com todas as abas (grade de 2 colunas a partir de 4). Escolher, Esc ou clique
         * fora fecha. O painel espelha as abas: texto, ícone (`[data-c2f-aba-icone]`, que só aparece aqui, ou
         * o primeiro <svg>), `hidden` e `disabled`. A escolha CLICA na aba original, então módulos que
         * escutam o clique da aba continuam funcionando. Se o módulo troca a aba por conta própria
         * (aria-selected), o seletor acompanha (MutationObserver). Opt-out: `data-c2f-abas-sem-seletor-mobile`.
         */
        _montarSeletor: function () {
            var self = this;
            var idPainel = idNovo('c2fc-abas-p-');
            this.gatilhoIcone = el('span', { 'class': 'c2fc-abas-gatilho-icone', 'aria-hidden': 'true' });
            this.gatilhoAtual = el('strong', { 'class': 'c2fc-abas-gatilho-atual' });
            var rotulo = this.elemento.getAttribute('data-c2f-abas-rotulo-mobile') || texto('secaoAtual');
            var gatilho = this.gatilho = el('button', { type: 'button', 'class': 'c2fc-abas-gatilho', 'aria-haspopup': 'true', 'aria-expanded': 'false', 'aria-controls': idPainel }, [
                this.gatilhoIcone,
                el('span', { 'class': 'c2fc-abas-gatilho-texto' }, [el('small', { text: rotulo }), this.gatilhoAtual]),
                iconeSvg(['m6 9 6 6 6-6'], 'c2fc-abas-chevron')
            ]);
            var painel = this.painelSeletor = el('div', { 'class': 'c2fc-abas-painel', id: idPainel, role: 'group', 'aria-label': this.lista.getAttribute('aria-label') || rotulo, hidden: true });
            this.opcoesSeletor = this.botoes.map(function (b) {
                var o = el('button', { type: 'button', 'class': 'c2fc-abas-opcao', 'data-c2f-abas-opcao': b.getAttribute('data-c2f-aba') });
                o.addEventListener('click', function () {
                    self._abrirSeletor(false);
                    if (!b.disabled) b.click();
                    gatilho.focus();
                });
                painel.appendChild(o);
                return o;
            });
            this.seletor = el('div', { 'class': 'c2fc-abas-seletor' }, [gatilho, painel]);
            this.lista.parentNode.insertBefore(this.seletor, this.lista);
            this.lista.classList.add('c2fc-abas-com-seletor');

            gatilho.addEventListener('click', function () { self._abrirSeletor(gatilho.getAttribute('aria-expanded') !== 'true'); });
            this.seletor.addEventListener('keydown', function (ev) {
                if (gatilho.getAttribute('aria-expanded') !== 'true') return;
                if (ev.key === 'Escape') {
                    ev.preventDefault();
                    ev.stopPropagation();
                    self._abrirSeletor(false);
                    gatilho.focus();
                    return;
                }
                var passo = { ArrowDown: 1, ArrowRight: 1, ArrowUp: -1, ArrowLeft: -1 }[ev.key];
                if (!passo) return;
                var visiveis = self.opcoesSeletor.filter(function (o) { return !o.hidden && !o.disabled; });
                if (!visiveis.length) return;
                ev.preventDefault();
                var i = visiveis.indexOf(document.activeElement);
                visiveis[(i + passo + visiveis.length) % visiveis.length].focus();
            });
            this.foraSeletor = function (ev) { if (self.seletor && !self.seletor.contains(ev.target)) self._abrirSeletor(false); };
            document.addEventListener('click', this.foraSeletor);
            if (typeof global.MutationObserver === 'function') {
                var agendado = false;
                this.observador = new global.MutationObserver(function () {
                    if (agendado) return;
                    agendado = true;
                    Promise.resolve().then(function () { agendado = false; self._sincronizarSeletor(); });
                });
                this.botoes.forEach(function (b) {
                    self.observador.observe(b, { attributes: true, attributeFilter: ['aria-selected', 'hidden', 'disabled', 'class'], childList: true, characterData: true, subtree: true });
                });
            }
        },
        _abrirSeletor: function (sim) {
            if (!this.seletor) return;
            this.painelSeletor.hidden = !sim;
            this.gatilho.setAttribute('aria-expanded', sim ? 'true' : 'false');
            this.seletor.classList.toggle('c2fc-abas-seletor-aberto', !!sim);
            if (!sim) return;
            this._sincronizarSeletor();
            var atual = this.opcoesSeletor.filter(function (o) { return o.getAttribute('aria-current') === 'true'; })[0];
            if (atual && atual.focus) atual.focus();
        },
        _sincronizarSeletor: function () {
            if (!this.seletor) return;
            var self = this;
            var ativa = this.botoes.filter(function (b) { return b.getAttribute('aria-selected') === 'true'; })[0]
                || this.botoes.filter(function (b) { return b.classList.contains('active'); })[0];
            var visiveis = 0;
            this.botoes.forEach(function (b, i) {
                var o = self.opcoesSeletor[i];
                while (o.firstChild) o.removeChild(o.firstChild);
                var icone = abaIcone(b);
                if (icone) o.appendChild(icone);
                o.appendChild(el('span', { text: abaRotulo(b) }));
                o.hidden = !!b.hidden;
                o.disabled = !!b.disabled;
                if (!o.hidden) visiveis++;
                if (b === ativa) o.setAttribute('aria-current', 'true'); else o.removeAttribute('aria-current');
            });
            this.painelSeletor.classList.toggle('c2fc-abas-painel-grade', visiveis >= 4);
            this.gatilhoAtual.textContent = ativa ? abaRotulo(ativa) : '';
            while (this.gatilhoIcone.firstChild) this.gatilhoIcone.removeChild(this.gatilhoIcone.firstChild);
            var iconeAtivo = ativa ? abaIcone(ativa) : null;
            if (iconeAtivo) this.gatilhoIcone.appendChild(iconeAtivo);
        },
        destruir: function () {
            if (this.observador) this.observador.disconnect();
            if (this.foraSeletor) document.removeEventListener('click', this.foraSeletor);
            if (this.seletor && this.seletor.parentNode) this.seletor.parentNode.removeChild(this.seletor);
            if (this.lista) this.lista.classList.remove('c2fc-abas-com-seletor');
            this.seletor = null;
            Controle.prototype.destruir.call(this);
        }
    });

    function abaRotulo(b) {
        return (b.getAttribute('data-c2f-aba-rotulo') || b.textContent || '').replace(/\s+/g, ' ').trim();
    }
    function abaIcone(b) {
        var icone = b.querySelector('[data-c2f-aba-icone]') || b.querySelector('svg');
        if (!icone) return null;
        var copia = icone.cloneNode(true);
        if (copia.removeAttribute) { copia.removeAttribute('data-c2f-aba-icone'); copia.removeAttribute('id'); }
        return copia;
    }

    // =========================================================================== calendário

    /**
     * REQ-300 (BL-050): calendário mensal sobre um <input type="date" data-c2f-calendario>. O input continua
     * sendo a fonte de verdade (o formulário o envia; `change` é disparado nele) e fica visualmente oculto.
     * Disponibilidade (opcional): lista fixa em `data-c2f-calendario-disponiveis` (JSON ["AAAA-MM-DD"]) ou
     * por mês via AJAX (`data-c2f-calendario-opcao`, `data-c2f-calendario-url`, `data-c2f-calendario-parametros`;
     * POST com `mes=AAAA-MM`, resposta `{disponiveis:[...]}` direta ou em `data`). Com disponibilidade, só os
     * dias listados podem ser escolhidos. `min`/`max` do input valem sempre. Semana começa no domingo
     * (`data-c2f-calendario-inicio="1"` para segunda). Opções JS equivalentes: disponiveis, ajax, inicioSemana.
     */
    function isoData(d) { return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); }
    function dataIso(s) {
        var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(s || ''));
        return m ? new Date(+m[1], +m[2] - 1, +m[3]) : null;
    }

    var Calendario = estender(Controle, {
        montar: function () {
            var self = this;
            var input = this.input = this.elemento;
            var op = this.opcoes;
            var lista = op.disponiveis || lerJson(input.getAttribute('data-c2f-calendario-disponiveis'), null);
            this.fixos = Array.isArray(lista) ? lista.slice() : null;
            this.ajax = op.ajax || (input.getAttribute('data-c2f-calendario-opcao') ? { opcao: input.getAttribute('data-c2f-calendario-opcao'),
                url: input.getAttribute('data-c2f-calendario-url') || global.location.pathname,
                parametros: lerJson(input.getAttribute('data-c2f-calendario-parametros')) } : null);
            this.inicioSemana = op.inicioSemana !== undefined ? op.inicioSemana : (input.getAttribute('data-c2f-calendario-inicio') === '1' ? 1 : 0);
            this.porMes = {};
            this.seq = 0;
            var lingua = document.documentElement.lang || undefined;
            this.fmtMes = new Intl.DateTimeFormat(lingua, { month: 'long', year: 'numeric' });
            this.fmtDia = new Intl.DateTimeFormat(lingua, { weekday: 'short' });
            this.fmtLongo = new Intl.DateTimeFormat(lingua, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });

            // A classe própria oculta o nativo também quando o calendário nasce pela API JS (sem o atributo).
            input.classList.add('c2fc-nativo', 'c2fc-calendario-nativo');
            input.tabIndex = -1;
            input.setAttribute('aria-hidden', 'true');
            this.raiz = el('div', { 'class': 'c2fc-calendario' + (this.fixos || this.ajax ? ' c2fc-calendario-com-vagas' : '') });
            this.anterior = el('button', { type: 'button', 'class': 'c2fc-calendario-nav', 'data-c2fc-mes-anterior': true, 'aria-label': texto('mesAnterior'), text: '‹' });
            this.proximo = el('button', { type: 'button', 'class': 'c2fc-calendario-nav', 'data-c2fc-mes-proximo': true, 'aria-label': texto('proximoMes'), text: '›' });
            this.titulo = el('h3', { 'class': 'c2fc-calendario-titulo', id: idNovo('c2fc-cal-'), 'aria-live': 'polite' });
            this.raiz.appendChild(el('div', { 'class': 'c2fc-calendario-topo' }, [this.anterior, this.titulo, this.proximo]));
            this.grade = el('table', { 'class': 'c2fc-calendario-grade', role: 'grid', 'aria-labelledby': this.titulo.id });
            this.raiz.appendChild(this.grade);
            if (this.fixos || this.ajax) {
                this.raiz.appendChild(el('p', { 'class': 'c2fc-calendario-legenda' }, [
                    el('span', { 'class': 'c2fc-legenda-disponivel', text: texto('disponivel') }),
                    el('span', { 'class': 'c2fc-legenda-indisponivel', text: texto('indisponivel') })]));
            }
            input.parentNode.insertBefore(this.raiz, input.nextSibling);

            var inicial = dataIso(input.value) || this._limitar(new Date());
            this.mes = new Date(inicial.getFullYear(), inicial.getMonth(), 1);
            this.foco = inicial;
            this.anterior.addEventListener('click', function () { self.irMes(-1); });
            this.proximo.addEventListener('click', function () { self.irMes(1); });
            this.grade.addEventListener('keydown', function (ev) { self._teclas(ev); });
            input.addEventListener('change', function () {
                var d = dataIso(input.value);
                if (d && (d.getMonth() !== self.mes.getMonth() || d.getFullYear() !== self.mes.getFullYear())) { self.mes = new Date(d.getFullYear(), d.getMonth(), 1); }
                if (d) self.foco = d;
                self._desenhar();
            });
            if (op.aoMudar) this.on('mudou', op.aoMudar);
            this._desenhar();
        },

        _limite: function (atributo) { return dataIso(this.input.getAttribute(atributo)); },
        _limitar: function (d) {
            var min = this._limite('min'), max = this._limite('max');
            if (min && d < min) return min;
            if (max && d > max) return max;
            return d;
        },
        _chaveMes: function (d) { return isoData(d).slice(0, 7); },
        _disponiveis: function () {
            if (this.fixos) return this.fixos;
            if (this.ajax) return this.porMes[this._chaveMes(this.mes)] || null;
            return null;
        },
        podeEscolher: function (d) {
            var min = this._limite('min'), max = this._limite('max');
            if ((min && d < min) || (max && d > max)) return false;
            if (!this.fixos && !this.ajax) return true;
            var vagas = this._disponiveis();
            return !!vagas && vagas.indexOf(isoData(d)) >= 0;
        },

        irMes: function (passo) {
            this.mes = new Date(this.mes.getFullYear(), this.mes.getMonth() + passo, 1);
            var dia = Math.min(this.foco.getDate(), new Date(this.mes.getFullYear(), this.mes.getMonth() + 1, 0).getDate());
            this.foco = new Date(this.mes.getFullYear(), this.mes.getMonth(), dia);
            this._desenhar(true);
            return this;
        },

        _carregarMes: function () {
            var self = this, ajax = this.ajax, chave = this._chaveMes(this.mes);
            if (!ajax || this.porMes[chave]) return;
            var seq = ++this.seq;
            var corpo = new URLSearchParams({ ajax: 'sim', ajaxOpcao: ajax.opcao, mes: chave });
            Object.keys(ajax.parametros || {}).forEach(function (k) { corpo.set(k, ajax.parametros[k]); });
            this.raiz.setAttribute('aria-busy', 'true');
            fetch(ajax.url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: corpo })
                .then(function (r) { return r.json(); })
                .then(function (j) {
                    var vagas = (j && j.data && j.data.disponiveis) || (j && j.disponiveis) || [];
                    self.porMes[chave] = Array.isArray(vagas) ? vagas : [];
                })
                .catch(function () { self.porMes[chave] = []; })
                .then(function () {
                    // Mês que o usuário já deixou para trás: guarda no cache, mas não redesenha.
                    if (seq !== self.seq) return;
                    self.raiz.removeAttribute('aria-busy');
                    self._desenhar();
                });
        },

        _desenhar: function (focar) {
            var self = this;
            this._carregarMes();
            this.titulo.textContent = this.fmtMes.format(this.mes);
            var min = this._limite('min'), max = this._limite('max');
            var primeiroDoMes = new Date(this.mes.getFullYear(), this.mes.getMonth(), 1);
            var ultimoDoMes = new Date(this.mes.getFullYear(), this.mes.getMonth() + 1, 0);
            this.anterior.disabled = !!(min && new Date(this.mes.getFullYear(), this.mes.getMonth(), 0) < min);
            this.proximo.disabled = !!(max && new Date(this.mes.getFullYear(), this.mes.getMonth() + 1, 1) > max);
            while (this.grade.firstChild) this.grade.removeChild(this.grade.firstChild);
            var cabeca = el('tr');
            for (var i = 0; i < 7; i++) {
                var diaSemana = new Date(2023, 0, 1 + ((i + this.inicioSemana) % 7)); // 01/01/2023 foi domingo
                cabeca.appendChild(el('th', { scope: 'col', abbr: this.fmtDia.format(diaSemana), text: this.fmtDia.format(diaSemana).replace('.', '') }));
            }
            this.grade.appendChild(el('thead', {}, [cabeca]));
            var corpo = el('tbody');
            var desloca = (primeiroDoMes.getDay() - this.inicioSemana + 7) % 7;
            var hoje = isoData(new Date()), escolhido = this.input.value;
            if (!this.podeEscolher(this.foco) || this.foco.getMonth() !== this.mes.getMonth()) {
                var achou = null;
                for (var d = 1; d <= ultimoDoMes.getDate() && !achou; d++) {
                    var c = new Date(this.mes.getFullYear(), this.mes.getMonth(), d);
                    if (this.podeEscolher(c)) achou = c;
                }
                if (achou && !(this.foco.getMonth() === this.mes.getMonth() && this.podeEscolher(this.foco))) this.foco = achou;
            }
            var linha = el('tr');
            for (var v = 0; v < desloca; v++) linha.appendChild(el('td', { role: 'gridcell', 'class': 'c2fc-calendario-vazio' }));
            for (var dia = 1; dia <= ultimoDoMes.getDate(); dia++) {
                if (linha.children.length === 7) { corpo.appendChild(linha); linha = el('tr'); }
                var data = new Date(this.mes.getFullYear(), this.mes.getMonth(), dia), iso = isoData(data);
                var livre = this.podeEscolher(data);
                var classes = 'c2fc-calendario-dia' + (iso === hoje ? ' c2fc-dia-hoje' : '')
                    + ((this.fixos || this.ajax) ? (livre ? ' c2fc-dia-disponivel' : ' c2fc-dia-indisponivel') : '');
                var botao = el('button', { type: 'button', 'class': classes, 'data-data': iso, tabindex: iso === isoData(this.foco) ? '0' : '-1',
                    'aria-selected': iso === escolhido ? 'true' : 'false', 'aria-label': this.fmtLongo.format(data) + (!livre && (this.fixos || this.ajax) ? ' — ' + texto('indisponivel') : ''),
                    text: String(dia) });
                if (!livre) { botao.disabled = true; botao.setAttribute('aria-disabled', 'true'); }
                botao.addEventListener('click', (function (alvo) { return function () { self.definir(alvo); }; })(iso));
                linha.appendChild(el('td', { role: 'gridcell' }, [botao]));
            }
            while (linha.children.length < 7) linha.appendChild(el('td', { role: 'gridcell', 'class': 'c2fc-calendario-vazio' }));
            corpo.appendChild(linha);
            this.grade.appendChild(corpo);
            if (focar) { var alvo = this.grade.querySelector('[tabindex="0"]'); if (alvo) alvo.focus(); }
        },

        _teclas: function (ev) {
            var passos = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 };
            var d = this.foco, novo = null;
            if (passos[ev.key] !== undefined) novo = new Date(d.getFullYear(), d.getMonth(), d.getDate() + passos[ev.key]);
            else if (ev.key === 'PageUp' || ev.key === 'PageDown') { ev.preventDefault(); return this.irMes(ev.key === 'PageUp' ? -1 : 1); }
            else if (ev.key === 'Home' || ev.key === 'End') {
                var dow = (d.getDay() - this.inicioSemana + 7) % 7;
                novo = new Date(d.getFullYear(), d.getMonth(), d.getDate() + (ev.key === 'Home' ? -dow : 6 - dow));
            } else if (ev.key === 'Enter' || ev.key === ' ') {
                ev.preventDefault();
                if (this.podeEscolher(d)) this.definir(isoData(d));
                return;
            } else return;
            ev.preventDefault();
            var mudouMes = novo.getMonth() !== this.mes.getMonth() || novo.getFullYear() !== this.mes.getFullYear();
            this.foco = novo;
            if (mudouMes) this.mes = new Date(novo.getFullYear(), novo.getMonth(), 1);
            this._desenhar(true);
            // _desenhar pode ter movido o foco para o primeiro dia livre; navegação por teclado mantém o pedido.
            var exato = this.grade.querySelector('[data-data="' + isoData(novo) + '"]');
            if (exato && !mudouMes) { this.grade.querySelectorAll('[tabindex="0"]').forEach(function (b) { b.tabIndex = -1; }); exato.tabIndex = 0; exato.focus(); }
        },

        valor: function () { return this.input.value || null; },
        definir: function (valor, silencioso) {
            var d = dataIso(valor);
            if (valor && (!d || !this.podeEscolher(d))) return this;
            if (this.input.value === (valor || '')) { this._desenhar(); return this; }
            this.input.value = valor || '';
            if (d) { this.foco = d; this.mes = new Date(d.getFullYear(), d.getMonth(), 1); }
            if (!silencioso) { disparar(this.input, 'input'); disparar(this.input, 'change'); this.emitir('mudou', this.input.value); }
            else this._desenhar();
            return this;
        },
        disponibilidade: function (lista) { this.fixos = Array.isArray(lista) ? lista.slice() : null; this._desenhar(); return this; },
        /** Vagas dependem de um filtro que mudou (ex.: serviço escolhido): novos parâmetros, cache limpo. */
        recarregar: function (parametros) {
            if (!this.ajax) return this;
            if (parametros) this.ajax.parametros = parametros;
            this.porMes = {};
            ++this.seq;
            if (this.input.value && !this._limite('min') && !this._limite('max')) this.foco = dataIso(this.input.value) || this.foco;
            this._desenhar();
            return this;
        },
        habilitar: function (sim) { this.input.disabled = !sim; this.raiz.classList.toggle('c2fc-calendario-desabilitado', !sim); return this; }
    });

    registrar('select', Select);
    registrar('chave', Chave);
    registrar('abas', Abas);
    registrar('calendario', Calendario);

    function iniciar(raiz) {
        raiz = raiz || document;
        Array.prototype.forEach.call(raiz.querySelectorAll('[data-c2f-controle]'), function (no) { criar(no.getAttribute('data-c2f-controle'), no); });
        // Atalhos antigos desta mesma fatia.
        Array.prototype.forEach.call(raiz.querySelectorAll('select[data-c2f-select]'), function (no) { criar('select', no); });
        Array.prototype.forEach.call(raiz.querySelectorAll('[data-c2f-abas]'), function (no) { criar('abas', no); });
        Array.prototype.forEach.call(raiz.querySelectorAll('input[type="date"][data-c2f-calendario]'), function (no) { criar('calendario', no); });
    }

    global.c2fControles = {
        Controle: Controle, estender: estender, registrar: registrar, criar: criar, de: de, iniciar: iniciar,
        tipos: tipos, dialogo: dialogos, aviso: aviso, carregando: carregando, texto: texto, formatado: formatado,
        // Atalhos.
        select: function (nativo, opcoes) { return nativo && nativo.tagName === 'SELECT' ? criar('select', nativo, opcoes) : null; },
        calendario: function (input, opcoes) { return input && input.tagName === 'INPUT' ? criar('calendario', input, opcoes) : null; },
        instancia: de
    };

    // =========================================================================== ponte Fomantic

    function ponte($) {
        if (!$ || !$.fn || $.fn.dropdown) return;

        /** Div de dropdown do Fomantic (input escondido + .menu .item) vira um <select> nativo equivalente. */
        function selectDoDiv(div) {
            if (div.c2fPonteSelect) return div.c2fPonteSelect;
            var existente = div.querySelector('select');
            if (existente) { div.c2fPonteSelect = existente; return existente; }
            var oculto = null;
            var padrao = null;
            Array.prototype.forEach.call(div.children, function (c) {
                if (c.tagName === 'INPUT' && c.type === 'hidden') oculto = c;
                if (c.classList.contains('text')) padrao = c;
            });
            var nativo = el('select', { 'class': 'c2fc-ponte-select', name: oculto ? oculto.getAttribute('name') : null });
            if (div.classList.contains('multiple')) nativo.multiple = true;
            nativo.appendChild(opcaoNova(padrao ? padrao.textContent.trim() : texto('selecione'), ''));
            Array.prototype.forEach.call(div.querySelectorAll('.menu .item'), function (item) {
                var valor = item.hasAttribute('data-value') ? item.getAttribute('data-value') : item.textContent.trim();
                nativo.appendChild(opcaoNova(item.getAttribute('data-text') || item.textContent.trim(), valor));
            });
            var atuais = oculto && oculto.value ? oculto.value.split(',') : [];
            Array.prototype.forEach.call(nativo.options, function (o) { o.selected = atuais.indexOf(o.value) >= 0; });
            Array.prototype.forEach.call(div.children, function (c) { c.style.display = 'none'; });
            if (oculto) oculto.removeAttribute('name');
            div.appendChild(nativo);
            div.c2fPonteSelect = nativo;
            nativo.addEventListener('change', function () {
                if (oculto) oculto.value = Array.prototype.filter.call(nativo.options, function (o) { return o.selected; }).map(function (o) { return o.value; }).join(',');
            });
            return nativo;
        }

        function controleDe(no, configuracao) {
            var nativo = no.tagName === 'SELECT' ? no : selectDoDiv(no);
            var api = criar('select', nativo, { busca: no.classList.contains('search') ? true : undefined });
            if (configuracao && typeof configuracao === 'object' && !api.ponteConfigurada) {
                api.ponteConfigurada = true;
                api.on('mudou', function (valor, rotulo) {
                    var v = Array.isArray(valor) ? valor.join(',') : valor;
                    if (configuracao.onChange) configuracao.onChange.call(no, v, Array.isArray(rotulo) ? rotulo.join(',') : rotulo, $(no));
                });
            }
            return api;
        }

        $.fn.dropdown = function (comando) {
            var args = Array.prototype.slice.call(arguments, 1);
            var retorno;
            this.each(function () {
                var api = controleDe(this, typeof comando === 'object' ? comando : null);
                if (typeof comando !== 'string') return;
                switch (comando) {
                    case 'get value': retorno = Array.isArray(api.valor()) ? api.valor().join(',') : api.valor(); break;
                    case 'get text': retorno = Array.isArray(api.rotulo()) ? api.rotulo().join(',') : api.rotulo(); break;
                    case 'set selected': case 'set exactly': case 'set value': api.definir(args[0], args[1] === true); break;
                    case 'clear': case 'restore defaults': api.limpar(args[0] === true); break;
                    case 'refresh': api.atualizar(); break;
                    case 'show': api.abrir(); break;
                    case 'hide': api.fechar(); break;
                    case 'destroy': api.destruir(); break;
                    default: break;
                }
            });
            return retorno !== undefined ? retorno : this;
        };

        $.fn.checkbox = function (comando) {
            var retorno;
            this.each(function () {
                var caixa = this;
                var input = caixa.tagName === 'INPUT' ? caixa : caixa.querySelector('input[type="checkbox"], input[type="radio"]');
                if (!input) return;
                caixa.classList.add('c2fc-ponte-checkbox');
                if (!caixa.c2fPonte) {
                    caixa.c2fPonte = { ao: [] };
                    input.addEventListener('change', function () { caixa.c2fPonte.ao.forEach(function (f) { f(input.checked); }); });
                    var rotulo = caixa.querySelector('label');
                    if (rotulo && !rotulo.getAttribute('for')) rotulo.addEventListener('click', function (ev) { if (ev.target !== input) { ev.preventDefault(); input.click(); } });
                }
                if (comando && typeof comando === 'object') {
                    caixa.c2fPonte.ao.push(function (marcado) {
                        if (comando.onChange) comando.onChange.call(input);
                        if (marcado && comando.onChecked) comando.onChecked.call(input);
                        if (!marcado && comando.onUnchecked) comando.onUnchecked.call(input);
                    });
                    return;
                }
                var mudar = function (valor, silencioso) { if (input.checked === valor) return; input.checked = valor; if (!silencioso) disparar(input, 'change'); };
                switch (comando) {
                    case 'is checked': retorno = input.checked; break;
                    case 'is unchecked': retorno = !input.checked; break;
                    case 'check': mudar(true); break;
                    case 'uncheck': mudar(false); break;
                    case 'set checked': mudar(true, true); break;
                    case 'set unchecked': mudar(false, true); break;
                    case 'toggle': mudar(!input.checked); break;
                    case 'enable': case 'set enabled': input.disabled = false; break;
                    case 'disable': case 'set disabled': input.disabled = true; break;
                    default: break;
                }
            });
            return retorno !== undefined ? retorno : this;
        };

        // Abas: cada grupo é o conjunto de irmãos (itens no mesmo menu, painéis no mesmo pai), para
        // que abas aninhadas (o editor tem o grupo do código dentro de um painel) não se desliguem.
        function irmaosComAba(no) {
            return no && no.parentNode ? Array.prototype.filter.call(no.parentNode.children, function (c) { return c.hasAttribute('data-tab'); }) : [];
        }
        function abaAtivar(nome, raiz) {
            raiz = raiz || document;
            var seletor = '[data-tab="' + String(nome).replace(/["\\]/g, '\\$&') + '"]';
            var item = raiz.querySelector('.item' + seletor) || document.querySelector('.item' + seletor);
            var painel = raiz.querySelector('.tab' + seletor) || document.querySelector('.tab' + seletor);
            irmaosComAba(item).forEach(function (i) { i.classList.toggle('active', i === item); });
            irmaosComAba(painel).forEach(function (p) { if (p.classList.contains('tab')) { p.classList.add('c2fc-ponte-tab'); p.classList.toggle('active', p === painel); } });
            var configuracao = (item && item.c2fPonteTab) || {};
            if (configuracao.onLoad) configuracao.onLoad.call(painel, nome, [], false);
            if (configuracao.onVisible) configuracao.onVisible.call(painel, nome);
        }

        $.fn.tab = function (comando, aba) {
            if (comando === 'change tab') { abaAtivar(aba, null); return this; }
            var configuracao = typeof comando === 'object' && comando ? comando : {};
            var ativo = null;
            this.each(function () {
                var item = this;
                var painel = document.querySelector('.tab[data-tab="' + item.getAttribute('data-tab') + '"]');
                irmaosComAba(painel).forEach(function (p) { if (p.classList.contains('tab')) p.classList.add('c2fc-ponte-tab'); });
                if (item.classList.contains('active')) ativo = item;
                var novo = !item.c2fPonteTab;
                item.c2fPonteTab = configuracao;
                if (!novo) return;
                item.addEventListener('click', function (ev) { ev.preventDefault(); abaAtivar(item.getAttribute('data-tab'), item.c2fPonteTab.context ? $(item.c2fPonteTab.context)[0] : null); });
            });
            // Como o Fomantic, a inicialização carrega a aba que já está ativa.
            if (ativo && (configuracao.onLoad || configuracao.onVisible)) abaAtivar(ativo.getAttribute('data-tab'), null);
            return this;
        };

        function prepararModal(modal) {
            if (modal.c2fPonte) return modal.c2fPonte;
            var fundo = el('div', { 'class': 'c2fc-overlay c2fc-oculto', 'data-c2fc-ponte-modal': true });
            // Como o Fomantic, o modal vai para o body: no editor ele mora dentro de um pai escondido.
            document.body.appendChild(fundo);
            fundo.appendChild(modal);
            modal.classList.add('c2fc-ponte-modal');
            modal.style.display = 'block';
            var estado = { fundo: fundo, config: {}, aberto: false };
            estado.fechar = function () {
                if (!estado.aberto) return;
                estado.aberto = false;
                fundo.classList.add('c2fc-oculto');
                if (estado.config.onHide) estado.config.onHide.call(modal);
                if (estado.config.onHidden) estado.config.onHidden.call(modal);
            };
            modal.addEventListener('click', function (ev) {
                var aprovar = ev.target.closest('.actions .approve, .actions .ok, .actions .positive');
                var negar = ev.target.closest('.actions .deny, .actions .cancel, .actions .negative, .close');
                if (aprovar) { if (!estado.config.onApprove || estado.config.onApprove.call(modal, $(aprovar)) !== false) estado.fechar(); }
                else if (negar) { if (!estado.config.onDeny || estado.config.onDeny.call(modal, $(negar)) !== false) estado.fechar(); }
            });
            fundo.addEventListener('mousedown', function (ev) { if (ev.target === fundo && estado.config.closable !== false) estado.fechar(); });
            document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape' && estado.aberto && estado.config.closable !== false) estado.fechar(); });
            modal.c2fPonte = estado;
            return estado;
        }

        $.fn.modal = function (comando, chave, valor) {
            if (comando === 'is active') return !!(this[0] && this[0].c2fPonte && this[0].c2fPonte.aberto);
            this.each(function () {
                var estado = prepararModal(this);
                if (comando && typeof comando === 'object') { Object.keys(comando).forEach(function (k) { estado.config[k] = comando[k]; }); return; }
                if (comando === 'setting') { if (typeof chave === 'object') Object.keys(chave).forEach(function (k) { estado.config[k] = chave[k]; }); else estado.config[chave] = valor; return; }
                if (comando === 'show' || (comando === 'toggle' && !estado.aberto)) {
                    estado.aberto = true;
                    estado.fundo.classList.remove('c2fc-oculto');
                    if (estado.config.onShow) estado.config.onShow.call(this);
                    if (estado.config.onVisible) estado.config.onVisible.call(this);
                } else if (comando === 'hide' || comando === 'toggle') {
                    estado.fechar();
                }
            });
            return this;
        };

        $.fn.dimmer = function (comando) {
            this.each(function () {
                var alvo = this.classList.contains('dimmer') ? this : null;
                if (!alvo) Array.prototype.forEach.call(this.children, function (c) { if (c.classList.contains('dimmer')) alvo = c; });
                if (!alvo) { carregando(this, comando !== 'hide'); return; }
                alvo.classList.add('c2fc-ponte-dimmer');
                if (comando === 'show') alvo.classList.add('active');
                else if (comando === 'hide') alvo.classList.remove('active');
            });
            return this;
        };

        $.fn.popup = function () {
            this.each(function () {
                var dica = this.getAttribute('data-content') || this.getAttribute('data-tooltip') || this.getAttribute('title');
                if (dica) { this.setAttribute('data-c2f-dica', dica); this.removeAttribute('title'); }
            });
            return this;
        };

        // Formulário: só o que os módulos usam do Fomantic (regras de vazio, valores, reset), com erro inline.
        function formCampo(form, id) {
            return form.querySelector('[data-validate="' + id + '"]') || form.querySelector('#' + id) || form.querySelector('[name="' + id + '"]');
        }
        function formValidar(form) {
            var estado = form.c2fPonteForm || { campos: {} };
            var valido = true;
            Array.prototype.forEach.call(form.querySelectorAll('.c2fc-ponte-form-erro'), function (e) { e.remove(); });
            Object.keys(estado.campos).forEach(function (chave) {
                var campo = estado.campos[chave];
                var entrada = formCampo(form, campo.identifier || chave);
                if (!entrada) return;
                (campo.rules || []).some(function (regra) {
                    var vazio = String(entrada.value || '').trim() === '';
                    if ((regra.type === 'empty' || regra.type === 'notEmpty') && vazio) {
                        valido = false;
                        entrada.setAttribute('aria-invalid', 'true');
                        var erro = el('p', { 'class': 'c2fc-campo-erro c2fc-ponte-form-erro', role: 'alert' });
                        erro.textContent = regra.prompt || texto('atencao');
                        entrada.insertAdjacentElement('afterend', erro);
                        return true;
                    }
                    entrada.removeAttribute('aria-invalid');
                    return false;
                });
            });
            estado.valido = valido;
            form.c2fPonteForm = estado;
            return valido;
        }
        if (!$.fn.form) $.fn.form = function (comando, chave, valor) {
            var retorno;
            this.each(function () {
                var form = this;
                if (!form.c2fPonteForm) form.c2fPonteForm = { campos: {}, valido: true };
                if (comando && typeof comando === 'object') { form.c2fPonteForm.campos = comando.fields || {}; return; }
                switch (comando) {
                    case 'validate form': retorno = formValidar(form); break;
                    case 'is valid': retorno = formValidar(form); break;
                    case 'get value': { var c = formCampo(form, chave); retorno = c ? c.value : undefined; break; }
                    case 'get values': retorno = {}; Array.prototype.forEach.call(form.querySelectorAll('[name]'), function (c) { retorno[c.name] = c.value; }); break;
                    case 'set value': { var d = formCampo(form, chave); if (d) d.value = valor; break; }
                    case 'reset': case 'clear':
                        if (typeof form.reset === 'function') form.reset();
                        Array.prototype.forEach.call(form.querySelectorAll('.c2fc-ponte-form-erro'), function (e) { e.remove(); });
                        break;
                    default: break;
                }
            });
            return retorno !== undefined ? retorno : this;
        };

        // Toast: o aviso da biblioteca, com título, classe (success/error/warning) e ações com clique.
        if (!$.fn.toast) $.fn.toast = function (cfg) {
            cfg = cfg || {};
            var classe = String(cfg['class'] || '');
            var tipo = /error|red|negative/.test(classe) ? 'erro' : (/success|green|positive/.test(classe) ? 'sucesso' : (/warning|orange|yellow/.test(classe) ? 'alerta' : 'info'));
            var tempo = cfg.displayTime === 0 || cfg.displayTime === '0' ? 0 : (cfg.displayTime === 'auto' || cfg.displayTime === undefined ? undefined : parseInt(cfg.displayTime, 10));
            if (cfg.actions && cfg.actions.length && tempo === undefined) tempo = 0;
            var mensagem = (cfg.title ? cfg.title + ' — ' : '') + String(cfg.message || '').replace(/<[^>]*>/g, '');
            var fechar = aviso(mensagem, tipo, tempo);
            var itens = document.querySelectorAll('.c2fc-avisos .c2fc-aviso');
            var item = itens[itens.length - 1];
            (cfg.actions || []).forEach(function (acao) {
                if (!item) return;
                var botao = el('button', { type: 'button', 'class': 'c2fc-aviso-acao', text: String(acao.text || '').replace(/<[^>]*>/g, '') });
                botao.addEventListener('click', function () {
                    var manter = typeof acao.click === 'function' ? acao.click.call(botao) === false : false;
                    if (!manter) fechar();
                });
                item.insertBefore(botao, item.lastChild);
            });
            return this;
        };

        $.fn.search = function () { return this; };
        if (!$.fn.transition) {
            $.fn.transition = function (animacao) {
                this.each(function () {
                    if (/out/.test(String(animacao)) || animacao === 'hide') this.style.display = 'none';
                    else if (/in/.test(String(animacao)) || animacao === 'show') this.style.display = '';
                });
                return this;
            };
        }
        global.c2fControles.ponteAtiva = true;
        // Sem o Fomantic, as dicas `data-tooltip`/`data-position` dele passam a ser desenhadas por controles.css.
        document.documentElement.classList.add('c2fc-sem-fomantic');
    }

    // =========================================================================== campo imagepick
    // O campo de imagem do interface (`widget-imagem`) era ligado pelo `interface.js` legado, que não vai
    // às páginas Tailwind. Mesmo contrato: `gestor.interface.imagepick`, modal `.iframePagina` com o
    // admin-arquivos e a resposta por `postMessage`. Só liga com a ponte ativa (sem o legado na página).

    function imagemValor(caixa, seletor, valor) {
        var alvo = caixa.querySelector(seletor);
        if (!alvo) return;
        var span = alvo.querySelector('.widgetImage-valor');
        if (span) { span.textContent = valor; return; }
        var icone = alvo.querySelector('.icon');
        if (icone && icone.nextSibling) icone.nextSibling.remove();
        alvo.appendChild(document.createTextNode(valor));
    }

    function imagemPreencher(caixa, dados) {
        var id = caixa.querySelector('input._gestor-widgetImage-file-id');
        var caminho = caixa.querySelector('input._gestor-widgetImage-file-caminho');
        var img = caixa.querySelector('.widgetImage-image');
        var nome = caixa.querySelector('.widgetImage-nome');
        if (id) id.value = dados.fileId !== undefined ? dados.fileId : dados.id;
        if (caminho) caminho.value = dados.caminho || '';
        var url = caixa.querySelector('[data-c2f-imagem-url]');
        if (url) url.value = dados.caminho || '';
        if (img) img.setAttribute('src', dados.imgSrc || '');
        if (nome) nome.textContent = dados.nome || '';
        imagemValor(caixa, '.widgetImage-data', dados.data || '');
        imagemValor(caixa, '.widgetImage-tipo', dados.tipo || '');
    }

    function imagemSeletor() {
        var $ = global.jQuery;
        var config = global.gestor && global.gestor.interface && global.gestor.interface.imagepick;
        if ((!global.c2fControles.ponteAtiva && !global.c2fDistributedFilePicker)
            || !$ || !config || global.c2fControles.imagemLigada || !document.querySelector('._gestor-widgetImage-cont')) return;
        global.c2fControles.imagemLigada = true;
        var atual = null;
        function selecionar(caixa, dados) {
            if (!/^image\//.test(String(dados.tipo || ''))) {
                dialogo('alerta', (config.alertas && config.alertas.naoImagem) || texto('atencao'), null, { formatado: true });
                return false;
            }
            imagemPreencher(caixa, dados);
            return true;
        }
        document.addEventListener('input', function (ev) {
            if (!ev.target.matches('[data-c2f-imagem-url]')) return;
            var url = ev.target.value.trim();
            if (url && !/^(https?:\/\/|\/|[^:]+$)/i.test(url)) return;
            imagemPreencher(ev.target.closest('._gestor-widgetImage-cont'), { fileId: '-1', caminho: url, imgSrc: url });
        });
        document.addEventListener('click', function (ev) {
            var adicionar = ev.target.closest('._gestor-widgetImage-btn-add');
            var remover = ev.target.closest('._gestor-widgetImage-btn-del');
            if (remover) { ev.preventDefault(); imagemPreencher(remover.closest('._gestor-widgetImage-cont'), config.padroes || {}); return; }
            if (!adicionar) return;
            ev.preventDefault();
            var caixa = adicionar.closest('._gestor-widgetImage-cont');
            if (global.c2fDistributedFilePicker) {
                global.c2fDistributedFilePicker(config.modal, function (dados) {
                    selecionar(caixa, Object.assign({}, dados, { caminho: dados.url }));
                });
                return;
            }
            var modal = document.querySelector('.ui.modal.iframePagina');
            if (!modal) return;
            atual = caixa;
            var cabeca = modal.querySelector('.header');
            var cancelar = modal.querySelector('.cancel');
            if (cabeca && config.modal) cabeca.textContent = config.modal.head || '';
            if (cancelar && config.modal) cancelar.textContent = config.modal.cancel || '';
            var quadro = modal.querySelector('iframe');
            var $modal = $(modal);
            $modal.dimmer('show');
            quadro.onload = function () { $modal.dimmer('hide'); };
            quadro.setAttribute('src', config.modal ? config.modal.url : 'about:blank');
            $modal.modal('show');
        });
        global.addEventListener('message', function (ev) {
            var quadro = document.querySelector('.ui.modal.iframePagina iframe');
            if (!atual || ev.origin !== global.location.origin || !quadro || ev.source !== quadro.contentWindow) return;
            var dados;
            try {
                var msg = JSON.parse(ev.data);
                if (msg.moduloId !== 'admin-arquivos') return;
                dados = JSON.parse(decodeURI(msg.data));
            } catch (e) { return; }
            if (!selecionar(atual, dados)) return;
            atual = null;
            $('.ui.modal.iframePagina').modal('hide');
        });
    }
    global.c2fControles.imagemPreencher = imagemPreencher;

    // A ponte entra já (para quem chama `$.fn.dropdown` no próprio `ready`) e de novo no carregamento.
    // Com o Fomantic, que carrega antes deste arquivo, `$.fn.dropdown` existe e a ponte não entra.
    ponte(global.jQuery);
    // req-219: o `interface.js` legado marcava os checkboxes de `data-checked="checked"` (o PHP troca o
    // marcador por "checked" ou vazio). Na página Tailwind ele não existe; a biblioteca faz o mesmo.
    function marcarDataChecked(raiz) {
        if (!global.c2fControles.ponteAtiva) return;
        Array.prototype.forEach.call((raiz || document).querySelectorAll('input[data-checked]'), function (input) {
            if (input.c2fDataChecked) return;
            input.c2fDataChecked = true;
            if (input.getAttribute('data-checked') === 'checked') input.checked = true;
        });
    }
    global.c2fControles.marcarDataChecked = marcarDataChecked;

    // REQ-243: select com `data-c2f-select` que entra na página depois da carga (linha clonada de um
    // <template>, bloco vindo por AJAX) também vira controle. O que já está dentro de um controle fica de fora.
    function observarSelects() {
        if (!global.MutationObserver || !document.body) return;
        var montar = function (no) {
            if (no.closest('template')) return;
            var casca = no.closest('.c2fc-select');
            // Cópia de um controle já montado (linha ou caixa clonada do DOM, como a de "Adicionar variável"):
            // a casca veio junto, mas sem o controle por trás, e o select não respondia. Sai a casca copiada
            // e o select é montado de novo.
            if (casca) {
                // A marca é propriedade do elemento, não atributo: `cloneNode` não a leva, e é assim que se
                // distingue a casca viva da copiada.
                if (casca.c2fcViva) return;
                casca.parentNode.insertBefore(no, casca);
                casca.parentNode.removeChild(casca);
                no.classList.remove('c2fc-nativo');
                no.removeAttribute('aria-hidden');
                no.removeAttribute('tabindex');
            }
            criar('select', no);
        };
        new global.MutationObserver(function (registros) {
            registros.forEach(function (registro) {
                Array.prototype.forEach.call(registro.addedNodes, function (no) {
                    if (no.nodeType !== 1) return;
                    // Com o atributo, ou já dentro de uma casca de controle (cópia de controle montado por código).
                    var serve = function (s) { return s.hasAttribute('data-c2f-select') || (s.parentElement && s.parentElement.classList.contains('c2fc-select')); };
                    if (no.tagName === 'SELECT' && serve(no)) montar(no);
                    Array.prototype.filter.call(no.querySelectorAll('select'), serve).forEach(montar);
                });
            });
        }).observe(document.body, { childList: true, subtree: true });
    }

    function preparar() { ponte(global.jQuery); marcarDataChecked(document); iniciar(document); imagemSeletor(); observarSelects(); }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', preparar); else preparar();
})(window);
