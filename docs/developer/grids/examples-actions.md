---
title: "Grid examples: mass actions"
description: "The generator output, review moderation and mass actions for a stock controller."
template: reference
edition: free
related:
  - /admin/developer/grids/examples/
  - /admin/developer/grids/examples-listings/
  - /admin/developer/grids/grid-reference/
---

Three complete grid definitions about the generated grid and mass actions.

## The grid the generator writes

This is close to what `bin/magento nebula:crud:generate` produces, so it is the
smallest definition with everything a CRUD screen needs: a range filter on the numeric
id, a `boolean` column, a mass delete, and a row Delete that posts instead of
navigating.

```json title="Nebula_CrudFixture/view/adminhtml/grid/cms_block_listing.json"
{
  "id": "cms_block_listing",
  "acl": "Nebula_CrudFixture::cmsblock",
  "dataSource": {
    "provider": "grid.collection",
    "config": {
      "collection": "cms_block.collection"
    }
  },
  "settings": {
    "pageSize": 20,
    "pageSizes": [10, 20, 50],
    "defaultSort": {"field": "block_id", "direction": "asc"},
    "addButton": {"label": "Add New Cms Block", "url": "nebulacrudfixture/cmsblock/new"},
    "massActionIdField": "block_id",
    "massActions": [
      {
        "id": "delete",
        "label": "Delete",
        "url": "nebulacrudfixture/cmsblock/massDelete",
        "confirm": "Delete selected?"
      }
    ]
  },
  "columns": {
    "block_id": {
      "label": "Entity ID",
      "type": "text",
      "sortable": true,
      "filter": "range",
      "position": 10
    },
    "title": {
      "label": "Block Title",
      "type": "text",
      "sortable": true,
      "filter": "text",
      "searchable": true,
      "position": 20
    },
    "identifier": {
      "label": "Block String Identifier",
      "type": "text",
      "sortable": true,
      "filter": "text",
      "searchable": true,
      "position": 30
    },
    "creation_time": {
      "label": "Block Creation Time",
      "type": "date",
      "sortable": true,
      "filter": "date",
      "hiddenByDefault": true,
      "position": 40
    },
    "is_active": {
      "label": "Is Block Active",
      "type": "boolean",
      "sortable": true,
      "filter": "select",
      "filterOptions": {"1": "Yes", "0": "No"},
      "position": 60
    },
    "actions": {
      "label": "",
      "type": "actions",
      "actions": [
        {
          "id": "edit",
          "label": "Edit",
          "url": "nebulacrudfixture/cmsblock/edit/block_id/{{block_id}}"
        },
        {
          "id": "delete",
          "label": "Delete",
          "url": "nebulacrudfixture/cmsblock/delete/block_id/{{block_id}}",
          "method": "post",
          "confirm": "Are you sure?"
        }
      ],
      "position": 999
    }
  }
}
```

**Keys worth noticing**

- `method: "post"` renders a form-key protected POST instead of a link, which is what a
  controller implementing `HttpPostActionInterface` requires. Pair it with `confirm`
  for anything destructive.
- A POST action and a confirmed action are both skipped when the engine looks for a row
  URL to borrow, so this grid's row click lands on Edit and never on Delete. No
  `rowUrl` key is needed to get that.
- Give every row action an `id`. A list whose items carry ids is merged by id when
  another module overlays the grid; a list without ids is replaced wholesale, and an
  overlay that meant to add one action silently deletes the rest.
- `boolean` is a fixed Yes/No chip pair with nothing to declare. Its `select` filter
  still needs `filterOptions`, because the filter is a dropdown of stored values, not
  of rendered chips.
- `filter: "range"` on a numeric id gives a From/To pair. The provider reads
  `block_id_from` and `block_id_to` and builds one condition.
- `massActionIdField` names the row field each checkbox submits. Without it the
  checkboxes submit `id`, which this table does not have.

**Source:** `Nebula_CrudFixture/view/adminhtml/grid/cms_block_listing.json`.
See also [Your first grid](/admin/developer/grids/your-first-grid/).

## Review moderation: mass actions that ask a question

Reviews are joined across three tables, so almost every column names its own DB
expressions, and the Update Status action needs a value before it can run. `additional`
collects that value in the confirmation modal and posts it alongside the selected ids.

