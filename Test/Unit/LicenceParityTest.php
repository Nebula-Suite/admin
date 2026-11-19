<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Guards the licence text that reaches a merchant.
 *
 * The split workflow publishes each prefix in dev-tools/splits.json as its own read-only
 * mirror, and it copies that subtree and nothing else. A LICENSE.md that lives only at the
 * monorepo root therefore reaches nobody who installs a package from its mirror: they get a
 * composer.json and no licence document.
 */
final class LicenceParityTest extends TestCase
{
    private function packageRoot(): string
    {
        return dirname(__DIR__, 5);
    }

    /**
     * The prefixes the split publishes, relative to the package root.
     *
     * Read from splits.json rather than globbed, because that file is already the single
     * source of truth for what becomes a mirror. A glob would drift from it in either
     * direction and only one of those directions fails visibly.
     *
     * @return list<string>
     */
    private function publishedPrefixes(): array
    {
        $map = json_decode(
            (string) file_get_contents($this->packageRoot() . '/dev-tools/splits.json'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        return array_column($map['splits'], 'prefix');
    }

    public function testEveryPublishedPackageCarriesTheLicence(): void
    {
        $missing = [];
        foreach ($this->publishedPrefixes() as $prefix) {
            if (!is_file($this->packageRoot() . '/' . $prefix . '/LICENSE.md')) {
                $missing[] = $prefix;
            }
        }

        $this->assertSame([], $missing, 'Published packages ship without licence text: ' . implode(', ', $missing));
    }

    public function testEveryCopyIsIdenticalToTheRoot(): void
    {
        $canonical = (string) file_get_contents($this->packageRoot() . '/LICENSE.md');

        foreach ($this->publishedPrefixes() as $prefix) {
            $copy = $this->packageRoot() . '/' . $prefix . '/LICENSE.md';
            if (!is_file($copy)) {
                continue;
            }

            $this->assertSame(
                $canonical,
                (string) file_get_contents($copy),
                $prefix . '/LICENSE.md has drifted from the root LICENSE.md'
            );
        }
    }

    public function testEveryPublishedPackageDeclaresTheDualLicence(): void
    {
        $wrong = [];
        foreach ($this->publishedPrefixes() as $prefix) {
            $manifest = json_decode(
                (string) file_get_contents($this->packageRoot() . '/' . $prefix . '/composer.json'),
                true,
                512,
                JSON_THROW_ON_ERROR
            );
            if (($manifest['license'] ?? null) !== ['OSL-3.0', 'AFL-3.0']) {
                $wrong[] = $prefix;
            }
        }

        $this->assertSame([], $wrong, 'Packages not declaring OSL-3.0 and AFL-3.0: ' . implode(', ', $wrong));
    }

    public function testTheLicenceTextNamesBothLicencesWithLinks(): void
    {
        $text = (string) file_get_contents($this->packageRoot() . '/LICENSE.md');

        $this->assertStringContainsString('https://opensource.org/license/osl-3-0', $text);
        $this->assertStringContainsString('https://opensource.org/license/afl-3-0', $text);
    }
}
