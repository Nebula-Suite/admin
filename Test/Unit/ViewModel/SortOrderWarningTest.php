<?php

declare(strict_types=1);

namespace Nebula\Merchandiser\Test\Unit\ViewModel;

use Magento\Backend\Model\UrlInterface;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\CategoryFactory;
use Magento\Framework\App\RequestInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Component\Model\BaseCurrencySymbol;
use Nebula\Merchandiser\Api\V1\StoreOrderInterface;
use PHPUnit\Framework\TestCase;
use Nebula\Merchandiser\Model\Assignment\Reader;
use Nebula\Merchandiser\Model\Preference\UserPreferences;
use Nebula\Merchandiser\Model\Strategy\LockedStrategies;
use Nebula\Merchandiser\Model\Strategy\StrategyPool;
use Nebula\Merchandiser\ViewModel\Merchandiser;

/**
 * Manual position only reaches a shopper when the listing actually sorts by
 * Position. Nobody warns about this, and it is the most common way an
 * afternoon of merchandising becomes invisible.
 */
class SortOrderWarningTest extends TestCase
{
    public function testNoWarningWhenTheCategorySortsByPosition(): void
    {
        self::assertNull($this->warningFor('position', 'position,name,price'));
    }

    /**
     * An empty `available_sort_by` means "use the config default", which
     * includes position. Treating empty as "position is unavailable" would put
     * a warning on most categories in a stock install and train people to
     * ignore it.
     */
    public function testNoWarningWhenAvailableSortByIsEmpty(): void
    {
        self::assertNull($this->warningFor('position', ''));
    }

    public function testWarnsWhenPositionIsAvailableButNotTheDefault(): void
    {
        self::assertSame(
            ['sortBy' => 'price', 'positionAvailable' => true],
            $this->warningFor('price', 'position,price')
        );
    }

    /**
     * The worst case, and the one worth shouting about: no shopper can ever
     * choose Position, so the order set here is unreachable.
     */
    public function testWarnsHardestWhenPositionIsNotEvenOnOffer(): void
    {
        self::assertSame(
            ['sortBy' => 'price', 'positionAvailable' => false],
            $this->warningFor('price', 'name,price')
        );
    }

    public function testAnUnsetDefaultCountsAsPosition(): void
    {
        self::assertNull($this->warningFor(null, 'position,name'));
    }

    public function testAvailableSortByIsAcceptedAsAnArrayToo(): void
    {
        self::assertSame(
            ['sortBy' => 'name', 'positionAvailable' => false],
            $this->warningFor('name', ['name', 'price'])
        );
    }

    public function testNoCategoryMeansNoWarningRatherThanAnError(): void
    {
        self::assertNull($this->viewModel(null)->getSortOrderWarning());
    }

    /**
     * @param array<int, string>|string|null $availableSortBy
     * @return array{sortBy: string, positionAvailable: bool}|null
     */
    private function warningFor(?string $defaultSortBy, array|string $availableSortBy): ?array
    {
        $category = $this->createStub(Category::class);
        $category->method('getId')->willReturn(8);
        $category->method('getData')->willReturnCallback(
            static fn (string $key) => match ($key) {
                'default_sort_by' => $defaultSortBy,
                'available_sort_by' => $availableSortBy,
                default => null,
            }
        );

        return $this->viewModel($category)->getSortOrderWarning();
    }

    private function viewModel(?Category $category): Merchandiser
    {
        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturnCallback(
            static fn (string $key, $default = null) => $key === 'id' ? 8 : ($default ?? 0)
        );

        $factory = $this->createStub(CategoryFactory::class);
        if ($category === null) {
            $empty = $this->createStub(Category::class);
            $empty->method('getId')->willReturn(null);
            $empty->method('setStoreId')->willReturnSelf();
            $empty->method('load')->willReturnSelf();
            $factory->method('create')->willReturn($empty);
        } else {
            $category->method('setStoreId')->willReturnSelf();
            $category->method('load')->willReturnSelf();
            $factory->method('create')->willReturn($category);
        }

        return new Merchandiser(
            $request,
            $factory,
            $this->createStub(Reader::class),
            $this->createStub(UserPreferences::class),
            $this->createStub(StrategyPool::class),
            $this->createStub(UrlInterface::class),
            $this->createStub(LockedStrategies::class),
            $this->createStub(BaseCurrencySymbol::class),
            $this->createStub(StoreOrderInterface::class),
            $this->createStub(StoreManagerInterface::class)
        );
    }
}
