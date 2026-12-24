---
id: "BATCH-446"
req: "REQ-436"
title: "Teto de peso dos temas, logo no Escuro e versão dos alvos de IA (BL-153, BL-154)"
status: "homologated-pending-human-check"
topology: "execution-architect"
autonomy: "autonomo_monitorado"
date: "2026-12-24"
author: "executor"
target_repo: "conn2flow"
summary_short: "Teto de peso, logo no Escuro e versão dos alvos de IA; publicado no Lab v3.1, falta a conferência humana."
summary_medium: "Revisão aprovada, suítes finais, commits locais sem push e Lab v3.1: o 1º deploy revelou um P1 de CSS, corrigido e publicado no 2º.
Homologação é do humano."
---

# BATCH-446 — REQ-436 (higiene P3)

> Numeração original REQ-431/BATCH-441 nos commits `19866cc03`, `940a9ff7b`, `a6e203472` e `3db7df968`. Renumerada na integração (REQ-437), porque o Sistema já usava os dois números.

[REQ-436](../human-requests/temas/req-436.md). Mesma branch e worktree do [BATCH-440](BATCH-440.md).

## 1. O que entrou

- **Teto de 600 KB** para a soma do CSS de temas emitido no painel. Ao passar, saem temas de projeto do fim do catálogo; nunca saem o Original, o tema em uso, o padrão nem as bases de quem fica. No site só um tema é emitido.
- **Aviso na compilação** (`THEMES_CSS_GRANDE`) quando um tema vindo de arquivo passa do limite individual. A compilação não cai.
- **Logo de projeto** com o nome do padrão volta a ser legível no Escuro: o servidor marca o logo padrão no HTML, em vez de o CSS decidir pelo endereço.
- **`AlvosIaData.json`:** a versão só sobe quando o conteúdo muda.

## 2. Arquivos

`gestor/bibliotecas/aparencias.php`, `gestor/bibliotecas/site-logo.php`, `gestor/assets/global/acesso-aparencia.css`, layouts `layout-pagina-sem-permissao-tailwind` (pt-br e en), `gestor/controladores/agents/arquitetura/atualizacao-dados-recursos.php`, `tests/Unit/PHP/Req436PesoTemasTest.php`, `Req436GeradorTest.php`, `Req436LogoTest.php` e `tests/E2E/req436-logo.spec.js`.

## 3. Revisão independente

Aprovada na primeira passada e na reconferência, junto com o [BATCH-440](BATCH-440.md). Sem P1 ou P2.

## 4. Aceite

- [x] Teto da soma, preservando o tema em uso e o Original, e aviso na compilação.
- [x] Logo de projeto legível no Escuro ([BL-153](../backlog/temas/BL-153-logo-projeto-nome-padrao-escuro.md)).
- [x] Versão dos alvos de IA só sobe com mudança ([BL-154](../backlog/BL-154-versao-alvos-ia-sobe-a-cada-geracao.md)).
- [x] Revisão independente.
- [x] Suítes completas, derivados e `cli/demo-wasm.allowlist`.
- [ ] Homologação humana ([roteiro](../PENDENCIAS-HUMANAS-TEMAS.md)).

## 5. Evidências

| Item | Valor |
| --- | --- |
| Preflight da REQ | código 0 |
| Suítes completas | PHPUnit 3420 testes, 0 falhas, 12 pulados; Vitest 1882 passam, 2 pulados; pytest 44; Playwright 477: 467 passam e 10 pulados antes da correção; depois dela, 467 passam, 9 pulados e 1 oscilação |
| Derivados e `cli/demo-wasm.allowlist` | gerados e nos commits; o allowlist mudou de novo na correção `a6e203472` |
| Commits | `19866cc03`, `940a9ff7b`, `a6e203472`; locais, sem push |
| Deploy no Lab e provas | 1º deploy em 24/12/2026, 12:19:55 a 12:20:44, uma execução de `project:update-all`, código 0, só no Lab v3.1. Cópia em `/home/u11/backup-onda-9` (contém segredos, não sai do Lab); logo no Escuro 31/31. 2º deploy em 24/12/2026, 13:49:33 a 13:50:18, código 0, autorizado pelo Engenheiro Chefe ([BATCH-440](BATCH-440.md)) |
