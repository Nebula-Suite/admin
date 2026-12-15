<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Controller\Adminhtml\WidgetChooser;

use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Nebula\Theme\Api\V1\WidgetChooserViewModelInterface;
use Nebula\Theme\Controller\Adminhtml\WidgetChooser\Category;
use Nebula\Theme\Controller\Adminhtml\WidgetChooser\CmsBlock;
use Nebula\Theme\Controller\Adminhtml\WidgetChooser\CmsPage;
use Nebula\Theme\ViewModel\WidgetChooser\CatalogCategory;
use Nebula\Theme\ViewModel\WidgetChooser\CmsBlock as CmsBlockChooser;
use Nebula\Theme\ViewModel\WidgetChooser\CmsPage as CmsPageChooser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The category, CMS block and CMS page choosers fetch their rows here when their modal opens, like the product
 * chooser, so the page that carries them no longer searches while rendering.
 */
class LazyChooserRowsTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $params = [];

    /** @var array<string, mixed> */
    private array $data = [];

    /**
     * @return array<string, array{class-string, class-string<WidgetChooserViewModelInterface>, int}>
     */
    public static function choosers(): array
    {
        return [
            'category' => [Category::class, CatalogCategory::class, 100],
            'cms block' => [CmsBlock::class, CmsBlockChooser::class, 50],
            'cms page' => [CmsPage::class, CmsPageChooser::class, 50],
        ];
    }

    /**
     * Core asks for these resources on its own chooser controllers for the same types.
     *
     * @return array<string, array{class-string, string}>
     */
    public static function resources(): array
    {
        return [
            'category' => [Category::class, 'Magento_Catalog::categories'],
            'cms block' => [CmsBlock::class, 'Magento_Widget::widget_instance'],
            'cms page' => [CmsPage::class, 'Magento_Widget::widget_instance'],
        ];
    }

    /**
     * @param class-string $controller
     * @param class-string<WidgetChooserViewModelInterface> $viewModel
     */
    #[DataProvider('choosers')]
    public function testTheFirstPageIsAnsweredWithTheChoosersOwnSearch(
        string $controller,
        string $viewModel,
        int $pageSize
    ): void {
        $rows = ['total' => 1, 'rows' => [['value' => '7', 'label' => 'Gear']]];
        $chooser = $this->createMock($viewModel);
        $chooser->expects($this->once())->method('search')->with('', 1, $pageSize)->willReturn($rows);

        $this->controller($controller, $chooser)->execute();

        self::assertSame($rows, $this->data);
    }

    /**
     * @param class-string $controller
     * @param class-string<WidgetChooserViewModelInterface> $viewModel
     */
    #[DataProvider('choosers')]
    public function testTheQueryIsTrimmedAndAPageBelowOneReadsAsTheFirst(
        string $controller,
        string $viewModel,
        int $pageSize
    ): void {
        $this->params = ['q' => '  gear ', 'page' => '0'];
        $chooser = $this->createMock($viewModel);
        $chooser->expects($this->once())->method('search')->with('gear', 1, $pageSize)
            ->willReturn(['total' => 0, 'rows' => []]);

        $this->controller($controller, $chooser)->execute();
    }

    /**
     * @param class-string $controller
     */
    #[DataProvider('resources')]
    public function testTheActionAsksForTheSameRightAsCoresChooser(string $controller, string $resource): void
    {
        self::assertSame($resource, $controller::ADMIN_RESOURCE);
    }

    /**
     * @param class-string $controller
     */
    private function controller(string $controller, WidgetChooserViewModelInterface&MockObject $chooser): object
    {
        $request = $this->createStub(HttpRequest::class);
        $request->method('getParam')->willReturnCallback(
            fn (string $key, mixed $default = null) => $this->params[$key] ?? $default
        );

        $context = $this->createStub(Context::class);
        $context->method('getRequest')->willReturn($request);

        $json = $this->createStub(Json::class);
        $json->method('setData')->willReturnCallback(function (array $data) use (&$json) {
            $this->data = $data;

            return $json;
        });
        $jsonFactory = $this->createStub(JsonFactory::class);
        $jsonFactory->method('create')->willReturn($json);

        return new $controller($context, $jsonFactory, $chooser);
    }
}
