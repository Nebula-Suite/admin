# Nebula Grid Definition

> Generated from `code/Nebula/Component/schemas/grid.schema.json` by `bin/magento nebula:generate:schema-docs`.
> Do not edit by hand — re-run the generator instead.

Declarative schema for a Nebula admin grid. Files live at view/adminhtml/grid/<id>.json and are deep-merged across modules by the definition resolver. A file MAY be a `base` (contains `id` + `columns` + `dataSource`) or an `overlay` (omits `id` and only contributes a subset of keys that are merged onto the base).

## Root object

| Property | Type | Required | Default | Description |
|---|---|---|---|---|
| `acl` | `string` | no | — | ACL resource. Magento ACL resource required to access the grid. Format: Vendor_Module::resource. Pattern: `^[A-Za-z0-9_]+::[A-Za-z0-9_:-]+$`. |
| `columns` | `object` of `column` | no | — | Columns. Map of column_id -> column definition. Render order is controlled by the numeric `position` on each column. |
| `context` | `object` | no | — | Evaluator context. Extra keys merged over the definition itself when `if`/`then`/`else` branches are evaluated (ConditionalBranchResolver::buildContext). Free-form. |
| `dataSource` | `dataSource` | no | — | Data source. Where the grid rows come from. |
| `editable` | `editable` | no | — | Inline editing. Enables inline row editing. Omit to leave the grid read-only. Columns opt in individually with their own `editable` key. |
| `id` | `string` | no | — | Grid identifier. Unique snake_case identifier. Base files MUST set this and it MUST match the file name (without .json). Overlay files MUST omit it. Pattern: `^[a-z][a-z0-9_]*$`. |
| `settings` | `gridSettings` | no | — | Grid settings. Pagination, default sort, toolbar and add-button configuration. |

## Definitions

### `addButton`

**Add button**

The grid's primary create action. In a base definition the label is required; an overlay may carry only the keys it changes — re-pointing `url` while inheriting the base's label is the common case.

| Property | Type | Required | Default | Description |
|---|---|---|---|---|
| `acl` | `string` | no | — | ACL resource. Optional Magento ACL resource gating the button. When omitted the button is shown to anyone authorized for the grid; when set, the button is hidden unless the admin is allowed this resource (e.g. Magento_Sales::create). Format: Vendor_Module::resource. Pattern: `^[A-Za-z0-9_]+::[A-Za-z0-9_:-]+$`. |
| `label` | `string` | no | — | Label. Visible button text. |
| `options` | `array` of `object` | no | — | Dropdown options. When set, the button renders as a split dropdown. Mutually exclusive with `url`. |
| `url` | `string` | no | — | Target URL. Admin route to navigate to on click. Mutually exclusive with `options`. |

### `addButtonComplete`

**Add button (in a base definition)**

*(no named properties)*

### `baseOrOverlay`

*(no named properties)*

### `column`

**Column**

A column definition. Every column needs either a built-in `type` or a `renderer` (a snippet reference). In a BASE definition every column needs `label` and `position`; in an overlay a column is a partial patch onto the base's column of the same id, so neither is required — see the root allOf.

