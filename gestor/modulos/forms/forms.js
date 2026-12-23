$(document).ready(function () {
    if ($('#_gestor-interface-visualizar-dados').length) $('.menuForms .item').tab();
    if ($('#_gestor-interface-edit-dados').length === 0 && $('#_gestor-interface-insert-dados').length === 0) return;


    document.addEventListener('click', function (event) {
        var track = event.target.closest('.req222-page .c2fc-chave-trilho');
        if (!track || track.parentElement.tagName === 'LABEL') return;
        var input = track.parentElement.querySelector('input[type="checkbox"]');
        if (input && !input.disabled) input.click();
    });
    var schema = (typeof forms_initial_schema !== 'undefined' && forms_initial_schema) ? forms_initial_schema : {};
    schema.email = schema.email || {};
    schema.redirects = schema.redirects || {};
    schema.redirects.success = schema.redirects.success || {};
    schema.redirects.error = schema.redirects.error || {};
    schema.fields = Array.isArray(schema.fields) ? schema.fields : [];

    var initialHtml = $('textarea.codemirror-html').val() || '';
    var initialCss = $('textarea.codemirror-css').val() || '';
    var previewTimer = null;
    var previewLastSnapshot = null;
    var widgetCodeMirror = null;
    var fieldSortable = null;

    function moduloUrl() {
        var url = String(gestor.raiz || '') + String(gestor.moduloCaminho || '').replace(/^\/+/, '');
        url = url.replace(/([^:])\/{2,}/g, '$1/');
        if (url.charAt(url.length - 1) !== '/') url += '/';
        return url;
    }

    $('.menuForms .item').tab({
        context: '.forms-main-tabs',
        onLoad: function (tabPath) {
            localStorage.setItem(gestor.moduloId + 'formsActiveTab', tabPath);
        }
    });

    function contentFormsTabHandler(tabID) {
        var tab = tabID || localStorage.getItem(gestor.moduloId + 'tabFormContentActive') || 'forms-preview';
        if ($('.menuConteudoForm .item[data-tab="' + tab + '"]').length === 0) tab = 'forms-preview';

        if (!tabID) $('.menuConteudoForm .item').tab('change tab', tab);

        if (tab === 'forms-preview') schedulePreview(true, true);
        if (tab === 'forms-editor' && typeof window.contentPageTabHandler === 'function') window.contentPageTabHandler();
        if (tab === 'forms-widget') updateWidgetCodeTab();
    }

    $('.menuConteudoForm .item').tab({
        context: '.forms-content-tabs',
        onLoad: function (tabPath) {
            localStorage.setItem(gestor.moduloId + 'tabFormContentActive', tabPath);
            contentFormsTabHandler(tabPath);
        }
    });

    var savedTab = localStorage.getItem(gestor.moduloId + 'formsActiveTab');
    if (savedTab && $('.menuForms .item[data-tab="' + savedTab + '"]').length > 0) $('.menuForms .item').tab('change tab', savedTab);

    contentFormsTabHandler();

    $('.checkbox').checkbox();
    $('.dropdown').dropdown();

    hydrateSchema();
    renderFields();
    syncFrameworkFromTemplate();
    setTimeout(function () { schedulePreview(true, true); }, 500);

    var $template = $('#template_id');

    $template.on('change', function () {
        var tid = $(this).val() || '';
        syncFrameworkFromTemplate();

        if (tid.endsWith('-modificado')) {
            if (typeof window.html_editor_set_html === 'function') window.html_editor_set_html(initialHtml);
            if (typeof window.html_editor_set_css === 'function') window.html_editor_set_css(initialCss);
            setTimeout(function () { schedulePreview(true, true); }, 150);
        } else if (tid) {
            loadTemplate(tid);
        } else {
            schedulePreview(false);
        }
    });

    $('#btn-add-form-field').on('click', function () {
        schema.fields.push({
            type: 'text',
            name: nextFieldName(),
            label: '',
            placeholder: '',
            required: false,
            options: []
        });
        renderFields();
        schedulePreview(false);
    });

    $(document).on('input change', '#form_action,#access_max_simple,#access_max,#force_recaptcha,#email_recipients,#email_reply_to,#email_reply_to_name,#email_subject,#email_message_component,#redirect_success_path,#redirect_error_path', function () {
        updateSchemaFromInputs();
        schedulePreview(false);
    });

    $(document).on('input change', '#forms-fields-table input,#forms-fields-table select,#forms-fields-table textarea', function () {
        updateFieldsFromTable();
        schedulePreview(false);
    });

    $(document).on('change', '.forms-field-type', function () {
        var $row = $(this).closest('tr');
        var $options = $row.find('.forms-field-options');
        var val = fieldTypeValue($(this));
        $row.find('.forms-field-placeholder').each(function () { this.placeholder = typePlaceholder(this, val); });
        if (typeUsesOptions(val)) {
            $options.attr('placeholder', optionsPlaceholder(val)).show();
        } else {
            $options.hide().val('');
        }
        updateFieldsFromTable();
        schedulePreview(false);
    });

    $(document).on('click', '.forms-field-remove', function () {
        var idx = parseInt($(this).closest('tr').attr('data-index'), 10);
        if (!isNaN(idx)) schema.fields.splice(idx, 1);
        renderFields();
        schedulePreview(false);
    });

    $(document).on('input', '.forms-field-label', function () {
        var $row = $(this).closest('tr');
        var $name = $row.find('.forms-field-name');
        if ($name.data('manual')) return;
        $name.val(slugify($(this).val()));
    });

    $(document).on('input', '.forms-field-name', function () {
        $(this).data('manual', true);
    });

    window.updatedCodeMirrorHtml = function () { schedulePreview(false); };

    $('form').on('submit', function () {
        updateSchemaFromInputs();
        updateFieldsFromTable();
        var tid = $('#template_id').val() || '';
        if (tid.endsWith('-modificado')) {
            tid = tid.substring(0, tid.length - 11);
            $('#template_id').val(tid);
        }
        schema.template_id = tid;
        $('input[name="fields_schema"]').val(JSON.stringify(schema));
        return true;
    });

    $(document).on('click', '#btn-copy-forms-widget-val', function (e) {
        e.preventDefault();
        copyToClipboard($('#forms-widget-val').val() || '', $(this));
    });

    function hydrateSchema() {
        $('#form_action').val(schema.form_action || '');
        $('#access_max_simple').val(schema.access_max_simple || '');
        $('#access_max').val(schema.access_max || '');
        $('#force_recaptcha').prop('checked', !!schema.force_recaptcha).closest('.checkbox').checkbox(schema.force_recaptcha ? 'check' : 'uncheck');
        $('#email_recipients').val(schema.email.recipients || '');
        $('#email_reply_to').val(schema.email.reply_to || '');
        $('#email_reply_to_name').val(schema.email.reply_to_name || '');
        $('#email_subject').val(schema.email.subject || '');
        $('#email_message_component').val(schema.email.message_component || schema.email.template || '');
        $('#email_message_component').closest('.sig-autocomplete').find('.sig-search-input').val(schema.email.message_component || schema.email.template || '');
        $('#redirect_success_path').val(schema.redirects.success.path || '');
        $('#redirect_error_path').val(schema.redirects.error.path || '');

        if (schema.template_id) {
            var modId = schema.template_id + '-modificado';
            var targetId = $('#template_id option[value="' + modId + '"]').length ? modId : schema.template_id;
            $('#template_id').val(targetId);
            setTimeout(function () { $('#template_id').dropdown('set selected', targetId); }, 50);
        }
        syncHiddenSchema();
    }

    function updateSchemaFromInputs() {
        schema.form_action = $('#form_action').val() || '';
        schema.access_max_simple = $('#access_max_simple').val() || '';
        schema.access_max = $('#access_max').val() || '';
        schema.force_recaptcha = $('#force_recaptcha').is(':checked');
        schema.email = {
            recipients: $('#email_recipients').val() || '',
            reply_to: $('#email_reply_to').val() || '',
            reply_to_name: $('#email_reply_to_name').val() || '',
            subject: $('#email_subject').val() || '',
            message_component: $('#email_message_component').val() || ''
        };
        schema.redirects = {
            success: { type: 'url', path: $('#redirect_success_path').val() || '' },
            error: { type: 'url', path: $('#redirect_error_path').val() || '' }
        };
        var tid = $('#template_id').val() || '';
        schema.template_id = tid.endsWith('-modificado') ? tid.substring(0, tid.length - 11) : tid;
        syncHiddenSchema();
    }

    function renderFields() {
        if (window.lucide) setTimeout(function () { window.lucide.createIcons(); }, 0);
        var $tbody = $('#forms-fields-table tbody');
        $tbody.empty();

        schema.fields.forEach(function (field, idx) {
            $tbody.append(buildFieldRow(field, idx));
        });

        $tbody.find('.checkbox').checkbox();
        $tbody.find('.dropdown').dropdown();
        ensureSortable();
        syncHiddenSchema();
    }

    function buildFieldRow(field, idx) {
        var template = document.querySelector('#field-row-template');
        var row = template.content.querySelector('tr').cloneNode(true);
        row.dataset.index = idx;
        ['label', 'name', 'type', 'placeholder'].forEach(function (key) {
            row.querySelector('.forms-field-' + key).value = field[key] || (key === 'type' ? 'text' : '');
        });
        var options = row.querySelector('.forms-field-options');
        var placeholderInput = row.querySelector('.forms-field-placeholder');
        placeholderInput.placeholder = typePlaceholder(placeholderInput, field.type || 'text');
        options.value = Array.isArray(field.options) ? field.options.join('\n') : (field.options || '');
        options.placeholder = optionsPlaceholder(field.type || 'text');
        options.style.display = typeUsesOptions(field.type || 'text') ? '' : 'none';
        row.querySelector('.forms-field-required').checked = !!field.required;
        // aria-label contextual por linha: dica genérica + nome do campo (atualizado ao digitar)
        var chaveInput = row.querySelector('.forms-field-required');
        var ariaBase = chaveInput.getAttribute('aria-label') || '';
        var nomeInput = row.querySelector('.forms-field-label');
        function ariaLinha() { var n = (nomeInput.value || row.querySelector('.forms-field-name').value || '').trim(); chaveInput.setAttribute('aria-label', n ? ariaBase + ': ' + n : ariaBase); }
        nomeInput.addEventListener('input', ariaLinha);
        ariaLinha();
        return row;
    }

    // Exemplo do tipo no campo Placeholder: `data-<tipo>-placeholder` da linha modelo (ex.: `cpf_cnpj`
    // lê `data-cpf-cnpj-placeholder`). Tipo sem o atributo fica sem exemplo.
    function typePlaceholder(input, type) {
        var key = String(type).replace(/_([a-z])/g, function (m, c) { return c.toUpperCase(); });
        return input.dataset[key + 'Placeholder'] || '';
    }

    function fieldTypeValue($select) {
        var dropdownValue = '';
        if ($select.hasClass('dropdown') && typeof $select.dropdown === 'function') {
            dropdownValue = $select.dropdown('get value');
        }
        return dropdownValue || $select.val() || 'text';
    }

    function updateFieldsFromTable() {
        var fields = [];
        $('#forms-fields-table tbody tr').each(function () {
            var $row = $(this);
            var options = ($row.find('.forms-field-options').val() || '')
                .split(/\r\n|\r|\n/)
                .map(function (v) { return $.trim(v); })
                .filter(function (v) { return v !== ''; });
            fields.push({
                label: $row.find('.forms-field-label').val() || '',
                name: $row.find('.forms-field-name').val() || '',
                type: fieldTypeValue($row.find('.forms-field-type')),
                placeholder: $row.find('.forms-field-placeholder').val() || '',
                options: options,
                required: $row.find('.forms-field-required').is(':checked')
            });
        });
        schema.fields = fields;
        syncHiddenSchema();
    }

    function ensureSortable() {
        var el = document.querySelector('#forms-fields-table tbody');
        if (!el || typeof Sortable === 'undefined' || fieldSortable) return;
        fieldSortable = new Sortable(el, {
            animation: 150,
            handle: '.forms-field-handle',
            onEnd: function () {
                updateFieldsFromTable();
                renderFields();
                schedulePreview(false);
            }
        });
    }

    function loadTemplate(template_id) {
        $.ajax({
            type: 'POST',
            url: moduloUrl(),
            dataType: 'json',
            data: {
                opcao: gestor.moduloOpcao,
                ajax: 'sim',
                ajaxOpcao: 'template-load',
                _csrf_token: (window.gestor && gestor.csrfToken) ? gestor.csrfToken : '',
                params: { template_id: template_id }
            },
            success: function (dados) {
                if (!dados || dados.status !== 'Ok') return;
                gestor.html_editor.framework_css = dados.framework_css || null;
                if (typeof window.html_editor_set_html === 'function') window.html_editor_set_html(dados.html || '');
                if (typeof window.html_editor_set_css === 'function') window.html_editor_set_css(dados.css || '');
                schedulePreview(true, true);
            }
        });
    }

    function syncFrameworkFromTemplate() {
        var framework = $('#template_id option:selected').data('framework') || '';
        if (typeof gestor !== 'undefined' && gestor.html_editor) gestor.html_editor.framework_css = framework;
    }

    function schedulePreview(immediate, force) {
        if (previewTimer) clearTimeout(previewTimer);
        previewTimer = setTimeout(function () { refreshPreview(!!force); }, immediate ? 0 : 500);
    }

    function refreshPreview(force) {
        previewTimer = null;
        updateSchemaFromInputs();
        updateFieldsFromTable();

        var $iframe = $('#iframe-forms-preview');
        if ($iframe.length === 0) return;
        if (typeof window.html_editor_get_html !== 'function' || typeof window.html_editor_get_css !== 'function') {
            setTimeout(function () { schedulePreview(true, true); }, 200);
            return;
        }

        var html = window.html_editor_get_html();
        var css = window.html_editor_get_css();
        var snapshot = JSON.stringify({ html: html, css: css, schema: schema });
        if (!force && snapshot === previewLastSnapshot) return;

        $('.forms-preview-dimmer').addClass('active');

        $.ajax({
            type: 'POST',
            url: moduloUrl(),
            dataType: 'json',
            data: {
                opcao: gestor.moduloOpcao,
                ajax: 'sim',
                ajaxOpcao: 'widget-preview',
                _csrf_token: (window.gestor && gestor.csrfToken) ? gestor.csrfToken : '',
                params: {
                    html: html,
                    css: css,
                    form_id: currentSlug(),
                    fields_schema: JSON.stringify(schema)
                }
            },
            success: function (dados) {
                $('.forms-preview-dimmer').removeClass('active');
                if (!dados || dados.status !== 'Ok') return;
                previewLastSnapshot = snapshot;

                var doc;
                if (typeof window.previewExternalHtmlConteudo === 'function') {
                    doc = window.previewExternalHtmlConteudo({
                        htmlDoUsuario: dados.html || '',
                        cssDoUsuario: css,
                        framework: (gestor.html_editor && gestor.html_editor.framework_css) ? gestor.html_editor.framework_css : 'fomantic-ui'
                    });
                } else {
                    doc = '<!doctype html><html><head><meta charset="utf-8"><style>' + css + '</style></head><body>' + (dados.html || '') + '</body></html>';
                }
                $iframe.attr('srcdoc', doc);
            },
            error: function () { $('.forms-preview-dimmer').removeClass('active'); }
        });
    }

    function syncHiddenSchema() {
        $('input[name="fields_schema"]').val(JSON.stringify(schema));
    }

    $(document).on('input', '.sig-autocomplete .sig-search-input', function () {
        var $box = $(this).closest('.sig-autocomplete');
        var target = $box.data('target');
        var q = $(this).val();
        var $hidden = $box.find('.sig-hidden-value');
        var $results = $box.find('.sig-results');

        $hidden.val(q).trigger('input').trigger('change');

        if (!target || q.length < 1) {
            $hidden.val('').trigger('input').trigger('change');
            $('#email_message_component').val('');
            $results.empty().hide();
            return;
        }

        $.ajax({
            type: 'POST',
            url: moduloUrl(),
            dataType: 'json',
            data: {
                opcao: gestor.moduloOpcao,
                ajax: 'sim',
                ajaxOpcao: 'buscar-' + target,
                _csrf_token: (window.gestor && gestor.csrfToken) ? gestor.csrfToken : '',
                q: q
            },
            success: function (resp) {
                $results.empty();
                if (!resp || !resp.results || !resp.results.length) {
                    $results.append('<div class="result" style="padding:.6em .8em;">' + (isPtBr() ? 'Nenhum resultado' : 'No results') + '</div>');
                } else {
                    resp.results.forEach(function (item) {
                        $('<div class="result" style="cursor:pointer;padding:.6em .8em;border-bottom:1px solid var(--c2fc-pg-t-borda, #eee);"></div>')
                            .text(item.text)
                            .attr('data-id', item.id)
                            .appendTo($results);
                    });
                }
                $results.show();
            }
        });
    });

    $(document).on('click', '.sig-autocomplete .sig-results .result', function () {
        var $box = $(this).closest('.sig-autocomplete');
        var id = $(this).attr('data-id');
        if (!id) return;
        $box.find('.sig-hidden-value').val(id).trigger('input').trigger('change');
        $box.find('.sig-search-input').val($(this).text());
        $box.find('.sig-results').empty().hide();
    });

    $(document).on('click', '.sig-autocomplete .sig-clear', function () {
        var $box = $(this).closest('.sig-autocomplete');
        $box.find('.sig-hidden-value').val('').trigger('input').trigger('change');
        $('#email_message_component').val('');
        $box.find('.sig-search-input').val('');
        $box.find('.sig-results').empty().hide();
    });

    $(document).on('click', function (e) {
        if (!$(e.target).closest('.sig-autocomplete').length) {
            $('.sig-results').empty().hide();
        }
    });

    function updateWidgetCodeTab() {
        if (typeof CodeMirror === 'undefined') {
            setTimeout(updateWidgetCodeTab, 100);
            return;
        }
        var $textarea = $('#forms-widget-code');
        if ($textarea.length === 0) return;

        if (!widgetCodeMirror) {
            var existingWrapper = $textarea.next('.CodeMirror');
            if (existingWrapper.length > 0) widgetCodeMirror = existingWrapper[0].CodeMirror;
        }
        if (!widgetCodeMirror) {
            widgetCodeMirror = CodeMirror.fromTextArea($textarea.get(0), {
                mode: 'htmlmixed',
                htmlMode: true,
                readOnly: true,
                lineNumbers: true,
                lineWrapping: true,
                theme: 'tomorrow-night-bright',
                indentUnit: 4
            });
            widgetCodeMirror.setSize('100%', 800);
        }

        var slug = currentSlug();
        var innerHtml = (typeof window.html_editor_get_html === 'function') ? window.html_editor_get_html() : '';
        var signature = 'forms->render({"form_id": "' + slug + '"})';
        var wrapper = '<!-- widgets#' + signature + ' < -->\n' + innerHtml + '\n<!-- widgets#' + signature + ' > -->';
        widgetCodeMirror.getDoc().setValue(wrapper);
        widgetCodeMirror.refresh();
        $('#forms-widget-val').val('[[widgets#' + signature + ']]');
    }

    function currentSlug() {
        if (typeof gestor !== 'undefined' && gestor.moduloRegistroId) return gestor.moduloRegistroId;
        return isPtBr() ? '[slug-do-formulario]' : '[form-slug]';
    }

    function nextFieldName() {
        return 'field_' + (schema.fields.length + 1);
    }

    function slugify(value) {
        return (value || '')
            .toString()
            .normalize('NFD').replace(/[\u0300-\u036f]/g, '')
            .toLowerCase()
            .replace(/[^a-z0-9_]+/g, '_')
            .replace(/^_+|_+$/g, '');
    }

    function option(value, label, selected) {
        return '<option value="' + value + '"' + (value === selected ? ' selected' : '') + '>' + label + '</option>';
    }

    // Tipos que reaproveitam a caixa "Opções": listas (select/radio/checkbox), valor padrão (hidden)
    // e diretivas de limite (text/textarea: min/max de caracteres; number: min/max/step; date: min/max).
    function typeUsesOptions(type) {
        return ['select', 'radio', 'checkbox', 'hidden', 'text', 'textarea', 'number', 'date'].indexOf(type) !== -1;
    }

    function optionsPlaceholder(type) {
        if (type === 'hidden') return isPtBr() ? 'Valor padrão do campo' : 'Default field value';
        if (type === 'text' || type === 'textarea') return 'min:3\nmax:100';
        if (type === 'number') return 'min:18\nmax:100\nstep:1';
        if (type === 'date') return 'min:2026-01-01\nmax:2026-12-31';
        return isPtBr() ? 'valor:Rótulo\nEx: sp:São Paulo' : 'value:Label\nEx: ny:New York';
    }

    function escapeAttr(value) {
        return escapeHtml(value).replace(/"/g, '&quot;');
    }

    function escapeHtml(value) {
        return $('<div>').text(value || '').html();
    }

    function isPtBr() {
        return (typeof gestor !== 'undefined' && gestor.language === 'pt-br');
    }

    function copyToClipboard(text, $btn) {
        function feedback() {
            var original = $btn.data('original-html');
            if (typeof original === 'undefined') { original = $btn.html(); $btn.data('original-html', original); }
            $btn.html('<i data-lucide="check" class="c2fc-icone icon"></i> ' + (isPtBr() ? 'Copiado!' : 'Copied!'));
            setTimeout(function () { $btn.html(original); }, 1500);
        }
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(feedback, function () { fallbackCopy(text); feedback(); });
        } else {
            fallbackCopy(text);
            feedback();
        }
    }

    function fallbackCopy(text) {
        var temp = document.createElement('textarea');
        temp.value = text;
        temp.setAttribute('readonly', '');
        temp.style.position = 'absolute';
        temp.style.left = '-9999px';
        document.body.appendChild(temp);
        temp.select();
        try { document.execCommand('copy'); } catch (err) { }
        document.body.removeChild(temp);
    }
});
