---
title: "Scripting from your own module"
description: "Nebula ships Alpine.js and its own components as synchronous bundles; a module adds behaviour by loading its own script after them."
template: concept
edition: free
related:
  - /admin/developer/extending/css-and-js/
  - /admin/developer/extending/styling/
  - /admin/developer/extending/extension-points/
---

Nebula ships Alpine.js and its own components as synchronous bundles; a module adds behaviour
by loading **its own** script after them. Emit `<script src="Vendor_Module::js/module.js">`
from a layout block placed `after="nebula.component.scripts"` in `before.body.end` (there is
no bundle list to join, `build.mjs` is the theme's own), then register on `alpine:init`:
`window.Alpine.data('vendorThing', …)`. The surface you may rely on is typed in
`src/theme-adminhtml-nebula/web/types/nebula.d.ts`: `window.Nebula` (validation, the
confirm/prompt dialogs, `postAction`, the save loader, `t()` for translations),
`window.NebulaField.base()` for a custom field component, `Alpine.store('nebulaModels')`.
Translate your strings by implementing `JsPhrasesProviderInterface` (return `__()` calls) and
binding it into `Translations`'s `providers`.
