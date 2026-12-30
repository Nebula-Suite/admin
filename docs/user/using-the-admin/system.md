---
title: "System"
description: "What Nebula changes on the dashboard, custom variables, stores, currencies, reports and admin theme settings."
template: concept
edition: free
related:
  - /admin/user/using-the-admin/navigation/
  - /admin/user/using-the-admin/customers-and-security/
  - /admin/developer/operations/caching-and-production/
---

Notifications, cache, indexes, bulk actions, backups, import and export are the stock screens in the Nebula theme and work as in Magento. See the [Magento user guide](https://experienceleague.adobe.com/en/docs/commerce-admin/user-guides/home). Lists follow [Working with lists](/admin/user/using-the-admin/grids/). Only what differs is below.

## Where to start

Pick the card for what you want to do.

<div class="cards">
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#the-dashboard">The dashboard</a></h3>
<p class="card-body">What the first screen shows.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#notifications">Notifications</a></h3>
<p class="card-body">The bell and the full list.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#custom-variables">Custom variables</a></h3>
<p class="card-body">Edit in a panel on the list.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#import">Import</a></h3>
<p class="card-body">The two step wizard.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#all-stores">All stores</a></h3>
<p class="card-body">Websites, stores and views as a tree.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#currency-rates-and-symbols">Currency rates and symbols</a></h3>
<p class="card-body">See the old rate before you save.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#reports">Reports</a></h3>
<p class="card-body">Filter bars and stale figures.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#switching-the-admin-theme">Switching the admin theme</a></h3>
<p class="card-body">The control in the menu.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#nebulas-own-settings">Nebula's own settings</a></h3>
<p class="card-body">Where Nebula settings live.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
</div>

<section class="panel">

## The dashboard

The dashboard greets you by name and shows lifetime sales if your role has the sales right. Stock Magento shows that figure to every role that can open the dashboard. The **Dashboard** tab starts with a period (the last 7, 30, 90 or 365 days, including today) and a store view. They apply to the key figures below them: total sales, orders, average order value, new customers and returning customer rate. Each shows how it changed from the period before and a small line with its course. You only see the figures your role allows, and they can be up to five minutes old. The returning customer rate is the share of orders from buyers who ordered before.

**Total sales** adds up the grand total of every order in the period, whatever its status, except cancelled orders. Orders that are not paid yet count too. The amount includes tax and shipping, after discounts, and refunds are not deducted. The average order value is that amount divided by the number of orders. Amounts are in the base currency of the store views you selected. For all store views, or store views with different base currencies, they are converted to the main currency, the base currency of the default configuration, at the rate stored on each order. An order in another currency without a stored rate counts as zero.

If your role has the sales right, three more parts follow the same period and store view:

- **Total sales over time** draws total sales per day, or per week when the period is over 90 days. The dashed line is the period before it, and its checkbox hides it. Point at the chart for the amounts of a day, or open **Show as table** for all of them.
- **Top products** lists the five products that sold the most pieces. The amounts include tax and are before discounts, so they do not add up to total sales.
- **Total sales by store view** shows the amount and the share of each store view. It is not shown when you select one store view, or when the shop has only one.

Below that are **Recent Orders**, **Bestsellers and Stats** (tabs for Bestsellers, Most Viewed Products, New Customers and Customers), **Needs Attention** cards for things waiting on someone, **Quick Links**, and **Search Intelligence** with **Recent Searches** and **Trending**. **Recent Orders** and **Bestsellers and Stats** only show if your role has the sales right. Named dashboard views and configurable widgets are part of Nebula Pro.

</section>

<section class="panel">

## Notifications

The bell in the header shows the unread count and the latest notifications. **View all notifications** opens the full list.

</section>

<section class="panel">

## Custom variables

![The custom variables list with the edit panel open](../images/using-the-admin/custom-variables-panel-light.png)
![The custom variables list with the edit panel open](../images/using-the-admin/custom-variables-panel-dark.png)
**Add New Variable** and **Edit** do not open a separate page. The list is swapped for an edit panel on the same screen. **Save Variable** returns to the list and **Save & Continue** keeps the panel open. Nothing is checked as you type, so a problem with the code is reported after you save. **Delete Variable** appears only on an existing variable and warns that anything still referencing it renders empty.

Variables are default scope only. There is no store view switcher and no per store view value.

</section>

<section class="panel">

## Import

System > Data Transfer > Import is the stock two step wizard (**Check Data**, then **Import**). Putting the **Empty attribute value constant** token in a cell clears that attribute, so change the token only if it could appear as real data in your file. Import is for file based bulk changes. For quick bulk edits, use the mass actions on Products and Customers.

</section>

<section class="panel">

## All stores

![The websites, stores and store views tree](../images/using-the-admin/stores-tree-light.png)
![The websites, stores and store views tree](../images/using-the-admin/stores-tree-dark.png)
Stores > All Stores shows websites, stores and store views as one tree. The search box filters all three levels at once, and **Expand all** and **Collapse all** open and close every branch. Each website row has a small **Store** link and each store row a small **View** link that open the create form with the parent filled in. A **Default** chip marks the defaults, and a dot beside a store view says whether it is **Active** or **Inactive**.

</section>

<section class="panel">

## Currency rates and symbols

![The currency rates matrix](../images/using-the-admin/currency-rates-light.png)
![The currency rates matrix](../images/using-the-admin/currency-rates-dark.png)
After you import rates, every box that already had a rate shows **Old rate:** and the previous figure underneath, so you can see what you are about to overwrite. Nothing is stored until you press **Save Currency Rates**.

On Currency Symbols, each allowed currency has a **Use Standard** toggle. Leave it on to use the standard symbol (shown beside the toggle). Switch it off to type your own. The toggle works the opposite way round from a tick that means override.

</section>

<section class="panel">

## Reports

Most reports open with a filter bar carrying the report's title and a one line summary of what it counts. Date range reports offer **Period** (Day, Month, Year), **From**, **To** and **Show Report**, and nothing is recalculated until you press it. Customer Orders, Customer Totals and New Accounts have no Period. Products in Carts and Abandoned Carts read the carts as they are now, so they have no date range.

Read the summary line before trusting the totals. The Orders Report leaves cancelled orders out. The statistics backed reports (Orders, Coupons, Invoiced, Refunds, Shipping, Tax, Best-Selling Products) read stored statistics, so stale figures are fixed by refreshing under Reports > Statistics, not by reloading.

</section>

<section class="panel">

## Switching the admin theme

![The admin theme switcher in the sidebar](../images/using-the-admin/theme-switcher-widget-light.png)
![The admin theme switcher in the sidebar](../images/using-the-admin/theme-switcher-widget-dark.png)

A control in the admin menu reads **Admin theme** with the name of the theme in use. Open it, choose from **Switch admin interface**, and the admin reloads in that theme. It is controlled from [Configuration](/admin/developer/configuration/) under Nebula > Nebula Theme Switcher (**Enable Module** and **Active Admin Theme**, which the switcher writes for you).

</section>

<section class="panel">

## Nebula's own settings

Everything Nebula adds lives in [Configuration](/admin/developer/configuration/) under the Nebula tab, in the **Nebula Admin Theme** section.

<details>
<summary>Nebula Admin Theme setting groups</summary>

| Group | What it covers |
| --- | --- |
| Settings | Menu Position, Configuration Menu Position, Color Scheme, the tabbed edit layouts switch, Category View Type, and whether payment recommendations are shown |
| Login Screen | The logo, title, subtitle and tagline on the sign-in page |
| Admin Branding | The sidebar logo, the wordmark beside it, and the browser tab icon |
| Category Merchandiser | Whether the merchandiser is on, what its product search includes, and the merchandiser grid's columns and page size |
| Customer Passwords | Which email template goes to a customer after a member of staff sets their password |

</details>

Leave a branding field empty to keep Nebula's own wording, which is translated with the rest of the admin. Anything you type is shown exactly as you typed it.

</section>
