<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Controller\Adminhtml\WidgetChooser;

use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Nebula\Theme\Controller\Adminhtml\WidgetChooser\Product;
use Nebula\Theme\ViewModel\WidgetChooser\CatalogProduct;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The product chooser's modal fetches its rows here when it opens, so the page that carries it no longer
 * loads a hundred products while rendering.
 */
class ProductTest extends TestCase
{
    private CatalogProduct&MockObject $chooser;

    /** @var array<string, mixed> */
    private array $params = [];

    /** @var array<string, mixed> */
    private array $data = [];

    public function testTheFirstPageIsAnsweredWithTheChoosersOwnSearch(): void
    {
        $rows = ['total' => 1, 'rows' => [['value' => 'product/15', 'label' => 'Yoga Mat', 'sku' => 'YM-001', 'status' => 'enabled']]];
        $this->chooser = $this->createMock(CatalogProduct::class);
        $this->chooser->expects($this->once())->method('search')->with('', 1, Product::PAGE_SIZE)->willReturn($rows);

        $this->controller()->execute();

        self::assertSame($rows, $this->data);
    }

    public function testTheQueryIsTrimmedAndAPageBelowOneReadsAsTheFirst(): void
    {
        $this->params = ['q' => '  yoga ', 'page' => '-3'];
        $this->chooser = $this->createMock(CatalogProduct::class);
        $this->chooser->expects($this->once())->method('search')->with('yoga', 1, Product::PAGE_SIZE)
            ->willReturn(['total' => 0, 'rows' => []]);

        $this->controller()->execute();
    }

    public function testTheActionAsksForTheSameRightAsCoresProductChooser(): void
    {
        self::assertSame('Magento_Widget::widget_instance', Product::ADMIN_RESOURCE);
    }

    private function controller(): Product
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

        return new Product($context, $jsonFactory, $this->chooser);
    }
}
