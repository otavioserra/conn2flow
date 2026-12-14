---
title: "System update API"
description: "Session based administrative update actions."
section: reference
sources:
  - gestor/controladores/api/api.php
  - gestor/controladores/atualizacoes/atualizacoes-sistema.php
  - gestor/bibliotecas/atualizacoes-execucao.php
verified_at: 7dce22e9
---

# System update API

The `/_api/system/update` route updates the system itself (the Core) of an installation: it can trigger the full update in the background, follow runs, report the installed version and drive the step-by-step update the admin panel uses. From the CLI, [`update:core`](../cli/update.md) calls it.

`POST /_api/system/update` requires a bearer token and `action`; any other method answers 405. Accepted actions: `start`, `deploy`, `db`, `finalize`, `status` and `cancel`. The last five require the `sid` from the started session. `start` passes options such as `domain`, `tag`, `dry_run`, `only_files`, `only_db`, `backup` and `tables` to the updater; omitted `domain` uses the server name.

The response uses the [JSON envelope](index.md). Invalid session errors return 400; other updater errors return 500. Even `status` uses POST and needs `sid`, so GET is not the implemented progress contract. The endpoint includes the updater controller in the request process.

## Full update in the background

To trigger from outside (an operations panel or the CLI) without holding a request open for minutes:

- **`action=run`** (JSON body or form): runs in the background the same updater as the CLI, with deploy lock, snapshot, database dump, check and automatic restore. The package comes from GitHub: the latest gestor release or the given `tag`. Options go in `opcoes` (or in the body itself), allow-listed only: `tag`, `only_files`, `only_db`, `no_db`, `dry_run`, `backup`, `no_verify`, `no_health`, `no_rollback`, `health_url`, `health_ip`, `force_all`, `tables`, `logs_retention_days`, `local_artifact`, `debug`. Unknown option or invalid value: 400, with the accepted list. Live deploy lock: 409. Success: **202** with `run`, the run id.
- **`action=run-status`** with `run`: `status` (`running`, `success`, `rolled_back`, `locked`, `error-*`), `codigo`, `snapshot` (`exec-<id>`), `saude`, `rollback`, `erros` and `fim_do_log`. While files are being swapped, the API itself may answer 5xx for a few seconds.
- **`action=runs`**: the 20 most recent runs with their state.
- **`action=version`**: the installed Gestor version, in `versao` (e.g. `2.10.13`). For whoever orchestrates several installations and needs to know where each one starts from.
- **`POST /_api/system/rollback`**: `{"snapshot":"exec-<id>","com_banco":false}`, the same rollback as [`/_api/project/rollback`](project.md).

The **step** update (`start` … `finalize`, the panel one) also checks and restores in `finalize` and accepts `no_health`, `no_rollback`, `health_url` and `health_ip` on `start`. Since every step goes through the Gestor itself, a delivery that breaks `gestor.php` stops the following steps; for that case use `action=run` (outside the web server) or manual rollback.

The server needs `proc_open` and a command-line PHP: it looks for `php<version>` and `php` in PHP's binary folder, or the path in `ATUALIZACOES_PHP_CLI` in `.env`. Run files live in `temp/atualizacoes/runs/` (`<run>.json`, `.log`, `.exit`). From the development CLI: [`c2f update:core`](../cli/update.md).

## Example: check the installed version

The `version` action is the simplest way to test a token against this route, because it changes nothing on the server. Replace `your-domain` with the site domain and `YOUR_TOKEN` with a valid access token:

```bash
curl -s -X POST https://your-domain/_api/system/update \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -d action=version
```

The expected answer is HTTP 200 with the success [envelope](index.md); `versao` holds the installed gestor version. The `message` comes from the server in Portuguese:

```json
{
    "status": "success",
    "message": "Versão instalada",
    "timestamp": "2026-12-12T10:00:00-03:00",
    "data": {
        "versao": "3.1.9"
    }
}
```

Without the `Authorization` header the answer is HTTP 401; with a method other than POST, HTTP 405. The token must belong to an installation administrator and carry the `deploy` scope (C-AUTH-003): without it, 403 with `api-crud-escopo-insuficiente` and `details.necessario: "deploy"`. A token in the URL is rejected with 400.
