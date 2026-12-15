---
title: "Extension points"
description: "Every seam a third-party module can use to extend Nebula without editing it."
template: reference
edition: free
related:
  - /admin/developer/extending/extension-points-rendering/
  - /admin/developer/extending/extension-points-data-forms/
  - /admin/developer/extending/extension-points-surfaces/
  - /admin/developer/extending/extension-points-theme-events/
---


Every seam a third-party module can use to extend Nebula without editing it. They all obey
one rule:

> Adding a field, a column, a save behaviour or a grid should take **one adapter and one
> definition, never an edit to a `switch` inside the engine.**

Each entry below says what the seam is, which interface or class it runs through, a minimal
working example adapted from a real in-tree usage, and its honest status: **wired and used
in-tree** (something in this package binds into it, so it is exercised on every install) or
**wired, no in-tree binding** (the seam is live and tested, but nothing here uses it yet).

## Pages

- [Extension points: rendering](/admin/developer/extending/extension-points-rendering/): Grid column renderers, form field types, the rich-text editor and EAV field type mapping.
- [Extension points: data and forms](/admin/developer/extending/extension-points-data-forms/): Data providers, collections, option sources, pickers, entity references, save handlers, pagers and validators.
- [Extension points: chrome and surfaces](/admin/developer/extending/extension-points-surfaces/): Menus, dashboard cards, widgets, media, merchandising and email template seams.
- [Extension points: theme seams and events](/admin/developer/extending/extension-points-theme-events/): Theme level seams and the events Nebula dispatches.

## Two rules that apply everywhere

### Registry alias, not class name

:::caution[The engine rejects fully qualified class names in definition JSON]
`dataSource.provider` and `dataSource.config.collection` take **registered aliases**, not
class names. A registry resolves an alias it knows; anything else raises
`UnknownAliasException` naming the alias and listing the ones that are registered.

```json
{
  "dataSource": {
    "provider": "grid.collection",
    "config": { "collection": "acme_blog.post.collection" }
  }
}
```

```json
{
  "dataSource": {
    "provider": "grid.collection",
    "config": { "collection": "Acme\\Blog\\Model\\ResourceModel\\Post\\Collection" }
  }
}
```

The second form is rejected at render time, and the health check only half covers it.
`bin/magento nebula:doctor` reports `Grid collections (disallowed FQCN)` for a collection
value that contains a backslash **and** starts with none of the namespaces in its
`allowedCollectionNamespaces` argument, which is `Magento\`, `Nebula\`, `Qoliber\` and `Siteation\` by
default and is bound on `Nebula\Component\Console\Command\DoctorCommand`. A class name
inside one of those four namespaces is not counted, so doctor exits 0 on it. `nebula:lint`
does not catch it either, because the grid schema types `dataSource.config.collection` as a
plain string. Such a definition fails at render instead:
`Nebula\Grid\Model\DataProvider\CollectionProvider` catches the `UnknownAliasException`,
logs `NebulaGrid: unknown collection alias` and returns zero rows, so the grid renders empty
with no visible error and no failed request.

Widen or tighten the gate through that same argument. A vendor that namespaces its own
collections adds its prefix; an install that wants every FQCN reported removes the entries.

```xml
<type name="Nebula\Component\Console\Command\DoctorCommand">
    <arguments>
        <argument name="allowedCollectionNamespaces" xsi:type="array">
            <item name="acme" xsi:type="string">Acme\</item>
        </argument>
    </arguments>
