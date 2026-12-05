const encoder = new TextEncoder();
const decoder = new TextDecoder();

function openDatabase() {
    return new Promise((resolve, reject) => {
        const request = indexedDB.open('conn2flow-wasm', 1);
        request.onupgradeneeded = () => request.result.createObjectStore('state');
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
        request.onblocked = () => reject(new Error('Demo storage blocked'));
    });
}

function transaction(db, operation, value) {
    return new Promise((resolve, reject) => {
        const tx = db.transaction('state', operation === 'get' ? 'readonly' : 'readwrite');
        const store = tx.objectStore('state');
        const request = operation === 'get' ? store.get('visitor') : store.put(value, 'visitor');
        tx.oncomplete = () => resolve(request.result);
        tx.onabort = () => reject(tx.error);
    });
}

function encode(state) {
    const files = Object.entries(state.files);
    const header = encoder.encode(JSON.stringify({
        ...state, files: files.map(([path, bytes]) => [path, bytes.byteLength]),
    }));
    const length = new ArrayBuffer(4);
    new DataView(length).setUint32(0, header.length);
    return new Blob([length, header, ...files.map(([, bytes]) => bytes)]);
}

async function decode(file) {
    if (!file.size) return undefined;
    const length = new DataView(await file.slice(0, 4).arrayBuffer()).getUint32(0);
    if (length > file.size - 4) throw new Error('Invalid demo state');
    let offset = 4 + length;
    const state = JSON.parse(decoder.decode(await file.slice(4, offset).arrayBuffer()));
    const files = {};
    for (const [path, size] of state.files) {
        if (!Number.isSafeInteger(size) || size < 0 || offset + size > file.size) throw new Error('Invalid demo file');
        files[path] = new Uint8Array(await file.slice(offset, offset + size).arrayBuffer());
        offset += size;
    }
    if (offset !== file.size) throw new Error('Invalid demo state length');
    return { ...state, files };
}

export async function openStorage() {
    let handle;
    try {
        const directory = await navigator.storage.getDirectory();
        handle = await directory.getFileHandle('conn2flow-wasm', { create: true });
        // Some browsers provide OPFS without atomic asynchronous writes in this worker.
        if (typeof handle.createWritable !== 'function') handle = undefined;
    } catch {
        handle = undefined;
    }
    if (handle) {
        return {
            read: async () => decode(await handle.getFile()),
            write: async (state) => {
                const writer = await handle.createWritable();
                try {
                    await writer.write(encode(state));
                    await writer.close();
                } catch (error) {
                    await writer.abort().catch(() => {});
                    throw error;
                }
            },
        };
    }
    const db = await openDatabase();
    return { read: () => transaction(db, 'get'), write: (state) => transaction(db, 'put', state) };
}
