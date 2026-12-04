(function () {
    'use strict';
    var config = document.currentScript.dataset;
    var openType = 'c2f:distributed-file-picker-open';
    var selectedType = 'c2f:distributed-file-picker-selected';
    var closedType = 'c2f:distributed-file-picker-closed';

    function httpUrl(value, base) {
        if (typeof value !== 'string' || !value || !URL.canParse(value, base)) return null;
        var url = new URL(value, base);
        return /^https?:$/.test(url.protocol) && !url.username && !url.password ? url : null;
    }

    if (window.parent !== window) {
        var parentUrl = httpUrl(config.distributedParent);
        if (!parentUrl) return;
        document.addEventListener('pointerdown', function () {
            window.parent.postMessage({ type: 'c2f:distributed:pointerdown' }, parentUrl.origin);
        }, { capture: true, passive: true });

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
        window.addEventListener('message', function (ev) {
            var message = ev.data;
            if (ev.origin !== parentUrl.origin || ev.source !== window.parent || !pending || !message || message.id !== pending.id) return;
            if (message.type !== selectedType && message.type !== closedType) return;
            var receive = pending.receive;
            pending = null;
            if (message.type === selectedType) receive(message.data);
        });
        return;
    }

    var localPicker = httpUrl(config.distributedPicker, window.location.href);
    if (!localPicker || localPicker.origin !== window.location.origin) return;
    var panel = document.querySelector('iframe[data-c2f-md-central]');
    var central = panel && httpUrl(panel.dataset.c2fMdCentral);
    if (!central) return;

    var active;
    function finish(type, data) {
        var picker = active;
        active = null;
        picker.dialog.close();
        picker.dialog.remove();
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
        frame.title = message.title;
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
        dialog.showModal();
    }

    window.addEventListener('message', function (ev) {
        if (ev.origin === central.origin && ev.source === panel.contentWindow) {
            var message = ev.data;
            if (message && message.type === openType && Number.isSafeInteger(message.id)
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
