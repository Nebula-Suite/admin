---
title: "The modules"
description: "The metapackage nebula/admin requires 25 modules and one theme."
template: concept
edition: free
related:
  - /admin/developer/how-it-works/overview/
  - /admin/developer/how-it-works/definition-engine/
  - /admin/developer/getting-started/what-changes/
---

The metapackage `nebula/admin` requires 25 modules and one theme. The separately maintained UI Bridge is optional and not part of it. All carry the same version.

## At a glance

<div class="cards">
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#the-engine">The engine</a></h3>
<p class="card-body">Loader, grid, form, core, theme.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#the-screens">The screens</a></h3>
<p class="card-body">Content pack and admin screens.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#content-editing">Content editing</a></h3>
<p class="card-body">Editor, media, email, landing pages.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#access-and-identity">Access and identity</a></h3>
<p class="card-body">Roles, passkeys, two-step.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#interop-and-tooling">Interop and tooling</a></h3>
<p class="card-body">Transformers, generators, skins.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#dependencies-between-modules">Dependencies</a></h3>
<p class="card-body">Sequence your own module.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
</div>

## The engine

| Package | Module | Purpose |
| --- | --- | --- |
| `nebula/module-component` | `Nebula_Component` | Definition loader, merger, snippet resolver, resolver and cache, registries, renderer pool, access control, lifecycle events, JSON schemas, `nebula:compile`, `nebula:lint`, `nebula:lint:options`, `nebula:doctor`, the generate commands |
| `nebula/module-grid` | `Nebula_Grid` | Grid block and templates, collection provider, request applier, column renderers, filters, export, saved views, selection pickers, `nebula:catalog:fix-category-tree` |
| `nebula/module-form` | `Nebula_Form` | Form and EAV form blocks, field renderers, route mounting, validator, save pipeline |
| `nebula/module-core` | `Nebula_Core` | The shell: forced admin theme, layout scoping, menu, command palette, configuration screens, dashboard, branding, the Nebula configuration section |
| `nebula/theme-adminhtml-backend` | theme `Nebula/backend` | Tokens, the Tailwind stylesheet, compiled TypeScript bundles, page templates |

## The screens

| Package | Module | Purpose |
| --- | --- | --- |
| `nebula/module-theme` | `Nebula_Theme` | The content pack: data providers, grid and form definitions, layout handles, snippets and view models for catalog, customers, sales, marketing, content and system screens |
| `nebula/module-menu` | `Nebula_Menu` | Admin menu data and icons |
| `nebula/module-reports` | `Nebula_Reports` | Report grids |
| `nebula/module-store` | `Nebula_Store` | Store, website and store view screens |
| `nebula/module-system` | `Nebula_System` | System screens: cache, index, backups, import and export, notifications |
| `nebula/module-user` | `Nebula_User` | Admin users, roles and locked users |
| `nebula/module-currency` | `Nebula_Currency` | Currency rates and symbols |
| `nebula/module-merchandiser` | `Nebula_Merchandiser` | Category merchandising by drag and drop on its own route, writing a position diff instead of re-saving the category |
| `nebula/module-product-label-storefront` | `Nebula_ProductLabelStorefront` | Draws the product labels on the NFT product card; needs `nebula/magento2-storefront-core`, so it is not part of `nebula/admin` and is developed in the Nebula-Suite/frontend repository |
| `nebula/module-product-label` | `Nebula_ProductLabel` | Product labels over the product image on cards and the product page, assigned by hand or computed for new, discounted and out of stock products |

## Content editing

| Package | Module | Purpose |
| --- | --- | --- |
| `nebula/module-quill` | `Nebula_Quill` | The rich-text field on Quill; sets itself as the default editor on install |
| `nebula/module-directive` | `Nebula_Directive` | Directive, widget and variable pickers for the editor |
| `nebula/module-media` | `Nebula_Media` | The media browser and media index |
| `nebula/module-email-template-editor` | `Nebula_EmailTemplateEditor` | The shared email header and footer editor with a split-pane HTML view, under Marketing › Email Header & Footer, and the panel that assigns a template to the configuration slots that send it |
| `nebula/module-landing-page` | `Nebula_LandingPage` | Campaign landing pages with their own URL, store scope, content, SEO metadata and sitemap entry |

## Access and identity

| Package | Module | Purpose |
| --- | --- | --- |
| `nebula/module-roles` | `Nebula_Roles` | Ten role templates, a role picker that previews the diff before saving, field-level product ACL |
| `nebula/module-passkey` | `Nebula_Passkey` | Passkeys and TOTP two-step for administrators and customers, recovery codes, the `nebula_passkey` two-factor provider |

## Interop and tooling

| Package | Module | Purpose |
| --- | --- | --- |
| `nebula/module-ui-removal` | `Nebula_UiRemoval` | Skips a core UI Component only where a Nebula definition with the same name exists |
| `nebula/module-ui-transformer` | `Nebula_UiTransformer` | `nebula:ui:transform`: converts UI Component XML into draft definitions |
| `nebula/module-crud-generator` | `Nebula_CrudGenerator` | `nebula:crud:generate`: scaffolds a CRUD module from a database table |
| `nebula/module-skin` | `Nebula_Skin` | Skin discovery and the inline token stylesheet; 19 shipped skins |
| `nebula/module-upgrade` | `Nebula_Upgrade` | Detects Nebula Pro packages and shows the in-admin upsell; can be turned off |
| `nebula/module-theme-switcher` | `Nebula_ThemeSwitcher` | Not in the metapackage, install it with `composer require nebula/module-theme-switcher`. Switch between Nebula and another admin theme without uninstalling |

`Nebula_CrudFixture` exists in the source repository as generator output for the generator's tests. It is not in the metapackage and must not be installed on a store.

## Dependencies between modules

Every module declares its dependencies in `module.xml` `<sequence>` and in its `composer.json`. The graph has no cycles. A module of yours that ships definitions should sequence after `Nebula_Component`, `Nebula_Grid`, `Nebula_Form` and, if it overlays a shipped definition, after the module that ships it.
