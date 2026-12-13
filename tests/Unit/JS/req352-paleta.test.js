import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import { afterEach, describe, expect, it, vi } from 'vitest';

/**
 * REQ-352 (BATCH-362) — Frente 2.3.4: paleta de comandos da topbar (Ctrl+K / ⌘K).
 * Contrato: a lista vem SÓ de `state.paleta` (montada e filtrada pelo RBAC no servidor), todo texto entra
 * como texto (nunca HTML) e URL de outra origem não vira item.
 */

const ler = (arquivo) => readFileSync(arquivo, 'utf8').replace(/\r\n/g, '\n');
const topbar = ler('gestor/assets/global/admin-topbar.js');
const markup = ler('gestor/resources/pt-br/components/admin-topbar-tailwind/admin-topbar-tailwind.html');

const origem = window.location.origin;
const PALETA = [
  { id: 'p:1', tipo: 'modulo', nome: 'Páginas', grupo: 'Conteúdo', url: origem + '/admin-paginas/', icone: 'file-text' },
  { id: 'p:2', tipo: 'acao', nome: 'Adicionar página', grupo: 'Conteúdo', url: origem + '/admin-paginas/adicionar/', icone: 'plus' },
  { id: 'p:3', tipo: 'modulo', nome: '<img src=x onerror="window.__xss=1">Usuários', grupo: 'Acesso', url: origem + '/usuarios/', icone: 'x" onload="y' },
  { id: 'd:9', tipo: 'distribuido', nome: 'Loja', grupo: 'Distribuídos', url: origem + '/distribuido/loja/' },
  { id: 'p:4', tipo: 'modulo', nome: 'Fora', url: 'https://malicioso.example/roubo' },
  { id: 'p:5', tipo: 'modulo', nome: 'Script', url: 'javascript:alert(1)' },
  { id: 'c:perfil', tipo: 'conta', nome: 'Meu perfil', url: origem + '/perfil-usuario/' },
];

function montar(estado = {}) {
  window.gestor = window.gestor || {};
  document.body.innerHTML = markup + '<main data-admin-main><input id="campo-qualquer"><div contenteditable="true" id="rico">x</div></main>';
  document.querySelector('[data-admin-topbar]').dataset.topbarState = JSON.stringify({ favoritos: [], catalogo: [], paleta: PALETA, ...estado });
  const paleta = document.getElementById('topbar-paleta');
  paleta.showModal = vi.fn(() => paleta.setAttribute('open', ''));
  paleta.close = vi.fn(() => { paleta.removeAttribute('open'); paleta.dispatchEvent(new Event('close')); });
  vm.runInThisContext(topbar);
  return {
    paleta,
    abrir: document.querySelector('[data-topbar-paleta-abrir]'),
    busca: paleta.querySelector('[data-topbar-paleta-busca]'),
    itens: () => Array.from(paleta.querySelectorAll('.c2fc-paleta-item')),
    visiveis: () => Array.from(paleta.querySelectorAll('.c2fc-paleta-item:not([hidden])')),
  };
}

const tecla = (alvo, key, extra = {}) => alvo.dispatchEvent(new KeyboardEvent('keydown', { key, bubbles: true, cancelable: true, ...extra }));
const digitar = (busca, valor) => { busca.value = valor; busca.dispatchEvent(new Event('input', { bubbles: true })); };

afterEach(() => { document.body.innerHTML = ''; delete window.__xss; vi.restoreAllMocks(); });

