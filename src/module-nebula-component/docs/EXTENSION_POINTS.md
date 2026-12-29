# Nebula Extension Points

Nebula is a framework. This document is the contract it makes with the third-party
modules that extend it. Everything listed here is covered by the
**`@api` stability policy**: breaking changes require a deprecation cycle
(one minor-version notice, minimum).

## The 7 ways to extend Nebula

| # | Extension technique        | Mutates           | JSON-edit required? | Typical use case |
|---|----------------------------|-------------------|---------------------|------------------|
| 1 | JSON overlay               | definition        | yes (your module)   | Add a column, add a field, change a label |
| 2 | Snippet                    | layout tree       | yes (your module)   | Ship a reusable fragment (status badge, SEO tab) |
| 3 | Column renderer            | grid cell markup  | no                  | Custom cell type (chart, progress bar) |
| 4 | Data provider              | list / entity data| yes (register alias)| Drive a grid or form from a new source |
| 5 | Save handler               | persistence       | yes (register alias)| Custom post-save effects, new form save path |
| 6 | Event observer             | anything          | no                  | React to lifecycle events (audit, cache purge) |

Each section below is a runnable example.

---

## 1. JSON overlay: add a column to `product_listing`

`app/code/Acme/NebulaBridge/view/adminhtml/grid/product_listing.json`:

```json
{
  "columns": {
    "supplier_sku": {
      "label": "Supplier SKU",
      "type": "text",
      "sortable": true,
      "filter": "text",
      "position": 65
    }
  }
}
```

Overlay files MUST NOT include `"id"`. That reserves the file as a *base*
definition. The file name (without extension) already identifies the target.
Nebula's merger discovers the file by convention (type + filename + module),
merges it on top of the core definition, and strict-validates the result.
To remove a column shipped by an earlier module: `"supplier_sku": {"$remove": true}`.

Ordering rule: module load order wins. Use `"position"` inside the column
to control column order within the final column list.

---

## 2. Snippet: add a fieldset to `product_edit` via snippet

`app/code/Acme/NebulaBridge/view/adminhtml/snippet/product_compliance.json`:

```json
{
  "id": "product_compliance",
  "template": "Acme_NebulaBridge::product/compliance.phtml"
}
```

Reference it from any fieldset's `renderer` key (`"snippet.product_compliance"`)
or from a layout section's children with `{"@use": "product_compliance"}`.
The `@ref` syntax pulls the named field (or fieldset) from the host definition
at resolution time.

---

## 3. Column renderer: custom cell type

`etc/di.xml`:

```xml
<type name="Nebula\Component\Model\RendererPool">
    <arguments>
        <argument name="columnRenderers" xsi:type="array">
            <item name="progress" xsi:type="object">Acme\NebulaBridge\Renderer\Column\ProgressRenderer</item>
        </argument>
    </arguments>
</type>
```

`ProgressRenderer` implements `Nebula\Component\Api\V1\ColumnRendererInterface`.
Use in any grid JSON with `"type": "progress"`.

---

## 4. Data provider: drive a grid from your own source

`Model/DataProvider/MyGridProvider.php`:

```php
class MyGridProvider implements \Nebula\Component\Api\V1\DataProviderInterface
{
    public function getData(array $config, array $params = []): array
    {
        // page, pageSize, sort, sortDir, filters, search, entityId are all in $params
        return ['items' => [...], 'totalCount' => 42];
    }
}
```

Register the alias in `etc/di.xml`:

```xml
<type name="Nebula\Component\Model\Registry\DataProviderRegistry">
    <arguments>
        <argument name="bindings" xsi:type="array">
            <item name="acme.reports.grid" xsi:type="string">Acme\NebulaBridge\Model\DataProvider\MyGridProvider</item>
        </argument>
    </arguments>
</type>
```

Reference it in JSON: `"provider": "acme.reports.grid"`.

**FQCNs in JSON are rejected.** Every provider must be registered as an alias.

---

## 5. Save handler: custom form persistence

`Model/SaveHandler/MyFormSaveHandler.php`:

```php
class MyFormSaveHandler implements \Nebula\Component\Api\V1\FormSaveHandlerInterface
{
    public function save(array $data, array $context = []): array
    {
        // Persist $data (already unwrapped), return [entityId, messages, redirectUrl]
        return ['entityId' => 17, 'messages' => ['Saved.']];
    }
}
```

Register:

```xml
<type name="Nebula\Component\Model\Registry\SaveHandlerRegistry">
    <arguments>
        <argument name="bindings" xsi:type="array">
            <item name="acme.report.save" xsi:type="string">Acme\NebulaBridge\Model\SaveHandler\MyFormSaveHandler</item>
        </argument>
    </arguments>
</type>
```

