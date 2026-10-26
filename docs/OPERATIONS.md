# Nebula — Operations Guide

Operational runbook for deploying, rebuilding, and maintaining Nebula in a Magento 2 admin environment.

## Deploy Steps

Run these in order on every deploy. Nebula is a framework + theme pair; the theme now has a Node build step.

```bash
# 1. Install PHP dependencies (normal Magento flow).
composer install --no-dev --optimize-autoloader

# 2. Install the Nebula theme's JS/CSS toolchain.
cd app/design/adminhtml/Nebula/backend/web
npm ci
npm run build
cd -

# 3. Standard Magento deploy flow.
bin/magento setup:upgrade
bin/magento setup:di:compile
bin/magento setup:static-content:deploy -f
bin/magento cache:flush
```

### Why `npm ci`

`node_modules/` is no longer committed to the repository (Phase 8a). It is now listed in the repo-root `.gitignore`. Every deploy must reinstall it from `package-lock.json`. `npm ci` is preferred over `npm install` because it is deterministic and will fail loud if the lockfile drifts.

### Build outputs

The following paths are also gitignored and regenerated on every build:

- `app/design/adminhtml/Nebula/backend/web/css/dist/`
- `app/design/adminhtml/Nebula/backend/web/js/dist/`
- `generated/nebula/`

If any of these are missing after a deploy, re-run `npm run build` from the theme `web/` directory.

## Rebuilding CSS / JS Locally

From the Nebula theme `web/` directory:

```bash
cd app/design/adminhtml/Nebula/backend/web

# One-shot build (production-style).
npm run build

# Watch mode for local development.
npm run watch
```

After a rebuild, you usually also need to refresh Magento's static content view:

```bash
bin/magento cache:clean full_page layout block_html
```

If you added or removed a static asset (new font, image, new `.js` bundle), run:

```bash
bin/magento setup:static-content:deploy -f en_US
```

## Flushing the Nebula Definitions Cache

Nebula resolves grid, form, snippet, and component definitions from JSON files across modules. The Resolver caches merged definitions in the dedicated `nebula_definitions` cache type.

```bash
# Flush Nebula's definition cache only.
bin/magento cache:clean nebula_definitions

# Or flush everything if you're unsure.
bin/magento cache:flush
```

The cache invalidates automatically when:

- `bin/magento setup:upgrade` runs — Magento flushes `config` (which the Nebula cache rides under) and the subsequent admin request re-resolves.
- `bin/magento module:enable|disable` runs — module enable/disable changes the hashed-modules component of every cache key, so existing entries become unreachable and stale entries age out via tag-based cleaning.
- The application mode transitions into `production` — operators are expected to run `bin/magento nebula:compile` (see below) and that manifest replaces the runtime cache entirely.

## Compiling the Manifest (production deploys)

In production mode the Resolver never re-scans modules and never touches the cache backend. It reads a deterministic, versioned PHP manifest at `generated/nebula/definitions.php` keyed by `"<type>:<id>"`.

Generate/refresh the manifest with:

```bash
bin/magento nebula:compile                       # compile all definitions
bin/magento nebula:compile --verify              # CI drift gate: fail if the manifest is stale
bin/magento nebula:compile --only=grid:product_listing   # single-definition debug
```

`nebula:compile` is a separate, explicit deploy step — run it after `setup:di:compile`. It used
to be advertised as automatic, via a plugin on `setup:di:compile`; that plugin never ran once,
because setup commands are instantiated by the Laminas service manager
(`setup/src/Magento/Setup/Console/CommandList.php`), not by the object manager, so no interceptor
is ever generated for them. The plugin is gone (2026-09-13) rather than left as a false promise.

Forgetting the step is no longer fatal. In production mode the Resolver prefers the manifest;
when the file is missing, or a definition was added after the last compile, it logs one warning
per definition naming `nebula:compile` and answers from the default-mode path (live resolve,
cached by module hash). The admin renders — slower on the first request — instead of returning
Magento's error page on every URL. The common `rm -rf generated/*` deploy step therefore costs
a warning and a slow request, not an outage; the warning is your cue to run the command.

The output file is byte-identical across re-runs given the same input JSONs — commit it or regenerate on every deploy, but do not hand-edit.

## Troubleshooting

### "UiTransformer: cannot derive provider alias for ..."

Expected error. The `NebulaUiTransformer` refuses to emit a placeholder data-provider string when the Phase 7 `DataProviderRegistry` has not yet been wired for the source UI Component. Register an alias for your data provider (after Phase 7), then re-run the transform.

### Missing assets in the admin UI

Confirm `npm run build` succeeded and that `setup:static-content:deploy` has run for the current theme. The theme `package.json` lists required build outputs; any missing output is a build failure.

### Nebula doctor

`bin/magento nebula:doctor` prints a one-shot operational snapshot (module count, definition count, cache status, renderer pool size, unresolved `@ref`s, storefront companion packages, utilities emitted nowhere). Use it as the first diagnostic step.

### A module's admin markup renders unstyled

`bin/magento nebula:css:check` lists every raw Tailwind utility an enabled module's adminhtml templates use that no loaded stylesheet emits. Nebula ships one compiled stylesheet with the utilities its own build saw; a third-party module's `grid-cols-7` compiles to nothing unless the module is scanned into a project build (`build-css.mjs --project` into a child theme) or ships the class itself under `view/adminhtml/web/css/`. Exit 1 on a miss, so it belongs in the deploy pipeline next to `nebula:lint`.

## Related Documents

- `BATTLEPLAN.md` — phased roadmap and acceptance criteria.
- `ARCHITECTURE.md` — module layout and runtime contracts.
- `DEVELOPER_GUIDE.md` — authoring grids, forms, and snippets.
- `MIGRATION_GUIDE.md` — porting legacy UI Component modules into Nebula.
