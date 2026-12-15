# Recipe: legacy `Widget\Grid[\Extended]` to NebulaGrid

A repeatable checklist for converting a PHP-block admin grid
(`Magento\Backend\Block\Widget\Grid\Extended` subclasses, which
`NebulaUiTransformer` cannot codegen) into a JSON-driven `NebulaGrid`.

The reference implementation is the **Reviews** conversion (`review/product/index`).
See `docs-repo:nebula-admin/modernization/task-reviews.md`. A simpler, no-custom-code example is
**Newsletter Subscribers** (`newsletter_subscriber_listing`), referenced throughout
below.

Prerequisites landed as foundations: column index resolution (F3), massaction
POST field name (F1), massaction additional fields (F2), and the custom-provider
seam (F4). This recipe assumes them.

## 1. Read the vendor block

Open the vendor `Block/Adminhtml/…/Grid.php` and capture, verbatim:

- **`_prepareColumns()`.** For each `addColumn($key, [...])` record the `$key`
  (which becomes the JSON column id), the `index` / `filter_index` (the DB
  field or expression, often different from the key, e.g. `status` backed by
  `filter_index => 'rt.status_id'`), the `type` (`text`, `options` becomes
  select, `datetime` becomes date, `price`), any `options` or option-source
  class for select filters, and whether the column is sortable or searchable.
- **`_prepareCollection()`.** The collection FQCN plus any preparation the
  generic provider cannot express: `join()`, `addStoreFilter()`, `group()`,
  `addStoreData()`, or an arg'd init. This decides step 2.
- **`_prepareMassaction()`.** The `setFormFieldName('…')` value (the POST
  field), each `addItem()` (`id`, `label`, `url`, `confirm`), and any additional
  field such as a status select.
- **Controller param names.** The massaction controllers' `getParam()` calls:
  the field name from `setFormFieldName`, and any `ret` used to redirect back to
  a sub-view such as `pending`.

## 2. Choose the data provider

Two cases.

**No special prep** (plain collection, only field filter, sort, search). Use the
generic provider. In JSON set `"provider": "grid.collection"` plus
`"config": { "collection": "<alias>" }`, then add the alias to FQCN binding in
the owning module's `CollectionRegistry` (see `NebulaTheme/etc/di.xml` around
line 106).

```xml
<type name="Nebula\Grid\Model\Registry\CollectionRegistry">
    <arguments>
        <argument name="bindings" xsi:type="array">
            <item name="newsletter_subscriber.collection" xsi:type="string"
                >Magento\Newsletter\Model\ResourceModel\Subscriber\Collection</item>
        </argument>
    </arguments>
</type>
```

**Needs joins, store scope, `group()`, or arg'd init** (F4). Write a custom
provider that extends `Nebula\Grid\Model\DataProvider\CollectionProvider`,
override `prepareCollection()`, then register it under its own alias in the
`DataProviderRegistry` (mirror `grid.collection` in `NebulaGrid/etc/di.xml`
around line 27).

```php
final class ReviewCollectionProvider extends CollectionProvider
{
    protected function prepareCollection(
        AbstractCollection $collection,
        array $config,
        array $params
    ): AbstractCollection {
        $collection->addStoreData();                 // vendor prep
        $storeId = $params['filters']['store_id'] ?? null;
        if ($storeId !== null && $storeId !== '') {
            $collection->addStoreFilter((int) $storeId);
        }
        return parent::prepareCollection($collection, $config, $params);
    }
}
```

```xml
<type name="Nebula\Component\Model\Registry\DataProviderRegistry">
    <arguments>
        <argument name="bindings" xsi:type="array">
            <item name="grid.review.collection" xsi:type="string"
                >Qoliber\NebulaReview\Model\DataProvider\ReviewCollectionProvider</item>
        </argument>
    </arguments>
</type>
```

For a permanently pre-filtered variant (for example Pending reviews), a thin
collection subclass with the filter in `_initSelect()` plus its own
`CollectionRegistry` alias is cleaner than a second provider.

## 3. Write `view/adminhtml/grid/<id>.json`

`id` must match the file name. `dataSource.provider` is the alias from step 2.
Map every vendor column, carrying the `index` / `filter_index` / `sortIndex`
from step 1 (F3) so filter, sort, and search hit the right DB expression.

