<?php

declare(strict_types=1);

namespace Nebula\Component\Test\Unit\Console\Command;

use Magento\Framework\App\AreaList;
use Magento\Framework\App\State;
use Magento\Framework\Filesystem\Driver\File as FileDriver;
use Magento\Framework\Module\Dir\Reader as DirReader;
use Magento\Framework\Module\ModuleListInterface;
use Magento\Framework\ObjectManagerInterface;
use PHPUnit\Framework\TestCase;
use Nebula\Component\Api\V1\FilterOptionSourceRegistryInterface;
use Nebula\Component\Api\V1\OptionSourceRegistryInterface;
use Nebula\Component\Console\Command\LintOptionSourcesCommand;

/**
 * The two halves this command is made of, tested without a Magento bootstrap:
 * finding option sources anywhere in a definition, and deciding whether one can
 * answer. The area-loading in between needs a real application and is exercised
 * by running the command.
 */
class LintOptionSourcesCommandTest extends TestCase
{
    private function command(): LintOptionSourcesCommand
    {
        return new LintOptionSourcesCommand(
            $this->createStub(DirReader::class),
            $this->createStub(FileDriver::class),
            $this->createStub(ModuleListInterface::class),
            $this->createStub(ObjectManagerInterface::class),
            $this->createStub(AreaList::class),
            $this->createStub(State::class)
        );
    }

    /**
     * @param array<string, mixed> $definition
     * @return array<int, array<string, mixed>>
     */
    private function walk(array $definition): array
    {
        $usages = [];
        $method = new \ReflectionMethod(LintOptionSourcesCommand::class, 'walk');
        $method->invokeArgs($this->command(), [$definition, 'x.json', '', &$usages]);

        return $usages;
    }

    /**
     * @param array<string, mixed> $usage
     * @return array<string, mixed>|null
     */
    private function check(
        array $usage,
        ?object $source,
        bool $registered = true,
        bool $inFilterRegistry = false
    ): ?array {
        $command = $this->command();

        $registry = $this->createStub(OptionSourceRegistryInterface::class);
        $registry->method('has')->willReturn($registered && !$inFilterRegistry);
        if ($source !== null) {
            $registry->method('get')->willReturn($source);
        }

        $filterRegistry = $this->createStub(FilterOptionSourceRegistryInterface::class);
        $filterRegistry->method('has')->willReturn($registered && $inFilterRegistry);
        if ($source !== null) {
            $filterRegistry->method('get')->willReturn($source);
        }

        foreach (['optionSourceRegistry' => $registry, 'filterOptionSourceRegistry' => $filterRegistry] as $prop => $value) {
            $ref = new \ReflectionProperty(LintOptionSourcesCommand::class, $prop);
            $ref->setValue($command, $value);
        }

        $method = new \ReflectionMethod(LintOptionSourcesCommand::class, 'check');

        return $method->invoke($command, $usage);
    }

    /**
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    private function usage(array $extra = []): array
    {
        return $extra + [
            'file' => 'x.json',
            'field' => 'fieldsets/general/fields/store_id',
            'kind' => 'optionsSource',
            'alias' => 'some.alias',
            'method' => null,
            'hasSource' => true,
        ];
    }

    /**
     * The registry a position reads is not the one its key name suggests everywhere: a mass
     * action's `additional` select is resolved by MassActionLoader through `toLabelMap()`, which
     * reads the FILTER registry. Accepting either registry, as this check used to, cannot see an
     * alias bound in the wrong one — the failure mode is a select that renders empty in silence,
     * and it is what #291's filter half was.
     */
    public function testAMassActionAdditionalSelectIsHeldToTheFilterRegistry(): void
    {
        $source = new class {
            public function toOptionArray(): array
            {
                return [];
            }
        };

        $usage = $this->usage([
            'field' => 'settings/massActions/1/additional/0',
            'alias' => 'magento.customer.group.source',
        ]);

        $this->assertNull($this->check($usage, $source, true, true), 'bound in the filter registry');

        $problem = $this->check($usage, $source, true, false);
        $this->assertNotNull($problem, 'bound in the option registry only');
        $this->assertStringContainsString('registered in the option source registry', (string) $problem['why']);
    }

