---
title: "Understand CI releases"
description: "How the two GitHub Actions release workflows work: triggers, test suite, artifact generation and the caveats around the latest tag."
section: guides
sources:
  - .github/workflows/release-gestor.yml
  - .github/workflows/release-instalador.yml
verified_at: e5b61f8e
---

# Understand CI releases

In this guide you will see how Conn2Flow packages and publishes new versions through GitHub Actions, what separates the Gestor release from the Installer release, and what each workflow checks before publishing the final files.

## The two release workflows

The repository keeps two independent workflows in `.github/workflows/`:

| Workflow | Triggers | Published artifacts |
|---|---|---|
| `release-gestor.yml` | `gestor-v*` tags and manual dispatch | `gestor.zip` and a SHA-256 checksum |
| `release-instalador.yml` | `instalador-v*` tags and manual dispatch | `instalador.zip` and `instalador.zip.sha256` |

Before building any package, both workflows check that `README`, `CHANGELOG` and the declared versions are consistent.

## What happens in each pipeline

### Gestor release (`release-gestor.yml`)
1. Sets up the environment with **PHP 8.4** and **Node 22**, installs the Composer dependencies and starts a **MySQL 8** service.
2. Runs the migrations through **Phinx** and the full test suite: **PHPUnit**, **Vitest** and **Playwright**.
3. Removes the resource source files and the development dependencies to keep the package lean.
4. Packages `gestor.zip`, computes the checksum and publishes everything as a GitHub Release.

### Installer release (`release-instalador.yml`)
1. Compresses the `gestor-instalador/` directory into `instalador.zip`.
2. Generates the `instalador.zip.sha256` integrity file.
3. Publishes both artifacts as a GitHub Release.

## Watch out for the `releases/latest` URL

> [!IMPORTANT]
> Both workflows mark their publication with `make_latest: true`. That is why GitHub's generic `releases/latest` URL may point to either a Gestor release or an Installer release, depending on which was published last. To download the installer correctly, always follow the [installation guide](installation.md), which filters specifically for the `instalador-v*` series.

## A Core release is not a project deployment

Publishing a release on GitHub makes official Core or Installer packages available; it does **not** update or publish hosted projects automatically. To publish a specific project, use the [`project:deploy`](../reference/cli/project.md) command.
