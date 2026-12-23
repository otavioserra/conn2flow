import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import vm from 'node:vm';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { installJQueryStub } from './helpers/jquery-stub.js';

const pagina = readFileSync(resolve('gestor/modulos/usuarios-perfis/resources/pt-br/pages/usuarios-perfis-editar/usuarios-perfis-editar.html'), 'utf8');

describe('REQ-410 troca do perfil padrão na tela', () => {
  let dialogo;
  const chave = () => document.querySelector('[name="padrao"]');
  const confirmado = () => document.querySelector('[name="padrao_confirmado"]').value;

  function abrir({ confirmar = '', manter = '', marcado = false }) {
    document.body.innerHTML = pagina.replace('#padrao-confirmar#', confirmar).replace('#padrao-manter#', manter).replace('#nome#', 'Clientes');
    chave().checked = marcado;
    installJQueryStub({});
    vm.runInThisContext(readFileSync(resolve('gestor/modulos/usuarios-perfis/usuarios-perfis.js'), 'utf8'));
  }

  beforeEach(() => {
    dialogo = { confirmar: vi.fn(), alerta: vi.fn(() => Promise.resolve()) };
    window.c2fControles = { dialogo };
  });
  afterEach(() => { delete window.c2fControles; });

  it('só marca depois de confirmar o que sai e o que entra', async () => {
    abrir({ confirmar: 'Sai Consumidores e entra {perfil}.' });
    dialogo.confirmar.mockResolvedValueOnce(false).mockResolvedValueOnce(true);

    chave().click();
    expect(chave().checked).toBe(false);
    await Promise.resolve();
    expect(dialogo.confirmar.mock.calls[0][0]).toBe('Sai Consumidores e entra Clientes.');
    expect([chave().checked, confirmado()]).toEqual([false, '']);

    chave().click();
    await Promise.resolve();
    expect([chave().checked, confirmado()]).toEqual([true, '1']);

    chave().click();
    expect([chave().checked, confirmado()]).toEqual([false, '']);
  });

  it('não desliga o único padrão e explica como trocar', () => {
    abrir({ manter: 'Este é o perfil padrão.', marcado: true });
    chave().click();
    expect(chave().checked).toBe(true);
    expect(dialogo.alerta).toHaveBeenCalledWith('Este é o perfil padrão.');
    expect(dialogo.confirmar).not.toHaveBeenCalled();
  });

  it('padrão inativo pode ser desligado e religado sem pergunta', () => {
    abrir({ marcado: true });
    chave().click();
    expect(chave().checked).toBe(false);
    chave().click();
    expect([chave().checked, dialogo.confirmar.mock.calls.length]).toEqual([true, 0]);
  });
});