    /** A form field is the other way round, and the same leniency hid it. */
    public function testAFormFieldIsHeldToTheOptionRegistry(): void
    {
        $source = new class {
            public function toOptionArray(): array
            {
                return [];
            }
        };

        $usage = $this->usage(['field' => 'fieldsets/general/fields/store_id']);

        $this->assertNull($this->check($usage, $source, true, false));

        $problem = $this->check($usage, $source, true, true);
        $this->assertNotNull($problem);
        $this->assertStringContainsString('registered in the filter option source registry', (string) $problem['why']);
    }

    public function testFindsSourcesNestedAnywhere(): void
    {
        $usages = $this->walk([
            'fieldsets' => [
                'general' => [
                    'fields' => [
                        'store_id' => ['optionsSource' => 'magento.store.system', 'optionsMethod' => 'x'],
                    ],
                ],
            ],
            'columns' => [
                'status' => ['filterOptionsSource' => 'magento.review.status'],
            ],
        ]);

        $this->assertCount(2, $usages);
        $this->assertSame('fieldsets/general/fields/store_id', $usages[0]['field']);
        $this->assertSame('magento.store.system', $usages[0]['alias']);
        $this->assertSame('x', $usages[0]['method']);
        $this->assertSame('columns/status', $usages[1]['field']);
        $this->assertNull($usages[1]['method']);
    }

    public function testADefinitionWithNoOptionSourcesYieldsNothing(): void
    {
        $this->assertSame([], $this->walk([
            'fieldsets' => ['general' => ['fields' => ['name' => ['type' => 'text']]]],
        ]));
    }

    public function testAResolvableAliasWithAnExistingMethodIsFine(): void
    {
        $source = new class {
            public function toOptionArray(): array
            {
                return [];
            }
        };

        $this->assertNull($this->check($this->usage(), $source));
    }

    /**
     * The historical defect: `getGroupValuesForForm` has never existed on
     * `System\Store`, and the resolver swallows the error into an empty list.
     */
    public function testAMethodTheSourceDoesNotHaveIsReported(): void
    {
        $source = new class {
            public function toOptionArray(): array
            {
                return [];
            }
        };

        $problem = $this->check($this->usage(['method' => 'getGroupValuesForForm']), $source);

        $this->assertNotNull($problem);
        $this->assertStringContainsString('getGroupValuesForForm', (string) $problem['why']);
    }

    public function testAnUnregisteredAliasIsReported(): void
    {
        $problem = $this->check($this->usage(), null, registered: false);

        $this->assertNotNull($problem);
        $this->assertStringContainsString('not registered', (string) $problem['why']);
    }

    /**
     * A method named with no source is not a broken source; it is a line the
     * resolver never reads. Silent, and the author clearly meant something.
     */
    public function testAMethodWithoutASourceIsReported(): void
    {
        $problem = $this->check($this->usage(['hasSource' => false, 'alias' => '', 'method' => 'toOptionArray']), null);

        $this->assertNotNull($problem);
        $this->assertStringContainsString('no source', (string) $problem['why']);
    }

    /**
     * Emptiness is a fact about data and request context, not the definition:
     * `magento.bulk.description` is a DISTINCT over the current admin's own
     * rows, so it is correctly empty on CLI and correctly full in the browser.
     * A check that failed on it would be wrong the first time it fired.
     */
    public function testAnEmptyResultIsNotAProblem(): void
    {
        $source = new class {
            public function toOptionArray(): array
            {
                return [];
            }
        };

        $this->assertNull($this->check($this->usage(), $source));
    }
}
