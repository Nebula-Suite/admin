<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Block;

use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Nebula\Theme\Block\Adminhtml\Product\BulkAttributeForm;
use Nebula\Theme\Model\Product\BulkOfferedAttributes;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Update Attributes renders every field through the product form's renderer, which refuses a save while a
 * required field is empty; an unticked field is empty by design, so no attribute may arrive here required.
 */
class BulkAttributeFormRequiredTest extends TestCase
{
    public function testARequiredAttributeIsOfferedAsOptionalWithoutTouchingTheSharedInstance(): void
    {
        $shared = (new ReflectionClass(Attribute::class))->newInstanceWithoutConstructor();
        $shared->setIsRequired(true);

        $offered = $this->createStub(BulkOfferedAttributes::class);
        $offered->method('byCode')->willReturnMap([['material', $shared]]);

        $form = (new ReflectionClass(BulkAttributeForm::class))->newInstanceWithoutConstructor();
        (new ReflectionClass(BulkAttributeForm::class))->getProperty('offeredAttributes')->setValue($form, $offered);

        $rendered = $form->getAttribute('material');

        self::assertNotNull($rendered);
        self::assertFalse((bool) $rendered->getIsRequired());
        self::assertTrue((bool) $shared->getIsRequired(), 'the product form still reads the shared EavConfig instance');
    }
}
