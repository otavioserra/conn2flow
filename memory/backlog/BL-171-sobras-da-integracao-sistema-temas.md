---
id: "BL-171"
title: "Sobras da integração Sistema + Temas"
status: "IMPLEMENTED"
promoted_to: "REQ-439 (BATCH-449)"
date: "2026-12-24"
author: "architect"
target_repo: "conn2flow"
summary_short: "Achados menores da REQ-437 que não afetam o dev1: travas de update, fuso, limpeza de texto e índices."
---

# BL-171: sobras da integração Sistema + Temas (REQ-437)

**Situação em 2026-12-25:** parte técnica feita na [REQ-439](../human-requests/req-439.md) / [BATCH-449](../implementation/BATCH-449.md), com revisão e homologação pendentes. `[x]` feito, `[ ]` em aberto.

- [x] `update:core`, `update:rollback` e `update:resolve` chegam ao servidor pela API sem a trava de destino remoto. **Feito:** exigem `--confirmar-remoto`.
- [x] Chamar `deploy-project-v2.sh` ou `update-system.sh` direto pelo bash contorna a trava. `.vscode/tasks-en.json` e o `tasks.json` do Site ainda chamam scripts direto. **Feito nas tarefas**, que agora usam o `c2f`.
- [x] Validade do token de API (`gestor/bibliotecas/usuario.php:1378`) e `tempo_bloqueio` em `perfil-usuario.php` (linhas 2662, 4587 e 4871) usam `date()` do PHP e podem divergir da hora do banco. **Feito** na exibição.
- [x] `asset_version` usa bytes crus: checkout CRLF e LF geram versões diferentes. Normalizar em `atualizacao-versoes-assets.php`. **Feito.**
- [x] Comentário da migration `20261223210000_create_usuarios_administracao_table.php:34` cita produto privado. **Feito.**
- [ ] `BATCH-INDEX.md` tem mais de 10 lotes, e o `VALIDATION-CHECKLIST.md` recuperou seções já arquivadas.
- [ ] Tema Original com contrastes baixos: texto de exemplo, bordas e botão azul.
- [ ] `gestor/resources/.tailwind-build-manifest.json.bak-18364-8c908e` está versionado. Retirada só com confirmação humana (DEC-136). **Mantido.**

## Revisão final da trava remota (2026-12-24)

- [x] **`auth:cookie` (média, prioridade para segurança):** cria sessão de administrador em servidor remoto, por SSH, sem `--confirmar-remoto`. `cli/src/Commands/AuthCookieCommand.php:114`; alias `auth:generate`. Chamar `ProjectDestinationGuard::authorize()` antes do SSH. **Feito.**
- [x] **`css:rebuild --confirmar-remoto` sem projeto (baixa):** a flag segue para o Gestor local e dispensa a trava de banco externo. `CssRebuildCommand.php:82`. Só alcança outra máquina se o `.env` local apontar para banco remoto. **Feito:** a flag sem projeto é recusada.
- [x] **ID inexistente com a flag (baixa):** passa pela guarda em `project:deploy`, `project:update-system` e `project:sync-*`; os scripts recusam depois, sem usar o projeto padrão. **Feito:** a guarda recusa.
