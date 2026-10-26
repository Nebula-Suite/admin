# Nebula — BATTLEPLAN to 9/10

**Goal:** take Nebula from ~6.5/10 (promising framework) to ≥9/10 (hardened application platform) without scope-creeping into enterprise features.

**Non-goals (explicitly out of scope):**
- Audit logs, compliance, SSO, SAML, telemetry/APM, feature flags, multi-tenancy, RBAC beyond ACL, pro/enterprise edition gating.
- Anything that only a Fortune-500 customer would ask for.

**In scope:** framework hardening, runtime unification, DX, code quality, cleanup.

---

## Current vs Target Scorecard

| Dimension | Now | Target | Phases that move the needle |
|---|---:|---:|---|
| Framework architecture | 6 | 9 | 2, 3, 7 |
| Developer experience | 7 | 9 | 3, 4, 6 |
| Extensibility | 6 | 9 | 4, 7 |
| Maintainability | 4 | 9 | 1, 2, 5, 6, 8 |
| Scalability | 5 | 9 | 3, 5 |
| Enterprise readiness | 4 | 8* | 0, 4 |

*we intentionally cap enterprise-readiness lower; it is not the goal.

**Composite target: 8.8 → round up to 9 once all phases ship.**

---

## Verified Baseline (2026-04-12)

Measured at plan time so future-us can check drift:

| Metric | Value | File(s) |
|---|---:|---|
| PHP files (non-test) | 132 | `app/code/Nebula/**/*.php` |
| PHP test files | 9 | `**/Test/**/*.php` |
| phtml files | 76 | `app/code/Nebula/**/*.phtml` |
| phtml with `<script>` | 21 | — |
| JSON definitions | 118 | `view/adminhtml/{grid,form,snippet,content_type}/*.json` |
| JSON using `dataSource.repository` | 0 | dead controller path |
| `ObjectManager` usages (non-test) | 33 | boundary leakage |
| TODO_NEBULA markers | 2 | `NebulaUiTransformer/Model/Transform/*` |
| `eav/form.phtml` lines | 623 | largest template |
| `grid.phtml` lines | 385 | second largest |
| `nebula-component.js` lines | 445 | largest JS file |
| Hand-written JS total | ~3,201 | 12 files, 0 tests |
| `app.css` lines / `!important` | 2,056 / 97 | styling debt |
| Committed `web/node_modules` | 33 MB | should not be in repo |

---

## Phase Ordering & Dependencies

```
Phase 0 (Safety Net) ─────┬──► Phase 1 (Unify Forms)
                          │
                          ├──► Phase 2 (Kill OM/Leaks) ──► Phase 5 (Thin Templates)
                          │
                          └──► Phase 4 (Schema/Lint) ────► Phase 3 (Compile Manifest)
                                                             │
                                                             ▼
Phase 6 (JS Modernization) ◄─ independent, start any time ◄─ Phase 7 (Contracts)
                                                             │
                                                             ▼
                                                       Phase 8 (Cleanup)
```

Phases 0, 4, and 6 can start immediately and in parallel. Phase 1 is the most visible unlock.

---

# Phase 0 — Safety Net (the only mandatory prerequisite)

**Goal:** before refactoring anything, make sure we have a way to know we broke it.

**Score impact:** +1 Maintainability, +1 Enterprise-readiness.

### Tasks
- [ ] 0.1  Add a `tests/` PHPUnit suite root at `app/code/Nebula/Component/tests/` that runs without Magento bootstrap (pure-PHP unit tests on Merger/Loader/Resolver/SnippetResolver) — they already exist under `Test/Unit/`, just wire a `phpunit.xml` at repo root and a `composer.json` test script.
- [ ] 0.2  Add block-level tests for `NebulaGrid\Block\Grid` and `NebulaForm\Block\Form` that load a fixture JSON, stub dependencies, and assert rendered structure (not exact HTML — structural assertions like `count($block->getColumns()) === 5`). Target ≥60% line coverage on these two blocks.
- [ ] 0.3  Write 3 smoke E2E tests with Playwright or bin/magento + curl: (a) product_listing renders with 10+ rows, (b) customer_group_edit saves, (c) category_edit EAV loads. Script at `dev/e2e/smoke.sh`. These must run in <60s total.
- [ ] 0.4  Add a `nebula:doctor` CLI command that prints: module count, JSON definition count, cache status, unresolved `@ref` count, renderer pool size. This is the canary for every subsequent phase.
- [ ] 0.5  Add GitHub Actions CI (or equivalent) that runs: PHP lint, PHPUnit, `nebula:lint`, `nebula:doctor`. Fail PR on red.

