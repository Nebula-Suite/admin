<?php

declare(strict_types=1);

namespace Nebula\Component\Test\Unit\Model;

use Magento\Framework\Data\OptionSourceInterface;
use Magento\Framework\ObjectManagerInterface;
use PHPUnit\Framework\TestCase;
use Nebula\Component\Api\V1\FilterOptionSourceRegistryInterface;
use Nebula\Component\Api\V1\OptionSourceRegistryInterface;
use Nebula\Component\Model\OptionSourceResolver;

class OptionSourceResolverTest extends TestCase
{
    private function resolverFor(object $source): OptionSourceResolver
    {
        $filterRegistry = $this->createMock(FilterOptionSourceRegistryInterface::class);
        $filterRegistry->method('has')->with('alias')->willReturn(true);
        $filterRegistry->method('get')->with('alias')->willReturn($source);

        return new OptionSourceResolver(
            $this->createStub(OptionSourceRegistryInterface::class),
            $filterRegistry,
            $this->createStub(ObjectManagerInterface::class)
        );
    }

    public function testToLabelMapKeepsFlatValueLabelList(): void
    {
        $source = new class implements OptionSourceInterface {
            public function toOptionArray(): array
            {
                return [
                    ['value' => 1, 'label' => 'Approved'],
                    ['value' => 2, 'label' => 'Pending'],
                ];
            }
        };

        $this->assertSame(
            ['1' => 'Approved', '2' => 'Pending'],
            $this->resolverFor($source)->toLabelMap('alias')
        );
    }

    public function testToLabelMapHandlesFlatValueLabelMap(): void
    {
        // Older Option\ArrayInterface sources (PayPal events, queue status)
        // return a flat [value => label] map rather than a list.
        $source = new class implements OptionSourceInterface {
            public function toOptionArray(): array
            {
                return [3 => 'Sent', 2 => 'Cancelled', 0 => 'Not Sent'];
            }
        };

        $this->assertSame(
            ['3' => 'Sent', '2' => 'Cancelled', '0' => 'Not Sent'],
            $this->resolverFor($source)->toLabelMap('alias')
        );
    }

    public function testToLabelMapRecursesIntoNestedStoreTree(): void
    {
        // Mirrors Magento's store tree: "All Store Views" at top, real store
        // views nested (with indentation) under website/group headers.
        $source = new class implements OptionSourceInterface {
            public function toOptionArray(): array
            {
                return [
                    ['label' => 'All Store Views', 'value' => 0],
                    ['label' => 'Main Website', 'value' => [
                        ['label' => '    Main Website Store', 'value' => [
                            ['label' => '        Default Store View', 'value' => '1'],
                            ['label' => '        Mobile View', 'value' => '2'],
                        ]],
                    ]],
                ];
            }
        };

        $this->assertSame(
            [
                '0' => 'All Store Views',
                '1' => 'Default Store View',
                '2' => 'Mobile View',
            ],
            $this->resolverFor($source)->toLabelMap('alias')
        );
    }

    /**
     * The store ladder as `System\Store::getStoreValuesForForm()` returns it.
     * These rows used to be dropped, which turned four required selects into
     * empty ones — a form that renders and cannot be saved.
     */
    public function testToOptionArrayFlattensTheNestedVendorShape(): void
    {
        $source = new class implements OptionSourceInterface {
            public function toOptionArray(): array
            {
                return [
                    ['label' => 'Main Website', 'value' => [
                        ['label' => "\u{00A0}\u{00A0}Main Website Store", 'value' => [
                            ['label' => "\u{00A0}\u{00A0}\u{00A0}\u{00A0}Default Store View", 'value' => '1'],
                        ]],
                    ]],
                ];
            }
        };

        $this->assertSame(
            [
                ['value' => null, 'label' => 'Main Website', 'depth' => 0, 'group' => true],
                ['value' => null, 'label' => 'Main Website Store', 'depth' => 1, 'group' => true],
                ['value' => '1', 'label' => 'Default Store View', 'depth' => 2],
            ],
            $this->resolverFor($source)->toOptionArray('alias')
        );
    }

    /**
     * A website with no store views is a header with an empty child list. It
     * still belongs in the list — leaving it out would hide the website from
     * an admin looking for the one they just created.
     */
    public function testAnEmptyHeaderIsKeptWithNoChildren(): void
    {
        $source = new class implements OptionSourceInterface {
            public function toOptionArray(): array
            {
                return [['label' => 'G2 Test Website', 'value' => []]];
            }
        };

        $this->assertSame(
            [['value' => null, 'label' => 'G2 Test Website', 'depth' => 0, 'group' => true]],
            $this->resolverFor($source)->toOptionArray('alias')
        );
    }

    /**
     * A source that states its own depth is trusted over the nesting walked —
     * `nebula.store.view` compacts single-group websites and re-indenting it
     * would undo that on purpose-built sources.
     */
    public function testADeclaredDepthWinsOverTheWalkedOne(): void
    {
        $source = new class implements OptionSourceInterface {
            public function toOptionArray(): array
            {
                return [
                    ['label' => 'Main Website', 'value' => [
                        ['label' => 'Default Store View', 'value' => '1', 'depth' => 1],
                    ]],
                ];
            }
        };

        $rows = $this->resolverFor($source)->toOptionArray('alias');

        $this->assertSame(1, $rows[1]['depth']);
    }

    public function testFlatSourcesAreUnchangedAndCarryNoDepth(): void
    {
        $source = new class implements OptionSourceInterface {
            public function toOptionArray(): array
            {
                return [
                    ['value' => 1, 'label' => 'Approved'],
                    ['value' => '', 'label' => 'Dropped, no value'],
                ];
            }
        };

        $this->assertSame(
            [['value' => '1', 'label' => 'Approved']],
            $this->resolverFor($source)->toOptionArray('alias')
        );
    }
}
