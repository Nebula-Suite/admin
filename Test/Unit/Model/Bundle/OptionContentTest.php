<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Bundle;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Theme\Model\Bundle\OptionContent;
use PHPUnit\Framework\TestCase;

/**
 * Store 0 holds the default description, the global picture and the view; a store view holds only its own text.
 */
class OptionContentTest extends TestCase
{
    /** @var array<int, array{string, array<string, mixed>}> */
    private array $calls = [];

    /**
     * @param array<int, array<string, mixed>> $rows what the table returns
     * @return OptionContent
     */
    private function content(array $rows = []): OptionContent
    {
        $select = $this->createStub(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnSelf();

        $connection = $this->createStub(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchAll')->willReturn($rows);
        $connection->method('insertOnDuplicate')->willReturnCallback(function (string $table, array $data): int {
            $this->calls[] = ['upsert', $data];
            return 1;
        });
        $connection->method('delete')->willReturnCallback(function (string $table, array $where): int {
            $this->calls[] = ['delete', $where];
            return 0;
        });

        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);

        $store = $this->createStub(Store::class);
        $store->method('getBaseUrl')->willReturnCallback(
            static fn (string $type, ?bool $secure = null) => $secure ? 'https://shop.test/media/' : 'http://shop.test/media/'
        );
        $store->method('getId')->willReturn(0);
        $stores = $this->createStub(StoreManagerInterface::class);
        $stores->method('getStore')->willReturn($store);

        return new OptionContent($resource, $stores);
    }

    public function testAStoreViewFallsBackToTheDefaultDescriptionAndSharesThePicture(): void
    {
        $content = $this->content([
            ['option_id' => '7', 'store_id' => '0', 'description' => 'Default', 'image' => 'wysiwyg/ball.jpg'],
            ['option_id' => '8', 'store_id' => '0', 'description' => 'Default 8', 'image' => null],
            ['option_id' => '8', 'store_id' => '2', 'description' => 'Eigen', 'image' => null],
        ])->read([7, 8, 9], 2);

        self::assertSame('Default', $content[7]['description']);
        self::assertSame('', $content[7]['own_description'], 'Nothing of its own, so the admin edits an empty override.');
        self::assertSame('http://shop.test/media/wysiwyg/ball.jpg', $content[7]['image_url']);
        self::assertSame('Eigen', $content[8]['description']);
        self::assertSame('Default 8', $content[8]['default_description']);
        self::assertArrayNotHasKey(9, $content);
    }

    public function testTheViewIsGlobalAndAnUnknownStoredViewReadsAsAuto(): void
    {
        $content = $this->content([
            ['option_id' => '7', 'store_id' => '0', 'description' => null, 'image' => null, 'view' => 'chips'],
            ['option_id' => '8', 'store_id' => '0', 'description' => 'x', 'image' => null, 'view' => 'carousel'],
        ])->read([7, 8], 2);

        self::assertSame('chips', $content[7]['view']);
        self::assertSame('', $content[8]['view']);
    }

    public function testAViewIsStoredOnStoreZeroAndAutoStoresNull(): void
    {
        $this->content()->write(7, 2, null, null, 'rows');
        $this->content()->write(8, 0, null, null, 'auto');

        self::assertSame(['upsert', ['option_id' => 7, 'store_id' => 0, 'view' => 'rows']], $this->calls[0]);
        self::assertSame(['upsert', ['option_id' => 8, 'store_id' => 0, 'view' => null]], $this->calls[2]);
    }

    public function testReadingNoOptionsRunsNoQuery(): void
    {
        self::assertSame([], $this->content()->read([], 0));
    }

    public function testThePickersAbsoluteUrlIsStoredRelativeToMedia(): void
    {
        $this->content()->write(7, 0, null, 'https://shop.test/media/wysiwyg/ball.jpg');

        self::assertSame(['upsert', ['option_id' => 7, 'store_id' => 0, 'image' => 'wysiwyg/ball.jpg']], $this->calls[0]);
    }

    public function testAnEmptyStoreViewDescriptionClearsTheOverrideAndEmptyRowsAreRemoved(): void
    {
        $this->content()->write(7, 2, '  ', null);

        self::assertSame(['upsert', ['option_id' => 7, 'store_id' => 2, 'description' => null]], $this->calls[0]);
        self::assertSame(['delete', ['option_id = ?' => 7, 'description IS NULL', 'image IS NULL', 'view IS NULL']], $this->calls[1]);
    }

    public function testAPictureOutsideTheMediaDirectoryIsRefused(): void
    {
        $this->expectException(LocalizedException::class);
        $this->content()->write(7, 0, null, '../../app/etc/env.php');
    }

    public function testAPictureOnAnotherHostIsRefused(): void
    {
        $this->expectException(LocalizedException::class);
        $this->content()->write(7, 0, null, 'https://evil.test/x.jpg');
    }
}
