---
title: "Form reference: fields"
description: "Every field key and field type a form definition may carry."
template: reference
edition: free
related:
  - /admin/developer/forms/form-reference/
  - /admin/developer/forms/form-reference-settings/
  - /admin/developer/forms/form-reference-validation-layout/
  - /admin/developer/forms/your-first-form/
---

The keys every field takes and the options of each field type.

<section class="panel">

## Fields

`fields` is a map of field key → field. The key is the record field, and, unless
`submitName` says otherwise, the POST name too.

| Key | Type | Default | What it does |
| --- | --- | --- | --- |
| `type` | string | `text` | Which control renders. See [Field types](#field-types). |
| `label` | string | field key | Row label. |
| `required` | boolean | `false` | Marks the row with `*`, and adds the client-side `required` rule on the types that carry one. **It does not add a server-side rule**, and on eight of the types it adds no client rule either. See [Validation](/admin/developer/forms/form-reference-validation-layout/#validation). |
| `position` | integer | `0` | Order of the fields inside the fieldset or section. |
| `note` | string | None | Help text under the control. |
| `default` | string/number/bool/null | None | Value used on a new record (merged under whatever the provider returns). |
| `disabled` | boolean | `false` | Renders the control disabled. A disabled control is not submitted. |
| `disableOnEdit` | boolean | `false` | Disabled only when editing an existing record. |
| `readonly` | boolean | `false` | Locks the control but still submits it. |
| `readonlyOnEdit` | boolean | `false` | Read-only only when editing an existing record, the right choice when the save controller needs the value in the POST. |
| `disabledWhen` | object | None | `{"field": "<other field>", "equals": "<value>"}`: disables this field while the other holds that value. Works for every field type. |
| `full_width` | boolean | `false` | The control spans the row instead of sitting in the value column. |
| `rows` | integer | `5` | Rows of a `textarea` or `wysiwyg`. |
| `placeholder` | string | None | Placeholder text. |
| `step` | string/number | `1` | Step of a `number` input. Read by the template, **rejected by the schema**. |
| `validation` | object | `{}` | Rule name → parameter. See [Validation](/admin/developer/forms/form-reference-validation-layout/#validation). |
| `options` | array | None | Inline options: `[{"value": …, "label": …}, …]`. |
| `optionsSource` | string | None | Registered option-source alias, used when `options` is absent. |
| `optionsMethod` | string | `toOptionArray` | Method called on that source. |
| `trueValue` | string | `1` | Value a `toggle` or `checkbox` stores when on, including a value that runs the other way to the label. |
| `falseValue` | string | `0` | Value it stores when off. |
| `toggleLabel` | string | None | Text rendered beside a **checkbox**. A `toggle` ignores it; its switch always reads Yes/No. |
| `submitName` | string | field key (prefixed) | Overrides the POST name entirely, prefix included. |
| `uploadUrl` | string | `theme/design_config_fileUploader/save` | AJAX upload endpoint for an `image` field. A `file` field ignores the key. |
| `renderer` | string | None | `snippet.<id>` or `Vendor_Module::x.phtml` rendered instead of the control. |
| `renderers` | array | None | Several of the same. Read by the engine, **rejected by the schema**. |
| `$remove` | boolean | None | In an overlay: deletes this field from the base definition. |

**Source:** `Nebula/backendForm/view/adminhtml/templates/form.phtml`,
`Nebula/backendForm/view/adminhtml/templates/field/_row.phtml`,
`Nebula/backendForm/view/adminhtml/templates/field/*.phtml`,
`Nebula/backendForm/Block/Form.php` (`getFieldOptions()`).

Option precedence is: the provider's `_options` for this field key, then inline
`options`, then `optionsSource`. Declaring a source as well as relying on the provider
is worth doing, on a create page the provider has no record to scope to.

An option row is `{"value": …, "label": …}` plus four optional keys:

| Key | Read by | What it does |
| --- | --- | --- |
| `depth` | `select`, `multiselect` | Indent level. `select` prefixes two non-breaking spaces per level; on a `multiselect` any row carrying it switches the field into tree mode. |
| `group` | `select`, `multiselect` | `true` makes the row a non-selectable header, and also switches a `multiselect` into tree mode. A header row may carry a null value; a leaf may not, and a valueless leaf is dropped. |
| `disabled` | `select` | `true` renders a disabled `<option>`: visible, listed, not choosable. |
| `all` | `multiselect` | `true` marks the row as the "all of them" sentinel. Selecting it clears the specific rows, and selecting a specific row clears it. |

The shipped `nebula.store.view` source uses three of them: its first row is
`{"value": "0", "label": "All Store Views", "depth": 0, "all": true}`, and the website
and store-group rows above each store view are `group` headers.

### Field types

Sixteen types ship with the form layer, and a module may contribute more through
[custom field renderers](/admin/developer/extending/extension-points-rendering/#form-field-types). A type a module
registers through `RendererPool` lints since 2026-09-13, the schema accepts any lower-case
identifier beside the built-in enum. An unknown type, one no renderer answers, silently renders
as `text`.

`text`, single-line input.

```json
{"identifier": {"label": "URL Key", "type": "text", "required": true, "position": 20}}
```

`textarea`, multi-line input; `rows` sizes it.

```json
{"description": {"label": "Description", "type": "textarea", "rows": 8, "position": 30}}
```

`select`, one choice. Sources carrying `depth` / `group` render as an indented ladder
with non-selectable headers.

```json
{"page_layout": {"label": "Layout", "type": "select", "optionsSource": "magento.cms.page.layout", "position": 40}}
```

`multiselect`, several choices; posts as `name[]`.

```json
{"store_id": {"label": "Store View", "type": "multiselect", "optionsSource": "nebula.store.view", "required": true, "position": 50}}
```

`checkbox`, a single boolean box.

```json
{"use_default": {"label": "Use Default", "type": "checkbox", "trueValue": "1", "falseValue": "0", "position": 60}}
```

`toggle`, a Yes/No switch; the usual control for a status flag.

```json
{"is_active": {"label": "Enable Block", "type": "toggle", "position": 30}}
```

`color`, a colour picker.

```json
{"accent": {"label": "Accent", "type": "color", "default": "#4f46e5", "position": 70}}
```

`email`, an email input; pair it with the `email` validation rule.

```json
{"email": {"label": "Email", "type": "email", "required": true, "validation": {"required": true, "email": true}, "position": 10}}
```

`number`, a numeric input; `step` and `validation.min` / `validation.max` become the
input's own attributes.

```json
{"sort_order": {"label": "Sort Order", "type": "number", "step": "1", "validation": {"min": 0}, "position": 80}}
```

`file`, a native file input. It reads no field keys of its own, and it has no AJAX
upload: the binary rides the normal POST to `settings.saveUrl`, and the receiving
controller reads it from `$_FILES` under the field's POST name.

```json
{"import_rates_file": {"label": "CSV File", "type": "file", "position": 10}}
```

A form holding a `file` or an `image` field is rendered with
`enctype="multipart/form-data"`.

`date`, a date picker that posts in the admin locale's numeric format.

```json
{"from_date": {"label": "From", "type": "date", "position": 20}}
```

`datetime`, the same, with a time part.

```json
{"starts_at": {"label": "Starts", "type": "datetime", "position": 30}}
```

`password`, a masked input.

```json
{"current_password": {"label": "Current Password", "type": "password", "position": 90}}
```

`hidden`, a value carried through the POST with no row rendered.

```json
{"store_type": {"type": "hidden", "default": "website"}}
```

`image`, an image upload with a preview. The file is uploaded to `uploadUrl` the
moment it is chosen, and only the returned tmp path is submitted with the form, in the
`field[0][file]` / `[name]` / `[url]` shape the design-config backend models read.
Leaving `uploadUrl` out does not disable the upload; it points it at
`theme/design_config_fileUploader/save`, which belongs to another module. Name your own
endpoint.

```json
{"logo": {"label": "Logo", "type": "image", "uploadUrl": "nebulaskin/image/upload", "position": 10}}
```

`wysiwyg`, the rich-text editor, through the configured WYSIWYG renderer.

```json
{"content": {"label": "Content", "type": "wysiwyg", "rows": 20, "full_width": true, "position": 20}}
```

### There is no repeatable-rows field

The field `type` enum in `form.schema.json` is closed at the sixteen types above plus
`pagebuilder`, a leftover of the removed `Nebula_PageBuilder` that no module registers
and that renders as a text input. Nothing in it repeats a row, so a `dynamic_rows` has no
counterpart and a ported one becomes a custom control. The supported way to build it is a snippet that
registers itself as one model:

1. **Declare the row collection as an ordinary field key** in `fieldsets` (or name it in
   the `layout` tree) and give it `"renderer": "snippet.<id>"`. Declaring it matters
   beyond rendering: on the generic save route `AllowedFieldsCollector` drops every
   posted key the definition does not declare.
2. **Hold the rows in one Alpine component.** `x-data` on the snippet's root, `x-for`
   over the rows, add and remove methods on the component. The shipped precedent is the
   product custom-options snippet,
   `Nebula_Theme::eav/snippet/custom_options.phtml`, which is worth reading
   before writing your own.
3. **Register that component as a single model**, with
   `Alpine.store('nebulaModels').register('section:<key>', this)` in `init()` and
   `unregister` on destroy. The contract is `serialize()` returning
   `[{name: 'options[0][title]', value: …}, …]` and an optional `validate()` returning a
   boolean. On Save the form calls `validateAll()` and then `serializeAll()`, which
   writes each pair into the native `<form>` as a hidden input, so a core controller
   doing `setData($request->getPostValue())` receives the nested array unchanged.
4. **Put the row-level checks in two places.** The `validation` rules are per-field
   scalar rules; none of them understands an array of rows, and `required` on one only
   sees that the array is non-empty. Check the rows in the model's `validate()` for the
   message under the field, and again in the receiving controller for the guarantee.

See [Snippets](/admin/developer/snippets/) for what the renderer receives and how a snippet id
is registered.

</section>
