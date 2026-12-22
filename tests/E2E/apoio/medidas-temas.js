/**
 * REQ-399: medidas de um tema sobre uma tela já aberta. Tudo compara com o Original da mesma tela, no mesmo estado:
 * cor que ficou para trás (ilha), foco visível, conteúdo que o tema não pode tocar e rolagem lateral nova.
 */
import { assentar } from '../../Fixtures/req388/contraste.js';
import { CSS_TEMAS, EM_ESTUDO, corDoTema, papeis } from './temas.js';

/** Com C2F_TEMA_CSS, põe as folhas em estudo no lugar das que o servidor mandou. Sem ela, vale o que veio do servidor. */
export async function folhasEmEstudo(page) {
    if (EM_ESTUDO) await page.locator('style[data-c2f-css-role="appearance"]').evaluate((el, css) => { el.textContent = css; }, CSS_TEMAS);
}
/** Troca só o atributo, como o Meu Perfil faz ao experimentar um tema. `null` remove. */
export async function aplicar(page, tema) {
    await page.evaluate((t) => { const h = document.documentElement; if (t) h.dataset.c2fAppearance = t; else delete h.dataset.c2fAppearance; }, tema);
    await assentar(page);
}

/** Cores do que está à vista. `linhas` serve à comparação exata; `pecas`, à busca de ilhas (índice estável entre temas). */
export const fotografar = (page) => page.evaluate(() => {
    const tela = document.createElement('canvas').getContext('2d', { willReadFrequently: true }), lidas = new Map();
    const rgb = (cor) => { if (!lidas.has(cor)) { tela.clearRect(0, 0, 1, 1); tela.fillStyle = cor; tela.fillRect(0, 0, 1, 1); lidas.set(cor, [...tela.getImageData(0, 0, 1, 1).data]); } return lidas.get(cor); };
    const linhas = [], pecas = [];
    for (const el of document.body.querySelectorAll('*')) {
        if (/^(SCRIPT|STYLE|IFRAME)$/.test(el.tagName) || !el.checkVisibility()) continue;
        const s = getComputedStyle(el), nome = `${el.tagName.toLowerCase()}.${(el.getAttribute('class') || '').slice(0, 90)}`;
        // Autor, código e a miniatura de cada tema têm cor própria: quem os confere é autoria().
        linhas.push([nome, s.color, s.backgroundColor, s.borderTopColor, s.borderBottomColor, s.boxShadow, s.outlineColor, s.fill, s.stroke].join('|'));
        if (el.ownerSVGElement || el.closest('.CodeMirror, [data-c2f-area-tema="nao"], [data-aparencia-miniatura]')) continue;
        const peca = { nome }, por = (tipo, cor) => { const c = rgb(cor); if (c[3] === 255) peca[tipo] = `rgb(${c.slice(0, 3).join(', ')})`; };
        if ([...el.childNodes].some((n) => n.nodeType === 3 && n.data.trim())) por('texto', s.color);
        por('fundo', s.backgroundColor);
        if (parseFloat(s.borderBottomWidth) > 0 && s.borderBottomStyle !== 'none') por('borda', s.borderBottomColor);
        pecas.push(peca);
    }
    return { linhas, pecas, sobra: Math.max(0, document.documentElement.scrollWidth - innerWidth) };
});

