# Changelog

## [Unreleased]

- An image label on the product page has a width and height, so its space is there before the file loads, and an SVG with only a viewBox shows.
- A text label now ends in an ellipsis when it is too wide for its corner, instead of losing letters on both sides.
- The Red tone paints from `--color-sale` when a skin sets it, so a skin can recolour its sale labels without changing the colour of form errors. Without it the tone still follows `--color-error`.

## [1.3.0] - 2026-10-15

- Label colours are a fixed palette of tones (Dark, Light, Brand colour, Grey, Green, Amber, Red, Blue) instead of free background and text hex colours. The storefront prints a `nebula-product-label--tone-<name>` class and no inline style, so labels keep their colour on a full page cache hit. Existing labels get the tone nearest to their old background colour on `setup:upgrade`. `LabelInterface` replaces `getBgColor()`, `setBgColor()`, `getTextColor()` and `setTextColor()` with `getTone()` and `setTone()`, and `Block\LabelStyles` is removed.
- Label positions are registered in di.xml on `PositionPool`, so a module can add positions beyond the four corners. The product page draws the `near-name` and `near-price` positions beside the product name and price.

## [1.2.0] - 2026-10-13

- Initial release of `nebula/module-product-label`: text and image labels over the product image on listings and on the product page, assigned by hand or computed for new, discounted and out of stock products, per store view, customer group and date window.
