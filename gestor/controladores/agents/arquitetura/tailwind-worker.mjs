#!/usr/bin/env node
/**
 * Worker Tailwind persistente por recurso (REQ-359).
 *
 * Só o compilador CLI de recursos (`tailwind-recursos.php`) inicia este processo. O runtime web
 * nunca executa Node.
 *
 * Por que existe: o modo `cli` inicia um `tailwindcss` (Node + Oxide) para CADA recurso, e o boot
 * custa mais que a compilação. Aqui um único processo carrega `@tailwindcss/node` e
 * `@tailwindcss/oxide` uma vez e compila os recursos em `worker_threads` (`--jobs=N`).
 *
 * Isolamento: cada pedido é uma compilação completa e independente, idêntica à do
 * `@tailwindcss/cli` 4.x com `-i <input> -o <output> --minify` (mesmo `compile()`, mesmas fontes do
 * Scanner, mesmo `optimize()`). Nenhum estado de CSS passa de um recurso para outro.
 *
 * Protocolo NDJSON (uma linha JSON por mensagem):
 *   saída inicial  {"ready":true,"version":"4.3.3","jobs":N} ou {"ready":false,"error":"..."}
 *   pedido         {"id":"...","input":"<caminho do CSS de entrada>","output":"<arquivo>"?,"cwd":"<dir>"?,"minify":true}
 *   resposta       {"id":"...","ok":true,"bytes":123,"ms":45}            (com "output": CSS gravado no arquivo)
 *                  {"id":"...","ok":true,"css":"...","ms":45}             (sem "output": CSS na resposta)
 *                  {"id":"...","ok":false,"error":"..."}
 * O processo termina quando a entrada padrão fecha.
 *
 * Argumentos: --node-modules=<pasta node_modules com @tailwindcss/node> --jobs=<N>
 */
import { Worker, isMainThread, parentPort, workerData } from 'node:worker_threads';
import { createRequire } from 'node:module';
import { pathToFileURL, fileURLToPath } from 'node:url';
import fs from 'node:fs/promises';
import path from 'node:path';
import readline from 'node:readline';

function lerArgs(argv) {
    const args = {};
    for (const a of argv) {
        const m = /^--([^=]+)=(.*)$/.exec(a);
        if (m) args[m[1]] = m[2];
    }
    return args;
}

function mensagemErro(erro) {
    if (!erro) return 'erro desconhecido';
    let texto = String(erro && erro.message ? erro.message : erro);
    if (erro && erro.cause) texto += '\nCausa: ' + mensagemErro(erro.cause);
    return texto;
}

async function carregarTailwind(nodeModules) {
    const req = createRequire(path.join(nodeModules, '__c2f_tailwind_worker__.js'));
    const node = await import(pathToFileURL(req.resolve('@tailwindcss/node')).href);
    const oxide = await import(pathToFileURL(req.resolve('@tailwindcss/oxide')).href);
    const versao = JSON.parse(await fs.readFile(req.resolve('tailwindcss/package.json'), 'utf8')).version;
    const Scanner = oxide.Scanner || (oxide.default && oxide.default.Scanner);
    if (typeof node.compile !== 'function' || typeof node.optimize !== 'function' || typeof Scanner !== 'function') {
        throw new Error('@tailwindcss/node ou @tailwindcss/oxide sem a API esperada (compile/optimize/Scanner).');
    }
    return { compile: node.compile, optimize: node.optimize, Scanner, versao };
}

// Cache da varredura automática por thread, válido só durante este processo (um build).
// `TAILWIND_SCAN_CACHE=0` desliga e volta à varredura combinada por recurso, igual à do CLI.
const CACHE_VARREDURA_ATIVO = process.env.TAILWIND_SCAN_CACHE !== '0';
const cacheVarredura = new Map();

/** Mesma sequência do `@tailwindcss/cli` 4.x para `-i input -o output [--minify]`. */
async function compilarRecurso(tw, pedido) {
    const cwd = path.resolve(pedido.cwd || process.cwd());
    const input = path.resolve(cwd, pedido.input);
    const base = path.dirname(input);
    const css = await fs.readFile(input, 'utf8');

    const compiler = await tw.compile(css, { from: input, base, onDependency() {} });
    const raiz = compiler.root === 'none'
        ? []
        : compiler.root === null
            ? [{ base: cwd, pattern: '**/*', negated: false }]
            : [{ ...compiler.root, negated: false }];
    const fontes = raiz.concat(compiler.sources);
    fontes.push({ base: path.dirname(process.execPath), pattern: path.basename(process.execPath), negated: true });
    fontes.push({ base: path.dirname(input), pattern: path.basename(input), negated: false });

    let candidatos;
    if (raiz.length && CACHE_VARREDURA_ATIVO) {
        // A detecção automática (layouts e bundles) varre o projeto inteiro e, dentro de um mesmo
        // build, devolve sempre os mesmos candidatos para a mesma raiz e as mesmas exclusões: o PHP
        // só publica os sidecars depois do lote, então a árvore não muda durante as compilações.
        // Medido no Site (REQ-359): 448 varreduras de ~6 s cada eram 97% do tempo do lote.
        // A varredura é feita uma vez por thread; as fontes explícitas do recurso são varridas à
        // parte, com as mesmas exclusões, e a união é a mesma lista da varredura combinada.
        const negadas = fontes.filter((f) => f.negated);
        const chave = JSON.stringify([raiz[0], negadas.map((f) => [f.base, f.pattern]).sort()]);
        let automaticos = cacheVarredura.get(chave);
        if (!automaticos) {
            automaticos = new tw.Scanner({ sources: [raiz[0], ...negadas] }).scan();
            cacheVarredura.set(chave, automaticos);
        }
        const explicitas = fontes.filter((f) => !f.negated && f !== raiz[0]);
        const proprios = new tw.Scanner({ sources: [...explicitas, ...negadas] }).scan();
        candidatos = Array.from(new Set([...automaticos, ...proprios]));
    } else {
        candidatos = new tw.Scanner({ sources: fontes }).scan();
    }
    let saida = compiler.build(candidatos);
    if (pedido.minify !== false) {
        saida = tw.optimize(saida, { file: input, minify: true }).code;
    }
    return saida;
}

