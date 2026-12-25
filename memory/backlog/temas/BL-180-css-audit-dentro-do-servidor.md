---
id: "BL-180"
title: "c2f css:audit não funciona dentro do servidor"
status: "BACKLOG"
date: "2026-12-25"
author: "executor"
target_repo: "conn2flow"
summary_short: "Na instalação publicada, o comando procura o script em gestor/ dentro do próprio Gestor e termina com erro."
---

# BL-180 — `c2f css:audit` não funciona dentro do servidor

Numa instalação publicada, a raiz do `c2f` já é a pasta do Gestor. O comando soma `gestor/` a essa raiz e não acha o script:

```text
CSS audit script not found at: <instalação>/gestor/controladores/agents/arquitetura/css-auditoria.php
```

- **Onde:** `CssAuditCommand::execute()`, em `cli/src/Commands/CssAuditCommand.php`. O valor padrão de `--gestor` supõe a mesma pasta. O trecho é anterior à REQ-440.
- **Visto em:** dev1, 2026-12-25.
- **Contorno usado:** na pasta do Gestor, `php controladores/agents/arquitetura/css-auditoria.php --gestor=<caminho do Gestor>`.
- **Não verificado:** a auditoria a partir do repositório, por SSH, depois desta mudança.

Origem: [BATCH-450](../../implementation/BATCH-450.md).

## Próxima ação

Reconhecer os dois formatos de pasta. O `css:rebuild` já funciona dentro do servidor e serve de modelo. Cobrir com teste.
