---
title: "CLI: Commands page"
description: "Reference for page commands registered in the c2f console."
section: reference
sources:
  - cli/src/Console/Application.php
  - cli/src/Commands/PageInspectCommand.php
verified_at: 7dce22e9
---

# CLI: Commands page

The `page:inspect` command opens a page in a headless browser (Playwright) and returns what happened on it: status, console errors, computed styles and, if asked, a screenshot. Each block below reproduces the command's own help (`php cli/c2f.php <command> --help`); the text around it explains when to use it and what to expect.

## `page:inspect`

Use it to check a page after a change without opening the browser, or to investigate an element that shows up with the wrong style. Source: `cli/src/Commands/PageInspectCommand.php`.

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

The command needs Node.js and Playwright installed; without Node it fails. With `--project`, the route is resolved against the project URL in `environment.json`. For routes that require login, generate the cookies first with [`auth:cookie`](auth.md): the default `temp/agent-cookies.txt` file is picked up automatically when present. The output is JSON; check `consoleErrors` for JavaScript errors.
