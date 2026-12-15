<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit\Model\Theme;

use Magento\Framework\View\Design\Theme\ThemeProviderInterface;
use Magento\Framework\View\Design\ThemeInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Nebula\Core\Model\Theme\ThemeLineage;
use RuntimeException;

/**
 * Three callers share this walk, and the theme switcher's answer to "is Nebula
 * rendering?" now hangs off it. The cases that matter are the ones an exact
 * path comparison got wrong (a child, a grandchild) and the ones a careless
 * generalisation would get wrong (an unregistered path, an unrelated theme, a
 * chain that loops).
 */
class ThemeLineageTest extends TestCase
{
    private ThemeProviderInterface&MockObject $themeProvider;

    private ThemeLineage $lineage;

    protected function setUp(): void
    {
        $this->themeProvider = $this->createMock(ThemeProviderInterface::class);
        $this->lineage = new ThemeLineage($this->themeProvider);
    }

    public function testThePackagedThemeIsFamilyWithoutALookup(): void
    {
        $this->themeProvider->expects(self::never())->method('getThemeByFullPath');

        self::assertTrue($this->lineage->isNebulaFamily('Nebula/backend'));
    }

    public function testThePackagedThemeIsNotItsOwnDescendant(): void
    {
        $this->themeProvider->method('getThemeByFullPath')->willReturn($this->theme(24, []));

        self::assertFalse($this->lineage->isDescendant('Nebula/backend'));
    }

    public function testADirectChildIsADescendant(): void
    {
        $this->themeProvider->method('getThemeByFullPath')
            ->with('adminhtml/Acme/Admin')
            ->willReturn($this->theme(7, ['adminhtml/Nebula/backend']));

        self::assertTrue($this->lineage->isDescendant('Acme/Admin'));
        self::assertTrue($this->lineage->isNebulaFamily('Acme/Admin'));
    }

    public function testAGrandchildIsADescendant(): void
    {
        $this->themeProvider->method('getThemeByFullPath')
            ->willReturn($this->theme(8, ['adminhtml/Acme/Admin', 'adminhtml/Nebula/backend']));

        self::assertTrue($this->lineage->isDescendant('Acme/Deep'));
    }

    public function testAnUnrelatedThemeIsNotFamily(): void
    {
        // Mage-OS's admin theme: registered, and a child — of Magento/backend.
        $this->themeProvider->method('getThemeByFullPath')
            ->willReturn($this->theme(23, ['adminhtml/Magento/backend']));

        self::assertFalse($this->lineage->isNebulaFamily('MageOS/m137-admin-theme'));
    }

    public function testAPathThatIsNotInTheTableIsNotFamily(): void
    {
        // The provider returns an unloaded model, not null, for an absent row.
        $this->themeProvider->method('getThemeByFullPath')->willReturn($this->theme(null, []));

        self::assertFalse($this->lineage->isNebulaFamily('Acme/Missing'));
    }

    public function testALoopingParentChainTerminates(): void
    {
        $a = $this->createMock(ThemeInterface::class);
        $b = $this->createMock(ThemeInterface::class);
        $a->method('getId')->willReturn(9);
        $a->method('getFullPath')->willReturn('adminhtml/Acme/Loop');
        $a->method('getParentTheme')->willReturn($b);
        $b->method('getFullPath')->willReturn('adminhtml/Acme/Other');
        $b->method('getParentTheme')->willReturn($a);
        $this->themeProvider->method('getThemeByFullPath')->willReturn($a);

        self::assertFalse($this->lineage->isDescendant('Acme/Loop'));
    }

    public function testALookupFailureIsTheCallersProblem(): void
    {
        $this->themeProvider->method('getThemeByFullPath')
            ->willThrowException(new RuntimeException('theme table missing'));

        $this->expectException(RuntimeException::class);
        $this->lineage->isDescendant('Acme/Admin');
    }

    public function testTheAnswerIsMemoisedPerPath(): void
    {
        // ~20 plugins ask per request; the theme table is read once per path.
        $this->themeProvider->expects(self::exactly(2))->method('getThemeByFullPath')
            ->willReturnCallback(fn (string $fullPath): ThemeInterface => match ($fullPath) {
                'adminhtml/Acme/Admin' => $this->theme(7, ['adminhtml/Nebula/backend']),
                'adminhtml/Magento/backend' => $this->theme(3, []),
            });

        self::assertTrue($this->lineage->isDescendant('Acme/Admin'));
        self::assertTrue($this->lineage->isDescendant('Acme/Admin'));
        self::assertFalse($this->lineage->isDescendant('Magento/backend'));
        self::assertFalse($this->lineage->isDescendant('Magento/backend'));
    }

    /**
     * @param array<int, string> $ancestorFullPaths walked from the theme upward
     */
    private function theme(?int $id, array $ancestorFullPaths): ThemeInterface&MockObject
    {
        $theme = $this->createMock(ThemeInterface::class);
        $theme->method('getId')->willReturn($id);

        $parent = null;
        foreach (array_reverse($ancestorFullPaths) as $fullPath) {
            $ancestor = $this->createMock(ThemeInterface::class);
            $ancestor->method('getFullPath')->willReturn($fullPath);
            $ancestor->method('getParentTheme')->willReturn($parent);
            $parent = $ancestor;
        }

        $theme->method('getParentTheme')->willReturn($parent);

        return $theme;
    }
}
