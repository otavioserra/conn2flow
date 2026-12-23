import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import vm from 'node:vm';
import { beforeEach, describe, expect, it } from 'vitest';

/** REQ-401: que campo a regra do PHP alcança no formulário Tailwind. C2F_REQ401_JS aponta outra cópia do runtime. */
const FONTE = process.env.C2F_REQ401_JS || resolve(process.cwd(), 'gestor/assets/interface/interface-tailwind.js');
const obrigatorio = (prompt, identifier) => ({ ...(identifier && { identifier }), rules: [{ type: 'notEmpty', prompt }] });

describe('REQ-401: identificador da regra na validação do navegador', () => {
  let T;
  const formulario = (html) => {
    document.body.insertAdjacentHTML('beforeend', `<form data-c2f-form="tailwind">${html}<div data-c2f-form-erros class="hidden"></div></form>`);
    return document.querySelector('form:last-of-type');
  };
  const erros = (html, regras) => T.validarFormulario(formulario(html), regras);
  const enviar = (f) => {
    const evento = new window.Event('submit', { bubbles: true, cancelable: true });
    f.dispatchEvent(evento);
    return evento.defaultPrevented;
  };

  beforeEach(() => {
    document.body.innerHTML = '';
    window.gestor = { raiz: '/', interface: {} };
    vm.runInThisContext(readFileSync(FONTE, 'utf8'), { filename: 'interface-tailwind.js' });
    T = window.gestorInterfaceTailwind;
  });

  it('acha pelo identificador, por name e por id, quando `campo` não existe no formulário', () => {
    const regras = { nome: obrigatorio('Nome', 'pagina-nome') };
    expect(erros('<input name="pagina-nome" value="">', regras)).toEqual(['Nome']);
    expect(erros('<input name="outro" id="pagina-nome" value="">', regras)).toEqual(['Nome']);
    expect(erros('<input name="pagina-nome" value="Início">', regras)).toEqual([]);
  });

  it('a regra que já achava `campo` (name, depois id) continua nele, com ou sem identificador presente', () => {
    const regras = { nome: obrigatorio('Nome', 'outro') };
    expect(erros('<input name="outro" value=""><input name="nome" value="ok">', regras)).toEqual([]);
    expect(erros('<input name="outro" value="ok"><input id="nome" name="x" value="">', regras)).toEqual(['Nome']);
    expect(erros('<input id="nome" name="x" value=""><input name="nome" value="ok">', regras)).toEqual([]);
  });

  it('campo ausente é ignorado, e elemento que não é controle não conta como campo', () => {
    expect(erros('<input name="x" value="">', { nome: obrigatorio('Nome', 'pagina-nome') })).toEqual([]);
    expect(erros('<div id="nome"></div><input name="pagina-nome" value="ok">', { nome: obrigatorio('Nome', 'pagina-nome') })).toEqual([]);
  });

  it('campo duplicado: vale o primeiro, como antes; o desabilitado continua fora', () => {
    expect(erros('<input name="nome" value="ok"><input name="nome" value="">', { nome: obrigatorio('Nome') })).toEqual([]);
    expect(erros('<input name="pagina-nome" value="" disabled>', { nome: obrigatorio('Nome', 'pagina-nome') })).toEqual([]);
  });

  it('com dois formulários, cada envio só olha os próprios campos', () => {
    window.gestor.interface.regrasValidacao = { nome: obrigatorio('Nome', 'pagina-nome') };
    document.body.innerHTML = '<form id="a" data-c2f-form="tailwind"><input name="pagina-nome" value=""></form>'
      + '<form id="b" data-c2f-form="tailwind"><input name="pagina-nome" value="ok"></form>'
      + '<form id="c" data-c2f-form="tailwind"><input name="busca" value=""></form>';
    T.iniciar();
    expect(['a', 'b', 'c'].map((id) => enviar(document.getElementById(id)))).toEqual([true, false, false]);
    expect(document.activeElement).toBe(document.querySelector('#a input'));
  });

  it('controle criado depois da carga é validado no envio', () => {
    window.gestor.interface.regrasValidacao = { nome: obrigatorio('Nome', 'pagina-nome') };
    const f = formulario('');
    T.iniciar();
    expect(enviar(f)).toBe(false);
    f.insertAdjacentHTML('afterbegin', '<input name="pagina-nome" value="">');
    expect(enviar(f)).toBe(true);
    f.querySelector('[name="pagina-nome"]').value = 'ok';
    expect(enviar(f)).toBe(false);
  });

  it('radio, checkbox e name com []: vale a opção marcada', () => {
    const regras = { tipo: obrigatorio('Tipo') };
    const radio = (marca) => `<input type="radio" name="tipo" value="a"><input type="radio" name="tipo" value="b" ${marca}>`;
    expect(erros(radio(''), regras)).toEqual(['Tipo']);
    expect(erros(radio('checked'), regras)).toEqual([]);
    const caixas = (marca) => `<input type="checkbox" name="perfis[]" value="1"><input type="checkbox" name="perfis[]" value="2" ${marca}>`;
    expect(erros(caixas(''), { perfis: obrigatorio('Perfis') })).toEqual(['Perfis']);
    expect(erros(caixas('checked'), { coluna: obrigatorio('Perfis', 'perfis') })).toEqual([]);
    expect(erros('<select name="grupos[]" multiple><option value="1">1</option></select>', { grupos: obrigatorio('Grupos') })).toEqual(['Grupos']);
  });

  it('nome que não é seletor válido não derruba a validação', () => {
    expect(erros('<input name="2fa" value="">', { '2fa': obrigatorio('Código') })).toEqual(['Código']);
    expect(erros('<input name="a[b]" value="">', { x: obrigatorio('Lista', 'a[b]'), '9"]': obrigatorio('Nada') })).toEqual(['Lista']);
  });

  it('foca o primeiro inválido na ordem da tela, mostra o motivo nele e limpa ao corrigir', () => {
    window.gestor.interface.regrasValidacao = { b: obrigatorio('Falta <b>B</b>'), a: obrigatorio('Falta A', 'pagina-a') };
    const f = formulario('<div class="c2fc-campo"><input name="pagina-a" value=""></div><div class="c2fc-campo"><input name="b" value=""></div>');
    T.iniciar();
    enviar(f);
    enviar(f);
    expect(document.activeElement.name).toBe('pagina-a');
    expect([...f.querySelectorAll('[data-c2f-erro-regra]')].map((p) => p.textContent)).toEqual(['Falta A', 'Falta B']);
    f.elements['pagina-a'].value = f.elements.b.value = 'ok';
    expect(enviar(f)).toBe(false);
    expect(f.querySelectorAll('[data-c2f-erro-regra], [aria-invalid="true"]').length).toBe(0);
  });

  it('dois campos com regra no mesmo bloco: o válido não apaga o aviso do inválido', () => {
    const f = formulario('<div class="c2fc-campo"><input name="a" value=""><input name="b" value="ok"></div>');
    T.validarFormulario(f, { a: obrigatorio('Falta A'), b: obrigatorio('Falta B') });
    expect([...f.querySelectorAll('[data-c2f-erro-regra]')].map((p) => p.textContent)).toEqual(['Falta A']);
  });

  it('o aviso descreve o campo, e só o token dele entra e sai de aria-describedby', () => {
    const f = formulario('<div class="c2fc-campo"><input name="a" value="" aria-describedby="ajuda dica"></div><div class="c2fc-campo"><input name="b" value=""></div>');
    const regras = { a: obrigatorio('Falta A'), b: obrigatorio('Falta B') };
    T.validarFormulario(f, regras);
    T.validarFormulario(f, regras);
    const [a, b] = ['a', 'b'].map((n) => f.querySelector(`[name="${n}"]`)), avisos = [...f.querySelectorAll('[data-c2f-erro-regra]')].map((p) => p.id);
    expect(new Set(avisos).size).toBe(2);
    expect(a.getAttribute('aria-describedby')).toBe(`ajuda dica ${avisos[0]}`);
    expect(b.getAttribute('aria-describedby')).toBe(avisos[1]);
    a.value = b.value = 'ok';
    T.validarFormulario(f, regras);
    expect(a.getAttribute('aria-describedby')).toBe('ajuda dica');
    expect(b.hasAttribute('aria-describedby')).toBe(false);
  });

  it('controle chamado "elements" não esconde os outros', () => {
    const f = formulario('<input name="elements" value="x"><input name="pagina-nome" value="">');
    // O navegador faz isto sozinho; o happy-dom, não necessariamente.
    Object.defineProperty(f, 'elements', { configurable: true, value: f.querySelector('[name="elements"]') });
    expect(T.validarFormulario(f, { nome: obrigatorio('Nome', 'pagina-nome') })).toEqual(['Nome']);
  });
});
