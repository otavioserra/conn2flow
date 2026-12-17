// REQ-367: documentos e CEP. Os vetores são os mesmos do PHPUnit (FormsDocumentosReq367Test).
import { readFileSync } from 'node:fs';
import { afterEach, describe, expect, it, vi } from 'vitest';

const source = readFileSync('gestor/assets/interface/formulario.js', 'utf8');
const admin = readFileSync('gestor/modulos/forms/forms.js', 'utf8');
const jquerySource = readFileSync('gestor/assets/vendor/jquery/3.7.1/jquery.min.js', 'utf8');
const vectors = JSON.parse(readFileSync('tests/Fixtures/req367-documentos.json', 'utf8'));
const blanks = JSON.parse(readFileSync('tests/Fixtures/req367-vazios.json', 'utf8'));
const types = Object.keys(vectors);

const lib = new Function(
  source.slice(source.indexOf('function isDocumentType('), source.indexOf('function validateField(')) +
  '\nreturn { isDocumentType, normalizeDocument, isValidDocument };')();

// Monta o controlador real, com jQuery real, sobre um formulário de um campo.
function mount(type, { required = false, prompts = { [type]: 'Inválido: #label#', empty: 'Obrigatório: #label#' } } = {}) {
  const $ = new Function('module', 'exports', jquerySource + '\nreturn module.exports;')({ exports: {} }, {});
  globalThis.$ = globalThis.jQuery = $;
  $.fn.ready = function (fn) { fn(); return this; };
  document.body.innerHTML = `<form class="conn2flow-form" data-form-id="f"><div class="conn2flow-form-field"><input type="${type === 'tel' ? 'tel' : 'text'}" name="doc"></div><button type="submit">ok</button></form>`;
  globalThis.gestor.form = { f: { formId: 'f', fields: [{ type, name: 'doc', label: 'Documento', required }], prompts, ui: {} } };
  new Function(source)();
  const el = document.querySelector('input[name="doc"]');
  el.focus();
  const fire = (inputType, isComposing = false) => {
    const event = new Event('input', { bubbles: true });
    event.inputType = inputType;
    event.isComposing = isComposing;
    el.dispatchEvent(event);
  };
  // Reproduzem o que o navegador faz no valor antes de disparar `input`.
  const replace = (start, end, text, inputType) => {
    el.value = el.value.slice(0, start) + text + el.value.slice(end);
    el.setSelectionRange(start + text.length, start + text.length);
    fire(inputType);
  };
  return {
    el,
    type: (text) => [...text].forEach((c) => replace(el.selectionStart, el.selectionEnd, c, 'insertText')),
    paste: (text) => replace(0, el.value.length, text, 'insertFromPaste'),
    backspace: (n = 1) => { while (n--) replace(Math.max(0, el.selectionStart - 1), el.selectionEnd, '', 'deleteContentBackward'); },
    del: (n = 1) => { while (n--) replace(el.selectionStart, el.selectionEnd + 1, '', 'deleteContentForward'); },
    // Composição (teclado Android/IME): cada tecla reescreve o trecho em composição inteiro.
    compose: (text, { inputAfterEnd = false } = {}) => {
      const [before, after] = [el.value.slice(0, el.selectionStart), el.value.slice(el.selectionEnd)];
      for (let i = 1; i <= text.length; i++) {
        el.value = before + text.slice(0, i) + after;
        el.setSelectionRange(before.length + i, before.length + i);
        fire('insertCompositionText', true);
        expect(el.value).toBe(before + text.slice(0, i) + after); // ninguém mexe no texto durante a composição
      }
      el.dispatchEvent(new Event('compositionend', { bubbles: true }));
      const settled = [el.value, el.selectionStart];
      if (inputAfterEnd) { fire('insertCompositionText'); expect([el.value, el.selectionStart]).toEqual(settled); }
    },
    caret: (pos) => el.setSelectionRange(pos, pos),
    blur: () => el.dispatchEvent(new Event('blur')),
    message: () => document.querySelector('.error-msg')?.textContent
  };
}

afterEach(() => { delete globalThis.gestor.form; });

describe('REQ-367 validação', () => {
  it.each(types)('%s: válidos ficam canônicos e revalidam', (type) => {
    expect(lib.isDocumentType(type)).toBe(true);
    Object.entries(vectors[type].validos).forEach(([raw, canonical]) => {
      expect(lib.isValidDocument(type, raw), raw).toBe(true);
      expect(lib.normalizeDocument(type, raw)).toBe(canonical);
      expect(lib.isValidDocument(type, canonical)).toBe(true);
      expect(lib.normalizeDocument(type, canonical)).toBe(canonical);
    });
  });

  it.each(types)('%s: inválidos são recusados e não viram vazio', (type) => {
    vectors[type].invalidos.forEach((raw) => {
      const value = lib.normalizeDocument(type, raw);
      expect(value, raw).not.toBe('');
      expect(lib.isValidDocument(type, value), raw).toBe(false);
    });
    blanks.forEach((raw) => expect(lib.normalizeDocument(type, raw), JSON.stringify(raw)).toBe(''));
  });

  it.each(types)('%s: opcional vazio passa, obrigatório vazio e preenchido inválido não', (type) => {
    let field = mount(type);
    field.blur();
    expect(field.message()).toBeUndefined();

    field = mount(type, { required: true });
    field.blur();
    expect(field.message()).toBe('Obrigatório: Documento');

    field = mount(type);
    field.type('1');
    expect(field.message()).toBeUndefined(); // digitando, ainda sem erro
    field.blur();
    expect(field.message()).toBe('Inválido: Documento');
    field.paste(Object.keys(vectors[type].validos)[0]); // corrigir limpa o erro na hora
    expect(field.message()).toBeUndefined();
  });

  it('sem a mensagem publicada, mostra o rótulo em vez de erro vazio', () => {
    const field = mount('cpf', { prompts: {} });
    field.type('1');
    field.blur();
    expect(field.message()).toBe('Documento');
  });
});

