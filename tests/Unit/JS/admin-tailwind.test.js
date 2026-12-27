import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import vm from 'node:vm';
import { beforeEach, describe, expect, it, vi } from 'vitest';

/**
 * req-118 (BATCH-119) — runtime do layout administrativo Tailwind.
 *
 * Carrega o arquivo REAL (IIFE que expõe `window.gestorAdminTailwind`). O legado `admin.js`/bloco de
 * menu do `global.js` continua intocado: `gestor_pagina_menu()` injeta um OU outro conforme o
 * framework resolvido, e os dois nunca convivem na mesma página.
 */
function carregarRuntime() {
  const code = readFileSync(resolve(process.cwd(), 'gestor/assets/global/admin-tailwind.js'), 'utf8');
  vm.runInThisContext(code, { filename: 'admin-tailwind.js' });
  return window.gestorAdminTailwind;
}

// Espelha a marcação real: layout-administrativo-tailwind + componente menu-principal-sistema-tailwind.
function montarShell() {
  document.body.innerHTML = `
    <div id="c2f-admin-shell" data-menu-largura-min="220" data-menu-largura-max="450" data-menu-largura-padrao="260">
      <div data-admin-overlay class="hidden"></div>
      <aside data-admin-sidebar class="-translate-x-full lg:translate-x-0">
        <button type="button" data-admin-fechar></button>
        <button type="button" data-admin-dashboard3d></button>
        <div class="flex h-full flex-col">
          <div>
            <input type="text" id="gestor-menu-filtro">
            <p data-menu-vazio class="hidden">Nenhum módulo encontrado.</p>
          </div>
          <nav>
            <div data-menu-grupo>
              <div>
                <a data-menu-item href="/dashboard/"><span data-menu-item-nome>Dashboard</span></a>
              </div>
            </div>
            <div data-menu-grupo>
              <p data-menu-grupo-titulo>Conteúdo</p>
              <div>
                <a data-menu-item href="/admin-paginas/"><span data-menu-item-nome>Páginas</span></a>
                <a data-menu-item href="/publisher/"><span data-menu-item-nome>Publicações</span></a>
              </div>
            </div>
            <div data-menu-grupo>
              <p data-menu-grupo-titulo>Sistema</p>
              <div>
                <a data-menu-item href="/usuarios/"><span data-menu-item-nome>Usuários</span></a>
              </div>
            </div>
          </nav>
        </div>
        <div data-admin-resize></div>
      </aside>
      <div data-admin-conteudo class="lg:ml-[260px]">
        <header>
          <button type="button" data-admin-abrir></button>
        </header>
        <main data-admin-main class="mx-auto w-full max-w-7xl"></main>
      </div>
    </div>
  `;
}

function larguraDaTela(px) {
  Object.defineProperty(window, 'innerWidth', { value: px, writable: true, configurable: true });
}

function filtrar(termo) {
  const campo = document.getElementById('gestor-menu-filtro');
  campo.value = termo;
  campo.dispatchEvent(new window.Event('input', { bubbles: true }));
}

function itensVisiveis() {
  return Array.from(document.querySelectorAll('[data-menu-item]')).filter(
    (el) => !el.classList.contains('hidden')
  );
}

