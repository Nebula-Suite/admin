# Nebula Admin

A modern admin theme for Magento Open Source and MageOS, built with Alpine.js and Tailwind CSS.

This is the **Nebula-Suite/admin** monorepo. Every Nebula admin package is developed here, each in its own directory under `src/`, and published to its own read-only mirror repository (see [Package splits](#package-splits)). The repository root is the `nebula/admin` Composer metapackage. It replaces the `Nebula-Suite/nebula-admin` monorepo (whose `code/Nebula/<Module>` and `design/adminhtml/Nebula/backend` directories are now `src/<mirror>`) and the standalone `nebula-admin-skins` and `module-nebula-ui-bridge` repositories, with the history of every mirror kept.

## Packages

| Directory | Composer package | Magento module | Mirror repository | Ships in |
| --- | --- | --- | --- | --- |
| `src/magento2-nebula-theme-switcher` | `nebula/module-theme-switcher` | `Nebula_ThemeSwitcher` | [Nebula-Suite/magento2-nebula-theme-switcher](https://github.com/Nebula-Suite/magento2-nebula-theme-switcher) | optional |
| `src/module-nebula` | `nebula/module-core` | `Nebula_Core` | [Nebula-Suite/module-nebula](https://github.com/Nebula-Suite/module-nebula) | nebula/admin |
| `src/module-nebula-component` | `nebula/module-component` | `Nebula_Component` | [Nebula-Suite/module-nebula-component](https://github.com/Nebula-Suite/module-nebula-component) | nebula/admin |
| `src/module-nebula-crud-fixture` | `nebula/module-crud-fixture` | `Nebula_CrudFixture` | none, never split | development fixture |
| `src/module-nebula-crud-generator` | `nebula/module-crud-generator` | `Nebula_CrudGenerator` | [Nebula-Suite/module-nebula-crud-generator](https://github.com/Nebula-Suite/module-nebula-crud-generator) | nebula/admin |
| `src/module-nebula-currency` | `nebula/module-currency` | `Nebula_Currency` | [Nebula-Suite/module-nebula-currency](https://github.com/Nebula-Suite/module-nebula-currency) | nebula/admin |
| `src/module-nebula-directive` | `nebula/module-directive` | `Nebula_Directive` | [Nebula-Suite/module-nebula-directive](https://github.com/Nebula-Suite/module-nebula-directive) | nebula/admin |
| `src/module-nebula-email-template-editor` | `nebula/module-email-template-editor` | `Nebula_EmailTemplateEditor` | [Nebula-Suite/module-nebula-email-template-editor](https://github.com/Nebula-Suite/module-nebula-email-template-editor) | nebula/admin |
| `src/module-nebula-form` | `nebula/module-form` | `Nebula_Form` | [Nebula-Suite/module-nebula-form](https://github.com/Nebula-Suite/module-nebula-form) | nebula/admin |
| `src/module-nebula-grid` | `nebula/module-grid` | `Nebula_Grid` | [Nebula-Suite/module-nebula-grid](https://github.com/Nebula-Suite/module-nebula-grid) | nebula/admin |
| `src/module-nebula-landing-page` | `nebula/module-landing-page` | `Nebula_LandingPage` | [Nebula-Suite/module-nebula-landing-page](https://github.com/Nebula-Suite/module-nebula-landing-page) | nebula/admin |
| `src/module-nebula-media` | `nebula/module-media` | `Nebula_Media` | [Nebula-Suite/module-nebula-media](https://github.com/Nebula-Suite/module-nebula-media) | nebula/admin |
| `src/module-nebula-menu` | `nebula/module-menu` | `Nebula_Menu` | [Nebula-Suite/module-nebula-menu](https://github.com/Nebula-Suite/module-nebula-menu) | nebula/admin |
| `src/module-nebula-merchandiser` | `nebula/module-merchandiser` | `Nebula_Merchandiser` | [Nebula-Suite/module-nebula-merchandiser](https://github.com/Nebula-Suite/module-nebula-merchandiser) | nebula/admin |
| `src/module-nebula-passkey` | `nebula/module-passkey` | `Nebula_Passkey` | [Nebula-Suite/module-nebula-passkey](https://github.com/Nebula-Suite/module-nebula-passkey) | nebula/admin |
| `src/module-nebula-product-label` | `nebula/module-product-label` | `Nebula_ProductLabel` | [Nebula-Suite/module-nebula-product-label](https://github.com/Nebula-Suite/module-nebula-product-label) | nebula/admin |
| `src/module-nebula-quill` | `nebula/module-quill` | `Nebula_Quill` | [Nebula-Suite/module-nebula-quill](https://github.com/Nebula-Suite/module-nebula-quill) | nebula/admin |
| `src/module-nebula-reports` | `nebula/module-reports` | `Nebula_Reports` | [Nebula-Suite/module-nebula-reports](https://github.com/Nebula-Suite/module-nebula-reports) | nebula/admin |
| `src/module-nebula-roles` | `nebula/module-roles` | `Nebula_Roles` | [Nebula-Suite/module-nebula-roles](https://github.com/Nebula-Suite/module-nebula-roles) | nebula/admin |
| `src/module-nebula-skin` | `nebula/module-skin` | `Nebula_Skin` | [Nebula-Suite/module-nebula-skin](https://github.com/Nebula-Suite/module-nebula-skin) | nebula/admin |
| `src/module-nebula-store` | `nebula/module-store` | `Nebula_Store` | [Nebula-Suite/module-nebula-store](https://github.com/Nebula-Suite/module-nebula-store) | nebula/admin |
| `src/module-nebula-system` | `nebula/module-system` | `Nebula_System` | [Nebula-Suite/module-nebula-system](https://github.com/Nebula-Suite/module-nebula-system) | nebula/admin |
| `src/module-nebula-theme` | `nebula/module-theme` | `Nebula_Theme` | [Nebula-Suite/module-nebula-theme](https://github.com/Nebula-Suite/module-nebula-theme) | nebula/admin |
| `src/module-nebula-ui-bridge` | `nebula/module-ui-bridge` | `Nebula_UiBridge` | [Nebula-Suite/module-nebula-ui-bridge](https://github.com/Nebula-Suite/module-nebula-ui-bridge) | optional |
| `src/module-nebula-ui-removal` | `nebula/module-ui-removal` | `Nebula_UiRemoval` | [Nebula-Suite/module-nebula-ui-removal](https://github.com/Nebula-Suite/module-nebula-ui-removal) | nebula/admin |
| `src/module-nebula-ui-transformer` | `nebula/module-ui-transformer` | `Nebula_UiTransformer` | [Nebula-Suite/module-nebula-ui-transformer](https://github.com/Nebula-Suite/module-nebula-ui-transformer) | nebula/admin |
| `src/module-nebula-user` | `nebula/module-user` | `Nebula_User` | [Nebula-Suite/module-nebula-user](https://github.com/Nebula-Suite/module-nebula-user) | nebula/admin |
| `src/nebula-admin-skins` | `nebula/module-admin-skins` | `Nebula_AdminSkins` | [Nebula-Suite/nebula-admin-skins](https://github.com/Nebula-Suite/nebula-admin-skins) | optional |
| `src/nebula-module-upgrade` | `nebula/module-upgrade` | `Nebula_Upgrade` | [Nebula-Suite/nebula-module-upgrade](https://github.com/Nebula-Suite/nebula-module-upgrade) | nebula/admin |
| `src/theme-adminhtml-nebula` | `nebula/theme-adminhtml-backend` | `Nebula/backend` (adminhtml theme) | [Nebula-Suite/theme-adminhtml-nebula](https://github.com/Nebula-Suite/theme-adminhtml-nebula) | nebula/admin |

Each directory under `src/` is named after its mirror repository. Every package carries its own `composer.json`, `LICENSE.md` and `README.md`; the packages of the `nebula/admin` set also carry a `CHANGELOG.md`.

## Install

Nebula Admin 1.5.0 is a Composer metapackage (`nebula/admin`) for Magento Open Source 2.4.9 and MageOS. It needs PHP 8.3, 8.4 or 8.5 and `magento/framework ~103.0.9`. PHP 8.1 and 8.2 cannot install the full theme; see the [PHP compatibility matrix](docs/developer/getting-started/php-compatibility.md).

### Quick install

From your Magento root, install the whole Free suite:

```sh
composer require nebula/suite
```

Or install only the admin theme:

```sh
composer require nebula/admin:^1.5
```

Then:

```sh
php bin/magento setup:upgrade
php bin/magento nebula:deploy:compile
php bin/magento setup:static-content:deploy -f --area adminhtml --theme Nebula/backend en_US
php bin/magento cache:clean
```

Use the locales your store has enabled in the static deploy command.

### First sign in

Open the admin URL and sign in. Nebula asks each administrator to enrol a second factor (Google Authenticator or a passkey). Read [first sign in](docs/user/getting-started/first-sign-in.md) before installing on a store that already has administrators, and [upgrade and opt out](docs/developer/getting-started/upgrade-and-opt-out.md) to switch back.

### What gets installed

`nebula/admin` is a metapackage. It installs 25 modules and the `Nebula/backend` theme: every package in the table below marked **nebula/admin**. `Nebula_Core` (`nebula/module-core`) holds the shared configuration and admin integration. The component engine, forms, grids, feature integrations and authentication are separate Composer modules.

Optional packages, not part of the metapackage:

- `nebula/module-theme-switcher` (`Nebula_ThemeSwitcher`): developer tool for switching admin themes.
- `nebula/module-ui-bridge` (`Nebula_UiBridge`): converts supported third-party UI Components. Installed separately; conversion stays off until enabled in configuration.
- `nebula/module-admin-skins` (`Nebula_AdminSkins`): thirteen extra skins; the metapackage ships six.
- `nebula/module-product-label-storefront` (`Nebula_ProductLabelStorefront`): draws product labels on Nebula Storefront product cards. Requires `nebula/magento2-storefront-core`. Developed in [Nebula-Suite/frontend](https://github.com/Nebula-Suite/frontend/tree/main/src/module-nebula-product-label-storefront), not in this repository.

The development-only `Nebula_CrudFixture` is excluded from the release. Multiblog is a separate product and not a dependency.

The UI Bridge supports a subset of UI Component behaviour. Verify an extension's permissions, edit and save round trip, grid actions and export before enabling conversion for it.

### Extending from your own module

- [Styling from your own module](docs/developer/extending/styling.md)
- [Scripting from your own module](docs/developer/extending/scripting.md)

## Documentation

- [User documentation](docs/user/index.md): what Nebula adds to the admin.
- [Developer documentation](docs/developer/index.md): install, engine, grids, forms, skins, extending, operations. Published with the Nebula docs site, built from the `docs/user` and `docs/developer` folders.
- [Architecture](src/module-nebula-component/docs/ARCHITECTURE.md)
- [Developer guide](src/module-nebula-component/docs/DEVELOPER_GUIDE.md)
- [Extension points](src/module-nebula-component/docs/EXTENSION_POINTS.md)
- Schema references: [Form](src/module-nebula-component/docs/schemas/FORM.md), [EAV form](src/module-nebula-component/docs/schemas/EAV_FORM.md), [Grid](src/module-nebula-component/docs/schemas/GRID.md)
- [Operations](src/module-nebula-component/docs/OPERATIONS.md)
- [Admin page layout and responsiveness](docs/developer/theming/admin-layout.md)
- [Content Security Policy](docs/developer/operations/csp.md)
- [Known limitations](docs/developer/operations/known-limitations.md)
- [Changelog](CHANGELOG.md)

## Development

Clone this repository and point a Magento install at it with Composer path repositories. Path repositories symlink the clone, so edits are live on the next request. Do not use them for a production release install.

```sh
git clone git@github.com:Nebula-Suite/admin.git ~/nebula-admin
cd /path/to/magento
composer config repositories.nebula-admin path ~/nebula-admin
composer config repositories.nebula-packages path "~/nebula-admin/src/*"
composer require nebula/admin:^1.5
```

Every package of the `nebula/admin` set declares version 1.5.0, so `^1.5` resolves from these paths without a tag. Add `nebula/module-ui-bridge` or `nebula/module-admin-skins` with `composer require` when you work on them. Then run the same `setup:upgrade`, compile, static deploy and cache clean steps as above.

The root `registration.php` is a development loader for the `nebula/admin` modules and the theme switcher. It deliberately leaves out the CRUD fixture and the two separately installed packages (UI Bridge, admin skins), so an environment built from it matches a `nebula/admin` install; `RegistrationParityTest` in `src/module-nebula` enforces the list.

Root tooling:

- `phpstan.neon.dist` (+ `phpstan-baseline.neon`, `phpstan-stubs/`), `phpcs.xml.dist`, `.php-cs-fixer.dist.php` and `phpunit.xml.dist` cover `src/`. The tools come from `dev-tools/`, a separate Composer project; the harness behind it lives in the private Nebula-Suite/nebula-dev-tools repository (`admin/`). CI copies it over `dev-tools/` at the commit named in `dev-tools/nebula-dev-tools.pin`; do the same locally with `cp -R <nebula-dev-tools>/admin/. dev-tools/`.
- The admin theme's TypeScript, Tailwind and Vitest workspace is `src/theme-adminhtml-nebula/web` (`npm ci`, `npm run build`, `npm test`, `npm run check:assets`).
- `tests/playwright` is the browser suite that runs against a real install.

Gates, test tiers and the definition of a finished screen are in [Development](docs/developer/operations/development.md). The release procedure and package inventory are in [RELEASE.md](RELEASE.md); see also the [migration from unpublished Qoliber/Siteation development builds](docs/developer/getting-started/namespace-migration.md).

## Package splits

`dev-tools/splits.json` lists every published prefix (`src/<dir>`), its Composer package and its mirror repository. On every push to `main` and on every tag, `.github/workflows/split.yml` calls the shared split workflow in Nebula-Suite/nebula-dev-tools, which runs `git subtree split --prefix src/<dir>` and fast-forwards the mirror's `main` (and pushes the tag to every mirror). It refuses to publish when a mirror's `main` is not an ancestor of the split, and when a package README does not link its source folder, `https://github.com/Nebula-Suite/admin/tree/main/src/<dir>`.

The mirrors are read-only: open issues and pull requests here. A package added under `src/` is not published until it has an entry in `dev-tools/splits.json` and its README carries the mirror notice. `src/module-nebula-crud-fixture` is never split.

## Third-party software

Nebula Admin ships the open-source software below. Each project keeps its own licence and copyright; thank you to their maintainers. Versions are the ones resolved in `package-lock.json` (npm) and the constraints in `composer.json` (Composer). Copyright lines and licence texts for the bundled code are in [THIRD_PARTY_NOTICES.md](THIRD_PARTY_NOTICES.md).

### Shipped in the admin theme bundles (`src/theme-adminhtml-nebula/web`)

| Project | Version | Licence | Used for | Ships in |
|---|---|---|---|---|
| [Alpine.js](https://alpinejs.dev) (`alpinejs`, `@alpinejs/collapse`) | 3.15.11 | MIT | Admin interactivity | `js/dist/nebula-core.js` |
| [Tailwind CSS](https://tailwindcss.com) (compiled output only) | 4.2.2 | MIT | Utility styles for the admin theme | `css/dist/app.css` |
| [Quill](https://quilljs.com) (with Parchment, quill-delta, fast-diff, eventemitter3, lodash-es, lodash.clonedeep, lodash.isequal) | 2.0.3 | BSD-3-Clause (fast-diff: Apache-2.0) | Rich text editor | `js/dist/nebula-quill.js`, `nebula-quill.css` |
| [CodeMirror 6](https://codemirror.net) (`@codemirror/*`, `@lezer/*`) | 6.0.2 | MIT | Code editors | `js/dist/nebula-email-code-editor.js`, `js/dist/nebula-email-editor.js` |
| [Chart.js](https://www.chartjs.org) (with `@kurkle/color`) | 4.5.1 | MIT | Dashboard charts | `js/dist/nebula-vendor-chart.js` |
| [SortableJS](https://sortablejs.github.io/Sortable/) | 1.15.7 | MIT | Drag and drop sorting | `js/dist/nebula-vendor-sortable.js` |
| [Font Awesome Free](https://fontawesome.com) | 7.3.1 | Icons CC-BY-4.0, fonts OFL-1.1, code MIT | Icons, used unmodified. Copyright 2026 Fonticons, Inc. Stylesheet with the default icon width `;width:var(--fa-width,1.25em)` removed, so Tailwind `w-*` classes win. `fa-fw` is therefore a no-op. | `css/fontawesome.min.css`, `fonts/fa-*` |

### Composer dependencies

| Project | Constraint | Licence | Module |
|---|---|---|---|
| [web-auth/webauthn-lib](https://github.com/web-auth/webauthn-framework) | ^5.3 | MIT | Passkey |
| [spomky-labs/otphp](https://github.com/Spomky-Labs/otphp) | ^11.2 | MIT | Passkey |
| [endroid/qr-code](https://github.com/endroid/qr-code) | ^6.0 | MIT | Passkey |
| [justinrainbow/json-schema](https://github.com/jsonrainbow/json-schema) | ^6.12 | MIT | Component |
| [symfony/process](https://symfony.com/doc/current/components/process.html) | ^6.4 \|\| ^7.0 \|\| ^8.0 | MIT | Component |
| [fylgja/props-builder](https://github.com/fylgja/php-props-builder) | ^2.3 | MIT | Skin |

## License

Nebula Admin is free and open source under the dual [OSL 3.0](https://opensource.org/license/osl-3-0) and [AFL 3.0](https://opensource.org/license/afl-3-0) licenses (see [LICENSE.md](LICENSE.md)). Composer's `license` field is `["OSL-3.0", "AFL-3.0"]`. Original Qoliber, Siteation and third-party copyright and attribution notices are retained.
