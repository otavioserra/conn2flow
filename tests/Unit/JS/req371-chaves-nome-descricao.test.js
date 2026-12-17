import { readFileSync, readdirSync, statSync } from 'node:fs';
import { resolve, join } from 'node:path';
import vm from 'node:vm';
import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';

/**
 * REQ-371 (Frente 1.5, CA-5) — switch UI 3.0 com rótulo visível: nome acessível = texto visível, dica = descrição
 * (`aria-describedby`); sem rótulo visível o `aria-label` continua; tooltip visual (`data-c2f-dica`) intacto.
 */
const ler = (arquivo) => readFileSync(resolve(process.cwd(), arquivo), 'utf8').replace(/\r\n/g, '\n');
function carregar() {
  delete window.c2fControles;
  delete window.jQuery;
  vm.runInThisContext(ler('gestor/assets/interface/controles.js'), { filename: 'controles.js' });
  return window.c2fControles;
}
const TIP = 'Liga o recurso para todos os usuários';
const descricao = (input) => (input.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean).map((id) => document.getElementById(id));
// Espera o DOM estabilizar (2 leituras iguais seguidas): vários observadores de testes anteriores seguem vivos no
// documento e a entrega das mutações no ambiente de teste é assíncrona, então um tempo fixo seria instável.
const aguardar = async () => {
  let ant = null, iguais = 0;
  for (let n = 0; n < 60 && iguais < 2; n++) {
    await new Promise((r) => setTimeout(r, 30));
    const atual = document.body.innerHTML;
    iguais = atual === ant ? iguais + 1 : 0;
    ant = atual;
  }
};

// Cada `carregar()` registra um observador novo no mesmo documento; em produção há uma única carga. Para os testes
// não se influenciarem (a entrega de mutações do ambiente é sensível à ordem), os observadores criados são
// desconectados ao fim de cada teste.
const observadores = [];
const MOOriginal = window.MutationObserver;
beforeAll(() => {
  window.MutationObserver = class extends MOOriginal {
    constructor(cb) { super(cb); observadores.push(this); }
  };
});
afterAll(() => { window.MutationObserver = MOOriginal; });
let c;
beforeEach(() => { delete window.gestor; c = carregar(); });
afterEach(() => { while (observadores.length) observadores.pop().disconnect(); document.body.innerHTML = ''; delete window.gestor; });

