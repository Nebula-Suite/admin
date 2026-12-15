---
title: "Form examples: EAV, overlays and save handlers"
description: "Examples 11 and 12 plus the generic save handler."
template: reference
edition: free
related:
  - /admin/developer/forms/examples/
  - /admin/developer/forms/eav-forms/
  - /admin/developer/forms/form-overlays/
---

Two worked form definitions, an EAV form and overlays, plus the generic JSON save handler.

## 11. An EAV form

An EAV definition does not list its fields. It says which attribute groups and codes go
where, and the engine renders each attribute with the control its `frontend_input` asks
for. This one places six attributes and two snippets in a two-column row, adds a
conditional section, moves the rest into a tab strip, drops two groups, and patches five
attributes on the way through.

```json title="Nebula_Theme/view/adminhtml/form/catalog_category_edit.json"
{
  "id": "catalog_category_edit",
  "type": "eav",
  "entity": "catalog_category",
  "acl": "Magento_Catalog::categories",
  "dataSource": {
    "provider": "category.form",
    "config": {"identifierParam": "id"}
  },
  "settings": {
    "title": "Category",
    "identifierField": "entity_id",
    "backUrl": "catalog/category/index",
    "saveUrl": "catalog/category/save",
    "deleteUrl": "catalog/category/delete",
    "hiddenParams": ["store"],
    "template": "Nebula_Theme::eav/form-with-sidebar.phtml",
    "sidebarRenderer": "snippet.category_navigation_tree"
  },
  "layout": [
    {
      "id": "main_row",
      "type": "row",
      "children": [
        {
          "id": "left_col",
          "type": "column",
          "width": "1/2",
          "children": [
            {
              "id": "general_section",
              "type": "section",
              "label": "General",
              "fields": ["name", "is_active", "include_in_menu"]
            },
            {
              "id": "content_section",
              "type": "section",
              "label": "Content",
              "fields": ["description", "image", "landing_page"]
            }
          ]
        },
        {
          "id": "right_col",
          "type": "column",
          "width": "1/2",
          "children": [
            {
              "id": "display_section",
              "type": "section",
              "label": "Display Settings",
              "children": [
                {"type": "fields", "fields": ["display_mode", "is_anchor"]},
                {"type": "snippet", "renderer": "snippet.category_sortby_fields"}
              ]
            },
            {
              "id": "anchor_section",
              "type": "section",
              "label": "Layered Navigation",
              "condition": {"is_anchor": "1"},
              "fields": ["available_sort_by", "default_sort_by"]
            }
          ]
        }
      ]
    },
    {
      "id": "category_tabs",
      "type": "tabs",
      "children": [
        {
          "id": "products_tab",
          "label": "Products in Category",
          "renderer": "snippet.category_products"
        },
        {
          "id": "design_tab",
          "label": "Design",
          "groups": ["custom-design"]
        },
        {
          "id": "attributes_tab",
          "label": "Attributes",
          "remainingGroups": true
        }
      ]
    }
  ],
  "excludeGroups": ["general-information", "display-settings"],
  "overrides": {
    "fields": {
      "image": {
        "type": "image",
        "label": "Category Image",
        "uploadUrl": "catalog/category_image/upload"
      },
      "description": {"type": "wysiwyg"},
      "is_active": {"type": "toggle"},
      "include_in_menu": {"type": "toggle"},
      "is_anchor": {"type": "toggle"},
      "custom_apply_to_products": {"$remove": true}
    }
  }
}
```

**Keys worth noticing**

- `type: "eav"` selects both the runtime and the schema. `bin/magento nebula:lint` picks
  `eav-form.schema.json` for any `form/*.json` whose `type` is `eav`.
- An EAV form is mounted from layout XML and must never carry `route`. Route claiming
  injects the flat-form block, which knows nothing about attributes.
- `fields` on an EAV section is a list of attribute **codes**; `groups` is a list of
  attribute **group** codes and renders every attribute in each.
- `condition` is evaluated here, unlike on a flat form. It is a map of record field to
  expected value, compared as strings, and a list of values means any of them.
- `excludeGroups` drops groups from the tree entirely. What is neither excluded nor claimed
  by a node is the remaining set, and `remainingGroups: true` on one tab is where it lands.
  Say nothing and it renders below the tree instead.
- `overrides.fields.<code>` reads a short list: `$remove`, `type`, `renderer`, `label`,
  `default`, `uploadUrl`, `disabled`, `disableOnEdit`, `trueValue`, `falseValue` and
  `disabledWhen`. Anything else is ignored.
- `settings.template` selects the shell, and `settings.sidebarRenderer` fills the sidebar
  that shell draws. Both are EAV-only.

**Source:** `Nebula_Theme/view/adminhtml/form/catalog_category_edit.json`. The
conditional section, the remaining-groups tab and `hiddenParams` are additions, taken from
`Nebula_Theme/view/adminhtml/form/catalog_product_edit.json`.

## 12. Two overlays

An overlay is a file with the same id as a shipped definition and no `id` key of its own.
The merge layer joins the two, so the overlay only names what it changes. Both of these
ship, and they are the only two form overlays in the free package.

