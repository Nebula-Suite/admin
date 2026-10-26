<?php

declare(strict_types=1);

namespace Nebula\Merchandiser\Test\Unit\ViewModel;

use Magento\Backend\Model\UrlInterface;
use Magento\Framework\Data\Form\FormKey;
use Magento\Catalog\Model\Category;
use Magento\Framework\App\Config\ScopeConfigInterface;
use PHPUnit\Framework\TestCase;
use Nebula\Merchandiser\Model\Assignment\Reader;
use Nebula\Merchandiser\Model\Config;
use Nebula\Merchandiser\ViewModel\CategoryTab;

class CategoryTabTest extends TestCase
{
    /**
     * The count is the category's, not the preview's. Showing "8 products
     * assigned" above a preview of 8 out of 347 is the same lie the old tab
     * told, minus the deletion.
     */
    public function testTheCountIsTheWholeCategoryNotThePreview(): void
    {
        $reader = $this->createStub(Reader::class);
        $reader->method('count')->willReturn(347);
        $reader->method('page')->willReturn([
            'items' => array_fill(0, 24, ['id' => 1]),
            'total' => 347,
            'page' => 1,
            'pageSize' => 24,
        ]);

        $tab = $this->tab($reader);

        self::assertSame(347, $tab->getAssignedCount($this->category(8)));

        $first = $tab->getFirstPage($this->category(8));
        self::assertSame(347, $first['total'], 'the total is the category, not the page');
        self::assertCount(24, $first['items']);
        self::assertSame(24, $first['pageSize'], 'the page size is configured, not hard-coded');
    }

    public function testTheLinkCarriesTheCategoryAndTheStoreScope(): void
    {
        $url = $this->createMock(UrlInterface::class);
        $url->expects(self::once())
            ->method('getUrl')
            ->with('nebula/merchandiser/index', ['id' => 8, 'store' => 3])
            ->willReturn('https://example.test/admin/nebula/merchandiser/index/id/8/store/3/');

        $tab = $this->tab($this->createStub(Reader::class), $url);

        self::assertStringContainsString('merchandiser', $tab->getMerchandiserUrl($this->category(8, 3)));
    }

    /**
     * A category that has never been saved has no id to merchandise, so the tab
     * must not offer a link into a page that cannot load.
     */
    public function testAnUnsavedCategoryGetsNoLinkNoCountAndNoPreview(): void
    {
        $reader = $this->createMock(Reader::class);
        $reader->expects(self::never())->method('count');
        $reader->expects(self::never())->method('page');

        $tab = $this->tab($reader);

        self::assertSame('', $tab->getMerchandiserUrl(null));
        self::assertSame(0, $tab->getAssignedCount(null));
        $empty = $tab->getFirstPage(null);
        self::assertSame([], $empty['items']);
        self::assertSame(0, $empty['total']);
        self::assertSame('', $tab->getMerchandiserUrl($this->category(0)));
    }

    public function testTheEnabledFlagIsTheConfigFlag(): void
    {
        self::assertTrue($this->tab($this->createStub(Reader::class))->isEnabled());
        self::assertFalse(
            $this->tab($this->createStub(Reader::class), null, ['enabled' => '0'])->isEnabled()
        );
    }

    /**
     * @param array<string, mixed> $configValues
     */
    private function tab(Reader $reader, ?UrlInterface $url = null, array $configValues = []): CategoryTab
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            static fn (string $path) => $configValues[substr($path, strlen(Config::XML_PATH))] ?? null
        );

        return new CategoryTab(
            $reader,
            new Config($scopeConfig),
            $url ?? $this->createStub(UrlInterface::class),
            $this->createStub(FormKey::class)
        );
    }

    private function category(int $id, int $storeId = 0): Category
    {
        $category = $this->createStub(Category::class);
        $category->method('getId')->willReturn($id);
        $category->method('getStoreId')->willReturn($storeId);

        return $category;
    }
}
