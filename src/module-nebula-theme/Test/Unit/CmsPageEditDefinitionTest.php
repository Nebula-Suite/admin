<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A new CMS page must be saveable without touching Store View, as in core.
 */
class CmsPageEditDefinitionTest extends TestCase
{
    /**
     * Store View is required and nothing fills it on a new page, so the client refuses the submit
     * ("Store View is required") and no request is sent. Core starts the field on All Store Views (0).
     *
     * @return array<string, array{string}>
     */
    public static function definitions(): array
    {
        return ['flat' => ['cms_page_edit'], 'tabbed' => ['cms_page_edit_tabs']];
    }

    #[DataProvider('definitions')]
    public function testANewPageStartsOnAllStoreViews(string $id): void
    {
        $file = dirname(__DIR__, 2) . '/view/adminhtml/form/' . $id . '.json';
        $definition = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);

        $field = $definition['fieldsets']['general']['fields']['store_id'];

        self::assertTrue($field['required']);
        self::assertSame('0', $field['default'] ?? null);
    }
}
