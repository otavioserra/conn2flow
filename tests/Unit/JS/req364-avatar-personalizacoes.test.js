import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import vm from 'node:vm';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { installJQueryStub } from './helpers/jquery-stub.js';

/**
 * REQ-364 / BATCH-374 — avatar reativo (Topbar, prévia do perfil e Editbar), fallback silencioso do
 * Gravatar (d=404) e aba Personalizações (persistência por AJAX, reversão em erro, movimento reduzido
 * e largura do conteúdo sincronizada com a Topbar).
 *
 * Os scripts e os templates são os arquivos REAIS. O template do perfil é preenchido como o PHP faz:
 * blocos do avatar removidos (sem foto), marcadores `#…#` trocados pelos valores.
 */

const RAIZ = process.cwd();
const ler = (rel) => readFileSync(resolve(RAIZ, rel), 'utf8');
const executar = (rel) => vm.runInThisContext(ler(rel), { filename: rel });

function templatePerfil(lang, valores = {}) {
  let html = ler(`gestor/modulos/perfil-usuario/resources/${lang}/pages/perfil-usuario/perfil-usuario.html`);
  html = html.replace(/<!-- avatar-img < -->[\s\S]*?<!-- avatar-img > -->/g, '');
  html = html.replace(/<!-- pref-idioma < -->[\s\S]*?<!-- pref-idioma > -->/,
    '<option value="pt-br" selected>Português</option><option value="en">English</option>');
  html = html.replace(/#(chk|sel)-([a-z_]+)(?:-([a-z]+))?#/g, (_, tipo, chave, valor) => {
    const atual = valores[chave];
    if (tipo === 'chk') return atual === '1' ? 'checked' : '';
    return atual === valor ? 'selected' : '';
  });
  html = html.replace('#avatar-remover-oculto#', valores.personalizada ? '' : 'hidden');
  html = html.replace(/#avatar-origem#/g, 'nenhum').replace('#avatar-origem-rotulo#', 'Padrão');
  html = html.replace('#avatar-limite#', '3145728').replace('#avatar-galeria-url#', '/admin-arquivos/?paginaIframe=sim');
  return html.replace(/#[a-z_-]+#/g, '');
}

function topbarAvatar() {
  return '<header data-topbar-simulada><span data-c2f-avatar id="tb-botao"><i data-lucide="user"></i></span>'
    + '<div id="topbar-profile"><span data-c2f-avatar id="tb-cabecalho"><i data-lucide="user"></i></span></div></header>';
}

let respostas;
let requisicoes;

function instalarFetch() {
  requisicoes = [];
  respostas = [];
  window.fetch = vi.fn((url, init) => {
    const corpo = init && init.body;
    requisicoes.push({ url, corpo: corpo instanceof URLSearchParams ? corpo : (typeof corpo === 'string' ? new URLSearchParams(corpo) : corpo) });
    const json = respostas.length ? respostas.shift() : { status: 'success', message: 'ok' };
    return Promise.resolve({ status: 200, json: () => Promise.resolve(json) });
  });
}

const esperar = () => new Promise((r) => setTimeout(r, 0));

describe('REQ-364 — c2fAvatar (admin-topbar.js)', () => {
  beforeEach(() => {
    document.body.innerHTML = topbarAvatar();
    delete window.c2fAvatar;
    executar('gestor/assets/global/admin-topbar.js');
  });

  it('coloca a foto em todos os contêineres e avisa a página', () => {
    const ouvinte = vi.fn();
    document.addEventListener('c2f:avatar-atualizado', ouvinte);
    window.c2fAvatar.atualizar({ url: '/files/eu.webp', origem: 'arquivo' });

    for (const id of ['tb-botao', 'tb-cabecalho']) {
      const img = document.querySelector(`#${id} [data-c2f-avatar-img]`);
      expect(img).not.toBeNull();
      expect(img.getAttribute('src')).toBe('/files/eu.webp');
      expect(img.getAttribute('alt')).toBe('');
      expect(img.getAttribute('data-avatar-origem')).toBe('arquivo');
      expect(document.querySelector(`#${id} [data-lucide="user"]`)).not.toBeNull();
    }
    expect(ouvinte).toHaveBeenCalledOnce();
    expect(ouvinte.mock.calls[0][0].detail.url).toBe('/files/eu.webp');
  });

  it('Gravatar 404 cai em silêncio para o ícone (onerror sem atributo inline)', () => {
    const url = 'https://www.gravatar.com/avatar/' + 'a'.repeat(64) + '?s=160&d=404';
    window.c2fAvatar.atualizar({ url, origem: 'gravatar' });
    const img = document.querySelector('#tb-botao [data-c2f-avatar-img]');
    expect(img.getAttribute('data-avatar-origem')).toBe('gravatar');
    expect(img.hasAttribute('onerror')).toBe(false);

    img.dispatchEvent(new window.Event('error'));

    expect(document.querySelector('#tb-botao [data-c2f-avatar-img]')).toBeNull();
    expect(document.querySelector('#tb-botao [data-lucide="user"]')).not.toBeNull();
  });

  it('sem URL (foto removida e Gravatar desligado) volta ao ícone', () => {
    window.c2fAvatar.atualizar({ url: '/files/eu.webp', origem: 'arquivo' });
    window.c2fAvatar.atualizar({ url: null, origem: 'nenhum' });
    expect(document.querySelectorAll('[data-c2f-avatar-img]').length).toBe(0);
  });

  it('recusa endereço de outra origem ou protocolo perigoso', () => {
    for (const url of ['https://evil.test/a.png', 'javascript:alert(1)', 'https://www.gravatar.com.evil.test/avatar/x', 'http://www.gravatar.com/avatar/x']) {
      window.c2fAvatar.atualizar({ url, origem: 'gravatar' });
      expect(document.querySelector('[data-c2f-avatar-img]'), url).toBeNull();
    }
  });
});

describe.each(['pt-br', 'en'])('REQ-364 — perfil-usuario.js (%s)', (lang) => {
  let T;

  beforeEach(() => {
    window.localStorage.clear();
    window.history.replaceState(null, '', '/perfil-usuario/');
    document.documentElement.removeAttribute('data-c2f-reduced-motion');
    // Scripts carregados com a página vazia (como em perfil-usuario.painel.test.js): `iniciar()` roda uma
    // vez só, chamado pelo teste depois de montar o template.
    document.body.innerHTML = '';
    instalarFetch();
    window.confirm = vi.fn(() => true);
    delete window.c2fAvatar;
    executar('gestor/assets/global/admin-topbar.js');
    installJQueryStub();
    executar('gestor/modulos/perfil-usuario/perfil-usuario.js');
    T = window.perfilUsuarioPainel;
    document.body.innerHTML = topbarAvatar() + templatePerfil(lang, { admin_content_width: 'normal', ui_reduzir_animacoes: '0', avatar_usar_gravatar: '1', editbar_ativa: '1' });
    // O iframe do seletor não navega no teste (o happy-dom buscaria a URL de verdade).
    const iframe = document.querySelector('[data-perfil-avatar-iframe]');
    Object.defineProperty(iframe, 'src', { configurable: true, get() { return this.dataset.srcTeste || ''; }, set(v) { this.dataset.srcTeste = v; } });
  });

  afterEach(() => { document.documentElement.removeAttribute('data-c2f-reduced-motion'); });

  it('a aba Personalizações existe e abre por #personalizacoes', () => {
    window.history.replaceState(null, '', '/perfil-usuario/#personalizacoes');
    T.iniciar();
    const aba = document.querySelector('[data-perfil-aba="personalizacoes"]');
    expect(aba).not.toBeNull();
    expect(aba.closest('[data-c2f-abas]')).not.toBeNull();
    expect(aba.getAttribute('aria-selected')).toBe('true');
    expect(document.querySelector('[data-perfil-painel="personalizacoes"]').classList.contains('hidden')).toBe(false);
    expect(document.querySelector('[data-perfil-painel="dados"]').classList.contains('hidden')).toBe(true);
  });

  it('também abre por ?aba=personalizacoes', () => {
    window.history.replaceState(null, '', '/perfil-usuario/?aba=personalizacoes');
    expect(T.abaDaUrl()).toBe('personalizacoes');
  });

  it('as chavinhas e seletores não têm `name` (não vão no formulário do Gestor)', () => {
    const controles = document.querySelectorAll('[data-perfil-preferencia], [data-perfil-idioma], [data-perfil-avatar-arquivo]');
    expect(controles.length).toBeGreaterThanOrEqual(7);
    controles.forEach((c) => expect(c.hasAttribute('name')).toBe(false));
    const chaves = Array.from(document.querySelectorAll('[data-perfil-preferencia]')).map((c) => c.getAttribute('data-perfil-preferencia')).sort();
    expect(chaves).toEqual(['admin_content_width', 'avatar_usar_gravatar', 'dashboard_densidade', 'dashboard_widgets_modo',
      'dashboard_widgets_primeiro', 'editbar_ativa', 'ui_contraste_elevado', 'ui_escala_texto', 'ui_reduzir_animacoes']);
  });

  it('desligar a Editbar grava editbar_ativa=0 por POST', async () => {
    T.iniciar();
    const chave = document.querySelector('[data-perfil-preferencia="editbar_ativa"]');
    expect(chave.checked).toBe(true);
    respostas.push({ status: 'success', message: 'ok', chave: 'editbar_ativa', valor: '0' });
    chave.checked = false;
    chave.dispatchEvent(new window.Event('change', { bubbles: true }));
    await esperar(); await esperar();

    expect(requisicoes).toHaveLength(1);
    const corpo = requisicoes[0].corpo;
    expect(corpo.get('ajax')).toBe('sim');
    expect(corpo.get('ajaxOpcao')).toBe('preferencia-salvar');
    expect(corpo.get('chave')).toBe('editbar_ativa');
    expect(corpo.get('valor')).toBe('0');
    expect(corpo.has('id_usuarios')).toBe(false);
  });

  it('reduzir animações aplica data-c2f-reduced-motion no <html> na hora, e tira ao desligar', async () => {
    T.iniciar();
    const chave = document.querySelector('[data-perfil-preferencia="ui_reduzir_animacoes"]');
    respostas.push({ status: 'success', chave: 'ui_reduzir_animacoes', valor: '1' });
    chave.checked = true;
    chave.dispatchEvent(new window.Event('change'));
    await esperar(); await esperar();
    expect(document.documentElement.getAttribute('data-c2f-reduced-motion')).toBe('1');

    respostas.push({ status: 'success', chave: 'ui_reduzir_animacoes', valor: '0' });
    chave.checked = false;
    chave.dispatchEvent(new window.Event('change'));
    await esperar(); await esperar();
    expect(document.documentElement.hasAttribute('data-c2f-reduced-motion')).toBe(false);
  });

  it('erro do servidor desfaz a chavinha e não aplica o efeito', async () => {
    T.iniciar();
    const chave = document.querySelector('[data-perfil-preferencia="ui_reduzir_animacoes"]');
    respostas.push({ status: 'error', message: 'falhou' });
    chave.checked = true;
    chave.dispatchEvent(new window.Event('change'));
    await esperar(); await esperar();
    expect(chave.checked).toBe(false);
    expect(document.documentElement.hasAttribute('data-c2f-reduced-motion')).toBe(false);
    expect(document.getElementById('perfil-preferencias-msg').textContent).toBe('falhou');
  });

  it('largura do conteúdo avisa a Topbar e acompanha a escolha feita nela', async () => {
    T.iniciar();
    const seletor = document.querySelector('[data-perfil-preferencia="admin_content_width"]');
    const ouvinte = vi.fn();
    document.addEventListener('c2f:preferencia-atualizada', ouvinte);
    respostas.push({ status: 'success', chave: 'admin_content_width', valor: 'full' });
    seletor.value = 'full';
    seletor.dispatchEvent(new window.Event('change'));
    await esperar(); await esperar();
    expect(ouvinte.mock.calls.some((c) => c[0].detail.chave === 'admin_content_width' && c[0].detail.valor === 'full' && c[0].detail.origem === 'perfil')).toBe(true);

    document.dispatchEvent(new window.CustomEvent('c2f:preferencia-atualizada', { detail: { chave: 'admin_content_width', valor: 'expanded', origem: 'topbar' } }));
    expect(seletor.value).toBe('expanded');
    expect(requisicoes).toHaveLength(1);
  });

  it('desligar o Gravatar troca o avatar da Topbar e o rótulo de origem', async () => {
    T.iniciar();
    window.c2fAvatar.atualizar({ url: 'https://www.gravatar.com/avatar/' + 'b'.repeat(64) + '?s=160&d=404', origem: 'gravatar' });
    expect(document.querySelectorAll('[data-c2f-avatar-img]').length).toBe(3);

    const chave = document.querySelector('[data-perfil-preferencia="avatar_usar_gravatar"]');
    respostas.push({ status: 'success', chave: 'avatar_usar_gravatar', valor: '0', avatar: { url: null, origem: 'nenhum', personalizada: false } });
    chave.checked = false;
    chave.dispatchEvent(new window.Event('change'));
    await esperar(); await esperar();

    expect(document.querySelectorAll('[data-c2f-avatar-img]').length).toBe(0);
    const rotulo = document.querySelector('[data-perfil-avatar-origem]');
    expect(rotulo.getAttribute('data-origem')).toBe('nenhum');
    expect(rotulo.textContent).toBe(rotulo.getAttribute('data-rotulo-nenhum'));
  });

  it('foto escolhida na biblioteca: POST do caminho e reflexo imediato na prévia e na Topbar', async () => {
    T.iniciar();
    const abrir = document.querySelector('[data-perfil-avatar-galeria]');
    expect(abrir).not.toBeNull();
    abrir.click();
    const iframe = document.querySelector('[data-perfil-avatar-iframe]');
    expect(iframe.src).toBe('/admin-arquivos/?paginaIframe=sim');

    respostas.push({ status: 'success', message: 'Foto', avatar: { url: '/files/eu.webp', origem: 'arquivo', personalizada: true } });
    const dados = { caminho: '/files/eu.webp', tipo: 'image/webp', imgSrc: '/files/mini/eu.webp' };
    window.dispatchEvent(new window.MessageEvent('message', {
      origin: window.location.origin, source: iframe.contentWindow,
      data: JSON.stringify({ moduloId: 'admin-arquivos', data: JSON.stringify(dados) }),
    }));
    await esperar(); await esperar();

    expect(requisicoes).toHaveLength(1);
    expect(requisicoes[0].corpo.get('ajaxOpcao')).toBe('avatar-galeria');
    expect(requisicoes[0].corpo.get('caminho')).toBe('files/eu.webp');
    expect(document.querySelector('[data-perfil-avatar-previa] [data-c2f-avatar-img]').getAttribute('src')).toBe('/files/eu.webp');
    expect(document.querySelector('#tb-botao [data-c2f-avatar-img]').getAttribute('src')).toBe('/files/eu.webp');
    expect(document.querySelector('[data-perfil-avatar-remover]').hidden).toBe(false);
  });

  it('mensagem de outra origem ou que não é imagem é ignorada', async () => {
    T.iniciar();
    document.querySelector('[data-perfil-avatar-galeria]').click();
    const iframe = document.querySelector('[data-perfil-avatar-iframe]');
    window.dispatchEvent(new window.MessageEvent('message', {
      origin: 'https://evil.test', source: iframe.contentWindow,
      data: JSON.stringify({ moduloId: 'admin-arquivos', data: JSON.stringify({ caminho: 'files/x.png', tipo: 'image/png' }) }),
    }));
    window.dispatchEvent(new window.MessageEvent('message', {
      origin: window.location.origin, source: iframe.contentWindow,
      data: JSON.stringify({ moduloId: 'admin-arquivos', data: JSON.stringify({ caminho: 'files/doc.pdf', tipo: 'application/pdf' }) }),
    }));
    await esperar();
    expect(requisicoes).toHaveLength(0);
  });

  it('remover foto pede confirmação e volta ao padrão', async () => {
    document.querySelector('[data-perfil-avatar-remover]').hidden = false;
    T.iniciar();
    window.c2fAvatar.atualizar({ url: '/files/eu.webp', origem: 'arquivo' });
    respostas.push({ status: 'success', message: 'Removida', avatar: { url: null, origem: 'nenhum', personalizada: false } });
    document.querySelector('[data-perfil-avatar-remover]').click();
    await esperar(); await esperar(); await esperar();

    expect(window.confirm).toHaveBeenCalled();
    expect(requisicoes[0].corpo.get('ajaxOpcao')).toBe('avatar-remover');
    expect(document.querySelectorAll('[data-c2f-avatar-img]').length).toBe(0);
    expect(document.querySelector('[data-perfil-avatar-remover]').hidden).toBe(true);
  });

  it('envio direto recusa SVG e arquivo acima do limite no cliente', async () => {
    T.iniciar();
    const entrada = document.querySelector('[data-perfil-avatar-arquivo]');
    const enviar = (arquivo) => {
      Object.defineProperty(entrada, 'files', { value: [arquivo], configurable: true });
      entrada.dispatchEvent(new window.Event('change'));
    };
    enviar(new window.File(['<svg/>'], 'a.svg', { type: 'image/svg+xml' }));
    enviar(new window.File([new Uint8Array(3145729)], 'grande.png', { type: 'image/png' }));
    await esperar();
    expect(requisicoes).toHaveLength(0);

    respostas.push({ status: 'success', message: 'ok', avatar: { url: '/avatares/' + 'c'.repeat(32) + '.webp', origem: 'arquivo', personalizada: true } });
    enviar(new window.File([new Uint8Array(10)], 'eu.png', { type: 'image/png' }));
    await esperar(); await esperar();
    expect(requisicoes).toHaveLength(1);
    expect(requisicoes[0].corpo).toBeInstanceOf(window.FormData);
    expect(requisicoes[0].corpo.get('ajaxOpcao')).toBe('avatar-upload');
  });
});

describe('REQ-364 — paridade e Editbar', () => {
  it('templates do perfil, da Topbar e da Editbar têm a mesma estrutura de avatar em pt-br e en', () => {
    const pares = [
      'gestor/modulos/perfil-usuario/resources/%s/pages/perfil-usuario/perfil-usuario.html',
      'gestor/resources/%s/components/admin-topbar-tailwind/admin-topbar-tailwind.html',
      'gestor/modulos/dashboard/resources/%s/pages/dashboard-site-toolbar/dashboard-site-toolbar.html',
    ];
    for (const p of pares) {
      const [pt, en] = ['pt-br', 'en'].map((l) => ler(p.replace('%s', l)));
      const assinatura = (h) => (h.match(/data-c2f-avatar(?:-img)?|<!-- [a-z-]+ [<>] -->|data-perfil-[a-z-]+/g) || []).join('|');
      expect(assinatura(en), p).toBe(assinatura(pt));
      expect(pt.includes('data-c2f-avatar-img'), p).toBe(true);
      expect(/onerror=/.test(pt), p).toBe(false);
    }
  });

  it('a Editbar mantém os atributos do overflow (REQ-363) no dropdown do usuário', () => {
    for (const lang of ['pt-br', 'en']) {
      document.body.innerHTML = ler(`gestor/modulos/dashboard/resources/${lang}/pages/dashboard-site-toolbar/dashboard-site-toolbar.html`);
      const dd = document.getElementById('c2f-user-dropdown');
      expect(dd.hasAttribute('data-c2f-tb-recolhivel')).toBe(true);
      expect(dd.getAttribute('data-c2f-tb-prioridade')).toBe('40');
      const botao = document.getElementById('c2f-user-dropdown-btn');
      expect(botao.querySelector('[data-c2f-avatar] svg')).not.toBeNull();
      expect(botao.querySelector('[data-c2f-tb-compactar="2"]')).not.toBeNull();
      expect(dd.querySelector('.c2f-dropdown-menu [data-c2f-avatar] [data-c2f-avatar-img]')).not.toBeNull();
    }
  });

  it('a Editbar retira a imagem do avatar que falhar', () => {
    const js = ler('gestor/modulos/dashboard/dashboard.iframe-toolbar.js');
    expect(js).toContain("document.querySelectorAll('[data-c2f-avatar] [data-c2f-avatar-img]')");
    expect(js).toContain("img.addEventListener('error', falhou)");
  });
});
