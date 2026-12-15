<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit;

use Nebula\Component\Model\Definition\Merger;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * A module overlay must be able to add a field to the SEO section of the default category form.
 */
class CategoryEditOverlayTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private function definition(): array
    {
        $file = dirname(__DIR__, 2) . '/view/adminhtml/form/catalog_category_edit.json';

        return json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<int, array<string, mixed>> $nodes
     * @return array<int, string>
     */
    private function ids(array $nodes): array
    {
        $ids = [];
        foreach ($nodes as $node) {
            if (isset($node['id'])) {
                $ids[] = $node['id'];
            }
            $ids = array_merge($ids, $this->ids($node['children'] ?? []));
        }

        return $ids;
    }

    public function testEveryStructuralNodeHasAUniqueId(): void
    {
        $ids = $this->ids($this->definition()['layout']);

        self::assertSame($ids, array_unique($ids));
        self::assertContains('seo_fields_section', $ids);
        self::assertContains('display_settings_section', $ids);
    }

    public function testOverlayFieldLandsInTheSeoSection(): void
    {
        $overlay = [
            'layout' => [[
                'id' => 'general_main_row',
                'children' => [[
                    'id' => 'general_right_column',
                    'children' => [[
                        'id' => 'seo_fields_section',
                        'children' => [['id' => 'robots_fields', 'type' => 'fields', 'fields' => ['robots']]],
                    ]],
                ]],
            ]],
        ];

        $merged = (new Merger(new NullLogger()))->merge([$this->definition(), $overlay]);

        self::assertCount(2, $merged['layout']);
        self::assertSame('category_edit_tabs', $merged['layout'][1]['id']);
        $seo = $merged['layout'][0]['children'][1]['children'][1];
        self::assertSame('seo_fields_section', $seo['id']);
        self::assertSame(
            ['seo_fields', 'seo_preview', 'robots_fields'],
            array_column($seo['children'], 'id')
        );
        self::assertSame(
            ['url_key', 'meta_title', 'meta_keywords', 'meta_description'],
            $seo['children'][0]['fields']
        );
    }
}
