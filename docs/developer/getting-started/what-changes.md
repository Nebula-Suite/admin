---
title: "What changes on install"
description: "Nebula is not a skin over the stock admin."
template: reference
edition: free
related:
  - /admin/developer/getting-started/install/
  - /admin/developer/getting-started/upgrade-and-opt-out/
  - /admin/developer/how-it-works/replacing-screens/
---

Nebula is not a skin over the stock admin. Installing it changes the backend in ways you should know before you run `setup:upgrade` on a store with history.

## Where to start

Pick the card for what you want to do.

<div class="cards">
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#the-admin-theme-is-forced">The admin theme is forced</a></h3>
<p class="card-body">The theme is set and locked.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#core-screens-are-replaced">Core screens are replaced</a></h3>
<p class="card-body">Core screens swapped for Nebula's.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#configuration-values-set-on-install">Configuration values set on install</a></h3>
<p class="card-body">Config values written on install.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#database-tables-added">Database tables added</a></h3>
<p class="card-body">New tables and their purpose.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#one-customer-attribute-added">One customer attribute added</a></h3>
<p class="card-body">The one added customer attribute.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#menu-roles-and-acl">Menu, roles and ACL</a></h3>
<p class="card-body">How the menu and ACL change.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#two-step-verification">Two-step verification</a></h3>
<p class="card-body">What two-step verification does.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#what-does-not-change">What does not change</a></h3>
<p class="card-body">What stays as Magento ships it.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
</div>

<section class="panel">

## The admin theme is forced

A plugin on `Magento\Theme\Model\View\Design` returns `Nebula/backend` for every adminhtml theme lookup. The theme has no parent, so nothing from `Magento/backend` loads: no RequireJS in the head, no Knockout, no LESS. Layout XML shipped by Nebula's own modules is scoped to that theme by a second plugin, so a merchant who switches back to the stock theme gets a stock admin rather than a half-styled one.

</section>

<section class="panel">

## Core screens are replaced

Three mechanisms replace core screens:

| Mechanism | What it does | Where |
| --- | --- | --- |
| UI Component removal | Skips a core `<uiComponent>` from layout only when a Nebula grid or form definition with the same name exists. Everything else renders as stock. | `Nebula_UiRemoval` |
| Route mounting | A form definition that declares a `route` is injected into that page's layout, and the legacy blocks it names in `replaces` are removed. | `Nebula_Form` |
| Layout XML and DI preferences | Hand-written layout handles mount grids, and DI preferences replace a set of core admin blocks. | `Nebula_Theme` and the screen modules |

See [How screens are replaced](/admin/developer/how-it-works/replacing-screens/).

A few core blocks are removed outright rather than replaced. Empty layout overrides under `Magento_AdminAnalytics` drop Adobe's admin usage-analytics tracking block from the header and, on the dashboard, both the analytics notification and the opt-in modal that would record the answer. The Advanced Reporting teaser block on the dashboard goes for the same reason. Nobody is asked to allow admin usage data collection and no answer is recorded. Nothing else about `Magento_AdminAnalytics` changes. The module is not disabled and no configuration value is written, so switching back to the stock admin theme brings these blocks back. See [Upgrade and opt-out](/admin/developer/getting-started/upgrade-and-opt-out/).

</section>

<section class="panel">

## Configuration values set on install

| Path | Value | Written by | Effect |
| --- | --- | --- | --- |
| `cms/wysiwyg/enabled` | enabled | `Nebula_Quill` data patch | Turns the editor on |
| `cms/wysiwyg/editor` | Nebula Quill adapter | `Nebula_Quill` data patch | Quill becomes the WYSIWYG editor |
| `cms/pagebuilder/enabled` | `0` | `Nebula_Quill` data patch | Turns off Adobe's Page Builder so Nebula's editor and media browser stay active |

