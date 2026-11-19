<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit\Model;

use Composer\InstalledVersions;
use Nebula\Core\Model\Edition;
use PHPUnit\Framework\TestCase;

/**
 * The tier decides whether a Pro install is shown a sales prompt. Wrong in the Free direction is a
 * wrong label; wrong in the Pro direction would be a false sales claim.
 */
class EditionTest extends TestCase
{
    public function testTheTierIsTheNebulaProMetapackage(): void
    {
        self::assertSame('nebula/pro', Edition::PRO_PACKAGE);
    }

    public function testTheMetapackageBeingInstalledMakesItPro(): void
    {
        $this->withComposerVersions(
            [Edition::PRO_PACKAGE => [
                'pretty_version' => '9.9.9-witness',
                'version' => '9.9.9.0-witness',
                'reference' => null,
                'type' => 'metapackage',
                'install_path' => null,
                'aliases' => [],
                'dev_requirement' => false,
            ]],
            fn () => self::assertTrue((new Edition())->isPro())
        );
    }

    public function testWithoutTheMetapackageItIsFree(): void
    {
        $this->withComposerVersions([], fn () => self::assertFalse((new Edition())->isPro()));
    }

    /**
     * An unreadable Composer runtime answers Free: understating the tier is the safe direction.
     */
    public function testAnUnreadableComposerRuntimeIsFree(): void
    {
        $unreadable = new class implements \ArrayAccess {
            public function offsetExists(mixed $offset): bool
            {
                throw new \RuntimeException('installed.php unreadable');
            }

            public function offsetGet(mixed $offset): mixed
            {
                throw new \RuntimeException('installed.php unreadable');
            }

            public function offsetSet(mixed $offset, mixed $value): void
            {
            }

            public function offsetUnset(mixed $offset): void
            {
            }
        };

        $this->withComposerVersions($unreadable, fn () => self::assertFalse((new Edition())->isPro()));
    }

    /**
     * Makes the injected package list the only thing Composer answers from, then restores it.
     *
     * Composer lists every registered autoloader's installed.php before the reloaded data and the
     * first match wins, so on an install that really has Pro the injected data would be shadowed.
     *
     * @param array<string, mixed>|\ArrayAccess $versions
     * @param callable $assertion
     */
    private function withComposerVersions(array|\ArrayAccess $versions, callable $assertion): void
    {
        $class = new \ReflectionClass(InstalledVersions::class);
        $canGetVendors = $class->getProperty('canGetVendors');
        $byVendor = $class->getProperty('installedByVendor');
        $previous = [$canGetVendors->getValue(), $byVendor->getValue()];
        $restore = InstalledVersions::getRawData();

        $canGetVendors->setValue(null, false);
        $byVendor->setValue(null, []);
        InstalledVersions::reload(['root' => $restore['root'], 'versions' => $versions]);
        try {
            $assertion();
        } finally {
            InstalledVersions::reload($restore);
            $canGetVendors->setValue(null, $previous[0]);
            $byVendor->setValue(null, $previous[1]);
        }
    }
}
