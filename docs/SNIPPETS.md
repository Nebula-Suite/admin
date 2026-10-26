# Nebula Snippets & JSON System

## Overview

Nebula replaces Magento's UI Components with a JSON-driven system rendered server-side by PHP/phtml. Alpine.js handles interactivity only. The system has three layers:

1. **JSON definitions** — describe what to render (fields, layout, conditions)
2. **Snippets** — reusable rendering components (JSON config + phtml template)
3. **Merger** — deep-merges JSON definitions across modules for extensibility

---

## JSON Definitions

### Location

Each module can provide definitions at:
```
view/adminhtml/grid/{id}.json    → grid definitions
view/adminhtml/form/{id}.json    → form definitions
view/adminhtml/snippet/{id}.json → snippet definitions
```

The `Loader` scans ALL modules (in module.xml sequence order) for files matching the same ID. Multiple modules can provide the same ID — they get deep-merged.

### Grid Definition

```json
{
  "id": "customer_group_listing",
  "acl": "Magento_Customer::group",
  "dataSource": {
    "provider": "Nebula\\Grid\\Model\\DataProvider\\CollectionProvider",
    "config": {
      "collection": "Magento\\Customer\\Model\\ResourceModel\\Group\\Collection",
      "method": "addTaxClass"
    }
  },
  "settings": {
    "pageSize": 20,
    "pageSizes": [10, 20, 50],
    "defaultSort": { "field": "customer_group_id", "direction": "asc" },
    "massActions": false
  },
  "columns": {
    "customer_group_id": {
      "label": "ID",
      "type": "text",
      "sortable": true,
      "filter": "range",
      "position": 10
    },
    "customer_group_code": {
      "label": "Group Name",
      "type": "text",
      "sortable": true,
      "filter": "text",
      "searchable": true,
      "position": 20
    },
    "is_active": {
      "label": "Status",
      "renderer": "snippet.status_badge",
      "sortable": true,
      "filter": "select",
      "filterOptions": { "1": "Enabled", "0": "Disabled" },
      "position": 30
    },
    "actions": {
      "label": "",
      "type": "actions",
      "actions": [
        { "label": "Edit", "url": "customer/group/edit/id/{{customer_group_id}}" }
      ],
      "position": 999
    }
  }
}
```

### Form Definition (SimpleForm)

```json
{
  "id": "customer_group_edit",
  "acl": "Magento_Customer::group",
  "dataSource": {
    "provider": "Nebula\\Form\\Model\\DataProvider\\CustomerGroupProvider",
    "config": { "identifierParam": "id" }
  },
  "settings": {
    "title": "Customer Group",
    "identifierField": "id",
    "saveUrl": "customer/group/save",
    "backUrl": "customer/group/index",
    "deleteUrl": "customer/group/delete"
  },
  "fieldsets": {
    "general": {
      "label": "General",
      "position": 10,
      "fields": {
        "code": { "label": "Group Name", "type": "text", "required": true },
        "tax_class": { "label": "Tax Class", "type": "select", "optionsSource": "magento.tax.class.customer" }
      }
    }
  }
}
```

### Form Definition (EavForm)

```json
{
  "id": "catalog_product_edit",
  "type": "eav",
  "entity": "catalog_product",
  "dataSource": {
    "provider": "Nebula\\Form\\Model\\DataProvider\\ProductFormProvider",
    "config": { "identifierParam": "id" }
  },
  "settings": {
    "title": "Product",
    "identifierField": "id",
    "saveUrl": "catalog/product/save",
    "backUrl": "catalog/product/index",
    "deleteUrl": "catalog/product/delete"
  },
  "layout": [
    {
      "type": "row",
      "children": [
        {
          "type": "column",
          "width": "1/2",
          "children": [
            { "type": "section", "label": "Product Details", "fields": ["name", "sku", "status"] }
          ]
        },
        {
          "type": "column",
          "width": "1/2",
          "condition": {"type_id": ["simple", "virtual"]},
          "children": [
            { "type": "section", "label": "Pricing", "fields": ["price"] }
          ]
        }
      ]
    }
  ],
  "excludeGroups": ["image-management", "autosettings"],
  "overrides": {
    "fields": {
      "description": { "type": "wysiwyg" },
      "weight": { "renderer": "snippet.weight_field" }
    }
  }
}
```

