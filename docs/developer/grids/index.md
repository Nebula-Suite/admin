---
title: "Grids"
description: "Nebula grids are JSON defined listings with filters, sorting, paging, mass actions, export and saved views."
template: concept
edition: free
related:
  - /admin/developer/forms/
  - /admin/developer/snippets/
  - /admin/developer/reference/cheat-sheet/
  - /admin/user/using-the-admin/grids/
---

A Nebula grid is a listing: a table or a card view with filters, sorting, paging, keyword search, mass actions, CSV export, saved views. You describe it in one JSON file and mount it with one layout handle.

![A Nebula grid](../images/grids/grid-customers.png)

| Page | What it covers |
| --- | --- |
| [Your first grid](/admin/developer/grids/your-first-grid/) | A complete listing for a custom table, file by file |
| [Grid examples](/admin/developer/grids/examples/) | Ten complete grid definitions trimmed from the grids Nebula ships, plus an overlay, each validating against `grid.schema.json` |
| [Grid reference](/admin/developer/grids/grid-reference/) | Every key the engine reads: settings, columns, column types, filters, mass actions, export |
| [Data providers](/admin/developer/grids/data-providers/) | The collection provider, aliases, and writing your own provider |
| [Extending a shipped grid](/admin/developer/grids/grid-overlays/) | Adding, changing and removing columns and actions on a grid Nebula ships |

## What a grid gives you without configuration

- Sorting on every column marked `sortable`, with the default from `settings.defaultSort`.
- A filter panel built from each column's `filter` key.
- A keyword search box over columns marked `searchable`.
- Paging with the sizes in `settings.pageSizes`, capped at 200 rows per page.
- Column visibility toggles, remembered in the browser.
- Saved views: named filter and sort combinations per administrator, with an optional default.
- Export to CSV from the toolbar, honouring the current search, filters and sort, up to 100,000 rows. XML comes from the same route when it is requested by hand.
- Mass actions with confirmation, when `settings.massActions` lists them.
- Whole-row navigation, from `settings.rowUrl` or the row's own opening action.
- A card view on narrow screens, with column priorities from `hideBelow`.
