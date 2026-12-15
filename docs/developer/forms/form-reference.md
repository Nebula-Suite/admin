---
title: "Form reference"
description: "Every key a form definition may carry, as the PHP engine actually reads it."
template: reference
edition: free
related:
  - /admin/developer/forms/your-first-form/
  - /admin/developer/forms/saving-and-validation/
  - /admin/developer/forms/eav-forms/
  - /admin/developer/forms/form-overlays/
---

Every key a form definition may carry, as the PHP engine actually reads it. This page
covers flat, table-backed forms (`Nebula\Form\Block\Form`). Attribute-driven
forms have their own page: [EAV forms](/admin/developer/forms/eav-forms/).

A form lives at `view/adminhtml/form/<id>.json` inside a module. It reaches a screen in
one of two ways:

- it **claims a route** with the `route` key, and the engine injects itself into that
  admin page; or
- it is **mounted from layout XML**, like a grid:

```xml
<referenceContainer name="content">
    <block class="Nebula\Form\Block\Form" name="nebula.cms_block_edit">
        <arguments>
            <argument name="form_id" xsi:type="string">cms_block_edit</argument>
        </arguments>
    </block>
</referenceContainer>
```

## Parts of this reference

<div class="cards">
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="/admin/developer/forms/form-reference-settings/">Form reference: settings and fieldsets</a></h3>
<p class="card-body">Titles, URLs, buttons and the fieldsets that group fields, as the engine reads them.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="/admin/developer/forms/form-reference-fields/">Form reference: fields</a></h3>
<p class="card-body">The keys every field takes and the options of each field type.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="/admin/developer/forms/form-reference-validation-layout/">Form reference: validation and layout tree</a></h3>
<p class="card-body">Rule names and parameters, then the layout tree that arranges the fields.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="/admin/developer/forms/form-reference-full-example/">Form reference: full example and schema gaps</a></h3>
<p class="card-body">A complete shipped form, then the keys the schema accepts but the engine ignores, and the reverse.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
</div>

<section class="panel">

## Top level

