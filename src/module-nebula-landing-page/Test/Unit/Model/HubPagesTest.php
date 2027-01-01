<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Test\Unit\Model;

use PHPUnit\Framework\TestCase;
use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;
use Nebula\LandingPage\Model\HubPages;
use Nebula\LandingPage\Model\PageAvailability;
use Nebula\LandingPage\Model\PageHeading;
use Nebula\LandingPage\Model\ResourceModel\LandingPage\Collection;
use Nebula\LandingPage\Model\ResourceModel\LandingPage\CollectionFactory;
use Nebula\LandingPage\Model\StoreUrlKey;
use Nebula\LandingPage\Model\TargetStoreIds;

class HubPagesTest extends TestCase
{
    private const STORE_ID = 1;

    /**
     * @param int[] $childIds
     * @param LandingPageInterface[] $loaded
     * @param int[] $available page ids PageAvailability answers true for
     */
    private function hubPages(array $childIds, array $loaded, array $available): array
    {
        $collection = $this->createMock(Collection::class);
        $collection->method('addFieldToFilter')->willReturnSelf();
        $collection->method('addStoreFilter')->willReturnSelf();
        $collection->method('getIterator')->willReturn(new \ArrayIterator($loaded));

        $factory = $this->createMock(CollectionFactory::class);
        $factory->method('create')->willReturn($collection);

        $availability = $this->createMock(PageAvailability::class);
        $availability->method('isAvailable')->willReturnCallback(
            static fn (LandingPageInterface $page, int $storeId): bool
                => in_array((int) $page->getPageId(), $available, true)
        );

        $hub = $this->createMock(LandingPageInterface::class);
        $hub->method('getHubPageIds')->willReturn($childIds);

        $hubPages = new HubPages(
            $factory,
            $availability,
            new PageHeading(),
            new StoreUrlKey($this->createMock(TargetStoreIds::class))
        );

        return $hubPages->forPage($hub, self::STORE_ID);
    }

    /**
     * @param array<int, string> $storeUrlKeys
     */
    private function child(
        int $id,
        string $title,
        string $urlKey,
        ?string $description = null,
        ?string $heading = null,
        array $storeUrlKeys = []
    ): LandingPageInterface {
        $page = $this->createMock(LandingPageInterface::class);
        $page->method('getPageId')->willReturn($id);
        $page->method('getTitle')->willReturn($title);
        $page->method('getHeading')->willReturn($heading);
        $page->method('getUrlKey')->willReturn($urlKey);
        $page->method('storeUrlKeyMap')->willReturn($storeUrlKeys);
        $page->method('getMetaDescription')->willReturn($description);

        return $page;
    }

    /**
     * The link text is what shoppers read, so it is the heading and never the internal name.
     */
    public function testAListedPageShowsItsHeadingNotItsInternalName(): void
    {
        $rows = $this->hubPages([3], [$this->child(3, 'Promo test', 'eco', null, 'Eco Week')], [3]);

        self::assertSame('Eco Week', $rows[0]['title']);
    }

    public function testAListedPageLinksToItsKeyInThisStoreView(): void
    {
        $rows = $this->hubPages(
            [3],
            [$this->child(3, 'Eco', 'eco', null, null, [self::STORE_ID => 'eco-nl', 2 => 'eco-de'])],
            [3]
        );

        self::assertSame('eco-nl', $rows[0]['url_key']);
    }

    public function testAPageListingNothingIsNotAHub(): void
    {
        self::assertSame([], $this->hubPages([], [], []));
    }

    public function testListedPagesKeepTheMerchantsOrderRatherThanTheCollectionsOwn(): void
    {
        $rows = $this->hubPages(
            [7, 3, 5],
            [$this->child(3, 'Eco', 'eco'), $this->child(5, 'Bags', 'bags'), $this->child(7, 'Black Friday', 'bf')],
            [3, 5, 7]
        );

        self::assertSame([7, 3, 5], array_column($rows, 'page_id'));
    }

    public function testAChildThatIsNotAvailableRightNowIsNotListed(): void
    {
        $rows = $this->hubPages(
            [3, 5],
            [$this->child(3, 'Eco', 'eco'), $this->child(5, 'Bags', 'bags')],
            [5]
        );

        self::assertSame([5], array_column($rows, 'page_id'));
    }

    public function testAnIdWithNoRowBehindItIsSkippedRatherThanRenderedEmpty(): void
    {
        $rows = $this->hubPages([3, 99], [$this->child(3, 'Eco', 'eco')], [3]);

        self::assertSame([3], array_column($rows, 'page_id'));
    }

    public function testAMissingMetaDescriptionBecomesAnEmptyStringSoTheTemplateCanTestIt(): void
    {
        $rows = $this->hubPages([3], [$this->child(3, 'Eco', 'eco', null)], [3]);

        self::assertSame('', $rows[0]['description']);
    }

    /**
     * @param LandingPageInterface[] $loaded hubs the collection returns, oldest first
     * @param int[] $available page ids PageAvailability answers true for
     * @return array{page_id: int, title: string, url_key: string}|null
     */
    private function parentOf(int $pageId, array $loaded, array $available): ?array
    {
        $collection = $this->createMock(Collection::class);
        $collection->method('addListsPageFilter')->willReturnSelf();
        $collection->method('addStoreFilter')->willReturnSelf();
        $collection->method('getIterator')->willReturn(new \ArrayIterator($loaded));

        $factory = $this->createMock(CollectionFactory::class);
        $factory->method('create')->willReturn($collection);

        $availability = $this->createMock(PageAvailability::class);
        $availability->method('isAvailable')->willReturnCallback(
            static fn (LandingPageInterface $page, int $storeId): bool
                => in_array((int) $page->getPageId(), $available, true)
        );

        $hubPages = new HubPages(
            $factory,
            $availability,
            new PageHeading(),
            new StoreUrlKey($this->createMock(TargetStoreIds::class))
        );

        return $hubPages->parentOf($this->child($pageId, 'Child', 'child'), self::STORE_ID);
    }

    public function testEveryListingHubIsNamedWhateverItsStateOrStore(): void
    {
        $collection = $this->createMock(Collection::class);
        $collection->expects(self::once())->method('addListsPageFilter')->with(9)->willReturnSelf();
        $collection->expects(self::never())->method('addStoreFilter');
        $collection->method('getAllIds')->willReturn(['2', '4']);

        $factory = $this->createMock(CollectionFactory::class);
        $factory->method('create')->willReturn($collection);

        $hubPages = new HubPages(
            $factory,
            $this->createMock(PageAvailability::class),
            new PageHeading(),
            new StoreUrlKey($this->createMock(TargetStoreIds::class))
        );

        self::assertSame([2, 4], $hubPages->listingIds($this->child(9, 'Child', 'child')));
    }

    public function testTheParentIsTheOldestLiveHub(): void
    {
        $parent = $this->parentOf(
            9,
            [$this->child(2, 'Old', 'old'), $this->child(4, 'Sale', 'sale', null, 'Big Sale')],
            [4]
        );

        self::assertSame(['page_id' => 4, 'title' => 'Big Sale', 'url_key' => 'sale'], $parent);
    }

    public function testAPageListingItselfIsNotItsOwnParent(): void
    {
        self::assertNull($this->parentOf(9, [$this->child(9, 'Self', 'self')], [9]));
    }

    public function testNoHubMeansNoParent(): void
    {
        self::assertNull($this->parentOf(9, [], []));
    }
}
