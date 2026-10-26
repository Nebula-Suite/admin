# nebula/module-theme
![Nebula Admin](https://img.shields.io/badge/Nebula-Admin-0E6B68) ![Free](https://img.shields.io/badge/Edition-Free-1C6B45) ![Included in Pro](https://img.shields.io/badge/Also%20in-Pro-B4560F)

Nebula_Theme — Part of the Nebula admin theme for Magento Open Source and MageOS.

```sh
composer require nebula/module-theme:^1.0
php bin/magento setup:upgrade
```

Version 1.0.0 is the initial Nebula release. Distributed under the [Nebula Community License (NCL) v1.0](LICENSE.md); source available, with original author and third-party notices retained. Composer uses `proprietary` because NCL has no registered SPDX identifier.

## Order status badges

Sales and customer order grids share `snippet.order_status_badge`. Labels and filter values come from Magento's configured statuses; colours use the active skin's semantic chip tokens in light and dark modes.

The snippet delegates to the DI-registered `order_status` column renderer. It prepares the label and badge class before rendering; the PHTML contains only escaped markup.

| Tone | Standard statuses |
| --- | --- |
| Information (blue) | Processing, PayPal Canceled Reversal |
| Success (green) | Complete |
| Warning (amber) | Pending, Pending Payment, Pending PayPal, On Hold, Payment Review |
| Error (red) | Canceled, Suspected Fraud, PayPal Reversed |
| Neutral (grey) | Closed |

Custom statuses inherit their assigned order state's tone. If a row supplies its state, that state resolves custom statuses directly. Otherwise assignments are loaded once per request; unassigned statuses, unknown states and conflicting state tones remain neutral. Known status meanings take precedence, so Suspected Fraud stays red even when assigned to Processing, and a canceled PayPal reversal is not presented as a completed order.
