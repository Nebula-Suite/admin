---
title: "Bulk attribute editing"
description: "How Update Attributes on the product grid works in Nebula, including the 100 product cutoff."
template: concept
edition: free
related:
  - /admin/user/using-the-admin/catalog/
  - /admin/user/using-the-admin/grids/
  - /admin/developer/operations/bulk-attribute-updates/
---

Update Attributes is Magento's mass action. Nebula rebuilds the screen and keeps the behaviour. For the general workflow, see the [Magento user guide](https://experienceleague.adobe.com/en/docs/commerce-admin/user-guides/home).

Select products in Catalog > Products, then choose **Update Attributes** from **Actions**. The form lists the attributes the selected products share, so products from different attribute sets shorten the list. Tick **Change** on a field to include it, and untouched fields are left alone. Unique attributes such as SKU and URL key, and image attributes, are not offered. Attributes your role may not edit are not shown, and a save that tries one is refused.

## Where to start

Pick the card for what you want to do.

<div class="cards">
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#selecting-more-than-one-page">Selecting more than one page</a></h3>
<p class="card-body">Pick products across pages.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#when-the-change-applies">When the change applies</a></h3>
<p class="card-body">Now or in the background.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#not-included-yet">Not included yet</a></h3>
<p class="card-body">What is missing.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
</div>

<section class="panel">

## Selecting more than one page

Clear filters and search, tick the header checkbox, then use **Select all N** in the actions bar. It selects the whole catalogue across pages. It is not offered while a filter or search is active, so to bulk edit a filtered subset larger than one page, work a page at a time.

</section>

<section class="panel">

## When the change applies

| Selection | Result |
| --- | --- |
| Up to 100 products | Applied at once. The products are updated when the grid reloads |
| More than 100 | Queued and processed in the background. The form says so before you save |

A queued update is applied by Magento's background workers. If it never appears, those workers are not running on your store: ask whoever runs it to check, as described in [Bulk attribute updates](/admin/developer/operations/bulk-attribute-updates/). A developer can also change the cutoff of 100 products there.

</section>

<section class="panel">

## Not included yet

Advanced Inventory (stock settings across the selection) and bulk image changes are planned as a second phase.

</section>
