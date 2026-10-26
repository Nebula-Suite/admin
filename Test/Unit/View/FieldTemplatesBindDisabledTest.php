<?php

declare(strict_types=1);

namespace Nebula\Form\Test\Unit\View;

use PHPUnit\Framework\TestCase;

/**
 * A model-backed field shows the `disabled` its model holds, not only the one it had at render.
 *
 * `disabledWhen` disables a field by setting its model's `disabled`, which is what `serialize()` reads.
 * The simple form's field templates wrote `disabled` once at render, so a field disabled later still
 * looked editable: an admin could pick a value that was never posted. The EAV renderer binds it already.
 */
class FieldTemplatesBindDisabledTest extends TestCase
{
    private const TEMPLATES = __DIR__ . '/../../../view/adminhtml/templates/field/';

    /**
     * @return array<string, array{string}>
     */
    public static function templates(): array
    {
        $cases = [];
        foreach (glob(self::TEMPLATES . '*.phtml') ?: [] as $path) {
            $source = (string) file_get_contents($path);
            if (str_contains($source, "\$isDisabled ? ' disabled'") && str_contains($source, 'nebulaField_')) {
                $cases[basename($path)] = [$path];
            }
        }

        return $cases;
    }

    public function testModelBackedTemplatesExist(): void
    {
        self::assertGreaterThanOrEqual(9, count(self::templates()), 'the glob found the field templates');
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('templates')]
    public function testTheControlFollowsItsModel(string $path): void
    {
        self::assertStringContainsString(':disabled="disabled"', (string) file_get_contents($path), basename($path));
    }
}
