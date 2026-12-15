---
title: "Grid examples: listings"
description: "Four listing grids: catalog, orders, CMS pages and a grid scoped to one parent."
template: reference
edition: free
related:
  - /admin/developer/grids/examples/
  - /admin/developer/grids/examples-actions/
  - /admin/developer/grids/grid-reference/
---

Four complete grid definitions for common listings.

## Where to start

Pick the card for what you want to do.

<div class="cards">
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#a-catalog-listing-with-images-a-price-range-and-a-picker">A catalog listing with images, a price range and a picker</a></h3>
<p class="card-body">Images, a price range and a picker.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#an-order-listing-that-opens-the-order">An order listing that opens the order</a></h3>
<p class="card-body">A listing that opens the order.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#cms-pages">CMS pages</a></h3>
<p class="card-body">A listing for CMS pages.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#a-grid-scoped-to-one-parent-record">A grid scoped to one parent record</a></h3>
<p class="card-body">A grid scoped to one parent record.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
</div>

<section class="panel">

## A catalog listing with images, a price range and a picker

The product grid is the one that exercises the most column types at once. It draws a
`thumbnail`, formats money with `price`, filters categories through a searchable
`picker` instead of a dropdown that would have to render every category into the page,
and paints the status as an inline `badge`. It also shows the add button in its
dropdown form, where `{{defaultAttributeSet}}` is replaced with the store's default
attribute set id before render.

```json title="Nebula_Theme/view/adminhtml/grid/product_listing.json"
{
  "id": "product_listing",
  "acl": "Magento_Catalog::products",
  "dataSource": {
    "provider": "product.grid",
    "config": {
      "attributes": ["name", "sku", "price", "status", "thumbnail"]
    }
  },
  "settings": {
    "rowClick": "edit",
    "pageSize": 20,
    "pageSizes": [10, 20, 50, 100],
    "defaultSort": {"field": "entity_id", "direction": "desc"},
    "massActions": false,
    "cardView": {
      "breakpoint": "md",
      "primary": "name",
      "badge": "status",
      "secondary": ["sku", "price"]
    },
    "addButton": {
      "label": "Add Product",
      "options": [
        {"label": "Simple Product", "url": "catalog/product/new/set/{{defaultAttributeSet}}/type/simple"},
        {"label": "Configurable Product", "url": "catalog/product/new/set/{{defaultAttributeSet}}/type/configurable"}
      ]
    }
  },
  "columns": {
    "entity_id": {
      "label": "ID",
      "type": "text",
      "sortable": true,
      "filter": false,
      "hideBelow": "md",
      "position": 10
    },
    "thumbnail": {
      "label": "Image",
      "type": "thumbnail",
      "position": 20
    },
    "name": {
      "label": "Name",
      "type": "text",
      "sortable": true,
      "filter": "text",
      "searchable": true,
      "position": 30
    },
    "category_id": {
      "label": "Categories",
      "type": "text",
      "sortable": false,
      "filter": "picker",
      "filterSource": "catalog_category",
      "hideable": false,
      "emptyText": "Not assigned",
      "position": 45
    },
    "sku": {
      "label": "SKU",
      "type": "text",
      "sortable": true,
      "filter": "text",
      "searchable": true,
      "position": 50
    },
    "price": {
      "label": "Price",
      "type": "price",
      "sortable": true,
      "filter": "range",
      "position": 60
    },
    "qty": {
      "label": "Quantity",
      "type": "text",
      "sortable": true,
      "filter": "range",
      "hideBelow": "lg",
      "position": 70
    },
    "status": {
      "label": "Status",
      "type": "badge",
      "sortable": true,
      "filter": "select",
      "filterOptions": {"1": "Enabled", "2": "Disabled"},
      "options": {
        "1": {"label": "Enabled", "class": "success"},
        "2": {"label": "Disabled", "class": "neutral"}
      },
      "position": 80
    },
    "actions": {
      "label": "",
      "type": "actions",
      "actions": [
        {"id": "edit", "label": "Edit", "url": "catalog/product/edit/id/{{entity_id}}"}
      ],
      "position": 999
    }
  }
}
```

**Keys worth noticing**

- `dataSource.config.attributes` is read only by the product provider. It names the EAV
  attributes to select, so a column whose attribute is missing from that list renders
  empty.
- `filter: "picker"` must be paired with `filterSource`. The popover is served by
  `nebula/selection/search`, guarded by the selection source's own ACL, so the option
  list never has to be rendered into the page. The schema enforces the pairing.
