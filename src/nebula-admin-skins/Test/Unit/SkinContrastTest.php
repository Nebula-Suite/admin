<?php

declare(strict_types=1);

namespace Nebula\AdminSkins\Test\Unit;

use Nebula\Skin\Model\Contrast;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The checks Nebula_Skin runs on its own skins, run on these thirteen and on Nebula_Skin's six.
 *
 * Nebula's tests do not apply the gradient and link checks, so without this a skin is never measured on them.
 */
class SkinContrastTest extends TestCase
{
    private const PRIMARY_VAR = '--nebula-button-primary-bg';
    private const HEX = '/^#([0-9a-f]{3}|[0-9a-f]{6})$/i';
    private const GRADIENT_VAR = '--nebula-button-primary-gradient';

    /** Tokens that paint a surface only, so a gradient is a valid value for them. */
    private const SURFACE_ONLY = [
        '--nebula-header-bg',
        '--nebula-fieldset-header-bg',
        '--nebula-button-bg',
        '--nebula-button-primary-gradient',
        '--nebula-button-primary-gradient-hover',
    ];

    /**
     * @param array<string, string> $variables
     */
    #[DataProvider('skinModes')]
    public function testRowsAndBooleanLabelsRemainReadable(array $variables): void
    {
        $contrast = new Contrast();
        $this->assertNotSame($variables['--nebula-bg-primary'], $variables['--nebula-grid-row-alt-bg']);
        foreach (
            [
            ['--nebula-bg-primary', '--nebula-text-secondary'],
            ['--nebula-grid-row-alt-bg', '--nebula-text-secondary'],
            ['--nebula-boolean-yes-bg', '--nebula-boolean-yes-color'],
            ['--nebula-boolean-no-bg', '--nebula-boolean-no-color'],
            ] as [$background, $foreground]
        ) {
            $this->assertGreaterThanOrEqual(
                Contrast::AA,
                $contrast->ratio($variables[$background], $variables[$foreground]),
                $foreground . ' on ' . $background
            );
        }
    }

    #[DataProvider('skinPrimaries')]
    public function testTheComputedForegroundClearsAa(string $skin, string $mode, string $primary): void
    {
        $contrast = new Contrast();
        $ratio = $contrast->ratio($primary, $contrast->foregroundFor($primary));

        $this->assertGreaterThanOrEqual(Contrast::AA, $ratio, sprintf('%s/%s primary %s', $skin, $mode, $primary));
    }

    /**
     * A gradient is not a colour: in a token that stylesheets use as `color`, `border-color` or
     * `outline` it makes every such declaration invalid (#102).
     *
     * @param array<string, string> $variables
     */
    #[DataProvider('skinModes')]
    public function testOnlySurfaceTokensHoldAGradient(array $variables): void
    {
        foreach ($variables as $name => $value) {
            if (in_array($name, self::SURFACE_ONLY, true) || !is_string($value)) {
                continue;
            }
            $this->assertStringNotContainsString('gradient(', $value, $name . ' is used as a colour');
        }
    }

    /**
     * The loader computes a foreground only for a flat fill, so a gradient keeps the stylesheet's
     * white label and every stop has to carry it.
     */
    #[DataProvider('gradientStops')]
    public function testEveryGradientStopCarriesTheDefaultForeground(string $skin, string $mode, string $stop): void
    {
        $this->assertGreaterThanOrEqual(
            Contrast::AA,
            (new Contrast())->ratio($stop, Contrast::ON_DARK),
            sprintf('%s/%s gradient stop %s under a white label', $skin, $mode, $stop)
        );
    }

    /**
     * Links draw `--nebula-link`, which falls back to the primary in light mode and to the lightest brand hue in dark.
     */
    #[DataProvider('skinLinks')]
    public function testLinkClearsAaOnThePage(string $skin, string $mode, string $link, string $page): void
    {
        $this->assertGreaterThanOrEqual(
            Contrast::AA,
            (new Contrast())->ratio($link, $page),
            sprintf('%s/%s link %s on %s', $skin, $mode, $link, $page)
        );
    }

    public function testEverySkinIsCovered(): void
    {
        $this->assertCount(38, self::skinModes());
        $this->assertCount(38, self::skinLinks());
        // Nostalgia fills with a gradient in both modes, which the hex check skips.
        $this->assertGreaterThanOrEqual(36, count(self::skinPrimaries()));
    }

    /**
     * @return array<string, array{array<string, string>}>
     */
    public static function skinModes(): array
    {
        $cases = [];
        foreach (self::skins() as $skin) {
            $cases[$skin['id'] . '/light'] = [$skin['custom']];
            $cases[$skin['id'] . '/dark'] = [array_merge($skin['custom'], $skin['dark'])];
        }

        return $cases;
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function skinPrimaries(): array
    {
        $cases = [];
        foreach (self::skins() as $skin) {
            foreach (['custom', 'dark'] as $mode) {
                $primary = $skin[$mode][self::PRIMARY_VAR] ?? null;
                if (is_string($primary) && preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $primary)) {
                    $cases[$skin['id'] . '/' . $mode] = [$skin['id'], $mode, $primary];
                }
            }
        }

        return $cases;
    }

    /**
     * @return array<string, array{string, string, string, string}>
     */
    public static function skinLinks(): array
    {
        $cases = [];
        foreach (self::skins() as $skin) {
            foreach (['light' => ['custom'], 'dark' => ['custom', 'dark']] as $mode => $sections) {
                $variables = [];
                foreach ($sections as $section) {
                    $variables = array_merge($variables, $skin[$section]);
                }
                $link = $variables['--nebula-link'] ?? ($mode === 'light'
                    ? ($variables['--nebula-primary']
                        ?? $variables['--nebula-button-primary-bg']
                        ?? $skin['colors']['--color-nebula-600'])
                    : $skin['colors']['--color-nebula-300']);
                if (preg_match(self::HEX, $link) === 1) {
                    $cases[$skin['id'] . '/' . $mode] = [$skin['id'], $mode, $link, $variables['--nebula-bg-primary']];
                }
            }
        }

        return $cases;
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function gradientStops(): array
    {
        $cases = [];
        foreach (self::skins() as $skin) {
            foreach (['custom', 'dark'] as $mode) {
                $primary = $skin[$mode][self::GRADIENT_VAR] ?? null;
                if (!is_string($primary) || !str_contains($primary, 'gradient(')) {
                    continue;
                }
                preg_match_all('/#(?:[0-9a-f]{6}|[0-9a-f]{3})\b/i', $primary, $stops);
                foreach ($stops[0] as $stop) {
                    $cases[$skin['id'] . '/' . $mode . '/' . $stop] = [$skin['id'], $mode, $stop];
                }
            }
        }

        return $cases;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function skins(): array
    {
        $skins = [];
        $coreDir = dirname((string) (new \ReflectionClass(Contrast::class))->getFileName(), 2);
        $files = array_merge(
            glob(dirname(__DIR__, 2) . '/view/adminhtml/nebula/skin/*.json') ?: [],
            glob($coreDir . '/view/adminhtml/nebula/skin/*.json') ?: []
        );
        foreach ($files as $file) {
            $skins[] = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        }

        return $skins;
    }
}
