<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A category opened at a store view must save at that store view.
 */
class CategoryEditDefinitionTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function definitions(): array
    {
        return [
            'flat' => ['catalog_category_edit'],
            'refresh' => ['catalog_category_edit_refresh'],
            'unified' => ['catalog_category_edit_unified'],
            'tabbed sidebar' => ['catalog_category_edit_tabbed_sidebar'],
        ];
    }

    /**
     * Core resolves the scope from the `store` request param. Without it in the save URL the save lands
     * on store 0, whatever store view the form was opened at.
     */
    #[DataProvider('definitions')]
    public function testSaveUrlCarriesTheStoreScope(string $id): void
    {
        $file = dirname(__DIR__, 2) . '/view/adminhtml/form/' . $id . '.json';
        $definition = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);

        self::assertContains('store', $definition['settings']['hiddenParams'] ?? []);
    }
}
