$(document).ready(function(){
	$('.profile-tabs .item').tab();

	var homeSearchTimer = null;
	var homeSearchRequest = null;
	var homeSearchSequence = 0;
	var $homeInput = $('#pagina-inicial-busca');
	var $homeValue = $('input[name="pagina_inicial"]');
	var $homeSuggestions = $('#pagina-inicial-suggestions');
	var $homeClear = $('.home-page-clear');

	// O `display` do Fomantic (`.ui.menu`, `.ui.button`) vence o atributo `hidden`; a regra
	// `[hidden]{display:none!important}` do componente devolve o efeito a ele.
	function setHomeHidden($element, hidden){
		$element.prop('hidden', hidden);
	}

	function hideHomeSuggestions(){
		setHomeHidden($homeSuggestions, true);
		$homeSuggestions.empty();
		$homeInput.attr('aria-expanded', 'false');
	}

	function showHomeSuggestions(results){
		$homeSuggestions.empty();
		if(!results || results.length === 0){
			var empty = document.createElement('div');
			empty.className = 'item disabled';
			empty.textContent = $homeSuggestions.attr('data-no-results') || '';
			$homeSuggestions.append(empty);
		} else {
			results.forEach(function(result){
				if(!result || !result.value) return;
				var item = document.createElement('div');
				item.className = 'item';
				item.setAttribute('data-value', result.value);
				item.textContent = result.name || result.value;
				$homeSuggestions.append(item);
			});
		}
		setHomeHidden($homeSuggestions, false);
		$homeInput.attr('aria-expanded', 'true');
	}

	$(document).on('input', '#pagina-inicial-busca', function(){
		var query = ($(this).val() || '').trim();
		$homeValue.val('');
		setHomeHidden($homeClear, true);
		homeSearchSequence++;
		if(homeSearchTimer) clearTimeout(homeSearchTimer);
		if(homeSearchRequest) homeSearchRequest.abort();
		if(query.length < 2){ hideHomeSuggestions(); return; }
		var sequence = homeSearchSequence;
		homeSearchTimer = setTimeout(function(){
			homeSearchRequest = $.ajax({
				type: 'POST',
				url: gestor.raiz + gestor.moduloCaminho + '/',
				dataType: 'json',
				data: { opcao: gestor.moduloOpcao, ajax: 'sim', ajaxOpcao: 'buscar-pagina-inicial', q: query },
				success: function(response){
					if(sequence !== homeSearchSequence) return;
					showHomeSuggestions(response && response.status === 'Ok' ? response.results : []);
				},
				error: function(xhr, status){
					if(status === 'abort' || sequence !== homeSearchSequence) return;
					if(xhr && xhr.status === 401){
						window.open(gestor.raiz + (xhr.responseJSON && xhr.responseJSON.redirect ? xhr.responseJSON.redirect : 'signin/'), '_self');
						return;
					}
					hideHomeSuggestions();
				}
			});
		}, 300);
	});

	$(document).on('click', '#pagina-inicial-suggestions .item[data-value]', function(){
		$homeValue.val($(this).attr('data-value'));
		$homeInput.val($(this).text());
		setHomeHidden($homeClear, false);
		hideHomeSuggestions();
	});
	$(document).on('click', '.home-page-clear', function(){
		$homeValue.val('');
		$homeInput.val('');
		setHomeHidden($homeClear, true);
		hideHomeSuggestions();
	});
	$(document).on('click', function(event){
		if($(event.target).closest('.home-page-search').length === 0) hideHomeSuggestions();
	});
	$(document).on('keydown', function(event){
		if(event.key === 'Escape') hideHomeSuggestions();
	});
	
	// REQ-410: a troca do perfil padrão só segue com a confirmação do que sai e do que entra.
	(function(){
		var campo = document.querySelector('[data-perfil-padrao]');
		if(!campo) return;
		var chave = campo.querySelector('[name="padrao"]');
		var confirmado = campo.querySelector('[name="padrao_confirmado"]');
		
		chave.addEventListener('change', function(){
			var manter = campo.getAttribute('data-manter');
			var pergunta = campo.getAttribute('data-confirmar');
			confirmado.value = '';
			if(!chave.checked){
				if(!manter) return;
				chave.checked = true;
				window.c2fControles.dialogo.alerta(manter);
				return;
			}
			if(!pergunta) return; // Já era o padrão quando a página abriu.
			
			var nome = document.getElementById('nome');
			pergunta = pergunta.split('{perfil}').join((nome && nome.value.trim()) || campo.getAttribute('data-este'));
			chave.checked = false;
			window.c2fControles.dialogo.confirmar(pergunta, { titulo: campo.getAttribute('data-titulo') }).then(function(sim){
				chave.checked = sim === true;
				confirmado.value = sim === true ? '1' : '';
			});
		});
	})();
	
	// REQ-380: antes de salvar, mostra o que muda nas permissões e quantas contas alcança. O servidor calcula pelo mesmo
	// caminho do salvamento, sem gravar. Escuta no documento: a validação do formulário já rodou.
	(function(){
		var campo = document.querySelector('[data-perfil-previa]');
		var formulario = campo && campo.closest('form');
		if(!formulario) return;
		var conferido = false;
		var ocupado = false;
		
		function carregando(abrir){
			var tela = window.gestorInterfaceTailwind;
			if(tela) tela[abrir ? 'carregarAbrir' : 'carregarFechar']();
		}
		function enviar(){
			conferido = true;
			formulario.requestSubmit();
		}
		
		document.addEventListener('submit', function(evento){
			if(evento.target !== formulario) return;
			if(conferido){
				conferido = false;
				return;
			}
			if(evento.defaultPrevented) return;
			evento.preventDefault();
			if(ocupado) return;
			ocupado = true;
			
			var dados = new FormData(formulario);
			var idioma = new URLSearchParams(window.location.search).get('record_lang');
			dados.append('ajax', 'sim');
			dados.append('ajaxOpcao', 'previa');
			dados.append('opcao', gestor.moduloOpcao);
			if(idioma) dados.append('record_lang', idioma);
			
			carregando(true);
			window.fetch(gestor.raiz + gestor.moduloCaminho + '/', { method: 'POST', body: dados, credentials: 'same-origin' }).then(function(resposta){
				if(!resposta.ok) throw new Error(String(resposta.status));
				return resposta.json();
			}).then(function(previa){
				if(!previa || previa.status !== 'Ok') throw new Error('previa');
				ocupado = false;
				if(previa.recusa){
					carregando(false);
					window.c2fControles.dialogo.alerta(previa.recusa);
					return;
				}
				if(!previa.mudou){
					enviar();
					return;
				}
				carregando(false);
				return window.c2fControles.dialogo.confirmar(previa.mensagem, { titulo: previa.titulo, ok: previa.salvar, formatado: true }).then(function(sim){
					if(sim === true) enviar();
				});
			}).catch(function(){
				ocupado = false;
				carregando(false);
				window.c2fControles.dialogo.alerta(campo.getAttribute('data-perfil-previa'));
			});
		});
	})();
	
	var filtro = document.querySelector('[data-perfis-modulos-filtro]');
	if (!filtro) return;

	var painel = filtro.closest('[data-tab="profile-modules"]');
	var limpar = painel.querySelector('[data-perfis-modulos-limpar]');
	var vazio = painel.querySelector('[data-perfis-modulos-vazio]');

	function normalizar(texto){
		return texto.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
	}

	function filtrarModulos(){
		var termo = normalizar(filtro.value);
		var encontrou = false;
		painel.querySelectorAll('[data-perfis-grupo]').forEach(function(grupo){
			var nomeGrupo = normalizar(grupo.querySelector('[data-perfis-grupo-nome]').textContent);
			var grupoVisivel = false;
			grupo.querySelectorAll('[data-perfis-modulo]').forEach(function(modulo){
				var nome = normalizar(modulo.querySelector('[data-perfis-modulo-nome]').textContent);
				modulo.hidden = !nomeGrupo.includes(termo) && !nome.includes(termo);
				grupoVisivel = grupoVisivel || !modulo.hidden;
			});
			grupo.hidden = !grupoVisivel;
			encontrou = encontrou || grupoVisivel;
		});
		vazio.hidden = !termo || encontrou;
	}

	filtro.addEventListener('input', filtrarModulos);
	filtro.addEventListener('keydown', function(event){
		if (event.key === 'Enter') event.preventDefault();
	});
	limpar.addEventListener('click', function(){
		filtro.value = '';
		filtrarModulos();
		filtro.focus();
	});
	painel.addEventListener('click', function(event){
		var botao = event.target.closest('.selectAll, .unselectAll');
		if (!botao) return;
		var grupo = botao.closest('[data-perfis-grupo]');
		grupo.querySelectorAll('[data-perfis-modulo]:not([hidden]) [data-perfis-permissao]').forEach(function(campo){
			campo.checked = botao.classList.contains('selectAll');
		});
	});
});
