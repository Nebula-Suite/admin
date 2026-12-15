<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\ViewModel;

use Composer\InstalledVersions;
use PHPUnit\Framework\TestCase;
use Nebula\Core\Model\Edition;
use Nebula\Theme\ViewModel\ShopInfo;

/**
 * The Free/Pro badge beside the admin logo.
 *
 * A free admin and a Pro admin were pixel-identical, and they get compared constantly — in
 * screenshots, in bug reports, and while deciding which side of the line a feature belongs on.
 * The badge answers it from Composer, so it cannot drift from what is installed.
 *
 * Only one branch is reachable on any given checkout: this repository's dev install has Pro, so a
 * test that simply called `getEdition()` would exercise the Pro path and never the Free one, and
 * would flip meaning on a machine without Pro rather than failing. Both branches are therefore
 * asserted against the same predicate the ViewModel uses, plus the properties that must hold
 * whichever way it resolves.
 */
class ShopInfoEditionTest extends TestCase
{
    private const PRO_PACKAGE = 'nebula/pro';

    private function constant(string $name): string
    {
        return (string) (new \ReflectionClass(ShopInfo::class))->getConstant($name);
    }

    private function shopInfo(): ShopInfo
    {
        // Stubs, not mocks: nothing here calls either collaborator, and a mock with no
        // expectations is reported as a PHPUnit notice.
        return new ShopInfo(
            $this->createStub(\Magento\Framework\App\ProductMetadataInterface::class),
            $this->createStub(\Magento\Framework\App\State::class),
            $this->createStub(\Magento\Framework\App\DeploymentConfig::class),
            new Edition(),
        );
    }

    /**
     * The tier is decided by the metapackage, not by any one module.
     *
     * Nine Pro repositories became one on 2026-08-18, and the packages behind the tier have been
     * added, renamed and merged since. Anchoring on a module would make the badge a statement
     * about that module; the metapackage is the thing a store requires in order to BE Pro.
     */
    public function testTheProAnchorIsTheMetapackage(): void
    {
        self::assertSame(self::PRO_PACKAGE, $this->constant('NEBULA_PRO_PACKAGE'));
    }

    /**
     * The badge follows the name Pro is actually published under.
     *
     * Composer is told `nebula/pro` is installed at a version nothing else carries, so only a
     * lookup by that exact name can report it. The metapackage was `qoliber/nebula-pro` until
     * 2026-09-26, and every Pro store showed Free once it moved.
     */
    public function testAnInstalledNebulaProReportsItsVersion(): void
    {
        $restore = InstalledVersions::getRawData();
        $vendorLookup = $this->disableRegisteredVendorLookup();
        InstalledVersions::reload([
            'root' => $restore['root'],
            'versions' => [self::PRO_PACKAGE => [
                'pretty_version' => '9.9.9-witness',
                'version' => '9.9.9.0-witness',
                'reference' => null,
                'type' => 'metapackage',
                'install_path' => null,
                'aliases' => [],
                'dev_requirement' => false,
            ]],
        ]);
        try {
            self::assertTrue($this->shopInfo()->isPro());
            self::assertSame('9.9.9-witness', $this->shopInfo()->getProVersion());
        } finally {
            InstalledVersions::reload($restore);
            $vendorLookup();
        }
    }

    /**
     * Makes `reload()` the only source Composer answers from.
     *
     * Composer lists every registered autoloader's installed.php before the reloaded data and the
     * first match wins, so on an install that really has Pro the injected witness is shadowed.
     *
     * @return callable Restores the previous lookup.
     */
    private function disableRegisteredVendorLookup(): callable
    {
        $class = new \ReflectionClass(InstalledVersions::class);
        $canGetVendors = $class->getProperty('canGetVendors');
        $byVendor = $class->getProperty('installedByVendor');
        $previous = [$canGetVendors->getValue(), $byVendor->getValue()];
        $canGetVendors->setValue(null, false);

        return static function () use ($canGetVendors, $byVendor, $previous): void {
            $canGetVendors->setValue(null, $previous[0]);
            $byVendor->setValue(null, $previous[1]);
        };
    }

    public function testEditionAgreesWithWhetherComposerHasTheProPackage(): void
    {
        $shopInfo = $this->shopInfo();
        $installed = InstalledVersions::isInstalled(self::PRO_PACKAGE);

        self::assertSame($installed, $shopInfo->isPro());
        self::assertSame($installed ? 'Pro' : 'Free', $shopInfo->getEdition());
    }

    /**
     * Whichever way it resolves, the label is one of exactly two words and the chip is a real
     * modifier. A typo'd modifier renders an unstyled span, which reads as a rendering glitch
     * rather than as a wrong answer.
     */
    public function testTheBadgeIsAlwaysOneOfTwoKnownStates(): void
    {
        $shopInfo = $this->shopInfo();

        self::assertContains($shopInfo->getEdition(), ['Free', 'Pro']);
        self::assertContains(
            $shopInfo->getEditionChipModifier(),
            ['nebula-edition-badge--pro', 'nebula-edition-badge--free'],
        );
    }

    /**
     * The two states must not share a tone, which is the only way the badge fails silently.
     *
     * The chip tones were the first choice and were wrong here: they resolve through
     * `--nebula-primary`, which the active skin remaps to `#475569`, so Pro drew a slate pill on
     * the dark navy sidebar — legible, but reading as a disabled control and close enough to the
     * muted tone that the two tiers were hard to tell apart. The badge rendered, said the right
     * word, and carried almost no signal.
     */
    public function testFreeAndProDoNotShareAChipTone(): void
    {
        $reflection = new \ReflectionClass(ShopInfo::class);
        $source = (string) file_get_contents((string) $reflection->getFileName());

        preg_match(
            '/function getEditionChipModifier\(\).*?return \$this->isPro\(\) \? \'([^\']+)\' : \'([^\']+)\';/s',
            $source,
            $matches,
        );

        self::assertCount(3, $matches, 'getEditionChipModifier() no longer returns two literal modifiers');
        self::assertNotSame($matches[1], $matches[2], 'Free and Pro must be told apart at a glance');
    }

    public function testProVersionIsPresentExactlyWhenProIs(): void
    {
        $shopInfo = $this->shopInfo();

        if ($shopInfo->isPro()) {
            self::assertNotNull($shopInfo->getProVersion());
        } else {
            self::assertNull($shopInfo->getProVersion());
        }
    }
}
