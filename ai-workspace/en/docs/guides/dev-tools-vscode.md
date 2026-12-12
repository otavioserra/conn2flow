---
title: "Use Conn2Flow Dev Tools in VS Code"
description: "Set up and use the Conn2Flow Dev Tools extension panel in VS Code to browse SDD, run Core pipelines, manage projects and see diagnostics."
section: guides
sources:
  - .vscode/tasks.json
  - cli/src/Console/Application.php
  - cli/src/Commands/ModuleCreateCommand.php
verified_at: b1a69317
---

# Use Conn2Flow Dev Tools in VS Code

In this guide you will learn to use the **Conn2Flow Dev Tools** panel right inside VS Code to centralize everyday operations, without having to memorize long terminal commands.

The `conn2flow-tools` extension (maintained in `conn2flow-ai-workspace/vscode-extension/`) adds the Conn2Flow icon to the VS Code activity bar. In the current version of the tree (`src/providers/conn2flowTreeProvider.ts`, commit `a537050`), the panel organizes your flow into six sections: **Overview**, **SDD**, **Core**, **Projects**, **Diagnostics** and **Agents**. When the project has an actions manifest, an extra **Custom actions** section is shown as well.

## Step 1: Set the scope and the target

Before firing any operation, set the context in the **Overview** section:

- Pick the **SDD scope**, the **target project**, the **language**, the **topology** and the **autonomy** mode.
- The **SDD** section then offers direct shortcuts to `CURRENT.md`, specifications (`SPEC`), the validation checklist, requests, batches, decisions and handoffs of the selected scope.
- The **Projects** section requires an explicitly selected target to enable the update, Core/file sync and deploy shortcuts. If you need to act on another repository just once, the panel lets you switch projects without changing the whole configuration.

## Step 2: Run pipelines and follow diagnostics

With the target set, you can trigger the platform's main flows in a few clicks:

- **Core:** the `Update All` shortcut fires the manager's full pipeline, next to dedicated actions for resource compilation, auditing and CSS rebuilds. Release operations (manager and installer) go through a permission check and a guided run.
- **Diagnostics:** adapts its shortcuts to the type of target selected. In **Docker** environments it shows container status, Apache/PHP logs and log cleanup; in **VM** environments it replaces those actions with PHP and Nginx logs.
- **Agents:** gathers quick search, opening the documentation and the skills catalog.

The extension runs commands in VS Code's integrated tasks and terminals and opens interactive forms whenever an operation needs parameters.

> [!WARNING]
> Always review the target project and the selected action before confirming any deployment. In workspaces marked as untrusted (*Restricted Mode*), VS Code limits the execution of the extension's commands.

If you prefer to do everything from the command line, the [Core CLI](../reference/cli/index.md) is the complete terminal alternative. Keep in mind that the extension tree and the `.vscode/tasks.json` file work as independent interfaces.

## Installing the extension locally (for development)

If you need to build or test a local version of the `conn2flow-tools` extension, the package requires **VS Code `^1.85.0`**.

Inside the `conn2flow-ai-workspace/vscode-extension/` directory, install the dependencies, compile the TypeScript code and build the installable `.vsix` package:

```sh
npm install
npm run compile
npm run package
```

When it finishes, check the name and version of the generated `.vsix` file and install it from the VS Code extensions menu (*Install from VSIX...*).
