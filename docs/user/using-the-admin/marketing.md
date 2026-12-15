---
title: "Marketing"
description: "What Nebula changes under Marketing: the flattened menu, the coupon dialogs, the condition tree, review moderation and search terms."
template: concept
edition: free
related:
  - /admin/user/using-the-admin/content/
  - /admin/user/using-the-admin/catalog/
  - /admin/user/using-the-admin/sales/
---

Marketing works as described in the [Magento admin user guide](https://experienceleague.adobe.com/en/docs/commerce-admin/user-guides/home), apart from what is listed here. The stock sub-menus (Promotions, Communications, SEO & Search, User Content) are gone, so every entry sits directly under Marketing. The email entries are covered in [Content](/admin/user/using-the-admin/content/).

Where this menu appears is a setting. **Menu Position** in [Configuration](/admin/developer/configuration/) under Nebula, Nebula Admin Theme, Settings puts the whole navigation in the sidebar, across the top, or in the Magento rail. See [Finding your way around](/admin/user/using-the-admin/navigation/).

## Where to start

Pick the card for what you want to do.

<div class="cards">
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#catalog-price-rules">Catalog price rules</a></h3>
<p class="card-body">Rules and their conditions.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#cart-price-rules">Cart price rules</a></h3>
<p class="card-body">Coupon dialogs and the generator.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#the-condition-tree">The condition tree</a></h3>
<p class="card-body">How rule conditions are built.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#reviews-and-pending-reviews">Reviews and pending reviews</a></h3>
<p class="card-body">Moderate a queue without leaving the review.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#search-terms-and-other-entries">Search terms and other entries</a></h3>
<p class="card-body">Synonyms, rewrites and the site map.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
</div>

<section class="panel">

## Catalog price rules

Rules work as in Magento, on the screen layout described in [Working with forms](/admin/user/using-the-admin/forms/). The conditions use the [condition tree](#the-condition-tree) below.

</section>

<section class="panel">

## Cart price rules

Clicking a row opens the full rule, whose fields are Magento's. Conditions use the [condition tree](#the-condition-tree) below.

### Coupons

Choosing a **Specific Coupon** or **Auto** coupon adds two buttons beside the rule's title: **Manage Coupon Codes** and **Coupon Codes**. Each opens its panel as a dialog over the page, closed with <kbd>Esc</kbd>, the cross, or a click outside. Switching back to No Coupon removes the buttons and closes an open dialog.

![The coupon code generator over a cart price rule](../images/using-the-admin/coupon-code-generator-light.png)
![The coupon code generator over a cart price rule](../images/using-the-admin/coupon-code-generator-dark.png)
**Manage Coupon Codes** is the generator. Its boxes (quantity, code length, format, prefix, suffix, dash interval) open pre-filled from the store's coupon defaults, so usually you set the quantity and press **Generate**.

:::caution[Save the rule before you generate]
On a rule that has never been saved the panel shows a **Save the rule first** chip and **Generate** does nothing. The generator also needs the coupon setting to be Auto, or Use Auto Generation on, and it reads the saved rule rather than what is on screen. Change either of those, save, then generate.
:::

Generating queues the work. Codes appear in the **Coupon Codes** dialog once the store's queue has processed the job, so reopen the dialog or reload if it is empty straight afterwards. **Coupon Codes** lists Coupon Code, Created, Used and Expires, with **Delete** (asks first), **Export CSV** and **Export XML** for ticked rows.

</section>

<section class="panel">

## The condition tree

![The item filter on a cart price rule](../images/using-the-admin/cart-rule-conditions-light.png)
![The item filter on a cart price rule](../images/using-the-admin/cart-rule-conditions-dark.png)

Both rule screens build their conditions the same way, and so does the item filter on a cart rule.

Each group starts with **If** *ALL* **of these conditions are TRUE:**. Switch ALL to ANY to match on any one row. **Condition** adds a row, **Group** adds a nested group with its own ALL or ANY, and the cross removes a row or group. Nothing is written until you save the rule.

Which operators a row offers depends on the attribute, so a Yes or No attribute offers only is, is not and is undefined. The value control also changes to suit the attribute:

| Attribute | What you get |
| --- | --- |
| Text or number | A box to type in |
| Dropdown with up to ten choices | A dropdown |
| Dropdown with more than ten choices | Chips for your picks and a **Choose** button that opens a searchable list |
| Category | The same chips and searchable list, showing each category's full path and ID. It starts on *is one of* |
| SKU | Chips for the products in the rule and a **Products** button that searches by name or SKU |

On a catalog price rule, and in the item filter on a cart price rule, the first box lists the product attributes whose **Use for Promo Rule Conditions** property is Yes, plus Category and Attribute Set. Set that property on the attribute itself, under Stores, Attributes, Product, and it appears here. The item filter adds Quantity in cart, Price in cart and Row total in cart to that list.

The Conditions tree on a cart price rule offers cart attributes only (subtotals, quantity, weight, payment and shipping method, shipping address fields).

</section>

<section class="panel">

## Reviews and pending reviews

Reviews and Pending Reviews are [lists](/admin/user/using-the-admin/grids/) with the mass actions **Delete** and **Update Status**. Pending Reviews has the same columns without Status.

![A review open for moderation](../images/using-the-admin/review-edit-rating-light.png)
![A review open for moderation](../images/using-the-admin/review-edit-rating-dark.png)

Clicking a row opens the review. Only an approved review reaches the storefront. **Visibility** is required and takes more than one store view. You may edit the review text, which is how a review gets published with a typo or an address taken out of it. Under **Detailed Rating**, click a star to set each rating scale; where no scale applies to the review's store views the panel says so.

The action bar adds **Previous**, **Next**, **Save and Previous** and **Save and Next**, so a moderation queue is worked through without returning to the list. A review opened from Pending Reviews returns you to Pending Reviews.

</section>

<section class="panel">

## Search terms and other entries

Clicking a row in Search Terms opens the term, where you can correct the query. A term with high popularity and zero results is a gap worth fixing.

Search Synonyms, URL Rewrites, Site Map and the newsletter lists work as in Magento. Two things to know:

- **Merge existing synonyms** is off by default, so a word already in another group in the same scope is refused rather than quietly joining two groups.
- The site map list has no Generate action. Files are written on the store's own schedule, and an old or empty **Last Generated** date means that job is not running.

:::note[Rewrites for a product, a category or a CMS page look different]
The Nebula form covers a custom rewrite. When you arrive having picked a specific product, category or CMS page, Magento's own screen takes over.
:::

Email templates and the shared header and footer are saved per store view as a store-scoped setting. See [Content](/admin/user/using-the-admin/content/) and [Configuration](/admin/developer/configuration/).

</section>
