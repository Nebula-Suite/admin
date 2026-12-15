---
title: "Extension points: theme seams and events"
description: "Theme level seams and the events Nebula dispatches."
template: reference
edition: free
related:
  - /admin/developer/extending/extension-points/
  - /admin/developer/reference/acl-and-events/
  - /admin/developer/extending/extension-points-surfaces/
---

The seams that decide whether Nebula renders a page, and the events it dispatches.

## Theme-level seams

### Is Nebula the one rendering?

**What it is.** The single question every Nebula interception asks before emitting Nebula
markup. Nebula replaces core admin blocks by DI preference and intercepts core plugins, and
those replacements emit `nebula-*` classes, Alpine `x-data` and native `<details>` disclosures,
all styled and driven by the Nebula theme's own stylesheet, none of which exists under
Magento's admin theme or Mage-OS's. A replacement that runs anyway does not degrade; it renders
an unstyled, inert version of a screen that is now gone.

**Contract.** `Nebula\Core\Api\V1\AdminThemeStateInterface`, `isNebulaRendering(): bool`.
The default implementation answers `true`, because a package that ships an admin theme and
forces it is always the one rendering. The preference is declared **globally**, not in
`adminhtml`: a block or plugin that asks can be constructed in any area (a cron rendering an
email template reaches admin blocks), and an unbound interface there is a fatal rather than a
wrong answer.

```php
public function __construct(
    private readonly \Nebula\Core\Api\V1\AdminThemeStateInterface $themeState
) {
}

public function aroundRender(Subject $subject, callable $proceed): string
{
    if (!$this->themeState->isNebulaRendering()) {
        return $proceed();
    }

    return $this->renderNebulaMarkup();
}
```

**Status.** Wired and used in-tree, every interception that emits Nebula markup asks it, and
`Nebula_ThemeSwitcher` overrides the preference, which is the only way the answer
becomes `false`.

*Source: `Nebula/backend/etc/di.xml`, `Nebula/backend/Api/V1/AdminThemeStateInterface.php`, `Nebula/ThemeSwitcher/etc/adminhtml/di.xml`.*

### Layout XML scoping

**What it is.** A module's layout XML merges into *every* theme in its area and has no native
condition, so Nebula's admin layout would follow a merchant into Magento's admin theme, where
the stylesheet that makes it legible does not load, and where Nebula's removal of the core
`js/bootstrap` files takes away script that theme still wants.

`Nebula\Core\Plugin\ScopeAdminLayoutToNebula` is the one place that can express the
condition: an `after` plugin on the layout file collector that drops files belonging to gated
modules whenever the theme being built is an admin theme that does not inherit `Nebula/backend`.
A merchant theme declaring `<parent>Nebula/backend</parent>` counts as a Nebula theme and keeps
everything.

**Contract.** The `gatedModulePrefixes` constructor argument, default `['Nebula_', 'Qoliber_Nebula']`. A module is gated when its name starts
with one of the prefixes. Setting the argument in `di.xml` replaces the default list, so repeat
the defaults you still want.

```xml
<type name="Nebula\Core\Plugin\ScopeAdminLayoutToNebula">
    <arguments>
        <argument name="gatedModulePrefixes" xsi:type="array">
            <item name="nebula" xsi:type="string">Nebula_</item>
            <item name="qoliber" xsi:type="string">Qoliber_Nebula</item>
            <item name="acme" xsi:type="string">Acme_NebulaExtra</item>
        </argument>
    </arguments>
</type>
```

Join the gate if your module's admin layout only makes sense under the Nebula theme. Two things
stay ungated deliberately: the theme switcher, which is how you get back, and the passkey
module, which is how you get in. Neither replaces a core screen.

**Status.** Wired and used in-tree, registered on
`Magento\Framework\View\Layout\File\Collector\Aggregated` at `sortOrder="10"`.

*Source: `src/module-nebula/Plugin/ScopeAdminLayoutToNebula.php`, `src/module-nebula/etc/adminhtml/di.xml`.*

## Events

Seven events are dispatched. The five below let an observer change a definition, a save payload
or a grid's rows without touching the code that produced them. Two more, `nebula_customer_password_set`
and `nebula_passkey_credentials_revoked`, report a sensitive act to an audit trail and carry nothing
mutable. All seven are listed in [ACL resources and events](/admin/developer/reference/acl-and-events/#events).

| Event | Payload | Mutable |
|---|---|---|
| `nebula_definition_resolved_before` | `DefinitionResolveEvent` | `setDefinition()`, a non-empty value **short-circuits resolution** |
| `nebula_definition_resolved_after` | `DefinitionResolveEvent` | `setDefinition()` |
| `nebula_form_save_before` | `FormSaveEvent` | `setData()`, what you leave is what gets saved |
| `nebula_form_save_after` | `FormSaveEvent` | `setSavedEntityId()`, `addMessage()` |
| `nebula_grid_data_fetched_after` | `GridDataEvent` | `setItems()`, `setTotalCount()` |

```xml
<!-- etc/adminhtml/events.xml -->
<event name="nebula_grid_data_fetched_after">
    <observer name="acme_blog_enrich_rows" instance="Acme\Blog\Observer\EnrichRows"/>
</event>
```

:::caution[The export caveat]
`nebula_grid_data_fetched_after` is dispatched from `GridDataLoader`, which serves the
rendered grid. The grid export controller calls the data provider directly and never goes
through the loader, so an observer that masks or enriches rows **does not run for an
export**. If masking is a security requirement, put it in the data provider or the
collection.
:::

Full payload field tables are in
[ACL resources and events](/admin/developer/reference/acl-and-events/#events).
