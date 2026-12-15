---
title: "Extension points: rendering"
description: "Grid column renderers, form field types, the rich-text editor and EAV field type mapping."
template: reference
edition: free
related:
  - /admin/developer/extending/extension-points/
  - /admin/developer/how-it-works/rendering/
  - /admin/developer/extending/extension-points-surfaces/
---

The seams that decide how a grid cell or a form field is drawn.


## At a glance

<div class="cards">
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#grid-column-renderers">Grid column renderers</a></h3>
<p class="card-body">How a grid cell is drawn.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#form-field-types">Form field types</a></h3>
<p class="card-body">Register a custom field type.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#the-rich-text-editor">The rich-text editor</a></h3>
<p class="card-body">Swap the editor behind textarea fields.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#eav-field-type-mapping">EAV field type mapping</a></h3>
<p class="card-body">Attribute inputs to field types.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
</div>


## Grid column renderers

**What it is.** A grid column `"type"` maps to a renderer that knows its Alpine component
name, its template, and how to render one cell.

**Contract.** `Nebula\Component\Api\V1\ColumnRendererInterface`,
`getComponentName(): string`, `getTemplate(): string`,
`render(array $column, string $key, array $item): string`. Registered on the
`columnRenderers` argument of `Nebula\Component\Model\RendererPool`.

**Example** (the in-tree seeding is `Nebula/backendGrid/etc/di.xml`, which registers ten
built-in types and a default):

```xml
<type name="Nebula\Component\Model\RendererPool">
    <arguments>
        <argument name="columnRenderers" xsi:type="array">
            <item name="sparkline" xsi:type="object">Acme\Blog\Renderer\Column\SparklineRenderer</item>
        </argument>
    </arguments>
</type>
```

```json
{ "views": { "label": "Views", "type": "sparkline", "sortable": false, "position": 40 } }
```

:::caution[A registered type renders, but the definition naming it will not lint]
`grid.schema.json` closes a column's `type` to the ten built-ins, so
`"type": "sparkline"` fails `bin/magento nebula:lint`. `--no-strict` does not help: the flag
is reserved and relaxes nothing today, and a closed enum would not be relaxed by it in any
case.

