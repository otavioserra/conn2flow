/**
 * REQ-398: fixture reutilizável do leitor de PDF (não é tela real: o Core não tem rota que monte o leitor no painel).
 * Gera o PDF sintético, serve os arquivos do repositório numa origem falsa (nada sai para a rede) e mede cor efetiva.
 *
 * Tema novo (Claro, Escuro): passe `temaCss` com o CSS do catálogo e `tema` com o valor de `data-c2f-appearance`.
 * PDF.js real: só com `C2F_PDFJS_DIRS` (pastas com pdf.min.js e pdf.worker.min.js, separadas por `path.delimiter`);
 * sem ela os testes do motor real são pulados. Nada é copiado para o repositório.
 * "Base" é o leitor anterior à REQ-398, versionado em tests/Fixtures/req398/: o CSS dele, o valor do véu e a referência
 * do documento (quadros-base.json: tamanho e cores chapadas de cada quadro). O JavaScript antigo não fica na suíte.
 */
import fs from 'node:fs';
import path from 'node:path';

export const RAIZ = path.resolve(__dirname, '../..');
export const BASE = 'http://pdf.invalid';
export const VIEWER = 'gestor/assets/interface/pdf-viewer.js';
export const CONTROLES = 'gestor/assets/interface/controles.css';

const ler = (p) => fs.readFileSync(path.join(RAIZ, p), 'utf8');
const CSS_BASE = ler('tests/Fixtures/req398/leitor-base.css').trim();
const VEU_BASE = ler('tests/Fixtures/req398/veu-base.txt').trim();

/** Tema escuro sintético (não é o tema Escuro da REQ-400): superfícies escuras, texto claro. */
export const ESCURO = 'html[data-c2f-appearance="ficticio:escuro"] { --c2fc-superficie: #101418; --c2fc-superficie-2: #1b2128; --c2fc-superficie-3: #232b33; --c2fc-tx-forte: #e8edf2; --c2fc-borda-base: #3a444e; --c2fc-acao-escuro: #8ec5ff; --c2fc-sobreposicao: #000000; }';
export const TEMAS = `${ler('gestor/resources/themes/classic/classic.css')}\n${ler('tests/Fixtures/req373/marca.css')}\n${ESCURO}`;

/** PDF válido de `n` páginas, com fonte padrão declarada (o PDF.js real desenha o texto) e um retângulo de cor por página. */
export function gerarPdf(n) {
    const objetos = ['<< /Type /Catalog /Pages 2 0 R >>', `<< /Type /Pages /Kids [${[...Array(n).keys()].map((i) => `${4 + i * 2} 0 R`).join(' ')}] /Count ${n} >>`, '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>'];
    for (let i = 0; i < n; i++) {
        objetos.push(`<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 3 0 R >> >> /Contents ${5 + i * 2} 0 R >>`);
        const fluxo = `${['1 0 0', '0 0.6 0', '0 0 1'][i % 3]} rg 72 450 240 120 re f 0 0 0 rg BT /F1 36 Tf 72 700 Td (Pagina ${i + 1}) Tj ET`;
        objetos.push(`<< /Length ${fluxo.length} >>\nstream\n${fluxo}\nendstream`);
    }
    let saida = '%PDF-1.4\n';
    const posicoes = objetos.map((o, i) => { const p = saida.length; saida += `${i + 1} 0 obj\n${o}\nendobj\n`; return p; });
    const xref = saida.length;
    saida += `xref\n0 ${objetos.length + 1}\n0000000000 65535 f \n${posicoes.map((p) => `${String(p).padStart(10, '0')} 00000 n \n`).join('')}trailer\n<< /Size ${objetos.length + 1} /Root 1 0 R >>\nstartxref\n${xref}\n%%EOF\n`;
    return Buffer.from(saida, 'latin1');
}
export const PDF = gerarPdf(3);