describe('rótulo visível: nome visível + dica como descrição', () => {
  it('label envolvente com texto: remove aria-label e descreve pela dica', () => {
    document.body.innerHTML = `<label class="c2fc-chave" data-c2f-dica="${TIP}"><input type="checkbox" aria-label="${TIP}" name="a"><span class="c2fc-chave-trilho" aria-hidden="true"></span><span>Ativo</span></label>`;
    c.dica.rotular(document);
    const input = document.querySelector('input');
    expect(input.hasAttribute('aria-label')).toBe(false);
    expect(input.labels[0].textContent.trim()).toBe('Ativo');
    const [d] = descricao(input);
    expect(d.textContent).toBe(TIP);
    expect(d.closest('label')).toBeNull(); // fora do rótulo: não entra no nome
    expect(document.querySelector('.c2fc-chave').getAttribute('data-c2f-dica')).toBe(TIP);
  });

  it('label for externo e aria-labelledby também contam como rótulo visível', () => {
    document.body.innerHTML = `<label for="x1">Nome externo</label><span class="c2fc-chave" data-c2f-dica="${TIP}"><input id="x1" type="checkbox" aria-label="${TIP}"></span>
      <span id="rot">Por id</span><span class="c2fc-chave" data-c2f-dica="${TIP}"><input id="x2" type="checkbox" aria-labelledby="rot" aria-label="${TIP}"></span>`;
    c.dica.rotular(document);
    ['x1', 'x2'].forEach((id) => {
      const i = document.getElementById(id);
      expect(i.hasAttribute('aria-label')).toBe(false);
      expect(descricao(i)[0].textContent).toBe(TIP);
    });
  });

  it('sem rótulo visível mantém o aria-label (todo switch tem nome)', () => {
    document.body.innerHTML = `<label class="c2fc-chave" data-c2f-dica="${TIP}"><input type="checkbox" aria-label="${TIP}"><span class="c2fc-chave-trilho" aria-hidden="true"></span></label>
      <label class="c2fc-chave" data-c2f-dica="${TIP}"><input type="checkbox"><span class="c2fc-chave-trilho" aria-hidden="true"></span></label>`;
    c.dica.rotular(document);
    const [a, b] = document.querySelectorAll('input');
    expect(a.getAttribute('aria-label')).toBe(TIP);
    expect(a.hasAttribute('aria-describedby')).toBe(false);
    expect(b.getAttribute('aria-label')).toBe(TIP);
    expect(document.querySelectorAll('[data-c2f-chave-desc]').length).toBe(0);
  });

  it('dica igual ao rótulo visível não duplica a leitura', () => {
    document.body.innerHTML = `<label class="c2fc-chave" data-c2f-dica="Ativo"><input type="checkbox" aria-label="Ativo"><span>Ativo</span></label>`;
    c.dica.rotular(document);
    const i = document.querySelector('input');
    expect(i.hasAttribute('aria-describedby')).toBe(false);
    expect(i.hasAttribute('aria-label')).toBe(false);
  });

  it('preserva aria-describedby existente (erro/ajuda) e acrescenta o id', () => {
    document.body.innerHTML = `<p id="ajuda">Ajuda</p><label class="c2fc-chave" data-c2f-dica="${TIP}"><input type="checkbox" aria-label="${TIP}" aria-describedby="ajuda"><span>Ativo</span></label>`;
    c.dica.rotular(document);
    const i = document.querySelector('input');
    const ids = i.getAttribute('aria-describedby').split(/\s+/);
    expect(ids[0]).toBe('ajuda');
    expect(ids.length).toBe(2);
    expect(document.getElementById(ids[1]).textContent).toBe(TIP);
  });

  it('idempotente: reaplicar não duplica span nem id', () => {
    document.body.innerHTML = `<label class="c2fc-chave" data-c2f-dica="${TIP}"><input type="checkbox" aria-label="${TIP}"><span>Ativo</span></label>`;
    c.dica.rotular(document); c.dica.rotular(document); c.iniciar(document);
    const i = document.querySelector('input');
    expect(document.querySelectorAll('[data-c2f-chave-desc]').length).toBe(1);
    expect(i.getAttribute('aria-describedby').split(/\s+/).length).toBe(1);
  });

  it('o balão visual segue oculto aos leitores e sem title duplicado', () => {
    document.body.innerHTML = `<label class="c2fc-chave" data-c2f-dica="${TIP}"><input type="checkbox" aria-label="${TIP}"><span>Ativo</span></label>`;
    c.dica.rotular(document);
    expect(document.querySelector('[title]')).toBeNull();
    c.dica.mostrar(document.querySelector('.c2fc-chave'));
    const b = c.dica.balao();
    expect(b.getAttribute('aria-hidden')).toBe('true');
    expect(b.getAttribute('role')).toBeNull();
  });
});

describe('dinâmico e runtime', () => {
  it('switch inserido depois (modal/AJAX) é tratado pelo observador', async () => {
    c = carregar();
    c.iniciar(document);
    const host = document.createElement('div');
    document.body.appendChild(host);
    // O observador nasce em preparar(); no jsdom a inicialização roda no DOMContentLoaded já passado.
    if (window.c2fControles.observarChaves) window.c2fControles.observarChaves();
    host.innerHTML = `<label class="c2fc-chave" data-c2f-dica="${TIP}"><input type="checkbox" aria-label="${TIP}"><span>Novo</span></label>`;
    await aguardar();
    const i = host.querySelector('input');
    expect(i.hasAttribute('aria-label')).toBe(false);
    expect(descricao(i)[0].textContent).toBe(TIP);
  });

  it('dica que muda em runtime atualiza a descrição', async () => {
    document.body.innerHTML = `<label class="c2fc-chave" data-c2f-dica="${TIP}"><input type="checkbox" aria-label="${TIP}"><span>Ativo</span></label>`;
    c.dica.rotular(document);
    const chave = document.querySelector('.c2fc-chave');
    chave.setAttribute('data-c2f-dica', 'Outra dica');
    c.dica.rotular(document);
    expect(descricao(document.querySelector('input'))[0].textContent).toBe('Outra dica');
    expect(document.querySelectorAll('[data-c2f-chave-desc]').length).toBe(1);
  });

  it('linha clonada recebe id próprio (sem ids duplicados)', () => {
    document.body.innerHTML = `<div id="lista"><div class="linha"><label class="c2fc-chave" data-c2f-dica="${TIP}"><input type="checkbox" aria-label="${TIP}"><span>Ativo</span></label></div></div>`;
    c.dica.rotular(document);
    const copia = document.querySelector('.linha').cloneNode(true);
    document.getElementById('lista').appendChild(copia);
    c.dica.rotular(document);
    const ids = [...document.querySelectorAll('[data-c2f-chave-desc]')].map((n) => n.id);
    expect(ids.length).toBe(2);
    expect(new Set(ids).size).toBe(2);
    document.querySelectorAll('input').forEach((i) => expect(descricao(i)[0].textContent).toBe(TIP));
  });

  it('Chave montada por script com rótulo e dica usa describedby', () => {
    document.body.innerHTML = '<input type="checkbox" id="k">';
    c.criar('chave', document.getElementById('k'), { rotulo: 'Visível', dica: TIP });
    const i = document.getElementById('k');
    expect(i.hasAttribute('aria-label')).toBe(false);
    expect(descricao(i)[0].textContent).toBe(TIP);
  });
});

