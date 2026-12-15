---
title: "Category tree"
description: "The category tree beside the category form, with its sort mode and unsaved changes guard."
template: concept
edition: free
related:
  - /admin/user/using-the-admin/catalog/
  - /admin/user/using-the-admin/forms/
---

Editing a category works as in Magento. This page covers the Nebula tree on the category screen. For the rest, see the [Magento user guide](https://experienceleague.adobe.com/en/docs/commerce-admin/user-guides/home). Where the tree sits (beside the form or in a drawer) depends on the Category View Type setting, see [System](/admin/user/using-the-admin/system/#nebulas-own-settings).

## Where to start

Pick the card for what you want to do.

<div class="cards">
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#navigating-and-adding">Navigating and adding</a></h3>
<p class="card-body">Open and add categories.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#reordering-and-moving">Reordering and moving</a></h3>
<p class="card-body">Drag, save and move.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#unsaved-changes-guard">Unsaved changes guard</a></h3>
<p class="card-body">What warns you before you leave.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
</div>

<section class="panel">

## Navigating and adding

Click a category to open it. With unsaved changes in the form you are asked to **Discard** or **Stay**. The arrows expand and collapse children. **Root Category** creates a top level category. **Subcategory** creates one inside the open category and only shows when a category is open.

</section>

<section class="panel">

## Reordering and moving

Drag and drop is off until you press **Reorder** in the tree header. Drag handles then appear.

- Dragging within a parent reorders. Dragging into another parent re-parents the category with all its subcategories.
- Nothing is written until you press **Save order**. **Cancel** discards the session and reloads the tree. If you did not drag anything, **Exit** leaves sort mode.
- A move to a new parent asks for confirmation first and lists the moves (for example Women to Men), because it changes storefront URLs. Plain reordering saves without a prompt.
- A category cannot be dropped at the root level, because it would lose its place in the menu and its URL would change, and it cannot be dropped into its own subcategory. The category snaps back with a short message.

</section>

<section class="panel">

## Unsaved changes guard

After the first drag an amber banner warns of unsaved order changes. While it shows, clicking another category is blocked until you save or cancel, closing the category panel asks **Discard and close** or **Keep editing**, and leaving the page shows the browser's own warning.

The sort order and the category form fields save independently. If a move fails on a network error, the page reloads and the tree returns to what is in the database.

</section>