/** Quadros desenhados pelo leitor anterior com o dublê, por largura de tela; gerados fora da suíte (ver o recibo BATCH-408). */
export const REFERENCIA = JSON.parse(ler('tests/Fixtures/req398/quadros-base.json'));
/** Sem a barra de rolagem na conta, o tamanho do quadro não depende do sistema. */
export const SEM_ROLAGEM = '<style>.conn2flow-pdfjs-pages{scrollbar-width:none}</style>';

/** Tamanho e cor das áreas chapadas de cada quadro, no formato de REFERENCIA. */
export const medirQuadros = (page) => page.evaluate((pontos) => [...document.querySelectorAll('.conn2flow-pdfjs-pages canvas')].map((c) => ({
    largura: c.width, altura: c.height,
    amostras: pontos.map(([x, y]) => '#' + [...c.getContext('2d').getImageData(Math.floor(c.width * x), Math.floor(c.height * y), 1, 1).data].slice(0, 3).map((v) => v.toString(16).padStart(2, '0')).join('')),
})), REFERENCIA.pontos);

/** Versões do PDF.js apontadas por `C2F_PDFJS_DIRS`: [{ versao, dir }]. */
export function pdfjsLocais() {
    const dirs = (process.env.C2F_PDFJS_DIRS || '').split(path.delimiter).filter(Boolean);
    return dirs.filter((dir) => fs.existsSync(path.join(dir, 'pdf.min.js'))).map((dir) => ({ dir, versao: fs.readFileSync(path.join(dir, 'pdf.min.js'), 'utf8').match(/apiVersion:"([\d.]+)"/)?.[1] ?? 'desconhecida' }));
}

/** Dublê do PDF.js (usado quando o que se prova é a moldura). */
export const DUBLE = `(() => {
  window.pdfjsLib = { GlobalWorkerOptions: { workerSrc: 'x' }, getDocument(src) {
    return { promise: fetch(src).then((r) => { if (!r.ok) throw new Error('HTTP ' + r.status); return r.arrayBuffer(); }).then((buf) => {
      const texto = new TextDecoder('latin1').decode(buf);
      if (!texto.startsWith('%PDF-')) throw new Error('PDF inválido');
      return { numPages: (texto.match(/\\/Type \\/Page\\b/g) || []).length, getPage: (n) => Promise.resolve({
        getViewport: ({ scale }) => ({ width: 612 * scale, height: 792 * scale }),
        render: ({ canvasContext: c, viewport: v }) => { c.fillStyle = '#ffffff'; c.fillRect(0, 0, v.width, v.height);
          c.fillStyle = ['#c0392b', '#27ae60', '#2980b9'][n - 1]; c.fillRect(v.width * 0.1, v.height * 0.1, v.width * 0.3, v.height * 0.2); return { promise: Promise.resolve() }; } }) };
    }) }; } };
})();`;

