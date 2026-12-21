---
id: "BATCH-399"
req: "REQ-389"
title: "Cobertura do Clássico e regressão do Original"
status: "in-progress"
date: "2026-12-21"
author: "executor"
target_repo: "conn2flow"
branch: "feat/req-387-389-temas-onda-2"
base: "e8b5df66d"
commit: ""
topology: "dupla"
autonomy: "autonomo_monitorado"
summary_short: "Grupos 1 e 2: gancho data-c2f-area-tema e tokens --c2fc-pg-t-* levam o tema às telas administrativas do Core, pt-br e en. Das 113 rotas, 64 aprovadas na tela montada, 45 já cobertas pela ponte da REQ-373 e 4 fora de escopo. Original sem diferença nas 66 telas montadas, também com o recurso desligado em projeto que redefine os tokens públicos. Faltam compilação, Lab e três partes compartilhadas que pedem lote próprio."
---

# BATCH-399 — REQ-389 (cobertura do Clássico)

- **Categoria C.** Os dois grupos têm só validação local: sem Lab, pipeline ou commit neste ponto.
- **Evidências:** `memory/raw/active/req389/grupo1/capturas/` (184 imagens com dados fictícios e `original-antes-depois.json`). O grupo 2 fica em `grupo2/capturas/`. A base do Lab fica em `memory/raw/active/req389/base/`. A situação de cada rota está em `memory/raw/active/req389/cobertura.md`.

## Desenho do gancho

`data-c2f-area-tema` no contêiner de uma tela ou diálogo. Com tema ativo diferente do Original, `controles.css` troca nesse trecho o valor de `--color-slate-*`, `--color-sky-*`, `--color-white` e `--radius-*` pelos tokens `--c2fc-*`. Como só a variável muda, valem hover, foco, `disabled`, classe posta por JS ou PHP e CSS de projeto já compilado. Sem tema ativo o atributo é inerte.

- **Unificado** com a ponte da REQ-373: mesma regra e mesmos valores. Os ganchos antigos (listagem, formulário, histórico) ficam como eram.
- **Adesão por tela.** Nada em `[data-admin-main]` nem no layout.
- **`bg-white`** é superfície, menos em `iframe` e `img`; o branco do texto dos filhos continua branco.
- **Campo:** borda clara vira `--c2fc-campo-borda`. Caixa de marcar sem `accent-*` usa a cor de ação.
- **Azul claro:** `bg-sky-50` ou `bg-sky-100` fixo é informação e não muda. É seleção em `hover:` ou `data-[…]:`, com borda `sky-600`/`sky-700` ou com atributo de estado.
- **Fundo escuro** (`bg-slate-700` a `950`) mantém as cores do Tailwind, para log e código continuarem legíveis. `bg-slate-900/50` é sobreposição de diálogo.
- **`data-c2f-area-tema="nao"`** devolve as cores do Tailwind: conteúdo do autor, prévia, miniatura.
- Guia: `ai-workspace/{pt-br,en}/docs/guides/ui-themes.md`, seção do atributo.

## Grupo 1 — entregue

| Tela | Rota e estados conferidos | Resultado local |
| --- | --- | --- |
| Atualizações | lista, modo escolhido, log, automático, choques; detalhe e mescla | aprovada |
| Ambiente | seis abas | aprovada |
| Rotinas | lista, edição, saída | aprovada |
| Comunicação | fila, configurações, mensagem | aprovada |
| Arquivos | lista com seleção, recorte, filtros e uso; envio | aprovada |
| Variáveis | seletor de módulo; com módulo aberto, na base do Lab | aprovada; campos já cobertos pela ponte |
| Modais de alerta e exclusão | na galeria | aprovados |

- **CSS próprio de Arquivos:** cores literais trocadas por token com a mesma cor de reserva. `--c2fc-acao-fundo`, que não existia, virou `--c2fc-acao-claro`.
- **Contraste no Clássico:** Rotinas tinha 15 textos a 2,63:1 e subtítulo a 4,38:1; Comunicação, subtítulo a 4,38:1; `.c2fc-botao-perigo-suave`, contorno a 1,90:1. Agora nenhuma falha nem item sem medida nas telas acima, no Clássico e no tema de projeto.
- **Achados da galeria corrigidos (só com tema ativo):** cor fixa dos dois modais, faixa cinza da sombra do menu fechado abaixo de 1024 px, borda e foco de `.c2fc-select-busca`. A galeria agora exige os três diálogos e a lista aberta, antes só registrados.

**Fontes que exigem `resources:sync` e subida de versão pelo pipeline:** as páginas de `admin-atualizacoes` (2), `admin-environment`, `admin-cron`, `admin-comunicacao`, `admin-arquivos` (2, com CSS) e `variables`; os componentes `interface-alerta-modal-tailwind` e `interface-delecao-modal-tailwind`; o tema `classic`. Tudo em pt-br e en. `controles.css` usa versão por hash. Nenhum JS mudou.

## Validação do grupo 1