Reference in form JSON: `"saveHandler": "acme.report.save"`.

---

## 6. Event observer: react to lifecycle

`etc/adminhtml/events.xml`:

```xml
<config xsi:noNamespaceSchemaLocation="urn:magento:framework:Event/etc/events.xsd">
    <event name="nebula_form_save_after">
        <observer name="acme_audit" instance="Acme\NebulaBridge\Observer\AuditFormSave"/>
    </event>
</config>
```

`Observer/AuditFormSave.php`:

```php
public function execute(\Magento\Framework\Event\Observer $observer): void
{
    /** @var \Nebula\Component\Model\Event\FormSaveEvent $event */
    $event = $observer->getEvent()->getData('event');
    $this->audit->log($event->getFormId(), $event->getSavedEntityId(), $event->getData());
}
```

---

## 7. JavaScript: your own bundle, Alpine, translations, types

Nebula's bundles are synchronous `<script>`s in `before.body.end`; `Alpine.start()` runs at the end
of `nebula-core.js`, so anything loaded after it and registered on `alpine:init` is seen.

```xml
<!-- view/adminhtml/layout/default.xml -->
<referenceContainer name="before.body.end">
    <block class="Magento\Framework\View\Element\Template" name="vendor.module.scripts"
           template="Vendor_Module::scripts.phtml" after="nebula.component.scripts"/>
</referenceContainer>
```

```js
// view/adminhtml/web/js/module.js — plain JS or your own esbuild/tsc output
document.addEventListener('alpine:init', () => {
    window.Alpine.data('nebulaField_stars', (config) => ({
        ...window.NebulaField.base(config),
        set(n) { this.value = n; },
    }));
});
```

- `window.Nebula`: `validateForm`, `rule()`, `registerValidator()`, `confirm()`, `prompt()`,
  `postAction()`, `showSaveLoader()`, `t()`; typed in the theme's `web/types/nebula.d.ts`.
- Translations: implement `Api\V1\JsPhrasesProviderInterface` (return `__()` calls) and bind it into
  `ViewModel\Translations`'s `providers`; then `window.Nebula.t('Your string')`.
- Command palette: dispatch `window.dispatchEvent(new CustomEvent('nebula:command-palette:open'))`
  to open the Cmd-K palette with focus in its search input, and `nebula:command-palette:close` to
  close it. Use this instead of simulating the keyboard shortcut. Both are no-ops when the palette
  is already in that state.
- A custom field type pairs the Alpine component above with the `RendererPool` registration in
  `extension-seams.md` §1. Column renderers are §3 of this document.
- CSS for the module: `view/adminhtml/web/css/module.css` is linked on every admin page by
  convention, the same name the storefront collects (`view/frontend/web/css/module.css`), so the
  contract is learned once. Write over the `--nebula-*` tokens with literal fallbacks;
  `docs/CSS_VOCABULARY.md` lists the tokens, component classes and no-build utilities. It is
  emitted BEFORE the theme's stylesheet, so the theme wins a tie: to beat a theme rule, scope your
  selector rather than relying on order. `view/adminhtml/web/css/source/_module.less` is never
  compiled and produces nothing; `bin/magento nebula:css:check` names any module that ships it.

## One rule for every registry above

Declare registry arguments in **`etc/di.xml`** (global), never in `etc/adminhtml/di.xml`. Magento
merges one area's files deeply, but an area file's argument replaces the global declaration of that
argument for that area. So an `adminhtml` block wipes every other module's `fieldRenderers`,
`bindings` or `providers`, including Nebula's own. `bin/magento nebula:doctor` lists any module on
the install that does it.

## Lifecycle events: authoritative catalogue

All events carry a typed DTO under the `event` payload key.

| Event name                            | Payload class                                       | Fires at                       | Mutable fields                          |
|---------------------------------------|-----------------------------------------------------|--------------------------------|-----------------------------------------|
| `nebula_definition_resolved_before`   | `Model\Event\DefinitionResolveEvent`                | Start of `DefinitionResolverInterface::resolve()` | `definition` (observers may preload)   |
| `nebula_definition_resolved_after`    | `Model\Event\DefinitionResolveEvent`                | After resolve + snippet walk   | `definition`                            |
| `nebula_grid_data_fetched_after`      | `Model\Event\GridDataEvent`                         | After provider returns rows    | `items`, `totalCount`                   |
| `nebula_form_save_before`             | `Model\Event\FormSaveEvent`                         | Before save handler invoke     | `data`                                  |
| `nebula_form_save_after`              | `Model\Event\FormSaveEvent`                         | After save handler returns     | `messages`, `savedEntityId`             |

Observer signature: `public function execute(\Magento\Framework\Event\Observer $observer): void;`
Retrieve the typed event via `$observer->getEvent()->getData('event')`.

