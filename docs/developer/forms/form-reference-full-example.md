---
title: "Form reference: full example and schema gaps"
description: "A complete form definition, and what the schema and the engine disagree on."
template: reference
edition: free
related:
  - /admin/developer/forms/form-reference/
  - /admin/developer/forms/form-reference-settings/
  - /admin/developer/forms/form-reference-fields/
  - /admin/developer/forms/your-first-form/
---

A complete shipped form, then the keys the schema accepts but the engine ignores, and the reverse.

<section class="panel">

## A full form

Adapted from the shipped CMS block editor: it claims the core route, removes the core
block, loads through a registered provider, and posts to Magento's own save controller.

<p><button type="button" class="btn" commandfor="fr-full" command="show-modal" aria-haspopup="dialog">Show the full form definition</button></p>

<dialog id="fr-full" class="doc-dialog" aria-labelledby="fr-full-title" closedby="any">
<div class="doc-dialog-head">
<h2 id="fr-full-title">The full form definition</h2>
<button type="button" class="btn" commandfor="fr-full" command="close">Close</button>
</div>
<div class="doc-dialog-body">

```json
{
  "id": "cms_block_edit",
  "acl": "Magento_Cms::save",
  "route": "cms_block_edit",
  "replaces": "cms_block_form",
  "dataSource": {
    "provider": "cms_block.form",
    "config": {
      "identifierParam": "block_id"
    }
  },
  "settings": {
    "title": "CMS Block",
    "titleField": "title",
    "identifierField": "block_id",
    "backUrl": "cms/block/index",
    "saveUrl": "cms/block/save",
    "deleteUrl": "cms/block/delete",
    "saveAndContinue": true,
    "buttons": [
      {
        "label": "View Usages",
        "url": "cms/block/usages",
        "class": "ghost",
        "showWhen": "existing"
      }
    ]
  },
  "fieldsets": {
    "general": {
      "label": "General",
      "position": 10,
      "open": true,
      "fields": {
        "title": {
          "label": "Block Title",
          "type": "text",
          "required": true,
          "validation": {"required": true, "maxLength": 255},
          "position": 10
        },
        "identifier": {
          "label": "Identifier",
          "type": "text",
          "required": true,
          "note": "Used by the widget and the {{block}} directive.",
          "validation": {"required": true, "pattern": "/^[a-z0-9_\\-]+$/"},
          "readonlyOnEdit": true,
          "position": 20
        },
        "is_active": {
          "label": "Enable Block",
          "type": "toggle",
          "default": "1",
          "position": 30
        },
        "store_id": {
          "type": "multiselect",
          "label": "Store View",
          "optionsSource": "nebula.store.view",
          "required": true,
          "position": 40
        }
      }
    },
    "content": {
      "label": "Content",
      "position": 20,
      "fields": {
        "content": {
          "label": "Content",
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

</div>
</dialog>

</section>

<section class="panel">

## Accepted by the schema but not read

`bin/magento nebula:lint` passes these and the engine ignores them:

- field `colspan`, no template reads it;
- fieldset `columns`, width comes from `column` / `row` + `width`;
- layout node `position`, the merge sorts on it, the renderer does not;
- layout node `condition` on a flat form (EAV only, see above);
- `settings.layout: "one-column"` / `"three-column"`, only `two-column` changes anything;
- `settings.template` on a flat form, the EAV block reads it, `Block\Form` does not.

There is **no** `dependencies` or `depends` key. Conditional enabling is `disabledWhen`.

</section>

<section class="panel">

## Read by the engine, rejected by the schema

These work at runtime but fail `nebula:lint`, because every schema object is strict
(`additionalProperties: false`). Treat them as unsupported until the schema learns them,
as it did on 2026-09-13 for `saveHandler`, `context`, `dataSource.repository` and
`dataSource.model`, for `$remove` on fieldsets, layout nodes and grid columns, and for a
module-registered field `type`, none of which is on this list any more:

- a layout node of the shape `{"if": <condition>, "then": <node>, "else": <node>}`,
  collapsed to one branch by the conditional-branch resolver after refs and slots
  expand. No schema under `NebulaComponent/schemas/` contains an `if` property, so a
  definition using it does not lint. See [Conditional branches](#conditional-branches);
- field `step`, field `renderers`, fieldset `renderers`, layout section `open`;
- a `renderer` naming a template (`Vendor_Module::x.phtml`) on a field, a fieldset or a
  layout node: the section renderer honours it, but the schema's `renderer` accepts
  only `snippet.<id>`;
- `_warning` / `_generated` / `_meta`, stripped at runtime, but the form schema has no
  `^_` pattern, so they fail lint.

### Conditional branches

The condition inside an `if` node is a JSON object with one discriminator key, or a bare
boolean. There are no expression strings and no callables.

| Shape | Evaluates |
| --- | --- |
| `{"field": "status", "op": "eq", "value": "enabled"}` | A value from the evaluation context. |
| `{"role": "admin"}` | The current admin user's role. |
| `{"config": "web/secure/use_in_adminhtml", "op": "eq", "value": "1"}` | Any store-config path, at `scope` (default `store`) and `scopeCode` (default the context's store id). |
| `{"all": […]}` / `{"any": […]}` / `{"not": …}` | Combinations of the above. |
| `true` / `false` | Itself, which is useful while authoring. |

Operators are `eq`, `neq`, `gt`, `gte`, `lt`, `lte`, `in`, `nin`, `contains`, `empty`
and `notEmpty`. An unknown discriminator or operator throws
`MalformedConditionException` rather than quietly evaluating to false, so a typo is
loud.

Because the `config` shape reads any `core_config_data` path, a definition can branch on
store configuration, not only on the record. The paths themselves are the ones described
under [Configuration](/admin/developer/configuration/).

**Source:** `Nebula/backendComponent/Model/Condition/ConditionEvaluator.php`,
`Nebula/backendComponent/Plugin/Definition/ConditionalBranchResolver.php`.

</section>
