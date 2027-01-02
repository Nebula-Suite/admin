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
        $qoliber = dirname(__DIR__, 3); // .../src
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

    public function testEveryAclNamedInADefinitionExists(): void
    {
        $src = dirname(__DIR__, 3);
        // The directory holding the Magento (or Mage-OS) modules, beside the framework.
        $magento = dirname((string) (new \ReflectionClass(\Magento\Framework\App\State::class))->getFileName(), 3);

        $declared = [];
        foreach (array_merge(glob($src . '/*/etc/acl.xml') ?: [], glob($magento . '/*/etc/acl.xml') ?: []) as $file) {
            foreach (simplexml_load_file($file)->xpath('//resource[@id]') as $resource) {
                $declared[(string) $resource['id']] = true;
            }
        }
        $this->assertArrayHasKey('Magento_Backend::admin', $declared, 'No Magento acl.xml was read.');

        $offenders = [];
        foreach (glob($src . '/*/view/adminhtml/{grid,form}/*.json', GLOB_BRACE) ?: [] as $file) {
            $definition = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
            array_walk_recursive($definition, static function ($value, $key) use ($declared, $file, $src, &$offenders) {
                if ($key === 'acl' && $value !== '' && !isset($declared[$value])) {
                    $offenders[] = substr($file, strlen($src) + 1) . ': ' . $value;
                }
            });
        }

        $this->assertSame([], $offenders, 'No role can be given these rights, no acl.xml declares them.');
    }
}
