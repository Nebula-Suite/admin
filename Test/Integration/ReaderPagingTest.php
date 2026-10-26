<?php

declare(strict_types=1);

namespace Nebula\Merchandiser\Test\Integration;

use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Api\Data\CategoryInterfaceFactory;
use Magento\Catalog\Api\Data\ProductInterfaceFactory;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Type;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Framework\App\ResourceConnection;
use Magento\TestFramework\Helper\Bootstrap;
use Nebula\Merchandiser\Model\Assignment\Reader;
use PHPUnit\Framework\TestCase;

/**
 * Paging and filtering in SQL must give what slicing the whole ordered list in
 * PHP gives, ranks included, on a category big enough to span many pages.
 *
 * @magentoDbIsolation enabled
 * @magentoAppArea adminhtml
 */
class ReaderPagingTest extends TestCase
{
    private const PRODUCT_COUNT = 320;

    private Reader $reader;

    /** @var list<array{id: int, position: int, sku: string}> the category in its whole order */
    private array $ordered = [];

    private int $categoryId;

    protected function setUp(): void
    {
        $om = Bootstrap::getObjectManager();
        $this->reader = $om->get(Reader::class);
        $this->categoryId = $this->seedCategory();
    }

    public function testEveryPageMatchesTheWholeOrder(): void
    {
        foreach ([24, 7] as $pageSize) {
            $pages = (int) ceil(self::PRODUCT_COUNT / $pageSize);
            $seen = [];
            for ($page = 1; $page <= $pages; $page++) {
                $result = $this->reader->page($this->categoryId, $page, $pageSize);
                self::assertSame(self::PRODUCT_COUNT, $result['total']);
                $expected = array_slice($this->ordered, ($page - 1) * $pageSize, $pageSize);
                self::assertSame(array_column($expected, 'id'), array_column($result['items'], 'id'));
                foreach ($result['items'] as $index => $item) {
                    self::assertSame(($page - 1) * $pageSize + $index + 1, $item['rank']);
                    self::assertSame($expected[$index]['position'], $item['position']);
                }
                $seen = array_merge($seen, array_column($result['items'], 'id'));
            }
            self::assertSame(array_column($this->ordered, 'id'), $seen);
        }
    }

    public function testPageBeyondTheEndIsEmptyButStillCountsEverything(): void
    {
        $result = $this->reader->page($this->categoryId, 999, 24);

        self::assertSame([], $result['items']);
        self::assertSame(self::PRODUCT_COUNT, $result['total']);
    }

    public function testFilteredPagesKeepTheWholeCategoryRank(): void
    {
        $matches = array_values(array_filter(
            $this->ordered,
            static fn (array $row): bool => str_contains($row['sku'], 'merch-reader-7')
        ));
        self::assertGreaterThan(10, count($matches));

        $result = $this->reader->page($this->categoryId, 1, 5, 0, 'merch-reader-7');
        self::assertSame(count($matches), $result['total']);
        self::assertSame(array_column(array_slice($matches, 0, 5), 'id'), array_column($result['items'], 'id'));

        $wholeRanks = array_flip(array_column($this->ordered, 'id'));
        foreach ($result['items'] as $item) {
            self::assertSame($wholeRanks[$item['id']] + 1, $item['rank']);
        }

        $second = $this->reader->page($this->categoryId, 2, 5, 0, 'merch-reader-7');
        self::assertSame(array_column(array_slice($matches, 5, 5), 'id'), array_column($second['items'], 'id'));
    }

    public function testNoMatchGivesAnEmptyFilteredSet(): void
    {
        $result = $this->reader->page($this->categoryId, 1, 24, 0, 'no-such-product-anywhere');

        self::assertSame([], $result['items']);
        self::assertSame(0, $result['total']);
    }

    /**
     * Products spread over few distinct positions, so ties are common and the
     * product id tiebreak is what keeps the order total.
     */
    private function seedCategory(): int
    {
        $om = Bootstrap::getObjectManager();
        $category = $om->get(CategoryInterfaceFactory::class)->create();
        $category->setName('Merchandiser paging')->setParentId(2)->setIsActive(true)->setPath('1/2');
        $categoryId = (int) $om->get(CategoryRepositoryInterface::class)->save($category)->getId();

        $factory = $om->get(ProductInterfaceFactory::class);
        $connection = $om->get(ResourceConnection::class)->getConnection();
        $table = $om->get(ResourceConnection::class)->getTableName('catalog_category_product');

        for ($i = 0; $i < self::PRODUCT_COUNT; $i++) {
            $product = $factory->create();
            $product->setTypeId(Type::TYPE_SIMPLE)
                ->setAttributeSetId(4)
                ->setSku('merch-reader-' . $i)
                ->setName('Merchandiser reader ' . $i)
                ->setPrice(10)
                ->setStatus(Status::STATUS_ENABLED)
                ->setVisibility(Visibility::VISIBILITY_BOTH)
                ->setWebsiteIds([1]);
            $id = (int) $product->save()->getId();
            $connection->delete($table, ['category_id = ?' => $categoryId, 'product_id = ?' => $id]);
            $connection->insert($table, ['category_id' => $categoryId, 'product_id' => $id, 'position' => $i % 37]);
        }

        $this->ordered = array_map(
            static fn (array $row): array => [
                'id' => (int) $row['product_id'],
                'position' => (int) $row['position'],
                'sku' => (string) $row['sku'],
            ],
            $connection->fetchAll(
                $connection->select()
                    ->from(['ccp' => $table], ['product_id', 'position'])
                    ->join(['e' => $om->get(ResourceConnection::class)->getTableName('catalog_product_entity')], 'e.entity_id = ccp.product_id', ['sku'])
                    ->where('ccp.category_id = ?', $categoryId)
                    ->order(['ccp.position ASC', 'ccp.product_id ASC'])
            )
        );

        return $categoryId;
    }
}
