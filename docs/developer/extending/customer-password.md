---
title: "Setting a Customer's Password: Developer Guide"
description: "How the feature is put together, what it guarantees, and where to hook into it."
template: concept
edition: free
related:
  - /admin/user/using-the-admin/customer-password/
  - /admin/developer/extending/extension-points/
---

How the feature is put together, what it guarantees, and where to hook into it.
This is the working reference.

---

## At a glance

<div class="cards">
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#moving-parts">Moving parts</a></h3>
<p class="card-body">The classes and what each does.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#the-route">The route</a></h3>
<p class="card-body">One POST, camelCase.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#permission">Permission</a></h3>
<p class="card-body">The role switch.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#what-passwordsetterset-guarantees-in-order">What set() guarantees</a></h3>
<p class="card-body">Nine steps, in order.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#hooking-in">Hooking in</a></h3>
<p class="card-body">The event and its payload.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#the-temporary-password-flag">Temporary password flag</a></h3>
<p class="card-body">The gate and the release.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#the-card">The card</a></h3>
<p class="card-body">The security prompt.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#styling-rules-that-bite">Styling rules</a></h3>
<p class="card-body">Two storefront traps.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#tests">Tests</a></h3>
<p class="card-body">What each test covers.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#verified-in-a-browser-2026-09-09">Verified in a browser</a></h3>
<p class="card-body">What was and was not checked.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
</div>

## Moving parts

<details>
<summary>Show the classes and their roles</summary>

| Class | Responsibility |
| --- | --- |
| `Nebula\Theme\Model\Customer\PasswordPolicy` | The four strength rules, restated from core |
| `Nebula\Theme\Model\Customer\SetPasswordRequest` | One call's arguments, including who is doing it |
| `Nebula\Theme\Model\Customer\PasswordSetter` | The write and everything around it |
| `Nebula\Theme\Model\Customer\PasswordChangedNotifier` | The mail, through our own template |
| `Nebula\Theme\Controller\Adminhtml\CustomerPassword\Set` | The POST, the step-up, the three-strike logout |
| `Nebula\Theme\ViewModel\CustomerPasswordPanel` | What the panel needs to know |
| `Nebula\Theme\Observer\Frontend\ForceCustomerPasswordChange` | The storefront gate |
| `Nebula\Theme\Plugin\ClearMustChangePasswordOnSelfService` | The release |
| `Nebula\Passkey\Block\Customer\SecurityPrompt` | The second-factor card |

</details>

---

## The route

```
POST nebula/customerPassword/set
```

**camelCase, not `customer_password`.** `ActionList::get()` replaces `_` with `\`,
so the underscored form resolves to `Controller\Adminhtml\Customer\Password\Set`
and 404s. Same convention as `nebula/orderCreate/addProducts`.

Parameters: `form_key`, `customer_id`, `password`, `admin_password`, `notify`,
`unlock`. Answers JSON:

```json
{"success": true,  "message": "…"}
{"success": false, "message": "…", "session_ended": false}
```

No branch of the response carries a password, an administrator password or a
hash. There is a test for that; it encodes the whole response and searches it.

---

## Permission

```
Nebula_Theme::customer_set_password
```

Declared under `Magento_Customer::customer`, used as the controller's
`ADMIN_RESOURCE` and as the visibility test for the panel row. There is **no
enable/disable configuration**: the permission is the switch, it is per role, and
it needs no cache flush.

The one configuration field is a template selector,
`nebula/customer_password/set_by_admin_template`, so a merchant can change the
copy without forking the module.

---

<section class="panel">

## What `PasswordSetter::set()` guarantees, in order

1. The policy is applied, and `CredentialsValidator::checkPasswordDifferentFromEmail()`.
2. `nebula_must_change_password` is raised on the customer.
3. `rp_token` and `rp_token_created_at` are cleared, the hash is written.
4. Address validation is disabled on every address first, as core does, so a
   legacy address cannot fail a password-only save.
5. The customer is saved **once**.
6. `SessionCleanerInterface::clearFor()` runs. Always.
7. The account is unlocked, if asked.
8. The customer is notified, if asked. A mail failure is logged and reported as
   "not notified"; it never throws, because the password has already changed.
9. `nebula_customer_password_set` is dispatched.

Everything after step 5 is written so that nothing can throw its way out. A
customer who cannot be emailed still has a new password, and saying otherwise
sends support looking for a write that happened.

</section>

---

## Hooking in

```php
$eventManager->dispatch(...)  // nebula_customer_password_set
```

| Key | Type |
| --- | --- |
| `customer_id` | int |
| `admin_user_id` | int |
| `admin_username` | string |
| `remote_ip` | string |
| `notified` | bool |
| `sessions_cleared` | bool |
| `unlocked` | bool |

No password material, ever. This is the seam a persisted credential log would
subscribe to.

---

<section class="panel">

## The temporary-password flag

`nebula_must_change_password` is a customer EAV attribute added by
`Setup\Patch\Data\AddMustChangePasswordAttribute`. It is on no form and no
administrator sets it by hand.

`ForceCustomerPasswordChange` observes `controller_action_predispatch` in the
frontend area, the same event core uses to force an administrator's password
change. While the flag is up, a signed-in customer is redirected to
`customer/account/edit` with `changepass=1`.

**The allow list is the part to be careful with.** These stay reachable:

```
customer_account_edit          customer_account_logout
customer_account_editpost      customer_account_logoutsuccess
customer_section_load          customer_account_createpassword
                               customer_account_createpasswordpost
