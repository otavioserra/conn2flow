---
id: "BL-168"
title: "Sobras da integração Sistema + Temas"
status: "DRAFT"
date: "2026-12-24"
author: "architect"
target_repo: "conn2flow"
summary_short: "Achados menores da REQ-437 que não afetam o dev1: travas de update, fuso, limpeza de texto e índices."
---

# BL-168: sobras da integração Sistema + Temas (REQ-437)

- `update:core`, `update:rollback` e `update:resolve` chegam ao servidor pela API sem a trava de destino remoto.
- Chamar `deploy-project-v2.sh` ou `update-system.sh` direto pelo bash contorna a trava. `.vscode/tasks-en.json` e o `tasks.json` do Site ainda chamam scripts direto.
- Validade do token de API (`gestor/bibliotecas/usuario.php:1378`) e `tempo_bloqueio` em `perfil-usuario.php` (linhas 2662, 4587 e 4871) usam `date()` do PHP e podem divergir da hora do banco.
- `asset_version` usa bytes crus: checkout CRLF e LF geram versões diferentes. Normalizar em `atualizacao-versoes-assets.php`.
- Comentário da migration `20261223210000_create_usuarios_administracao_table.php:34` cita produto privado.
- `BATCH-INDEX.md` tem mais de 10 lotes, e o `VALIDATION-CHECKLIST.md` recuperou seções já arquivadas.
- Tema Original com contrastes baixos: texto de exemplo, bordas e botão azul.
- `gestor/resources/.tailwind-build-manifest.json.bak-18364-8c908e` está versionado. Retirada só com confirmação humana (DEC-136).

## Revisão final da trava remota (2026-12-24)

- **`auth:cookie` (média, prioridade para segurança):** cria sessão de administrador em servidor remoto, por SSH, sem `--confirmar-remoto`. `cli/src/Commands/AuthCookieCommand.php:114`; alias `auth:generate`. Chamar `ProjectDestinationGuard::authorize()` antes do SSH.
- **`css:rebuild --confirmar-remoto` sem projeto (baixa):** a flag segue para o Gestor local e dispensa a trava de banco externo. `CssRebuildCommand.php:82`. Só alcança outra máquina se o `.env` local apontar para banco remoto.
- **ID inexistente com a flag (baixa):** passa pela guarda em `project:deploy`, `project:update-system` e `project:sync-*`; os scripts recusam depois, sem usar o projeto padrão.
