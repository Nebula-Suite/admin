# Nebula UX Best Practices & Modern eCommerce Admin Patterns

## What Modern Platforms Do Well

### Shopify Admin
- **Product page**: Two-column layout — details left, status/organization right
- **Media first**: Product images are prominently displayed, not hidden in tabs
- **Inline saving**: Auto-save or unsaved changes indicator with discard option
- **Status sidebar**: Product status, visibility, sales channels always visible
- **Contextual actions**: Action buttons change based on entity state
- **Clean navigation**: Flat sidebar, no nested menus deeper than 2 levels

### BigCommerce
- **Bulk editing**: Edit multiple products at once from the grid
- **Quick view**: Preview products without leaving the listing
- **Channel-aware**: Different views per sales channel

### WooCommerce
- **Metabox system**: Draggable boxes users can arrange themselves
- **Quick edit**: Inline editing right from the product list
- **Bulk actions**: Mass update price, status, categories from grid

### Modern SaaS (Stripe, Linear, Notion)
- **Command palette**: Cmd+K to search anything
- **Keyboard-first**: Full keyboard navigation
- **Dark mode**: System-aware theme switching
- **Real-time**: Instant feedback, optimistic updates
- **Breadcrumbs**: Always know where you are

## What Nebula Already Does Well ✅

| Feature | Status | Notes |
|---------|--------|-------|
| Two-column layouts | ✅ | Product form, category form, attribute form |
| Status badges | ✅ | Color-coded, used throughout |
| Toggle switches | ✅ | Instead of boring checkboxes |
| Searchable multiselect | ✅ | With chips, auto for 10+ options |
| Toast notifications | ✅ | With timer bar + pause |
| Form validation | ✅ | Declarative, red borders, scroll to error |
| Sticky header | ✅ | Product form, always visible save buttons |
| Keyboard save | ✅ | Ctrl+S / Cmd+S |
| Loading indicators | ✅ | Grid spinner on navigation |
| Empty states | ✅ | Icon + helpful message |
| Full-screen wizards | ✅ | Configurable products, custom options |
| Live SEO preview | ✅ | Google-style snippet in forms |
| Category tree | ✅ | Searchable + browsable modal |
| Product selector | ✅ | AJAX search modal |
| Condition system | ✅ | Show/hide sections by product type |

## Top 10 UX Improvements to Implement

### 1. Unsaved Changes Warning ⭐ HIGH IMPACT
When user makes changes and tries to navigate away, show a warning:
"You have unsaved changes. Leave anyway?"

**Implementation**: Alpine.js `beforeunload` event listener. Track dirty state by comparing initial form data with current.

### 2. Breadcrumbs ⭐ HIGH IMPACT
Every page should show: Dashboard > Catalog > Products > Edit: Widget Blue

**Implementation**: Read from page title + navigation context. Render as a horizontal list above the content.

### 3. Quick Actions on Grid Rows
Hover over a grid row → show action icons (edit, delete, duplicate, toggle status).
No need to scroll to the "actions" column.

**Implementation**: Add an overlay div on `hover:` that positions action buttons inline.

### 4. Bulk Status Toggle
Select multiple items in a grid → bulk enable/disable with a single click.
More useful than the current mass actions approach.

**Implementation**: Mass actions with predefined actions like "Enable", "Disable", "Delete".

### 5. Inline Grid Editing
Click a cell in the grid → edit it in place.
For fields like: name, price, qty, status.

**Implementation**: Click cell → replace with input → save on blur/Enter. AJAX save without page reload.

### 6. Activity Log / Audit Trail
Show who changed what and when on entity detail pages.
"Changed by Admin at 2:30 PM — Price: $10 → $15"

**Implementation**: Hook into Magento's changelog/logging system. Display as a timeline.

### 7. Dashboard Widgets
Customizable dashboard with:
- Revenue chart (today, this week, this month)
- Recent orders
- Low stock alerts
- Top products
- Pending actions count

### 8. Contextual Help
For complex fields, show an info icon that expands a help tooltip.
"What does 'Anchor' mean for categories?"

**Implementation**: Add `help` key to field definitions. Render as an info icon with Alpine tooltip.

### 9. Image Zoom on Hover
In the product grid, hovering over a thumbnail shows a larger preview.
In the product form media gallery, click to see full size.

**Implementation**: Alpine.js positioning + larger image overlay.

### 10. Save Confirmation with Summary
When saving, show what changed:
"Saving: Name changed, Price updated, 2 images added"

**Implementation**: Diff the original data with submitted data before save.

## Design Tokens We Follow

### Colors
- **Primary**: Indigo-600 (#4f46e5) — buttons, active states, focus rings
- **Success**: Green-100/800 — enabled badges, positive states
- **Error**: Red-100/800 — disabled badges, destructive actions, validation errors
- **Warning**: Yellow/Amber — pending states, caution actions
- **Info**: Blue-100/800 — informational badges
- **Neutral**: Gray — secondary text, borders, backgrounds

### Spacing
- Cards: `p-4` to `p-6` padding, `gap-6` between
- Form fields: `py-4` between fields, `gap-4` between label and input
- Grid cells: `px-4 py-3`
- Sections: `mb-6` between

### Typography
- Page titles: `text-xl font-bold`
- Section headers: `text-base font-semibold`
- Labels: `text-sm font-medium text-gray-700`
- Body text: `text-sm text-gray-900`
- Help text: `text-xs text-gray-500`
- Badge text: `text-xs font-medium` or `font-semibold`

### Border Radius
- Cards: `rounded-lg`
- Inputs: `rounded-lg`
- Badges: `rounded-full`
- Modals: `rounded-2xl`
- Buttons: `rounded-lg`

### Shadows
- Cards: `shadow-sm`
- Modals: `shadow-2xl`
- Dropdowns: `shadow-lg`
- Buttons: `shadow-sm`

### Transitions
- All interactive elements: `transition` class
- Modals: `duration-300` enter, `duration-200` leave
- Hover states: natural transition
- Collapse: Alpine `x-collapse`

## Component Patterns

### Buttons
```
Primary:    bg-indigo-600 text-white hover:bg-indigo-500
Secondary:  bg-white text-gray-700 border border-gray-300 hover:bg-gray-50
Destructive: bg-red-50 text-red-700 ring-1 ring-red-200 hover:bg-red-100
Icon-only:  text-gray-400 hover:text-gray-600 (or hover:text-red-500)
```

### Cards
```
rounded-lg border border-gray-200 bg-white shadow-sm
Header: border-b border-gray-200 px-6 py-4
Content: px-6 py-4
```

### Modals
```
Backdrop: bg-black/50 backdrop-blur-sm
Container: rounded-2xl bg-white shadow-2xl max-w-4xl
Header: sticky top-0 border-b px-8 py-5
Footer: sticky bottom-0 border-t px-8 py-4
```

### Tables
```
Header: bg-gray-50, text-xs font-semibold uppercase tracking-wider text-gray-500
Rows: hover:bg-gray-50 transition-colors
Borders: divide-y divide-gray-100
```