```

Drop `customer_account_logout` and a customer who will not comply cannot leave.
Drop `customer_section_load` and the page furniture breaks while they comply.

The flag is cleared by an `after` plugin on
`AccountManagementInterface::changePassword` and `changePasswordById`, not on
`customer_account_edited`, so it only clears when the password really changed and
the customer supplied the old one. `resetPassword()` is deliberately **not**
covered yet; adding it is one more `after` and belongs with a test.

</section>

---

## The card

`SecurityPrompt` renders across the account area and hides itself when the
customer has a passkey or a confirmed TOTP secret, and on the three pages where it
would be telling somebody to do what they are already doing.

It is on every account page rather than the dashboard alone because the
alternative needs `customer_account_index.xml` added to the NFT theme's
`excludeFromResets`, which is a change in a repository this package must not know
about.

---

## Styling rules that bite

Both are the estate's own rule, and both were learned by shipping the wrong thing:

- **`.action.primary` is not universal.** Luma and Hyvä style it; the Nebula
  storefront theme does not. Ship your own class, your own stylesheet, and consume
  the token contract with literal fallbacks.
- **`--color-primary` does not flip.** Most tokens are `light-dark()` pairs;
  that one is a fixed `#111827`, identical to the dark surface. Build filled
  controls from `--color-accent` with `--color-bg` for their text. Both flip, in
  opposite directions.

---

## Tests

<details>
<summary>Show the tests and what they cover</summary>

| File | Covers |
| --- | --- |
| `PasswordPolicyTest` | Each of the four rules separately, and the hint |
| `PasswordSetterTest` | Session clearing, notification, unlock, the event payload, address validation |
| `SetTest` | The permission, POST only, form key, the step-up, the three-strike logout, no credential echo |
| `PasswordSetEmailTemplateTest` | No nested `{{depend}}`, no unknown variable, a subject, emphasis, no configuration links |
| `SetPasswordDialogMarkupTest` | No named credential input, Enter bound, no confirmation field, one reveal |
| `ForceCustomerPasswordChangeTest` | The allow list, the guest case, the flagless case, the redirect |
| `ClearMustChangePasswordOnSelfServiceTest` | Clearing on success, not on failure, no write when unflagged, no escape on error |
| `SecurityPromptTest` | When it speaks and the five times it stays quiet |
| `ts/__tests__/customer-password.test.ts` | The generator's length, classes, unambiguous glyphs, shuffle and reveal |

</details>

---

## Verified in a browser, 2026-09-09

Set and sign in; the notification; a live session dying; the storefront redirect;
the allow list; the card in light and dark; the card hiding when a passkey exists
and returning when it is removed; unlock ticked and unticked; the three-strike
logout.

**Not verified end to end:** a role without the permission seeing no row and
getting a 403. That needs a second admin role, and the unit test asserts the
resource is the new one rather than `Magento_Customer::manage`; enforcement of
`ADMIN_RESOURCE` is framework behaviour.
