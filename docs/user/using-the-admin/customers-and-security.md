---
title: "Customers and security"
description: "Customer password and sign in actions, passkeys, two step verification and role templates in Nebula."
template: concept
edition: free
related:
  - /admin/user/using-the-admin/customer-password/
  - /admin/user/using-the-admin/sales/
  - /admin/user/getting-started/first-sign-in/
---

Customers, users and roles work as in Magento. See the [Magento user guide](https://experienceleague.adobe.com/en/docs/commerce-admin/user-guides/home). Only what Nebula adds or changes is below.

## Where to start

Pick the card for what you want to do.

<div class="cards">
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#the-password-and-security-panel">The Password and Security panel</a></h3>
<p class="card-body">Reset, set or force a new sign in for a customer.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#setting-a-password">Setting a password</a></h3>
<p class="card-body">A temporary password for a customer who cannot reach their email.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#the-internal-note">The internal note</a></h3>
<p class="card-body">A note for colleagues that the customer never sees.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#signing-in-as-a-customer">Signing in as a customer</a></h3>
<p class="card-body">See the storefront the way they do.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#a-customers-passkeys-and-two-step-verification">A customer's passkeys and two step verification</a></h3>
<p class="card-body">Remove passkeys or turn off two step so they can start again.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#your-own-passkeys">Your own passkeys</a></h3>
<p class="card-body">Add and manage the passkeys you sign in with.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#your-own-two-step-verification">Your own two step verification</a></h3>
<p class="card-body">Nebula's own second factor, and when it applies.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#roles">Roles</a></h3>
<p class="card-body">Ten role templates, role users and field permissions.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
</div>


<section class="panel">

## The Password and Security panel

![The Password and Security panel on a customer](../images/using-the-admin/customer-password-panel-light.png)
![The Password and Security panel on a customer](../images/using-the-admin/customer-password-panel-dark.png)
Open a customer from Customers > All Customers and go to **Password & Security**. The rows only appear once the customer has been saved.

| Row | What it does |
| --- | --- |
| Reset Password | Sends the customer a link to choose a new password. Asks first |
| Set Password | Sets a password on their behalf. See below |
| Force Sign-In | Requires the customer to sign in again on their next visit |
| Allow remote shopping assistance | The customer's consent to being signed in as. They can give and withdraw it themselves |
| Login as Customer | Opens the storefront signed in as this customer |

:::note[Two stock actions are not on this screen]
**Create Order** from a customer is not offered here. Start the order from Sales, Orders, Create New Order and pick the customer there. **Unlock** is not a row of its own either. Unlocking is a tick box inside the Set Password dialog, so a locked account cannot be unlocked without setting a password at the same time. Both were buttons on the core `customer_form` component, which Nebula removes because the customer screen is its own form.
:::

</section>

<section class="panel">

## Setting a password

Set Password sets a temporary password for a customer who cannot reach their email. The dialog, the options and the error messages are on [Setting a customer's password](/admin/user/using-the-admin/customer-password/).

### What happens next

The customer is signed out everywhere. The next time they sign in, the storefront sends them to the change-password form from wherever they are, with the notice **Your password was set by our team. Please choose your own before you continue.** The gate is not limited to their account pages, so a category page, a search or checkout redirects as well. What stays reachable is the account page and its save, sign out and the page after it, and the pages behind a reset link. The storefront's own header data keeps loading throughout. They are then offered a passkey or an authenticator app, which they can ignore.

:::caution[A reset link does not end the prompt]
The `nebula_must_change_password` flag comes off only when the customer changes their password from inside their account, supplying the current one. A customer who uses **Forgot your password** and follows the reset link ends up with a password of their own but keeps the flag, so the next sign-in sends them to the change-password form again and they have to change it a second time. Tell them the way out is Account Information, Change Password.
:::

</section>

<section class="panel">

## The internal note

The **Internal Note** panel on a customer holds a short note for colleagues, such as "prefers pickup" or "VAT exempt, check papers". Type it and save the customer. Empty the field and save to remove it. A note holds up to 2000 characters.

Only staff see the note, in the admin. It is not shown on the storefront or in the customer's account, and not sent in emails. Deleting the customer deletes the note.

The permission is **View And Edit The Internal Customer Note**, under Customers. Without it the panel is not there. A role with an explicit list of permissions needs the box ticked first.

</section>

<section class="panel">

## Signing in as a customer

The Login as Customer rows are hidden rather than greyed out when the store is not set up for them, so a missing row is a setting or a permission and not a fault. All three of these must be true before the rows are drawn:

- **The modules are enabled.** `Magento_LoginAsCustomer` and `Magento_LoginAsCustomerAdminUi`.
- **The feature is on.** `login_as_customer/general/enabled` is set to Yes.
- **Your role holds the permission.** `Magento_LoginAsCustomer::login`. A role without it sees no row at all.

Press **Start session…** in the Password and Security panel and confirm. A store view is asked for only when `login_as_customer/general/store_view_manual_choice_enabled` is on and the customer has more than one. While a session is open the row offers **End session**.

The customer must have allowed remote shopping assistance first. The **Allow remote shopping assistance** row is where you record that consent, and customers can give and withdraw it themselves from their account. That row needs `Magento_LoginAsCustomerAssistance`. Changing the consent needs the separate `Magento_LoginAsCustomer::allow_shopping_assistance` permission, and a role without it sees the row with its switch greyed out. Without the module the row is absent and Nebula records no consent, which leaves the question of whether a session is allowed to Magento's own check.

</section>

<section class="panel">

## A customer's passkeys and two-step verification

The customer edit screen shows how many passkeys the customer has registered and whether two-step verification is on, with how many recovery codes remain.

Both are set up by the customer on their own device, and neither can be created for them. Clear them only when the customer is locked out:

| Button | What it does |
| --- | --- |
| Remove all passkeys | Deletes every passkey on that account, so the customer can register again |
| Turn off two-step verification | Switches it off, so the customer can set it up again |

The customer list can show the same information. Two columns, **Passkeys** and **2-Step**, are hidden by default. Turn them on from the **Columns** menu. Both can be filtered, so you can list every customer with no passkey, or everyone with two-step verification on.

</section>

<section class="panel">

## Your own passkeys

![The My Passkeys page](../images/using-the-admin/admin-passkeys-light.png)
![The My Passkeys page](../images/using-the-admin/admin-passkeys-dark.png)

System > Permissions > My Passkeys manages the passkeys you use to sign in to the admin. **Add Passkey** asks for a name to tell your passkeys apart, then follows your browser's prompt. The table shows created and last used dates (**Never** if unused), with **Rename** in place and **Delete**, which asks first.

A passkey can only be created by the person who will use it, on their own device. An administrator editing another user can remove that user's passkeys so they can start again, but cannot create one for them.

</section>

<section class="panel">

## Your own two-step verification

System > Permissions > 2FA is Nebula's own second factor, and it asks for a code from an authenticator app when you sign in. It is asked for only on an install where `Magento_TwoFactorAuth` is disabled, which is the install this section describes.

:::caution[On a stock install this is not the factor you are challenged for]
`Magento_TwoFactorAuth` is enabled on a stock install, and Nebula's own enforcement stands down whenever it is. [Security](/admin/developer/operations/security/) explains why. Enrolling here then writes a second authenticator entry, in Nebula's own tables, that is never asked for at sign-in, and opening the challenge page sends you to the dashboard. The factor you are actually challenged for is the provider you chose at [first sign-in](/admin/user/getting-started/first-sign-in/), and its recovery is Magento's rather than the recovery codes described below. A passkey sign-in can waive Magento's challenge through **A passkey satisfies two-factor authentication**, `nebula_passkey/general/passkey_satisfies_2fa`.
:::

Press **Set up two-step verification**, scan the QR code with an authenticator app (the key is printed for typing in by hand) and enter the six digit code. The page then shows how many recovery codes remain, with **Generate new recovery codes** and **Turn off two-step verification**. Recovery codes are shown once, work once each, and get you back in if you lose your authenticator.

</section>

<section class="panel">

## Roles

System > Permissions > User Roles decides what each administrator may open and do.

The role screen offers ten starting points based on a job, so you need not build the permission tree from nothing.

| Template | What it grants |
| --- | --- |
| Developer | Full access, including the tools that can take a live site down. The only template that grants everything |
| Store Owner | Everything except cache and index tools, backups, integrations, the encryption key and extension management |
| Store Manager | Sales, Catalog, Customers, Carts, Marketing, Content and Reports, plus attributes and tax. Cannot change configuration |
| Merchandiser | Catalog, inventory, catalog price rules, attributes, ratings and search terms. No orders and no customers |
| Content and Marketing | Campaigns, CMS, email, newsletters, SEO, reviews and product content. Cannot change price or inventory |
| Sales Agent | Processes orders, customers and carts. Cannot issue credit memos, cancel orders or capture payment |
| Sales Supervisor | Everything a Sales Agent can do, plus credit memos, cancellations and payment actions |
| Customer Service | Customer records, login as customer, reviews, and order view, comment, email and reorder |
| Finance | Invoices, credit memos, transactions, billing agreements, every report, tax settings and currency rates |
| Analyst | The dashboard and every report, and nothing else |

Every template also grants the two permissions an administrator needs to answer two-step
verification at sign-in. They are not part of the job the template describes, and a role without
them cannot reach any screen at all on a store with two-step on.

![The role template picker](../images/using-the-admin/role-template-picker-light.png)
![The role template picker](../images/using-the-admin/role-template-picker-dark.png)
Click a template card to preview it. **Replace** swaps the role's permissions for the template's, **Add to current** adds them on top, and a chip shows how many would be added and removed. **Apply to tree** ticks the tree to match. Nothing is saved until the role's own **Save**, and **Cancel** clears the preview. Permissions a card names that are not installed are skipped.

### Role Users

![The Role Users section of a role with the user list open](../images/using-the-admin/role-users-tab-light.png)
![The Role Users section of a role with the user list open](../images/using-the-admin/role-users-tab-dark.png)
**Role Users** is the last section of the role screen, where people are put into the role. On an unsaved role it only says **Save the role first to assign users to it.** The list opens on **In this role**, switches to **All users**, and filters by name, email or username. The **Assigned: n** chip counts every ticked box, including ones a filter hides.

An administrator holds one role. Ticking someone with a **Current Role** asks **Reassign user?**, and **Yes, move** takes them out of that role. Nothing is written until the role's **Save**, which needs your own password in **Your Current Password**.

### Adding an administrator

![The admin user form with the User Role panel](../images/using-the-admin/admin-user-form-light.png)
![The admin user form with the User Role panel](../images/using-the-admin/admin-user-form-dark.png)
On System > Permissions > All Users, the role is **Assigned Role**, one dropdown on the same page instead of a grid of radio buttons on a second tab. Nothing is saved without your own password under **Your Current Password**. A saved user also has **Force Sign-In** (revokes their tokens, so they are signed out of the admin and any API session) and **Delete User**, both of which ask first.

### Permissions that hide a field

Some permissions protect a single field rather than a whole page. Price and inventory on the product screen work this way.

If your role does not hold the permission, the field is not shown to you at all. For inventory that is the whole Inventory section, Advanced Inventory and stock per source included. It is not greyed out and there is no message, because there is nothing for you to decide. The same rule is enforced when the product is saved from the admin form and when it is written through the REST API. It also covers a CSV import run from the admin: a file with a row that would change the field fails validation. It does not cover an import or anything else run on the server from the command line.

If a product field you expect is missing, that is the reason. Ask whoever manages your roles.

</section>
