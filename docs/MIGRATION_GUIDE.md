# Migration Guide: Magento UI Components to Nebula

This guide walks you through migrating legacy Magento UI Component XML definitions (grids and forms) to Nebula's JSON-driven component system using the automated transformer tool.

---

## Prerequisites

1. **Nebula installed and enabled** — all core modules (`Nebula_Core`, `Nebula_Component`, `Nebula_Grid`, `Nebula_Form`, etc.) must be active.
2. **PHP 8.3, 8.4 or 8.5** — the transformer uses modern PHP features, and it is the
   floor the whole package declares (`php: ~8.3.0 || ~8.4.0 || ~8.5.0`).
3. **Understanding of Nebula JSON definitions** — grids live in `view/adminhtml/nebula/grid/`, forms in `view/adminhtml/nebula/form/`. Nebula auto-discovers and deep-merges these JSON files at runtime.
4. **Access to your module's `view/adminhtml/ui_component/` XML files** — these are the source files the transformer reads.

---

## The Automated Transformer Tool

### Command

```bash
bin/magento nebula:ui:transform <path> [--output-dir=<dir>]
```

### Arguments & Options

| Argument / Option | Description |
|---|---|
| `path` (required) | A single XML file, a `ui_component` directory, or a module root path. The resolver auto-detects the input type. |
| `--output-dir` | Optional. Where to write the draft output. Defaults to `var/nebula-ui-transformer/<source-name>`. |

### What It Accepts

- **Single file**: `app/code/Vendor/Module/view/adminhtml/ui_component/my_listing.xml`
- **Directory**: `app/code/Vendor/Module/view/adminhtml/ui_component/` (processes all XML files)
- **Module path**: `app/code/Vendor/Module` (finds all `view/adminhtml/ui_component/*.xml` recursively)

### What It Outputs

The transformer writes a **draft migration pack** to the output directory:

```
var/nebula-ui-transformer/Module/
├── grid/
│   └── my_listing.json          # Nebula grid JSON definition
├── form/
│   └── my_form.json             # Nebula form JSON definition
├── layout/
│   └── vendor_module_index.xml  # Layout XML stub (replaces uiComponent)
└── README.md                    # Summary of what was generated + warnings
```

The output is intentionally written **outside** active module directories. It is a draft — review, edit, then copy only the pieces you need.

---

## Step-by-Step Migration Workflow

### Step 1: Run the Transformer

```bash
# Transform an entire module
bin/magento nebula:ui:transform app/code/Vendor/Module

# Transform a single file
bin/magento nebula:ui:transform app/code/Vendor/Module/view/adminhtml/ui_component/my_listing.xml

# Specify output directory
bin/magento nebula:ui:transform app/code/Vendor/Module --output-dir=var/my-migration
```

The command prints a summary showing each component name, type (grid/form), output paths, and any warnings.

### Step 2: Review the Generated JSON

Open the generated JSON file(s) and check:

- **`_meta.warnings`** — a list of items that need manual attention. Address every warning before going live.
- **`dataSource.provider`** — this will say `TODO_NEBULA_PROVIDER_CLASS`. You must replace it with an actual Nebula data provider (see Step 3).
- **`dataSource.config.originalUiDataProvider`** — records the legacy class for reference. Remove this after migration.
- **Column/field mappings** — verify labels, types, positions, and filter configurations are correct.

### Step 3: Create a Nebula DataProvider

The transformer cannot auto-create data providers because Nebula providers work differently from legacy UI Component providers.

**For grids**, use the built-in `CollectionProvider` or write a custom one:

```php
<?php

declare(strict_types=1);

namespace Vendor\Module\Model\Grid;

use Nebula\Grid\Api\V1\DataProviderInterface;

class MyDataProvider implements DataProviderInterface
{
    public function __construct(
        private readonly \Vendor\Module\Model\ResourceModel\Entity\CollectionFactory $collectionFactory
    ) {
    }

    public function getData(array $params): array
    {
        $collection = $this->collectionFactory->create();
        // Apply filters, sorting, pagination from $params
        return [
            'items' => $collection->toArray()['items'],
            'totalRecords' => $collection->getSize(),
        ];
    }
}
```

**For forms**, create a provider that loads a single entity:

```php
<?php

declare(strict_types=1);

namespace Vendor\Module\Model\Form;

use Nebula\Form\Api\V1\DataProviderInterface;

class MyFormDataProvider implements DataProviderInterface
{
    public function __construct(
        private readonly \Vendor\Module\Api\EntityRepositoryInterface $repository
    ) {
    }

    public function getData(int|string $identifier): array
    {
        $entity = $this->repository->getById((int) $identifier);
        return $entity->getData();
    }
}
```