/** Simula o navegador que não conhece `color-mix`: a função vira um nome inexistente (falha no `@supports` e no cálculo). */
export const semMistura = (css) => css.replace(/color-mix\(/g, 'sem-color-mix(');

/**
 * area: 'admin' | 'nao' | 'aninhada' | 'sem'. `antes: true` troca só o CSS do leitor e o véu pelos da base; o JavaScript
 * continua o atual, então não serve para comparar o documento (use REFERENCIA).
 * motor: 'duble' ou um item de pdfjsLocais(). `controles: false` é o site público (sem controles.css).
 * `C2F_PDF_VIEWER` e `C2F_CONTROLES` trocam os arquivos testados (ex.: cópias de antes, para ver os testes falhando).
 */
export async function abrir(page, { area = 'admin', idioma = 'pt-br', tema = null, temaCss = TEMAS, controles = true, scroll = 'page', motor = 'duble', antes = false, semColorMix = false, pdf = PDF, extra = '' } = {}) {
    const pedidos = [];
    const fonte = (p, troca) => { const t = troca ? fs.readFileSync(troca, 'utf8') : ler(p); return semColorMix ? semMistura(t) : t; };
    const viewer = fonte(VIEWER, process.env.C2F_PDF_VIEWER);
    let css = fonte(CONTROLES, process.env.C2F_CONTROLES);
    if (antes) css = css.replace(/(--c2fc-pg-t-sobreposicao:)[^;]+;/g, `$1 ${semColorMix ? semMistura(VEU_BASE) : VEU_BASE};`);
    const leitor = `<div class="conn2flow-pdfjs" data-pdf-src="/doc.pdf" data-pdf-zoom="page-width" data-pdf-toolbar="1" data-pdf-scroll="${scroll}" style="width:100%;height:600px"></div>`;
    const miolo = { admin: `<main data-c2f-area-tema>${leitor}</main>`, nao: `<main data-c2f-area-tema="nao">${leitor}</main>`, aninhada: `<main data-c2f-area-tema><div data-c2f-area-tema="nao">${leitor}</div></main>`, sem: `<main>${leitor}</main>` }[area];
    const html = `<!DOCTYPE html><html lang="${idioma || 'pt-br'}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">${controles ? '<link rel="stylesheet" href="/controles.css">' : ''}</head><body style="margin:0"><button id="antes" type="button">a</button>${miolo}<button id="depois" type="button">b</button>${extra}</body></html>`;
    await page.unrouteAll();
    await page.context().unrouteAll();
    await page.context().route('**/*', (rota) => {
        const { pathname, origin } = new URL(rota.request().url());
        if (origin !== BASE) { pedidos.push(`BLOQUEADO ${origin}`); return rota.abort(); }
        pedidos.push(`${rota.request().method()} ${pathname}`);
        if (pathname === '/') return rota.fulfill({ contentType: 'text/html; charset=utf-8', body: html });
        if (pathname === '/doc.pdf') return rota.fulfill({ contentType: 'application/pdf', body: pdf });
        if (pathname === '/controles.css') return rota.fulfill({ contentType: 'text/css', body: css });
        if (pathname === '/pdf-viewer.js') return rota.fulfill({ contentType: 'text/javascript; charset=utf-8', body: viewer });
        if (motor !== 'duble' && /^\/pdfjs\/pdf(\.worker)?\.min\.js$/.test(pathname)) return rota.fulfill({ contentType: 'text/javascript', body: fs.readFileSync(path.join(motor.dir, path.basename(pathname))) });
        return rota.fulfill({ status: 404 });
    });
    if (idioma) await page.addInitScript((i) => { window.gestor = { language: i }; }, idioma);
    await page.goto(`${BASE}/`);
    await page.addStyleTag({ content: semColorMix ? semMistura(temaCss) : temaCss });
    await page.evaluate((t) => { if (t) document.documentElement.setAttribute('data-c2f-appearance', t); }, tema);
    if (motor === 'duble') await page.addScriptTag({ content: DUBLE });
    else {
        await page.addScriptTag({ url: `${BASE}/pdfjs/pdf.min.js` });
        await page.evaluate((u) => { window.pdfjsLib.GlobalWorkerOptions.workerSrc = u; }, `${BASE}/pdfjs/pdf.worker.min.js`);
    }
    await page.addScriptTag({ url: `${BASE}/pdf-viewer.js` });
    if (antes) await page.evaluate((c) => { document.getElementById('conn2flow-pdfjs-styles').textContent = c; }, semColorMix ? semMistura(CSS_BASE) : CSS_BASE);
    await page.waitForFunction(() => document.querySelector('.conn2flow-pdfjs canvas, .conn2flow-pdfjs-error'));
    await page.waitForFunction(() => { const s = document.querySelector('.conn2flow-pdfjs-status'); return !s || s.textContent !== ''; });
    return pedidos;
}

export const quadros = (page) => page.evaluate(() => [...document.querySelectorAll('.conn2flow-pdfjs-pages canvas')].map((c) => [c.width, c.height, c.toDataURL()]));

const linear = (v) => ((v /= 255) <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4);
const luz = ([r, g, b]) => 0.2126 * linear(r) + 0.7152 * linear(g) + 0.0722 * linear(b);
export const razao = (a, b) => { const [p, q] = [luz(a), luz(b)].sort((x, y) => y - x); return (p + 0.05) / (q + 0.05); };
export const hex = (c) => `#${c.slice(0, 3).map((v) => Math.round(v).toString(16).padStart(2, '0')).join('')}`;

/** Cor efetiva (composta com o fundo e a opacidade) de um botão da barra: fundo, texto/ícone, contorno, foco e a barra. */
export function efetivas(page, seletor) {
    return page.locator(seletor).evaluate((el) => {
        const t = document.createElement('canvas').getContext('2d', { willReadFrequently: true });
        const rgba = (c) => { t.clearRect(0, 0, 1, 1); t.fillStyle = 'rgba(0,0,0,0)'; t.fillStyle = c; t.fillRect(0, 0, 1, 1); const d = t.getImageData(0, 0, 1, 1).data; return [d[0], d[1], d[2], d[3] / 255]; };
        const sobre = (c, f, o = 1) => [0, 1, 2].map((i) => c[i] * c[3] * o + f[i] * (1 - c[3] * o));
        const s = getComputedStyle(el), barra = rgba(getComputedStyle(el.parentElement).backgroundColor), o = Number(s.opacity);
        const fundo = sobre(rgba(s.backgroundColor), barra), opaco = (c) => sobre([...c, 1], barra, o);
        const texto = sobre(rgba(s.color), fundo);
        const sombra = s.boxShadow.match(/^(rgba?\([^)]*\)|color\([^)]*\))/)?.[1];
        const foco = el.matches(':focus-visible') && s.outlineStyle !== 'none' ? sobre(rgba(s.outlineColor), barra, o) : null;
        return { barra: barra.slice(0, 3), fundo: opaco(fundo), texto: opaco(texto), contorno: opaco(sombra ? sobre(rgba(sombra), barra) : fundo), foco, alfaFundo: rgba(s.backgroundColor)[3], opacidade: o };
    });
}

