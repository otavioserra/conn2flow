---
id: BATCH-326
title: "REQ-317 — Isolamento do acesso direto a módulos distribuídos no Central"
status: implemented-pending-review
date: "2026-12-01"
author: executor
target_repo: conn2flow
request: REQ-317
topology: dupla
autonomy: autonomo_monitorado
summary_short: "O Central bloqueia acesso direto de perfis de clientes aos módulos distribuídos e limita o iframe à instalação e ao módulo do contexto."
---

# BATCH-326 — REQ-317

Core `conn2flow`, raiz `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow`, branch `feat/req-317-isolamento-acesso-direto-central-distribuido` sobre `00a6ee3b` (REQ-316). Categoria A, topologia dupla, autonomia `autonomo_monitorado`. [REQ-317](../human-requests/req-317.md)

## Implementação

- A política usa o catálogo e as listas explícitas de módulos e perfis com acesso direto. O roteador valida a rota e o módulo da página antes do despacho. AJAX e API devolvem HTTP 403 JSON para recusa de perfil autenticado. A lista compartilhada do menu e do Dashboard omite os módulos recusados mesmo quando o perfil tem o vínculo no banco.
- O contexto do iframe é vinculado ao módulo e à instalação. A sessão normal do iframe deve corresponder ao usuário do ticket. O canal trata tabelas de negócio do catálogo fora da lista da instalação como recusadas, inclusive quando combinadas com tabelas remotas autorizadas.
- O Core aceita `central_direct_modules` no catálogo e permite sobrescrever a lista no ambiente. O Central do Lab recebeu a exceção `marketplace` por configuração local.

## Validação automatizada

- PHPUnit focado, 29 testes e 185 asserções. A matriz exercitou perfil `cloud-pro`, administrador, exceções, página, AJAX, API, contexto vencido ou de outro módulo e recusa de consulta a tabela fora da lista da instalação.
- PHPUnit em exportação LF, 2.150 casos registrados e 23.092 asserções na suíte principal, com 6 skips e 8 depreciações. `TailwindRecursosTest` passou separado, com 28 testes e 2.309 asserções. As duas execuções saíram com código 0.
- O Vitest do lote base REQ-316 passou com 746 testes em 67 arquivos. A REQ-317 alterou código PHP, configuração e documentação.

## Lab

- `manager:update-all --transport=ssh --skip-css --no-wait` concluiu nos destinos `conn2flow-site-local` e `conn2flow-site-distribuido-lab`, em sequência, depois da publicação da REQ-169. A origem foi uma exportação do índice Git, com o config de desenvolvimento ajustado para apontar para a própria exportação. Os hashes de `gestor.php` e do protocolo publicados conferiram nos dois destinos.
- O navegador recebeu HTTP 403 nas páginas e no AJAX de `orders`, `products`, `subscriptions` e `gateways-pagamentos` usando `distribuido@conn2flow.local` com perfil `cloud-pro`. Os quatro módulos ficaram ausentes do menu e do Dashboard. As três exceções e Pedidos para o administrador retornaram HTTP 200.
- Pedidos e Produtos abriram no iframe com HTTP 200 e a janela principal permaneceu no cliente. O AJAX listou zero pedidos e um produto. O log da instalação do cliente confirmou três respostas HTTP 200 de `orders/db` e três de `products/db` durante a execução, às 17:18:15 de 2026-12-01. [Resultado](../validation/req317/e2e-central.json)
- A sessão de navegador e o OAuth distribuído de validação foram emitidos para o Lab com expiração de 15 minutos. O roteiro verifica o acesso de um titular já autenticado. [Roteiro](../validation/req317/e2e-central.cjs)

## Relatório da rodada

O cwRsync não abriu a origem sob o alias `/tmp` do Git Bash. Realocar a exportação para um caminho absoluto do Windows fora desse alias permitiu ao pipeline sincronizar os dois alvos. O gerador de cookies foi adaptado na pasta temporária para localizar o titular pelo e-mail exato, emitir sessão curta e preservar tokens existentes. O mesmo cuidado foi aplicado ao fixture OAuth.

A skill `c2f-shell-and-windows-traps` cobre caminhos cwRsync do Windows. O caso do alias `/tmp` e a seleção exata de usuários pelo gerador são pontos de melhoria reproduzíveis para o roteiro de Lab.

## Continuidade

Revisão do Macro-Arquiteto e homologação humana pendentes.
