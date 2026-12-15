<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\OptionSource;

use Magento\Catalog\Api\Data\ProductAttributeInterface;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Eav\Model\Entity\Attribute\Set;
use Magento\Eav\Model\ResourceModel\Entity\Attribute\Set\Collection as SetCollection;
use Magento\Eav\Model\ResourceModel\Entity\Attribute\Set\CollectionFactory;
use Magento\Sales\Model\Order\Config as OrderConfig;
use Magento\Search\Ui\Component\Listing\Column\Scope\Options as ScopeOptions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Nebula\Theme\Model\OptionSource\AttributeSet;
use Nebula\Theme\Model\OptionSource\OrderState;
use Nebula\Theme\Model\Source\SynonymScope;

/**
 * The three option sources this module owns that had no tests. Each one adapts a Magento structure
 * into the `{value, label}` shape a Nebula select renders, and every one of them fails the same way:
 * the select renders, the options are wrong or absent, and nothing errors.
 *
 * A select whose options are wrong is worse than one that throws. A merchant picks the only value
 * offered, saves, and the record is wrong in a way the form itself makes look deliberate.
 */
class OptionSourceShapeTest extends TestCase
{
    /**
     * The order-state source is a shape adapter over `OrderConfig::getStates()`, which returns a
     * `code => label` map. Handing that map to the select directly renders the codes as labels and
     * the numeric keys as values.
     */
    public function testOrderStatesAreConvertedFromAKeyedMapIntoOptionRows(): void
    {
        $config = $this->createStub(OrderConfig::class);
        $config->method('getStates')->willReturn([
            'new' => 'New',
            'processing' => 'Processing',
            'complete' => 'Complete',
        ]);

        $this->assertSame(
            [
                ['value' => 'new', 'label' => 'New'],
                ['value' => 'processing', 'label' => 'Processing'],
                ['value' => 'complete', 'label' => 'Complete'],
            ],
            (new OrderState($config))->toOptionArray()
        );
    }

    /**
     * The order in which core returns states is the order the merchant sees, and it is the workflow
     * order rather than an alphabetical one. Re-keying or sorting would put "complete" above "new".
     */
    public function testTheOrderCoreReturnsIsThePreserved(): void
    {
        $config = $this->createStub(OrderConfig::class);
        $config->method('getStates')->willReturn(['z_last' => 'Z', 'a_first' => 'A']);

        $this->assertSame(
            ['z_last', 'a_first'],
            array_column((new OrderState($config))->toOptionArray(), 'value')
        );
    }

    public function testAStoreWithNoOrderStatesIsAnEmptySelectRatherThanAnError(): void
    {
        $config = $this->createStub(OrderConfig::class);
        $config->method('getStates')->willReturn([]);

        $this->assertSame([], (new OrderState($config))->toOptionArray());
    }

    /**
     * The attribute-set source is scoped to the product entity type explicitly, rather than reading
     * it from the registry the way core's form does. A definition-driven form has no controller of
     * its own to populate that registry, so an unscoped query would offer customer and category
     * attribute sets in a product form's "Based On" field.
     */
    public function testAttributeSetsAreScopedToTheProductEntityTypeExplicitly(): void
    {
        $collection = $this->setCollection([]);
        $collection->expects($this->once())->method('setEntityTypeFilter')->with(4)->willReturnSelf();

        $this->attributeSetSource($collection, entityTypeId: 4)->toOptionArray();
    }

    /**
     * Sets are ordered by name, because the field is a long select the merchant scans by eye. The
     * database's own order is insertion order, which is meaningless to a reader.
     */
    public function testAttributeSetsAreOrderedByName(): void
    {
        $collection = $this->setCollection([]);
        $collection->expects($this->once())
            ->method('setOrder')
            ->with('attribute_set_name', 'ASC')
            ->willReturnSelf();

        $this->attributeSetSource($collection)->toOptionArray();
    }

    public function testEachAttributeSetBecomesAnOptionRow(): void
    {
        $collection = $this->setCollection([
            $this->attributeSet(4, 'Default'),
            $this->attributeSet(9, 'Bag'),
        ], expectations: false);

        $this->assertSame(
            [
                ['value' => '4', 'label' => 'Default'],
                ['value' => '9', 'label' => 'Bag'],
            ],
            $this->attributeSetSource($collection)->toOptionArray()
        );
    }

    /**
     * The scope source flattens a structure core returns nested: a website's `value` is the list of
     * its store groups, whose `value` is in turn the list of its store views, and only the leaves
     * carry a real value. A Nebula select cannot render a nested `value`, so a source that passed
     * core's shape through would render `Array` where the website names belong.
     */
    public function testTheNestedScopeLadderIsFlattenedIntoRowsCarryingTheirDepth(): void
    {
        $rows = $this->synonymScope([
            ['label' => 'All Websites', 'value' => '0:0'],
            [
                'label' => 'Main Website',
                'value' => [
                    [
                        'label' => '    Main Website Store',
                        'value' => [
                            ['label' => '        Default Store View', 'value' => '1:1'],
                        ],
                    ],
                ],
            ],
        ])->toOptionArray();

        $this->assertSame(
            [
                ['value' => '0:0', 'label' => 'All Websites', 'depth' => 0],
                ['value' => null, 'label' => 'Main Website', 'depth' => 0, 'group' => true],
                ['value' => null, 'label' => 'Main Website Store', 'depth' => 1, 'group' => true],
                ['value' => '1:1', 'label' => 'Default Store View', 'depth' => 2],
            ],
            $rows
        );
    }