/** Pixels que diferem entre duas capturas em mais de 2 níveis (o serrilhado do canto arredondado oscila em 1 entre cargas). */
export function diferentes(page, a, b) {
    return page.evaluate(async ([x, y]) => {
        const dados = async (png) => { const im = new Image(); im.src = `data:image/png;base64,${png}`; await im.decode(); const c = document.createElement('canvas'); c.width = im.width; c.height = im.height; const g = c.getContext('2d', { willReadFrequently: true }); g.drawImage(im, 0, 0); return [`${im.width}x${im.height}`, g.getImageData(0, 0, im.width, im.height).data]; };
        const [t1, p] = await dados(x), [t2, q] = await dados(y);
        if (t1 !== t2) return `tamanho ${t1} x ${t2}`;
        let n = 0;
        for (let i = 0; i < p.length; i++) if (Math.abs(p[i] - q[i]) > 2) n++;
        return n;
    }, [a.toString('base64'), b.toString('base64')]);
}

/** Pixel da tela (confere a composição calculada com o que foi desenhado). */
export async function pixel(page, x, y) {
    const png = (await page.screenshot({ clip: { x: Math.floor(x), y: Math.floor(y), width: 1, height: 1 } })).toString('base64');
    return page.evaluate(async (dados) => {
        const img = new Image();
        img.src = `data:image/png;base64,${dados}`;
        await img.decode();
        const c = document.createElement('canvas').getContext('2d');
        c.drawImage(img, 0, 0);
        return [...c.getImageData(0, 0, 1, 1).data].slice(0, 3);
    }, png);
}