describe('Layout administrativo Tailwind — runtime do menu (req-118)', () => {
  let T;

  beforeEach(() => {
    document.body.innerHTML = '';
    window.localStorage.clear();
    larguraDaTela(1440);
    T = carregarRuntime();
  });

  describe('abrir e fechar', () => {
    it('no desktop nasce aberto e empurra o conteúdo pela largura da barra', () => {
      montarShell();
      T.iniciar();

      const sidebar = document.querySelector('[data-admin-sidebar]');
      const conteudo = document.querySelector('[data-admin-conteudo]');

      expect(sidebar.classList.contains('-translate-x-full')).toBe(false);
      expect(conteudo.style.marginLeft).toBe('260px');
    });

    it('remove a utility responsiva ao assumir o controle do estado', () => {
      // `lg:translate-x-0` existe só para a primeira pintura não dar salto; mantê-la faria a classe
      // do CSS brigar com o JS a cada fechamento no desktop.
      montarShell();
      T.iniciar();

      expect(document.querySelector('[data-admin-sidebar]').classList.contains('lg:translate-x-0')).toBe(false);
    });

    it('o botão fechar recolhe a barra e devolve a largura ao conteúdo', () => {
      montarShell();
      T.iniciar();

      document.querySelector('[data-admin-fechar]').dispatchEvent(new window.Event('click', { bubbles: true }));

      expect(document.querySelector('[data-admin-sidebar]').classList.contains('-translate-x-full')).toBe(true);
      expect(document.querySelector('[data-admin-conteudo]').style.marginLeft).toBe('0px');
    });

    it('o botão do topo alterna entre abrir e fechar', () => {
      montarShell();
      document.querySelector('[data-admin-conteudo]').insertAdjacentHTML(
        'beforebegin',
        '<button type="button" data-admin-abrir></button>'
      );
      T.iniciar();

      const botao = document.querySelector('[data-admin-abrir]');
      const sidebar = document.querySelector('[data-admin-sidebar]');

      botao.dispatchEvent(new window.Event('click', { bubbles: true }));
      expect(sidebar.classList.contains('-translate-x-full')).toBe(true);

      botao.dispatchEvent(new window.Event('click', { bubbles: true }));
      expect(sidebar.classList.contains('-translate-x-full')).toBe(false);
    });

    it('lembra que o menu estava fechado na visita anterior', () => {
      montarShell();
      T.iniciar();
      document.querySelector('[data-admin-fechar]').dispatchEvent(new window.Event('click', { bubbles: true }));

      montarShell();
      T.iniciar();

      expect(document.querySelector('[data-admin-sidebar]').classList.contains('-translate-x-full')).toBe(true);
    });

    it('em mobile nasce fechado e nunca empurra o conteúdo', () => {
      // Empurrar o conteúdo em telas estreitas colocaria a página inteira em rolagem horizontal.
      larguraDaTela(390);
      montarShell();
      T.iniciar();

      expect(document.querySelector('[data-admin-sidebar]').classList.contains('-translate-x-full')).toBe(true);
      expect(document.querySelector('[data-admin-conteudo]').style.marginLeft).toBe('0px');
    });

    it('em mobile o overlay aparece ao abrir e fecha o menu ao ser clicado', () => {
      larguraDaTela(390);
      montarShell();
      document.querySelector('[data-admin-conteudo]').insertAdjacentHTML(
        'beforebegin',
        '<button type="button" data-admin-abrir></button>'
      );
      T.iniciar();

      const overlay = document.querySelector('[data-admin-overlay]');

      document.querySelector('[data-admin-abrir]').dispatchEvent(new window.Event('click', { bubbles: true }));
      expect(overlay.classList.contains('hidden')).toBe(false);

      overlay.dispatchEvent(new window.Event('click', { bubbles: true }));
      expect(overlay.classList.contains('hidden')).toBe(true);
      expect(document.querySelector('[data-admin-sidebar]').classList.contains('-translate-x-full')).toBe(true);
    });

    it('em mobile o menu aberto não empurra o conteúdo', () => {
      larguraDaTela(390);
      montarShell();
      document.querySelector('[data-admin-conteudo]').insertAdjacentHTML(
        'beforebegin',
        '<button type="button" data-admin-abrir></button>'
      );
      T.iniciar();

      document.querySelector('[data-admin-abrir]').dispatchEvent(new window.Event('click', { bubbles: true }));

      expect(document.querySelector('[data-admin-conteudo]').style.marginLeft).toBe('0px');
    });

    // req-124 F3 (regressão): recolher o menu deixava uma faixa vazia da largura da barra. O runtime
    // limpava só o inline style, e a utility `lg:ml-[260px]` do layout reassumia o recuo — em
    // desktop o conteúdo nunca alcançava a borda esquerda.
    it('recolher o menu zera o recuo e libera a largura de leitura do conteúdo', () => {
      montarShell();
      document.querySelector('[data-admin-conteudo]').insertAdjacentHTML(
        'beforebegin',
        '<button type="button" data-admin-abrir></button>'
      );
      T.iniciar();

      const conteudo = document.querySelector('[data-admin-conteudo]');
      const principal = document.querySelector('[data-admin-main]');

      expect(conteudo.style.marginLeft).toBe('260px');
      expect(principal.style.maxWidth).toBe('80rem');

      document.querySelector('[data-admin-abrir]').dispatchEvent(new window.Event('click', { bubbles: true }));

      expect(conteudo.style.marginLeft).toBe('0px');
      expect(principal.style.maxWidth).toBe('none');

      document.querySelector('[data-admin-abrir]').dispatchEvent(new window.Event('click', { bubbles: true }));

      expect(conteudo.style.marginLeft).toBe('260px');
      expect(principal.style.maxWidth).toBe('80rem');
    });
  });

  describe('redimensionamento por arraste', () => {
    it('arrastar altera a largura da barra e do conteúdo', () => {
      montarShell();
      T.iniciar();

      const sidebar = document.querySelector('[data-admin-sidebar]');
      Object.defineProperty(sidebar, 'offsetWidth', { value: 260, configurable: true });

      document.querySelector('[data-admin-resize]').dispatchEvent(
        new window.MouseEvent('mousedown', { bubbles: true, cancelable: true, clientX: 260 })
      );
      document.dispatchEvent(
        new window.MouseEvent('mousemove', { bubbles: true, cancelable: true, clientX: 320 })
      );

      expect(sidebar.style.width).toBe('320px');
      expect(document.querySelector('[data-admin-conteudo]').style.marginLeft).toBe('320px');
    });

    it('respeita o mínimo e o máximo declarados no shell', () => {
      montarShell();
      T.iniciar();

      const sidebar = document.querySelector('[data-admin-sidebar]');
      Object.defineProperty(sidebar, 'offsetWidth', { value: 260, configurable: true });
      const handle = document.querySelector('[data-admin-resize]');

      handle.dispatchEvent(new window.MouseEvent('mousedown', { bubbles: true, cancelable: true, clientX: 260 }));
      document.dispatchEvent(new window.MouseEvent('mousemove', { bubbles: true, cancelable: true, clientX: 20 }));
      expect(sidebar.style.width).toBe('220px');

      document.dispatchEvent(new window.MouseEvent('mousemove', { bubbles: true, cancelable: true, clientX: 2000 }));
      expect(sidebar.style.width).toBe('450px');
    });

    it('persiste a largura ao soltar o mouse', () => {
      montarShell();
      T.iniciar();

      const sidebar = document.querySelector('[data-admin-sidebar]');
      Object.defineProperty(sidebar, 'offsetWidth', { value: 340, configurable: true });

      document.querySelector('[data-admin-resize]').dispatchEvent(
        new window.MouseEvent('mousedown', { bubbles: true, cancelable: true, clientX: 260 })
      );
      document.dispatchEvent(new window.MouseEvent('mouseup', { bubbles: true }));

      expect(window.localStorage.getItem('gestor-menu-width')).toBe('340');
    });

    it('marca o body durante o arraste e limpa ao soltar', () => {
      // Sem a marca, o navegador seleciona o texto sob o cursor e o arraste "engasga".
      montarShell();
      T.iniciar();

      const handle = document.querySelector('[data-admin-resize]');

      handle.dispatchEvent(new window.MouseEvent('mousedown', { bubbles: true, cancelable: true, clientX: 260 }));
      expect(document.body.classList.contains('c2f-admin-redimensionando')).toBe(true);

      document.dispatchEvent(new window.MouseEvent('mouseup', { bubbles: true }));
      expect(document.body.classList.contains('c2f-admin-redimensionando')).toBe(false);
    });

    it('mover sem ter iniciado o arraste não altera nada', () => {
      montarShell();
      T.iniciar();

      const sidebar = document.querySelector('[data-admin-sidebar]');
      const antes = sidebar.style.width;

      document.dispatchEvent(new window.MouseEvent('mousemove', { bubbles: true, cancelable: true, clientX: 900 }));

      expect(sidebar.style.width).toBe(antes);
    });

    it('não redimensiona em mobile, onde a barra é overlay', () => {
      larguraDaTela(390);
      montarShell();
      T.iniciar();

      const sidebar = document.querySelector('[data-admin-sidebar]');
      const antes = sidebar.style.width;

      document.querySelector('[data-admin-resize]').dispatchEvent(
        new window.MouseEvent('mousedown', { bubbles: true, cancelable: true, clientX: 260 })
      );
      document.dispatchEvent(new window.MouseEvent('mousemove', { bubbles: true, cancelable: true, clientX: 400 }));

      expect(sidebar.style.width).toBe(antes);
    });

    it('duplo clique devolve a largura de fábrica', () => {
      montarShell();
      T.iniciar();

      const sidebar = document.querySelector('[data-admin-sidebar]');
      Object.defineProperty(sidebar, 'offsetWidth', { value: 260, configurable: true });

      const handle = document.querySelector('[data-admin-resize]');
      handle.dispatchEvent(new window.MouseEvent('mousedown', { bubbles: true, cancelable: true, clientX: 260 }));
      document.dispatchEvent(new window.MouseEvent('mousemove', { bubbles: true, cancelable: true, clientX: 400 }));
      document.dispatchEvent(new window.MouseEvent('mouseup', { bubbles: true }));

      handle.dispatchEvent(new window.Event('dblclick', { bubbles: true }));

      expect(sidebar.style.width).toBe('260px');
      expect(window.localStorage.getItem('gestor-menu-width')).toBe('260');
    });
  });

  describe('filtro de módulos', () => {
    it('esconde o que não casa com o termo', () => {
      montarShell();
      T.iniciar();

      filtrar('pag');

      expect(itensVisiveis().map((el) => el.textContent.trim())).toEqual(['Páginas']);
    });

    it('ignora acento e caixa', () => {
      // Regressão do BATCH-103: `indexOf` cru falhava no segundo caractere acentuado.
      montarShell();
      T.iniciar();

      filtrar('PAGINAS');
      expect(itensVisiveis().map((el) => el.textContent.trim())).toEqual(['Páginas']);

      filtrar('usuarios');
      expect(itensVisiveis().map((el) => el.textContent.trim())).toEqual(['Usuários']);
    });

    it('esconde o grupo inteiro quando ele fica sem itens', () => {
      // Título de categoria sozinho na tela parece grupo vazio, não resultado filtrado.
      montarShell();
      T.iniciar();

      filtrar('usuarios');

      const grupos = Array.from(document.querySelectorAll('[data-menu-grupo]'));
      expect(grupos.filter((g) => !g.classList.contains('hidden')).length).toBe(1);
    });

    it('avisa quando nada é encontrado e some com o aviso ao limpar', () => {
      montarShell();
      T.iniciar();

      const vazio = document.querySelector('[data-menu-vazio]');

      filtrar('zzzzz');
      expect(vazio.classList.contains('hidden')).toBe(false);
      expect(itensVisiveis().length).toBe(0);

      filtrar('');
      expect(vazio.classList.contains('hidden')).toBe(true);
      expect(itensVisiveis().length).toBe(4);
    });

    it('Esc limpa o filtro', () => {
      montarShell();
      T.iniciar();

      filtrar('usuarios');
      const campo = document.getElementById('gestor-menu-filtro');
      campo.dispatchEvent(new window.KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));

      expect(campo.value).toBe('');
      expect(itensVisiveis().length).toBe(4);
    });

    it('seta para baixo entra na lista e percorre só os visíveis', () => {
      montarShell();
      T.iniciar();

      filtrar('pa');
      const campo = document.getElementById('gestor-menu-filtro');
      campo.dispatchEvent(new window.KeyboardEvent('keydown', { key: 'ArrowDown', bubbles: true }));

      expect(document.activeElement.textContent.trim()).toBe('Páginas');
    });

    it('seta para cima no primeiro item devolve o foco ao campo', () => {
      montarShell();
      T.iniciar();

      const campo = document.getElementById('gestor-menu-filtro');
      campo.dispatchEvent(new window.KeyboardEvent('keydown', { key: 'ArrowDown', bubbles: true }));
      document.activeElement.dispatchEvent(new window.KeyboardEvent('keydown', { key: 'ArrowUp', bubbles: true }));

      expect(document.activeElement).toBe(campo);
    });

    it('seta para baixo no último item não cria ciclo', () => {
      montarShell();
      T.iniciar();

      filtrar('usuarios');
      const campo = document.getElementById('gestor-menu-filtro');
      campo.dispatchEvent(new window.KeyboardEvent('keydown', { key: 'ArrowDown', bubbles: true }));

      const ultimo = document.activeElement;
      ultimo.dispatchEvent(new window.KeyboardEvent('keydown', { key: 'ArrowDown', bubbles: true }));

      expect(document.activeElement).toBe(ultimo);
    });
  });

  describe('alternância de visibilidade dos botões abrir/fechar (req-125 F3)', () => {
    it('menu aberto esconde o botão abrir e mostra o botão fechar', () => {
      montarShell();
      T.iniciar();

      const btnAbrir = document.querySelector('[data-admin-abrir]');
      const btnFechar = document.querySelector('[data-admin-fechar]');

      expect(btnAbrir.classList.contains('hidden')).toBe(true);
      expect(btnFechar.classList.contains('hidden')).toBe(false);
    });

    // A classe `hidden` sozinha NÃO esconde estes botões: ambos são `inline-flex`, e no bundle do
    // layout `.inline-flex` é emitida depois de `.hidden` — mesma especificidade, mesma camada,
    // ganha a última. Quem realmente apaga o botão é o atributo booleano `hidden`, servido pelo
    // preflight como `display:none!important`. Se um dia a classe voltar a ser o único mecanismo, é
    // aqui que o teste avisa.
    it('esconde pelo atributo hidden, não só pela classe', () => {
      montarShell();
      T.iniciar();

      const btnAbrir = document.querySelector('[data-admin-abrir]');
      const btnFechar = document.querySelector('[data-admin-fechar]');

      expect(btnAbrir.hasAttribute('hidden')).toBe(true);
      expect(btnFechar.hasAttribute('hidden')).toBe(false);

      btnFechar.dispatchEvent(new window.Event('click', { bubbles: true }));

      expect(btnAbrir.hasAttribute('hidden')).toBe(false);
      expect(btnFechar.hasAttribute('hidden')).toBe(true);
    });

    // O botão nasce com `lg:hidden` para não piscar ao lado do "fechar" na primeira pintura do
    // desktop. A utility mora numa media query emitida depois de `.inline-flex`, então ela venceria
    // o runtime: sem removê-la no boot, recolher o menu no desktop deixaria os DOIS botões sumidos.
    it('libera a utility lg:hidden do botão abrir no boot', () => {
      montarShell();
      document.querySelector('[data-admin-abrir]').classList.add('lg:hidden');

      T.iniciar();

      expect(document.querySelector('[data-admin-abrir]').classList.contains('lg:hidden')).toBe(false);
    });

    it('menu fechado mostra o botão abrir e esconde o botão fechar', () => {
      montarShell();
      T.iniciar();

      const btnAbrir = document.querySelector('[data-admin-abrir]');
      const btnFechar = document.querySelector('[data-admin-fechar]');

      btnFechar.dispatchEvent(new window.Event('click', { bubbles: true }));

      expect(btnAbrir.classList.contains('hidden')).toBe(false);
      expect(btnFechar.classList.contains('hidden')).toBe(true);
    });

    it('no mobile nasce fechado com botão abrir visível e fechar escondido', () => {
      larguraDaTela(390);
      montarShell();
      T.iniciar();

      const btnAbrir = document.querySelector('[data-admin-abrir]');
      const btnFechar = document.querySelector('[data-admin-fechar]');

      expect(btnAbrir.classList.contains('hidden')).toBe(false);
      expect(btnFechar.classList.contains('hidden')).toBe(true);

      // Clicar em abrir alterna o estado
      btnAbrir.dispatchEvent(new window.Event('click', { bubbles: true }));

      expect(btnAbrir.classList.contains('hidden')).toBe(true);
      expect(btnFechar.classList.contains('hidden')).toBe(false);
    });
  });

  describe('eliminação de warnings do Lucide (req-125 F4)', () => {
    it('remove data-lucide de elementos com valores compostos Fomantic antes de criar ícones', () => {
      document.body.innerHTML = `
        <div id="c2f-admin-shell">
          <aside data-admin-sidebar class="lg:translate-x-0">
            <i id="icon-valido" data-lucide="box" class="box icon"></i>
            <i id="icon-composto" data-lucide="comments outline" class="comments outline icon"></i>
            <i id="icon-vazio" data-lucide="" class="icon"></i>
          </aside>
          <div data-admin-conteudo></div>
        </div>
      `;

      let chamadaCreateIcons = false;
      window.lucide = {
        createIcons: () => {
          chamadaCreateIcons = true;
        },
      };

      T.iniciar();

      expect(chamadaCreateIcons).toBe(true);
      expect(document.getElementById('icon-valido').getAttribute('data-lucide')).toBe('box');
      expect(document.getElementById('icon-composto').hasAttribute('data-lucide')).toBe(false);
      expect(document.getElementById('icon-vazio').hasAttribute('data-lucide')).toBe(false);
    });
  });

  describe('menu recolhido fora do teclado (REQ-445)', () => {
    const sidebar = () => document.querySelector('[data-admin-sidebar]');
    const abrir = () => document.querySelector('[data-admin-abrir]');
    const fechar = () => document.querySelector('[data-admin-fechar]');
    const tecla = (alvo, key) => { const ev = new window.KeyboardEvent('keydown', { key, bubbles: true, cancelable: true }); alvo.dispatchEvent(ev); return ev; };

    /** Mouse e toque são eventos confiáveis; `.click()` chamado por código não é. */
    const clicarComoPessoa = (alvo) => { const ev = new window.MouseEvent('click', { bubbles: true, cancelable: true }); Object.defineProperty(ev, 'isTrusted', { value: true }); alvo.dispatchEvent(ev); };

    it('sem JavaScript a marcação não é inerte', () => {
      montarShell();
      expect(sidebar().hasAttribute('inert')).toBe(false);
    });

    it.each([['celular', 390, null, true], ['desktop', 1440, null, false], ['desktop recolhido na visita anterior', 1440, 'true', true]])('estado inicial: %s', (_nome, largura, salvo, inerte) => {
      if (salvo) window.localStorage.setItem('gestor-menu-closed', salvo);
      larguraDaTela(largura);
      montarShell();
      const antes = document.activeElement;
      T.iniciar();
      expect(sidebar().hasAttribute('inert')).toBe(inerte);
      expect(sidebar().classList.contains('-translate-x-full')).toBe(inerte);
      expect(document.activeElement, 'a carga não rouba o foco').toBe(antes);
    });

    it.each([390, 1440])('abrir leva o foco ao botão de fechar e fechar o devolve (%i px)', (largura) => {
      larguraDaTela(largura);
      window.localStorage.setItem('gestor-menu-closed', 'true');
      montarShell();
      T.iniciar();
      // Sem foco prévio no botão: é assim no toque e no Safari, que não foca botão ao clicar.
      expect(document.activeElement).toBe(document.body);
      clicarComoPessoa(abrir());
      expect(sidebar().hasAttribute('inert')).toBe(false);
      expect(document.activeElement).toBe(fechar());
      clicarComoPessoa(fechar());
      expect(sidebar().hasAttribute('inert')).toBe(true);
      expect(document.activeElement).toBe(abrir());
    });

    it('clicar no fundo do menu fecha e devolve o foco', () => {
      larguraDaTela(390);
      montarShell();
      T.iniciar();
      clicarComoPessoa(abrir());
      clicarComoPessoa(document.querySelector('[data-admin-overlay]'));
      expect(sidebar().hasAttribute('inert')).toBe(true);
      expect(document.activeElement).toBe(abrir());
    });

    it('clique por código abre e fecha sem tirar o foco de onde está', () => {
      montarShell();
      document.body.insertAdjacentHTML('beforeend', '<button id="fora"></button>');
      const fora = document.getElementById('fora');
      T.iniciar();
      fora.focus();
      for (const botao of [fechar, abrir]) {
        botao().click();
        expect(document.activeElement).toBe(fora);
      }
      expect(sidebar().hasAttribute('inert')).toBe(false);
    });

    it('clique por código com o foco no menu leva o foco junto, mas só se o documento estiver em foco', () => {
      montarShell();
      T.iniciar();
      const emFoco = vi.spyOn(document, 'hasFocus').mockReturnValue(false);
      const naAbertura = vi.spyOn(abrir(), 'focus');
      sidebar().querySelector('a').focus();
      fechar().click();
      expect(naAbertura, 'quadro em segundo plano não puxa o foco da janela').not.toHaveBeenCalled();
      emFoco.mockReturnValue(true);
      abrir().focus();
      abrir().click();
      expect(document.activeElement).toBe(fechar());
      sidebar().querySelector('a').focus();
      fechar().click();
      expect(document.activeElement).toBe(abrir());
      emFoco.mockRestore();
    });

    it('cruzar o ponto de quebra nunca deixa inerte um menu à vista', () => {
      montarShell();
      T.iniciar();
      const conferir = (largura) => { larguraDaTela(largura); window.dispatchEvent(new window.Event('resize')); expect(sidebar().hasAttribute('inert'), String(largura)).toBe(sidebar().classList.contains('-translate-x-full')); };
      for (const largura of [390, 1440]) conferir(largura);
      expect(sidebar().hasAttribute('inert')).toBe(false);
      fechar().click();
      for (const largura of [390, 1440]) conferir(largura);
      expect(sidebar().hasAttribute('inert')).toBe(true);
    });

    it('Esc fecha no celular e devolve o foco; no desktop não fecha', () => {
      larguraDaTela(390);
      montarShell();
      T.iniciar();
      abrir().click();
      fechar().focus();
      tecla(fechar(), 'Escape');
      expect(sidebar().classList.contains('-translate-x-full')).toBe(true);
      expect(document.activeElement).toBe(abrir());
      larguraDaTela(1440);
      abrir().click();
      tecla(fechar(), 'Escape');
      expect(sidebar().classList.contains('-translate-x-full')).toBe(false);
    });

    it('Esc é de quem está por cima: busca com texto, diálogo ou painel do topo', () => {
      larguraDaTela(390);
      montarShell();
      T.iniciar();
      abrir().click();
      const aberto = () => !sidebar().classList.contains('-translate-x-full');
      const filtro = document.getElementById('gestor-menu-filtro');
      filtrar('pag');
      tecla(filtro, 'Escape');
      expect([filtro.value, aberto()]).toEqual(['', true]);
      for (const html of ['<dialog open id="por-cima"></dialog>', '<header data-admin-topbar id="por-cima"><button aria-expanded="true"></button></header>', '<div class="c2fc-overlay" id="por-cima"></div>']) {
        document.body.insertAdjacentHTML('beforeend', html);
        tecla(document.body, 'Escape');
        expect(aberto(), html).toBe(true);
        document.getElementById('por-cima').remove();
      }
      tecla(filtro, 'Escape');
      expect(aberto()).toBe(false);
    });

    it.each([['oculto por classe', '<div class="c2fc-overlay c2fc-oculto"></div>'], ['saindo', '<div class="c2fc-overlay c2fc-overlay-saindo"></div>'], ['com hidden', '<div class="c2fc-overlay" hidden></div>']])('fundo de diálogo %s não segura o Esc', (_nome, html) => {
      larguraDaTela(390);
      montarShell();
      T.iniciar();
      abrir().click();
      document.body.insertAdjacentHTML('beforeend', html);
      tecla(document.body, 'Escape');
      expect(sidebar().classList.contains('-translate-x-full')).toBe(true);
    });
  });

  it('fora do layout Tailwind o runtime não faz nada', () => {
    // A página do layout legado tem `.menuComputerCont`, não `#c2f-admin-shell`.
    document.body.innerHTML = '<div class="menuComputerCont"></div>';
    expect(() => T.iniciar()).not.toThrow();
  });
});

