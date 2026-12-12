---
title: "CLI: Commands tailwind"
description: "Reference for tailwind commands registered in the c2f console."
section: reference
sources:
  - cli/src/Console/Application.php
  - cli/src/Commands/TailwindFixSpacingCommand.php
verified_at: 7dce22e9
---

# CLI: Commands tailwind

The `tailwind:fix-spacing` command replaces Tailwind classes with arbitrary values by the canonical forms the linter suggests. Each block below reproduces the command's own help (`php cli/c2f.php <command> --help`); the text around it explains when to use it and what to expect.

## `tailwind:fix-spacing`

Use it when the editor flags many canonical class suggestions in a resource folder. Source: `cli/src/Commands/TailwindFixSpacingCommand.php`.

```text
Usage: c2f tailwind:fix-spacing [--target=../target-folder]

Normalizes arbitrary tailwind classes into canonical project tokens.
```

The command runs the `fix-tailwind-spacing.js` script with `--replace` and `--apply-config`: it replaces, for example, `w-[500px]` with `w-125`, `bg-gradient-to-r` with `bg-linear-to-r` and `flex-shrink-0` with `shrink-0`, and adds the spacing tokens to the target's `tailwind.config.js` (saving a `tailwind.config.js.bak` copy first). Each changed file is listed in the output.

> [!WARNING]
> Files are rewritten in place, with no simulation. Run it with a clean Git tree, so you can review and undo, and always pass `--target`: without it, the command uses a default folder defined in the code.
