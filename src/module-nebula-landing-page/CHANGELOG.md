# Changelog

## [Unreleased]

- German, Dutch and French translations for the landing page grid, form, storefront texts and import messages.
## Unreleased

- Keep what was typed on the landing page form when a save is refused. The form came back empty for a new page and with the stored values for an existing one. A share image uploaded or removed in that save has to be picked again.

## [1.2.0] - 2026-10-13

- Separate the internal name from the public heading. The new Heading field is what shoppers see as the page heading, in hub links and as the meta title fallback; the Title field is now labelled Internal Name and stays in the admin. An empty heading falls back to the name, so existing pages render as before.
- Generate the URL key from the heading when it is left empty, by the rules a product URL key follows. Keys are now transliterated (`Café Crème` becomes `cafe-creme`). A key posted back unchanged is kept as stored, so existing pages do not move on a resave, and a typed key may still be a path.
- On a new page, the heading follows the name and the URL key follows the heading until you type into that field.
- Save a new page enabled in one go. The Enabled toggle now starts on, where the first save used to store the page disabled.
- Store the URL key per store view in the new `nebula_landing_page_url_key` table. The form still has one URL key field and every store view gets it. Rewrites, hub links, the canonical and the sitemap read the store view's key, and a store view without one uses the page default.
- A repository save keeps a URL key set for one store view. It used to rebuild every store view's key from the default key on each save. Store views that carried the old default still follow a changed URL key.
- Set a URL key per store view in the form. The General section lists every store view under the URL key; an empty one uses the page URL key, a filled one gets its own rewrite and is checked for collisions in that store view. A key posted back unchanged is kept as stored, like the page URL key.
- Emit hreflang alternates on a landing page live in more than one language: one `<link rel="alternate">` per store view language with that view's own URL key, plus `x-default` for the default store view. Store views where the page is disabled, inactive or outside its campaign window are left out, and no alternates are emitted when the canonical points elsewhere or is switched off.
- `LandingPageRepositoryInterface::getList()` returns its typed search results. It threw a TypeError for every caller.
- Add structured data to every landing page: a `BreadcrumbList` (home, the hub that lists the page, the page) and an `ItemList` of the products the page shows. Under Pro the list follows the rule results.
- Add Open Graph and Twitter card tags from the meta title, meta description and a share image. The new Share Image field in the SEO section stores its file under `media/nebula/landing_page` in the new `og_image` column; a page without one uses its first product's image. Run `setup:upgrade` after updating.
- New landing pages default to the `2columns-left` layout, so the Pro filters have a sidebar to render in. The form preselects it, and a page saved without a layout (a Pro generated page, a script) gets it on its first save. Existing pages keep the layout they have; a `1column` page shows no filters.
- Expose the landing page repository over REST at `/V1/nebula/landing-pages` (get, search, create, update, delete) behind the `Nebula_LandingPage::manage` ACL. A REST save keeps fields the request leaves out and runs the same URL key rules as the form. `store_url_keys` travels as a list of `{store_id, url_key}` objects, so a page read and written back keeps every key on its own store view.
- Add the `nebulaLandingPage` GraphQL query, by `id` or `url_key`. It returns only a page the current store view would route: enabled, assigned to that store view and inside its campaign window.
- `LandingPageRepositoryInterface::getByUrlKey()` finds a page by its store view URL key. It used to match only the page URL key, so a store view key was not found, and a store view key equal to another page's default key returned that other page.
- Import and export landing pages as CSV under System > Import and System > Export. Pages are matched by URL key and store views by code, so a file moves between shops. A column left out of the file keeps the stored value; hub pages are linked once every row of the file is saved. Each row goes through the same URL key and rewrite collision checks as the form, and a failing row is reported by line number while the others import.
- Let other modules add columns to the landing page CSV import and export. Register a `Nebula\LandingPage\Api\V1\Csv\ColumnProviderInterface` in the `columnProviders` argument of `Nebula\LandingPage\Model\Csv\PageRow`; its columns are validated on import, saved with the page, offered on the export screen and exported after the built in ones. A column name that repeats another is refused, and so is a provider post key that is already a built in one. The import now saves each row through the form save pipeline, so `nebula_form_save_before` and `_after` fire per imported page like on the edit form. Nothing changes for a shop without a provider.
- A page read over REST can be sent back to PUT unchanged. `created_at` and `updated_at` are accepted and ignored, and the stored timestamps are kept.
- Write `og_image` over REST as the path a read returns: an empty value clears it, and a new one must be an image in `nebula/landing_page`. The `nebulaLandingPage` query returns `og_image` as a URL.

## [1.0.0] - Initial release

Initial release of `nebula/module-landing-page`.

- Landing page administration and content workflow integration.
- Composer installation for Magento Open Source and MageOS.
- PHP 8.3, 8.4 and 8.5 support.
- Licensed under OSL-3.0 and AFL-3.0.
