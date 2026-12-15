<?php

declare(strict_types=1);

/**
 * Finds the Magento root and returns its bootstrap path.
 *
 * The fixtures used to `require __DIR__ . '/../../../app/bootstrap.php'`, which
 * counts levels and therefore assumes the package is a direct child of the
 * Magento root. It is not when the package is developed as a Composer *path*
 * repository — it then lives at something like
 * `<root>/package-source/<vendor>/Nebula-Admin`, three levels deeper, and the
 * require fatals before the script does anything.
 *
 * This is the same defect `dev-tools/bootstrap.php` was written to fix for
 * phpstan and phpunit, and it had the same consequence here: it is why the
 * Playwright fixtures could not run in this checkout at all. Walk up looking for
 * a directory that *is* a Magento root instead of counting.
 *
 * `app/etc/env.php` rather than `app/bootstrap.php` as the marker, because a
 * package can carry an `app/` of its own but never a configured install.
 */

return (static function (): string {
    $directory = __DIR__;

    while ($directory !== dirname($directory)) {
        if (is_file($directory . '/app/etc/env.php') && is_file($directory . '/app/bootstrap.php')) {
            return $directory . '/app/bootstrap.php';
        }
        $directory = dirname($directory);
    }

    fwrite(
        STDERR,
        "Could not find a Magento root above " . __DIR__ . ".\n"
        . "These fixtures must run inside an installed Magento (they need app/etc/env.php).\n"
    );
    exit(1);
})();