- **Original antes e depois:** 8 telas, 2 idiomas, 1440 e 393 px, recurso desligado e `original`: 64 combinações, 582.120 estilos de elementos medidos, 0 diferença.
- **Playwright:** 24 aprovados (12 novos em `req389-area-tema.spec.js`, 12 da galeria) e 1 pulado (capturas da galeria, só com pasta definida).
- **Vitest completo:** 128 arquivos, 1.497 testes aprovados. **Python:** 44. **`docs:audit`:** 0 erro.
- **PHPUnit no Windows:** 372 aprovados no filtro de temas, inventário, galeria, docs e Tailwind. Num filtro maior, de 609, restaram 1 erro e 3 falhas: três por `openssl.cnf` ausente no Windows (`Req373LoginEAvatarTest`, `Req373LayoutEHtmlProprioTest`), a repetir no Lab, e `AdminCronReq032Test::testChecksumHtmlCoincideComMd5DoArquivo`, porque o HTML mudou e a compilação ainda não rodou.
- **Sentinela:** base renovada. Três ocorrências novas, todas em `controles.css`: `#fff` duas vezes (devolve o branco aos filhos) e `#dc2626` (contorno de perigo). As cores removidas do CSS de Arquivos saíram da base.

Comparação com a cópia anterior: `C2F_RAIZ_ANTES=<pasta com a versão anterior> npx playwright test tests/E2E/req389-area-tema.spec.js`.

## Registrado, não corrigido

- **Borda do Assistente de IA (2,72:1):** a cor `#a78bfa` está no widget do projeto privado, fora do escopo desta onda.
- O foco não entra nos modais de alerta e exclusão. `.c2fc-select-busca` segue sem foco visível no Original.
- Arquivos em 393 px: "Excluir selecionados" passa da borda direita, nos três temas, antes e depois.

## Grupo 2 — entregue

Tabela completa em `memory/raw/active/req389/cobertura.md`: 64 rotas aprovadas na tela montada (somando o grupo 1), 45 já cobertas pela ponte da REQ-373 e 4 fora de escopo.

| Parte | O que mudou |
| --- | --- |
| 2A: formulários, envios, plugins, IA | Atributo nas telas de ver de `forms`, `forms-search` e `forms-submissions`, nas três de `admin-ia` e em `admin-plugins` (teste e executar). Cinzas de `forms.js`, do manifesto em `admin-plugins.php` e do CSS de respostas viraram token |
| 2B: perfil e perfis de usuário | Atributo em `perfil-usuario` e `Area-restrita`; o QR do segundo fator fica branco (`="nao"`). Sugestões da página inicial em `usuarios-perfis` |
| 2C: conteúdo | Bordas e fundos em hexadecimal de menus, galerias, índices, destaques, publicador e cookies, no HTML, no CSS e no JS. Miniaturas e prévias intocadas |
| 2D: painel | Atributo no pacote de demonstração. Malha, alça, sombra e controle deslizante seguem a cor de ação. O conteúdo do widget fica no iframe, sem mudança |
| 2E: compartilhados | Atributo em janela com iframe, autorização provisória e moldura dos modelos do editor |

### Decisões

- **`--c2fc-pg-t-*`:** nomes internos que só existem com tema ativo. Toda troca de cor ou raio fixo por token usa um deles, com o valor antigo de reserva. Token público não serve: num projeto que o redefine, a tela mudaria com o recurso desligado.
- **Formulário padrão, com tema ativo:** caixa de marcar usa a cor de ação e o texto de exemplo do campo passa no contraste.
- **`.c2fc-botao-editar`, com tema ativo:** verde um tom mais escuro (`#0f766e`), porque branco sobre `#0d9488` dá 3,74:1.
- **Número de linha do editor de código, com tema ativo:** `#999`, o cinza padrão do CodeMirror. Um token aqui fazia o happy-dom entrar em laço ao resolver `var()`; no navegador não há ciclo. O texto do erro de sintaxe passa de 1,30:1 para 5,0:1.

### Fontes que exigem compilação (`resources:sync` e minificação)

Em pt-br e en, além das do grupo 1:

- **Páginas, HTML:** `forms`, `forms-search`, `galleries`, `menus`, `cookie-consent`, `pages-index`, `publisher-highlights` e `publisher-index` (adicionar, clonar, editar); `forms-view`, `forms-search-view`, `forms-submissions-view`; `admin-ia` (listar, adicionar, editar); `admin-plugins` (teste, executar); `Area-restrita`; `perfil-usuario`.
- **Páginas, CSS:** `menus` (4), `admin-componentes` (2), `admin-layouts` (2), `admin-paginas` (3), `admin-templates` (3), `publisher-pages` (3), `forms-submissions-view`.
- **Componentes:** `perfil-usuario-seguranca`, `home-page-autocomplete-tailwind`, `dashboard-cards-tailwind` (CSS), `demo-package` (HTML e CSS), `interface-iframe-modal-tailwind`, `interface-formulario-autorizacao-provisoria-tailwind`, `html-editor-modelos-tailwind`.
- **JS, para gerar o `.min.js`:** `forms`, `galleries`, `menus`, `pages-index`, `publisher`, `publisher-highlights`, `publisher-index`.
- **Sem compilação:** `gestor/assets/interface/controles.css` (versão por hash) e `admin-plugins.php`.