- `emptyText` is substituted into the row before the cell renderer runs, so a product
  with no category shows "Not assigned" escaped and wrapped like any other value. Keep
  it on text-like columns; a `link` column would try to build a URL from it.
- `hideable: false` pins the category column out of the toolbar's column picker.
  `hideBelow` is the responsive counterpart: the column drops out below that breakpoint
  on its own.
- A `badge` column that also filters needs both maps. `options` carries the label and
  the chip colour for the cell, `filterOptions` carries the label for the dropdown.
- `cardView` and `hideBelow` are not in the shipped file, which relies on the inferred
  card layout. Declaring them makes the phone layout a decision rather than a guess.

**Source:** `Nebula_Theme/view/adminhtml/grid/product_listing.json`.

</section>

<section class="panel">

## An order listing that opens the order

Orders are read-only in the grid and every row leads somewhere, so this grid sets
`rowUrl: true` to say out loud that a click borrows the row's own View action. It sorts
newest first, takes its store and status options from registered sources rather than
from a map in the file, and gates the add button behind a second ACL because listing
orders and creating one are different permissions.

```json title="Nebula_Theme/view/adminhtml/grid/sales_order_grid.json"
{
  "id": "sales_order_grid",
  "acl": "Magento_Sales::sales_order",
  "dataSource": {
    "provider": "grid.collection",
    "config": {
      "collection": "sales_order.collection"
    }
  },
  "settings": {
    "rowUrl": true,
    "pageSize": 20,
    "pageSizes": [10, 20, 50, 100],
    "defaultSort": {"field": "entity_id", "direction": "desc"},
    "massActions": false,
    "addButton": {
      "label": "Create New Order",
      "url": "sales/order_create/start",
      "acl": "Magento_Sales::create"
    }
  },
  "columns": {
    "increment_id": {
      "label": "Order #",
      "type": "text",
      "sortable": true,
      "filter": "text",
      "searchable": true,
      "position": 20
    },
    "store_id": {
      "label": "Store",
      "type": "select",
      "sortable": true,
      "filter": "select",
      "filterOptionsSource": "magento.store.system",
      "hideBelow": "lg",
      "position": 25
    },
    "created_at": {
      "label": "Purchase Date",
      "type": "date",
      "format": "M j, Y g:i A",
      "sortable": true,
      "filter": "date",
      "position": 30
    },
    "billing_name": {
      "label": "Bill-to Name",
      "type": "text",
      "sortable": true,
      "filter": "text",
      "searchable": true,
      "position": 40
    },
    "grand_total": {
      "label": "Grand Total",
      "type": "price",
      "sortable": true,
      "filter": "range",
      "position": 70
    },
    "status": {
      "label": "Status",
      "renderer": "snippet.status_badge",
      "sortable": true,
      "filter": "select",
      "filterOptionsSource": "magento.sales.order.status",
      "position": 80
    },
    "actions": {
      "label": "",
      "type": "actions",
      "actions": [
        {"id": "view", "label": "View", "url": "sales/order/view/order_id/{{entity_id}}"}
      ],
      "position": 999
    }
  }
}
```

**Keys worth noticing**

- `rowUrl: true` is the default said out loud. The engine borrows the first row action
  that is a GET, carries no confirmation, and opens a record, which here is View.
- `format` is a plain PHP date format. Without it a `date` column renders `M j, Y`, and
  an order placed at 23:40 is indistinguishable from one placed at 00:10 the same
  morning. The shipped file leaves the default; this one does not.
- `filterOptionsSource` resolves to a value-to-label map server side. Labels that come
  from a source are treated as merchant data and are not passed through the translator,
  unlike labels written into the file.
- A column may declare `renderer` or `type`, never both. `snippet.status_badge` renders
  the cell; the `select` filter under it still works, because filtering is driven by
  `filter` and the options, not by the renderer.
- `addButton.acl` is opt-in and additive. The grid's own `acl` already authorized the
  page, so this one only hides the button from an admin who may read orders but not
  create them.
- `price` columns are formatted through `PriceCurrencyInterface` in the store's
  currency, so the stored number needs no formatting of its own.

**Source:** `Nebula_Theme/view/adminhtml/grid/sales_order_grid.json`.

</section>

<section class="panel">

## CMS pages

A grid over a core collection, with a status badge and a hidden-by-default date column.

