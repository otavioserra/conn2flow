import { readFileSync } from 'node:fs';
import { describe, expect, it } from 'vitest';

/** REQ-429: rádios e caixas de marcar do filtro de uma listagem usam a cor de ação do tema; no Original ficam como estavam. */
const css = readFileSync('gestor/assets/interface/controles.css', 'utf8').replace(/\/\*[\s\S]*?\*\//g, '');
const seletores = [...css.matchAll(/([^{}]+)\{\s*accent-color:\s*var\(--c2fc-acao\);\s*\}/g)].map((m) => m[1].trim());

describe('REQ-429: accent-color nas listagens', () => {
  const pinta = (tema, html) => {
    if (tema) document.documentElement.setAttribute('data-c2f-appearance', tema); else document.documentElement.removeAttribute('data-c2f-appearance');
    document.body.innerHTML = html;
    return seletores.some((s) => document.querySelector('input').matches(s));
  };
  const lista = (tipo, classe = '') => `<section data-c2f-listar><fieldset><label><input type="${tipo}" class="${classe}"></label></fieldset></section>`;

  it.each(['radio', 'checkbox'])('%s: segue o tema ativo e não o Original', (tipo) => {
    for (const tema of ['dark', 'light', 'classic', 'projeto:marca']) expect(pinta(tema, lista(tipo)), tema).toBe(true);
    for (const tema of ['original', null]) expect(pinta(tema, lista(tipo)), String(tema)).toBe(false);
  });

  it('cor própria declarada na caixa continua valendo', () => {
    expect(pinta('dark', lista('radio', 'accent-red-600'))).toBe(false);
  });
});
