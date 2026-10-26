<?php

declare(strict_types=1);

namespace Nebula\EmailTemplateEditor\Test\Unit\Model\Store;

use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Store\Model\Website;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Nebula\EmailTemplateEditor\Model\Store\PreviewStoreList;
use RuntimeException;

class PreviewStoreListTest extends TestCase
{
    private StoreManagerInterface&MockObject $storeManager;
    private PreviewStoreList $list;

    protected function setUp(): void
    {
        $this->storeManager = $this->createMock(StoreManagerInterface::class);
        $this->list = new PreviewStoreList($this->storeManager);
    }

    private function store(int $id, string $name, bool $active, string $websiteName = 'Main'): Store&MockObject
    {
        $website = $this->createMock(Website::class);
        $website->method('getName')->willReturn($websiteName);

        $store = $this->createMock(Store::class);
        $store->method('getId')->willReturn($id);
        $store->method('getName')->willReturn($name);
        $store->method('getIsActive')->willReturn($active);
        $store->method('getWebsite')->willReturn($website);

        return $store;
    }

    /** @param array<int, Store&MockObject> $stores */
    private function withStores(array $stores, int $websites = 1, ?int $defaultId = null): void
    {
        $this->storeManager->method('getStores')->willReturn($stores);
        $this->storeManager->method('getWebsites')->willReturn(
            array_fill(0, $websites, $this->createMock(Website::class))
        );
        if ($defaultId !== null) {
            $default = $this->store($defaultId, 'Default', true);
            $this->storeManager->method('getDefaultStoreView')->willReturn($default);
        } else {
            $this->storeManager->method('getDefaultStoreView')->willReturn(null);
        }
    }

    public function testStoresFiltersInactiveViewsAndKeepsBareLabelsOnASingleWebsite(): void
    {
        $this->withStores([
            $this->store(1, 'Default Store View', true),
            $this->store(2, 'Old Outlet', false),
            $this->store(3, 'B2B', true),
        ]);

        self::assertSame(
            [
                ['id' => 1, 'label' => 'Default Store View'],
                ['id' => 3, 'label' => 'B2B'],
            ],
            $this->list->stores()
        );
    }

    public function testStoresDisambiguatesLabelsByWebsiteWhenMoreThanOneExists(): void
    {
        $this->withStores([
            $this->store(1, 'Default Store View', true, 'EU Site'),
            $this->store(4, 'Default Store View', true, 'US Site'),
        ], websites: 2);

        self::assertSame(
            [
                ['id' => 1, 'label' => 'EU Site — Default Store View'],
                ['id' => 4, 'label' => 'US Site — Default Store View'],
            ],
            $this->list->stores()
        );
    }

    public function testResolveReturnsTheRequestedIdWhenItIsAListedActiveView(): void
    {
        $this->withStores([
            $this->store(1, 'Default Store View', true),
            $this->store(3, 'B2B', true),
        ], defaultId: 1);

        self::assertSame(3, $this->list->resolveStoreId('3'));
    }

    /**
     * The Design page fataled in developer mode (blank content in production)
     * on a deleted/bogus ?store= — resolving config against a nonexistent
     * store id throws NoSuchEntityException inside the scope resolver. Every
     * unresolvable shape must land on the default store view instead.
     *
     */
    #[DataProvider('unresolvableRequests')]
    public function testResolveFallsBackToTheDefaultStoreViewForUnresolvableRequests(mixed $requested): void
    {
        $this->withStores([
            $this->store(1, 'Default Store View', true),
            $this->store(2, 'Old Outlet', false),
            $this->store(3, 'B2B', true),
        ], defaultId: 1);

        self::assertSame(1, $this->list->resolveStoreId($requested));
    }

    /** @return array<string, array{mixed}> */
    public static function unresolvableRequests(): array
    {
        return [
            'absent (null)' => [null],
            'empty string' => [''],
            'non-numeric garbage' => ['drop-table'],
            'deleted store id' => ['999999'],
            'inactive store id' => ['2'],
            'admin store id' => ['0'],
        ];
    }

    public function testResolveFallsBackToTheFirstListedViewWhenNoDefaultStoreViewExists(): void
    {
        $this->withStores([
            $this->store(7, 'Only Store', true),
        ]);

        self::assertSame(7, $this->list->resolveStoreId('12345'));
    }

    public function testDefaultStoreIdSurvivesAThrowingDefaultStoreViewLookup(): void
    {
        $this->storeManager->method('getStores')->willReturn([$this->store(7, 'Only Store', true)]);
        $this->storeManager->method('getWebsites')->willReturn([$this->createMock(Website::class)]);
        $this->storeManager->method('getDefaultStoreView')
            ->willThrowException(new RuntimeException('no default group'));

        self::assertSame(7, $this->list->defaultStoreId());
    }
}
