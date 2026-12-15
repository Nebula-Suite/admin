# Nebula CRUD Generator: Integration Tests

These tests prove that code produced by `nebula:crud:generate` actually loads,
wires, and persists at runtime inside a real Magento application, not just that
it is syntactically valid (that is the job of the unit + golden-master suites).

## What they cover

- **`BootSmokeTest`**. The Magento integration framework boots in this
  environment and its ObjectManager resolves a core service.
- **`GeneratedCrudRoundTripTest`**, instantiates the GENERATED
  `Nebula\CrudFixture\Model\CmsBlockRepository` (and its
  Model/ResourceModel/Collection) through the real ObjectManager, so constructor
  autowiring must resolve, then drives a full
  `save` → `getById` → `getList` → `deleteById` round-trip against the real DB,
  wrapped in `@magentoDbIsolation` so the database rolls back cleanly.

## The fixture module

`src/module-nebula-crud-fixture` (`code/Nebula/CrudFixture` in nebula-admin) is NOT a product module. It was produced by
running the generator against an existing table:

```
bin/magento nebula:crud:generate cms_block --module=Nebula_CrudFixture --force
```

It is committed so the round-trip test has real generated classes to exercise
(and it doubles as a worked example of generator output). It is a code-only,
disabled-by-default module; it defines no schema of its own and operates on the
core `cms_block` table.

## Running them

The app root here was installed with `composer install --no-dev`, so the Magento
test framework and PHPUnit are not present by default. One-time setup in the
**app root** (`../../../../..` from this dir):

1. Install PHPUnit as a dev dependency (mage-os 2.2.1's integration framework
   targets the PHPUnit 10.4 schema):

   ```
   composer require --dev "phpunit/phpunit:^10.5"
   ```

2. Create the integration configs (copy the `.dist` files and adjust):
   - `dev/tests/integration/etc/install-config-mysql.php`: point at the
     `magento_integration_tests` DB and the running search engine. Reading the
     credentials from the app's own `app/etc/env.php` avoids hardcoding secrets.
   - `dev/tests/integration/etc/config-global.php`: copy of the `.dist`.
   - `dev/tests/integration/phpunit.xml`: copy of the `.dist`, then:
     - remove the `Qameta\Allure\PHPUnit\AllureExtension` bootstrap (avoids an
       extra dev dependency); keep `Magento\TestFramework\Event\Subscribers`;
     - set `TESTS_CLEANUP` to `disabled` to reuse the already-installed test DB
       (much faster than reinstalling on every run);
     - scope the testsuite to this module only:
       `../../../app/code/Nebula/CrudGenerator/Test/Integration`. The
       default `app/code/*/*/Test/Integration` glob pulls in third-party module
       integration tests (for example `creatuity/magento2-interceptors`) whose
       PHPUnit-9-era `setUp()` signatures fatal under PHPUnit 10.

3. Run from the app root:

   ```
   php vendor/bin/phpunit -c dev/tests/integration/phpunit.xml
   ```

The `magento_integration_tests` database must already be installed (the
framework reuses it when `TESTS_CLEANUP` is `disabled`). A fresh install needs a
reachable MySQL/MariaDB plus the search engine configured in the install config.
