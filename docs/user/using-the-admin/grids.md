---
title: "Working with lists"
description: "What Nebula adds to admin lists: saved views, column choice, mass actions, export and cards on narrow screens."
template: concept
edition: free
related:
  - /admin/user/using-the-admin/forms/
  - /admin/user/using-the-admin/navigation/
  - /admin/user/using-the-admin/bulk-attribute-editing/
---

Almost every listing in the admin is the same Nebula list: orders, products, customers, CMS pages, cache types. Search, filters, sorting and paging work as in the [Magento admin user guide](https://experienceleague.adobe.com/en/docs/commerce-admin/user-guides/home). This page covers what is different.

Searching, filtering, sorting and paging each reload the page, so your work is in the address bar and a bookmark or the back button behaves as you would expect.

## Where to start

Pick the card for what you want to do.

<div class="cards">
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#filters">Filters</a></h3>
<p class="card-body">Ranges, popovers and search boxes.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#columns">Columns</a></h3>
<p class="card-body">Show or hide what you see.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#saved-views">Saved views</a></h3>
<p class="card-body">Keep a set up under a name.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#mass-actions">Mass actions</a></h3>
<p class="card-body">Which lists have them.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#exporting">Exporting</a></h3>
<p class="card-body">Download what you see as CSV.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#on-a-narrow-screen">On a narrow screen</a></h3>
<p class="card-body">Rows become cards.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
</div>

<section class="panel">

## Filters

A date or number range opens a small popover with a **From** and a **To** box. **Apply** commits the pair, **Clear** empties both and reloads without that filter. <kbd>Enter</kbd> in either box does the same as **Apply**, and so does clicking elsewhere on the page.

![The date range filter popover open on a list](../images/using-the-admin/grid-date-range-filter-light.png)
![The date range filter popover open on a list](../images/using-the-admin/grid-date-range-filter-dark.png)
:::caution[<kbd>Esc</kbd> does not apply a range]
<kbd>Esc</kbd> only closes the popover. What you typed stays in the boxes, but the list is not filtered until you press **Apply**, press <kbd>Enter</kbd>, or click away.
:::

A column with too many choices for a dropdown filters through a search box instead. The Categories column on the product list works this way: type part of a category name and pick from the matches.

</section>

<section class="panel">

## Columns

Open **Columns** to tick and untick what you want to see. **Hide all** and **Show all** act on every column at once. Your choice is remembered per list, per browser, and is yours alone.

</section>

<section class="panel">

## Saved views

![The saved views menu on a grid](../images/using-the-admin/grid-saved-views-light.png)
![The saved views menu on a grid](../images/using-the-admin/grid-saved-views-dark.png)
A view remembers the filters you have applied, the sort column and direction, how many rows a page holds, and the columns you have hidden. Set the list up, open **Views**, type a name in **Save current as** and press **Save**. Click the view's name later to apply all four.

| Action | What it does |
| --- | --- |
| Set default | Marks the view with a star. Its filters, sort and rows per page are applied when you open this list fresh from the menu |
| Rename | Changes the name only |
| Delete | Asks first, then removes the view |

A default view does not reapply hidden columns. Those come back from the last column choice you made on that list.

A view is a snapshot taken when you press **Save**. There is no update action: to change one, set the list up again, save it under a new name and delete the old one. Saving under an existing name gives you two views of that name. Views are per administrator.

</section>

<section class="panel">

## Mass actions

A list with mass actions shows a checkbox at the start of each row. Select rows, press an action in the toolbar, and confirm in the box that names the action and the row count. Nothing happens until you press **Confirm**. Print actions are the exception: they change nothing, so the PDF downloads at once. A list without mass actions draws no checkbox column.

<details>
<summary>Mass actions per list</summary>

| List | Mass actions |
| --- | --- |
| Products | Delete, Update Attributes, Change Status |
| Orders | Cancel Orders, Hold Orders, Unhold Orders, Print Invoices, Print Packing Slips, Print Credit Memos, Print All, Print Shipping Labels |
| Invoices | Print Invoices |
| Shipments | Print Packing Slips, Print Shipping Labels |
| Credit Memos | Print Credit Memos |
| Customers | Delete, Assign a Customer Group, Subscribe to Newsletter, Unsubscribe from Newsletter |
| CMS Pages | Delete, Enable, Disable |
| Landing Pages | Enable, Disable, Duplicate, Delete |
| Product Labels | Enable, Disable, Delete |
| Reviews and Pending Reviews | Delete, Update Status |
| Cart Price Rule coupons | Delete, Export CSV, Export XML |
| Search Synonyms | Delete |
| Newsletter Subscribers | Unsubscribe, Delete |
| Newsletter Problems | Unsubscribe Selected, Delete Selected Problems |
| Cache Management | Refresh, plus Enable and Disable in developer mode |
| Index Management | Update on Save, Update by Schedule, Invalidate |
| Notifications | Mark as Read, Remove |
| Backups | Delete |
| Inventory Sources | Enable, Disable, Delete |
| Inventory Stocks | Delete |
| Refresh Statistics | Refresh Lifetime Statistics, Refresh Statistics for the Last Day |
| Locked Administrators | Unlock |
| Admin Users | Invite to set up 2FA |

</details>

:::note[Most lists have none]
Lists not named above ship without mass actions and have no checkbox column. That includes CMS Blocks, Customer Groups, Attribute Sets and URL Rewrites. There is no bulk invoice or ship on orders. Open the order, where those actions live. A developer can add mass actions to a list with a [grid overlay](/admin/developer/grids/grid-overlays/#add-a-mass-action).
:::

**Update Attributes** on the product list opens the bulk form described in [Bulk attribute editing](/admin/user/using-the-admin/bulk-attribute-editing/). For bulk changes beyond these actions use [System, Import](/admin/user/using-the-admin/system/#import).

</section>

<section class="panel">

## Exporting

**Export** downloads a CSV that honours the search, filters and sort you have applied. The file always carries every column the list defines (except row actions), including columns you hid through **Columns** or a saved view.

</section>

<section class="panel">

## On a narrow screen

![A list as cards on a phone](../images/using-the-admin/grid-cards-narrow-light.png)
![A list as cards on a phone](../images/using-the-admin/grid-cards-narrow-dark.png)

Below a certain width the table becomes a list of cards, one per row. A card leads with the most important value, carries a status badge where the list has one, and expands to show the rest. Row actions are on the card, and so are selection boxes on lists that have mass actions.

</section>
