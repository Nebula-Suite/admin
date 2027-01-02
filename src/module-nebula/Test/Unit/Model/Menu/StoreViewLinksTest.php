<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit\Model\Menu;

use Magento\Framework\Url\EncoderInterface;
use Magento\Store\Model\Group;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Store\Model\Website;
use Nebula\Core\Model\Menu\StoreViewLinks;
use PHPUnit\Framework\TestCase;

class StoreViewLinksTest extends TestCase
{
    public function testOneActiveStoreViewGivesNothingToChoose(): void
    {
        $links = $this->links([$this->view('nl'), $this->view('off', active: false)]);

        $this->assertSame([], $links->getGroups());
    }

    public function testViewsWithTheirOwnAddressLinkToIt(): void
    {
        $groups = $this->links([
            $this->view('nl', url: 'https://nl.test/'),
            $this->view('de', url: 'https://de.test/'),
        ])->getGroups();

        $this->assertSame([[
            'label' => '',
            'views' => [
                ['code' => 'nl', 'name' => 'View nl', 'url' => 'https://nl.test/'],
                ['code' => 'de', 'name' => 'View de', 'url' => 'https://de.test/'],
            ],
        ]], $groups);
    }

    public function testViewsOnOneAddressGoThroughTheStoreSwitcher(): void
    {
        $groups = $this->links([$this->view('nl'), $this->view('de')])->getGroups();

        $this->assertSame(
            'https://shop.test/stores/store/switch/?___store=de&___from_store=de&uenc=encoded',
            $groups[0]['views'][1]['url']
        );
    }

    public function testGroupsAreNamedByWebsiteAndByStoreWhereAWebsiteHasSeveral(): void
    {
        $groups = $this->links([
            $this->view('a', group: 1, website: 1),
            $this->view('b', group: 2, website: 2),
            $this->view('c', group: 3, website: 2),
        ])->getGroups();

        $this->assertSame(['Website 1', 'Website 2: Store 2', 'Website 2: Store 3'], array_column($groups, 'label'));
    }

    public function testViewsFollowTheirSortOrderWithinAStore(): void
    {
        $groups = $this->links([
            $this->view('a', group: 1, sortOrder: 10),
            $this->view('b', group: 2, sortOrder: 0),
            $this->view('c', group: 1, sortOrder: 1),
            $this->view('d', group: 1, sortOrder: 10),
        ])->getGroups();

        $this->assertSame(['c', 'a', 'd'], array_column($groups[0]['views'], 'code'));
        $this->assertSame(['b'], array_column($groups[1]['views'], 'code'));
    }

    public function testTheStateKeyFollowsNamesAndStatus(): void
    {
        $key = $this->links([$this->view('a'), $this->view('b')])->getStateKey();

        $this->assertSame($key, $this->links([$this->view('a'), $this->view('b')])->getStateKey());
        $this->assertNotSame($key, $this->links([$this->view('a'), $this->view('b', name: 'New')])->getStateKey());
        $this->assertNotSame($key, $this->links([$this->view('a'), $this->view('b', active: false)])->getStateKey());
    }

    /**
     * @param list<Store> $views
     */
    private function links(array $views): StoreViewLinks
    {
        $manager = $this->createStub(StoreManagerInterface::class);
        $manager->method('getStores')->willReturn($views);
        $manager->method('getWebsite')->willReturnCallback(function (int $id): Website {
            $website = $this->createStub(Website::class);
            $website->method('getName')->willReturn('Website ' . $id);

            return $website;
        });
        $manager->method('getGroup')->willReturnCallback(function (string $id): Group {
            $group = $this->createStub(Group::class);
            $group->method('getName')->willReturn('Store ' . $id);

            return $group;
        });
        $encoder = $this->createStub(EncoderInterface::class);
        $encoder->method('encode')->willReturn('encoded');

        return new StoreViewLinks($manager, $encoder);
    }

    private function view(
        string $code,
        string $url = 'https://shop.test/',
        int $group = 1,
        int $website = 1,
        bool $active = true,
        ?string $name = null,
        int $sortOrder = 0
    ): Store {
        $view = $this->createStub(Store::class);
        $view->method('getCode')->willReturn($code);
        $view->method('getName')->willReturn($name ?? 'View ' . $code);
        $view->method('getIsActive')->willReturn($active);
        $view->method('getStoreGroupId')->willReturn($group);
        $view->method('getWebsiteId')->willReturn($website);
        $view->method('getBaseUrl')->willReturn($url);
        $view->method('getData')->willReturnMap([['sort_order', null, $sortOrder]]);

        return $view;
    }
}
