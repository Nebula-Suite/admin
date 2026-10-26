<?php

declare(strict_types=1);

namespace Nebula\UiTransformer\Test\Unit\Model\Layout;

use PHPUnit\Framework\TestCase;
use Nebula\UiTransformer\Test\Unit\VendorModulePath;
use Nebula\UiTransformer\Model\Layout\LayoutReferenceFinder;

class LayoutReferenceFinderTest extends TestCase
{
    use VendorModulePath;

    public function testFindsCmsLayoutHandlesByUiComponentName(): void
    {
        $finder = new LayoutReferenceFinder();
        $modulePath = $this->vendorModulePath('module-cms');

        $formReferences = $finder->find($modulePath, 'cms_page_form');
        $listingReferences = $finder->find($modulePath, 'cms_page_listing');

        self::assertSame('cms_page_edit', $formReferences[0]['handle']);
        self::assertSame('cms_page_index', $listingReferences[0]['handle']);
    }

}
