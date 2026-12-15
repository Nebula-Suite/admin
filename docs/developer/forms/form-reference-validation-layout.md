---
title: "Form reference: validation and layout tree"
description: "The validation rules a field may carry and the layout tree that arranges fields."
template: reference
edition: free
related:
  - /admin/developer/forms/form-reference/
  - /admin/developer/forms/form-reference-settings/
  - /admin/developer/forms/form-reference-fields/
  - /admin/developer/forms/your-first-form/
---

Rule names and parameters, then the layout tree that arranges the fields.

<section class="panel">

## Validation

There are two validators, and they read different keys.

**Client-side** rules come from `data-validate` attributes the field templates emit and
run in the browser before the form submits: `required`, `number`, `min`, `max`,
`minLength`, `maxLength`, `email`, `pattern`. Which of them actually runs depends on the
control:

| Types | `validation` rules | `required: true` |
| --- | --- | --- |
| `text`, `password`, `email`, `number`, `textarea`, `select`, `date`, `datetime`, `wysiwyg` | run | runs |
| `multiselect`, `color` | run | ignored |
| `toggle`, `checkbox`, `file`, `image`, `hidden` | ignored | ignored |

The first group writes `data-validate` and the shared validator owns the rules. The
second writes no attribute and hands its `validation` object to the Alpine component
instead, which runs the declared rules but knows nothing of a bare `required` flag, so
declare `"validation": {"required": true}` on those. The third group runs neither, for
two different reasons. A `toggle` does hand its `validation` object to the Alpine
component, but the component finds its rules by reading the first input, select or
textarea inside the control, and a toggle renders a button and a label instead, so the
rules are never read. The rest never pass `validation` to the component at all. In this
whole group `required` only draws the asterisk, and on a `hidden` field not even that,
since it renders no row at all. The shipped tax-rate import form declares
`"required": true` on a `file` field: the asterisk appears and nothing enforces it.
Enforce those in the receiving controller.

**Server-side** rules come from `validation` only, and are applied by
`Nebula\Form\Model\Validator`: `required`, `minLength`, `maxLength`, `pattern`,
`min`, `max`, `email`, and `custom` (an FQCN implementing `FieldValidatorInterface`).

| Rule | Client | Server | Parameter |
| --- | --- | --- | --- |
| `required` | yes | yes | `true` |
| `minLength` / `maxLength` | yes | yes | integer |
| `min` / `max` | yes | yes | number |
| `email` | yes | yes | `true` |
| `pattern` | yes | yes | regex string |
| `number` | yes | no | `true` |
| `custom` | no | yes | validator FQCN |

:::caution[Two things to know before you rely on a rule]
1. **Field-level `required: true` is a client rule at best.** The server validator
   reads `validation` and nothing else, and eight of the seventeen control types
   ignore the flag on the client too, so a required field that must be enforced
   anywhere declares `"validation": {"required": true}` as well.
2. **Server validation runs on the generic save route only.** It executes when the
   form posts to `nebula/form/save` (or is checked through `nebula/form/validate`).
   A form whose `settings.saveUrl` points at a core Magento controller,
   `cms/block/save`, `customer/index/save`, never reaches it, and that
   controller's own validation is what applies.
:::

```json
{
  "identifier": {
    "label": "URL Key",
    "type": "text",
    "required": true,
    "validation": {"required": true, "maxLength": 100, "pattern": "/^[a-z0-9\\-]+$/"},
    "position": 20
  }
}
```

**Source:** `Nebula/backendForm/Model/Validator.php`,
`Nebula/backendForm/Controller/Adminhtml/Form/Save.php`,
`Nebula/backendForm/Controller/Adminhtml/Form/Validate.php`.

</section>

<section class="panel">

## The layout tree

A form may replace the fieldset stack with a `layout` tree. The tree arranges fields;
it does not configure them, every field key it names must still be declared under
`fieldsets.*.fields`.

| Node type | Keys read | What it does |
| --- | --- | --- |
| `row` | `children` | A horizontal band. Each child renders inside its own column div. |
| `column` | `width`, `children` | A column inside a row. `width` is `3/4`, `1/4`, `2/3`, `1/3` or `1/2`; anything else is full width. |
| `tabs` | `id`, `children` | A tab strip. Each child is a tab with `label`, `id` and `children`. |
| `section` | `label`, `open`, `fields`, `renderer`, `children` | A panel. `fields` is a **list of field keys**; `children` may hold `{"type": "fields", "fields": [...]}` and `{"type": "snippet", "renderer": "snippet.<id>"}` nodes. A titled section is a collapsible `<details>`; an untitled one is a plain card. |

Any other `type` renders nothing. Fields inside a section are ordered by their own
`position`.

**Source:** `Nebula/backendForm/view/adminhtml/templates/form.phtml`.

:::caution[`condition` is not evaluated here]
`condition` on a layout node is honoured on **EAV** forms only. On a flat form the
key is accepted by the schema, carried through the merge, and ignored at render,
every node is drawn. Use `disabledWhen` on the fields, or split the screen.
:::

`open` on a layout section is read by the template but **rejected by the schema**; a
titled section defaults to open either way.

```json
{
  "layout": [
    {
      "id": "cms_page_edit_tabs",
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
                    {"id": "general_section", "type": "section", "label": "General",
                     "fields": ["title", "identifier", "is_active", "store_id"]}
                  ]
                },
                {
                  "id": "general_right",
                  "type": "column",
                  "width": "1/4",
                  "children": [
                    {"id": "design_section", "type": "section", "label": "Design",
                     "fields": ["page_layout"]}
                  ]
                }
              ]
            }
          ]
        }
      ]
    }
  ]
}
```

</section>
