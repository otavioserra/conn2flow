import { loadPHPRuntime, PHP, setPhpIniEntries } from '@php-wasm/universal';
import * as loader from 'c2f-php-loader';
import { openStorage } from './storage.js';
import { centralResponse } from './central.js';

const config = C2F_WASM_CONFIG;
const engine = C2F_WASM_ENGINE;
const shellCache = 'c2f-demo-shell-v1';
const artifactCache = 'c2f-demo-artifacts-v1';
const scope = self.registration.scope;
const origin = new URL(scope).origin;
const centralModules = JSON.stringify(Object.fromEntries(config.modules.map((slug) => [slug, 'central-module'])));
const seedPath = '/gestor/demo-wasm/seed.sqlite';
const databasePath = '/demo/visitor.sqlite';
let php;
let storage;
let state;
let queue = Promise.resolve();

function serialize(operation) {
    const pending = queue.then(operation);
    queue = pending.catch(() => {});
    return pending;
}

function origins() {
    return [...new Set([config.cdn ? config.cdn.replace(/\/?$/, '/') : scope, scope])];
}

async function firstAvailable(operation) {
    for (const base of origins()) {
        try {
            return await operation(base);
        } catch (error) {
            if (base === scope) throw error;
        }
    }
}

async function get(url, options = {}) {
    const response = await fetch(url, {
        credentials: 'omit', redirect: 'error', signal: AbortSignal.timeout(30000), ...options,
    });
    if (!response.ok) throw new Error('Demo artifact unavailable: ' + response.status);
    return response;
}

function descriptor(item, name) {
    if (!/^[0-9a-f]{64}$/.test(item?.sha256 ?? '') || item.file !== name + '-' + item.sha256 + '.pack') {
        throw new Error('Invalid demo artifact');
    }
}

async function manifest() {
    return firstAvailable(async (base) => {
        const response = await get(new URL('manifest.json', base), { cache: 'no-cache' });
        const text = await response.text();
        if (text.length > 65536) throw new Error('Invalid demo manifest size');
        const value = JSON.parse(text);
        if (value.schema !== 1 || !/^[0-9a-f]{64}$/.test(value.version)
            || !['pt-br', 'en'].includes(value.language)) throw new Error('Invalid demo manifest');
        descriptor(value.core, 'core');
        for (const [slug, item] of Object.entries(value.modules)) {
            if (!/^[a-z0-9-]+$/.test(slug) || config.modules.includes(slug)) throw new Error('Invalid public module');
            descriptor(item, slug);
        }
        return value;
    });
}

async function digest(bytes) {
    const hash = new Uint8Array(await crypto.subtle.digest('SHA-256', bytes));
    return Array.from(hash, (byte) => byte.toString(16).padStart(2, '0')).join('');
}

async function artifact(item) {
    const cache = await caches.open(artifactCache);
    const key = new URL(item.file, scope);
    const cached = await cache.match(key);
    if (cached) {
        const bytes = new Uint8Array(await cached.arrayBuffer());
        if (await digest(bytes) === item.sha256) return bytes;
        await cache.delete(key);
    }
    return firstAvailable(async (base) => {
        const response = await get(new URL(item.file, base));
        const bytes = new Uint8Array(await response.arrayBuffer());
        if (await digest(bytes) !== item.sha256) throw new Error('Demo artifact hash mismatch');
        await cache.put(key, new Response(bytes));
        return bytes;
    });
}

function write(path, bytes) {
    php.mkdir(path.slice(0, path.lastIndexOf('/')));
    php.writeFile(path, bytes);
}

async function mount(item, module) {
    const stream = new Blob([await artifact(item)]).stream().pipeThrough(new DecompressionStream('gzip'));
    const files = await new Response(stream).json();
    for (const [path, base64] of Object.entries(files)) {
        if (!/^(?:[a-zA-Z0-9_][a-zA-Z0-9_. @()+-]*\/)*[a-zA-Z0-9_][a-zA-Z0-9_. @()+-]*$/.test(path)
            || (module && !path.startsWith('modulos/' + module + '/') && path !== 'demo-wasm/modules/' + module + '.json')) {
            throw new Error('Invalid demo bundle path');
        }
        write('/gestor/' + path, Uint8Array.fromBase64(base64));
    }
}

function capture(path, files) {
    for (const name of php.listFiles(path)) {
        const child = path + '/' + name;
        if (php.isDir(child)) capture(child, files);
        else if (php.isFile(child)) files[child] = php.readFileAsBuffer(child).slice();
    }
}

