$(document).ready(function(){
	
	if($('#_gestor-interface-edit-dados').length > 0 || $('#_gestor-interface-insert-dados').length > 0){
		// req-224: na página Tailwind não há o interface.js legado, que definia este atraso de digitação.
		if(typeof $.input_delay_to_change !== 'function'){
			$.input_delay_to_change = function(p){
				clearTimeout(gestor.input_delay_timer);
				gestor.input_delay_timer = setTimeout(function(){
					$(p.trigger_selector).trigger(p.trigger_event, [p.value, gestor.input_delay_params]);
				}, gestor.input_delay_timeout || 400);
			};
		}

		// ===== Campo Nome
		
		function formatar_nome(nome,trim=true){
			if(trim) nome = nome.trim(); // Remover espaço do início e fim.
			nome = nome.replace(/\s{2,}/g,' '); // Remover a repetição de espaços para um único espaço.
			
			return nome;
		}
		
		$('input[name="nome"]').on('blur',function(e){
			var nome = $(this).val();
			
			if(nome.length > 0)$(this).val(formatar_nome(nome));
		});
		
		$('input[name="email"]').on('blur',function(e){
			var email = $(this).val();
			var usuario = $('input[name="usuario"]').val();
			
			if(usuario.length == 0)$('input[name="usuario"]').val(email);
		});
		
		$(document.body).on('keyup','input[name="nome"]',function(e){
			if(e.which == 9) return false;
			
			var value = $(this).val();
			
			gestor.input_delay_params = {
				obj:this
			};
			
			$.input_delay_to_change({
				trigger_selector:'#gestor-listener',
				trigger_event:'nome-change',
				value:value
			});
		});
		
		$(document.body).on('nome-change','#gestor-listener',function(e,value,p){
			if(!p) p = {};
			
			value = formatar_nome(value,false);
			$(p.obj).val(value);
			
			value = value.trim();
			
			var names = value.split(' ');
			
			var firstName = '';
			var middleName = '';
			var lastName = '';
			
			if(names.length > 2){
				for(var i=0;i<names.length;i++){
					if(i==0){
						firstName = names[i];
					} else if(i==names.length - 1){
						lastName = names[i];
					} else {
						middleName += (middleName.length > 0 ? ' ':'') + names[i];
					}
				}
			} else if(names.length > 1){
				firstName = names[0];
				lastName = names[1];
			} else {
				firstName = names[0];
			}
			
			// REQ-353: o nome digitado é texto, nunca marcação.
			$('.first-name').text(firstName);
			$('.middle-name').text(middleName);
			$('.last-name').text(lastName);
		});
		
	}

});

/**
 * REQ-376: conceder ou revogar o vínculo administrativo em Usuários › Editar.
 *
 * Quem decide é o servidor; aqui só se poupa o envio sem motivo ou sem senha. Os textos vêm da página. O token CSRF é
 * acrescentado pelo `global.js`, que envolve `window.fetch`.
 */
