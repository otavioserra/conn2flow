/** Listagem do painel (req-220): servidor pagina/ordena/busca; sem jQuery/DataTables. */
(function (global) {
    'use strict';

    var CHAVE_IDIOMA = 'c2f-interface-list-language';

    // Clique simples: só esta coluna (asc, depois desc). Com Ctrl/⌘/Shift: soma a coluna às outras;
    // na que já está na lista, asc → desc → sai.
    function proximaOrdem(ordem, indice, somar) {
        var atual = ordem.find(function (o) { return Number(o[0]) === indice; });
        if (!somar) return [[indice, atual && atual[1] === 'asc' ? 'desc' : 'asc']];
        if (!atual) return ordem.concat([[indice, 'asc']]);
        if (atual[1] === 'asc') return ordem.map(function (o) { return Number(o[0]) === indice ? [indice, 'desc'] : o; });
        var resto = ordem.filter(function (o) { return Number(o[0]) !== indice; });
        return resto.length ? resto : [[indice, 'asc']];
    }

    function iniciarInterno(raiz, config) {
        if (!raiz || raiz.c2fLista) return raiz && raiz.c2fLista;
        var estado = { inicio: Number(config.displayStart) || 0, quantidade: Number(config.pageLength) || 25,
            ordem: config.order || [], busca: '', total: 0, sequencia: 0, carregando: false };
        var mensagens = raiz.dataset;
        var timer, abortar;
        function q(seletor) { return raiz.querySelector(seletor); }
        function clonar(tipo) {
            var conteudo = q('template[data-lista-' + tipo + ']').content;
            return (conteudo.querySelector('th, td') || conteudo.firstElementChild).cloneNode(true);
        }
        var anterior = q('[data-lista-anterior]'), proxima = q('[data-lista-proxima]');
        var corpo = q('[data-lista-linhas]'), cabecalho = q('[data-lista-colunas]');
        var idiomas = config.idiomas || [];
        var seletorIdioma;
        if (idiomas.length > 1) {
            var modeloIdioma = q('template[data-lista-filtro-idioma]');
            modeloIdioma.before(modeloIdioma.content.cloneNode(true));
            seletorIdioma = q('[data-lista-idioma]');
            idiomas.forEach(function (idioma) {
                var opcao = document.createElement('option');
                opcao.value = opcao.textContent = idioma;
                seletorIdioma.appendChild(opcao);
            });
            try {
                var salvo = global.localStorage.getItem(CHAVE_IDIOMA);
                if (idiomas.includes(salvo)) seletorIdioma.value = salvo;
            } catch (e) { /* A listagem também funciona sem acesso ao armazenamento. */ }

            seletorIdioma.addEventListener('change', function () {
                try { global.localStorage.setItem(CHAVE_IDIOMA, seletorIdioma.value); } catch (e) { /* opcional */ }
                estado.inicio = 0;
                carregar();
            });
        }
        var colunas = config.columns.map(function (coluna, i) { return { coluna: coluna, indice: i }; })
            .filter(function (item) { return item.coluna.visible !== false && (item.indice !== 0 || Object.keys(config.opcoes || {}).length); });

        function urlIdiomaLinha(url, linha) {
            var raizPainel = new URL(global.gestor.raiz, global.location.href);
            if (idiomas.length && linha.language !== global.gestor.language) {
                if (!idiomas.includes(linha.language) || !url.pathname.startsWith(raizPainel.pathname)) return null;
                var raizSemIdioma = new URL(global.gestor.raizSemLang, global.location.href);
                var prefixo = new URL(encodeURIComponent(linha.language) + '/', raizSemIdioma).pathname;
                url.pathname = prefixo + url.pathname.slice(raizPainel.pathname.length);
            }
            return url;
        }

        // REQ-348: Editar e Clonar abrem o registro de outro idioma com `record_lang`, sem trocar o
        // prefixo da rota — o painel continua no idioma do operador.
        function registroOutroIdioma(opcao, linha) {
            return idiomas.length && !opcao.opcao && /^(editar|clonar|edit|clone)\/?$/.test(opcao.url || '')
                && linha.language !== global.gestor.language && idiomas.includes(linha.language);
        }

        function urlAcao(opcao, linha) {
            var base = new URL(config.url, new URL(global.gestor.raiz, global.location.href));
            var url = new URL(opcao.url || '', base);
            var recordLang = registroOutroIdioma(opcao, linha);
            if (url.origin !== global.location.origin || !/^https?:$/.test(url.protocol)
                || (!recordLang && !urlIdiomaLinha(url, linha))) return null;
            // The interface routes receive `id`, even when the SQL primary key has another name.
            url.searchParams.set('id', linha[config.acoesId]);
            if (recordLang) url.searchParams.set('record_lang', linha.language);
            if (!opcao.url) url.searchParams.set('opcao', opcao.opcao);
            if (opcao.opcao === 'status') url.searchParams.set('status', opcao.status_mudar);
            if (opcao.opcao === 'excluir' || opcao.opcao === 'status') {
                var token = (document.querySelector('meta[name="csrf-token"]') || {}).content || global.gestor.csrfToken;
                if (!token) return null;
                url.searchParams.set('_csrf_token', token);
                if (idiomas.length) url.searchParams.set('listLanguage', linha.language);
            }
            return url.href;
        }

        // req-219: a cor de cada opção (`cor` no PHP, vocabulário do Fomantic: "basic blue", "red"…) vira
        // classe `c2fc-cor-*` de controles.css; excluir sem cor declarada fica vermelho.
        var CORES = ['blue', 'teal', 'green', 'olive', 'yellow', 'orange', 'brown', 'red', 'pink', 'violet', 'purple', 'grey', 'black'];
        function corDe(opcao, excluir) {
            var palavras = String(opcao.cor || '').toLowerCase().split(/\s+/);
            var cor = CORES.filter(function (c) { return palavras.indexOf(c) !== -1; })[0];
            return cor || (excluir ? 'red' : 'blue');
        }

        // req-219: HTML de formatador declarado no servidor (ex.: `encapsular` do caminho no admin-paginas).
        // Nada de atributos ou eventos do HTML recebido: só o texto, links para o mesmo site (rótulo-link) e
        // rótulos/textos do Fomantic (`ui label`, `ui … text`) traduzidos para classes da biblioteca.
        function celulaSegura(destino, html, linhaIdioma) {
            var modelo = document.createElement('template');
            modelo.innerHTML = String(html == null ? '' : html);
            (function copiar(origem, alvo) {
                Array.prototype.forEach.call(origem.childNodes, function (no) {
                    if (no.nodeType === 3) { alvo.appendChild(document.createTextNode(no.nodeValue)); return; }
                    if (no.nodeType !== 1) return;
                    var tag = no.tagName.toLowerCase();
                    var classes = ' ' + (no.getAttribute('class') || '') + ' ';
                    var novo = null;
                    if (tag === 'a') {
                        try {
                            var url = new URL(no.getAttribute('href') || '', global.location.href);
                            if (url.origin === global.location.origin && /^https?:$/.test(url.protocol)
                                && (!linhaIdioma || urlIdiomaLinha(url, linhaIdioma))) {
                                novo = document.createElement('a');
                                novo.href = url.href;
                                novo.className = 'c2fc-rotulo';
                            }
                        } catch (e) { novo = null; }
                    } else if (/ (label|c2fc-rotulo) /.test(classes)) {
                        // a cor passa só se for da paleta (`ui green label` ou `c2fc-rotulo c2fc-cor-green`)
                        var cor = (classes.match(/ (?:c2fc-cor-)?(red|orange|yellow|olive|green|teal|blue|violet|purple|pink|brown|grey|black) /) || [])[1];
                        novo = document.createElement('span');
                        novo.className = 'c2fc-rotulo' + (cor ? ' c2fc-cor-' + cor : '');
                    } else if (/ text /.test(classes)) {
                        novo = document.createElement('span');
                        novo.className = 'c2fc-texto-suave';
                    }
                    if (novo) { novo.textContent = no.textContent; alvo.appendChild(novo); }
                    else copiar(no, alvo);
                });
            })(modelo.content, destino);
        }

        function acoes(linha) {
            var grupo = clonar('acoes');
            Object.keys(config.opcoes || {}).forEach(function (chave) {
                var opcao = config.opcoes[chave];
                if (opcao.opcao === 'status' && opcao.status_atual !== linha[config.status]) return;
                var excluir = opcao.opcao === 'excluir', botao = clonar(excluir ? 'excluir' : 'acao');
                var url = urlAcao(opcao, linha);
                if (!url) return;
                botao.className = 'c2fc-acao c2fc-cor-' + corDe(opcao, excluir);
                // REQ-365: dica da biblioteca c2f (data-c2f-dica + posição), não o title nativo nem o data-tooltip do Fomantic
                if (opcao.tooltip) { botao.setAttribute('data-c2f-dica', opcao.tooltip); botao.setAttribute('data-c2f-dica-pos', 'top'); }
                botao.setAttribute('aria-label', opcao.tooltip || '');
                botao.dataset.listaAcao = chave;
                var icone = document.createElement('i');
                icone.setAttribute('data-lucide', opcao.lucide || 'circle');
                icone.setAttribute('aria-hidden', 'true');
                botao.appendChild(icone);
                if (!excluir) botao.href = url;
                else botao.addEventListener('click', async function () {
                    if (botao.disabled) return;
                    botao.disabled = true;
                    try {
                        var sim = await global.c2fControles.dialogo.confirmar(mensagens.mensagemExcluir,
                            { perigo: true, titulo: mensagens.tituloExcluir, ok: mensagens.confirmar, cancelar: mensagens.cancelar });
                        if (sim) {
                            // Token lido novamente depois do diálogo (pode ter sido renovado).
                            var destino = urlAcao(opcao, linha);
                            if (destino) global.location.assign(destino);
                        }
                    } finally { botao.disabled = false; }
                });
                grupo.appendChild(botao);
            });
            return grupo;
        }

        function atualizarPaginacao() {
            anterior.disabled = estado.carregando || estado.inicio === 0;
            proxima.disabled = estado.carregando || estado.inicio + estado.quantidade >= estado.total;
        }

        // req-361: cena SVG decorativa ao lado do <p role=status>, que segue anunciando o texto.
        // Sem c2fVazio carregado, fica só o texto.
        function cenaAtual() {
            var host = q('[data-lista-mensagem]').parentNode;
            return Array.prototype.filter.call(host.children, function (el) { return el.classList.contains('c2fc-vazio'); })[0] || null;
        }
        function cenaVazia(cena, textos) {
            var host = q('[data-lista-mensagem]').parentNode;
            var antiga = cenaAtual();
            if (!cena || !global.c2fVazio || typeof global.c2fVazio.render !== 'function') {
                if (antiga) antiga.remove();
                return;
            }
            // A mesma cena já na tela fica (buscas vazias seguidas não reiniciam o desenho a cada tecla).
            if (antiga && antiga.getAttribute('data-cena') === cena) {
                antiga.style.visibility = '';
                return;
            }
            textos = textos || {};
            var no = global.c2fVazio.render(host, { cena: cena, titulo: textos.titulo, texto: textos.texto });
            if (no) q('[data-lista-mensagem]').after(no);
        }

        // req-362 (CA-4): estado da listagem em `data-lista-estado` (o CSS do controles.css decide o que aparece):
        // inicial (1º render do PHP, filtros/tabela invisíveis sem mudar o layout), normal, vazio (0 registros
        // na base: só o Empty State), busca (filtro sem resultado: filtros + Empty State) e erro.
        function definirEstado(nome) { raiz.setAttribute('data-lista-estado', nome); }

        function renderizar(dados) {
            estado.total = Number(dados.recordsFiltered) || 0;
            corpo.replaceChildren();
            (dados.data || []).forEach(function (linha) {
                var tr = document.createElement('tr');
                colunas.forEach(function (item) {
                    var td = clonar('td');
                    if (item.indice === 0) td.appendChild(acoes(linha));
                    else {
                        var valor = linha[item.coluna.data];
                        // Formatadores legados podem envolver rótulos em HTML. A listagem nova exibe
                        // seu texto, sem interpretar atributos/eventos ou HTML de dados do usuário.
                        if (item.coluna.html) celulaSegura(td, valor, item.coluna.htmlIdioma ? linha : null);
                        else td.textContent = valor == null ? '' : String(valor);
                    }
                    tr.appendChild(td);
                });
                corpo.appendChild(tr);
            });
            q('[data-lista-mensagem]').textContent = dados.data.length ? '' : mensagens.vazia;
            // `recordsTotal` (PHP: contagem sem busca nem idioma escolhido) separa "tabela vazia" de "filtro sem resultado".
            var total = dados.recordsTotal;
            var baseVazia = total != null && total !== '' && Number.isFinite(Number(total))
                ? Number(total) === 0 : !estado.busca && !(seletorIdioma && seletorIdioma.value);
            if (dados.data.length) { definirEstado('normal'); cenaVazia(null); }
            else if (baseVazia) { definirEstado('vazio'); cenaVazia('lista-vazia', { titulo: mensagens.vazioTitulo, texto: mensagens.vazioTexto }); }
            else { definirEstado('busca'); cenaVazia('busca-vazia', { titulo: mensagens.buscaTitulo, texto: mensagens.buscaTexto }); }
            raiz.setAttribute('data-lista-cena', cenaAtual() ? 'sim' : 'nao');
            q('[data-lista-resumo]').textContent = mensagens.resumo
                .replace('{inicio}', estado.total ? estado.inicio + 1 : 0)
                .replace('{fim}', Math.min(estado.inicio + dados.data.length, estado.total)).replace('{total}', estado.total);
            desenharOrdem();
            if (global.lucide) global.lucide.createIcons({ root: raiz });
        }

        // Seta e, com mais de uma coluna, a prioridade (↑1, ↓2…). Coluna sem ordem fica vazia; o CSS mostra
        // uma seta fraca no hover para indicar que dá para ordenar por ela.
        function desenharOrdem() {
            colunas.forEach(function (item, i) {
                var posicao = estado.ordem.findIndex(function (o) { return Number(o[0]) === item.indice; });
                var ordem = posicao >= 0 ? estado.ordem[posicao] : null;
                cabecalho.children[i].setAttribute('aria-sort', ordem ? (ordem[1] === 'asc' ? 'ascending' : 'descending') : 'none');
                cabecalho.children[i].querySelector('[data-lista-direcao]').textContent = ordem
                    ? (ordem[1] === 'asc' ? '↑' : '↓') + (estado.ordem.length > 1 ? String(posicao + 1) : '') : '';
            });
        }

        async function carregar() {
            var sequencia = ++estado.sequencia;
            if (abortar) abortar.abort();
            abortar = new AbortController();
            estado.carregando = true;
            raiz.setAttribute('aria-busy', 'true');
            atualizarPaginacao();
            q('[data-lista-mensagem]').textContent = mensagens.carregando;
            // Durante o carregamento a cena some da vista sem sair do DOM: `visibility` não reinicia a animação
            // do traço se a resposta trouxer a mesma cena (`display`/`hidden` reiniciariam) e não muda a altura.
            var cenaAnterior = cenaAtual();
            // REQ-365: exceto em "busca" (digitar mais uma tecla com a lupa já na tela não pode piscar a cada requisição).
            if (cenaAnterior && raiz.getAttribute('data-lista-estado') !== 'busca') cenaAnterior.style.visibility = 'hidden';
            var params = new URLSearchParams({ ajax: 'sim', opcao: 'listar', ajaxOpcao: 'listar', draw: sequencia,
                start: estado.inicio, length: estado.quantidade, 'search[value]': estado.busca });
            if (seletorIdioma) params.set('listLanguage', seletorIdioma.value);
            estado.ordem.forEach(function (ordem, i) {
                params.set('order[' + i + '][column]', ordem[0]);
                params.set('order[' + i + '][dir]', ordem[1]);
            });
            try {
                var resposta = await global.fetch(new URL(config.url, new URL(global.gestor.raiz, global.location.href)).href,
                    { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: params, signal: abortar.signal });
                if (sequencia !== estado.sequencia) return;
                if (resposta.status === 401) { global.location.assign(new URL('signin/', new URL(global.gestor.raiz, global.location.href)).href); return; }
                if (!resposta.ok) throw new Error('http');
                var dados = await resposta.json();
                if (sequencia !== estado.sequencia) return;
                // Listagem usa o envelope DataTables do endpoint existente, não `status: Ok`.
                if (!dados || !Array.isArray(dados.data) || !Number.isFinite(Number(dados.recordsFiltered))) throw new Error('response');
                if (estado.inicio > 0 && estado.inicio >= Number(dados.recordsFiltered)) { estado.inicio = 0; return carregar(); }
                renderizar(dados);
            } catch (erro) {
                if (sequencia === estado.sequencia && erro.name !== 'AbortError') {
                    q('[data-lista-mensagem]').textContent = mensagens.erro;
                    definirEstado('erro');
                    cenaVazia('erro');
                    raiz.setAttribute('data-lista-cena', 'nao');
                }
            } finally {
                if (sequencia === estado.sequencia) {
                    estado.carregando = false;
                    raiz.setAttribute('aria-busy', 'false');
                    atualizarPaginacao();
                }
            }
        }

        colunas.forEach(function (item) {
            var th = clonar('th'), botao = th.querySelector('button');
            botao.querySelector('span').textContent = item.indice === 0 ? mensagens.opcoes : item.coluna.name;
            botao.disabled = item.coluna.orderable === false;
            botao.addEventListener('click', function (evento) {
                estado.ordem = proximaOrdem(estado.ordem, item.indice, evento.ctrlKey || evento.metaKey || evento.shiftKey);
                estado.inicio = 0; desenharOrdem(); carregar();
            });
            cabecalho.appendChild(th);
        });
        function buscar() { clearTimeout(timer); estado.busca = q('[data-lista-busca]').value; estado.inicio = 0; carregar(); }
        q('[data-lista-busca]').addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(buscar, 300); });
        q('[data-lista-busca]').addEventListener('keydown', function (evento) { if (evento.key === 'Enter') { evento.preventDefault(); buscar(); } });
        q('[data-lista-quantidade]').value = String(estado.quantidade);
        // o select de quantidade pode já ter virado controle da biblioteca: relê o valor nativo
        var ctlQuantidade = global.c2fControles && typeof global.c2fControles.de === 'function' && global.c2fControles.de(q('[data-lista-quantidade]'));
        if (ctlQuantidade) ctlQuantidade.atualizar();
        q('[data-lista-quantidade]').addEventListener('change', function () { estado.quantidade = Number(this.value); estado.inicio = 0; carregar(); });
        anterior.addEventListener('click', function () { estado.inicio = Math.max(0, estado.inicio - estado.quantidade); carregar(); });
        proxima.addEventListener('click', function () { estado.inicio += estado.quantidade; carregar(); });
        if (!raiz.hasAttribute('data-lista-estado')) definirEstado('inicial');
        raiz.c2fLista = { carregar: carregar, estado: estado };
        carregar();
        return raiz.c2fLista;
    }

    // REQ-362 (M-4): o HTML nasce em `inicial` (filtros/tabela invisíveis). Falha ao montar (template ausente,
    // config incompleta) nunca pode deixar a listagem invisível: volta a `normal` e relança o erro.
    function iniciar(raiz, config) {
        try { return iniciarInterno(raiz, config); }
        catch (erro) {
            if (raiz && raiz.getAttribute && raiz.getAttribute('data-lista-estado') === 'inicial') raiz.setAttribute('data-lista-estado', 'normal');
            throw erro;
        }
    }

    global.c2fListaTailwind = { iniciar: iniciar, proximaOrdem: proximaOrdem };
    function boot() {
        var config = global.gestor && global.gestor.interface && global.gestor.interface.lista;
        var raiz = document.querySelector('[data-c2f-listar]');
        if (config) iniciar(raiz, config);
        else if (raiz && raiz.getAttribute('data-lista-estado') === 'inicial') raiz.setAttribute('data-lista-estado', 'normal');
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
    else boot();
})(window);