async function save(next) {
    const files = {};
    capture('/demo', files);
    const updated = { ...next, files };
    await storage.write(updated);
    state = updated;
}

async function maintain(operation, module = '') {
    const result = await php.run({
        scriptPath: '/gestor/demo-wasm/maintenance.php',
        $_SERVER: { C2F_DEMO_MAINTENANCE: operation, C2F_DEMO_MODULE: module },
    });
    if (result.httpStatusCode !== 200 || result.text !== 'ok') throw new Error(result.errors || 'Demo maintenance failed');
}

async function activate(version, previous, migrate) {
    for (const path of ['/gestor', '/demo']) {
        if (php.isDir(path)) php.rmdir(path, { recursive: true });
        php.mkdir(path);
    }
    await mount(version.core);
    for (const [path, bytes] of Object.entries(previous?.files ?? {})) {
        if (!/^\/demo\/(?:visitor\.sqlite|visitor\.uploads\/.+|visitor\.ready|keys\/(?:publica|privada)\.key)$/.test(path)
            || path.split('/').some((segment) => segment === '..' || segment === '.')) continue;
        write(path, bytes);
    }
    if (!php.isFile(databasePath)) php.writeFile(databasePath, php.readFileAsBuffer(seedPath));
    if (migrate) await maintain('upgrade');
    const installed = previous?.installed ?? [];
    const modules = { ...version.modules };
    for (const slug of installed) {
        const item = version.modules[slug] ?? previous.manifest.modules[slug];
        modules[slug] = item;
        await mount(item, slug);
        if (migrate && version.modules[slug]) await maintain('module', slug);
    }
    return { manifest: { ...version, modules }, installed, cookies: previous?.cookies ?? {} };
}

async function boot(checkUpdate = false) {
    if (php && state && !checkUpdate) return;
    storage ??= await openStorage();
    const previous = state ?? await storage.read();
    let available;
    try {
        available = await manifest();
    } catch (error) {
        if (!previous) throw error;
    }
    if (php && state && (!available || available.version === state.manifest.version)) return;
    if (!php) {
        php = new PHP(await loadPHPRuntime(loader, { wasmBinary: await artifact(engine) }));
        await setPhpIniEntries(php, {
            display_errors: 'Off', log_errors: 'On',
            upload_max_filesize: '16M', post_max_size: '20M', memory_limit: '256M',
        });
        const result = await php.run({ code: '<?php echo implode(",", get_loaded_extensions());' });
        const extensions = result.text.split(',').map((name) => name.toLowerCase());
        for (const name of ['pdo_sqlite', 'sqlite3', 'mbstring', 'gd', 'json', 'openssl', 'hash']) {
            if (!extensions.includes(name)) throw new Error('Missing PHP-WASM extension: ' + name);
        }
    }
    if (available && available.version !== previous?.manifest.version) {
        try {
            // The committed OPFS/IndexedDB state is the backup until the migrated state is published.
            await save(await activate(available, previous, Boolean(previous)));
            return;
        } catch (error) {
            if (!previous) throw error;
            console.warn('Demo update rolled back', error);
        }
    }
    await activate(previous.manifest, previous, false);
    state = previous;
}

function cookiesFromResponse(cookies, headers) {
    for (const value of headers['set-cookie'] ?? []) {
        const [pair, ...attributes] = value.split(';');
        const separator = pair.indexOf('=');
        const name = pair.slice(0, separator);
        if (separator < 1 || !/^_C2F[A-Z0-9_]+$/.test(name)) continue;
        const expiry = attributes.find((attribute) => /^\s*expires=/i.test(attribute));
        if (expiry && Date.parse(expiry.slice(expiry.indexOf('=') + 1)) <= Date.now()
            || attributes.some((attribute) => /^\s*max-age=0$/i.test(attribute))) delete cookies[name];
        else cookies[name] = pair.slice(separator + 1);
    }
}

async function install(slug) {
    const item = state.manifest.modules[slug];
    if (!item) return new Response(null, { status: 404 });
    if (state.installed.includes(slug)) return new Response(null, { status: 204 });
    await mount(item, slug);
    await maintain('module', slug);
    await save({ ...state, installed: [...state.installed, slug] });
    return new Response(null, { status: 204 });
}

