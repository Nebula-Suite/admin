<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Test\Unit\Model\Resolver;

use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Magento\Framework\GraphQl\Exception\GraphQlNoSuchEntityException;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\Framework\Model\Context;
use Magento\Framework\Registry;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\LandingPage\Api\V1\LandingPageRepositoryInterface;
use Nebula\LandingPage\Model\CanonicalUrl;
use Nebula\LandingPage\Model\LandingPage;
use Nebula\LandingPage\Model\OgImage;
use Nebula\LandingPage\Model\PageAvailability;
use Nebula\LandingPage\Model\PageHeading;
use Nebula\LandingPage\Model\ResourceModel\LandingPage as LandingPageResource;
use Nebula\LandingPage\Model\Resolver\LandingPage as LandingPageResolver;
use Nebula\LandingPage\Model\StoreUrlKey;
use Nebula\LandingPage\Model\TargetStoreIds;
use PHPUnit\Framework\TestCase;

class LandingPageTest extends TestCase
{
    private LandingPageRepositoryInterface $repository;
    private LandingPageResource $resource;
    private PageAvailability $availability;
    private LandingPageResolver $resolver;

    protected function setUp(): void
    {
        $this->repository = $this->createMock(LandingPageRepositoryInterface::class);
        $this->resource = $this->createMock(LandingPageResource::class);
        $this->availability = $this->createMock(PageAvailability::class);

        $store = $this->createMock(StoreInterface::class);
        $store->method('getId')->willReturn(2);
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $ogImage = $this->createStub(OgImage::class);
        $ogImage->method('url')->willReturnCallback(
            static fn (?string $path): ?string => $path === null ? null : 'https://shop.test/media/' . $path
        );

        $storeUrlKey = new StoreUrlKey($this->createMock(TargetStoreIds::class));
        $this->resolver = new LandingPageResolver(
            $this->repository,
            $this->resource,
            $this->availability,
            $storeUrlKey,
            new PageHeading(),
            new CanonicalUrl($this->createMock(StoreManagerInterface::class), $storeUrlKey),
            $storeManager,
            $ogImage
        );
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function resolve(array $args): array
    {
        return $this->resolver->resolve(
            $this->createMock(Field::class),
            null,
            $this->createMock(ResolveInfo::class),
            null,
            $args
        );
    }

    /**
     * @param array<string, mixed> $data
     * @return LandingPage
     */
    private function page(array $data): LandingPage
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

    public function testAUrlKeyResolvesInTheRequestedStoreViewWithThatViewsKey(): void
    {
        $this->resource->method('findOtherPageUsingKey')->with('zomer', 2, 0)->willReturn(4);
        $this->repository->method('getById')->with(4)->willReturn($this->page([
            'page_id' => 4,
            'title' => 'Internal',
            'url_key' => 'summer',
            'store_url_keys' => [2 => 'zomer'],
            'sku_list' => "A1\n\nB2 ",
            'canonical_mode' => 'none',
            'og_image' => 'nebula/landing_page/share.jpg',
        ]));
        $this->availability->method('isAvailable')->willReturn(true);

        $result = $this->resolve(['url_key' => '/zomer/']);

        self::assertSame('https://shop.test/media/nebula/landing_page/share.jpg', $result['og_image']);
        self::assertSame(4, $result['page_id']);
        self::assertSame('zomer', $result['url_key']);
        self::assertSame('Internal', $result['heading']);
        self::assertSame('Internal', $result['meta_title']);
        self::assertSame(['A1', 'B2'], $result['skus']);
        self::assertNull($result['canonical_url']);
    }

    public function testAPageTheStoreViewDoesNotServeIsNotFound(): void
    {
        $this->repository->method('getById')->willReturn($this->page(['page_id' => 4]));
        $this->availability->method('isAvailable')->willReturn(false);

        $this->expectException(GraphQlNoSuchEntityException::class);
        $this->resolve(['id' => 4]);
    }

    public function testAnUnclaimedUrlKeyIsNotFound(): void
    {
        $this->resource->method('findOtherPageUsingKey')->willReturn(null);

        $this->expectException(GraphQlNoSuchEntityException::class);
        $this->resolve(['url_key' => 'nothing']);
    }

    public function testNoArgumentIsAnInputError(): void
    {
        $this->expectException(GraphQlInputException::class);
        $this->resolve([]);
    }
}
