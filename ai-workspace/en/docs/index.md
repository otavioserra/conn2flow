---
title: "Conn2Flow documentation"
description: "Start on the right path for your profile: hands-on guides, core concepts and a technical reference checked against the Conn2Flow source code."
section: home
order: 0
profile_business: business-and-operations
profile_agencies: agencies-and-creators
profile_developers: developers-and-architects
verified_at: 5b4348ab
---

# Conn2Flow documentation

Welcome to the official **Conn2Flow** documentation. You will find everything here, from the steps to get a site online to the full technical reference for libraries, modules, APIs and terminal commands.

Conn2Flow is a PHP framework for building websites, portals and admin systems from **versioned resources** (pages, layouts, components, templates and variables) that are synchronized into the database. All of this documentation lives next to the source code, and every page records the exact commit it was checked against.

## Pick the track for your profile

### Business and Operations
If you run the site day to day (catalog, coupons, subscriptions, orders, reports and presentations), start here:

- [Site administration in Tailwind](guides/site-administration.md): a practical tour of the products, coupons, affiliates, shipping, orders, subscriptions, gateways and presentations modules.
- [Admin interface](concepts/admin-interface.md): how fields, selectors, tabs, permissions and the shared controls of the panel work.
- [The Conn2Flow vision](concepts/vision.md): what the platform sets out to do and how it organizes operations and growth.
- [What's new by version](whats-new/index.md): keep up with what changed in recent releases.

### Agencies and Creators
If you deliver projects for clients, customize pages, build menus or maintain multilingual sites, this is your route:

- [Installation](guides/installation.md): download the web installer, prepare the server and have Conn2Flow ready in a few minutes.
- [System resources](concepts/resources.md): how pages, layouts, components and variables are versioned and synchronized with the database.
- [CSS and Tailwind](concepts/css-and-tailwind.md): how styling works for pages and for the admin panel.
- [Multilingual system](concepts/multilingual.md) and [Widgets](concepts/widgets.md): publish content in several languages and reuse dynamic blocks.
- [Update and publish a project](guides/deploy-a-project.md): how to synchronize changes, check the result and publish safely.
- [Replace the old OAuth token with an API key](guides/replace-oauth-with-pat.md): the old token is discontinued; create the key before updating the Core.

### Developers and Architects
If you extend the Core, build admin modules, package plugins or automate delivery pipelines, go straight to what matters:

- [Set up the development environment](guides/development-environment.md): bring up the local Docker stack (MySQL, phpMyAdmin, optional PHP 8.5 and a Cloudflare tunnel).
- [Use Conn2Flow Dev Tools in VS Code](guides/dev-tools-vscode.md): run SDD, Core, project and diagnostic tasks straight from the editor sidebar.
- [Create an admin module](guides/create-a-module.md) and [Create a plugin](guides/create-a-plugin.md): from the first scaffold to packaging and installation with SHA-256 validation.
- [Panel themes and the UI 3.0 gallery](guides/ui-themes.md): appearance tokens, project themes, screen migration and the component gallery.
- [System architecture](concepts/architecture.md), [Projects](concepts/projects.md) and [Hooks](concepts/hooks.md): the foundations for extending the platform without breaking updates.
- [Understand releases in CI](guides/ci-cd.md) and [How to write and publish documentation](guides/documentation.md): release automation on GitHub and the contract of the living documentation.

## Technical reference

When you need the exact behavior, a function signature, a route or a command:

- [Core CLI](reference/cli/index.md): every `php cli/c2f.php` command for the manager, projects, resources, database, CSS and documentation.
- [API reference](reference/api/index.md): authentication, projects, modules, gateways and distribution.
- [modelo.php library](reference/libraries/modelo.md): templates, variables and HTML blocks.
- [Menus module](reference/modules/menus.md): a complete example of a navigation module served by a widget.

> [!NOTE]
> The documentation is being consolidated from the source code in continuous waves. Subjects not yet migrated to this tree remain available in the repository's legacy collection, under `ai-workspace/en/docs/`.
