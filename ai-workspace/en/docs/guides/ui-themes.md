---
title: "Panel themes and the UI 3.0 gallery"
description: "How to use the appearance tokens, create a project theme, migrate a screen, check the result in the gallery and bring themes to the public site."
section: guides
order: 85
sources:
  - gestor/assets/interface/controles.css
  - gestor/resources/themes/classic/classic.css
  - gestor/resources/themes/light/light.css
  - gestor/resources/themes/dark/dark.css
  - gestor/bibliotecas/aparencias.php
  - gestor/bibliotecas/usuario-preferencias.php
  - gestor/assets/global/acesso-aparencia.css
  - gestor/assets/global/acesso-aparencia.js
  - cli/scripts/ui_inventario.py
  - gestor/assets/interface/html-editor.js
  - gestor/assets/global/global.js
  - gestor/assets/interface/pdf-viewer.js
  - gestor/gestor.php
  - gestor/modulos/admin-environment/admin-environment.php
verified_at: 3cc0f37b6
---

# Panel themes and the UI 3.0 gallery

The panel has four themes, **Original**, **Classic**, **Light** and **Dark**, and a project can bring its own. Original and Light use the same family of blue; in Light the side menu is light too and outlines are stronger. Classic resembles the old panel. Dark has a dark background and light text, in the same family of blue; when printed, the page comes out light. A theme changes the value of the `--c2fc-*` CSS variables. A screen that uses these variables follows any theme; a screen with fixed colors does not.

