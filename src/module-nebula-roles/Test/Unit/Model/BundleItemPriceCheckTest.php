<?php

declare(strict_types=1);

namespace Nebula\Roles\Test\Unit\Model;

use Magento\Authorization\Model\UserContextInterface;
use Magento\Bundle\Api\ProductLinkManagementInterface;
use Magento\Bundle\Model\Link;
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
            'sent back' => [['id' => 4, 'price' => 2.5, 'price_type' => 0], true],
            'price left out' => [['id' => 4], true],
            'only the type changed' => [['id' => 4, 'price_type' => 1], false],
            'another price' => [['id' => 4, 'price' => 1], false],
            'price set to zero' => [['id' => 4, 'price' => 0], false],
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

    public function testAPricedItemStays(): void
    {
        $this->expectException(AuthorizationException::class);

        $this->check(false)->assertRemovable('bundle', 1, 'PRICED');
    }

    public function testAnOptionWithAPricedItemStays(): void
    {
        $this->expectException(AuthorizationException::class);

        $this->check(false)->assertRemovable('bundle', 1);
    }

    public function testAnUnpricedItemMayGo(): void
    {
        $this->expectNotToPerformAssertions();

        $this->check(false)->assertRemovable('bundle', 1, 'free');
    }

    public function testThePriceRightAllowsEverything(): void
    {
        $this->expectNotToPerformAssertions();

        $this->check(true)->assertUnchanged('bundle', [$this->link(['id' => 4, 'price' => 1])]);
        $this->check(true)->assertRemovable('bundle', 1);
    }

    private function check(bool $editable): BundleItemPriceCheck
    {
        $guard = $this->createStub(FieldAclGuard::class);
        $guard->method('isEditable')->willReturn($editable);
        $user = $this->createStub(UserContextInterface::class);
        $user->method('getUserId')->willReturn(5);
        $links = $this->createStub(ProductLinkManagementInterface::class);
        $links->method('getChildren')->willReturn([
            $this->link(['id' => '4', 'sku' => 'priced', 'price' => '2.5000', 'price_type' => '0']),
            $this->link(['id' => '5', 'sku' => 'free', 'price' => '0.0000', 'price_type' => '0']),
        ]);

        return new BundleItemPriceCheck($guard, $user, $links, new PriceRows());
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
