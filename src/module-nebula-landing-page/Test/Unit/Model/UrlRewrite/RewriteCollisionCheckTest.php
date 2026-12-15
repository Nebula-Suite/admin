<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Test\Unit\Model\UrlRewrite;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Api\StoreRepositoryInterface;
use Magento\UrlRewrite\Model\UrlFinderInterface;
use Magento\UrlRewrite\Service\V1\Data\UrlRewrite;
use Nebula\LandingPage\Model\ResourceModel\LandingPage as LandingPageResource;
use Nebula\LandingPage\Model\UrlRewrite\RewriteCollisionCheck;
use PHPUnit\Framework\TestCase;

/**
 * The refusal names the store view the way the admin knows it, not by its numeric id.
 */
class RewriteCollisionCheckTest extends TestCase
{
    private function check(?StoreInterface $store, bool $categoryHolds = true, ?int $holder = null): RewriteCollisionCheck
    {
        $existing = null;
        if ($categoryHolds) {
            $existing = $this->createMock(UrlRewrite::class);
            $existing->method('getEntityType')->willReturn('category');
            $existing->method('getEntityId')->willReturn(4);
        }

        $finder = $this->createMock(UrlFinderInterface::class);
        $finder->method('findOneByData')->willReturn($existing);

        $pages = $this->createMock(LandingPageResource::class);
        $pages->method('findOtherPageUsingKey')->willReturn($holder);

        $stores = $this->createMock(StoreRepositoryInterface::class);
        if ($store === null) {
            $stores->method('getById')->willThrowException(new NoSuchEntityException());
        } else {
            $stores->method('getById')->willReturn($store);
        }

        return new RewriteCollisionCheck($finder, $stores, $pages);
    }

    public function testTheMessageNamesTheStoreView(): void
    {
        $store = $this->createMock(StoreInterface::class);
        $store->method('getName')->willReturn('Beauty');

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('used by a category in store view "Beauty".');

        $this->check($store)->assertFree('summer-sale', 1, 9);
    }

    public function testAnUnknownStoreFallsBackToItsId(): void
    {
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('in store view "7".');

        $this->check(null)->assertFree('summer-sale', 7, 9);
    }

    public function testADisabledLandingPageStillOwnsItsKey(): void
    {
        $store = $this->createMock(StoreInterface::class);
        $store->method('getName')->willReturn('Beauty');

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('used by a landing page in store view "Beauty".');

        $this->check($store, false, 3)->assertFree('x', 1, 9);
    }

    public function testAFreeKeyPasses(): void
    {
        $this->check(null, false)->assertFree('x', 1, 9);
        $this->addToAssertionCount(1);
    }
}
