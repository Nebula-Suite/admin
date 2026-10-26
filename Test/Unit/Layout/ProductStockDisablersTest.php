<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Layout;

use PHPUnit\Framework\TestCase;

/**
 * Nebula's product form drops core's stock disablers, and only where it renders.
 *
 * Bundle, Grouped and Configurable each add a script that stops `stockbeforedisable`, an event fired only by
 * the legacy form's stock element. Nebula's form never renders that element, and the bundle and grouped
 * scripts call require(), which a Nebula page cannot answer: every product edit page reported two swallowed
 * legacy calls (Siteation/Nebula-Admin#406).
 */
class ProductStockDisablersTest extends TestCase
{
    private const LAYOUT = __DIR__ . '/../../../view/adminhtml/layout/catalog_product_new.xml';

    public function testTheProductFormRemovesCoreStockDisablers(): void
    {
        $layout = simplexml_load_file(self::LAYOUT);
        self::assertNotFalse($layout);

        $removed = array_map('strval', $layout->xpath('//referenceBlock[@remove="true"]/@name') ?: []);
        foreach (['js.bundle_stock_disabler', 'js.grouped_product_stock_disabler', 'js.configurable_product_stock_disabler'] as $block) {
            self::assertContains($block, $removed);
        }
    }

    /**
     * The legacy theme switcher drops layout files that name `nebula_eav_form`, so core's own product form,
     * where the stock element does render, keeps its disablers.
     */
    public function testTheRemovalStandsDownWithTheNebulaForm(): void
    {
        self::assertStringContainsString('handle="nebula_eav_form"', (string) file_get_contents(self::LAYOUT));
    }
}
