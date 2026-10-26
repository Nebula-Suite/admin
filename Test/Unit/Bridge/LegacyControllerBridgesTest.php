<?php

declare(strict_types=1);

namespace Nebula\ThemeSwitcher\Test\Unit\Bridge;

use Magento\Backend\App\Action\Context;
use Magento\Backend\Block\Menu;
use Magento\Backend\Block\Widget\Breadcrumbs;
use Magento\Backend\Model\Menu as MenuModel;
use Magento\Backend\Model\View\Result\Page;
use Magento\Catalog\Block\Adminhtml\Product\Attribute\Set\Toolbar\Add as CoreSetAddBlock;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\ViewInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Registry;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\LayoutInterface;
use Magento\Framework\View\Page\Config as PageConfig;
use Magento\Framework\View\Page\Title;
use Magento\Framework\View\Result\PageFactory;
use Magento\Newsletter\Block\Adminhtml\Template as CoreTemplateGrid;
use Nebula\Form\Block\Form;
use Nebula\ThemeSwitcher\Bridge\NewsletterTemplateIndex;
use Nebula\ThemeSwitcher\Bridge\ProductSetAdd;
use Nebula\ThemeSwitcher\Helper\Config;
use PHPUnit\Framework\TestCase;

/**
 * Nebula_Theme replaces two core admin controllers by preference. Under a legacy admin theme Nebula's versions drew
 * an empty Newsletter Templates page and an unstyled New Attribute Set form, so there core's own action has to run.
 */
class LegacyControllerBridgesTest extends TestCase
{
    /** @var array<int, string> */
    private array $created = [];

    public function testNewsletterTemplatesShowCoresGridUnderALegacyTheme(): void
    {
        (new NewsletterTemplateIndex($this->context(), $this->config(false)))->execute();
        self::assertSame([CoreTemplateGrid::class], $this->created);
    }

    public function testNewsletterTemplatesStayNebulasUnderNebula(): void
    {
        (new NewsletterTemplateIndex($this->context(), $this->config(true)))->execute();
        self::assertSame([], $this->created, 'Nebula draws the grid from layout');
    }

    public function testANewAttributeSetIsCoresFormUnderALegacyTheme(): void
    {
        $this->setAdd(false)->execute();
        self::assertSame([CoreSetAddBlock::class], $this->created);
    }

    public function testANewAttributeSetStaysNebulasUnderNebula(): void
    {
        $this->setAdd(true)->execute();
        self::assertSame([Form::class], $this->created);
    }

    private function setAdd(bool $nebula): ProductSetAdd
    {
        $page = $this->createStub(Page::class);
        $page->method('getConfig')->willReturn($this->pageConfig());
        $page->method('getLayout')->willReturn($this->layout());
        $pageFactory = $this->createStub(PageFactory::class);
        $pageFactory->method('create')->willReturn($page);

        return new ProductSetAdd($this->context(), $this->createStub(Registry::class), $pageFactory, $this->config($nebula));
    }

    private function context(): Context
    {
        $resource = $this->createStub(ProductResource::class);
        $resource->method('getTypeId')->willReturn(4);
        $product = $this->createStub(Product::class);
        $product->method('getResource')->willReturn($resource);
        $objectManager = $this->createStub(ObjectManagerInterface::class);
        $objectManager->method('create')->willReturn($product);

        $page = $this->createStub(Page::class);
        $page->method('getConfig')->willReturn($this->pageConfig());
        $view = $this->createStub(ViewInterface::class);
        $view->method('getLayout')->willReturn($this->layout());
        $view->method('getPage')->willReturn($page);

        $context = $this->createStub(Context::class);
        $context->method('getRequest')->willReturn($this->createStub(HttpRequest::class));
        $context->method('getObjectManager')->willReturn($objectManager);
        $context->method('getView')->willReturn($view);

        return $context;
    }

    private function layout(): LayoutInterface
    {
        $menuModel = $this->createStub(MenuModel::class);
        $menuModel->method('getParentItems')->willReturn([]);
        $menu = $this->createStub(Menu::class);
        $menu->method('getMenuModel')->willReturn($menuModel);

        $layout = $this->createStub(LayoutInterface::class);
        $layout->method('getBlock')->willReturnCallback(fn (string $name) => match ($name) {
            'menu' => $menu,
            'breadcrumbs' => $this->createStub(Breadcrumbs::class),
            default => false,
        });
        $layout->method('createBlock')->willReturnCallback(function (string $type) {
            $this->created[] = $type;

            return $this->createStub(Template::class);
        });

        return $layout;
    }

    private function pageConfig(): PageConfig
    {
        $config = $this->createStub(PageConfig::class);
        $config->method('getTitle')->willReturn($this->createStub(Title::class));

        return $config;
    }

    private function config(bool $nebula): Config
    {
        $config = $this->createStub(Config::class);
        $config->method('isNebulaActive')->willReturn($nebula);

        return $config;
    }
}
