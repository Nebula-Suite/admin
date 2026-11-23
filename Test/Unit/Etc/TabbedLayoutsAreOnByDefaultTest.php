<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit\Etc;

use Nebula\Core\Model\Config\Source\CategoryViewType;
use PHPUnit\Framework\TestCase;

/**
 * A shop with nothing stored gets the tabbed edit screens and the tabbed sidebar category view.
 * Stored values win over config.xml, so this only pins what a fresh install sees.
 */
class TabbedLayoutsAreOnByDefaultTest extends TestCase
{
    public function testTabbedEditLayoutsAreOn(): void
    {
        $this->assertSame('1', $this->theme('use_tabbed_edit_layouts'));
    }

    public function testCategoryViewIsTabbedSidebar(): void
    {
        $this->assertSame(CategoryViewType::TABBED_SIDEBAR, $this->theme('category_view_type'));
    }

    /**
     * @param string $field
     * @return string
     */
    private function theme(string $field): string
    {
        $config = simplexml_load_file(dirname(__DIR__, 3) . '/etc/config.xml');

        return (string) $config->default->nebula->theme->{$field};
    }
}
