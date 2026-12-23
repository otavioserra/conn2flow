import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import vm from 'node:vm';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { installJQueryStub } from './helpers/jquery-stub.js';

const script = readFileSync(resolve('gestor/modulos/usuarios-perfis/usuarios-perfis.js'), 'utf8');

describe('REQ-380 prévia das permissões antes de salvar', () => {
  let dialogo;
  let enviados;
  let invalido;
  const passar = () => new Promise((pronto) => setTimeout(pronto, 0));

  function responder(corpo, ok = true) {
    window.fetch = vi.fn(() => Promise.resolve({ ok, status: ok ? 200 : 503, json: () => Promise.resolve(corpo) }));
  }
  async function salvar() {
    document.querySelector('form').requestSubmit();
    await passar();
    await passar();
  }
  const aoEnviar = (evento) => {
    if (!evento.defaultPrevented) enviados += 1;
    evento.preventDefault();
  };

  beforeEach(() => {
    enviados = 0;
    invalido = false;
    dialogo = { confirmar: vi.fn(() => Promise.resolve(true)), alerta: vi.fn(() => Promise.resolve()) };
    window.c2fControles = { dialogo };
    window.gestor = { raiz: '/', moduloCaminho: 'usuarios-perfis', moduloOpcao: 'editar' };
    // Um formulário novo por teste: o ouvinte do anterior fica no documento e só atende ao dele.
    document.body.innerHTML = '<form method="post"><input name="nome" value="Clientes"><input type="hidden" name="perfil_versao" value="v1" data-perfil-previa="Sem prévia."></form>';
    document.querySelector('form').addEventListener('submit', (evento) => { if (invalido) evento.preventDefault(); });
    installJQueryStub({});
    vm.runInThisContext(script);
    window.addEventListener('submit', aoEnviar);
  });
  afterEach(() => {
    window.removeEventListener('submit', aoEnviar);
    delete window.c2fControles;
    delete window.gestor;
    delete window.fetch;
  });

  it('mostra a diferença e só envia depois de confirmar', async () => {
    responder({ status: 'Ok', mudou: true, mensagem: '<b>Entram:</b> Páginas', titulo: 'Conferir', salvar: 'Salvar' });
    dialogo.confirmar.mockResolvedValueOnce(false);
    await salvar();
    expect(enviados).toBe(0);
    expect(dialogo.confirmar).toHaveBeenCalledWith('<b>Entram:</b> Páginas', { titulo: 'Conferir', ok: 'Salvar', formatado: true });
    const dados = Object.fromEntries(window.fetch.mock.calls[0][1].body.entries());
    expect(dados).toEqual({ nome: 'Clientes', perfil_versao: 'v1', ajax: 'sim', ajaxOpcao: 'previa', opcao: 'editar' });

    await salvar();
    expect([enviados, window.fetch.mock.calls.length]).toEqual([1, 2]);
  });

  it('sem mudança de permissão salva direto', async () => {
    responder({ status: 'Ok', mudou: false });
    await salvar();
    expect([enviados, dialogo.confirmar.mock.calls.length]).toEqual([1, 0]);
  });

  it('recusa e falha explicam e não enviam', async () => {
    responder({ status: 'Ok', recusa: 'O cadastro mudou.' });
    await salvar();
    responder({}, false);
    await salvar();
    expect(dialogo.alerta.mock.calls.map((chamada) => chamada[0])).toEqual(['O cadastro mudou.', 'Sem prévia.']);
    expect(enviados).toBe(0);
  });

  it('formulário inválido não pede prévia', async () => {
    responder({ status: 'Ok', mudou: false });
    invalido = true;
    await salvar();
    expect([window.fetch.mock.calls.length, enviados]).toEqual([0, 0]);
  });
});
