/**
 * Auditoria (REQ-444): lista, filtros, paginação e detalhe. Só consulta. Os textos vêm do servidor e entram por `textContent`.
 */
(function () {
    'use strict';

    var painel = document.getElementById('admin-auditoria-painel');
    if (!painel) return;

    var rotulos = painel.dataset;
    var no = function (id) { return document.getElementById('aud-' + id); };
    var filtros = { classe: no('filtro-classe'), resultado: no('filtro-resultado'), canal: no('filtro-canal'), autor: no('filtro-autor'), data_de: no('filtro-de'), data_ate: no('filtro-ate') };
    var corpo = no('corpo');
    var modal = no('modal');
    var estado = { itens: [], pagina: 1, paginas: 1, pedido: 0, espera: null, limpando: false };
    var SELOS = { ok: 'c2fc-selo-ativo', recusado: 'c2fc-selo-recusado', falhou: 'c2fc-selo-recusado', incerto: 'c2fc-selo-inativo' };

    function criar(tag, classe, texto) {
        var elemento = document.createElement(tag);
        if (classe) elemento.className = classe;
        if (texto !== undefined && texto !== null) elemento.textContent = String(texto);
        return elemento;
    }

    function selo(item) {
        return criar('span', 'c2fc-selo ' + (SELOS[item.resultado] || 'c2fc-selo-inativo'), item.resultado_rotulo);
    }

    function mostrarErro(texto) {
        no('mensagem').textContent = texto || '';
        no('mensagem').classList.toggle('hidden', !texto);
    }

    // ===== Transporte (contrato AJAX do Gestor: `ajax=sim`; o global.js injeta o X-CSRF-Token)

    function pedir(dados) {
        var params = new URLSearchParams({ opcao: 'painel', ajax: 'sim', ajaxOpcao: 'eventos' });
        Object.keys(dados).forEach(function (chave) { params.set(chave, dados[chave]); });

        return fetch(window.location.pathname, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: params
        }).then(function (resposta) {
            if (resposta.status === 401) {
                window.location.href = (window.gestor && window.gestor.raiz ? window.gestor.raiz : '/') + 'signin/';
                throw new Error(rotulos.msgErro);
            }
            return resposta.json().catch(function () { throw new Error(rotulos.msgErro); });
        }).then(function (json) {
            if (!json || json.status !== 'Ok') throw new Error((json && json.message) || rotulos.msgErro);
            return json.data;
        });
    }

    // ===== Lista

    function celula(linha, conteudo, classe) {
        var td = criar('td', classe);
        if (conteudo instanceof Node) td.appendChild(conteudo);
        else td.textContent = conteudo || rotulos.nenhum;
        linha.appendChild(td);
    }

    function filtrando() {
        return Object.keys(filtros).some(function (nome) { return filtros[nome].value !== ''; });
    }

    function renderizar(total) {
        corpo.textContent = '';
        estado.itens.forEach(function (item, indice) {
            var linha = criar('tr');
            celula(linha, item.horario, 'whitespace-nowrap tabular-nums');
            celula(linha, item.classe);
            celula(linha, item.acao);
            celula(linha, item.autor, 'break-words');
            celula(linha, item.recurso, 'break-all');
            celula(linha, item.canal);
            celula(linha, selo(item));
            var botao = criar('button', 'c2fc-botao c2fc-botao-pequeno', rotulos.verRotulo);
            botao.type = 'button';
            botao.dataset.indice = String(indice);
            botao.setAttribute('data-c2f-dica', rotulos.verDica);
            botao.setAttribute('data-c2f-dica-pos', 'top right');
            botao.setAttribute('aria-label', rotulos.verRotulo + ': ' + item.acao + ', ' + item.horario);
            celula(linha, botao, 'text-right');
            corpo.appendChild(linha);
        });
        no('tabela').classList.toggle('hidden', !estado.itens.length);
        no('vazio').classList.toggle('hidden', !!estado.itens.length);
        no('vazio-texto').textContent = filtrando() ? rotulos.vazioFiltro : rotulos.vazio;
        no('paginacao').textContent = rotulos.paginacao.replace('#pagina#', estado.pagina).replace('#paginas#', estado.paginas).replace('#total#', total);
        no('anterior').disabled = estado.pagina <= 1;
        no('proxima').disabled = estado.pagina >= estado.paginas;
    }

    function carregar() {
        var pedido = ++estado.pedido;
        var dados = { pagina: estado.pagina };
        Object.keys(filtros).forEach(function (nome) { dados[nome] = filtros[nome].value.trim(); });
        painel.setAttribute('aria-busy', 'true');

        return pedir(dados).then(function (lista) {
            // Resposta de um filtro que já mudou.
            if (pedido !== estado.pedido) return;
            estado.itens = lista.itens || [];
            estado.pagina = lista.pagina;
            estado.paginas = lista.paginas;
            mostrarErro('');
            renderizar(lista.total);
        }).catch(function (erro) {
            if (pedido === estado.pedido) mostrarErro(erro.message || rotulos.msgErro);
        }).then(function () {
            if (pedido === estado.pedido) painel.setAttribute('aria-busy', 'false');
        });
    }

    function filtrar() {
        if (estado.limpando) return Promise.resolve();
        clearTimeout(estado.espera);
        estado.pagina = 1;
        return carregar();
    }

    // ===== Detalhe

    function linhaDetalhe(rotulo, valor) {
        var bloco = criar('div');
        bloco.appendChild(criar('dt', 'c2fc-campo-rotulo', rotulo));
        bloco.appendChild(criar('dd', 'm-0 break-words', valor || rotulos.nenhum));
        return bloco;
    }

    function abrir(item) {
        var dados = no('detalhe');
        dados.textContent = '';
        [['colHorario', item.horario], ['colClasse', item.classe], ['colAcao', item.acao], ['colResultado', item.resultado_rotulo], ['colCodigo', item.codigo], ['colAutor', item.autor],
            ['colRecurso', item.recurso], ['colCanal', item.canal], ['colUid', item.uid]].forEach(function (par) {
            dados.appendChild(linhaDetalhe(rotulos[par[0]], par[1]));
        });
        var diferenca = no('diferenca');
        diferenca.textContent = '';
        (item.diferenca || []).forEach(function (campo) { diferenca.appendChild(linhaDetalhe(campo.campo, campo.valores)); });
        no('diferenca-vazia').classList.toggle('hidden', !!(item.diferenca && item.diferenca.length));
        if (typeof modal.showModal === 'function') modal.showModal();
        else modal.setAttribute('open', '');
    }

    function fechar() {
        if (typeof modal.close === 'function') modal.close();
        else modal.removeAttribute('open');
    }

    // ===== Eventos da tela

    ['classe', 'resultado', 'canal', 'data_de', 'data_ate'].forEach(function (nome) { filtros[nome].addEventListener('change', filtrar); });
    filtros.autor.addEventListener('input', function () {
        clearTimeout(estado.espera);
        estado.espera = setTimeout(filtrar, 350);
    });
    no('limpar').addEventListener('click', function () {
        // O seletor da interface acompanha o campo pelo `change`; o pedido ao servidor é um só, no fim.
        estado.limpando = true;
        Object.keys(filtros).forEach(function (nome) {
            if (filtros[nome].value === '') return;
            filtros[nome].value = '';
            filtros[nome].dispatchEvent(new Event('change', { bubbles: true }));
        });
        estado.limpando = false;
        filtrar();
    });
    no('atualizar').addEventListener('click', carregar);
    no('anterior').addEventListener('click', function () { if (estado.pagina > 1) { estado.pagina--; carregar(); } });
    no('proxima').addEventListener('click', function () { if (estado.pagina < estado.paginas) { estado.pagina++; carregar(); } });
    corpo.addEventListener('click', function (evento) {
        var botao = evento.target.closest('button[data-indice]');
        if (botao) abrir(estado.itens[Number(botao.dataset.indice)]);
    });
    no('modal-fechar').addEventListener('click', fechar);

    if (rotulos.disponivel === '1') carregar();
    else no('consulta').classList.add('hidden');
})();
