---
title: "CLI: Assets"
description: "c2f assets commands, arguments and options declared in source code."
section: reference
order: 30
sources:
  - cli/src/Console/Application.php
  - cli/src/Commands/AssetsFontsCommand.php
  - cli/src/Commands/AssetsMinifyCommand.php
  - cli/src/Commands/AssetsPublishCommand.php
  - cli/src/Commands/AssetsVendorCommand.php
verified_at: 7dce22e9
---

# CLI: Assets

The `assets:*` family has 4 commands registered in Application.php. They prepare static files outside request time: they minify the JavaScript, download third-party libraries and fonts to serve them from the site itself and publish everything to `dist/`, where the web server delivers them without going through PHP.

Run php cli/c2f.php <command> --help at the Core root to check the installed version. The console uses its own contracts; --help is handled before execute(). The syntax below comes from each command.

## `assets:fonts`

Downloads the Google Fonts the project uses and generates a local stylesheet, so no visit makes a request to Google. Use it when you want to drop the Google Fonts dependency (for privacy or performance). Source: `cli/src/Commands/AssetsFontsCommand.php`.

```text
Usage: c2f assets:fonts --project=ID [--url=CSS_URL] [--subsets=latin,latin-ext] [--listar]

Downloads the Google Fonts families a project declares and rewrites them as a local
stylesheet under contents/project/fonts/, so no visitor request reaches Google.

Options:
  --project=ID  Project whose resources are scanned (and where files are written).
  --url=URL     Use this Google Fonts CSS URL instead of scanning the resources.
  --subsets=..  Comma-separated subsets to keep (default: latin,latin-ext).
  --todos       Keep every subset, including cyrillic/greek/vietnamese.
  --listar      Report what would be downloaded, without writing anything.
```

Without `--url`, the command looks for Google Fonts URLs in the project's resources; if it finds none, it warns. Files go to `contents/project/fonts/`. The command does not change the resources: at the end it reminds you to swap the Google `<link>` for the local stylesheet. A download failure or a subset filter that leaves no font face exits with code 1. `--listar` shows what would be downloaded without writing.

## `assets:minify`

Generates the minified versions (`.min.js`) of the Core JavaScript. It is stage 1 of the `manager:update-all` and `project:update-all` pipelines; run it alone after editing a JavaScript file, or with `--verificar` in an automated check. Source: `cli/src/Commands/AssetsMinifyCommand.php`.

```text
Usage: c2f assets:minify [--verificar] [--forcar] [--listar]

Generates <name>.min.js next to each own JavaScript file and records provenance in
gestor/assets/minify-manifest.json. The static controller prefers the minified file
when DEVELOPMENT_ENV is false.

Options:
  --verificar  Only report which derivatives are stale (exit 1 if any). Writes nothing.
  --forcar     Regenerate every derivative, even the ones already current.
  --listar     Show what would be processed, without writing anything.
```

Minification uses `terser` from `node_modules` (run `npm install` at the Core root if it is missing). Without the derivative, the system keeps serving the authored file, larger but correct. `--verificar` writes nothing and exits with code 1 if any derivative is stale.

## `assets:publish`

Copies the Core and module assets to `dist/` in the DocumentRoot, with the same path as the public URL. Use it so the web server delivers those files directly; it is the last stage of the update pipelines. Source: `cli/src/Commands/AssetsPublishCommand.php`.

```text
Usage: c2f assets:publish [--project=ID] [--public=PATH] [--dev] [--clean] [--dry-run]

Copies the core and module assets to <public>/dist/, keeping the published path
identical to the public URL, and writes <public>/dist/.manifest.json with the SHA-1
of every published file (used as the cache-busting token in the HTML tags).

Options:
  --project=ID   Resolve the DocumentRoot from environment.json (devProjects). With
                 deploy_mode="ssh", publishes locally and rsyncs into ssh_public_path.
  --public=PATH  DocumentRoot to publish into. Defaults to PUBLIC_PATH in gestor/.env.
  --dev          Publish the authored JavaScript instead of the .min.js derivative.
  --clean        Remove obsolete managed assets locally and mirror staging over SSH.
  --dry-run      Report what would be published, writing nothing.
  --instalado    Publish inside the SSH target, from the files installed there (Core pipeline).
  --opcional     Used by pipelines: a missing DocumentRoot is reported, not an error.
  --confirmar-remoto  Required to push dist/ to a VM over SSH.
  --simular-remoto    Print the rsync command line without executing it.
```

The `.manifest.json` written to `dist/` holds the SHA-1 of each file, used as the version in HTML tags to bust the cache. Without `dist/`, the same URLs keep working through the static file controller, only going through PHP. Use `--dry-run` to see what would be published. For a remote SSH target, `--confirmar-remoto` is required and `--simular-remoto` shows the `rsync` line without running it.

## `assets:vendor`

Downloads the third-party libraries registered in the Core to `gestor/assets/vendor/`, to serve them from the site itself instead of the CDN. Use it after installing the Core or registering a new library. Source: `cli/src/Commands/AssetsVendorCommand.php`.

```text
Usage: c2f assets:vendor [--lib=NAME] [--forcar] [--listar]

Downloads every file declared in assets_externos_registro() into
gestor/assets/vendor/<lib>/<version>/. Existing files are kept unless --forcar.

Options:
  --lib=NAME  Only this library (default: all registered).
  --forcar    Re-download files that already exist.
  --listar    Show what would be downloaded, without writing anything.
```

Files already downloaded are kept unless you pass `--forcar`. With everything downloaded, `assets_externos_url()` serves from disk. If a download fails, the command warns that those libraries keep coming from the CDN and exits with code 1. See the [assets-externos library](../libraries/assets-externos.md).
