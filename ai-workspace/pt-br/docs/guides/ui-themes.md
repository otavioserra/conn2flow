---
title: "Temas do painel e galeria da UI 3.0"
description: "Como usar os tokens de aparência, criar um tema de projeto, migrar uma tela, conferir o resultado na galeria e levar temas ao site público."
section: guides
order: 85
sources:
  - gestor/assets/interface/controles.css
  - gestor/resources/themes/classic/classic.css
  - gestor/resources/themes/light/light.css
  - gestor/resources/themes/dark/dark.css
  - gestor/bibliotecas/aparencias.php
  - gestor/bibliotecas/usuario-preferencias.php
  - gestor/assets/global/acesso-aparencia.css
  - gestor/assets/global/acesso-aparencia.js
  - cli/scripts/ui_inventario.py
  - gestor/assets/interface/html-editor.js
  - gestor/assets/global/global.js
  - gestor/assets/interface/pdf-viewer.js
  - gestor/gestor.php
  - gestor/modulos/admin-environment/admin-environment.php
verified_at: 3cc0f37b6
---

# Temas do painel e galeria da UI 3.0

O painel tem quatro temas, **Original**, **Clássico**, **Claro** e **Escuro**, e um projeto pode trazer o seu. O Original e o Claro usam a mesma família de azul; no Claro o menu lateral também é claro e os contornos são mais fortes. O Clássico lembra o painel antigo. O Escuro tem fundo escuro e texto claro, na mesma família de azul; ao imprimir, a página sai clara. O tema troca o valor de variáveis CSS `--c2fc-*`. Uma tela que usa essas variáveis acompanha qualquer tema; uma tela com cor fixa, não.