Register the provider in `di.xml` if needed, then update the JSON:

```json
{
    "dataSource": {
        "provider": "Vendor\\Module\\Model\\Grid\\MyDataProvider"
    }
}
```

### Step 4: Copy JSON to Your Module

Move the generated JSON to the correct location in your module:

- **Grids**: `app/code/Vendor/Module/view/adminhtml/nebula/grid/<name>.json`
- **Forms**: `app/code/Vendor/Module/view/adminhtml/nebula/form/<name>.json`

```bash
cp var/nebula-ui-transformer/Module/grid/my_listing.json \
   app/code/Vendor/Module/view/adminhtml/nebula/grid/my_listing.json
```

### Step 5: Copy Layout XML to Your Module

Copy the generated layout stub:

```bash
cp var/nebula-ui-transformer/Module/layout/vendor_module_index.xml \
   app/code/Vendor/Module/view/adminhtml/layout/vendor_module_index.xml
```

### Step 6: Remove the Legacy `<uiComponent>` Reference

In your existing layout XML, remove (or comment out) the legacy `<uiComponent>` tag. The generated layout XML already includes the Nebula block reference that replaces it.

**Before (legacy):**
```xml
<referenceContainer name="content">
    <uiComponent name="my_listing"/>
</referenceContainer>
```

**After (Nebula):**
```xml
<referenceContainer name="content">
    <block class="Nebula\Grid\Block\Grid"
           name="nebula.my_listing"
           after="-">
        <arguments>
            <argument name="grid_id" xsi:type="string">my_listing</argument>
        </arguments>
    </block>
</referenceContainer>
```

> **Note:** If `Nebula_UiRemoval` is active, it already suppresses legacy UI Components globally. You may only need to add the Nebula block without explicitly removing the old `<uiComponent>` tag.

### Step 7: Test the Page

```bash
php bin/magento cache:flush
```

Navigate to the admin page. Verify:
- Data loads correctly (pagination, sorting, filtering)
- Column labels and types render as expected
- Mass actions work (if applicable)
- Form fields display and save correctly

### Step 8: Fine-tune

After the basic migration works:

- **Add badge rendering** — use `"@use": "snippet/status_badge"` on status columns
- **Configure action URLs** — fill in the `actions` column with edit/delete routes
- **Add custom snippets** — for specialized rendering (product selectors, image thumbnails, etc.)
- **Adjust positions** — reorder columns/fields with the `position` key
- **Add filters** — set `filter` and `filter_type` on columns that need filtering

---

## Grid Migration Specifics

### How Listing XML Maps to Nebula Grid JSON

| Legacy XML Element | Nebula JSON Key |
|---|---|
| `<listing>` (root) | Top-level grid object |
| `<dataProvider class="...">` | `dataSource.config.originalUiDataProvider` (for reference) |
| `<dataProvider>/<settings>/<requestFieldName>` | `dataSource.config.requestFieldName` |
| `<dataProvider>/<settings>/<primaryFieldName>` | `dataSource.config.primaryFieldName` |
| `<dataSource>/<aclResource>` | `acl` |
| `<buttons>/<button name="add">` | `settings.addButton` |
| `<columns>/<column>` | `columns.<name>` |
| `<listingToolbar>/<massaction>/<action>` | `massActions[]` |

### Column Type Mapping

| Legacy `dataType` / Element | Nebula `type` |
|---|---|
| `text` (default) | `text` |
| `date`, date component/class | `date` |
| `<selectionsColumn>` | Skipped (Nebula handles row selection automatically) |
| `<actionsColumn>` | `actions` |

### Filter Type Mapping

| Legacy `<filter>` Value | Nebula `filter` Value |
|---|---|
| `text` | `text` |
| `textRange` | `range` |
| `dateRange` | `date` |
| `select` | `select` |

### Mass Actions

The transformer extracts mass actions that have a URL path. Each becomes:

```json
{
    "label": "Delete",
    "url": "vendor_module/entity/massDelete"
}
```

Mass actions that use JavaScript callbacks (no URL) generate a warning and must be converted to URL-based actions manually.

### Data Provider Replacement

The legacy `<dataProvider class="Magento\Framework\View\Element\UiComponent\DataProvider\DataProvider">` pattern does not apply in Nebula. Replace it with:

