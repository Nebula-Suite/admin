---
title: "Category Tree: Developer Reference"
description: "The category navigation tree is rendered in the category edit sidebar."
template: reference
edition: free
related:
  - /admin/user/using-the-admin/category-tree/
  - /admin/developer/extending/extension-points/
---

The category navigation tree is rendered in the category edit sidebar. It supports expand/collapse, navigation guarding, and an opt-in sort mode that allows same-parent reordering and cross-parent (re-parent) moves. All changes are buffered in the browser until the user explicitly saves or cancels.

## At a glance

<div class="cards">
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#re-parent-safety-read-this-first">Re-parent safety</a></h3>
<p class="card-body">Three layers stop a move to root.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#files">Files</a></h3>
<p class="card-body">Which file does what.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#alpine-component-state">Component state</a></h3>
<p class="card-body">The fields the tree keeps.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#sort-mode-flow">Sort mode flow</a></h3>
<p class="card-body">From drag to save.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#endpoints">Endpoints</a></h3>
<p class="card-body">Reorder and move.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#path-and-level-integrity">Path and level integrity</a></h3>
<p class="card-body">Which column is right, and the repair.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#sortablejs-configuration">Sortable.js</a></h3>
<p class="card-body">The drop rules.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#navigation-guard">Navigation guard</a></h3>
<p class="card-body">Unsaved changes.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#build">Build</a></h3>
<p class="card-body">Rebuild and flush.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
</div>

## Re-parent safety (read this first)

A drag that re-parents a category posts `catalog/category/move`, which rewrites `parent_id`/`path`. A
historical bug let a category be dropped into the tree-root container (rendered as `data-parent-id="0"`),
which posted `pid=0` and silently turned a shop category into a **root** category: its URL changed and
it dropped out of the storefront menu. The `EnforceCategoryPathIntegrity` observer then recomputed
`path` from the corrupt `parent_id`, cementing the damage. It no longer trusts `parent_id` blindly,
see *Which column is right* below.

This is now prevented at three layers, keep all three when touching this code:

1. **Client:** the outer container renders the real root `parent_id` (never `0`); Sortable's `put`
   refuses drops into any root-level container (`parent_id <= 1`); `_onSortEnd` also rejects a target
   of `<= 1` or the item's own subtree.
2. **Confirmation:** re-parents are summarised in a confirm dialog on **Save order** (URLs change).
   The panel/drawer cannot be closed silently while changes are pending, it offers *Discard and close*.
3. **Server (hard backstop):** `Nebula\Grid\Plugin\Catalog\GuardCategoryMove::beforeMove`
   rejects any move whose new parent is `<= 1` or does not exist. No client regression can corrupt the
   tree past this.

---

## Files

<details>
<summary>Show the files and their roles</summary>

| File | Role |
|------|------|
| `src/module-nebula-theme/view/adminhtml/templates/eav/snippet/category_navigation_tree.phtml` | Authoritative runtime source. Registers the Alpine component inline with PHP i18n strings. |
| `src/theme-adminhtml-nebula/web/ts/components/catalog/category-nav-tree.ts` | TypeScript source. Compiled into `js/dist/nebula-catalog-product.js`. Must be kept in sync with the phtml. |
| `src/module-nebula-grid/Controller/Adminhtml/Category/ReorderChildren.php` | POST endpoint for same-parent position updates (`nebula/category/reorderChildren`). |
| `src/module-nebula-theme/ViewModel/CategoryTree.php` | Provides flat and nested category data to the template. Top-level nodes are the level-1 categories (parent_id 1). |
| `src/module-nebula-theme/view/adminhtml/snippet/category_navigation_tree.json` | Snippet definition that wires the template into the category edit form sidebar. |
| `src/module-nebula-grid/Plugin/Catalog/GuardCategoryMove.php` | **Server backstop.** `beforeMove` plugin on `Magento\Catalog\Model\Category` that rejects re-parenting to root (`parent_id <= 1`) or to a non-existent parent. Registered in `etc/adminhtml/di.xml`. |
| `src/module-nebula-grid/Observer/EnforceCategoryPathIntegrity.php` | On `catalog_category_save_before`, **reverts** any `parent_id` change (only `Category::move()` may move a category, and it does not fire this event), then makes `path`/`level` agree with where the category sits. |
| `src/module-nebula-grid/Model/Category/TreeInvariant.php` | Pure, unit-tested. Decides *which* of `parent_id`/`path`/`level` drifted, by which two corroborate. The single owner of the rule. |
| `src/module-nebula-grid/Model/Category/TreeIntegrity.php` + `Console/Command/FixCategoryTree.php` | Read the tree, ask `TreeInvariant`, write the repair. CLI: `bin/magento nebula:catalog:fix-category-tree [--dry-run]`. |
| `src/module-nebula-theme/view/adminhtml/templates/eav/form-with-drawer.phtml`, `form-with-sidebar-tabbed.phtml` | The `nebulaCategoryDrawer` component. `closeDrawer()` offers *Discard and close* while a reorder is unsaved. |