---

## Layout Nodes

The `layout` array defines how the form is structured visually. Each node has a `type`:

### `row`
Horizontal flex container. Children are rendered side-by-side.
```json
{ "type": "row", "children": [...] }
```

### `column`
Width-constrained container inside a row.
```json
{ "type": "column", "width": "1/2", "children": [...] }
```
Widths: `"1/2"`, `"1/3"`, `"2/3"`, `"1/4"`, `"3/4"`, or omit for `flex-1`.

### `section`
A card with header + content. Can render fields, groups, snippets, or mixed children.
```json
// Explicit fields
{ "type": "section", "label": "Details", "fields": ["name", "sku"] }

// EAV attribute group
{ "type": "section", "label": "Design", "groups": ["design", "schedule-design-update"] }

// Snippet renderer
{ "type": "section", "label": "Media", "renderer": "snippet.media_gallery" }

// Mixed children (fields + snippets in same card)
{
  "type": "section",
  "label": "Pricing",
  "children": [
    { "type": "fields", "fields": ["price", "cost"] },
    { "type": "snippet", "renderer": "snippet.special_price" }
  ]
}
```

### `tabs`
Tabbed container. Each child is a tab panel.
```json
{
  "type": "tabs",
  "children": [
    { "label": "SEO", "fields": ["url_key", "meta_title"] },
    { "label": "Related", "renderer": "snippet.related_products" },
    { "label": "Design", "groups": ["design"] }
  ]
}
```

---

## Conditions

Any layout node can have a `condition` that determines whether it renders. Conditions check entity field values.

```json
// Single value
{ "type": "section", "label": "Pricing", "condition": {"type_id": "simple"} }

// Multiple values (OR)
{ "type": "section", "label": "Pricing", "condition": {"type_id": ["simple", "virtual", "downloadable"]} }

// Multiple fields (AND)
{ "type": "section", "condition": {"type_id": "simple", "status": "1"} }
```

Conditions work on ANY node type — sections, columns, rows, tabs. If the condition fails, the entire node and its children are skipped.

### Product Type Example

```json
{
  "type": "row",
  "children": [
    {
      "type": "column", "width": "1/2",
      "children": [
        { "type": "section", "label": "Details", "fields": ["name", "sku"] }
      ]
    },
    {
      "type": "column", "width": "1/2",
      "condition": {"type_id": ["simple", "virtual"]},
      "children": [
        { "type": "section", "label": "Pricing", "fields": ["price"] }
      ]
    },
    {
      "type": "column", "width": "1/2",
      "condition": {"type_id": "configurable"},
      "children": [
        { "type": "section", "label": "Variations", "renderer": "snippet.configurable_options" }
      ]
    }
  ]
}
```

Result: simple products see Pricing, configurable products see Variations. Same row, same left column — only the right column changes.

---

## Snippets

Snippets are reusable rendering components. A snippet has two parts:

### 1. Snippet JSON (registration)
```json
// view/adminhtml/snippet/status_badge.json
{
  "id": "status_badge",
  "template": "Nebula_Component::snippet/status_badge.phtml",
  "type": "badge",
  "options": {
    "1": {"label": "Enabled", "class": "success"},
    "0": {"label": "Disabled", "class": "error"}
  }
}
```

### 2. Snippet Template (phtml)
The template receives data via `$block->getData()`:

**For grid columns:**
- `$block->getData('value')` — the cell value
- `$block->getData('item')` — the full row data
- `$block->getData('column')` — merged column config (snippet data + column overrides)
- `$block->getData('key')` — column key

**For form sections:**
- `$block->getData('entity')` — the loaded entity (product, category, etc.)
- `$block->getData('section')` — the section config from JSON
- `$block->getData('form_block')` — the parent Form/EavForm block

### Snippet Types