- **`CollectionProvider`** — pass the collection class in `dataSource.config.collection` for simple grids
- **Custom provider** — implement `Nebula\Grid\Api\V1\DataProviderInterface` for complex filtering, joins, or virtual collections

---

## Form Migration Specifics

### How Form XML Maps to Nebula Form JSON

| Legacy XML Element | Nebula JSON Key |
|---|---|
| `<form>` (root) | Top-level form object |
| `<dataProvider class="...">` | `dataSource.config.originalUiDataProvider` |
| `<fieldset>` | `fieldsets.<name>` |
| `<fieldset>/<settings>/<label>` | `fieldsets.<name>.label` |
| `<fieldset>/<settings>/<collapsible>` | `fieldsets.<name>.open` (inverted) |
| `<field>` | `fieldsets.<name>.fields.<key>` |
| `<settings>/<submitUrl>` | `settings.saveUrl` |

The transformer also generates a `layout` array that maps fieldsets into a row/column/section structure.

### Field Type Mapping

| Legacy `formElement` | Nebula `type` |
|---|---|
| `input` | `text` (or `number` if dataType is `number`/`int`) |
| `select` | `select` |
| `multiselect` | `multiselect` |
| `checkbox` (prefer=toggle) | `toggle` |
| `checkbox` | `checkbox` |
| `textarea` | `textarea` |
| `wysiwyg` | `wysiwyg` |
| `date` | `date` |
| Hidden (`visible=false`) | `hidden` |

### Validation Rule Mapping

| Legacy Rule Name | Nebula Validation Key |
|---|---|
| `required-entry` | `required: true` |
| `validate-email` | `email: true` |
| `min_text_length` | `minLength: <n>` |
| `max_text_length` | `maxLength: <n>` |
| `min` | `min: <n>` |
| `max` | `max: <n>` |
| Any other rule | Warning: requires manual review |

### EAV Forms (Product, Category)

EAV-based forms (product edit, category edit) are detected automatically. The transformer emits a warning:

> "Potential EAV form detected. This MVP emits a simple-form draft only; manual EAV layout migration is still required."

For EAV forms, use `Nebula\Form\Block\EavForm` instead of `SimpleForm`, and expect significant manual work to map dynamic attribute groups and EAV-specific field behaviors.

---

## Common Warnings and How to Fix Them

### `TODO_NEBULA_PROVIDER_CLASS`

**Meaning:** The transformer cannot auto-create a data provider. Every generated JSON has this placeholder.

**Fix:** Create a Nebula data provider class (see Step 3 above) and replace the placeholder with the fully qualified class name.

### `Actions column "<name>" requires manual action mapping.`

**Meaning:** The legacy `<actionsColumn>` was detected but its action definitions (edit, delete URLs) are defined in PHP, not XML.

**Fix:** Add action definitions to the JSON:

```json
"actions": {
    "edit": {
        "label": "Edit",
        "route": "vendor_module/entity/edit",
        "params": { "id": "{{entity_id}}" }
    },
    "delete": {
        "label": "Delete",
        "route": "vendor_module/entity/delete",
        "params": { "id": "{{entity_id}}" },
        "confirm": "Are you sure?"
    }
}
```

### `Potential EAV form detected.`

**Meaning:** The form's submit URL or component name matches known EAV entities (product, category).

**Fix:** Use `EavForm` block class in your layout XML instead of the standard `Form` block. EAV attribute groups, dynamic fields, and attribute-set switching require manual configuration beyond what the transformer generates.

### `Mass action "<name>" uses a callback or unsupported config and requires manual migration.`

**Meaning:** The mass action in the legacy XML does not have a `<url path="...">` — it likely uses a JavaScript callback.

**Fix:** Convert to a URL-based controller action:

1. Create a controller that accepts selected IDs via POST
2. Add the action to the JSON with a `url` pointing to that controller route

### `Validation rule "<name>" requires manual review.`

**Meaning:** The legacy validation rule is not in the transformer's supported set.

**Fix:** Check if Nebula supports the rule natively in `nebula-validate.js`. If not, implement custom validation via a JS snippet or server-side validation in your save controller.

### `No <columns> node found.`

**Meaning:** The listing XML structure is non-standard or uses a custom component.

**Fix:** Create the grid JSON manually using the listing XML as a reference.

### `Fieldset "<name>" has no transformable <field> nodes.`

**Meaning:** The fieldset contains only containers, custom components, or HTML blocks — not standard `<field>` elements.

**Fix:** Add the fields manually to the JSON, or use Nebula snippets for custom rendering.

### `No layout XML reference to this uiComponent was found in the source module.`

