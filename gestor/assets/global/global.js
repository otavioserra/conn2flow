(function () {
	'use strict';

	// Chamada pelos seletores de idioma (widget, topbar e perfil) no momento da troca: guarda a escolha e
	// devolve a URL da tradução, ou null quando a página não tem uma.
	window.gestorUrlIdiomaPagina = function (idioma) {
		idiomaEscolhaGuardar(idioma);

		var urls = window.gestor && window.gestor.pageLanguageUrls;
		if (!urls || !Object.prototype.hasOwnProperty.call(urls, idioma)) return null;

		var url = new URL(window.location.href);
		var traducao = new URL(urls[idioma], url);
		if (traducao.hostname !== url.hostname) return null;

		url.pathname = traducao.pathname;
		// REQ-427: o endereço de emergência da aparência vale só para a página que o trouxe.
		if (url.searchParams.has('aparencia-emergencia')) url.searchParams.delete('aparencia-emergencia');
		return url.href;
	};

	// Nome do campo oculto de CSRF. É o contrato lido pelo backend em
	// `seguranca_csrf_token_requisicao()` (gestor/bibliotecas/seguranca.php).
	var CSRF_CAMPO = '_csrf_token';
	var CSRF_HEADER = 'X-CSRF-Token';

	// req-109: o token é procurado em três lugares, nesta ordem, porque o editor visual roda dentro
	// de um iframe `srcdoc` — que herda a origem, mas não o <head> da página hospedeira, e portanto
	// não tem a <meta name="csrf-token">. Sem o fallback pelo `gestor` do pai, toda requisição de
	// modificação disparada de dentro do editor volta com 403 "Token CSRF inválido ou ausente.".
	function csrfToken() {
		try {
			var meta = document.querySelector('meta[name="csrf-token"]');
			if (meta && meta.getAttribute('content')) return meta.getAttribute('content');
		} catch (error) {
			// document indisponível (contexto sem DOM); segue para os fallbacks.
		}

		try {
			if (window.gestor && window.gestor.csrfToken) return window.gestor.csrfToken;
		} catch (error) {
			// gestor ausente nesta janela.
		}

		try {
			if (window.parent && window.parent !== window && window.parent.gestor && window.parent.gestor.csrfToken) {
				return window.parent.gestor.csrfToken;
			}
		} catch (error) {
			// Acesso ao pai bloqueado (iframe cross-origin) — sem token disponível.
		}

		return '';
	}

	// req-109: anexa (ou atualiza) o campo oculto de CSRF num formulário.
	// Exposto porque formulários submetidos por CÓDIGO — `form.submit()` nativo ou
	// `$(form).submit()` do jQuery — não disparam o evento `submit`, e portanto não passam pelo
	// listener abaixo. É o caso do salvamento do Editor Visual (`$.formSubmitNormal`).
	function aplicarCsrfNoFormulario(form) {
		if (!form || form.nodeType !== 1) return false;
		if (String(form.method || 'GET').toUpperCase() === 'GET') return false;

		var token = csrfToken();
		if (!token) return false;
		if (!mesmaOrigem(form.getAttribute('action') || window.location.href)) return false;

		var input = form.querySelector('input[name="' + CSRF_CAMPO + '"]');
		if (!input) {
			input = document.createElement('input');
			input.type = 'hidden';
			input.name = CSRF_CAMPO;
			form.appendChild(input);
		}
		input.value = token;
		return true;
	}

	function metodoMutavel(method) {
		return ['POST', 'PUT', 'PATCH', 'DELETE'].indexOf(String(method || 'GET').toUpperCase()) !== -1;
	}

	// REQ-424: idioma em que esta página foi desenhada (dentro do editor, o da página hospedeira), para as
	// chamadas AJAX da própria origem. Um GET comum fica de fora: o cabeçalho extra o sujeitaria a preflight
	// se fosse redirecionado para outra origem.
	function idiomaDaRequisicao(input, method) {
		try {
			if (!mesmaOrigem(input) || !(metodoMutavel(method) || /[?&]ajax=/.test(enderecoDe(input)))) return '';
			if (window.gestor && window.gestor.language) return String(window.gestor.language);
			if (window.parent && window.parent !== window && window.parent.gestor) return String(window.parent.gestor.language || '');
		} catch (error) {
			// Pai de outra origem.
		}
		return '';
	}

	// Endereço de um alvo de `fetch`: string, `Request` (tem `url`) ou objeto `URL` (não tem: vale o texto).
	function enderecoDe(input) {
		return input && typeof input.url === 'string' ? input.url : String(input);
	}

	function mesmaOrigem(input) {
		try {
			return new URL(enderecoDe(input), window.location.href).origin === window.location.origin;
		} catch (error) {
			return false;
		}
	}

	var redirecionandoParaLogin = false;

	// REQ-354 (BL-067): dentro do iframe distribuído, o contexto do Central que acabou não leva ao login
	// do Central (tela vazia, outra origem): o distributed-frame.js pede à janela pai que reabra o iframe
	// pelo site do cliente na mesma tela. Só um 401 da própria origem (o Central) com o marcador explícito
	// (`X-Gestor-Distributed-Expired: 1` ou `code: DISTRIBUTED_CONTEXT_EXPIRED`) entra aqui; qualquer outro
	// 401 segue o fluxo de antes. A trava só fica de vez quando o pai confirma (ack); sem confirmação (cota
	// esgotada, site do cliente com core antigo), volta ao fluxo anterior com o destino de sempre.
	var DISTRIBUIDO_EXPIRADO = 'DISTRIBUTED_CONTEXT_EXPIRED';
	var DISTRIBUIDO_CABECALHO = 'X-Gestor-Distributed-Expired';
	var reentrandoDistribuido = false;

	function expiracaoDistribuida(status, url, marca, corpo) {
		if (status !== 401) return false;
		try {
			if (new URL(url || window.location.href, window.location.href).origin !== window.location.origin) return false;
		} catch (error) {
			return false;
		}
		return String(marca || '') === '1' || !!(corpo && typeof corpo === 'object' && corpo.code === DISTRIBUIDO_EXPIRADO);
	}

	/** true quando a reentrada começou (quem chamou não redireciona agora). */
	function reentradaDistribuida(destinoAnterior) {
		if (redirecionandoParaLogin || reentrandoDistribuido) return true;
		var gancho = null;
		try {
			if (window.parent && window.parent !== window && typeof window.c2fDistributedReentry === 'function') gancho = window.c2fDistributedReentry;
		} catch (error) {
			gancho = null;
		}
		if (!gancho) return false;
		reentrandoDistribuido = true;
		var iniciou = false;
		try {
			iniciou = gancho(function (aceito) {
				if (aceito === true) {
					redirecionandoParaLogin = true;
					return;
				}
				reentrandoDistribuido = false;
				if (destinoAnterior) redirecionarParaLogin(destinoAnterior);
			}) === true;
		} catch (error) {
			iniciou = false;
		}
		if (!iniciou) reentrandoDistribuido = false;
		return iniciou;
	}

	function tratarExpiracaoDistribuida(status, url, marca, corpo, destinoAnterior) {
		return expiracaoDistribuida(status, url, marca, corpo) && reentradaDistribuida(destinoAnterior);
	}

	function corpoJson(texto) {
		try {
			return JSON.parse(texto);
		} catch (error) {
			return null;
		}
	}

	function redirecionarParaLogin(destino) {
		if (redirecionandoParaLogin || !destino) return;
		try {
			var url = new URL(destino, window.location.href);
			if (url.origin !== window.location.origin || url.href === window.location.href) return;
			redirecionandoParaLogin = true;
			window.location.assign(url.href);
		} catch (error) {
			// Ignora destinos invalidos recebidos de respostas externas ou malformadas.
		}
	}

	// req-210: sistema em atualização. Durante um deploy, o backend responde 503 com o cabeçalho
	// `X-C2F-Maintenance` e um JSON com os textos. Em vez de a ação falhar em silêncio, a página
	// mostra um aviso por cima e consulta o próprio endereço até a atualização terminar; aí o aviso
	// some e o usuário repete a ação. Os textos vêm da resposta: não há texto fixo aqui.
	// REQ-394: os tokens `--c2fc-pg-t-*` só existem com tema ativo no painel; no resto vale a reserva, a cor de sempre.
	var manutencaoAviso = null;
	var manutencaoTimer = null;
	var manutencaoOrigem = null;
	var manutencaoMovendo = false;

	// REQ-396: foco dos diálogos. `focoOrigem()` diz para onde voltar; `focoDevolver()` volta para lá ou, se o
	// elemento saiu, sumiu ou está desabilitado, para o diálogo que ficou aberto, o <main> ou o título da página.
	var focoUltimo = null;
	var focoPendente = null;
	document.addEventListener('focusin', function (ev) { focoUltimo = ev.target; }, true);

	function focar(el) {
		if (!el || el === document.body || typeof el.focus !== 'function') return false;
		try { el.focus({ preventScroll: true }); } catch (error) { return false; }
		return document.activeElement === el;
	}

	function focoOrigem() {
		var ativo = document.activeElement;
		if (manutencaoAviso && manutencaoAviso.contains(ativo)) return manutencaoOrigem;
		// O controles.js anima a saída: o botão do diálogo que está saindo ainda consta como focado.
		if (ativo && ativo !== document.body && !ativo.closest('.c2fc-overlay-saindo')) return ativo;
		// Diálogo aberto em seguida a outro, antes de o acionador ser reabilitado: a origem é a mesma.
		if (focoPendente) return focoPendente;
		// Botão que se desabilita durante a requisição perde o foco para o <body>: a origem continua sendo ele.
		return focoUltimo && focoUltimo.isConnected && focoUltimo.matches(':disabled') ? focoUltimo : null;
	}

	function focoAlternativo() {
		var abertos = [].slice.call(document.querySelectorAll('[aria-modal="true"],dialog[open]')).reverse();
		var alvos = abertos.concat([].slice.call(document.querySelectorAll('main,[role="main"],h1')));
		for (var i = 0; i < alvos.length; i++) {
			var el = alvos[i];
			if (el.closest('.c2fc-overlay-saindo')) continue;
			if (focar(el)) return;
			if (el.hasAttribute('tabindex')) continue;
			el.setAttribute('tabindex', '-1');
			var focou = focar(el);
			if (!focou) { el.removeAttribute('tabindex'); continue; }
			el.addEventListener('blur', function (ev) { ev.currentTarget.removeAttribute('tabindex'); }, { once: true });
			return;
		}
	}

	function focoDevolver(origem) {
		if (focar(origem)) return;
		if (!origem || !origem.isConnected || !origem.matches(':disabled')) { focoAlternativo(); return; }
		// Quem abriu costuma reabilitar o botão logo depois da resposta.
		focoPendente = origem;
		setTimeout(function () {
			if (focoPendente === origem) focoPendente = null;
			var ativo = document.activeElement;
			if (ativo && ativo !== document.body && !ativo.closest('.c2fc-overlay-saindo')) return;
			if (!focar(origem)) focoAlternativo();
		}, 0);
	}

	window.gestorFoco = { origem: focoOrigem, devolver: focoDevolver };

	// Num iframe em segundo plano, focar tiraria o usuário de onde ele está na página de fora.
	function focoNestaJanela() {
		try {
			for (var j = window; j !== j.parent; j = j.parent) {
				if (j.parent.document.activeElement !== j.frameElement) return false;
			}
			return true;
		} catch (error) {
			return document.hasFocus();
		}
	}

	// O aviso fica no <dialog> modal de cima, se houver: fora dele estaria por trás e inerte. Ali ele vai como
	// popover, para cobrir a tela mesmo que o <dialog> tenha `transform`. O de cima é o que aceita o foco.
	function manutencaoAcomodar() {
		// Marca antes de focar: outra trava de foco na página não pode disputar com esta sem fim.
		manutencaoMovendo = true;
		manutencaoColocar();
		manutencaoMovendo = false;
	}

	function manutencaoColocar() {
		var comFoco = focoNestaJanela();
		var hospedeiro = manutencaoAviso.closest('dialog');
		// Num <dialog> que acabou de fechar, o botão escondido ainda consta como focado por um instante.
		if (comFoco && (!hospedeiro || hospedeiro.open) && focar(manutencaoAviso.querySelector('button'))) return;
		var destinos = [].slice.call(document.querySelectorAll('dialog[open]')).filter(function (d) {
			try { return d.matches(':modal'); } catch (error) { return true; }
		}).reverse().concat(document.body);
		for (var i = 0; i < destinos.length; i++) {
			if (manutencaoAviso.parentNode !== destinos[i]) {
				manutencaoAviso.removeAttribute('popover');
				destinos[i].appendChild(manutencaoAviso);
				if (destinos[i] !== document.body && typeof manutencaoAviso.showPopover === 'function') {
					manutencaoAviso.setAttribute('popover', 'manual');
					manutencaoAviso.showPopover();
				}
			}
			if (!comFoco || focar(manutencaoAviso.querySelector('button'))) break;
		}
	}

	// Fora da página, ou dentro de um <dialog> que deixou de estar aberto sem disparar `close`.
	function manutencaoPerdida() {
		var hospedeiro = manutencaoAviso.closest('dialog');
		return !manutencaoAviso.isConnected || (!!hospedeiro && !hospedeiro.open);
	}

	// Foco que tente sair do aviso volta para ele, e o alvo dessa tentativa vira o ponto de retorno.
	function manutencaoFoco(ev) {
		if (manutencaoMovendo || manutencaoAviso.contains(ev.target)) return;
		manutencaoOrigem = ev.target;
		manutencaoAcomodar();
	}

	function manutencaoDialogoFechou(ev) {
		if (ev.target.contains(manutencaoAviso)) manutencaoAcomodar();
	}

	// Na janela, em captura: antes dos outros diálogos da página. Esc não dispensa a manutenção.
	function manutencaoTeclas(ev) {
		if (ev.key !== 'Escape' && ev.key !== 'Tab') return;
		ev.preventDefault();
		ev.stopImmediatePropagation();
		if (ev.key === 'Tab') manutencaoAcomodar();
	}

	function manutencaoFechar() {
		if (manutencaoTimer) { clearInterval(manutencaoTimer); manutencaoTimer = null; }
		if (!manutencaoAviso) return;
		var ativo = document.activeElement;
		var devolver = focoNestaJanela() && (!ativo || ativo === document.body || manutencaoAviso.contains(ativo));
		window.removeEventListener('keydown', manutencaoTeclas, true);
		document.removeEventListener('focusin', manutencaoFoco, true);
		document.removeEventListener('close', manutencaoDialogoFechou, true);
		if (manutencaoAviso.parentNode) manutencaoAviso.parentNode.removeChild(manutencaoAviso);
		manutencaoAviso = null;
		if (devolver) focoDevolver(manutencaoOrigem);
		manutencaoOrigem = null;
	}

	function manutencaoAvisar(dados) {
		dados = dados || {};
		if (!document.body) return;
		if (manutencaoAviso) {
			if (manutencaoPerdida()) manutencaoAcomodar();
			return;
		}

		var fundo = document.createElement('div');
		fundo.setAttribute('data-c2f-maintenance-notice', '');
		fundo.setAttribute('role', 'alertdialog');
		fundo.setAttribute('aria-modal', 'true');
		fundo.style.cssText = 'position:fixed;inset:0;width:auto;height:auto;margin:0;border:0;z-index:2147483600;display:flex;align-items:center;justify-content:center;padding:16px;background:var(--c2fc-pg-t-sobreposicao,rgba(15,23,42,.6));font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif';
		var caixa = document.createElement('div');
		caixa.style.cssText = 'max-width:460px;padding:28px;border-radius:var(--c2fc-pg-t-raio-lg,10px);background:var(--c2fc-pg-t-superficie,#fff);color:var(--c2fc-pg-t-tx-forte,#1b1c1d);text-align:center;box-shadow:0 10px 40px rgba(0,0,0,.3)';
		var titulo = document.createElement('h2');
		titulo.style.cssText = 'margin:0 0 10px;font-size:19px;line-height:1.3;color:var(--c2fc-pg-t-tx-forte,#1b1c1d)';
		titulo.id = 'c2f-manutencao-titulo';
		titulo.textContent = dados.title || '';
		var texto = document.createElement('p');
		texto.style.cssText = 'margin:0 0 20px;font-size:15px;line-height:1.5;color:var(--c2fc-pg-t-tx-2,#5b5f66)';
		texto.id = 'c2f-manutencao-texto';
		texto.textContent = dados.text || dados.message || '';
		// Resposta sem textos (corpo que não é JSON): o nome vem dos textos do painel ou do título da página.
		if (titulo.textContent) fundo.setAttribute('aria-labelledby', titulo.id);
		else fundo.setAttribute('aria-label', (window.gestor && gestor.controlesTextos && gestor.controlesTextos.atencao) || document.title);
		if (texto.textContent) fundo.setAttribute('aria-describedby', texto.id);
		var botao = document.createElement('button');
		botao.type = 'button';
		botao.style.cssText = 'padding:10px 22px;border:0;border-radius:var(--c2fc-pg-t-raio-md,6px);background:var(--c2fc-pg-t-acao,#2185d0);color:var(--c2fc-acao-sobre,#fff);font-size:15px;cursor:pointer';
		botao.textContent = dados.retry || 'OK';
		// A logo vem embutida na resposta (`data:`): um arquivo do site também estaria em manutenção.
		if (typeof dados.logo === 'string' && dados.logo.indexOf('data:image/') === 0) {
			var logo = document.createElement('img');
			logo.alt = '';
			logo.src = dados.logo;
			logo.style.cssText = 'display:block;max-width:160px;max-height:70px;margin:0 auto 18px';
			caixa.appendChild(logo);
		}
		caixa.appendChild(titulo);
		caixa.appendChild(texto);
		caixa.appendChild(botao);
		fundo.appendChild(caixa);
		manutencaoOrigem = focoOrigem();
		manutencaoAviso = fundo;
		manutencaoAcomodar();
		window.addEventListener('keydown', manutencaoTeclas, true);
		document.addEventListener('focusin', manutencaoFoco, true);
		document.addEventListener('close', manutencaoDialogoFechou, true);

		// Consulta o endereço atual; quando ele deixa de responder com a marca de manutenção, o aviso some.
		var consultar = function () {
			var xhr = new XMLHttpRequest();
			xhr.open('GET', window.location.href, true);
			xhr.setRequestHeader('X-C2F-Maintenance-Probe', '1');
			xhr.onreadystatechange = function () {
				if (xhr.readyState !== 4 || xhr.status === 0) return;
				// Consulta atrasada de um aviso que já fechou não mexe no atual.
				if (manutencaoAviso !== fundo) return;
				if (!(xhr.status === 503 && xhr.getResponseHeader('X-C2F-Maintenance'))) manutencaoFechar();
				else if (manutencaoPerdida()) manutencaoAcomodar();
			};
			xhr.send();
		};
		botao.addEventListener('click', consultar);
		manutencaoTimer = setInterval(consultar, Math.max(3, parseInt(dados.retry_after, 10) || 8) * 1000);
	}

	function tratarManutencaoXhr(xhr) {
		if (!xhr || xhr.status !== 503 || !xhr.getResponseHeader('X-C2F-Maintenance')) return;
		var dados = xhr.responseJSON;
		if (!dados) { try { dados = JSON.parse(xhr.responseText); } catch (error) { dados = {}; } }
		manutencaoAvisar(dados);
	}

	function tratarManutencaoFetch(response) {
		if (!response || response.status !== 503 || !response.headers.get('X-C2F-Maintenance')) return;
		if (typeof response.clone !== 'function') { manutencaoAvisar({}); return; }
		response.clone().json().then(manutencaoAvisar, function () { manutencaoAvisar({}); });
	}

	// REQ-377: o 403 só leva a outra página quando é a sessão de administrador sem o segundo fator. Os demais
	// (ACL, perfil, CSRF) continuam com quem chamou.
	function segundoFatorPendente(corpo) {
		return !!corpo && corpo.code === 'SEGUNDO_FATOR_PENDENTE';
	}

	function seguirSegundoFatorFetch(response) {
		var destino = response && response.status === 403 && response.headers.get('X-Gestor-Auth-Redirect');
		if (destino && typeof response.clone === 'function') {
			response.clone().json().then(function (corpo) {
				if (segundoFatorPendente(corpo)) redirecionarParaLogin(destino);
			}, function () {
				// Corpo sem JSON: não é a marca do segundo fator.
			});
		}
		return response;
	}

	function tratarFalhaAutenticacaoXhr(xhr, url) {
		if (xhr && xhr.status === 403) {
			var pendente = xhr.getResponseHeader('X-Gestor-Auth-Redirect');
			if (pendente && segundoFatorPendente(xhr.responseJSON || (xhr.responseType === 'json' ? xhr.response : corpoJson(xhr.responseText)))) redirecionarParaLogin(pendente);
			return;
		}
		if (!xhr || xhr.status !== 401) return;
		var destino = xhr.getResponseHeader('X-Gestor-Auth-Redirect');
		var resposta = xhr.responseJSON;
		if (!destino && resposta && resposta.code === 'AUTH_REQUIRED') {
			destino = String((window.gestor && gestor.raiz) || '/') + String(resposta.redirect || 'signin/');
		}
		if (tratarExpiracaoDistribuida(xhr.status, url, xhr.getResponseHeader(DISTRIBUIDO_CABECALHO),
			resposta || corpoJson(xhr.responseText), destino)) return;
		if (destino) redirecionarParaLogin(destino);
	}

	// req-175: renovação silenciosa de CSRF (silent refresh) e repetição transparente (retry).
	//
	// Uma aba parada perde o token quando a sessão vence: o cookie de sessão expira em
	// `SESSION_LIFETIME` e a linha no banco é varrida. A próxima ação mutável voltava 403 e o
	// usuário via um erro técnico. Agora o 403 marcado com `CSRF_INVALID_OR_EXPIRED` busca um token
	// novo em `_gestor-csrf-token/` e repete a requisição. Um 403 SEM essa marca
	// (ACL, perfil, site restrito) segue direto para quem chamou: nunca entra em retry.
	//
	// REQ-424: abas reabertas juntas sem cookie de sessão criam uma sessão cada, e o cookie ainda muda entre
	// a renovação e a repetição. Por isso há até 2 repetições extras, só com a mesma marca e só se o token
	// renovado for OUTRO. O servidor recusa por CSRF antes de executar: repetir não duplica a ação.
	var CSRF_ERRO_CODIGO = 'CSRF_INVALID_OR_EXPIRED';
	var CSRF_ERRO_HEADER = 'X-Gestor-Csrf-Error';
	var CSRF_ROTA = '_gestor-csrf-token/';
	var CSRF_INTERVALO_MINIMO = 30000;
	var CSRF_REPETICOES_MAXIMAS = 3;
	var CSRF_RENOVACAO_PRAZO = 15000;
	var IDIOMA_HEADER = 'X-Gestor-Language';

	// Capturado antes do envelope abaixo: a renovação não pode passar pelo próprio interceptor.
	var fetchNativo = window.fetch ? window.fetch.bind(window) : null;
	var renovacaoCsrf = null;
	var filaCsrf = [];
	var ultimaRenovacaoCsrf = 0;

	function gestorRaiz() {
		try {
			if (window.gestor && window.gestor.raiz) return String(window.gestor.raiz);
		} catch (error) {
			// gestor ausente nesta janela.
		}

		try {
			if (window.parent && window.parent !== window && window.parent.gestor && window.parent.gestor.raiz) {
				return String(window.parent.gestor.raiz);
			}
		} catch (error) {
			// Acesso ao pai bloqueado.
		}

		return '/';
	}

	// O `retorno` deixa o backend gravar `redirecionar-local`, para o login devolver o usuário à
	// mesma tela quando a sessão tiver expirado de vez.
	function urlRenovacaoCsrf() {
		var raiz = gestorRaiz();
		if (raiz.charAt(raiz.length - 1) !== '/') raiz += '/';

		var retorno = '';
		try {
			var caminho = String(window.location.pathname || '');
			var base = new URL(raiz, window.location.href).pathname;
			if (caminho.indexOf(base) === 0) retorno = caminho.slice(base.length);
		} catch (error) {
			// Sem caminho confiável (ex.: iframe srcdoc): o login usa o destino padrão.
		}

		return raiz + CSRF_ROTA + (retorno ? '?retorno=' + encodeURIComponent(retorno) : '');
	}

	function atualizarTokenNoDocumento(doc, token) {
		if (!doc || typeof doc.querySelector !== 'function') return;

		var meta = doc.querySelector('meta[name="csrf-token"]');
		if (meta) meta.setAttribute('content', token);

		// Campos ocultos já anexados: um `$(form).serialize()` posterior levaria o token vencido.
		if (typeof doc.querySelectorAll === 'function') {
			var campos = doc.querySelectorAll('input[name="' + CSRF_CAMPO + '"]');
			for (var i = 0; i < campos.length; i++) campos[i].value = token;
		}
	}

	// A <meta> vence `gestor.csrfToken` em `csrfToken()`, então as duas precisam mudar juntas — na
	// janela atual e, dentro do iframe do editor, também na página hospedeira.
	function aplicarNovoTokenCsrf(token) {
		if (!token) return;

		try {
			atualizarTokenNoDocumento(document, token);
		} catch (error) {
			// Sem DOM: segue para as variáveis.
		}

		try {
			if (window.gestor) window.gestor.csrfToken = token;
		} catch (error) {
			// gestor ausente nesta janela.
		}

		try {
			if (window.parent && window.parent !== window) {
				if (window.parent.gestor) window.parent.gestor.csrfToken = token;
				atualizarTokenNoDocumento(window.parent.document, token);
			}
		} catch (error) {
			// Pai de outra origem: nada a propagar.
		}
	}

	function requisitarTokenCsrf() {
		var url = urlRenovacaoCsrf();

		if (fetchNativo) {
			return fetchNativo(url, {
				method: 'GET',
				credentials: 'same-origin',
				cache: 'no-store',
				headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
			}).then(function (resposta) {
				return resposta.json().catch(function () {
					return null;
				}).then(function (corpo) {
					var destino = '';
					var marca = '';
					try {
						destino = resposta.headers.get('X-Gestor-Auth-Redirect') || '';
						marca = resposta.headers.get(DISTRIBUIDO_CABECALHO) || '';
					} catch (error) {
						// Cabeçalho inacessível.
					}
					return { status: resposta.status, corpo: corpo, destino: destino, marca: marca, url: url };
				});
			});
		}

		return new Promise(function (resolve, reject) {
			var xhr = new XMLHttpRequest();
			xhr.open('GET', url, true);
			xhr.setRequestHeader('Accept', 'application/json');
			xhr.onload = function () {
				var corpo = null;
				try {
					corpo = JSON.parse(xhr.responseText);
				} catch (error) {
					// Corpo não-JSON: tratado como falha abaixo.
				}
				resolve({ status: xhr.status, corpo: corpo, destino: xhr.getResponseHeader('X-Gestor-Auth-Redirect') || '',
					marca: xhr.getResponseHeader(DISTRIBUIDO_CABECALHO) || '', url: url });
			};
			xhr.onerror = function () {
				reject(new Error('csrf-refresh-network'));
			};
			xhr.send();
		});
	}

	// Renovação sem resposta no prazo conta como falha: quem espera recebe o 403 e a próxima tentativa começa
	// outra. A resposta que chegar depois é ignorada.
	function requisitarTokenCsrfComPrazo() {
		var prazo;
		var limite = new Promise(function (resolve, reject) {
			prazo = setTimeout(function () {
				reject(new Error('csrf-refresh-timeout'));
			}, CSRF_RENOVACAO_PRAZO);
		});
		var parar = function () {
			clearTimeout(prazo);
		};
		var requisicao = requisitarTokenCsrf();
		requisicao.then(parar, parar);
		return Promise.race([requisicao, limite]);
	}

	// Sessão de login encerrada de vez: leva ao login (o backend já guardou a tela de retorno). De
	// dentro de um iframe, quem navega é a janela de cima — o iframe srcdoc não tem URL própria.
	function recuperarSessaoExpirada(destino) {
		try {
			if (window.top && window.top !== window && window.top.gestorCsrf && window.top.gestorCsrf.recuperarSessao) {
				window.top.gestorCsrf.recuperarSessao(destino);
				return;
			}
		} catch (error) {
			// Topo de outra origem: navega esta janela.
		}

		redirecionarParaLogin(destino || gestorRaiz() + 'signin/');
	}

	// Uma única renovação por vez. Quem chega enquanto ela corre entra na fila e recebe o MESMO
	// token — N requisições falhando juntas disparam uma só chamada a `_gestor-csrf-token/`.
	function renovarCsrf(opcoes) {
		var redirecionar = !(opcoes && opcoes.redirecionar === false);
		var promessa = new Promise(function (resolve, reject) {
			filaCsrf.push({ resolve: resolve, reject: reject, redirecionar: redirecionar });
		});

		if (!renovacaoCsrf) {
			ultimaRenovacaoCsrf = Date.now();
			renovacaoCsrf = requisitarTokenCsrfComPrazo().then(function (resultado) {
				var corpo = resultado.corpo || {};
				if (resultado.status === 200 && corpo.status === 'success' && corpo.token) {
					aplicarNovoTokenCsrf(String(corpo.token));
					return String(corpo.token);
				}

				var erro = new Error('csrf-refresh-failed');
				erro.sessaoExpirada = resultado.status === 401 || corpo.code === 'AUTH_EXPIRED';
				erro.destino = resultado.destino || (erro.sessaoExpirada ? gestorRaiz() + String(corpo.redirect || 'signin/') : '');
				erro.distribuido = expiracaoDistribuida(resultado.status, resultado.url, resultado.marca, corpo);
				throw erro;
			}).then(function (token) {
				var fila = filaCsrf;
				filaCsrf = [];
				renovacaoCsrf = null;
				fila.forEach(function (item) {
					item.resolve(token);
				});
			}, function (erro) {
				var fila = filaCsrf;
				filaCsrf = [];
				renovacaoCsrf = null;
				var redirecionarAgora = erro && erro.sessaoExpirada && fila.some(function (item) {
					return item.redirecionar;
				});
				if (redirecionarAgora && !(erro.distribuido && reentradaDistribuida(erro.destino))) recuperarSessaoExpirada(erro.destino);
				fila.forEach(function (item) {
					item.reject(erro);
				});
			});
		}

		return promessa;
	}

	// Uma requisição que saiu com o token antigo e falhou DEPOIS de uma renovação já concluída não
	// precisa de outra: basta repetir com o token atual.
	function tokenParaNovaTentativa(tokenUsado) {
		if (renovacaoCsrf) return renovarCsrf();

		var atual = csrfToken();
		if (atual && tokenUsado && atual !== tokenUsado) return Promise.resolve(atual);

		return renovarCsrf();
	}

	function atualizarTokenNoCorpo(corpo, token) {
		try {
			if (typeof FormData !== 'undefined' && corpo instanceof FormData) {
				if (corpo.has(CSRF_CAMPO)) corpo.set(CSRF_CAMPO, token);
				return corpo;
			}
			if (typeof URLSearchParams !== 'undefined' && corpo instanceof URLSearchParams) {
				if (corpo.has(CSRF_CAMPO)) corpo.set(CSRF_CAMPO, token);
				return corpo;
			}
			if (typeof corpo === 'string' && corpo.indexOf(CSRF_CAMPO + '=') !== -1) {
				return corpo.replace(new RegExp('(^|&)' + CSRF_CAMPO + '=[^&]*'), '$1' + CSRF_CAMPO + '=' + encodeURIComponent(token));
			}
		} catch (error) {
			// Corpo desconhecido: vai como está; o cabeçalho já leva o token novo.
		}
		return corpo;
	}

	function corpoIndicaCsrf(corpo) {
		return !!corpo && typeof corpo === 'object' && corpo.code === CSRF_ERRO_CODIGO;
	}

	function textoIndicaCsrf(texto) {
		if (typeof texto !== 'string' || texto.indexOf(CSRF_ERRO_CODIGO) === -1) return false;
		try {
			return corpoIndicaCsrf(JSON.parse(texto));
		} catch (error) {
			return false;
		}
	}

	function xhrFalhouPorCsrf(xhr) {
		if (!xhr || xhr.status !== 403) return false;

		try {
			if (xhr.getResponseHeader(CSRF_ERRO_HEADER) === CSRF_ERRO_CODIGO) return true;
		} catch (error) {
			// Cabeçalho inacessível: tenta o corpo.
		}

		try {
			if (xhr.responseType === 'json') return corpoIndicaCsrf(xhr.response);
			if (!xhr.responseType || xhr.responseType === 'text') return textoIndicaCsrf(xhr.responseText);
		} catch (error) {
			// Corpo ilegível.
		}

		return false;
	}

	function respostaFalhouPorCsrf(resposta) {
		if (!resposta || resposta.status !== 403) return Promise.resolve(false);

		try {
			if (resposta.headers && resposta.headers.get(CSRF_ERRO_HEADER) === CSRF_ERRO_CODIGO) return Promise.resolve(true);
		} catch (error) {
			// Cabeçalho inacessível: tenta o corpo.
		}

		if (typeof resposta.clone !== 'function') return Promise.resolve(false);

		return resposta.clone().text().then(textoIndicaCsrf, function () {
			return false;
		});
	}

	// Todos os $.ajax do painel recebem o mesmo cabeçalho, inclusive módulos legados.
	if (window.jQuery) {
		window.jQuery.ajaxPrefilter(function (options, originalOptions, xhr) {
			var token = csrfToken();
			if (token && !options.crossDomain && metodoMutavel(options.type)) xhr.setRequestHeader(CSRF_HEADER, token);
		});
		window.jQuery(document).ajaxError(function (event, xhr, settings) {
			tratarFalhaAutenticacaoXhr(xhr, settings && settings.url);
			tratarManutencaoXhr(xhr);
		});

		// req-109: `$(form).submit()` percorre a propagação SIMULADA do jQuery, que não aciona
		// listeners nativos registrados com addEventListener. Um handler delegado no document é o
		// único ponto que enxerga esses envios — usado pelo salvamento do Editor Visual.
		window.jQuery(document).on('submit', 'form', function () {
			aplicarCsrfNoFormulario(this);
		});
	}

	// req-109: rede de segurança final. `HTMLFormElement.prototype.submit` é o que o jQuery chama
	// como ação padrão do trigger e o que módulos legados chamam direto — e ele NÃO dispara evento
	// `submit` algum. Sem este envelope, o campo oculto nunca seria anexado nesses caminhos.
	if (typeof HTMLFormElement !== 'undefined' && HTMLFormElement.prototype && !HTMLFormElement.prototype.__c2fCsrf) {
		var submitOriginal = HTMLFormElement.prototype.submit;
		HTMLFormElement.prototype.submit = function () {
			try {
				aplicarCsrfNoFormulario(this);
			} catch (error) {
				// Nunca impedir o envio por causa do token: o backend decide se aceita.
			}
			return submitOriginal.apply(this, arguments);
		};
		HTMLFormElement.prototype.__c2fCsrf = true;
	}

	// Cobre os fluxos modernos que usam fetch diretamente.
	if (window.fetch) {
		var fetchDoNavegador = window.fetch.bind(window);
		var fetchOriginal = function (alvo, opcoes) {
			return fetchDoNavegador(alvo, opcoes).then(seguirSegundoFatorFetch);
		};
		var tratarRespostaFetch = function (response) {
			tratarManutencaoFetch(response);
			if (response.status === 401) {
				var destino = response.headers.get('X-Gestor-Auth-Redirect');
				if (tratarExpiracaoDistribuida(401, response.url, response.headers.get(DISTRIBUIDO_CABECALHO), null, destino)) return response;
				if (destino) redirecionarParaLogin(destino);
			}
			return response;
		};

		window.fetch = function (input, init) {
			init = init || {};
			var token = csrfToken();
			var protegida = mesmaOrigem(input) && metodoMutavel(init.method);
			var idioma = idiomaDaRequisicao(input, init.method || (input && input.method));
			if (idioma) {
				// Os cabeçalhos de `init` substituem os de um `Request`: parte dos dele quando não há outros.
				var comIdioma = new Headers(init.headers || (typeof input === 'object' && input.headers) || {});
				if (!comIdioma.has(IDIOMA_HEADER)) comIdioma.set(IDIOMA_HEADER, idioma);
				init = Object.assign({}, init, { headers: comIdioma });
			}
			if (token && protegida) {
				var headers = new Headers(init.headers || {});
				headers.set(CSRF_HEADER, token);
				init.headers = headers;
			}

			// req-175: um `Request` só pode ser consumido uma vez; a cópia para o retry sai antes do
			// envio. Corpo em stream não é repetível e fica fora do retry.
			var reenvio = null;
			if (protegida && !(typeof ReadableStream !== 'undefined' && init.body instanceof ReadableStream)) {
				try {
					reenvio = (typeof Request !== 'undefined' && input instanceof Request) ? input.clone() : input;
				} catch (error) {
					reenvio = null;
				}
			}

			var repetirSeCsrf = function (response, tokenUsado, repeticoes) {
				if (reenvio === null || response.status !== 403) return tratarRespostaFetch(response);

				return respostaFalhouPorCsrf(response).then(function (falhaCsrf) {
					if (!falhaCsrf || repeticoes >= CSRF_REPETICOES_MAXIMAS) return response;

					return tokenParaNovaTentativa(tokenUsado).then(function (novoToken) {
						// Já repetiu e a sessão devolve o mesmo token: o 403 é definitivo.
						if (repeticoes > 0 && novoToken === tokenUsado) return response;

						var novoInit = Object.assign({}, init);
						var novosHeaders = new Headers(init.headers || {});
						novosHeaders.set(CSRF_HEADER, novoToken);
						novoInit.headers = novosHeaders;
						novoInit.body = atualizarTokenNoCorpo(init.body, novoToken);
						var alvo = reenvio;
						if (typeof Request !== 'undefined' && reenvio instanceof Request) reenvio = reenvio.clone();
						// Direto no fetch nativo, com teto de repetições: sem laço.
						return fetchOriginal(alvo, novoInit).then(function (novaResposta) {
							return repetirSeCsrf(novaResposta, novoToken, repeticoes + 1);
						});
					}, function () {
						// Renovação impossível: quem chamou recebe o 403 recebido, como antes.
						return response;
					});
				});
			};

			return fetchOriginal(input, init).then(function (response) {
				return repetirSeCsrf(response, token, 0);
			});
		};
	}

	// req-163: `XMLHttpRequest` cru. `fetch` não expõe `upload.onprogress`, então uploads com barra
	// de progresso recorrem ao XHR — e voltavam 403 com o usuário logado, porque nem o prefilter do
	// jQuery nem o envelope do fetch os alcançam. O `$.ajax` também passa por aqui (o jqXHR delega
	// ao XHR nativo); o registro de cabeçalhos manuais evita duplicar o token que o prefilter já pôs.
	if (typeof XMLHttpRequest !== 'undefined' && XMLHttpRequest.prototype && !XMLHttpRequest.prototype.__c2fCsrf) {
		var xhrOpenOriginal = XMLHttpRequest.prototype.open;
		var xhrSetRequestHeaderOriginal = XMLHttpRequest.prototype.setRequestHeader;
		var xhrSendOriginal = XMLHttpRequest.prototype.send;
		var xhrAbortOriginal = XMLHttpRequest.prototype.abort;

		XMLHttpRequest.prototype.open = function (method, url) {
			// Objeto criado antes deste arquivo: o construtor abaixo não passou por ele, e no Chromium os ouvintes
			// registrados antes deste ponto ainda veem o 403.
			xhrObservar(this);
			// Reaproveitado durante a renovação: a repetição da requisição anterior não vale mais.
			if (!this.__c2fReabrindo) xhrEsquecerRepeticao(this);
			this.__c2fMetodo = method;
			this.__c2fUrl = url;
			this.__c2fCabecalhos = {};
			// req-175: o necessário para reabrir o MESMO objeto no retry.
			this.__c2fValores = [];
			this.__c2fAbertura = Array.prototype.slice.call(arguments);
			// Objeto reaproveitado pelo chamador para outra requisição volta a ter direito às repetições.
			if (!this.__c2fReabrindo) this.__c2fCsrfRepeticoes = 0;
			return xhrOpenOriginal.apply(this, arguments);
		};

		XMLHttpRequest.prototype.setRequestHeader = function (nome, valor) {
			if (this.__c2fCabecalhos && nome) this.__c2fCabecalhos[String(nome).toLowerCase()] = true;
			if (this.__c2fValores && nome) this.__c2fValores.push([String(nome), valor]);
			return xhrSetRequestHeaderOriginal.apply(this, arguments);
		};

		var xhrDeveRepetirPorCsrf = function (xhr) {
			if (xhr.status !== 403 || xhr.__c2fCsrfRepeticoes >= CSRF_REPETICOES_MAXIMAS || !xhr.__c2fAbertura) return false;
			// XHR síncrono não pode esperar a renovação.
			if (xhr.__c2fAbertura.length > 2 && !xhr.__c2fAbertura[2]) return false;
			if (!metodoMutavel(xhr.__c2fMetodo) || !mesmaOrigem(String(xhr.__c2fUrl || ''))) return false;
			return xhrFalhouPorCsrf(xhr);
		};

		// REQ-424: no próprio XHR o Chromium chama os ouvintes na ordem de REGISTRO, e o Firefox chama antes os de
		// captura. Por isso este entra na criação do objeto, antes de qualquer `onload` do chamador ou do jQuery, e
		// também em captura. No 403 de CSRF ele retém os eventos, renova o token e reenvia: o chamador só vê a
		// resposta final.
		var xhrInterceptar = function (evento) {
			var xhr = this;
			var tipo = evento.type;
			var estado = xhr.readyState;
			var reter = xhr.__c2fReabrindo || xhr.__c2fCsrfSegurando;

			if (!reter && (tipo === 'progress' || (tipo === 'readystatechange' && estado > 1)) && xhrDeveRepetirPorCsrf(xhr)) {
				reter = true;
				// Só a resposta completa decide a repetição: até lá a conexão ainda pode cair.
				if (tipo === 'readystatechange' && estado === 4) {
					xhr.__c2fCsrfSegurando = true;
					xhr.__c2fCsrfRepeticoes++;
				}
			}
			if (!reter) return;
			evento.stopImmediatePropagation();
			if (tipo === 'loadend' && xhr.__c2fCsrfSegurando) xhrRepetirComNovoToken(xhr);
		};

		var xhrObservar = function (xhr) {
			if (xhr.__c2fOuvinteCsrf || typeof xhr.addEventListener !== 'function') return;
			xhr.__c2fOuvinteCsrf = true;
			['readystatechange', 'loadstart', 'progress', 'load', 'loadend'].forEach(function (tipo) {
				xhr.addEventListener(tipo, xhrInterceptar, true);
			});
		};

		// Desiste da repetição pendente; a renovação em curso, comum a todas, continua.
		var xhrEsquecerRepeticao = function (xhr) {
			xhr.__c2fCsrfSegurando = false;
			xhr.__c2fCsrfVez = (xhr.__c2fCsrfVez || 0) + 1;
			if (xhr.__c2fCsrfPrazo) clearTimeout(xhr.__c2fCsrfPrazo);
		};

		var xhrDespachar = function (xhr, tipos) {
			var vez = xhr.__c2fCsrfVez;
			tipos.forEach(function (tipo) {
				// Um ouvinte pode ter reaproveitado o objeto: o resto era da requisição anterior.
				if (xhr.__c2fCsrfVez !== vez) return;
				var Classe = tipo !== 'readystatechange' && typeof ProgressEvent === 'function' ? ProgressEvent : Event;
				xhr.dispatchEvent(new Classe(tipo));
			});
		};

		// Entrega ao chamador a resposta 403 que o interceptor segurou.
		var xhrLiberarFalha = function (xhr) {
			xhr.__c2fCsrfSegurando = false;
			// Os eventos refeitos abaixo não podem reabrir a repetição.
			xhr.__c2fCsrfRepeticoes = CSRF_REPETICOES_MAXIMAS;
			xhrDespachar(xhr, ['readystatechange', 'load', 'loadend']);
		};

		// Encerra sem resposta uma requisição que só esperava a renovação.
		var xhrEncerrar = function (xhr, tipo) {
			xhrEsquecerRepeticao(xhr);
			xhrAbortOriginal.call(xhr);
			xhrDespachar(xhr, [tipo, 'loadend']);
		};

		var xhrReenviar = function (xhr, novoToken) {
			var valores = xhr.__c2fValores || [];
			xhr.__c2fCsrfSegurando = false;
			// Enquanto ligado, `readystatechange` 1 e `loadstart` do reenvio não chegam ao chamador.
			xhr.__c2fReabrindo = true;
			try {
				xhr.open.apply(xhr, xhr.__c2fAbertura);
				valores.forEach(function (par) {
					if (par[0].toLowerCase() !== CSRF_HEADER.toLowerCase()) xhr.setRequestHeader(par[0], par[1]);
				});
				xhr.setRequestHeader(CSRF_HEADER, novoToken);
				xhr.send(atualizarTokenNoCorpo(xhr.__c2fCorpo, novoToken));
				xhr.__c2fReabrindo = false;
			} catch (error) {
				xhr.__c2fReabrindo = false;
				xhrEncerrar(xhr, 'error');
			}
		};

		// Sempre numa tarefa nova (setTimeout): uma microtask poderia reabrir o objeto antes de o navegador
		// terminar a resposta original.
		var xhrRepetirComNovoToken = function (xhr) {
			var vez = xhr.__c2fCsrfVez;
			var continuar = function (acao) {
				setTimeout(function () {
					if (xhr.__c2fCsrfVez !== vez) return;
					clearTimeout(xhr.__c2fCsrfPrazo);
					acao();
				}, 0);
			};

			// O `timeout` do objeto vale para cada envio; a espera pela renovação também não passa dele.
			if (xhr.timeout > 0) {
				xhr.__c2fCsrfPrazo = setTimeout(function () {
					if (xhr.__c2fCsrfVez === vez) xhrEncerrar(xhr, 'timeout');
				}, xhr.timeout);
			}

			tokenParaNovaTentativa(xhr.__c2fTokenUsado).then(function (novoToken) {
				continuar(function () {
					// Já repetiu e a sessão devolve o mesmo token: o 403 é definitivo.
					if (xhr.__c2fCsrfRepeticoes > 1 && novoToken === xhr.__c2fTokenUsado) return xhrLiberarFalha(xhr);
					xhrReenviar(xhr, novoToken);
				});
			}, function () {
				continuar(function () {
					xhrLiberarFalha(xhr);
				});
			});
		};

		XMLHttpRequest.prototype.abort = function () {
			if (this.__c2fCsrfSegurando) return xhrEncerrar(this, 'abort');
			return xhrAbortOriginal.apply(this, arguments);
		};

		XMLHttpRequest.prototype.send = function () {
			var xhr = this;
			try {
				xhr.__c2fCorpo = arguments[0];
				var idioma = idiomaDaRequisicao(String(xhr.__c2fUrl || ''), xhr.__c2fMetodo);
				if (idioma && !(xhr.__c2fCabecalhos && xhr.__c2fCabecalhos[IDIOMA_HEADER.toLowerCase()])) {
					xhrSetRequestHeaderOriginal.call(xhr, IDIOMA_HEADER, idioma);
				}
				var jaInformado = xhr.__c2fCabecalhos && xhr.__c2fCabecalhos[CSRF_HEADER.toLowerCase()];
				var token = csrfToken();
				if (token && !jaInformado && metodoMutavel(xhr.__c2fMetodo) && mesmaOrigem(String(xhr.__c2fUrl || ''))) {
					xhrSetRequestHeaderOriginal.call(xhr, CSRF_HEADER, token);
					if (xhr.__c2fCabecalhos) xhr.__c2fCabecalhos[CSRF_HEADER.toLowerCase()] = true;
					if (xhr.__c2fValores) xhr.__c2fValores.push([CSRF_HEADER, token]);
				}
				xhr.__c2fTokenUsado = '';
				(xhr.__c2fValores || []).forEach(function (par) {
					if (par[0].toLowerCase() === CSRF_HEADER.toLowerCase()) xhr.__c2fTokenUsado = String(par[1]);
				});

				if (!xhr.__c2fOuvinte401) {
					xhr.__c2fOuvinte401 = true;
					xhr.addEventListener('load', function () {
						if (xhr.status === 403) tratarFalhaAutenticacaoXhr(xhr);
						if (xhr.status !== 401) return;
						var destino = '';
						var marca = '';
						try {
							destino = xhr.getResponseHeader('X-Gestor-Auth-Redirect');
							marca = xhr.getResponseHeader(DISTRIBUIDO_CABECALHO);
						} catch (error) {
							// Cabeçalho inacessível (CORS): sem destino confiável.
						}
						if (tratarExpiracaoDistribuida(401, xhr.responseURL, marca, corpoJson(xhr.responseText), destino)) return;
						if (destino) redirecionarParaLogin(destino);
					});
				}
			} catch (error) {
				// Nunca impedir o envio por causa do token: o backend decide se aceita.
			}
			return xhrSendOriginal.apply(this, arguments);
		};

		if (typeof Proxy === 'function' && typeof Reflect === 'object') {
			window.XMLHttpRequest = new Proxy(XMLHttpRequest, {
				construct: function (Classe, argumentos, novo) {
					var xhr = Reflect.construct(Classe, argumentos, novo);
					xhrObservar(xhr);
					return xhr;
				}
			});
		}

		XMLHttpRequest.prototype.__c2fCsrf = true;
	}

	document.addEventListener('submit', function (event) {
		aplicarCsrfNoFormulario(event.target);
	}, true);

	// req-175: ao voltar para uma aba que ficou em segundo plano, o token é renovado ANTES do
	// primeiro clique. Limitado a uma consulta a cada 30 s e só depois de 30 s fora de vista. A
	// checagem proativa nunca redireciona para o login: se a sessão morreu, quem avisa é a próxima
	// ação do usuário — assim um formulário meio preenchido não some só porque a aba ganhou foco.
	var ocultoDesde = 0;

	function aoMudarVisibilidade() {
		if (document.visibilityState === 'hidden') {
			ocultoDesde = Date.now();
			return;
		}
		if (document.visibilityState !== 'visible' || !ocultoDesde) return;

		var agora = Date.now();
		var ausencia = agora - ocultoDesde;
		ocultoDesde = 0;

		if (ausencia < CSRF_INTERVALO_MINIMO || agora - ultimaRenovacaoCsrf < CSRF_INTERVALO_MINIMO) return;
		if (!csrfToken()) return;

		// Dentro de um iframe da mesma origem, a página hospedeira já faz essa checagem.
		try {
			if (window.parent && window.parent !== window && window.parent.gestorCsrf) return;
		} catch (error) {
			// Pai de outra origem: este frame cuida de si.
		}

		renovarCsrf({ redirecionar: false }).catch(function () {
			// Silencioso: a próxima requisição mutável tenta de novo e trata a sessão expirada.
		});
	}

	if (typeof document.addEventListener === 'function') {
		document.addEventListener('visibilitychange', aoMudarVisibilidade);
	}

	// req-111 (CR-001): o neutralizador de `fbq`/`dataLayer`/`gtag` do req-109 §4 foi REMOVIDO.
	// Nenhuma página do sistema bloqueia coletor de analytics — o problema original era o laço de
	// redirecionamento de cookie empurrando clientes sem cookie para `cookies-is-mandatory/`, e ele
	// foi resolvido no backend, na origem.

	// API pública mínima — usada pelo editor visual (iframe srcdoc) e testável isoladamente.
	window.gestorCsrf = {
		campo: CSRF_CAMPO,
		header: CSRF_HEADER,
		token: csrfToken,
		aplicarNoFormulario: aplicarCsrfNoFormulario,
		// req-175
		codigoErro: CSRF_ERRO_CODIGO,
		renovar: renovarCsrf,
		aplicarToken: aplicarNovoTokenCsrf,
		recuperarSessao: recuperarSessaoExpirada
	};

	// req-156: resolvedor de assets de terceiro para o JavaScript.
	//
	// O BATCH-146 tirou o gestor do CDN, mas varreu as tags montadas no PHP. As que o CLIENTE monta
	// — iframes de preview por `srcdoc`, Editbar e previews de widget — ficaram com host e versão
	// escritos à mão, paralelos ao registro: `unpkg.com` para o Tailwind Browser em seis arquivos,
	// `cdnjs` para jQuery e CodeMirror na Editbar. `gestor.assetsUrls` chega pronto do
	// `assets_externos_urls_js()`, que aplica a regra do registro: disco primeiro, CDN só como
	// fallback (DEC-122).
	//
	// A busca pela janela PAI existe pelo mesmo motivo do token de CSRF acima: um iframe `srcdoc`
	// herda a origem, mas não as variáveis da página hospedeira.
	function assetsUrlsMapa() {
		try {
			if (window.gestor && window.gestor.assetsUrls) return window.gestor.assetsUrls;
		} catch (error) {
			// gestor ausente nesta janela.
		}

		try {
			if (window.parent && window.parent !== window && window.parent.gestor && window.parent.gestor.assetsUrls) {
				return window.parent.gestor.assetsUrls;
			}
		} catch (error) {
			// origem distinta: nada a fazer.
		}

		return {};
	}

	// Devolve string vazia quando o registro não conhece o arquivo, em vez de um CDN embutido: uma
	// tag vazia falha de modo visível e rastreável, enquanto uma URL remota escrita aqui recriaria
	// em silêncio a dependência que este trabalho remove.
	function assetUrl(biblioteca, arquivo) {
		var mapa = assetsUrlsMapa();
		var lib = mapa[biblioteca] || {};
		var url = lib[arquivo];

		if (typeof url === 'string' && url !== '') return url;

		try { console.warn('gestorAssets: asset nao resolvido pelo registro: ' + biblioteca + '/' + arquivo); } catch (e) { }
		return '';
	}

	window.gestorAssets = {
		url: assetUrl,
		mapa: assetsUrlsMapa
	};

	// ===== req-214: menu lateral do painel com o módulo atual à vista.
	//
	// Vale para os dois layouts (Fomantic e Tailwind): o item do módulo da página fica marcado e o
	// menu rola até ele parar no meio da área visível. O servidor marca o item com
	// `aria-current="page"`; quando ele não marca (página de um módulo que não é o do item, menu de
	// projeto sem a marca), o item é achado pelo endereço: o `href` que for o prefixo mais longo do
	// caminho atual.
	// REQ-373: com aparência no <html> as cores saem dos papéis da lateral; sem ela, as utilities de sempre
	// (mesmo critério do menu montado em PHP).
	var MENU_REALCE = {
		fomantic: ['active'],
		tailwind: ['bg-slate-800', 'text-white'],
		aparencia: ['bg-[var(--c2fc-lateral-ativo)]', 'text-[var(--c2fc-lateral-ativo-texto)]']
	};

	function menuRealce(tipo) {
		var raiz = document.documentElement;
		return MENU_REALCE[tipo === 'tailwind' && raiz && raiz.hasAttribute('data-c2f-appearance') ? 'aparencia' : tipo];
	}

	function menuContextos() {
		var contextos = [];
		[['.menuComputerCont', 'fomantic'], ['#conn2flow-menu-principal', 'fomantic']].forEach(function (par) {
			var el = document.querySelector(par[0]);
			if (el) contextos.push({ rolagem: el, itens: el.querySelectorAll('a.item[href]'), tipo: par[1] });
		});
		var lateral = document.querySelector('[data-admin-sidebar]');
		if (lateral) {
			var nav = lateral.querySelector('nav') || lateral;
			contextos.push({ rolagem: nav, itens: lateral.querySelectorAll('a[data-menu-item][href]'), tipo: 'tailwind' });
		}
		return contextos;
	}

	function menuCaminho(href) {
		try {
			var url = new URL(href, window.location.href);
			if (url.origin !== window.location.origin) return null;
			return url.pathname.replace(/\/+$/, '') + '/';
		} catch (e) { return null; }
	}

	function menuItemAtual(itens) {
		var i;
		for (i = 0; i < itens.length; i++) {
			if (itens[i].getAttribute('aria-current') === 'page') return itens[i];
		}
		var atual = menuCaminho(window.location.href);
		var melhor = null;
		var tamanho = 0;
		for (i = 0; i < itens.length; i++) {
			var caminho = menuCaminho(itens[i].getAttribute('href'));
			// A raiz casaria com tudo: só vale um prefixo com pelo menos um segmento.
			if (!caminho || caminho === '/' || atual.indexOf(caminho) !== 0) continue;
			if (caminho.length > tamanho) { melhor = itens[i]; tamanho = caminho.length; }
		}
		return melhor;
	}

	function menuPosicionarAtual() {
		var posicionado = false;
		menuContextos().forEach(function (ctx) {
			var item = menuItemAtual(ctx.itens);
			if (!item) return;
			if (item.getAttribute('aria-current') !== 'page') {
				item.setAttribute('aria-current', 'page');
				menuRealce(ctx.tipo).forEach(function (classe) { item.classList.add(classe); });
			}
			var caixa = ctx.rolagem.getBoundingClientRect();
			if (!caixa.height) return;
			var alvo = item.getBoundingClientRect();
			var destino = ctx.rolagem.scrollTop + (alvo.top - caixa.top) - (caixa.height - alvo.height) / 2;
			ctx.rolagem.scrollTop = Math.max(0, Math.round(destino));
			posicionado = true;
		});
		window.gestorMenuAtualPosicionado = posicionado;
		return posicionado;
	}

	window.gestorMenuPosicionarAtual = menuPosicionarAtual;
	// O menu é um acréscimo: em documento sem a API usual (os dublês dos testes, por exemplo) o
	// resto do arquivo tem de carregar normalmente.
	if (typeof document.querySelector === 'function' && typeof document.addEventListener === 'function') {
		if (document.readyState === 'loading') {
			document.addEventListener('DOMContentLoaded', menuPosicionarAtual);
		} else {
			menuPosicionarAtual();
		}
		// Fontes e ícones mudam a altura dos itens depois do primeiro desenho.
		if (typeof window.addEventListener === 'function') window.addEventListener('load', menuPosicionarAtual);
	}

	// ===== Idioma do visitante (REQ-371)
	//
	// O servidor resolve o idioma nesta ordem: prefixo da URL, cookie `gestor.languageCookie`, padrão do
	// sistema (`gestor_config()` em gestor.php). Só um idioma ATIVO no cookie vale. O cookie é a
	// preferência do visitante: a detecção só o cria quando ele não existe.

	function idiomaCookieLer() {
		var nome = window.gestor && window.gestor.languageCookie;
		if (!nome) return '';
		try {
			var partes = String(document.cookie || '').split(';');
			for (var i = 0; i < partes.length; i++) {
				var parte = partes[i].replace(/^ +/, '');
				if (parte.indexOf(nome + '=') === 0) return parte.substring(nome.length + 1);
			}
		} catch (error) {
			// Cookies inacessíveis neste contexto.
		}
		return '';
	}

	// Grava e confirma por leitura: com cookies bloqueados, a gravação não falha, apenas não acontece.
	function idiomaCookieGravar(idioma) {
		var nome = window.gestor && window.gestor.languageCookie;
		if (!nome) return false;
		try {
			var validade = new Date(Date.now() + 30 * 24 * 60 * 60 * 1000).toUTCString();
			var seguro = window.location.protocol === 'https:' ? '; Secure' : '';
			document.cookie = nome + '=' + idioma + ';expires=' + validade + ';path=/;SameSite=Lax' + seguro;
		} catch (error) {
			return false;
		}
		return idiomaCookieLer() === idioma;
	}

	function idiomasAtivos() {
		var codigos = window.gestor && window.gestor.languages && window.gestor.languages.codigos;
		return Array.isArray(codigos) ? codigos.map(function (item) { return item.codigo; }) : [];
	}

	// A escolha manual vence a detecção. É necessária porque a URL do idioma padrão não tem prefixo: sem
	// ela, o cookie da detecção devolveria a página ao idioma do navegador. Com a detecção desligada, só
	// atualiza um cookie que já exista.
	function idiomaEscolhaGuardar(idioma) {
		var detecta = window.gestor && window.gestor.languages && window.gestor.languages.autoDetect;
		if (!detecta && !idiomaCookieLer()) return;
		if (idiomasAtivos().indexOf(idioma) !== -1) idiomaCookieGravar(idioma);
	}

	// Exato (pt-BR -> pt-br) e, na falta dele, o idioma base (es-MX -> es).
	function idiomaDoNavegador(ativos) {
		var idioma = String(navigator.language || navigator.userLanguage || '').toLowerCase();
		if (ativos.indexOf(idioma) !== -1) return idioma;
		var base = idioma.split('-')[0];
		return ativos.indexOf(base) !== -1 ? base : '';
	}

	function idiomaNaUrl(ativos) {
		var raiz = window.gestor.raizSemLang || '/';
		var caminho = window.location.pathname;
		if (caminho.indexOf(raiz) === 0) caminho = caminho.substring(raiz.length);
		return ativos.indexOf(caminho.toLowerCase().split('/')[0]) !== -1;
	}

	// Trava final contra laço: uma recarga automática por aba. Sem sessionStorage não há como garantir o
	// limite, então não recarrega. Não afeta a troca manual, que navega em vez de recarregar.
	function idiomaRecargaLiberada() {
		var chave = 'c2f-idioma-recarga:' + window.gestor.languageCookie;
		try {
			if (window.sessionStorage.getItem(chave)) return false;
			window.sessionStorage.setItem(chave, '1');
			return window.sessionStorage.getItem(chave) === '1';
		} catch (error) {
			return false;
		}
	}

	window.gestorIdiomaDetectar = function () {
		var ativos = idiomasAtivos();
		if (idiomaNaUrl(ativos)) return;
		if (ativos.indexOf(idiomaCookieLer()) !== -1) return;

		var idioma = idiomaDoNavegador(ativos);
		if (!idioma || idioma === window.gestor.language) return;
		if (idiomaCookieGravar(idioma) && idiomaRecargaLiberada()) window.location.reload();
	};
})();

