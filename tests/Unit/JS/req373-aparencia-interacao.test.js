import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { installJQueryStub } from './helpers/jquery-stub.js';

/**
 * REQ-373 — Aparência no menu da conta (Topbar) e na aba Personalizações do perfil.
 * Scripts e templates são os arquivos REAIS; só o servidor é simulado: cada POST fica pendente até o teste responder.
 */

const ler = (arquivo) => readFileSync(arquivo, 'utf8').replace(/\r\n/g, '\n');
const topbarJs = ler('gestor/assets/global/admin-topbar.js');
const controlesJs = ler('gestor/assets/interface/controles.js');
const perfilJs = ler('gestor/modulos/perfil-usuario/perfil-usuario.js');
const topbarHtml = (lang) => ler(`gestor/resources/${lang}/components/admin-topbar-tailwind/admin-topbar-tailwind.html`);
const perfilHtml = (lang) => ler(`gestor/modulos/perfil-usuario/resources/${lang}/pages/perfil-usuario/perfil-usuario.html`);
const TEMAS = [{ id: 'original', nome: 'Original' }, { id: 'classic', nome: 'Clássico' }, { id: 'light', nome: 'Claro' }, { id: 'dark', nome: 'Escuro' }, { id: 'projeto-x:azul', nome: 'Azul' }];

const $ = (seletor) => document.querySelector(seletor);
const tema = () => document.documentElement.getAttribute('data-c2f-appearance');
const esperar = async () => { for (let i = 0; i < 6; i++) await new Promise((r) => setTimeout(r, 0)); };

let pedidos;
let ouvintes;

/** Bloco do perfil preenchido como o perfil_usuario_editar_aparencia() faz. */
function blocoPerfil(lang, atual) {
  const bloco = /<!-- pref-aparencia < -->([\s\S]*?)<!-- pref-aparencia > -->/.exec(perfilHtml(lang))[1];
  return bloco.replace(/<!-- pref-aparencia-cartao < -->([\s\S]*?)<!-- pref-aparencia-cartao > -->/, (_, celula) => TEMAS.map((t) => celula
    .replaceAll('#aparencia-id#', t.id).replaceAll('#aparencia-nome#', t.nome).replaceAll('#aparencia-marcada#', t.id === atual ? 'checked' : '')).join(''))
    .replaceAll('#aparencia-atual#', atual);
}

function montar({ lang = 'pt-br', atual = 'original', aparencia = true, perfil = true, atributo = true, salva = null } = {}) {
  window.gestor = { language: lang, raiz: '/', raizSemLang: '/', moduloOpcao: 'editar', csrfToken: 'token-x', languages: { codigos: [{ codigo: 'pt-br' }, { codigo: 'en' }] } };
  if (atributo) document.documentElement.setAttribute('data-c2f-appearance', atual);
  if (salva) document.documentElement.setAttribute('data-c2f-aparencia-salva', salva);
  document.body.innerHTML = topbarHtml(lang) + '<main data-admin-main></main>' + (perfil ? `<div id="perfil-usuario-painel" data-perfil-aba-padrao="personalizacoes">
    <button type="button" data-perfil-aba="dados">d</button><button type="button" data-perfil-aba="personalizacoes">p</button>
    <section data-perfil-painel="dados"></section><section data-perfil-painel="personalizacoes" data-perfil-preferencias>${blocoPerfil(lang, atual)}</section></div>` : '');
  const estado = { favoritos: [], catalogo: [], paleta: [], larguraConteudo: 'normal' };
  if (aparencia) estado.aparencia = { atual, padrao: 'original', opcoes: TEMAS };
  $('[data-admin-topbar]').dataset.topbarState = JSON.stringify(estado);
  vm.runInThisContext(controlesJs);
  vm.runInThisContext(topbarJs);
  installJQueryStub();
  vm.runInThisContext(perfilJs);
  window.c2fControles.iniciar(document);
}

