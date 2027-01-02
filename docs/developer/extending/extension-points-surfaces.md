---
title: "Extension points: chrome and surfaces"
description: "Menus, dashboard cards, widgets, media, merchandising and email template seams."
template: reference
edition: free
related:
  - /admin/developer/extending/extension-points/
  - /admin/developer/extending/extension-points-theme-events/
  - /admin/developer/theming/admin-layout/
---

The seams that change the admin chrome and the surfaces around grids and forms.

## At a glance

<div class="cards">
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#snippet-view-models">Snippet view models</a></h3>
<p class="card-body">Register a view model for snippets.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#menu-badges">Menu badges</a></h3>
<p class="card-body">Badges keyed by menu resource.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#menu-data">Menu data</a></h3>
<p class="card-body">The array shape behind the sidebar.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#dashboard-action-cards">Dashboard action cards</a></h3>
<p class="card-body">Add cards to the dashboard.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#morning-brief-blocks">Morning Brief blocks</a></h3>
<p class="card-body">Add a block to the dashboard's Today tab.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#dashboard-figures">Dashboard figures</a></h3>
<p class="card-body">Sales, bestseller and customer figures for your own card.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#dashboard-widgets">Dashboard widgets</a></h3>
<p class="card-body">Add, place or remove the widgets of the Dashboard tab.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#menu-icons">Menu icons</a></h3>
<p class="card-body">Override or add menu icons.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#the-customer-grid">The customer grid</a></h3>
<p class="card-body">Extend the customer grid provider.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#widget-choosers">Widget choosers</a></h3>
<p class="card-body">Chooser modal or inline editor.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#widget-container-fallback">Widget container fallback</a></h3>
<p class="card-body">Containers for widget types.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#insert-variable-and-insert-widget">Insert Variable and Insert Widget</a></h3>
<p class="card-body">The two insert routes.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#media">Media</a></h3>
<p class="card-body">Four pools on the media surface.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#product-picture-actions">Product picture actions</a></h3>
<p class="card-body">Add a button to each picture on the product form.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#category-merchandising-strategies">Category merchandising strategies</a></h3>
<p class="card-body">Add a merchandising strategy.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#email-template-deletion">Email template deletion</a></h3>
<p class="card-body">Hook into template deletion.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#email-template-variables">Email template variables</a></h3>
<p class="card-body">Add template variables.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
</div>

<section class="panel">

## Snippet view models

**What it is.** The ViewModel a snippet's template receives as `view_model`.

**Contract.** `Nebula\Component\Model\SnippetViewModelRegistry`, keyed by snippet id.

```xml
<type name="Nebula\Component\Model\SnippetViewModelRegistry">
    <arguments>
        <argument name="viewModels" xsi:type="array">
            <item name="acme_blog_stats" xsi:type="string">Acme\Blog\ViewModel\Stats</item>
        </argument>
    </arguments>
</type>
```

Adapted from `Nebula/backendRoles/etc/di.xml` (`role_template_picker`). Registering the same
key from a later module replaces the binding, which is how a Pro package takes a tab over from
the free one.

**Status.** Wired and used in-tree, around forty bindings across `NebulaTheme`, `NebulaRoles`,
`NebulaStore`, `NebulaUser`, `NebulaLandingPage`, `NebulaMerchandiser` and `NebulaPasskey`.

*Source: `Nebula/backendRoles/etc/di.xml`, `Nebula/backendMerchandiser/etc/di.xml`, `Nebula/Passkey/etc/di.xml`.*

</section>

<section class="panel">

## Menu badges

**What it is.** The live count badge next to a sidebar menu item.

**Contract.** `Nebula\Core\Api\V1\MenuBadgeProviderInterface`, `getBadges(): array`,
keyed by menu resource id. Bound on the `badgeProviders` argument of `Nebula\Core\Block\Menu`.

```xml
<type name="Nebula\Core\Block\Menu">
    <arguments>
        <argument name="badgeProviders" xsi:type="array">
            <item name="draft_posts" xsi:type="object">Acme\Blog\Model\MenuBadge\DraftPostsBadge</item>
        </argument>
    </arguments>
</type>
```

**Status.** Wired and used in-tree, `NebulaTheme` registers `pending_reviews`.

</section>

<section class="panel">

## Sidebar cache key

**What it is.** The admin sidebar is cached for 86400 seconds. The stock key covers the active item, user and locale, and Nebula adds pinned items, menu position and the resolved active URL. A module whose sidebar output depends on anything else (a count, a per user state) adds a part to the key, so the entry changes when that value does.

**Contract.** `Nebula\Core\Api\V1\MenuCacheKeyPartProviderInterface`, `getCacheKeyPart(): string`. Bound on the `cacheKeyProviders` argument of `Nebula\Core\Block\Menu`. The part is appended as `<argument name>:<part>`, in argument name order. An empty string adds nothing. The provider runs on every sidebar render, so read from memory and return the same string for the same state. The lifetime stays 86400, a provider only makes the entry change sooner.

```xml
<type name="Nebula\Core\Block\Menu">
    <arguments>
        <argument name="cacheKeyProviders" xsi:type="array">
            <item name="draft_posts" xsi:type="object">Acme\Blog\Model\Menu\DraftPostsKeyPart</item>
        </argument>
    </arguments>
</type>
```

Use this instead of an `afterGetCacheKeyInfo` plugin, which costs a plugin interceptor on every request. A di.xml change needs `cache:clean compiled_config`.

**Status.** Wired, no in-tree provider yet.

</section>

<section class="panel">

## Store views in the menu

**What it is.** The "Store Views" section at the end of the admin menu: every active store view, grouped by website, each opening its storefront in a new tab. It is hidden when a shop has one active store view.

**Contract.** The block `nebula.menu.store_views`, alias `store_views`, a child of `menu`. Remove it by layout:

```xml
<referenceBlock name="nebula.menu.store_views" remove="true"/>
```

A menu template of your own prints it with `$block->getChildHtml('store_views')`. To limit or reorder the links, add an after plugin on both `getGroups()` and `getStateKey()` of `Nebula\Core\Model\Menu\StoreViewLinks`. The second is part of the menu cache key.

