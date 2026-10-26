<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Test\Unit\Plugin;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\InputException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Filter\TranslitUrl;
use Magento\Framework\Model\Context;
use Magento\Framework\Phrase;
use Magento\Framework\Registry;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Nebula\LandingPage\Api\V1\LandingPageRepositoryInterface;
use Nebula\LandingPage\Model\CampaignTime;
use Nebula\LandingPage\Model\Data\StoreUrlKey;
use Nebula\LandingPage\Model\LandingPage;
use Nebula\LandingPage\Model\LandingPageFactory;
use Nebula\LandingPage\Model\OgImage;
use Nebula\LandingPage\Model\SavePayload;
use Nebula\LandingPage\Model\UrlKey;
use Nebula\LandingPage\Plugin\PrepareApiSave;
use PHPUnit\Framework\TestCase;

class PrepareApiSaveTest extends TestCase
{
    private LandingPageRepositoryInterface $repository;
    private LandingPageFactory $pageFactory;
    private OgImage $ogImage;
    private PrepareApiSave $plugin;

    protected function setUp(): void
    {
        $this->repository = $this->createMock(LandingPageRepositoryInterface::class);
        $this->pageFactory = $this->createMock(LandingPageFactory::class);
        $this->ogImage = $this->createMock(OgImage::class);
        $this->plugin = new PrepareApiSave(
            $this->pageFactory,
            new SavePayload(
                new UrlKey(new TranslitUrl($this->createMock(ScopeConfigInterface::class))),
                new CampaignTime($this->createMock(TimezoneInterface::class)),
                $this->createStub(OgImage::class)
            ),
            $this->ogImage
        );
    }

    /**
     * @param array<string, mixed> $data
     * @return LandingPage
     */
    private function page(array $data = []): LandingPage
    {
        $page = new class (
            $this->createMock(Context::class),
            $this->createMock(Registry::class)
        ) extends LandingPage {
            protected function _construct(): void
            {
            }
        };

        return $page->setData($data);
    }

    public function testAPartialUpdateKeepsEveryUnsentField(): void
    {
        $stored = $this->page([
            'page_id' => 4,
            'title' => 'Summer',
            'url_key' => 'summer',
            'meta_title' => 'Summer deals',
            'store_ids' => [1, 2],
            'hub_page_ids' => [9],
            'active_from' => '2026-06-01 00:00:00',
        ]);
        $this->repository->method('getById')->with(4)->willReturn($stored);

        [$saved] = $this->plugin->beforeSave($this->repository, $this->page(['page_id' => 4, 'heading' => 'Hot']));

        self::assertSame($stored, $saved);
        self::assertSame('Hot', $saved->getHeading());
        self::assertSame('Summer deals', $saved->getMetaTitle());
        self::assertSame('summer', $saved->getUrlKey());
        self::assertSame([1, 2], $saved->getStoreIds());
        self::assertSame([9], $saved->getHubPageIds());
        self::assertSame('2026-06-01 00:00:00', $saved->getActiveFrom());
    }

    public function testAnUnknownIdIsNotFoundAndNotACreate(): void
    {
        $this->repository->method('getById')->willThrowException(new NoSuchEntityException(new Phrase('gone')));

        $this->expectException(NoSuchEntityException::class);
        $this->plugin->beforeSave($this->repository, $this->page(['page_id' => 404, 'title' => 'X']));
    }

    public function testANewPageGetsItsKeyFromTheHeadingAndItsDatesStayUtc(): void
    {
        $this->pageFactory->method('create')->willReturn($this->page());

        [$saved] = $this->plugin->beforeSave($this->repository, $this->page([
            'title' => 'Internal',
            'heading' => 'Café Crème',
            'store_ids' => [0],
            'active_to' => '2026-12-31T23:00:00+00:00',
        ]));

        self::assertSame('cafe-creme', $saved->getUrlKey());
        self::assertSame([0], $saved->getStoreIds());
        self::assertSame('2026-12-31 23:00:00', $saved->getActiveTo());
    }

    public function testANewPageWithoutStoreViewsIsRefused(): void
    {
        $this->pageFactory->method('create')->willReturn($this->page());

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('Select at least one store view.');
        $this->plugin->beforeSave($this->repository, $this->page(['title' => 'X', 'url_key' => 'x']));
    }

    public function testANewPageWithoutTitleIsRefused(): void
    {
        $this->expectException(InputException::class);
        $this->plugin->beforeSave($this->repository, $this->page(['url_key' => 'x', 'store_ids' => [1]]));
    }

