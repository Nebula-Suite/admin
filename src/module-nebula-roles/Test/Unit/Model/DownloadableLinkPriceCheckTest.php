<?php

declare(strict_types=1);

namespace Nebula\Roles\Test\Unit\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DataObject;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Exception\AuthorizationException;
use Nebula\Form\Model\Field\FieldAclGuard;
use Nebula\Roles\Model\ActingUser;
use Nebula\Roles\Model\DownloadableLinkPriceCheck;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DownloadableLinkPriceCheckTest extends TestCase
{
    /** Link 1 costs 5, and 7 on website 2. Link 2 is free. */
    private const STORED = [
        ['link_id' => '1', 'website_id' => '0', 'price' => '5.000000'],
        ['link_id' => '1', 'website_id' => '2', 'price' => '7.000000'],
        ['link_id' => '2', 'website_id' => '0', 'price' => '0.000000'],
    ];

    /**
     * @return array<string, array{0: int|null, 1: mixed, 2: int, 3: bool, 4: bool}>
     */
    public static function links(): array
    {
        return [
            'same price' => [1, 5, 0, false, true],
            'other price' => [1, 1, 0, false, false],
            'omitted price, which is stored as 0' => [1, null, 0, false, false],
            'price of the website' => [1, '7.00', 2, false, true],
            'default price on a website with its own' => [1, 5, 2, false, false],
            'default price on a website without its own' => [1, 5, 1, false, true],
            'free link stays free' => [2, null, 0, false, true],
            'new link with a price' => [null, 3, 0, false, false],
            'new link without a price' => [null, null, 0, false, true],
            'new product with the id of a stored link' => [1, 5, 0, true, false],
        ];
    }

    #[DataProvider('links')]
    public function testAPriceStaysAsStored(
        ?int $id,
        mixed $price,
        int $websiteId,
        bool $isNewProduct,
        bool $allowed
    ): void {
        if ($allowed) {
            $this->expectNotToPerformAssertions();
        } else {
            $this->expectException(AuthorizationException::class);
        }

        $this->check()->assertUnchanged([new DataObject(['id' => $id, 'price' => $price])], $websiteId, $isNewProduct);
    }

    /**
     * @return array<string, array{0: array<int, mixed>, 1: bool}>
     */
    public static function savedLinkIds(): array
    {
        return [
            'all sent' => [['1', '2'], true],
            'sent twice' => [['1', '1', '2'], true],
            'sent with a new one' => [[1, 2, null, ''], true],
            'a free one left out' => [['1'], true],
            'a priced one left out' => [['2'], false],
            'leading zero' => [['01', '2'], false],
            'trailing text' => [['1x', '2'], false],
        ];
    }

    /**
     * @param array<int, mixed> $ids
     */
    #[DataProvider('savedLinkIds')]
    public function testASaveKeepsTheLinksWithAPrice(array $ids, bool $allowed): void
    {
        if ($allowed) {
            $this->expectNotToPerformAssertions();
        } else {
            $this->expectException(AuthorizationException::class);
        }

        $links = static fn (array $ids): array => array_map(
            static fn (mixed $id): DataObject => new DataObject(['id' => $id]),
            $ids
        );

        $this->check()->assertPricedKept($links($ids), $links([1, 2]));
    }

    public function testAFreeLinkMayGo(): void
    {
        $this->expectNotToPerformAssertions();

        $this->check([self::STORED[2]])->assertRemovable([2]);
    }

    public function testALinkWithAPriceMayNotGo(): void
    {
        $this->expectException(AuthorizationException::class);

        $this->check()->assertRemovable([1]);
    }

    /**
     * @param array<int, array<string, string>> $rows
     */
    private function check(array $rows = self::STORED): DownloadableLinkPriceCheck
    {
        $select = $this->createStub(Select::class);
        $select->method('from')->willReturnSelf();
        $asked = [];
        $select->method('where')->willReturnCallback(
            static function (string $condition, array $ids) use ($select, &$asked): Select {
                $asked = $ids;

                return $select;
            }
        );
        $connection = $this->createStub(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchAll')->willReturnCallback(static function () use ($rows, &$asked): array {
            return array_filter($rows, static fn (array $row): bool => in_array((int) $row['link_id'], $asked, true));
        });
        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);

        return new DownloadableLinkPriceCheck(
            $this->createStub(FieldAclGuard::class),
            $this->createStub(ActingUser::class),
            $resource
        );
    }
}
