<?php

declare(strict_types=1);

namespace Nebula\Roles\Test\Unit\Model;

use Magento\Catalog\Model\Product;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\EntityManager\EntityMetadataInterface;
use Magento\Framework\EntityManager\MetadataPool;
use Nebula\Roles\Model\PricedBundleItems;
use PHPUnit\Framework\TestCase;

final class PricedBundleItemsTest extends TestCase
{
    public function testAFixedBundleGivesItsPricedItems(): void
    {
        $this->assertSame([4 => 1], $this->pricedItems(1));
    }

    public function testADynamicBundleHasNoItemPrices(): void
    {
        $this->assertSame([], $this->pricedItems(0));
    }

    /**
     * @return array<int, int>
     */
    private function pricedItems(int $priceType): array
    {
        $select = $this->createStub(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('joinLeft')->willReturnSelf();
        $select->method('where')->willReturnSelf();
        $connection = $this->createStub(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchPairs')->willReturn(['4' => '1']);
        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $metadata = $this->createStub(EntityMetadataInterface::class);
        $metadata->method('getLinkField')->willReturn('entity_id');
        $pool = $this->createStub(MetadataPool::class);
        $pool->method('getMetadata')->willReturn($metadata);
        $bundle = $this->createStub(Product::class);
        $bundle->method('getData')->willReturnMap([['price_type', null, $priceType], ['entity_id', null, 9]]);

        return (new PricedBundleItems($resource, $pool))->get($bundle);
    }
}
