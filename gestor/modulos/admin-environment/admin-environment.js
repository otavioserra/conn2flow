$(document).ready(function () {

    // ===== REQ-378: segredos do Ambiente. O valor salvo nunca chega ao navegador; um campo só é enviado
    // quando a pessoa digita ou cola nele (preenchimento automático não vira troca).
    var SEGREDOS = {
        email_pass: 'EMAIL_PASS',
        turnstile_secret_key: 'TURNSTILE_SECRET_KEY',
        usuario_recaptcha_server: 'USUARIO_RECAPTCHA_SERVER',
        usuario_recaptcha_v2_server: 'USUARIO_RECAPTCHA_V2_SERVER',
        oauth_google_client_secret: 'OAUTH_GOOGLE_CLIENT_SECRET',
        oauth_meta_app_secret: 'OAUTH_META_APP_SECRET'
    };
    var segredoDigitado = {};
    var segredoLimpar = {};
    var $textos = $('#admin-environment-textos');

    function textoTela(nome) {
        return $textos.attr('data-' + nome) || '';
    }

    function blocoSegredo(id) {
        return $('#' + id).closest('[data-segredo]');
    }

    /** O que a pessoa digitou ou colou; vazio em qualquer outro caso. */
    function segredoInformado(id) {
        var campo = document.getElementById(id);
        return campo && segredoDigitado[id] && !segredoLimpar[id] ? String(campo.value) : '';
    }

    function segredoSalvo(id) {
        return blocoSegredo(id).attr('data-estado') === 'configurado';
    }

    function desenharSegredo(id) {
        var $bloco = blocoSegredo(id);
        if (!$bloco.length) return;
        var salvo = segredoSalvo(id);
        var limpando = Boolean(segredoLimpar[id]);
        var rotulo = $.trim($bloco.find('label[for="' + id + '"]').text());
        var acao = textoTela(limpando ? 'secrets-clear-undo' : 'secrets-clear-button');
        $bloco.find('[data-segredo-selo]')
            .removeClass('c2fc-cor-green c2fc-cor-orange')
            .addClass(limpando ? 'c2fc-cor-orange' : (salvo ? 'c2fc-cor-green' : ''))
            .text(textoTela(limpando ? 'secrets-state-pending-clear' : (salvo ? 'secrets-state-configured' : 'secrets-state-missing')));
        $bloco.find('[data-segredo-limpar]')
            .prop('hidden', !salvo)
            .text(acao)
            .attr('aria-label', acao + ': ' + rotulo);
        $('#' + id).prop('disabled', limpando);
    }

    function esvaziarSegredo(id) {
        var campo = document.getElementById(id);
        if (campo) campo.value = '';
        segredoDigitado[id] = false;
        $('#' + id + '-nota').text('');
    }

    function limparErro(id) {
        $('#' + id).removeAttr('aria-invalid');
        $('#' + id + '-erro').text('');
    }

    // REQ-407: campos numéricos, conferidos pelo servidor.
    var CAMPOS_NUMERO = ['email_port', 'auth_jwt_rotation_days', 'auth_jwt_grace_hours'];
    CAMPOS_NUMERO.forEach(function (id) { $('#' + id).on('input', function () { limparErro(id); }); });

    /** Marca os campos recusados pelo servidor, abre a aba do primeiro e leva o foco a ele. */
    function marcarCampos(campos, mensagem) {
        (campos || []).forEach(function (id, indice) {
            if (!SEGREDOS[id] && CAMPOS_NUMERO.indexOf(id) === -1) return;
            var $campo = $('#' + id);
            $campo.attr('aria-invalid', 'true');
            $('#' + id + '-erro').text(mensagem);
            if (indice === 0 && $campo.length) {
                var aba = $campo.closest('.admin-environment-panel').attr('data-tab');
                if (aba) selecionarAba(aba);
                $campo.trigger('focus');
            }
        });
    }

    Object.keys(SEGREDOS).forEach(function (id) {
        var campo = document.getElementById(id);
        if (!campo) return;
        campo.value = '';
        // Antes de a pessoa escrever, o que houver no campo foi preenchido sozinho: não entra junto.
        campo.addEventListener('beforeinput', function () {
            if (!segredoDigitado[id] && campo.value) campo.value = '';
        });
        campo.addEventListener('input', function (evento) {
            // Digitar, colar e arrastar informam `inputType`; o preenchimento automático não informa
            // (ou informa `insertReplacementText`).
            segredoDigitado[id] = Boolean(evento.inputType) && evento.inputType !== 'insertReplacementText';
            $('#' + id + '-nota').text(!segredoDigitado[id] && campo.value ? textoTela('secrets-autofill-ignored') : '');
            limparErro(id);
        });
        desenharSegredo(id);
    });

    $('[data-segredo-limpar]').on('click', function () {
        var botao = this;
        var id = $(botao).closest('[data-segredo]').find('input').attr('id');
        limparErro(id);
        if (segredoLimpar[id]) {
            segredoLimpar[id] = false;
            desenharSegredo(id);
            avisarCredencial(id);
            return;
        }
        confirmarAcao(textoTela('secrets-clear-confirm'), {
            titulo: textoTela('secrets-clear-title'),
            perigo: true,
            ok: textoTela('secrets-clear-ok'),
            cancelar: textoTela('secrets-cancel')
        }).then(function (confirmado) {
            if (confirmado) {
                segredoLimpar[id] = true;
                esvaziarSegredo(id);
                desenharSegredo(id);
                avisarCredencial(id);
            }
            botao.focus();
        });
    });

    // Nenhum formulário desta tela é enviado pelo navegador: um GET levaria os campos para a URL.
    $('.admin-environment form').on('submit', function (evento) { evento.preventDefault(); });
    $(window).on('pagehide', function () { Object.keys(SEGREDOS).forEach(esvaziarSegredo); });

    // ===== Confirmação de senha, a mesma para o convite (REQ-385) e para os segredos (REQ-378).

    function irParaLogin(destino) {
        window.open(gestor.raiz + (destino || 'signin/'), '_self');
    }

    // Resolve com a senha digitada ou `null` (cancelou ou Esc). O campo é sempre esvaziado.
    function pedirSenha(erro, motivo) {
        return new Promise(function (resolver) {
            var janela = document.getElementById('signup-invite-reauth');
            if (!janela) {
                resolver(null);
                return;
            }
            var $janela = $(janela);
            var $senha = $('#signup-invite-password');
            var anterior = document.activeElement;
            var aberta = true;

            function fechar(senha) {
                if (!aberta) return;
                aberta = false;
                $janela.off('.reauth');
                $senha.off('.reauth').val('');
                if (janela.open) janela.close();
                if (anterior && anterior.focus) anterior.focus();
                resolver(senha);
            }

            function enviar() {
                var senha = String($senha.val() || '');
                if (senha === '') {
                    $senha.trigger('focus');
                    return;
                }
                fechar(senha);
            }

            $('#signup-invite-reauth-reason').text(motivo || '').prop('hidden', !motivo);
            $('#signup-invite-reauth-error').text(erro || '').prop('hidden', !erro);
            $senha.val('').on('keydown.reauth', function (evento) {
                if (evento.key !== 'Enter') return;
                evento.preventDefault();
                enviar();
            });
            $janela.on('click.reauth', '[data-convite-confirmar]', enviar)
                .on('click.reauth', '[data-convite-cancelar]', function () { fechar(null); })
                .on('cancel.reauth close.reauth', function () { fechar(null); });
            // Reabertura logo após fechar (senha errada): se a animação de saída termina junto com a resposta, o
            // diálogo reabre ainda sem caixa e o foco se perde. Ler o layout antes assenta o estado fechado.
            janela.getClientRects();
            janela.showModal();
            $senha.trigger('focus');
        });
    }

    function alertarEDeslogar(mensagem) {
        var alerta = window.c2fControles && window.c2fControles.dialogo && window.c2fControles.dialogo.alerta;
        return Promise.resolve(alerta ? alerta(mensagem) : null).then(function () { irParaLogin(); });
    }

    function corpoDaRecusa(xhr) {
        var corpo = xhr && xhr.responseJSON;
        if (!corpo && xhr) {
            try { corpo = JSON.parse(xhr.responseText); } catch (erro) { corpo = null; }
        }
        return corpo && typeof corpo === 'object' ? corpo : null;
    }

    /**
     * Falha HTTP das ações do Ambiente. `repetir(senha)` refaz o MESMO pedido quando o servidor pede a senha.
     */
    function tratarErro(xhr, motivo, repetir, senhaEnviada) {
        var corpo = corpoDaRecusa(xhr);
        if (xhr.status === 401) {
            irParaLogin(corpo && corpo.redirect);
            return;
        }
        var code = corpo && corpo.code;
        if (repetir && (code === 'REAUTH_INVALID' || (code === 'REAUTH_REQUIRED' && !senhaEnviada))) {
            pedirSenha(code === 'REAUTH_INVALID' ? corpo.message : '', motivo).then(function (senha) {
                if (senha === null) showMessage('error', textoTela('secrets-reauth-cancelled'));
                else repetir(senha);
            });
            return;
        }
        var mensagem = (corpo && corpo.message) || textoTela('request-error-network');
        showMessage('error', mensagem);
        if (code === 'REAUTH_BLOCKED') {
            Object.keys(SEGREDOS).forEach(esvaziarSegredo);
            alertarEDeslogar(mensagem);
            return;
        }
        marcarCampos(corpo && corpo.fields, mensagem);
    }

    /** Segredo disponível para um teste: o informado ou o salvo. Explica quando não há o que testar. */
    function podeTestarSegredo(id) {
        if (segredoLimpar[id]) {
            showMessage('error', textoTela('secrets-test-pending-clear'));
            return false;
        }
        if (segredoInformado(id) || segredoSalvo(id)) return true;
        marcarCampos([id], textoTela('secrets-test-missing'));
        showMessage('error', textoTela('secrets-test-missing'));
        return false;
    }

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
        var siteKey = $.trim($('#turnstile_site_key').val() || '');
        var widget = document.getElementById('turnstile-test-widget');
        if (!widget) return;
        if (!siteKey) {
            showMessage('error', textoTela('captcha-test-missing-site'));
            $('#turnstile_site_key').trigger('focus');
            return;
        }
        if (!podeTestarSegredo('turnstile_secret_key')) return;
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
                        data: {
                            ajax: 'sim', ajaxOpcao: 'testar-turnstile', turnstile_token: token,
                            turnstile_site_key: siteKey,
                            turnstile_secret_key: $.trim(segredoInformado('turnstile_secret_key'))
                        },
                        success: function (result) {
                            showMessage(result.status === 'success' ? 'success' : 'error', result.message || '');
                        },
                        error: function (xhr) { tratarErro(xhr); }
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
            script.onerror = function () { showMessage('error', textoTela('captcha-test-load-error')); };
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
        var segredo = oauthCampos[provider][1].slice(1);
        return [$.trim($(oauthCampos[provider][0]).val() || ''), $.trim(segredoInformado(segredo)),
            segredoLimpar[segredo] ? 'limpar' : ''].join('\n');
    }

    // Credencial editada ou marcada para limpeza: o selo volta a "não testado" (e retorna se for desfeito).
    function avisarCredencial(id) {
        Object.keys(oauthCampos).forEach(function (provider) {
            if (oauthCampos[provider].indexOf('#' + id) === -1 || !oauthGravado[provider]) return;
            var gravado = oauthGravado[provider];
            oauthStatus(provider, gravado.testado && gravado.credenciais === oauthCredenciais(provider));
        });
    }

    Object.keys(oauthCampos).forEach(function (provider) {
        oauthGravado[provider] = {
            testado: $('[data-oauth-test-status="' + provider + '"]').attr('data-tested') === 'true',
            credenciais: oauthCredenciais(provider)
        };
        $(oauthCampos[provider][0]).on('input', function () { oauthStatus(provider, false); });
        $(oauthCampos[provider][1]).on('input', function () {
            if (segredoDigitado[this.id]) oauthStatus(provider, false);
        });
        $('#auth_method_' + provider + '_active').on('change', function () {
            var gravado = oauthGravado[provider];
            oauthStatus(provider, this.checked && gravado.testado && gravado.credenciais === oauthCredenciais(provider));
        });
    });

    $('[data-oauth-test]').on('click', function () {
        var botao = this;
        var provider = botao.dataset.oauthTest;
        if (!oauthCampos[provider]) return;
        var campoSegredo = oauthCampos[provider][1].slice(1);
        if (segredoLimpar[campoSegredo]) {
            showMessage('error', textoTela('secrets-test-pending-clear'));
            return;
        }
        var data = {
            ajax: 'sim',
            ajaxOpcao: 'testar-oauth',
            provider: provider,
            client_id: $.trim($(oauthCampos[provider][0]).val() || ''),
            client_secret: $.trim(segredoInformado(campoSegredo)),
            versao: versoes.usuario || ''
        };
        testarOauth(botao, provider, campoSegredo, data);
    });

    function testarOauth(botao, provider, campoSegredo, data) {
        botao.disabled = true;
        limparErro(campoSegredo);
        $.ajax({
            type: 'POST',
            url: window.location.href,
            data: data,
            dataType: 'json',
            success: function (dados) {
                var ok = dados && dados.status === 'success';
                if (ok) {
                    Object.assign(versoes, dados.versions);
                    // O teste aprovado grava a credencial digitada no servidor.
                    if (data.client_secret) {
                        camposSalvos[oauthCampos[provider][0].slice(1)] = data.client_id;
                        esvaziarSegredo(campoSegredo);
                        blocoSegredo(campoSegredo).attr('data-estado', 'configurado');
                        desenharSegredo(campoSegredo);
                    }
                    oauthGravado[provider] = { testado: true, credenciais: oauthCredenciais(provider) };
                }
                oauthStatus(provider, ok, ok ? dados.label : null);
                showMessage(ok ? 'success' : 'error', (dados && dados.message) || botao.dataset.errorMessage);
            },
            error: function (xhr) {
                oauthStatus(provider, false);
                var corpo = corpoDaRecusa(xhr);
                if (xhr.status !== 401 && !(corpo && corpo.code)) {
                    showMessage('error', botao.dataset.errorMessage);
                    return;
                }
                if (confirmarResumo(corpo, function (resposta) {
                    testarOauth(botao, provider, campoSegredo, Object.assign({}, data, resposta));
                })) return;
                tratarErro(xhr, textoTela('secrets-reauth-reason-change'), function (senha) {
                    testarOauth(botao, provider, campoSegredo, Object.assign({}, data, { reautenticacao_senha: senha }));
                }, data.reautenticacao_senha !== undefined);
            },
            complete: function () {
                botao.disabled = false;
            }
        });
    }

    $('input[type="checkbox"]:not(.auth-api-profile):not(.auth-api-profile-missing):not(.language-active-option)').each(function () {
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

    // REQ-391: perfis da API. Vai só o que mudou desde o carregamento; a tela não vê todos os ids gravados.
    function perfisApiMudancas() {
        var incluir = [];
        var retirar = [];
        $('.auth-api-profile, .auth-api-profile-missing').each(function () {
            if (!this.disabled && this.checked !== this.defaultChecked) (this.checked ? incluir : retirar).push(this.value);
        });
        var mudancas = {};
        if (incluir.length) mudancas.auth_api_profiles_add = incluir.join(',');
        if (retirar.length) mudancas.auth_api_profiles_remove = retirar.join(',');
        // REQ-404: o servidor recusa a mudança se a lista já não for a que esta tela mostrou.
        var versao = $('#auth-api-profiles [data-api-profiles-version]').attr('data-api-profiles-version');
        if (versao && (incluir.length || retirar.length)) mudancas.auth_api_profiles_version = versao;
        return mudancas;
    }

    // Desmarcar o perfil vale para todos os idiomas: a chave que completa os outros deixa de fazer sentido.
    $('#auth-api-profiles').on('change', '.auth-api-profile', function () {
        var completar = $(this).closest('.auth-api-profile-group').find('.auth-api-profile-missing');
        completar.prop('disabled', !this.checked);
        if (!this.checked) completar.prop('checked', false);
    });

    // ===== REQ-407: só o que a pessoa mudou é enviado, com a versão da seção que a tela mostrou.
    var CAMPOS_TEXTO = ['site_name', 'html_sanitize', 'html_sanitize_js', 'crawler_tokens_extra', 'site_restricted_profiles',
        'captcha_provider', 'turnstile_site_key', 'turnstile_mode', 'usuario_recaptcha_site', 'usuario_recaptcha_v2_site',
        'email_host', 'email_user', 'email_secure', 'email_port', 'email_from', 'email_from_name', 'email_reply_to', 'email_reply_to_name',
        'mail_redirect_to', 'language_default',
        'oauth_google_client_id', 'oauth_meta_app_id', 'auth_jwt_rotation_days', 'auth_jwt_grace_hours', 'app_env'];
    var CAMPOS_CHAVE = ['crawler_tokens_extra_ativo', 'site_restricted_access', 'usuario_recaptcha_active', 'usuario_recaptcha_v2_active',
        'email_active', 'language_widget_active', 'language_auto_detect', 'auth_method_password_active', 'auth_method_google_active',
        'auth_method_meta_active', 'auth_method_email_active', 'auth_method_passkey_active', 'auth_2fa_required', 'auth_2fa_method_app', 'auth_2fa_method_email',
        'auth_2fa_admin_required',
        'site_noindex', 'signup_public_enabled', 'mail_redirect_active'];
    // Campos que o servidor valida em conjunto: mudou um, vão os dois.
    var CAMPOS_JUNTOS = [['mail_redirect_to', 'mail_redirect_active'], ['site_primary_domain', 'site_parked_domains'],
        ['site_restricted_access', 'site_restricted_profiles'], ['languages', 'language_default']];

    var versoes = {};
    try {
        versoes = JSON.parse($('#admin-environment-versoes').attr('data-versoes') || '{}') || {};
    } catch (erro) {
        versoes = {};
    }

    // REQ-412: aviso junto de cada campo que esta conta não pode mudar. Só informa: quem recusa é o servidor.
    (function avisarCamposRestritos() {
        var $dados = $('#admin-environment-versoes');
        var aviso = $dados.attr('data-critico-aviso');
        var campos = [];
        try {
            campos = JSON.parse($dados.attr('data-criticos') || '[]') || [];
        } catch (erro) {
            campos = [];
        }
        if (!aviso) return;
        campos.forEach(function (nome) {
            // A lista de perfis e o ambiente têm um campo visível com outro id; os domínios entram pelo campo de novo domínio.
            var alvo = { site_restricted_profiles: 'site_restricted_profiles_busca', site_primary_domain: 'site-domain-new' }[nome] || nome;
            var campo = document.getElementById(alvo);
            if (!campo || document.getElementById(nome + '-restrito')) return;
            var $nota = $('<p class="c2fc-campo-ajuda"></p>').attr('id', nome + '-restrito').text(aviso);
            var bloco = campo.closest('.c2fc-campo');
            if (bloco) $(bloco).append($nota);
            else $(campo.closest('.c2fc-chave') || campo).after($nota);
            campo.setAttribute('aria-describedby', $.trim((campo.getAttribute('aria-describedby') || '') + ' ' + nome + '-restrito'));
        });
    })();

    function numeroValido(valor) { return /^-?\d*\.?\d+(?:[eE][-+]?\d+)?$/.test(valor); }

    /** Valor do campo; com `inicial`, o que o servidor desenhou, mesmo que o navegador já o tenha preenchido com outro. */
    function valorDoCampo(campo, inicial) {
        // O navegador esvazia um número gravado com valor inválido ("587 ", "30d"). Sem ninguém digitar, nada mudou.
        if (campo.type === 'number' && !inicial && campo.value === '' && !numeroValido(campo.defaultValue) && !(campo.validity && campo.validity.badInput)) {
            return campo.defaultValue;
        }
        if (!inicial) return String($(campo).val() || '');
        if (campo.tagName !== 'SELECT') return campo.defaultValue;
        // Estes dois não trazem a opção marcada, e sim o valor em `data-current`.
        if (campo.hasAttribute('data-current')) return String($(campo).val() || '');
        var opcoes = Array.from(campo.options);
        var marcada = opcoes.filter(function (opcao) { return opcao.hasAttribute('selected'); }).pop() || opcoes[0];
        return marcada ? marcada.value : '';
    }

    function coletarCampos(inicial) {
        var campos = {};
        function marcada(campo) { return inicial ? campo.defaultChecked : campo.checked; }

        CAMPOS_TEXTO.forEach(function (id) {
            var campo = document.getElementById(id);
            if (campo) campos[id] = valorDoCampo(campo, inicial);
        });
        CAMPOS_CHAVE.forEach(function (id) {
            var campo = document.getElementById(id);
            if (campo) campos[id] = marcada(campo) ? 'true' : 'false';
        });
        if (campos.mail_redirect_to !== undefined) campos.mail_redirect_to = $.trim(campos.mail_redirect_to);
        if (languageOptions.length) {
            campos.languages = languageOptions.filter(marcada).map(function (input) { return input.value; }).join(',');
        }
        if (domains) {
            campos.site_primary_domain = domains.querySelector('input[name="site_primary_domain"]:checked').value;
            campos.site_parked_domains = Array.from(parkedDomains).join(',');
        }
        // REQ-355 (BL-068): domínios sem indexação, das chaves do parque e do campo livre.
        var extra = document.getElementById('site_noindex_domains_extra');
        if (campos.site_noindex !== undefined) {
            var bloqueados = Array.from(document.querySelectorAll('.site-noindex-domain')).filter(marcada)
                .map(function (campo) { return campo.getAttribute('data-domain'); });
            (extra ? valorDoCampo(extra, inicial) : '').split(/[\s,;]+/).forEach(function (host) {
                if (host) bloqueados.push(host);
            });
            campos.site_noindex_domains = bloqueados.join(',');
        }
        // REQ-355 (BL-046) e REQ-369: logo, Logo Ícone e favicon, do seletor de arquivos.
        [['site_logo', '#site-logo'], ['site_logo_icon', '#site-logo-icon'], ['site_favicon', '#site-favicon']].forEach(function (par) {
            var imagem = $(par[1] + ' ._gestor-widgetImage-file-caminho');
            if (imagem.length) campos[par[0]] = $.trim(imagem.val() || '');
        });
        // REQ-430: na aba Temas o valor de partida é o que o servidor escreveu. Sem cartão marcado (o tema gravado saiu de uso),
        // nada mudou até a pessoa escolher um.
        document.querySelectorAll('#form-temas [data-tema-inicial]').forEach(function (elemento) {
            var grupo = elemento.getAttribute('data-tema-grupo');
            var escolha = grupo ? elemento.querySelector('input[type="radio"]:checked') : elemento;
            var nome = grupo || elemento.name;
            var gravado = elemento.getAttribute('data-tema-inicial');
            if (inicial || !escolha) campos[nome] = grupo ? gravado : String(gravado === 'true');
            else campos[nome] = grupo ? escolha.value : (escolha.checked ? 'true' : 'false');
        });
        return campos;
    }

    var camposSalvos = coletarCampos(true);

    function camposAlterados() {
        var atuais = coletarCampos(false);
        var mudou = {};
        Object.keys(atuais).forEach(function (nome) {
            if (atuais[nome] !== camposSalvos[nome]) mudou[nome] = atuais[nome];
        });
        CAMPOS_JUNTOS.forEach(function (grupo) {
            if (!grupo.some(function (nome) { return mudou[nome] !== undefined; })) return;
            grupo.forEach(function (nome) { if (atuais[nome] !== undefined) mudou[nome] = atuais[nome]; });
        });
        return mudou;
    }

    // ===== REQ-383: nome de cada campo, como a tela o mostra. Nunca o valor.
    var ROTULOS_FIXOS = {
        site_primary_domain: '#site-domains fieldset > legend', site_parked_domains: 'label[for="site-domain-new"]',
        languages: '.admin-environment-panel[data-tab="linguagem"] legend', site_logo: '#site-logo-title',
        site_logo_icon: '#site-logo-icon-title', site_favicon: '#site-favicon-title',
        site_noindex_domains: 'label[for="site_noindex_domains_extra"]',
        theme_admin_default: '#temas-painel-titulo', theme_site_default: '#temas-site-titulo'
    };
    // Campos cujo controle visível tem outro id, ou nenhum.
    var ALVOS = {
        site_restricted_profiles: '#site_restricted_profiles_busca', site_primary_domain: '#site-domains', site_parked_domains: '#site-domain-new',
        languages: '#language-active-list', site_logo: '#site-logo-section', site_logo_icon: '#site-logo-icon-section',
        site_favicon: '#site-favicon-section', site_noindex_domains: '#site_noindex_domains_extra', auth_api_profiles: '#auth-api-profiles'
    };

    function limpo(texto) { return String(texto || '').replace(/\s+/g, ' ').trim(); }

    function rotuloDoControle(campo) {
        var rotulo = campo.id ? document.querySelector('label[for="' + campo.id + '"]') : null;
        var chave = campo.closest('label.c2fc-chave');
        rotulo = rotulo || (chave && chave.querySelector('.c2fc-chave-rotulo')) || campo.closest('label');
        return rotulo ? limpo(rotulo.textContent) : '';
    }

    function nomeDaAba(elemento) {
        var painel = elemento && elemento.closest('.admin-environment-panel');
        return painel ? limpo($('.admin-environment-tab[data-tab="' + painel.getAttribute('data-tab') + '"]').text()) : '';
    }

    function nomeDoCampo(nome) {
        var fixo = ROTULOS_FIXOS[nome] && document.querySelector(ROTULOS_FIXOS[nome]);
        var campo = document.getElementById(nome) || (ALVOS[nome] && document.querySelector(ALVOS[nome]));
        if (nome === 'auth_api_profiles' && campo) fixo = campo.closest('.admin-environment-panel').querySelector('h4');
        if (!fixo && !campo) return '';
        var rotulo = fixo ? limpo(fixo.textContent) : (rotuloDoControle(campo) || nome);
        var aba = nomeDaAba(fixo || campo);
        return aba ? rotulo + ' (' + aba + ')' : rotulo;
    }

    // ===== REQ-383: alterações ainda não salvas, só pelos nomes.
    function nomesPendentes(dados) {
        var nomes = [];
        Object.keys(dados.campos).forEach(function (nome) { nomes.push(nomeDoCampo(nome) || nome); });
        Object.keys(SEGREDOS).forEach(function (id) {
            if (dados.segredos.indexOf(id) !== -1) nomes.push(nomeDoCampo(id) || id);
        });
        if (dados.perfis) nomes.push(nomeDoCampo('auth_api_profiles'));
        return nomes.filter(function (nome, indice) { return nome && nomes.indexOf(nome) === indice; });
    }

    function pendencias() {
        var atuais = coletarCampos(false);
        var campos = {};
        Object.keys(atuais).forEach(function (nome) { if (atuais[nome] !== camposSalvos[nome]) campos[nome] = true; });
        return {
            campos: campos,
            segredos: Object.keys(SEGREDOS).filter(function (id) { return segredoLimpar[id] || segredoInformado(id); }),
            perfis: Object.keys(perfisApiMudancas()).length > 0
        };
    }

    var pendentesDesenhado = '';
    function desenharPendentes() {
        var $caixa = $('#admin-environment-pendentes');
        if (!$caixa.length) return;
        var nomes = nomesPendentes(pendencias());
        // Só redesenha quando a lista muda: a contagem é anunciada a leitor de tela.
        if (nomes.join('\n') === pendentesDesenhado) return;
        pendentesDesenhado = nomes.join('\n');
        var $lista = $('#admin-environment-pendentes-lista').empty();
        nomes.forEach(function (nome) { $lista.append($('<li></li>').text(nome)); });
        $('#admin-environment-pendentes-titulo').text(nomes.length ? textoTela('pending-title').replace('#n#', nomes.length) : '');
        $caixa.prop('hidden', !nomes.length);
    }

    /** Acrescenta à pergunta o que o pedido vai salvar. */
    function comPendentes(pergunta, data) {
        if (!textoTela('pending-title')) return pergunta;
        var campos = {};
        (data.alteracoes || []).forEach(function (nome) { if (data[nome] !== camposSalvos[nome]) campos[nome] = true; });
        var nomes = nomesPendentes({
            campos: campos,
            segredos: Object.keys(SEGREDOS).filter(function (id) {
                return data[id] !== undefined || (data.segredos_limpar || []).indexOf(SEGREDOS[id]) !== -1;
            }),
            perfis: data.auth_api_profiles_add !== undefined || data.auth_api_profiles_remove !== undefined
        });
        return nomes.length ? pergunta + '\n\n' + textoTela('pending-title').replace('#n#', nomes.length) + ': ' + nomes.join('; ') : pergunta;
    }

    var depois = function () { setTimeout(desenharPendentes, 0); };
    $(document).off('.ambientePendentes').on('input.ambientePendentes change.ambientePendentes click.ambientePendentes focusin.ambientePendentes', depois);
    // O seletor de arquivos devolve a imagem por `postMessage`, sem evento no campo.
    $(window).off('.ambientePendentes').on('message.ambientePendentes', depois);
    desenharPendentes();

    // ===== REQ-383: origem do valor em vigor, calculada no servidor. Só o rótulo.
    var origens = {};
    var origemTextos = {};
    try {
        origens = JSON.parse($('#admin-environment-versoes').attr('data-origens') || '{}') || {};
        origemTextos = JSON.parse($('#admin-environment-versoes').attr('data-origem-textos') || '{}') || {};
    } catch (erro) {
        origens = {};
    }

    Object.keys(origens).forEach(function (nome) {
        // O cartão do cadastro público já mostra a própria origem.
        if (nome === 'signup_public_enabled' || nome === 'mail_redirect_active' || !origemTextos[origens[nome]]) return;
        var campo = document.querySelector(ALVOS[nome] || '#' + nome);
        if (!campo || !campo.closest('.admin-environment-panel')) return;
        var $nota = $('<p class="c2fc-campo-ajuda"></p>').attr('id', nome + '-origem').text(origemTextos[origens[nome]]);
        var bloco = campo.closest('.c2fc-campo');
        if (bloco) $(bloco).append($nota);
        else if (campo.matches('input, select, textarea')) $(campo.closest('.c2fc-chave') || campo).after($nota);
        // O Salvar redesenha os perfis da API: a nota fica fora do bloco.
        else if (nome === 'auth_api_profiles') $(campo).after($nota);
        else $(campo).append($nota);
        if (campo.matches('input, select, textarea')) {
            campo.setAttribute('aria-describedby', $.trim((campo.getAttribute('aria-describedby') || '') + ' ' + nome + '-origem'));
        }
    });

    /** Depois de salvar, o que foi gravado passa a vir do `.env`; o que o servidor define continua dele. */
    function origemSalva(data) {
        var nomes = (data.alteracoes || []).concat(Object.keys(SEGREDOS).filter(function (id) {
            return data[id] !== undefined || (data.segredos_limpar || []).indexOf(SEGREDOS[id]) !== -1;
        }));
        if (data.auth_api_profiles_add !== undefined || data.auth_api_profiles_remove !== undefined) nomes.push('auth_api_profiles');
        nomes.forEach(function (nome) {
            if (origens[nome] && origens[nome] !== 'server') $('#' + nome + '-origem').text(origemTextos.env);
        });
    }

    // ===== REQ-383: busca por nome e finalidade. O índice sai da própria tela, na hora: só entra o que
    // existe para esta pessoa e o que ela pode mudar.
    var $busca = $('#admin-environment-busca');
    var $resultados = $('#admin-environment-busca-resultados');
    var $buscaStatus = $('#admin-environment-busca-status');

    function semAcento(texto) { return limpo(texto).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase(); }

    function textoDe(elemento, seletor) {
        if (!elemento) return '';
        return Array.from(elemento.querySelectorAll(seletor)).filter(function (no) { return !/-(origem|restrito|erro|nota)$/.test(no.id); })
            .map(function (no) { return no.textContent; }).join(' ');
    }

    function restritos() {
        var nomes = [];
        try {
            nomes = JSON.parse($('#admin-environment-versoes').attr('data-criticos') || '[]') || [];
        } catch (erro) {
            nomes = [];
        }
        var seletores = [];
        nomes.forEach(function (nome) {
            seletores.push('#' + nome);
            if (ALVOS[nome]) seletores.push(ALVOS[nome], ALVOS[nome] + ' input', ALVOS[nome] + ' select');
            if (nome === 'site_primary_domain') seletores.push('#site-domain-new');
            if (nome === 'site_noindex_domains') seletores.push('.site-noindex-domain');
            if (nome === 'languages') seletores.push('.language-active-option');
        });
        return seletores.join(',');
    }

    function indice() {
        var itens = [];
        var proibidos = restritos();
        function proibido(elemento) { return proibidos !== '' && elemento.matches(proibidos); }

        $('.admin-environment-tab').each(function () {
            itens.push({ alvo: this, aba: this.getAttribute('data-tab'), nome: limpo($(this).text()),
                texto: [$(this).text(), this.getAttribute('data-tooltip'), this.getAttribute('data-c2f-dica')].join(' ') });
        });
        $('.admin-environment-panel').each(function () {
            var aba = this.getAttribute('data-tab');
            var nomeAba = limpo($('.admin-environment-tab[data-tab="' + aba + '"]').text());
            var controles = 'input:not([type="hidden"]):not([type="radio"]), select, textarea';
            this.querySelectorAll('h4').forEach(function (titulo) {
                if (titulo.closest('[hidden], template')) return;
                var secao = titulo.closest('section') || titulo.parentElement;
                var dentro = titulo.closest('section') ? Array.from(secao.querySelectorAll(controles)) : [];
                if (proibido(secao) || (dentro.length && dentro.every(proibido))) return;
                itens.push({ alvo: titulo, aba: aba, nome: limpo(titulo.textContent) + ' (' + nomeAba + ')',
                    texto: titulo.textContent + ' ' + (titulo.closest('section') ? textoDe(secao, ':scope > p') : '') });
            });
            this.querySelectorAll(controles + ', fieldset').forEach(function (campo) {
                if (campo.closest('[hidden], template') || proibido(campo)) return;
                var fieldset = campo.tagName === 'FIELDSET';
                // Nos grupos, entra a legenda; as opções já entram uma a uma.
                if (fieldset && (!campo.querySelector('legend') || Array.from(campo.querySelectorAll('input')).some(proibido))) return;
                var rotulo = fieldset ? limpo(campo.querySelector('legend').textContent) : rotuloDoControle(campo);
                if (!rotulo) return;
                var chave = campo.closest('.c2fc-chave');
                itens.push({ alvo: campo, aba: aba, nome: rotulo + ' (' + nomeAba + ')',
                    texto: [rotulo, campo.id, campo.getAttribute('name'), chave && chave.getAttribute('data-c2f-dica'),
                        textoDe(campo.closest('.c2fc-campo'), '.c2fc-campo-ajuda')].join(' ') });
            });
        });
        return itens;
    }

    // Campo dentro de um bloco fechado: o foco vai para quem o abre.
    var ABRE_BLOCO = {
        'turnstile-section': 'captcha_provider', 'google-recaptcha-section': 'captcha_provider', 'recaptcha-v2-section': 'usuario_recaptcha_active',
        'auth-google-section': 'auth_method_google_active', 'auth-meta-section': 'auth_method_meta_active'
    };

    function irPara(item) {
        limparBusca();
        // Pelo clique na aba, para valer o que mais depender dele (o link do convite some).
        $('.admin-environment-tab[data-tab="' + item.aba + '"]').trigger('click');
        var alvo = item.alvo;
        var fechado = alvo.closest('.admin-environment-panel .hidden');
        while (fechado && ABRE_BLOCO[fechado.id]) {
            alvo = document.getElementById(ABRE_BLOCO[fechado.id]) || alvo;
            fechado = alvo.closest('.admin-environment-panel .hidden');
        }
        for (var no = alvo.parentElement; no; no = no.parentElement) if (no.tagName === 'DETAILS') no.open = true;
        var casca = alvo.tagName === 'SELECT' && alvo.closest('.c2fc-select');
        if (casca) alvo = casca.querySelector('.c2fc-select-gatilho') || alvo;
        if (alvo.tagName === 'FIELDSET') alvo = alvo.querySelector('input:not([disabled]), button') || alvo;
        if (alvo.tagName === 'H4' || alvo.tagName === 'FIELDSET') alvo.setAttribute('tabindex', '-1');
        if (alvo.scrollIntoView) alvo.scrollIntoView({ block: 'center' });
        alvo.focus();
    }

    function limparBusca() {
        $busca.val('');
        $resultados.empty().prop('hidden', true);
        $buscaStatus.text('');
    }

    $busca.on('input', function () {
        var palavras = semAcento($busca.val()).split(' ').filter(Boolean);
        $resultados.empty().prop('hidden', true);
        if (!palavras.length) {
            $buscaStatus.text('');
            return;
        }
        var achados = indice().filter(function (item) {
            var texto = semAcento(item.nome + ' ' + item.texto);
            return palavras.every(function (palavra) { return texto.indexOf(palavra) !== -1; });
        });
        // Quem traz as palavras no próprio nome vem primeiro.
        var noNome = function (item) { return palavras.every(function (palavra) { return semAcento(item.nome).indexOf(palavra) !== -1; }); };
        achados = achados.filter(noNome).concat(achados.filter(function (item) { return !noNome(item); }));
        achados.slice(0, 10).forEach(function (item) {
            var $botao = $('<button type="button" class="c2fc-botao c2fc-botao-fantasma w-full flex-wrap text-left"></button>')
                .text(item.nome).on('click', function () { irPara(item); });
            $resultados.append($('<li></li>').append($botao));
        });
        $resultados.prop('hidden', !achados.length);
        var aviso = achados.length > 10 ? textoTela('search-results-cut').replace('#m#', 10) : textoTela('search-results');
        $buscaStatus.text(achados.length ? aviso.replace('#n#', achados.length) : textoTela('search-empty'));
    });

    $('#admin-environment-busca-bloco').on('keydown', function (evento) {
        if (evento.key === 'Escape') {
            evento.preventDefault();
            limparBusca();
            $busca.trigger('focus');
        } else if (evento.key === 'Enter' && evento.target === $busca.get(0)) {
            evento.preventDefault();
            $resultados.find('button').first().trigger('click');
        }
    });

    // Botão Salvar
    $('#btn-salvar').click(function () {
        if (enviando) return;
        // REQ-407: vai só o que mudou nesta tela, citado em `alteracoes`. O resto o servidor nem recebe.
        var data = { ajax: 'sim', ajaxOpcao: 'salvar' };
        var alteracoes = camposAlterados();
        Object.assign(data, alteracoes, perfisApiMudancas());
        if (Object.keys(alteracoes).length) data.alteracoes = Object.keys(alteracoes);
        data.versoes = Object.assign({}, versoes);
        // REQ-378: só os segredos digitados ou colados, e a limpeza explícita.
        var limpar = [];
        Object.keys(SEGREDOS).forEach(function (id) {
            if (segredoLimpar[id]) limpar.push(SEGREDOS[id]);
            else if (segredoInformado(id)) data[id] = segredoInformado(id);
        });
        if (limpar.length) data.segredos_limpar = limpar;

        // REQ-374 R1-3: encadeia confirmações de reabertura de cadastro e mudança de ambiente antes de um único envio.
        var passos = [];
        var cadastro = $('#signup-public');
        if (data.signup_public_enabled === 'true' && cadastro.attr('data-current') !== 'true') {
            passos.push({
                pergunta: cadastro.attr('data-confirm-reopen'),
                marcar: function () { data.signup_public_confirmado = 'true'; }
            });
        }
        var envAtual = $('#app-env').attr('data-current');
        if (data.app_env !== undefined && envAtual !== undefined && ehProducao(data.app_env) !== ehProducao(envAtual)) {
            passos.push({
                pergunta: $('#app-env').attr(ehProducao(data.app_env) ? 'data-confirm-to-production' : 'data-confirm-leave-production'),
                marcar: function () { data.app_env_confirmado = 'true'; }
            });
        }
        if (passos.length) {
            (function proximo(i) {
                confirmarAcao(comPendentes(passos[i].pergunta, data), { perigo: true }).then(function (confirmado) {
                    if (!confirmado) return;
                    passos[i].marcar();
                    if (i + 1 < passos.length) proximo(i + 1);
                    else enviarSalvar(data);
                });
            })(0);
            return;
        }
        enviarSalvar(data);
    });

    // REQ-355: produção pela mesma regra do servidor (comunicacao_redirecionamento_status, REQ-304).
    function ehProducao(ambiente) {
        return ['production', 'prod', 'producao'].indexOf(String(ambiente || '').toLowerCase()) !== -1;
    }

    // REQ-430: aba Temas. Os valores entram em coletarCampos(); aqui, só o que a tela mostra.
    var $temasChaves = $('#form-temas input[type="checkbox"]');
    var $temasGrupos = $('#form-temas [data-tema-grupo]');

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

    // Salvar e rotacionar as chaves JWT, um de cada vez: a resposta de um cobriria a mensagem do outro.
    var enviando = false;

    function travarEnvio(sim) {
        enviando = sim;
        // `aria-disabled` em vez de `disabled`: o foco continua no botão enquanto o pedido anda.
        $('#btn-salvar, #btn-rotacionar-jwt').attr('aria-disabled', sim ? 'true' : null);
    }

    function aplicarSegredosSalvos(data, estados) {
        Object.keys(SEGREDOS).forEach(function (id) {
            var mudou = data[id] !== undefined || (data.segredos_limpar || []).indexOf(SEGREDOS[id]) !== -1;
            if (mudou) {
                esvaziarSegredo(id);
                segredoLimpar[id] = false;
            }
            if (estados && estados[id]) blocoSegredo(id).attr('data-estado', estados[id]);
            limparErro(id);
            desenharSegredo(id);
        });
        Object.keys(oauthCampos).forEach(function (provider) {
            var segredo = oauthCampos[provider][1].slice(1);
            var antigo = oauthGravado[provider];
            var mudou = data[segredo] !== undefined || (data.segredos_limpar || []).indexOf(SEGREDOS[segredo]) !== -1
                || antigo.credenciais.split('\n')[0] !== $.trim($(oauthCampos[provider][0]).val() || '');
            var testado = !mudou && antigo.testado;
            oauthGravado[provider] = { testado: testado, credenciais: oauthCredenciais(provider) };
        });
    }

    function enviarSalvar(data) {
        if (enviando) return;
        travarEnvio(true);
        Object.keys(SEGREDOS).forEach(limparErro);
        $.ajax({
            type: 'POST',
            url: window.location.href,
            data: data,
            dataType: 'json',
            beforeSend: function () {
                $('#gestor-listener').trigger('carregar_abrir');
            },
            success: function (dados) {
                travarEnvio(false);
                dados = dados || {};
                switch (dados.status) {
                    case 'success':
                        aplicarSegredosSalvos(data, dados.secrets);
                        (data.alteracoes || []).forEach(function (nome) { camposSalvos[nome] = data[nome]; });
                        origemSalva(data);
                        Object.assign(versoes, dados.versions);
                        if (dados.apiProfiles) $('#auth-api-profiles').html(dados.apiProfiles);
                        if (dados.oauthUrls) {
                            $('#oauth-guide-origin').val(dados.oauthUrls.origin);
                            $('#oauth-guide-google-uri, #oauth_google_redirect_uri').val(dados.oauthUrls.google);
                            $('#oauth-guide-meta-uri, #oauth_meta_redirect_uri').val(dados.oauthUrls.meta);
                            $('#oauth-meta-deletion-url').val(dados.oauthUrls.deletionUrl);
                            $('#oauth-meta-deletion-callback').val(dados.oauthUrls.deletionCallback);
                        }
                        if (dados.passkeyNote !== undefined) $('#auth-passkey-note').text(dados.passkeyNote).prop('hidden', !dados.passkeyNote);
                        if (data.signup_public_enabled !== undefined) {
                            var cardCadastro = $('#signup-public');
                            if (cardCadastro.length) {
                                var aberto = data.signup_public_enabled === 'true';
                                var antesAberto = cardCadastro.attr('data-current') === 'true';
                                cardCadastro.attr('data-current', aberto ? 'true' : 'false');
                                $('#signup-public-state').text(cardCadastro.attr(aberto ? 'data-state-open' : 'data-state-closed'));
                                $('#signup-public-preview').text(cardCadastro.attr(aberto ? 'data-preview-open' : 'data-preview-closed'));
                                // REQ-385: a nota do convite acompanha a chave recém-salva.
                                $('#signup-invite').attr('data-public-open', aberto ? 'true' : 'false');
                                $('#signup-invite-public-note').prop('hidden', !aberto);
                                if (aberto !== antesAberto) {
                                    $('#signup-public-origin').text(cardCadastro.attr('data-origin-env'));
                                }
                            }
                        }
                        if (data.app_env !== undefined && $('#app-env').length) {
                            $('#app-env').attr('data-current', data.app_env);
                        }
                        temasGravados(data);
                        desenharPendentes();
                        showMessage('success', dados.message);
                        break;
                    case 'error':
                        showMessage('error', dados.message);
                        break;
                    default:
                        showMessage('error', textoTela('request-error-unknown'));
                }

                $('#gestor-listener').trigger('carregar_fechar');
            },
            error: function (xhr) {
                travarEnvio(false);
                $('#gestor-listener').trigger('carregar_fechar');
                var recusa = corpoDaRecusa(xhr);
                var pergunta = recusa && recusa.message !== undefined
                    ? Object.assign({}, recusa, { message: comPendentes(recusa.message, data) }) : recusa;
                if (confirmarResumo(pergunta, function (resposta) { enviarSalvar(Object.assign({}, data, resposta)); })) return;
                var mudouSegredo = data.segredos_limpar !== undefined
                    || Object.keys(SEGREDOS).some(function (id) { return data[id] !== undefined; });
                var mudouPublicacao = data.auth_api_profiles_add !== undefined || data.auth_api_profiles_remove !== undefined;
                var motivo = mudouSegredo ? 'secrets-reauth-reason-change' : (mudouPublicacao ? 'api-authority-reauth-reason' : 'secrets-reauth-reason-smtp');
                tratarErro(xhr, (recusa && recusa.reason) || textoTela(motivo), function (senha) {
                    enviarSalvar(Object.assign({}, data, { reautenticacao_senha: senha }));
                }, data.reautenticacao_senha !== undefined);
            }
        });
    }

    /**
     * REQ-407 e REQ-412: o servidor explica o que a mudança causa (fila de e-mails, configuração crítica) e só grava com a
     * confirmação daquele resumo. Cancelar não repete o pedido. Devolve `false` se a recusa não é uma pergunta.
     */
    function confirmarResumo(recusa, repetir) {
        var campo = recusa && { REDIRECIONAMENTO_CONFIRMAR: 'redirecionamento_confirmacao', MUDANCA_CONFIRMAR: 'mudanca_confirmacao' }[recusa.code];
        if (!campo) return false;
        confirmarAcao(recusa.message, { perigo: true }).then(function (confirmado) {
            var resposta = {};
            resposta[campo] = recusa.confirmacao;
            if (confirmado) repetir(resposta);
            else showMessage('warning', recusa.cancelado);
        });
        return true;
    }

    // Botão Testar reCAPTCHA
    $('#btn-testar-recaptcha').click(function () {
        var siteKey = $('#usuario_recaptcha_site').val();

        if (!siteKey) {
            showMessage('error', textoTela('captcha-test-missing-site'));
            return;
        }
        if (!podeTestarSegredo('usuario_recaptcha_server')) return;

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
                showMessage('error', textoTela('captcha-test-load-error'));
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
                        showMessage('error', textoTela('captcha-test-timeout'));
                        $('#gestor-listener').trigger('carregar_fechar');
                    }, 3000); // 3 segundos timeout

                    grecaptcha.execute(siteKey, { action: 'submit' }).then(function (token) {
                        clearTimeout(timeoutId); // Cancelar timeout se sucesso

                        // Enviar token para o servidor
                        var data = {
                            ajax: 'sim',
                            ajaxOpcao: 'testar-recaptcha',
                            recaptcha_token: token,
                            site_key: siteKey,
                            server_key: segredoInformado('usuario_recaptcha_server')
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
                                        showMessage('error', textoTela('request-error-unknown'));
                                }

                                $('#gestor-listener').trigger('carregar_fechar');
                            },
                            error: function (xhr) {
                                $('#btn-testar-recaptcha').removeClass('loading');
                                $('#gestor-listener').trigger('carregar_fechar');
                                tratarErro(xhr);
                            }
                        });
                    }).catch(function (error) {
                        clearTimeout(timeoutId); // Cancelar timeout se erro capturado

                        // Tratar erro do reCAPTCHA (chave inválida, etc.)
                        $('#btn-testar-recaptcha').removeClass('loading');

                        if (error.message && error.message.includes('Invalid site key')) {
                            showMessage('error', textoTela('captcha-test-invalid-site-key'));
                        } else {
                            showMessage('error', textoTela('captcha-test-error'));
                        }

                        $('#gestor-listener').trigger('carregar_fechar');
                    });
                });
            } catch (globalError) {
                // Capturar qualquer erro global que possa escapar
                $('#btn-testar-recaptcha').removeClass('loading');
                showMessage('error', textoTela('captcha-test-error'));
                $('#gestor-listener').trigger('carregar_fechar');
            }
        }
    });

    // Botão Testar reCAPTCHA V2
    $('#btn-testar-recaptcha-v2').click(function () {
        var siteKey = $('#usuario_recaptcha_v2_site').val();

        if (!siteKey) {
            showMessage('error', textoTela('captcha-test-missing-site'));
            return;
        }
        if (!podeTestarSegredo('usuario_recaptcha_v2_server')) return;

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
                            site_key: siteKey,
                            server_key: segredoInformado('usuario_recaptcha_v2_server')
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
                                        showMessage('error', textoTela('request-error-unknown'));
                                }

                                // Ocultar widget após o teste
                                $('#recaptcha-v2-container-wrapper').addClass('hidden');
                                $('#gestor-listener').trigger('carregar_fechar');
                            },
                            error: function (xhr) {
                                $('#btn-testar-recaptcha-v2').removeClass('loading');
                                $('#gestor-listener').trigger('carregar_fechar');
                                tratarErro(xhr);
                            }
                        });
                    },
                    'expired-callback': function () {
                        showMessage('error', textoTela('captcha-test-expired'));
                        $('#btn-testar-recaptcha-v2').removeClass('loading');
                        $('#recaptcha-v2-container-wrapper').addClass('hidden');
                    },
                    'error-callback': function () {
                        showMessage('error', textoTela('captcha-test-error'));
                        $('#btn-testar-recaptcha-v2').removeClass('loading');
                        $('#recaptcha-v2-container-wrapper').addClass('hidden');
                    }
                });

                $('#btn-testar-recaptcha-v2').removeClass('loading');
            } catch (e) {
                showMessage('error', textoTela('captcha-test-error'));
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
            showMessage('error', textoTela('captcha-test-load-error'));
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
            email_pass: segredoInformado('email_pass'),
            email_secure: $('#email_secure').val(),
            email_port: $('#email_port').val(),
            email_from: $('#email_from').val(),
            email_from_name: $('#email_from_name').val(),
            email_reply_to: $('#email_reply_to').val(),
            email_reply_to_name: $('#email_reply_to_name').val()
        };

        if (segredoLimpar.email_pass) {
            showMessage('error', textoTela('secrets-test-pending-clear'));
            return;
        }
        limparErro('email_pass');
        $('.debug-logs').addClass('hidden');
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
                        showMessage('error', textoTela('request-error-unknown'));
                }

                $('#gestor-listener').trigger('carregar_fechar');
            },
            error: function (xhr) {
                $('#btn-testar-email').removeClass('loading');
                $('#gestor-listener').trigger('carregar_fechar');
                // O modo de depuração responde texto puro; as recusas vêm em JSON com código.
                var corpo = corpoDaRecusa(xhr);
                if (data.email_debug === 'true' && xhr.status === 200 && !(corpo && corpo.code)) {
                    $('.debug-logs').removeClass('hidden');
                    $('.debug-logs-output').text(xhr.responseText);
                    return;
                }
                tratarErro(xhr);
            }
        });
    });

    // Botão Rotacionar Chaves JWT
    $('#btn-rotacionar-jwt').click(function () {
        rotacionarJwt($(this), { ajax: 'sim', ajaxOpcao: 'rotacionar-jwt' });
    });

    function rotacionarJwt($btn, data) {
        if (enviando) return;
        travarEnvio(true);
        $btn.addClass('loading');

        $.ajax({
            type: 'POST',
            url: window.location.href,
            data: data,
            dataType: 'json',
            beforeSend: function () {
                $('#gestor-listener').trigger('carregar_abrir');
            },
            success: function (dados) {
                travarEnvio(false);
                dados = dados || {};
                $btn.removeClass('loading');
                showMessage(dados.status === 'success' ? 'success' : 'error', dados.message || textoTela('request-error-unknown'));
                $('#gestor-listener').trigger('carregar_fechar');
            },
            error: function (xhr) {
                travarEnvio(false);
                $btn.removeClass('loading');
                $('#gestor-listener').trigger('carregar_fechar');
                tratarErro(xhr, textoTela('secrets-reauth-reason-jwt'), function (senha) {
                    rotacionarJwt($btn, Object.assign({}, data, { reautenticacao_senha: senha }));
                }, data.reautenticacao_senha !== undefined);
            }
        });
    }

    // req-274: passe de navegador confiável do site restrito (autorizar, revogar este, revogar todos).
    // REQ-412: autorizar e revogar todos pedem a senha; `senha` só existe na repetição do pedido.
    function navegadorPasse(opcao, $btn, senha) {
        $btn.addClass('loading');

        $.ajax({
            type: 'POST',
            url: window.location.href,
            data: Object.assign({ ajax: 'sim', ajaxOpcao: opcao }, senha === undefined ? {} : { reautenticacao_senha: senha }),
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
            error: function (xhr) {
                $btn.removeClass('loading');
                $('#gestor-listener').trigger('carregar_fechar');
                var recusa = corpoDaRecusa(xhr);
                tratarErro(xhr, recusa && recusa.reason, function (novaSenha) { navegadorPasse(opcao, $btn, novaSenha); }, senha !== undefined);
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

    // ===== REQ-385: convite de cadastro por link. Gera, troca e revoga sem passar pelo Salvar geral.
    // O link só existe na resposta da geração: fica apenas no campo, até a pessoa sair da seção.
    var $convite = $('#signup-invite');
    if ($convite.length) iniciarConvite($convite);

    function iniciarConvite($secao) {
        var ocupado = false;
        var $gerar = $('#signup-invite-generate');
        var $revogar = $('#signup-invite-revoke');
        var $resultado = $('#signup-invite-result');
        var $url = $('#signup-invite-url');
        var $copiado = $('#signup-invite-copy-status');
        var $mensagem = $('#signup-invite-message');

        function texto(nome) {
            return $secao.attr('data-' + nome) || '';
        }

        function emVigor() {
            var estado = $secao.attr('data-state');
            return estado === 'ativo' || estado === 'expirado';
        }

        function desenhar() {
            var rotuloGerar = texto(emVigor() ? 'replace' : 'generate');
            $gerar.text(rotuloGerar).attr('aria-label', rotuloGerar);
            $revogar.prop('hidden', !emVigor());
            $('#signup-invite-public-note').prop('hidden', $secao.attr('data-public-open') !== 'true');
            $('#signup-invite-profile-note').prop('hidden', $secao.attr('data-profile-valid') !== 'false');
        }

        function atualizar(dados) {
            $secao.attr({
                'data-state': dados.estado,
                'data-generation': dados.geracao,
                'data-public-open': dados.publico_aberto ? 'true' : 'false',
                'data-profile-valid': dados.perfil_valido ? 'true' : 'false'
            });
            $('#signup-invite-state').text(dados.estado_texto);
            $('#signup-invite-expires').text(dados.expira_em_texto || '—');
            $('#signup-invite-author').text(dados.autor || '—');
            $('#signup-invite-completed').text(dados.concluidos);
            if (dados.perfil_nome) $('#signup-invite-profile').text(dados.perfil_nome);
            desenhar();
        }

        function limparLink() {
            $url.val('');
            $copiado.text('');
            $resultado.prop('hidden', true);
        }

        function avisar(tipo, mensagem) {
            $mensagem.attr('class', 'c2fc-nota ' + (tipo === 'erro' ? 'c2fc-nota-erro' : 'c2fc-nota-sucesso'))
                .attr('role', tipo === 'erro' ? 'alert' : 'status')
                .text(mensagem)
                .prop('hidden', false);
        }

        function ocupar(sim) {
            ocupado = sim;
            // `aria-disabled` em vez de `disabled`: o foco continua no botão enquanto o pedido anda.
            $gerar.add($revogar).attr('aria-disabled', sim ? 'true' : 'false');
            $secao.attr('aria-busy', sim ? 'true' : 'false');
        }

        // Sempre resolve: `{ok:true, data}` ou `{ok:false, code, message}`.
        function pedir(opcao, campos) {
            return new Promise(function (resolver) {
                function recusa(corpo) {
                    return {
                        ok: false,
                        code: (corpo && corpo.code) || 'NETWORK',
                        message: (corpo && corpo.code && corpo.message) || texto('error-network')
                    };
                }
                $.ajax({
                    type: 'POST',
                    url: window.location.href,
                    data: Object.assign({ ajax: 'sim', ajaxOpcao: opcao }, campos || {}),
                    dataType: 'json',
                    success: function (dados) {
                        resolver(dados && dados.status === 'Ok' ? { ok: true, data: dados.data } : recusa(dados));
                    },
                    error: function (xhr) {
                        if (xhr.status === 401) {
                            irParaLogin(xhr.responseJSON && xhr.responseJSON.redirect);
                            resolver({ ok: false, code: 'SESSAO', message: '' });
                            return;
                        }
                        var corpo = xhr.responseJSON;
                        if (!corpo) {
                            try { corpo = JSON.parse(xhr.responseText); } catch (e) { corpo = null; }
                        }
                        resolver(recusa(corpo));
                    }
                });
            });
        }

        function confirmar(titulo, linhas, perigo, ok) {
            var mensagem = linhas.filter(Boolean).join('\n\n');
            var opcoes = { titulo: titulo, perigo: perigo, ok: ok, cancelar: texto('cancel') };
            return confirmarAcao(mensagem, opcoes);
        }

        // Geração e revogação: se o servidor pedir a senha, pergunta e repete o mesmo pedido.
        function enviarProtegido(opcao, campos, extras) {
            return pedir(opcao, Object.assign({}, campos, extras || {})).then(function (resposta) {
                if (resposta.code !== 'REAUTH_REQUIRED' && resposta.code !== 'REAUTH_INVALID') return resposta;
                return pedirSenha(resposta.code === 'REAUTH_INVALID' ? resposta.message : '').then(function (senha) {
                    if (senha === null) return null;
                    return enviarProtegido(opcao, campos, { reautenticacao_senha: senha });
                });
            });
        }

        function tratarFalha(resposta) {
            if (resposta.code === 'SESSAO') return null;
            if (resposta.code === 'REAUTH_BLOCKED') {
                limparLink();
                avisar('erro', resposta.message);
                return alertarEDeslogar(resposta.message);
            }
            var seguir = Promise.resolve();
            // Sem resposta conclusiva ou com conflito, a tela volta a refletir o que o servidor tem.
            if (resposta.code === 'CONVITE_CONFLITO' || resposta.code === 'NETWORK') {
                limparLink();
                seguir = pedir('convite-estado').then(function (atual) {
                    if (atual.ok) atualizar(atual.data);
                });
            }
            return seguir.then(function () {
                avisar('erro', resposta.message);
                $mensagem.trigger('focus');
            });
        }

        function executar(botao, acao) {
            if (ocupado) return;
            ocupar(true);
            $mensagem.prop('hidden', true).text('');
            Promise.resolve(acao()).then(function () {
                ocupar(false);
                // Cancelamento: o foco volta a quem abriu o diálogo.
                if (document.activeElement === document.body) botao.focus();
            }, function (erro) {
                ocupar(false);
                avisar('erro', texto('error-network'));
                console.log(erro);
            });
        }

        function gerar() {
            var prazo = String($('#signup_invite_prazo').val() || '');
            return pedir('convite-previa', { prazo: prazo }).then(function (previa) {
                if (!previa.ok) return tratarFalha(previa);
                if (!previa.data.perfil_valido) {
                    $secao.attr('data-profile-valid', 'false');
                    desenhar();
                    return tratarFalha({ code: 'CONVITE_PERFIL_INELEGIVEL', message: texto('error-profile') });
                }
                var trocando = emVigor();
                return confirmar(texto(trocando ? 'confirm-replace' : 'confirm-generate'), [
                    texto('preview-expires').split('#expira#').join(previa.data.expira_em_texto)
                        + '\n' + texto('preview-profile').split('#perfil#').join(previa.data.perfil_nome),
                    texto('preview-forward'),
                    trocando ? texto('preview-replace') : '',
                    $secao.attr('data-public-open') === 'true' ? texto('public-open-note') : ''
                ], trocando, texto(trocando ? 'replace' : 'generate')).then(function (confirmado) {
                    if (!confirmado) return null;
                    return enviarProtegido('convite-gerar', {
                        prazo: prazo,
                        geracao_esperada: $secao.attr('data-generation')
                    }).then(function (resposta) {
                        if (resposta === null) return null;
                        if (!resposta.ok) return tratarFalha(resposta);
                        limparLink();
                        atualizar(resposta.data);
                        $url.val(resposta.data.url);
                        $resultado.prop('hidden', false);
                        avisar('sucesso', texto('generated'));
                        $url.trigger('focus').trigger('select');
                    });
                });
            });
        }

        function revogar() {
            return confirmar(texto('revoke-title'), [
                texto('revoke-confirm'),
                $secao.attr('data-public-open') === 'true' ? texto('public-open-note') : ''
            ], true, texto('revoke')).then(function (confirmado) {
                if (!confirmado) return null;
                return enviarProtegido('convite-revogar', {
                    geracao_esperada: $secao.attr('data-generation')
                }).then(function (resposta) {
                    if (resposta === null) return null;
                    if (!resposta.ok) return tratarFalha(resposta);
                    limparLink();
                    atualizar(resposta.data);
                    avisar('sucesso', texto('revoked'));
                    $mensagem.trigger('focus');
                });
            });
        }

        $gerar.on('click', function () { executar(this, gerar); });
        $revogar.on('click', function () { executar(this, revogar); });

        $('#signup-invite-copy').on('click', async function () {
            var campo = $url.get(0);
            var copiou = false;
            if (!campo.value) return;
            try {
                await navigator.clipboard.writeText(campo.value);
                copiou = true;
            } catch (erro) {
                campo.focus();
                campo.select();
                try { copiou = document.execCommand('copy') === true; } catch (e) { copiou = false; }
            }
            $copiado.text(texto(copiou ? 'copied' : 'copy-failed'));
        });

        // O link some ao sair da seção ou da página (inclusive ao voltar pelo cache do navegador).
        $('.admin-environment-tab').on('click', function () {
            if ($(this).attr('data-tab') !== 'usuario') limparLink();
        });
        $(window).on('pagehide', limparLink);

        desenhar();
    }

    // Função para mostrar mensagens
    var mensagemTimer = null;
    function showMessage(type, message) {
        var $message = $('#status-message');
        var className = type === 'success'
            ? 'c2fc-nota c2fc-nota-sucesso'
            : type === 'warning' ? 'c2fc-nota c2fc-nota-alerta' : 'c2fc-nota c2fc-nota-erro';

        clearTimeout(mensagemTimer);
        $message.stop(true, true).removeClass().addClass(className).text(message).show();

        // Erros e avisos ficam até a próxima ação; o sucesso some sozinho.
        if (type !== 'success') return;
        mensagemTimer = setTimeout(function () {
            $message.fadeOut();
        }, 5000);
    }
});
