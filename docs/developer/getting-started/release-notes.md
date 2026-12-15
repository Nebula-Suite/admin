---
title: "Release notes"
description: "Nebula Admin keeps a full change log, CHANGELOG.md, in the package source."
template: reference
edition: free
related:
  - /changelog/
  - /admin/developer/getting-started/upgrade-and-opt-out/
---

Nebula Admin keeps a full change log, `CHANGELOG.md`, in the package source. An installed store has no copy of it. `nebula/admin` is a metapackage, it installs no files of its own, and nothing lands under `vendor/nebula/admin`, so this page is where the log is summarised for the people who have to act on it: a merchant deciding whether to upgrade, and a developer who needs to know whether their definitions, overlays, skins and extension points still work.

The source log is the authoritative record. This page drops entries that are internal to the project and keeps the ones you can act on.

For the mechanics of moving between versions, see [Upgrade, opt out, remove](/admin/developer/getting-started/upgrade-and-opt-out/). `composer update --dry-run "nebula/*"` names every package that would move and the version it would move to, and writes nothing.

## Initial Nebula namespace release (in preparation)

| | |
| --- | --- |
| Version | `1.0.0`, not yet tagged |
| Magento | 2.4.9 framework line (`magento/framework ~103.0.9`) |
| MageOS | compatible release; verified locally with 3.5.0 |
| PHP | 8.3, 8.4 and 8.5, subject to the platform's support matrix |
| Installer | `nebula/admin`, including 25 modules and the backend theme |

The first namespace release distributes the packages from the Nebula-Suite/nebula-admin repository, installed with Composer path repositories. UI Bridge is included; Multiblog remains separate. Each package carries its licence and initial changelog. Stable versions are inferred from Git tags and the metapackage requires its components as `^1.0`. Commit the application lockfile to keep deployments reproducible.

The commands in [Install](/admin/developer/getting-started/install/) use path repositories on a clone of the repository; every package manifest declares its version. Earlier release-candidate history below describes the work included in this initial release.

### What is new

