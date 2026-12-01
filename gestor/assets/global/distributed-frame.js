(function () {
    'use strict';
    var parentUrl = document.currentScript.dataset.distributedParent;
    if (window.parent === window || !URL.canParse(parentUrl)) return;
    var parentOrigin = new URL(parentUrl).origin;
    if (parentOrigin === 'null') return;
    document.addEventListener('pointerdown', function () {
        window.parent.postMessage({ type: 'c2f:distributed:pointerdown' }, parentOrigin);
    }, { capture: true, passive: true });
})();
