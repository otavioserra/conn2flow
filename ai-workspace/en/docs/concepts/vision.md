---
title: "Conn2Flow vision"
description: "Why Conn2Flow treats pages, modules and resources as versionable data, and how the panel, the CLI and the API work together."
section: concepts
order: 130
sources:
  - gestor/controladores/api/api.php
  - cli/c2f.php
  - gestor/gestor.php
verified_at: b1a69317
---

# Conn2Flow vision

In many web systems, whatever you edit in the admin panel ends up locked inside forms and screens: hard to version, review or automate. Conn2Flow starts from a different idea: **pages, modules and resources are structured data**, designed from day one to be compiled, inspected and deployed in a predictable way.

In practice, this changes how you work every day. The admin panel is still there for anyone who needs to manage content visually, but it is **one of the interfaces** to that data, not the system's source of truth.

## Three surfaces over the same data

Conn2Flow splits the way you operate the system into three complementary paths, each with its own role:

- **Admin panel:** built for day-to-day management of content and settings, without turning the panel's HTML into the project's final source.
- **CLI (`c2f`):** where automation of resources, database, projects and releases lives, so operations can be repeated safely in the terminal or in pipelines.
- **API:** exposes its own operations with token authentication, aimed at external integrations and automated flows.

Meanwhile, the public router keeps serving pages straight from the database. This separation lets you automate deliveries and evolve the project without tying publication to manual work in the panel.

## Repository governance vs. runtime

Anyone browsing the repository will find requests, decisions, batches and validations organized under `sdd/`. That process helps people and agents coordinate changes with traceability, but its limit is worth stating clearly: it is a **project governance rule**, not a restriction enforced by the PHP runtime.

To understand the contracts the code actually implements, see the [architecture](architecture.md) and the [documentation guide](../guides/documentation.md).

## Product direction and what exists today

Integrations and complementary applications can already consume the surfaces the core offers. At the same time, plans such as an AI gateway, coordination across repositories and mobile clients are the ecosystem's **product direction**: do not infer from them endpoints, permissions or availability that this repository's code does not implement yet.