/** Neutros e azuis do Original e o branco das superfícies: slate e sky, nos valores fixos do CSS e nos do Tailwind v4. */
const PALETA = `f8fafc f1f5f9 e2e8f0 cbd5e1 94a3b8 64748b 475569 334155 1e293b 0f172a 020617 f0f9ff e0f2fe bae6fd 7dd3fc 38bdf8 0ea5e9 0284c7 0369a1 075985 0c4a6e cad5e2 90a1b9 62748e 45556c 314158 1d293d 0f172b 020618 dff2fe b8e6fe 74d4ff 00bcff 00a6f4 0084d1 0069a8 00598a 024a70`.split(' ').map((h) => h.match(/../g).map((c) => parseInt(c, 16)));
const doOriginal = (tipo, cor) => { const c = cor.match(/\d+/g).map(Number); return (tipo === 'fundo' && c.every((v) => v === 255)) || PALETA.some((p) => p.every((v, i) => Math.abs(v - c[i]) <= 1)); };
/** Peça que ficou com a cor de paleta do Original num tema em que essa cor não é de nenhum papel do mesmo tipo. */
export function ilhas(original, atual, tema) {
    // Papel que o tema não define vem do Original por contrato. O fictício não define a borda base, que também é o fundo dos fios.
    const achadas = new Set(), semBorda = !('borda-base' in papeis(tema)), tipos = semBorda ? ['texto', 'fundo'] : ['texto', 'fundo', 'borda'];
    if (original.pecas.length !== atual.pecas.length) return [`ilha: a tela mudou de ${original.pecas.length} para ${atual.pecas.length} peças`];
    original.pecas.forEach((peca, i) => { for (const tipo of tipos) if (peca[tipo] && peca[tipo] === atual.pecas[i][tipo] && doOriginal(tipo, peca[tipo]) && !corDoTema(tema, tipo, peca[tipo]) && !(semBorda && peca[tipo] === 'rgb(226, 232, 240)')) achadas.add(`ilha ${tipo} ${peca[tipo]} ${peca.nome}`); });
    return [...achadas];
}

/**
 * Marcação do autor com as utilities que o tema alcança na área administrativa; aqui a área é `nao`. Montagem: é inserida na tela
 * real. Texto sem cor própria herda a da página, que muda com o tema: dele se cobra o contraste, não a cor. O bloco escuro põe
 * fundo e texto na própria raiz `nao`; a área de dentro dele não pode ganhar fundo.
 */
export const inserirAutor = (page, onde = '[data-admin-main]') => page.locator(onde).filter({ visible: true }).first().evaluate((el) => {
    const d = document.createElement('div');
    d.setAttribute('data-c2f-area-tema', 'nao');
    d.id = 'conteudo-do-autor';
    d.innerHTML = '<p>Texto herdado</p><p id="autor-sem-fundo" class="text-slate-700">Texto com cor e sem fundo</p><label class="c2fc-campo-rotulo">Rótulo do Core</label><section class="border border-slate-200 bg-white p-4 text-slate-900"><h2 class="font-bold text-slate-800">Autor</h2><p class="text-slate-500">Texto <a href="#a" class="text-sky-700">link</a></p><button type="button" class="bg-slate-800 px-3 py-1 text-white">Botão</button></section>';
    const escuro = document.createElement('div');
    escuro.setAttribute('data-c2f-area-tema', 'nao');
    escuro.id = 'autor-fundo-escuro';
    escuro.className = 'bg-slate-800 p-4 text-white';
    escuro.innerHTML = 'Raiz com fundo próprio <div data-c2f-area-tema="nao">Área de dentro</div>';
    el.append(d, escuro);
});
const LER_AUTOR = (seletor) => [...document.querySelectorAll(seletor)].flatMap((raiz) => [raiz, ...raiz.querySelectorAll('*')]).filter((el) => !/^(SCRIPT|STYLE|IFRAME)$/.test(el.tagName)).map((el) => {
    const s = getComputedStyle(el), efeitos = [s.filter, s.opacity, s.mixBlendMode, s.backgroundColor];
    if (el instanceof HTMLImageElement) return ['IMG', el.src, ...efeitos].join('|');
    if (el instanceof HTMLCanvasElement) return ['CANVAS', el.toDataURL(), ...efeitos].join('|');
    // Só o que se vê: cor de texto onde há texto, cor de borda onde há borda. `normal` e `light` desenham igual aqui.
    const texto = [...el.childNodes].some((n) => n.nodeType === 3 && n.data.trim());
    return [el.tagName, ...efeitos, texto ? s.color : '', s.backgroundImage, parseFloat(s.borderTopWidth) > 0 ? s.borderTopColor : '', s.boxShadow, s.fontFamily, s.fontSize, s.colorScheme.replace('normal', 'light')].join('|');
});
/** Desenho do que não é do tema: elementos, imagens, canvas (bytes) e o documento de dentro dos iframes. Vazio é erro do roteiro. */
export async function autoria(page, seletores) {
    const saida = {};
    for (const seletor of seletores) {
        const quadro = page.locator(seletor).first(), ehQuadro = await quadro.evaluate((el) => el.tagName === 'IFRAME');
        // Lista vazia do iframe que ainda carrega não pode passar por igual.
        const alvo = ehQuadro ? await (await quadro.elementHandle()).contentFrame() : page;
        saida[seletor] = await alvo.evaluate(LER_AUTOR, ehQuadro ? 'html' : seletor);
        if (!saida[seletor].length) throw new Error(`Conteúdo isolado não encontrado: ${seletor}`);
    }
    return saida;
}

