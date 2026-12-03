/* REQ-325: page that ends the social sign-in opened in a popup by the distributed iframe. */
(function () {
    'use strict';
    var script = document.currentScript;
    var destino = script && script.dataset.distributedPopupDone;
    if (!destino) return;
    var url;
    try { url = new URL(destino, window.location.href); } catch (e) { return; }
    // Only an address of this origin is announced, and only to a window of this origin.
    if (url.origin !== window.location.origin) return;
    var opener = null;
    try { opener = window.opener; } catch (e) { opener = null; }
    // Without the opener (the provider's page may cut it), the iframe finds the result by itself.
    if (!opener || opener.closed) return;
    try {
        opener.postMessage({ type: 'c2f:distributed-oauth-done', redirectUrl: url.pathname + url.search }, window.location.origin);
    } catch (e) {
        return;
    }
    window.close();
})();
