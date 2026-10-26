# Nebula EAV Form Definition

> Generated from `code/Nebula/Component/schemas/eav-form.schema.json` by `bin/magento nebula:generate:schema-docs`.
> Do not edit by hand — re-run the generator instead.

Declarative schema for a Nebula EAV admin form (type=eav). Files live at view/adminhtml/form/<id>.json and MUST set `type: "eav"` and `entity`. Inherits all shared form primitives (dataSource, settings, layout, fieldsets, field) by reference from form.schema.json.

## Root object

| Property | Type | Required | Default | Description |
|---|---|---|---|---|
| `acl` | `string` | no | — | ACL resource Pattern: `^[A-Za-z0-9_]+::[A-Za-z0-9_:-]+$`. |
| `attributeSet` | `string`\|`integer` | no | — | Attribute set override. Optional attribute set code or id to override the entity default. |
| `context` | `object` | no | — | Evaluator context. Extra keys merged over the definition itself when `if`/`then`/`else` branches are evaluated (ConditionalBranchResolver::buildContext). Free-form. |
| `dataSource` | `dataSource` | no | — | Data source. Form data provider. Same shape as non-EAV forms. |
| `entity` | enum `"catalog_product"`\|`"catalog_category"`\|`"customer"`\|`"customer_address"`\|`"order"` | no | — | EAV entity code. Magento EAV entity code: the attribute set to pull attributes from. E.g. catalog_product, catalog_category, customer. |
| `excludeGroups` | `array` of `string` | no | — | Exclude attribute groups. Attribute group codes to strip from the EAV tree before merging with the declared layout. |
| `fieldsets` | `fieldsets` | no | — | Fieldsets. Rare in EAV forms; prefer `layout`. Use to add non-EAV fieldsets that live alongside the attribute tree. |
| `hiddenFields` | `object` | no | — | Hidden fields |
| `id` | `string` | no | — | Form identifier. Unique snake_case identifier. Base files MUST set this. Overlay files MUST omit it. Pattern: `^[a-z][a-z0-9_]*$`. |
| `layout` | `layout` | no | — | Layout tree. Tree of layout nodes. EAV forms typically pick attribute groups into sections via `groups` and individual fields by name. |
| `overrides` | `object` | no | — | Attribute overrides. Per-field overlays applied to attributes resolved from EAV. |
| `saveHandler` | `string` | no | — | Save handler alias. Alias registered in SaveHandlerRegistry that owns persistence for this form instead of the dataSource repository (SavePipeline::save). Pattern: `^[a-z][a-z0-9_.-]*$`. |
| `settings` | `formSettings` | no | — | Form settings |
| `type` | const `"eav"` | no | — | Definition type marker. Must be the literal string `eav` to select the EAV form runtime. |

## Definitions

### `baseOrOverlay`

*(no named properties)*