</details>

### Why two registrations

Both the phtml and the compiled TS bundle call `Alpine.data('nebulaCategoryNavTree', ...)`. The phtml script runs later (it is inline in the page body) and therefore its `alpine:init` listener fires after the bundle's listener. The phtml registration wins and is the active implementation. The TS file exists for type safety and IDE support during development.

The phtml uses `window._nebulaCategoryNavTreeRegistered` as a guard against double-registration of its own script block (in case the snippet is included more than once). This guard does not affect the TS bundle.

---

## Alpine Component State

<details>
<summary>Show the component fields</summary>

```
sortMode              boolean   Drag-and-drop is active. Default: false.
sortDirty             boolean   At least one change has been made in the current sort session.
_savedContainerOrder  object    Snapshot of { parentId: [catId, ...] } taken when sort mode is enabled.
_pendingMoves         array     Queue of cross-parent moves recorded during the session: [{ id, pid, aid }].
_sortableInstances    array     Sortable.js instances (one per [data-sort-container] element).
_sortSaving           boolean   True while the Save fetch chain is in flight (disables the Save button).
expanded              object    Map of { categoryId: boolean } controlling collapse state.
```

</details>

---

## Sort Mode Flow

<details>
<summary>Show the sort mode flow</summary>

```
enableSortMode()
  Snapshot DOM order into _savedContainerOrder
  Set sortMode = true
  $nextTick -> _initAllSortables()

User drags same-parent:
  _onSortEnd() sets sortDirty = true
  DOM updated by Sortable. No API call.

User drags cross-parent (re-parent):
  _onSortEnd() rejects the drop if pid <= 1 (root) or the target is the item's own subtree (revert + toast).
  Otherwise pushes { id, pid, aid } onto _pendingMoves and sets sortDirty = true. No API call.

$watch('sortDirty'):
  Publishes window.Nebula.categoryReorderDirty so the drawer's closeDrawer() and a beforeunload
  handler know there are unsaved reorder changes.

saveSort()
  If _pendingMoves is non-empty: show a confirm dialog summarising the re-parents (URLs change).
    Cancel -> stay in sort mode. Confirm -> _applySort().
  Otherwise (same-parent only): _applySort() directly.

_applySort()
  Sets _sortSaving = true
  Calls _savePendingChanges()
    Step 1: reduce _pendingMoves into a sequential Promise chain.
            Each move calls _moveCategoryAsync(id, pid, aid) -> Promise<boolean>.
            If any move fails, shows error toast and reloads page.
    Step 2: diff _captureContainerOrder() against _savedContainerOrder.
            For each container whose child order changed, calls _reorderSiblingsAsync(parentId, ids).
            All reorder calls run in parallel via Promise.all.
            Shows success or error toast.
  On success: calls disableSortMode()

cancelSort()
  window.location.reload()
  Because no API calls were made during the session, reload restores the original DB state.

disableSortMode()
  _destroyAllSortables()
  Resets sortMode, sortDirty, _savedContainerOrder, _pendingMoves.
```

