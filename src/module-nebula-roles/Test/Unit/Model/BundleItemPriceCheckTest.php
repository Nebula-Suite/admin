<?php

declare(strict_types=1);

namespace Nebula\Roles\Test\Unit\Model;

use Magento\Authorization\Model\UserContextInterface;
use Magento\Bundle\Api\ProductLinkManagementInterface;
use Magento\Bundle\Model\Link;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\EntityManager\EntityMetadataInterface;
use Magento\Framework\EntityManager\MetadataPool;
use Magento\Framework\Exception\AuthorizationException;
use Nebula\Form\Model\Field\FieldAclGuard;
use Nebula\Roles\Model\BundleItemPriceCheck;
use Nebula\Roles\Model\PriceRows;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BundleItemPriceCheckTest extends TestCase
{
    /**
     * @return array<string, array{0: array<string, mixed>, 1: bool}>
     */
    public static function items(): array
    {
        return [
            'sent back' => [['id' => 4, 'sku' => 'priced', 'price' => 2.5, 'price_type' => 0], true],
            'price left out' => [['id' => 4, 'sku' => 'priced'], true],
            'only the type changed' => [['id' => 4, 'sku' => 'priced', 'price_type' => 1], false],
            'another price' => [['id' => 4, 'sku' => 'priced', 'price' => 1], false],
            'another product' => [['id' => 4, 'sku' => 'free', 'price' => 2.5, 'price_type' => 0], false],
            'price set to zero' => [['id' => 4, 'sku' => 'priced', 'price' => 0], false],
            'new without a price' => [['price' => 0], true],
            'new with a price' => [['price' => 1], false],
            'an item of another bundle' => [['id' => 99], false],
            'an unpriced item priced' => [['id' => 5, 'price' => 1], false],
        ];
    }

    /**
     * @param array<string, mixed> $item
     */
    #[DataProvider('items')]
    public function testOnlyUnchangedPricesPass(array $item, bool $allowed): void
    {
        if ($allowed) {
            $this->expectNotToPerformAssertions();
        } else {
            $this->expectException(AuthorizationException::class);
        }

        $this->check(false)->assertUnchanged('bundle', [$this->link($item)]);
    }

    /**
     * @return array<string, array{0: string, 1: array<int, int>, 2: bool}>
     */
    public static function removals(): array
    {
        return [
            'a priced item' => ['PRICED', [4 => 1], false],
            'an unpriced item' => ['free', [4 => 1], true],
            'an unpriced item, with a priced one that is not listed' => ['free', [4 => 1, 6 => 2], false],
        ];
    }

    /**
     * @param array<int, int> $priced option id by item id, as stored
     */
    #[DataProvider('removals')]
    public function testRemovingAnItemTakesNoPriceAway(string $sku, array $priced, bool $allowed): void
    {
        if ($allowed) {
            $this->expectNotToPerformAssertions();
        } else {
            $this->expectException(AuthorizationException::class);
        }

        $this->check(false, $priced)->assertItemRemovable('bundle', 1, $sku);
    }

    public function testAnOptionWithAPricedItemStays(): void
    {
        $this->expectException(AuthorizationException::class);

        $this->check(false, [6 => 2])->assertOptionRemovable('bundle', 2);
    }

    public function testAnOptionWithoutAPricedItemMayGo(): void
    {
        $this->expectNotToPerformAssertions();

        $this->check(false, [6 => 2])->assertOptionRemovable('bundle', 1);
    }

    public function testADynamicBundleHasNoItemPrices(): void
    {
        $this->expectNotToPerformAssertions();

        $this->check(false, [4 => 1], 0)->assertOptionRemovable('bundle', 1);
    }

    public function testThePriceRightAllowsEverything(): void
    {
        $this->expectNotToPerformAssertions();

        $this->check(true)->assertUnchanged('bundle', [$this->link(['id' => 4, 'price' => 1])]);
        $this->check(true)->assertOptionRemovable('bundle', 1);
    }

    /**
     * @param array<int, int> $priced option id by item id, as stored
     */
    private function check(bool $editable, array $priced = [4 => 1], int $priceType = 1): BundleItemPriceCheck
    {
        $guard = $this->createStub(FieldAclGuard::class);
        $guard->method('isEditable')->willReturn($editable);
        $user = $this->createStub(UserContextInterface::class);
        $user->method('getUserId')->willReturn(5);
        $links = $this->createStub(ProductLinkManagementInterface::class);
        $links->method('getChildren')->willReturn([
            $this->link(['id' => '4', 'option_id' => '1', 'sku' => 'priced', 'price' => '2.5000', 'price_type' => '0']),
            $this->link(['id' => '5', 'option_id' => '1', 'sku' => 'free', 'price' => '0.0000', 'price_type' => '0']),
        ]);

        $product = $this->createStub(Product::class);
        $product->method('getData')->willReturnMap([['price_type', null, $priceType], ['entity_id', null, 9]]);
        $products = $this->createStub(ProductRepositoryInterface::class);
        $products->method('get')->willReturn($product);
        $select = $this->createStub(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('joinLeft')->willReturnSelf();
        $select->method('where')->willReturnSelf();
        $connection = $this->createStub(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchPairs')->willReturn($priced);
        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $metadata = $this->createStub(EntityMetadataInterface::class);
        $metadata->method('getLinkField')->willReturn('entity_id');
        $pool = $this->createStub(MetadataPool::class);
        $pool->method('getMetadata')->willReturn($metadata);

        return new BundleItemPriceCheck($guard, $user, $links, new PriceRows(), $products, $resource, $pool);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function link(array $data): Link
    {
        $link = (new \ReflectionClass(Link::class))->newInstanceWithoutConstructor();

        return $link->setData($data);
    }
}
