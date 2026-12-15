# Changelog

## [1.0.1] - 2026-12-13

- The licence is now OSL 3.0 and AFL 3.0 instead of the Nebula Community License. Composer's `license` field is `["OSL-3.0", "AFL-3.0"]`.
- Components the bridge cannot convert by design (missing ACL resource, unsupported fields) are logged at debug level instead of ERROR. Other failures still log at ERROR. The debug notice is written once per component until the `nebula_ui_bridge` cache is cleaned, not on every request.

## [1.0.0] - Initial release

Initial release of `nebula/module-ui-bridge`.

- Magento UI component conversion to Nebula grids, forms and nested definitions.
- Theme-aware XML resolution, source permissions and request-scoped definition preparation.
- Shared rendering, data loading, exports and actions for canonical and runtime definitions.
- Form bindings, option maps, provider defaults and field validation metadata.
- Skin-aware fallback notices using the shared Nebula alert component in light and dark modes.
- Composer installation for Magento Open Source and MageOS.
- PHP 8.3, 8.4 and 8.5 support.
- Nebula Community License (NCL) v1.0 (replaced by OSL 3.0 and AFL 3.0 in 1.0.1).