(function () {
	'use strict';

	function iniciar() {
		var bloco = document.querySelector('[data-admin-vinculo]');
		var dialogo = document.querySelector('[data-admin-vinculo-dialogo]');
		if (!bloco || !dialogo) return;

		var motivo = document.getElementById('admin-vinculo-motivo');
		var senha = document.getElementById('admin-vinculo-senha');
		var aviso = document.getElementById('admin-vinculo-mensagem');
		var confirmar = dialogo.querySelector('[data-admin-vinculo-confirmar]');
		var cancelar = dialogo.querySelector('[data-admin-vinculo-cancelar]');
		var origem = null;
		var enviando = false;
		var encerrada = false;

		function avisar(texto, campo) {
			aviso.textContent = texto || '';
			aviso.classList.toggle('hidden', !texto);
			[motivo, senha].forEach(function (item) { item.setAttribute('aria-invalid', item === campo ? 'true' : 'false'); });
			if (campo) campo.focus();
		}

		function ocupar(sim) {
			enviando = sim;
			dialogo.setAttribute('aria-busy', sim ? 'true' : 'false');
			confirmar.disabled = sim;
			cancelar.disabled = sim;
		}

		function abrir(botao) {
			origem = botao;
			document.getElementById('admin-vinculo-dialogo-titulo').textContent = botao.getAttribute('data-titulo');
			document.getElementById('admin-vinculo-dialogo-texto').textContent = botao.getAttribute('data-texto');
			confirmar.textContent = botao.getAttribute('data-confirmar');
			var revoga = botao.getAttribute('data-admin-vinculo-acao') === 'administracao-revogar';
			confirmar.classList.toggle('c2fc-botao-perigo', revoga);
			confirmar.classList.toggle('c2fc-botao-primario', !revoga);
			motivo.value = '';
			senha.value = '';
			avisar('');
			// Reabertura logo após fechar: ler o layout assenta o estado fechado e o foco não se perde (REQ-378).
			dialogo.getClientRects();
			if (typeof dialogo.showModal === 'function') dialogo.showModal(); else dialogo.setAttribute('open', '');
			motivo.focus();
		}

		function fechar() {
			if (typeof dialogo.close === 'function') dialogo.close(); else { dialogo.removeAttribute('open'); fechado(); }
		}

		// Botão, Esc ou fim da ação: a senha nunca fica na página.
		function fechado() {
			senha.value = '';
			if (encerrada) { window.location.href = ((window.gestor && window.gestor.raiz) || '/') + 'signin/'; return; }
			if (origem) origem.focus();
		}

		function enviar() {
			if (enviando) return;
			if (encerrada) { fechar(); return; }
			var texto = motivo.value.trim();
			if (Array.from(texto).length < 10) { avisar(dialogo.getAttribute('data-erro-motivo'), motivo); return; }
			if (senha.value === '') { avisar(dialogo.getAttribute('data-erro-senha'), senha); return; }

			var corpo = new URLSearchParams();
			corpo.set('ajax', 'sim');
			corpo.set('ajaxOpcao', origem.getAttribute('data-admin-vinculo-acao'));
			corpo.set('ajaxRegistroId', bloco.getAttribute('data-registro'));
			corpo.set('alvo', bloco.getAttribute('data-alvo'));
			corpo.set('motivo', texto);
			corpo.set('reautenticacao_senha', senha.value);
			avisar('');
			ocupar(true);

			window.fetch(window.location.href, {
				method: 'POST',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
				body: corpo.toString(),
				credentials: 'same-origin'
			}).then(function (resposta) {
				if (resposta.status === 401) { encerrada = true; fechar(); return null; }
				return resposta.json();
			}).then(function (json) {
				if (!json) return;
				if (json.status === 'success') { senha.value = ''; window.location.reload(); return; }

				ocupar(false);
				senha.value = '';
				avisar(json.message || dialogo.getAttribute('data-erro-geral'), json.code === 'MOTIVO_OBRIGATORIO' ? motivo : (/^REAUTH_(INVALID|REQUIRED)$/.test(json.code) ? senha : null));
				// O servidor já encerrou a sessão: a pessoa lê o motivo e, ao fechar, vai para a entrada.
				if (json.code === 'REAUTH_BLOCKED') { encerrada = true; confirmar.disabled = true; cancelar.focus(); }
			}).catch(function () {
				ocupar(false);
				senha.value = '';
				avisar(dialogo.getAttribute('data-erro-geral'));
			});
		}

		bloco.addEventListener('click', function (evento) {
			var botao = evento.target.closest('[data-admin-vinculo-acao]');
			if (botao) abrir(botao);
		});
		confirmar.addEventListener('click', enviar);
		cancelar.addEventListener('click', fechar);
		dialogo.addEventListener('close', fechado);
		dialogo.addEventListener('cancel', function (evento) { if (enviando) evento.preventDefault(); });
		// O diálogo está dentro do formulário do Gestor: Enter nos campos não pode enviá-lo.
		dialogo.addEventListener('keydown', function (evento) {
			if (evento.key !== 'Enter' || (evento.target !== motivo && evento.target !== senha)) return;
			evento.preventDefault();
			enviar();
		});
	}

	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', iniciar); else iniciar();
})();
