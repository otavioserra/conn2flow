const status = document.querySelector('[role="status"]');
let timeout;
try {
    await navigator.serviceWorker.register('/demo-service-worker.js', { type: 'module', updateViaCache: 'none' });
    const boot = navigator.serviceWorker.ready.then((registration) => new Promise((resolve, reject) => {
        const channel = new MessageChannel();
        channel.port1.onmessage = ({ data }) => {
            channel.port1.close();
            if (data.ready) resolve();
            else reject(new Error('PHP-WASM boot failed'));
        };
        registration.active.postMessage({ type: 'demo:boot' }, [channel.port2]);
    }));
    const deadline = new Promise((resolve, reject) => {
        timeout = setTimeout(() => reject(new Error('PHP-WASM startup timed out')), 120000);
    });
    await Promise.race([boot, deadline]);
    location.replace('/dashboard/');
} catch (error) {
    status.textContent = status.dataset.error;
    console.error(error);
} finally {
    clearTimeout(timeout);
}