const seletor = () => $('#topbar-appearance');
const radio = (id) => $(`[data-perfil-aparencia] input[value="${id}"]`);
const botao = (nome) => $(`[data-aparencia-${nome}]`);
const situacao = (id) => radio(id).closest('[data-aparencia-cartao]').querySelector('[data-aparencia-situacao]').textContent;
function escolherTopbar(id) { seletor().value = id; seletor().dispatchEvent(new Event('change', { bubbles: true })); }
function escolherCartao(id) { radio(id).focus(); radio(id).click(); }
/** Responde o POST `n`: o contrato de cada tela no sucesso, ou o código HTTP do erro. */
async function responder(n, codigo = 200) {
  const { corpo, resolver } = pedidos[n];
  const daTopbar = corpo.get('ajaxOpcao') === 'admin-topbar-aparencia';
  const json = codigo === 200
    ? (daTopbar ? { status: 'Ok', data: { aparencia: corpo.get('aparencia') } } : { status: 'success', message: 'ok', chave: corpo.get('chave'), valor: corpo.get('valor') })
    : { status: daTopbar ? 'Erro' : 'error', message: 'falhou' };
  resolver({ ok: codigo === 200, status: codigo, json: () => Promise.resolve(json) });
  await esperar();
}

beforeEach(() => {
  window.localStorage.clear();
  window.history.replaceState(null, '', '/perfil-usuario/');
  pedidos = [];
  window.fetch = vi.fn((url, init) => new Promise((resolver, recusar) => {
    pedidos.push({ url, init, corpo: new URLSearchParams(init.body), resolver, recusar });
  }));
  // Cada montagem reavalia os scripts: os ouvintes em document/window da anterior não podem sobrar.
  ouvintes = [];
  for (const alvo of [document, window]) {
    const original = alvo.addEventListener;
    vi.spyOn(alvo, 'addEventListener').mockImplementation(function (...args) { ouvintes.push([alvo, args]); return original.apply(alvo, args); });
  }
});

afterEach(() => {
  vi.restoreAllMocks();
  ouvintes.forEach(([alvo, args]) => alvo.removeEventListener(...args));
  document.body.innerHTML = '';
  document.documentElement.removeAttribute('data-c2f-appearance');
  document.documentElement.removeAttribute('data-c2f-aparencia-salva');
  delete window.c2fControles; delete window.c2fAvatar; delete window.c2fAparencia;
});

describe.each(['pt-br', 'en'])('REQ-373 — textos e marcação (%s)', (lang) => {
  const globais = JSON.parse(ler(`gestor/resources/${lang}/variables.json`));
  const modulo = JSON.parse(ler('gestor/modulos/perfil-usuario/perfil-usuario.json')).resources[lang].variables;

  it('todo texto usado existe como variável do idioma', () => {
    const usados = (html, prefixo) => [...new Set([...html.matchAll(new RegExp(`@\\[\\[(${prefixo}[a-z-]*)\\]\\]@`, 'g'))].map((m) => m[1]))];
    const daTopbar = usados(topbarHtml(lang), 'topbar-appearance');
    const doPerfil = usados(perfilHtml(lang), 'prefs-theme-');
    expect(daTopbar).toHaveLength(3);
    expect(doPerfil).toHaveLength(12);
    daTopbar.forEach((id) => expect(globais.filter((v) => v.id === id && v.value), id).toHaveLength(1));
    doPerfil.forEach((id) => expect(modulo.filter((v) => v.id === id && v.value), id).toHaveLength(1));
  });

  it('o seletor fica depois de Largura e antes de Idioma, com o select UI 3.0 rotulado', () => {
    montar({ lang });
    expect([...document.querySelectorAll('#topbar-profile select')].map((s) => s.id)).toEqual(['topbar-content-width', 'topbar-appearance', 'topbar-language']);
    const gatilho = seletor().parentElement.querySelector('[role="combobox"]');
    expect(gatilho.getAttribute('aria-labelledby')).toContain($('label[for="topbar-appearance"]').id);
  });
});

