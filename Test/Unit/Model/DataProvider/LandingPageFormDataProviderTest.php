<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Test\Unit\Model\DataProvider;

use PHPUnit\Framework\TestCase;
use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;
use Nebula\LandingPage\Api\V1\LandingPageRepositoryInterface;
use Nebula\LandingPage\Model\CampaignTime;
use Nebula\LandingPage\Model\OgImage;
use Nebula\LandingPage\Model\DataProvider\LandingPageFormDataProvider;

class LandingPageFormDataProviderTest extends TestCase
{
    /**
     * Prefilling the title would make the next save store it as the heading, and a rename of the
     * internal name would then stop reaching the storefront.
     */
    public function testAnEmptyHeadingStaysEmptyInTheForm(): void
    {
        $page = $this->createMock(LandingPageInterface::class);
        $page->method('getTitle')->willReturn('Internal name');
        $page->method('getHeading')->willReturn(null);
        $page->method('getStoreIds')->willReturn([0]);
        $repository = $this->createMock(LandingPageRepositoryInterface::class);
        $repository->method('getById')->willReturn($page);

        $data = (new LandingPageFormDataProvider(
            $repository,
            $this->createMock(CampaignTime::class),
            $this->createStub(OgImage::class)
        ))->getData([], ['entityId' => 5]);

        self::assertSame('', $data[LandingPageInterface::HEADING]);
        self::assertSame('Internal name', $data[LandingPageInterface::TITLE]);
    }

    public function testAStoredHeadingIsShownAsIs(): void
    {
        $page = $this->createMock(LandingPageInterface::class);
        $page->method('getHeading')->willReturn('Black Friday');
        $page->method('getStoreIds')->willReturn([0]);
        $repository = $this->createMock(LandingPageRepositoryInterface::class);
        $repository->method('getById')->willReturn($page);

        $data = (new LandingPageFormDataProvider(
            $repository,
            $this->createMock(CampaignTime::class),
            $this->createStub(OgImage::class)
        ))->getData([], ['entityId' => 5]);

        self::assertSame('Black Friday', $data[LandingPageInterface::HEADING]);
    }

    /**
     * A view following the default key shows an empty input, so changing the default later still
     * moves it. Only a view with its own key shows that key.
     */
    public function testOnlyStoreViewsWithTheirOwnKeyAreFilledIn(): void
    {
        $page = $this->createMock(LandingPageInterface::class);
        $page->method('getUrlKey')->willReturn('black-friday');
        $page->method('getStoreIds')->willReturn([1, 2]);
        $page->method('storeUrlKeyMap')->willReturn([1 => 'zwarte-vrijdag', 2 => 'black-friday']);
        $repository = $this->createMock(LandingPageRepositoryInterface::class);
        $repository->method('getById')->willReturn($page);

        $data = (new LandingPageFormDataProvider(
            $repository,
            $this->createMock(CampaignTime::class),
            $this->createStub(OgImage::class)
        ))->getData([], ['entityId' => 5]);

        self::assertSame([1 => 'zwarte-vrijdag'], $data[LandingPageInterface::STORE_URL_KEYS]);
    }
}
