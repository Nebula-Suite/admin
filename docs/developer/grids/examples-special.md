---
title: "Grid examples: special grids"
description: "In-memory lists, reports, import history, overlays and custom renderers."
template: reference
edition: free
related:
  - /admin/developer/grids/examples/
  - /admin/developer/grids/data-providers/
  - /admin/developer/grids/grid-overlays/
---

Complete grid definitions for non-standard grids, overlays and a custom column renderer.

## Where to start

Pick the card for what you want to do.

<div class="cards">
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#cache-management-an-in-memory-list">Cache management: an in-memory list</a></h3>
<p class="card-body">An in-memory list with no table behind it.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#a-report-calendar-dates-and-no-add-button">A report: calendar dates and no add button</a></h3>
<p class="card-body">Calendar dates and no add button.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#import-history-link-columns-and-table-qualified-indexes">Import history: link columns and table-qualified indexes</a></h3>
<p class="card-body">Link columns and table-qualified indexes.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#an-overlay-that-adds-one-column">An overlay that adds one column</a></h3>
<p class="card-body">Add one column to an existing grid.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#custom-column-renderer">Custom column renderer</a></h3>
<p class="card-body">Write and register your own renderer.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
</div>

<section class="panel">

## Cache management: an in-memory list

Not every grid is backed by a database table. The cache and index management grids wrap
Magento's in-memory list collections, which hold a fixed set of rows built in PHP.
There is nothing to sort or filter on, so every column turns both off, and the toolbar
grows the two flush buttons that belong to the screen rather than to a row.

```json title="Nebula_System/view/adminhtml/grid/cache_management.json"
{
  "id": "cache_management",
  "acl": "Magento_Backend::cache",
  "dataSource": {
    "provider": "grid.collection",
    "config": {
      "collection": "cache_types.collection"
    }
  },
  "settings": {
    "pageSize": 50,
    "pageSizes": [20, 50, 100],
    "massActions": [
      {
        "id": "enable",
        "label": "Enable",
        "field": "types",
        "url": "adminhtml/cache/massEnable",
        "developerOnly": true
      },
      {
        "id": "disable",
        "label": "Disable",
        "field": "types",
        "url": "adminhtml/cache/massDisable",
        "developerOnly": true
      },
      {
        "id": "refresh",
        "label": "Refresh",
        "field": "types",
        "url": "adminhtml/cache/massRefresh"
      }
    ],
    "buttons": [
      {
        "label": "Flush Magento Cache",
        "url": "adminhtml/cache/flushSystem",
        "variant": "secondary"
      },
      {
        "label": "Flush Cache Storage",
        "url": "adminhtml/cache/flushAll",
        "variant": "danger",
        "confirm": "The cache storage may contain additional data. Are you sure that you want to flush it?"
      }
    ]
  },
  "columns": {
    "cache_type": {
      "label": "Cache Type",
      "type": "text",
      "sortable": false,
      "filter": false,
      "index": "cache_type",
      "position": 10
    },
    "description": {
      "label": "Description",
      "type": "text",
      "sortable": false,
      "filter": false,
      "index": "description",
      "hideBelow": "lg",
      "position": 20
    },
    "tags": {
      "label": "Associated Tags",
      "type": "text",
      "sortable": false,
      "filter": false,
      "index": "tags",
      "hideBelow": "xl",
      "position": 30
    },
    "status": {
      "label": "Status",
      "type": "badge",
      "sortable": false,
      "filter": false,
      "index": "status",
      "options": {
        "1": {"label": "Enabled", "class": "success"},
        "0": {"label": "Disabled", "class": "error"}
      },
      "position": 40
    }
  }
}
```

**Keys worth noticing**

- `grid.collection` wraps anything extending `Magento\Framework\Data\Collection`, not
  only database collections, so an in-memory list needs no provider of its own.
- `sortable: false` and `filter: false` on every column are deliberate. An in-memory
  collection has no select to sort or filter, and a header that looked clickable but
  did nothing would be worse than a plain one.
