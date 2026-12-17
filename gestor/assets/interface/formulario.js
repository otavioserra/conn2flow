$(document).ready(function () {

	function start() {
		// Marcador clássico (._forms-submissions-controller) + marcador padrão de widgets (.conn2flow-form).
		var formObj = $('form._forms-submissions-controller, form.conn2flow-form');
		if (formObj.length > 0) {
			var formStore = ('form' in gestor && gestor.form) ? gestor.form : null;

			function defaultFormAction() {
				var root = String((typeof gestor !== 'undefined' && gestor.raiz) ? gestor.raiz : '/');
				root = root.replace(/([^:])\/{2,}/g, '$1/');
				if (root.charAt(root.length - 1) !== '/') root += '/';
				return root + 'forms-submissions-process/';
			}

			function ensureFormInstanceId(form, formKey, index) {
				var instanceId = form.attr('data-form-instance-id');
				if (instanceId) return instanceId;

				var base = (formKey && String(formKey).trim() !== '') ? String(formKey).trim() : 'form';
				instanceId = base + '--instance-' + (index + 1);
				form.attr('data-form-instance-id', instanceId);
				return instanceId;
			}

			function resolveFormConfig(form, formStore) {
				function pickScalar(value, fallback) {
					if (Array.isArray(value)) {
						for (var i = 0; i < value.length; i++) {
							var picked = pickScalar(value[i], '');
							if (picked !== '') return picked;
						}
						return (typeof fallback === 'string') ? fallback : '';
					}

					if (value === null || typeof value === 'undefined') return (typeof fallback === 'string') ? fallback : '';
					if (typeof value === 'string') return value.trim();
					if (typeof value === 'number' || typeof value === 'boolean') return String(value);
					return (typeof fallback === 'string') ? fallback : '';
				}

				function toBool(value, fallback) {
					if (Array.isArray(value)) value = pickScalar(value, '');
					if (typeof value === 'boolean') return value;
					if (typeof value === 'number') return value !== 0;
					if (typeof value === 'string') {
						var v = value.trim().toLowerCase();
						if (v === 'true' || v === '1' || v === 'yes' || v === 'on') return true;
						if (v === 'false' || v === '0' || v === 'no' || v === 'off' || v === '') return false;
					}
					return !!fallback;
				}

				function normalizeFormConfig(data, fallbackFormKey) {
					if (!data || typeof data !== 'object') return data;
					var normalized = $.extend(true, {}, data);

					normalized.formId = pickScalar(normalized.formId, fallbackFormKey || '');
					normalized.formAction = pickScalar(normalized.formAction, defaultFormAction());
					normalized.ajaxOpcao = pickScalar(normalized.ajaxOpcao, 'forms-process');
					normalized.formStatus = pickScalar(normalized.formStatus, 'A');
					normalized.framework = pickScalar(normalized.framework, 'tailwindcss');
					normalized.serverTimestamp = parseFloat(pickScalar(normalized.serverTimestamp, '0')) || 0;
					normalized.blockWrapper = pickScalar(normalized.blockWrapper, '');
					normalized.googleRecaptchaActive = toBool(normalized.googleRecaptchaActive, false);
					normalized.googleRecaptchaSite = pickScalar(normalized.googleRecaptchaSite, '');
					normalized.googleRecaptchaAction = pickScalar(normalized.googleRecaptchaAction, 'submit');
					normalized.googleRecaptchaV2Active = toBool(normalized.googleRecaptchaV2Active, false);
					normalized.googleRecaptchaV2Site = pickScalar(normalized.googleRecaptchaV2Site, '');
					normalized.turnstileSiteKey = pickScalar(normalized.turnstileSiteKey, '');
					normalized.turnstileMode = pickScalar(normalized.turnstileMode, 'managed');

					if (normalized.ui && typeof normalized.ui === 'object') {
						if (normalized.ui.texts && typeof normalized.ui.texts === 'object') {
							Object.keys(normalized.ui.texts).forEach(function (k) {
								normalized.ui.texts[k] = pickScalar(normalized.ui.texts[k], '');
							});
						}
						if (normalized.ui.components && typeof normalized.ui.components === 'object') {
							Object.keys(normalized.ui.components).forEach(function (k) {
								normalized.ui.components[k] = pickScalar(normalized.ui.components[k], '');
							});
						}
					}

					return normalized;
				}

				var formKey = form.attr('data-form-id') || form.attr('id') || form.attr('name') || '';

				if (formKey && Object.prototype.hasOwnProperty.call(formStore, formKey) && typeof formStore[formKey] === 'object') {
					return { key: formKey, data: normalizeFormConfig(formStore[formKey], formKey) };
				}

				// Retrocompatibilidade: somente quando gestor.form já é uma config de formulário único.
				var looksLikeSingleFormConfig = !!(formStore && typeof formStore === 'object' && Array.isArray(formStore.fields) && formStore.ui);
				if (looksLikeSingleFormConfig) {
					return { key: formKey || formStore.formId || '', data: normalizeFormConfig(formStore, formKey || formStore.formId || '') };
				}

				return { key: formKey, data: null };
			}

			formObj.each(function (index) {
				var form = $(this);
				if (!formStore) return;

				// Resolve por data-form-id (mesmo formulário lógico) e separa por instância.
				var resolved = resolveFormConfig(form, formStore);
				var formKey = resolved.key;
				var data = resolved.data;

				if (!data || typeof data !== 'object') return;

				ensureFormInstanceId(form, formKey, index);

				// Verifica se há um blockWrapper (ex.: mensagem de bloqueio do backend)
				var blockWrapperHtml = (typeof data.blockWrapper === 'string') ? data.blockWrapper.trim() : '';
				if (blockWrapperHtml !== '') {
					// Substitui o conteúdo do formulário pelo wrapper de bloqueio
					form.html(blockWrapperHtml);
				} else {
					// Caso não haja bloqueio, inicializa o controlador normalmente
					initFormController(form, data);
				}
			});

			function initFormController(form, data) {
				if (form.data('c2fFormControllerReady')) return;
				form.data('c2fFormControllerReady', true);
				if (data.turnstileSiteKey) {
					var turnstileWidget = $('<div class="cf-turnstile" data-theme="auto"></div>');
					turnstileWidget.attr('data-sitekey', data.turnstileSiteKey);
					form.find('button[type="submit"]').first().before(turnstileWidget);
					var turnstileAttempts = 0;
					var turnstileWait = window.setInterval(function () {
						if (window.turnstile && typeof window.turnstile.render === 'function') {
							window.clearInterval(turnstileWait);
							if (!turnstileWidget.find('iframe').length) form.data('turnstileWidgetId', window.turnstile.render(turnstileWidget[0], { sitekey: data.turnstileSiteKey, theme: 'auto' }));
						} else if (++turnstileAttempts >= 50) window.clearInterval(turnstileWait);
					}, 100);
				}

				// Verificar se o formulário está ativo
				var normalizedFormStatus = (typeof data.formStatus === 'string')
					? data.formStatus.trim().toUpperCase()
					: '';
				if (normalizedFormStatus !== '' && normalizedFormStatus !== 'A') {
					form.find('input, textarea, select, button').prop('disabled', true);
					var formDisabledHtml = (data && data.ui && data.ui.components && typeof data.ui.components.formDisabled === 'string')
						? data.ui.components.formDisabled.trim()
						: '';
					if (formDisabledHtml !== '') {
						form.html(formDisabledHtml);
					}
					return;
				}

				data.fields.forEach(function (field) {
					var input = form.find('[name="' + field.name + '"]');
					if (input.length) {
						if (field.type === 'domain') {
							input.on('input change blur', function () {
								validateField($(this), field, data.prompts, data.framework, data);
							});
						} else if (isDocumentType(field.type)) {
							input.on('input compositionend', function (e) {
								var original = e.originalEvent || {};
								// Teclado Android/IME: reescrever o valor no meio da composição duplica o texto. A
								// máscara entra no compositionend; um `input` depois dele não encontra o que mudar.
								if (e.type === 'input' && original.isComposing) return;
								maskDocumentInput(this, field.type, original.inputType);
								// Durante a digitação só reavalia campo já marcado com erro; o resto espera o blur.
								if ($(this).hasClass('c2fc-campo-invalido')) validateField($(this), field, data.prompts, data.framework, data);
							}).on('change blur', function () {
								validateField($(this), field, data.prompts, data.framework, data);
							});
						}
						// apply maxlength (schema override or defaults: text/email=254, textarea=10000)
						var defaultMaxLength = field.max_length ? parseInt(field.max_length, 10) : (['text', 'email'].indexOf(field.type) !== -1 ? 254 : (field.type === 'textarea' ? 10000 : null));
						var existingMaxLength = input.attr('maxlength');
						var maxLength = existingMaxLength ? parseInt(existingMaxLength, 10) : defaultMaxLength;
						if (maxLength) {
							if (!existingMaxLength) input.attr('maxlength', maxLength);
							var counter = getCharCounter(input);
							if (!counter.length) {
								input.after('<div class="field-counter"><small class="char-counter">0 / ' + maxLength + '</small></div>');
								counter = getCharCounter(input);
							}
							// initial update and live update
							updateCharCounter(input, maxLength);
							input.on('input', function () { updateCharCounter($(this), maxLength); });
						}

					}
				});

				// ===== Melhoria progressiva (Progressive Enhancement)
				// Date picker Fomantic quando a biblioteca estiver disponível; caso contrário, mantém
				// o comportamento nativo do navegador para <input type="date">.
				if (typeof $.fn.calendar !== 'undefined') {
					form.find('.forms-date-picker').each(function () {
						var $inp = $(this);
						try {
							$inp.calendar({
								type: 'date',
								formatter: {
									date: function (date) {
										if (!date) return '';
										var y = date.getFullYear();
										var m = ('0' + (date.getMonth() + 1)).slice(-2);
										var d = ('0' + date.getDate()).slice(-2);
										return y + '-' + m + '-' + d;
									}
								}
							});
						} catch (e) { }
					});
				}

				// Dropdowns Fomantic interativos sobre selects marcados com .ui.dropdown; senão <select> nativo.
				if (typeof $.fn.dropdown !== 'undefined') {
					try { form.find('select.ui.dropdown').dropdown(); } catch (e) { }
				}

				// Alternador de visibilidade de senha (Vanilla, delegado, funciona em qualquer framework).
				form.on('click', '.forms-password-toggle', function (e) {
					e.preventDefault();
					var $toggle = $(this);
					var $wrapper = $(this).closest('.forms-password-wrapper');
					var $input = $wrapper.find('input').first();
					if (!$input.length) return;
					var showing = $input.attr('type') === 'password';
					$input.attr('type', showing ? 'text' : 'password');
					// `hidden` em vez de estilo inline; o `display:none` que os modelos trazem no ícone é removido.
					$toggle.find('.forms-password-icon-eye, .forms-password-icon-eye-slash').each(function () {
						this.style.removeProperty('display');
						this.toggleAttribute('hidden', $(this).hasClass('forms-password-icon-eye') ? showing : !showing);
					});
				});

				// Capturar botão clicado
				form.find('button[type="submit"], input[type="submit"]').on('click', function () {
					form.data('clickedButton', $(this));
					clearError(data, form);
				});

				// Validação geral no submit
				form.on('submit', function (e) {
					e.preventDefault();
					var clickedButton = form.data('clickedButton');
					if (validateAllFields(form, data.fields, data.prompts, data.framework, data)) {
						submitForm(form, data, clickedButton);
					}
				});

				// Máscara para telefone
				form.find('input[type="tel"]').on('input', function () {
					this.value = formatarTelefone(this.value);
				});
			}

			function formatarTelefone(value) {
				value = value.replace(/\D/g, '');

				if (value.length > 11) {
					value = value.slice(0, 11);
				}

				if (value.length <= 2) {
					return value ? '(' + value : '';
				}

				if (value.length <= 6) {
					return '(' + value.slice(0, 2) + ') ' + value.slice(2);
				}

				if (value.length <= 10) {
					return '(' + value.slice(0, 2) + ') ' + value.slice(2, 6) + '-' + value.slice(6);
				}

				return '(' + value.slice(0, 2) + ') ' + value.slice(2, 7) + '-' + value.slice(7);
			}

			function validateAllFields(form, fields, prompts, framework, data) {
				var allValid = true;
				fields.forEach(function (field) {
					var input = form.find('[name="' + field.name + '"]');
					if (input.length) {
						var isFieldValid = validateField(input, field, prompts, framework, data);
						if (!isFieldValid) {
							allValid = false;
						}
					}
				});
				return allValid;
			}

			function getUiText(data, key, fallback) {
				if (data && data.ui && data.ui.texts && typeof data.ui.texts[key] === 'string') return data.ui.texts[key];
				return (typeof fallback === 'string') ? fallback : '';
			}

			function getUiComponent(data, key, fallback) {
				if (data && data.ui && data.ui.components && typeof data.ui.components[key] === 'string') return data.ui.components[key];
				return (typeof fallback === 'string') ? fallback : '';
			}

			// Extrai diretivas de limite (min/max/step) das linhas do campo "Opções" de um campo.
			function parseFieldLimits(field) {
				var res = { min: null, max: null, step: null };
				var opts = field ? field.options : null;
				if (typeof opts === 'string') opts = opts.split(/\r\n|\r|\n/);
				if (!Array.isArray(opts)) return res;
				opts.forEach(function (line) {
					if (typeof line !== 'string') return;
					var m = line.match(/^\s*(min|max|step)\s*:\s*(.+?)\s*$/i);
					if (m) res[m[1].toLowerCase()] = m[2];
				});
				return res;
			}

			function pickPrompt(prompts, key, fallback) {
				if (prompts && typeof prompts[key] === 'string' && prompts[key].trim() !== '') return prompts[key];
				return fallback;
			}

			function fillPrompt(tpl, field, vars) {
				var out = String(tpl).split('#label#').join(field.label || field.name || '');
				if (vars) Object.keys(vars).forEach(function (k) { out = out.split('#' + k + '#').join(vars[k]); });
				return out;
			}

			function normalizeDomain(value) {
				return value.trim().replace(/^https?:\/\//i, '').replace(/\/+$/, '').trim().toLowerCase();
			}

			// REQ-367: documentos e CEP. As regras têm par em `bibliotecas/formulario.php`; os vetores
			// de teste são os mesmos nos dois lados (tests/Fixtures/req367-documentos.json).
			function isDocumentType(type) {
				return ['cpf', 'cnpj', 'cpf_cnpj', 'cep', 'dni_nie', 'ein'].indexOf(type) !== -1;
			}

			function cleanDocument(type, value) {
				var alphanumeric = ['cnpj', 'cpf_cnpj', 'dni_nie'].indexOf(type) !== -1;
				return String(value).replace(alphanumeric ? /[^A-Za-z0-9]+/g : /[^0-9]+/g, '').toUpperCase();
			}

			// `cpf_cnpj` vira `cnpj` com letra ou mais de 11 caracteres, senão `cpf`. Única regra para
			// máscara e validação.
			function resolveDocumentType(type, clean) {
				if (type !== 'cpf_cnpj') return type;
				return (clean.length > 11 || /[A-Z]/.test(clean)) ? 'cnpj' : 'cpf';
			}

			// Recebe o valor já limpo, completo ou parcial. Separador só entra quando há caractere depois
			// dele; assim o Backspace no fim nunca encontra pontuação sobrando.
			function formatDocument(type, clean) {
				type = resolveDocumentType(type, clean);
				var separators = {
					cpf: { 3: '.', 6: '.', 9: '-' },
					cnpj: { 2: '.', 5: '.', 8: '/', 12: '-' },
					cep: { 5: '-' },
					dni_nie: { 8: '-' },
					ein: { 2: '-' }
				}[type];
				return clean.split('').map(function (c, i) { return (separators[i] || '') + c; }).join('');
			}

			function normalizeDocument(type, value) {
				// Vazio é só espaço, controle ou caractere invisível, inclusive Unicode: mesma classe do PHP.
				if (/^[\x00-\x20\x7F-\xA0\xAD\u1680\u2000-\u200F\u2028\u2029\u202F\u205F\u2060\u3000\uFEFF]*$/.test(value)) return '';
				// Preenchido só com lixo continua preenchido: a validação recusa, não vira campo vazio.
				return formatDocument(type, cleanDocument(type, value)) || value;
			}

			// Dígito verificador módulo 11, pesos de 2 a maxWeight da direita para a esquerda. Código - 48:
			// o próprio algarismo nos dígitos e 17 a 42 nas letras do CNPJ alfanumérico.
			function documentCheckDigit(base, maxWeight) {
				var sum = 0;
				var weight = 2;
				for (var i = base.length - 1; i >= 0; i--) {
					sum += (base.charCodeAt(i) - 48) * weight;
					weight = weight === maxWeight ? 2 : weight + 1;
				}
				return sum % 11 < 2 ? 0 : 11 - (sum % 11);
			}

			function isValidDocument(type, value) {
				var clean = cleanDocument(type, value);
				var base;
				type = resolveDocumentType(type, clean);
				if (type === 'cpf') {
					if (!/^\d{11}$/.test(clean) || /^(\d)\1+$/.test(clean)) return false;
					base = clean.slice(0, 9);
					base += documentCheckDigit(base, 11);
					base += documentCheckDigit(base, 11);
					return base === clean;
				}
				if (type === 'cnpj') {
					if (!/^[A-Z0-9]{12}\d{2}$/.test(clean) || /^(\d)\1+$/.test(clean)) return false;
					base = clean.slice(0, 12);
					base += documentCheckDigit(base, 9);
					base += documentCheckDigit(base, 9);
					return base === clean;
				}
				if (type === 'cep') return /^\d{8}$/.test(clean) && clean !== '00000000';
				if (type === 'dni_nie') {
					if (!/^[0-9XYZ]\d{7}[A-Z]$/.test(clean)) return false;
					var number = clean.slice(0, 8).replace('X', '0').replace('Y', '1').replace('Z', '2');
					return 'TRWAGMYFPDXBNJZSQVHLCKE'.charAt(parseInt(number, 10) % 23) === clean.charAt(8);
				}
				// Prefixos de EIN que o IRS nunca atribuiu.
				if (type === 'ein') return /^\d{9}$/.test(clean) && !/^(0[0789]|1[789]|2[89]|49|69|7[089]|89|9[67])/.test(clean);
				return false;
			}

			// Máscara durante a digitação. O cursor acompanha a quantidade de caracteres úteis antes dele,
			// não a posição no texto, então edição no meio e Backspace sobre pontuação não o prendem.
			function maskDocumentInput(el, type, inputType) {
				var raw = el.value;
				var caret = typeof el.selectionStart === 'number' ? el.selectionStart : raw.length;
				var clean = cleanDocument(type, raw);
				var before = cleanDocument(type, raw.slice(0, caret)).length;
				var max = { cpf: 11, cnpj: 14, cpf_cnpj: 14, cep: 8, dni_nie: 9, ein: 9 }[type];
				var excess = clean.length - max;
				if (excess > 0) {
					// Campo cheio: descarta o que acabou de entrar, não o final que já estava digitado.
					if (before >= excess) {
						clean = clean.slice(0, before - excess) + clean.slice(before);
						before -= excess;
					}
					clean = clean.slice(0, max);
				}

				var masked = formatDocument(type, clean);
				if (masked === raw) return;
				var pos = 0;
				for (var seen = 0; pos < masked.length && seen < before; pos++) {
					if (/[A-Z0-9]/.test(masked.charAt(pos))) seen++;
				}
				// Delete sobre a pontuação: avança para depois dela, senão a tecla não sairia do lugar.
				if (inputType === 'deleteContentForward') {
					while (pos < masked.length && !/[A-Z0-9]/.test(masked.charAt(pos))) pos++;
				}
				el.value = masked;
				if (document.activeElement === el) el.setSelectionRange(pos, pos);
			}

			function validateField(input, field, prompts, framework, data) {
				var value = input.val().trim();
				if (field.type === 'domain') {
					value = normalizeDomain(input.val());
					if (input.val() !== value) input.val(value);
				} else if (isDocumentType(field.type)) {
					value = normalizeDocument(field.type, input.val());
					if (input.val() !== value) input.val(value);
				}
				var isValid = true;
				var errorMsg = '';
				var emptyPromptTpl = (prompts && typeof prompts.empty === 'string') ? prompts.empty : 'Campo #label# e obrigatorio.';
				var emailPromptTpl = (prompts && typeof prompts.email === 'string') ? prompts.email : 'Campo #label# precisa de um e-mail valido.';

				if (field.required && !value) {
					isValid = false;
					errorMsg = emptyPromptTpl.replace('#label#', field.label);
				} else if (field.type === 'email' && value && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value)) {
					isValid = false;
					errorMsg = emailPromptTpl.replace('#label#', field.label);
				} else if (value) {
					// Validações customizadas via campo "Opções" (limite de caracteres, valor numérico, faixa de data, URL).
					var limits = parseFieldLimits(field);
					if (field.type === 'text' || field.type === 'textarea') {
						var len = value.length;
						if (limits.min !== null && len < parseInt(limits.min, 10)) {
							isValid = false;
							errorMsg = fillPrompt(pickPrompt(prompts, 'minLength', 'O campo #label# deve ter pelo menos #min# caracteres.'), field, { min: parseInt(limits.min, 10) });
						} else if (limits.max !== null && len > parseInt(limits.max, 10)) {
							isValid = false;
							errorMsg = fillPrompt(pickPrompt(prompts, 'maxLength', 'O campo #label# deve ter no máximo #max# caracteres.'), field, { max: parseInt(limits.max, 10) });
						}
					} else if (field.type === 'number') {
						var num = parseFloat(value.replace(',', '.'));
						if (limits.min !== null && !isNaN(num) && num < parseFloat(limits.min)) {
							isValid = false;
							errorMsg = fillPrompt(pickPrompt(prompts, 'minValue', 'O campo #label# deve ter valor maior ou igual a #min#.'), field, { min: limits.min });
						} else if (limits.max !== null && !isNaN(num) && num > parseFloat(limits.max)) {
							isValid = false;
							errorMsg = fillPrompt(pickPrompt(prompts, 'maxValue', 'O campo #label# deve ter valor menor ou igual a #max#.'), field, { max: limits.max });
						}
					} else if (field.type === 'date') {
						if (limits.min !== null && value < limits.min) {
							isValid = false;
							errorMsg = fillPrompt(pickPrompt(prompts, 'minDate', 'O campo #label# deve ter data a partir de #min#.'), field, { min: limits.min });
						} else if (limits.max !== null && value > limits.max) {
							isValid = false;
							errorMsg = fillPrompt(pickPrompt(prompts, 'maxDate', 'O campo #label# deve ter data até #max#.'), field, { max: limits.max });
						}
					} else if (field.type === 'domain') {
						var domainRegex = /^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/i;
						if (value.length > 253 || !domainRegex.test(value)) {
							isValid = false;
							// REQ-130 (site): `prompt-domain` só existe no banco depois do manager:update-all;
							// sem ele o erro saía vazio e o campo era barrado sem explicação.
							var lang = String((typeof gestor !== 'undefined' && gestor.language) || document.documentElement.lang || '').toLowerCase();
							var domainFallback = (lang.indexOf('en') === 0)
								? 'The #label# field requires a valid domain (e.g. yourdomain.com).'
								: 'O campo #label# precisa de um domínio válido (ex: seudominio.com.br).';
							errorMsg = fillPrompt(pickPrompt(prompts, 'domain', domainFallback), field, null);
						}
					} else if (isDocumentType(field.type)) {
						if (!isValidDocument(field.type, value)) {
							isValid = false;
							// O texto vem das variáveis do módulo `forms`; sem ele, resta o rótulo do campo.
							errorMsg = fillPrompt(pickPrompt(prompts, field.type, '#label#'), field, null);
						}
					} else if (field.type === 'url') {
						if (!/^[a-z][a-z0-9+.-]*:\/\/.+/i.test(value)) {
							isValid = false;
							errorMsg = fillPrompt(pickPrompt(prompts, 'url', 'O campo #label# precisa de uma URL válida.'), field, null);
						}
					}
				}

				updateFieldUI(input, isValid, errorMsg, framework, data);
				return isValid;
			}

			function updateFieldUI(input, isValid, errorMsg, framework, data) {
				// Objeto jQuery vazio é truthy: `closest('.field') || parent()` nunca caía no pai, e nos
				// formulários Tailwind (sem `.field`) a mensagem era anexada a nada.
				var fieldContainer = input.closest('.field, .conn2flow-form-field');
				if (!fieldContainer.length) fieldContainer = input.parent();
				fieldContainer.find('.error-msg').remove(); // Remove erro anterior (toda mensagem leva as duas classes)

				// REQ-131 (site): só classes semânticas de estado. O visual delas vem do componente
				// `form-ui` (form-ui.css), que cada projeto pode substituir.
				if (!isValid) {
					var errorElementKey = (framework === 'fomantic-ui') ? 'errorElementFomantic' : 'errorElementTailwind';
					var errorElementTpl = getUiComponent(data, errorElementKey, '<small class="c2fc-campo-msg-erro error-msg">#message#</small>');
					var errorElementObj = $(errorElementTpl.replace('#message#', errorMsg));
					errorElementObj.addClass('c2fc-campo-msg-erro error-msg');
					fieldContainer.addClass('has-error');
					input.addClass('c2fc-campo-invalido').removeClass('success valid');
					if (framework === 'fomantic-ui') input.addClass('error');
					fieldContainer.append(errorElementObj);
				} else {
					fieldContainer.removeClass('has-error');
					input.removeClass('c2fc-campo-invalido error').addClass('success');
					if (framework === 'fomantic-ui') input.addClass('valid');
				}
			}

			function getCharCounter(input) {
				var $input = (input instanceof jQuery) ? input : $(input);
				var $container = $input.closest('.field, .conn2flow-form-field');
				if ($container.length) {
					var fromContainer = $container.find('.char-counter').first();
					if (fromContainer.length) return fromContainer;
				}

				var fromSibling = $input.siblings('.field-counter').find('.char-counter').first();
				if (fromSibling.length) return fromSibling;

				var fromNext = $input.nextAll('.field-counter').find('.char-counter').first();
				if (fromNext.length) return fromNext;

				var fromParent = $input.parent().find('.char-counter').first();
				if (fromParent.length) return fromParent;

				return $();
			}

			function updateCharCounter(input, maxLength) {
				var $input = (input instanceof jQuery) ? input : $(input);
				var val = $input.val() || '';
				var length = val.length;
				var counter = getCharCounter($input);
				if (counter.length) {
					counter.text(length + ' / ' + maxLength);
					counter.toggleClass('c2fc-contador-excedido', length > maxLength);
				}
			}

			function submitForm(form, data, clickedButton = null) {
				addDimmer(form, data); // Adicionar dimmer

				// Gerar fingerprint usando uma abordagem mais simples e confiável
				const generateFingerprint = () => {
					return new Promise((resolve) => {
						// Usar uma combinação de propriedades do navegador para criar um fingerprint simples
						const canvas = document.createElement('canvas');
						const ctx = canvas.getContext('2d');
						ctx.textBaseline = 'top';
						ctx.font = '14px Arial';
						ctx.fillText('Fingerprint', 2, 2);

						const fingerprint = [
							navigator.userAgent,
							navigator.language,
							screen.width + 'x' + screen.height,
							new Date().getTimezoneOffset(),
							!!window.sessionStorage,
							!!window.localStorage,
							!!window.indexedDB,
							canvas.toDataURL()
						].join('|');

						// Criar hash simples do fingerprint
						let hash = 0;
						for (let i = 0; i < fingerprint.length; i++) {
							const char = fingerprint.charCodeAt(i);
							hash = ((hash << 5) - hash) + char;
							hash = hash & hash; // Converter para 32 bits
						}

						resolve(Math.abs(hash).toString(36));
					});
				};

				// Tentar FingerprintJS primeiro, fallback para método simples
				const tryFingerprintJS = () => {
					return import('https://cdn.jsdelivr.net/npm/@fingerprintjs/fingerprintjs@4/dist/fp.min.js')
						.then(FingerprintJS => FingerprintJS.load())
						.then(fp => fp.get())
						.then(result => result.visitorId || result.requestId)
						.catch(() => generateFingerprint());
				};

				tryFingerprintJS().then(fingerprint => {
					performPreAjaxSubmit(form, data, fingerprint, clickedButton);
				}).catch(error => {
					// Fallback final - continuar sem fingerprint
					console.warn('All fingerprint methods failed, continuing without fingerprint:', error);

					performPreAjaxSubmit(form, data, null, clickedButton);
				});
			}

			function performPreAjaxSubmit(form, data, fingerprint = null, clickedButton = null) {
				if (fingerprint) {
					form.append('<input type="hidden" name="fingerprint" value="' + fingerprint + '">');
				}

				var serverTimestamp = (typeof data.serverTimestamp === 'number' && !isNaN(data.serverTimestamp)) ? data.serverTimestamp : 0;
				const currentTimestamp = serverTimestamp > 0 ? (serverTimestamp + (Date.now() / 1000 - serverTimestamp)) : (Date.now() / 1000);
				form.append('<input type="hidden" name="timestamp" value="' + currentTimestamp + '">');
				form.append('<input type="text" name="honeypot" value="" hidden tabindex="-1" autocomplete="off" aria-hidden="true">');

				// Sempre tentar v3 primeiro (se ativo e com site key valida)
				if (isRecaptchaV3Configured(data)) {
					var action = ('googleRecaptchaAction' in data && data.googleRecaptchaAction) ? data.googleRecaptchaAction : 'submit';
					var googleSiteKey = getRecaptchaSiteKey(data);

					// Carregar script do reCAPTCHA v3 dinamicamente se necessário
					if (typeof grecaptcha === 'undefined') {
						var script = document.createElement('script');
						script.src = 'https://www.google.com/recaptcha/api.js?render=' + googleSiteKey;
						script.async = true;
						script.defer = true;
						document.head.appendChild(script);
						script.onload = function () {
							executeRecaptchaV3(form, data, googleSiteKey, action, clickedButton);
						};
						script.onerror = function () {
							// Fallback se o script falhar - continuar sem reCAPTCHA
							console.warn('reCAPTCHA v3 script failed to load, continuing without reCAPTCHA');
							performAjaxSubmit(form, data, clickedButton);
						};
					} else {
						executeRecaptchaV3(form, data, googleSiteKey, action, clickedButton);
					}
				} else {
					performAjaxSubmit(form, data, clickedButton);
				}
			}

			function getRecaptchaSiteKey(data) {
				if (!data) return '';
				var key = (typeof data.googleRecaptchaSite === 'string') ? data.googleRecaptchaSite.trim() : '';
				return key;
			}

			function isRecaptchaV3Configured(data) {
				if (!data || !data.googleRecaptchaActive) return false;
				var key = getRecaptchaSiteKey(data);
				if (key === '') return false;
				// Chaves com placeholders ou apenas separadores não são válidas para render.
				if (/^[,\s]+$/.test(key)) return false;
				if (key.indexOf('#') !== -1 || key.indexOf('placeholder') !== -1) return false;
				return true;
			}

			function executeRecaptchaV3(form, data, googleSiteKey, action, clickedButton = null) {
				grecaptcha.ready(function () {
					grecaptcha.execute(googleSiteKey, { action: action }).then(function (token) {
						form.append('<input type="hidden" name="token" value="' + token + '">');
						form.append('<input type="hidden" name="action" value="' + action + '">');
						performAjaxSubmit(form, data, clickedButton);
					}).catch(function (error) {
						// Fallback se a execução falhar - continuar sem reCAPTCHA
						console.warn('reCAPTCHA v3 execution failed, continuing without reCAPTCHA:', error);
						performAjaxSubmit(form, data, clickedButton);
					});
				});
			}

			function addDimmer(form, data) {
				var dimmerKey = (data.framework === 'fomantic-ui') ? 'dimmerFomantic' : 'dimmerTailwind';
				var dimmerTpl = getUiComponent(data, dimmerKey, '');
				if (dimmerTpl === '') return;
				var loadingText = getUiText(data, 'loading', 'Carregando...');
				var dimmerHtml = dimmerTpl.replace('#loadingText#', loadingText);
				var dimmer = $(dimmerHtml);
				form.addClass('relative').append(dimmer);
				if (data.framework === 'fomantic-ui') {
					dimmer.find('.dimmer').addClass('active visible');
				} else {
					dimmer.addClass('active');
				}
			}

			function removeDimmer(form, data) {
				if (data.framework === 'fomantic-ui') {
					form.find('.component-dimmer-fomantic').remove();
				} else {
					form.find('.component-dimmer-tailwind').remove();
				}
			}

			function performAjaxSubmit(form, data, clickedButton = null) {
				const formData = new FormData(form[0]);
				var formId = (typeof data.formId === 'string' && data.formId.trim() !== '') ? data.formId.trim() : (form.attr('data-form-id') || '');
				var ajaxOpcao = (typeof data.ajaxOpcao === 'string' && data.ajaxOpcao.trim() !== '') ? data.ajaxOpcao.trim() : 'forms-process';
				var formAction = (typeof data.formAction === 'string' && data.formAction.trim() !== '') ? data.formAction.trim() : defaultFormAction();

				formData.append('ajax', '1');
				formData.append('ajaxOpcao', ajaxOpcao);
				formData.append('_formId', formId);

				$.ajax({
					url: formAction || form.attr('action') || defaultFormAction(),
					type: 'POST',
					data: formData,
					processData: false,
					contentType: false,
					timeout: 15000,
					success: function (response) {
						if (response.status === 'success') {
							if (advanceSequence(form, data, response)) return;
							window.location.href = gestor.raiz + response.redirect;
						} else if (response.status === 'require_v2' && 'googleRecaptchaV2Active' in data && data.googleRecaptchaV2Active) {
							removeDimmer(form, data);
							injectRecaptchaV2(form, data, clickedButton);
						} else {
							removeDimmer(form, data);
							if (data.turnstileSiteKey && window.turnstile && form.data('turnstileWidgetId')) window.turnstile.reset(form.data('turnstileWidgetId'));
							showError(response.message, data, clickedButton, form);
						}
					},
					error: function (xhr, status, error) {
						removeDimmer(form, data); // Remover dimmer
						if (data.turnstileSiteKey && window.turnstile && form.data('turnstileWidgetId')) window.turnstile.reset(form.data('turnstileWidgetId'));
						if (status === 'timeout') {
							showError(getUiText(data, 'timeoutError', 'Tempo limite excedido.'), data, clickedButton, form);
						} else {
							showError(getUiText(data, 'generalError', 'Erro ao enviar formulario.'), data, clickedButton, form);
						}
					}
				});
			}

			// REQ-349: etapa de sequência (widget forms com `sequence_group`). Mesma página: revela a
			// próxima etapa do grupo sem recarregar. Páginas encadeadas: segue para `next_url` levando o
			// token de continuidade (`c2f_seq`), que só vale na sessão deste visitante.
			// Retorna true quando assumiu a navegação (o redirect padrão não deve ocorrer).
			function advanceSequence(form, data, response) {
				var step = form.closest('.c2f-forms-step[data-c2f-sequence]');
				if (!step.length) return false;

				var group = String(step.attr('data-c2f-sequence') || '');
				var token = (response && typeof response.sequence_token === 'string') ? response.sequence_token : '';
				var nextStep = String(step.attr('data-c2f-next-step') || '');
				var nextUrl = String(step.attr('data-c2f-next-url') || '');

				$('.c2f-forms-step').filter(function () {
					return $(this).attr('data-c2f-sequence') === group;
				}).find('input[name="_c2f_sequence_token"]').val(token);

				if (nextStep !== '') {
					var next = $('.c2f-forms-step').filter(function () {
						return $(this).attr('data-c2f-sequence') === group && String($(this).attr('data-c2f-step')) === nextStep;
					}).first();
					if (next.length) {
						removeDimmer(form, data);
						step.attr('hidden', 'hidden').removeClass('c2f-forms-step-active');
						next.removeAttr('hidden').addClass('c2f-forms-step-active');
						// REQ-358 (par da Site REQ-254): sem pulo de rolagem entre etapas. Só rola quando o topo
						// da etapa nova saiu da área útil (acima do `scroll-margin-top` do cabeçalho fixo ou
						// abaixo da metade da janela), e o foco no primeiro campo não rola de novo
						// (`preventScroll`), o que cortava a rolagem suave com um salto.
						var el = next.get(0);
						if (el && typeof el.scrollIntoView === 'function' && typeof el.getBoundingClientRect === 'function') {
							var topo = el.getBoundingClientRect().top;
							var margem = 0;
							try { margem = parseFloat(window.getComputedStyle(el).scrollMarginTop) || 0; } catch (_e) { margem = 0; }
							var altura = window.innerHeight || (document.documentElement && document.documentElement.clientHeight) || 0;
							if (topo < margem || (altura && topo > altura / 2)) {
								try { el.scrollIntoView({ behavior: 'smooth', block: 'start' }); } catch (_e) { el.scrollIntoView(); }
							}
						}
						var campo = el && typeof el.querySelector === 'function' ? el.querySelector('input:not([type="hidden"]), select, textarea') : null;
						if (campo && typeof campo.focus === 'function') {
							try { campo.focus({ preventScroll: true }); } catch (_e) { campo.focus(); }
						}
						$(document).trigger('c2f:forms-sequence-step', [{ group: group, step: nextStep, token: token }]);
						return true;
					}
				}

				if (nextUrl !== '') {
					var sep = nextUrl.indexOf('?') === -1 ? '?' : '&';
					var dest = nextUrl + (token ? sep + 'c2f_seq=' + encodeURIComponent(token) : '');
					// Caminho relativo à raiz do site (o widget só aceita caminhos internos).
					if (dest.charAt(0) === '/') {
						var root = String(gestor.raiz || '/');
						dest = root.replace(/\/+$/, '') + dest;
					} else {
						dest = String(gestor.raiz || '/') + dest;
					}
					window.location.href = dest;
					return true;
				}

				return false;
			}

			function injectRecaptchaV2(form, data, clickedButton = null) {
				if (!form.find('.g-recaptcha').length) {
					// Carregar script do reCAPTCHA se necessário
					if (typeof grecaptcha === 'undefined') {
						var script = document.createElement('script');
						script.src = 'https://www.google.com/recaptcha/api.js';
						script.async = true;
						script.defer = true;
						document.head.appendChild(script);
						script.onload = function () {
							proceedWithRecaptchaV2(form, data, clickedButton);
						};
					} else {
						proceedWithRecaptchaV2(form, data, clickedButton);
					}
				}
			}

			function proceedWithRecaptchaV2(form, data, clickedButton = null) {
				// Mostrar mensagem para usuário completar v2
				showError(getUiText(data, 'requireV2Message', 'Confirme o captcha para continuar.'), data, clickedButton, form, true);

				var recaptchaHtml = getUiComponent(data, 'recaptchaV2', '');
				if (recaptchaHtml === '') return;
				var recaptchaDiv = $(recaptchaHtml);
				if (clickedButton && clickedButton.length) {
					clickedButton.before(recaptchaDiv);
				} else {
					form.append(recaptchaDiv);
				}
				grecaptcha.render(recaptchaDiv[0], {
					'sitekey': (typeof data.googleRecaptchaV2Site === 'string') ? data.googleRecaptchaV2Site : ''
				});
				// Re-bind submit para tentar novamente após v2
				form.off('submit').on('submit', function (e) {
					e.preventDefault();
					if (validateAllFields(form, data.fields, data.prompts, data.framework, data)) {
						performAjaxSubmit(form, data, clickedButton);
					}
				});
			}

			function showError(message, data, clickedButton = null, form, isRecaptchaV2 = false) {
				clearError(data, form);
				var errorMessageKey = (data.framework === 'fomantic-ui') ? 'errorMessageFomantic' : 'errorMessageTailwind';
				var errorMessageTpl = getUiComponent(data, errorMessageKey, '<div class="component-error-message-tailwind c2fc-form-msg-erro">#message#</div>');
				var errorMessage = errorMessageTpl.replace('#message#', message);
				var errorDiv = $(errorMessage).addClass('c2fc-form-msg-erro');

				// Espaço para o reCAPTCHA v2 (o visual da classe vem do `form-ui`).
				if (isRecaptchaV2) {
					errorDiv.addClass('c2fc-form-msg-erro-recaptcha');
				}

				if (clickedButton && clickedButton.length) {
					clickedButton.before(errorDiv);
				} else {
					form.prepend(errorDiv);
				}
			}

			function clearError(data, form) {
				if (data.framework === 'fomantic-ui') {
					form.find('.component-error-message-fomantic').remove();
				} else {
					form.find('.component-error-message-tailwind').remove();
				}
			}
		}
	}

	start();
});