it('os textos do inglês não repetem os do português', () => {
  const valores = (lang) => JSON.parse(ler('gestor/modulos/perfil-usuario/perfil-usuario.json')).resources[lang].variables.filter((v) => v.id.startsWith('prefs-theme-')).map((v) => v.value);
  valores('en').forEach((v) => expect(valores('pt-br')).not.toContain(v));
});

describe('REQ-373 — seletor da Topbar', () => {
  it('sem `aparencia` no estado o seletor fica oculto e o <html> não muda', () => {
    montar({ aparencia: false, perfil: false, atributo: false });
    expect($('[data-topbar-aparencia]').hidden).toBe(true);
    expect(seletor().options).toHaveLength(0);
    expect(document.documentElement.hasAttribute('data-c2f-appearance')).toBe(false);
  });

  it('com estado mas sem tema aplicado no <html> o seletor também fica oculto', () => {
    montar({ perfil: false, atributo: false });
    expect($('[data-topbar-aparencia]').hidden).toBe(true);
    expect(document.documentElement.hasAttribute('data-c2f-appearance')).toBe(false);
  });

  it('lista os temas do catálogo com o atual escolhido', async () => {
    montar({ atual: 'classic' });
    await esperar();
    expect($('[data-topbar-aparencia]').hidden).toBe(false);
    expect([...seletor().options].map((o) => [o.value, o.textContent])).toEqual(TEMAS.map((t) => [t.id, t.nome]));
    expect(seletor().parentElement.querySelector('[role="combobox"]').textContent).toBe('Clássico');
    expect(window.fetch).not.toHaveBeenCalled();
  });

  it('aplica na hora, grava uma vez com CSRF, anuncia e avisa pelo evento', async () => {
    montar();
    const avisos = vi.fn();
    document.addEventListener('c2f:preferencia-atualizada', avisos);
    escolherTopbar('classic');
    expect(tema()).toBe('classic');
    expect(pedidos).toHaveLength(1);
    expect(Object.fromEntries(pedidos[0].corpo)).toEqual({ ajax: 'sim', opcao: 'editar', ajaxOpcao: 'admin-topbar-aparencia', aparencia: 'classic' });
    expect(pedidos[0].init.headers['X-CSRF-Token']).toBe('token-x');
    expect(avisos).not.toHaveBeenCalled();
    await responder(0);
    expect(avisos).toHaveBeenCalledOnce();
    expect(avisos.mock.calls[0][0].detail).toEqual({ chave: 'admin_appearance', valor: 'classic', origem: 'topbar' });
    expect($('[data-topbar-status]').textContent).toBe('@[[topbar-appearance-saved]]@');
    expect($('[data-topbar-status]').getAttribute('aria-live')).toBe('polite');
  });

  it('troca rápida: uma requisição por vez, a última escolha vence e as do meio não são enviadas', async () => {
    montar();
    escolherTopbar('classic'); escolherTopbar('projeto-x:azul'); escolherTopbar('original'); escolherTopbar('projeto-x:azul');
    expect(tema()).toBe('projeto-x:azul');
    expect(pedidos).toHaveLength(1);
    await responder(0);
    expect(pedidos).toHaveLength(2);
    expect(pedidos[1].corpo.get('aparencia')).toBe('projeto-x:azul');
    expect(tema()).toBe('projeto-x:azul');
    await responder(1);
    expect(pedidos).toHaveLength(2);
    expect(seletor().value).toBe('projeto-x:azul');
  });

  it('voltar à opção que acabou de ser confirmada não gera outra requisição', async () => {
    montar();
    escolherTopbar('classic'); escolherTopbar('original'); escolherTopbar('classic');
    await responder(0);
    expect(pedidos).toHaveLength(1);
    expect(tema()).toBe('classic');
  });

  it('falha de uma escolha já substituída não anuncia erro nem desfaz a última', async () => {
    montar();
    escolherTopbar('classic'); escolherTopbar('projeto-x:azul');
    await responder(0, 500);
    expect(tema()).toBe('projeto-x:azul');
    expect(pedidos).toHaveLength(2);
    await responder(1);
    expect(tema()).toBe('projeto-x:azul');
    expect($('[data-topbar-aparencia-erro]').hidden).toBe(true);
    expect($('[data-topbar-error]').hidden).toBe(true);
  });

  it('erro na segunda gravação volta ao valor confirmado pela primeira', async () => {
    montar();
    escolherTopbar('classic'); escolherTopbar('projeto-x:azul');
    await responder(0);
    await responder(1, 500);
    expect(tema()).toBe('classic');
    expect(seletor().value).toBe('classic');
  });

  it.each([400, 401, 405, 500, 503])('HTTP %i: volta, anuncia no menu, mantém o foco e aceita nova tentativa', async (codigo) => {
    montar();
    $('[data-topbar-toggle="topbar-profile"]').click();
    const gatilho = seletor().parentElement.querySelector('[role="combobox"]');
    gatilho.focus();
    escolherTopbar('classic');
    expect(seletor().disabled).toBe(false);
    await responder(0, codigo);
    expect(tema()).toBe('original');
    expect(seletor().value).toBe('original');
    const erro = $('[data-topbar-aparencia-erro]');
    expect(erro.getAttribute('role')).toBe('alert');
    expect(erro.hidden).toBe(false);
    expect(erro.textContent).toBe('@[[topbar-appearance-error]]@');
    expect(document.activeElement).toBe(gatilho);

    escolherTopbar('classic');
    expect(erro.hidden).toBe(true);
    await responder(1);
    expect(tema()).toBe('classic');
  });

  it('erro de rede com o menu já fechado aparece na mensagem geral da Topbar', async () => {
    montar();
    escolherTopbar('classic');
    pedidos[0].recusar(new TypeError('rede'));
    await esperar();
    expect(tema()).toBe('original');
    expect($('[data-topbar-aparencia-erro]').hidden).toBe(true);
    expect($('[data-topbar-error]').textContent).toBe('@[[topbar-appearance-error]]@');
    expect($('[data-topbar-error]').hidden).toBe(false);
  });

  it('resposta 200 que não confirma o valor pedido conta como erro', async () => {
    montar();
    escolherTopbar('classic');
    pedidos[0].resolver({ ok: true, status: 200, json: () => Promise.resolve({ status: 'Ok', data: { aparencia: 'original' } }) });
    await esperar();
    expect(tema()).toBe('original');
  });
});

