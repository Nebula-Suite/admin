<?php

declare(strict_types=1);

namespace Nebula\Roles\Test\Unit\Plugin;

use Magento\Authorization\Model\UserContextInterface;
use Magento\Catalog\Api\Data\ProductCustomOptionInterface;
use Magento\Catalog\Api\ProductCustomOptionRepositoryInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Exception\AuthorizationException;
use Nebula\Form\Model\Field\FieldAclGuard;
use Nebula\Roles\Model\CustomOptionPriceCheck;
use Nebula\Roles\Model\PriceRows;
use Nebula\Roles\Plugin\ProtectCustomOptionPrices;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ProtectCustomOptionPricesTest extends TestCase
{
    /**
     * @return array<string, array{0: int|null, 1: float|null, 2: bool}>
     */
    public static function saves(): array
    {
        return [
            'sent back' => [3, 2.0, true],
            'another price' => [3, 1.0, false],
            'price set to zero' => [3, 0.0, false],
            'price left out' => [3, null, false],
            'an option of another product' => [99, 0.0, false],
            'new without a price' => [null, 0.0, true],
            'new with a price' => [null, 1.0, false],
        ];
    }

    #[DataProvider('saves')]
    public function testOnlyUnchangedPricesAreSaved(?int $id, ?float $price, bool $allowed): void
    {
        if (!$allowed) {
            $this->expectException(AuthorizationException::class);
        }

        $this->assertNull($this->plugin(false)->beforeSave($this->repository(), $this->option($id, $price)));
    }

    public function testAPricedOptionStays(): void
    {
        $this->expectException(AuthorizationException::class);

        $this->plugin(false)->beforeDeleteByIdentifier($this->repository(), 'sku', '3');
    }

    public function testAnUnpricedOptionMayGo(): void
    {
        $this->assertNull($this->plugin(false)->beforeDeleteByIdentifier($this->repository(), 'sku', '4'));
    }

    public function testThePriceRightAllowsEverything(): void
    {
        $plugin = $this->plugin(true);

        $this->assertNull($plugin->beforeSave($this->repository(), $this->option(3, 1.0)));
        $this->assertNull($plugin->beforeDeleteByIdentifier($this->repository(), 'sku', 3));
    }

    private function plugin(bool $editable): ProtectCustomOptionPrices
    {
        $guard = $this->createStub(FieldAclGuard::class);
        $guard->method('isEditable')->willReturn($editable);
        $user = $this->createStub(UserContextInterface::class);
        $user->method('getUserId')->willReturn(5);

        $select = $this->createStub(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('join')->willReturnSelf();
        $select->method('where')->willReturnSelf();
        $connection = $this->createStub(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchCol')->willReturn([]);
        $connection->method('fetchPairs')->willReturn([]);
        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $check = new CustomOptionPriceCheck(new PriceRows(), $resource);

        return new ProtectCustomOptionPrices($guard, $user, $check);
    }

    private function repository(): ProductCustomOptionRepositoryInterface
    {
        $repository = $this->createStub(ProductCustomOptionRepositoryInterface::class);
        $repository->method('getList')->willReturn([$this->option(3, 2.0), $this->option(4, 0.0)]);

        return $repository;
    }

    private function option(?int $id, ?float $price): ProductCustomOptionInterface
    {
        $option = $this->createStub(ProductCustomOptionInterface::class);
        $option->method('getOptionId')->willReturn($id);
        $option->method('getProductSku')->willReturn('sku');
        $option->method('getPrice')->willReturn($price);
        $option->method('getPriceType')->willReturn('fixed');

        return $option;
    }
}
