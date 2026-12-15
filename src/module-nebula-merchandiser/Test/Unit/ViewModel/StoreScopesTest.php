<?php

declare(strict_types=1);

namespace Nebula\Merchandiser\Test\Unit\ViewModel;

use Magento\Backend\Model\UrlInterface;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\CategoryFactory;
use Magento\Framework\App\RequestInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Component\Model\BaseCurrencySymbol;
use Nebula\Merchandiser\Api\V1\StoreOrderInterface;
use Nebula\Merchandiser\Model\Assignment\Reader;
use Nebula\Merchandiser\Model\Preference\UserPreferences;
use Nebula\Merchandiser\Model\Strategy\LockedStrategies;
use Nebula\Merchandiser\Model\Strategy\StrategyPool;
use Nebula\Merchandiser\ViewModel\Merchandiser;
use PHPUnit\Framework\TestCase;

/**
 * The store view switcher appears only where a store view can have an order of
 * its own, so a free install's merchandiser looks exactly as it did before.
 */
class StoreScopesTest extends TestCase
{
    public function testTheSwitcherListsTheDefaultOrderThenEveryStoreViewWithItsMarker(): void
    {
        self::assertSame([
            ['id' => 0, 'label' => 'Default order', 'url' => 'index/8/0', 'own' => false, 'current' => false],
            ['id' => 1, 'label' => 'English', 'url' => 'index/8/1', 'own' => false, 'current' => false],
            ['id' => 2, 'label' => 'Deutsch', 'url' => 'index/8/2', 'own' => true, 'current' => true],
        ], $this->viewModel(supported: true, singleStore: false)->getStoreScopes());
    }

    public function testNoSwitcherWithoutStoreOrders(): void
    {
        self::assertSame([], $this->viewModel(supported: false, singleStore: false)->getStoreScopes());
    }

    public function testNoSwitcherOnASingleStoreShop(): void
    {
        self::assertSame([], $this->viewModel(supported: true, singleStore: true)->getStoreScopes());
    }

    private function viewModel(bool $supported, bool $singleStore): Merchandiser
    {
        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturnCallback(
            static fn (string $key, $default = null) => match ($key) {
                'id' => 8,
                'store' => 2,
                default => $default,
            }
        );

        $category = $this->createStub(Category::class);
        $category->method('getId')->willReturn(8);
        $category->method('setStoreId')->willReturnSelf();
        $category->method('load')->willReturnSelf();
        $factory = $this->createStub(CategoryFactory::class);
        $factory->method('create')->willReturn($category);

        $reader = $this->createStub(Reader::class);
        $reader->method('storesWithOwnOrder')->willReturn([2]);

        $url = $this->createStub(UrlInterface::class);
        $url->method('getUrl')->willReturnCallback(
            static fn (string $route, array $params = []): string => 'index/' . $params['id'] . '/' . $params['store']
        );

        $storeOrder = $this->createStub(StoreOrderInterface::class);
        $storeOrder->method('isSupported')->willReturn($supported);

        $stores = $this->createStub(StoreManagerInterface::class);
        $stores->method('isSingleStoreMode')->willReturn($singleStore);
        $stores->method('getStores')->willReturn([
            1 => $this->store(1, 'English'),
            2 => $this->store(2, 'Deutsch'),
        ]);

        return new Merchandiser(
            $request,
            $factory,
            $reader,
            $this->createStub(UserPreferences::class),
            $this->createStub(StrategyPool::class),
            $url,
            $this->createStub(LockedStrategies::class),
            $this->createStub(BaseCurrencySymbol::class),
            $storeOrder,
            $stores
        );
    }

    private function store(int $id, string $name): StoreInterface
    {
        $store = $this->createStub(StoreInterface::class);
        $store->method('getId')->willReturn($id);
        $store->method('getName')->willReturn($name);

        return $store;
    }
}
