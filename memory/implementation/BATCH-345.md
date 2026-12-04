---
id: "BATCH-345"
title: "Conexão distribuída persistente por instalação"
status: "implemented-pending-review"
date: "2026-12-04"
author: "executor"
target_repo: "conn2flow"
summary_short: "O login do Central nos módulos distribuídos passa a pertencer à instalação e sobrevive ao logout local."
summary_medium: "REQ-336 em topologia dupla e autonomia monitorada. Bundle cifrado no banco do cliente, lock por app_id e validação nos 3 Labs."
---

# BATCH-345 — REQ-336

[Requisição aprovada](../human-requests/req-336.md) · Topologia `dupla` · Autonomia `autonomo_monitorado`.

- Core em `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow`. A raiz segue com a REQ-332 em andamento, então o lote usou a worktree já existente `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow-req335`. Branch `feat/req-336-conexao-distribuida-persistente` a partir de `36599ec2`.
- Site: o ajuste do Painel Premium foi para `feat/req-334-painel-premium-plano-e-desconexao` (worktree `conn2flow-site-req334`). A publicação nos Labs saiu da branch local `integ/req-188-main` (worktree `conn2flow-site-req335`), que reúne REQ-335, REQ-334 e `main` para a release 3.1.2 da REQ-188.

## Execução

- [x] Mapear a causa: `modulo_distribuido_persistir_token()` gravava o bundle só em `gestor_sessao_variavel()`; logout ou expiração da sessão PHP apagava a conexão.
- [x] Persistir o bundle cifrado por instalação, com lock de refresh por `app_id`.
- [x] Desconectar apaga o bundle; recusa do Central apaga; falha transitória preserva.
- [x] Testes, publicação nos 3 Labs e Chromium no cenário admin ➔ operador ➔ admin.

## Implementação

- Bundle (`access_token`, `refresh_token`, `expires_at`) em `distributed_exchanges`, `kind='install-bundle'`, id `sha256('install-bundle|<app_id>')`. Cifra AES-256-GCM com chave derivada de `MODULO_DISTRIBUIDO_SECRET` e o `app_id` como dado autenticado. `expires_at` fixo em 2147483647: a varredura de registros vencidos não o alcança.
- `modulo_distribuido_resolver_token_sessao()` recusa o bundle com a pausa da REQ-334 ativa, lê o registro da instalação e renova pelo `refresh_token` dentro de `GET_LOCK` por `app_id`, relendo o bundle depois da trava. No SQLite (demo e testes) a trava é dispensada.
- A recusa efetiva do Central (`distributed-refresh-invalid`/`used`/`scope-invalid`) apaga o bundle e pede reconexão. Falha de rede devolve `indisponivel` e preserva o bundle, como na REQ-321.
- `modulo_distribuido_pausa_gravar()` sem retomada (botão "Desconectar") também apaga o bundle. O callback de reconexão retoma a pausa exata e grava o bundle novo. Se a gravação falhar, o callback mostra indisponível em vez de seguir sem conexão.
- A sessão antiga é migrada uma única vez: o primeiro acesso da sessão que ainda tinha o bundle grava no banco e apaga as chaves da sessão.
- O Site passa a reconhecer a conexão persistida no Painel Premium (`premium_panel_sessao_ativa()` consulta `modulo_distribuido_bundle_existe()`).
- Commits: Core `64982d58`, Site `6271fd0a`.

## Validação

- PHPUnit novo `ModuloDistribuidoConexaoPersistenteReq336Test` (6 testes): cifra sem token em claro, logout/troca de usuário sem sessão local, segredo errado não abre, refresh único com rotação, recusa x falha transitória, desconectar + reconexão. A fixture da REQ-315 passou a gravar o bundle no banco.
- Core PHPUnit completo em Linux (clone LF no `ssh lab`): 2.261 testes e 26.387 asserções, 0 falhas, 6 skips de MySQL. No Windows ficaram as 29 falhas + 1 erro conhecidos de CRLF/RSA, sem relação com o diff.
- Core Vitest 777/777. Site PHPUnit do Painel Premium 4/4. `build.py --check` 0/0 (overlay `884ee716d5308fd1`).
- Publicação: `./c2f project:update-all` a partir da worktree em `conn2flow-site-local`, `conn2flow-site-distribuido-lab` e `snapphoton-local`, todos com saída 0 e 0 falhas no `dist/`.
- Chromium ([roteiro](../validation/req336-lab.cjs), [resultado](../validation/req336-lab.json)): nos dois clientes, o admin conecta uma vez. Depois o operador e um admin em sessão nova (cada etapa encerra a anterior, e `/dashboard/` cai em `/signin`) abrem Produtos sem a tela de login do Central e sem cookie do Central no contexto. Na segunda rodada do Distribuído, nem o primeiro admin precisou logar.
- Banco dos Labs: `install-bundle` com 3.384 bytes nos dois clientes, nenhum JWT em claro.

## Pendências

- Revisão do Macro-Arquiteto e homologação humana. O "Desconectar" foi coberto no PHPUnit; o clique no painel não foi repetido no Chromium neste lote.
- O build do SnapPhoton regenerou derivados `*Data.json` no checkout do Lumix (`feat/req-185-migracao-modulos-distribuidos`), que não foram commitados.
