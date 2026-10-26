<?php

declare(strict_types=1);

namespace Nebula\ThemeSwitcher\Test\Unit\Model;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Nebula\ThemeSwitcher\Helper\Config;
use Nebula\ThemeSwitcher\Model\AdminThemeState;

/**
 * Every Nebula replacement in the estate stands down on a false from this class, so a wrong false
 * is a stock admin under Nebula's theme: unstyled Magento markup on Nebula's page shell. That is
 * why the disabled case is tested at all — it is the one that looks like it should read the
 * setting and must not.
 */
class AdminThemeStateTest extends TestCase
{
    /**
     * @param string $configuredTheme what the switcher has stored
     */
    #[DataProvider('themeProvider')]
    public function testAnswersForTheConfiguredTheme(
        bool $enabled,
        string $configuredTheme,
        bool $expected,
        string $because
    ): void {
        $config = $this->createStub(Config::class);
        $config->method('isEnabled')->willReturn($enabled);
        $config->method('isNebulaActive')->willReturn(
            $configuredTheme === '' || $configuredTheme === 'Nebula/backend'
        );

        $this->assertSame($expected, (new AdminThemeState($config))->isNebulaRendering(), $because);
    }

    /**
     * @return array<string, array{0: bool, 1: string, 2: bool, 3: string}>
     */
    public static function themeProvider(): array
    {
        return [
            'nebula configured' => [
                true,
                'Nebula/backend',
                true,
                'The ordinary case.',
            ],
            'legacy configured' => [
                true,
                'Magento/backend',
                false,
                'The only case that answers false, and the reason this class exists.',
            ],
            'setting cleared' => [
                true,
                '',
                true,
                'Cleared means the default, which is Nebula. It has never meant no theme.',
            ],
            'module disabled while a legacy theme is configured' => [
                false,
                'Magento/backend',
                true,
                'A disabled module stops overriding the forced theme, so Nebula IS rendering. '
                . 'Reading the setting here would stand every replacement down under Nebula.',
            ],
        ];
    }
}
