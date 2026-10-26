<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Guards the package-level registration loader (the root registration.php) against
 * drift. A clean `composer install` loads ONLY that file (through composer
 * autoload.files) and never scans the filesystem the way a symlinked app/code dev
 * box does. A module that exists on disk but is missing from the loader therefore
 * silently never registers in production — the exact "works here, breaks on a clean
 * install" failure this test exists to prevent (it caught Nebula_User).
 */
final class RegistrationParityTest extends TestCase
{
    /**
     * Modules that deliberately ship in the tree but NOT through the package loader.
     *
     * - NebulaCrudFixture: a disabled-by-default, test-only fixture produced by the CRUD
     *   generator so the integration round-trip has real generated classes to exercise.
     *   It must never ship.
     *
     * `NebulaPageBuilder` (since removed from the package, Siteation/Nebula-Admin#238) was on this
     * list until 2026-08-11, described as "quarantined until its
     * output-escaping review is finished". That review finished on 2026-08-04 and the module has
     * been registered ever since, so the entry was false for a week — and the suite stayed green
     * throughout, because a module that is BOTH registered and excluded still counts as covered.
     * {@see testNothingIsBothRegisteredAndExcluded}, added with this fix, is what makes the next
     * one of these fail instead of passing quietly.
     */
    private const INTENTIONALLY_UNREGISTERED = [
        'Nebula/CrudFixture',
    ];

    private function packageRoot(): string
    {
        return dirname(__DIR__, 5);
    }

    /**
     * Module directories that ship as Magento modules (have etc/module.xml), as `Vendor/Module`.
     *
     * Every vendor under `code/`, not just Nebula. The package absorbed the passkey and
     * theme-switcher modules on 2026-08-11 and they live under `code/Nebula/`; a glob
     * hardcoded to one vendor would have reported full parity while the two newest modules in
     * the package went unchecked.
     *
     * @return list<string>
     */
    private function shippedModuleDirs(): array
    {
        $dirs = [];
        foreach (glob($this->packageRoot() . '/code/*/*/etc/module.xml') ?: [] as $moduleXml) {
            $moduleDir = dirname($moduleXml, 2);
            $dirs[] = basename(dirname($moduleDir)) . '/' . basename($moduleDir);
        }
        sort($dirs);

        return $dirs;
    }

    /**
     * registration.php paths listed in the package loader, relative to the package root.
     *
     * @return list<string>
     */
    private function registeredPaths(): array
    {
        $contents = file_get_contents($this->packageRoot() . '/registration.php');
        $this->assertNotFalse($contents, 'package registration.php must be readable');
        preg_match_all("#'([^']+/registration\\.php)'#", $contents, $matches);

        return $matches[1];
    }

    /**
     * Module directory names registered by the package loader.
     *
     * @return list<string>
     */
    private function registeredModuleDirs(): array
    {
        $dirs = [];
        foreach ($this->registeredPaths() as $path) {
            if (preg_match('#^code/([^/]+)/([^/]+)/registration\.php$#', $path, $match)) {
                $dirs[] = $match[1] . '/' . $match[2];
            }
        }
        sort($dirs);

        return $dirs;
    }

    public function testEveryShippedModuleIsRegisteredOrExplicitlyExcluded(): void
    {
        $covered = array_merge($this->registeredModuleDirs(), self::INTENTIONALLY_UNREGISTERED);
        $missing = array_values(array_diff($this->shippedModuleDirs(), $covered));

        $this->assertSame(
            [],
            $missing,
            'These module directories have etc/module.xml but are not in the package '
            . 'registration.php loader (and are not on the intentional-exclusion list). A '
            . 'clean composer install will not register them. Add each to the root '
            . 'registration.php (or, if deliberate, to INTENTIONALLY_UNREGISTERED '
            . 'with a reason): ' . implode(', ', $missing)
        );
    }

    /**
     * The hole that let a stale exclusion sit here for a week.
     *
     * `testEveryShippedModuleIsRegisteredOrExplicitlyExcluded` unions the two lists, so a module
     * on both satisfies it. That is how the since-removed `NebulaPageBuilder` stayed on the list, wearing
     * a comment saying it was quarantined, for seven days after it shipped registered. The two
     * lists are meant to partition the modules, not overlap, and nothing said so until now.
     */
    public function testNothingIsBothRegisteredAndExcluded(): void
    {
        $both = array_values(
            array_intersect($this->registeredModuleDirs(), self::INTENTIONALLY_UNREGISTERED)
        );

        $this->assertSame(
            [],
            $both,
            'These modules are in registration.php AND on INTENTIONALLY_UNREGISTERED, so one of '
            . 'the two is wrong. Usually it is the exclusion: the module started shipping and '
            . 'nobody removed the entry, which leaves a comment asserting something false about '
            . 'a live module. ' . implode(', ', $both)
        );
    }

    public function testNoStaleRegistrationEntries(): void
    {
        foreach ($this->registeredPaths() as $path) {
            $this->assertFileExists(
                $this->packageRoot() . '/' . $path,
                "registration.php lists '$path' but it does not exist on disk; a stale entry "
                . 'fatals `composer install` at autoload time.'
            );
        }
    }

    public function testIntentionalExclusionsStillExistOnDisk(): void
    {
        // If an excluded module is deleted or renamed, drop it from the exclusion list
        // rather than leaving a stale name that hides a future real gap.
        foreach (self::INTENTIONALLY_UNREGISTERED as $module) {
            $this->assertDirectoryExists(
                $this->packageRoot() . '/code/' . $module,
                "Intentionally-unregistered module '$module' no longer exists; remove it from "
                . 'INTENTIONALLY_UNREGISTERED.'
            );
        }
    }
}
