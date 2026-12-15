---
title: "Nebula UI Bridge"
description: "The UI Bridge makes a third-party module's Magento UI Component render inside Nebula without that module being ported to Nebula JSON."
template: concept
edition: free
related:
  - /admin/developer/extending/third-party-extensions/
  - /admin/developer/how-it-works/overview/
  - /known-limitations/
---

The UI Bridge makes a third-party module's Magento UI Component render inside Nebula
without that module being ported to Nebula JSON. It ships as its own Composer package,
`nebula/module-ui-bridge`, and is **not** part of the Nebula Admin metapackage.

:::note[Who needs this]
Nebula renders its own order, product and customer views, and its own screens never go
through the bridge. The bridge only affects third-party listings and forms that Nebula does
not replace. It ships off (`nebula/ui_bridge/enabled` is `0`), so a stock install is
unaffected until you turn it on.
:::

:::caution[One known issue in 1.0.0]
Converted listings with a selection column show an empty first column. It was reported to the
maker (Qoliber) on 2026-12-08. See
[Status and known compatibility issues](#status-and-known-compatibility-issues).
:::

## At a glance

<div class="cards">
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#the-problem-it-solves">The problem it solves</a></h3>
<p class="card-body">The bridge swaps a dead renderer for a Nebula block.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#install-and-enable">Install and enable</a></h3>
<p class="card-body">Composer, two modules, one flag.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#how-it-works">How it works</a></h3>
<p class="card-body">Dispatch chain, registry, markers.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#varnebula-and-the-_generated-block"><code>var/nebula/</code> and the <code>_generated</code> block</a></h3>
<p class="card-body">Adopt a generated definition.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#caching-and-invalidation">Caching and invalidation</a></h3>
<p class="card-body">Two tiers, one way to force a re-transform.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#what-is-supported">What is supported</a></h3>
<p class="card-body">Listings, forms, and what emits markers.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#extending-it">Extending it</a></h3>
<p class="card-body">Register your own converter.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#the-offline-alternative">The offline alternative</a></h3>
<p class="card-body">Draft JSON from the command line.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#status-and-known-compatibility-issues">Status and known compatibility issues</a></h3>
<p class="card-body">Version 1.0.0 and what to check by hand.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
</div>

<section class="panel">

## The problem it solves

Nebula replaces the stock admin theme outright, and the replacement carries no Knockout
and no RequireJS. A stock `<uiComponent name="acme_thing_listing"/>` in a third-party
module's layout XML has nothing left to render it: the legacy generator schedules a
component whose client-side runtime is gone, so the page answers `200` and shows an empty
shell where the grid should be. Worse, some legacy code paths (the Save button expecting a
loaded entity in the registry, for instance) do not merely render nothing, they raise.

The bridge intercepts that `<uiComponent>` while the layout is still being read, converts
the component's assembled configuration into a Nebula grid or form definition, and swaps
the scheduled element for a Nebula block. There is no fallback to the legacy renderer,
because there is nothing to fall back to.

*Source: `NebulaUiBridge/Plugin/UiComponentDispatcher.php`, `NebulaUiBridge/docs/2026-04-29-design.md` §1.*

</section>

<section class="panel">

## Install and enable

```bash
composer require nebula/module-ui-bridge
bin/magento module:enable Nebula_UiBridge Nebula_UiTransformer
bin/magento setup:upgrade
```

The runtime half is gated behind a configuration flag that ships **off**:

| Config path | Default | Meaning |
|---|---|---|
| `nebula/ui_bridge/enabled` | `0` | Master switch. While `0` the plugin calls through and changes nothing. |
| `nebula/ui_bridge/skip_canonical` | `0` | When `1`, step 1 of the dispatch chain is skipped, so the bridge transforms even components Nebula already has hand-written JSON for. Debugging aid. |

Turn it on, then clear the bridge's own cache type:

```bash
bin/magento config:set nebula/ui_bridge/enabled 1
bin/magento cache:clean nebula_ui_bridge
```

The package requires a full Nebula install (`NebulaComponent`, `NebulaGrid`, `NebulaForm`),
plus `magento/framework`, `magento/module-ui` and `magento/module-backend`, on PHP 8.3 to 8.5.

*Source: `NebulaUiBridge/etc/config.xml`, `NebulaUiBridge/etc/cache.xml`, `composer.json`, `README.md`.*

</section>

<section class="panel">

## How it works

### The interception point

The bridge plugs `around` `Magento\Framework\View\Layout\Reader\UiComponent::interpret`,
registered in `etc/adminhtml/di.xml` at `sortOrder="20"`.

The reader phase matters. It runs *before* `GeneratorPool::process()` builds the nested
layout structure, so rewriting the scheduled entry here reaches the rendered tree. Plugging
at the generator phase is too late, the structure is already built and additions are
silently ignored. The plugin lets the original `interpret()` run first (so the element is
scheduled in its parent and nested layout elements are interpreted normally), then
overwrites the structure row's type from `uiComponent` to `block`.

*Source: `NebulaUiBridge/etc/adminhtml/di.xml`, `NebulaUiBridge/Plugin/UiComponentDispatcher.php`.*

### The four-step dispatch chain

For every named `<uiComponent>`, in order:

1. **Canonical Nebula JSON.** `DefinitionResolverInterface::resolve()` is asked for both a
   `grid` and a `form` with that id, plus convention-based name variants (`cms_block_form`
   also tries `cms_block_edit` and `cms_block`; `foo_listing` also tries `foo`). A non-empty
   answer wins and the bridge stands down entirely. This is the handoff that keeps the
   bridge out of the way of screens Nebula already owns.
2. **`var/nebula/` file.** A previously materialised definition at
   `var/nebula/<Source_Module>/view/adminhtml/ui_component/<name>.json`.
3. **Memory cache.** The `nebula_ui_bridge` Magento cache type, keyed by
   `sha1(componentName : sortedModuleList : ConverterEngine::ENGINE_VERSION)`.
4. **Runtime transform.** Suppress DataProviders, build the component through
   `UiComponentFactory`, call `prepare()`, walk the assembled config, run the converter
   engine, write both cache tiers.

Steps 2 and 3 are one call into `TwoTierCache::load()`: memory first, file second, and a
file hit is promoted back into memory.

If all four steps fail, the scheduled entry becomes a
`Nebula\UiBridge\Block\TransformFailure` block that prints the component name and the
captured reason. It is a deliberate, visible degradation rather than a blank page.

:::note[DataProvider suppression]
During step 4 a request-scoped flag in the shared `Model\State` singleton is raised, and a
plugin on `Magento\Ui\DataProvider\AbstractDataProvider` short-circuits `getData()` and
`getCollection()` while it is up. The transform must not run the source component's
queries, only its structure is wanted. The flag is lowered in a `finally`, so a throwing
transform cannot leave data suppressed for the rest of the request.

A consequence worth knowing: because the providers return nothing, resolved option
arrays are empty in the assembled config. The bridge therefore reads option-source class
names straight out of the source XML (`OptionSourceExtractor`) and emits them for Nebula
to resolve at render time.
:::

*Source: `NebulaUiBridge/Plugin/UiComponentDispatcher.php`, `NebulaUiBridge/Plugin/DataProviderSuppressor.php`, `NebulaUiBridge/Cache/TwoTierCache.php`, `NebulaUiBridge/Block/TransformFailure.php`.*

### The converter registry

`ConverterEngine::transform()` builds a root `NodeContext` and walks the tree depth-first.
At each node `ConverterRegistry::resolve()` looks the node's `componentType` up in a
DI-supplied map and, if the converter also answers `supports()`, hands the node to it.
No match emits a marker rather than throwing.

```php
interface NodeConverterInterface
{
    public function supports(NodeContext $node): bool;

    public function convert(NodeContext $node, ConverterContext $ctx): NodeResult;
}
```

The registry is a plain `array<string, NodeConverterInterface>` keyed by component type:
`listing`, `dataSource`, `columns`, `column.*`, `actions`, `paging`, `filters`, `massaction`,
`form`, `fieldset`, `field`, `form.*`, and so on. Column and field dispatch is two-level: the
`column` and `field` keys point at dispatcher virtual types that pick a candidate by the
node's own column type or `formElement`.

*Source: `NebulaUiBridge/Engine/ConverterEngine.php`, `NebulaUiBridge/Engine/ConverterRegistry.php`, `NebulaUiBridge/Api/NodeConverterInterface.php`, `NebulaUiBridge/etc/di.xml`.*

### What a converted listing looks like

The engine's own snapshot fixture for `cms_block_listing`, abridged (host names replaced):

<p><button type="button" class="btn" commandfor="uib-1" command="show-modal" aria-haspopup="dialog">Show the converted listing definition</button></p>

<dialog id="uib-1" class="doc-dialog" aria-labelledby="uib-1-title" closedby="any">
<div class="doc-dialog-head">
<h2 id="uib-1-title">Converted listing definition</h2>
<button type="button" class="btn" commandfor="uib-1" command="close">Close</button>
</div>
<div class="doc-dialog-body">

```json
{
  "id": "cms_block_listing",
  "dataSource": {
    "provider": "grid.collection",
    "config": [],
    "_warning": "No collection FQCN found on dataSource — DataProvider mapping incomplete."
  },
  "settings": {
    "pageSize": 20,
    "pageSizes": [10, 20, 50, 100],
    "massActions": [
      {
        "id": "delete",
        "label": "Delete",
        "url": "https://example.com/cms/block/massDelete/",
        "confirm": {
          "title": "Delete items",
          "message": "Are you sure you want to delete selected items?"
        }
      }
    ]
  },
  "columns": {
    "ids": { "position": 10 },
    "block_id": { "label": "ID", "type": "text", "sortable": true, "filter": "range", "position": 20 },
    "title": { "label": "Title", "type": "text", "sortable": true, "filter": "text", "position": 30 },
    "is_active": { "label": "Status", "type": "select", "sortable": true, "filter": "select", "filterOptions": [], "position": 60 },
    "creation_time": { "label": "Created", "type": "date", "sortable": true, "filter": "date", "position": 70 },
    "actions": {
      "label": "Action",
      "type": "actions",
      "sortable": false,
      "actions": [],
      "_magentoColumnClass": "Magento\\Cms\\Ui\\Component\\Listing\\Column\\BlockActions",
      "_indexField": "block_id",
      "_actionsKey": "actions",
      "position": 90
    }
  },
  "filters": { "enabled": true, "columns": null }
}
```

</div>
</dialog>

Keys prefixed with an underscore are the bridge talking to itself and to you:
`_warning` records an incomplete mapping without failing the transform, and
`_magentoColumnClass` / `_indexField` / `_actionsKey` preserve what the source column class
was so an actions column can be finished by hand.

Where the collection *is* resolvable, `dataSource.config.collection` is filled in. A generic
Magento listing never carries its collection in XML, it is wired in `di.xml` on
`…\DataProvider\CollectionFactory`, so `CollectionFqcnResolver` reads that compiled map to
recover it.

*Source: `NebulaUiBridge/Test/Unit/_fixtures/snapshots/cms_block_listing.transformed.json`, `NebulaUiBridge/Engine/Converter/Listing/DataSourceConverter.php`, `NebulaUiBridge/Engine/CollectionFqcnResolver.php`.*

### What a converted form looks like

The snapshot for `cms_block_form`, abridged (host names replaced):

<p><button type="button" class="btn" commandfor="uib-2" command="show-modal" aria-haspopup="dialog">Show the converted form definition</button></p>

<dialog id="uib-2" class="doc-dialog" aria-labelledby="uib-2-title" closedby="any">
<div class="doc-dialog-head">
<h2 id="uib-2-title">Converted form definition</h2>
<button type="button" class="btn" commandfor="uib-2" command="close">Close</button>
</div>
<div class="doc-dialog-body">

```json
{
  "id": "cms_block_form",
  "dataSource": {
    "provider": "bridge.entity.form",
    "config": {
      "primaryFieldName": "block_id",
      "identifierParam": "block_id",
      "requestFieldName": "block_id",
      "dataProviderClass": "Magento\\Cms\\Model\\Block\\DataProvider"
    }
  },
  "settings": {
    "backUrl": "https://example.com/cms/block/index",
    "deleteUrl": "https://example.com/cms/block/delete",
    "saveUrl": "https://example.com/cms/block/save"
  },
  "fieldsets": {
    "general": {
      "label": "",
      "open": true,
      "position": 10,
      "fields": {
        "block_id": { "label": "block_id", "type": "hidden", "dataType": "text", "visible": false },
        "is_active": {
          "label": "Enable Block",
          "type": "checkbox",
          "dataType": "boolean",
          "default": 1,
          "valueMap": { "false": 0, "true": 1 },
          "prefer": "toggle"
        },
        "title": {
          "label": "Block Title",
          "type": "text",
          "validation": ["required-entry"],
          "required": true,
          "dataType": "text",
          "position": 20
        },
        "content": { "label": "content", "type": "wysiwyg" }
      }
    }
  }
}
```

</div>
</dialog>

Forms route through `bridge.entity.form`, an alias the package registers on Nebula's
`DataProviderRegistry`. Its implementation instantiates the Magento DataProvider class named
in `dataProviderClass` with the constructor arguments Magento itself would pass, calls
`getData()`, and returns the row for the requested entity. If the class cannot be built or
`getData()` raises, the provider logs and returns an empty map, so the form renders blank
rather than fataling.

*Source: `NebulaUiBridge/Test/Unit/_fixtures/snapshots/cms_block_form.transformed.json`, `NebulaUiBridge/Model/DataProvider/BridgeFormDataProvider.php`, `NebulaUiBridge/etc/di.xml`.*

### Markers and transform failures

Two different things can go wrong, and they degrade differently.

**An unsupported node** inside an otherwise convertible component produces a marker in place
of that node, and the rest of the screen still renders:

```json
{
  "type": "unsupported_node",
  "renderer": "snippet.unsupported_ui_node",
  "data": {
    "componentType": "dynamic_rows",
    "componentClass": "Magento\\Ui\\Component\\DynamicRows",
    "path": "form > fieldset.product-details > dynamic_rows.options",
    "reason": "dynamic_rows not supported"
  }
}
```

Markers are cached along with the definition, so an unsupported node is not re-attempted on
every request.

**A whole-component failure**, the transform raised, or every dispatch step came back
empty, replaces the component with the `TransformFailure` block, which prints the component
name and the captured reason (a partial `prepare()` error, or the transform exception
message).

*Source: `NebulaUiBridge/docs/2026-04-29-design.md` §4, `NebulaUiBridge/Block/TransformFailure.php`, `NebulaUiBridge/view/adminhtml/templates/transform-failure.phtml`.*

</section>

<section class="panel">

## `var/nebula/` and the `_generated` block

Every successful transform is written to a file mirroring the source XML's location:

```
var/nebula/
  Magento_Cms/view/adminhtml/ui_component/cms_block_listing.json
  Magento_Cms/view/adminhtml/ui_component/cms_block_form.json
```

Files appear lazily, as routes are exercised. There is no batch materialisation command.
Each file carries a provenance header, written first so it appears at the top:

```json
{
  "_generated": {
    "by": "nebula-ui-bridge",
    "at": "2026-04-29T12:34:56+00:00",
    "from": "Magento_Cms::cms_block_listing.xml"
  },
  "id": "cms_block_listing"
}
```

*Source: `NebulaUiBridge/Cache/DefinitionStore.php`.*

### Adopting a generated definition

The generated file is a starting point, not a deliverable. To promote one:

1. Exercise the admin route so `var/nebula/<Module>/…/<name>.json` appears.
2. Inspect it, and fix what the bridge could not know: an empty `actions` array, a missing
   collection alias, a `_warning`. Strip the transformer's own artefacts too, `dataType`,
   `visible`, `prefer` and `valueMap` on a field, a `filters` key or an empty `filterOptions`
   array on a listing, and a `validation` written as a list rather than an object. Nothing in
   the engine reads them and every one fails `nebula:lint`; the two bridge samples on this page
   fail for exactly those keys.
3. Copy it into your own module as `view/adminhtml/grid/<name>.json` or
   `view/adminhtml/form/<name>.json`.
4. Lint the copy with `bin/magento nebula:lint --path=…` and normalise what it reports. No
   bridged file lints as it stands. See
   [Normalising a bridged definition](#normalising-a-bridged-definition).
5. Reload. Step 1 of the dispatch chain now finds canonical JSON and the bridge stands down
   for that component permanently.

Because `var/*` is git-ignored by default, promoting is an explicit act rather than something
that happens by accident.

:::note[Adopting a definition does not yet let you remove the bridge]
A bridged grid renders because the bridge swaps the `<uiComponent>` for a Nebula block.
Canonical JSON alone mounts nothing: before the bridge can be uninstalled, replace that
`<uiComponent>` in the source module's layout XML with a block mounting
`Nebula\Grid\Block\Grid` and a `grid_id` argument. See
[Your first grid](/admin/developer/grids/your-first-grid/). A form definition that declares a `route`
mounts itself and needs no layout XML.
:::

*Source: `NebulaUiBridge/docs/2026-04-29-design.md` §6.*

### Normalising a bridged definition

```bash
bin/magento nebula:lint --path=app/code/Vendor/Module/view/adminhtml/form/acme_thing_form.json
```

Every Nebula schema is strict, `additionalProperties: false` throughout, and `--no-strict` is
reserved and changes nothing today. Lint is therefore the step that tells you what the bridge
emitted that Nebula will not accept.

One thing lint cannot tell you: `acl` is optional in both schemas but default-deny at
runtime. A bridged definition with no `acl` lints clean, then refuses every request and logs
a warning naming the definition. Add the ACL resource the source module uses.

**Forms.**

| In the generated file | What to do |
|---|---|
| `_generated` | Delete it. The form schema rejects it, and it is the only `_`-prefixed key a bridged form carries. |
| Field `dataType`, `dataScope`, `valueMap`, `prefer`, `visible` | Delete them. None is in the field schema, and NebulaForm reads none of them. |
| `"validation": ["required-entry"]` | Rewrite as the object map Nebula takes, `"validation": {"required": true}`. `validate-email` becomes `"email": true`. |
| Fieldset `collapsible` | Delete it. The fieldset schema has no such key. |

**Grids.** Do not blanket-strip underscore keys here. The grid schema accepts `_`-prefixed
keys at the top level and on a column, and the actions renderer reads `_magentoColumnClass`,
`_indexField` and `_actionsKey` to finish an actions column, so leave those three in place.

| In the generated file | What to do |
|---|---|
| `dataSource._warning` | Delete it. It is the one underscore key lint rejects: the grid root and a column accept `_`-prefixed keys, `dataSource` does not. |
| A mass action whose `confirm` is an object | Replace it with the single confirmation string the schema takes. |
| A mass action `url` carrying a host | Rewrite it as a route. See [Still check by hand](#still-check-by-hand). |
| A bare `"ids"` column | Delete it. See [Known issue: empty first column](#known-issue-empty-first-column). |

Lint passing is the first gate, not the last. Load the screen afterwards and compare it with
what the bridge rendered.

*Source: `Nebula/backendComponent/schemas/form.schema.json`, `.../grid.schema.json`, `Nebula/backendComponent/Console/Command/LintCommand.php`, `Nebula/backendComponent/Model/Authorization/DefinitionAccessControl.php`.*

</section>

<section class="panel">

## Caching and invalidation

| Tier | Where | Cleared by |
|---|---|---|
| Memory | `nebula_ui_bridge` cache type | `bin/magento cache:clean nebula_ui_bridge` |
| Durable | `var/nebula/**.json` | `rm -rf var/nebula/` (survives `cache:clean` and `setup:upgrade`) |

The memory key folds in the sorted enabled-module list and `ConverterEngine::ENGINE_VERSION`,
so enabling or disabling a module invalidates automatically, and a converter behaviour change
is published by bumping the engine constant.

Clearing memory alone will not re-transform anything: the next request finds the `var/nebula/`
file and promotes it straight back. **To force a genuine re-transform of one component, delete
its `var/nebula/` file**, then clean the cache type.

*Source: `NebulaUiBridge/Cache/TwoTierCache.php`, `NebulaUiBridge/Cache/DefinitionStore.php`, `NebulaUiBridge/Engine/ConverterEngine.php`.*

</section>

<section class="panel">

## What is supported

### Listings

- `listing` root, `listing_top` and `container` (children inlined), `dataSource`,
  `columns`, `keyword_search` and `bookmark` (accepted and ignored, Nebula has its own
  state model), `dataProvider` (ignored).
- Column types: `text`, `select`, `multiselect`, `boolean`, `date`, `range`, `link`,
  `thumbnail`, `html`, `price`, `actions`.
- Per-column filters, `paging` (page size and the size list), sorting, and `massaction`
  with URL targets and confirm dialogs.
- Option sources are read from the source XML, a `class="…"` attribute, a nested
  `<item name="options" xsi:type="object">`, or `<item name="optionsSource" …>`, and emitted
  as `filterOptionsSource` for Nebula to resolve at render time.
- Header buttons declared in the source `<listing><settings><buttons>` XML are read from
  that XML directly, because DataProvider suppression keeps them out of the assembled config.
  The button named `add` becomes Nebula's `settings.addButton`, carrying its label and URL.
  Every other button is emitted under `settings.headerButtons`, keyed by name and keeping its
  label, URL and source class. No Nebula template renders those today. The URL is stored as a
  route path rather than an absolute one. A literal `<url path="cms/block/new"/>` passes
  through unchanged, while Magento's usual `*/*/new` is expanded by guessing the route from
  the component name, so `multiblog_instance_listing` yields `multiblog/instance/new`. Check
  the Add New button's target whenever the component name does not mirror its route.

### Forms

- `form` root, `fieldset`, and eleven field converters chosen by `formElement`, most
  specific first: `wysiwyg`, `multiselect`, `select`, `checkbox`, `date`, `email`, `number`,
  `hidden`, `textarea`, `colorPicker`, and `input` as the fallback (emitted as Nebula `text`).
- `primaryFieldName` / `requestFieldName` / `dataProviderClass` are carried into
  `dataSource.config`; `saveUrl`, `backUrl` and `deleteUrl` into `settings`.
- Validation survives only in part. A `required-entry` rule becomes the Nebula field's
  `required: true`. Rule names that reach a `validation` array are Magento's own, and
  Nebula's `validation` is an object map of rule name to parameter, so nothing in such an
  array is read or enforced. Rewrite the rules you need by hand, as
  [Validation](/admin/developer/forms/form-reference-validation-layout/#validation) describes.
- `colorPicker` has no Nebula primitive, so the bridge ships its own snippet
  (`view/adminhtml/snippet/bridge_color_picker.json`) and the converter emits a snippet field.

### Out of scope, these emit markers

`dynamic_rows`, `insertListing`, `insertForm`, `modal`, `imageUploader` with custom
uploaders, advanced WYSIWYG toolbars, the country/region cascade, and anything whose class is
not under `Magento\Ui\Component\*`.

**EAV forms are deliberately out of scope.** `product_form`, `category_form` and
`product_attribute_*` are covered by Nebula's own hand-written JSON, so step 1 of the dispatch
chain hands off and the bridge never sees them.

*Source: `NebulaUiBridge/docs/2026-04-29-design.md` §4, `NebulaUiBridge/docs/2026-04-30-v2-design.md` §§4 and 8, `NebulaUiBridge/etc/di.xml`, `NebulaUiBridge/Engine/ListingButtonExtractor.php`, `NebulaUiBridge/Engine/Converter/Listing/ListingRootConverter.php`, `NebulaUiBridge/Engine/Converter/Form/AbstractFormFieldConverter.php`.*

</section>

<section class="panel">

## Extending it

Add a converter for a component type the bridge does not handle by contributing to the
registry's `converters` array from your own `etc/di.xml`:

```xml
<type name="Nebula\UiBridge\Engine\ConverterRegistry">
    <arguments>
        <argument name="converters" xsi:type="array">
            <item name="acme_widget" xsi:type="object">Acme\Module\Bridge\Converter\WidgetConverter</item>
        </argument>
    </arguments>
</type>
```

```php
class WidgetConverter implements \Nebula\UiBridge\Api\NodeConverterInterface
{
    public function supports(NodeContext $node): bool
    {
        return $node->componentType === 'acme_widget';
    }

    public function convert(NodeContext $node, ConverterContext $ctx): NodeResult
    {
        return new NodeResult([
            'type' => 'snippet',
            'renderer' => 'snippet.acme_widget',
            'data' => ['name' => $node->name],
        ]);
    }
}
```

The array key must equal the `componentType` string the node reports. `supports()` is asked a
second time after the key matches, so one converter can be registered under several keys and
decline the ones it does not want, that is how the column and field dispatchers work.

*Source: `NebulaUiBridge/Engine/ConverterRegistry.php`, `NebulaUiBridge/Api/NodeConverterInterface.php`, `NebulaUiBridge/etc/di.xml`.*

</section>

<section class="panel">

## The offline alternative

`bin/magento nebula:ui:transform` reads vendor `ui_component` XML directly and writes draft
Nebula JSON plus layout stubs to disk, with no runtime interception and no Magento boot of the
component itself. It ships in the main Nebula Admin package as well, so it is available
without the bridge. Use it when you want a starting definition to hand-finish and commit,
rather than a screen that renders today.

See [Generators](/admin/developer/extending/generators/) for its arguments and output layout, and
[CLI reference](/admin/developer/operations/cli/) for the synopsis.

</section>

<section class="panel">

## Status and known compatibility issues

Version **1.0.0**, maintained by Qoliber. It is a separate package and is **not** installed
by the Nebula Admin metapackage. It requires PHP 8.3, 8.4 or 8.5 (`~8.3.0 || ~8.4.0 || ~8.5.0`)
and `magento/framework ~103.0.9`, like the rest of Nebula Admin. It ships with
`nebula/ui_bridge/enabled` set to `0`.

### Fixed since 0.9.0

Release 0.9.0 targeted an earlier revision of the Nebula engine and had three problems that
1.0.0 fixes.

1. **No bundled `Nebula_UiTransformer`.** 0.9.0 autoloaded its own copy of the module, which
   the Nebula Admin metapackage also ships, so the two packages could not be installed side
   by side. 1.0.0 autoloads only its own `registration.php` and leaves the transformer to
   Nebula Admin.
2. **Collections resolve.** 0.9.0 wrote a collection class name where the engine wants a
   registered alias, so converted grids rendered their columns and never any rows. 1.0.0
   routes listings through the `bridge.grid.collection` provider.
3. **Bridged definitions are no longer inline only.** 0.9.0 passed the definition to the
   block as an `inline_definition` argument, so anything that looks a definition up by id,
   such as grid export, could not resolve a bridged component. 1.0.0 prepares the definition
   per request and shares rendering, data loading and exports with canonical definitions.

The 0.9.0 gap where `dataScope` was carried but not honoured is fixed too: a field whose
source declares a `dataScope` now keeps its UI name and posts under a separate `submitName`.

### Known issue: empty first column

Every converted listing that has a `selectionsColumn`, which is most Magento listings, shows
an empty first column in the Nebula grid, with no header and no cell content.

The cause is in the package. The `column.massaction` component is mapped to `NoopConverter`,
which returns an empty array, and `ColumnsConverter::convert()` only skips results that are
not arrays, so the empty array becomes a column with `position => 10`. The fixture shown above
carries it as `"ids": { "position": 10 }`.

This was reported to Qoliber on 2026-12-08, with a one line fix in `ColumnsConverter`: skip
empty results as well as non-array ones. Until a release carries it, delete the bare `ids`
entry when you adopt a generated definition. The column cannot be seen in Nebula's own admin
today, because Nebula renders its own order, product and customer views and no bridged
listing is reachable there; it was confirmed by running the package's converters on an
installed 1.0.0 copy.

### Still check by hand

- **Mass-action URLs.** The converter still writes the URL it was given, host included, into
  the cached definition and into `var/nebula/`. A definition generated on one host and copied
  to another carries the wrong host. Rewrite these to routes when you adopt a file.

</section>
