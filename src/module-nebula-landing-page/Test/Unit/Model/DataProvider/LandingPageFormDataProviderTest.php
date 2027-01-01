<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Test\Unit\Model\DataProvider;

use Magento\Framework\App\Request\DataPersistorInterface;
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
            $this->createStub(OgImage::class),
            $this->createStub(DataPersistorInterface::class)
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
            $this->createStub(OgImage::class),
            $this->createStub(DataPersistorInterface::class)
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
            $this->createStub(OgImage::class),
            $this->createStub(DataPersistorInterface::class)
        ))->getData([], ['entityId' => 5]);

        self::assertSame([1 => 'zwarte-vrijdag'], $data[LandingPageInterface::STORE_URL_KEYS]);
    }

    public function testANewPageGetsTheRefusedInputBackOnce(): void
    {
        $data = $this->restore(
            ['page_id' => 0, 'title' => 'Typed', 'content' => '<p>Body</p>', 'sku_list' => ['A', 'B']],
            []
        );

        self::assertSame('Typed', $data['title']);
        self::assertSame('<p>Body</p>', $data['content']);
        self::assertSame("A\nB", $data['sku_list']);
    }

    public function testEmptiedPickersStayEmptyOverTheStoredPage(): void
    {
        $data = $this->restore(['page_id' => 5, 'title' => 'Typed'], ['entityId' => 5]);

        self::assertSame('Typed', $data['title']);
        self::assertSame([], $data['store_id']);
        self::assertSame([], $data['hub_page_ids']);
        self::assertSame('', $data['sku_list']);
    }

    public function testInputOfAnotherPageIsDropped(): void
    {
        self::assertSame([], $this->restore(['page_id' => 9, 'title' => 'Other'], []));
    }

    public function testCampaignDatesComeBackInTheFormatTheFieldReads(): void
    {
        $campaignTime = $this->createMock(CampaignTime::class);
        $campaignTime->method('toUtc')->willReturn('2026-03-04 12:00:00');
        $campaignTime->method('toStoreTime')->willReturn('2026-03-04 13:00:00');

        $data = $this->restore(['page_id' => 0, 'active_from' => '04-03-2026 13:00'], [], $campaignTime);

        self::assertSame('2026-03-04 13:00:00', $data['active_from']);
    }

    /**
     * @param array<string, mixed> $post
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    private function restore(array $post, array $params, ?CampaignTime $campaignTime = null): array
    {
        $page = $this->createStub(LandingPageInterface::class);
        $page->method('getStoreIds')->willReturn([1]);
        $page->method('getSkuList')->willReturn('STORED');
        $page->method('getHubPageIds')->willReturn([2]);
        $repository = $this->createStub(LandingPageRepositoryInterface::class);
        $repository->method('getById')->willReturn($page);
        $persistor = $this->createMock(DataPersistorInterface::class);
        $persistor->method('get')->with('nebula_landing_page')->willReturn($post);
        $persistor->expects($this->once())->method('clear')->with('nebula_landing_page');

        return (new LandingPageFormDataProvider(
            $repository,
            $campaignTime ?? $this->createStub(CampaignTime::class),
            $this->createStub(OgImage::class),
            $persistor
        ))->getData([], $params);
    }
}
