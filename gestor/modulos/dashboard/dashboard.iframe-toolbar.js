/**
 * dashboard.iframe-toolbar.js
 *
 * Executa DENTRO do iframe `#c2f-site-toolbar` (página `dashboard-site-toolbar`).
 * Controla a própria barra: toggle do modo de edição, redimensionamento do iframe
 * (dropdown de módulos / barra de edição) e a ponte de mensagens com a página
 * hospedeira (`window.parent`), que roda o `dashboard.toolbar.js`.
 *
 * BATCH-077: esta lógica vivia embutida numa tag `<script>` no template
 * `dashboard-site-toolbar.html` (pt-br/en). Foi extraída para este arquivo estático
 * e passou a ser injetada dinamicamente por `gestor_pagina_javascript_incluir`
 * (tipo `iframe-toolbar`) em `dashboard_site_toolbar()`. O hífen em `iframe-toolbar`
 * é obrigatório para casar a regex `/^[A-Za-z0-9-]+$/` do roteador `arquivo-estatico.php`.
 */
(function () {
    'use strict';

    var origin = window.location.origin;
    var editOn = false;
    var openDropdown = null;   // menuEl (caixa) do dropdown atualmente aberto (mede a altura do iframe).
    var closeTimer = null;     // hover-intent: timer de fechamento adiado, cancelável.
    var FORCE_OPEN = 'c2f-dropdown-force-open'; // força a caixa visível por JS (independe do :hover).
    var menuMaisAberto = null; // REQ-363: menu "•••" aberto (também amplia o iframe em pushHeight).

    // BATCH-103 (correção): marcas combinantes (U+0300-U+036F) montadas por código — mantém o fonte
    // ASCII e imune a um editor que normalize o arquivo. Mesmo helper do filtro do menu do painel
    // (`gestor/assets/global/admin.js`); a duplicação é deliberada porque este arquivo roda dentro do
    // iframe da barra, sem acesso ao bundle do painel.
    var RE_ACENTOS = new RegExp('[' + String.fromCharCode(0x300) + '-' + String.fromCharCode(0x36f) + ']', 'g');

    /**
     * Minúsculas e SEM acentos para a comparação do filtro.
     *
     * Sem isto, digitar 'pa' não encontrava 'Páginas': o segundo caractere do texto é 'á', então o
     * `indexOf` falhava. A busca agora casa independentemente de acentuação e caixa.
     */
    function normalizarTexto(texto) {
        var valor = String(texto == null ? '' : texto).toLowerCase().trim();
        if (!valor.normalize) return valor;
        return valor.normalize('NFD').replace(RE_ACENTOS, '');
    }

    function initToolbar() {
        var editBtn = document.getElementById('c2f-toolbar-edit');
        var editBar = document.getElementById('c2f-toolbar-editbar');
        var cancelBtn = document.getElementById('c2f-editbar-cancel');
        var saveBtn = document.getElementById('c2f-editbar-save');
        var menu = document.getElementById('c2f-toolbar-menu');
        var dropdown = menu ? menu.querySelector('ul') : null;
        var root = document.getElementById('c2f-toolbar-root');
        var pageId = root ? (root.getAttribute('data-page-id') || '') : '';

        if (!root) { return; }
        var lastHeight, lastOffset;

        function pushHeight() {
            // A editbar está no fluxo da raiz. Os dropdowns são absolutos e só ampliam o iframe.
            var rect = root.getBoundingClientRect();
            var offset = Math.ceil(rect.height);
            var height = Math.ceil(rect.bottom);
            if (openDropdown) {
                height = Math.max(height, Math.ceil(openDropdown.getBoundingClientRect().bottom + 8));
            }
            if (menuMaisAberto) {
                height = Math.max(height, Math.ceil(menuMaisAberto.getBoundingClientRect().bottom + 8));
            }
            height = Math.max(height, offset);
            if (height === lastHeight && offset === lastOffset) { return; }
            lastHeight = height;
            lastOffset = offset;
            window.parent.postMessage({
                type: 'c2f-toolbar:resize',
                height: height,
                offset: offset
            }, origin);
        }

        function closeDropdowns() {
            // Fecha imediatamente qualquer dropdown aberto (usado ao entrar/sair da edição).
            if (closeTimer) { clearTimeout(closeTimer); closeTimer = null; }
            if (openDropdown) { openDropdown.classList.remove(FORCE_OPEN); }
            openDropdown = null;
            fecharMenusMais(null);
        }

        function setEdit(on) {
            editOn = on;
            closeDropdowns(); // BATCH-081: entrar/sair da edição fecha os dropdowns abertos.
            if (editBar) editBar.style.display = on ? 'flex' : 'none';
            recalcularOverflow(); // REQ-363: a barra de edição só tem largura depois de exibida.
            pushHeight();
            window.parent.postMessage({ type: on ? 'c2f-toolbar:edit-start' : 'c2f-toolbar:edit-cancel', page_id: pageId }, origin);
        }

        if (editBtn) {
            editBtn.addEventListener('click', function () {
                setEdit(!editOn);
            });
        }
        if (cancelBtn) {
            cancelBtn.addEventListener('click', function () { setEdit(false); });
        }
        if (saveBtn) {
            saveBtn.addEventListener('click', function () {
                window.parent.postMessage({ type: 'c2f-toolbar:edit-save', page_id: pageId }, origin);
            });
        }

        // Controles do editor (html-editor-visual-topbar) — postam ao host, que aciona o c2fEditor.
        var undoBtn = document.getElementById('html-editor-undo-btn');
        if (undoBtn) { undoBtn.addEventListener('click', function () { window.parent.postMessage({ type: 'c2f-toolbar:edit-undo' }, origin); }); }
        var redoBtn = document.getElementById('html-editor-redo-btn');
        if (redoBtn) { redoBtn.addEventListener('click', function () { window.parent.postMessage({ type: 'c2f-toolbar:edit-redo' }, origin); }); }
        var addBtn = document.getElementById('html-editor-add-btn');
        if (addBtn) {
            addBtn.addEventListener('click', function () {
                var r = rectDe(addBtn);
                window.parent.postMessage({ type: 'c2f-toolbar:edit-add', x: r.left, y: r.bottom }, origin);
            });
        }
        var backupsBtn = document.getElementById('c2f-backups-btn');
        if (backupsBtn) {
            backupsBtn.addEventListener('click', function () {
                var r = rectDe(backupsBtn);
                window.parent.postMessage({ type: 'c2f-toolbar:edit-backups', x: r.left, y: r.bottom, page_id: pageId }, origin);
            });
        }

        // BATCH-080: Modelos de sessão e Assistente IA — acionam os painéis no host (dashboard.toolbar.js).
        var templatesBtn = document.getElementById('c2f-templates-btn');
        if (templatesBtn) {
            templatesBtn.addEventListener('click', function () {
                window.parent.postMessage({ type: 'c2f-toolbar:edit-templates' }, origin);
            });
        }
        var aiBtn = document.getElementById('c2f-ai-btn');
        if (aiBtn) {
            aiBtn.addEventListener('click', function () {
                window.parent.postMessage({ type: 'c2f-toolbar:edit-ai' }, origin);
            });
        }

        // req-117 (BATCH-117): "Código" — abre o painel de código-fonte da página (HTML, HTML Extra
        // Head, CSS e CSS Compilado). O painel vive na hospedeira porque precisa ler o DOM em edição
        // e a folha que o Tailwind Browser gera lá; dentro do iframe da barra ele ficaria preso aos
        // 30px de altura dela.
        var codeBtn = document.getElementById('c2f-code-btn');
        if (codeBtn) {
            codeBtn.addEventListener('click', function () {
                var r = rectDe(codeBtn);
                window.parent.postMessage({ type: 'c2f-toolbar:edit-code', x: r.left, y: r.bottom, page_id: pageId }, origin);
            });
        }

        // req-110 (BATCH-110): "Configurações da Página" — mesmo padrão: o painel vive na página
        // hospedeira (onde estão o editor e o seletor de arquivos); daqui vai só a posição e o id.
        var pageConfigBtn = document.getElementById('c2f-page-config-btn');
        if (pageConfigBtn) {
            pageConfigBtn.addEventListener('click', function () {
                var r = rectDe(pageConfigBtn);
                window.parent.postMessage({ type: 'c2f-toolbar:page-config', x: r.left, y: r.bottom, page_id: pageId }, origin);
            });
        }

        // req-106 (BATCH-106): "Opções de Exibição" — o painel flutuante vive na página hospedeira
        // (junto do editor), então enviamos apenas a posição do botão, como o painel "+" já faz.
        var viewOptionsBtn = document.getElementById('c2f-tb-view-options');
        if (viewOptionsBtn) {
            viewOptionsBtn.addEventListener('click', function () {
                var r = rectDe(viewOptionsBtn);
                window.parent.postMessage({ type: 'c2f-toolbar:edit-view-options', x: r.left, y: r.bottom }, origin);
            });
        }

        // req-106 rodada 2: os painéis do host (Opções de Exibição, "+", Backups) fecham ao clicar
        // FORA deles — mas um clique na barra acontece dentro DESTE iframe, então o `mousedown` da
        // página hospedeira nunca dispara e o painel ficava aberto. Avisamos o host a cada clique na
        // barra. O `mousedown` precede o `click`, então o botão que abre um painel continua
        // funcionando: o host fecha o que estava aberto e o `click` abre o painel pedido.
        document.addEventListener('mousedown', function () {
            window.parent.postMessage({ type: 'c2f-toolbar:ui-dismiss' }, origin);
        }, true);

        // Preview responsivo (screenPagina): redimensiona a área editável na página hospedeira.
        var screenBtns = document.querySelectorAll('.screenPagina');
        Array.prototype.forEach.call(screenBtns, function (btn) {
            btn.addEventListener('click', function () {
                var w = this.getAttribute('data-width') || '100%';
                Array.prototype.forEach.call(screenBtns, function (b) { b.classList.remove('active', 'blue'); });
                this.classList.add('active', 'blue');
                window.parent.postMessage({ type: 'c2f-toolbar:edit-screen', width: w }, origin);
            });
        });

        // O hover dos dropdowns (menu de módulos + Página + Usuário) é registrado adiante, num
        // sistema hover-intent unificado (ver registerHoverDropdown), que resolve a corrida do
        // crescimento assíncrono do iframe.

        // Filtro de modulos + navegacao por teclado (BATCH-103/BATCH-105).
        var filterInput = document.getElementById('c2f-modules-filter');
        if (filterInput) {
            function moduleLinksVisiveis() {
                var items = menu ? menu.querySelectorAll('.c2f-menu-item') : [];
                var links = [];
                Array.prototype.forEach.call(items, function (it) {
                    var link = it.querySelector('a');
                    if (it.style.display !== 'none' && link) links.push(link);
                });
                return links;
            }

            // Impede que clicar/digitar no campo dispare navegação/fechamento indevido.
            filterInput.addEventListener('click', function (e) { e.stopPropagation(); });
            filterInput.addEventListener('input', function () {
                var term = normalizarTexto(filterInput.value);
                var items = menu ? menu.querySelectorAll('.c2f-menu-item') : [];
                Array.prototype.forEach.call(items, function (it) {
                    var txt = normalizarTexto(it.textContent);
                    it.style.display = (!term || txt.indexOf(term) !== -1) ? '' : 'none';
                });
                // Oculta o cabeçalho de cada grupo sem itens visíveis.
                var headers = menu ? menu.querySelectorAll('.c2f-group-header') : [];
                Array.prototype.forEach.call(headers, function (hd) {
                    var visible = false;
                    var n = hd.nextElementSibling;
                    while (n && !(n.classList && n.classList.contains('c2f-group-header'))) {
                        if (n.classList && n.classList.contains('c2f-menu-item') && n.style.display !== 'none') { visible = true; break; }
                        n = n.nextElementSibling;
                    }
                    hd.style.display = visible ? '' : 'none';
                });
                pushHeight(); // a altura do dropdown mudou → reajusta o iframe.
            });

            // Navegacao por teclado entre os resultados visiveis. Como os resultados sao links,
            // mover o foco real tambem preserva o Enter nativo para abrir o modulo.
            if (dropdown) {
                dropdown.addEventListener('keydown', function (e) {
                    var key = e.key || '';
                    if (key !== 'ArrowDown' && key !== 'ArrowUp') return;

                    var links = moduleLinksVisiveis();
                    if (e.target === filterInput) {
                        if (key === 'ArrowDown' && links.length) {
                            e.preventDefault();
                            links[0].focus();
                        }
                        return;
                    }

                    var index = links.indexOf(e.target);
                    if (index === -1) return;

                    e.preventDefault();
                    if (key === 'ArrowDown' && index < links.length - 1) {
                        links[index + 1].focus();
                    } else if (key === 'ArrowUp') {
                        if (index > 0) links[index - 1].focus();
                        else filterInput.focus();
                    }
                });
            }
        }

        // ===== Hover-intent unificado dos dropdowns (menu de módulos + Página + Usuário).
        //
        // As caixas vivem DENTRO deste iframe (30px). Ao abrir, o iframe precisa crescer para caber a
        // caixa — senão ela fica RECORTADA e, ao mover o mouse do trigger (30px) para a caixa, o
        // ponteiro "cai" fora do iframe e o `:hover` do CSS se perde → a caixa some (agravado após
        // redimensionar a janela, pois o crescimento assíncrono via postMessage perde a corrida).
        //
        // Correção: (1) a visibilidade da caixa é FORÇADA por JS (`FORCE_OPEN`), não só pelo `:hover`,
        // e a altura é medida com a caixa já visível (offsetHeight confiável); (2) o fechamento é
        // ADIADO (hover-intent) e cancelável — o mouse tem tempo de alcançar a caixa enquanto o iframe
        // cresce, e ao entrar nela (mouseenter do próprio group, que a contém) o timer é cancelado.
        // REQ-369: clamping horizontal da caixa aberta. No iPhone a caixa de "Página" (ancorada à direita do
        // botão, 256 px) saía pela borda esquerda. Mede com a caixa já visível e desloca por `translateX` o
        // necessário para ficar entre MARGEM_VIEWPORT px de cada borda (a esquerda prevalece se não couber;
        // o CSS do template limita a largura a `100vw - 16px`).
        var MARGEM_VIEWPORT = 8;
        function larguraViewport() {
            var a = window.innerWidth || 0;
            var b = document.documentElement ? (document.documentElement.clientWidth || 0) : 0;
            return a && b ? Math.min(a, b) : (a || b);
        }
        function conterNaViewport(menuEl) {
            if (!menuEl || !menuEl.style || typeof menuEl.getBoundingClientRect !== 'function') { return 0; }
            menuEl.style.transform = '';
            var largura = larguraViewport();
            if (!largura) { return 0; }
            var r = menuEl.getBoundingClientRect();
            if (!r || !r.width) { return 0; }
            var desloc = 0;
            if (r.right > largura - MARGEM_VIEWPORT) { desloc = (largura - MARGEM_VIEWPORT) - r.right; }
            if (r.left + desloc < MARGEM_VIEWPORT) { desloc = MARGEM_VIEWPORT - r.left; }
            desloc = Math.round(desloc);
            if (desloc) { menuEl.style.transform = 'translateX(' + desloc + 'px)'; }
            return desloc;
        }

        function openDropdownMenu(menuEl) {
            if (closeTimer) { clearTimeout(closeTimer); closeTimer = null; }
            if (openDropdown && openDropdown !== menuEl) { openDropdown.classList.remove(FORCE_OPEN); }
            openDropdown = menuEl;
            fecharMenusMais(null); // REQ-363: um único menu aberto por vez.
            menuEl.classList.add(FORCE_OPEN); // visível ANTES de medir → offsetHeight correto.
            conterNaViewport(menuEl); // REQ-369: dentro da viewport com 8 px de margem.
            pushHeight();
        }

        function scheduleCloseDropdown(menuEl) {
            if (closeTimer) { clearTimeout(closeTimer); }
            closeTimer = setTimeout(function () {
                closeTimer = null;
                menuEl.classList.remove(FORCE_OPEN);
                if (openDropdown === menuEl) { openDropdown = null; pushHeight(); }
            }, 220);
        }

        function registerHoverDropdown(groupEl, menuEl) {
            if (!groupEl || !menuEl) { return; }
            // O group CONTÉM a caixa (descendente): mover o trigger→caixa não dispara mouseleave
            // enquanto a caixa estiver visível dentro do iframe já crescido.
            groupEl.addEventListener('mouseenter', function () { openDropdownMenu(menuEl); });
            groupEl.addEventListener('mouseleave', function () { scheduleCloseDropdown(menuEl); });
        }

        var pageDD = document.getElementById('c2f-page-dropdown');
        var userDD = document.getElementById('c2f-user-dropdown');
        registerHoverDropdown(menu, dropdown); // menu de módulos (dropdown = <ul> interno)
        registerHoverDropdown(pageDD, pageDD ? pageDD.querySelector('.c2f-dropdown-menu') : null);
        registerHoverDropdown(userDD, userDD ? userDD.querySelector('.c2f-dropdown-menu') : null);

        // ===== REQ-364: avatar do usuário (foto ou Gravatar com d=404). Imagem que falhar sai em
        //       silêncio e o ícone SVG de pessoa, que fica por baixo, reaparece. Sem `onerror` inline.
        function vigiarAvatar(img) {
            if (!img || img.getAttribute('data-c2f-avatar-vigiado')) { return; }
            img.setAttribute('data-c2f-avatar-vigiado', '1');
            function falhou() { if (img.parentNode) { img.parentNode.removeChild(img); } }
            img.addEventListener('error', falhou);
            if (img.complete && img.naturalWidth === 0 && img.getAttribute('src')) { falhou(); }
        }
        Array.prototype.forEach.call(document.querySelectorAll('[data-c2f-avatar] [data-c2f-avatar-img]'), vigiarAvatar);

        // ===== REQ-369: Logo Ícone da marca. Marcador `@[[pagina#logo-icone-url]]@` não trocado (src vazio ou
        //       cru) ou imagem que falhar caem uma única vez no ícone padrão (`data-c2f-logo-fallback`).
        function logoIconeFallback(img) {
            if (!img || img.getAttribute('data-c2f-logo-vigiado')) { return; }
            img.setAttribute('data-c2f-logo-vigiado', '1');
            var reserva = img.getAttribute('data-c2f-logo-fallback') || '';
            function marcadorCru(url) { return !url || url.indexOf('@[[') !== -1 || url.indexOf('#logo-icone') !== -1; }
            function usarReserva() {
                img.removeEventListener('error', usarReserva);
                if (!marcadorCru(reserva) && img.getAttribute('src') !== reserva) { img.setAttribute('src', reserva); }
            }
            img.addEventListener('error', usarReserva);
            var atual = img.getAttribute('src');
            // SVG só com viewBox tem naturalWidth 0 mesmo carregado (Firefox, em cache): não conta como falha.
            if (marcadorCru(atual) || (img.complete && img.naturalWidth === 0 && !/\.svg(?:[?#]|$)/i.test(atual))) { usarReserva(); }
        }
        Array.prototype.forEach.call(document.querySelectorAll('img[data-c2f-logo-icone]'), logoIconeFallback);

        // Mesma regra do host (`admin-topbar.js`): só a própria origem ou o Gravatar oficial.
        function avatarUrlPermitida(url) {
            if (!url || typeof url !== 'string') { return false; }
            try {
                var alvo = new URL(url, window.location.href);
                if (alvo.origin === origin) { return true; }
                return alvo.protocol === 'https:' && alvo.host === 'www.gravatar.com' && alvo.pathname.indexOf('/avatar/') === 0;
            } catch (e) { return false; }
        }

        // Aplica no botão, no cabeçalho do dropdown e nas cópias do menu "•••" (todo `[data-c2f-avatar]`).
        function aplicarAvatar(url, origemAvatar) {
            var permitida = avatarUrlPermitida(url);
            Array.prototype.forEach.call(document.querySelectorAll('[data-c2f-avatar]'), function (conteiner) {
                var atual = conteiner.querySelector('[data-c2f-avatar-img]');
                if (!permitida) {
                    if (atual && atual.parentNode) { atual.parentNode.removeChild(atual); }
                    return;
                }
                if (atual && atual.getAttribute('src') === url) { return; }
                var img = document.createElement('img');
                img.setAttribute('alt', '');
                img.setAttribute('data-c2f-avatar-img', '');
                img.setAttribute('data-avatar-origem', origemAvatar === 'gravatar' ? 'gravatar' : 'arquivo');
                img.setAttribute('referrerpolicy', 'no-referrer');
                img.setAttribute('decoding', 'async');
                img.className = 'absolute inset-0 w-full h-full rounded-full object-cover';
                vigiarAvatar(img);
                img.setAttribute('src', url);
                if (atual && atual.parentNode) { atual.parentNode.replaceChild(img, atual); } else { conteiner.appendChild(img); }
            });
        }

        window.addEventListener('message', function (ev) {
            if (ev.origin !== origin || ev.source !== window.parent) { return; }
            var data = ev.data;
            if (!data || typeof data !== 'object' || data.type !== 'c2f-toolbar:avatar') { return; }
            aplicarAvatar(typeof data.url === 'string' ? data.url : '', data.origem);
        });

        // ===== REQ-363: overflow automático das duas barras (principal 30px e edição 44px).
        //
        // Inspirado no seletor compacto das abas UI 3.0 (`data-c2f-abas` em controles.js), mas guiado
        // pela LARGURA REAL e não por breakpoint: a cada mudança de tamanho a barra volta ao estado
        // completo e, enquanto `scrollWidth > clientWidth`, aplica em ordem (1) os passos de compactação
        // `[data-c2f-tb-compactar="N"]` (esconde rótulos; `[data-c2f-tb-expandir="N"]` mostra a versão
        // curta) e (2) recolhe os `[data-c2f-tb-recolhivel]` de menor `data-c2f-tb-prioridade` (empate:
        // o mais à direita) para o menu "•••". Tudo acontece no mesmo quadro, sem piscar. Os itens do
        // menu são PROXIES: o clique chama `.click()` no controle original (oculto), então os mesmos
        // handlers e os mesmos postMessage `c2f-toolbar:*` continuam valendo; as coordenadas vêm do
        // botão "•••" (ver rectDe), pois o original oculto mede 0x0.
        var barrasOverflow = [];

        function paraLista(colecao) { return Array.prototype.slice.call(colecao || []); }

        function rotuloDe(el) {
            return (el.getAttribute('data-c2f-tb-rotulo') || el.getAttribute('title') || el.textContent || '').trim();
        }

        function textoAcao(acao) {
            var span = acao.querySelector('span');
            return ((span ? span.textContent : acao.textContent) || '').trim();
        }

        function criarOverflow(bar) {
            var wrap = bar.querySelector('[data-c2f-tb-mais]');
            var botao = wrap ? wrap.querySelector('[data-c2f-tb-mais-botao]') : null;
            var menuEl = wrap ? wrap.querySelector('[data-c2f-tb-mais-menu]') : null;
            if (!wrap || !botao || !menuEl) { return null; }
            var contagem = wrap.querySelector('[data-c2f-tb-mais-contagem]');
            var api = { bar: bar, botao: botao, menu: menuEl, recolhidos: [], aberto: false };

            function cabe() { return bar.scrollWidth <= bar.clientWidth; }

            function passos() {
                var vistos = {};
                paraLista(bar.querySelectorAll('[data-c2f-tb-compactar]')).forEach(function (el) {
                    vistos[el.getAttribute('data-c2f-tb-compactar')] = true;
                });
                return Object.keys(vistos).sort(function (a, b) { return parseFloat(a) - parseFloat(b); });
            }

            function aplicarPasso(n) {
                paraLista(bar.querySelectorAll('[data-c2f-tb-compactar="' + n + '"]')).forEach(function (el) {
                    el.setAttribute('data-c2f-tb-compactado', '');
                });
                paraLista(bar.querySelectorAll('[data-c2f-tb-expandir="' + n + '"]')).forEach(function (el) {
                    el.setAttribute('data-c2f-tb-expandido', '');
                });
            }

            function limpar() {
                paraLista(bar.querySelectorAll('[data-c2f-tb-compactado]')).forEach(function (el) { el.removeAttribute('data-c2f-tb-compactado'); });
                paraLista(bar.querySelectorAll('[data-c2f-tb-expandido]')).forEach(function (el) { el.removeAttribute('data-c2f-tb-expandido'); });
                paraLista(bar.querySelectorAll('[data-c2f-tb-recolhido]')).forEach(function (el) { el.removeAttribute('data-c2f-tb-recolhido'); });
                wrap.hidden = true;
            }

            function ordemRecolhimento() {
                var itens = paraLista(bar.querySelectorAll('[data-c2f-tb-recolhivel]'));
                return itens.map(function (el, i) {
                    var p = parseFloat(el.getAttribute('data-c2f-tb-prioridade'));
                    return { el: el, i: i, p: isNaN(p) ? 50 : p };
                }).sort(function (a, b) { return (a.p - b.p) || (b.i - a.i); });
            }

            function ativoNaoPadrao(el) {
                var alvos = [el].concat(paraLista(el.querySelectorAll('.active')));
                return alvos.some(function (a) { return a.classList.contains('active') && !a.hasAttribute('data-c2f-tb-padrao'); });
            }

            function atualizarGatilho() {
                var n = api.recolhidos.length;
                if (contagem) { contagem.textContent = n ? String(n) : ''; }
                if (api.recolhidos.some(ativoNaoPadrao)) { botao.setAttribute('data-c2f-tb-ativo', ''); }
                else { botao.removeAttribute('data-c2f-tb-ativo'); }
            }

            function criarProxy(orig, texto) {
                var href = orig.tagName === 'A' ? orig.getAttribute('href') : null;
                var p = document.createElement(href ? 'a' : 'button');
                if (href) {
                    p.setAttribute('href', href);
                    if (orig.getAttribute('target')) { p.setAttribute('target', orig.getAttribute('target')); }
                } else {
                    p.setAttribute('type', 'button');
                }
                p.className = 'c2f-tb-mais-item';
                p.setAttribute('tabindex', '-1');
                if (orig.classList.contains('screenPagina')) {
                    p.setAttribute('role', 'menuitemradio');
                    p.setAttribute('aria-checked', orig.classList.contains('active') ? 'true' : 'false');
                } else {
                    p.setAttribute('role', 'menuitem');
                }
                var svg = orig.querySelector('svg');
                if (svg) {
                    var icone = svg.cloneNode(true);
                    icone.setAttribute('aria-hidden', 'true');
                    p.appendChild(icone);
                }
                var span = document.createElement('span');
                span.textContent = texto;
                p.appendChild(span);
                p.addEventListener('click', function (e) {
                    fechar(false);
                    if (href) { return; } // navegação nativa do link (target _parent preservado).
                    e.preventDefault();
                    orig.click();
                    atualizarGatilho();
                });
                return p;
            }

            function montarMenu() {
                menuEl.innerHTML = '';
                api.recolhidos.forEach(function (item) {
                    var caixa = item.querySelector('.c2f-dropdown-menu');
                    if (!caixa) { menuEl.appendChild(criarProxy(item, rotuloDe(item))); return; }
                    // Dropdown inteiro recolhido (Página/Usuário): cabeçalho + cada ação da caixa.
                    var grupo = document.createElement('div');
                    grupo.className = 'c2f-tb-mais-grupo';
                    grupo.setAttribute('role', 'presentation');
                    grupo.textContent = rotuloDe(item);
                    // REQ-364: o grupo "Usuário" leva uma cópia do avatar (também atualizada por aplicarAvatar).
                    var avatarOrig = item.querySelector('[data-c2f-avatar]');
                    if (avatarOrig) {
                        var avatarCopia = avatarOrig.cloneNode(true);
                        avatarCopia.setAttribute('aria-hidden', 'true');
                        avatarCopia.style.marginRight = '6px';
                        avatarCopia.style.verticalAlign = 'middle';
                        // Sem os espaços de indentação do template: o texto do grupo continua só o rótulo.
                        (function limparEspacos(no) {
                            paraLista(no.childNodes).forEach(function (filho) {
                                if (filho.nodeType === 3 && !filho.nodeValue.trim()) { no.removeChild(filho); }
                                else if (filho.nodeType === 1) { limparEspacos(filho); }
                            });
                        })(avatarCopia);
                        paraLista(avatarCopia.querySelectorAll('[data-c2f-avatar-img]')).forEach(function (img) {
                            img.removeAttribute('data-c2f-avatar-vigiado');
                            vigiarAvatar(img);
                        });
                        grupo.insertBefore(avatarCopia, grupo.firstChild);
                    }
                    menuEl.appendChild(grupo);
                    paraLista(caixa.querySelectorAll('a[href], button')).forEach(function (acao) {
                        menuEl.appendChild(criarProxy(acao, textoAcao(acao)));
                    });
                });
            }

            function posicionar() {
                // Ancorado à direita do "•••"; se vazar à esquerda, encosta na borda (sem scroll lateral).
                menuEl.style.left = '';
                menuEl.style.right = '';
                var r = menuEl.getBoundingClientRect();
                if (r.left < 4) {
                    var w = wrap.getBoundingClientRect();
                    menuEl.style.right = 'auto';
                    menuEl.style.left = (4 - w.left) + 'px';
                }
            }

            function itensMenu() { return paraLista(menuEl.querySelectorAll('.c2f-tb-mais-item')); }

            function abrir(porTeclado) {
                if (!api.recolhidos.length) { return; }
                closeDropdowns();
                montarMenu();
                menuEl.hidden = false;
                api.aberto = true;
                botao.setAttribute('aria-expanded', 'true');
                posicionar();
                conterNaViewport(menuEl); // REQ-369: mesma margem de 8 px dos dropdowns.
                menuMaisAberto = menuEl;
                pushHeight();
                if (porTeclado) { var itens = itensMenu(); if (itens[0]) { itens[0].focus(); } }
            }

            function fechar(devolverFoco) {
                if (!api.aberto) { return; }
                api.aberto = false;
                menuEl.hidden = true;
                botao.setAttribute('aria-expanded', 'false');
                if (menuMaisAberto === menuEl) { menuMaisAberto = null; }
                pushHeight();
                if (devolverFoco) { botao.focus(); }
            }

            function recalcular() {
                if (!bar.isConnected) { return; }
                var estavaAberto = api.aberto;
                if (estavaAberto) { menuEl.hidden = true; } // não interfere na medição.
                limpar();
                api.recolhidos = [];
                if (bar.clientWidth > 0) {
                    var ps = passos();
                    for (var i = 0; i < ps.length && !cabe(); i++) { aplicarPasso(ps[i]); }
                    if (!cabe()) {
                        wrap.hidden = false; // o "•••" ocupa espaço: entra na conta antes de recolher.
                        var ordem = ordemRecolhimento();
                        for (var j = 0; j < ordem.length && !cabe(); j++) {
                            ordem[j].el.setAttribute('data-c2f-tb-recolhido', '');
                            api.recolhidos.push(ordem[j].el);
                        }
                        // O menu lista na ordem visual da barra.
                        var todos = paraLista(bar.querySelectorAll('[data-c2f-tb-recolhivel]'));
                        api.recolhidos.sort(function (a, b) { return todos.indexOf(a) - todos.indexOf(b); });
                    }
                }
                atualizarGatilho();
                if (estavaAberto) {
                    if (api.recolhidos.length) { montarMenu(); menuEl.hidden = false; posicionar(); pushHeight(); }
                    else { fechar(false); }
                }
            }

            botao.addEventListener('click', function (e) {
                if (api.aberto) { fechar(false); } else { abrir(e.detail === 0); }
            });
            document.addEventListener('click', function (e) {
                if (api.aberto && bar.isConnected && !wrap.contains(e.target)) { fechar(false); }
            });
            document.addEventListener('keydown', function (e) {
                if (!api.aberto || !bar.isConnected) { return; }
                var key = e.key || '';
                if (key === 'Escape' || key === 'Esc') { e.preventDefault(); fechar(true); return; }
                if (key === 'Tab') { fechar(false); return; }
                if (key !== 'ArrowDown' && key !== 'ArrowUp' && key !== 'Home' && key !== 'End') { return; }
                var itens = itensMenu();
                if (!itens.length) { return; }
                e.preventDefault();
                var atual = itens.indexOf(document.activeElement);
                var prox = key === 'Home' ? 0 : key === 'End' ? itens.length - 1
                    : key === 'ArrowDown' ? (atual + 1) % itens.length
                    : (atual <= 0 ? itens.length - 1 : atual - 1);
                itens[prox].focus();
            });
            window.addEventListener('blur', function () { fechar(false); });

            api.recalcular = recalcular;
            api.abrir = abrir;
            api.fechar = fechar;
            api.atualizarGatilho = atualizarGatilho;
            return api;
        }

        function recalcularOverflow() {
            (barrasOverflow || []).forEach(function (b) { b.recalcular(); });
        }

        function fecharMenusMais(exceto) {
            (barrasOverflow || []).forEach(function (b) { if (b !== exceto) { b.fechar(false); } });
        }

        // Coordenadas para os painéis do host: controle recolhido mede 0x0 → usa o "•••" da barra dele.
        function rectDe(el) {
            if (el && el.closest && el.closest('[data-c2f-tb-recolhido]')) {
                var bar = el.closest('[data-c2f-tb-overflow]');
                var b = bar ? bar.querySelector('[data-c2f-tb-mais-botao]') : null;
                if (b) { return b.getBoundingClientRect(); }
            }
            return el.getBoundingClientRect();
        }

        paraLista(root.querySelectorAll('[data-c2f-tb-overflow]')).forEach(function (bar) {
            var o = criarOverflow(bar);
            if (o) { barrasOverflow.push(o); }
        });
        // Abrir um "•••" fecha o da outra barra: abrir() chama closeDropdowns() → fecharMenusMais().
        // Clique num controle original (ex.: modo de tela) atualiza o indicador de estado ativo.
        Array.prototype.forEach.call(screenBtns, function (btn) {
            btn.addEventListener('click', function () { barrasOverflow.forEach(function (b) { b.atualizarGatilho(); }); });
        });

        if (typeof window.ResizeObserver === 'function') {
            var resizeObserver = new window.ResizeObserver(pushHeight);
            resizeObserver.observe(root, { box: 'border-box' });
            if (barrasOverflow.length) {
                var observadorBarras = new window.ResizeObserver(function (entradas) {
                    if (!entradas || !entradas.length) { recalcularOverflow(); return; }
                    entradas.forEach(function (en) {
                        barrasOverflow.forEach(function (b) { if (b.bar === en.target) { b.recalcular(); } });
                    });
                });
                barrasOverflow.forEach(function (b) { observadorBarras.observe(b.bar); });
            }
        }
        window.addEventListener('resize', function () {
            recalcularOverflow();
            if (openDropdown) { conterNaViewport(openDropdown); } // REQ-369: girar o celular reposiciona a caixa.
            if (menuMaisAberto) { conterNaViewport(menuMaisAberto); }
            pushHeight();
        });
        recalcularOverflow();
        // Fonte web carregada depois da 1ª medição muda as larguras: mede de novo uma vez.
        if (document.fonts && document.fonts.ready && typeof document.fonts.ready.then === 'function') {
            document.fonts.ready.then(function () { recalcularOverflow(); pushHeight(); });
        }
        pushHeight();
        window.c2fSiteToolbarOverflow = { barras: barrasOverflow, recalcular: recalcularOverflow, fechar: fecharMenusMais };

        // Reentrada automática no modo de edição após restaurar um backup (BATCH-085). O roteador
        // sinaliza `gestor.siteToolbarBackupRestaurado` na página HOSPEDEIRA (same-origin → acessível
        // por window.parent). Entramos em edição já com o conteúdo do backup renderizado pelo backend.
        try {
            if (window.parent && window.parent.gestor && window.parent.gestor.siteToolbarBackupRestaurado && !editOn) {
                setEdit(true);
            }
        } catch (e) { /* acesso ao parent indisponível → ignora */ }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initToolbar, { once: true });
    } else {
        initToolbar();
    }
})();