- `developerOnly` drops the action entirely outside developer mode. Keep at least one
  action without the flag, or a selection in production has nothing it can do.
- `buttons` are toolbar buttons, not row actions. They navigate to a route, take a
  `variant` of `primary`, `secondary` or `danger`, and take an optional `confirm`.
- There is no `addButton` and no `defaultSort`, because there is nothing to add and
  nothing to order. Every key here is optional; a grid declares only what it has.
- No `massActionIdField`, so each checkbox submits the row's `id` field, which is what
  the cache type list calls its key.

**Source:** `Nebula_System/view/adminhtml/grid/cache_management.json`. The index
management grid is the same shape with `indexer_list.collection` and
`massActionIdField: "indexer_id"`.

</section>

<section class="panel">

## A report: calendar dates and no add button

A report lists rows that already happened. Nothing is created from it, so it has no add
button and no mass actions, and every column is a filter on a large result set. The
`report_date` column is the one that matters: it is a calendar date stored as a
datetime at midnight, and converting it to the store timezone would show the day
before, so it opts out with `timezone: false`.

```json title="Nebula_Reports/view/adminhtml/grid/paypal_settlement_report.json"
{
  "id": "paypal_settlement_report",
  "acl": "Magento_Paypal::paypal_settlement_reports_view",
  "dataSource": {
    "provider": "grid.collection",
    "config": {
      "collection": "paypal_settlement.collection"
    }
  },
  "settings": {
    "pageSize": 20,
    "pageSizes": [10, 20, 50, 100],
    "defaultSort": {"field": "report_date", "direction": "desc"},
    "massActions": false
  },
  "columns": {
    "report_date": {
      "label": "Report Date",
      "type": "date",
      "sortable": true,
      "filter": "date",
      "timezone": false,
      "index": "report_date",
      "position": 10
    },
    "transaction_id": {
      "label": "Transaction ID",
      "type": "text",
      "sortable": true,
      "filter": "text",
      "searchable": true,
      "index": "transaction_id",
      "position": 30
    },
    "transaction_event_code": {
      "label": "Event",
      "type": "select",
      "sortable": true,
      "filter": "select",
      "filterOptionsSource": "magento.paypal.settlement.event",
      "index": "transaction_event_code",
      "position": 60
    },
    "transaction_initiation_date": {
      "label": "Start Date",
      "type": "date",
      "format": "M j, Y g:i A",
      "sortable": true,
      "filter": "date",
      "index": "transaction_initiation_date",
      "position": 70
    },
    "gross_transaction_amount": {
      "label": "Gross Amount",
      "type": "price",
      "sortable": true,
      "filter": "range",
      "index": "gross_transaction_amount",
      "position": 90
    },
    "fee_amount": {
      "label": "Fee Amount",
      "type": "price",
      "sortable": true,
      "filter": false,
      "index": "fee_amount",
      "hideBelow": "lg",
      "position": 100
    },
    "actions": {
      "label": "",
      "type": "actions",
      "actions": [
        {"id": "view", "label": "View", "url": "paypal/paypal_reports/details/id/{{row_id}}"}
      ],
      "position": 999
    }
  }
}
```

**Keys worth noticing**

- `timezone: false` keeps the column out of store-timezone conversion, for the
  displayed value and for the filter bounds alike. A value with no time of day is never
  converted regardless, so a column stored as a plain date needs no flag.
- `massActions: false` is not the same as omitting the key. `false` removes the row
  checkboxes and the mass-action bar; omitting it leaves an empty list, which renders
  the same today but says nothing about intent.
- `pageSizes` is worth raising on a report. A report is read in bulk, and the
  interactive ceiling is 200 rows a page. An export raises the ceiling to 100000 and
  logs a warning when the result set is larger.
- `filter: "range"` on a money column reads `gross_transaction_amount_from` and
  `gross_transaction_amount_to`. The fee column leaves the filter off, because two range
  pairs over the same rows rarely narrow anything.
