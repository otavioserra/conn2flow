---
title: "CLI: Comandos motion"
description: "Referência dos comandos motion registrados no console c2f."
section: reference
sources:
  - cli/src/Console/Application.php
  - cli/src/Commands/MotionCommand.php
verified_at: 7dce22e9
---

# CLI: Comandos motion

Os comandos `motion:*` leem e mudam a preferência de animação do sistema operacional, a mesma que os navegadores expõem como `prefers-reduced-motion`. Servem para testar como o site se comporta para quem pede menos movimento. Cada bloco abaixo reproduz a ajuda do próprio comando (`php cli/c2f.php <comando> --help`); o texto em volta explica quando usar e o que esperar.

## `motion:status`

`motion:status` mostra o estado atual; `motion:on`, `motion:off` e `motion:toggle` ligam, desligam ou invertem as animações. Use ao testar animações e a acessibilidade de uma página. Código: `cli/src/Commands/MotionCommand.php`.

```text
Usage:
  c2f motion:status
  c2f motion:on
  c2f motion:off
  c2f motion:toggle

Controls the operating-system animation preference read by browsers as
prefers-reduced-motion. Reload the browser tab (F5) after changing the state.

Aliases:
  motion:get, anim:status, anim:on, anim:off, anim:toggle
```

Funciona no Windows (pela API do sistema), no Linux com GNOME (`gsettings`) e no macOS (`defaults`, preferência `reduceMotion`). Em outra plataforma, o comando avisa e não faz nada. A mudança vale para o sistema todo, não só para o navegador: lembre de voltar ao estado anterior depois do teste.
