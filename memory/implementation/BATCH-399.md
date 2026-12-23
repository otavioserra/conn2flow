---
id: "BATCH-399"
req: "REQ-389"
title: "Cobertura do Clássico e regressão do Original"
status: "homologated-pending-human-check"
date: "2026-12-21"
author: "executor"
target_repo: "conn2flow"
branch: "feat/req-387-389-temas-onda-2"
base: "e8b5df66d"
commit: "78621da9e"
topology: "dupla"
autonomy: "autonomo_monitorado"
summary_short: "O atributo data-c2f-area-tema e os tokens --c2fc-pg-t-* levam o Clássico às telas administrativas do Core, pt-br e en. Das 113 rotas da matriz, 98 aprovadas, 11 pendentes e 4 fora de escopo. Original sem diferença no Lab nem nas 66 telas montadas. Cobertura não está completa; faltam 11 rotas e um lote próprio para editor visual, avisos de sessão e leitor de PDF."
---

# BATCH-399 — REQ-389 (cobertura do Clássico)

- **Categoria C.** Pipeline `./c2f manager:update-all` completo no Lab `v3.1-conn2flow.local` (29,7 s, sem `--skip-css`). Nenhum outro destino. Sem deploy remoto, release ou tag.
- **Raiz:** worktree `conn2flow-req373`. Commit `b85625c41` mais um ajuste final; SHAs no relatório da onda.
- **Requisição:** [REQ-389](../human-requests/temas/req-389.md), guia da [onda 2](../human-requests/temas/onda-2.md), [BL-096](../backlog/temas/BL-096-cobertura.md).
- **Evidências** (dados fictícios): `memory/raw/active/req389/` (`grupo1/`, `grupo2/`, `base/`, `capturas/`, `lab/resumo-lab1.md`, `cobertura.md`).

## Contrato e desenho

`data-c2f-area-tema` no contêiner de uma tela ou diálogo. Com tema ativo diferente do Original, `controles.css` troca nesse trecho `--color-slate-*`, `--color-sky-*`, `--color-white` e `--radius-*` pelos tokens `--c2fc-*`. Só a variável muda: hover, foco, `disabled`, classe de JS ou PHP e CSS de projeto já compilado continuam valendo. Sem tema ativo o atributo é inerte.

- Mesma regra e mesmos valores da ponte da REQ-373. Os ganchos antigos ficam como estavam. Nada em `[data-admin-main]` nem no layout.
- `bg-white` é superfície, menos em `iframe` e `img`. Fundo escuro (`bg-slate-700` a `950`) mantém as cores do Tailwind. `bg-sky-50` e `bg-sky-100` fixos são informação e não mudam.
- `data-c2f-area-tema="nao"` devolve as cores do Tailwind (conteúdo do autor, prévia, miniatura, QR do segundo fator).
- **`--c2fc-pg-t-*`:** nomes internos que só existem com tema ativo. Toda troca de cor ou raio fixo usa um deles, com o valor antigo de reserva. Token público não serve: projeto que o redefine mudaria com o recurso desligado.
- Com tema ativo: `.c2fc-botao-editar` usa `#0f766e` (branco sobre `#0d9488` dá 3,74:1). Número de linha do editor de código usa `#999`.
- Guia: `ai-workspace/{pt-br,en}/docs/guides/ui-themes.md`, seção do atributo.

## Entregas por grupo

| Grupo | O que mudou |
| --- | --- |
| 1: atualizações, ambiente, rotinas, comunicação, arquivos, variáveis, modais de alerta e exclusão | Atributo nas telas; CSS de Arquivos com token e reserva; contraste do Clássico corrigido em Rotinas, Comunicação e `.c2fc-botao-perigo-suave`; sombra do menu fechado abaixo de 1024 px e `.c2fc-select-busca` corrigidos |
| 2A: formulários, envios, plugins, IA | Atributo nas telas de ver de `forms`, `forms-search`, `forms-submissions`, nas três de `admin-ia` e em `admin-plugins` (teste e executar); cinzas de `forms.js`, do manifesto de plugins e do CSS de respostas viraram token |
| 2B: perfil | Atributo em `perfil-usuario` e `Area-restrita`; sugestões da página inicial em `usuarios-perfis` |
| 2C: conteúdo | Hexadecimais de menus, galerias, índices, destaques, publicador e cookies trocados por token, em HTML, CSS e JS. Miniaturas e prévias intocadas |
| 2D: painel | Atributo no pacote de demonstração; malha, alça, sombra e controle deslizante seguem a cor de ação |
| 2E: compartilhados | Atributo em janela com iframe, autorização provisória e moldura dos modelos do editor |
| Após o Lab | Moldura das telas de ver (`interface-formulario-visualizacao-tailwind`), filtro de Arquivos e rótulo cinza seguem o tema ativo |

