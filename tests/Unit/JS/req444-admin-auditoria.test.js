import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

/** REQ-444 / BATCH-454: tela de auditoria. Só consulta; o que vem do servidor entra como texto. */
const PASTA = 'gestor/modulos/admin-auditoria/';
const ler = (p) => readFileSync(PASTA + p, 'utf8').replace(/\r\n/g, '\n');
const JS = ler('admin-auditoria.js');
const MANIFESTO = JSON.parse(ler('admin-auditoria.json'));
const html = (idioma) => ler(`resources/${idioma}/pages/admin-auditoria/admin-auditoria.html`);
const textos = Object.fromEntries(MANIFESTO.resources['pt-br'].variables.map((v) => [v.id.replace(/^aud-/, ''), v.value]));

const item = (extra = {}) => ({
  uid: 'u1', horario: '2026-12-27 10:00:00', classe: 'Chaves de API', acao: 'Chave de API criada', resultado: 'ok', resultado_rotulo: 'Concluído', codigo: '', canal: 'Painel', autor: 'Ana (conta 5)',
  recurso: 'Chave de API 3', diferenca: [{ campo: 'Permissões da chave', valores: 'read, write' }], ...extra,
});
const lista = (itens, extra = {}) => ({ status: 'Ok', data: { itens, total: itens.length, pagina: 1, paginas: 1, por_pagina: 20, ...extra } });
const responder = (json, status = 200) => ({ status, ok: status < 400, json: () => (json instanceof Error ? Promise.reject(json) : Promise.resolve(json)) });
const no = (id) => document.getElementById('aud-' + id);
const oculto = (id) => no(id).classList.contains('hidden');
const assentar = async () => { for (let i = 0; i < 12; i++) await Promise.resolve(); };