describe('REQ-373 — cartões do perfil', () => {
  it('sem temas na página (iframe distribuído) o bloco continua oculto', () => {
    montar({ atributo: false, aparencia: false });
    expect($('[data-perfil-aparencia]').hidden).toBe(true);
  });

  it('um cartão por tema, com nome, miniatura decorativa e "em uso" em texto; rádios fora do formulário', () => {
    montar({ atual: 'classic' });
    expect($('[data-perfil-aparencia]').hidden).toBe(false);
    expect(document.querySelectorAll('[data-aparencia-cartao]')).toHaveLength(TEMAS.length);
    expect(radio('classic').checked).toBe(true);
    expect(situacao('classic')).toBe('@[[prefs-theme-in-use]]@');
    expect(situacao('original')).toBe('');
    document.querySelectorAll('[data-aparencia-miniatura]').forEach((m) => expect(m.getAttribute('aria-hidden')).toBe('true'));
    document.querySelectorAll('[data-perfil-aparencia] input').forEach((r) => expect(r.getAttribute('form')).toBe(''));
  });

  it('selecionar mostra a prévia sem gravar, sem evento e sem mexer no seletor da Topbar', () => {
    montar();
    const avisos = vi.fn();
    document.addEventListener('c2f:preferencia-atualizada', avisos);
    escolherCartao('classic');
    expect(tema()).toBe('classic');
    expect(situacao('classic')).toBe('@[[prefs-theme-preview]]@');
    expect(situacao('original')).toBe('@[[prefs-theme-in-use]]@');
    expect(seletor().value).toBe('original');
    expect(botao('aplicar').getAttribute('aria-disabled')).toBe('false');
    expect(window.fetch).not.toHaveBeenCalled();
    expect(avisos).not.toHaveBeenCalled();
  });

  it('Cancelar desfaz a prévia e o botão usado mantém o foco', () => {
    montar();
    escolherCartao('classic');
    botao('cancelar').focus(); botao('cancelar').click();
    expect(tema()).toBe('original');
    expect(radio('original').checked).toBe(true);
    expect(document.activeElement).toBe(botao('cancelar'));
    expect(botao('aplicar').getAttribute('aria-disabled')).toBe('true');
    expect(window.fetch).not.toHaveBeenCalled();
  });

  it('REQ-399 e REQ-400: volta pelos quatro temas, um pedido por troca; prévia cancelada não grava', async () => {
    montar();
    for (const id of ['light', 'dark']) {
      escolherCartao(id);
      expect(tema()).toBe(id);
      botao('cancelar').click();
      expect([tema(), pedidos.length]).toEqual(['original', 0]);
    }
    for (const [n, id] of ['light', 'dark', 'classic', 'original'].entries()) {
      escolherTopbar(id);
      expect(tema()).toBe(id);
      await responder(n);
      expect([tema(), seletor().value, radio(id).checked, pedidos.length]).toEqual([id, id, true, n + 1]);
    }
    expect(pedidos.map((p) => p.corpo.get('aparencia'))).toEqual(['light', 'dark', 'classic', 'original']);
  });

  it('Escape no grupo desfaz a prévia e devolve o foco ao rádio em uso', () => {
    montar();
    escolherCartao('classic');
    const tecla = new KeyboardEvent('keydown', { key: 'Escape', bubbles: true, cancelable: true });
    radio('classic').dispatchEvent(tecla);
    expect(tecla.defaultPrevented).toBe(true);
    expect(tema()).toBe('original');
    expect(document.activeElement).toBe(radio('original'));
    const semPrevia = new KeyboardEvent('keydown', { key: 'Escape', bubbles: true, cancelable: true });
    radio('original').dispatchEvent(semPrevia);
    expect(semPrevia.defaultPrevented).toBe(false);
  });

  it('sair da aba ou da página desfaz a prévia', () => {
    montar();
    escolherCartao('classic');
    $('[data-perfil-aba="dados"]').click();
    expect(tema()).toBe('original');
    escolherCartao('classic');
    window.dispatchEvent(new Event('pagehide'));
    expect(tema()).toBe('original');
    expect(window.fetch).not.toHaveBeenCalled();
  });

  it('Aplicar grava pelo endpoint do perfil, anuncia e sincroniza a Topbar', async () => {
    montar();
    const avisos = vi.fn();
    document.addEventListener('c2f:preferencia-atualizada', avisos);
    escolherCartao('classic');
    botao('aplicar').focus(); botao('aplicar').click();
    expect(Object.fromEntries(pedidos[0].corpo)).toEqual({ ajax: 'sim', ajaxOpcao: 'preferencia-salvar', chave: 'admin_appearance', valor: 'classic' });
    botao('aplicar').click();
    expect(pedidos).toHaveLength(1);
    await responder(0);
    expect(avisos.mock.calls[0][0].detail.origem).toBe('perfil');
    expect(seletor().value).toBe('classic');
    expect(situacao('classic')).toBe('@[[prefs-theme-in-use]]@');
    expect($('#perfil-aparencia-msg').textContent).toBe('@[[prefs-theme-saved]]@');
    expect($('#perfil-aparencia-msg').parentElement.getAttribute('aria-live')).toBe('polite');
    expect(document.activeElement).toBe(botao('aplicar'));
  });

  it('Restaurar original grava `original`, inclusive com prévia aberta', async () => {
    montar({ atual: 'classic' });
    escolherCartao('projeto-x:azul');
    botao('restaurar').click();
    expect(tema()).toBe('original');
    expect(pedidos[0].corpo.get('valor')).toBe('original');
    await responder(0);
    expect(radio('original').checked).toBe(true);
    expect(botao('restaurar').getAttribute('aria-disabled')).toBe('true');
    botao('restaurar').click();
    expect(pedidos).toHaveLength(1);
  });

  it('erro ao aplicar volta ao confirmado, anuncia, mantém o foco e aceita nova tentativa', async () => {
    montar();
    escolherCartao('classic');
    botao('aplicar').focus(); botao('aplicar').click();
    await responder(0, 500);
    expect(tema()).toBe('original');
    expect(radio('original').checked).toBe(true);
    expect($('#perfil-aparencia-msg').textContent).toBe('@[[prefs-theme-error]]@');
    expect($('#perfil-aparencia-msg').classList.contains('hidden')).toBe(false);
    expect(document.activeElement).toBe(botao('aplicar'));
    escolherCartao('classic'); botao('aplicar').click();
    await responder(1);
    expect(tema()).toBe('classic');
  });
});