Nenhum JS de produto mudou de comportamento. `controles.css` usa versão por hash.

## Provas locais

- **Original antes e depois** (66 telas, pt-br e en, 1440 e 393 px): três situações (recurso desligado, `original`, desligado com tokens públicos redefinidos), 792 combinações, 0 diferença. Cópia de antes: `e8b5df66d`.
- **Playwright:** matriz completa 135 aprovados; padrão com a galeria 28 aprovados e 1 pulado.
- **Vitest:** 128 arquivos, 1.522 testes. **Python:** 44. **Sentinela:** ok, base renovada. **`docs:audit`:** 0 erro.
- **PHPUnit no Windows:** 1.006 testes no filtro; 1 erro e 2 falhas por `openssl.cnf` ausente (`Req373LoginEAvatarTest`, `Req373LayoutEHtmlProprioTest`); passam no clone limpo do Linux.
- **Clone limpo no Linux** (`78621da9e`): PHPUnit 3.060 testes, 0 falhas, 7 pulados.
- **Rechecagem no Lab após o 2º pipeline:** 6 rotas (visualização de formulários, Arquivos, Atualizações, rotinas, dashboard, perfil), pt-br 1440/393 e en 1440. Original e flag desligada: 0 diferença. Clássico: ilhas estáticas 22 → 0, contraste novo 0. `controles.css` servido igual ao do repositório. Sem 4xx/5xx.

## Provas no Lab (antes → depois)

Lab somente leitura, 101 rotas x (pt-br 1440, pt-br 393, en 1440), 4 estados de tema, repouso e hover/foco/ativo. Detalhe em `raw/active/req389/lab/resumo-lab1.md`.

| Medida | Antes | Depois |
| --- | ---: | ---: |
| Ilhas de cor do Original no Clássico, estático (elementos) | 527 | 0 (22 antes do ajuste final) |
| Ilhas, estados de interação | 2.696 | 60 |
| Contraste baixo no Clássico, estático | 209 | 48, todos herdados do Original |
| Contraste baixo no Clássico, estados | 2.028 | 146, todos herdados |
| Contraste novo (só no tema) | 0 | 0 |
| Superfície branca que acompanha o tema | 490 | 1.809 |
| Ilhas de superfície branca | 1.376 | 57 |

- **Regressão do Original e da flag desligada:** 0 diferença visual e de geometria em 202 coletas pt-br e 99 rotas en. Os resíduos vinham da base de medição antiga: com a versão anterior emulada na mesma sessão, a diferença é 0 em pt-br e en, e o controle negativo acusa mais de 5.000 elementos. Sem regressão.
- **Autoria SQL:** 131 linhas mudaram (112 `paginas`, 18 `componentes`, tema `core/classic` da versão 2 para 3), todas `project='-'` e `user_modified=0`. Os 8 registros `user_modified` e as preferências não mudaram. Duas páginas `instalacao-sucesso` entraram por semente do Core, não desta REQ; o próprio dashboard as apaga ao abrir (`dashboard_remover_pagina_instalacao_sucesso`, comportamento anterior).
- **Capturas:** 96 PNG de 24 módulos; 32 vistas, sem branco sobre branco, botão sem cor ou diálogo sem fundo.

## Medidas (conta 1, 1440 px)

| Item | Antes | Depois |
| --- | ---: | ---: |
| `controles.css` bruto / gzip | 131.064 / 28.520 | 146.367 / 30.928 (+11,7% e +8,4%) |
| `controles.css` rede quente | 0 | 0 |
| `<style>` do dashboard, bruto (gzip) | 92.769 (18.951) | 94.254 (19.152) |
| `<style>` do perfil, bruto (gzip) | 60.079 (13.306) | 60.210 (13.357) |
| HTML do dashboard, rede (gzip) | 607.827 (50.447) | 609.386 (50.616) |
| SELECT no dashboard / categorias / adicionar / perfil | 713 / 503 / 501 / 659 | iguais |

Consultas com a mesma sessão, mediana de 5, pt-br e en. Recálculo de estilo em 9.128 elementos: cerca de 20 ms, igual no Original e no Clássico. A ponte da REQ-373 não foi removida.

## Cobertura por rota

Matriz de 113 rotas administrativas do Core, em `raw/active/req389/cobertura.md`: **98 aprovadas, 11 pendentes, 4 fora de escopo.** A cobertura não está completa.

**Pendentes (11):**

