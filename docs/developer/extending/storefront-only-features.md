---
title: "Storefront-only Features"
description: "Admin features whose data only a Nebula storefront theme renders, how the admin tells you, and how to render the data in your own theme."
template: concept
edition: free
related:
  - /admin/developer/extending/third-party-extensions/
  - /storefront/developer/extending/from-a-module/
---

Some Nebula admin features save data on any theme, but only a Nebula storefront theme draws it. A shop can run Nebula on one store view and Hyvä, Luma or Breeze on another, so the admin tells you per store view where the data will not appear.

## Which features

| Feature | Menu item id | Why only Nebula renders it |
| --- | --- | --- |
| Product labels | `Nebula_ProductLabel::manage` | The product page blocks sit in NFT's `gallery.additional`, `nft.product.name.after` and `nft.product.price.after` containers, and the card labels come from `Nebula_ProductLabelStorefront`, which needs NFT core. Other themes have neither. |

Landing pages are not on the list. Their page renders in the stock `content` container with a plain stylesheet, so it shows on any theme.

## What counts as a Nebula store view

A store view is a Nebula store view when its storefront theme (`design/theme/theme_id` at store view scope), or any parent of that theme, has a theme path starting `Nebula/`. `Nebula/Storefront`, `Nebula/StorefrontChild` and a child theme of your own built on either all count. Inactive store views are ignored.

## What the admin does

1. **Notice.** On every page of a listed feature, a notice names the active store views whose theme is not a Nebula theme. It is not shown when every active store view runs Nebula.
2. **Menu.** The menu item is hidden only when no active store view runs Nebula. The pages stay reachable by URL.
3. **Override.** Stores > Configuration > Nebula > Nebula Admin Theme > Storefront-only Features > Show Menu Items Without a Nebula Storefront (`nebula/storefront_only/show_menu_always`, default No) shows the menu items anyway. Use it when your own theme renders the data.
4. **Docs link.** The notice links to the URL in Developer Docs Link (`nebula/storefront_only/docs_url`). Empty, the notice names this page without a link.

## Rendering product labels in your own theme

The labels for a set of products come from `Nebula\ProductLabel\Model\Storefront\LabelResolver::forProducts()`, which takes loaded products and a surface (`LabelInterface::SURFACE_PDP` or `SURFACE_LISTING`) and returns, per product id, the labels in stacking order with their text, position, priority, CSS class and image.

For the product page, the shipped block already does this. Place it in a container your theme has:

```xml
<referenceContainer name="product.info.media">
    <block class="Nebula\ProductLabel\Block\Product\Labels"
           name="mytheme.product_label.pdp"
           template="Nebula_ProductLabel::product/labels.phtml"/>
</referenceContainer>
```

The templates rely on the stylesheet `Nebula_ProductLabel::css/module.css`. Add it in your layout head, or style the classes yourself. On a listing, call `forProducts()` once for the whole collection rather than per card, and fold `LabelResolver::cacheKey()` into your block's cache key.

Then set the override to Yes so the menu item stays visible.

## Adding a feature to the list

The list is a `di.xml` argument of plain strings, so a module that is not installed costs nothing. Another package joins by adding an item keyed by its menu item id in its own `etc/adminhtml/di.xml`:

```xml
<type name="Nebula\Core\Model\Storefront\StorefrontOnlyFeatures">
    <arguments>
        <argument name="features" xsi:type="array">
            <item name="Vendor_Module::menu_id" xsi:type="array">
                <item name="label" xsi:type="string" translate="true">Feature name</item>
                <item name="action_prefix" xsi:type="string">route_controller_</item>
            </item>
        </argument>
    </arguments>
</type>
```

`action_prefix` matches the full action name (`route_controller_action`) of the feature's admin pages; the notice shows on every page that starts with it.
