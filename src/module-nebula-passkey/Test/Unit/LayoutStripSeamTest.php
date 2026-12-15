<?php

declare(strict_types=1);

namespace Nebula\Passkey\Test\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The kept blocks in `etc/di.xml` configure a class of the layout strip package, which is
 * deliberately not a dependency of this module. A `type` whose class does not exist is never
 * resolved and never reported, so a renamed namespace or argument turns the whole seam into a
 * silent no-op: the account handles lose their blocks and nothing fails. Asserting the
 * declaration is the only place this can be caught without an install.
 */
class LayoutStripSeamTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function modulesKeepingBlocks(): array
    {
        return [
            'passkey' => [__DIR__ . '/../../etc/di.xml'],
            'landing page' => [__DIR__ . '/../../../module-nebula-landing-page/etc/di.xml'],
        ];
    }

    #[DataProvider('modulesKeepingBlocks')]
    public function testTheKeptBlocksConfigureTheStripRules(string $file): void
    {
        $di = $this->read($file);
        $this->assertStringContainsString('<type name="Nebula\LayoutStrip\Model\StripRules">', $di);
        $this->assertStringContainsString('<argument name="keptBlocks" xsi:type="array">', $di);
    }

    #[DataProvider('modulesKeepingBlocks')]
    public function testNoReferenceToTheRemovedResetPackageRemains(string $file): void
    {
        $this->assertStringNotContainsString('BaseLayoutReset', $this->read($file));
    }

    private function read(string $file): string
    {
        $contents = file_get_contents($file);
        $this->assertNotFalse($contents, $file . ' is unreadable.');

        return $contents;
    }
}
