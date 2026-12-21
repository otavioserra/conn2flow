/**
 * REQ-388: comportamento da galeria dentro da amostra. Roda antes dos controladores reais e só faz três coisas:
 * isola o documento (armazenamento, rede, navegação), força `hover` e `foco` na matriz de estados e liga os botões de exemplo.
 */
(() => {
    const { linhas, textos } = window.galeriaDados;

    // ---------- isolamento: os controladores reais guardam abas, largura do menu e filtros; aqui cada amostra tem a sua memória.
    const memoria = () => {
        const mapa = new Map();
        return { getItem: (k) => (mapa.has(k) ? mapa.get(k) : null), setItem: (k, v) => { mapa.set(k, String(v)); }, removeItem: (k) => { mapa.delete(k); }, clear: () => mapa.clear() };
    };
    for (const nome of ['localStorage', 'sessionStorage']) Object.defineProperty(window, nome, { value: memoria() });

    let listaEstado = 'normal';
    const lista = (opcoes) => {
        if (listaEstado === 'erro') return Promise.reject(new Error('galeria'));
        if (listaEstado === 'carregando') return new Promise((_, recusar) => opcoes.signal.addEventListener('abort', () => recusar(new DOMException('', 'AbortError'))));
        const p = new URLSearchParams(opcoes.body), todas = listaEstado === 'vazio' ? [] : linhas;
        const achadas = todas.filter((l) => l.nome.toLowerCase().includes(p.get('search[value]').toLowerCase())).sort((a, b) => a.nome.localeCompare(b.nome) * (p.get('order[0][dir]') === 'desc' ? -1 : 1));
        const inicio = Number(p.get('start'));
        return Promise.resolve(Response.json({ data: achadas.slice(inicio, inicio + Number(p.get('length'))), recordsFiltered: achadas.length, recordsTotal: todas.length }));
    };
    // Sem servidor por trás: a listagem recebe as linhas fictícias; qualquer outro pedido falha, e o controlador real mostra o próprio erro.
    window.fetch = (endereco, opcoes = {}) => (new URL(endereco, location.href).pathname === '/galeria-lista/' ? lista(opcoes) : Promise.resolve(new Response(null, { status: 503 })));
    // Links, formulários e location.assign() não saem da amostra; só a hospedeira a recarrega.
    window.navigation?.addEventListener('navigate', (ev) => { if (!ev.hashChange && !window.galeriaSair && ev.cancelable) ev.preventDefault(); });

    // ---------- estados forçados: repete cada regra real de :hover e :focus com uma classe no lugar da pseudoclasse, logo depois da
    // original e no mesmo grupo (camada, @media). Nenhuma cor é escrita aqui.
    const forcar = (grupo) => {
        for (let i = grupo.cssRules.length - 1; i >= 0; i--) {
            const regra = grupo.cssRules[i];
            if (regra.cssRules?.length) forcar(regra);
            if (!/:(hover|focus)/.test(regra.selectorText || '')) continue;
            const seletor = regra.selectorText.replace(/:focus-within/g, ':has(.g-foco)').replace(/:focus(-visible)?/g, '.g-foco').replace(/:hover/g, '.g-hover');
            // `:has()` dentro de `:has()` não é CSS válido: essa repetição (posição de dica) fica de fora.
            try { grupo.insertRule(seletor + regra.cssText.slice(regra.selectorText.length), i + 1); } catch { /* sem efeito na matriz */ }
        }
    };

    const acoes = {
        confirmar: () => c2fControles.dialogo.confirmar(textos['dialogo-mensagem'], { perigo: true }),
        alerta: () => c2fControles.dialogo.alerta(textos['toast-mensagem']),
        perguntar: () => c2fControles.dialogo.perguntar(textos['dialogo-pergunta'], textos['registro-1']),
        'modal-alerta': () => gestorInterfaceTailwind.alerta({ msg: textos['toast-mensagem'] }),
        'modal-delecao': () => gestorInterfaceTailwind.deletarConfirmacao(),
        carregando: () => {
            const alvo = document.querySelector('[data-galeria-carregando]');
            c2fControles.carregando(alvo, !alvo.querySelector('.c2fc-carregando'));
        },
    };

    document.addEventListener('click', (ev) => {
        const acao = ev.target.closest('[data-galeria]')?.dataset.galeria;
        if (acao?.startsWith('aviso-')) c2fControles.aviso(textos['toast-mensagem'], acao.slice(6));
        else if (acao) acoes[acao]();
    });
    document.addEventListener('submit', (ev) => { ev.preventDefault(); c2fControles.aviso(textos['form-enviado'], 'info'); });
    document.addEventListener('change', (ev) => {
        if (ev.target.id !== 'topbar-language') return;
        ev.stopImmediatePropagation();
        window.frameElement?.dispatchEvent(new CustomEvent('galeria:idioma', { detail: ev.target.value }));
    }, true);
    document.addEventListener('c2f:mudou', (ev) => {
        if (ev.target.id === 'galeria-lista-estado') {
            listaEstado = ev.detail.valor;
            const { estado, carregar } = document.querySelector('[data-c2f-listar]').c2fLista;
            estado.busca = document.querySelector('[data-lista-busca]').value = listaEstado === 'busca' ? 'zzz' : '';
            carregar();
        } else if (ev.target === document.querySelector('[data-c2f-abas]')) {
            window.frameElement?.dispatchEvent(new CustomEvent('galeria:aba', { detail: ev.detail.valor }));
        }
    });

    window.addEventListener('load', () => {
        for (const folha of document.styleSheets) forcar(folha);
        for (const celula of document.querySelectorAll('[data-estado="hover"], [data-estado="foco"]')) {
            celula.querySelector('.c2fc-select-gatilho, .c2fc-chave input, input, button').classList.add(`g-${celula.dataset.estado}`);
        }
        for (const alvo of document.querySelectorAll('[data-galeria-vazio]')) {
            alvo.append(c2fVazio.render(alvo, { cena: alvo.dataset.galeriaVazio, titulo: textos['vazio-titulo'], texto: textos['vazio-texto'] }));
        }
        // Dispensa dos testes: a amostra está pronta quando tudo acima rodou.
        document.documentElement.dataset.galeriaPronta = '1';
    });
})();
