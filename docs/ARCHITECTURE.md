# Nebula Architecture

Nebula replaces Magento's UI Component system (KnockoutJS + RequireJS + XML) with a JSON-driven, server-side rendered admin UI. PHP renders HTML, Alpine.js adds interactivity, Tailwind CSS handles styling. No KnockoutJS anywhere, and no RequireJS on any Nebula-native admin page. Four legacy sales screens (order create, invoice new, creditmemo new, shipment new) bootstrap RequireJS deliberately for core behaviour not yet rebuilt; that list is enforced by a gate and it only shrinks. See `docs-repo:nebula-admin/modernization/requirejs-exceptions.md`.

---

## Module Map (26 modules + 1 theme)

| Module | Purpose |
|--------|---------|
| `Nebula_Core` | Base theme module, admin theme forcing, layout plugins |
| `Nebula_Component` | Core engine: Loader, Merger, SnippetResolver, Resolver, RendererPool, validation/toast JS, CLI commands |
| `Nebula_Grid` | Grid block, grid template, CollectionProvider, grid-specific snippets |
| `Nebula_Form` | SimpleForm + EavForm blocks, DataProviders, form snippets, Validator |
| `Nebula_Menu` | Admin navigation/menu replacement |
| `Nebula_Skin` | Tailwind CSS and visual styling |
| `Nebula_UiRemoval` | Disables Magento's UI Component reader and generator |
| `Nebula_UiTransformer` | CLI tool to convert existing UI Component XML to Nebula JSON |
| `Nebula_Catalog` | Product grid, product form, category grid, category form, attribute grid, attribute form |
| `Nebula_CatalogRule` | Catalog price rule grid + form |
| `Nebula_Cms` | CMS page grid + form, CMS block grid + form |
| `Nebula_Customer` | Customer grid, customer group grid + form |
| `Nebula_Email` | Email template grid |
| `Nebula_Listings` | Data-only grid pack: Integration, Newsletter subscriber, Search terms/synonyms, Sitemap |
| `Nebula_ProductBundle` | Bundle product form sections |
| `Nebula_ProductConfigurable` | Configurable product variation wizard |
| `Nebula_Sales` | Order grid, invoice grid, credit memo grid, shipment grid |
| `Nebula_SalesRule` | Cart price rule grid + form |
| `Nebula_Store` | Store/website/store-view grid + forms |
| `Nebula_Tax` | Tax rule grid + form |
| `Nebula_UrlRewrite` | URL rewrite grid |
| `Nebula_User` | Admin user grid |

**Theme:** `Nebula/backend` (adminhtml) -- Alpine.js + Tailwind CSS base theme, no KnockoutJS and no RequireJS except on the four allowlisted legacy sales screens.

---

## Core Architecture: The Definition Pipeline

All grids, forms, and snippets flow through the same pipeline (~480 lines of engine code):

```
JSON files (across ALL modules)
    |
    v
Loader (scans every module for matching JSON/DJSON files)
    |
    v
Merger (deep-merges all definitions in module load order)
    |
    v
SnippetResolver (resolves @use / @ref / slot directives in layout trees)
    |
    v
Resolver (orchestrates the above three, returns final definition)
    |
    v
Block (Grid / Form / EavForm) + Template (.phtml) = HTML
```

### Loader (`Nebula\Component\Model\Definition\Loader`)

Scans ALL registered modules for files matching `view/adminhtml/{type}/{id}.json` (or `.djson`). Returns an ordered array of parsed definitions. This is what enables the overlay system -- any module can contribute a JSON file with the same type+id.

### Merger (`Nebula\Component\Model\Definition\Merger`)

Deep-merges all found definitions in module load order:

| Scenario | Behavior |
|----------|----------|
| New key | Added |
| Existing key (associative array) | Deep-merged recursively |
| Existing key (sequential array, no `id` keys) | Overlay replaces base |
| Existing key (sequential array, with `id` keys) | ID-based merge (matched IDs deep-merge, new IDs append) |
| `"$remove": true` | Key deleted |
| Scalar value | Overlay wins |
| `position` values | Control final sort order |