let pedidos;
let respostas;
async function abrir(disponivel = '1') {
  document.body.innerHTML = html('pt-br').replace(/@\[\[aud-([\w-]+)\]\]@/g, (_, id) => textos[id]).replace('#disponivel#', disponivel)
    .replace('#opcoes_classe#', '<option value="pat">Chaves</option>').replace('#opcoes_resultado#', '<option value="incerto">Incerto</option>').replace('#opcoes_canal#', '<option value="web">Painel</option>').replace(/#(avisos|nota_fuso)#/g, '');
  vm.runInThisContext(JS);
  await assentar();
}

beforeEach(() => {
  vi.useFakeTimers();
  pedidos = [];
  respostas = [];
  window.fetch = globalThis.fetch = vi.fn((url, init) => {
    pedidos.push({ metodo: init.method, ...Object.fromEntries(init.body) });
    const proxima = respostas.length > 1 ? respostas.shift() : respostas[0];
    return proxima instanceof Promise ? proxima : Promise.resolve(proxima ?? responder(lista([])));
  });
});
afterEach(() => { vi.useRealTimers(); vi.restoreAllMocks(); document.body.innerHTML = ''; });

describe('REQ-444: tela de auditoria', () => {
  it('a marcação é a mesma nos dois idiomas, sem texto fixo, cor literal ou ação de escrita', () => {
    expect(html('en')).toBe(html('pt-br'));
    const visivel = html('pt-br').replace(/<!--[\s\S]*?-->/g, '').replace(/<[^>]+>/g, ' ').replace(/@\[\[[\w-]+\]\]@|#\w+#/g, ' ').trim();
    expect(visivel).toBe('');
    const tudo = html('pt-br') + JS + ler('admin-auditoria.php');
    expect(tudo).not.toMatch(/#[0-9a-f]{3,8}\b(?!_)|\b(?:bg|text|border|ring)-(?:slate|sky|red|rose|amber|emerald|green|white)/);
    expect(JS).not.toMatch(/innerHTML|insertAdjacentHTML|outerHTML|document\.write|\beval\b/);
    expect(JS.match(/ajaxOpcao: '(\w+)'/g)).toEqual(["ajaxOpcao: 'eventos'"]);
  });

  it('lista por POST e mostra o que veio como texto', async () => {
    const xss = '<img src=x onerror="window.furou=1">';
    respostas = [responder(lista([item({ autor: xss, recurso: xss, acao: xss, diferenca: [{ campo: xss, valores: xss }] }), item({ resultado: 'incerto', resultado_rotulo: 'Incerto' })]))];
    await abrir();
    expect(pedidos).toEqual([{ metodo: 'POST', opcao: 'painel', ajax: 'sim', ajaxOpcao: 'eventos', pagina: '1', classe: '', resultado: '', canal: '', autor: '', data_de: '', data_ate: '' }]);
    expect(no('corpo').querySelectorAll('tr')).toHaveLength(2);
    expect([oculto('tabela'), oculto('vazio')]).toEqual([false, true]);
    no('corpo').querySelector('button').click();
    expect(no('modal').hasAttribute('open')).toBe(true);
    expect(document.querySelectorAll('img')).toHaveLength(0);
    expect(no('detalhe').textContent + no('diferenca').textContent).toContain(xss);
    expect([...no('corpo').querySelectorAll('.c2fc-selo')].map((s) => s.className)).toEqual(['c2fc-selo c2fc-selo-ativo', 'c2fc-selo c2fc-selo-inativo']);
    for (const b of no('corpo').querySelectorAll('button')) expect([!!b.getAttribute('data-c2f-dica'), !!b.getAttribute('aria-label')]).toEqual([true, true]);
    no('modal-fechar').click();
    expect(no('modal').hasAttribute('open')).toBe(false);
  });

  it('evento sem diferença diz que não há outros dados', async () => {
    respostas = [responder(lista([item({ diferenca: [] })]))];
    await abrir();
    no('corpo').querySelector('button').click();
    expect(oculto('diferenca-vazia')).toBe(false);
  });

  it('filtro volta à primeira página; limpar faz um pedido só', async () => {
    respostas = [responder(lista([item()], { pagina: 1, paginas: 3, total: 50 })), responder(lista([item()], { pagina: 2, paginas: 3, total: 50 })), responder(lista([item()]))];
    await abrir();
    expect([no('anterior').disabled, no('proxima').disabled]).toEqual([true, false]);
    no('proxima').click();
    await assentar();
    expect(pedidos.at(-1).pagina).toBe('2');
    expect(no('paginacao').textContent).toBe('Página 2 de 3. Eventos: 50');
    no('filtro-classe').value = 'pat';
    no('filtro-classe').dispatchEvent(new Event('change'));
    await assentar();
    expect(pedidos.at(-1)).toMatchObject({ pagina: '1', classe: 'pat' });
    no('filtro-autor').value = '5';
    no('filtro-autor').dispatchEvent(new Event('input'));
    no('filtro-autor').dispatchEvent(new Event('input'));
    expect(pedidos).toHaveLength(3);
    vi.advanceTimersByTime(400);
    await assentar();
    expect(pedidos).toHaveLength(4);
    expect(pedidos.at(-1).autor).toBe('5');
    no('limpar').click();
    await assentar();
    expect(pedidos).toHaveLength(5);
    expect(pedidos.at(-1)).toMatchObject({ classe: '', autor: '' });
  });

  it('lista vazia explica se é o começo ou o filtro', async () => {
    respostas = [responder(lista([]))];
    await abrir();
    expect([oculto('tabela'), oculto('vazio'), no('vazio-texto').textContent]).toEqual([true, false, textos.vazio]);
    no('filtro-canal').value = 'web';
    no('filtro-canal').dispatchEvent(new Event('change'));
    await assentar();
    expect(no('vazio-texto').textContent).toBe(textos['vazio-filtro']);
  });

  it('erro do servidor e resposta ilegível aparecem; a próxima carga boa os retira', async () => {
    respostas = [responder({ status: 'Erro', message: 'Sem leitura' }, 503), responder(new Error('html'), 500), responder(lista([item()]))];
    await abrir();
    expect([no('mensagem').textContent, oculto('mensagem')]).toEqual(['Sem leitura', false]);
    no('atualizar').click();
    await assentar();
    expect(no('mensagem').textContent).toBe(textos['msg-erro']);
    no('atualizar').click();
    await assentar();
    expect(oculto('mensagem')).toBe(true);
  });

  it('resposta atrasada de um filtro antigo é descartada', async () => {
    let soltar;
    respostas = [new Promise((r) => { soltar = r; }), responder(lista([item({ acao: 'nova' })]))];
    await abrir();
    no('atualizar').click();
    await assentar();
    soltar(responder(lista([item({ acao: 'velha' })])));
    await assentar();
    expect(no('corpo').textContent).toContain('nova');
    expect(no('corpo').textContent).not.toContain('velha');
  });

  it('sessão expirada leva à entrada', async () => {
    window.gestor = { raiz: '/base/' };
    const destino = vi.fn();
    const contexto = { window: { location: { pathname: '/x/', set href(v) { destino(v); } }, gestor: window.gestor }, document, fetch: () => Promise.resolve(responder({}, 401)), URLSearchParams, Node, Event, setTimeout, clearTimeout, Promise, Object, String, Number, Error };
    await abrir('0');
    document.getElementById('admin-auditoria-painel').dataset.disponivel = '1';
    vm.runInNewContext(JS, contexto);
    await assentar();
    expect(destino).toHaveBeenCalledWith('/base/signin/');
    delete window.gestor;
  });

  it('registro indisponível não consulta e esconde a lista', async () => {
    await abrir('0');
    expect(pedidos).toHaveLength(0);
    expect(oculto('consulta')).toBe(true);
  });
});
