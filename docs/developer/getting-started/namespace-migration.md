---
title: "Migrate unpublished development builds"
description: "How to move an unpublished development build to the Nebula 1.0.0 module and package names."
template: task
edition: free
related:
  - /admin/developer/getting-started/upgrade-and-opt-out/
  - /admin/developer/getting-started/release-notes/
  - /changelog/
---

Nebula 1.0.0 uses `Nebula_Core`, `Nebula_Form`, `Nebula_Grid`, `Nebula_ThemeSwitcher`, `Nebula_Passkey`, and the corresponding `nebula/*` Composer packages. The theme is `Nebula/backend`. Existing development package names conflict with their replacements; install one namespace at a time.

## Before you start

* This is for unpublished development installations only. Public clients should use a clean installation of 1.0.0 unless their own migration has been rehearsed against a database copy.
* Back up the database, Composer files, `app/etc/config.php`, and generated and static artifacts.
* Stop writes while migrating.

## Migrate

1. Run the helper as a dry run, then with `--apply`. It changes nothing unless `--apply` is passed. Run it before `setup:upgrade`.

   ```sh
   php package-source/Nebula-Admin/dev-tools/migrate-namespace.php --root=/path/to/magento
   php package-source/Nebula-Admin/dev-tools/migrate-namespace.php --root=/path/to/magento --apply
   ```

2. Update the root Composer requirements and `app/etc/config.php` using `dev-tools/namespace-migration.json` and the package inventory in `RELEASE.md`. Remove the old requirements when adding the new ones; `replace` is deliberately not used to pretend the new modules implement the old PHP API. For local source repositories, use the new paths and set `options.versions` to `1.0.0`; published installations get versions from Git tags.
3. Install the renamed dependencies, rebuild Magento's generated code, caches and static assets, then follow the deployment commands in the repository README.
4. Run the migration helper again without `--apply`. A migrated installation reports zero changes.

## What the helper does

The helper atomically renames existing `qoliber_multiblog_*` tables to `nebula_multiblog_*`, and the three landing page tables (`qoliber_nebula_landing_page`, `_store` and `_hub`) to their `nebula_landing_page` names, preserving their rows. Run it before `setup:upgrade`. If an upgrade ran first, it created the new tables empty and then stopped with a message naming this command: `Nebula_Core` refuses every `setup:upgrade` while a table in the map still holds rows under its old name. Run the helper then; it drops a new table that is empty while the old one holds rows, renames, and the next `setup:upgrade` succeeds. It still refuses when both tables hold rows. On a shop with Nebula Pro landing page rules, index rows or triggers, the wrong order shows a different symptom: `setup:upgrade` dies in the schema step with MySQL error 1452 ("Cannot add or update a child row") before the check above runs. The repair is the same: run the helper, then `setup:upgrade`. The next `setup:upgrade` also drops the old `QOLIBER_*` index and foreign key names the renamed tables carry, because the module's schema whitelist lists them. It updates known module IDs, theme codes, ACL resources, configuration paths, bookmark namespaces and stored class/template references. It refuses a table collision and rolls the table renames back if the transactional record updates fail. It does not delete tables or files. Existing setup patches advertise their previous class names through `getAliases()`, preventing them from replaying solely because their namespace changed.

## What it leaves to you

Custom modules, serialized application settings and integrations outside these repositories need their own review. The helper refuses to rewrite matching PHP-serialized settings because changing namespace lengths without rebuilding the serialization would corrupt them. It never changes external Pro/Hyvä/SEO/layout-reset package identifiers.
