---
title: "Catalog"
description: "What Nebula adds to the catalog screens: the category tree, category layouts, the merchandiser and the product screens."
template: concept
edition: free
related:
  - /admin/user/using-the-admin/category-tree/
  - /admin/user/using-the-admin/product-form-layout/
  - /admin/user/using-the-admin/bulk-attribute-editing/
  - /admin/user/using-the-admin/media/
---

Catalog works like the [Magento admin user guide](https://experienceleague.adobe.com/en/docs/commerce-admin/user-guides/home) describes, apart from what is listed here.

## Where to start

Pick the card for what you want to do.

<div class="cards">
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#the-category-tree">The category tree</a></h3>
<p class="card-body">Move categories and pick the layout.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#products-in-a-category">Products in a category</a></h3>
<p class="card-body">What saves on its own.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#the-category-merchandiser">The category merchandiser</a></h3>
<p class="card-body">Drag products into order.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#the-product-list">The product list</a></h3>
<p class="card-body">Filter and bulk edit.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#the-product-edit-screen">The product edit screen</a></h3>
<p class="card-body">Long form or tabs, and two new permissions.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
</div>

<section class="panel">

## The category tree

![The category tree in sort mode](../images/using-the-admin/category-tree-reorder-light.png)
![The category tree in sort mode](../images/using-the-admin/category-tree-reorder-dark.png)

Open a category for editing and the whole tree appears beside the form. Click any name to open that category. Use the arrow beside a name to show or hide its children.

Two buttons sit at the top of the tree. **Root Category** creates a new top-level category. **Subcategory** creates one inside the category you have open, and is only there when a category is open.

### Moving categories

Dragging is switched off until you ask for it, so nothing moves by accident.

1. Click **Reorder** at the top right of the tree. Drag handles appear beside each name.
2. Drag a category up or down inside its group, or into a different parent. A category carries its subcategories with it.
3. Click **Save order**.

Nothing reaches the database until you press Save order. While you have unsaved moves an amber banner appears above the tree, clicking another category is blocked, and leaving the page raises the browser's own warning.

If you moved anything to a **new parent**, a confirmation lists the moves before saving, because re-parenting changes those categories' storefront addresses. Plain reordering inside one parent saves without asking.

**Cancel** throws away everything from that sort session and reloads the tree. If you turned sort mode on but dragged nothing, the button reads **Exit** instead and simply leaves sort mode.

Two moves are refused on purpose. You cannot drag a category up to the root level, and you cannot drag a category into one of its own subcategories. A refused drop snaps back with a short message.

Tree changes and form changes are independent. Saving the order does not touch the fields you have edited, and saving the form does not move anything.

### Choosing the category layout

**Category View Type** in [Configuration](/admin/developer/configuration/) under Nebula, Nebula Admin Theme, Settings decides how the category screen is arranged.

| Option | What you get |
| --- | --- |
| Standard | The tree in a sidebar beside the form |
| Refreshed | The tree behind a drawer, with the form in full-width tabs |
| Unified | The tree behind a drawer, with sections across the top and tabs below |
| Tabbed Sidebar | The tree in a sidebar on a desktop and behind a drawer on a phone |

</section>

<section class="panel">

## Products in a category

The **Products in Category** panel on the category form lists what is assigned, with a filter box, a page size and an **Add products** search.

Two things about it are worth knowing. Adding and removing here save immediately and on their own. They are not part of the category's Save button, so there is nothing to press afterwards, and removing asks you to confirm because the category's Cancel button will not put the product back. And reordering does not happen here; use the merchandiser.

If the panel says the merchandiser is switched off, the list is read-only. Turn it on under Stores, Configuration, Nebula, Category Merchandiser.

</section>

<section class="panel">

## The category merchandiser

![The category merchandiser](../images/using-the-admin/merchandiser-page-light.png)
![The category merchandiser](../images/using-the-admin/merchandiser-page-dark.png)

Press **Open merchandiser** from the Products in Category panel. The page shows the category's products as cards you can drag into the order you want.

<details>
<summary>All merchandiser controls</summary>

| Control | What it does |
| --- | --- |
| Drag a card | Moves that product within the page you are looking at |
| The number box on a card | The card's place on the page you are looking at, not its stored position number. Type a new place and press Tab or Enter; the card jumps there and the rest close up |
| The ↑ and ↓ on a card | Moves that product one place, the same as <kbd>Ctrl</kbd> + <kbd>Up</kbd> and <kbd>Ctrl</kbd> + <kbd>Down</kbd>. Greyed out at the top and bottom of the page |
| <kbd>Ctrl</kbd> + <kbd>Up</kbd> <kbd>Ctrl</kbd> + <kbd>Down</kbd> | Moves the focused card one place |
| The ✕ on a card | Takes that product out of the category. It is not deleted, only unassigned. Nothing is written until you press **Save order**, and **Undo** puts it back |
| Undo, Redo | Steps back and forward through your changes. <kbd>Ctrl</kbd> + <kbd>Z</kbd> and <kbd>Ctrl</kbd> + <kbd>Y</kbd> do the same |
| Discard | Throws away everything you have moved, added or removed since the last save |
| Save order | Writes the moves, the additions and the removals together |
| Columns | How many cards fit across the grid |
| Per page | How many products a page holds, up to 100 |
| Order by, Apply | Applies an ordering strategy to the whole category |
| Renumber | Rewrites the positions as a clean 1, 2, 3 sequence |
| Add products | Searches the catalogue and stages what you pick. It is assigned when you press **Save order** |
| Back to category | Returns to the category form, asking first if you have unsaved changes |

</details>

Everything you do on this page is held until you press **Save order**. Dragging, typing a position, adding and removing all stage a change and write nothing on their own. **Undo**, **Redo** and **Discard** cover all of them, and leaving the page asks first. The line under the category name counts what is waiting, in the form *2 moved, 1 added, 0 removed*.

This is the opposite of the **Products in Category** panel on the category form. Removing a product there asks you to confirm and then writes straight away, and the category's own Cancel button will not put it back. The ✕ on a merchandiser card asks nothing and writes nothing until you save.

A card may carry chips: **Disabled**, **Not visible**, **Out of stock**, and, for a Configurable, Bundle, Grouped, Virtual or Downloadable product, a chip naming the type. They are why a product you have placed at position 1 may still not be the first thing a shopper sees. A simple, enabled, visible, in-stock product carries no chips at all.

Cards can only be dragged within the page you are looking at. The number box and the ↑ and ↓ buttons have the same limit. To send a product to another page, use **Move to position** (⇅) on its card and type a position in the whole category. The move applies across pages. **Renumber** is not needed for this. It only tidies the numbering of the whole category.

**Order by** offers one strategy, Manual, which leaves the order alone. The order stays as you arrange it by hand.

**Renumber**, and **Apply** with the Manual strategy, first save whatever you have dragged and then renumber it, so the order on screen is the order that is kept. If that save fails, the renumber is abandoned and the message tells you why.

Two warnings can appear above the grid, and both are worth reading.

- The category sorts by something other than Position, so the order you set is only shown to a shopper who chooses Position.
- The category does not offer Position as a sort option at all, so the order can never be shown. Add Position to the category's available sort options.

After saving you may see a note about the storefront. The save is written immediately, but the storefront listing catches up when the index next runs.

</section>

<section class="panel">

## The product list

The product list behaves like every other list. See [Working with lists](/admin/user/using-the-admin/grids/). The **Categories** column filters through a search box: type part of a category name and pick from the matches. For changing one attribute on many products, see [Bulk attribute editing](/admin/user/using-the-admin/bulk-attribute-editing/).

</section>

<section class="panel">

## The product edit screen

![The product edit form](../images/using-the-admin/product-edit-form-light.png)
![The product edit form](../images/using-the-admin/product-edit-form-dark.png)
By default the product screen is split into tabs, and the fields themselves are Magento's. General holds Product Details, Categories and Websites. Content holds Content, Media and Design. Commerce holds Pricing, Inventory, the type-specific panels, Custom Options and the product-relation lists. SEO keeps its fields and the preview. Attributes gathers every attribute-set group no other tab claimed.

Turning off **Use tabbed edit layouts** in [Configuration](/admin/developer/configuration/) under Nebula, Nebula Admin Theme, Settings shows the same panels as one long form: Product Details, Pricing and Inventory in a wide main column, Categories and Websites in a narrower sidebar, Media and Content side by side below, and SEO, Related, Design and Custom Options in a tab strip at the foot.

Nebula adds two permissions to the role tree: **edit product price** and **edit product inventory**. Fields may also be missing because an attribute is protected by a permission your role does not hold. Such a field cannot be changed through any route, including import. An import file with a row that would change such a field fails validation with an error naming that row, and nothing is imported until the file passes. An import run from the command line is not limited by roles.

Without **edit product price** you can still import a product file, as long as every price in it is blank or equal to the stored one. That includes tier, custom option, bundle item and downloadable link prices. An Advanced Pricing file is always refused. So is **Replace** for a product that has such prices or a price per store view, because Replace removes them. Use **Add/Update** for those products.

</section>
