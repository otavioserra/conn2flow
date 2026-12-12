---
title: "System updates"
description: "How Conn2Flow updates itself safely: bootstrap, deployment lock, delivery layers and conflicts, controlled resource removal, snapshots and rollback."
section: concepts
order: 110
sources:
  - gestor/controladores/atualizacoes/atualizacoes-recursos-retirada.php
  - gestor/bibliotecas/instalacao-manifesto.php
  - gestor/modulos/admin-atualizacoes/admin-atualizacoes.php
  - gestor/controladores/atualizacoes/atualizacoes-migracoes.php
  - gestor/controladores/atualizacoes/atualizacoes-sistema.php
  - gestor/controladores/atualizacoes/atualizacoes-banco-de-dados.php
verified_at: 7237e464
---

# System updates

Updating an application in production without overwriting the client's files, without deleting data edited in the panel and with a plan B in case something goes wrong takes more than extracting a ZIP file over the current folder.

In Conn2Flow, the update process (`atualizacoes-sistema.php`) was designed to run both from the **CLI** and through the **web flow**, combining integrity checks, a concurrency lock, layer-based control, automatic snapshots and a post-deployment health check.

## How the update flow works

In full mode, the updater runs these steps in order:

1. **Fetch and validation:** downloads the release package or uses a local artifact, checks the SHA-256 checksum (when there is a checksum file), extracts it to a *staging* area and checks that critical files are present.
2. **Bootstrap (self-update):** first replaces the update script itself and runs it again in the new version, so the rest of the process uses the latest logic.
3. **Application:** applies the files while respecting layers and protected folders, then runs the database update.

In the **web flow**, the same cycle is split into four steps tied together by a session identifier: `start`, `deploy`, `db` and `finalize`.

### Protected folders and CLI options

While copying files, the updater **never overwrites** the data and local state folders: `contents/`, `logs/`, `backups/`, `temp/`, `autenticacoes/` and `installation/`.

On the command line, you can control the update with these flags:

- `--dry-run`: simulates the whole process without changing files or the database.
- `--backup`: copies the whole installation to `backups/atualizacoes/full/<date>/` (except the protected folders) before touching any file.
- `--only-files` and `--only-db`: run only one of the two parts (they are mutually exclusive).
- `--confirmar-retirada`: removes, without asking for a decision, what the core stopped delivering (files and records). Without it, everything stays and becomes a pending conflict (see below).

In the database step, the updater follows the rules of `schema-metadata.json`, including the preservation of fields edited in the panel. See more in [resources](resources.md).

> [!WARNING]
> Running only the files step (`--only-files`) can leave SQL resources on the old version. Whenever the update changes pages, layouts or components, finish the database update and the rebuild of the derived CSS as well.

## Deployment lock

To stop two updates from running at the same time and corrupting the installation, every update except `--dry-run` takes a shared lock in `temp/deploy.lock` (the same one used by project deployment through the API).

- If another deployment is already running, the CLI refuses with **exit code 8**, and the web flow refuses `start` with status `locked`, saying who holds the lock.
- If the lock has expired (for example, a previous process that died unexpectedly), the new run takes it over and logs a warning.
- On the CLI, the bootstrap process takes the lock and passes the token to the child process through `--lock-token`. On the web, `start` takes the lock and `finalize` or `cancel` release it.

## Migrations with two owners

The `db/migrations` folder lives with two independent owners, **core** and **project**, each tracked by its own manifest (`db/.c2f-migrations-core.json` and `db/.c2f-migrations-projeto.json`).

Before moving the *staging* area, `atualizacoes-migracoes.php` removes from `db/migrations` only the core migrations that the new artifact no longer ships. A core update never deletes project migrations and logs any version or class name clashes. When the database step finishes, on the CLI and on the web, the `db/` folder stays in place with both owners' migrations and their manifests.

## File layers and conflicts

To know what can be updated safely and what was customized, each delivery records the path and SHA-256 of the files it ships in `installation/manifests/<layer>.json`. Precedence between layers is always:

`projeto` > `plugin:<id>` > `core`

Before applying the files from *staging*, a core update takes three precautions:

- **File overridden by a project or plugin:** it does not overwrite it. The new core version goes to `backups/overrides/<version>/` and creates a conflict of type `sobreposto`.
- **File edited directly on the server:** if the content on disk does not match what any layer delivered, it is kept and becomes an `editado` conflict.
- **File the core stopped delivering:** by default, nothing leaves on its own. An intact file stays on disk and becomes a `retirado` conflict; a file edited locally stays and becomes a `retirado-editado` conflict. Only `--confirmar-retirada`, requested explicitly by the operator, removes intact files directly.

On the first delivery (when no manifest exists yet), the system behaves like the traditional flow and records the baseline.