```json title="Nebula_Theme/view/adminhtml/grid/review_product.json"
{
  "id": "review_product",
  "acl": "Magento_Review::reviews_all",
  "dataSource": {
    "provider": "grid.review.collection",
    "config": {
      "collection": "review_product.collection"
    }
  },
  "settings": {
    "pageSize": 20,
    "pageSizes": [10, 20, 50, 100],
    "defaultSort": {"field": "created_at", "direction": "desc"},
    "massActionIdField": "review_id",
    "massActions": [
      {
        "id": "delete",
        "label": "Delete",
        "field": "reviews",
        "url": "review/product/massDelete/ret/index",
        "confirm": "Are you sure you want to delete the selected reviews?"
      },
      {
        "id": "update_status",
        "label": "Update Status",
        "field": "reviews",
        "url": "review/product/massUpdateStatus/ret/index",
        "additional": [
          {
            "name": "status",
            "label": "Status",
            "type": "select",
            "optionsSource": "magento.review.status"
          }
        ]
      }
    ]
  },
  "columns": {
    "review_id": {
      "label": "ID",
      "type": "text",
      "sortable": true,
      "filter": false,
      "hideBelow": "md",
      "index": "review_id",
      "sortIndex": "rt.review_id",
      "filter_index": "rt.review_id",
      "position": 10
    },
    "created_at": {
      "label": "Created",
      "type": "date",
      "sortable": true,
      "filter": "date",
      "hideBelow": "lg",
      "index": "review_created_at",
      "sortIndex": "rt.created_at",
      "filter_index": "rt.created_at",
      "position": 20
    },
    "status": {
      "label": "Status",
      "type": "badge",
      "sortable": true,
      "filter": "select",
      "filterOptionsSource": "magento.review.status",
      "index": "status_id",
      "sortIndex": "rt.status_id",
      "filter_index": "rt.status_id",
      "options": {
        "1": {"label": "Approved", "class": "success"},
        "2": {"label": "Pending", "class": "warning"},
        "3": {"label": "Not Approved", "class": "error"}
      },
      "position": 30
    },
    "title": {
      "label": "Title",
      "type": "text",
      "sortable": true,
      "filter": false,
      "searchable": true,
      "index": "title",
      "sortIndex": "rdt.title",
      "filter_index": "rdt.title",
      "position": 40
    },
    "visible_in": {
      "label": "Visibility",
      "type": "text",
      "sortable": false,
      "filter": "select",
      "filterOptionsSource": "nebula.store.view",
      "index": "visible_in",
      "filter_index": "stores",
      "hideBelow": "xl",
      "position": 82
    },
    "actions": {
      "label": "",
      "type": "actions",
      "actions": [
        {"id": "edit", "label": "Edit", "url": "review/product/edit/id/{{review_id}}/ret/index"}
      ],
      "position": 999
    }
  }
}
```

**Keys worth noticing**

- The three index keys are three different jobs. `index` is the row field the cell
  reads, `sortIndex` is the expression in the ORDER BY, and `filter_index` is the
  expression in the WHERE. A joined column needs the qualifier in the last two and the
  collection's alias in the first, which is why `created_at` reads
  `review_created_at` but sorts on `rt.created_at`.
- `field` renames the POST array the checkboxes submit. It defaults to `ids`; this
  vendor controller reads `reviews`, so the definition says so rather than wrapping the
  controller.
- `additional` renders inside the confirmation modal, before the post. `select` is the
  only widget it renders, and each entry takes either `options` inline or
  `optionsSource`, never both.
- A mass action without `confirm` still asks, using a generic question built from the
  label. Write `confirm` where the generic wording would understate the consequence.
- `hideBelow` here is a priority order rather than a hide list. ID drops first, then the
  date, and the long text columns drop before the product name does.
- A `badge` may take its filter labels from a source while keeping its own colour map,
  which is what `filterOptionsSource` plus `options` does on the status column.

**Source:** `Nebula_Theme/view/adminhtml/grid/review_product.json`.

## Mass actions for a stock ui_component controller

Some Magento mass-action controllers do not read a list of ids at all. They resolve the
selection through `Magento\Ui\Component\MassAction\Filter`, which needs the name of a
ui_component. For those, post under the field `selected` and name the component in
`namespace`; the grid then submits what the vendor controller expects, unchanged.

```json title="Nebula_Theme/view/adminhtml/grid/search_synonyms_grid.json"
{
  "id": "search_synonyms_grid",
  "acl": "Magento_Search::synonyms",
  "dataSource": {
    "provider": "grid.collection",
    "config": {
      "collection": "search_synonyms.collection"
    }
  },
  "settings": {
    "rowUrl": true,
    "pageSize": 20,
    "pageSizes": [10, 20, 50, 100],
    "defaultSort": {"field": "group_id", "direction": "asc"},
    "addButton": {"label": "New Synonym Group", "url": "search/synonyms/new"},
    "massActionIdField": "group_id",
    "massActions": [
      {
        "id": "delete",
        "label": "Delete",
        "field": "selected",
        "namespace": "search_synonyms_grid",
        "url": "search/synonyms/massDelete",
        "confirm": "Are you sure you want to delete the selected synonym groups?"
      }
    ]
  },
  "columns": {
    "group_id": {
      "label": "ID",
      "type": "text",
      "sortable": true,
      "filter": false,
      "position": 10
    },
    "synonyms": {
      "label": "Synonyms",
      "type": "text",
      "sortable": true,
      "filter": "text",
      "searchable": true,
      "position": 20
    },
    "store_id": {
      "label": "Store View",
      "type": "select",
      "sortable": true,
      "filter": "select",
      "filterOptionsSource": "magento.search.store.options",
      "position": 40
    },
    "actions": {
      "label": "",
      "type": "actions",
      "actions": [
        {"id": "edit", "label": "Edit", "url": "search/synonyms/edit/group_id/{{group_id}}"}
      ],
      "position": 999
    }
  }
}
```

**Keys worth noticing**

- `namespace` is the stock ui_component name, not the Nebula grid id, even when the two
  read the same. It is the string the vendor controller's filter looks up.
- `namespace` is only useful with `"field": "selected"`. Together they reproduce exactly
  what the stock listing posts, which is the point: no controller is replaced, no
  plugin is added.
- Reach for this only when the controller demands it. A controller that reads a plain
  array of ids needs neither key, and `massActionIdField` alone is enough.
- `filterOptionsSource` is resolved once per render by `ColumnLoader`, then handed to
  the filter template as a plain map, so a source that hits the database costs one call
  per page and not one per row.
- `rowUrl: true` with a single Edit action is the ordinary case. A row click opens the
  edit page.

**Source:** `Nebula_Theme/view/adminhtml/grid/search_synonyms_grid.json`.
