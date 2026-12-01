---
id: "BATCH-324"
title: "REQ-315 — Moldura universal, login e portal no iframe, menu e Dashboard distribuídos"
status: "implemented-pending-homologation"
date: "2026-12-01"
author: "executor"
target_repo: "conn2flow"
request: "REQ-315"
topology: "dupla"
autonomy: "autonomo_monitorado"
summary_short: "Módulos distribuídos abrem na moldura do cliente, com login, 2FA e portal da conta dentro do iframe."
summary_medium: "PHPUnit 2.168 e Vitest 746 verdes. Lab Central e Distribuído por SSH, navegador 57/57.\nRevisão do Macro-Arquiteto e homologação humana pendentes."
---

# BATCH-324 — REQ-315

Branch `feat/req-315-distribuido-moldura-iframe-e-menu`, criada da `main` local `14706ce9`, commit de implementação `acf636f0`, sem push. Raiz `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow`. [REQ-315](../human-requests/req-315.md), seção 5.7 da arquitetura do `conn2flow-site`.

## Como ficou

| Ponto | Comportamento |
| --- | --- |
| Moldura | A rota vira uma página do roteador (`modulo_distribuido_pagina_moldura`) com o layout administrativo, a sessão e o menu do cliente. O `src` do iframe é local: `/_distributed/frame/<slug>/`. |
| Decisão | O `frame` consulta o Central e leva o iframe ao login, ao módulo ou ao portal. A janela pai nunca é redirecionada. |
| Login e 2FA | `/_distributed/signin/` valida o pedido assinado, de uso único, e abre um contexto que só serve as rotas de identidade. Cookies `SameSite=None; Secure; Partitioned`. |
| Volta ao cliente | O retorno entre sites não leva cookie `Lax`. Antes de abrir sessão, o documento se recarrega a partir do próprio site (`modulo_distribuido_ressalto`). |
| Cookies bloqueados | Tela 401 com `requestStorageAccess()` e login em nova aba (`/_distributed/login/<slug>/`). |
| Portal | Ação `portal-ticket` e `/_distributed/portal/`. A conta encerrada durante o uso também mostra o portal. O provedor do projeto pode informar `portal` (rota própria), para a REQ-169. |
| Menu e Dashboard | `modulo_distribuido_injetar_menu` alimenta o menu lateral e os três modos do Dashboard com `conta.modulos` e o `menu` opcional do catálogo. |
| Colisão | Módulo local mantém o endereço e o item. O distribuído responde em `/distribuido/<slug>/`, com `origin: distributed`. O filtro `modulo-distribuido` / `menu.modulos` é o gancho para `central-widget`. |
| Sincronização | No login, com limite de 3 s por chamada. Falha mantém o último estado. Cache de 10 min sem mudança. |

## Evidências

| Critério | Resultado |
| --- | --- |
| CA-1 | Chromium 1280 e 390 px: login e TOTP reais no iframe, janela pai sempre em `distribuido-conn2flow.local`. |
| CA-2 | Reabertura e `/distribuido/products/` sem novo login. O Lab só tinha `marketplace` no plano, então a alternância foi medida entre endereços do mesmo módulo; entre módulos diferentes fica para a REQ-169. |
| CA-3 | Usuário sem permissão vê o portal no iframe, sem nenhum link `_top`. O estado `encerrado` foi coberto por PHPUnit, não no navegador. |
| CA-4 | `marketplace` (no plano) aparece no menu e no Dashboard; `products` (fora do plano) não aparece. A saída do plano é coberta por PHPUnit. |
| CA-5 | PHPUnit cobre rota, item e menu. O namespace foi aberto no navegador. |
| CA-6 | PHPUnit 2.168 verde em export LF no PHP do Lab (2.140 + 28), 19 casos novos. Vitest 746/746. Navegador 57/57. |

Roteiro e resultado: [e2e-moldura.cjs](../validation/req315/e2e-moldura.cjs) e [JSON](../validation/req315/e2e-moldura.json).

Publicação por `manager:update-all --target=<alvo>` em `conn2flow-site-distribuido-lab` e `conn2flow-site-local` (SSH, saída 0), a primeira completa e as seguintes com `--skip-css`. Nenhum destino remoto.

## Dados do Lab

O E2E usou um usuário descartável no Central (`req315-e2e`, senha e TOTP aleatórios, perfis de teste `req097-plano` e `req097-restrito`). Foi criado e removido por SQL, com seus tokens (contagem final 0). O Sistema de Recursos não foi usado: é fixture de teste, não dado do produto.

## Pontos para a revisão

1. **Quem vê os itens**: só os perfis de `$_CONFIG['modulo-distribuido']['menu-profiles']`, padrão `administradores`. A requisição não definia o recorte; sem ele, clientes da loja veriam os módulos do lojista. O acesso continua decidido pelo Central.
2. **Login local**: abrir um módulo distribuído passa a exigir sessão no site do cliente, porque a moldura usa o layout administrativo.
3. **Login social** fica oculto no iframe: o provedor recusa ser embutido e volta por endereço fixo.
4. **Layout mínimo** no painel do Central: sem ele o iframe mostrava um segundo menu e uma segunda topbar.
5. **Ordem de publicação**: o Central precisa desta versão antes dos clientes. Cliente novo com Central antigo não encontra `/_distributed/signin/`.
6. **Contexto vencido** (15 min): a navegação volta ao `frame` do cliente e renova, em vez de 401 em branco.
7. **Não testado**: Safari e bloqueio real de cookies de terceiros. A tela de saída foi verificada por requisição sem cookie.

## Achados fora do escopo

- `TailwindRecursosTest` derruba a suíte completa (`Cannot redeclare dataFileNameFromTable()`), também no `HEAD` intacto. Isolado, passa.
- `gestor.php` em `gestor_permissao_modulo` emite aviso com perfil nulo, presente no log do Lab desde outubro.
- Derivados do build (hashes e CSS por fim de linha) não entraram no commit.

## Relatório para o AI Workspace

1. **Contexto**: `conn2flow`, REQ-315 / BATCH-324, Core distribuído.
2. **Dificuldades**: `api.php` mantém uma lista própria de ações centrais, e a ação nova respondia 401. `git archive` no Windows exporta CRLF e gera 28 falhas falsas na suíte.
3. **Lacunas**: `c2f-database-testing` não diz como exportar LF (`git -c core.autocrlf=false -c core.eol=lf archive`).
4. **Solução medida**: teste que confere a lista da API com as ações do handler; tabela de evidências acima.
5. **Sugestão**: registrar o comando de export na skill e o ressalto entre sites na de módulos distribuídos.
