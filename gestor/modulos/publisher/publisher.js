function c2fPublisherFieldSearch(element, options) {
    if (element.c2fSearchCleanup) element.c2fSearchCleanup();
    const input = element.querySelector('.field-template');
    const results = element.querySelector('.results');
    const controller = new AbortController();
    const signal = controller.signal;
    element.c2fSearchCleanup = () => controller.abort();
    function close() { results.replaceChildren(); results.hidden = true; }
    function render() {
        results.replaceChildren();
        const query = input.value.toLowerCase();
        const matches = options.source.filter(result => result.title.toLowerCase().includes(query));
        matches.forEach(result => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'c2fc-botao';
            button.textContent = result.title;
            button.addEventListener('click', () => {
                input.value = result.title;
                close();
                options.onSelect.call(element, result);
            });
            results.append(button);
        });
        if (!matches.length) results.textContent = options.error.noResults;
        results.hidden = false;
    }
    input.addEventListener('input', render, { signal });
    input.addEventListener('focus', render, { signal });
    input.addEventListener('keydown', event => {
        if (event.key === 'Escape') close();
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            if (results.hidden) render();
            const buttons = results.querySelectorAll('button');
            if (buttons.length) {
                event.preventDefault();
                buttons[event.key === 'ArrowDown' ? 0 : buttons.length - 1].focus();
            }
        }
    }, { signal });
    results.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
            event.preventDefault();
            input.focus();
            close();
            return;
        }
        if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') return;
        const buttons = Array.from(results.querySelectorAll('button'));
        const index = buttons.indexOf(document.activeElement);
        if (index < 0) return;
        event.preventDefault();
        const direction = event.key === 'ArrowDown' ? 1 : -1;
        buttons[(index + direction + buttons.length) % buttons.length].focus();
    }, { signal });
    document.addEventListener('click', event => { if (!element.contains(event.target)) close(); }, { signal });
    close();
}

