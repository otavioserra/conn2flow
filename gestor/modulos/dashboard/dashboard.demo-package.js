(function () {
    'use strict';

    const scopes = ['full_demo_plus_user', 'user_only'];

    function setup() {
        const dialog = document.querySelector('[data-demo-package]');
        if (!dialog) return;
        const frame = document.getElementById('c2f-demo-toolbar');
        const input = dialog.querySelector('[data-package-file]');
        const options = dialog.querySelector('[data-package-options]');
        const status = dialog.querySelector('[data-package-status]');
        const labels = dialog.querySelector('[data-package-labels]').dataset;
        const buttons = [...dialog.querySelectorAll('[data-package-choose]')];
        const exporting = dialog.dataset.mode === 'export';
        let operation = 0;
        let busy = false;
        let complete = true;

        function render(summary) {
            complete = summary.escopo !== 'user_only';
            for (const scope of scopes) {
                const list = dialog.querySelector('[data-package-scope="' + scope + '"] [data-package-counts]');
                const rows = Object.entries(summary[scope]).map(([key, group]) => {
                    const li = document.createElement('li');
                    const label = document.createElement('strong');
                    label.textContent = group.total + ' ' + labels[key];
                    li.append(label);
                    if (group.exemplos.length) li.append(document.createTextNode(' · ' + group.exemplos.join(', ')));
                    return li;
                });
                list.replaceChildren(...rows);
            }
            buttons[0].disabled = !complete;
            if (!complete) status.textContent = labels.userScope;
            options.hidden = false;
        }

        async function request(action, scope = '') {
            if (exporting) {
                const api = new URL(frame.dataset.api + 'package-' + action, location.href);
                if (scope) api.searchParams.set('scope', scope);
                const response = await fetch(api, {
                    method: 'POST',
                    headers: { 'X-CSRF-Token': frame.dataset.token, 'X-Demo-Generation': frame.dataset.generation },
                    credentials: 'same-origin', redirect: 'error', cache: 'no-store'
                });
                if (!response.ok) throw new Error('demo-package');
                return action === 'preview' ? response.json() : response.blob();
            }
            const form = new FormData();
            form.append('ajax', 'sim');
            form.append('ajaxOpcao', 'demo-package-' + action);
            form.append('package', input.files[0]);
            form.append('scope', scope);
            const response = await fetch(dialog.dataset.url, {
                method: 'POST', body: form, credentials: 'same-origin', redirect: 'error', cache: 'no-store'
            });
            if (!response.ok) throw new Error('demo-package');
            const reply = await response.json();
            if (reply.status !== 'success') throw new Error('demo-package');
            return reply.data;
        }

        async function preview() {
            const current = ++operation;
            options.hidden = true;
            status.textContent = labels.loading;
            try {
                const summary = await request('preview');
                if (current !== operation) return;
                status.textContent = '';
                render(summary);
            } catch {
                if (current === operation) status.textContent = labels.error;
            }
        }

        function open() {
            if (dialog.open || busy) return;
            status.textContent = '';
            options.hidden = true;
            input.value = '';
            dialog.showModal();
            if (exporting) preview();
        }

        input.addEventListener('change', () => {
            if (input.files.length) preview();
            else {
                operation++;
                options.hidden = true;
                status.textContent = '';
            }
        });
        dialog.addEventListener('close', () => { operation++; });
        dialog.addEventListener('click', (event) => {
            if (event.target === dialog && !busy) {
                const rect = dialog.getBoundingClientRect();
                if (event.clientX < rect.left || event.clientX > rect.right
                    || event.clientY < rect.top || event.clientY > rect.bottom) dialog.close();
            }
        });
        buttons.forEach((button) => button.addEventListener('click', async () => {
            if (busy) return;
            busy = true;
            const scope = button.closest('[data-package-scope]').dataset.packageScope;
            input.disabled = true;
            buttons.forEach((item) => { item.disabled = true; });
            status.textContent = labels.loading;
            try {
                const result = await request(exporting ? 'export' : 'import', scope);
                if (exporting) {
                    const url = URL.createObjectURL(result);
                    const link = document.createElement('a');
                    link.href = url;
                    link.download = 'conn2flow.c2fdemo';
                    link.click();
                    setTimeout(() => URL.revokeObjectURL(url), 60000);
                } else {
                    options.hidden = true;
                    input.value = '';
                }
                status.textContent = result.css ? labels.css : labels.done;
            } catch {
                status.textContent = labels.error;
            } finally {
                busy = false;
                input.disabled = false;
                buttons.forEach((item, index) => { item.disabled = index === 0 && !complete; });
            }
        }));

        if (exporting && frame) {
            const listeners = new WeakSet();
            const bind = () => {
                const button = frame.contentDocument?.querySelector('[data-demo-export]');
                if (!button || listeners.has(button)) return;
                listeners.add(button);
                button.addEventListener('click', open);
            };
            frame.addEventListener('load', bind);
            bind();
        } else {
            document.querySelector('[data-package-open]')?.addEventListener('click', open);
        }
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', setup, { once: true });
    else setup();
})();
