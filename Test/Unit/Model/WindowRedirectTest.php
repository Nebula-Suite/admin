<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Test\Unit\Model;

use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Model\Category;
use Magento\Cms\Api\PageRepositoryInterface;
use Magento\Cms\Model\Page as CmsPage;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;
use Nebula\LandingPage\Model\WindowRedirect;

class WindowRedirectTest extends TestCase
{
    private PageRepositoryInterface&MockObject $cmsPages;

    private CategoryRepositoryInterface&MockObject $categories;

    private WindowRedirect $redirect;

    protected function setUp(): void
    {
        $this->cmsPages = $this->createMock(PageRepositoryInterface::class);
        $this->categories = $this->createMock(CategoryRepositoryInterface::class);

        $store = $this->createMock(Store::class);
        $store->method('getRootCategoryId')->willReturn(2);
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $url = $this->createMock(UrlInterface::class);
        $url->method('getUrl')->willReturnCallback(
            static fn ($route, array $params): string => 'https://shop.test/' . $params['_direct']
        );

        $this->redirect = new WindowRedirect($this->cmsPages, $this->categories, $storeManager, $url);
    }

    private function page(?int $type, ?string $target): LandingPageInterface
    {
        $page = $this->createMock(LandingPageInterface::class);
        $page->method('getWindowRedirectType')->willReturn($type);
        $page->method('getWindowRedirectTarget')->willReturn($target);

        return $page;
    }

    private function cmsPage(bool $active, array $stores): CmsPage
    {
        $cmsPage = $this->getMockBuilder(CmsPage::class)->disableOriginalConstructor()
            ->onlyMethods(['isActive', 'getIdentifier', 'getData'])->getMock();
        $cmsPage->method('isActive')->willReturn($active);
        $cmsPage->method('getIdentifier')->willReturn('winter-is-over');
        $cmsPage->method('getData')->willReturnMap([['store_id', null, $stores]]);

        return $cmsPage;
    }

    private function category(bool $active, string $path): Category
    {
        $category = $this->getMockBuilder(Category::class)->disableOriginalConstructor()
            ->onlyMethods(['getIsActive', 'getPath', 'getUrl'])->getMock();
        $category->method('getIsActive')->willReturn($active);
        $category->method('getPath')->willReturn($path);
        $category->method('getUrl')->willReturn('https://shop.test/sale.html');

        return $category;
    }

    public function testTheStoredShapeIsAKindAndAPositiveId(): void
    {
        self::assertTrue(WindowRedirect::isTarget('cms_page:4'));
        self::assertTrue(WindowRedirect::isTarget('category:12'));
        self::assertFalse(WindowRedirect::isTarget('category:0'));
        self::assertFalse(WindowRedirect::isTarget('product:4'));
        self::assertFalse(WindowRedirect::isTarget('cms_page:4/../x'));
    }

    public function testNoRedirectTypeMeansNotFoundEvenWithATarget(): void
    {
        $this->cmsPages->expects(self::never())->method('getById');

        self::assertNull($this->redirect->urlFor($this->page(null, 'cms_page:4'), 1));
    }

    public function testAnActiveCmsPageInThisStoreIsTheTarget(): void
    {
        $this->cmsPages->method('getById')->with(4)->willReturn($this->cmsPage(true, [1]));

        self::assertSame('https://shop.test/winter-is-over', $this->redirect->urlFor($this->page(302, 'cms_page:4'), 1));
    }

    public function testACmsPageInAnotherStoreOrDisabledIsNoTarget(): void
    {
        $this->cmsPages->method('getById')->willReturnOnConsecutiveCalls(
            $this->cmsPage(true, [3]),
            $this->cmsPage(false, [0])
        );

        self::assertNull($this->redirect->urlFor($this->page(302, 'cms_page:4'), 1));
        self::assertNull($this->redirect->urlFor($this->page(302, 'cms_page:4'), 1));
    }

    public function testADeletedTargetIsNoTarget(): void
    {
        $this->categories->method('get')->willThrowException(new NoSuchEntityException());

        self::assertNull($this->redirect->urlFor($this->page(301, 'category:9'), 1));
    }

    public function testACategoryUnderThisStoresRootIsTheTarget(): void
    {
        $this->categories->method('get')->with(9, 1)->willReturn($this->category(true, '1/2/9'));

        self::assertSame('https://shop.test/sale.html', $this->redirect->urlFor($this->page(301, 'category:9'), 1));
    }

    public function testACategoryUnderAnotherRootIsNoTarget(): void
    {
        $this->categories->method('get')->willReturn($this->category(true, '1/20/9'));

        self::assertNull($this->redirect->urlFor($this->page(301, 'category:9'), 1));
    }
}