#### Data-only snippet (no template)
Used for grids — merges config into the column, rendered by built-in column types:
```json
{
  "id": "status_badge",
  "type": "badge",
  "options": { "1": {"label": "Enabled", "class": "success"} }
}
```
Usage: `"renderer": "snippet.status_badge"` → merges `type` and `options` into the column, then the `badge` renderer handles it.

#### Template snippet
Full phtml rendering — used for complex form sections:
```json
{
  "id": "media_gallery",
  "template": "Nebula_Form::eav/snippet/media_gallery.phtml"
}
```
Usage: `"renderer": "snippet.media_gallery"` → renders the phtml template with entity data.

#### Direct phtml (no snippet JSON)
For one-off custom rendering without a snippet registration:
```json
"renderer": "Vendor_Module::column/custom.phtml"
```
The `::` tells the system it's a direct template reference.

### Snippet Location Rules

- **Shared snippets** (used across grids and forms): `NebulaComponent/view/adminhtml/snippet/`
  - Examples: `status_badge`, `searchable_multiselect`, `visibility_badge`
- **Form-specific snippets**: `NebulaForm/view/adminhtml/snippet/`
  - Examples: `category_tree`, `media_gallery`, `tier_prices`, `stock_fields`
- **Module-specific snippets**: `YourModule/view/adminhtml/snippet/`
  - Examples: `configurable_options` in `NebulaConfigurable`

**Rule: Snippet JSON and its template should live in the same module.**

---

## Using Snippets in Grids

### Column renderer
```json
"columns": {
  "is_active": {
    "label": "Status",
    "renderer": "snippet.status_badge",
    "sortable": true
  }
}
```

### Auto searchable multiselect
Multiselect attributes with >10 options automatically render using the `searchable_multiselect` snippet — search input + chips. No configuration needed.

### Badge class map
Semantic class names map to Tailwind colors:
- `success` → green
- `error` → red
- `warning` → yellow
- `info` → blue
- `neutral` → gray

---

## Using Snippets in Forms

### Field override
Override how a specific EAV attribute renders:
```json
"overrides": {
  "fields": {
    "weight": { "renderer": "snippet.weight_field" },
    "description": { "type": "wysiwyg" }
  }
}
```

### Section renderer
Render an entire section with a snippet:
```json
{ "type": "section", "label": "Media", "renderer": "snippet.media_gallery" }
```

### Mixed section (fields + snippets)
Combine regular EAV fields with snippet renderers in one card:
```json
{
  "type": "section",
  "label": "Pricing",
  "children": [
    { "type": "fields", "fields": ["price", "cost"] },
    { "type": "snippet", "renderer": "snippet.special_price" },
    { "type": "snippet", "renderer": "snippet.tier_prices" }
  ]
}
```

---

## Merge System

### How it works

The `Loader` scans all modules for JSON files with the same ID. The `Merger` deep-merges them in module sequence order.

### Merge rules

| Scenario | Behavior |
|----------|----------|
| New key | Added |
| Existing key (associative) | Deep-merged recursively |
| Existing key (sequential array) | **Replaced entirely** |
| Scalar value | Overlay wins |
| `"$remove": true` | Key is deleted |

### What merges well

- `columns` (associative by column key) — add/override/remove columns
- `settings` (associative) — override settings
- `overrides.fields` (associative) — add field overrides
- `excludeGroups` — **replaced** (sequential array)
- `fieldsets` (associative) — add/override fieldsets

### What does NOT merge well

- `layout` — sequential array, gets **replaced**. Don't overlay layout from other modules.
- `children` in layout nodes — sequential, gets replaced

### Adding a column from another module

```json
// VendorModule/view/adminhtml/grid/customer_group_listing.json
{
  "columns": {
    "custom_column": {
      "label": "My Column",
      "type": "text",
      "position": 25
    },
    "description": { "$remove": true }
  }
}
```
This adds `custom_column` at position 25 and removes `description`. The base definition is untouched.

### Adding a field override from another module

