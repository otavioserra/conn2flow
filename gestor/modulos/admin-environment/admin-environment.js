$(document).ready(function () {

    var $captchaProvider = $('#captcha_provider');
    var $turnstileMode = $('#turnstile_mode');
    $captchaProvider.val($captchaProvider.attr('data-current') || 'none');
    $turnstileMode.val($turnstileMode.attr('data-current') || 'managed');
    function alternarCaptcha() {
        var provider = $captchaProvider.val();
        $('#google-recaptcha-section').toggleClass('hidden', provider !== 'google-recaptcha');
        $('#turnstile-section').toggleClass('hidden', provider !== 'cloudflare-turnstile');
    }
    $captchaProvider.on('change', alternarCaptcha);
    alternarCaptcha();

    var turnstileTestWidgetId = null;
    $('#btn-testar-turnstile').on('click', function () {
        var siteKey = $('#turnstile_site_key').val().trim();
        var secret = $('#turnstile_secret_key').val().trim();
        var widget = document.getElementById('turnstile-test-widget');
        if (!siteKey || !secret || !widget) return;
        if (turnstileTestWidgetId && window.turnstile) window.turnstile.remove(turnstileTestWidgetId);
        widget.innerHTML = '';
        function renderizar() {
            turnstileTestWidgetId = window.turnstile.render(widget, {
                sitekey: siteKey,
                callback: function (token) {
                    $.ajax({
                        url: window.location.href,
                        type: 'POST',
                        dataType: 'json',
                        data: { ajax: 'sim', ajaxOpcao: 'testar-turnstile', turnstile_token: token, turnstile_secret_key: secret },
                        success: function (result) {
                            showMessage(result.status === 'success' ? 'success' : 'error', result.message || '');
                        }
                    });
                }
            });
        }
        if (window.turnstile && typeof window.turnstile.render === 'function') renderizar();
        else {
            var script = document.createElement('script');
            script.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
            script.async = true;
            script.defer = true;
            script.onload = renderizar;
            document.head.appendChild(script);
        }
    });

    var tabActive = localStorage.getItem(gestor.moduloId + 'tabActive') || 'site';
    function selecionarAba(tabPath) {
        var $tab = $('.admin-environment-tab[data-tab="' + tabPath + '"]');
        if (!$tab.length) return;

        $('.admin-environment-tab').each(function () {
            // req-240: o estado ativo é da folha c2fc-aba, que lê aria-selected.
            $(this).attr('aria-selected', $(this).is($tab) ? 'true' : 'false');
        });
        $('.admin-environment-panel').each(function () {
            $(this).toggleClass('hidden', $(this).attr('data-tab') !== tabPath);
        });
        localStorage.setItem(gestor.moduloId + 'tabActive', tabPath);
    }

    $('.admin-environment-tab').on('click', function (evento) {
        evento.preventDefault();
        selecionarAba($(this).attr('data-tab'));
    });
    selecionarAba(tabActive);

    $('[data-oauth-copy]').on('click', async function () {
        var campo = document.getElementById(this.dataset.oauthCopy);
        var status = document.getElementById('oauth-guide-copy-status');
        status.textContent = '';
        try {
            await navigator.clipboard.writeText(campo.value);
            status.textContent = status.dataset.copied;
        } catch (erro) {
            campo.focus();
            campo.select();
            status.textContent = status.dataset.manual;
        }
    });

    // REQ-322: "Testar conexão" do Login Social. O status volta a "não testado" assim que a
    // credencial é editada ou o provedor desligado: o servidor faz o mesmo ao salvar.
    var oauthCampos = {
        google: ['#oauth_google_client_id', '#oauth_google_client_secret'],
        meta: ['#oauth_meta_app_id', '#oauth_meta_app_secret']
    };

    function oauthStatus(provider, testado, rotulo) {
        var $status = $('[data-oauth-test-status="' + provider + '"]');
        $status.attr('data-tested', testado ? 'true' : 'false');
        $status.text(rotulo || (testado ? $status.data('labelOk') : $status.data('labelPending')));
    }

    // Estado gravado no servidor: religar o provedor com as mesmas credenciais devolve o selo original,
    // como faz o salvamento (que só zera o teste quando o provedor sai desligado ou a credencial muda).
    var oauthGravado = {};
    function oauthCredenciais(provider) {
        return oauthCampos[provider].map(function (campo) { return $.trim($(campo).val() || ''); }).join('\n');
    }

    Object.keys(oauthCampos).forEach(function (provider) {
        oauthGravado[provider] = {
            testado: $('[data-oauth-test-status="' + provider + '"]').attr('data-tested') === 'true',
            credenciais: oauthCredenciais(provider)
        };
        $(oauthCampos[provider].join(',')).on('input', function () { oauthStatus(provider, false); });
        $('#auth_method_' + provider + '_active').on('change', function () {
            var gravado = oauthGravado[provider];
            oauthStatus(provider, this.checked && gravado.testado && gravado.credenciais === oauthCredenciais(provider));
        });
    });

    $('[data-oauth-test]').on('click', function () {
        var botao = this;
        var provider = botao.dataset.oauthTest;
        if (!oauthCampos[provider]) return;
        botao.disabled = true;
        $.ajax({
            type: 'POST',
            url: window.location.href,
            data: {
                ajax: 'sim',
                ajaxOpcao: 'testar-oauth',
                provider: provider,
                client_id: $.trim($(oauthCampos[provider][0]).val() || ''),
                client_secret: $.trim($(oauthCampos[provider][1]).val() || '')
            },
            dataType: 'json',
            success: function (dados) {
                var ok = dados && dados.status === 'success';
                if (ok) oauthGravado[provider] = { testado: true, credenciais: oauthCredenciais(provider) };
                oauthStatus(provider, ok, ok ? dados.label : null);
                showMessage(ok ? 'success' : 'error', (dados && dados.message) || botao.dataset.errorMessage);
            },
            error: function (txt) {
                if (txt.status === 401) {
                    window.open(gestor.raiz + (txt.responseJSON && txt.responseJSON.redirect ? txt.responseJSON.redirect : 'signin/'), '_self');
                    return;
                }
                oauthStatus(provider, false);
                showMessage('error', botao.dataset.errorMessage);
            },
            complete: function () {
                botao.disabled = false;
            }
        });
    });

    $('input[type="checkbox"]:not(.auth-api-profile):not(.language-active-option)').each(function () {
        $(this).val(this.checked ? 'true' : 'false');
    }).on('change', function () {
        var ativo = this.checked;
        var id = $(this).attr('id');
        $(this).val(ativo ? 'true' : 'false');

        if (id === 'usuario_recaptcha_active') {
            $('#recaptcha-v2-section').toggleClass('hidden', !ativo);
            if (!ativo) $('#usuario_recaptcha_v2_active').prop('checked', false).trigger('change');
        }
        if (id === 'auth_method_google_active') $('#auth-google-section').toggleClass('hidden', !ativo);
        if (id === 'auth_method_meta_active') $('#auth-meta-section').toggleClass('hidden', !ativo);
        if (id === 'testar-email-debug' && !ativo) $('.debug-logs').addClass('hidden');
    });

    var languageDefault = document.getElementById('language_default');
    var languageOptions = Array.from(document.querySelectorAll('#language-active-list .language-active-option'));

    function activeLanguages() {
        return languageOptions.filter(function (input) { return input.checked; });
    }

    if (languageDefault && languageOptions.length) {
        function protectDefault() {
            languageOptions.forEach(function (input) {
                var isDefault = input.value === languageDefault.value;
                if (isDefault) input.checked = true;
                input.disabled = isDefault;
                input.closest('label').querySelector('.language-default-badge').hidden = !isDefault;
            });
        }

        $('#language-active-list').on('change', '.language-active-option', function () {
            var current = languageDefault.value;
            protectDefault();
            var options = activeLanguages().map(function (input) {
                var option = document.createElement('option');
                option.value = input.value;
                option.textContent = input.dataset.languageLabel;
                return option;
            });
            languageDefault.replaceChildren.apply(languageDefault, options);
            languageDefault.value = current;
        });
        $(languageDefault).on('change', protectDefault);
        protectDefault();
    }

    // req-163: Acesso Restrito ao Site — autocomplete de perfis e badges removíveis.
    //
    // A lista autoritativa é o input oculto `#site_restricted_profiles` (ids separados por vírgula);
    // os badges são só a representação. O markup do badge espelha `admin_environment_perfil_badge()`.

    var $restritoBusca = $('#site_restricted_profiles_busca');
    var $restritoResultados = $('#site-restricted-profiles-resultados');
    var $restritoTags = $('#site-restricted-profiles-tags');
    var $restritoIds = $('#site_restricted_profiles');
    var restritoTimer = null;
    var restritoSequencia = 0;

    function restritoEscapar(texto) {
        return $('<div>').text(texto == null ? '' : String(texto)).html();
    }

    function restritoLista() {
        return String($restritoIds.val() || '').split(',').filter(function (id) { return /^[1-9][0-9]*$/.test(id); });
    }

    function restritoSincronizar() {
        var ids = $restritoTags.find('.site-restricted-profile').map(function () {
            return String($(this).attr('data-id'));
        }).get();
        $restritoIds.val(ids.join(','));
    }

    function restritoAdicionar(perfil) {
        if (!perfil || !/^[1-9][0-9]*$/.test(String(perfil.id))) return;
        if (restritoLista().indexOf(String(perfil.id)) !== -1) return;

        var nome = perfil.nome ? perfil.nome + ' ' : '';
        var acao = $restritoTags.attr('data-remove-label') + ' ' + nome + '#' + perfil.id;
        var $badge = $(
            '<span class="site-restricted-profile c2fc-rotulo c2fc-cor-blue flex-wrap gap-1" data-id="' + restritoEscapar(perfil.id) + '">'
            + restritoEscapar(nome) + '<span>#' + restritoEscapar(perfil.id) + '</span>'
            + '<a href="#" class="site-restricted-profile-remove c2fc-botao c2fc-botao-perigo-suave c2fc-botao-pequeno c2fc-botao-icone"><span aria-hidden="true">&times;</span></a>'
            + '</span>'
        );
        $badge.find('.site-restricted-profile-remove').attr('aria-label', acao);
        $restritoTags.append($badge);
        restritoSincronizar();
    }

    function restritoFecharResultados() {
        $restritoResultados.addClass('hidden').empty();
    }

    function restritoRenderizar(perfis) {
        var jaAdicionados = restritoLista();
        var disponiveis = (perfis || []).filter(function (perfil) {
            return jaAdicionados.indexOf(String(perfil.id)) === -1;
        });

        $restritoResultados.empty();

        if (!disponiveis.length) {
            $restritoResultados.append($('<div class="c2fc-nota">').text($restritoResultados.attr('data-sem-resultados')));
        } else {
            disponiveis.forEach(function (perfil) {
                $('<button type="button" class="site-restricted-profile-resultado c2fc-botao c2fc-botao-fantasma w-full flex-wrap text-left">')
                    .html(restritoEscapar(perfil.nome) + ' <small class="c2fc-campo-ajuda">' + restritoEscapar(perfil.slug) + ' #' + restritoEscapar(perfil.id) + '</small>')
                    .data('perfil', perfil)
                    .appendTo($restritoResultados);
            });
        }

        $restritoResultados.removeClass('hidden');
    }

    function restritoBuscar() {
        var sequencia = ++restritoSequencia;

        $.ajax({
            type: 'POST',
            url: window.location.href,
            data: {
                ajax: 'sim',
                ajaxOpcao: 'buscar-perfis',
                busca: $restritoBusca.val()
            },
            dataType: 'json',
            success: function (dados) {
                // Resposta de uma digitação anterior chegando depois da atual: descartar.
                if (sequencia !== restritoSequencia) return;
                if (dados && dados.status === 'Ok') {
                    restritoRenderizar(dados.data);
                } else {
                    restritoFecharResultados();
                }
            },
            error: function (txt) {
                if (txt.status === 401) {
                    window.open(gestor.raiz + (txt.responseJSON && txt.responseJSON.redirect ? txt.responseJSON.redirect : 'signin/'), '_self');
                    return;
                }
                console.log('ERROR AJAX - buscar-perfis - Dados:', txt);
                restritoFecharResultados();
            }
        });
    }

    $restritoBusca.on('input focus', function () {
        clearTimeout(restritoTimer);
        restritoTimer = setTimeout(restritoBuscar, 250);
    });

    $restritoBusca.on('keydown', function (evento) {
        if (evento.key === 'Escape') restritoFecharResultados();
        // Enter adiciona o primeiro resultado em vez de submeter o formulário.
        if (evento.key === 'Enter') {
            evento.preventDefault();
            var primeiro = $restritoResultados.find('.site-restricted-profile-resultado').first();
            if (primeiro.length) primeiro.trigger('click');
        }
    });

    // Mantenha o foco na busca no mouse e deixe o botão receber ativação por teclado.
    $restritoResultados.on('mousedown', '.site-restricted-profile-resultado', function (evento) {
        evento.preventDefault();
    }).on('click', '.site-restricted-profile-resultado', function () {
        restritoAdicionar($(this).data('perfil'));
        $restritoBusca.val('');
        restritoFecharResultados();
    });

    $restritoBusca.add($restritoResultados).on('focusout', function (evento) {
        if (!this.closest('.site-restricted-profiles-busca').contains(evento.relatedTarget)) {
            restritoFecharResultados();
        }
    });

    $restritoTags.on('click', '.site-restricted-profile-remove', function (evento) {
        evento.preventDefault();
        $(this).closest('.site-restricted-profile').remove();
        restritoSincronizar();
    });

    var domains = document.getElementById('site-domains');
    var parkedDomains = new Set();
    if (domains) {
        var installationDomains = new Set(domains.dataset.installation.split(',').filter(Boolean));
        parkedDomains = new Set(domains.dataset.parked.split(',').filter(Boolean));
        var domainList = domains.querySelector('[data-domain-list]');
        var domainTemplate = domains.querySelector('[data-domain-row]');
        var defaultDomain = domains.querySelector('input[type="radio"]');
        var domainInput = document.getElementById('site-domain-new');
        var domainMessage = document.getElementById('site-domain-message');

        function addDomainRow(domain, installation) {
            var row = domainTemplate.content.firstElementChild.cloneNode(true);
            var radio = row.querySelector('input');
            radio.value = domain;
            row.querySelector('[data-domain-name]').textContent = domain;
            if (installation) {
                row.querySelector('[data-domain-parked]').remove();
                row.querySelector('[data-domain-remove]').remove();
            } else {
                row.querySelector('[data-domain-installation]').remove();
                var remove = row.querySelector('[data-domain-remove]');
                remove.setAttribute('aria-label', remove.textContent.trim() + ' ' + domain);
                remove.addEventListener('click', function () {
                    if (radio.checked) defaultDomain.checked = true;
                    parkedDomains.delete(domain);
                    row.remove();
                    domainInput.focus();
                });
            }
            domainList.appendChild(row);
            return radio;
        }

        for (var domain of installationDomains) {
            var radio = addDomainRow(domain, true);
            if (domain === domains.dataset.primary) radio.checked = true;
        }
        for (var domain of parkedDomains) {
            var radio = addDomainRow(domain, false);
            if (domain === domains.dataset.primary) radio.checked = true;
        }

        function addParkedDomain() {
            var hostname = domainInput.value.replace(/^ +| +$/g, '').toLowerCase();
            if (!/[\x00-\x20\x7f*]/.test(hostname)) {
                hostname = hostname.replace(/^https?:\/\//, '').split(/[/?#]/, 1)[0]
                    .replace(/:[0-9]+$/, '').replace(/\.$/, '');
            }
            var valid = hostname.length <= 253 && hostname.split('.').every(function (label) {
                return /^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/.test(label);
            });
            var error = '';
            if (!valid) error = domains.dataset.invalid;
            else if (installationDomains.has(hostname) || parkedDomains.has(hostname)) error = domains.dataset.duplicate;
            domainMessage.textContent = error;
            domainInput.toggleAttribute('aria-invalid', Boolean(error));
            if (error) {
                domainInput.focus();
                return;
            }
            parkedDomains.add(hostname);
            addDomainRow(hostname, false);
            domainInput.value = '';
            domainInput.focus();
        }

        domains.querySelector('[data-domain-add]').addEventListener('click', addParkedDomain);
        domainInput.addEventListener('keydown', function (event) {
            if (event.key === 'Enter') {
                event.preventDefault();
                addParkedDomain();
            }
        });
    }

    // Botão Salvar
    $('#btn-salvar').click(function () {
        var data = {
            ajax: 'sim',
            ajaxOpcao: 'salvar',
            site_name: $('#site_name').val(),
            // req-132: limpeza do HTML entregue ao navegador (auto|on|off).
            html_sanitize: $('#html_sanitize').val(),
            html_sanitize_js: $('#html_sanitize_js').val(),
            // req-111 (CR-001): tokens adicionais de robô, complementares à lista embutida do core.
            crawler_tokens_extra_ativo: $('#crawler_tokens_extra_ativo').is(':checked') ? 'true' : 'false',
            crawler_tokens_extra: $('#crawler_tokens_extra').val(),
            // req-163: Acesso Restrito ao Site.
            site_restricted_access: $('#site_restricted_access').is(':checked') ? 'true' : 'false',
            site_restricted_profiles: $('#site_restricted_profiles').val(),
            usuario_recaptcha_active: $('#usuario_recaptcha_active').is(':checked') ? 'true' : 'false',
            captcha_provider: $captchaProvider.val(),
            turnstile_site_key: $('#turnstile_site_key').val(),
            turnstile_secret_key: $('#turnstile_secret_key').val(),
            turnstile_mode: $turnstileMode.val(),
            usuario_recaptcha_site: $('#usuario_recaptcha_site').val(),
            usuario_recaptcha_server: $('#usuario_recaptcha_server').val(),
            usuario_recaptcha_v2_active: $('#usuario_recaptcha_v2_active').is(':checked') ? 'true' : 'false',
            usuario_recaptcha_v2_site: $('#usuario_recaptcha_v2_site').val(),
            usuario_recaptcha_v2_server: $('#usuario_recaptcha_v2_server').val(),
            email_active: $('#email_active').is(':checked') ? 'true' : 'false',
            email_host: $('#email_host').val(),
            email_user: $('#email_user').val(),
            email_pass: $('#email_pass').val(),
            email_secure: $('#email_secure').val(),
            email_port: $('#email_port').val(),
            email_from: $('#email_from').val(),
            email_from_name: $('#email_from_name').val(),
            email_reply_to: $('#email_reply_to').val(),
            email_reply_to_name: $('#email_reply_to_name').val(),
            mail_redirect_to: $.trim($('#mail_redirect_to').val() || ''),
            language_default: languageDefault ? languageDefault.value : undefined,
            language_widget_active: $('#language_widget_active').is(':checked') ? 'true' : 'false',
            language_auto_detect: $('#language_auto_detect').is(':checked') ? 'true' : 'false',
            paypal_default: $('#paypal_default').val(),
            paypal_client_id: $('#paypal_client_id').val(),
            paypal_secret: $('#paypal_secret').val(),
            paypal_mode: $('#paypal_mode').val(),
            paypal_webhook_id: $('#paypal_webhook_id').val(),
            auth_method_password_active: $('#auth_method_password_active').is(':checked') ? 'true' : 'false',
            auth_method_google_active: $('#auth_method_google_active').is(':checked') ? 'true' : 'false',
            oauth_google_client_id: $('#oauth_google_client_id').val(),
            oauth_google_client_secret: $('#oauth_google_client_secret').val(),
            auth_method_meta_active: $('#auth_method_meta_active').is(':checked') ? 'true' : 'false',
            oauth_meta_app_id: $('#oauth_meta_app_id').val(),
            oauth_meta_app_secret: $('#oauth_meta_app_secret').val(),
            auth_method_email_active: $('#auth_method_email_active').is(':checked') ? 'true' : 'false',
            auth_2fa_required: $('#auth_2fa_required').is(':checked') ? 'true' : 'false',
            auth_2fa_method_app: $('#auth_2fa_method_app').is(':checked') ? 'true' : 'false',
            auth_2fa_method_email: $('#auth_2fa_method_email').is(':checked') ? 'true' : 'false',
            auth_jwt_rotation_days: $('#auth_jwt_rotation_days').val(),
            auth_jwt_grace_hours: $('#auth_jwt_grace_hours').val(),
            auth_api_allowed_profiles: $('.auth-api-profile:checked').map(function () { return $(this).val(); }).get().join(','),
            auth_api_method_password_active: $('#auth_api_method_password_active').is(':checked') ? 'true' : 'false',
            auth_api_method_email_active: $('#auth_api_method_email_active').is(':checked') ? 'true' : 'false',
            auth_api_2fa_required: $('#auth_api_2fa_required').is(':checked') ? 'true' : 'false',
            auth_api_2fa_method_app: $('#auth_api_2fa_method_app').is(':checked') ? 'true' : 'false',
            auth_api_2fa_method_email: $('#auth_api_2fa_method_email').is(':checked') ? 'true' : 'false'
        };
        if (languageOptions.length) {
            data.languages = activeLanguages().map(function (input) { return input.value; }).join(',');
        }
        if (domains) {
            data.site_primary_domain = domains.querySelector('input[name="site_primary_domain"]:checked').value;
            data.site_parked_domains = Array.from(parkedDomains).join(',');
        }
        // REQ-355 (BL-068/BL-046/BL-060): só envia o que a tela tem, para não gravar vazio por engano.
        Object.assign(data, extrasSalvar());

        var envAtual = $('#app-env').attr('data-current');
        if (data.app_env !== undefined && envAtual !== undefined && ehProducao(data.app_env) !== ehProducao(envAtual)) {
            var pergunta = $('#app-env').attr(ehProducao(data.app_env) ? 'data-confirm-to-production' : 'data-confirm-leave-production');
            confirmarAcao(pergunta, { perigo: true }).then(function (confirmado) {
                if (!confirmado) return;
                data.app_env_confirmado = 'true';
                enviarSalvar(data);
            });
            return;
        }
        enviarSalvar(data);
    });

    // REQ-355: produção pela mesma regra do servidor (comunicacao_redirecionamento_status, REQ-304).
    function ehProducao(ambiente) {
        return ['production', 'prod', 'producao'].indexOf(String(ambiente || '').toLowerCase()) !== -1;
    }

    // REQ-355: campos novos da aba Site e do card de redirecionamento.
    function extrasSalvar() {
        var extras = {};
        if ($('#site_noindex').length) {
            extras.site_noindex = $('#site_noindex').is(':checked') ? 'true' : 'false';
            var bloqueados = $('.site-noindex-domain:checked').map(function () { return $(this).attr('data-domain'); }).get();
            String($('#site_noindex_domains_extra').val() || '').split(/[\s,;]+/).forEach(function (host) {
                if (host) bloqueados.push(host);
            });
            extras.site_noindex_domains = bloqueados.join(',');
        }
        var logo = $('#site-logo ._gestor-widgetImage-file-caminho');
        if (logo.length) extras.site_logo = $.trim(logo.val() || '');
        // REQ-369: Logo Ícone e favicon, mesmo seletor do logo.
        var logoIcone = $('#site-logo-icon ._gestor-widgetImage-file-caminho');
        if (logoIcone.length) extras.site_logo_icon = $.trim(logoIcone.val() || '');
        var favicon = $('#site-favicon ._gestor-widgetImage-file-caminho');
        if (favicon.length) extras.site_favicon = $.trim(favicon.val() || '');
        if ($('#app_env').length) extras.app_env = $('#app_env').val();
        if ($('#mail_redirect_active').length) extras.mail_redirect_active = $('#mail_redirect_active').is(':checked') ? 'true' : 'false';
        return Object.assign(extras, temasMudancas());
    }

    // REQ-430: aba Temas. Só vai ao servidor o que mudou desde a carga ou o último salvamento.
    var $temasChaves = $('#form-temas input[type="checkbox"]');
    var $temasGrupos = $('#form-temas [data-tema-grupo]');

    function temasMudancas() {
        var mudancas = {};
        $temasChaves.each(function () {
            var valor = this.checked ? 'true' : 'false';
            if (valor !== this.getAttribute('data-tema-inicial')) mudancas[this.name] = valor;
        });
        $temasGrupos.each(function () {
            var marcado = this.querySelector('input[type="radio"]:checked');
            if (marcado && marcado.value !== this.getAttribute('data-tema-inicial')) mudancas[this.getAttribute('data-tema-grupo')] = marcado.value;
        });
        return mudancas;
    }

    // As notas acompanham os interruptores antes mesmo de salvar.
    function temasNotas() {
        var painel = $('#admin_appearance_enabled').is(':checked');
        $('#temas-acesso-nota, #temas-painel-desligado').toggleClass('hidden', painel);
        $('#temas-site-desligado').toggleClass('hidden', $('#site_theme_enabled').is(':checked'));
    }
    $temasChaves.on('change', temasNotas);

    function temasGravados(data) {
        $temasChaves.each(function () {
            if (data[this.name] === undefined) return;
            this.setAttribute('data-tema-inicial', data[this.name]);
            // Ligar pelo painel desfaz o desligamento gravado no banco.
            if (data[this.name] === 'true') $({ admin_appearance_enabled: '#temas-painel-banco', site_theme_enabled: '#temas-site-banco' }[this.name]).addClass('hidden');
        });
        $temasGrupos.each(function () {
            var valor = data[this.getAttribute('data-tema-grupo')];
            if (valor === undefined) return;
            this.setAttribute('data-tema-inicial', valor);
            $({ theme_admin_default: '#temas-painel-obsoleto', theme_site_default: '#temas-site-obsoleto' }[this.getAttribute('data-tema-grupo')]).addClass('hidden');
            this.querySelectorAll('[data-tema-cartao]').forEach(function (cartao) {
                cartao.querySelector('[data-tema-situacao]').classList.toggle('hidden', cartao.querySelector('input').value !== valor);
            });
        });
    }

    // REQ-355 (BL-060): atalho seguro do card de redirecionamento. Só marca a escolha; quem grava é o
    // Salvar, que pede a confirmação de saída de produção.
    $('#btn-app-env-staging').on('click', function () {
        var select = document.getElementById('app_env');
        if (!select) return;
        select.value = 'staging';
        select.dispatchEvent(new Event('change', { bubbles: true }));
        showMessage('success', $('#mail-redirect-box').attr('data-shortcut-done'));
    });

    function enviarSalvar(data) {
        $.ajax({
            type: 'POST',
            url: window.location.href,
            data: data,
            dataType: 'json',
            beforeSend: function () {
                $('#gestor-listener').trigger('carregar_abrir');
            },
            success: function (dados) {
                switch (dados.status) {
                    case 'success':
                        if (dados.oauthUrls) {
                            $('#oauth-guide-origin').val(dados.oauthUrls.origin);
                            $('#oauth-guide-google-uri, #oauth_google_redirect_uri').val(dados.oauthUrls.google);
                            $('#oauth-guide-meta-uri, #oauth_meta_redirect_uri').val(dados.oauthUrls.meta);
                            $('#oauth-meta-deletion-url').val(dados.oauthUrls.deletionUrl);
                            $('#oauth-meta-deletion-callback').val(dados.oauthUrls.deletionCallback);
                        }
                        temasGravados(data);
                        showMessage('success', dados.message);
                        break;
                    case 'error':
                        showMessage('error', dados.message);
                        break;
                    default:
                        console.log('ERROR - salvar - ' + dados.status);
                        showMessage('error', 'Erro desconhecido na resposta do servidor.');
                }

                $('#gestor-listener').trigger('carregar_fechar');
            },
            error: function (txt) {
                switch (txt.status) {
                    case 401: window.open(gestor.raiz + (txt.responseJSON.redirect ? txt.responseJSON.redirect : "signin/"), "_self"); break;
                    default:
                        console.log('ERROR AJAX - salvar - Dados:');
                        console.log(txt);
                        showMessage('error', 'Erro na comunicação com o servidor.');
                        $('#gestor-listener').trigger('carregar_fechar');
                }
            }
        });
    }

    // Botão Testar reCAPTCHA
    $('#btn-testar-recaptcha').click(function () {
        var siteKey = $('#usuario_recaptcha_site').val();
        var serverKey = $('#usuario_recaptcha_server').val();

        if (!siteKey || !serverKey) {
            showMessage('error', 'Preencha tanto a Site Key quanto a Server Key do reCAPTCHA.');
            return;
        }

        $(this).addClass('loading');

        // Verificar se a chave mudou e remover script antigo se necessário
        var currentScript = document.querySelector('script[src*="recaptcha/api.js"]');
        var currentSiteKey = currentScript ? currentScript.src.match(/render=([^&]+)/) : null;
        currentSiteKey = currentSiteKey ? currentSiteKey[1] : null;

        if (currentScript && currentSiteKey !== siteKey) {
            // Remover script antigo
            currentScript.remove();
            // Limpar grecaptcha da memória se possível
            if (typeof grecaptcha !== 'undefined') {
                delete window.grecaptcha;
            }
        }

        // Carregar o script do reCAPTCHA se ainda não foi carregado ou foi removido
        if (typeof grecaptcha === 'undefined') {
            var script = document.createElement('script');
            script.src = 'https://www.google.com/recaptcha/api.js?render=' + siteKey;
            script.onload = function () {
                executeRecaptcha();
            };
            script.onerror = function () {
                $('#btn-testar-recaptcha').removeClass('loading');
                showMessage('error', 'Erro ao carregar o script do reCAPTCHA.');
                $('#gestor-listener').trigger('carregar_fechar');
            };
            document.head.appendChild(script);
        } else {
            executeRecaptcha();
        }

        function executeRecaptcha() {
            try {
                grecaptcha.ready(function () {
                    // Adicionar timeout para o caso de falha
                    var timeoutId = setTimeout(function () {
                        $('#btn-testar-recaptcha').removeClass('loading');
                        showMessage('error', 'Timeout ao executar reCAPTCHA. Verifique se a Site Key é válida.');
                        $('#gestor-listener').trigger('carregar_fechar');
                    }, 3000); // 3 segundos timeout

                    grecaptcha.execute(siteKey, { action: 'submit' }).then(function (token) {
                        clearTimeout(timeoutId); // Cancelar timeout se sucesso

                        // Enviar token para o servidor
                        var data = {
                            ajax: 'sim',
                            ajaxOpcao: 'testar-recaptcha',
                            recaptcha_token: token,
                            server_key: serverKey
                        };

                        $.ajax({
                            type: 'POST',
                            url: window.location.href,
                            data: data,
                            dataType: 'json',
                            beforeSend: function () {
                                $('#gestor-listener').trigger('carregar_abrir');
                            },
                            success: function (dados) {
                                $('#btn-testar-recaptcha').removeClass('loading');

                                switch (dados.status) {
                                    case 'success':
                                        showMessage('success', dados.message);
                                        break;
                                    case 'error':
                                        showMessage('error', dados.message);
                                        break;
                                    default:
                                        console.log('ERROR - testar-recaptcha - ' + dados.status);
                                        showMessage('error', 'Erro desconhecido na resposta do servidor.');
                                }

                                $('#gestor-listener').trigger('carregar_fechar');
                            },
                            error: function (txt) {
                                $('#btn-testar-recaptcha').removeClass('loading');

                                switch (txt.status) {
                                    case 401: window.open(gestor.raiz + (txt.responseJSON.redirect ? txt.responseJSON.redirect : "signin/"), "_self"); break;
                                    default:
                                        console.log('ERROR AJAX - testar-recaptcha - Dados:');
                                        console.log(txt);
                                        showMessage('error', 'Erro na comunicação com o servidor.');
                                        $('#gestor-listener').trigger('carregar_fechar');
                                }
                            }
                        });
                    }).catch(function (error) {
                        clearTimeout(timeoutId); // Cancelar timeout se erro capturado

                        // Tratar erro do reCAPTCHA (chave inválida, etc.)
                        $('#btn-testar-recaptcha').removeClass('loading');
                        console.log('ERROR reCAPTCHA execute:', error);

                        if (error.message && error.message.includes('Invalid site key')) {
                            showMessage('error', 'Site Key do reCAPTCHA é inválida.');
                        } else {
                            showMessage('error', 'Erro ao executar reCAPTCHA: ' + error.message);
                        }

                        $('#gestor-listener').trigger('carregar_fechar');
                    });
                });
            } catch (globalError) {
                // Capturar qualquer erro global que possa escapar
                $('#btn-testar-recaptcha').removeClass('loading');
                console.log('ERROR global reCAPTCHA:', globalError);
                showMessage('error', 'Erro crítico no reCAPTCHA. Verifique as chaves configuradas.');
                $('#gestor-listener').trigger('carregar_fechar');
            }
        }
    });

    // Botão Testar reCAPTCHA V2
    $('#btn-testar-recaptcha-v2').click(function () {
        var siteKey = $('#usuario_recaptcha_v2_site').val();
        var serverKey = $('#usuario_recaptcha_v2_server').val();

        if (!siteKey || !serverKey) {
            showMessage('error', 'Preencha tanto a Site Key quanto a Server Key do reCAPTCHA V2.');
            return;
        }

        $(this).addClass('loading');

        // Mostrar container do widget V2
        $('#recaptcha-v2-container-wrapper').removeClass('hidden');
        $('#recaptcha-v2-widget').empty();

        // Remover scripts antigos do reCAPTCHA (V3 ou V2 anteriores)
        var currentScripts = document.querySelectorAll('script[src*="recaptcha/api.js"]');
        currentScripts.forEach(function (s) { s.remove(); });

        // Limpar grecaptcha da memória
        if (typeof grecaptcha !== 'undefined') {
            delete window.grecaptcha;
        }

        // Remover iframes e badges antigos do reCAPTCHA
        document.querySelectorAll('.grecaptcha-badge').forEach(function (el) { el.remove(); });
        document.querySelectorAll('iframe[src*="recaptcha"]').forEach(function (el) { el.remove(); });

        // Definir callback global para onload do V2
        window.onRecaptchaV2Load = function () {
            try {
                grecaptcha.render('recaptcha-v2-widget', {
                    'sitekey': siteKey,
                    'callback': function (token) {
                        // Token recebido - enviar para o servidor
                        var data = {
                            ajax: 'sim',
                            ajaxOpcao: 'testar-recaptcha-v2',
                            recaptcha_token: token,
                            server_key: serverKey
                        };

                        $.ajax({
                            type: 'POST',
                            url: window.location.href,
                            data: data,
                            dataType: 'json',
                            beforeSend: function () {
                                $('#gestor-listener').trigger('carregar_abrir');
                            },
                            success: function (dados) {
                                $('#btn-testar-recaptcha-v2').removeClass('loading');

                                switch (dados.status) {
                                    case 'success':
                                        showMessage('success', dados.message);
                                        break;
                                    case 'error':
                                        showMessage('error', dados.message);
                                        break;
                                    default:
                                        console.log('ERROR - testar-recaptcha-v2 - ' + dados.status);
                                        showMessage('error', 'Erro desconhecido na resposta do servidor.');
                                }

                                // Ocultar widget após o teste
                                $('#recaptcha-v2-container-wrapper').addClass('hidden');
                                $('#gestor-listener').trigger('carregar_fechar');
                            },
                            error: function (txt) {
                                $('#btn-testar-recaptcha-v2').removeClass('loading');

                                switch (txt.status) {
                                    case 401: window.open(gestor.raiz + (txt.responseJSON.redirect ? txt.responseJSON.redirect : "signin/"), "_self"); break;
                                    default:
                                        console.log('ERROR AJAX - testar-recaptcha-v2 - Dados:');
                                        console.log(txt);
                                        showMessage('error', 'Erro na comunicação com o servidor.');
                                        $('#gestor-listener').trigger('carregar_fechar');
                                }
                            }
                        });
                    },
                    'expired-callback': function () {
                        showMessage('error', 'reCAPTCHA V2 expirou. Clique novamente em Testar.');
                        $('#btn-testar-recaptcha-v2').removeClass('loading');
                        $('#recaptcha-v2-container-wrapper').addClass('hidden');
                    },
                    'error-callback': function () {
                        showMessage('error', 'Erro no reCAPTCHA V2. Verifique sua conexão.');
                        $('#btn-testar-recaptcha-v2').removeClass('loading');
                        $('#recaptcha-v2-container-wrapper').addClass('hidden');
                    }
                });

                $('#btn-testar-recaptcha-v2').removeClass('loading');
            } catch (e) {
                console.log('ERROR reCAPTCHA V2 render:', e);
                showMessage('error', 'Erro ao renderizar reCAPTCHA V2. Verifique a Site Key.');
                $('#btn-testar-recaptcha-v2').removeClass('loading');
                $('#recaptcha-v2-container-wrapper').addClass('hidden');
            }
        };

        // Carregar script do reCAPTCHA V2 com render=explicit
        var script = document.createElement('script');
        script.src = 'https://www.google.com/recaptcha/api.js?onload=onRecaptchaV2Load&render=explicit';
        script.async = true;
        script.defer = true;
        script.onerror = function () {
            $('#btn-testar-recaptcha-v2').removeClass('loading');
            showMessage('error', 'Erro ao carregar o script do reCAPTCHA V2.');
            $('#recaptcha-v2-container-wrapper').addClass('hidden');
        };
        document.head.appendChild(script);
    });

    // Botão Testar Email
    $('#btn-testar-email').click(function () {
        var data = {
            ajax: 'sim',
            ajaxOpcao: 'testar-email',
            email_debug: $('#testar-email-debug').is(':checked') ? 'true' : 'false',
            email_host: $('#email_host').val(),
            email_user: $('#email_user').val(),
            email_pass: $('#email_pass').val(),
            email_secure: $('#email_secure').val(),
            email_port: $('#email_port').val(),
            email_from: $('#email_from').val(),
            email_from_name: $('#email_from_name').val(),
            email_reply_to: $('#email_reply_to').val(),
            email_reply_to_name: $('#email_reply_to_name').val()
        };

        $(this).addClass('loading');

        $.ajax({
            type: 'POST',
            url: window.location.href,
            data: data,
            dataType: 'json',
            beforeSend: function () {
                $('#gestor-listener').trigger('carregar_abrir');
            },
            success: function (dados) {
                $('#btn-testar-email').removeClass('loading');

                switch (dados.status) {
                    case 'success':
                        showMessage('success', dados.message);
                        break;
                    case 'error':
                        showMessage('error', dados.message);
                        break;
                    default:
                        console.log('ERROR - testar-email - ' + dados.status);
                        showMessage('error', 'Erro desconhecido na resposta do servidor.');
                }

                $('#gestor-listener').trigger('carregar_fechar');
            },
            error: function (txt) {
                $('#btn-testar-email').removeClass('loading');

                switch (txt.status) {
                    case 401: window.open(gestor.raiz + (txt.responseJSON.redirect ? txt.responseJSON.redirect : "signin/"), "_self"); break;
                    default:
                        if ($('#testar-email-debug').is(':checked')) {
                            $('.debug-logs').removeClass('hidden');
                            $('.debug-logs-output').text(txt.responseText);
                        } else {
                            console.log('ERROR AJAX - testar-email - Dados:');
                            console.log(txt);
                            showMessage('error', 'Erro na comunicação com o servidor.');
                            $('#gestor-listener').trigger('carregar_fechar');
                        }
                }
            }
        });
    });

    // Toggle PayPal integration mode
    $('#paypal_default').on('change', function () {
        var mode = $(this).val();
        if (mode === 'gateway') {
            $('#paypal-padrao-section').addClass('hidden');
        } else {
            $('#paypal-padrao-section').removeClass('hidden');
        }
    });

    // Botão Testar PayPal
    $('#btn-testar-paypal').click(function () {
        var clientId = $('#paypal_client_id').val();
        var secret = $('#paypal_secret').val();
        var mode = $('#paypal_mode').val();
        var webhookId = $('#paypal_webhook_id').val();

        $(this).addClass('loading');

        var data = {
            ajax: 'sim',
            ajaxOpcao: 'testar-paypal',
            paypal_client_id: clientId,
            paypal_secret: secret,
            paypal_mode: mode,
            paypal_webhook_id: webhookId
        };

        $.ajax({
            type: 'POST',
            url: window.location.href,
            data: data,
            dataType: 'json',
            beforeSend: function () {
                $('#gestor-listener').trigger('carregar_abrir');
            },
            success: function (dados) {
                $('#btn-testar-paypal').removeClass('loading');

                switch (dados.status) {
                    case 'success':
                        showMessage('success', dados.message);
                        break;
                    case 'error':
                        showMessage('error', dados.message);
                        break;
                    default:
                        console.log('ERROR - testar-paypal - ' + dados.status);
                        showMessage('error', 'Erro desconhecido na resposta do servidor.');
                }

                $('#gestor-listener').trigger('carregar_fechar');
            },
            error: function (txt) {
                $('#btn-testar-paypal').removeClass('loading');

                switch (txt.status) {
                    case 401: window.open(gestor.raiz + (txt.responseJSON.redirect ? txt.responseJSON.redirect : "signin/"), "_self"); break;
                    default:
                        console.log('ERROR AJAX - testar-paypal - Dados:');
                        console.log(txt);
                        showMessage('error', 'Erro na comunicação com o servidor.');
                        $('#gestor-listener').trigger('carregar_fechar');
                }
            }
        });
    });

    // Botão Rotacionar Chaves JWT
    $('#btn-rotacionar-jwt').click(function () {
        var $btn = $(this);
        $btn.addClass('loading');

        $.ajax({
            type: 'POST',
            url: window.location.href,
            data: {
                ajax: 'sim',
                ajaxOpcao: 'rotacionar-jwt'
            },
            dataType: 'json',
            beforeSend: function () {
                $('#gestor-listener').trigger('carregar_abrir');
            },
            success: function (dados) {
                $btn.removeClass('loading');

                switch (dados.status) {
                    case 'success':
                        showMessage('success', dados.message);
                        break;
                    case 'error':
                        showMessage('error', dados.message);
                        break;
                    default:
                        console.log('ERROR - rotacionar-jwt - ' + dados.status);
                        showMessage('error', 'Erro desconhecido na resposta do servidor.');
                }

                $('#gestor-listener').trigger('carregar_fechar');
            },
            error: function (txt) {
                $btn.removeClass('loading');

                switch (txt.status) {
                    case 401: window.open(gestor.raiz + (txt.responseJSON.redirect ? txt.responseJSON.redirect : "signin/"), "_self"); break;
                    default:
                        console.log('ERROR AJAX - rotacionar-jwt - Dados:');
                        console.log(txt);
                        showMessage('error', 'Erro na comunicação com o servidor.');
                        $('#gestor-listener').trigger('carregar_fechar');
                }
            }
        });
    });

    // req-274: passe de navegador confiável do site restrito (autorizar, revogar este, revogar todos).
    function navegadorPasse(opcao, $btn) {
        $btn.addClass('loading');

        $.ajax({
            type: 'POST',
            url: window.location.href,
            data: {
                ajax: 'sim',
                ajaxOpcao: opcao
            },
            dataType: 'json',
            beforeSend: function () {
                $('#gestor-listener').trigger('carregar_abrir');
            },
            success: function (dados) {
                $btn.removeClass('loading');

                if (dados.status === 'success') {
                    $('#site-restricted-bypass').attr('data-state', dados.state);
                    $('#site-restricted-bypass-status').text(dados.state_text);
                    showMessage('success', dados.message);
                } else {
                    showMessage('error', dados.message);
                }

                $('#gestor-listener').trigger('carregar_fechar');
            },
            error: function (txt) {
                $btn.removeClass('loading');

                if (txt.status === 401) {
                    window.open(gestor.raiz + (txt.responseJSON && txt.responseJSON.redirect ? txt.responseJSON.redirect : 'signin/'), '_self');
                    return;
                }

                console.log('ERROR AJAX - ' + opcao + ' - Dados:');
                console.log(txt);
                $('#gestor-listener').trigger('carregar_fechar');
            }
        });
    }

    $('#btn-navegador-autorizar').click(function () {
        navegadorPasse('navegador-autorizar', $(this));
    });

    $('#btn-navegador-revogar').click(function () {
        navegadorPasse('navegador-revogar', $(this));
    });

    // REQ-300 (BL-049): diálogo da UI 3.0; `confirm()` nativo só se os controles faltarem.
    // REQ-355: função única, usada também pela troca de APP_ENV.
    function confirmarAcao(pergunta, opcoes) {
        return window.c2fControles && window.c2fControles.dialogo
            ? window.c2fControles.dialogo.confirmar(pergunta, opcoes || {})
            : Promise.resolve(window.confirm(pergunta));
    }

    $('#btn-navegador-revogar-todos').click(function () {
        var $botao = $(this);
        var pergunta = $('#site-restricted-bypass').attr('data-confirm-revoke-all');
        confirmarAcao(pergunta, { perigo: true }).then(function (confirmado) {
            if (confirmado) navegadorPasse('navegador-revogar-todos', $botao);
        });
    });

    // Função para mostrar mensagens
    function showMessage(type, message) {
        var $message = $('#status-message');
        var className = type === 'success'
            ? 'c2fc-nota c2fc-nota-sucesso'
            : 'c2fc-nota c2fc-nota-erro';

        $message.removeClass().addClass(className).text(message).show();

        // Auto-hide after 5 seconds
        setTimeout(function () {
            $message.fadeOut();
        }, 5000);
    }
});
