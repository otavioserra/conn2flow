import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import vm from 'node:vm';
import { afterEach, describe, expect, it, vi } from 'vitest';

/**
 * REQ-369 / BATCH-379 — Frente 2.1 (CA-1): polimento mobile no iPhone (375/393 px).
 *
 * - Editbar: marca com o Logo Ícone (`@[[pagina#logo-icone-url]]@`) em 20 px fixos e reserva no ícone padrão;
 *   caixas dos dropdowns contidas na viewport com 8 px de margem (clamping por `translateX`).
 * - Topbar: logo horizontal largo some abaixo de 640 px e dá lugar ao Logo Ícone; nav em `safe flex-end`.
 * - Paleta Ctrl+K: botão × real no cabeçalho e "Esc fechar" do rodapé clicável, fechando com 1 toque.
 *
 * happy-dom não aplica CSS: a geometria é simulada com `getBoundingClientRect` mockado e o CSS é conferido
 * como texto da fonte.
 */

const raiz = process.cwd();
const ler = (arquivo) => readFileSync(resolve(raiz, arquivo), 'utf8').replace(/\r\n/g, '\n');
const LANGS = ['pt-br', 'en'];
const editbar = (lang) => ler(`gestor/modulos/dashboard/resources/${lang}/pages/dashboard-site-toolbar/dashboard-site-toolbar.html`);
const topbarHtml = (lang) => ler(`gestor/resources/${lang}/components/admin-topbar-tailwind/admin-topbar-tailwind.html`);
const variaveis = (lang) => JSON.parse(ler(`gestor/resources/${lang}/variables.json`));
const controlesCss = ler('gestor/assets/interface/controles.css');
const iframeToolbarJs = ler('gestor/modulos/dashboard/dashboard.iframe-toolbar.js');
const adminTopbarJs = ler('gestor/assets/global/admin-topbar.js');

const larguraOriginal = window.innerWidth;
afterEach(() => {
  document.body.innerHTML = '';
  Object.defineProperty(window, 'innerWidth', { configurable: true, writable: true, value: larguraOriginal });
  vi.restoreAllMocks();
});

