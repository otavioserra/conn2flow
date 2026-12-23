import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import vm from 'node:vm';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { installJQueryStub } from './helpers/jquery-stub.js';

/** REQ-376 (BATCH-386): diálogo de conceder ou revogar o vínculo, com o HTML e os textos de `resources/`. */
const ler = (arquivo) => readFileSync(resolve('gestor/modulos/usuarios', arquivo), 'utf8');
const textos = Object.fromEntries(JSON.parse(ler('usuarios.json')).resources['pt-br'].variables.map((v) => [v.id, v.value]));
const el = (seletor) => document.querySelector(seletor);

describe('Usuários: vínculo administrativo', () => {
  let respostas;
  let pedidos;
  let envioDoFormulario;

  beforeEach(() => {
    const bloco = ler('resources/pt-br/pages/usuarios-editar/usuarios-editar.html').match(/<!-- admin-vinculo < -->([\s\S]*)<!-- admin-vinculo > -->/)[1]
      .replace(/@\[\[([a-z-]+)\]\]@/g, (_, id) => textos[id]).replace('#admin-vinculo-alvo#', '103').replace('#admin-vinculo-registro#', 'p3');
    document.body.innerHTML = `<form id="gestor">${bloco}</form>`;
    envioDoFormulario = vi.fn((evento) => evento.preventDefault());
    el('#gestor').addEventListener('submit', envioDoFormulario);
    respostas = [];
    pedidos = [];
    window.fetch = vi.fn((url, init) => {
      pedidos.push(Object.fromEntries(new URLSearchParams(init.body)));
      return Promise.resolve({ status: 200, json: () => Promise.resolve(respostas.shift()) });
    });
    installJQueryStub();
    vm.runInThisContext(ler('usuarios.js'), { filename: 'usuarios.js' });
  });

  const abrir = (acao) => { const botao = el(`[data-admin-vinculo-acao="administracao-${acao}"]`); botao.focus(); botao.click(); return botao; };
  const confirmar = () => el('[data-admin-vinculo-confirmar]');
  const motivo = () => el('#admin-vinculo-motivo');
  const senha = () => el('#admin-vinculo-senha');
  const aviso = () => el('#admin-vinculo-mensagem');
  const aberto = () => el('dialog').hasAttribute('open');

  it('tem nome, descrição e rótulos, e diz qual ação confirma', () => {
    abrir('conceder');
    const dialogo = el('dialog');
    expect(aberto()).toBe(true);
    expect(document.activeElement).toBe(motivo());
    expect(document.getElementById(dialogo.getAttribute('aria-labelledby')).textContent).toBe(textos['admin-link-grant-title']);
    expect(document.getElementById(dialogo.getAttribute('aria-describedby')).textContent).toBe(textos['admin-link-grant-text']);
    for (const campo of [motivo(), senha()]) {
      expect(el(`label[for="${campo.id}"]`).textContent).not.toBe('');
      expect(campo.getAttribute('aria-describedby').split(' ').every((id) => document.getElementById(id))).toBe(true);
      expect(campo.hasAttribute('name')).toBe(false);
    }
    el('[data-admin-vinculo-cancelar]').click();
    abrir('revogar');
    expect(confirmar().textContent).toBe(textos['admin-link-revoke']);
    expect(confirmar().classList.contains('c2fc-botao-perigo')).toBe(true);
  });

  it('não envia sem motivo ou senha, nem o formulário da página com Enter', () => {
    abrir('conceder');
    motivo().value = '   curto   ';
    const enter = new window.KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true });
    motivo().dispatchEvent(enter);
    expect(enter.defaultPrevented).toBe(true);
    expect([aviso().textContent, motivo().getAttribute('aria-invalid')]).toEqual([textos['admin-link-error-motivo-obrigatorio'], 'true']);
    motivo().value = 'motivo suficiente';
    confirmar().click();
    expect([aviso().textContent, motivo().getAttribute('aria-invalid')]).toEqual([textos['admin-link-error-reauth-required'], 'false']);
    expect(document.activeElement).toBe(senha());
    expect(pedidos).toEqual([]);
    expect(envioDoFormulario).not.toHaveBeenCalled();
  });

  it('envia uma vez, mostra a recusa sem perder o motivo e apaga a senha', async () => {
    respostas = [{ status: 'error', code: 'REAUTH_INVALID', message: 'Senha <b>incorreta</b>.' }];
    const botao = abrir('revogar');
    motivo().value = ' saiu da empresa ';
    senha().value = 'errada';
    confirmar().click();
    confirmar().click();
    expect(confirmar().disabled).toBe(true);
    await vi.waitFor(() => expect(aviso().textContent).toBe('Senha <b>incorreta</b>.'));
    expect(pedidos).toEqual([{ ajax: 'sim', ajaxOpcao: 'administracao-revogar', ajaxRegistroId: 'p3', alvo: '103', motivo: 'saiu da empresa', reautenticacao_senha: 'errada' }]);
    expect([aberto(), confirmar().disabled, senha().value, motivo().value]).toEqual([true, false, '', ' saiu da empresa ']);
    expect(document.activeElement).toBe(senha());

    senha().value = 'digitada';
    el('[data-admin-vinculo-cancelar]').click();
    expect([aberto(), senha().value]).toEqual([false, '']);
    expect(document.activeElement).toBe(botao);
  });

  it('falha de rede libera o diálogo e sessão bloqueada não deixa tentar de novo', async () => {
    window.fetch = vi.fn(() => Promise.reject(new Error('rede')));
    abrir('conceder');
    motivo().value = 'motivo suficiente';
    senha().value = 'x';
    confirmar().click();
    await vi.waitFor(() => expect(aviso().textContent).toBe(textos['admin-link-error-connection']));
    expect(confirmar().disabled).toBe(false);

    window.fetch = vi.fn(() => Promise.resolve({ status: 403, json: () => Promise.resolve({ status: 'error', code: 'REAUTH_BLOCKED', message: 'Encerrada.' }) }));
    senha().value = 'x';
    confirmar().click();
    await vi.waitFor(() => expect(aviso().textContent).toBe('Encerrada.'));
    expect(confirmar().disabled).toBe(true);
    expect(document.activeElement).toBe(el('[data-admin-vinculo-cancelar]'));
  });
});