### Validação do grupo 2

- **Original antes e depois:** 66 telas, 2 idiomas, 1440 e 393 px, recurso desligado e `original`: 528 combinações, 3.325.600 estilos medidos, 0 diferença. A cópia de antes é o commit `e8b5df66d`, então cobre os dois grupos.
- **Playwright:** 147 aprovados (135 de `req389-area-tema.spec.js`, 12 da galeria) e 1 pulado (capturas da galeria). Corrida final, depois da última mudança em `controles.css`.
- **Vitest completo:** 128 arquivos, 1.514 testes. **Python:** 44. **Sentinela:** ok, com a base renovada. **`docs:audit`:** 0 erro.
- **PHPUnit no Windows:** 1.006 testes no filtro; 1 erro e 2 falhas, todos por `openssl.cnf` ausente (`Req373LoginEAvatarTest`, `Req373LayoutEHtmlProprioTest`). Repetir no Lab. `AdminCronReq032Test`, fora deste filtro, segue falhando até a compilação.
- `galleries.view-modes.test.js` conferia a cor literal do cartão; agora confere o token com a mesma cor de reserva.

## Rodada 2 — correções da revisão independente

| Achado | Correção | Prova |
| --- | --- | --- |
| B1. Sentinela aceitava qualquer reserva de `--c2fc-pg-t-*` | Reserva livre só para token definido em `:root`; as outras contam na linha de base, renovada | `#ff00aa` em `menus` faz a sentinela falhar |
| B2. Suíte normal não protegia o Original | `req389-area-tema.test.js` compara com `tests/Fixtures/req389/original.json`: cada regra com a guarda de tema ativo e cada troca com a reserva | Dez mutações, todas reprovadas: `::placeholder`, `.cm-error` e `.c2f-sub` sem guarda; sem `--c2fc-pg-t-borda`, `::backdrop`, raio, `.bg-sky-700` ou `accent-color`; reserva trocada; token público no lugar do interno |
| M1. E2E lento | Por padrão, 11 telas em pt-br e três testes gerais, sem `trace` e em paralelo. Matriz completa com `C2F_TELA_COMPLETA=1`. Largura e altura dentro de `details` fechado não contam | 27 testes com a galeria em 20 s; antes, 7 min |
| M2. Token público mudava projeto com o recurso desligado | Todas as trocas passaram para `--c2fc-pg-t-*` | Comparação com a versão anterior num projeto que redefine todos os tokens públicos: 0 diferença. Voltar dois tokens públicos em Arquivos reprova |
| M3. Custo de estilo | Seletores terminam em classe ou elemento | Recálculo de 9.128 elementos: 19,1 ms antes da requisição, 30,6 ms no grupo 2, 20,2 ms agora; igual no Original e no Clássico |

- **Fundo branco:** a colheita do Lab mostrou cartões `bg-white` dentro do formulário do Gestor (menus, galerias, publicador, permissões por perfil) que não seguiam a superfície do tema. Agora seguem. No Clássico a superfície é branca e nada muda à vista. O E2E confere com um tema de superfície escura.
- **Texto branco, iframe e imagem** continuam brancos, também no próprio elemento `bg-white`.
- **Itens da medição do Lab:** `menu-tree-row`, `.c2f-sub` (4,0:1), `.cm-error` e o alerta em `admin-categorias` cobertos. `dashboard-edit-thumb` é o pino branco da chave e fica branco, como os demais. As miniaturas de aparência do perfil mostram o tema de cada cartão e não mudam.

### Limites

- **Hover e foco** não entram nas fotos locais; a comparação do Lab cobre.
- **Tema escuro** exige revisão própria: aviso `bg-sky-50` fica claro e pode conter texto `slate`, que segue o tema; `rose` e `emerald` são fixos; o campo do código de segurança no perfil usa `bg-white!`, fora do gancho.

### Validação da rodada 2

- **Original antes e depois:** 66 telas, pt-br e en, 1440 e 393 px, em três situações (desligado, `original`, desligado com tokens do projeto): 792 combinações, 0 diferença.
- **Playwright:** matriz completa com a comparação, 135 aprovados. Padrão, com a galeria: 26 aprovados e 1 pulado.
- **Vitest completo:** 128 arquivos, 1.520 testes. **Python:** 44. **Sentinela:** ok. **`docs:audit`:** 0 erro.
- **PHPUnit no Windows:** os mesmos 1.006 testes, com as mesmas três falhas por `openssl.cnf`.
- As capturas de `grupo2/` são de antes desta rodada.

## Pendente

- **Compilação e validação no Lab** de todas as telas, com medição de CSS e cache.
- **Lote próprio:** editor visual (`html-editor*.js`, cerca de 100 cores fixas no iframe do conteúdo do autor), avisos de sessão e manutenção (`global.js`, `manutencao.php`) e `pdf-viewer.js`.
- Marcação criada só pelo PHP do módulo ou pelo JS depois de resposta do servidor: conferir no Lab.