### Acceptance
- `composer test` runs Definition unit tests and Block tests green.
- `./dev/e2e/smoke.sh` green on a clean MageBox.
- `bin/magento nebula:doctor` prints coherent status.
- CI gate in place.

---

# Phase 1 — Unify the Form Runtime

**Goal:** kill the split between SimpleForm (direct HTML POST, hidden inputs in template) and EavForm (Alpine model layer with `nebulaModels` store). One contract, one validator, one serializer.

**Score impact:** +2 Maintainability, +1 Extensibility, +1 Framework architecture.

### Why this is first
Every JS file and every form-related PHP block pays tax for this split today. Validation runs in three places (`nebula-form.js:12`, `nebula-component.js:28`, `nebula-validate.js:24`). Fix this once and the rest of the code gets smaller.

### Tasks
- [ ] 1.1  Decide the winning model: **Alpine model layer wins.** Every form, Simple or EAV, registers field/section models in `Alpine.store('nebulaModels')` and serializes on submit. Delete the direct-HTML-POST path in `NebulaForm/view/adminhtml/templates/form.phtml`.
- [ ] 1.2  Extract a shared `form-shell.phtml` partial: renders `<form>`, save buttons, form_key, `x-data="nebulaForm(...)"`. Both Simple and EAV embed this partial. Target ≤150 lines.
- [ ] 1.3  Consolidate validators into one file: `NebulaComponent/view/adminhtml/web/js/nebula-validate.js` is the single source. Delete duplicated rules from `nebula-form.js` and `nebula-component.js`. Both forms call `nebulaValidate.run(model)`.
- [ ] 1.4  Delete the dead generic save path: `NebulaForm/Controller/Adminhtml/Form/Save.php` expects `dataSource.repository` but no JSON uses it. Either **remove the controller entirely** (each form's controller handles save) OR **make every form JSON define a `saveHandler` class** that implements `FormSaveHandlerInterface`. Pick one, document it.
- [ ] 1.5  Normalize `fieldPrefix` handling — it's an ad-hoc string concat today. Make it a `FieldNamer` service injected into both Simple and EAV blocks.
- [ ] 1.6  Write a ROSETTA doc: `docs/FORM_MIGRATION.md` that shows 10 lines of old SimpleForm → 10 lines of new unified form, so existing consumers can port in an hour.
- [ ] 1.7  Migrate all 4+ existing forms (customer_group_edit, attribute_edit, category_edit, product_edit) to the unified runtime. Smoke-test each after migration.

### Acceptance
- Only one form template path (`form.phtml` delegating to `form-shell.phtml`).
- Only one JS validator file.
- No `<input type="hidden" name="...">` for form data in any phtml — only `form_key` and CSRF remain.
- All existing forms save successfully via the unified path.

---

# Phase 2 — Kill ObjectManager, Kill Template Logic

**Goal:** zero `ObjectManager` usages in non-framework code; zero PHP service resolution inside phtml.

**Score impact:** +2 Maintainability, +1 Framework architecture, +1 Enterprise readiness.

### Tasks
- [ ] 2.1  List all 33 `ObjectManager` usages with `grep -rn "ObjectManager" app/code/Nebula --include="*.php" --include="*.phtml" | grep -v /Test/`. For each, decide: (a) replace with constructor injection, (b) move to a ViewModel, or (c) justify and document as framework-internal.
- [ ] 2.2  Target list (confirmed from review):
  - `NebulaForm/Block/Form.php:22` → inject dependencies via constructor property promotion.
  - `NebulaForm/Block/EavForm.php:31` → same.
  - `NebulaComponent/view/adminhtml/templates/snippet/rule_editor.phtml:51` → create `RuleEditorViewModel`, pass via layout XML `<arguments><argument name="viewModel" xsi:type="object">…</argument></arguments>`.
  - `Magento_Theme/templates/root.phtml:13` → extract into `RootViewModel`.
- [ ] 2.3  Introduce a `NebulaComponent\ViewModel\` namespace. Every non-trivial phtml gets a dedicated ViewModel passed via `block.getData('view_model')`. Document pattern in `docs/DEVELOPER_GUIDE.md`.
- [ ] 2.4  Move HTML assembly out of `Grid::renderColumnValue()` (Grid.php lines 173–267). Each built-in column type becomes a `ColumnRenderer` class registered in `RendererPool` (the existing extension point). `Grid::renderColumnValue()` shrinks to: `return $this->rendererPool->getColumnRenderer($type)->render($column, $item);`.
- [ ] 2.5  Move section/row/column layout flattening out of `Form::renderSection()` and `EavForm::renderLayoutNode()` into a `LayoutTreeRenderer` service.
- [ ] 2.6  Rule: **no `new` keyword and no `ObjectManager::getInstance()` in any phtml.** Enforce via a simple grep check in CI.

### Acceptance
- `grep "ObjectManager" app/code/Nebula --include="*.php" --include="*.phtml" | grep -v /Test/` returns **≤5** lines, each justified with a `// nebula:allow-object-manager <reason>` comment.
- `grep "new \\\\" app/code/Nebula --include="*.phtml"` returns zero.
- Grid block drops from 380 → ≤200 lines.
- EavForm block drops from 659 → ≤350 lines.

---

# Phase 3 — Compile the Manifest, Wire the Cache

**Goal:** stop re-scanning every module on every admin request. Resolve → merge → validate → cache at deployment time.

**Score impact:** +2 Scalability, +1 Framework architecture, +1 DX.

### Tasks
- [ ] 3.1  Implement caching in `NebulaComponent\Model\Definition\Resolver` — the `CACHE_PREFIX`/`CACHE_TAG` constants exist but are unused. Use Magento's `Cache\Type` framework. Key: `nebula_def_{type}_{id}_{modulehash}`. Tag: `nebula_definitions`.
- [ ] 3.2  Register a Magento cache type `nebula_definitions` (add `etc/cache.xml`). Flush via `bin/magento cache:clean nebula_definitions`.
- [ ] 3.3  Add `bin/magento nebula:compile` CLI: resolves every `{type, id}` pair found across modules, validates against schema (Phase 4), writes merged definitions to `generated/nebula/definitions.php` (PHP `var_export`, loaded with opcache). Production mode uses the compiled file; developer mode uses the Resolver directly.
- [ ] 3.4  Wire `nebula:compile` into `bin/magento setup:di:compile` via event/plugin so normal deploy flows pick it up.
- [ ] 3.5  Add cache-invalidation hooks: `module:enable|disable`, `setup:upgrade`, manual `cache:clean nebula_definitions`. Document in `docs/OPERATIONS.md`.
- [ ] 3.6  Benchmark: capture "resolve product_listing definition" latency before (cold) and after (cached). Commit the numbers into this file so future drift is visible.

### Acceptance
- Cold resolve: current time documented (e.g., 8ms).
- Warm resolve (cache hit): <0.5ms.
- `nebula:compile` produces a deterministic `generated/nebula/definitions.php`.
- `cache:clean` invalidates it.

---

# Phase 4 — Real JSON Schemas + Lint

**Goal:** `nebula:lint` today only checks key presence. Replace with JSON Schema Draft 2020-12 validation, IDE autocomplete, and codegen-ready contracts.

**Score impact:** +2 DX, +1 Extensibility, +1 Enterprise readiness.

### Tasks
- [ ] 4.1  Author schemas under `NebulaComponent/schemas/`:
  - `grid.schema.json` — covers columns, filters, mass actions, data source, settings, ACL.
  - `form.schema.json` — covers fieldsets, fields, layout tree, validation rules.
  - `eav-form.schema.json` — extends form.schema.json with `entity`, `attributeSet`, `overrides`, `excludeGroups`.
  - `snippet.schema.json` — id, template, options, layout (for layout snippets).
- [ ] 4.2  Rewrite `Console/Command/LintCommand.php` to use `justinrainbow/json-schema` (Composer package) instead of the hand-rolled key check at line 120. Fail on: unknown properties (with `additionalProperties: false`), type mismatches, invalid enum values, missing `$ref` targets.
- [ ] 4.3  Publish a VS Code schema association (`.vscode/settings.json` example in `docs/DEVELOPER_GUIDE.md`) so grid/form JSON files get autocomplete and red squiggles for free.
- [ ] 4.4  Add `nebula:lint --fix` that applies automated fixes (alphabetize columns, format JSON, add missing `position`).
- [ ] 4.5  Add `nebula:generate:schema-docs` that renders schemas → `docs/schemas/GRID.md`, etc. Keep docs in sync with code.
- [ ] 4.6  Run `nebula:lint` on every existing JSON definition; fix all violations. Add `nebula:lint` to CI gate.

### Acceptance
- All 118 existing JSON files pass strict schema validation.
- VS Code autocompletes grid/form JSON keys.
- CI fails a PR that adds an invalid JSON.
- `nebula:generate:schema-docs` output matches schemas on every commit (drift check).

---

# Phase 5 — Thin Templates, Renderer Extraction

**Goal:** no phtml >200 lines. No HTML-in-PHP-strings. No inline `<script>` blocks in phtml.

**Score impact:** +2 Maintainability, +1 Scalability.

### Tasks
- [ ] 5.1  Break up `NebulaForm/view/adminhtml/templates/eav/form.phtml` (623 lines):
  - Extract `renderField` closure → `Field\EavFieldRenderer` service.
  - Extract layout-tree walker → `Form\LayoutTreeRenderer` service.
  - Extract action buttons → `eav/form-actions.phtml` partial.
  - Extract each node type (row/column/section/tabs) → `eav/nodes/{row,column,section,tabs}.phtml` partial.
  - Target: <200 lines in the main file.
- [ ] 5.2  Break up `NebulaGrid/view/adminhtml/templates/grid.phtml` (385 lines):
  - Toolbar (search, add button, mass actions) → `grid/toolbar.phtml`.
  - Filter row → `grid/filters.phtml`.
  - Pagination → `grid/pagination.phtml`.
  - Table body → `grid/body.phtml`.
  - Target: main file is just the composition root, <150 lines.
- [ ] 5.3  Audit all 21 phtml files with inline `<script>`. For each: (a) move the JS into `web/js/` as a named Alpine component or function, (b) reference via `x-data="myComponent(data)"`. Goal: **zero inline `<script>` blocks** in phtml.
- [ ] 5.4  Audit HTML-in-PHP-strings (badges, buttons, links in `Grid::renderColumnValue`, `EavForm::renderFieldset`). Move to phtml partials. PHP should return data; phtml should render it.
- [ ] 5.5  Add a CI check: `grep -l "<script" app/code/Nebula --include="*.phtml"` must return 0 files.

### Acceptance
- No phtml >200 lines (`find app/code/Nebula -name "*.phtml" -exec wc -l {} + | awk '$1>200'` returns none).
- No inline `<script>` in any phtml.
- No HTML concatenated as strings in any PHP file (spot-checked on Grid and EavForm blocks).

---

# Phase 6 — JS Modernization

**Goal:** ~3,200 lines of untyped, untested, un-modularized JS → TypeScript modules with tests.

**Score impact:** +2 Maintainability, +1 DX.

### Tasks
- [ ] 6.1  Introduce a JS build step using **esbuild** (200ms cold builds, zero config):
  - Config at `app/design/adminhtml/Nebula/backend/web/build.mjs`.
  - Source: `web/ts/**/*.ts`.
  - Output: `web/js/dist/{nebula-component,nebula-grid,nebula-form,...}.js`.
  - Add `npm run build:js` and `npm run watch:js` to `package.json`.
- [ ] 6.2  Convert Nebula JS files to TS one by one:
  - `nebula-models.js` → `nebula-models.ts` (define `NebulaModel` interface).
  - `nebula-validate.js` → `nebula-validate.ts`.
  - `nebula-toast.js` → `nebula-toast.ts`.
  - `nebula-modal.js` → `nebula-modal.ts`.
  - `nebula-grid.js` → `nebula-grid.ts`.
  - `nebula-form.js` → `nebula-form.ts`.
  - `nebula-component.js` → split into `nebula-fields/{text,select,toggle,...}.ts` (this file is 445 lines — it's a god file).
  - `nebula-rule-editor.js` → `nebula-rule-editor.ts`.
- [ ] 6.3  Define the core types (`web/ts/types.ts`):
  ```ts
  interface NebulaModel {
    serialize(): Array<{name: string; value: string | number | boolean | null}>;
    validate?(): boolean;
    destroy?(): void;
  }
  interface ColumnDefinition { /* mirror grid.schema.json */ }
  interface FieldDefinition { /* mirror form.schema.json */ }
  ```
- [ ] 6.4  Add Vitest tests at `web/ts/__tests__/`:
  - `nebula-models.test.ts` — register/unregister/serialize/validate store.
  - `nebula-validate.test.ts` — every validation rule.
  - `nebula-form.test.ts` — save flow happy path + error path.
  - `nebula-rule-editor.test.ts` — rule condition building.
  - Target ≥70% line coverage on each.
- [ ] 6.5  Delete the 4 vendor `.min.js` files (`alpine.min.js`, `alpine-collapse.min.js`, `chart.min.js`, `sortable.min.js`) and install them as npm deps bundled by esbuild. Eliminates the "what version is this" question.
- [ ] 6.6  Gate JS deploy on `npm test` passing in CI.

### Acceptance
- Zero `.js` files in `web/js/` that aren't build outputs or vendor bundles.
- `npm run build:js` produces deterministic bundles.
- `npm test` runs ≥20 tests green.
- TS strict mode on (`"strict": true` in `tsconfig.json`).

---

# Phase 7 — Extension Contracts

**Goal:** third parties can extend Nebula via published, typed contracts — not by guessing FQCNs or string-matching on renderer names.

**Score impact:** +2 Extensibility, +1 Framework architecture.

### Tasks
- [ ] 7.1  **Provider alias registry.** Today JSON hardcodes FQCNs like `"provider": "Nebula\\Catalog\\Model\\DataProvider\\ProductProvider"`. Introduce `DataProviderRegistry` keyed by string alias (e.g., `"provider": "product.grid"`). DI config maps alias → class. Document in `docs/EXTENSION_POINTS.md`.
- [ ] 7.2  Same for save handlers, option sources, and filter option sources — alias-based, not FQCN.
- [ ] 7.3  **Conditional rendering primitive.** Add support for `{"if": "expr", "then": {...}, "else": {...}}` nodes evaluated by a `ConditionEvaluator` service. Expression language: safe subset (field equality, role check, config flag check). Wired into SnippetResolver.
- [ ] 7.4  **Lifecycle hooks.** Expose Magento-style events at key points: `nebula_definition_resolved_before`, `nebula_definition_resolved_after`, `nebula_grid_data_fetched_after`, `nebula_form_saved_after`. Document each event's payload.
- [ ] 7.5  **Error/loading conventions.** Ship a `<x-nebula-error>` and `<x-nebula-loading>` Alpine component. Every grid/form uses them automatically. Consistent UX for all admin pages.
- [ ] 7.6  **Column/Field extension API.** The `RendererPool` is the official extension point (after Phase 2.4). Document how to register a custom column type via DI — one copy-pasteable example.
- [ ] 7.7  Write `docs/EXTENSION_POINTS.md`:
  - The 6 ways to extend Nebula (JSON overlay, snippet, renderer, data provider, save handler, event observer).
  - One runnable example per way.
  - Conflict-resolution rules (module sequence, position, `$remove`).
- [ ] 7.8  Tag it: publish a `@since 1.0` annotation convention and a deprecation policy: "public APIs carry `@api`, removal requires one minor-version deprecation cycle."

### Acceptance
- No JSON definition carries a FQCN in `provider`, `saveHandler`, `optionsSource`, or `filterOptionsSource` — all are aliases.
- `docs/EXTENSION_POINTS.md` has 6 runnable examples.
- Extension contracts are documented with inline examples; standalone development modules are not shipped in the repository.

---

# Phase 8 — Cleanup & Hygiene

**Goal:** stop paying ongoing tax for things that shouldn't be in the repo, shouldn't be in the CSS, shouldn't be in the transformer.

**Score impact:** +1 Maintainability.

### Tasks
- [ ] 8.1  Remove `app/design/adminhtml/Nebula/backend/web/node_modules/` from git (33 MB). Add to `.gitignore`. Document `npm ci` as part of deploy in `docs/OPERATIONS.md`.
- [ ] 8.2  Audit the 97 `!important` declarations in `app.css` (2,056 lines). Most are Tailwind-overrides-Magento fights. For each: (a) scope it with a parent selector so `!important` isn't needed, or (b) delete the legacy Magento rule it's fighting. Target: <20 `!important` total.
- [ ] 8.3  Remove legacy-DOM-patch scripts from `Magento_Theme/templates/root.phtml:28` (the RequireJS/define/legacy-globals no-ops). After Phase 2+5, these should be unnecessary.
- [ ] 8.4  Finish or delete the `UiTransformer` TODOs:
  - `FormTransformer.php:95` and `ListingTransformer.php:131` emit `TODO_NEBULA_PROVIDER_CLASS`. After Phase 7.1, replace with provider alias emission.
  - `FormTransformer.php:38` and `ListingTransformer.php:61` emit manual-migration warnings. Either implement the case or document and fail fast.
- [ ] 8.5  Remove the `.djson` fallback in `Loader::load()` if no `.djson` files exist in the repo — one extension, not two.
- [ ] 8.6  Align naming consistency in snippets (~23 of them): `status_badge`, `seo_preview`, `two_column`. Pick a convention (snake_case is current), enforce via lint.
- [ ] 8.7  Delete the dead `Form/Save` controller if it's unused after Phase 1.4.

### Acceptance
- `du -sh app/design/adminhtml/Nebula/backend/web/node_modules` → not tracked (absent or gitignored).
- `grep -c "!important" app/.../app.css` ≤ 20.
- Zero TODO_NEBULA markers.
- Zero dead code paths (coverage report shows no 0% files in core modules).

---

## Cross-Phase Invariants

Things that must remain true through every phase:

1. **No Magento admin page regresses.** Smoke E2E (Phase 0.3) runs on every PR.
2. **No public JSON key renames without deprecation.** If we rename `dataSource` we accept both for one minor version.
3. **Every phase ends green:** CI, lint, doctor, smoke. No "we'll fix it next phase."
4. **Memory update:** after every phase, update `~/.claude/projects/.../memory/project_nebula_architecture.md` with the new architectural state.

---

# Phase 9 — Feature Coverage ≥80% of Magento Admin Core

**Goal:** close the parity gaps Jakub identified. Ship what admins actually use every day. Remaining 20% gets its own structured phase later.

**Score impact:** +2 Enterprise readiness, +1 Framework architecture (because gaps expose missing primitives).

## Known gaps (Jakub's list — Day 0 triage)

### Forms — create mode broken
- [ ] 9.1  `catalog_product_new` — product edit works; new product form is missing or broken. Likely: the form definition assumes an existing entity_id. Fix: `new` variant resolver that loads attribute set defaults without requiring a loaded Product.
- [ ] 9.2  `catalog_category_new` — same pattern as 9.1.
- [ ] 9.3  `admin_user_new` — no new-user form exists.
- [ ] 9.4  `admin_user_role_new` — no new-role form exists.
- [ ] 9.5  `catalog_rule_new` — create-mode missing for catalog price rules.
- [ ] 9.6  `sales_rule_new` — create-mode missing for cart price rules.
- [ ] 9.7  `url_rewrite_new` and `url_rewrite_edit` — URL rewrite forms missing.

### Grids / views — not ported
- [ ] 9.8  `admin_user_edit` — edit form.
- [ ] 9.9  `admin_user_role_edit` — role permissions editor (tree checkbox UI).
- [ ] 9.10 `invoice_view` — per-invoice detail page broken.
- [ ] 9.11 `creditmemo_view` — broken.
- [ ] 9.12 `shipment_view` (shipping memo) — broken.
- [ ] 9.13 `currency_rates` and `currency_grid` — still using legacy UI Component, not Nebula.
- [ ] 9.14 All Marketing menu items currently empty — audit and port: newsletter subscribers, templates, search terms, search synonyms, URL rewrites (9.7), etc.

### Bugs — cross-cutting
- [ ] 9.15 **HTML entity encoding bug.** `CoolTech&trade;` renders literally. Material attribute on product edit shows raw entities. Root cause: double-escaping or missing `html_entity_decode` pass before rendering. Fix in field value pipeline, add a test fixture with `&trade;`, `&copy;`, `&reg;`, `&amp;`, Cyrillic, CJK.
- [ ] 9.16 **Menu active-state bug.** "Index Management" active → correctly highlighted. "Cache Management" active → NOT highlighted. Likely: menu matcher uses wrong URL segment. Fix the ActiveMenuResolver to match on the full admin route, not just the first segment. Add test fixtures for 5 known deep routes.
- [ ] 9.17 **Theme preference cookie.** Store user's selected theme in a cookie, apply to `<body class>` on every admin page. Uncached pages so vanilla cookie read works. Scope: cookie name `nebula_theme`, values `light|dark|auto` (auto uses `prefers-color-scheme`), body class `theme-light`/`theme-dark`. Add a theme switcher component in the header (coordinate with contractor's `<x-nebula-*>` components).

## Ownership

**Primary:** `nebula-feature-auditor` (new agent, created in Phase 9).

This agent audits, triages, and dispatches fixes. For each gap:
1. Confirm reproduction on a running MageBox.
2. Write a failing test (unit or E2E).
3. Fix.
4. Update STATUS.md feature-coverage table.

The auditor may delegate cross-cutting bugs (9.15 entity encoding, 9.16 menu state, 9.17 cookie) back to the orchestrator to spawn focused fix agents.

## Acceptance

- [ ] All 17 gaps in the list resolved.
- [ ] Feature coverage matrix in STATUS.md shows ≥80% of Magento admin core features on Nebula (with the remaining 20% explicitly listed and deferred).
- [ ] Regression tests for every cross-cutting bug.
- [ ] No `TODO_NEBULA` or `// not implemented` in the fix code.

---

# Phase 10 — UiComponent → Nebula Migrator Library

**Goal:** turn the manual porting of legacy Magento UI Component forms/listings into a one-line CLI: `bin/magento nebulam:migrate MODULE_NAME`. Library-first, CLI-thin.

**Score impact:** +2 DX, +1 Extensibility. This is what lets Nebula scale beyond Jakub hand-writing every port.

## Scope

A new module: `Nebula_Migrator` (not to be confused with existing `Nebula_UiTransformer` — that one transforms XML to JSON; this one goes further: full module conversion).

### CLI contract

```
bin/magento nebulam:migrate <MODULE_NAME> [--dry-run] [--only=grid|form|menu] [--overwrite] [--report=path.json]
```

Behavior:
1. Resolve the module path (e.g. `Magento_Catalog`).
2. Discover all `view/adminhtml/ui_component/*.xml` files.
3. For each listing XML → emit `view/adminhtml/grid/<id>.json` (Nebula grid definition).
4. For each form XML → emit `view/adminhtml/form/<id>.json` (Nebula form definition).
5. Scan `etc/adminhtml/menu.xml` and emit any needed Nebula menu entries.
6. Emit a migration report as JSON: what was converted, what needed manual attention, what confidence level.
7. Write files under a NEW Nebula bridge module by default (e.g. `Nebula_Bridge_Catalog`) so the source module stays untouched. `--overwrite` writes into the source module itself.

### Library primitives

1. `ModuleResolver` — given `Magento_Catalog`, find its filesystem path via Magento's `ComponentRegistrar`.
2. `UiComponentDiscovery` — enumerates UI Component XML files.
3. `ListingConverter` — transforms listing XML → Nebula grid JSON. Handles:
   - Columns (name, label, dataType, filter, bookmark-visibility).
   - Data source (uiComponent `dataSource` element → Nebula `dataSource` with alias via Phase 7 registry; fallback to FQCN with lint warning).
   - Mass actions.
   - Toolbar / bookmark config (dropped — Nebula replaces with its toolbar primitives).
4. `FormConverter` — transforms form XML → Nebula form JSON. Handles:
   - Fieldsets, fields, dataType, required/pattern/min/max.
   - Select option sources.
   - Dynamic rows (repeater widgets).
   - Uploaders.
5. `MenuMigrator` — ports adminhtml menu entries so migrated grids are reachable.
6. `AliasRegistrar` — for every data provider/save handler found, register an alias (Phase 7) in the bridge module's `di.xml`.
7. `ConfidenceScorer` — per-file 0.0–1.0 score. Below 0.6 → flag for manual review in the report.
8. `MigrationReport` — a typed DTO + JSON serializer.

### What cannot auto-migrate

- Custom `<column class="Vendor\...">` classes with rendering logic — emit a stub column renderer class in the bridge module with a `// manual: port render logic` comment.
- `<dataProvider class="Vendor\...">` — emit an alias registration but leave the class itself; Nebula and UI Component provider contracts differ slightly (pagination/sort shape).
- PageBuilder-integrated forms: no free target exists since `Nebula_PageBuilder` left the free package (#260). Skip them and report.
- Knockout-specific `listing-paging-positions`, `bookmark`, layered navigation — Nebula replaces with its own primitives.

### Acceptance

- [ ] `bin/magento nebulam:migrate Magento_Catalog --dry-run --report=/tmp/r.json` produces a report with at least product_form, category_form, product_listing, category_listing.
- [ ] `bin/magento nebulam:migrate Magento_Customer` produces customer_listing, customer_edit with confidence ≥0.8 each.
- [ ] `bin/magento nebulam:migrate Magento_Sales --only=grid` produces orders, invoices, credit memos, shipments grids.
- [ ] Every auto-emitted JSON passes Phase 4 lint strict mode.
- [ ] Library has ≥70% unit coverage, uses fixture UI Component XMLs.
- [ ] Doc: `docs/MIGRATION_CLI.md` with the 5 most useful recipes.

## Ownership

**Primary:** `nebula-migrator` (new agent, Phase 10).

## Dependency ordering

Phase 10 depends on:
- **Phase 4 (schemas)** — so output can be validated.
- **Phase 7 (alias registries)** — so data providers emit aliases not FQCNs.

Phase 10 dispatches in Wave 3 alongside the templator, or Wave 4 if Waves 2 and 3 run long.

---

## Out of Scope (keep saying no)

These would bump enterprise-readiness to 10 but are explicitly **not pursued**:

- Audit log of admin actions.
- Field-level RBAC beyond Magento ACL.
- Telemetry/metrics (Prometheus, Datadog, etc.).
- Feature flag framework.
- Multi-tenant isolation.
- SSO/SAML/OIDC login.
- SOC 2 / ISO 27001 paperwork.
- "Pro Edition" gating.
- i18n beyond Magento's standard CSV.
- Dark mode (listed in IDEAS.md — fine to add, but not part of this plan).

---

## Delivery Order Recommendation

If we can only do half the work, do these **in this order**:

1. **Phase 0** (safety net) — mandatory.
2. **Phase 1** (unify forms) — biggest visible win.
3. **Phase 4** (schemas) — unlocks DX immediately.
4. **Phase 2** (kill OM/leaks) — unlocks Phase 5.
5. **Phase 3** (compile/cache) — performance.
6. **Phase 5** (thin templates).
7. **Phase 6** (JS modernization).
8. **Phase 7** (contracts).
9. **Phase 8** (cleanup) — trailing.

Even doing just phases 0–4 gets Nebula to ~8.3/10. Phases 5–8 push past 9.

---

## Tracking

This file is the source of truth. Tick boxes as work lands. Update the "Verified Baseline" table when metrics drift. Reference this file's section numbers in commit messages and PR titles (e.g., `feat(nebula): [BP-1.3] consolidate validators`).
