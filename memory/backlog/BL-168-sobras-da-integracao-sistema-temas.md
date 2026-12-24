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
- Na trava, opção repetida vale a última: `--project=casa --project=remoto --confirmar-remoto` vai para `remoto`.
- Chamar `deploy-project-v2.sh` ou `update-system.sh` direto pelo bash contorna a trava. `.vscode/tasks-en.json` e o `tasks.json` do Site ainda chamam scripts direto.
- Validade do token de API (`gestor/bibliotecas/usuario.php:1378`) e `tempo_bloqueio` em `perfil-usuario.php` (linhas 2662, 4587 e 4871) usam `date()` do PHP e podem divergir da hora do banco.
- `asset_version` usa bytes crus: checkout CRLF e LF geram versões diferentes. Normalizar em `atualizacao-versoes-assets.php`.
- Comentário da migration `20261223210000_create_usuarios_administracao_table.php:34` cita produto privado.
- `BATCH-INDEX.md` tem mais de 10 lotes, e o `VALIDATION-CHECKLIST.md` recuperou seções já arquivadas.
- Tema Original com contrastes baixos: texto de exemplo, bordas e botão azul.
- `gestor/resources/.tailwind-build-manifest.json.bak-18364-8c908e` está versionado. Retirada só com confirmação humana (DEC-136).
