/*
 * BATCH-090 (req-090): Gerenciador de arquivos por árvore física de diretórios.
 *
 * Duas telas convivem neste arquivo (ativadas por presença de container):
 *  - Listagem (#c2f-files-app): navegação física, 4 modos de visualização,
 *    breadcrumb, seleção em lote, miniaturas lazy em lote, CRUD de pastas.
 *  - Upload (#fileupload): drag & drop, seletor de tamanho de pré-visualização
 *    e escolha/criação da pasta de destino.
 */

// ===== Helpers puros (compartilhados)

function adminArquivosFormatBytes(a, b) {
	b = (typeof b === 'undefined') ? 2 : b;
	if (0 === a) return '0 Bytes';
	var c = 0 > b ? 0 : b, d = Math.floor(Math.log(a) / Math.log(1024));
	return parseFloat((a / Math.pow(1024, d)).toFixed(c)) + ' ' + ['Bytes', 'KB', 'MB', 'GB', 'TB', 'PB', 'EB', 'ZB', 'YB'][d];
}

function adminArquivosEsc(s) {
	return String(s === null || typeof s === 'undefined' ? '' : s)
		.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
		.replace(/"/g, '&quot;').replace(/'/g, '&#39;');
}

// Junta um diretório relativo com um nome de item, evitando barras duplicadas.
function adminArquivosJoin(dir, nome) {
	if (!dir) return nome;
	return dir.replace(/\/+$/, '') + '/' + nome;
}

// Extensões executáveis bloqueadas no cliente (espelha o backend; a autoridade é o servidor).
function adminArquivosExtensaoPerigosa(nome) {
	var perigosas = ['php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'pht', 'phps', 'phar',
		'cgi', 'pl', 'py', 'rb', 'sh', 'bash', 'ksh', 'zsh', 'com', 'exe', 'bat', 'cmd', 'msi',
		'dll', 'so', 'jar', 'asp', 'aspx', 'jsp', 'jspx', 'htaccess', 'htpasswd', 'ht', 'shtml'];
	var base = String(nome).toLowerCase().split('/').pop().split('\\').pop();
	if (base === '.htaccess' || base === '.htpasswd' || base === '.user.ini') return true;
	var partes = base.split('.');
	partes.shift();
	for (var i = 0; i < partes.length; i++) {
		if (perigosas.indexOf(partes[i]) !== -1) return true;
	}
	return false;
}

function adminArquivosTipoPorNome(nome) {
	var ext = String(nome).toLowerCase().split('.').pop();
	if (['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg', 'ico', 'avif', 'tiff'].indexOf(ext) !== -1) return 'image';
	if (['mp4', 'webm', 'ogv', 'mov', 'avi', 'mkv', 'm4v', 'wmv', 'flv', '3gp'].indexOf(ext) !== -1) return 'video';
	if (['mp3', 'wav', 'ogg', 'oga', 'flac', 'aac', 'm4a', 'wma', 'opus'].indexOf(ext) !== -1) return 'audio';
	return 'file';
}

// BATCH-140 (req-137): regras do despacho em lote no modo picker.

// Só arquivos são despachados ao módulo consumidor — pasta não é conteúdo selecionável.
function adminArquivosArquivosSelecionados(selecionados) {
	var arquivos = [];
	for (var k in selecionados) {
		if (!Object.prototype.hasOwnProperty.call(selecionados, k)) continue;
		if (!selecionados[k] || selecionados[k].tipo === 'pasta') continue;
		arquivos.push(selecionados[k]);
	}
	return arquivos;
}

// O botão de despacho em lote só existe dentro do iframe: fora dele não há pai para receber a
// mensagem, e a ação individual da listagem normal é copiar a URL, não selecionar.
function adminArquivosPickVisivel(paginaIframe, arquivos) {
	return !!paginaIframe && (arquivos || []).length > 0;
}

// REQ-243: no seletor de várias imagens a bandeja fica sempre à vista (com o botão de concluir); no seletor
// de um arquivo só, ela aparece quando há algo marcado.
function adminArquivosBandejaVisivel(paginaIframe, selecaoMultipla, arquivos) {
	return !!paginaIframe && (!!selecaoMultipla || (arquivos || []).length > 0);
}

// REQ-243: aviso ao documento que abriu o seletor. O identificador é outro para os consumidores do canal de
// arquivos (que leem `data` como um arquivo) ignorarem a mensagem.
function adminArquivosMensagemSeletor(acao) {
	return JSON.stringify({ moduloId: 'admin-arquivos-seletor', acao: acao });
}

// Mesmo contrato do envio individual (`.c2f-select`): o consumidor não distingue origem.
// `tipo` carrega o MIME (é o que os consumidores testam com /image\//), não 'arquivo'/'pasta'.
function adminArquivosPayloadPicker(item) {
	item = item || {};
	return {
		id: item.caminho || '',
		caminho: item.caminho || '',
		imgSrc: item.imgSrc || '',
		nome: item.nome || '',
		data: item.data || '',
		tipo: item.mime || ''
	};
}

// req-242: miniaturas da bandeja do seletor. Só arquivos entram (pasta não é despachada); cada uma leva
// o caminho no botão de remover, que desmarca o item sem fechar o seletor.
function adminArquivosBandejaHtml(arquivos, rotuloRemover) {
	var html = '';
	(arquivos || []).forEach(function (a) {
		if (!a || !a.caminho) return;
		var nome = adminArquivosEsc(a.nome || a.caminho);
		html += '<div class="c2f-pick-thumb" role="listitem" title="' + nome + '">' +
			'<img src="' + adminArquivosEsc(a.imgSrc || '') + '" alt="' + nome + '" loading="lazy">' +
			'<button type="button" class="c2f-pick-thumb-remove" data-caminho="' + adminArquivosEsc(a.caminho) + '" aria-label="' + adminArquivosEsc(rotuloRemover || '') + ': ' + nome + '">&times;</button>' +
			'</div>';
	});
	return html;
}

// Exposição para testes (Node) sem quebrar o browser.
if (typeof module !== 'undefined' && module.exports) {
	module.exports = {
		adminArquivosFormatBytes: adminArquivosFormatBytes,
		adminArquivosEsc: adminArquivosEsc,
		adminArquivosJoin: adminArquivosJoin,
		adminArquivosExtensaoPerigosa: adminArquivosExtensaoPerigosa,
		adminArquivosTipoPorNome: adminArquivosTipoPorNome,
		adminArquivosArquivosSelecionados: adminArquivosArquivosSelecionados,
		adminArquivosPickVisivel: adminArquivosPickVisivel,
		adminArquivosBandejaVisivel: adminArquivosBandejaVisivel,
		adminArquivosMensagemSeletor: adminArquivosMensagemSeletor,
		adminArquivosPayloadPicker: adminArquivosPayloadPicker,
		adminArquivosBandejaHtml: adminArquivosBandejaHtml
	};
}

$(document).ready(function () {

	if (typeof gestor === 'undefined' || !gestor.adminArquivos) return;

	var cfg = gestor.adminArquivos;
	var listUrl = gestor.raiz + gestor.moduloId + '/' + (cfg.provider ? window.location.search : '');
	var pickerOrigin = cfg.provider ? window.location.origin : '*';
	// req-240: no seletor (iframe) o corpo ganha a margem do gerenciador; o layout de iframe não a traz.
	if (cfg.paginaIframe && document.body) document.body.classList.add('c2f-arquivos-iframe');
	// req-242: aberto para escolher várias imagens, o título diz o que fazer.
	var tituloSeletor = document.getElementById('c2f-files-title');
	if (cfg.selecaoMultipla && tituloSeletor && tituloSeletor.getAttribute('data-title-multiple')) {
		tituloSeletor.textContent = tituloSeletor.getAttribute('data-title-multiple');
	}
	var i18n = cfg.i18n || {};
	var t = function (id) { return typeof i18n[id] !== 'undefined' ? i18n[id] : id; };
	var iconePadrao = {
		image: gestor.raiz + 'images/imagem-padrao.png',
		video: gestor.raiz + 'images/video-padrao.png',
		audio: gestor.raiz + 'images/audio-padrao.png',
		file: gestor.raiz + 'images/file-padrao.png'
	};

	// =====================================================================
	// TELA DE LISTAGEM
	// =====================================================================

	if ($('#c2f-files-app').length > 0) {

		var LS_DIR = 'adminArquivosDir';

		// BATCH-102: restaura a última pasta acessada (cache) — INCLUSIVE no modo picker (iframe), que
		// navega na mesma árvore de arquivos. Antes o picker era excluído do cache e sempre abria na
		// raiz, obrigando o usuário a refazer o caminho a cada seleção de arquivo.
		// Precedência: pasta explícita na URL (`?dir=`, ex.: botão "Adicionar" da listagem) > cache > raiz.
		var dirInicial = cfg.dirInicial || '';
		if (!cfg.dirExplicito && !cfg.provider) {
			var dirSalvo = localStorage.getItem(LS_DIR);
			if (dirSalvo !== null) dirInicial = dirSalvo;
		}

		var estado = {
			dir: dirInicial,
			pagina: 0,
			totalPaginas: 0,
			view: localStorage.getItem('adminArquivosView') || 'large',
			dados: null,
			selecionados: {}
		};

		// Mantém o href do botão "Adicionar" apontando para a pasta atual.
		function atualizarAddHref() {
			if (cfg.provider) return;
			var href = gestor.raiz + gestor.moduloId + '/adicionar/?dir=' + encodeURIComponent(estado.dir);
			if (cfg.paginaIframe) href += '&paginaIframe=sim' + (cfg.selecaoMultipla ? '&multiplo=sim' : '');
			$('.c2f-folder-tools a[data-id="adicionar"]').attr('href', href);
		}

		var $app = $('#c2f-files-app');
		var $lista = $('#c2f-files-list');
		var $breadcrumb = $('#c2f-breadcrumb');
		var $barra = $('#c2f-thumbs-bar');
		var $more = $('#c2f-more');
		if (cfg.provider) {
			$('#c2f-new-folder, #c2f-cut-selected, #c2f-delete-selected, .c2f-filter-accordion').hide();
			$('.c2f-folder-tools a[data-id="adicionar"]').toggle(cfg.provider.uploadInParent).on('click', function (event) {
				event.preventDefault();
				window.parent.postMessage({ moduloId: gestor.moduloId, action: 'provider-upload' }, pickerOrigin);
			});
		}

		// ===== Filtros server-side

		// ===== Busca instantânea (client-side) sobre os itens já carregados
		var $busca = $('#c2f-search');
		// req-240: os dois ícones são consultados na hora do uso. O Lucide troca o `<i>` por um `<svg>`
		// depois da carga; uma referência guardada aqui ficava apontando para o elemento descartado e o
		// botão de limpar nunca aparecia.
		var $caixaBusca = $('.c2f-search-box');

		function aplicarBusca() {
			if (!$busca.length) return;
			var q = ($busca.val() || '').trim().toLowerCase();
			$caixaBusca.find('.c2f-search-clear').toggleClass('hidden', q === '');
			$lista.find('.c2f-item').each(function () {
				var nome = ($(this).attr('data-nome') || '').toLowerCase();
				$(this).toggleClass('c2f-hidden-search', q !== '' && nome.indexOf(q) === -1);
			});
		}

		$busca.on('input', aplicarBusca);
		$caixaBusca.on('click', '.c2f-search-clear', function () { $busca.val(''); aplicarBusca(); $busca.trigger('focus'); });

		function coletarFiltros() {
			var filtros = {};
			var dataDe = $('#rangestart').val();
			var dataAte = $('#rangeend').val();
			var categorias = $('#categories').val();
			if (dataDe) filtros.dataDe = dataDe;
			if (dataAte) filtros.dataAte = dataAte;
			if (categorias && categorias.length > 0) filtros.categorias = categorias;
			if ($('#order').length) filtros.order = $('#order').val();
			return filtros;
		}

		// ===== Modo de visualização

		function aplicarView() {
			$app.removeClass('view-large view-list view-small view-medium').addClass('view-' + estado.view);
			$('.c2f-view-btn').removeClass('active').attr('aria-pressed', 'false');
			$('.c2f-view-btn[data-view="' + estado.view + '"]').addClass('active').attr('aria-pressed', 'true');
		}

		$('.c2f-view-btn').on('click', function () {
			estado.view = $(this).attr('data-view');
			localStorage.setItem('adminArquivosView', estado.view);
			aplicarView();
			if (estado.dados) renderLista(estado.dados, false);
		});

		// ===== Breadcrumb

		function renderBreadcrumb(itens) {
			var html = '';
			for (var i = 0; i < itens.length; i++) {
				var it = itens[i];
				var nome = it.raiz ? t('breadcrumb-root') : it.nome;
				if (i > 0) html += '<span aria-hidden="true">/</span>';
				if (i === itens.length - 1) {
					html += '<div class="active section">' + adminArquivosEsc(nome) + '</div>';
				} else {
					html += '<a class="section c2f-crumb" data-dir="' + adminArquivosEsc(it.caminho) + '">' + adminArquivosEsc(nome) + '</a>';
				}
			}
			$breadcrumb.html(html);
		}

		$breadcrumb.on('click', '.c2f-crumb', function () {
			navegar($(this).attr('data-dir'));
		});

		// ===== Templates de item por modo de visualização

		function templatePasta(p) {
			var cam = adminArquivosEsc(p.caminho);
			return '' +
				'<div class="c2f-item c2f-folder" data-tipo="pasta" data-caminho="' + cam + '" data-nome="' + adminArquivosEsc(p.nome) + '">' +
				'  <div class="c2f-check"><input type="checkbox" class="c2f-sel" aria-label="' + adminArquivosEsc(p.nome) + '"></div>' +
				'  <div class="c2f-thumb c2f-folder-open"><i data-lucide="folder" class="size-16 text-amber-500" aria-hidden="true"></i></div>' +
				'  <div class="c2f-meta">' +
				'    <div class="c2f-name" title="' + adminArquivosEsc(p.nome) + '">' + adminArquivosEsc(p.nome) + '</div>' +
				'    <div class="c2f-sub c2f-col-date">' + adminArquivosEsc(p.data) + '</div>' +
				'    <div class="c2f-sub c2f-col-type">' + t('col-type') + ': —</div>' +
				'    <div class="c2f-sub c2f-col-size">—</div>' +
				'  </div>' +
				'  <div class="c2f-actions">' +
				'    <button class="c2fc-botao c2fc-botao-icone c2f-rename" aria-label="' + adminArquivosEsc(t('folder-rename')) + '" data-c2f-dica="' + adminArquivosEsc(t('folder-rename')) + '"><i data-lucide="pencil" class="size-4" aria-hidden="true"></i></button>' +
				'    <button class="c2fc-botao c2fc-botao-icone c2f-del" aria-label="' + adminArquivosEsc(t('list-button-del')) + '" data-c2f-dica="' + adminArquivosEsc(t('list-button-del')) + '"><i data-lucide="trash-2" class="size-4" aria-hidden="true"></i></button>' +
				'  </div>' +
				'</div>';
		}

		function templateArquivo(a) {
			var cam = adminArquivosEsc(a.caminho);
			var img = a.imgSrc || iconePadrao[a.tipo] || iconePadrao.file;
			var acaoSelecionar = cfg.paginaIframe
				? '<button class="c2fc-botao c2fc-botao-icone c2fc-botao-primario c2f-select" aria-label="' + adminArquivosEsc(t('list-button-select')) + '" data-c2f-dica="' + adminArquivosEsc(t('list-button-select')) + '"><i data-lucide="check" class="size-4" aria-hidden="true"></i></button>'
				: '<button class="c2fc-botao c2fc-botao-icone c2f-copy" aria-label="' + adminArquivosEsc(t('list-button-copy')) + '" data-c2f-dica="' + adminArquivosEsc(t('list-button-copy')) + '"><i data-lucide="link" class="size-4" aria-hidden="true"></i></button>';
			return '' +
				'<div class="c2f-item c2f-file" data-tipo="arquivo" data-caminho="' + cam + '" data-nome="' + adminArquivosEsc(a.nome) + '"' +
				'     data-url="' + adminArquivosEsc(a.url) + '" data-mime="' + adminArquivosEsc(a.mime) + '" data-tipoarq="' + adminArquivosEsc(a.tipo) + '"' +
				(a.deletable ? ' data-deletable="true"' : '') + '>' +
				'  <div class="c2f-check"><input type="checkbox" class="c2f-sel" aria-label="' + adminArquivosEsc(a.nome) + '"></div>' +
				'  <div class="c2f-thumb"><img class="c2f-img"' + (cfg.provider ? ' loading="lazy"' : '') + ' data-caminho="' + cam + '" src="' + adminArquivosEsc(img) + '" alt="' + adminArquivosEsc(a.nome) + '"></div>' +
				'  <div class="c2f-meta">' +
				'    <div class="c2f-name" title="' + adminArquivosEsc(a.nome) + '">' + adminArquivosEsc(a.nome) + '</div>' +
				'    <div class="c2f-sub c2f-col-date">' + adminArquivosEsc(a.data) + '</div>' +
				'    <div class="c2f-sub c2f-col-type">' + adminArquivosEsc(a.tipo) + '</div>' +
				'    <div class="c2f-sub c2f-col-size">' + adminArquivosEsc(a.sizeFmt) + '</div>' +
				'  </div>' +
				'  <div class="c2f-actions">' +
				acaoSelecionar +
				'    <button class="c2fc-botao c2fc-botao-icone c2f-rename" aria-label="' + adminArquivosEsc(t('folder-rename')) + '" data-c2f-dica="' + adminArquivosEsc(t('folder-rename')) + '"><i data-lucide="pencil" class="size-4" aria-hidden="true"></i></button>' +
				'    <button class="c2fc-botao c2fc-botao-icone c2f-del" aria-label="' + adminArquivosEsc(t('list-button-del')) + '" data-c2f-dica="' + adminArquivosEsc(t('list-button-del')) + '"><i data-lucide="trash-2" class="size-4" aria-hidden="true"></i></button>' +
				'  </div>' +
				'</div>';
		}

		// ===== Render principal

		function renderLista(dados, append) {
			estado.dados = dados;
			renderBreadcrumb(dados.breadcrumb || []);

			var html = '';
			var pastas = dados.pastas || [];
			var arquivos = dados.arquivos || [];

			for (var i = 0; i < pastas.length; i++) html += templatePasta(pastas[i]);
			for (var j = 0; j < arquivos.length; j++) html += templateArquivo(arquivos[j]);

			if (append) {
				$lista.append(html);
			} else {
				$lista.html(html);
			}
			if (cfg.provider) {
				$lista.find('.c2f-rename, .c2f-file:not([data-deletable]) .c2f-del').hide();
			}

			// BATCH-140: todo re-render (trocar de modo, filtrar, paginar) reconstrói o HTML e os
			// checkboxes nascem desmarcados — enquanto `estado.selecionados` continua cheio. A barra
			// dizia "2 selecionados" sobre duas caixas visualmente vazias, e o despacho em lote
			// mandaria itens que o usuário já não via marcados. Reflete o estado de volta no DOM.
			$lista.find('.c2f-item').each(function () {
				var $item = $(this);
				// `hasOwnProperty` e não truthiness: nome de arquivo é livre, e um item chamado
				// `constructor` ou `toString` acharia a propriedade herdada de Object.prototype e
				// nasceria marcado sem nunca ter sido selecionado.
				var cam = $item.attr('data-caminho');
				if (!Object.prototype.hasOwnProperty.call(estado.selecionados, cam)) return;
				$item.find('.c2f-sel').prop('checked', true);
				$item.addClass('c2f-selecionado');
			});

			// Estado vazio
			var vazio = pastas.length === 0 && arquivos.length === 0 && estado.pagina === 0;
			$('#c2f-empty').toggleClass('hidden', !vazio);

			// Paginação
			estado.totalPaginas = parseInt(dados.totalPaginas, 10) || 0;
			if (estado.pagina < estado.totalPaginas - 1) $more.removeClass('hidden');
			else $more.addClass('hidden');

			// Miniaturas faltantes
			if (dados.thumbsMissing && dados.thumbsMissing.length > 0) {
				processarMiniaturas(dados.thumbsMissing.slice());
			}

			atualizarBarraSelecao();

			// Reaplica a busca instantânea aos itens recém-renderizados.
			aplicarBusca();
		}

		// ===== Miniaturas lazy em lote

		function processarMiniaturas(fila) {
			var lote = cfg.loteMiniaturas || 5;
			$barra.removeClass('hidden');

			function proximo() {
				if (fila.length === 0) {
					$barra.addClass('hidden');
					return;
				}
				var atual = fila.splice(0, lote);
				$.ajax({
					type: 'POST',
					url: gestor.raiz + gestor.moduloId + '/',
					data: { opcao: 'listar-arquivos', ajax: 'sim', ajaxOpcao: 'miniaturas', arquivos: JSON.stringify(atual) },
					dataType: 'json',
					success: function (resp) {
						if (resp && resp.resultados) {
							for (var k = 0; k < resp.resultados.length; k++) {
								var r = resp.resultados[k];
								if (r.ok && r.miniUrl) {
									$lista.find('.c2f-img[data-caminho="' + r.caminho.replace(/"/g, '\\"') + '"]').attr('src', r.miniUrl);
								}
							}
						}
						proximo();
					},
					error: function () { proximo(); }
				});
			}
			proximo();
		}

		// ===== Carregamento / navegação

		function carregar(append) {
			if (!append) estado.pagina = 0; // reload do zero sempre parte da página 0
			var filtros = coletarFiltros();
			$('#gestor-listener').trigger('carregar_abrir');
			$.ajax({
				type: 'POST',
				url: listUrl,
				data: {
					opcao: 'listar-arquivos', ajax: 'sim', ajaxOpcao: 'navegar',
					dir: estado.dir, pagina: estado.pagina, filtros: JSON.stringify(filtros)
				},
				dataType: 'json',
				success: function (dados) {
					if (dados.status === 'Ok') {
						estado.dir = dados.dir;
						// BATCH-102: grava também no picker — a pasta corrente é a mesma árvore e o
						// usuário espera voltar onde parou na próxima seleção de arquivo.
						if (!cfg.provider) localStorage.setItem(LS_DIR, estado.dir);
						atualizarAddHref();
						renderLista(dados, append);
						renderUso(dados.uso);
					} else if (cfg.provider) {
						alertaSimples(dados.message || t('empty-folder'));
					} else {
						console.log('ERROR - listar - ' + dados.status);
					}
					$('#gestor-listener').trigger('carregar_fechar');
				},
				error: function (txt) {
					if (txt.status === 401) { window.open(gestor.raiz + ((txt.responseJSON && txt.responseJSON.redirect) ? txt.responseJSON.redirect : 'signin/'), '_self'); return; }
					console.log('ERROR AJAX - listar'); console.log(txt);
					$('#gestor-listener').trigger('carregar_fechar');
				}
			});
		}

		function navegar(dir) {
			estado.dir = dir || '';
			estado.pagina = 0;
			// BATCH-140: trocar de pasta zera a seleção também no DOM — antes o "selecionar todos" ficava
			// marcado sobre uma lista vazia de selecionados, o que ficou visível com o botão de despacho.
			limparSelecao();
			if ($busca && $busca.length) $busca.val(''); // busca é por pasta
			carregar(false);
		}

		$more.on('click', function () {
			estado.pagina++;
			carregar(true);
		});

		$('#c2f-filter').on('click', function () { estado.pagina = 0; carregar(false); });
		$('#c2f-clear').on('click', function () {
			$('#rangestart, #rangeend').val('');
			if ($('#categories').length) $('#categories').val([]).trigger('change');
			if ($('#order').length) $('#order').val('alphabetical-asc').trigger('change');
			estado.pagina = 0; carregar(false);
		});

		// ===== Cliques nos itens

		$lista.on('click', '.c2f-folder .c2f-thumb, .c2f-folder .c2f-name', function () {
			navegar($(this).closest('.c2f-item').attr('data-caminho'));
		});

		// ===== Clique em arquivo: imagem abre a galeria; demais abrem em nova aba
		$lista.on('click', '.c2f-file .c2f-thumb, .c2f-file .c2f-name', function () {
			var $item = $(this).closest('.c2f-item');
			if ($item.attr('data-tipoarq') === 'image') abrirGaleria($item);
			else window.open($item.attr('data-url'), '_blank');
		});

		// ===== Galeria de imagens (modal) — coleta as imagens da pasta atual carregadas
		var galeria = { itens: [], idx: 0 };

		function coletarImagens() {
			var arr = [];
			$lista.find('.c2f-file[data-tipoarq="image"]').each(function () {
				var $i = $(this);
				arr.push({
					caminho: $i.attr('data-caminho'),
					url: $i.attr('data-url'),
					nome: $i.attr('data-nome'),
					mime: $i.attr('data-mime'),
					data: $i.find('.c2f-col-date').first().text(),
					thumb: $i.find('.c2f-img').attr('src'),
					deletable: $i.attr('data-deletable') === 'true'
				});
			});
			return arr;
		}

		function galeriaItemAtual() { return galeria.itens[galeria.idx]; }

		function garantirModalGaleria() {
			if ($('#c2f-gallery-modal').length) return;

			// Ações do item exibido (mesma lógica da listagem): selecionar (picker) OU
			// copiar URL, além de renomear e excluir.
			var acoes = '';
			if (cfg.paginaIframe) {
				acoes += '<button class="c2fc-botao c2fc-botao-primario c2f-gal-select"><i data-lucide="check" class="size-4" aria-hidden="true"></i> ' + adminArquivosEsc(t('list-button-select')) + '</button>';
			} else {
				acoes += '<button class="c2fc-botao c2f-gal-copy"><i data-lucide="link" class="size-4" aria-hidden="true"></i> ' + adminArquivosEsc(t('list-button-copy')) + '</button>';
			}
			acoes += '<a class="c2fc-botao c2f-gal-open" target="_blank" rel="noopener"><i data-lucide="external-link" class="size-4" aria-hidden="true"></i> ' + adminArquivosEsc(t('open-new-tab')) + '</a>';
			acoes += '<button class="c2fc-botao c2f-gal-rename"><i data-lucide="pencil" class="size-4" aria-hidden="true"></i> ' + adminArquivosEsc(t('folder-rename')) + '</button>';
			acoes += '<button class="c2fc-botao c2fc-botao-perigo c2f-gal-del"><i data-lucide="trash-2" class="size-4" aria-hidden="true"></i> ' + adminArquivosEsc(t('list-button-del')) + '</button>';

			var html =
				'<dialog class="c2f-gallery-modal" id="c2f-gallery-modal">' +
				'  <button type="button" class="c2f-gallery-close" aria-label="' + adminArquivosEsc(window.c2fControles.texto('fechar')) + '">×</button>' +
				'  <div class="c2f-gallery-header"><span class="c2f-gallery-name"></span> <span class="c2f-gallery-counter"></span></div>' +
				'  <div class="content c2f-gallery-content">' +
				'    <button class="c2fc-botao c2fc-botao-icone c2f-gallery-prev" aria-label="Previous"><i data-lucide="chevron-left" class="size-5" aria-hidden="true"></i></button>' +
				'    <div class="c2f-gallery-stage"><img class="c2f-gallery-img" src=""></div>' +
				'    <button class="c2fc-botao c2fc-botao-icone c2f-gallery-next" aria-label="Next"><i data-lucide="chevron-right" class="size-5" aria-hidden="true"></i></button>' +
				'  </div>' +
				'  <div class="c2f-gallery-strip"></div>' +
				'  <div class="c2f-gallery-actions">' + acoes + '</div>' +
				'</dialog>';
			$(html).appendTo('body');
			// REQ-243: a caixa nasce depois da carga da página; os ícones dela são desenhados aqui.
			if (window.lucide && window.lucide.createIcons) window.lucide.createIcons();

			var $m = $('#c2f-gallery-modal');
			$m.on('click', '.c2f-gallery-prev', function (e) { e.stopPropagation(); passoGaleria(-1); });
			$m.on('click', '.c2f-gallery-next', function (e) { e.stopPropagation(); passoGaleria(1); });
			$m.on('click', '.c2f-gallery-strip img', function () {
				galeria.idx = parseInt($(this).attr('data-idx'), 10) || 0;
				mostrarGaleria();
			});
			$m.on('click', '.c2f-gallery-close', function () { $m[0].close(); });
			$m.on('click', function (e) { if (e.target === $m[0]) $m[0].close(); });

			// ===== Ações do item exibido

			$m.on('click', '.c2f-gal-select', function () {
				var it = galeriaItemAtual(); if (!it) return;
				// REQ-243: no seletor de várias imagens a visualização ampliada também só marca o arquivo.
				if (cfg.paginaIframe && cfg.selecaoMultipla && marcarPeloCaminho(it.caminho)) { $m[0].close(); return; }
				var dados = { id: it.caminho, caminho: it.caminho, imgSrc: it.thumb, nome: it.nome, data: it.data, tipo: it.mime };
				window.parent.postMessage(JSON.stringify({ moduloId: gestor.moduloId, moduloOpcao: gestor.moduloOpcao, data: JSON.stringify(dados) }), pickerOrigin);
				$m[0].close();
			});

			$m.on('click', '.c2f-gal-copy', function () {
				var it = galeriaItemAtual(); if (!it) return;
				navigator.clipboard.writeText(it.url).then(function () {
					if (window.c2fControles) window.c2fControles.aviso(t('copied'), 'info');
				}).catch(function (err) { console.error(err); });
			});

			$m.on('click', '.c2f-gal-rename', function () {
				var it = galeriaItemAtual(); if (!it) return;
				window.c2fControles.dialogo.perguntar(t('folder-rename'), it.nome).then(function (novo) {
					if (novo === null) return;
					novo = novo.trim();
					if (!novo || novo === it.nome) return;
					$.ajax({
						type: 'POST', url: gestor.raiz + gestor.moduloId + '/', dataType: 'json',
						data: { opcao: 'listar-arquivos', ajax: 'sim', ajaxOpcao: 'renomear', caminho: it.caminho, nome: novo },
						success: function (resp) {
							if (resp.status === 'Ok' && resp.item) {
								it.caminho = resp.item.caminho;
								it.url = resp.item.url;
								it.nome = resp.item.nome;
								if (resp.item.imgSrc) it.thumb = resp.item.imgSrc;
								galeria.dirty = true;
								mostrarGaleria();
							} else {
								alertaSimples(resp.status);
							}
						}
					});
				});
			});

			$m.on('click', '.c2f-gal-del', function () {
				var it = galeriaItemAtual(); if (!it) return;
				if (cfg.provider) {
					$m[0].close();
					excluirItens([{ caminho: it.caminho, tipo: 'arquivo' }]);
					return;
				}
				window.c2fControles.dialogo.confirmar(t('delete-confirm'), { perigo: true }).then(function (confirmado) {
					if (!confirmado) return;
					$.ajax({
						type: 'POST', url: gestor.raiz + gestor.moduloId + '/', dataType: 'json',
						data: { opcao: 'listar-arquivos', ajax: 'sim', ajaxOpcao: 'excluir', itens: JSON.stringify([{ caminho: it.caminho, tipo: 'arquivo' }]), recursivo: 'false' },
						success: function () {
							galeria.dirty = true;
							galeria.itens.splice(galeria.idx, 1);
							if (galeria.itens.length === 0) { $m[0].close(); return; }
							if (galeria.idx >= galeria.itens.length) galeria.idx = galeria.itens.length - 1;
							mostrarGaleria();
						}
					});
				});
			});
		}

		function passoGaleria(delta) {
			if (galeria.itens.length === 0) return;
			galeria.idx = (galeria.idx + delta + galeria.itens.length) % galeria.itens.length;
			mostrarGaleria();
		}

		function mostrarGaleria() {
			var it = galeria.itens[galeria.idx];
			if (!it) return;
			var $m = $('#c2f-gallery-modal');
			$m.find('.c2f-gallery-img').attr('src', it.url).attr('alt', it.nome);
			$m.find('.c2f-gal-open').attr('href', it.url);
			if (cfg.provider) {
				$m.find('.c2f-gal-rename').hide();
				$m.find('.c2f-gal-del').toggle(it.deletable);
			}
			$m.find('.c2f-gallery-name').text(it.nome);
			$m.find('.c2f-gallery-counter').text('(' + (galeria.idx + 1) + ' / ' + galeria.itens.length + ')');
			var strip = '';
			for (var i = 0; i < galeria.itens.length; i++) {
				strip += '<img data-idx="' + i + '" src="' + adminArquivosEsc(galeria.itens[i].thumb) + '"' + (i === galeria.idx ? ' class="active"' : '') + '>';
			}
			$m.find('.c2f-gallery-strip').html(strip);
			var ativo = $m.find('.c2f-gallery-strip img.active').get(0);
			if (ativo && ativo.scrollIntoView) ativo.scrollIntoView({ inline: 'center', block: 'nearest' });
		}

		function abrirGaleria($item) {
			garantirModalGaleria();
			galeria.itens = coletarImagens();
			var alvo = $item.attr('data-caminho');
			galeria.idx = 0;
			for (var i = 0; i < galeria.itens.length; i++) {
				if (galeria.itens[i].caminho === alvo) { galeria.idx = i; break; }
			}
			if (galeria.itens.length === 0) return;
			mostrarGaleria();
			var modal = $('#c2f-gallery-modal')[0];
			modal.addEventListener('close', function () {
				$(document).off('keydown.c2fgal');
				if (galeria.dirty) { galeria.dirty = false; carregar(false); }
			}, { once: true });
			modal.showModal();
			$(document).off('keydown.c2fgal').on('keydown.c2fgal', function (e) {
				if (e.key === 'ArrowLeft') passoGaleria(-1);
				else if (e.key === 'ArrowRight') passoGaleria(1);
				else if (e.key === 'Escape') { e.preventDefault(); modal.close(); }
			});
		}

		$lista.on('click', '.c2f-copy', function (e) {
			e.stopPropagation();
			var url = $(this).closest('.c2f-item').attr('data-url');
			navigator.clipboard.writeText(url).then(function () {
				if (window.c2fControles) window.c2fControles.aviso(t('copied'), 'info');
			}).catch(function (err) { console.error(err); });
		});

		// REQ-243: no seletor de várias imagens, o botão Selecionar de cada arquivo marca (ou desmarca) o
		// arquivo, que aparece na bandeja ao lado de Cancelar; a escolha só vai para a galeria em "Concluir
		// seleção". Fora desse modo o botão continua enviando o arquivo na hora.
		function marcarPeloCaminho(caminho) {
			var $caixa = $lista.find('.c2f-item').filter(function () { return this.getAttribute('data-caminho') === caminho; }).find('.c2f-sel');
			if (!$caixa.length) return false;
			$caixa.prop('checked', !$caixa.prop('checked')).trigger('change');
			return true;
		}

		$lista.on('click', '.c2f-select', function (e) {
			e.stopPropagation();
			var $item = $(this).closest('.c2f-item');
			if (cfg.paginaIframe && cfg.selecaoMultipla && marcarPeloCaminho($item.attr('data-caminho'))) return;
			var dados = {
				id: $item.attr('data-caminho'),
				caminho: $item.attr('data-caminho'),
				imgSrc: $item.find('.c2f-img').attr('src'),
				nome: $item.attr('data-nome'),
				data: $item.find('.c2f-col-date').text(),
				tipo: $item.attr('data-mime')
			};
			var messageParent = { moduloId: gestor.moduloId, moduloOpcao: gestor.moduloOpcao, data: JSON.stringify(dados) };
			window.parent.postMessage(JSON.stringify(messageParent), pickerOrigin);
		});

		$lista.on('click', '.c2f-del', function (e) {
			e.stopPropagation();
			var $item = $(this).closest('.c2f-item');
			excluirItens([{ caminho: $item.attr('data-caminho'), tipo: $item.attr('data-tipo') }]);
		});

		$lista.on('click', '.c2f-rename', function (e) {
			e.stopPropagation();
			var $item = $(this).closest('.c2f-item');
			var atual = $item.attr('data-nome');
			window.c2fControles.dialogo.perguntar(t('folder-rename'), atual).then(function (novo) {
				if (novo === null) return;
				novo = novo.trim();
				if (!novo || novo === atual) return;
				$.ajax({
					type: 'POST', url: gestor.raiz + gestor.moduloId + '/', dataType: 'json',
					data: { opcao: 'listar-arquivos', ajax: 'sim', ajaxOpcao: 'renomear', caminho: $item.attr('data-caminho'), nome: novo },
					success: function (resp) {
						if (resp.status === 'Ok') carregar(false);
						else alertaSimples(resp.status);
					}
				});
			});
		});

		// ===== Seleção em lote

		// BATCH-140: o registro guarda o payload COMPLETO do item, e não apenas caminho/tipo. O despacho
		// em lote precisa dos mesmos campos do envio individual (`.c2f-select`) e o item pode já não estar
		// no DOM quando o clique acontece — a busca instantânea, um novo filtro ou uma nova página
		// re-renderizam a lista sem limpar `estado.selecionados`. Campos extras não afetam a exclusão:
		// `admin_arquivos_ajax_excluir()` lê somente `caminho` e `tipo`.
		function registroSelecionado($item) {
			return {
				caminho: $item.attr('data-caminho'),
				tipo: $item.attr('data-tipo'),
				nome: $item.attr('data-nome'),
				mime: $item.attr('data-mime') || '',
				imgSrc: $item.find('.c2f-img').attr('src') || '',
				data: $item.find('.c2f-col-date').text()
			};
		}

		$lista.on('change', '.c2f-sel', function () {
			var $item = $(this).closest('.c2f-item');
			var cam = $item.attr('data-caminho');
			if (this.checked) estado.selecionados[cam] = registroSelecionado($item);
			else delete estado.selecionados[cam];
			// req-240: o cartão mostra que está selecionado, não só a caixinha.
			$item.toggleClass('c2f-selecionado', this.checked);
			atualizarBarraSelecao();
		});

		$('#c2f-select-all').on('change', function () {
			var marcar = this.checked;
			$lista.find('.c2f-sel').each(function () {
				$(this).prop('checked', marcar).trigger('change');
			});
		});

		function arquivosSelecionados() {
			return adminArquivosArquivosSelecionados(estado.selecionados);
		}

		function atualizarBarraSelecao() {
			var n = Object.keys(estado.selecionados).length;
			$('#c2f-selection-count').text(n);
			$('#c2f-selection-bar').toggleClass('hidden', n === 0);
			$('#c2f-pick-selected').toggleClass('hidden', !adminArquivosPickVisivel(cfg.paginaIframe, arquivosSelecionados()));
			atualizarBandeja();
		}

		// req-242: bandeja do seletor com as miniaturas do que está marcado.
		function atualizarBandeja() {
			var bandeja = document.getElementById('c2f-pick-tray');
			if (!bandeja) return;
			var arquivos = arquivosSelecionados();
			var visivel = adminArquivosBandejaVisivel(cfg.paginaIframe, cfg.selecaoMultipla, arquivos);
			bandeja.classList.toggle('hidden', !visivel);
			document.getElementById('c2f-pick-tray-count').textContent = arquivos.length;
			document.getElementById('c2f-pick-tray-thumbs').innerHTML = visivel ? adminArquivosBandejaHtml(arquivos, bandeja.getAttribute('data-remove-label') || t('picker-tray-remove')) : '';
			// REQ-243: sem nada marcado a bandeja mostra a orientação e o botão de concluir fica desligado.
			var vazio = document.getElementById('c2f-pick-tray-empty');
			if (vazio) vazio.classList.toggle('hidden', arquivos.length > 0);
			document.getElementById('c2f-pick-tray-thumbs').classList.toggle('hidden', arquivos.length === 0);
			var confirmar = document.getElementById('c2f-pick-tray-confirm');
			if (confirmar) confirmar.disabled = arquivos.length === 0;
		}

		atualizarBandeja();

		$('#c2f-pick-tray').on('click', '.c2f-pick-thumb-remove', function () {
			var cam = this.getAttribute('data-caminho');
			var $caixa = $lista.find('.c2f-item').filter(function () { return this.getAttribute('data-caminho') === cam; }).find('.c2f-sel');
			if ($caixa.length) { $caixa.prop('checked', false).trigger('change'); return; }
			// item fora da lista atual (busca ou filtro mudou): sai só do estado
			delete estado.selecionados[cam];
			atualizarBarraSelecao();
		});
		// REQ-243: concluir aplica o que está marcado e pede ao documento de fora que feche o modal; cancelar
		// fecha sem aplicar.
		$('#c2f-pick-tray-confirm').on('click', function () {
			if (arquivosSelecionados().length === 0) return;
			$('#c2f-pick-selected').trigger('click');
			window.parent.postMessage(adminArquivosMensagemSeletor('concluir'), pickerOrigin);
		});
		$('#c2f-pick-tray-cancel').on('click', function () {
			limparSelecao();
			window.parent.postMessage(adminArquivosMensagemSeletor('cancelar'), pickerOrigin);
		});

		// Zera a seleção no estado E no DOM (itens e "selecionar todos"), para que o próximo lote comece limpo.
		function limparSelecao() {
			estado.selecionados = {};
			$lista.find('.c2f-sel').prop('checked', false);
			$lista.find('.c2f-item').removeClass('c2f-selecionado');
			$('#c2f-select-all').prop('checked', false);
			atualizarBarraSelecao();
		}

		$('#c2f-pick-selected').on('click', function () {
			var arquivos = arquivosSelecionados();
			if (arquivos.length === 0) return;

			// Uma mensagem POR arquivo, e não um array numa mensagem só: os seis consumidores do canal
			// (galleries, html-editor, html-editor-interface, interface-v2 e dashboard.toolbar) leem um
			// objeto único por evento. Enviar array quebraria todos eles de uma vez.
			for (var i = 0; i < arquivos.length; i++) {
				var dados = adminArquivosPayloadPicker(arquivos[i]);
				window.parent.postMessage(JSON.stringify({ moduloId: gestor.moduloId, moduloOpcao: gestor.moduloOpcao, data: JSON.stringify(dados) }), pickerOrigin);
			}

			limparSelecao();
		});

		$('#c2f-delete-selected').on('click', function () {
			var itens = [];
			for (var k in estado.selecionados) if (estado.selecionados.hasOwnProperty(k)) itens.push(estado.selecionados[k]);
			if (itens.length === 0) return;
			excluirItens(itens);
		});

		// ===== req-240: espaço usado e cota (só aparece quando o servidor informa)

		function renderUso(uso) {
			var caixa = document.getElementById('c2f-usage');
			if (!caixa) return;
			if (!uso) { caixa.classList.add('hidden'); return; }
			var temCota = uso.cota >= 0;
			var cheio = temCota && uso.percentual >= 90;
			document.getElementById('c2f-usage-text').textContent = temCota ? uso.fmt + ' ' + t('usage-of') + ' ' + uso.cotaFmt : uso.fmt;
			var trilho = document.getElementById('c2f-usage-track');
			var barra = document.getElementById('c2f-usage-fill');
			trilho.classList.toggle('hidden', !temCota);
			trilho.setAttribute('aria-valuenow', String(uso.percentual));
			barra.style.width = uso.percentual + '%';
			barra.classList.toggle('bg-sky-600', !cheio);
			barra.classList.toggle('bg-rose-600', cheio);
			caixa.classList.remove('hidden');
		}

		// ===== req-240: mover por recortar e colar (a lista recortada sobrevive à troca de pasta)

		var recortados = [];

		function atualizarBarraMover() {
			$('#c2f-move-count').text(recortados.length);
			$('#c2f-move-bar').toggleClass('hidden', recortados.length === 0).toggleClass('flex', recortados.length > 0);
		}

		$('#c2f-cut-selected').on('click', function () {
			var itens = [];
			for (var k in estado.selecionados) {
				if (estado.selecionados.hasOwnProperty(k)) itens.push({ caminho: estado.selecionados[k].caminho, tipo: estado.selecionados[k].tipo });
			}
			if (itens.length === 0) return;
			recortados = itens;
			limparSelecao();
			atualizarBarraMover();
		});

		$('#c2f-move-cancel').on('click', function () {
			recortados = [];
			atualizarBarraMover();
		});

		$('#c2f-move-paste').on('click', function () {
			if (recortados.length === 0) return;
			var botao = this;
			botao.disabled = true;
			$.ajax({
				type: 'POST', url: gestor.raiz + gestor.moduloId + '/', dataType: 'json',
				data: { opcao: 'listar-arquivos', ajax: 'sim', ajaxOpcao: 'mover', destino: estado.dir, itens: JSON.stringify(recortados) },
				success: function (resp) {
					botao.disabled = false;
					var ok = 0, existem = 0, falhas = 0;
					var resultados = (resp && resp.resultados) || [];
					for (var i = 0; i < resultados.length; i++) {
						if (resultados[i].status === 'Ok') ok++;
						else if (resultados[i].status === 'Exists') existem++;
						else if (resultados[i].status !== 'Same') falhas++;
					}
					if (!resp || resp.status !== 'Ok') falhas = recortados.length;
					recortados = [];
					atualizarBarraMover();
					if (window.c2fControles) {
						if (ok > 0) window.c2fControles.aviso(ok + ' ' + t('move-done'), 'sucesso');
						if (existem > 0) window.c2fControles.aviso(existem + ' ' + t('move-exists'), 'alerta');
						if (falhas > 0) window.c2fControles.aviso(falhas + ' ' + t('move-error'), 'erro');
					}
					carregar(false);
				},
				error: function (txt) {
					botao.disabled = false;
					if (txt.status === 401) { window.open(gestor.raiz + ((txt.responseJSON && txt.responseJSON.redirect) ? txt.responseJSON.redirect : 'signin/'), '_self'); return; }
					alertaSimples(t('move-error'));
				}
			});
		});

		// ===== Exclusão (individual/lote), com tratamento de pasta não-vazia

		function excluirItens(itens, recursivo) {
			window.c2fControles.dialogo.confirmar(t('delete-confirm'), { perigo: true }).then(function (confirmado) {
				if (!confirmado) return;
				$.ajax({
					type: 'POST', url: listUrl, dataType: 'json',
					data: { opcao: 'listar-arquivos', ajax: 'sim', ajaxOpcao: 'excluir', itens: JSON.stringify(itens), recursivo: recursivo ? 'true' : 'false' },
					success: function (resp) {
						if (cfg.provider) {
							if (resp.status !== 'Ok') { alertaSimples(resp.message || t('empty-folder')); return; }
							window.parent.postMessage({ moduloId: gestor.moduloId, action: 'provider-files-changed' }, window.location.origin);
						}
						var naoVazias = [];
						if (resp && resp.resultados) {
							for (var k = 0; k < resp.resultados.length; k++) {
								if (resp.resultados[k].status === 'NotEmpty') naoVazias.push(resp.resultados[k].caminho);
							}
						}
						estado.selecionados = {};
						if (naoVazias.length > 0 && !recursivo) {
							window.c2fControles.dialogo.confirmar(t('folder-not-empty-confirm'), { perigo: true }).then(function (excluirConteudo) {
								if (excluirConteudo) {
									var reenviar = [];
									for (var j = 0; j < naoVazias.length; j++) reenviar.push({ caminho: naoVazias[j], tipo: 'pasta' });
									excluirItens(reenviar, true);
								} else carregar(false);
							});
							return;
						}
						carregar(false);
					}
				});
			});
		}

		// ===== Nova pasta

		$('#c2f-new-folder').on('click', function () {
			window.c2fControles.dialogo.perguntar(t('folder-name-placeholder'), '').then(function (nome) {
				if (nome === null) return;
				nome = nome.trim();
				if (!nome) return;
				$.ajax({
					type: 'POST', url: gestor.raiz + gestor.moduloId + '/', dataType: 'json',
					data: { opcao: 'listar-arquivos', ajax: 'sim', ajaxOpcao: 'pasta-criar', dir: estado.dir, nome: nome },
					success: function (resp) {
						if (resp.status === 'Ok') carregar(false);
						else alertaSimples(resp.status);
					}
				});
			});
		});

		function alertaSimples(msg) {
			if (window.c2fControles) window.c2fControles.aviso(msg, 'erro');
			else console.error('admin-arquivos: ' + msg);
		}

		// ===== Boot da listagem
		aplicarView();
		carregar(false);
	}

	// =====================================================================
	// TELA DE UPLOAD (drag & drop, tamanho de preview, pasta de destino)
	// =====================================================================

	var fileUploadSelector = '#fileupload';
	if ($(fileUploadSelector).length > 0) {

		// Pasta de destino: vem da URL (botão "Adicionar" da listagem) ou, na sua
		// ausência, da última pasta acessada em cache (localStorage).
		var upDir = cfg.dirExplicito ? (cfg.dirInicial || '') : (localStorage.getItem('adminArquivosDir') || '');
		var upState = { dir: upDir, total: 0, subTotal: 0, files: [] };

		// REQ-184 (site): estado da barra — `ativo` (listras animadas), `concluido` (verde) ou `erro` (vermelho).
		function atualizarProgresso($container, percentual, rotulo, estado) {
			var $progresso = $container.find('.c2f-progress').first();
			if (!$progresso.length) return;
			percentual = Math.max(0, Math.min(100, percentual));
			$progresso.attr({ role: 'progressbar', 'aria-valuemin': 0, 'aria-valuemax': 100, 'aria-valuenow': percentual });
			$progresso.toggleClass('c2f-progress-ativo', estado === 'ativo');
			$progresso.toggleClass('c2f-progress-concluido', estado === 'concluido');
			$progresso.toggleClass('c2f-progress-error', estado === 'erro');
			$progresso.find('.bar').first().css('width', percentual + '%');
			$progresso.find('.progress').first().text(rotulo || (percentual + '%'));
		}

		// REQ-184 (site): destino em trilha, como na listagem. Cada pasta acima troca o destino aqui
		// mesmo (sem recarregar, para não perder os arquivos já escolhidos) e o "Voltar" leva à
		// listagem na pasta de destino. O modo seletor (iframe) é preservado nos dois endereços.
		var $trilhaDestino = $('#c2f-dest-breadcrumb');
		function consultaSeletor() {
			return cfg.paginaIframe ? '&paginaIframe=sim' + (cfg.selecaoMultipla ? '&multiplo=sim' : '') : '';
		}
		function urlEnvio(dir) {
			return gestor.raiz + gestor.moduloId + '/adicionar/?dir=' + encodeURIComponent(dir) + consultaSeletor();
		}
		function segmentosDestino(dir) {
			var escopo = cfg.escopo || '';
			var itens = [{ nome: '', caminho: escopo, raiz: true }];
			if (dir === '' || dir === escopo) return itens;
			var resto = escopo === '' ? dir : dir.substr(escopo.length + 1);
			var acc = escopo;
			resto.split('/').forEach(function (seg) {
				if (seg === '') return;
				acc = acc === '' ? seg : acc + '/' + seg;
				itens.push({ nome: seg, caminho: acc });
			});
			return itens;
		}
		function renderDestino() {
			if (!cfg.provider) {
				$('#c2f-back-to-files').attr('href', gestor.raiz + gestor.moduloId + '/?dir=' + encodeURIComponent(upState.dir) + consultaSeletor());
			}
			if (!$trilhaDestino.length) return;
			var itens = segmentosDestino(upState.dir), html = '';
			for (var i = 0; i < itens.length; i++) {
				var nome = itens[i].raiz ? t('breadcrumb-root') : itens[i].nome;
				if (i > 0) html += '<span class="c2f-crumb-sep" aria-hidden="true">/</span>';
				if (i === itens.length - 1) {
					html += '<span aria-current="location" id="c2f-dest-path">' + adminArquivosEsc(nome) + '</span>';
				} else {
					html += '<a class="c2f-crumb" href="' + adminArquivosEsc(urlEnvio(itens[i].caminho)) + '" data-dir="' + adminArquivosEsc(itens[i].caminho) + '">' + adminArquivosEsc(nome) + '</a>';
				}
			}
			$trilhaDestino.html(html);
		}
		$trilhaDestino.on('click', '.c2f-crumb', function (e) {
			e.preventDefault();
			upState.dir = $(this).attr('data-dir') || '';
			if (window.history && history.replaceState) history.replaceState(null, '', urlEnvio(upState.dir));
			renderDestino();
		});
		renderDestino();

		// Seletor de tamanho de pré-visualização
		$('.c2f-preview-size').on('click', function () {
			var size = $(this).attr('data-size');
			$('.c2f-preview-size').removeClass('active').attr('aria-pressed', 'false');
			$(this).addClass('active').attr('aria-pressed', 'true');
			$('#files-cont').removeClass('preview-s preview-m preview-l preview-xl').addClass('preview-' + size);
		});
		$('#files-cont').addClass('preview-m');

		$(fileUploadSelector).fileupload({
			url: gestor.raiz + gestor.moduloId + '/',
			dataType: 'json',
			sequentialUploads: true,
			dropZone: $('#c2f-dropzone').length ? $('#c2f-dropzone') : $(document),
			formData: function () {
				var data = [
					{ name: 'opcao', value: 'upload' },
					{ name: 'ajax', value: 'sim' },
					{ name: 'ajaxOpcao', value: 'uploadFile' },
					{ name: 'dir', value: upState.dir }
				];
				var categorias = $('#categories').length ? $('#categories').val() : '';
				if (categorias && categorias.length > 0) data.push({ name: 'categorias', value: categorias });
				return data;
			},
			change: function () { upState.subTotal = 0; },
			drop: function () { upState.subTotal = 0; $('#c2f-dropzone').removeClass('c2f-drag'); },
			add: function (e, data) {
				var file = data.files[0];
				var originalFile = data.originalFiles[upState.subTotal];

				// Bloqueio client-side de extensões perigosas (a autoridade é o servidor).
				if (adminArquivosExtensaoPerigosa(file.name)) {
					if (window.c2fControles) window.c2fControles.aviso(t('upload-error-extension'), 'erro');
					else console.error(t('upload-error-extension'));
					upState.subTotal++;
					return;
				}

				var tipo = adminArquivosTipoPorNome(file.name);
				var imgSrc = iconePadrao[tipo] || iconePadrao.file;

				var limitText = 40, limitTextEnd = 10, textSep = '...';
				var fileName = file.name;
				if (fileName.length > limitText) fileName = fileName.substr(0, limitText - limitTextEnd) + textSep + fileName.substr(-limitTextEnd, limitTextEnd);

				var fileCel = gestor.arquivosCel;
				fileCel = fileCel.replace('#file-img-id#', 'file-' + upState.total);
				fileCel = fileCel.replace('#file-img-src#', imgSrc);
				fileCel = fileCel.replace('#file-name#', adminArquivosEsc(fileName));
				fileCel = fileCel.replace('#file-last-modified#', (new Date(file.lastModified)).toLocaleString());
				fileCel = fileCel.replace('#file-size#', adminArquivosFormatBytes(file.size));
				fileCel = fileCel.replace('#file-type#', adminArquivosEsc(file.type || tipo));

				var fileObj = $(fileCel).prependTo('#files-cont');
				// REQ-184 (site): prévia que o navegador não consegue desenhar (conteúdo que não é imagem) mostra o ícone padrão.
				fileObj.find('.c2f-upload-image').one('error', function () { this.src = iconePadrao.file; });

				fileObj.find('.fileSend').click(function () {
					fileObj.find('.fileProgress').removeClass('hidden');
					atualizarProgresso(fileObj.find('.fileProgress'), 0, '', 'ativo');
					fileObj.find('.fileWait').remove();
					$('.fileProgressAll').removeClass('hidden');
					$('.fileWaitAll').addClass('hidden');
					data.submit();
					$(this).remove();
				});

				fileObj.find('.fileCancel').click(function () {
					if (!data.done) fileObj.remove();
					data.cancelar = true;
					data.abort();
				});

				data.context = fileObj;

				$('.fileButtonsAll').removeClass('hidden');
				$('.fileWaitAll').removeClass('hidden');
				$('.filesHeader').removeClass('hidden');
				$('.fileProgressAll').addClass('hidden');

				// Pré-visualização real para imagens
				if (tipo === 'image' && originalFile) {
					originalFile.id = '#file-' + upState.total;
					var reader = new FileReader();
					reader.onload = (function (fb) { return function (ev) { $(fb.id).attr('src', ev.target.result); }; })(originalFile);
					reader.readAsDataURL(originalFile);
				}

				data.id = upState.total;
				upState.files.push({ id: '#file-' + upState.total, fileObj: fileObj, size: file.size });
				upState.total++;
				upState.subTotal++;
				progressAll(0);
			},
			fail: function (e, data) {
				var result = data.jqXHR;
				if (result && result.status === 401) { window.open(gestor.raiz + (result.redirect ? result.redirect : 'signin/'), '_self'); return; }
				console.log('ERROR - jQuery File Upload - uploadFile'); console.log(data);
			},
			progress: function (e, data) {
				var progress = parseInt((data.loaded / data.total) * 100, 10);
				if (progress >= 100) {
					atualizarProgresso(data.context.find('.fileProgress'), 100, gestor.arquivosProcessando, 'ativo');
				} else {
					atualizarProgresso(data.context.find('.fileProgress'), progress, '', 'ativo');
				}
				progressAll(data.loaded);
			},
			done: function (e, data) {
				var result = data.result;
				if (result && result.warning_msg) console.log('WARNING! uploadFile: ' + result.warning_msg);

				if (result && result.error) {
					data.context.find('.fileError').find('.fileErrorBody').html(result.error);
					data.context.find('.fileError').removeClass('hidden');
					atualizarProgresso(data.context.find('.fileProgress'), 100, gestor.arquivosErro, 'erro');
				} else {
					atualizarProgresso(data.context.find('.fileProgress'), 100, gestor.arquivosConcluido, 'concluido');
					data.context.find('.fileDone').removeClass('hidden');

					if (data.context.find('.fileDone').find('.fileCopyClipboard').length > 0) {
						var urlFile = result.url;
						data.context.find('.fileDone').find('.fileCopyClipboard').click(function () {
							navigator.clipboard.writeText(urlFile).then(function () {
								if (window.c2fControles) window.c2fControles.aviso(t('copied'), 'info');
							}).catch(function (err) { console.error(err); });
						});
					}

					if (data.context.find('.fileDone').find('.fileSelect').length > 0) {
						var payload = { id: result.caminho, caminho: result.caminho, imgSrc: result.imgSrc, nome: result.nome, data: result.data, tipo: result.mime };
						data.context.find('.fileDone').find('.fileSelect').click(function () {
							var messageParent = { moduloId: gestor.moduloId, moduloOpcao: gestor.moduloOpcao, data: JSON.stringify(payload) };
							window.parent.postMessage(JSON.stringify(messageParent), '*');
						});
					}
				}

				data.context.find('.fileCancel').remove();

				var doneAll = true, id = '#file-' + data.id;
				for (var i = 0; i < upState.files.length; i++) {
					if (id === upState.files[i].id) { upState.files[i].done = true; if (result && result.error) upState.files[i].error = true; }
					else if (!upState.files[i].done && !upState.files[i].cancelar) doneAll = false;
				}
				if (doneAll) { $('.fileButtonsAll').addClass('hidden'); $('.fileProgressAll').addClass('hidden'); }
				progressAll(data.files[0].size, true);
			}
		});

		// Realce visual do dropzone
		$(document).on('dragover', '#c2f-dropzone', function () { $(this).addClass('c2f-drag'); });
		$(document).on('dragleave drop', '#c2f-dropzone', function () { $(this).removeClass('c2f-drag'); });

		function progressAll(fileLoaded, done) {
			var total = 0, loaded = 0;
			for (var i = 0; i < upState.files.length; i++) {
				if (!upState.files[i].error && !upState.files[i].cancelar) {
					total += parseInt(upState.files[i].size, 10);
					if (upState.files[i].done) loaded += parseInt(upState.files[i].size, 10);
				}
			}
			if (!done) loaded += fileLoaded;
			var pct = total > 0 ? parseInt((loaded / total) * 100, 10) : 0;
			if (pct >= 100) pct = 100;
			atualizarProgresso($('.fileProgressAll'), pct, pct === 100 ? gestor.arquivosConcluido : '', pct === 100 ? 'concluido' : 'ativo');
		}

		$('.fileSendAll').click(function () { $('.fileSend').trigger('click'); });
		$('.fileCancelAll').click(function () {
			$('.fileCancel').trigger('click');
			$('.fileButtonsAll').addClass('hidden');
			$('.fileProgressAll').addClass('hidden');
		});

	}

});