    public function testANonDateIsRefused(): void
    {
        $this->pageFactory->method('create')->willReturn($this->page());

        $this->expectException(InputException::class);
        $this->plugin->beforeSave($this->repository, $this->page([
            'title' => 'X', 'store_ids' => [1], 'active_from' => 'soon',
        ]));
    }

    public function testStoreUrlKeysKeepTheirStoreIds(): void
    {
        $this->repository->method('getById')->willReturn($this->page(['page_id' => 4, 'title' => 'S', 'url_key' => 's', 'store_ids' => [1, 2, 3]]));

        $sent = $this->page(['page_id' => 4])->setStoreUrlKeys([
            (new StoreUrlKey())->setStoreId(3)->setUrlKey('herfst'),
            (new StoreUrlKey())->setStoreId(2)->setUrlKey('zomer'),
        ]);
        [$saved] = $this->plugin->beforeSave($this->repository, $sent);

        self::assertSame([3 => 'herfst', 2 => 'zomer'], $saved->storeUrlKeyMap());
    }

    public function testStoreUrlKeysSurviveAGetThenPut(): void
    {
        $stored = $this->page(['page_id' => 4, 'title' => 'S', 'url_key' => 's', 'store_ids' => [1, 2, 3]]);
        $stored->replaceStoreUrlKeyMap([3 => 'herfst', 2 => 'zomer']);
        $this->repository->method('getById')->willReturn($stored);

        $sent = $this->page(['page_id' => 4])->setStoreUrlKeys($stored->getStoreUrlKeys());
        [$saved] = $this->plugin->beforeSave($this->repository, $sent);

        self::assertSame([3 => 'herfst', 2 => 'zomer'], $saved->storeUrlKeyMap());
    }

    public function testAReadBodyRoundTripsAndKeepsTheStoredTimestamps(): void
    {
        $stored = $this->page([
            'page_id' => 4,
            'title' => 'S',
            'url_key' => 's',
            'store_ids' => [1],
            'created_at' => '2026-01-02 03:04:05',
            'updated_at' => '2026-02-03 04:05:06',
        ]);
        $this->repository->method('getById')->willReturn($stored);

        $sent = $this->page(['page_id' => 4, 'title' => 'S2'])
            ->setCreatedAt('1999-01-01 00:00:00')
            ->setUpdatedAt('1999-01-02 00:00:00');
        [$saved] = $this->plugin->beforeSave($this->repository, $sent);

        self::assertSame('2026-01-02 03:04:05', $saved->getCreatedAt());
        self::assertSame('2026-02-03 04:05:06', $saved->getUpdatedAt());
        self::assertSame('S2', $saved->getTitle());
    }

    public function testANewPageIgnoresSentTimestamps(): void
    {
        $this->pageFactory->method('create')->willReturn($this->page());

        $sent = $this->page(['title' => 'N', 'store_ids' => [1]])->setCreatedAt('1999-01-01 00:00:00');
        [$saved] = $this->plugin->beforeSave($this->repository, $sent);

        self::assertNull($saved->getCreatedAt());
    }

    public function testTheShareImageIsWrittenThroughTheApiRules(): void
    {
        $stored = $this->page(['page_id' => 4, 'title' => 'S', 'url_key' => 's', 'store_ids' => [1], 'og_image' => 'nebula/landing_page/a.jpg']);
        $this->repository->method('getById')->willReturn($stored);
        $this->ogImage->expects(self::once())->method('fromApi')
            ->with('nebula/landing_page/b.jpg', 'nebula/landing_page/a.jpg')
            ->willReturn('nebula/landing_page/b.jpg');

        [$saved] = $this->plugin->beforeSave(
            $this->repository,
            $this->page(['page_id' => 4, 'og_image' => 'nebula/landing_page/b.jpg'])
        );

        self::assertSame('nebula/landing_page/b.jpg', $saved->getOgImage());
    }

    public function testAnUnsentShareImageIsKept(): void
    {
        $stored = $this->page(['page_id' => 4, 'title' => 'S', 'url_key' => 's', 'store_ids' => [1], 'og_image' => 'nebula/landing_page/a.jpg']);
        $this->repository->method('getById')->willReturn($stored);
        $this->ogImage->expects(self::never())->method('fromApi');

        [$saved] = $this->plugin->beforeSave($this->repository, $this->page(['page_id' => 4, 'title' => 'T']));

        self::assertSame('nebula/landing_page/a.jpg', $saved->getOgImage());
    }
}
