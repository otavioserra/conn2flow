# Validação arquivada — BATCH-408 a 410

Movidos de [VALIDATION-CHECKLIST.md](../VALIDATION-CHECKLIST.md) em 2026-12-23, na onda 6. Itens em aberto continuam pendentes; o arquivamento não homologa.

## BATCH-410 — REQ-400

- [x] Tema Escuro com contraste mínimo na folha: texto 5,40:1, campo 4,10:1 e foco 7,81:1.
- [x] Revisão independente: reprovada na 1ª (texto do autor a 1,23:1) e aprovada na releitura; 305 E2E e 6 pulados, Vitest 1.652 e 2 pulados, PHPUnit de temas 169 sem falhas e 1 pulado, 12 de 12 mutações.
- [x] Pipeline no Lab duas vezes com código 0; a segunda sem mudança de tabela.
- [x] Falha intermitente da Busca apurada: POST perdido, causa provável (não provada) no Windows sob carga; produto sem defeito; 30 de 30.
- [x] Fundo branco de iframes no Escuro corrigido (`b43871bef`), revisão aprovada e pipeline com código 0.
- [x] Linux em `65fae2ad8`: as 3 falhas ocorrem iguais na base `230be6545`.
- [ ] Rodada Linux final sobre `b43871bef` (ver BATCH-410).
- [x] Causa da falha de `demo-wasm.spec.js:225` apurada e resolvida no [BATCH-425](../../implementation/BATCH-425.md).
- [ ] Painel no Lab, MariaDB e impressora real.
- [ ] Homologação formal.

[Relatório](../../implementation/BATCH-410.md)

## BATCH-409 — REQ-399

- [x] 112 pares da folha do Claro sem contraste abaixo do limite; foco reforçado após a revisão.
- [x] Recurso desligado e Original iguais à base em 16 de 16 comparações; 14 de 14 mutações.
- [x] Preferência em MySQL 8 descartável; 2 rodadas do pipeline com código 0.
- [ ] Gravar pela topbar e pelo perfil no painel do Lab; MariaDB.
- [ ] Homologação formal.

[Relatório](../../implementation/BATCH-409.md)

## BATCH-408 — REQ-398

- [x] Nomes acessíveis, estado anunciado e cores de reserva sem `color-mix`.
- [x] Público, desligado e Original iguais à base na tela e na impressão emulada.
- [x] Revisão independente aprovada.
- [ ] PDF.js 3.11.174 e tela real do produto.
- [ ] Homologação formal.

[Relatório](../../implementation/BATCH-408.md)
