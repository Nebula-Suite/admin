# Nebula Snippet Definition

> Generated from `src/module-nebula-component/schemas/snippet.schema.json` by `bin/magento nebula:generate:schema-docs`.
> Do not edit by hand, re-run the generator instead.

Declarative schema for a Nebula snippet. Files live at view/adminhtml/snippet/<id>.json. A snippet is referenced from grid columns, form fieldsets/fields and layout sections as `snippet.<id>`. Supports template snippets, badge lookups, boolean Yes/No badges and layout rows with slots.

## Root object

| Property | Type | Required | Default | Description |
|---|---|---|---|---|
| `children` | `array` of `object` | no |  | Layout children. For layout snippets (type=row): list of child columns defining the layout slots. |
| `id` | `string` | yes |  | Snippet identifier. Unique snake_case identifier. MUST match the file name (without .json). Pattern: `^[a-z][a-z0-9_]*$`. |
| `options` | `object` | no |  | Badge options. For badge snippets: map of cell value -> {label, class}. |
| `template` | `string` | no |  | Template path. Magento-style template reference, e.g. `Nebula_Component::snippet/status_badge.phtml`. Pattern: `^[A-Z][A-Za-z0-9_]*::[A-Za-z0-9_./-]+\.phtml$`. |
| `type` | `string` | no |  | Snippet type. Discriminator. `row` denotes a layout snippet (two_column/three_column). `badge` denotes a value->badge lookup. Other names use a column renderer registered in RendererPool via di.xml, e.g. `boolean` or `order_status`. Template snippets omit it. Pattern: `^[a-z][a-z0-9_]*$`. |
