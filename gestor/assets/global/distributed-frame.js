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
    // REQ-354 (BL-071): the frame reports each screen it shows; the parent mirrors it in its own address.
    var navigateType = 'c2f:distributed:navigate';
    // REQ-354 (BL-067): the Central forgot the context; the parent reopens the frame at the same screen.
    var reentryType = 'c2f:distributed:reentry';
    var reentryAckType = 'c2f:distributed:reentry-ack';
    // REQ-354 (BL-067): sent by the Central's minimal page for an iframe document without context.
    var lostType = 'c2f:distributed:lost';
    // REQ-354 (BL-058): page loading inside the frame covers the parent too.
    var loadingType = 'c2f:distributed:loading';
    var defaultShade = 'rgb(15 23 43 / 50%)';

    /**
     * REQ-354: a module route as `{path: '<slug>/<segments>/', query}`, or null. Only relative segments of
     * the module itself: no scheme, host, `//`, dot segments, encoded slashes or tokens in the query.
     */
    /** Query keys that may carry a secret never reach an address bar: the whole route is refused. */
    function secretKey(key) {
        return /csrf|token|nonce|secret|signature|password|passwd|senha|session|sessid/i.test(key) || /key$/i.test(key)
            || /(?:^|[_.\[\]-])(?:code|key|sig|hash|pass|otp|sess)(?:$|[_.\[\]-])/i.test(key);
    }

    function cleanRoute(slug, path, query) {
        if (typeof slug !== 'string' || !/^[a-z0-9_-]+$/.test(slug) || typeof path !== 'string' || path.length > 512) return null;
        if (typeof query !== 'string' || query.length > 2000 || /[#\s]/.test(query)) return null;
        // Segments may carry `+ , : @ =`; never `//`, `\`, a scheme (the first segment is the slug), dot
        // segments, plain or encoded (`%2e`), nor encoded slashes or NUL.
        if (!/^[a-z0-9_-]+(?:\/[A-Za-z0-9._~%+,:@=-]+)*\/?$/.test(path) || /%(?:2e|2f|5c|00)/i.test(path)) return null;
        var segments = path.replace(/\/$/, '').split('/');
        if (segments[0] !== slug) return null;
        for (var i = 1; i < segments.length; i++) if (/^\.+$/.test(segments[i])) return null;
        var clean = new URLSearchParams();
        var unsafe = false;
        new URLSearchParams(query).forEach(function (value, key) {
            if (secretKey(key)) unsafe = true;
            else if (/^[a-zA-Z][a-zA-Z0-9_.\[\]-]{0,63}$/.test(key) && !/^(?:_gestor|ajax)/i.test(key)) clean.append(key, value);
        });
        return unsafe ? null : { path: segments.join('/') + '/', query: clean.toString() };
    }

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

    // REQ-361 (BL-089): both windows move their shades at the same pace, instant under reduced motion.
    function reducedMotion() {
        try { return !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches); } catch (e) { return false; }
    }
    /** Longest running animation/transition (ms, 0 to 1000) of an element or pseudo-element, read once. */
    function motionMs(el, pseudo) {
        var cs;
        try { cs = el && window.getComputedStyle ? window.getComputedStyle(el, pseudo || null) : null; } catch (e) { cs = null; }
        if (!cs) return 0;
        var list = function (v) {
            return String(v || '').split(',').map(function (p) {
                p = p.trim();
                var n = parseFloat(p);
                return isNaN(n) ? 0 : (/ms$/.test(p) ? n : n * 1000);
            });
        };
        var longest = function (durations, delays) {
            var max = 0;
            durations.forEach(function (d, i) { max = Math.max(max, d + (delays[i % (delays.length || 1)] || 0)); });
            return max;
        };
        var names = String(cs.animationName || '').trim();
        var anim = names && names !== 'none' ? longest(list(cs.animationDuration), list(cs.animationDelay)) : 0;
        var ms = Math.max(anim, longest(list(cs.transitionDuration), list(cs.transitionDelay)));
        return ms >= 1 ? Math.min(1000, Math.round(ms)) : 0;
    }
    /** `@supports (overlay: auto)`: a closed `<dialog>` stays in the top layer during its exit transition. */
    function animatedClose() {
        try { return !!(window.CSS && window.CSS.supports && window.CSS.supports('overlay', 'auto')); } catch (e) { return false; }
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
        // REQ-354 (BL-067): global.js calls this when the session of the Central is gone (401). The parent
        // reopens `/_distributed/frame/<route>/` at the customer's site, which issues a fresh context.
        // `done(true)` only after the parent's ack; `done(false)` on refusal or silence (old core at the
        // customer's site, quota exhausted), so global.js goes back to its previous flow.
        var reentryWait = null;
        var reentryId = 0;
        window.c2fDistributedReentry = function (done) {
            var route = bridge && bridge.route(window.location.href, true);
            if (!route || reentryWait) return false;
            var id = ++reentryId;
            var finish = function (ok) {
                if (!reentryWait || reentryWait.id !== id) return;
                window.clearTimeout(reentryWait.timer);
                reentryWait = null;
                if (typeof done === 'function') done(ok === true);
            };
            reentryWait = { id: id, finish: finish, timer: window.setTimeout(function () { finish(false); }, 1500) };
            window.parent.postMessage({ type: reentryType, id: id, slug: bridge.slug, path: route.path, query: route.query }, parentUrl.origin);
            return true;
        };
        // REQ-354 (BL-071): screens that change by AJAX without a new document call this; `push` adds an
        // entry to the parent's history (Back returns the iframe to the previous address).
        window.c2fDistributedNavigate = function (url, options) {
            return !!(bridge && bridge.report(url, options && options.push ? 'push' : 'replace'));
        };
        window.addEventListener('message', function (ev) {
            var message = ev.data;
            if (ev.origin !== parentUrl.origin || ev.source !== window.parent || !message) return;
            if (message.type === shellType) {
                if (bridge) bridge.shell(message);
                return;
            }
            if (message.type === reentryAckType) {
                if (reentryWait && message.id === reentryWait.id) reentryWait.finish(message.ok);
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

        /**
         * Route of an address of this module (`{path, query}`), or null for another module, an action or a
         * token. With `fallback`, those cases give the entry of the module instead (reentry never fails).
         */
        function routeOf(raw, fallback) {
            var entry = fallback ? { path: slug + '/', query: '' } : null;
            var url = httpUrl(typeof raw === 'string' ? raw.trim() : '', loc.href);
            if (!url || url.origin !== loc.origin) return entry;
            var path = url.pathname;
            if (path !== prefix + slug && path.indexOf(prefix + slug + '/') !== 0) return entry;
            var rest = path.slice(prefix.length).replace(/\/?$/, '/');
            var segments = rest.split('/');
            for (var i = 0; i < segments.length; i++) if (actions.test(segments[i])) return entry;
            var unsafe = false;
            url.searchParams.forEach(function (value, key) {
                if (/^(?:opcao|acao|action)$/i.test(key) && actions.test(value)) unsafe = true;
            });
            return (!unsafe && cleanRoute(slug, rest, url.search.slice(1))) || entry;
        }

        function parentHref(raw) {
            raw = typeof raw === 'string' ? raw.trim() : '';
            if (!raw || raw.charAt(0) === '#' || /^javascript:/i.test(raw)) return null;
            var url = httpUrl(raw, loc.href);
            if (!url || url.origin !== loc.origin) return null;
            if (url.hash && url.pathname === loc.pathname && url.search === loc.search) return null;
            var route = routeOf(url.href);
            if (!route) return null;
            var target = new URL(route.path, base);
            if (target.origin !== base.origin || target.pathname.indexOf(base.pathname) !== 0) return null;
            target.search = route.query;
            target.hash = url.hash;
            return { internal: url.href, parent: target.href };
        }

        // REQ-354 (BL-071): the current screen goes to the parent once the shell answered (so the parent
        // speaks this protocol). Documents and history changes of the iframe already add an entry to the
        // browser's joint history, so they `replace`; only `c2fDistributedNavigate(..., {push: true})` pushes.
        var shellKnown = false;
        var reported = '';
        // Identity of this document in the parent's history state (not a secret).
        var docId = (Date.now().toString(36) + Math.random().toString(36).slice(2)).replace(/[^a-z0-9]/g, '').slice(0, 32);
        function report(raw, mode) {
            if (!shellKnown) return false;
            var url = httpUrl(typeof raw === 'string' ? raw : loc.href, loc.href);
            if (url) url.hash = '';
            var route = url && routeOf(url.href);
            if (!route) return false;
            var key = route.path + '?' + route.query;
            if (mode !== 'push' && key === reported) return true;
            reported = key;
            window.parent.postMessage({
                type: navigateType, slug: slug, path: route.path, query: route.query, mode: mode === 'push' ? 'push' : 'replace', doc: docId
            }, parentUrl.origin);
            return true;
        }
        var history = window.history;
        ['pushState', 'replaceState'].forEach(function (name) {
            var original = history && history[name];
            if (typeof original !== 'function') return;
            history[name] = function () {
                var result = original.apply(this, arguments);
                report(null, 'replace');
                return result;
            };
        });
        window.addEventListener('popstate', function () { report(null, 'replace'); });
        window.addEventListener('pageshow', function (ev) { if (ev.persisted) { reported = ''; report(null, 'replace'); } });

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
        // REQ-361 (BL-089): also the Tailwind modals of interface-tailwind.js (`[data-c2f-modal]`, such as
        // the delete confirmation of the edit screen), shown by removing `.hidden`.
        var overlayClass = 'c2fc-overlay';
        var modalAttr = 'data-c2f-modal';
        var shaded = false;
        var shadedBy = null;
        function topModal() {
            var open = doc.querySelectorAll('dialog[open]');
            for (var i = open.length - 1; i >= 0; i--) {
                try { if (open[i].matches(':modal')) return { el: open[i], backdrop: true }; } catch (e) { return { el: open[i], backdrop: true }; }
            }
            var overlays = doc.getElementsByClassName(overlayClass);
            for (var j = overlays.length - 1; j >= 0; j--) {
                // REQ-360: an overlay already leaving (`.c2fc-overlay-saindo`, ~300 ms exit) no longer counts.
                if (!overlays[j].classList.contains('c2fc-oculto') && !overlays[j].classList.contains('c2fc-overlay-saindo') && !overlays[j].closest('[hidden]')) return { el: overlays[j], backdrop: false };
            }
            var tailwind = doc.querySelectorAll('[' + modalAttr + ']:not(.hidden)');
            for (var k = tailwind.length - 1; k >= 0; k--) {
                if (!tailwind[k].closest('[hidden], .hidden')) return { el: tailwind[k], backdrop: false };
            }
            return null;
        }
        /**
         * Duration (ms) of the shade of a modal: the fade of its `::backdrop` or overlay on the way in; on the
         * way out the exit of an overlay still on the page (`.c2fc-overlay-saindo`) or of a `<dialog>` kept in
         * the top layer. A removed or hidden node leaves at once.
         */
        function shadeMs(modal, entering) {
            if (!modal || reducedMotion() || !modal.el.isConnected) return 0;
            if (modal.backdrop) return entering || animatedClose() ? motionMs(modal.el, '::backdrop') : 0;
            if (entering) return motionMs(modal.el);
            return modal.el.classList.contains('c2fc-overlay-saindo') ? motionMs(modal.el) : 0;
        }
        function shadeColor(modal) {
            try {
                return cssColor(modal.backdrop ? window.getComputedStyle(modal.el, '::backdrop').backgroundColor
                    : window.getComputedStyle(modal.el).backgroundColor);
            } catch (e) { return ''; }
        }
        // REQ-354 (BL-058): the page-wide loading of controles.js (`.c2fc-carregando.c2fc-pagina`) and a
        // form that leaves this document (classic submit) are mirrored by the parent over the whole screen.
        // A submit covers the iframe too for 1.5 s; if the document is still here (slow answer or a
        // download), the cover leaves the iframe free (hole) and ends after 6 s in all.
        // REQ-358: exactly one spinner on screen. While the parent covers the iframe (`full`) this
        // document hides its own page loading; otherwise the parent leaves the hole without a spinner
        // when this document shows its own (`own`).
        var loading = false;
        var loadingFull = false;
        var loadingOwn = false;
        var leaving = false;
        var leavingFull = false;
        function syncLoading() {
            var own = doc.querySelectorAll('.c2fc-carregando.c2fc-pagina');
            var now = leaving || own.length > 0;
            var full = now && leaving && leavingFull;
            for (var i = 0; i < own.length; i++) own[i].style.visibility = full ? 'hidden' : '';
            var hasOwn = own.length > 0;
            if (now === loading && full === loadingFull && hasOwn === loadingOwn) return;
            loading = now;
            loadingFull = full;
            loadingOwn = hasOwn;
            window.parent.postMessage({ type: loadingType, active: loading, full: full, own: hasOwn }, parentUrl.origin);
        }
        window.addEventListener('submit', function (ev) {
            var form = ev.target;
            if (!form || form.tagName !== 'FORM') return;
            var target = (form.getAttribute('target') || '').toLowerCase();
            if (target && target !== '_self') return;
            // After every handler ran: AJAX forms cancel the native submit and keep their own overlay.
            window.setTimeout(function () {
                if (ev.defaultPrevented || leaving) return;
                leaving = true;
                leavingFull = true;
                syncLoading();
                window.setTimeout(function () {
                    leavingFull = false;
                    syncLoading();
                }, 1500);
                window.setTimeout(function () {
                    leaving = false;
                    syncLoading();
                }, 6000);
            }, 0);
        });
        // REQ-361 (BL-089): `phase` and `dur` let the parent fade its shade with the iframe's own (an old
        // parent ignores them; a message without `dur` is applied at once).
        function syncBackdrop() {
            var modal = topModal();
            if (!!modal === shaded) {
                // The exit is timed by the modal on top at the end (one may replace another while shaded).
                if (modal) shadedBy = modal;
                return;
            }
            shaded = !!modal;
            var message = { type: backdropType, active: shaded };
            var color = shaded ? shadeColor(modal) : '';
            if (color) message.color = color;
            message.phase = shaded ? 'enter' : 'exit';
            message.dur = shadeMs(shaded ? modal : shadedBy, shaded);
            shadedBy = modal;
            window.parent.postMessage(message, parentUrl.origin);
        }

        new Observer(function (records) {
            var dialogs = false;
            for (var i = 0; i < records.length; i++) {
                var record = records[i];
                if (record.type === 'attributes') {
                    if (record.attributeName === 'open' || record.target.classList.contains(overlayClass) || record.target.hasAttribute(modalAttr)) dialogs = true;
                    continue;
                }
                for (var j = 0; j < record.addedNodes.length; j++) {
                    var node = record.addedNodes[j];
                    scan(node);
                    if (node.nodeType === 1 && (node.tagName === 'DIALOG' || node.classList.contains(overlayClass) || node.hasAttribute(modalAttr)
                        || node.querySelector('dialog, .' + overlayClass + ', [' + modalAttr + ']'))) dialogs = true;
                }
                if (record.removedNodes.length) dialogs = true;
            }
            if (dialogs) syncBackdrop();
            syncLoading();
        }).observe(doc.documentElement, { subtree: true, childList: true, attributes: true, attributeFilter: ['open', 'class'] });
        window.addEventListener('pagehide', function () {
            // A document leaving by a form keeps the parent's cover until the next one loads.
            if (loading && !leaving) {
                loading = false;
                window.parent.postMessage({ type: loadingType, active: false, full: false, own: false }, parentUrl.origin);
            }
            if (!shaded) return;
            shaded = false;
            shadedBy = null;
            window.parent.postMessage({ type: backdropType, active: false, phase: 'exit', dur: 0 }, parentUrl.origin);
        });
        syncBackdrop();
        syncLoading();

        return {
            slug: slug,
            route: routeOf,
            report: function (url, mode) { return report(typeof url === 'string' ? url : null, mode); },
            shell: function (message) {
                var url = httpUrl(message.base);
                if (message.slug !== slug || !url || url.origin !== parentUrl.origin || !/\/$/.test(url.pathname) || url.search || url.hash) return;
                base = url;
                scan(doc.documentElement);
                shellKnown = true;
                report(null, 'replace');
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
    // REQ-361 (BL-089): the shade fades in and out with the iframe's (`dur` of the message, same curve as
    // controles.css), so the two shades never differ at the edge of the iframe; instant under reduced
    // motion and for messages without `dur`. The hole snaps INWARDS to whole device pixels and follows the
    // iframe's size (ResizeObserver). Measured in Chromium (Lab, BATCH-371): an exact fractional edge is
    // antialiased (.62 luminance) and an edge rounded outwards leaves a light 1-device-pixel gap at DPR 1.1
    // (.85 vs ~.46 expected); inwards, the shade covers at most 1 device pixel of the iframe (.40, almost
    // invisible) and DPR 1, 1.25, 1.5 and 1.75 show no artifact. Edges already on the grid stay put.
    var shade = null;
    var leavingShade = null;
    var panelBackdrop = null;
    var active;
    var shadeEase = 'var(--c2fc-curva-padrao, cubic-bezier(.22, 1, .36, 1))';
    /** A CSS pixel edge moved to the device pixel grid, into the iframe (`up` for left/top, down for right/bottom). */
    function devicePx(v, up) {
        var d = window.devicePixelRatio > 0 ? window.devicePixelRatio : 1;
        var snapped = (up ? Math.ceil(v * d - 0.01) : Math.floor(v * d + 0.01)) / d;
        return Math.round(snapped * 1000) / 1000;
    }
    /** Clip path of the whole window with a hole over the iframe. */
    function aroundPanel() {
        var r = panel.getBoundingClientRect();
        var w = window.innerWidth;
        var h = window.innerHeight;
        var left = devicePx(r.left, true);
        var top = devicePx(r.top, true);
        var right = devicePx(r.right, false);
        var bottom = devicePx(r.bottom, false);
        var p = function (x, y) { return x + 'px ' + y + 'px'; };
        return 'polygon(evenodd, ' + [p(0, 0), p(w, 0), p(w, h), p(0, h), p(0, 0),
            p(left, top), p(left, bottom), p(right, bottom), p(right, top), p(left, top)].join(', ') + ')';
    }
    function placeShade() {
        if (shade) shade.style.clipPath = aroundPanel();
        if (leavingShade) leavingShade.node.style.clipPath = aroundPanel();
    }
    function placeAll() {
        placeShade();
        placeLoader();
    }
    var watching = false;
    var resizer = null;
    /** Resize, scroll and the iframe's own size reposition the hole while a shade or the loader is shown. */
    function syncWatch() {
        var need = !!(shade || leavingShade || loader);
        if (need === watching) return;
        watching = need;
        var method = need ? 'addEventListener' : 'removeEventListener';
        window[method]('resize', placeAll);
        window[method]('scroll', placeAll, true);
        if (typeof window.ResizeObserver !== 'function') return;
        if (need) {
            resizer = resizer || new window.ResizeObserver(placeAll);
            resizer.observe(panel);
        } else if (resizer) resizer.disconnect();
    }
    function fadeMs(ms) {
        return typeof ms === 'number' && isFinite(ms) && ms >= 1 && !reducedMotion() ? Math.min(1000, Math.round(ms)) : 0;
    }
    function fade(node, ms, opacity) {
        node.style.transition = ms ? 'opacity ' + ms + 'ms ' + shadeEase : '';
        node.style.opacity = opacity;
    }
    function dropLeavingShade() {
        if (!leavingShade) return;
        var leaving = leavingShade;
        leavingShade = null;
        window.clearTimeout(leaving.timer);
        leaving.node.removeEventListener('transitionend', leaving.end);
        leaving.node.remove();
        syncWatch();
    }
    function syncShade(ms) {
        ms = fadeMs(ms);
        if (active || panelBackdrop === null) {
            if (!shade) return;
            var node = shade;
            shade = null;
            dropLeavingShade();
            // The file picker brings its own backdrop: the panel's shade steps aside at once.
            if (!ms || active) node.remove();
            else {
                leavingShade = { node: node };
                leavingShade.end = function (ev) { if (ev.target === node && ev.propertyName === 'opacity') dropLeavingShade(); };
                node.addEventListener('transitionend', leavingShade.end);
                leavingShade.timer = window.setTimeout(dropLeavingShade, ms + 50);
                fade(node, ms, '0');
            }
            syncWatch();
            return;
        }
        var entering = false;
        if (!shade && leavingShade) {
            // Shaded again during the exit: the same node fades back from where it is.
            shade = leavingShade.node;
            window.clearTimeout(leavingShade.timer);
            shade.removeEventListener('transitionend', leavingShade.end);
            leavingShade = null;
            entering = true;
        }
        if (!shade) {
            shade = document.createElement('div');
            shade.className = 'c2f-distributed-backdrop';
            shade.setAttribute('aria-hidden', 'true');
            shade.style.cssText = 'position:fixed;inset:0;z-index:2147483000;';
            shade.addEventListener('click', function (ev) { ev.preventDefault(); ev.stopPropagation(); });
            if (ms) shade.style.opacity = '0';
            document.body.appendChild(shade);
            entering = true;
        }
        shade.style.background = panelBackdrop;
        placeShade();
        syncWatch();
        if (!entering) return;
        if (ms && shade.style.opacity === '0') {
            // Starting value committed before the transition (one style read, no layout).
            try { window.getComputedStyle(shade).opacity; } catch (e) { /* no styles: ends at 1 anyway */ }
        }
        fade(shade, ms, '1');
    }
    // REQ-354 (BL-058): page loading inside the iframe. Over the iframe's own overlay the cover leaves a
    // hole (no double shade); for a form leaving the document (`full`) it covers the iframe as well.
    // REQ-358: one spinner only. The parent draws it when it covers the iframe or when the iframe has
    // no overlay of its own; over the hole of an iframe that shows its own, it draws none.
    var loader = null;
    var loaderSpinner = null;
    var loaderTimer = null;
    var loaderFull = false;
    function placeLoader() {
        if (loader) loader.style.clipPath = loaderFull ? '' : aroundPanel();
    }
    function syncLoader(on, full, own) {
        if (loaderTimer) {
            window.clearTimeout(loaderTimer);
            loaderTimer = null;
        }
        if (!on) {
            if (!loader) return;
            loader.remove();
            loader = null;
            loaderSpinner = null;
            syncWatch();
            return;
        }
        if (!loader) {
            var controls = window.c2fControles;
            loader = document.createElement('div');
            loader.className = 'c2fc-carregando c2fc-pagina c2f-distributed-loading';
            loader.setAttribute('role', 'status');
            if (controls && typeof controls.texto === 'function') loader.setAttribute('aria-label', controls.texto('carregando'));
            loader.style.cssText = 'position:fixed;inset:0;z-index:2147483000;';
            loaderSpinner = document.createElement('div');
            loaderSpinner.className = 'c2fc-giro';
            loader.appendChild(loaderSpinner);
            loader.addEventListener('click', function (ev) { ev.preventDefault(); ev.stopPropagation(); });
            document.body.appendChild(loader);
        }
        loaderFull = !!full;
        loaderSpinner.style.display = (!loaderFull && own === true) ? 'none' : '';
        placeLoader();
        syncWatch();
        // Never stuck: a submit that answers with a download keeps the document and sends no `load`.
        loaderTimer = window.setTimeout(function () { syncLoader(false); }, 8000);
    }

    // REQ-354 (BL-071): the address of this page follows the screen of the iframe (History API; no address
    // bar is drawn). Iframe documents already add entries to the joint history, so their reports
    // `replace`; the state keeps which iframe document produced the entry. On Back/Forward, an entry of
    // another document is restored by the iframe itself; an entry of the same document (AJAX `push`) or
    // without state makes this page reopen the iframe at the route of the address.
    var frameBase = (function () {
        var src = httpUrl(panel.getAttribute('src') || '', window.location.href);
        var found = src && src.origin === window.location.origin && /^(.*?\/_distributed\/frame\/)/.exec(src.pathname);
        return found ? new URL(found[1], src) : null;
    })();
    var stateKey = 'c2fDistributed';
    function routeKey(route) { return route.path + '?' + route.query; }
    function locationRoute() {
        if (!shell || !slug || window.location.pathname.indexOf(shell.pathname) !== 0) return null;
        return cleanRoute(slug, window.location.pathname.slice(shell.pathname.length), window.location.search.slice(1));
    }
    function under(route, root) {
        var url = new URL(route.path, root);
        return url.origin === root.origin && url.pathname.indexOf(root.pathname + slug + '/') === 0 ? url : null;
    }
    var current = locationRoute();
    var currentDoc = '';
    function navigated(message) {
        var route = shell && message.slug === slug ? cleanRoute(slug, message.path, message.query) : null;
        var url = route && under(route, shell);
        if (!url || (message.doc !== undefined && (typeof message.doc !== 'string' || !/^[a-z0-9]{1,32}$/.test(message.doc)))) return;
        url.search = route.query;
        current = route;
        currentDoc = message.doc || '';
        var state = {};
        state[stateKey] = { route: routeKey(route), doc: currentDoc };
        var here = window.location.href.replace(/#.*$/, '');
        try {
            if (message.mode === 'push' && url.href !== here) window.history.pushState(state, '', url.href);
            else window.history.replaceState(state, '', url.href);
        } catch (e) { /* address unavailable (sandbox): the iframe still works */ }
    }
    function frameAddress(route) {
        var url = frameBase && under(route, frameBase);
        if (url) url.search = (route.query ? route.query + '&' : '') + '_gestor_md=1';
        return url;
    }
    function reopen(route) {
        var url = frameAddress(route);
        if (!url) return false;
        try { panel.contentWindow.location.replace(url.href); } catch (e) { return false; }
        current = route;
        return true;
    }
    window.addEventListener('popstate', function (ev) {
        var route = locationRoute();
        if (!route) return;
        var saved = ev.state && ev.state[stateKey];
        if (saved && typeof saved.doc === 'string' && saved.doc !== currentDoc) {
            current = route;
            return;
        }
        if (!current || routeKey(route) !== routeKey(current)) reopen(route);
    });

    // REQ-354 (BL-067): at most two reentries per module in two minutes, so a broken channel never loops.
    var reentries = [];
    var reopenedAt = 0;
    function reentryAllowed() {
        var now = Date.now();
        var storageKey = 'c2f:distributed:reentry:' + slug;
        var list = reentries;
        try { list = JSON.parse(window.sessionStorage.getItem(storageKey) || '[]'); } catch (e) { list = reentries; }
        list = (Array.isArray(list) ? list : []).filter(function (t) { return typeof t === 'number' && t <= now && now - t < 120000; });
        if (list.length >= 2) return false;
        list.push(now);
        reentries = list;
        try { window.sessionStorage.setItem(storageKey, JSON.stringify(list)); } catch (e) { /* memory only */ }
        return true;
    }

    // A new document in the iframe never keeps the shade of the previous one.
    panel.addEventListener('load', function () {
        panelBackdrop = null;
        syncShade();
        syncLoader(false);
        announce();
    });

    // REQ-361 (M5): the picker closes at once (state, focus, answer to the iframe) and its node leaves the
    // page after the exit transition of controles.css (only where a closed <dialog> stays in the top layer,
    // `overlay`); a timer backs `transitionend` up. Instant under reduced motion or without that support.
    var leavingPicker = null;
    function dropLeavingPicker() {
        if (!leavingPicker) return;
        var leaving = leavingPicker;
        leavingPicker = null;
        window.clearTimeout(leaving.timer);
        leaving.dialog.removeEventListener('transitionend', leaving.end);
        leaving.dialog.remove();
    }
    function leavePicker(dialog) {
        dropLeavingPicker();
        var ms = reducedMotion() || !animatedClose() ? 0 : motionMs(dialog);
        if (!ms) {
            dialog.remove();
            return;
        }
        leavingPicker = { dialog: dialog };
        // The longest property (transform, overlay, display) ends the exit; opacity ends a little earlier.
        leavingPicker.end = function (ev) { if (ev.target === dialog && (Number(ev.elapsedTime) || 0) * 1000 >= ms - 1) dropLeavingPicker(); };
        dialog.addEventListener('transitionend', leavingPicker.end);
        leavingPicker.timer = window.setTimeout(dropLeavingPicker, ms + 50);
    }

    function finish(type, data) {
        var picker = active;
        if (!picker) return;
        active = null;
        try { if (picker.dialog.open) picker.dialog.close(); } catch (e) { /* already closed */ }
        leavePicker(picker.dialog);
        syncShade();
        panel.focus();
        panel.contentWindow.postMessage({ type: type, id: picker.id, data: data }, central.origin);
    }

    function open(message) {
        if (active) finish(closedType);
        // A picker still leaving never stays behind the new one.
        dropLeavingPicker();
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
                // REQ-360: an overlay in its exit transition (`.c2fc-overlay-saindo`) is already closed.
                if (pickerDocument.querySelector('dialog:modal, .c2fc-overlay:not(.c2fc-oculto):not(.c2fc-overlay-saindo):not([hidden], [hidden] *)')) return;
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
                syncShade(message.dur);
            }
            else if (message.type === navigateType && (message.mode === 'push' || message.mode === 'replace')) navigated(message);
            else if (message.type === loadingType && typeof message.active === 'boolean') syncLoader(message.active, message.full === true, message.own === true);
            else if (message.type === reentryType && message.slug === slug && Number.isSafeInteger(message.id)) {
                var route = cleanRoute(slug, message.path, message.query);
                var ok = !!(route && frameAddress(route) && reentryAllowed());
                // The ack goes before the iframe leaves; a refusal lets global.js go back to its own flow.
                panel.contentWindow.postMessage({ type: reentryAckType, id: message.id, ok: ok }, central.origin);
                if (ok && reopen(route)) reopenedAt = Date.now();
            }
            else if (message.type === lostType) {
                // The iframe's document has no context (a module went to `signin/` after the 401): reopen at
                // the last screen shown. Right after an accepted reentry it is the same event (no new quota).
                var last = current || locationRoute() || cleanRoute(slug, slug + '/', '');
                var same = Date.now() - reopenedAt < 5000;
                if (last && frameAddress(last) && (same || reentryAllowed()) && reopen(last)) reopenedAt = same ? reopenedAt : Date.now();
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
