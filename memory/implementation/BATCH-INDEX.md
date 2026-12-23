# Batch Index

Este arquivo controla o estado dos batches do `conn2flow` no modelo SDD.

## Status usados aqui

- `complete`: batch fechado e validado
- `ready-for-intake`: próximo slice reservado, aguardando intake humano classificado
- `in-progress`: implementação em andamento
- `blocked`: depende de decisão, requisito ou validação adicional

## Batches

| Batch | Status | Escopo | Alvo de validação | Observações |
| --- | --- | --- | --- | --- |
| BATCH-411 | homologated-pending-human-check | REQ-401 · validação do navegador acha o campo por `name`, `id` ou `identificador` e vale no reenvio do editor | Três módulos provados no Lab v3.1; servidor sem mudança | [BATCH-411.md](BATCH-411.md); commit `3ff6dd3b2`; [consolidação](../reports/consolidacao-pre-release-core-2026-12-23.md) |
| BATCH-400 | investigated-pending-human-decision | REQ-390 · recuperação das quatro tabelas sem idioma; só investigação e proposta | Sete cenários reproduzidos em SQLite; sem mudança de produto | [BATCH-400.md](BATCH-400.md) |
| BATCH-430 | homologated-pending-human-check | REQ-420 · papéis públicos opcionais `--c2fc-acao-sobre` e `--c2fc-lateral-foco`; foco do Claro acima de 3:1 | Borda em foco 3,22; tema antigo sem os papéis igual | [BATCH-430.md](BATCH-430.md); commit `776c00256` |
| BATCH-429 | homologated-pending-human-check | REQ-419 · janela `?paginaIframe=sim` segue o tema quando o layout original aderiu | `req419` 11 de 11; Lab sem defeito na janela de imagens | [BATCH-429.md](BATCH-429.md); commit `e694139cc` |
| BATCH-428 | homologated-pending-human-check | REQ-418 · cartão com imagem sem cor visível no Escuro | Original, Claro e Clássico idênticos | [BATCH-428.md](BATCH-428.md); commit `67e13f268` |
| BATCH-427 | homologated-pending-human-check | REQ-417 · botão de selecionar arquivo legível em hover no Escuro | Contraste 1,67 para 9,97 | [BATCH-427.md](BATCH-427.md); commit `b0208522e` |
| BATCH-426 | homologated-pending-human-check | REQ-416 · menus e painéis da Editbar no Escuro por `--c2f-tb-*` | Pior texto 7,77; 20 comparações idênticas; pipeline e bateria Linux | [BATCH-426.md](BATCH-426.md); commit `95f2b53de` |
| BATCH-425 | homologated-pending-human-check | REQ-415 · cinco migrations que faltavam na allowlist do Demo WASM | Linux 8 de 8 e Windows 5 de 5; CI não executada | [BATCH-425.md](BATCH-425.md); commit `4efe8b7a1` |
| BATCH-396 | homologated-pending-human-check | REQ-386 · cron resiliente: `wait_timeout` da sessão, contratação distribuída sem rede na trava, prazos `confirmar` < `abrir`, `cron_log` por acréscimo e trava ocupada × falha de banco | PHPUnit LF 2967/0 falhas; dois Labs, tick rastreado por `strace` | [BATCH-396.md](BATCH-396.md); `c4d90fbd` na branch de integração `feat/integracao-core-pre-release`, na `main` desde 2026-12-23 (`c8ba63c49`), sem release |
| BATCH-382 | homologated-pending-human-check | REQ-372 · flag `site-toolbar-desabilitada` retira a Editbar só do pagamento embutido (iframe não editável); widgets do `/dashboard/` em 393 px: encolhimento vem da emulação do Chrome 159, dashboard sem alteração | PHPUnit `Req372` 7/7, Vitest 1551/1551, falha de `MemoryDualReq266Test` resolvida em `5f822bf0c`; Labs `conn2flow.local` e `distribuido-conn2flow.local`; pendentes: Editbar no quadro após deploy da REQ-270, iPhone físico e homologação humana | [BATCH-382.md](BATCH-382.md); commit `d153c723` na branch de integração, na `main` desde 2026-12-23 (`c8ba63c49`), sem release; par Site BATCH-258 |

### Histórico arquivado

Resumo de 1 linha por arquivo histórico; linhas completas nos arquivos.

| Arquivo | Conteúdo |
| --- | --- |
| [archive/BATCH-INDEX-historico-ate-BATCH-381.md](archive/BATCH-INDEX-historico-ate-BATCH-381.md) | BATCH-372 a 381 (linhas completas), movidos na consolidação pré-release; homologação conforme cada linha (377 e 381 `homologated`) |
| [archive/BATCH-INDEX-historico-temas-ate-BATCH-410.md](archive/BATCH-INDEX-historico-temas-ate-BATCH-410.md) | BATCH-383 e 397 a 410, temas das ondas 1 a 4 (`homologated-pending-human-check`, linhas completas), movidos no fechamento da onda 5 |
| [archive/BATCH-INDEX-historico-ate-BATCH-371.md](archive/BATCH-INDEX-historico-ate-BATCH-371.md) | BATCH-363 a 368, 370 e 371 (linhas completas), movidos na abertura dos BATCH-377 e BATCH-381 |
| [archive/BATCH-INDEX-historico-ate-BATCH-362.md](archive/BATCH-INDEX-historico-ate-BATCH-362.md) | BATCH-362 (linha completa), movido na poda do BATCH-375 |
| [archive/BATCH-INDEX-historico-ate-BATCH-361.md](archive/BATCH-INDEX-historico-ate-BATCH-361.md) | BATCH-354 a BATCH-361 (linhas completas) e o histórico anterior que estava neste índice até a poda do BATCH-372 |
| [archive/BATCH-INDEX-historico-ate-BATCH-352.md](archive/BATCH-INDEX-historico-ate-BATCH-352.md) | linhas completas até BATCH-352 (poda anterior) |
