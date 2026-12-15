---
title: "Grid reference: columns and filters"
description: "Column types, column options and filter types of a grid definition."
template: reference
edition: free
related:
  - /admin/developer/grids/grid-reference/
  - /admin/developer/grids/grid-reference-views-export/
  - /admin/developer/grids/grid-reference-full-example/
  - /admin/developer/grids/your-first-grid/
---

Column types and options, then the filters that narrow the rows.

<section class="panel">

## Columns

`columns` is a **map**, not a list: the key is the row field, and the value describes
how it renders, filters and sorts.

| Key | Type | Default | What it does |
| --- | --- | --- | --- |
| `label` | string | humanized key | Header text (already translated). An `actions` column with no label gets "Actions". |
| `type` | string | `text` | One of the ten registered column types. An unknown type logs a warning and renders as text. |
| `renderer` | string | None | `snippet.<id>` renders through a snippet; a value containing `::` (`Vendor_Module::column/x.phtml`) renders through that template, though the schema accepts only the `snippet.` form. Either one wins over `type`. |
| `template` | string | None | A template id, equivalent to the `::` form of `renderer`. Read by the dispatcher; **not accepted by the schema**. |
| `position` | integer | `0` | Sort order of the columns. |
| `sortable` | boolean | `false` | Renders the header as a sort link. |
| `filter` | `false` \| string | `false` | Which filter widget appears under the header. See [Filters](#filters). |
| `filterOptions` | object | None | `value → label` map for a `select` filter, for the `select` column type, and for the select editor. |
| `filterOptionsSource` | string | None | Option-source alias resolved into `filterOptions` when that key is empty. Labels from a source are treated as data and are not passed through the translator. |
| `filterSource` | string | None | Selection-source alias a `picker` filter searches and resolves against. |
| `searchable` | boolean | `false` | Includes the column in the toolbar's free-text search (one `OR` group of `LIKE` conditions). |
| `index` | string | column key | DB field behind the column: used for the displayed value, the filter and the sort. |
| `filter_index` | string | `index` | A fully-qualified expression to filter on (`rt.status_id`), when it differs from `index`. |
| `sortIndex` | string | `index` | Expression to sort on, when it differs. |
| `timezone` | boolean | `true` | `false` keeps a date column out of store-timezone conversion, for display and for the filter bounds. |
| `format` | string | `M j, Y` | PHP date format for a `date` column. |
| `href` | string | `#` | Target of a `link` column; `{{field}}` placeholders are interpolated from the row. |
| `options` | object | None | Badge map: `value → {label, class}` where class is `success`, `error`, `warning`, `info` or `neutral`. |
| `actions` | array | None | Row actions: `{id, label, url, method: get\|post, confirm, when}`; `{{field}}` in a URL is interpolated from the row. `when` shows the action only on some rows, see [Per row conditions](#per-row-conditions). `id` is the overlay merge key, and every action should carry one. |
| `emptyText` | string | None | Substituted into the row when the value is empty, so the column's own renderer still escapes it. |
| `hideable` | boolean | `true` | `false` keeps the column out of the toolbar's column picker, so it can never be hidden. The `actions` column is never hideable. |
| `hiddenByDefault` | boolean | `false` | The column starts hidden. It stays declared, filterable, and present in the picker; the user's own choice wins from then on. |
| `hideBelow` | `sm`/`md`/`lg`/`xl` | None | Responsive priority: the column drops out below that breakpoint. |

**Source:** `Nebula/backendGrid/Model/ColumnLoader.php`,
`Nebula/backendGrid/Renderer/Column/ColumnDispatcher.php`,
`Nebula/backendGrid/Block/Grid.php`,
`Nebula/backendGrid/Model/DataProvider/CollectionProvider.php`,
`Nebula/backendGrid/view/adminhtml/templates/grid/header.phtml`.

### Column types

Ten types are registered. A third-party module adds its own by contributing to the
`columnRenderers` map in DI.

`text`, the default; escaped plain value.

```json
{"sku": {"label": "SKU", "type": "text", "sortable": true, "filter": "text", "position": 10}}
```

`select`, renders the label for the stored value, using `filterOptions` as the map.

```json
{"visibility": {"label": "Visibility", "type": "select", "filter": "select",
  "filterOptions": {"1": "Not Visible Individually", "4": "Catalog, Search"}, "position": 20}}
```

`badge`, a coloured chip, from the `options` map.

```json
{"status": {"label": "Status", "type": "badge",
  "options": {"1": {"label": "Enabled", "class": "success"}, "0": {"label": "Disabled", "class": "neutral"}},
  "position": 30}}
```

`boolean`, a fixed Yes/No chip pair. No options to declare.

```json
{"is_active": {"label": "Active", "type": "boolean", "position": 40}}
```

`price`, formatted in the store's currency.

```json
{"price": {"label": "Price", "type": "price", "sortable": true, "filter": "range", "position": 50}}
```

`date`, formatted with `format`, in the store timezone unless `timezone` is `false`.

```json
{"created_at": {"label": "Created", "type": "date", "format": "M j, Y g:i A", "filter": "date", "position": 60}}
```

`thumbnail`, a small square image from a URL value.

```json
{"thumbnail": {"label": "", "type": "thumbnail", "position": 5}}
```

`link`, an anchor whose text is the cell value and whose target is `href`.

```json
{"file_name": {"label": "File", "type": "link", "href": "admin/export/download/file/{{file_name}}", "position": 70}}
```

`actions`, the trailing button group. Always last in practice (`"position": 999`).

```json
{"actions": {"label": "", "type": "actions", "position": 999,
  "actions": [
    {"id": "edit", "label": "Edit", "url": "cms/block/edit/block_id/{{block_id}}"},
    {"id": "delete", "label": "Delete", "url": "cms/block/delete/block_id/{{block_id}}", "method": "post",
     "confirm": "Delete this block?"}
  ]}}
```

##### Per row conditions

An action carrying `when` renders only on rows that match it. `field` names a row key,
and exactly one of `in` (show on these values) or `notIn` (hide on these values) lists the
values. Values compare as strings, so `2` matches `"2"`, and a row without the field counts
as the empty string.

```json
{"id": "cancel", "label": "Cancel", "url": "nebula_cms/release/cancel/id/{{id}}", "method": "post",
 "confirm": "Cancel this release?",
 "when": {"field": "status", "in": ["draft", "scheduled", "failed"]}}
```

`when` hides a button, nothing more. The controller behind the URL must still refuse a row that
does not qualify. A malformed condition hides the action, and an action with a `when` is never
borrowed for the whole-row click (`rowUrl`), because some rows would link to an action they
do not show.

This replaces the `_magentoColumnClass` bridge for hand-written grids that only needed to hide
an action per row.

:::caution[Give every row action an `id`]
`id` is the merge key, not optional decoration. It must match `^[a-z][a-z0-9_]*$`.
`Model\Definition\Merger` merges two lists of actions entry by entry on `id` as soon as
either list has an entry carrying one. When neither list does, the overlay **replaces the
base list wholesale**, so an overlay that meant to add one action deletes the shipped Edit
and Delete. `id` is also what `{"id": "delete", "$remove": true}` matches on. Nothing
renders it: `ActionsRenderer` reads only `label`, `url`, `method` and `confirm`, and the
schema does not require it, so a grid without ids lints and looks right until someone
overlays it.
:::

`html`, the value is written unescaped.

```json
{"rendered": {"label": "Preview", "type": "html", "position": 80}}
```

:::caution[`html` does not escape]
Only use it for values the server itself produced. Anything a merchant or a
customer can type belongs in `text`.
:::

For anything the ten types cannot express, point the column at a snippet or a template
instead of a type:

```json
{"is_active": {"label": "Status", "renderer": "snippet.status_badge", "filter": "select", "position": 40}}
```

See [Snippets](/admin/developer/snippets/) for what a snippet receives.

### Filters

`filter` picks the widget under the header. Filtering is applied by the provider, and
a filter on a column the grid does not declare is ignored.

`false` (or absent), no filter for this column.

```json
{"id": {"label": "ID", "type": "text", "filter": false, "position": 10}}
```

:::caution[`filter: false` hides the widget, it does not block the filter]
`filter` controls the **widget** only. The filter allowlist is the `columns` map, so any
declared column can still be filtered by a request that names it, through
`?filters[<key>]=…` or a saved view. A column with no `filter` key is matched as
`LIKE %value%`, because the provider defaults the type to `text` when it resolves the
condition. The guarantee is only that an *undeclared* key is ignored. A column whose value
must never be searchable should not be declared as a column at all.
:::

`text`, a text box; matches `LIKE %value%`.

```json
{"title": {"label": "Title", "type": "text", "filter": "text", "searchable": true, "position": 20}}
```

`select`, a dropdown; matches exactly (`eq`). Options come from `filterOptions`, or
from `filterOptionsSource` when that is empty. A stored value with no matching option
is still shown, labelled "(no longer listed)", so a stale saved view does not read as
"no filter".

```json
{"store_id": {"label": "Store View", "type": "text", "filter": "select",
  "filterOptionsSource": "nebula.store.view", "position": 30}}
```

`range`, a From/To pair of number inputs. The provider reads `<key>_from` and
`<key>_to` and builds one condition.

```json
{"price": {"label": "Price", "type": "price", "filter": "range", "position": 40}}
```

`date`, a From/To pair of date inputs, read from the same `_from`/`_to` keys. The
bounds are expanded to the whole day and converted from the store timezone to UTC,
unless the column sets `"timezone": false`.

```json
{"created_at": {"label": "Created", "type": "date", "filter": "date", "position": 50}}
```

`picker`, a searchable popover for values whose option list is too large for a
`<select>`. The column names a selection source in `filterSource`, and the schema
rejects a `picker` filter that does not; the popover
searches `nebula/selection/search?source=<alias>` (paged, 100 rows per page maximum),
and the same source resolves the stored id back into a label for the closed control.
The endpoint's ACL is the source's own.

```json
{"category_id": {"label": "Categories", "type": "text", "sortable": false,
  "filter": "picker", "filterSource": "catalog_category",
  "hideable": false, "emptyText": "Not assigned", "position": 45}}
```

**Source:** `Nebula/backendGrid/view/adminhtml/templates/grid/filters.phtml`,
`Nebula/backendGrid/Model/DataProvider/CollectionProvider.php`,
`Nebula/backendGrid/Model/PickerLabelResolver.php`,
`Nebula/backendGrid/Controller/Adminhtml/Selection/Search.php`.

</section>