describe('cobertura: todos os switches dos templates', () => {
  function html(dir, acc) {
    for (const nome of readdirSync(dir)) {
      if (nome === 'node_modules' || nome === 'vendor') continue;
      const p = join(dir, nome);
      const st = statSync(p);
      if (st.isDirectory()) html(p, acc);
      else if (/\.html$/.test(nome)) acc.push(p);
    }
    return acc;
  }
  it('cada switch tem nome acessível e descrição resolvível', () => {
    const arquivos = html(resolve(process.cwd(), 'gestor/modulos'), []).filter((f) => readFileSync(f, 'utf8').includes('c2fc-chave'));
    let total = 0, comRotulo = 0;
    const falhas = [];
    for (const f of arquivos) {
      document.body.innerHTML = readFileSync(f, 'utf8').replace(/<script[\s\S]*?<\/script>/g, '');
      c.dica.rotular(document);
      document.querySelectorAll('.c2fc-chave').forEach((ch) => {
        const i = ch.querySelector('input[type="checkbox"]');
        if (!i) return;
        total++;
        const rotulos = [...(i.labels || [])].map((l) => l.textContent.trim()).join('');
        const visivel = rotulos.length > 0 || i.hasAttribute('aria-labelledby');
        const nome = i.getAttribute('aria-label') || (visivel ? 'visivel' : '');
        if (!nome) falhas.push(f + ': sem nome acessível');
        if (visivel) {
          comRotulo++;
          if (i.hasAttribute('aria-label') && !i.hasAttribute('aria-describedby') && i.getAttribute('aria-label').trim() === rotulos.trim()) return;
          if (i.hasAttribute('aria-label')) falhas.push(f + ': aria-label substitui rótulo visível');
        }
        descricao(i).forEach((d) => { if (!d) falhas.push(f + ': describedby sem alvo'); });
        const ids = [...document.querySelectorAll('[id]')].map((n) => n.id);
        const repetidos = ids.filter((id, k) => id.startsWith('c2fc-chave-desc') && ids.indexOf(id) !== k);
        if (repetidos.length) falhas.push(f + ': id duplicado');
      });
    }
    expect(total).toBeGreaterThanOrEqual(150);
    expect(falhas).toEqual([]);
    expect(comRotulo).toBeGreaterThan(100);
  });
});

