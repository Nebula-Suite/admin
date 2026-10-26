# Nebula Developer Guide

Nebula is a JSON-driven admin UI framework for Magento 2 that replaces KnockoutJS grids, forms, and XML definitions with server-rendered HTML powered by Alpine.js and Tailwind CSS.

---

## Table of Contents

1. [Creating a New Grid](#1-creating-a-new-grid)
2. [Creating a New Form](#2-creating-a-new-form)
3. [Creating a New EavForm](#3-creating-a-new-eavform)
4. [Extending an Existing Grid or Form](#4-extending-an-existing-grid-or-form)
5. [JSON Schema Reference](#5-json-schema-reference)
6. [CLI Commands](#6-cli-commands)
7. [JavaScript Libraries](#7-javascript-libraries)
8. [Common Patterns](#8-common-patterns)
9. [Troubleshooting](#9-troubleshooting)

---

## 1. Creating a New Grid

**Files needed: 2** (JSON definition + layout XML)

### Step 1: Grid JSON

Create `view/adminhtml/grid/my_entity_listing.json`:

```json
{
  "id": "my_entity_listing",
  "acl": "Vendor_Module::my_entity",
  "dataSource": {
    "provider": "Nebula\\Grid\\Model\\DataProvider\\CollectionProvider",
    "config": {
      "collection": "Vendor\\Module\\Model\\ResourceModel\\MyEntity\\Collection"
    }
  },
  "settings": {
    "pageSize": 20,
    "pageSizes": [10, 20, 50],
    "defaultSort": { "field": "entity_id", "direction": "desc" },
    "massActions": false,
    "addButton": { "label": "Add New", "url": "vendor_module/myentity/new" }
  },
  "columns": {
    "entity_id": {
      "label": "ID",
      "type": "text",
      "sortable": true,
      "filter": "range",
      "position": 10
    },
    "name": {
      "label": "Name",
      "type": "text",
      "sortable": true,
      "filter": "text",
      "searchable": true,
      "position": 20
    },
    "is_active": {
      "label": "Status",
      "type": "badge",
      "options": {
        "1": { "label": "Enabled", "class": "success" },
        "0": { "label": "Disabled", "class": "error" }
      },
      "sortable": true,
      "filter": "select",
      "filterOptions": { "1": "Enabled", "0": "Disabled" },
      "position": 30
    },
    "created_at": {
      "label": "Created",
      "type": "date",
      "sortable": true,
      "filter": "date",
      "position": 40
    },
    "actions": {
      "label": "",
      "type": "actions",
      "actions": [
        { "label": "Edit", "url": "vendor_module/myentity/edit/id/{{entity_id}}" }
      ],
      "position": 999
    }
  }
}
```

### Step 2: Layout XML

Create `view/adminhtml/layout/vendor_module_myentity_index.xml`:

```xml
<?xml version="1.0"?>
<page xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
      xsi:noNamespaceSchemaLocation="urn:magento:framework:View/Layout/etc/page_configuration.xsd">
    <body>
        <referenceContainer name="content">
            <block class="Nebula\Grid\Block\Grid"
                   name="nebula.my_entity_listing">
                <arguments>
                    <argument name="grid_id" xsi:type="string">my_entity_listing</argument>
                </arguments>
            </block>
        </referenceContainer>
    </body>
</page>
```

If replacing a legacy grid, also add:
```xml
<referenceBlock name="legacy_grid_block_name" remove="true"/>
```

---

## 2. Creating a New Form

**Files needed: 2-3** (JSON definition + layout XML + optional custom DataProvider)

### Step 1: Form JSON

Create `view/adminhtml/form/my_entity_edit.json`:

```json
{
  "id": "my_entity_edit",
  "acl": "Vendor_Module::my_entity",
  "dataSource": {
    "provider": "Vendor\\Module\\Model\\DataProvider\\MyEntityFormProvider",
    "config": { "identifierParam": "id" }
  },
  "settings": {
    "title": "My Entity",
    "identifierField": "entity_id",
    "backUrl": "vendor_module/myentity/index",
    "deleteUrl": "vendor_module/myentity/delete",
    "saveUrl": "vendor_module/myentity/save",
    "layout": "two-column"
  },
  "fieldsets": {
    "general": {
      "label": "General Information",
      "position": 10,
      "open": true,
      "column": "left",
      "fields": {
        "name": {
          "label": "Name",
          "type": "text",
          "required": true,
          "position": 10
        },
        "is_active": {
          "label": "Enabled",
          "type": "toggle",
          "position": 20
        }
      }
    }
  }
}
```

### Step 2: Layout XML

Create `view/adminhtml/layout/vendor_module_myentity_edit.xml`:

```xml
<?xml version="1.0"?>
<page xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
      xsi:noNamespaceSchemaLocation="urn:magento:framework:View/Layout/etc/page_configuration.xsd">
    <body>
        <referenceContainer name="content">
            <block class="Nebula\Form\Block\Form"
                   name="nebula.my_entity_edit">
                <arguments>
                    <argument name="form_id" xsi:type="string">my_entity_edit</argument>
                </arguments>
            </block>
        </referenceContainer>
    </body>
</page>
```

### Step 3 (Optional): Custom DataProvider

Implement `Nebula\Component\Api\V1\DataProviderInterface`:

```php
<?php

declare(strict_types=1);

namespace Vendor\Module\Model\DataProvider;

use Nebula\Component\Api\V1\DataProviderInterface;

class MyEntityFormProvider implements DataProviderInterface
{
    public function getData(array $config, array $params = []): array
    {
        return [
            'items' => [['entity_id' => 1, 'name' => 'Test']],
            'totalCount' => 1,
        ];
    }
}
```

---

## 3. Creating a New EavForm

EavForm is for EAV entities (products, categories). Field types and options are auto-derived from attribute metadata. Use `Nebula\Form\Block\EavForm` instead of `Form`.

Key differences from SimpleForm:

| Feature | SimpleForm | EavForm |
|---------|-----------|---------|
| Block class | `Nebula\Form\Block\Form` | `Nebula\Form\Block\EavForm` |
| Field definition | Explicit in JSON | Auto from EAV attributes |
| Structure | `fieldsets` object | `layout` array (tree) |
| Field prefix | None | Optional (`product[name]`) |
| Remaining attrs | N/A | Auto-rendered in tabs |

### Layout Tree

```json
{
  "layout": [
    {
      "type": "row",
      "children": [
        {
          "type": "column",
          "width": "1/2",
          "children": [
            { "type": "section", "label": "General", "fields": ["name", "sku", "status"] }
          ]
        },
        {
          "type": "column",
          "width": "1/2",
          "condition": {"type_id": ["simple", "virtual"]},
          "children": [
            { "type": "section", "label": "Pricing", "fields": ["price", "cost"] }
          ]
        }
      ]
    },
    {
      "type": "tabs",
      "children": [
        {
          "label": "SEO",
          "children": [
            { "type": "section", "label": "URL & Title", "fields": ["url_key", "meta_title"] }
          ]
        }
      ]
    }
  ]
}
```

### Node Types

| Type | Description | Key Properties |
|------|-------------|----------------|
| `row` | Horizontal flex container | `children` |
| `column` | Vertical container | `width` (`1/2`, `1/3`, `2/3`, `1/4`, `3/4`), `children`, `condition` |
| `section` | Card with optional label | `label`, `fields`, `children`, `renderer`, `groups`, `condition` |
| `tabs` | Tabbed container | `children` (each child has `label`) |
| `fields` | Inline field list (inside section children) | `fields` (attribute code array) |
| `snippet` | Inline snippet (inside section children) | `renderer` |

### Conditions

Server-side visibility control based on entity data:

```json
{ "condition": {"type_id": "configurable"} }
{ "condition": {"type_id": ["simple", "virtual", "downloadable"]} }
```

### Field Overrides

```json
"overrides": {
  "fields": {
    "description": { "type": "wysiwyg" },
    "weight": { "renderer": "snippet.weight_field" },
    "news_to_date": { "$remove": true }
  }
}
```

---

## 4. Extending an Existing Grid or Form

**Files needed: 1** (JSON overlay in your module)

Any module can overlay existing definitions by placing a JSON file with the same type and ID in its `view/adminhtml/` directory. The Merger deep-merges all definitions in module load order.

### Add a column to an existing grid

Create `view/adminhtml/grid/product_listing.json`:

```json
{
  "id": "product_listing",
  "columns": {
    "my_custom_field": {
      "label": "My Field",
      "type": "text",
      "sortable": true,
      "position": 75
    }
  }
}
```

### Add a field to an existing form

Create `view/adminhtml/form/cms_page_edit.json`:

```json
{
  "id": "cms_page_edit",
  "fieldsets": {
    "general": {
      "fields": {
        "my_field": { "label": "Custom", "type": "text", "position": 25 }
      }
    }
  }
}
```

### Remove a column or field

```json
{
  "id": "product_attribute_edit",
  "fieldsets": {
    "properties": {
      "fields": {
        "is_unique": { "$remove": true }
      }
    }
  }
}
```

### Override a snippet template

Create `view/adminhtml/snippet/status_badge.json` in your module (must load after the original via `<sequence>` in `module.xml`):

```json
{
  "id": "status_badge",
  "template": "Vendor_Module::snippet/my_custom_status_badge.phtml"
}
```

---

## 5. JSON Schema Reference

### Grid Column Properties

| Key | Type | Description |
|-----|------|-------------|
| `label` | string | Column header text |
| `type` | string | Column type: `text`, `badge`, `boolean`, `actions`, `thumbnail`, `price`, `date`, `link`, `html` |
| `renderer` | string | Snippet (`snippet.{id}`) or phtml path -- checked FIRST, `type` is fallback |
| `sortable` | bool | Enable column sorting |
| `filter` | string\|false | `"text"`, `"select"`, `"range"`, `"date"`, or `false` |
| `filterOptions` | object | Static key-value pairs for select filter |
| `filterOptionsSource` | string | FQCN of `\Magento\Framework\Data\OptionSourceInterface` for dynamic options |
| `searchable` | bool | Include in global keyword search |
| `position` | int | Column order |
| `actions` | array | For `actions` type: `[{label, url}]` with `{{field}}` placeholders |
| `options` | object | For `badge` type: `{"value": {"label": "Text", "class": "success"}}` |

### Badge Classes

| Class | Color |
|-------|-------|
| `"success"` | Green |
| `"error"` | Red |
| `"warning"` | Yellow |
| `"info"` | Blue |
| `"neutral"` | Gray |

### Grid Settings

| Key | Type | Description |
|-----|------|-------------|
| `pageSize` | int | Default page size |
| `pageSizes` | int[] | Available page size options |
| `defaultSort.field` | string | Default sort column |
| `defaultSort.direction` | string | `asc` or `desc` |
| `massActions` | bool | Enable row checkboxes |
| `addButton.label` | string | Button text |
| `addButton.url` | string | Button URL |
| `addButton.options` | array | Split button dropdown: `[{label, url}]` |

### Form Field Properties (SimpleForm)

| Key | Type | Description |
|-----|------|-------------|
| `label` | string | Field label |
| `type` | string | `text`, `textarea`, `wysiwyg`, `select`, `multiselect`, `toggle`, `checkbox`, `number`, `date`, `color`, `image`, `file`, `password`, `hidden`, `email` |
| `required` | bool | Mark as required |
| `position` | int | Sort order within fieldset |
| `options` | array | Static options: `[{value, label}]` |
| `optionsSource` | string | FQCN of option source class |
| `optionsMethod` | string | Method name on source (default: `toOptionArray`) |
| `disabled` | bool | Disable field |
| `disableOnEdit` | bool | Disable on edit only |
| `readonly` | bool | Read-only |
| `placeholder` | string | Placeholder text |
| `note` | string | Help text below field |
| `default` | mixed | Default value for new entities |
| `colspan` | int | Span multiple columns in multi-column fieldsets |
| `validation` | object | `{min, max}` for number fields |
| `step` | string | Step value for number inputs |
| `rows` | int | Textarea row count |

### Form Fieldset Properties

| Key | Type | Description |
|-----|------|-------------|
| `label` | string | Fieldset heading |
| `position` | int | Sort order |
| `open` | bool | Start expanded (default: true) |
| `column` | string | `left`, `right`, `third`, `full` (two-column layout) |
| `columns` | int | Number of field columns within fieldset |
| `renderer` | string | Snippet to render instead of/with fields |
| `fields` | object | Field definitions |

### Form Settings

| Key | Type | Description |
|-----|------|-------------|
| `title` | string | Page title |
| `identifierField` | string | Primary key column name |
| `backUrl` | string | Back button route |
| `deleteUrl` | string | Delete button route (omit to hide) |
| `saveUrl` | string | Form action URL. On an EavForm, `catalog/product/save` also gives its selects core's product form rule: exactly their source's rows, starting at the stored value, the default, Use config, or the first option |
| `layout` | string | `single` or `two-column` |
| `fieldPrefix` | string | EavForm only: wraps field names (e.g., `product`) |

### Renderer vs Type Precedence

When both `renderer` and `type` are set on a column or field, the `renderer` is checked first. If a matching snippet or phtml path is found, it handles the rendering. The `type` serves as a fallback for built-in rendering.

---

## 6. CLI Commands

### `nebula:generate:grid`

Scaffolds a new grid definition (JSON + layout XML).

```bash
bin/magento nebula:generate:grid
```

### `nebula:generate:form`

Scaffolds a new form definition (JSON + layout XML).

```bash
bin/magento nebula:generate:form
```

### `nebula:lint`

Validates Nebula JSON definition files for syntax errors and schema violations.

```bash
bin/magento nebula:lint
```

---

## 7. JavaScript Libraries

### nebula-validate.js

Declarative form validation via `data-validate` attributes:

```html
<input type="text" name="price" data-validate="required|number|min:0.01" data-validate-label="Price">
```

**Rules:** `required`, `number`, `min:X`, `max:X`, `minLength:X`, `maxLength:X`, `email`, `pattern:regex`

**API:**
```javascript
Nebula.validateForm(formElement);       // Returns true/false, shows errors
Nebula.validateField(inputElement);     // Validate single field
Nebula.setFieldError(input, 'msg');     // Manual error
Nebula.clearFieldError(input);          // Clear error
Nebula.registerValidator(function(form) { return []; }); // Custom validator
```

### nebula-toast.js

Converts Magento flash messages to slide-down toasts. Manual usage:

```javascript
window.nebulaToast('success', 'Item saved!');
window.nebulaToast('error', 'Save failed.');
window.nebulaToast('warning', 'Cannot undo.');
window.nebulaToast('notice', 'Update available.');
```

Features: auto-dismiss (5s), timer bar, pause on hover, stacking.

### Alpine Component Pattern

Use the IIFE pattern in snippet templates to prevent duplicate registration:

```javascript
(function() {
    if (window._myComponentRegistered) return;
    window._myComponentRegistered = true;
    var register = function() {
        Alpine.data('myComponent', function(config) { return { /* ... */ }; });
    };
    if (window.Alpine) { register(); }
    else { document.addEventListener('alpine:init', register); }
})();
```

---

## 8. Common Patterns

### Snippets

Reusable UI components: JSON definition (`view/adminhtml/snippet/{id}.json`) + phtml template. Referenced as `"renderer": "snippet.{id}"` in grid columns or form sections.

**Grid snippet context:**
```php
$value  = $block->getData('value');   // Column value
$item   = $block->getData('item');    // Full row data
$column = $block->getData('column');  // Column config
```

**Form snippet context:**
```php
$entityData = $block->getData('entity_data');
$formBlock  = $block->getData('form_block');
$entity     = $block->getData('entity');  // EavForm only
```

### What a row click does, and how to change it

A click on a grid row opens the record. That is the default and no definition
states it: the grid borrows the URL from its own opening row action, so the route
is written once, in the actions column, instead of twice.

Only an action that OPENS something is borrowed. It must be a `GET`, must not
carry a `confirm`, and its controller action must be `edit`, `view`, `new`,
`index`, or contain `detail`. An action that ACTS — a download, a mark-as-read —
is skipped even though it is a harmless-looking GET, because a row click is
accidental often enough that it must never do anything but navigate. A grid with
no borrowable action has an inert row, which is why the report screens and the
cache and index management screens do not respond to a click.

Three settings change it, all under `settings`:

```json
{
  "settings": {
    "rowClick": "none"
  }
}
```

| Want | State |
|---|---|
| The record opens on click (**default**) | nothing |
| The row is inert | `"rowClick": "none"` |
| The quick-edit drawer opens instead | `"rowClick": "quickEdit"` — needs `editable` |
| A different destination | `"rowUrl": "sales/order/view/order_id/{{entity_id}}"` |
| The edit page even on an inline-editable grid | `"rowClick": "edit"` |

`rowUrl` interpolates `{{field}}` from the row. `"rowUrl": false` stops the grid
borrowing an action without making the row inert, for a grid that will supply its
own destination another way.

A mode the grid cannot honour degrades rather than rendering a dead click:
`quickEdit` on a grid with no `editable` block becomes `edit`, and `edit` with
nothing to open becomes `none`. `bin/magento nebula:lint` validates the value
against the schema but does not check that the grid can honour it, so a mode that
degrades does so silently.

**To change one grid for a merchant**, overlay it from your own module — the same
overlay mechanism as section 4, and one key is enough:

```json
{
  "settings": {
    "rowClick": "none"
  }
}
```

at `view/adminhtml/grid/sales_order_grid.json` in your module. Do not edit
Nebula's definition files; an overlay survives an update and an edit does not.

### Universal Grid\Container Removal

`Nebula\Grid\Plugin\RemoveLegacyGridBlocks` intercepts `Grid\Container::toHtml()`. If a Nebula Grid block exists on the same page, the legacy grid returns empty string.

### NebulaUiRemoval

Two plugins disable Magento's UI Component system globally:
- `DisableUiComponentReader` -- prevents `<uiComponent>` XML from being interpreted
- `DisableUiComponentGenerator` -- prevents UI Component JS/HTML generation

---

## 9. Troubleshooting

### Double rendering (two grids/forms on same page)

The legacy block was not removed. Check `NebulaUiRemoval` is enabled, remove legacy blocks in layout XML, or create controller plugins for programmatically-added blocks.

### Fields not saving

Check in order: `identifierField` matches controller's expected POST key, `identifierParam` matches URL parameter, `fieldPrefix` matches controller expectations, disabled fields are not submitted.

### Alpine component not found

Use the IIFE registration pattern. Ensure `<script>` appears before `x-data`. Handle both `window.Alpine` (already loaded) and `alpine:init` (not yet loaded).

### Snippet template not found

Verify JSON exists at `view/adminhtml/snippet/{id}.json`, template path is correct, cache is cleared, and module load order is correct for overrides.

### Grid filters not working

Match filter type to data type: `"text"` for strings, `"select"` for enums (requires `filterOptions` or `filterOptionsSource`), `"range"` for numbers, `"date"` for dates.

---

## Form Models (Alpine.js Data Layer)

Nebula separates form data management from templates. Instead of scattering hidden `<input>` elements throughout phtml templates, each field and section registers a **model** with a central Alpine.js store. On form submit, the store serializes all models into hidden inputs automatically.

### Why the Model Layer Exists

Traditional Magento forms embed hidden inputs directly in templates. This creates tight coupling between the template HTML and the data contract expected by the save controller. When complex sections (bundle options, custom options, configurable variations) need to serialize nested arrays of data, the templates become littered with hidden inputs and JavaScript that manually manages them.

The model layer inverts this: templates are purely visual. Data ownership lives in Alpine.js components that implement a `serialize()` contract. The form submit flow collects all data at once.

### The Central Registry: `Alpine.store('nebulaModels')`

Defined in `nebula-models.js`, this Alpine store acts as a registry for all form models:

```javascript
Alpine.store('nebulaModels', {
    _models: {},          // Registered models keyed by name
    register(name, model) // Add a model
    unregister(name)      // Remove a model
    get(name)             // Retrieve a model by name
    validateAll()         // Run validate() on all models, returns false if any fail
    serializeAll(form)    // Serialize all models into hidden inputs inside the form element
    debug()               // Returns all serialized data as a plain object (for console inspection)
});
```

### How Field Models Auto-Register

Every built-in field type (`text`, `select`, `toggle`, `multiselect`, `number`, etc.) is registered as an Alpine component named `nebulaField_{type}`. When you use one in a template:

```html
<div x-data="nebulaField_text({fieldName: 'product[name]', value: 'Widget'})">
    <input type="text" x-model="value">
</div>
```

The component's `init()` method fires automatically (Alpine lifecycle) and registers itself with the store under the key `field:product[name]`:

```javascript
init() {
    if (this.fieldName) {
        this._modelKey = 'field:' + this.fieldName;
        Alpine.store('nebulaModels').register(this._modelKey, this);
    }
}
```

The template has **zero hidden inputs**. The model owns the data.

### How Section Models Auto-Register

Complex form sections (bundle options, custom options) register as **section models** using the `section:` prefix:

```javascript
Alpine.data('nebulaCustomOptions', function(config) {
    return {
        init() {
            Alpine.store('nebulaModels').register('section:customOptions', this);
        },
        destroy() {
            Alpine.store('nebulaModels').unregister('section:customOptions');
        },
        serialize() {
            // Returns [{name, value}, ...] pairs for all custom options
        }
    };
});
```

Built-in section models:

| Section Model | Module | Registry Key |
|--------------|--------|-------------|
| Custom Options | `Nebula_Catalog` | `section:customOptions` |
| Bundle Options | `Nebula_ProductBundle` | `section:bundleOptions` |

### The `serialize()` Contract

Every model must implement `serialize()`. It returns an array of `{name, value}` pairs — the same shape as form field submissions:

```javascript
serialize() {
    return [
        { name: 'product[name]', value: 'Widget' }
    ];
}
```

**Examples by field type:**

| Field Type | Example Output |
|-----------|---------------|
| `text` | `[{name: 'product[name]', value: 'Widget'}]` |
| `select` | `[{name: 'product[status]', value: '1'}]` |
| `toggle` / `checkbox` | `[{name: 'product[is_active]', value: '1'}]` (serializes `true`→`'1'`, `false`→`'0'`) |
| `multiselect` | `[{name: 'product[websites][]', value: '1'}, {name: 'product[websites][]', value: '2'}]` |
| `number` | `[{name: 'product[price]', value: '29.99'}]` |
| `hidden` | `[{name: 'product[entity_id]', value: '42'}]` |
| Disabled field | `[]` (disabled fields return empty array) |

**Section serialize example (bundle options):**

```javascript
serialize() {
    var pairs = [];
    pairs.push({ name: 'affect_bundle_product_selections', value: '1' });

    this.options.forEach(function(option, oi) {
        var prefix = 'bundle_options[bundle_options][' + oi + ']';
        pairs.push({ name: prefix + '[title]', value: option.title });
        pairs.push({ name: prefix + '[type]', value: option.type });
        pairs.push({ name: prefix + '[required]', value: option.required ? '1' : '0' });
        // ... selections nested within each option
    });

    return pairs;
}
```

### The `validate()` Contract

Models can optionally implement `validate()`. It must return `true` if valid, `false` otherwise. The base field implementation uses `nebulaValidate()` internally:

```javascript
validate() {
    this.error = nebulaValidate(this.value, config.validation ?? {});
    return this.error === null;
}
```

When `validateAll()` runs, it iterates every registered model and calls `validate()` if it exists. If any model returns `false`, the form submit is blocked.

### The `destroy()` Cleanup

When an Alpine component is removed from the DOM, its `destroy()` method unregisters the model from the store:

```javascript
destroy() {
    if (this._modelKey) {
        Alpine.store('nebulaModels').unregister(this._modelKey);
    }
}
```

This prevents stale models from serializing data for fields that no longer exist (e.g., after a condition hides a section).

### How `serializeAll(form)` Works

Called during form submit, `serializeAll()`:

1. Removes all previously injected `[data-nebula-model]` inputs (prevents duplicates on re-submit)
2. Iterates every registered model
3. Calls `serialize()` on each
4. Creates a `<input type="hidden">` for each `{name, value}` pair
5. Appends them to the form element with a `data-nebula-model` attribute for tracking

```javascript
serializeAll(form) {
    form.querySelectorAll('[data-nebula-model]').forEach(el => el.remove());

    for (const [name, model] of Object.entries(this._models)) {
        if (typeof model.serialize !== 'function') continue;
        const pairs = model.serialize();
        for (const pair of pairs) {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = pair.name;
            input.value = String(pair.value ?? '');
            input.setAttribute('data-nebula-model', name);
            form.appendChild(input);
        }
    }
}
```

### Form Submit Flow

The complete form submit flow in `nebulaForm.saveWithBack()`:

```
User clicks Save
    │
    ▼
nebulaForm.saveWithBack(form, back)
    │
    ├── 1. Alpine.store('nebulaModels').validateAll()
    │       → Calls validate() on every registered model
    │       → If any returns false → STOP, show errors
    │
    ├── 2. Nebula.validateForm(form)
    │       → Legacy DOM-based validation (data-validate attributes)
    │       → If fails → STOP, show errors
    │
    ├── 3. Nebula.showSaveLoader()
    │       → Fullscreen overlay with spinner
    │
    ├── 4. Alpine.store('nebulaModels').serializeAll(form)
    │       → Injects hidden inputs for all model data
    │
    ├── 5. Set back input (for "Save and Continue" vs "Save")
    │
    └── 6. form.submit()
            → Standard HTML form submission with all serialized data
```

### Key Config Properties

When constructing a field component, these config properties control behavior:

| Property | Type | Description |
|----------|------|-------------|
| `fieldName` | `string` | The form field name (e.g., `'product[name]'`). Used as the registry key and the `name` attribute on serialized inputs. |
| `fieldType` | `string` | The field type identifier (e.g., `'text'`, `'select'`). Informational. |
| `value` | `mixed` | The current field value. Bound via `x-model` in templates. |
| `default` | `mixed` | Fallback value if `value` is not provided. |
| `disabled` | `boolean` | If `true`, `serialize()` returns `[]` (field is excluded from submission). |
| `required` | `boolean` | Passed to validation rules. |
| `validation` | `object` | Validation rules: `{required, min, max, minLength, maxLength, email, pattern}`. |
| `options` | `array` | For `select`/`multiselect`: `[{value, label}]` pairs. |

### Built-in Field Models

All registered via `Alpine.data('nebulaField_{type}')`:

| Type | Component Name | Serialize Behavior |
|------|---------------|-------------------|
| `text` | `nebulaField_text` | `[{name, value}]` |
| `textarea` | `nebulaField_textarea` | `[{name, value}]` |
| `select` | `nebulaField_select` | `[{name, value}]` |
| `multiselect` | `nebulaField_multiselect` | One pair per selected value with `name[]` |
| `toggle` | `nebulaField_toggle` | `value ? '1' : '0'` |
| `checkbox` | `nebulaField_checkbox` | `value ? '1' : '0'` |
| `number` | `nebulaField_number` | `[{name, value}]` |
| `hidden` | `nebulaField_hidden` | `[{name, value}]` |
| `date` | `nebulaField_date` | `[{name, value}]` |
| `color` | `nebulaField_color` | `[{name, value}]` |
| `password` | `nebulaField_password` | `[{name, value}]` |

### Creating a Custom Field Model

To add a custom field type (e.g., a color swatch picker):

```javascript
(function() {
    if (window._nebulaSwatchFieldRegistered) return;
    window._nebulaSwatchFieldRegistered = true;

    var register = function() {
        Alpine.data('nebulaField_swatch', function(config) {
            return {
                value: config.value ?? '',
                fieldName: config.fieldName ?? '',
                disabled: config.disabled ?? false,
                swatches: config.swatches ?? [],
                _modelKey: null,

                init() {
                    if (this.fieldName) {
                        this._modelKey = 'field:' + this.fieldName;
                        Alpine.store('nebulaModels').register(this._modelKey, this);
                    }
                },

                destroy() {
                    if (this._modelKey) {
                        Alpine.store('nebulaModels').unregister(this._modelKey);
                    }
                },

                serialize() {
                    if (!this.fieldName || this.disabled) return [];
                    return [{ name: this.fieldName, value: this.value }];
                },

                validate() {
                    // Custom validation logic
                    return this.value !== '';
                },

                selectSwatch(color) {
                    this.value = color;
                }
            };
        });
    };

    if (window.Alpine) { register(); }
    else { document.addEventListener('alpine:init', register); }
})();
```

Use in a template:
```html
<div x-data="nebulaField_swatch({fieldName: 'product[color]', value: '#ff0000', swatches: ['#ff0000','#00ff00','#0000ff']})">
    <template x-for="color in swatches">
        <button :style="'background:'+color"
                :class="value === color ? 'ring-2 ring-nebula-500' : ''"
                @click="selectSwatch(color)">
        </button>
    </template>
</div>
```

No hidden inputs needed in the template. The model handles serialization.

### Creating a Custom Section Model

For complex sections with nested data structures:

```javascript
(function() {
    if (window._nebulaDownloadLinksRegistered) return;
    window._nebulaDownloadLinksRegistered = true;

    var register = function() {
        Alpine.data('nebulaDownloadLinks', function(config) {
            return {
                links: config.existingLinks || [],

                init() {
                    Alpine.store('nebulaModels').register('section:downloadLinks', this);
                },

                destroy() {
                    Alpine.store('nebulaModels').unregister('section:downloadLinks');
                },

                serialize() {
                    var pairs = [];
                    this.links.forEach(function(link, i) {
                        var prefix = 'downloadable[link][' + i + ']';
                        pairs.push({ name: prefix + '[title]', value: link.title });
                        pairs.push({ name: prefix + '[price]', value: link.price });
                        pairs.push({ name: prefix + '[url]', value: link.url });
                        pairs.push({ name: prefix + '[sort_order]', value: link.sort_order });
                    });
                    return pairs;
                },

                addLink() {
                    this.links.push({ title: '', price: '0', url: '', sort_order: this.links.length });
                },

                removeLink(index) {
                    this.links.splice(index, 1);
                }
            };
        });
    };

    if (window.Alpine) { register(); }
    else { document.addEventListener('alpine:init', register); }
})();
```

---

## Modal / Wizard Component

`Nebula.modal()` is a **composable mixin**, not a standalone Alpine component. It returns an object of reactive properties and methods that you spread into any `Alpine.data` definition. This gives any component modal and multi-step wizard capabilities without inheritance or tight coupling.

### Basic Usage

Spread the mixin into your Alpine.data return object:

```javascript
Alpine.data('myComponent', function(config) {
    return {
        ...Nebula.modal({
            size: 'lg',
            title: 'Edit Item',
            steps: ['Select', 'Configure'],
            onOpen: function () { console.log('opened'); },
            onClose: function () { this.resetForm(); }
        }),

        // Your own component properties and methods
        items: [],
        resetForm() { /* ... */ }
    };
});
```

### Configuration Options

| Option | Type | Default | Description |
|--------|------|---------|-------------|
| `size` | `string` | `'lg'` | Modal width: `sm` (max-w-md), `md` (max-w-xl), `lg` (max-w-3xl), `xl` (max-w-5xl), `full` (max-w-7xl) |
| `steps` | `string[]` | `[]` | Step labels for wizard mode. Empty array = simple modal (no steps). |
| `title` | `string` | `''` | Static modal title. Can be overridden dynamically via `modalTitle`. |
| `onOpen` | `Function\|null` | `null` | Callback invoked after modal opens. `this` is the component instance. |
| `onClose` | `Function\|null` | `null` | Callback invoked after modal closes. `this` is the component instance. |

### Properties Provided

| Property | Type | Description |
|----------|------|-------------|
| `modalOpen` | `boolean` | Whether the modal is currently visible. |
| `modalStep` | `number` | Current wizard step (zero-based index). |
| `modalSteps` | `string[]` | Array of step labels. |
| `modalSize` | `string` | Current size key (`sm`, `md`, `lg`, `xl`, `full`). |
| `modalTitle` | `string` | Current modal title. Writable — override dynamically. |

### Methods Provided

| Method | Description |
|--------|-------------|
| `openModal()` | Opens the modal and resets to step 0. Fires `onOpen` callback. |
| `closeModal()` | Closes the modal. Fires `onClose` callback. |
| `nextModalStep(canProceed?)` | Advances to next step. Optional guard function — must return `true` to proceed. |
| `prevModalStep()` | Goes back one step. No-op if already on step 0. |
| `goToModalStep(index)` | Jumps to a specific step by zero-based index. |

### Computed Getters

| Getter | Returns | Description |
|--------|---------|-------------|
| `modalSizeClass` | `string` | Tailwind max-width class for the current size (e.g. `'max-w-3xl'`). |
| `isFirstModalStep` | `boolean` | `true` when `modalStep === 0`. |
| `isLastModalStep` | `boolean` | `true` when on the last step, or when no steps are configured. |
| `hasModalSteps` | `boolean` | `true` when the `steps` array is non-empty. |
| `currentModalStepLabel` | `string` | Label of the current step, or `''` if no steps. |
| `modalStepCount` | `number` | Total number of wizard steps. |

### Custom Events

| Event | Dispatched When | Bubbles |
|-------|----------------|---------|
| `nebula-modal:open` | After `openModal()` completes (next tick) | Yes |
| `nebula-modal:close` | After `closeModal()` completes | Yes |

### HTML Template Pattern

The modal requires a specific HTML structure for transitions to work correctly. Place this inside your `x-data` root element:

```html
<!-- Modal overlay -->
<div x-show="modalOpen" x-cloak
     class="fixed inset-0 z-[9999] flex items-center justify-center"
     @keydown.escape.window="closeModal()">

    <!-- Backdrop (separate x-transition for fade) -->
    <div x-show="modalOpen"
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition ease-in duration-150"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         class="absolute inset-0 bg-black/50 backdrop-blur-sm"
         @click="closeModal()"></div>

    <!-- Modal card (scale transition) -->
    <div :class="modalSizeClass"
         class="relative w-full max-h-[90vh] flex flex-col rounded-2xl bg-white shadow-2xl"
         x-transition:enter="transition ease-out duration-300"
         x-transition:enter-start="opacity-0 scale-95"
         x-transition:enter-end="opacity-100 scale-100"
         x-transition:leave="transition ease-in duration-200"
         x-transition:leave-start="opacity-100 scale-100"
         x-transition:leave-end="opacity-0 scale-95"
         @click.stop>

        <!-- Header (sticky) -->
        <div class="sticky top-0 z-10 bg-white border-b border-gray-200 px-8 py-5 rounded-t-2xl shrink-0">
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-lg font-bold text-gray-900" x-text="modalTitle"></h2>
                <button @click="closeModal()" type="button"
                        class="text-gray-400 hover:text-gray-600 transition">
                    <!-- X icon -->
                </button>
            </div>

            <!-- Step indicators (only if hasModalSteps) -->
            <template x-if="hasModalSteps">
                <div class="flex items-center gap-2">
                    <template x-for="(stepName, si) in modalSteps" :key="si">
                        <div class="flex items-center gap-2">
                            <div :class="modalStep > si
                                    ? 'bg-indigo-600 text-white'
                                    : modalStep === si
                                        ? 'bg-indigo-100 text-indigo-700 ring-2 ring-indigo-600'
                                        : 'bg-gray-100 text-gray-500'"
                                 class="flex h-8 w-8 items-center justify-center rounded-full text-sm font-semibold"
                                 x-text="si + 1"></div>
                            <span :class="modalStep === si
                                    ? 'text-indigo-700'
                                    : modalStep > si ? 'text-indigo-600' : 'text-gray-500'"
                                  class="text-sm font-medium" x-text="stepName"></span>
                            <template x-if="si < modalSteps.length - 1">
                                <div class="h-px w-8"
                                     :class="modalStep > si ? 'bg-indigo-400' : 'bg-gray-300'"></div>
                            </template>
                        </div>
                    </template>
                </div>
            </template>
        </div>

        <!-- Scrollable content area -->
        <div class="px-8 py-6 overflow-y-auto flex-1">
            <!-- Step 0 content -->
            <div x-show="modalStep === 0">
                <!-- ... -->
            </div>
            <!-- Step 1 content -->
            <div x-show="modalStep === 1">
                <!-- ... -->
            </div>
        </div>

        <!-- Sticky footer -->
        <div class="sticky bottom-0 bg-white border-t border-gray-200 px-8 py-4 rounded-b-2xl flex items-center justify-between shrink-0">
            <button type="button" @click="isFirstModalStep ? closeModal() : prevModalStep()"
                    class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700">
                <span x-text="isFirstModalStep ? 'Cancel' : 'Back'"></span>
            </button>
            <button type="button"
                    @click="isLastModalStep ? saveAndClose() : nextModalStep()"
                    class="rounded-lg bg-indigo-600 px-5 py-2 text-sm font-semibold text-white">
                <span x-text="isLastModalStep ? 'Save' : 'Next'"></span>
            </button>
        </div>
    </div>
</div>
```

Key structural rules:
- The **backdrop** and **card** are siblings, each with their own `x-transition` — backdrop fades, card scales.
- The card uses `flex flex-col` + `max-h-[90vh]` so the content area scrolls while header and footer stay pinned.
- `@click.stop` on the card prevents backdrop click-to-close from firing when clicking inside the modal.
- `@keydown.escape.window` on the outer wrapper handles Escape to close.
- `x-cloak` prevents flash-of-content before Alpine initializes.

### Complete Example: Two-Step Wizard

```javascript
Alpine.data('itemWizard', function(config) {
    return {
        ...Nebula.modal({
            size: 'lg',
            steps: ['Choose Category', 'Enter Details'],
            onClose: function () {
                this.category = '';
                this.itemName = '';
            }
        }),

        items: config.existingItems || [],
        category: '',
        itemName: '',

        selectCategory(cat) {
            this.category = cat;
            this.nextModalStep();
        },

        saveItem() {
            this.items.push({ category: this.category, name: this.itemName });
            this.closeModal();
        }
    };
});
```

Template:

```html
<div x-data="itemWizard({existingItems: []})">
    <button @click="openModal()" type="button">Add Item</button>

    <div x-show="modalOpen" x-cloak
         class="fixed inset-0 z-[9999] flex items-center justify-center"
         @keydown.escape.window="closeModal()">
        <div x-show="modalOpen"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
             class="absolute inset-0 bg-black/50 backdrop-blur-sm" @click="closeModal()"></div>
        <div :class="modalSizeClass"
             class="relative w-full max-h-[90vh] flex flex-col rounded-2xl bg-white shadow-2xl"
             x-transition:enter="transition ease-out duration-300"
             x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100"
             x-transition:leave="transition ease-in duration-200"
             x-transition:leave-start="opacity-100 scale-100" x-transition:leave-end="opacity-0 scale-95"
             @click.stop>
            <!-- Header + steps -->
            <div class="sticky top-0 z-10 bg-white border-b border-gray-200 px-8 py-5 rounded-t-2xl shrink-0">
                <h2 class="text-lg font-bold text-gray-900 mb-4">Add Item</h2>
                <div class="flex items-center gap-2">
                    <template x-for="(stepName, si) in modalSteps" :key="si">
                        <div class="flex items-center gap-2">
                            <div :class="modalStep > si ? 'bg-indigo-600 text-white' : modalStep === si ? 'bg-indigo-100 text-indigo-700 ring-2 ring-indigo-600' : 'bg-gray-100 text-gray-500'"
                                 class="flex h-8 w-8 items-center justify-center rounded-full text-sm font-semibold"
                                 x-text="si + 1"></div>
                            <span class="text-sm font-medium" x-text="stepName"></span>
                            <template x-if="si < modalSteps.length - 1">
                                <div class="h-px w-8" :class="modalStep > si ? 'bg-indigo-400' : 'bg-gray-300'"></div>
                            </template>
                        </div>
                    </template>
                </div>
            </div>
            <!-- Content -->
            <div class="px-8 py-6 overflow-y-auto flex-1">
                <div x-show="modalStep === 0">
                    <button @click="selectCategory('electronics')" class="p-4 border rounded-xl">Electronics</button>
                    <button @click="selectCategory('clothing')" class="p-4 border rounded-xl">Clothing</button>
                </div>
                <div x-show="modalStep === 1">
                    <input type="text" x-model="itemName" placeholder="Item name"
                           class="w-full rounded-lg border px-3 py-2 text-sm">
                </div>
            </div>
            <!-- Footer -->
            <div class="sticky bottom-0 bg-white border-t border-gray-200 px-8 py-4 rounded-b-2xl flex items-center justify-between shrink-0">
                <button @click="isFirstModalStep ? closeModal() : prevModalStep()" type="button"
                        class="rounded-lg border px-4 py-2 text-sm font-semibold text-gray-700"
                        x-text="isFirstModalStep ? 'Cancel' : 'Back'"></button>
                <button x-show="isLastModalStep" @click="saveItem()" type="button"
                        class="rounded-lg bg-indigo-600 px-5 py-2 text-sm font-semibold text-white">Save</button>
            </div>
        </div>
    </div>
</div>
```

### Simple Modal (No Steps)

For confirmation dialogs or single-screen edit modals, omit the `steps` config:

```javascript
Alpine.data('confirmDelete', function() {
    return {
        ...Nebula.modal({ size: 'sm', title: 'Confirm Delete' }),
        targetId: null,

        confirmDelete(id) {
            this.targetId = id;
            this.openModal();
        },

        doDelete() {
            // perform delete with this.targetId
            this.closeModal();
        }
    };
});
```

When `steps` is empty (the default), `hasModalSteps` returns `false` and `isLastModalStep` returns `true`. Skip the step indicators in the header and simplify the footer.

### Guarded Step Transitions

Use `nextModalStep(canProceed)` to validate before advancing:

```javascript
this.nextModalStep(function() {
    return this.selectedType !== '';  // Only advance if a type is selected
});
```

The guard function receives the component as `this`. If it returns `false`, the step does not advance.

---

### Debugging with `debug()`

Open the browser console and run:

```javascript
Alpine.store('nebulaModels').debug()
```

Returns an object keyed by model name, with each value being the output of that model's `serialize()`:

```javascript
{
    "field:product[name]": [{name: "product[name]", value: "Widget"}],
    "field:product[status]": [{name: "product[status]", value: "1"}],
    "section:customOptions": [{name: "product[options][0][title]", value: "Size"}, ...],
    "section:bundleOptions": [{name: "bundle_options[bundle_options][0][title]", value: "Kit"}, ...]
}
```

---

## ViewModels (Phase 2)

Nebula phtml templates must never call `ObjectManager::getInstance()`. When a
template needs services (config values, repositories, snippets), route them
through a **ViewModel**: a plain PHP class implementing
`\Magento\Framework\View\Element\Block\ArgumentInterface` with constructor
injection and read-only getters.

### Pattern

1. Place the ViewModel under `Vendor_Module/ViewModel/`:

    ```php
    <?php
    namespace Nebula\Component\ViewModel;

    use Magento\Framework\View\Element\Block\ArgumentInterface;
    use Nebula\Skin\Model\SkinLoader;

    class Root implements ArgumentInterface
    {
        public function __construct(
            private readonly SkinLoader $skinLoader
        ) {
        }

        public function getInlineSkinCss(): string
        {
            return $this->skinLoader->getInlineCss();
        }
    }
    ```

2. Bind it via layout XML:

    ```xml
    <block name="page.body" template="Vendor_Module::layout.phtml">
        <arguments>
            <argument name="view_model" xsi:type="object">Nebula\Component\ViewModel\Root</argument>
        </arguments>
    </block>
    ```

3. Resolve it in the template:

    ```phtml
    <?php
    /** @var \Nebula\Component\ViewModel\Root $viewModel */
    $viewModel = $block->getData('view_model');
    ?>
    <style><?= /* @noEscape */ $viewModel->getInlineSkinCss() ?></style>
    ```

### Allow-list rules

Every `grep` gate in CI enforces zero `\Magento\Framework\App\ObjectManager::getInstance()`
usage in `app/code/Nebula/**` except lines (or the line immediately before)
flagged with the literal comment `nebula:allow-object-manager <reason>`. Only
framework-core hotspots (alias registries, root page template, dynamic provider
dispatch) qualify.

### Snippet templates

Snippets are instantiated at runtime via `renderPhtmlSection()`, which creates
transient `Template::class` blocks that cannot receive layout-XML arguments.
For snippets with non-trivial logic (e.g. `rule_editor.phtml`), the convention is:

1. Ship a ViewModel that implements `ArgumentInterface`.
2. Build all data in the ViewModel and expose it through one `buildConfig(...)`
   method that returns a typed payload.
3. The phtml calls `$block->getData('view_model')` first; only if that is
   absent does it fall back to `\Magento\Framework\App\ObjectManager::getInstance()`
   with an `// nebula:allow-object-manager dynamic-snippet-view-model` comment
   on the line immediately before.

This fallback is the documented escape hatch until the snippet renderer is
upgraded to pass the view model explicitly (tracked on the Phase 5 roadmap).

This is useful for verifying that all fields are registered and serializing correctly before submitting the form.
