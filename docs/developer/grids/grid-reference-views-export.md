---
title: "Grid reference: saved views, export and request contract"
description: "Saved views, the export path and what the data provider receives."
template: reference
edition: free
related:
  - /admin/developer/grids/grid-reference/
  - /admin/developer/grids/grid-reference-columns/
  - /admin/developer/grids/grid-reference-full-example/
  - /admin/developer/grids/your-first-grid/
---

Saved view endpoints, export limits and the request a data provider receives.

<section class="panel">

## Saved views

Saved views are not JSON-driven, there is no definition key for them, and nothing to
declare. Every grid gets them.

An admin filters, sorts and sizes the grid, then saves that state under a name. Views
are per user and per grid, stored in the database, and offered in the toolbar's **Views**
menu, where they can be renamed (through Nebula's own prompt dialog, not the browser's),
deleted, or marked as the default. A default view seeds the filters, sort and page size
of a *fresh* navigation to the grid only: as soon as the admin touches a filter, a sort,
the page size, or clears everything, the request carries `nvViewApplied=1` and the
default view stops re-seeding, otherwise an admin who cleared every filter could never
see an unfiltered grid.

### The three endpoints

The Views menu drives three JSON POST endpoints, wired from the block as `getSaveViewUrl()`,
`getDeleteViewUrl()` and `getSetDefaultViewUrl()`.

| Route | Params | Answer |
| --- | --- | --- |
| `nebula/gridView/save` | `grid_id`, `name`, `config`, optional `view_id` | `{"ok": true, "view": {…}, "views": […]}` |
| `nebula/gridView/delete` | `grid_id`, `view_id` | `{"ok": true, "views": […]}` |
| `nebula/gridView/setDefault` | `grid_id`, `view_id` | `{"ok": true, "views": […]}` |

`name` is required, trimmed, and capped at 255 characters. `config` is the view state as a JSON
string. With `view_id`, `save` renames or updates that view; without it, it creates one.
`setDefault` clears any other default for that admin and grid, then sets this one, in a single
transaction. Each view object is `{view_id, name, is_default, config}`. A failure answers
`{"ok": false, "error": "…"}` rather than an HTTP error status.

`config` is normalized before it is stored. Only `filters`, `sort`, `pageSize` and
`hiddenColumns` survive. `sort` keeps `field` and `direction`, and a direction that is not
exactly `desc` becomes `asc`. `pageSize` must be a positive integer, and `hiddenColumns` a list
of strings. Every other key is dropped, and input that does not decode becomes `{}`.

:::note[The grid's own `acl` does not guard these]
None of the three declares an `ADMIN_RESOURCE`, so all three sit on the base
`Magento_Backend::admin` resource every admin holds. Saving your own view is a personal
preference, not an ACL-gated action. Ownership is what protects the data: every call is
scoped to the signed-in admin user, and a `view_id` belonging to another admin raises the
same generic `View not found.` as one that does not exist, so a view id cannot be used to
probe for other admins' views.
:::

**Source:** `Nebula/backendGrid/Controller/Adminhtml/GridView/Save.php`,
`Nebula/backendGrid/Controller/Adminhtml/GridView/Delete.php`,
`Nebula/backendGrid/Controller/Adminhtml/GridView/SetDefault.php`,
`Nebula/backendGrid/Model/GridViewManager.php`.

### System views

A module can ship read-only views for a grid through `di.xml`, on the `views` argument of
`Nebula\Grid\Model\Registry\SystemViewRegistry` (an example sits in the grid module's own
`etc/di.xml`). They show to every admin ahead of their own saved views and carry no view id,
so they cannot be saved over, renamed, deleted or made the default.

Each entry needs a `label` and at least one usable `filters` or `sort`. An entry with neither is skipped.

The `label` is passed through `__()`, so a translated label needs a row in the **module's own**
`i18n/<locale>.csv` (the module that declares the view, not the grid module). Without that row the
English label shows in every locale.

Applying a system view always resets column visibility. A system view cannot declare
`hiddenColumns`, so every hidden column is shown again, and that cleared state is stored in the
admin's browser like any other column change.

</section>

<section class="panel">

## Export

Every grid exports; there is no key to enable it. The toolbar renders one Export link
and it always carries `format=csv`. XML is supported by the route but has no control in
the UI: request `nebula/grid/export?grid_id=<id>&format=xml` yourself. A
`settings.buttons` entry can point at that route, but its URL is static, so it exports
the whole grid rather than what is on screen.

- The current search, filters and sort are carried on the export URL, so what is
  exported is what is on screen. A record-scoped grid carries its scope param too.
- The `actions` column is excluded. Every other column is exported in definition
  order, with its label as the header.
- CSV cells beginning with `=`, `+`, `-`, `@`, tab or carriage return are prefixed with
  an apostrophe, so a spreadsheet cannot execute an exported value as a formula.
- The export is bounded. Interactive pages are capped at **200** rows; an export raises
  the ceiling to **100000** rows and logs a warning when the result set is larger, so a
  truncated export is visible in the log. The picker search endpoint is capped at
  **100** rows per page.

**Source:** `Nebula/backendGrid/Controller/Adminhtml/Grid/Export.php`,
`Nebula/backendGrid/Model/DataProvider/CollectionProvider.php`,
`Nebula/backendGrid/Controller/Adminhtml/Selection/Search.php`.

</section>

<section class="panel">

## The request contract

A provider is handed the definition's `dataSource.config` (with `columns` injected) and
this parameter map:

| Param | Type | Source | Notes |
| --- | --- | --- | --- |
| `page` | integer | `?page` | At least `1`. |
| `pageSize` | integer | `?pageSize` | Else the default view's, else `settings.pageSize`, else `20`. |
| `sort` | string | `?sort` | Else the default view's, else `settings.defaultSort.field`. |
| `sortDir` | string | `?dir` | `asc` or `desc`; anything else becomes `asc`. |
| `filters` | object | `?filters[<key>]` | Else the default view's filters, else empty. Range and date filters arrive as `<key>_from` / `<key>_to`. |
| `search` | string | `?search` | The toolbar's free-text box; matched against `searchable` columns. |
| `export` | boolean | export route | Set only by `nebula/grid/export`; raises the page-size ceiling. |

The grid also carries `nvViewApplied=1` on every link it renders once the current
request is an explicit interaction (see [Saved views](#saved-views)), and carries the
`dataSource.config.scope` param by name.

**Source:** `Nebula/backendGrid/Model/GridDataLoader.php`,
`Nebula/backendGrid/Block/Grid.php`.

### The three guarantees

`GridRequestApplier` is the one place a request is allowed to touch a collection, and a
custom provider should use it rather than writing its own loop. It states three rules:

1. **A request can only sort by a column the grid declares.** The sort key is checked
   against the declared columns before any DB identifier is derived from it.
2. **A request can only filter on a column the grid declares.** Same check, same reason.
   `declaredFilters()` offers the guard on its own, for a provider that must keep its
   own filter loop (EAV attributes, a filter no collection can express), iterate that
   instead of the raw request. Range keys survive as themselves, so `price_from` is
   kept for the column `price`.
3. **A page is always bounded.** A missing, zero or negative `pageSize` means "use the
   default" (20), never "unbounded"; the ceiling is 200 interactive, 100000 on export.

**Source:** `Nebula/backendGrid/Model/DataProvider/GridRequestApplier.php`.

</section>
