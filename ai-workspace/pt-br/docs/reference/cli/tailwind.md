---
title: "CLI: Comandos tailwind"
description: "Referência dos comandos tailwind registrados no console c2f."
section: reference
sources:
  - cli/src/Console/Application.php
  - cli/src/Commands/TailwindFixSpacingCommand.php
verified_at: 7dce22e9
---

# CLI: Comandos tailwind

O comando `tailwind:fix-spacing` troca classes Tailwind com valores arbitrários pelas formas canônicas que o lint sugere. Cada bloco abaixo reproduz a ajuda do próprio comando (`php cli/c2f.php <comando> --help`); o texto em volta explica quando usar e o que esperar.

## `tailwind:fix-spacing`

Use quando o editor acusa muitas sugestões de classe canônica numa pasta de recursos. Código: `cli/src/Commands/TailwindFixSpacingCommand.php`.

```text
Usage: c2f tailwind:fix-spacing [--target=../target-folder]

Normalizes arbitrary tailwind classes into canonical project tokens.
```

O comando roda o script `fix-tailwind-spacing.js` com `--replace` e `--apply-config`: troca, por exemplo, `w-[500px]` por `w-125`, `bg-gradient-to-r` por `bg-linear-to-r` e `flex-shrink-0` por `shrink-0`, e acrescenta os tokens de espaçamento ao `tailwind.config.js` do alvo (guardando antes uma cópia `tailwind.config.js.bak`). Cada arquivo alterado aparece na saída.

> [!WARNING]
> Os arquivos são reescritos direto, sem simulação. Rode com a árvore limpa no Git, para poder revisar e desfazer, e informe sempre `--target`: sem ele, o comando usa uma pasta padrão definida no código.