if (!isMainThread) {
    // ===== Thread de compilação: carrega o Tailwind uma vez e atende pedidos em sequência.
    let tw = null;
    try {
        tw = await carregarTailwind(workerData.nodeModules);
        parentPort.postMessage({ tipo: 'pronto', versao: tw.versao });
    } catch (erro) {
        parentPort.postMessage({ tipo: 'falha', error: mensagemErro(erro) });
    }
    parentPort.on('message', async (pedido) => {
        const inicio = Date.now();
        try {
            const css = await compilarRecurso(tw, pedido);
            if (pedido.output) {
                await fs.writeFile(pedido.output, css, 'utf8');
                parentPort.postMessage({ id: pedido.id, ok: true, bytes: Buffer.byteLength(css), ms: Date.now() - inicio });
            } else {
                parentPort.postMessage({ id: pedido.id, ok: true, css, ms: Date.now() - inicio });
            }
        } catch (erro) {
            parentPort.postMessage({ id: pedido.id, ok: false, error: mensagemErro(erro) });
        }
    });
} else {
    // ===== Coordenador: lê pedidos da entrada padrão e distribui entre as threads livres.
    const args = lerArgs(process.argv.slice(2));
    const nodeModules = args['node-modules'];
    const jobs = Math.max(1, Math.min(64, parseInt(args.jobs || '1', 10) || 1));
    const escrever = (obj) => process.stdout.write(JSON.stringify(obj) + '\n');

    if (!nodeModules) {
        escrever({ ready: false, error: 'Informe --node-modules=<pasta>.' });
        process.exit(2);
    }

    const threads = [];
    const livres = [];
    const fila = [];
    let entradaFechada = false;
    let pendentes = 0;
    let encerrando = false;

    const encerrar = async (codigo) => {
        if (encerrando) return;
        encerrando = true;
        await Promise.allSettled(threads.map((t) => t.terminate()));
        process.exit(codigo);
    };

    const despachar = () => {
        while (livres.length && fila.length) {
            const thread = livres.pop();
            thread.postMessage(fila.shift());
        }
        if (entradaFechada && pendentes === 0) encerrar(0);
    };

    const prontos = [];
    for (let i = 0; i < jobs; i++) {
        const thread = new Worker(fileURLToPath(import.meta.url), { workerData: { nodeModules } });
        threads.push(thread);
        prontos.push(new Promise((resolve) => {
            const aoIniciar = (msg) => {
                if (msg && msg.tipo === 'pronto') resolve({ ok: true, versao: msg.versao });
                else if (msg && msg.tipo === 'falha') resolve({ ok: false, error: msg.error });
            };
            thread.once('message', aoIniciar);
            thread.once('error', (erro) => resolve({ ok: false, error: mensagemErro(erro) }));
        }));
        thread.on('message', (msg) => {
            if (!msg || msg.tipo) return;
            pendentes--;
            escrever(msg);
            livres.push(thread);
            despachar();
        });
        thread.on('error', (erro) => {
            if (encerrando) return;
            escrever({ id: null, ok: false, error: 'Thread do worker Tailwind caiu: ' + mensagemErro(erro) });
            encerrar(1);
        });
    }

    const estados = await Promise.all(prontos);
    const falha = estados.find((e) => !e.ok);
    if (falha) {
        escrever({ ready: false, error: falha.error });
        await encerrar(1);
    }
    livres.push(...threads);
    escrever({ ready: true, version: estados[0].versao, jobs });

    const linhas = readline.createInterface({ input: process.stdin, crlfDelay: Infinity });
    linhas.on('line', (linha) => {
        if (!linha.trim()) return;
        let pedido;
        try {
            pedido = JSON.parse(linha);
        } catch (erro) {
            escrever({ id: null, ok: false, error: 'Pedido inválido: ' + mensagemErro(erro) });
            return;
        }
        pendentes++;
        fila.push(pedido);
        despachar();
    });
    linhas.on('close', () => {
        entradaFechada = true;
        despachar();
    });
}
