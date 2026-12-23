import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import vm from 'node:vm';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

/** Caixa de erros do rodapé e layout já escolhido em Páginas. C2F_POL_JS aponta outra cópia do runtime. */
const FONTE = process.env.C2F_POL_JS || resolve(process.cwd(), 'gestor/assets/interface/interface-tailwind.js');
const CSS = readFileSync(resolve(process.cwd(), 'gestor/assets/interface/controles.css'), 'utf8');

describe('validação de Páginas com o layout escolhido', () => {
  const regra = (prompt, identifier) => ({ identifier, rules: [{ type: 'notEmpty', prompt }] });
  let form;

  beforeEach(() => {
    document.body.innerHTML = `<form data-c2f-form="tailwind">
      <input name="pagina-nome"><input name="paginaCaminho">
      <select name="layout"><option value=""></option><option value="padrao">Padrão</option></select>
      <div data-c2f-form-erros class="hidden rounded-lg"></div></form>`;
    window.gestor = { raiz: '/', interface: { regrasValidacao: { nome: regra('Nome', 'pagina-nome'), caminho: regra('Caminho', 'paginaCaminho'), layout: regra('Layout', 'layout') } } };
    vm.runInThisContext(readFileSync(FONTE, 'utf8'), { filename: 'interface-tailwind.js' });
    form = document.querySelector('form');
  });
  const enviar = () => {
    const evento = new window.Event('submit', { bubbles: true, cancelable: true });
    form.dispatchEvent(evento);
    return evento.defaultPrevented;
  };
  const itens = () => [...form.querySelectorAll('[data-c2f-form-erros] li')].map((li) => li.textContent);

  it('escolher o layout não libera nome e caminho vazios', () => {
    expect(enviar()).toBe(true);
    expect(itens()).toEqual(['Nome', 'Caminho', 'Layout']);
    form.querySelector('select').value = 'padrao';
    expect(enviar()).toBe(true);
    expect(itens()).toEqual(['Nome', 'Caminho']);
    expect(document.activeElement.name).toBe('pagina-nome');
  });

  it('a lista usa o conteúdo do alerta, que o controles.css põe ao lado do ícone', () => {
    window.lucide = { createIcons() {} };
    try { enviar(); } finally { delete window.lucide; }
    const caixa = form.querySelector('[data-c2f-form-erros]');
    expect([...caixa.children].map((el) => el.classList[0])).toEqual(['c2fc-alerta-icone', 'c2fc-alerta-conteudo']);
    expect(caixa.classList.contains('hidden')).toBe(false);
    for (const seletor of ['.c2fc-alerta > .c2fc-alerta-icone', '.c2fc-alerta > .c2fc-alerta-conteudo']) expect(CSS).toContain(`${seletor} {`);
  });

  it('sem o Lucide na página, só a lista entra: nada de espaço vazio no lugar do ícone', () => {
    enviar();
    expect([...form.querySelector('[data-c2f-form-erros]').children].map((el) => el.tagName)).toEqual(['UL']);
  });
});

/** C2F_POL_PAGINAS aponta outra cópia de admin-paginas.js. Com o jQuery real, que é o que a página carrega. */
describe('caminho da página a partir do que foi digitado', () => {
  const ler = (arquivo) => readFileSync(resolve(process.cwd(), arquivo), 'utf8');
  const campo = (nome) => document.querySelector(`[name="${nome}"]`);
  const digitar = (nome, valor) => {
    campo(nome).value = valor;
    window.jQuery(campo(nome)).trigger(window.jQuery.Event('keyup', { which: 65 }));
    vi.advanceTimersByTime(1000);
    return campo('paginaCaminho').value;
  };
  const antes = [window.jQuery, window.$];

  beforeEach(async () => {
    document.body.innerHTML = `<div id="gestor-listener"></div><div id="_gestor-interface-insert-dados"></div>
      <input name="pagina-nome"><input name="paginaCaminho"><input name="pagina-opcao">
      <select class="ui dropdown gestorModule"><option value=""></option></select>`;
    window.gestor = {};
    vm.runInThisContext(ler('gestor/assets/vendor/jquery/3.7.1/jquery.min.js'), { filename: 'jquery.js' });
    window.jQuery.fn.dropdown = function (acao) { return acao === 'get value' ? '' : this; };
    vm.runInThisContext(ler(process.env.C2F_POL_PAGINAS || 'gestor/modulos/admin-paginas/admin-paginas.js'), { filename: 'admin-paginas.js' });
    await new Promise((ok) => { window.jQuery(ok); });
    vi.useFakeTimers();
  });
  afterEach(() => { vi.useRealTimers(); [window.jQuery, window.$] = antes; });

  it('vazio, só espaços ou sem letra aproveitável não vira a página inicial', () => {
    for (const nome of ['paginaCaminho', 'pagina-nome', 'pagina-opcao']) for (const valor of ['', '   ', '!!!']) {
      campo('pagina-nome').value = '';
      expect(digitar(nome, valor), `${nome}="${valor}"`).toBe('');
    }
  });

  it('com prefixo de usuário, vazio também continua vazio', () => {
    window.gestor.userSlugPrefix = 'joao/';
    expect(digitar('paginaCaminho', ' ')).toBe('');
    expect(digitar('paginaCaminho', 'loja')).toBe('joao/loja/');
    expect(digitar('paginaCaminho', '/')).toBe('joao/');
  });

  it('"/" digitado e a geração pelo nome não mudam', () => {
    expect(digitar('paginaCaminho', '/')).toBe('/');
    expect(digitar('paginaCaminho', 'Área/Nova Página')).toBe('area/nova-pagina/');
    expect(digitar('pagina-nome', 'Minha Página')).toBe('minha-pagina/');
  });
});