describe('REQ-373 — os dois controles juntos', () => {
  it('a escolha da Topbar fecha a prévia aberta e marca o cartão', async () => {
    montar();
    escolherCartao('projeto-x:azul');
    escolherTopbar('classic');
    expect(tema()).toBe('classic');
    expect(radio('classic').checked).toBe(true);
    expect(botao('aplicar').getAttribute('aria-disabled')).toBe('true');
    await responder(0);
    expect(situacao('classic')).toBe('@[[prefs-theme-in-use]]@');
    expect($('#perfil-aparencia-msg').classList.contains('hidden')).toBe(true);
  });

  it('Topbar e perfil dividem a mesma fila: vence a última, uma requisição por vez', async () => {
    montar();
    escolherTopbar('classic');
    escolherCartao('projeto-x:azul'); botao('aplicar').click();
    expect(pedidos).toHaveLength(1);
    await responder(0);
    expect(pedidos).toHaveLength(2);
    expect(pedidos[1].corpo.get('ajaxOpcao')).toBe('preferencia-salvar');
    expect(tema()).toBe('projeto-x:azul');
    await responder(1);
    expect(seletor().value).toBe('projeto-x:azul');
    expect(radio('projeto-x:azul').checked).toBe(true);
  });

  it('gravação confirmada com outra prévia aberta não derruba a prévia; Cancelar vai ao novo valor', async () => {
    montar();
    escolherTopbar('classic');
    escolherCartao('projeto-x:azul');
    await responder(0);
    expect(tema()).toBe('projeto-x:azul');
    botao('cancelar').click();
    expect(tema()).toBe('classic');
  });

  it('prévia igual ao valor que voltou a ser o em uso é encerrada', async () => {
    montar();
    escolherTopbar('classic');
    escolherCartao('original');
    expect(botao('aplicar').getAttribute('aria-disabled')).toBe('false');
    await responder(0, 500);
    expect(tema()).toBe('original');
    expect(situacao('original')).toBe('@[[prefs-theme-in-use]]@');
    expect(botao('aplicar').getAttribute('aria-disabled')).toBe('true');
    expect(botao('cancelar').getAttribute('aria-disabled')).toBe('true');
  });

  it('evento de fora atualiza os dois sem gravar de novo', () => {
    montar();
    document.dispatchEvent(new CustomEvent('c2f:preferencia-atualizada', { detail: { chave: 'admin_content_width', valor: 'full', origem: 'perfil' } }));
    expect(tema()).toBe('original');
    document.dispatchEvent(new CustomEvent('c2f:preferencia-atualizada', { detail: { chave: 'admin_appearance', valor: 'classic', origem: 'perfil' } }));
    expect([tema(), seletor().value, radio('classic').checked]).toEqual(['classic', 'classic', true]);
    expect(window.fetch).not.toHaveBeenCalled();
  });
});

