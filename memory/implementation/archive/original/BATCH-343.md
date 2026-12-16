---
id: "BATCH-343"
title: "Paridade do iframe, Painel Premium e UI 3.0 em Arquivos"
status: "homologated"
date: "2026-12-03"
author: "executor"
target_repo: "conn2flow"
summary_short: "Refina o iframe e Arquivos, corrige permissões e desconexão e mostra o plano no Painel Premium."
summary_medium: "Implementação coordenada entre Core e Site para a REQ-334. Validação em Chromium e Firefox nos Labs."
---

# BATCH-343 — REQ-334

[Requisição aprovada](../../../human-requests/archive/original/req-334.md). Categorias A e C. Topologia dupla, modo autônomo monitorado.

- Core `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow`, base `4f6e2d98e` após a versão `gestor-v3.1.1`. Worktree `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow-req334`.
- Site `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow-site`, base `d74cac73`. Worktree `C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow-site-req334`.
- O operador autorizou as duas worktrees devido às edições locais existentes, incluindo alterações da REQ-332 no Core, e confirmou a publicação nos Labs.

## Checklist da execução

- [x] Ler a REQ-334 e abrir as duas branches a partir da `main`.
- [x] Implementar os seis itens no Core e no Site.
- [x] Recompilar e executar PHPUnit, Vitest e a guarda do overlay.
- [x] Publicar nos Labs e validar com Admin e Operador, em Firefox e Chromium.
- [x] Registrar commits, evidências e entrega ao Arquiteto Master.
- [ ] Revisão do Arquiteto Master e homologação humana.

## Rodada de 4 de dezembro

- Core publicado por SSH no Lab Central e no Lab Distribuído. Os dois pipelines encerraram após a publicação de `dist/` e desligaram a manutenção.
- Chromium e Firefox passaram em 16 verificações cada. Pedidos exibiu os ícones Lucide, fundo, tipografia e ações de listagem esperados. O acesso direto do Operador a Produtos exibiu o alerta traduzido no dashboard, sem iframe, após mover o carregamento do script do alerta para depois da resolução do layout.
- No Painel Premium, a conta de teste mostrou `Cloud Pro` em PT-BR e EN. A pausa global bloqueou o Operador, inclusive no iframe já aberto. A reconexão pelo Admin restaurou o acesso. A conta encerrada exibiu o aviso dentro do iframe, sem estado verde, e abriu a regularização em outra aba. As 11 navegações enquadradas por navegador retornaram `frame-ancestors` compatível e não emitiram `X-Frame-Options`. O estado inicial da conta de teste foi restaurado.
- Arquivos passou em 16 verificações de navegador, Lab, idioma e largura. O botão ficou a 37,5 px da barra de progresso e a largura da página coincidiu com a do viewport em 1280 e 390 px.
- O build do Site conferiu 0 arquivos divergentes e 0 pendências. O PHPUnit do Site passou em 285 testes e 6.168 asserções. O Vitest passou em 775 testes no Core e 132 no Site.
- O PHPUnit completo do Core passou em 2.250 testes com 26.295 asserções, sem falhas ou testes ignorados. A execução da revisão `6d690de9` usou MariaDB isolado por socket, com os testes de banco habilitados. O PHP reportou cinco depreciações e o PHPUnit reportou quatro.
- O pipeline do Site concluiu com HTTP 200 nos dois alvos. Snapshots `api-20261204-083828-dc86` (Central) e `api-20261204-083922-43da` (Distribuído). O Central preservou o ZIP anterior do overlay no deploy. A resolução do choque de arquivo `4610` aplicou a revisão conferida no build. O SHA-256 remoto coincidiu com o ZIP local.
- O deploy do Site precisou do perfil de login do Git Bash para localizar o 7-Zip. As duas primeiras tentativas pararam antes do upload. As revisões do alerta PHP foram publicadas com `--skip-css` após o rebuild completo do Core nos dois Labs.

[Resultados por navegador](../../../validation/req334-lab.json) · [Critérios de aceite](../../../validation/VALIDATION-CHECKLIST.md#batch-343--req-334)

## Commits da implementação

- Core `1037af4d`, `b855f0b9` e `6d690de9` na branch `feat/req-334-refinos-iframe-painel-premium-e-arquivos`.
- Site `79a08cb5` e `e67ba24d` na branch `feat/req-334-painel-premium-plano-e-desconexao`.

## Entrega ao Arquiteto Master

REQ-334 e BATCH-343 seguem para revisão em topologia dupla, no modo autônomo monitorado. As raízes, worktrees e branches acima identificam a origem dos diffs. Os seis itens passaram pela validação técnica nos Labs. A revisão do Arquiteto e a homologação humana seguem pendentes.
