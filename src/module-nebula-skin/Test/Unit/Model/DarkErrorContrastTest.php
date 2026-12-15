<?php

declare(strict_types=1);

namespace Nebula\Skin\Test\Unit\Model;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Nebula\Skin\Model\Contrast;

/**
 * Error text is readable on the dark surfaces of every skin (nebula-admin#340).
 *
 * A skin that states `--nebula-color-error` only for light mode leaks that red into dark, where it
 * measured 2.26:1 on the slate panel. The effective dark colour is the dark override, else the
 * accessibility one, else the light one.
 */
class DarkErrorContrastTest extends TestCase
{
    private const ERROR = '--nebula-color-error';
    private const SURFACES = ['--nebula-bg-primary', '--nebula-bg-secondary', '--nebula-page-bg'];

    #[DataProvider('skins')]
    public function testDarkErrorTextClearsAaOnTheMainSurfaces(string $name, array $skin): void
    {
        $contrast = new Contrast();
        $error = $skin['dark'][self::ERROR]
            ?? $skin['accessibility'][self::ERROR]
            ?? $skin['custom'][self::ERROR]
            ?? '#ef4444';

        foreach (self::SURFACES as $surface) {
            $background = $skin['dark'][$surface] ?? null;
            if (!is_string($background)) {
                continue;
            }
            $this->assertGreaterThanOrEqual(
                Contrast::AA,
                $contrast->ratio($error, $background),
                sprintf('%s dark: %s on %s (%s)', $name, $error, $background, $surface)
            );
        }
    }

    #[DataProvider('skins')]
    public function testErrorFillKeepsWhiteTextReadableInDark(string $name, array $skin): void
    {
        $solid = $skin['dark']['--nebula-color-error-solid']
            ?? $skin['accessibility']['--nebula-color-error-solid']
            ?? $skin['custom']['--nebula-color-error-solid']
            ?? '#dc2626';
        $onPrimary = $skin['dark']['--nebula-on-primary'] ?? $skin['custom']['--nebula-on-primary'] ?? '#ffffff';

        $this->assertGreaterThanOrEqual(
            Contrast::AA,
            (new Contrast())->ratio($onPrimary, $solid),
            sprintf('%s dark: %s on error fill %s', $name, $onPrimary, $solid)
        );
    }

    /**
     * @return array<string, array{string, array<string, mixed>}>
     */
    public static function skins(): array
    {
        $cases = [];

        foreach (glob(dirname(__DIR__, 3) . '/view/adminhtml/nebula/skin/*.json') ?: [] as $file) {
            $skin = json_decode((string) file_get_contents($file), true);
            if (is_array($skin)) {
                $cases[basename($file, '.json')] = [basename($file, '.json'), $skin];
            }
        }

        return $cases;
    }
}
