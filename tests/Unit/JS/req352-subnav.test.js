import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import vm from 'node:vm';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';

/** REQ-352 (BATCH-362) — Frente 2.3.1: sub-navegação de módulo `[data-c2f-subnav]`. */

const ler = (arquivo) => readFileSync(resolve(process.cwd(), arquivo), 'utf8').replace(/\r\n/g, '\n');

function carregar() {
  delete window.c2fControles;
  delete window.jQuery;
  vm.runInThisContext(ler('gestor/assets/interface/controles.js'), { filename: 'controles.js' });
  return window.c2fControles;
}

const microtarefas = () => new Promise((r) => setTimeout(r, 0));
const nav = (extra = '', atual = '') => `<nav data-c2f-subnav ${extra}>`
  + `<a href="/admin-ia/"${atual === 'ia' ? ' aria-current="page"' : ''}><svg data-c2f-subnav-icone viewBox="0 0 24 24"><path d="M1 1"/></svg>IA</a>`
  + `<a href="/admin-modos-ia/"${atual === 'modos' ? ' aria-current="page"' : ''}>Modos</a>`
  + `<a href="/admin-prompts-ia/"${atual === 'prompts' ? ' aria-current="page"' : ''}>Prompts</a></nav>`;

beforeEach(() => { window.history.replaceState(null, '', '/admin-modos-ia/editar/?id=3'); });
afterEach(() => { document.body.innerHTML = ''; });

describe('REQ-352: [data-c2f-subnav]', () => {
  it('marca o item da URL atual (prefixo mais longo) quando o servidor não marcou, com rótulo de acessibilidade', () => {
    document.body.innerHTML = nav();
    const c = carregar();
    const s = c.de(document.querySelector('nav'));
    expect(s).toBeTruthy();
    expect(document.querySelector('nav').classList.contains('c2fc-subnav')).toBe(true);
    expect(document.querySelector('nav').getAttribute('aria-label')).toBe('Module sections');
    expect(document.querySelectorAll('.c2fc-subnav-item')).toHaveLength(3);
    expect(document.querySelector('[aria-current="page"]').textContent).toBe('Modos');
    expect(s.valor()).toBe('/admin-modos-ia/');
  });

  it('respeita o aria-current vindo do servidor', () => {
    document.body.innerHTML = nav('aria-label="Inteligência artificial"', 'ia');
    carregar();
    expect(document.querySelectorAll('nav [aria-current]')).toHaveLength(1);
    expect(document.querySelector('nav [aria-current="page"]').textContent).toBe('IA');
    expect(document.querySelector('nav').getAttribute('aria-label')).toBe('Inteligência artificial');
  });

  it('com 3+ itens monta o seletor compacto (<640 px) com links e o item atual', () => {
    document.body.innerHTML = nav('', 'prompts');
    carregar();
    const seletor = document.querySelector('.c2fc-subnav-seletor');
    expect(seletor).toBeTruthy();
    expect(seletor.nextElementSibling).toBe(document.querySelector('nav'));
    expect(document.querySelector('nav').classList.contains('c2fc-subnav-com-seletor')).toBe(true);
    const opcoes = Array.from(seletor.querySelectorAll('a.c2fc-abas-opcao'));
    expect(opcoes.map((o) => o.getAttribute('href'))).toEqual(['/admin-ia/', '/admin-modos-ia/', '/admin-prompts-ia/']);
    expect(seletor.querySelector('[aria-current="page"]').textContent).toBe('Prompts');
    expect(seletor.querySelector('.c2fc-abas-gatilho-atual').textContent).toBe('Prompts');
    expect(opcoes[0].querySelector('svg')).toBeTruthy();
  });

  it('teclado do seletor: abre, setas andam, Esc fecha e devolve o foco', () => {
    document.body.innerHTML = nav('', 'ia');
    carregar();
    const gatilho = document.querySelector('.c2fc-subnav-seletor .c2fc-abas-gatilho');
    gatilho.click();
    const painel = document.querySelector('.c2fc-subnav-seletor .c2fc-abas-painel');
    expect(painel.hidden).toBe(false);
    expect(document.activeElement.textContent).toBe('IA');
    painel.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowDown', bubbles: true }));
    expect(document.activeElement.textContent).toBe('Modos');
    painel.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
    expect(painel.hidden).toBe(true);
    expect(document.activeElement).toBe(gatilho);
  });

  it('com 2 itens ou opt-out não há seletor; subnav inserida depois é montada', async () => {
    document.body.innerHTML = '<nav data-c2f-subnav><a href="/a/">A</a><a href="/b/">B</a></nav>' + nav('data-c2f-subnav-sem-seletor-mobile');
    carregar();
    expect(document.querySelector('.c2fc-subnav-seletor')).toBeNull();
    const area = document.createElement('div');
    area.innerHTML = nav('id="nova"', 'ia');
    document.body.appendChild(area);
    await microtarefas();
    expect(document.getElementById('nova').classList.contains('c2fc-subnav')).toBe(true);
  });

  it('CSS: faixa quebra linha no desktop, some <640 px atrás do seletor e usa os tokens de ação', () => {
    const fonte = ler('gestor/assets/interface/controles.css');
    expect(fonte).toMatch(/\.c2fc-subnav \{ display: flex; flex-wrap: wrap;/);
    expect(fonte).toContain('.c2fc-subnav.c2fc-subnav-com-seletor { display: none !important; }');
    expect(fonte).toMatch(/\.c2fc-subnav-item\[aria-current="page"\][^{]*\{[^}]*var\(--c2fc-acao/);
  });
});
