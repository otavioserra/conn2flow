---
id: "BATCH-396"
req: "REQ-386"
title: "Resiliência do Cron e do Canal Distribuído"
status: "homologated-pending-human-check"
date: "2026-12-21"
author: "c2f-persona-executor"
target_repo: "conn2flow"
branch: "feat/req-386-cron-resiliente"
related: ["conn2flow-site:REQ-276", "conn2flow-site:BATCH-264"]
topology: "dupla"
autonomy: "supervisionado"
---

# BATCH-396 — REQ-386: Resiliência do Cron e do Canal Distribuído

**Resultado:** os cinco pontos estão implementados, a suíte completa está verde e os dois Labs foram validados. A revisão arquitetural foi aprovada em 2026-12-21 e o código (`c4d90fbd`) entrou na `main` local por fast-forward, sem push. Staging e produção não foram tocados. Falta a release.

## Proveniência e concorrência (REQ-077)

- **Raiz original:** `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow`, em `feat/req-372-editbar-embed-e-widgets-mobile` com alterações não commitadas de outra frente. Nela só foram editados os artefatos de memória deste lote.
- **Worktree:** `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow-req386`, base `main` `8304c48c6`. Motivo: a árvore principal está ocupada pela REQ-372, e há worktrees ativas das REQ-373 e REQ-374.
- Os 10 arquivos do lote estão no commit `c4d90fbd`; a governança, no commit seguinte. A worktree foi removida depois da integração. As junctions (`vendor`, `node_modules`, `dev-environment/data`) já foram desfeitas.

## O que mudou

| Item | Mudança | Arquivos (`gestor/`) |
| --- | --- | --- |
| 1. Sessão | `cron_banco_sessao_longa()` eleva `wait_timeout` para 28800 s antes do pipeline, sem nunca reduzir o valor do servidor. Vale também para a conexão PDO do canal. SQLite/Demo: não faz nada. | `cron.php`, `bibliotecas/cron.php`, `bibliotecas/modulo-distribuido-protocolo.php` |
| 2. Contratação | Durante a tarefa, um estado vencido mas conhecido é usado sem rede. `cron_distribuido_renovar()` consulta o Central no fim do tick, sem trava. Sem estado conhecido, consulta normalmente. | `bibliotecas/cron.php`, `bibliotecas/modulo-distribuido-protocolo.php`, `cron.php` |
| 3. Prazos | `sessao_abrir()` usa o limite do chamador (entre 2 e 10 s) e o envia assinado no campo `prazo`. `confirmar` espera cerca de 20% menos: 10→8, 5→4, 3→2, 2→1. | `bibliotecas/modulo-distribuido-protocolo.php` |
| 4. Log | `cron_log()` acrescenta com `FILE_APPEND \| LOCK_EX`. | `cron.php`, `bibliotecas/cron.php` |
| 5. Diagnóstico | `GET_LOCK=0` continua "execução em curso"; NULL ou consulta falha vira `[erro] Banco de dados indisponivel`. `UPDATE cron_tarefas` recusado gera linha de `ERRO`. O painel `admin-cron` faz a mesma separação. | `bibliotecas/cron.php`, `cron.php`, `bibliotecas/banco.php`, `modulos/admin-cron/` |

- `banco_update_executar()` passou a devolver o resultado de `banco_update()`; antes não devolvia nada.
- O transporte injetado nos testes recebe o timeout como 4º argumento (`bibliotecas/modulo-distribuido.php`).
- `cli/demo-wasm.allowlist`: renovadas só as quatro bibliotecas tocadas.
- `banco_query()` continua sem reconexão nem retry, conforme a requisição.

**Compatibilidade entre versões:** quem não envia `prazo` (Core anterior) recebe `confirmar` com 8 s, abaixo dos 10 s que ele espera. Um Central antigo ignora o campo novo. Por isso o ganho dos prazos só é completo com os dois lados atualizados.

## Testes

- Novos: `tests/Unit/PHP/CronResilienciaReq386Test.php` e `tests/Fixtures/cron-req386-runner.php`, com os cenários da seção 3 da requisição.
- **Suíte completa em Linux LF** (`ssh lab`, PHP 8.5.12): 2967 testes, 34488 asserções, **0 falhas**, 10 pulados. Referência da release 3.3.0: 2944 testes, 0 falhas.

## Labs

### Publicação

`./c2f manager:update-all --target=<id> --skip-css`, em sequência: `conn2flow-site-local` (37,3 s) e `conn2flow-site-distribuido-lab` (9,3 s), ambos com rc=0 e nenhum registro órfão.

