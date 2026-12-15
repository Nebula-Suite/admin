<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Test\Unit\Setup\Patch\Data;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Nebula\ProductLabel\Model\Cache\LabelCacheCleaner;
use Nebula\ProductLabel\Setup\Patch\Data\MapColoursToTones;
use PHPUnit\Framework\TestCase;

class MapColoursToTonesTest extends TestCase
{
    public function testAMissingTableIsLeftAlone(): void
    {
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('isTableExists')->willReturn(false);
        $connection->expects(self::never())->method('fetchPairs');
        $connection->expects(self::never())->method('update');

        $this->patch($connection)->apply();
    }

    public function testRowsAreMappedToTheNearestTone(): void
    {
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('isTableExists')->willReturn(true);
        $connection->method('select')->willReturn($this->createStub(\Magento\Framework\DB\Select::class));
        $connection->method('fetchPairs')->willReturn([7 => '#111827']);
        $connection->expects(self::once())->method('update')
            ->with('nebula_product_label', ['tone' => 'dark'], ['label_id = ?' => 7]);

        $this->patch($connection)->apply();
    }

    private function patch(AdapterInterface $connection): MapColoursToTones
    {
        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);

        return new MapColoursToTones($resource, $this->createStub(LabelCacheCleaner::class));
    }
}
