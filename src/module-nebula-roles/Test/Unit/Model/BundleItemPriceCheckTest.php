<?php

declare(strict_types=1);

namespace Nebula\Roles\Test\Unit\Model;

use Magento\Bundle\Api\ProductLinkManagementInterface;
use Magento\Bundle\Model\Link;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\Framework\Exception\AuthorizationException;
use Nebula\Form\Model\Field\FieldAclGuard;
use Nebula\Roles\Model\ActingUser;
use Nebula\Roles\Model\BundleItemPriceCheck;
use Nebula\Roles\Model\PricedBundleItems;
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

    public function testAnItemMayNotBeRepeated(): void
    {
        $this->expectException(AuthorizationException::class);

        $this->check(false)->assertUnchanged('bundle', [$this->link(['id' => 5]), $this->link(['id' => '5'])]);
    }

    public function testNewItemsAreNotRepeats(): void
    {
        $this->expectNotToPerformAssertions();

        $this->check(false)->assertUnchanged('bundle', [$this->link([]), $this->link([])]);
    }

    /**
     * @return array<string, array{0: string, 1: array<int, int>, 2: bool}>
     */
    public static function products(): array
    {
        return [
            'another product, no price anywhere' => ['other', [4 => 1], true],
            'another product, priced at another website' => ['other', [5 => 1], false],
            'the same product, priced at another website' => ['FREE', [5 => 1], true],
        ];
    }

    /**
     * @param array<int, int> $priced option id by item id, as stored
     */
    #[DataProvider('products')]
    public function testAPricedItemKeepsItsProduct(string $sku, array $priced, bool $allowed): void
    {
        if ($allowed) {
            $this->expectNotToPerformAssertions();
        } else {
            $this->expectException(AuthorizationException::class);
        }

        $this->check(false, $priced)
            ->assertUnchanged('bundle', [$this->link(['id' => 5, 'sku' => $sku, 'price' => 0])]);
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

    public function testThePriceRightAllowsEverything(): void
    {
        $this->expectNotToPerformAssertions();

        $this->check(true)->assertUnchanged('bundle', [$this->link(['id' => 4, 'price' => 1])]);
        $this->check(true)->assertOptionRemovable('bundle', 1);
    }

    /**
     * @param array<int, int> $priced option id by item id, as stored
     */
    private function check(bool $editable, array $priced = [4 => 1]): BundleItemPriceCheck
    {
        $guard = $this->createStub(FieldAclGuard::class);
        $guard->method('isEditable')->willReturn($editable);
        $user = $this->createStub(ActingUser::class);
        $user->method('getUserId')->willReturn(5);
        $links = $this->createStub(ProductLinkManagementInterface::class);
        $links->method('getChildren')->willReturn([
            $this->link(['id' => '4', 'option_id' => '1', 'sku' => 'priced', 'price' => '2.5000', 'price_type' => '0']),
            $this->link(['id' => '5', 'option_id' => '1', 'sku' => 'free', 'price' => '0.0000', 'price_type' => '0']),
        ]);

        $products = $this->createStub(ProductRepositoryInterface::class);
        $products->method('get')->willReturn($this->createStub(Product::class));
        $pricedItems = $this->createStub(PricedBundleItems::class);
        $pricedItems->method('get')->willReturn($priced);

        return new BundleItemPriceCheck($guard, $user, $links, new PriceRows(), $products, $pricedItems);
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
