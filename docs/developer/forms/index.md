---
title: "Forms"
description: "Nebula forms are JSON defined edit screens with an action bar, typed fields, validation and a native POST."
template: concept
edition: free
related:
  - /admin/developer/grids/
  - /admin/developer/snippets/
  - /admin/developer/reference/cheat-sheet/
  - /admin/user/using-the-admin/forms/
---

A Nebula form is an edit screen: a sticky action bar with Save, Back and Delete, fieldsets of typed fields, client-side validation, and a native POST to a save controller. You describe it in one JSON file. For flat tables the form mounts itself on the controller's route; for EAV entities it is mounted from layout XML.

![A Nebula form](../images/forms/form-cms-block.png)

| Page | What it covers |
| --- | --- |
| [Your first form](/admin/developer/forms/your-first-form/) | An edit form for a custom table, with its data provider and save controller |
| [Form examples](/admin/developer/forms/examples/) | Twelve worked examples adapted from the forms Nebula ships, in the shape a working file has |
| [Form reference](/admin/developer/forms/form-reference/) | Every key the engine reads: settings, buttons, fieldsets, fields, the 17 field types, layout trees |
| [EAV forms](/admin/developer/forms/eav-forms/) | Product, category and customer forms driven by attribute metadata |
| [Saving and validation](/admin/developer/forms/saving-and-validation/) | What is posted, where, how it is validated, and the save pipeline |
| [Extending a shipped form](/admin/developer/forms/form-overlays/) | Adding a field or a section to a form Nebula ships |

## Field types

`text`, `textarea`, `number`, `email`, `password`, `select`, `multiselect`, `toggle`, `checkbox`, `date`, `datetime`, `hidden`, `color`, `file`, `image` and `wysiwyg`. Each has a template and an Alpine component, and each is documented with an example in the [Form reference](/admin/developer/forms/form-reference-fields/#field-types). A module can add its own; see [Extension points](/admin/developer/extending/extension-points-rendering/#form-field-types).
