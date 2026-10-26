# Changelog

## [Unreleased]

- Layout strip: the Hyvä login layout is kept in the strip rules, so `nebula:layout-strip:lint` no longer reports a lost swap for `nebula.passkey.customer.login`.
- REST and GraphQL customer tokens are refused (403) for a customer who must still enrol past grace, and for a customer with a confirmed authenticator app, since a token never proves the code. The error points to the storefront page to use.
- The two token refusal messages are translated (nl, de, fr).

## [1.0.0] - Initial release

Initial release of `nebula/module-passkey`.

- WebAuthn passkeys and two-factor authentication management for administrators.
- Composer installation for Magento Open Source and MageOS.
- PHP 8.3, 8.4 and 8.5 support.
- Nebula Community License (NCL) v1.0.
