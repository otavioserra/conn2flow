(function startDemoToolbar() {
    'use strict';

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', startDemoToolbar, { once: true });
        return;
    }

    const fetchOriginal = window.fetch.bind(window);
    const mutationNotice = 'c2f-demo:mutation';
    const frame = document.getElementById('c2f-demo-toolbar');
    if (window.top === window && !frame) return;
    let schedule = function () {
        window.top.postMessage(mutationNotice, window.location.origin);
    };

    function observes(method, url) {
        if (!/^(POST|PUT|PATCH|DELETE)$/i.test(method)) return false;
        const target = new URL(url, document.baseURI);
        return target.origin === window.location.origin && !target.pathname.includes('/_api/demo/');
    }

    window.fetch = function (input, init) {
        return fetchOriginal(input, init).then(function (response) {
            if (response.ok && observes(init?.method ?? input?.method ?? 'GET', response.url || input?.url || input)) schedule();
            return response;
        });
    };
    const open = XMLHttpRequest.prototype.open;
    XMLHttpRequest.prototype.open = function (method, url, ...options) {
        const result = open.call(this, method, url, ...options);
        if (observes(method, url)) {
            this.addEventListener('load', function () {
                if (this.status >= 200 && this.status < 400) schedule();
            }, { once: true });
        }
        return result;
    };
    if (!frame) {
        schedule(); // Covers a regular form navigation inside an editor iframe.
        return;
    }

    const settings = frame.dataset;
    const wasm = settings.storage === 'wasm';
    const databaseName = 'conn2flow-demo:' + settings.api;
    const storeName = 'snapshots';
    let database;
    let timer;
    let pending = Promise.resolve();
    let initialized = false;

    function status(key) {
        const output = frame.contentDocument?.querySelector('[data-demo-status]');
        if (output) output.textContent = settings[key];
    }

    function openDatabase() {
        return new Promise(function (resolve, reject) {
            const request = indexedDB.open(databaseName, 1);
            request.onupgradeneeded = () => request.result.createObjectStore(storeName);
            request.onsuccess = () => resolve(request.result);
            request.onerror = () => reject(request.error);
            request.onblocked = () => reject(new Error('indexeddb-blocked'));
        });
    }

    function snapshot(operation, value) {
        return new Promise(function (resolve, reject) {
            const tx = database.transaction(storeName, operation === 'get' ? 'readonly' : 'readwrite');
            const store = tx.objectStore(storeName);
            const request = operation === 'put' ? store.put(value, 'latest') : store[operation]('latest');
            tx.oncomplete = () => resolve(request.result);
            tx.onabort = () => reject(tx.error);
        });
    }

    async function api(operation, backup) {
        const headers = { 'X-CSRF-Token': settings.token, 'X-Demo-Generation': settings.generation };
        if (backup) {
            headers['X-Demo-Signature'] = backup.signature;
            headers['Content-Type'] = 'application/gzip';
        }
        const response = await fetchOriginal(settings.api + operation, {
            method: 'POST', headers, body: backup?.bytes, credentials: 'same-origin',
            redirect: 'error', cache: 'no-store'
        });
        if (!response.ok) throw new Error('demo-snapshot-' + response.status);
        return response;
    }

    async function save() {
        status('saving');
        const response = await api('export-snapshot');
        const backup = { signature: response.headers.get('X-Demo-Signature'), bytes: await response.blob() };
        if (!/^[a-f0-9]{64}$/.test(backup.signature) || backup.bytes.size === 0) throw new Error('demo-snapshot-invalid');
        if (!wasm) await snapshot('put', backup);
        status('saved');
        return backup;
    }

    function run(operation) {
        const execute = () => navigator.locks ? navigator.locks.request(databaseName, operation) : operation();
        pending = pending.then(execute).catch(() => status('error'));
        return pending;
    }

    async function initialize() {
        if (wasm) {
            initialized = true;
            status('saved');
            return;
        }
        status('saving');
        database = await openDatabase();
        if (settings.fresh === '1') {
            const backup = await snapshot('get');
            if (backup) {
                await api('restore-snapshot', backup);
                window.location.reload();
                return;
            }
        }
        initialized = true;
        await save();
    }

    schedule = function (immediately) {
        if (!initialized) return;
        if (wasm) return status('saved');
        window.clearTimeout(timer);
        timer = window.setTimeout(() => run(save), immediately === true ? 0 : 450);
    };
    window.addEventListener('message', function (event) {
        if (event.origin === window.location.origin && event.data === mutationNotice) schedule();
    });
    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'hidden') schedule(true);
    });

    function setup() {
        const doc = frame.contentDocument;
        if (!doc?.querySelector('[data-demo-status]') || doc.documentElement.dataset.demoInitialized) return;
        doc.documentElement.dataset.demoInitialized = '1';
        const bar = doc.querySelector('[data-demo-bar]');
        function resize() {
            frame.style.height = Math.ceil(bar.getBoundingClientRect().height) + 'px';
        }
        resize();
        // ResizeObserver belongs to the document that lays out the toolbar.
        if (window.ResizeObserver) new window.ResizeObserver(resize).observe(bar);
        window.addEventListener('resize', resize);
        doc.querySelector('[data-demo-reset]').addEventListener('click', function () {
            if (!window.confirm(settings.confirm)) return;
            window.clearTimeout(timer);
            run(async function () {
                initialized = false;
                await api('reset');
                if (database) await snapshot('delete');
                window.location.reload();
            });
        });
        doc.querySelector('[data-demo-export]').addEventListener('click', function () {
            run(async function () {
                if (!initialized) return;
                const backup = await save();
                const data = new Blob(['C2F-DEMO-SNAPSHOT/1\n' + backup.signature + '\n', backup.bytes],
                    { type: 'application/octet-stream' });
                const url = URL.createObjectURL(data);
                const link = document.createElement('a');
                link.href = url;
                link.download = 'conn2flow.c2fdemo';
                link.click();
                window.setTimeout(() => URL.revokeObjectURL(url), 60000);
            });
        });
        run(initialize);
    }

    frame.addEventListener('load', setup);
    setup();
})();
