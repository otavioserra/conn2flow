import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import vm from 'node:vm';
import { afterEach, describe, expect, it } from 'vitest';

/**
 * REQ-366 / Frente 2.1 (P0) — "Adicionar novo elemento ao widget" e "Opções exibir" não abriam nada.
 * Causa: a REQ-357 passou o editor visual a <dialog> aberto com showModal() (top layer). Os dois painéis
 * (`.html-editor-add-panel` e `.html-editor-view-options-panel`) eram anexados ao <body> e ficavam ATRÁS do
 * dialog, mesmo com z-index 100050. A correção muda o painel para dentro do dialog aberto ao abrir.
 */
const fonte = readFileSync(resolve(process.cwd(), 'gestor/assets/interface/html-editor-visual-controls.js'), 'utf8').replace(/\r\n/g, '\n');

function extrairFuncao(nome) {
  const ini = fonte.indexOf('function ' + nome + '(');
  if (ini < 0) return null;
  let i = fonte.indexOf('{', ini);
  let nivel = 0;
  for (; i < fonte.length; i++) {
    if (fonte[i] === '{') nivel++;
    else if (fonte[i] === '}') { nivel--; if (nivel === 0) break; }
  }
  return fonte.slice(ini, i + 1);
}

afterEach(() => { document.body.innerHTML = ''; });

describe('painéis do Editor HTML visual na top layer', () => {
  it('os dois fluxos de abertura ancoram o painel na camada ativa antes de mostrar', () => {
    const posicionar = extrairFuncao('posicionarPainel');
    const abrirExibicao = extrairFuncao('abrirPainelExibicao');
    expect(posicionar).toContain('ancorarNaCamadaAtiva(');
    expect(abrirExibicao).toContain('ancorarNaCamadaAtiva(');
  });

  it('com um <dialog> aberto, o painel sai do body e entra no dialog; sem dialog, volta ao body', () => {
    const ancorar = extrairFuncao('ancorarNaCamadaAtiva');
    expect(ancorar).not.toBeNull();
    const fn = vm.runInThisContext('(' + ancorar.replace('function ancorarNaCamadaAtiva', 'function') + ')');

    const dialogo = document.createElement('dialog');
    dialogo.setAttribute('open', '');
    const botao = document.createElement('button');
    dialogo.appendChild(botao);
    document.body.appendChild(dialogo);
    const painel = document.createElement('div');
    document.body.appendChild(painel);
    const $ = (el) => ({ 0: el, length: 1 });

    fn($(painel), $(botao));
    expect(painel.parentNode).toBe(dialogo);

    // botão fora do dialog, mas existe dialog aberto: ainda ancora nele (último aberto)
    const fora = document.createElement('button');
    document.body.appendChild(fora);
    fn($(painel), $(fora));
    expect(painel.parentNode).toBe(dialogo);

    dialogo.removeAttribute('open');
    fn($(painel), $(fora));
    expect(painel.parentNode).toBe(document.body);
  });
});