> **Os Labs rodam uma composição:** `main` + diff não commitado da REQ-374 + REQ-386. Eles já rodavam `main` + REQ-374, da qual depende a homologação da `conn2flow-site:REQ-274`; publicar só a REQ-386 a reverteria. A `conn2flow-req374` foi apenas lida (hashes iguais antes e depois). **Quem republicar um Lab a partir de uma só dessas frentes retira a outra.**

Conferência por SHA-256: o distribuído é idêntico à composição. No Central difere só `assets/modulos/covers/manifest.json`, que já diferia antes.

### Provas no MariaDB real (`wait_timeout` global de 10 s)

| Prova | Resultado |
| --- | --- |
| Tarefa de 14 s sob a trava, **sem** a sessão longa | `2006 server has gone away` no `UPDATE` e no `RELEASE_LOCK`: o incidente reproduzido, agora com `registrada=false` |
| A mesma tarefa, **com** a sessão longa | sessão em 28800, global segue em 10; resultado gravado e conexão viva |
| Segundo processo durante a tarefa | `null` (ocupada), duas vezes |
| Conexão encerrada (`KILL`) antes da trava | `erro`, `executada=false`, "Banco de dados indisponivel…"; a tarefa não roda |
| Conexão encerrada durante a tarefa | `registrada=false` |
| 8 processos gravando 500 linhas cada | 4000 linhas, nenhuma perdida ou misturada |

### Tick real no distribuído, com estado (600 s) e sessão (900 s) vencidos naturalmente

`cron.php tarefa=scheduling-expirar`, acompanhado por `strace`:

| Horário | Evento |
| --- | --- |
| 09:04:00.911 | `SET SESSION wait_timeout` |
| 09:04:00.912 | `GET_LOCK` |
| 09:04:00.926 | `UPDATE cron_tarefas` |
| 09:04:00.927 | `RELEASE_LOCK` |
| 09:04:00.940 | primeira conexão com o Central (`abrir`, `confirmar` e `estado`, todos 200) |

Um segundo tick, logo depois, não abriu nenhuma conexão com o Central. No Central, o cron agendado concluiu normalmente todos os ticks depois da publicação.

## Limites da validação

- A queda do Central durante a renovação foi provada só no PHPUnit, com transporte simulado.
- No distribuído rodou só `scheduling-expirar`; o usuário desse Lab não tem crontab.
- A mensagem de falha de banco do painel `admin-cron` foi provada em teste, não no navegador.

## Critérios de aceite

- [x] **CA-1** sessão elevada; SQLite/Demo sem efeito
- [x] **CA-2** contratação sem rede na trava, renovação no fim, primeira consulta preservada
- [x] **CA-3** `abrir` respeita o chamador; `confirmar` sempre menor
- [x] **CA-4** log sem perda em concorrência
- [x] **CA-5** ocupada × falha de banco; erro no `UPDATE`
- [x] **CA-6** testes, suíte, Labs e recibo

## Pendências

1. **Humano/Arquiteto:** autorizar push e release.
2. **Integração:** com a REQ-372 o código se mescla sem conflito, e só a `cli/demo-wasm.allowlist` conflita. Com ela ou com a REQ-374, recalcule os hashes LF das bibliotecas tocadas depois do merge e rode `DemoWasmBundleTest`; `modulo-distribuido-protocolo.php` muda nas duas frentes (REQ-372 e REQ-386).
3. **Depois da release:** atualizar Central e sites distribuídos. A `conn2flow-site:REQ-276` Parte B (`scheduling_expirar()`) segue fora deste lote.
4. **Observação, anterior ao lote:** o PHP 8.5 registra `E_DEPRECATED` de `PDO::MYSQL_ATTR_MULTI_STATEMENTS` no log do cron distribuído (`modulo-distribuido-protocolo.php:13`).

**Fechamento (2026-12-23):** `c4d90fbd` está na branch de integração `feat/integracao-core-pre-release` (merge `29f593fe0`), na `main` desde 2026-12-23 (`c8ba63c49`), sem release; a integração na `main` local citada acima não descreve a base `origin/main` deste pacote. Ver a [nota de consolidação](../reports/consolidacao-pre-release-core-2026-12-23.md).

Homologado provisoriamente em 2026-12-23 por decisão do Engenheiro Chefe; conferência humana pendente em [PENDENCIAS-HUMANAS-TEMAS.md](../PENDENCIAS-HUMANAS-TEMAS.md).
