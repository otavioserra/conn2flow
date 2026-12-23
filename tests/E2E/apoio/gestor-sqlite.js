/**
 * REQ-399: sobe o Gestor real (config, sessão, roteador, páginas) sobre SQLite temporário, com a flag de temas ligada num
 * endereço e desligada no outro. Nada é simulado no HTML: ele sai de gestor.php. O encerramento apaga tudo o que foi criado,
 * inclusive as duas pastas de `gestor/autenticacoes/`, que o Git ignora.
 * `robots.txt` e `sitemap.xml` que o salvamento de uma página grava em `gestor/assets/` voltam ao que eram.
 */
import { execFileSync, spawn } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import fs from 'node:fs';
import http from 'node:http';
import net from 'node:net';
import os from 'node:os';
import path from 'node:path';

const RAIZ = path.resolve(__dirname, '../../..');
/** Para `test.use()`: só os endereços fictícios resolvem, e para a própria máquina. */
export const NAVEGADOR = { launchOptions: { args: ['--host-resolver-rules=MAP req373-*.invalid 127.0.0.1, MAP * ~NOTFOUND, EXCLUDE 127.0.0.1'] } };
export const CONTAS = { 901: 'exemplo@exemplo.test', 902: 'outra@exemplo.test' };
export const SENHA = 'Senha-Ficticia-399';

const php = (args, env = {}) => execFileSync('php', ['-d', 'display_errors=stderr', ...args], { cwd: RAIZ, encoding: 'utf8', maxBuffer: 1e8, stdio: ['ignore', 'pipe', 'pipe'], env: { ...process.env, ...env } });
const preparar = (args, env) => php(['tests/Fixtures/req399/preparar.php', ...args], env);