$(document).ready(function () {
    if ($('#_gestor-interface-edit-dados').length > 0 || $('#_gestor-interface-insert-dados').length > 0) {
        // Inicializar gestor.template se não existir
        if (!gestor.template) {
            gestor.template = {
                fieldSets: { available: [], missing: [], linked: [] },
                currentPublisherFields: [],
                currentTemplateFields: []
            };
        }
        // ===== Ajax Default

        var ajaxDefault = {
            type: 'POST',
            url: gestor.raiz + gestor.moduloCaminho + '/',
            ajaxOpcao: 'ajaxOpcao',
            data: {
                opcao: gestor.moduloOpcao,
                ajax: 'sim'
            },
            dataType: 'json',
            beforeSend: function () {
                loadDimmer(true);
                templateWrapper(true, false);
                msg_erro_resetar(false);
            },
            success: function (dados) {
                switch (dados.status) {
                    case 'Ok':
                        this.successCallback(dados);
                        break;
                    default:
                        this.successNotOkCallback(dados);

                }

                loadDimmer(false);
            },
            error: function (txt) {
                switch (txt.status) {
                    case 401: window.open(gestor.raiz + (txt.responseJSON.redirect ? txt.responseJSON.redirect : "signin/"), "_self"); break;
                    default:
                        console.log('ERROR AJAX - ' + this.ajaxOpcao + ' - Dados:');
                        console.log(txt);
                        loadDimmer(false);
                }
            },
            successCallback: function (response) { },
            successNotOkCallback: function (response) { }
        };

        function loadDimmer(show = true) {
            if (show) {
                $('.template-options-wrapper .dimmer').addClass('active');
            } else {
                $('.template-options-wrapper .dimmer').removeClass('active');
            }
        }

        function msg_erro_resetar(show = true) {
            if (show) {
                $('#error-message').removeClass('hidden');
            } else {
                $('#error-message').addClass('hidden');
            }
        }

        function msg_erro_mostrar(mensagem) {
            $('#error-message-content').text(mensagem);
            msg_erro_resetar(true);
        }

        function templateWrapper(show = true, subwrapper = false) {
            if (show) {
                $('.template-options-wrapper').removeClass('hidden');

                if (subwrapper) {
                    $('#edit-template').removeClass('hidden');
                    $('#clone-template').removeClass('hidden');
                    $('#add-all-fields-btn').removeClass('hidden');
                    $('.template-options-subwrapper').removeClass('hidden');
                } else {
                    $('#edit-template').addClass('hidden');
                    $('#clone-template').addClass('hidden');
                    $('#add-all-fields-btn').addClass('hidden');
                    $('.template-options-subwrapper').addClass('hidden');
                }
            } else {
                $('.template-options-wrapper').addClass('hidden');
                $('#edit-template').addClass('hidden');
                $('#clone-template').addClass('hidden');
                $('#add-all-fields-btn').addClass('hidden');
                $('.template-options-subwrapper').addClass('hidden');
            }
        }

        // ===== Dropdown de Templates

        $('.templateDropdown')
            .dropdown({
                message: {
                    noResults: $('#template-skeletons .msg-nenhum-resultado-dropdown').text()
                },
                onChange: function (value, text, $choice) {
                    setTimeout(function () {
                        templateLoading(value);
                    }, 100);
                }
            });

        // Carregar template inicial se houver
        var initialValue = $('.templateDropdown').dropdown('get value');
        if (initialValue) {
            templateLoading(initialValue);
        }

        function templateLoading(template_id) {
            // Mostrar/esconder template-options-wrapper baseado na seleção
            if (!template_id) {
                templateWrapper(true, false);
                msg_erro_resetar(false);
                $('#edit-template').prop('href', false);
                $('#clone-template').prop('href', false);
                return;
            }

            const ajax = ajaxDefault;

            ajax.ajaxOpcao = 'template-load';
            ajax.data.ajaxOpcao = ajax.ajaxOpcao;
            ajax.data.params = {
                template_id,
                fields_schema: $('input[name="fields_schema"]').val() || '[]'
            };

            ajax.successCallback = function (response) {
                if (response.modelo) {
                    templateWrapper(true, true);
                    // Atualizar nome do template
                    $('#template-name').val(response.modelo.name || '');

                    // Atualizar variáveis globais - apenas campos do template
                    gestor.template.currentTemplateFields = response.campos || [];

                    // Atualizar listas e searches
                    recalculateFieldSets();
                    updateFieldOrderButtons();

                    $('#edit-template').prop('href', gestor.raiz + 'admin-templates/editar/?id=' + template_id);
                    $('#clone-template').prop('href', gestor.raiz + 'admin-templates/clonar/?id=' + template_id);
                }
            };

            ajax.successNotOkCallback = function (response) {
                var msgPrefix = $('#template-skeletons .msg-erro-carregar-template').text();
                var msgUnknown = $('#template-skeletons .msg-erro-desconhecido').text();
                msg_erro_mostrar(msgPrefix + (response.message || msgUnknown));
            };

            $.ajax(ajax);
        }

        // ===== Input delay

        $.input_delay_to_change = function (p) {
            if (!gestor.input_delay) {
                gestor.input_delay = new Array();
                gestor.input_delay_count = 0;
            }

            gestor.input_delay_count++;

            var valor = gestor.input_delay_count;

            gestor.input_delay.push(valor);
            gestor.input_value = p.value;

            setTimeout(function () {
                if (gestor.input_delay[gestor.input_delay.length - 1] == valor) {
                    input_change_after_delay({ value: gestor.input_value, trigger_selector: p.trigger_selector, trigger_event: p.trigger_event });
                }
            }, gestor.input_delay_timeout);
        }

        function input_change_after_delay(p) {
            $(p.trigger_selector).trigger(p.trigger_event, [p.value, gestor.input_delay_params]);

            gestor.input_delay = false;
        }

        function input_delay() {
            if (!gestor.input_delay_timeout) gestor.input_delay_timeout = 400;

        }

        input_delay();

        // ===== Format caminho pré-fixo

        $(document.body).on('keyup', 'input[name="name"],input[name="path_prefix"]', function (e) {
            if (e.which == 9) return false;

            var value = $(this).val();

            $.input_delay_to_change({
                trigger_selector: '#gestor-listener',
                trigger_event: 'caminho-change',
                value: value
            });
        });

        $(document.body).on('caminho-change', '#gestor-listener', function (e, value, p) {
            if (!p) p = {};

            $('input[name="path_prefix"]').val(formatar_url(value));
        });

        function formatar_url(url) {
            url = url.normalize("NFD").replace(/[\u0300-\u036f]/g, ""); // Trocar todos os caracteres com acentos pelos seus similares sem acento.
            url = url.replace(/[^a-zA-Z0-9 \-\/]/g, ''); // Remover todos os caracteres que não são alfanuméricos ou espaço ou traço ou barra.
            url = url.toLowerCase(); // Passar para letras minúsculas
            url = url.trim(); // Remover espaço do início e fim.
            url = url.replace(/\s/g, '-'); // Trocar todos os espaços por traço.
            url = url.replace(/\-{2,}/g, '-'); // Remover a repetição de traços para um único traço.
            url = url.replace(/\/{2,}/g, '/'); // Remover a repetição de barras para uma única barra.

            // Sempre adicionar uma barra no final. Vazio continua vazio (publicador sem prefixo): "/" só quando digitado.
            return url.length > 0 ? url + (url.substr(-1) !== '/' ? '/' : '') : '';
        }

        // ===== Format slug ID

        $(document.body).on('keyup', '.field-label', function (e) {
            if (e.which == 9) return false;

            var parentRow = $(this).closest('.field-row');
            var value = $(this).val();

            $.input_delay_to_change({
                trigger_selector: '#gestor-listener',
                trigger_event: 'slug-change',
                value: { value, parentRow }
            });
        });

        $(document.body).on('slug-change', '#gestor-listener', function (e, value, p) {
            if (!p) p = {};

            var parentRow = value.parentRow;
            var templateId = parentRow.find('.field-template-id').val();
            if (!templateId) {
                var slug = formatar_slug(value.value);
                parentRow.find('.field-id').val(slug);
                parentRow.find('.field-id-display').text(slug);
                recalculateFieldSets();
            }
        });

        function formatar_slug(slug) {
            slug = slug.normalize("NFD").replace(/[\u0300-\u036f]/g, ""); // Trocar todos os caracteres com acentos pelos seus similares sem acento.
            slug = slug.replace(/[^a-zA-Z0-9 \-]/g, ''); // Remover todos os caracteres que não são alfanuméricos ou espaço ou traço.
            slug = slug.toLowerCase(); // Passar para letras minúsculas
            slug = slug.trim(); // Remover espaço do início e fim.
            slug = slug.replace(/\s/g, '-'); // Trocar todos os espaços por traço.
            slug = slug.replace(/\-{2,}/g, '-'); // Remover a repetição de traços para um único traço.

            return slug.length > 0 ? slug : '';
        }

        // ===== Publisher Fields Schema Management

        var schemaContainer = $('#fields-schema-container');
        var addFieldBtn = $('#add-field-btn');
        var hiddenInput = $('input[name="fields_schema"]');
        var fieldIDCounter = 0;
        var initialSchema = (typeof publisher_initial_schema !== 'undefined' && publisher_initial_schema) || {};
        var initialTemplateMap = Array.isArray(initialSchema.template_map)
            ? initialSchema.template_map.filter(function (entry) { return entry && typeof entry === 'object'; }) : [];
        var initialFields = Array.isArray(initialSchema.fields)
            ? initialSchema.fields.filter(function (field) { return field && typeof field === 'object'; }) : [];

        function addFieldRow(data = {}) {
            fieldIDCounter++;

            var id = data.id || 'id-' + fieldIDCounter;
            var name = data.name || data.label || '';
            var description = data.description || '';
            var type = data.type || 'text';
            var mandatory = data.mandatory ? true : false;
            var template_field_id = data.template_field_id || '';

            const rowClone = $('#template-skeletons .field-row-skeleton').clone();
            // REQ-352: o select de tipo vira select UI 3.0 só na cópia. O esqueleto fica num <div> oculto (não
            // <template>); marcado no HTML, ele seria montado na carga e cada .clone() levaria a casca junto,
            // e o .dropdown() logo abaixo montaria uma segunda casca dentro da copiada.
            rowClone.find('.dropdownTemplate').attr('data-c2f-select', '1');

            rowClone.attr('data-id', id);
            rowClone.find('.field-label').val(name);
            rowClone.find('.field-description').val(description);

            // Atualizar validação dinâmica
            const fieldID = 'fieldLabel' + fieldIDCounter;

            rowClone.find('.field-label').attr('data-validate', null);
            rowClone.find('.field-label').attr('name', fieldID);

            const label = rowClone.find('.field-label').parent().find('label').html();

            const formLabelRules = JSON.parse(JSON.stringify(gestor.formLabelRules));

            formLabelRules.rules[0].prompt = formLabelRules.rules[0].prompt.replace(/#label#/g, label + ' - ' + fieldIDCounter);
            formLabelRules.rules[1].prompt = formLabelRules.rules[1].prompt.replace(/#label#/g, label + ' - ' + fieldIDCounter);
            formLabelRules.rules[2].prompt = formLabelRules.rules[2].prompt.replace(/#label#/g, label + ' - ' + fieldIDCounter);

            // Preencher dados
            rowClone.find('.field-id').val(id);
            rowClone.find('.field-type').val(type);
            if (mandatory) {
                rowClone.find('.field-mandatory').prop('checked', true);
            }
            rowClone.find('.field-template-id').val(template_field_id);
            if (template_field_id) {
                rowClone.find('.field-id').val(template_field_id);
                rowClone.find('.field-id-display').text(template_field_id).addClass('teal');
                // Pré-preencher a busca do campo do modelo com a variável formatada
                rowClone.find('.field-template').val('[[publisher#' + type + '#' + template_field_id + ']]');
            } else {
                rowClone.find('.field-id-display').text(formatar_slug(name.length > 0 ? name : id));
            }

            schemaContainer.append(rowClone);
            if (window.lucide) window.lucide.createIcons();

            // Inicializar dropdowns, search e checkbox.

            $('.interfaceFormPadrao').form('add rule', fieldID, formLabelRules);

            rowClone.find('.dropdownTemplate').removeClass('dropdownTemplate').addClass('dropdown');

            if (template_field_id) {
                rowClone.find('.dropdown').addClass('disabled').prop('disabled', true);
            }

            rowClone.find('.dropdown').dropdown({
                onChange: function (value, text, $choice) {
                    recalculateFieldSets();
                }
            });
            rowClone.find('.checkbox').checkbox();

            // Atualizar searches e recalcular
            recalculateFieldSets();
            updateFieldOrderButtons();
        }

        function updateFieldLists() {
            // Campos Disponíveis: mostrar nome do campo do template
            $('#available-fields-list').html(gestor.template.fieldSets.available.map(f => `<div class="item"><kbd class="c2fc-selo">[[publisher#${f.type}#${f.id}]]</kbd></div>`).join('') || `<div class="item" style="color:var(--c2fc-pg-t-tx-4,#999)">${$('#template-skeletons .msg-nenhum-campo-template').text()}</div>`);
            // Campos Ausentes: mostrar variável do publisher sem vinculação
            $('#missing-fields-list').html(gestor.template.fieldSets.missing.map(pf => `<div class="item"><kbd class="c2fc-selo">[[publisher#${pf.type}#${pf.id}]]</kbd></div>`).join('') || `<div class="item" style="color:var(--c2fc-pg-t-tx-4,#999)">${$('#template-skeletons .msg-nenhum-campo-publisher').text()}</div>`);
            // Campos Vinculados: mostrar variável do template => publisher
            $('#linked-fields-list').html(gestor.template.fieldSets.linked.map(pf => {
                return `<div class="item"><kbd class="c2fc-selo c2fc-selo-ativo">[[publisher#${pf.type}#${pf.id}]]</kbd></div>`;
            }).join('') || `<div class="item" style="color:var(--c2fc-pg-t-tx-4,#999)">${$('#template-skeletons .msg-nenhum-campo-vinculado').text()}</div>`);
        }

        function updateFieldTemplateSearches() {
            const container = $('#fields-schema-container');

            container.find('.field-template').closest('.search').each(function () {
                c2fPublisherFieldSearch(this, {
                    minCharacters: 0,
                    cache: false,
                    error: {
                        noResults: $('#template-skeletons .msg-nenhum-resultado-dropdown').text(),
                        noResultsHeader: $('#template-skeletons .msg-sem-resultados').text()
                    },
                    source: gestor.template.fieldSets.available.map(f => ({ title: `[[publisher#${f.type}#${f.id}]]`, value: f.id })),
                    onSelect: function (result, response) {
                        $(this).closest('.field-row').find('.field-template-id').val(result.value);
                        $(this).val(result.title);

                        // Setar ID do publisher = ID do template
                        $(this).closest('.field-row').find('.field-id').val(result.value);
                        $(this).closest('.field-row').find('.field-id-display').text(result.value).addClass('teal');

                        // Atualizar o tipo do campo com o tipo do template selecionado
                        const templateField = gestor.template.currentTemplateFields.find(tf => tf.id === result.value);
                        if (templateField) {
                            $(this).closest('.field-row').find('.field-type').addClass('disabled').prop('disabled', true);
                            $(this).closest('.field-row').find('.field-type').dropdown('refresh');
                            $(this).closest('.field-row').find('.field-type').dropdown('set selected', templateField.type);
                        }

                        recalculateFieldSets();
                    }
                });

                $(this).find('.remove.icon').off('mouseup tap');
                $(this).find('.remove.icon').on('mouseup tap', function (e) {
                    if (e.which != 1 && e.which != 0 && e.which != undefined) return false;

                    var parentRow = $(this).closest('.field-row');
                    parentRow.find('.field-template-id').val('');
                    parentRow.find('.field-template').val('');
                    // Voltar a usar Label para ID
                    var label = parentRow.find('.field-label').val();
                    var slug = formatar_slug(label || parentRow.attr('data-id'));
                    parentRow.find('.field-id').val(slug);
                    parentRow.find('.field-id-display').text(slug).removeClass('teal');
                    parentRow.find('.field-type').removeClass('disabled').prop('disabled', false);
                    parentRow.find('.field-type').dropdown('refresh');
                    recalculateFieldSets();
                });

                // Preencher o prompt se já houver um template_field_id definido
                var currentTemplateId = $(this).closest('.field-row').find('.field-template-id').val();
                if (currentTemplateId) {
                    var tm = initialTemplateMap.find(tm => tm.id === currentTemplateId);
                    if (tm) {
                        $(this).find('.prompt').val(tm.variable);
                    } else {
                        var fieldType = $(this).closest('.field-row').find('.field-type').dropdown('get value') || 'text';
                        $(this).find('.prompt').val('[[publisher#' + fieldType + '#' + currentTemplateId + ']]');
                    }
                }
            });
        }

        function recalculateFieldSets() {
            const container = $('#fields-schema-container');
            // Ler campos do publisher diretamente do DOM
            var publisherFields = [];
            container.find('.field-row').each(function () {
                var id = $(this).find('.field-id').val();
                var type = $(this).find('.field-type').dropdown('get value');
                var template_field_id = $(this).find('.field-template-id').val();
                if (id) {
                    publisherFields.push({ id: id, type: type, template_field_id: template_field_id });
                }
            });

            // Campos vinculados: campos do publisher que têm template_field_id
            var linkedPublisherFields = publisherFields.filter(pf => pf.template_field_id);
            var linkedTemplateIds = linkedPublisherFields.map(pf => pf.template_field_id);

            // Campos Disponíveis: campos do template que NÃO estão vinculados
            gestor.template.fieldSets.available = gestor.template.currentTemplateFields.filter(f => !linkedTemplateIds.includes(f.id));

            // Campos Ausentes: campos do publisher que NÃO têm vinculação
            gestor.template.fieldSets.missing = publisherFields.filter(pf => !pf.template_field_id);

            // Campos Vinculados: campos do publisher que TÊM vinculação
            gestor.template.fieldSets.linked = linkedPublisherFields;

            updateFieldLists();
            updateFieldTemplateSearches();
        }

        function updateFieldOrderButtons() {
            const container = $('#fields-schema-container');
            container.find('.field-row').each(function () {
                const row = $(this);
                const upBtn = row.find('.move-up-btn');
                const downBtn = row.find('.move-down-btn');

                // Verificar se há field-row anterior
                if (row.prev('.field-row').length > 0) {
                    upBtn.removeClass('hidden');
                } else {
                    upBtn.addClass('hidden');
                }

                // Verificar se há field-row posterior
                if (row.next('.field-row').length > 0) {
                    downBtn.removeClass('hidden');
                } else {
                    downBtn.addClass('hidden');
                }
            });
        }

        // Helper: gera um rótulo amigável a partir de um id (ex: lista_signatarios -> Lista Signatarios)
        function generateLabelFromId(id) {
            if (!id) return '';
            return id.replace(/_/g, ' ')
                .replace(/\b\w/g, char => char.toUpperCase());
        }

        // Add Button
        addFieldBtn.on('click', function (e) {
            e.preventDefault();
            addFieldRow();
        });

        // Add All Fields Button - instancia em lote os campos do modelo ainda não vinculados
        $('#add-all-fields-btn').on('click', function (e) {
            if (e.which != 1 && e.which != 0 && e.which != undefined) return false;

            // Forçar recálculo para obter a lista mais recente de campos disponíveis
            recalculateFieldSets();

            var availableFields = (gestor.template.fieldSets.available || []).slice();
            availableFields.forEach(function (f) {
                addFieldRow({
                    id: f.id,
                    name: generateLabelFromId(f.id),
                    type: f.type,
                    template_field_id: f.id
                });
            });
        });

        // Remove Button
        $(document).on('click', '.remove-field-btn', function () {
            const row = $(this).closest('.field-row');

            const fieldID = row.find('.field-label').attr('name');
            $('.interfaceFormPadrao').form('remove fields', fieldID);

            row.find('.search').each(function () { if (this.c2fSearchCleanup) this.c2fSearchCleanup(); });
            row.remove();
            recalculateFieldSets();
            updateFieldOrderButtons();
        });

        // Move Up Button
        $(document).on('click', '.move-up-btn', function () {
            const row = $(this).closest('.field-row');
            const prevRow = row.prev('.field-row');
            if (prevRow.length > 0) {
                prevRow.before(row);
                recalculateFieldSets();
                updateFieldOrderButtons();
            }
        });

        // Move Down Button
        $(document).on('click', '.move-down-btn', function () {
            const row = $(this).closest('.field-row');
            const nextRow = row.next('.field-row');
            if (nextRow.length > 0) {
                nextRow.after(row);
                recalculateFieldSets();
                updateFieldOrderButtons();
            }
        });

        // Load Initial Data
        if (initialFields.length) {
            // Wait for DOM slightly or just run
            initialFields.forEach(function (field) {
                // Verificar se está mapeado no template_map
                var isMapped = initialTemplateMap.some(tm => tm.id === field.id && tm.linked_template);
                if (isMapped) {
                    field.template_field_id = field.id; // Como ID é compartilhado
                }
                addFieldRow(field);
            });
            recalculateFieldSets();
            updateFieldOrderButtons();
        }

        // Intercept Form Submit
        // We use a general listener on the form submit
        $('.interfaceFormPadrao').on('submit', function () {
            var schema = {
                fields: [],
                template_map: []
            };
            $('.field-row').each(function () {
                var row = $(this);
                // Get dropdown value correctly from select or semantic ui 
                var typeVal = row.find('.field-type').dropdown('get value');

                var field = {
                    id: row.find('.field-id').val(),
                    label: row.find('.field-label').val(),
                    description: row.find('.field-description').val(),
                    type: typeVal,
                    mandatory: row.find('.field-mandatory').is(':checked')
                };
                if (field.id && field.label) {
                    schema.fields.push(field);

                    const template_field_id = row.find('.field-template-id').val()

                    // Adicionar ao template_map
                    schema.template_map.push({
                        id: field.id,
                        variable: `[[publisher#${field.type}#${field.id}]]`,
                        found_template: gestor.template.currentTemplateFields ? gestor.template.currentTemplateFields.some(tf => tf.id === field.id) : false,
                        linked_template: (template_field_id ? true : false)
                    });
                }
            });

            // Adicionar campos do template não vinculados
            if (gestor.template.currentTemplateFields) {
                gestor.template.currentTemplateFields.forEach(f => {
                    if (!schema.template_map.some(tm => tm.id === f.id)) {
                        schema.template_map.push({
                            id: f.id,
                            variable: `[[publisher#${f.type}#${f.id}]]`,
                            found_template: true,
                            linked_template: false
                        });
                    }
                });
            }

            hiddenInput.val(JSON.stringify(schema));

            return true;
        });

    }
});
