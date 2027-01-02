---
title: "Grid reference"
description: "Every key a grid definition may carry, as the PHP engine actually reads it."
template: reference
edition: free
related:
  - /admin/developer/grids/your-first-grid/
  - /admin/developer/grids/data-providers/
  - /admin/developer/grids/grid-overlays/
---

Every key a grid definition may carry, as the PHP engine actually reads it.

A grid lives at `view/adminhtml/grid/<id>.json` inside a module. The file name is the
grid id, and the block is mounted with that id from layout XML:

```xml
<referenceContainer name="content">
    <block class="Nebula\Grid\Block\Grid" name="nebula.cms_block_listing">
        <arguments>
            <argument name="grid_id" xsi:type="string">cms_block_listing</argument>
        </arguments>
    </block>
</referenceContainer>
```

:::note[Grids are mounted, not routed]
Forms can claim an admin route from the definition (`route`). Grids cannot:
there is no `route` key for a grid, and the page's own layout XML decides where
the grid block appears. The page title also comes from layout XML, not from the
definition.
:::

## Parts of this reference

<div class="cards">
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="/admin/developer/grids/grid-reference-columns/">Grid reference: columns and filters</a></h3>
<p class="card-body">Column types and options, then the filters that narrow the rows.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="/admin/developer/grids/grid-reference-views-export/">Grid reference: saved views, export and request contract</a></h3>
<p class="card-body">Saved view endpoints, export limits and the request a data provider receives.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="/admin/developer/grids/grid-reference-full-example/">Grid reference: full example and schema gaps</a></h3>
<p class="card-body">A complete shipped grid, then the keys the schema accepts but the engine ignores, and the reverse.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
</div>

<section class="panel">

## Top level

