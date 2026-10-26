<?php

declare(strict_types=1);

namespace Nebula\Store\Test\Unit\ViewModel;

use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Component\ComponentRegistrarInterface;
use Magento\Framework\View\Design\Theme\ThemeProviderInterface;
use Magento\Framework\View\Design\ThemeInterface;
use PHPUnit\Framework\TestCase;
use Nebula\Store\ViewModel\ThemeFiles;

/**
 * The column exists to catch a row whose files are gone. The test that matters most is the one
 * that keeps it QUIET: a well-formed virtual theme has no path of its own and is not broken, and
 * flagging every skin on the install would make the column worthless within a day.
 */
final class ThemeFilesTest extends TestCase
{
    public function testARowWhoseDirectoryIsNotRegisteredIsFlagged(): void
    {
        $viewModel = $this->viewModel('frontend/Siteation/Nft', null);

        self::assertTrue($viewModel->claimsMissingDirectory(7));
    }

    public function testARowWhoseDirectoryIsRegisteredIsNotFlagged(): void
    {
        $viewModel = $this->viewModel('frontend/Siteation/Nft', '/var/www/app/design/frontend/Siteation/Nft');

        self::assertFalse($viewModel->claimsMissingDirectory(7));
    }

    /**
     * Magento's own `createVirtualTheme()` leaves `theme_path` null, so `getFullPath()` is null and
     * the theme defers to its physical parent. The registrar must not even be asked: it has no
     * entry for a theme that claims no directory, so asking would flag every skin on the install.
     */
    public function testAVirtualThemeWithNoPathIsNotFlagged(): void
    {
        $registrar = $this->createMock(ComponentRegistrarInterface::class);
        $registrar->expects(self::never())->method('getPath');

        $viewModel = new ThemeFiles($this->themeProvider(null), $registrar);

        self::assertFalse($viewModel->claimsMissingDirectory(12));
    }

    /**
     * An id with no row behind it comes back as an UNLOADED theme, not as null: `getThemeById()`
     * returns `$this->themeFactory->create()` and loads into it, so the id is what says whether the
     * row exists. A mock returning null would be asserting about a case the framework cannot
     * produce.
     */
    public function testAnIdThatResolvesToNoThemeIsNotFlagged(): void
    {
        $unloaded = $this->createMock(ThemeInterface::class);
        $unloaded->method('getId')->willReturn(null);
        $unloaded->expects(self::never())->method('getFullPath');

        $provider = $this->createMock(ThemeProviderInterface::class);
        $provider->method('getThemeById')->willReturn($unloaded);

        $registrar = $this->createMock(ComponentRegistrarInterface::class);
        $registrar->expects(self::never())->method('getPath');

        self::assertFalse((new ThemeFiles($provider, $registrar))->claimsMissingDirectory(999));
    }

    public function testNoIdAtAllIsNotFlagged(): void
    {
        $provider = $this->createMock(ThemeProviderInterface::class);
        $provider->expects(self::never())->method('getThemeById');

        $registrar = $this->createMock(ComponentRegistrarInterface::class);
        $registrar->expects(self::never())->method('getPath');

        $viewModel = new ThemeFiles($provider, $registrar);

        self::assertFalse($viewModel->claimsMissingDirectory(null));
        self::assertFalse($viewModel->claimsMissingDirectory(''));
    }

    private function viewModel(?string $fullPath, ?string $registeredPath): ThemeFiles
    {
        $registrar = $this->createMock(ComponentRegistrarInterface::class);
        $registrar->method('getPath')
            ->with(ComponentRegistrar::THEME, (string) $fullPath)
            ->willReturn($registeredPath);

        return new ThemeFiles($this->themeProvider($fullPath), $registrar);
    }

    private function themeProvider(?string $fullPath): ThemeProviderInterface
    {
        $theme = $this->createMock(ThemeInterface::class);
        $theme->method('getId')->willReturn(7);
        $theme->method('getFullPath')->willReturn($fullPath);

        $provider = $this->createMock(ThemeProviderInterface::class);
        $provider->method('getThemeById')->willReturn($theme);

        return $provider;
    }
}
