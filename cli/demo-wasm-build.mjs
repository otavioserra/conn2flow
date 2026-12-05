import { build } from 'esbuild';
import { createHash, createPublicKey } from 'node:crypto';
import { mkdir, readFile, rename, writeFile } from 'node:fs/promises';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('../', import.meta.url));
const [output, language] = process.argv.slice(2);
const engine = join(root, 'node_modules/@php-wasm/web-8-4/asyncify');
const wasm = await readFile(join(engine, '8_4_28/php_8_4.wasm'));
const engineHash = createHash('sha256').update(wasm).digest('hex');
const engineFile = 'php-' + engineHash + '.wasm';
const source = join(root, 'gestor/demo-wasm');

function publicUrl(value) {
    if (!value) return '';
    const url = new URL(value);
    if (url.protocol !== 'https:' && !(url.protocol === 'http:' && ['localhost', '127.0.0.1'].includes(url.hostname))
        || url.username || url.password || url.search || url.hash) {
        throw new Error('Invalid public demo URL');
    }
    return url.href;
}

const cdn = publicUrl(process.env.DEMO_CDN_BASE_URL);
const central = publicUrl(process.env.DEMO_CENTRAL_ENDPOINT);
const modules = (process.env.DEMO_CENTRAL_MODULES ?? '').split(',').filter(Boolean);
const publicKey = process.env.DEMO_CENTRAL_PUBLIC_KEY ?? '';
const action = process.env.DEMO_ACTION_URL ?? '';
if (modules.some((slug) => !/^[a-z0-9-]+$/.test(slug))
    || (modules.length && (!central || !/^[a-zA-Z0-9+/]+=*$/.test(publicKey)))
    || /[\r\n]/.test(action)) {
    throw new Error('Invalid demo deployment configuration');
}
if (publicKey) {
    const der = Buffer.from(publicKey, 'base64');
    const key = createPublicKey({ key: der, format: 'der', type: 'spki' });
    if (key.asymmetricKeyType !== 'rsa' || key.asymmetricKeyDetails.modulusLength < 2048
        || !key.export({ format: 'der', type: 'spki' }).equals(der)) throw new Error('Invalid Central verification key');
}
const result = await build({
    entryPoints: [join(source, 'service-worker.js')],
    bundle: true, platform: 'browser', format: 'esm', target: 'es2023',
    external: ['events', 'worker_threads'],
    alias: { 'c2f-php-loader': join(engine, 'php_8_4.js') },
    define: {
        C2F_WASM_ENGINE: JSON.stringify({ file: engineFile, sha256: engineHash }),
        C2F_WASM_CONFIG: JSON.stringify({ cdn, central, modules, publicKey, action }),
    },
    legalComments: 'inline',
    write: false,
});

async function publish(name, bytes) {
    const target = join(output, name);
    await mkdir(dirname(target), { recursive: true });
    const temporary = target + '.tmp';
    await writeFile(temporary, bytes);
    await rename(temporary, target);
}

await publish(engineFile, wasm);
await publish('PHP-WASM-LICENSE', await readFile(join(engine, '../LICENSE')));
await publish('demo-service-worker.js', result.outputFiles[0].contents);
await publish('demo-boot.js', await readFile(join(source, 'boot.js')));
await publish('index.html', (await readFile(join(source, 'index.html'), 'utf8'))
    .replaceAll('{{lang}}', language)
    .replaceAll('{{loading}}', language === 'en' ? 'Loading the Conn2Flow demo…' : 'Carregando a demonstração do Conn2Flow…')
    .replaceAll('{{error}}', language === 'en' ? 'Could not open the demo. Try again.' : 'Falha ao abrir a demonstração. Tente novamente.'));
await publish('_headers', await readFile(join(source, 'headers')));