- **The product grid filters by category.** A Categories column shows each assignment as a full path, so a name that appears twice in the tree is still one unambiguous choice, and the filter under it is a search box rather than a dropdown holding every category in the catalogue. A filter on a category means that category and everything under it.
- **Quantity steppers on the fulfilment screens.** Qty to Invoice, Qty to Ship, Qty to Refund, the order cart and the product picker all render one stepper with a minus and a plus. It is deliberately not a native number input, so a scroll over a focused field cannot change a quantity that is about to become an invoice, and the plus stops at the quantity still available on the order item.
- **A row click opens the record.** User roles, admin users, customers, orders, customer groups, tax rates, URL rewrites, sitemaps, search synonyms and widget instances open their edit page from anywhere in the row, and each keeps its Edit action. The product grid opens the full product page.
- **Drag to reorder attribute options, attribute groups and attributes.** A Reorder toggle shuts every group first so a large set fits on one screen. Nothing auto-saves, and the Position number stays editable, because a drag on its own is not reachable from a keyboard.
- **A passkey is one of Magento's two-factor providers.** It is registered into the provider pool with its own enrolment and challenge screens, and first enrolment offers a choice of provider instead of a page saying an email has been sent.
- **Folder management in the media browser.** Rename files, and rename or delete directories; names are sanitised, and a root guard and the existing traversal checks keep every operation under the media root. (The in-browser image editor that an earlier draft of this note listed beside it is Nebula Pro's, plugged into this page through `window.NebulaImageEditor`; it is not part of this package.)
- **The category tree guards re-parenting.** A drop at root level and a drop into a category's own subtree are blocked in the browser, re-parent moves are listed in a confirmation before the save while plain reordering still saves silently, a server-side guard rejects illegal moves, and a console command repairs pre-existing bad `path` values.
- **Every dialog is the admin's own.** `Nebula.confirm()` and `Nebula.prompt()` render a native `<dialog>`. A prompt validates in place, so a rejected value keeps what was typed and shows the reason under the field instead of being thrown away.
- **A grid can explain an empty result.** `settings.emptyState` replaces the "no records found" copy for a grid that can legitimately be empty for a reason the filters do not explain, and a column's `emptyText` fills a blank cell.

![The Categories filter on the product grid, open with a search term typed](../images/getting-started/grid-category-filter.png)

![The quantity stepper on the New Invoice screen](../images/getting-started/qty-stepper-invoice.png)

### Since the release candidate, 13 September 2026

The work recorded on top of `1.0.0-rc1` and gathered here because an upgrader reads this page and not the log. Every item is on the `main` line that the next tag cuts from.

**For merchants**

| Area | What changed |
| --- | --- |
| Production mode | The first Nebula page after a deploy that forgot `nebula:compile` no longer answers 500: the resolver warns once per definition and serves the cached live path. `nebula:compile` stays the deploy step, and `setup:di:compile` never ran it, that plugin could not fire and is gone. See [CLI reference](/admin/developer/operations/cli/#nebulacompile). |
| Disabled core modules | Disabling PayPal, Review, Newsletter, Downloadable or Search no longer fatals every admin request; the report entries that borrow their screens hide instead. Removing those packages is still refused, and the Inventory (MSI) API modules join the list Nebula's code imports. See [Known limitations](/admin/developer/operations/known-limitations/#compatibility). |
| Branding uploads | The login logo, sidebar logo and favicon fields write where the pages read (`pub/media/nebula/login/`, `pub/media/nebula/admin/`) and accept WebP and SVG; the copy step is gone. See [Branding](/admin/developer/theming/branding/). |
| Security | A stored-XSS sink in the rich-text editor's comparison routine is closed; definition ids are validated before they touch the filesystem; five write actions that accepted GET are POST-only, with a repository-wide test. See [Security](/admin/developer/operations/security/). |
| Forms and dialogs | A save the browser refused no longer hangs on "Saving…", and a second Escape can no longer strand a dialog with dead buttons. |
| The theme switcher | A child of `Nebula/backend` chosen in the switcher, or in Mage-OS's own Admin Theme field, counts as Nebula: it renders and every Nebula plugin stays on. Disabling the switcher module stands every one of its plugins down, whatever value the field still holds. |
| A theme of your own | Stores › Configuration › Nebula › Settings › **Admin Theme** lists Nebula and every registered child of it, and the theme forced onto the admin is the one chosen there. See [Configuration](/admin/developer/configuration/#nebula--settings). |

**For developers**

| Change | What it means for a module |
| --- | --- |
| `npm run build:css:project -- --out <child>/…/app.css` | Compiles the stylesheet with `app/code`, `vendor` and `app/design` scanned, into a child theme. |
| `window.Nebula.t()` and `JsPhrasesProviderInterface` | A module's JavaScript translates through the same dictionary the bundles use, and contributes its own strings as `__()` calls. [CSS and JavaScript](/admin/developer/extending/css-and-js/#translating-your-strings) |
| `web/types/nebula.d.ts` | The public JavaScript surface, generated from the theme's types and gated. |
| The JavaScript contract, written down | Boot order, `alpine:init`, loading your own script after `nebula.component.scripts`, `NebulaField.base()`. [CSS and JavaScript](/admin/developer/extending/css-and-js/#javascript) |
| A developer-mode pill for swallowed legacy calls | `require()`, `define()`, `Fieldset.*`, `fireEvent()` are still swallowed on Nebula pages; developer mode now shows how many and which, on the page. |
| Registries are declared in `etc/di.xml` only | An argument declared in an area `di.xml` replaces the global one for that area and drops every other module's registrations. Nebula's own moved; a test pins the repository; `nebula:doctor` reports any module on an install. [Extension points](/admin/developer/extending/extension-points/#declare-registries-in-etcdixml-never-in-an-area-file) |
| Schemas learned what the engine reads | `saveHandler`, `context`, `dataSource.repository`/`model`, `$remove` on fieldsets, layout nodes and grid columns, and module-registered field types all lint now. |
| `SavePipeline::around()` form ids | Ratings dispatch under `review_rating_edit` and custom variables under `variable_edit`, the definitions' own ids, and a test fails on any controller naming a form that does not exist. |
| Development example | Removed from the repository on 2026-09-20; extension guidance remains in [Extension points](/admin/developer/extending/extension-points/). |
| Packaging | Tests, source maps, fixtures and internal docs are `export-ignore`d in every split package; the committed Playwright environment file no longer carries a working password; the compiled bundles are excluded from JShrink. |

### What changed for merchants

| Area | What changed |
| --- | --- |
| Install defaults | `setup:upgrade` enables the WYSIWYG editor, selects the Nebula Quill adapter as the default and sets `cms/pagebuilder/enabled` to `0`, which turns off Adobe's Page Builder. See [What changes on install](/admin/developer/getting-started/what-changes/). |
| Sign-in | The passkey and an authenticator app join Magento's two-step providers. A new install saves `twofactorauth/general/force_providers` as `google,nebula_passkey`; an existing store, or one with any saved value, is left as it is. See First sign-in and two-step verification. |
| Grid export | An export used to ignore every filter, on every grid, with nothing on screen to say so. Filters now travel with the export request, so a filtered grid exports the rows you are looking at. |
| Grid toolbar | Views moved in beside Columns and the full-width row it had to itself is gone, which returns 63px of height above every table in the admin. |
| Category filtering | Filtering on a top-level category returns its whole subtree rather than nothing. Magento rolls children up only for an anchor category, and the containers merchants filter on are usually not anchors. |
| Sales documents | Invoice and credit memo status no longer reads Unknown on every document, Update Qty's and Update Totals re-cost the document instead of doing nothing, the comment box is full width instead of 88px, and the header keeps the order number and date at phone widths. |
| Products | New bundle and configurable products can be built again. Create forms carried no entity, so the Bundle Items panel and the variation wizard rendered nothing at all. One attribute whose source model belongs to an uninstalled module no longer costs the whole left column of the form. |
| Product attributes | A product attribute can be saved again. The required Default Label field arrived empty, so validation failed on every attribute and the screen's primary action did not work. |
| Dashboard | The Sales Overview period select reloads the chart, Refresh Statistics no longer answers a 404, and Adobe's usage-analytics prompt is gone. |
| Customers | Search, filter and sort on the customer name column work and match a whole name. The Orders tab lists a customer's orders and counts them. Customers Now Online states that a visitor is recorded only when a request changes something, instead of blaming the filters, and a guest row reads Guest rather than blank. |
| Media uploads | A refusal that read "File validation failed. Check Image Processing Settings" now names the configured image adapter and quotes what it said, when the adapter and not the file is the reason. |
| Accessibility and contrast | Text and background pairs clear 4.5:1 across all nineteen skins in both themes, accent links and status text are readable on dark surfaces, chips derive their label colour so a new skin cannot break them, nothing renders below 12px, and `prefers-reduced-motion` is honoured globally. |
| The stock admin theme | Nebula now stands down under a legacy admin theme. Configuration panels, reports, currency rates, admin notifications and the stock media manager menu entries fall back to their own markup, and the theme switcher stays reachable even when another extension rewrites the menu HTML. Some screens still render Nebula markup there. See [Upgrade, opt out, remove](/admin/developer/getting-started/upgrade-and-opt-out/). |
| Footer | The footer names the distribution and the Nebula version actually installed, instead of hardcoding a claim that the admin is Magento Commerce Inc. |

### What changed for developers, and what may break

Nothing in this table ships a compatibility shim. Work through it before upgrading a store that carries your own module against Nebula.

| Change | What a module author must do |
| --- | --- |
| The grid quick-edit drawer is gone | A grid that sets `rowClick: "quickEdit"` now fails schema validation: remove the key, the row click opens the record. `editable.extraFields` is gone with it, and so are `nebula/gridEdit/panel`, `Nebula\Grid\Model\InlineEdit\QuickEditDefinitionBuilder` and `RowFormDataProvider` (and its `nebula.grid.row` provider alias). |
| Grid row saving is gone | The `nebula/gridEdit/save` endpoint, `Nebula\Grid\Model\InlineEdit\RowEditor`, `RowGateway`, `RowEditorException` and `DefaultScopeRunner` no longer exist, and `Nebula\Grid\Block\Grid` loses `isInlineEditable()`, `getEditableColumns()`, `getEditOptions()` and the other inline edit helpers. A grid definition that sets `editable` (on the grid or on a column) now fails schema validation: remove the key. Nothing in Nebula posted to the endpoint, and no grid has cell editing. |
| Every public `Api\` namespace moved to `Api\V1` | `Nebula\<Module>\Api\Foo` is now `Nebula\<Module>\Api\V1\Foo`, and existing sub-namespaces nest inside as `Api\V1\Data` and `Api\V1\Widget`. There are no `class_alias` shims, so update implementations, type hints, `di.xml` preferences and virtual types. The point is that a future breaking change can ship as `V2` beside `V1`. See [Extension points](/admin/developer/extending/extension-points/). |
| The package became a metapackage | Module code moved from `vendor/nebula/admin/code/Nebula/...` to `vendor/nebula/module-core-*/...`, on every existing install, at update time. Repoint anything holding an absolute path into the old tree, such as a patch file, a build script, a static analysis path or an IDE include. See [The modules](/admin/developer/how-it-works/modules/). |
| The metapackage no longer `replace`s the standalone passkey and theme-switcher packages | It requires the real packages instead, so a root `composer.json` that still names the old standalone packages should drop those lines and let the metapackage install `nebula/module-passkey` and `nebula/module-theme-switcher`. Module names, the `Siteation_` prefixes and every ACL resource id are unchanged. |
| PHP raised to `^8.3` and `magento/framework` narrowed to `~103.0.9` | A module that requires Nebula has to resolve on PHP 8.3 or 8.4 against `magento/framework 103.0.9` or a later 103.0.x. This removes no supported install, because the framework version 2.4.9 ships already refuses PHP 8.2. Modules emitted by the CRUD generator now declare `php: ^8.3`; one generated before this carries an unreachable floor and should be corrected. See [Generators](/admin/developer/extending/generators/). |
| `.nebula-qty`, `.nebula-cart-qty` and `.nebula-doc-table__qty` retired | Quantity fields render `Nebula_Component::partials/stepper.phtml`. A template or stylesheet of yours that targeted those classes moves to the partial and to `.nebula-stepper__input`. See [CSS and JavaScript in your module](/admin/developer/extending/css-and-js/). |
| `.nebula-switch--sm` removed | There is one switch size, 2.75rem by 1.5rem, which meets the 24px target floor the small one failed. Set `--nebula-switch-height` and `--nebula-switch-width` for another scale. The knob is an `::after` now, so a hand-rolled inner knob element never moves. |
| `.nebula-grid__toolbar--views` retired | The Views control lives in the toolbar row beside Columns and the row it sat on is gone. A grid overlay or stylesheet that targeted that row has nothing to target. |
| `nebulaOrderCart.step()` removed | The stepper does what it did and dispatches the same bubbling `change`, so `@change="updateQty"` bindings still fire. Delete any call to `step()`. |
| Native `confirm`, `alert` and `prompt` calls removed from every template and bundle | Call `window.Nebula.confirm()`, its one-button `acknowledge` mode, or `window.Nebula.prompt()`, which resolves `string` or `null` and keeps `null` and `''` as different answers. An `onclick="return confirm(...)"` can no longer cancel a navigation, because a promise cannot return in time: the anchor's default is always prevented and the navigation happens when the promise resolves. Rewrite any template that relied on that return value. |
| `Nebula_PageBuilder` was removed from the free package | The block editor it provided no longer ships, and neither does the `pagebuilder` field type, the `nebula/pageBuilder/parse` and `nebula/pageBuilder/render` endpoints, or the `Nebula\PageBuilder\Api\V1\ConverterInterface` extension point. A `type: pagebuilder` field still lints and renders as a text input, so CMS content is served by the Quill field instead. Remove any `di.xml`, overlay or template that names the module, and remove its entry from `app/etc/config.php` before running `bin/magento`, which otherwise fatals in the autoloader before any command runs. |
| Filter option labels from a source no longer pass through `__()` | Category names, store names and widget types render as the merchant wrote them, because a category called Search was being rewritten by whatever translation string matched. Labels written in a definition still translate, so move a string you need translated into the definition or translate it in your source. |
| 40 utility classes left the CSS baseline, icons carry `width` and `height` attributes, and directional utilities became logical | A template you copied from Nebula is worth copying again: `class="w-4 h-4"` on an `<svg>` is now `width="16" height="16"`, and `ml-*`, `pr-*`, `left-*` and `text-left` are now `ms-*`, `pe-*`, `start-*` and `text-start`. Rendering in LTR is identical. |

New contracts and vocabulary worth knowing about:

- **`Nebula\Core\Api\V1\AdminThemeStateInterface::isNebulaRendering()`** is the single answer to "is Nebula rendering this page". A block, plugin or preference that replaces a Magento admin class should ask it and fall through when it answers false, so a merchant on the stock admin theme gets stock markup. A coverage test requires every preference in the package to consult it or to be named with the reason it does not. See [Working with third-party extensions](/admin/developer/extending/third-party-extensions/).
- **Grid settings gained `rowClick`**, which takes `edit` or `none`, and **`rowUrl: true`**, which means the row's own edit action instead of a second copy of the route. The derivation borrows only a GET action without a confirmation whose controller action is `edit`, `view`, `new`, `index` or contains `detail`, so a row click can never fire a delete, hand over a file or mark something read. A grid whose opening action is named anything else states `rowUrl` itself. See [Grid reference](/admin/developer/grids/grid-reference/).
- **`filter: "picker"`** is a grid filter for option sets that grow with the merchant's data. The column names a `filterSource` instead of a `filterOptionsSource`, and the filter becomes a search box served by `nebula/selection/search`, which pages, caps a page at 100 rows and checks the source's own ACL. A picker with no source fails schema validation.
- **Grid requests are whitelisted against the definition.** Filters and sorts are checked through `GridRequestApplier::declaredFilters()` and page size is clamped. A custom data provider that derives a database identifier from the request has to go through that helper, or it accepts filters on columns the grid does not declare. See [Data providers](/admin/developer/grids/data-providers/) and [Security](/admin/developer/operations/security/).
- **`hideable: false` is enforced where visibility is decided**, not only in the column picker, so stored state and a saved view can no longer hide a pinned column.
- **`DefinitionAccessControl` treats an empty `acl` string as missing, and a definition with no `acl` is denied outright.** There is no fallback to a broad resource; the denial is logged with the definition id. Name a real resource on every definition you ship.
- **New `--nebula-link` and `--nebula-ink-success`, `-error`, `-warning` and `-info` tokens** carry the accent and the four status colours where they are used as text. Light mode resolves to the values that were there before, so a skin that sets its accent directly keeps it, and only dark mode lifts. See [Tokens reference](/admin/developer/theming/tokens-reference/).
- **A skin's palette wins over `base/tokens.css`.** The active skin is emitted as an inline `<style>` that redeclares `:root` with a full copy of the semantic palette, and an inline block beats a linked stylesheet. Editing a semantic token in the built CSS changes the served bytes and nothing on screen. See [Skins](/admin/developer/theming/skins/).
- **Component CSS sits in `@layer components`, below Tailwind's utilities.** Until this change it was unlayered, and padding utilities on `.nebula-control`, `p-0` on a `.nebula-btn` and `px-6` on an action bar never applied; now they do. A module's own admin stylesheet must wrap its rules in `@layer components` too, or it outranks every utility. Rebuild the CSS even after a template-only change, because Tailwind's output is a function of the templates it scans.
- **The theme declares no parent**, so it inherits nothing from `Magento/backend` and restates core's adminhtml image roles in `view.xml` itself, which is what makes placeholder images resolve. A theme that inherits from Nebula gets those roles.

### Known limitations

A few things in `1.0.0-rc1` are parked on purpose or done differently, and that list is kept as one page verified against the code rather than against an earlier version of itself. Read [Known limitations](/admin/developer/operations/known-limitations/) before you upgrade a store that depends on inline grid cell editing, a CMS preview route, or a strict admin Content Security Policy. It also carries the security posture and the compatibility notes for third-party admin modules, including what happens to a module that styles its admin with LESS or ships a UI Component grid Nebula does not replace.