/** C2F_POL_PUBPAGINAS e C2F_POL_PUBLICADOR apontam outras cópias dos scripts. Mesma regra nos formulários do Publicador. */
describe('caminho no Publicador a partir do que foi digitado', () => {
  const ler = (arquivo) => readFileSync(resolve(process.cwd(), arquivo), 'utf8');
  const campo = (nome) => document.querySelector(`[name="${nome}"]`);
  const antes = [window.jQuery, window.$];
  const digitar = (nome, valor, destino) => {
    campo(nome).value = valor;
    window.jQuery(campo(nome)).trigger(window.jQuery.Event('keyup', { which: 65 }));
    vi.advanceTimersByTime(1000);
    return campo(destino).value;
  };
  const carregar = async (arquivo, gestor = {}) => {
    // jQuery novo e documento sem ouvintes antigos a cada caso.
    document.body.replaceWith(document.createElement('body'));
    document.body.innerHTML = `<div id="gestor-listener"></div><div id="_gestor-interface-insert-dados"></div><input name="pagina-nome"><input name="paginaCaminho">
      <input name="pagina-opcao"><input name="name"><input name="path_prefix">`;
    window.gestor = gestor;
    vm.runInThisContext(ler('gestor/assets/vendor/jquery/3.7.1/jquery.min.js'), { filename: 'jquery.js' });
    for (const plugin of ['dropdown', 'tab', 'popup', 'checkbox', 'form', 'modal', 'sortable']) window.jQuery.fn[plugin] = function (acao) { return acao === 'get value' ? '' : this; };
    vm.runInThisContext(ler(arquivo), { filename: arquivo });
    await new Promise((ok) => { window.jQuery(ok); });
    vi.useFakeTimers();
  };
  afterEach(() => { vi.useRealTimers(); [window.jQuery, window.$] = antes; });

  const PAGINAS = process.env.C2F_POL_PUBPAGINAS || 'gestor/modulos/publisher-pages/publisher-pages.js';
  it.each([
    ['sem prefixo', {}, ''],
    ['com prefixo do publicador', { publisherPathPrefix: 'noticias/' }, 'noticias/'],
    ['com prefixos de usuário e publicador', { userSlugPrefix: 'joao/', publisherPathPrefix: 'noticias/' }, 'joao/noticias/'],
  ])('página do publicador, %s: apagado fica vazio; "/" e texto seguem', async (_, gestor, prefixo) => {
    await carregar(PAGINAS, gestor);
    for (const nome of ['paginaCaminho', 'pagina-nome']) for (const valor of ['', '   ', '!!!']) expect(digitar(nome, valor, 'paginaCaminho'), `${nome}="${valor}"`).toBe('');
    expect(digitar('paginaCaminho', '/', 'paginaCaminho')).toBe(prefixo || '/');
    expect(digitar('pagina-nome', 'Minha Página', 'paginaCaminho')).toBe(`${prefixo}minha-pagina/`);
    expect(digitar('paginaCaminho', `${prefixo}outra`, 'paginaCaminho')).toBe(`${prefixo}outra/`);
  });

  it('prefixo do publicador (opcional) apagado continua vazio, não vira "/"', async () => {
    await carregar(process.env.C2F_POL_PUBLICADOR || 'gestor/modulos/publisher/publisher.js', { moduloCaminho: 'publisher' });
    for (const nome of ['path_prefix', 'name']) for (const valor of ['', '   ', '!!!']) expect(digitar(nome, valor, 'path_prefix'), `${nome}="${valor}"`).toBe('');
    expect(digitar('path_prefix', '/', 'path_prefix')).toBe('/');
    expect(digitar('name', 'Notícias', 'path_prefix')).toBe('noticias/');
  });
});
