<?php

declare(strict_types=1);

namespace Nebula\UiTransformer\Test\Unit\Model\Transform;

use PHPUnit\Framework\TestCase;
use Nebula\UiTransformer\Test\Unit\VendorModulePath;
use Nebula\UiTransformer\Model\Transform\FormTransformer;
use Nebula\UiTransformer\Model\Xml\UiComponentReader;

class FormTransformerTest extends TestCase
{
    use VendorModulePath;

    public function testTransformCmsPageFormIntoNebulaDraft(): void
    {
        $reader = new UiComponentReader();
        $transformer = new FormTransformer();

        $document = $reader->read($this->getFixturePath());
        $result = $transformer->transform($document);

        self::assertSame('cms_page_form', $result['componentName']);
        self::assertSame('form', $result['draftType']);
        self::assertSame('Page Information', $result['json']['settings']['title']);
        self::assertSame('cms/page/save', $result['json']['settings']['saveUrl']);
        self::assertSame('page_id', $result['json']['dataSource']['config']['identifierParam']);

        self::assertArrayHasKey('general', $result['json']['fieldsets']);
        self::assertArrayHasKey('content', $result['json']['fieldsets']);
        self::assertArrayHasKey('search_engine_optimisation', $result['json']['fieldsets']);
        self::assertCount(6, $result['json']['layout']);
        self::assertSame('general_row', $result['json']['layout'][0]['id']);
        self::assertSame('row', $result['json']['layout'][0]['type']);
        self::assertSame(
            ['page_id', 'is_active', 'title'],
            $result['json']['layout'][0]['children'][0]['children'][0]['fields']
        );
        self::assertSame(
            'Page in Websites',
            $result['json']['layout'][3]['children'][0]['children'][0]['label']
        );

        self::assertSame(
            'toggle',
            $result['json']['fieldsets']['general']['fields']['is_active']['type']
        );
        self::assertTrue(
            $result['json']['fieldsets']['general']['fields']['title']['validation']['required']
        );
        self::assertSame(
            'Magento\\Cms\\Ui\\Component\\Listing\\Column\\Cms\\Options',
            $result['json']['fieldsets']['websites']['fields']['store_id']['optionsSource']
        );
    }

    private function getFixturePath(): string
    {
        return $this->vendorModulePath('module-cms') . '/view/adminhtml/ui_component/cms_page_form.xml';
    }

}
