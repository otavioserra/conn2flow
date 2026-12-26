import { readFileSync } from 'node:fs';
import { afterEach, describe, expect, it, vi } from 'vitest';

// REQ-439: editar uma variável, cancelar e trocar o tipo devolvem o texto igual ao gravado.
// `C2F_REQ439_JS` aponta outro arquivo, para rodar o mesmo roteiro sobre outra versão do código.
const jquery = readFileSync('gestor/assets/vendor/jquery/3.7.1/jquery.min.js', 'utf8');
const $ = new Function('module', 'exports', jquery + '\nreturn module.exports;')({ exports: {} }, {});
const script = readFileSync(process.env.C2F_REQ439_JS || 'gestor/assets/configuracao/configuracao.js', 'utf8');
const editor = readFileSync('gestor/assets/interface/editor-texto.js', 'utf8');
const componente = (id) => readFileSync(`gestor/resources/pt-br/components/${id}/${id}.html`, 'utf8');
const texto = (v) => v.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/\[/g, '&#91;');

const TEXTOS = ['a & b', '<', '&amp;', '&nbsp;', '[x]', '</textarea><b title="t">x</b> &lt; $1'];
const TIPOS = ['text', 'editor-texto', 'css', 'js', 'html'];
const originais = { CodeMirror: globalThis.CodeMirror, gestor: globalThis.gestor };

