<?php

declare(strict_types=1);

/**
 * Package-level registration loader. Lists only modules that exist in this
 * repository after the consolidation. Update this list whenever a module is
 * added or removed — composer install loads this file at autoload time, so
 * a stale entry here fatals the install.
 */
$moduleRegistrations = [
    'src/module-nebula/registration.php',
    'src/module-nebula-component/registration.php',
    'src/module-nebula-form/registration.php',
    'src/nebula-module-upgrade/registration.php',
    // NebulaCms + NebulaCmsFrontend moved to the paid package nebula/module-cms (Nebula Pro).
    'src/module-nebula-grid/registration.php',
    'src/module-nebula-currency/registration.php',
    'src/module-nebula-menu/registration.php',
    'src/module-nebula-directive/registration.php',
    'src/module-nebula-media/registration.php',
    'src/module-nebula-merchandiser/registration.php',
    'src/module-nebula-landing-page/registration.php',
    'src/module-nebula-product-label/registration.php',
    'src/module-nebula-quill/registration.php',
    'src/module-nebula-reports/registration.php',
    'src/module-nebula-roles/registration.php',
    'src/module-nebula-skin/registration.php',
    'src/module-nebula-store/registration.php',
    'src/module-nebula-system/registration.php',
    'src/module-nebula-theme/registration.php',
    'src/module-nebula-ui-removal/registration.php',
    'src/module-nebula-ui-transformer/registration.php',
    'src/module-nebula-user/registration.php',
    'src/module-nebula-crud-generator/registration.php',
    'src/module-nebula-email-template-editor/registration.php',

    // Authentication and theme switching share the Nebula namespace.
    'src/module-nebula-passkey/registration.php',
    'src/magento2-nebula-theme-switcher/registration.php',
    'src/theme-adminhtml-nebula/registration.php',
];

foreach ($moduleRegistrations as $file) {
    require_once __DIR__ . '/' . $file;
}