async function serve(request, url) {
    await boot();
    const headers = Object.fromEntries(request.headers);
    headers.host = url.host;
    headers.cookie = Object.entries(state.cookies).map(([name, value]) => name + '=' + value).join('; ');
    const readOnly = request.method === 'GET' || request.method === 'HEAD';
    if (!readOnly && (headers.origin && headers.origin !== origin || headers['sec-fetch-site'] === 'cross-site')) {
        return new Response(null, { status: 403 });
    }
    if (!readOnly && Number(headers['content-length']) > 20 * 1024 * 1024) return new Response(null, { status: 413 });
    const body = readOnly ? undefined : new Uint8Array(await request.arrayBuffer());
    if (body?.length > 20 * 1024 * 1024) return new Response(null, { status: 413 });
    const result = await php.run({
        scriptPath: '/gestor/demo-wasm/request.php', method: request.method, headers, body,
        relativeUri: url.pathname + url.search, protocol: url.protocol,
        $_SERVER: {
            REQUEST_URI: url.pathname + url.search, SERVER_PORT: url.port || (url.protocol === 'https:' ? '443' : '80'),
            HTTPS: url.protocol === 'https:' ? 'on' : 'off',
            HTTP_USER_AGENT: headers['user-agent'] ?? 'Conn2Flow Demo',
            C2F_DEMO_HOST: url.hostname, C2F_DEMO_ORIGIN: origin,
            C2F_DEMO_LANGUAGE: state.manifest.language, C2F_DEMO_ACTION_URL: config.action,
            C2F_DEMO_CENTRAL_MODULES: centralModules,
        },
    });
    const output = new Headers();
    for (const [name, values] of Object.entries(result.headers)) {
        if (!['set-cookie', 'x-c2f-demo-central', 'x-c2f-demo-install'].includes(name)) {
            for (const value of values) output.append(name, value);
        }
    }
    if (result.errors) console.warn(result.errors);
    const cookies = { ...state.cookies };
    cookiesFromResponse(cookies, result.headers);
    if (result.headers['x-c2f-demo-install']) return install(result.headers['x-c2f-demo-install'][0]);
    if (!readOnly || !/\.[a-z0-9]+$/i.test(url.pathname) || JSON.stringify(cookies) !== JSON.stringify(state.cookies)) {
        if (url.pathname === '/_api/demo/reset' && result.httpStatusCode === 204) {
            for (const slug of state.installed) await maintain('module', slug);
        }
        await save({ ...state, cookies });
    }
    if (result.headers['x-c2f-demo-central']) {
        const [slug, type] = result.headers['x-c2f-demo-central'][0].split('/');
        return centralResponse(config, slug, type, request.method);
    }
    output.set('X-C2F-Demo-Runtime', 'php-wasm');
    output.set('X-C2F-Demo-Version', state.manifest.version);
    const status = result.httpStatusCode;
    return new Response(request.method === 'HEAD' || [204, 205, 304].includes(status) ? null : result.bytes,
        { headers: output, status });
}

async function shell(request, path) {
    const cache = await caches.open(shellCache);
    const key = new URL(path === '/' ? 'index.html' : path.slice(1), scope);
    try {
        const response = await get(key, { cache: 'no-cache' });
        await cache.put(key, response.clone());
        return response;
    } catch {
        return await cache.match(key) ?? new Response(null, { status: 503 });
    }
}

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(shellCache).then((cache) => cache.addAll(['/index.html', '/demo-boot.js'])));
});
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));
self.addEventListener('message', (event) => {
    if (event.data?.type !== 'demo:boot' || !event.ports[0] || new URL(event.source.url).origin !== origin) return;
    event.waitUntil(serialize(() => boot(true)).then(
        () => event.ports[0].postMessage({ ready: true }),
        (error) => { console.error(error); event.ports[0].postMessage({ ready: false }); },
    ));
});
self.addEventListener('fetch', (event) => {
    const url = new URL(event.request.url);
    if (url.origin !== origin) return;
    if (event.request.method === 'GET' && ['/index.html', '/demo-boot.js'].includes(url.pathname)) {
        event.respondWith(shell(event.request, url.pathname));
        return;
    }
    event.respondWith(serialize(async () => {
        try {
            if (event.request.mode === 'navigate' && ['/dashboard/', '/'].includes(url.pathname) && !event.replacesClientId) {
                await boot(true);
            }
            return await serve(event.request, url);
        } catch (error) {
            console.error(error);
            // Restore the last committed state before accepting another request.
            if (state) await activate(state.manifest, state, false);
            return new Response(null, { status: 503 });
        }
    }));
});