describe('correções da revisão independente', () => {
  it('mutação sem switch não agenda quadro (requestAnimationFrame)', async () => {
    c = carregar();
    c.observarChaves();
    const rAF = vi.spyOn(window, 'requestAnimationFrame');
    document.body.appendChild(document.createElement('div')).textContent = 'olá';
    document.body.firstChild.textContent = 'outro';
    await aguardar();
    expect(rAF).not.toHaveBeenCalled();
    rAF.mockRestore();
  });

  it('as próprias mutações não geram laço no observador', async () => {
    c = carregar();
    c.observarChaves();
    const h = document.createElement('div');
    document.body.appendChild(h);
    h.innerHTML = `<label class="c2fc-chave" data-c2f-dica="${TIP}"><input type="checkbox" aria-label="${TIP}"><span>Ativo</span></label>`;
    await aguardar();
    const antes = h.innerHTML;
    await aguardar();
    expect(h.innerHTML).toBe(antes);
    expect(h.querySelectorAll('[data-c2f-chave-desc]').length).toBe(1);
  });

  it('rótulo oculto por CSS em relação ao switch mantém o aria-label', () => {
    document.body.innerHTML = `<label class="c2fc-chave" data-c2f-dica="${TIP}"><input type="checkbox" aria-label="${TIP}"><span style="display:none">Oculto</span></label>
      <label for="o2" style="display:none">Oculto 2</label><span class="c2fc-chave" data-c2f-dica="${TIP}"><input id="o2" type="checkbox" aria-label="${TIP}"></span>`;
    c.dica.rotular(document);
    document.querySelectorAll('input').forEach((i) => {
      expect(i.getAttribute('aria-label')).toBe(TIP);
      expect(i.hasAttribute('aria-describedby')).toBe(false);
    });
  });

  it('aba/modal fechado (ancestral comum oculto) ainda conta o rótulo como visível', () => {
    document.body.innerHTML = `<div style="display:none"><label class="c2fc-chave" data-c2f-dica="${TIP}"><input type="checkbox" aria-label="${TIP}"><span>Ativo</span></label></div>`;
    c.dica.rotular(document);
    const i = document.querySelector('input');
    expect(i.hasAttribute('aria-label')).toBe(false);
    expect(descricao(i)[0].textContent).toBe(TIP);
  });

  it('a descrição usa o atributo hidden (sem estilo inline)', () => {
    document.body.innerHTML = `<label class="c2fc-chave" data-c2f-dica="${TIP}"><input type="checkbox" aria-label="${TIP}"><span>Ativo</span></label>`;
    c.dica.rotular(document);
    const d = document.querySelector('[data-c2f-chave-desc]');
    expect(d.hidden).toBe(true);
    expect(d.getAttribute('style')).toBeNull();
  });

  it('switch removido leva o span de descrição órfão', async () => {
    c = carregar();
    c.observarChaves();
    const h = document.createElement('div');
    document.body.appendChild(h);
    h.innerHTML = `<label class="c2fc-chave" data-c2f-dica="${TIP}"><input type="checkbox" aria-label="${TIP}"><span>Ativo</span></label>`;
    await aguardar();
    expect(h.querySelectorAll('[data-c2f-chave-desc]').length).toBe(1);
    h.querySelector('.c2fc-chave').remove();
    await aguardar();
    expect(h.querySelectorAll('[data-c2f-chave-desc]').length).toBe(0);
  });

  it('dica vem do próprio switch ou do pai imediato; ancestral distante não vale', () => {
    document.body.innerHTML = `<span data-c2f-dica="${TIP}"><label class="c2fc-chave"><input type="checkbox"><span>Pai</span></label></span>
      <div data-c2f-dica="${TIP}"><div><label class="c2fc-chave"><input type="checkbox"><span>Longe</span></label></div></div>`;
    c.dica.rotular(document);
    const [pai, longe] = document.querySelectorAll('input');
    expect(descricao(pai)[0].textContent).toBe(TIP);
    expect(longe.hasAttribute('aria-describedby')).toBe(false);
  });

  it('mais de 8 switches (caminho com mapa de rótulos) dão o mesmo resultado', () => {
    let h = '';
    for (let n = 0; n < 12; n++) h += `<label for="m${n}">Rot ${n}</label><span class="c2fc-chave" data-c2f-dica="Dica ${n}"><input id="m${n}" type="checkbox" aria-label="Dica ${n}"></span>`;
    h += `<label class="c2fc-chave" data-c2f-dica="${TIP}"><input type="checkbox" aria-label="${TIP}"><span>Env</span></label>`;
    document.body.innerHTML = h;
    c.dica.rotular(document);
    document.querySelectorAll('input').forEach((i, n) => {
      expect(i.hasAttribute('aria-label')).toBe(false);
      expect(descricao(i)[0].textContent).toBe(n < 12 ? `Dica ${n}` : TIP);
    });
  });
});

describe('cobertura: nenhuma dica herdada de ancestral distante nos templates atuais', () => {
  it('toda dica de switch com rótulo visível vem do input, do switch ou do pai imediato', () => {
    const arquivos = [];
    const varre = (dir) => { for (const n of readdirSync(dir)) { const p = join(dir, n); if (statSync(p).isDirectory()) varre(p); else if (/\.html$/.test(n)) arquivos.push(p); } };
    varre(resolve(process.cwd(), 'gestor/modulos'));
    const perdas = [];
    for (const f of arquivos) {
      const src = readFileSync(f, 'utf8');
      if (!src.includes('c2fc-chave')) continue;
      document.body.innerHTML = src.replace(/<script[\s\S]*?<\/script>/g, '');
      document.querySelectorAll('.c2fc-chave').forEach((ch) => {
        const i = ch.querySelector('input[type="checkbox"]');
        if (!i) return;
        const proprio = i.getAttribute('data-c2f-dica') || ch.getAttribute('data-c2f-dica') || (ch.parentElement && ch.parentElement.getAttribute('data-c2f-dica'));
        const longe = ch.closest('[data-c2f-dica]');
        if (!proprio && longe) perdas.push(f);
      });
    }
    expect(perdas).toEqual([]);
  });
});

