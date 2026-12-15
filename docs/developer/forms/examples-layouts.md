---
title: "Form examples: layouts"
description: "Examples 1 to 3: a flat form, two columns and the layout tree."
template: reference
edition: free
related:
  - /admin/developer/forms/examples/
  - /admin/developer/forms/examples-fields/
  - /admin/developer/forms/form-reference/
---

Three worked form definitions that cover fieldsets, columns and the layout tree.

## 1. A flat form with several fieldsets

The starting shape. Three fieldsets, the first two open and the third collapsed, ordered
by `position`. It carries a select with its options written inline, a select and a
multiselect that name a registered option source, and a toggle whose stored values are not
1 and 0.

```json title="Vendor_Module/view/adminhtml/form/vendor_promo_edit.json"
{
  "id": "vendor_promo_edit",
  "acl": "Vendor_Module::promo",
  "route": ["vendor_module_promo_edit", "vendor_module_promo_new"],
  "dataSource": {
    "provider": "vendor_module_promo.form",
    "config": {
      "identifierParam": "promo_id"
    }
  },
  "settings": {
    "title": "Promotion",
    "titleField": "title",
    "identifierField": "promo_id",
    "backUrl": "vendor_module/promo/index",
    "saveUrl": "vendor_module/promo/save",
    "deleteUrl": "vendor_module/promo/delete"
  },
  "fieldsets": {
    "general": {
      "label": "General",
      "position": 10,
      "open": true,
      "fields": {
        "title": {
          "label": "Title",
          "type": "text",
          "required": true,
          "placeholder": "Spring Sale",
          "position": 10,
          "validation": {"required": true, "maxLength": 255}
        },
        "url_key": {
          "label": "URL Key",
          "type": "text",
          "required": true,
          "position": 20,
          "note": "Relative URL of the page, for example 'spring-sale'.",
          "validation": {"required": true, "pattern": "/^[a-z0-9\\-]+$/"}
        },
        "is_active": {
          "label": "Enabled",
          "type": "toggle",
          "default": "1",
          "position": 30
        },
        "store_id": {
          "label": "Store View",
          "type": "multiselect",
          "optionsSource": "nebula.store.view",
          "required": true,
          "position": 40
        }
      }
    },
    "targeting": {
      "label": "Targeting",
      "position": 20,
      "open": false,
      "fields": {
        "display_mode": {
          "label": "This page shows",
          "type": "select",
          "default": "both",
          "position": 10,
          "options": [
            {"value": "content", "label": "Content only"},
            {"value": "products", "label": "Products only"},
            {"value": "both", "label": "Content and products"}
          ]
        },
        "page_layout": {
          "label": "Layout",
          "type": "select",
          "optionsSource": "magento.cms.page.layout",
          "default": "1column",
          "position": 20
        },
        "merge_on_conflict": {
          "label": "Merge existing promotions",
          "type": "toggle",
          "toggleLabel": "Merge on conflict",
          "trueValue": "true",
          "falseValue": "false",
          "position": 30,
          "note": "The save controller reads the string 'true', so the switch stores words rather than 1 and 0."
        }
      }
    },
    "content": {
      "label": "Content",
      "position": 30,
      "open": true,
      "fields": {
        "content": {
          "label": "Page Content",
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

- `route` takes a list, so one definition serves both the create and the edit action. No
  layout XML is needed once a form claims a route.
- `open: false` collapses a titled fieldset on load. A fieldset with no `label` renders as
  a plain card and cannot collapse at all.
- `default` is merged **under** whatever the data provider returns, so it only shows up on
  a record the provider knows nothing about.
- `options` wins over `optionsSource` when both are present, and a provider's `_options`
  for the field wins over both.
- `trueValue` and `falseValue` are compared as strings. They are what lets a switch stand
  for a value that runs the other way to its label.
- `full_width` moves the label above the control. Use it for anything wide: a rich text
  editor, a long textarea, a snippet-rendered panel.

**Source:** `Nebula_Theme/view/adminhtml/form/cms_block_edit.json`,
`Nebula_LandingPage/view/adminhtml/form/nebula_landing_page_edit.json`,
`Nebula_Theme/view/adminhtml/form/search_synonyms_edit.json`.

## 2. Two columns

`settings.layout: "two-column"` turns on the row builder. Fieldsets sharing a `row` value
render side by side, and `width` gives each one its share. A fieldset with no `row` stacks
full width underneath. Nothing else changes: the fields, their types and their order are
declared exactly as in example 1.

```json title="Vendor_Module/view/adminhtml/form/vendor_article_edit.json"
{
  "id": "vendor_article_edit",
  "acl": "Vendor_Module::article",
  "route": "vendor_module_article_edit",
  "dataSource": {
    "provider": "vendor_module_article.form",
    "config": {
      "identifierParam": "article_id"
    }
  },
  "settings": {
    "title": "Article",
    "identifierField": "article_id",
    "backUrl": "vendor_module/article/index",
    "saveUrl": "vendor_module/article/save",
    "deleteUrl": "vendor_module/article/delete",
    "layout": "two-column"
  },
  "fieldsets": {
    "general": {
      "label": "General",
      "position": 10,
      "open": true,
      "row": "top",
      "width": "3/4",
      "fields": {
        "title": {"label": "Article Title", "type": "text", "required": true, "position": 10},
        "identifier": {"label": "URL Key", "type": "text", "required": true, "position": 20},
        "is_active": {"label": "Enabled", "type": "toggle", "position": 30},
        "store_id": {
          "label": "Store View",
          "type": "multiselect",
          "optionsSource": "nebula.store.view",
          "required": true,
          "position": 40
        }
      }
    },
    "design": {
      "label": "Design",
      "position": 10,
      "row": "top",
      "width": "1/4",
      "fields": {
        "page_layout": {
          "label": "Layout",
          "type": "select",
          "optionsSource": "magento.cms.page.layout",
          "position": 10
        }
      }
    },
    "seo": {
      "label": "Search Engine Optimization",
      "position": 20,
      "row": "seo",
      "width": "1/2",
      "fields": {
        "meta_title": {"label": "Meta Title", "type": "text", "position": 10},
        "meta_keywords": {"label": "Meta Keywords", "type": "textarea", "position": 20},
        "meta_description": {"label": "Meta Description", "type": "textarea", "rows": 3, "position": 30}
      }
    },
    "seo_preview": {
      "label": "Google Preview",
      "position": 20,
      "row": "seo",
      "width": "1/2",
      "renderer": "snippet.seo_preview",
      "entity_type": "cms_page",
      "entity_noun": "article",
      "title_field": "title",
      "url_field": "identifier",
      "title_placeholder": "Article Title",
      "url_placeholder": "article-url"
    },
    "content": {
      "label": "Content",
      "position": 30,
      "open": true,
      "fields": {
        "content_heading": {"label": "Content Heading", "type": "text", "position": 10},
        "content": {"label": "Content", "type": "wysiwyg", "full_width": true, "position": 20}
      }
    }
  }
}
```

**Keys worth noticing**

- `row` is an arbitrary key. Any number of rows is possible, and the two fieldsets in
  `row: "top"` are a 3/4 and a 1/4 rather than an even split.
- Only `1/2`, `1/3`, `2/3`, `1/4` and `3/4` map to a width class. Any other fraction
  renders full width.
- `column: "left" | "right" | "third"` is the older dialect for the same idea and is still
  read. It gives one row of equal columns and nothing more, so prefer `row` and `width`.
- `settings.layout` also accepts `one-column` and `three-column`. Neither changes anything;
  only `two-column` turns the row builder on.
- A fieldset with a `renderer` and no `fields` hands its whole body to a snippet. The extra
  keys beside `renderer` here are read by `snippet.seo_preview` itself.

**Source:** `Nebula_Theme/view/adminhtml/form/cms_page_edit.json`.

## 3. The layout tree

The second dialect. `layout` is a tree of `tabs`, `row`, `column` and `section` nodes that
arranges fields; `fieldsets` still declares them. A section names its fields as a list of
keys, and a section's `children` may mix a `fields` node with a `snippet` node so custom
markup sits among the inputs. Every node carries an `id`, which is what an overlay from
another module merges onto.

```json title="Vendor_Module/view/adminhtml/form/vendor_article_edit_tabs.json"
{
  "id": "vendor_article_edit_tabs",
  "acl": "Vendor_Module::article",
  "dataSource": {
    "provider": "vendor_module_article.form",
    "config": {"identifierParam": "article_id"}
  },
  "settings": {
    "title": "Article",
    "identifierField": "article_id",
    "backUrl": "vendor_module/article/index",
    "saveUrl": "vendor_module/article/save",
    "deleteUrl": "vendor_module/article/delete"
  },
  "fieldsets": {
    "general": {
      "label": "General",
      "position": 10,
      "fields": {
        "title": {"label": "Article Title", "type": "text", "required": true, "position": 10},
        "identifier": {"label": "URL Key", "type": "text", "required": true, "position": 20},
        "is_active": {"label": "Enabled", "type": "toggle", "position": 30},
        "store_id": {
          "label": "Store View",
          "type": "multiselect",
          "optionsSource": "nebula.store.view",
          "required": true,
          "position": 40
        },
        "page_layout": {
          "label": "Layout",
          "type": "select",
          "optionsSource": "magento.cms.page.layout",
          "position": 50
        }
      }
    },
    "seo": {
      "label": "Search Engine Optimization",
      "position": 20,
      "fields": {
        "meta_title": {"label": "Meta Title", "type": "text", "position": 10},
        "meta_description": {"label": "Meta Description", "type": "textarea", "rows": 3, "position": 20}
      }
    },
    "content": {
      "label": "Content",
      "position": 30,
      "fields": {
        "content_heading": {"label": "Content Heading", "type": "text", "position": 10},
        "content": {"label": "Content", "type": "wysiwyg", "full_width": true, "position": 20}
      }
    }
  },
  "layout": [
    {
      "id": "vendor_article_tabs",
      "type": "tabs",
      "children": [
        {
          "id": "general_tab",
          "label": "General",
          "children": [
            {
              "id": "general_row",
              "type": "row",
              "children": [
                {
                  "id": "general_left",
                  "type": "column",
                  "width": "3/4",
                  "children": [
                    {
                      "id": "general_section",
                      "type": "section",
                      "label": "General",
                      "fields": ["title", "identifier", "is_active", "store_id"]
                    }
                  ]
                },
                {
                  "id": "general_right",
                  "type": "column",
                  "width": "1/4",
                  "children": [
                    {
                      "id": "design_section",
                      "type": "section",
                      "label": "Design",
                      "fields": ["page_layout"]
                    }
                  ]
                }
              ]
            }
          ]
        },
        {
          "id": "seo_tab",
          "label": "SEO",
          "children": [
            {
              "id": "seo_row",
              "type": "row",
              "children": [
                {
                  "id": "seo_left",
                  "type": "column",
                  "width": "1/2",
                  "children": [
                    {
                      "id": "seo_section",
                      "type": "section",
                      "label": "Search Engine Optimization",
                      "children": [
                        {"type": "fields", "fields": ["meta_title", "meta_description"]},
                        {"type": "snippet", "renderer": "snippet.vendor_article_checklist"}
                      ]
                    }
                  ]
                },
                {
                  "id": "seo_right",
                  "type": "column",
                  "width": "1/2",
                  "children": [
                    {
                      "id": "seo_preview_section",
                      "type": "section",
                      "label": "Google Preview",
                      "renderer": "snippet.seo_preview",
                      "entity_type": "cms_page",
                      "entity_noun": "article",
                      "title_field": "title",
                      "url_field": "identifier",
                      "title_placeholder": "Article Title",
                      "url_placeholder": "article-url"
                    }
                  ]
                }
              ]
            }
          ]
        },
        {
          "id": "content_tab",
          "label": "Content",
          "children": [
            {
              "id": "content_section",
              "type": "section",
              "label": "Content",
              "fields": ["content_heading", "content"]
            }
          ]
        }
      ]
    }
  ]
}
```

**Keys worth noticing**

- A tab is a child of a `tabs` node with a `label` and `children`. It needs no `type` of
  its own; the renderer reads the children of a `tabs` node as tabs whatever they say.
- A section's `fields` is a list of **keys**, not field definitions. The configuration
  stays in `fieldsets`, and a field named by no node simply does not render.
- Fields inside a section are ordered by their own `position`, not by the order of the
  list.
- `condition` on a flat form's layout node is accepted by the schema and ignored by the
  renderer. It is evaluated on EAV forms only. Use `disabledWhen` on the fields instead.
- There is no `overrides` key on a flat form. It belongs to EAV definitions, where the
  fields come from attribute metadata rather than from the file.

:::caution[`open` on a layout section does not lint]
The flat form template reads `open` on a section and the schema has no such property,
so a definition that sets it fails `nebula:lint`. A titled section starts open either
way, which is what `open: true` would have asked for.
:::

**Source:** `Nebula_Theme/view/adminhtml/form/cms_page_edit_tabs.json`.
