# Working with the generated grids and forms

`nebula:crud:generate` produces two JSON definitions per entity that drive the
admin UI:

- `view/adminhtml/grid/<table>_listing.json`: the listing grid.
- `view/adminhtml/form/<table>_edit.json`: the add/edit form.

They are plain JSON. Edit them by hand to shape the screen; you do not touch PHP
for most changes. This guide shows the knobs, using the generated `cms_block`
module as the running example. The authoritative contracts are
`src/module-nebula-component/schemas/grid.schema.json` and `form.schema.json`;
running `bin/magento nebula:lint` validates your edits against them.

> One rule before you start: the generated JSON is yours to edit. Re-running the
> generator with `--force` overwrites it, so once you have hand-tuned a
> definition, do not regenerate over it.

---

## The grid definition

```json
{
  "id": "cms_block_listing",
  "acl": "Nebula_CrudFixture::cmsblock",
  "dataSource": {
    "provider": "grid.collection",
    "config": { "collection": "cms_block.collection" }
  },
  "settings": {
    "pageSize": 20,
    "pageSizes": [10, 20, 50],
    "defaultSort": { "field": "block_id", "direction": "asc" },
    "addButton": { "label": "Add New Cms Block", "url": "nebulacrudfixture/cmsblock/new" },
    "massActionIdField": "block_id",
    "massActions": [
      { "id": "delete", "label": "Delete", "url": "nebulacrudfixture/cmsblock/massDelete", "confirm": "Delete selected?" }
    ]
  },
  "columns": {
    "block_id": { "label": "Entity ID", "type": "text", "sortable": true, "filter": "range", "position": 10 },
    "title":    { "label": "Block Title", "type": "text", "sortable": true, "filter": "text", "searchable": true, "position": 20 }
  }
}
```

### `dataSource`
Grids read through the generic `grid.collection` provider. `config.collection` is
a **registry alias** (`<table>.collection`), not a class name; the generated
`etc/di.xml` maps that alias to your Collection FQCN under
`Nebula\Grid\Model\Registry\CollectionRegistry`. You rarely change this.

### `settings`
| Key | What it does |
|---|---|
| `pageSize` / `pageSizes` | default rows per page and the page-size options |
| `defaultSort` | `{ "field": "...", "direction": "asc"\|"desc" }`. The generator defaults to `created_at desc` when present, else the primary key |
| `addButton` | `{ "label": "...", "url": "<route>/<entity>/new" }`. Remove the key to drop the "Add New" button |
| `massActions` | array of `{ "id", "label", "url", "confirm" }`. See below |
| `massActionIdField` | the row id posted by mass actions (defaults to the primary key) |

### `columns`
Each column is keyed by its DB field. The knobs:

| Property | Values / notes |
|---|---|
| `label` | header text (defaults to the column comment or a humanized name) |
| `type` | `text`, `date`, `price`, `boolean`, `badge`, `thumbnail`, `link`, `html`, `select`, `actions` |
| `sortable` | `true` / `false` |
| `filter` | `text`, `select`, `range`, `date` (omit for no filter) |
| `searchable` | `true` to include the column in the grid's global search box |
| `position` | integer ordering |
| `sortIndex` | optional qualified sort expression when a collection whitelists ORDER BY to qualified names |

Common column tweaks:

- **Show a boolean as a badge** instead of yes/no text: set `"type": "badge"` (or
  keep `"boolean"`). For a status column use a snippet renderer, e.g.
  `"renderer": "snippet.status_badge"` (see the sibling
  `NebulaTheme/view/adminhtml/grid/cms_block_listing.json` for a worked example).
- **Format money**: `"type": "price"`.
- **Show an image thumbnail**: `"type": "thumbnail"`.
- **Drop a column**: delete its entry. **Reorder**: change `position`.
- **A select filter with real labels**: give the column `"filter": "select"` and
  point it at an option source (see "Option sources" below).

### Row actions (the `actions` column)
The generator adds an `actions` column so each row can reach Edit and Delete:

```json
"actions": {
  "label": "", "type": "actions", "position": 999,
  "actions": [
    { "label": "Edit",   "url": "nebulacrudfixture/cmsblock/edit/block_id/{{block_id}}" },
    { "label": "Delete", "url": "nebulacrudfixture/cmsblock/delete/block_id/{{block_id}}", "method": "post", "confirm": "Are you sure?" }
  ]
}
```

- `{{block_id}}` is the row-value placeholder (the primary key).
- `method` is `get` (a link, e.g. Edit) or `post` (a form-key POST with a
  `confirm`, e.g. Delete). Add your own actions (View, Duplicate, ...) the same
  way.

### Mass actions
`settings.massActions` renders the checkbox column and the bulk-action menu. The
generated Delete posts the selected ids (field `ids`, id column
`massActionIdField`) to the `MassDelete` controller. To add a bulk action that
needs a parameter (for example "Change status"), add an `additional` select:

