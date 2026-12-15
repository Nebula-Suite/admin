---
title: "Grid examples"
description: "Eleven complete grid definitions, each trimmed from one that ships with Nebula."
template: reference
edition: free
related:
  - /admin/developer/grids/examples-listings/
  - /admin/developer/grids/examples-actions/
  - /admin/developer/grids/examples-special/
  - /admin/developer/grids/grid-reference/
---


Eleven complete grid definitions, each trimmed from one that ships with Nebula. Every
key used here is a key the PHP engine reads, and every file on this page validates
against `grid.schema.json`.

Each example keeps the `id` of the file it came from, because that is what the layout
XML mounts and what an overlay merges onto. Copying one of these into your own module
under the same file name would make a second base for a grid that already has one, so
to change a shipped grid write an overlay instead: see
[Extending a shipped grid](/admin/developer/grids/grid-overlays/). Copy a whole file only when you are
building a grid of your own, and give it your own id.

Where an example declares a key the shipped file does not, the **Keys worth noticing**
list says so. Nothing here is invented: every key is read by the engine, and every
value is the shape the engine expects.

For what each key means, see the [Grid reference](/admin/developer/grids/grid-reference/).

## Pages

- [Grid examples: listings](/admin/developer/grids/examples-listings/): Four listing grids: catalog, orders, CMS pages and a grid scoped to one parent.
- [Grid examples: mass actions](/admin/developer/grids/examples-actions/): The generator output, review moderation and mass actions for a stock controller.
- [Grid examples: special grids](/admin/developer/grids/examples-special/): In-memory lists, reports, import history, overlays and custom renderers.

## Validate before you ship

Run the linter. It validates every grid, form, snippet and component in every
enabled module against its Draft 2020-12 schema, and the grid schema is strict: a
misspelt key is an error, not a shrug.

```bash
bin/magento nebula:lint
bin/magento nebula:lint --path=app/code/Vendor/Module   # one module or one file
bin/magento nebula:lint --fix                           # reformat, alphabetize, auto-position
```

Every JSON example on this page was validated against
`Nebula/backendComponent/schemas/grid.schema.json` with a Draft 2020-12 validator
before it was published, so each one is a file you can drop in and lint.

:::note[Keys these examples do not use]
Three things are worth knowing about but had nowhere honest to appear.
The `html` column type is registered and renders its value **unescaped**, but no
shipped definition uses it, and the only safe source for it is markup the server
itself produced. The `template` column key and a `renderer` naming a
`Vendor_Module::path.phtml` template are both read by the dispatcher but rejected by
the schema. `settings.cardView.columns` is accepted by the schema and ignored by the
engine, which drives the card layout from `primary`, `badge` and `secondary` only.
The [Grid reference](/admin/developer/grids/grid-reference-full-example/#read-by-the-engine-rejected-by-the-schema)
keeps the full list of both mismatches.
:::
