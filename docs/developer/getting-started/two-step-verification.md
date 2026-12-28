---
title: "Two-step verification setup"
description: "How Nebula's passkey and authenticator app fit Magento two-step verification, which providers to force, and the commands that reset them."
template: concept
edition: free
related:
  - /admin/developer/getting-started/install/
  - /admin/user/getting-started/first-sign-in/
  - /admin/developer/operations/security/
---

Nebula adds two providers to Magento's two-step verification, the passkey (`nebula_passkey`) and an authenticator app (`nebula_totp`). On a new install it saves `twofactorauth/general/force_providers` as `google,nebula_passkey`, because Magento ships that field empty and an empty list sends the first administrator to an emailed link page that needs working mail. The default is set once, by a data patch, and only when the store has no administrators and no saved value for the path. An empty saved value counts as saved, so a store that cleared the field on purpose keeps it empty, and an upgrade never changes the field. At the first sign-in the administrator reaches the dashboard under the setup grace banner, and Set up now opens the passkey and Google Authenticator enrolment in one click. Change the field as below if you want other providers. What an administrator sees at the first sign-in is on [First sign-in and two-step verification](/admin/user/getting-started/first-sign-in/).

## At a glance

<div class="cards">
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#installing-on-a-store-that-already-has-administrators">Installing on an existing store</a></h3>
<p class="card-body">Admins already in place.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#do-not-seed-a-second-factor-for-a-person">Do not seed a second factor</a></h3>
<p class="card-body">Why seeding is wrong.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#passkey-sign-in-endpoints">Passkey sign-in endpoints</a></h3>
<p class="card-body">Where passkeys sign in.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#managing-factors-from-the-command-line">Factors from the command line</a></h3>
<p class="card-body">Inspect and reset.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#getting-cores-behaviour-back">Core behaviour back</a></h3>
<p class="card-body">Turn Nebula off.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#the-customer-half">The customer half</a></h3>
<p class="card-body">Storefront passkeys.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
</div>


## Installing on a store that already has administrators

That field is the list of providers your administrators must set up. Nebula leaves it as it finds it on a store that already has administrators, so an installed store keeps its administrators' factors. Once you save a value, an administrator enrolled in a provider that is not on the list is asked to enrol in one that is at the next sign-in. Include that provider's code in the value if that is not acceptable.

The list is also cumulative, so keeping a factor is not the same as being left alone. A value of `google,nebula_passkey` means the passkey is still outstanding for an administrator who has only Google Authenticator. Magento treats configuration as required while any forced provider is unactivated, so its predispatch observer redirects every admin URL to `tfa/tfa/requestconfig`, the page that emails a configuration link. The Nebula selection page at `nebulapasskey/tfa/select` is skipped in that case, because it is offered only when more than one provider is left to activate.

:::caution[On a staging install with no working mail this is a dead end]
The emailed link never arrives, and **Force providers** cannot be reached to fix it while the redirect is in force. Clear it from the command line instead.

```bash
bin/magento config:set twofactorauth/general/force_providers google
bin/magento cache:clean config
```

`nebulapasskey/passkey/index` is not a way round it. That route is not on the two factor allow list, which is built from the provider's own configure, auth and extra actions, so it bounces straight back to `tfa/tfa/requestconfig`. `nebulapasskey/tfa/configure` refuses to render until the session carries the new provider flag that the emailed token sets.
:::

To force both the passkey and Google Authenticator, save that value yourself.

```bash
bin/magento config:set twofactorauth/general/force_providers google,nebula_passkey
```

Have one administrator with a working factor signed in elsewhere while you change any of this.

The setup grace period for a new account is `nebula_passkey/general/admin_setup_grace_hours` (24 by default). Set it to 0 to hold a new account at the selection page from its first sign-in.

## Do not seed a second factor for a person

`bin/magento security:tfa:google:set-secret <admin username> <secret>` stores a shared secret and marks the provider active in one step. That is right for an account a test suite signs in as, and wrong for a person. An account that is already active never reaches the configure screen, and the configure screen is where Magento draws the QR code, so whoever inherits the account has to type a 32 character secret into their authenticator by hand. A typo produces codes that never match, and nothing on the screen says why.

Leave the accounts people will use unconfigured, and let them enrol themselves at the first sign-in. If an account was seeded already, clear that provider and the next sign-in offers setup instead of a code prompt.

```bash
bin/magento security:tfa:reset <admin username> google
```

It takes a provider code, so `google` leaves a registered passkey alone. A passkey has nothing to read off a screen and nothing to type, which is why the passkey is the one a forced list usually names beside `google`.

## Passkey sign-in endpoints

The **Sign in with Passkey** button talks to two admin endpoints, `nebulapasskey/auth/options` and `nebulapasskey/auth/verify`. Both are unauthenticated POSTs and both are exempt from form key validation by design, so allow them through anything fronting the admin. See [Security](/admin/developer/operations/security/).

A passkey sign-in skips the second factor only when the authenticator performed user verification and **A passkey satisfies two-factor authentication** is Yes.

## Managing factors from the command line

Each administrator manages their own credentials in the admin. Where `Magento_TwoFactorAuth` is enabled, Nebula's authenticator app is one of its providers, challenged by Magento at sign-in. Where it is not enabled, Nebula's own gate enforces the same app and codes.

```bash
bin/magento nebula:passkey:register --user=<admin username>
bin/magento nebula:passkey:reset-two-step --user=<admin username>
bin/magento security:tfa:reset <admin username> nebula_passkey
```

`nebula:passkey:register` does not enrol anything. It reports how many passkeys the user has and prints the URL to enrol at, because a passkey can only be created by the browser that will use it. `security:tfa:reset` is Magento's own command and takes the provider code. `google` resets Magento's Google Authenticator, `nebula_totp` resets Nebula's authenticator app and deletes its secret and recovery codes, and `nebula_passkey` deletes the administrator's passkeys.

## Getting core's behaviour back

Clear **Force providers** under Stores > Configuration > Security > 2FA. The Use system value checkbox sets it back to Magento's empty default. If the two factor gate is already redirecting you away from that screen, clear the field from the command line instead, as above.

## The customer half

Installing `Nebula_Passkey` changes the storefront at once. It overrides core's `customer_form_login` template and adds a **Sign in with a passkey** button to the login form, with its own button template for Luma and for Hyvä. It adds a security prompt card at the top of every customer account page for customers who have neither a passkey nor a confirmed two-step secret. It adds **My Passkeys** and **Two-step verification** to the account navigation. Each customer decides whether to enrol, unless **Require a second factor** is Yes and their customer group is not exempt.

**Show the passkey sign-in button** (`nebula_passkey/frontend/enabled`, Yes by default) is set per store view under Stores > Configuration > Security > Nebula Passkey > Storefront. No hides the button on the login page and in the Nebula Storefront account drawer. The login form override, the prompt card and the two navigation links stay.

:::caution[Turning all of it off means disabling the module]
`bin/magento module:disable Nebula_Passkey` also removes the admin passkey provider. Clear any saved `twofactorauth/general/force_providers` value naming `nebula_passkey` first. Magento drops a provider code it can no longer resolve, so the passkey leaves the forced list silently, and an administrator whose only second factor was a passkey has to enrol an authenticator app through Magento's emailed link before the admin opens again. The login form template override will also collide with a theme that overrides `customer_form_login` itself.
:::

The storefront settings live in the same configuration section. See the [Configuration reference](/admin/developer/configuration/).
