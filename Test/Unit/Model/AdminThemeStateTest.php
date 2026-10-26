<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit\Model;

use PHPUnit\Framework\TestCase;
use Nebula\Core\Api\V1\AdminThemeStateInterface;
use Nebula\Core\Model\AdminThemeState;

/**
 * One assertion, and it is worth having: this default is what every install without the theme
 * switcher answers, so if it ever became false the whole estate would render Magento's admin
 * markup inside Nebula's page shell and no test that mocks the interface would notice.
 */
class AdminThemeStateTest extends TestCase
{
    public function testNebulaIsRenderingWhenNothingCanSayOtherwise(): void
    {
        $state = new AdminThemeState();

        $this->assertInstanceOf(AdminThemeStateInterface::class, $state);
        $this->assertTrue($state->isNebulaRendering());
    }
}