### SnippetResolver (`Nebula\Component\Model\Definition\SnippetResolver`)

Processes layout trees in EavForm definitions. Resolves `@use` (inline a snippet's layout structure), `@ref` (reference another definition), and `slot` (named insertion points) directives.

### Resolver (`Nebula\Component\Model\Definition\Resolver`)

Orchestrates: calls Loader, then Merger, then SnippetResolver (if a `layout` key exists). Returns the final merged+resolved definition array.

---

## Grid System

Grids are JSON-driven server-rendered HTML tables with Alpine.js interactivity.

```
grid/{id}.json --> Grid Block --> grid.phtml --> HTML table
```

### Data Source

Grids use `CollectionProvider` by default (wraps any Magento collection class). Custom providers implement `Nebula\Component\Api\V1\DataProviderInterface`.

### Column Types

| Type | Output |
|------|--------|
| `text` | Escaped plain text (default) |
| `badge` | Colored pill with semantic class |
| `boolean` | Green "Yes" / Red "No" badge |
| `actions` | Row of button links with `{{field}}` URL placeholders |
| `thumbnail` | 40x40 rounded image |
| `price` | Formatted currency |
| `date` | Formatted date |
| `link` | Clickable `<a>` with `{{field}}` URL placeholders |
| `html` | Unescaped raw HTML |

### Filter Types

| Filter | Input | Query |
|--------|-------|-------|
| `"text"` | Text input | `LIKE %value%` |
| `"select"` | Dropdown | Exact match |
| `"range"` | Two number inputs (From/To) | `>= from AND <= to` |
| `"date"` | Two date inputs (From/To) | Date range |
| `false` | No filter | Column is not filterable |

### Grid Features

- Per-column sorting
- Per-column filters with `filterOptions` (static) or `filterOptionsSource` (dynamic from `\Magento\Framework\Data\OptionSourceInterface`)
- Global keyword search across `searchable` columns
- Pagination with configurable page sizes and first/last page links
- Mass actions with row checkboxes
- Split "Add New" button with dropdown options
- CSV export
- Universal `Grid\Container` removal plugin (suppresses legacy grids on same page)

---

## Form System

### SimpleForm (`Nebula\Form\Block\Form`)

For flat database tables (CMS pages, CMS blocks, customer groups, catalog rules, sales rules, product attributes, tax rules, etc.). JSON defines fieldsets with explicit field definitions.

- Layout options: `single` (stacked cards) or `two-column` (with `left`/`right`/`third`/`full` column placement)
- Field types: text, textarea, wysiwyg, select, multiselect, toggle, checkbox, number, date, color, image, file, password, hidden, email
- Options: static `options` array or dynamic `optionsSource` (FQCN) + optional `optionsMethod`
- `disableOnEdit`: field editable on create, disabled on edit

### EavForm (`Nebula\Form\Block\EavForm`)

For EAV entities (products, categories). JSON defines a layout tree; field types and options are auto-derived from EAV attribute metadata.

- Layout tree nodes: `row`, `column` (with width), `section`, `tabs`, `fields`, `snippet`
- `condition` system: show/hide nodes based on entity data (e.g., product type)
- `fieldPrefix`: wraps field names for controllers expecting nested POST data
- `overrides.fields`: override type, renderer, or `$remove` individual attributes
- `excludeGroups`: skip attribute groups handled by snippets
- Remaining (unreferenced) attribute groups auto-render in tabs at bottom

### Validator (`Nebula\Form\Model\Validator`)

Server-side validation from JSON field rules. Client-side validation via `ts/validate.ts` (part of `nebula-core.js`, exposed as `window.Nebula.validateForm()`) with `data-validate` attributes.

### DataProviders

Each form specifies its DataProvider in `dataSource.provider`. SimpleForm providers load flat table rows. EavForm providers load EAV entity data with attribute metadata.

### Form Model Layer (Alpine.js Data)

The model layer separates data ownership from templates. Instead of hidden `<input>` elements in phtml files, Alpine.js components own the data and serialize it on submit.

```
Template (phtml)                    Alpine.js Model Layer
┌──────────────────┐               ┌──────────────────────────────────┐
│ <div x-data=     │   init()      │  Alpine.store('nebulaModels')    │
│  "nebulaField_   │─────────────> │    ._models = {                  │
│   text({         │  registers    │      'field:product[name]': m1,  │
│   fieldName:     │  itself       │      'field:product[sku]': m2,   │
│   'product[name]'│               │      'section:customOptions':m3  │
│  })">            │               │    }                             │
│  <input x-model= │               └───────────────┬──────────────────┘
│   "value">       │                               │
│ </div>           │                     on form submit
│                  │                               │
│ (zero hidden     │               ┌───────────────▼──────────────────┐
│  inputs)         │               │  serializeAll(form)              │
└──────────────────┘               │    → validateAll()               │
                                   │    → m1.serialize() → [{n,v}]    │
                                   │    → m2.serialize() → [{n,v}]    │
                                   │    → m3.serialize() → [{n,v}…]   │
                                   │    → inject <input type=hidden>  │
                                   │    → form.submit()               │
                                   └──────────────────────────────────┘
```

**Model types:**
- **Field models** (`field:` prefix) — auto-registered by `nebulaField_*` components (built on `window.NebulaField.base()`, shipped in `nebula-core.js`). One model per field.
- **Section models** (`section:` prefix) — manually registered by complex section components (custom options, bundle options). Serialize nested data structures.

**Contract:** Every model implements `serialize()` returning `[{name, value}]`. Optional: `validate()` returning `boolean`, `destroy()` for cleanup.

---

## PageBuilder

There is no PageBuilder module in the free package. `Nebula_PageBuilder` was removed (#260; decided 2026-09-14, merged 2026-09-18), together with the `pagebuilder` field type, the `nebula/pageBuilder/parse` and `nebula/pageBuilder/render` endpoints, and the content type registry it described here. CMS content edits through the Quill field, and stored PageBuilder markup keeps rendering because it is ordinary HTML.

---

## RendererPool (`Nebula\Component\Model\RendererPool`)

Extensible renderer registry for field and column rendering. Configured via `di.xml`. When a column or field specifies a `renderer`, the RendererPool is checked first; `type` is the fallback.

Precedence: `renderer` (snippet or phtml path) > `type` (built-in column/field type).

Third-party modules can register custom renderers by adding entries to the RendererPool via `di.xml`.

---

## Theme: `Nebula/backend`

Admin theme built on:

- **Alpine.js** -- lightweight reactivity for interactive components (toggles, dropdowns, modals, wizards)
- **Tailwind CSS** -- utility-first styling, no custom CSS framework
- **No RequireJS** -- scripts loaded directly. Four legacy sales screens are the allowlisted exception, gated and shrinking.
- **No KnockoutJS** -- no client-side template rendering

---

## JS Libraries

| File | Purpose |
|------|---------|
| `nebula-core.js` | Alpine + collapse, the validator (`data-validate="required\|number\|min:0"`, `window.Nebula.validateForm()`), toasts (`window.nebulaToast()`), the confirm/prompt/upsell dialogs, the modal mixin, the model store, every field component and `window.NebulaField.base()`, `window.Nebula.t()`. One IIFE from `ts/nebula-core.ts`; the separate `nebula-validate.js` / `nebula-toast.js` / `nebula-component.js` files this table used to name were folded into it. |
| `nebula-grid.js` | Grid interactions (sort, filter, pagination, quick edit, saved views) |
| `nebula-form.js` | Form save with validation and the save loader |

---

## CLI Commands

| Command | Purpose |
|---------|---------|
| `nebula:generate:grid` | Scaffold a new grid (JSON + layout XML) |
| `nebula:generate:form` | Scaffold a new form (JSON + layout XML) |
| `nebula:lint` | Validate Nebula JSON definition files |
