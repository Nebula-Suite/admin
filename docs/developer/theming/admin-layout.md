---
title: "Nebula Admin, Page Layout & Responsiveness"
description: "How the admin shell is structured, how it responds below 1024px, and how to make a page reflow correctly."
template: concept
edition: free
related:
  - /admin/developer/theming/skins/
  - /admin/developer/theming/tokens-reference/
  - /admin/developer/how-it-works/rendering/
---

How the authenticated admin shell is structured, how it responds below 1024px, and how to make a new
admin page render full-width and reflow correctly. Read this before adding a custom admin page or
debugging a "content is squished / collapses on a narrow viewport" issue.

## The shell

The page layouts live in `src/theme-adminhtml-nebula/Magento_Theme/page_layout/`:

- `override/base/admin-1column.xml` → `.nebula-admin-layout` (a CSS **grid**: `[sidebar | content]`).
- `override/base/admin-2columns-left.xml` → same grid, but the content has an inner
  `.nebula-2col-container` (a second grid `[~290px left-nav | 1fr]`) for config-style pages.
- `admin-1column-top.xml` / `admin-2columns-left-top.xml` → the **top-menu** variants using
  `.nebula-admin-layout-top` (a flex column; the menu is a topbar, no left sidebar).

`src/module-nebula/Plugin/SwapPageLayoutForTopMenu.php` swaps `admin-1column → admin-1column-top` (and
the 2-column equivalents) **only when top-menu mode is enabled**. In sidebar mode you get the grid
layouts; in top-menu mode the flex `-top` layouts.

Container nesting (1-column, sidebar mode):
`.nebula-admin-layout` (grid) → `.nebula-sidebar` + `.nebula-main` (flex col) → `.nebula-content` (`<main>`,
`flex-1`, full-width) → `.nebula-page-container` → `.admin__old` → `#container.main-col` → your block.

## Responsive behaviour (CSS in `web/css/source/layout/`)

- **`sidebar.css`**, below **1024px** the sidebar becomes `position: fixed` (an overlay drawer,
  translated off-canvas unless opened), and the grid collapses to a **single `1fr` column** so the
  content fills the viewport. Below **768px** the drawer is `min(85vw, sidebar-width)`.
- **`two-col.css`**, below **768px** the `.nebula-2col-container` collapses to one column (the left nav
  stacks above the content) so config pages don't squeeze on phones/tablets.

### Gotcha that bit us (fixed), keep it in mind
The `< 1024px` rule originally set the grid to `grid-template-columns: 0 1fr` **and** made the sidebar
`position: fixed`. A fixed element leaves the grid flow, so `.nebula-main` (the only remaining in-flow
item) auto-placed into the **first `0`-width track** → the whole content collapsed to its min-content
width (~250px) on every admin page below 1024. The fix is a **single `1fr` column** below 1024 (the
fixed sidebar overlays on top). **Rule: when a grid item becomes `position: fixed`, the remaining
in-flow items shift tracks, don't keep a placeholder `0` track for it.**

## Making a new admin page full-width and responsive

1. **Use the 1-column layout** unless you genuinely need the config left-nav. In your layout handle XML:
   ```xml
   <page layout="admin-1column" xmlns:xsi="..." xsi:noNamespaceSchemaLocation="...page_configuration.xsd">
   ```
   The default admin layout is `admin-2columns-left`, which reserves a ~290px left column even when
   empty, wrong for full-width tool pages (media manager, dashboards, editors).
2. **Size grids by container, not viewport.** Tailwind's `sm:`/`lg:`/`2xl:` breakpoints key off the
   *viewport*, but the content area is viewport minus sidebar (and minus open DevTools). Use container
   sizing instead, e.g. inline:
   ```html
   <div class="grid gap-4" style="grid-template-columns: repeat(auto-fill, minmax(210px, 1fr));">
   ```
   This reflows against the real available width at any size.
3. **Verify by resizing**, not just by reading CSS. Inspect computed widths in DevTools (a `0 × N`
   width on a wrapper is the tell-tale of a grid-track/flex collapse).

## Reference
- Media Manager (`Nebula_Image`, `nebulaimage/manager/index`) is the worked example: 1-column
  layout, container-sized grids, full-width. See `docs/nebula-image/` in the project root.
- Build admin CSS/JS: `cd src/theme-adminhtml-nebula/web && npm run build` (`build:css` Tailwind +
  `build:js` esbuild). CSS-only change → `npm run build:css`. Then `bin/magento cache:flush`.
