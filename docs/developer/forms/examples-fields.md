---
title: "Form examples: fields"
description: "Examples 8 to 10: every control, dependent fields, and a record pager."
template: reference
edition: free
related:
  - /admin/developer/forms/examples/
  - /admin/developer/forms/examples-layouts/
  - /admin/developer/forms/form-reference/
---

Three worked form definitions about controls, dependent fields and the record pager.

## 8. Every control, once

A settings screen that happens to use most of the field types: an image with an upload
endpoint, a colour picker, a date and a datetime, a number with bounds, an email, a
password, a sized textarea and a rich text editor.

```json title="Vendor_Module/view/adminhtml/form/vendor_theme_settings_edit.json"
{
  "id": "vendor_theme_settings_edit",
  "acl": "Vendor_Module::settings",
  "route": "vendor_module_settings_edit",
  "dataSource": {
    "provider": "vendor_module_settings.form",
    "config": {"identifierParam": "scope"}
  },
  "settings": {
    "title": "Storefront Settings",
    "identifierField": "scope",
    "backUrl": "vendor_module/settings/index",
    "saveUrl": "vendor_module/settings/save"
  },
  "fieldsets": {
    "branding": {
      "label": "Branding",
      "position": 10,
      "open": true,
      "fields": {
        "scope": {"type": "hidden", "position": 1},
        "logo_src": {
          "label": "Logo Image",
          "type": "image",
          "uploadUrl": "vendor_module/settings_fileUploader/save",
          "position": 10,
          "note": "Allowed file types: png, gif, jpg, jpeg, svg."
        },
        "accent_color": {
          "label": "Accent Colour",
          "type": "color",
          "default": "#4f46e5",
          "position": 20
        },
        "welcome_text": {
          "label": "Welcome Text",
          "type": "text",
          "placeholder": "Default welcome message",
          "position": 30
        }
      }
    },
    "campaign": {
      "label": "Campaign Window",
      "position": 20,
      "fields": {
        "active_from": {
          "label": "Live From",
          "type": "date",
          "position": 10,
          "note": "Leave empty to go live as soon as the banner is enabled."
        },
        "send_at": {
          "label": "Announce At",
          "type": "datetime",
          "position": 20
        },
        "sort_order": {
          "label": "Sort Order",
          "type": "number",
          "position": 30,
          "validation": {"min": 0, "max": 999}
        }
      }
    },
    "contact": {
      "label": "Contact",
      "position": 30,
      "fields": {
        "contact_email": {
          "label": "Contact Email",
          "type": "email",
          "required": true,
          "position": 10,
          "validation": {"required": true, "email": true}
        },
        "api_secret": {
          "label": "API Secret",
          "type": "password",
          "position": 20,
          "note": "Leave empty to keep the stored secret."
        },
        "head_includes": {
          "label": "Scripts and Style Sheets",
          "type": "textarea",
          "rows": 8,
          "full_width": true,
          "position": 30
        }
      }
    },
    "content": {
      "label": "Footer Content",
      "position": 40,
      "fields": {
        "footer_content": {
          "label": "Footer Content",
          "type": "wysiwyg",
          "rows": 20,
          "full_width": true,
          "position": 10
        }
      }
    }
  }
}
```

**Keys worth noticing**

- `validation.min` and `validation.max` on a `number` become the input's own `min` and
  `max` attributes as well as client and server rules. The template always adds the
  `number` rule on top.
- `uploadUrl` is the admin route a `file` or an `image` field uploads to. An `image` field
  also renders a preview of whatever is stored.
- `rows` sizes a `textarea` and a `wysiwyg`, defaulting to 5.
- A `hidden` field renders no row. It is the way to carry a scope or a type through the
  POST without showing it.
- `date` and `datetime` post in the admin locale's numeric format, so the receiving
  controller should parse rather than assume.
- An unknown `type` silently renders as `text`. A typo costs you a control, not a page.

