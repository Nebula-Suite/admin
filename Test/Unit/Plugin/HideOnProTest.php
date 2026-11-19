<?php

declare(strict_types=1);

namespace Nebula\Upgrade\Test\Unit\Plugin;

use Magento\Backend\Model\Menu\Item;
use Magento\Config\Model\Config\Structure\Element\Section;
use Nebula\Core\Model\Edition;
use Nebula\Merchandiser\Model\Strategy\LockedStrategies;
use Nebula\Upgrade\Plugin\HideConfigSectionOnPro;
use Nebula\Upgrade\Plugin\HideLockedStrategiesOnPro;
use Nebula\Upgrade\Plugin\HideMenuOnPro;
use PHPUnit\Framework\TestCase;

/**
 * Magento decides the menu entry, the config section and the locked options itself, so each needs
 * its own seam to follow the edition. Only the Pro prompts may change; every other entry stays.
 */
class HideOnProTest extends TestCase
{
    public function testTheMenuEntryIsDisabledOnProOnly(): void
    {
        $item = $this->createStub(Item::class);
        $item->method('getId')->willReturn('Nebula_Upgrade::features');
        $other = $this->createStub(Item::class);
        $other->method('getId')->willReturn('Magento_Backend::system');

        self::assertTrue((new HideMenuOnPro($this->edition(true)))->afterIsDisabled($item, false));
        self::assertFalse((new HideMenuOnPro($this->edition(false)))->afterIsDisabled($item, false));
        self::assertFalse((new HideMenuOnPro($this->edition(true)))->afterIsDisabled($other, false));
    }

    public function testTheConfigSectionIsHiddenOnProOnly(): void
    {
        $section = $this->createStub(Section::class);
        $section->method('getId')->willReturn('nebula_upgrade');
        $other = $this->createStub(Section::class);
        $other->method('getId')->willReturn('nebula_core');

        $pro = new HideConfigSectionOnPro($this->edition(true));
        $free = new HideConfigSectionOnPro($this->edition(false));

        self::assertFalse($pro->afterIsVisible($section, true));
        self::assertFalse($pro->afterIsAllowed($section, true));
        self::assertTrue($free->afterIsVisible($section, true));
        self::assertTrue($free->afterIsAllowed($section, true));
        self::assertTrue($pro->afterIsVisible($other, true));
        self::assertFalse($free->afterIsVisible($section, false));
    }

    public function testLockedOrderByOptionsAreEmptyOnProOnly(): void
    {
        $subject = $this->createStub(LockedStrategies::class);
        $options = ['newest' => 'Newest first'];

        self::assertSame([], (new HideLockedStrategiesOnPro($this->edition(true)))->afterOptions($subject, $options));
        self::assertSame($options, (new HideLockedStrategiesOnPro($this->edition(false)))->afterOptions($subject, $options));
    }

    private function edition(bool $pro): Edition
    {
        $edition = $this->createStub(Edition::class);
        $edition->method('isPro')->willReturn($pro);

        return $edition;
    }
}