**Meaning:** The transformer looked for `<uiComponent name="...">` in the module's layout XML files but found none. The component may be referenced from a different module or theme.

**Fix:** Create the layout XML manually using the generated stub as a template. Place it in the correct layout handle file.

---

## Before/After Examples

### Example 1: Simple Grid (CMS Pages)

**Before — Legacy `cms_page_listing.xml` (simplified):**

```xml
<listing xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
         xsi:noNamespaceSchemaLocation="urn:magento:module:Magento_Ui:etc/ui_configuration.xsd">
    <dataSource name="cms_page_listing_data_source">
        <argument name="dataProvider" xsi:type="configurableObject">
            <argument name="class" xsi:type="string">Magento\Cms\Ui\Component\DataProvider</argument>
        </argument>
        <settings>
            <requestFieldName>page_id</requestFieldName>
            <primaryFieldName>page_id</primaryFieldName>
        </settings>
        <aclResource>Magento_Cms::page</aclResource>
    </dataSource>

    <listingToolbar name="listing_top">
        <massaction name="listing_massaction">
            <action name="delete">
                <settings>
                    <url path="cms/page/massDelete"/>
                    <label>Delete</label>
                </settings>
            </action>
        </massaction>
    </listingToolbar>

    <columns name="cms_page_columns">
        <selectionsColumn name="ids"/>
        <column name="page_id" sortOrder="10">
            <settings>
                <filter>textRange</filter>
                <label>ID</label>
                <sorting>asc</sorting>
            </settings>
        </column>
        <column name="title" sortOrder="20">
            <settings>
                <filter>text</filter>
                <label>Title</label>
            </settings>
        </column>
        <column name="is_active" sortOrder="50" component="Magento_Ui/js/grid/columns/select">
            <settings>
                <filter>select</filter>
                <label>Status</label>
                <options class="Magento\Cms\Model\Page\Source\IsActive"/>
                <dataType>select</dataType>
            </settings>
        </column>
        <actionsColumn name="actions" class="Magento\Cms\Ui\Component\Listing\Column\PageActions">
            <settings>
                <label>Actions</label>
            </settings>
        </actionsColumn>
    </columns>
</listing>
```

**After — Nebula `cms_page_listing.json`:**

```json
{
    "id": "cms_page_listing",
    "acl": "Magento_Cms::page",
    "dataSource": {
        "provider": "Nebula\\Grid\\Model\\DataProvider\\CollectionProvider",
        "config": {
            "collection": "Magento\\Cms\\Model\\ResourceModel\\Page\\Collection",
            "requestFieldName": "page_id",
            "primaryFieldName": "page_id"
        }
    },
    "settings": {
        "pageSize": 20,
        "pageSizes": [10, 20, 50],
        "massActions": true,
        "defaultSort": { "field": "page_id", "direction": "asc" }
    },
    "columns": {
        "page_id": {
            "label": "ID",
            "type": "text",
            "position": 10,
            "sortable": true,
            "filter": "range"
        },
        "title": {
            "label": "Title",
            "type": "text",
            "position": 20,
            "sortable": true,
            "filter": "text",
            "searchable": true
        },
        "is_active": {
            "label": "Status",
            "type": "text",
            "position": 50,
            "sortable": true,
            "filter": "select",
            "filterOptionsSource": "magento.config.yesno",
            "@use": "snippet/status_badge",
            "options": {
                "1": { "label": "Enabled", "class": "success" },
                "0": { "label": "Disabled", "class": "neutral" }
            }
        },
        "actions": {
            "label": "",
            "type": "actions",
            "position": 60,
            "actions": {
                "edit": {
                    "label": "Edit",
                    "route": "cms/page/edit",
                    "params": { "page_id": "{{page_id}}" }
                }
            }
        }
    },
    "massActions": [
        { "label": "Delete", "url": "cms/page/massDelete" }
    ]
}
```

**Layout XML:**

```xml
<?xml version="1.0"?>
<page xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
      xsi:noNamespaceSchemaLocation="urn:magento:framework:View/Layout/etc/page_configuration.xsd">
    <body>
        <referenceContainer name="content">
            <block class="Nebula\Grid\Block\Grid"
                   name="nebula.cms_page_listing"
                   after="-">
                <arguments>
                    <argument name="grid_id" xsi:type="string">cms_page_listing</argument>
                </arguments>
            </block>
        </referenceContainer>
    </body>
</page>
```

---

### Example 2: Simple Form (CMS Page Edit)

**Before — Legacy `cms_page_form.xml` (simplified):**

