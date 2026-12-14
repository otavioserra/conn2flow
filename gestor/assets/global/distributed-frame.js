(function () {
    'use strict';
    var config = document.currentScript.dataset;
    var openType = 'c2f:distributed-file-picker-open';
    var selectedType = 'c2f:distributed-file-picker-selected';
    var closedType = 'c2f:distributed-file-picker-closed';
    // REQ-338: the frame asks for the parent's address of the module and reports its modal dialogs.
    var readyType = 'c2f:distributed:ready';
    var shellType = 'c2f:distributed:shell';
    var backdropType = 'c2f:distributed:backdrop';
    var defaultShade = 'rgb(15 23 43 / 50%)';

    function httpUrl(value, base) {
        if (typeof value !== 'string' || !value || !URL.canParse(value, base)) return null;
        var url = new URL(value, base);
        return /^https?:$/.test(url.protocol) && !url.username && !url.password ? url : null;
    }

    /** A CSS color sent by the other window, or ''. Nothing but a color function reaches a style. */
    function cssColor(value) {
        if (typeof value !== 'string' || value.length > 96
            || !/^(?:rgba?|hsla?|color|oklab|oklch|lab|lch)\([0-9a-z.,\s/%+-]*\)$/i.test(value)) return '';
        var css = typeof window.CSS === 'object' && window.CSS && window.CSS.supports;
        return !css || window.CSS.supports('color', value) ? value : '';
    }

    if (window.parent !== window) {
        var parentUrl = httpUrl(config.distributedParent);
        if (!parentUrl) return;
        document.addEventListener('pointerdown', function () {
            window.parent.postMessage({ type: 'c2f:distributed:pointerdown' }, parentUrl.origin);
        }, { capture: true, passive: true });
        // REQ-352: Ctrl+K / Cmd+K with the focus in the frame opens the command palette of the parent's top
        // bar (admin-topbar.js). Only the type goes out; rich-text editors keep their own Ctrl+K.
        document.addEventListener('keydown', function (ev) {
            if (ev.defaultPrevented || !(ev.ctrlKey || ev.metaKey) || ev.altKey || ev.shiftKey || String(ev.key).toLowerCase() !== 'k') return;
            var target = ev.target;
            if (target && target.closest && (target.isContentEditable || target.closest('.CodeMirror, .ql-editor, [data-c2f-sem-paleta]'))) return;
            ev.preventDefault();
            window.parent.postMessage({ type: 'c2f:distributed:palette' }, parentUrl.origin);
        });

        var pending;
        var nextRequest = 0;
        window.c2fDistributedFilePicker = function (modal, receive) {
            var url = httpUrl(modal.url, window.location.href);
            if (!url || url.origin !== window.location.origin || !/\/admin-arquivos\/$/.test(url.pathname)) return false;
            pending = { id: ++nextRequest, receive: receive };
            window.parent.postMessage({
                type: openType, id: pending.id, title: modal.head, cancel: modal.cancel, urlQuery: url.search
            }, parentUrl.origin);
            return true;
        };
        var bridge = frameBridge(parentUrl);
        window.addEventListener('message', function (ev) {
            var message = ev.data;
            if (ev.origin !== parentUrl.origin || ev.source !== window.parent || !message) return;
            if (message.type === shellType) {
                if (bridge) bridge.shell(message);
                return;
            }
            if (!pending || message.id !== pending.id) return;
            if (message.type !== selectedType && message.type !== closedType) return;
            var receive = pending.receive;
            pending = null;
            if (message.type === selectedType) receive(message.data);
        });
        if (bridge) window.parent.postMessage({ type: readyType }, parentUrl.origin);
        return;
    }

    /**
     * REQ-338, inside the iframe: links of this module show (and open in a new tab) the address of the
     * customer's site, `<site>/[lang/]distribuido/<module>/<route>?<query>`, which renders the frame
     * already at that screen. A plain left click still navigates the iframe itself. Modal dialogs are
     * reported to the parent, which darkens its own menu and top bar around the iframe.
     */
    function frameBridge(parentUrl) {
        var doc = document;
        var loc = window.location;
        var Observer = window.MutationObserver;
        if (!loc || typeof loc.pathname !== 'string' || !doc.documentElement || typeof Observer !== 'function') return null;
        var run = /^((?:\/[^/]+)*?\/_distributed\/run\/[a-f0-9]{64}\/)([a-z0-9_-]+)(?:\/|$)/.exec(loc.pathname);
        if (!run) return null;
        var prefix = run[1];
        var slug = run[2];
        var base = null;
        var links = new WeakMap();
        // Screens that act on a record (or end the session) keep the address of the central: they carry
        // a token or must never run again from a bookmark or a second tab.
        var actions = /^(?:excluir|status|clonar|delete|remover|logout|sair)$/i;

        function parentHref(raw) {
            raw = typeof raw === 'string' ? raw.trim() : '';
            if (!raw || raw.charAt(0) === '#' || /^javascript:/i.test(raw)) return null;
            var url = httpUrl(raw, loc.href);
            if (!url || url.origin !== loc.origin) return null;
            var path = url.pathname;
            if (path !== prefix + slug && path.indexOf(prefix + slug + '/') !== 0) return null;
            if (url.hash && path === loc.pathname && url.search === loc.search) return null;
            var rest = path.slice(prefix.length).replace(/\/?$/, '/');
            var segments = rest.split('/');
            for (var i = 0; i < segments.length; i++) if (actions.test(segments[i])) return null;
            var query = new URLSearchParams();
            var unsafe = false;
            url.searchParams.forEach(function (value, key) {
                if (/csrf|token|nonce/i.test(key) || (/^(?:opcao|acao|action)$/i.test(key) && actions.test(value))) unsafe = true;
                else if (!/^(?:_gestor|ajax)/i.test(key)) query.append(key, value);
            });
            if (unsafe) return null;
            var target = new URL(rest, base);
            if (target.origin !== base.origin || target.pathname.indexOf(base.pathname) !== 0) return null;
            target.search = query.toString();
            target.hash = url.hash;
            return { internal: url.href, parent: target.href };
        }

        function rewrite(a) {
            if (!base || a.tagName !== 'A' || a.hasAttribute('download')) return;
            var known = links.get(a);
            var href = a.getAttribute('href');
            if (known && href === known.parent) return;
            var targetAttr = (a.getAttribute('target') || '').toLowerCase();
            var pair = targetAttr && targetAttr !== '_self' ? null : parentHref(href);
            if (!pair) {
                links.delete(a);
                return;
            }
            links.set(a, pair);
            a.dataset.c2fIframeHref = pair.internal;
            a.setAttribute('href', pair.parent);
        }

        function scan(root) {
            if (!base || !root || root.nodeType !== 1) return;
            if (root.matches('a[href]')) rewrite(root);
            var found = root.querySelectorAll('a[href]');
            for (var i = 0; i < found.length; i++) rewrite(found[i]);
        }

        function link(target) {
            return target && typeof target.closest === 'function' ? target.closest('a[href]') : null;
        }

        // Left click without modifiers: the iframe navigates to its own address. The address goes back on
        // the link during the event, so the browser and any handler that reads `href` see the central one.
        window.addEventListener('click', function (ev) {
            var a = link(ev.target);
            var pair = a && links.get(a);
            if (!pair || a.getAttribute('href') !== pair.parent) return;
            if (ev.button !== 0 || ev.ctrlKey || ev.metaKey || ev.shiftKey || ev.altKey) return;
            a.setAttribute('href', pair.internal);
            window.setTimeout(function () {
                if (a.getAttribute('href') === pair.internal) a.setAttribute('href', pair.parent);
            }, 0);
        }, true);
        // Links whose address was changed by a script are rewritten again before the pointer reaches them.
        ['pointerover', 'focusin'].forEach(function (type) {
            doc.addEventListener(type, function (ev) {
                var a = link(ev.target);
                if (a) rewrite(a);
            }, true);
        });

        // A modal is a `<dialog>` opened with showModal() or a UI 3.0 overlay of controles.js
        // (`.c2fc-overlay`: confirmations such as Excluir and the modal bridge, hidden with `.c2fc-oculto`).
        var overlayClass = 'c2fc-overlay';
        var shaded = false;
        function topModal() {
            var open = doc.querySelectorAll('dialog[open]');
            for (var i = open.length - 1; i >= 0; i--) {
                try { if (open[i].matches(':modal')) return { el: open[i], backdrop: true }; } catch (e) { return { el: open[i], backdrop: true }; }
            }
            var overlays = doc.getElementsByClassName(overlayClass);
            for (var j = overlays.length - 1; j >= 0; j--) {
                if (!overlays[j].classList.contains('c2fc-oculto') && !overlays[j].closest('[hidden]')) return { el: overlays[j], backdrop: false };
            }
            return null;
        }
        function shadeColor(modal) {
            try {
                return cssColor(modal.backdrop ? window.getComputedStyle(modal.el, '::backdrop').backgroundColor
                    : window.getComputedStyle(modal.el).backgroundColor);
            } catch (e) { return ''; }
        }
        function syncBackdrop() {
            var modal = topModal();
            if (!!modal === shaded) return;
            shaded = !!modal;
            var message = { type: backdropType, active: shaded };
            var color = shaded ? shadeColor(modal) : '';
            if (color) message.color = color;
            window.parent.postMessage(message, parentUrl.origin);
        }

        new Observer(function (records) {
            var dialogs = false;
            for (var i = 0; i < records.length; i++) {
                var record = records[i];
                if (record.type === 'attributes') {
                    if (record.attributeName === 'open' || record.target.classList.contains(overlayClass)) dialogs = true;
                    continue;
                }
                for (var j = 0; j < record.addedNodes.length; j++) {
                    var node = record.addedNodes[j];
                    scan(node);
                    if (node.nodeType === 1 && (node.tagName === 'DIALOG' || node.classList.contains(overlayClass)
                        || node.querySelector('dialog, .' + overlayClass))) dialogs = true;
                }
                if (record.removedNodes.length) dialogs = true;
            }
            if (dialogs) syncBackdrop();
        }).observe(doc.documentElement, { subtree: true, childList: true, attributes: true, attributeFilter: ['open', 'class'] });
        window.addEventListener('pagehide', function () {
            if (!shaded) return;
            shaded = false;
            window.parent.postMessage({ type: backdropType, active: false }, parentUrl.origin);
        });
        syncBackdrop();

        return {
            shell: function (message) {
                var url = httpUrl(message.base);
                if (message.slug !== slug || !url || url.origin !== parentUrl.origin || !/\/$/.test(url.pathname) || url.search || url.hash) return;
                base = url;
                scan(doc.documentElement);
            }
        };
    }

    var panel = document.querySelector('iframe[data-c2f-md-central]');
    var central = panel && httpUrl(panel.dataset.c2fMdCentral);
    if (!central) return;
    var localPicker = httpUrl(config.distributedPicker, window.location.href);
    if (localPicker && localPicker.origin !== window.location.origin) localPicker = null;
    var shell = httpUrl(config.distributedShell, window.location.href);
    if (shell && (shell.origin !== window.location.origin || !/\/$/.test(shell.pathname))) shell = null;
    var slug = typeof config.distributedSlug === 'string' && /^[a-z0-9_-]+$/.test(config.distributedSlug) ? config.distributedSlug : '';

    function announce() {
        if (shell && slug) panel.contentWindow.postMessage({ type: shellType, base: shell.href, slug: slug }, central.origin);
    }

    // REQ-338: while a modal dialog is open inside the iframe, the rest of this page is darkened and
    // inert. The shade leaves a hole over the iframe, which is darkened by the dialog's own backdrop.
    var shade = null;
    var panelBackdrop = null;
    var active;
    function placeShade() {
        if (!shade) return;
        var r = panel.getBoundingClientRect();
        var w = window.innerWidth;
        var h = window.innerHeight;
        var p = function (x, y) { return x + 'px ' + y + 'px'; };
        shade.style.clipPath = 'polygon(evenodd, ' + [p(0, 0), p(w, 0), p(w, h), p(0, h), p(0, 0),
            p(r.left, r.top), p(r.left, r.bottom), p(r.right, r.bottom), p(r.right, r.top), p(r.left, r.top)].join(', ') + ')';
    }
    function syncShade() {
        if (active || panelBackdrop === null) {
            if (!shade) return;
            shade.remove();
            shade = null;
            window.removeEventListener('resize', placeShade);
            window.removeEventListener('scroll', placeShade, true);
            return;
        }
        if (!shade) {
            shade = document.createElement('div');
            shade.className = 'c2f-distributed-backdrop';
            shade.setAttribute('aria-hidden', 'true');
            shade.style.cssText = 'position:fixed;inset:0;z-index:2147483000;';
            shade.addEventListener('click', function (ev) { ev.preventDefault(); ev.stopPropagation(); });
            document.body.appendChild(shade);
            window.addEventListener('resize', placeShade);
            window.addEventListener('scroll', placeShade, true);
        }
        shade.style.background = panelBackdrop;
        placeShade();
    }
    // A new document in the iframe never keeps the shade of the previous one.
    panel.addEventListener('load', function () {
        panelBackdrop = null;
        syncShade();
        announce();
    });

    function finish(type, data) {
        var picker = active;
        active = null;
        picker.dialog.close();
        picker.dialog.remove();
        syncShade();
        panel.focus();
        panel.contentWindow.postMessage({ type: type, id: picker.id, data: data }, central.origin);
    }

    function open(message) {
        if (active) finish(closedType);
        var url = new URL(localPicker);
        url.searchParams.set('paginaIframe', 'sim');
        var query = new URLSearchParams(message.urlQuery);
        if (query.get('multiplo') === 'sim') url.searchParams.set('multiplo', 'sim');

        var dialog = document.createElement('dialog');
        dialog.className = 'c2f-distributed-picker';
        var heading = document.createElement('h2');
        heading.id = 'c2f-distributed-picker-title';
        heading.textContent = message.title;
        dialog.setAttribute('aria-labelledby', heading.id);
        var frame = document.createElement('iframe');
        // REQ-338: `title` would float over the whole frame as the browser's tooltip.
        frame.setAttribute('aria-label', message.title);
        // Escape in the same-origin file browser is delivered to its own document.
        frame.addEventListener('load', function () {
            var pickerDocument = frame.contentDocument;
            if (!pickerDocument) return;
            pickerDocument.addEventListener('keydown', function (ev) {
                if (ev.key !== 'Escape' || ev.defaultPrevented || !active || active.frame !== frame) return;
                if (pickerDocument.querySelector('dialog:modal, .c2fc-overlay:not(.c2fc-oculto):not([hidden], [hidden] *)')) return;
                ev.preventDefault();
                finish(closedType);
            });
        });
        frame.src = url.href;
        var cancel = document.createElement('button');
        cancel.type = 'button';
        cancel.className = 'c2fc-botao';
        cancel.textContent = message.cancel;
        cancel.addEventListener('click', function () { finish(closedType); });
        dialog.addEventListener('cancel', function (ev) {
            ev.preventDefault();
            finish(closedType);
        });
        // controles.js automatically closes dialogs when the backdrop is clicked.
        dialog.addEventListener('close', function () {
            if (active && active.dialog === dialog) finish(closedType);
        });
        dialog.append(heading, cancel, frame);
        document.body.appendChild(dialog);
        active = { id: message.id, dialog: dialog, frame: frame, multiple: url.searchParams.has('multiplo'), files: [] };
        syncShade();
        dialog.showModal();
    }

    window.addEventListener('message', function (ev) {
        if (ev.origin === central.origin && ev.source === panel.contentWindow) {
            var message = ev.data;
            if (!message) return;
            if (message.type === readyType) announce();
            else if (message.type === backdropType && typeof message.active === 'boolean') {
                panelBackdrop = message.active ? (cssColor(message.color) || defaultShade) : null;
                syncShade();
            }
            else if (localPicker && message.type === openType && Number.isSafeInteger(message.id)
                && typeof message.title === 'string' && typeof message.cancel === 'string' && typeof message.urlQuery === 'string') open(message);
            return;
        }
        if (!active || ev.origin !== localPicker.origin || ev.source !== active.frame.contentWindow || typeof ev.data !== 'string') return;
        var envelope, data;
        try {
            envelope = JSON.parse(ev.data);
            if (!envelope) return;
            if (envelope.moduloId === 'admin-arquivos-seletor') {
                if (envelope.acao === 'cancelar') finish(closedType);
                else if (envelope.acao === 'concluir' && active.multiple) finish(selectedType, active.files);
                return;
            }
            if (envelope.moduloId !== 'admin-arquivos') return;
            data = JSON.parse(envelope.data);
        } catch (e) { return; }
        if (!data) return;
        var root = new URL('../', localPicker);
        var file = httpUrl(data.caminho, root);
        if (!file || file.origin !== root.origin) return;
        var thumbnail = httpUrl(data.imgSrc, root);
        data.url = file.href;
        data.imgSrc = thumbnail && thumbnail.origin === root.origin ? thumbnail.href : file.href;
        if (active.multiple) active.files.push(data);
        else finish(selectedType, data);
    });
})();
