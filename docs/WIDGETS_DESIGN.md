# Nebula Widgets and Dashboards — Design

**Date:** 2026-04-28
**Status:** Approved for implementation planning
**Owner:** Siteation

## Goal

Let third-party Magento modules ship admin **widgets** (composable visual building blocks) and **dashboards** (named admin pages composed from widgets) into Nebula without requiring full DI compilation per widget. New widgets and new dashboards should be drop-in JSON + template + optional PHP data provider, registered through the existing Nebula registry/alias machinery.

The design accepts Magento's hard limits (a vendor module install needs `setup:upgrade`, a new PHP class with interceptors triggers `setup:di:compile`) and instead minimizes the *moving parts*: schema-driven JSON, one fixed data endpoint, alias-routed providers, no per-widget controllers or `webapi.xml` entries.

## Non-goals (v1)

- Drag-and-drop dashboard builder UI.
- Storage of dashboards in the database.
- Per-user dashboard customization.
- Pure-runtime widget loading (downloading widget code from a URL).
- Storefront / customer-facing widgets — this is admin-only. Page building is out of scope entirely; the free `Nebula_PageBuilder` module left the package (#260).

## Architecture

Two new modules, both depending on the existing `Nebula_Component` core:

- **`Nebula_Widget`** — the primitive. Owns the widget JSON schema, the single data endpoint, the widget renderer block, and the Alpine widget host bundle.
- **`Nebula_Dashboard`** — the composition. Owns the dashboard JSON schema, the dashboard route controller, the grid layout host, and admin menu auto-registration. Depends on `NebulaWidget` via `<sequence>`.

This split mirrors the existing `NebulaGrid` / `NebulaForm` separation: a primitive module shippable on its own, and a composition module that builds on it. A vendor that only wants to publish a chart widget pulls in `NebulaWidget` only. A vendor that wants to ship a turnkey dashboard pulls in both.

### Module responsibilities

`Nebula_Widget`:
- `Api/V1/WidgetRegistryInterface.php` — lookup widget definition by id.
- `Model/Registry/WidgetRegistry.php` — implementation; resolves through `NebulaComponent`'s definition resolver.
- `Controller/Adminhtml/Widget/Data.php` — the one fixed data endpoint, `POST /admin/nebula/widget/data`.
- `Block/Widget.php` — thin block that pulls a widget definition and binds it to a template + Alpine component.
- `view/adminhtml/web/ts/widget-host.ts` — Alpine `x-data` factory that handles the data fetch, IntersectionObserver, refresh interval, and error UI.
- `schemas/widget.schema.json` — Draft 2020-12 schema, used by `nebula:lint` and `nebula:compile`.

`Nebula_Dashboard`:
- `Api/V1/DashboardRegistryInterface.php` — lookup dashboard by id.
- `Model/Registry/DashboardRegistry.php` — implementation.
- `Controller/Adminhtml/Dashboard/View.php` — `GET /admin/nebula/dashboard/{id}`.
- `Block/Dashboard.php` — pulls the dashboard definition, validates referenced widgets, builds the layout payload.
- `Observer/RegisterDashboardMenu.php` — observes `admin_init_load_handles` (or equivalent) to inject dashboards declaring a `menu` block into the admin sidebar.
- `view/adminhtml/web/ts/dashboard-host.ts` — Alpine grid host that lays out widget instances on the 12-column grid.
- `schemas/dashboard.schema.json` — Draft 2020-12 schema.

`NebulaComponent` requires no changes: the existing `DataProviderRegistry`, `Definition\Resolver`, and `Definition\Loader` already handle alias routing, JSON discovery, and per-type schema validation. The widget and dashboard schemas slot into the existing `LintCommand` and `CompileCommand` automatically once registered in `SCHEMA_MAP` / `DEFINITION_TYPES`.

## File layout (vendor-shipped widget + dashboard)

```
app/code/Acme/StockWidgets/
├── etc/
│   ├── module.xml                    # <sequence>NebulaWidget,NebulaDashboard</sequence>
│   ├── di.xml                        # DataProvider alias bindings only
│   └── acl.xml                       # ACL resources used by widget JSON
├── registration.php
├── view/adminhtml/
│   ├── widget/
│   │   ├── low_stock_list.json
│   │   └── reorder_kpi.json
│   ├── dashboard/
│   │   └── inventory_home.json
│   ├── templates/
│   │   └── widget/
│   │       ├── low_stock_list.phtml
│   │       └── reorder_kpi.phtml
│   └── web/js/
│       └── widget/
│           ├── low_stock_list.js     # optional Alpine code per widget
│           └── reorder_kpi.js
└── Model/DataProvider/
    └── LowStockProvider.php          # implements NebulaComponent\Api\DataProviderInterface
```

Discovery follows the existing `view/adminhtml/<type>/<id>.json` convention used by `NebulaComponent\Model\Definition\Loader::load()`. The two new directories — `widget/` and `dashboard/` — are picked up automatically once the `DEFINITION_TYPES` constant and `SCHEMA_MAP` entries in `NebulaComponent\Console\Command\CompileCommand` list them.

## JSON contracts

### Widget definition

```json
{
  "id": "low_stock_list",
  "label": "Low stock items",
  "description": "Products at or below their reorder threshold.",
  "icon": "fa-solid fa-warehouse",
  "template": "Acme_StockWidgets::widget/low_stock_list.phtml",
  "dataProvider": "acme.stock.low_stock_list",
  "size": {
    "default": { "w": 6, "h": 4 },
    "min":     { "w": 3, "h": 2 },
    "max":     { "w": 12, "h": 8 }
  },
  "refresh": {
    "trigger": "visible",
    "interval": 60
  },
  "config": {
    "schema": {
      "type": "object",
      "properties": {
        "threshold": { "type": "integer", "minimum": 0, "default": 10 },
        "limit":     { "type": "integer", "minimum": 1, "maximum": 100, "default": 20 }
      },
      "additionalProperties": false
    }
  },
  "acl": "Acme_StockWidgets::low_stock_widget"
}
```

Required: `id`, `label`, `template`. All other keys optional.

- `dataProvider`: alias resolved through `NebulaComponent\Model\Registry\DataProviderRegistry`. Omit for static widgets.
- `size`: 12-column grid units. `min`/`max` optional.
- `refresh.trigger`: `visible` (IntersectionObserver), `manual` (button), or `interval` (setInterval). Default `visible`.
- `refresh.interval`: seconds; ignored unless trigger is `interval`.
- `config.schema`: Draft 2020-12 schema applied to the per-instance `config` payload at the data endpoint, before the data provider runs.
- `acl`: Magento ACL resource. Defaults to `Magento_Backend::admin`.

### Dashboard definition

```json
{
  "id": "inventory_home",
  "title": "Inventory dashboard",
  "icon": "fa-solid fa-boxes-stacked",
  "menu": {
    "parent": "Magento_Catalog::catalog",
    "sortOrder": 50
  },
  "acl": "Acme_StockWidgets::inventory_dashboard",
  "layout": [
    { "widgetId": "reorder_kpi",     "x": 0, "y": 0, "w": 4, "h": 2, "config": {} },
    { "widgetId": "low_stock_list",  "x": 4, "y": 0, "w": 8, "h": 4, "config": { "threshold": 5, "limit": 50 } },
    { "widgetId": "reorder_kpi",     "x": 0, "y": 2, "w": 4, "h": 2, "config": { "scope": "30d" } }
  ]
}
```

Required: `id`, `title`, `layout`.

- `menu` block is optional. When present, the dashboard auto-registers as an admin menu item.
- The same `widgetId` may appear multiple times with different `config` (note `reorder_kpi` twice).
- Unknown `widgetId` makes `nebula:lint` fail and the dashboard route 404 at runtime — fail fast, never silent.

### Data provider contract

A vendor's PHP data provider implements the existing `Nebula\Component\Api\V1\DataProviderInterface`:

```php
public function getData(array $config, array $params = []): array;
```

The widget data endpoint passes:
- `$config` — the merged config (defaults from widget JSON ⊕ dashboard instance overrides).
- `$params` — runtime context (`dashboardId`, `instanceId`, current admin user id, store scope).

The provider returns an arbitrary array. Shape is the widget author's contract with their own template — not enforced by Nebula.

### DI alias registration (vendor `etc/di.xml`)

```xml
<type name="Nebula\Component\Model\Registry\DataProviderRegistry">
    <arguments>
        <argument name="bindings" xsi:type="array">
            <item name="acme.stock.low_stock_list" xsi:type="string">
                Acme\StockWidgets\Model\DataProvider\LowStockProvider
            </item>
        </argument>
    </arguments>
</type>
```

Same alias pattern grids and forms already use — no new registry, no new compile step. Vendors only touch `bindings`. `setup:di:compile` only re-fires if their PHP class introduces interceptors; otherwise `cache:clean` suffices.

## Data fetch contract

### Endpoint

`POST /admin/nebula/widget/data`

Single fixed route, registered once in `NebulaWidget`. No per-widget controllers, no per-widget `webapi.xml`.

### Request

```
widgetId   = low_stock_list
config     = {"threshold": 5, "limit": 50}
context    = {"dashboardId": "inventory_home", "instanceId": "uuid-..."}
form_key   = <admin form key>
```

Form-encoded or `application/json`. The `instanceId` is generated client-side (UUID) so a dashboard can host the same `widgetId` multiple times with different state.

### Server flow

1. Magento admin auth (session cookie) — handled by `Backend\App\Action`.
2. Form-key CSRF validation — default admin middleware. The controller does **not** implement `CsrfAwareActionInterface` and does **not** override CSRF; it inherits the standard admin contract.
3. Resolve widget JSON via `NebulaComponent\Model\Definition\Resolver`.
4. ACL check: if widget JSON declares `acl`, `_authorization->isAllowed(widget.acl)`. Otherwise fall back to `Magento_Backend::admin`.
5. JSON-Schema-validate the inbound `config` against `widget.config.schema`.
6. Resolve `widget.dataProvider` alias via `DataProviderRegistry` → call `getData($mergedConfig, $params)`.
7. Return `{success: true, data: {...}}`. Errors return `{success: false, error: "Generic message"}` — no internal details. Real exceptions log via Magento's logger.

### Response shape

```json
{
  "success": true,
  "data": { /* arbitrary, defined by the widget's data provider */ }
}
```

Or on failure:

```json
{ "success": false, "error": "Unable to load widget data." }
```

### Auth/CSRF/ACL summary

| Surface                 | Auth           | CSRF        | ACL                                          |
|-------------------------|----------------|-------------|----------------------------------------------|
| Dashboard page render   | session cookie | n/a (GET)   | `dashboard.acl` (default `Magento_Backend::admin`) |
| Widget data endpoint    | session cookie | form_key    | `widget.acl` (default `Magento_Backend::admin`)    |

No bearer tokens. Same auth model as the rest of admin. No CORS pain, no token leakage in browser DevTools.

## Dashboard route

`GET /admin/nebula/dashboard/{id}`

Server flow:
1. Admin auth.
2. ACL check on `dashboard.acl`.
3. Resolve dashboard JSON.
4. Resolve every `widgetId` referenced in `layout[]` — fail loudly if any is unknown.
5. Render the HTML shell containing the Alpine grid host. Widgets load their own data lazily.

The page render is fast and never blocks on slow data providers. A widget whose provider throws shows a per-widget retry button; the rest of the dashboard keeps working.

## Alpine host behavior (per widget instance)

1. Mount template (`widget.template`) without data.
2. On `IntersectionObserver` fire (`refresh.trigger: visible`), POST to `/admin/nebula/widget/data` with `{widgetId, config, context}`.
3. Bind the returned `data` payload into the widget's Alpine component.
4. If `refresh.trigger: interval`, set `setInterval(fetch, refresh.interval * 1000)` — paused while the widget is offscreen.

## Lint and compile integration

- `widget.schema.json` and `dashboard.schema.json` are added to `NebulaComponent\Console\Command\CompileCommand::SCHEMA_MAP` and `DEFINITION_TYPES`.
- `nebula:lint` validates every widget and dashboard JSON against its schema and fails on unknown referenced widget ids.
- `nebula:compile` writes both types into the existing `generated/nebula/definitions.php` manifest, keyed by `widget:<id>` and `dashboard:<id>`.
- `nebula:doctor` reports the count of registered widgets, dashboards, and data-provider aliases.

## Testing strategy

- Unit tests for `WidgetRegistry`, `DashboardRegistry`, the data endpoint controller (with mocked registry/provider), the menu observer, and the Alpine host (Vitest, mirrors the existing `NebulaForm` JS test pattern).
- Schema tests — every example JSON in the docs round-trips through `LintCommand`.
- A reference example module `Nebula_WidgetExamples` ships under `examples/` (not in `app/code` by default) with a working dashboard and three widgets, used as a regression target.

## Failure modes and mitigations

| Failure                                | Mitigation                                                                 |
|----------------------------------------|----------------------------------------------------------------------------|
| Provider throws or times out           | Per-widget retry UI. Dashboard does not 500.                               |
| Widget JSON refers to unknown alias    | `nebula:lint` fails. Runtime returns generic error, logs the real cause.   |
| Dashboard JSON refers to unknown widget| `nebula:lint` fails. Dashboard route 404s with a logged context dump.       |
| Vendor ships a provider with new DI    | `setup:di:compile` is required (same as any new Magento class). Documented. |
| Slow provider on a popular dashboard   | `refresh.trigger: interval` is opt-in. IntersectionObserver pauses offscreen widgets. |
| Lower-privilege admin can edit JSON    | JSON lives on disk, not in DB; admins can't edit it through admin UI.      |

## Future work (Phase 2, not in scope here)

- Per-user dashboard customization (re-arrange / hide widgets) stored in the admin user's `extra` field — same pattern as the existing menu pinning.
- A drag-and-drop dashboard builder admin page.
- Storage of merchant-authored dashboards in a DB table.
- DOMPurify-equivalent client-side sanitization for any widget that exposes `x-html` (tracked separately as Task #20).

## Open questions for the implementation plan

- Exact menu observer hook (`admin_init_load_handles` vs a plugin on `Magento\Backend\Model\Menu\Builder`) — to be decided in the implementation plan.
- Whether the dashboard host renders the Alpine grid via CSS Grid or a small Sortable.js wrapper. Probably CSS Grid for v1 (no drag/drop yet); Sortable arrives in Phase 2.
- Where dashboards land in the admin menu by default if `menu.parent` is omitted — proposal: a dedicated "Dashboards" section under `Magento_Backend::system`.
