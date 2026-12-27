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
    // REQ-362 (CA-2): the frame grows to its content and the parent does all the scrolling. The frame
    // reports its height; the parent answers with the visible part of the frame (modals and toasts stay
    // there) and scrolls for the frame's focus, anchors and scrollIntoView.
    var heightType = 'c2f:distributed:height';
    var viewportType = 'c2f:distributed:viewport';
    var revealType = 'c2f:distributed:reveal';
    // REQ-362 (CA-3): a link to another module of the same site opens that module in the parent.
    var moduleType = 'c2f:distributed:module';
    // REQ-362: the frame asks which of these the parent speaks (an older parent never answers, and the
    // frame keeps its own links and scroll). Kept out of `shell`, whose shape older frames rely on.
    var featuresType = 'c2f:distributed:features';
    // REQ-369 (BL-093): `navloading` — while the iframe leaves for another screen (link, form, unload) the
    // parent shows a loading cover over the visible part of the iframe only (menu and top bar stay free).
    // `{type, active, doc, left?}` (`left`: sent at `pagehide`); it ends with the next document (`ready`, or
    // `load` after `left`), `active: false` or 8 s (as the BL-058 loader). After 1.5 s it no longer blocks.
    var navigatingType = 'c2f:distributed:navigating';
    var navigatingShowMs = 120;
    var navigatingFreeMs = 1500;
    var navigatingMaxMs = 8000;
    // Above the iframe, below the parent's top bar (`sticky top-0 z-20`) and its dropdowns.
    var navigatingZ = 10;
    var parentFeatureList = ['module', 'fit', 'navloading'];
    // REQ-362 (CA-1): the parent's own fixed layers opt out of the Editbar's offset (dashboard.toolbar.js
    // pushes `top` of every fixed element down by the bar's height, which moved the shade and its hole).
    var viewportAttr = 'data-c2f-viewport-positioned';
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
    // REQ-445: the panel's reading (user preference or system) when controles.js is here; this file also runs without it.
    function reducedMotion() {
        var motion = window.c2fControles && window.c2fControles.movimento;
        if (motion) return motion.reduzido();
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
            if (message.type === viewportType) {
                if (bridge) bridge.viewport(message);
                return;
            }
            if (message.type === featuresType) {
                if (bridge) bridge.features(message);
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
            return (!isAction(url, rest) && cleanRoute(slug, rest, url.search.slice(1))) || entry;
        }
        function isAction(url, rest) {
            var segments = rest.split('/');
            for (var i = 0; i < segments.length; i++) if (actions.test(segments[i])) return true;
            var unsafe = false;
            url.searchParams.forEach(function (value, key) {
                if (/^(?:opcao|acao|action)$/i.test(key) && actions.test(value)) unsafe = true;
            });
            return unsafe;
        }
        /**
         * REQ-362 (CA-3): route of ANOTHER module under the same run prefix (`{slug, path, query}`), or null.
         * The context of this document serves only its own module: the Central answers 403 to the iframe
         * (blank screen, measured in the Lab with Agendamentos → Agendas). The parent opens it instead.
         */
        function moduleRoute(url) {
            if (!url || url.origin !== loc.origin || url.pathname.indexOf(prefix) !== 0) return null;
            var rest = url.pathname.slice(prefix.length).replace(/\/?$/, '/');
            var other = rest.split('/')[0];
            if (!/^[a-z0-9_-]+$/.test(other) || other === slug || isAction(url, rest)) return null;
            var route = cleanRoute(other, rest, url.search.slice(1));
            return route ? { slug: other, path: route.path, query: route.query } : null;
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
        // REQ-362: what the parent declared (`features` message); nothing until it answers.
        var features = {};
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

        /**
         * REQ-362 (CA-3): a plain left click on a link to another module of this site (its `href` stays
         * the Central's, REQ-338) asks the parent to open that module, once the parent speaks this protocol.
         */
        function openOther(a, ev) {
            if (!shellKnown || !features.module || ev.defaultPrevented || ev.button !== 0 || ev.ctrlKey || ev.metaKey || ev.shiftKey || ev.altKey) return false;
            if (a.hasAttribute('download') || ((a.getAttribute('target') || '').toLowerCase() || '_self') !== '_self') return false;
            var other = moduleRoute(httpUrl((a.getAttribute('href') || '').trim(), loc.href));
            if (!other) return false;
            ev.preventDefault();
            window.parent.postMessage({ type: moduleType, slug: other.slug, path: other.path, query: other.query }, parentUrl.origin);
            return true;
        }

        // Left click without modifiers: the iframe navigates to its own address. The address goes back on
        // the link during the event, so the browser and any handler that reads `href` see the central one.
        window.addEventListener('click', function (ev) {
            var a = link(ev.target);
            var pair = a && links.get(a);
            if (!pair && a && openOther(a, ev)) return;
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
            // REQ-369 (BL-093): while this document leaves, the parent's navigation cover (over the iframe
            // only) draws the only spinner: the own page loading is hidden and no longer reported, so the
            // parent drops its BL-058 cover, which would hold the menu and the top bar.
            var counted = navActive ? 0 : own.length;
            var now = leaving || counted > 0;
            var full = now && leaving && leavingFull;
            for (var i = 0; i < own.length; i++) own[i].style.visibility = full || navActive ? 'hidden' : '';
            var hasOwn = counted > 0;
            if (now === loading && full === loadingFull && hasOwn === loadingOwn) return;
            loading = now;
            loadingFull = full;
            loadingOwn = hasOwn;
            window.parent.postMessage({ type: loadingType, active: loading, full: full, own: hasOwn }, parentUrl.origin);
        }
        window.addEventListener('submit', function (ev) {
            var form = ev.target;
            if (!form || form.tagName !== 'FORM') return;
            var submitter = ev.submitter && typeof ev.submitter.getAttribute === 'function' ? ev.submitter : null;
            var target = ((submitter && submitter.getAttribute('formtarget')) || form.getAttribute('target') || '').toLowerCase();
            if (target && target !== '_self') return;
            // `method="dialog"` only closes a <dialog>: the document stays.
            if (((submitter && submitter.getAttribute('formmethod')) || form.getAttribute('method') || '').toLowerCase() === 'dialog') return;
            // After every handler ran: AJAX forms cancel the native submit and keep their own overlay.
            window.setTimeout(function () {
                if (ev.defaultPrevented || leaving) return;
                // REQ-369 (BL-093): a parent that speaks `navloading` covers the iframe only (menu stays free).
                if (navigatingOn()) {
                    navigatingStart();
                    return;
                }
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
        /**
         * REQ-369 (BL-093): this document is about to be replaced (a plain click on a link, a form that
         * leaves, an unload). Only when the parent declared `navloading`; a parent that did not keeps its
         * previous behaviour. Every case is checked after the page's own handlers (`defaultPrevented`).
         */
        var navActive = false;
        var navTimer = 0;
        var navStartedAt = 0;
        function navigatingOn() { return shellKnown && !!features.navloading; }
        function navigatingStart(left) {
            if (!navigatingOn()) return;
            if (navActive) {
                if (left) window.parent.postMessage({ type: navigatingType, active: true, doc: docId, left: true }, parentUrl.origin);
                return;
            }
            navActive = true;
            navStartedAt = Date.now();
            window.clearTimeout(navTimer);
            // Never stuck: an answer that turns into a download keeps this document and sends no `load`.
            navTimer = window.setTimeout(navigatingEnd, navigatingMaxMs);
            syncLoading();
            var message = { type: navigatingType, active: true, doc: docId };
            if (left) message.left = true;
            window.parent.postMessage(message, parentUrl.origin);
        }
        function navigatingEnd() {
            if (!navActive) return;
            navActive = false;
            window.clearTimeout(navTimer);
            syncLoading();
            window.parent.postMessage({ type: navigatingType, active: false, doc: docId }, parentUrl.origin);
        }
        function frameTarget(el) {
            var own = el.getAttribute('target');
            if (own === null) {
                var baseEl = doc.querySelector('base[target]');
                own = baseEl ? baseEl.getAttribute('target') : '';
            }
            return String(own || '').toLowerCase();
        }
        window.addEventListener('click', function (ev) {
            if (!navigatingOn() || navActive || ev.button !== 0 || ev.ctrlKey || ev.metaKey || ev.shiftKey || ev.altKey) return;
            var a = ev.target && typeof ev.target.closest === 'function' ? ev.target.closest('a[href], area[href]') : null;
            if (!a || a.hasAttribute('download')) return;
            var target = frameTarget(a);
            if (target && target !== '_self') return;
            // Read now: REQ-338 puts the parent's address back on the link right after the event.
            var raw = (a.getAttribute('href') || '').trim();
            if (!raw || raw.charAt(0) === '#') return;
            var url = httpUrl(raw, loc.href);
            // `javascript:`, `mailto:`, `tel:` and the like never replace the document.
            if (!url) return;
            if (url.hash && url.origin === loc.origin && url.pathname === loc.pathname && url.search === loc.search) return;
            window.setTimeout(function () { if (!ev.defaultPrevented) navigatingStart(); }, 0);
        });
        window.addEventListener('beforeunload', function (ev) {
            if (!navigatingOn() || navActive) return;
            navigatingStart();
            // A page that asks "leave this page?" keeps the document if the user stays.
            window.setTimeout(function () {
                if (ev.defaultPrevented || (typeof ev.returnValue === 'string' && ev.returnValue !== '')) navigatingEnd();
            }, 0);
        });
        // The document really goes: the parent may now end the cover at the iframe's next `load`.
        window.addEventListener('pagehide', function () { navigatingStart(true); });
        // Still here and used (a download, a 204, a cancelled navigation; the parent's cover stops blocking
        // after 1.5 s): the first click or key in this document ends the cover. Not a pointerdown: a finger
        // scrolling over the iframe while the server answers sends one, never a click. Not before 1.5 s: a
        // double click (or Enter twice) on the link that started it is the same navigation.
        function navigatingUsed(ev) {
            if (!navActive || Date.now() - navStartedAt < navigatingFreeMs) return;
            if (ev.type === 'keydown' && (ev.repeat || /^(?:Shift|Control|Alt|Meta|AltGraph|CapsLock|OS)$/.test(String(ev.key)))) return;
            navigatingEnd();
        }
        doc.addEventListener('click', navigatingUsed, { capture: true, passive: true });
        doc.addEventListener('keydown', navigatingUsed, { capture: true, passive: true });
        // Back to this document from the back-forward cache: nothing is loading any more.
        window.addEventListener('pageshow', function (ev) { if (ev.persisted) navigatingEnd(); });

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

        // REQ-362 (CA-2): height of this document for the parent, which sizes the iframe to it (one scroll,
        // the parent's). Measured with `html`/`body` (and `min-h-screen` boxes) free of the viewport's
        // height for one synchronous read, so the frame also shrinks. An overflow beyond the iframe (an
        // absolute dropdown) holds a floor while that overflow is still on the page (re-measured on DOM
        // changes, never dropped blindly), so the two never chase each other. A document that grows with
        // the iframe itself (100vh boxes) or keeps reversing (grow/shrink) stops the fit and keeps its own
        // scroll; after 2 s of calm (or the next `load`) the fit is tried once more. Steady growth, such as
        // a 500 ms accordion, is not a reversal. Only for a parent that declared `fit`; the scrollbar
        // hides once it answered (`viewport`).
        var fit = null;
        var fitCss = 'html[data-c2f-fit]{scrollbar-width:none}html[data-c2f-fit]::-webkit-scrollbar{display:none}'
            // Shades still cover the whole iframe; their content is centred in the visible part.
            // Only centred shades (`[data-c2f-modal]` with `items-center`); `data-c2f-fit-livre` opts out.
            + 'html[data-c2f-fit] :is(.c2fc-overlay,[data-c2f-modal].items-center,.c2fc-carregando.c2fc-pagina):not([data-c2f-fit-livre]){box-sizing:border-box;'
            + 'padding-top:calc(var(--c2f-vp-top,0px) + 16px)!important;padding-bottom:calc(var(--c2f-vp-bottom,0px) + 16px)!important}'
            + 'html[data-c2f-fit] dialog:modal:not([data-c2f-drawer]){inset-block:var(--c2f-vp-top,0px) var(--c2f-vp-bottom,0px)!important;'
            + 'max-height:calc(var(--c2f-vp-h,100dvh) - 32px)!important}'
            + 'html[data-c2f-fit] dialog:modal[data-c2f-drawer]{inset-block:var(--c2f-vp-top,0px) auto!important;'
            + 'height:var(--c2f-vp-h,100dvh)!important;max-height:var(--c2f-vp-h,100dvh)!important}'
            + 'html[data-c2f-fit] dialog[data-c2f-dialogo="fullscreen"]{height:calc(var(--c2f-vp-h,100dvh) - 32px)!important}'
            + 'html[data-c2f-fit] .c2fc-ponte-modal{max-height:calc(var(--c2f-vp-h,100vh) - 32px)!important}';
        var probeCss = 'html,body{height:auto!important;min-height:0!important}'
            + '.min-h-screen,.min-h-dvh,.min-h-svh,.min-h-lvh{min-height:0!important}';
        function px(v) { return (parseFloat(v) || 0); }
        function startFit() {
            if (fit || typeof window.ResizeObserver !== 'function' || !doc.body) return;
            var host = doc.head || doc.documentElement;
            var style = doc.createElement('style');
            style.textContent = fitCss;
            var probe = doc.createElement('style');
            probe.textContent = probeCss;
            host.appendChild(style);
            host.appendChild(probe);
            probe.disabled = true;
            fit = { on: true, shown: false, style: style, probe: probe, frame: 0, sent: 0, floor: 0, recheck: false, inner: 0, over: 0, same: 0, dir: 0, flips: [], vp: null, pointer: 0, retried: false, retry: 0 };
            fit.ro = new window.ResizeObserver(scheduleFit);
            observeFit();
            window.addEventListener('load', function () {
                if (fit && !fit.on) resumeFit();
                else scheduleFit();
            });
            doc.addEventListener('pointerdown', function () { if (fit) fit.pointer = Date.now(); }, { capture: true, passive: true });
            // Focus by keyboard or script, anchors and scrollIntoView move the parent (the frame no longer scrolls).
            doc.addEventListener('focusin', function (ev) {
                if (fit && Date.now() - fit.pointer > 600) reveal(ev.target, 'nearest');
            });
            window.addEventListener('hashchange', revealHash);
            var proto = window.Element && window.Element.prototype;
            ['scrollIntoView', 'scrollIntoViewIfNeeded'].forEach(function (name) {
                var original = proto && proto[name];
                if (typeof original !== 'function') return;
                proto[name] = function (arg) {
                    var result = original.apply(this, arguments);
                    var el = this;
                    // Inside an open modal the box already sits in the visible part: the parent stays put.
                    if (insideModal(el)) return result;
                    var block = name === 'scrollIntoViewIfNeeded' ? (arg === false ? 'nearest' : 'center')
                        : arg === false ? 'end' : (arg && typeof arg === 'object' && typeof arg.block === 'string' ? arg.block : 'start');
                    var smooth = !!(arg && typeof arg === 'object' && arg.behavior === 'smooth');
                    if (!smooth) reveal(el, block);
                    else afterScroll(function () { reveal(el, block, true); });
                    return result;
                };
            });
            scheduleFit();
        }
        function observeFit() {
            fit.ro.observe(doc.documentElement);
            fit.ro.observe(doc.body);
            for (var c = doc.body.firstElementChild; c; c = c.nextElementSibling) fit.ro.observe(c);
        }
        function insideModal(el) {
            try { return !!(el && el.closest && el.closest('dialog:modal, .c2fc-overlay, [data-c2f-modal]')); } catch (e) {
                return !!(el && el.closest && el.closest('dialog[open], .c2fc-overlay, [data-c2f-modal]'));
            }
        }
        /** After a smooth scroll of the frame's own boxes (scrollend, at most 600 ms), measure once. */
        function afterScroll(done) {
            var finished = false;
            var timer;
            var end = function () {
                if (finished) return;
                finished = true;
                window.clearTimeout(timer);
                doc.removeEventListener('scrollend', end, true);
                done();
            };
            doc.addEventListener('scrollend', end, true);
            timer = window.setTimeout(end, 600);
        }
        /** Bottom of what overflows the content (open dropdowns), outside fixed layers; 0 for none. */
        function overflowBottom(natural) {
            var all = doc.body ? doc.body.getElementsByTagName('*') : [];
            var bottom = 0;
            var sy = window.scrollY || 0;
            for (var i = 0; i < all.length; i++) {
                var r = all[i].getBoundingClientRect();
                var b = r.bottom + sy;
                if (b <= natural + 1 || b <= bottom || (!r.width && !r.height)) continue;
                var fixed = false;
                for (var n = all[i]; n && n !== doc.body; n = n.parentElement) {
                    if (window.getComputedStyle(n).position === 'fixed') { fixed = true; break; }
                }
                if (!fixed) bottom = b;
            }
            return bottom;
        }
        function scheduleFit() {
            if (!fit || !fit.on || fit.frame) return;
            var raf = window.requestAnimationFrame || function (fn) { return window.setTimeout(fn, 16); };
            fit.frame = raf(measureFit);
        }
        function measureFit() {
            if (!fit) return;
            fit.frame = 0;
            if (!fit.on) return;
            var root = doc.documentElement;
            var natural, scroll;
            var inner = window.innerHeight;
            fit.probe.disabled = false;
            try {
                var cs = window.getComputedStyle(root);
                natural = root.getBoundingClientRect().height + px(cs.marginTop) + px(cs.marginBottom);
                scroll = root.scrollHeight;
                // The floor stays while its overflow is still there (a hover or a key on an open dropdown).
                if (fit.recheck && fit.floor && scroll <= inner + 1) fit.floor = Math.ceil(overflowBottom(natural));
            } finally {
                fit.probe.disabled = true;
            }
            fit.recheck = false;
            if (scroll > inner + 1) fit.floor = Math.max(fit.floor, scroll);
            var height = Math.ceil(Math.max(natural, fit.floor));
            if (!(height > 0) || Math.abs(height - fit.sent) < 1) return;
            if (height > inner && fit.inner && inner !== fit.inner && Math.abs(height - inner - fit.over) <= 1) fit.same++;
            else fit.same = 0;
            fit.inner = inner;
            fit.over = height - inner;
            // Only reversals count (grow after shrink or the opposite): a steady transition never stops the fit.
            var now = Date.now();
            var dir = !fit.sent ? 0 : (height > fit.sent ? 1 : -1);
            fit.flips = fit.flips.filter(function (t) { return now - t < 2000; });
            if (dir && fit.dir && dir !== fit.dir) fit.flips.push(now);
            if (dir) fit.dir = dir;
            if (fit.same >= 2 || fit.flips.length > 8 || height > 100000) {
                stopFit();
                return;
            }
            fit.sent = height;
            window.parent.postMessage({ type: heightType, height: height }, parentUrl.origin);
        }
        function stopFit() {
            fit.on = false;
            fit.shown = false;
            fit.ro.disconnect();
            var root = doc.documentElement;
            root.removeAttribute('data-c2f-fit');
            ['--c2f-vp-top', '--c2f-vp-h', '--c2f-vp-bottom', '--c2fc-avisos-base'].forEach(function (name) { root.style.removeProperty(name); });
            window.parent.postMessage({ type: heightType, height: 0 }, parentUrl.origin);
            if (!fit.retried) fit.retry = window.setTimeout(resumeFit, 2000);
        }
        /** One more try after the stop (2 s of calm or the next `load`); a second stop is final. */
        function resumeFit() {
            if (!fit || fit.on || fit.retried) return;
            window.clearTimeout(fit.retry);
            fit.retried = true;
            fit.on = true;
            fit.sent = 0;
            fit.floor = 0;
            fit.same = 0;
            fit.inner = 0;
            fit.dir = 0;
            fit.flips = [];
            observeFit();
            scheduleFit();
        }
        /** The parent's answer: the visible part of the iframe (`top`, `height`, CSS px of the iframe). */
        function fitViewport(message) {
            if (!fit || !fit.on) return;
            var top = Number(message.top);
            var height = Number(message.height);
            if (!isFinite(top) || !isFinite(height) || top < 0 || height < 0 || top > 200000 || height > 200000) return;
            fit.vp = { top: top, height: height };
            placeViewport();
            if (!fit.shown) {
                fit.shown = true;
                doc.documentElement.setAttribute('data-c2f-fit', '');
                window.addEventListener('resize', placeViewport);
                revealHash();
            }
        }
        /** The bottom gap depends on the iframe's own height, which may change after the parent's message. */
        function placeViewport() {
            if (!fit || !fit.on || !fit.vp) return;
            var root = doc.documentElement;
            var top = fit.vp.top;
            var height = fit.vp.height;
            var bottom = Math.max(0, window.innerHeight - top - height);
            root.style.setProperty('--c2f-vp-top', top + 'px');
            root.style.setProperty('--c2f-vp-h', Math.max(1, height) + 'px');
            root.style.setProperty('--c2f-vp-bottom', bottom + 'px');
            // Toasts of controles.js (`.c2fc-avisos`) sit at the bottom of the visible part.
            root.style.setProperty('--c2fc-avisos-base', (bottom + 16) + 'px');
        }
        function reveal(el, align, smooth) {
            if (!fit || !fit.on || !fit.shown || !el || typeof el.getBoundingClientRect !== 'function') return;
            var r = el.getBoundingClientRect();
            if (!r || (!r.width && !r.height)) return;
            var message = { type: revealType, top: r.top, bottom: r.bottom, align: /^(?:start|center|end|nearest)$/.test(align) ? align : 'nearest' };
            if (smooth) message.smooth = true;
            window.parent.postMessage(message, parentUrl.origin);
        }
        function revealHash() {
            var id = loc.hash ? loc.hash.slice(1) : '';
            if (!id) return;
            try { id = decodeURIComponent(id); } catch (e) { /* raw id */ }
            var target = doc.getElementById(id) || doc.getElementsByName(id)[0];
            if (target) reveal(target, 'start');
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
                    if (fit && fit.on && node.nodeType === 1 && node.parentNode === doc.body) fit.ro.observe(node);
                    if (node.nodeType === 1 && (node.tagName === 'DIALOG' || node.classList.contains(overlayClass) || node.hasAttribute(modalAttr)
                        || node.querySelector('dialog, .' + overlayClass + ', [' + modalAttr + ']'))) dialogs = true;
                }
                if (record.removedNodes.length) dialogs = true;
            }
            if (dialogs) syncBackdrop();
            syncLoading();
            if (fit && fit.on) {
                // A DOM change re-measures the overflow behind the floor (an open dropdown) and the height.
                fit.recheck = true;
                scheduleFit();
            }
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
                var first = !shellKnown;
                shellKnown = true;
                report(null, 'replace');
                if (first) window.parent.postMessage({ type: featuresType }, parentUrl.origin);
            },
            features: function (message) {
                if (!shellKnown || !Array.isArray(message.features)) return;
                message.features.forEach(function (name) { if (typeof name === 'string' && name.length < 32) features[name] = true; });
                if (features.fit) startFit();
            },
            viewport: fitViewport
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

    // REQ-362 (CA-2): the iframe takes the height its document reports (at least down to the bottom of
    // the window) and this page scrolls; without reports (older Central, a page without this script)
    // the CSS height and the iframe's own scroll stay. The visible part of the iframe, below the fixed
    // and sticky bars of this page (Editbar, admin top bar), goes back to the iframe after each scroll
    // or resize (one message per frame, only when it changed).
    var fitHeight = 0;
    var readySinceLoad = false;
    var bars = null;
    var barsAt = 0;
    var viewportFrame = 0;
    var viewportSent = '';
    var fitWatching = false;
    /** Bottom edge (viewport px) of the bars stuck at the top of this page over the iframe's columns. */
    function barsBottom(r) {
        // Rebuilt at most every 1.5 s (bars added later, such as the Editbar) and on resize.
        if (!bars || Date.now() - barsAt > 1500) {
            bars = [];
            barsAt = Date.now();
            var all = document.body ? document.body.querySelectorAll('*') : [];
            for (var i = 0; i < all.length; i++) {
                var el = all[i];
                if (el.contains(panel) || el === shade || el === loader || /\bc2f-distributed-/.test(el.className)) continue;
                var position = window.getComputedStyle(el).position;
                if (position === 'fixed' || position === 'sticky') bars.push(el);
            }
        }
        var edge = 0;
        for (var changed = true, pass = 0; changed && pass < 4; pass++) {
            changed = false;
            for (var j = 0; j < bars.length; j++) {
                var b = bars[j].getBoundingClientRect();
                if (b.height <= 0 || b.height > window.innerHeight / 2 || b.right <= r.left || b.left >= r.right) continue;
                if (b.top <= edge + 1 && b.bottom > edge) { edge = b.bottom; changed = true; }
            }
        }
        return edge;
    }
    function fillHeight() {
        var r = panel.getBoundingClientRect();
        return Math.max(0, Math.floor(window.innerHeight - (r.top + (window.scrollY || 0))));
    }
    function applyHeight(height) {
        if (!(height > 0)) {
            if (!fitHeight) return;
            fitHeight = 0;
            viewportSent = '';
            panel.style.height = '';
            panel.removeAttribute('data-c2f-fit');
            watchFit(false);
            return;
        }
        fitHeight = Math.min(100000, Math.ceil(height));
        panel.style.height = Math.max(fitHeight, fillHeight()) + 'px';
        panel.setAttribute('data-c2f-fit', '');
        watchFit(true);
        sendViewport();
    }
    function sendViewport() {
        viewportFrame = 0;
        if (!fitHeight) return;
        var r = panel.getBoundingClientRect();
        var top = Math.min(r.height, Math.max(0, barsBottom(r) - r.top));
        var end = Math.max(top, Math.min(r.height, window.innerHeight - r.top));
        var message = { type: viewportType, top: Math.round(top), height: Math.round(end - top) };
        var key = message.top + ':' + message.height;
        if (key === viewportSent) return;
        viewportSent = key;
        panel.contentWindow.postMessage(message, central.origin);
    }
    function scheduleViewport() {
        if (!fitHeight || viewportFrame) return;
        viewportFrame = (window.requestAnimationFrame || function (fn) { return window.setTimeout(fn, 16); })(sendViewport);
    }
    function refitOnResize() {
        bars = null;
        if (fitHeight) panel.style.height = Math.max(fitHeight, fillHeight()) + 'px';
        scheduleViewport();
    }
    function watchFit(on) {
        if (on === fitWatching) return;
        fitWatching = on;
        var method = on ? 'addEventListener' : 'removeEventListener';
        window[method]('scroll', scheduleViewport, { capture: true, passive: true });
        window[method]('resize', refitOnResize);
    }
    /** Scrolls this page so a box of the iframe (`top`/`bottom` in the iframe's px) is in its visible part. */
    function revealBox(message) {
        var top = Number(message.top);
        var bottom = Number(message.bottom);
        if (!fitHeight || !isFinite(top) || !isFinite(bottom) || bottom < top || Math.abs(top) > 200000 || Math.abs(bottom) > 200000) return;
        var r = panel.getBoundingClientRect();
        var start = barsBottom(r);
        var end = window.innerHeight;
        var a = r.top + top;
        var b = r.top + bottom;
        var view = end - start;
        var dy = 0;
        if (message.align === 'start') dy = a - start;
        else if (message.align === 'end') dy = b - end;
        else if (message.align === 'center') dy = (a + b) / 2 - (start + end) / 2;
        else if (a < start || b > end) {
            // `nearest` (CSSOM): the closest edge, or the start of a box taller than the visible part.
            var tall = b - a > view;
            dy = (a < start) !== tall ? a - start : b - end;
        }
        if (Math.abs(dy) < 1) return;
        if (message.smooth === true && !reducedMotion()) window.scrollBy({ top: Math.round(dy), behavior: 'smooth' });
        else window.scrollBy(0, Math.round(dy));
    }
    /** A new document of the iframe starts at its top, like any page (this page was scrolled into the old one). */
    function frameTop() {
        if (!fitHeight) return;
        var r = panel.getBoundingClientRect();
        var start = barsBottom(r);
        if (r.top < start) window.scrollBy(0, Math.round(r.top - start));
    }
    /** REQ-362 (CA-3): another module of this site, asked by the iframe, opens in this page. */
    function openModule(message) {
        if (!shell || typeof message.slug !== 'string' || message.slug === slug || !/^[a-z0-9_-]+$/.test(message.slug)) return;
        var route = cleanRoute(message.slug, message.path, message.query);
        if (!route) return;
        var url = new URL(route.path, shell);
        if (url.origin !== shell.origin || url.pathname.indexOf(shell.pathname + message.slug + '/') !== 0) return;
        url.search = route.query;
        window.location.assign(url.href);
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
        // REQ-362: with the iframe taller than the window, the bars of this page scrolled over it are
        // shaded too (the hole is only the visible part of the iframe).
        var top = devicePx(fitHeight ? Math.max(r.top, barsBottom(r)) : r.top, true);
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
        placeNavigating();
    }
    var watching = false;
    var resizer = null;
    /** Resize, scroll and the iframe's own size reposition the hole while a shade or the loader is shown. */
    function syncWatch() {
        var need = !!(shade || leavingShade || loader || navCover);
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
            shade.setAttribute(viewportAttr, '');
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
            placeNavigating();
            return;
        }
        if (!loader) {
            var controls = window.c2fControles;
            loader = document.createElement('div');
            loader.className = 'c2fc-carregando c2fc-pagina c2f-distributed-loading';
            loader.setAttribute('role', 'status');
            loader.setAttribute(viewportAttr, '');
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
        placeNavigating();
        // Never stuck: a submit that answers with a download keeps the document and sends no `load`.
        loaderTimer = window.setTimeout(function () { syncLoader(false); }, 8000);
    }

    // REQ-369 (BL-093): while the iframe leaves for another screen, a cover over the visible part of the
    // iframe only (below the bars stuck over it), so the menu and the top bar stay free to change module.
    // It shows after a short delay (a fast screen never blinks) and stays under the parent's own bars and
    // their dropdowns (the top bar is `sticky z-20`). Its spinner sits in the middle of that part. REQ-358:
    // one spinner on screen, so it draws none while another page loading of this page shows its own.
    // After 1.5 s it no longer blocks (an answer that became a download, a 204 or a cancelled navigation
    // never sends `load`): the first pointer or key in the iframe ends it. Ends with the next document
    // (`ready`; `load` only once the old document said it left), the iframe's `active: false` or after 8 s.
    var nav = null;
    var navCover = null;
    var navSpinner = null;
    var navEnded = [];
    function retireDoc(id) {
        if (id && navEnded.indexOf(id) < 0) navEnded = navEnded.concat(id).slice(-8);
    }
    /** Another visible page-loading spinner on this page (controles.js or the BL-058 cover). */
    function otherSpinner() {
        var all = document.querySelectorAll('.c2fc-carregando.c2fc-pagina .c2fc-giro');
        for (var i = 0; i < all.length; i++) {
            if (navCover && navCover.contains(all[i])) continue;
            var hidden = false;
            for (var n = all[i]; n && n !== document.body; n = n.parentElement) {
                if (n.hidden || n.style.display === 'none' || n.style.visibility === 'hidden') { hidden = true; break; }
            }
            if (!hidden) return true;
        }
        return false;
    }
    function placeNavigating() {
        if (!navCover) return;
        var r = panel.getBoundingClientRect();
        var top = Math.max(0, r.top, barsBottom(r));
        var bottom = Math.min(r.bottom, window.innerHeight);
        var left = Math.max(0, r.left);
        var right = Math.min(r.right, window.innerWidth);
        var s = navCover.style;
        s.top = top + 'px';
        s.left = left + 'px';
        s.width = Math.max(0, right - left) + 'px';
        s.height = Math.max(0, bottom - top) + 'px';
        navSpinner.style.display = otherSpinner() ? 'none' : '';
    }
    function showNavigating() {
        if (!nav || navCover) return;
        var controls = window.c2fControles;
        navCover = document.createElement('div');
        navCover.className = 'c2f-distributed-navegando';
        navCover.setAttribute('role', 'status');
        navCover.setAttribute('aria-live', 'polite');
        navCover.setAttribute(viewportAttr, '');
        // Geometry and stacking inline (they must hold even before the stylesheet); look in controles.css.
        navCover.style.cssText = 'position:fixed;z-index:' + navigatingZ + ';margin:0;';
        navSpinner = document.createElement('div');
        navSpinner.className = 'c2fc-giro';
        navSpinner.setAttribute('aria-hidden', 'true');
        navCover.appendChild(navSpinner);
        if (controls && typeof controls.texto === 'function') {
            // Read by screen readers inside the live region, invisible on screen.
            var label = document.createElement('span');
            label.style.cssText = 'position:absolute;width:1px;height:1px;margin:-1px;padding:0;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap;border:0;';
            navCover.appendChild(label);
            // A live region inserted already filled may go unannounced: it enters empty and is filled next.
            var text = controls.texto('carregando');
            var owner = navCover;
            window.setTimeout(function () { if (navCover === owner) label.textContent = text; }, 0);
        }
        navCover.addEventListener('click', function (ev) { ev.preventDefault(); ev.stopPropagation(); });
        if (nav.freed) freeNavigating();
        document.body.appendChild(navCover);
        placeNavigating();
        syncWatch();
    }
    /** From now on clicks reach the iframe (whose first pointer or key ends the cover). */
    function freeNavigating() {
        if (!nav) return;
        nav.freed = true;
        if (!navCover) return;
        navCover.style.pointerEvents = 'none';
        navCover.setAttribute('data-c2f-livre', '');
    }
    /**
     * `docId`: the iframe document of a start; `left`: that document said it is leaving (`pagehide`).
     * With `on` false, `docId === true` means the document was replaced (`ready` of the next one).
     */
    function syncNavigating(on, docId, left) {
        if (!on) {
            if (!nav) return;
            // After a timeout or a cancel the same document may leave again.
            // Only at `ready` (the next document speaks first, before it can leave itself) the old one is retired.
            if (docId === true && nav.doc) retireDoc(nav.doc);
            window.clearTimeout(nav.show);
            window.clearTimeout(nav.free);
            window.clearTimeout(nav.end);
            nav = null;
            panel.removeAttribute('aria-busy');
            if (navCover) {
                navCover.remove();
                navCover = null;
                navSpinner = null;
                syncWatch();
            }
            return;
        }
        if (!nav) {
            nav = { doc: '', left: false, freed: false };
            nav.show = window.setTimeout(showNavigating, navigatingShowMs);
            nav.free = window.setTimeout(freeNavigating, navigatingFreeMs);
            nav.end = window.setTimeout(function () { syncNavigating(false); }, navigatingMaxMs);
            panel.setAttribute('aria-busy', 'true');
        }
        if (docId) nav.doc = docId;
        if (left) nav.left = true;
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
        // REQ-369 (BL-093): a document back from the back-forward cache reports again and may leave again.
        if (currentDoc) navEnded = navEnded.filter(function (id) { return id !== currentDoc; });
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
        // A document that never said `ready` (no bridge: login, error page) gets the CSS height back.
        if (!readySinceLoad) applyHeight(0);
        readySinceLoad = false;
        panelBackdrop = null;
        syncShade();
        syncLoader(false);
        // REQ-369: only once the old document left (a `load` of a document still loading is not the next screen).
        if (nav && (nav.left || navEnded.indexOf(nav.doc) >= 0)) syncNavigating(false);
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
        dialog.setAttribute(viewportAttr, '');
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
            if (message.type === readyType) {
                readySinceLoad = true;
                // REQ-369 (BL-093): the next screen is here; the last reported document is gone.
                syncNavigating(false, true);
                retireDoc(currentDoc);
                // A new document waits for its first `viewport` (the last one went to the previous document).
                viewportSent = '';
                frameTop();
                announce();
            }
            else if (message.type === featuresType) panel.contentWindow.postMessage({ type: featuresType, features: parentFeatureList.slice() }, central.origin);
            else if (message.type === heightType && typeof message.height === 'number' && isFinite(message.height) && message.height >= 0) applyHeight(message.height);
            else if (message.type === revealType) revealBox(message);
            else if (message.type === moduleType) openModule(message);
            else if (message.type === backdropType && typeof message.active === 'boolean') {
                panelBackdrop = message.active ? (cssColor(message.color) || defaultShade) : null;
                syncShade(message.dur);
            }
            else if (message.type === navigateType && (message.mode === 'push' || message.mode === 'replace')) navigated(message);
            else if (message.type === loadingType && typeof message.active === 'boolean') syncLoader(message.active, message.full === true, message.own === true);
            else if (message.type === navigatingType && typeof message.active === 'boolean') {
                var navDoc = message.doc === undefined ? '' : message.doc;
                // As in navigated(): a malformed `doc` drops the whole message.
                if (navDoc !== '' && (typeof navDoc !== 'string' || !/^[a-z0-9]{1,32}$/.test(navDoc))) return;
                // A late start of a document already replaced (its unload message after the next `ready`) is dropped.
                if (!message.active) syncNavigating(false);
                else if (!navDoc || navEnded.indexOf(navDoc) < 0) syncNavigating(true, navDoc, message.left === true);
            }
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
