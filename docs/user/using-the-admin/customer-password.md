---
title: "Setting a customer's password"
description: "Set a temporary password on a customer's account from the Password and Security panel."
template: task
edition: free
related:
  - /admin/user/using-the-admin/customers-and-security/
  - /admin/developer/getting-started/two-step-verification/
---

Setting a customer's password is a Nebula addition. For the rest of the customer screen, see the [Magento user guide](https://experienceleague.adobe.com/en/docs/commerce-admin/user-guides/home).

Use it when a customer cannot reach their email and needs to order now. The password is temporary, so nobody but the customer knows the final one. Sending a reset email is the better first move, because a link only the account holder can open is safer than a password an employee knows. To see what the customer sees, use **Login as Customer** from the same panel instead (see [Customers and security](/admin/user/using-the-admin/customers-and-security/)).

It cannot be done in bulk, and the old password is never shown, because it is not stored.

<section class="panel">

## Before you start

* The permission **Set A Customer's Password**. Setting a password is its own permission, separate from editing a customer. If the **Set Password…** button is missing, ask whoever manages your admin roles for it.
* Your own administrator password, which the dialog asks for.

</section>

<section class="panel">

## Setting a password

1. Open Customers > All Customers and edit the customer.
2. In **Password & Security**, click **Set Password…**.
3. Type a password, or press **Generate**. Generate reveals what it made and leaves out characters people mishear on a telephone (no l against 1, no O against 0). **Copy** puts it on your clipboard.
4. Under **Confirm it is you**, type your own administrator password.
5. Choose the options and click **Set password**.

The rule your store enforces is written under the field. A password that breaks it is refused with the rule named.

| Option | Default | When to change it |
| --- | --- | --- |
| Email the customer that their password changed | On | Turn it off only when the customer is in front of you |
| Unlock the account | Off, shown only on a locked account | Tick it to let the customer straight back in. Leave it if the lock came from someone guessing |

</section>

<section class="panel">

## What happens next

- The customer is signed out on every device, at once.
- They receive an email, unless you turned it off. Which template is sent is set under Stores > Configuration > Nebula > Admin Theme > Customer Passwords.
- At the next sign-in they are sent to the change-password form until they choose their own. The full account of that gate is on [Customers and security](/admin/user/using-the-admin/customers-and-security/).
- They are then offered a passkey or an authenticator app, which they can ignore.

</section>

<section class="panel">

## If it refuses

<details>
<summary>Messages and what they mean</summary>

| Message | Meaning |
| --- | --- |
| That is not your password | Your administrator password was wrong. Three wrong answers in one session signs you out of the admin |
| A message about length or character types | The password does not meet your store's policy |
| The password can't be the same as the email address | Exactly that |

</details>

</section>