```json
{ "id": "status", "label": "Change status", "url": "...", "additional": [
    { "type": "select", "name": "status", "label": "Status", "options": [ {"value":"1","label":"Enabled"}, {"value":"0","label":"Disabled"} ] }
] }
```

---

## The form definition

```json
{
  "id": "cms_block_edit",
  "acl": "Nebula_CrudFixture::cmsblock",
  "route": "nebulacrudfixture_cmsblock_edit",
  "dataSource": {
    "provider": "cms_block.form",
    "config": { "identifierParam": "block_id" }
  },
  "settings": {
    "title": "CmsBlock",
    "identifierField": "block_id",
    "backUrl": "nebulacrudfixture/cmsblock/index",
    "saveUrl": "nebulacrudfixture/cmsblock/save",
    "deleteUrl": "nebulacrudfixture/cmsblock/delete"
  },
  "fieldsets": {
    "general": {
      "label": "General", "position": 10, "open": true,
      "fields": {
        "block_id":   { "label": "Entity ID", "type": "hidden", "position": 10 },
        "title":      { "label": "Block Title", "type": "text", "required": true, "position": 20 },
        "is_active":  { "label": "Is Active", "type": "toggle", "position": 30 }
      }
    }
  }
}
```

### `dataSource`
Forms resolve through the `<table>.form` alias, which the generated `di.xml` maps
to your `Model/DataProvider/<Entity>FormDataProvider` under
`Nebula\Component\Model\Registry\DataProviderRegistry`. `identifierParam`
is the request param that carries the record id.

### `fieldsets` and `fields`
Group fields into fieldsets (`label`, `position`, `open`). Each field's knobs:

| Property | Values / notes |
|---|---|
| `type` | `text`, `textarea`, `select`, `multiselect`, `toggle`, `date`, `datetime`, `wysiwyg`, `image`, `password`, `hidden` |
| `required` | `true` / `false` |
| `readonly` | `true` to render read only |
| `optionsSource` | option-source alias for `select`/`multiselect` (see below) |
| `options` | inline `[ { "value": "...", "label": "..." } ]` as an alternative to `optionsSource` |
| `note` | a helper note under the field |
| `renderer` | `snippet.<name>` to render a custom field body |

What the generator decides for you (all overridable by editing the JSON):

- The primary key is a `hidden` field and the form `identifierField`.
- Auto-managed timestamps (`created_at`/`updated_at`/`creation_time`/`update_time`
  and any `CURRENT_TIMESTAMP` / `onUpdate` column) are **left out of the form** on
  purpose. Add them back as `readonly` fields if you want them visible.
- Long-text columns become `textarea`. To get a rich editor, change `"type"` to
  `"wysiwyg"` (or generate with `--wysiwyg=<col>`).
- Foreign-key columns become a `select` with an empty options list. This is the
  one thing you almost always finish by hand: bind an option source.

---

## Option sources (finishing foreign-key selects)

A generated FK `select` has no options until you point it at a source. Two ways:

1. **Reuse a built-in Nebula source** for the well-known scopes (the generator
   already wires these): `nebula.store.view`, `nebula.store.website`,
   `nebula.customer.group`.

2. **Bind your own** for a custom FK. Write a class implementing
   `Magento\Framework\Data\OptionSourceInterface` (a `toOptionArray()` returning
   `[ { "value": ..., "label": ... } ]`), register it under an alias in the
   owning module's **`etc/adminhtml/di.xml`** (area scope matters), then reference
   that alias in the field:

   ```json
   "author_id": { "label": "Author", "type": "select", "optionsSource": "myvendor.blog.author" }
   ```

   Use the same alias as a grid column's option source so the grid's `select`
   filter shows labels too. The `nebula:crud:generate` run prints a warning
   listing every FK column that still needs a source, so nothing is silently
   missed.

---

## After you edit

Definitions are read through a cache. After changing a grid or form JSON:

```
bin/magento cache:flush
```

After changing PHP, di.xml, or layout (for example when you add an option source):

```
bin/magento setup:upgrade      # if module state / schema changed
bin/magento setup:di:compile   # production mode only
bin/magento cache:flush
```

Then open the screen in the admin and click through create / edit / delete /
mass-delete. A headless tool cannot drive the authenticated admin, so this final
click-through is always a human step.

Validate your JSON against the schemas at any time with `bin/magento nebula:lint`.

---

## Where things live (generated module)

```
Vendor/Module/
├── view/adminhtml/grid/<table>_listing.json   ← this guide (grid)
├── view/adminhtml/form/<table>_edit.json      ← this guide (form)
├── view/adminhtml/layout/<route>_<entity>_index.xml / _edit.xml
├── etc/di.xml                                 ← CollectionRegistry + DataProviderRegistry aliases
├── Controller/Adminhtml/<Entity>/{Index,New,Edit,Save,Delete,MassDelete}.php
├── Model/... , Api/...                        ← repository, model, service contracts
```

For the command itself and the full flag reference, see
[`README.md`](README.md).
