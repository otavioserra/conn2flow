# Conn2Flow

**An open-source PHP platform for building and operating digital products with AI — and an Agent Management System (AMS) for the agents that help you do it.**

[![License: MIT](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE)
[![Release](https://img.shields.io/badge/release-v3.1.9-1daac6.svg)](CHANGELOG.md)
[![PHP](https://img.shields.io/badge/PHP-8.1%2B-777bb4.svg)](ai-workspace/en/docs/guides/installation.md)

🇺🇸 English · [🇧🇷 Português](README-PT-BR.md) · [Website](https://conn2flow.com/) · [Platform](https://conn2flow.com/plataforma/) · [Conn2Flow Pro](https://conn2flow.com/pro/)

---

## What it is

Conn2Flow started as a CMS. Today it is the base on which sites, stores, subscription products, customer portals and documentation are built, deployed and updated — by people and by AI agents working under the same rules.

Three things make it different from a CMS with an AI plugin:

- **Everything is a resource.** Pages, layouts, components, templates, variables, AI prompts and modes live as files in the repository, are compiled, and are synchronised to the database. What an agent writes is reviewable in a diff before it reaches production.
- **One automation contract.** The `c2f` CLI (50+ commands) is what a developer runs by hand and what an agent dispatches. The `/_api/` endpoints expose the same operations to remote clients, behind personal access tokens.
- **Governance is part of the product.** Work is specified, executed and reviewed through versioned artefacts in `memory/`, with a catalogue of skills shared by five agent tools. Autonomy has explicit, auditable limits.

That last point is what we call an **Agent Management System**: not a place to run autonomous agents for their own sake, but the controls a mature CMS already gives human editors — identity, permission, scope, validation and an audit trail — extended to AI-assisted work.

## What is inside

| Area | What you get |
|---|---|
| **Content** | Visual HTML editor with a live editing bar, pages, layouts, components, templates, variables, menus, galleries, forms, publications with searchable indexes, SEO metadata, sitemap |
| **Agents and AI** | AI library with modes and prompts as resources, an AI assistant in the editor, skill catalogue for Claude Code, Codex, Cursor, Gemini and GitHub Copilot, Memory Driven Development (MDD) workflow |
| **API** | `/_api/` endpoints for authentication, OAuth, projects, system updates and modules, with scoped, revocable personal access tokens |
| **CLI** | `c2f`: resources, CSS, assets, database, projects, deploy, updates with rollback, documentation, Docker, page inspection |
| **Delivery** | Project pipeline, deploy lock, per-layer manifest, snapshot, health check and automatic rollback, file-conflict resolution in the panel, the API and the CLI |
| **Front end** | Tailwind CSS v4 compiled per resource, alongside Fomantic UI; third-party assets served from disk, with build-time minification |
| **Security** | CSRF protection with silent token renewal, 2FA, session management, access lockout with a stated deadline, reCAPTCHA and Turnstile, restricted-access mode |
| **Payments** | Pluggable gateways behind one contract — Mercado Pago (installments, Pix, recurring subscriptions), PayPal and Stripe (Payment Element, subscriptions, webhooks) |
| **Extensibility** | 30+ core modules, 40+ libraries, hooks, widgets, plugins, multi-language, projects that override the core without forking it |

## How people and agents work on it

```text
        intent                 smallest slice               evidence
  ┌──────────────┐        ┌───────────────────┐       ┌────────────────┐
  │  Architect   │ ─────▶ │     Executor      │ ────▶ │    Reviewer    │
  │ specs, reqs  │        │ code, tests, docs │       │ findings first │
  └──────────────┘        └───────────────────┘       └────────────────┘
          ▲                         │                          │
          └──────── human in the loop: approves, redirects ────┘
```

- `memory/` holds the requests, batches, decisions and validation records. It is the single source of truth for what was asked and what was proven.
- `.claude/`, `.codex/`, `.cursor/`, `.gemini/` and `.github/` carry the same skills, so every agent tool starts with the same knowledge of the product.
- Three autonomy levels — supervised, monitored and headless — decide how far an agent goes before a human looks.
- Agents reach a running installation the way a user does: through the CLI, or through the API with a token that can be scoped and revoked.

The process is a rule of the project, not a guarantee enforced by the PHP runtime. Read [the vision](ai-workspace/en/docs/concepts/vision.md) and [AI security](ai-workspace/en/docs/concepts/ai-security.md) for what is implemented.

## Quick start

**Install on a server** (PHP 8.1+, MySQL or MariaDB, Apache or Nginx):

```bash
# Finds the latest installer release, whatever its version
TAG=$(curl -s "https://api.github.com/repos/otavioserra/conn2flow/releases?per_page=100"   | grep -o '"tag_name": *"instalador-v[^"]*"' | head -1 | cut -d'"' -f4)
curl -L -o instalador.zip "https://github.com/otavioserra/conn2flow/releases/download/$TAG/instalador.zip"
unzip instalador.zip -d /path/to/webroot
```

Prefer a button? The [Start building](https://conn2flow.com/en/comece-a-construir/) page always links to the latest installer.

Open the site in the browser and follow the four steps: requirements, database, paths and keys, administrator account. Details in the [installation guide](ai-workspace/en/docs/guides/installation.md).

**Develop locally:**

```bash
git clone https://github.com/otavioserra/conn2flow.git
cd conn2flow
./c2f help                 # every command, with aliases
./c2f manager:update-all   # core → resources → files → database
composer test              # PHPUnit
npm run test               # Vitest
```

The Docker stack and the VS Code tasks are described in the [development environment guide](ai-workspace/en/docs/guides/development-environment.md).

## Documentation

The documentation is Markdown, versioned with the code, checked against it and rebuilt by `c2f docs:build`. Every page records the commit it was verified at.

| If you want to | Start here |
|---|---|
| Understand the system | [Architecture](ai-workspace/en/docs/concepts/architecture.md) · [Resources](ai-workspace/en/docs/concepts/resources.md) · [Vision](ai-workspace/en/docs/concepts/vision.md) |
| Install and run it | [Installation](ai-workspace/en/docs/guides/installation.md) · [Development environment](ai-workspace/en/docs/guides/development-environment.md) |
| Build on it | [Create a module](ai-workspace/en/docs/guides/create-a-module.md) · [Create a plugin](ai-workspace/en/docs/guides/create-a-plugin.md) · [Deploy a project](ai-workspace/en/docs/guides/deploy-a-project.md) |
| Automate it | [CLI reference](ai-workspace/en/docs/reference/cli/index.md) · [API reference](ai-workspace/en/docs/reference/api/index.md) |
| Look something up | [Libraries](ai-workspace/en/docs/reference/libraries/index.md) · [Modules](ai-workspace/en/docs/reference/modules/) |
| Update safely | [System updates](ai-workspace/en/docs/concepts/system-updates.md) |
| See what changed | [What's new](ai-workspace/en/docs/whats-new/index.md) · [Changelog](CHANGELOG.md) |

Full index: [ai-workspace/en/docs/](ai-workspace/en/docs/index.md).

## Repository map

| Folder | Contents |
|---|---|
| `gestor/` | The core: router, libraries, modules, resources, migrations |
| `gestor-instalador/` | The web installer |
| `cli/` | The `c2f` command line |
| `ai-workspace/` | Documentation in English and Portuguese, and automation scripts |
| `memory/` | Requests, batches, decisions and validation records |
| `dev-environment/` | The Docker development stack |
| `dev-plugins/` | Plugin templates and tooling |
| `tests/` | PHPUnit, Vitest and Playwright suites |

## Ecosystem

- **[conn2flow.com](https://conn2flow.com/)** — the project site, built on Conn2Flow itself. See the [platform overview](https://conn2flow.com/plataforma/).
- **[Conn2Flow Pro](https://conn2flow.com/pro/)** — managed hosting and plans for those who want the platform without running the servers.
- **[Conn2Flow AI Workspace](https://github.com/otavioserra/conn2flow-ai-workspace)** — the framework that carries the skills and the governance to every repository built on the core.
- **[Conn2Flow Dev Tools](https://marketplace.visualstudio.com/items?itemName=conn2flow.conn2flow-tools)** — the VS Code extension: a panel to pick the MDD scope and the target project, run the pipeline, rebuild CSS, publish releases and read diagnostics, without leaving the editor. [Guide](ai-workspace/en/docs/guides/dev-tools-vscode.md).
- **[Conn2Flow Nexus](https://github.com/otavioserra/conn2flow-nexus)** — an AI gateway in development. It is a direction, not a dependency: nothing in this repository requires it.

## Status

Current release: **v3.1.9**. Recent work, in the order it landed:

- Admin panel rebuilt in Tailwind CSS v4, module by module
- Dashboard widget area and the free board, with board pages and ready-made templates
- Safe and automatic system updates: deploy lock, snapshot, health check, automatic rollback
- File-conflict resolution, one decision per file, in the panel, the API and the CLI
- AI provider layer for Gemini, Claude, OpenAI and compatible APIs
- Home page and layout per user profile
- UI 3.0 with one pattern for tabs, dialogs and notices: tabs that wrap and turn into a compact picker on phones, `<dialog>` windows that close on a backdrop click, and a single notice (toast)
- Active languages can be managed in the admin panel’s Language Settings tab, which keeps the default language active.
- Distributed modules run inside a frame on the customer's site, with sign-in, the account portal and the plan's menu in the frame
- Social sign-in with Google and Meta: setup guides, a connection test, a popup inside the module frame, and user data deletion for LGPD and Meta
- The language switch pairs pages by ID, so translated paths and `hreflang` stay correct
- Active sessions show the real IP address and how each session signed in, with a 2FA badge
- Environment Settings manages parked domains and the primary domain used by external URLs and OAuth. Token writes escape the user agent and trusted proxy settings validate CIDR ranges strictly
- Environment Settings uses UI 3.0 controls in Portuguese and English, including matching HTML sanitization selects
- Distributed modules: the frame follows the client's Tailwind layout, profile permissions redirect cleanly, the Premium panel shows the signed plan and can disconnect every panel of the installation
- The file and image picker inside a distributed module opens the client's own files
- The distributed connection belongs to the installation: it is stored encrypted in the client database and survives local logout and user switches
- Distributed SQL uses a linear table scanner without PCRE. Queries fail closed if distributed routing cannot be verified, and the signed channel supports 4 MB of SQL and 8 MB envelopes with gzip (`REQ-337`).
- Distributed panel links use the client site's domain, including middle-click and new tabs. Modal backdrops extend across the surrounding panel, and iframe labels use `aria-label` (`REQ-338`).
- The distributed picker loads the client's file library and uses one backdrop. Embedded panels skip the language widget iframe that the browser blocked with `X-Frame-Options` (`REQ-339`).
- Mercado Pago recurring subscriptions through the Preapproval API, with canonical subscription webhooks confirmed against the gateway (`REQ-340`).
- Distributed overlay and project kept in separate authorship layers: the overlay preserves the project's `config-project.php` and resources, and distributed public routes use the project's public layout (`REQ-342`). Demo mode in the browser with PHP-WASM and `.c2fdemo` packages (`REQ-332`).
- Mercado Pago subscription card change and current-card reading (`REQ-343`); SSH database updates pinned to the project domain and a distributed iframe that keeps its context while in use (`REQ-344`).
- Pluggable payment gateways: Mercado Pago, PayPal and Stripe sit behind one contract with priority, installment capabilities and refunds (`REQ-301`)
- UI 3.0 controls: an accessible calendar with available-date highlights and a hybrid AJAX select for large lists (`REQ-300`)
- Restricted-access mode with a trusted browser: administrators authorize the current browser to browse the public site while access stays closed to everyone else (`REQ-274`)

Details per version in [What's new](ai-workspace/en/docs/whats-new/index.md).

## Contributing and license

Bugs and proposals are welcome in [GitHub Issues](https://github.com/otavioserra/conn2flow/issues). Before a pull request, read how the [documentation](ai-workspace/en/docs/guides/documentation.md) and the `memory/` workflow are kept, so the change arrives with its evidence.

Released under the [MIT License](LICENSE).
