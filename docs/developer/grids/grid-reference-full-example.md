---
title: "Grid reference: full example and schema gaps"
description: "A complete grid definition, and what the schema and the engine disagree on."
template: reference
edition: free
related:
  - /admin/developer/grids/grid-reference/
  - /admin/developer/grids/grid-reference-columns/
  - /admin/developer/grids/grid-reference-views-export/
  - /admin/developer/grids/your-first-grid/
---

A complete shipped grid, then the keys the schema accepts but the engine ignores, and the reverse.

<section class="panel">

## A full grid

Adapted from the shipped CMS block listing: a generic collection provider, an add
button, a picker-free set of filters, a badge rendered through a snippet, a date
column and an actions column.

<p><button type="button" class="btn" commandfor="gr-full" command="show-modal" aria-haspopup="dialog">Show the full grid definition</button></p>

<dialog id="gr-full" class="doc-dialog" aria-labelledby="gr-full-title" closedby="any">
<div class="doc-dialog-head">
<h2 id="gr-full-title">The full grid definition</h2>
<button type="button" class="btn" commandfor="gr-full" command="close">Close</button>
</div>
<div class="doc-dialog-body">

```json
{
  "id": "cms_block_listing",
  "acl": "Magento_Cms::block",
  "dataSource": {
    "provider": "grid.collection",
    "config": {
      "collection": "cms_block.collection"
    }
  },
  "settings": {
    "pageSize": 20,
    "pageSizes": [10, 20, 50],
    "defaultSort": {"field": "block_id", "direction": "desc"},
    "addButton": {"label": "Add New Block", "url": "cms/block/new"},
    "massActions": [
      {
        "id": "delete",
        "label": "Delete",
        "url": "cms/block/massDelete",
        "confirm": "Are you sure you want to delete the selected blocks?"
      }
    ],
    "massActionIdField": "block_id",
    "cardView": {"breakpoint": "sm", "primary": "title", "badge": "is_active"}
  },
  "columns": {
    "block_id": {
      "label": "ID",
      "type": "text",
      "sortable": true,
      "filter": false,
      "hideBelow": "md",
      "position": 10
    },
    "title": {
      "label": "Title",
      "type": "text",
      "sortable": true,
      "filter": "text",
      "searchable": true,
      "position": 20
    },
    "identifier": {
      "label": "Identifier",
      "type": "text",
      "sortable": true,
      "filter": "text",
      "searchable": true,
      "position": 30
    },
    "is_active": {
      "label": "Status",
      "renderer": "snippet.status_badge",
      "sortable": true,
      "filter": "select",
      "filterOptions": {"1": "Enabled", "0": "Disabled"},
      "position": 40
    },
    "creation_time": {
      "label": "Created",
      "type": "date",
      "sortable": true,
      "filter": "date",
      "hiddenByDefault": true,
      "position": 50
    },
    "update_time": {
      "label": "Modified",
      "type": "date",
      "sortable": true,
      "filter": "date",
      "position": 60
    },
    "actions": {
      "label": "",
      "type": "actions",
      "hideable": false,
      "position": 999,
      "actions": [
        {"id": "edit", "label": "Edit", "url": "cms/block/edit/block_id/{{block_id}}"}
      ]
    }
  }
}
```

</div>
</dialog>

</section>

<section class="panel">

## Accepted by the schema but not read

`bin/magento nebula:lint` will pass these, and the engine will ignore them. Do not
build on them.

- `dataSource.config.identifierParam`, no grid provider reads it.
- `settings.cardView.columns`, the card layout is driven by `primary`, `badge` and
  `secondary` only.
- Mass-action `additional[].type` accepts only `select`, which is also the only widget
  the modal renders.

</section>

<section class="panel">

## Read by the engine, rejected by the schema

These work at runtime but fail `bin/magento nebula:lint`, because every schema is
strict (`additionalProperties: false`). Treat them as unsupported.

- top-level `massActions`, the normalizer still relocates it, but declare it under
  `settings.massActions`;
- column `template`, and a `renderer` naming a template rather than a snippet: the
  schema's `renderer` accepts only `snippet.<id>`, so a column that needs a template
  of its own lints only when the template is wrapped in a snippet;
- column `filterOptionsTranslate`: the filter template honours `false` to keep an inline
  `filterOptions` map out of the translator, and `ColumnLoader` sets it automatically on
  any map it resolves from `filterOptionsSource`. The grid schema has no such property,
  so declaring it by hand does not lint;
- `$remove` on a column, a row action or a mass action, the merger honours it, the
  grid schema has no such property, so an overlay that removes something does not lint;
- `settings.cardView.detail`, neither read nor accepted.

Column keys beginning with `_` (`_magentoColumnClass`, `_actionsKey`, `_indexField`)
are accepted by the schema and read by the actions renderer. They exist for the
ui_component bridge; a hand-written grid should not use them.

</section>
