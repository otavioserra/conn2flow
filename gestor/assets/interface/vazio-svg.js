/** UI 3.0 (req-361/BL-088): cenas SVG inline para estados vazios. Zero dependência; texto sempre via textContent. */
(function (global) {
    'use strict';

    var CENAS = ['lista-vazia', 'busca-vazia', 'sucesso', 'erro', 'boas-vindas'];

    // Cada traço: [d, classe extra]. pathLength=1 permite animar stroke-dashoffset 1 -> 0 no CSS.
    var DESENHOS = {
        'lista-vazia': ['M14 20h52v40H14z', 'M14 34h52', 'M26 46h20', 'M26 54h12'],
        'busca-vazia': ['M34 34m-18 0a18 18 0 1 0 36 0a18 18 0 1 0-36 0', 'M47 47l18 18', 'M27 28l14 12', 'M41 28l-14 12'],
        'sucesso': ['M40 40m-26 0a26 26 0 1 0 52 0a26 26 0 1 0-52 0', 'M28 41l9 9 16-18'],
        'erro': ['M40 40m-26 0a26 26 0 1 0 52 0a26 26 0 1 0-52 0', 'M40 26v18', 'M40 54v1'],
        'boas-vindas': ['M16 56l10-34 32 22z', 'M26 22l-4-10', 'M58 44l10 2', 'M44 18l6-8']
    };

    function svg(cena) {
        var tracos = DESENHOS[cena] || DESENHOS['lista-vazia'];
        var corpo = tracos.map(function (d, i) {
            return '<path class="c2fc-vazio-traco" style="--i:' + i + '" pathLength="1" d="' + d + '"/>';
        }).join('');
        return '<svg class="c2fc-vazio-svg" viewBox="0 0 80 80" width="96" height="96" fill="none" stroke="currentColor"'
            + ' stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' + corpo + '</svg>';
    }

    function filho(container) {
        return Array.prototype.filter.call(container.children, function (el) { return el.classList.contains('c2fc-vazio'); })[0] || null;
    }

    function render(container, opcoes) {
        if (!container || typeof container.appendChild !== 'function') return null;
        opcoes = opcoes || {};
        var cena = CENAS.indexOf(opcoes.cena) !== -1 ? opcoes.cena : 'lista-vazia';
        var antigo = filho(container);
        var raiz = document.createElement('div');
        raiz.className = 'c2fc-vazio c2fc-vazio-' + cena;
        raiz.setAttribute('data-cena', cena);
        var arte = document.createElement('div');
        arte.className = 'c2fc-vazio-arte';
        arte.innerHTML = svg(cena); // marcação estática interna, sem dados do usuário
        raiz.appendChild(arte);
        if (opcoes.titulo) {
            var t = document.createElement('p');
            t.className = 'c2fc-vazio-titulo';
            t.textContent = String(opcoes.titulo);
            raiz.appendChild(t);
        }
        if (opcoes.texto) {
            var p = document.createElement('p');
            p.className = 'c2fc-vazio-texto';
            p.textContent = String(opcoes.texto);
            raiz.appendChild(p);
        }
        if (antigo) antigo.replaceWith(raiz); else container.appendChild(raiz);
        return raiz;
    }

    global.c2fVazio = { cenas: CENAS.slice(), svg: svg, render: render };
})(window);
