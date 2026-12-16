---
id: "BATCH-350"
title: "Camadas do overlay e layout público do projeto"
status: "homologated"
date: "2026-12-08"
author: "executor"
target_repo: "conn2flow"
summary_short: "Core separa a autoria do overlay e do projeto e aplica o layout público nas rotas distribuídas."
summary_medium: "Lab com três alvos atualizados, ciclo SnapPhoton sem choques e configuração íntegra. PHPUnit e Vitest concluídos."
---

# BATCH-350 — REQ-342

- Repositório `conn2flow` em `C:\Users\otavi\OneDrive\Documentos\GIT\conn2flow`. Branch `feat/req-342-overlay-camadas-e-layout-publico-projeto` a partir de `main` em `577cd2a7`.
- Requisição [REQ-342](../../../human-requests/req-342.md). Topologia dupla e modo autônomo monitorado. Coordenação com [BATCH-178 do Site](../../../../../conn2flow-site/memory/implementation/BATCH-178.md).

## Entrega

- [x] Carregar o bootstrap distribuído antes do bootstrap do projeto, inclusive em instalações sem projeto próprio.
- [x] Separar os manifestos de instalação. A proveniência do overlay legado orienta a transição. A lista de autoria do projeto inclui os caminhos de `resources/` mesmo quando o ZIP envia somente as sementes. O overlay usa os dados do pacote na sincronização.
- [x] Aplicar `project-public-layout` ao fallback das rotas distribuídas elegíveis, com as permissões originais, a edição manual e o CSS pré-compilado preservados. Os layouts administrativos continuam definidos pelas respectivas páginas.
- [x] Publicar o Core por `manager:update-all --transport=ssh --skip-css` em `conn2flow-site-local`, `conn2flow-site-distribuido-lab` e `snapphoton-local`. Os três pipelines terminaram com saída 0 e zero falhas de publicação em `dist/`.

## Evidências

| Verificação | Resultado |
| --- | --- |
| PHPUnit completo em checkout LF no Lab | 2.333 testes, 31.333 asserções, zero falhas. Inclui `Req342ConfigProjetoTest`, `InstalacaoManifestoTest`, `TailwindRecursosTest` e `DemoWasmBundleTest`. A suíte registrou cinco skips e depreciações |
| Vitest | 791 testes em 74 arquivos, todos passaram |
| Ciclo do SnapPhoton no Lab | `api-20261208-141905-db9f` → `api-20261208-141939-a2e0` → `api-20261208-141959-31ee`. Zero choques nas três etapas |
| SHA-256 de `config-project.php` nas três leituras | `ce5caa70a72461016943f74b557598f2443b0a93097aee5f3c19dd5de78818b0` |
| Chromium | 10 verificações a 1280 e 390 px. Cabeçalho e rodapé oficiais no SnapPhoton. CTA entre 6,66:1 e 12,81:1 e `cursor: pointer`. Sem rolagem horizontal nem erros de aplicativo no teste isolado |

O artefato do navegador intercepta requisições externas. A sondagem anterior registrou HTTP 403 do VisitorAPI e tentativas de telemetria para fora do Lab. O carregamento dos serviços externos ficou fora do aceite visual. As validações e publicações do aplicativo ficaram restritas aos três domínios `.local`.

Commits de código `90324bcd`, `8a784998`, `2cf03411` e `d668a755`. Homologada pelo Arquiteto e pelo operador humano em 2026-12-08 e integrada na `main`.
