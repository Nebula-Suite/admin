---
title: "Finding your way around"
description: "Every admin page has the same four parts: the menu, the header bar across the top, the page itself, and a footer."
template: concept
edition: free
related:
  - /admin/user/using-the-admin/grids/
  - /admin/user/using-the-admin/forms/
  - /admin/user/getting-started/first-sign-in/
---

Every admin page has the same four parts: the menu, the header bar across the top, the page itself, and a footer. This page covers what Nebula changes. For everything else see the [Magento admin user guide](https://experienceleague.adobe.com/en/docs/commerce-admin/user-guides/home).

![The sidebar with pinned items](../images/using-the-admin/sidebar-pinned-light.png)
![The sidebar with pinned items](../images/using-the-admin/sidebar-pinned-dark.png)

## Where to start

Pick the card for what you want to do.

<div class="cards">
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#the-menu">The menu</a></h3>
<p class="card-body">Collapse, pin and reorder entries.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#where-things-moved">Where things moved</a></h3>
<p class="card-body">Where stock Magento menu entries went.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#putting-the-menu-somewhere-else">Putting the menu somewhere else</a></h3>
<p class="card-body">Sidebar, top bar or Magento rail.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#the-search-palette">The search palette</a></h3>
<p class="card-body">Open it with Cmd or Ctrl and K.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#the-header-bar">The header bar</a></h3>
<p class="card-body">Date, notifications, light or dark switch and account menu.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#the-footer">The footer</a></h3>
<p class="card-body">The copyright line and the ShopInfo button.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#messages">Messages</a></h3>
<p class="card-body">Save, warning and error cards at the top.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#stores-configuration">Stores, Configuration</a></h3>
<p class="card-body">The section menu beside the form.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
</div>


<section class="panel">

## The menu

By default the menu is a column down the left of the screen.

Some menu entries carry a small count badge. That is the number of items waiting for attention in that area. Out of the box exactly one entry has one: Marketing, Pending Reviews, showing how many reviews are still waiting to be moderated. A count above ninety-nine is shown as `99+`. An extension can add a badge to any other entry. Badges appear in the sidebar and in the Magento rail, but not in the top bar.

| Control | What it does |
| --- | --- |
| The arrows button in the header, at the left | Collapses the menu to a narrow strip, or expands it again |
| The pin icon on a leaf entry | Adds the page to the Pinned group at the top of the menu, or removes it |
| The grip handle on a pinned entry | Drag to reorder your pinned items |

Pins are yours alone. They do not affect anyone else's menu. They are saved against your administrator account rather than in your browser, so they follow you to any machine you sign in from. The page reloads each time you pin or unpin.

Your collapsed or expanded choice is remembered in your browser. On a tablet or a phone the menu is a drawer that starts closed on every page.

Below the menu sits a short footer. **Help & Support** opens Adobe's Commerce admin manual in a new tab, which describes the stock admin rather than this one. **What's new** does not open anything yet, and the number beside it is a fixed placeholder. The version line is a fixed string. Read the installed version in the ShopInfo panel described below.

</section>

<section class="panel">

## Where things moved

Nebula does not only restyle the menu, it flattens it. Sub-menus that existed only to hold three or four items are gone, and their contents sit directly under the top-level entry. If you know the stock admin, this is where your habits will miss.

| In the stock admin | In Nebula |
| --- | --- |
| Catalog, Inventory, Products and Categories | The Inventory grouping above Products and Categories is gone. Sources and Stocks are untouched and stay under Stores, Inventory |
| Catalog, Products and Categories | Catalog carries Products, Categories, Attributes and Attribute Sets directly |
| Sales, Operations, Orders | Sales carries Orders, Invoices, Shipments, Credit Memos, Transactions, Billing Agreements and Payment Services directly |
| Marketing, Promotions, Communications, SEO & Search, User Content | All four sub-menus are gone. Every item sits directly under Marketing |
| Content, Elements, Pages | Content carries Pages, Blocks, Widgets, Design and Media directly |
| Content, Media, Media Gallery | Content, Media. Nebula's own gallery takes the slot on the same permission, so no role changes |
| Stores, Attributes | Attributes and Attribute Sets appear under Catalog as well, and Stores, Attributes lists them as Product and Attribute Set beside Rating |
| Stores, Other Settings | Gone. Order Status was never inside it: it already sat under Stores, Settings, and Nebula keeps it there |
| Advanced Reporting, Business Intelligence and Marketplace Partners | Removed from the menu. These are sign-up pages for hosted Adobe products rather than working admin screens. The routes still answer for anyone with a bookmark or an existing subscription |

</section>

<section class="panel">

## Putting the menu somewhere else

![The horizontal top menu](../images/using-the-admin/menu-top-position-light.png)
![The horizontal top menu](../images/using-the-admin/menu-top-position-dark.png)
The menu can sit across the top of the screen instead of down the side. Set **Menu Position** in [Configuration](/admin/developer/configuration/) under Nebula, Nebula Admin Theme, Settings.

| Option | What you get | What it does not have |
| --- | --- | --- |
| Sidebar | A column down the left. This is the default | Nothing. Every control described above is here |
| Top | A horizontal bar of icons across the top, each opening a dropdown. Hovering an icon names the section | The Pinned group, the pin buttons, the drag handles, the count badges, the collapse button and the menu footer with Help & Support, What's new and the version line |
| Magento rail | A narrow left rail showing an icon above a label for each section, with flyout sub-menus and count badges | The Pinned group, the pin buttons, the drag handles and the menu footer with Help & Support, What's new and the version line. The collapse button narrows the rail to its icons; a section still opens its flyout, and an entry without one shows its name as a tooltip |

Pinning is a sidebar feature only. Switching position does not delete your pins: they are held on your account, so they reappear the moment the menu is set back to Sidebar.

</section>

<section class="panel">

## The search palette

Press <kbd>Cmd</kbd> + <kbd>K</kbd> on macOS or <kbd>Ctrl</kbd> + <kbd>K</kbd> elsewhere, anywhere in the admin. A search box opens over the page.

Type any part of what you are looking for. Every space-separated word has to appear in the entry's name or in the trail of menu names above it, in any order, so `stat ord` finds **Stores, Settings, Order Status**.

The palette searches three things:

- every admin page your role may open;
- every settings section and settings group your role may open inside Stores, Configuration (not individual fields);
- records your role may open: customers, orders, products, categories, invoices, shipments, credit memos, CMS pages, CMS blocks, cart price rules, product attributes, customer groups, URL rewrites, store views and admin users. Records load once you have typed three characters, at most five per kind.

The list shows twelve entries at most, admin pages first and settings after. Nothing is scored, so a broad word such as `enable` can bury the group you want. Type another fragment of its name instead of looking for more results. Choosing a settings group opens that page with the group already open.

Move with <kbd>Up</kbd> and <kbd>Down</kbd>, open with <kbd>Enter</kbd>, close with <kbd>Esc</kbd>.

### Pins and recent entries

With an empty box the palette lists your pinned entries first, then the last eight pages and records you opened. To pin an entry, move to it and press <kbd>Alt</kbd> + <kbd>P</kbd>, or click the bookmark icon on its row.

Unlike menu pins, these pins and recent entries are kept in your browser, separately for each admin user, so they do not follow you to another browser. Only a reference to each entry is stored. An entry your role can no longer reach is left out and forgotten.

</section>

<section class="panel">

## The header bar

The header holds the menu collapse button, today's date, the notification bell, a light and dark switch, and the account menu (**Account Settings**, **View Storefront**, **Sign Out**).

The bell shows the three most recent unread notifications and is drawn only for roles that hold the `Magento_AdminNotification::show_toolbar` permission. A role without it gets no bell, and System, Other Settings, Notifications is then the only way to the list.

Dark mode follows your computer's own setting until you press the sun or moon once. After that your choice is remembered in that browser, for you alone.

</section>

<section class="panel">

## The footer

Every admin page ends with a footer: the copyright line on the left and a **ShopInfo** button on the right.

![The ShopInfo panel open above the admin footer](../images/using-the-admin/footer-shopinfo-light.png)
![The ShopInfo panel open above the admin footer](../images/using-the-admin/footer-shopinfo-dark.png)
Press it and a panel opens upward. It shows the Magento or Mage-OS version, the Nebula Admin version with a badge naming the installed edition, and a chip naming the mode the store is running in: **Default**, **Developer** or **Production**. A row for the Hyvä Theme Module appears when that module is installed. Nebula takes Magento's own version lines out of the footer, so this panel is where they now are.

</section>

<section class="panel">

## Messages

A save confirmation, a warning or an error arrives as a card that slides down at the top centre of the screen, with a bar counting down. It closes itself after about five seconds. Hovering stops the countdown, the pause button freezes the card, and the cross closes it.

Read an error before it goes: the message is not left anywhere on the page afterwards, and there is no history of dismissed cards.

</section>

<section class="panel">

## Stores, Configuration

Configuration is one screen with a section menu beside a form. The section menu groups every settings section under its tab heading, and the tab holding the section you are editing is already open.

![The configuration section rail](../images/using-the-admin/config-section-rail-light.png)
![The configuration section rail](../images/using-the-admin/config-section-rail-dark.png)

Type in the **Search config** box at the top of the section menu to narrow it. Two or more characters opens every tab and shows only the sections whose names match.

Each settings group on the right is a panel that starts closed. Every group heading also carries a pin at its right-hand end. A pinned group opens by itself every time you come back to that settings page. These pins are yours alone, stored against your administrator account, and separate from the menu pins in the sidebar. A few third-party payment groups that keep their vendor's own rendering show no pin.

Saving submits the whole section rather than the group you opened, so a select you never touched is saved at whatever it is currently showing. [Configuration](/admin/developer/configuration/) warns where that matters. Which Nebula groups accept a website or store-view value is listed under [Scope](/admin/developer/configuration/#scope).

Where the section menu sits is a setting of its own, **Configuration Menu Position**, in [Configuration](/admin/developer/configuration/) under Nebula, Nebula Admin Theme, Settings.

| Option | What you get |
| --- | --- |
| Sidebar | A fixed left column. Nothing to open or close |
| Rail | The same column, with a control that collapses it to a strip and gives the width back to the form. Your choice is remembered |
| Toolbar | No column at all. The menu is behind a **Sections** button beside the scope picker. <kbd>Esc</kbd> or a click outside closes it, and it never reopens itself after a page load |

Choose Toolbar if you work on a narrow screen with the main menu collapsed.

</section>
