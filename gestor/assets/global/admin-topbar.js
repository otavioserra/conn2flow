/** REQ-228 / REQ-232 / REQ-233: native disclosures, account shortcuts, drag-and-drop reorder and content width control. */
(function () {
    'use strict';

    /**
     * REQ-364: avatar do usuário. Todo contêiner `[data-c2f-avatar]` guarda o ícone `user` e, por cima, um
     * <img data-c2f-avatar-img> opcional. Imagem que falha (arquivo removido, rede) é retirada
     * em silêncio e o ícone reaparece. `c2fAvatar.atualizar({url, origem})` reflete a troca em todos os
     * contêineres da página (Topbar, cabeçalho do menu do usuário e a prévia do /perfil-usuario/) e avisa
     * com o evento `c2f:avatar-atualizado`.
     */
    function vigiarAvatar(img) {
        if (!img || img.dataset.c2fAvatarVigiado) return;
        img.dataset.c2fAvatarVigiado = '1';
        function falhou() { if (img.parentNode) img.parentNode.removeChild(img); }
        img.addEventListener('error', falhou);
        if (img.complete && img.naturalWidth === 0 && img.getAttribute('src')) falhou();
    }
    // Só a própria origem (arquivo local) ou o Gravatar oficial; qualquer outro endereço é ignorado.
    function avatarUrlPermitida(url) {
        if (!url) return false;
        try {
            var alvo = new URL(url, window.location.href);
            if (alvo.origin === window.location.origin) return true;
            return alvo.protocol === 'https:' && alvo.host === 'www.gravatar.com' && alvo.pathname.indexOf('/avatar/') === 0;
        } catch (e) { return false; }
    }
    function aplicarAvatar(conteiner, avatar) {
        if (!conteiner) return;
        var atual = conteiner.querySelector('[data-c2f-avatar-img]');
        var url = avatar && typeof avatar.url === 'string' ? avatar.url : '';
        if (!avatarUrlPermitida(url)) {
            if (atual) atual.parentNode.removeChild(atual);
            return;
        }
        if (atual && atual.getAttribute('src') === url) return;
        var img = document.createElement('img');
        img.setAttribute('alt', '');
        img.setAttribute('data-c2f-avatar-img', '');
        img.setAttribute('data-avatar-origem', avatar.origem === 'gravatar' ? 'gravatar' : 'arquivo');
        img.setAttribute('referrerpolicy', 'no-referrer');
        img.setAttribute('decoding', 'async');
        img.className = 'absolute inset-0 size-full rounded-full object-cover';
        vigiarAvatar(img);
        img.src = url;
        if (atual) atual.parentNode.replaceChild(img, atual); else conteiner.appendChild(img);
    }
    function atualizarAvatar(avatar) {
        Array.prototype.forEach.call(document.querySelectorAll('[data-c2f-avatar]'), function (conteiner) {
            aplicarAvatar(conteiner, avatar);
        });
        try { document.dispatchEvent(new CustomEvent('c2f:avatar-atualizado', { detail: avatar || null })); } catch (e) { /* navegador antigo */ }
    }
    function iniciarAvatares() {
        Array.prototype.forEach.call(document.querySelectorAll('[data-c2f-avatar] [data-c2f-avatar-img]'), vigiarAvatar);
    }
    window.c2fAvatar = { aplicar: aplicarAvatar, atualizar: atualizarAvatar, vigiar: vigiarAvatar, iniciar: iniciarAvatares };

    /**
     * REQ-369: Logo Ícone da topbar no celular. Se o marcador `@[[pagina#logo-icone-url]]@` não foi trocado
     * (contexto sem o marcador ou src vazio) ou a imagem falhar, cai uma única vez no ícone padrão do Core
     * (`data-c2f-logo-fallback`). Sem `onerror` inline (CSP).
     */
    function logoIconeFallback(img) {
        if (!img || img.dataset.c2fLogoVigiado) return;
        img.dataset.c2fLogoVigiado = '1';
        var reserva = img.getAttribute('data-c2f-logo-fallback') || '';
        function marcadorCru(url) { return !url || url.indexOf('@[[') !== -1 || url.indexOf('#logo-icone') !== -1; }
        function usarReserva() {
            img.removeEventListener('error', usarReserva);
            if (!marcadorCru(reserva) && img.getAttribute('src') !== reserva) img.setAttribute('src', reserva);
        }
        img.addEventListener('error', usarReserva);
        var atual = img.getAttribute('src');
        // SVG só com viewBox tem naturalWidth 0 mesmo carregado (Firefox, em cache): não conta como falha.
        if (marcadorCru(atual) || (img.complete && img.naturalWidth === 0 && !/\.svg(?:[?#]|$)/i.test(atual))) usarReserva();
    }
    function iniciarLogoIcone() {
        Array.prototype.forEach.call(document.querySelectorAll('img[data-c2f-logo-icone]'), logoIconeFallback);
    }

    /**
     * REQ-373: aparência do painel, uma lógica só para o menu da conta e para /perfil-usuario/#personalizacoes.
     * Os temas já estão na página: trocar é mudar `data-c2f-appearance` no <html>. No máximo uma gravação em voo;
     * das escolhas feitas nesse meio-tempo só a última é enviada. Em erro volta ao último valor confirmado.
     * `assinar(fn)` recebe `({confirmada, desejada, previa, gravando, emergencia}, aviso)`; `aviso` é `{tipo: 'salva'|'erro', origem}`.
     * REQ-427: aberta pelo endereço de emergência, a página mostra o Original (`emergencia`) e a escolha gravada vem em
     * `data-c2f-aparencia-salva`. Ela só é regravada se a pessoa escolher outro tema; escolhê-la de novo apenas a mostra.
     */
    window.c2fAparencia = (function () {
        var CHAVE = 'admin_appearance';
        var confirmada = null, desejada = null, previa = null, emergencia = null;
        var emVoo = null, fila = null, emitindo = false;
        var assinantes = [];
        var envios = {
            topbar: function (id) {
                return { url: window.location.pathname, campos: { ajax: 'sim', opcao: window.gestor.moduloOpcao || '', ajaxOpcao: 'admin-topbar-aparencia', aparencia: id } };
            },
            perfil: function (id) {
                return { url: window.location.href, campos: { ajax: 'sim', ajaxOpcao: 'preferencia-salvar', chave: CHAVE, valor: id } };
            }
        };
        function estado() {
            var original = emVoo ? null : emergencia;
            return { confirmada: confirmada, desejada: desejada, previa: previa || original, gravando: !!emVoo, emergencia: original };
        }
        function refletir(aviso) {
            document.documentElement.setAttribute('data-c2f-appearance', estado().previa || desejada);
            assinantes.forEach(function (fn) { fn(estado(), aviso || null); });
        }
        /** A escolha nova está gravada: recarregar a página não pode voltar ao Original. */
        function encerrarEmergencia() {
            if (emergencia === null) return;
            emergencia = null;
            var url = new URL(window.location.href);
            url.searchParams.delete('aparencia-emergencia');
            window.history.replaceState(window.history.state, '', url.href);
        }
        async function postar(pedido) {
            var envio = envios[pedido.origem](pedido.id);
            var token = document.querySelector('meta[name=csrf-token]');
            var response = await fetch(envio.url, {
                method: 'POST', credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
                    'X-CSRF-Token': window.gestor.csrfToken || (token ? token.content : '')
                }, body: new URLSearchParams(envio.campos).toString()
            });
            if (response.status === 401) window.location.assign(window.gestor.raiz + 'signin/');
            if (!response.ok) throw new Error('HTTP ' + response.status);
            var json = await response.json();
            if ((json.data ? json.data.aparencia : json.valor) !== pedido.id) throw new Error(json.message);
        }
        async function enviarFila() {
            var pedido = fila, gravou = true;
            fila = null;
            emVoo = pedido;
            refletir();
            try { await postar(pedido); } catch (error) { gravou = false; }
            emVoo = null;
            if (gravou) {
                confirmada = pedido.id;
                encerrarEmergencia();
                emitindo = true;
                try { document.dispatchEvent(new CustomEvent('c2f:preferencia-atualizada', { detail: { chave: CHAVE, valor: confirmada, origem: pedido.origem } })); } finally { emitindo = false; }
            }
            if (fila && (!gravou || fila.id !== confirmada)) { enviarFila(); return; }
            var origem = fila ? fila.origem : pedido.origem;
            fila = null;
            desejada = confirmada;
            if (previa === desejada) previa = null;
            refletir({ tipo: gravou ? 'salva' : 'erro', origem: origem });
        }
        function cancelarPrevia() {
            if (previa === null) return false;
            previa = null;
            refletir();
            return true;
        }
        // Página guardada pelo navegador (voltar/avançar) não reaparece em prévia.
        window.addEventListener('pagehide', cancelarPrevia);
        document.addEventListener('c2f:preferencia-atualizada', function (event) {
            var detalhe = event.detail || {};
            if (emitindo || confirmada === null || detalhe.chave !== CHAVE) return;
            confirmada = String(detalhe.valor);
            encerrarEmergencia();
            if (!emVoo) { desejada = confirmada; previa = null; }
            refletir();
        });
        return {
            iniciar: function (atual) {
                if (confirmada === null) {
                    var salva = document.documentElement.getAttribute('data-c2f-aparencia-salva');
                    confirmada = desejada = salva || atual;
                    if (salva && salva !== atual) emergencia = atual;
                }
                return estado();
            },
            assinar: function (fn) { assinantes.push(fn); },
            prever: function (id) { previa = id === (emergencia || desejada) ? null : id; refletir(); },
            cancelarPrevia: cancelarPrevia,
            gravar: function (id, origem) {
                previa = null;
                if (id === desejada) { emergencia = null; refletir(); return; }
                desejada = id;
                fila = { id: id, origem: origem };
                if (emVoo) refletir(); else enviarFila();
            }
        };
    })();

    function iniciar() {
        iniciarAvatares();
        iniciarLogoIcone();
        var bar = document.querySelector('[data-admin-topbar]');
        if (!bar || !window.gestor || bar.dataset.topbarReady) return;
        var state = JSON.parse(bar.getAttribute('data-topbar-state'));
        bar.dataset.topbarReady = '1';
        var dialog = document.getElementById('topbar-customize');
        var status = bar.querySelector('[data-topbar-status]');
        var errorNotice = bar.querySelector('[data-topbar-error]');
        var dialogStatus = dialog.querySelector('[data-topbar-dialog-status]');
        var favoriteOrder = dialog.querySelector('[data-topbar-favorite-order]');
        var current = bar.querySelector('[data-topbar-current]');
        var busy = false;
        var opener = null;
        var toggles = Array.from(bar.querySelectorAll('[data-topbar-toggle]'));
        function icons() {
            if (window.lucide) window.lucide.createIcons();
            var links = Array.from(document.querySelectorAll('[data-admin-sidebar] [data-menu-item]'));
            var matching = links.filter(function (link) { return location.pathname.indexOf(new URL(link.href).pathname) === 0; })
                .sort(function (a, b) { return new URL(b.href).pathname.length - new URL(a.href).pathname.length; });
            if (matching.length) {
                matching[0].setAttribute('aria-current', 'page');
                var title = document.querySelector('[data-admin-main] h1');
                var icon = matching[0].querySelector('svg');
                if (title && icon && !title.querySelector('svg, [data-lucide]')) {
                    title.prepend(icon.cloneNode(true));
                }
            }
        }
        function closeAll(focus) {
            toggles.forEach(function (button) {
                if (button.getAttribute('aria-expanded') === 'true') {
                    document.getElementById(button.getAttribute('aria-controls')).hidden = true;
                    button.setAttribute('aria-expanded', 'false');
                    if (focus) button.focus();
                }
            });
        }
        toggles.forEach(function (button) {
            var panel = document.getElementById(button.getAttribute('aria-controls'));
            function open() {
                closeAll(false);
                panel.hidden = false;
                button.setAttribute('aria-expanded', 'true');
            }
            button.addEventListener('click', function () {
                if (!panel.hidden) closeAll(false); else open();
            });
            button.addEventListener('keydown', function (event) {
                if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                    event.preventDefault(); open();
                    // REQ-366 §2.3.1: o select UI 3.0 recebe foco pelo gatilho (combobox); o nativo fica fora do Tab.
                    var items = panel.querySelectorAll('a:not([hidden]), button:not([hidden]), [role="combobox"], select:not(.c2fc-nativo)');
                    if (items.length) items[event.key === 'ArrowUp' ? items.length - 1 : 0].focus();
                }
            });
            panel.addEventListener('keydown', function (event) {
                // Setas dentro do select (nativo ou UI 3.0) navegam pelas opções, não pelo menu.
                if (event.target.tagName === 'SELECT' || (event.target.closest && event.target.closest('.c2fc-select'))) return;
                var items = Array.from(panel.querySelectorAll('a, button, [role="combobox"], select:not(.c2fc-nativo)')).filter(function (item) {
                    return !item.hidden && !item.disabled && item.getClientRects().length;
                });
                if (['ArrowDown', 'ArrowUp', 'Home', 'End'].indexOf(event.key) === -1 || !items.length) return;
                event.preventDefault();
                var index = items.indexOf(document.activeElement);
                if (event.key === 'Home') index = 0;
                else if (event.key === 'End') index = items.length - 1;
                else index = (index + (event.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length;
                items[index].focus();
            });
        });
        document.addEventListener('click', function (event) {
            // A lista do select UI 3.0 pode redesenhar a opção clicada antes deste ouvinte: nó já fora do
            // documento não é "clique fora" e não fecha o menu do usuário.
            if (!event.target.isConnected) return;
            if (!event.target.closest('[data-topbar-disclosure]')) closeAll(false);
        });
        document.addEventListener('focusin', function (event) {
            if (!event.target.closest('[data-topbar-disclosure]')) closeAll(false);
        });
        var distributedFrame = document.querySelector('iframe[data-c2f-md-central]');
        if (distributedFrame) {
            window.addEventListener('blur', function () {
                // Some browsers update activeElement after dispatching blur.
                setTimeout(function () {
                    if (document.activeElement === distributedFrame) closeAll(false);
                }, 0);
            });
            var centralUrl = distributedFrame.dataset.c2fMdCentral;
            var centralOrigin = URL.canParse(centralUrl) ? new URL(centralUrl).origin : 'null';
            if (centralOrigin !== 'null') {
                window.addEventListener('message', function (event) {
                    if (event.origin === centralOrigin && event.source === distributedFrame.contentWindow
                        && event.data && event.data.type === 'c2f:distributed:pointerdown') closeAll(false);
                });
            }
        }
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && toggles.some(function (button) { return button.getAttribute('aria-expanded') === 'true'; })) {
                event.preventDefault(); closeAll(true);
            }
        });
        function isFavorite(id) {
            return state.favoritos.some(function (item) { return item.id === id; });
        }
        function fill(template, item) {
            var node = bar.querySelector(template).content.firstElementChild.cloneNode(true);
            node.querySelector('span').textContent = item.nome;
            node.querySelector('[data-lucide]').setAttribute('data-lucide', item.icone);
            if (node.tagName === 'A') {
                node.href = item.url;
                node.setAttribute('aria-label', item.nome);
                node.setAttribute('data-c2f-dica', item.nome);
                node.setAttribute('data-c2f-dica-pos', 'bottom');
            }
            return node;
        }
        function renderFavoriteOrder() {
            favoriteOrder.replaceChildren();
            state.favoritos.forEach(function (item) {
                var row = document.createElement('div');
                row.className = 'flex min-w-0 items-center gap-3 rounded-lg border border-slate-200 px-3 py-2';
                row.dataset.favoriteId = item.id;
                var handle = document.createElement('button');
                handle.type = 'button';
                handle.draggable = true;
                handle.dataset.topbarDragHandle = '';
                handle.className = 'inline-flex size-8 shrink-0 cursor-grab items-center justify-center rounded text-slate-500 hover:bg-slate-100 focus-visible:ring-2 focus-visible:ring-sky-600 active:cursor-grabbing';
                handle.setAttribute('aria-label', dialog.dataset.labelReorder);
                handle.setAttribute('data-c2f-dica', dialog.dataset.labelReorder);
                handle.setAttribute('data-c2f-dica-pos', 'bottom');
                handle.innerHTML = '<i data-lucide="grip-vertical" class="size-4" aria-hidden="true"></i>';
                var icon = document.createElement('i');
                icon.setAttribute('data-lucide', item.icone);
                icon.className = 'size-4 shrink-0 text-slate-500';
                icon.setAttribute('aria-hidden', 'true');
                var name = document.createElement('span');
                name.className = 'min-w-0 flex-1 break-words text-sm text-slate-700';
                name.textContent = item.nome;
                row.append(handle, icon, name);
                favoriteOrder.appendChild(row);
            });
        }
        function render() {
            var shortcuts = bar.querySelector('[data-topbar-shortcuts]');
            var overflow = bar.querySelector('[data-topbar-overflow]');
            shortcuts.replaceChildren(); overflow.replaceChildren();
            state.favoritos.forEach(function (item, index) {
                var link = fill('[data-topbar-link-template]', item);
                link.dataset.topbarIndex = index;
                shortcuts.appendChild(link);
                var more = fill('[data-topbar-overflow-template]', item);
                more.dataset.topbarOverflowIndex = index;
                overflow.appendChild(more);
            });
            bar.querySelector('[data-topbar-empty]').hidden = state.favoritos.length !== 0;
            current.hidden = !state.atual;
            current.disabled = busy || !state.disponivel;
            current.setAttribute('aria-pressed', String(isFavorite(state.atual)));
            current.querySelector('span').textContent = isFavorite(state.atual) ? current.dataset.removeLabel : current.dataset.addLabel;
            current.setAttribute('data-c2f-dica', current.querySelector('span').textContent);
            current.setAttribute('data-c2f-dica-pos', 'bottom');
            dialog.querySelectorAll('input[type=checkbox]').forEach(function (input) {
                if (!busy) input.checked = isFavorite(input.value);
                input.disabled = busy || !state.disponivel;
            });
            renderFavoriteOrder();
            icons();
        }
        async function change(id, selected) {
            if (busy || !state.disponivel) return;
            busy = true; render();
            errorNotice.hidden = true;
            status.textContent = ''; dialogStatus.textContent = '';
            try {
                var form = new URLSearchParams({
                    ajax: 'sim', opcao: window.gestor.moduloOpcao || '',
                    ajaxOpcao: selected ? 'admin-topbar-adicionar' : 'admin-topbar-remover', paginaId: id
                });
                var token = document.querySelector('meta[name=csrf-token]');
                var response = await fetch(window.location.pathname, {
                    method: 'POST', credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
                        'X-CSRF-Token': window.gestor.csrfToken || (token ? token.content : '')
                    }, body: form.toString()
                });
                if (response.status === 401) { window.location.assign(window.gestor.raiz + 'signin/'); return; }
                if (!response.ok) throw new Error();
                var json = await response.json();
                if (json.status !== 'Ok' || !json.data || !Array.isArray(json.data.favoritos)) throw new Error();
                state.favoritos = json.data.favoritos;
                status.textContent = bar.dataset.msgSaved; dialogStatus.textContent = bar.dataset.msgSaved;
            } catch (error) {
                status.textContent = bar.dataset.msgError; dialogStatus.textContent = bar.dataset.msgError;
                errorNotice.textContent = bar.dataset.msgError; errorNotice.hidden = false;
            } finally { busy = false; render(); }
        }
        async function saveFavoriteOrder(ordered) {
            if (busy || !state.disponivel) return;
            var previous = state.favoritos;
            state.favoritos = ordered;
            busy = true; render();
            errorNotice.hidden = true;
            status.textContent = ''; dialogStatus.textContent = '';
            try {
                var form = new URLSearchParams({
                    ajax: 'sim', opcao: window.gestor.moduloOpcao || '',
                    ajaxOpcao: 'admin-topbar-ordenar', paginaIds: JSON.stringify(ordered.map(function (item) { return item.id; }))
                });
                var token = document.querySelector('meta[name=csrf-token]');
                var response = await fetch(window.location.pathname, {
                    method: 'POST', credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
                        'X-CSRF-Token': window.gestor.csrfToken || (token ? token.content : '')
                    }, body: form.toString()
                });
                if (response.status === 401) { window.location.assign(window.gestor.raiz + 'signin/'); return; }
                if (!response.ok) throw new Error();
                var json = await response.json();
                if (json.status !== 'Ok' || !json.data || !Array.isArray(json.data.favoritos)) throw new Error();
                state.favoritos = json.data.favoritos;
                status.textContent = bar.dataset.msgSaved; dialogStatus.textContent = bar.dataset.msgSaved;
            } catch (error) {
                state.favoritos = previous;
                status.textContent = bar.dataset.msgError; dialogStatus.textContent = bar.dataset.msgError;
                errorNotice.textContent = bar.dataset.msgError; errorNotice.hidden = false;
            } finally { busy = false; render(); }
        }
        current.addEventListener('click', function () { change(state.atual, !isFavorite(state.atual)); });
        var choices = dialog.querySelector('[data-topbar-choices]');
        var draggedFavoriteId = null;
        favoriteOrder.addEventListener('dragstart', function (event) {
            var handle = event.target.closest('[data-topbar-drag-handle]');
            var row = handle && handle.closest('[data-favorite-id]');
            if (!row || busy) { event.preventDefault(); return; }
            draggedFavoriteId = row.dataset.favoriteId;
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', draggedFavoriteId);
            row.classList.add('opacity-50');
        });
        favoriteOrder.addEventListener('dragover', function (event) {
            var row = event.target.closest('[data-favorite-id]');
            if (!row || !draggedFavoriteId || row.dataset.favoriteId === draggedFavoriteId) return;
            event.preventDefault();
            event.dataTransfer.dropEffect = 'move';
            row.classList.add('border-sky-500', 'bg-sky-50');
        });
        favoriteOrder.addEventListener('dragleave', function (event) {
            var row = event.target.closest('[data-favorite-id]');
            if (row && !row.contains(event.relatedTarget)) row.classList.remove('border-sky-500', 'bg-sky-50');
        });
        favoriteOrder.addEventListener('drop', function (event) {
            var row = event.target.closest('[data-favorite-id]');
            if (!row || !draggedFavoriteId) return;
            event.preventDefault();
            var from = state.favoritos.findIndex(function (item) { return item.id === draggedFavoriteId; });
            var to = state.favoritos.findIndex(function (item) { return item.id === row.dataset.favoriteId; });
            if (from !== -1 && to !== -1 && from !== to) {
                var ordered = state.favoritos.slice();
                ordered.splice(to, 0, ordered.splice(from, 1)[0]);
                saveFavoriteOrder(ordered);
            }
        });
        favoriteOrder.addEventListener('dragend', function () {
            draggedFavoriteId = null;
            favoriteOrder.querySelectorAll('[data-favorite-id]').forEach(function (row) {
                row.classList.remove('opacity-50', 'border-sky-500', 'bg-sky-50');
            });
        });
        favoriteOrder.addEventListener('keydown', function (event) {
            var handle = event.target.closest('[data-topbar-drag-handle]');
            if (!handle || (event.key !== 'ArrowUp' && event.key !== 'ArrowDown')) return;
            var row = handle.closest('[data-favorite-id]');
            var index = state.favoritos.findIndex(function (item) { return item.id === row.dataset.favoriteId; });
            var next = index + (event.key === 'ArrowUp' ? -1 : 1);
            if (next < 0 || next >= state.favoritos.length) return;
            event.preventDefault();
            var ordered = state.favoritos.slice();
            ordered.splice(next, 0, ordered.splice(index, 1)[0]);
            saveFavoriteOrder(ordered);
        });
        state.catalogo.forEach(function (item) {
            var node = fill('[data-topbar-choice-template]', item);
            var input = node.querySelector('input'); input.value = item.id;
            input.addEventListener('change', function () { change(item.id, input.checked); });
            choices.appendChild(node);
        });
        var search = dialog.querySelector('#topbar-search');
        function filter() {
            // REQ-352: busca sem acento ("config" acha "Configurações").
            var query = normalize(search.value); var count = 0;
            choices.querySelectorAll('label').forEach(function (label) {
                label.hidden = normalize(label.textContent).indexOf(query) === -1;
                if (!label.hidden) count++;
            });
            dialog.querySelector('[data-topbar-no-results]').hidden = count !== 0;
        }
        search.addEventListener('input', filter);
        bar.querySelector('[data-topbar-customize]').addEventListener('click', function () {
            opener = bar.querySelector('[data-topbar-toggle="topbar-more"]'); closeAll(false);
            search.value = ''; filter();
            dialogStatus.textContent = state.disponivel ? '' : bar.dataset.msgUnavailable;
            dialog.showModal(); search.focus();
        });
        dialog.querySelector('[data-topbar-dialog-close]').addEventListener('click', function () { dialog.close(); });
        dialog.addEventListener('click', function (event) {
            if (event.target === dialog) {
                var rect = dialog.getBoundingClientRect();
                if (event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom) dialog.close();
            }
        });
        dialog.addEventListener('close', function () { if (opener) opener.focus(); });
        var widthSelect = bar.querySelector('[data-topbar-content-width]');
        var main = document.querySelector('[data-admin-main]');
        var widthValues = { normal: '80rem', expanded: '100rem', full: 'none' };
        function applyContentWidth(value) {
            if (!widthValues[value]) value = 'normal';
            state.larguraConteudo = value;
            widthSelect.value = value;
            if (!main) return;
            main.setAttribute('data-admin-max-width', value);
            var sidebar = document.querySelector('[data-admin-sidebar]');
            var expanded = window.innerWidth <= 1024 || (sidebar && sidebar.classList.contains('-translate-x-full'));
            main.style.maxWidth = expanded ? 'none' : widthValues[value];
        }
        async function saveContentWidth(value) {
            var previous = state.larguraConteudo || 'normal';
            widthSelect.disabled = true;
            applyContentWidth(value);
            try {
                var form = new URLSearchParams({
                    ajax: 'sim', opcao: window.gestor.moduloOpcao || '',
                    ajaxOpcao: 'admin-topbar-largura', largura: value
                });
                var token = document.querySelector('meta[name=csrf-token]');
                var response = await fetch(window.location.pathname, {
                    method: 'POST', credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
                        'X-CSRF-Token': window.gestor.csrfToken || (token ? token.content : '')
                    }, body: form.toString()
                });
                if (response.status === 401) { window.location.assign(window.gestor.raiz + 'signin/'); return; }
                if (!response.ok) throw new Error();
                var json = await response.json();
                if (json.status !== 'Ok' || !json.data || json.data.larguraConteudo !== value) throw new Error();
                // REQ-364: a aba Personalizações do perfil acompanha a escolha feita aqui.
                try { document.dispatchEvent(new CustomEvent('c2f:preferencia-atualizada', { detail: { chave: 'admin_content_width', valor: value, origem: 'topbar' } })); } catch (e) { /* sem CustomEvent */ }
            } catch (error) {
                applyContentWidth(previous);
                status.textContent = bar.dataset.msgError;
                errorNotice.textContent = bar.dataset.msgError;
                errorNotice.hidden = false;
            } finally { widthSelect.disabled = false; }
        }
        applyContentWidth(state.larguraConteudo || 'normal');
        widthSelect.addEventListener('change', function () { saveContentWidth(widthSelect.value); });
        // REQ-364: preferência gravada em /perfil-usuario/#personalizacoes vale na hora, sem gravar de novo.
        document.addEventListener('c2f:preferencia-atualizada', function (event) {
            var detalhe = event.detail || {};
            if (detalhe.origem === 'topbar' || detalhe.chave !== 'admin_content_width') return;
            applyContentWidth(detalhe.valor);
        });
        /** REQ-373: seletor Aparência; aplica na hora e não trava durante a gravação (troca rápida). */
        function iniciarAparencia() {
            var bloco = bar.querySelector('[data-topbar-aparencia]');
            // Sem o atributo no <html> o servidor não aplicou tema nesta página: não há o que trocar.
            if (!bloco || !state.aparencia || !document.documentElement.hasAttribute('data-c2f-appearance')) return;
            var select = bloco.querySelector('[data-topbar-appearance]');
            var erro = bloco.querySelector('[data-topbar-aparencia-erro]');
            var painel = document.getElementById('topbar-profile');
            state.aparencia.opcoes.forEach(function (opcao) {
                var item = document.createElement('option');
                item.value = opcao.id;
                item.textContent = opcao.nome;
                select.appendChild(item);
            });
            select.value = state.aparencia.atual;
            bloco.hidden = false;
            window.c2fAparencia.iniciar(state.aparencia.atual);
            window.c2fAparencia.assinar(function (estado, aviso) {
                var valor = estado.emergencia || estado.desejada;
                if (select.value !== valor) select.value = valor;
                if (!aviso || aviso.origem !== 'topbar') return;
                if (aviso.tipo === 'salva') { status.textContent = bloco.dataset.msgSalva; return; }
                // Com o menu fechado, o aviso sai na mensagem geral da topbar: dentro dele ninguém veria nem ouviria.
                var alvo = painel.hidden ? errorNotice : erro;
                alvo.textContent = bloco.dataset.msgErro;
                alvo.hidden = false;
                // Tela baixa ou zoom alto: o menu rola por dentro e o aviso pode nascer fora da vista.
                if (alvo === erro) erro.scrollIntoView({ block: 'nearest' });
            });
            select.addEventListener('change', function () {
                erro.hidden = true; errorNotice.hidden = true; status.textContent = '';
                window.c2fAparencia.gravar(select.value, 'topbar');
            });
        }
        iniciarAparencia();
        var language = bar.querySelector('#topbar-language');
        var codes = window.gestor.languages && window.gestor.languages.codigos;
        Array.from(language.options).forEach(function (option) {
            if (Array.isArray(codes)) option.disabled = !codes.some(function (item) { return item.codigo === option.value; });
        });
        language.value = window.gestor.language;
        language.addEventListener('change', function () {
            var translatedUrl = window.gestorUrlIdiomaPagina && window.gestorUrlIdiomaPagina(language.value);
            if (translatedUrl) {
                window.location.assign(translatedUrl);
                return;
            }
            var root = new URL(window.gestor.raizSemLang, window.location.origin);
            var relative = window.location.pathname.slice(root.pathname.length);
            if (relative.indexOf(window.gestor.language + '/') === 0) relative = relative.slice(window.gestor.language.length + 1);
            var url = new URL(language.value + '/' + relative, root);
            url.search = window.location.search;
            if (url.searchParams.has('aparencia-emergencia')) url.searchParams.delete('aparencia-emergencia');
            url.hash = window.location.hash;
            window.location.assign(url.href);
        });
        render();
        iniciarPaleta(bar, state);
    }

    function normalize(text) {
        if (window.c2fControles && typeof window.c2fControles.semAcento === 'function') return window.c2fControles.semAcento(text).trim();
        text = String(text || '').toLowerCase();
        return (text.normalize ? text.normalize('NFD').replace(/[̀-ͯ]/g, '') : text).trim();
    }

    /**
     * REQ-352: paleta de comandos (Ctrl+K / ⌘K e o botão de busca da topbar). Os itens vêm SÓ de
     * `state.paleta`, montado e filtrado pelo RBAC no servidor (admin_topbar_paleta): o cliente nunca cria
     * item, só filtra e navega. Todo texto entra por `textContent`; URL de outra origem é ignorada.
     */
    function iniciarPaleta(bar, state) {
        var palette = document.getElementById('topbar-paleta');
        var opener = bar.querySelector('[data-topbar-paleta-abrir]');
        if (!palette || !opener || palette.dataset.paletaPronta) return;
        palette.dataset.paletaPronta = '1';
        var input = palette.querySelector('[data-topbar-paleta-busca]');
        var list = palette.querySelector('[data-topbar-paleta-lista]');
        var empty = palette.querySelector('[data-topbar-paleta-vazio]');
        var hint = bar.querySelector('[data-topbar-paleta-atalho]');
        if (hint && hint.dataset.atalhoMac && /Mac|iPhone|iPad/.test(navigator.platform || navigator.userAgent || '')) hint.textContent = hint.dataset.atalhoMac;
        var lastFocus = null;
        var active = -1;
        var rows = [];
        var groups = [];
        var favoriteIds = {};
        (Array.isArray(state.favoritos) ? state.favoritos : []).forEach(function (item) { if (item && item.id !== undefined) favoriteIds['p:' + item.id] = true; });

        function safeUrl(url) {
            try {
                var parsed = new URL(String(url || ''), window.location.href);
                return parsed.origin === window.location.origin && /^https?:$/.test(parsed.protocol) ? parsed.href : null;
            } catch (error) { return null; }
        }
        function build() {
            list.replaceChildren();
            rows = []; groups = [];
            var items = Array.isArray(state.paleta) ? state.paleta : [];
            var order = ['favoritos', 'acao', 'modulo', 'distribuido', 'conta'];
            order.forEach(function (key) {
                var members = items.filter(function (item) {
                    if (!item || typeof item.nome !== 'string' || !safeUrl(item.url)) return false;
                    if (key === 'favoritos') return !!favoriteIds[item.id];
                    return item.tipo === key && !favoriteIds[item.id];
                });
                if (!members.length) return;
                var header = document.createElement('li');
                header.className = 'c2fc-paleta-grupo';
                header.setAttribute('role', 'presentation');
                header.textContent = palette.getAttribute('data-grupo-' + key) || '';
                list.appendChild(header);
                var group = { header: header, rows: [] };
                members.forEach(function (item) {
                    var row = document.createElement('li');
                    row.className = 'c2fc-paleta-item';
                    row.id = 'topbar-paleta-o-' + rows.length;
                    row.setAttribute('role', 'option');
                    row.setAttribute('aria-selected', 'false');
                    var icon = document.createElement('i');
                    icon.setAttribute('data-lucide', /^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(String(item.icone || '')) ? item.icone : 'circle');
                    icon.setAttribute('aria-hidden', 'true');
                    var name = document.createElement('span');
                    name.className = 'c2fc-paleta-item-texto';
                    name.textContent = item.nome;
                    row.append(icon, name);
                    if (item.grupo) {
                        var kind = document.createElement('span');
                        kind.className = 'c2fc-paleta-item-tipo';
                        kind.textContent = String(item.grupo);
                        row.appendChild(kind);
                    }
                    var entry = { item: item, row: row, key: normalize(item.nome + ' ' + (item.grupo || '')), group: group };
                    row.addEventListener('mousemove', function () { select(visible().indexOf(entry)); });
                    row.addEventListener('mousedown', function (event) { event.preventDefault(); });
                    row.addEventListener('click', function () { go(entry); });
                    list.appendChild(row);
                    rows.push(entry);
                    group.rows.push(entry);
                });
                groups.push(group);
            });
            if (window.lucide) window.lucide.createIcons();
        }
        function visible() { return rows.filter(function (entry) { return !entry.row.hidden; }); }
        function select(index) {
            var shown = visible();
            if (!shown.length) { active = -1; input.removeAttribute('aria-activedescendant'); return; }
            active = (index + shown.length) % shown.length;
            rows.forEach(function (entry) { entry.row.setAttribute('aria-selected', 'false'); });
            var current = shown[active];
            current.row.setAttribute('aria-selected', 'true');
            input.setAttribute('aria-activedescendant', current.row.id);
            if (current.row.scrollIntoView) current.row.scrollIntoView({ block: 'nearest' });
        }
        function filterPalette() {
            var terms = normalize(input.value).split(/\s+/).filter(Boolean);
            rows.forEach(function (entry) {
                entry.row.hidden = !terms.every(function (term) { return entry.key.indexOf(term) !== -1; });
            });
            groups.forEach(function (group) { group.header.hidden = group.rows.every(function (entry) { return entry.row.hidden; }); });
            empty.hidden = visible().length !== 0;
            select(0);
        }
        function go(entry) {
            var url = entry && safeUrl(entry.item.url);
            if (!url) return;
            palette.close();
            window.location.assign(url);
        }
        // REQ-360 (Frente 2.4): entrada escalonada sutil SÓ na abertura (busca vazia), com teto baixo. A
        // filtragem por digitação (filterPalette no `input`) nunca chama isto. Sem a camada de movimento
        // (controles.js ausente) ou sob reduced motion, a lista aparece instantânea.
        function animarAbertura() {
            var motion = window.c2fControles && window.c2fControles.movimento;
            if (!motion || typeof motion.escalonar !== 'function') return;
            try { motion.escalonar(list, '.c2fc-paleta-item:not([hidden])', { passoMs: 12, tetoMs: 120 }); } catch (error) { /* movimento é cosmético */ }
            entranceActive = true;
        }
        // Digitar logo após abrir refiltra a lista enquanto os itens ainda têm a entrada escalonada: o
        // `hidden` que some/volta reanimaria cada item. No 1º `input` depois da abertura a entrada é
        // encerrada na hora (limparEscalonada do controles.js; sem ela, retira classe e variáveis aqui).
        var entranceActive = false;
        function stopEntrance() {
            if (!entranceActive) return;
            entranceActive = false;
            var motion = window.c2fControles && window.c2fControles.movimento;
            try {
                if (motion && typeof motion.limparEscalonada === 'function') { motion.limparEscalonada(list); return; }
            } catch (error) { /* segue para a limpeza local */ }
            Array.prototype.forEach.call(list.querySelectorAll('.c2fc-entrada-escalonada'), function (row) {
                row.classList.remove('c2fc-entrada-escalonada');
                ['--c2fc-stagger-i', '--c2fc-stagger-passo', '--c2fc-stagger-teto'].forEach(function (prop) { row.style.removeProperty(prop); });
            });
        }
        function open() {
            if (palette.open) return;
            lastFocus = document.activeElement;
            if (!rows.length) build();
            input.value = '';
            filterPalette();
            if (typeof palette.showModal === 'function') palette.showModal(); else palette.setAttribute('open', '');
            animarAbertura();
            input.focus();
        }
        input.addEventListener('input', function () { stopEntrance(); filterPalette(); });
        input.addEventListener('keydown', function (event) {
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                select(active + (event.key === 'ArrowDown' ? 1 : -1));
            } else if (event.key === 'Enter') {
                event.preventDefault();
                go(visible()[active]);
            }
        });
        palette.addEventListener('close', function () {
            if (lastFocus && lastFocus.focus && lastFocus.isConnected) lastFocus.focus();
            lastFocus = null;
        });
        opener.addEventListener('click', open);
        // REQ-369: no celular não há Esc. O botão × do cabeçalho e o "Esc fechar" do rodapé fecham com 1 toque.
        Array.prototype.forEach.call(palette.querySelectorAll('[data-topbar-paleta-fechar]'), function (botao) {
            botao.addEventListener('click', function (event) {
                event.preventDefault();
                if (palette.open) palette.close();
            });
        });
        document.addEventListener('keydown', function (event) {
            if (!(event.ctrlKey || event.metaKey) || event.altKey || event.shiftKey || String(event.key).toLowerCase() !== 'k') return;
            var target = event.target;
            // Editores de texto rico usam Ctrl+K para link: lá o atalho é deles.
            if (target && target.closest && (target.isContentEditable || target.closest('.CodeMirror, .ql-editor, [data-c2f-sem-paleta]'))) return;
            event.preventDefault();
            if (palette.open) palette.close(); else open();
        });
        // Ctrl+K com o foco no iframe distribuído (distributed-frame.js manda só o tipo). Mesma validação do
        // sinal `c2f:distributed:pointerdown`: remetente = janela de um iframe distribuído desta página, na
        // origem do Central configurada nele. A mensagem só abre a paleta; nada mais é aceito por ela.
        window.addEventListener('message', function (event) {
            if (!event.data || event.data.type !== 'c2f:distributed:palette') return;
            var frames = document.querySelectorAll('iframe[data-c2f-md-central]');
            for (var i = 0; i < frames.length; i++) {
                if (!frames[i].contentWindow || event.source !== frames[i].contentWindow) continue;
                var centralUrl = frames[i].dataset.c2fMdCentral;
                var centralOrigin = URL.canParse(centralUrl) ? new URL(centralUrl).origin : 'null';
                if (centralOrigin !== 'null' && event.origin === centralOrigin) open();
                return;
            }
        });
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', iniciar); else iniciar();
})();
