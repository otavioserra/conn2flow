/** REQ-397: sobe e encerra o servidor das montagens locais (tests/Fixtures/req397/servidor.php), numa porta livre. */
import { spawn } from 'node:child_process';
import { randomUUID } from 'node:crypto';
import http from 'node:http';
import net from 'node:net';

export async function subirServidor(raiz) {
    const porta = await new Promise((ok) => { const s = net.createServer().listen(0, '127.0.0.1', () => { const { port } = s.address(); s.close(() => ok(port)); }); });
    const base = `http://127.0.0.1:${porta}`, sinal = randomUUID();
    let erro = null;
    const php = spawn('php', ['-S', `127.0.0.1:${porta}`, 'tests/Fixtures/req397/servidor.php'], { cwd: raiz, stdio: 'ignore', env: { ...process.env, C2F_REQ397_SINAL: sinal } });
    php.on('error', (e) => { erro = `php não iniciou: ${e.message}`; });
    php.on('exit', (c) => { erro ??= `php encerrou com código ${c}`; });
    const pedir = () => new Promise((ok) => http.get(`${base}/_galeria/tailwind.css`, (r) => { r.resume(); ok(`${r.statusCode} ${r.headers['x-c2f-req397']}`); }).on('error', () => ok('')));
    for (let r = ''; !r;) { // a primeira folha compila o Tailwind
        r = await pedir();
        if (erro) throw new Error(erro);
        if (r && r !== `200 ${sinal}`) { php.kill(); throw new Error(`Servidor inesperado: ${r}`); }
        if (!r) await new Promise((ok) => setTimeout(ok, 100));
    }
    return { base, parar: () => php.kill() };
}