- `defaultSort` on a report should be the column the reader scans by, which for a
  settlement report is the most recent date first.
- There is nothing to add, so there is no `addButton`.

**Source:** `Nebula_Reports/view/adminhtml/grid/paypal_settlement_report.json`.

</section>

<section class="panel">

## Import history: link columns and table-qualified indexes

Two things here that no other example shows. A `link` column turns the cell value into
an anchor whose target comes from `href`, and the columns carry table-qualified
`index` values, because the collection joins the admin user table and an unqualified
`history_id` would be ambiguous in the SQL.

```json title="Nebula_System/view/adminhtml/grid/import_history_listing.json"
{
  "id": "import_history_listing",
  "acl": "Magento_ImportExport::history",
  "dataSource": {
    "provider": "grid.collection",
    "config": {
      "collection": "import_history.collection"
    }
  },
  "settings": {
    "pageSize": 20,
    "pageSizes": [10, 20, 50, 100],
    "defaultSort": {"field": "history_id", "direction": "desc"},
    "massActions": false
  },
  "columns": {
    "history_id": {
      "label": "ID",
      "type": "text",
      "sortable": true,
      "filter": false,
      "index": "main_table.history_id",
      "position": 10
    },
    "started_at": {
      "label": "Start Date & Time",
      "type": "date",
      "format": "M j, Y g:i A",
      "sortable": true,
      "filter": "date",
      "index": "main_table.started_at",
      "position": 20
    },
    "username": {
      "label": "User",
      "type": "text",
      "sortable": true,
      "filter": "text",
      "searchable": true,
      "index": "link_table.username",
      "position": 30
    },
    "imported_file": {
      "label": "Imported File",
      "type": "link",
      "href": "adminhtml/history/download/filename/{{imported_file}}",
      "sortable": false,
      "filter": false,
      "searchable": true,
      "index": "main_table.imported_file",
      "position": 40
    },
    "error_file": {
      "label": "Error File",
      "type": "link",
      "href": "adminhtml/history/download/filename/{{error_file}}",
      "sortable": false,
      "filter": false,
      "position": 50
    },
    "summary": {
      "label": "Summary",
      "type": "text",
      "sortable": false,
      "filter": false,
      "hideBelow": "lg",
      "position": 70
    }
  }
}
```

**Keys worth noticing**

- `href` is interpolated with `{{field}}` placeholders from the row, then built through
  the URL builder when it names an admin route, so the link carries the secret key. A
  value that is already absolute, protocol-relative, root-relative or a bare `#` is
  passed through untouched.
- A `link` cell renders no anchor at all when the value is empty. An import that
  produced no error file would otherwise get a zero-width link pointing at a download
  route with no filename, so do not add `emptyText` to a `link` column.
- A table-qualified `index` is the fix for an ambiguous column in a joined collection.
  It is used for the displayed value, the filter and the sort.
- This grid has no `actions` column. The trailing button group is a convention, not a
  requirement, and a grid whose only actions are links inside cells does not need one.
- With no actions column and no `rowUrl`, the row click has nothing to borrow and the
  rows are inert. That is correct here: there is no import history detail page.
- `searchable` on the file name puts it in the toolbar's free-text box, which is how an
  admin finds the run that imported one particular file.

**Source:** `Nebula_System/view/adminhtml/grid/import_history_listing.json`.

</section>

<section class="panel">

## An overlay that adds one column

The smallest useful file on this page. It has no `id`, so the engine treats it as a
patch onto the base definition of the same name and merges it in module load order.

```json title="Vendor_Module/view/adminhtml/grid/cms_page_listing.json"
{
  "columns": {
    "page_layout": {"label": "Layout", "type": "text", "filter": "text", "position": 35}
  }
}
```

**Keys worth noticing**

- An overlay must omit `id`. A file that sets one is a base, and two bases for the same
  grid is a merge conflict waiting to happen.