describe('REQ-367 máscara', () => {
  it.each(types)('%s: digitação e colagem, com e sem pontuação', (type) => {
    Object.entries(vectors[type].validos).forEach(([raw, canonical]) => {
      const field = mount(type);
      field.type(raw);
      expect(field.el.value).toBe(canonical);
      expect(field.el.selectionStart).toBe(canonical.length);
      field.paste(raw);
      expect(field.el.value).toBe(canonical);
      field.type('7'); // campo cheio não cresce
      if (type !== 'cpf_cnpj' || canonical.length > 14) expect(field.el.value).toBe(canonical);
    });
  });

  it.each(types)('%s: Backspace e Delete esvaziam o campo sem travar', (type) => {
    const [raw, canonical] = Object.entries(vectors[type].validos)[0];
    const field = mount(type);
    field.paste(raw);
    field.backspace(canonical.length);
    expect(field.el.value).toBe('');
    field.paste(raw);
    field.caret(0);
    field.del(canonical.length);
    expect(field.el.value).toBe('');
  });

  it('cpf_cnpj alterna na 12ª posição, volta ao apagar e troca com letra', () => {
    const field = mount('cpf_cnpj');
    field.type('11222333000');
    expect(field.el.value).toBe('112.223.330-00');
    field.type('1');
    expect(field.el.value).toBe('11.222.333/0001');
    field.type('81');
    expect(field.el.value).toBe('11.222.333/0001-81');
    field.backspace(3);
    expect(field.el.value).toBe('112.223.330-00');
    expect(field.el.selectionStart).toBe(14);
    field.paste('12a');
    expect(field.el.value).toBe('12.A');
    field.backspace();
    field.type('345');
    expect(field.el.value).toBe('123.45');
  });

  it('edição no meio mantém o cursor junto do caractere digitado', () => {
    const field = mount('cpf');
    field.paste('1245678909');
    field.caret(2);
    field.type('3');
    expect(field.el.value).toBe('123.456.789-09');
    expect(field.el.selectionStart).toBe(3);
    field.caret(4); // logo depois do primeiro ponto
    field.backspace(2); // o primeiro pula o ponto, o segundo apaga o 3
    expect(field.el.value).toBe('124.567.890-9');
    expect(field.el.selectionStart).toBe(2);
  });

  it('campo cheio descarta o que entra no meio, não o final já digitado', () => {
    const field = mount('cpf');
    field.paste('12345678909');
    field.caret(5);
    field.type('0');
    expect(field.el.value).toBe('123.456.789-09');
    expect(field.el.selectionStart).toBe(5);
  });

  it.each(types)('%s: composição (IME) só recebe máscara quando termina', (type) => {
    Object.entries(vectors[type].validos).forEach(([raw, canonical]) => {
      [false, true].forEach((inputAfterEnd) => {
        const field = mount(type);
        field.compose(raw, { inputAfterEnd });
        expect(field.el.value).toBe(canonical);
        expect(field.el.selectionStart).toBe(canonical.length);
      });
    });
  });

  it('composição em campo já marcado com erro não é reescrita e limpa o erro ao terminar', () => {
    const field = mount('cnpj');
    field.type('12a');
    field.blur();
    expect(field.message()).toBe('Inválido: Documento');
    field.caret(field.el.value.length);
    field.compose('bc34501de35');
    expect(field.el.value).toBe('12.ABC.345/01DE-35');
    expect(field.message()).toBeUndefined();
  });

  it('telefone mantém a máscara própria, também durante a composição', () => {
    const field = mount('tel');
    document.querySelector('input[name="doc"]').value = '11987654321';
    const event = new Event('input', { bubbles: true });
    event.isComposing = true;
    field.el.dispatchEvent(event);
    expect(field.el.value).toBe('(11) 98765-4321');
  });

  it('não altera campos comuns', () => {
    const field = mount('text');
    field.type('12345678909');
    expect(field.el.value).toBe('12345678909');
  });
});

describe('REQ-367 editor do módulo forms', () => {
  it.each(['pt-br', 'en'])('%s: tipos recarregam selecionados, com exemplo e sem opções', (lang) => {
    document.body.innerHTML = readFileSync(`gestor/modulos/forms/resources/${lang}/pages/forms-editar/forms-editar.html`, 'utf8');
    const cut = (from, to) => admin.slice(admin.indexOf(from), admin.indexOf(to));
    const build = new Function('document', 'optionsPlaceholder',
      cut('    function buildFieldRow(', '    function fieldTypeValue(') + cut('    function typeUsesOptions(', '    function optionsPlaceholder(') +
      '\nreturn buildFieldRow;')(document, vi.fn(() => ''));
    types.forEach((type) => {
      const row = build({ type, name: 'doc', label: 'Doc' }, 0);
      expect(row.querySelector('.forms-field-type').value).toBe(type);
      expect(row.querySelector('.forms-field-placeholder').placeholder).toBe(`@[[field-placeholder-${type.replace('_', '-')}]]@`);
      expect(row.querySelector('.forms-field-options').style.display).toBe('none');
    });
    expect(build({ type: 'text', name: 't' }, 0).querySelector('.forms-field-placeholder').placeholder).toBe('');
  });
});
