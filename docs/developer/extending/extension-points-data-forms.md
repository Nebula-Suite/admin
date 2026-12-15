---
title: "Extension points: data and forms"
description: "Data providers, collections, option sources, pickers, entity references, save handlers, pagers and validators."
template: reference
edition: free
related:
  - /admin/developer/extending/extension-points/
  - /admin/developer/forms/form-reference/
  - /admin/developer/grids/data-providers/
  - /admin/developer/extending/extension-points-rendering/
---

The seams that feed grids and forms with data, and the ones that save and validate it.

## At a glance

<div class="cards">
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#grid-and-form-data-providers">Grid and form data providers</a></h3>
<p class="card-body">Where rows and records come from.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#grid-collections">Grid collections</a></h3>
<p class="card-body">Collections behind a grid.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#option-sources">Option sources</a></h3>
<p class="card-body">Options for selects.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#selection-picker-sources">Selection picker sources</a></h3>
<p class="card-body">Pickers that search.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#entity-references">Entity references</a></h3>
<p class="card-body">Ids rewritten to stable keys.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#save-handlers">Save handlers</a></h3>
<p class="card-body">Custom save logic.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#record-pagers">Record pagers</a></h3>
<p class="card-body">Previous and next record.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#field-validators">Field validators</a></h3>
<p class="card-body">Server rules for a field.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#field-level-acl">Field-level ACL</a></h3>
<p class="card-body">Per field permissions.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
</div>


## Data

### Grid and form data providers

**What it is.** The alias in `dataSource.provider` naming what fetches rows or an entity.

**Contract.** `Nebula\Component\Api\V1\DataProviderRegistryInterface`, implemented by
`Model\Registry\DataProviderRegistry`; providers implement
`Api\V1\GridDataProviderInterface` or `Api\V1\FormDataProviderInterface`.

```xml
<type name="Nebula\Component\Model\Registry\DataProviderRegistry">
    <arguments>
        <argument name="bindings" xsi:type="array">
            <item name="acme.blog.stats" xsi:type="string">Acme\Blog\Model\DataProvider\StatsProvider</item>
        </argument>
    </arguments>
</type>
```

**Status.** Wired and used in-tree, `grid.collection` (the generic collection-backed provider
that gives any grid pagination, sort, search and filtering for free) is registered this way,
and six more modules add their own.

*Source: `Nebula/backendGrid/etc/di.xml`, `Nebula/backendStore/etc/di.xml`, `Nebula/backendUser/etc/di.xml`.*

### Grid collections

**What it is.** The alias in `dataSource.config.collection`, resolved to a collection class.

**Contract.** `Nebula\Grid\Api\V1\CollectionRegistryInterface`, implemented by
`Nebula\Grid\Model\Registry\CollectionRegistry`. It also exposes
`register(string $alias, string $className)` for runtime registration.

```xml
<type name="Nebula\Grid\Model\Registry\CollectionRegistry">
    <arguments>
        <argument name="bindings" xsi:type="array">
            <item name="acme_blog.post.collection"
                  xsi:type="string">Acme\Blog\Model\ResourceModel\Post\Collection</item>
        </argument>
    </arguments>
</type>
```

**Status.** Wired and used in-tree, seeded from `NebulaTheme`, `NebulaStore`, `NebulaUser`,
`NebulaSystem`, `NebulaReports`, `NebulaLandingPage` and `NebulaCrudFixture`.

*Source: `Nebula/backendGrid/etc/di.xml`, `Nebula/backendCrudFixture/etc/di.xml`.*

### Option sources

**What it is.** The class behind a field's `optionsSource` (form selects) or a column's
`filterOptionsSource` (grid filters).

**Contract.** `Nebula\Component\Api\V1\OptionSourceRegistryInterface` and
`Api\V1\FilterOptionSourceRegistryInterface`. A source is any class with the method the
definition names in `optionsMethod`, defaulting to `toOptionArray()`.

