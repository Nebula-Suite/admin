<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Layout;

use PHPUnit\Framework\TestCase;

/**
 * Nebula's customer edit page drops core's product-configure popup, and only where Nebula renders.
 *
 * The popup serves core's Shopping Cart and Wishlist Configure action through RequireJS, which a Nebula page does
 * not load; its script's require() was swallowed on every customer edit page.
 */
class CustomerEditConfigurePopupTest extends TestCase
{
    private const LAYOUT = __DIR__ . '/../../../view/adminhtml/layout/customer_index_edit.xml';

    public function testThePopupIsRemovedInTheFileLegacyModeDrops(): void
    {
        $layout = simplexml_load_file(self::LAYOUT);
        self::assertNotFalse($layout);

        $removed = array_map('strval', $layout->xpath('//referenceBlock[@remove="true"]/@name') ?: []);
        self::assertContains('after.body.start.product_composite_configure', $removed);
        self::assertStringContainsString('handle="nebula_eav_form"', (string) file_get_contents(self::LAYOUT));
    }
}
