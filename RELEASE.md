# Nebula 1.5.0 release

This release continues the line under the `nebula/*` Composer vendor. Every runtime package carries the OSL 3.0 and AFL 3.0 licences and a changelog. Releases are versioned by immutable Git tags on this repository. Every manifest declares `version` 1.5.0 (the release gate requires all or none, and checks it against the tag). Composer reads the tag. Development path repositories must explicitly map package versions through `options.versions`; changing minimum stability alone cannot satisfy `^1.0`. The release gate validates the intended tag against `extra.nebula-release` and any explicit version. `extra.nebula-release` provides the development footer fallback.

## Package inventory

| Composer package | Magento component | Source directory |
| --- | --- | --- |
| `nebula/module-core` | `Nebula_Core` | `src/module-nebula` |
| `nebula/module-component` | `Nebula_Component` | `src/module-nebula-component` |
| `nebula/module-crud-generator` | `Nebula_CrudGenerator` | `src/module-nebula-crud-generator` |
| `nebula/module-currency` | `Nebula_Currency` | `src/module-nebula-currency` |
| `nebula/module-directive` | `Nebula_Directive` | `src/module-nebula-directive` |
| `nebula/module-email-template-editor` | `Nebula_EmailTemplateEditor` | `src/module-nebula-email-template-editor` |
| `nebula/module-form` | `Nebula_Form` | `src/module-nebula-form` |
| `nebula/module-grid` | `Nebula_Grid` | `src/module-nebula-grid` |
| `nebula/module-landing-page` | `Nebula_LandingPage` | `src/module-nebula-landing-page` |
| `nebula/module-media` | `Nebula_Media` | `src/module-nebula-media` |
| `nebula/module-menu` | `Nebula_Menu` | `src/module-nebula-menu` |
| `nebula/module-merchandiser` | `Nebula_Merchandiser` | `src/module-nebula-merchandiser` |
| `nebula/module-upgrade` | `Nebula_Upgrade` | `src/nebula-module-upgrade` |
| `nebula/module-product-label` | `Nebula_ProductLabel` | `src/module-nebula-product-label` |
| `nebula/module-quill` | `Nebula_Quill` | `src/module-nebula-quill` |
| `nebula/module-reports` | `Nebula_Reports` | `src/module-nebula-reports` |
| `nebula/module-roles` | `Nebula_Roles` | `src/module-nebula-roles` |
| `nebula/module-skin` | `Nebula_Skin` | `src/module-nebula-skin` |
| `nebula/module-store` | `Nebula_Store` | `src/module-nebula-store` |
| `nebula/module-system` | `Nebula_System` | `src/module-nebula-system` |
| `nebula/module-theme` | `Nebula_Theme` | `src/module-nebula-theme` |
| `nebula/module-ui-removal` | `Nebula_UiRemoval` | `src/module-nebula-ui-removal` |
| `nebula/module-ui-transformer` | `Nebula_UiTransformer` | `src/module-nebula-ui-transformer` |
| `nebula/module-user` | `Nebula_User` | `src/module-nebula-user` |
| `nebula/module-theme-switcher` | `Nebula_ThemeSwitcher` | `src/magento2-nebula-theme-switcher` |
| `nebula/module-passkey` | `Nebula_Passkey` | `src/module-nebula-passkey` |
| `nebula/theme-adminhtml-backend` | `Nebula/backend` | `src/theme-adminhtml-nebula` |
| `nebula/admin` | `metapackage` | `.` |

## Verify and build

Use Node 22.12 or newer. Install the locked Node dependencies in `src/theme-adminhtml-nebula/web`
with `npm ci`, then run `npm run build` and `npm run check:assets` there before
building distributions. Commit the generated CSS and JavaScript along with
their sources. A template or PHP renderer change can require a CSS rebuild even
when no CSS source changed. CI and the distribution builder both reject stale
assets; the builder requires the Node dependencies installed above.

```sh
python3 dev-tools/check-release.py
python3 dev-tools/build-release.py --output /absolute/path/to/release-artifacts
```

