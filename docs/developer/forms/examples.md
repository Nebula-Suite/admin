---
title: "Form examples"
description: "Twelve worked examples, each adapted from a definition that ships with Nebula."
template: reference
edition: free
related:
  - /admin/developer/forms/examples-fields/
  - /admin/developer/forms/examples-layouts/
  - /admin/developer/forms/examples-actions/
  - /admin/developer/forms/form-reference/
---


Twelve worked examples, each adapted from a definition that ships with Nebula. The
[Form reference](/admin/developer/forms/form-reference/) lists every key on its own; this page shows the keys
that belong together, in the shape a working file has. Copy one, change the ids and the
routes, and you have a screen.

Every example below parses and validates against `form.schema.json`, or against
`eav-form.schema.json` where the definition declares `type: "eav"`. Keys the engine reads
but the schema rejects do not appear in any of them; where one is worth knowing about it
is called out in a note.

:::note[About the ids]
An example whose `id` is a shipped one is a trim of that shipped file. Dropping such
a file into your own module does not create a second form: the merge layer joins it
to the shipped definition by id, and you get an overlay. Rename the id and the file
together when you adapt one. The other examples use a `vendor_module_` namespace and
are free to copy. A base definition's `id` must match its file name; `bin/magento
nebula:lint` checks that.
:::

## Pages

- [Form examples: layouts](/admin/developer/forms/examples-layouts/): Examples 1 to 3: a flat form, two columns and the layout tree.
- [Form examples: routes and actions](/admin/developer/forms/examples-actions/): Examples 4 to 7: claiming a route, toolbar buttons, shaping the POST and screens without a save.
- [Form examples: fields](/admin/developer/forms/examples-fields/): Examples 8 to 10: every control, dependent fields, and a record pager.
- [Form examples: EAV, overlays and save handlers](/admin/developer/forms/examples-eav-overlays/): Examples 11 and 12 plus the generic save handler.

## Validate before you ship

```bash
bin/magento nebula:lint
```

It validates every `form/*.json` against `form.schema.json`, switching to
`eav-form.schema.json` for a file that declares `type: "eav"`, and it checks that a base
definition's `id` matches its file name. Every schema object is strict, so an unknown key
is an error rather than a warning. Then clear the definition cache:

```bash
bin/magento cache:clean nebula_definitions layout block_html
```

In production mode run `bin/magento nebula:compile` instead, which also runs after
`setup:di:compile`.

Every JSON document on this page was validated against the schema it belongs to before the
page was written: the twelve flat definitions against `form.schema.json`, the category
definition against `eav-form.schema.json`, and the four fragments with no `id` against the
overlay branch of `form.schema.json`. No example declares a key the schema rejects.

## What these examples leave out

- **`step` on a number field, and `renderers` on a field or a fieldset.** All three are
  read by the templates and absent from the schema, so a definition using them does not
  lint. The plural `renderers` is only needed to stack several snippets in one panel; a
  single `renderer` is in the schema and does everything else.
- **`condition` on a flat form's layout node.** Accepted by the schema, evaluated only on
  EAV forms. Every node on a flat form is drawn.
- **`$remove` on a fieldset.** The merge layer honours it, the schema's fieldset object
  does not list it. `$remove` on a *field* is in the schema and does lint.
- **`saveHandler`, `dataSource.repository`, `dataSource.model` and `context`.** All read by
  the save pipeline and the branch resolver, none in the schema. See the warning above.
- **`defaults` on an EAV form.** Read by the block for a new record, not in the EAV schema.
  Use `overrides.fields.<code>.default`, which is read on new records and does lint.

## See also

- [Form reference](/admin/developer/forms/form-reference/) for every key on its own, with its default.
- [EAV forms](/admin/developer/forms/eav-forms/) for the attribute tree, the `frontend_input` map and remaining
  groups.
- [Saving and validation](/admin/developer/forms/saving-and-validation/) for the two save paths in full.
- [Extending a shipped form](/admin/developer/forms/form-overlays/) for the overlay rules.
- [Snippets](/admin/developer/snippets/) for what a `renderer` receives.