| Property | Type | Required | Default | Description |
|---|---|---|---|---|
| `$remove` | const `true` | no | — | Remove flag. Overlay-only: removes this node from the merged definition (Merger honours `$remove` on any keyed object and on any list item with an id). |
| `actions` | `array` of `object` | no | — | Row actions. For type=actions: list of row-level links. |
| `editable` | `columnEditable` | no | — | — |
| `emptyText` | `string` | no | — | Fallback for a blank cell. Text rendered when the row's value for this column is null or an empty string, e.g. "Guest" for a visitor with no customer account. It is substituted into the row before the column renderer runs, so it is escaped and wrapped exactly like a real value. Keep it to text-like columns: a badge or date renderer would try to interpret it. |
| `filter` | *(union — see schema)* | no | — | Filter widget. Which filter widget to render under the header. `false` disables filtering. |
| `filterOptions` | `object` | no | — | Inline filter options. For filter=select: map of value -> label rendered as-is. |
| `filterOptionsSource` | `string` | no | — | Filter options source alias. For filter=select: alias registered in FilterOptionSourceRegistry (e.g. magento.store.system). The pattern below rejects a class name, so a hand-written definition must register an alias in etc/di.xml. The runtime resolver does accept a class name, but only as the fallback for definitions the UI Bridge generates, where no alias exists to point at. Pattern: `^[a-z][a-z0-9_]*(?:\.[a-z][a-z0-9_]*)*$`. |
| `filterSource` | `string` | no | — | Picker filter source alias. For filter=picker: alias registered in SelectionSourceRegistry (e.g. catalog_category). The filter becomes a search box served by nebula/selection/search rather than a list of options rendered into the page, which is what an option set that grows with the merchant's data needs. The source's own ACL guards the endpoint. Required whenever filter is picker. Pattern: `^[a-z][a-z0-9_]*$`. |
| `filter_index` | `string` | no | — | Filter DB expression. Fully-qualified expression the generic provider filters/searches on (e.g. `rt.status_id`) when a join/alias qualifier is needed. Overrides `index` for filtering and searching. |
| `format` | `string` | no | — | Date output format. For type=date: a PHP `date()` format string. Defaults to `M j, Y`. Set it where the column carries a time worth showing — a backup is identified by the minute it was taken, not the day. |
| `hiddenByDefault` | `boolean` | no | — | Hidden until shown. Start this column hidden, the equivalent of a ui_component column's <visible>false</visible>. The column is still declared, filterable and listed in the toolbar column picker; it is simply off screen the first time an admin opens the grid. Ignored once that admin has made their own choice, which localStorage keeps per grid. Has no effect on a column with hideable:false. |
| `hideBelow` | enum `"sm"`\|`"md"`\|`"lg"`\|`"xl"` | no | — | Responsive hide breakpoint. Hide this column (header, cell and filter) below the given Tailwind breakpoint, so lower-priority columns drop on narrow screens. Omit to always show. sm=640, md=768, lg=1024, xl=1280. |
| `hideable` | `boolean` | no | — | User-hideable. Whether this column appears in the toolbar column picker and can be hidden by the user (persisted per grid in localStorage). Defaults to true; set false to pin a column always visible. The trailing actions column is never hideable. |
| `href` | `string` | no | — | Link target. For type=link: the anchor target, with `{key}` placeholders interpolated from the row. A value that names an admin route is built through the URL builder, so it carries the secret key — a raw admin path would silently redirect to the dashboard. Anything already absolute, protocol-relative, root-relative or a bare `#` is passed through untouched. The cell renders no anchor at all when the value is empty. |
| `index` | `string` | no | — | DB field. DB field the generic provider filters/searches/sorts on when it differs from the column key (e.g. key `status` backed by `status_id`). Used as fallback for both filter_index and sortIndex. |
| `label` | `string` | no | — | Header label. Column header text. Empty string is allowed for the trailing actions column. |
| `options` | `object` | no | — | Badge options. For type=badge: map of cell value -> {label, class}. Convention: for simple static option sets (status, enabled/disabled, visibility) declare options inline here instead of using renderer: snippet.*. Dynamic option sets should use filterOptionsSource. |
| `position` | `integer` | no | — | Position. Integer controlling column order. Lower numbers render first. Use 999 for the trailing actions column. Min: 0. |
| `renderer` | `string` | no | — | Snippet renderer. Reference to a snippet that renders the cell, e.g. snippet.custom_renderer. For simple static option sets use type:badge with inline options instead. Mutually exclusive with `type`. Pattern: `^snippet\.[a-z][a-z0-9_]*$`. |
| `searchable` | `boolean` | no | — | Searchable. Whether the global search box includes this column. |
| `sortIndex` | `string` | no | — | Sort DB expression. DB expression the generic provider sorts on. Overrides `index` for ORDER BY. |
| `sortable` | `boolean` | no | — | Sortable. Whether the column header toggles sort on click. |
| `timezone` | `boolean` | no | — | Convert to the store timezone. For type=date. Default true: a stored datetime is UTC and is shown in `general/locale/timezone`, as every core grid does. Set false for a column stored as a datetime but meant as a calendar date (a coupon expiry held at midnight), where converting would show the day before. A value with no time of day is never converted regardless, so a plain `date` column needs no flag. |
| `type` | enum `"text"`\|`"select"`\|`"date"`\|`"price"`\|`"thumbnail"`\|`"badge"`\|`"boolean"`\|`"link"`\|`"html"`\|`"actions"` | no | — | Built-in column type. One of the built-in column renderers. Mutually exclusive with `renderer`. |