/** @returns { ligada, desligada, preferir, ler, parar }: `ligada` e `desligada` são { base, banco }. */
export async function subirGestor({ folhas = {} } = {}) {
    const dir = fs.realpathSync(fs.mkdtempSync(path.join(os.tmpdir(), 'c2f-req399-'))).replace(/\\/g, '/');
    const hosts = { ligada: `req373-${randomBytes(6).toString('hex')}.invalid`, desligada: `req373-${randomBytes(6).toString('hex')}.invalid` };
    const ambiente = { ...process.env };
    let servidor, saiu = null;
    // Conteúdo anterior dos derivados; resíduo de outra execução conta como inexistente.
    const derivados = ['robots.txt', 'sitemap.xml'].map((nome) => {
        const arquivo = path.join(RAIZ, 'gestor/assets', nome), antes = fs.existsSync(arquivo) ? fs.readFileSync(arquivo) : null;
        return { arquivo, antes: antes && /req373-[0-9a-f]{12}\.invalid/.test(antes) ? null : antes };
    });
    // Só mexe no que leva o endereço fictício desta execução.
    const restaurar = () => {
        for (const { arquivo, antes } of derivados) {
            if (!fs.existsSync(arquivo)) continue;
            const agora = fs.readFileSync(arquivo, 'utf8');
            if (!Object.values(hosts).some((h) => agora.includes(h))) continue;
            if (antes) fs.writeFileSync(arquivo, antes); else fs.rmSync(arquivo);
        }
    };
    const apagar = () => { restaurar(); for (const pasta of [...Object.values(hosts).map((h) => path.join(RAIZ, 'gestor/autenticacoes', h)), dir]) fs.rmSync(pasta, { recursive: true, force: true, maxRetries: 10, retryDelay: 100 }); };
    // Teste que cai antes de chamar parar() não deixa servidor nem pasta para trás.
    const noFim = () => { servidor?.kill(); try { apagar(); } catch { /* o servidor ainda segura o arquivo */ } };
    process.once('exit', noFim);
    const parar = async () => {
        if (servidor && saiu === null) await new Promise((ok) => { servidor.once('exit', ok); servidor.kill(); });
        apagar();
        process.removeListener('exit', noFim);
    };
    try {
        fs.mkdirSync(`${dir}/contents`);
        fs.mkdirSync(`${dir}/tmp`);
        // O PHP do Windows só gera chave com um openssl.cnf, e o caminho padrão ou o da máquina costuma não existir.
        fs.writeFileSync(`${dir}/openssl.cnf`, '[req]\ndistinguished_name = dn\n[dn]\n');
        if (process.platform === 'win32' && !fs.existsSync(ambiente.OPENSSL_CONF || '')) ambiente.OPENSSL_CONF = `${dir}/openssl.cnf`;
        php(['cli/c2f.php', 'demo:build-sqlite', `--output=${dir}/seed.sqlite`]);
        preparar(['criar', dir, JSON.stringify({ [hosts.ligada]: 'true', [hosts.desligada]: 'false' })], { ...ambiente, REQ399_FOLHAS: JSON.stringify(folhas) });
        const porta = await new Promise((ok) => { const s = net.createServer().listen(0, '127.0.0.1', () => { const { port } = s.address(); s.close(() => ok(port)); }); });
        const log = fs.openSync(`${dir}/servidor.log`, 'a');
        servidor = spawn('php', ['-d', 'display_errors=stderr', '-d', `upload_tmp_dir=${dir}/tmp`, '-d', `sys_temp_dir=${dir}/tmp`, '-S', `127.0.0.1:${porta}`, 'tests/Fixtures/req373/servidor-login.php'],
            { cwd: RAIZ, stdio: ['ignore', log, log], env: { ...ambiente, REQ373_CONTENTS: `${dir}/contents/` } });
        fs.closeSync(log);
        servidor.on('error', (e) => { saiu = e.message; });
        servidor.on('exit', (c) => { saiu = `código ${c}`; });
        const pedir = () => new Promise((ok) => http.get({ host: '127.0.0.1', port: porta, path: '/signin/', headers: { Host: `${hosts.ligada}:${porta}` } }, (r) => { r.resume(); ok(r.statusCode); }).on('error', () => ok(0)));
        for (let codigo = 0; !codigo;) {
            codigo = await pedir();
            if (saiu !== null) throw new Error(`Servidor não subiu (${saiu}): ${fs.readFileSync(`${dir}/servidor.log`, 'utf8').slice(-2000)}`);
            if (codigo >= 500) throw new Error(`Gestor respondeu ${codigo}: ${fs.readFileSync(`${dir}/servidor.log`, 'utf8').slice(-2000)}`);
            if (!codigo) await new Promise((ok) => setTimeout(ok, 100));
        }
        const lado = (h) => ({ base: `http://${h}:${porta}`, banco: `${dir}/${h}.sqlite` });
        return { ligada: lado(hosts.ligada), desligada: lado(hosts.desligada), parar,
            preferir: ({ banco }, conta, valor, chave = 'admin_appearance') => preparar(['preferir', banco, String(conta), valor ?? '-', chave]),
            ler: ({ banco }, conta) => preparar(['ler', banco, String(conta)]) || null,
            log: () => fs.readFileSync(`${dir}/servidor.log`, 'utf8') };
    } catch (erro) {
        await parar();
        throw erro;
    }
}

/**
 * Pedidos ao Gestor que o navegador não completou ou que voltaram 5xx; o cancelado pela própria tela não conta. No Windows a porta de cada conexão fica
 * presa por dois minutos: com várias suítes na máquina elas acabam, e um pedido qualquer (até o da busca) volta ERR_NO_BUFFER_SPACE.
 */
export function pedidosPerdidos(page, { base }) {
    const perdidos = [];
    page.on('requestfailed', (r) => { const erro = r.failure()?.errorText; if (r.url().startsWith(base) && erro !== 'net::ERR_ABORTED') perdidos.push(`${erro} ${r.method()} ${r.url()}`); });
    page.on('response', (r) => { if (r.url().startsWith(base) && r.status() >= 500) perdidos.push(`${r.status()} ${r.request().method()} ${r.url()}`); });
    return perdidos;
}

/** Entra pelo formulário real. Fora do endereço do teste nenhum pedido sai do navegador. */
export async function entrar(page, { base }, conta) {
    await page.context().route((url) => url.origin !== base, (rota) => rota.abort());
    await page.goto(`${base}/signin/`);
    await page.locator('#_gestor-form-logar [name="usuario"]').fill(CONTAS[conta]);
    await page.locator('#_gestor-form-logar [name="senha"]').fill(SENHA);
    await Promise.all([page.waitForURL((u) => !u.pathname.includes('signin'), { waitUntil: 'commit' }), page.locator('#_gestor-form-logar [type="submit"], #_gestor-form-logar button').first().click()]);
}
