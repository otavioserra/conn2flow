import { readFileSync } from 'node:fs';
import { describe, expect, it } from 'vitest';

/**
 * REQ-373 (BATCH-383) — aparência do painel: papéis em :root do controles.css, temas Original e Clássico e
 * consumidores (layout, topbar, cards e categorias).
 */
const ler = (p) => readFileSync(p, 'utf8').replace(/\r\n/g, '\n');
const semComentarios = (s) => s.replace(/\/\*[\s\S]*?\*\//g, '');
const controles = semComentarios(ler('gestor/assets/interface/controles.css'));
const classico = semComentarios(ler('gestor/resources/themes/classic/classic.css'));
const claro = semComentarios(ler('gestor/resources/themes/light/light.css'));
const escuro = semComentarios(ler('gestor/resources/themes/dark/dark.css'));
const original = semComentarios(ler('gestor/resources/themes/original/original.css'));
const raiz = controles.slice(controles.indexOf('\n:root {') + 8, controles.indexOf('}', controles.indexOf('\n:root {')));
const declaracoes = (corpo) => Object.fromEntries([...corpo.matchAll(/(--c2fc-[\w-]+):\s*([^;]+);/g)].map((m) => [m[1], m[2].trim()]));
const padrao = declaracoes(raiz);
const tema = declaracoes(classico);
const temaClaro = declaracoes(claro);
// Só o bloco dos papéis: no fim da folha, a tela sem adesão recebe os valores claros de volta.
const temaEscuro = declaracoes(escuro.slice(escuro.indexOf('html[data-c2f-appearance="dark"] {'), escuro.indexOf('}')));
// Temas fictícios do aceite: base e variação pt-br, como no painel em português.
const ficticio = (id) => semComentarios(ler(`tests/Fixtures/req373/${id}.css`) + ler(`tests/Fixtures/req373/${id}.pt-br.css`));

/** Papéis públicos que um tema pode omitir (REQ-420): não estão em :root, e todo consumidor traz a reserva de antes. */
const OPCIONAIS = ['--c2fc-acao-sobre', '--c2fc-lateral-foco'];

const recursos = (l) => [
  `gestor/resources/${l}/layouts/layout-administrativo-tailwind/layout-administrativo-tailwind.html`,
  `gestor/resources/${l}/layouts/layout-administrativo-tailwind/layout-administrativo-tailwind.css`,
  `gestor/resources/${l}/components/admin-topbar-tailwind/admin-topbar-tailwind.html`,
  `gestor/modulos/dashboard/resources/${l}/components/dashboard-cards-tailwind/dashboard-cards-tailwind.html`,
  `gestor/modulos/dashboard/resources/${l}/components/dashboard-cards-tailwind/dashboard-cards-tailwind.css`,
  `gestor/modulos/admin-categorias/resources/${l}/pages/admin-categorias-adicionar/admin-categorias-adicionar.html`,
  `gestor/modulos/admin-categorias/resources/${l}/pages/admin-categorias-editar/admin-categorias-editar.html`,
];

describe('REQ-373: papéis de aparência', () => {
  it('os papéis do contrato têm padrão em :root com os valores de sempre', () => {
    expect(padrao).toMatchObject({
      '--c2fc-superficie': '#fff', '--c2fc-superficie-2': '#f8fafc', '--c2fc-tx': '#1e293b', '--c2fc-tx-2': '#475569',
      '--c2fc-borda-base': '#e2e8f0', '--c2fc-borda-forte': '#cbd5e1', '--c2fc-selecao': '#f0f9ff',
      '--c2fc-campo-bg': '#fff', '--c2fc-campo-borda': '#cbd5e1', '--c2fc-sobreposicao': '#0f172a',
      '--c2fc-raio-sm': '6px', '--c2fc-raio-md': '8px', '--c2fc-raio-lg': '12px',
      '--c2fc-acao': '#0284c7', '--c2fc-lateral-ativo-texto': '#38bdf8',
    });
    for (const [papel, cor] of [['fundo', 'slate-100'], ['foco', 'sky-600'], ['lateral', 'slate-900'], ['lateral-texto', 'slate-100'], ['lateral-ativo', 'slate-800'], ['lateral-borda', 'slate-800']]) {
      expect(padrao['--c2fc-' + papel], papel).toMatch(new RegExp(`^var\\(--color-${cor}, oklch\\(`));
    }
    for (const papel of ['sombra-1', 'sombra-2']) expect(padrao['--c2fc-' + papel], papel).toBeTruthy();
    expect(padrao, '--c2fc-texto é a cor local do controle').not.toHaveProperty('--c2fc-texto');
  });

  it('nenhum var(--c2fc-*) sem definição ou reserva', () => {
    const definidos = new Set([...controles.matchAll(/(--c2fc-[\w-]+)\s*:/g)].map((m) => m[1]));
    const fontes = ['gestor/assets/interface/controles.css', 'gestor/assets/global/admin-topbar.js', 'gestor/assets/global/global.js',
      'gestor/resources/themes/classic/classic.css', 'gestor/resources/themes/light/light.css', 'gestor/resources/themes/dark/dark.css', ...recursos('pt-br'), ...recursos('en')];
    for (const p of fontes) {
      for (const m of semComentarios(ler(p)).matchAll(/var\((--c2fc-[\w-]+)\s*(,?)/g)) {
        // Definidos por elemento, em JS ou no style: sempre com reserva.
        // O tema também pode ler o que ele mesmo define.
        if (!m[2]) expect(definidos.has(m[1]) || (p.endsWith('/dark.css') && m[1] in temaEscuro), `${p}: ${m[1]}`).toBe(true);
      }
    }
  });

  it('com tema ativo, cada token da ponte segue um papel público; o Original fica de fora', () => {
    const bloco = controles.match(/:root:where\(\[data-c2f-appearance\]:not\(\[data-c2f-appearance="original"\]\)\) \{([^}]*)\}/)[1];
    const ponte = declaracoes(bloco);
    const internos = Object.keys(padrao).filter((k) => /^--c2fc-(pg-|acao-painel)/.test(k));
    expect(Object.keys(ponte).sort()).toEqual(internos.sort());
    for (const v of Object.values(ponte)) {
      const alvo = v.match(/^var\((--c2fc-[\w-]+)\)$/)[1];
      expect(padrao, alvo).toHaveProperty(alvo);
      expect(alvo).not.toMatch(/--c2fc-(pg-|acao-painel)/);
    }
  });

  it('classe utilitária com token não é confundida com controle c2fc nas regras de movimento reduzido', () => {
    expect(controles).not.toContain('[class*="c2fc-"]');
  });
});

describe('REQ-373: folhas dos temas', () => {
  it('nada de @import, </style, @[[ nem !important', () => {
    for (const p of ['original', 'classic', 'light', 'dark']) expect(ler(`gestor/resources/themes/${p}/${p}.css`)).not.toMatch(/@import|<\/style|@\[\[|!important/i);
  });

  it('todo seletor fica sob o atributo do próprio tema', () => {
    for (const [id, css] of [['original', original], ['classic', classico], ['light', claro], ['dark', escuro]]) {
      // Vírgula dentro de parênteses não separa seletores.
      const partes = (s) => { let nivel = 0; return [...s].map((c) => { nivel += { '(': 1, ')': -1 }[c] ?? 0; return c === ',' && !nivel ? '\n,' : c; }).join('').split('\n,').map((p) => p.trim()).filter(Boolean); };
      const seletores = [...css.replace(/@media[^{]*\{/g, '').matchAll(/([^{}]+)\{/g)].flatMap((m) => partes(m[1]));
      expect(seletores.length).toBeGreaterThan(0);
      for (const s of seletores) expect(s.trim().startsWith(`html[data-c2f-appearance="${id}"]`), s).toBe(true);
    }
  });

  it('o Original não redefine tokens', () => {
    expect(original).not.toMatch(/--[\w-]+\s*:/);
  });

  it.each([['Clássico', tema], ['Claro', temaClaro], ['Escuro', temaEscuro]])('o %s só usa papéis públicos existentes e define todos', (nome, tema) => {
    for (const k of Object.keys(tema).filter((n) => !OPCIONAIS.includes(n))) {
      expect(padrao, k).toHaveProperty(k);
      expect(k).not.toMatch(/^--c2fc-(pg-|acao-painel)/);
    }
    for (const k of Object.keys(padrao).filter((n) => /^--c2fc-(fundo|superficie|lateral|tx|borda|campo|selecao|foco|sobreposicao|sombra|raio)/.test(n))) {
      expect(tema, `${nome} sem ${k}`).toHaveProperty(k);
    }
  });
});

describe.each([['Clássico', tema], ['Claro', temaClaro], ['Escuro', temaEscuro], ['tema fictício do aceite', declaracoes(ficticio('marca'))]])('REQ-373: contraste: %s', (_, tema) => {
  const lum = (hex) => {
    const [r, g, b] = [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16) / 255).map((c) => (c <= 0.04045 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4));
    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
  };
  const cor = (n) => (n.startsWith('#') ? n : tema['--c2fc-' + n]);
  const razao = (a, b) => { const [x, y] = [lum(cor(a)), lum(cor(b))].sort((p, q) => q - p); return (x + 0.05) / (y + 0.05); };
  const pares = (min, lista) => { for (const [a, ...fundos] of lista) for (const f of fundos) expect(razao(a, f), `${a} sobre ${f}`).toBeGreaterThanOrEqual(min); };

  it('texto normal ≥ 4,5:1', () => pares(4.5, [
    ...['tx-forte', 'tx', 'tx-medio', 'tx-2', 'tx-3'].map((t) => [t, 'superficie', 'superficie-2', 'superficie-3', 'fundo']),
    ['tx-4', 'superficie', 'superficie-2', 'superficie-3', 'fundo', 'campo-bg'],
    ['acao', 'superficie', 'superficie-2', 'fundo', 'acao-claro', 'acao-suave'],
    ['acao-escuro', 'superficie', 'fundo', 'selecao'], ['acao-texto', 'acao-claro', 'acao-suave', 'superficie'],
    [tema['--c2fc-acao-sobre'] ?? '#ffffff', 'acao', 'acao-escuro'],
    ['lateral-texto', 'lateral', 'lateral-hover'], ['lateral-texto-2', 'lateral', 'lateral-hover', 'lateral-controle'],
    ['lateral-texto-forte', 'lateral-hover', 'lateral-controle-hover'], ['lateral-titulo', 'lateral', 'lateral-hover', 'lateral-ativo'],
    ['lateral-ativo-texto', 'lateral-ativo', 'lateral-hover'], ['lateral-versao-texto', 'lateral-versao'],
  ]));

  it('controles e campos ≥ 3:1', () => pares(3, [
    ['campo-borda', 'superficie', 'superficie-2', 'fundo', 'campo-bg'], ['borda-forte', 'superficie', 'superficie-2', 'fundo'],
    ['borda-hover', 'superficie', 'fundo'], ['foco', 'superficie', 'fundo', 'superficie-3'], ['acao-foco', 'campo-bg'],
    ...(tema['--c2fc-lateral-foco'] ? [['lateral-foco', 'lateral', 'lateral-hover', 'lateral-ativo', 'lateral-controle']] : []),
    ['lateral-alca', 'lateral', 'fundo'], ['lateral-rolagem', 'lateral'],
  ]));

  it.runIf(['Claro', 'Escuro'].includes(_))('campo em foco distinto do repouso, na borda e no halo', () => {
    // REQ-420: o Claro cumpre 3:1 nas duas medidas; o Escuro ficou como foi homologado.
    const minimo = _ === 'Claro' ? 3 : 2;
    expect(razao('acao-foco', 'campo-borda')).toBeGreaterThanOrEqual(minimo);
    const [r, g, b, a] = tema['--c2fc-acao-anel'].match(/[\d.]+/g).map(Number);
    const halo = (fundo) => '#' + [r, g, b].map((v, i) => Math.round(v * a + parseInt(cor(fundo).slice(1 + 2 * i, 3 + 2 * i), 16) * (1 - a)).toString(16).padStart(2, '0')).join('');
    for (const f of ['superficie', 'fundo']) expect(razao(halo(f), f), f).toBeGreaterThanOrEqual(minimo);
    expect(razao('acao-foco', halo('superficie'))).toBeGreaterThanOrEqual(3);
  });
});

describe('REQ-399: Claro', () => {
  it('é outra paleta que não a do Clássico, com menu claro separado da página', () => {
    for (const k of ['fundo', 'superficie-2', 'tx-forte', 'acao', 'campo-borda', 'lateral', 'lateral-ativo', 'raio-md']) expect(temaClaro['--c2fc-' + k], k).not.toBe(tema['--c2fc-' + k]);
    expect(temaClaro['--c2fc-lateral']).not.toBe(temaClaro['--c2fc-fundo']);
  });

  it('item ativo e foco do menu têm forma, não só cor', () => {
    expect(claro).toMatch(/\[data-menu-item\]\[aria-current="page"\] \{ box-shadow: inset 4px 0 0 var\(--c2fc-acao\)/);
    expect(claro).toMatch(/\[data-menu-item\]:focus-visible \{ outline: 2px solid var\(--c2fc-lateral-foco, var\(--c2fc-foco\)\)/);
    expect(claro).toMatch(/\[data-admin-sidebar\] \{ box-shadow: inset -1px 0 0 var\(--c2fc-lateral-borda\)/);
  });

  it('não mexe em largura, densidade nem movimento', () => {
    expect(claro).not.toMatch(/(?:width|padding|margin|font|transition|animation|height)[\w-]*\s*:/);
  });

  it.each(['pt-br', 'en'])('a miniatura do perfil repete as cores da folha (%s)', (l) => {
    const html = ler(`gestor/modulos/perfil-usuario/resources/${l}/pages/perfil-usuario/perfil-usuario.html`);
    const mini = Object.fromEntries([...html.matchAll(/data-\[tema=light\]:\[--mini-([\w-]+):(#[0-9a-f]{6})\]/g)].map((m) => [m[1], m[2]]));
    const papeis = { fundo: 'fundo', borda: 'borda-base', lateral: 'lateral', marca: 'lateral-controle', item: 'lateral-alca', ativo: 'lateral-ativo', 'ativo-texto': 'lateral-ativo-texto', texto: 'tx-4', acao: 'acao' };
    expect(mini).toEqual(Object.fromEntries(Object.entries(papeis).map(([k, papel]) => [k, temaClaro['--c2fc-' + papel]])));
  });
});

describe('REQ-400: Escuro', () => {
  it('só vale na tela, com esquema escuro e sem filtro', () => {
    expect(escuro.trim()).toMatch(/^@media screen \{[^]*\}\s*\}\s*@media print \{[^{}]*\{[^{}]*\}\s*\}$/);
    expect(declaracoes(escuro.slice(escuro.indexOf('@media print')).match(/\{[^{]*\{([^}]*)\}/)[1])).toEqual({ '--c2fc-acao': '#0369a1', '--c2fc-tx-4': '#5b697f', '--c2fc-campo-borda': '#76869c' });
    expect(escuro).toMatch(/html\[data-c2f-appearance="dark"\] \{\s*color-scheme: dark;/);
    expect(escuro).not.toMatch(/filter\s*:|invert\(|mix-blend/);
  });

  it('fundo e texto do conteúdo do autor ficam na camada base, para qualquer classe ou CSS dele vencer', () => {
    expect(controles).toMatch(/@layer base \{ @media screen \{\s*html\[data-c2f-appearance="dark"\] \[data-c2f-area-tema="nao"\]:not\(\[data-c2f-area-tema="nao"\] \*\) \{ background-color: #fff; color: #1e293b; \}\s*\} \}/);
  });

  it('a tela sem adesão e o conteúdo do autor recebem de volta todos os papéis de cor que o tema troca, menos os da lateral', () => {
    const [caixa, ilha] = [...escuro.matchAll(/\[data-admin-main\]:not\(:has\([^{]*\{([^}]*)\}/g)].map((m) => m[1]);
    expect(escuro).toMatch(/\[data-c2f-area-tema="nao"\],\s*(?:html\[data-c2f-appearance="dark"\] [^,{]+,\s*)*html\[data-c2f-appearance="dark"\] \[data-admin-main\]:not\(:has\([^{]*\{\s*--c2fc-fundo/);
    const cores = Object.keys(temaEscuro).filter((k) => !/^--c2fc-(lateral|raio|sombra|disponivel|sobreposicao|acao-anel)/.test(k));
    expect(cores.filter((k) => !declaracoes(ilha)[k])).toEqual([]);
    expect(caixa).toContain('color-scheme: light');
  });

  it.each(['pt-br', 'en'])('a miniatura do perfil repete as cores da folha (%s)', (l) => {
    const html = ler(`gestor/modulos/perfil-usuario/resources/${l}/pages/perfil-usuario/perfil-usuario.html`);
    const mini = Object.fromEntries([...html.matchAll(/data-\[tema=dark\]:\[--mini-([\w-]+):(#[0-9a-f]{6})\]/g)].map((m) => [m[1], m[2]]));
    const papeis = { fundo: 'fundo', superficie: 'superficie', borda: 'borda-base', lateral: 'lateral', marca: 'lateral-controle', item: 'lateral-alca', ativo: 'lateral-ativo', 'ativo-texto': 'lateral-ativo-texto', texto: 'tx-4', acao: 'acao' };
    expect(mini).toEqual(Object.fromEntries(Object.entries(papeis).map(([k, papel]) => [k, temaEscuro['--c2fc-' + papel]])));
  });
});

describe('REQ-420: papéis públicos opcionais', () => {
  it('ficam fora de :root, e só o tema que os declara muda', () => {
    for (const papel of OPCIONAIS) expect(padrao).not.toHaveProperty(papel);
    for (const folha of [original, classico, claro]) expect(folha).not.toMatch(/--c2fc-(acao-sobre|lateral-foco)\s*:/);
  });

  it('o texto sobre a ação tem reserva branca em todo consumidor', () => {
    const usos = ['gestor/assets/interface/controles.css', 'gestor/assets/global/global.js', 'gestor/assets/interface/html-editor.js', 'gestor/assets/interface/html-editor-visual-controls.js']
      .map((p) => [...semComentarios(ler(p)).matchAll(/var\(--c2fc-acao-sobre(,?\s*#fff)?\)/g)].map((m) => !!m[1]));
    expect(usos.map((u) => u.length)).toEqual([9, 1, 9, 1]);
    expect(usos.flat()).not.toContain(false);
  });

  it('o foco da lateral só vale com tema ativo, dentro do menu, na camada base, e sem o papel devolve o anel do navegador', () => {
    const regras = [...controles.matchAll(/([^{}]+)\{([^{}]*--c2fc-lateral-foco[^{}]*)\}/g)].map((m) => [m[1].trim(), m[2].trim()]);
    expect(regras).toEqual([[':root:where([data-c2f-appearance]:not([data-c2f-appearance="original"])) :where([data-admin-sidebar]) :is(a, button, input, [tabindex]):focus-visible',
      'outline-color: var(--c2fc-lateral-foco, -webkit-focus-ring-color);']]);
    // Fora da camada venceria o contorno que o layout do projeto escolhe.
    expect(controles).toMatch(/@layer base \{\s*:root:where\([^{}]+\{ outline-color: var\(--c2fc-lateral-foco[^{}]*\}\s*\}/);
  });

  it.each(['pt-br', 'en'])('o guia lista os dois como opcionais (%s)', (l) => {
    const guia = ler(`ai-workspace/${l}/docs/guides/ui-themes.md`);
    for (const papel of OPCIONAIS) expect(guia).toMatch(new RegExp(`^\\| \`${papel}\` \\|`, 'm'));
  });
});

describe('REQ-373: tema fictício do aceite', () => {
  it('a versão entregue usa só papéis públicos existentes; a negativa herda do Original o que reprova', () => {
    for (const id of ['marca', 'marca-negativa']) for (const k of Object.keys(declaracoes(ficticio(id))).filter((n) => !OPCIONAIS.includes(n))) expect(padrao, `${id} ${k}`).toHaveProperty(k);
    const negativa = declaracoes(ficticio('marca-negativa'));
    // Os papéis das 26 ocorrências herdadas; se a negativa os definir, deixa de provar que o medidor reprova.
    for (const k of ['--c2fc-acao', '--c2fc-tx-3', '--c2fc-tx-4', '--c2fc-campo-borda']) {
      expect(negativa).not.toHaveProperty(k);
      expect(declaracoes(ficticio('marca'))).toHaveProperty(k);
    }
  });

  it('com tema ativo o verde de sucesso, que não é papel público, desce um tom na folha compartilhada', () => {
    const ativo = ':root:where([data-c2f-appearance]:not([data-c2f-appearance="original"]))';
    expect(controles).toContain(`${ativo} { --color-emerald-600: #047857; --color-emerald-700: #065f46; }`);
    expect(controles).toContain(`${ativo} .c2fc-botao-sucesso { border-color: #047857; background: #047857; }`);
    expect(controles, 'padrão do Original intacto').toContain('\n.c2fc-botao-sucesso { border-color: #059669; background: #059669; color: #fff; }');
  });
});

describe('REQ-373: consumidores', () => {
  it('pt-br e en usam as mesmas classes e o mesmo CSS', () => {
    const pt = recursos('pt-br'), en = recursos('en');
    pt.forEach((p, i) => {
      const [a, b] = [ler(p), ler(en[i])];
      if (p.endsWith('.css')) return expect(b, p).toBe(a);
      const classes = (s) => [...s.matchAll(/class="([^"]*)"/g)].map((m) => m[1]);
      expect(classes(b), p).toEqual(classes(a));
    });
  });

  it('o item ativo do menu usa os papéis da lateral, com a classe garantida no controles.css', () => {
    expect(controles).toContain('.bg-\\[var\\(--c2fc-lateral-ativo\\)\\] { background-color: var(--c2fc-lateral-ativo); }');
    expect(controles).toContain('.text-\\[var\\(--c2fc-lateral-ativo-texto\\)\\] { color: var(--c2fc-lateral-ativo-texto); }');
  });

  it('global.js: realce pelos papéis só com data-c2f-appearance no <html>; sem ele, as classes de sempre', () => {
    const inicio = ler('gestor/assets/global/global.js');
    const codigo = inicio.slice(inicio.indexOf('\tvar MENU_REALCE'), inicio.indexOf('\twindow.gestorMenuPosicionarAtual'));
    const realce = (atributo) => {
      if (atributo) document.documentElement.setAttribute('data-c2f-appearance', atributo);
      else document.documentElement.removeAttribute('data-c2f-appearance');
      document.body.innerHTML = '<aside data-admin-sidebar><nav><a data-menu-item href="/">a</a></nav></aside>';
      window.history.replaceState({}, '', '/modulo-ficticio/');
      document.querySelector('a').setAttribute('href', '/modulo-ficticio/');
      new Function(codigo + '\nmenuPosicionarAtual();')();
      const a = document.querySelector('a');
      expect(a.getAttribute('aria-current')).toBe('page');
      return a.className;
    };
    expect(realce(null)).toBe('bg-slate-800 text-white');
    for (const tema of ['original', 'classic', 'light', 'dark']) expect(realce(tema)).toBe('bg-[var(--c2fc-lateral-ativo)] text-[var(--c2fc-lateral-ativo-texto)]');
    document.documentElement.removeAttribute('data-c2f-appearance');
    document.body.innerHTML = '';
  });

  it('com tema ativo, só o irmão branco do formulário recebe a superfície; aviso colorido mantém a cor', () => {
    const regra = controles.match(/\n(:root:where[^{]*data-lista-caixa[^{]*)\{ background-color: var\(--c2fc-superficie\); \}/)[1];
    // O jsdom não avalia o :has() com seletor relativo: a condição é conferida no texto e o alvo, no DOM.
    const alvo = regra.match(/\[data-admin-main\]:has\(> \.interfaceFormPadrao\) > (div[^,]*),/)[1];
    document.documentElement.setAttribute('data-c2f-appearance', 'classic');
    document.body.innerHTML = '<main data-admin-main><div id="aviso" class="border bg-amber-50"></div><div id="topo" class="border bg-white"></div><form class="interfaceFormPadrao"></form></main>';
    expect([...document.querySelectorAll('#aviso, #topo, form')].map((e) => e.matches(`[data-admin-main] > ${alvo}`))).toEqual([false, true, false]);
    document.documentElement.removeAttribute('data-c2f-appearance');
    document.body.innerHTML = '';
  });

  // Classe literal trocada por token some do CSS compilado, e outro componente podia depender dela (o hover do menu
  // vinha do layout). A referência é o que o Tailwind gerava do HTML da main 8304c48c, recurso a recurso.
  const referencia = JSON.parse(ler('tests/Fixtures/req373-classes-tailwind-main.json'));
  it.each(Object.entries(referencia))('%s ainda gera todas as classes da main', async (recurso, lista) => {
    const { compile } = await import('tailwindcss');
    const { build } = await compile('@import "tailwindcss/theme.css"; @import "tailwindcss/utilities.css";', {
      base: '.', loadStylesheet: async (id) => ({ path: id, base: '.', content: ler(`node_modules/${id}`) }),
    });
    const candidatos = ler(`${recurso}.html`).split(/[\s"'<>=]+/).filter(Boolean);
    const css = build(candidatos).replace(/\\/g, '');
    const classes = lista.split(' ');
    expect(classes.length).toBeGreaterThan(5);
    expect(classes.filter((c) => !css.includes(`.${c} {`) && !css.includes(`.${c}:`))).toEqual([]);
  });

  it('Clássico: branco sobre verde e o fechar do aviso passam de 4,5:1, sem mexer no Original', () => {
    const lum = (hex) => [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16) / 255).map((c) => (c <= 0.04045 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4)).reduce((s, c, i) => s + c * [0.2126, 0.7152, 0.0722][i], 0);
    const razao = (a, b) => { const [x, y] = [lum(a), lum(b)].sort((p, q) => q - p); return (x + 0.05) / (y + 0.05); };
    const verdes = [...classico.matchAll(/(?:--color-emerald-\d+|background): (#(?:047857|065f46))/g)].map((m) => m[1]);
    expect(verdes).toHaveLength(4);
    for (const cor of verdes) expect(razao('#ffffff', cor)).toBeGreaterThanOrEqual(4.5);
    expect(classico).toContain('.dashboard-update-message { --color-sky-500: var(--c2fc-acao); }');
    expect(razao(tema['--c2fc-acao'], '#f0f9ff')).toBeGreaterThanOrEqual(4.5);
    expect(original).not.toMatch(/emerald|sucesso|dashboard-update/);
  });

  // REQ-373: o Tailwind não lê o JS da topbar nem o do painel. As linhas usam as classes de sempre (as únicas que o CSS
  // compilado de um projeto com cópia antiga conhece); o HTML do Core as cita e a ponte as leva aos papéis do tema.
  it.each([
    ['favoritos da topbar', 'gestor/assets/global/admin-topbar.js', "var row = document.createElement('div');", 'favoriteOrder.appendChild(row);', 2, '[data-topbar-favorite-order]', 'gestor/assets/interface/controles.css'],
    ['card de widget', 'gestor/modulos/dashboard/dashboard.js', "card.className = 'dashboard-widget-card", 'dashboard-widget-card-header', 3, '.dashboard-widget-card', 'gestor/modulos/dashboard/resources/pt-br/components/dashboard-cards-tailwind/dashboard-cards-tailwind.css'],
  ])('%s: cores literais, citadas no HTML e remapeadas só com tema ativo', (_, arquivo, de, ate, html, gancho, folha) => {
    const js = ler(arquivo);
    const inicio = js.indexOf(de);
    const trecho = js.slice(inicio, js.indexOf('\n', js.indexOf(ate, inicio)));
    expect(trecho).not.toContain('--c2fc-');
    const cores = [...new Set([...trecho.matchAll(/(?:[\w-]+:)*(?:bg|text|border|ring)-((?:slate|sky)-\d+|white)\b/g)].map((m) => m[0]))];
    expect(cores.length).toBeGreaterThan(1);
    const css = semComentarios(ler(folha));
    const ponte = [...css.matchAll(/:root:where\(\[data-c2f-appearance\]:not\(\[data-c2f-appearance="original"\]\)\) ([^{]+)\{([^}]*)\}/g)].filter((m) => m[1].includes(gancho)).map((m) => m[2]).join('');
    for (const classe of cores) {
      for (const l of ['pt-br', 'en']) expect(` ${ler(recursos(l)[html]).replace(/["\n]/g, ' ')} `, `${l}: ${classe}`).toContain(` ${classe} `);
      expect(ponte, classe).toMatch(new RegExp(`--color-${classe.match(/(?:(?:slate|sky)-\d+|white)$/)[0]}: var\\(--c2fc-`));
    }
  });
});