```json
// VendorModule/view/adminhtml/form/catalog_product_edit.json
{
  "overrides": {
    "fields": {
      "my_attribute": { "renderer": "snippet.my_custom_renderer" }
    }
  }
}
```

---

## Column Filter Types

Grid columns support per-column filters:

| Filter | Renders | Behavior |
|--------|---------|----------|
| `"filter": "text"` | Text input | LIKE search |
| `"filter": "select"` | Dropdown | Exact match |
| `"filter": "range"` | From/To inputs | Between min and max |
| `"filter": "date"` | Date pickers | Date range |

Select filters need `filterOptions`:
```json
"status": {
  "filter": "select",
  "filterOptions": { "1": "Enabled", "2": "Disabled" }
}
```

Filters are submitted via a "Search" button or Enter key — no auto-submit.

---

## EAV Form Specifics

### Attribute auto-discovery
EavForm reads all attributes from the product's attribute set. Attributes explicitly listed in `layout.fields` render in their specified position. Remaining visible attributes appear in auto-generated tabs at the bottom.

### `excludeGroups`
Groups whose attributes are fully handled by the layout:
```json
"excludeGroups": ["image-management", "advanced-pricing", "autosettings"]
```

### `apply_to` filtering
Attributes with `apply_to` (e.g., `weight` applies to `simple,virtual,configurable` but not `grouped`) are automatically hidden for non-applicable product types. This works for both explicit fields and snippet renderers.

### Field type mapping
EAV `frontend_input` maps to form field types automatically:

| frontend_input | Renders as |
|---------------|------------|
| text | Text input |
| textarea | Textarea |
| select | Dropdown |
| multiselect | Searchable multiselect (>10 options) or plain multiselect |
| boolean | Toggle switch |
| date/datetime | Date picker |
| price | Number input (step 0.01) |
| weight | Weight snippet (toggle + input + unit) |
| gallery | Skipped (handled by media_gallery snippet) |

---

## Built-in Snippets

### Shared (NebulaComponent)
| Snippet | Purpose |
|---------|---------|
| `status_badge` | Enabled/Disabled badge with semantic colors |
| `visibility_badge` | Product visibility badge |
| `searchable_multiselect` | Search + chips for large option lists |
| `searchable_select` | Single-select with more than 12 options: chosen value with Change and Clear, Change opens a searchable side panel; title main, `(identifier)` muted |

### Form (NebulaForm)
| Snippet | Purpose |
|---------|---------|
| `category_tree` | Searchable category selector with chips |
| `media_gallery` | Image upload, drag handle, roles, alt text |
| `special_price` | Toggle + price + date range in one row |
| `tier_prices` | Dynamic rows table for tier pricing |
| `stock_fields` | Qty + Stock Status + Advanced Inventory accordion |
| `weight_field` | Has weight toggle + number input + unit |
| `website_checkboxes` | Website assignment checkboxes |
| `seo_preview` | Live Google search result preview |

### Module-specific (NebulaConfigurable)
| Snippet | Purpose |
|---------|---------|
| `configurable_options` | Read-only variations table |

---

## Creating a Custom Snippet

### 1. Create the snippet JSON
```
YourModule/view/adminhtml/snippet/my_widget.json
```
```json
{
  "id": "my_widget",
  "template": "Your_Module::snippet/my_widget.phtml"
}
```

### 2. Create the template
```
YourModule/view/adminhtml/templates/snippet/my_widget.phtml
```
```php
<?php
$entity = $block->getData('entity');
$formBlock = $block->getData('form_block');
// Render your custom UI
?>
<div x-data="{ ... }">
    <!-- Your Alpine + Tailwind UI -->
</div>
```

### 3. Use it
In a form JSON:
```json
{ "type": "section", "label": "My Widget", "renderer": "snippet.my_widget" }
```
Or as a field override:
```json
"overrides": { "fields": { "my_field": { "renderer": "snippet.my_widget" } } }
```
Or in a grid column:
```json
"columns": { "my_col": { "renderer": "snippet.my_widget" } }
```

No PHP class registration, no DI config, no XML. Just JSON + phtml.