</details>

---

## Endpoints

<div class="cards cards-wide">
<div class="panel">

### `nebula/category/reorderChildren` (POST)

Handled by `ReorderChildren.php`. Updates the `position` column for a set of siblings sharing the same `parent_id`. Runs inside a transaction.

Request body (JSON):
```json
{ "parent_id": 5, "ids": [12, 7, 3] }
```

The `form_key` is passed as a query parameter (not in the JSON body) because Magento's `FormKey\Validator` reads only `$_GET` and `$_POST`, not the raw request body.

Response: `{ "success": true }` or `{ "success": false, "message": "..." }`.

</div>
<div class="panel">

### `catalog/category/move` (POST, Magento core)

Handled by `Magento\Catalog\Controller\Adminhtml\Category\Move`. Calls `$category->move($newParentId, $afterCategoryId)`.

Within a single transaction it updates: `path`, `level`, `parent_id`, `position` for the moved category; `path` and `level` for all descendants (via LIKE on `path`); `children_count` for all old and new ancestors; and `position` for siblings in both the source and destination containers.

Parameters (form-encoded): `id`, `pid`, `aid`, `form_key`.

Response: `{ "error": false }` or `{ "error": true, "messages": "..." }`.

</div>
</div>

---

## Path and Level Integrity

The `path` column in `catalog_category_entity` must be a slash-separated chain of ancestor IDs ending with the category's own ID (example: `1/2/11/12`). The `level` column must equal the number of segments minus one (level 0 = root).

If a move operation fails midway (e.g. network loss after partial DOM reorder but before `_moveCategoryAsync` succeeds), the browser will reload the page and show the pre-session DB state. The DB is never left in a partially-written state because each Magento move runs inside its own transaction.

Three safeguards work together, and they cover the two directions damage can arrive from:

- **`GuardCategoryMove`** (`beforeMove` plugin) stops a *move* from setting `parent_id` to `<= 1` or to
  a missing parent.
- **`EnforceCategoryPathIntegrity`** (`catalog_category_save_before`) stops a *save* from moving the
  category at all. `Category::move()` calls `changeParent()` on the resource and dispatches
  `catalog_category_move_before/after`, so it never reaches this event, which makes the rule exact
  rather than a heuristic: a save that arrives carrying a different `parent_id`, `path` or `level`
  than the row was loaded with is wrong by construction, and all three are put back. This is what
  OPEN-WAVES D26 needed and did not have; the observer used to log the warning and let the write
  through. It restores only when the *stored* row is itself consistent, restoring from damage would
  cement it, which is the mistake the old version made.
- **`TreeInvariant` + `FixCategoryTree`** repair what earlier saves already wrote.

### Which column is right

A category's position is stored three times: `parent_id` (the edge), `path` (the materialised ancestor
chain) and `level` (its depth). Three columns for one fact, so they can disagree, and the repair you
want depends on *which* of them drifted:

| damage | who is right | repair |
| --- | --- | --- |
| A bad save wrote a malformed `path` | `parent_id`, `level` | rebuild `path` from the parent chain |
| D26: a save re-parented the row, the observer kept `path` | `path`, `level` | restore `parent_id` from `path` |
| Both parent and path collapsed to the tree root while a deeper level remained | The row no longer identifies its parent | Recover from a verified backup or independent URL/descendant evidence; never promote it to a root category |

Only a valid path can provide descendant evidence. A malformed `path="1"` does not make
every store root a child of the damaged category.

Guessing wrong here is not a no-op, it moves a branch of the catalogue and cascades to its children.
So nothing guesses: `TreeInvariant` takes the majority of the three columns and repairs only the one
the other two convict. A row where no two agree is reported and left alone, because the answer is not
in the row; its children's paths will tell you, and that is a job for a person.

