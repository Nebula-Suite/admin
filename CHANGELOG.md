# Changelog

## [Unreleased]

- The skin's `:root` and `.dark` rules are written with Fylgja's Props Builder (`fylgja/props-builder ^2.3`), the same as the storefront. A `<` in a skin value is escaped, so a value cannot close the `<style>` element. A name that is not a plain custom property is dropped. Every shipped skin produces the same declarations as before.
- Six skins ship: Slate (default), Indigo, Tokyo Night, High Contrast and the two colour blind presets. The other thirteen moved to the separate `nebula/module-admin-skins` package (`Nebula-Suite/nebula-admin-skins`).
- A saved skin that no installed module ships falls back to Slate instead of rendering unskinned.

## [1.0.0] - Initial release

Initial release of `nebula/module-skin`.

- Nineteen skin presets with light and dark colour modes.
- Shared colour, spacing, typography and contrast tokens for admin components.
- Composer installation for Magento Open Source and MageOS.
- PHP 8.3, 8.4 and 8.5 support.
- Nebula Community License (NCL) v1.0.
