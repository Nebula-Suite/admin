---
title: "Sales"
description: "Where the Nebula order screen, order list and New Order screen differ from stock Magento."
template: concept
edition: free
related:
  - /admin/user/using-the-admin/customers-and-security/
  - /admin/user/using-the-admin/grids/
  - /admin/user/using-the-admin/marketing/
---

Orders, invoices, shipments, credit memos and transactions work as in Magento. The order screen and the New Order screen are Nebula's own. This page lists what is different. For the rest, see the [Magento user guide](https://experienceleague.adobe.com/en/docs/commerce-admin/user-guides/home).

## Where to start

Pick the card for what you want to do.

<div class="cards">
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#the-sales-menu">The Sales menu</a></h3>
<p class="card-body">Where each entry sits.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#the-order-list">The order list</a></h3>
<p class="card-body">Rows, bulk actions and printing.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#the-order-screen">The order screen</a></h3>
<p class="card-body">One page, buttons and documents.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#new-order">New Order</a></h3>
<p class="card-body">The rebuilt create screen.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
</div>

<section class="panel">

## The Sales menu

The stock Operations sub-menu is flattened, so every entry sits directly under Sales. Order statuses are not here. They are a store setting, under Stores > Settings > Order Status. See [Finding your way around](/admin/user/using-the-admin/navigation/) for the menu itself.

</section>

<section class="panel">

## The order list

Search, filters, columns and saved views are described in [Working with lists](/admin/user/using-the-admin/grids/). Four things are specific to the order list:

- **Clicking a row** opens the order, the same as the **View** action.
- **Printing** works from the list. Tick one or more orders and press **Print Invoices**, **Print Packing Slips**, **Print Credit Memos**, **Print All** or **Print Shipping Labels**. You get one PDF with the documents those orders already have. An order without them is skipped, and when there is nothing to print a message says so.
- **Cancel Orders, Hold Orders and Unhold Orders** work on every order you tick, and ask first. Orders that do not allow the change are skipped. Messages above the list say how many orders changed and how many did not. A role sees only the actions it has the right for.
- **A batch of orders cannot be invoiced or shipped** from the list. Open each order and act on it there.

</section>

<section class="panel">

## The order screen

![An order open in the admin](../images/using-the-admin/order-view-light.png)
![An order open in the admin](../images/using-the-admin/order-view-dark.png)
The screen is one page. The stock Information, Invoices, Shipments, Credit Memos, Comments History and Transactions tabs are gone, not hidden.

- **The header stays on screen** as you scroll. It holds the order number, a status badge, the customer's name and email, and the buttons.
- **The badge colour follows the state.** Amber means something is waiting on someone (New, Pending Payment, Payment Review, On Hold). Blue is Processing, green is Complete, red is Canceled and grey is anything else, including Closed.
- **The Qty cell** always shows Ordered, and adds a line for Invoiced, Shipped or Refunded as each happens.
- **Order History & Comments** is one timeline of your comments and the entries the system wrote. A green **Customer Notified** mark shows where the customer was emailed.
- **Invoices, shipments and credit memos** are not tabs on the order. To see the paperwork of one order, open the relevant list under Sales and filter its **Order #** column.

### Buttons

A button is only shown when it can be used. An order that is fully invoiced has no Invoice button, and a role without the email permission has no Send Email button. A missing button is the order's state or your role, not a fault. Roles are covered in [Customers and security](/admin/user/using-the-admin/customers-and-security/).

:::caution[Three buttons act without asking]
Hold and Unhold change the order at once with no confirmation dialog, because each undoes the other. Get Payment Update skips the dialog too, since it only asks the gateway for an answer. Every other change that cannot be undone asks first.
:::

:::note[There is no Edit button on the order]
Changing an address is the **Edit** link on the address panel, shown if your role may edit orders. There is no whole order edit.
:::

### Printing documents

The invoice, shipment and credit memo screens each have a **Print** button that downloads that document as a PDF. The Invoices, Shipments and Credit Memos lists print the rows you tick. A role sees only the print buttons it has the right for. The order screen itself has no Print button, as in Magento.

### Creating documents

Invoice, Ship and Credit Memo on the order open their own create screens. Nothing is billed, despatched or refunded until you submit. To send money back through the payment provider, open the invoice and use **Credit Memo** there: only that way the credit memo page offers **Refund** next to **Refund Offline**. A credit memo started from the order is always offline. A shipment view is shorter than the other two: no payment panel, no totals and no **Customer Notified** mark.

</section>

<section class="panel">

## New Order

![The New Order screen](../images/using-the-admin/order-create-light.png)
![The New Order screen](../images/using-the-admin/order-create-dark.png)

**Create New Order** on the order list is a rebuilt screen, not the stock one.

1. **Pick the customer** from the list, or press **Create New Customer**.
2. **Add Products** opens a search over the catalogue. Products you pick stay staged until you press **Add to Order**.
3. Change a quantity in place, or press **Remove item**. The Order Summary rail keeps up.
4. The account and address panels are ordinary Nebula form panels. See [Working with forms](/admin/user/using-the-admin/forms/).
5. Shipping, payment and **Gift Options** are each their own panel and each saves as you set it.
6. The **Order Summary** rail carries the Grand Total, an **Email order confirmation** tick box and **Submit Order**. The total changes as you add products and set a shipping method, so read it once more before you submit.

</section>
