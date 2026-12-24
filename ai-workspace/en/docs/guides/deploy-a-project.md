---
title: "Update and deploy a project"
description: "The local pipeline, deployment through the API, how to confirm the content went live and the essential post-deployment checklist."
section: guides
sources:
  - cli/src/Commands/ProjectUpdateAllCommand.php
  - cli/src/Commands/ProjectDeployCommand.php
  - ai-workspace/en/scripts/projects/deploy-project-v2.sh
  - gestor/controladores/api/api.php
  - gestor/bibliotecas/cron.php
  - gestor/bibliotecas/sitemap.php
  - gestor/bibliotecas/comunicacao.php
verified_at: 7237e464
---

# Update and deploy a project

In this guide you will follow the full flow to update a project in the local environment, publish changes through the official API, confirm that the content really reached the database and review the essential post-deployment settings.

## Before you start

Each project is identified by an `<id>` in the development settings. Before running any command, **check whether that `<id>` points to a local or a remote target**, so you do not publish to the wrong environment.

## Step 1: Update the project in the local environment

From the Core root, the `project:update-all` command runs eight sequential stages: JavaScript minification, Core sync, database (with the core resources), project resources, files, a final database pass, `css:rebuild` and asset publishing. At the end it runs a check that lists target files that differ from the source.

```sh
php cli/c2f.php project:update-all <id>
```

You can adjust its behavior in two specific cases:
- Pass `--contents=Não` to skip the content folder during synchronization.
- For SSH projects marked `local=true`, the pipeline automatically authorizes the local remote stages; for any other remote target, `--confirmar-remoto` is mandatory.

> [!NOTE]
> The CSS stage can fail and print a warning without changing the pipeline's final result, and the same goes for asset publishing, which can fall back to delivery through the PHP controller. Do not rely on the final message alone: always check the logs and run the CSS audit below.

To check the project's CSS after the update:

```sh
php cli/c2f.php css:audit --project=<id>
```

## Step 2: Publish the project (deploy)

To package the project and send it through the [project API](../reference/api/project.md), run the deploy command (which internally calls the `deploy-project-v2.sh` script):

```sh
php cli/c2f.php project:deploy <id>
```

If the project is not marked `local: true` in `environment.json`, the command stops before doing anything. After checking the target and who authorized the publication, repeat it with `--confirmar-remoto`:

```sh
php cli/c2f.php project:deploy <id> --confirmar-remoto
```

If you need to go the other way and bring data from the target back to the local environment, use `project:recover`. All the per-stage synchronization commands are detailed in the [projects CLI](../reference/cli/project.md).

## Step 3: Confirm that the content really arrived

A success message in the terminal only means the stages finished; on its own it does not guarantee the published page changed. After publishing a content change, always check three things:

1. **The compiled data:** check that the new text shows up in the project's `gestor/db/data/PaginasData.json`. Having edited the resource file is not enough.
2. **The database log:** in the final validation stage, look for the line `SYNC_FIM tabela=<table> +i ~u =s`, which shows inserts (`+i`), updates (`~u`) and unchanged records (`=s`). Seeing `~0` on a table you changed is a reason to investigate. If `SKIP_NO_CHECKSUM_CHANGE` shows up, the table was not even compared; in that case, use `--tables=<table> --force-all` in the updater to force the comparison.
3. **The live page:** open the URL or inspect the HTTP response and confirm the new content is being delivered.

> [!WARNING]
> `project:update-all` runs under a deploy lock per target: a second pipeline for the same target waits for the lock (30 minutes by default, adjustable with `--lock-wait=<minutes>`) or fails at once with `--no-wait`. Even so, validate with the environment idle: checks taken while another deployment is running can give misleading results.

> [!CAUTION]
> Publishing from an incomplete source does not remove anything by itself: whatever the owner stops delivering becomes a pending removal conflict, and leaves the database only after an explicit decision (or with `--confirmar-retirada`). Even so, review those conflicts before accepting them. Learn how this works in [system updates](../concepts/system-updates.md).

## Step 4: Post-deployment checklist

Once the project is live, review three operational points that fall outside the deployment's automatic scope:

- **Scheduled routines (cron):** the pipeline does not create schedules for `gestor/cron.php` on the server. Configure the ticks in the scheduler as described in the [cron reference](../reference/libraries/cron.md).
- **Sitemap:** deployment through the API regenerates the whole `sitemap.xml` right after updating the database; synchronization over SSH does **not** regenerate the sitemap automatically. See the details in the [sitemap](../reference/libraries/sitemap.md) library. Also remember that pages served in production always come from the database, as explained in [resources](../concepts/resources.md).
- **Sending email (SMTPS):** if the project sends email, configure SMTPS with **implicit TLS on port 465**. The [communication library](../reference/libraries/comunicacao.md) turns encryption on even when `EMAIL_SECURE=false`; settings with STARTTLS on port 587 do not work in this flow.
