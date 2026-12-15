# nebula/module-ui-bridge

> Read-only mirror of [admin/src/module-nebula-ui-bridge](https://github.com/Nebula-Suite/admin/tree/main/src/module-nebula-ui-bridge). Open issues and pull requests there.

Nebula_UiBridge — Part of the Nebula admin theme for Magento Open Source and MageOS.

Documentation: [docs.nebula-suite.io](https://docs.nebula-suite.io/admin/developer/ui-bridge/).
The Composer package remains `nebula/module-ui-bridge`, and the Magento module remains `Nebula_UiBridge`.

```sh
composer require nebula/module-ui-bridge:^1.0
php bin/magento setup:upgrade
```

Nebula UI Bridge is free and open source under the dual [OSL 3.0](https://opensource.org/license/osl-3-0) and [AFL 3.0](https://opensource.org/license/afl-3-0) licenses (see [LICENSE.md](LICENSE.md)). Composer's `license` field is `["OSL-3.0", "AFL-3.0"]`. Original Qoliber and third-party copyright and attribution notices are retained.

## Package documentation

# Nebula UI Bridge

`nebula/module-ui-bridge` — converts supported static Magento UI Components to Nebula grids and forms. Unsupported components require a dedicated converter or canonical definition.

| Module | Type | What it does |
|--------|------|--------------|
| `Nebula_UiBridge` | Runtime | Intercepts UI Components while the page is assembled, walks the component tree, converts it to a Nebula grid/form and renders it through `NebulaGrid`/`NebulaForm`. Memoizes the result for the current request. |

`Nebula_UiTransformer` — the offline CLI that writes draft Nebula JSON from
vendor `ui_component` XML — is **not** in this package. It ships with
`nebula/admin`; install that metapackage to use
`nebula:ui:transform`.

## Requirements

The runtime bridge renders through the Nebula core (`NebulaComponent`, `NebulaGrid`,
`NebulaForm`), and requires the corresponding Nebula runtime modules:

- `nebula/module-component`, `nebula/module-grid`, `nebula/module-form`, `nebula/module-theme`, `nebula/module-core`
- `magento/framework`, `magento/module-ui`, `magento/module-backend`
- PHP 8.3, 8.4 or 8.5; PHP 8.1/8.2 are excluded by the required Nebula/Magento framework stack.

## Install

```bash
composer require nebula/module-ui-bridge
bin/magento module:enable Nebula_UiBridge
bin/magento setup:upgrade
```

The runtime bridge is gated behind a config flag (`nebula/ui_bridge/enabled`, default off). Enable it, then:

```bash
bin/magento cache:clean nebula_ui_bridge
```

## CLI

```bash
# Offline: generate draft Nebula JSON from a vendor module's ui_component XML
# (ships with nebula/admin, not with this package)
bin/magento nebula:ui:transform vendor/magento/module-cms

# Snapshot a component's assembled config (used by the bridge's tests)
bin/magento nebula:ui:capture-fixtures <component_name>
```

## Caching

Prepared definitions are memoized only within the current request because they contain permission, locale, URL and entity data. Older shared cache/file payloads are ignored; Magento's layout cache retains only the definition identifier. Clearing or deleting old generated definition files is not required for conversion.

## Search

A bridged grid marks a column searchable when the source declares it as text and filters it as text.
Nebula's search box then runs one query with a `LIKE '%term%'` over every searchable column at once.

That is a leading wildcard, so no index on those columns can be used and the query reads the table.
The cost comes from the wildcard rather than from the number of columns, which is why the bridge does
not cap how many columns take part: dropping some would narrow what a merchant can find without
making the query cheaper. A grid over a large table that needs fast search needs a Nebula definition
of its own, where the columns, the filters and the index are chosen deliberately.

Columns the bridge hands to a Magento column class are never searchable, because what those cells
show is computed in PHP and is not what the database holds under that key.

## Validation

Nebula validates eight rules, the same set server-side and in the Alpine field: `required`, `number`,
`min`, `max`, `minLength`, `maxLength`, `email` and `pattern`. A Magento rule that maps onto one of
those is carried across. Anything else is dropped, because a definition carrying Magento's own rule
names is one Nebula's schema forbids and its validator ignores.

A dropped rule is logged as a warning naming the field, its path and the rules lost. It is written while
the definition is built, so it appears once per component per engine version rather than once per
request. A bridged form that has to enforce more than those eight needs a Nebula definition of its own.

## Extending the bridge

Everything below is local: a class in your module and a few lines in your own **global** `etc/di.xml`.
An area `di.xml` argument replaces the global one for that area, which would drop every other
module's contribution, so these belong in `etc/di.xml` and nowhere else.

### A column whose value is computed in PHP

A UI Component column class can build its own cell: Magento's `Store` column turns store ids into
store names, `StatusText` a status id into its label, `Address` an address array into lines. The
bridge gives such a column the `magento_column` type, carries the class on the definition, and its
renderer asks that class for the cell through the same `prepareDataSource()` Magento's grid calls.
Nothing to configure — a module's own column class is picked up automatically.

### Your own presentation for a column

Register a renderer for a column type in Nebula's pool. Magento merges array arguments per item, so
this adds to the map rather than replacing it:

```xml
<type name="Nebula\Component\Model\RendererPool">
    <arguments>
        <argument name="columnRenderers" xsi:type="array">
            <item name="my_type" xsi:type="object">Vendor\Module\Renderer\MyColumnRenderer</item>
        </argument>
    </arguments>
</type>
```

The renderer implements `Nebula\Component\Api\V1\ColumnRendererInterface`.

### A column class that returns markup

Cells are escaped. A column that returns markup it escaped itself, as Magento's `Store` column does
with its `<br/>` separated store tree, says so:

```xml
<type name="Nebula\UiBridge\Renderer\MagentoColumnRenderer">
    <arguments>
        <argument name="markupColumnClasses" xsi:type="array">
            <item name="my_column" xsi:type="string">Vendor\Module\Ui\Component\Listing\Column\Thing</item>
        </argument>
    </arguments>
</type>
```

### Option labels for a select

Declare the source the way mage-os does, and the bridge reads it:

```xml
<column name="instance_id">
    <settings>
        <options class="Vendor\Module\Model\Config\Source\Thing"/>
        <dataType>select</dataType>
        <filter>select</filter>
    </settings>
</column>
```

## Tests

The module lives at the repository root. Unit tests and fixtures are in `Test/Unit`;
`Test/Integration` requires a separately configured Magento integration database.
Run the unit suite with PHPUnit 12.5 and an installed Magento/MageOS project:

```sh
NEBULA_MAGENTO_ROOT=/path/to/magento /path/to/phpunit -c phpunit.xml.dist
```
