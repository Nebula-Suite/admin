<?php

declare(strict_types=1);

namespace Nebula\UiTransformer\Test\Unit\Model\Transform;

use PHPUnit\Framework\TestCase;
use Nebula\UiTransformer\Test\Unit\VendorModulePath;
use Nebula\UiTransformer\Model\Transform\ListingTransformer;
use Nebula\UiTransformer\Model\Xml\UiComponentReader;

class ListingTransformerTest extends TestCase
{
    use VendorModulePath;

    public function testTransformCmsPageListingIntoNebulaDraft(): void
    {
        $reader = new UiComponentReader();
        $transformer = new ListingTransformer();

        $document = $reader->read($this->getFixturePath());
        $result = $transformer->transform($document);

        self::assertSame('cms_page_listing', $result['componentName']);
        self::assertSame('grid', $result['draftType']);
        self::assertSame('Magento_Cms::page', $result['json']['acl']);
        self::assertSame('*/*/new', $result['json']['settings']['addButton']['url']);
        self::assertTrue($result['json']['settings']['massActions']);

        self::assertSame('range', $result['json']['columns']['page_id']['filter']);
        self::assertSame('text', $result['json']['columns']['title']['filter']);
        self::assertSame('date', $result['json']['columns']['creation_time']['type']);
        self::assertSame(
            'Magento\\Cms\\Model\\Page\\Source\\PageLayout',
            $result['json']['columns']['page_layout']['filterOptionsSource']
        );
        self::assertSame('actions', $result['json']['columns']['actions']['type']);
    }

    private function getFixturePath(): string
    {
        return $this->vendorModulePath('module-cms') . '/view/adminhtml/ui_component/cms_page_listing.xml';
    }

}