Repairs are planned to a fixed point rather than applied in one pass: fixing a category changes the
evidence for everything beneath it, so rows sitting under an unresolved ancestor are deferred and
re-judged after the ancestor is fixed. Skipping that is not cosmetic, the first live run of this code
"repaired" a healthy category by rewriting its path from the corruption above it.

To detect and repair: `php bin/magento nebula:catalog:fix-category-tree --dry-run` (then without
`--dry-run`), followed by `php bin/magento cache:flush`. It handles both directions in one pass.

### Verified behaviour

Exercised against a live tree, since none of this is provable by reading:

<details>
<summary>Show the verified cases</summary>

| case | result |
| --- | --- |
| Ordinary category save | position untouched |
| Save with `entity_id` stripped (the D26 shape, engine fix defeated) | parent, path and level all put back; one warning naming all three |
| `Category::move()` to a new parent | moves normally, parent, path and level updated |
| Parent drift on a leaf | repaired from the path |
| `path`+`level` corrupted together on a category with children | children outvote the pair; path rebuilt |
| Two columns gone on a leaf | reported, left alone |
| Healthy children of a damaged parent | not reported, not touched |

</details>

---

## Sortable.js Configuration

<details>
<summary>Show the Sortable.js options</summary>

```js
{
    group: {
        name: 'cat-tree',
        pull: true,
        // Refuse drops into the root-level container (parent_id <= 1) so a category can never be
        // dragged up to become a root category. This is the primary client-side corruption guard.
        put: (to) => parseInt(to.el.dataset.parentId || '0', 10) > 1
    },
    handle: '[data-cat-drag-handle]',
    draggable: '[data-cat-id]',
    animation: 150,
    ghostClass: 'opacity-40'
}
```

</details>

Cross-parent drag is enabled (`pull: true`) but `put` blocks dropping into any root-level container.
`_onSortEnd` is the second line of defense: it reverts and rejects a drop whose target `parent_id <= 1`,
equals the dragged id, or is one of the dragged item's own subcategories. The server `GuardCategoryMove`
plugin is the final backstop.

**Do not** revert `put` to `true` or render the outer container with `data-parent-id="0"`, that is the
exact configuration that caused categories to be re-parented to root.

Drag handles are visually hidden when `sortMode` is false via `:class` binding (`opacity-0 pointer-events-none`). The elements remain in the DOM so layout does not shift when sort mode is toggled.

---

## Navigation Guard

`confirmCategorySwitch(url)` runs before any category link navigation.

Priority order:
1. If `sortMode && sortDirty`: show error toast, block navigation. The user must Save or Cancel first.
2. If `sortMode && !sortDirty`: silently call `disableSortMode()`, then proceed.
3. If the category edit form has unsaved field changes (`hasUnsavedChanges()`): show a confirm dialog.
4. Otherwise: navigate immediately.

The form dirty-state detection lives in the second `<script>` block of the phtml and is separate from the sort mode dirty state. It serializes `FormData` on load and compares on navigation.

### Closing the panel / leaving the page with unsaved reorder

The tree publishes `window.Nebula.categoryReorderDirty` (via `$watch('sortDirty')`). Two guards consume it:

- **Drawer close**, `nebulaCategoryDrawer.closeDrawer()` (in `form-with-drawer.phtml` and
  `form-with-sidebar-tabbed.phtml`) checks the flag. When set, instead of closing it shows a confirm:
  *Discard and close* clears the flag, persists the drawer as closed, and `location.reload()` to drop
  the in-page changes; *Keep editing* leaves the panel open. This covers Escape, backdrop click, the
  close button, and the toggle button.
- **`beforeunload`**, registered in the tree's `init()`; triggers the browser's native "leave site?"
  prompt for full-page navigation / tab close while changes are pending.

---

## Build

```bash
cd vendor/nebula/theme-adminhtml-backend/web
npm run build:js        # rebuilds JS bundles only
npm run build           # rebuilds CSS (Tailwind) and JS
```

After changes to the phtml only, a cache flush is sufficient:

```bash
php bin/magento cache:flush
```

After changes to the TS file, rebuild the bundle before flushing.
