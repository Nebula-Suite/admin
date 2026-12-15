# nebula/module-product-label
![Nebula Admin](https://img.shields.io/badge/Nebula-Admin-0E6B68) ![Free](https://img.shields.io/badge/Edition-Free-1C6B45)

> Read-only mirror of [nebula-admin/code/Nebula/ProductLabel](https://github.com/Nebula-Suite/nebula-admin/tree/main/code/Nebula/ProductLabel). Open issues and pull requests there.

Nebula_ProductLabel is part of the Nebula admin theme for Magento Open Source and MageOS.

```sh
composer require nebula/module-product-label:^1.0
php bin/magento setup:upgrade
```

Labels sit over the product image on product cards and on the product page. Manage them under Catalog, Product Labels. A label is text or an image with a colour from a fixed palette that follows the shop theme, a shape (pill, square or circle) and one of four corners. Assign it to products by hand, or let it follow New, Sale (with a minimum discount) or Out of stock. Each label can be limited to store views, customer groups and a date window, and a higher priority stacks first.

Label text can carry `{discount_percent}`, `{discount_amount}` and `{days_left}`.

Settings live under Stores, Configuration, Nebula, Product Labels: switch labels off per store view and choose how many labels a corner shows.

On the NFT storefront the product page block goes in the `gallery.additional` container of `nebula/magento2-storefront-core`, and the labels of the `near-name` and `near-price` positions go in `nft.product.name.after` and `nft.product.price.after`.

The positions a label offers are registered on `Nebula\ProductLabel\Model\PositionPool` in di.xml. This module registers the four corners; another module (nebula-pro) can add more. A stored position no module registers shows in the top left corner. The labels on product cards come from `nebula/module-product-label-storefront`, which needs nft-core and is not installed with this module.

The licence is not decided yet (see [LICENSE.md](LICENSE.md)). Original author and third-party notices are retained.
