---
id: "BATCH-441"
req: "REQ-431"
title: "Teto de peso dos temas, logo no Escuro e versão dos alvos de IA (BL-153, BL-154)"
status: "in-progress"
topology: "execution-architect"
autonomy: "autonomo_monitorado"
date: "2026-12-24"
author: "executor"
target_repo: "conn2flow"
summary_short: "Teto de 600 KB, aviso na compilação, logo de projeto no Escuro e versão estável dos alvos de IA; publicação pendente."
summary_medium: "Implementado e revisado na branch feat/req-430-431-temas-onda-9. Suítes completas, derivados, commits, publicação no Lab v3.1 e homologação pendentes."
---

# BATCH-441 — REQ-431 (higiene P3)

[REQ-431](../human-requests/temas/req-431.md). Mesma branch e worktree do [BATCH-440](BATCH-440.md).

## 1. O que entrou

- **Teto de 600 KB** para a soma do CSS de temas emitido no painel. Ao passar, saem temas de projeto do fim do catálogo; nunca saem o Original, o tema em uso, o padrão nem as bases de quem fica. No site só um tema é emitido.
- **Aviso na compilação** (`THEMES_CSS_GRANDE`) quando um tema vindo de arquivo passa do limite individual. A compilação não cai.
- **Logo de projeto** com o nome do padrão volta a ser legível no Escuro: o servidor marca o logo padrão no HTML, em vez de o CSS decidir pelo endereço.
- **`AlvosIaData.json`:** a versão só sobe quando o conteúdo muda.

## 2. Arquivos

`gestor/bibliotecas/aparencias.php`, `gestor/bibliotecas/site-logo.php`, `gestor/assets/global/acesso-aparencia.css`, layouts `layout-pagina-sem-permissao-tailwind` (pt-br e en), `gestor/controladores/agents/arquitetura/atualizacao-dados-recursos.php`, `tests/Unit/PHP/Req431PesoTemasTest.php`, `Req431GeradorTest.php`, `Req431LogoTest.php` e `tests/E2E/req431-logo.spec.js`.

## 3. Revisão independente

Aprovada na primeira passada e na reconferência, junto com o [BATCH-440](BATCH-440.md). Sem P1 ou P2.

## 4. Aceite

- [x] Teto da soma, preservando o tema em uso e o Original, e aviso na compilação.
- [x] Logo de projeto legível no Escuro ([BL-153](../backlog/temas/BL-153-logo-projeto-nome-padrao-escuro.md)).
- [x] Versão dos alvos de IA só sobe com mudança ([BL-154](../backlog/BL-154-versao-alvos-ia-sobe-a-cada-geracao.md)).
- [x] Revisão independente.
- [ ] Suítes completas, derivados e `cli/demo-wasm.allowlist` gerados uma única vez: pendente.
- [ ] Homologação humana ([roteiro](../PENDENCIAS-HUMANAS-TEMAS.md)).

## 5. Evidências

| Item | Valor |
| --- | --- |
| Preflight da REQ | código 0 |
| Suítes completas | pendente |
| Derivados | pendente |
| Commits | pendente |
| Deploy no Lab e provas | pendente (publicação única, [BATCH-440](BATCH-440.md)) |
