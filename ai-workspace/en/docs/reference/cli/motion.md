---
title: "CLI: Commands motion"
description: "Reference for motion commands registered in the c2f console."
section: reference
sources:
  - cli/src/Console/Application.php
  - cli/src/Commands/MotionCommand.php
verified_at: 7dce22e9
---

# CLI: Commands motion

The `motion:*` commands read and change the operating system animation preference, the same one browsers expose as `prefers-reduced-motion`. They let you test how the site behaves for people who ask for less motion. Each block below reproduces the command's own help (`php cli/c2f.php <command> --help`); the text around it explains when to use it and what to expect.

## `motion:status`

`motion:status` shows the current state; `motion:on`, `motion:off` and `motion:toggle` turn animations on, off or flip them. Use them when testing animations and page accessibility. Source: `cli/src/Commands/MotionCommand.php`.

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

It works on Windows (through the system API), on Linux with GNOME (`gsettings`) and on macOS (`defaults`, `reduceMotion` preference). On other platforms the command warns and does nothing. The change applies to the whole system, not only the browser: remember to restore the previous state after testing.
