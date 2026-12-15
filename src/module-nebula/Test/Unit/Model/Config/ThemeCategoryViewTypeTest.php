<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit\Model\Config;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Nebula\Core\Model\Config\Source\CategoryViewType;
use Nebula\Core\Model\Config\Theme;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ThemeCategoryViewTypeTest extends TestCase
{
    /**
     * @param string|null $stored
     * @param string $expected
     */
    #[DataProvider('storedValues')]
    public function testFallsBackToTabbedSidebarWhenNothingUsableIsStored(?string $stored, string $expected): void
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->with(Theme::XML_PATH_CATEGORY_VIEW_TYPE)->willReturn($stored);

        $this->assertSame($expected, (new Theme($scopeConfig))->getCategoryViewType());
    }

    /**
     * @return array<string, array{0: string|null, 1: string}>
     */
    public static function storedValues(): array
    {
        return [
            'empty string' => ['', CategoryViewType::TABBED_SIDEBAR],
            'null' => [null, CategoryViewType::TABBED_SIDEBAR],
            'stored standard is kept' => [CategoryViewType::STANDARD, CategoryViewType::STANDARD],
            'stored unified is kept' => [CategoryViewType::UNIFIED, CategoryViewType::UNIFIED],
        ];
    }
}