The passkey module adds a panel to the admin user form, rendered end to end by a snippet:

```json title="Nebula_Passkey/view/adminhtml/form/admin_user_edit.json"
{
  "fieldsets": {
    "nebula_passkey_security": {
      "label": "Sign-in security",
      "position": 25,
      "open": true,
      "renderer": "snippet.nebula_passkey_admin_status"
    }
  }
}
```

The same module reaches into a layout tree by node id. `main_row` and `account_col` exist
in the shipped customer form, so they are merged rather than duplicated, and the new
section is appended to that column:

```json title="Nebula_Passkey/view/adminhtml/form/customer_edit.json"
{
  "layout": [
    {
      "id": "main_row",
      "children": [
        {
          "id": "account_col",
          "children": [
            {
              "id": "nebula_passkey_security_section",
              "type": "section",
              "label": "Sign-in security",
              "renderer": "snippet.nebula_passkey_customer_status"
            }
          ]
        }
      ]
    }
  ]
}
```

**Keys worth noticing**

- An overlay must omit `id`. The schema has two branches, and the one that allows a missing
  `id` requires at least one of `fieldsets`, `layout`, `settings`, `dataSource`, `acl` or
  `hiddenFields`.
- `position` on a new fieldset places it among the shipped ones. `25` here puts the panel
  between the fieldsets at 20 and 30.
- A fieldset with a `renderer` and no `fields` renders as a panel whose body is the
  snippet's template.
- Give every layout node you add an `id`. A node whose id matches a shipped one is merged
  into it; a new id is appended to that parent's children.
- Sequence your module after the one you overlay, in `module.xml`, or the merge order is
  undefined.
- `"fields": {}` deletes the fields. Never write an empty object to mean "no change".

:::caution[An EAV overlay cannot carry `overrides`]
Lint validates each file on its own and picks the EAV schema only for a file that
declares `type: "eav"`. The EAV schema forbids `type` on an overlay, so an EAV overlay
is always checked against the flat form schema, which has no `overrides` and no
`excludeGroups`. The customer overlay above works because `layout` is a key both
schemas share. To change how an attribute renders from another module, contribute a
`frontendInputMap` entry in `di.xml` instead.
:::

**Source:** `Nebula_Passkey/view/adminhtml/form/admin_user_edit.json`,
`Nebula_Passkey/view/adminhtml/form/customer_edit.json`.

## A save handler

Everything above posts to a controller. The alternative is the generic JSON endpoint at
`nebula/form/save`, which validates the payload against the field rules, whitelists it
against the declared fields, and hands it to `SavePipeline`. The pipeline dispatches
`nebula_form_save_before`, persists, and dispatches `nebula_form_save_after`. Persistence
is either a save handler you bind, or a repository named on the data source.

```php title="Model/Form/NoteSaveHandler.php"
namespace Vendor\Module\Model\Form;

use Nebula\Component\Api\V1\FormSaveHandlerInterface;
use Vendor\Module\Api\NoteRepositoryInterface;
use Vendor\Module\Model\NoteFactory;

class NoteSaveHandler implements FormSaveHandlerInterface
{
    public function __construct(
        private readonly NoteRepositoryInterface $repository,
        private readonly NoteFactory $factory,
    ) {
    }

    /**
     * @param array<string, mixed> $data    submitted payload, already unwrapped from fieldPrefix
     * @param array<string, mixed> $context entityId, storeId, handlerAlias
     * @return array{entityId: int|string|null, messages?: list<string>, redirectUrl?: string|null}
     */
    public function save(array $data, array $context = []): array
    {
        $entityId = $context['entityId'] ?? null;

        $note = $entityId ? $this->repository->getById((int) $entityId) : $this->factory->create();
        $note->addData($data);
        $saved = $this->repository->save($note);

        return [
            'entityId' => $saved->getId(),
            'messages' => [(string) __('The Note was saved.')],
        ];
    }
}
```

```xml title="etc/di.xml"
<type name="Nebula\Component\Model\Registry\SaveHandlerRegistry">
    <arguments>
        <argument name="bindings" xsi:type="array">
            <item name="vendor.note" xsi:type="string">Vendor\Module\Model\Form\NoteSaveHandler</item>
        </argument>
    </arguments>
</type>
```

The registry rejects an unknown alias rather than instantiating it, and refuses a class
that does not implement the interface, so a typo in a definition is an error rather than an
arbitrary construction.

:::caution[This applies to the generic save route only]
A handler runs when the form posts to `nebula/form/save`. Every form Nebula ships posts
to an entity-specific controller instead, so neither the handler nor the two save events
is reached on those screens. Server-side `validation` rules have the same boundary. If
you need the events for a shipped screen, observe the core `*_save_after` event for that
entity.

The alias itself is declared as `"saveHandler": "vendor.note"` at the top level of the
definition. The form schema has no such property and every schema object is strict, so
a definition carrying it fails `bin/magento nebula:lint` until the schema is updated.
The same is true of `dataSource.repository` and `dataSource.model`, which are the keys
the repository path reads. Treat the generic route as an extension point you opt into
with your eyes open, not as the default.
:::