describe('REQ-369 — fontes (templates pt-br/en, variáveis e CSS)', () => {
  it.each(LANGS)('Editbar (%s): marca usa o Logo Ícone em 20 px fixos, com reserva no ícone padrão', (lang) => {
    const html = editbar(lang);
    const img = html.match(/<img[^>]*data-c2f-logo-icone[^>]*>/)[0];
    expect(img).toContain('src="@[[pagina#logo-icone-url]]@"');
    expect(img).toContain('data-c2f-logo-fallback="@[[pagina#url-raiz]]@images/LogomarcaIcone.png"');
    expect(img).toContain('class="c2f-tb-logo"');
    expect(img).toMatch(/width="20" height="20"/);
    expect(html).toMatch(/class="c2f-tb-marca /);
    // Regras próprias no <style> do template (não dependem da folha Tailwind compilada).
    expect(html).toMatch(/\.c2f-tb-marca \{ flex-shrink: 0; \}/);
    expect(html).toMatch(/\.c2f-tb-logo \{[^}]*flex: 0 0 20px;[^}]*min-width: 20px;/);
    expect(html).toMatch(/\.c2f-dropdown-menu \{ max-width: calc\(100vw - 16px\);/);
    // O ícone antigo de 16 px que encolhia não volta.
    expect(html).not.toContain('class="h-4 w-4 object-contain"');
  });

  it.each(LANGS)('Topbar (%s): logo largo embrulhado e Logo Ícone com reserva', (lang) => {
    const html = topbarHtml(lang);
    expect(html).toMatch(/<span class="c2fc-topbar-logo-largo"><img src="@\[\[pagina#logo-url\]\]@"/);
    const icone = html.match(/<img[^>]*class="c2fc-topbar-logo-icone"[^>]*>/)[0];
    expect(icone).toContain('src="@[[pagina#logo-icone-url]]@"');
    expect(icone).toContain('data-c2f-logo-icone');
    expect(icone).toContain('data-c2f-logo-fallback="@[[pagina#url-raiz]]@images/LogomarcaIcone.png"');
    expect(html).toContain('class="c2fc-topbar-marca ');
  });

  it.each(LANGS)('Paleta (%s): botão × com aria-label e data-c2f-dica pela variável; rodapé clicável', (lang) => {
    const html = topbarHtml(lang);
    const botao = html.match(/<button[^>]*class="c2fc-paleta-fechar"[^>]*>/)[0];
    expect(botao).toContain('aria-label="@[[topbar-paleta-fechar-botao]]@"');
    expect(botao).toContain('data-c2f-dica="@[[topbar-paleta-fechar-botao]]@"');
    expect(botao).toContain('data-topbar-paleta-fechar');
    expect(html).toMatch(/<button type="button" class="c2fc-paleta-rodape-fechar" data-topbar-paleta-fechar/);
    expect((html.match(/data-c2f-so-teclado/g) || []).length).toBe(2);
  });

  it('variável do botão Fechar existe em pt-br e en, traduzida e sem aspas duplas cruas', () => {
    const valor = (lang) => variaveis(lang).find((v) => v.id === 'topbar-paleta-fechar-botao');
    expect(valor('pt-br')).toMatchObject({ value: 'Fechar busca', type: 'string' });
    expect(valor('en')).toMatchObject({ value: 'Close search', type: 'string' });
    LANGS.forEach((lang) => {
      expect(variaveis(lang).filter((v) => v.id === 'topbar-paleta-fechar-botao')).toHaveLength(1);
      expect(valor(lang).value).not.toContain('"');
    });
  });

  it('controles.css tem o bloco REQ-369 Frente 1 com as regras do mobile', () => {
    const inicio = controlesCss.indexOf('REQ-369 Frente 1');
    const fim = controlesCss.indexOf('fim REQ-369 Frente 1');
    expect(inicio).toBeGreaterThan(-1);
    expect(fim).toBeGreaterThan(inicio);
    const bloco = controlesCss.slice(inicio, fim);
    expect(bloco).toContain('header[data-admin-topbar] > nav { justify-content: safe flex-end; }');
    const mobile = bloco.slice(bloco.indexOf('@media (max-width: 639.98px)'), bloco.indexOf('/* Paleta:'));
    expect(mobile).toContain('header[data-admin-topbar] .c2fc-topbar-logo-largo { display: none; }');
    expect(mobile).toContain('header[data-admin-topbar] .c2fc-topbar-logo-icone { display: block; }');
    expect(bloco).toMatch(/\.c2fc-topbar-logo-icone \{ display: none; flex: none; width: 28px; height: 28px;/);
    expect(bloco).toMatch(/\.c2fc-paleta-fechar \{[^}]*width: 44px; height: 44px;/);
    expect(bloco).toMatch(/@media \(hover: none\) and \(pointer: coarse\) \{\s*\.c2fc-paleta-rodape \[data-c2f-so-teclado\] \{ display: none; \}/);
  });
});

describe('REQ-369 — Editbar: clamping dos dropdowns na viewport do iPhone', () => {
  function montarEditbar(lang, { logoIcone = '@[[pagina#logo-icone-url]]@' } = {}) {
    const html = editbar(lang)
      .replaceAll('@[[pagina#logo-icone-url]]@', logoIcone)
      .replaceAll('@[[pagina#url-raiz]]@', '/');
    document.body.innerHTML = html;
    vm.runInThisContext(iframeToolbarJs, { filename: 'dashboard.iframe-toolbar.js' });
  }

  // Retângulo que acompanha o translateX aplicado pelo script (como o navegador faria).
  function mockRect(el, left, width) {
    el.getBoundingClientRect = () => {
      const m = /translateX\((-?\d+)px\)/.exec(el.style.transform || '');
      const dx = m ? Number(m[1]) : 0;
      return { left: left + dx, right: left + width + dx, width, top: 30, bottom: 230, height: 200, x: left + dx, y: 30 };
    };
  }

  const abrir = (grupo) => grupo.dispatchEvent(new window.MouseEvent('mouseenter'));

  it.each([375, 393])('Página que saía pela esquerda fica a 8 px da borda (%i px)', (largura) => {
    Object.defineProperty(window, 'innerWidth', { configurable: true, writable: true, value: largura });
    montarEditbar('pt-br');
    const grupo = document.getElementById('c2f-page-dropdown');
    const caixa = grupo.querySelector('.c2f-dropdown-menu');
    mockRect(caixa, -60, 256); // ancorada à direita do botão "Página": borda esquerda em -60 px.
    abrir(grupo);
    expect(caixa.classList.contains('c2f-dropdown-force-open')).toBe(true);
    expect(caixa.style.transform).toBe('translateX(68px)');
    const r = caixa.getBoundingClientRect();
    expect(r.left).toBe(8);
    expect(r.right).toBeLessThanOrEqual(largura - 8);
  });

  it('caixa que sairia pela direita volta para dentro; caixa já contida não é deslocada', () => {
    Object.defineProperty(window, 'innerWidth', { configurable: true, writable: true, value: 375 });
    montarEditbar('en');
    const pagina = document.getElementById('c2f-page-dropdown');
    const caixaPagina = pagina.querySelector('.c2f-dropdown-menu');
    mockRect(caixaPagina, 200, 256);
    abrir(pagina);
    expect(caixaPagina.style.transform).toBe('translateX(-89px)');
    expect(caixaPagina.getBoundingClientRect().right).toBe(367);

    const usuario = document.getElementById('c2f-user-dropdown');
    const caixaUsuario = usuario.querySelector('.c2f-dropdown-menu');
    mockRect(caixaUsuario, 111, 256); // Administrador, à direita: já cabe (direita em 367 = 375 - 8).
    abrir(usuario);
    expect(caixaUsuario.style.transform).toBe('');
  });

  it('reabrir recalcula a partir da posição natural (sem acumular deslocamento)', () => {
    Object.defineProperty(window, 'innerWidth', { configurable: true, writable: true, value: 375 });
    montarEditbar('pt-br');
    const grupo = document.getElementById('c2f-page-dropdown');
    const caixa = grupo.querySelector('.c2f-dropdown-menu');
    mockRect(caixa, -60, 256);
    abrir(grupo);
    abrir(grupo);
    expect(caixa.style.transform).toBe('translateX(68px)');
  });

  it('girar o celular (resize) reposiciona a caixa aberta', () => {
    Object.defineProperty(window, 'innerWidth', { configurable: true, writable: true, value: 375 });
    montarEditbar('pt-br');
    const grupo = document.getElementById('c2f-page-dropdown');
    const caixa = grupo.querySelector('.c2f-dropdown-menu');
    let esquerda = -60;
    caixa.getBoundingClientRect = () => {
      const m = /translateX\((-?\d+)px\)/.exec(caixa.style.transform || '');
      const dx = m ? Number(m[1]) : 0;
      return { left: esquerda + dx, right: esquerda + 256 + dx, width: 256, top: 30, bottom: 230, height: 200 };
    };
    abrir(grupo);
    expect(caixa.style.transform).toBe('translateX(68px)');
    esquerda = 300; // paisagem: a âncora andou para a direita
    Object.defineProperty(window, 'innerWidth', { configurable: true, writable: true, value: 812 });
    window.dispatchEvent(new window.Event('resize'));
    expect(caixa.style.transform).toBe('');
  });

  it('menu "•••" (Mais) também fica a 8 px das bordas ao abrir e no resize (revisão P2-6)', () => {
    Object.defineProperty(window, 'innerWidth', { configurable: true, writable: true, value: 375 });
    const html = editbar('pt-br').replaceAll('@[[pagina#url-raiz]]@', '/');
    document.body.innerHTML = html;
    // Barra principal sempre estourando: tudo que é recolhível vai para o "•••".
    const bar = document.getElementById('c2f-toolbar-bar');
    Object.defineProperty(bar, 'scrollWidth', { configurable: true, get: () => 999 });
    Object.defineProperty(bar, 'clientWidth', { configurable: true, get: () => 375 });
    vm.runInThisContext(iframeToolbarJs, { filename: 'dashboard.iframe-toolbar.js' });
    const wrap = bar.querySelector('[data-c2f-tb-mais]');
    expect(wrap.hidden).toBe(false);
    const menu = wrap.querySelector('[data-c2f-tb-mais-menu]');
    let esquerda = -40;
    menu.getBoundingClientRect = () => {
      const m = /translateX\((-?\d+)px\)/.exec(menu.style.transform || '');
      const dx = m ? Number(m[1]) : 0;
      return { left: esquerda + dx, right: esquerda + 208 + dx, width: 208, top: 30, bottom: 200, height: 170 };
    };
    wrap.querySelector('[data-c2f-tb-mais-botao]').click();
    expect(menu.hidden).toBe(false);
    expect(menu.style.transform).toBe('translateX(48px)');
    esquerda = 400; // estoura à direita depois de girar
    window.dispatchEvent(new window.Event('resize'));
    expect(menu.hidden).toBe(false);
    expect(menu.style.transform).toBe('translateX(-241px)');
  });

  it('SVG configurado com naturalWidth 0 (só viewBox, em cache) é mantido; PNG quebrado cai na reserva (revisão P2-2)', () => {
    vi.spyOn(window.HTMLImageElement.prototype, 'complete', 'get').mockReturnValue(true);
    vi.spyOn(window.HTMLImageElement.prototype, 'naturalWidth', 'get').mockReturnValue(0);
    montarEditbar('pt-br', { logoIcone: '/files/icone-cliente.svg?v=2' });
    expect(document.querySelector('img[data-c2f-logo-icone]').getAttribute('src')).toBe('/files/icone-cliente.svg?v=2');
    montarEditbar('en', { logoIcone: '/files/icone-cliente.png' });
    expect(document.querySelector('img[data-c2f-logo-icone]').getAttribute('src')).toBe('/images/LogomarcaIcone.png');
  });

  it('marcador do Logo Ícone não trocado cai no ícone padrão; URL configurada é mantida', () => {
    montarEditbar('pt-br');
    expect(document.querySelector('img[data-c2f-logo-icone]').getAttribute('src')).toBe('/images/LogomarcaIcone.png');

    montarEditbar('en', { logoIcone: '' });
    expect(document.querySelector('img[data-c2f-logo-icone]').getAttribute('src')).toBe('/images/LogomarcaIcone.png');

    montarEditbar('pt-br', { logoIcone: '/files/icone-cliente.png' });
    const img = document.querySelector('img[data-c2f-logo-icone]');
    expect(img.getAttribute('src')).toBe('/files/icone-cliente.png');
    img.dispatchEvent(new window.Event('error'));
    expect(img.getAttribute('src')).toBe('/images/LogomarcaIcone.png');
  });
});

describe('REQ-369 — Topbar e paleta Ctrl+K no celular', () => {
  function montarTopbar(lang, { logoIcone = '@[[pagina#logo-icone-url]]@' } = {}) {
    window.gestor = window.gestor || {};
    document.body.innerHTML = topbarHtml(lang)
      .replaceAll('@[[pagina#logo-icone-url]]@', logoIcone)
      .replaceAll('@[[pagina#url-raiz]]@', '/') + '<main data-admin-main></main>';
    document.querySelector('[data-admin-topbar]').dataset.topbarState = JSON.stringify({
      favoritos: [], catalogo: [],
      paleta: [{ id: 'p:1', tipo: 'modulo', nome: 'Páginas', url: window.location.origin + '/admin-paginas/', icone: 'file-text' }],
    });
    const paleta = document.getElementById('topbar-paleta');
    paleta.showModal = vi.fn(() => paleta.setAttribute('open', ''));
    paleta.close = vi.fn(() => { paleta.removeAttribute('open'); paleta.dispatchEvent(new window.Event('close')); });
    vm.runInThisContext(adminTopbarJs, { filename: 'admin-topbar.js' });
    return { paleta, abrir: document.querySelector('[data-topbar-paleta-abrir]') };
  }

  it.each(LANGS)('botão × do cabeçalho fecha a paleta com 1 toque (%s)', (lang) => {
    const { paleta, abrir } = montarTopbar(lang);
    abrir.focus();
    abrir.click();
    expect(paleta.open).toBe(true);
    const fechar = paleta.querySelector('.c2fc-paleta-cabecalho .c2fc-paleta-fechar');
    expect(fechar.getAttribute('type')).toBe('button');
    expect(fechar.getAttribute('aria-label')).toBeTruthy();
    expect(fechar.getAttribute('data-c2f-dica')).toBe(fechar.getAttribute('aria-label'));
    fechar.click();
    expect(paleta.close).toHaveBeenCalledTimes(1);
    expect(paleta.open).toBe(false);
    expect(document.activeElement).toBe(abrir);
  });

  it('"Esc fechar" do rodapé é clicável e fecha a paleta; clique com a paleta fechada não faz nada', () => {
    const { paleta, abrir } = montarTopbar('pt-br');
    const rodape = paleta.querySelector('.c2fc-paleta-rodape-fechar');
    rodape.click();
    expect(paleta.close).not.toHaveBeenCalled();
    abrir.click();
    rodape.click();
    expect(paleta.close).toHaveBeenCalledTimes(1);
    expect(paleta.open).toBe(false);
  });

  it('Logo Ícone SVG na topbar com naturalWidth 0 não é trocado pela reserva (revisão P2-2)', () => {
    vi.spyOn(window.HTMLImageElement.prototype, 'complete', 'get').mockReturnValue(true);
    vi.spyOn(window.HTMLImageElement.prototype, 'naturalWidth', 'get').mockReturnValue(0);
    montarTopbar('pt-br', { logoIcone: '/files/icone.svg' });
    const img = document.querySelector('img.c2fc-topbar-logo-icone');
    expect(img.getAttribute('src')).toBe('/files/icone.svg');
    img.dispatchEvent(new window.Event('error')); // falha real continua caindo na reserva
    expect(img.getAttribute('src')).toBe('/images/LogomarcaIcone.png');
  });

  it('Logo Ícone da topbar: marcador cru cai no ícone padrão; URL configurada é mantida', () => {
    montarTopbar('pt-br');
    expect(document.querySelector('img.c2fc-topbar-logo-icone').getAttribute('src')).toBe('/images/LogomarcaIcone.png');
    montarTopbar('en', { logoIcone: '/files/icone.svg' });
    const img = document.querySelector('img.c2fc-topbar-logo-icone');
    expect(img.getAttribute('src')).toBe('/files/icone.svg');
    img.dispatchEvent(new window.Event('error'));
    expect(img.getAttribute('src')).toBe('/images/LogomarcaIcone.png');
    // O logo largo continua presente para telas a partir de 640 px.
    expect(document.querySelector('.c2fc-topbar-logo-largo img.admin-topbar-logo')).not.toBeNull();
  });
});