If CI has to pass, omit `type` and render the cell through a snippet instead, with
`"renderer": "snippet.sparkline"`. Take the DI-bound renderer when you want a reusable type
in PHP and can live with excluding your own module's definitions from the lint step. See
[Custom column renderer](/admin/developer/grids/examples-special/#custom-column-renderer) for the worked pair.
:::

**Status.** Wired and used in-tree, `text`, `select`, `badge`, `boolean`, `price`, `date`,
`thumbnail`, `link`, `actions` and `html` are all registered this way, with `TextRenderer` as
`defaultColumnRenderer`.

*Source: `Nebula/backendGrid/etc/di.xml`, `Nebula/backendComponent/Api/V1/ColumnRendererInterface.php`.*

## Form field types

**What it is.** A form field `"type"` maps to a template and an Alpine component.

**Contract.** Either `Nebula\Component\Api\V1\FieldRendererInterface`
(`getComponentName()`, `getTemplate()`) for a type with real behaviour, or, when the type is
just a template and a component name, a virtual type of
`Nebula\Component\Model\Registry\FieldType` with no PHP class at all. Registered on the
`fieldRenderers` argument of `RendererPool`.

**Example:** register a custom rating field in `etc/di.xml`, not an area
file, see [the rule above](/admin/developer/extending/extension-points/#declare-registries-in-etcdixml-never-in-an-area-file):

```xml
<virtualType name="Acme\Blog\Model\Registry\RatingFieldType"
             type="Nebula\Component\Model\Registry\FieldType">
    <arguments>
        <argument name="componentName" xsi:type="string">nebulaField_rating</argument>
        <argument name="template" xsi:type="string">Acme_Blog::field/rating.phtml</argument>
    </arguments>
</virtualType>

<type name="Nebula\Component\Model\RendererPool">
    <arguments>
        <argument name="fieldRenderers" xsi:type="array">
            <item name="rating" xsi:type="object">Acme\Blog\Model\Registry\RatingFieldType</item>
        </argument>
    </arguments>
</type>
```

The pool's `fieldRenderers` array ships **empty** on purpose: NebulaForm resolves its built-in
types itself, and this map is where everything else registers.

:::note[There is a second, older map]
`NebulaForm\Block\Form::$fieldTemplates` is a public constructor argument that does the
same job for forms only. It still functions, but the engine's registry is the one anything
outside a form can see, and it wins when a type is registered both ways. Register on
`RendererPool`.
:::

:::note[A registered type lints]
`form.schema.json` keeps its enum of the seventeen built-in types and, since 2026-09-13,
also accepts a lower-case identifier (`^[a-z][a-z0-9_]*$`) for a type a module registered
through `RendererPool`, so `"type": "rating"` passes `bin/magento nebula:lint`. The cost is
that a typo in a built-in name passes too, the engine falls back to `text` for a type no
renderer answers, and the page is the place that shows it. `"renderer": "snippet.rating"`
remains the route for a one-off template that is not a reusable type.
:::

**What your template receives.** `form.phtml` does not build a block for a field. It sets local
variables and `include`s your partial, so there is no view model and no `getData()`:

| Variable | What it holds |
|---|---|
| `$fKey` | The field key from the definition. |
| `$field` | The whole field node, including `label` and `validation`. |
| `$fieldType` | The resolved type string. |
| `$fieldName` | The POST name, such as `general[title]`. |
| `$fieldId` | The DOM id. |
| `$fieldValue` | The current stored value. |
| `$isRequired`, `$isDisabled`, `$isReadonly` | The resolved flags, with `disableOnEdit` and `readonlyOnEdit` already applied. |

`$block` is the `Nebula\Form\Block\Form`, and `$escaper` and `$isNew` are in scope too.

:::caution[A field that registers no model posts nothing, and says nothing]
Nebula field templates write no hidden inputs of their own. On submit,
`Alpine.store('nebulaModels').serializeAll(form)` injects them from the registered models.
A component that drops the base `init()` or `serialize()` registers no model, so its value
is simply absent from the POST. There is no console error and no validation message.
:::

**Making the value post.** Two ways, both used in-tree.

The first is a plain named input. Write an ordinary control with `name="<fieldName>"` and the
native form posts it. The shipped `file` field does exactly that, with
`<input type="file" name="<fieldName>">` and no Alpine component at all.

The second is an Alpine model. Render the control inside an `x-data` naming your component and
hand it the same config bag `field/text.phtml` builds. Extra keys pass through, and `default`
is honoured as a fallback for `value`:

```php title="view/adminhtml/templates/field/rating.phtml"
<?php
$config = json_encode([
    'fieldName' => $fieldName,
    'value' => (string) ($fieldValue ?? ''),
    'disabled' => $isDisabled,
    'required' => $isRequired,
    'validation' => $field['validation'] ?? [],
], JSON_UNESCAPED_SLASHES);
?>
<div x-data="nebulaField_rating(<?= $escaper->escapeHtmlAttr((string) $config) ?>)">
    <input type="hidden" x-model="value">
</div>
```

Then register a component under that exact name. `window.NebulaField.base(config)` is installed
on every admin page by `nebula-core.js` and hands back a ready object:

<details>
<summary>Show the rating field component</summary>

```js title="view/adminhtml/web/js/rating-field.js"
const register = () => window.Alpine.data('nebulaField_rating', (config) => Object.assign(
    window.NebulaField.base(config),
    { stars: [1, 2, 3, 4, 5] }
));

document.addEventListener('alpine:init', register);
if (window.Alpine) {
    register();
}
```

</details>


It carries `value`, `fieldName`, `disabled`, `required`, `validation` and `error`, plus four
methods:

| Method | What it does |
|---|---|
| `init()` | Registers the model on the store under `'field:' + fieldName`. |
| `serialize()` | Returns `[{name: fieldName, value}]`, or `[]` when the field is disabled or has no `fieldName`. |
| `validate()` | Returns `true` for a disabled field. Otherwise runs `Nebula.validateField()` on a `[data-validate]` descendant, falling back to `Nebula.validateValue(value, validation)`. |
| `destroy()` | Unregisters the model. |

`Object.assign` on top of the base is the safe shape, because your own state is added and all
four methods survive. A literal that spreads only some of them is what produces the silent
empty POST above.

A model can also be registered by hand without the factory. The store methods are
`register(name, model)` and `unregister(name)`, the key is `'field:'` followed by the POST
name, and the model owes `serialize()` plus an optional `validate()` and `destroy()`. See
[CSS and JavaScript in your module](/admin/developer/extending/css-and-js/).

:::note[`componentName` is a declaration, not a binding]
`Block\Form::getFieldTemplateOverride()` reads only `RendererPool::getFieldTemplate()`.
Nothing in the form path calls `getFieldComponent()`, so the `componentName` argument on a
`FieldType` virtual type never reaches the browser. What the browser resolves is whatever
your template writes in `x-data`. Keep the two identical by convention.
:::

**Status.** Available for extension modules. No module in the metapackage registers a field type, so `fieldRenderers` is empty on a
stock install and every type a form asks for is one of the sixteen NebulaForm ships.

:::note[`pagebuilder` is in the schema enum and renders as text]
`form.schema.json` still lists `pagebuilder` among the built-in types, left over from
`Nebula_PageBuilder`, which was [removed from the free
package](/admin/developer/getting-started/release-notes/). Nothing registers it and NebulaForm ships no
`field/pagebuilder.phtml`, so a field declaring it lints and renders as a text input. Do not
write it into a new definition.
:::

*Source: `src/module-nebula-component/etc/di.xml`, `src/module-nebula-component/Api/V1/FieldRendererInterface.php`, `src/module-nebula-form/view/adminhtml/templates/form.phtml`, `src/module-nebula-form/view/adminhtml/templates/field/text.phtml`.*

## The rich-text editor

**What it is.** What a `wysiwyg` field renders as. Swapping it replaces the editor everywhere a
Nebula form asks for one, with no definition edit.

**Contract.** `Nebula\Form\Model\Field\WysiwygRendererInterface`, one method returning the
complete HTML of the control:

```php
public function render(
    string $fieldId,       // the element id
    string $fieldName,     // the POST field name
    string $value,         // the current stored value
    string $json,          // the pre-encoded config blob for the Alpine component
    string $validateAttr,  // the pre-built validation attribute string
    string $inputClass     // the CSS class for the input
): string;
```

Unlike every other seam on this page it is swapped by `<preference>`, not by a registry binding.
`Nebula/backendForm/etc/di.xml` declares the global default, `DefaultWysiwygRenderer`, which is a
plain `nebulaField_textarea` textarea. A module overrides it in its own `etc/adminhtml/di.xml`:

```xml
<!-- etc/adminhtml/di.xml -->
<preference for="Nebula\Form\Model\Field\WysiwygRendererInterface"
            type="Acme\Editor\Model\Field\AcmeWysiwygRenderer"/>
```

`Nebula_Quill` is the worked in-tree case, and it shows the manners expected of an
override: `QuillWysiwygRenderer` delegates back to `DefaultWysiwygRenderer` whenever
`cms/wysiwyg/editor` is not set to its own adapter. Keep a fallback of your own.

:::caution[This contract is outside `Api\V1`]
It lives in `Model\Field` and carries no `@api` annotation, so it has no versioning promise.
It is the one exception to both rules stated at the top of this page.
:::

**Status.** Wired and used in-tree. The default ships, and `Nebula_Quill` overrides it.

*Source: `Nebula/backendForm/etc/di.xml`, `Nebula/backendForm/Model/Field/WysiwygRendererInterface.php`, `Nebula/backendQuill/etc/adminhtml/di.xml`.*

## EAV field type mapping

**What it is.** Which Nebula field type an EAV attribute's `frontend_input` renders as, on EAV
forms (product, category, customer).

**Contract.** The `frontendInputMap` constructor argument on
`Nebula\Form\Model\Field\EavFieldTypeMapper`. Your map is merged **over** the built-in
defaults (`text`, `textarea`, `select`, `multiselect`, `boolean` → `toggle`, `date`,
`datetime` → `date`, `price`/`weight` → `number`, `media_image` → `image`,
`gallery` → `skip`, `hidden`), with `text` as the fallback for anything unknown.

```xml
<type name="Nebula\Form\Model\Field\EavFieldTypeMapper">
    <arguments>
        <argument name="frontendInputMap" xsi:type="array">
            <item name="swatch_visual" xsi:type="string">swatch</item>
        </argument>
    </arguments>
</type>
```

A per-field `"type"` override in the form definition beats the map entirely.

**Status.** Wired, no in-tree binding, the defaults live in the class, and no shipped module
overrides them.

*Source: `Nebula/backendForm/Model/Field/EavFieldTypeMapper.php`.*