| Key | Type | Default | What it does |
| --- | --- | --- | --- |
| `id` | string | None | The definition identifier. A base file must set it; an overlay in another module must omit it. |
| `acl` | string | *none, denied* | Magento ACL resource guarding the grid, its data endpoint and its export. |
| `dataSource` | object | None | Which provider fetches the rows. See [dataSource](#datasource). |
| `settings` | object | `{}` | Toolbar, paging, sorting, mass actions, card view. See [settings](#settings). |
| `columns` | object (map) | `{}` | Column key → column definition. See [columns](/admin/developer/grids/grid-reference-columns/#columns). |
| `massActions` | array | None | Legacy position. The normalizer moves it to `settings.massActions` when that key is absent, then deletes it. Declare it under `settings`. |

**Source:** `Nebula/backendGrid/Block/Grid.php`,
`Nebula/backendGrid/Model/Definition/GridDefinitionNormalizer.php`,
`Nebula/backendComponent/Model/Authorization/DefinitionAccessControl.php`.

:::caution[`acl` is default-deny]
A definition with no `acl`, or an empty one, is refused and a warning naming the
definition is logged. It does **not** fall back to "any signed-in admin". The same
check guards `nebula/grid/data` and `nebula/grid/export`, so neither endpoint
serves rows for such a definition. The page around the grid is still guarded by
its own controller's `ADMIN_RESOURCE`.
:::

The normalizer also strips these keys before anything reads the definition:
`_warning`, `_generated`, `_meta`, `visible`, `urlPath`, `idField`, `urlTemplate`.
Keys beginning with `_` are otherwise accepted (at the top level and on a column) and
ignored.

</section>

<section class="panel">

## dataSource

```json
{
  "dataSource": {
    "provider": "grid.collection",
    "config": {
      "collection": "cms_block.collection"
    }
  }
}
```

| Key | Type | Default | What it does |
| --- | --- | --- | --- |
| `provider` | string | None | A **registered provider alias**, never a class name. Resolved through the data-provider registry; an unknown alias raises `UnknownAliasException`. |
| `config` | object | `{}` | Forwarded to the provider verbatim, with the grid's `columns` injected under `config['columns']` so the provider can check what is declared. |
| `config.collection` | string | None | Read by the generic `grid.collection` provider: a **collection alias** registered in `CollectionRegistry` (DI), not an FQCN. An unknown alias logs a warning and renders an empty grid. |
| `config.method` | string | None | An argument-less method called on the collection right after it is created, such as `addTaxClass`, `useOnlyActual` or `addCustomerDetails`. A method that takes an argument, such as `addStoreFilter`, raises an uncaught `ArgumentCountError`. See [Data providers](/admin/developer/grids/data-providers/). |
| `config.scope` | object | None | Binds the grid to one parent record: `{"field": "<collection field>", "param": "<request param>"}`. With `scope` declared and the request carrying no value, the grid renders empty rather than every row. The param is carried on every server-rendered link and on the export URL. |
| `config.attributes` | array | None | Read only by the product provider: extra EAV attributes to select. |

**Source:** `Nebula/backendGrid/Model/GridDataLoader.php`,
`Nebula/backendGrid/Model/DataProvider/CollectionProvider.php`,
`Nebula/backendGrid/Block/Grid.php` (`getScopeParams()`).

`config` is free-form, so a custom provider may read any keys it likes; the ones above
are what the shipped providers read.

</section>

<section class="panel">

## settings

| Key | Type | Default | What it does |
| --- | --- | --- | --- |
| `pageSize` | integer | `20` | Rows per page when the request names none. |
| `pageSizes` | array&lt;int&gt; | `[10, 20, 50]` | The page-size choices in the toolbar. |
| `defaultSort.field` | string | `""` | Column key sorted on first load. |
| `defaultSort.direction` | `asc`/`desc` | `asc` | Direction for that column. Anything else falls back to `asc`. |
| `emptyState.title` | string | `No records found` | Heading of the "no rows" panel. |
| `emptyState.description` | string | `Try adjusting your search or filter criteria` | Body of that panel. Worth overriding whenever emptiness has a cause the reader cannot guess. |
| `massActions` | `false` \| array | `[]` | Presence of at least one action adds the row checkboxes and the mass-action bar. `false` disables them. See [Mass actions](#mass-actions). |
| `massActionIdField` | string | `id` | Row field whose value each checkbox submits (`review_id`, `indexer_id`, …). |
| `rowUrl` | string \| boolean | *derived* | Route template for a whole-row click, with `{{field}}` placeholders taken from the row. `true` (or absent) means "borrow the row's own opening action"; `false` opts out. |
| `rowClick` | `edit` \| `none` \| `select` | *see below* | What clicking a data row does. |
| `rowIdField` | string | `massActionIdField` | Row field rendered as `data-row-id` on every row and card, and sent as `detail.id` by `nebula:grid-row-select`. |
| `addButton` | object | None | The primary "add" button. See [Add button](#add-button). |
| `buttons` | array | `[]` | Extra toolbar buttons: `{label, url, variant: primary\|secondary\|danger, confirm}`. |
| `cardView.breakpoint` | `sm`/`md`/`lg` | `sm` | Below this width the table is swapped for stacked cards. |
| `cardView.primary` | string | *inferred* | Column key used as the card title. |
| `cardView.badge` | string | *inferred* | Column key shown as the card's trailing chip. |
| `cardView.secondary` | array&lt;string&gt; | *inferred* | Column keys shown as card subtitles. Everything left over goes under "More". |

**Source:** `Nebula/backendGrid/Block/Grid.php`,
`Nebula/backendGrid/Model/MassActionLoader.php`,
`Nebula/backendGrid/Model/AddButtonUrlBuilder.php`.

### Clickable rows

A clickable row is the default, not an opt-in. `getRowClickMode()` resolves it like this:

1. Every grid defaults to `edit`.
2. `rowClick` in the definition overrides that default.
3. `edit` with no usable row URL degrades to `none`.

When `rowUrl` is not a string, the engine derives one from the actions column: the
first action that is a GET, carries no `confirm`, and whose controller action *opens*
a record (`edit`, `view`, `new`, `index`, or a name containing `detail`). Anything
else, a POST, a confirmed action, a Magento-computed actions column, yields no row
URL, and such grids state `rowUrl` themselves or go without.

```json
{
  "settings": {
    "rowUrl": "sales/order_create/index/customer_id/{{entity_id}}",
    "rowClick": "edit"
  }
}
```

### Selecting rows

`rowClick: "select"` keeps the row on the page, for a list that shows the record in a side
panel. The row gets `tabindex="0"` and `aria-current`, and a click, Enter or Space on it
dispatches a bubbling, cancelable `nebula:grid-row-select` event on the grid root
(`#nebula-grid-<gridId>`):

```js
document.getElementById('nebula-grid-customer_listing')
    .addEventListener('nebula:grid-row-select', (event) => {
        const { gridId, id, row } = event.detail;
        // event.preventDefault() leaves the selection where it was
    });
```

`detail.id` is the row's `data-row-id`, which every row and card carries whatever the click
mode, so a module can find a record without reading the mass action checkbox. Modifier
clicks (Ctrl, Cmd, Shift, Alt) and clicks on links, buttons and form controls do not select,
and a key press only selects when the row itself has focus. The selected row has
`aria-current="true"` (not `aria-selected`, which only fits `role="grid"` rows) and a token
based highlight. A row without an id is not selectable. `edit` and `none` are unchanged. Set the mode per user
with a definition overlay or a `nebula_definition_resolved_after` observer, so the full
admin keeps `edit`.

### Add button

```json
{
  "settings": {
    "addButton": {
      "label": "Add New Block",
      "url": "cms/block/new",
      "acl": "Magento_Cms::save"
    }
  }
}
```

| Key | Type | Default | What it does |
| --- | --- | --- | --- |
| `label` | string | None | Button text. |
| `url` | string | None | Admin route for the single-action form of the button. |
| `options` | array | None | Turns the button into a menu: `[{"label": …, "url": …}, …]`. |
| `acl` | string | *shown* | Optional extra ACL. Unlike the grid's own `acl` this is opt-in: without it the button is always shown, because the grid ACL already authorized the page. |

`{{defaultAttributeSet}}` inside an option URL is replaced with the `catalog_product`
default attribute set id before render:

```json
{
  "addButton": {
    "label": "Add Product",
    "options": [
      {"label": "Simple Product", "url": "catalog/product/new/set/{{defaultAttributeSet}}/type/simple"},
      {"label": "Configurable Product", "url": "catalog/product/new/set/{{defaultAttributeSet}}/type/configurable"}
    ]
  }
}
```

### Mass actions

```json
{
  "settings": {
    "massActions": [
      {
        "id": "delete",
        "label": "Delete",
        "url": "cms/block/massDelete",
        "confirm": "Are you sure you want to delete the selected blocks?"
      }
    ]
  }
}
```

| Key | Type | Default | What it does |
| --- | --- | --- | --- |
| `id` | string | None | Identifier; also what an overlay matches on to patch or `$remove` the action. |
| `label` | string | None | Menu entry text. |
| `url` | string | None | Admin route the selection is posted to. |
| `field` | string | `ids` | Name of the POST array the selected ids submit under (rendered as `field[]`). Reviews use `reviews`, Cache Management `cache_types`. |
| `namespace` | string | None | For grids whose vendor controller reads the selection through Magento's UI `MassAction\Filter`: the stock ui_component name. Pair it with `"field": "selected"`. |
| `confirm` | string | *generic* | Confirmation text. Without it the modal asks a generic question built from the label. |
| `dismissLabel` | string | `Cancel` | Text of the button that closes the modal without acting. Set it when the action itself cancels something. |
| `acl` | string | None | ACL resource the admin needs to see the action. Use the one the controller behind `url` requires: this only hides the action, the controller has to check the right itself. Without it everyone who can open the grid sees the action. When a role is refused every action, the grid shows no checkboxes. |
| `download` | boolean | `false` | Set to `true` when the controller answers with a file, such as a PDF. The action runs without the modal, unless `confirm` or `additional` is set, and the page stays usable. |
| `developerOnly` | boolean | `false` | The action is dropped entirely unless Magento runs in developer mode. For operations that are risky on a live store (cache enable/disable). |
| `additional` | array | None | Extra inputs collected in the confirmation modal before the post. |
| `additional[].name` | string | None | POST field name. |
| `additional[].label` | string | None | Field label in the modal. |
| `additional[].type` | `select` | None | The only widget the modal renders. |
| `additional[].options` | object | None | Inline `value → label` map. |
| `additional[].optionsSource` | string | None | Option-source alias resolved to a `value → label` map when `options` is absent. |

**Source:** `Nebula/backendGrid/Model/MassActionLoader.php`,
`Nebula/backendGrid/view/adminhtml/templates/grid/mass-action-modal.phtml`.

```json
{
  "id": "approve",
  "label": "Update Status",
  "url": "review/product/massUpdateStatus",
  "field": "reviews",
  "additional": [
    {"name": "status", "label": "Status", "type": "select", "optionsSource": "magento.review.status"}
  ]
}
```

</section>
