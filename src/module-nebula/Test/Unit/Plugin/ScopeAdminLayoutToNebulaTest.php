<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit\Plugin;

use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\File;
use Magento\Framework\View\Layout\File\Collector\Aggregated;
use PHPUnit\Framework\TestCase;
use Nebula\Core\Plugin\ScopeAdminLayoutToNebula;

class ScopeAdminLayoutToNebulaTest extends TestCase
{
    private ScopeAdminLayoutToNebula $plugin;

    protected function setUp(): void
    {
        $this->plugin = new ScopeAdminLayoutToNebula();
    }

    public function testNebulaKeepsEveryFile(): void
    {
        $files = $this->files(['Nebula_Theme', 'Nebula_Core', 'Magento_Sales']);

        $result = $this->collect($files, $this->theme('Nebula/backend'));

        $this->assertSame($files, $result);
    }

    public function testMultiblogKeepsItsAdminLayoutsUnderOtherThemes(): void
    {
        $files = $this->files(['Nebula_Multiblog', 'Nebula_MultiblogComments', 'Nebula_Theme']);
        $result = $this->collect($files, $this->theme('Magento/backend'));
        self::assertSame(['Nebula_Multiblog', 'Nebula_MultiblogComments'], $this->modules($result));
    }

    public function testStorefrontModulesKeepTheirAdminFilesUnderOtherThemes(): void
    {
        $files = $this->files(['Nebula_StorefrontCore', 'Nebula_StorefrontPro', 'Nebula_Theme']);
        $result = $this->collect($files, $this->theme('Magento/backend'));
        self::assertSame(['Nebula_StorefrontCore', 'Nebula_StorefrontPro'], $this->modules($result));
    }

    public function testAnotherAdminThemeLosesNebulaLayout(): void
    {
        $files = $this->files(['Nebula_Theme', 'Nebula_Grid', 'Magento_Sales']);

        $result = $this->collect($files, $this->theme('Magento/backend'));

        $this->assertSame(['Magento_Sales'], $this->modules($result));
    }

    /**
     * The switcher is how a merchant gets back to Nebula and the passkey module is how they get
     * in. Neither replaces a core screen, and gating either would strand someone.
     */
    public function testTheEscapeHatchesSurvive(): void
    {
        $files = $this->files([
            'Nebula_Theme',
            'Nebula_ThemeSwitcher',
            'Nebula_Passkey',
        ]);

        $result = $this->collect($files, $this->theme('MageOS/m137-admin-theme'));

        $this->assertSame(
            ['Nebula_ThemeSwitcher', 'Nebula_Passkey'],
            $this->modules($result)
        );
    }

    /**
     * A theme inheriting from Nebula loads Nebula's stylesheet, so it is a Nebula theme here.
     */
    public function testAThemeInheritingNebulaKeepsEveryFile(): void
    {
        $files = $this->files(['Nebula_Theme', 'Magento_Sales']);

        $result = $this->collect($files, $this->theme('Acme/nebula-child', ['Nebula/backend']));

        $this->assertSame($files, $result);
    }

    /**
     * An admin request that emulates the frontend — a CMS or newsletter preview — builds a
     * frontend theme's layout through this same collector instance.
     */
    public function testFrontendLayoutIsUntouched(): void
    {
        $files = $this->files(['Nebula_Theme', 'Magento_Sales']);

        $result = $this->collect($files, $this->theme('Magento/luma', [], 'frontend'));

        $this->assertSame($files, $result);
    }

    public function testTheGatedPrefixesAreConfigurable(): void
    {
        $plugin = new ScopeAdminLayoutToNebula(['Acme_']);
        $files = $this->files(['Acme_Something', 'Nebula_Theme']);

        $result = $plugin->afterGetFiles(
            $this->createStub(Aggregated::class),
            $files,
            $this->theme('Magento/backend'),
            '*.xml'
        );

        $this->assertSame(['Nebula_Theme'], $this->modules($result));
    }

    /**
     * @param \Magento\Framework\View\File[] $files
     * @return \Magento\Framework\View\File[]
     */
    private function collect(array $files, ThemeInterface $theme): array
    {
        return $this->plugin->afterGetFiles(
            $this->createStub(Aggregated::class),
            $files,
            $theme,
            '*.xml'
        );
    }

    /**
     * @param array<int, string> $modules
     * @return \Magento\Framework\View\File[]
     */
    private function files(array $modules): array
    {
        return array_map(
            fn (string $module): File => new File('/layout/default.xml', $module),
            $modules
        );
    }

    /**
     * @param \Magento\Framework\View\File[] $files
     * @return array<int, string>
     */
    private function modules(array $files): array
    {
        return array_map(static fn (File $file): string => (string) $file->getModule(), $files);
    }

    /**
     * @param array<int, string> $ancestorCodes
     */
    private function theme(
        string $code,
        array $ancestorCodes = [],
        string $area = 'adminhtml'
    ): ThemeInterface {
        $ancestors = [];
        foreach ($ancestorCodes as $ancestorCode) {
            $ancestor = $this->createStub(ThemeInterface::class);
            $ancestor->method('getCode')->willReturn($ancestorCode);
            $ancestors[] = $ancestor;
        }

        $theme = $this->createStub(ThemeInterface::class);
        $theme->method('getCode')->willReturn($code);
        $theme->method('getArea')->willReturn($area);
        $theme->method('getInheritedThemes')->willReturn($ancestors);

        return $theme;
    }
}