</type>
```

The indirection is what makes a collection swappable: a merchant or a Pro package rebinds
the alias in `di.xml` and every definition naming it follows, with no JSON edit.
:::

*Source: `Nebula/backendGrid/Model/Registry/CollectionRegistry.php`, `Nebula/backendComponent/Model/Registry/AbstractRegistry.php`, `Nebula/backendComponent/Console/Command/DoctorCommand.php`.*

### Bind class names, not objects

Alias registries take `xsi:type="string"` and resolve through the ObjectManager on first use:

```xml
<item name="acme.thing" xsi:type="string">Acme\Module\Model\Thing</item>
```

An `xsi:type="object"` binding still works, but it forfeits the laziness. Magento resolves the
object items of a DI array argument when it builds the type that *owns* the argument, not when
something reads them, so an object-bound registry constructs every binding in the estate on
every page that touches the registry at all. That is a slow page right up until one binding
depends on a module the install has disabled, at which point it is a fatal one on a page that
never asked the question.

The pools that take `xsi:type="object"` (renderer pool, media capability pool, menu badge and
dashboard action providers) do so because their contents are asked for on the page that owns
them.

*Source: `Nebula/backendComponent/Model/Registry/AbstractRegistry.php`, `Nebula/backendComponent/Model/SnippetViewModelRegistry.php`.*

### Declare registries in `etc/di.xml`, never in an area file

Every registry on this page is an array argument that many modules contribute to. Magento
merges the `di.xml` files of one area deeply, but an argument declared in
`etc/adminhtml/di.xml` **replaces** the merged global declaration of that argument for
adminhtml requests. One module declaring `fieldRenderers` under `etc/adminhtml/` therefore
wipes every field type registered globally by anyone else, Nebula's own included, and a
module declaring `DataProviderRegistry` bindings there would empty every Nebula grid.

Measured on 2026-09-13, when an extension's custom field type rendered as
a text input: the merged adminhtml configuration held one registration and nothing else, because a
module then in the package had declared `fieldRenderers` in an area file. Nebula's own modules
now declare all eight engine registries globally only, `RendererPool`, `DataProviderRegistry`,
`OptionSourceRegistry`, `FilterOptionSourceRegistry`, `SaveHandlerRegistry`,
`ReferenceResolverRegistry`, `CollectionRegistry` and `Translations`'s `providers`, and a
repository test forbids the area form. For modules on an install, `bin/magento nebula:doctor`
prints a red `Registries declared in an area di.xml` line naming the module, the area and the
type.

The rule holds for any array argument another module also contributes to, the menu icon
registry, the snippet view model registry, a capability pool. Put it in `etc/di.xml`.

*Source: `Nebula/backendComponent/Model/Diagnostics/AreaRegistryCheck.php`, `Nebula/backendComponent/Test/Unit/Etc/RegistriesAreDeclaredGloballyTest.php`.*

### The `Api\V1` versioning policy

Every public namespace lives under `Api\V1`, `Nebula\Component\Api\V1\ColumnRendererInterface`,
`Nebula\Grid\Api\V1\Data\GridViewInterface`, and so on. Existing sub-namespaces nest
inside (`Api\V1\Data`).

The reason is that a breaking change to a versioned contract is additive: a `V2` ships beside
`V1` and consumers move when they are ready. Unversioned, the first breaking change to a public
interface forces a major version of the whole package.

The cost accepted with it is that `V1` on an internal seam implies a stability promise it may
not need. Two boundaries are deliberate:

- **CRUD generator output is not versioned.** The generator scaffolds interfaces in your
  module's own vendor namespace. That is your contract, not Nebula's, and nobody ships a `V2`
  of a generated interface. Templates emit plain `Api\`.
- **There are no `class_alias` shims.** Pre-1.0 there are no external implementers, and an
  alias layer nobody needs is a second convention to explain.

Every interface on this page is a supported third-party contract. Treat the `Api\V1` namespace
itself as the stability signal, not the `@api` annotation. The annotation is applied unevenly in
the current tree, where 11 of the 51 `Api\V1` interfaces carry it, so its absence on a seam
documented here does not mean the seam is internal. Inside `Nebula\Media\Api\V1`,
`MediaCapabilityInterface`, `MediaThumbnailProviderInterface` and `MediaPathSubscriberInterface`
carry `@api` while `MediaUsageSourceInterface`, documented in the same table below, does not.

One seam on this page sits outside `Api\V1` altogether, the rich-text editor renderer, and
carries no versioning promise. Its entry says so.

## Extending without PHP

Two seams need no class at all, and are documented with the feature they extend:

- **JSON overlays.** Drop a definition with the same id in your own module and it merges over
  the shipped one, add a column, retitle a field, change a default. See
  [Extending a shipped grid](/admin/developer/grids/grid-overlays/) and
  [Extending a shipped form](/admin/developer/forms/form-overlays/).
- **Snippets.** Inject your own template into a shipped screen at a declared point, with a
  ViewModel bound through `SnippetViewModelRegistry` above. See [Snippets](/admin/developer/snippets/).

A third needs neither a class nor a definition, only XML.

### Role templates

A module contributes admin role templates by shipping `etc/roles.xml`, validated against
`urn:magento:module:Nebula_Roles:etc/roles.xsd`. It is an ordinary merged Magento XML
config, a reader over every module's `etc/roles.xml`, so a third-party extension can contribute a
template for its own resources and the shipped set is not privileged over anyone else's. A
duplicate `template/@id` across modules is rejected by the schema's `uniqueTemplateId` constraint
rather than silently letting the later module win.

```xml title="etc/roles.xml"
<?xml version="1.0"?>
<config xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
        xsi:noNamespaceSchemaLocation="urn:magento:module:Nebula_Roles:etc/roles.xsd">
    <template id="acme_blog_editor"
              label="Blog Editor"
              description="Writes and publishes blog posts. Does not enforce per-author ownership."
              sortOrder="50">
        <grant resource="Acme_Blog::posts" subtree="true">
            <except resource="Acme_Blog::post_delete"/>
        </grant>
        <grant resource="Magento_Cms::media_gallery"/>
    </template>
</config>
```

Each `<template>` requires `id`, which is lowercase `[a-z][a-z0-9_]*`, plus `label` and
`description`. `sortOrder` orders the picker and carries no permission meaning. `version` is
provenance only, because applying a template copies and never links, so bumping it can never
change a permission on a live role. `description` is required because it is where a template
admits what it does not enforce: Magento Open Source ACL has no field-level permission, no
approval workflow, no store scoping and no monetary limit.

`subtree="true"` is expanded against the live ACL tree at resolve time rather than written out
here, so a template does not need rewriting every time Magento adds a resource under a node it
already grants, and it matches what a person ticking the parent checkbox in the role form would
save. `<except>` subtracts from its own parent grant and nothing else. There is deliberately **no
top-level `deny`**: a template describes what a role can do, and the resources it omits are the
ones it withholds.

`TemplateRegistry` resolves every template against this install's own ACL tree, skips resource
ids the install does not have rather than failing, and reports them through `getDrift()` as a map
of template id to missing resources. A template may therefore safely name resources from optional
modules. See [Authorization](/admin/developer/operations/security/#authorization).

For scaffolding a whole module rather than extending one, see
[Generators](/admin/developer/extending/generators/). For assets, see
[CSS and JavaScript in your module](/admin/developer/extending/css-and-js/).
