---
title: "Site administration with Tailwind"
description: "A practical guide to running products, coupons, affiliates, shipping, orders, subscriptions, gateways, presentations and operations modules in the site panel."
section: guides
order: 96
verified_at: 914c7b10
---

# Site administration with Tailwind

In this guide you will see how to run the commercial and operations modules of the **Conn2Flow Site** project in the admin panel.

Every module uses the same Tailwind v4 visual base as the Core: forms, selectors, tabs, cards, tables and help tips follow a consistent pattern. You can reach any module from the side menu or from the Dashboard.

> [!NOTE]
> Whether you see each module and its actions depends directly on your user profile's permissions. This guide describes how the interface works; it does not grant access to restricted operations.

## Products and catalog

- **Products:** edit the item description with the Quill editor, pick the image with the admin file picker and review the price, promotional value, period and shipping rules. Money fields show a formatted mask on screen but are sent to the server as decimals. Always check the media chosen in the picker before saving. The product's public page has visual editing and a direct link; actions such as deactivate and delete have their own tips, and deleting requires explicit confirmation.
- **Stripe Products:** places the title and main actions before the synchronization block. Products linked to Stripe inherit protected data from the source: the locked fields are read-only and must not be used to try to change the original Stripe price.
- **Products Index:** shows listing templates as compact cards, with a widget preview and a quick copy button.
- **Product Types and Product Reviews:** share the panel's standard fields, selectors, checkboxes and buttons.

## Coupons and affiliates

When you create a coupon, **pick the discount type first** before typing the value. The interface switches automatically between two fields:

- **Percentage:** accepts values from `0` to `100`, with up to two decimal places.
- **Fixed amount:** shows a money mask according to the selected currency.

Only the visible field sends `discount_value` to the server; the other stays hidden and disabled to avoid conflicts. The minimum amount field applies a money mask as well. Under **Onde Vale** (where it applies), you can select several products or subscriptions; the duration field controls the recurrence-specific options.

The **Affiliates** modules follow the same pattern for money fields, percentages and shared controls.

> [!IMPORTANT]
> Visual masks make typing easier, but limits, eligibility rules and authorizations are still validated on the server. A value formatted on screen never stands for a payment or payout confirmation.

## Shipping, orders and reports

- **Shipping Methods:** gathers the listing and the form for delivery methods with name, type and a JSON configuration. The types available in the interface are `fixed_table`, `free_over`, `pickup` and `melhor_envio`. Review the JSON required by the chosen type before saving. The edit and delete buttons have explanatory tips, and deleting goes through a confirmation form.
- **Orders:** uses the panel's shared selectors in the buyer form.
- **Sales Reports:** brings a type selector and standardized filters; check the active filters before generating the report.
- **Analytics Manager:** applies the same searchable selector on the main page and in the pipeline.

Standardizing the controls improves usability, but it does not change calculation rules or how external integrations behave.

## Subscriptions and gateways

- **Subscriptions:** keeps floating selectors, edit actions with tips and a dedicated modal for the logo.
- **Plans and service stages:** use standardized fields and compact copy buttons.
- **Gateways:** highlights which provider is set as the default. Configuring a gateway still requires filling in the integration credentials completely.

> [!TIP]
> Refreshing the screens does not replace validating real charges. Always test new gateway settings in the provider's sandbox/test environment before operating in production.

## Presentations and Dashboard

To create or adjust a presentation, open the **Presentations** module, click **Editar Visual** (visual edit) and review the slides. To embed it in the home panel, go to **Widgets e Métricas** (widgets and metrics) on the Dashboard, select `presentations` and choose the active record in the current language.

Controls such as arrows, indicator dots, the counter and the progress bar appear according to the options ticked in the presentation and require more than one slide. The full-screen button also depends on the matching option being enabled.

On the public front end, the widget loads the authored CSS and the template's `head` before the record's own styles: the template's partial precompiled stylesheet is not injected after the page stylesheet, which preserves the slides' responsive behavior. On the Dashboard, the iframe's Tailwind compiler generates the full stylesheet last, and the presentation takes up the card's whole usable height. See more details in [Dashboard](../reference/modules/dashboard.md).

## Operations, content and documentation

- **Host Manager:** keeps the shared navigation bar across its seven admin screens. The actions menu closes automatically when you click outside it, and titles and icons follow the panel's pattern.
- **Social Connections, Social Apps, 3D catalog and distributed modules:** adopt the same Tailwind structure, each with its own operations and permissions. The editor's Social Workspace depends on the project modules that provide it.
- **Documentation:** shows the status of the latest documentation build. The private guides in `documentation/<module>/` list the actions declared in the admin manifest and filter the edit, clone and view pages. The public `docs/` collection is generated from the bilingual Markdown: editing the generated resources directly in the panel does not persist and will be overwritten by the next build.

## Verified sources

Content checked against the controllers, scripts, widgets, manifests and authoring pages of the `products`, `stripe-products`, `products-index`, `product-types`, `product-reviews`, `coupons`, `affiliates`, `shipping-methods`, `orders`, `sales-reports`, `analytics-manager`, `subscriptions`, `subscriptions-plans`, `subscriptions-service-stages`, `gateways-pagamentos`, `presentations`, `host-manager` and `documentation` modules of the Conn2Flow Site (consolidation `a7192e75`). The shared contracts are described in [Administrative interface](../concepts/admin-interface.md) and [Controls](../reference/libraries/controles.md).