**Status.** Wired and used in-tree.

</section>

<section class="panel">

## Menu data

**What it is.** The array `Nebula\Core\Block\Menu::getNebulaMenuData()` hands to the menu templates. It is public so an after plugin can remap the tree, for example regroup entries or move nodes it does not know under a "More" entry.

**Contract.** The shape below is stable under the `Api\V1` policy above. A change to a key, a type, the nesting or whether a key is optional is a breaking change. A repository test pins it.

Top level, every key always present:

| Key | Type | Meaning |
| --- | --- | --- |
| `items` | `list<node>` | The menu tree the current admin may see. |
| `activeParents` | `list<string>` | Ids of the active item's ancestors, plus the active item itself when it has children. |
| `activeId` | `string` | Id of the active item, empty when none matched. |
| `pinnedItems` | `list<node>` | Leaf nodes copied from `items`, in pin order. |
| `pinnedIds` | `list<string>` | Ids of the current user's pinned items. |
| `pinUrl` | `string` | Endpoint that toggles a pin. |

A `node`, every key always present:

| Key | Type | Meaning |
| --- | --- | --- |
| `id` | `string` | Menu item id, such as `Magento_Sales::sales`. |
| `title` | `string` | Translated title. |
| `url` | `string` | Link target. |
| `hasChildren` | `bool` | True for a section. |
| `isActive` | `bool` | True for the active item. |
| `isActiveParent` | `bool` | True when the node is in `activeParents`. |
| `badge` | `int\|null` | Count from a badge provider, `null` when there is none. |
| `children` | `list<node>` | Child nodes, an empty list for a leaf. Nests to any depth. |

One optional key exists: `pinnable` (`bool`, see Menu pin opt out below). Absent means `true`.

A section whose children are all filtered away (by ACL, `dependsOnConfig` or `dependsOnModule`) is dropped before this array is built, so a plugin never receives a section with an empty `children`. `pinnable` is the only optional key. A plugin that adds a key of its own to a node must not rely on any other module keeping it. A plugin may reorder, regroup or drop nodes, but each node it returns must keep every key above (other than `pinnable`) with its type, because the templates read them without checks.

*Source: `src/module-nebula/Block/Menu.php`, `src/module-nebula/Test/Unit/Block/MenuDataShapeTest.php`.*

## Menu pin opt out

**What it is.** A sidebar menu leaf renders a pin button named "Pin <item>" (or "Unpin <item>" once pinned). A node can opt out of the button.

**Contract.** The optional boolean key `pinnable` on a node of `Nebula\Core\Block\Menu::getNebulaMenuData()['items']`. An absent key means `true`. Set `'pinnable' => false` from an after plugin on `getNebulaMenuData()`, for entries that make no sense pinned (a store scope switch, for example). The key is additive: no existing key changes type, nesting or optionality, and the Menu data section above lists it as the one optional key.

**Status.** Read by `menu.phtml` for leaves. The accessible names are translatable (`Pin %1`, `Unpin %1`).

*Source: `src/theme-adminhtml-nebula/Magento_Backend/templates/menu.phtml`.*

</section>

<section class="panel">

## Menu position

**What it is.** Where the admin menu renders for the current request: the body class, the layout
handle, the page layout swap and the menu template all follow one answer.

**Contract.** `Nebula\Core\Api\V1\MenuPositionResolverInterface`, `getPosition(): string`. The default
implementation returns the `nebula/theme/menu_position` setting (`sidebar` when unset). Bind a
preference to answer per user or role. A position beyond `sidebar`, `top` and `magento` needs a
layout handle `nebula_menu_<position>` and a template on the `positionTemplates` argument of
`Nebula\Core\Block\Menu`, otherwise the sidebar template renders.

```xml
<preference for="Nebula\Core\Api\V1\MenuPositionResolverInterface" type="Acme\Menu\Model\RoleMenuPositionResolver"/>
<type name="Nebula\Core\Block\Menu">
    <arguments>
        <argument name="positionTemplates" xsi:type="array">
            <item name="rail" xsi:type="string">Acme_Menu::menu_rail.phtml</item>
        </argument>
    </arguments>
</type>
```

The menu cache key already folds in the resolved position, so users with different positions do
not share a cached menu.

**Status.** Wired and used in-tree, the default implementation reads the configuration.

</section>

<section class="panel">

## Dashboard action cards

**What it is.** A "needs attention" card on the Nebula dashboard, an actionable count with a
link.

**Contract.** `Nebula\Core\Api\V1\DashboardActionProviderInterface`, `getActions(): array`.
Bound on the `actionProviders` argument of `Nebula\Core\ViewModel\Dashboard`.

```xml
<type name="Nebula\Core\ViewModel\Dashboard">
    <arguments>
        <argument name="actionProviders" xsi:type="array">
            <item name="draft_posts" xsi:type="object">Acme\Blog\Model\DashboardAction\DraftPostsAction</item>
        </argument>
    </arguments>
</type>
```

**Rights.** The dashboard does not check rights, it shows every card to every admin who may open
it. A provider checks its own right with `Magento\Framework\AuthorizationInterface` and returns
`[]` before it counts anything. Ask for the resource that guards the linked page.

```php
public function getActions(): array
{
    if (!$this->authorization->isAllowed('Acme_Blog::posts')) {
        return [];
    }
    // count and return the card
}
```

**Status.** Wired and used in-tree, `NebulaTheme` registers `pending_reviews`.

*Source: `Nebula/backendTheme/etc/adminhtml/di.xml`, `Nebula/backend/Api/V1/MenuBadgeProviderInterface.php`, `Nebula/backend/Api/V1/DashboardActionProviderInterface.php`.*

</section>

<section class="panel">

## Morning Brief blocks

**What it is.** A block on the Today tab of the dashboard (the Morning Brief): a title and a
few rows, each a figure with an optional detail line, status chip, link and one action.
Blocks the admin's role cannot read are never queried, and a block with no rows is left out.

