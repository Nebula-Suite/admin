---
title: "First sign-in and two-step verification"
description: "Sign in to the Nebula admin for the first time and set up a passkey or an authenticator app as your second factor."
template: task
edition: free
related:
  - /admin/developer/getting-started/two-step-verification/
  - /admin/user/using-the-admin/navigation/
  - /admin/user/using-the-admin/customers-and-security/
---

The first time you sign in, Nebula asks you to set up a second factor: a passkey, an authenticator app, or both. At the end of this page you are signed in, and later sign-ins ask for the factor you chose. Nebula adds the passkey and its own authenticator app to Magento's two-step verification; the rest of the sign-in works like normal Magento.

<div class="cards">
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#sign-in-and-set-up-your-second-factor">Sign in and set up your second factor</a></h3>
<p class="card-body">The first sign-in, step by step.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#signing-in-with-a-passkey">Signing in with a passkey</a></h3>
<p class="card-body">No username, no password.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#a-passkey-can-be-the-whole-sign-in">A passkey can be the whole sign-in</a></h3>
<p class="card-body">When no second factor is asked.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#if-you-cannot-get-in">If you cannot get in</a></h3>
<p class="card-body">Password reset and lost devices.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#managing-passkeys-and-two-step">Managing passkeys and two-step</a></h3>
<p class="card-body">Your own and other administrators.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#customers">Customers</a></h3>
<p class="card-body">Passkeys on the storefront.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
</div>

<section class="panel">

## Before you start

* An administrator account: the username and password from whoever runs your store.
* One of these for the second factor. A device that can hold a passkey (Touch ID, Windows Hello, a phone or a security key), or an authenticator app on your phone.
* Access to the mailbox of your administrator account, for the fallback setup link.

Which factors are required is a store setting that a developer chooses. If your sign-in stops at a page titled **Two-Factor Authentication Required** that only offers **Logout**, that setting is empty on your store: ask whoever runs your store to set it. See [Two-step verification setup](/admin/developer/getting-started/two-step-verification/) if you are that developer.

</section>

<section class="panel">

## Sign in and set up your second factor

1. Sign in with username and password on the Nebula login screen.
2. A new account has a setup grace period, counted from when the account was created (24 hours by default). During it the password alone opens the dashboard, and every admin page shows a banner with the time left and a **Set up now** link. Once it ends, or at once when the store sets it to 0, the account is held at the selection page until a second factor is set up.
3. The selection page offers **Passkey** and **Authenticator app**, both set up in the same session. When only one provider is left to set up, the selection page is skipped.
4. **Passkey**: the browser opens the platform prompt. Touch ID, Windows Hello, a phone, or a security key creates the credential and it is registered immediately.
5. **Authenticator app**: Nebula's QR code screen opens straight away. Scan it with the app and enter the first code. Nebula then shows recovery codes once; keep them somewhere safe. On later sign-ins the app code, or one recovery code, passes the challenge. Magento's own Google Authenticator stays available next to it.
6. **Email me a setup link** is the fallback. The page then says the link was sent, to which (masked) address and at what time, with a **Resend** button, or says that sending failed.
7. The dashboard opens. On later sign-ins you are challenged for the factor you chose.

![The second-factor selection page](../images/getting-started/tfa-select.png)
![Passkey enrolment prompt](../images/getting-started/passkey-enrol.png)

</section>

<section class="panel">

## Signing in with a passkey

Once a passkey is registered it is a way in on its own, with no username and no password. The login screen carries a **Sign in with Passkey** button below the username and password fields, under an **or** divider. The button hides itself on a browser that does not support passkeys.

Leave **Username** empty and press it, and the browser offers every passkey registered for this site. Type a username first and the choice is narrowed to that account. The authenticator verifies you, and the dashboard opens.

![The admin login screen with the passkey button](../images/getting-started/admin-login-passkey-light.png)
![The admin login screen with the passkey button](../images/getting-started/admin-login-passkey-dark.png)

</section>

<section class="panel">

## A passkey can be the whole sign-in

With **A passkey satisfies two-factor authentication** set to Yes under Stores > Configuration > Security > Nebula Passkey, an administrator who signs in with a passkey that verified the person (a fingerprint, a face or a device PIN) is not asked for a second factor. The browser already verified the person and the device, and the passkey only works on this admin. Set it to No to require the second factor after every sign-in. The ordinary second factor challenge also follows when the device only proved that somebody was present.

</section>

<section class="panel">

## If you cannot get in

The sign-in screen carries a **Forgot your password?** link under the form. It opens Nebula's own **Reset your password** screen, which asks for the email address on the administrator account and sends a reset link. The button on that screen reads **Retrieve Password**.

A password reset does not clear the second factor. The factor is still required on the next sign-in. If you lost the device that holds it and have no recovery code left, ask whoever runs your store to reset your second factor.

An administrator who reaches a screen their role does not permit sees a **You cannot go there** page whose only action is **Logout**.

</section>

<section class="panel">

## Managing passkeys and two-step

* You manage your own credentials from the sidebar under System > Permissions, beside All Users and User Roles. **My Passkeys** holds your passkeys. **2FA** holds Nebula's own authenticator app and its recovery codes.
* Administrators with the right permission can revoke another administrator's passkeys, and a customer's passkeys or two-step verification, from the user and customer edit screens. See [Customers and security](/admin/user/using-the-admin/customers-and-security/).

</section>

<section class="panel">

## Customers

The same module offers passkeys and two-step verification to customers on the storefront. Customers get a **Sign in with a passkey** button on the login form, a security prompt card at the top of their account pages until they have a passkey or two-step verification, and **My Passkeys** and **Two-step verification** in the account navigation. Each customer decides whether to enrol, unless **Require a second factor** is Yes and their customer group is not exempt.

The storefront settings are under Stores > Configuration > Security > Nebula Passkey > Storefront. **Show the passkey sign-in button** hides the button per store view. The others are Relying Party ID, Relying Party Name, **A passkey satisfies two-step verification**, **Require a second factor**, **Grace period (days)** and **Exempt customer groups**.

</section>
