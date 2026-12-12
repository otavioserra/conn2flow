---
title: "CLI: Comandos page"
description: "Referência dos comandos page registrados no console c2f."
section: reference
sources:
  - cli/src/Console/Application.php
  - cli/src/Commands/PageInspectCommand.php
verified_at: 7dce22e9
---

# CLI: Comandos page

O comando `page:inspect` abre uma página num navegador sem interface (Playwright) e devolve o que aconteceu nela: status, erros de console, estilos calculados e, se pedido, uma captura de tela. Cada bloco abaixo reproduz a ajuda do próprio comando (`php cli/c2f.php <comando> --help`); o texto em volta explica quando usar e o que esperar.

## `page:inspect`

Use para conferir uma página depois de uma mudança sem abrir o navegador, ou para investigar um elemento que aparece com o estilo errado. Código: `cli/src/Commands/PageInspectCommand.php`.

```text
Usage: c2f page:inspect <url_or_route> [options]

Options:
  --project=ID              Project ID (resolves base URL from environment.json)
  --selector="sel1,sel2"    CSS selectors to inspect in the mounted DOM
  --computed="prop1,prop2"  CSS properties to extract (e.g. display,opacity)
  --screenshot[=PATH]       Capture screenshot (default: temp/inspect-screenshot.png)
  --cookies=PATH            Cookie jar path (default: temp/agent-cookies.txt if exists)

Output: JSON with status, url, consoleErrors, elements, screenshotPath
```

O comando precisa do Node.js e do Playwright instalados; sem o Node, termina com erro. Com `--project`, a rota é resolvida pela URL do projeto no `environment.json`. Para rotas que exigem login, gere antes os cookies com o [`auth:cookie`](auth.md): o arquivo padrão `temp/agent-cookies.txt` é usado automaticamente quando existe. A saída é um JSON; confira `consoleErrors` para ver erros de JavaScript.
