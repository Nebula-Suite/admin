<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Guards the licence text that reaches a merchant.
 *
 * Every package under code/ and design/adminhtml/ is installable on its own, so each one needs its
 * own licence text and manifest. A LICENSE.md that lives only at the repository root reaches nobody
 * who installs a single package: they get a composer.json and no licence document.
 */
final class LicenceParityTest extends TestCase
{
    private function packageRoot(): string
    {
        return dirname(__DIR__, 5);
    }

    /**
     * The package directories, relative to the package root.
     *
     * Globbed, so a new module is covered the day it appears. CrudFixture is generator output that
     * is deliberately not a package and never ships.
     *
     * @return list<string>
     */
    private function publishedPrefixes(): array
    {
        $paths = array_merge(
            glob($this->packageRoot() . '/code/Nebula/*', GLOB_ONLYDIR) ?: [],
            glob($this->packageRoot() . '/design/adminhtml/Nebula/*', GLOB_ONLYDIR) ?: []
        );
        $prefixes = [];
        foreach ($paths as $path) {
            if (basename($path) !== 'CrudFixture') {
                $prefixes[] = substr($path, strlen($this->packageRoot()) + 1);
            }
        }
        sort($prefixes);

        return $prefixes;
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
