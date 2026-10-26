<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Test\Unit\Model;

use Magento\Framework\Model\Context;
use Magento\Framework\Registry;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Api\StoreRepositoryInterface;
use PHPUnit\Framework\TestCase;
use Nebula\LandingPage\Model\LandingPage;
use Nebula\LandingPage\Model\StoreUrlKey;
use Nebula\LandingPage\Model\TargetStoreIds;

/**
 * The URL key a page answers to in one store view, and how the views get theirs on save.
 */
class StoreUrlKeyTest extends TestCase
{
    /**
     * @param int[] $storeViewIds every store view the install has, the admin scope included
     */
    private function resolver(array $storeViewIds = [0, 1, 2]): StoreUrlKey
    {
        $stores = [];
        foreach ($storeViewIds as $id) {
            $store = $this->createMock(StoreInterface::class);
            $store->method('getId')->willReturn($id);
            $stores[] = $store;
        }

        $repository = $this->createMock(StoreRepositoryInterface::class);
        $repository->method('getList')->willReturn($stores);

        return new StoreUrlKey(new TargetStoreIds($repository));
    }

    /**
     * The real entity, minus the resource model binding _init() needs the ObjectManager for.
     */
    private function page(string $urlKey, array $storeIds): LandingPage
    {
        $page = new class (
            $this->createMock(Context::class),
            $this->createMock(Registry::class)
        ) extends LandingPage {
            protected function _construct(): void
            {
            }
        };

        $page->setUrlKey($urlKey);
        $page->setStoreIds($storeIds);

        return $page;
    }

    public function testAStoreViewWithItsOwnKeyUsesIt(): void
    {
        $page = $this->page('black-friday', [0]);
        $page->replaceStoreUrlKeyMap([1 => 'black-friday', 2 => 'zwarte-vrijdag']);

        self::assertSame('zwarte-vrijdag', $this->resolver()->for($page, 2));
    }

    /**
     * A store view created after the page was saved has no row, and must still route the page.
     */
    public function testAStoreViewWithoutAKeyFallsBackToTheDefault(): void
    {
        $page = $this->page('black-friday', [0]);
        $page->replaceStoreUrlKeyMap([1 => 'black-friday']);

        self::assertSame('black-friday', $this->resolver()->for($page, 7));
    }

    public function testFillGivesEveryStoreViewTheDefaultWhenAssignedToAll(): void
    {
        $page = $this->page('black-friday', [0]);

        $this->resolver()->fill($page);

        self::assertSame([1 => 'black-friday', 2 => 'black-friday'], $page->storeUrlKeyMap());
    }

    public function testFillCoversOnlyTheAssignedStoreViews(): void
    {
        $page = $this->page('black-friday', [2]);

        $this->resolver()->fill($page);

        self::assertSame([2 => 'black-friday'], $page->storeUrlKeyMap());
    }

    /**
     * A script that changes only the url_key must not leave the store views routing the old one.
     */
    public function testFillReplacesKeysLoadedFromAnEarlierSave(): void
    {
        $page = $this->page('cyber-monday', [1]);
        $page->setOrigData('url_key', 'black-friday');
        $page->replaceStoreUrlKeyMap([1 => 'black-friday', 2 => 'black-friday']);

        $this->resolver()->fill($page);

        self::assertSame([1 => 'cyber-monday'], $page->storeUrlKeyMap());
    }

    public function testFillKeepsAStoreViewsOwnKey(): void
    {
        $page = $this->page('black-friday', [0]);
        $page->setOrigData('url_key', 'black-friday');
        $page->replaceStoreUrlKeyMap([1 => 'black-friday', 2 => 'zwarte-vrijdag']);

        $this->resolver()->fill($page);

        self::assertSame([1 => 'black-friday', 2 => 'zwarte-vrijdag'], $page->storeUrlKeyMap());
    }

    /**
     * The views that carried the old default follow the new one, a view with its own key stays.
     */
    public function testFillMovesOnlyTheViewsThatFollowedTheDefault(): void
    {
        $page = $this->page('cyber-monday', [0]);
        $page->setOrigData('url_key', 'black-friday');
        $page->replaceStoreUrlKeyMap([1 => 'black-friday', 2 => 'zwarte-vrijdag']);

        $this->resolver()->fill($page);

        self::assertSame([1 => 'cyber-monday', 2 => 'zwarte-vrijdag'], $page->storeUrlKeyMap());
    }

    /**
     * A page saved without being loaded first has no previous default to compare against, so
     * every key it carries counts as the view's own.
     */
    public function testFillKeepsKeysOnAPageThatWasNotLoaded(): void
    {
        $page = $this->page('cyber-monday', [0]);
        $page->replaceStoreUrlKeyMap([2 => 'zwarte-vrijdag']);

        $this->resolver()->fill($page);

        self::assertSame([1 => 'cyber-monday', 2 => 'zwarte-vrijdag'], $page->storeUrlKeyMap());
    }

    public function testFillDropsTheKeyOfAStoreViewThePageNoLongerTargets(): void
    {
        $page = $this->page('black-friday', [1]);
        $page->setOrigData('url_key', 'black-friday');
        $page->replaceStoreUrlKeyMap([1 => 'black-friday', 2 => 'zwarte-vrijdag']);

        $this->resolver()->fill($page);

        self::assertSame([1 => 'black-friday'], $page->storeUrlKeyMap());
    }

    public function testAPageWithoutAKeyGetsNoRows(): void
    {
        $page = $this->page('', [0]);

        $this->resolver()->fill($page);

        self::assertSame([], $page->storeUrlKeyMap());
    }
}
