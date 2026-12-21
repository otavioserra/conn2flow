/**
 * REQ-388: página hospedeira. Cada amostra é um iframe: ids, foco, atalhos, diálogos, camadas de topo e `<html>` são por
 * documento, e é no `<html>` que o Core aplica o tema.
 * Endereço reproduzível: /?idioma=pt-br&a=original.pt-br.visao-geral&b=classic.en.listas (`b` presente = duas amostras).
 */
(() => {
    const url = new URL(location.href);
    const comparar = document.getElementById('comparar');
    const instancias = [...document.querySelectorAll('[data-instancia]')].map((raiz) => ({
        id: raiz.dataset.instancia, raiz, tema: raiz.querySelector('[data-tema]'), idioma: raiz.querySelector('[data-idioma]'), quadro: raiz.querySelector('iframe'), aba: 'visao-geral',
    }));

    const registrar = () => {
        for (const i of instancias) {
            if (i.raiz.hidden) url.searchParams.delete(i.id);
            else url.searchParams.set(i.id, [i.tema.value, i.idioma.value, i.aba].join('.'));
        }
        history.replaceState(null, '', url);
    };

    // O texto vem do servidor, então trocar o idioma recarrega só esta amostra. `replace` não cria passo no Voltar.
    const carregar = (i) => {
        i.carregada = true;
        i.quadro.contentWindow.galeriaSair = true;
        i.quadro.contentWindow.location.replace(`/_galeria/amostra?${new URLSearchParams({ idioma: i.idioma.value, tema: i.tema.value, tab: i.aba })}`);
    };

    // Como na topbar real: as folhas de todos os temas já estão na página e trocar é mudar o atributo do <html>. Nada é gravado.
    const vestir = (i) => i.quadro.contentDocument.documentElement?.setAttribute('data-c2f-appearance', i.tema.value);

    const mostrar = (i, sim) => {
        i.raiz.hidden = !sim;
        if (sim && !i.carregada) carregar(i);
    };

    for (const i of instancias) {
        const [tema, idioma, aba] = (url.searchParams.get(i.id) || '').split('.');
        if ([...i.tema.options].some((o) => o.value === tema)) i.tema.value = tema;
        if ([...i.idioma.options].some((o) => o.value === idioma)) i.idioma.value = idioma;
        if (/^[a-z-]+$/.test(aba || '')) i.aba = aba;
        i.tema.addEventListener('change', () => { vestir(i); registrar(); });
        i.idioma.addEventListener('change', () => { carregar(i); registrar(); });
        // O tema pode ter mudado enquanto a amostra carregava.
        i.quadro.addEventListener('load', () => vestir(i));
        // Avisos do amostra.js deste iframe.
        i.quadro.addEventListener('galeria:aba', (ev) => { i.aba = ev.detail; registrar(); });
        i.quadro.addEventListener('galeria:idioma', (ev) => { i.idioma.value = ev.detail; i.idioma.dispatchEvent(new Event('change')); });
    }

    const duas = (sim) => { comparar.setAttribute('aria-pressed', String(sim)); mostrar(instancias[1], sim); registrar(); };
    comparar.addEventListener('click', () => duas(instancias[1].raiz.hidden));
    mostrar(instancias[0], true);
    duas(url.searchParams.has('b') || (!url.searchParams.has('a') && innerWidth >= 1200));
})();
