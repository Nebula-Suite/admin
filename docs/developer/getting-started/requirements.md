---
title: "Requirements"
description: "The package manifests declare php: ~8.3.0 || ~8.4.0 || ~8.5.0 and magento/framework: ~103.0.9."
template: reference
edition: free
related:
  - /admin/developer/getting-started/install/
  - /admin/developer/getting-started/php-compatibility/
  - /admin/developer/operations/known-limitations/
---

The platform versions the Nebula admin supports, and the libraries, policies and core modules it depends on.

| | Supported |
| --- | --- |
| Magento Open Source | 2.4.9 |
| Mage-OS | the release equivalent to 2.4.9 |
| PHP | 8.3, 8.4 or 8.5, subject to the Magento/MageOS platform matrix |
| Node.js | not needed for an install; 22.12 or newer only to rebuild the theme's CSS and TypeScript |
| Browser | a current Chrome, Firefox, Safari or Edge; passkeys need a platform authenticator or a security key |

The package manifests declare `php: ~8.3.0 || ~8.4.0 || ~8.5.0` and `magento/framework: ~103.0.9`. That constraint admits a later 2.4.9 patch release on the same framework line. Magento 2.4.7 and 2.4.8 are not claimed because nothing is tested against them. Adobe Commerce is not claimed either: its additional admin screens are UI Components Nebula does not replace, and nothing tests them.

## Third-party PHP libraries

Every Nebula package requires only `magento/*` and `nebula/*`, with one exception. `nebula/module-passkey` also requires these libraries:

| Library | Constraint | What it does |
| --- | --- | --- |
| `web-auth/webauthn-lib` | `^5.3` | verifies the WebAuthn registration and authentication ceremonies |
| `endroid/qr-code` | `^6.0` | generates authenticator enrollment QR codes |
| `spomky-labs/otphp` | `^11.2` | generates and checks TOTP codes |

That module is part of the `nebula/admin` metapackage, so both libraries land in `vendor/` on a normal Composer install. `Magento_TwoFactorAuth` requires `spomky-labs/otphp` on the same `^11.2` line, so the two constraints agree on a stock 2.4.9 install.

:::caution[Restricted Composer sources]
If you install through an allow-list, an internal mirror or a Satis repository, add both packages and their own dependencies to it before you run the install. Copying the modules into `app/code` installs no libraries at all; [Install](/admin/developer/getting-started/install/) has the `composer require` line that pulls them in on their own.
:::

## Admin Content Security Policy

Nebula needs `script-src 'unsafe-eval'` on the admin. Alpine.js compiles the expression in every `x-` attribute at runtime, and that is a policy-level permission no nonce can grant. Magento ships its admin CSP in report-only mode, and Nebula targets that default. Under an enforced strict nonce or hash policy the admin will not function.

Most inline scripts and styles Nebula authors go through Magento's secure renderer and carry a nonce, but not all of them do. Four templates still print an inline `<script>` block of their own, among them the passkey button on the admin login screen. Enforcing the admin policy is supported, because Magento's shipped admin policy still allows inline scripts and eval. What those templates cannot survive is turning that allowance off: with `csp/policies/admin/scripts/inline` set to `0`, passkey sign-in stops working. Leave that setting and `csp/policies/admin/scripts/eval` at their default of `1`.

## Optional core modules

Some report and menu screens reference optional core modules such as PayPal, Braintree and Reviews. On an install without them, those screens fall back rather than fail, but verify on your build.

## Two-step verification

Magento's `Magento_TwoFactorAuth` module must be enabled, which it is on a stock install, and stays the only module that enforces two-step verification. Nebula adds two providers to it, the passkey (`nebula_passkey`) and an authenticator app with recovery codes (`nebula_totp`), next to Google Authenticator and the others Magento ships. Read First sign-in before you install on a store with existing administrators.
