# Nebula_CrudGenerator

Generates a complete Nebula admin CRUD module from an existing `db_schema.xml`
table declaration. One command reads the table, maps every column to a form
field and a grid column, and writes a full Magento module: `Api`/`Api\Data`
interfaces with typed accessors, a repository, model/resource/collection, a
Nebula form data provider, adminhtml controllers (index, new, edit, save,
delete, mass delete), `module.xml`, `di.xml`, `acl.xml`, `routes.xml`,
`menu.xml`, and Nebula grid/form JSON definitions. Every generated artifact is
validated (PHP lint, JSON schema, XML against its XSD) before anything is
written to disk, so a run either produces a working module or fails cleanly
with no partial output.

Once a module is generated, see
[`working-with-grids.md`](working-with-grids.md) for how to shape the generated
grid and form (columns, filters, row/mass actions, option sources for foreign
keys, and the common post-generation edits).

## Usage

```
bin/magento nebula:crud:generate <table> --module=Vendor_Module [options]
```

Example — generate a CRUD admin module for a `qoliber_blog_post` table that a
module (say `Qoliber_Blog`) already declares in its `db_schema.xml`. Target a
**separate** admin module rather than the owner: the generator emits a complete
module (composer.json, registration.php, module.xml, di.xml, acl.xml, menu.xml,
routes.xml), so `--module=Qoliber_Blog` would collide with the owner's existing
files (and `--force` overwrites them). The owning module is auto-detected and
added to the new module's `sequence` / composer `require`:

```
bin/magento nebula:crud:generate qoliber_blog_post --module=Qoliber_BlogAdmin
```

Run with `--dry-run` first. It executes the full mapping and validation
pipeline and prints the plan (entity name, grid/form ids, ACL resource, and
the resolved form field / grid type for every column) without writing files,
so you can review the mapping before committing to it.

## Flags

Only `--module` is required; the table is a positional argument. All other
flags are optional and override the defaults the generator would otherwise
derive from the schema.

| Flag | Description |
|---|---|
| `--module` | Target module, e.g. `Vendor_Module` (required). |
| `--schema` | Explicit `db_schema.xml` path to read the table from, instead of scanning every registered module. |
| `--entity` | Entity base name (PascalCase). Defaults to the table name with the vendor/module prefix stripped and singularized, e.g. `qoliber_blog_post` under `Qoliber_Blog` becomes `Post`. |
| `--label` | Human label column (currently informational; column labels otherwise come from the `comment` attribute in `db_schema.xml`, falling back to a title-cased column name). |
| `--exclude` | Comma separated columns to omit entirely, from both the form and the grid. |
| `--hidden` | Comma separated columns to render as hidden form fields (also removes them from the grid). |
| `--readonly` | Comma separated columns to render read only in the form. |
| `--select` | Force one or more columns to a select field with an explicit option source, `col:alias` pairs, comma separated. `alias` must be an option source registered in an `OptionSourceRegistry` (a raw FQCN is rejected by the form schema — register a di.xml alias for it first), e.g. `--select=status:vendor.module.order.status`. |
| `--wysiwyg` | Comma separated columns to force into a WYSIWYG editor field (only applies to text-like columns). |
| `--searchable` | Comma separated columns to mark searchable in the grid, replacing the default heuristic. |
| `--grid-cols` | Comma separated allow-list of columns to include in the grid; any column not listed is dropped from the grid (the form is unaffected). |
| `--menu-parent` | Parent admin menu id. Defaults to `Magento_Backend::content`. |
| `--menu-title` | Menu label. Defaults to the pluralized entity name. |
| `--sort-order` | Menu sort order. Defaults to `10`. |
| `--acl` | ACL resource id. Defaults to `<Module>::<entity>`, e.g. `Vendor_Module::post`. |
| `--route` | Admin route front name. Defaults to the lowercased `vendor_module`. |
| `--dry-run` | Run the full pipeline (mapping, plan, validation) and print the result, but write nothing. |
| `--force` | Overwrite files that already exist at the target path. Without it, the writer refuses to clobber an existing file. |
| `--compile` | After writing, run `bin/magento setup:di:compile` (streamed live) to confirm the generated module compiles cleanly. A compile failure propagates to the command exit code. Note `di:compile` only compiles enabled modules, so enable the new module first if you want the compile to cover it. |

## Column to field mapping

`Model/Mapping/FieldMapper.php` turns each `db_schema.xml` column into a form
field type and a grid column type using these heuristics, in order:

| Column shape | Form field | Grid column |
|---|---|---|
| Primary key | `hidden` | `text`, sortable, range filter |
| `created_at` / `updated_at` | excluded from the form | `date`, sortable, date filter |
| Foreign key (has a `<constraint xsi:type="foreign">` in the schema, or is a known column below) | `select` | `text`, sortable, select filter |
| Boolean, `tinyint(1)`, or name starts with `is_` / equals `enabled` | `toggle` | `text`, sortable, select filter |
| `int` / `smallint` / `bigint` / `tinyint` | `text` | `text`, sortable, range filter |
| `decimal` / `float` / `double` | `text` | `text`, sortable, range filter |
| `date` | `date` | `date`, sortable, date filter |
| `datetime` / `timestamp` | `datetime` | `date`, sortable, date filter |
| `text` / `mediumtext` / `longtext` | `textarea` (or `wysiwyg` with `--wysiwyg`) | excluded from the grid |
| `json` / `blob` / `varbinary` | excluded from the form | excluded from the grid |
| `varchar` and anything else string-like | `text`, searchable if the name is `name`, `title`, `sku`, `code`, `email`, `label`, or `identifier` | `text`, sortable, text filter |

