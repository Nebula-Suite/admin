# Changelog

## [Unreleased]

**The first cron run after this update permanently deletes every file that has been in the hidden media trash (`pub/media/nebula/trash/`) for more than 30 days.** Copy that folder first if you want to keep any of them.

### Changed

- The dashboard greets with "Good day" instead of a greeting that follows the time of day (Nebula-Suite/admin#226). `HeaderDate::hour()` and the `header_date` argument of the `dashboard` block are gone, so a child theme that overrides the old dashboard template has to drop that call.
- A field, link or button reached by keyboard no longer stays hidden behind the sticky top and action bars (WCAG 2.4.11).
- Command palette: records appear as each source answers instead of after the last one, below the rows already shown, and screen readers hear one result count when the search is done (Nebula-Suite/admin#176).
- Command palette: the search field is a combobox over a list of options, so screen readers hear the highlighted row, and pinned rows say so (Nebula-Suite/admin#186).
- The Visual tab of the email template editor shows one field per text, with the layout between the texts locked (Nebula-Suite/admin#140). An edit changes only that text in the template source. A template with an unclosed tag, comment or directive cannot be edited there. The insert buttons work on the Source tab only.

### Added

- Passkey sign-in, admin and storefront: a line under the button tells people without a fingerprint reader or face scan to use their phone, and how. It is hidden on phones and tablets. After a sign-in with a passkey from another device, a notice offers once to add a passkey on this device, when the browser reports that this device can hold one (Nebula-Suite/admin#223).
- A place for buttons on each picture of the product form (slot `gallery_image_actions`), so an extension can offer an action there. A changed picture file keeps its record, label and roles. Without an extension nothing changes on screen.
- Invoice view: Capture, Credit Memo, Void and Cancel, under Magento's own conditions. Capture, Void and Cancel ask first and need the "Invoice" sales right, as Magento's controllers do. Capture and Cancel also need the right of that name. Credit Memo opens the credit memo for that invoice, so a refund through the payment provider can be started from the admin (Nebula-Suite/admin#266).
- Print on the invoice, shipment and credit memo pages, and print actions on the order, invoice, shipment and credit memo lists: invoices, packing slips, credit memos, all three in one PDF, and shipping labels. Each one downloads Magento's own PDF and is hidden for roles without the right Magento asks for (Nebula-Suite/admin#36).
- Order list: Cancel Orders, Hold Orders and Unhold Orders for the ticked orders. Each asks first, skips orders that do not allow it, and reports how many changed and how many did not. Each is hidden for roles without the right Magento asks for (Nebula-Suite/admin#26).
- Grid mass actions: `dismissLabel` renames the button that closes the confirmation, for actions that cancel something.
- Grid mass actions: `acl` hides an action from roles without that right, and `download` is for actions that answer with a file. Actions without these keys work as before.
- Order view: PayPal Authorize. Shipment view: Create Shipping Label, Print Shipping Label and Show Packages (Nebula-Suite/admin#36).
- A new email template can start from one of Magento's default texts, and templates link to the footer editor (Nebula-Suite/admin#139).
- Order view: the Edit button, on orders Magento lets you edit and for roles with both the "Edit" and "Create" sales rights. It asks first, because editing cancels the order and places a new one (Nebula-Suite/admin#36).
- Order address page: Validate VAT Number under the VAT field, as New Order already had. Both pages now share `Nebula_Theme::order/partials/vat-check.phtml`; `AddressForm::getVatValidateUrl()` is gone (Nebula-Suite/admin#36).
- Dashboard figures for any module: `KpiCardsProvider`, `SalesOverviewProvider`, `BestsellersStatsProvider`, `NewCustomersProvider`, `ReturningCustomersProvider` and `SalesByStoreProvider` in `Nebula\Theme\Model\Dashboard`, with the period, store view, order state and currency rules they share in `Service` (Nebula-Suite/admin#108). The first four come from the Nebula Pro dashboard. All take one store view, a list or every store view, use the store's timezone, and convert mixed currencies to the main currency at the rate on each order.

- Grid row click mode `select` (Nebula-Suite/admin#69). The row is keyboard operable (`tabindex`, Enter and Space, `aria-current`) and dispatches a cancelable `nebula:grid-row-select` on the grid root with `detail: { gridId, id, row }`. Every row and card now carries `data-row-id`, from `settings.rowIdField` or `massActionIdField`, whatever the click mode. `edit` and `none` are unchanged.

- An internal note on a customer (Nebula-Suite/admin#71): a text field on the customer form, up to 2000 characters, behind its own permission `Nebula_Theme::customer_note`. A module in the admin reads and writes it through `Nebula\Theme\Api\V1\CustomerNoteManagerInterface`, which is bound in the adminhtml area only. The note is stored in the new table `nebula_customer_note` and is not a customer attribute, so it does not reach the storefront, REST, GraphQL, emails or exports. Needs `setup:upgrade`. Roles with an explicit resource list do not get the field until the permission is ticked.

- `Nebula\Core\Api\V1\MenuCacheKeyPartProviderInterface` and a `cacheKeyProviders` argument on `Nebula\Core\Block\Menu` let a module add parts to the sidebar cache key from `di.xml`, without a plugin (Nebula-Suite/admin#54). The 86400 second lifetime is unchanged.

- The Dashboard tab has a scope bar and key figure tiles (Nebula-Suite/admin#108). One period (7, 30, 90 or 365 days) and Magento's store switcher in the bar set the scope of total sales, orders, average order value, new customers and returning customer rate, each with its change from the period before and a line of its course. The tiles follow the role's sales and customer rights and are cached for five minutes. A line below them says what total sales counts. They replace the average order, revenue, tax, shipping and quantity cards. The theme's layout removes the block `dashboard.totals` and moves `store_switcher` into the bar. New widgets go in the layout container `nebula.dashboard.widgets`, and `Nebula\Theme\Api\V1\DashboardScopeInterface` lets a module supply the period and store views. Should a layout cached before the upgrade survive, the dashboard loads without the Lifetime Sales card instead of failing.

- The Dashboard tab has a chart of total sales with the period before it, a card with the best selling products and a card with total sales per store view (Nebula-Suite/admin#108). They follow the scope bar and the role's sales right (`Magento_Sales::sales`): without it nothing of them is in the page. The layout names are `nebula.dashboard.sales`, `nebula.dashboard.products` and `nebula.dashboard.stores`. The chart replaces the Sales Overview panel, so the theme's layout removes `dashboard.diagrams`, `dashboard.diagrams.period` and `dashboard.chart.disabled`, and the setting Enable Charts no longer changes the dashboard.

- The Lifetime Sales card on the dashboard only shows to a role with the sales right (`Magento_Sales::sales`), the same right the sales tiles ask for (Nebula-Suite/admin#108). This differs from stock Magento, which shows Lifetime Sales and Average Order to every role that can open the dashboard.

- The Nebula product form lists the tabs other modules add to core's product form, with "Not shown by Nebula: <label> (<module>)" above the form (Nebula-Suite/admin#58, phase 1). It reads top level fieldsets in each module's `product_form.xml` and the `modifyMeta` output of every modifier in the product form pool. Magento, Nebula and MageOS modules are left out.
- Product form tabs of other modules that hold only text, choice lists, checkboxes and dates are now sections of the Nebula product form, and save under the names Magento's own form posts (Nebula-Suite/admin#58, phase 2). A field that needs its own JavaScript stays in the "Not shown by Nebula" line, by name. When a value in any tab of a module cannot be posted back as Magento does, for example a table of rows, all tabs of that module stay in the line and nothing is posted for them. No scripts of those modules are loaded.
- Validation messages on Nebula forms are tied to their field for screen readers, with `aria-invalid` and `aria-describedby`, and a multiselect shown as checkboxes is a named group.
- A form fragment `#section-<id>` opens the tab, attribute group or collapsed panel carrying that id on EAV forms such as the product form, and switching a tab writes its fragment with `history.replaceState` (Nebula-Suite/admin#59). Tabs, attribute groups and panels carry `data-nebula-section`; attribute groups left over by the layout now also have button and panel ids and `data-nebula-tab-panel`, so the validator marks them like any tab.
- `Nebula\Theme\Api\V1\ProductGridFilterInterface` lets a module own a filter on the product grid (Nebula-Suite/admin#53). Bind handlers on the `filterHandlers` argument of `ProductProvider`; a handler claims a request filter field and applies it to the product collection, for example stock status across all product types. With none bound the grid is unchanged.

### Removed

- The media library no longer records where a moved file used to be. Nothing read those records, so no address changes behaviour. `Nebula\Media\Model\ResourceModel\PathAlias` is gone, and `setup:upgrade` drops the table `nebula_media_alias` with its rows (Nebula-Suite/admin#160).

### Fixed

- The action buttons on the shipment and credit memo pages wrap on a phone instead of making the page scroll sideways.
- A role with the right to a report sees its list again on Bestsellers, Coupons, Invoiced, Refunds, Shipping, Tax, New customers, Order Total and Search Terms. The lists asked for another right than their pages, so only a full administrator saw them.
- The users list, the user form and the forms for integrations and catalog price rules ask for the same right as Magento's own page, so a role with that right no longer gets an empty page. A role that Magento refuses no longer sees the price rule fields on the refused page. Inviting a user to set up two-step verification needs the rights for users and for two-factor authentication (Nebula-Suite/admin#260).
- A role without the "Edit product price" permission can no longer change tier prices, custom option prices or bundle item prices on the product form or the REST product, custom option and bundle routes, and can no longer write or delete prices through the REST price routes (base price, special price, cost, tier prices). Values sent back unchanged are still accepted.
- The "Edit product price" permission also covers downloadable link prices and the settings that decide which prices count (dynamic or fixed bundle price, links sold separately), and applies in mass update, SOAP and the asynchronous and bulk web APIs. A queued job runs with the rights its user has at that moment. Scripts, cron and the command line are not affected. That also holds for a script that sets the area to `adminhtml`, unless it runs an import, which that area checks as an import from the admin.
- The "Edit product price" permission also covers tier, custom option, bundle item and downloadable link prices and store view prices in product imports, and the Advanced Pricing import. For a role without it, "Replace" is refused for a product that has such prices, because Replace removes them.
- Product import: files that leave the price and stock values unchanged are accepted in more cases.
- Product import: with "Replace", a product whose price and stock fields are unchanged in the file is put back for every role that may import, and a product with only one of the price fields filled accepts its own stored value.
- SOAP service description could not be generated while the landing page module was enabled. This also affected the services of other modules.
- Create Order: both Submit Order buttons wait while a panel is saving, so the order page no longer opens without "You created the order." (Nebula-Suite/admin#36).
- The Flush Cache Storage dialog, and other confirmations raised by core's `deleteConfirm` and `confirmSetLocation` that delete nothing, show "Confirm" instead of "Delete".
- New Attribute Set shows its title once.
- Reviews: Save Review in the New Review dialog works. It answered "Select a product for this review." even with a product picked (Nebula-Suite/admin#212).
- Reviews: the address of Magento's own New Review page, where clicking a product did nothing, now opens that dialog (Nebula-Suite/admin#212).
- The delete dialogs for a website, store and store view now say what is removed and what is kept: orders and customers stay (Nebula-Suite/admin#210). With database backup switched on, Delete opens Magento's confirmation screen with its "Create DB Backup" choice.
- Design Configuration: the robots.txt instructions field has Reset to Default again (Nebula-Suite/admin#211).
- Customer edit: "Send Reset Email" sends the email again. Confirming the dialog did nothing.
- Success and info messages are readable in every skin: their text colour is computed from the skin's fill (`--nebula-on-success`, `--nebula-on-info`). The selected folder name in the media library is darker on light skins and Magento Classic's info blue is a shade deeper.
- The pause and close buttons on an error message are easier to see before you hover them.
- Primary button text stays readable at rest, on hover, on keyboard focus and while pressed, in every skin. This covers Magento's own buttons, page header buttons and links, and embedded legacy forms.
- `--btn-primary-text` sets the label colour of Magento's own primary buttons. With a custom `--btn-primary-surface` or `--btn-primary-surface-hover` the label is still picked by `contrast-color()`, which cannot read a gradient, so set `--btn-primary-text` for one.
- The email template editor preview and its test email keep the styles from the email's `<head>`: the theme's `email.css`, Template Styles and saved colours, media queries and hover included. The preview leaves out external files in CSS, such as web fonts and background pictures. The test email keeps the CSS as written.
- Storefront passkey and two-step pages: the label of a primary button stays readable on hover in every skin. In a skin with a dark label on an orange button it dropped to 4.27:1.
- The PayPal Settlement and Refresh Statistics lists ask for the same right as their pages.
- CMS block form: a role with the block right sees and saves its fields. The form asked for the right to save pages, so it was empty without that right, and a role with only the page right got the form on the page that refused it (Nebula-Suite/admin#256).
- Landing pages: a page that a hub lists for the first time leaves the page cache when the hub is saved, so its breadcrumb shows the hub.
- Admin components no longer start twice: "+ Condition" in a widget's conditions adds one row, and signing in with a passkey asks for it once and keeps "Use passkey" after a cancel.
- A landing page whose Live Until date passed stayed visible from the full page cache until that expired, a day by default. Hub pages and breadcrumbs kept listing it, and missed a page that had just started. A job every five minutes now clears the cached pages when a date passes, and catches up after a missed run.
- Media page: the folder tree and file list are fetched once when the page opens, not twice.
- Landing pages: a hub's cached page is purged when a listed page it did not show, because it was off or not in the store view, is saved. The same holds for the breadcrumb of a listed page when a hub that was not live is saved.
- Grid date columns show a bare four-digit value as that year, not as the current year.
- Product form: a role without the "Edit product price" permission can save a product at a store view again when its special price or special price dates use the default value. A changed price is still refused.
- A role without the "Edit product price" permission can change a product's SKU again. A price changed in the same save is still refused.
- The action bar on edit and view pages wraps its buttons when they do not fit, so Save stays on screen with long labels. The order view no longer scrolls sideways at 640px.
- German, Dutch and French rows for the remaining texts of the media library and the email template editor.
- German, Dutch and French rows for "Confirm", the default button of the confirmation dialog.
- German, Dutch and French rows for the remaining texts of the component module (product editor, media, email templates, dashboard and order screens), which stayed English in those admins. Developer error messages stay English.
- The variations editor follows the "Edit product price" permission: a role without it sees variation prices but cannot set or change them. With a restricted role, the attributes sent for a variation may only be ones a product can be configured by.
- Media: Enter and Space on a tile's select and delete buttons now work those buttons and no longer open the image details. The delete confirmation takes focus on Cancel and gives it back to the button that opened it.
- The default link of the upgrade button now points to the Nebula Pro page, `https://nebula-suite.io/pro/`.
- Admin My Passkeys shows Created and Last Used in your own timezone. Before, a passkey added or used near midnight could show the wrong day (Nebula-Suite/admin#173).
- A passkey added under My Passkeys, in the admin or in the customer account, shows its Created date straight away instead of only after a reload (Nebula-Suite/admin#169).
- Storefront: the passkey module no longer adds its stylesheet to the head of every page, and the passkey button scripts are deferred. Nebula Storefront still links every module stylesheet itself (Nebula-Suite/nebula-admin#372).
- Dashboard: a role without the sales right (`Magento_Sales::sales`) no longer sees Recent Orders, the Sales Overview chart or the Bestsellers & Stats tabs, and Magento's addresses behind the chart and the tabs (`adminhtml/dashboard_chart/*`, `dashboard/productsViewed`, `customersNewest`, `customersMost`, `ajaxBlock`) answer 403 for it (Nebula-Suite/admin#138). This differs from stock Magento in the whole admin: a shop that uses the stock Magento admin theme gets an empty block or an error there for these roles, and still shows them what that theme renders into the page itself.
- Command palette: the highlighted result now scrolls fully into view when you move with the arrow keys, also when the selection wraps from one end of the list to the other.

- The visual editor saves bulleted lists as bulleted lists, and nested lists stay nested. It stored every list as `<ol>` with a `data-list` attribute, which the storefront shows as a numbered list (Nebula-Suite/admin#178). Texts saved that way are not changed by the update. Find them by searching your product and category descriptions and CMS pages and blocks for `data-list="bullet"`, then open each one in the store view it was saved in and save it. A list with anything between its items, such as a directive or a comment, or with attributes of its own is left as it is and has to be changed in the HTML view.
- The email template preview opened by its address is no longer blank (Nebula-Suite/admin#179).
- `bin/magento nebula:compile` writes its manifest again. The form schema now allows `saveBack` on a button and `open` on a layout section, both used by the product and customer forms, and a test compiles every shipped definition (Nebula-Suite/admin#183).
- The new product form keeps what the merchant typed after a refused save, such as a URL key that is already taken (Nebula-Suite/admin#181). This covers the fields, websites, categories, stock per source, options, tier prices, linked products and pictures. When Magento refuses the save before it has processed new pictures, a notice asks to upload them again. Configurable variations, bundle options, grouped products and downloadable links are not refilled yet.
- A new CMS page or block starts enabled, as in Magento. The Enable toggle started on No, so a saved page answered 404 until someone switched it on.
- The hidden media trash is now emptied: a daily cron job (`nebula_media_purge_trash`) deletes files older than 30 days (Nebula-Suite/admin#166).
- Dashboard, Today tab: a role without the "Sales" right no longer gets sales figures. Low stock keeps its list, ordered by quantity and without the units sold per day. The headline now asks for the same right as the figures on the Dashboard tab (Nebula-Suite/admin#180).
- Insert Widget dialog: help texts that contain a `<br/>` now break the line instead of showing the tag (Nebula-Suite/admin#196).
- The media page and the image picker work on a narrow screen: folders sit above the files, the details of a file open in their place, and on touch screens the folder and file buttons are always shown. The delete confirmation opens inside the window and a refused delete from a tile brings its reason into view. Escape closes the delete confirmation on the media page.
- Media library: keyboard focus is no longer lost. After a delete it moves to the file that took the place of the deleted one, and after "Close preview" it returns to the file. In Safari the delete confirmation now takes focus when it opens, and Cancel returns it to the button that was clicked. After a move with "Move to" focus goes to the file that took the moved one's place, and screen readers now announce the delete confirmation as a dialog with its title and warning. The delete confirmation now deletes exactly the files it names, also when the selection changes while it is open.
- Dashboard, Needs Attention: a role without the "Pending Reviews" or "All Reviews" right no longer gets the number of pending reviews, and it is no longer counted for that role.
- A role with only "All Reviews" sees the grid on Pending Reviews, as Magento lets it open that page. The pending reviews menu badge runs no count for a role without a review right (Nebula-Suite/admin#200).
- Email template preview shows the email without the admin's stylesheet and scripts, so headings, links, lists and the background look as the customer gets them (Nebula-Suite/admin#193).
- The shipping label packaging dialog opens as a styled dialog with focus inside it, on New Shipment too (Nebula-Suite/admin#36).
- Category page: the Root button opens an empty new root category form. It reopened the default category, so saving a new name renamed that category instead of creating one. Present since 1.5.0.
- Category page: the Subcategory button saved the new category as a root category. The form did not post the chosen parent.
- `doctor` no longer asks for `nebula/storefront-pro` because `Nebula_CmsFrontend` is enabled. The storefront companion check looks for `Nebula_CmsPro` instead.
- Media library: after a refused delete the confirm dialog now closes, so the reason is readable. A bulk delete also reloads the listing, so files removed before the refusal no longer show. The reason stays in view in a scrolled image picker, is announced to screen readers, and focus returns to the refused file.

- New product form: clearing Meta Title, Meta Keywords or Meta Description leaves the field empty until the name changes, so a product can be saved without them. They filled themselves again at once (Nebula-Suite/admin#191).
- The Type column of the email template list names the type, and its filter no longer swaps HTML and Text.
- The email template editor calls the preview choice "Preview data" with "Sample" and "Real record", the same words its guidance message uses. Sending a test email says that it used sample data, a hint shows this while a real record is chosen, and a template that cannot be rendered with sample data gets a message that says so.
- Product form: price, cost, special price, MSRP and tier price inputs show at least two decimals instead of six, keeping every significant digit. The SEO tab's Google preview no longer shows a made up rating or points to fields "above"; `show_rating` on `snippet.seo_preview` is now ignored.

- With the menu on top, the section icons no longer sit under the header controls below 768px (Nebula-Suite/admin#111). They move into a panel with their names, opened by a menu button in the top bar.
- Menu labels in the high contrast skin on hover, and in the Siteation skin in light mode, are readable again, in the narrow screen panel and in the side menu (Nebula-Suite/admin#111).
- With the menu on top, the header date is hidden below 1280px, where it covered the section icons, and the sidebar toggle no longer shows at any width (Nebula-Suite/admin#111).
- With the menu position set to top, the top bar and every sticky bar below it (page actions, form action bars, the two column menu, order, document and bundle rails) now stay in view while scrolling (Nebula-Suite/admin#109). The layout wrapper clips instead of hiding horizontal overflow, which had made it the scroll container, and the bars read one `--nebula-topbar-height` property. The side menu layout is unchanged. The attribute set and product form side panels clear it too, and the offset follows the real bar height. A config deep link (`#row_...`) lands below the bars on page load too.
- Choosing a website, store or All Store Views in the store switcher after another choice no longer leaves the earlier one in the URL (Nebula-Suite/admin#108). In Stores > Configuration, a store view followed by its website stayed on the store view, and a website followed by Default Config stayed on the website.
- Saving Stores > Configuration for a website or store view keeps that scope selected (Nebula-Suite/admin#141). Before, the page came back on Default Config, so a second save changed the default. The store switcher now puts the scope in the path, as Magento's own does. An older bookmark that holds the scope as a query parameter keeps it too.
- Media library: a picture that CMS pages, blocks, categories or products show is no longer deleted, moved or renamed when Magento has not recorded that use. The content fields are read at the moment of the click, in every store view and disabled entities too, and the refusal names the content. Configuration, email templates, widget instances and theme design are not searched.
- Editing an email template in the Visual tab no longer rewrites markup nobody touched. A template opens for editing there only when the untouched editor rebuilds its source byte for byte. Any other template, such as one with tables, opens read only with a pointer to the Source tab. Directives inside attributes (`href="{{var ...}}"`) stay intact, bullet lists stay `<ul>`, an unedited `{{trans}}` keeps its own quoting, and a header template no longer makes the tab fail. Text, variables and images added in Visual can be edited there again after a save. A variable or image goes in at the caret of the open tab, and one inserted between two blocks in Source gets its own paragraph. Text with inline HTML in the `{{trans}}` popup gets `|raw`, so the mail shows the formatting.
- Opening an email template no longer decodes entities in its source. `&nbsp;`, `&amp;` and `&lt;` came back as plain characters, so the next save changed the mail.
- The Today tab filters stay in the same spot in every view, including Operations and Technical, which show no headline (Refs Nebula-Suite/admin#86). The headline line is always reserved: two lines, three on screens up to 40rem.
- Product form: tier price quantities show as `5` instead of `5.0000`, and the quantity cell no longer cuts them off.
- Below 1024px the menu drawer is closed from the first paint. It used to paint open and then slide away on every page unless the sidebar had been collapsed on desktop. The desktop preference is unchanged.
- The side menu's "Free" badge, "Help & Support" and version line reach 4.5:1 in all 19 admin skins, light and dark, at rest, hover and focus. In high-contrast the badge was black on black. The fix is a lightness floor on the skin's own sidebar colours, so no skin file changes; the text is lighter than before in most skins.
- Product form: switching the special price on at a store view and saving without a price no longer stores an empty price for that store view, so a special price set later for all store views still applies there.
- Product form: saving a product no longer clears the start and end date of its special price. At a store view the special price and both dates have a "Use Default Value" box, so an untouched save no longer writes them as store view values.
- Menu pages picked in the command palette (Cmd K) open that page instead of the dashboard when admin URL secret keys are on, which is the default. The palette now fills in the session's secret key, as the sidebar does.
- The "Edit product inventory" permission is enforced on save. A role without it no longer sees the Inventory section, and a change to quantity, stock status, Advanced Inventory, stock per source or a variation's quantity is refused. Mass actions and admin imports, Stock Sources included, follow the same rule.
- A select filter in a grid is as wide as the value chosen in it. The Status filter on Sales > Orders could read "Proces".
- The selected item in a dropdown menu, such as the current store view in the store switcher, reaches 4.5:1 in all 19 admin skins, light and dark. Nord, amber, amber-large, qoliber-fire and magento-classic fell short in light mode.
- Product form: a tier price quantity below 1, such as `0.5`, can be saved, as in stock Magento. The arrows no longer round a decimal quantity to a whole number.
- With the menu position set to side, a deep link to a configuration group now lands below the sticky page action bar instead of behind it, on page load and from the command palette.
- Product form: saving no longer rounds the price of a downloadable link or a configurable variation to two decimals. A stored 12.3456 stays 12.3456.
- The gradient gate and the link contrast check in `SkinContrastTest` now run over all 19 admin skins, including the 6 shipped in `Nebula_Skin`, not just the 13 in `nebula-admin-skins` (Nebula-Suite/admin#106).
- Link text reaches 4.5:1 against the page on dracula and magento-classic in light mode (Nebula-Suite/admin#104). It was 3.34:1 and 3.66:1. Both skins now set `--nebula-link` (dark mode keeps its colour), and `SkinContrastTest` checks the link against the page for every skin and mode.

- Nostalgia no longer puts a gradient into `--nebula-button-primary-bg` (Nebula-Suite/admin#102). `--nebula-primary` and `--nebula-link` took that value, so on Nostalgia the 68 link and 112 primary colour, border and outline declarations were invalid and fell back to the inherited colour. The token is now a solid, and a skin states a button gradient in the new optional `--nebula-button-primary-gradient` and `--nebula-button-primary-gradient-hover`, which only the primary button surfaces read. The skin unit tests reject a gradient in any token other than the surface tokens. The other 18 skins compute the same primary and link values as before.
- The selected grid row bar reaches 3:1 against neighbouring rows on all 19 skins, light and dark (Nebula-Suite/admin#100). It was 2.89:1 on dracula light, and the nostalgia skin drew no bar at all because its primary colour is a gradient. The bar and tint now come from the solid colour ramp (`--nebula-grid-selected`) instead of `--nebula-link`.

- Rendered contrast on all 19 skins, light and dark, now clears 4.5:1 for the active menu item, header avatar, Quill source toggle and primary button hover (Nebula-Suite/admin#64). The active menu text is black on the High Contrast orange and light green on Siteation. The avatar sits on a tint of the skin's ramp with the skin's primary text colour. `SkinLoader` emits `--nebula-primary-fill-hover` beside `--nebula-on-primary`, pushed away from the label colour, and the primary button and Quill toggle use it. A skin with a gradient primary states its own hover (Nostalgia does).
- The new cart rule form keeps what the merchant typed after a refused save, such as an end date before the start date (Nebula-Suite/admin#67). `SalesRuleProvider` reads the `sale_rule` DataPersistor key for a new rule, returns it and clears it, as core's form provider does.

### Removed

- The email template editor no longer loads Quill. `window.NebulaQuill.createEmail` and `window.NebulaQuill.rebuildEmailSource` are removed. A variable or image inserted on the Source tab now goes in exactly at the caret, without an added paragraph or list item (Nebula-Suite/admin#140).

## [1.6.1] - 2026-12-29

Only fixes for the condition editor in price rules. Everything else is 1.6.0.

### Fixed

- Saving a cart price rule keeps its conditions. The form's second condition list, for matching cart items, replaced the first one on save, so the rule applied to every cart, and its own conditions were not saved either. Conditions already lost cannot be restored: open every cart price rule that was saved in the Nebula admin with 1.6.0 or older and check both lists by hand.
- Saving a price rule keeps every setting of its conditions. Before, a group set to FALSE was saved as TRUE, "not found" as "found", a products subselection lost its attribute, operator, value and conditions, an attribute limited to the parent or children item lost that limit, and a condition added to a saved rule without conditions was dropped. Check rules that use any of these by hand too. A FALSE group now also reads FALSE in the editor.
- Condition value fields in cart price rules, catalog price rules and widget conditions keep focus while typing. The field was redrawn on every key, so typing 100 left 1.

## [1.6.0] - 2026-12-18

### Added

- Menu pin buttons are named "Pin <item>" and "Unpin <item>" with `aria-label` (translatable, nl/de/fr included), and a menu node can opt out of the button with the additive key `pinnable: false` (Nebula-Suite/admin#66).
- The order view header has a `nebula.order_view.status` container (Nebula-Suite/admin#6). Its default child, `nebula.order_view.status.chip`, renders the status chip as before, so a module can replace or extend the header status by layout without copying `order/view.phtml`. The rendered HTML is unchanged.
- `Nebula\Core\Api\V1\MenuPositionResolverInterface` lets a module decide the menu position per request. The body class, layout handle, top menu layout swap and menu template read it; the default implementation returns the `nebula/theme/menu_position` setting. `Nebula\Core\Block\Menu` takes a `positionTemplates` argument for positions beyond the core three, and its constructor receives the resolver instead of `ScopeConfigInterface`.
- The Quill toolbar's heading and alignment pickers have translatable accessible names (Nebula-Suite/admin#63), so axe no longer reports `aria-command-name` on them.
- The cart rule form has the Free Shipping field (No, For matching items only, For shipment with matching items) in the Actions fieldset, and `SalesRuleProvider` returns `simple_free_shipping` (Nebula-Suite/admin#68). Before, saving a rule cleared free shipping set by import, API or an older admin. The field is removed when `Magento_OfflineShipping` is disabled.
- Morning Brief on the Free dashboard (Nebula-Suite/admin#21). A Today tab shows a headline on revenue and orders against the period before, a store view and 7 or 30 day switch, and nine blocks from core data (orders, bestsellers, low stock, refunds, reviews, failed search, customers, up next, store health). Six role presets (merchant, operations, sales, content, analytics, technical) hide and order blocks on top of the ACL filter; each admin gets the best fit for their ACL and can switch it on the tab. A module adds a block by implementing `Nebula\Core\Api\V1\BriefBlockProviderInterface` (scope: `BriefScopeInterface`) and registering it in `di.xml`.
- Modules can register read only system views per grid id in `di.xml` (label, filters, sort) through `Nebula\Grid\Api\V1\SystemViewRegistryInterface` (Nebula-Suite/admin#10). They show in the view switcher ahead of the user's own views and cannot be edited, deleted or set as default. An empty registry changes nothing.
- The alert has an info variant, `nebula-alert-info` (Nebula-Suite/admin#60). Its text is lifted toward the text colour so it passes 4.5:1 in dark mode on every skin.
- Catalog, Content, Sales and System buttons that Nebula had dropped are back, with click tests (Nebula-Suite/admin#39, #41, #50). The New Order address form has Validate VAT Number, and the order view has a gift message panel that re-reads the order before it says saved, because core answers 200 even when it caught an exception.
- `Nebula\Core\Block\Menu::getNebulaMenuData()` is declared stable API under the `Api\V1` policy, with a PHPDoc array shape and a unit test pinning keys, types, three menu levels and empty sections (Nebula-Suite/admin#9).

### Fixed

- Escape in an unrelated input no longer moves focus into the rich text editor (Nebula-Suite/admin#62). The link and table dialogs listened for Escape on the window while closed and refocused the editor each time; they now do so only when one of them was open.
- The order view header shows Invoice, Ship, Credit Memo, Cancel, Hold and Unhold only to a role that holds the matching Magento_Sales resource, as core does, and the separator above the actions follows the same checks (Nebula-Suite/admin#56). `Nebula\Theme\Block\OrderView` has a `can*Order()` helper for each.
- The Delete button on the product edit form posted to `catalog/product/delete`, a route core does not have, and answered 404 (Nebula-Suite/admin#57). `Nebula\Theme\Controller\Adminhtml\Product\Delete` (`nebula/product/delete`, POST, `Magento_Catalog::products`) deletes the product through the repository and returns to the grid.
- The closed mobile menu drawer is `inert` below the sidebar breakpoint (Nebula-Suite/admin#65), so it leaves the tab order and the accessibility tree (axe `button-name` no longer reports its menu buttons). It is reachable again when opened or when the window grows to desktop width. Escape closes an open drawer and returns focus to the sidebar toggle, which now reports `aria-expanded`.
- Grid URLs with array filter values (`filter[x][]=…`) are ignored by the grid and its export instead of being treated as a filter (Nebula-Suite/admin#12).
- `html` and `body` take `--nebula-text-primary` as their colour (Nebula-Suite/admin#61). On the high contrast skin with dark mode off, content that inherits its colour computed black on a black page (1:1); it is now yellow on black (16.4:1). The other five skins were already readable and are unchanged.

- The Morning Brief filter row (preset, store view, period) keeps its own row and the three pickers have one fixed width, wide enough for the longest preset label (Nebula-Suite/admin#86).

### Changes

- `--nebula-ink-success`, `--nebula-ink-error` and `--nebula-ink-info` now pass 4.5:1 as text in light mode on every admin skin, also on their own 14% tint. They lean 60% toward the skin's text color, as warning already did. Dark mode is unchanged.

## [1.5.0] - 2026-12-13

### Upgrading

- Tabbed edit layouts and the Tabbed Sidebar category view are now the defaults. A shop with a value stored for `nebula/theme/use_tabbed_edit_layouts` or `nebula/theme/category_view_type` keeps it. A shop with nothing stored switches to the tabbed screens; set the two options to No and Standard (Sidebar + Form) to keep the old layout.
- `Nebula_ProMarketing` is now `Nebula_Upgrade` (package `nebula/module-upgrade`). Its config paths moved from `nebula_pro_marketing/*` to `nebula_upgrade/*`, and a data patch copies values saved under the old paths to the new ones in every scope. A value already saved under a new path is kept, and the old rows stay in `core_config_data`. The menu entry reads "Free vs Pro", the config section "Upgrade prompts", and the ACL resource is `Nebula_Upgrade::features`. The admin route changed from `nebula_pro_marketing` to `nebula_upgrade`.
- `Nebula_ProductLabelNft` is now `Nebula_ProductLabelStorefront` (package `nebula/module-product-label-storefront`, Nebula-Suite/nebula-admin#291, #292). The new package replaces `nebula/module-product-label-nft` and requires `nebula/magento2-storefront-core` instead of `nebula/magento2-nft-core`. A shop on 1.4.0 that requires the old package by name must require the new one and run `composer update`, then `bin/magento setup:upgrade`; a data patch removes the stale `setup_module` row of the old module. Labels and their settings are kept.
- The config scope hint is Nebula's own and no longer needs AvS_ScopeHint (`avstudnitz/scopehint2`). A shop installed without dev packages now gets it too. When AvS_ScopeHint is installed as well, its config popover is switched off so a field shows one hint; its product and category hints and its Path line are unchanged. The Nebula template override for `AvS_ScopeHint::system/config/popover.phtml` is gone; the hint renders from `Nebula_Theme::system/config/scope-hint.phtml`.

- A new install sets `twofactorauth/general/force_providers` to `google,nebula_passkey`, so the first administrator is asked to enrol a passkey and an authenticator app instead of getting Magento's emailed link page. A store that already has administrators, or any saved value for that path (an empty one included), is left as it is (Nebula-Suite/nebula-admin#262).
- A store that forces no two-factor provider (`twofactorauth/general/force_providers` empty) now lets a new administrator in with a password alone during the setup grace window, instead of sending them to a configuration screen with nothing to configure. After the window Magento's gate applies as before; set the path to enrol factors (Nebula-Suite/nebula-admin#320).
- A store with no two-factor provider named (`twofactorauth/general/force_providers` empty or never saved) now asks for the authenticator app and the passkey, so an administrator is never stuck on the configuration screen once the setup window ends. Any provider the store names itself is kept as it is (Nebula-Suite/nebula-admin#350).

### Changes

- A customer whose password a shop employee set no longer hits a fatal error on pages whose controller does not extend `AbstractAction` (the redirect now uses the injected response). The change-password gate also keeps passkey and authenticator setup and the reset-link post reachable, ignores background fetches, and the flag now stays cleared after the customer changes the password on the edit form or through a reset link. The login page says why the customer was logged out after the change.
- The email template editor has a Send test email button on the preview toolbar. It mails the current draft, with sample data only, to an address you type, through the existing `nebulaemail/preview/sendtest` endpoint (Nebula-Suite/nebula-admin#206).
- Groundwork for Nebula's authenticator app as a Magento two-factor provider, `nebula_totp` (Nebula-Suite/nebula-admin#195). A verification engine on the same replay guard, rate limit and single use recovery codes as the standalone gate. Confirming or turning off the authenticator on My Account, and `nebula:two-step:reset`, keep the provider's active state in step, and `security:tfa:reset <user> nebula_totp` also removes the secret and its recovery codes. Nothing shows yet: the provider joins Magento's list with its screens in the next change.
- Nebula's authenticator app is now offered on Magento's two-factor screens (Nebula-Suite/nebula-admin#195). `nebula_totp` joins the provider list next to the passkey: it shows on the choose-a-method page, enrols with a QR code and shows the recovery codes once, and challenges at sign-in with an app code or a recovery code. Administrators who already confirmed an authenticator get the provider activated on upgrade.
- `security:tfa:reset <user> nebula_passkey` now also deletes that administrator's passkeys, as `nebula_totp` already deleted its secret, so the setup page no longer adopts them straight back. Resetting or turning off either Nebula provider moves `default_provider` to another active provider, or clears it, when it still named the reset one (Nebula-Suite/nebula-admin#195).
- The grid row save endpoint `nebula/gridEdit/save` is removed, with `Nebula\Grid\Model\InlineEdit\RowEditor`, `RowGateway`, `RowEditorException` and `DefaultScopeRunner`. The `editable` grid and column option leaves the grid schema, the shipped CMS page, CMS block, email template, product, search term and sales rule listings no longer set it, and a definition that still does fails validation. Nothing posted to the endpoint, and the grid has no cell editing.
- The grid quick-edit drawer is removed. No grid used it since a row click opens the record everywhere. `rowClick: "quickEdit"` and `editable.extraFields` leave the grid schema, and `nebula/gridEdit/panel` with its builder and form data provider is gone. The shared `nebula-drawer` component stays.
- At a store view or website, a config field says where its value comes from: "Inherits #faf7f2 from Default Config" or "Inherits +31 20 123 4567 from Main Website" when it has no value of its own, and "Overrides Aurora from Default Config" when it has (or "Set here, Default Config has no value"). The scope name links to the field at that scope. Secrets show as dots and select fields show their option label. The overrides popover below the current scope reads the same saved values, and colour fields (Body Background Color and the like) now show it too.
- The config scope hint popover shows each value with the label Value, and every store view under it is a link such as "Edit in Nederlands". The link opens the same section at that store view, opens the group, scrolls to the field, marks its row and focuses it. Before, a chip only marked itself and the scope stayed as it was. The badge sits on its own line under the Path hint, and the popover has more padding and gap. The badge says "1 store view" rather than "1 store views".
- Ghost buttons (Back, Views, Columns, Export, Cancel and the like) now have a border that clears 3:1 against the page in light and dark mode. It uses the form input border, so a ghost button and a field next to it look alike. Before, it was 1.36:1 to 2.66:1.
- The Email Template Editor's HTML and CSS panes use syntax colours from the skin, so every token clears 4.5:1 in light and dark mode. Before, CodeMirror's fixed colours fell to 4.31:1 on light and 2.69:1 on dark. The colours are mixed further toward the text colour, so every token also clears 4.5:1 on the editor surfaces of all six skins (Tokyo Night dark was 4.26:1, Slate dark 4.39:1).
- The Email Template Editor puts Template name and Subject in a Template panel, the name at one third and the subject at two thirds of the row. Store view, theme, Base CSS, preview data and the record moved to a toolbar on the preview pane. The theme shows as a badge with its source, "Change" reveals Force theme, and Base CSS and Preview data are two-choice segmented controls.
- The record picker shows a table of number, customer and email, date, store view, status and total, with stacked cards at phone width. It filters by store view (starting on the editor's) and by status, and the search matches the number, the customer's name and the email. Before, typing an email found no order, invoice, shipment or credit memo.
- The record button shows the chosen record's number and customer ("Order 000000196, Emma de Vries") instead of its database id.
- `nebula:record-selected` adds `display` to its detail. The record search endpoint returns `total` and `filters`, and each item adds the columns above; `id` and `label` are unchanged.
- PHP 8.2 is no longer supported by the admin theme and UI Bridge (it reaches end of life in December 2026). The minimum was already PHP 8.3, so no manifest changes; the PHP compatibility page now says so.
- Attribute Sets > Edit and Content > Design > Themes > edit no longer show the "legacy call(s) swallowed" toast. The attribute set page dropped a Magento_ConfigurableProduct script that needed RequireJS, and its rule now lives in the Nebula editor: an attribute used in configurable products cannot be removed from the set, and its group cannot be deleted. The theme edit page no longer loads Magento_Theme's RequireJS bootstrap.
- The config overrides popover (the badge next to Path on a config field, from AvS_ScopeHint) is a proper menu in the style of the Scope picker. It groups by value: one row per distinct value, with the store views that hold it as chips under it and their websites named. Only scopes whose value differs from their parent (website, then default) are listed. A chip highlights that store view and does not switch scope. Enter, Space or the Down arrow opens it, the arrow keys move through the chips, Escape closes it and returns focus to the badge. The badge border now reaches 3:1 contrast in light and dark. The EAV popover on product and category forms is unchanged.
- A bare "1" no longer shows under config fields (Store Name and Store Hours in Store Information) on a shop with AvS_ScopeHint. It was that extension's override count badge, which needs RequireJS to style and open. The badge is now a small pill, and clicking it opens the list of scope overrides.
- The Magento rail menu is smaller (6.5rem wide, 18px icons) and now collapses. Collapsed, it shows its icons, every section's flyout lists its links, and an entry without a flyout shows its name as a tooltip. Before, collapsing it left empty grey bars and flyouts with only a heading.
- In the Magento rail the admin theme switcher is an icon, and its panel opens beside the rail instead of being cut off by it.
- Config inputs, selects and the config search box have an edge of at least 3:1 in light and dark, and the sidebar Help & Support and version lines reach 4.5:1. They use the skin's input border and sidebar muted text tokens.
- Warning text and code inside warning notices now reach 4.5:1 contrast in light mode on every skin. Light `--nebula-ink-warning` leans toward the skin's text color instead of using the raw amber.
- The GraphQL `route` query answers for a landing page URL instead of failing with an internal server error. It returns a `NebulaLandingPage` (type `NEBULA_LANDING_PAGE`), or null when the store view does not serve the page.
- A passkey registered on My Passkeys now counts as a second factor: it activates the passkey provider, so the two-factor setup banner goes away. Removing the last passkey (from My Passkeys or by an admin revoking it) resets the provider, so the administrator is set up again instead of challenged for a passkey they no longer have.
- Choosing two-factor setup while a passkey already exists no longer fails. The existing passkey is adopted as the second factor and the administrator goes straight to the passkey challenge. A passkey registered mid-session also grants two-factor access for that session, so the next request no longer errors.
- Every admin page shows a notice while any `MageOS_*` module is enabled. It says why they should be disabled (they add admin screens and menus Nebula does not support or style, and no Nebula module depends on them), lists the enabled ones and gives the `bin/magento module:disable` command. It disappears once they are disabled.

## [1.4.0] - 2026-11-19

### Upgrading from 1.3

- Thirteen admin skins moved to the separate `nebula/module-admin-skins` package. A store whose saved skin is no longer installed falls back to Slate. Install `nebula/module-admin-skins` to keep using one.
- `nebula/admin` no longer requires `nebula/module-ui-bridge`. An install that uses the bridge must require `nebula/module-ui-bridge` directly, or the next `composer update` removes it.
- The licence is now OSL 3.0 and AFL 3.0.

### Changes

- Nebula ships six admin skins: Slate (default), Indigo, Tokyo Night, High Contrast and the two colour blind presets. The other thirteen (Amber, Amber Large, Dracula, Emerald, Flat, Indigo Compact, Magento Classic, Matrix, Nord, Nostalgia, Qoliber Fire, Rose, Siteation) moved to the separate `nebula/module-admin-skins` package at `Nebula-Suite/nebula-admin-skins`; install it with Composer to keep using one. A store whose saved skin is no longer installed falls back to Slate.
- Pasting an admin URL, an exact order, invoice, shipment or credit memo number, or an exact SKU into the Cmd-K palette offers that record first, and Enter opens it. A pasted URL opens with a fresh secret key for the current session, and a record the role may not open is never offered: each hit is checked server side against the ACL resource of the source that owns it. The idea comes from BigBridge QuickNav (MIT); no QuickNav code was copied.
- The Cmd-K palette finds admin users, product attributes, customer groups, URL rewrites and store views, and each row opens the edit page. Each kind is offered and served only to roles that may open that edit page (`Magento_User::acl_users`, `Magento_Catalog::attributes_attributes`, `Magento_Customer::group`, `Magento_UrlRewrite::urlrewrite`, `Magento_Backend::store`), and they can be pinned and appear among the recents like any other record. The idea comes from BigBridge QuickNav (MIT); no QuickNav code was copied.
- A prefix limits the Cmd-K palette to one kind of record: `c:` customers, `o:` orders, `p:` products, `cat:` categories, `i:` invoices, `s:` shipments, `cm:` credit memos, `pg:` CMS pages, `b:` blocks, `r:` cart price rules. The empty palette lists the prefixes the role may use, and an unknown prefix is searched as plain text. Modules set a source's prefix through the `recordPrefixes` argument of `Nebula\Core\ViewModel\CommandPalette`. The idea comes from BigBridge QuickNav (MIT); no QuickNav code was copied.
- With an empty query the Cmd-K palette lists the admin's pins first, then the last eight pages and records they opened. Alt+P or the row's bookmark icon pins and unpins an entry. Both are kept in localStorage per admin user as references only (no labels, names or emails), and entries the role can no longer reach are dropped each time the palette opens. The idea comes from BigBridge QuickNav (MIT); no QuickNav code was copied.
- Changing a country on a Stores > Configuration page reloads its region field again, as a select for countries with regions and a text box for those without. Core's reload script is removed from the Nebula admin layout, so the region stayed stale. The region is also set up when the page opens (Store Information, Shipping Origin), ticking "Use system value" off on the country frees the region and postcode ones too, and Tax > Default Tax Destination Calculation filters its region by country again.
- The Cmd-K palette finds products by SKU or name and categories by name, and each row opens the edit page. Roles without `Magento_Catalog::products` or `Magento_Catalog::categories` are never offered or served these rows. The idea comes from BigBridge QuickNav (MIT); no QuickNav code was copied.
- The CMS page form loads every `cms_page` column, so a field a module adds to `cms_page_edit` opens with its stored value and the next save no longer wipes it.
- `window.FORM_KEY` is set on every admin page, as in the stock admin, before any admin script runs. Vendor admin JS that reads it no longer posts an empty key.
- Save no longer fails silently when the only invalid field sits in a collapsed section. The validator now opens the collapsed sections around the first error before it focuses the field.
- Save no longer fails silently when the only invalid field sits on an inactive tab. The validator now checks fields on inactive tabs, switches to the first tab with an error, focuses the field, and shows an error count on each tab that holds one.
- The sidebar footer no longer repeats the "What Nebula Pro adds" link (the System menu entry stays), and its version line reads the installed package version instead of a fixed "Nebula v1.0".
- UI Bridge is optional: `nebula/admin` no longer requires `nebula/module-ui-bridge` and only suggests it, so Admin installs from public sources alone. An install that uses the bridge must now require `nebula/module-ui-bridge` itself, or the next `composer update` removes it.
- The ShopInfo popover in the admin footer shows how sessions are stored (Files, Redis, Database or the handler name) and warns in production mode when sessions sit in files.
- The Validate VAT Number button under Stores > Configuration > General > Store Information works again. It posts to the same controller with fetch instead of Prototype, and no longer logs a dead require.
- The Validate VAT Number button shows again for an EU merchant country and its click reaches the controller. The config fieldset dropped Alpine `@` attributes from vendor rendered fields, which left every such control without its handlers.
- `nebula:lint` checks a component definition that overrides one from an earlier module (for example a template only stub) as the merged definition the registry loads, so it no longer reports the keys the stub inherits as missing.

## [1.3.0] - 2026-10-15

- PDF support in the media library: pickers can list and upload PDFs next to images, and image pickers still show only images. See the Media changelog.
- Per row conditions for grid row actions, so an action can show only on the rows it applies to, and grid toolbar buttons now honour their ACL resource.
- Product labels: a fixed tone palette replaces free colours, label positions are extensible through di.xml, and labels appear on the cart, mini cart and checkout. See the module changelog.
- Selection modals: a browse mode, and the product, category, CMS block and CMS page choosers load their rows when the modal opens.
- The dashboard greeting and header date follow the store timezone and the admin locale.
- Cache flush buttons are gated on their core ACL resources, and customer attributes hidden in the admin show read only.

## [1.2.0] - 2026-10-13

- Product labels: the new `nebula/module-product-label` module draws text and image labels over the product image on listings and on the product page. See the module changelog.

## [1.1.0] - 2026-10-07

- Merchandiser: page and filter a category's products in SQL, move a product to a position on another page, add card badges through the `CardBadgePool` DI pool and let another module give a store view its own product order through `Api\V1\StoreOrderInterface`. See the module changelog.

## [1.0.0] - Initial release

Initial release of `nebula/admin`.

- A modern admin theme built with Tailwind CSS and Alpine.js.
- The Nebula backend theme and 26 modules in one Composer metapackage.
- Catalog, customer, sales, content and system administration with responsive grids and forms.
- Nineteen skins, light and dark modes, and compiled CSS and JavaScript assets.
- UI Bridge integration for compatible Magento admin components.
- Composer installation for Magento Open Source and MageOS.
- PHP 8.3, 8.4 and 8.5 support.
- Licensed under OSL-3.0 and AFL-3.0.
