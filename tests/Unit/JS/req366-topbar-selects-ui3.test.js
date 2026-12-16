import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import { afterEach, describe, expect, it, vi } from 'vitest';

/**
 * REQ-366 §2.3.1 — os selects "Largura do Conteúdo" e "Idioma da Interface" do menu do usuário da Topbar
 * usam o select UI 3.0 (`data-c2f-select` / c2fControles). O nativo continua dono do valor e do `change`:
 * a gravação da largura, a troca de idioma e a sincronia com a aba Personalizações (REQ-364) seguem iguais.
 */

const ler = (arquivo) => readFileSync(arquivo, 'utf8').replace(/\r\n/g, '\n');
const topbar = ler('gestor/assets/global/admin-topbar.js');
const controles = ler('gestor/assets/interface/controles.js');

function montar(lang) {
  window.gestor = { language: 'pt-br', raiz: '/', raizSemLang: '/', moduloOpcao: '', languages: { codigos: [{ codigo: 'pt-br' }, { codigo: 'en' }] } };
  document.body.innerHTML = ler(`gestor/resources/${lang}/components/admin-topbar-tailwind/admin-topbar-tailwind.html`)
    + '<main data-admin-main></main>';
  document.querySelector('[data-admin-topbar]').dataset.topbarState = JSON.stringify({ favoritos: [], catalogo: [], paleta: [], larguraConteudo: 'normal' });
  vm.runInThisContext(controles);
  vm.runInThisContext(topbar);
  window.c2fControles.iniciar(document);
}

afterEach(() => {
  document.body.innerHTML = '';
  delete window.c2fControles;
  delete window.c2fAvatar;
  vi.restoreAllMocks();
});

describe.each(['pt-br', 'en'])('REQ-366 §2.3.1 — selects UI 3.0 no menu do usuário (%s)', (lang) => {
  it('os dois selects são marcados para o select UI 3.0 e não usam mais o estilo nativo', () => {
    const html = ler(`gestor/resources/${lang}/components/admin-topbar-tailwind/admin-topbar-tailwind.html`);
    expect(html).toMatch(/<select id="topbar-content-width" data-topbar-content-width data-c2f-select class="c2fc-campo-selecao w-full">/);
    expect(html).toMatch(/<select id="topbar-language" data-c2f-select class="c2fc-campo-selecao w-full">/);
    expect(html).not.toMatch(/<select[^>]*rounded-lg border border-slate-200/);
  });

  it('c2fControles monta a casca nos dois e o rótulo continua nomeando o gatilho', () => {
    montar(lang);
    for (const id of ['topbar-content-width', 'topbar-language']) {
      const nativo = document.getElementById(id);
      expect(nativo.parentElement.classList.contains('c2fc-select'), id).toBe(true);
      const gatilho = nativo.parentElement.querySelector('[role="combobox"]');
      expect(gatilho).not.toBeNull();
      const rotulo = document.querySelector(`label[for="${id}"]`);
      expect(gatilho.getAttribute('aria-labelledby')).toContain(rotulo.id);
    }
  });

  it('escolher a largura pelo select UI 3.0 grava pelo mesmo endpoint e avisa a aba Personalizações', async () => {
    montar(lang);
    window.fetch = vi.fn(() => Promise.resolve({ ok: true, status: 200, json: () => Promise.resolve({ status: 'Ok', data: { larguraConteudo: 'full' } }) }));
    const avisos = vi.fn();
    document.addEventListener('c2f:preferencia-atualizada', avisos);

    const nativo = document.getElementById('topbar-content-width');
    nativo.parentElement.querySelector('[role="combobox"]').click();
    const opcao = Array.from(nativo.parentElement.querySelectorAll('[role="option"]')).find((o) => /full|cheia/i.test(o.textContent) || o.getAttribute('data-valor') === 'full')
      || nativo.parentElement.querySelectorAll('[role="option"]')[2];
    opcao.dispatchEvent(new MouseEvent('mousedown', { bubbles: true }));
    opcao.click();
    await new Promise((r) => setTimeout(r, 0));
    await new Promise((r) => setTimeout(r, 0));

    expect(nativo.value).toBe('full');
    expect(window.fetch).toHaveBeenCalledOnce();
    expect(String(window.fetch.mock.calls[0][1].body)).toContain('ajaxOpcao=admin-topbar-largura');
    expect(document.querySelector('[data-admin-main]').getAttribute('data-admin-max-width')).toBe('full');
    expect(avisos.mock.calls.some((c) => c[0].detail.chave === 'admin_content_width' && c[0].detail.origem === 'topbar')).toBe(true);
  });

  it('largura gravada na aba Personalizações atualiza o select UI 3.0 sem gravar de novo', () => {
    montar(lang);
    window.fetch = vi.fn();
    document.dispatchEvent(new CustomEvent('c2f:preferencia-atualizada', { detail: { chave: 'admin_content_width', valor: 'expanded', origem: 'perfil' } }));
    const nativo = document.getElementById('topbar-content-width');
    expect(nativo.value).toBe('expanded');
    expect(nativo.parentElement.querySelector('[role="combobox"]').textContent).toBe(nativo.options[nativo.selectedIndex].textContent);
    expect(window.fetch).not.toHaveBeenCalled();
  });

  it('setas no gatilho do select não navegam pelo menu do usuário', () => {
    montar(lang);
    document.querySelector('[data-topbar-toggle="topbar-profile"]').click();
    const gatilho = document.getElementById('topbar-language').parentElement.querySelector('[role="combobox"]');
    gatilho.focus();
    gatilho.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowDown', bubbles: true, cancelable: true }));
    expect(document.activeElement === gatilho || gatilho.parentElement.contains(document.activeElement)).toBe(true);
  });
});