describe('retoques N1–N3', () => {
  it('N1: switch removido e reinserido (ou movido) recupera o span e o alvo do aria-describedby', async () => {
    c = carregar();
    c.observarChaves();
    const h = document.createElement('div');
    document.body.appendChild(h);
    h.innerHTML = `<div id="a"><label class="c2fc-chave" data-c2f-dica="${TIP}"><input type="checkbox" aria-label="${TIP}"><span>Ativo</span></label></div><div id="b"></div>`;
    await aguardar();
    const chave = h.querySelector('.c2fc-chave');
    const i = chave.querySelector('input');
    chave.remove();
    await aguardar();
    h.querySelector('#b').appendChild(chave);
    await aguardar();
    const [d] = descricao(i);
    expect(d).toBeTruthy();
    expect(d.textContent).toBe(TIP);
    expect(chave.nextElementSibling).toBe(d);
    expect(h.querySelectorAll('[data-c2f-chave-desc]').length).toBe(1);
    // Mudança de lugar sem sair do documento ao mesmo tempo (move no mesmo lote).
    h.querySelector('#a').appendChild(chave);
    await aguardar();
    expect(chave.nextElementSibling).toBe(descricao(i)[0]);
    expect(h.querySelectorAll('[data-c2f-chave-desc]').length).toBe(1);
    const antes = h.innerHTML;
    await aguardar();
    expect(h.innerHTML).toBe(antes);
  });

  it('N2: label for="constructor" (e afins) não quebra a varredura com mapa', () => {
    let h = '';
    for (let n = 0; n < 10; n++) h += `<label for="k${n}">R${n}</label><span class="c2fc-chave" data-c2f-dica="D${n}"><input id="k${n}" type="checkbox" aria-label="D${n}"></span>`;
    h += `<label for="constructor">Ctor</label><span class="c2fc-chave" data-c2f-dica="DC"><input id="constructor" type="checkbox" aria-label="DC"></span><label for="__proto__">P</label><span class="c2fc-chave" data-c2f-dica="DP"><input id="x" type="checkbox" aria-label="DP"></span>`;
    document.body.innerHTML = h;
    expect(() => c.dica.rotular(document)).not.toThrow();
    const ctor = document.getElementById('constructor');
    expect(ctor.hasAttribute('aria-label')).toBe(false);
    expect(descricao(ctor)[0].textContent).toBe('DC');
  });

  it('N3: remover nó alheio não reprocessa os switches da página', async () => {
    c = carregar();
    c.observarChaves();
    const h = document.createElement('div');
    document.body.appendChild(h);
    h.innerHTML = `<label class="c2fc-chave" data-c2f-dica="${TIP}"><input type="checkbox" aria-label="${TIP}"><span>Ativo</span></label><p id="x">alheio</p>`;
    await aguardar();
    const i = h.querySelector('input');
    i.setAttribute('aria-label', 'marca'); // se o switch fosse reprocessado, o aria-label seria removido
    await Promise.resolve();
    await aguardar();
    i.setAttribute('aria-label', 'marca2');
    h.querySelector('#x').remove();
    await aguardar();
    // O próprio set de aria-label já aciona o switch; por isso comparamos só o efeito da remoção em outro contêiner.
    const h2 = document.createElement('div');
    document.body.appendChild(h2);
    h2.innerHTML = `<label class="c2fc-chave" data-c2f-dica="${TIP}"><input type="checkbox" aria-label="${TIP}"><span>Dois</span></label><p id="y">alheio</p>`;
    await aguardar();
    const j = h2.querySelector('input');
    const chamadas = vi.spyOn(Element.prototype, 'querySelectorAll');
    h.querySelector('p') && h.querySelector('p').remove();
    h2.querySelector('#y').remove();
    await aguardar();
    const tocouChaves = chamadas.mock.calls.some((a) => a[0] === '.c2fc-chave');
    chamadas.mockRestore();
    expect(tocouChaves).toBe(false);
    expect(j.getAttribute('aria-describedby')).toBeTruthy();
  });
});
