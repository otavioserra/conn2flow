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
        secaoAtual: 'Current section', subnav: 'Module sections', filtros: 'Filters', selecionarCor: 'Select color' };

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

    // =========================================================================== movimento (REQ-360)

    /**
     * REQ-360 — camada de movimento leve, sem dependência: `c2fControles.movimento`.
     * O visual (durações, curvas, classes de estado) é do controles.css; aqui só ficam estado e medição.
     * Tudo respeita `prefers-reduced-motion: reduce` (vira instantâneo) e funciona sem matchMedia/rAF.
     */
    function reduzido() {
        try {
            // REQ-364/366: a preferência do usuário no painel (`html[data-c2f-reduced-motion="1"]`) vale como a do sistema.
            var raiz = document.documentElement;
            if (raiz && raiz.getAttribute('data-c2f-reduced-motion') === '1') return true;
            return !!(global.matchMedia && global.matchMedia('(prefers-reduced-motion: reduce)').matches);
        } catch (e) { return false; }
    }

    // REQ-445: no painel, os efeitos do jQuery (slideDown, fadeOut) seguem a mesma leitura. Só religa o que esta função
    // desligou: `jQuery.fx.off` ligado por outro código fica como está.
    var jQueryParado = null;
    function ajustarJQuery() {
        var $ = global.jQuery;
        if (!$ || !$.fx || !document.getElementById('c2f-admin-shell')) return;
        if (reduzido()) {
            if (!$.fx.off) { $.fx.off = true; jQueryParado = $; }
        } else if (jQueryParado) {
            jQueryParado.fx.off = false;
            jQueryParado = null;
        }
    }
    function observarMovimento() {
        if (document.c2fcMovimentoObservado) return;
        document.c2fcMovimentoObservado = true;
        document.addEventListener('c2f:preferencia-atualizada', function (ev) {
            if (ev.detail && ev.detail.chave === 'ui_reduzir_animacoes') ajustarJQuery();
        });
        try {
            var sistema = global.matchMedia && global.matchMedia('(prefers-reduced-motion: reduce)');
            if (sistema && sistema.addEventListener) sistema.addEventListener('change', ajustarJQuery);
            else if (sistema && sistema.addListener) sistema.addListener(ajustarJQuery);
        } catch (e) { /* sem matchMedia vale só a preferência */ }
    }

    // rAF com reserva por temporizador (ambiente sem rAF); devolve uma função que cancela.
    function quadro(fn) {
        if (typeof global.requestAnimationFrame === 'function') {
            var id = global.requestAnimationFrame(fn);
            return function () { if (typeof global.cancelAnimationFrame === 'function') global.cancelAnimationFrame(id); };
        }
        var t = setTimeout(fn, 16);
        return function () { clearTimeout(t); };
    }

    // Maior duração (ms) de animação/transição ativa no nó, lida UMA vez depois de pôr a classe de saída.
    function duracaoMovimento(no) {
        var cs;
        try { cs = global.getComputedStyle ? global.getComputedStyle(no) : null; } catch (e) { cs = null; }
        if (!cs) return 0;
        function lista(v) { return String(v || '').split(',').map(function (p) { p = p.trim(); var n = parseFloat(p); return isNaN(n) ? 0 : (/ms$/.test(p) ? n : n * 1000); }); }
        function maior(duracoes, atrasos) { var m = 0; duracoes.forEach(function (d, i) { m = Math.max(m, d + (atrasos[i % (atrasos.length || 1)] || 0)); }); return m; }
        var nomes = String(cs.animationName || '').trim();
        var anim = nomes && nomes !== 'none' ? maior(lista(cs.animationDuration), lista(cs.animationDelay)) : 0;
        var trans = maior(lista(cs.transitionDuration), lista(cs.transitionDelay));
        return Math.max(anim, trans);
    }

    // REQ-360: põe a classe de saída e remove o nó no fim da animação/transição, com reserva por tempo
    // (~300 ms). Sob reduced motion ou sem movimento declarado no CSS (CSS antigo, jsdom), remove na hora.
    function sairDepois(no, classe, aoRemover) {
        var feito = false;
        function remover() {
            if (feito) return;
            feito = true;
            no.removeEventListener('animationend', fim);
            no.removeEventListener('transitionend', fim);
            clearTimeout(relogio);
            if (no.parentNode) no.parentNode.removeChild(no);
            if (aoRemover) aoRemover();
        }
        function fim(ev) { if (ev.target === no) remover(); }
        var relogio = null;
        no.classList.add(classe);
        var duracao = reduzido() ? 0 : duracaoMovimento(no);
        if (!(duracao > 0)) { remover(); return; }
        no.addEventListener('animationend', fim);
        no.addEventListener('transitionend', fim);
        relogio = setTimeout(remover, Math.min(1000, Math.max(300, duracao + 50)));
    }

    /**
     * REQ-360 (FLIP, REQ-308 multi-linha): indicador `.c2fc-indicador-deslizante` dentro do container
     * (`.c2fc-com-indicador`, position:relative no CSS). Escreve --c2fc-ind-x/y/w/h (px) do item ativo.
     * Mesma linha: só troca as variáveis (o CSS anima). Linha diferente (flex-wrap): `.c2fc-indicador-trocando`
     * + `.c2fc-indicador-instantaneo` e fade no quadro seguinte, sem atravessar na diagonal. Primeira colocação,
     * resize e reduced motion: instantâneo. Item ausente/oculto (offsetWidth 0, lista display:none no
     * seletor compacto <640 px, aba em modal fechado): indicador escondido, sem erro.
     * Devolve o handle `{ atualizar(ativo?), destruir() }` (um por container; chamadas seguintes o reaproveitam).
     */
    var indicadores = typeof WeakMap === 'function' ? new WeakMap() : null;

    function Indicador(container) {
        var self = this;
        this.container = container;
        this.ativo = null;
        this.colocado = false;
        this.ultimoTop = null;
        this.seq = 0;
        this.cancelarLimpeza = null;
        this.cancelarResize = null;
        container.classList.add('c2fc-com-indicador');
        this.span = Array.prototype.filter.call(container.children, function (c) { return c.classList.contains('c2fc-indicador-deslizante'); })[0]
            || container.appendChild(el('span', { 'class': 'c2fc-indicador-deslizante', 'aria-hidden': 'true' }));
        // Leitura agrupada num quadro: vários resizes seguidos = uma medição só.
        this.aoRedimensionar = function () {
            if (self.cancelarResize) return;
            self.cancelarResize = quadro(function () { self.cancelarResize = null; self.mover(self.ativo, true); });
        };
        // Observa o container E o item ativo (o alvo troca a cada atualização): a largura da aba muda sem
        // mexer no container (contador no rótulo, fonte web que chega depois). A notificação inicial de cada
        // `observe()` só registra o tamanho de partida; reposiciona apenas quando o tamanho muda de fato, para
        // a troca de alvo não cortar o deslize em curso.
        this.tamanhos = typeof WeakMap === 'function' ? new WeakMap() : null;
        this.observado = null;
        if (typeof global.ResizeObserver === 'function') {
            this.observador = new global.ResizeObserver(function (entradas) {
                var mudou = false;
                Array.prototype.forEach.call(entradas || [], function (e) {
                    var r = e.contentRect || {};
                    var chave = r.width + 'x' + r.height;
                    var antes = self.tamanho(e.target);
                    self.tamanho(e.target, chave);
                    if (antes !== undefined && antes !== chave) mudou = true;
                });
                if (mudou) self.aoRedimensionar();
            });
            this.observador.observe(container);
        } else {
            global.addEventListener('resize', this.aoRedimensionar);
        }
        // Fonte web carregada depois da 1ª medição desloca as abas: reposiciona uma vez, instantâneo.
        var fontes = global.document && global.document.fonts;
        if (fontes && fontes.ready && typeof fontes.ready.then === 'function') {
            fontes.ready.then(function () { if (self.span) self.aoRedimensionar(); }, function () {});
        }
    }
    Indicador.prototype.tamanho = function (alvo, valor) {
        if (arguments.length < 2) return this.tamanhos ? this.tamanhos.get(alvo) : alvo.c2fcIndTamanho;
        if (valor === undefined) { if (this.tamanhos) this.tamanhos.delete(alvo); else delete alvo.c2fcIndTamanho; return undefined; }
        if (this.tamanhos) this.tamanhos.set(alvo, valor); else alvo.c2fcIndTamanho = valor;
        return valor;
    };
    // Troca o item ativo observado (um por vez, além do container).
    Indicador.prototype.observarAtivo = function (a) {
        if (!this.observador || a === this.observado) return;
        if (this.observado && this.observado !== this.container) {
            if (typeof this.observador.unobserve === 'function') this.observador.unobserve(this.observado);
            this.tamanho(this.observado, undefined);
        }
        this.observado = a || null;
        if (a && a !== this.container) this.observador.observe(a);
    };
    Indicador.prototype.esconder = function () {
        this.span.style.opacity = '0';
        this.colocado = false;
        this.ultimoTop = null;
    };
    Indicador.prototype.mover = function (ativo, instantaneo) {
        if (ativo !== undefined) this.ativo = ativo || null;
        var a = this.ativo;
        if (!this.span) return this;
        // Ativo oculto continua observado: quando aparecer (largura > 0), o resize o reposiciona.
        this.observarAtivo(a && this.container.contains(a) ? a : null);
        if (!a || !this.container.contains(a) || !(a.offsetWidth > 0)) { this.esconder(); return this; }
        var x = a.offsetLeft, y = a.offsetTop, w = a.offsetWidth, h = a.offsetHeight;
        var calmo = reduzido();
        var trocaLinha = this.colocado && this.ultimoTop !== y;
        var instante = instantaneo || calmo || !this.colocado || trocaLinha;
        var s = this.span;
        if (instante) s.classList.add('c2fc-indicador-instantaneo');
        if (trocaLinha && !calmo) s.classList.add('c2fc-indicador-trocando');
        s.style.setProperty('--c2fc-ind-x', x + 'px');
        s.style.setProperty('--c2fc-ind-y', y + 'px');
        s.style.setProperty('--c2fc-ind-w', w + 'px');
        s.style.setProperty('--c2fc-ind-h', h + 'px');
        s.style.removeProperty('opacity');
        this.colocado = true;
        this.ultimoTop = y;
        // Dois quadros: o primeiro garante que o estado instantâneo foi pintado; no segundo as classes saem
        // (fade-in da troca de linha) e os próximos movimentos voltam a animar.
        var seq = ++this.seq;
        var self = this;
        if (this.cancelarLimpeza) this.cancelarLimpeza();
        this.cancelarLimpeza = quadro(function () {
            self.cancelarLimpeza = quadro(function () {
                self.cancelarLimpeza = null;
                if (seq !== self.seq || !self.span) return;
                self.span.classList.remove('c2fc-indicador-instantaneo', 'c2fc-indicador-trocando');
            });
        });
        return this;
    };
    Indicador.prototype.atualizar = function (ativo) { return this.mover(ativo, false); };
    Indicador.prototype.destruir = function () {
        if (this.observador) this.observador.disconnect();
        else global.removeEventListener('resize', this.aoRedimensionar);
        if (this.cancelarLimpeza) this.cancelarLimpeza();
        if (this.cancelarResize) this.cancelarResize();
        if (this.span && this.span.parentNode) this.span.parentNode.removeChild(this.span);
        this.container.classList.remove('c2fc-com-indicador');
        if (indicadores) indicadores.delete(this.container);
        this.span = null;
    };

    function deslizarIndicador(container, elementoAtivo, opcoes) {
        if (!container || !container.classList) return null;
        opcoes = opcoes || {};
        var h = indicadores ? indicadores.get(container) : container.c2fcIndicador;
        if (!h || !h.span) {
            h = new Indicador(container);
            if (indicadores) indicadores.set(container, h); else container.c2fcIndicador = h;
        }
        h.mover(elementoAtivo === undefined ? h.ativo : elementoAtivo, !!opcoes.instantaneo);
        return h;
    }

    /**
     * REQ-360 — contador: interpola o número exibido até `valorAlvo` (rAF, easeOutCubic).
     * Opções: duracao (600 ms), casas (padrão: as do alvo, até 4), locale (lang do documento ou pt-BR),
     * prefixo, sufixo, formatar(valor) => texto, de (valor inicial na 1ª chamada; padrão 0).
     * Chamada nova durante a animação cancela a anterior e segue do valor exibido (sem salto).
     * Reduced motion ou sem rAF: texto final na hora. Devolve Promise: true ao terminar, false se foi
     * substituída por outra chamada no mesmo elemento.
     */
    var estadosNumero = typeof WeakMap === 'function' ? new WeakMap() : null;

    function estadoNumero(elemento) { return estadosNumero ? estadosNumero.get(elemento) : elemento.c2fcNumero; }
    // Registra o valor exibido sem tocar no texto (hidratação da carga): a próxima animação parte dele.
    function registrarNumero(elemento, valor) {
        var estado = { valor: valor, cancelar: null, resolver: null };
        if (estadosNumero) estadosNumero.set(elemento, estado); else elemento.c2fcNumero = estado;
        return estado;
    }

    function formatarNumero(valor, op) {
        if (typeof op.formatar === 'function') return String(op.formatar(valor));
        var casas = op.casas;
        var txt;
        try {
            txt = Number(valor).toLocaleString(op.locale, { minimumFractionDigits: casas, maximumFractionDigits: casas });
        } catch (e) { txt = Number(valor).toFixed(casas); }
        return (op.prefixo || '') + txt + (op.sufixo || '');
    }

    function numero(elemento, valorAlvo, opcoes) {
        if (!elemento) return Promise.resolve(false);
        var alvo = Number(valorAlvo);
        if (!isFinite(alvo)) return Promise.resolve(false);
        var op = {};
        Object.keys(opcoes || {}).forEach(function (k) { op[k] = opcoes[k]; });
        if (op.casas === undefined || op.casas === null || isNaN(parseInt(op.casas, 10))) {
            var dec = String(alvo).split('.')[1];
            op.casas = dec ? Math.min(dec.length, 4) : 0;
        } else op.casas = Math.max(0, Math.min(20, parseInt(op.casas, 10)));
        op.locale = op.locale || (document.documentElement && document.documentElement.lang) || 'pt-BR';
        var duracao = op.duracao === undefined ? 600 : Math.max(0, Number(op.duracao) || 0);

        var estado = estadoNumero(elemento);
        var inicio = estado ? estado.valor : (op.de !== undefined && isFinite(Number(op.de)) ? Number(op.de) : 0);
        if (estado && estado.cancelar) { estado.cancelar(); estado.cancelar = null; }
        if (estado && estado.resolver) { estado.resolver(false); estado.resolver = null; }
        if (!estado) estado = registrarNumero(elemento, inicio);

        function escrever(v) { estado.valor = v; elemento.textContent = formatarNumero(v, op); }

        if (reduzido() || typeof global.requestAnimationFrame !== 'function' || duracao === 0 || inicio === alvo) {
            escrever(alvo);
            return Promise.resolve(true);
        }
        return new Promise(function (resolver) {
            estado.resolver = resolver;
            var t0 = null;
            function passo(ts) {
                var agora = typeof ts === 'number' ? ts : Date.now();
                if (t0 === null) t0 = agora;
                var p = Math.min(1, (agora - t0) / duracao);
                var e = 1 - Math.pow(1 - p, 3);
                if (p >= 1) {
                    escrever(alvo);
                    estado.cancelar = null;
                    estado.resolver = null;
                    resolver(true);
                    return;
                }
                escrever(inicio + (alvo - inicio) * e);
                estado.cancelar = quadro(passo);
            }
            estado.cancelar = quadro(passo);
        });
    }

    /**
     * REQ-360 — entrada escalonada: `.c2fc-entrada-escalonada` + --c2fc-stagger-i/-passo/-teto em cada item
     * (o CSS faz min(i*passo, teto)). Opções: passoMs (20), tetoMs (220), duracaoMs (280: mínimo/reserva
     * de limpeza; a duração computada do CSS prevalece se maior). A classe sai no animationend (ou por tempo) para não reanimar em reflow.
     * Devolve quantos itens receberam a classe (0 sob reduced motion: entrada instantânea).
     */
    function escalonar(container, seletor, opcoes) {
        if (!container) return 0;
        opcoes = opcoes || {};
        var itens = seletor ? Array.prototype.slice.call(container.querySelectorAll(seletor)) : Array.prototype.slice.call(container.children);
        if (!itens.length || reduzido()) return 0;
        var passo = opcoes.passoMs === undefined ? 20 : Math.max(0, Number(opcoes.passoMs) || 0);
        var teto = opcoes.tetoMs === undefined ? 220 : Math.max(0, Number(opcoes.tetoMs) || 0);
        var duracao = opcoes.duracaoMs === undefined ? 280 : Math.max(0, Number(opcoes.duracaoMs) || 0);
        var limpadores = [];
        // 1ª passada só escreve (classe + variáveis); a 2ª lê a duração computada de cada item: um recálculo
        // de estilo só, sem intercalar leitura e escrita.
        itens.forEach(function (item, i) {
            if (item.c2fcLimparEscalonada) item.c2fcLimparEscalonada();
            function limpar() {
                clearTimeout(item.c2fcRelogioEscalonada);
                item.c2fcRelogioEscalonada = null;
                item.removeEventListener('animationend', fim);
                item.classList.remove('c2fc-entrada-escalonada');
                ['--c2fc-stagger-i', '--c2fc-stagger-passo', '--c2fc-stagger-teto'].forEach(function (p) { item.style.removeProperty(p); });
                item.c2fcLimparEscalonada = null;
            }
            function fim(ev) { if (ev.target === item) limpar(); }
            item.style.setProperty('--c2fc-stagger-i', String(i));
            item.style.setProperty('--c2fc-stagger-passo', passo + 'ms');
            item.style.setProperty('--c2fc-stagger-teto', teto + 'ms');
            item.classList.add('c2fc-entrada-escalonada');
            item.addEventListener('animationend', fim);
            item.c2fcLimparEscalonada = limpar;
            limpadores.push(limpar);
        });
        // Reserva de limpeza: a duração real do CSS (animation-duration + delay do escalonamento), com
        // `duracaoMs` + atraso calculado como mínimo e como reserva quando o CSS não declara movimento.
        itens.forEach(function (item, i) {
            var minimo = Math.min(i * passo, teto) + duracao;
            var medido = duracaoMovimento(item);
            var espera = Math.min(5000, Math.max(minimo, medido > 0 ? medido : 0)) + 100;
            item.c2fcRelogioEscalonada = setTimeout(limpadores[i], espera);
        });
        return itens.length;
    }

    /**
     * REQ-360 — retira na hora a entrada escalonada (classe + variáveis) dos itens do container, cancelando
     * a reserva de limpeza. Uso: lista que vai ser refiltrada logo após abrir (paleta), para não reanimar.
     * Devolve quantos itens foram limpos.
     */
    function limparEscalonada(container) {
        if (!container || !container.querySelectorAll) return 0;
        var itens = Array.prototype.slice.call(container.querySelectorAll('.c2fc-entrada-escalonada'));
        itens.forEach(function (item) {
            if (typeof item.c2fcLimparEscalonada === 'function') { item.c2fcLimparEscalonada(); return; }
            item.classList.remove('c2fc-entrada-escalonada');
            ['--c2fc-stagger-i', '--c2fc-stagger-passo', '--c2fc-stagger-teto'].forEach(function (p) { item.style.removeProperty(p); });
        });
        return itens.length;
    }

    // REQ-360 (Frente 2.4): `[data-c2f-numero]` opt-in. Alvo no atributo; casas/prefixo/sufixo opcionais.
    // PRIMEIRA hidratação: só registra o estado (valor = alvo), sem reescrever o texto do servidor e sem
    // animar ("1.234", "R$ 10,50" e "1234" ficam como vieram; sem flash e sem custo de LCP). Exceção: com
    // `data-c2f-numero-de="<n>"` (partida explícita) a primeira hidratação anima de <n> até o alvo.
    // Hidratações seguintes: atributo com valor novo + iniciar() de novo anima do valor registrado até o novo.
    function hidratarNumeros(raiz) {
        Array.prototype.forEach.call(raiz.querySelectorAll('[data-c2f-numero]'), function (no) {
            var bruto = no.getAttribute('data-c2f-numero');
            var alvo = Number(String(bruto || '').trim());
            if (bruto === null || String(bruto).trim() === '' || !isFinite(alvo) || no.c2fcNumeroHidratado === bruto) return;
            var primeira = no.c2fcNumeroHidratado === undefined;
            no.c2fcNumeroHidratado = bruto;
            var op = {};
            if (primeira) {
                var de = no.getAttribute('data-c2f-numero-de');
                var deN = Number(String(de === null ? '' : de).trim());
                if (de === null || String(de).trim() === '' || !isFinite(deN)) {
                    if (!estadoNumero(no)) registrarNumero(no, alvo);
                    return;
                }
                op.de = deN;
            }
            var casas = no.getAttribute('data-c2f-numero-casas');
            if (casas !== null && casas !== '') op.casas = casas;
            if (no.hasAttribute('data-c2f-numero-prefixo')) op.prefixo = no.getAttribute('data-c2f-numero-prefixo');
            if (no.hasAttribute('data-c2f-numero-sufixo')) op.sufixo = no.getAttribute('data-c2f-numero-sufixo');
            numero(no, alvo, op);
        });
    }

    var movimento = {
        reduzido: reduzido, deslizarIndicador: deslizarIndicador, numero: numero, escalonar: escalonar,
        limparEscalonada: limparEscalonada
    };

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

    // REQ-396: origem e retorno do foco são do global.js, que sabe achar uma alternativa; sem ele, o básico.
    function focoOrigem() { return global.gestorFoco ? global.gestorFoco.origem() : document.activeElement; }
    function focoDevolver(origem) {
        if (global.gestorFoco) global.gestorFoco.devolver(origem);
        else if (origem && origem.focus) { try { origem.focus(); } catch (e) { /* elemento saiu da página */ } }
    }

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
            var idTexto = idNovo('c2fc-d-');
            var paragrafo = el('p', { id: idTexto });
            if (opcoes.html) paragrafo.innerHTML = String(mensagem);
            else if (opcoes.formatado) formatado(paragrafo, mensagem);
            else paragrafo.textContent = String(mensagem === undefined ? '' : mensagem);
            corpo.appendChild(paragrafo);
            if (entrada) corpo.appendChild(entrada);
            var titulo = opcoes.titulo || (tipo === 'alerta' ? texto('atencao') : texto('confirmar'));
            var idTitulo = idNovo('c2fc-t-');
            var caixa = el('div', { 'class': 'c2fc-dialogo', role: tipo === 'alerta' ? 'alertdialog' : 'dialog', 'aria-modal': 'true', 'aria-labelledby': idTitulo, 'aria-describedby': idTexto, tabindex: '-1' }, [
                el('h2', { 'class': 'c2fc-dialogo-titulo', id: idTitulo, text: titulo }), corpo]);
            var acoes = el('div', { 'class': 'c2fc-dialogo-acoes' });
            var cancelar = tipo !== 'alerta' ? el('button', { type: 'button', 'class': 'c2fc-botao', 'data-c2fc-cancelar': true, text: opcoes.cancelar || texto('cancelar') }) : null;
            var ok = el('button', { type: 'button', 'class': 'c2fc-botao ' + (opcoes.perigo ? 'c2fc-botao-perigo' : 'c2fc-botao-primario'), 'data-c2fc-ok': true, text: opcoes.ok || texto('ok') });
            if (cancelar) acoes.appendChild(cancelar);
            acoes.appendChild(ok);
            caixa.appendChild(acoes);
            var fundo = el('div', { 'class': 'c2fc-overlay', 'data-c2fc-dialogo': tipo }, [caixa]);
            var origem = focoOrigem();
            // REQ-352: dentro de um <dialog> modal o fundo dele já escurece a página: o do diálogo fica leve.
            var hospedeiro = modalAberto();
            if (hospedeiro) fundo.classList.add('c2fc-overlay-aninhado');

            var fechado = false;
            function fechar(resultado) {
                // REQ-360: a Promise resolve na hora; o fundo sai com `.c2fc-overlay-saindo` e é removido no fim
                // da animação (reserva por tempo; imediato sob reduced motion ou sem animação no CSS).
                if (fechado) return;
                fechado = true;
                document.removeEventListener('keydown', teclas, true);
                var ativo = document.activeElement;
                var devolver = !ativo || ativo === document.body || fundo.contains(ativo);
                if (fundo.parentNode) sairDepois(fundo, 'c2fc-overlay-saindo');
                if (devolver) focoDevolver(origem);
                resolver(resultado);
            }
            function aprovar() { fechar(tipo === 'perguntar' ? entrada.value : (tipo === 'confirmar' ? true : undefined)); }
            function negar() { fechar(tipo === 'perguntar' ? null : (tipo === 'confirmar' ? false : undefined)); }
            function teclas(ev) {
                var abertos = document.querySelectorAll('.c2fc-overlay[data-c2fc-dialogo]:not(.c2fc-overlay-saindo)');
                if (abertos[abertos.length - 1] !== fundo) return;
                if (ev.key === 'Escape') { ev.preventDefault(); ev.stopPropagation(); negar(); }
                else if (ev.key === 'Enter' && (ev.target === entrada || ev.target === ok || (ev.target === caixa && !opcoes.perigo))) { ev.preventDefault(); aprovar(); }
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
            fundo.addEventListener('mousedown', function (ev) {
                if (ev.target !== fundo || tipo === 'alerta') return;
                ev.preventDefault(); // senão o próprio clique leva para o <body> o foco que acabou de voltar
                negar();
            });
            document.addEventListener('keydown', teclas, true);
            (hospedeiro || document.body).appendChild(fundo);
            // REQ-396: em ação destrutiva o foco começa em Cancelar, e Enter na caixa não aprova.
            (entrada || (opcoes.perigo && cancelar) || ok).focus();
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
        // REQ-360: avisos já saindo (`.c2fc-aviso-saindo`) não contam para a dedupe nem para o limite.
        function vivos() { return Array.prototype.filter.call(area.children, function (c) { return !c.classList.contains('c2fc-aviso-saindo'); }); }
        vivos().forEach(function (antigo) {
            if (antigo.getAttribute('data-c2fc-mensagem') === conteudo && antigo.c2fcFechar) antigo.c2fcFechar();
        });
        var ativos = vivos();
        while (ativos.length >= MAXIMO_AVISOS) {
            var primeiro = ativos.shift();
            if (primeiro.c2fcFechar) primeiro.c2fcFechar(); else area.removeChild(primeiro);
        }
        var item = el('div', { 'class': 'c2fc-aviso' + (tipo !== 'info' ? ' c2fc-aviso-' + tipo : ''), role: tipo === 'erro' ? 'alert' : 'status', 'data-c2fc-mensagem': conteudo },
            [iconeSvg(ICONES_AVISO[tipo], 'c2fc-aviso-icone'), el('span', { 'class': 'c2fc-aviso-texto', text: conteudo })]);
        var relogio = null;
        var saindo = false;
        // REQ-360: idempotente; `.c2fc-aviso-saindo` e remoção no fim da animação (reserva ~300 ms).
        var fechar = function () {
            clearTimeout(relogio);
            if (saindo) return;
            saindo = true;
            if (item.parentNode) sairDepois(item, 'c2fc-aviso-saindo');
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
            // Rótulo do nativo (`<label for>` ou `<label>` ancestral) passa a nomear o gatilho por aria-labelledby;
            // o nativo fica fora da árvore de acessibilidade e o clique no rótulo não chega a ele (blindarRotulos).
            var rotulos = nativo.getAttribute('aria-label') ? [] : Array.prototype.slice.call(nativo.labels || []);
            var idsRotulo = rotulos.map(function (r) { if (!r.id) r.id = idNovo('c2fc-r-'); return r.id; }).join(' ');
            this.gatilho = el('div', { 'class': 'c2fc-select-gatilho', role: 'combobox', tabindex: nativo.disabled ? '-1' : '0', 'aria-haspopup': 'listbox',
                'aria-expanded': 'false', 'aria-controls': idLista, 'aria-labelledby': idsRotulo || null,
                'aria-label': idsRotulo ? null : (nativo.getAttribute('aria-label') || nativo.getAttribute('name') || '') });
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
            // REQ-352: opções trocadas por script redesenham o gatilho e, com o painel aberto, a lista; atributos
            // de estado (`disabled`, `required`, `aria-invalid`, `aria-readonly`) trocados por fora acompanham.
            if (global.MutationObserver) {
                this._observador = new global.MutationObserver(function (registros) {
                    var estado = false, opcoes = false;
                    registros.forEach(function (r) { if (r.type === 'attributes') estado = true; else opcoes = true; });
                    if (estado) self._sincronizarEstado();
                    if (opcoes) self._opcoesMudaram();
                });
                this._observador.observe(nativo, { childList: true, subtree: true, characterData: true, attributes: true,
                    attributeFilter: ['disabled', 'required', 'aria-invalid', 'aria-readonly', 'label'] });
            }
            // Validação nativa: o `required` continua no <select> (sr-only, focável por script). Quando o envio é
            // barrado, o gatilho mostra o erro; ao escolher um valor válido, o erro sai.
            nativo.addEventListener('invalid', function () { self._invalidoNativo = true; self._sincronizarEstado(); });
            nativo.addEventListener('change', function () {
                if (self._invalidoNativo && (!nativo.checkValidity || nativo.checkValidity())) { self._invalidoNativo = false; self._sincronizarEstado(); }
            });
            this._sincronizarEstado();
            this._desenharGatilho();
        },

        _sincronizarEstado: function () {
            var n = this.nativo, g = this.gatilho;
            var desabilitado = !!n.disabled;
            this.raiz.classList.toggle('c2fc-select-desabilitado', desabilitado);
            g.setAttribute('tabindex', desabilitado ? '-1' : '0');
            if (desabilitado) g.setAttribute('aria-disabled', 'true'); else g.removeAttribute('aria-disabled');
            if (n.required) g.setAttribute('aria-required', 'true'); else g.removeAttribute('aria-required');
            if (n.getAttribute('aria-readonly') === 'true') g.setAttribute('aria-readonly', 'true'); else g.removeAttribute('aria-readonly');
            var invalido = n.getAttribute('aria-invalid') === 'true' || !!this._invalidoNativo;
            if (invalido) g.setAttribute('aria-invalid', 'true'); else g.removeAttribute('aria-invalid');
            var descrito = n.getAttribute('aria-describedby');
            if (descrito) g.setAttribute('aria-describedby', descrito);
            if (desabilitado) this.fechar(false);
        },

        _opcoesMudaram: function () {
            this._desenharGatilho();
            if (this.painel.classList.contains('c2fc-oculto')) return;
            // Com busca remota a lista é o resultado do servidor: não filtra de novo pelo termo digitado.
            this._desenharLista(this.busca && !this.ajax ? this.busca.value : '');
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
            var ultimo = this.visiveis.length - 1;
            var passos = { ArrowDown: 1, ArrowUp: -1, PageDown: 8, PageUp: -8 };
            if (passos[ev.key] !== undefined) {
                ev.preventDefault();
                if (!aberto) { if (ev.key === 'ArrowDown' || ev.key === 'ArrowUp') this.abrir(); return; }
                this.ativa = Math.max(0, Math.min(ultimo, this.ativa + passos[ev.key]));
                this._marcarAtiva();
            }
            // REQ-352: Home/End só movem na lista quando o foco não está num campo de texto (a busca usa o cursor).
            else if ((ev.key === 'Home' || ev.key === 'End') && aberto && ev.target !== this.busca) { ev.preventDefault(); this.ativa = ev.key === 'Home' ? 0 : Math.max(0, ultimo); this._marcarAtiva(); }
            else if (ev.key === 'Enter' || (ev.key === ' ' && ev.target === this.gatilho)) { ev.preventDefault(); if (!aberto) this.abrir(); else if (this.visiveis[this.ativa]) this._escolher(this.visiveis[this.ativa].opcao); }
            else if (ev.key === 'Escape' && aberto) { ev.preventDefault(); ev.stopPropagation(); this.fechar(true); }
            else if (ev.key === 'Tab' && aberto) this.fechar(false);
            // Sem campo de busca: digitar letras leva à primeira opção que começa com o que foi digitado (sem acento).
            else if (ev.target === this.gatilho && ev.key && ev.key.length === 1 && ev.key !== ' ' && !ev.ctrlKey && !ev.metaKey && !ev.altKey) this._digitar(ev.key);
        },

        _digitar: function (tecla) {
            var self = this;
            clearTimeout(this._digitado);
            this._prefixo = (this._prefixo || '') + semAcento(tecla);
            this._digitado = setTimeout(function () { self._prefixo = ''; }, 700);
            var aberto = !this.painel.classList.contains('c2fc-oculto');
            var opcoes = aberto ? this.visiveis.map(function (v) { return v.opcao; })
                : Array.prototype.filter.call(this.nativo.options, function (o) { return o.value !== ''; });
            var prefixo = this._prefixo;
            var achada = opcoes.filter(function (o) { return !o.disabled && semAcento(o.textContent).trim().indexOf(prefixo) === 0; })[0];
            if (!achada) return;
            if (aberto) {
                this.visiveis.forEach(function (v, i) { if (v.opcao === achada) self.ativa = i; });
                this._marcarAtiva();
            } else if (!this.multiplo && !achada.selected) {
                Array.prototype.forEach.call(this.nativo.options, function (x) { x.selected = x === achada; });
                this._mudou();
            }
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
        // REQ-352: o painel flutuante (top layer) nunca passa da borda da janela — e, no iframe do módulo
        // distribuído, a janela é o próprio iframe: largura limitada a ela, deslocado para dentro e, sem espaço
        // de 300 px em nenhum dos lados, abre no lado maior com a lista encurtada.
        _posicionar: function () {
            var caixa = this.gatilho.getBoundingClientRect();
            var raizDoc = document.documentElement;
            var largura = (raizDoc && raizDoc.clientWidth) || global.innerWidth;
            var altura = global.innerHeight || (raizDoc && raizDoc.clientHeight) || 0;
            // REQ-362: com `html[data-c2f-fit]` (iframe distribuído com altura ajustada ao conteúdo) a janela
            // útil é só a parte visível do iframe (`--c2f-vp-top`/`--c2f-vp-h`), não `innerHeight`.
            var vis = parteVisivel(altura);
            var abaixo = vis.fim - caixa.bottom, emCima = caixa.top - vis.inicio;
            var acima = abaixo < 300 && emCima > abaixo;
            var estilo = this.painel.style;
            this.painel.classList.toggle('c2fc-acima', acima);
            if (!this.painel.classList.contains('c2fc-flutuante')) return;
            var margem = 8;
            var w = Math.min(Math.round(caixa.width), Math.max(0, largura - margem * 2));
            var esquerda = Math.min(Math.max(Math.round(caixa.left), margem), Math.max(margem, largura - margem - w));
            estilo.left = esquerda + 'px';
            estilo.width = w + 'px';
            estilo.top = acima ? 'auto' : Math.round(caixa.bottom + 4) + 'px';
            estilo.bottom = acima ? Math.round(altura - caixa.top + 4) + 'px' : 'auto';
            var espaco = Math.round((acima ? emCima : abaixo) - margem - 4 - (this.busca ? 40 : 0));
            this.lista.style.maxHeight = espaco > 0 && espaco < 260 ? Math.max(120, espaco) + 'px' : '';
        },

        fechar: function (focar) {
            if (this.painel.classList.contains('c2fc-oculto')) return this;
            if (this.painel.hasAttribute('popover')) {
                this.painel.hidePopover();
                this.painel.removeAttribute('popover');
            }
            this.painel.classList.remove('c2fc-flutuante', 'c2fc-acima');
            this.painel.style.left = this.painel.style.top = this.painel.style.bottom = this.painel.style.width = '';
            this.lista.style.maxHeight = '';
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
                // Dica UI 3.0 e aria-label: `dica` (ou o rótulo visível) vem de quem monta o controle.
                var dicaChave = this.opcoes.dica || this.opcoes.rotulo || input.getAttribute('aria-label') || '';
                if (dicaChave) {
                    rotulo.setAttribute('data-c2f-dica', dicaChave);
                    if (!input.getAttribute('aria-label')) input.setAttribute('aria-label', dicaChave);
                }
                rotulo.appendChild(el('span', { 'class': 'c2fc-chave-trilho', 'aria-hidden': 'true' }));
                if (this.opcoes.rotulo) rotulo.appendChild(el('span', { text: this.opcoes.rotulo }));
                // REQ-371: com rótulo visível, o nome é o texto visível e a dica vira descrição (aria-describedby).
                if (rotulo.parentNode) descreverChave(rotulo);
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
            // REQ-352: sem `[data-c2f-aba]`, uma barra cujas abas usam `data-tab` (marcação da ponte Fomantic,
            // ligada por `.tab()` ou pelo JS do módulo) entra no modo ponte: ganha o seletor compacto, teclado e
            // `aria-selected`, mas a troca de aba continua sendo do módulo.
            if (!this.botoes.length && this._montarModoTab()) return;
            this.attr = 'data-c2f-aba';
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
            // REQ-362: com 1 ou 2 abas não há seletor (nem o observador dele): o indicador ainda precisa seguir
            // o `aria-selected` quando o módulo troca a aba por conta própria.
            if (!this.observador && this.lista && typeof global.MutationObserver === 'function') {
                var agendadoInd = false;
                this.observador = new global.MutationObserver(function () {
                    if (agendadoInd) return;
                    agendadoInd = true;
                    Promise.resolve().then(function () { agendadoInd = false; if (self.lista) self._moverIndicador(); });
                });
                this.botoes.forEach(function (b) { self.observador.observe(b, { attributes: true, attributeFilter: ['aria-selected', 'class', 'hidden'] }); });
            }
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
        /**
         * REQ-352 — modo ponte (`data-tab`). Contrato: `data-c2f-abas` na própria barra (ou num invólucro que
         * contenha UMA barra `.c2fc-abas-lista`); as abas são os filhos diretos da barra com `data-tab`; os
         * painéis (`.tab[data-tab]`) ficam onde estão e quem os mostra é o módulo (`.tab()` da ponte ou JS
         * próprio). O controle não troca aba sozinho nem grava memória (a persistência é a do módulo): ele
         * acompanha a aba ativa (`.active` ou `aria-selected`), espelha `aria-selected`/`tabindex`, emite
         * `mudou`, liga setas/Enter e monta o seletor compacto <640 px, cuja escolha CLICA na aba original.
         */
        _montarModoTab: function () {
            var self = this;
            var temTab = function (no) { return Array.prototype.some.call(no.children, function (c) { return c.hasAttribute('data-tab') && !c.classList.contains('tab'); }); };
            var barra = temTab(this.elemento) ? this.elemento : Array.prototype.filter.call(this.elemento.querySelectorAll('.c2fc-abas-lista, .tabular.menu'), temTab)[0];
            if (!barra) return false;
            this.modoTab = true;
            this.attr = 'data-tab';
            this.botoes = Array.prototype.filter.call(barra.children, function (c) { return c.hasAttribute('data-tab') && !c.classList.contains('tab') && c.getAttribute('role') !== 'tabpanel'; });
            this.paineis = [];
            this.lista = barra;
            barra.setAttribute('role', 'tablist');
            barra.classList.add('c2fc-abas-lista');
            this.botoes.forEach(function (b, i) {
                b.setAttribute('role', 'tab');
                b.classList.add('c2fc-aba');
                b.addEventListener('keydown', function (ev) {
                    if (ev.key === 'Enter' || ev.key === ' ') { ev.preventDefault(); b.click(); return; }
                    if (ev.key !== 'ArrowRight' && ev.key !== 'ArrowLeft' && ev.key !== 'Home' && ev.key !== 'End') return;
                    ev.preventDefault();
                    var ativos = self.botoes.filter(function (x) { return !x.hidden && !x.disabled; });
                    var j = ativos.indexOf(b);
                    var alvo = ev.key === 'Home' ? ativos[0] : (ev.key === 'End' ? ativos[ativos.length - 1]
                        : ativos[(j + (ev.key === 'ArrowRight' ? 1 : -1) + ativos.length) % ativos.length]);
                    if (!alvo) return;
                    alvo.click();
                    alvo.focus();
                });
            });
            if (this.opcoes.aoMudar) this.on('mudou', this.opcoes.aoMudar);
            if (this.botoes.length >= 3 && !this.elemento.hasAttribute('data-c2f-abas-sem-seletor-mobile')) this._montarSeletor();
            this._ultimoTab = this.valor();
            this._sincronizarTab(true);
            if (typeof global.MutationObserver === 'function') {
                var agendado = false;
                this.observadorTab = new global.MutationObserver(function () {
                    if (agendado) return;
                    agendado = true;
                    Promise.resolve().then(function () { agendado = false; self._sincronizarTab(); });
                });
                this.botoes.forEach(function (b) { self.observadorTab.observe(b, { attributes: true, attributeFilter: ['class', 'aria-selected'] }); });
            }
            return true;
        },
        _ativaTab: function () {
            return this.botoes.filter(function (b) { return b.classList.contains('active'); })[0]
                || this.botoes.filter(function (b) { return b.getAttribute('aria-selected') === 'true'; })[0] || null;
        },
        _sincronizarTab: function (silencioso) {
            var ativa = this._ativaTab();
            var algumaAtiva = !!ativa;
            this.botoes.forEach(function (b) {
                var sim = b === ativa;
                // Sem nenhuma aba marcada não inventa estado: só ajusta o foco de teclado da primeira.
                if (algumaAtiva && b.getAttribute('aria-selected') !== (sim ? 'true' : 'false')) b.setAttribute('aria-selected', sim ? 'true' : 'false');
                var tab = sim || (!algumaAtiva && b === this.botoes[0]) ? '0' : '-1';
                if (b.getAttribute('tabindex') !== tab) b.setAttribute('tabindex', tab);
            }, this);
            this._sincronizarSeletor();
            var nome = ativa ? ativa.getAttribute('data-tab') : null;
            if (nome !== this._ultimoTab) {
                this._ultimoTab = nome;
                if (!silencioso && nome) this.emitir('mudou', nome);
            }
        },
        encontrar: function (nome) {
            var attr = this.attr || 'data-c2f-aba';
            return this.botoes.find(function (b) { return b.getAttribute(attr) === nome; });
        },
        valor: function () {
            if (this.modoTab) { var t = this._ativaTab(); return t ? t.getAttribute('data-tab') : null; }
            var a = this.botoes.filter(function (b) { return b.getAttribute('aria-selected') === 'true'; })[0]; return a ? a.getAttribute('data-c2f-aba') : null;
        },
        definir: function (nome, silencioso) {
            // Modo ponte: a troca é do módulo; o controle só clica na aba pedida.
            if (this.modoTab) { var item = this.encontrar(nome); if (item && !item.classList.contains('active')) item.click(); return this; }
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
                var o = el('button', { type: 'button', 'class': 'c2fc-abas-opcao', 'data-c2f-abas-opcao': b.getAttribute(self.attr || 'data-c2f-aba') });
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
        // REQ-360: indicador deslizante na faixa desktop (some sozinho quando a faixa está oculta: seletor
        // compacto <640 px, modal fechado). Opt-out: `data-c2f-abas-sem-indicador`.
        _moverIndicador: function () {
            if (!this.lista || this.elemento.hasAttribute('data-c2f-abas-sem-indicador')) return;
            var ativa = this.modoTab ? this._ativaTab() : this.botoes.filter(function (b) { return b.getAttribute('aria-selected') === 'true'; })[0];
            this.indicador = deslizarIndicador(this.lista, ativa || null);
        },
        _sincronizarSeletor: function () {
            this._moverIndicador();
            if (!this.seletor) return;
            var self = this;
            var ativa = this.modoTab ? this._ativaTab() : (this.botoes.filter(function (b) { return b.getAttribute('aria-selected') === 'true'; })[0]
                || this.botoes.filter(function (b) { return b.classList.contains('active'); })[0]);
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
            if (this.observadorTab) this.observadorTab.disconnect();
            if (this.indicador) { this.indicador.destruir(); this.indicador = null; }
            if (this.foraSeletor) document.removeEventListener('click', this.foraSeletor);
            if (this.seletor && this.seletor.parentNode) this.seletor.parentNode.removeChild(this.seletor);
            if (this.lista) this.lista.classList.remove('c2fc-abas-com-seletor');
            this.seletor = null;
            Controle.prototype.destruir.call(this);
        }
    });

    /**
     * REQ-255 (item 1.4) — campo inválido em aba fechada. `invalid` não borbulha, então o ouvinte fica no
     * `document` em CAPTURA. Ao primeiro campo inválido de um envio, abre as abas que o escondem (da mais
     * externa para a interna, pelo mesmo `definir` do clique) e foca o campo. Como o `invalid` é disparado
     * ANTES de o navegador relatar o erro (submit, requestSubmit, reportValidity), o painel já está visível
     * quando ele procura o campo para mostrar a bolha; por isso não chamamos `reportValidity()` (o que
     * dispararia outro `invalid`). Os demais `invalid` do mesmo envio são ignorados até a próxima tarefa
     * (setTimeout: no envio nativo há checkpoint de microtarefa entre um `invalid` e outro).
     */
    function abasDonasDoPainel(painel) {
        if (painel.hasAttribute('data-c2f-painel')) {
            for (var pai = painel.parentElement; pai; pai = pai.parentElement) {
                if (!pai.hasAttribute('data-c2f-abas')) continue;
                var inst = de(pai);
                if (inst && !inst.modoTab && inst.paineis && inst.paineis.indexOf(painel) >= 0) return { abas: inst, nome: painel.getAttribute('data-c2f-painel') };
            }
            return null;
        }
        // Modo ponte (REQ-352): painel `.tab[data-tab]` irmão da barra; dono é o grupo mais próximo com a aba.
        var nome = painel.getAttribute('data-tab');
        for (var anc = painel.parentElement; anc; anc = anc.parentElement) {
            var grupos = anc.querySelectorAll('[data-c2f-abas]');
            for (var i = 0; i < grupos.length; i++) {
                var g = de(grupos[i]);
                if (g && g.modoTab && g.encontrar(nome)) return { abas: g, nome: nome };
            }
        }
        return null;
    }
    var invalidoTratado = false;
    document.addEventListener('invalid', function (ev) {
        var campo = ev.target;
        if (invalidoTratado || !campo || campo.nodeType !== 1) return;
        invalidoTratado = true;
        global.setTimeout(function () { invalidoTratado = false; }, 0);
        var cadeia = [];
        for (var no = campo.parentElement; no; no = no.parentElement) {
            if (no.hasAttribute('data-c2f-painel') || (no.hasAttribute('data-tab') && no.classList.contains('tab'))) cadeia.unshift(no);
        }
        var trocou = false;
        cadeia.forEach(function (painel) {
            var dono = abasDonasDoPainel(painel);
            if (!dono || dono.abas.valor() === dono.nome) return;
            dono.abas.definir(dono.nome);
            trocou = true;
        });
        if (trocou && typeof campo.focus === 'function') {
            try { campo.focus({ preventScroll: false }); } catch (e) { campo.focus(); }
        }
    }, true);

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

    // =========================================================================== sub-navegação (REQ-352)

    /**
     * Barra de seções de um módulo: `<nav data-c2f-subnav aria-label="…">` com links `.c2fc-subnav-item` (ou
     * `<a>` filhos diretos). O item atual tem `aria-current="page"` (vindo do servidor); sem ele, o controle
     * marca o link cujo caminho é o prefixo mais longo da URL atual. Ícone opcional: `<svg>` ou
     * `[data-c2f-subnav-icone]` dentro do link. Abaixo de 640 px, com 3+ itens, vira o mesmo seletor compacto
     * das abas (REQ-308), com links. Opt-out: `data-c2f-subnav-sem-seletor-mobile`.
     */
    var SubNav = estender(Controle, {
        montar: function () {
            var self = this;
            var nav = this.elemento;
            nav.classList.add('c2fc-subnav');
            if (!nav.getAttribute('aria-label') && !nav.getAttribute('aria-labelledby')) nav.setAttribute('aria-label', texto('subnav'));
            this.itens = Array.prototype.filter.call(nav.querySelectorAll('a[href], [data-c2f-subnav-item]'), function (a) {
                return a.closest('[data-c2f-subnav]') === nav;
            });
            this.itens.forEach(function (a) { a.classList.add('c2fc-subnav-item'); });
            if (!this.itens.some(function (a) { return a.hasAttribute('aria-current'); })) this._marcarAtual();
            if (this.itens.length >= 3 && !nav.hasAttribute('data-c2f-subnav-sem-seletor-mobile')) this._montarSeletor();
            // REQ-360: indicador deslizante no item atual; acompanha `aria-current` trocado por JS do módulo.
            // Opt-out: `data-c2f-subnav-sem-indicador`.
            if (!nav.hasAttribute('data-c2f-subnav-sem-indicador')) {
                this.indicador = deslizarIndicador(nav, this.atual());
                if (typeof global.MutationObserver === 'function') {
                    var agendado = false;
                    this.observadorAtual = new global.MutationObserver(function () {
                        if (agendado) return;
                        agendado = true;
                        Promise.resolve().then(function () { agendado = false; if (self.indicador) self.indicador.atualizar(self.atual()); });
                    });
                    this.itens.forEach(function (a) { self.observadorAtual.observe(a, { attributes: true, attributeFilter: ['aria-current'] }); });
                }
            }
        },
        _marcarAtual: function () {
            var caminho = global.location.pathname;
            var melhor = null, tamanho = -1;
            this.itens.forEach(function (a) {
                var alvo;
                try { alvo = new URL(a.getAttribute('href') || '', global.location.href); } catch (e) { return; }
                if (alvo.origin !== global.location.origin) return;
                var p = alvo.pathname.replace(/\/?$/, '/');
                if ((caminho.replace(/\/?$/, '/')).indexOf(p) === 0 && p.length > tamanho) { melhor = a; tamanho = p.length; }
            });
            if (melhor) melhor.setAttribute('aria-current', 'page');
        },
        atual: function () { return this.itens.filter(function (a) { return a.hasAttribute('aria-current') && a.getAttribute('aria-current') !== 'false'; })[0] || null; },
        valor: function () { var a = this.atual(); return a ? (a.getAttribute('href') || '') : null; },
        _montarSeletor: function () {
            var self = this;
            var idPainel = idNovo('c2fc-subnav-p-');
            var atual = this.atual();
            var gatilhoIcone = el('span', { 'class': 'c2fc-abas-gatilho-icone', 'aria-hidden': 'true' });
            var icone = atual ? abaIcone(atual) : null;
            if (icone) gatilhoIcone.appendChild(icone);
            var rotulo = this.elemento.getAttribute('data-c2f-subnav-rotulo-mobile') || this.elemento.getAttribute('aria-label') || texto('secaoAtual');
            var gatilho = this.gatilho = el('button', { type: 'button', 'class': 'c2fc-abas-gatilho', 'aria-haspopup': 'true', 'aria-expanded': 'false', 'aria-controls': idPainel }, [
                gatilhoIcone,
                el('span', { 'class': 'c2fc-abas-gatilho-texto' }, [el('small', { text: rotulo }), el('strong', { 'class': 'c2fc-abas-gatilho-atual', text: atual ? abaRotulo(atual) : '' })]),
                iconeSvg(['m6 9 6 6 6-6'], 'c2fc-abas-chevron')
            ]);
            var painel = this.painel = el('div', { 'class': 'c2fc-abas-painel' + (this.itens.length >= 4 ? ' c2fc-abas-painel-grade' : ''), id: idPainel, hidden: true });
            this.opcoesSeletor = this.itens.map(function (a) {
                var o = el('a', { 'class': 'c2fc-abas-opcao', href: a.getAttribute('href') || '#', 'aria-current': a === atual ? 'page' : null });
                var ic = abaIcone(a);
                if (ic) o.appendChild(ic);
                o.appendChild(el('span', { text: abaRotulo(a) }));
                // Item sem href (ação de JS): a escolha clica no original.
                if (!a.getAttribute('href')) o.addEventListener('click', function (ev) { ev.preventDefault(); self._abrir(false); a.click(); });
                painel.appendChild(o);
                return o;
            });
            this.seletor = el('div', { 'class': 'c2fc-abas-seletor c2fc-subnav-seletor' }, [gatilho, painel]);
            if (!this.elemento.parentNode) { this.seletor = null; return; }
            this.elemento.parentNode.insertBefore(this.seletor, this.elemento);
            this.elemento.classList.add('c2fc-subnav-com-seletor');
            gatilho.addEventListener('click', function () { self._abrir(gatilho.getAttribute('aria-expanded') !== 'true'); });
            this.seletor.addEventListener('keydown', function (ev) {
                if (gatilho.getAttribute('aria-expanded') !== 'true') return;
                if (ev.key === 'Escape') { ev.preventDefault(); ev.stopPropagation(); self._abrir(false); gatilho.focus(); return; }
                var passo = { ArrowDown: 1, ArrowRight: 1, ArrowUp: -1, ArrowLeft: -1 }[ev.key];
                if (!passo) return;
                ev.preventDefault();
                var i = self.opcoesSeletor.indexOf(document.activeElement);
                self.opcoesSeletor[(i + passo + self.opcoesSeletor.length) % self.opcoesSeletor.length].focus();
            });
            this.fora = function (ev) { if (self.seletor && !self.seletor.contains(ev.target)) self._abrir(false); };
            document.addEventListener('click', this.fora);
        },
        _abrir: function (sim) {
            if (!this.seletor) return;
            this.painel.hidden = !sim;
            this.gatilho.setAttribute('aria-expanded', sim ? 'true' : 'false');
            if (!sim) return;
            var atual = this.opcoesSeletor.filter(function (o) { return o.getAttribute('aria-current') === 'page'; })[0] || this.opcoesSeletor[0];
            if (atual) atual.focus();
        },
        destruir: function () {
            if (this.fora) document.removeEventListener('click', this.fora);
            if (this.observadorAtual) this.observadorAtual.disconnect();
            if (this.indicador) { this.indicador.destruir(); this.indicador = null; }
            if (this.seletor && this.seletor.parentNode) this.seletor.parentNode.removeChild(this.seletor);
            this.elemento.classList.remove('c2fc-subnav-com-seletor');
            Controle.prototype.destruir.call(this);
        }
    });

    // =========================================================================== pills de filtro (REQ-352)

    /**
     * `<div class="c2fc-filtros" data-c2f-filtros[="multiplo"] aria-label="…">` com `<button class="c2fc-filtro"
     * data-c2f-filtro="valor" aria-pressed="true|false">`. Único (padrão): um ativo por vez; `multiplo`: liga e
     * desliga cada um. Emite `mudou` (e `c2f:mudou` no grupo) com o valor (ou lista). Filtro de servidor usa
     * links `<a class="c2fc-filtro" aria-current="page">` e dispensa o atributo.
     */
    var Filtros = estender(Controle, {
        montar: function () {
            var self = this;
            var grupo = this.elemento;
            this.multiplo = grupo.getAttribute('data-c2f-filtros') === 'multiplo' || !!this.opcoes.multiplo;
            grupo.classList.add('c2fc-filtros');
            if (!grupo.getAttribute('role')) grupo.setAttribute('role', 'group');
            if (!grupo.getAttribute('aria-label') && !grupo.getAttribute('aria-labelledby')) grupo.setAttribute('aria-label', texto('filtros'));
            this.botoes = Array.prototype.slice.call(grupo.querySelectorAll('button[data-c2f-filtro], [role="button"][data-c2f-filtro]'));
            this.botoes.forEach(function (b) {
                b.classList.add('c2fc-filtro');
                if (!b.hasAttribute('aria-pressed')) b.setAttribute('aria-pressed', 'false');
                b.addEventListener('click', function (ev) { ev.preventDefault(); if (!b.disabled && b.getAttribute('aria-disabled') !== 'true') self.alternar(b.getAttribute('data-c2f-filtro')); });
            });
            if (this.opcoes.aoMudar) this.on('mudou', this.opcoes.aoMudar);
        },
        valor: function () {
            var v = this.botoes.filter(function (b) { return b.getAttribute('aria-pressed') === 'true'; }).map(function (b) { return b.getAttribute('data-c2f-filtro'); });
            return this.multiplo ? v : (v[0] === undefined ? null : v[0]);
        },
        definir: function (valor, silencioso) {
            var lista = Array.isArray(valor) ? valor.map(String) : (valor === null || valor === undefined ? [] : [String(valor)]);
            var antes = JSON.stringify(this.valor());
            var multiplo = this.multiplo;
            var primeiro = true;
            this.botoes.forEach(function (b) {
                var sim = lista.indexOf(b.getAttribute('data-c2f-filtro')) >= 0 && (multiplo || primeiro);
                if (sim) primeiro = false;
                b.setAttribute('aria-pressed', sim ? 'true' : 'false');
            });
            if (!silencioso && antes !== JSON.stringify(this.valor())) this.emitir('mudou', this.valor());
            return this;
        },
        alternar: function (valor) {
            valor = String(valor);
            if (!this.multiplo) return this.definir(valor);
            var atual = this.valor();
            var i = atual.indexOf(valor);
            if (i >= 0) atual.splice(i, 1); else atual.push(valor);
            return this.definir(atual);
        }
    });

    // =========================================================================== drawer (REQ-352)

    /**
     * `<dialog data-c2f-drawer="right|left" aria-labelledby="…">` com `.c2fc-drawer-cabecalho`,
     * `.c2fc-drawer-corpo` e `.c2fc-drawer-rodape`. Abre com `c2fControles.drawer.abrir(id|elemento)` ou um
     * botão `[data-c2f-drawer-abrir="id"]`; fecha no `[data-c2f-drawer-fechar]`, no Esc (nativo do <dialog>) e
     * no clique no fundo (regra de todo <dialog>, REQ-308). Largura no desktop por `data-c2f-drawer-largura`
     * (`32rem`, `480px`, `40vw`) ou pelo token `--c2fc-drawer-largura`; no celular, 100%. O foco volta ao
     * elemento que abriu.
     */
    var LARGURA_DRAWER = /^\d{1,4}(\.\d{1,2})?(rem|px|vw|%)$/;
    function drawerDe(alvo) {
        var d = typeof alvo === 'string' ? document.getElementById(alvo) : alvo;
        return d && d.tagName === 'DIALOG' && d.hasAttribute('data-c2f-drawer') ? d : null;
    }
    function drawerPreparar(d) {
        if (d.c2fcDrawer) return d;
        d.c2fcDrawer = true;
        var lado = d.getAttribute('data-c2f-drawer');
        if (lado !== 'left' && lado !== 'right') d.setAttribute('data-c2f-drawer', 'right');
        var largura = d.getAttribute('data-c2f-drawer-largura');
        if (largura && LARGURA_DRAWER.test(largura)) d.style.setProperty('--c2fc-drawer-largura', largura);
        d.addEventListener('close', function () {
            var volta = d.c2fcDrawerOrigem;
            d.c2fcDrawerOrigem = null;
            if (volta && volta.isConnected && volta.focus) { try { volta.focus(); } catch (e) { /* elemento saiu da página */ } }
        });
        return d;
    }
    var drawer = {
        abrir: function (alvo, origem) {
            var d = drawerDe(alvo);
            if (!d) return null;
            drawerPreparar(d);
            if (d.open) return d;
            d.c2fcDrawerOrigem = origem || document.activeElement;
            if (typeof d.showModal === 'function') d.showModal(); else d.setAttribute('open', '');
            var foco = d.querySelector('[autofocus]') || d.querySelector('.c2fc-drawer-corpo input, .c2fc-drawer-corpo select, .c2fc-drawer-corpo textarea, .c2fc-drawer-corpo button, .c2fc-drawer-corpo a[href]') || d.querySelector('[data-c2f-drawer-fechar]');
            if (foco && foco.focus) foco.focus();
            return d;
        },
        fechar: function (alvo) {
            var d = drawerDe(alvo);
            if (d && d.open) { if (typeof d.close === 'function') d.close(); else d.removeAttribute('open'); }
            return d;
        }
    };
    document.addEventListener('click', function (ev) {
        var abrir = ev.target && ev.target.closest && ev.target.closest('[data-c2f-drawer-abrir]');
        if (abrir) { ev.preventDefault(); drawer.abrir(abrir.getAttribute('data-c2f-drawer-abrir'), abrir); return; }
        var fechar = ev.target && ev.target.closest && ev.target.closest('[data-c2f-drawer-fechar]');
        if (fechar) { ev.preventDefault(); drawer.fechar(fechar.closest('dialog[data-c2f-drawer]')); }
    });

    // =========================================================================== alerta dispensável (REQ-352)

    // `.c2fc-alerta` com um botão `[data-c2f-alerta-fechar]`: o clique esconde o alerta (`hidden`, nada é
    // removido) e dispara `c2f:alerta-fechado` nele; `preventDefault()` no evento mantém o alerta aberto.
    document.addEventListener('click', function (ev) {
        var botao = ev.target && ev.target.closest && ev.target.closest('[data-c2f-alerta-fechar]');
        var alerta = botao && botao.closest('.c2fc-alerta');
        if (!alerta) return;
        ev.preventDefault();
        var evento;
        try { evento = new CustomEvent('c2f:alerta-fechado', { bubbles: true, cancelable: true }); } catch (e) { evento = document.createEvent('CustomEvent'); evento.initCustomEvent('c2f:alerta-fechado', true, true, null); }
        if (!alerta.dispatchEvent(evento)) return;
        alerta.hidden = true;
        var proximo = alerta.nextElementSibling && alerta.nextElementSibling.querySelector && alerta.nextElementSibling.querySelector('a[href], button, input, select, textarea, [tabindex]');
        if (proximo && proximo.focus) { try { proximo.focus(); } catch (e2) { /* sem foco */ } }
    });
    function prepararAlertas(raiz) {
        Array.prototype.forEach.call((raiz || document).querySelectorAll('.c2fc-alerta [data-c2f-alerta-fechar]'), function (b) {
            if (!b.getAttribute('aria-label')) b.setAttribute('aria-label', texto('fechar'));
            if (b.tagName === 'BUTTON' && !b.getAttribute('type')) b.setAttribute('type', 'button');
            b.classList.add('c2fc-alerta-fechar');
        });
    }

    // =========================================================================== dica dentro da tela (REQ-352)

    // A dica é CSS (`::after`); aqui só se mede o elemento quando o mouse ou o foco chegam e se marca
    // `data-c2f-dica-ajuste` se o balão (até 260 px) passaria da borda da janela — no iframe distribuído, do
    // iframe. Sem ajuste necessário, o atributo sai e vale a posição pedida (`data-c2f-dica-pos`).
    var DICA_LARGURA = 260, DICA_MARGEM = 8, DICA_ALTURA = 40;
    function dicaTexto(no) { return no.getAttribute('data-c2f-dica') || (document.documentElement.classList.contains('c2fc-sem-fomantic') ? no.getAttribute('data-tooltip') : '') || ''; }
    // REQ-354 (BL-063): largura real do texto na fonte do balão (12px/500) quando houver canvas; a estimativa
    // por caractere fica como piso, porque maiúsculas e acentos ("Recuperação") a ultrapassavam.
    var dicaCanvas = null;
    function dicaMedida(conteudo) {
        try {
            dicaCanvas = dicaCanvas || document.createElement('canvas');
            var ctx = dicaCanvas.getContext && dicaCanvas.getContext('2d');
            if (!ctx || typeof ctx.measureText !== 'function') return 0;
            var fonte = (global.getComputedStyle && global.getComputedStyle(document.documentElement).getPropertyValue('--c2fc-fonte-sans').trim()) || 'sans-serif';
            ctx.font = '500 12px ' + fonte;
            return Math.ceil(ctx.measureText(conteudo).width) + 16;
        } catch (e) { return 0; }
    }
    /** REQ-362 (M-1): faixa vertical visível `{inicio, fim}` em coordenadas do iframe; fallback 0..innerHeight. */
    function parteVisivel(altura) {
        var raiz = document.documentElement;
        if (raiz && raiz.hasAttribute('data-c2f-fit')) {
            var estilo = raiz.style;
            var topo = parseFloat(estilo.getPropertyValue('--c2f-vp-top'));
            var h = parseFloat(estilo.getPropertyValue('--c2f-vp-h'));
            if (isFinite(topo) && isFinite(h) && h > 0) return { inicio: Math.max(0, topo), fim: Math.max(0, topo) + h };
        }
        return { inicio: 0, fim: altura };
    }
    function ajustarDica(no) {
        var conteudo = dicaTexto(no);
        if (!conteudo) return;
        var r = no.getBoundingClientRect();
        var raizDoc = document.documentElement;
        var largura = (raizDoc && raizDoc.clientWidth) || global.innerWidth;
        var altura = global.innerHeight || (raizDoc && raizDoc.clientHeight) || 0;
        if (!largura || (!r.width && !r.height)) { no.removeAttribute('data-c2f-dica-ajuste'); return; }
        var w = Math.min(DICA_LARGURA, Math.max(40, conteudo.length * 6.5 + 16, dicaMedida(conteudo)), largura - DICA_MARGEM * 2);
        var pos = no.getAttribute('data-c2f-dica-pos') || no.getAttribute('data-position') || 'top';
        var lateral = /^(left|right)/.test(pos);
        var embaixo = /^bottom/.test(pos);
        var ajustes = [];
        if (lateral) {
            var cabe = /^left/.test(pos) ? r.left - 6 - w >= DICA_MARGEM : r.right + 6 + w <= largura - DICA_MARGEM;
            if (cabe) { no.removeAttribute('data-c2f-dica-ajuste'); return; }
            embaixo = r.top < DICA_ALTURA + DICA_MARGEM;
            ajustes.push(embaixo ? 'baixo' : 'cima');
        } else if (!embaixo && r.top < DICA_ALTURA + DICA_MARGEM) ajustes.push('baixo');
        else if (embaixo && r.bottom + DICA_ALTURA + DICA_MARGEM > altura && r.top >= DICA_ALTURA + DICA_MARGEM) ajustes.push('cima');
        // Horizontal: a posição pedida (centro, `left` ou `right` do Fomantic) ou a que cabe.
        var centro = r.left + r.width / 2;
        var inicioPedido = /(^|\s)left$/.test(pos) && !lateral, fimPedido = /(^|\s)right$/.test(pos) && !lateral;
        var cabeCentro = centro - w / 2 >= DICA_MARGEM && centro + w / 2 <= largura - DICA_MARGEM;
        var cabeInicio = r.left + w <= largura - DICA_MARGEM && r.left >= 0;
        var cabeFim = r.right - w >= DICA_MARGEM;
        var horizontal = inicioPedido ? (cabeInicio ? null : (cabeFim ? 'fim' : 'centro'))
            : fimPedido ? (cabeFim ? null : (cabeInicio ? 'inicio' : 'centro'))
            : (cabeCentro ? (lateral ? 'centro' : null) : (cabeInicio ? 'inicio' : (cabeFim ? 'fim' : 'centro')));
        if (horizontal) ajustes.push(horizontal);
        // REQ-354 (BL-063): elemento parcialmente fora da janela (tabela rolando a 390 px, ação na borda
        // direita): nenhuma âncora cabe e o balão é deslocado para dentro pelo que falta.
        var alinhado = horizontal || (lateral ? 'centro' : inicioPedido ? 'inicio' : fimPedido ? 'fim' : 'centro');
        var inicio = alinhado === 'inicio' ? r.left : alinhado === 'fim' ? r.right - w : centro - w / 2;
        var desvio = Math.round(Math.min(Math.max(inicio, 0), Math.max(0, largura - w)) - inicio);
        if (desvio) {
            ajustes.push('desvio');
            no.style.setProperty('--c2f-dica-desvio', desvio + 'px');
        } else no.style.removeProperty('--c2f-dica-desvio');
        if (ajustes.length) no.setAttribute('data-c2f-dica-ajuste', ajustes.join(' ')); else no.removeAttribute('data-c2f-dica-ajuste');
    }
    function aoApontarDica(ev) {
        var no = ev.target && ev.target.closest && ev.target.closest('[data-c2f-dica], [data-tooltip]');
        if (no) ajustarDica(no);
    }
    document.addEventListener('mouseover', aoApontarDica, true);
    document.addEventListener('focusin', aoApontarDica, true);

    // REQ-365: ao abrir um select (nativo ou o combobox UI 3.0) a dica do dono sai da frente da lista de opções.
    // `data-c2f-dica-oculta` fica até o ponteiro ou o foco deixarem o dono; o próximo hover/foco mostra de novo.
    // O combobox aberto (`aria-expanded="true"`) também esconde pelo CSS, inclusive quando abre pelo teclado.
    var DICA_DONO = '[data-c2f-dica], [data-tooltip]';
    var SELECT_GATILHO = 'select, .c2fc-select-gatilho';
    var TECLAS_ABRIR = { ' ': 1, Enter: 1, ArrowDown: 1, ArrowUp: 1, F4: 1 };
    function ocultarDicaDoSelect(ev) {
        var alvo = ev.target;
        if (!alvo || !alvo.closest || !alvo.closest(SELECT_GATILHO)) return;
        if (ev.type === 'keydown' && !TECLAS_ABRIR[ev.key]) return;
        var dono = alvo.closest(DICA_DONO);
        if (dono) dono.setAttribute('data-c2f-dica-oculta', '');
        if (dono && dicaMotor.dono === dono) dicaEsconder();
    }
    function liberarDica(ev) {
        var dono = ev.target && ev.target.closest && ev.target.closest('[data-c2f-dica-oculta]');
        if (!dono) return;
        var para = ev.relatedTarget;
        if (para && para.nodeType === 1 && dono.contains(para)) return;
        dono.removeAttribute('data-c2f-dica-oculta');
    }
    document.addEventListener('pointerdown', ocultarDicaDoSelect, true);
    document.addEventListener('keydown', ocultarDicaDoSelect, true);
    document.addEventListener('mouseout', liberarDica, true);
    document.addEventListener('focusout', liberarDica, true);

    // =========================================================================== dica flutuante (REQ-366)

    /*
     * REQ-366 (Frente 2.2): o `::after` ficava preso ao `overflow` de tabelas e cartões e disputava o z-index com
     * abas, indicadores FLIP, dropdowns e o arraste. Agora um balão ÚNICO `.c2fc-dica-balao` em `position: fixed`
     * desenha a dica: no `document.body` ou, se o dono estiver num `<dialog open>`, dentro dele (fica na top
     * layer do modal); com a Popover API, o balão entra na top layer (`popover="manual"`) e passa na frente de
     * qualquer z-index. Posição medida contra a janela (e a faixa visível do iframe distribuído), descontando a
     * Editbar (`--c2f-toolbar-offset`): perto da borda esquerda alinha no início e cresce para a direita; perto
     * da direita, o inverso; sem espaço em cima, abre embaixo (e vice-versa); nunca sai da janela.
     * Eventos delegados no documento (pointerover/mouseover, focusin, saídas, Escape, rolagem); nenhum
     * observador. Some durante o arraste (dragstart ou ponteiro pressionado que anda), com select aberto
     * (`data-c2f-dica-oculta`, `aria-expanded`) e com Escape. `html.c2fc-dica-motor` desliga o `::after`; sem
     * este JS, o `::after` continua valendo. O balão tem `data-c2f-viewport-positioned` (a Editbar não o
     * desloca). Switch (`.c2fc-chave`): a âncora é o trilho visível, não o checkbox de 1 px. Seletor de cor sem
     * dica própria: "Selecionar cor" (`controlesTextos.selecionarCor`). O balão não recebe o ponteiro
     * (`pointer-events: none`): nunca cobre cliques de linhas vizinhas; Escape o dispensa (WCAG 1.4.13).
     */
    var DICA_GAP = 6, DICA_ARRASTE_PX = 4, DICA_TOQUE_MS = 1800;
    var dicaToken = {};
    global.__c2fDicaMotorToken = dicaToken;
    var dicaMotor = { balao: null, dono: null, ancora: null, hover: false, foco: false, arrastando: false, suprimido: null,
        inicioPress: null, relogioToque: null, cancelarQuadro: null };
    function dicaVivo() { return global.__c2fDicaMotorToken === dicaToken; }
    try { document.documentElement.classList.add('c2fc-dica-motor'); } catch (e) { /* sem documento */ }

    function corSemDica(no) {
        return !!(no && no.tagName === 'INPUT' && String(no.type).toLowerCase() === 'color' && !no.getAttribute('title'));
    }
    /** Texto da dica do dono (inclui o padrão do seletor de cor sem dica própria). */
    function dicaTextoMotor(no) {
        if (!no || no.nodeType !== 1) return '';
        var t = dicaTexto(no);
        if (!t && corSemDica(no)) t = texto('selecionarCor');
        return String(t || '').trim();
    }
    /** Dono da dica a partir do alvo de um evento: o ancestral com dica, ou o seletor de cor sem dica. */
    function dicaDonoDe(alvo) {
        if (!alvo || alvo.nodeType !== 1 || !alvo.closest) return null;
        if (dicaMotor.balao && dicaMotor.balao.contains(alvo)) return null;
        var no = alvo;
        while (no && no.nodeType === 1) {
            var dono = no.closest(DICA_DONO);
            if (!dono) break;
            if (dicaTexto(dono)) return dono;
            no = dono.parentElement;
        }
        // Switch com a dica no checkbox (1 px, invisível): pairar no trilho ou no rótulo também a mostra.
        var chave = alvo.closest('.c2fc-chave');
        var marcado = chave && chave.querySelector('input[data-c2f-dica], input[data-tooltip]');
        if (marcado && dicaTexto(marcado)) return marcado;
        var cor = alvo.closest('input[type="color"]');
        return corSemDica(cor) ? cor : null;
    }
    /** Elemento medido: o trilho do switch (o checkbox real tem 1 px e opacidade 0) ou o próprio dono. */
    function dicaAncora(dono) {
        var chave = dono.closest && dono.closest('.c2fc-chave');
        if (chave && (dono === chave || dono.tagName === 'INPUT')) return chave.querySelector('.c2fc-chave-trilho') || chave;
        return dono;
    }
    function dicaBloqueada(dono) {
        if (dicaMotor.arrastando || !dono || !dono.isConnected) return true;
        if (dicaMotor.suprimido === dono) return true;
        if (dono.hasAttribute('data-c2f-dica-oculta') || dono.getAttribute('aria-expanded') === 'true') return true;
        return !!(dono.querySelector && dono.querySelector('.c2fc-select-gatilho[aria-expanded="true"]'));
    }

    function dicaBalao() {
        var b = dicaMotor.balao;
        if (!b) {
            b = dicaMotor.balao = el('div', { 'class': 'c2fc-dica-balao', 'data-c2f-viewport-positioned': '', 'data-c2f-dica-flutuante': '', 'aria-hidden': 'true' });
            b.hidden = true;
        }
        return b;
    }

    /** Limites da área útil: janela (ou faixa visível do iframe distribuído) menos a Editbar no topo. */
    function dicaArea(r) {
        var raiz = document.documentElement;
        var largura = (raiz && raiz.clientWidth) || global.innerWidth || 0;
        var altura = global.innerHeight || (raiz && raiz.clientHeight) || 0;
        var vis = parteVisivel(altura);
        var barra = 0;
        try { barra = parseFloat(global.getComputedStyle(raiz).getPropertyValue('--c2f-toolbar-offset')) || 0; } catch (e) { barra = 0; }
        // Dono dentro da própria Editbar: o limite dela não vale para ele.
        var topo = r && r.top < vis.inicio + barra ? vis.inicio : vis.inicio + barra;
        return { esquerda: 0, direita: largura, topo: topo, base: vis.fim };
    }

    /**
     * Posição do balão (função pura, exportada para teste): `r` = retângulo da âncora, `w`/`h` = tamanho do
     * balão, `area` = {esquerda, direita, topo, base}, `pos` = posição pedida (`top`, `bottom`, `left center`,
     * `right center`, `top left`, `bottom right`…). Devolve {left, top, lado, alinhamento}.
     */
    function calcularPosicaoDica(r, w, h, area, pos) {
        var M = DICA_MARGEM, G = DICA_GAP;
        pos = String(pos || 'top');
        var minX = area.esquerda + M, maxX = area.direita - M - w;
        var minY = area.topo + M, maxY = area.base - M - h;
        function limitar(v, a, b) { return b < a ? a : Math.min(Math.max(v, a), b); }
        var cimaTop = r.top - G - h, baixoTop = r.bottom + G;
        var cabeCima = cimaTop >= minY, cabeBaixo = baixoTop <= maxY;
        var lado, left, top, alinhamento = 'centro';
        if (/^(left|right)/.test(pos)) {
            var esq = r.left - G - w, dir = r.right + G;
            var cabeEsq = esq >= minX && esq <= maxX, cabeDir = dir >= minX && dir <= maxX;
            var querEsq = /^left/.test(pos);
            if ((querEsq && cabeEsq) || (!querEsq && cabeDir) || cabeEsq || cabeDir) {
                lado = querEsq ? (cabeEsq ? 'esquerda' : 'direita') : (cabeDir ? 'direita' : 'esquerda');
                left = lado === 'esquerda' ? esq : dir;
                top = limitar(r.top + r.height / 2 - h / 2, minY, maxY);
                return { left: Math.round(left), top: Math.round(top), lado: lado, alinhamento: 'centro' };
            }
            pos = 'top';
        }
        var querBaixo = /^bottom/.test(pos);
        if (querBaixo) lado = cabeBaixo || !cabeCima && (area.base - r.bottom) >= (r.top - area.topo) ? 'baixo' : 'cima';
        else lado = cabeCima || !cabeBaixo && (r.top - area.topo) >= (area.base - r.bottom) ? 'cima' : 'baixo';
        top = limitar(lado === 'cima' ? cimaTop : baixoTop, minY, maxY);
        // Horizontal: a âncora pedida; perto da borda esquerda cresce para a direita, perto da direita, o inverso.
        var centro = r.left + r.width / 2;
        var pedido = /(^|\s)left$/.test(pos) ? 'inicio' : /(^|\s)right$/.test(pos) ? 'fim' : 'centro';
        var opcoes = { centro: centro - w / 2, inicio: r.left, fim: r.right - w };
        function cabe(a) { return opcoes[a] >= minX && opcoes[a] <= maxX; }
        if (cabe(pedido)) alinhamento = pedido;
        else if (opcoes.centro < minX || pedido === 'fim' && opcoes.fim < minX) alinhamento = 'inicio';
        else alinhamento = 'fim';
        left = limitar(opcoes[alinhamento], minX, maxX);
        return { left: Math.round(left), top: Math.round(top), lado: lado, alinhamento: alinhamento };
    }

    function dicaEsconder() {
        if (dicaMotor.cancelarQuadro) { dicaMotor.cancelarQuadro(); dicaMotor.cancelarQuadro = null; }
        clearTimeout(dicaMotor.relogioToque);
        var b = dicaMotor.balao;
        if (b && !b.hidden) {
            if (typeof b.hidePopover === 'function') { try { b.hidePopover(); } catch (e) { /* não estava aberto */ } }
            b.hidden = true;
        }
        dicaMotor.dono = null; dicaMotor.ancora = null; dicaMotor.hover = false; dicaMotor.foco = false;
    }

    function dicaPosicionar() {
        var b = dicaMotor.balao, ancora = dicaMotor.ancora;
        if (!b || b.hidden || !ancora) return;
        if (!ancora.isConnected || dicaBloqueada(dicaMotor.dono)) { dicaEsconder(); return; }
        var r = ancora.getBoundingClientRect();
        var area = dicaArea(r);
        // Âncora fora da área visível (rolou para fora): some.
        if (r.width || r.height) {
            if (r.bottom < area.topo || r.top > area.base || r.right < area.esquerda || r.left > area.direita) { dicaEsconder(); return; }
        }
        b.style.left = '0px'; b.style.top = '0px';
        var medida = b.getBoundingClientRect();
        var conteudo = b.textContent;
        var w = medida.width || Math.min(DICA_LARGURA, Math.max(40, conteudo.length * 6.5 + 16, dicaMedida(conteudo)), Math.max(40, area.direita - DICA_MARGEM * 2));
        var h = medida.height || Math.max(24, Math.ceil(w ? (conteudo.length * 6.5 + 16) / w : 1) * 16 + 12);
        var p = calcularPosicaoDica(r, w, h, area, dicaMotor.dono.getAttribute('data-c2f-dica-pos') || dicaMotor.dono.getAttribute('data-position') || 'top');
        // Ancestral transformado vira bloco de contenção do `fixed` (fora da top layer): corrige pela diferença medida.
        var dx = medida.width ? medida.left : 0, dy = medida.height ? medida.top : 0;
        b.style.left = (p.left - dx) + 'px';
        b.style.top = (p.top - dy) + 'px';
        b.setAttribute('data-c2f-dica-lado', p.lado);
        b.setAttribute('data-c2f-dica-alinhamento', p.alinhamento);
    }

    function dicaMostrar(dono) {
        if (!dicaVivo()) return;
        var conteudo = dicaTextoMotor(dono);
        if (!conteudo || dicaBloqueada(dono)) { if (dicaMotor.dono === dono || !dono) dicaEsconder(); return; }
        var b = dicaBalao();
        var ancora = dicaAncora(dono);
        if (dicaMotor.dono === dono && !b.hidden && b.textContent === conteudo) { dicaMotor.ancora = ancora; dicaPosicionar(); return; }
        if (corSemDica(dono) && !dono.getAttribute('aria-label') && !dono.getAttribute('aria-labelledby') && !(dono.labels && dono.labels.length)) dono.setAttribute('aria-label', conteudo);
        // Modal aberto: o balão mora dentro do <dialog> (top layer dele); fora disso, no body.
        var casa = (ancora.closest && ancora.closest('dialog[open]')) || document.body;
        if (!casa) return;
        if (b.parentNode !== casa) casa.appendChild(b);
        b.textContent = conteudo;
        b.hidden = false;
        if (typeof b.showPopover === 'function') {
            try {
                if (!b.hasAttribute('popover')) b.setAttribute('popover', 'manual');
                // Reabrir leva o balão ao topo da top layer (acima de um dropdown em popover aberto depois).
                if (b.matches(':popover-open')) b.hidePopover();
                b.showPopover();
            } catch (e) { /* sem top layer: vale o z-index */ }
        }
        dicaMotor.dono = dono;
        dicaMotor.ancora = ancora;
        dicaPosicionar();
    }

    function dicaAtualizar() {
        if (dicaMotor.dono && !dicaMotor.hover && !dicaMotor.foco) dicaEsconder();
    }

    function dicaFocoVisivel(alvo) {
        try { return alvo.matches(':focus-visible'); } catch (e) { return true; }
    }

    /** Dono saiu do DOM (ação pelo teclado removeu o botão; nem sempre há focusout): o balão some. */
    function dicaDonoSumiu() {
        if (dicaMotor.dono && !dicaMotor.dono.isConnected) { dicaEsconder(); return true; }
        return false;
    }
    var verificandoDono = null;
    function verificarDonoDepois() {
        if (!dicaVivo() || !dicaMotor.dono || verificandoDono) return;
        verificandoDono = quadro(function () { verificandoDono = null; dicaDonoSumiu(); });
    }
    function aoEntrarDica(ev) {
        if (!dicaVivo()) return;
        dicaDonoSumiu();
        var alvo = ev.target;
        var dono = dicaDonoDe(alvo);
        if (!dono) { if (dicaMotor.dono && !dicaMotor.foco) dicaEsconder(); return; }
        // `mouseover` de compatibilidade depois do `pointerover`: nada a refazer (mantém o relógio do toque).
        if (ev.type === 'mouseover' && dicaMotor.dono === dono && dicaMotor.balao && !dicaMotor.balao.hidden) { dicaMotor.hover = true; return; }
        if (dicaMotor.dono && dicaMotor.dono !== dono) dicaEsconder();
        dicaMostrar(dono);
        if (dicaMotor.dono === dono) {
            dicaMotor.hover = true;
            clearTimeout(dicaMotor.relogioToque);
            if (ev.pointerType === 'touch') dicaMotor.relogioToque = setTimeout(function () { if (dicaMotor.dono === dono) dicaEsconder(); }, DICA_TOQUE_MS);
        }
    }
    // Dica dispensada com Escape: volta quando ponteiro e foco deixam o dono.
    function liberarSuprimida(ev, foco) {
        var s = dicaMotor.suprimido, para = ev.relatedTarget;
        if (!s || dicaMotor.dono) return;
        if (para && para.nodeType === 1 && s.contains(para)) return;
        if (!foco && ev.target && ev.target.nodeType === 1 && !s.contains(ev.target)) return;
        dicaMotor.suprimido = null;
    }
    function aoSairDica(ev) {
        if (dicaVivo()) liberarSuprimida(ev, false);
        if (!dicaVivo() || !dicaMotor.dono) return;
        // Zona do ponteiro: o dono, ou o switch inteiro quando a dica está no checkbox oculto.
        var zona = (dicaMotor.dono.tagName === 'INPUT' && dicaMotor.dono.closest('.c2fc-chave')) || dicaMotor.dono;
        var para = ev.relatedTarget;
        if (para && para.nodeType === 1 && zona.contains(para)) return;
        var de = ev.target;
        if (de && de.nodeType === 1 && !zona.contains(de)) return;
        dicaMotor.hover = false;
        if (dicaMotor.suprimido && !dicaMotor.foco) dicaMotor.suprimido = null;
        dicaAtualizar();
    }
    function aoFocarDica(ev) {
        if (!dicaVivo()) return;
        dicaDonoSumiu();
        var dono = dicaDonoDe(ev.target);
        // Foco foi para algo sem dica: a dica que veio do foco sai (a do ponteiro fica).
        if (!dono) { if (dicaMotor.dono && dicaMotor.foco && !dicaMotor.hover) dicaEsconder(); else if (dicaMotor.dono) dicaMotor.foco = false; return; }
        if (corSemDica(dono) && !dono.getAttribute('aria-label') && !dono.getAttribute('aria-labelledby') && !(dono.labels && dono.labels.length)) dono.setAttribute('aria-label', dicaTextoMotor(dono));
        if (!dicaFocoVisivel(ev.target)) return;
        if (dicaMotor.dono && dicaMotor.dono !== dono) dicaEsconder();
        dicaMostrar(dono);
        if (dicaMotor.dono === dono) dicaMotor.foco = true;
    }
    function aoDesfocarDica(ev) {
        if (dicaVivo()) liberarSuprimida(ev, true);
        if (!dicaVivo() || !dicaMotor.dono) return;
        var para = ev.relatedTarget;
        if (para && para.nodeType === 1 && dicaMotor.dono.contains(para)) return;
        dicaMotor.foco = false;
        if (dicaMotor.suprimido === dicaMotor.dono && !dicaMotor.hover) dicaMotor.suprimido = null;
        dicaAtualizar();
    }
    function aoTeclarDica(ev) {
        if (!dicaVivo() || ev.key !== 'Escape' || !dicaMotor.dono) return;
        var dono = dicaMotor.dono;
        dicaEsconder();
        dicaMotor.suprimido = dono; // só volta depois que o ponteiro (ou o foco) deixar o dono
    }
    // Arraste: o balão some (antes ficava translúcido junto com o "fantasma" do item arrastado).
    function iniciarArraste() { dicaMotor.arrastando = true; dicaEsconder(); }
    function terminarArraste() { dicaMotor.arrastando = false; dicaMotor.inicioPress = null; }
    function aoMoverPressionado(ev) {
        if (!dicaVivo() || !dicaMotor.inicioPress || dicaMotor.arrastando) return;
        if (ev.buttons === 0) { dicaMotor.inicioPress = null; return; }
        var dx = ev.clientX - dicaMotor.inicioPress.x, dy = ev.clientY - dicaMotor.inicioPress.y;
        if (dx * dx + dy * dy >= DICA_ARRASTE_PX * DICA_ARRASTE_PX) iniciarArraste();
    }
    function aoPressionarDica(ev) {
        if (!dicaVivo()) return;
        if (ev.button !== undefined && ev.button !== 0) return;
        dicaMotor.inicioPress = { x: ev.clientX || 0, y: ev.clientY || 0 };
        // Soltar o ponteiro pode acontecer fora da janela (sem pointerup): o próximo pressionar recomeça limpo.
        dicaMotor.arrastando = false;
    }
    function aoSoltarDica() { if (dicaVivo()) terminarArraste(); }
    function aoRolarDica(ev) {
        if (!dicaVivo() || !dicaMotor.dono) return;
        if (dicaMotor.balao && ev && ev.target && ev.target.nodeType === 1 && dicaMotor.balao.contains(ev.target)) return;
        if (dicaMotor.cancelarQuadro) return;
        dicaMotor.cancelarQuadro = quadro(function () { dicaMotor.cancelarQuadro = null; dicaPosicionar(); });
    }

    var temPonteiro = typeof global.PointerEvent === 'function';
    document.addEventListener('mouseover', aoEntrarDica, true);
    document.addEventListener('mouseout', aoSairDica, true);
    if (temPonteiro) {
        document.addEventListener('pointerover', aoEntrarDica, true);
        document.addEventListener('pointerout', aoSairDica, true);
    }
    document.addEventListener('focusin', aoFocarDica, true);
    document.addEventListener('focusout', aoDesfocarDica, true);
    document.addEventListener('keydown', aoTeclarDica, true);
    // Depois de uma ação (Enter/Espaço/clique), confere no quadro seguinte se o dono ainda existe.
    document.addEventListener('keyup', verificarDonoDepois, true);
    document.addEventListener('click', verificarDonoDepois, true);
    document.addEventListener(temPonteiro ? 'pointerdown' : 'mousedown', aoPressionarDica, true);
    document.addEventListener(temPonteiro ? 'pointermove' : 'mousemove', aoMoverPressionado, { capture: true, passive: true });
    document.addEventListener(temPonteiro ? 'pointerup' : 'mouseup', aoSoltarDica, true);
    if (temPonteiro) document.addEventListener('pointercancel', aoSoltarDica, true);
    document.addEventListener('dragstart', function () { if (dicaVivo()) iniciarArraste(); }, true);
    document.addEventListener('dragend', function () { if (dicaVivo()) terminarArraste(); }, true);
    document.addEventListener('drop', function () { if (dicaVivo()) terminarArraste(); }, true);
    global.addEventListener('scroll', aoRolarDica, { capture: true, passive: true });
    global.addEventListener('resize', aoRolarDica);
    global.addEventListener('c2f-toolbar-offset', aoRolarDica);

    /**
     * REQ-371 (Frente 1.5, WCAG 2.5.3): switch com rótulo visível (`label for`, label envolvente ou `aria-labelledby`; texto solto que não está associado ao input não conta)
     * é nomeado pelo texto visível; a dica deixa de ser `aria-label` e vira descrição (`aria-describedby`) num
     * <span hidden>, irmão do switch (fora do rótulo, para não entrar no nome). Sem rótulo visível
     * o `aria-label` fica (todo switch tem nome acessível). O tooltip visual (`data-c2f-dica`) não muda.
     */
    var contadorDescChave = 0;
    /** Id livre no documento (outra cópia do script ou HTML do PHP, `c2fc-chave-desc-pN`, nunca colidem). */
    function novoIdDescChave() {
        var id;
        do { id = 'c2fc-chave-desc-' + (++contadorDescChave); } while (document.getElementById(id));
        return id;
    }
    /** Computado só quando o nó está no documento; fora dele (nó solto) nada é tratado como oculto. */
    function estiloDe(no) { return no.isConnected && global.getComputedStyle ? global.getComputedStyle(no) : null; }
    function ocultoPorSi(no) {
        if (no.hidden || no.getAttribute('aria-hidden') === 'true') return true;
        var e = estiloDe(no);
        return !!(e && e.display === 'none');
    }
    /** Texto renderizado do nó: ignora aria-hidden, a descrição, script/style e o que está com `hidden`/`display:none`. */
    function textoRenderizado(no) {
        var t = '';
        for (var f = no.firstChild; f; f = f.nextSibling) {
            if (f.nodeType === 3) t += f.nodeValue;
            else if (f.nodeType === 1 && !f.hasAttribute('data-c2f-chave-desc') && !/^(SCRIPT|STYLE)$/.test(f.tagName) && !ocultoPorSi(f)) t += ' ' + textoRenderizado(f) + ' ';
        }
        return t.replace(/\s+/g, ' ').trim();
    }
    /**
     * O rótulo está oculto em relação ao próprio switch? Só os nós entre o rótulo e o ancestral comum contam: uma aba
     * ou modal fechado esconde rótulo e switch juntos e o rótulo segue valendo como visível.
     */
    function rotuloOcultoParaChave(rotulo, input) {
        for (var a = rotulo; a && !a.contains(input); a = a.parentElement) { if (ocultoPorSi(a)) return true; }
        var er = estiloDe(rotulo), ei = estiloDe(input);
        return !!(er && ei && er.visibility !== 'visible' && ei.visibility === 'visible');
    }
    /** `label[for]` do documento indexados pelo valor de `for` — uma varredura para N switches (custo linear). */
    function mapaRotulosPara(raiz) {
        var m = Object.create(null); // `for="constructor"` não pode colidir com o protótipo
        var doc = raiz && raiz.ownerDocument ? raiz.ownerDocument : document;
        Array.prototype.forEach.call((raiz && raiz.isConnected === false ? raiz : doc).querySelectorAll('label[for]'), function (l) { (m[l.getAttribute('for')] = m[l.getAttribute('for')] || []).push(l); });
        return m;
    }
    function rotulosDe(input, mapa) {
        if (!mapa) return Array.prototype.slice.call(input.labels || []);
        var r = [], env = input.closest('label');
        if (env && (!env.hasAttribute('for') || env.getAttribute('for') === input.id)) r.push(env);
        if (input.id && mapa[input.id]) mapa[input.id].forEach(function (l) { if (r.indexOf(l) < 0) r.push(l); });
        return r;
    }
    function nomeVisivelChave(chave, input, mapa) {
        var partes = [];
        rotulosDe(input, mapa).forEach(function (r) {
            if (rotuloOcultoParaChave(r, input)) return;
            var t = textoRenderizado(r);
            if (t) partes.push(t);
        });
        String(input.getAttribute('aria-labelledby') || '').split(/\s+/).forEach(function (id) {
            var r = id && document.getElementById(id);
            if (r && !rotuloOcultoParaChave(r, input)) { var t = textoRenderizado(r); if (t) partes.push(t); }
        });
        return partes.join(' ');
    }
    function tirarToken(valor, id) {
        return String(valor || '').split(/\s+/).filter(function (x) { return x && x !== id; }).join(' ');
    }
    function descreverChave(chave, mapa) {
        var input = chave && chave.querySelector && chave.querySelector('input[type="checkbox"]');
        if (!input) return;
        var desc = input.c2fChaveDesc || null;
        if (!desc) {
            // Cópia (linha clonada de <template>): o <span> veio junto, com o mesmo id; reaproveita com id novo.
            var irmao = chave.nextElementSibling;
            if (irmao && irmao.hasAttribute('data-c2f-chave-desc')) {
                desc = irmao;
                var antigo = desc.id;
                desc.id = novoIdDescChave();
                var restante = tirarToken(input.getAttribute('aria-describedby'), antigo);
                input.setAttribute('aria-describedby', (restante ? restante + ' ' : '') + desc.id);
            }
        }
        var visivel = nomeVisivelChave(chave, input, mapa);
        var etiqueta = String(input.getAttribute('aria-label') || '').trim();
        var dica = String(dicaTexto(input) || dicaTexto(chave) || (chave.parentElement ? dicaTexto(chave.parentElement) : '') || etiqueta || (desc ? desc.textContent : '')).trim();
        var norm = function (x) { return String(x || '').replace(/\s+/g, ' ').trim().toLowerCase(); };
        var deveDescrever = !!(visivel && dica && norm(dica) !== norm(visivel));
        if (!deveDescrever) {
            if (desc) {
                input.setAttribute('aria-describedby', tirarToken(input.getAttribute('aria-describedby'), desc.id));
                if (!input.getAttribute('aria-describedby')) input.removeAttribute('aria-describedby');
                if (desc.parentNode) desc.parentNode.removeChild(desc);
                input.c2fChaveDesc = null;
            }
            // Rótulo visível igual à dica: o nome já é o texto visível e não há o que descrever.
            if (visivel && etiqueta && norm(etiqueta) === norm(dica)) input.removeAttribute('aria-label');
            return;
        }
        if (etiqueta) input.removeAttribute('aria-label');
        if (!desc) {
            // `hidden`: some da tela e do texto solto; `aria-describedby` ainda resolve o alvo oculto.
            desc = el('span', { 'class': 'c2fc-chave-descricao', 'data-c2f-chave-desc': '', id: novoIdDescChave() });
            desc.hidden = true;
            chave.parentNode.insertBefore(desc, chave.nextSibling);
        }
        input.c2fChaveDesc = desc;
        // Switch que saiu do DOM e voltou (ou mudou de lugar) deixa o span para trás: reinsere ao lado dele.
        // A inserção só ocorre quando o span não é o irmão seguinte, então reaplicar não realimenta o observador.
        if (chave.nextElementSibling !== desc) chave.parentNode.insertBefore(desc, chave.nextSibling);
        if (desc.textContent !== dica) desc.textContent = dica;
        var atual = String(input.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean);
        if (atual.indexOf(desc.id) < 0) { atual.push(desc.id); input.setAttribute('aria-describedby', atual.join(' ')); }
    }
    /** REQ-366 (2.3.2/2.3.3): switch com dica e sem rótulo acessível herda a dica; seletor de cor ganha o padrão. */
    function rotularChave(chave, mapa) {
        var input = chave.querySelector('input');
        if (!input) return;
        if (!input.getAttribute('aria-label') && !input.getAttribute('aria-labelledby') && !nomeVisivelChave(chave, input, mapa)) {
            var t = dicaTexto(input) || dicaTexto(chave);
            if (t && !String(chave.textContent || '').trim()) input.setAttribute('aria-label', t);
        }
        descreverChave(chave, mapa);
    }
    function rotularDicas(raiz) {
        var chaves = raiz.querySelectorAll('.c2fc-chave');
        var mapa = chaves.length > 8 ? mapaRotulosPara(raiz) : null;
        Array.prototype.forEach.call(chaves, function (chave) { rotularChave(chave, mapa); });
        Array.prototype.forEach.call(raiz.querySelectorAll('input[type="color"]'), function (cor) {
            if (!corSemDica(cor) || dicaDonoDe(cor) !== cor) return;
            if (!cor.getAttribute('aria-label') && !cor.getAttribute('aria-labelledby') && !(cor.labels && cor.labels.length)) cor.setAttribute('aria-label', texto('selecionarCor'));
        });
    }

    var dicaApi = {
        calcular: calcularPosicaoDica, mostrar: dicaMostrar, esconder: dicaEsconder, reposicionar: dicaPosicionar,
        balao: function () { return dicaMotor.balao; }, dono: function () { return dicaMotor.dono; }, rotular: rotularDicas, descreverChave: descreverChave
    };

    // =========================================================================== modal <dialog> (REQ-357)

    /**
     * Modais compartilhados do core (editor HTML, editor visual, prompts da IA, seletor `iframePagina`,
     * renomear seção) são `<dialog data-c2f-dialogo="tiny|large|fullscreen">` sem `ui modal`. Abrem com
     * showModal() (top layer, um fundo só: o `::backdrop`), fecham no Esc (nativo), no clique no fundo
     * (regra REQ-308 acima) e nos botões `.actions .approve|.ok|.positive` (aprova) e
     * `.actions .deny|.cancel|.negative` / `.close` (nega/fecha).
     *
     * Contrato antigo preservado: `$(dialog).modal(config | 'show' | 'hide' | 'toggle' | 'is active' |
     * 'setting')` e `.dimmer('show'|'hide')` chegam aqui, com ou sem o Fomantic na página (o adaptador
     * fica por cima do `$.fn.modal` do Fomantic ou da ponte e só desvia o que é <dialog>). Callbacks do
     * Fomantic: onShow, onVisible, onHide (false segura), onHidden, onApprove/onDeny (false segura),
     * `closable: false` (Esc e fundo não fecham). Sem jQuery: `c2fControles.modal.abrir|fechar|configurar`.
     */
    var MODAL_APROVAR = '.actions .approve, .actions .ok, .actions .positive, [data-c2f-dialogo-aprovar]';
    var MODAL_NEGAR = '.actions .deny, .actions .cancel, .actions .negative, [data-c2f-dialogo-negar]';
    var MODAL_FECHAR = '.close, [data-c2f-dialogo-fechar]';

    function modalDe(alvo) {
        var d = typeof alvo === 'string' ? document.getElementById(alvo) : (alvo && alvo.jquery ? alvo[0] : alvo);
        return d && d.tagName === 'DIALOG' ? d : null;
    }
    function modalJq(no) { return global.jQuery ? global.jQuery(no) : no; }
    function modalChamar(d, nome, arg) {
        var fn = d.c2fcModal && d.c2fcModal.config[nome];
        return typeof fn === 'function' ? fn.call(d, arg) : undefined;
    }
    // onHide pode segurar o modal; quem passa aqui uma vez não chama de novo até fechar.
    function modalPodeOcultar(d) {
        var e = d.c2fcModal;
        if (e.ocultando) return true;
        if (modalChamar(d, 'onHide', modalJq(d)) === false) return false;
        e.ocultando = true;
        return true;
    }
    function modalAoFechar(d) {
        var e = d.c2fcModal;
        if (!e.aberto) return;
        if (!e.ocultando) modalChamar(d, 'onHide', modalJq(d));
        e.aberto = false;
        e.ocultando = false;
        d.classList.remove('visible', 'active');
        modalChamar(d, 'onHidden');
        disparar(d, 'c2f:dialogo-fechado');
    }
    function modalPreparar(d) {
        if (d.c2fcModal) return d.c2fcModal;
        var e = { config: {}, aberto: false, ocultando: false };
        d.c2fcModal = e;
        d.addEventListener('click', function (ev) {
            var alvo = ev.target && ev.target.closest ? ev.target : null;
            if (!alvo || alvo.closest('dialog') !== d) return;
            var aprovar = alvo.closest(MODAL_APROVAR);
            var negar = !aprovar && alvo.closest(MODAL_NEGAR);
            var fechar = !aprovar && !negar && alvo.closest(MODAL_FECHAR);
            if (aprovar) { if (modalChamar(d, 'onApprove', modalJq(aprovar)) !== false) modalFechar(d); }
            else if (negar) { if (modalChamar(d, 'onDeny', modalJq(negar)) !== false) modalFechar(d); }
            else if (fechar) modalFechar(d);
        });
        // Esc (nativo) e clique no fundo (REQ-308) disparam `cancel`: `closable: false` ou onHide que
        // devolve false seguram o modal.
        d.addEventListener('cancel', function (ev) {
            if (ev.target !== d) return;
            if (e.config.closable === false || !modalPodeOcultar(d)) ev.preventDefault();
        });
        d.addEventListener('close', function (ev) { if (ev.target === d) modalAoFechar(d); });
        return e;
    }
    // O <dialog> dentro de um pai escondido (o editor guarda modais num `.hidden`) não aparece nem na top
    // layer: ele vai para o <body>, como o Fomantic fazia. Os demais ficam onde estão (o editor visual tem
    // um iframe dentro, que recarregaria se mudasse de lugar).
    function modalVisivelNoLugar(d) {
        for (var p = d.parentElement; p && p !== document.body; p = p.parentElement) {
            if (p.hidden || p.classList.contains('hidden')) return false;
            try { if (global.getComputedStyle(p).display === 'none') return false; } catch (err) { /* sem layout */ }
        }
        return true;
    }
    function modalAbrir(alvo) {
        var d = modalDe(alvo);
        if (!d) return null;
        var e = modalPreparar(d);
        if (d.open) return d;
        if (!modalVisivelNoLugar(d) && document.body) document.body.appendChild(d);
        if (modalChamar(d, 'onShow', modalJq(d)) === false) return d;
        e.aberto = true;
        e.ocultando = false;
        d.classList.add('visible', 'active');
        if (typeof d.showModal === 'function') {
            try { d.showModal(); } catch (err) { d.setAttribute('open', ''); }
        } else {
            d.setAttribute('open', '');
        }
        modalChamar(d, 'onVisible');
        disparar(d, 'c2f:dialogo-aberto');
        return d;
    }
    function modalFechar(alvo) {
        var d = modalDe(alvo);
        if (!d) return null;
        modalPreparar(d);
        if (!d.open) return d;
        if (!modalPodeOcultar(d)) return d;
        if (typeof d.close === 'function') d.close(); else d.removeAttribute('open');
        // O evento `close` do navegador chega depois (tarefa); o estado fecha já, e o evento só confirma.
        modalAoFechar(d);
        return d;
    }
    function modalCarregando(alvo, ligar) {
        var d = modalDe(alvo);
        if (!d) return;
        Array.prototype.forEach.call(d.children, function (c) {
            if (c.hasAttribute('data-c2f-dialogo-carregando')) c.classList.toggle('active', !!ligar);
        });
    }
    var modal = {
        abrir: modalAbrir,
        fechar: modalFechar,
        configurar: function (alvo, config) {
            var d = modalDe(alvo);
            if (!d || !config) return d;
            var e = modalPreparar(d);
            Object.keys(config).forEach(function (k) { e.config[k] = config[k]; });
            return d;
        },
        aberto: function (alvo) { var d = modalDe(alvo); return !!(d && d.open); },
        carregando: modalCarregando
    };

    // Comando do `$.fn.modal` sobre um <dialog>; devolve valor só nos comandos de consulta.
    function modalComando(d, comando, chave, valor) {
        if (comando && typeof comando === 'object') { modal.configurar(d, comando); return undefined; }
        switch (comando) {
            case 'show': modalAbrir(d); break;
            case 'hide': case 'hide all': modalFechar(d); break;
            case 'toggle': if (d.open) modalFechar(d); else modalAbrir(d); break;
            case 'is active': return !!d.open;
            case 'setting':
                if (chave && typeof chave === 'object') modal.configurar(d, chave);
                else if (valor === undefined) return modalPreparar(d).config[chave];
                else { var c = {}; c[chave] = valor; modal.configurar(d, c); }
                break;
            default: break; // refresh, observeChanges, destroy...: sem efeito no <dialog>
        }
        return undefined;
    }

    // Seletores antigos (`.ui.modal.iframePagina`, `.modal.iframePagina`, `.previsualizar.modal`) que
    // módulos de projeto ainda usam: numa cadeia de classes com um destes nomes, `.ui` e `.modal` saem.
    // O resto do seletor e os demais modais Fomantic passam intactos.
    var MODAIS_DIALOGO = ['iframePagina', 'ai-prompt-save-modal', 'ai-prompt-del-modal', 'previsualizar', 'page-modification-rename-modal'];
    function seletorDialogo(seletor) {
        if (typeof seletor !== 'string' || seletor.indexOf('.modal') < 0) return seletor;
        return seletor.replace(/(?:\.[\w-]+)+/g, function (cadeia) {
            var classes = cadeia.split('.').slice(1);
            if (classes.indexOf('modal') < 0 || !classes.some(function (c) { return MODAIS_DIALOGO.indexOf(c) >= 0; })) return cadeia;
            return '.' + classes.filter(function (c) { return c !== 'ui' && c !== 'modal'; }).join('.');
        });
    }

    function copiarPropriedades(de, para) {
        Object.keys(de).forEach(function (k) { para[k] = de[k]; });
        return para;
    }

    /** Põe o adaptador por cima do `$.fn.modal`/`$.fn.dimmer` atuais (Fomantic ou ponte) e do `$.find`. */
    function adaptadorDialogo($) {
        if (!$ || !$.fn) return;
        if (!($.fn.modal && $.fn.modal.c2fcDialogo)) {
            var modalOriginal = $.fn.modal;
            var novoModal = function (comando, chave, valor) {
                var dialogos = [], outros = [], retorno;
                for (var i = 0; i < this.length; i++) (this[i] && this[i].tagName === 'DIALOG' ? dialogos : outros).push(this[i]);
                dialogos.forEach(function (d) {
                    var r = modalComando(d, comando, chave, valor);
                    if (retorno === undefined) retorno = r;
                });
                if (outros.length && modalOriginal) {
                    var r = modalOriginal.apply(dialogos.length ? $(outros) : this, arguments);
                    if (retorno === undefined && !dialogos.length) return r;
                }
                return retorno !== undefined ? retorno : this;
            };
            if (modalOriginal) copiarPropriedades(modalOriginal, novoModal);
            novoModal.c2fcDialogo = true;
            $.fn.modal = novoModal;
        }
        if (!($.fn.dimmer && $.fn.dimmer.c2fcDialogo)) {
            var dimmerOriginal = $.fn.dimmer;
            var novoDimmer = function (comando) {
                var outros = [];
                for (var i = 0; i < this.length; i++) {
                    if (this[i] && this[i].tagName === 'DIALOG') { if (comando === 'show' || comando === 'hide') modalCarregando(this[i], comando === 'show'); }
                    else outros.push(this[i]);
                }
                if (outros.length && dimmerOriginal) dimmerOriginal.apply(outros.length === this.length ? this : $(outros), arguments);
                return this;
            };
            if (dimmerOriginal) copiarPropriedades(dimmerOriginal, novoDimmer);
            novoDimmer.c2fcDialogo = true;
            $.fn.dimmer = novoDimmer;
        }
        if (typeof $.find === 'function' && !$.find.c2fcDialogo) {
            var acharOriginal = $.find;
            var novoAchar = function (seletor) {
                var args = Array.prototype.slice.call(arguments);
                args[0] = seletorDialogo(seletor);
                return acharOriginal.apply(this, args);
            };
            copiarPropriedades(acharOriginal, novoAchar);
            novoAchar.c2fcDialogo = true;
            $.find = novoAchar;
        }
    }

    /**
     * REQ-362 (Frente 1.3): barras de abas UI 3.0 SEM `[data-c2f-abas]` (Editor HTML: `.menuContainerPagina`,
     * `.menuPaginas`, `.AIMenu`; abas de módulos montadas à mão) também ganham o indicador deslizante. Mecanismo
     * único: toda `.c2fc-abas-lista` que nenhum controle `abas` conduz é observada (MutationObserver em
     * `class`/`aria-selected`/`aria-current`/`hidden` e nos filhos) e o indicador acompanha o item ativo
     * (`.active`, `aria-selected="true"` ou `aria-current`), seja quem for que troque a aba (ponte `.tab()`,
     * Fomantic, JS do módulo). Opt-out: `data-c2f-abas-sem-indicador` na barra. Idempotente.
     */
    var SEL_ITEM_ABA = '.c2fc-aba, [role="tab"], [data-tab]';
    function itensDaBarra(barra) {
        return Array.prototype.filter.call(barra.children, function (c) {
            return !c.classList.contains('c2fc-indicador-deslizante') && !c.classList.contains('tab') && c.matches && c.matches(SEL_ITEM_ABA);
        });
    }
    function itemAtivoDaBarra(barra) {
        var itens = itensDaBarra(barra);
        function achar(f) { return itens.filter(f)[0]; }
        return achar(function (b) { return b.getAttribute('aria-selected') === 'true'; })
            || achar(function (b) { return b.classList.contains('active'); })
            || achar(function (b) { var c = b.getAttribute('aria-current'); return c && c !== 'false'; })
            || null;
    }
    function observarBarraAbas(barra) {
        if (!barra || barra.nodeType !== 1 || barra.c2fcBarraAuto) return null;
        if (barra.hasAttribute('data-c2f-abas-sem-indicador') || (indicadores ? indicadores.has(barra) : barra.c2fcIndicador)) return null;
        // Opt-out também vale no invólucro `[data-c2f-abas]` (o controle já montado tem a barra em `indicadores`).
        var dono = barra.closest ? barra.closest('[data-c2f-abas]') : null;
        if (dono && dono.hasAttribute('data-c2f-abas-sem-indicador')) return null;
        var handle = deslizarIndicador(barra, itemAtivoDaBarra(barra));
        if (!handle) return null;
        barra.c2fcBarraAuto = handle;
        if (typeof global.MutationObserver === 'function') {
            var agendado = false;
            var obs = new global.MutationObserver(function (registros) {
                var relevante = Array.prototype.some.call(registros, function (r) {
                    var alvo = r.target;
                    if (alvo && alvo.nodeType === 1 && (alvo.classList.contains('c2fc-indicador-deslizante') || (alvo.closest && alvo.closest('.c2fc-indicador-deslizante')))) return false;
                    if (r.type === 'childList') {
                        var nos = Array.prototype.slice.call(r.addedNodes).concat(Array.prototype.slice.call(r.removedNodes));
                        return nos.some(function (n) { return !(n.nodeType === 1 && n.classList.contains('c2fc-indicador-deslizante')); });
                    }
                    return true;
                });
                if (!relevante || agendado) return;
                agendado = true;
                Promise.resolve().then(function () {
                    agendado = false;
                    var h = barra.c2fcBarraAuto;
                    if (h && h.span) h.atualizar(itemAtivoDaBarra(barra));
                });
            });
            obs.observe(barra, { attributes: true, attributeFilter: ['class', 'aria-selected', 'aria-current', 'hidden'], childList: true, subtree: true });
            handle.observadorBarra = obs;
        }
        return handle;
    }
    function varrerBarras(raiz) {
        raiz = raiz || document;
        if (raiz.nodeType === 1 && raiz.classList && raiz.classList.contains('c2fc-abas-lista')) observarBarraAbas(raiz);
        if (raiz.querySelectorAll) Array.prototype.forEach.call(raiz.querySelectorAll('.c2fc-abas-lista'), observarBarraAbas);
    }
    var barrasObservadas = false;
    function observarBarrasDinamicas() {
        if (barrasObservadas || typeof global.MutationObserver !== 'function' || !document.body) return;
        barrasObservadas = true;
        // REQ-362 (M-5): só Element entra; os registros do mesmo ciclo viram uma varredura única (microtask).
        var pendentes = [];
        new global.MutationObserver(function (registros) {
            Array.prototype.forEach.call(registros, function (r) {
                Array.prototype.forEach.call(r.addedNodes, function (no) { if (no.nodeType === 1) pendentes.push(no); });
            });
            if (!pendentes.length || pendentes.agendado) return;
            pendentes.agendado = true;
            Promise.resolve().then(function () {
                var lote = pendentes.splice(0);
                pendentes.agendado = false;
                // Nó contido em outro do mesmo lote já foi coberto pela varredura do ancestral.
                // Linear: Set do lote + subida por parentNode (profundidade, não tamanho do lote).
                var conjunto = new Set(lote);
                conjunto.forEach(function (no) {
                    if (no.isConnected === false) return;
                    for (var pai = no.parentNode; pai; pai = pai.parentNode) { if (conjunto.has(pai)) return; }
                    varrerBarras(no);
                });
            });
        }).observe(document.body, { childList: true, subtree: true });
    }

    registrar('select', Select);
    registrar('chave', Chave);
    registrar('abas', Abas);
    registrar('calendario', Calendario);
    registrar('subnav', SubNav);
    registrar('filtros', Filtros);

    // REQ-352: idempotente — `criar` devolve a instância que já existe, então chamar de novo (por exemplo depois
    // de trocar um trecho da página por AJAX) só monta o que ainda não foi montado.
    function iniciar(raiz) {
        raiz = raiz || document;
        Array.prototype.forEach.call(raiz.querySelectorAll('[data-c2f-controle]'), function (no) { criar(no.getAttribute('data-c2f-controle'), no); });
        // Atalhos antigos desta mesma fatia.
        // Select que já está dentro de uma casca viva (montado por outro caminho) não ganha uma segunda.
        Array.prototype.forEach.call(raiz.querySelectorAll('select[data-c2f-select]'), function (no) {
            if (!no.closest('template') && !(no.parentElement && no.parentElement.c2fcViva)) criar('select', no);
        });
        Array.prototype.forEach.call(raiz.querySelectorAll('[data-c2f-abas]'), function (no) { criar('abas', no); });
        Array.prototype.forEach.call(raiz.querySelectorAll('input[type="date"][data-c2f-calendario]'), function (no) { criar('calendario', no); });
        Array.prototype.forEach.call(raiz.querySelectorAll('[data-c2f-subnav]'), function (no) { criar('subnav', no); });
        Array.prototype.forEach.call(raiz.querySelectorAll('[data-c2f-filtros]'), function (no) { criar('filtros', no); });
        Array.prototype.forEach.call(raiz.querySelectorAll('dialog[data-c2f-drawer]'), drawerPreparar);
        prepararAlertas(raiz);
        hidratarNumeros(raiz);
        varrerBarras(raiz);
        rotularDicas(raiz);
    }

    global.c2fControles = {
        Controle: Controle, estender: estender, registrar: registrar, criar: criar, de: de, iniciar: iniciar,
        tipos: tipos, dialogo: dialogos, aviso: aviso, carregando: carregando, texto: texto, formatado: formatado,
        // REQ-352: busca sem acento igual à do select (paleta da topbar, filtros de módulo).
        semAcento: semAcento, drawer: drawer, ajustarDica: ajustarDica,
        // REQ-366: motor da dica flutuante (calcular, mostrar, esconder, reposicionar, balao, dono, rotular).
        dica: dicaApi,
        // REQ-357: modais <dialog> compartilhados (editor, IA, iframePagina) e o seletor legado equivalente.
        modal: modal, seletorDialogo: seletorDialogo,
        // REQ-360: camada de movimento (reduzido, deslizarIndicador, numero, escalonar, limparEscalonada).
        movimento: movimento,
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
        var modalOuvido = null;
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
            var modal = document.querySelector('.iframePagina');
            if (!modal) return;
            atual = caixa;
            // REQ-357: fechado sem escolher (Esc, fundo, Cancelar), o widget deixa de ser o alvo: a próxima
            // escolha no mesmo seletor pode ser de outro consumidor (editor, galeria).
            if (modal !== modalOuvido) {
                modalOuvido = modal;
                modal.addEventListener('close', function () { atual = null; });
            }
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
            var quadro = document.querySelector('.iframePagina iframe');
            if (!atual || ev.origin !== global.location.origin || !quadro || ev.source !== quadro.contentWindow) return;
            var dados;
            try {
                var msg = JSON.parse(ev.data);
                if (msg.moduloId !== 'admin-arquivos') return;
                dados = JSON.parse(decodeURI(msg.data));
            } catch (e) { return; }
            if (!selecionar(atual, dados)) return;
            atual = null;
            $('.iframePagina').modal('hide');
        });
    }
    global.c2fControles.imagemPreencher = imagemPreencher;

    // A ponte entra já (para quem chama `$.fn.dropdown` no próprio `ready`) e de novo no carregamento.
    // Com o Fomantic, que carrega antes deste arquivo, `$.fn.dropdown` existe e a ponte não entra.
    ponte(global.jQuery);
    adaptadorDialogo(global.jQuery);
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
        // REQ-352: controles novos que chegam depois da carga (subnav, filtros, drawer, alerta dispensável).
        var outros = function (no) {
            // Nó que entrou e já saiu antes do observador rodar (troca rápida de conteúdo) fica de fora.
            if (!no.isConnected || no.closest('template')) return;
            [['[data-c2f-subnav]', 'subnav'], ['[data-c2f-filtros]', 'filtros']].forEach(function (par) {
                if (no.matches(par[0])) criar(par[1], no);
                Array.prototype.forEach.call(no.querySelectorAll(par[0]), function (n) { criar(par[1], n); });
            });
            if (no.matches('dialog[data-c2f-drawer]')) drawerPreparar(no);
            Array.prototype.forEach.call(no.querySelectorAll('dialog[data-c2f-drawer]'), drawerPreparar);
            if (no.matches('.c2fc-alerta') || no.querySelector('[data-c2f-alerta-fechar]')) prepararAlertas(no.matches('.c2fc-alerta') ? no.parentNode || no : no);
        };
        new global.MutationObserver(function (registros) {
            registros.forEach(function (registro) {
                // REQ-352: atributo posto depois num select que já estava na página.
                if (registro.type === 'attributes') {
                    var alvo = registro.target;
                    if (alvo.tagName === 'SELECT' && alvo.hasAttribute('data-c2f-select') && !de(alvo) && !alvo.closest('template')) montar(alvo);
                    return;
                }
                Array.prototype.forEach.call(registro.addedNodes, function (no) {
                    if (no.nodeType !== 1) return;
                    // Com o atributo, ou já dentro de uma casca de controle (cópia de controle montado por código).
                    var serve = function (s) { return s.hasAttribute('data-c2f-select') || (s.parentElement && s.parentElement.classList.contains('c2fc-select')); };
                    if (no.tagName === 'SELECT' && serve(no)) montar(no);
                    Array.prototype.filter.call(no.querySelectorAll('select'), serve).forEach(montar);
                    outros(no);
                });
            });
        }).observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['data-c2f-select'] });
    }

    // REQ-371 (Frente 1.5): switch que entra depois da carga (modal, lista, AJAX, linha clonada) ou cuja dica muda em
    // runtime também ganha nome visível + descrição. As escritas são idempotentes, então o observador não se realimenta.
    // Limite conhecido: mudança de texto num rótulo externo (`label for`, fora do switch) não é percebida até a
    // próxima reaplicação (`rotular`) ou mutação do próprio switch.
    function observarChaves() {
        if (observarChaves.ativo || !global.MutationObserver || !document.body) return;
        observarChaves.ativo = true;
        var temChave = function (no) { return no.matches('.c2fc-chave') || !!no.closest('.c2fc-chave') || !!no.querySelector('.c2fc-chave'); };
        // Síncrono no callback (sem quadro agendado): só nós ligados a um switch entram, e as escritas de
        // descreverChave são idempotentes, então as próprias mutações não realimentam o observador.
        new global.MutationObserver(function (registros) {
            var alvos = [];
            var juntar = function (no) {
                if (!no || no.nodeType !== 1 || no.hasAttribute('data-c2f-chave-desc') || !no.isConnected || !temChave(no) || no.closest('template')) return;
                var c = no.closest('.c2fc-chave');
                if (c) { if (alvos.indexOf(c) < 0) alvos.push(c); }
                Array.prototype.forEach.call(no.querySelectorAll('.c2fc-chave'), function (x) { if (alvos.indexOf(x) < 0) alvos.push(x); });
            };
            registros.forEach(function (r) {
                Array.prototype.forEach.call(r.removedNodes, function (no) {
                    // Switch que saiu sozinho: leva o span de descrição órfão (irmão) junto.
                    if (no.nodeType !== 1 || !no.matches('.c2fc-chave')) return;
                    var i = no.querySelector('input'), d = i && i.c2fChaveDesc;
                    if (d && d.parentNode && !no.isConnected) d.parentNode.removeChild(d);
                });
                if (r.type === 'attributes') juntar(r.target);
                else if (r.type === 'characterData') juntar(r.target.parentElement);
                else {
                    Array.prototype.forEach.call(r.addedNodes, juntar);
                    // Remoção de nó alheio não reprocessa o contêiner: só vale se o alvo está dentro de um switch.
                    if (!r.addedNodes.length && r.target.nodeType === 1 && r.target.closest('.c2fc-chave')) juntar(r.target);
                }
            });
            if (!alvos.length) return;
            var mapa = alvos.length > 8 ? mapaRotulosPara(document) : null;
            alvos.forEach(function (c) { if (c.isConnected) rotularChave(c, mapa); });
        }).observe(document.body, { childList: true, subtree: true, characterData: true, attributes: true, attributeFilter: ['data-c2f-dica', 'data-tooltip', 'aria-label', 'aria-labelledby'] });
    }

    global.c2fControles.observarChaves = observarChaves;

    // "Select duplo": clique em qualquer ponto de um <label> é repassado pelo navegador ao controle rotulado.
    // Com o <select> nativo dentro do rótulo (ou ligado por `for`), esse repasse abria o menu nativo por cima
    // do painel do controle. Aqui o clique no rótulo cujo controle é o nativo de um select montado é cancelado
    // (preventDefault suspende só o repasse; o gatilho continua recebendo o clique) e, fora da casca, o foco vai
    // para o gatilho, como o rótulo faria com o nativo. Conteúdo interativo próprio do rótulo segue o padrão.
    function blindarRotulos() {
        if (document.c2fcRotulosBlindados) return;
        document.c2fcRotulosBlindados = true;
        document.addEventListener('click', function (ev) {
            var alvo = ev.target && ev.target.nodeType === 1 ? ev.target : (ev.target && ev.target.parentElement);
            var rotulo = alvo && alvo.closest ? alvo.closest('label') : null;
            var nativo = rotulo && rotulo.control;
            if (!nativo || nativo.tagName !== 'SELECT' || !nativo.parentElement || !nativo.parentElement.c2fcViva) return;
            var interativo = alvo.closest('a[href], button, input, textarea, select, [contenteditable]');
            if (interativo && interativo !== nativo && rotulo.contains(interativo)) return;
            ev.preventDefault();
            var casca = nativo.parentElement;
            if (casca.contains(alvo) || nativo.disabled) return;
            var gatilho = Array.prototype.filter.call(casca.children, function (f) { return f.classList.contains('c2fc-select-gatilho'); })[0];
            if (gatilho) gatilho.focus();
        }, true);
    }
    blindarRotulos();

    function preparar() { ponte(global.jQuery); adaptadorDialogo(global.jQuery); marcarDataChecked(document); iniciar(document); imagemSeletor(); observarSelects(); observarBarrasDinamicas(); observarChaves(); observarMovimento(); ajustarJQuery(); }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', preparar); else preparar();
})(window);