describe('REQ-427 — endereço de emergência', () => {
  const abrir = () => {
    window.history.replaceState({ x: 1 }, '', '/perfil-usuario/?a=b%20c&aparencia-emergencia=1#personalizacoes');
    montar({ atual: 'original', salva: 'dark' });
  };

  it('abre no Original sem gravar; a escolha gravada aparece como em uso no perfil', async () => {
    abrir();
    await esperar();
    expect(tema()).toBe('original');
    expect(seletor().value).toBe('original');
    const rotulo = (nome) => $('[data-perfil-aparencia]').getAttribute(`data-rotulo-${nome}`);
    expect([situacao('dark'), situacao('original')]).toEqual([rotulo('em-uso'), rotulo('previa')]);
    botao('cancelar').click();
    window.dispatchEvent(new Event('pagehide'));
    $('[data-perfil-aba="dados"]').click();
    expect(tema()).toBe('original');
    expect(window.fetch).not.toHaveBeenCalled();
  });

  it('escolher na Topbar o tema que já estava gravado só o mostra', async () => {
    abrir();
    escolherTopbar('dark');
    await esperar();
    expect(tema()).toBe('dark');
    expect(seletor().value).toBe('dark');
    expect(window.fetch).not.toHaveBeenCalled();
  });

  it('escolher outro tema grava uma vez; erro volta ao Original, e não ao tema com problema', async () => {
    abrir();
    escolherTopbar('light');
    expect(tema()).toBe('light');
    await responder(0, 500);
    expect(tema()).toBe('original');
    expect(seletor().value).toBe('original');
    expect(window.location.search).toContain('aparencia-emergencia=1');
    escolherTopbar('light');
    await responder(1);
    expect(tema()).toBe('light');
    expect(seletor().value).toBe('light');
    expect(pedidos.map((p) => p.corpo.get('aparencia'))).toEqual(['light', 'light']);
    expect(window.location.href).toMatch(/\/perfil-usuario\/\?a=b(\+|%20)c#personalizacoes$/);
  });

  it('trocar de idioma não leva o parâmetro: Topbar, perfil sem Topbar e página com tradução', async () => {
    const destinos = [];
    const ir = vi.spyOn(window.location, 'assign').mockImplementation((url) => { destinos.push(new URL(url, 'http://localhost').search); });
    abrir();
    $('#topbar-language').value = 'en';
    $('#topbar-language').dispatchEvent(new Event('change', { bubbles: true }));
    expect(destinos).toHaveLength(1);
    expect(destinos[0]).toMatch(/^\?a=b(\+|%20)c$/);
    ir.mockRestore();

    // As outras duas saídas ficam em funções internas: o trecho real roda com um endereço dado.
    const perfil = /function trocarIdioma\(codigo\) \{[\s\S]*?\n\t\}/.exec(perfilJs)[0];
    const pagina = /window\.gestorUrlIdiomaPagina = (function[\s\S]*?\n\t\});/.exec(ler('gestor/assets/global/global.js'))[1];
    const href = 'http://localhost/perfil-usuario/?a=1&aparencia-emergencia=1';
    const location = { ...Object.fromEntries(['origin', 'pathname', 'search'].map((k) => [k, new URL(href)[k]])), href, assign: (url) => destinos.push(url) };
    const janela = { location, gestor: { raizSemLang: '/', language: 'pt-br', pageLanguageUrls: { en: '/en/profile/' } } };
    new Function('window', 'gestor', 'document', `${perfil}; trocarIdioma('en');`)(janela, janela.gestor, { getElementById: () => null });
    expect(destinos[1]).toBe('http://localhost/en/perfil-usuario/?a=1#personalizacoes');
    const traduzir = new Function('window', 'idiomaEscolhaGuardar', `return ${pagina};`)(janela, () => {});
    expect(traduzir('en')).toBe('http://localhost/en/profile/?a=1');
  });

  it.each(['restaurar', 'aplicar'])('no perfil, "%s" troca de vez a escolha gravada pelo Original', async (nome) => {
    abrir();
    botao(nome).click();
    expect(pedidos).toHaveLength(1);
    expect(pedidos[0].corpo.get('valor')).toBe('original');
    await responder(0);
    expect(tema()).toBe('original');
    expect(situacao('original')).toBe($('[data-perfil-aparencia]').getAttribute('data-rotulo-em-uso'));
    expect(botao('restaurar').getAttribute('aria-disabled')).toBe('true');
  });
});
