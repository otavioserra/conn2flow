// REQ-385: cadastro por convite. Roda na leitura do script, antes de qualquer outra ação desta página:
// o segredo do fragmento sai da URL antes de qualquer pedido e não vai para DOM, armazenamento ou console.
(function(){
	if(!window.gestor || window.gestor.moduloOpcao !== 'cadastro-convite') return;

	var estado = 'invalido';
	var falhaDeRede = false;
	var houveTentativa = false;

	function caminhoLimpo(){
		return window.location.pathname + window.location.search;
	}

	// '' quando não há convite no endereço.
	function retirar(){
		// O servidor limpa a URL já no começo do <head> e entrega o segredo uma única vez.
		if(typeof window.c2fConviteFragmento === 'function'){
			var entregue = window.c2fConviteFragmento();
			if(entregue) return entregue;
		}
		// Sem o script do servidor (ou com um link colado depois): lê o fragmento e limpa a URL na hora.
		var fragmento = window.location.hash;
		if(fragmento.indexOf('#c=') !== 0) return '';
		window.history.replaceState(null, '', caminhoLimpo());
		return fragmento.slice(3);
	}

	function desenhar(){
		var orientacao = document.querySelector('[data-convite-orientacao]');
		if(!orientacao) return;
		Array.prototype.forEach.call(orientacao.querySelectorAll('[data-convite-estado]'), function(bloco){
			bloco.hidden = bloco.getAttribute('data-convite-estado') !== estado;
		});
		var rede = orientacao.querySelector('[data-convite-rede]');
		if(rede) rede.hidden = !falhaDeRede;
		if(estado === 'invalido' && houveTentativa){
			var titulo = orientacao.querySelector('[data-convite-estado="invalido"] h2');
			if(titulo) titulo.focus();
		}
	}

	function trocar(segredo){
		estado = 'trocando';
		falhaDeRede = false;
		houveTentativa = true;
		desenhar();

		if(window.gestor.csrfToken) pedir(segredo);
		// Com o formulário na tela, o CSRF está no campo oculto dele: espera o documento.
		else $(document).ready(function(){ pedir(segredo); });
	}

	// O `global.js` envia o CSRF e repete uma vez se ele tiver vencido.
	function pedir(segredo){
		var cabecalhos = { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
		var campo = document.querySelector('#_gestor-form-signup input[name="_csrf_token"]');
		if(campo) cabecalhos['X-CSRF-Token'] = campo.value;

		window.fetch(caminhoLimpo(), {
			method: 'POST',
			credentials: 'same-origin',
			cache: 'no-store',
			referrerPolicy: 'no-referrer',
			headers: cabecalhos,
			body: new URLSearchParams({ ajax: 'sim', ajaxOpcao: 'convite-trocar', convite: segredo })
		}).then(function(resposta){
			return resposta.json();
		}).then(function(resposta){
			if(resposta && resposta.status === 'Ok'){
				window.location.replace(caminhoLimpo());
				return;
			}
			estado = 'invalido';
			desenhar();
		}).catch(function(){
			estado = 'invalido';
			falhaDeRede = true;
			desenhar();
		});
	}

	function receber(){
		var segredo = retirar();
		if(segredo) trocar(segredo);
	}

	receber();
	// Um link novo colado na mesma aba só muda o fragmento: a página não recarrega sozinha.
	window.addEventListener('hashchange', receber);

	$(document).ready(desenhar);
})();

$(document).ready(function(){
	var captchaFormSelector = '#_gestor-form-logar, #_gestor-form-autenticar, #_gestor-form-signup, #_gestor-form-forgot-password';
	var captchaActions = {
		'_gestor-form-logar': 'logar',
		'_gestor-form-autenticar': 'logar',
		'_gestor-form-signup': 'signup',
		'_gestor-form-forgot-password': 'forgotPassword'
	};

	function captchaCampo(form, nome, valor){
		var campo = form.querySelector('input[name="' + nome + '"]');
		if(!campo){
			campo = document.createElement('input');
			campo.type = 'hidden';
			campo.name = nome;
			form.appendChild(campo);
		}
		campo.value = valor;
	}

	function captchaEnviarNativo(form){
		form.dataset.c2fCaptchaReady = 'true';
		HTMLFormElement.prototype.submit.call(form);
	}

	function captchaInserirWidget(form, classe){
		var widget = form.querySelector('.' + classe);
		if(widget) return widget;
		widget = document.createElement('div');
		widget.className = classe;
		var botao = form.querySelector('button[type="submit"]');
		if(botao) botao.parentNode.insertBefore(widget, botao);
		else form.appendChild(widget);
		return widget;
	}

	function captchaAguardarApi(condicao, callback){
		var tentativas = 0;
		var timer = window.setInterval(function(){
			if(condicao()){
				window.clearInterval(timer);
				callback();
			} else if(++tentativas >= 100){
				window.clearInterval(timer);
			}
		}, 100);
	}

	function captchaRenderizarWidgets(){
		if(!window.gestor) return;
		var forms = document.querySelectorAll(captchaFormSelector);

		if(gestor.googleRecaptchaV2Required && gestor.googleRecaptchaV2Site){
			Array.prototype.forEach.call(forms, function(form){
				captchaInserirWidget(form, 'g-recaptcha-v2');
			});
			captchaAguardarApi(function(){ return window.grecaptcha && typeof window.grecaptcha.render === 'function'; }, function(){
				Array.prototype.forEach.call(forms, function(form){
					var widget = form.querySelector('.g-recaptcha-v2');
					if(widget && !widget.dataset.widgetId){
						widget.dataset.widgetId = String(window.grecaptcha.render(widget, {sitekey: gestor.googleRecaptchaV2Site}));
					}
				});
			});
		}

		if(gestor.turnstileSiteKey){
			Array.prototype.forEach.call(forms, function(form){
				captchaInserirWidget(form, 'cf-turnstile');
			});
			captchaAguardarApi(function(){ return window.turnstile && typeof window.turnstile.render === 'function'; }, function(){
				Array.prototype.forEach.call(forms, function(form){
					var widget = form.querySelector('.cf-turnstile');
					if(widget && !widget.dataset.widgetId){
						var widgetId = window.turnstile.render(widget, {
							sitekey: gestor.turnstileSiteKey,
							theme: 'auto',
							callback: function(token){
								captchaCampo(form, 'cf-turnstile-response', token);
								if(form.dataset.c2fCaptchaPending === 'true') captchaEnviarNativo(form);
							}
						});
						widget.dataset.widgetId = String(widgetId);
					}
				});
			});
		}
	}

	// req-086: este arquivo nasceu para telas Fomantic e é servido em TODAS as rotas do módulo —
	// inclusive nas migradas para Tailwind puro, onde o Fomantic não é carregado. Ali `$.fn.form` e
	// `$.fn.checkbox` não existem e a chamada lança `TypeError`, abortando o resto do `ready()` e
	// levando junto a lógica de produto que vem depois (alternador de método de login, 2FA, QR Code).
	//
	// Nas telas Tailwind quem valida e envia o formulário é `interface-tailwind.js`, que intercepta o
	// `submit` nativo — então o caminho correto aqui é simplesmente NÃO chamar o plugin e deixar o
	// envio seguir. As duas checagens abaixo separam o que é do Fomantic do que é do produto.
	var temFormFomantic = (typeof $ !== 'undefined' && typeof $.fn !== 'undefined' && typeof $.fn.form === 'function');
	var temCheckboxFomantic = (typeof $ !== 'undefined' && typeof $.fn !== 'undefined' && typeof $.fn.checkbox === 'function');

	if($('#_gestor-form-signup').length > 0){
		if(temCheckboxFomantic){
			$('.radio.checkbox')
				.checkbox();
		}

		var formSelector = '#_gestor-form-signup';
		var submitBtnClicked = false;

		// `$.formReiniciar` e `$.formSubmit` são do `interface.js` legado, que não é carregado nas
		// telas Tailwind — ali o runtime é o `interface-tailwind.js`, e chamar estes helpers
		// lançaria `TypeError` antes mesmo de o formulário existir na tela.
		if(temFormFomantic && typeof $.formReiniciar === 'function')
		$.formReiniciar({
			formOnSuccessCalback : 'reCaptcha',
			formOnSuccessCalbackFunc : function(){
				if(!submitBtnClicked){
					return false;
				} else {
					$.formSubmit({
						id : 'formOnSuccessCalback',
					});
				}
			}
		});
		
		$(formSelector).find('button').on('mouseup tap',function(e){
			if(e.which != 1 && e.which != 0 && e.which != undefined) return false;
			
			if($(this).hasClass('disabled')){
				return false;
			}
			
			submitBtnClicked = true;

			if(temFormFomantic){
				$(formSelector).form('submit');
			}
		});
		
	}
	
	var $authForm = $('#_gestor-form-logar').length > 0 ? $('#_gestor-form-logar') : $('#_gestor-form-autenticar');
	if($authForm.length > 0){
		// Sem o plugin, o `<input type="checkbox">` nativo já é interativo por conta própria — o
		// Fomantic só o substituía por um controle estilizado.
		if(temCheckboxFomantic){
			$('.checkbox')
				.checkbox();
		}

		var formSelector2 = '#' + $authForm.attr('id');
		var submitBtnClicked = false;
		var setLoginMethod = function(method){
			var $form = $(formSelector2);
			var $senha = $form.find('input[name="senha"]');
			var $button = $form.find('.login-submit-button');
			var isEmail = method === 'email';

			$form.find('#login_method').val(isEmail ? 'email' : 'password');
			$form.find('.login-method-toggle').removeClass('active').attr('aria-selected', 'false');
			$form.find('.login-method-toggle[data-method="' + (isEmail ? 'email' : 'password') + '"]').addClass('active').attr('aria-selected', 'true');
			$form.find('.password-login-field').toggle(!isEmail);
			$senha.prop('disabled', isEmail);

			if($button.length > 0){
				$button.text(isEmail ? $button.attr('data-email-label') : $button.attr('data-password-label'));
			}
		};

		$(formSelector2).find('.login-method-toggle').on('click', function(e){
			e.preventDefault();
			setLoginMethod($(this).attr('data-method') || 'password');
		});

		setLoginMethod($(formSelector2).find('#login_method').val() || 'password');

		// A validação e o gancho do reCAPTCHA abaixo são do Fomantic. Em Tailwind, `interface-tailwind.js`
		// valida pelas mesmas `gestor.interface.regrasValidacao` e intercepta o `submit` nativo.
		if(temFormFomantic)
		$(formSelector2)
			.form({
				fields : (gestor.interface.regrasValidacao ? gestor.interface.regrasValidacao : {}),
				onSuccess(event, fields){
					if(!submitBtnClicked){
						return false;
					}
				}
			});
			
		// O botão de chave de acesso tem fluxo próprio: não pode acionar o envio do formulário de senha.
		$(formSelector2).find('button').not('[data-passkey-login-botao]').on('mouseup tap',function(e){
			if(e.which != 1 && e.which != 0 && e.which != undefined) return false;
			
			if($(this).hasClass('disabled')){
				return false;
			}
			
			submitBtnClicked = true;

			// Com Fomantic, o envio passa pelo `.form('submit')` para validar antes. Sem ele, o
			// botão é `type="submit"` e o envio nativo segue sozinho — `interface-tailwind.js` já
			// está escutando esse `submit`. Forçar algo aqui enviaria o formulário duas vezes.
			if(temFormFomantic){
				$(formSelector2).form('submit');
			}
		});
	}

	if($('#_gestor-form-forgot-password').length > 0){
		var formSelector3 = '#_gestor-form-forgot-password';
		
		var submitBtnClicked = false;

		if(temFormFomantic)
		$(formSelector3)
			.form({
				fields : (gestor.interface.regrasValidacao ? gestor.interface.regrasValidacao : {}),
				onSuccess(event, fields){
					if(!submitBtnClicked){
						return false;
					}
				}
			});
			
		$(formSelector3).find('button').on('mouseup tap',function(e){
			if(e.which != 1 && e.which != 0 && e.which != undefined) return false;
			
			if($(this).hasClass('disabled')){
				return false;
			}
			
			submitBtnClicked = true;

			// req-086: era `formSelector2` — a variável do bloco de LOGIN, que nesta tela nunca foi
			// atribuída. `$(undefined).form(...)` lançava `TypeError` a cada clique no botão de
			// recuperar senha, mesmo com o Fomantic presente.
			if(temFormFomantic){
				$(formSelector3).form('submit');
			}
		});
	}

	// O CAPTCHA acompanha o evento nativo depois que o runtime da interface validou o formulário.
	// Assim o mesmo caminho atende Tailwind e Fomantic sem depender de `$.fn.form`.
	Array.prototype.forEach.call(document.querySelectorAll(captchaFormSelector), function(form){
		form.addEventListener('submit', function(event){
			if(form.dataset.c2fCaptchaReady === 'true' || !window.gestor) return;
			if(gestor.googleRecaptchaV2Required) return;

			if(gestor.googleRecaptchaActive && gestor.googleRecaptchaSite){
				if(form.querySelector('input[name="token"]')) return;
				if(event.defaultPrevented) return;
				event.preventDefault();
				var action = captchaActions[form.id] || 'logar';
				window.grecaptcha.ready(function(){
					window.grecaptcha.execute(gestor.googleRecaptchaSite, {action: action}).then(function(token){
						captchaCampo(form, 'token', token);
						captchaCampo(form, 'action', action);
						captchaEnviarNativo(form);
					});
				});
				return;
			}

			if(gestor.turnstileSiteKey){
				var token = form.querySelector('input[name="cf-turnstile-response"]');
				if(token && token.value) return;
				if(event.defaultPrevented) return;
				event.preventDefault();
				form.dataset.c2fCaptchaPending = 'true';
				var widget = form.querySelector('.cf-turnstile');
				if(widget && widget.dataset.widgetId && gestor.turnstileMode === 'invisible'){
					window.turnstile.execute(widget.dataset.widgetId);
				}
			}
		});
	});

	captchaRenderizarWidgets();

	if($('#_gestor-validar-usuario').length > 0){
		
	}
	
	if($('#_gestor-restrict-area').length > 0 && temFormFomantic){
		$('.ui.form')
			.form({
				fields : (gestor.interface.regrasValidacao ? gestor.interface.regrasValidacao : {}),
			});
	}

	if($('#_gestor-redefine-password').length > 0 && temFormFomantic){
		$('#_gestor-form-redefine-password')
			.form({
				fields : (gestor.interface.regrasValidacao ? gestor.interface.regrasValidacao : {}),
			});
	}

	// ===== QR Code e alternância de método 2FA (Segurança do perfil e tela de login 2FA) — req-030
	var $qr2fa = $('#seg-2fa-qr');
	if($qr2fa.length > 0 && typeof QRCode !== 'undefined'){
		new QRCode($qr2fa.get(0), { text: $qr2fa.attr('data-otpauth'), width: 180, height: 180 });
	}

	$('#seg-2fa-metodo').on('change', function(){
		if($(this).val() === 'email'){
			$('#seg-2fa-app-bloco').hide();
			$('#seg-2fa-email-bloco').show();
		} else {
			$('#seg-2fa-app-bloco').show();
			$('#seg-2fa-email-bloco').hide();
		}
	}).trigger('change');

	// ===== As ações de Segurança (2FA + contas sociais) migraram para o runtime vanilla do painel,
	//       no fim deste arquivo (req-118): a página do perfil roda em Tailwind puro e as mensagens
	//       antigas usavam as classes `positive`/`negative` do Fomantic, que não existem mais lá.

});

/*
 * REQ-384: chaves de acesso (WebAuthn). Conversões usadas pelo Perfil e pela tela de entrada, e o botão da entrada.
 * O servidor confere tudo; aqui só se leva o pedido ao navegador e a resposta de volta.
 */
(function () {
	'use strict';

	function suportado() {
		return !!(window.PublicKeyCredential && window.navigator.credentials && navigator.credentials.create && navigator.credentials.get);
	}

	function paraBytes(texto) {
		var base = String(texto).replace(/-/g, '+').replace(/_/g, '/');
		while (base.length % 4) base += '=';
		return Uint8Array.from(window.atob(base), function (c) { return c.charCodeAt(0); });
	}

	function paraTexto(buffer) {
		var bytes = new Uint8Array(buffer), binario = '';
		for (var i = 0; i < bytes.length; i++) binario += String.fromCharCode(bytes[i]);
		return window.btoa(binario).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
	}

	function descritores(lista) {
		return (lista || []).map(function (item) { return Object.assign({}, item, { id: paraBytes(item.id) }); });
	}

	function opcoesCadastro(json) {
		var nativo = window.PublicKeyCredential.parseCreationOptionsFromJSON;
		if (nativo) return nativo.call(window.PublicKeyCredential, json);
		return Object.assign({}, json, {
			challenge: paraBytes(json.challenge),
			user: Object.assign({}, json.user, { id: paraBytes(json.user.id) }),
			excludeCredentials: descritores(json.excludeCredentials)
		});
	}

	function opcoesEntrada(json) {
		var nativo = window.PublicKeyCredential.parseRequestOptionsFromJSON;
		if (nativo) return nativo.call(window.PublicKeyCredential, json);
		return Object.assign({}, json, {
			challenge: paraBytes(json.challenge),
			allowCredentials: descritores(json.allowCredentials)
		});
	}

	function credencialJSON(credencial) {
		if (typeof credencial.toJSON === 'function') return credencial.toJSON();

		var origem = credencial.response, resposta = {};
		['clientDataJSON', 'attestationObject', 'authenticatorData', 'signature', 'userHandle'].forEach(function (chave) {
			if (origem[chave]) resposta[chave] = paraTexto(origem[chave]);
		});
		if (typeof origem.getTransports === 'function') resposta.transports = origem.getTransports();

		var json = {
			id: credencial.id,
			rawId: paraTexto(credencial.rawId),
			type: credencial.type,
			response: resposta,
			clientExtensionResults: credencial.getClientExtensionResults ? credencial.getClientExtensionResults() : {}
		};
		if (credencial.authenticatorAttachment) json.authenticatorAttachment = credencial.authenticatorAttachment;
		return json;
	}

	/** A pessoa fechou ou recusou a janela do navegador: não é falha. */
	function cancelado(erro) {
		return !!erro && (erro.name === 'NotAllowedError' || erro.name === 'AbortError');
	}

	function iniciarEntrada() {
		var bloco = document.querySelector('[data-passkey-login]');
		if (!bloco || bloco.getAttribute('data-pronto') || !suportado()) return;

		var botao = bloco.querySelector('[data-passkey-login-botao]');
		var aviso = bloco.querySelector('[data-passkey-login-mensagem]');
		var divisor = bloco.querySelector('[data-passkey-login-divisor]');
		var formulario = bloco.closest('form');
		if (!botao || !formulario) return;

		bloco.setAttribute('data-pronto', '1');
		bloco.hidden = false;
		// Com login social, o divisor dele já separa do formulário de senha.
		if (divisor && formulario.querySelector('#c2f-usuario') && !formulario.querySelector('.login-social')) divisor.hidden = false;

		function avisar(texto) {
			aviso.textContent = texto || '';
			aviso.hidden = !texto;
		}

		function pedir(dados) {
			var cabecalhos = { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
			var csrf = formulario.querySelector('input[name="_csrf_token"]');
			if (csrf) cabecalhos['X-CSRF-Token'] = csrf.value;

			return window.fetch(formulario.getAttribute('action'), {
				method: 'POST',
				credentials: 'same-origin',
				cache: 'no-store',
				headers: cabecalhos,
				body: new URLSearchParams(Object.assign({ ajax: 'sim' }, dados))
			}).then(function (resposta) {
				return resposta.json();
			}).then(function (json) {
				if (!json || json.status !== 'success') {
					avisar((json && json.message) || bloco.getAttribute('data-erro'));
					return null;
				}
				return json;
			});
		}

		botao.addEventListener('click', function () {
			botao.disabled = true;
			avisar('');
			var saindo = false;

			pedir({ ajaxOpcao: 'passkey-login-opcoes' }).then(function (json) {
				if (!json) return null;

				return navigator.credentials.get({ publicKey: opcoesEntrada(json.opcoes) }).then(function (credencial) {
					var dados = { ajaxOpcao: 'passkey-login-verificar', credencial: JSON.stringify(credencialJSON(credencial)) };
					var permanecer = formulario.querySelector('input[name="permanecer-logado"]');
					if (permanecer && permanecer.checked) dados['permanecer-logado'] = permanecer.value;
					return pedir(dados);
				}).then(function (resultado) {
					if (resultado && resultado.redirect) {
						saindo = true;
						window.location.href = resultado.redirect;
					}
				});
			}).catch(function (erro) {
				avisar(bloco.getAttribute(cancelado(erro) ? 'data-cancelado' : 'data-erro'));
			}).then(function () {
				if (!saindo) botao.disabled = false;
			});
		});

		// Voltar pelo histórico restaura a página como estava: o botão precisa voltar a funcionar.
		window.addEventListener('pageshow', function () { botao.disabled = false; });
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', iniciarEntrada);
	} else {
		iniciarEntrada();
	}

	window.perfilUsuarioPasskeys = {
		iniciarEntrada: iniciarEntrada,
		suportado: suportado,
		opcoesCadastro: opcoesCadastro,
		opcoesEntrada: opcoesEntrada,
		credencialJSON: credencialJSON,
		cancelado: cancelado
	};
})();

/**
 * Painel do Perfil do Usuário — abas, força de senha, 2FA/social e sessões ativas (req-118).
 *
 * JavaScript nativo por decisão de projeto: a página roda sob `layout-administrativo-tailwind`, sem
 * Fomantic. Quase tudo só age quando `#perfil-usuario-painel` existe. As exceções são a cópia dos
 * códigos de recuperação e o medidor de força, que também atende cadastro, convite e redefinição
 * de senha (REQ-443).
 */
(function () {
	'use strict';

	var CHAVE_ABA = 'c2f-perfil-aba';

	// req-124 F6: o sublinhado da aba ativa é identidade de marca, não semântica de estado — no Core
	// ele segue o azul Conn2Flow. O verde continua reservado ao que significa sucesso ou "ativo"
	// (banners de confirmação, etiqueta de 2FA ligado, sessão atual) e à faixa "Forte" da força de
	// senha, que é uma escala e não uma cor de marca.
	var CLASSES_ABA_ATIVA = ['border-sky-600', 'text-slate-900'];
	var CLASSES_ABA_INATIVA = ['border-transparent', 'text-slate-500'];

	function texto(id, padrao) {
		var dicionario = (window.gestor && gestor.perfilUsuario) ? gestor.perfilUsuario : {};
		return (dicionario && dicionario[id]) ? dicionario[id] : padrao;
	}
	// req-219: confirmação no diálogo do painel (c2fControles); o nativo só sem a biblioteca.
	function confirmar(mensagem) {
		if (window.c2fControles) return window.c2fControles.dialogo.confirmar(mensagem, { perigo: true });
		return Promise.resolve(window.confirm(mensagem));
	}


	// ===================================================================================
	// Mensagens
	// ===================================================================================

	var CLASSES_MENSAGEM = {
		sucesso: ['border-emerald-200', 'bg-emerald-50', 'text-emerald-800'],
		erro: ['border-red-200', 'bg-red-50', 'text-red-700'],
		neutro: ['border-[var(--c2fc-borda-base)]', 'bg-[var(--c2fc-superficie-2)]', 'text-[var(--c2fc-tx-medio)]']
	};

	function mensagem(seletor, tipo, conteudo) {
		var el = document.querySelector(seletor);
		if (!el) return;

		Object.keys(CLASSES_MENSAGEM).forEach(function (chave) {
			el.classList.remove.apply(el.classList, CLASSES_MENSAGEM[chave]);
		});

		el.classList.add.apply(el.classList, CLASSES_MENSAGEM[tipo] || CLASSES_MENSAGEM.erro);
		el.innerHTML = conteudo || '';
		el.classList.remove('hidden');
	}

	function mensagemTexto(seletor, tipo, conteudo) {
		var el = document.querySelector(seletor);
		if (!el) return;
		mensagem(seletor, tipo, '');
		el.textContent = conteudo || '';
	}

	/** `alvo` é o seletor da caixa ou, para quem não aceita HTML do servidor, uma função própria. */
	function avisar(alvo, tipo, conteudo, codigo) {
		if (typeof alvo === 'function') alvo(tipo, conteudo, codigo);
		else mensagem(alvo, tipo, conteudo);
	}

	// ===================================================================================
	// Abas
	// ===================================================================================

	function abaDaUrl() {
		var busca = window.location.search;

		// A querystring vence o resto: quem chega por "Alterar e-mail" ou "Configurar 2FA" precisa
		// cair na aba do que pediu, ainda que a última aba visitada tenha sido outra.
		if (/[?&]configurar-seguranca=/.test(busca)) return 'seguranca';
		if (/[?&]mudar-(nome|email|usuario|senha)=/.test(busca)) return 'dados';

		// REQ-364: deep-link da aba Personalizações por hash (#personalizacoes) ou parâmetro (?aba=personalizacoes).
		var porParametro = /[?&]aba=(dados|seguranca|sessoes|api-tokens|personalizacoes)(?:&|$)/.exec(busca);
		if (porParametro) return porParametro[1];

		var hash = (window.location.hash || '').replace('#', '');
		if (hash === 'dados' || hash === 'seguranca' || hash === 'sessoes' || hash === 'personalizacoes') return hash;

		return null;
	}

	// req-124 F5: o histórico de alterações é desenhado pelo componente de edição da interface, DEPOIS
	// do formulário e fora do painel de abas — então ele ficava aberto sob "Segurança", "Sessões" e
	// "Tokens de API", onde não descreve nada do que está na tela. Ele pertence à aba de dados, que é
	// a única que edita os campos auditados. Quando não há histórico, o PHP remove a célula inteira e
	// não sobra nada para esconder.
	var ABA_DO_HISTORICO = 'dados';

	function iniciarAbas(painel) {
		var abas = Array.prototype.slice.call(painel.querySelectorAll('[data-perfil-aba]'));
		var paineis = Array.prototype.slice.call(painel.querySelectorAll('[data-perfil-painel]'));
		var historico = document.querySelector('[data-c2f-historico]');

		if (!abas.length) return null;

		function ativar(nome, persistir) {
			var encontrada = abas.some(function (aba) { return aba.getAttribute('data-perfil-aba') === nome; });
			if (!encontrada) nome = abas[0].getAttribute('data-perfil-aba');

			abas.forEach(function (aba) {
				var ativa = aba.getAttribute('data-perfil-aba') === nome;

				aba.classList.remove.apply(aba.classList, ativa ? CLASSES_ABA_INATIVA : CLASSES_ABA_ATIVA);
				aba.classList.add.apply(aba.classList, ativa ? CLASSES_ABA_ATIVA : CLASSES_ABA_INATIVA);
				aba.setAttribute('aria-selected', ativa ? 'true' : 'false');
			});

			paineis.forEach(function (secao) {
				secao.classList.toggle('hidden', secao.getAttribute('data-perfil-painel') !== nome);
			});

			if (historico) historico.classList.toggle('hidden', nome !== ABA_DO_HISTORICO);
			// REQ-373: a prévia de aparência só vale com a aba à vista.
			if (nome !== 'personalizacoes' && window.c2fAparencia) window.c2fAparencia.cancelarPrevia();

			if (persistir) {
				try { window.localStorage.setItem(CHAVE_ABA, nome); } catch (e) { /* sem persistência */ }
			}

			return nome;
		}

		abas.forEach(function (aba) {
			aba.addEventListener('click', function () {
				ativar(aba.getAttribute('data-perfil-aba'), true);
			});
		});

		var inicial = abaDaUrl();

		if (!inicial) {
			try { inicial = window.localStorage.getItem(CHAVE_ABA); } catch (e) { inicial = null; }
		}

		ativar(inicial || painel.getAttribute('data-perfil-aba-padrao') || 'dados', false);

		return ativar;
	}

	// ===================================================================================
	// Medidor de força de senha
	// ===================================================================================

	var NIVEIS = [
		{ rotulo: 'password-strength-weak', padrao: 'Fraca', largura: 'w-1/4', cor: 'bg-red-500', texto: 'text-red-600' },
		{ rotulo: 'password-strength-fair', padrao: 'Razoável', largura: 'w-2/4', cor: 'bg-amber-500', texto: 'text-amber-600' },
		{ rotulo: 'password-strength-good', padrao: 'Boa', largura: 'w-3/4', cor: 'bg-sky-500', texto: 'text-sky-600' },
		{ rotulo: 'password-strength-strong', padrao: 'Forte', largura: 'w-full', cor: 'bg-emerald-500', texto: 'text-emerald-600' }
	];

	/**
	 * Pontua a senha de 0 a 4.
	 *
	 * O comprimento mínimo é 12 porque é o que o backend exige (`min => 12` em
	 * `perfil_usuario_editar`): um medidor que aprovasse 8 caracteres estaria mentindo para o
	 * usuário, que só descobriria no POST.
	 */
	function forcaDaSenha(senha) {
		senha = String(senha || '');
		if (!senha) return 0;

		var pontos = 0;
		if (senha.length >= 12) pontos++;
		if (/[a-z]/.test(senha) && /[A-Z]/.test(senha)) pontos++;
		if (/[0-9]/.test(senha)) pontos++;
		if (/[^A-Za-z0-9]/.test(senha)) pontos++;

		// Senha curta nunca passa de "fraca", por mais variada que seja.
		if (senha.length < 12) pontos = Math.min(pontos, 1);

		// REQ-443: zero é só para campo vazio; sem isto, `abc` manteria o aviso "digite uma senha".
		return Math.max(pontos, 1);
	}

	function iniciarMedidor(painel) {
		var campo = painel.querySelector('[data-perfil-senha]');
		var barra = painel.querySelector('[data-perfil-senha-barra]');
		var rotulo = painel.querySelector('[data-perfil-senha-rotulo]');

		if (!campo || !barra || !rotulo) return;

		var todasLarguras = NIVEIS.map(function (n) { return n.largura; }).concat(['w-0']);
		var todasCores = NIVEIS.map(function (n) { return n.cor; }).concat(['bg-slate-300']);
		var todosTextos = NIVEIS.map(function (n) { return n.texto; }).concat(['text-slate-500']);

		function atualizar() {
			var pontos = forcaDaSenha(campo.value);

			barra.classList.remove.apply(barra.classList, todasLarguras);
			barra.classList.remove.apply(barra.classList, todasCores);
			rotulo.classList.remove.apply(rotulo.classList, todosTextos);

			if (pontos === 0) {
				barra.classList.add('w-0', 'bg-slate-300');
				rotulo.classList.add('text-slate-500');
				rotulo.textContent = texto('password-strength-empty', 'Digite uma senha para ver a força.');
				return;
			}

			var nivel = NIVEIS[Math.min(pontos, NIVEIS.length) - 1];

			barra.classList.add(nivel.largura, nivel.cor);
			rotulo.classList.add(nivel.texto);
			rotulo.textContent = texto(nivel.rotulo, nivel.padrao);
		}

		campo.addEventListener('input', atualizar);
		atualizar();
	}

	// ===================================================================================
	// AJAX do painel
	// ===================================================================================

	function carregando(abrir) {
		if (window.gestorInterfaceTailwind) {
			if (abrir) { gestorInterfaceTailwind.carregarAbrir(); } else { gestorInterfaceTailwind.carregarFechar(); }
			return;
		}

		if (window.jQuery) {
			window.jQuery('#gestor-listener').trigger(abrir ? 'carregar_abrir' : 'carregar_fechar');
		}
	}

	/**
	 * POST no endpoint AJAX do próprio módulo.
	 *
	 * O token CSRF não é anexado aqui de propósito: `global.js` envelopa `window.fetch` e o injeta
	 * em toda requisição mutável de mesma origem. Duplicar isso criaria duas fontes de verdade.
	 *
	 * REQ-379: quando o servidor pede a senha, o MESMO pedido é repetido com ela. Quem decide é o servidor.
	 * Lista vai como `chave[]`, que é o formato que o PHP monta de volta em array.
	 */
	function enviar(dados, alvoMensagem, falha, campoSenha) {
		campoSenha = campoSenha || 'reautenticacao_senha';
		var corpo = new URLSearchParams();
		corpo.set('ajax', 'sim');
		Object.keys(dados).forEach(function (chave) {
			if (Array.isArray(dados[chave])) dados[chave].forEach(function (valor) { corpo.append(chave + '[]', valor); });
			else corpo.set(chave, dados[chave]);
		});

		carregando(true);

		return window.fetch(window.location.href, {
			method: 'POST',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: corpo.toString(),
			credentials: 'same-origin'
		}).then(function (resposta) {
			if (resposta.status === 401) {
				var raiz = (window.gestor && gestor.raiz) ? gestor.raiz : '/';
				window.location.href = raiz + 'signin/';
				return null;
			}
			return resposta.json();
		}).then(function (json) {
			carregando(false);

			if (!json) return null;

			if (json.status !== 'success') {
				if (json.code === 'REAUTH_INVALID' || (json.code === 'REAUTH_REQUIRED' && dados[campoSenha] === undefined)) {
					return pedirSenha(json.code === 'REAUTH_INVALID' ? json.message : '').then(function (senha) {
						if (senha !== null) {
							var repetir = Object.assign({}, dados);
							repetir[campoSenha] = senha;
							return enviar(repetir, alvoMensagem, falha, campoSenha);
						}
						avisar(alvoMensagem, 'erro', texto('reauth-cancelled', json.message || ''));
						return null;
					});
				}

				avisar(alvoMensagem, 'erro', json.message || '', json.code);
				if (json.code === 'REAUTH_BLOCKED') avisarESair(json.message || '');
				return null;
			}

			return json;
		}).catch(function () {
			carregando(false);
			avisar(alvoMensagem, 'erro', falha || texto('sessions-revoke-error', 'Erro.'));
			return null;
		});
	}

	function irPara(caminho) {
		window.location.href = ((window.gestor && gestor.raiz) ? gestor.raiz : '/') + caminho;
	}

	/** O servidor já encerrou a sessão: a pessoa lê o motivo antes de ir para o login. */
	function avisarESair(motivo) {
		var alerta = window.c2fControles && window.c2fControles.dialogo && window.c2fControles.dialogo.alerta;
		Promise.resolve(alerta ? alerta(motivo) : null).then(function () { irPara('signin/'); });
	}

	/** REQ-379: resolve com a senha digitada, ou `null` (cancelou ou Esc). O campo é sempre esvaziado. */
	function pedirSenha(erro) {
		var dialogo = document.querySelector('dialog[data-perfil-reautenticar]');

		// Página personalizada sem o diálogo: a área restrita confirma a mesma senha e volta para cá.
		if (!dialogo) {
			irPara('restrict-area/?redirect=' + encodeURIComponent('perfil-usuario/'));
			return Promise.resolve(null);
		}

		return new Promise(function (resolver) {
			var entrada = dialogo.querySelector('[data-perfil-reautenticar-senha]');
			var confirmarBtn = dialogo.querySelector('[data-perfil-reautenticar-confirmar]');
			var cancelarBtn = dialogo.querySelector('[data-perfil-reautenticar-cancelar]');
			var anterior = document.activeElement;
			var aberto = true;

			function fechar(senha) {
				if (!aberto) return;
				aberto = false;
				entrada.value = '';
				entrada.removeEventListener('keydown', tecla);
				confirmarBtn.removeEventListener('click', aprovar);
				cancelarBtn.removeEventListener('click', negar);
				dialogo.removeEventListener('close', negar);
				if (typeof dialogo.close === 'function') { if (dialogo.open) dialogo.close(); } else dialogo.removeAttribute('open');
				if (anterior && anterior.focus) anterior.focus();
				resolver(senha);
			}
			function aprovar() {
				if (entrada.value === '') { entrada.focus(); return; }
				fechar(entrada.value);
			}
			function negar() { fechar(null); }
			// O diálogo está dentro do formulário do Gestor: Enter não pode enviá-lo.
			function tecla(evento) {
				if (evento.key !== 'Enter') return;
				evento.preventDefault();
				aprovar();
			}

			entrada.value = '';
			entrada.addEventListener('keydown', tecla);
			confirmarBtn.addEventListener('click', aprovar);
			cancelarBtn.addEventListener('click', negar);
			dialogo.addEventListener('close', negar);

			var aviso = dialogo.querySelector('[data-perfil-reautenticar-mensagem]');
			if (aviso) { aviso.textContent = ''; aviso.classList.add('hidden'); }
			// Reabertura logo após fechar: ler o layout assenta o estado fechado e o foco não se perde (REQ-378).
			dialogo.getClientRects();
			if (typeof dialogo.showModal === 'function') dialogo.showModal(); else dialogo.setAttribute('open', '');
			if (erro) mensagemTexto('[data-perfil-reautenticar-mensagem]', 'erro', erro);
			entrada.focus();
		});
	}

	function valorDe(id) {
		var el = document.getElementById(id);
		return el ? el.value : '';
	}

	function iniciarSeguranca() {
		if (!document.getElementById('seg-seguranca')) return;

		var alvo = '#seg-msg';

		function aoClicar(seletor, acao) {
			Array.prototype.forEach.call(document.querySelectorAll(seletor), function (botao) {
				botao.addEventListener('click', function () { acao(botao); });
			});
		}

		aoClicar('#btn-2fa-email-enviar', function () {
			enviar({ ajaxOpcao: 'seguranca-2fa-email-enviar' }, alvo).then(function (json) {
				if (json) mensagem(alvo, 'sucesso', json.message || '');
			});
		});

		aoClicar('#btn-2fa-ativar', function () {
			enviar({
				ajaxOpcao: 'seguranca-2fa-ativar',
				metodo: valorDe('seg-2fa-metodo') || 'app',
				codigo: valorDe('seg-2fa-codigo')
			}, alvo).then(function (json) {
				if (!json) return;

				// Os códigos de recuperação existem em claro UMA única vez, nesta resposta (req-119).
				// Recarregar aqui — como o fluxo fazia antes — os destruiria antes de o usuário
				// conseguir anotá-los, e não há endpoint que os recupere.
				if (mostrarRecoveryCodes(json)) {
					mensagem(alvo, 'sucesso', json.message || '');
					return;
				}

				window.location.reload();
			});
		});

		aoClicar('#btn-2fa-desativar', function () {
			enviar({
				ajaxOpcao: 'seguranca-2fa-desativar',
				senha: valorDe('seg-2fa-senha'),
				codigo: valorDe('seg-2fa-codigo')
			}, alvo).then(function (json) { if (json) window.location.reload(); });
		});

		// REQ-377: aplicativo novo e códigos novos. As duas respostas trazem os códigos em claro uma única vez.
		aoClicar('#btn-2fa-trocar', function () {
			enviar({
				ajaxOpcao: 'seguranca-2fa-trocar',
				senha: valorDe('seg-2fa-senha'),
				codigo: valorDe('seg-2fa-codigo-atual'),
				codigo_novo: valorDe('seg-2fa-codigo-novo')
			}, alvo).then(function (json) {
				if (!json) return;
				// O QR Code da tela é o do aplicativo que acabou de entrar em uso: o formulário não serve mais.
				var cartao = document.getElementById('seg-2fa');
				if (cartao) cartao.classList.add('hidden');
				mensagem(alvo, 'sucesso', json.message || '');
				mostrarRecoveryCodes(json);
			});
		});

		aoClicar('#btn-2fa-codigos', function () {
			enviar({
				ajaxOpcao: 'seguranca-2fa-codigos',
				senha: valorDe('seg-2fa-senha'),
				codigo: valorDe('seg-2fa-codigo')
			}, alvo).then(function (json) {
				if (!json) return;
				['seg-2fa-senha', 'seg-2fa-codigo'].forEach(function (id) { document.getElementById(id).value = ''; });
				mensagem(alvo, 'sucesso', json.message || '');
				mostrarRecoveryCodes(json);
			});
		});

		aoClicar('.btn-social-vincular', function (botao) {
			enviar({
				ajaxOpcao: 'seguranca-social-vincular',
				provider: botao.getAttribute('data-provider')
			}, alvo).then(function (json) {
				if (json && json.redirect) window.location.href = json.redirect;
			});
		});

		aoClicar('.btn-social-desvincular', function (botao) {
			enviar({
				ajaxOpcao: 'seguranca-social-desvincular',
				provider: botao.getAttribute('data-provider')
			}, alvo).then(function (json) { if (json) window.location.reload(); });
		});
	}

	// ===================================================================================
	// Chaves de acesso (REQ-384)
	// ===================================================================================

	/** Texto do servidor como texto. Só o aviso de conta sem senha traz um link, recriado aqui como elemento. */
	function textoComLink(el, conteudo) {
		var doc = new DOMParser().parseFromString(conteudo, 'text/html');
		el.textContent = '';
		Array.prototype.forEach.call(doc.body.childNodes, function (no) {
			if (no.nodeName !== 'A') { el.appendChild(document.createTextNode(no.textContent)); return; }
			var link = document.createElement('a');
			link.className = 'font-semibold underline';
			link.href = ((window.gestor && gestor.raiz) ? gestor.raiz : '/') + 'forgot-password/';
			link.textContent = no.textContent;
			el.appendChild(link);
		});
	}

	function iniciarPasskeys() {
		var secao = document.getElementById('seg-passkeys');
		var api = window.perfilUsuarioPasskeys;
		if (!secao || !api) return;

		var caixa = '#seg-passkeys [data-passkeys-msg]';
		var lista = secao.querySelector('[data-passkeys-lista]');
		var cadastro = secao.querySelector('[data-passkeys-cadastro]');
		var botao = document.getElementById('btn-passkey-cadastrar');
		var nome = document.getElementById('seg-passkeys-nome');
		var falha = secao.getAttribute('data-erro');

		function alvo(tipo, conteudo, codigo) {
			mensagemTexto(caixa, tipo, conteudo);
			if (codigo === 'REAUTH_UNAVAILABLE') textoComLink(document.querySelector(caixa), conteudo);
		}

		function atualizar(json) {
			// Único HTML do servidor que entra como marcação: o bloco `passkeys-lista`, escapado lá.
			if (typeof json.lista === 'string') lista.innerHTML = json.lista;
			alvo('sucesso', json.message || '');
		}

		lista.addEventListener('click', async function (evento) {
			var revogar = evento.target.closest('[data-passkey-revogar]');
			if (!revogar || revogar.disabled) return;
			revogar.disabled = true;

			if (await confirmar(secao.getAttribute('data-confirmar'))) {
				var json = await enviar({ ajaxOpcao: 'passkey-revogar', id: revogar.getAttribute('data-passkey-revogar') }, alvo, falha, 'senha');
				if (json) {
					atualizar(json);
					// O botão que tinha o foco saiu com a lista antiga.
					secao.focus();
				}
			}
			revogar.disabled = false;
		});

		if (!api.suportado()) {
			cadastro.hidden = true;
			secao.querySelector('[data-passkeys-incompativel]').hidden = false;
			return;
		}

		function falhou(erro) {
			if (api.cancelado(erro)) { alvo('neutro', secao.getAttribute('data-cancelado')); return; }
			var nomeErro = erro && erro.name;
			if (nomeErro === 'InvalidStateError') alvo('erro', secao.getAttribute('data-erro-duplicada'));
			else if (nomeErro === 'NotSupportedError' || nomeErro === 'SecurityError') alvo('erro', secao.getAttribute('data-erro-indisponivel'));
			else alvo('erro', falha);
		}

		function cadastrar() {
			if (botao.disabled) return;
			botao.disabled = true;
			botao.setAttribute('aria-busy', 'true');
			document.querySelector(caixa).classList.add('hidden');

			enviar({ ajaxOpcao: 'passkey-cadastro-opcoes' }, alvo, falha, 'senha').then(function (json) {
				if (!json) return null;

				return navigator.credentials.create({ publicKey: api.opcoesCadastro(json.opcoes) }).then(function (credencial) {
					return enviar({
						ajaxOpcao: 'passkey-cadastro-salvar',
						credencial: JSON.stringify(api.credencialJSON(credencial)),
						nome: nome.value.trim() || nome.placeholder
					}, alvo, falha, 'senha');
				}).then(function (salvo) {
					if (!salvo) return;
					nome.value = '';
					atualizar(salvo);
				});
			}).catch(falhou).then(function () {
				botao.disabled = false;
				botao.removeAttribute('aria-busy');
			});
		}

		botao.addEventListener('click', cadastrar);
		// A seção está dentro do formulário do Gestor: Enter não pode enviá-lo.
		nome.addEventListener('keydown', function (evento) {
			if (evento.key !== 'Enter') return;
			evento.preventDefault();
			cadastrar();
		});
	}

	// ===================================================================================
	// Sessões ativas
	// ===================================================================================

	function iniciarSessoes() {
		var raiz = document.getElementById('seg-sessoes');
		if (!raiz) return;

		var alvo = '#sessoes-msg';

		Array.prototype.forEach.call(raiz.querySelectorAll('.btn-sessao-revogar'), function (botao) {
			botao.addEventListener('click', async function () {
				if (!(await confirmar(texto('sessions-revoke-confirm', 'Deseja revogar esta sessão?')))) return;

				var pubID = botao.getAttribute('data-pubid');

				enviar({ ajaxOpcao: 'sessoes-revogar', pubID: pubID }, alvo).then(function (json) {
					if (!json) return;

					// O cartão sai da tela na hora: recarregar a página inteira jogaria o usuário de
					// volta para a primeira aba e perderia o contexto do que ele acabou de fazer.
					var cartao = raiz.querySelector('[data-sessao-pubid="' + pubID + '"]');
					if (cartao && cartao.parentNode) cartao.parentNode.removeChild(cartao);

					if (!raiz.querySelector('.btn-sessao-revogar')) {
						var botaoOutras = document.getElementById('btn-sessoes-revogar-outras');
						if (botaoOutras) botaoOutras.classList.add('hidden');
					}

					mensagem(alvo, 'sucesso', json.message || '');
				});
			});
		});

		var revogarOutras = document.getElementById('btn-sessoes-revogar-outras');

		if (revogarOutras) {
			revogarOutras.addEventListener('click', async function () {
				if (!(await confirmar(texto('sessions-revoke-others-confirm', 'Deseja encerrar todas as outras sessões?')))) return;

				enviar({ ajaxOpcao: 'sessoes-revogar-outras' }, alvo).then(function (json) {
					if (!json) return;

					Array.prototype.forEach.call(raiz.querySelectorAll('[data-sessao-pubid]'), function (cartao) {
						if (cartao.querySelector('.btn-sessao-revogar')) cartao.parentNode.removeChild(cartao);
					});

					revogarOutras.classList.add('hidden');
					mensagem(alvo, 'sucesso', json.message || '');
				});
			});
		}
	}

	// ===================================================================================
	// Chaves de API pessoais (req-119)
	// ===================================================================================

	function iniciarApiTokens() {
		var raiz = document.getElementById('seg-api-tokens');
		if (!raiz) return;

		var alvo = '#api-tokens-msg';
		var formulario = document.getElementById('api-token-form');
		var caixaToken = document.getElementById('api-token-novo');
		var valorToken = document.getElementById('api-token-valor');

		function aoClicar(id, acao) {
			var el = document.getElementById(id);
			if (el) el.addEventListener('click', acao);
		}

		// O segredo só fica na tela no ato da criação: nova chave ou saída da página o apaga.
		function esquecerToken() {
			if (valorToken) valorToken.textContent = '';
			if (caixaToken) caixaToken.classList.add('hidden');
		}
		window.addEventListener('pagehide', esquecerToken);

		var prazo = document.getElementById('api-token-expiracao');
		var validade = document.getElementById('api-token-validade');

		function mostrarValidade() {
			if (!prazo || !validade) return;
			var dias = parseInt(prazo.value, 10) || 0;
			validade.textContent = dias > 0
				? texto('api-tokens-valid-until', '#data#').replace('#data#', new Date(Date.now() + dias * 86400000).toLocaleDateString(document.documentElement.lang || undefined))
				: texto('api-tokens-valid-forever', '');
		}
		if (prazo) prazo.addEventListener('change', mostrarValidade);
		mostrarValidade();

		aoClicar('btn-api-token-novo', function () {
			esquecerToken();
			if (formulario) formulario.classList.remove('hidden');
			var nome = document.getElementById('api-token-nome');
			if (nome) nome.focus();
		});

		aoClicar('btn-api-token-cancelar', function () {
			if (formulario) formulario.classList.add('hidden');
		});

		// REQ-356: escopos granulares. Marcar um escopo marca os que ele implica (`data-implica`);
		// desmarcar um escopo desmarca os que dependem dele. O servidor normaliza de novo.
		var camposEscopo = Array.prototype.slice.call(raiz.querySelectorAll('.api-token-escopo'));

		function campoDoEscopo(valor) {
			return camposEscopo.filter(function (campo) { return campo.value === valor; })[0] || null;
		}

		function implicados(campo) {
			return String(campo.getAttribute('data-implica') || '').split(/\s+/).filter(Boolean);
		}

		function marcarEscopo(campo, marcado) {
			if (!campo || campo.checked === marcado) return;
			campo.checked = marcado;
			if (marcado) {
				implicados(campo).forEach(function (valor) { marcarEscopo(campoDoEscopo(valor), true); });
			} else {
				camposEscopo.forEach(function (outro) {
					if (implicados(outro).indexOf(campo.value) !== -1) marcarEscopo(outro, false);
				});
			}
		}

		camposEscopo.forEach(function (campo) {
			campo.addEventListener('change', function () {
				var marcado = campo.checked;
				campo.checked = !marcado;
				marcarEscopo(campo, marcado);
			});
		});

		Array.prototype.forEach.call(raiz.querySelectorAll('[data-api-token-preset]'), function (botao) {
			botao.addEventListener('click', function () {
				var escolhidos = String(botao.getAttribute('data-api-token-preset') || '').split(/\s+/).filter(Boolean);
				camposEscopo.forEach(function (campo) { campo.checked = false; });
				escolhidos.forEach(function (valor) { marcarEscopo(campoDoEscopo(valor), true); });
			});
		});

		aoClicar('btn-api-token-criar', function () {
			var nome = valorDe('api-token-nome').trim();

			if (!nome) {
				mensagem(alvo, 'erro', texto('api-tokens-name-required', 'Informe um nome para a chave.'));
				return;
			}

			var escopos = Array.prototype.slice
				.call(raiz.querySelectorAll('.api-token-escopo:checked'))
				.map(function (campo) { return campo.value; });

			if (!escopos.length) {
				mensagem(alvo, 'erro', texto('api-tokens-scopes-required', 'Selecione ao menos um escopo.'));
				return;
			}

			enviar({
				ajaxOpcao: 'api-token-gerar',
				nome: nome,
				expiracao: valorDe('api-token-expiracao') || '0',
				escopos: escopos
			}, alvo, texto('api-tokens-create-error', 'Erro.')).then(function (json) {
				if (!json) return;

				// Esta é a ÚNICA vez que o token existe em claro: o banco só tem o hash.
				if (valorToken) valorToken.textContent = json.token;
				var validadeFinal = document.getElementById('api-token-novo-validade');
				if (validadeFinal) validadeFinal.textContent = json.validade || '';
				if (caixaToken) caixaToken.classList.remove('hidden');
				if (formulario) formulario.classList.add('hidden');

				mensagem(alvo, 'sucesso', json.message || '');

				var copiar = document.getElementById('btn-api-token-copiar');
				if (copiar) copiar.focus();
			});
		});

		aoClicar('btn-api-token-copiar', function () {
			if (!valorToken) return;

			var valor = valorToken.textContent || '';

			if (navigator.clipboard && navigator.clipboard.writeText) {
				navigator.clipboard.writeText(valor).then(function () {
					mensagem(alvo, 'sucesso', texto('api-tokens-copied', 'Chave copiada.'));
				});
				return;
			}

			// Sem Clipboard API (contexto não seguro), selecionar o texto ainda permite Ctrl+C.
			var faixa = document.createRange();
			faixa.selectNodeContents(valorToken);
			var selecao = window.getSelection();
			selecao.removeAllRanges();
			selecao.addRange(faixa);
		});

		Array.prototype.forEach.call(raiz.querySelectorAll('.btn-api-token-revogar'), function (botao) {
			botao.addEventListener('click', async function () {
				if (!(await confirmar(texto('api-tokens-revoke-confirm', 'Deseja revogar esta chave?')))) return;

				var id = botao.getAttribute('data-id');

				enviar({ ajaxOpcao: 'api-token-revogar', id: id }, alvo).then(function (json) {
					if (!json) return;

					// A linha permanece na tabela por auditoria; só o botão e o estado mudam.
					var linha = raiz.querySelector('[data-token-id="' + id + '"]');

					if (linha) {
						var etiqueta = linha.querySelector('[data-token-situacao]') || linha.querySelector('span');
						if (etiqueta) {
							etiqueta.className = etiqueta.className
								.replace('bg-emerald-50', 'bg-slate-100')
								.replace('text-emerald-700', 'text-slate-600');
							etiqueta.textContent = texto('api-tokens-status-revogado', 'Revogada');
						}
						botao.remove();
					}

					mensagem(alvo, 'sucesso', json.message || '');
				});
			});
		});
	}

	// ===================================================================================
	// Códigos de recuperação exibidos após ativar o 2FA (req-119)
	// ===================================================================================

	function mostrarRecoveryCodes(json) {
		if (!json || !json.recovery_codes || !json.recovery_codes.length) return false;

		var destino = document.getElementById('seg-seguranca');
		if (!destino) return false;

		var anterior = document.getElementById('seg-recovery-codes');
		if (anterior) anterior.remove();

		var caixa = document.createElement('div');
		caixa.id = 'seg-recovery-codes';
		caixa.tabIndex = -1;
		caixa.setAttribute('role', 'region');
		caixa.setAttribute('aria-labelledby', 'seg-recovery-codes-titulo');
		caixa.className = 'rounded-xl border border-amber-300 bg-amber-50 p-4';

		var titulo = document.createElement('h4');
		titulo.id = 'seg-recovery-codes-titulo';
		titulo.className = 'mb-2 text-sm font-semibold text-amber-900';
		titulo.textContent = json.recovery_title || texto('recovery-codes-title', 'Códigos de recuperação');

		var ajuda = document.createElement('p');
		ajuda.className = 'mb-3 text-sm text-amber-900';
		ajuda.textContent = json.recovery_help || texto('recovery-codes-help', '');

		var lista = document.createElement('ul');
		lista.className = 'grid grid-cols-2 gap-2 sm:grid-cols-5';

		json.recovery_codes.forEach(function (codigo) {
			var item = document.createElement('li');
			item.className = 'rounded-md bg-white px-2 py-1 text-center font-mono text-sm tracking-wider text-slate-800';
			// textContent (nunca innerHTML): o valor vem do servidor, mas não há razão para abrir
			// caminho de injeção num bloco que exibe segredo.
			item.textContent = codigo;
			lista.appendChild(item);
		});

		caixa.appendChild(titulo);
		caixa.appendChild(ajuda);
		caixa.appendChild(lista);

		destino.insertBefore(caixa, destino.firstChild);
		caixa.focus();

		return true;
	}

	/** REQ-377: botão "Copiar códigos" da tela de matrícula do login. */
	function iniciarCopiaDosCodigos() {
		var tela = document.querySelector('[data-2fa-codigos]');
		var botao = tela && tela.querySelector('[data-2fa-codigos-copiar]');
		if (!botao) return;

		// Sem Clipboard API (contexto não seguro), a pessoa copia da lista.
		if (!navigator.clipboard || !navigator.clipboard.writeText) { botao.remove(); return; }
		botao.addEventListener('click', function () {
			var codigos = Array.prototype.map.call(tela.querySelectorAll('[data-2fa-codigos-lista] li'), function (item) { return item.textContent.trim(); });
			navigator.clipboard.writeText(codigos.join('\n')).then(function () {
				var aviso = tela.querySelector('[data-2fa-codigos-aviso]');
				aviso.textContent = aviso.getAttribute('data-texto');
			});
		});
	}

	// ===================================================================================
	// Privacidade: excluir conta e dados pessoais (REQ-323)
	// ===================================================================================

	function iniciarExclusao() {
		var cartao = document.querySelector('[data-perfil-excluir]');
		if (!cartao) return;
		var dialogo = cartao.querySelector('dialog[data-perfil-excluir-dialogo]');
		var abrir = cartao.querySelector('[data-perfil-excluir-abrir]');
		if (!dialogo || !abrir) return;
		var modo = cartao.getAttribute('data-modo') === 'frase' ? 'frase' : 'senha';
		var campo = dialogo.querySelector('[data-perfil-excluir-campo="' + modo + '"]');
		var outro = dialogo.querySelector('[data-perfil-excluir-campo="' + (modo === 'senha' ? 'frase' : 'senha') + '"]');
		if (outro) outro.remove();
		var entrada = campo ? campo.querySelector('input') : null;
		var aviso = dialogo.querySelector('[data-perfil-excluir-mensagem]');
		var confirmarBtn = dialogo.querySelector('[data-perfil-excluir-confirmar]');

		abrir.addEventListener('click', function () {
			if (entrada) entrada.value = '';
			if (aviso) { aviso.innerHTML = ''; aviso.classList.add('hidden'); }
			if (typeof dialogo.showModal === 'function') dialogo.showModal(); else dialogo.setAttribute('open', '');
			if (entrada) entrada.focus();
		});
		dialogo.querySelectorAll('[data-perfil-excluir-cancelar]').forEach(function (botao) {
			botao.addEventListener('click', function () { if (typeof dialogo.close === 'function') dialogo.close(); else dialogo.removeAttribute('open'); });
		});
		// Sem <form> no diálogo: a página do perfil já está dentro do formulário do Gestor.
		function excluir(evento) {
			if (evento) evento.preventDefault();
			if (!entrada || !confirmarBtn || entrada.value.trim() === '' || confirmarBtn.disabled) { if (entrada) entrada.focus(); return; }
			var dados = { ajaxOpcao: 'excluir-conta' };
			dados[modo] = entrada.value;
			confirmarBtn.disabled = true;
			enviar(dados, '[data-perfil-excluir-mensagem]').then(function (json) {
				confirmarBtn.disabled = false;
				if (json && json.redirect) window.location.href = json.redirect;
			});
		}
		if (confirmarBtn) confirmarBtn.addEventListener('click', excluir);
		if (entrada) entrada.addEventListener('keydown', function (evento) { if (evento.key === 'Enter') excluir(evento); });
	}

	// ===================================================================================
	// REQ-364: foto de perfil (Dados Pessoais)
	// ===================================================================================

	var ORIGENS_AVATAR = ['arquivo', 'gravatar', 'nenhum'];

	/** Reflete o avatar devolvido pelo servidor na prévia, na Topbar (c2fAvatar) e no rótulo de origem. */
	function aplicarAvatar(avatar) {
		if (!avatar) return;
		if (window.c2fAvatar && typeof window.c2fAvatar.atualizar === 'function') {
			window.c2fAvatar.atualizar(avatar);
		} else {
			try { document.dispatchEvent(new CustomEvent('c2f:avatar-atualizado', { detail: avatar })); } catch (e) { /* sem CustomEvent */ }
		}
		var bloco = document.querySelector('[data-perfil-avatar]');
		if (!bloco) return;
		var origem = ORIGENS_AVATAR.indexOf(avatar.origem) >= 0 ? avatar.origem : 'nenhum';
		var rotulo = bloco.querySelector('[data-perfil-avatar-origem]');
		if (rotulo) {
			rotulo.setAttribute('data-origem', origem);
			rotulo.textContent = rotulo.getAttribute('data-rotulo-' + origem) || '';
		}
		var remover = bloco.querySelector('[data-perfil-avatar-remover]');
		if (remover) remover.hidden = !avatar.personalizada;
	}

	/** Envio multipart (foto). O CSRF entra pelo envelope de `fetch` do global.js, como no `enviar`. */
	function enviarArquivo(opcao, arquivo, alvoMensagem) {
		var corpo = new FormData();
		corpo.append('ajax', 'sim');
		corpo.append('ajaxOpcao', opcao);
		corpo.append('avatar', arquivo);
		carregando(true);
		return window.fetch(window.location.href, { method: 'POST', body: corpo, credentials: 'same-origin' })
			.then(function (resposta) {
				if (resposta.status === 401) {
					window.location.href = ((window.gestor && gestor.raiz) ? gestor.raiz : '/') + 'signin/';
					return null;
				}
				return resposta.json();
			}).then(function (json) {
				carregando(false);
				if (!json) return null;
				if (json.status !== 'success') { mensagem(alvoMensagem, 'erro', json.message || texto('avatar-error', 'Erro.')); return null; }
				return json;
			}).catch(function () {
				carregando(false);
				mensagem(alvoMensagem, 'erro', texto('avatar-error', 'Erro.'));
				return null;
			});
	}

	function iniciarAvatar() {
		var bloco = document.querySelector('[data-perfil-avatar]');
		if (!bloco) return;
		var alvo = '[data-perfil-avatar-mensagem]';
		var entrada = bloco.querySelector('[data-perfil-avatar-arquivo]');
		var limite = parseInt(bloco.getAttribute('data-limite') || '0', 10) || 3145728;

		function concluir(json) {
			if (!json) return;
			aplicarAvatar(json.avatar);
			mensagem(alvo, 'sucesso', json.message || '');
		}

		var enviarBotao = bloco.querySelector('[data-perfil-avatar-enviar]');
		if (enviarBotao && entrada) enviarBotao.addEventListener('click', function () { entrada.click(); });
		if (entrada) entrada.addEventListener('change', function () {
			var arquivo = entrada.files && entrada.files[0];
			entrada.value = '';
			if (!arquivo) return;
			if (['image/jpeg', 'image/png', 'image/webp'].indexOf(arquivo.type) < 0) { mensagem(alvo, 'erro', texto('avatar-error-type', 'Erro.')); return; }
			if (arquivo.size > limite) { mensagem(alvo, 'erro', texto('avatar-error-size', 'Erro.')); return; }
			enviarArquivo('avatar-upload', arquivo, alvo).then(concluir);
		});

		var remover = bloco.querySelector('[data-perfil-avatar-remover]');
		if (remover) remover.addEventListener('click', function () {
			confirmar(texto('avatar-remove-confirm', 'Remover a foto?')).then(function (ok) {
				if (!ok) return;
				enviar({ ajaxOpcao: 'avatar-remover' }, alvo).then(concluir);
			});
		});

		// Biblioteca de arquivos (só renderizada para quem acessa admin-arquivos): o mesmo seletor
		// `admin-arquivos/?paginaIframe=sim` do Catálogo 3D / Dashboard, com a mesma validação de mensagem.
		var abrir = bloco.querySelector('[data-perfil-avatar-galeria]');
		var dialogo = bloco.querySelector('[data-perfil-avatar-dialogo]');
		if (!abrir || !dialogo) return;
		var iframe = dialogo.querySelector('[data-perfil-avatar-iframe]');
		var status = dialogo.querySelector('[data-perfil-avatar-dialogo-status]');
		var aberto = false;
		function fechar() {
			if (!aberto) return;
			aberto = false;
			if (typeof dialogo.close === 'function' && dialogo.open) dialogo.close(); else dialogo.removeAttribute('open');
			if (iframe) iframe.removeAttribute('src');
		}
		abrir.addEventListener('click', function () {
			aberto = true;
			if (status) status.textContent = '';
			if (iframe) iframe.src = bloco.getAttribute('data-galeria-url') || (((window.gestor && gestor.raiz) || '/') + 'admin-arquivos/?paginaIframe=sim');
			if (typeof dialogo.showModal === 'function') dialogo.showModal(); else dialogo.setAttribute('open', '');
		});
		Array.prototype.forEach.call(dialogo.querySelectorAll('[data-perfil-avatar-dialogo-fechar]'), function (botao) {
			botao.addEventListener('click', fechar);
		});
		dialogo.addEventListener('close', function () { aberto = false; if (iframe) iframe.removeAttribute('src'); });
		window.addEventListener('message', function (evento) {
			if (!aberto || evento.origin !== window.location.origin || (iframe && evento.source !== iframe.contentWindow)) return;
			var dados;
			var arquivo;
			try { dados = typeof evento.data === 'string' ? JSON.parse(evento.data) : evento.data; } catch (e) { return; }
			if (!dados || typeof dados !== 'object') return;
			if (dados.moduloId === 'admin-arquivos-seletor') { if (dados.acao === 'cancelar') fechar(); return; }
			if (dados.moduloId !== 'admin-arquivos') return;
			try { arquivo = JSON.parse(dados.data); } catch (e) {
				try { arquivo = JSON.parse(decodeURI(dados.data)); } catch (e2) { return; }
			}
			var caminho = arquivo && typeof arquivo.caminho === 'string' ? arquivo.caminho.replace(/^\/+/, '') : '';
			if (!caminho || !/^image\//.test(arquivo.tipo || '')) {
				if (status) status.textContent = texto('avatar-error-not-image', 'Escolha uma imagem.');
				return;
			}
			fechar();
			enviar({ ajaxOpcao: 'avatar-galeria', caminho: caminho }, alvo).then(concluir);
		});
	}

	// ===================================================================================
	// REQ-364: aba Personalizações
	// ===================================================================================

	function avisarPreferencia(chave, valor) {
		try {
			document.dispatchEvent(new CustomEvent('c2f:preferencia-atualizada', { detail: { chave: chave, valor: valor, origem: 'perfil' } }));
		} catch (e) { /* sem CustomEvent */ }
	}

	function marcarRaiz(atributo, valor) {
		if (valor === null) document.documentElement.removeAttribute(atributo);
		else document.documentElement.setAttribute(atributo, valor);
	}

	/** Efeito imediato de uma preferência gravada, sem recarregar a página. */
	function aplicarPreferencia(chave, valor) {
		if (chave === 'ui_reduzir_animacoes') {
			if (valor === '1') document.documentElement.setAttribute('data-c2f-reduced-motion', '1');
			else document.documentElement.removeAttribute('data-c2f-reduced-motion');
		}
		// REQ-429: os mesmos atributos que o servidor escreve; no padrão o atributo sai.
		if (chave === 'ui_escala_texto') marcarRaiz('data-c2f-escala-texto', valor === '100' ? null : valor);
		if (chave === 'ui_contraste_elevado') marcarRaiz('data-c2f-contraste', valor === '1' ? 'alto' : null);
		avisarPreferencia(chave, valor);
	}

	function valorDoControle(controle) {
		return controle.type === 'checkbox' ? (controle.checked ? '1' : '0') : controle.value;
	}

	function restaurarControle(controle, valor) {
		if (controle.type === 'checkbox') controle.checked = valor === '1'; else controle.value = valor;
	}

	function trocarIdioma(codigo) {
		var daTopbar = document.getElementById('topbar-language');
		if (daTopbar && Array.prototype.some.call(daTopbar.options, function (o) { return o.value === codigo; })) {
			// Mesmo mecanismo da Topbar: ela sabe traduzir a URL da página.
			daTopbar.value = codigo;
			daTopbar.dispatchEvent(new Event('change', { bubbles: true }));
			return;
		}
		var traduzida = window.gestorUrlIdiomaPagina && window.gestorUrlIdiomaPagina(codigo);
		if (traduzida) { window.location.assign(traduzida); return; }
		if (!window.gestor || !gestor.raizSemLang) return;
		var raiz = new URL(gestor.raizSemLang, window.location.origin);
		var relativo = window.location.pathname.slice(raiz.pathname.length);
		if (gestor.language && relativo.indexOf(gestor.language + '/') === 0) relativo = relativo.slice(gestor.language.length + 1);
		var url = new URL(codigo + '/' + relativo, raiz);
		url.search = window.location.search;
		if (url.searchParams.has('aparencia-emergencia')) url.searchParams.delete('aparencia-emergencia');
		url.hash = 'personalizacoes';
		window.location.assign(url.href);
	}

	function iniciarPreferencias() {
		var secao = document.querySelector('[data-perfil-preferencias]');
		if (!secao) return;
		var alvo = '#perfil-preferencias-msg';

		Array.prototype.forEach.call(secao.querySelectorAll('[data-perfil-preferencia]'), function (controle) {
			var anterior = valorDoControle(controle);
			controle.addEventListener('change', function () {
				var chave = controle.getAttribute('data-perfil-preferencia');
				var valor = valorDoControle(controle);
				if (valor === anterior) return;
				controle.disabled = true;
				enviar({ ajaxOpcao: 'preferencia-salvar', chave: chave, valor: valor }, alvo).then(function (json) {
					controle.disabled = false;
					if (!json || json.chave !== chave || json.valor !== valor) {
						restaurarControle(controle, anterior);
						if (!json) return;
						mensagem(alvo, 'erro', texto('prefs-error', 'Erro.'));
						return;
					}
					anterior = valor;
					aplicarPreferencia(chave, valor);
					if (json.avatar) aplicarAvatar(json.avatar);
					mensagem(alvo, 'sucesso', json.message || texto('prefs-saved', 'OK'));
				});
			});
			// A Topbar grava a mesma largura do conteúdo: a aba acompanha sem gravar de novo.
			document.addEventListener('c2f:preferencia-atualizada', function (evento) {
				var detalhe = evento.detail || {};
				if (detalhe.origem === 'perfil' || detalhe.chave !== controle.getAttribute('data-perfil-preferencia')) return;
				restaurarControle(controle, String(detalhe.valor));
				anterior = valorDoControle(controle);
			});
		});

		var idioma = secao.querySelector('[data-perfil-idioma]');
		if (idioma) idioma.addEventListener('change', function () { trocarIdioma(idioma.value); });
	}

	/**
	 * REQ-373: cartões de aparência. A escolha só mostra a prévia; Aplicar e Restaurar gravam. A lógica (fila de
	 * gravação, volta em erro, sincronia com a Topbar) é a de `window.c2fAparencia`, em admin-topbar.js.
	 */
	function iniciarAparencia() {
		var bloco = document.querySelector('[data-perfil-aparencia]');
		var aparencia = window.c2fAparencia;
		// Sem o atributo no <html> os temas não estão na página (ex.: dentro de um iframe distribuído).
		if (!bloco || !aparencia || !document.documentElement.hasAttribute('data-c2f-appearance')) return;

		var alvo = '#perfil-aparencia-msg';
		var radios = Array.prototype.slice.call(bloco.querySelectorAll('input[type="radio"]'));
		var aplicar = bloco.querySelector('[data-aparencia-aplicar]');
		var cancelar = bloco.querySelector('[data-aparencia-cancelar]');
		var restaurar = bloco.querySelector('[data-aparencia-restaurar]');
		var atual = { confirmada: bloco.getAttribute('data-atual'), desejada: bloco.getAttribute('data-atual'), previa: null, gravando: false };

		// `aria-disabled` em vez de `disabled`: o botão usado não perde o foco do teclado.
		function habilitar(botao, sim) {
			botao.setAttribute('aria-disabled', sim ? 'false' : 'true');
			botao.classList.toggle('disabled', !sim);
		}

		function desenhar() {
			var escolha = atual.previa || atual.desejada;
			var focado = radios.indexOf(document.activeElement) !== -1;
			radios.forEach(function (radio) {
				radio.checked = radio.value === escolha;
				if (focado && radio.checked && radio !== document.activeElement) radio.focus();
				var rotulo = radio.value === atual.previa ? 'data-rotulo-previa' : (radio.value === atual.confirmada ? 'data-rotulo-em-uso' : '');
				radio.closest('[data-aparencia-cartao]').querySelector('[data-aparencia-situacao]').textContent = rotulo ? bloco.getAttribute(rotulo) : '';
			});
			habilitar(aplicar, atual.previa !== null);
			habilitar(cancelar, atual.previa !== null);
			habilitar(restaurar, atual.desejada !== 'original' || atual.previa !== null);
		}

		function limparMensagem() { document.querySelector(alvo).classList.add('hidden'); }

		function gravar(id) {
			limparMensagem();
			aparencia.gravar(id, 'perfil');
		}

		function aoClicar(botao, acao) {
			botao.addEventListener('click', function () { if (botao.getAttribute('aria-disabled') !== 'true') acao(); });
		}

		restaurar.hidden = !radios.some(function (radio) { return radio.value === 'original'; });
		bloco.hidden = false;
		atual = aparencia.iniciar(atual.confirmada);
		aparencia.assinar(function (estado, aviso) {
			atual = estado;
			desenhar();
			if (aviso && aviso.origem === 'perfil') {
				mensagem(alvo, aviso.tipo === 'salva' ? 'sucesso' : 'erro', bloco.getAttribute(aviso.tipo === 'salva' ? 'data-msg-salva' : 'data-msg-erro'));
			}
		});
		radios.forEach(function (radio) {
			radio.addEventListener('change', function () { limparMensagem(); if (radio.checked) aparencia.prever(radio.value); });
		});
		aoClicar(aplicar, function () { gravar(atual.previa); });
		aoClicar(cancelar, aparencia.cancelarPrevia);
		aoClicar(restaurar, function () { gravar('original'); });
		bloco.addEventListener('keydown', function (evento) {
			if (evento.key === 'Escape' && aparencia.cancelarPrevia()) evento.preventDefault();
		});
		desenhar();
	}

	function iniciar() {
		iniciarCopiaDosCodigos();

		var painel = document.getElementById('perfil-usuario-painel');

		// REQ-443: cadastro, convite e redefinição de senha têm o medidor, mas não o painel.
		iniciarMedidor(painel || document);
		if (!painel) return;

		iniciarAbas(painel);
		iniciarSeguranca();
		iniciarPasskeys();
		iniciarSessoes();
		iniciarApiTokens();
		iniciarExclusao();
		iniciarAvatar();
		iniciarPreferencias();
		iniciarAparencia();
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', iniciar);
	} else {
		iniciar();
	}

	window.perfilUsuarioPainel = {
		iniciar: iniciar,
		forcaDaSenha: forcaDaSenha,
		abaDaUrl: abaDaUrl,
		mostrarRecoveryCodes: mostrarRecoveryCodes,
		aplicarAvatar: aplicarAvatar,
		aplicarPreferencia: aplicarPreferencia
	};
})();

/*
 * REQ-325: login social do iframe distribuído numa janela popup do Central.
 *
 * O Google e a Meta recusam abrir dentro de iframe. O botão pede ao próprio iframe o endereço da popup
 * (código novo de uso único) e abre o provedor numa janela de topo. Ao fim, a popup avisa por
 * `postMessage` (mesma origem) e fecha. Quando o provedor corta o `window.opener`, o iframe descobre
 * o resultado sozinho consultando o próprio servidor a cada poucos segundos.
 */
(function () {
	'use strict';

	var TIPO = 'c2f:distributed-oauth-done';
	var INTERVALO = 2000;
	var LIMITE = 10 * 60 * 1000;

	function mesmaOrigem(endereco) {
		if (typeof endereco !== 'string' || endereco === '') return null;
		try {
			var url = new URL(endereco, window.location.href);
			return url.origin === window.location.origin ? url : null;
		} catch (e) {
			return null;
		}
	}

	function json(url) {
		return window.fetch(url.href, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
			.then(function (r) { return r.ok ? r.json() : null; });
	}

	function iniciar(raiz) {
		var conteiner = (raiz || document).querySelector('[data-distributed-popup-status]');
		if (!conteiner || conteiner.getAttribute('data-c2f-popup-pronto')) return null;
		var status = mesmaOrigem(conteiner.getAttribute('data-distributed-popup-status'));
		var concluir = mesmaOrigem(conteiner.getAttribute('data-distributed-popup-done'));
		if (!status || !concluir) return null;
		conteiner.setAttribute('data-c2f-popup-pronto', '1');

		var aviso = conteiner.querySelector('[data-distributed-popup-aviso]');
		var timer = null;
		var inicio = 0;
		var saindo = false;

		function parar() {
			if (timer) {
				window.clearInterval(timer);
				timer = null;
			}
		}

		function ir() {
			if (saindo) return;
			saindo = true;
			parar();
			window.location.assign(concluir.href);
		}

		function verificar() {
			if (inicio && Date.now() - inicio > LIMITE) {
				parar();
				return Promise.resolve();
			}
			return json(status).then(function (d) {
				if (d && d.pronto === true) ir();
			}).catch(function () {});
		}

		function acompanhar() {
			inicio = Date.now();
			if (!timer) timer = window.setInterval(verificar, INTERVALO);
		}

		function mostrarAviso(destino) {
			if (!aviso) return;
			var link = aviso.querySelector('[data-distributed-popup-link]');
			if (link) link.setAttribute('href', destino.href);
			aviso.hidden = false;
		}

		window.addEventListener('message', function (event) {
			// Só a popup desta origem, com o tipo exato e o endereço de conclusão deste iframe.
			if (event.origin !== window.location.origin) return;
			var dados = event.data;
			if (!dados || typeof dados !== 'object' || dados.type !== TIPO) return;
			var url = mesmaOrigem(dados.redirectUrl);
			if (!url || url.href !== concluir.href) return;
			ir();
		});

		conteiner.addEventListener('click', function (e) {
			var botao = e.target && e.target.closest ? e.target.closest('[data-distributed-popup]') : null;
			if (!botao) return;
			e.preventDefault();
			var pedido = mesmaOrigem(botao.getAttribute('href'));
			if (!pedido) return;
			var largura = 520;
			var altura = 680;
			var esquerda = Math.max(0, Math.round((window.screenX || 0) + ((window.outerWidth || largura) - largura) / 2));
			var topo = Math.max(0, Math.round((window.screenY || 0) + ((window.outerHeight || altura) - altura) / 2));
			var popup = null;
			// A janela abre já no clique (senão o navegador bloqueia) e recebe o endereço em seguida.
			try {
				popup = window.open('', 'c2f_social_login', 'popup=yes,width=' + largura + ',height=' + altura + ',left=' + esquerda + ',top=' + topo);
			} catch (erro) {
				popup = null;
			}
			if (aviso) aviso.hidden = true;
			json(pedido).then(function (d) {
				var destino = d && mesmaOrigem(d.url);
				if (!destino) {
					if (popup && !popup.closed) popup.close();
					return;
				}
				if (popup && !popup.closed) {
					popup.location.href = destino.href;
					if (popup.focus) popup.focus();
				} else {
					mostrarAviso(destino);
				}
				acompanhar();
			}).catch(function () {
				if (popup && !popup.closed) popup.close();
			});
		});

		return { verificar: verificar, parar: parar };
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', function () { iniciar(); });
	} else {
		iniciar();
	}

	window.perfilUsuarioSocialPopup = { iniciar: iniciar, TIPO: TIPO };
})();