**Contract.** `Nebula\Core\Api\V1\BriefBlockProviderInterface`: `getId()`, `getTitle()`,
`getAclResource()` (null means any admin), `getSortOrder()` and `getRows(BriefScopeInterface $scope)`.
The scope gives the store view ids and the period (7 or 30 days) with its comparison period,
as UTC boundaries already taken from the admin's timezone. Bind providers on the `providers`
argument of `Nebula\Core\Model\Brief\BlockPool`, keyed by block id. Use a `\Proxy` so the
provider is only built when the tab renders.

```xml
<type name="Nebula\Core\Model\Brief\BlockPool">
    <arguments>
        <argument name="providers" xsi:type="array">
            <item name="draft_posts" xsi:type="object">Acme\Blog\Model\Brief\DraftPostsProvider\Proxy</item>
        </argument>
    </arguments>
</type>
```

A provider that throws is logged and skipped, so one failing source does not take the tab
down. The tab caches its output for five minutes per admin session.

**Trends.** A row may carry `trend`, a list of numbers with one value per day of the period,
oldest first. The tab draws it as a small bar chart beside the row when it has two or more
values and one above 0. `Nebula\Core\Model\Brief\DailySeries` cuts days on the store's clock:
group your query on `dayExpression('created_at', $scope)` and pass the result to `fill()`.

**Role presets.** A preset decides which blocks show and in what order; ACL still decides
which blocks an admin may see at all. `Nebula\Core\Model\Brief\PresetPool` takes them on its
`presets` argument, keyed by preset id: a `label`, `positions` (block id to a number on the
same scale as `getSortOrder()`) and `hidden` (block ids left out). The headline counts as a
block with id `headline` and needs `Magento_Sales::sales_order`. A block a preset neither places nor hides keeps its own sort order
and shows, so a new block appears in every preset until one hides it. To place yours in a
preset `Nebula_Theme` declares (your module sequenced after `Nebula_Theme`, so the arrays merge):

```xml
<type name="Nebula\Core\Model\Brief\PresetPool">
    <arguments>
        <argument name="presets" xsi:type="array">
            <item name="content" xsi:type="array">
                <item name="positions" xsi:type="array">
                    <item name="draft_posts" xsi:type="number">25</item>
                </item>
            </item>
        </argument>
    </arguments>
</type>
```

Each admin reads one preset. Without a choice of their own it is the best fit for their ACL:
the preset with the largest share of its blocks they may see, then the most blocks, then
declared order, so a full admin gets the first one. When two or more presets would show
them something, a switch on the tab lets them pick, and the pick is kept in their user extra
data under `nebulaBriefPreset`.

**Status.** Wired and used in-tree. `Nebula_Theme` registers `orders`, `bestsellers`,
`low_stock`, `refunds`, `reviews`, `failed_search`, `customers`, `up_next` and
`store_health`, and the presets `merchant`, `operations`, `sales`, `content`, `analytics`
and `technical`. The tab is the layout block `nebula.morning.brief`, a child of `dashboard`.

*Source: `src/module-nebula/Api/V1/BriefBlockProviderInterface.php`, `src/module-nebula/Model/Brief/BlockPool.php`, `src/module-nebula/Model/Brief/DailySeries.php`, `src/module-nebula/Model/Brief/PresetPool.php`, `src/module-nebula-theme/etc/adminhtml/di.xml`.*

</section>

<section class="panel">

## Dashboard figures

