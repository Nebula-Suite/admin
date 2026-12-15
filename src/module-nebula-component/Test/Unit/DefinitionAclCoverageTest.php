<?php

declare(strict_types=1);

namespace Nebula\Component\Test\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Build-time guard for the default-deny ACL model (review F1): every SHIPPED
 * standalone grid/form definition (one with its own `dataSource`) must declare a
 * non-empty `acl`. DefinitionAccessControl now denies access outright when the
 * acl is missing, so an undeclared acl is a screen that 403s in production — this
 * test catches it before ship. Merge-partials / overrides (no `dataSource`)
 * inherit their acl from the base definition they merge into and are skipped.
 */
final class DefinitionAclCoverageTest extends TestCase
{
    public function testEveryStandaloneGridOrFormDefinitionDeclaresAnAcl(): void
    {
        $qoliber = dirname(__DIR__, 3); // .../code/Nebula
        $offenders = [];

        foreach (glob($qoliber . '/*/view/adminhtml/{grid,form}/*.json', GLOB_BRACE) ?: [] as $file) {
            $definition = json_decode((string) file_get_contents($file), true);
            if (!is_array($definition) || !array_key_exists('dataSource', $definition)) {
                // A merge-partial / override with no data source of its own inherits
                // the acl from the base definition it merges into.
                continue;
            }

            $acl = $definition['acl'] ?? '';
            if (!is_string($acl) || $acl === '') {
                $offenders[] = substr($file, strlen($qoliber) + 1);
            }
        }

        $this->assertSame(
            [],
            $offenders,
            'Standalone grid/form definitions must declare a non-empty "acl" — '
            . 'DefinitionAccessControl denies access by default when it is missing: '
            . implode(', ', $offenders)
        );
    }
}