The builder creates ZIP distributions, SHA-256 checksums, and a local Composer repository JSON. It includes compiled theme assets and per-package license/release documents and excludes test fixtures, dependency directories and development tools. It does not tag, push or publish. File URLs in the generated repository are for local installation testing; distribute archives through authenticated HTTPS for a private Composer repository.

Run `composer validate --strict --no-check-lock` for every manifest. Run this repository's PHPUnit 12.5 suite using its `phpunit.xml.dist` and a real Magento installation (`NEBULA_MAGENTO_ROOT`). For Nebula Admin, also run frontend typechecking, Vitest, the asset build, Magento setup/DI compilation, `nebula:lint`, `nebula:compile`, and admin smoke tests.

## Optional packages

`nebula/admin` does not require `nebula/module-ui-bridge` (`src/module-nebula-ui-bridge`) or `nebula/module-admin-skins` (`src/nebula-admin-skins`). Both were standalone repositories until the consolidation; they now live in this repository, are split to their existing mirrors (Nebula-Suite/module-nebula-ui-bridge, Nebula-Suite/nebula-admin-skins) and stay optional, separately installed packages. They are not in the inventory above and do not share its version line yet: `nebula/module-ui-bridge` declares `version` 1.0.1 and `nebula/module-admin-skins` declares none, while a tag on this repository is pushed to every mirror in `dev-tools/splits.json`. Decide their version line before the next tag. Multiblog and the CRUD fixture (`src/module-nebula-crud-fixture`, never split) are excluded.

`nebula/module-product-label-storefront` (`Nebula_ProductLabelStorefront`) is released from the Nebula-Suite/frontend repository, where it lives at `src/module-nebula-product-label-storefront`. It needs `nebula/magento2-storefront-core` and is not part of `nebula/admin`.

## Publishing

Public installs use this repository with Composer path repositories (see the README). Per-module packages are not published to any public index.

1. Review and merge the release branch after the package and application checks pass.
2. Tag this repository `1.5.0` only after the release files and compiled assets are present. Keep existing release tags immutable.
3. Run a fresh installation from the tag with stable dependency constraints, then setup upgrade, DI compilation and static deployment.

Tagging and registry publication are separate steps.

## Compatibility boundaries

The old development packages conflict with their renamed counterparts. Upgrade existing unpublished installations using the Nebula Admin namespace migration procedure before `setup:upgrade`; a rename is not a supported side-by-side installation. Optional external Pro, Hyvä Commerce, SEO, layout-reset and shared development-tool packages remain under their actual existing namespaces because their source is not in these repositories. Their integrations must be migrated when those external packages are renamed.

Original author identities and copyright notices remain intact. Only Nebula-owned packages are rebranded. The Magento development project at the Multiblog repository root is a development harness and is not a release package.

Composer licensing metadata follows the [Composer schema](https://getcomposer.org/doc/04-schema.md#license); every package manifest declares its own `version`, and a release run checks each one against the tag it is cutting. A path repository can offer a version-less manifest only as `dev-main`, which no `^1.0` constraint accepts, so the declaration is what lets the set resolve before a tag exists. Packages declare `["OSL-3.0", "AFL-3.0"]`, both SPDX identifiers.

## Application acceptance before tagging

Run `php bin/magento nebula:deploy:compile` after setup upgrade. This executes DI compilation, raw JSON validation and full manifest compilation in separate processes, and stops on failure. Core `setup:di:compile` alone does not compile Nebula definitions. `nebula:compile --only=type:id` validates one definition without changing the deployed manifest.

Run `NEBULA_MAGENTO_ROOT=/path/to/magento php dev-tools/verify-runtime.php` against the installed release candidate. It checks the actual DI plugin wiring in developer/default/production modes, role and store changes with warm caches, and denied embedded grid/form rendering without provider calls. It uses process-local fixtures and retains its temporary manifest; it does not save store configuration, users or merchant data.

See [release candidate verification](docs/RELEASE-CANDIDATE-VERIFICATION.md) for the measured results and remaining external publication checks.