:::note[This turns off Adobe's Page Builder]
The value above turns off `Magento_PageBuilder`. The free package ships no block editor of its own: CMS content is edited in the Quill rich-text field.
:::

### Moving existing Page Builder content

Content already stored in Page Builder format is not converted on install. The development tool `nebula/magento2-content-migrate` scans a store for that content and converts it. It is not part of a Nebula release and is not a runtime dependency: install it with `--dev` and remove it once the migration is done. Its repository (`Nebula-Suite/magento2-content-migrate`) is private, so Composer needs access to it.

```bash
composer require --dev nebula/magento2-content-migrate
bin/magento module:enable Nebula_ContentMigrate
bin/magento setup:upgrade
```

Start with the read-only scan. It reports how much of each content source Nebula can represent, counted in whole rows, because one block that cannot be converted keeps the whole row from converting.

```bash
bin/magento nebula:content:scan
```

`nebula:content:convert` is a dry run by default and writes a plan file. Only `--apply` writes, and it refuses any row whose content changed after the dry run. A snapshot of each row is stored before it is written, so a run that stops halfway leaves every converted row recoverable. Read the dry run before you apply it, and try it on a copy of the store first.

```bash
bin/magento nebula:content:convert
bin/magento nebula:content:convert --apply
```

`nebula:content:revert` restores snapshots with `--address`, `--surface` or `--all`. Without the Pro block editor, content converts to plain HTML that stays readable but is not designed, and content with no plain equivalent, such as a slider, is listed by the dry run and left alone.

Remove the tool when you are done:

```bash
composer remove --dev nebula/magento2-content-migrate
```

</section>

<section class="panel">

## Database tables added

| Table | Module | Purpose |
| --- | --- | --- |
| `nebula_grid_view` | `Nebula_Grid` | Saved grid views per administrator |
| `nebula_media_*` | `Nebula_Media` | The media browser index, its derivatives, aliases, trash and path journal |
| `nebula_email_document` | `Nebula_EmailTemplateEditor` | Email builder documents |
| `nebula_merchandiser_preference` | `Nebula_Merchandiser` | Merchandiser preferences per administrator |
| `admin_passkey_*`, `customer_passkey_*` and the TOTP tables | `Nebula_Passkey` | Passkey credentials, TOTP secrets, recovery codes and challenges for administrators and customers |
| `nebula_landing_page` and its relations | `Nebula_LandingPage` | Campaign landing pages |

The complete list of nineteen tables is in [ACL resources and events](/admin/developer/reference/acl-and-events/).

</section>

<section class="panel">

## One customer attribute added

A second data patch, in `Nebula_Theme`, adds the customer EAV attribute `nebula_must_change_password`. It is a hidden boolean, labelled Must Choose Their Own Password, default `0`, and it appears on no form. It is set when an administrator sets a customer's password and cleared when that customer changes the password from inside their own account. See Customers and security.

</section>

<section class="panel">

## Menu, roles and ACL

### The menu is rebuilt, not decorated

Nebula does not add entries to the stock admin menu. It replaces it. `Nebula_Menu` removes 16 stock entries and adds 40 of its own, and `Nebula_Reports`, `Nebula_System` and `Nebula_LandingPage` remove and add more between them. Sub-menus that existed only to hold three or four items are gone, and their contents sit directly under the top-level entry: Catalog loses Inventory, Sales loses Operations, Marketing loses all four of its groups, Content loses its Elements and Media containers, and Stores has Settings, Taxes and Attributes rebuilt as Nebula-owned groups. The Reports groups are rebuilt under Nebula ids with the same names. Section by section, this is in Finding your way around.

Entry ids change, ACL resources do not. `Nebula_Menu::catalog_products` replaces `Magento_Catalog::catalog_products` as the id of the Products entry, but the entry still carries core's `Magento_Catalog::products` resource. Every rebuilt entry works this way, so the roles you have already set keep working and nobody gains or loses access on install.

A few stock entries are removed rather than rebuilt, because each is a marketing page for a hosted Adobe product rather than a working admin screen. Reports, Business Intelligence goes, and the Advanced Reporting link inside it goes with it, as does core's BI Essentials link beside that. The top-level Find Partners & Extensions goes too. The routes still resolve, so an existing subscription is unaffected and a bookmark still opens the page. Only the menu entries go.

:::note[Switching back to the stock admin theme]
Under a legacy admin theme a plugin takes Nebula's menu contributions back out, removals included, so the stock entries return rather than leaving you with entries that lead nowhere.
:::

### Roles and ACL

Nebula ships ten role templates, and adds ACL resources only where it adds an act core has no resource for. A screen that replaces a core screen reuses core's resource, so the permissions a merchant has already set still apply. Existing roles keep their resources. New resources default to denied for custom roles until you grant them.

</section>

<section class="panel">

## Two-step verification

Nebula registers a passkey and an authenticator app as providers in `Magento_TwoFactorAuth`. On a new install with no administrators and no saved value it saves the forced provider list as `google,nebula_passkey`, and an existing store is left alone, so administrators keep the factors they have. That list is cumulative: every provider on it must be enrolled, and Magento sends an administrator with one provider outstanding into its own configuration flow, which emails a configuration link. See First sign-in.

</section>

<section class="panel">

## What does not change

- Storefront themes are not touched, and almost all storefront behaviour is left alone. The passkey module is the loud exception: installing it changes the storefront at once, because it overrides the core customer login form to offer passkey sign-in and adds a passkey section to the customer account. There is no setting that turns that off. Its storefront configuration group sets the relying party name and id and whether a passkey satisfies two-factor authentication, and nothing more. `Nebula_Theme` is the quiet one: a customer carrying `nebula_must_change_password` is held on the account edit page until they choose their own password, and nothing else on the storefront changes.
- Your data. No entity table is restructured, and Nebula reads the same collections core does. The one thing it adds to a core entity is the hidden customer attribute described above.
- Core controllers. Nebula forms post to the core save controllers for products, categories, customers, CMS pages and every other core entity. Validation on those routes is core's.

</section>