### `columnComplete`

**Column (in a base definition)**

A column in a standalone grid: the definition is the whole truth, so the header text and the render order have to be in it.

*(no named properties)*

### `columnEditable`

**Column inline-edit configuration**

`true` is shorthand for `{}`. Only text, boolean and select columns can be edited in v1; anything else stays read-only inside an editing row. Date is excluded on purpose (see D10: a posted date parsed against the admin locale's SHORT pattern stored the year 2169, and a wrong date is not falsy).

*(no named properties)*

### `dataSource`

**Grid data source**

A data provider alias plus optional provider-specific config.

| Property | Type | Required | Default | Description |
|---|---|---|---|---|
| `config` | `object` | no | — | Provider config. Free-form map forwarded to the provider. Well-known keys: collection, attributes, method, identifierParam, scope. |
| `provider` | `string` | yes | — | Data provider alias. Alias registered in DataProviderRegistry (e.g. catalog.product.grid). FQCNs are rejected — register an alias in your module's etc/di.xml. Pattern: `^[a-z][a-z0-9_]*(?:\.[a-z][a-z0-9_]*)*$`. |

### `editable`

**Inline editing configuration**

Where an inline row edit writes to. All three keys are required: without a repository there is nothing to save through, without an identifier field there is no row to load, and without an ACL resource the write would inherit the grid's read permission — which is not the same permission. Core separates them (Magento_Cms::block lists blocks, Magento_Cms::save changes them) and so does this.

| Property | Type | Required | Default | Description |
|---|---|---|---|---|
| `acl` | `string` | yes | — | Write ACL resource. Magento ACL resource required to SAVE a row. Deliberately not defaulted to the grid's read acl. Fails closed when absent. Pattern: `^[A-Za-z0-9_]+::[A-Za-z0-9_:-]+$`. |
| `extraFields` | `object` | no | — | Quick-edit fields that are not columns. Map of field key => form field definition, for fields the quick-edit drawer should show that the grid does not display as a column (a CMS block's content, a product's description). Same shape as a form field, so any of the 17 field types works. These are writable: they join the editable columns in the save whitelist. |
| `identifierField` | `string` | yes | — | Identifier column. The column holding the row's primary key. Never itself editable, whatever it declares. Pattern: `^[a-z][a-z0-9_]*$`. |
| `model` | `string` | no | — | Model FQCN. An AbstractModel, used with `resource` when the entity has no repository (search query, review rating, email template, sitemap, CMS variable). Mutually exclusive with `repository`. |
| `repository` | `string` | no | — | Repository FQCN or interface. Must expose getById() and save(), and getById() must return something with addData()/getData() (an AbstractModel). Repositories returning a Data\* object are not usable — those have no data bag to merge into. Use model + resource instead when there is no suitable repository. |
| `resource` | `string` | no | — | Resource model FQCN. The resource model that loads and saves `model`. Required alongside it. |

### `gridButton`

**Toolbar action button**

A grid-toolbar button that navigates to an admin route, optionally behind a confirmation dialog.

| Property | Type | Required | Default | Description |
|---|---|---|---|---|
| `acl` | `string` | no | — | ACL resource. Optional Magento ACL resource gating the button. When omitted the button is shown to anyone authorized for the grid; when set, the button is hidden unless the admin is allowed this resource. Format: Vendor_Module::resource. Pattern: `^[A-Za-z0-9_]+::[A-Za-z0-9_:-]+$`. |
| `confirm` | `string` | no | — | Confirm message. When set, a confirmation dialog with this message is shown before navigating. |
| `label` | `string` | yes | — | Label. Visible button text. |
| `url` | `string` | yes | — | Target URL. Admin route navigated to on click, resolved to a full key-bearing admin URL. |
| `variant` | enum `"primary"`\|`"secondary"`\|`"danger"` | no | — | Style variant. Visual style. Defaults to `secondary`. |

### `gridSettings`

**Grid settings**

| Property | Type | Required | Default | Description |
|---|---|---|---|---|
| `addButton` | `addButton` | no | — | Add button. Primary toolbar button. Either a single-URL button or a dropdown of options. |
| `buttons` | `array` of `gridButton` | no | — | Toolbar action buttons. Extra action buttons rendered in the grid toolbar (e.g. the cache-management Flush buttons). Each navigates to an admin route on click, with an optional confirmation dialog. Order follows the array. |
| `cardView` | `object` | no | — | Mobile card view. Controls the stacked card presentation shown on narrow screens. Below the breakpoint each row renders as a card; at and above it the (horizontally scrollable) table is kept. Tapping a card or row opens a drawer listing every column. |
| `defaultSort` | `object` | no | — | Default sort |
| `emptyState` | `object` | no | — | Empty-state copy. Overrides the "No records found / Try adjusting your search or filter criteria" panel shown when the grid has no rows. Set it where the default would mislead, i.e. where the grid can be legitimately empty for a reason the filters do not explain. |
| `massActionIdField` | `string` | no | — | Mass-action row id field. Row data key whose value each mass-action checkbox submits. Defaults to `id`. Set when the row identifier uses a different key (e.g. review_id, indexer_id). Pattern: `^[a-z][a-z0-9_]*$`. |
| `massActions` | *(union — see schema)* | no | — | Mass actions. Either false (disabled) or an array of mass-action descriptors. |
| `pageSize` | `integer` | no | — | Default page size. Number of rows rendered per page by default. Min: 1. |
| `pageSizes` | `array` of `integer` | no | — | Page size options. Values offered in the page-size picker. |
| `rowClick` | enum `"edit"`\|`"quickEdit"`\|`"none"` | no | — | What a row click does. `edit` opens the row's edit page (using `rowUrl`, or the row's own opening action when `rowUrl` is unset), `quickEdit` opens the quick-edit drawer, `none` makes the row inert. Unset opens the edit page. The drawer is opt-in: it used to be the default wherever a column happened to be editable, which made the same click mean two different things from one grid to the next. Inline cell editing is unaffected, because a click on an editable cell never reaches the row handler. A mode the grid cannot honour degrades to the next one down rather than rendering a click that does nothing. |
| `rowUrl` | `string`\|`boolean` | no | — | Whole-row link. Where a row click goes. Unset is the default and already borrows the row's own opening action, so most grids state nothing. Set an admin route path with `{{field}}` placeholders interpolated from the row, e.g. `sales/order_create/index/customer_id/{{entity_id}}`, when the destination is not the Edit action; `true` is that same default said out loud; `false` opts out of borrowing without making the row inert. Only a GET action, without a confirmation, whose controller action is `edit`, `view`, `new`, `index` or contains `detail` is borrowed — an action that acts rather than opens (a download, a mark-as-read) is skipped. Clicks on interactive cells (links, buttons, checkboxes) are left alone. |