| Rota | Motivo |
| --- | --- |
| `/admin-atualizacoes/detalhe/`, `/admin-plugins/editar/`, `/forms-search/clonar/`, `/forms-search/editar/`, `/forms-submissions/view/`, `/galleries/clonar/`, `/galleries/editar/`, `/publisher-highlights/clonar/`, `/publisher-highlights/editar/` | Sem registro no Lab; a rota só mostra o aviso. Lab é somente leitura, nada foi criado. Vale a tela montada |
| `/forms-search/view/` | Igual; a moldura é a mesma de `/forms/view/`, já conferida |
| `/admin-categorias/adicionar-filho/` | Sem categoria-pai de teste e parâmetro certo; só vale a tela montada |

**Fora de escopo (4):** `/admin-arquivos/emissao-teste/` (registro só do banco do Lab, sem fonte no repositório), `/dashboard-3d/` (motor de cor próprio), `/dashboard-site-toolbar/` (Editbar em iframe, REQ-372), `/dashboard-testes/` (layout antigo, Fomantic). Também fora: rotas de projetos privados (84), módulos distribuídos (35) e páginas públicas (54).

`/admin-plugins/executar/` conta como aprovada só pela tela montada, porque o GET instala o plugin.

## Achados da revisão independente e correções

| Achado | Correção | Prova |
| --- | --- | --- |
| B1. Sentinela aceitava qualquer reserva de `--c2fc-pg-t-*` | Reserva livre só para token definido em `:root`; as demais contam na base | `#ff00aa` em `menus` reprova |
| B2. Suíte normal não protegia o Original | `req389-area-tema.test.js` compara com `tests/Fixtures/req389/original.json` | Dez mutações, todas reprovadas |
| M1. E2E lento | Padrão: 11 telas em pt-br e três testes gerais; matriz completa com `C2F_TELA_COMPLETA=1` | 27 testes em 20 s, antes 7 min |
| M2. Token público mudava projeto com o recurso desligado | Trocas passaram para `--c2fc-pg-t-*` | 0 diferença com tokens públicos redefinidos |
| M3. Custo de estilo | Seletores terminam em classe ou elemento | 19,1 ms antes, 20,2 ms agora |
| Lab: moldura das telas de ver fora do gancho | Atributo no componente, pt-br e en | 22 → 0 ilhas no Lab |
| Releitura final: hover do botão cinza ilegível no Clássico (1,68:1) | Regra do cinza antes da regra de hover | Teste unitário e E2E falham na ordem antiga; hover branco a 5,52:1 |

## Limites

- Hover e foco não entram nas fotos locais; o Lab os cobre nas rotas com registro.
- 211 de 812 estados de interação não foram atingidos no Lab (os mesmos da linha de base). Lista em `roteiros/saida/cobertura-lab1-nao-atingidos.md`.
- Contraste herdado do Original, só registrado: Assistente de IA (2,72:1, projeto privado), `dashboard` e `dashboard-testes`, `forms` (4,02:1 em `interface.php:3352`), `.c2fc-select-busca` e `.c2fc-paleta-busca` sem borda própria. "Excluir selecionados" passa da borda em 393 px nos três temas.
- Modais de alerta e exclusão: o foco ainda não entra neles.
- Tema escuro exige revisão própria (`rose` e `emerald` fixos; campo do código de segurança usa `bg-white!`).
- 12 `alvos_ia` mudaram e não foram conferidos antes e depois: mantido, não conferido. 10 componentes mudaram o HTML: `file_version` e checksum subiram; só a coluna interna `versao` ficou em 1, sem efeito na atualização.
- Marcação criada só por PHP ou por JS depois de resposta do servidor: conferida só onde o Lab abriu o estado.

## Pendências

1. Lote próprio: editor visual (`html-editor*.js`, cerca de 100 cores fixas no iframe do autor), avisos de sessão e manutenção (`global.js`, `manutencao.php`) e `pdf-viewer.js`.
2. Conferir as 11 rotas pendentes, com registros de teste no Lab autorizados.
3. `.c2fc-acao` sem classe de cor mantém o cinza fixo do Original.
4. Homologação humana. Nada foi assinado.

## Reversão

- **Rápida, sem código:** a flag `ADMIN_APPEARANCE_ENABLED` segue desligada por padrão; com ela desligada o Original não muda (0 diferença medida).
- **Por commit:** `git revert 78621da9e b85625c41`, depois `./c2f manager:update-all`. O atributo é inerte sem tema ativo, então a reversão só tira o Clássico das telas novas.
- **Banco do Lab:** a autoria vem do pipeline; nada foi removido. Retirada só com confirmação do operador (DEC-136).

## Estado do Lab

`v3.1-conn2flow.local` recebeu o pipeline completo duas vezes; o código do Core lá é o de `78621da9e`. Nenhuma escrita manual, nenhum registro de teste criado.

Homologado provisoriamente em 2026-12-23 por decisão do Engenheiro Chefe; conferência humana pendente em [PENDENCIAS-HUMANAS-TEMAS.md](../PENDENCIAS-HUMANAS-TEMAS.md).
