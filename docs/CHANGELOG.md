# Nebula Changelog

## 2026-03-19 — Initial Build

### Modules
- **NebulaComponent** — shared base (Loader, Merger, Resolver, snippets, validation, toast)
- **NebulaGrid** — server-rendered admin grids with Tailwind styling
- **NebulaForm** — admin forms (SimpleForm + EavForm) with JSON definitions
- **NebulaConfigurable** — configurable product variations wizard
- **NebulaUiRemoval** — UI component removal utilities

### Grids (16 total)
- Customer Groups, CMS Pages, CMS Blocks, URL Rewrites, Admin Users
- Tax Rules, Catalog Price Rules, Cart Price Rules
- Products (with custom ProductProvider for EAV)
- Product Attributes (with source model-powered filters)
- Customers (with custom CustomerGridProvider for EAV)
- Sales Orders, Invoices, Credit Memos, Shipments
- Email Templates

### Forms (3 total)
- Customer Group Edit (SimpleForm)
- Product Edit (EavForm with 2-column layout, conditions, 13+ snippets)
- Product Attribute Edit (SimpleForm with options + labels management)

### Snippets (21 total)

**Shared (NebulaComponent):**
status_badge, boolean_badge, visibility_badge, scope_badge,
searchable_multiselect, product_selector,
two_column, two_column_sidebar, three_column

**Form-specific (NebulaForm):**
category_tree, media_gallery, special_price, tier_prices,
stock_fields (with advanced inventory accordion), weight_field,
website_checkboxes, seo_preview (live Google preview),
new_dates, custom_options (wizard with type cards),
attribute_options, attribute_labels,
related_products, upsell_products, crosssell_products

**Module-specific (NebulaConfigurable):**
configurable_options (3-step variation wizard)

### JS Libraries
- `nebula-component.js` — Alpine.js utilities, base renderers, field/column components
- `nebula-grid.js` — grid checkbox management, mass actions, filter submission
- `nebula-form.js` — form save with validation integration
- `nebula-toast.js` — slide-down notifications with timer bar, pause/resume
- `nebula-validate.js` — declarative form validation (required, number, min, max, etc.)

### Key Features
- JSON-driven definitions with deep-merge overlay system
- Server-side PHP/phtml rendering (not JS-rendered)
- Alpine.js for interactivity only
- Tailwind 4 styling throughout
- Condition system for product-type-specific layouts
- `filterOptionsSource` for dynamic filter options from source models
- Universal Grid\Container removal plugin
- `$remove` support for fields and groups
- `apply_to` attribute filtering
- Sticky header with status pill
- First/Last page pagination
- Split "Add" button with dropdown
- Full-screen wizard modals with backdrop blur
- Drag-to-reorder for media gallery
- Searchable multiselect with chips (auto for 10+ options)
- Toggle switches for boolean fields
- SEO live Google preview
- Form validation with red borders + toast errors