As páginas públicas têm um tema próprio, separado do painel: veja [Temas do site](#temas-do-site). Os dois padrões, e onde cada recurso está ligado, se escolhem na aba **Temas** de `/admin-environment/`.

O recurso é ligado por `ADMIN_APPEARANCE_ENABLED=true` no `.env` do projeto e vem desligado. `ADMIN_APPEARANCE_DEFAULT` define o tema de quem ainda não escolheu.

Com a flag ligada, uma linha opcional em `variaveis` (módulo `_sistema`, grupo `aparencias`, id `configuracao`) ajusta a instalação sem mexer no `.env`. O valor é um JSON: `{"padrao": "dark", "ativa": null}`. `padrao` escolhe o tema de quem ainda não escolheu e vem antes de `ADMIN_APPEARANCE_DEFAULT`; `"ativa": false` desliga os temas no painel e na barra do site. Vale para quem está autenticado, uma leitura por página; visitante não gera consulta. Com `ADMIN_APPEARANCE_ENABLED=false`, nada disso é lido: a configuração nunca liga o recurso.

### Se um tema deixar o painel ilegível

Entre no painel e acrescente `?aparencia-emergencia=1` ao endereço. A página abre no Original só naquela vez, sem mudar a sua escolha. Para trocar de vez, abra `/perfil-usuario/?aparencia-emergencia=1`, vá em **Personalizações** e use **Restaurar original**, ou escolha outro tema no menu da conta. Depois de gravar, o parâmetro sai do endereço; ao trocar de idioma, também. Janelas internas (iframe) da página continuam com o tema escolhido.

### Aparência nas telas de acesso

Com `ACCESS_APPEARANCE_ENABLED=true` no `.env`, além de `ADMIN_APPEARANCE_ENABLED=true`, as telas públicas de acesso (login, cadastro, recuperação e redefinição de senha, segundo fator) ganham no cabeçalho um seletor com **Claro**, **Escuro** e **Original**. Vem desligado. Com qualquer uma das duas em `false`, essas telas saem iguais às de sempre, sem consulta a mais.

- Vale para toda página com o layout `layout-pagina-sem-permissao-tailwind`. Uma cópia do layout feita por um projeto só ganha o seletor se trouxer o trecho entre `<!-- aparencia-acesso < -->` e `<!-- aparencia-acesso > -->`.
- A escolha fica no navegador por um ano, no cookie `_C2FCAP_…`, com `original`, `light` ou `dark` e nada mais. Quem não escolheu vê o Original.
- A escolha do visitante e a preferência da conta não se misturam: sair não leva o tema da conta para a tela de login, e entrar não muda a conta.
- `"ativa": false` na configuração da instalação também tira o seletor. Temas de projeto não entram nele.
- No Escuro, o logo do projeto ganha um fundo claro e o logo padrão do Core, não. O servidor decide e marca a imagem com `data-c2f-logo="@[[pagina#logo-origem]]@"`; uma cópia do layout sem esse atributo decide pelo endereço. Um logo do Core de versão antiga que tenha ficado na instalação é tratado como do projeto.
- A resposta leva `Vary: Cookie` e, se a página não definiu outro, `Cache-Control: private, no-cache`. Se houver um cache próprio na frente do site, deixe essas telas fora dele.

## Preferências de acessibilidade

Em **Personalizações**, no perfil, cada usuário escolhe a escala do texto (100%, 112% ou 125%) e liga o contraste elevado. As duas valem sobre qualquer tema, mesmo com os temas desligados, e só nas páginas do painel, inclusive em iframe. As regras ficam no fim de `controles.css`.

O servidor põe `data-c2f-escala-texto="112"` (ou `"125"`) e `data-c2f-contraste="alto"` no `<html>`, só quando a escolha difere do padrão.

- **Escala:** a raiz cresce, então tamanho em `rem` já acompanha. Quem escreve em px usa a variável `--c2fc-escala`: `font-size: calc(13px * var(--c2fc-escala, 1))`. Um projeto que redefine `--c2fc-texto-*` em px precisa multiplicar do mesmo jeito. Em `rem`, não use a variável, para não crescer duas vezes.
- **Contraste:** `--c2fc-tx-*`, `--c2fc-borda-*` e `--c2fc-campo-borda` são refeitos a partir de `--c2fc-tx-forte` e `--c2fc-superficie` (sem `color-mix()`, ficam no próprio `tx-forte`). Também mudam o foco e o menu lateral. Essas regras vencem as de um tema de projeto. Com um tema ativo, a cor de ação não muda; no Original, ela escurece um tom.

## Abra a galeria

A galeria mostra os componentes reais do Core em qualquer tema e idioma, um ao lado do outro. É uma ferramenta de desenvolvimento em `tests/Fixtures/req388/`, fora do pacote do produto, e não precisa de banco. Na raiz do repositório, com PHP 8.4 ou mais novo, Node e `npm ci` feito:

```bash
php -S localhost:8388 tests/Fixtures/req388/galeria.php
```

Abra `http://localhost:8388/`. A primeira abertura compila o Tailwind e leva alguns segundos. Encerre com Ctrl+C.

- **Tema** troca só a amostra e não grava nada. **Idioma** recarrega só a amostra.
- **Comparar duas amostras** abre a segunda. O endereço guarda o estado: `/?a=original.pt-br.controles&b=classic.en.controles` (tema, idioma e aba de cada amostra). Os identificadores são `original`, `classic`, `light` e `dark`.
- Para ver a amostra em tela inteira: `/_galeria/amostra?idioma=pt-br&tema=classic&tab=listas`.
- Editou um componente, `controles.css` ou um tema? Recarregue a página. Se um arquivo do Core sumir, a galeria para e diz qual.

O teste sobe o próprio servidor. Com `C2F_GALERIA_CAPTURAS`, grava também o contraste medido e as imagens dos temas em 1440 px, 393 px e zoom de 200%, numa pasta que já exista:

```bash
npx playwright test tests/E2E/req388-galeria.spec.js
C2F_GALERIA_CAPTURAS=pasta npx playwright test tests/E2E/req388-galeria.spec.js
```

## Escolha o token pelo papel

Escolha pelo uso, não pela cor parecida. Nomes como `slate-100` são cores do Tailwind.

### Fundo e superfícies

| Token | Uso | Original | Clássico | Claro | Escuro |
| --- | --- | --- | --- | --- | --- |
| `--c2fc-fundo` | Fundo da área de conteúdo | `slate-100` | `#f4f5fa` | `#f6f8fb` | `#0b1120` |
| `--c2fc-superficie` | Cartão, tabela, diálogo | `#fff` | `#ffffff` | `#ffffff` | `#151e30` |
| `--c2fc-superficie-2` | Cabeçalho de tabela, faixa de cartão | `#f8fafc` | `#f8f9fa` | `#f4f7fa` | `#1b263a` |
| `--c2fc-superficie-3` | Hover neutro, campo desabilitado | `#f1f5f9` | `#eef1f4` | `#eaeff5` | `#24314a` |
| `--c2fc-selecao` | Linha ou item selecionado | `#f0f9ff` | `#e8f4fd` | `#e0f2fe` | `#12344c` |
| `--c2fc-sobreposicao` | Cor atrás dos diálogos | `#0f172a` | `#152740` | `#0f172a` | `#020617` |

### Texto

| Token | Uso | Original | Clássico | Claro | Escuro |
| --- | --- | --- | --- | --- | --- |
| `--c2fc-tx-forte` | Títulos | `#0f172a` | `#2c3e50` | `#0f172a` | `#f1f5f9` |
| `--c2fc-tx` | Texto principal | `#1e293b` | `#2c3e50` | `#1e293b` | `#e2e8f0` |
| `--c2fc-tx-medio` | Rótulos | `#334155` | `#34495e` | `#334155` | `#cbd5e1` |
| `--c2fc-tx-2` | Texto secundário | `#475569` | `#5f6b6c` | `#475569` | `#b6c2d3` |
| `--c2fc-tx-3` | Ajuda e metadados | `#64748b` | `#5f6b6c` | `#546278` | `#a6b3c7` |
| `--c2fc-tx-4` | Placeholder e ícone discreto | `#94a3b8` | `#616e6f` | `#5b697f` | `#9aa8bd` |

### Bordas, campos e foco

| Token | Uso | Original | Clássico | Claro | Escuro |
| --- | --- | --- | --- | --- | --- |
| `--c2fc-borda-suave` | Divisória interna | `#f1f5f9` | `#e9ecef` | `#e6ebf2` | `#222e45` |
| `--c2fc-borda-base` | Contorno de cartão e tabela | `#e2e8f0` | `#dee2e6` | `#d3dce7` | `#31405b` |
| `--c2fc-borda-forte` | Contorno de botão secundário | `#cbd5e1` | `#7d8a96` | `#76869c` | `#7586a1` |
| `--c2fc-borda-hover` | Contorno no hover | `#94a3b8` | `#5f6b6c` | `#475569` | `#9aa8bd` |
| `--c2fc-campo-bg` | Fundo do campo | `#fff` | `#ffffff` | `#ffffff` | `#0f1728` |
| `--c2fc-campo-borda` | Contorno do campo | `#cbd5e1` | `#7d8a96` | `#76869c` | `#7586a1` |
| `--c2fc-foco` | Contorno de foco | `sky-600` | `#1565a8` | `#0369a1` | `#7dd3fc` |

### Ação

| Token | Uso | Original | Clássico | Claro | Escuro |
| --- | --- | --- | --- | --- | --- |
| `--c2fc-acao` | Botão primário, aba ativa, chave ligada | `#0284c7` | `#1565a8` | `#0369a1` | `#38bdf8` |
| `--c2fc-acao-escuro` | Hover da ação e links | `#0369a1` | `#114f85` | `#075985` | `#7dd3fc` |
| `--c2fc-acao-texto` | Texto de ação sobre fundo claro | `#075985` | `#114f85` | `#075985` | `#bae6fd` |
| `--c2fc-acao-claro` | Fundo leve de ação | `#f0f9ff` | `#eef6fc` | `#f0f9ff` | `#112c42` |
| `--c2fc-acao-suave` | Fundo de ficha e destaque | `#e0f2fe` | `#e8f4fd` | `#e0f2fe` | `#143a55` |
| `--c2fc-acao-borda` | Borda leve de ação | `#bae6fd` | `#a9cdea` | `#bae6fd` | `#1c4c6c` |
| `--c2fc-acao-realce` | Contorno de ficha no hover | `#7dd3fc` | `#2185d0` | `#0ea5e9` | `#38bdf8` |
| `--c2fc-acao-foco` | Borda do campo em foco | `#0ea5e9` | `#1678c2` | `#0a3a58` | `#7dd3fc` |
| `--c2fc-acao-anel` | Anel em volta do campo em foco | `rgba(14, 165, 233, .25)` | `rgba(33, 133, 208, .3)` | `rgba(3, 105, 161, .7)` | `rgba(56, 189, 248, .35)` |

### Sombra e raio

| Token | Uso | Original | Clássico | Claro | Escuro |
| --- | --- | --- | --- | --- | --- |
| `--c2fc-sombra-1` | Cartão | `0 1px 2px rgba(15,23,42,.05)` | `0 1px 3px rgba(0, 0, 0, .1)` | `0 1px 3px rgba(15, 23, 42, .08)` | `0 1px 2px rgba(0, 0, 0, .4)` |
| `--c2fc-sombra-2` | Diálogo e lista aberta | `0 20px 25px -5px rgba(0,0,0,.2)` | `0 8px 25px rgba(21, 39, 64, .3)` | `0 20px 25px -5px rgba(15, 23, 42, .22)` | `0 0 0 1px #31405b, 0 20px 25px -5px rgba(0, 0, 0, .6)` |
| `--c2fc-raio-sm` | Ficha e controle pequeno | `6px` | `4px` | `6px` | `6px` |
| `--c2fc-raio-md` | Botão e campo | `8px` | `4px` | `8px` | `8px` |
| `--c2fc-raio-lg` | Cartão | `12px` | `8px` | `12px` | `12px` |

### Menu lateral

| Token | Uso | Original | Clássico | Claro | Escuro |
| --- | --- | --- | --- | --- | --- |
| `--c2fc-lateral` | Fundo | `slate-900` | `#ffffff` | `#e8eef5` | `#0f1727` |
| `--c2fc-lateral-texto` | Texto | `slate-100` | `#2c3e50` | `#1e293b` | `#e2e8f0` |
| `--c2fc-lateral-texto-2` | Item do menu | `slate-300` | `#2c3e50` | `#334155` | `#cbd5e1` |
| `--c2fc-lateral-texto-forte` | Item no hover | `white` | `#114f85` | `#0f172a` | `#ffffff` |
| `--c2fc-lateral-titulo` | Título de grupo | `#94a3b8` | `#5f6b6c` | `#4d5b70` | `#9aa8bd` |
| `--c2fc-lateral-ativo` | Fundo do item ativo | `slate-800` | `#e8f4fd` | `#ffffff` | `#12344c` |
| `--c2fc-lateral-ativo-texto` | Texto do item ativo | `#38bdf8` | `#1565a8` | `#075985` | `#7dd3fc` |
| `--c2fc-lateral-hover` | Fundo no hover | `slate-800` | `#eef1f4` | `#d9e3ee` | `#1f2b42` |
| `--c2fc-lateral-borda` | Divisórias | `slate-800` | `#dee2e6` | `#cbd7e4` | `#2a3850` |
| `--c2fc-lateral-controle` | Botões do cabeçalho | `slate-800` | `#dee2e6` | `#d9e3ee` | `#24314a` |
| `--c2fc-lateral-controle-hover` | Botões no hover | `slate-700` | `#ced4da` | `#c7d4e2` | `#31405b` |
| `--c2fc-lateral-versao` | Selo da versão | `slate-800` | `#1565a8` | `#075985` | `#24314a` |
| `--c2fc-lateral-versao-texto` | Texto do selo | `slate-300` | `#ffffff` | `#ffffff` | `#cbd5e1` |
| `--c2fc-lateral-alca` | Alça de largura | `slate-700` | `#7d8a96` | `#6b7b92` | `#7586a1` |
| `--c2fc-lateral-rolagem` | Barra de rolagem | `#334155` | `#7d8a96` | `#6b7b92` | `#7586a1` |

### Papéis opcionais

Um tema pode omitir estes; quem os omite continua como antes.

| Token | Uso | Sem ele |
| --- | --- | --- |
| `--c2fc-acao-sobre` | Texto e ícone sobre `--c2fc-acao` e `--c2fc-acao-escuro`. Declare uma cor escura quando a ação for clara (4,5:1 sobre as duas). O Escuro usa `#082032` | Branco |
| `--c2fc-lateral-foco` | Contorno de foco dentro do menu lateral. Declare quando a lateral for escura e o conteúdo, claro (3:1 sobre `--c2fc-lateral`, `-hover`, `-ativo` e `-controle`). No Firefox, onde o contorno é o automático do navegador, a cor não muda | Anel de foco do navegador. No Claro, os itens do menu (`data-menu-item`) usam `--c2fc-foco`; no Escuro, regra do tema contorna com `--c2fc-foco` |
| `--c2fc-fonte-painel` | Fonte da casca do painel: menu lateral, barra do topo e conteúdo sem fonte própria. Vale também para o `<body>` (avisos, balões e diálogos), com e sem a barra do site | A lista de fontes do sistema, mesmo em projeto que troca a fonte do Tailwind |
| `--c2fc-fonte-titulo` | Fonte de `.c2fc-titulo-pagina` e `.c2fc-titulo-secao` | `--c2fc-fonte-sans` |

Para trocar a fonte do painel inteiro, defina `--c2fc-fonte-painel` e `--c2fc-fonte-sans` com o mesmo valor: a segunda é a dos componentes `c2fc-*`.

Erro, sucesso, aviso, informação e a paleta `.c2fc-cor-*` têm significado próprio e não seguem os tokens. O Escuro traz, na própria folha, versões escuras dessas cores; um tema de projeto só as recebe se declarar o Escuro como base ([Herde as regras de um tema do Core](#herde-as-regras-de-um-tema-do-core)). A exceção na paleta são `.c2fc-cor-grey` e `.c2fc-cor-black`: são neutros e seguem os papéis de texto, borda e superfície. `--c2fc-pg-*` e `--c2fc-acao-painel*` são internos: um tema nunca os define.

## Escreva a classe Tailwind

```html
<!-- Certo: segue o tema -->
<div class="border border-[var(--c2fc-borda-base)] bg-[var(--c2fc-superficie)] text-[var(--c2fc-tx)]">

<!-- Errado: fica igual em qualquer tema -->
<div class="border border-slate-200 bg-white text-slate-800">

<!-- Errado: o Tailwind lê o arquivo como texto e não gera classe montada em pedaços -->
<div class="bg-[var(--c2fc-<?= $papel ?>)]">
```

Antes de escrever utilitárias, veja se já existe um controle pronto: `controles_botao()`, `controles_campo()`, `controles_select()` e as classes `.c2fc-botao`, `.c2fc-tabela` e `.c2fc-alerta` já seguem o tema.

## Crie um tema no projeto

Sem editar o Core, crie dois arquivos no projeto. `resources/themes/themes.json`:

```json
[{ "owner": "meu-projeto", "id": "marca", "name": "Minha marca", "contexts": "admin", "status": "A" }]
```

`resources/themes/marca/marca.css`:

```css
html[data-c2f-appearance="meu-projeto:marca"] {
    color-scheme: light;
    --c2fc-acao: #6b2a8a;
    --c2fc-acao-escuro: #4f1d68;
    --c2fc-acao-texto: #4f1d68;
    --c2fc-acao-claro: #faf5fc;
    --c2fc-acao-suave: #f3e8f9;
    --c2fc-acao-borda: #d3b5e2;
    --c2fc-acao-realce: #b07acb;
    --c2fc-acao-foco: #6b2a8a;
    --c2fc-acao-anel: rgba(107, 42, 138, .3);
    --c2fc-selecao: #f6effa;
    --c2fc-foco: #6b2a8a;
    --c2fc-acao-sobre: #ffffff;
    --c2fc-lateral-foco: #d3b5e2;
}
html[data-c2f-appearance="meu-projeto:marca"] .tema-meu-projeto--marca-selo { color: var(--c2fc-acao); }
```

- Toda regra começa por `html[data-c2f-appearance="<owner>:<id>"]`. Classe e animação próprias levam o prefixo `tema-<owner>--<id>-`; variável própria, `--tema-<owner>--<id>-`.
- `!important`, `*` como alvo, `@import` e arquivo externo são recusados, e um trecho recusado tira o tema inteiro do seletor. A exceção é a [fonte instalada no servidor](#use-uma-fonte-instalada-no-servidor).
- O que você não define vem do Original: troque a família `acao` inteira, com `selecao` e `foco`, ou sobram azuis. Se mudar um fundo, defina também os textos que aparecem sobre ele e confira o contraste: 4,5:1 para texto e 3:1 para contorno de controle.
- Cada tema tem no máximo 150 KB, somando o ajuste do idioma. Acima disso ele sai do seletor, com o motivo no log. Cuidado com fonte e imagem embutidas: a folha vai em todas as páginas do painel. A soma de todos também tem teto: veja [Limites de peso](#limites-de-peso).
- A miniatura do tema no perfil usa as cores que ele define.
- Nome ou ajuste por idioma: `resources/<idioma>/themes/`, com o mesmo `owner` e `id`.
- O tema chega ao painel pelo fluxo normal do projeto ([Atualize e publique um projeto](deploy-a-project.md)).

- Registro alterado na própria instalação (`user_modified = 1`) mantém nome, CSS e situação nas próximas publicações; o CSS novo do projeto fica guardado em `css_updated`.

A galeria lista os temas do Core. O do projeto você confere no painel local.

### Use uma fonte instalada no servidor

O arquivo `.woff2` fica no próprio servidor, em `dist/fonts/themes/<slug>/` da pasta pública ou em `contents/fonts/themes/<slug>/` do Gestor. Nos dois casos o endereço no CSS é o mesmo:

```css
@font-face {
    font-family: "tema-meu-projeto--marca-inter";
    src: url("/dist/fonts/themes/meu-projeto/inter-400.woff2") format("woff2");
    font-display: swap;
}
html[data-c2f-appearance="meu-projeto:marca"] {
    --c2fc-fonte-painel: "tema-meu-projeto--marca-inter", system-ui, sans-serif;
    --c2fc-fonte-sans: "tema-meu-projeto--marca-inter", system-ui, sans-serif;
}
```

- Só vale no `src` de `@font-face`, escrito exatamente assim: `<slug>` com minúsculas, números e hífen; arquivo com os mesmos e `_`; extensão `.woff2`. Endereço externo, `..`, `%`, `?` e `#` tiram o tema do seletor.
- Escreva sempre a partir de `/dist/`, mesmo com o Gestor numa subpasta: o servidor acrescenta a raiz ao montar a página.
- O arquivo do `dist` fica até um ano no cache do navegador. Ao trocar a fonte, use outro nome de arquivo.
- A publicação de assets não apaga nem altera essas fontes.

### Herde as regras de um tema do Core

Um tema de projeto só pode ter regras sobre as próprias classes, e o Escuro depende de muitas regras sobre os componentes do painel. Para recebê-las, declare a base na regra dos tokens:

```css
html[data-c2f-appearance="meu-projeto:noite"] {
    color-scheme: dark;
    --tema-meu-projeto--noite-base: dark;
    --c2fc-fundo: #101418;
}
```

- A base é `original`, `classic`, `light` ou `dark`. Sem a declaração, nada é herdado.
- Vêm as regras da base sobre componentes, e não os tokens: defina todos os que quiser diferentes do Original.
- Tema com base `dark`, ou com base declarada e `color-scheme: dark`, vale só na tela; a impressão sai clara.

## Ligue uma tela ao tema com um atributo

Uma tela escrita com utilitárias `slate`, `sky` e `bg-white` não precisa ser reescrita. Marque o elemento que envolve a tela:

```html
<main data-c2f-area-tema>…</main>
```

Com um tema ativo, essas utilitárias passam a ler os tokens, inclusive em `hover:`, `focus:`, classe posta por JS ou PHP e CSS já compilado do projeto. Com o Original, ou com o recurso desligado, nada muda. A adesão é por tela: não marque o layout nem `[data-admin-main]`, porque projetos têm telas próprias ali. Diálogo fora do elemento precisa do seu próprio atributo.

No Escuro, a tela que não aderiu continua clara, sobre um fundo claro, com o menu e a barra do topo escuros. Página dentro de iframe sem tema também fica clara. O logo do projeto não é recolorido: ganha um fundo claro.

| Na tela | Com tema ativo |
| --- | --- |
| `bg-white`, `slate`, `rounded-md` a `rounded-2xl` | Superfície, texto, borda e raio do tema. Borda de campo vira `--c2fc-campo-borda` |
| `sky` em botão, link e foco | Família `acao` |
| `bg-sky-50` ou `bg-sky-100` como fundo fixo | Informação: a cor só muda no Escuro |
| O mesmo fundo em `hover:` ou `data-[…]:`, com `border-sky-600`, `border-sky-700`, `aria-current`, `data-selected="true"`, ou com `aria-selected`, `aria-pressed` ou `aria-checked` em `true` | Seleção: segue o tema |
| `bg-slate-700` a `bg-slate-950` | Bloco escuro (log, código): as cores do Tailwind, para o texto claro continuar legível |
| `red`, `amber`, `emerald` e `rose` | Têm significado próprio e não seguem os tokens; o Escuro as escurece na própria folha |

- Item selecionado por JS só com `bg-sky-50` é lido como informação. Marque o estado com `aria-selected` ou `border-sky-600`.
- Prévia, conteúdo do autor, miniatura e editor de código dentro da área: `data-c2f-area-tema="nao"`. Dentro dele as utilitárias voltam às cores do Tailwind. O texto sem cor própria herda a da página, que segue o tema. No Escuro, a área ganha fundo branco e texto escuro quando o conteúdo não define os seus; qualquer classe ou CSS dele vence. Os controles `c2fc` ali dentro também ficam claros.
- A moldura das telas de ver (`interface-formulario-visualizacao-tailwind`) já traz o atributo, então o conteúdo de projeto que a usa também segue o tema ativo. Prévia de autor ali precisa de `data-c2f-area-tema="nao"`.
- `gray`, `blue`, `bg-white!`, cor em hexadecimal e CSS do módulo ficam de fora. Troque por token, como na próxima seção.
- **Cor fixa que já estava em tela do Core:** use `var(--c2fc-pg-t-borda, #ccc)`, com a cor antiga de reserva. Os nomes `--c2fc-pg-t-*` só existem com tema ativo, então nada muda no Original nem com o recurso desligado, mesmo em projeto que redefine os tokens públicos. São de uso interno e estão em `controles.css`.

Acrescente a tela à lista `TELAS` (ou `EDITORES`, se ela usa o formulário padrão de adicionar, clonar e editar) de `tests/Fixtures/req389/tela.php` e de `tests/E2E/req389-area-tema.spec.js`. O teste monta a tela sem banco, confere que o Original não mudou, aponta cor que o tema não alcançou e mede o contraste em todos os temas do Core menos o Original e num tema de projeto:

```bash
npx playwright test tests/E2E/req389-area-tema.spec.js
```

### Editor HTML, aviso de manutenção e leitor de PDF

Estes três desenham a própria interface por JS e também seguem o tema ativo. Não há nada a configurar.

- **Editor HTML:** os controles que ficam dentro da página em edição (barra flutuante, seletor de CSS, janelas) recebem os valores dos tokens no `style` dos contêineres do próprio editor. O `<html>`, o `<body>`, os estilos e os elementos do autor não recebem nada, e o HTML salvo não muda. A troca de tema vale com o editor aberto. Marcas de widget e de embed e a prévia mantêm as cores de sempre.
- **Aviso de manutenção:** o aviso que aparece por cima do painel durante uma atualização segue o tema. Numa janela do painel aberta com `?paginaIframe=sim`, segue o tema quando o layout que a tela teria fora do iframe o recebe; na barra do site e nos layouts sem tema, fica com as cores do Original. O site público e a página de manutenção em tela cheia também não mudam.
- **Leitor de PDF:** a moldura (barra, botões e fundo) segue o tema só dentro de `data-c2f-area-tema`. Com `data-c2f-area-tema="nao"`, no próprio leitor ou em volta dele, ela mantém as cores de sempre. As páginas do PDF e a caixa de erro nunca mudam; o link da caixa segue o tema, menos no Escuro, em que fica no azul de sempre porque a caixa é clara. Com tema ativo, os botões ganham contorno, e o foco do teclado aparece neles e na área das páginas. Em qualquer lugar, com ou sem tema, botões e área das páginas têm nome para leitor de tela, e a troca de página é anunciada.
- **Navegador sem `color-mix()`:** o fundo dos botões do leitor e o véu atrás do aviso de manutenção e das janelas do editor HTML usam uma cor fixa, em vez da mistura com a cor do tema. Nada fica transparente.

## Estilos criados por JavaScript ou PHP

Controle, aviso ou selo novo criado em JS ou PHP usa as classes `c2fc-*` ou os tokens `--c2fc-*`, sem cor literal. Código antigo que não mostra defeito visual fica como está e migra quando uma requisição funcional já tocar no trecho (regra do escoteiro).

## Migre uma tela

Quando o atributo não resolve, troque cor a cor:

1. Liste as cores fixas: `python cli/scripts/ui_inventario.py --modulo <modulo>`. A opção `--saida <pasta>` grava também a troca sugerida em `simulacao.diff`; revise, porque é sugestão.
2. Troque nos recursos `pt-br` e `en`. Para manter o Original idêntico, a troca usa o papel interno com a cor antiga de reserva: `border-slate-200` vira `border-[var(--c2fc-pg-borda-base,var(--color-slate-200))]`. Em tela nova, use o token público direto.
3. **Classe que o JS alterna:** mude o HTML e o JS juntos. Se o HTML perde `bg-slate-100` e o JS continua chamando `classList.toggle('bg-slate-100')`, o estado para de funcionar. O inventário marca esses casos como alternados por JS. Se der, use um atributo (`aria-selected`, `data-*`) e estilize por ele.
4. **Classe citada:** se JS, PHP ou outro componente usa uma classe que só este HTML fazia o Tailwind gerar, cite-a num comentário do HTML. Sem isso ela some do CSS compilado.
5. **Ponte:** projetos com CSS já compilado não conhecem as classes novas; `controles.css` as entrega entre os marcadores `c2f:ponte-utilities`. Depois de criar uma classe `*-[var(--c2fc-…)]` no Core, gere o bloco de novo (primeira linha) e confirme (segunda).
6. Suba a versão do recurso alterado e compare Original, Clássico, Claro e Escuro na galeria ou na tela, em 1440 e 393 px.

```bash
REQ373_GERAR_PONTE=1 npx vitest run tests/Unit/JS/req373-ponte-utilities.test.js
npx vitest run tests/Unit/JS/req373-ponte-utilities.test.js
```

## Quando a sentinela falhar

`Req388SentinelaCorTest` compara o repositório com `tests/Fixtures/req388/linha-de-base-cores.json` e falha se surgir cor literal nova. Para ver quais:

```bash
python cli/scripts/ui_inventario.py --sentinela --base tests/Fixtures/req388/linha-de-base-cores.json
```

- **A cor devia seguir o tema:** troque por um token. É o caso comum.
- **A cor é a reserva de um token**, como em `var(--c2fc-tx, #1e293b)`: não conta, desde que o token exista em `:root` no `controles.css`. Se acusou, confira o nome do token. A reserva de `--c2fc-pg-t-*` conta: ela é a cor que o Original mostra. Se é a cor de antes, renove a base.
- **A cor é mesmo fixa** (marca, conteúdo do autor, desenho): acrescente em `cli/scripts/ui_inventario.excecoes.json` o arquivo, a classificação e o `motivo`. Prefira limitar por `valor` ou `linha` a liberar o arquivo todo.
- **O arquivo mudou de nome ou a classificação mudou:** a chave da base é arquivo, classificação e valor. Confira a lista e renove a base.

Remover cor fixa nunca faz a sentinela falhar. Depois de uma migração, renove a base no mesmo commit, para a cor removida não poder voltar:

```bash
python cli/scripts/ui_inventario.py --gravar-base tests/Fixtures/req388/linha-de-base-cores.json
git diff --stat tests/Fixtures/req388/linha-de-base-cores.json
```

Só renove com a lista de cores novas vazia ou explicada na revisão.

## Temas do site

O tema do site muda as páginas públicas. Ele é separado do tema do painel, e os dois podem estar na mesma página: um administrador logado vê o site no tema do site e a barra do site no tema do painel, sem que um altere o outro.

| | Painel | Site público |
| --- | --- | --- |
| Contexto do tema (`contexts`) | `admin` | `site` |
| Variáveis CSS | `--c2fc-*` | `--c2fs-*` |
| Atributo no `<html>` | `data-c2f-appearance` | `data-c2f-site-theme` |
| Adesão | layout com `data-c2f-aparencias="1"` | layout com `data-c2f-site-tema="1"` |
| Flag no `.env` | `ADMIN_APPEARANCE_ENABLED` | `SITE_THEME_ENABLED` |
| Quem escolhe | cada usuário, com um padrão da instalação | só o padrão da instalação |

Um tema é de um contexto só. Com `"contexts": "admin,site"` ele é recusado nos dois, com registro no log.

### Faça o layout aderir

```html
<html lang="pt-br" data-c2f-site-tema="1">
```

Sem essa marca o layout não muda. Com ela, o recurso ligado e um tema em uso, o servidor põe `data-c2f-site-theme="<id>"` no `<html>` e só o CSS desse tema, num `<style data-c2f-css-role="site-theme">` depois de todo o CSS da página. Sem tema definido, ou com um que não vale, a página sai como o projeto a fez: sem atributo e sem folha.

A adesão sozinha não muda cores. Quem muda são as suas regras, ao ler `var(--c2fs-…)`.

### Variáveis do site

| Grupo | Variáveis `--c2fs-*` | Tipo |
| --- | --- | --- |
| Marca | `primaria`, `primaria-hover`, `primaria-sobre`, `secundaria`, `secundaria-hover`, `secundaria-sobre`, `acento` | cor |
| Superfícies | `fundo`, `secao-alt`, `superficie`, `superficie-elevada`, `borda`, `borda-forte` | cor |
| Cabeçalho e rodapé | `header-bg`, `header-tx`, `footer-bg`, `footer-tx` | cor |
| Textos | `tx-titulo`, `tx-corpo`, `tx-suave`, `link` | cor |
| Tipografia | `fonte-titulo`, `fonte-corpo` | fonte |
| Geometria | `raio-botao`, `raio-card`, `raio-input` | comprimento |
| Geometria | `largura-max` | largura |
| Geometria | `sombra-card`, `sombra-elevada` | sombra |

O nome completo leva o prefixo: `--c2fs-primaria`, `--c2fs-tx-titulo`. As terminadas em `-sobre` são a cor do texto em cima daquele fundo. A lista é fechada; `aparencia_site_tokens()` a devolve em PHP.

O Core não define valores para elas. Por isso escreva sempre com o valor atual de reserva, `var(--c2fs-x, <valor atual>)`: sem tema, ou com um tema que não define aquela variável, o resultado é o de hoje.

### Crie um tema de site

Como no painel, são dois arquivos no projeto. `resources/themes/themes.json`:

```json
[{ "owner": "meu-projeto", "id": "noturno", "name": "Noturno", "contexts": "site", "status": "A" }]
```

`resources/themes/noturno/noturno.css`:

```css
html[data-c2f-site-theme="meu-projeto:noturno"] {
    color-scheme: dark;
    --c2fs-fundo: #0b1120;
    --c2fs-secao-alt: #111a2b;
    --c2fs-superficie: #151e30;
    --c2fs-borda: #31405b;
    --c2fs-borda-forte: #7586a1;
    --c2fs-tx-titulo: #f1f5f9;
    --c2fs-tx-corpo: #e2e8f0;
    --c2fs-tx-suave: #a6b3c7;
    --c2fs-primaria: #38bdf8;
    --c2fs-primaria-hover: #7dd3fc;
    --c2fs-primaria-sobre: #082032;
    --c2fs-raio-card: 16px;
}
html[data-c2f-site-theme="meu-projeto:noturno"] .tema-meu-projeto--noturno-destaque { border-top: 4px solid var(--c2fs-primaria); }
```

Este exemplo é recusado, e um trecho recusado derruba o tema inteiro:

```css
/* recusado: variável do painel em tema do site */
html[data-c2f-site-theme="meu-projeto:noturno"] { --c2fc-acao: #38bdf8; }
/* recusado: regra sem o escopo do tema */
.hero { background: #000; }
/* recusado: o alvo é uma classe do projeto, sem o prefixo do tema */
html[data-c2f-site-theme="meu-projeto:noturno"] .hero { background: #000; }
/* recusado: propriedade comum na regra que só tem o escopo */
html[data-c2f-site-theme="meu-projeto:noturno"] { background: #000; }
/* recusado: variável fora da lista */
html[data-c2f-site-theme="meu-projeto:noturno"] { --c2fs-destaque: #000; }
/* recusado: !important e endereço externo */
html[data-c2f-site-theme="meu-projeto:noturno"] .tema-meu-projeto--noturno-selo { background: url("https://exemplo.test/a.png") !important; }
```

- Toda regra começa por `html[data-c2f-site-theme="<owner>:<id>"]`.
- A variável que o tema não define fica com a reserva da página. Um tema escuro precisa definir todos os fundos e textos que a página usa, inclusive o `-hover`, ou aparece texto claro sobre fundo claro.
- Na regra só de escopo valem as variáveis `--c2fs-*` da tabela, as próprias (`--tema-<owner>--<id>-*`) e `color-scheme`.
- Nas outras regras, o elemento-alvo precisa de uma classe `tema-<owner>--<id>-*`. O tema não estiliza as classes do projeto: quem as liga ao tema é o projeto, com `var()`.
- Valem as mesmas proibições do tema do painel: `!important`, `*` como alvo, `@import`, arquivo externo e `<`. Fonte instalada segue [as mesmas regras](#use-uma-fonte-instalada-no-servidor), com `--c2fs-fonte-titulo` e `--c2fs-fonte-corpo`.
- Um tema do site não cita outras variáveis `--c2f…`, como as do painel, e um tema do painel não cita `--c2fs-*`.
- Não há herança de base (`original`, `dark`) nem tema Original: "sem tema" é o visual do projeto.
- O Core não mede contraste. Confira 4,5:1 entre cada texto e o fundo onde ele aparece.
- Nome ou ajuste por idioma ficam em `resources/<idioma>/themes/`; o tema precisa da linha base em `themes.json`. A publicação é a normal do projeto.

### Use as variáveis nas páginas

Os exemplos assumem que o valor à direita de cada variável é o que o projeto já usa.

```html
<!-- Hero -->
<section class="bg-[var(--c2fs-secao-alt,#f8fafc)] py-16">
    <div class="mx-auto max-w-[var(--c2fs-largura-max,72rem)] px-4">
        <h1 class="text-[color:var(--c2fs-tx-titulo,#0f172a)] [font-family:var(--c2fs-fonte-titulo,inherit)]">Título</h1>
        <p class="text-[color:var(--c2fs-tx-corpo,#334155)]">Texto de apoio.</p>
        <a href="#contato" class="inline-block rounded-[var(--c2fs-raio-botao,8px)] bg-[var(--c2fs-primaria,#0369a1)] px-5 py-3 text-[color:var(--c2fs-primaria-sobre,#ffffff)] hover:bg-[var(--c2fs-primaria-hover,#075985)]">Fale conosco</a>
    </div>
</section>

<!-- Card -->
<article class="rounded-[var(--c2fs-raio-card,12px)] border border-[var(--c2fs-borda,#e2e8f0)] bg-[var(--c2fs-superficie,#ffffff)] p-6 shadow-[var(--c2fs-sombra-card,0_1px_3px_rgba(0,0,0,.1))]">
    <h3 class="text-[color:var(--c2fs-tx-titulo,#0f172a)]">Card</h3>
    <p class="text-[color:var(--c2fs-tx-suave,#64748b)]">Detalhe.</p>
</article>

<!-- Formulário -->
<label class="text-[color:var(--c2fs-tx-corpo,#334155)]" for="email">E-mail</label>
<input id="email" type="email" class="rounded-[var(--c2fs-raio-input,8px)] border border-[var(--c2fs-borda-forte,#cbd5e1)] bg-[var(--c2fs-superficie,#ffffff)] text-[color:var(--c2fs-tx-corpo,#334155)]">

<!-- Footer -->
<footer class="bg-[var(--c2fs-footer-bg,#0f172a)] text-[color:var(--c2fs-footer-tx,#cbd5e1)]">…</footer>
```

Em CSS autoral é a mesma coisa: `.hero { background: var(--c2fs-secao-alt, #f8fafc); }`. Numa classe arbitrária do Tailwind, o espaço dentro do valor vira `_`.

### Ligue e escolha o tema

No `.env` do projeto:

```ini
SITE_THEME_ENABLED=true
# opcional: tema enquanto nada for escolhido no painel
SITE_THEME_DEFAULT=meu-projeto:noturno
```

`SITE_THEME_ENABLED` vem `false` e não depende de `ADMIN_APPEARANCE_ENABLED`. Desligada, o HTML é o de sempre e nenhuma consulta é feita. Ligada, a página de um layout que aderiu lê a configuração da instalação e o tema em uso. O canal distribuído fica de fora.

Na aba **Temas** de `/admin-environment/`, o administrador liga ou desliga **Temas no site público**, o que grava `SITE_THEME_ENABLED` no `.env`, e escolhe o **Tema padrão do site**. **Visual do projeto (sem tema)** é sempre uma opção. A escolha vai para a mesma linha de configuração do painel (`variaveis`, `_sistema`/`aparencias`/`configuracao`), nas chaves `padrao_site` e `ativa_site`. `"ativa_site": false` desliga; o banco nunca religa o que o `.env` desliga.

Quando o padrão definido, do painel ou do site, está desativado ou foi recusado, a aba avisa, mostra o que está valendo e não deixa nenhum tema marcado. O padrão antigo volta a valer sozinho se ficar disponível de novo; para evitar isso, escolha um tema (pode ser o que já vale) e salve.

O tema de cada página é o primeiro que valer, nesta ordem:

1. o da prévia de um administrador;
2. o da página (`$_GESTOR['pagina#tema-site']`), gancho reservado que hoje o Core não preenche;
3. o padrão gravado pela aba Temas (vazio significa sem tema, e a busca para aqui);
4. `SITE_THEME_DEFAULT`;
5. nenhum.

Se um tema deixar o site ilegível, escolha **Visual do projeto (sem tema)** na aba Temas ou desligue a flag.

### Limites de peso

- Cada tema, do painel ou do site, tem no máximo 150 KB, somando o ajuste do idioma. Acima disso é recusado, e a compilação de recursos avisa com o id, o tamanho e o limite.
- A folha dos temas do painel tem teto de 600 KB somados. Ao passar, saem temas de projeto do fim do catálogo, com registro no log; o Original, o tema em uso, o padrão e as bases herdadas ficam.
- No site só um tema é enviado por página.

### Prévia de uma página pública

Um módulo pode mostrar uma página pública real num iframe, com um tema ainda não publicado como padrão:

```php
$url = aparencia_site_previa_url('sobre/', 'meu-projeto:noturno'); // '' no lugar do tema = a página como está
```

A função devolve `''` quando não pode emitir o endereço. Quem chama confere antes a permissão do usuário. Para abrir em outro idioma, ponha-o na frente do caminho (`en/sobre/`); sem ele, vale o da requisição atual. O endereço vale 15 minutos, só para aquele usuário e sessão, naquele caminho e idioma, em iframe da mesma origem e em página sem restrição de acesso. O navegador precisa enviar os cabeçalhos `Sec-Fetch-*`, o que exige HTTPS (ou `localhost`). Na prévia a barra do site some, o `<html>` leva `data-c2f-site-previa="1"` e a resposta sai com `no-store`, `noindex` e `frame-ancestors 'self'`. Um segundo CSP (`connect-src 'none'; form-action 'none'; worker-src 'none'`) faz o navegador barrar o que a página tentar enviar; por isso, conteúdo que ela busca por `fetch` não aparece na prévia. Nada é gravado, e funciona com `SITE_THEME_ENABLED` desligada. Endereço vencido ou de outra pessoa mostra a página normal.

### Recuse um tema como padrão

Antes de gravar um tema padrão, do painel ou do site, o Core consulta o filtro `aparencias` / `padrao.recusar`. Um projeto pode recusar, por exemplo, um tema sem contraste. Em [`project/hooks/hooks.json`](../concepts/hooks.md):

```json
{
    "controllers": { "aparencias": "aparencias.hooks.php" },
    "filters": { "aparencias": { "padrao.recusar": "meu_projeto_recusar_tema" } }
}
```

`project/hooks/controllers/aparencias.hooks.php`:

```php
<?php
function meu_projeto_recusar_tema($recusa, array $dados){
    // $dados: 'contexto' (admin|site), 'id', 'tema' (['id', 'nome', 'css'])
    if($dados['contexto'] === 'site' && strpos($dados['tema']['css'], '--c2fs-tx-corpo') === false){
        return 'O tema precisa definir a cor do texto.';
    }
    return $recusa;
}
```

Devolver um texto recusa: nada é gravado e a aba Temas o mostra. Os temas vindos de `SITE_THEME_DEFAULT` e `ADMIN_APPEARANCE_DEFAULT` não passam pelo filtro. O Original e o "sem tema" não passam pelo filtro. Um erro dentro da função vai para o log e não recusa.

### Adote aos poucos num projeto existente

1. Escolha um layout e acrescente `data-c2f-site-tema="1"`. Com a flag desligada nada muda.
2. Troque cores, fontes, raios, largura e sombras fixos por `var(--c2fs-x, <valor atual>)`, um bloco por vez: cabeçalho e rodapé primeiro, depois seções, cards e formulários.
3. Confira a página com a flag desligada: deve estar idêntica.
4. Crie um tema que repita os valores atuais, ligue a flag e confira de novo: a aparência não muda.
5. Crie o tema diferente e veja o que não acompanhou. O que sobrou é cor fixa.
6. Confira contraste, foco e hover em 1440 e 393 px antes de escolher o tema como padrão.

Layout sem a marca e página que não usa as variáveis continuam como estão.
