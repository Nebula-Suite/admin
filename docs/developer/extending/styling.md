---
title: "Styling from your own module"
description: "Three ways, cheapest first."
template: concept
edition: free
related:
  - /admin/developer/extending/css-and-js/
  - /admin/developer/extending/scripting/
  - /storefront/developer/extending/bring-your-own-css/
---

Three ways, cheapest first. **Plain CSS, no build:** ship
`view/adminhtml/web/css/module.css` in your module, it is linked on every admin page
before the theme's stylesheet and merchant skin, no layout XML needed; write it
over the `--nebula-*` tokens. **Tailwind utilities in your templates:** they only exist in
the stylesheet if a build has *seen* them, so either stay within the no-build vocabulary
(CSS vocabulary, tokens, component classes and the utility
families emitted on every install; generated, gated by `npm test`) or build a project stylesheet
into a child theme
(`npm run build:css:project -- --out <child>/web/css/dist/app.css`, then pick the child
under Stores > Configuration > Nebula > Admin Theme), or let the install build it:
`bin/magento nebula:css:build` scans every enabled module and writes `pub/media/nebula/app.css`,
which the admin serves instead of the packaged file while it exists (needs Node and `npm ci`
in the theme's `web/`; `--clear` goes back). **Either way, verify:**
`bin/magento nebula:css:check` lists every utility your admin markup uses that no loaded
stylesheet emits, and exits 1 when it finds one.