Raw-array payloads are **NOT** supported. Observers that try to read ad-hoc
`$observer->getEvent()->getData('items')` will see `null`.

---

## Conditional rendering: the `if` node

Inside any layout tree, a conditional node collapses at resolution time:

```json
{
  "if":   { "field": "settings.featureFoo", "op": "eq", "value": true },
  "then": [{ "type": "section", "id": "foo_section" }],
  "else": [{ "type": "section", "id": "legacy_section" }]
}
```

Supported conditions:

- `{"field": "<path>", "op": "<op>", "value": <literal>}`: look up `path` in
  the definition + explicit `context` map using dot-separated keys.
- `{"role": "<admin role name>"}`: case-insensitive match against the current
  admin user's role.
- `{"config": "<scope/config/path>", "op": "<op>", "value": <literal>,
   "scope": "<optional>", "scopeCode": "<optional>"}`, reads through
  `ScopeConfigInterface`.
- `{"all": [...]}`, `{"any": [...]}`, `{"not": <condition>}`, boolean logic
  over any of the above.

Operators: `eq`, `neq`, `gt`, `gte`, `lt`, `lte`, `in`, `nin`, `contains`,
`empty`, `notEmpty`.

There is no string-based expression language. If a typo makes it into JSON it
surfaces as a typed `MalformedConditionException`, not as a silently-false node.

---

## Conflict resolution

Multiple modules editing the same definition resolve deterministically:

1. **Module sequence** (`etc/module.xml` `<sequence>`) decides merge order:
   later modules win.
2. **`position` attribute** decides the in-column / in-fieldset order inside
   the final definition. Use multiples of ten so third parties can slot in
   without renumbering.
3. **`$remove: true`** on any named node removes the earlier contribution.
   Use sparingly. It is the only way a downstream module can delete upstream
   content.

When two modules overlay the same key without either winning via sequence,
Nebula keeps the last-merged value and logs a `@ref` warning. Check your
sequence.

---

## Versioning and deprecation policy

- **Public API** = PHP classes / interfaces annotated `@api`, and every key
  documented in the JSON schemas under `NebulaComponent/schemas/`.
- **Non-public surface** = everything else. Internal by default. Third-party
  code that depends on it does so at its own risk; we may change it without
  notice.
- **Removal policy**: a public API can only be removed after one minor-version
  deprecation cycle. A deprecated API emits a `@deprecated @see …` docblock
  note plus a trigger-error notice at runtime where practical (exception:
  schema keys. Deprecation lives in the schema description, removal requires
  the same cycle).
- **Additive changes** (new optional fields, new aliases, new events) are
  **not** deprecations and may ship in any minor release.

If you build on Nebula, **pin to a minor version** in your module's
`composer.json` and read the release notes before bumping.

---

## Files referenced by this doc

- `app/code/Nebula/Component/Api/V1/DataProviderRegistryInterface.php`
- `app/code/Nebula/Component/Api/V1/SaveHandlerRegistryInterface.php`
- `app/code/Nebula/Component/Api/V1/OptionSourceRegistryInterface.php`
- `app/code/Nebula/Component/Api/V1/FilterOptionSourceRegistryInterface.php`
- `app/code/Nebula/Component/Api/V1/FormSaveHandlerInterface.php`
- `app/code/Nebula/Component/Model/Condition/ConditionEvaluator.php`
- `app/code/Nebula/Component/Model/Event/*.php`

---

## Command palette: filter the page entries per admin

The Cmd-K palette lists every page the role may open. A module that hides pages from its own
menu (a reduced admin mode, for example) can narrow the palette the same way, without touching
ACL. Implement `Nebula\Core\Api\V1\PaletteItemFilterInterface` and register it:

```xml
<type name="Nebula\Core\ViewModel\CommandPalette">
    <arguments>
        <argument name="itemFilters" xsi:type="array">
            <item name="acme_hide_full_admin" xsi:type="object">Acme\Simple\Model\HideFullAdminPages</item>
        </argument>
    </arguments>
</type>
```

```php
public function filter(array $items, int $adminUserId): array
{
    return array_filter($items, fn (array $i): bool => !str_contains($i['url'], '/system_config/'));
}
```

Rules:

- Filters run after the ACL pass, once per request, per logged in admin (`0` when none). They
  can only remove or replace entries the role may already open.
- Each entry is `{label, path, url}`. The result is re-indexed, so returning a filtered array
  without `array_values` is fine.
- Order is the alphabetical order of the argument keys, never module load order. Each filter
  receives the previous one's result, so prefix keys when order matters.
- With no filters registered the list is unchanged.
- Scope: page and config entries only. Record sources have their own `recordSources` argument.