```json title="Nebula_Theme/view/adminhtml/grid/cms_page_listing.json"
{
  "id": "cms_page_listing",
  "acl": "Magento_Cms::page",
  "dataSource": {
    "provider": "grid.collection",
    "config": {
      "collection": "cms_page.collection"
    }
  },
  "settings": {
    "pageSize": 20,
    "pageSizes": [10, 20, 50],
    "defaultSort": {"field": "page_id", "direction": "asc"},
    "addButton": {"label": "Add New Page", "url": "cms/page/new"},
    "massActions": false
  },
  "columns": {
    "page_id": {
      "label": "ID",
      "type": "text",
      "sortable": true,
      "filter": false,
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
      "label": "URL Key",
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
      "actions": [
        {"id": "edit", "label": "Edit", "url": "cms/page/edit/page_id/{{page_id}}"}
      ],
      "position": 999
    }
  }
}
```

**Keys worth noticing**

- `hiddenByDefault` starts a column off screen while leaving it declared, filterable
  and listed in the column picker. An admin's own choice wins from then on.

**Source:** `Nebula_Theme/view/adminhtml/grid/cms_page_listing.json`.

</section>

<section class="panel">

## A grid scoped to one parent record

A grid on a customer's edit page must show that customer's orders and nothing else.
`dataSource.config.scope` binds the collection to one parent: it filters `field` by the
value of the request parameter `param`, and when the request carries no value the grid
renders empty rather than every row in the table.

```json title="Nebula_Theme/view/adminhtml/grid/customer_orders_grid.json"
{
  "id": "customer_orders_grid",
  "acl": "Magento_Sales::sales_order",
  "dataSource": {
    "provider": "grid.collection",
    "config": {
      "collection": "sales_order.collection",
      "scope": {"field": "customer_id", "param": "customer_id", "numeric": true}
    }
  },
  "settings": {
    "rowUrl": "sales/order/view/order_id/{{entity_id}}",
    "pageSize": 10,
    "pageSizes": [10, 20, 50],
    "defaultSort": {"field": "created_at", "direction": "desc"},
    "massActions": false,
    "emptyState": {
      "title": "This customer has no orders yet",
      "description": "Orders placed as a guest with the same email address are not listed here, because they carry no customer id."
    }
  },
  "columns": {
    "increment_id": {
      "label": "Order #",
      "type": "text",
      "sortable": true,
      "filter": "text",
      "searchable": true,
      "position": 10
    },
    "created_at": {
      "label": "Purchase Date",
      "type": "date",
      "sortable": true,
      "filter": "date",
      "position": 20
    },
    "status": {
      "label": "Status",
      "renderer": "snippet.status_badge",
      "sortable": true,
      "filter": "select",
      "filterOptionsSource": "magento.sales.order.status",
      "position": 40
    },
    "grand_total": {
      "label": "Grand Total",
      "type": "price",
      "sortable": true,
      "filter": "range",
      "position": 50
    },
    "actions": {
      "label": "",
      "type": "actions",
      "actions": [
        {"id": "view", "label": "View", "url": "sales/order/view/order_id/{{entity_id}}"}
      ],
      "position": 999
    }
  }
}
```

**Keys worth noticing**

- `scope` fails closed. A missing parameter yields an empty grid, not the whole table,
  which is the only safe default for a grid embedded in someone else's page.
- When the collection scopes by a join rather than a column, name a method instead of a
  field: `"scope": {"method": "addCustomerFilter", "param": "customer_id"}` passes the
  value to that collection method (the customer Reviews tab does this; the Wish List tab
  uses `addCustomerIdFilter`). A method the collection lacks also yields an empty grid,
  and a warning in the log. A method scope accepts digits only; any other value is an
  empty grid too.
- Add `"numeric": true` to a field scope whose param is an id. Without it, MySQL reads
  `62abc` as 62 and the grid shows record 62; with it, anything but digits is an empty grid.
- The scope parameter is carried on every link the grid renders and on the export URL,
  so paging, sorting and exporting stay inside the record.
- `rowUrl` as a string is the explicit form: the route template is interpolated with
  `{{field}}` placeholders from the row. Use it when the destination is not the row's
  own opening action, or when the actions column holds nothing the engine may borrow.
- `pageSize` is lower than a full-page grid's because the grid shares a page with other
  panels. `pageSizes` still lists the larger choices for an admin who wants them.
- `emptyState` is worth writing wherever emptiness has a cause the filters do not
  explain. The default copy tells the reader to adjust filters, which here would be
  wrong advice. The shipped file leaves the default; this one overrides it.

**Source:** `Nebula_Theme/view/adminhtml/grid/customer_orders_grid.json`.

</section>