### `massAction`

**Mass action**

| Property | Type | Required | Default | Description |
|---|---|---|---|---|
| `additional` | `array` of `object` | no | — | Additional fields. Extra parameters submitted alongside the selected ids (e.g. Reviews' Update Status needs a `status`). Rendered as inputs inside the confirmation modal and POSTed by their `name`. |
| `confirm` | `string` | no | — | Confirm message. If set, shown in a confirmation dialog before submission. |
| `developerOnly` | `boolean` | no | — | Developer mode only. When true, this mass action is only shown while Magento runs in developer mode (hidden in default and production). Use for risky operations such as cache Enable/Disable. Keep at least one action without this flag so a row selection still has an available action in restricted modes. |
| `field` | `string` | no | — | POST field name. Name of the POST array the selected ids submit under (rendered as `field[]`). Defaults to `ids`. Reviews uses `reviews`, Cache Management `cache_types`. For ui_component-derived grids whose vendor controller reads the selection through the UI MassAction Filter, use `selected` and set `namespace`. Pattern: `^[a-z][a-z0-9_]*$`. |
| `id` | `string` | yes | — | Action id. Unique id for the mass action. Pattern: `^[a-z][a-z0-9_]*$`. |
| `label` | `string` | yes | — | Label. Button label shown in the toolbar. |
| `namespace` | `string` | no | — | UI component namespace. For ui_component-derived grids only: the stock ui_component name (e.g. search_synonyms_grid). When set, the submit posts a `namespace` param so the vendor controller's Magento\Ui\Component\MassAction\Filter can resolve the data provider. Pair with field `selected`. Pattern: `^[a-z][a-z0-9_]*(?:\.[a-z][a-z0-9_]*)*$`. |
| `url` | `string` | yes | — | Submit URL. Admin route the selected ids POST to. |
