const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require('@playwright/test');

const targets = [
    { name: 'central', origin: 'https://conn2flow.local', project: 'conn2flow-site-local' },
    { name: 'distribuido', origin: 'https://distribuido-conn2flow.local', project: 'conn2flow-site-distribuido-lab' },
];
const tabs = ['site', 'usuario', 'email', 'linguagem', 'paypal', 'api'];
const output = path.resolve(process.argv[2] || 'temp/req328-browser');
const report = [];

function cookies(target) {
    const host = new URL(target.origin).hostname;
    return fs.readFileSync(`temp/req328-${target.project}.cookies`, 'utf8').split(/\r?\n/)
        .map(line => line.replace(/^#HttpOnly_/, ''))
        .filter(line => line && !line.startsWith('#'))
        .map(line => line.split('\t'))
        .filter(parts => parts.length >= 7)
        .map(([, , path, , , name, value]) => ({ domain: host, path, name, value, secure: true }));
}

async function open(page, target, language) {
    const url = target.origin + (language === 'en' ? '/en' : '') + '/admin-environment/';
    const response = await page.goto(url, { waitUntil: 'domcontentloaded' });
    assert.equal(response.status(), 200);
    assert.equal(page.url(), url);
    await page.locator('.admin-environment .c2fc-select-gatilho').first().waitFor({ state: 'attached' });
}

async function showTab(page, tab) {
    const button = page.locator(`.admin-environment-tab[data-tab="${tab}"]`);
    await button.click();
    assert.equal(await button.getAttribute('aria-selected'), 'true');
    const panel = page.locator(`.admin-environment-panel[data-tab="${tab}"]`);
    await panel.waitFor({ state: 'visible' });
    assert.equal(await page.locator('.admin-environment-panel:visible').count(), 1);
    return panel;
}

async function setSwitch(page, id, checked) {
    const input = page.locator(id);
    if (await input.isChecked() !== checked) {
        await input.locator('..').locator('.c2fc-chave-trilho').click();
    }
    assert.equal(await input.isChecked(), checked);
}

async function select(page, id, value) {
    const field = page.locator(id);
    const option = field.locator(`option[value="${value}"]`);
    const wrapper = field.locator('..');
    await wrapper.getByRole('combobox').click();
    await wrapper.getByRole('option', { name: (await option.textContent()).trim(), exact: true }).click();
    assert.equal(await field.inputValue(), value);
}

async function visual(page, target, evidence) {
    for (const language of ['pt-br', 'en']) {
        for (const width of [1280, 390]) {
            await page.setViewportSize({ width, height: 850 });
            await open(page, target, language);
            for (const tab of tabs) {
                const panel = await showTab(page, tab);
                if (tab === 'usuario') {
                    await setSwitch(page, '#auth_method_google_active', true);
                    await setSwitch(page, '#auth_method_meta_active', true);
                    await panel.locator('#auth-google-section summary').click();
                    await select(page, '#captcha_provider', 'google-recaptcha');
                    await setSwitch(page, '#usuario_recaptcha_active', true);
                    await setSwitch(page, '#usuario_recaptcha_v2_active', true);
                }
                if (tab === 'paypal') await select(page, '#paypal_default', 'padrao');
                const measurements = await panel.evaluate(panel => {
                    const panelBox = panel.getBoundingClientRect();
                    const visible = element => element.getClientRects().length && element.clientWidth > 1;
                    const controls = [...panel.querySelectorAll('input, button, textarea, [role="combobox"], .c2fc-chave-trilho')].filter(visible);
                    const fieldActionRows = [...panel.querySelectorAll('.c2fc-campo .items-stretch')].filter(visible);
                    const groupedSwitches = [...panel.querySelectorAll('.auth-api-profile, .language-active-option')]
                        .map(input => input.closest('label').getBoundingClientRect());
                    return {
                        horizontalOverflow: document.documentElement.scrollWidth - innerWidth,
                        outsidePanel: controls.filter(element => {
                            const bounds = element.getBoundingClientRect();
                            return bounds.left < panelBox.left - 1 || bounds.right > panelBox.right + 1;
                        }).map(element => element.id || element.className),
                        misalignedRows: fieldActionRows.filter(row => {
                            const [field, button] = row.children;
                            return Math.abs(field.getBoundingClientRect().height - button.getBoundingClientRect().height) > 1;
                        }).map(row => row.querySelector('input').id),
                        unstyledFields: controls.filter(element => element.matches('.c2fc-campo-entrada')
                            && getComputedStyle(element).borderRadius !== '8px').map(element => element.id),
                        unresolvedTranslation: /@\[\[|\]\]@/.test(panel.innerText),
                        overlappingSwitches: groupedSwitches.some((box, i) => i > 0 && box.top < groupedSwitches[i - 1].bottom),
                        checkedControls: controls.length,
                    };
                });
                evidence.views.push({ language, width, tab, ...measurements });
                const { checkedControls, ...checks } = measurements;
                assert.ok(checkedControls, `${target.name}/${language}/${width}/${tab}`);
                assert.deepEqual(checks, {
                    horizontalOverflow: 0, outsidePanel: [], misalignedRows: [], unstyledFields: [], unresolvedTranslation: false, overlappingSwitches: false,
                }, `${target.name}/${language}/${width}/${tab}`);
                await page.mouse.move(0, 0);
                await panel.screenshot({
                    path: path.join(output, `${target.name}-${language}-${width}-${tab}.png`),
                    animations: 'disabled',
                    style: 'input:not([type=checkbox]):not([type=radio]), textarea { color: transparent !important; }',
                });
            }
        }
    }
}

async function checkFlows(page, target, evidence) {
    await page.setViewportSize({ width: 390, height: 850 });
    await open(page, target, 'en');
    await showTab(page, 'site');
    const form = page.locator('#form-site');
    assert.equal(await form.locator('#html_sanitize option').count(), 3);
    assert.equal(await form.locator('#html_sanitize_js option').count(), 2);

    const search = form.locator('#site_restricted_profiles_busca');
    const restrictedProfiles = form.locator('#site_restricted_profiles');
    const originalProfiles = await restrictedProfiles.inputValue();
    await search.fill('');
    await search.focus();
    const result = form.locator('.site-restricted-profile-resultado').first();
    await result.waitFor();
    await search.press('Enter');
    assert.notEqual(await restrictedProfiles.inputValue(), originalProfiles);
    await form.locator('.site-restricted-profile-remove').last().click();
    assert.equal(await restrictedProfiles.inputValue(), originalProfiles);
    await search.fill('');
    await search.focus();
    await result.click();
    assert.notEqual(await restrictedProfiles.inputValue(), originalProfiles);
    await form.locator('.site-restricted-profile-remove').last().click();
    assert.equal(await restrictedProfiles.inputValue(), originalProfiles);
    evidence.profileSearch = true;

    const domains = form.locator('#site-domains');
    const originalPrimary = await domains.locator('input[type=radio]:checked').inputValue();
    const parked = 'req328-check.example.com';
    const domainInput = domains.locator('#site-domain-new');
    await domainInput.fill(parked);
    await domains.locator('[data-domain-add]').click();
    const row = domains.locator('li').filter({ hasText: parked });
    await row.getByRole('radio').check();
    assert.equal(await domains.locator('input[type=radio]:checked').inputValue(), parked);
    await row.locator('[data-domain-remove]').click();
    assert.equal(await domains.locator('input[type=radio]:checked').inputValue(), '');
    evidence.domainControls = true;

    const bypass = form.locator('#site-restricted-bypass');
    assert.equal(await bypass.getAttribute('data-state'), 'inativo');
    try {
        await form.locator('#btn-navegador-autorizar').click();
        await page.waitForFunction(() => document.querySelector('#site-restricted-bypass').dataset.state === 'ativo');
    } finally {
        if (await bypass.getAttribute('data-state') === 'ativo') {
            await form.locator('#btn-navegador-revogar').click();
            await page.waitForFunction(() => document.querySelector('#site-restricted-bypass').dataset.state === 'inativo');
        }
    }
    evidence.browserBypassRestored = true;

    let saveRequest;
    let oauthProvider;
    let useOAuthStub = false;
    let smtpRequest = false;
    await page.route('**/admin-environment/', async route => {
        const request = route.request();
        const body = new URLSearchParams(request.postData());
        if (request.method() !== 'POST') return route.continue();
        switch (body.get('ajaxOpcao')) {
        case 'salvar':
            saveRequest = body;
            // Exercise the real write while limiting the request to the single reversible test setting.
            return route.continue({ postData: new URLSearchParams({ ajax: 'sim', ajaxOpcao: 'salvar', site_name: body.get('site_name') }).toString() });
        case 'testar-oauth':
            oauthProvider = body.get('provider');
            assert.ok(body.has('client_id') && body.has('client_secret'));
            return useOAuthStub ? route.fulfill({ json: { status: 'success', message: 'Lab', label: 'Lab' } }) : route.continue();
        case 'testar-email':
            smtpRequest = true;
            return route.fulfill({ json: { status: 'success', message: 'Lab' } });
        default:
            return route.continue();
        }
    });

    const name = form.locator('#site_name');
    const originalName = await name.inputValue();
    assert.notEqual(originalName, 'REQ-328 Lab', 'A previous run left the temporary value in the Lab');
    const save = async value => {
        await name.fill(value);
        const [response] = await Promise.all([
            page.waitForResponse(response => new URLSearchParams(response.request().postData()).get('ajaxOpcao') === 'salvar'),
            page.locator('#btn-salvar').click(),
        ]);
        assert.equal((await response.json()).status, 'success');
        await page.locator('#status-message.c2fc-nota-sucesso').waitFor({ state: 'visible' });
        await open(page, target, 'en');
        assert.ok((await name.inputValue()) === value, 'The real Lab save did not persist the requested setting');
    };
    try {
        await save('REQ-328 Lab');
        assert.equal(saveRequest.get('site_primary_domain'), '');
        for (const key of ['html_sanitize', 'html_sanitize_js', 'languages', 'email_secure', 'paypal_default', 'auth_api_allowed_profiles', 'site_restricted_profiles']) {
            assert.ok(saveRequest.has(key), key);
        }
    } finally {
        await showTab(page, 'site');
        await save(originalName);
        assert.equal(await domains.locator('input[type=radio]:checked').inputValue(), originalPrimary);
    }
    evidence.realSaveRestored = true;

    await showTab(page, 'usuario');
    evidence.oauthProviderChecks = {};
    for (const provider of ['google', 'meta']) {
        await setSwitch(page, `#auth_method_${provider}_active`, true);
        const providerSection = page.locator(`#auth-${provider}-section`);
        await providerSection.locator('summary').click();
        for (const copy of await providerSection.locator('[data-oauth-copy]').all()) {
            await copy.click();
            const id = await copy.getAttribute('data-oauth-copy');
            const clipboardMatches = await page.evaluate(async id => await navigator.clipboard.readText() === document.getElementById(id).value, id);
            assert.ok(clipboardMatches, `Clipboard ${id}`);
        }
        const testButton = providerSection.locator(`[data-oauth-test="${provider}"]`);
        const testStatus = providerSection.locator(`[data-oauth-test-status="${provider}"]`);
        const testConnection = async () => {
            const [response] = await Promise.all([
                page.waitForResponse(response => new URLSearchParams(response.request().postData()).get('ajaxOpcao') === 'testar-oauth'),
                testButton.click(),
            ]);
            assert.equal(oauthProvider, provider);
            return response.json();
        };
        useOAuthStub = false;
        // A successful provider check writes the settings. Use existing verified credentials only.
        if (await testStatus.getAttribute('data-tested') === 'true') {
            const result = await testConnection();
            evidence.oauthProviderChecks[provider] = result.status === 'success' ? 'success' : 'provider-error';
        } else {
            evidence.oauthProviderChecks[provider] = 'no-verified-credentials';
        }
        await providerSection.locator(provider === 'google' ? '#oauth_google_client_id' : '#oauth_meta_app_id').fill('');
        assert.equal((await testConnection()).code, 'missing');
        useOAuthStub = true;
        assert.equal((await testConnection()).status, 'success');
        await providerSection.locator(`[data-oauth-test-status="${provider}"][data-tested="true"]`).waitFor();
    }
    evidence.oauthClipboard = true;
    evidence.oauthMissingCredentialsAndStubSuccess = true;

    await showTab(page, 'linguagem');
    const primary = page.locator('#language_default');
    const defaultLanguage = await primary.inputValue();
    assert.equal(await page.locator(`.language-active-option[value="${defaultLanguage}"]`).isDisabled(), true);
    const next = await primary.locator(`option:not([value="${defaultLanguage}"])`).first().getAttribute('value');
    await select(page, '#language_default', next);
    assert.equal(await page.locator(`.language-active-option[value="${next}"]`).isDisabled(), true);
    assert.equal(await page.locator(`.language-active-option[value="${defaultLanguage}"]`).isDisabled(), false);
    evidence.languageControls = true;

    await showTab(page, 'email');
    await setSwitch(page, '#testar-email-debug', true);
    await page.locator('#btn-testar-email').click();
    await page.waitForFunction(() => document.querySelector('#status-message').textContent === 'Lab');
    assert.equal(smtpRequest, true);
    evidence.smtpAjaxStub = true;
}

async function runTarget(browser, target) {
    const context = await browser.newContext({ ignoreHTTPSErrors: true, permissions: ['clipboard-read', 'clipboard-write'] });
    const evidence = { target: target.name, views: [], errors: [] };
    report.push(evidence);
    try {
        await context.addCookies(cookies(target));
        const page = await context.newPage();
        page.setDefaultTimeout(8000);
        page.on('pageerror', error => evidence.errors.push(error.name));
        page.on('console', message => {
            if (message.type() === 'error') evidence.errors.push('console.error');
        });
        await visual(page, target, evidence);
        await checkFlows(page, target, evidence);
        assert.deepEqual(evidence.errors, []);
    } finally {
        await context.close();
    }
}

(async () => {
    fs.mkdirSync(output, { recursive: true });
    const browser = await chromium.launch();
    try {
        for (const target of targets) await runTarget(browser, target);
    } catch (error) {
        report.push({ failure: error.message });
        process.exitCode = 1;
    } finally {
        fs.writeFileSync(path.join(output, 'lab.json'), JSON.stringify(report, null, 2) + '\n');
        await browser.close();
    }
})();