Conflicts are written to `installation/choques/` and, after the database step, mirrored into the `atualizacoes_choques` table (a conflict still pending is not duplicated on later updates). You can inspect the list, see the diff and decide per file (**sobrescrever**, **manter** or **mesclar**) in the **"Choques das entregas"** tab of `admin-atualizacoes`, through the API or on the CLI (`c2f update:conflicts` and `c2f update:resolve`). For a removal conflict, **sobrescrever** accepts the removal and **manter** keeps the file. Choosing **manter** becomes the rule for future deliveries of that file, and a layer that delivers exactly the same content as before does not create a new conflict.

## Controlled removal of database data

Just as with files, the database synchronization can tell when a resource is no longer delivered by its owner:

- Each delivery records, per owner (`core` or the project ID), the natural keys it delivered in `installation/manifests/recursos-<owner>.json`.
- **Keep by default:** on the next delivery, records that left the same owner's list **are not removed automatically**. Each one becomes a record conflict `retirado` (`db:<table>?<key>`), pending until the operator decides: **sobrescrever** accepts the removal and **manter** keeps the record.
- **Protection for online edits:** a record with `user_modified=1` always becomes a `retirado-editado` conflict, even when removal was confirmed.
- **Explicit confirmation:** with `--confirmar-retirada`, unedited records are removed directly: they get `status='D'` in tables with a status column, or are deleted when there is no status.
- **Strict scope:** the rule only applies to natural-key tables (pages, layouts, components, variables, templates…). The core only handles records without `project`, and the project only handles its own. Records created by hand in the panel never entered a manifest and therefore are never touched by this routine.
- **Automatic restoration:** the manifest keeps in `retirados` every key that was marked and its previous `status`. If the same owner delivers that key again in the future, the record goes back to its original `status`. Only items removed by this routine enter that list; records deactivated by hand are not reactivated.
- **Controls:** an owner's first delivery to a table only records the baseline. `--dry-run` simulates without changing the database; `--no-resource-removal` (in `atualizacoes-banco-de-dados.php`) turns the routine off. The imperative `deletar` list in `schema-metadata.json` is still available for one-off removals.

## Pulling files down from the server

When files changed on the server and you need to bring them back to the local repository, the `/_api/project/files` endpoint compares the disk with the manifests and lets you download the differences.

The `c2f project:recover-files` command uses the same three-way decision engine when the project file was also changed locally: the downloaded copy comes in as the new version and the decisions are recorded in `temp/recover-files/.../relatorio.json`. Files that belong to the core and to plugins are made available for analysis only, without being applied automatically to the local project.

## Snapshot, health check and rollback

Before changing the environment, the updater creates an incremental snapshot in `backups/atualizacoes/snapshots/exec-<id>/` containing:

- only the files that will be overwritten or removed, the list of new files and the manifests;
- a full database dump (`banco.sql.gz`, generated with `mysqldump`) taken before the database step.

### Automatic post-update check

When it finishes applying, the system checks whether any new fatal error appeared in `logs/php-error.log` and tests whether the site root answers with an HTTP code below `500`:

- It waits **3 seconds** before testing, giving PHP-FPM's OPcache time to refresh the code in memory.
- It requests `https://<domain>/` through normal DNS and, if it cannot connect, tries again through `127.0.0.1`.
- You can point the check at another address with `--health-url=<url>` and `--health-ip=<ip>` (or with the `ATUALIZACOES_SAUDE_URL` and `ATUALIZACOES_SAUDE_IP` variables in `.env`), which helps when Nginx listens on an internal port.
- If no attempt manages to connect, the HTTP test only produces a warning and does not fail the update (the server may listen only on the public IP).

### Automatic restore and manual rollback

If the check detects a failure, **the files are restored automatically** and the process ends with **exit code 6**. The database never rolls back by itself: restoring it takes an explicit decision from the operator.

The two commands below restore a specific snapshot. Use the first one when only the files need to go back; use the second one only when you have decided to also bring the database back to the dump taken before the update:

```bash
# Restores only the files of the given snapshot
php gestor/controladores/atualizacoes/atualizacoes-sistema.php --rollback=exec-<id>

# Restores the files and also the database dump (explicit operator decision)
php gestor/controladores/atualizacoes/atualizacoes-sistema.php --rollback=exec-<id> --com-banco
```

You can also use `--no-health` to skip the check or `--no-rollback` to turn off the automatic file restore. The system keeps the **5 most recent snapshots**.

Project deployment through the API follows the same snapshot mechanism (with the `api-…` prefix). Besides running it locally on the server, rollback can be triggered from the development machine with [`c2f update:rollback`](../reference/cli/update.md) or through `POST /_api/project/rollback`. The full update can also be started in the background through the API with the same options and followed through `run-status`; see the [system API](../reference/api/system.md).