describe('REQ-352: paleta de comandos', () => {
  // Primeiro do arquivo: cada carga do script deixa um ouvinte de teclado no documento (na página real a
  // carga é uma só); os das cargas anteriores mexeriam no foco.
  it('Ctrl+K abre e fecha devolvendo o foco; dentro de editor rico o atalho é do editor', () => {
    const p = montar();
    const campo = document.getElementById('campo-qualquer');
    campo.focus();
    tecla(campo, 'k', { ctrlKey: true });
    expect(p.paleta.open).toBe(true);
    expect(document.activeElement).toBe(p.busca);
    tecla(p.busca, 'k', { ctrlKey: true });
    expect(p.paleta.open).toBe(false);
    expect(document.activeElement).toBe(campo);
    const rico = document.getElementById('rico');
    Object.defineProperty(rico, 'isContentEditable', { value: true });
    rico.dispatchEvent(new KeyboardEvent('keydown', { key: 'k', ctrlKey: true, bubbles: true, cancelable: true }));
    expect(p.paleta.open).toBe(false);
    tecla(campo, 'k', { metaKey: true });
    expect(p.paleta.open).toBe(true);
  });

  it('só lista o que o servidor entregou e descarta URL de outra origem ou javascript:', () => {
    const p = montar();
    p.abrir.click();
    expect(p.paleta.showModal).toHaveBeenCalledTimes(1);
    const nomes = p.itens().map((li) => li.querySelector('.c2fc-paleta-item-texto').textContent);
    expect(nomes).toEqual(['Adicionar página', 'Páginas', '<img src=x onerror="window.__xss=1">Usuários', 'Loja', 'Meu perfil']);
    expect(nomes).not.toContain('Fora');
    expect(nomes).not.toContain('Script');
    const grupos = Array.from(p.paleta.querySelectorAll('.c2fc-paleta-grupo')).map((g) => g.textContent);
    expect(grupos).toHaveLength(4);
    expect(document.activeElement).toBe(p.busca);
  });

  it('sem paleta no estado, não inventa itens (nem do menu lateral nem do catálogo)', () => {
    const p = montar({ paleta: undefined, catalogo: [{ id: 1, nome: 'Catálogo', url: origem + '/x/' }] });
    p.abrir.click();
    expect(p.itens()).toHaveLength(0);
    expect(p.paleta.querySelector('[data-topbar-paleta-vazio]').hidden).toBe(false);
  });

  it('escapa texto: nome com HTML vira texto e ícone inválido cai no padrão', () => {
    const p = montar();
    p.abrir.click();
    const linha = p.itens().find((li) => li.textContent.includes('Usuários'));
    expect(linha.querySelector('img')).toBeNull();
    expect(window.__xss).toBeUndefined();
    expect(linha.querySelector('[data-lucide]').getAttribute('data-lucide')).toBe('circle');
    expect(linha.querySelector('.c2fc-paleta-item-tipo').textContent).toBe('Acesso');
  });

  it('filtra sem acento e por vários termos; vazio aparece quando nada casa', () => {
    const p = montar();
    p.abrir.click();
    digitar(p.busca, 'PAGINA');
    expect(p.visiveis().map((li) => li.querySelector('.c2fc-paleta-item-texto').textContent)).toEqual(['Adicionar página', 'Páginas']);
    digitar(p.busca, 'conteudo adic');
    expect(p.visiveis()).toHaveLength(1);
    digitar(p.busca, 'zzz');
    expect(p.visiveis()).toHaveLength(0);
    expect(p.paleta.querySelector('[data-topbar-paleta-vazio]').hidden).toBe(false);
    expect(Array.from(p.paleta.querySelectorAll('.c2fc-paleta-grupo')).every((g) => g.hidden)).toBe(true);
  });

  it('setas movem a seleção (aria-activedescendant) e Enter navega para a URL do item', () => {
    const p = montar();
    const ir = vi.fn();
    vi.spyOn(window.location, 'assign').mockImplementation(ir);
    p.abrir.click();
    expect(p.busca.getAttribute('aria-activedescendant')).toBe(p.itens()[0].id);
    tecla(p.busca, 'ArrowDown');
    expect(p.itens()[1].getAttribute('aria-selected')).toBe('true');
    expect(p.busca.getAttribute('aria-activedescendant')).toBe(p.itens()[1].id);
    tecla(p.busca, 'ArrowUp');
    tecla(p.busca, 'ArrowUp');
    expect(p.itens()[4].getAttribute('aria-selected')).toBe('true');
    tecla(p.busca, 'Enter');
    expect(ir).toHaveBeenCalledWith(origem + '/perfil-usuario/');
    expect(p.paleta.close).toHaveBeenCalled();
  });

  it('marcação: botão com aria-keyshortcuts, diálogo com combobox/listbox e textos por variável', () => {
    const fonte = markup;
    expect(fonte).toMatch(/data-topbar-paleta-abrir[^>]*aria-keyshortcuts="Control\+K Meta\+K"/);
    expect(fonte).toMatch(/<dialog id="topbar-paleta" class="c2fc-paleta"/);
    expect(fonte).toMatch(/role="combobox"[^>]*aria-controls="topbar-paleta-lista"/);
    expect(fonte).toMatch(/<ul id="topbar-paleta-lista"[^>]*role="listbox"/);
    expect(fonte).toContain('@[[topbar-paleta-placeholder]]@');
    const blocoPaleta = topbar.slice(topbar.indexOf('function iniciarPaleta'));
    expect(blocoPaleta).not.toMatch(/innerHTML|insertAdjacentHTML|outerHTML/);
  });
});