```json
{
  "id": "review_product",
  "acl": "Magento_Review::reviews_all",
  "dataSource": { "provider": "grid.review.collection" },
  "settings": {
    "pageSize": 20,
    "pageSizes": [10, 20, 50, 100],
    "defaultSort": { "field": "review_id", "direction": "desc" },
    "massActions": [
      { "id": "delete", "label": "Delete", "field": "reviews",
        "url": "review/product/massDelete", "confirm": "Delete selected reviews?" },
      { "id": "update_status", "label": "Update Status", "field": "reviews",
        "url": "review/product/massUpdateStatus",
        "additional": [
          { "name": "status", "label": "Status", "type": "select",
            "optionsSource": "magento.review.status" }
        ] }
    ]
  },
  "columns": {
    "status": {
      "label": "Status", "position": 30,
      "type": "select", "sortable": true, "filter": "select",
      "index": "status_id", "filter_index": "rt.status_id",
      "filterOptionsSource": "magento.review.status"
    }
  }
}
```

How JSON maps to each foundation:

- column `index` / `filter_index` / `sortIndex` uses **F3** (DB expression
  resolution).
- `massActions[].field` uses **F1** (POST field name, default `ids`).
- `massActions[].additional[]` with `options` or `optionsSource` uses **F2**
  (extra POST params rendered as selects in the confirm modal).
- select filters take an inline `filterOptions`, or a `filterOptionsSource`
  alias resolved through the option-source registry.

## 4. Add the layout handle

In the owning module's `view/adminhtml/layout/<route_handle>.xml`, `remove` the
vendor grid container and insert `Nebula\Grid\Block\Grid` with `grid_id`.
Find the exact vendor block name in the vendor `*_index.xml` layout, or via
`NebulaUiTransformer/Model/Layout/LayoutReferenceFinder.php`.

```xml
<page xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
      xsi:noNamespaceSchemaLocation="urn:magento:framework:View/Layout/etc/page_configuration.xsd">
    <body>
        <referenceBlock name="adminhtml.newsletter.subscriber.container" remove="true"/>
        <referenceContainer name="content" htmlTag="div">
            <block class="Nebula\Grid\Block\Grid"
                   name="nebula.newsletter_subscriber_listing" after="-">
                <arguments>
                    <argument name="grid_id" xsi:type="string">newsletter_subscriber_listing</argument>
                </arguments>
            </block>
        </referenceContainer>
    </body>
</page>
```

`Plugin/RemoveLegacyGridBlocks.php` also blanks the legacy
`Widget\Grid\Container` output when a NebulaGrid block is present, so a
`remove="true"` you cannot pin down still degrades to a blank container rather
than a double render.

Sub-views (for example `review/product/pending`) get their own handle
(`adminhtml_review_product_pending.xml`) plus JSON, and their massaction URLs
must carry the `ret` the controllers read (`getParam('ret', 'index')`) so they
redirect back to the right view.

## 5. Register new artifacts in the owning module's `di.xml`

Only when the page needs something not already registered.

- **Option source** for a select column or additional field. Wrap the vendor
  source (or write one) and bind the alias. A source used as both a column
  filter and a form or additional option must be bound in both
  `FilterOptionSourceRegistry` and `OptionSourceRegistry`. Example:
  `magento.review.status` maps to a `ReviewStatus` source wrapping
  `Magento\Review\Helper\Data::getReviewStatusesOptionArray()`.

  Bind admin grid/form aliases in the owning module's **`etc/adminhtml/di.xml`**,
  not global `etc/di.xml`. Area-scope di.xml **replaces** (does not merge) the
  `bindings` array argument on these registries, so an alias bound only in global
  `etc/di.xml` is invisible in the adminhtml area and resolution throws
  `Nebula filter option source alias "..." is not registered`. See the working
  examples in `NebulaTheme/etc/adminhtml/di.xml` (`nebula.widget.instance_type`,
  `nebula.store.view`, `magento.review.status`). Existing grids that pass an FQCN
  as `filterOptionsSource` sidestep the registry via the ObjectManager fallback,
  which is why this only bites the first alias-based admin filter.
- **Column renderer** for a cell the built-in types do not cover. Register in
  `RendererPool.columnRenderers` (see `NebulaGrid/etc/di.xml`). Prefer inline
  `type: badge` options or `snippet.status_badge` for simple status sets before
  writing a renderer.
- **Collection or DataProvider alias** from step 2.

## 6. Verify

Per `docs-repo:nebula-admin/modernization/index.md`, Verification section.

- `bin/magento setup:di:compile` clean (required after any di.xml edit).
- `bin/magento cache:flush`.
- Load the route and confirm the legacy container is blanked (no double grid).
- Exercise every axis: sort, each filter (select, date, range), global search,
  pager, and every massaction (confirm the POST field name from step 1 and any
  additional value actually submit).
- Confirm dark-mode reads correctly, and watch `var/log` for
  `Nebula CollectionProvider failed`.
- Run the NebulaGrid unit suite.

A headless session cannot drive the authenticated admin UI. It verifies with
PHPUnit, di:compile, and code review, then flags the page "needs user UI
verification" on the status board.