/** Diferença que o foco do teclado faz no elemento, no rótulo dele ou no trilho do interruptor. */
const LER_FOCO = (el) => {
    const tela = document.createElement('canvas').getContext('2d', { willReadFrequently: true });
    const rgba = (cor) => { tela.clearRect(0, 0, 1, 1); tela.fillStyle = cor; tela.fillRect(0, 0, 1, 1); const d = [...tela.getImageData(0, 0, 1, 1).data]; d[3] /= 255; return d; };
    const sobre = (c, f) => [0, 1, 2].map((i) => c[i] * c[3] + f[i] * (1 - c[3]));
    const luz = (c) => c.map((v) => ((v /= 255) <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4)).reduce((s, v, i) => s + v * [0.2126, 0.7152, 0.0722][i], 0);
    const razao = (a, b) => { const [p, q] = [luz(a), luz(b)].sort((u, v) => v - u); return (p + 0.05) / (q + 0.05); };
    const fundo = (n) => { const camadas = []; for (; n; n = n.parentElement) { const c = rgba(getComputedStyle(n).backgroundColor); if (c[3] > 0) camadas.push(c); if (c[3] === 1) break; } return camadas.reverse().reduce((f, c) => sobre(c, f), [255, 255, 255]); };
    return [el, el.parentElement, el.nextElementSibling, el.closest('label')].filter(Boolean).map((n) => {
        const s = getComputedStyle(n), dentro = fundo(n), fora = fundo(n.parentElement), tracos = {};
        if (s.outlineStyle !== 'none' && parseFloat(s.outlineWidth) >= 1) { const f = parseFloat(s.outlineOffset) < 0 ? dentro : fora; tracos[`contorno ${s.outlineColor} ${s.outlineWidth}`] = razao(sobre(rgba(s.outlineColor), f), f); }
        for (const [, cor, resto] of s.boxShadow.matchAll(/((?:rgba?|color|oklab|oklch)\([^)]*\))([^,]*)/g)) { const px = resto.match(/-?[\d.]+px/g)?.map(parseFloat) ?? []; if (px[3] > 0) { const f = /inset/.test(resto) ? dentro : fora; tracos[`anel ${cor} ${px[3]}`] = razao(sobre(rgba(cor), f), f); } }
        if (parseFloat(s.borderBottomWidth) > 0) tracos[`borda ${s.borderBottomColor}`] = razao(sobre(rgba(s.borderBottomColor), fora), fora);
        return tracos;
    });
};
/** Maior contraste entre os traços que só existem com foco de teclado; 0 é foco invisível. O Tab antes liga `:focus-visible`. */
export async function foco(page, seletor) {
    const alvo = page.locator(seletor).filter({ visible: true }).first();
    // O foco que a tela tinha volta no fim: a próxima medida parte do mesmo estado.
    const antes = await page.evaluateHandle(() => document.activeElement);
    await page.keyboard.press('Shift');
    await alvo.focus();
    await assentar(page);
    const visivel = await alvo.evaluate((el) => el.matches(':focus-visible')), com = await alvo.evaluate(LER_FOCO);
    await alvo.blur();
    await assentar(page);
    const sem = await alvo.evaluate(LER_FOCO);
    await antes.evaluate((el) => { if (el !== document.body) el.focus(); });
    if (!visivel) return 0;
    return Math.max(0, ...com.flatMap((t, i) => Object.entries(t).filter(([nome]) => !(nome in sem[i])).map(([, r]) => r)));
}
