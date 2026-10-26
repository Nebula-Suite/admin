<?php

declare(strict_types=1);

namespace Nebula\Component\Test\Unit\Etc;

use PHPUnit\Framework\TestCase;
use Nebula\Component\Model\Diagnostics\AreaRegistryCheck;

/**
 * No module in this repository may declare an engine registry in an area
 * `di.xml`. See {@see AreaRegistryCheck} for the mechanism: an area file's
 * argument replaces the global declaration for that area, so one such block
 * discards every registration other modules — third-party ones included —
 * made in `etc/di.xml`. Found when the reference extension module's field type
 * rendered as a text input.
 */
class RegistriesAreDeclaredGloballyTest extends TestCase
{
    public function testNoAreaDiDeclaresAnEngineRegistry(): void
    {
        $root = dirname(__DIR__, 6);
        $offenders = [];

        foreach (glob($root . '/code/*/*/etc/*/di.xml') ?: [] as $file) {
            $xml = (string) file_get_contents($file);
            foreach (AreaRegistryCheck::REGISTRIES as $type) {
                if (str_contains($xml, '<type name="' . $type . '"')) {
                    $offenders[] = substr($file, strlen($root) + 1) . ' declares ' . $type;
                }
            }
        }

        self::assertSame(
            [],
            $offenders,
            "Engine registries must be declared in etc/di.xml (global), never in an area di.xml:\n  "
            . implode("\n  ", $offenders)
        );
    }
}
