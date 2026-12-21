/** REQ-388/REQ-389: medidor de contraste dos testes de navegador. */
/** Contraste do que está visível: texto (4,5:1; 3:1 se grande), limite dos controles e desenho dos ícones sem texto (3:1). */
export function medir() {
    const tela = document.createElement('canvas').getContext('2d', { willReadFrequently: true });
    const rgba = (cor) => { tela.clearRect(0, 0, 1, 1); tela.fillStyle = cor; tela.fillRect(0, 0, 1, 1); const d = [...tela.getImageData(0, 0, 1, 1).data]; d[3] /= 255; return d; };
    const sobre = (c, f) => [0, 1, 2].map((i) => c[i] * c[3] + f[i] * (1 - c[3]));
    const luz = (c) => c.map((v) => ((v /= 255) <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4)).reduce((s, v, i) => s + v * [0.2126, 0.7152, 0.0722][i], 0);
    const razao = (a, b) => { const [p, q] = [luz(a), luz(b)].sort((u, v) => v - u); return (p + 0.05) / (q + 0.05); };
    const fundo = (el) => {
        const camadas = [];
        for (let n = el; n; n = n.parentElement) {
            const s = getComputedStyle(n), c = rgba(s.backgroundColor);
            if (s.backgroundImage !== 'none') return null;
            if (c[3] > 0) camadas.push(c);
            if (c[3] === 1) break;
        }
        return camadas.reverse().reduce((f, c) => sobre(c, f), [255, 255, 255]);
    };
    const saida = { texto: 0, controle: 0, semMedida: 0, falhas: [] };
    const anotar = (tipo, el, r, minimo) => {
        saida[tipo]++;
        if (r < minimo - 0.005) saida.falhas.push(`${tipo} ${r.toFixed(2)} ${el.tagName.toLowerCase()}.${el.getAttribute('class') || ''}`.slice(0, 110));
    };
    for (const el of document.body.querySelectorAll('*')) {
        if (el.ownerSVGElement || /^(SCRIPT|STYLE|OPTION)$/.test(el.tagName) || !el.checkVisibility({ opacityProperty: true, visibilityProperty: true })) continue;
        if (el.matches('.CodeMirror textarea')) continue; // captura do teclado, sem desenho
        if (el.getBoundingClientRect().width < 2 || el.closest(':disabled, [aria-disabled="true"], .desabilitado, [data-estado="desabilitado"]')) continue;
        const s = getComputedStyle(el), digitavel = el.matches('textarea, input:not([type=checkbox], [type=radio], [type=hidden], [type=range], [type=color])');
        const texto = [...el.childNodes].some((n) => n.nodeType === 3 && n.data.trim()) || (digitavel && (el.value || el.placeholder));
        const f = fundo(el);
        if (texto && !f) saida.semMedida++;
        if (texto && f && rgba(s.color)[3] > 0) {
            const cor = digitavel && !el.value ? getComputedStyle(el, '::placeholder').color : s.color;
            const grande = parseFloat(s.fontSize) >= 24 || (parseFloat(s.fontSize) >= 18.66 && Number(s.fontWeight) >= 700);
            anotar('texto', el, razao(sobre(rgba(cor), f), f), grande ? 3 : 4.5);
        }
        const fora = fundo(el.parentElement);
        const icone = el.matches('button, a') && !el.textContent.trim() && el.querySelector('svg');
        if (icone && !f) saida.semMedida++;
        if (!fora) continue;
        if (digitavel || el.matches('.c2fc-select-gatilho, .c2fc-botao:not(.c2fc-botao-fantasma), .c2fc-chave input')) {
            const alvo = el.matches('.c2fc-chave input') ? el.nextElementSibling ?? el : el, a = getComputedStyle(alvo);
            const lado = ['Top', 'Bottom'].find((l) => parseFloat(a[`border${l}Width`]) > 0);
            const borda = lado ? sobre(rgba(a[`border${lado}Color`]), fora) : fora;
            anotar('controle', alvo, Math.max(razao(borda, fora), razao(sobre(rgba(a.backgroundColor), fora), fora)), 3);
        } else if (f && icone) {
            anotar('controle', el, razao(sobre(rgba(getComputedStyle(icone).color), f), f), 3);
        }
    }
    return saida;
}

/** Mede depois que as aberturas terminam: durante a animação a lista está transparente e ficaria fora da conta. */
export async function assentar(page) {
    await page.evaluate(async () => {
        for (let i = 0; i < 2; i++) await new Promise(requestAnimationFrame);
        // Transição de 0,01 ms (movimento reduzido) substituída no mesmo quadro pode nunca resolver `finished`.
        await Promise.race([new Promise((fim) => setTimeout(fim, 800)), Promise.all(document.getAnimations().filter((a) => a.effect.getComputedTiming().iterations !== Infinity).map((a) => a.finished.catch(() => {})))]);
    });
}
export async function contraste(page) {
    await assentar(page);
    const medida = await page.evaluate(medir);
    return { ...medida, falhas: [...new Set(medida.falhas)] };
}