    /**
     * A branch is a header, not a choice. Its `value` is null and it is marked as a group, because a
     * website is not a scope a synonym group can be saved against — the save splits a
     * `website_id:store_id` pair on a colon, and there is nothing to split.
     */
    public function testABranchIsANonSelectableHeaderRatherThanAValue(): void
    {
        $rows = $this->synonymScope([
            ['label' => 'Main Website', 'value' => [['label' => 'Leaf', 'value' => '1:1']]],
        ])->toOptionArray();

        $this->assertNull($rows[0]['value']);
        $this->assertTrue($rows[0]['group']);
        $this->assertArrayNotHasKey('group', $rows[1], 'A leaf is selectable and carries no group flag.');
    }

    /**
     * Core indents its labels with literal spaces, which HTML collapses to one. The depth carries
     * the hierarchy instead, so the spaces are stripped rather than rendered.
     *
     * @param string $label
     */
    #[DataProvider('indentedLabelProvider')]
    public function testCoresLeadingIndentationIsStrippedBecauseDepthCarriesIt(string $label): void
    {
        $rows = $this->synonymScope([['label' => $label, 'value' => '1:1']])->toOptionArray();

        $this->assertSame('Default Store View', $rows[0]['label']);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function indentedLabelProvider(): array
    {
        return [
            'four spaces' => ['    Default Store View'],
            'eight spaces' => ['        Default Store View'],
            'trailing space too' => ['  Default Store View  '],
            'already flush' => ['Default Store View'],
        ];
    }

    /**
     * Anything in core's structure that is not a row is skipped rather than producing a blank
     * option. A blank row in a scope select is a choice a merchant can make.
     *
     * @param array<int, mixed> $options
     */
    #[DataProvider('unusableScopeRowProvider')]
    public function testAnythingThatIsNotARowIsSkipped(array $options, int $expectedRows): void
    {
        $this->assertCount($expectedRows, $this->synonymScope($options)->toOptionArray());
    }

    /**
     * @return array<string, array{0: array<int, mixed>, 1: int}>
     */
    public static function unusableScopeRowProvider(): array
    {
        return [
            'a bare string' => [['not a row'], 0],
            'null' => [[null], 0],
            'a row beside a non-row' => [[['label' => 'A', 'value' => '1:1'], 'junk'], 1],
            'nothing at all' => [[], 0],
        ];
    }

    /**
     * An empty branch still renders its header. A website with no store views is a real state, and
     * dropping it would make the ladder skip a level.
     */
    public function testABranchWithNoLeavesStillRendersItsHeader(): void
    {
        $rows = $this->synonymScope([['label' => 'Empty Website', 'value' => []]])->toOptionArray();

        $this->assertSame([['value' => null, 'label' => 'Empty Website', 'depth' => 0, 'group' => true]], $rows);
    }

    /**
     * @param array<int, mixed> $options
     */
    private function synonymScope(array $options): SynonymScope
    {
        $scopeOptions = $this->createStub(ScopeOptions::class);
        $scopeOptions->method('toOptionArray')->willReturn($options);

        return new SynonymScope($scopeOptions);
    }

    private function attributeSet(int $id, string $name): Set
    {
        $set = $this->createStub(Set::class);
        $set->method('getId')->willReturn($id);
        $set->method('getAttributeSetName')->willReturn($name);

        return $set;
    }

    /**
     * @param list<Set> $sets
     * @param bool $expectations whether the caller configures expectations on the collection; a
     *        mock with none is a stub, and PHPUnit says so
     */
    private function setCollection(array $sets, bool $expectations = true): SetCollection
    {
        $collection = $expectations
            ? $this->createMock(SetCollection::class)
            : $this->createStub(SetCollection::class);
        $collection->method('setEntityTypeFilter')->willReturnSelf();
        $collection->method('setOrder')->willReturnSelf();
        $collection->method('getIterator')->willReturn(new \ArrayIterator($sets));

        return $collection;
    }

    private function attributeSetSource(SetCollection $collection, int $entityTypeId = 4): AttributeSet
    {
        $factory = $this->createStub(CollectionFactory::class);
        $factory->method('create')->willReturn($collection);

        $entityType = $this->createStub(\Magento\Eav\Model\Entity\Type::class);
        $entityType->method('getId')->willReturn($entityTypeId);

        $eavConfig = $this->createStub(EavConfig::class);
        $eavConfig->method('getEntityType')
            ->willReturnCallback(
                function (mixed $code) use ($entityType): \Magento\Eav\Model\Entity\Type {
                    $this->assertSame(
                        ProductAttributeInterface::ENTITY_TYPE_CODE,
                        $code,
                        'The product entity type, named rather than taken from the registry.'
                    );

                    return $entityType;
                }
            );

        return new AttributeSet($factory, $eavConfig);
    }
}