Foreign keys get special handling for the option source. Three column names
bind directly to a real Nebula option source because they are common enough
to hardcode: `store_id` to `nebula.store.view`, `website_id` to
`nebula.store.website`, and `customer_group_id` to `nebula.customer.group`.
Every other foreign key becomes a `select` field with `"options": []` in the
generated `form.json`, an empty options list that a human has to fill in
(either with a real `optionsSource` or a hardcoded array) before the field is
usable. Use `--select=col:Source` to bind one directly at generation time
instead.

The `--exclude`, `--hidden`, `--readonly`, `--select`, `--wysiwyg`,
`--searchable`, and `--grid-cols` flags apply on top of this table as
overrides; they always win over the heuristic.

## Finishing a generated module

The generator validates everything it writes, but it cannot know your
business logic or verify UI rendering. After a successful run:

1. **Fill in option sources for generic foreign keys.** If the command
   printed a warning block like:

   ```
   These foreign key columns have no known option source; edit the generated
   form.json to add one before shipping:
     - author_id
   ```

   open the generated `view/adminhtml/form/<id>.json`, find that field, and
   replace `"options": []` with either an `"optionsSource"` pointing at a
   registered Nebula option source, or a literal `"options"` array.

2. **Run the standard Magento setup sequence:**

   ```
   bin/magento setup:upgrade
   bin/magento setup:di:compile
   bin/magento cache:flush
   ```

3. **Verify the admin grid and form in the browser.** The generator validates
   syntax and schema, not rendering, and a headless agent cannot open the
   admin UI. Load the grid, confirm columns and filters look right, open the
   edit form, confirm every field renders (particularly any `select` fields
   you just bound an option source to), and save a record end to end before
   shipping the module.

## Generated namespaces are not versioned

The generator emits plain `Api\`/`Api\Data` interfaces, while Nebula's own
contracts live under `Api\V1` (see
`docs/ai/knowledge/decisions/api-namespaces-are-versioned.md`). That is
deliberate: generated scaffolding belongs to the consuming module's contract,
in the consuming module's vendor namespace, and versioning it on their behalf
would promise stability for code Nebula does not own. One consequence:
`Nebula_CrudFixture` is committed generator output whose `Api` was
moved to `Api\V1` because it ships in our vendor namespace, so regenerating
it produces plain `Api\` again and diffs against the tree. The tree has not
drifted; re-apply the `V1` move after regenerating.

## Extending the templates

PHP artifacts (model, resource, collection, repository, `Api`/`Api\Data`
interfaces, form data provider, and every controller) are rendered from the
files in `templates/php/*.tpl` via `Model/Template/TemplateRenderer.php`. The
renderer supports three placeholder forms:

- `{{var}}`, a scalar substitution from the render context, e.g. `{{entity}}`
  or `{{namespace}}`.
- `{{#each columns}}...{{/each}}`, repeats the enclosed block once per item in
  the `columns` array, merging each item's keys into the context for that
  iteration (so `{{studly}}`, `{{phpType}}`, `{{camel}}`, and so on resolve
  per column inside the loop).
- `{{#if flag}}...{{/if}}`, includes the enclosed block only when `flag` is
  truthy in the current context.

There is no `{{#else}}`; use two conditionals on complementary flags where
needed. To change how generated PHP looks (add a method, change a docblock,
adjust formatting), edit the relevant `.tpl` file directly. The golden master
fixtures under `Test/Unit/_files/golden/*/expected/` pin the exact output for
several representative schemas, so a template change will need matching
fixture updates and `GoldenMasterTest` to pass again.

Grid and form JSON are not templated; they are built programmatically by
`Model/Generator/GridDefinitionBuilder.php` and
`Model/Generator/FormDefinitionBuilder.php` from the mapped columns, and XML
artifacts (`di.xml`, `acl.xml`, `routes.xml`, `menu.xml`) are built by the
`Model/Generator/Xml/*Builder.php` classes using `DOMDocument`.

## Registry aliases

The generated grid and form JSON never reference PHP classes directly; they
reference Nebula registry aliases, and the generated `etc/di.xml` registers
those aliases for you:

- `grid.collection` is the built-in Nebula generic grid provider alias (from
  `Nebula_Grid`), used as the `dataSource.provider` in every generated
  `grid.json`.
- `{table}.collection` (e.g. `vendor_module_post.collection`) is a
  module-specific alias bound in `di.xml` to the generated
  `Collection` FQCN via `Nebula\Grid\Model\Registry\CollectionRegistry`.
  The grid JSON's `dataSource.config.collection` points at this alias.
- `{table}.form` (e.g. `vendor_module_post.form`) is a module-specific alias
  bound in `di.xml` to the generated `FormDataProvider` FQCN via
  `Nebula\Component\Model\Registry\DataProviderRegistry`. The form
  JSON's `dataSource.provider` points at this alias.

Because the JSON only knows the alias, swapping the underlying collection or
data provider implementation later (for example, to add a custom filter or
join) is a `di.xml` change, not a JSON change.
