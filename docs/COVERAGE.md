# Magento → Nebula Coverage

Cross-reference of Magento core admin UI Components against Nebula JSON
definitions + layout XMLs. Produced by
`code/Nebula/Component/dev/tools/coverage_audit.php`, whose paths still assume
the pre 2026-08 repository layout; adapt the script before trusting a rerun.
The headline prose below it is maintained by hand.

_Last scan: 2026-04-14_

## Headlines

### Excluding PageBuilder (realistic admin scope)

| | Magento | Covered | % |
|---|---:|---:|---:|
| **Grids (listings)** | 43 | 27 | **63%** |
| **Forms (edit/new)** | 21 | 10 | **48%** |
| **Total** | 64 | 37 | **58%** |

### Including PageBuilder (full core admin surface)

| | Magento | Covered | % |
|---|---:|---:|---:|
| Grids | 47 | 27 | 57% |
| Forms | 54 | 10 | 19% |
| Total | 101 | 37 | 37% |

PageBuilder here means Magento's own subsystem (Stage plus drag and drop
editor plus ~34 content type forms). Nebula does not cover it and no longer
ships a module for it: `Nebula_PageBuilder` left the free package (#260).
The `page-builder` rows in the backlog below therefore describe
Magento surface that is out of scope for the free package. For day to day
admin feature parity, the **excluding PageBuilder** number is the
authoritative one.

---

## Backlog (uncovered, excluding PageBuilder)

Each row below is a Magento core admin form/grid that still renders via
the legacy UI Component pipeline and needs a Nebula JSON definition +
layout override. Order the backlog as you like.

| Module | UI Component | Kind |
|---|---|---|
| admin-analytics | `admin_usage_notification` | form |
| asynchronous-operations | `bulk_details_form` | form |
| asynchronous-operations | `bulk_details_form_modal` | form |
| asynchronous-operations | `bulk_listing` | grid |
| asynchronous-operations | `failed_operation_listing` | grid |
| asynchronous-operations | `failed_operation_modal_listing` | grid |
| asynchronous-operations | `notification_area` | grid |
| asynchronous-operations | `retriable_operation_listing` | grid |
| asynchronous-operations | `retriable_operation_modal_listing` | grid |
| google-optimizer | `new_category_form` | form |
| import-export | `export_grid` | grid |
| inventory-configurable-product-admin-ui | `configurable_quantity_templates` | other |
| inventory-in-store-pickup-admin-ui | `inventory_source_form` | form |
| inventory-in-store-pickup-admin-ui | `inventory_source_listing` | grid |
| inventory-reservations-grid | `catalog_inventory_reservation_listing` | grid |
| inventory-sales-admin-ui | `inventory_stock_form` | form |
| inventory-sales-admin-ui | `inventory_stock_listing` | grid |
| inventory-shipping-admin-ui | `inventory_shipping_source_selection_form` | form |
| media-gallery-catalog-ui | `media_gallery_category_listing` | grid |
| media-gallery-ui | `media_gallery_listing` | grid |
| media-gallery-ui | `standalone_media_gallery_listing` | grid |
| offline-shipping | `salesrulestaging_update_form` | form |
| release-notification | `release_notification` | form |
| review | `review_listing` | grid |
| search | `search_synonyms_form` | form |
| search | `search_synonyms_grid` | grid |
| two-factor-auth | `tfa_edit_user_form` | form |
| variable | `variables_modal` | grid |

---

## Full matrix (all modules)

| Module | UI Component | Kind | ✓ | Nebula |
|---|---|---|:-:|---|
| admin-analytics | `admin_usage_notification` | form | ❌ | — |
| asynchronous-operations | `bulk_details_form` | form | ❌ | — |
| asynchronous-operations | `bulk_details_form_modal` | form | ❌ | — |
| asynchronous-operations | `bulk_listing` | grid | ❌ | — |
| asynchronous-operations | `failed_operation_listing` | grid | ❌ | — |
| asynchronous-operations | `failed_operation_modal_listing` | grid | ❌ | — |
| asynchronous-operations | `notification_area` | grid | ❌ | — |
| asynchronous-operations | `retriable_operation_listing` | grid | ❌ | — |
| asynchronous-operations | `retriable_operation_modal_listing` | grid | ❌ | — |
| bundle | `bundle_product_listing` | grid | ✅ | `product_listing` |
| catalog | `crosssell_product_listing` | grid | ✅ | `product_listing` |
| catalog | `product_custom_options_listing` | grid | ✅ | `product_listing` |
| catalog | `related_product_listing` | grid | ✅ | `product_listing` |
| catalog | `upsell_product_listing` | grid | ✅ | `product_listing` |
| catalog-rule | `catalog_rule_form` | form | ✅ | `catalog_rule_edit` |
| cms | `cms_block_form` | form | ✅ | `cms_block_edit` |
| configurable-product | `configurable_associated_product_listing` | grid | ✅ | `product_listing` |
| customer | `customer_address_form` | form | ✅ | _(layout-only)_ |
| customer | `customer_address_listing` | grid | ✅ | _(layout-only)_ |
| customer | `customer_group_listing` | grid | ✅ | `customer_group_listing` |
| customer | `customer_listing` | grid | ✅ | `customer_listing` |
| customer | `customer_online_grid` | grid | ✅ | _(layout-only)_ |
| google-optimizer | `new_category_form` | form | ❌ | — |
| grouped-product | `grouped_product_listing` | grid | ✅ | `product_listing` |
| import-export | `export_grid` | grid | ❌ | — |
| inventory-configurable-product-admin-ui | `configurable_quantity_templates` | other | ❌ | — |
| inventory-in-store-pickup-admin-ui | `inventory_source_form` | form | ❌ | — |
| inventory-in-store-pickup-admin-ui | `inventory_source_listing` | grid | ❌ | — |
| inventory-reservations-grid | `catalog_inventory_reservation_listing` | grid | ❌ | — |
| inventory-sales-admin-ui | `inventory_stock_form` | form | ❌ | — |
| inventory-sales-admin-ui | `inventory_stock_listing` | grid | ❌ | — |
| inventory-shipping-admin-ui | `inventory_shipping_source_selection_form` | form | ❌ | — |
| layered-navigation | `product_attributes_grid` | grid | ✅ | `product_attributes_grid` |
| layered-navigation | `product_attributes_listing` | grid | ✅ | `product_attributes_grid` |
| login-as-customer-assistance | `customer_form` | form | ✅ | `customer_edit` |
| login-as-customer-log | `login_as_customer_log_listing` | grid | ✅ | _(layout-only)_ |
| media-gallery-catalog-ui | `media_gallery_category_listing` | grid | ❌ | — |
| media-gallery-ui | `cms_block_listing` | grid | ✅ | `cms_block_listing` |
| media-gallery-ui | `cms_page_listing` | grid | ✅ | `cms_page_listing` |
| media-gallery-ui | `media_gallery_listing` | grid | ❌ | — |
| media-gallery-ui | `product_listing` | grid | ✅ | `product_listing` |
| media-gallery-ui | `standalone_media_gallery_listing` | grid | ❌ | — |
| meta-robots-tag | `category_form` | form | ✅ | _(layout-only)_ |
| meta-robots-tag | `cms_page_form` | form | ✅ | `cms_page_edit` |
| offline-shipping | `salesrulestaging_update_form` | form | ❌ | — |
| page-builder | `pagebuilder_banner_form` | form | ❌ | — |
| page-builder | `pagebuilder_banner_mobile_form` | form | ❌ | — |
| page-builder | `pagebuilder_base_form` | form | ❌ | — |
| page-builder | `pagebuilder_base_form_with_background_attributes` | form | ❌ | — |
| page-builder | `pagebuilder_base_form_with_background_video` | form | ❌ | — |
| page-builder | `pagebuilder_block_form` | form | ❌ | — |
| page-builder | `pagebuilder_button_item_form` | form | ❌ | — |
| page-builder | `pagebuilder_buttons_form` | form | ❌ | — |
| page-builder | `pagebuilder_column_form` | form | ❌ | — |
| page-builder | `pagebuilder_column_group_form` | form | ❌ | — |
| page-builder | `pagebuilder_column_mobile_form` | form | ❌ | — |
| page-builder | `pagebuilder_divider_form` | form | ❌ | — |
| page-builder | `pagebuilder_heading_form` | form | ❌ | — |
| page-builder | `pagebuilder_html_form` | form | ❌ | — |
| page-builder | `pagebuilder_map_form` | form | ❌ | — |
| page-builder | `pagebuilder_map_location_form` | form | ❌ | — |
| page-builder | `pagebuilder_products_carousel_form` | form | ❌ | — |
| page-builder | `pagebuilder_products_form` | form | ❌ | — |
| page-builder | `pagebuilder_row_form` | form | ❌ | — |
| page-builder | `pagebuilder_row_mobile_form` | form | ❌ | — |
| page-builder | `pagebuilder_slide_form` | form | ❌ | — |
| page-builder | `pagebuilder_slide_mobile_form` | form | ❌ | — |
| page-builder | `pagebuilder_slider_form` | form | ❌ | — |
| page-builder | `pagebuilder_slider_mobile_form` | form | ❌ | — |
| page-builder | `pagebuilder_tab_item_form` | form | ❌ | — |
| page-builder | `pagebuilder_tab_item_mobile_form` | form | ❌ | — |
| page-builder | `pagebuilder_tabs_form` | form | ❌ | — |
| page-builder | `pagebuilder_tabs_mobile_form` | form | ❌ | — |
| page-builder | `pagebuilder_text_form` | form | ❌ | — |
| page-builder | `pagebuilder_video_form` | form | ❌ | — |
| page-builder | `pagebuilder_block_select_grid` | grid | ❌ | — |
| page-builder | `pagebuilder_stage_template_grid` | grid | ❌ | — |
| page-builder | `pagebuilder_modal_form` | other | ❌ | — |
| page-builder | `pagebuilder_stage_template` | other | ❌ | — |
| page-builder-image-attribute | `pagebuilder_image_form` | form | ❌ | — |
| page-builder-template-import-export | `pagebuilder_template_import_form` | form | ❌ | — |
| page-builder-template-import-export | `pagebuilder_remotetemplate_grid` | grid | ❌ | — |
| page-builder-template-import-export | `pagebuilder_template_grid` | grid | ❌ | — |
| page-builder-widget | `pagebuilder_widget_form` | form | ❌ | — |
| product-video | `product_form` | form | ✅ | _(layout-only)_ |
| release-notification | `release_notification` | form | ❌ | — |
| review | `review_listing` | grid | ❌ | — |
| sales | `sales_order_creditmemo_grid` | grid | ✅ | `sales_order_creditmemo_grid` |
| sales | `sales_order_grid` | grid | ✅ | `sales_order_grid` |
| sales | `sales_order_invoice_grid` | grid | ✅ | `sales_order_invoice_grid` |
| sales | `sales_order_shipment_grid` | grid | ✅ | `sales_order_shipment_grid` |
| sales | `sales_order_view_creditmemo_grid` | grid | ✅ | `sales_order_creditmemo_grid` |
| sales | `sales_order_view_invoice_grid` | grid | ✅ | `sales_order_invoice_grid` |
| sales | `sales_order_view_shipment_grid` | grid | ✅ | `sales_order_shipment_grid` |
| sales-rule | `sales_rule_form` | form | ✅ | `sales_rule_edit` |
| search | `search_synonyms_form` | form | ❌ | — |
| search | `search_synonyms_grid` | grid | ❌ | — |
| theme | `design_config_form` | form | ✅ | `design_config_form` (scope-aware; images via the `image` field type; only the UA-regexp design rules omitted, no dynamic-rows field type yet) |
| theme | `design_config_listing` | grid | ✅ | `design_config_listing` |
| theme | `design_theme_listing` | grid | ✅ | `design_theme_listing` |
| two-factor-auth | `tfa_edit_user_form` | form | ❌ | — |
| url-rewrite | `url_rewrite_listing` | grid | ✅ | `url_rewrite_listing` |
| variable | `variables_modal` | grid | ❌ | — |
| weee | `product_attribute_add_form` | form | ✅ | `product_attribute_edit` |

---

## Nebula-native (no Magento core counterpart)

_Nebula-authored definitions that don't map to any Magento UI Component._

- grid/`attribute_set_listing`
- grid/`catalog_rule_listing`
- grid/`email_template_listing`
- grid/`integration_listing`
- grid/`newsletter_subscriber_listing`
- grid/`order_status_listing`
- grid/`sales_rule_listing`
- grid/`search_term_listing`
- grid/`sitemap_listing`
- grid/`design_schedule_listing`
- grid/`store_listing`
- grid/`tax_rate_listing`
- grid/`tax_rule_listing`
- grid/`admin_user_listing`
- grid/`user_role_listing`
- form/`catalog_category_edit`
- form/`catalog_product_edit`
- form/`customer_group_edit`
- form/`email_template_edit`
- form/`catalog_product_edit`
- form/`catalog_product_edit`
- form/`store_group_edit`
- form/`store_view_edit`
- form/`store_website_edit`
- form/`tax_rule_edit`
- form/`url_rewrite_edit`
- form/`admin_user_edit`
- form/`admin_user_role_edit`

---

## Methodology

The audit script walks `vendor/mage-os/module-*/view/adminhtml/ui_component/*.xml`
and classifies each file as `grid` (contains `<listing>`) or `form` (contains
`<form>`). It then looks for a Nebula counterpart using three strategies:

1. **Exact filename match** against Nebula `grid/*.json` or `form/*.json`.
2. **Normalized name match** — strip `_form`/`_listing`/`_edit`/etc. suffixes
   and compare.
3. **Layout XML presence** — a Nebula `layout/<name>.xml` often maps a
   differently-named JSON into the Magento route, e.g.
   `catalog_product_edit.xml` ↔ `product_form.xml`.

False positives possible when two modules use similar names. False negatives
possible when Nebula uses an alias-only mapping without a matching layout XML.
