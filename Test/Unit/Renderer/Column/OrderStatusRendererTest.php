<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Renderer\Column;

use Magento\Framework\Escaper;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\LayoutInterface;
use Magento\Sales\Model\ResourceModel\Order\Status\CollectionFactory;
use Nebula\Component\Model\PhtmlRenderer;
use Nebula\Theme\Renderer\Column\OrderStatusRenderer;
use Nebula\Theme\ViewModel\OrderStatusBadge;
use PHPUnit\Framework\TestCase;

class OrderStatusRendererTest extends TestCase
{
    public function testRendererPreparesTheMerchantLabelAndToneBeforeCallingTheTemplate(): void
    {
        $phtml = $this->createMock(PhtmlRenderer::class);
        $layout = $this->createStub(LayoutInterface::class);
        $phtml->expects(self::once())->method('render')->with(
            $layout,
            'Nebula_Theme::snippet/order_status_badge.phtml',
            ['label' => 'Packed & Ready', 'badge_class' => 'nebula-chip--info']
        )->willReturn('<span>rendered</span>');
        $renderer = new OrderStatusRenderer(
            $this->createStub(Escaper::class),
            $this->createStub(UrlInterface::class),
            $layout,
            $phtml,
            new OrderStatusBadge($this->createStub(CollectionFactory::class))
        );

        self::assertSame('<span>rendered</span>', $renderer->render(
            ['filterOptions' => ['packed' => 'Packed & Ready'], 'filterOptionsTranslate' => false],
            'status',
            ['status' => 'packed', 'state' => 'processing']
        ));
    }

    public function testMissingOptionLabelsFallBackToTheStatusCode(): void
    {
        $phtml = $this->createMock(PhtmlRenderer::class);
        $layout = $this->createStub(LayoutInterface::class);
        $phtml->expects(self::once())->method('render')->with(
            $layout,
            'Nebula_Theme::snippet/order_status_badge.phtml',
            ['label' => 'fraud', 'badge_class' => 'nebula-chip--error']
        )->willReturn('<span>rendered</span>');
        $renderer = new OrderStatusRenderer(
            $this->createStub(Escaper::class),
            $this->createStub(UrlInterface::class),
            $layout,
            $phtml,
            new OrderStatusBadge($this->createStub(CollectionFactory::class))
        );

        self::assertSame('<span>rendered</span>', $renderer->render([], 'status', ['status' => 'fraud']));
    }
}
