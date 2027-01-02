# Changelog

## [Unreleased]

- An admin who passes the second sign-in step with a passkey from another device gets the offer to add a passkey on this device, under the same once per account per browser rule as after a passkey sign-in.
- Cancelling the passkey prompt returns keyboard focus to the passkey button, on the storefront and the admin login.
- The focus ring on the offer and prompt buttons uses the skin's focus ring colour, so it stays visible where the accent colour is too light.
- The passkey button also renders in the storefront My Account drawer, in the `nft.account.panel.login` slot of Nebula Storefront, under Sign In. The sign-in script binds every passkey root on the page, so the drawer and the login form both work.
- The storefront stylesheets ship minified (`module.css` 17.8 KB to 8.1 KB, `nft.css` 12.7 KB to 6.6 KB). The readable sources are `dev/css/module.css` and `dev/css/nft.css`; rebuild with `npm --prefix dev run build`.
- Layout strip: the Hyvä login layout is kept in the strip rules, so `nebula:layout-strip:lint` no longer reports a lost swap for `nebula.passkey.customer.login`.
- REST and GraphQL customer tokens are refused (403) for a customer who must still enrol past grace, and for a customer with a confirmed authenticator app, since a token never proves the code. The error points to the storefront page to use.
- The two token refusal messages are translated (nl, de, fr).
- Admin two-factor setup has a grace period, counted from when the admin account was created and set under Stores > Configuration > Security > Nebula Passkey (default 24 hours, 0 requires setup at once). During it a password reaches the admin and every admin page shows a banner with the time left and a link to setup. After it the account is blocked until setup is done.
- The setup screen sets up a passkey or an authenticator app in the same session. The emailed link is a fallback, and the screen now says when a setup mail was sent (masked address, time, Resend) or that sending failed. Before, the screen promised a mail that was only sent after a further click, and said nothing either way.

## [1.0.0] - Initial release

Initial release of `nebula/module-passkey`.

- WebAuthn passkeys and two-factor authentication management for administrators.
- Composer installation for Magento Open Source and MageOS.
- PHP 8.3, 8.4 and 8.5 support.
- Licensed under OSL-3.0 and AFL-3.0.
