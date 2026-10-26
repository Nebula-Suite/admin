<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Test\Unit\Model;

use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;
use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;
use Nebula\LandingPage\Model\CanonicalUrl;
use Nebula\LandingPage\Model\StoreUrlKey;
use Nebula\LandingPage\Model\TargetStoreIds;

class CanonicalUrlTest extends TestCase
{
    private CanonicalUrl $canonical;

    protected function setUp(): void
    {
        $store = $this->createMock(Store::class);
        $store->method('getBaseUrl')->willReturn('https://example.test/');
        $store->method('getId')->willReturn(2);

        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $this->canonical = new CanonicalUrl(
            $storeManager,
            new StoreUrlKey($this->createMock(TargetStoreIds::class))
        );
    }

    /**
     * @param array<int, string> $storeUrlKeys
     */
    private function page(string $mode, ?string $custom = null, array $storeUrlKeys = []): LandingPageInterface
    {
        $page = $this->createMock(LandingPageInterface::class);
        $page->method('getCanonicalMode')->willReturn($mode);
        $page->method('getCanonicalUrl')->willReturn($custom);
        $page->method('getUrlKey')->willReturn('black-friday');
        $page->method('storeUrlKeyMap')->willReturn($storeUrlKeys);

        return $page;
    }

    public function testSelfUsesTheKeyOfTheCurrentStoreView(): void
    {
        self::assertSame(
            'https://example.test/zwarte-vrijdag',
            $this->canonical->for(
                $this->page(LandingPageInterface::CANONICAL_SELF, null, [1 => 'black-friday', 2 => 'zwarte-vrijdag'])
            )
        );
    }

    public function testSelfPointsAtThisPage(): void
    {
        self::assertSame(
            'https://example.test/black-friday',
            $this->canonical->for($this->page(LandingPageInterface::CANONICAL_SELF))
        );
    }

    public function testNoneEmitsNoTag(): void
    {
        self::assertNull($this->canonical->for($this->page(LandingPageInterface::CANONICAL_NONE)));
    }

    public function testCustomUsesTheGivenUrl(): void
    {
        self::assertSame(
            'https://example.test/other',
            $this->canonical->for($this->page(LandingPageInterface::CANONICAL_CUSTOM, 'https://example.test/other'))
        );
    }

    /**
     * Custom with nothing filled in must not emit an empty canonical, which tells a crawler the
     * page canonicalises to the site root.
     */
    public function testCustomWithNoUrlEmitsNoTagRatherThanAnEmptyOne(): void
    {
        self::assertNull($this->canonical->for($this->page(LandingPageInterface::CANONICAL_CUSTOM, '')));
    }
}