function montar(sufixo, tipo, valor, extra = {}) {
  const v = { id: 'nome', descricao: '', grupo: '', ...extra };
  const campos = componente('configuracao-campos' + sufixo);
  const campo = campos.match(new RegExp(`<!-- ${tipo} < -->([\\s\\S]*?)<!-- ${tipo} > -->`))[1];
  const trocar = (html, mapa) => html.replace(/#[a-z-]+#/gi, (m) => (m in mapa ? mapa[m] : m));
  document.body.innerHTML = trocar(componente('configuracao-widget' + sufixo), {
    '#variavelID#': '7', '#variavelNum#': '0', '#variavelTipo#': tipo, '#ref-num#': '0', '#ref-valor#': '7', '#variaveis-total#': '1',
    '#variavelNome#': texto(v.id), '#variavelDescricao#': texto(v.descricao), '#variavelGrupo#': texto(v.grupo),
    '#variavelValor#': trocar(campo, { '#value-num#': '0', '#value-valor#': texto(valor) }), '#campos-modelos#': campos,
    '#select-tipo#': '<select class="tipo" data-c2f-select><option></option>' + [...TIPOS, 'string'].map((t) => `<option>${t}</option>`).join('') + '</select>',
  });
  // Como configuracao_administracao(): o controle vem antes do widget.
  document.body.insertAdjacentHTML('afterbegin', '<input type="hidden" id="variaveis-ids" value="7"><input type="hidden" id="variaveis-excluidas" value="">');
  globalThis.gestor = { ...originais.gestor, configuracao: {} };
  // Como o real: parte do valor do campo e o devolve ao formulário.
  globalThis.CodeMirror = window.CodeMirror = { fromTextArea: (el) => ({ setSize() {}, getValue: () => el.value }) };
  $.fn.calendar = $.fn.popup = $.fn.mask = $.fn.checkbox = function () { return this; };
  window.$ = window.jQuery = globalThis.$ = globalThis.jQuery = $;
  const pronto = vi.spyOn($.fn, 'ready').mockImplementation((f) => { f.call(document, $); return $(document); });
  new Function('$', 'jQuery', script)($, $);
  pronto.mockRestore();
}

const tocar = (seletor) => $(seletor).first().trigger('mouseup');
const valorDe = (seletor) => document.querySelector(seletor + ' .variavelValor .campo').value;

afterEach(() => {
  $(document.body).off();
  delete window.EditorTexto;
  globalThis.CodeMirror = window.CodeMirror = originais.CodeMirror;
  globalThis.gestor = originais.gestor;
});

describe.each([['clássica', ''], ['tailwind', '-tailwind']])('tela %s', (_, sufixo) => {
  describe.each(TIPOS)('valor do tipo %s', (tipo) => {
    it.each(TEXTOS)('Editar, Cancelar e Editar de novo mantêm %j', (valor) => {
      montar(sufixo, tipo, valor);
      expect(valorDe('.variavelCont')).toBe(valor);
      for (let volta = 0; volta < 2; volta++) {
        tocar('.variavelCont .variavelBtnEditar');
        expect(document.querySelector('.variavelCont')).toBeNull();
        expect(valorDe('.variaveisCont .editar')).toBe(valor);
        expect(document.querySelectorAll('.variaveisCont .editar .variavelValor b')).toHaveLength(0);
        tocar('.variaveisCont .editar .editarBtnCancelar');
        expect(valorDe('.variavelCont')).toBe(valor);
      }
    });

    it('trocar o tipo mantém o valor', () => {
      const valor = TEXTOS.join(' ');
      montar(sufixo, tipo, valor);
      tocar('.variavelCont .variavelBtnEditar');
      const outro = tipo === 'text' ? 'html' : 'text';
      $('.variaveisCont .editar select.tipo').val(outro).trigger('change');
      expect(document.querySelector('.variaveisCont .editar .variavelValor .campo').classList.contains(outro)).toBe(true);
      expect(valorDe('.variaveisCont .editar')).toBe(valor);
    });
  });

  it('o editor de texto lê o campo, com a biblioteca dele na página', () => {
    vi.spyOn(console, 'warn').mockImplementation(() => {});
    new Function(editor)();
    expect(window.EditorTexto).toBeTruthy();
    montar(sufixo, 'editor-texto', '<p>a &amp; b&nbsp;[x]</p>');
    tocar('.variavelCont .variavelBtnEditar');
    expect(valorDe('.variaveisCont .editar')).toBe('<p>a &amp; b&nbsp;[x]</p>');
  });

  it.each(TEXTOS)('nome, grupo e descrição chegam iguais ao formulário: %j', (valor) => {
    montar(sufixo, 'string', valor, { id: valor + '1', grupo: valor + '2', descricao: valor + '3' });
    tocar('.variavelCont .variavelBtnEditar');
    const campo = (c) => document.querySelector('.variaveisCont .editar input.' + c);
    expect([campo('identificador').value, campo('grupo').value, campo('descricao').value]).toEqual([valor + '1', valor + '2', valor + '3']);
    expect(campo('variavelReferencia').value).toBe('7');
  });

  it('grupo e descrição vazios continuam vazios', () => {
    montar(sufixo, 'text', '');
    tocar('.variavelCont .variavelBtnEditar');
    for (const c of ['grupo', 'descricao']) expect(document.querySelector('.variaveisCont .editar input.' + c).value).toBe('');
    expect(valorDe('.variaveisCont .editar')).toBe('');
  });

  // BL-022: a exclusão é declarada ao servidor; o que só sai da tela (cancelar) não é.
  it('excluir declara o id; cancelar a edição ou a inclusão não', async () => {
    const excluidas = () => document.querySelector('#variaveis-excluidas').value;
    montar(sufixo, 'string', 'v');
    tocar('.variavelCont .variavelBtnEditar');
    tocar('.variaveisCont .editar .editarBtnCancelar');
    tocar('.variavelBtnAdicionar');
    tocar('.variaveisCont .adicionar .adicionarBtnCancelar');
    expect(excluidas()).toBe('');

    let responder = false;
    window.c2fControles = { dialogo: { confirmar: () => Promise.resolve(responder) } };
    $.fn.modal = function (o) { if (o && o.onApprove && responder) o.onApprove(); return this; };
    tocar('.variavelCont .variavelBtnExcluir');
    await Promise.resolve();
    expect(excluidas()).toBe('');
    expect(document.querySelector('.variavelCont')).not.toBeNull();

    responder = true;
    tocar('.variavelCont .variavelBtnExcluir');
    await Promise.resolve();
    expect(excluidas()).toBe('7');
    expect(document.querySelector('.variavelCont')).toBeNull();
    expect(document.querySelector('[name="ref-0"]')).toBeNull();
    delete window.c2fControles;
  });

  it('copiar o nome leva o texto', () => {
    const writeText = vi.fn();
    vi.stubGlobal('navigator', { clipboard: { writeText } });
    montar(sufixo, 'string', 'v', { id: 'a & b' });
    tocar('.variavelCont .variavelNome');
    expect(writeText).toHaveBeenCalledWith('a & b');
    vi.unstubAllGlobals();
  });
});
