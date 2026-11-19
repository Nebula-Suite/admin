<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Test\Unit\Model\Sitemap;

use Magento\Sitemap\Model\ItemProvider\ConfigReaderInterface;
use Magento\Sitemap\Model\SitemapItemInterface;
use Magento\Sitemap\Model\SitemapItemInterfaceFactory;
use Nebula\LandingPage\Model\Sitemap\BatchStoreUrl;
use Nebula\LandingPage\Model\Sitemap\ItemProvider;
use PHPUnit\Framework\TestCase;

class BatchStoreUrlTest extends TestCase
{
    public function testListsStoreUrlThenLandingPages(): void
    {
        $storeUrl = $this->createMock(SitemapItemInterface::class);
        $landing = $this->createMock(SitemapItemInterface::class);

        $factory = $this->createMock(SitemapItemInterfaceFactory::class);
        $factory->method('create')->willReturn($storeUrl);

        $landingPages = $this->createMock(ItemProvider::class);
        $landingPages->expects($this->once())->method('getItems')->with(2)->willReturn([$landing]);

        $provider = new BatchStoreUrl($this->createMock(ConfigReaderInterface::class), $factory, $landingPages);

        $this->assertSame([$storeUrl, $landing], $provider->getItems(2));
    }
}