:::caution[`step` is read but does not lint]
The `number` template reads a field-level `step` and defaults it to `1`. The schema has
no such property and every schema object is strict, so a definition declaring `step`
fails `bin/magento nebula:lint`. Express the bounds with `validation.min` and
`validation.max`, which do lint, and leave the step alone until the schema carries it.
:::

**Source:** `Nebula_Store/view/adminhtml/form/design_config_form.json`,
`Nebula_Theme/view/adminhtml/form/newsletter_queue_edit.json`,
`Nebula_User/view/adminhtml/form/admin_account_edit.json`,
`Nebula_System/view/adminhtml/form/variable_edit.json`. The `color` type has a
template and an Alpine component but no shipped form uses it yet.

## 9. Fields that depend on other fields

Three different problems that look alike. A field that must never change after the first
save is `disableOnEdit` when the controller does not need it, and `readonlyOnEdit` when it
does. A field that is meaningless while another field holds a particular value is
`disabledWhen`, which is re-evaluated live rather than only at render. A field whose option
list depends on the record is left to the data provider.

A `textarea` accepts `resetToConfig`, a config path. It adds a Reset to Default button that fills
the field with that default scope value.

```json title="Vendor_Module/view/adminhtml/form/vendor_attribute_edit.json"
{
  "id": "vendor_attribute_edit",
  "acl": "Vendor_Module::attribute",
  "route": ["vendor_module_attribute_new", "vendor_module_attribute_edit"],
  "dataSource": {
    "provider": "vendor_module_attribute.form",
    "config": {"identifierParam": "attribute_id"}
  },
  "settings": {
    "title": "Attribute",
    "identifierField": "attribute_id",
    "backUrl": "vendor_module/attribute/index",
    "saveUrl": "vendor_module/attribute/save",
    "deleteUrl": "vendor_module/attribute/delete"
  },
  "fieldsets": {
    "properties": {
      "label": "Properties",
      "position": 10,
      "open": true,
      "fields": {
        "attribute_code": {
          "label": "Attribute Code",
          "type": "text",
          "required": true,
          "disableOnEdit": true,
          "position": 10,
          "note": "Letters, digits and underscores. It cannot be changed once the attribute exists.",
          "validation": {"required": true, "maxLength": 30, "pattern": "/^[a-z][a-z0-9_]*$/"}
        },
        "source_code": {
          "label": "Source Code",
          "type": "text",
          "required": true,
          "readonlyOnEdit": true,
          "position": 20,
          "note": "Locked after the first save, but still posted, because the save controller looks the record up by it."
        },
        "frontend_input": {
          "label": "Input Type",
          "type": "select",
          "required": true,
          "disableOnEdit": true,
          "position": 30,
          "options": [
            {"value": "text", "label": "Text Field"},
            {"value": "select", "label": "Dropdown"},
            {"value": "price", "label": "Price"}
          ]
        },
        "price_type": {
          "label": "Dynamic Price",
          "type": "toggle",
          "trueValue": "0",
          "falseValue": "1",
          "default": "0",
          "position": 40,
          "note": "Stores 0 for dynamic, so the switch reads on when the value is 0."
        },
        "price": {
          "label": "Price",
          "type": "number",
          "position": 50,
          "disabledWhen": {"field": "price_type", "equals": "0"},
          "validation": {"min": 0},
          "note": "Disabled while Dynamic Price is on, and a disabled control is not posted."
        },
        "attribute_set_id": {
          "label": "Attribute Set",
          "type": "select",
          "optionsSource": "vendor_module.attribute_set",
          "position": 60,
          "note": "The provider narrows this list to the sets of the current entity through _options."
        }
      }
    }
  }
}
```

The last field's list is scoped by the provider, which returns it under the reserved
`_options` key alongside the record:

```php title="Model/DataProvider/AttributeFormDataProvider.php"
public function getData(array $config, array $params = []): array
{
    $entityId = $params['entityId'] ?? null;
    if ($entityId === null) {
        return [];
    }

    $attribute = $this->repository->getById((int) $entityId);

    return $attribute->getData() + [
        '_options' => [
            'attribute_set_id' => $this->setsForEntity($attribute->getEntityTypeId()),
        ],
        '_notices' => [
            ['type' => 'warning', 'message' => 'This attribute is used by 12 products.'],
        ],
    ];
}
```

