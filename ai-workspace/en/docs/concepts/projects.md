---
title: "Projects and overlays"
description: "How a project runs on top of the shared Conn2Flow core, how deployment synchronizes files, database and CSS, and how the system protects edits made in the panel."
section: concepts
order: 80
sources:
  - cli/src/Commands/ProjectUpdateAllCommand.php
  - cli/src/Commands/ProjectSyncDbCommand.php
  - cli/src/Commands/ProjectSyncCoreCommand.php
  - gestor/controladores/atualizacoes/atualizacoes-banco-de-dados.php
verified_at: 3b099ff0
---

# Projects and overlays

In Conn2Flow you do not modify the system core to build a specific site or application. Instead, each **project** works as its own layer, with its own content, configuration, layouts and resources, running on top of the shared Gestor.

That separation lets you update the core safely without losing what belongs to your project, and keeps the publishing flow predictable.

## How a project is updated in an environment

A project's target and transport mode come from the project's own configuration: never copy files by hand into test or mirror folders. To publish changes, the CLI offers dedicated commands:

- `project:update-all <id>`: chains every update step of a project and finishes with `css:rebuild --project=<id>`.
- `project:sync-core` and `project:sync-db`: run specific steps when you only need to update part of the flow.

Remember that synchronizing files alone leaves the database and the compiled CSS on the previous version. Whenever a change involves HTML, metadata or resources, run the full update. For the publishing walkthrough, see the [deployment guide](../guides/deploy-a-project.md).

> [!WARNING]
> Deploying through the API (`project:deploy`, via the `/_api/project/update` route) regenerates the whole `sitemap.xml` right after updating the database. Direct synchronization over SSH (`project:update-all` on a project configured with `deploy_mode: ssh`) does not go through that route and does **not** update the sitemap automatically.

## Separating global resources from project resources

The compiler and the database updater tell apart what belongs to the core from what belongs to each project:

- **Per-project marking:** records written or changed during a project deployment are marked `project=<id>` in the database.
- **Preservation on core updates:** when the core is updated later, it respects the project's resources according to the rules declared in `schema-metadata.json`.
- **Protection for edits made in the panel:** fields edited by hand in the panel can be protected by the `user_modified` flag. When a new deployment brings an updated version of that resource, the new value is stored in the `*_updated` fields without overwriting the local edit, waiting to be applied explicitly.

To understand in detail how resources are compiled, synchronized and merged into the database, see [resources](resources.md).
