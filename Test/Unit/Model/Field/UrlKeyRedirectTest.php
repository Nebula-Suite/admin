<?php

declare(strict_types=1);

namespace Nebula\Form\Test\Unit\Model\Field;

use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Config\DataInterfaceFactory;
use Magento\Framework\DataObject;
use Magento\Framework\Escaper;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\View\LayoutInterface;
use Nebula\Form\Block\EavForm;
use Nebula\Form\Model\Field\EavFieldRenderer;
use Nebula\Form\Model\Field\EavScope;
use Nebula\Form\Model\Field\FieldAclGuard;
use Nebula\Form\Model\Field\FieldNote;
use Nebula\Form\Model\Field\WysiwygRendererInterface;
use Nebula\Form\Model\FieldNamer;
use PHPUnit\Framework\TestCase;

/**
 * Core's "Create Permanent Redirect for old URL" checkbox under the URL key.
 *
 * Core creates a 301 from the old URL only when `url_key_create_redirect` is posted and truthy, for products
 * (`Plugin\Catalog\Controller\Adminhtml\Product\Initialization\Helper`) and for categories
 * (`CategorySaveRewritesHistorySetterObserver`). A form that never posts it renames every entity without one.
 */
class UrlKeyRedirectTest extends TestCase
{
    private function renderer(bool $saveHistory = true, ?bool $inherits = null): EavFieldRenderer
    {
        $escaper = $this->createStub(Escaper::class);
        $escaper->method('escapeHtml')->willReturnArgument(0);
        $escaper->method('escapeHtmlAttr')->willReturnArgument(0);
        $escaper->method('escapeJs')->willReturnArgument(0);

        $scope = $this->createStub(EavScope::class);
        $scope->method('label')->willReturn('');
        $scope->method('inheritsDefault')->willReturn($inherits);

        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('isSetFlag')->willReturnCallback(
            static fn (string $path) => $path === 'catalog/seo/save_rewrites_history' && $saveHistory
        );

        return new EavFieldRenderer(
            new FieldNamer(),
            $escaper,
            $this->createStub(WysiwygRendererInterface::class),
            $this->createStub(ResolverInterface::class),
            new FieldAclGuard($this->createStub(AuthorizationInterface::class)),
            $scope,
            $config,
            new FieldNote($this->createStub(DataInterfaceFactory::class), $escaper),
            $this->createStub(\Magento\Catalog\Model\Category\Image::class)
        );
    }

    private function form(DataObject $entity, string $entityType, ?string $prefix, bool $new = false): EavForm
    {
        $attribute = $this->createStub(Attribute::class);
        $attribute->method('getStoreLabel')->willReturn('URL Key');

        $form = $this->createStub(EavForm::class);
        $form->method('getFieldOverrides')->willReturn([]);
        $form->method('isFieldApplicable')->willReturn(true);
        $form->method('getAttribute')->willReturn($attribute);
        $form->method('getFieldType')->willReturn('text');
        $form->method('getDefinition')->willReturn(['settings' => $prefix === null ? [] : ['fieldPrefix' => $prefix]]);
        $form->method('getFieldValue')->willReturn('joust-duffle-bag');
        $form->method('getEntityTypeCode')->willReturn($entityType);
        $form->method('getEntity')->willReturn($entity);
        $form->method('isNewEntity')->willReturn($new);

        return $form;
    }

    private function product(): Product
    {
        $product = $this->createStub(Product::class);
        $product->method('getData')->willReturnMap([['store_id', null, 1]]);

        return $product;
    }

    private function category(int $level): Category
    {
        $category = $this->createStub(Category::class);
        $category->method('getData')->willReturnMap([['store_id', null, 1], ['level', null, $level]]);

        return $category;
    }

    private function render(EavFieldRenderer $renderer, EavForm $form, string $attrCode = 'url_key'): string
    {
        return html_entity_decode(
            $renderer->render($form, $attrCode, $this->createStub(LayoutInterface::class)),
            ENT_QUOTES
        );
    }

    public function testAProductPostsTheOldKeyWhenTicked(): void
    {
        $html = $this->render($this->renderer(), $this->form($this->product(), 'catalog_product', 'product'));

        self::assertStringContainsString(
            'nebulaField_checkbox({"fieldName":"product[url_key_create_redirect]","value":true,'
            . '"trueValue":"joust-duffle-bag","falseValue":""})',
            $html
        );
        self::assertStringContainsString('Create Permanent Redirect for old URL', $html);
    }

    public function testTheBoxStartsFromTheSaveHistoryConfig(): void
    {
        $html = $this->render($this->renderer(false), $this->form($this->product(), 'catalog_product', 'product'));

        self::assertStringContainsString('"fieldName":"product[url_key_create_redirect]","value":false', $html);
    }

    public function testACategoryPostsItOutsideAnyPrefix(): void
    {
        $html = $this->render($this->renderer(), $this->form($this->category(2), 'catalog_category', null));

        self::assertStringContainsString('"fieldName":"url_key_create_redirect","value":true', $html);
    }

    public function testARootCategoryGetsNone(): void
    {
        $html = $this->render($this->renderer(), $this->form($this->category(1), 'catalog_category', null));

        self::assertStringNotContainsString('url_key_create_redirect', $html);
    }

    public function testANewEntityGetsNone(): void
    {
        $html = $this->render($this->renderer(), $this->form($this->product(), 'catalog_product', 'product', true));

        self::assertStringNotContainsString('url_key_create_redirect', $html);
    }

    public function testOnlyTheUrlKeyGetsIt(): void
    {
        $html = $this->render($this->renderer(), $this->form($this->product(), 'catalog_product', 'product'), 'meta_title');

        self::assertStringNotContainsString('url_key_create_redirect', $html);
    }

    public function testAnInheritedUrlKeyTakesTheBoxWithIt(): void
    {
        $html = $this->render($this->renderer(true, true), $this->form($this->product(), 'catalog_product', 'product'));

        $inert = strpos($html, 'x-effect="$el.inert = value"');
        $box = strpos($html, 'url_key_create_redirect');
        $useDefault = strpos($html, 'Use Default Value');
        self::assertIsInt($inert);
        self::assertIsInt($box);
        self::assertTrue($inert < $box && $box < $useDefault, 'the box sits inside the inert wrapper, above Use Default');
    }
}
