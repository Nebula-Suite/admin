---
title: Product form layout
description: "Lay out the product edit page per admin role, set panel widths and start states, and let admins arrange it for themselves."
template: task
edition: pro
sidebar:
  badge: Pro
related:
  - /admin/user/using-the-admin/catalog/
  - /admin/user/using-the-admin/forms/
---

Product Form Layout decides how the panels of the product edit page are arranged for each admin role. A content editor can get a short form with the description and images first, while a merchandiser keeps pricing and stock at the top. The layout only orders, sizes and opens panels. It never shows a panel the role cannot see and it does not change permissions.

Everything else on the product page works as described in [Working with forms](/admin/user/using-the-admin/forms/).

<div class="cards">
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#product-form-panel-grid-per-role">Product form panel grid per role</a></h3>
<p class="card-body">Order, width and start state per role.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#field-order-inside-panels">Field order inside panels</a></h3>
<p class="card-body">Move fields within a panel.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#tabbed-product-form-grids">Tabbed product form grids</a></h3>
<p class="card-body">One grid per tab.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#personal-product-form-layout">Personal product form layout</a></h3>
<p class="card-body">Arrange the page for yourself.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#use-default-layout-reset">Use Default Layout reset</a></h3>
<p class="card-body">Drop a role layout.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
</div>

<section class="panel">

## Before you start

* Nebula Pro. Product Form Layout is a Pro feature.
* The permission System > Form Layouts > Product Form to edit role layouts, or System > Form Layouts > Personal Panel Layout on Product Form to arrange the page for yourself.
* The admin roles you want to lay out, under System > Permissions > User Roles.

</section>

<section class="panel">

## Product form panel grid per role

The panels at the top of the product page (Product Details, Categories, Pricing, Media and so on) form one grid of 12 columns. Each panel takes a third, half, two thirds or the full width, and the grid fills row by row in list order. Two half width panels next to each other in the list sit side by side.

![Form Layouts, Product Form, with the role Docs Content and Marketing picked](../images/using-the-admin/product-form-layout-editor.png)

To give the content team a simpler product form:

1. Go to System > Form Layouts > Product Form.
2. Under Role, pick the role, for example Content and Marketing.
3. Drag each panel by its handle, or use the arrow buttons, until the panels the team uses come first.
4. Under Width and start state, set each panel's width. Panels whose content needs room, such as Configurable Variations, do not offer the narrow widths.
5. Set each panel to Open, Closed or Form default. Form default lets the product page decide: the first panel of the grid, and of each tab, opens.
6. Click Save Layout.

Admins in that role see the new layout the next time they open a product. Roles without a layout of their own follow the default layout.

![The product edit page as a Content and Marketing admin](../images/using-the-admin/product-form-layout-slim-product.png)

Good to know:

* A panel a product does not have (Bundle Items on a simple product, for example) leaves no gap.
* Panels that only show for certain product types are named with those types in the list.
* On narrow screens the grid shows one panel per row, in list order.
* A panel added later by another extension still shows up, after the panels the layout lists.

You need the permission System > Form Layouts > Product Form to edit layouts.

</section>

<section class="panel">

## Field order inside panels

Inside a panel the fields can be put in the order your team works in. A field only moves within its own panel, never to another one.

1. On System > Form Layouts > Product Form, pick the role.
2. Under a panel, open Fields.
3. Drag the fields, or use the arrow buttons, into the order you want.
4. Click Save Layout.

Fields marked Fixed keep their place. These are fields drawn by a panel of their own, such as Special Price, or panels drawn as a whole, such as Inventory.

![Fields opened under Product Details with a saved field order](../images/using-the-admin/product-form-layout-fields.png)

</section>

<section class="panel">

## Tabbed product form grids

With Stores > Configuration > Nebula > Use tabbed edit layouts set to Yes, the product page is split into tabs. Each tab is then a grid of its own. The Product Form screen lists each tab as a separate grid, and a panel's order and width apply inside its tab. A panel never leaves its tab.

One layout per role serves both the tabbed and the single page form, so switching the setting does not lose a role's layout.

![The Product Form layout editor with one grid per tab](../images/using-the-admin/product-form-layout-tabbed.png)

</section>

<section class="panel">

## Personal product form layout

Admins can also arrange the product page for themselves, on top of their role's layout.

1. Open any product in Catalog > Products.
2. Drag a panel by the handle beside its title, or focus the handle and press the up or down arrow key.
3. Open or close panels as you like.

Every change is saved at once and applies to every product you open. To go back to your role's layout, click Reset to role layout above the grid.

![The product edit page with panel handles and Reset to role layout](../images/using-the-admin/product-form-layout-personal.png)

Your own layout keeps only panel order and open or closed state. Widths and field order always follow the role. A panel your role adds later keeps the role's place.

This needs the permission System > Form Layouts > Personal Panel Layout on Product Form. Without it, the role's layout applies, even if you saved one before.

</section>

<section class="panel">

## Use Default Layout reset

To drop a role's own layout and go back to the shipped default:

1. On System > Form Layouts > Product Form, pick the role.
2. Click Use Default Layout.

The role follows the default panel layout again. Personal layouts of admins in that role are kept and still apply on top.

![The Use Default Layout button on a role layout](../images/using-the-admin/product-form-layout-default.png)

</section>
