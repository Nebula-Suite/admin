<?php

declare(strict_types=1);

namespace Nebula\Skin\Test\Unit\Model;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Nebula\Skin\Model\Contrast;

/**
 * Error text is readable on every light surface of every skin (nebula-admin#342).
 */
class LightErrorContrastTest extends TestCase
{
    private const SURFACES = ['--nebula-bg-primary', '--nebula-bg-secondary', '--nebula-bg-tertiary', '--nebula-page-bg'];

    #[DataProvider('skins')]
    public function testLightErrorTextClearsAaOnEverySurface(string $name, array $skin): void
    {
        $error = $skin['accessibility']['--nebula-color-error'] ?? $skin['custom']['--nebula-color-error'] ?? '#ef4444';

        foreach (self::SURFACES as $surface) {
            $background = $skin['accessibility'][$surface] ?? $skin['custom'][$surface] ?? null;
            if (!is_string($background)) {
                continue;
            }
            $this->assertGreaterThanOrEqual(
                Contrast::AA,
                (new Contrast())->ratio($error, $background),
                sprintf('%s light: %s on %s (%s)', $name, $error, $background, $surface)
            );
        }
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