```xml
<type name="Nebula\Component\Model\Registry\OptionSourceRegistry">
    <arguments>
        <argument name="bindings" xsi:type="array">
            <item name="acme.blog.category" xsi:type="string">Acme\Blog\Model\Source\Category</item>
        </argument>
    </arguments>
</type>
```

Adapted from `Nebula/backendStore/etc/adminhtml/di.xml`, which binds `nebula.store.group`.

:::note[Verify the binding with the linter]
A missing alias and a misspelled `optionsMethod` both render as a select with no options,
with no error anywhere. `bin/magento nebula:lint:options` resolves every alias in every
definition and checks the method exists, run it in CI. See
[CLI reference](/admin/developer/operations/cli/#nebulalintoptions).
:::

**Status.** Wired and used in-tree, in both registries, from `NebulaStore`, `NebulaTheme`,
`NebulaSystem`, `NebulaReports` and `NebulaComponent` itself.

*Source: `Nebula/backendStore/etc/adminhtml/di.xml`, `Nebula/backendComponent/etc/adminhtml/di.xml`.*

### Selection picker sources

**What it is.** A searchable source of selectable items for the `nebulaSelection` picker, served
by two generic endpoints under the `nebula` front name.

**Contract.** `Nebula\Component\Api\V1\SelectionSourceInterface`,
`search(string $query, int $page, int $pageSize, array $exclude): array`,
`resolve(array $values): array` to render already-chosen values, and `getAclResource(): string`,
which both endpoints check before answering. An unknown source alias is denied.

```xml
<type name="Nebula\Component\Model\Selection\SelectionSourceRegistry">
    <arguments>
        <argument name="sources" xsi:type="array">
            <item name="acme_blog_post" xsi:type="object">Acme\Blog\Model\Selection\PostSource</item>
        </argument>
    </arguments>
</type>
```

**The two endpoints.** Registering a source serves both at once.

| Endpoint | Calls | Returns |
|---|---|---|
| `nebula/selection/search?source=<alias>&q=&page=&limit=&exclude=` | `search()` | `{ items, hasMore }`. The controller fetches one row past `limit` to compute `hasMore`. `limit` defaults to 50 and is capped at 100. |
| `nebula/selection/resolve?source=<alias>&values=a,b,c` | `resolve()` | `{ items }`, turning stored values back into labelled rows for an already-populated control. |

The interface parameter is named `$pageSize` but the query parameter is `limit`. In-tree,
`resolve` is what the rule editor uses to show saved SKUs as product names.

A grid `filter: "picker"` does not call the resolve endpoint for its closed-control label:
`Nebula\Grid\Model\PickerLabelResolver` calls the same source's `resolve()` server-side
while rendering, and shows "no longer listed" when a value resolves to nothing.

:::note[One legacy endpoint survives]
`nebula/grid/productSearch?q=&limit=&exclude=` is a product-only autocomplete kept for
back-compat. It delegates to the same `ProductSource`, defaults `limit` to 20 and caps it at
100, and is still fetched by the bundle-options wizard. New code uses
`nebula/selection/search` with the `catalog_product` source, which is what
`snippet/product_selector.phtml` already does.
:::

**Status.** Wired and used in-tree. Three aliases ship: `catalog_product` from NebulaGrid,
`catalog_category` from NebulaTheme, and `nebula_landing_page` from NebulaLandingPage, whose
`Model\Selection\LandingPageSource` is what the hub field on the landing-page form searches
through the `snippet.landing_page_hub` renderer. The alias string is what goes in a picker
filter's `filterSource`, so "a landing-page source" is not something you can type there.

*Source: `Nebula/backendGrid/etc/adminhtml/di.xml`, `Nebula/backendTheme/etc/adminhtml/di.xml`, `Nebula/backendLandingPage/etc/adminhtml/di.xml`, `Nebula/backendComponent/Api/V1/SelectionSourceInterface.php`.*

### Entity references

**What it is.** Which of a component's stored fields hold a reference to another entity, so
export and import can rewrite ids without the exporter knowing the component exists.

**Contract.** `Nebula\Component\Api\V1\ReferenceResolverInterface`, three methods:

| Method | Used by | Returns |
|---|---|---|
| `getSupportedMatches(): array` | `nebula:lint` | The stable keys this resolver understands, such as `['url_key', 'path']`. A `match` outside the list is rejected. |
| `toKey(int\|string $id, string $match): ?string` | Export | The stable key, or `null` when the entity no longer exists. |
| `toId(string $key, string $match): int\|string\|null` | Import | The local id, or `null` when nothing on this install matches. |

Neither `toKey()` nor `toId()` throws. The caller reports the `null` rather than writing an
unresolvable key or a dangling id.

Bind on `Nebula\Component\Model\Registry\ReferenceResolverRegistry` under the alias a
definition uses as `type`. Put it in your module's **global** `etc/di.xml`, because the resolvers
serve the CLI linter and the export and import paths, not only adminhtml. An
`etc/adminhtml/di.xml` declaration would replace the global `bindings` array rather than extend
it:

```xml
<!-- etc/di.xml -->
<type name="Nebula\Component\Model\Registry\ReferenceResolverRegistry">
    <arguments>
        <argument name="bindings" xsi:type="array">
            <item name="catalog_category" xsi:type="string">Acme\Blog\Model\Reference\CategoryResolver</item>
        </argument>
    </arguments>
</type>
```

The declaration lives in the component's own JSON:

<details>
<summary>Show the references declaration</summary>

```json
"references": {
  "category_id": { "type": "catalog_category", "match": "url_key" },
  "categories":  { "type": "catalog_category", "match": "url_key", "many": true },
  "identifier":  { "type": "cms_block",        "match": "identifier" },
  "image":       { "type": "media",            "match": "path" }
}
```

</details>


`match` names the stable key the id is rewritten to, and must be one the resolver returns from
`getSupportedMatches()`. `nebula:lint` fails on a `type` no resolver is registered for and on a
`match` no resolver supports, so a declaration cannot sit quietly unbacked.

**What it deliberately does not cover.** A field whose stored value is a directive string
(`{{widget …}}`, `{{customVar …}}`) or rich text containing one carries its ids *inside* the
directive, not in the field value, so no field-level declaration can remap it. Widget,
variable, raw-HTML and WYSIWYG fields are in that class and need a directive-level pass.

**Status.** Wired, no in-tree binding, no resolver ships in this package, and the linter is
what keeps the seam from decaying.

*Source: `Nebula/backendComponent/Api/V1/ReferenceResolverInterface.php`, `Nebula/backendComponent/etc/di.xml`, `Nebula/backendComponent/Model/Component/ReferenceValidator.php`.*

## Forms

### Save handlers

**What it is.** A form declares `"saveHandler": "acme.thing"` and your module owns persistence.
Without one, the pipeline saves through `dataSource.repository`.

**Contract.** `Nebula\Component\Api\V1\FormSaveHandlerInterface`,
`save(array $data, array $context = []): array`, returning at least `entityId`. Registered on
`Model\Registry\SaveHandlerRegistry`.

```xml
<type name="Nebula\Component\Model\Registry\SaveHandlerRegistry">
    <arguments>
        <argument name="bindings" xsi:type="array">
            <item name="acme.blog.post" xsi:type="string">Acme\Blog\Model\Form\PostSaveHandler</item>
        </argument>
    </arguments>
</type>
```

Either way, `SavePipeline` dispatches `nebula_form_save_before` and `nebula_form_save_after`
around the persistence step, and what a `_before` observer leaves in `setData()` is what gets
saved. `SavePipeline::around()` is a third entry point: an entity-specific save controller that
owns its own persistence hands the pipeline a callback and gets the events without inventing a
save handler.

**Status.** Wired, no in-tree binding, the registry ships empty, because every shipped surface
has an entity-specific save controller. The seam is live for third-party forms and for CRUD
generator output, and the events fire for the shipped controllers that route through
`SavePipeline::around()`.

*Source: `Nebula/backendComponent/etc/di.xml`, `Nebula/backendComponent/Api/V1/FormSaveHandlerInterface.php`, `Nebula/backendForm/Model/Form/SavePipeline.php`.*

### Record pagers

**What it is.** The previous / next record arrows on an edit form. What "previous" and "next"
mean is the implementation's decision, usually the order of the grid the user came from.

**Contract.** `Nebula\Form\Api\V1\RecordPagerInterface`,
`getPrevId(string $currentId): ?string`, `getNextId(string $currentId): ?string`. Bound by
alias on `Nebula\Form\Model\Registry\RecordPagerRegistry`, and named from the form
definition as `settings.pager.provider`.

```xml
<type name="Nebula\Form\Model\Registry\RecordPagerRegistry">
    <arguments>
        <argument name="bindings" xsi:type="array">
            <item name="acme_post" xsi:type="string">Acme\Blog\Model\RecordPager\PostRecordPager</item>
        </argument>
    </arguments>
</type>
```

**Status.** Wired and used in-tree, `NebulaTheme` binds `review`.

*Source: `Nebula/backendTheme/etc/di.xml`, `Nebula/backendForm/Api/V1/RecordPagerInterface.php`.*

### Field validators

**What it is.** Server-side validation for one field, beyond the rules the `validation` object
already expresses.

**Contract.** `Nebula\Form\Api\V1\FieldValidatorInterface`, one method:
`validate(string $field, mixed $value, array $rules): ?string`. Return `null` when the value is
valid, or the message string to fail the field. `$field` is the field key and `$rules` is the
whole `validation` object for that field, so a validator can read its own extra keys out of it.

**Binding.** None. This is the one seam on the page with no registry and no alias:
`Nebula\Form\Model\Validator` resolves the raw class name from `validation.custom` through
the ObjectManager, so the class needs no `di.xml` entry at all.

```json
{
  "vat_id": {
    "label": "VAT ID",
    "validation": { "required": true, "custom": "Acme\\Tax\\Model\\Validator\\VatId" }
  }
}
```

`validation.custom` is therefore the one definition key that legitimately carries a class name
rather than an alias. The rule about registry aliases at the top of this page applies to
`dataSource`, not to this.

:::caution[A wrong class name here fails open]
A class named in `validation.custom` that does not implement `FieldValidatorInterface` is
skipped in silence, and the field simply passes validation. A typo produces no error.
:::

**Status.** Wired, no in-tree binding. No shipped form declares `validation.custom`. See
[Saving and validation](/admin/developer/forms/saving-and-validation/).

*Source: `Nebula/backendForm/Api/V1/FieldValidatorInterface.php`, `Nebula/backendForm/Model/Validator.php`.*

### Field-level ACL

**What it is.** Attributes that a role must hold a specific ACL resource to write, enforced on
the form *and* on the API and import paths.

**Contract.** The `protectedAttributes` argument on
`Nebula\Form\Model\Field\FieldAclGuard`, a map of ACL resource id to the attribute
codes it protects.

```xml
<type name="Nebula\Form\Model\Field\FieldAclGuard">
    <arguments>
        <argument name="protectedAttributes" xsi:type="array">
            <item name="Acme_Blog::post_publish" xsi:type="array">
                <item name="published_at" xsi:type="string">published_at</item>
                <item name="is_featured" xsi:type="string">is_featured</item>
            </item>
        </argument>
    </arguments>
</type>
```

Use **attribute codes, not form field ids**: the API and import paths never see a form, and
those are exactly the paths a form-only gate misses.

**Status.** Wired and used in-tree, `Nebula_Roles` protects six price attributes and
two inventory attributes this way. See [ACL resources](/admin/developer/reference/acl-and-events/#acl-resources).

*Source: `Nebula/backendRoles/etc/di.xml`.*
