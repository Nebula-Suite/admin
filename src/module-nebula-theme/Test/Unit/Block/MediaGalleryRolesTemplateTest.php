<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Block;

use PHPUnit\Framework\TestCase;

/**
 * The gallery template carries markup only; its roles post through `ts/components/catalog/media-gallery.ts`.
 */
class MediaGalleryRolesTemplateTest extends TestCase
{
    private const TEMPLATE = __DIR__ . '/../../../view/adminhtml/templates/eav/snippet/media_gallery.phtml';

    /** The owner ruled out hidden inputs carrying product data; the role flags were one. */
    public function testRoleFlagsAreNotHiddenInputs(): void
    {
        self::assertDoesNotMatchRegularExpression('/type="hidden"[^>]*:name="\'use_default\[/', $this->source());
    }

    private function source(): string
    {
        return (string) file_get_contents(self::TEMPLATE);
    }
}
