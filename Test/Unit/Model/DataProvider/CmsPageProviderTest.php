<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\DataProvider;

use Magento\Cms\Api\PageRepositoryInterface;
use Magento\Cms\Model\Page;
use Nebula\Theme\Model\DataProvider\CmsPageProvider;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class CmsPageProviderTest extends TestCase
{
    private function provider(array $columns): CmsPageProvider
    {
        $page = $this->getMockBuilder(Page::class)->disableOriginalConstructor()->onlyMethods([])->getMock();
        $page->setData(array_merge([
            'page_id' => 7,
            'title' => 'About',
            'identifier' => 'about',
            'is_active' => 1,
            'store_id' => [0],
            'content_heading' => 'Heading',
            'content' => '<p>Body</p>',
            'meta_title' => 'Meta',
            'meta_keywords' => 'k',
            'meta_description' => 'd',
            'page_layout' => '1column',
        ], $columns));

        $repository = $this->createMock(PageRepositoryInterface::class);
        $repository->method('getById')->with(7)->willReturn($page);

        return new CmsPageProvider($repository);
    }

    public function testExtraColumnsReachTheForm(): void
    {
        $data = $this->provider(['page_id' => 7, 'robots' => 'noindex', 'hidden_flag' => '1'])
            ->getData([], ['entityId' => 7]);

        $this->assertSame('noindex', $data['robots']);
        $this->assertSame('1', $data['hidden_flag']);
    }

    public function testKeepsCurrentFieldShapes(): void
    {
        $data = $this->provider([])
            ->getData([], ['entityId' => 7]);

        $this->assertSame('1', $data['is_active']);
        $this->assertSame([0], $data['store_id']);
        $this->assertSame('About', $data['title']);
    }

    public function testNoEntityIdReturnsEmpty(): void
    {
        $this->assertSame([], $this->provider([])->getData([], []));
    }
}
