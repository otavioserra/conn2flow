import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import vm from 'node:vm';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { installJQueryStub } from './helpers/jquery-stub.js';

// REQ-323: "Excluir minha conta e dados pessoais" no /perfil-usuario/.
const codigo = readFileSync(resolve(process.cwd(), 'gestor/modulos/perfil-usuario/perfil-usuario.js'), 'utf8');
const pagina = readFileSync(resolve(process.cwd(), 'gestor/modulos/perfil-usuario/resources/pt-br/pages/perfil-usuario/perfil-usuario.html'), 'utf8');

function montar(modo) {
  installJQueryStub();
  // O cartão real da página, já com o bloco de ação mantido (como faz o PHP).
  const cartao = pagina.slice(pagina.indexOf('<div id="perfil-excluir-conta"'), pagina.indexOf('<!-- botoes > -->'))
    .replace('#excluir-modo#', modo).replace('#excluir-instrucoes-url#', '/exclusao-de-dados/');
  document.body.innerHTML = `<div id="perfil-usuario-painel"><nav><button data-perfil-aba="dados"></button></nav>
    <section data-perfil-painel="dados">${cartao}</section></div>`;
  HTMLDialogElement.prototype.showModal = vi.fn(function () { this.setAttribute('open', ''); });
  HTMLDialogElement.prototype.close = vi.fn(function () { this.removeAttribute('open'); });
  vm.runInThisContext(codigo, { filename: 'perfil-usuario.js' });
  window.perfilUsuarioPainel.iniciar();
  return {
    dialogo: document.querySelector('dialog[data-perfil-excluir-dialogo]'),
    abrir: () => document.querySelector('[data-perfil-excluir-abrir]').click(),
    enviar: (valor) => {
      document.querySelector('dialog [data-perfil-excluir-campo] input').value = valor;
      document.querySelector('dialog [data-perfil-excluir-confirmar]').click();
    },
  };
}

const espera = () => new Promise((r) => setTimeout(r, 0));

describe('Exclusão de conta (REQ-323)', () => {
  afterEach(() => { vi.restoreAllMocks(); });

  it('conta com senha pede só a senha e envia POST excluir-conta', async () => {
    const tela = montar('senha');
    expect(document.querySelectorAll('[data-perfil-excluir-campo]')).toHaveLength(1);
    expect(document.querySelector('[data-perfil-excluir-campo]').dataset.perfilExcluirCampo).toBe('senha');
    tela.abrir();
    expect(tela.dialogo.hasAttribute('open')).toBe(true);
    window.fetch = vi.fn(() => Promise.resolve({ status: 200, json: () => Promise.resolve({ status: 'error', message: 'Senha incorreta.' }) }));
    tela.enviar('errada');
    await espera(); await espera();
    const corpo = new URLSearchParams(window.fetch.mock.calls[0][1].body);
    expect(window.fetch.mock.calls[0][1].method).toBe('POST');
    expect(corpo.get('ajaxOpcao')).toBe('excluir-conta');
    expect(corpo.get('senha')).toBe('errada');
    expect(corpo.get('frase')).toBeNull();
    expect(document.querySelector('[data-perfil-excluir-mensagem]').textContent).toBe('Senha incorreta.');
  });

  it('conta sem senha confirma pela frase', async () => {
    const tela = montar('frase');
    expect(document.querySelector('[data-perfil-excluir-campo]').dataset.perfilExcluirCampo).toBe('frase');
    tela.abrir();
    window.fetch = vi.fn(() => Promise.resolve({ status: 200, json: () => Promise.resolve({ status: 'error', message: 'x' }) }));
    tela.enviar('EXCLUIR MINHA CONTA');
    await espera(); await espera();
    expect(new URLSearchParams(window.fetch.mock.calls[0][1].body).get('frase')).toBe('EXCLUIR MINHA CONTA');
  });

  it('não há <form> aninhado no diálogo (a página já está dentro do formulário do Gestor)', () => {
    montar('senha');
    expect(document.querySelector('dialog[data-perfil-excluir-dialogo] form')).toBeNull();
    expect(document.querySelector('[data-perfil-excluir-confirmar]').getAttribute('type')).toBe('button');
  });

  it('campo vazio não envia e cancelar fecha o diálogo', () => {
    const tela = montar('senha');
    tela.abrir();
    window.fetch = vi.fn();
    tela.enviar('   ');
    expect(window.fetch).not.toHaveBeenCalled();
    document.querySelector('[data-perfil-excluir-cancelar]').click();
    expect(tela.dialogo.hasAttribute('open')).toBe(false);
  });
});