- A column in an overlay is a patch, so `label` and `position` are only required because
  this column is new. Changing an existing column takes only the keys that change.
- The column still needs data. `cms_page.collection` already selects `page_layout`; a
  column the collection does not select renders empty and cannot be filtered.
- Sequence your module after the one that ships the base grid, or your file may load
  first and become the base itself.

**Source:** the pattern is documented in
[Extending a shipped grid](/admin/developer/grids/grid-overlays/), which covers `$remove`, merging row
actions by id, and the rest.

</section>

<section class="panel">

## Custom column renderer

The ten built-in column types are a DI array, not a hard-coded list. A renderer is any
class implementing `Nebula\Component\Api\V1\ColumnRendererInterface`, and the
shipped ones all extend `AbstractColumnRenderer`, which handles escaping and delegates
the markup to a `.phtml` partial. Override `getTemplate()` to name the partial and
`toViewData()` to shape what the partial receives.

```php title="Vendor/Module/Renderer/Column/ProgressRenderer.php"
<?php

declare(strict_types=1);

namespace Vendor\Module\Renderer\Column;

use Nebula\Grid\Renderer\Column\AbstractColumnRenderer;

class ProgressRenderer extends AbstractColumnRenderer
{
    public function getComponentName(): string
    {
        return 'nebulaColumn_progress';
    }

    public function getTemplate(): string
    {
        return 'Vendor_Module::column/progress.phtml';
    }

    /**
     * @param array<string, mixed> $column
     * @param array<string, mixed> $item
     * @return array<string, mixed>
     */
    protected function toViewData(array $column, string $key, array $item): array
    {
        $raw = (float) ($item[$key] ?? 0);

        return [
            'column' => $column,
            'key' => $key,
            'item' => $item,
            'value' => $raw,
            'percent' => max(0.0, min(100.0, $raw)),
        ];
    }
}
```

`render()` comes from the base class: it calls `getTemplate()`, and renders that partial
with whatever `toViewData()` returned. Return an empty string from `getTemplate()` to
compose the cell in PHP instead, in which case the base class escapes the raw value for
you. `getComponentName()` names the Alpine component for a column that is enhanced in
the browser; the convention is `nebulaColumn_<type>`.

Bind it under `columnRenderers`, keyed by the name a column will ask for:

```xml title="Vendor/Module/etc/di.xml"
<type name="Nebula\Component\Model\RendererPool">
    <arguments>
        <argument name="columnRenderers" xsi:type="array">
            <item name="progress" xsi:type="object">Vendor\Module\Renderer\Column\ProgressRenderer</item>
        </argument>
    </arguments>
</type>
```

The array is additive, so your `etc/di.xml` adds to the ten built-in entries without
touching them. A column then selects the renderer by that key:

```json
{"completion": {"label": "Progress", "type": "progress", "position": 40}}
```

:::caution[A custom `type` is read by the engine and rejected by the schema]
`RendererPool` resolves any bound key, and an unknown type falls back to `text`
rather than failing. But `grid.schema.json` closes `type` to the ten built-ins, so a
definition using a custom type fails `bin/magento nebula:lint`, and no flag relaxes
that enum. The schema-clean route to a custom cell is a **snippet**: `renderer`
accepts `snippet.<id>`, the dispatcher checks it before the type, and the snippet's
own JSON names the template, which can be any `.phtml` with a view model behind it.
See [Snippets](/admin/developer/snippets/). Reach for a DI-bound renderer when you want a
reusable column type in PHP and can live with the lint failure; reach for a snippet
when the linter has to pass.
:::

**Source:** adapted from
`Nebula/backendGrid/Renderer/Column/BadgeRenderer.php` and
`Nebula/backendGrid/Renderer/Column/LinkRenderer.php`, which are the two shipped
renderers that override `toViewData()`. The dispatch order is in
`Nebula/backendGrid/Renderer/Column/ColumnDispatcher.php`, the registry in
`Nebula/backendComponent/Model/RendererPool.php`.

</section>
