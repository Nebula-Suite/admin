# Changelog

## [Unreleased]

- Show provider badges on a card as soon as it is added with Add products.
- Make the "Out of stock" badge follow salability: stock in any source counts with Multi Source Inventory, and a product with unmanaged stock is not out of stock.
- Fix the "Out of stock" badge on every product added with Add products. The picker now sends each product's stock and quantity, read the same way as the cards already in the category.

## [1.2.0] - 2026-10-13

- Render product cards from the shared `Nebula_Merchandiser::partials/cards.phtml` partial, with slots for the card head, meta, tags and controls, so other admin pages show the same card. The partial links the merchandiser stylesheet.

## [1.1.0] - 2026-10-07

- Page and filter a category's products in SQL instead of loading every assignment into PHP, and return each card's rank in the whole category.
- Move a product to a position on another page with "Move to position" on its card.
- Let other modules add badges to product cards through the `CardBadgePool` DI pool.
- Let another module give a store view its own product order through `Api\V1\StoreOrderInterface`. With one installed, the merchandiser shows a store view switcher, marks the store views with their own order, writes reorders, Renumber and Apply in a store view to that store view's order and offers "Reset to default order". Adding and removing products stays global. Without one, nothing changes.

## [1.0.0] - Initial release

Initial release of `nebula/module-merchandiser`.

- Visual product merchandising and category product ordering tools.
- Composer installation for Magento Open Source and MageOS.
- PHP 8.3, 8.4 and 8.5 support.
- Licensed under OSL-3.0 and AFL-3.0.
