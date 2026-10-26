<?php

declare(strict_types=1);

namespace Nebula\Media\Test\Unit\Model\ResourceModel;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use PHPUnit\Framework\TestCase;
use Nebula\Media\Model\ResourceModel\AssetIndex;

/**
 * The backup pointer is what stands between "replace in place" and "the original is gone".
 *
 * Two things are worth pinning and neither is visible from the call site. A pointer is keyed by the
 * same path hash the rest of the index uses, so a caller that passes a display path rather than a
 * media-relative one silently updates nothing and Restore quietly stops being offered. And an empty
 * or null column has to read as "no backup" rather than as a path, because a Restore action pointing
 * at `''` is an action that cannot succeed and should never have been shown.
 */
class AssetIndexBackupTest extends TestCase
{
    public function testRecordingABackupKeysOnThePathHash(): void
    {
        $connection = $this->createMock(AdapterInterface::class);
        $connection->expects($this->once())
            ->method('update')
            ->with(
                'nebula_media_asset',
                ['original_copy_path' => 'nebula/recovery/ab/cd/original.jpg', 'original_copy_at' => 1_700_000_000],
                ['path_hash = ?' => hash('sha256', 'catalog/product/a.jpg')]
            );

        $this->index($connection)->setBackup(
            'catalog/product/a.jpg',
            'nebula/recovery/ab/cd/original.jpg',
            1_700_000_000
        );
    }

    public function testAnAssetThatWasNeverReplacedHasNoBackup(): void
    {
        $index = $this->index($this->connectionReturning(false));

        $this->assertNull($index->getBackup('catalog/product/a.jpg'));
    }

    /**
     * An empty string in the column is not a path. Returning it would put a Restore control in
     * front of a merchant that fails the moment they use it.
     */
    public function testAnEmptyOriginalCopyPathReadsAsNoBackup(): void
    {
        $index = $this->index($this->connectionReturning(['original_copy_path' => '', 'original_copy_at' => 0]));

        $this->assertNull($index->getBackup('catalog/product/a.jpg'));
    }

    public function testANullOriginalCopyPathReadsAsNoBackup(): void
    {
        $index = $this->index($this->connectionReturning(['original_copy_path' => null, 'original_copy_at' => null]));

        $this->assertNull($index->getBackup('catalog/product/a.jpg'));
    }

    public function testARecordedBackupComesBackWithItsTimestamp(): void
    {
        $index = $this->index($this->connectionReturning([
            'original_copy_path' => 'nebula/recovery/ab/cd/original.jpg',
            'original_copy_at' => '1700000000',
        ]));

        $this->assertSame(
            ['path' => 'nebula/recovery/ab/cd/original.jpg', 'created_at' => 1_700_000_000],
            $index->getBackup('catalog/product/a.jpg')
        );
    }

    public function testClearingABackupNullsBothColumnsTogether(): void
    {
        $connection = $this->createMock(AdapterInterface::class);
        $connection->expects($this->once())
            ->method('update')
            ->with(
                'nebula_media_asset',
                ['original_copy_path' => null, 'original_copy_at' => null],
                ['path_hash = ?' => hash('sha256', 'catalog/product/a.jpg')]
            );

        $this->index($connection)->clearBackup('catalog/product/a.jpg');
    }

    /**
     * @param array<string, mixed>|false $row
     */
    private function connectionReturning(array|false $row): AdapterInterface
    {
        $select = $this->createStub(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnSelf();
        $select->method('limit')->willReturnSelf();

        $connection = $this->createStub(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchRow')->willReturn($row);

        return $connection;
    }

    private function index(AdapterInterface $connection): AssetIndex
    {
        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);

        $reflection = new \ReflectionClass(AssetIndex::class);
        $index = $reflection->newInstanceWithoutConstructor();
        $property = $reflection->getProperty('resource');
        $property->setValue($index, $resource);

        return $index;
    }
}