$(document).ready(function () {
	// ===== Menu Principal do gestor.

	if ($('.menuComputerCont').length > 0) {
		// ===== Configurações do Menu
		var menuConfig = {
			defaultWidth: 250,
			minWidth: 200,
			maxWidth: 450,
			mobileBreakpoint: 1024, // Inclui tablets no comportamento mobile (sidebar overlay)
			storageKeys: {
				width: 'gestor-menu-width',
				closed: 'gestor-menu-closed',
				scroll: 'menuComputerContScroll',
				scrollMobile: 'menuMobileContScroll'
			}
		};

		// ===== Funções Auxiliares do Menu
		function isMobile() {
			return window.innerWidth <= menuConfig.mobileBreakpoint;
		}

		function getMenuState() {
			return {
				width: parseInt(localStorage.getItem(menuConfig.storageKeys.width)) || menuConfig.defaultWidth,
				closed: localStorage.getItem(menuConfig.storageKeys.closed) === 'true'
			};
		}

		function saveMenuState(state) {
			if (state.width !== undefined) {
				localStorage.setItem(menuConfig.storageKeys.width, state.width);
			}
			if (state.closed !== undefined) {
				localStorage.setItem(menuConfig.storageKeys.closed, state.closed);
			}
		}

		function setMenuWidth(width) {
			width = Math.max(menuConfig.minWidth, Math.min(menuConfig.maxWidth, width));
			$('.menuComputerCont').css('width', width + 'px');
			if (!isMobile()) {
				$('.paginaCont').css('margin-left', width + 'px');
			}
			return width;
		}

		function openMenu() {
			if (isMobile()) {
				// Mobile: usar comportamento de sidebar overlay
				$('body').addClass('menu-mobile-open');
			} else {
				// Desktop: comportamento padrão
				$('body').removeClass('menu-closed');
				var state = getMenuState();
				$('.paginaCont').css('margin-left', state.width + 'px');
				saveMenuState({ closed: false });
			}
		}

		function closeMenu() {
			if (isMobile()) {
				// Mobile: fechar sidebar overlay
				$('body').removeClass('menu-mobile-open');
			} else {
				// Desktop: comportamento padrão
				$('body').addClass('menu-closed');
				$('.paginaCont').css('margin-left', '0');
				saveMenuState({ closed: true });
			}
		}

		function toggleMenu() {
			if (isMobile()) {
				if ($('body').hasClass('menu-mobile-open')) {
					closeMenu();
				} else {
					openMenu();
				}
			} else {
				if ($('body').hasClass('menu-closed')) {
					openMenu();
				} else {
					closeMenu();
				}
			}
		}

		// ===== Inicialização do Menu (SEM animação)

		// Adicionar classe para desabilitar transições durante a inicialização
		$('body').addClass('menu-no-transition');

		var menuState = getMenuState();

		// Aplicar largura salva ao menu
		$('.menuComputerCont').css('width', menuState.width + 'px');

		// Aplicar estado aberto/fechado SEM animação
		if (isMobile()) {
			// Em mobile, sempre começa fechado (sidebar overlay)
			$('.paginaCont').css('margin-left', '0');
		} else {
			// Desktop: aplicar estado salvo
			if (menuState.closed) {
				$('body').addClass('menu-closed');
				$('.paginaCont').css('margin-left', '0');
			} else {
				$('.paginaCont').css('margin-left', menuState.width + 'px');
			}
		}

		// Remover classe após um pequeno delay para reabilitar transições
		requestAnimationFrame(function () {
			requestAnimationFrame(function () {
				$('body').removeClass('menu-no-transition');
			});
		});

		// ===== Event Listeners dos Botões

		// Botão Fechar Menu
		$('#menu-close-btn').on('click', function () {
			closeMenu();
		});

		// Botão Toggle (abrir menu quando fechado)
		$('#menu-toggle-btn').on('click', function () {
			openMenu();
		});

		// Overlay mobile (fechar menu ao clicar)
		$('.menu-mobile-overlay').on('click', function () {
			closeMenu();
		});

		// Botão Dashboard 3D
		$('#menu-dashboard3d-btn').on('click', function () {
			// Navegar para o dashboard 3D
			var dashboard3dUrl = (typeof gestor !== 'undefined' && gestor.raiz)
				? gestor.raiz + 'dashboard-3d/'
				: '/dashboard-3d/';

			// Adicionar parâmetro para ativar modo 3D
			window.location.href = dashboard3dUrl;
		});

		// ===== Listener de Resize da Janela
		var resizeTimeout;
		$(window).on('resize', function () {
			clearTimeout(resizeTimeout);
			resizeTimeout = setTimeout(function () {
				var state = getMenuState();

				if (isMobile()) {
					// Em mobile, fechar menu e garantir margin-left 0
					$('body').removeClass('menu-closed');
					$('.paginaCont').css('margin-left', '0');
				} else {
					// Em desktop, restaurar estado salvo
					$('body').removeClass('menu-mobile-open');
					if (state.closed) {
						$('body').addClass('menu-closed');
						$('.paginaCont').css('margin-left', '0');
					} else {
						$('.paginaCont').css('margin-left', state.width + 'px');
					}
				}
			}, 100);
		});

		// ===== Lógica de Redimensionamento do Menu (apenas desktop)
		var isResizing = false;
		var startX = 0;
		var startWidth = 0;

		$('#menu-resize-handle').on('mousedown', function (e) {
			e.preventDefault();
			isResizing = true;
			startX = e.clientX;
			startWidth = $('.menuComputerCont').width();
			$('body').addClass('menu-resizing');

			// Desabilitar transições durante o resize
			$('.menuComputerCont').css('transition', 'none');
			$('.paginaCont').css('transition', 'none');
		});

		$(document).on('mousemove', function (e) {
			if (!isResizing) return;

			var diff = e.clientX - startX;
			var newWidth = startWidth + diff;
			var finalWidth = setMenuWidth(newWidth);

			// Salvar largura em tempo real para feedback visual
			saveMenuState({ width: finalWidth });
		});

		$(document).on('mouseup', function () {
			if (isResizing) {
				isResizing = false;
				$('body').removeClass('menu-resizing');

				// Reabilitar transições
				$('.menuComputerCont').css('transition', '');
				$('.paginaCont').css('transition', '');

				// Salvar estado final
				var finalWidth = $('.menuComputerCont').width();
				saveMenuState({ width: finalWidth });
			}
		});

		// ===== Suporte a Touch para dispositivos móveis
		$('#menu-resize-handle').on('touchstart', function (e) {
			e.preventDefault();
			isResizing = true;
			startX = e.originalEvent.touches[0].clientX;
			startWidth = $('.menuComputerCont').width();
			$('body').addClass('menu-resizing');

			$('.menuComputerCont').css('transition', 'none');
			$('.paginaCont').css('transition', 'none');
		});

		$(document).on('touchmove', function (e) {
			if (!isResizing) return;

			var diff = e.originalEvent.touches[0].clientX - startX;
			var newWidth = startWidth + diff;
			var finalWidth = setMenuWidth(newWidth);
			saveMenuState({ width: finalWidth });
		});

		$(document).on('touchend', function () {
			if (isResizing) {
				isResizing = false;
				$('body').removeClass('menu-resizing');

				$('.menuComputerCont').css('transition', '');
				$('.paginaCont').css('transition', '');

				var finalWidth = $('.menuComputerCont').width();
				saveMenuState({ width: finalWidth });
			}
		});

		// ===== Atalho de Teclado (Ctrl/Cmd + B para toggle menu)
		$(document).on('keydown', function (e) {
			if ((e.ctrlKey || e.metaKey) && e.key === 'b') {
				e.preventDefault();
				toggleMenu();
			}
		});

		// ===== Double-click no handle para resetar largura padrão
		$('#menu-resize-handle').on('dblclick', function () {
			setMenuWidth(menuConfig.defaultWidth);
			saveMenuState({ width: menuConfig.defaultWidth });
		});

		// ===== Manter a posição do scroll dos dois menus de maneira persistente entre páginas.

		$('.menuComputerCont').on('scroll', function (e) {
			sessionStorage.setItem(menuConfig.storageKeys.scroll, $(this).scrollTop());
		});

		// req-214: com o módulo atual no menu, quem manda na posição é ele; a rolagem guardada só
		// vale em página que não é de nenhum item (o painel inicial, por exemplo).
		if (!window.gestorMenuAtualPosicionado && sessionStorage.getItem(menuConfig.storageKeys.scroll)) {
			$('.menuComputerCont').scrollTop(sessionStorage.getItem(menuConfig.storageKeys.scroll));
		}

		$('#conn2flow-menu-principal').on('scroll', function (e) {
			sessionStorage.setItem(menuConfig.storageKeys.scrollMobile, $(this).scrollTop());
		});

		if (!window.gestorMenuAtualPosicionado && sessionStorage.getItem(menuConfig.storageKeys.scrollMobile)) {
			$('#conn2flow-menu-principal').scrollTop(sessionStorage.getItem(menuConfig.storageKeys.scrollMobile));
		}
	}

	if ('languages' in gestor) {
		// ===== Widget de Seleção de Linguagem (Via Iframe)

		if (gestor.languages.widgetActive && Array.isArray(gestor.pageLanguages) && gestor.pageLanguages.length > 1 && (gestor.moduloId != 'dashboard' && gestor.moduloOpcao != 'dashboard-site-toolbar')) {
			// Criar Iframe para isolar o ambiente (Fomantic UI / jQuery)
			var iframeSrc = gestor.raiz + 'global/language-widget.html';
			var iframeId = 'gestor-language-iframe';

			var iframe = document.createElement('iframe');
			iframe.id = iframeId;
			iframe.src = iframeSrc;
			iframe.style.position = 'fixed';
			iframe.style.bottom = '20px';
			iframe.style.right = '20px';
			iframe.style.width = '0px'; // Começa invisível até carregar
			iframe.style.height = '0px';
			iframe.style.border = 'none';
			iframe.style.zIndex = '99999';
			iframe.style.overflow = 'hidden';
			iframe.style.colorScheme = 'light'; // O documento do widget é claro: com outro esquema o navegador pinta fundo opaco (REQ-400).
			iframe.allowTransparency = "true"; // Para navegadores antigos

			document.body.appendChild(iframe);

			// Escutar mensagens do Iframe
			window.addEventListener('message', function (event) {
				if (event.source !== iframe.contentWindow || event.origin !== window.location.origin) return;

				var data = event.data;
				if (!data) return;

				if (data.type === 'resize') {
					$('#' + iframeId).css({
						'width': data.width + 'px',
						'height': data.height + 'px'
					});
				}

				if (data.type === 'changeLang') {
					var lang = data.lang;
					if (lang != gestor.language) {
						var urlTraduzida = window.gestorUrlIdiomaPagina(lang);
						if (urlTraduzida) {
							window.location.assign(urlTraduzida);
							return;
						}
						// Redirecionar (Lógica Centralizada)
						var rootUrl = gestor.raizSemLang;
						var pathname = window.location.pathname;
						var relativePath = pathname;

						if (pathname.indexOf(rootUrl) === 0) {
							relativePath = pathname.substring(rootUrl.length);
						}

						// Verificar se o caminho relativo começa com a linguagem atual
						if (relativePath.startsWith(gestor.language + '/')) {
							relativePath = relativePath.substring(gestor.language.length + 1);
						}

						// Montar nova URL
						var newUrl = new URL(rootUrl + lang + '/' + relativePath + window.location.search + window.location.hash, window.location.origin);
						if (newUrl.searchParams.has('aparencia-emergencia')) newUrl.searchParams.delete('aparencia-emergencia');

						window.location.href = newUrl.href;
					}
				}
			});

			// Inicializar o Iframe quando carregar
			iframe.onload = function () {
				iframe.contentWindow.postMessage({
					type: 'init',
					config: gestor.languages,
					currentLang: gestor.language
				}, '*');
			};
		}

		// ===== Detecção Automática

		if (gestor.languages.autoDetect) window.gestorIdiomaDetectar();
	}

});
