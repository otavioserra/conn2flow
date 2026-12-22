import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

/** REQ-394 (BATCH-404): o aviso de manutenção segue o tema só na cor e no raio. As cores são medidas em tests/E2E/req394-avisos.spec.js. */
const ler = (p) => readFileSync(p, 'utf8').replace(/\r\n/g, '\n');
const fonte = ler(process.env.C2F_GLOBAL_JS || 'gestor/assets/global/global.js');
const desenho = fonte.slice(fonte.indexOf('function manutencaoAvisar'), fonte.indexOf('function tratarManutencaoXhr'));
const DADOS = { title: 'Título', text: 'Texto', retry: 'Tentar', retry_after: 8 };

/** Roda o IIFE do global.js com jQuery e XHR simulados e devolve o disparo de uma resposta. */
function carregar() {
  let ajaxError;
  const consultas = [];
  const jquery = () => ({ ajaxError: (f) => { ajaxError = f; }, on: () => {} });
  jquery.ajaxPrefilter = () => {};
  class Xhr {
    constructor() { this.cabecalhos = {}; }
    open(metodo, url) { this.pedido = [metodo, url]; }
    setRequestHeader(nome, valor) { this.cabecalhos[nome] = valor; }
    send() { consultas.push(this); }
    getResponseHeader(nome) { return nome === 'X-C2F-Maintenance' && this.manutencao ? '1' : null; }
    responder(status, manutencao = false) { Object.assign(this, { readyState: 4, status, manutencao }); this.onreadystatechange(); }
  }
  const assign = vi.fn();
  const janela = { gestor: { raiz: '/' }, jQuery: jquery, location: { href: 'http://localhost/a/', origin: 'http://localhost', pathname: '/a/', assign }, addEventListener() {}, removeEventListener() {} };
  janela.parent = janela.top = janela;
  vm.runInNewContext(fonte.slice(0, fonte.search(/\n\n\$\(document\)\.ready/)), { window: janela, document, gestor: janela.gestor, XMLHttpRequest: Xhr, Headers, URL, setInterval, clearInterval });
  const responder = (status, cabecalhos, corpo) => ajaxError(null, { status, responseJSON: corpo, getResponseHeader: (n) => cabecalhos[n] ?? null }, { url: '/x' });
  return { responder, consultas, assign };
}
const avisos = () => document.querySelectorAll('[data-c2f-maintenance-notice]');

describe('REQ-394: avisos de sessão e manutenção', () => {
  // Um aviso por teste no mesmo documento: os ouvintes de foco (REQ-396) saem com ele.
  const ouvintes = [], adicionar = document.addEventListener.bind(document);
  beforeEach(() => { document.addEventListener = (...a) => { ouvintes.push(a); adicionar(...a); }; vi.useFakeTimers(); document.head.innerHTML = ''; document.body.innerHTML = ''; });
  afterEach(() => { for (const a of ouvintes.splice(0)) document.removeEventListener(...a); document.addEventListener = adicionar; vi.useRealTimers(); });

  it('cada token tem de reserva o valor de antes, e só existe com tema ativo', () => {
    expect([...desenho.matchAll(/var\((--c2fc-[\w-]+)(?:,((?:[^()]|\([^()]*\))*))?\)/g)].map(([, nome, reserva]) => `${nome} ${reserva}`)).toEqual([
      '--c2fc-pg-t-sobreposicao rgba(15,23,42,.6)', '--c2fc-pg-t-raio-lg 10px', '--c2fc-pg-t-superficie #fff', '--c2fc-pg-t-tx-forte #1b1c1d', '--c2fc-pg-t-tx-forte #1b1c1d',
      '--c2fc-pg-t-tx-2 #5b5f66', '--c2fc-pg-t-raio-md 6px', '--c2fc-pg-t-acao #2185d0', '--c2fc-acao-sobre #fff',
    ]);
    const blocos = [...ler('gestor/assets/interface/controles.css').replace(/\/\*[\s\S]*?\*\//g, '').matchAll(/([^{}]+)\{([^{}]*)\}/g)];
    // `--c2fc-acao-sobre` é opcional (REQ-400): só a folha que precisa de texto escuro sobre a ação o declara.
    for (const [, nome] of desenho.matchAll(/var\((--c2fc-[\w-]+)/g)) {
      expect(blocos.filter(([, , corpo]) => new RegExp(`${nome}\\s*:`).test(corpo)).map(([, s]) => s.trim()), nome).toEqual(nome === '--c2fc-acao-sobre' ? [] : [':root:where([data-c2f-appearance]:not([data-c2f-appearance="original"]))']);
    }
  });

  it('503 com a marca abre um aviso só, sem folha, script nem consulta imediata', () => {
    const { responder, consultas, assign } = carregar();
    responder(503, { 'X-C2F-Maintenance': '1' }, DADOS);
    responder(503, { 'X-C2F-Maintenance': '1' }, DADOS);
    expect(avisos()).toHaveLength(1);
    const [aviso] = avisos();
    expect([aviso.getAttribute('role'), aviso.getAttribute('aria-modal')]).toEqual(['alertdialog', 'true']);
    expect(['h2', 'p', 'button'].map((s) => aviso.querySelector(s).textContent)).toEqual(['Título', 'Texto', 'Tentar']);
    expect(document.querySelectorAll('style, link, script')).toHaveLength(0);
    expect(consultas).toHaveLength(0);
    expect(assign).not.toHaveBeenCalled();
  });

  it('503 sem a marca e 401 não abrem aviso; o 401 marcado vai ao login', () => {
    const { responder, assign } = carregar();
    responder(503, {}, DADOS);
    responder(401, { 'X-Gestor-Auth-Redirect': '/signin/' }, { code: 'AUTH_REQUIRED' });
    expect(avisos()).toHaveLength(0);
    expect(assign.mock.calls).toEqual([['http://localhost/signin/']]);
  });

  it('o temporizador e o botão consultam o próprio endereço; o aviso some quando a manutenção acaba', () => {
    const { responder, consultas } = carregar();
    responder(503, { 'X-C2F-Maintenance': '1' }, DADOS);
    vi.advanceTimersByTime(7999);
    expect(consultas).toHaveLength(0);
    vi.advanceTimersByTime(1);
    expect(consultas).toHaveLength(1);
    expect([consultas[0].pedido, consultas[0].cabecalhos]).toEqual([['GET', 'http://localhost/a/'], { 'X-C2F-Maintenance-Probe': '1' }]);
    consultas[0].responder(503, true);
    expect(avisos()).toHaveLength(1);
    avisos()[0].querySelector('button').click();
    consultas[1].responder(200);
    expect(avisos()).toHaveLength(0);
    vi.advanceTimersByTime(60000);
    expect(consultas).toHaveLength(2);
  });
});
