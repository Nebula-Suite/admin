<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Test\Unit;

use PHPUnit\Framework\TestCase;

/**
 * The label module installs in an admin only tree, which has no nebula/magento2-storefront-core.
 * Everything that touches the storefront card goes through nebula/module-product-label-storefront
 * (developed in Nebula-Suite/frontend), so no class or DI wiring here may name StorefrontCore.
 *
 * Moved from that package's BridgeTest, which scanned this module as its sibling while both lived
 * in nebula-admin's code/Nebula/. It reads files rather than loading classes, for the same reason:
 * loading a class that implements a storefront-core interface would fatal here.
 */
class NoStorefrontCoreDependencyTest extends TestCase
{
    private const MODULE = __DIR__ . '/../..';

    public function testNoClassOfTheLabelModuleNamesStorefrontCore(): void
    {
        // Resolved, and matched relative to the module: an unresolved `Test/Unit/../..` puts
        // `/Test/` into every path, which skipped every file in the BridgeTest original.
        $module = (string) realpath(self::MODULE);
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($module, \FilesystemIterator::SKIP_DOTS)
        );
        $offenders = [];
        $scanned = 0;
        foreach ($files as $file) {
            $relative = substr($file->getPathname(), strlen($module));
            if ($file->getExtension() !== 'php' || str_starts_with($relative, '/Test/')) {
                continue;
            }
            $scanned++;
            if (str_contains((string) file_get_contents($file->getPathname()), 'Nebula\\StorefrontCore')) {
                $offenders[] = ltrim($relative, '/');
            }
        }
        self::assertGreaterThan(10, $scanned, 'The sweep found almost no classes; the path is wrong.');
        $di = (string) file_get_contents(self::MODULE . '/etc/di.xml');

        self::assertSame([], $offenders);
        self::assertStringNotContainsString('Nebula\StorefrontCore', $di);
    }
}
