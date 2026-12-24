import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import vm from 'node:vm';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { installJQueryStub } from './helpers/jquery-stub.js';

/** REQ-377 (BATCH-432) — trocar o aplicativo, gerar códigos novos e copiar os códigos. O HTML é o de `resources/`. */
const raiz = 'gestor/modulos/perfil-usuario/';
const ler = (arquivo) => readFileSync(resolve(process.cwd(), raiz + arquivo), 'utf8');
const bloco = (html, nome) => html.match(new RegExp(`<!-- ${nome} < -->([\\s\\S]*?)<!-- ${nome} > -->`))[1];
const seguranca = ler('resources/pt-br/components/perfil-usuario-seguranca/perfil-usuario-seguranca.html');
const campos = ler('resources/pt-br/components/perfil-usuario-2fa-campos/perfil-usuario-2fa-campos.html');

describe('Perfil — segundo fator (REQ-377)', () => {
  let pedidos;
  let respostas;
  const el = (seletor) => document.querySelector(seletor);
  const clicar = (seletor) => el(seletor).dispatchEvent(new window.Event('click', { bubbles: true }));
  const codigos = () => [...document.querySelectorAll('#seg-recovery-codes li')].map((item) => item.textContent);
  const montar = (html) => {
    document.body.innerHTML = html;
    window.perfilUsuarioPainel.iniciar();
  };
  const cartao = (nome) => montar(`<form id="gestor"><div id="perfil-usuario-painel" data-perfil-aba-padrao="dados">
    ${bloco(seguranca, 'conteiner').replace('#bloco-2fa#', bloco(seguranca, nome))}</div></form>`);

  beforeEach(() => {
    window.localStorage.clear();
    window.gestor = { raiz: '/', perfilUsuario: {} };
    pedidos = [];
    respostas = [];
    window.fetch = vi.fn((url, init) => {
      pedidos.push(Object.fromEntries(new URLSearchParams(init.body)));
      return Promise.resolve({ status: 200, json: () => Promise.resolve(respostas.shift()) });
    });
    installJQueryStub();
    vm.runInThisContext(ler('perfil-usuario.js'), { filename: 'perfil-usuario.js' });
  });

  it('trocar: a recusa mantém o formulário; o sucesso o esconde e entrega os códigos', async () => {
    cartao('2fa-trocar');
    el('#seg-2fa-senha').value = 'senha';
    el('#seg-2fa-codigo-atual').value = 'ABCD-2345';
    el('#seg-2fa-codigo-novo').value = '123456';
    respostas = [{ status: 'error', code: 'CODIGO_NOVO', message: 'Código novo inválido.' }, { status: 'success', message: 'Aplicativo trocado. O aviso não saiu.', recovery_codes: ['AAAA-2222', '<b>x</b>'] }];

    clicar('#btn-2fa-trocar');
    await vi.waitFor(() => expect(el('#seg-msg').textContent).toBe('Código novo inválido.'));
    expect(pedidos[0]).toMatchObject({ ajaxOpcao: 'seguranca-2fa-trocar', senha: 'senha', codigo: 'ABCD-2345', codigo_novo: '123456' });
    expect(el('#seg-2fa').classList.contains('hidden')).toBe(false);
    expect(codigos()).toEqual([]);

    clicar('#btn-2fa-trocar');
    await vi.waitFor(() => expect(codigos()).toEqual(['AAAA-2222', '<b>x</b>']));
    expect(el('#seg-2fa').classList.contains('hidden')).toBe(true);
    expect(el('#seg-msg').textContent).toContain('O aviso não saiu.');
    expect(document.activeElement.id).toBe('seg-recovery-codes');
  });

  it('gerar códigos de novo substitui a lista anterior e limpa senha e código', async () => {
    cartao('2fa-ativo');
    for (const lista of [['AAAA-2222'], ['BBBB-3333']]) {
      el('#seg-2fa-senha').value = 'senha';
      el('#seg-2fa-codigo').value = '123456';
      respostas = [{ status: 'success', message: 'ok', recovery_codes: lista }];
      clicar('#btn-2fa-codigos');
      await vi.waitFor(() => expect(codigos()).toEqual(lista));
      expect([el('#seg-2fa-senha').value, el('#seg-2fa-codigo').value]).toEqual(['', '']);
    }
    expect(pedidos[1]).toMatchObject({ ajaxOpcao: 'seguranca-2fa-codigos', senha: 'senha', codigo: '123456' });
    expect(document.querySelectorAll('#seg-recovery-codes').length).toBe(1);
  });

  it('matrícula: copia os códigos da tela, e sem área de transferência não oferece o botão', async () => {
    const item = bloco(campos, 'codigo-item');
    const tela = bloco(campos, 'codigos').replace(item, item.replace('#codigo#', 'AAAA-2222') + item.replace('#codigo#', 'BBBB-3333'));
    const writeText = vi.fn(() => Promise.resolve());
    Object.defineProperty(navigator, 'clipboard', { configurable: true, value: { writeText } });
    montar(tela);
    clicar('[data-2fa-codigos-copiar]');
    await vi.waitFor(() => expect(el('[data-2fa-codigos-aviso]').textContent).toBe('@[[recovery-codes-copied]]@'));
    expect(writeText).toHaveBeenCalledWith('AAAA-2222\nBBBB-3333');

    Object.defineProperty(navigator, 'clipboard', { configurable: true, value: undefined });
    montar(tela);
    expect(el('[data-2fa-codigos-copiar]')).toBeNull();
  });
});