```xml
<form xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
      xsi:noNamespaceSchemaLocation="urn:magento:module:Magento_Ui:etc/ui_configuration.xsd">
    <dataSource name="cms_page_form_data_source">
        <argument name="dataProvider" xsi:type="configurableObject">
            <argument name="class" xsi:type="string">Magento\Cms\Model\Page\DataProvider</argument>
        </argument>
        <settings>
            <requestFieldName>page_id</requestFieldName>
            <primaryFieldName>page_id</primaryFieldName>
            <submitUrl path="cms/page/save"/>
        </settings>
    </dataSource>

    <fieldset name="general" sortOrder="10">
        <settings>
            <label>General</label>
        </settings>
        <field name="title" formElement="input" sortOrder="10">
            <settings>
                <label>Page Title</label>
                <dataType>text</dataType>
                <validation>
                    <rule name="required-entry" xsi:type="boolean">true</rule>
                </validation>
            </settings>
        </field>
        <field name="is_active" formElement="checkbox" sortOrder="20">
            <settings>
                <label>Enable Page</label>
                <dataType>boolean</dataType>
            </settings>
            <formElements>
                <checkbox>
                    <settings>
                        <prefer>toggle</prefer>
                    </settings>
                </checkbox>
            </formElements>
        </field>
    </fieldset>

    <fieldset name="content" sortOrder="20">
        <settings>
            <label>Content</label>
        </settings>
        <field name="content" formElement="wysiwyg" sortOrder="10">
            <settings>
                <label>Content</label>
            </settings>
        </field>
    </fieldset>
</form>
```

**After — Nebula `cms_page_form.json`:**

```json
{
    "id": "cms_page_form",
    "dataSource": {
        "provider": "Vendor\\Module\\Model\\Form\\CmsPageDataProvider",
        "config": {
            "identifierParam": "page_id",
            "primaryFieldName": "page_id"
        }
    },
    "settings": {
        "title": "CMS Page",
        "identifierField": "page_id",
        "backUrl": "cms/page/index",
        "saveUrl": "cms/page/save"
    },
    "layout": [
        {
            "id": "general_row",
            "type": "row",
            "children": [
                {
                    "id": "general_column",
                    "type": "column",
                    "children": [
                        {
                            "id": "general_section",
                            "type": "section",
                            "label": "General",
                            "open": true,
                            "fields": ["title", "is_active"]
                        }
                    ]
                }
            ]
        },
        {
            "id": "content_row",
            "type": "row",
            "children": [
                {
                    "id": "content_column",
                    "type": "column",
                    "children": [
                        {
                            "id": "content_section",
                            "type": "section",
                            "label": "Content",
                            "open": true,
                            "fields": ["content"]
                        }
                    ]
                }
            ]
        }
    ],
    "fieldsets": {
        "general": {
            "label": "General",
            "position": 10,
            "open": true,
            "fields": {
                "title": {
                    "label": "Page Title",
                    "type": "text",
                    "position": 10,
                    "required": true,
                    "validation": { "required": true }
                },
                "is_active": {
                    "label": "Enable Page",
                    "type": "toggle",
                    "position": 20
                }
            }
        },
        "content": {
            "label": "Content",
            "position": 20,
            "open": true,
            "fields": {
                "content": {
                    "label": "Content",
                    "type": "wysiwyg",
                    "position": 10
                }
            }
        }
    }
}
```

**Layout XML:**

```xml
<?xml version="1.0"?>
<page xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
      xsi:noNamespaceSchemaLocation="urn:magento:framework:View/Layout/etc/page_configuration.xsd">
    <body>
        <referenceContainer name="content">
            <block class="Nebula\Form\Block\Form"
                   name="nebula.cms_page_form"
                   after="-">
                <arguments>
                    <argument name="form_id" xsi:type="string">cms_page_form</argument>
                </arguments>
            </block>
        </referenceContainer>
    </body>
</page>
```

---

## Tips

- **Start with simple grids.** Listing pages with flat tables are the easiest to migrate and give you the fastest wins.
- **Use `_meta` for debugging.** The `_meta` block in generated JSON records the source file, root node type, and all warnings. Remove it before committing to production.
- **Leverage deep-merge.** If Nebula already ships a grid for a core entity (CMS pages, products, orders, etc.), you only need to overlay your customizations — not redefine the entire grid.
- **Keep the legacy XML.** Do not delete UI Component XML files until migration is verified. `NebulaUiRemoval` suppresses them at runtime, so they are harmless to leave in place.
