<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Block;

use PHPUnit\Framework\TestCase;

/**
 * The option editor carries markup only; its rows post through `ts/components/catalog/attribute-options.ts`.
 */
class AttributeOptionsTemplateTest extends TestCase
{
    private const TEMPLATE = __DIR__ . '/../../../view/adminhtml/templates/snippet/attribute_options.phtml';

    /**
     * The post names depend on the input type (`option`, `optionvisual`, `optiontext`), which a new attribute
     * changes while the page is open, so they come from the section model. A named control would post a
     * second, stale copy beside `serialized_options`.
     */
    public function testNoControlPostsItself(): void
    {
        $source = (string) file_get_contents(self::TEMPLATE);

        self::assertDoesNotMatchRegularExpression('/\s:?name="/', $source);
        self::assertStringNotContainsString('type="hidden"', $source);
    }
}