**Keys worth noticing**

- `disabledWhen` takes exactly `field` and `equals`, both required, and compares as
  strings. It works for every field type.
- A disabled control is **not submitted**, which is usually the point. A price that must
  not post while dynamic pricing is on is the canonical case.
- `disableOnEdit` and `readonlyOnEdit` differ only in whether the value reaches the
  controller. Choose by asking what the save controller does with it.
- `_options` rows use the same shape an option source yields: `value` and `label`, plus an
  optional `depth` or `group` for an indented ladder. Keep an `optionsSource` on the field
  as well, because on a create page the provider has no record to scope to.
- `_notices` and `_can_delete` are the other two reserved provider keys. Every key the
  provider returns beginning with an underscore is an engine instruction rather than a
  field.
- There is no `dependencies` or `depends` key. Conditional enabling on a flat form is
  `disabledWhen` and nothing else.

**Source:** `Nebula_Theme/view/adminhtml/form/product_attribute_edit.json`,
`Nebula_Theme/view/adminhtml/form/inventory_source_form.json`,
`Nebula_Theme/view/adminhtml/form/catalog_product_edit.json`.

## 10. A record pager and the context around it

A record reached from a listing, from a product page and from a customer page all at once
wants two things: prev and next navigation along the listing's order, and enough context
to get back where it came from. `settings.pager` names a registered pager alias, and
`settings.contextParams` names the request params that ride along.

```json title="Nebula_Theme/view/adminhtml/form/review_product_edit.json"
{
  "id": "review_product_edit",
  "acl": "Magento_Review::reviews_all",
  "route": "review_product_edit",
  "dataSource": {
    "provider": "review.form",
    "config": {"identifierParam": "id"}
  },
  "settings": {
    "title": "Review",
    "titleField": "title",
    "identifierField": "id",
    "backUrl": "review/product/index",
    "saveUrl": "review/product/save",
    "deleteUrl": "review/product/delete",
    "pager": {
      "provider": "review",
      "editUrl": "review/product/edit",
      "idParam": "id"
    },
    "contextParams": ["ret", "productId", "customerId"]
  },
  "fieldsets": {
    "details": {
      "label": "Review Details",
      "position": 10,
      "open": true,
      "fields": {
        "status_id": {
          "label": "Status",
          "type": "select",
          "required": true,
          "optionsSource": "magento.review.status",
          "position": 10
        },
        "stores": {
          "label": "Visibility",
          "type": "multiselect",
          "required": true,
          "optionsSource": "nebula.store.view",
          "position": 20
        },
        "nickname": {"label": "Nickname", "type": "text", "required": true, "position": 30},
        "title": {"label": "Summary of Review", "type": "text", "required": true, "position": 40},
        "detail": {"label": "Review", "type": "textarea", "rows": 6, "required": true, "position": 50}
      }
    },
    "ratings": {
      "label": "Detailed Rating",
      "position": 20,
      "open": true,
      "renderer": "snippet.review_ratings"
    }
  }
}
```

**Keys worth noticing**

- `pager.provider` is an alias registered on `RecordPagerRegistry`, the same binding
  pattern as a data provider. An unknown alias yields no pager rather than an error.
- `idParam` defaults to `dataSource.config.identifierParam`, so it can usually be left out.
- The pager is skipped entirely on a new record, and again when the provider finds neither
  a previous nor a next id.
- `contextParams` are rendered as hidden inputs **and** appended to the prev and next
  links, which is what keeps "return to the product I came from" true after a save.
- `settings.readOnly` removes the pager's Save and Previous and Save and Next variants and
  leaves plain navigation.

:::note[`sidebarRenderer` is not part of this]
`settings.sidebarRenderer` is read by the EAV shell templates only. On a flat form the
key lints and renders nothing. See example 11 for where it applies.
:::

**Source:** `Nebula_Theme/view/adminhtml/form/review_product_edit.json`.
