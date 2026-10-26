<?php

declare(strict_types=1);

namespace Nebula\Store\Test\Unit\Model\Source;

use Magento\Framework\DataObject;
use Magento\Store\Model\ResourceModel\Group\CollectionFactory as GroupCollectionFactory;
use Magento\Store\Model\ResourceModel\Website\CollectionFactory as WebsiteCollectionFactory;
use PHPUnit\Framework\TestCase;
use Nebula\Store\Model\Source\StoreGroupTree;

/**
 * The store ladder that four selects render from.
 *
 * Worth testing because it is the shape, not the values, that breaks: an option
 * source returning the wrong nesting renders a select that looks populated and
 * offers the wrong choices. The empty-website case is the one that bit before —
 * a website with no groups must still appear, or an admin cannot see the website
 * they just created.
 */
class StoreGroupTreeTest extends TestCase
{
    /**
     * @param list<array{id:int,name:string}> $websites
     * @param list<array{id:int,name:string,website_id:int}> $groups
     */
    private function tree(array $websites, array $groups): StoreGroupTree
    {
        $toObjects = static fn (array $rows): array => array_map(
            static fn (array $row): DataObject => new DataObject($row),
            $rows
        );

        $websiteFactory = $this->createStub(WebsiteCollectionFactory::class);
        $websiteFactory->method('create')->willReturn(new \ArrayIterator($toObjects($websites)));

        // `forWebsite()` filters, so the collection must answer both calls; a
        // fresh iterator per create() also matches the real factory, which never
        // hands back a half-consumed one.
        $groupObjects = $toObjects($groups);
        $groupFactory = $this->createStub(GroupCollectionFactory::class);
        $groupFactory->method('create')->willReturnCallback(
            static function () use ($groupObjects): object {
                return new class ($groupObjects) extends \ArrayIterator {
                    /** @param list<DataObject> $rows */
                    public function __construct(private array $rows)
                    {
                        parent::__construct($rows);
                    }

                    public function addFieldToFilter(string $field, mixed $value): self
                    {
                        $filtered = array_values(array_filter(
                            $this->rows,
                            static fn (DataObject $row): bool => (string) $row->getData($field) === (string) $value
                        ));

                        return new self($filtered);
                    }
                };
            }
        );

        return new StoreGroupTree($websiteFactory, $groupFactory);
    }

    public function testGroupsNestUnderTheirWebsite(): void
    {
        $rows = $this->tree(
            [['id' => 1, 'name' => 'Main Website']],
            [
                ['id' => 1, 'name' => 'Main Store', 'website_id' => 1],
                ['id' => 2, 'name' => 'Second Store', 'website_id' => 1],
            ]
        )->toOptionArray();

        $this->assertSame(
            [
                ['value' => null, 'label' => 'Main Website', 'depth' => 0, 'group' => true],
                ['value' => '1', 'label' => 'Main Store', 'depth' => 1],
                ['value' => '2', 'label' => 'Second Store', 'depth' => 1],
            ],
            $rows
        );
    }

    /**
     * A website header carries no value: selecting one would set a group id to a
     * website id, which is a silently wrong store tree rather than an error.
     */
    public function testAWebsiteHeaderIsNotSelectable(): void
    {
        $rows = $this->tree([['id' => 1, 'name' => 'Main Website']], [])->toOptionArray();

        $this->assertNull($rows[0]['value']);
        $this->assertTrue($rows[0]['group']);
    }

    /**
     * The case that matters: a website with no groups yet must still be listed,
     * or the admin who just created it cannot find it.
     */
    public function testAWebsiteWithNoGroupsStillAppears(): void
    {
        $rows = $this->tree(
            [['id' => 1, 'name' => 'Main Website'], ['id' => 2, 'name' => 'Empty Website']],
            [['id' => 1, 'name' => 'Main Store', 'website_id' => 1]]
        )->toOptionArray();

        $this->assertSame(['Main Website', 'Main Store', 'Empty Website'], array_column($rows, 'label'));
        $this->assertSame([0, 1, 0], array_column($rows, 'depth'));
    }

    /** A group belongs under its own website, not the first one. */
    public function testGroupsAreNotLeakedAcrossWebsites(): void
    {
        $rows = $this->tree(
            [['id' => 1, 'name' => 'Website One'], ['id' => 2, 'name' => 'Website Two']],
            [
                ['id' => 1, 'name' => 'Store One', 'website_id' => 1],
                ['id' => 2, 'name' => 'Store Two', 'website_id' => 2],
            ]
        )->toOptionArray();

        $this->assertSame(
            ['Website One', 'Store One', 'Website Two', 'Store Two'],
            array_column($rows, 'label')
        );
    }

    public function testNoWebsitesYieldsNoRows(): void
    {
        $this->assertSame([], $this->tree([], [])->toOptionArray());
    }

    /**
     * `forWebsite()` is the flat variant for a form whose record already fixes
     * the website — it must not offer another website's groups, because those
     * are exactly the choices that corrupt the tree.
     */
    public function testForWebsiteReturnsOnlyThatWebsitesGroupsFlat(): void
    {
        $rows = $this->tree(
            [['id' => 1, 'name' => 'Website One'], ['id' => 2, 'name' => 'Website Two']],
            [
                ['id' => 1, 'name' => 'Store One', 'website_id' => 1],
                ['id' => 2, 'name' => 'Store Two', 'website_id' => 2],
            ]
        )->forWebsite(2);

        $this->assertSame([['value' => '2', 'label' => 'Store Two']], $rows);
    }

    public function testForWebsiteWithNoGroupsIsEmptyRatherThanEverything(): void
    {
        $rows = $this->tree(
            [['id' => 1, 'name' => 'Website One']],
            [['id' => 1, 'name' => 'Store One', 'website_id' => 1]]
        )->forWebsite(99);

        $this->assertSame([], $rows);
    }
}
