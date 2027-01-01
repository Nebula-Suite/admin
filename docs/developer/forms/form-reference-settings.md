---
title: "Form reference: settings and fieldsets"
description: "The settings key, toolbar buttons and the fieldsets of a form definition."
template: reference
edition: free
related:
  - /admin/developer/forms/form-reference/
  - /admin/developer/forms/form-reference-fields/
  - /admin/developer/forms/form-reference-validation-layout/
  - /admin/developer/forms/your-first-form/
---

Titles, URLs, buttons and the fieldsets that group fields, as the engine reads them.

<section class="panel">

## settings

| Key | Type | Default | What it does |
| --- | --- | --- | --- |
| `title` | string | None | Static part of the page heading. |
| `titleField` | string | *candidates* | Record field whose value titles the page. Without it the shell tries `title`, `name`, `identifier`, `code`, `subject`, `rule_name`, `page_title`. |
| `saveUrl` | string | `*/*/save` | Route the form POSTs to. The identifier param and any `hiddenParams` are injected into it. |
| `backUrl` | string | `*/*/` | Route the Back button navigates to. |
| `backUrlParams` | object | `{}` | `url param → record field`, for records whose Back is a parent rather than a listing. |
| `deleteUrl` | string | None | Route the Delete button posts to. Absent means no Delete button; the button also disappears when the provider returns `_can_delete: false`. |
| `deleteParam` | string | `identifierParam` | Param name the delete controller reads the id under, when it differs from the edit route's. |
| `identifierField` | string | `identifierParam` | Name of the hidden POST field carrying the record id (`page_id`, `customer[entity_id]`, …). Native save controllers call `setData(getPostValue())`, so without this an edit silently becomes an insert. |
| `identifierParam` | string | None | A **partial** legacy fallback, and not the one that loads the record. See the warning below. |
| `fieldPrefix` | string | None | Wraps every field name as `prefix[key]`. |
| `hiddenParams` | array&lt;string&gt; | `[]` | Request params copied onto the save URL. Falls back to the record when the request has no value, mapping `type → type_id` and `set → attribute_set_id`. |
| `hiddenInputs` | object | `{}` | Extra hidden inputs: `name → source`. `literal:foo` is the raw string; `array:field` comma-splits the value, but the shell casts every hidden value to a string, so the split never reaches the POST; anything else is read from the request param of that name, else from the record field it names. |
| `layout` | string | `single` | Only `two-column` changes anything; see [Two-column fieldsets](#two-column-fieldsets). |
| `pager` | object | None | Record pager (prev/next): `{provider, editUrl, idParam}`. `provider` is a registered pager alias; `idParam` defaults to `dataSource.config.identifierParam`. |
| `contextParams` | array&lt;string&gt; | `[]` | Request params rendered as hidden inputs and carried on the pager links, so context survives a save (`ret`, `customerId`, …). |
| `readOnly` | boolean | `false` | Drops Save, Save & Continue, Delete and the pager's save variants. Chrome only, fields still need their own `readonly`. |
| `saveLabel` | string | `Save` | Label of the primary submit, for pages whose action has a name of its own ("Import Tax Rates"). |
| `saveAndContinue` | boolean | `true` | `false` removes Save & Continue, for a form that performs an action rather than editing a record. |
| `singleton` | boolean | `false` | The record always exists and has no id (Account Setting). Stops the shell titling it "New …" and hiding Delete. |
| `chrome` | boolean | `true` | `false` suppresses the form's own action bar, for a form mounted inside a panel that draws its own. |
| `buttons` | array | `[]` | Extra toolbar buttons. See [Buttons](#buttons). |
| `sidebarRenderer` | string | None | A `snippet.<id>` rendered as the shell's sidebar. Read by EAV shell templates. |
| `template` | string | None | Alternative block template. Read by the EAV block only. |

**Source:** `Nebula/backendForm/Block/Form.php`,
`Nebula/backendForm/Model/Form/HiddenInputResolver.php`,
`Nebula/backendForm/Model/Form/PagerResolver.php`,
`Nebula/backendForm/view/adminhtml/templates/form.phtml`,
`Nebula/backendForm/view/adminhtml/templates/form-shell.phtml`.

:::caution[`settings.identifierParam` does not load the record]
`Block\Form::getEntityId()` reads the id from `dataSource.config.identifierParam`
and nothing else, falling back to `id`. A flat form that names the param under
`settings` only never finds the id, so the provider is asked with a null id and
every edit renders as a create, titled "New …". The key is still read for three
narrower jobs: the name of the hidden id input, the param on the save URL, and,
ahead of `dataSource.config`, a custom button's `idParam`. Declare
`dataSource.config.identifierParam` on every flat form. On an EAV form it is a
genuine fallback; `Block\EavForm` reads both.
:::

### Buttons

```json
{
  "settings": {
    "buttons": [
      {
        "label": "Delete Website",
        "url": "adminhtml/system_store/deleteWebsitePost",
        "method": "post",
        "idParam": "item_id",
        "class": "danger",
        "confirmTitle": "Delete this website?",
        "confirm": "Its stores and store views go with it. This cannot be undone."
      }
    ]
  }
}
```

| Key | Type | Default | What it does |
| --- | --- | --- | --- |
| `label` | string | None | **Required.** A button with no label is dropped. |
| `url` | string | None | Route for a link or a bare POST. Required unless `submitsForm` or `emits` is set. |
| `submitsForm` | boolean | `false` | Retargets the edit form itself at `action`, for a controller that needs the posted fields. |
| `action` | string | None | Route a `submitsForm` button posts the form to. |
| `emits` | string | None | A client-side button: it posts nothing and navigates nowhere, it dispatches this DOM event on `window`. Constrained to `^[a-z][a-z0-9-]*$`. A button that emits cannot also submit. |
| `target` | `window` \| `modal` | `window` | `modal` lands a `submitsForm` post in an iframe inside a dialog (a preview). Ignored without `submitsForm`. |
| `method` | `get` \| `post` | `get` | A POST button builds a synthetic form carrying the form key and the record id. |
| `class` | `primary` \| `danger` \| `ghost` | `ghost` | Visual weight. `danger` also marks the confirmation as destructive. |
| `confirm` | string | None | Confirmation body shown before the button acts. |
| `confirmTitle` | string | None | Confirmation heading. |
| `confirmText` | string | `Delete` for `danger`, else `Confirm` | Label of the confirmation's action button. |
| `idParam` | string | `identifierParam` | Param the record id rides under. A `submitsForm` button posts the id as a field instead. |
| `showWhen` | `always` \| `new` \| `existing` | `existing` | When the button appears. |
| `acl` | string | *shown* | Optional resource; the button is hidden from roles without it. |
| `ifConfig` | string | None | Show the button only when this config flag is on (default scope). |
| `unlessConfig` | string | None | Show the button only when this config flag is off. |

**Source:** `Nebula/backendForm/Model/Form/CustomButtonResolver.php`.

</section>

<section class="panel">

## fieldsets

`fieldsets` is a **map** of fieldset key → fieldset. Every form needs it: even a form
that arranges itself with a `layout` tree takes its field configuration from here.

| Key | Type | Default | What it does |
| --- | --- | --- | --- |
| `label` | string | None | Panel title. A fieldset with no label renders as a plain card instead of a collapsible panel. |
| `position` | integer | `0` | Order of the fieldsets. |
| `open` | boolean | `true` | Whether a titled panel starts expanded. |
| `fields` | object (map) | `{}` | Field key → field definition. See [Fields](/admin/developer/forms/form-reference-fields/#fields). |
| `renderer` | string | None | `snippet.<id>` or `Vendor_Module::x.phtml` rendered as (or above) the panel body. |
| `renderers` | array&lt;string&gt; | None | Several of the same. Read by the engine, **rejected by the schema**. |
| `rule_type` | `catalog`/`cart`/`sales`/`sales_actions` | `catalog` | Which condition tree the `rule_conditions` snippet builds. Read nowhere else. See [Rule condition fieldsets](#rule-condition-fieldsets). |
| `column` | `left`/`right`/`third`/`full` | `full` | Legacy two-column placement. |
| `row` | string | None | Groups fieldsets sharing the same value into one row. |
| `width` | string | *equal split* | Tailwind fraction for this fieldset inside its row: `1/2`, `1/3`, `2/3`, `1/4`, `3/4`. |

**Source:** `Nebula/backendForm/Block/Form.php` (`getFieldsets()`),
`Nebula/backendForm/Model/Form/FieldsetLayoutBuilder.php`,
`Nebula/backendForm/view/adminhtml/templates/form.phtml`.

The fieldset's map key is carried forward as `name`, so a renderer can identify it.

### Rule condition fieldsets

A fieldset whose `renderer` is `snippet.rule_conditions` draws a price-rule condition
tree, and `rule_type` picks which vocabulary that tree offers. The schema allows the key
on a layout node too, for a form that arranges itself with a `layout` tree.

| `rule_type` | Root condition | Binds to | Posts as |
| --- | --- | --- | --- |
| `catalog` | `Magento\CatalogRule\Model\Rule\Condition\Combine` | `conditions_serialized` | `rule[conditions][…]` |
| `sales` | `Magento\SalesRule\Model\Rule\Condition\Combine` | `conditions_serialized` | `rule[conditions][…]` |
| `sales_actions` | `Magento\SalesRule\Model\Rule\Condition\Product\Combine` | `actions_serialized` | `rule[actions][…]` |
| `cart` | *falls through to `catalog`* | `conditions_serialized` | `rule[conditions][…]` |

The separate binding is what lets one cart-rule form carry both trees. The shipped cart
price rule does exactly that: one fieldset declares `sales`, the other `sales_actions`,
and they serialise into different columns. `cart` is accepted by the schema but has no
branch of its own, so treat it as a synonym for `catalog` rather than a cart vocabulary.

```json title="fieldsets, from the shipped cart price rule"
{
  "conditions": {"label": "Conditions", "renderer": "snippet.rule_conditions",
                 "rule_type": "sales", "position": 17, "open": true, "fields": {}},
  "apply_to":   {"label": "Apply the rule only to cart items matching the following conditions.",
                 "renderer": "snippet.rule_conditions",
                 "rule_type": "sales_actions", "position": 30, "open": true, "fields": {}}
}
```

**Source:** `Nebula/backendComponent/ViewModel/RuleEditor.php`,
`Nebula/backendComponent/view/adminhtml/templates/snippet/rule_editor.phtml`.

### Two-column fieldsets

`settings.layout: "two-column"` turns on the row builder. Two dialects coexist:

```json
{
  "settings": {"layout": "two-column"},
  "fieldsets": {
    "general": {"label": "General", "row": "top", "width": "3/4", "position": 10,
                "fields": {"title": {"label": "Title", "type": "text"}}},
    "status":  {"label": "Status",  "row": "top", "width": "1/4", "position": 20,
                "fields": {"is_active": {"label": "Enabled", "type": "toggle"}}},
    "seo":     {"label": "SEO", "position": 30, "fields": {}}
  }
}
```

- `row` + `width` is the expressive one: any number of rows, any widths.
- `column: left|right|third` is the legacy one: one row of two or three equal columns.
- A fieldset with neither stacks full width, under the rows.

Any other value of `settings.layout` (including `one-column` and `three-column`, which
the schema accepts) leaves the fieldsets as a single stack.

</section>