**What it is.** Six data providers with the common shop figures, for a module that draws its own
dashboard card or widget. They return arrays and render nothing. The stock dashboard uses them for
its own [widgets](#dashboard-widgets).

| Class in `Nebula\Theme\Model\Dashboard` | `getData()` arguments | Returns |
|---|---|---|
| `KpiCardsProvider` | `$metric`, `$periodDays`, `$storeIds` | `sales_cards` (lifetime sales, average order) for the metric `sales`, or `totals_cards` (revenue, tax, shipping, quantity) for `totals` |
| `SalesOverviewProvider` | `$periodDays`, `$storeIds` | `summary` with revenue, orders and average order value, the same for the period before and the change. `trend` and `previous_trend` with one row per day |
| `BestsellersStatsProvider` | `$limit`, `$periodDays`, `$storeIds` | `summary` and `rows`, ranked on quantity sold |
| `NewCustomersProvider` | `$periodDays`, `$storeIds` | `value`, `label`, `delta_pct` (null when the period before had none), `footnote`, `customers`, `previous_customers`, `trend` and `previous_trend` |
| `ReturningCustomersProvider` | `$periodDays`, `$storeIds` | `summary` with the share of orders from buyers who ordered before (`rate_pct`, null without orders), the same for the period before and the difference in points. `trend` and `previous_trend` |
| `SalesByStoreProvider` | `$periodDays`, `$storeIds` | `total_revenue` and `rows` with revenue, orders and share per store view, highest first |

`$storeIds` is a store view id, a list of ids, or null for every store view. For a website or a store,
pass the ids of its store views.

Inject the provider you need:

```php
use Nebula\Theme\Model\Dashboard\SalesOverviewProvider;

public function __construct(private readonly SalesOverviewProvider $salesOverview)
{
}

public function getFigures(): array
{
    return $this->salesOverview->getData(30, 2);
}
```

**Rules they share.** The classes in `Nebula\Theme\Model\Dashboard\Service` hold these, and you
can inject them in a provider of your own, so its figures match.

- `PeriodResolver`: the last N days are whole days and include today. The clock is that of the
  selected store views when they share a timezone, otherwise that of the default configuration. The
  period before stops at the same time of day, so a running day is compared with the same part of a
  day. The Today tab ends its period yesterday, so the two can differ.
- `StoreScope`: null, an empty string and 0 mean every store view. An empty list matches nothing. An
  id that is not a store view throws `NoSuchEntityException`.
- `OrderStatePolicy`: cancelled orders do not count. Bestsellers also leave out the cancelled part of
  an order row.
- `MoneyFormatter`: store views with the same base currency are shown in it. Every store view, or
  store views with different base currencies, are converted to the main currency at the rate stored
  on each order. An order without a rate counts in full when it is in the main currency or has no
  currency code, and as zero otherwise. Use `amountExpression()` in your own query to follow this
  rule.
- `DailyFigures`: runs one query, grouped by day, over a period and the period before it, and fills
  the days without rows.

**Returning customers.** An earlier order counts when it has the same customer account or the same
email address, so guests are included. It counts from any store view, also when you select one.

**Access and caching are yours.** The providers do not check ACL and do not cache. Check the
resource before you call one, and cache the result, for example with `Service\WidgetCache`. The database does the adding up, but on a very
large shop some figures still take seconds. With a million orders, returning customers took
about 1 second for 30 days and 2.4 seconds for 365 days, and bestsellers up to 6 seconds for 365 days.

*Source: `src/module-nebula-theme/Model/Dashboard/`.*

</section>

<section class="panel">

## Dashboard widgets

**What it is.** The blocks at the top of the Dashboard tab, which share one period and one store
selection. All of them sit in the layout container `nebula.dashboard.widgets`, a child of the
`dashboard` block, so removing `dashboard` removes them too.

| Layout name | Shows | ACL |
|---|---|---|
| `nebula.dashboard.scope` | The scope bar: the period, and Magento's store switcher | none |
| `nebula.dashboard.kpi` | Tiles for total sales, orders, average order value, new customers and returning customer rate, each with the change and a line per day (per week when the period is over 90 days) | `Magento_Sales::sales`, and `Magento_Customer::customer` for new customers |
| `nebula.dashboard.sales` | Total sales as a line, with the period before it as a second line that can be hidden, and the same figures in a table | `Magento_Sales::sales` |
| `nebula.dashboard.cards` | A container that puts its blocks side by side where there is room | none |
| `nebula.dashboard.products` | In `nebula.dashboard.cards`: the five products that sold the most pieces | `Magento_Sales::sales` |
| `nebula.dashboard.stores` | In `nebula.dashboard.cards`: total sales and share per store view. Not shown when the scope is one store view | `Magento_Sales::sales` |

An admin only sees the tiles their role allows, and no tiles block when it allows none. The Lifetime Sales
card above the widgets asks for `Magento_Sales::sales` too, which stock Magento does not. The theme's
layout moves the block `store_switcher` into the scope bar, and removes `dashboard.totals`,
`dashboard.diagrams`, `dashboard.diagrams.period` and `dashboard.chart.disabled`. The sales chart does not
read Magento's Enable Charts setting.

**Add a widget.** Put a block in the container from your own `adminhtml_dashboard_index.xml`:

```xml
<referenceContainer name="nebula.dashboard.widgets">
    <block name="acme.dashboard.returns" template="Acme_Returns::dashboard/returns.phtml"
           after="nebula.dashboard.kpi">
        <arguments>
            <argument name="view_model" xsi:type="object">Acme\Returns\ViewModel\DashboardReturns</argument>
        </arguments>
    </block>
</referenceContainer>
```

**Follow the scope.** Inject `Nebula\Theme\Model\Dashboard\Service\WidgetScope` and call
`forBlock($block)`. It returns a `Nebula\Theme\Api\V1\DashboardScopeInterface`: `getPeriodDays()`,
and `getStoreIds()`, which is null for every store view. `Service\WidgetCache` keeps the figures for
five minutes. Admins share the entry, so check the ACL before you read it and store figures only.

**Place a widget elsewhere.** The widgets work without the scope bar, on any admin page with the
Nebula theme. Two layout arguments, each optional, win over the page's scope:

```xml
<block name="acme.home.kpi" template="Nebula_Theme::dashboard/kpi.phtml">
    <arguments>
        <argument name="view_model" xsi:type="object">Nebula\Theme\ViewModel\Dashboard\KpiTiles</argument>
        <argument name="period_days" xsi:type="number">7</argument>
        <argument name="store_ids" xsi:type="array">
            <item name="main" xsi:type="number">1</item>
        </argument>
    </arguments>
</block>
```

**Take the scope from somewhere else.** By default the scope comes from the page URL:
`dashboard_period` (7, 30, 90 or 365, otherwise 30) and the `store`, `website` or `group` of
Magento's store switcher. To read it from the admin session, for example, bind your own class with a
`preference` for `DashboardScopeInterface` in `etc/adminhtml/di.xml`.

*Source: `src/module-nebula-theme/view/adminhtml/layout/adminhtml_dashboard_index.xml`, `src/module-nebula-theme/Api/V1/DashboardScopeInterface.php`, `src/module-nebula-theme/ViewModel/Dashboard/`.*

</section>

<section class="panel">

## Menu icons

**What it is.** The icon rendered beside every sidebar menu item, keyed by menu resource id.

**Contract.** `Nebula\Core\Model\Menu\MenuIconRegistry`. Two arguments matter: `icons` adds
or overrides an icon, `renderers` adds a whole icon *type*
(`Nebula\Core\Api\V1\MenuIconRendererInterface`). `fontawesome` and `image` ship.

```xml
<type name="Nebula\Core\Model\Menu\MenuIconRegistry">
    <arguments>
        <argument name="icons" xsi:type="array">
            <item name="Acme_Blog::posts" xsi:type="array">
                <item name="class" xsi:type="string">fa-solid fa-rocket</item>
            </item>
            <item name="Acme_Blog::brand" xsi:type="array">
                <item name="type" xsi:type="string">image</item>
                <item name="src"  xsi:type="string">Acme_Blog::images/logo.svg</item>
                <item name="alt"  xsi:type="string">Acme</item>
            </item>
        </argument>
        <argument name="renderers" xsi:type="array">
            <item name="inline-svg" xsi:type="object">Acme\Blog\Model\Menu\InlineSvgRenderer</item>
        </argument>
    </arguments>
</type>
```

No JS rebuild and no template edit, picked up on the next request after `cache:clean config`.
Unmapped items fall back to `fa-solid fa-circle-dot`.

**Status.** Wired and used in-tree, the whole stock menu is iconified this way.

*Source: `Nebula/backend/etc/adminhtml/di.xml`.*

</section>

<section class="panel">

## The customer grid

**What it is.** Adding a **filterable** column to the admin customer grid.

**Contract.** `Nebula\Theme\Api\V1\CustomerGridExtensionInterface`, three methods, all
required. `Collection` is `Magento\Customer\Model\ResourceModel\Customer\Collection`.

| Method | When it runs |
|---|---|
| `extend(Collection $collection): void` | Once per grid load, after the shipped joins and before any filter or sort, so an alias added here is available to both. |
| `handlesFilter(string $field): bool` | Per filter field, extensions in binding order. The first to claim a field wins. |
| `applyFilter(Collection $collection, string $field, mixed $value): void` | Only for a field this extension claimed. Everything unclaimed falls through to `addAttributeToFilter`. |

An extension that contributes a display-only column still has to implement the last two,
returning `false` and doing nothing. Omitting them is a PHP fatal the moment the class loads,
which on a Magento install usually surfaces as `setup:di:compile` failing.

Bound on the `extensions` argument of
`Nebula\Theme\Model\DataProvider\CustomerGridProvider`.

```xml
<type name="Nebula\Theme\Model\DataProvider\CustomerGridProvider">
    <arguments>
        <argument name="extensions" xsi:type="array">
            <item name="acme_loyalty" xsi:type="object">Acme\Loyalty\Model\Grid\LoyaltyColumns</item>
        </argument>
    </arguments>
</type>
```

The seam exists because the provider builds its collection from customer *attributes*, which is
a closed door to anything that is not one. Filtering has to happen in the query, so it has to
happen inside the provider, the alternatives are replacing the provider by DI preference
(breaking the next package that does the same), post-processing the rows (losing filtering and
pagination), or copying it.

`extend()` runs on every load of the customer grid, including the ones nobody filtered.
**Joining a table is fine; a query per row is not.**

:::note[It is named for one grid on purpose]
There is no generic "extend any Nebula grid" contract yet. One can be lifted out of this
when a second grid asks for it, and will be better for having two cases to answer to.
:::

**Status.** Wired and used in-tree, the passkey package adds two security columns through it.

*Source: `Nebula/backendTheme/Api/V1/CustomerGridExtensionInterface.php`, `Nebula/Passkey/etc/di.xml`.*

</section>

<section class="panel">

## The product grid filter

**What it is.** Owning a filter on the admin product grid, for a condition the product row does not carry, such as stock status for every product type.

**Contract.** `Nebula\Theme\Api\V1\ProductGridFilterInterface`, two methods, both required. `Collection` is `Magento\Catalog\Model\ResourceModel\Product\Collection`.

| Method | When it runs |
|---|---|
| `handlesFilter(string $field): bool` | Per request filter field, handlers in binding order, before the provider's own handling. The field is the key as sent, so a range arrives as `<column>_from` and `<column>_to`. The first handler to claim a field wins. |
| `applyFilter(Collection $collection, string $field, mixed $value): void` | Only for a claimed field and a non empty value. Everything unclaimed keeps the existing attribute and field filters. |

The column still has to be declared in the grid definition (see the grid overlays), because the provider only reads filters for declared columns. A handler cannot filter on a field the grid does not declare.

Bound on the `filterHandlers` argument of `Nebula\Theme\Model\DataProvider\ProductProvider`.

```xml
<type name="Nebula\Theme\Model\DataProvider\ProductProvider">
    <arguments>
        <argument name="filterHandlers" xsi:type="array">
            <item name="acme_stock_status" xsi:type="object">Acme\Stock\Model\Grid\StockStatusFilter</item>
        </argument>
    </arguments>
</type>
```

A field handler beats a collection event here because it is tied to one field name: two modules cannot change each other's filters by accident, and the handler only runs for a filter the request carries. A badge that counts "out of stock" can reuse the same handler on its own collection, so the count equals the grid rows by construction.

With no handler bound the product grid behaves as before.

**Status.** Wired, no in-tree handler.

*Source: `Nebula/backendTheme/Api/V1/ProductGridFilterInterface.php`, `Nebula/backendTheme/Model/DataProvider/ProductProvider.php`.*

</section>

<section class="panel">

## The internal customer note

**What it is.** Reading and writing the internal note staff keep on a customer, for example to show it in a panel of your own.

**Contract.** `Nebula\Theme\Api\V1\CustomerNoteManagerInterface`, two methods.

| Method | What it does |
|---|---|
| `get(int $customerId): string` | The note as plain text, or an empty string when there is none. |
| `save(int $customerId, string $note): void` | Replaces the note. An empty note removes it. Throws `NoSuchEntityException` for an unknown customer and `LocalizedException` above `MAX_LENGTH` (2000) characters. |

Inject it in an admin controller, block or view model:

```php
if ($this->authorization->isAllowed(CustomerNoteManagerInterface::ACL_RESOURCE)) {
    $note = $this->customerNoteManager->get($customerId);
}
```

- **Check the permission yourself.** The service does not, so ask for `ACL_RESOURCE` before you show or save a note.
- **Escape it on output.** It is stored as typed, for example with `$escaper->escapeHtml($note)`.
- **It exists in the admin area only.** The interface has no binding in the storefront, REST, GraphQL, cron or command line areas, so a class that asks for it there cannot be built. Do not add one, and do not copy the note onto the customer object, an email or an order comment.

**Status.** Wired and used in-tree, by the Internal Note panel on the customer form.

*Source: `Nebula/backendTheme/Api/V1/CustomerNoteManagerInterface.php`, `Nebula/backendTheme/etc/adminhtml/di.xml`.*

</section>

<section class="panel">

## Widget choosers

**What it is.** The **Pick…** button beside a widget parameter in the widget instance wizard, and
the modal or inline editor behind it.

![The CMS page chooser modal open over the widget instance wizard](../images/extending/widget-chooser-modal.png)

Nebula does not render Magento's `widget.xml` chooser block.
`Nebula\Theme\ViewModel\Widget\ParameterTranslator` sees a parameter declared with
`xsi:type="block"`, reads that block's class name, and maps it to a Nebula chooser alias through
`WidgetChooserRegistry::aliasForHelperBlock()`, falling back to the alias `generic` when nothing
matches. A third-party widget whose `widget.xml` declares a chooser block needs a registry
binding, or the wizard renders a disabled placeholder instead of a button.

**Contract.** `Nebula\Theme\Api\V1\WidgetChooserViewModelInterface`, which extends
`Magento\Framework\View\Element\Block\ArgumentInterface`:

- `search(string $query, int $page, int $pageSize): array` returning
  `['total' => int, 'rows' => list<array>]`, which populates the chooser's row list;
- `getByValue(string $value): ?array`, which the wizard calls on edit to turn a stored value back
  into a readable label, trying `title`, `label` and `name` and appending `identifier` or `sku`.

The format of a row's `value` is owned by the implementation, whether that is a bare id or a
`category/<id>` path, and it is what `getByValue()` is handed back.

**Binding.** The `choosers` argument on
`Nebula\Theme\Model\Registry\WidgetChooserRegistry`, keyed by alias, in your own module's
`etc/adminhtml/di.xml`:

```xml
<type name="Nebula\Theme\Model\Registry\WidgetChooserRegistry">
    <arguments>
        <argument name="choosers" xsi:type="array">
            <item name="acme_post" xsi:type="array">
                <item name="helper_block" xsi:type="string">Acme\Blog\Block\Adminhtml\Post\Widget\Chooser</item>
                <item name="template" xsi:type="string">Acme_Blog::widget/chooser/post.phtml</item>
                <item name="view_model" xsi:type="string">Acme\Blog\ViewModel\WidgetChooser\Post</item>
                <item name="mode" xsi:type="string">modal</item>
            </item>
        </argument>
    </arguments>
</type>
```

`template` and `view_model` are required. `helper_block` is the legacy chooser block FQCN that
identifies this chooser type in a `widget.xml` parameter, and it is omitted only for an alias
matched some other way, as the shipped `conditions` alias is. `mode` is `modal` by default.

View models resolve lazily through Magento's `TMap`, which enforces
`WidgetChooserViewModelInterface` at lookup time, so a mis-registered `view_model` fails loudly
with a typed exception rather than rendering the wrong thing.

**The JavaScript contract for `mode: "modal"`.** The wizard's **Pick…** button renders only when
the alias is in `availableChoosers`, which the block fills from `WidgetChooserRegistry::aliases()`.
Registering in `di.xml` is all it takes to appear. From there:

1. The button dispatches a window event named `open-chooser-` plus the alias with its first
   underscore replaced by a dash, so `cms_page` becomes `open-chooser-cms-page`, carrying
   `detail: {fieldName}`. Only the first underscore is rewritten, so an alias with two of them
   produces an event name a dashed listener never matches. Keep an alias to one underscore.
2. Your template listens with
   `@open-chooser-<alias>.window="open = true; fieldName = $event.detail.fieldName"`.
3. On selection it dispatches `chooser:selected` with `detail: {fieldName, value, label}`.
4. The wizard root listens on the window with
   `@chooser:selected.window="handleChooserSelected($event.detail)"`, writes `value` into the
   parameter and `label` into the displayed text.

A `fieldName` prefixed `pg:<rowIndex>:<page|entities>` addresses a page-group row rather than a
parameter. Reuse that convention rather than inventing another.

`mode: "inline"` renders your template inside the parameter row with `field` and `state` in
Alpine scope and uses no events at all. The shipped `conditions` rule editor is the in-tree
example.

**Status.** Wired and used in-tree. `cms_block`, `cms_page`, `catalog_category` and
`catalog_product` ship as modal choosers, and `conditions` as an inline one.

*Source: `Nebula/backendTheme/Api/V1/WidgetChooserViewModelInterface.php`, `Nebula/backendTheme/Model/Registry/WidgetChooserRegistry.php`, `Nebula/backendTheme/etc/adminhtml/di.xml`.*

</section>

<section class="panel">

## Widget container fallback

**What it is.** The Container dropdown in the Layout Updates section of a widget instance. A
widget type whose `widget.xml` declares a `<containers>` block offers exactly those containers.
One that declares none falls back to a curated storefront list.

**Contract.** The `containers` argument on
`Nebula\Theme\Model\Registry\WidgetContainerFallbackRegistry`, read by
`Nebula\Theme\ViewModel\Widget\ContainerCatalog`. Declare it in `etc/adminhtml/di.xml`,
the same scope this package declares its own items in, for the merge reason described under
[Media](#media) below.

```xml
<!-- etc/adminhtml/di.xml -->
<type name="Nebula\Theme\Model\Registry\WidgetContainerFallbackRegistry">
    <arguments>
        <argument name="containers" xsi:type="array">
            <item name="homepage.feature.row" xsi:type="string">homepage.feature.row</item>
            <item name="category.feature.row" xsi:type="string">category.feature.row</item>
        </argument>
    </arguments>
</type>
```

The item **values**, not the item names, are the container references shown in the dropdown. The
registry drops non-strings, empty strings and duplicates.

**Status.** Wired and used in-tree. `NebulaTheme` seeds twelve: `content`, `content.top`,
`content.bottom`, `sidebar.main`, `sidebar.additional`, `header.panel`, `header.container`,
`footer`, `footer-container`, `page.bottom`, `before.body.end` and `after.body.start`.

*Source: `Nebula/backendTheme/etc/adminhtml/di.xml`, `Nebula/backendTheme/Model/Registry/WidgetContainerFallbackRegistry.php`, `Nebula/backendTheme/ViewModel/Widget/ContainerCatalog.php`.*

</section>

<section class="panel">

## Insert Variable and Insert Widget

**What it is.** The two dialogs the rich-text and email editors open from their toolbars. A
module adding a widget type does not call these routes. It declares the type in `widget.xml` as
usual, and the type then travels the three widget routes in order.

Four admin routes under the `nebuladirective` front name, all gated on
`Magento_Variable::variable`:

| Route | Method | Parameters | Returns |
|---|---|---|---|
| `nebuladirective/variable/index` | GET | none | Every store variable, for the Insert Variable list. |
| `nebuladirective/widget/types` | GET | none | Every widget type declared in `widget.xml` on the install, unfiltered, as `{code, name, description, placeholderUrl}`. |
| `nebuladirective/widget/params` | GET | `type` required, `current_values` an optional JSON object | That type's parameter form, pre-filled from `current_values` when a directive is being edited. |
| `nebuladirective/widget/build` | POST | `widget_type`, `parameters[]` | The `{{widget …}}` directive text the editor inserts at the cursor. |

An empty `type` raises "Widget type is required." A `current_values` that does not decode is
ignored in silence. All four return `{"success": true, "data": …}` through
`Controller/Adminhtml/AbstractJson.php`, with a `LocalizedException` becoming HTTP 400 and
anything else becoming a logged HTTP 500.

The editor learns the four from `Nebula\Directive\Block\Adminhtml\Assets`, which hands
them over as `variableUrl`, `widgetTypesUrl`, `widgetParamsUrl` and `widgetBuildUrl` alongside a
`formKey`.

*Source: `Nebula/backendDirective/etc/adminhtml/routes.xml`, `Nebula/backendDirective/Block/Adminhtml/Assets.php`, `Nebula/backendDirective/Controller/Adminhtml/AbstractJson.php`.*

</section>

<section class="panel">

## Media

Four pools, all on the media surface. **Declare your contribution in the same file this
package declares the pool's own items in**: `etc/adminhtml/di.xml` for the capability pool,
`etc/di.xml` for the thumbnail and usage pools. Magento merges DI files within a scope and then lets
the area scope override the global one argument by argument, it does not merge an array argument
*across* scopes, so declaring in the other scope discards the items already there.

Nothing in this package declares the path subscriber pool, so there are no items to discard
there. Use `etc/di.xml` for it anyway and keep every contributor in that one scope, because two
modules split across `etc/di.xml` and `etc/adminhtml/di.xml` would override rather than merge.

| Pool | Contract | What it adds | Status |
|---|---|---|---|
| `MediaCapabilityPool` | `Api\V1\MediaCapabilityInterface`, `getCode()`, `isAvailable()`, `getConfig()` | A capability the media page advertises to its Alpine component. | Used in-tree (`insert`) |
| `MediaThumbnailPool` | `Api\V1\MediaThumbnailProviderInterface` | A way to produce a thumbnail. Providers are asked in `sortOrder` order and the first non-null answer wins. | Used in-tree (`cache`, registered last so a better provider gets first refusal) |
| `Usage\MediaUsagePool` | `Api\V1\MediaUsageSourceInterface` | Where a media file can be referenced from. Every source is asked and the results merge. | Used in-tree (`core_content`) |
| `MediaPathSubscriberPool` | `Api\V1\MediaPathSubscriberInterface` | Notification that a media path moved or was deleted, so a module can update its own references. | Wired, no in-tree binding |

```xml
<!-- etc/di.xml -->
<type name="Nebula\Media\Model\Usage\MediaUsagePool">
    <arguments>
        <argument name="sources" xsi:type="array">
            <item name="acme_banners" xsi:type="object">Acme\Banners\Model\Media\BannerUsageSource</item>
        </argument>
    </arguments>
</type>
```

An empty usage pool is not permissive: it reports an **incomplete** answer, and every
destructive action refuses on incomplete.

### Path subscribers in full

`Nebula\Media\Model\MediaPathSubscriberPool` takes its items on a `subscribers` argument,
and they must be `xsi:type="object"`. The constructor rejects anything that is not a
`MediaPathSubscriberInterface` instance with a `LocalizedException` naming the item key, so a
string binding is not an option here. The pool then re-keys by each subscriber's own
`getCode()`, which makes the DI item name only a merge key.

```xml
<!-- etc/di.xml -->
<type name="Nebula\Media\Model\MediaPathSubscriberPool">
    <arguments>
        <argument name="subscribers" xsi:type="array">
            <item name="acme_focal_points" xsi:type="object">Acme\Images\Model\Media\FocalPointSubscriber</item>
        </argument>
    </arguments>
</type>
```

`Api\V1\MediaPathSubscriberInterface` declares five methods: `getCode(): string`,
`onMoved(array $moves)` where each entry is `['from' => …, 'to' => …]`,
`onDirectoryMoved(string $from, string $to)`, `onDeleted(array $paths)` and
`onDirectoryDeleted(string $path)`. Every path is media-relative with no leading slash, and
directories carry no trailing slash.

Two contract facts matter more than the signatures. Each callback fires **once per operation and
never once per file**, so a folder rename arrives as one prefix update rather than an enumeration
of everything beneath it. And the bytes move before subscribers run, so a subscriber that throws
is caught, logged with its code and the failing method, and the operation still reports the
success that actually happened. Your own rows are then stale with no replay path in this package,
and that log line is the only signal.

### The HTTP surface in front of the pools

A module embedding the picker in its own screen talks to the `nebulamedia` front name. Every
action below is gated on `Magento_Cms::media_gallery`.

| Route | Method | Parameters |
|---|---|---|
| `nebulamedia/gallery/index` | GET | None. This one is the media library screen, not a JSON endpoint. |
| `nebulamedia/browser/tree` | GET | None. Returns the folder tree. |
| `nebulamedia/browser/contents` | GET | `path`, the base64 path id. |
| `nebulamedia/browser/upload` | POST | `path`, plus the multipart file. |
| `nebulamedia/browser/createDirectory` | POST | `path`, `name` |
| `nebulamedia/browser/deleteDirectory` | POST | `path` |
| `nebulamedia/browser/renameDirectory` | POST | `path`, `name` |
| `nebulamedia/browser/deleteFile` | POST | `file`, `path` |
| `nebulamedia/browser/rename` | POST | `file`, `name`, `path` |
| `nebulamedia/browser/move` | POST | `files`, `target`, `path` |
| `nebulamedia/browser/saveAltText` | POST | `file`, `alt`. Returns the single file row. |
| `nebulamedia/browser/trash` | POST | `files`, `path` |
| `nebulamedia/browser/restore` | POST | `batch`, `path` |

The ten POST actions need the admin form key, which the block hands out as `formKey` alongside
the URLs and a `defaultPathId`. Every mutation that takes a `path` returns the rebuilt listing
for the slice the caller was on, read from `page`, `limit`, `search`, `sort` and `direction` on
each request. `tree` and `saveAltText` are the two that return something else.

Every browser response is the envelope `{"success": true, "data": …}`. A `LocalizedException`
becomes HTTP 400 with `{"success": false, "message": …}`, and anything else becomes HTTP 500 with
the message swallowed to "An unexpected media error occurred." and the detail logged.

:::note[Two routes ship with no URL emitted]
`Block\Adminhtml\Assets` hands the client ten URLs. `trash` and `restore` are not among them,
so a caller has to build those two routes itself.
:::

*Source: `Nebula/backendMedia/etc/di.xml`, `Nebula/backendMedia/etc/adminhtml/di.xml`, `Nebula/backendMedia/etc/adminhtml/routes.xml`, `Nebula/backendMedia/Block/Adminhtml/Assets.php`, `Nebula/backendMedia/Controller/Adminhtml/Browser/AbstractJson.php`, `Nebula/backendMedia/Api/V1/*.php`.*

</section>

<section class="panel">

## Product picture actions

**What it is.** A slot under the roles of each picture on the product form. It is empty in this package. Video rows do not show it.

**Contract.** Add a child block with the alias `gallery_image_actions` to the product form block. Use the `catalog_product_form` handle, so a new product gets it too.

```xml
<!-- view/adminhtml/layout/catalog_product_form.xml -->
<referenceBlock name="nebula.catalog_product_edit">
    <block class="Magento\Framework\View\Element\Template"
           name="acme.gallery_image_actions"
           as="gallery_image_actions"
           template="Acme_Images::gallery-image-actions.phtml"/>
</referenceBlock>
```

The markup is repeated for every picture, so give it no `id`. It sits inside the product form, so give each button `type="button"`, or a click saves the product. Two names are in scope for Alpine:

* `img`, the picture. `img.source_url` is the full size file, `img.url` is a thumbnail.
* `replaceImage(img, { file, url })`, which shows another picture on that row. Pass the `file` and `url` that Magento's `catalog/product_gallery/upload` answers, so the file is in the product tmp folder. That `file` ends in `.tmp`.

**What is saved.** A picture uploaded since the page was opened takes the new file. A saved picture keeps its `file` and `value_id`, and the new file is posted as `product[media_gallery][images][v<value_id>][replacement]`. Magento ignores that key. The module that calls `replaceImage()` must handle it when the product is saved, strip the `.tmp` suffix from the value, and check the path and the `value_id`, because a request can hold any value.

*Source: `Nebula/Theme/view/adminhtml/templates/eav/snippet/media_gallery.phtml`, `web/ts/components/catalog/media-gallery.ts`.*

</section>

<section class="panel">

## Category merchandising strategies

**What it is.** A way of ordering the products in a category.

**Contract.** `Nebula\Merchandiser\Api\V1\OrderStrategyInterface`, `getCode()`,
`getLabel()`, `order(array $productIds, int $categoryId, int $storeId): array`. An
implementation is a pure function of the ids it is given: it does not read or write the
category itself.

```xml
<type name="Nebula\Merchandiser\Model\Strategy\StrategyPool">
    <arguments>
        <argument name="strategies" xsi:type="array">
            <item name="best_sellers" xsi:type="object">Acme\Merch\Model\Strategy\BestSellersStrategy</item>
        </argument>
    </arguments>
</type>
```

**How Apply reaches it.** The merchandiser page is `nebula/merchandiser/index/id/<categoryId>`.
The **Order by** control POSTs `{category_id, operation: "strategy", strategy: "<code>"}` to
`nebula/merchandiser/bulk`, and **Renumber** POSTs `operation: "normalise"` to the same endpoint.
A registered strategy is therefore reached by its `getCode()` over that one route, and an unknown
operation raises `Unknown merchandising operation`. Neither operation adds or removes a product.

The screen's other four routes are `nebula/merchandiser/page`, which always returns `total`
beside `items`; `nebula/merchandiser/save`, which takes the position diff
`{category_id, moved, added, place, removed}` and is the only writer that deletes;
`nebula/merchandiser/search`; and `nebula/merchandiser/preferences`, which returns the effective
clamped preference set rather than what was posted.

**Status.** Wired and used in-tree, `manual` ships, and nothing here changes when a package
adds more.

*Source: `Nebula/backendMerchandiser/etc/di.xml`, `Nebula/backendMerchandiser/Api/V1/OrderStrategyInterface.php`, `Nebula/backendMerchandiser/Controller/Adminhtml/Merchandiser/Bulk.php`.*

</section>

<section class="panel">

## Email template deletion

**What it is.** A hook for a module that keeps its own rows keyed to an
`email_template.template_id`, so deleting the template cleans them up.

**Contract.** `Nebula\EmailTemplateEditor\Api\V1\TemplateDeleteCleanerInterface`,
`cleanForTemplate(int $templateId): void`. Bound on the `cleaners` argument of the delete
controller.

```xml
<type name="Nebula\EmailTemplateEditor\Controller\Adminhtml\Template\Delete">
    <arguments>
        <argument name="cleaners" xsi:type="array">
            <item name="acme_snapshots" xsi:type="object">Acme\Mail\Model\SnapshotCleaner</item>
        </argument>
    </arguments>
</type>
```

**Status.** Wired, no in-tree binding, the pool is empty here, and deletion is a plain delete.
The seam exists so this package need not know what another package stores.

*Source: `Nebula/backendEmailTemplateEditor/Api/V1/TemplateDeleteCleanerInterface.php`, `Nebula/backendEmailTemplateEditor/Controller/Adminhtml/Template/Delete.php`.*

</section>

<section class="panel">

## Email template variables

**What it is.** The variable palette offered in the email builder for a given template family.

**Contract.** The `builders` argument on
`Nebula\EmailTemplateEditor\Model\Vars\VarBuilderRegistry`, keyed by family.

```xml
<type name="Nebula\EmailTemplateEditor\Model\Vars\VarBuilderRegistry">
    <arguments>
        <argument name="builders" xsi:type="array">
            <item name="acme_subscription" xsi:type="object">Acme\Mail\Model\Vars\SubscriptionVarBuilder</item>
        </argument>
    </arguments>
</type>
```

**Status.** Wired and used in-tree, six builders ship (`order`, `invoice`, `shipment`,
`creditmemo`, `customer_account_new`, `customer_password_reset`).

*Source: `Nebula/backendEmailTemplateEditor/etc/di.xml`.*

</section>
