---
title: "PHP compatibility, 18 September 2026"
description: "The complete Nebula admin theme currently supports PHP 8.3, 8.4 and 8.5 at the package level."
template: reference
edition: free
related:
  - /admin/developer/getting-started/requirements/
  - /developer/install/
  - /changelog/
---

The complete Nebula admin theme currently supports PHP **8.3, 8.4 and 8.5** at the package level. It cannot be installed on PHP 8.1 or 8.2 with its present dependencies. Multiblog is independent and retains its PHP **8.1 to 8.5** range.

For the Nebula admin theme and UI Bridge, PHP 8.1 has been unsupported since 18 September 2026. PHP 8.2 is no longer supported either, as of 23 November 2026, ahead of its end of life in December 2026. Their minimum is PHP 8.3. The Multiblog range below is unchanged.

| Package family | PHP 8.1 | PHP 8.2 | PHP 8.3 | PHP 8.4 | PHP 8.5 |
| --- | --- | --- | --- | --- | --- |
| Admin metapackage, modules and theme | Excluded | Excluded | Unit suite passes | Unit suite passes | Unit suite passes |
| UI Bridge | Excluded | Excluded | Unit suite passes | Unit suite passes | Unit suite passes |
| Multiblog packages | Unit suite passes | Unit suite passes | Unit suite passes | Unit suite passes | Unit suite passes |

## Composer constraints

Admin and UI Bridge release manifests, including generated CRUD module manifests:

```json
"php": "~8.3.0 || ~8.4.0 || ~8.5.0"
```

Multiblog release manifests:

```json
"php": "~8.1.0 || ~8.2.0 || ~8.3.0 || ~8.4.0 || ~8.5.0"
```

These ranges accept patch updates within the listed minors and exclude PHP 8.6/9 until tested. Each repository's release contract validates the range in every release manifest. Tooling manifests are separate: PHPUnit 12 requires PHP 8.3, so Multiblog uses PHPUnit 10.5.64 with the same unit suite on PHP 8.1/8.2.

## Why the full theme cannot claim 8.1 to 8.5 yet

- Admin and UI Bridge require `magento/framework ~103.0.9`; the installed MageOS 3.5.0 framework declares PHP 8.3/8.4/8.5. Changing only Nebula's PHP field cannot make that dependency graph install on 8.1/8.2.
- The bundled Passkey module uses [WebAuthn 5](https://raw.githubusercontent.com/web-auth/webauthn-lib/5.0.0/composer.json), which requires PHP 8.2 or later. Nebula uses the `CredentialRecord` API introduced in 5.3, now reflected in its requirement. The directly used Endroid QR Code 6 library is also declared explicitly.
- PHP and Magento/MageOS versions must be compatible together. Consult the chosen platform's release requirements; [Adobe's matrix](https://experienceleague.adobe.com/en/docs/commerce-operations/installation-guide/system-requirements) does not certify every PHP minor against every Magento release. Nebula's Composer constraint is not a replacement for that platform matrix.

Supporting the complete theme on PHP 8.1 requires an older-platform integration branch, compatible WebAuthn/QR implementations with credential-format and authentication regression tests, dependency resolution against those platforms, and browser acceptance. That work has not been represented as complete by widening metadata.

The subsequent PHP 8.1 source and platform review covers every theme module, template and UI Bridge package. It confirms that the source parses on 8.1, but identifies additional older-platform blockers in System's export and bulk-action screens, Component's Symfony dependency, and Passkey's Magento 2FA integration. The existing Composer ranges remain appropriate.

## Verification

- All 1,657 runtime PHP/template files pass syntax checks under PHP 8.1, 8.2, 8.3, 8.4 and 8.5. Syntax success does not establish dependency or Magento API compatibility.
- Admin: 2,451 tests / 7,076 assertions on each of PHP 8.3 to 8.5.
- UI Bridge: 144 tests / 313 assertions on each of PHP 8.3 to 8.5.
- Multiblog: 507 tests on every minor; 905 assertions under PHPUnit 10 and 1,163 under PHPUnit 12. The 13 optional Hyvä cases remain skipped. Magento 2.4.6-p15 supplies the PHP 8.1 platform; Magento 2.4.7-p6 supplies PHP 8.2; MageOS 3.5.0 supplies PHP 8.3 to 8.5.
- All suites pass with deprecations treated as failures. Obsolete reflection accessibility calls were removed from Nebula's doctor command and test code; [PHP documents these as no-ops since 8.1 and deprecated in 8.5](https://www.php.net/manual/en/reflectionmethod.setaccessible.php). PHPUnit 12 still reports existing mock notices.
- GitHub unit matrices now cover 8.3 to 8.5 for Admin/Bridge and 8.1 to 8.5 for Multiblog. Multiblog requires a matching installed platform in each runner's `NEBULA_MAGENTO_ROOT_81` through `_85` environment variable; missing platforms fail the job. Remote workflow execution and the private shared structural gates remain unverified locally.

These results cover package contracts, source syntax and unit execution against real platform classes. They do not claim full browser/payment/storefront acceptance on all five runtimes. Optional Hyvä/SEO dependencies can impose narrower ranges of their own.