| Key | Type | Default | What it does |
| --- | --- | --- | --- |
| `id` | string | None | The definition identifier. A base file sets it; an overlay from another module omits it. |
| `acl` | string | *none, denied* | Magento ACL resource guarding the form. |
| `route` | string \| array | None | Admin full-action-name(s) this form mounts on, lower-cased (`cms_block_edit`, `adminhtml_system_store_editstore`). |
| `routeWhen` | object | None | Narrows a route to the requests this form owns. See [routeWhen](#routewhen). |
| `replaces` | string \| array | None | Core block name(s) to remove from the page it mounts on. |
| `replacesClass` | string \| array | None | Core block *class* name(s) to suppress, for pages whose blocks have no stable name. |
| `dataSource` | object | None | Which provider loads the record. See [dataSource](#datasource). |
| `settings` | object | `{}` | Title, URLs, buttons, chrome. See [settings](/admin/developer/forms/form-reference-settings/#settings). |
| `fieldsets` | object (map) | `{}` | The fields themselves. See [fieldsets](/admin/developer/forms/form-reference-settings/#fieldsets). |
| `layout` | array | None | An optional layout tree that arranges the fields declared in `fieldsets`. See [The layout tree](/admin/developer/forms/form-reference-validation-layout/#the-layout-tree). |
| `hiddenFields` | object | `{}` | Literal hidden inputs: `name → value`. They win over `settings.hiddenInputs` on a name collision. |

**Source:** `Nebula/backendForm/Block/Form.php`,
`Nebula/backendForm/Model/Form/RouteFormMap.php`,
`Nebula/backendComponent/Model/Authorization/DefinitionAccessControl.php`.

:::caution[`acl` is default-deny]
A form with no `acl`, or an empty one, is refused and a warning naming the
definition is logged. There is no implicit fallback resource.
:::

The definition normalizer strips `_warning`, `_generated` and `_meta` before anything
reads the form.

### route

```json
{
  "id": "cms_block_edit",
  "route": "cms_block_edit",
  "replaces": "cms_block_form"
}
```

`route` is the admin full-action-name, `<route>_<controller>_<action>`, and may be a
list when one form serves both the create and the edit action. The engine builds a
reverse map of route → form once, injects a `Block\Form` into the matching page, and
removes whatever `replaces` / `replacesClass` name.

- `replaces` removes a core block by layout name (`referenceBlock remove`).
- `replacesClass` suppresses a block by class, for controllers that build their layout
  in PHP and give the block no name worth matching.

### routeWhen

A full action name identifies a page almost everywhere. Where it does not, `routeWhen`
narrows it. Several forms may declare the same route as long as each guards it
differently; the most specific match wins, and an unguarded form is the route's
fallback. Every entry must hold.

| Value | Meaning |
| --- | --- |
| a scalar | the key must equal it |
| `null` | the key must be **absent** (mirrors `Request::has()`, so `?product=` counts as present) |
| `true` | the key must be present, with any value |

Two sources are read: `registry` (values a controller put in `Magento\Framework\Registry`
before forwarding) and `param` (values on the current request).

Core's store screens forward `EditWebsite`, `EditGroup` and `EditStore` all to
`editStore`, and tell them apart by the registry:

```json
{
  "id": "store_website_edit",
  "route": "adminhtml_system_store_editstore",
  "routeWhen": {
    "registry": {"store_type": "website"}
  }
}
```

Core's URL rewrite screen picks one of four edit blocks off request params, so the
generic form claims the action only when none of the specific ones apply:

```json
{
  "id": "url_rewrite_edit",
  "route": "adminhtml_url_rewrite_edit",
  "routeWhen": {
    "param": {"product": null, "category": null, "cms_page": null}
  },
  "replacesClass": "Magento\\UrlRewrite\\Block\\Edit"
}
```

Two definitions that guard one route the same way collide; the engine keeps the first
and logs a warning naming both.

**Source:** `Nebula/backendForm/Model/Form/RouteFormMap.php`,
`Nebula/backendForm/Model/Form/RouteConditionEvaluator.php`,
`Nebula/backendForm/Plugin/InjectFormLayout.php`.

</section>

<section class="panel">

## dataSource

```json
{
  "dataSource": {
    "provider": "cms_block.form",
    "config": {"identifierParam": "block_id"}
  }
}
```

| Key | Type | Default | What it does |
| --- | --- | --- | --- |
| `provider` | string | None | Registered form-data-provider alias. It is asked for the record with `['entityId' => <id>\|null]`. |
| `config` | object | `{}` | Forwarded to the provider verbatim. |
| `config.identifierParam` | string | `id` | Request param carrying the record id. Also used to build the save and delete URLs, and as the fallback name of the hidden id input. |
| `repository` | string | None | The default save path when the definition declares no `saveHandler`: `SavePipeline::saveViaRepository()` loads an existing record with this class's `getById()` and persists with `save()`. |
| `model` | string | None | Same path, for a record with no id yet: the class instantiated and filled before the repository saves it. |

**Source:** `Nebula/backendForm/Block/Form.php`,
`Nebula/backendForm/Model/Form/HiddenInputResolver.php`.

A **new** record still asks the provider, with a null id, and the definition's field
`default` values are merged underneath whatever comes back. A provider with nothing to
say for a new record returns `[]`.

### The generic entity provider

`Nebula\Form\Model\DataProvider\EntityProvider` needs no PHP of its own; it reads
these `config` keys:

| Key | Type | Default | What it does |
| --- | --- | --- | --- |
| `repository` | string | None | Repository FQCN; the record is loaded with `getById()`. |
| `dataProviderClass` | string | None | An existing Magento UI data provider to borrow the data from; the repository path is the fallback when it throws. |
| `providerName` | string | `dataProviderClass` | `name` argument handed to that provider. |
| `primaryFieldName` | string | `entity_id` | `primaryFieldName` argument handed to it. |
| `requestFieldName` | string | `id` | `requestFieldName` argument handed to it. |

**Source:** `Nebula/backendForm/Model/DataProvider/EntityProvider.php`.

### Reserved keys a provider may return

Data keys beginning with `_` are engine-reserved rather than fields:

- `_can_delete: false`, hides the Delete button for *this* record (chrome only; the
  controller behind the button still decides);
- `_notices: [{type, message}, …]`, notices rendered above the form (`warning`,
  `error`, `success`; anything else is clamped to `warning`);
- `_options: {"<field key>": [rows…]}`, an option list scoped to this record, which
  beats the field's own `options` and `optionsSource`.

</section>

<section class="panel">

## See also

- [EAV forms](/admin/developer/forms/eav-forms/), attribute-driven forms (`type: "eav"`).
- [Saving and validation](/admin/developer/forms/saving-and-validation/), the two save paths in full.
- [Extending a shipped form](/admin/developer/forms/form-overlays/), overlays, `position` and `$remove`.
- [Snippets](/admin/developer/snippets/), what a `renderer` receives.

</section>
