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
| BATCH-440 | homologated-pending-human-check | REQ-430 · Temas de site público, aba Temas e guia (BL-155, BL-156) | Suítes finais; publicado no Lab v3.1 em 24/12 (dois deploys) | [BATCH-440.md](BATCH-440.md); commits locais sem push |
| BATCH-441 | homologated-pending-human-check | REQ-431 · Teto de peso, logo no Escuro e versão dos alvos de IA (BL-153, BL-154) | Suítes finais; publicado no Lab v3.1 em 24/12 (dois deploys) | [BATCH-441.md](BATCH-441.md); commits locais sem push |
| BATCH-438 | homologated-pending-human-check | REQ-428 · Fontes instaladas no servidor e aparência no acesso público (BL-098) | Suítes completas sem falha; publicado no Lab v3.1 em 24/12 | [BATCH-438.md](BATCH-438.md); commits `231ccd889` a `c87aea16d`, sem push |
| BATCH-439 | homologated-pending-human-check | REQ-429 · Escala de texto, contraste elevado e rádios das listas (BL-107) | Suítes completas sem falha; publicado no Lab v3.1 em 24/12 | [BATCH-439.md](BATCH-439.md); commits `231ccd889` a `c87aea16d`, sem push |
| BATCH-437 | in-progress | REQ-427 · Motor de aparência: base herdada, fontes, limites e volta segura | Vitest completo sem falhas; PHPUnit completo só falha nos derivados a gerar; Lab pendente | [BATCH-437.md](BATCH-437.md) |
| BATCH-433 | homologated-pending-human-check | REQ-423 · Rolagem lateral no perfil em 393 px (BL-119) | Bateria Linux e pipeline do v3.1 com código 0 | [BATCH-433.md](BATCH-433.md); commit `3f090e44c` |
| BATCH-434 | homologated-pending-human-check | REQ-424 · 403 em widget-render e troca de idioma com várias abas (BL-120) | Bateria Linux e pipeline do v3.1 com código 0 | [BATCH-434.md](BATCH-434.md); commits `ca5a6f321` a `26f9f0a0b` |
| BATCH-435 | homologated-pending-human-check | REQ-425 · Persistência de preferências em SQLite (BL-118) | Bateria Linux e pipeline do v3.1 com código 0 | [BATCH-435.md](BATCH-435.md); commit `7bbb7a854` |
| BATCH-400 | investigated-pending-human-decision | REQ-390 · recuperação das quatro tabelas sem idioma; só investigação e proposta | Sete cenários reproduzidos em SQLite; sem mudança de produto | [BATCH-400.md](BATCH-400.md) |
| BATCH-430 | homologated-pending-human-check | REQ-420 · papéis públicos opcionais `--c2fc-acao-sobre` e `--c2fc-lateral-foco`; foco do Claro acima de 3:1 | Borda em foco 3,22; tema antigo sem os papéis igual | [BATCH-430.md](BATCH-430.md); commit `776c00256` |
| BATCH-429 | homologated-pending-human-check | REQ-419 · janela `?paginaIframe=sim` segue o tema quando o layout original aderiu | `req419` 11 de 11; Lab sem defeito na janela de imagens | [BATCH-429.md](BATCH-429.md); commit `e694139cc` |
| BATCH-428 | homologated-pending-human-check | REQ-418 · cartão com imagem sem cor visível no Escuro | Original, Claro e Clássico idênticos | [BATCH-428.md](BATCH-428.md); commit `67e13f268` |
| BATCH-427 | homologated-pending-human-check | REQ-417 · botão de selecionar arquivo legível em hover no Escuro | Contraste 1,67 para 9,97 | [BATCH-427.md](BATCH-427.md); commit `b0208522e` |
| BATCH-426 | homologated-pending-human-check | REQ-416 · menus e painéis da Editbar no Escuro por `--c2f-tb-*` | Pior texto 7,77; 20 comparações idênticas; pipeline e bateria Linux | [BATCH-426.md](BATCH-426.md); commit `95f2b53de` |

### Histórico arquivado

Resumo de 1 linha por arquivo histórico; linhas completas nos arquivos.

| Arquivo | Conteúdo |
| --- | --- |
| [archive/BATCH-INDEX-historico-temas-ate-BATCH-425.md](archive/BATCH-INDEX-historico-temas-ate-BATCH-425.md) | BATCH-425 (`homologated-pending-human-check`, linha completa), movido na abertura do BATCH-437 |
| [archive/BATCH-INDEX-historico-pre-release-ate-BATCH-411.md](archive/BATCH-INDEX-historico-pre-release-ate-BATCH-411.md) | BATCH-382, 396 e 411 (pacote pré-release, `homologated-pending-human-check`, linhas completas), movidos na abertura da onda 6 |
| [archive/BATCH-INDEX-historico-ate-BATCH-381.md](archive/BATCH-INDEX-historico-ate-BATCH-381.md) | BATCH-372 a 381 (linhas completas), movidos na consolidação pré-release; homologação conforme cada linha (377 e 381 `homologated`) |
| [archive/BATCH-INDEX-historico-temas-ate-BATCH-410.md](archive/BATCH-INDEX-historico-temas-ate-BATCH-410.md) | BATCH-383 e 397 a 410, temas das ondas 1 a 4 (`homologated-pending-human-check`, linhas completas), movidos no fechamento da onda 5 |
| [archive/BATCH-INDEX-historico-ate-BATCH-371.md](archive/BATCH-INDEX-historico-ate-BATCH-371.md) | BATCH-363 a 368, 370 e 371 (linhas completas), movidos na abertura dos BATCH-377 e BATCH-381 |
| [archive/BATCH-INDEX-historico-ate-BATCH-362.md](archive/BATCH-INDEX-historico-ate-BATCH-362.md) | BATCH-362 (linha completa), movido na poda do BATCH-375 |
| [archive/BATCH-INDEX-historico-ate-BATCH-361.md](archive/BATCH-INDEX-historico-ate-BATCH-361.md) | BATCH-354 a BATCH-361 (linhas completas) e o histórico anterior que estava neste índice até a poda do BATCH-372 |
| [archive/BATCH-INDEX-historico-ate-BATCH-352.md](archive/BATCH-INDEX-historico-ate-BATCH-352.md) | linhas completas até BATCH-352 (poda anterior) |
