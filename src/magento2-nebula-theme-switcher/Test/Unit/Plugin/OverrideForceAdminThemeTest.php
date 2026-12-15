<?php

declare(strict_types=1);

namespace Nebula\ThemeSwitcher\Test\Unit\Plugin;

use Magento\Framework\App\Area;
use Magento\Theme\Model\View\Design;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Nebula\ThemeSwitcher\Helper\Config;
use Nebula\ThemeSwitcher\Plugin\OverrideForceAdminTheme;

/**
 * This plugin is the one place in the free estate where a Pro-adjacent package can take the admin
 * theme away from Nebula. Every path through it that is NOT an override is load bearing, because
 * an accidental override on the storefront area, or on an install that never enabled the module,
 * changes what every page renders as.
 *
 * The oracle here is the returned argument list, which is the mechanism: a `before` plugin's only
 * effect is what it hands the original method. Asserting a rendered page would observe the symptom
 * and would pass for the wrong reasons.
 */
class OverrideForceAdminThemeTest extends TestCase
{
    private const LEGACY = 'Magento/backend';

    /**
     * The control. ForceAdminTheme has already put 'Nebula/backend' in $themeId by the time this
     * runs at sortOrder 200, so "do nothing" means handing that value straight back.
     */
    public function testLeavesTheForcedThemeAloneWhenTheModuleIsDisabled(): void
    {
        $plugin = new OverrideForceAdminTheme(
            $this->config(enabled: false, activeTheme: self::LEGACY)
        );

        $this->assertSame(
            ['Nebula/backend', Area::AREA_ADMINHTML],
            $plugin->beforeSetDesignTheme($this->design(), 'Nebula/backend', Area::AREA_ADMINHTML),
            'A disabled module must not touch the theme even when a legacy one is configured.'
        );
    }

    public function testLeavesTheForcedThemeAloneWhenNebulaIsTheConfiguredTheme(): void
    {
        $plugin = new OverrideForceAdminTheme(
            $this->config(enabled: true, activeTheme: 'Nebula/backend')
        );

        $this->assertSame(
            ['Nebula/backend', Area::AREA_ADMINHTML],
            $plugin->beforeSetDesignTheme($this->design(), 'Nebula/backend', Area::AREA_ADMINHTML)
        );
    }

    /**
     * Added because a mutation run found the default guard was untestable without it. With the
     * theme set to 'Nebula/backend', deleting the guard overrides the forced value with an
     * identical one, so every assertion still passed. Cleared is the case where the two differ:
     * getActiveTheme() is the empty string, and a missing guard hands Magento an empty theme id
     * instead of Nebula.
     */
    public function testLeavesTheForcedThemeAloneWhenTheThemeSettingIsCleared(): void
    {
        $plugin = new OverrideForceAdminTheme($this->config(enabled: true, activeTheme: ''));

        $this->assertSame(
            ['Nebula/backend', Area::AREA_ADMINHTML],
            $plugin->beforeSetDesignTheme($this->design(), 'Nebula/backend', Area::AREA_ADMINHTML),
            'A cleared setting means the default, which is Nebula. It must never mean no theme.'
        );
    }

    public function testOverridesTheForcedThemeWhenALegacyThemeIsConfigured(): void
    {
        $plugin = new OverrideForceAdminTheme(
            $this->config(enabled: true, activeTheme: self::LEGACY)
        );

        $this->assertSame(
            [self::LEGACY, Area::AREA_ADMINHTML],
            $plugin->beforeSetDesignTheme($this->design(), 'Nebula/backend', Area::AREA_ADMINHTML),
            'This is the only case the module exists for.'
        );
    }

    /**
     * A registered child of Nebula is "Nebula active" — its plugins run — and is still the theme
     * the merchant asked for. Branching on isNebulaActive() here would hand ForceAdminTheme's
     * packaged pick back and silently ignore the choice; the plugin branches on the stored value.
     */
    public function testOverridesTheForcedThemeWhenAChildOfNebulaIsConfigured(): void
    {
        $config = $this->createStub(Config::class);
        $config->method('isEnabled')->willReturn(true);
        $config->method('getActiveTheme')->willReturn('Acme/Admin');
        $config->method('isNebulaActive')->willReturn(true);

        $this->assertSame(
            ['Acme/Admin', Area::AREA_ADMINHTML],
            (new OverrideForceAdminTheme($config))
                ->beforeSetDesignTheme($this->design(), 'Nebula/backend', Area::AREA_ADMINHTML)
        );
    }

    /**
     * The area guard. A theme override that leaked into the frontend area would restyle the
     * storefront, which is the worst failure this module could have and the one no admin page
     * would show.
     */
    public function testNeverTouchesANonAdminArea(): void
    {
        $plugin = new OverrideForceAdminTheme(
            $this->config(enabled: true, activeTheme: self::LEGACY)
        );

        $this->assertSame(
            ['Hyva/default', Area::AREA_FRONTEND],
            $plugin->beforeSetDesignTheme($this->design(), 'Hyva/default', Area::AREA_FRONTEND)
        );
    }

    /**
     * Magento calls setDesignTheme() with $area omitted, in which case the area is whatever the
     * Design object is currently on. Reading null as "not admin" would silently disable the module
     * on every such call; reading it as "admin" would restyle the storefront on the frontend ones.
     *
     * @param string $subjectArea what Design::getArea() reports
     */
    #[DataProvider('omittedAreaProvider')]
    public function testFallsBackToTheSubjectsAreaWhenTheAreaArgumentIsOmitted(
        string $subjectArea,
        string $expectedTheme,
        string $because
    ): void {
        $plugin = new OverrideForceAdminTheme(
            $this->config(enabled: true, activeTheme: self::LEGACY)
        );

        $result = $plugin->beforeSetDesignTheme($this->design($subjectArea), 'Nebula/backend');

        $this->assertSame([$expectedTheme, null], $result, $because);
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function omittedAreaProvider(): array
    {
        return [
            'design is on the admin area' => [
                Area::AREA_ADMINHTML,
                self::LEGACY,
                'Omitting the argument is the common call, so the module has to work through it.',
            ],
            'design is on the frontend area' => [
                Area::AREA_FRONTEND,
                'Nebula/backend',
                'Falling back must not turn a frontend call into an admin one.',
            ],
        ];
    }

    /**
     * The area argument is passed through untouched in every branch, including the override. A
     * plugin that returned a different area than it was given would move the call to another area
     * entirely, which is a far larger change than a theme swap and would not show up in the theme
     * assertions above.
     */
    public function testAlwaysPassesTheAreaArgumentThroughUnchanged(): void
    {
        $plugin = new OverrideForceAdminTheme(
            $this->config(enabled: true, activeTheme: self::LEGACY)
        );

        foreach ([Area::AREA_ADMINHTML, Area::AREA_FRONTEND, Area::AREA_CRONTAB, null] as $area) {
            $result = $plugin->beforeSetDesignTheme($this->design(), 'Nebula/backend', $area);
            $this->assertSame($area, $result[1], 'Area changed for ' . var_export($area, true));
        }
    }

    private function config(bool $enabled, string $activeTheme): Config
    {
        $config = $this->createStub(Config::class);
        $config->method('isEnabled')->willReturn($enabled);
        $config->method('getActiveTheme')->willReturn($activeTheme);
        $config->method('isNebulaActive')->willReturn($activeTheme === '' || $activeTheme === 'Nebula/backend');

        return $config;
    }

    private function design(string $area = Area::AREA_ADMINHTML): Design
    {
        $design = $this->createStub(Design::class);
        $design->method('getArea')->willReturn($area);

        return $design;
    }
}
