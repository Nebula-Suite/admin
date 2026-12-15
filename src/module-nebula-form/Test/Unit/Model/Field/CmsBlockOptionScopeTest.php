<?php

declare(strict_types=1);

namespace Nebula\Form\Test\Unit\Model\Field;

use Magento\Catalog\Model\Category\Attribute\Source\Page;
use Magento\Cms\Model\ResourceModel\Block\Collection;
use Magento\Cms\Model\ResourceModel\Block\CollectionFactory;
use Magento\Eav\Model\Entity\Attribute\AbstractAttribute;
use Magento\Framework\DataObject;
use Magento\Store\Model\Group;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Form\Model\Field\CmsBlockOptionScope;
use PHPUnit\Framework\TestCase;

/**
 * A category offers only the CMS blocks its store views can show (Admin#501).
 */
class CmsBlockOptionScopeTest extends TestCase
{
    private const LUMA_ROOT = 2;
    private const BEAUTY_ROOT = 1878;
    private const LUMA_STORE = 1;
    private const BEAUTY_STORE = 37;

    /** A source whose values are block identifiers, standing in for nft-core's GridPromoBlock. */
    private string $identifierSource;

    /** @var list<array{id: int, identifier: string, store: int}> */
    private const BLOCKS = [
        ['id' => 10, 'identifier' => 'luma_promo', 'store' => self::LUMA_STORE],
        ['id' => 20, 'identifier' => 'beauty_promo', 'store' => self::BEAUTY_STORE],
        ['id' => 30, 'identifier' => 'shared_promo', 'store' => Store::DEFAULT_STORE_ID],
    ];

    private const IDENTIFIER_OPTIONS = [
        ['value' => '', 'label' => 'Use shop setting'],
        ['value' => '__none', 'label' => 'No promo'],
        ['value' => 'beauty_promo', 'label' => 'Beauty (beauty_promo)'],
        ['value' => 'luma_promo', 'label' => 'Luma (luma_promo)'],
        ['value' => 'shared_promo', 'label' => 'Shared (shared_promo)'],
    ];

    protected function setUp(): void
    {
        $this->identifierSource = get_class(new class {
        });
    }

    public function testTheDefaultScopeOffersTheBlocksOfTheStoreViewsUnderTheCategoryRoot(): void
    {
        $values = $this->values(self::BEAUTY_ROOT, Store::DEFAULT_STORE_ID);

        self::assertSame(['', '__none', 'beauty_promo', 'shared_promo'], $values);
    }

    public function testAStoreViewOffersItsOwnBlocksAndAllStoreViewBlocks(): void
    {
        $values = $this->values(self::BEAUTY_ROOT, self::LUMA_STORE);

        self::assertSame(['', '__none', 'luma_promo', 'shared_promo'], $values);
    }

    public function testTheStoredValueStaysEvenWhenItIsOutOfScope(): void
    {
        $values = $this->values(self::BEAUTY_ROOT, Store::DEFAULT_STORE_ID, 'luma_promo');

        self::assertContains('luma_promo', $values);
    }

    public function testASourceOfBlockIdsIsMatchedById(): void
    {
        $options = [['value' => '', 'label' => 'Please select'], ['value' => '10', 'label' => 'Luma'], ['value' => '20', 'label' => 'Beauty']];
        $filtered = $this->scope()->filter(
            $this->attribute(Page::class),
            $options,
            $this->category(self::LUMA_ROOT),
            Store::DEFAULT_STORE_ID
        );

        self::assertSame(['', '10'], array_column($filtered, 'value'));
    }

    public function testASourceThatListsNoBlocksIsLeftAlone(): void
    {
        $filtered = $this->scope()->filter(
            $this->attribute('Magento\\Catalog\\Model\\Category\\Attribute\\Source\\Mode'),
            self::IDENTIFIER_OPTIONS,
            $this->category(self::LUMA_ROOT),
            Store::DEFAULT_STORE_ID
        );

        self::assertSame(self::IDENTIFIER_OPTIONS, $filtered);
    }

    /**
     * @return list<string>
     */
    private function values(int $root, int $storeId, string $current = ''): array
    {
        $filtered = $this->scope()->filter(
            $this->attribute($this->identifierSource),
            self::IDENTIFIER_OPTIONS,
            $this->category($root, $current),
            $storeId
        );

        return array_column($filtered, 'value');
    }

    private function scope(): CmsBlockOptionScope
    {
        $factory = $this->createStub(CollectionFactory::class);
        $factory->method('create')->willReturnCallback(fn () => $this->collection());

        $stores = [];
        $groups = [];
        foreach ([self::LUMA_STORE => self::LUMA_ROOT, self::BEAUTY_STORE => self::BEAUTY_ROOT] as $storeId => $rootId) {
            $store = $this->createStub(Store::class);
            $store->method('getId')->willReturn($storeId);
            $store->method('getStoreGroupId')->willReturn($storeId);
            $stores[] = $store;
            $group = $this->createStub(Group::class);
            $group->method('getRootCategoryId')->willReturn($rootId);
            $groups[$storeId] = $group;
        }
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStores')->willReturn($stores);
        $storeManager->method('getGroup')->willReturnCallback(static fn ($id) => $groups[(int) $id]);

        return new CmsBlockOptionScope($factory, $storeManager, [
            Page::class => CmsBlockOptionScope::MATCH_ID,
            $this->identifierSource => CmsBlockOptionScope::MATCH_IDENTIFIER,
        ]);
    }

    private function collection(): Collection
    {
        $storeFilter = null;
        $collection = $this->createStub(Collection::class);
        $collection->method('addStoreFilter')->willReturnCallback(
            static function ($stores) use (&$storeFilter, &$collection) {
                $storeFilter = $stores;
                return $collection;
            }
        );
        $collection->method('getIterator')->willReturnCallback(static function () use (&$storeFilter) {
            $blocks = [];
            foreach (self::BLOCKS as $block) {
                if ($storeFilter === null || in_array($block['store'], $storeFilter, true)) {
                    $blocks[] = new DataObject(['id' => $block['id'], 'identifier' => $block['identifier']]);
                }
            }

            return new \ArrayIterator($blocks);
        });

        return $collection;
    }

    private function attribute(string $sourceModel): AbstractAttribute
    {
        $attribute = $this->createStub(AbstractAttribute::class);
        $attribute->method('getSourceModel')->willReturn($sourceModel);
        $attribute->method('getAttributeCode')->willReturn('nebula_grid_promo_block');

        return $attribute;
    }

    private function category(int $root, string $current = ''): DataObject
    {
        return new DataObject(['path' => '1/' . $root . '/3000', 'nebula_grid_promo_block' => $current]);
    }
}
