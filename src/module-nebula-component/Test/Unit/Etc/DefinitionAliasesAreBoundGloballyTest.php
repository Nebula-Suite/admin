<?php

declare(strict_types=1);

namespace Nebula\Component\Test\Unit\Etc;

use PHPUnit\Framework\TestCase;

/**
 * Every `optionsSource` / `filterOptionsSource` a definition in this package names is bound in a
 * global `etc/di.xml` — in the registry that definition actually reads.
 *
 * `nebula:lint:options` asks this better: it resolves each alias through a booted object manager,
 * so it also catches an `optionsMethod` the class has not got. It needs a Magento install, which
 * CI has not got, so on a pull request nothing asks it at all — and three grids shipped
 * `filterOptionsSource: "nebula.store.view"` against a filter registry that never bound it, while
 * the option registry did. Reviews, Pending Reviews and Terms & Conditions fataled on `main` for a
 * day. This is the half of that check a bare checkout can run.
 *
 * Which registry a position reads is not what the key name suggests everywhere. A form field's
 * `optionsSource` resolves through the option registry, a grid column filter's
 * `filterOptionsSource` through the filter one, and a mass action's `additional` select through the
 * FILTER registry as well, because `MassActionLoader` resolves it with the same `toLabelMap()` call
 * a column filter uses. `magento.review.status` is bound in both registries, which is why the only
 * definition that used the case before 2026-09-19 never showed the difference.
 *
 * Where the bindings may be declared is a separate rule, pinned by
 * {@see RegistriesAreDeclaredGloballyTest}.
 */
class DefinitionAliasesAreBoundGloballyTest extends TestCase
{
    private const REGISTRY = [
        'optionsSource' => 'Nebula\Component\Model\Registry\OptionSourceRegistry',
        'filterOptionsSource' => 'Nebula\Component\Model\Registry\FilterOptionSourceRegistry',
    ];

    public function testEveryAliasADefinitionNamesIsBoundGlobally(): void
    {
        $bindings = $this->globalBindings();
        $used = $this->aliasesUsedInDefinitions();

        self::assertNotEmpty($used['optionsSource'], 'No definitions were scanned — the glob is wrong.');

        foreach (self::REGISTRY as $key => $registry) {
            foreach ($used[$key] as $alias => $files) {
                self::assertArrayHasKey(
                    $alias,
                    $bindings[$registry],
                    sprintf(
                        '%s="%s" is used by %s but bound in no global etc/di.xml. '
                        . 'An alias bound in the other registry does not count: a form reads one, '
                        . 'a grid column filter reads the other.',
                        $key,
                        $alias,
                        implode(', ', $files)
                    )
                );
            }
        }
    }

    /**
     * @return array<string, array<string, true>> registry class => alias => true
     */
    private function globalBindings(): array
    {
        $bindings = array_fill_keys(array_values(self::REGISTRY), []);

        foreach (glob(dirname(__DIR__, 4) . '/*/etc/di.xml') ?: [] as $file) {
            $xml = simplexml_load_file($file);
            if ($xml === false) {
                continue;
            }

            foreach ($xml->type as $type) {
                $name = (string) $type['name'];
                if (!isset($bindings[$name])) {
                    continue;
                }

                foreach ($type->arguments->argument ?? [] as $argument) {
                    if ((string) $argument['name'] !== 'bindings') {
                        continue;
                    }

                    foreach ($argument->item as $item) {
                        $bindings[$name][(string) $item['name']] = true;
                    }
                }
            }
        }

        return $bindings;
    }

    /**
     * Definitions nest fieldsets, tabs and columns arbitrarily deep, so the tree is walked rather
     * than grepped: WHERE an `optionsSource` sits decides which registry resolves it, and a flat
     * regex cannot tell a form field from a mass action's `additional` select.
     *
     * @return array<string, array<string, list<string>>> source key => alias => definition files
     */
    private function aliasesUsedInDefinitions(): array
    {
        $used = array_fill_keys(array_keys(self::REGISTRY), []);

        foreach (glob(dirname(__DIR__, 4) . '/*/view/adminhtml/*/*.json') ?: [] as $file) {
            $definition = json_decode((string) file_get_contents($file), true);
            if (!is_array($definition)) {
                continue;
            }

            $label = basename(dirname($file, 4)) . '/' . basename($file);
            $this->collectAliases($definition, false, $label, $used);
        }

        return array_map(
            static fn (array $aliases): array => array_map('array_unique', $aliases),
            $used
        );
    }

    /**
     * @param array<mixed> $node
     * @param array<string, array<string, list<string>>> $used
     */
    private function collectAliases(array $node, bool $insideMassActions, string $label, array &$used): void
    {
        foreach ($node as $key => $value) {
            if (!is_array($value)) {
                continue;
            }

            $inMassActions = $insideMassActions || $key === 'massActions';

            if (isset($value['filterOptionsSource']) && is_string($value['filterOptionsSource'])) {
                $used['filterOptionsSource'][$value['filterOptionsSource']][] = $label;
            }

            if (isset($value['optionsSource']) && is_string($value['optionsSource'])) {
                // A mass action's additional select is resolved by MassActionLoader through
                // toLabelMap(), which reads the FILTER registry — the same call a column filter
                // makes. The key name says otherwise and the runtime does not care.
                $slot = $inMassActions ? 'filterOptionsSource' : 'optionsSource';
                $used[$slot][$value['optionsSource']][] = $label;
            }

            $this->collectAliases($value, $inMassActions, $label, $used);
        }
    }
}