Public pages have a theme of their own, separate from the panel: see [Site themes](#site-themes). Both defaults, and where each feature is on, are chosen in the **Themes** tab of `/admin-environment/`.

The feature is turned on with `ADMIN_APPEARANCE_ENABLED=true` in the project `.env` and is off by default. `ADMIN_APPEARANCE_DEFAULT` sets the theme for people who have not chosen one yet.

With the flag on, an optional row in `variaveis` (module `_sistema`, group `aparencias`, id `configuracao`) adjusts the installation without touching the `.env`. The value is JSON: `{"padrao": "dark", "ativa": null}`. `padrao` picks the theme for people who have not chosen one and comes before `ADMIN_APPEARANCE_DEFAULT`; `"ativa": false` turns themes off in the panel and in the site toolbar. It applies to signed-in users, one read per page; visitors cause no query. With `ADMIN_APPEARANCE_ENABLED=false` none of this is read: the configuration never turns the feature on.

### If a theme makes the panel unreadable

Sign in and add `?aparencia-emergencia=1` to the address. The page opens in Original for that request only, without changing your choice. To switch for good, open `/perfil-usuario/?aparencia-emergencia=1`, go to **Preferences** and use **Restore original**, or pick another theme in the account menu. Once saved, the parameter leaves the address; switching languages drops it too. Inner windows (iframes) of the page keep the chosen theme.

### Appearance on the access screens

With `ACCESS_APPEARANCE_ENABLED=true` in the `.env`, in addition to `ADMIN_APPEARANCE_ENABLED=true`, the public access screens (sign-in, sign-up, password recovery and reset, second factor) get a picker in the header with **Light**, **Dark** and **Original**. It is off by default. With either one set to `false`, these screens come out as they always have, with no extra query.

- It applies to every page that uses the `layout-pagina-sem-permissao-tailwind` layout. A copy of the layout made by a project only gets the picker if it carries the block between `<!-- aparencia-acesso < -->` and `<!-- aparencia-acesso > -->`.
- The choice stays in the browser for one year, in the `_C2FCAP_…` cookie, with `original`, `light` or `dark` and nothing else. People who have not chosen see Original.
- The visitor's choice and the account preference never mix: signing out does not carry the account theme to the sign-in screen, and signing in does not change the account.
- `"ativa": false` in the installation configuration also removes the picker. Project themes are not part of it.
- In Dark, the project logo gets a light background and the default Core logo does not. The server decides and marks the image with `data-c2f-logo="@[[pagina#logo-origem]]@"`; a copy of the layout without that attribute decides by the address. A Core logo from an old version left in the installation is treated as the project's.
- The response carries `Vary: Cookie` and, if the page set no other, `Cache-Control: private, no-cache`. If you run your own cache in front of the site, keep these screens out of it.

## Accessibility preferences

Under **Preferences**, in the profile, each user picks the text scale (100%, 112% or 125%) and turns high contrast on. Both work on top of any theme, even with themes turned off, and only on panel pages, iframes included. The rules are at the end of `controles.css`.

The server adds `data-c2f-escala-texto="112"` (or `"125"`) and `data-c2f-contraste="alto"` to `<html>`, only when the choice differs from the default.

- **Scale:** the root grows, so sizes in `rem` already follow. Sizes written in px use the `--c2fc-escala` variable: `font-size: calc(13px * var(--c2fc-escala, 1))`. A project that redefines `--c2fc-texto-*` in px has to multiply the same way. With `rem`, do not use the variable, or it grows twice.
- **Contrast:** `--c2fc-tx-*`, `--c2fc-borda-*` and `--c2fc-campo-borda` are rebuilt from `--c2fc-tx-forte` and `--c2fc-superficie` (without `color-mix()`, they become `tx-forte` itself). Focus and the side menu change too. These rules win over those of a project theme. With a theme active, the action color does not change; in Original, it gets one shade darker.

## Open the gallery

The gallery shows the real Core components in any theme and language, side by side. It is a development tool in `tests/Fixtures/req388/`, outside the product package, and needs no database. From the repository root, with PHP 8.4 or later, Node and `npm ci` done:

```bash
php -S localhost:8388 tests/Fixtures/req388/galeria.php
```

Open `http://localhost:8388/?idioma=en`. The first load compiles Tailwind and takes a few seconds. Stop it with Ctrl+C.

- **Theme** changes only the sample and saves nothing. **Language** reloads only the sample.
- **Compare two samples** opens the second one. The address keeps the state: `/?a=original.pt-br.controles&b=classic.en.controles` (theme, language and tab of each sample). The identifiers are `original`, `classic`, `light` and `dark`.
- To see a sample full screen: `/_galeria/amostra?idioma=en&tema=classic&tab=listas`.
- Edited a component, `controles.css` or a theme? Reload the page. If a Core file is missing, the gallery stops and names it.

The test starts its own server. With `C2F_GALERIA_CAPTURAS`, it also saves the measured contrast and images of the themes at 1440 px, 393 px and 200% zoom, in a folder that already exists:

```bash
npx playwright test tests/E2E/req388-galeria.spec.js
C2F_GALERIA_CAPTURAS=folder npx playwright test tests/E2E/req388-galeria.spec.js
```

## Pick the token by role

Choose by use, not by the closest color. Names such as `slate-100` are Tailwind colors.

### Background and surfaces

| Token | Use | Original | Classic | Light | Dark |
| --- | --- | --- | --- | --- | --- |
| `--c2fc-fundo` | Content area background | `slate-100` | `#f4f5fa` | `#f6f8fb` | `#0b1120` |
| `--c2fc-superficie` | Card, table, dialog | `#fff` | `#ffffff` | `#ffffff` | `#151e30` |
| `--c2fc-superficie-2` | Table header, card strip | `#f8fafc` | `#f8f9fa` | `#f4f7fa` | `#1b263a` |
| `--c2fc-superficie-3` | Neutral hover, disabled field | `#f1f5f9` | `#eef1f4` | `#eaeff5` | `#24314a` |
| `--c2fc-selecao` | Selected row or item | `#f0f9ff` | `#e8f4fd` | `#e0f2fe` | `#12344c` |
| `--c2fc-sobreposicao` | Color behind dialogs | `#0f172a` | `#152740` | `#0f172a` | `#020617` |

### Text

| Token | Use | Original | Classic | Light | Dark |
| --- | --- | --- | --- | --- | --- |
| `--c2fc-tx-forte` | Headings | `#0f172a` | `#2c3e50` | `#0f172a` | `#f1f5f9` |
| `--c2fc-tx` | Main text | `#1e293b` | `#2c3e50` | `#1e293b` | `#e2e8f0` |
| `--c2fc-tx-medio` | Labels | `#334155` | `#34495e` | `#334155` | `#cbd5e1` |
| `--c2fc-tx-2` | Secondary text | `#475569` | `#5f6b6c` | `#475569` | `#b6c2d3` |
| `--c2fc-tx-3` | Help and metadata | `#64748b` | `#5f6b6c` | `#546278` | `#a6b3c7` |
| `--c2fc-tx-4` | Placeholder and subtle icon | `#94a3b8` | `#616e6f` | `#5b697f` | `#9aa8bd` |

### Borders, fields and focus

| Token | Use | Original | Classic | Light | Dark |
| --- | --- | --- | --- | --- | --- |
| `--c2fc-borda-suave` | Inner divider | `#f1f5f9` | `#e9ecef` | `#e6ebf2` | `#222e45` |
| `--c2fc-borda-base` | Card and table outline | `#e2e8f0` | `#dee2e6` | `#d3dce7` | `#31405b` |
| `--c2fc-borda-forte` | Secondary button outline | `#cbd5e1` | `#7d8a96` | `#76869c` | `#7586a1` |
| `--c2fc-borda-hover` | Outline on hover | `#94a3b8` | `#5f6b6c` | `#475569` | `#9aa8bd` |
| `--c2fc-campo-bg` | Field background | `#fff` | `#ffffff` | `#ffffff` | `#0f1728` |
| `--c2fc-campo-borda` | Field outline | `#cbd5e1` | `#7d8a96` | `#76869c` | `#7586a1` |
| `--c2fc-foco` | Focus outline | `sky-600` | `#1565a8` | `#0369a1` | `#7dd3fc` |

### Action

| Token | Use | Original | Classic | Light | Dark |
| --- | --- | --- | --- | --- | --- |
| `--c2fc-acao` | Primary button, active tab, switch on | `#0284c7` | `#1565a8` | `#0369a1` | `#38bdf8` |
| `--c2fc-acao-escuro` | Action hover and links | `#0369a1` | `#114f85` | `#075985` | `#7dd3fc` |
| `--c2fc-acao-texto` | Action text on a light background | `#075985` | `#114f85` | `#075985` | `#bae6fd` |
| `--c2fc-acao-claro` | Light action background | `#f0f9ff` | `#eef6fc` | `#f0f9ff` | `#112c42` |
| `--c2fc-acao-suave` | Chip and highlight background | `#e0f2fe` | `#e8f4fd` | `#e0f2fe` | `#143a55` |
| `--c2fc-acao-borda` | Light action border | `#bae6fd` | `#a9cdea` | `#bae6fd` | `#1c4c6c` |
| `--c2fc-acao-realce` | Chip outline on hover | `#7dd3fc` | `#2185d0` | `#0ea5e9` | `#38bdf8` |
| `--c2fc-acao-foco` | Focused field border | `#0ea5e9` | `#1678c2` | `#0a3a58` | `#7dd3fc` |
| `--c2fc-acao-anel` | Ring around the focused field | `rgba(14, 165, 233, .25)` | `rgba(33, 133, 208, .3)` | `rgba(3, 105, 161, .7)` | `rgba(56, 189, 248, .35)` |

### Shadow and radius

| Token | Use | Original | Classic | Light | Dark |
| --- | --- | --- | --- | --- | --- |
| `--c2fc-sombra-1` | Card | `0 1px 2px rgba(15,23,42,.05)` | `0 1px 3px rgba(0, 0, 0, .1)` | `0 1px 3px rgba(15, 23, 42, .08)` | `0 1px 2px rgba(0, 0, 0, .4)` |
| `--c2fc-sombra-2` | Dialog and open list | `0 20px 25px -5px rgba(0,0,0,.2)` | `0 8px 25px rgba(21, 39, 64, .3)` | `0 20px 25px -5px rgba(15, 23, 42, .22)` | `0 0 0 1px #31405b, 0 20px 25px -5px rgba(0, 0, 0, .6)` |
| `--c2fc-raio-sm` | Chip and small control | `6px` | `4px` | `6px` | `6px` |
| `--c2fc-raio-md` | Button and field | `8px` | `4px` | `8px` | `8px` |
| `--c2fc-raio-lg` | Card | `12px` | `8px` | `12px` | `12px` |

### Side menu

| Token | Use | Original | Classic | Light | Dark |
| --- | --- | --- | --- | --- | --- |
| `--c2fc-lateral` | Background | `slate-900` | `#ffffff` | `#e8eef5` | `#0f1727` |
| `--c2fc-lateral-texto` | Text | `slate-100` | `#2c3e50` | `#1e293b` | `#e2e8f0` |
| `--c2fc-lateral-texto-2` | Menu item | `slate-300` | `#2c3e50` | `#334155` | `#cbd5e1` |
| `--c2fc-lateral-texto-forte` | Item on hover | `white` | `#114f85` | `#0f172a` | `#ffffff` |
| `--c2fc-lateral-titulo` | Group title | `#94a3b8` | `#5f6b6c` | `#4d5b70` | `#9aa8bd` |
| `--c2fc-lateral-ativo` | Active item background | `slate-800` | `#e8f4fd` | `#ffffff` | `#12344c` |
| `--c2fc-lateral-ativo-texto` | Active item text | `#38bdf8` | `#1565a8` | `#075985` | `#7dd3fc` |
| `--c2fc-lateral-hover` | Hover background | `slate-800` | `#eef1f4` | `#d9e3ee` | `#1f2b42` |
| `--c2fc-lateral-borda` | Dividers | `slate-800` | `#dee2e6` | `#cbd7e4` | `#2a3850` |
| `--c2fc-lateral-controle` | Header buttons | `slate-800` | `#dee2e6` | `#d9e3ee` | `#24314a` |
| `--c2fc-lateral-controle-hover` | Header buttons on hover | `slate-700` | `#ced4da` | `#c7d4e2` | `#31405b` |
| `--c2fc-lateral-versao` | Version badge | `slate-800` | `#1565a8` | `#075985` | `#24314a` |
| `--c2fc-lateral-versao-texto` | Badge text | `slate-300` | `#ffffff` | `#ffffff` | `#cbd5e1` |
| `--c2fc-lateral-alca` | Width handle | `slate-700` | `#7d8a96` | `#6b7b92` | `#7586a1` |
| `--c2fc-lateral-rolagem` | Scrollbar | `#334155` | `#7d8a96` | `#6b7b92` | `#7586a1` |

### Optional roles

A theme may leave these out; a theme that does looks the same as before.

| Token | Use | When omitted |
| --- | --- | --- |
| `--c2fc-acao-sobre` | Text and icons on `--c2fc-acao` and `--c2fc-acao-escuro`. Set a dark color when the action color is light (4.5:1 on both). Dark uses `#082032` | White |
| `--c2fc-lateral-foco` | Focus outline inside the side menu. Set it when the menu is dark and the content is light (3:1 on `--c2fc-lateral`, `-hover`, `-ativo` and `-controle`). In Firefox, where the outline is the browser's automatic one, the color does not change | The browser focus ring. In Light, menu items (`data-menu-item`) use `--c2fc-foco`; in Dark, a theme rule draws the outline with `--c2fc-foco` |
| `--c2fc-fonte-painel` | Font of the panel shell: side menu, top bar and content without its own font. It also covers the `<body>` (toasts, tooltips and dialogs), with and without the site toolbar | The system font list, even in a project that changes the Tailwind font |
| `--c2fc-fonte-titulo` | Font of `.c2fc-titulo-pagina` and `.c2fc-titulo-secao` | `--c2fc-fonte-sans` |

To change the font of the whole panel, set `--c2fc-fonte-painel` and `--c2fc-fonte-sans` to the same value: the second one belongs to the `c2fc-*` components.

Error, success, warning, information and the `.c2fc-cor-*` palette carry their own meaning and do not follow the tokens. Dark brings dark versions of these colors in its own sheet; a project theme only receives them if it declares Dark as its base ([Inherit the rules of a Core theme](#inherit-the-rules-of-a-core-theme)). The exception in the palette is `.c2fc-cor-grey` and `.c2fc-cor-black`: they are neutral and follow the text, border and surface roles. `--c2fc-pg-*` and `--c2fc-acao-painel*` are internal: a theme never sets them.

## Write the Tailwind class

```html
<!-- Right: follows the theme -->
<div class="border border-[var(--c2fc-borda-base)] bg-[var(--c2fc-superficie)] text-[var(--c2fc-tx)]">

<!-- Wrong: looks the same in every theme -->
<div class="border border-slate-200 bg-white text-slate-800">

<!-- Wrong: Tailwind reads the file as text and does not generate a class built from pieces -->
<div class="bg-[var(--c2fc-<?= $papel ?>)]">
```

Before writing utilities, check for a ready-made control: `controles_botao()`, `controles_campo()`, `controles_select()` and the `.c2fc-botao`, `.c2fc-tabela` and `.c2fc-alerta` classes already follow the theme.

## Create a theme in a project

Without editing the Core, create two files in the project. `resources/themes/themes.json`:

```json
[{ "owner": "my-project", "id": "brand", "name": "My brand", "contexts": "admin", "status": "A" }]
```

`resources/themes/brand/brand.css`:

```css
html[data-c2f-appearance="my-project:brand"] {
    color-scheme: light;
    --c2fc-acao: #6b2a8a;
    --c2fc-acao-escuro: #4f1d68;
    --c2fc-acao-texto: #4f1d68;
    --c2fc-acao-claro: #faf5fc;
    --c2fc-acao-suave: #f3e8f9;
    --c2fc-acao-borda: #d3b5e2;
    --c2fc-acao-realce: #b07acb;
    --c2fc-acao-foco: #6b2a8a;
    --c2fc-acao-anel: rgba(107, 42, 138, .3);
    --c2fc-selecao: #f6effa;
    --c2fc-foco: #6b2a8a;
    --c2fc-acao-sobre: #ffffff;
    --c2fc-lateral-foco: #d3b5e2;
}
html[data-c2f-appearance="my-project:brand"] .tema-my-project--brand-badge { color: var(--c2fc-acao); }
```

- Every rule starts with `html[data-c2f-appearance="<owner>:<id>"]`. Your own classes and animations take the `tema-<owner>--<id>-` prefix; your own variables, `--tema-<owner>--<id>-`.
- `!important`, `*` as a target, `@import` and external files are refused, and one refused snippet removes the whole theme from the picker. The exception is a [font installed on the server](#use-a-font-installed-on-the-server).
- Whatever you leave out comes from Original: change the whole `acao` family, with `selecao` and `foco`, or some blues remain. If you change a background, also set the text shown on it and check the contrast: 4.5:1 for text and 3:1 for control outlines.
- Each theme has at most 150 KB, including the language adjustment. Above that it leaves the picker, with the reason in the log. Watch embedded fonts and images: the sheet goes into every panel page. The sum of all of them is capped too: see [Weight limits](#weight-limits).
- The theme thumbnail in the profile uses the colors the theme sets.
- Name or adjustment per language: `resources/<language>/themes/`, with the same `owner` and `id`.
- The theme reaches the panel through the normal project flow ([Update and publish a project](deploy-a-project.md)).

- A record changed in the installation itself (`user_modified = 1`) keeps its name, CSS and status in later deploys; the new project CSS is stored in `css_updated`.

The gallery lists the Core themes. Check a project theme in your local panel.

### Use a font installed on the server

The `.woff2` file lives on the server itself, in `dist/fonts/themes/<slug>/` of the public folder or in `contents/fonts/themes/<slug>/` of the Gestor. Either way the address in the CSS is the same:

```css
@font-face {
    font-family: "tema-meu-projeto--marca-inter";
    src: url("/dist/fonts/themes/meu-projeto/inter-400.woff2") format("woff2");
    font-display: swap;
}
html[data-c2f-appearance="meu-projeto:marca"] {
    --c2fc-fonte-painel: "tema-meu-projeto--marca-inter", system-ui, sans-serif;
    --c2fc-fonte-sans: "tema-meu-projeto--marca-inter", system-ui, sans-serif;
}
```

- It is only valid in the `src` of `@font-face`, written exactly like this: `<slug>` with lowercase letters, digits and hyphens; the file name with the same plus `_`; `.woff2` extension. An external address, `..`, `%`, `?` or `#` removes the theme from the picker.
- Always write it from `/dist/`, even when the Gestor runs in a subfolder: the server adds the root when it builds the page.
- A file in `dist` stays in the browser cache for up to one year. When you replace the font, use another file name.
- Publishing assets neither deletes nor changes these fonts.

### Inherit the rules of a Core theme

A project theme can only have rules on its own classes, and Dark depends on many rules on the panel components. To receive them, declare the base in the token rule:

```css
html[data-c2f-appearance="my-project:night"] {
    color-scheme: dark;
    --tema-my-project--night-base: dark;
    --c2fc-fundo: #101418;
}
```

- The base is `original`, `classic`, `light` or `dark`. Without the declaration nothing is inherited.
- You get the base rules on components, not the tokens: set every token you want different from Original.
- A theme with base `dark`, or with a declared base and `color-scheme: dark`, applies to the screen only; print comes out light.

## Connect a screen to the theme with one attribute

A screen written with `slate`, `sky` and `bg-white` utilities does not need rewriting. Mark the element that wraps the screen:

```html
<main data-c2f-area-tema>…</main>
```

With a theme active, those utilities read the tokens, including in `hover:`, `focus:`, classes set by JS or PHP, and the project's already compiled CSS. With Original, or with the feature off, nothing changes. Each screen opts in: do not mark the layout or `[data-admin-main]`, because projects have their own screens there. A dialog outside the element needs its own attribute.

In Dark, a screen that has not opted in stays light, on a light background, with the menu and the top bar dark. A page inside an iframe without a theme stays light too. The project logo is not recolored: it gets a light background.

| On the screen | With a theme active |
| --- | --- |
| `bg-white`, `slate`, `rounded-md` to `rounded-2xl` | Theme surface, text, border and radius. A field border becomes `--c2fc-campo-borda` |
| `sky` on buttons, links and focus | The `acao` family |
| `bg-sky-50` or `bg-sky-100` as a fixed background | Information: the color changes only in Dark |
| The same background in `hover:` or `data-[…]:`, with `border-sky-600`, `border-sky-700`, `aria-current`, `data-selected="true"`, or with `aria-selected`, `aria-pressed` or `aria-checked` set to `true` | Selection: follows the theme |
| `bg-slate-700` to `bg-slate-950` | Dark block (log, code): the Tailwind colors, so light text stays readable |
| `red`, `amber`, `emerald` and `rose` | Carry their own meaning and do not follow the tokens; Dark darkens them in its own sheet |

- An item selected by JS with `bg-sky-50` alone is read as information. Mark the state with `aria-selected` or `border-sky-600`.
- Preview, author content, thumbnail and code editor inside the area: `data-c2f-area-tema="nao"`. Inside it the utilities return to the Tailwind colors. Text without its own color inherits the page color, which follows the theme. In Dark, the area gets a white background and dark text when the content does not set its own; any class or CSS in the content wins. The `c2fc` controls inside it also stay light.
- The frame of the view screens (`interface-formulario-visualizacao-tailwind`) already carries the attribute, so project content that uses it also follows the active theme. An author preview there needs `data-c2f-area-tema="nao"`.
- `gray`, `blue`, `bg-white!`, hexadecimal colors and module CSS are not covered. Replace them with tokens, as in the next section.
- **A fixed color already on a Core screen:** use `var(--c2fc-pg-t-borda, #ccc)`, with the old color as fallback. The `--c2fc-pg-t-*` names exist only while a theme is active, so nothing changes in Original or with the feature off, even in a project that redefines the public tokens. They are internal and live in `controles.css`.

Add the screen to the `TELAS` list (or `EDITORES`, if it uses the standard add, clone and edit form) in `tests/Fixtures/req389/tela.php` and `tests/E2E/req389-area-tema.spec.js`. The test builds the screen without a database, checks that Original did not change, points out colors the theme did not reach, and measures contrast in every Core theme except Original and in a project theme:

```bash
npx playwright test tests/E2E/req389-area-tema.spec.js
```

### HTML editor, maintenance notice and PDF viewer

These three draw their own interface with JS and also follow the active theme. There is nothing to configure.

- **HTML editor:** the controls that sit inside the page being edited (floating toolbar, CSS picker, dialogs) receive the token values in the `style` of the editor's own containers. The `<html>`, the `<body>`, the styles and the author's elements receive nothing, and the saved HTML does not change. Switching themes works with the editor open. Widget and embed marks and the preview keep their usual colors.
- **Maintenance notice:** the notice shown over the panel during an update follows the theme. In a panel window opened with `?paginaIframe=sim`, it follows the theme when the layout the screen would use outside the iframe receives it; in the site toolbar and in layouts without a theme it keeps the Original colors. The public site and the full-page maintenance screen do not change either.
- **PDF viewer:** the frame (toolbar, buttons and background) follows the theme only inside `data-c2f-area-tema`. With `data-c2f-area-tema="nao"`, on the viewer itself or around it, the frame keeps its usual colors. The PDF pages and the error box never change; the link in the box follows the theme, except in Dark, where it keeps the usual blue because the box is light. With a theme active, the buttons get an outline, and keyboard focus shows on them and on the page area. Everywhere, with or without a theme, the buttons and the page area have names for screen readers, and page changes are announced.
- **Browser without `color-mix()`:** the viewer button background and the veil behind the maintenance notice and the HTML editor windows use a fixed color instead of the mix with the theme color. Nothing turns transparent.

## Styles created by JavaScript or PHP

A new control, notice or badge created in JS or PHP uses the `c2fc-*` classes or the `--c2fc-*` tokens, with no literal color. Older code with no visual defect stays as it is and migrates when a functional request already touches that part (boy-scout rule).

## Migrate a screen

When the attribute is not enough, replace color by color:

1. List the fixed colors: `python cli/scripts/ui_inventario.py --modulo <module>`. The `--saida <folder>` option also saves the suggested replacement in `simulacao.diff`; review it, because it is a suggestion.
2. Replace them in the `pt-br` and `en` resources. To keep Original identical, the replacement uses the internal role with the old color as fallback: `border-slate-200` becomes `border-[var(--c2fc-pg-borda-base,var(--color-slate-200))]`. On a new screen, use the public token directly.
3. **Class toggled by JS:** change the HTML and the JS together. If the HTML loses `bg-slate-100` and the JS still calls `classList.toggle('bg-slate-100')`, the state stops working. The inventory marks these cases as toggled by JS. When possible, use an attribute (`aria-selected`, `data-*`) and style by it.
4. **Cited class:** if JS, PHP or another component uses a class that only this HTML made Tailwind generate, cite it in an HTML comment. Otherwise it disappears from the compiled CSS.
5. **Bridge:** projects with already compiled CSS do not know the new classes; `controles.css` delivers them between the `c2f:ponte-utilities` markers. After creating a `*-[var(--c2fc-…)]` class in the Core, regenerate the block (first line) and confirm (second).
6. Bump the version of the changed resource and compare Original, Classic, Light and Dark in the gallery or on the screen, at 1440 and 393 px.

```bash
REQ373_GERAR_PONTE=1 npx vitest run tests/Unit/JS/req373-ponte-utilities.test.js
npx vitest run tests/Unit/JS/req373-ponte-utilities.test.js
```

## When the sentinel fails

`Req388SentinelaCorTest` compares the repository with `tests/Fixtures/req388/linha-de-base-cores.json` and fails when a new literal color appears. To see which ones:

```bash
python cli/scripts/ui_inventario.py --sentinela --base tests/Fixtures/req388/linha-de-base-cores.json
```

- **The color should follow the theme:** replace it with a token. This is the common case.
- **The color is the fallback of a token**, as in `var(--c2fc-tx, #1e293b)`: it does not count, as long as the token exists in `:root` in `controles.css`. If it was reported, check the token name. The fallback of `--c2fc-pg-t-*` does count: it is the color Original shows. If it is the old color, renew the baseline.
- **The color really is fixed** (brand, author content, drawing): add the file, the classification and the reason (`motivo`) to `cli/scripts/ui_inventario.excecoes.json`. Prefer narrowing by `valor` or `linha` over releasing the whole file.
- **The file was renamed or the classification changed:** the baseline key is file, classification and value. Check the list and renew the baseline.

Removing a fixed color never makes the sentinel fail. After a migration, renew the baseline in the same commit, so the removed color cannot come back:

```bash
python cli/scripts/ui_inventario.py --gravar-base tests/Fixtures/req388/linha-de-base-cores.json
git diff --stat tests/Fixtures/req388/linha-de-base-cores.json
```

Only renew it when the list of new colors is empty or explained in the review.

## Site themes

A site theme changes the public pages. It is separate from the panel theme, and both can be on the same page: a signed-in administrator sees the site in the site theme and the site toolbar in the panel theme, and neither changes the other.

| | Panel | Public site |
| --- | --- | --- |
| Theme context (`contexts`) | `admin` | `site` |
| CSS variables | `--c2fc-*` | `--c2fs-*` |
| Attribute on `<html>` | `data-c2f-appearance` | `data-c2f-site-theme` |
| Opt-in | layout with `data-c2f-aparencias="1"` | layout with `data-c2f-site-tema="1"` |
| Flag in `.env` | `ADMIN_APPEARANCE_ENABLED` | `SITE_THEME_ENABLED` |
| Who chooses | each user, over an installation default | only the installation default |

A theme belongs to one context only. With `"contexts": "admin,site"` it is refused in both, with an entry in the log.

### Opt a layout in

```html
<html lang="en" data-c2f-site-tema="1">
```

Without this mark the layout does not change. With it, the feature on and a theme in use, the server puts `data-c2f-site-theme="<id>"` on `<html>` and only that theme's CSS, in a `<style data-c2f-css-role="site-theme">` after all the page CSS. With no theme set, or with one that is not valid, the page comes out as the project made it: no attribute and no sheet.

Opting in alone changes no color. Your own rules do, by reading `var(--c2fs-…)`.

### Site variables

| Group | `--c2fs-*` variables | Type |
| --- | --- | --- |
| Brand | `primaria`, `primaria-hover`, `primaria-sobre`, `secundaria`, `secundaria-hover`, `secundaria-sobre`, `acento` | color |
| Surfaces | `fundo`, `secao-alt`, `superficie`, `superficie-elevada`, `borda`, `borda-forte` | color |
| Header and footer | `header-bg`, `header-tx`, `footer-bg`, `footer-tx` | color |
| Text | `tx-titulo`, `tx-corpo`, `tx-suave`, `link` | color |
| Typography | `fonte-titulo`, `fonte-corpo` | font |
| Geometry | `raio-botao`, `raio-card`, `raio-input` | length |
| Geometry | `largura-max` | width |
| Geometry | `sombra-card`, `sombra-elevada` | shadow |

The full name takes the prefix: `--c2fs-primaria`, `--c2fs-tx-titulo`. The names keep their Portuguese words in every language. Those ending in `-sobre` are the color of text on top of that background. The list is closed; `aparencia_site_tokens()` returns it in PHP.

The Core sets no values for them. So always write the current value as fallback, `var(--c2fs-x, <current value>)`: without a theme, or with a theme that does not set that variable, the result is today's.

### Create a site theme

As in the panel, it takes two files in the project. `resources/themes/themes.json`:

```json
[{ "owner": "my-project", "id": "night", "name": "Night", "contexts": "site", "status": "A" }]
```

`resources/themes/night/night.css`:

```css
html[data-c2f-site-theme="my-project:night"] {
    color-scheme: dark;
    --c2fs-fundo: #0b1120;
    --c2fs-secao-alt: #111a2b;
    --c2fs-superficie: #151e30;
    --c2fs-borda: #31405b;
    --c2fs-borda-forte: #7586a1;
    --c2fs-tx-titulo: #f1f5f9;
    --c2fs-tx-corpo: #e2e8f0;
    --c2fs-tx-suave: #a6b3c7;
    --c2fs-primaria: #38bdf8;
    --c2fs-primaria-hover: #7dd3fc;
    --c2fs-primaria-sobre: #082032;
    --c2fs-raio-card: 16px;
}
html[data-c2f-site-theme="my-project:night"] .tema-my-project--night-highlight { border-top: 4px solid var(--c2fs-primaria); }
```

This example is refused, and one refused piece takes the whole theme out:

```css
/* refused: panel variable in a site theme */
html[data-c2f-site-theme="my-project:night"] { --c2fc-acao: #38bdf8; }
/* refused: rule without the theme scope */
.hero { background: #000; }
/* refused: the target is a project class, without the theme prefix */
html[data-c2f-site-theme="my-project:night"] .hero { background: #000; }
/* refused: ordinary property in the scope-only rule */
html[data-c2f-site-theme="my-project:night"] { background: #000; }
/* refused: variable outside the list */
html[data-c2f-site-theme="my-project:night"] { --c2fs-highlight: #000; }
/* refused: !important and external address */
html[data-c2f-site-theme="my-project:night"] .tema-my-project--night-badge { background: url("https://example.test/a.png") !important; }
```

- Every rule starts with `html[data-c2f-site-theme="<owner>:<id>"]`.
- A variable the theme does not set keeps the page fallback. A dark theme has to set every background and text the page uses, `-hover` included, or light text ends up on a light background.
- The scope-only rule takes the `--c2fs-*` variables of the table, your own (`--tema-<owner>--<id>-*`) and `color-scheme`.
- In the other rules, the target element needs a `tema-<owner>--<id>-*` class. The theme does not style project classes: the project connects them to the theme, with `var()`.
- The panel theme prohibitions apply too: `!important`, `*` as target, `@import`, external files and `<`. An installed font follows [the same rules](#use-a-font-installed-on-the-server), with `--c2fs-fonte-titulo` and `--c2fs-fonte-corpo`.
- A site theme does not mention other `--c2f…` variables, such as the panel ones, and a panel theme does not mention `--c2fs-*`.
- There is no base inheritance (`original`, `dark`) and no Original theme: "no theme" is the project look.
- The Core does not measure contrast. Check 4.5:1 between each text and the background it appears on.
- Name or adjustment per language goes in `resources/<language>/themes/`; the theme needs its base row in `themes.json`. It is published by the project's normal flow.

### Use the variables on pages

The examples assume that the value to the right of each variable is what the project already uses.

```html
<!-- Hero -->
<section class="bg-[var(--c2fs-secao-alt,#f8fafc)] py-16">
    <div class="mx-auto max-w-[var(--c2fs-largura-max,72rem)] px-4">
        <h1 class="text-[color:var(--c2fs-tx-titulo,#0f172a)] [font-family:var(--c2fs-fonte-titulo,inherit)]">Title</h1>
        <p class="text-[color:var(--c2fs-tx-corpo,#334155)]">Supporting text.</p>
        <a href="#contact" class="inline-block rounded-[var(--c2fs-raio-botao,8px)] bg-[var(--c2fs-primaria,#0369a1)] px-5 py-3 text-[color:var(--c2fs-primaria-sobre,#ffffff)] hover:bg-[var(--c2fs-primaria-hover,#075985)]">Contact us</a>
    </div>
</section>

<!-- Card -->
<article class="rounded-[var(--c2fs-raio-card,12px)] border border-[var(--c2fs-borda,#e2e8f0)] bg-[var(--c2fs-superficie,#ffffff)] p-6 shadow-[var(--c2fs-sombra-card,0_1px_3px_rgba(0,0,0,.1))]">
    <h3 class="text-[color:var(--c2fs-tx-titulo,#0f172a)]">Card</h3>
    <p class="text-[color:var(--c2fs-tx-suave,#64748b)]">Detail.</p>
</article>

<!-- Form -->
<label class="text-[color:var(--c2fs-tx-corpo,#334155)]" for="email">Email</label>
<input id="email" type="email" class="rounded-[var(--c2fs-raio-input,8px)] border border-[var(--c2fs-borda-forte,#cbd5e1)] bg-[var(--c2fs-superficie,#ffffff)] text-[color:var(--c2fs-tx-corpo,#334155)]">

<!-- Footer -->
<footer class="bg-[var(--c2fs-footer-bg,#0f172a)] text-[color:var(--c2fs-footer-tx,#cbd5e1)]">…</footer>
```

Hand-written CSS works the same way: `.hero { background: var(--c2fs-secao-alt, #f8fafc); }`. In a Tailwind arbitrary class, a space inside the value becomes `_`.

### Turn it on and choose the theme

In the project `.env`:

```ini
SITE_THEME_ENABLED=true
# optional: theme while nothing is chosen in the panel
SITE_THEME_DEFAULT=my-project:night
```

`SITE_THEME_ENABLED` comes as `false` and does not depend on `ADMIN_APPEARANCE_ENABLED`. Off, the HTML is the usual one and no query is made. On, a page of an opted-in layout reads the installation configuration and the theme in use. The distributed channel is left out.

In the **Themes** tab of `/admin-environment/`, the administrator turns **Themes on the public site** on or off, which writes `SITE_THEME_ENABLED` to the `.env`, and picks the **Default site theme**. **Project look (no theme)** is always an option. The choice goes into the same configuration row as the panel (`variaveis`, `_sistema`/`aparencias`/`configuracao`), in the keys `padrao_site` and `ativa_site`. `"ativa_site": false` turns it off; the database never turns back on what the `.env` turns off.

When the default that was set, for the panel or the site, is turned off or was refused, the tab says so, shows the one in use and leaves no theme selected. The old default takes over again by itself if it becomes available; to avoid that, choose a theme (it can be the one already in use) and save.

Each page takes the first theme that is valid, in this order:

1. the one of an administrator preview;
2. the page's own (`$_GESTOR['pagina#tema-site']`), a reserved hook that the Core does not fill today;
3. the default saved by the Themes tab (empty means no theme, and the search stops here);
4. `SITE_THEME_DEFAULT`;
5. none.

If a theme makes the site unreadable, choose **Project look (no theme)** in the Themes tab or turn the flag off.

### Weight limits

- Each theme, panel or site, has at most 150 KB, including the language adjustment. Above that it is refused, and the resource build warns with the id, the size and the limit.
- The sheet of panel themes is capped at 600 KB in total. Above that, project themes leave from the end of the catalog, with an entry in the log; Original, the theme in use, the default and inherited bases stay.
- On the site only one theme is sent per page.

### Preview a public page

A module can show a real public page in an iframe, with a theme not yet published as the default:

```php
$url = aparencia_site_previa_url('about/', 'my-project:night'); // '' instead of the theme = the page as it is
```

The function returns `''` when it cannot issue the address. The caller checks the user's permission first. To open it in another language, put it in front of the path (`en/about/`); without it, the language of the current request applies. The address is valid for 15 minutes, only for that user and session, on that path and language, in a same-origin iframe and on a page without access restriction. The browser has to send the `Sec-Fetch-*` headers, which requires HTTPS (or `localhost`). In the preview the site toolbar is gone, `<html>` carries `data-c2f-site-previa="1"` and the response has `no-store`, `noindex` and `frame-ancestors 'self'`. A second CSP (`connect-src 'none'; form-action 'none'; worker-src 'none'`) makes the browser block whatever the page tries to send; for that reason, content it loads with `fetch` does not show in the preview. Nothing is saved, and it works with `SITE_THEME_ENABLED` off. An expired address, or someone else's, shows the normal page.

### Refuse a theme as default

Before saving a default theme, panel or site, the Core asks the filter `aparencias` / `padrao.recusar`. A project can refuse, for instance, a theme without contrast. In [`project/hooks/hooks.json`](../concepts/hooks.md):

```json
{
    "controllers": { "aparencias": "aparencias.hooks.php" },
    "filters": { "aparencias": { "padrao.recusar": "my_project_refuse_theme" } }
}
```

`project/hooks/controllers/aparencias.hooks.php`:

```php
<?php
function my_project_refuse_theme($refusal, array $data){
    // $data: 'contexto' (admin|site), 'id', 'tema' (['id', 'nome', 'css'])
    if($data['contexto'] === 'site' && strpos($data['tema']['css'], '--c2fs-tx-corpo') === false){
        return 'The theme has to set the text color.';
    }
    return $refusal;
}
```

Returning a text refuses: nothing is saved and the Themes tab shows it. Themes coming from `SITE_THEME_DEFAULT` and `ADMIN_APPEARANCE_DEFAULT` do not go through the filter. Original and "no theme" do not go through the filter. An error inside the function goes to the log and does not refuse.

### Adopt gradually in an existing project

1. Pick one layout and add `data-c2f-site-tema="1"`. With the flag off nothing changes.
2. Replace fixed colors, fonts, radii, width and shadows with `var(--c2fs-x, <current value>)`, one block at a time: header and footer first, then sections, cards and forms.
3. Check the page with the flag off: it must be identical.
4. Create a theme that repeats the current values, turn the flag on and check again: the look does not change.
5. Create the different theme and see what did not follow. What is left is a fixed color.
6. Check contrast, focus and hover at 1440 and 393 px before choosing the theme as default.

A layout without the mark and a page that does not use the variables stay as they are.
