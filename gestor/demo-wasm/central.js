const encoder = new TextEncoder();

export async function centralResponse(config, slug, type, method, now = Date.now()) {
    if (!config.modules.includes(slug) || !['html', 'json'].includes(type)) return new Response(null, { status: 404 });
    const url = new URL(config.central);
    url.searchParams.set('module', slug);
    url.searchParams.set('format', type);
    try {
        const response = await fetch(url, {
            credentials: 'omit', redirect: 'error', cache: 'no-store', referrerPolicy: 'no-referrer',
            signal: AbortSignal.timeout(8000),
            headers: { Accept: type === 'html' ? 'text/html' : 'application/json' },
        });
        const mime = type === 'html' ? 'text/html' : 'application/json';
        const timestamp = response.headers.get('X-C2F-Demo-Timestamp');
        const signature = response.headers.get('X-C2F-Demo-Signature');
        if (!response.ok || response.headers.get('Content-Type')?.split(';', 1)[0] !== mime
            || !/^\d{10}$/.test(timestamp ?? '') || Math.abs(now - Number(timestamp) * 1000) > 300000
            || !signature || !response.body) throw new Error('Invalid Central response');
        const reader = response.body.getReader();
        const chunks = [];
        let length = 0;
        while (true) {
            const { done, value } = await reader.read();
            if (done) break;
            length += value.length;
            if (length > 2 * 1024 * 1024) {
                await reader.cancel();
                throw new Error('Central response too large');
            }
            chunks.push(value);
        }
        const body = new Uint8Array(await new Blob(chunks).arrayBuffer());
        const signed = await new Blob([encoder.encode(`conn2flow-demo-v1\n${slug}\n${type}\n${timestamp}\n`), body]).arrayBuffer();
        const algorithm = { name: 'RSASSA-PKCS1-v1_5', hash: 'SHA-256' };
        const key = await crypto.subtle.importKey('spki', Uint8Array.fromBase64(config.publicKey), algorithm, false, ['verify']);
        if (!await crypto.subtle.verify(algorithm, key, Uint8Array.fromBase64(signature), signed)) throw new Error('Invalid Central signature');
        const output = new TextDecoder('utf-8', { fatal: true }).decode(body);
        if (/<\?(?:php\b|=)/i.test(output)) throw new Error('Unexpected PHP source');
        if (type === 'json') JSON.parse(output);
        return new Response(method === 'HEAD' ? null : body, {
            headers: {
                'Content-Type': mime + '; charset=utf-8',
                'Cache-Control': 'no-store',
                'X-Content-Type-Options': 'nosniff',
                // This document may be embedded in the Demo without sharing its origin or browser state.
                'Content-Security-Policy': "sandbox; default-src 'none'; style-src 'unsafe-inline'; img-src data:",
            },
        });
    } catch {
        return new Response(null, { status: 502 });
    }
}
